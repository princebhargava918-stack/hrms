<?php
class IWMS_TimeTracker
{
    public function __construct()
    {
        add_filter('cron_schedules', array($this, 'add_cron_schedule'));

        // Initialize time tracking hooks
        add_action('wp_ajax_iwms_start_timer', array($this, 'start_timer'));
        add_action('wp_ajax_iwms_pause_timer', array($this, 'pause_timer'));
        add_action('wp_ajax_iwms_resume_timer', array($this, 'resume_timer'));
        add_action('wp_ajax_iwms_stop_timer', array($this, 'stop_timer'));
        add_action('wp_ajax_iwms_log_manual_time', array($this, 'log_manual_time'));
        add_action('wp_ajax_iwms_get_time_logs', array($this, 'get_time_logs'));
        add_action('wp_ajax_iwms_get_running_timer', array($this, 'get_running_timer_for_user'));

        // Add cron schedule - only if not already scheduled
        if (!wp_next_scheduled('iwms_auto_stop_timers')) {
            wp_schedule_event(time(), 'every_fifteen_minutes', 'iwms_auto_stop_timers');
        }
        add_action('iwms_auto_stop_timers', array($this, 'auto_stop_timers'));
    }

    public function add_cron_schedule($schedules)
    {
        $schedules['every_fifteen_minutes'] = array(
            'interval' => 900, // 15 minutes in seconds
            'display' => __('Every 15 minutes')
        );
        return $schedules;
    }

    public function auto_stop_timers()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        $timers = $wpdb->get_results(
            "SELECT * FROM $table WHERE status = 'running'"
        );

        foreach ($timers as $timer) {
            $elapsed = max(0, time() - strtotime($timer->start_time));
            if ((intval($timer->total_seconds) + $elapsed) >= 32400) {
                $this->force_stop_timer($timer->id, $timer->user_id);
            }
        }
    }

    private function force_stop_timer($log_id, $user_id)
    {
        $end_time = current_time('Y-m-d H:i:s');

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        $log = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE id = %d AND user_id = %d AND status = 'running'",
            $log_id, $user_id
        ));

        if (!$log) return;

        $start_time = strtotime($log->start_time);
        $end_timestamp = strtotime($end_time);
        $increment = max(0, $end_timestamp - $start_time);
        $total_seconds = min(intval($log->total_seconds) + $increment, 32400);

        $wpdb->update($table, array(
            'end_time' => $end_time,
            'total_seconds' => $total_seconds,
            'status' => 'completed'
        ), array('id' => $log_id));
    }

    public function start_timer()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_start_timer')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $project_id = intval($_POST['project_id']);
        $task_name = sanitize_text_field($_POST['task_name']);
        $description = sanitize_textarea_field($_POST['description']);
        $billable = intval($_POST['billable']);
        $date = current_time('Y-m-d');
        $start_time = current_time('Y-m-d H:i:s');

        $active_timer = $this->get_active_timer($user_id);
        if ($active_timer) {
            wp_send_json_error('Complete your existing timer before starting a new one');
            return;
        }

        // Validate project assignment if project_id provided
        if ($project_id && !$this->is_user_assigned_to_project($user_id, $project_id)) {
            wp_send_json_error('Not assigned to this project');
            return;
        }

        // Prevent logging on holidays or leaves
        if ($this->is_holiday($date) || $this->has_leave($user_id, $date)) {
            wp_send_json_error('Cannot log time on holidays or leave days');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        $day_total_seconds = $this->get_daily_total_seconds($user_id, $date);
        if ($day_total_seconds >= 32400) {
            wp_send_json_error('Daily logging limit of 9 hours already reached');
            return;
        }

        $wpdb->insert($table, array(
            'user_id' => $user_id,
            'project_id' => $project_id,
            'task_name' => $task_name,
            'description' => $description,
            'start_time' => $start_time,
            'billable' => $billable,
            'status' => 'running',
            'date' => $date
        ));

        wp_send_json_success(array('log_id' => $wpdb->insert_id));
    }

    public function pause_timer()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_start_timer')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $log_id = intval($_POST['log_id']);
        $now = current_time('Y-m-d H:i:s');

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        $log = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE id = %d AND user_id = %d AND status = 'running'",
            $log_id,
            $user_id
        ));

        if (!$log) {
            wp_send_json_error('Running timer not found');
            return;
        }

        $increment = max(0, strtotime($now) - strtotime($log->start_time));
        $total = min(32400, intval($log->total_seconds) + $increment);

        $wpdb->update($table, array(
            'total_seconds' => $total,
            'end_time' => $now,
            'status' => 'paused'
        ), array('id' => $log_id));

        wp_send_json_success(array('total_seconds' => $total));
    }

    public function resume_timer()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_start_timer')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $log_id = intval($_POST['log_id']);
        $now = current_time('Y-m-d H:i:s');

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';
        $log = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE id = %d AND user_id = %d AND status = 'paused'",
            $log_id,
            $user_id
        ));

        if (!$log) {
            wp_send_json_error('Paused timer not found');
            return;
        }

        if (intval($log->total_seconds) >= 32400) {
            wp_send_json_error('This timer already reached the 9-hour cap');
            return;
        }

        $wpdb->update($table, array(
            'status' => 'running',
            'start_time' => $now,
            'end_time' => null
        ), array('id' => $log_id));

        wp_send_json_success(array(
            'log_id' => $log_id,
            'total_seconds' => intval($log->total_seconds)
        ));
    }

    public function stop_timer()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_start_timer')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $log_id = intval($_POST['log_id']);
        $end_time = current_time('Y-m-d H:i:s');

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        $log = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE id = %d AND user_id = %d AND status IN ('running','paused')",
            $log_id, $user_id
        ));

        if (!$log) {
            wp_send_json_error('Invalid timer session');
            return;
        }

        $total_seconds = intval($log->total_seconds);
        if ($log->status === 'running') {
            $start_time = strtotime($log->start_time);
            $end_timestamp = strtotime($end_time);
            $total_seconds += max(0, $end_timestamp - $start_time);
        }

        if ($total_seconds > 32400) {
            $total_seconds = 32400;
        }

        $wpdb->update($table, array(
            'end_time' => $end_time,
            'total_seconds' => $total_seconds,
            'status' => 'completed'
        ), array('id' => $log_id));

        wp_send_json_success(array('total_seconds' => $total_seconds));
    }

    public function log_manual_time()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_log_time')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $project_id = intval($_POST['project_id']);
        $task_name = sanitize_text_field($_POST['task_name']);
        $description = sanitize_textarea_field($_POST['description']);
        $billable = intval($_POST['billable']);
        $date = sanitize_text_field($_POST['date']);
        $start_time = sanitize_text_field($_POST['start_time']);
        $end_time = sanitize_text_field($_POST['end_time']);

        // Validate inputs
        if (empty($task_name) || empty($start_time) || empty($end_time)) {
            wp_send_json_error('Missing required fields');
            return;
        }

        $start_datetime = $date . ' ' . $start_time . ':00';
        $end_datetime = $date . ' ' . $end_time . ':00';

        $start_timestamp = strtotime($start_datetime);
        $end_timestamp = strtotime($end_datetime);

        if ($start_timestamp >= $end_timestamp) {
            wp_send_json_error('End time must be after start time');
            return;
        }

        $total_seconds = $end_timestamp - $start_timestamp;

        // Prevent logging more than 9 hours
        if ($total_seconds > 32400) {
            wp_send_json_error('Cannot log more than 9 hours per day');
            return;
        }

        // Check total logged hours for the day
        $existing_logs = $this->get_daily_logs($user_id, $date);
        $total_logged_today = array_sum(array_column($existing_logs, 'total_seconds'));

        if ($total_logged_today + $total_seconds > 32400) {
            wp_send_json_error('Total logged hours cannot exceed 9 hours per day');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        $wpdb->insert($table, array(
            'user_id' => $user_id,
            'project_id' => $project_id,
            'task_name' => $task_name,
            'description' => $description,
            'start_time' => $start_datetime,
            'end_time' => $end_datetime,
            'total_seconds' => $total_seconds,
            'billable' => $billable,
            'status' => 'completed',
            'date' => $date
        ));

        wp_send_json_success('Time logged successfully');
    }

    public function get_time_logs()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce')) {
            wp_die('Unauthorized');
        }

        $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : get_current_user_id();
        $month = isset($_POST['month']) ? intval($_POST['month']) : date('m');
        $year = isset($_POST['year']) ? intval($_POST['year']) : date('Y');

        if (!IWMS_Roles::has_capability('iwms_view_reports') && $user_id != get_current_user_id()) {
            wp_die('Unauthorized');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, p.name as project_name
             FROM $table t
             LEFT JOIN {$wpdb->prefix}iwms_projects p ON p.id = t.project_id
             WHERE t.user_id = %d AND MONTH(t.date) = %d AND YEAR(t.date) = %d
             ORDER BY t.date DESC, t.start_time DESC",
            $user_id, $month, $year
        ));

        wp_send_json_success($results);
    }

    public function get_running_timer_for_user()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $active = $this->get_active_timer($user_id);
        wp_send_json_success($active);
    }

    private function get_running_timer($user_id)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND status = 'running' LIMIT 1",
            $user_id
        ));
    }

    private function get_active_timer($user_id)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND status IN ('running','paused') ORDER BY id DESC LIMIT 1",
            $user_id
        ));
    }

    private function is_user_assigned_to_project($user_id, $project_id)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_project_assignments';

        return $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE project_id = %d AND user_id = %d",
            $project_id, $user_id
        )) > 0;
    }

    private function is_holiday($date)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_holidays';

        return $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE date = %s",
            $date
        )) > 0;
    }

    private function has_leave($user_id, $date)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_leaves';

        return $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE user_id = %d AND %s BETWEEN start_date AND end_date AND status = 'approved'",
            $user_id, $date
        )) > 0;
    }

    private function get_daily_logs($user_id, $date)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';

        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND date = %s AND status = 'completed'",
            $user_id, $date
        ));
    }

    private function get_daily_total_seconds($user_id, $date)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';
        return intval($wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds),0) FROM $table WHERE user_id = %d AND date = %s AND status IN ('running','paused','completed')",
            $user_id,
            $date
        )));
    }
}
