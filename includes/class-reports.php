<?php

class IWMS_Reports
{
    public function __construct()
    {
        add_action('wp_ajax_iwms_get_overview_chart', array($this, 'get_overview_chart'));
        add_action('wp_ajax_iwms_get_payroll_chart', array($this, 'get_payroll_chart'));
        add_action('wp_ajax_iwms_get_daily_report', array($this, 'get_daily_report'));
        add_action('wp_ajax_iwms_get_monthly_report', array($this, 'get_monthly_report'));
        add_action('wp_ajax_iwms_get_project_performance_report', array($this, 'get_project_performance_report'));
        add_action('wp_ajax_iwms_get_resource_report', array($this, 'get_resource_report'));
        add_action('wp_ajax_iwms_get_payroll_summary_report', array($this, 'get_payroll_summary_report'));
        add_action('wp_ajax_iwms_get_chart_drilldown', array($this, 'get_chart_drilldown'));
        add_action('wp_ajax_iwms_export_report', array($this, 'export_report'));
    }

    public function get_daily_report()
    {
        if (!$this->authorize_reports_request()) {
            wp_die('Unauthorized');
        }

        $date = sanitize_text_field($_POST['date']);
        wp_send_json_success($this->build_daily_report_data($date));
    }

    public function get_overview_chart()
    {
        if (!$this->authorize_dashboard_request()) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $today = current_time('Y-m-d');
        $from_date = isset($_POST['from_date']) ? sanitize_text_field($_POST['from_date']) : date('Y-m-d', strtotime($today . ' -6 days'));
        $to_date = isset($_POST['to_date']) ? sanitize_text_field($_POST['to_date']) : $today;
        if (strtotime($from_date) > strtotime($to_date)) {
            $temp = $from_date;
            $from_date = $to_date;
            $to_date = $temp;
        }

        global $wpdb;
        $timelogs_table = $wpdb->prefix . 'iwms_timelogs';

        $daily_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT date, COALESCE(SUM(total_seconds)/3600, 0) as hours
             FROM $timelogs_table
             WHERE user_id = %d AND date BETWEEN %s AND %s
             GROUP BY date
             ORDER BY date ASC",
            $user_id,
            $from_date,
            $to_date
        ));

        $lookup = array();
        foreach ($daily_rows as $row) {
            $lookup[$row->date] = round((float) $row->hours, 2);
        }

        $labels = array();
        $values = array();
        $cursor = strtotime($from_date);
        $end = strtotime($to_date);
        while ($cursor <= $end) {
            $date = date('Y-m-d', $cursor);
            $labels[] = date('d M', $cursor);
            $values[] = isset($lookup[$date]) ? $lookup[$date] : 0;
            $cursor = strtotime('+1 day', $cursor);
        }

        $billable = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds)/3600, 0) FROM $timelogs_table
             WHERE user_id = %d AND billable = 1 AND date BETWEEN %s AND %s",
            $user_id,
            $from_date,
            $to_date
        ));
        $non_billable = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds)/3600, 0) FROM $timelogs_table
             WHERE user_id = %d AND billable = 0 AND date BETWEEN %s AND %s",
            $user_id,
            $from_date,
            $to_date
        ));

        wp_send_json_success(array(
            'trend_labels' => $labels,
            'trend_values' => $values,
            'billable_hours' => round($billable, 2),
            'non_billable_hours' => round($non_billable, 2),
            'from_date' => $from_date,
            'to_date' => $to_date,
        ));
    }

    public function get_payroll_chart()
    {
        if (!$this->authorize_reports_request()) {
            wp_die('Unauthorized');
        }

        $from_date = isset($_POST['from_date']) ? sanitize_text_field($_POST['from_date']) : date('Y-m-01');
        $to_date = isset($_POST['to_date']) ? sanitize_text_field($_POST['to_date']) : date('Y-m-t');
        if (strtotime($from_date) > strtotime($to_date)) {
            $temp = $from_date;
            $from_date = $to_date;
            $to_date = $temp;
        }

        global $wpdb;
        $payroll_table = $wpdb->prefix . 'iwms_payroll';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.*, u.display_name
             FROM $payroll_table p
             LEFT JOIN {$wpdb->users} u ON p.user_id = u.ID
             WHERE STR_TO_DATE(CONCAT(p.year,'-',LPAD(p.month,2,'0'),'-01'), '%%Y-%%m-%%d') BETWEEN %s AND %s
             ORDER BY p.year, p.month",
            $from_date,
            $to_date
        ));

        $trend = array();
        $top = array();
        foreach ($rows as $row) {
            $month_key = sprintf('%04d-%02d', $row->year, $row->month);
            if (!isset($trend[$month_key])) {
                $trend[$month_key] = 0;
            }
            $trend[$month_key] += (float) $row->total_salary;

            if (!isset($top[$row->display_name])) {
                $top[$row->display_name] = 0;
            }
            $top[$row->display_name] += (float) $row->total_salary;
        }

        arsort($top);
        $top = array_slice($top, 0, 8, true);

        wp_send_json_success(array(
            'rows' => $rows,
            'trend_labels' => array_keys($trend),
            'trend_values' => array_values($trend),
            'top_labels' => array_keys($top),
            'top_values' => array_values($top),
            'from_date' => $from_date,
            'to_date' => $to_date,
        ));
    }

    public function get_monthly_report()
    {
        if (!$this->authorize_reports_request()) {
            wp_die('Unauthorized');
        }

        $month = intval($_POST['month']);
        $year = intval($_POST['year']);
        wp_send_json_success($this->build_monthly_report_data($month, $year));
    }

    public function get_project_performance_report()
    {
        if (!$this->authorize_reports_request()) {
            wp_die('Unauthorized');
        }

        $month = intval($_POST['month']);
        $year = intval($_POST['year']);
        wp_send_json_success($this->build_project_report_data($month, $year));
    }

    public function get_resource_report()
    {
        if (!$this->authorize_reports_request()) {
            wp_die('Unauthorized');
        }

        $from_date = isset($_POST['from_date']) ? sanitize_text_field($_POST['from_date']) : '';
        $to_date = isset($_POST['to_date']) ? sanitize_text_field($_POST['to_date']) : '';
        if ($from_date && $to_date) {
            wp_send_json_success($this->build_resource_report_data_range($from_date, $to_date));
            return;
        }

        $month = intval($_POST['month']);
        $year = intval($_POST['year']);
        wp_send_json_success($this->build_resource_report_data($month, $year));
    }

    public function get_payroll_summary_report()
    {
        if (!$this->authorize_reports_request()) {
            wp_die('Unauthorized');
        }

        $month = intval($_POST['month']);
        $year = intval($_POST['year']);
        wp_send_json_success($this->build_payroll_summary_data($month, $year));
    }

    public function get_chart_drilldown()
    {
        if (!$this->authorize_dashboard_request()) {
            wp_die('Unauthorized');
        }

        $scope = isset($_POST['scope']) ? sanitize_text_field($_POST['scope']) : 'overview';
        $from_date = isset($_POST['from_date']) ? sanitize_text_field($_POST['from_date']) : current_time('Y-m-01');
        $to_date = isset($_POST['to_date']) ? sanitize_text_field($_POST['to_date']) : current_time('Y-m-d');
        $selected_date = isset($_POST['selected_date']) ? sanitize_text_field($_POST['selected_date']) : '';
        $billable = isset($_POST['billable']) ? intval($_POST['billable']) : -1;
        $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : get_current_user_id();

        if (strtotime($from_date) > strtotime($to_date)) {
            $tmp = $from_date;
            $from_date = $to_date;
            $to_date = $tmp;
        }

        if (!IWMS_Roles::has_capability('iwms_view_reports') && $user_id !== get_current_user_id()) {
            wp_send_json_error('Unauthorized');
            return;
        }

        global $wpdb;
        if ($scope === 'payroll') {
            $payroll_table = $wpdb->prefix . 'iwms_payroll';
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.*, u.display_name
                 FROM $payroll_table p
                 LEFT JOIN {$wpdb->users} u ON p.user_id = u.ID
                 WHERE p.user_id = %d
                   AND STR_TO_DATE(CONCAT(p.year,'-',LPAD(p.month,2,'0'),'-01'), '%%Y-%%m-%%d') BETWEEN %s AND %s
                 ORDER BY p.year DESC, p.month DESC",
                $user_id,
                $from_date,
                $to_date
            ));
            wp_send_json_success(array('rows' => $rows, 'scope' => 'payroll'));
            return;
        }

        $timelogs_table = $wpdb->prefix . 'iwms_timelogs';
        $projects_table = $wpdb->prefix . 'iwms_projects';

        if ($selected_date) {
            $query = $wpdb->prepare(
                "SELECT t.*, p.name as project_name
                 FROM $timelogs_table t
                 LEFT JOIN $projects_table p ON p.id = t.project_id
                 WHERE t.user_id = %d AND t.date = %s
                 ORDER BY t.start_time DESC",
                $user_id,
                $selected_date
            );
        } else {
            if ($billable === 0 || $billable === 1) {
                $query = $wpdb->prepare(
                    "SELECT t.*, p.name as project_name
                     FROM $timelogs_table t
                     LEFT JOIN $projects_table p ON p.id = t.project_id
                     WHERE t.user_id = %d AND t.date BETWEEN %s AND %s AND t.billable = %d
                     ORDER BY t.date DESC, t.start_time DESC",
                    $user_id,
                    $from_date,
                    $to_date,
                    $billable
                );
            } else {
                $query = $wpdb->prepare(
                    "SELECT t.*, p.name as project_name
                     FROM $timelogs_table t
                     LEFT JOIN $projects_table p ON p.id = t.project_id
                     WHERE t.user_id = %d AND t.date BETWEEN %s AND %s
                     ORDER BY t.date DESC, t.start_time DESC",
                    $user_id,
                    $from_date,
                    $to_date
                );
            }
        }

        $rows = $wpdb->get_results($query);
        wp_send_json_success(array('rows' => $rows, 'scope' => 'timelog'));
    }

    public function export_report()
    {
        if (!$this->authorize_reports_request()) {
            wp_die('Unauthorized');
        }

        $type = sanitize_text_field($_POST['type']);
        $month = isset($_POST['month']) ? intval($_POST['month']) : intval(current_time('m'));
        $year = isset($_POST['year']) ? intval($_POST['year']) : intval(current_time('Y'));
        $date = isset($_POST['date']) ? sanitize_text_field($_POST['date']) : current_time('Y-m-d');

        $filename = 'iwms_' . $type . '_' . current_time('Y-m-d') . '.csv';
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $output = fopen('php://output', 'w');

        switch ($type) {
            case 'daily':
                $daily = $this->build_daily_report_data($date);
                fputcsv($output, array('User', 'Project', 'Task', 'Start', 'End', 'Billable', 'Hours'));
                foreach ($daily['time_logs'] as $log) {
                    fputcsv($output, array(
                        $log->display_name,
                        $log->project_name,
                        $log->task_name,
                        $log->start_time,
                        $log->end_time,
                        intval($log->billable) === 1 ? 'Yes' : 'No',
                        round($log->total_seconds / 3600, 2),
                    ));
                }
                break;
            case 'monthly':
                $monthly = $this->build_monthly_report_data($month, $year);
                fputcsv($output, array('User', 'Billable Hours', 'Non-Billable Hours', 'Working Days', 'Avg Daily Hours'));
                foreach ($monthly as $row) {
                    fputcsv($output, array(
                        $row->display_name,
                        round($row->billable_hours, 2),
                        round($row->non_billable_hours, 2),
                        intval($row->working_days),
                        round($row->avg_daily_hours, 2),
                    ));
                }
                break;
            case 'project':
                $projects = $this->build_project_report_data($month, $year);
                fputcsv($output, array('Project', 'Manager', 'Budget', 'Estimated Hours', 'Logged Hours', 'Remaining Hours', 'Burn Rate %'));
                foreach ($projects as $row) {
                    fputcsv($output, array(
                        $row->project_name,
                        $row->manager_name,
                        $row->budget,
                        round($row->estimated_hours, 2),
                        round($row->logged_hours, 2),
                        round($row->remaining_hours, 2),
                        round($row->burn_rate, 2),
                    ));
                }
                break;
            case 'resource':
                $resource = $this->build_resource_report_data($month, $year);
                fputcsv($output, array('Employee', 'Available Hours', 'Logged Hours', 'Utilization %', 'Capacity Status'));
                foreach ($resource['employees'] as $row) {
                    fputcsv($output, array(
                        $row->display_name,
                        round($row->available_hours, 2),
                        round($row->logged_hours, 2),
                        round($row->utilization_percent, 2),
                        $row->capacity_status,
                    ));
                }
                break;
            case 'payroll':
                $payroll = $this->build_payroll_summary_data($month, $year);
                fputcsv($output, array('Employee', 'Base Salary', 'Billable Hours', 'Hourly Rate', 'Unpaid Leaves', 'Overtime', 'Total Salary'));
                foreach ($payroll as $row) {
                    fputcsv($output, array(
                        $row->display_name,
                        $row->base_salary,
                        $row->billable_hours,
                        $row->hourly_rate,
                        $row->unpaid_leaves,
                        $row->overtime,
                        $row->total_salary,
                    ));
                }
                break;
            default:
                fputcsv($output, array('Invalid report type'));
        }

        fclose($output);
        exit;
    }

    public function build_daily_report_data($date)
    {
        global $wpdb;
        $timelogs_table = $wpdb->prefix . 'iwms_timelogs';
        $attendance_table = $wpdb->prefix . 'iwms_attendance';
        $projects_table = $wpdb->prefix . 'iwms_projects';

        $time_logs = $wpdb->get_results($wpdb->prepare(
            "SELECT tl.*, u.display_name, p.name as project_name
             FROM $timelogs_table tl
             LEFT JOIN {$wpdb->users} u ON tl.user_id = u.ID
             LEFT JOIN $projects_table p ON tl.project_id = p.id
             WHERE tl.date = %s
             ORDER BY tl.start_time ASC",
            $date
        ));

        $attendance = $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, u.display_name
             FROM $attendance_table a
             LEFT JOIN {$wpdb->users} u ON a.user_id = u.ID
             WHERE a.date = %s
             ORDER BY a.check_in ASC",
            $date
        ));

        return array(
            'time_logs' => $time_logs,
            'attendance' => $attendance,
        );
    }

    public function build_monthly_report_data($month, $year)
    {
        global $wpdb;
        $timelogs_table = $wpdb->prefix . 'iwms_timelogs';
        $attendance_table = $wpdb->prefix . 'iwms_attendance';

        return $wpdb->get_results($wpdb->prepare(
            "SELECT
                u.ID, u.display_name,
                COALESCE(SUM(CASE WHEN tl.billable = 1 THEN tl.total_seconds ELSE 0 END)/3600, 0) as billable_hours,
                COALESCE(SUM(CASE WHEN tl.billable = 0 THEN tl.total_seconds ELSE 0 END)/3600, 0) as non_billable_hours,
                COUNT(DISTINCT tl.date) as working_days,
                COALESCE(AVG(a.total_hours), 0) as avg_daily_hours
             FROM {$wpdb->users} u
             LEFT JOIN $timelogs_table tl ON u.ID = tl.user_id AND MONTH(tl.date) = %d AND YEAR(tl.date) = %d
             LEFT JOIN $attendance_table a ON u.ID = a.user_id AND MONTH(a.date) = %d AND YEAR(a.date) = %d
             WHERE u.ID IN (SELECT DISTINCT user_id FROM $timelogs_table WHERE MONTH(date) = %d AND YEAR(date) = %d)
             GROUP BY u.ID, u.display_name
             ORDER BY u.display_name",
            $month,
            $year,
            $month,
            $year,
            $month,
            $year
        ));
    }

    public function build_project_report_data($month, $year)
    {
        global $wpdb;
        $projects_table = $wpdb->prefix . 'iwms_projects';
        $timelogs_table = $wpdb->prefix . 'iwms_timelogs';

        return $wpdb->get_results($wpdb->prepare(
            "SELECT
                p.id,
                p.name as project_name,
                u.display_name as manager_name,
                p.budget,
                p.estimated_hours,
                COALESCE(SUM(t.total_seconds)/3600, 0) as logged_hours,
                (p.estimated_hours - COALESCE(SUM(t.total_seconds)/3600, 0)) as remaining_hours,
                CASE WHEN p.estimated_hours > 0
                    THEN (COALESCE(SUM(t.total_seconds)/3600, 0) / p.estimated_hours) * 100
                    ELSE 0
                END as burn_rate
             FROM $projects_table p
             LEFT JOIN {$wpdb->users} u ON p.manager_id = u.ID
             LEFT JOIN $timelogs_table t ON p.id = t.project_id AND MONTH(t.date) = %d AND YEAR(t.date) = %d
             GROUP BY p.id, p.name, u.display_name, p.budget, p.estimated_hours
             ORDER BY p.name",
            $month,
            $year
        ));
    }

    public function build_resource_report_data($month, $year)
    {
        global $wpdb;
        $timelogs_table = $wpdb->prefix . 'iwms_timelogs';

        $employees = get_users(array(
            'role__in' => array('iwms_employee', 'iwms_team_lead', 'iwms_project_manager'),
            'fields' => array('ID', 'display_name'),
        ));

        $working_days = $this->count_working_days($month, $year);
        $available_hours = $working_days * 9;
        $results = array();

        foreach ($employees as $employee) {
            $logged_hours = floatval($wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(total_seconds),0)/3600 FROM $timelogs_table
                 WHERE user_id = %d AND MONTH(date) = %d AND YEAR(date) = %d",
                $employee->ID,
                $month,
                $year
            )));

            $utilization = $available_hours > 0 ? ($logged_hours / $available_hours) * 100 : 0;
            $status = 'balanced';
            if ($utilization < 60) {
                $status = 'underutilized';
            } elseif ($utilization > 95) {
                $status = 'overloaded';
            }

            $results[] = (object) array(
                'user_id' => $employee->ID,
                'display_name' => $employee->display_name,
                'available_hours' => $available_hours,
                'logged_hours' => $logged_hours,
                'utilization_percent' => $utilization,
                'capacity_status' => $status,
            );
        }

        return array(
            'working_days' => $working_days,
            'available_hours_per_employee' => $available_hours,
            'employees' => $results,
        );
    }

    public function build_resource_report_data_range($from_date, $to_date)
    {
        if (strtotime($from_date) > strtotime($to_date)) {
            $temp = $from_date;
            $from_date = $to_date;
            $to_date = $temp;
        }

        global $wpdb;
        $timelogs_table = $wpdb->prefix . 'iwms_timelogs';

        $employees = get_users(array(
            'role__in' => array('iwms_employee', 'iwms_team_lead', 'iwms_project_manager'),
            'fields' => array('ID', 'display_name'),
        ));

        $working_days = $this->count_working_days_between($from_date, $to_date);
        $available_hours = $working_days * 9;
        $results = array();

        foreach ($employees as $employee) {
            $logged_hours = floatval($wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(total_seconds),0)/3600 FROM $timelogs_table
                 WHERE user_id = %d AND date BETWEEN %s AND %s",
                $employee->ID,
                $from_date,
                $to_date
            )));

            $utilization = $available_hours > 0 ? ($logged_hours / $available_hours) * 100 : 0;
            $status = 'balanced';
            if ($utilization < 60) {
                $status = 'underutilized';
            } elseif ($utilization > 95) {
                $status = 'overloaded';
            }

            $results[] = (object) array(
                'user_id' => $employee->ID,
                'display_name' => $employee->display_name,
                'available_hours' => $available_hours,
                'logged_hours' => $logged_hours,
                'utilization_percent' => $utilization,
                'capacity_status' => $status,
            );
        }

        return array(
            'working_days' => $working_days,
            'available_hours_per_employee' => $available_hours,
            'employees' => $results,
            'from_date' => $from_date,
            'to_date' => $to_date,
        );
    }

    public function build_payroll_summary_data($month, $year)
    {
        global $wpdb;
        $payroll_table = $wpdb->prefix . 'iwms_payroll';

        return $wpdb->get_results($wpdb->prepare(
            "SELECT p.*, u.display_name
             FROM $payroll_table p
             LEFT JOIN {$wpdb->users} u ON p.user_id = u.ID
             WHERE p.month = %d AND p.year = %d
             ORDER BY u.display_name",
            $month,
            $year
        ));
    }

    private function authorize_reports_request()
    {
        if (!IWMS_Roles::has_capability('iwms_view_reports')) {
            return false;
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce')) {
            return false;
        }

        return true;
    }

    private function authorize_dashboard_request()
    {
        if (!IWMS_Roles::has_capability('iwms_access_dashboard')) {
            return false;
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce')) {
            return false;
        }

        return true;
    }

    private function count_working_days($month, $year)
    {
        $days = 0;
        $total_days = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        global $wpdb;
        $holidays_table = $wpdb->prefix . 'iwms_holidays';
        $holiday_dates = $wpdb->get_col($wpdb->prepare(
            "SELECT date FROM $holidays_table WHERE MONTH(date) = %d AND YEAR(date) = %d",
            $month,
            $year
        ));
        $holiday_lookup = array_flip($holiday_dates);

        for ($day = 1; $day <= $total_days; $day++) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $weekday = intval(gmdate('N', strtotime($date)));
            if ($weekday < 6 && !isset($holiday_lookup[$date])) {
                $days++;
            }
        }

        return $days;
    }

    private function count_working_days_between($from_date, $to_date)
    {
        $days = 0;

        global $wpdb;
        $holidays_table = $wpdb->prefix . 'iwms_holidays';
        $holiday_dates = $wpdb->get_col($wpdb->prepare(
            "SELECT date FROM $holidays_table WHERE date BETWEEN %s AND %s",
            $from_date,
            $to_date
        ));
        $holiday_lookup = array_flip($holiday_dates);

        $cursor = strtotime($from_date);
        $end = strtotime($to_date);
        while ($cursor <= $end) {
            $date = date('Y-m-d', $cursor);
            $weekday = intval(date('N', $cursor));
            if ($weekday < 6 && !isset($holiday_lookup[$date])) {
                $days++;
            }
            $cursor = strtotime('+1 day', $cursor);
        }

        return $days;
    }
}
