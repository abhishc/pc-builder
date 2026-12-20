<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PCB_Compat {
	public static function categories() {
		return array(
			'CPU'        => 'CPU',
			'Motherboard'=> 'Motherboard',
			'RAM'        => 'Memory',
			'GPU'        => 'Graphics Card',
			'Storage'    => 'Storage',
			'PSU'        => 'Power Supply',
			'PCCase'     => 'Case',
			'CPUCooler'  => 'CPU Cooler',
		);
	}

	public static function multi_categories() {
		return array( 'RAM', 'Storage', 'GPU' );
	}

	public static function is_multi( $category ) {
		return in_array( $category, self::multi_categories(), true );
	}

	public static function required_categories( $selected ) {
		return array();
	}

	public static function as_list( $selected, $category ) {
		if ( empty( $selected[ $category ] ) ) {
			return array();
		}
		$value = $selected[ $category ];
		if ( isset( $value['opendb_id'] ) ) {
			return array( $value );
		}
		return array_values( array_filter( (array) $value ) );
	}

	public static function first_part( $selected, $category ) {
		$list = self::as_list( $selected, $category );
		return $list ? $list[0] : null;
	}

	public static function selected_parts( $ids_by_category ) {
		$flat = array();
		foreach ( (array) $ids_by_category as $value ) {
			foreach ( (array) $value as $opendb_id ) {
				$opendb_id = sanitize_text_field( $opendb_id );
				if ( $opendb_id ) {
					$flat[] = $opendb_id;
				}
			}
		}
		$parts = PCB_DB::get_parts_by_ids( $flat );
		$out   = array();
		foreach ( (array) $ids_by_category as $category => $value ) {
			$ids = self::is_multi( $category ) ? (array) $value : array( $value );
			foreach ( $ids as $opendb_id ) {
				$opendb_id = sanitize_text_field( $opendb_id );
				if ( ! $opendb_id || empty( $parts[ $opendb_id ] ) || $parts[ $opendb_id ]['category'] !== $category ) {
					continue;
				}
				if ( self::is_multi( $category ) ) {
					$out[ $category ][] = $parts[ $opendb_id ];
				} else {
					$out[ $category ] = $parts[ $opendb_id ];
					break;
				}
			}
		}
		return $out;
	}

	public static function public_selection( $selected ) {
		$out = array();
		foreach ( $selected as $category => $value ) {
			if ( self::is_multi( $category ) ) {
				$out[ $category ] = array();
				foreach ( self::as_list( $selected, $category ) as $part ) {
					$out[ $category ][] = PCB_DB::public_part( $part );
				}
			} else {
				$part = self::first_part( $selected, $category );
				if ( $part ) {
					$out[ $category ] = PCB_DB::public_part( $part );
				}
			}
		}
		return $out;
	}

	public static function ids_from_selection( $selected ) {
		$out = array();
		foreach ( $selected as $category => $value ) {
			if ( self::is_multi( $category ) ) {
				$out[ $category ] = array();
				foreach ( self::as_list( $selected, $category ) as $part ) {
					$out[ $category ][] = $part['opendb_id'];
				}
			} else {
				$part = self::first_part( $selected, $category );
				if ( $part ) {
					$out[ $category ] = $part['opendb_id'];
				}
			}
		}
		return $out;
	}

	public static function is_build_complete( $selected ) {
		return self::validate_build( $selected );
	}

	public static function validate_build( $selected ) {
		if ( empty( $selected ) ) {
			return false;
		}
		foreach ( $selected as $category => $value ) {
			foreach ( self::as_list( $selected, $category ) as $part ) {
				if ( ! self::is_compatible( $category, $part, $selected, true ) ) {
					return false;
				}
			}
		}
		return self::aggregates_fit( $selected );
	}

	public static function list_parts( $category, $selected, $search = '', $family_only = false, $limit = 40, $family_key = '' ) {
		global $wpdb;
		$table  = PCB_DB::table( 'parts' );
		$where  = array( 'category = %s' );
		$params = array( $category );

		$family_part = self::first_part( $selected, $category );
		if ( $family_only && '' === $family_key && ! empty( $family_part['family_key'] ) ) {
			$family_key = $family_part['family_key'];
		}
		if ( $family_only && '' !== $family_key ) {
			$where[]  = 'family_key = %s';
			$params[] = $family_key;
		}

		if ( '' !== $search ) {
			$where[]  = 'search_text LIKE %s';
			$params[] = '%' . $wpdb->esc_like( strtolower( $search ) ) . '%';
		}

		$cpu = self::first_part( $selected, 'CPU' );
		$mb  = self::first_part( $selected, 'Motherboard' );
		if ( 'Motherboard' === $category && $cpu && ! empty( $cpu['socket'] ) ) {
			$where[]  = 'socket = %s';
			$params[] = $cpu['socket'];
		}
		if ( 'RAM' === $category ) {
			$ram_type = $mb['ram_type'] ?? '';
			if ( ! $ram_type && $cpu && ! empty( $cpu['specs']['memory_types'][0] ) && 1 === count( $cpu['specs']['memory_types'] ) ) {
				$ram_type = $cpu['specs']['memory_types'][0];
			}
			if ( $ram_type ) {
				$where[]  = 'ram_type = %s';
				$params[] = $ram_type;
			}
		}
		if ( 'CPUCooler' === $category && $cpu && ! empty( $cpu['socket'] ) ) {
			$where[]  = 'socket LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $cpu['socket'] ) . '%';
		}

		$sql  = 'SELECT * FROM ' . $table . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY name ASC LIMIT 800';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$part = PCB_DB::hydrate_part( $row );
			if ( 'CPU' !== $category && ! self::first_part( $selected, 'CPU' ) ) {
				continue;
			}
			if ( ! self::is_compatible( $category, $part, $selected ) ) {
				continue;
			}
			$out[] = PCB_DB::public_part( $part );
			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		return $out;
	}

	public static function is_compatible( $category, $part, $selected, $already_selected = false ) {
		$cpu   = self::first_part( $selected, 'CPU' );
		$mb    = self::first_part( $selected, 'Motherboard' );
		$rams  = self::as_list( $selected, 'RAM' );
		$gpus  = self::as_list( $selected, 'GPU' );
		$psu   = self::first_part( $selected, 'PSU' );
		$case  = self::first_part( $selected, 'PCCase' );
		$cool  = self::first_part( $selected, 'CPUCooler' );
		$stores = self::as_list( $selected, 'Storage' );
		$ram   = $rams ? $rams[0] : null;
		$gpu   = $gpus ? $gpus[0] : null;
		$store = $stores ? $stores[0] : null;

		if ( 'CPU' === $category ) {
			if ( $mb && ! self::cpu_fits_motherboard( $part, $mb ) ) {
				return false;
			}
			if ( $cool && ! self::cooler_fits_cpu( $cool, $part ) ) {
				return false;
			}
			foreach ( $rams as $ram_item ) {
				if ( ! empty( $part['specs']['memory_types'] ) && ! in_array( $ram_item['ram_type'], $part['specs']['memory_types'], true ) ) {
					return false;
				}
			}
			return true;
		}

		if ( ! $cpu ) {
			return false;
		}

		if ( 'Motherboard' === $category ) {
			if ( ! self::cpu_fits_motherboard( $cpu, $part ) ) {
				return false;
			}
			foreach ( $rams as $ram_item ) {
				if ( $part['ram_type'] && $ram_item['ram_type'] && $part['ram_type'] !== $ram_item['ram_type'] ) {
					return false;
				}
			}
			if ( $case && ! self::case_fits_motherboard( $case, $part ) ) {
				return false;
			}
			foreach ( $stores as $store_item ) {
				if ( ! self::storage_fits_motherboard( $store_item, $part ) ) {
					return false;
				}
			}
			if ( $already_selected ) {
				return true;
			}
			$trial = $selected;
			$trial['Motherboard'] = $part;
			return self::aggregates_fit( $trial );
		}

		if ( 'RAM' === $category ) {
			if ( self::is_sodimm( $part['form_factor'] ) ) {
				return false;
			}
			$type = $mb['ram_type'] ?? '';
			if ( $type && $part['ram_type'] && $type !== $part['ram_type'] ) {
				return false;
			}
			if ( ! $type && ! empty( $cpu['specs']['memory_types'] ) && $part['ram_type'] && ! in_array( $part['ram_type'], $cpu['specs']['memory_types'], true ) ) {
				return false;
			}
			if ( $already_selected ) {
				return true;
			}
			$trial        = $selected;
			$trial['RAM'] = $rams;
			$trial['RAM'][] = $part;
			return self::ram_fits( $trial );
		}

		if ( 'GPU' === $category ) {
			if ( $case && ! self::case_fits_gpu( $case, $part ) ) {
				return false;
			}
			if ( $already_selected ) {
				return true;
			}
			$trial        = $selected;
			$trial['GPU'] = $gpus;
			$trial['GPU'][] = $part;
			return self::gpu_fits( $trial );
		}

		if ( 'Storage' === $category ) {
			if ( $mb && ! self::storage_fits_motherboard( $part, $mb ) ) {
				return false;
			}
			if ( $already_selected ) {
				return true;
			}
			$trial            = $selected;
			$trial['Storage'] = $stores;
			$trial['Storage'][] = $part;
			return self::storage_fits( $trial );
		}

		if ( 'CPUCooler' === $category ) {
			if ( ! self::cooler_fits_cpu( $part, $cpu ) ) {
				return false;
			}
			if ( $case && ! self::case_fits_cooler( $case, $part ) ) {
				return false;
			}
			return true;
		}

		if ( 'PSU' === $category ) {
			$needed = self::required_wattage( $selected, $cpu );
			if ( $needed && ! empty( $part['wattage'] ) && $part['wattage'] < $needed ) {
				return false;
			}
			if ( $case && ! self::case_fits_psu( $case, $part ) ) {
				return false;
			}
			return true;
		}

		if ( 'PCCase' === $category ) {
			if ( $mb && ! self::case_fits_motherboard( $part, $mb ) ) {
				return false;
			}
			foreach ( $gpus as $gpu_item ) {
				if ( ! self::case_fits_gpu( $part, $gpu_item ) ) {
					return false;
				}
			}
			if ( $cool && ! self::case_fits_cooler( $part, $cool ) ) {
				return false;
			}
			if ( $psu && ! self::case_fits_psu( $part, $psu ) ) {
				return false;
			}
			return true;
		}

		return true;
	}

	public static function required_wattage( $selected, $cpu = null, $gpu = null ) {
		$cpu   = $cpu ?: self::first_part( $selected, 'CPU' );
		$gpus  = $gpu ? array( $gpu ) : self::as_list( $selected, 'GPU' );
		$cpu_w = $cpu['tdp'] ?? 65;
		$gpu_w = 0;
		$reco  = 0;
		foreach ( $gpus as $gpu_item ) {
			$gpu_w += (int) ( $gpu_item['tdp'] ?? 0 );
			$reco   = max( $reco, (int) ( $gpu_item['specs']['gpu_psu_reco'] ?? 0 ) );
		}
		$need = (int) $cpu_w + (int) $gpu_w + 150;
		if ( $reco > $need ) {
			$need = $reco;
		}
		return $need;
	}

	public static function aggregates_fit( $selected ) {
		return self::ram_fits( $selected ) && self::storage_fits( $selected ) && self::gpu_fits( $selected );
	}

	public static function ram_fits( $selected ) {
		$mb   = self::first_part( $selected, 'Motherboard' );
		$rams = self::as_list( $selected, 'RAM' );

		$modules  = 0;
		$capacity = 0;
		foreach ( $rams as $ram ) {
			$modules  += (int) ( $ram['specs']['module_qty'] ?? 1 );
			$capacity += (int) ( $ram['capacity'] ?? 0 );
		}
		if ( $mb && ! empty( $mb['specs']['ram_slots'] ) && $modules > (int) $mb['specs']['ram_slots'] ) {
			return false;
		}
		if ( $mb && ! empty( $mb['specs']['ram_max'] ) && $capacity > (int) $mb['specs']['ram_max'] ) {
			return false;
		}
		return true;
	}

	public static function storage_fits( $selected ) {
		$mb     = self::first_part( $selected, 'Motherboard' );
		$stores = self::as_list( $selected, 'Storage' );
		$m2     = 0;
		$sata   = 0;
		foreach ( $stores as $storage ) {
			$form      = $storage['form_factor'];
			$interface = $storage['interface'];
			$is_m2     = ( 0 === strpos( $form, 'M.2' ) ) || ( false !== stripos( $interface, 'M.2' ) );
			if ( $is_m2 ) {
				++$m2;
			} else {
				++$sata;
			}
		}
		if ( $mb && null !== ( $mb['specs']['m2_slots'] ?? null ) && $m2 > (int) $mb['specs']['m2_slots'] ) {
			return false;
		}
		if ( $mb && null !== ( $mb['specs']['sata_ports'] ?? null ) && $sata > (int) $mb['specs']['sata_ports'] ) {
			return false;
		}
		return true;
	}

	public static function gpu_fits( $selected ) {
		$mb   = self::first_part( $selected, 'Motherboard' );
		$gpus = self::as_list( $selected, 'GPU' );
		if ( $mb && null !== ( $mb['specs']['pcie_slots'] ?? null ) && count( $gpus ) > (int) $mb['specs']['pcie_slots'] ) {
			return false;
		}
		return true;
	}

	public static function overflow_category( $selected ) {
		if ( ! self::ram_fits( $selected ) ) {
			return 'RAM';
		}
		if ( ! self::storage_fits( $selected ) ) {
			return 'Storage';
		}
		if ( ! self::gpu_fits( $selected ) ) {
			return 'GPU';
		}
		return '';
	}

	public static function can_add_more( $category, $selected ) {
		if ( ! self::is_multi( $category ) ) {
			return empty( $selected[ $category ] );
		}
		$mb = self::first_part( $selected, 'Motherboard' );
		if ( 'RAM' === $category ) {
			$used = 0;
			foreach ( self::as_list( $selected, 'RAM' ) as $ram ) {
				$used += (int) ( $ram['specs']['module_qty'] ?? 1 );
			}
			$slots = $mb['specs']['ram_slots'] ?? null;
			return null === $slots || $used < (int) $slots;
		}
		if ( 'Storage' === $category ) {
			$count = count( self::as_list( $selected, 'Storage' ) );
			$m2    = $mb['specs']['m2_slots'] ?? null;
			$sata  = $mb['specs']['sata_ports'] ?? null;
			if ( null === $m2 && null === $sata ) {
				return true;
			}
			$limit = 0;
			$limit += null === $m2 ? 99 : (int) $m2;
			$limit += null === $sata ? 99 : (int) $sata;
			return $count < $limit;
		}
		if ( 'GPU' === $category ) {
			$slots = $mb['specs']['pcie_slots'] ?? null;
			return null === $slots || count( self::as_list( $selected, 'GPU' ) ) < (int) $slots;
		}
		return true;
	}

	private static function cpu_fits_motherboard( $cpu, $mb ) {
		if ( ! empty( $mb['specs']['cpu_list_complete'] ) && ! empty( $mb['specs']['cpu_support_ids'] ) ) {
			return in_array( $cpu['opendb_id'], $mb['specs']['cpu_support_ids'], true );
		}
		if ( $cpu['socket'] && $mb['socket'] ) {
			return $cpu['socket'] === $mb['socket'];
		}
		return false;
	}

	private static function cooler_fits_cpu( $cooler, $cpu ) {
		$sockets = $cooler['specs']['cpu_sockets'] ?? array();
		if ( $cpu['socket'] && ! empty( $sockets ) && ! in_array( $cpu['socket'], $sockets, true ) ) {
			return false;
		}
		$watts = $cooler['specs']['cooler_watts'] ?? null;
		if ( $watts && ! empty( $cpu['tdp'] ) && $watts < $cpu['tdp'] ) {
			return false;
		}
		return true;
	}

	private static function case_fits_motherboard( $case, $mb ) {
		$supported = $case['specs']['mb_form_factors'] ?? array();
		if ( $mb['form_factor'] && ! empty( $supported ) && ! in_array( $mb['form_factor'], $supported, true ) ) {
			return false;
		}
		return true;
	}

	private static function case_fits_gpu( $case, $gpu ) {
		$max = $case['specs']['max_gpu_length'] ?? null;
		if ( $max && ! empty( $gpu['length_mm'] ) && $gpu['length_mm'] > $max ) {
			return false;
		}
		return true;
	}

	private static function case_fits_cooler( $case, $cooler ) {
		if ( ! empty( $cooler['specs']['water_cooled'] ) ) {
			return true;
		}
		$max = $case['specs']['max_cooler_height'] ?? null;
		if ( $max && ! empty( $cooler['height_mm'] ) && $cooler['height_mm'] > $max ) {
			return false;
		}
		return true;
	}

	private static function case_fits_psu( $case, $psu ) {
		$supported = $case['specs']['psu_form_factors'] ?? array();
		if ( $psu['form_factor'] && ! empty( $supported ) && ! in_array( $psu['form_factor'], $supported, true ) ) {
			return false;
		}
		$max = $case['specs']['max_psu_length'] ?? null;
		if ( $max && ! empty( $psu['length_mm'] ) && $psu['length_mm'] > $max ) {
			return false;
		}
		return true;
	}

	private static function storage_fits_motherboard( $storage, $mb ) {
		$form      = $storage['form_factor'];
		$interface = $storage['interface'];
		$is_m2     = ( 0 === strpos( $form, 'M.2' ) ) || ( false !== stripos( $interface, 'M.2' ) );
		$is_sata   = ( false !== stripos( $interface, 'SATA' ) ) || in_array( $form, array( '2.5"', '3.5"' ), true );

		if ( $is_m2 && null !== ( $mb['specs']['m2_slots'] ?? null ) && 0 === (int) $mb['specs']['m2_slots'] ) {
			return false;
		}
		if ( $is_sata && ! $is_m2 && null !== ( $mb['specs']['sata_ports'] ?? null ) && 0 === (int) $mb['specs']['sata_ports'] ) {
			return false;
		}
		return true;
	}

	private static function is_sodimm( $form_factor ) {
		return false !== stripos( (string) $form_factor, 'SO-DIMM' );
	}
}
