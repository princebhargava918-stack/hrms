<?php
/**
 * Plugin Name: InfoSystems IWMS
 * Description: Workforce Management Suite
 * Version: 1.3.3
 */

if (!defined('ABSPATH'))
    exit;

define('IWMS_VERSION', '1.3.3');
define('IWMS_PATH', plugin_dir_path(__FILE__));
define('IWMS_URL', plugin_dir_url(__FILE__));

require_once IWMS_PATH . 'includes/class-database.php';
require_once IWMS_PATH . 'includes/class-roles.php';
require_once IWMS_PATH . 'includes/class-init.php';

function iwms_activate_plugin()
{
    IWMS_Database::activate();
    IWMS_Roles::setup_roles_and_capabilities();
    update_option('iwms_version', IWMS_VERSION);
}

function iwms_deactivate_plugin()
{
    IWMS_Database::deactivate();
}

function iwms_maybe_upgrade()
{
    $installed_version = get_option('iwms_version', '0.0.0');
    if (version_compare($installed_version, IWMS_VERSION, '<')) {
        IWMS_Database::create_or_update_tables();
        IWMS_Roles::setup_roles_and_capabilities();
        update_option('iwms_version', IWMS_VERSION);
    }
}

register_activation_hook(__FILE__, 'iwms_activate_plugin');
register_deactivation_hook(__FILE__, 'iwms_deactivate_plugin');
add_action('plugins_loaded', 'iwms_maybe_upgrade', 5);
