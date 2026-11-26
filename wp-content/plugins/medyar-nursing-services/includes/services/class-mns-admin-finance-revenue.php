<?php
/**
 * Finance admin, «درآمد» tab: money received from paid invoices in a period, beside an earlier period.
 *
 * Every number comes from paid invoices by their payment moment, in Tehran days. One query per period; the days,
 * weeks (Saturday first) and Jalali months are summed here.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Finance_Revenue {

	public const INTERVALS = array(
		'day'   => 'روزانه',
		'week'  => 'هفتگی',
		'month' => 'ماهانه',
	);

	public const COMPARE = array(
		'prev' => 'دورهٔ قبل',
		'year' => 'سال قبل',
	);

	/** The longest period that is broken into days; longer ones start by week. */
	private const MAX_DAYS = 62;

	/** The longest period the report reads (a custom range is cut to it). */
	public const MAX_SPAN = 1100;

	/**
	 * @param array{from:string,to:string,prev_from:string,prev_to:string} $range    From MNS_Admin_Finance_Stats::resolve_range().
	 * @param string                                                      $interval '' picks one by length.
	 * @param string                                                      $compare  prev|year.
	 * @return array<string,mixed>
	 */
	public static function report( array $range, string $interval = '', string $compare = 'prev' ): array {
		$from    = (string) $range['from'];
		$to      = (string) $range['to'];
		$compare = isset( self::COMPARE[ $compare ] ) ? $compare : 'prev';
		if ( $to < $from ) {
			list( $from, $to ) = array( $to, $from );
		}
		if ( self::days( $from, $to ) > self::MAX_SPAN ) {
			$from = self::shift( $to, 1 - self::MAX_SPAN );
		}
		if ( 'year' === $compare ) {
			$prev_from = self::year_before( $from );
			$prev_to   = self::year_before( $to );
		} else {
			$prev_to   = self::shift( $from, -1 );
			$prev_from = self::shift( $prev_to, 1 - self::days( $from, $to ) );
		}
		if ( ! isset( self::INTERVALS[ $interval ] ) ) {
			$n        = self::days( $from, $to );
			$interval = $n <= self::MAX_DAYS ? 'day' : ( $n <= 200 ? 'week' : 'month' );
		}

		$rows      = self::paid_rows( $from, $to );
		$prev_rows = self::paid_rows( $prev_from, $prev_to );

		return array(
			'from'         => $from,
			'to'           => $to,
			'prev_from'    => $prev_from,
			'prev_to'      => $prev_to,
			'interval'     => $interval,
			'compare'      => $compare,
			'current'      => self::totals( $rows ),
			'previous'     => self::totals( $prev_rows ),
			'buckets'      => self::buckets( $rows, $from, $to, $interval ),
			'prev_buckets' => self::buckets( $prev_rows, $prev_from, $prev_to, $interval ),
			'methods'      => self::by_method( $rows ),
			'open'         => self::open_invoices(),
		);
	}

	/**
	 * @return array<int,array{day:string,amount:int,share:int,method:string}>
	 */
	private static function paid_rows( string $from, string $to ): array {
		global $wpdb;
		$it   = MNS_DB::table( 'invoices' );
		$pt   = MNS_DB::table( 'payments' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.amount, i.nurse_share, i.paid_at,
					(SELECT p.method FROM {$pt} p WHERE p.invoice_id = i.id ORDER BY p.id DESC LIMIT 1) AS method
				FROM {$it} i WHERE i.status = 'paid' AND i.paid_at BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::utc( $from, '00:00:00' ),
				self::utc( $to, '23:59:59' )
			),
			ARRAY_A
		);
		$tz  = new DateTimeZone( MNS_Time::TZ );
		$utc = new DateTimeZone( 'UTC' );
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array(
				'day'    => ( new DateTimeImmutable( (string) $r['paid_at'], $utc ) )->setTimezone( $tz )->format( 'Y-m-d' ),
				'amount' => (int) $r['amount'],
				'share'  => (int) $r['nurse_share'],
				'method' => (string) ( $r['method'] ?? '' ),
			);
		}
		return $out;
	}

	/** The UTC moment of a Tehran wall-clock time. */
	public static function utc( string $ymd, string $time ): string {
		return ( new DateTimeImmutable( $ymd . ' ' . $time, new DateTimeZone( MNS_Time::TZ ) ) )
			->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Paid rows.
	 * @return array{count:int,total:int,share:int,margin:int,avg:int}
	 */
	public static function totals( array $rows ): array {
		$total = 0;
		$share = 0;
		foreach ( $rows as $r ) {
			$total += (int) $r['amount'];
			$share += (int) $r['share'];
		}
		$n = count( $rows );
		return array(
			'count'  => $n,
			'total'  => $total,
			'share'  => $share,
			'margin' => $total - $share,
			'avg'    => $n > 0 ? (int) round( $total / $n ) : 0,
		);
	}

	/**
	 * Consecutive pieces of the period, oldest first; the first and last piece are cut to the period.
	 *
	 * @param array<int,array<string,mixed>> $rows Paid rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function buckets( array $rows, string $from, string $to, string $interval ): array {
		$groups = array();
		$of_day = array();
		for ( $day = $from; $day <= $to; $day = self::shift( $day, 1 ) ) {
			if ( 'week' === $interval ) {
				$weekday = (int) ( new DateTimeImmutable( $day ) )->format( 'w' ); // 0 = Sunday.
				$key     = self::shift( $day, - ( ( $weekday + 1 ) % 7 ) );       // its Saturday.
			} elseif ( 'month' === $interval ) {
				$j   = self::jalali( $day );
				$key = $j[0] . '-' . $j[1];
			} else {
				$key = $day;
			}
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'from' => $day,
					'to'   => $day,
					'rows' => array(),
				);
			}
			$groups[ $key ]['to'] = $day;
			$of_day[ $day ]       = $key;
		}
		foreach ( $rows as $r ) {
			if ( isset( $of_day[ $r['day'] ] ) ) {
				$groups[ $of_day[ $r['day'] ] ]['rows'][] = $r;
			}
		}
		$out = array();
		foreach ( $groups as $g ) {
			$out[] = array_merge(
				array(
					'from'  => $g['from'],
					'to'    => $g['to'],
					'label' => self::label( $g['from'], $g['to'], $interval ),
				),
				self::totals( $g['rows'] )
			);
		}
		return $out;
	}

	/** «۵ آذر» · «۱ تا ۵ آذر» · «آذر ۱۴۰۵». */
	public static function label( string $from, string $to, string $interval ): string {
		$names = MNS_Format::month_names();
		$a     = self::jalali( $from );
		$b     = self::jalali( $to );
		if ( 'month' === $interval ) {
			return MNS_Format::digits( $names[ $a[1] ] . ' ' . $a[0] );
		}
		$end = $b[2] . ' ' . $names[ $b[1] ];
		if ( $from === $to ) {
			return MNS_Format::digits( $end );
		}
		$start = $a[1] === $b[1] ? (string) $a[2] : $a[2] . ' ' . $names[ $a[1] ];
		return MNS_Format::digits( $start . ' تا ' . $end );
	}

	/**
	 * Money by the way it was paid; cash and card-to-card are what the admin records by hand.
	 *
	 * @param array<int,array<string,mixed>> $rows Paid rows.
	 * @return array<string,array{label:string,total:int,count:int}>
	 */
	public static function by_method( array $rows ): array {
		$out = array(
			'wallet'   => array( 'label' => 'کیف پول', 'total' => 0, 'count' => 0 ),
			'zarinpal' => array( 'label' => 'پرداخت آنلاین', 'total' => 0, 'count' => 0 ),
			'split'    => array( 'label' => 'ترکیبی (کیف پول و آنلاین)', 'total' => 0, 'count' => 0 ),
			'manual'   => array( 'label' => 'نقدی و کارت‌به‌کارت', 'total' => 0, 'count' => 0 ),
		);
		foreach ( $rows as $r ) {
			$m   = (string) $r['method'];
			$key = isset( $out[ $m ] ) ? $m : 'manual';
			$out[ $key ]['total'] += (int) $r['amount'];
			++$out[ $key ]['count'];
		}
		return $out;
	}

	/**
	 * Invoices still waiting for payment, whatever the chosen period.
	 *
	 * @return array{count:int,amount:int}
	 */
	private static function open_invoices(): array {
		global $wpdb;
		$it  = MNS_DB::table( 'invoices' );
		$row = $wpdb->get_row( "SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS amount FROM {$it} WHERE status = 'unpaid'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'count'  => (int) ( $row['n'] ?? 0 ),
			'amount' => (int) ( $row['amount'] ?? 0 ),
		);
	}

	/** Change against the earlier value in whole percent; null when there is nothing to compare with. */
	public static function change( int $now, int $before ): ?int {
		if ( 0 === $before ) {
			return null;
		}
		return (int) round( 100 * ( $now - $before ) / abs( $before ) );
	}

	/** Number of days in an inclusive period. */
	public static function days( string $from, string $to ): int {
		return (int) ( new DateTimeImmutable( $from ) )->diff( new DateTimeImmutable( $to ) )->days + 1;
	}

	private static function shift( string $ymd, int $days ): string {
		return ( new DateTimeImmutable( $ymd ) )->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' )->format( 'Y-m-d' );
	}

	/** @return int[] [jy, jm, jd] */
	private static function jalali( string $ymd ): array {
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
		return MNS_Format::g2j( $y, $m, $d );
	}

	/** The same Jalali date one year earlier (30 اسفند becomes 29 in a normal year). */
	public static function year_before( string $ymd ): string {
		$j = self::jalali( $ymd );
		$g = MNS_Format::j2g( $j[0] - 1, $j[1], $j[2] );
		$out = sprintf( '%04d-%02d-%02d', $g[0], $g[1], $g[2] );
		if ( 12 === $j[1] && 30 === $j[2] && 12 !== self::jalali( $out )[1] ) {
			$out = self::shift( $out, -1 );
		}
		return $out;
	}
}
