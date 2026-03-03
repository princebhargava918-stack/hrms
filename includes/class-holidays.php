<?php

class IWMS_Holidays
{
    public function __construct()
    {
        add_action('wp_ajax_iwms_get_holidays', array($this, 'get_holidays'));
        add_action('wp_ajax_iwms_add_holiday', array($this, 'add_holiday'));
        add_action('wp_ajax_iwms_delete_holiday', array($this, 'delete_holiday'));
    }

    public function get_holidays()
    {
        if (!$this->can_view_holidays()) {
            wp_die('Unauthorized');
        }

        $year = isset($_POST['year']) ? intval($_POST['year']) : intval(current_time('Y'));

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_holidays';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE YEAR(date) = %d ORDER BY date ASC",
            $year
        ));

        wp_send_json_success($rows);
    }

    public function add_holiday()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_manage_holidays')) {
            wp_die('Unauthorized');
        }

        $date = sanitize_text_field($_POST['date']);
        $name = sanitize_text_field($_POST['name']);
        $type = sanitize_text_field($_POST['type']);

        if (!$date || !$name) {
            wp_send_json_error('Date and name are required');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_holidays';

        $inserted = $wpdb->replace($table, array(
            'date' => $date,
            'name' => $name,
            'type' => $type ? $type : 'holiday',
        ));

        if (!$inserted) {
            wp_send_json_error('Failed to save holiday');
            return;
        }

        wp_send_json_success('Holiday saved successfully');
    }

    public function delete_holiday()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_manage_holidays')) {
            wp_die('Unauthorized');
        }

        $holiday_id = isset($_POST['holiday_id']) ? intval($_POST['holiday_id']) : 0;
        if (!$holiday_id) {
            wp_send_json_error('Invalid holiday ID');
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'iwms_holidays';
        $deleted = $wpdb->delete($table, array('id' => $holiday_id), array('%d'));

        if ($deleted === false) {
            wp_send_json_error('Failed to delete holiday');
            return;
        }

        wp_send_json_success('Holiday deleted');
    }

    private function can_view_holidays()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce')) {
            return false;
        }

        return IWMS_Roles::has_capability('iwms_view_holidays') || IWMS_Roles::has_capability('iwms_access_dashboard');
    }
}
