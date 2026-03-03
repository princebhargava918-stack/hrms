<?php
require_once '/opt/lampp/htdocs/infosystems/wp-load.php';

if (!function_exists('wp_generate_password')) {
    require_once ABSPATH . 'wp-includes/pluggable.php';
}
if (!function_exists('wp_delete_user')) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
}

if (class_exists('IWMS_Roles')) {
    IWMS_Roles::setup_roles_and_capabilities();
}
if (class_exists('IWMS_Database')) {
    IWMS_Database::create_or_update_tables();
}

global $wpdb;

mt_srand(20260303);

$tables = array(
    'attendance' => $wpdb->prefix . 'iwms_attendance',
    'timelogs' => $wpdb->prefix . 'iwms_timelogs',
    'projects' => $wpdb->prefix . 'iwms_projects',
    'assignments' => $wpdb->prefix . 'iwms_project_assignments',
    'leaves' => $wpdb->prefix . 'iwms_leaves',
    'holidays' => $wpdb->prefix . 'iwms_holidays',
    'payroll' => $wpdb->prefix . 'iwms_payroll',
    'timesheets' => $wpdb->prefix . 'iwms_timesheets',
    'announcements' => $wpdb->prefix . 'iwms_announcements',
    'requests' => $wpdb->prefix . 'iwms_requests',
);

$wpdb->query('SET FOREIGN_KEY_CHECKS=0');
$wpdb->query("TRUNCATE TABLE {$tables['attendance']}");
$wpdb->query("TRUNCATE TABLE {$tables['timelogs']}");
$wpdb->query("TRUNCATE TABLE {$tables['assignments']}");
$wpdb->query("TRUNCATE TABLE {$tables['projects']}");
$wpdb->query("TRUNCATE TABLE {$tables['leaves']}");
$wpdb->query("TRUNCATE TABLE {$tables['holidays']}");
$wpdb->query("TRUNCATE TABLE {$tables['payroll']}");
$wpdb->query("TRUNCATE TABLE {$tables['timesheets']}");
$wpdb->query("TRUNCATE TABLE {$tables['announcements']}");
$wpdb->query("TRUNCATE TABLE {$tables['requests']}");
$wpdb->query('SET FOREIGN_KEY_CHECKS=1');

$delete_patterns = array('iwms_demo_%', 'iwms_seed_%', 'iwms_ex_%');
foreach ($delete_patterns as $pattern) {
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->users} WHERE user_login LIKE %s",
        $pattern
    ));
    foreach ($ids as $id) {
        wp_delete_user((int) $id);
    }
}

$default_password = 'Welcome@123';
$domain = 'infosystems.local';

$team = array(
    array('role' => 'iwms_hr_manager', 'first' => 'Ananya', 'last' => 'Sharma', 'title' => 'HR Manager', 'salary' => 110000, 'rate' => 70),
    array('role' => 'iwms_hr_manager', 'first' => 'Michael', 'last' => 'Reed', 'title' => 'HR Operations Manager', 'salary' => 98000, 'rate' => 64),

    array('role' => 'iwms_finance_manager', 'first' => 'Priya', 'last' => 'Nair', 'title' => 'Finance Manager', 'salary' => 125000, 'rate' => 82),

    array('role' => 'iwms_project_manager', 'first' => 'Daniel', 'last' => 'Lopez', 'title' => 'Senior Project Manager', 'salary' => 118000, 'rate' => 75),
    array('role' => 'iwms_project_manager', 'first' => 'Kavya', 'last' => 'Iyer', 'title' => 'Project Manager', 'salary' => 108000, 'rate' => 68),
    array('role' => 'iwms_project_manager', 'first' => 'Omar', 'last' => 'Hassan', 'title' => 'Project Manager', 'salary' => 104000, 'rate' => 66),

    array('role' => 'iwms_team_lead', 'first' => 'Rohit', 'last' => 'Mehta', 'title' => 'Engineering Team Lead', 'salary' => 98000, 'rate' => 62),
    array('role' => 'iwms_team_lead', 'first' => 'Emily', 'last' => 'Chen', 'title' => 'QA Team Lead', 'salary' => 94000, 'rate' => 58),
    array('role' => 'iwms_team_lead', 'first' => 'Arjun', 'last' => 'Patel', 'title' => 'Platform Team Lead', 'salary' => 97000, 'rate' => 61),
    array('role' => 'iwms_team_lead', 'first' => 'Sophia', 'last' => 'Walker', 'title' => 'UX Team Lead', 'salary' => 92000, 'rate' => 57),

    array('role' => 'iwms_employee', 'first' => 'Aisha', 'last' => 'Khan', 'title' => 'Frontend Engineer', 'salary' => 78000, 'rate' => 46),
    array('role' => 'iwms_employee', 'first' => 'Liam', 'last' => 'Brooks', 'title' => 'Backend Engineer', 'salary' => 82000, 'rate' => 49),
    array('role' => 'iwms_employee', 'first' => 'Nina', 'last' => 'Desai', 'title' => 'QA Engineer', 'salary' => 73000, 'rate' => 43),
    array('role' => 'iwms_employee', 'first' => 'Harsh', 'last' => 'Agarwal', 'title' => 'DevOps Engineer', 'salary' => 86000, 'rate' => 52),
    array('role' => 'iwms_employee', 'first' => 'Maya', 'last' => 'Singh', 'title' => 'Business Analyst', 'salary' => 76000, 'rate' => 44),
    array('role' => 'iwms_employee', 'first' => 'Noah', 'last' => 'Turner', 'title' => 'Data Analyst', 'salary' => 79000, 'rate' => 47),
    array('role' => 'iwms_employee', 'first' => 'Ishita', 'last' => 'Rao', 'title' => 'UI Designer', 'salary' => 74000, 'rate' => 42),
    array('role' => 'iwms_employee', 'first' => 'Ethan', 'last' => 'Cole', 'title' => 'Support Engineer', 'salary' => 68000, 'rate' => 39),
    array('role' => 'iwms_employee', 'first' => 'Fatima', 'last' => 'Ali', 'title' => 'Automation Engineer', 'salary' => 81000, 'rate' => 48),
    array('role' => 'iwms_employee', 'first' => 'Jacob', 'last' => 'Morris', 'title' => 'Implementation Consultant', 'salary' => 77000, 'rate' => 45),
    array('role' => 'iwms_employee', 'first' => 'Riya', 'last' => 'Bose', 'title' => 'Product Analyst', 'salary' => 75000, 'rate' => 43),
    array('role' => 'iwms_employee', 'first' => 'Lucas', 'last' => 'Green', 'title' => 'Full Stack Engineer', 'salary' => 84000, 'rate' => 50),
    array('role' => 'iwms_employee', 'first' => 'Pooja', 'last' => 'Verma', 'title' => 'HR Executive', 'salary' => 67000, 'rate' => 36),
    array('role' => 'iwms_employee', 'first' => 'Ryan', 'last' => 'Scott', 'title' => 'Quality Analyst', 'salary' => 71000, 'rate' => 41),
    array('role' => 'iwms_employee', 'first' => 'Sneha', 'last' => 'Kapoor', 'title' => 'Training Specialist', 'salary' => 69000, 'rate' => 38),
);

$users_by_role = array();
$all_user_ids = array();
$user_counter = 1;

foreach ($team as $member) {
    $login = 'iwms_seed_' . strtolower($member['first']) . '.' . strtolower($member['last']);
    $email = strtolower($member['first']) . '.' . strtolower($member['last']) . '@' . $domain;
    $display = $member['first'] . ' ' . $member['last'];

    $existing = get_user_by('login', $login);
    if ($existing) {
        $user_id = (int) $existing->ID;
        $user = new WP_User($user_id);
        $user->set_role($member['role']);

        wp_update_user(array(
            'ID' => $user_id,
            'display_name' => $display,
            'first_name' => $member['first'],
            'last_name' => $member['last'],
            'user_email' => $email,
        ));
    } else {
        $user_id = wp_insert_user(array(
            'user_login' => $login,
            'user_pass' => $default_password,
            'user_email' => $email,
            'display_name' => $display,
            'first_name' => $member['first'],
            'last_name' => $member['last'],
            'role' => $member['role'],
        ));

        if (is_wp_error($user_id)) {
            continue;
        }

        $user_counter++;
    }

    update_user_meta($user_id, 'iwms_job_title', $member['title']);
    update_user_meta($user_id, 'iwms_monthly_salary', $member['salary']);
    update_user_meta($user_id, 'iwms_base_salary', $member['salary']);
    update_user_meta($user_id, 'iwms_hourly_rate', $member['rate']);

    $users_by_role[$member['role']][] = (int) $user_id;
    $all_user_ids[] = (int) $user_id;
}

$project_catalog = array(
    array(
        'name' => 'ERP Rollout - Manufacturing Division',
        'budget' => 420000,
        'estimated_hours' => 2400,
        'description' => 'Implementation of integrated HR, payroll, and attendance workflows for manufacturing unit.',
        'status' => 'active',
        'start_offset' => '-90 days',
        'end_offset' => '+120 days',
    ),
    array(
        'name' => 'Customer Support Portal Revamp',
        'budget' => 215000,
        'estimated_hours' => 1450,
        'description' => 'UI modernization and SLA automation for customer support operations.',
        'status' => 'active',
        'start_offset' => '-70 days',
        'end_offset' => '+95 days',
    ),
    array(
        'name' => 'Sales Mobility App (Field Team)',
        'budget' => 310000,
        'estimated_hours' => 1800,
        'description' => 'Mobile application for field sales visits, lead updates, and geo attendance sync.',
        'status' => 'active',
        'start_offset' => '-55 days',
        'end_offset' => '+140 days',
    ),
    array(
        'name' => 'Workforce Analytics Data Lake',
        'budget' => 270000,
        'estimated_hours' => 1600,
        'description' => 'Unified reporting layer for utilization, payroll trends, and project burn rate metrics.',
        'status' => 'planning',
        'start_offset' => '-20 days',
        'end_offset' => '+160 days',
    ),
    array(
        'name' => 'Employee Learning Management Platform',
        'budget' => 195000,
        'estimated_hours' => 1250,
        'description' => 'Internal LMS with course tracking, assessments, and compliance reminders.',
        'status' => 'active',
        'start_offset' => '-45 days',
        'end_offset' => '+110 days',
    ),
    array(
        'name' => 'Payroll Compliance Automation 2026',
        'budget' => 165000,
        'estimated_hours' => 980,
        'description' => 'Automated statutory calculations and monthly compliance export pipeline.',
        'status' => 'active',
        'start_offset' => '-35 days',
        'end_offset' => '+90 days',
    ),
    array(
        'name' => 'Internal IT Helpdesk Optimization',
        'budget' => 98000,
        'estimated_hours' => 600,
        'description' => 'Service desk triage workflow, knowledge base cleanup, and response time analytics.',
        'status' => 'active',
        'start_offset' => '-50 days',
        'end_offset' => '+75 days',
    ),
);

$project_ids = array();
$assignment_map = array();
$project_managers = $users_by_role['iwms_project_manager'];
$team_members = array_merge($users_by_role['iwms_team_lead'], $users_by_role['iwms_employee']);

foreach ($users_by_role['iwms_employee'] as $idx => $uid) {
    update_user_meta($uid, 'iwms_department', ($idx % 3 === 0 ? 'Engineering' : ($idx % 3 === 1 ? 'Operations' : 'Quality')));
    update_user_meta($uid, 'iwms_manager_id', $users_by_role['iwms_team_lead'][$idx % count($users_by_role['iwms_team_lead'])]);
}
foreach ($users_by_role['iwms_team_lead'] as $idx => $uid) {
    update_user_meta($uid, 'iwms_department', 'Engineering');
    update_user_meta($uid, 'iwms_manager_id', $users_by_role['iwms_project_manager'][$idx % count($users_by_role['iwms_project_manager'])]);
}
foreach ($users_by_role['iwms_project_manager'] as $uid) {
    update_user_meta($uid, 'iwms_department', 'Delivery');
}
foreach ($users_by_role['iwms_hr_manager'] as $uid) {
    update_user_meta($uid, 'iwms_department', 'Human Resources');
}
foreach ($users_by_role['iwms_finance_manager'] as $uid) {
    update_user_meta($uid, 'iwms_department', 'Finance');
}

foreach ($project_catalog as $index => $project) {
    $manager_id = $project_managers[$index % count($project_managers)];

    $wpdb->insert($tables['projects'], array(
        'name' => $project['name'],
        'manager_id' => $manager_id,
        'budget' => $project['budget'],
        'estimated_hours' => $project['estimated_hours'],
        'description' => $project['description'],
        'start_date' => date('Y-m-d', strtotime($project['start_offset'])),
        'end_date' => date('Y-m-d', strtotime($project['end_offset'])),
        'status' => $project['status'],
    ));

    $project_id = (int) $wpdb->insert_id;
    $project_ids[] = $project_id;

    $wpdb->replace($tables['assignments'], array(
        'project_id' => $project_id,
        'user_id' => $manager_id,
    ));
    $assignment_map[$manager_id][] = $project_id;

    $pool = $team_members;
    shuffle($pool);
    $pick_count = mt_rand(6, 10);
    $assigned = array_slice($pool, 0, $pick_count);

    foreach ($assigned as $uid) {
        $wpdb->replace($tables['assignments'], array(
            'project_id' => $project_id,
            'user_id' => $uid,
        ));
        $assignment_map[$uid][] = $project_id;
    }
}

$holiday_rows = array(
    array('date' => date('Y') . '-01-01', 'name' => 'New Year Day', 'type' => 'national'),
    array('date' => date('Y') . '-01-26', 'name' => 'Republic Day', 'type' => 'national'),
    array('date' => date('Y') . '-03-29', 'name' => 'Good Friday', 'type' => 'national'),
    array('date' => date('Y') . '-08-15', 'name' => 'Independence Day', 'type' => 'national'),
    array('date' => date('Y') . '-10-02', 'name' => 'Gandhi Jayanti', 'type' => 'national'),
    array('date' => date('Y') . '-10-24', 'name' => 'Diwali', 'type' => 'festival'),
    array('date' => date('Y') . '-12-25', 'name' => 'Christmas Day', 'type' => 'national'),
);

$holiday_map = array();
foreach ($holiday_rows as $holiday) {
    $wpdb->insert($tables['holidays'], $holiday);
    $holiday_map[$holiday['date']] = true;
}

$leave_types = array('paid', 'sick', 'casual', 'unpaid');
$employees_for_leave = array_merge($users_by_role['iwms_employee'], $users_by_role['iwms_team_lead']);
$approvers = array_merge($users_by_role['iwms_project_manager'], $users_by_role['iwms_hr_manager']);
$approved_leave_days = array();

for ($i = 0; $i < 36; $i++) {
    $user_id = $employees_for_leave[array_rand($employees_for_leave)];
    $start = date('Y-m-d', strtotime('-' . mt_rand(5, 70) . ' days'));
    $duration = mt_rand(1, 3);
    $end = date('Y-m-d', strtotime($start . ' +' . ($duration - 1) . ' days'));

    $roll = mt_rand(1, 100);
    $status = ($roll <= 58) ? 'approved' : (($roll <= 84) ? 'pending' : 'rejected');
    $manager_status = ($status === 'pending') ? 'pending' : (($status === 'approved') ? 'approved' : 'rejected');
    $hr_status = ($status === 'approved') ? 'approved' : (($status === 'rejected') ? 'rejected' : 'pending');

    $wpdb->insert($tables['leaves'], array(
        'user_id' => $user_id,
        'leave_type' => $leave_types[array_rand($leave_types)],
        'start_date' => $start,
        'end_date' => $end,
        'reason' => 'Scheduled leave request for personal/medical/family activity.',
        'status' => $status,
        'manager_status' => $manager_status,
        'hr_status' => $hr_status,
        'approved_by' => ($status === 'pending') ? null : $approvers[array_rand($approvers)],
        'approved_at' => ($status === 'pending') ? null : date('Y-m-d H:i:s', strtotime($start . ' -1 day')),
        'created_at' => date('Y-m-d H:i:s', strtotime($start . ' -3 days')),
    ));

    if ($status === 'approved') {
        $cursor = strtotime($start);
        $end_ts = strtotime($end);
        while ($cursor <= $end_ts) {
            $approved_leave_days[$user_id][date('Y-m-d', $cursor)] = true;
            $cursor = strtotime('+1 day', $cursor);
        }
    }
}

$work_users = array_merge($users_by_role['iwms_project_manager'], $users_by_role['iwms_team_lead'], $users_by_role['iwms_employee']);
$task_names = array(
    'Requirement Analysis',
    'Sprint Planning',
    'API Development',
    'Frontend Implementation',
    'Test Case Execution',
    'Defect Fixing',
    'Deployment Preparation',
    'Client Review Call',
    'Documentation Update',
    'Performance Optimization'
);

for ($day = 0; $day < 55; $day++) {
    $date = date('Y-m-d', strtotime('-' . $day . ' days'));
    $weekday = (int) date('N', strtotime($date));

    foreach ($work_users as $user_id) {
        if ($weekday >= 6) {
            continue;
        }

        if (isset($holiday_map[$date])) {
            $wpdb->insert($tables['attendance'], array(
                'user_id' => $user_id,
                'date' => $date,
                'total_hours' => 0,
                'status' => 'holiday',
            ));
            continue;
        }

        if (!empty($approved_leave_days[$user_id][$date])) {
            $wpdb->insert($tables['attendance'], array(
                'user_id' => $user_id,
                'date' => $date,
                'total_hours' => 0,
                'status' => 'leave',
            ));
            continue;
        }

        $work_roll = mt_rand(1, 100);
        if ($work_roll <= 9) {
            $wpdb->insert($tables['attendance'], array(
                'user_id' => $user_id,
                'date' => $date,
                'total_hours' => 0,
                'status' => 'absent',
            ));
            continue;
        }

        $in_hour = mt_rand(8, 10);
        $in_min = (mt_rand(0, 1) === 1) ? 0 : 30;
        $check_in = sprintf('%s %02d:%02d:00', $date, $in_hour, $in_min);

        $worked_hours = round(mt_rand(26, 36) / 4, 2);
        $is_auto = $worked_hours >= 8.95;
        $seconds = (int) round(min($worked_hours, 9.0) * 3600);
        $check_out = date('Y-m-d H:i:s', strtotime($check_in) + $seconds);

        $wpdb->insert($tables['attendance'], array(
            'user_id' => $user_id,
            'date' => $date,
            'check_in' => $check_in,
            'check_out' => $check_out,
            'total_hours' => min($worked_hours, 9.0),
            'status' => $is_auto ? 'auto_logout' : 'present',
        ));

        if (empty($assignment_map[$user_id])) {
            continue;
        }

        $remaining = min($worked_hours, 9.0) - round(mt_rand(0, 2) / 4, 2);
        $segment_count = mt_rand(2, 4);
        $cursor_ts = strtotime($check_in);

        for ($seg = 1; $seg <= $segment_count; $seg++) {
            if ($remaining <= 0.25) {
                break;
            }

            $max_segment = min(3.0, $remaining);
            $segment_hours = ($seg === $segment_count) ? $remaining : round(mt_rand(2, (int) max(2, floor($max_segment * 4))) / 4, 2);
            $segment_hours = max(0.5, min($segment_hours, $remaining));

            $start_ts = $cursor_ts + mt_rand(120, 600);
            $duration_sec = (int) round($segment_hours * 3600);
            $end_ts = $start_ts + $duration_sec;

            $project_pool = array_values(array_unique($assignment_map[$user_id]));
            $project_id = $project_pool[array_rand($project_pool)];

            $wpdb->insert($tables['timelogs'], array(
                'user_id' => $user_id,
                'project_id' => $project_id,
                'task_name' => $task_names[array_rand($task_names)],
                'description' => 'Planned project activity executed during regular sprint cycle.',
                'start_time' => date('Y-m-d H:i:s', $start_ts),
                'end_time' => date('Y-m-d H:i:s', $end_ts),
                'total_seconds' => $duration_sec,
                'billable' => (mt_rand(1, 100) <= 72) ? 1 : 0,
                'status' => 'completed',
                'date' => $date,
                'created_at' => date('Y-m-d H:i:s', $start_ts),
            ));

            $remaining -= $segment_hours;
            $cursor_ts = $end_ts;
        }
    }
}

$payroll_users = array_merge(
    $users_by_role['iwms_employee'],
    $users_by_role['iwms_team_lead'],
    $users_by_role['iwms_project_manager'],
    $users_by_role['iwms_hr_manager'],
    $users_by_role['iwms_finance_manager']
);

$months = array(
    array((int) date('n'), (int) date('Y')),
    array((int) date('n', strtotime('-1 month')), (int) date('Y', strtotime('-1 month'))),
    array((int) date('n', strtotime('-2 month')), (int) date('Y', strtotime('-2 month'))),
);

foreach ($payroll_users as $user_id) {
    $base_salary = (float) get_user_meta($user_id, 'iwms_base_salary', true);
    $hourly_rate = (float) get_user_meta($user_id, 'iwms_hourly_rate', true);

    foreach ($months as $month_pair) {
        $m = $month_pair[0];
        $y = $month_pair[1];

        $billable_hours = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds)/3600,0) FROM {$tables['timelogs']} WHERE user_id=%d AND billable=1 AND MONTH(date)=%d AND YEAR(date)=%d",
            $user_id,
            $m,
            $y
        ));

        $total_hours = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds)/3600,0) FROM {$tables['timelogs']} WHERE user_id=%d AND MONTH(date)=%d AND YEAR(date)=%d",
            $user_id,
            $m,
            $y
        ));

        $unpaid_leaves = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$tables['leaves']} WHERE user_id=%d AND leave_type='unpaid' AND status='approved' AND ((MONTH(start_date)=%d AND YEAR(start_date)=%d) OR (MONTH(end_date)=%d AND YEAR(end_date)=%d))",
            $user_id,
            $m,
            $y,
            $m,
            $y
        ));

        $overtime = max(0, $total_hours - 160);
        $total_salary = $base_salary + ($billable_hours * $hourly_rate) - ($unpaid_leaves * ($base_salary / 30)) + ($overtime * ($hourly_rate * 1.5));

        $wpdb->replace($tables['payroll'], array(
            'user_id' => $user_id,
            'month' => $m,
            'year' => $y,
            'base_salary' => round($base_salary, 2),
            'billable_hours' => round($billable_hours, 2),
            'hourly_rate' => round($hourly_rate, 2),
            'unpaid_leaves' => $unpaid_leaves,
            'overtime' => round($overtime, 2),
            'total_salary' => round($total_salary, 2),
            'generated_at' => current_time('mysql'),
        ));
    }
}

$timesheet_users = array_merge(
    $users_by_role['iwms_employee'],
    $users_by_role['iwms_team_lead'],
    $users_by_role['iwms_project_manager']
);

$hr_approvers = $users_by_role['iwms_hr_manager'];
$pm_approvers = $users_by_role['iwms_project_manager'];

for ($week = 0; $week < 6; $week++) {
    $week_start = date('Y-m-d', strtotime('monday this week -' . $week . ' week'));
    $week_end = date('Y-m-d', strtotime($week_start . ' +4 day'));

    foreach ($timesheet_users as $user_id) {
        $submitted = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds)/3600,0) FROM {$tables['timelogs']} WHERE user_id=%d AND date BETWEEN %s AND %s AND status='completed'",
            $user_id,
            $week_start,
            $week_end
        ));

        $expected = 0;
        for ($cursor = strtotime($week_start); $cursor <= strtotime($week_end); $cursor = strtotime('+1 day', $cursor)) {
            $date = date('Y-m-d', $cursor);
            $weekday = (int) date('N', $cursor);
            if ($weekday >= 6) {
                continue;
            }
            $is_holiday = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tables['holidays']} WHERE date=%s", $date));
            $is_leave = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables['leaves']} WHERE user_id=%d AND status='approved' AND %s BETWEEN start_date AND end_date",
                $user_id,
                $date
            ));
            if ($is_holiday || $is_leave) {
                continue;
            }
            $expected += 9;
        }

        $roll = mt_rand(1, 100);
        $pm_status = ($roll <= 70) ? 'approved' : (($roll <= 88) ? 'pending' : 'rejected');
        $shortfall = max(0, $expected - $submitted);
        $regularized = 0;

        if ($pm_status === 'approved' && $shortfall > 0 && mt_rand(1, 100) <= 45) {
            $regularized = round(min($shortfall, mt_rand(1, max(1, (int) ($shortfall * 4))) / 4), 2);
        }

        $wpdb->insert($tables['timesheets'], array(
            'user_id' => $user_id,
            'period_start' => $week_start,
            'period_end' => $week_end,
            'submitted_hours' => round($submitted, 2),
            'expected_hours' => round($expected, 2),
            'pm_status' => $pm_status,
            'pm_approved_by' => ($pm_status === 'pending' ? null : $pm_approvers[array_rand($pm_approvers)]),
            'pm_approved_at' => ($pm_status === 'pending' ? null : date('Y-m-d H:i:s', strtotime($week_end . ' +1 day 18:00:00'))),
            'pm_comment' => ($pm_status === 'approved' ? 'Reviewed and approved.' : ($pm_status === 'rejected' ? 'Missing task breakdown. Please resubmit.' : null)),
            'regularized_hours' => $regularized,
            'regularized_by' => ($regularized > 0 ? $hr_approvers[array_rand($hr_approvers)] : null),
            'regularized_at' => ($regularized > 0 ? date('Y-m-d H:i:s', strtotime($week_end . ' +2 day 11:00:00')) : null),
            'regularization_reason' => ($regularized > 0 ? 'Client workshop, mentoring, and internal operational support hours regularized.' : null),
            'final_hours' => round($submitted + $regularized, 2),
            'created_at' => date('Y-m-d H:i:s', strtotime($week_end . ' +1 day 09:00:00')),
        ));
    }
}

$announcements = array(
    array('title' => 'Q2 Performance Cycle Started', 'message' => 'Managers must complete goal calibration by Friday.', 'audience' => 'managers'),
    array('title' => 'Payroll Cutoff Reminder', 'message' => 'All timesheets should be verified before the 28th.', 'audience' => 'all'),
    array('title' => 'Holiday Notice', 'message' => 'Office will remain closed on the upcoming festival holiday.', 'audience' => 'all'),
    array('title' => 'Policy Update', 'message' => 'Remote work policy document has been updated in employee files.', 'audience' => 'all'),
);
foreach ($announcements as $a) {
    $wpdb->insert($tables['announcements'], array(
        'title' => $a['title'],
        'message' => $a['message'],
        'audience' => $a['audience'],
        'created_by' => $users_by_role['iwms_hr_manager'][0],
        'created_at' => current_time('mysql'),
    ));
}

$request_types = array('general', 'attendance_regularization', 'leave_correction', 'timesheet_correction', 'payroll_query');
for ($i = 0; $i < 24; $i++) {
    $requester = $timesheet_users[$i % count($timesheet_users)];
    $status_roll = mt_rand(1, 100);
    $status = ($status_roll <= 45 ? 'open' : ($status_roll <= 75 ? 'in_progress' : 'closed'));
    $wpdb->insert($tables['requests'], array(
        'user_id' => $requester,
        'request_type' => $request_types[$i % count($request_types)],
        'subject' => 'Employee request #' . ($i + 1),
        'details' => 'Request detail for workflow testing and SLA tracking.',
        'status' => $status,
        'handled_by' => ($status === 'open' ? null : $users_by_role['iwms_hr_manager'][0]),
        'handled_note' => ($status === 'open' ? null : 'Reviewed and updated by HR desk.'),
        'created_at' => date('Y-m-d H:i:s', strtotime('-' . mt_rand(1, 25) . ' days')),
    ));
}

$counts = array();
foreach ($tables as $key => $table_name) {
    $counts[$key] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");
}

$seed_users_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'iwms_seed_%'");

echo "IWMS realistic seed completed\n";
echo "Login password for seeded users: {$default_password}\n";
echo "seed_users: {$seed_users_count}\n";
foreach ($counts as $k => $v) {
    echo $k . ': ' . $v . "\n";
}
