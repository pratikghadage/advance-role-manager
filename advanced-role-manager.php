<?php
/*
Plugin Name: Advanced Role Manager
Description: Custom role management and access control plugin. Create roles, manage capabilities, and hide admin menus.
Version: 1.0
Author: Pratik Ghadage
Author URI: https://pratikghadage.com
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Text Domain: advance-role-manager
Domain Path: /languages
*/

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}


define('ARM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ARM_PLUGIN_PATH', plugin_dir_path(__FILE__));

require_once plugin_dir_path(__FILE__) . 'includes/class-arm-loader.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-arm-roles.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-arm-access.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-arm-admin.php';

function activate_advanced_role_manager()
{
    require_once plugin_dir_path(__FILE__) . 'includes/class-arm-activator.php';
    ARM_Activator::activate();
}

function deactivate_advanced_role_manager()
{
    require_once plugin_dir_path(__FILE__) . 'includes/class-arm-deactivator.php';
    ARM_Deactivator::deactivate();
}

register_activation_hook(__FILE__, 'activate_advanced_role_manager');
register_deactivation_hook(__FILE__, 'deactivate_advanced_role_manager');

function run_advanced_role_manager()
{

    $loader = new ARM_Loader();
    $admin = new ARM_Admin();
    $access = new ARM_Access();

    // Admin Menu
    $loader->add_action('admin_menu', $admin, 'add_plugin_admin_menu');
    $loader->add_action('admin_init', $admin, 'handle_export');
    $loader->add_action('admin_enqueue_scripts', $admin, 'enqueue_styles');

    // Access Control
    $loader->add_action('admin_menu', $access, 'restrict_admin_menus', 9999);
    $loader->add_action('admin_init', $access, 'restrict_admin_pages');

    // Settings Link
    $plugin_basename = plugin_basename(__FILE__);
    $loader->add_filter('plugin_action_links_' . $plugin_basename, $admin, 'add_settings_link');

    $loader->run();

}

run_advanced_role_manager();