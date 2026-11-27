<?php
/**
 * Finance admin aggregates (RUN-J).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Finance_Stats {

	/**
	 * Resolve inclusive Gregorian from/to (Y-m-d) from request-like args.
	 *
	 * @param array<string,mixed> $args Args: range|from|to.
	 * @return array{from:string,to:string,prev_from:string,prev_to:string,label:string}
	 */
	public static function resolve_range( array $args ): array {
		$tz = new DateTimeZone( class_exists( 'MNS_Time', true ) ? MNS_Time::TZ : 'Asia/Tehran' );
		$today = MNS_Time::dt( 'today', $tz );
		$range = isset( $args['range'] ) ? sanitize_key( (string) $args['range'] ) : '7d';
		$from  = isset( $args['from'] ) ? (string) $args['from'] : '';
		$to    = isset( $args['to'] ) ? (string) $args['to'] : '';
		if ( $from && class_exists( 'MNS_Admin_Ui', true ) ) {
			$from = MNS_Admin_Ui::parse_service_date_filter( $from );
		}
		if ( $to && class_exists( 'MNS_Admin_Ui', true ) ) {
			$to = MNS_Admin_Ui::parse_service_date_filter( $to );
		}
		$label = '۷ روز';
		if ( 'today' === $range ) {
			$from = $today->format( 'Y-m-d' );
			$to   = $from;
			$label = 'امروز';
		} elseif ( '30d' === $range ) {
			$to    = $today->format( 'Y-m-d' );
			$from  = $today->modify( '-29 days' )->format( 'Y-m-d' );
			$label = '۳۰ روز';
		} elseif ( 'month' === $range ) {
			$from  = self::jalali_start( $today, 'month' ); // Jalali months, as the admin reads the calendar.
			$to    = $today->format( 'Y-m-d' );
			$label = 'این ماه';
		} elseif ( 'prev_month' === $range ) {
			$last  = ( new DateTimeImmutable( self::jalali_start( $today, 'month' ), $tz ) )->modify( '-1 day' );
			$from  = self::jalali_start( $last, 'month' );
			$to    = $last->format( 'Y-m-d' );
			$label = 'ماه قبل';
		} elseif ( 'year' === $range ) {
			$from  = self::jalali_start( $today, 'year' );
			$to    = $today->format( 'Y-m-d' );
			$label = 'امسال';
		} elseif ( 'custom' === $range && $from && $to ) {
			$label = 'دلخواه';
		} else {
			$to   = $today->format( 'Y-m-d' );
			$from = $today->modify( '-6 days' )->format( 'Y-m-d' );
			$range = '7d';
			$label = '۷ روز';
		}
		// A range that ends today means «up to the latest payment»: after the test clock is set back, a payment
		// recorded while it ran ahead is dated later than today and must not drop out of the figures.
		if ( 'custom' !== $range && $to === $today->format( 'Y-m-d' ) ) {
			$to = max( $to, self::latest_paid_day( $tz ) );
		}
		$from_dt = new DateTimeImmutable( $from . ' 00:00:00', $tz );
		$to_dt   = new DateTimeImmutable( $to . ' 23:59:59', $tz );
		$days    = (int) $to_dt->setTime( 0, 0 )->diff( $from_dt->setTime( 0, 0 ) )->days + 1;
		$prev_to = $from_dt->modify( '-1 day' );
		$prev_from = $prev_to->modify( '-' . ( $days - 1 ) . ' days' );
		return array(
			'from'      => $from,
			'to'        => $to,
			'prev_from' => $prev_from->format( 'Y-m-d' ),
			'prev_to'   => $prev_to->format( 'Y-m-d' ),
			'label'     => $label,
			'range'     => $range,
		);
	}

	/** First day (Y-m-d) of the Jalali month or year that holds the date. */
	private static function jalali_start( DateTimeImmutable $day, string $unit ): string {
		$j = MNS_Format::g2j( (int) $day->format( 'Y' ), (int) $day->format( 'n' ), (int) $day->format( 'j' ) );
		$g = MNS_Format::j2g( $j[0], 'year' === $unit ? 1 : $j[1], 1 );
		return sprintf( '%04d-%02d-%02d', $g[0], $g[1], $g[2] );
	}

	/** Tehran date (Y-m-d) of the newest payment, or '' when nothing is paid. */
	private static function latest_paid_day( DateTimeZone $tz ): string {
		global $wpdb;
		$it   = MNS_DB::table( 'invoices' );
		$last = (string) $wpdb->get_var( "SELECT MAX(paid_at) FROM {$it} WHERE status = 'paid'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( '' === $last ) {
			return '';
		}
		return ( new DateTimeImmutable( $last, new DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( 'Y-m-d' );
	}

	/**
	 * Overview KPIs for paid_at / unpaid aging.
	 *
	 * @return array<string,mixed>
	 */
	public static function overview( array $range ): array {
		global $wpdb;
		$it = MNS_DB::table( 'invoices' );
		$tz = new DateTimeZone( class_exists( 'MNS_Time', true ) ? MNS_Time::TZ : 'Asia/Tehran' );
		$utc = new DateTimeZone( 'UTC' );
		$a = ( new DateTimeImmutable( $range['from'] . ' 00:00:00', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$b = ( new DateTimeImmutable( $range['to'] . ' 23:59:59', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$pa = ( new DateTimeImmutable( $range['prev_from'] . ' 00:00:00', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$pb = ( new DateTimeImmutable( $range['prev_to'] . ' 23:59:59', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );

		$paid = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS revenue, COALESCE(SUM(nurse_share),0) AS share
				FROM {$it} WHERE status = 'paid' AND paid_at BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$a,
				$b
			),
			ARRAY_A
		);
		$prev = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS revenue, COALESCE(SUM(nurse_share),0) AS share
				FROM {$it} WHERE status = 'paid' AND paid_at BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$pa,
				$pb
			),
			ARRAY_A
		);
		$unpaid = $wpdb->get_row(
			"SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS amount, COALESCE(SUM(nurse_share),0) AS share FROM {$it} WHERE status = 'unpaid'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		$rev = (int) ( $paid['revenue'] ?? 0 );
		$shr = (int) ( $paid['share'] ?? 0 );
		$n   = (int) ( $paid['n'] ?? 0 );
		$prev_rev = (int) ( $prev['revenue'] ?? 0 );
		$pct = null;
		if ( $prev_rev > 0 ) {
			$pct = (int) round( 100 * ( $rev - $prev_rev ) / $prev_rev );
		} elseif ( $rev > 0 ) {
			$pct = 100;
		}

		$aging = array(
			'0-3'  => array( 'n' => 0, 'amount' => 0 ),
			'4-7'  => array( 'n' => 0, 'amount' => 0 ),
			'8-14' => array( 'n' => 0, 'amount' => 0 ),
			'15+'  => array( 'n' => 0, 'amount' => 0 ),
		);
		$urows = $wpdb->get_results( "SELECT amount, issued_at FROM {$it} WHERE status = 'unpaid'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$now = MNS_Time::now();
		if ( is_array( $urows ) ) {
			foreach ( $urows as $ur ) {
				$issued = strtotime( (string) ( $ur['issued_at'] ?? '' ) . ' UTC' );
				$age = $issued ? (int) floor( ( $now - $issued ) / DAY_IN_SECONDS ) : 0;
				$amt = (int) ( $ur['amount'] ?? 0 );
				$bucket = '15+';
				if ( $age <= 3 ) {
					$bucket = '0-3';
				} elseif ( $age <= 7 ) {
					$bucket = '4-7';
				} elseif ( $age <= 14 ) {
					$bucket = '8-14';
				}
				$aging[ $bucket ]['n']++;
				$aging[ $bucket ]['amount'] += $amt;
			}
		}

		$attn = 0;
		if ( class_exists( 'MNS_Payments', true ) ) {
			$attn = count( MNS_Payments::list_attention( 200 ) );
		}

		// Daily revenue series for chart.
		$series = array();
		$cursor = new DateTimeImmutable( $range['from'], $tz );
		$end    = new DateTimeImmutable( $range['to'], $tz );
		while ( $cursor <= $end ) {
			$ymd = $cursor->format( 'Y-m-d' );
			$da  = ( new DateTimeImmutable( $ymd . ' 00:00:00', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$db  = ( new DateTimeImmutable( $ymd . ' 23:59:59', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$v   = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(amount),0) FROM {$it} WHERE status = 'paid' AND paid_at BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$da,
					$db
				)
			);
			$series[] = array(
				'ymd'   => $ymd,
				'value' => $v,
				'label' => class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::service_day( $ymd ) : $ymd,
			);
			$cursor = $cursor->modify( '+1 day' );
		}

		return array(
			'revenue'       => $rev,
			'invoices'      => $n,
			'avg'           => $n > 0 ? (int) round( $rev / $n ) : 0,
			'nurse_share'   => $shr,
			'margin'        => max( 0, $rev - $shr ),
			'unpaid_n'      => (int) ( $unpaid['n'] ?? 0 ),
			'unpaid_amount' => (int) ( $unpaid['amount'] ?? 0 ),
			'unpaid_share'  => (int) ( $unpaid['share'] ?? 0 ),
			'aging'         => $aging,
			'attention'     => $attn,
			'prev_revenue'  => $prev_rev,
			'change_pct'    => $pct,
			'series'        => $series,
			'series_sum'    => array_sum( array_map( static function ( $p ) { return (int) $p['value']; }, $series ) ),
		);
	}

	/**
	 * @param array<string,mixed> $args Filters.
	 * @return array{rows:array<int,array<string,mixed>>,total:int,sum_amount:int,sum_share:int}
	 */
	public static function query_invoices( array $args ): array {
		global $wpdb;
		$it = MNS_DB::table( 'invoices' );
		$ot = MNS_DB::table( 'orders' );
		$joins = " LEFT JOIN {$ot} o ON o.id = i.order_id LEFT JOIN {$wpdb->users} u ON u.ID = i.account_user_id ";
		$where = array( class_exists( 'MNS_Trash', true ) ? MNS_Trash::alive_sql( 'i' ) : '1=1' );
		$params = array();

		$view = isset( $args['view'] ) ? sanitize_key( (string) $args['view'] ) : '';
		if ( 'unpaid' === $view || 'paid' === $view ) {
			$where[]  = 'i.status = %s';
			$params[] = $view;
		} elseif ( 'followup' === $view ) {
			$where[] = "i.meta LIKE %s";
			$params[] = '%wallet_followup%';
		}
		$status = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		if ( $status && ! $view ) {
			$where[]  = 'i.status = %s';
			$params[] = $status;
		}
		$nurse = isset( $args['nurse_id'] ) ? (int) $args['nurse_id'] : 0;
		if ( $nurse > 0 ) {
			$where[]  = 'i.nurse_user_id = %d';
			$params[] = $nurse;
		}
		$method = isset( $args['method'] ) ? sanitize_key( (string) $args['method'] ) : '';
		if ( $method ) {
			$pt = MNS_DB::table( 'payments' );
			$joins .= " INNER JOIN {$pt} p ON p.invoice_id = i.id AND p.method = %s ";
			$params[] = $method;
		}
		$amin = isset( $args['amount_min'] ) ? (int) $args['amount_min'] : 0;
		$amax = isset( $args['amount_max'] ) ? (int) $args['amount_max'] : 0;
		if ( $amin > 0 ) {
			$where[]  = 'i.amount >= %d';
			$params[] = $amin;
		}
		if ( $amax > 0 ) {
			$where[]  = 'i.amount <= %d';
			$params[] = $amax;
		}
		$from = isset( $args['date_from'] ) ? (string) $args['date_from'] : '';
		$to   = isset( $args['date_to'] ) ? (string) $args['date_to'] : '';
		if ( $from ) { // The filter dates are Tehran days; the stored moments are UTC.
			$where[]  = 'COALESCE(i.paid_at, i.issued_at) >= %s';
			$params[] = MNS_Admin_Finance_Revenue::utc( $from, '00:00:00' );
		}
		if ( $to ) {
			$where[]  = 'COALESCE(i.paid_at, i.issued_at) <= %s';
			$params[] = MNS_Admin_Finance_Revenue::utc( $to, '23:59:59' );
		}
		$q = isset( $args['s'] ) ? sanitize_text_field( (string) $args['s'] ) : '';
		if ( '' !== $q ) {
			$where[]  = '(i.number LIKE %s OR o.code LIKE %s OR u.display_name LIKE %s OR o.contact_phone LIKE %s)';
			$like     = '%' . $wpdb->esc_like( $q ) . '%';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(DISTINCT i.id) FROM {$it} i {$joins} WHERE {$sql_where}";
		$sum_sql   = "SELECT COALESCE(SUM(i.amount),0), COALESCE(SUM(i.nurse_share),0) FROM {$it} i {$joins} WHERE {$sql_where}";
		if ( $params ) {
			$count_sql = $wpdb->prepare( $count_sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$sum_sql   = $wpdb->prepare( $sum_sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$sum_row = $wpdb->get_row( $sum_sql, ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$per = max( 1, min( 100, isset( $args['per'] ) ? (int) $args['per'] : 20 ) );
		$p   = max( 1, isset( $args['p'] ) ? (int) $args['p'] : 1 );
		$off = ( $p - 1 ) * $per;
		$orderby = isset( $args['orderby'] ) ? sanitize_key( (string) $args['orderby'] ) : 'issued_at';
		$order   = ( isset( $args['order'] ) && 'asc' === strtolower( (string) $args['order'] ) ) ? 'ASC' : 'DESC';
		$col = 'i.issued_at';
		if ( 'paid_at' === $orderby ) {
			$col = 'i.paid_at';
		} elseif ( 'amount' === $orderby ) {
			$col = 'i.amount';
		}
		$list_sql = "SELECT i.*, o.code AS order_code, o.contact_phone, u.display_name AS patient_name
			FROM {$it} i {$joins} WHERE {$sql_where} GROUP BY i.id ORDER BY {$col} {$order} LIMIT %d OFFSET %d";
		$list_params = array_merge( $params, array( $per, $off ) );
		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = is_array( $rows ) ? $rows : array();
		$rows = self::hydrate_invoice_payments( $rows );

		return array(
			'rows'       => $rows,
			'total'      => $total,
			'sum_amount' => is_array( $sum_row ) ? (int) $sum_row[0] : 0,
			'sum_share'  => is_array( $sum_row ) ? (int) $sum_row[1] : 0,
		);
	}

	/**
	 * Attach latest payment per invoice (no N+1).
	 *
	 * @param array<int,array<string,mixed>> $rows Invoice rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function hydrate_invoice_payments( array $rows ): array {
		if ( ! $rows ) {
			return $rows;
		}
		$ids = array();
		foreach ( $rows as $r ) {
			$id = (int) ( $r['id'] ?? 0 );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		$ids = array_values( array_unique( $ids ) );
		if ( ! $ids ) {
			return $rows;
		}
		global $wpdb;
		$pt  = MNS_DB::table( 'payments' );
		$in  = implode( ',', array_map( 'intval', $ids ) );
		$pay = $wpdb->get_results(
			"SELECT * FROM {$pt} WHERE invoice_id IN ({$in}) ORDER BY id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$by = array();
		if ( is_array( $pay ) ) {
			foreach ( $pay as $p ) {
				$iid = (int) ( $p['invoice_id'] ?? 0 );
				if ( $iid > 0 && ! isset( $by[ $iid ] ) ) {
					$by[ $iid ] = $p;
				}
			}
		}
		foreach ( $rows as $i => $r ) {
			$iid = (int) ( $r['id'] ?? 0 );
			$rows[ $i ]['payment'] = $by[ $iid ] ?? null;
		}
		return $rows;
	}

	/**
	 * @return array<string,int>
	 */
	public static function invoice_view_counts(): array {
		global $wpdb;
		$it = MNS_DB::table( 'invoices' );
		$all = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$it}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$unpaid = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$it} WHERE status = 'unpaid'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$paid = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$it} WHERE status = 'paid'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$fu = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$it} WHERE meta LIKE '%wallet_followup%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ot    = MNS_DB::table( 'orders' );
		$ready = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ot} o LEFT JOIN {$it} i ON i.order_id = o.id WHERE i.id IS NULL AND o.status IN ('service_ended','needs_review','completed')" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'all'      => $all,
			'unpaid'   => $unpaid,
			'paid'     => $paid,
			'followup' => $fu,
			'ready'    => $ready,
		);
	}

	/**
	 * Orders ready to invoice.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function ready_to_issue( int $limit = 50 ): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$it = MNS_DB::table( 'invoices' );
		$limit = max( 1, min( 100, $limit ) );
		$rows = $wpdb->get_results(
			"SELECT o.* FROM {$ot} o
			LEFT JOIN {$it} i ON i.order_id = o.id
			WHERE i.id IS NULL AND o.status IN ('service_ended','needs_review','completed')
			ORDER BY o.ended_at DESC, o.id DESC LIMIT {$limit}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$rows = is_array( $rows ) ? $rows : array();
		return class_exists( 'MNS_Admin_Stats', true ) ? MNS_Admin_Stats::hydrate_orders( $rows ) : $rows;
	}

	/** Suggested invoice amount: what the price rule gives for this order (base + recorded extras and consumables). */
	public static function suggested_amount( array $order ): int {
		return MNS_Pricing::order_total( (int) ( $order['id'] ?? 0 ) );
	}

	/**
	 * SVG sparkline for overview series.
	 *
	 * @param array<int,array{value:int,label:string}> $series Series.
	 */
	public static function revenue_svg( array $series ): string {
		if ( empty( $series ) ) {
			return '';
		}
		// UI polish: short labels (no overlap), value on each bar, tooltip with the full label.
		$w   = 720;
		$h   = 220;
		$pad = array( 't' => 22, 'r' => 16, 'b' => 30, 'l' => 16 );
		$max = 1;
		foreach ( $series as $p ) {
			$max = max( $max, (int) ( $p['value'] ?? 0 ) );
		}
		$n      = count( $series );
		$iw     = $w - $pad['l'] - $pad['r'];
		$ih     = $h - $pad['t'] - $pad['b'];
		$slot   = $iw / max( 1, $n );
		$bw     = min( 64, max( 4, $slot * 0.6 ) );
		$every  = max( 1, (int) ceil( $n / 10 ) );
		$is_money = ! isset( $series[0]['unit'] ) || 'money' === $series[0]['unit'];
		$bars   = '';
		$labels = '';
		for ( $g = 0; $g <= 4; $g++ ) {
			$gy    = $pad['t'] + $ih * $g / 4;
			$bars .= sprintf( '<line x1="%1$d" x2="%2$d" y1="%3$.1f" y2="%3$.1f" stroke="#f0f0f1" stroke-width="1"/>', $pad['l'], $w - $pad['r'], $gy );
		}
		foreach ( $series as $i => $p ) {
			$v     = (int) ( $p['value'] ?? 0 );
			$bh    = $ih * ( $v / $max );
			$cx    = $pad['l'] + $slot * $i + $slot / 2;
			$y     = $pad['t'] + ( $ih - $bh );
			$full  = (string) ( $p['label'] ?? '' );
			$short = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::chart_label( $full ) : $full;
			$num   = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::fa_n( $v ) : (string) $v;
			$bars .= sprintf(
				'<g><title>%5$s</title><rect x="%1$.1f" y="%2$.1f" width="%3$.1f" height="%4$.1f" fill="#0f766e" rx="2"/></g>',
				$cx - $bw / 2,
				$y,
				$bw,
				max( 0.0, $bh ),
				esc_html( $full . ': ' . $num )
			);
			if ( $v > 0 && $n <= 16 ) {
				$val = $num;
				if ( $is_money && $v >= 1000000 && class_exists( 'MNS_Format', true ) ) {
					$val = MNS_Format::digits( rtrim( rtrim( number_format( $v / 1000000, 1, '٫', '' ), '0' ), '٫' ) ) . ' میلیون';
				}
				$bars .= sprintf( '<text x="%1$.1f" y="%2$.1f" text-anchor="middle" font-size="10" fill="#0f766e">%3$s</text>', $cx, $y - 4, esc_html( $val ) );
			}
			if ( 0 === ( $n - 1 - $i ) % $every ) {
				$labels .= sprintf(
					'<text x="%1$.1f" y="%2$d" text-anchor="middle" font-size="10" fill="#646970">%3$s</text>',
					$cx,
					$h - 10,
					esc_html( $short )
				);
			}
		}
		return '<svg class="mns-chart-svg" viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" role="img" aria-label="نمودار">'
			. $bars . $labels . '</svg>';
	}
}
