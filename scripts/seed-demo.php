<?php
require_once '/opt/lampp/htdocs/infosystems/wp-load.php';

if (!function_exists('wp_generate_password')) {
    require_once ABSPATH . 'wp-includes/pluggable.php';
}

if (class_exists('IWMS_Roles')) {
    IWMS_Roles::setup_roles_and_capabilities();
}
if (class_exists('IWMS_Database')) {
    IWMS_Database::create_or_update_tables();
}

global $wpdb;

function iwms_seed_has_column($table, $column) {
    global $wpdb;
    $col = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", $column));
    return !empty($col);
}

function iwms_seed_rand_hours($min = 1.25, $max = 8.75) {
    return round(mt_rand((int)($min*4), (int)($max*4)) / 4, 2);
}

function iwms_seed_pick($arr) {
    return $arr[array_rand($arr)];
}

mt_srand(42);

$users_table = $wpdb->users;
$roles = array(
    'iwms_hr_manager' => array('count' => 2, 'prefix' => 'hr', 'name' => 'HR Manager'),
    'iwms_project_manager' => array('count' => 3, 'prefix' => 'pm', 'name' => 'Project Manager'),
    'iwms_team_lead' => array('count' => 4, 'prefix' => 'lead', 'name' => 'Team Lead'),
    'iwms_employee' => array('count' => 24, 'prefix' => 'emp', 'name' => 'Employee'),
    'iwms_finance_manager' => array('count' => 1, 'prefix' => 'fin', 'name' => 'Finance Manager'),
);

$domain = 'example.local';
$default_password = 'Demo@12345';
$seeded_users = array();

foreach ($roles as $role_slug => $meta) {
    for ($i = 1; $i <= $meta['count']; $i++) {
        $login = 'iwms_demo_' . $meta['prefix'] . $i;
        $email = $login . '@' . $domain;
        $display = 'Demo ' . $meta['name'] . ' ' . $i;

        $existing = get_user_by('login', $login);
        if ($existing) {
            $user_id = $existing->ID;
            $user = new WP_User($user_id);
            $user->set_role($role_slug);
            wp_update_user(array(
                'ID' => $user_id,
                'display_name' => $display,
                'first_name' => 'Demo',
                'last_name' => $meta['name'] . ' ' . $i,
                'user_email' => $email,
            ));
        } else {
            $user_id = wp_insert_user(array(
                'user_login' => $login,
                'user_pass' => $default_password,
                'user_email' => $email,
                'display_name' => $display,
                'first_name' => 'Demo',
                'last_name' => $meta['name'] . ' ' . $i,
                'role' => $role_slug,
            ));
            if (is_wp_error($user_id)) {
                continue;
            }
        }

        if ($role_slug === 'iwms_employee' || $role_slug === 'iwms_team_lead' || $role_slug === 'iwms_project_manager') {
            update_user_meta($user_id, 'iwms_base_salary', mt_rand(30000, 90000));
            update_user_meta($user_id, 'iwms_hourly_rate', mt_rand(20, 85));
        } elseif ($role_slug === 'iwms_hr_manager' || $role_slug === 'iwms_finance_manager') {
            update_user_meta($user_id, 'iwms_base_salary', mt_rand(60000, 120000));
            update_user_meta($user_id, 'iwms_hourly_rate', mt_rand(40, 90));
        }

        $seeded_users[$role_slug][] = $user_id;
    }
}

$projects_table = $wpdb->prefix . 'iwms_projects';
$assign_table = $wpdb->prefix . 'iwms_project_assignments';
$timelogs_table = $wpdb->prefix . 'iwms_timelogs';
$attendance_table = $wpdb->prefix . 'iwms_attendance';
$leaves_table = $wpdb->prefix . 'iwms_leaves';
$holidays_table = $wpdb->prefix . 'iwms_holidays';
$payroll_table = $wpdb->prefix . 'iwms_payroll';

$demo_projects = $wpdb->get_results("SELECT id FROM {$projects_table} WHERE name LIKE 'Demo Project %'");
$demo_project_ids = array_map(fn($r)=>(int)$r->id, $demo_projects);
if (!empty($demo_project_ids)) {
    $ids = implode(',', array_map('intval', $demo_project_ids));
    $wpdb->query("DELETE FROM {$assign_table} WHERE project_id IN ({$ids})");
    $wpdb->query("DELETE FROM {$timelogs_table} WHERE project_id IN ({$ids})");
    $wpdb->query("DELETE FROM {$projects_table} WHERE id IN ({$ids})");
}

$project_ids = array();
$pm_users = $seeded_users['iwms_project_manager'] ?? array();
$lead_and_emp = array_merge($seeded_users['iwms_team_lead'] ?? array(), $seeded_users['iwms_employee'] ?? array());

for ($i = 1; $i <= 10; $i++) {
    $manager_id = iwms_seed_pick($pm_users);
    $wpdb->insert($projects_table, array(
        'name' => 'Demo Project ' . $i,
        'manager_id' => $manager_id,
        'budget' => mt_rand(40000, 250000),
        'estimated_hours' => mt_rand(300, 1800),
        'description' => 'Auto-generated seeded project #' . $i,
        'start_date' => date('Y-m-d', strtotime('-' . mt_rand(20, 120) . ' days')),
        'end_date' => date('Y-m-d', strtotime('+' . mt_rand(40, 180) . ' days')),
        'status' => (mt_rand(1, 10) > 2 ? 'active' : 'planning'),
    ));
    $pid = (int)$wpdb->insert_id;
    $project_ids[] = $pid;
    $wpdb->insert($assign_table, array('project_id' => $pid, 'user_id' => $manager_id));

    shuffle($lead_and_emp);
    $team_size = mt_rand(4, 10);
    $team_members = array_slice($lead_and_emp, 0, $team_size);
    foreach ($team_members as $uid) {
        $wpdb->replace($assign_table, array('project_id' => $pid, 'user_id' => $uid));
    }
}

$year = (int)date('Y');
$wpdb->query($wpdb->prepare("DELETE FROM {$holidays_table} WHERE YEAR(date)=%d AND name LIKE %s", $year, 'Demo Holiday %'));
$holiday_dates = array();
for ($i = 1; $i <= 12; $i++) {
    $d = sprintf('%04d-%02d-%02d', $year, $i, mt_rand(5, 25));
    $holiday_dates[$d] = true;
    $wpdb->replace($holidays_table, array('date' => $d, 'name' => 'Demo Holiday ' . $i, 'type' => 'holiday'));
}

$all_demo_ids = array();
foreach ($seeded_users as $r => $ids) {
    $all_demo_ids = array_merge($all_demo_ids, $ids);
}
$all_demo_ids = array_unique(array_map('intval', $all_demo_ids));
$in_users = implode(',', $all_demo_ids);

if ($in_users) {
    $wpdb->query("DELETE FROM {$attendance_table} WHERE user_id IN ({$in_users}) AND date >= DATE_SUB(CURDATE(), INTERVAL 75 DAY)");
    $wpdb->query("DELETE FROM {$timelogs_table} WHERE user_id IN ({$in_users}) AND date >= DATE_SUB(CURDATE(), INTERVAL 75 DAY)");
    $wpdb->query("DELETE FROM {$leaves_table} WHERE user_id IN ({$in_users}) AND start_date >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)");
    $wpdb->query("DELETE FROM {$payroll_table} WHERE user_id IN ({$in_users})");
}

$leave_col_created = iwms_seed_has_column($leaves_table, 'created_at');
$leave_col_mgr = iwms_seed_has_column($leaves_table, 'manager_status');
$leave_col_hr = iwms_seed_has_column($leaves_table, 'hr_status');

$employees_pool = array_merge($seeded_users['iwms_employee'] ?? array(), $seeded_users['iwms_team_lead'] ?? array());
$approvers = array_merge($seeded_users['iwms_hr_manager'] ?? array(), $seeded_users['iwms_project_manager'] ?? array());

$approved_leave_map = array();
for ($i = 0; $i < 45; $i++) {
    $uid = iwms_seed_pick($employees_pool);
    $start = date('Y-m-d', strtotime('-' . mt_rand(1, 90) . ' days'));
    $days = mt_rand(1, 4);
    $end = date('Y-m-d', strtotime($start . ' +' . ($days - 1) . ' days'));
    $status_roll = mt_rand(1, 100);
    $status = $status_roll <= 55 ? 'approved' : ($status_roll <= 80 ? 'pending' : 'rejected');

    $data = array(
        'user_id' => $uid,
        'leave_type' => iwms_seed_pick(array('paid', 'sick', 'casual', 'unpaid')),
        'start_date' => $start,
        'end_date' => $end,
        'reason' => 'Demo leave request ' . ($i + 1),
        'status' => $status,
        'approved_by' => ($status !== 'pending' ? iwms_seed_pick($approvers) : null),
        'approved_at' => ($status !== 'pending' ? date('Y-m-d H:i:s') : null),
    );
    if ($leave_col_mgr) {
        $data['manager_status'] = ($status === 'pending' ? 'pending' : ($status === 'approved' ? 'approved' : 'rejected'));
    }
    if ($leave_col_hr) {
        $data['hr_status'] = ($status === 'approved' ? 'approved' : ($status === 'rejected' ? 'rejected' : 'pending'));
    }
    if ($leave_col_created) {
        $data['created_at'] = date('Y-m-d H:i:s', strtotime($start . ' -2 days'));
    }

    $wpdb->insert($leaves_table, $data);

    if ($status === 'approved') {
        $cur = strtotime($start);
        $end_ts = strtotime($end);
        while ($cur <= $end_ts) {
            $approved_leave_map[$uid][date('Y-m-d', $cur)] = true;
            $cur = strtotime('+1 day', $cur);
        }
    }
}

$log_users = array_merge($seeded_users['iwms_employee'] ?? array(), $seeded_users['iwms_team_lead'] ?? array(), $seeded_users['iwms_project_manager'] ?? array());
$statuses = array('present', 'auto_logout', 'absent', 'leave', 'holiday');

for ($d = 0; $d < 60; $d++) {
    $date = date('Y-m-d', strtotime('-' . $d . ' days'));
    $weekday = (int)date('N', strtotime($date));

    foreach ($log_users as $uid) {
        if ($weekday >= 6) {
            continue;
        }

        if (isset($holiday_dates[$date])) {
            $wpdb->insert($attendance_table, array(
                'user_id' => $uid,
                'date' => $date,
                'total_hours' => 0,
                'status' => 'holiday'
            ));
            continue;
        }

        if (isset($approved_leave_map[$uid][$date])) {
            $wpdb->insert($attendance_table, array(
                'user_id' => $uid,
                'date' => $date,
                'total_hours' => 0,
                'status' => 'leave'
            ));
            continue;
        }

        $worked = mt_rand(1, 100) <= 85;
        if (!$worked) {
            $wpdb->insert($attendance_table, array(
                'user_id' => $uid,
                'date' => $date,
                'total_hours' => 0,
                'status' => 'absent'
            ));
            continue;
        }

        $start_hour = mt_rand(8, 10);
        $start_min = mt_rand(0, 1) ? '00' : '30';
        $check_in = $date . ' ' . sprintf('%02d:%s:00', $start_hour, $start_min);

        $target_hours = iwms_seed_rand_hours(6.0, 9.0);
        $seconds = (int)round($target_hours * 3600);
        $is_auto = $target_hours >= 8.9;

        $check_out = date('Y-m-d H:i:s', strtotime($check_in) + min($seconds, 9*3600));
        $status = $is_auto ? 'auto_logout' : 'present';

        $wpdb->insert($attendance_table, array(
            'user_id' => $uid,
            'date' => $date,
            'check_in' => $check_in,
            'check_out' => $check_out,
            'total_hours' => min($target_hours, 9.0),
            'status' => $status,
        ));

        $day_total = 0;
        $logs_count = mt_rand(1, 4);
        for ($t = 0; $t < $logs_count; $t++) {
            if ($day_total >= 8.75) break;
            $segment = min(iwms_seed_rand_hours(0.5, 3.0), 9.0 - $day_total);
            if ($segment <= 0) break;
            $seg_sec = (int)round($segment * 3600);
            $offset = (int)($day_total * 3600);
            $start_ts = strtotime($check_in) + $offset + mt_rand(0, 900);
            $end_ts = $start_ts + $seg_sec;
            if ($end_ts > strtotime($date . ' 23:30:00')) break;

            $project_id = iwms_seed_pick($project_ids);
            $wpdb->insert($timelogs_table, array(
                'user_id' => $uid,
                'project_id' => $project_id,
                'task_name' => iwms_seed_pick(array('API Integration', 'UI Polish', 'Bug Fix', 'Code Review', 'Testing', 'Documentation', 'Deployment')),
                'description' => 'Demo seeded timelog entry',
                'start_time' => date('Y-m-d H:i:s', $start_ts),
                'end_time' => date('Y-m-d H:i:s', $end_ts),
                'total_seconds' => $seg_sec,
                'billable' => mt_rand(1, 100) <= 70 ? 1 : 0,
                'status' => 'completed',
                'date' => $date,
            ));
            $day_total += $segment;
        }
    }
}

$payroll_months = array(
    array((int)date('n'), (int)date('Y')),
    array((int)date('n', strtotime('-1 month')), (int)date('Y', strtotime('-1 month'))),
    array((int)date('n', strtotime('-2 month')), (int)date('Y', strtotime('-2 month'))),
);

$payroll_users = array_merge($seeded_users['iwms_employee'] ?? array(), $seeded_users['iwms_team_lead'] ?? array(), $seeded_users['iwms_project_manager'] ?? array(), $seeded_users['iwms_hr_manager'] ?? array(), $seeded_users['iwms_finance_manager'] ?? array());

foreach ($payroll_users as $uid) {
    $base_salary = (float)get_user_meta($uid, 'iwms_base_salary', true);
    $hourly_rate = (float)get_user_meta($uid, 'iwms_hourly_rate', true);
    if (!$base_salary) $base_salary = mt_rand(32000, 120000);
    if (!$hourly_rate) $hourly_rate = mt_rand(25, 90);

    foreach ($payroll_months as [$m, $y]) {
        $billable_hours = (float)$wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds)/3600,0) FROM {$timelogs_table} WHERE user_id=%d AND billable=1 AND MONTH(date)=%d AND YEAR(date)=%d",
            $uid, $m, $y
        ));
        $total_hours = (float)$wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(total_seconds)/3600,0) FROM {$timelogs_table} WHERE user_id=%d AND MONTH(date)=%d AND YEAR(date)=%d",
            $uid, $m, $y
        ));
        $unpaid_leaves = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$leaves_table} WHERE user_id=%d AND leave_type='unpaid' AND status='approved' AND ((MONTH(start_date)=%d AND YEAR(start_date)=%d) OR (MONTH(end_date)=%d AND YEAR(end_date)=%d))",
            $uid, $m, $y, $m, $y
        ));

        $overtime = max(0, $total_hours - 160);
        $total_salary = $base_salary + ($billable_hours * $hourly_rate) - ($unpaid_leaves * ($base_salary / 30)) + ($overtime * ($hourly_rate * 1.5));

        $wpdb->replace($payroll_table, array(
            'user_id' => $uid,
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

echo "IWMS seeding completed\n";
echo "Users created/updated: " . count($all_demo_ids) . "\n";
echo "Projects: " . count($project_ids) . "\n";
echo "Default password for demo users: {$default_password}\n";
