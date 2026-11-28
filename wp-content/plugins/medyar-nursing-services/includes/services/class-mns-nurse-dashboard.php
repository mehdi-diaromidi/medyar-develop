<?php
/**
 * Real data for the nurse dashboard (same shape as the static fixture `nurse/dashboard`).
 *
 * The view stays dumb: it receives in_progress / next / agenda / unfinished / news / wallet / rating / month /
 * done_today / tomorrow and renders them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Dashboard {

	/** Orders that count as a delivered service. */
	private const DONE = "'service_ended','needs_review','invoiced','paid','completed'";

	/**
	 * @return array<string,mixed>
	 */
	public static function build( int $uid ): array {
		global $wpdb;
		$ot  = MNS_DB::table( 'orders' );
		$tz  = wp_timezone();
		$now = MNS_Time::now();

		$today    = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
		$today_ymd = $today->format( 'Y-m-d' );
		$tom_ymd   = $today->modify( '+1 day' )->format( 'Y-m-d' );

		$out = array(
			'in_progress' => array(),
			'next'        => array(),
			'agenda'      => array(),
			'unfinished'  => array(),
			'news'        => array(),
			'wallet'      => array(),
			'rating'      => array(),
			'month'       => array(),
			'done_today'  => 0,
			'tomorrow'    => array(),
		);

		/* Upcoming: assigned + in progress. */
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$ot} WHERE nurse_user_id = %d AND status IN ('assigned','in_progress') ORDER BY service_date ASC, slot_id ASC LIMIT 40", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid
			),
			ARRAY_A
		);
		$tomorrow_n = 0;
		foreach ( (array) $rows as $row ) {
			$entry = self::entry( $row, $now );
			if ( $row['service_date'] === $tom_ymd ) {
				++$tomorrow_n;
			}
			if ( 'in_progress' === $row['status'] && empty( $out['in_progress'] ) ) {
				$out['in_progress'] = $entry;
			} elseif ( 'assigned' === $row['status'] && empty( $out['next'] ) && (string) $row['service_date'] >= $today_ymd ) {
				$out['next'] = $entry;
			} else {
				$out['agenda'][] = $entry;
			}
		}
		if ( $tomorrow_n > 0 ) {
			/* translators: %s: number of orders */
			$out['tomorrow'] = array( 'text' => sprintf( __( 'فردا %s سفارش دارید.', 'medyar-nursing-services' ), MNS_Format::digits( (string) $tomorrow_n ) ) );
		}

		/* Service ended but steps still open. */
		$ended = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$ot} WHERE nurse_user_id = %d AND status IN ('service_ended','needs_review') ORDER BY ended_at DESC LIMIT 5", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid
			),
			ARRAY_A
		);
		foreach ( (array) $ended as $row ) {
			$st    = json_decode( (string) ( $row['steps'] ?? '' ), true );
			$st    = is_array( $st ) ? $st : array();
			// A saved step is an object with a «state»; an untouched one is still a bare string.
			$state = static function ( string $key ) use ( $st ): string {
				$step = $st[ $key ] ?? '';
				return is_array( $step ) ? (string) ( $step['state'] ?? '' ) : (string) $step;
			};
			$work  = 'done' === $state( 'checklist' ) && ( 'done' === $state( 'drug' ) || ! MNS_Order_Items::needs_drug( (int) $row['id'] ) );
			$steps = array( array( 'label' => __( 'انجام خدمت', 'medyar-nursing-services' ), 'done' => $work ) );
			$steps[] = array( 'label' => __( 'گزارش', 'medyar-nursing-services' ), 'done' => 'done' === $state( 'report' ) );
			$next    = '';
			foreach ( $steps as $s ) {
				if ( empty( $s['done'] ) ) {
					$next = (string) $s['label'];
					break;
				}
			}
			if ( '' === $next ) {
				continue; // everything done: only waiting for the invoice, nothing for the nurse to do.
			}
			$ended_at = '';
			if ( ! empty( $row['ended_at'] ) ) {
				$ended_at = ( new DateTimeImmutable( (string) $row['ended_at'] . ' UTC' ) )->setTimezone( $tz )->format( 'Y-m-d H:i' );
			}
			$out['unfinished'][] = array(
				'service'   => self::service_name( $row ),
				'category'  => self::service_category( $row ),
				'cat_icon'  => self::service_icon( $row ),
				'patient'   => self::patient_name( (int) $row['patient_id'] ),
				'ended_at'  => $ended_at,
				'steps'     => $steps,
				'next_step' => $next,
				'url'       => self::url( (string) $row['code'] ),
			);
		}

		/* Delivered today. */
		$start_utc = $today->setTime( 0, 0 )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$out['done_today'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE nurse_user_id = %d AND status IN (" . self::DONE . ') AND ended_at >= %s', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$start_utc
			)
		);

		/* Changes in the last 48 hours. */
		$nt     = MNS_DB::table( 'notifications' );
		$since  = gmdate( 'Y-m-d H:i:s', $now - 2 * DAY_IN_SECONDS );
		$notifs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, type, order_id, created_at FROM {$nt} WHERE user_id = %d AND seen_at IS NULL AND created_at >= %s AND order_id IS NOT NULL ORDER BY id DESC LIMIT 5", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$since
			),
			ARRAY_A
		);
		$types = array(
			'order_assigned'   => array( 'orders', __( 'سفارش جدید برای شما ثبت شد: %s', 'medyar-nursing-services' ) ),
			'order_cancelled'  => array( 'x-circle', __( 'سفارش %s لغو شد.', 'medyar-nursing-services' ) ),
			'order_reassigned' => array( 'transfer', __( 'سفارش %s به پرستار دیگری داده شد.', 'medyar-nursing-services' ) ),
			'patient_edit'     => array( 'edit', __( 'اطلاعات سفارش %s ویرایش شد.', 'medyar-nursing-services' ) ),
			'order_time_changed' => array( 'clock', __( 'زمان سفارش %s توسط پشتیبانی تغییر کرد.', 'medyar-nursing-services' ) ),
		);
		foreach ( (array) $notifs as $n ) {
			if ( ! isset( $types[ $n['type'] ] ) ) {
				continue;
			}
			$o = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ot} WHERE id = %d", (int) $n['order_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! is_array( $o ) ) {
				continue;
			}
			$what = self::service_name( $o );
			$pat  = self::patient_name( (int) $o['patient_id'] );
			if ( '' !== $pat ) {
				$what .= ' (' . $pat . ')';
			}
			$out['news'][] = array(
				'id'   => 'n-' . (int) $n['id'],
				'icon' => $types[ $n['type'] ][0],
				'text' => sprintf( $types[ $n['type'] ][1], $what ),
				'ago'  => MNS_Format::human( ( new DateTimeImmutable( (string) $n['created_at'] . ' UTC' ) )->setTimezone( $tz )->format( 'Y-m-d H:i' ) ),
				'url'  => self::url( (string) $o['code'] ),
			);
		}

		/* Money: what can be withdrawn and what waits for the patient to pay. */
		$it      = MNS_DB::table( 'invoices' );
		$pending = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(nurse_share),0) AS amount FROM {$it} WHERE nurse_user_id = %d AND status = 'unpaid'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid
			),
			ARRAY_A
		);
		$available = null;
		if ( class_exists( 'Wallet_Manager', false ) && is_callable( array( 'Wallet_Manager', 'get_instance' ) ) ) {
			try {
				$available = (int) Wallet_Manager::get_instance()->get_balance( $uid );
			} catch ( \Throwable $e ) {
				$available = null;
			}
		}
		$pend_n = is_array( $pending ) ? (int) $pending['n'] : 0;
		if ( null !== $available || $pend_n > 0 ) {
			$out['wallet'] = array(
				'available'      => (int) $available,
				'pending_orders' => $pend_n,
				'pending_amount' => is_array( $pending ) ? (int) $pending['amount'] : 0,
			);
		}

		/* Rating: averages of submitted surveys. */
		$sv    = MNS_DB::table( 'surveys' );
		$srows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT scores FROM {$sv} WHERE nurse_user_id = %d AND status = 'submitted' AND scores IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid
			)
		);
		$sum = 0.0;
		$cnt = 0;
		foreach ( (array) $srows as $json ) {
			$sc = json_decode( (string) $json, true );
			if ( ! is_array( $sc ) ) {
				continue;
			}
			$vals = array_filter( array_map( 'floatval', array_intersect_key( $sc, array_flip( array( 'science', 'ethics', 'order' ) ) ) ) );
			if ( empty( $vals ) ) {
				continue;
			}
			$sum += array_sum( $vals ) / count( $vals );
			++$cnt;
		}
		if ( $cnt > 0 ) {
			$out['rating'] = array(
				'overall' => round( $sum / $cnt, 1 ),
				'count'   => $cnt,
			);
		}

		/* Last 30 days. */
		$from  = $today->modify( '-30 days' )->format( 'Y-m-d' );
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE nurse_user_id = %d AND status IN (" . self::DONE . ') AND service_date >= %s', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$from
			)
		);
		$bad = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE nurse_user_id = %d AND status = 'cancelled' AND cancel_counts_for_nurse = 1 AND service_date >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$from
			)
		);
		// Orders the nurse gave back herself count as her cancellations too (owner decision 2026-11-27).
		if ( class_exists( 'MNS_Nurse_Release', true ) ) {
			$bad += (int) ( MNS_Nurse_Release::counts_since( array( $uid ), $from )[ $uid ] ?? 0 );
		}
		if ( $total + $bad > 0 ) {
			$out['month'] = array(
				'services'    => $total,
				'cancel_rate' => (int) round( 100 * $bad / ( $total + $bad ) ),
			);
		}

		return $out;
	}

	/**
	 * One upcoming order in the shape the dashboard view reads.
	 *
	 * @param array<string,mixed> $row Order row.
	 * @return array<string,mixed>
	 */
	private static function entry( array $row, int $now ): array {
		$entry = array(
			'service'  => self::service_name( $row ),
			'category' => self::service_category( $row ),
			'cat_icon' => self::service_icon( $row ),
			'patient'  => self::patient_name( (int) $row['patient_id'] ),
			'area'     => ( 'THR' === (string) $row['province_code'] && (int) $row['district_no'] > 0 ? 'تهران، ' : '' ) . MNS_Locations::place_label( (string) $row['province_code'], (int) $row['city_id'], (int) $row['district_no'] ),
			'status'   => (string) $row['status'],
			'code'     => (string) $row['code'],
			'url'      => self::url( (string) $row['code'] ),
			'date'     => (string) $row['service_date'],
			'when'     => (string) $row['service_date'] . ' · ' . (string) $row['slot_id'],
			'address'  => (string) $row['address'],
			'phone'    => MNS_Order_Status::contact_open( (string) $row['status'], $row['steps'] ?? null ) ? (string) $row['contact_phone'] : '',
		);
		if ( preg_match( '/^(\d{1,2})-(\d{1,2})$/', (string) $row['slot_id'], $m ) ) {
			$entry['from']  = (int) $m[1];
			$entry['to']    = (int) $m[2];
			$entry['start'] = MNS_Time::slot_start_ts( (string) $row['service_date'], (string) $row['slot_id'] );
		}
		if ( '' !== $entry['address'] ) {
			$entry['map_url'] = MNS_Geo_Point::map_url( MNS_Geo_Point::for_order( $row ), $entry['address'] );
		}
		if ( 'assigned' === $entry['status'] && ! empty( $row['assigned_at'] ) ) {
			$assigned = strtotime( (string) $row['assigned_at'] . ' UTC' );
			if ( $assigned && $now - $assigned < DAY_IN_SECONDS ) {
				$entry['is_new'] = true;
			}
		}
		return $entry;
	}

	/**
	 * @param array<string,mixed> $row Order row.
	 */
	private static function service_name( array $row ): string {
		$svc = MNS_Services::get( (int) $row['service_id'] );
		return MNS_Order_Items::title_for( (int) $row['id'], $svc ? (string) $svc['name'] : '' );
	}

	/**
	 * Category label for compact week cards (fallback to service name).
	 *
	 * @param array<string,mixed> $row Order row.
	 */
	private static function service_category( array $row ): string {
		// Several services: one category would hide the others, so the cards show the order title.
		if ( MNS_Order_Items::is_multi( (int) ( $row['id'] ?? 0 ) ) ) {
			return self::service_name( $row );
		}
		$svc = MNS_Services::get( (int) $row['service_id'] );
		if ( ! $svc ) {
			return '';
		}
		$label = (string) ( $svc['category_label'] ?? '' );
		if ( '' === $label ) {
			$label = (string) ( $svc['category'] ?? '' );
		}
		return '' !== $label ? $label : (string) ( $svc['name'] ?? '' );
	}

	/**
	 * Icon key of the order's service category (see MNS_Services::category_icon).
	 *
	 * @param array<string,mixed> $row Order row.
	 */
	private static function service_icon( array $row ): string {
		$svc = MNS_Services::get( (int) $row['service_id'] );
		return $svc ? MNS_Services::category_icon( (string) ( $svc['category'] ?? '' ) ) : '';
	}

	private static function patient_name( int $patient_id ): string {
		if ( $patient_id <= 0 ) {
			return '';
		}
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . MNS_DB::table( 'patients' ) . ' WHERE id = %d LIMIT 1', $patient_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private static function url( string $code ): string {
		return add_query_arg( 'mns_order', rawurlencode( $code ), MNS_Pages::panel_url( 'nurse', 'order-view' ) );
	}
}
