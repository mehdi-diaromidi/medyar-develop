<?php
/**
 * Patient surveys (M6).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Surveys {

	/**
	 * @return array{open:array<int,array>,done:array<int,array>}
	 */
	public static function for_account( int $account_user_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'surveys' ) . ' WHERE account_user_id = %d ORDER BY created_at DESC LIMIT 50', // phpcs:ignore WordPress.DB.PreparedSQL
				$account_user_id
			),
			ARRAY_A
		);
		$open = array();
		$done = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$mapped = self::map_row( $r );
				if ( 'open' === (string) $r['status'] ) {
					$open[] = $mapped;
				} else {
					$done[] = $mapped;
				}
			}
		}
		return array( 'open' => $open, 'done' => $done );
	}

	/**
	 * @param array<string,mixed> $r DB row.
	 * @return array<string,mixed>
	 */
	private static function map_row( array $r ): array {
		$order = MNS_Order_Machine::get_order( (int) $r['order_id'] );
		$svc   = $order ? MNS_Services::get( (int) $order['service_id'] ) : null;
		$nurse_name = '';
		if ( ! empty( $r['nurse_user_id'] ) ) {
			$u = get_userdata( (int) $r['nurse_user_id'] );
			$nurse_name = $u ? (string) $u->display_name : '';
		}
		return array(
			'id'      => (string) $r['id'],
			'service' => $svc ? (string) $svc['name'] : '',
			'when'    => $order ? ( (string) $order['service_date'] . ' · ' . (string) $order['slot_id'] ) : '',
			'nurse'   => $nurse_name,
			'status'  => (string) $r['status'],
			'comment' => (string) ( $r['comment'] ?? '' ),
		);
	}

	public static function open_for_order( int $order_id, int $account, int $nurse = 0 ): int {
		global $wpdb;
		$existing = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'surveys' ) . ' WHERE order_id = %d LIMIT 1', $order_id ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		if ( $existing ) {
			return (int) $existing;
		}
		$now = MNS_Time::now_utc();
		$wpdb->insert(
			MNS_DB::table( 'surveys' ),
			array(
				'order_id'         => $order_id,
				'account_user_id'  => $account,
				'nurse_user_id'    => $nurse ? $nurse : null,
				'status'           => 'open',
				'created_at'       => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Nurse "My ratings" bundle (P-32): averages only — never patient comments.
	 *
	 * @return array{
	 *   overall:float,science:float,ethics:float,order:float,
	 *   sample:int,services:int,badge_threshold:float,badge_min_sample:int
	 * }
	 */
	public static function ratings_for_nurse( int $nurse_user_id ): array {
		$threshold = (float) MNS_Settings::get( 'badge_threshold' );
		$min       = (int) MNS_Settings::get( 'badge_min_surveys' );
		$out       = array(
			'overall'          => 0.0,
			'science'          => 0.0,
			'ethics'           => 0.0,
			'order'            => 0.0,
			'sample'           => 0,
			'services'         => 0,
			'badge_threshold'  => $threshold > 0 ? $threshold : 4.8,
			'badge_min_sample' => $min > 0 ? $min : 5,
		);
		if ( $nurse_user_id <= 0 || ! MNS_Migrations::tables_ready() ) {
			return $out;
		}

		global $wpdb;
		$sv    = MNS_DB::table( 'surveys' );
		$ot    = MNS_DB::table( 'orders' );
		$srows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT scores FROM {$sv} WHERE nurse_user_id = %d AND status = 'submitted' AND scores IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$nurse_user_id
			)
		);
		$axes = array( 'science' => array(), 'ethics' => array(), 'order' => array() );
		$sum  = 0.0;
		$cnt  = 0;
		foreach ( (array) $srows as $json ) {
			$sc = json_decode( (string) $json, true );
			if ( ! is_array( $sc ) ) {
				continue;
			}
			$vals = array();
			foreach ( array( 'science', 'ethics', 'order' ) as $k ) {
				if ( isset( $sc[ $k ] ) ) {
					$v            = (float) $sc[ $k ];
					$axes[ $k ][] = $v;
					$vals[]       = $v;
				}
			}
			if ( empty( $vals ) ) {
				continue;
			}
			$sum += array_sum( $vals ) / count( $vals );
			++$cnt;
		}
		$out['sample'] = $cnt;
		if ( $cnt > 0 ) {
			$out['overall'] = round( $sum / $cnt, 1 );
			foreach ( $axes as $k => $vals ) {
				$out[ $k ] = $vals ? round( array_sum( $vals ) / count( $vals ), 1 ) : 0.0;
			}
		}

		$done = "'service_ended','needs_review','invoiced','paid','completed'";
		$out['services'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE nurse_user_id = %d AND status IN ({$done})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$nurse_user_id
			)
		);

		return $out;
	}
}
