<?php

class IWMS_Database
{
    public static function activate()
    {
        self::create_or_update_tables();
        self::schedule_events();
    }

    public static function deactivate()
    {
        self::unschedule_events();
    }

    public static function schedule_events()
    {
        if (!wp_next_scheduled('iwms_auto_logout_attendance')) {
            wp_schedule_event(time(), 'hourly', 'iwms_auto_logout_attendance');
        }

        if (!wp_next_scheduled('iwms_daily_attendance_reconcile')) {
            wp_schedule_event(time(), 'daily', 'iwms_daily_attendance_reconcile');
        }
    }

    public static function unschedule_events()
    {
        $auto_logout_ts = wp_next_scheduled('iwms_auto_logout_attendance');
        if ($auto_logout_ts) {
            wp_unschedule_event($auto_logout_ts, 'iwms_auto_logout_attendance');
        }

        $daily_reconcile_ts = wp_next_scheduled('iwms_daily_attendance_reconcile');
        if ($daily_reconcile_ts) {
            wp_unschedule_event($daily_reconcile_ts, 'iwms_daily_attendance_reconcile');
        }

        $auto_stop_timers_ts = wp_next_scheduled('iwms_auto_stop_timers');
        if ($auto_stop_timers_ts) {
            wp_unschedule_event($auto_stop_timers_ts, 'iwms_auto_stop_timers');
        }
    }

    public static function create_or_update_tables()
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table_attendance = $wpdb->prefix . 'iwms_attendance';
        $sql_attendance = "CREATE TABLE $table_attendance (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            date date NOT NULL,
            check_in datetime DEFAULT NULL,
            check_out datetime DEFAULT NULL,
            total_hours decimal(5,2) DEFAULT 0,
            status varchar(20) DEFAULT 'present',
            PRIMARY KEY (id),
            UNIQUE KEY user_date (user_id, date),
            KEY idx_date_status (date, status)
        ) $charset_collate;";

        $table_timelogs = $wpdb->prefix . 'iwms_timelogs';
        $sql_timelogs = "CREATE TABLE $table_timelogs (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            project_id mediumint(9) DEFAULT NULL,
            task_name varchar(255) NOT NULL,
            description text,
            start_time datetime NOT NULL,
            end_time datetime DEFAULT NULL,
            total_seconds int(11) DEFAULT 0,
            billable tinyint(1) DEFAULT 0,
            status varchar(20) DEFAULT 'completed',
            date date NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_user_date (user_id, date),
            KEY idx_user_status (user_id, status),
            KEY idx_project_date (project_id, date)
        ) $charset_collate;";

        $table_projects = $wpdb->prefix . 'iwms_projects';
        $sql_projects = "CREATE TABLE $table_projects (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            manager_id bigint(20) NOT NULL,
            budget decimal(10,2) DEFAULT 0,
            estimated_hours decimal(6,2) DEFAULT 0,
            description text,
            start_date date DEFAULT NULL,
            end_date date DEFAULT NULL,
            status varchar(20) DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_manager_status (manager_id, status)
        ) $charset_collate;";

        $table_assignments = $wpdb->prefix . 'iwms_project_assignments';
        $sql_assignments = "CREATE TABLE $table_assignments (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            project_id mediumint(9) NOT NULL,
            user_id bigint(20) NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY project_user (project_id, user_id),
            KEY idx_user_project (user_id, project_id)
        ) $charset_collate;";

        $table_leaves = $wpdb->prefix . 'iwms_leaves';
        $sql_leaves = "CREATE TABLE $table_leaves (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            leave_type varchar(50) NOT NULL,
            start_date date NOT NULL,
            end_date date NOT NULL,
            reason text,
            status varchar(20) DEFAULT 'pending',
            manager_status varchar(20) DEFAULT 'pending',
            hr_status varchar(20) DEFAULT 'pending',
            approved_by bigint(20) DEFAULT NULL,
            approved_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_user_status_dates (user_id, status, start_date, end_date)
        ) $charset_collate;";

        $table_holidays = $wpdb->prefix . 'iwms_holidays';
        $sql_holidays = "CREATE TABLE $table_holidays (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            date date NOT NULL,
            name varchar(255) NOT NULL,
            type varchar(50) DEFAULT 'holiday',
            PRIMARY KEY (id),
            UNIQUE KEY holiday_date (date)
        ) $charset_collate;";

        $table_payroll = $wpdb->prefix . 'iwms_payroll';
        $sql_payroll = "CREATE TABLE $table_payroll (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            month int(2) NOT NULL,
            year int(4) NOT NULL,
            base_salary decimal(10,2) DEFAULT 0,
            present_days decimal(5,2) DEFAULT 0,
            working_days decimal(5,2) DEFAULT 0,
            billable_hours decimal(6,2) DEFAULT 0,
            hourly_rate decimal(8,2) DEFAULT 0,
            unpaid_leaves int(3) DEFAULT 0,
            overtime decimal(6,2) DEFAULT 0,
            total_salary decimal(10,2) DEFAULT 0,
            generated_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_month_year (user_id, month, year),
            KEY idx_month_year (month, year)
        ) $charset_collate;";

        $table_timesheets = $wpdb->prefix . 'iwms_timesheets';
        $sql_timesheets = "CREATE TABLE $table_timesheets (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            period_start date NOT NULL,
            period_end date NOT NULL,
            submitted_hours decimal(6,2) DEFAULT 0,
            expected_hours decimal(6,2) DEFAULT 0,
            pm_status varchar(20) DEFAULT 'pending',
            pm_approved_by bigint(20) DEFAULT NULL,
            pm_approved_at datetime DEFAULT NULL,
            pm_comment text,
            regularized_hours decimal(6,2) DEFAULT 0,
            regularized_by bigint(20) DEFAULT NULL,
            regularized_at datetime DEFAULT NULL,
            regularization_reason text,
            final_hours decimal(6,2) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_period (user_id, period_start, period_end),
            KEY idx_pm_status (pm_status),
            KEY idx_period (period_start, period_end)
        ) $charset_collate;";

        $table_announcements = $wpdb->prefix . 'iwms_announcements';
        $sql_announcements = "CREATE TABLE $table_announcements (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL,
            message text NOT NULL,
            audience varchar(100) DEFAULT 'all',
            created_by bigint(20) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_created_at (created_at)
        ) $charset_collate;";

        $table_requests = $wpdb->prefix . 'iwms_requests';
        $sql_requests = "CREATE TABLE $table_requests (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            request_type varchar(100) NOT NULL,
            subject varchar(255) NOT NULL,
            details text,
            status varchar(20) DEFAULT 'open',
            handled_by bigint(20) DEFAULT NULL,
            handled_note text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_user_status (user_id, status),
            KEY idx_created_at (created_at)
        ) $charset_collate;";

        dbDelta($sql_attendance);
        dbDelta($sql_timelogs);
        dbDelta($sql_projects);
        dbDelta($sql_assignments);
        dbDelta($sql_leaves);
        dbDelta($sql_holidays);
        dbDelta($sql_payroll);
        dbDelta($sql_timesheets);
        dbDelta($sql_announcements);
        dbDelta($sql_requests);
    }
}
