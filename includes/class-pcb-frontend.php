<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PCB_Frontend {
	public static function init() {
		add_shortcode( 'pc_builder', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_rewrites' ) );
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_share' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_shortcode_assets' ) );
	}

	public static function maybe_enqueue_shortcode_assets() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( $post && has_shortcode( $post->post_content, 'pc_builder' ) ) {
			self::enqueue();
		}
	}

	public static function register_assets() {
		wp_register_style( 'pcb-builder', PCB_PLUGIN_URL . 'public/css/builder.css', array(), PCB_VERSION );
		wp_register_script( 'pcb-builder', PCB_PLUGIN_URL . 'public/js/builder.js', array(), PCB_VERSION, true );
	}

	public static function register_rewrites() {
		add_rewrite_rule( '^pc-build/([A-Za-z0-9]+)/?$', 'index.php?pcb_build=$matches[1]', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = 'pcb_build';
		return $vars;
	}

	public static function build_url( $token ) {
		return home_url( '/pc-build/' . rawurlencode( $token ) . '/' );
	}

	public static function render_shortcode() {
		$token = get_query_var( 'pcb_build' );
		if ( ! $token && ! empty( $_GET['pcb_build'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token = sanitize_text_field( wp_unslash( $_GET['pcb_build'] ) );
		}
		return self::render_builder( $token );
	}

	public static function maybe_render_share() {
		$token = get_query_var( 'pcb_build' );
		if ( ! $token ) {
			return;
		}
		$build = self::load_build( $token );
		self::enqueue( $build, $token );
		status_header( 200 );
		nocache_headers();
		get_header();
		echo '<main class="pcb-share-page">';
		echo self::render_builder( $token ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</main>';
		get_footer();
		exit;
	}

	public static function render_builder( $token = '' ) {
		$build = $token ? self::load_build( $token ) : null;
		self::enqueue( $build, $token );
		ob_start();
		include PCB_PLUGIN_DIR . 'templates/builder-form.php';
		return ob_get_clean();
	}

	public static function load_build( $token ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . PCB_DB::table( 'builds' ) . ' WHERE token = %s',
				$token
			),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		$ids   = json_decode( $row['parts'], true );
		$parts = PCB_Compat::selected_parts( is_array( $ids ) ? $ids : array() );
		return array(
			'token'      => $row['token'],
			'created_at' => $row['created_at'],
			'parts'      => PCB_Compat::public_selection( $parts ),
			'url'        => self::build_url( $row['token'] ),
		);
	}

	private static function enqueue( $build = null, $token = '' ) {
		self::register_assets();
		wp_enqueue_style( 'pcb-builder' );
		wp_enqueue_script( 'pcb-builder' );
		wp_localize_script(
			'pcb-builder',
			'pcbBuilder',
			array(
				'restUrl'     => esc_url_raw( rest_url( 'pc-builder/v1' ) ),
				'nonce'       => wp_create_nonce( 'pcb_public' ),
				'wpNonce'     => wp_create_nonce( 'wp_rest' ),
				'categories'  => PCB_Compat::categories(),
				'multi'       => PCB_Compat::multi_categories(),
				'initialBuild'=> $build,
				'missingBuild'=> ( $token && ! $build ),
			)
		);
	}
}
