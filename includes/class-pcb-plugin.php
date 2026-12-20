<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PCB_Plugin {
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'boot' ) );
		add_action( PCB_CRON_HOOK, array( 'PCB_Sync', 'run' ) );
		add_filter( 'cron_schedules', array( $this, 'add_weekly_schedule' ) );
	}

	public function boot() {
		PCB_DB::maybe_upgrade();
		PCB_REST::init();
		PCB_Frontend::init();
		if ( is_admin() ) {
			PCB_Admin::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'pcb sync', array( 'PCB_Sync', 'cli_sync' ) );
		}
	}

	public static function activate() {
		PCB_DB::install();
		PCB_Frontend::register_rewrites();
		flush_rewrite_rules();
		if ( ! wp_next_scheduled( PCB_CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', PCB_CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( PCB_CRON_HOOK );
		flush_rewrite_rules();
	}

	public function add_weekly_schedule( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'pc-builder' ),
			);
		}
		return $schedules;
	}
}
