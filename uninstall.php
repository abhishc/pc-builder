<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$tables = array(
	$wpdb->prefix . 'pcb_parts',
	$wpdb->prefix . 'pcb_builds',
	$wpdb->prefix . 'pcb_leads',
	$wpdb->prefix . 'pcb_sync_log',
);

foreach ( $tables as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

delete_option( 'pcb_db_version' );
delete_option( 'pcb_last_sync' );
delete_option( 'pcb_sync_status' );

wp_clear_scheduled_hook( 'pcb_weekly_opendb_sync' );
