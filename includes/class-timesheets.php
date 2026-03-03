<?php

class IWMS_Timesheets
{
    public function __construct()
    {
        add_action('wp_ajax_iwms_submit_timesheet', array($this, 'submit_timesheet'));
        add_action('wp_ajax_iwms_get_my_timesheets', array($this, 'get_my_timesheets'));
        add_action('wp_ajax_iwms_get_timesheet_detail', array($this, 'get_timesheet_detail'));
        add_action('wp_ajax_iwms_get_pending_timesheets', array($this, 'get_pending_timesheets'));
        add_action('wp_ajax_iwms_pm_approve_timesheet', array($this, 'pm_approve_timesheet'));
        add_action('wp_ajax_iwms_pm_reject_timesheet', array($this, 'pm_reject_timesheet'));
        add_action('wp_ajax_iwms_get_regularization_queue', array($this, 'get_regularization_queue'));
        add_action('wp_ajax_iwms_regularize_timesheet', array($this, 'regularize_timesheet'));
    }

    public function submit_timesheet()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_submit_timesheet')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $period_start = sanitize_text_field($_POST['period_start'] ?? '');
        $period_end = sanitize_text_field($_POST['period_end'] ?? '');

        if (!$this->is_valid_date($period_start) || !$this->is_valid_date($period_end) || strtotime($period_start) > strtotime($period_end)) {
            wp_send_json_error('Invalid period selected');
            return;
        }

        $today = current_time('Y-m-d');
        if ($period_end > $today) {
            wp_send_json_error('Cannot submit a timesheet for future dates');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timesheets';

        $submitted_hours = $this->get_submitted_hours($user_id, $period_start, $period_end);
        $expected_hours = $this->get_expected_hours($user_id, $period_start, $period_end);

        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, pm_status FROM $table WHERE user_id=%d AND period_start=%s AND period_end=%s",
            $user_id,
            $period_start,
            $period_end
        ));

        if ($existing && $existing->pm_status === 'approved') {
            wp_send_json_error('Timesheet already approved for this period');
            return;
        }

        $payload = array(
            'user_id' => $user_id,
            'period_start' => $period_start,
            'period_end' => $period_end,
            'submitted_hours' => $submitted_hours,
            'expected_hours' => $expected_hours,
            'pm_status' => 'pending',
            'pm_approved_by' => null,
            'pm_approved_at' => null,
            'pm_comment' => null,
            'regularized_hours' => 0,
            'regularized_by' => null,
            'regularized_at' => null,
            'regularization_reason' => null,
            'final_hours' => $submitted_hours,
        );

        if ($existing) {
            $wpdb->update($table, $payload, array('id' => (int) $existing->id));
            wp_send_json_success('Timesheet resubmitted for PM approval');
            return;
        }

        $wpdb->insert($table, $payload);
        wp_send_json_success('Timesheet submitted for PM approval');
    }

    public function get_my_timesheets()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_submit_timesheet')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timesheets';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, u.display_name as pm_name, u2.display_name as hr_name,
                    (t.expected_hours - (t.submitted_hours + t.regularized_hours)) as shortfall_hours,
                    CASE
                        WHEN t.pm_status = 'rejected' THEN 'rejected'
                        WHEN t.pm_status = 'approved' AND t.regularized_hours > 0 THEN 'adjusted'
                        WHEN t.pm_status = 'approved' THEN 'verified'
                        ELSE 'submitted'
                    END AS workflow_stage
             FROM $table t
             LEFT JOIN {$wpdb->users} u ON u.ID = t.pm_approved_by
             LEFT JOIN {$wpdb->users} u2 ON u2.ID = t.regularized_by
             WHERE t.user_id=%d
             ORDER BY t.period_start DESC",
            $user_id
        ));

        wp_send_json_success($rows);
    }

    public function get_timesheet_detail()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce')) {
            wp_die('Unauthorized');
        }

        $timesheet_id = intval($_POST['timesheet_id'] ?? 0);
        if ($timesheet_id <= 0) {
            wp_send_json_error('Invalid timesheet');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timesheets';
        $sheet = $wpdb->get_row($wpdb->prepare(
            "SELECT t.*, u.display_name as employee_name, pm.display_name as pm_name, hr.display_name as hr_name
             FROM $table t
             LEFT JOIN {$wpdb->users} u ON u.ID=t.user_id
             LEFT JOIN {$wpdb->users} pm ON pm.ID=t.pm_approved_by
             LEFT JOIN {$wpdb->users} hr ON hr.ID=t.regularized_by
             WHERE t.id=%d",
            $timesheet_id
        ));

        if (!$sheet) {
            wp_send_json_error('Timesheet not found');
            return;
        }

        $current_user = get_current_user_id();
        if ((int) $sheet->user_id !== $current_user && !IWMS_Roles::has_capability('iwms_approve_timesheet') && !IWMS_Roles::has_capability('iwms_regularize_timesheet')) {
            wp_send_json_error('Unauthorized');
            return;
        }

        $timelog_table = $wpdb->prefix . 'iwms_timelogs';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, p.name as project_name
             FROM $timelog_table t
             LEFT JOIN {$wpdb->prefix}iwms_projects p ON p.id=t.project_id
             WHERE t.user_id=%d AND t.date BETWEEN %s AND %s AND t.status='completed'
             ORDER BY t.date ASC, t.start_time ASC",
            $sheet->user_id,
            $sheet->period_start,
            $sheet->period_end
        ));

        $billable_seconds = 0;
        $non_billable_seconds = 0;
        foreach ($rows as $row) {
            if ((int) $row->billable === 1) {
                $billable_seconds += (int) $row->total_seconds;
            } else {
                $non_billable_seconds += (int) $row->total_seconds;
            }
        }

        $workflow_stage = 'submitted';
        if ($sheet->pm_status === 'rejected') {
            $workflow_stage = 'rejected';
        } elseif ($sheet->pm_status === 'approved' && (float) $sheet->regularized_hours > 0) {
            $workflow_stage = 'adjusted';
        } elseif ($sheet->pm_status === 'approved') {
            $workflow_stage = 'verified';
        }

        wp_send_json_success(array(
            'timesheet' => $sheet,
            'workflow_stage' => $workflow_stage,
            'summary' => array(
                'billable_hours' => round($billable_seconds / 3600, 2),
                'non_billable_hours' => round($non_billable_seconds / 3600, 2),
                'submitted_hours' => round((float) $sheet->submitted_hours, 2),
                'approved_hours' => round((float) $sheet->final_hours, 2),
                'adjusted_hours' => round((float) $sheet->regularized_hours, 2),
            ),
            'logs' => $rows,
        ));
    }

    public function get_pending_timesheets()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_approve_timesheet')) {
            wp_die('Unauthorized');
        }

        $manager_id = get_current_user_id();
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timesheets';

        if (IWMS_Roles::has_capability('iwms_regularize_timesheet')) {
            $rows = $wpdb->get_results(
                "SELECT t.*, u.display_name
                 FROM $table t
                 LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
                 WHERE t.pm_status='pending'
                 ORDER BY t.period_start DESC"
            );
            wp_send_json_success($rows);
            return;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, u.display_name
             FROM $table t
             LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
             WHERE t.pm_status='pending'
               AND EXISTS (
                    SELECT 1
                    FROM {$wpdb->prefix}iwms_projects p
                    LEFT JOIN {$wpdb->prefix}iwms_project_assignments pa ON pa.project_id = p.id
                    WHERE p.manager_id = %d
                      AND pa.user_id = t.user_id
               )
             ORDER BY t.period_start DESC",
            $manager_id
        ));

        wp_send_json_success($rows);
    }

    public function pm_approve_timesheet()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_approve_timesheet')) {
            wp_die('Unauthorized');
        }

        $timesheet_id = intval($_POST['timesheet_id'] ?? 0);
        $comment = sanitize_text_field($_POST['comment'] ?? '');
        $manager_id = get_current_user_id();

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timesheets';

        $sheet = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d", $timesheet_id));
        if (!$sheet) {
            wp_send_json_error('Timesheet not found');
            return;
        }

        if (!$this->can_manager_act_on_user($manager_id, (int) $sheet->user_id)) {
            wp_send_json_error('You are not allowed to approve this timesheet');
            return;
        }

        $final_hours = (float) $sheet->submitted_hours + (float) $sheet->regularized_hours;
        $wpdb->update($table, array(
            'pm_status' => 'approved',
            'pm_approved_by' => $manager_id,
            'pm_approved_at' => current_time('mysql'),
            'pm_comment' => $comment,
            'final_hours' => round($final_hours, 2),
        ), array('id' => $timesheet_id));

        wp_send_json_success('Timesheet verified by PM');
    }

    public function pm_reject_timesheet()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_approve_timesheet')) {
            wp_die('Unauthorized');
        }

        $timesheet_id = intval($_POST['timesheet_id'] ?? 0);
        $comment = sanitize_text_field($_POST['comment'] ?? '');
        if ($comment === '') {
            wp_send_json_error('Rejection comment is required');
            return;
        }

        $manager_id = get_current_user_id();

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timesheets';

        $sheet = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d", $timesheet_id));
        if (!$sheet) {
            wp_send_json_error('Timesheet not found');
            return;
        }

        if (!$this->can_manager_act_on_user($manager_id, (int) $sheet->user_id)) {
            wp_send_json_error('You are not allowed to reject this timesheet');
            return;
        }

        $wpdb->update($table, array(
            'pm_status' => 'rejected',
            'pm_approved_by' => $manager_id,
            'pm_approved_at' => current_time('mysql'),
            'pm_comment' => $comment,
            'regularized_hours' => 0,
            'regularized_by' => null,
            'regularized_at' => null,
            'regularization_reason' => null,
            'final_hours' => 0,
        ), array('id' => $timesheet_id));

        wp_send_json_success('Timesheet rejected');
    }

    public function get_regularization_queue()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_regularize_timesheet')) {
            wp_die('Unauthorized');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timesheets';

        $rows = $wpdb->get_results(
            "SELECT t.*, u.display_name,
                    GREATEST(t.expected_hours - (t.submitted_hours + t.regularized_hours), 0) as shortfall_hours
             FROM $table t
             LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
             WHERE t.pm_status='approved' AND (t.submitted_hours + t.regularized_hours) < t.expected_hours
             ORDER BY t.period_start DESC"
        );

        wp_send_json_success($rows);
    }

    public function regularize_timesheet()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_regularize_timesheet')) {
            wp_die('Unauthorized');
        }

        $timesheet_id = intval($_POST['timesheet_id'] ?? 0);
        $hours = floatval($_POST['hours'] ?? 0);
        $reason = sanitize_textarea_field($_POST['reason'] ?? '');

        if ($hours <= 0) {
            wp_send_json_error('Regularization hours must be greater than 0');
            return;
        }
        if ($reason === '') {
            wp_send_json_error('Regularization reason is required');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timesheets';

        $sheet = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d", $timesheet_id));
        if (!$sheet) {
            wp_send_json_error('Timesheet not found');
            return;
        }
        if ($sheet->pm_status !== 'approved') {
            wp_send_json_error('PM approval is required before HR regularization');
            return;
        }

        $shortfall = max(0, (float) $sheet->expected_hours - ((float) $sheet->submitted_hours + (float) $sheet->regularized_hours));
        if ($shortfall <= 0) {
            wp_send_json_error('No shortfall available for regularization');
            return;
        }

        $add_hours = min($hours, $shortfall);
        $regularized_total = (float) $sheet->regularized_hours + $add_hours;
        $final_hours = (float) $sheet->submitted_hours + $regularized_total;

        $wpdb->update($table, array(
            'regularized_hours' => round($regularized_total, 2),
            'regularized_by' => get_current_user_id(),
            'regularized_at' => current_time('mysql'),
            'regularization_reason' => $reason,
            'final_hours' => round($final_hours, 2),
        ), array('id' => $timesheet_id));

        wp_send_json_success('Timesheet adjusted by HR');
    }

    private function get_submitted_hours($user_id, $period_start, $period_end)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        return (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds)/3600,0)
             FROM $table
             WHERE user_id=%d AND date BETWEEN %s AND %s AND status='completed'",
            $user_id,
            $period_start,
            $period_end
        ));
    }

    private function get_expected_hours($user_id, $period_start, $period_end)
    {
        global $wpdb;

        $start = strtotime($period_start);
        $end = strtotime($period_end);
        $working_days = 0;

        for ($cursor = $start; $cursor <= $end; $cursor = strtotime('+1 day', $cursor)) {
            $date = date('Y-m-d', $cursor);
            $weekday = (int) date('N', $cursor);
            if ($weekday >= 6) {
                continue;
            }

            $is_holiday = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}iwms_holidays WHERE date = %s",
                $date
            ));
            if ($is_holiday > 0) {
                continue;
            }

            $is_leave = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}iwms_leaves
                 WHERE user_id=%d AND status='approved' AND %s BETWEEN start_date AND end_date",
                $user_id,
                $date
            ));
            if ($is_leave > 0) {
                continue;
            }

            $working_days++;
        }

        return round($working_days * 9, 2);
    }

    private function can_manager_act_on_user($manager_id, $employee_id)
    {
        if ($manager_id === $employee_id) {
            return false;
        }

        if (IWMS_Roles::has_capability('iwms_regularize_timesheet', $manager_id)) {
            return true;
        }

        global $wpdb;
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->prefix}iwms_projects p
             LEFT JOIN {$wpdb->prefix}iwms_project_assignments pa ON pa.project_id = p.id
             WHERE p.manager_id = %d AND pa.user_id = %d",
            $manager_id,
            $employee_id
        ));

        return $count > 0;
    }

    private function is_valid_date($date)
    {
        if (!is_string($date)) {
            return false;
        }

        $dt = DateTime::createFromFormat('Y-m-d', $date);
        return $dt && $dt->format('Y-m-d') === $date;
    }
}
