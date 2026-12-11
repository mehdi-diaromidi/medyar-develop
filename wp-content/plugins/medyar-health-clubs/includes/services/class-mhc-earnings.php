<?php
/**
 * Doctor course share earnings + wallet credit.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Earnings {

	/**
	 * @return array<string,mixed>|null
	 */
	public static function for_course( int $course_id ): ?array {
		if ( $course_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t = MHC_DB::table( 'earnings' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE course_id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Ensure earnings row exists for a closed course; credit wallet when possible.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function ensure_for_course( int $course_id ) {
		$course = self::course( $course_id );
		if ( ! $course ) {
			return new WP_Error( 'mhc_earn', 'دوره یافت نشد.' );
		}
		$doctor_id = (int) ( $course['doctor_id'] ?? 0 );
		if ( $doctor_id < 1 ) {
			return new WP_Error( 'mhc_earn', 'پزشک دوره مشخص نیست.' );
		}
		$existing = self::for_course( $course_id );
		if ( $existing && 'paid' === (string) ( $existing['status'] ?? '' ) ) {
			return $existing;
		}

		$paid_amount = (int) ( $course['paid_amount'] ?? 0 );
		$pct         = max( 0, min( 100, (int) MHC_Settings::get( 'doctor_share_percent' ) ) );
		$amount      = (int) floor( $paid_amount * $pct / 100 );
		$now         = MHC_Clock::now_utc();

		global $wpdb;
		$t = MHC_DB::table( 'earnings' );
		if ( ! $existing ) {
			$wpdb->insert(
				$t,
				array(
					'club'       => 'bp',
					'course_id'  => $course_id,
					'doctor_id'  => $doctor_id,
					'amount'     => $amount,
					'status'     => 'pending',
					'created_at' => $now,
					'updated_at' => $now,
				),
				array( '%s', '%d', '%d', '%d', '%s', '%s', '%s' )
			);
			$existing = self::for_course( $course_id );
		} else {
			$wpdb->update(
				$t,
				array(
					'amount'     => $amount,
					'updated_at' => $now,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%d', '%s' ),
				array( '%d' )
			);
			$existing = self::for_course( $course_id );
		}
		if ( ! $existing ) {
			return new WP_Error( 'mhc_earn', 'ثبت سهم ممکن نشد.' );
		}
		if ( $amount < 1 ) {
			$wpdb->update(
				$t,
				array(
					'status'     => 'paid',
					'paid_at'    => $now,
					'wallet_ref' => 'zero',
					'updated_at' => $now,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			return self::for_course( $course_id );
		}
		return self::credit_wallet( (int) $existing['id'] );
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function credit_wallet( int $earning_id ) {
		global $wpdb;
		$t = MHC_DB::table( 'earnings' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $earning_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'mhc_earn', 'سهم یافت نشد.' );
		}
		if ( 'paid' === (string) ( $row['status'] ?? '' ) ) {
			return $row;
		}
		$amount = (int) ( $row['amount'] ?? 0 );
		$did    = (int) ( $row['doctor_id'] ?? 0 );
		$cid    = (int) ( $row['course_id'] ?? 0 );
		$doc    = $wpdb->get_row(
			$wpdb->prepare( 'SELECT user_id FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE id=%d', $did ), // phpcs:ignore
			ARRAY_A
		);
		$uid = (int) ( $doc['user_id'] ?? 0 );
		if ( $uid < 1 ) {
			return new WP_Error( 'mhc_earn', 'کاربر پزشک یافت نشد.' );
		}
		if ( $amount < 1 ) {
			$now = MHC_Clock::now_utc();
			$wpdb->update(
				$t,
				array(
					'status'     => 'paid',
					'paid_at'    => $now,
					'wallet_ref' => 'zero',
					'updated_at' => $now,
				),
				array( 'id' => $earning_id ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			return self::for_course( $cid );
		}
		if ( ! class_exists( 'Wallet_Manager' ) || ! is_callable( array( 'Wallet_Manager', 'get_instance' ) ) ) {
			return new WP_Error( 'mhc_earn', 'کیف پول در دسترس نیست.' );
		}
		$code = 'mhc-earn-' . $cid;
		try {
			// MTW allowed op: booking_payout (same family as nurse share credit).
			// Label in wallet UI stays «درآمد نوبت» (MTW maps op→label; MHC must not edit MTW).
			$ok = Wallet_Manager::get_instance()->add_balance(
				$uid,
				$amount,
				'booking_payout',
				array(
					'status'           => 'completed',
					'transaction_code' => $code,
					'description'      => 'سهم دوره‌ی باشگاه فشار خون',
					'meta'             => array(
						'type'      => 'mhc_doctor_share',
						'course_id' => $cid,
						'source'    => 'mhc',
					),
				)
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'mhc_earn', $e->getMessage() );
		}
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		// Prefer numeric wallet transaction id as readable tracking code.
		$wallet_ref = $code;
		if ( class_exists( 'Wallet_Transaction_Manager' ) ) {
			try {
				$tm   = new Wallet_Transaction_Manager();
				$rows = $tm->get_transactions_by_code( $code, ARRAY_A );
				if ( is_array( $rows ) && ! empty( $rows[0]['id'] ) ) {
					$wallet_ref = (string) (int) $rows[0]['id'];
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Keep fallback code.
			}
		}
		$now = MHC_Clock::now_utc();
		$wpdb->update(
			$t,
			array(
				'status'     => 'paid',
				'paid_at'    => $now,
				'wallet_ref' => $wallet_ref,
				'updated_at' => $now,
			),
			array( 'id' => $earning_id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
		MHC_Audit::log( 'earning_paid', 'earning', $earning_id, null, array( 'course_id' => $cid, 'amount' => $amount ) );
		return self::for_course( $cid );
	}

	/**
	 * Doctor finance list.
	 *
	 * @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int}
	 */
	public static function list_for_doctor( int $doctor_id, array $filters ): array {
		$per  = 10;
		$page = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$st   = sanitize_key( (string) ( $filters['status'] ?? '' ) );
		$from = (string) ( $filters['from'] ?? '' );
		$to   = (string) ( $filters['to'] ?? '' );
		global $wpdb;
		$t  = MHC_DB::table( 'earnings' );
		$ct = MHC_DB::table( 'courses' );
		$where = array( 'e.doctor_id = %d', 'e.club = %s' );
		$args  = array( $doctor_id, 'bp' );
		if ( in_array( $st, array( 'pending', 'paid', 'cancelled' ), true ) ) {
			$where[] = 'e.status = %s';
			$args[]  = $st;
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
			$where[] = 'e.created_at >= %s';
			$args[]  = $from . ' 00:00:00';
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
			$where[] = 'e.created_at <= %s';
			$args[]  = $to . ' 23:59:59';
		}
		$sql_where = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(1) FROM {$t} e WHERE {$sql_where}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$args
			)
		);
		$pages = max( 1, (int) ceil( $total / $per ) );
		$page  = min( $page, $pages );
		$off   = ( $page - 1 ) * $per;
		$args2 = array_merge( $args, array( $per, $off ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.*, c.number AS course_number, c.patient_user_id
				FROM {$t} e
				LEFT JOIN {$ct} c ON c.id = e.course_id
				WHERE {$sql_where}
				ORDER BY e.id DESC
				LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$args2
			),
			ARRAY_A
		);
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'page'  => $page,
			'pages' => $pages,
		);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function course( int $id ): ?array {
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}
}
