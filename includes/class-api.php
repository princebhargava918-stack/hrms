<?php

class IWMS_API
{
    public function __construct()
    {
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    public function register_routes()
    {
        register_rest_route('iwms/v1', '/attendance', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'get_attendance'),
            'permission_callback' => array($this, 'can_access_dashboard'),
        ));

        register_rest_route('iwms/v1', '/timelogs', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_timelogs'),
                'permission_callback' => array($this, 'can_access_dashboard'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'create_timelog'),
                'permission_callback' => array($this, 'can_log_time'),
            ),
        ));

        register_rest_route('iwms/v1', '/projects', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'get_projects'),
            'permission_callback' => array($this, 'can_access_dashboard'),
        ));

        register_rest_route('iwms/v1', '/reports', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'get_reports'),
            'permission_callback' => array($this, 'can_view_reports'),
        ));

        register_rest_route('iwms/v1', '/payroll', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'get_payroll'),
            'permission_callback' => array($this, 'can_access_dashboard'),
        ));

        register_rest_route('iwms/v1', '/holidays', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_holidays'),
                'permission_callback' => array($this, 'can_access_dashboard'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'add_holiday'),
                'permission_callback' => array($this, 'can_manage_holidays'),
            ),
        ));

        register_rest_route('iwms/v1', '/timesheets', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_timesheets'),
                'permission_callback' => array($this, 'can_submit_timesheet'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'create_timesheet'),
                'permission_callback' => array($this, 'can_submit_timesheet'),
            ),
        ));

        register_rest_route('iwms/v1', '/people', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'get_people'),
            'permission_callback' => array($this, 'can_view_people'),
        ));

        register_rest_route('iwms/v1', '/announcements', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_announcements'),
                'permission_callback' => array($this, 'can_access_dashboard'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'create_announcement'),
                'permission_callback' => array($this, 'can_manage_announcements'),
            ),
        ));

        register_rest_route('iwms/v1', '/requests', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'get_requests'),
                'permission_callback' => array($this, 'can_submit_request'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'create_request'),
                'permission_callback' => array($this, 'can_submit_request'),
            ),
        ));
    }

    public function can_access_dashboard()
    {
        return is_user_logged_in() && IWMS_Roles::has_capability('iwms_access_dashboard');
    }

    public function can_view_reports()
    {
        return is_user_logged_in() && IWMS_Roles::has_capability('iwms_view_reports');
    }

    public function can_log_time()
    {
        return is_user_logged_in() && IWMS_Roles::has_capability('iwms_log_time');
    }

    public function can_manage_holidays()
    {
        return is_user_logged_in() && IWMS_Roles::has_capability('iwms_manage_holidays');
    }

    public function can_submit_timesheet()
    {
        return is_user_logged_in() && IWMS_Roles::has_capability('iwms_submit_timesheet');
    }

    public function can_view_people()
    {
        return is_user_logged_in() && IWMS_Roles::has_capability('iwms_view_people');
    }

    public function can_manage_announcements()
    {
        return is_user_logged_in() && IWMS_Roles::has_capability('iwms_manage_announcements');
    }

    public function can_submit_request()
    {
        return is_user_logged_in() && IWMS_Roles::has_capability('iwms_submit_requests');
    }

    public function get_attendance($request)
    {
        $user_id = $request->get_param('user_id') ? intval($request->get_param('user_id')) : get_current_user_id();
        $month = $request->get_param('month') ? intval($request->get_param('month')) : intval(current_time('m'));
        $year = $request->get_param('year') ? intval($request->get_param('year')) : intval(current_time('Y'));

        if (!IWMS_Roles::has_capability('iwms_view_reports') && $user_id !== get_current_user_id()) {
            return new WP_Error('unauthorized', 'Unauthorized', array('status' => 403));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_attendance';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND MONTH(date) = %d AND YEAR(date) = %d ORDER BY date DESC",
            $user_id,
            $month,
            $year
        ));

        return new WP_REST_Response($rows, 200);
    }

    public function get_timelogs($request)
    {
        $user_id = $request->get_param('user_id') ? intval($request->get_param('user_id')) : get_current_user_id();
        $month = $request->get_param('month') ? intval($request->get_param('month')) : intval(current_time('m'));
        $year = $request->get_param('year') ? intval($request->get_param('year')) : intval(current_time('Y'));

        if (!IWMS_Roles::has_capability('iwms_view_reports') && $user_id !== get_current_user_id()) {
            return new WP_Error('unauthorized', 'Unauthorized', array('status' => 403));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, p.name as project_name
             FROM $table t
             LEFT JOIN {$wpdb->prefix}iwms_projects p ON p.id = t.project_id
             WHERE t.user_id = %d AND MONTH(t.date) = %d AND YEAR(t.date) = %d
             ORDER BY t.date DESC, t.start_time DESC",
            $user_id,
            $month,
            $year
        ));

        return new WP_REST_Response($rows, 200);
    }

    public function create_timelog($request)
    {
        $user_id = get_current_user_id();
        $project_id = intval($request->get_param('project_id'));
        $task_name = sanitize_text_field($request->get_param('task_name'));
        $description = sanitize_textarea_field($request->get_param('description'));
        $start_time = sanitize_text_field($request->get_param('start_time'));
        $end_time = sanitize_text_field($request->get_param('end_time'));
        $billable = intval($request->get_param('billable'));

        if (!$task_name || !$start_time || !$end_time) {
            return new WP_Error('invalid_payload', 'Missing required fields', array('status' => 400));
        }

        $start_ts = strtotime($start_time);
        $end_ts = strtotime($end_time);
        if ($start_ts === false || $end_ts === false || $start_ts >= $end_ts) {
            return new WP_Error('invalid_time', 'Invalid time range', array('status' => 400));
        }

        $date = gmdate('Y-m-d', $start_ts);
        $seconds = $end_ts - $start_ts;
        if ($seconds > 32400) {
            return new WP_Error('limit_exceeded', 'Cannot log more than 9 hours', array('status' => 400));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';
        $existing = intval($wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds),0) FROM $table WHERE user_id = %d AND date = %s AND status = 'completed'",
            $user_id,
            $date
        )));
        if (($existing + $seconds) > 32400) {
            return new WP_Error('limit_exceeded', 'Daily cap exceeded', array('status' => 400));
        }

        $wpdb->insert($table, array(
            'user_id' => $user_id,
            'project_id' => $project_id,
            'task_name' => $task_name,
            'description' => $description,
            'start_time' => gmdate('Y-m-d H:i:s', $start_ts),
            'end_time' => gmdate('Y-m-d H:i:s', $end_ts),
            'total_seconds' => $seconds,
            'billable' => $billable ? 1 : 0,
            'status' => 'completed',
            'date' => $date,
        ));

        return new WP_REST_Response(array('id' => $wpdb->insert_id, 'message' => 'Created'), 201);
    }

    public function get_projects()
    {
        $user_id = get_current_user_id();
        $role = IWMS_Roles::get_user_role($user_id);

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_projects';

        if (in_array($role, array('administrator', 'iwms_hr_manager'), true)) {
            $rows = $wpdb->get_results("SELECT * FROM $table ORDER BY created_at DESC");
        } else {
            $assignments = $wpdb->prefix . 'iwms_project_assignments';
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.*
                 FROM $table p
                 LEFT JOIN $assignments pa ON p.id = pa.project_id
                 WHERE p.manager_id = %d OR pa.user_id = %d
                 GROUP BY p.id
                 ORDER BY p.created_at DESC",
                $user_id,
                $user_id
            ));
        }

        return new WP_REST_Response($rows, 200);
    }

    public function get_reports($request)
    {
        $type = sanitize_text_field($request->get_param('type'));
        $month = $request->get_param('month') ? intval($request->get_param('month')) : intval(current_time('m'));
        $year = $request->get_param('year') ? intval($request->get_param('year')) : intval(current_time('Y'));
        $date = $request->get_param('date') ? sanitize_text_field($request->get_param('date')) : current_time('Y-m-d');

        $reports = new IWMS_Reports();
        switch ($type) {
            case 'daily':
                $data = $reports->build_daily_report_data($date);
                break;
            case 'project':
                $data = $reports->build_project_report_data($month, $year);
                break;
            case 'resource':
                $data = $reports->build_resource_report_data($month, $year);
                break;
            case 'payroll':
                $data = $reports->build_payroll_summary_data($month, $year);
                break;
            case 'monthly':
            default:
                $data = $reports->build_monthly_report_data($month, $year);
                break;
        }

        return new WP_REST_Response($data, 200);
    }

    public function get_payroll($request)
    {
        $user_id = $request->get_param('user_id') ? intval($request->get_param('user_id')) : get_current_user_id();
        $month = $request->get_param('month') ? intval($request->get_param('month')) : intval(current_time('m'));
        $year = $request->get_param('year') ? intval($request->get_param('year')) : intval(current_time('Y'));

        if (!IWMS_Roles::has_capability('iwms_manage_payroll') && $user_id !== get_current_user_id()) {
            return new WP_Error('unauthorized', 'Unauthorized', array('status' => 403));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_payroll';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND month = %d AND year = %d",
            $user_id,
            $month,
            $year
        ));

        return new WP_REST_Response($rows, 200);
    }

    public function get_holidays($request)
    {
        $year = $request->get_param('year') ? intval($request->get_param('year')) : intval(current_time('Y'));
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_holidays';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE YEAR(date) = %d ORDER BY date ASC",
            $year
        ));
        return new WP_REST_Response($rows, 200);
    }

    public function add_holiday($request)
    {
        $date = sanitize_text_field($request->get_param('date'));
        $name = sanitize_text_field($request->get_param('name'));
        $type = sanitize_text_field($request->get_param('type'));

        if (!$date || !$name) {
            return new WP_Error('invalid_payload', 'Date and name are required', array('status' => 400));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_holidays';
        $wpdb->replace($table, array(
            'date' => $date,
            'name' => $name,
            'type' => $type ? $type : 'holiday',
        ));

        return new WP_REST_Response(array('message' => 'Saved'), 201);
    }

    public function get_timesheets($request)
    {
        $requested_user = $request->get_param('user_id') ? intval($request->get_param('user_id')) : get_current_user_id();
        $current_user = get_current_user_id();
        if ($requested_user !== $current_user && !IWMS_Roles::has_capability('iwms_approve_timesheet')) {
            return new WP_Error('unauthorized', 'Unauthorized', array('status' => 403));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timesheets';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id=%d ORDER BY period_start DESC",
            $requested_user
        ));
        return new WP_REST_Response($rows, 200);
    }

    public function create_timesheet($request)
    {
        $period_start = sanitize_text_field($request->get_param('period_start'));
        $period_end = sanitize_text_field($request->get_param('period_end'));
        if (!$period_start || !$period_end || strtotime($period_start) > strtotime($period_end)) {
            return new WP_Error('invalid_payload', 'Invalid period', array('status' => 400));
        }

        $user_id = get_current_user_id();
        global $wpdb;

        $submitted_hours = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds)/3600,0) FROM {$wpdb->prefix}iwms_timelogs WHERE user_id=%d AND date BETWEEN %s AND %s AND status='completed'",
            $user_id,
            $period_start,
            $period_end
        ));

        $expected_hours = 0;
        for ($cursor = strtotime($period_start); $cursor <= strtotime($period_end); $cursor = strtotime('+1 day', $cursor)) {
            $date = date('Y-m-d', $cursor);
            $weekday = (int) date('N', $cursor);
            if ($weekday >= 6) {
                continue;
            }
            $is_holiday = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}iwms_holidays WHERE date=%s", $date));
            $is_leave = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}iwms_leaves WHERE user_id=%d AND status='approved' AND %s BETWEEN start_date AND end_date", $user_id, $date));
            if ($is_holiday || $is_leave) {
                continue;
            }
            $expected_hours += 9;
        }

        $table = $wpdb->prefix . 'iwms_timesheets';
        $wpdb->replace($table, array(
            'user_id' => $user_id,
            'period_start' => $period_start,
            'period_end' => $period_end,
            'submitted_hours' => round($submitted_hours, 2),
            'expected_hours' => round($expected_hours, 2),
            'pm_status' => 'pending',
            'pm_approved_by' => null,
            'pm_approved_at' => null,
            'pm_comment' => null,
            'regularized_hours' => 0,
            'regularized_by' => null,
            'regularized_at' => null,
            'regularization_reason' => null,
            'final_hours' => round($submitted_hours, 2),
        ));

        return new WP_REST_Response(array('message' => 'Submitted'), 201);
    }

    public function get_people()
    {
        $users = get_users(array(
            'role__in' => array('iwms_hr_manager', 'iwms_project_manager', 'iwms_team_lead', 'iwms_employee', 'iwms_finance_manager'),
            'orderby' => 'display_name',
            'order' => 'ASC',
            'number' => 300,
        ));

        $rows = array();
        foreach ($users as $user) {
            $rows[] = array(
                'id' => $user->ID,
                'display_name' => $user->display_name,
                'email' => $user->user_email,
                'role' => isset($user->roles[0]) ? $user->roles[0] : '',
                'department' => get_user_meta($user->ID, 'iwms_department', true),
                'designation' => get_user_meta($user->ID, 'iwms_job_title', true),
                'manager_id' => intval(get_user_meta($user->ID, 'iwms_manager_id', true)),
            );
        }
        return new WP_REST_Response($rows, 200);
    }

    public function get_announcements()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_announcements';
        $rows = $wpdb->get_results(
            "SELECT a.*, u.display_name
             FROM $table a
             LEFT JOIN {$wpdb->users} u ON u.ID = a.created_by
             ORDER BY a.created_at DESC
             LIMIT 50"
        );
        return new WP_REST_Response($rows, 200);
    }

    public function create_announcement($request)
    {
        $title = sanitize_text_field($request->get_param('title'));
        $message = sanitize_textarea_field($request->get_param('message'));
        $audience = sanitize_text_field($request->get_param('audience'));

        if (!$title || !$message) {
            return new WP_Error('invalid_payload', 'Title and message are required', array('status' => 400));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_announcements';
        $wpdb->insert($table, array(
            'title' => $title,
            'message' => $message,
            'audience' => $audience ? $audience : 'all',
            'created_by' => get_current_user_id(),
        ));

        return new WP_REST_Response(array('message' => 'Published'), 201);
    }

    public function get_requests()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_requests';
        $user_id = get_current_user_id();
        $can_manage = IWMS_Roles::has_capability('iwms_manage_people');

        if ($can_manage) {
            $rows = $wpdb->get_results(
                "SELECT r.*, u.display_name
                 FROM $table r
                 LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
                 ORDER BY r.created_at DESC
                 LIMIT 100"
            );
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT r.*, u.display_name
                 FROM $table r
                 LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
                 WHERE r.user_id = %d
                 ORDER BY r.created_at DESC
                 LIMIT 100",
                $user_id
            ));
        }
        return new WP_REST_Response($rows, 200);
    }

    public function create_request($request)
    {
        $request_type = sanitize_text_field($request->get_param('request_type'));
        $subject = sanitize_text_field($request->get_param('subject'));
        $details = sanitize_textarea_field($request->get_param('details'));
        if (!$subject) {
            return new WP_Error('invalid_payload', 'Subject is required', array('status' => 400));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_requests';
        $wpdb->insert($table, array(
            'user_id' => get_current_user_id(),
            'request_type' => $request_type ? $request_type : 'general',
            'subject' => $subject,
            'details' => $details,
            'status' => 'open',
        ));

        return new WP_REST_Response(array('message' => 'Request submitted'), 201);
    }
}
