<?php

class IWMS_People
{
    public function __construct()
    {
        add_action('wp_ajax_iwms_get_people_directory', array($this, 'get_people_directory'));
        add_action('wp_ajax_iwms_create_employee', array($this, 'create_employee'));
        add_action('wp_ajax_iwms_get_announcements', array($this, 'get_announcements'));
        add_action('wp_ajax_iwms_create_announcement', array($this, 'create_announcement'));
        add_action('wp_ajax_iwms_get_requests', array($this, 'get_requests'));
        add_action('wp_ajax_iwms_submit_request', array($this, 'submit_request'));
        add_action('wp_ajax_iwms_update_request_status', array($this, 'update_request_status'));
    }

    public function get_people_directory()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_view_people')) {
            wp_die('Unauthorized');
        }

        $allowed_roles = array('iwms_hr_manager', 'iwms_project_manager', 'iwms_team_lead', 'iwms_employee', 'iwms_finance_manager');
        $users = get_users(array(
            'role__in' => $allowed_roles,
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
                'salary' => (float) get_user_meta($user->ID, 'iwms_monthly_salary', true),
            );
        }

        $id_name = array();
        foreach ($rows as $r) {
            $id_name[(int) $r['id']] = $r['display_name'];
        }
        foreach ($rows as &$r) {
            $r['manager_name'] = !empty($r['manager_id']) && isset($id_name[$r['manager_id']]) ? $id_name[$r['manager_id']] : '-';
        }

        wp_send_json_success($rows);
    }

    public function create_employee()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_manage_people')) {
            wp_die('Unauthorized');
        }

        $first_name = sanitize_text_field($_POST['first_name'] ?? '');
        $last_name = sanitize_text_field($_POST['last_name'] ?? '');
        $email = sanitize_email($_POST['email'] ?? '');
        $role = sanitize_text_field($_POST['role'] ?? 'iwms_employee');
        $department = sanitize_text_field($_POST['department'] ?? '');
        $designation = sanitize_text_field($_POST['designation'] ?? '');
        $manager_id = intval($_POST['manager_id'] ?? 0);
        $salary = floatval($_POST['monthly_salary'] ?? 0);

        if ($first_name === '' || $email === '' || !is_email($email)) {
            wp_send_json_error('First name and valid email are required');
            return;
        }

        $allowed_roles = array('iwms_employee', 'iwms_team_lead', 'iwms_project_manager', 'iwms_hr_manager', 'iwms_finance_manager');
        if (!in_array($role, $allowed_roles, true)) {
            wp_send_json_error('Invalid role selected');
            return;
        }

        if (email_exists($email)) {
            wp_send_json_error('Email already exists');
            return;
        }

        $login_base = strtolower(preg_replace('/[^a-z0-9]+/i', '.', trim($first_name . '.' . $last_name, '.')));
        if ($login_base === '' || strlen($login_base) < 3) {
            $login_base = 'iwms.user';
        }

        $login = $login_base;
        $suffix = 1;
        while (username_exists($login)) {
            $suffix++;
            $login = $login_base . $suffix;
        }

        $password = wp_generate_password(10, true, true);
        $display_name = trim($first_name . ' ' . $last_name);

        $user_id = wp_insert_user(array(
            'user_login' => $login,
            'user_pass' => $password,
            'user_email' => $email,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'display_name' => $display_name,
            'role' => $role,
        ));

        if (is_wp_error($user_id)) {
            wp_send_json_error($user_id->get_error_message());
            return;
        }

        update_user_meta($user_id, 'iwms_department', $department);
        update_user_meta($user_id, 'iwms_job_title', $designation);
        update_user_meta($user_id, 'iwms_manager_id', $manager_id);
        update_user_meta($user_id, 'iwms_monthly_salary', max(0, $salary));
        update_user_meta($user_id, 'iwms_base_salary', max(0, $salary));

        wp_send_json_success(array(
            'message' => 'Employee created successfully',
            'login' => $login,
            'password' => $password,
            'user_id' => $user_id,
        ));
    }

    public function get_announcements()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_access_dashboard')) {
            wp_die('Unauthorized');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_announcements';
        $rows = $wpdb->get_results(
            "SELECT a.*, u.display_name
             FROM $table a
             LEFT JOIN {$wpdb->users} u ON u.ID = a.created_by
             ORDER BY a.created_at DESC
             LIMIT 50"
        );

        wp_send_json_success($rows);
    }

    public function create_announcement()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_manage_announcements')) {
            wp_die('Unauthorized');
        }

        $title = sanitize_text_field($_POST['title'] ?? '');
        $message = sanitize_textarea_field($_POST['message'] ?? '');
        $audience = sanitize_text_field($_POST['audience'] ?? 'all');

        if ($title === '' || $message === '') {
            wp_send_json_error('Title and message are required');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_announcements';
        $wpdb->insert($table, array(
            'title' => $title,
            'message' => $message,
            'audience' => $audience,
            'created_by' => get_current_user_id(),
        ));

        wp_send_json_success('Announcement published');
    }

    public function get_requests()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_submit_requests')) {
            wp_die('Unauthorized');
        }

        $user_id = get_current_user_id();
        $can_manage = IWMS_Roles::has_capability('iwms_manage_people');

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_requests';

        if ($can_manage) {
            $rows = $wpdb->get_results(
                "SELECT r.*, u.display_name, h.display_name as handler_name
                 FROM $table r
                 LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
                 LEFT JOIN {$wpdb->users} h ON h.ID = r.handled_by
                 ORDER BY r.created_at DESC
                 LIMIT 100"
            );
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT r.*, u.display_name, h.display_name as handler_name
                 FROM $table r
                 LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
                 LEFT JOIN {$wpdb->users} h ON h.ID = r.handled_by
                 WHERE r.user_id = %d
                 ORDER BY r.created_at DESC
                 LIMIT 100",
                $user_id
            ));
        }

        wp_send_json_success($rows);
    }

    public function submit_request()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_submit_requests')) {
            wp_die('Unauthorized');
        }

        $request_type = sanitize_text_field($_POST['request_type'] ?? 'general');
        $subject = sanitize_text_field($_POST['subject'] ?? '');
        $details = sanitize_textarea_field($_POST['details'] ?? '');

        if ($subject === '') {
            wp_send_json_error('Subject is required');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_requests';
        $wpdb->insert($table, array(
            'user_id' => get_current_user_id(),
            'request_type' => $request_type,
            'subject' => $subject,
            'details' => $details,
            'status' => 'open',
        ));

        wp_send_json_success('Request submitted');
    }

    public function update_request_status()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_manage_people')) {
            wp_die('Unauthorized');
        }

        $request_id = intval($_POST['request_id'] ?? 0);
        $status = sanitize_text_field($_POST['status'] ?? 'open');
        $note = sanitize_textarea_field($_POST['note'] ?? '');

        if (!in_array($status, array('open', 'in_progress', 'closed'), true)) {
            wp_send_json_error('Invalid status');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_requests';
        $wpdb->update($table, array(
            'status' => $status,
            'handled_by' => get_current_user_id(),
            'handled_note' => $note,
        ), array('id' => $request_id));

        wp_send_json_success('Request updated');
    }
}
