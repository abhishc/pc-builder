<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PCB_REST {
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			'pc-builder/v1',
			'/parts',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_parts' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'pc-builder/v1',
			'/check',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'check_build' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'pc-builder/v1',
			'/builds',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_build' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'pc-builder/v1',
			'/builds/(?P<token>[A-Za-z0-9]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_build' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function get_parts( WP_REST_Request $request ) {
		$category    = sanitize_text_field( (string) $request->get_param( 'category' ) );
		$search      = sanitize_text_field( (string) $request->get_param( 'q' ) );
		$family_only = (bool) $request->get_param( 'family_only' );
		$family_key  = sanitize_text_field( (string) $request->get_param( 'family_key' ) );
		$selected_in = $request->get_param( 'selected' );
		if ( is_string( $selected_in ) ) {
			$selected_in = json_decode( $selected_in, true );
		}
		if ( ! is_array( $selected_in ) ) {
			$selected_in = array();
		}

		if ( ! isset( PCB_Compat::categories()[ $category ] ) ) {
			return new WP_Error( 'pcb_bad_category', 'Unknown category.', array( 'status' => 400 ) );
		}

		$selected = PCB_Compat::selected_parts( $selected_in );
		$parts    = PCB_Compat::list_parts( $category, $selected, $search, $family_only, 40, $family_key );
		foreach ( PCB_Compat::as_list( $selected, $category ) as $current_part ) {
			$current = PCB_DB::public_part( $current_part );
			$ids     = wp_list_pluck( $parts, 'id' );
			if ( in_array( $current['id'], $ids, true ) ) {
				continue;
			}
			if ( PCB_Compat::is_multi( $category ) ) {
				continue;
			}
			if ( PCB_Compat::is_compatible( $category, $current_part, $selected, true ) ) {
				array_unshift( $parts, $current );
			}
		}

		return rest_ensure_response(
			array(
				'parts'     => $parts,
				'required'  => PCB_Compat::required_categories( $selected ),
				'canAddMore'=> PCB_Compat::can_add_more( $category, $selected ),
				'wattage'   => PCB_Compat::first_part( $selected, 'CPU' ) ? PCB_Compat::required_wattage( $selected ) : null,
			)
		);
	}

	public static function check_build( WP_REST_Request $request ) {
		$params   = $request->get_json_params();
		$selected = PCB_Compat::selected_parts( $params['parts'] ?? array() );
		$changed  = true;
		while ( $changed ) {
			$changed = false;
			foreach ( $selected as $category => $value ) {
				if ( PCB_Compat::is_multi( $category ) ) {
					$kept_parts = array();
					foreach ( PCB_Compat::as_list( $selected, $category ) as $part ) {
						if ( PCB_Compat::is_compatible( $category, $part, $selected, true ) ) {
							$kept_parts[] = $part;
						} else {
							$changed = true;
						}
					}
					if ( $kept_parts ) {
						$selected[ $category ] = $kept_parts;
					} else {
						unset( $selected[ $category ] );
					}
				} else {
					$part = PCB_Compat::first_part( $selected, $category );
					if ( $part && ! PCB_Compat::is_compatible( $category, $part, $selected, true ) ) {
						unset( $selected[ $category ] );
						$changed = true;
					}
				}
			}
			$overflow = PCB_Compat::overflow_category( $selected );
			if ( $overflow ) {
				$list = PCB_Compat::as_list( $selected, $overflow );
				if ( $list ) {
					array_pop( $list );
					if ( $list ) {
						$selected[ $overflow ] = $list;
					} else {
						unset( $selected[ $overflow ] );
					}
					$changed = true;
				}
			}
		}
		return rest_ensure_response(
			array(
				'parts'    => PCB_Compat::public_selection( $selected ),
				'required' => PCB_Compat::required_categories( $selected ),
				'complete' => PCB_Compat::is_build_complete( $selected ),
			)
		);
	}

	public static function create_build( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-PCB-Nonce' );
		if ( ! wp_verify_nonce( $nonce, 'pcb_public' ) ) {
			return new WP_Error( 'pcb_bad_nonce', 'Invalid form token.', array( 'status' => 403 ) );
		}

		$params   = $request->get_json_params();
		$selected = PCB_Compat::selected_parts( $params['parts'] ?? array() );
		if ( ! PCB_Compat::validate_build( $selected ) ) {
			return new WP_Error( 'pcb_incomplete', 'Select at least one compatible part first.', array( 'status' => 400 ) );
		}

		$name      = sanitize_text_field( $params['name'] ?? '' );
		$phone     = sanitize_text_field( $params['phone'] ?? '' );
		$email     = sanitize_email( $params['email'] ?? '' );
		$city      = sanitize_text_field( $params['city'] ?? '' );
		$timeframe = sanitize_text_field( $params['timeframe'] ?? '' );

		if ( strlen( $name ) < 2 ) {
			return new WP_Error( 'pcb_name', 'Name is required.', array( 'status' => 400 ) );
		}
		if ( ! preg_match( '/^[0-9+\-\s()]{7,20}$/', $phone ) ) {
			return new WP_Error( 'pcb_phone', 'A valid phone number is required.', array( 'status' => 400 ) );
		}
		if ( ! empty( $params['email'] ) && ! is_email( $email ) ) {
			return new WP_Error( 'pcb_email', 'Enter a valid email address.', array( 'status' => 400 ) );
		}

		global $wpdb;
		$token = strtolower( wp_generate_password( 16, false, false ) );
		$parts = PCB_Compat::ids_from_selection( $selected );

		$wpdb->insert(
			PCB_DB::table( 'builds' ),
			array(
				'token'      => $token,
				'parts'      => wp_json_encode( $parts ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s' )
		);
		$build_id = (int) $wpdb->insert_id;

		$wpdb->insert(
			PCB_DB::table( 'leads' ),
			array(
				'build_id'   => $build_id,
				'name'       => $name,
				'phone'      => $phone,
				'email'      => $email,
				'city'       => $city,
				'timeframe'  => $timeframe,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return rest_ensure_response(
			array(
				'token' => $token,
				'url'   => PCB_Frontend::build_url( $token ),
			)
		);
	}

	public static function get_build( WP_REST_Request $request ) {
		$build = PCB_Frontend::load_build( sanitize_text_field( $request['token'] ) );
		if ( ! $build ) {
			return new WP_Error( 'pcb_missing', 'Build not found.', array( 'status' => 404 ) );
		}
		return rest_ensure_response( $build );
	}
}
