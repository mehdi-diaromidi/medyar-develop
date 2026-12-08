<?php
/**
 * Doctor finance: same metrics as the nurse finance page (MNS_Nurse_Finance), from the club earnings table.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MHC_Doctor_Finance {

	const PER_PAGE = 10;

	/**
	 * Range + state + page. Same query vars and defaults as the nurse page (this Jalali month → today).
	 *
	 * @return array{from_j:string,to_j:string,from:string,to:string,state:string,page:int}
	 */
	public static function filters_from_request(): array {
		$f = MNS_Nurse_Finance::filters_from_request();
		$f['state'] = ''; // The page filters by date only.
		// The boxes stay empty until the doctor picks a date; the default range is still used for the totals.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f['from_ui'] = ! empty( $_GET['mns_from'] ) ? (string) $f['from_j'] : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f['to_ui']   = ! empty( $_GET['mns_to'] ) ? (string) $f['to_j'] : '';
		return $f;
	}

	/**
	 * @param array<string,mixed> $f Filters.
	 * @return array<string,mixed>
	 */
	public static function build( int $doctor_id, int $uid, array $f ): array {
		global $wpdb;
		$t    = MHC_DB::table( 'earnings' );
		$utc  = new DateTimeZone( 'UTC' );
		$tz   = wp_timezone();
		$from = new DateTimeImmutable( $f['from'] . ' 00:00:00', $tz );
		$to   = new DateTimeImmutable( $f['to'] . ' 23:59:59', $tz );
		$a    = $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$b    = $to->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$days = (int) $to->setTime( 0, 0 )->diff( $from->setTime( 0, 0 ) )->days + 1;
		$when = 'COALESCE(e.paid_at, e.created_at)';

		$income = self::income_between( $doctor_id, $a, $b );
		$p_to   = $from->modify( '-1 second' );
		$p_from = $from->modify( '-' . $days . ' days' );
		$prev   = self::income_between(
			$doctor_id,
			$p_from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			$p_to->setTimezone( $utc )->format( 'Y-m-d H:i:s' )
		);

		$agg = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(e.amount),0) AS total FROM {$t} e WHERE e.doctor_id = %d AND e.club = 'bp' AND e.status = 'paid' AND e.paid_at BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id,
				$a,
				$b
			),
			ARRAY_A
		);
		$n_paid = is_array( $agg ) ? (int) $agg['n'] : 0;

		$pend = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS amount FROM {$t} WHERE doctor_id = %d AND club = 'bp' AND status = 'pending'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id
			),
			ARRAY_A
		);

		$wallet = null;
		if ( $uid > 0 && class_exists( 'Wallet_Manager', false ) && is_callable( array( 'Wallet_Manager', 'get_instance' ) ) ) {
			try {
				$wallet = (int) Wallet_Manager::get_instance()->get_balance( $uid );
			} catch ( \Throwable $e ) {
				$wallet = null;
			}
		}

		/* Trend: one point per day (per week for long ranges), same as the nurse page. */
		$weekly = $days > 14;
		$step   = $weekly ? 7 : 1;
		$points = array();
		$cursor = $from->setTime( 0, 0 );
		$end    = $to->setTime( 0, 0 );
		while ( $cursor <= $end ) {
			$next_c   = $cursor->modify( '+' . $step . ' days' );
			$bucket   = $next_c > $end->modify( '+1 day' ) ? $end->modify( '+1 day' ) : $next_c;
			$points[] = array(
				'ymd'   => $cursor->format( 'Y-m-d' ),
				'value' => self::income_between(
					$doctor_id,
					$cursor->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
					$bucket->modify( '-1 second' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' )
				),
			);
			$cursor = $next_c;
		}

		/* List. */
		$where_state = '';
		if ( 'paid' === $f['state'] ) {
			$where_state = " AND e.status = 'paid'";
		} elseif ( 'pending' === $f['state'] ) {
			$where_state = " AND e.status = 'pending'";
		}
		$ct    = MHC_DB::table( 'courses' );
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t} e WHERE e.doctor_id = %d AND e.club = 'bp' AND {$when} BETWEEN %s AND %s{$where_state}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id,
				$a,
				$b
			)
		);
		$per    = self::PER_PAGE;
		$pages  = max( 1, (int) ceil( $total / $per ) );
		$page   = min( max( 1, (int) $f['page'] ), $pages );
		$offset = ( $page - 1 ) * $per;
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.*, {$when} AS at, c.patient_user_id, c.status AS course_status
				FROM {$t} e
				LEFT JOIN {$ct} c ON c.id = e.course_id
				WHERE e.doctor_id = %d AND e.club = 'bp' AND {$when} BETWEEN %s AND %s{$where_state}
				ORDER BY at DESC, e.id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id,
				$a,
				$b,
				$per,
				$offset
			),
			ARRAY_A
		);
		$rows = is_array( $rows ) ? $rows : array();
		$pdf  = MHC_Print::pdf_links( $rows );
		$list = array();
		foreach ( $rows as $r ) {
			$puid = (int) ( $r['patient_user_id'] ?? 0 );
			$cid  = (int) ( $r['course_id'] ?? 0 );
			$name = '';
			if ( $puid ) {
				$name = trim( (string) get_user_meta( $puid, 'first_name', true ) . ' ' . (string) get_user_meta( $puid, 'last_name', true ) );
				if ( '' === $name ) {
					$u    = get_userdata( $puid );
					$name = $u ? (string) $u->display_name : '';
				}
			}
			$ref = (string) ( $r['wallet_ref'] ?? '' );
			$ref = (string) preg_replace( '/^mhc-earn-/', '', $ref );
			$list[] = array(
				'ymd'     => ( new DateTimeImmutable( (string) $r['at'] . ' UTC' ) )->setTimezone( $tz )->format( 'Y-m-d' ),
				'patient' => $name,
				'number'  => ( $puid && $cid ) ? MHC_Patients::patient_course_ordinal( $puid, $cid ) : 0,
				'amount'  => (int) ( $r['amount'] ?? 0 ),
				'status'  => (string) ( $r['status'] ?? '' ),
				'ref'     => $ref,
				'url'     => $cid ? MHC_Pages::panel_url( 'doctor', 'course' ) . '&course=' . $cid : '',
				'pdf'     => $pdf[ $cid ] ?? array(),
			);
		}

		return array(
			'income'   => $income,
			'delta'    => $prev > 0 ? (int) round( ( $income - $prev ) * 100 / $prev ) : null,
			'paid_n'   => $n_paid,
			'avg'      => $n_paid > 0 ? (int) round( (int) $agg['total'] / $n_paid ) : 0,
			'pend_n'   => is_array( $pend ) ? (int) $pend['n'] : 0,
			'pend_sum' => is_array( $pend ) ? (int) $pend['amount'] : 0,
			'wallet'   => $wallet,
			'weekly'   => $weekly,
			'points'   => $points,
			'rows'     => $list,
			'total'    => $total,
			'pages'    => $pages,
			'page'     => $page,
			'offset'   => $offset,
			'per'      => $per,
		);
	}

	private static function income_between( int $doctor_id, string $a, string $b ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(amount),0) FROM ' . MHC_DB::table( 'earnings' ) . " WHERE doctor_id = %d AND club = 'bp' AND status = 'paid' AND paid_at BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$doctor_id,
				$a,
				$b
			)
		);
	}
}
