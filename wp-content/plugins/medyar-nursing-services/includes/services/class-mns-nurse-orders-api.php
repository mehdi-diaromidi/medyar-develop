<?php
/**
 * Nurse order list/detail whitelist (T-3.7 / API-NOR-1/2 / R-PRV-1/2).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Orders_Api {

	/**
	 * @param array<string,mixed> $params Params.
	 * @return array{data:array,meta:array}
	 */
	public static function list_for( int $nurse_user_id, array $params ): array {
		global $wpdb;
		$tab = isset( $params['tab'] ) ? sanitize_key( (string) $params['tab'] ) : 'upcoming';
		$p   = max( 1, isset( $params['p'] ) ? (int) $params['p'] : 1 );
		$per = min( 50, max( 1, isset( $params['per'] ) ? (int) $params['per'] : 10 ) );
		$ot  = MNS_DB::table( 'orders' );

		$where = 'nurse_user_id = %d';
		$args  = array( $nurse_user_id );
		if ( 'upcoming' === $tab || 'pending' === $tab ) {
			$where .= " AND status IN ('assigned','in_progress')";
		} elseif ( 'done' === $tab ) {
			$where .= " AND status IN ('service_ended','needs_review','completed','invoiced','paid','cancelled')";
		}

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ot} WHERE {$where}", $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$offset = ( $p - 1 ) * $per;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$ot} WHERE {$where} ORDER BY service_date ASC, slot_id ASC LIMIT %d OFFSET %d", array_merge( $args, array( $per, $offset ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$items[] = self::list_item( $row );
			}
		}
		// Orders the nurse gave back stay in the list as «لغوشده», without anything about the patient.
		if ( 1 === $p && ( 'all' === $tab || 'done' === $tab ) && class_exists( 'MNS_Nurse_Release', true ) ) {
			foreach ( MNS_Nurse_Release::released_orders( $nurse_user_id ) as $row ) {
				$item             = self::list_item( array_merge( $row, array( 'status' => 'cancelled', 'patient_id' => 0, 'steps' => '' ) ) );
				$item['released'] = true;
				$items[]          = $item;
				++$total;
			}
		}
		return array(
			'data' => array( 'items' => $items ),
			'meta' => array(
				'total' => $total,
				'pages' => (int) ceil( max( 1, $total ) / $per ),
				'per'   => $per,
				'p'     => $p,
			),
		);
	}

	/**
	 * Nothing is left for the nurse after the visit: checklist, report and (when the order has it) medicine are final.
	 *
	 * @param array<string,mixed> $row Order row.
	 */
	private static function work_finished( array $row ): bool {
		$steps = json_decode( (string) ( $row['steps'] ?? '' ), true );
		$state = static function ( string $key ) use ( $steps ): string {
			$step = is_array( $steps ) ? ( $steps[ $key ] ?? '' ) : '';
			return is_array( $step ) ? (string) ( $step['state'] ?? '' ) : (string) $step;
		};
		return 'done' === $state( 'checklist' ) && 'done' === $state( 'report' )
			&& ( 'done' === $state( 'drug' ) || ! MNS_Order_Items::needs_drug( (int) ( $row['id'] ?? 0 ) ) );
	}

	/**
	 * @param array<string,mixed> $row Order row.
	 * @return array<string,mixed>
	 */
	private static function list_item( array $row ): array {
		$svc    = MNS_Services::get( (int) $row['service_id'] );
		$status = (string) $row['status'];
		$tab    = 'upcoming';
		if ( in_array( $status, array( 'service_ended', 'needs_review' ), true ) ) {
			$tab = 'pending';
		} elseif ( in_array( $status, array( 'completed', 'cancelled' ), true ) ) {
			$tab = 'done';
		} elseif ( in_array( $status, array( 'assigned', 'in_progress' ), true ) ) {
			$tab = 'upcoming';
		} else {
			$tab = 'done';
		}
		$finished = in_array( $status, array( 'service_ended', 'needs_review' ), true ) && self::work_finished( $row );
		if ( $finished ) {
			$tab = 'done'; // no work left: it only waits for the patient (or for support).
		}
		$pat_name = '';
		if ( ! empty( $row['patient_id'] ) ) {
			global $wpdb;
			$pt = MNS_DB::table( 'patients' );
			$pat_name = (string) $wpdb->get_var(
				$wpdb->prepare( "SELECT name FROM {$pt} WHERE id = %d LIMIT 1", (int) $row['patient_id'] ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}
		$area = MNS_Locations::place_label( (string) $row['province_code'], (int) $row['city_id'], (int) $row['district_no'] );
		$url  = add_query_arg(
			'mns_order',
			rawurlencode( (string) $row['code'] ),
			MNS_Pages::panel_url( 'nurse', 'order-view' )
		);
		$item = array(
			'code'     => (string) $row['code'],
			'tracking' => (string) $row['code'],
			'service'  => MNS_Order_Items::title_for( (int) $row['id'], $svc ? (string) $svc['name'] : '' ),
			// Cards show the category; with several services they show the order title instead.
			'category' => MNS_Order_Items::is_multi( (int) $row['id'] ) ? MNS_Order_Items::title_for( (int) $row['id'] ) : ( $svc ? (string) ( $svc['category_label'] ?? '' ) : '' ),
			'cat_icon' => $svc ? MNS_Services::category_icon( (string) ( $svc['category'] ?? '' ) ) : '',
			'when'     => (string) $row['service_date'] . ' · ' . (string) $row['slot_id'],
			'status'   => $status,
			'tab'      => $tab,
			'awaiting_payment' => 'invoiced' === $status || ( 'service_ended' === $status && $finished ),
			'patient'  => $pat_name,
			'area'     => $area,
			'url'      => $url,
			'share'    => 0,
			'share_state' => 'none',
		);
		if ( MNS_Order_Status::contact_open( $status, $row['steps'] ?? null ) ) {
			$item['phone'] = (string) ( $row['contact_phone'] ?? '' );
			if ( ! empty( $row['address'] ) ) {
				$item['map_url'] = MNS_Geo_Point::map_url( MNS_Geo_Point::for_order( $row ), (string) $row['address'] );
			}
		}
		if ( ! $finished && in_array( $status, array( 'service_ended', 'needs_review' ), true ) ) {
			$st = json_decode( (string) ( $row['steps'] ?? '' ), true );
			$st = is_array( $st ) ? $st : array();
			$cl_state = is_array( $st['checklist'] ?? null ) ? (string) ( $st['checklist']['state'] ?? '' ) : (string) ( $st['checklist'] ?? '' );
			$dr_state = is_array( $st['drug'] ?? null ) ? (string) ( $st['drug']['state'] ?? '' ) : (string) ( $st['drug'] ?? '' );
			if ( 'done' !== $cl_state ) {
				$item['next'] = 'انجام خدمت';
				if ( class_exists( 'MNS_Checklist', true ) && class_exists( 'MNS_Order_Items', true ) ) {
					$oid_n = (int) ( $row['id'] ?? 0 );
					$prog_d = 0;
					$prog_t = 0;
					$asked  = array();
					$seen_s = array();
					foreach ( MNS_Order_Items::checklist_groups( $oid_n ) as $g ) {
						$sid = (string) (int) ( $g['service_id'] ?? 0 );
						$vals = array();
						if ( is_array( $st['checklist']['by_service'][ $sid ]['values'] ?? null ) ) {
							$vals = $st['checklist']['by_service'][ $sid ]['values'];
						}
						if ( isset( $seen_s[ $sid ] ) ) {
							continue;
						}
						$seen_s[ $sid ] = true;
						$use = MNS_Checklist::once_per_order( MNS_Checklist::supported_steps( (array) ( $st['checklist']['tpl'][ $sid ]['steps'] ?? ( $g['steps'] ?? array() ) ) ), $asked );
						$p   = MNS_Checklist::required_progress( $use, $vals, (string) ( $row['status'] ?? '' ) );
						$prog_d += (int) $p['done'];
						$prog_t += (int) $p['total'];
					}
					$item['checklist_progress'] = array( 'done' => $prog_d, 'total' => $prog_t );
				}
			} elseif ( 'done' !== $dr_state && MNS_Order_Items::needs_drug( (int) ( $row['id'] ?? 0 ) ) ) {
				$item['next'] = 'انجام خدمت';
			} else {
				$item['next'] = 'گزارش';
			}
		}
		if ( in_array( $status, array( 'invoiced', 'paid', 'completed' ), true ) ) {
			global $wpdb;
			$inv = $wpdb->get_row(
				$wpdb->prepare( 'SELECT nurse_share, status FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE order_id = %d LIMIT 1', (int) $row['id'] ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				ARRAY_A
			);
			if ( is_array( $inv ) ) {
				$item['share']       = (int) $inv['nurse_share'];
				$item['share_state'] = 'paid' === $inv['status'] ? 'paid' : 'pending';
			}
			$scores = $wpdb->get_var(
				$wpdb->prepare( "SELECT scores FROM " . MNS_DB::table( 'surveys' ) . " WHERE order_id = %d AND status = 'submitted' LIMIT 1", (int) $row['id'] ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			);
			$sc = is_string( $scores ) ? json_decode( $scores, true ) : null;
			if ( is_array( $sc ) ) {
				$vals = array_filter( array_map( 'floatval', array_intersect_key( $sc, array_flip( array( 'science', 'ethics', 'order' ) ) ) ) );
				if ( ! empty( $vals ) ) {
					$item['rating'] = round( array_sum( $vals ) / count( $vals ), 1 );
				}
			}
		}
		return $item;
	}

	/**
	 * Resolve an order by tracking code, or numeric id fallback (deep links sometimes carry id).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function resolve_order_row( string $ref ): ?array {
		$ref = trim( $ref );
		if ( '' === $ref ) {
			return null;
		}
		global $wpdb;
		$table = MNS_DB::table( 'orders' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE code = %s LIMIT 1", $ref ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $row ) ) {
			return $row;
		}
		if ( ctype_digit( $ref ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", (int) $ref ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $row ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function get_for( int $nurse_user_id, string $code ): array {
		$row = self::resolve_order_row( $code );
		$ok  = is_array( $row ) && (int) $row['nurse_user_id'] === $nurse_user_id;
		if ( ! $ok && is_array( $row ) && $nurse_user_id > 0 ) {
			// Admins / nurse managers may deep-link from wp-admin into the nurse panel.
			$ok = user_can( $nurse_user_id, 'manage_options' )
				|| ( class_exists( 'MNS_Roles', true ) && user_can( $nurse_user_id, MNS_Roles::CAP_MANAGE_NURSES ) )
				|| ( class_exists( 'MNS_Roles', true ) && user_can( $nurse_user_id, MNS_Roles::CAP_MANAGE_ORDERS ) );
		}
		if ( ! $ok || ! is_array( $row ) ) {
			throw MNS_Error::not_found( 'سفارش یافت نشد.' );
		}
		$status = (string) $row['status'];
		$show_contact = MNS_Order_Status::contact_open( $status, $row['steps'] ?? null );
		$svc = MNS_Services::get( (int) $row['service_id'] );
		$raw_ess = json_decode( (string) ( $row['essentials'] ?? '{}' ), true );
		if ( ! is_array( $raw_ess ) ) {
			$raw_ess = array();
		}
		$allowed = array( 'serum_type' => true, 'allergy' => true, 'allergy_name' => true, 'rx_file_id' => true, 'vein_access' => true );
		if ( $svc && isset( $svc['config']['order_fields'] ) && is_array( $svc['config']['order_fields'] ) ) {
			foreach ( array_keys( $svc['config']['order_fields'] ) as $fk ) {
				$key = sanitize_key( (string) $fk );
				if ( '' !== $key && ! in_array( $key, array( 'serum_types', 'rx_types' ), true ) ) {
					$allowed[ $key ] = true;
				}
			}
		}
		$essentials = array();
		foreach ( $raw_ess as $ek => $ev ) {
			$ek = sanitize_key( (string) $ek );
			if ( ( isset( $allowed[ $ek ] ) || 0 === strpos( $ek, 'q_' ) ) && is_scalar( $ev ) ) {
				$essentials[ $ek ] = $ev;
			}
		}
		$oid    = (int) $row['id'];
		$groups = class_exists( 'MNS_Order_Items', true ) ? MNS_Order_Items::checklist_groups( $oid ) : array();
		$names  = array();
		foreach ( $groups as $g ) {
			$names[] = (string) $g['name'] . ( ! empty( $g['is_extra'] ) ? ' (اضافه)' : '' );
		}
		$out = array(
			'code'              => (string) $row['code'],
			'status'            => $status,
			'service'           => MNS_Order_Items::title_for( $oid, $svc ? (string) $svc['name'] : '' ),
			'cat_icon'          => $svc ? MNS_Services::category_icon( (string) ( $svc['category'] ?? '' ) ) : '',
			'services'          => $names,
			'checklist_groups'  => $groups,
			'when'              => (string) $row['service_date'] . ' · ' . (string) $row['slot_id'],
			'urgent'            => MNS_Urgent::label( $row ),
			'notes'             => (string) ( $row['notes'] ?? '' ),
			'essentials'        => $essentials,
			'province'          => (string) $row['province_code'],
			'city_id'           => (int) $row['city_id'],
			'district'          => (int) $row['district_no'],
			'date'              => (string) $row['service_date'],
			'slot_id'           => (string) $row['slot_id'],
		);
		if ( $show_contact ) {
			$out['address']       = (string) $row['address'];
			$out['location']      = MNS_Geo_Point::for_order( $row ); // as private as the address.
			$out['contact_phone'] = (string) $row['contact_phone'];
			$out['phone']         = (string) $row['contact_phone'];
			// Medical notes the patient saved under «کاربران من»; visible only while contact details are.
			$out['patient_profile'] = MNS_Patients::medical_chips( (int) $row['account_user_id'], (int) $row['patient_id'] );
		}
		// Never expose amounts (R-PRV-2).
		return $out;
	}

	/**
	 * The order page of an order this nurse gave back: what it was and when, nothing about the patient.
	 *
	 * @param array<string,mixed> $row Order row.
	 * @return array<string,mixed>
	 */
	private static function released_view( array $row ): array {
		$svc   = MNS_Services::get( (int) $row['service_id'] );
		$title = MNS_Order_Items::title_for( (int) $row['id'], $svc ? (string) $svc['name'] : '' );
		$hours = preg_match( '/^(\d+)-(\d+)$/', (string) $row['slot_id'], $m ) ? array( (int) $m[1], (int) $m[2] ) : array( 0, 0 );
		return array(
			'status'       => 'cancelled',
			'released'     => true,
			'cancelled_by' => 'شما',
			'service'      => $title,
			'services'     => array( $title ),
			'cat_icon'     => $svc ? MNS_Services::category_icon( (string) ( $svc['category'] ?? '' ) ) : '',
			'tracking'     => (string) $row['code'],
			'date'         => (string) $row['service_date'],
			'from'         => $hours[0],
			'to'           => $hours[1],
			'patient'      => 'بیمار',
			'area'         => MNS_Locations::place_label( (string) $row['province_code'], (int) $row['city_id'], (int) $row['district_no'] ),
			'restricted'   => true,
			'needs_drug'   => false,
			'steps'        => array(
				'checklist' => array( 'state' => 'locked' ),
				'drug'      => array( 'state' => 'locked' ),
				'report'    => array( 'state' => 'locked' ),
			),
		);
	}

	/**
	 * View-model for nurse order-view template (T-E.3).
	 *
	 * @return array<string,mixed>
	 */
	public static function view_model_for( int $nurse_user_id, string $code ): array {
		$given_back = class_exists( 'MNS_Nurse_Release', true ) ? MNS_Nurse_Release::released_orders( $nurse_user_id, $code ) : array();
		if ( $given_back ) {
			return self::released_view( $given_back[0] );
		}
		$own = self::resolve_order_row( $code );
		if ( $own && (int) ( $own['nurse_user_id'] ?? 0 ) === $nurse_user_id ) {
			MNS_Pricing::invoice_when_finished( (int) $own['id'] );
		}
		$api  = self::get_for( $nurse_user_id, $code );
		$slot = (string) ( $api['slot_id'] ?? '' );
		$from = 0;
		$to   = 0;
		if ( preg_match( '/^(\d+)-(\d+)$/', $slot, $m ) ) {
			$from = (int) $m[1];
			$to   = (int) $m[2];
		}
		$start_ts = class_exists( 'MNS_Time', true )
			? MNS_Time::slot_start_ts( (string) ( $api['date'] ?? '' ), $slot )
			: 0;
		$can_start = class_exists( 'MNS_Time', true ) && MNS_Time::can_start( (string) ( $api['date'] ?? '' ), $slot );
		$ess_lines = array();
		foreach ( (array) ( $api['essentials'] ?? array() ) as $k => $v ) {
			if ( 'rx_file_id' === $k || ! is_scalar( $v ) || '' === (string) $v ) {
				continue;
			}
			$ess_lines[ (string) $k ] = $v;
		}
		$status = (string) $api['status'];
		$steps  = class_exists( 'MNS_Execution', true )
			? MNS_Execution::steps_for( self::id_by_code( $code ) )
			: array(
				'checklist' => array( 'state' => 'locked' ),
				'drug'      => array( 'state' => 'locked' ),
				'report'    => array( 'state' => 'locked' ),
			);
		foreach ( array( 'checklist', 'drug', 'report' ) as $sk ) {
			if ( ! isset( $steps[ $sk ] ) || ! is_array( $steps[ $sk ] ) ) {
				$steps[ $sk ] = array(
					'state' => is_string( $steps[ $sk ] ?? null ) ? sanitize_key( (string) $steps[ $sk ] ) : 'locked',
				);
			}
		}
		if ( in_array( $status, array( 'in_progress', 'medication' ), true ) ) {
			if ( ( $steps['checklist']['state'] ?? '' ) === 'locked' ) {
				$steps['checklist']['state'] = 'todo';
			}
			if ( ( $steps['drug']['state'] ?? '' ) === 'locked' ) {
				$steps['drug']['state'] = 'todo';
			}
		} elseif ( in_array( $status, array( 'service_ended', 'needs_review', 'completed', 'invoiced', 'paid', 'cancelled' ), true ) ) {
			foreach ( array( 'checklist', 'drug', 'report' ) as $sk ) {
				if ( ( $steps[ $sk ]['state'] ?? '' ) === 'locked' ) {
					$steps[ $sk ]['state'] = 'todo';
				}
			}
		}
		// UI cards use submitted; Execution stores final as done.
		foreach ( array( 'checklist', 'drug', 'report' ) as $sk ) {
			if ( ( $steps[ $sk ]['state'] ?? '' ) === 'done' ) {
				$steps[ $sk ]['state'] = 'submitted';
			}
		}
		// Attach required progress onto checklist step for the meter.
		if ( class_exists( 'MNS_Checklist', true ) && class_exists( 'MNS_Order_Items', true ) ) {
			$oid_v = self::id_by_code( $code );
			$prog_d = 0;
			$prog_t = 0;
			$cl     = isset( $steps['checklist'] ) && is_array( $steps['checklist'] ) ? $steps['checklist'] : array();
			$by_svc = isset( $cl['by_service'] ) && is_array( $cl['by_service'] ) ? $cl['by_service'] : array();
			$tpl    = isset( $cl['tpl'] ) && is_array( $cl['tpl'] ) ? $cl['tpl'] : array();
			$asked  = array();
			$seen_s = array();
			foreach ( MNS_Order_Items::checklist_groups( $oid_v ) as $g ) {
				$sid  = (string) (int) ( $g['service_id'] ?? 0 );
				$vals = isset( $by_svc[ $sid ] ) && is_array( $by_svc[ $sid ] ) && isset( $by_svc[ $sid ]['values'] ) && is_array( $by_svc[ $sid ]['values'] )
					? $by_svc[ $sid ]['values']
					: array();
				$use  = isset( $tpl[ $sid ]['steps'] ) && is_array( $tpl[ $sid ]['steps'] )
					? $tpl[ $sid ]['steps']
					: (array) ( $g['steps'] ?? array() );
				if ( isset( $seen_s[ $sid ] ) ) {
					continue;
				}
				$seen_s[ $sid ] = true;
				$use  = MNS_Checklist::once_per_order( MNS_Checklist::supported_steps( $use ), $asked );
				$p    = MNS_Checklist::required_progress( $use, $vals, $status );
				$prog_d += (int) $p['done'];
				$prog_t += (int) $p['total'];
			}
			if ( ! isset( $steps['checklist'] ) || ! is_array( $steps['checklist'] ) ) {
				$steps['checklist'] = array( 'state' => is_string( $steps['checklist'] ?? null ) ? sanitize_key( (string) $steps['checklist'] ) : 'locked' );
			}
			$steps['checklist']['done']  = $prog_d;
			$steps['checklist']['total'] = $prog_t;
		}
		$row      = self::resolve_order_row( $code );
		$pat_name = '';
		if ( is_array( $row ) && ! empty( $row['patient_id'] ) ) {
			global $wpdb;
			$pat_name = (string) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT name FROM ' . MNS_DB::table( 'patients' ) . ' WHERE id = %d LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					(int) $row['patient_id']
				)
			);
		}
		$area = '';
		if ( is_array( $row ) ) {
			$area = MNS_Locations::place_label( (string) ( $row['province_code'] ?? '' ), (int) ( $row['city_id'] ?? 0 ), (int) ( $row['district_no'] ?? 0 ) );
		}
		$address  = (string) ( $api['address'] ?? '' );
		$location = isset( $api['location'] ) && is_array( $api['location'] ) ? $api['location'] : null;
		$map_url  = '' !== $address ? MNS_Geo_Point::map_url( $location, $address ) : '';

		return array(
			'status'           => $status,
			'service'          => (string) $api['service'],
			'cat_icon'         => (string) ( $api['cat_icon'] ?? '' ),
			'services'         => isset( $api['services'] ) && is_array( $api['services'] ) ? $api['services'] : array( (string) $api['service'] ),
			'checklist_groups' => isset( $api['checklist_groups'] ) && is_array( $api['checklist_groups'] ) ? $api['checklist_groups'] : array(),
			'tracking'         => (string) $api['code'],
			'date'             => (string) ( $api['date'] ?? '' ),
			'from'             => $from,
			'to'               => $to,
			'patient'          => $pat_name,
			'patient_meta'     => '',
			'area'             => $area,
			'phone'            => (string) ( $api['phone'] ?? '' ),
			'address'          => $address,
			'map_url'          => $map_url,
			'location'         => $location,
			'notes'            => (string) ( $api['notes'] ?? '' ),
			'essentials'       => self::essential_chips( $ess_lines, (string) ( $api['code'] ?? '' ) ),
			'patient_profile'  => (array) ( $api['patient_profile'] ?? array() ),
			'needs_drug'       => MNS_Order_Items::needs_drug( self::id_by_code( $code ) ),
			'restricted'       => false,
			'finance'          => array(),
			'session'          => array(),
			'timeline'         => array(),
			'steps'            => $steps,
			'can_start'        => $can_start && 'assigned' === $status,
			'start_ts'         => $start_ts,
			'start_reason'     => class_exists( 'MNS_Time', true ) ? MNS_Time::start_block_reason( (string) ( $api['date'] ?? '' ), (int) $start_ts ) : '',
			'urgent'           => false,
			'changed'          => false,
			'cancelled_by'     => '',
		);
	}

	/**
	 * The order's answers as chips a nurse can read. Defaults that say nothing («no allergy», «normal vein») are
	 * left out, so an order with nothing special shows no «read before you go» box.
	 *
	 * @param array<string,mixed> $lines Essentials key => answer.
	 * @return array<int,array{label:string,tone:string}>
	 */
	private static function essential_chips( array $lines, string $code ): array {
		global $wpdb;
		$service_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT service_id FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s LIMIT 1', $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$service    = $service_id ? MNS_Services::get( $service_id ) : null;
		$out        = array();
		$allergy    = (string) ( $lines['allergy'] ?? '' );
		if ( 'yes' === $allergy ) {
			$name  = trim( (string) ( $lines['allergy_name'] ?? '' ) );
			$out[] = array( 'label' => 'حساسیت دارویی' . ( '' !== $name ? ': ' . $name : '' ), 'tone' => 'danger' );
		} elseif ( 'unknown' === $allergy ) {
			$out[] = array( 'label' => 'حساسیت دارویی: نامشخص', 'tone' => 'info' );
		}
		if ( 'hard' === (string) ( $lines['vein_access'] ?? '' ) ) {
			$out[] = array( 'label' => 'رگ‌گیری دشوار', 'tone' => 'danger' );
		}
		if ( '' !== trim( (string) ( $lines['serum_type'] ?? '' ) ) ) {
			$out[] = array( 'label' => 'نوع سرم: ' . trim( (string) $lines['serum_type'] ), 'tone' => 'info' );
		}
		foreach ( $lines as $key => $value ) {
			if ( 0 !== strpos( (string) $key, 'q_' ) || '' === trim( (string) $value ) ) {
				continue;
			}
			$label = MNS_Service_Questions::label_for( (string) $key, $service );
			if ( '' !== $label ) {
				$out[] = array( 'label' => $label . ': ' . trim( (string) $value ), 'tone' => 'info' );
			}
		}
		return $out;
	}

	private static function id_by_code( string $code ): int {
		$row = self::resolve_order_row( $code );
		return is_array( $row ) ? (int) ( $row['id'] ?? 0 ) : 0;
	}
}
