<?php
class IWMS_Attendance
{
    public function __construct()
    {
        // Initialize attendance hooks and functionality
        add_action('wp_ajax_iwms_check_in', array($this, 'check_in'));
        add_action('wp_ajax_iwms_check_out', array($this, 'check_out'));
        add_action('wp_ajax_iwms_get_attendance', array($this, 'get_attendance'));
    }

    public function check_in()
    {
        // Check nonce and capabilities
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_check_in')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $today = current_time('Y-m-d');
        $now = current_time('Y-m-d H:i:s');

        if ($this->is_holiday($today)) {
            wp_send_json_error('Check-in is not allowed on holidays');
            return;
        }

        if ($this->has_approved_leave($user_id, $today)) {
            wp_send_json_error('Check-in is not allowed on approved leave');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_attendance';

        // Check if already checked in today
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND date = %s",
            $user_id, $today
        ));

        if ($existing && $existing->check_in) {
            wp_send_json_error('Already checked in today');
            return;
        }

        if ($existing) {
            $wpdb->update($table, array(
                'check_in' => $now,
                'status' => 'present'
            ), array('id' => $existing->id));
        } else {
            $wpdb->insert($table, array(
                'user_id' => $user_id,
                'date' => $today,
                'check_in' => $now,
                'status' => 'present'
            ));
        }

        wp_send_json_success('Checked in successfully');
    }

    public function check_out()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_check_out')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $today = current_time('Y-m-d');
        $now = current_time('Y-m-d H:i:s');

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_attendance';

        $record = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND date = %s",
            $user_id, $today
        ));

        if (!$record || !$record->check_in) {
            wp_send_json_error('Not checked in today');
            return;
        }

        $check_in_time = strtotime($record->check_in);
        $check_out_time = strtotime($now);
        $total_seconds = $check_out_time - $check_in_time;
        $total_hours = round($total_seconds / 3600, 2);

        $wpdb->update($table, array(
            'check_out' => $now,
            'total_hours' => $total_hours,
            'status' => 'present'
        ), array('id' => $record->id));

        wp_send_json_success(array('total_hours' => $total_hours));
    }

    public function get_attendance()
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
        $table = $wpdb->prefix . 'iwms_attendance';

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND MONTH(date) = %d AND YEAR(date) = %d ORDER BY date DESC",
            $user_id, $month, $year
        ));

        wp_send_json_success($results);
    }

    public static function get_today_status($user_id = null)
    {
        if (!$user_id) $user_id = get_current_user_id();
        $today = current_time('Y-m-d');

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_attendance';

        $record = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND date = %s",
            $user_id, $today
        ));

        return $record ? $record : false;
    }

    public static function auto_logout_check()
    {
        // This will be called by cron to auto logout after 9 hours
        $now = current_time('Y-m-d H:i:s');
        $nine_hours_ago = date('Y-m-d H:i:s', strtotime('-9 hours'));

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_attendance';

        $records = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE check_in < %s AND check_out IS NULL",
            $nine_hours_ago
        ));

        foreach ($records as $record) {
            $check_out_time = date('Y-m-d H:i:s', strtotime($record->check_in . ' +9 hours'));
            $total_hours = 9.00;

            $wpdb->update($table, array(
                'check_out' => $check_out_time,
                'total_hours' => $total_hours,
                'status' => 'auto_logout'
            ), array('id' => $record->id));
        }
    }

    public static function reconcile_yesterday()
    {
        $yesterday = gmdate('Y-m-d', strtotime('-1 day', current_time('timestamp')));
        $day_of_week = gmdate('N', strtotime($yesterday));

        if ((int)$day_of_week >= 6) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_attendance';

        $users = get_users(array(
            'role__in' => array('iwms_employee', 'iwms_team_lead', 'iwms_project_manager', 'iwms_hr_manager', 'iwms_finance_manager'),
            'fields' => array('ID'),
        ));

        foreach ($users as $user) {
            $user_id = (int) $user->ID;

            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $table WHERE user_id = %d AND date = %s",
                $user_id,
                $yesterday
            ));

            if ($existing) {
                continue;
            }

            $status = 'absent';

            if (self::is_holiday_static($yesterday)) {
                $status = 'holiday';
            } elseif (self::has_approved_leave_static($user_id, $yesterday)) {
                $status = 'leave';
            }

            $wpdb->insert($table, array(
                'user_id' => $user_id,
                'date' => $yesterday,
                'status' => $status,
                'total_hours' => 0
            ));
        }
    }

    private function is_holiday($date)
    {
        return self::is_holiday_static($date);
    }

    private static function is_holiday_static($date)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_holidays';

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE date = %s",
            $date
        )) > 0;
    }

    private function has_approved_leave($user_id, $date)
    {
        return self::has_approved_leave_static($user_id, $date);
    }

    private static function has_approved_leave_static($user_id, $date)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_leaves';

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE user_id = %d AND %s BETWEEN start_date AND end_date AND status = 'approved'",
            $user_id,
            $date
        )) > 0;
    }
}
