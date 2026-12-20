<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PCB_Admin {
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_pcb_sync_now', array( __CLASS__, 'handle_sync' ) );
		add_action( 'admin_post_pcb_create_page', array( __CLASS__, 'handle_create_page' ) );
	}

	public static function menu() {
		add_menu_page(
			'PC Builder',
			'PC Builder',
			'manage_options',
			'pc-builder',
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-desktop',
			58
		);
		add_submenu_page( 'pc-builder', 'Leads', 'Leads', 'manage_options', 'pc-builder-leads', array( __CLASS__, 'render_leads' ) );
	}

	public static function handle_sync() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'pcb_sync_now' );
		$result = PCB_Sync::run();
		$flag   = is_wp_error( $result ) ? 'error' : 'success';
		wp_safe_redirect( admin_url( 'admin.php?page=pc-builder&pcb_sync=' . $flag ) );
		exit;
	}

	public static function handle_create_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'pcb_create_page' );
		$page_id = wp_insert_post(
			array(
				'post_title'   => 'PC Builder',
				'post_content' => '[pc_builder]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=pc-builder&pcb_page=' . (int) $page_id ) );
		exit;
	}

	public static function render_dashboard() {
		$last   = get_option( 'pcb_last_sync' );
		$status = get_option( 'pcb_sync_status' );
		global $wpdb;
		$count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . PCB_DB::table( 'parts' ) );
		?>
		<div class="wrap">
			<h1>PC Builder</h1>
			<p>Place the builder on any page with the shortcode <code>[pc_builder]</code>.</p>
			<p>Imported parts: <strong><?php echo esc_html( (string) $count ); ?></strong></p>
			<p>Last sync: <strong><?php echo esc_html( $last['time'] ?? 'Never' ); ?></strong></p>
			<p>Status: <strong><?php echo esc_html( $status['status'] ?? 'idle' ); ?></strong> — <?php echo esc_html( $status['message'] ?? '' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pcb_sync_now" />
				<?php wp_nonce_field( 'pcb_sync_now' ); ?>
				<?php submit_button( 'Sync OpenDB now' ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pcb_create_page" />
				<?php wp_nonce_field( 'pcb_create_page' ); ?>
				<?php submit_button( 'Create builder page', 'secondary' ); ?>
			</form>
			<p>BuildCores OpenDB data is licensed under CC BY-NC-SA 4.0. Attribute the source and follow the noncommercial terms unless you have a separate commercial license.</p>
		</div>
		<?php
	}

	public static function render_leads() {
		global $wpdb;
		$rows = $wpdb->get_results(
			'SELECT l.*, b.token FROM ' . PCB_DB::table( 'leads' ) . ' l INNER JOIN ' . PCB_DB::table( 'builds' ) . ' b ON b.id = l.build_id ORDER BY l.id DESC LIMIT 200',
			ARRAY_A
		);
		?>
		<div class="wrap">
			<h1>PC Builder Leads</h1>
			<table class="widefat striped">
				<thead>
					<tr>
						<th>Date</th>
						<th>Name</th>
						<th>Phone</th>
						<th>Email</th>
						<th>City</th>
						<th>Timeframe</th>
						<th>Build</th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="7">No leads yet.</td></tr>
				<?php endif; ?>
				<?php foreach ( (array) $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['created_at'] ); ?></td>
						<td><?php echo esc_html( $row['name'] ); ?></td>
						<td><?php echo esc_html( $row['phone'] ); ?></td>
						<td><?php echo esc_html( $row['email'] ); ?></td>
						<td><?php echo esc_html( $row['city'] ); ?></td>
						<td><?php echo esc_html( $row['timeframe'] ); ?></td>
						<td><a href="<?php echo esc_url( PCB_Frontend::build_url( $row['token'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $row['token'] ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
