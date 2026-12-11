<?php
/**
 * Patient-facing order list/detail/cancel/patch (T-3.6 / API-ORD-2..4).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Patient_Orders_Api {

	/** @var array<string,string> */
	private static $labels = array(
		'submitted'     => 'در انتظار تخصیص',
		'assigned'      => 'پرستار مشخص شد',
		'in_progress'   => 'در حال انجام',
		'service_ended' => 'پایان خدمت',
		'needs_review'  => 'در حال بررسی',
		'completed'     => 'انجام‌شده',
		'invoiced'      => 'در انتظار پرداخت',
		'paid'          => 'تکمیل‌شده',
		'cancelled'     => 'لغو شده',
	);

	/**
	 * @param array<string,mixed> $params Query.
	 * @return array{data:array,meta:array}
	 */
	public static function list_for( int $account_user_id, array $params ): array {
		global $wpdb;
		$tab = isset( $params['tab'] ) ? sanitize_key( (string) $params['tab'] ) : 'all';
		$p   = max( 1, isset( $params['p'] ) ? (int) $params['p'] : 1 );
		$per = min( 50, max( 1, isset( $params['per'] ) ? (int) $params['per'] : 10 ) );
		$ot  = MNS_DB::table( 'orders' );

		$where = 'account_user_id = %d';
		$args  = array( $account_user_id );
		if ( class_exists( 'MNS_Trash', true ) ) {
			$where .= ' AND ' . MNS_Trash::alive_sql();
		}
		if ( 'active' === $tab ) {
			$where .= " AND status IN ('submitted','assigned','in_progress','service_ended','needs_review')";
		} elseif ( 'done' === $tab ) {
			$where .= " AND status IN ('completed','paid')";
		} elseif ( 'cancelled' === $tab ) {
			$where .= " AND status = 'cancelled'";
		} elseif ( 'unpaid' === $tab ) {
			$where .= " AND status = 'invoiced'";
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ot} WHERE {$where}", $args ) );
		$offset = ( $p - 1 ) * $per;
		$args2  = array_merge( $args, array( $per, $offset ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$ot} WHERE {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d", $args2 ), ARRAY_A );
		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$items[] = self::list_item( $row );
			}
		}

		$tabs = array();
		foreach ( array( 'all', 'active', 'unpaid', 'done', 'cancelled' ) as $t ) {
			$tabs[ $t ] = self::count_tab( $account_user_id, $t );
		}

		return array(
			'data' => array(
				'items' => $items,
				'tabs'  => $tabs,
			),
			'meta' => array(
				'total' => $total,
				'pages' => (int) ceil( max( 1, $total ) / $per ),
				'per'   => $per,
				'p'     => $p,
			),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function get_for( int $account_user_id, string $code ): array {
		$row = self::owned_row( $account_user_id, $code );
		$svc = MNS_Services::get( (int) $row['service_id'] );
		$pat = null;
		try {
			$pat = MNS_Patients::get_owned( (int) $row['patient_id'], $account_user_id );
		} catch ( MNS_Error $e ) {
			$pat = null;
		}
		$nurse_payload = null;
		if ( ! empty( $row['nurse_user_id'] ) ) {
			$nid = (int) $row['nurse_user_id'];
			$u   = get_userdata( $nid );
			$nr  = MNS_Nurse_Access::nurse_row( $nid );
			$g   = is_array( $nr ) && 'female' === (string) ( $nr['gender'] ?? '' ) ? 'female' : 'male';
			$nurse_payload = array(
				'user_id'   => $nid,
				'name'      => $u ? (string) $u->display_name : '',
				'gender'    => $g,
				'avatar'    => MNS_Nurse_Avatar::for_user( $nid ),
				'photo'     => MNS_Nurse_Avatar::for_user( $nid ),
				'specialty' => '',
				'meta'      => __( 'تأییدشده‌ی مدیار', 'medyar-nursing-services' ),
			);
			if ( '' === $nurse_payload['name'] ) {
				$nurse_payload = null;
			} elseif ( MNS_Order_Status::contact_open( (string) $row['status'], $row['steps'] ?? null ) && class_exists( 'MNS_Admin_Ui', true ) ) {
				$nurse_payload['phone'] = MNS_Admin_Ui::user_phone( $nid );
			}
		}
		$status = (string) $row['status'];
		return array(
			'code'          => (string) $row['code'],
			'status'        => $status,
			'status_label'  => self::$labels[ $status ] ?? $status,
			'tone'          => self::tone( $status ),
			'service'       => $svc ? $svc['name'] : '',
			'patient'       => $pat ? $pat['name'] : '',
			'when'          => (string) $row['service_date'] . ' · ' . (string) $row['slot_id'],
			'address'       => (string) $row['address'],
			'notes'         => (string) ( $row['notes'] ?? '' ),
			'essentials'    => json_decode( (string) ( $row['essentials'] ?? '{}' ), true ),
			'nurse'         => $nurse_payload,
			'can_cancel'    => in_array( $status, array( 'submitted', 'assigned' ), true ),
			'can_edit'      => in_array( $status, array( 'submitted', 'assigned' ), true ),
			'can_repick'    => false,
			'timeline'      => self::timeline( (int) $row['id'] ),
		);
	}

	/**
	 * @param array<string,mixed> $params Params.
	 * @return array<string,mixed>
	 */
	public static function patch_for( int $account_user_id, string $code, array $params ): array {
		$row = self::owned_row( $account_user_id, $code );
		if ( ! in_array( (string) $row['status'], array( 'submitted', 'assigned' ), true ) ) {
			throw MNS_Error::bad_state();
		}
		if ( isset( $params['date'] ) || isset( $params['slot'] ) || isset( $params['service_date'] ) || isset( $params['slot_id'] ) ) {
			throw MNS_Error::validation( 'تغییر زمان ممکن نیست؛ لغو و ثبت دوباره کنید.' );
		}
		$fields  = array();
		$formats = array();
		$edits   = array();
		if ( array_key_exists( 'notes', $params ) ) {
			$new = sanitize_textarea_field( (string) $params['notes'] );
			$new = function_exists( 'mb_substr' ) ? mb_substr( $new, 0, 500 ) : substr( $new, 0, 500 );
			$old = (string) ( $row['notes'] ?? '' );
			if ( $new !== $old ) {
				$fields['notes'] = $new;
				$formats[]       = '%s';
				$edits[]         = array( 'field' => 'notes', 'old' => $old, 'new' => $new );
			}
		}
		if ( array_key_exists( 'essentials', $params ) && is_array( $params['essentials'] ) ) {
			$svc = MNS_Services::get( (int) $row['service_id'] );
			if ( $svc ) {
				MNS_Orders::validate_essentials( $svc, $params['essentials'] );
			}
			$old = (string) ( $row['essentials'] ?? '' );
			$new = wp_json_encode( MNS_Preferred_Nurse::keep( $params['essentials'], $old ) );
			if ( $new !== $old ) {
				$fields['essentials'] = $new;
				$formats[]            = '%s';
				$edits[]              = array( 'field' => 'essentials', 'old' => $old, 'new' => $new );
			}
		}
		if ( empty( $fields ) ) {
			return self::get_for( $account_user_id, $code );
		}
		$fields['updated_at'] = MNS_Time::now_utc();
		$formats[]            = '%s';
		global $wpdb;
		$r = $wpdb->update( MNS_DB::table( 'orders' ), $fields, array( 'id' => (int) $row['id'] ), $formats, array( '%d' ) );
		if ( false === $r ) {
			throw MNS_Error::server();
		}
		foreach ( $edits as $e ) {
			$wpdb->insert(
				MNS_DB::table( 'order_edits' ),
				array(
					'order_id'   => (int) $row['id'],
					'field'      => $e['field'],
					'old_value'  => $e['old'],
					'new_value'  => $e['new'],
					'edited_by'  => $account_user_id,
					'created_at' => MNS_Time::now_utc(),
				)
			);
		}
		if ( ! empty( $row['nurse_user_id'] ) ) {
			MNS_Notifications::add( (int) $row['nurse_user_id'], 'patient_edit', (int) $row['id'] );
			if ( $edits ) {
				try {
					MNS_Sms::order_edited( $row );
				} catch ( \Throwable $e ) {
					MNS_Log::error( 'order_edit_sms_failed', array( 'order_id' => (int) $row['id'], 'err' => $e->getMessage() ) );
				}
			}
		}
		return self::get_for( $account_user_id, $code );
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function cancel_for( int $account_user_id, string $code, string $reason = '' ): array {
		$row = self::owned_row( $account_user_id, $code );
		$fresh = MNS_Order_Machine::transition(
			'cancel',
			array(
				'order_id'        => (int) $row['id'],
				'account_user_id' => $account_user_id,
				'reason'        => $reason,
				'actor_user_id' => $account_user_id,
				'actor_role'    => 'patient',
			)
		);
		return self::get_for( $account_user_id, (string) $fresh['code'] );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function owned_row( int $account_user_id, string $code ): array {
		global $wpdb;
		$table = MNS_DB::table( 'orders' );
		$alive = class_exists( 'MNS_Trash', true ) ? ' AND ' . MNS_Trash::alive_sql() : '';
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE code = %s{$alive} LIMIT 1", $code ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) || (int) $row['account_user_id'] !== $account_user_id ) {
			throw MNS_Error::not_found( 'سفارش یافت نشد.' );
		}
		return $row;
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private static function list_item( array $row ): array {
		$svc = MNS_Services::get( (int) $row['service_id'] );
		$status = (string) $row['status'];
		$nurse_payload = null;
		if ( ! empty( $row['nurse_user_id'] ) ) {
			$nid = (int) $row['nurse_user_id'];
			$u   = get_userdata( $nid );
			$name = $u ? (string) $u->display_name : '';
			if ( '' !== $name ) {
				$nr = class_exists( 'MNS_Nurse_Access', true ) ? MNS_Nurse_Access::nurse_row( $nid ) : null;
				$g  = is_array( $nr ) && 'female' === (string) ( $nr['gender'] ?? '' ) ? 'female' : 'male';
				$av = class_exists( 'MNS_Nurse_Avatar', true ) ? MNS_Nurse_Avatar::for_user( $nid ) : '';
				if ( '' !== $av && class_exists( 'MNS_Admin_Ui', true ) && is_array( $nr ) && ! empty( $nr['profile_photo_file_id'] ) && ! empty( $nr['photo_approved'] ) ) {
					$av = MNS_Admin_Ui::file_url( (int) $nr['profile_photo_file_id'] );
				}
				$nurse_payload = array(
					'user_id' => $nid,
					'name'    => $name,
					'gender'  => $g,
					'avatar'  => $av,
					'photo'   => $av,
				);
			}
		}
		$patient_id = (int) ( $row['patient_id'] ?? 0 );
		$patient_name = '';
		if ( $patient_id > 0 ) {
			try {
				$pat = MNS_Patients::get_owned( $patient_id, (int) $row['account_user_id'] );
				$patient_name = (string) ( $pat['name'] ?? '' );
			} catch ( \Throwable $e ) {
				$patient_name = '';
			}
		}
		$slot = (string) ( $row['slot_id'] ?? '' );
		$hour = preg_match( '/^(\d+)/', $slot, $hm ) ? (int) $hm[1] : 0;
		$when = (string) ( $row['service_date'] ?? '' ) . ' ' . sprintf( '%02d:00', $hour );
		$services = array();
		if ( class_exists( 'MNS_Order_Items', true ) ) {
			foreach ( MNS_Order_Items::for_order( (int) ( $row['id'] ?? 0 ) ) as $it ) {
				$name = trim( (string) ( $it['name'] ?? '' ) );
				if ( '' !== $name ) {
					$services[] = $name;
				}
			}
		}
		if ( ! $services && $svc ) {
			$services[] = (string) $svc['name'];
		}
		return array(
			'code'         => (string) $row['code'],
			'service'      => (string) ( $services[0] ?? ( $svc ? $svc['name'] : '' ) ),
			'services'     => $services,
			'patient_id'   => $patient_id,
			'patient'      => $patient_name,
			'patient_name' => $patient_name,
			'when'         => $when,
			'urgent'       => MNS_Urgent::label( $row ),
			'status'       => $status,
			'status_label' => self::$labels[ $status ] ?? $status,
			'tone'         => self::tone( $status ),
			'nurse_name'   => is_array( $nurse_payload ) ? (string) $nurse_payload['name'] : '',
			'nurse'        => $nurse_payload,
			'amount'       => null,
			'url'          => add_query_arg(
				'mns_order',
				rawurlencode( (string) $row['code'] ),
				MNS_Pages::panel_url( 'patient', 'order-view' )
			),
			'tracking'     => (string) $row['code'],
		);
	}

	/**
	 * View-model for patient order-view template (T-E.1).
	 *
	 * @return array<string,mixed>
	 */
	public static function view_model_for( int $account_user_id, string $code ): array {
		$owned = self::owned_row( $account_user_id, $code );
		MNS_Pricing::invoice_when_finished( (int) $owned['id'] );
		$api = self::get_for( $account_user_id, $code );
		$row = self::owned_row( $account_user_id, $code );
		$ess_lines = array();
		$ess       = isset( $api['essentials'] ) && is_array( $api['essentials'] ) ? $api['essentials'] : array();
		$labels    = array(
			'serum_type'   => 'نوع سرم',
			'allergy'      => 'حساسیت',
			'allergy_name' => 'نام حساسیت',
			'vein_access'  => 'دسترسی رگ',
		);
		foreach ( $ess as $k => $v ) {
			if ( in_array( (string) $k, array( 'rx_file_id', 'rx_file_ids', 'rx_later' ), true ) || ! is_scalar( $v ) || '' === (string) $v ) {
				continue;
			}
			if ( 'allergy' === (string) $k && in_array( (string) $v, array( 'no', '0' ), true ) ) {
				continue;
			}
			if ( 'vein_access' === (string) $k && 'normal' === (string) $v ) {
				continue;
			}
			if ( 'allergy_name' === (string) $k ) {
				continue;
			}
			$lab = $labels[ (string) $k ] ?? '';
			if ( '' === $lab ) {
				continue;
			}
			$val = (string) $v;
			if ( 'allergy' === (string) $k ) {
				$val = ( 'yes' === $val || '1' === $val ) ? 'دارد' : ( ( 'unknown' === $val ) ? 'نامشخص' : $val );
			} elseif ( 'vein_access' === (string) $k && 'hard' === $val ) {
				$val = 'دشوار';
			}
			$ess_lines[] = $lab . ': ' . $val;
		}

		$services = array();
		if ( class_exists( 'MNS_Order_Items', true ) ) {
			foreach ( MNS_Order_Items::for_order( (int) $owned['id'] ) as $it ) {
				$name = trim( (string) ( $it['name'] ?? '' ) );
				if ( '' !== $name ) {
					$services[] = $name;
				}
			}
		}
		if ( ! $services && '' !== (string) ( $api['service'] ?? '' ) ) {
			$services[] = (string) $api['service'];
		}

		$rx_urls = array();
		$rx_ids  = array();
		if ( ! empty( $ess['rx_file_ids'] ) ) {
			foreach ( preg_split( '/[,\s]+/', (string) $ess['rx_file_ids'] ) as $raw_id ) {
				$fid = (int) $raw_id;
				if ( $fid > 0 ) {
					$rx_ids[] = $fid;
				}
			}
		}
		if ( ! empty( $ess['rx_file_id'] ) ) {
			$rx_ids[] = (int) $ess['rx_file_id'];
		}
		$rx_ids = array_values( array_unique( array_filter( $rx_ids ) ) );
		foreach ( $rx_ids as $fid ) {
			$file = class_exists( 'MNS_Files', true ) ? MNS_Files::get( $fid ) : null;
			if ( ! is_array( $file ) || (int) ( $file['owner_user_id'] ?? 0 ) !== $account_user_id ) {
				continue;
			}
			$url = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::file_url( $fid ) : '';
			if ( '' !== $url ) {
				$rx_urls[] = $url;
			}
		}

		$slot = (string) ( $row['slot_id'] ?? '' );
		$hour = preg_match( '/^(\d+)/', $slot, $hm ) ? (int) $hm[1] : 0;
		$when = (string) ( $row['service_date'] ?? '' ) . ' ' . sprintf( '%02d:00', $hour );

		$invoice = self::invoice_summary( (int) $owned['id'] );
		return array(
			'status'       => (string) $api['status'],
			'service'      => (string) ( $services[0] ?? ( $api['service'] ?? '' ) ),
			'services'     => $services,
			'patient'      => (string) $api['patient'],
			'when'         => $when,
			'urgent'       => MNS_Urgent::label( (array) $row ),
			'address'      => (string) ( $api['address'] ?? '' ),
			'map_url'      => MNS_Geo_Point::map_url(
				MNS_Geo_Point::for_order( (array) $row ),
				(string) ( $api['address'] ?? '' )
			),
			'phone'        => (string) ( $row['contact_phone'] ?? '' ),
			'notes'        => trim( (string) ( $api['notes'] ?? '' ) ),
			'rx_urls'      => $rx_urls,
			'essentials'   => $ess_lines,
			'nurse'        => $api['nurse'],
			'contact_open' => MNS_Order_Status::contact_open( (string) $api['status'], is_array( $row ) ? ( $row['steps'] ?? null ) : null ),
			'can_cancel'   => ! empty( $api['can_cancel'] ),
			'can_edit'     => ! empty( $api['can_edit'] ),
			'can_repick'   => false,
			'tracking'     => (string) $api['code'],
			'invoice'      => $invoice ? $invoice['summary'] : null,
			'report'       => '',
			'medication'   => array( 'enabled' => false ),
			'recurring'    => MNS_Recurring::session_info( (array) $row ),
		) + ( $invoice ? array( 'invoice_url' => $invoice['url'] ) : array() );
	}

	/**
	 * The order's invoice for the order page: base, the other rows and the total.
	 *
	 * @return array{summary:array<string,mixed>,url:string}|null
	 */
	private static function invoice_summary( int $order_id ): ?array {
		global $wpdb;
		$inv = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE order_id = %d ORDER BY id DESC LIMIT 1', $order_id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		if ( ! is_array( $inv ) ) {
			return null;
		}
		$meta  = json_decode( (string) ( $inv['meta'] ?? '' ), true );
		$total = (int) $inv['amount'];
		$base  = 0;
		$known = 0;
		$lines = array();
		foreach ( (array) ( $meta['lines'] ?? array() ) as $line ) {
			$qty    = max( 1, (int) ( $line['qty'] ?? 1 ) );
			$amount = $qty * (int) ( $line['unit'] ?? 0 );
			$known += $amount;
			if ( 'base' === ( $line['kind'] ?? '' ) ) {
				$base += $amount;
				continue;
			}
			$lines[] = array(
				'label'  => (string) ( $line['title'] ?? '' ) . ( $qty > 1 ? ' × ' . MNS_Format::digits( (string) $qty ) : '' ),
				'amount' => $amount,
			);
		}
		if ( empty( $meta['lines'] ) ) {
			$base = $total;
		} elseif ( $known !== $total ) {
			$lines[] = array( 'label' => 'تعدیل توسط پشتیبانی', 'amount' => $total - $known );
		}
		return array(
			'summary' => array( 'base' => $base, 'lines' => $lines, 'total' => $total ),
			'url'     => MNS_Patient_Invoices::view_url( (string) $inv['number'] ),
		);
	}

	private static function tone( string $status ): string {
		if ( in_array( $status, array( 'cancelled' ), true ) ) {
			return 'warn';
		}
		if ( in_array( $status, array( 'completed' ), true ) ) {
			return 'ok';
		}
		return 'ok';
	}

	private static function count_tab( int $uid, string $tab ): int {
		global $wpdb;
		$ot    = MNS_DB::table( 'orders' );
		$where = 'account_user_id = %d';
		$args  = array( $uid );
		if ( class_exists( 'MNS_Trash', true ) ) {
			$where .= ' AND ' . MNS_Trash::alive_sql();
		}
		if ( 'active' === $tab ) {
			$where .= " AND status IN ('submitted','assigned','in_progress','service_ended','needs_review')";
		} elseif ( 'done' === $tab ) {
			$where .= " AND status IN ('completed','paid')";
		} elseif ( 'cancelled' === $tab ) {
			$where .= " AND status = 'cancelled'";
		} elseif ( 'unpaid' === $tab ) {
			$where .= " AND status = 'invoiced'";
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ot} WHERE {$where}", $args ) );
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	private static function timeline( int $order_id ): array {
		global $wpdb;
		$table = MNS_DB::table( 'order_log' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT action, to_status, created_at FROM {$table} WHERE order_id = %d ORDER BY id ASC", $order_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$out[] = array(
					'action' => (string) $r['action'],
					'at'     => (string) $r['created_at'],
				);
			}
		}
		return $out;
	}
}
