<?php
/**
 * Plugin Name: PC Builder
 * Plugin URI: https://github.com/abhishc/pc-builder
 * Description: Compatible PC builder with weekly BuildCores OpenDB sync, lead capture, and shareable build URLs.
 * Version: 1.0.10
 * Author: Abhishek Mishra
 * Author URI: https://github.com/abhishc/
 * License: GPL-2.0-or-later
 * Text Domain: pc-builder
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PCB_VERSION', '1.0.10' );
define( 'PCB_PLUGIN_FILE', __FILE__ );
define( 'PCB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PCB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PCB_CRON_HOOK', 'pcb_weekly_opendb_sync' );

require_once PCB_PLUGIN_DIR . 'includes/class-pcb-db.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-sync.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-compat.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-rest.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-frontend.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-admin.php';
require_once PCB_PLUGIN_DIR . 'includes/class-pcb-plugin.php';

register_activation_hook( __FILE__, array( 'PCB_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PCB_Plugin', 'deactivate' ) );

PCB_Plugin::instance();
