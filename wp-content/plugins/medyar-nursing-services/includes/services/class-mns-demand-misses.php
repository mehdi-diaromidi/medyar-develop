<?php
/**
 * Lightweight counter when A-13 is red / ERR_NO_NURSE (T-I.4).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Demand_Misses {

	/**
	 * @param array<string,mixed> $scope Booking scope.
	 */
	public static function record( array $scope ): void {
		if ( ! class_exists( 'MNS_DB', true ) || MNS_Migrations::current_version() < 6 ) {
			return;
		}
		$prov = strtoupper( sanitize_text_field( (string) ( $scope['province_code'] ?? '' ) ) );
		$city = (int) ( $scope['city_id'] ?? 0 );
		$dist = (int) ( $scope['district_no'] ?? 0 );
		$slot = sanitize_text_field( (string) ( $scope['slot_id'] ?? '' ) );
		$gend = sanitize_key( (string) ( $scope['gender_pref'] ?? $scope['gender'] ?? '' ) );
		$day  = sanitize_text_field( (string) ( $scope['service_date'] ?? '' ) );
		if ( '' === $prov ) {
			return;
		}
		if ( $day && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			$day = '';
		}
		$now = class_exists( 'MNS_Time', true ) ? MNS_Time::now_utc() : gmdate( 'Y-m-d H:i:s' );

		global $wpdb;
		$t = MNS_DB::table( 'demand_misses' );
		if ( $day ) {
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$t} WHERE province_code = %s AND city_id = %d AND district_no = %d AND slot_id = %s AND gender_pref = %s AND service_date = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$prov,
					$city,
					$dist,
					$slot,
					$gend,
					$day
				)
			);
		} else {
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$t} WHERE province_code = %s AND city_id = %d AND district_no = %d AND slot_id = %s AND gender_pref = %s AND service_date IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$prov,
					$city,
					$dist,
					$slot,
					$gend
				)
			);
		}
		if ( $existing ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$t} SET hits = hits + 1, last_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$now,
					(int) $existing
				)
			);
			return;
		}
		$wpdb->insert(
			$t,
			array(
				'province_code' => $prov,
				'city_id'       => $city,
				'district_no'   => $dist,
				'slot_id'       => $slot,
				'gender_pref'   => $gend,
				'service_date'  => $day ? $day : null,
				'hits'          => 1,
				'last_at'       => $now,
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * Aggregated red districts in last N days.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function top_districts( int $days = 30, int $limit = 50 ): array {
		if ( MNS_Migrations::current_version() < 6 ) {
			return array();
		}
		global $wpdb;
		$t     = MNS_DB::table( 'demand_misses' );
		$since = gmdate( 'Y-m-d H:i:s', MNS_Time::now() - ( $days * DAY_IN_SECONDS ) );
		$limit = max( 1, min( 200, $limit ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT province_code, city_id, district_no, SUM(hits) AS hits, MAX(last_at) AS last_at
				FROM {$t} WHERE last_at >= %s
				GROUP BY province_code, city_id, district_no
				ORDER BY hits DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$since,
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}
}
