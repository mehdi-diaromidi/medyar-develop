<?php
/**
 * Nurse finance page data: income in a Jalali date range, a trend series, and the list of per-service shares.
 *
 * Read-only. Withdrawals and settlement live in the wallet pages; this class never touches money.
 * Income = the nurse share of PAID invoices (by payment date). Unpaid invoices are "waiting for the patient".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Finance {

	public const PER_PAGE = 10;

	/**
	 * Read the filter from the request: Jalali from/to (YYYY/MM/DD), state (paid|unpaid), page.
	 *
	 * @return array{from_j:string,to_j:string,from:string,to:string,state:string,page:int}
	 */
	public static function filters_from_request(): array {
		$tz    = wp_timezone();
		$today = new DateTimeImmutable( 'today', $tz );
		$jt    = MNS_Format::g2j( (int) $today->format( 'Y' ), (int) $today->format( 'n' ), (int) $today->format( 'j' ) );

		$to_g   = $today;
		$from_g = $today->modify( '-' . ( (int) $jt[2] - 1 ) . ' days' ); // first day of this Jalali month.

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$raw_from = isset( $_GET['mns_from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['mns_from'] ) ) : '';
		$raw_to   = isset( $_GET['mns_to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['mns_to'] ) ) : '';
		$state    = isset( $_GET['mns_state'] ) ? sanitize_key( wp_unslash( (string) $_GET['mns_state'] ) ) : '';
		$page     = isset( $_GET['mns_p'] ) ? max( 1, (int) $_GET['mns_p'] ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$f = self::parse_jalali( $raw_from, $tz );
		$t = self::parse_jalali( $raw_to, $tz );
		if ( $f ) {
			$from_g = $f;
		}
		if ( $t ) {
			$to_g = $t;
		}
		if ( $from_g > $to_g ) {
			$tmp    = $from_g;
			$from_g = $to_g;
			$to_g   = $tmp;
		}
		if ( $to_g->diff( $from_g )->days > 365 ) {
			$from_g = $to_g->modify( '-365 days' );
		}
		if ( ! in_array( $state, array( 'paid', 'unpaid' ), true ) ) {
			$state = '';
		}
		return array(
			'from_j' => self::to_jalali( $from_g ),
			'to_j'   => self::to_jalali( $to_g ),
			'from'   => $from_g->format( 'Y-m-d' ),
			'to'     => $to_g->format( 'Y-m-d' ),
			'state'  => $state,
			'page'   => $page,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function build( int $uid, array $f ): array {
		global $wpdb;
		$it   = MNS_DB::table( 'invoices' );
		$utc  = new DateTimeZone( 'UTC' );
		$tz   = wp_timezone();
		$from = new DateTimeImmutable( $f['from'] . ' 00:00:00', $tz );
		$to   = new DateTimeImmutable( $f['to'] . ' 23:59:59', $tz );
		$a    = $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$b    = $to->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$days = (int) $to->setTime( 0, 0 )->diff( $from->setTime( 0, 0 ) )->days + 1;

		$when = 'COALESCE(i.paid_at, i.issued_at)';

		/* Income of the range and of the period right before it (same length). */
		$income = self::income_between( $uid, $a, $b );
		$p_to   = $from->modify( '-1 second' );
		$p_from = $from->modify( '-' . $days . ' days' );
		$prev   = self::income_between(
			$uid,
			$p_from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			$p_to->setTimezone( $utc )->format( 'Y-m-d H:i:s' )
		);

		$agg = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(i.nurse_share),0) AS total FROM {$it} i WHERE i.nurse_user_id = %d AND {$when} BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$a,
				$b
			),
			ARRAY_A
		);
		$n_all = is_array( $agg ) ? (int) $agg['n'] : 0;

		$pend = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(nurse_share),0) AS amount FROM {$it} WHERE nurse_user_id = %d AND status = 'unpaid'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid
			),
			ARRAY_A
		);

		$wallet = null;
		if ( class_exists( 'Wallet_Manager', false ) && is_callable( array( 'Wallet_Manager', 'get_instance' ) ) ) {
			try {
				$wallet = (int) Wallet_Manager::get_instance()->get_balance( $uid );
			} catch ( \Throwable $e ) {
				$wallet = null;
			}
		}

		/* Trend: one point per day (or per week for long ranges). */
		$weekly = $days > 14;
		$step   = $weekly ? 7 : 1;
		$points = array();
		$cursor = $from->setTime( 0, 0 );
		$end    = $to->setTime( 0, 0 );
		while ( $cursor <= $end ) {
			$next_c = $cursor->modify( '+' . $step . ' days' );
			$bucket = $next_c > $end->modify( '+1 day' ) ? $end->modify( '+1 day' ) : $next_c;
			$points[] = array(
				'ymd'   => $cursor->format( 'Y-m-d' ),
				'value' => self::income_between(
					$uid,
					$cursor->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
					$bucket->modify( '-1 second' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' )
				),
			);
			$cursor = $next_c;
		}

		/* List. */
		$where_state = '';
		if ( 'paid' === $f['state'] ) {
			$where_state = " AND i.status = 'paid'";
		} elseif ( 'unpaid' === $f['state'] ) {
			$where_state = " AND i.status = 'unpaid'";
		}
		$ot    = MNS_DB::table( 'orders' );
		$pt    = MNS_DB::table( 'patients' );
		$st    = MNS_DB::table( 'services' );
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$it} i WHERE i.nurse_user_id = %d AND {$when} BETWEEN %s AND %s{$where_state}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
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
				"SELECT i.id, i.status, i.nurse_share, i.meta, {$when} AS at, o.code, o.service_id, p.name AS patient, s.name AS service
				FROM {$it} i
				LEFT JOIN {$ot} o ON o.id = i.order_id
				LEFT JOIN {$pt} p ON p.id = o.patient_id
				LEFT JOIN {$st} s ON s.id = o.service_id
				WHERE i.nurse_user_id = %d AND {$when} BETWEEN %s AND %s{$where_state}
				ORDER BY at DESC, i.id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$a,
				$b,
				$per,
				$offset
			),
			ARRAY_A
		);
		$list = array();
		foreach ( (array) $rows as $r ) {
			$meta  = json_decode( (string) $r['meta'], true );
			$extra = is_array( $meta ) && isset( $meta['items'] ) && is_array( $meta['items'] ) ? count( $meta['items'] ) - 1 : 0;
			$ymd   = ( new DateTimeImmutable( (string) $r['at'] . ' UTC' ) )->setTimezone( $tz )->format( 'Y-m-d' );
			$list[] = array(
				'ymd'     => $ymd,
				'code'    => (string) $r['code'],
				'service' => (string) $r['service'],
				'extra'   => max( 0, $extra ),
				'patient' => (string) $r['patient'],
				'share'   => (int) $r['nurse_share'],
				'paid'    => 'paid' === $r['status'],
				'url'     => '' !== (string) $r['code'] ? add_query_arg( 'mns_order', rawurlencode( (string) $r['code'] ), MNS_Pages::panel_url( 'nurse', 'order-view' ) ) : '',
			);
		}

		return array(
			'income'     => $income,
			'prev'       => $prev,
			'delta'      => $prev > 0 ? (int) round( ( $income - $prev ) * 100 / $prev ) : null,
			'services'   => $n_all,
			'avg'        => $n_all > 0 ? (int) round( (int) $agg['total'] / $n_all ) : 0,
			'pend_n'     => is_array( $pend ) ? (int) $pend['n'] : 0,
			'pend_sum'   => is_array( $pend ) ? (int) $pend['amount'] : 0,
			'wallet'     => $wallet,
			'weekly'     => $weekly,
			'points'     => $points,
			'rows'       => $list,
			'total'      => $total,
			'pages'      => $pages,
			'page'       => $page,
			'offset'     => $offset,
			'per'        => $per,
		);
	}

	/**
	 * Page numbers with gaps (same shape as the partner panel's pager).
	 *
	 * @return array<int,int|string>
	 */
	public static function pager_items( int $current, int $pages, int $radius ): array {
		$items = array();
		$prev  = 0;
		for ( $n = 1; $n <= $pages; $n++ ) {
			if ( 1 === $n || $pages === $n || abs( $n - $current ) <= $radius ) {
				if ( $prev && $n - $prev > 1 ) {
					$items[] = '…';
				}
				$items[] = $n;
				$prev    = $n;
			}
		}
		return $items;
	}

	private static function income_between( int $uid, string $a, string $b ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(nurse_share),0) FROM ' . MNS_DB::table( 'invoices' ) . " WHERE nurse_user_id = %d AND status = 'paid' AND paid_at BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$uid,
				$a,
				$b
			)
		);
	}

	private static function parse_jalali( string $raw, DateTimeZone $tz ): ?DateTimeImmutable {
		$raw = strtr( $raw, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ) );
		if ( ! preg_match( '#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $raw, $m ) ) {
			return null;
		}
		$jy = (int) $m[1];
		$jm = (int) $m[2];
		$jd = (int) $m[3];
		if ( $jy < 1300 || $jy > 1500 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31 ) {
			return null;
		}
		$g = MNS_Format::j2g( $jy, $jm, $jd );
		return new DateTimeImmutable( sprintf( '%04d-%02d-%02d 00:00:00', $g[0], $g[1], $g[2] ), $tz );
	}

	private static function to_jalali( DateTimeImmutable $d ): string {
		$j = MNS_Format::g2j( (int) $d->format( 'Y' ), (int) $d->format( 'n' ), (int) $d->format( 'j' ) );
		return sprintf( '%04d/%02d/%02d', $j[0], $j[1], $j[2] );
	}
}
