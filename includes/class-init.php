<?php
class IWMS_Init
{

    public function __construct()
    {
        $this->load_dependencies();
        $this->init_modules();
    }

    private function load_dependencies()
    {
        require_once IWMS_PATH . 'includes/class-database.php';
        require_once IWMS_PATH . 'includes/class-roles.php';
        require_once IWMS_PATH . 'includes/class-dashboard.php';
        require_once IWMS_PATH . 'includes/class-attendance.php';
        require_once IWMS_PATH . 'includes/class-timetracker.php';
        require_once IWMS_PATH . 'includes/class-projects.php';
        require_once IWMS_PATH . 'includes/class-leaves.php';
        require_once IWMS_PATH . 'includes/class-holidays.php';
        require_once IWMS_PATH . 'includes/class-people.php';
        require_once IWMS_PATH . 'includes/class-timesheets.php';
        require_once IWMS_PATH . 'includes/class-payroll.php';
        require_once IWMS_PATH . 'includes/class-reports.php';
        require_once IWMS_PATH . 'includes/class-api.php';
    }

    private function init_modules()
    {
        $module_classes = array(
            'IWMS_Roles',
            'IWMS_Dashboard',
            'IWMS_Attendance',
            'IWMS_TimeTracker',
            'IWMS_Projects',
            'IWMS_Leaves',
            'IWMS_Holidays',
            'IWMS_People',
            'IWMS_Timesheets',
            'IWMS_Payroll',
            'IWMS_Reports',
            'IWMS_API',
        );

        foreach ($module_classes as $module_class) {
            if (class_exists($module_class)) {
                new $module_class();
            }
        }

        add_action('iwms_auto_logout_attendance', array('IWMS_Attendance', 'auto_logout_check'));
        add_action('iwms_daily_attendance_reconcile', array('IWMS_Attendance', 'reconcile_yesterday'));
    }
}

// Initialize after WordPress is loaded
add_action('plugins_loaded', function() {
    new IWMS_Init();
});
