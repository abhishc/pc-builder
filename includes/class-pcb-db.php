<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PCB_DB {
	const VERSION = '1.0.0';

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'pcb_' . $name;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'pcb_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$parts   = self::table( 'parts' );
		$builds  = self::table( 'builds' );
		$leads   = self::table( 'leads' );
		$log     = self::table( 'sync_log' );

		dbDelta(
			"CREATE TABLE {$parts} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				opendb_id char(36) NOT NULL,
				category varchar(32) NOT NULL,
				name varchar(255) NOT NULL,
				manufacturer varchar(128) NOT NULL DEFAULT '',
				series varchar(191) NOT NULL DEFAULT '',
				variant varchar(191) NOT NULL DEFAULT '',
				family_key varchar(191) NOT NULL DEFAULT '',
				socket varchar(64) NOT NULL DEFAULT '',
				form_factor varchar(64) NOT NULL DEFAULT '',
				ram_type varchar(32) NOT NULL DEFAULT '',
				interface varchar(64) NOT NULL DEFAULT '',
				tdp int(11) DEFAULT NULL,
				wattage int(11) DEFAULT NULL,
				length_mm int(11) DEFAULT NULL,
				height_mm int(11) DEFAULT NULL,
				capacity int(11) DEFAULT NULL,
				specs longtext NOT NULL,
				search_text text NOT NULL,
				sync_token varchar(32) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY opendb_id (opendb_id),
				KEY category (category),
				KEY family_key (family_key),
				KEY socket (socket),
				KEY ram_type (ram_type),
				KEY category_name (category, name)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$builds} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token varchar(32) NOT NULL,
				parts longtext NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token (token)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$leads} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				build_id bigint(20) unsigned NOT NULL,
				name varchar(191) NOT NULL,
				phone varchar(64) NOT NULL,
				email varchar(191) NOT NULL DEFAULT '',
				city varchar(191) NOT NULL DEFAULT '',
				timeframe varchar(191) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY build_id (build_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$log} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				started_at datetime NOT NULL,
				finished_at datetime DEFAULT NULL,
				status varchar(32) NOT NULL,
				message text NOT NULL,
				counts longtext NOT NULL,
				PRIMARY KEY  (id)
			) {$charset};"
		);

		update_option( 'pcb_db_version', self::VERSION );
	}

	public static function get_part_by_opendb_id( $opendb_id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table( 'parts' ) . ' WHERE opendb_id = %s',
				$opendb_id
			),
			ARRAY_A
		);
		return $row ? self::hydrate_part( $row ) : null;
	}

	public static function get_parts_by_ids( $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'sanitize_text_field', (array) $ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		$sql          = $wpdb->prepare(
			'SELECT * FROM ' . self::table( 'parts' ) . " WHERE opendb_id IN ({$placeholders})",
			$ids
		);
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$part                      = self::hydrate_part( $row );
			$out[ $part['opendb_id'] ] = $part;
		}
		return $out;
	}

	public static function hydrate_part( $row ) {
		$row['specs'] = json_decode( $row['specs'], true );
		if ( ! is_array( $row['specs'] ) ) {
			$row['specs'] = array();
		}
		$row['tdp']       = null === $row['tdp'] ? null : (int) $row['tdp'];
		$row['wattage']   = null === $row['wattage'] ? null : (int) $row['wattage'];
		$row['length_mm'] = null === $row['length_mm'] ? null : (int) $row['length_mm'];
		$row['height_mm'] = null === $row['height_mm'] ? null : (int) $row['height_mm'];
		$row['capacity']  = null === $row['capacity'] ? null : (int) $row['capacity'];
		return $row;
	}

	public static function public_part( $part ) {
		return array(
			'id'           => $part['opendb_id'],
			'category'     => $part['category'],
			'name'         => $part['name'],
			'manufacturer' => $part['manufacturer'],
			'series'       => $part['series'],
			'family_key'   => $part['family_key'],
			'socket'       => $part['socket'],
			'form_factor'  => $part['form_factor'],
			'ram_type'     => $part['ram_type'],
			'tdp'          => $part['tdp'],
			'wattage'      => $part['wattage'],
			'capacity'     => $part['capacity'],
			'summary'      => self::part_summary( $part ),
		);
	}

	public static function part_summary( $part ) {
		$bits = array();
		if ( ! empty( $part['socket'] ) ) {
			$bits[] = $part['socket'];
		}
		if ( ! empty( $part['form_factor'] ) ) {
			$bits[] = $part['form_factor'];
		}
		if ( ! empty( $part['ram_type'] ) ) {
			$bits[] = $part['ram_type'];
		}
		if ( ! empty( $part['capacity'] ) ) {
			$bits[] = $part['capacity'] . ' GB';
		}
		if ( ! empty( $part['tdp'] ) ) {
			$bits[] = $part['tdp'] . ' W';
		}
		if ( ! empty( $part['wattage'] ) ) {
			$bits[] = $part['wattage'] . ' W';
		}
		return implode( ' · ', $bits );
	}
}
