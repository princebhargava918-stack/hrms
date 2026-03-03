<?php
class IWMS_Payroll
{
    public function __construct()
    {
        add_action('wp_ajax_iwms_generate_payroll', array($this, 'generate_payroll'));
        add_action('wp_ajax_iwms_get_payroll', array($this, 'get_payroll'));
        add_action('user_new_form', array($this, 'render_salary_field_on_user_new'));
        add_action('show_user_profile', array($this, 'render_salary_field_on_profile'));
        add_action('edit_user_profile', array($this, 'render_salary_field_on_profile'));
        add_action('user_register', array($this, 'save_salary_on_user_register'));
        add_action('personal_options_update', array($this, 'save_salary_on_user_update'));
        add_action('edit_user_profile_update', array($this, 'save_salary_on_user_update'));
    }

    public function generate_payroll()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_manage_payroll')) {
            wp_die('Unauthorized');
        }

        $month = intval($_POST['month']);
        $year = intval($_POST['year']);

        $users = get_users(array('role__in' => array('iwms_employee', 'iwms_team_lead', 'iwms_project_manager', 'iwms_hr_manager', 'iwms_finance_manager')));

        global $wpdb;
        $payroll_table = $wpdb->prefix . 'iwms_payroll';
        $attendance_table = $wpdb->prefix . 'iwms_attendance';
        $timelogs_table = $wpdb->prefix . 'iwms_timelogs';

        foreach ($users as $user) {
            $user_id = $user->ID;
            $monthly_salary = (float) get_user_meta($user_id, 'iwms_monthly_salary', true);
            if ($monthly_salary <= 0) {
                $monthly_salary = (float) get_user_meta($user_id, 'iwms_base_salary', true);
            }
            $hourly_rate = (float) get_user_meta($user_id, 'iwms_hourly_rate', true);

            list($period_start, $period_end) = $this->get_month_period($month, $year);
            $working_days = $this->count_working_days($period_start, $period_end);

            $present_days = (float) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $attendance_table
                 WHERE user_id = %d AND date BETWEEN %s AND %s
                 AND status IN ('present', 'auto_logout')",
                $user_id,
                $period_start,
                $period_end
            ));

            $billable_hours = (float) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(total_seconds)/3600,0) FROM $timelogs_table
                 WHERE user_id=%d AND billable=1 AND date BETWEEN %s AND %s AND status='completed'",
                $user_id,
                $period_start,
                $period_end
            ));

            $total_logged_hours = (float) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(total_seconds)/3600,0) FROM $timelogs_table
                 WHERE user_id=%d AND date BETWEEN %s AND %s AND status='completed'",
                $user_id,
                $period_start,
                $period_end
            ));

            if ($hourly_rate <= 0) {
                $expected_hours = max(1, $working_days * 9);
                $hourly_rate = $monthly_salary / $expected_hours;
            }

            $per_day_salary = ($working_days > 0) ? ($monthly_salary / $working_days) : 0;
            $attendance_salary = $per_day_salary * $present_days;
            $expected_hours = $working_days * 9;
            $overtime = max(0, $total_logged_hours - $expected_hours);
            $overtime_bonus = $overtime * ($hourly_rate * 0.5);

            $total_salary = round($attendance_salary + $overtime_bonus, 2);
            $absent_days = max(0, $working_days - $present_days);

            // Insert or update payroll record
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $payroll_table WHERE user_id = %d AND month = %d AND year = %d",
                $user_id, $month, $year
            ));

            $data = array(
                'user_id' => $user_id,
                'month' => $month,
                'year' => $year,
                'base_salary' => round($monthly_salary, 2),
                'present_days' => round($present_days, 2),
                'working_days' => round($working_days, 2),
                'billable_hours' => round($billable_hours, 2),
                'hourly_rate' => round($hourly_rate, 2),
                'unpaid_leaves' => round($absent_days, 0),
                'overtime' => round($overtime, 2),
                'total_salary' => $total_salary
            );

            if ($existing) {
                $wpdb->update($payroll_table, $data, array('id' => $existing));
            } else {
                $wpdb->insert($payroll_table, $data);
            }
        }

        wp_send_json_success('Payroll generated for ' . count($users) . ' employees');
    }

    public function render_salary_field_on_user_new($operation)
    {
        if (!IWMS_Roles::has_capability('iwms_manage_payroll')) {
            return;
        }
        ?>
        <h2>IWMS Payroll Details</h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><label for="iwms_monthly_salary">Monthly Salary</label></th>
                <td>
                    <input type="number" step="0.01" min="0" name="iwms_monthly_salary" id="iwms_monthly_salary" class="regular-text" />
                    <p class="description">Set fixed monthly salary. Payroll is calculated by present days.</p>
                </td>
            </tr>
        </table>
        <?php
    }

    public function render_salary_field_on_profile($user)
    {
        if (!IWMS_Roles::has_capability('iwms_manage_payroll')) {
            return;
        }

        $monthly_salary = get_user_meta($user->ID, 'iwms_monthly_salary', true);
        if ($monthly_salary === '') {
            $monthly_salary = get_user_meta($user->ID, 'iwms_base_salary', true);
        }
        ?>
        <h2>IWMS Payroll Details</h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><label for="iwms_monthly_salary">Monthly Salary</label></th>
                <td>
                    <input type="number" step="0.01" min="0" name="iwms_monthly_salary" id="iwms_monthly_salary" value="<?php echo esc_attr($monthly_salary); ?>" class="regular-text" />
                    <p class="description">Payroll uses this monthly salary and present-day attendance ratio.</p>
                </td>
            </tr>
        </table>
        <?php
    }

    public function save_salary_on_user_register($user_id)
    {
        $this->save_salary_meta($user_id);
    }

    public function save_salary_on_user_update($user_id)
    {
        $this->save_salary_meta($user_id);
    }

    private function save_salary_meta($user_id)
    {
        if (!IWMS_Roles::has_capability('iwms_manage_payroll')) {
            return;
        }
        if (!current_user_can('edit_user', $user_id) && !current_user_can('create_users')) {
            return;
        }
        if (!isset($_POST['iwms_monthly_salary'])) {
            return;
        }

        $salary = floatval(wp_unslash($_POST['iwms_monthly_salary']));
        if ($salary < 0) {
            $salary = 0;
        }

        update_user_meta($user_id, 'iwms_monthly_salary', $salary);
        // Keep backward compatibility with existing reports using base_salary
        update_user_meta($user_id, 'iwms_base_salary', $salary);
    }

    private function get_month_period($month, $year)
    {
        $month = max(1, min(12, intval($month)));
        $year = max(2000, intval($year));

        $period_start = sprintf('%04d-%02d-01', $year, $month);
        $period_end = date('Y-m-t', strtotime($period_start));
        $today = current_time('Y-m-d');

        if ($year === intval(date('Y', strtotime($today))) && $month === intval(date('m', strtotime($today)))) {
            $period_end = min($period_end, $today);
        }

        return array($period_start, $period_end);
    }

    private function count_working_days($period_start, $period_end)
    {
        global $wpdb;
        $holidays_table = $wpdb->prefix . 'iwms_holidays';
        $count = 0;
        $start_ts = strtotime($period_start);
        $end_ts = strtotime($period_end);

        for ($cursor = $start_ts; $cursor <= $end_ts; $cursor = strtotime('+1 day', $cursor)) {
            $date = date('Y-m-d', $cursor);
            $weekday = intval(date('N', $cursor));
            if ($weekday >= 6) {
                continue;
            }
            $is_holiday = intval($wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $holidays_table WHERE date = %s",
                $date
            )));
            if ($is_holiday > 0) {
                continue;
            }
            $count++;
        }

        return $count;
    }

    public function get_payroll()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce')) {
            wp_die('Unauthorized');
        }

        $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
        $month = isset($_POST['month']) ? intval($_POST['month']) : date('m');
        $year = isset($_POST['year']) ? intval($_POST['year']) : date('Y');

        if (!IWMS_Roles::has_capability('iwms_manage_payroll') && $user_id && $user_id != get_current_user_id()) {
            wp_die('Unauthorized');
        }

        if (!IWMS_Roles::has_capability('iwms_manage_payroll') && !$user_id) {
            $user_id = get_current_user_id();
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_payroll p';

        if ($user_id) {
            $results = $wpdb->get_results($wpdb->prepare(
                "SELECT p.*, u.display_name
                 FROM {$wpdb->prefix}iwms_payroll p
                 LEFT JOIN {$wpdb->users} u ON p.user_id = u.ID
                 WHERE p.user_id = %d AND p.month = %d AND p.year = %d
                 ORDER BY u.display_name",
                $user_id, $month, $year
            ));
        } else {
            $results = $wpdb->get_results($wpdb->prepare(
                "SELECT p.*, u.display_name
                 FROM {$wpdb->prefix}iwms_payroll p
                 LEFT JOIN {$wpdb->users} u ON p.user_id = u.ID
                 WHERE p.month = %d AND p.year = %d
                 ORDER BY u.display_name",
                $month, $year
            ));
        }

        foreach ($results as &$row) {
            $working_days = (float) $row->working_days;
            $present_days = (float) $row->present_days;
            $monthly_salary = (float) $row->base_salary;
            $hourly_rate = (float) $row->hourly_rate;
            $billable_hours = (float) $row->billable_hours;

            $attendance_salary = ($working_days > 0) ? (($monthly_salary / $working_days) * $present_days) : 0;
            $overtime_bonus = (float) $row->overtime * ($hourly_rate * 0.5);

            $row->attendance_salary = round($attendance_salary, 2);
            $row->billable_earnings = 0;
            $row->overtime_bonus = round($overtime_bonus, 2);
        }

        wp_send_json_success($results);
    }
}
