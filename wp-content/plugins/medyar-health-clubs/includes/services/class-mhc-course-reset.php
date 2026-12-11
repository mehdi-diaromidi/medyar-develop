<?php
/**
 * Test tool: put a course back to its first step (unpaid, no intake, no readings, no decision).
 *
 * Same guard as the test payment: admin + test payment mode + develop host only.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MHC_Course_Reset {

	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public static function reset( int $course_id, int $user_id ) {
		if ( ! MHC_Settings::payment_test_allowed() ) {
			return new WP_Error( 'ERR_FORBIDDEN', 'این ابزار فقط در حالت آزمایشی فعال است.', array( 'status' => 403 ) );
		}
		if ( $course_id < 1 || $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return new WP_Error( 'ERR_NOT_FOUND', 'دوره پیدا نشد.', array( 'status' => 404 ) );
		}
		global $wpdb;
		$ct     = MHC_DB::table( 'courses' );
		$before = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d AND club = %s LIMIT 1", $course_id, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $before ) ) {
			return new WP_Error( 'ERR_NOT_FOUND', 'دوره پیدا نشد.', array( 'status' => 404 ) );
		}
		if ( (int) ( $before['patient_user_id'] ?? 0 ) !== $user_id ) {
			return new WP_Error( 'ERR_FORBIDDEN', 'اجازه ندارید.', array( 'status' => 403 ) );
		}

		foreach ( array( 'slots', 'intakes', 'prescriptions', 'payments', 'ratings', 'earnings' ) as $short ) {
			$wpdb->delete( MHC_DB::table( $short ), array( 'course_id' => $course_id ), array( '%d' ) );
		}

		$now = MHC_Clock::now_utc();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$ct} SET status = 'pending_payment', paid_amount = 0, wallet_amount = 0, paid_at = NULL, start_hour = '',
				decision = NULL, doctor_message = NULL, decided_at = NULL, result = NULL, result_note = NULL, closed_at = NULL,
				phase2_reminded_at = NULL, created_at = %s, updated_at = %s WHERE id = %d",
				$now,
				$now,
				$course_id
			)
		);

		MHC_Audit::log( 'course.test_reset', 'course', $course_id, array( 'status' => (string) $before['status'] ), array( 'status' => 'pending_payment' ) );

		return array(
			'course_id' => $course_id,
			'status'    => 'pending_payment',
			'redirect'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $course_id,
		);
	}

	/**
	 * Test tool: fill every not-yet-recorded slot of the active round with plausible random readings,
	 * so the charts can be seen at once. Recorded slots stay untouched; the course stays in monitoring
	 * (it moves on only when the last window closes, as usual).
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function fill_random( int $course_id, int $user_id ) {
		if ( ! MHC_Settings::payment_test_allowed() ) {
			return new WP_Error( 'ERR_FORBIDDEN', 'این ابزار فقط در حالت آزمایشی فعال است.', array( 'status' => 403 ) );
		}
		global $wpdb;
		$ct     = MHC_DB::table( 'courses' );
		$course = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d AND club = %s LIMIT 1", $course_id, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $course ) ) {
			return new WP_Error( 'ERR_NOT_FOUND', 'دوره پیدا نشد.', array( 'status' => 404 ) );
		}
		if ( (int) ( $course['patient_user_id'] ?? 0 ) !== $user_id ) {
			return new WP_Error( 'ERR_FORBIDDEN', 'اجازه ندارید.', array( 'status' => 403 ) );
		}
		if ( 'monitoring' !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_fill', 'این ابزار فقط در مرحله‌ی پایش کار می‌کند.', array( 'status' => 400 ) );
		}

		$round = MHC_Slots::active_round( $course );
		$slots = MHC_Slots::for_course( $course_id, $round );
		$st    = MHC_DB::table( 'slots' );
		$now   = MHC_Clock::now_utc();
		// One "true" level per course, then small swings per reading: looks like a real person.
		$base_sys = wp_rand( 128, 158 );
		$base_dia = wp_rand( 80, 96 );
		$base_pul = wp_rand( 66, 84 );
		$filled   = 0;
		foreach ( $slots as $slot ) {
			if ( 'recorded' === (string) ( $slot['status'] ?? '' ) ) {
				continue;
			}
			$r_sys = $base_sys + wp_rand( -12, 12 );
			$r_dia = min( $r_sys - 25, $base_dia + wp_rand( -7, 7 ) );
			$l_sys = $r_sys + wp_rand( -6, 6 );
			$l_dia = min( $l_sys - 25, $r_dia + wp_rand( -4, 4 ) );
			$state = 0 === (int) ( $slot['idx'] ?? 0 ) ? 'after_sleep' : ( wp_rand( 0, 3 ) ? 'rest' : 'after_activity' );
			$wpdb->update(
				$st,
				array(
					'status'        => 'recorded',
					'recorded_at'   => (string) ( $slot['due_at'] ?? $now ),
					'r_sys'         => $r_sys,
					'r_dia'         => $r_dia,
					'l_sys'         => $l_sys,
					'l_dia'         => $l_dia,
					'pulse'         => $base_pul + wp_rand( -8, 8 ),
					'states'        => wp_json_encode( array( $state ) ),
					'symptoms'      => wp_json_encode( array( 'none' ) ),
					'symptom_other' => '',
					'note'          => '',
					'updated_at'    => $now,
				),
				array( 'id' => (int) $slot['id'] ),
				array( '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			++$filled;
		}

		MHC_Slots::maybe_close( $course_id );

		MHC_Audit::log( 'course.test_fill', 'course', $course_id, null, array( 'round' => $round, 'filled' => $filled ) );

		return array(
			'course_id' => $course_id,
			'filled'    => $filled,
			'redirect'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $course_id,
		);
	}
}
