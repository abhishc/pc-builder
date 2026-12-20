<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PCB_Sync {
	const ZIP_URL = 'https://codeload.github.com/buildcores/buildcores-open-db/zip/refs/heads/main';

	public static function categories() {
		return array( 'CPU', 'Motherboard', 'RAM', 'GPU', 'Storage', 'PSU', 'PCCase', 'CPUCooler' );
	}

	public static function cli_sync() {
		$result = self::run();
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( 'OpenDB sync completed.' );
	}

	public static function run() {
		if ( get_transient( 'pcb_sync_lock' ) ) {
			return new WP_Error( 'pcb_sync_locked', 'A sync is already running.' );
		}

		set_transient( 'pcb_sync_lock', 1, 30 * MINUTE_IN_SECONDS );
		self::set_status( 'running', 'Sync started.' );

		global $wpdb;
		$started = current_time( 'mysql' );
		$wpdb->insert(
			PCB_DB::table( 'sync_log' ),
			array(
				'started_at' => $started,
				'status'     => 'running',
				'message'    => 'Sync started.',
				'counts'     => '{}',
			),
			array( '%s', '%s', '%s', '%s' )
		);
		$log_id = (int) $wpdb->insert_id;

		$result = self::import();

		$finished = current_time( 'mysql' );
		if ( is_wp_error( $result ) ) {
			$wpdb->update(
				PCB_DB::table( 'sync_log' ),
				array(
					'finished_at' => $finished,
					'status'      => 'error',
					'message'     => $result->get_error_message(),
				),
				array( 'id' => $log_id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			self::set_status( 'error', $result->get_error_message() );
			delete_transient( 'pcb_sync_lock' );
			return $result;
		}

		$wpdb->update(
			PCB_DB::table( 'sync_log' ),
			array(
				'finished_at' => $finished,
				'status'      => 'success',
				'message'     => 'Sync completed.',
				'counts'      => wp_json_encode( $result ),
			),
			array( 'id' => $log_id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		update_option(
			'pcb_last_sync',
			array(
				'time'   => $finished,
				'counts' => $result,
			)
		);
		self::set_status( 'success', 'Sync completed.' );
		delete_transient( 'pcb_sync_lock' );
		return $result;
	}

	private static function import() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'pcb_no_zip', 'PHP ZipArchive is required to sync OpenDB.' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();

		$tmp = download_url( self::ZIP_URL, 300 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$workdir = trailingslashit( get_temp_dir() ) . 'pcb-opendb-' . wp_generate_password( 8, false );
		wp_mkdir_p( $workdir );

		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp ) ) {
			wp_delete_file( $tmp );
			self::rrmdir( $workdir );
			return new WP_Error( 'pcb_zip_open', 'Unable to open the OpenDB archive.' );
		}
		$zip->extractTo( $workdir );
		$zip->close();
		wp_delete_file( $tmp );

		$root = self::find_opendb_root( $workdir );
		if ( ! $root ) {
			self::rrmdir( $workdir );
			return new WP_Error( 'pcb_zip_layout', 'OpenDB archive did not contain an open-db directory.' );
		}

		global $wpdb;
		$table      = PCB_DB::table( 'parts' );
		$sync_token = wp_generate_password( 12, false );
		$counts     = array();

		foreach ( self::categories() as $category ) {
			$dir = trailingslashit( $root ) . $category;
			if ( ! is_dir( $dir ) ) {
				$counts[ $category ] = 0;
				continue;
			}

			$imported = 0;
			$files    = glob( trailingslashit( $dir ) . '*.json' );
			foreach ( (array) $files as $file ) {
				$raw = file_get_contents( $file );
				if ( false === $raw ) {
					continue;
				}
				$data = json_decode( $raw, true );
				if ( ! is_array( $data ) ) {
					continue;
				}
				$row = self::normalize( $category, $data );
				if ( ! $row ) {
					continue;
				}
				$row['sync_token'] = $sync_token;
				$wpdb->replace( $table, $row );
				++$imported;
			}
			$counts[ $category ] = $imported;
		}

		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . $table . ' WHERE sync_token <> %s',
				$sync_token
			)
		);

		self::rrmdir( $workdir );
		return $counts;
	}

	private static function find_opendb_root( $workdir ) {
		$direct = trailingslashit( $workdir ) . 'open-db';
		if ( is_dir( $direct ) ) {
			return $direct;
		}
		$matches = glob( trailingslashit( $workdir ) . '*/open-db' );
		return ! empty( $matches[0] ) ? $matches[0] : '';
	}

	public static function normalize( $category, $data ) {
		$opendb_id = isset( $data['opendb_id'] ) ? sanitize_text_field( $data['opendb_id'] ) : '';
		$meta      = isset( $data['metadata'] ) && is_array( $data['metadata'] ) ? $data['metadata'] : array();
		$name      = isset( $meta['name'] ) ? sanitize_text_field( $meta['name'] ) : '';
		if ( '' === $opendb_id || '' === $name ) {
			return null;
		}

		$manufacturer = isset( $meta['manufacturer'] ) ? sanitize_text_field( $meta['manufacturer'] ) : '';
		$series       = isset( $meta['series'] ) ? sanitize_text_field( $meta['series'] ) : ( isset( $data['series'] ) ? sanitize_text_field( $data['series'] ) : '' );
		$variant      = isset( $meta['variant'] ) ? sanitize_text_field( $meta['variant'] ) : '';
		$specs        = self::extract_specs( $category, $data );

		$family_key = '';
		switch ( $category ) {
			case 'CPU':
			case 'Motherboard':
				$family_key = $specs['socket'];
				break;
			case 'RAM':
				$family_key = $specs['ram_type'];
				break;
			case 'GPU':
				$family_key = $specs['chipset'];
				break;
			case 'Storage':
				$family_key = trim( $specs['storage_type'] . ' ' . $specs['form_factor'] );
				break;
			case 'PSU':
			case 'PCCase':
				$family_key = $specs['form_factor'];
				break;
			case 'CPUCooler':
				$family_key = ! empty( $specs['water_cooled'] ) ? 'liquid' : 'air';
				break;
		}

		$search = strtolower( implode( ' ', array_filter( array( $name, $manufacturer, $series, $variant, $specs['socket'], $specs['form_factor'], $specs['ram_type'], $specs['chipset'] ) ) ) );

		return array(
			'opendb_id'    => $opendb_id,
			'category'     => $category,
			'name'         => $name,
			'manufacturer' => $manufacturer,
			'series'       => $series,
			'variant'      => $variant,
			'family_key'   => $family_key,
			'socket'       => $specs['socket'],
			'form_factor'  => $specs['form_factor'],
			'ram_type'     => $specs['ram_type'],
			'interface'    => $specs['interface'],
			'tdp'          => $specs['tdp'],
			'wattage'      => $specs['wattage'],
			'length_mm'    => $specs['length_mm'],
			'height_mm'    => $specs['height_mm'],
			'capacity'     => $specs['capacity'],
			'specs'        => wp_json_encode( $specs ),
			'search_text'  => $search,
		);
	}

	private static function extract_specs( $category, $data ) {
		$specs = array(
			'socket'            => '',
			'form_factor'       => '',
			'ram_type'          => '',
			'interface'         => '',
			'chipset'           => '',
			'storage_type'      => '',
			'tdp'               => null,
			'wattage'           => null,
			'length_mm'         => null,
			'height_mm'         => null,
			'capacity'          => null,
			'ram_slots'         => null,
			'ram_max'           => null,
			'module_qty'        => null,
			'm2_slots'          => 0,
			'sata_ports'        => 0,
			'pcie_slots'        => null,
			'has_igpu'          => false,
			'water_cooled'      => false,
			'cpu_sockets'       => array(),
			'mb_form_factors'   => array(),
			'psu_form_factors'  => array(),
			'max_gpu_length'    => null,
			'max_cooler_height' => null,
			'max_psu_length'    => null,
			'cooler_watts'      => null,
			'gpu_psu_reco'      => null,
			'memory_types'      => array(),
			'cpu_support_ids'   => array(),
			'cpu_list_complete' => false,
		);

		if ( 'CPU' === $category ) {
			$specs['socket'] = self::str( $data, 'socket' );
			$specs['tdp']    = self::num(
				$data['specifications']['tdp'] ?? ( $data['cpuThermalPower']['maximumPowerW'] ?? ( $data['processorBasePowerW'] ?? ( $data['estimatedPowerW'] ?? null ) ) )
			);
			$types = $data['specifications']['memory']['types'] ?? array();
			$specs['memory_types'] = is_array( $types ) ? array_values( array_filter( array_map( 'strval', $types ) ) ) : array();
			$igpu_model            = $data['specifications']['integratedGraphics']['model'] ?? '';
			$specs['has_igpu']     = ! empty( $data['hasIntegratedGraphics'] ) || ( is_string( $igpu_model ) && '' !== $igpu_model && 'None' !== $igpu_model );
		}

		if ( 'Motherboard' === $category ) {
			$specs['socket']      = self::str( $data, 'socket' );
			$specs['form_factor'] = self::str( $data, 'form_factor' );
			$specs['chipset']     = self::str( $data, 'chipset' );
			$specs['ram_type']    = self::str( $data['memory'] ?? array(), 'ram_type' );
			$specs['ram_slots']   = self::num( $data['memory']['slots'] ?? null );
			$specs['ram_max']     = self::num( $data['memory']['max'] ?? null );
			$specs['m2_slots']    = array_key_exists( 'm2_slots', $data ) && is_array( $data['m2_slots'] ) ? count( $data['m2_slots'] ) : null;
			if ( isset( $data['pcie_slots'] ) && is_array( $data['pcie_slots'] ) ) {
				$pcie = 0;
				foreach ( $data['pcie_slots'] as $slot ) {
					$qty   = isset( $slot['quantity'] ) ? (int) $slot['quantity'] : 1;
					$lanes = isset( $slot['lanes'] ) && null !== $slot['lanes'] ? (int) $slot['lanes'] : 0;
					if ( 0 === $lanes || $lanes >= 4 ) {
						$pcie += max( 1, $qty );
					}
				}
				$specs['pcie_slots'] = $pcie;
			}
			if ( isset( $data['storage_devices'] ) && is_array( $data['storage_devices'] ) ) {
				$specs['sata_ports'] = (int) ( $data['storage_devices']['sata_6_gb_s'] ?? 0 ) + (int) ( $data['storage_devices']['sata_3_gb_s'] ?? 0 );
			} else {
				$specs['sata_ports'] = null;
			}
			$support              = $data['cpuSupport'] ?? array();
			$specs['cpu_list_complete'] = ! empty( $support['isCpuListComplete'] );
			if ( ! empty( $support['entries'] ) && is_array( $support['entries'] ) ) {
				foreach ( $support['entries'] as $entry ) {
					if ( ! empty( $entry['cpuPartId'] ) ) {
						$specs['cpu_support_ids'][] = (string) $entry['cpuPartId'];
					}
				}
			}
		}

		if ( 'RAM' === $category ) {
			$specs['ram_type']    = self::str( $data, 'ram_type' );
			$specs['form_factor'] = self::str( $data, 'form_factor' );
			$specs['capacity']    = self::num( $data['capacity'] ?? null );
			$specs['module_qty']  = self::num( $data['modules']['quantity'] ?? null );
			$specs['height_mm']   = self::num( $data['height'] ?? null );
		}

		if ( 'GPU' === $category ) {
			$specs['chipset']      = self::str( $data, 'chipset' );
			$specs['interface']    = self::str( $data, 'interface' );
			$specs['tdp']          = self::num( $data['tdp'] ?? ( $data['estimatedPowerW'] ?? null ) );
			$specs['length_mm']    = self::num( $data['length'] ?? null );
			$specs['capacity']     = self::num( $data['memory'] ?? null );
			$specs['gpu_psu_reco'] = self::num( $data['manufacturerSystemPsuRecommendationW'] ?? null );
			$specs['form_factor']  = self::str( $data['pcieCard'] ?? array(), 'bracketProfile' );
		}

		if ( 'Storage' === $category ) {
			$specs['storage_type'] = self::str( $data, 'storage_type' );
			$specs['form_factor']  = self::str( $data, 'form_factor' );
			$specs['interface']    = self::str( $data, 'interface' );
			$specs['capacity']     = self::num( $data['capacity'] ?? null );
		}

		if ( 'PSU' === $category ) {
			$specs['wattage']     = self::num( $data['wattage'] ?? null );
			$specs['form_factor'] = self::str( $data, 'form_factor' );
			$specs['length_mm']   = self::num( $data['length'] ?? null );
		}

		if ( 'PCCase' === $category ) {
			$specs['form_factor']        = self::str( $data, 'form_factor' );
			$specs['mb_form_factors']    = is_array( $data['supported_motherboard_form_factors'] ?? null ) ? array_values( $data['supported_motherboard_form_factors'] ) : array();
			$specs['psu_form_factors']   = is_array( $data['supported_power_supply_form_factors'] ?? null ) ? array_values( $data['supported_power_supply_form_factors'] ) : array();
			$specs['max_gpu_length']     = self::num( $data['max_video_card_length'] ?? null );
			$specs['max_cooler_height']  = self::num( $data['max_cpu_cooler_height'] ?? null );
			$specs['max_psu_length']     = self::num( $data['max_psu_length'] ?? null );
		}

		if ( 'CPUCooler' === $category ) {
			$specs['cpu_sockets']  = is_array( $data['cpu_sockets'] ?? null ) ? array_values( $data['cpu_sockets'] ) : array();
			$specs['height_mm']    = self::num( $data['height'] ?? null );
			$specs['water_cooled'] = ! empty( $data['water_cooled'] );
			$specs['cooler_watts'] = self::num( $data['coolerThermalCapacity']['watts'] ?? null );
			$specs['socket']       = implode( ',', $specs['cpu_sockets'] );
		}

		return $specs;
	}

	private static function str( $data, $key ) {
		if ( ! is_array( $data ) || ! isset( $data[ $key ] ) || null === $data[ $key ] ) {
			return '';
		}
		return sanitize_text_field( (string) $data[ $key ] );
	}

	private static function num( $value ) {
		if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		return (int) round( (float) $value );
	}

	private static function set_status( $status, $message ) {
		update_option(
			'pcb_sync_status',
			array(
				'status'  => $status,
				'message' => $message,
				'time'    => current_time( 'mysql' ),
			)
		);
	}

	private static function rrmdir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		foreach ( (array) $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . DIRECTORY_SEPARATOR . $item;
			if ( is_dir( $path ) ) {
				self::rrmdir( $path );
			} else {
				wp_delete_file( $path );
			}
		}
		rmdir( $dir );
	}
}
