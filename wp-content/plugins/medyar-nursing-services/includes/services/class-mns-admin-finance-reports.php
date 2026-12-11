<?php
/**
 * Finance admin reports (T-J.5 / Q-13): table + SVG + CSV packs, 5-min cache.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Finance_Reports {

	/**
	 * Catalog of report keys.
	 *
	 * @return array<string,array{title:string,blurb:string}>
	 */
	public static function catalog(): array {
		return array(
			'orders'      => array(
				'title' => 'سفارش‌ها به تفکیک وضعیت',
				'blurb' => 'تعداد سفارش‌های بازه به تفکیک وضعیت.',
			),
			'funnel'      => array(
				'title' => 'تبدیل و لغو',
				'blurb' => 'مسیر ثبت‌شده ← تخصیص پرستار ← انجام‌شده، درصد لغو و علل/مقصر.',
			),
			'speed'       => array(
				'title' => 'سرعت عملیات',
				'blurb' => 'میانه و صدک ۹۰ زمان‌های ثبت←تخصیص، تخصیص←شروع، مدت خدمت، پایان←فاکتور←پرداخت (دقیقه).',
			),
			'coverage'    => array(
				'title' => 'تقاضا و پوشش',
				'blurb' => 'خلاصه‌ی ماتریس پوشش ۷ روز آینده (عرضه در برابر تقاضا) از نقشه‌ی پوشش.',
			),
			'nurses_perf' => array(
				'title' => 'عملکرد پرستاران',
				'blurb' => 'رتبه‌بندی پرستاران در بازه: خدمت تکمیل‌شده، امتیاز، لغو، درآمد سهم.',
			),
			'services'    => array(
				'title' => 'ترکیب خدمات و درآمد',
				'blurb' => 'سهم هر دسته/زیرخدمت از درآمد پرداخت‌شده و میانگین مبلغ فاکتور.',
			),
			'patients'    => array(
				'title' => 'بیماران جدید در برابر تکراری',
				'blurb' => 'بر اساس اولین سفارش حساب: جدید (اولین سفارش در بازه) در برابر تکراری.',
			),
		);
	}

	/**
	 * Cached report pack.
	 *
	 * @param array<string,string> $range Range from resolve_range.
	 * @return array<string,mixed>
	 */
	public static function get( string $key, array $range ): array {
		$key = sanitize_key( $key );
		$cat = self::catalog();
		if ( ! isset( $cat[ $key ] ) ) {
			return array(
				'title'   => $key,
				'blurb'   => '',
				'columns' => array(),
				'rows'    => array(),
				'series'  => array(),
				'total'   => 0,
			);
		}
		$cache_key = 'mns_rep2_' . $key . '_' . md5( (string) ( $range['from'] ?? '' ) . '|' . (string) ( $range['to'] ?? '' ) );
		$pack      = get_transient( $cache_key );
		if ( ! is_array( $pack ) ) {
			$pack = self::build( $key, $range );
			set_transient( $cache_key, $pack, 5 * MINUTE_IN_SECONDS );
		}
		$pack['title'] = $cat[ $key ]['title'];
		$pack['blurb'] = $cat[ $key ]['blurb'];
		$pack['key']   = $key;
		return $pack;
	}

	/**
	 * @param array<string,string> $range Range.
	 * @return array<string,mixed>
	 */
	private static function build( string $key, array $range ): array {
		switch ( $key ) {
			case 'orders':
				return self::build_orders( $range );
			case 'funnel':
				return self::build_funnel( $range );
			case 'speed':
				return self::build_speed( $range );
			case 'coverage':
				return self::build_coverage();
			case 'nurses_perf':
				return self::build_nurses_perf( $range );
			case 'services':
				return self::build_services( $range );
			case 'patients':
				return self::build_patients( $range );
			default:
				return array(
					'columns' => array(),
					'rows'    => array(),
					'series'  => array(),
					'total'   => 0,
				);
		}
	}

	/**
	 * @param array<string,string> $range Range.
	 * @return array<string,mixed>
	 */
	private static function build_orders( array $range ): array {
		global $wpdb;
		$ot   = MNS_DB::table( 'orders' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, COUNT(*) AS c FROM {$ot} WHERE service_date BETWEEN %s AND %s GROUP BY status ORDER BY c DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$range['from'],
				$range['to']
			),
			ARRAY_A
		);
		$rows = is_array( $rows ) ? $rows : array();
		$out  = array();
		$series = array();
		$total  = 0;
		foreach ( $rows as $r ) {
			$st = (string) ( $r['status'] ?? '' );
			$c  = (int) ( $r['c'] ?? 0 );
			$total += $c;
			$lab = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::status_label( $st ) : $st;
			$out[] = array( $lab, $c );
			$series[] = array( 'label' => $lab, 'value' => $c );
		}
		return array(
			'columns' => array( 'وضعیت', 'تعداد' ),
			'rows'    => $out,
			'series'  => $series,
			'total'   => $total,
		);
	}

	/**
	 * @param array<string,string> $range Range.
	 * @return array<string,mixed>
	 */
	private static function build_funnel( array $range ): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$from = $range['from'];
		$to   = $range['to'];
		$submitted = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE service_date BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			)
		);
		$assigned = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE service_date BETWEEN %s AND %s AND nurse_user_id IS NOT NULL AND nurse_user_id > 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			)
		);
		$done = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE service_date BETWEEN %s AND %s AND status IN ('service_ended','needs_review','completed','paid','invoiced')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			)
		);
		$cancelled = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE service_date BETWEEN %s AND %s AND status = 'cancelled'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			)
		);
		$cancel_pct = $submitted > 0 ? (int) round( 100 * $cancelled / $submitted ) : 0;

		$reasons = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(NULLIF(cancel_reason,''),'(بدون دلیل)') AS reason,
					COALESCE(NULLIF(cancelled_by,''),'—') AS by_who,
					COUNT(*) AS c
				FROM {$ot}
				WHERE service_date BETWEEN %s AND %s AND status = 'cancelled'
				GROUP BY reason, by_who ORDER BY c DESC LIMIT 20", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			),
			ARRAY_A
		);
		$by_labels = array(
			'patient' => 'بیمار',
			'nurse'   => 'پرستار',
			'admin'   => 'ادمین',
			'system'  => 'سیستم',
		);
		$rows = array(
			array( 'ثبت‌شده (کل)', $submitted, '—' ),
			array( 'تخصیص پرستار', $assigned, $submitted > 0 ? (int) round( 100 * $assigned / $submitted ) . '٪' : '—' ),
			array( 'انجام‌شده', $done, $submitted > 0 ? (int) round( 100 * $done / $submitted ) . '٪' : '—' ),
			array( 'لغو', $cancelled, $cancel_pct . '٪' ),
		);
		if ( is_array( $reasons ) ) {
			foreach ( $reasons as $r ) {
				$who = (string) ( $r['by_who'] ?? '—' );
				$who_lab = $by_labels[ $who ] ?? $who;
				$rows[] = array(
					'علت: ' . (string) ( $r['reason'] ?? '' ),
					(int) ( $r['c'] ?? 0 ),
					'مقصر: ' . $who_lab,
				);
			}
		}
		$series = array(
			array( 'label' => 'ثبت', 'value' => $submitted ),
			array( 'label' => 'تخصیص', 'value' => $assigned ),
			array( 'label' => 'انجام', 'value' => $done ),
		);
		return array(
			'columns' => array( 'مرحله / علت', 'تعداد', 'نسبت/مقصر' ),
			'rows'    => $rows,
			'series'  => $series,
			'total'   => $submitted + $assigned + $done,
			'total_label' => 'جمع مراحل قیف',
		);
	}

	/**
	 * @param array<string,string> $range Range.
	 * @return array<string,mixed>
	 */
	private static function build_speed( array $range ): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$it = MNS_DB::table( 'invoices' );
		$from = $range['from'];
		$to   = $range['to'];

		$metrics = array(
			'ثبت←تخصیص'   => self::durations(
				$wpdb->get_col(
					$wpdb->prepare(
						"SELECT TIMESTAMPDIFF(MINUTE, created_at, assigned_at) FROM {$ot}
						WHERE service_date BETWEEN %s AND %s AND assigned_at IS NOT NULL AND created_at IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$from,
						$to
					)
				)
			),
			'تخصیص←شروع'  => self::durations(
				$wpdb->get_col(
					$wpdb->prepare(
						"SELECT TIMESTAMPDIFF(MINUTE, assigned_at, started_at) FROM {$ot}
						WHERE service_date BETWEEN %s AND %s AND started_at IS NOT NULL AND assigned_at IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$from,
						$to
					)
				)
			),
			'مدت خدمت'     => self::durations(
				$wpdb->get_col(
					$wpdb->prepare(
						"SELECT TIMESTAMPDIFF(MINUTE, started_at, ended_at) FROM {$ot}
						WHERE service_date BETWEEN %s AND %s AND started_at IS NOT NULL AND ended_at IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$from,
						$to
					)
				)
			),
			'پایان←فاکتور' => self::durations(
				$wpdb->get_col(
					$wpdb->prepare(
						"SELECT TIMESTAMPDIFF(MINUTE, o.ended_at, i.issued_at) FROM {$ot} o
						INNER JOIN {$it} i ON i.order_id = o.id
						WHERE o.service_date BETWEEN %s AND %s AND o.ended_at IS NOT NULL AND i.issued_at IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$from,
						$to
					)
				)
			),
			'فاکتور←پرداخت' => self::durations(
				$wpdb->get_col(
					$wpdb->prepare(
						"SELECT TIMESTAMPDIFF(MINUTE, issued_at, paid_at) FROM {$it}
						WHERE status = 'paid' AND paid_at IS NOT NULL AND issued_at IS NOT NULL
						AND DATE(paid_at) BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$from,
						$to
					)
				)
			),
		);

		$rows   = array();
		$series = array();
		$total  = 0;
		foreach ( $metrics as $lab => $stats ) {
			$rows[] = array( $lab, $stats['n'], $stats['median'], $stats['p90'] );
			$series[] = array( 'label' => $lab, 'value' => (int) $stats['median'] );
			$total += (int) $stats['median'];
		}
		return array(
			'columns' => array( 'بازه‌ی زمانی', 'نمونه', 'میانه (دقیقه)', '۹۰٪ (دقیقه)' ),
			'rows'    => $rows,
			'series'  => $series,
			'total'   => $total,
		);
	}

	/**
	 * @param array<int,mixed>|null $cols Raw duration minutes.
	 * @return array{n:int,median:int,p90:int}
	 */
	private static function durations( $cols ): array {
		$vals = array();
		if ( is_array( $cols ) ) {
			foreach ( $cols as $v ) {
				if ( null === $v || '' === $v ) {
					continue;
				}
				$n = (int) $v;
				if ( $n >= 0 ) {
					$vals[] = $n;
				}
			}
		}
		sort( $vals );
		$n = count( $vals );
		if ( 0 === $n ) {
			return array( 'n' => 0, 'median' => 0, 'p90' => 0 );
		}
		$mid = (int) floor( ( $n - 1 ) / 2 );
		if ( 0 === $n % 2 ) {
			$median = (int) round( ( $vals[ $mid ] + $vals[ $mid + 1 ] ) / 2 );
		} else {
			$median = $vals[ $mid ];
		}
		$p90_i = (int) min( $n - 1, (int) floor( 0.9 * ( $n - 1 ) ) );
		return array(
			'n'      => $n,
			'median' => $median,
			'p90'    => $vals[ $p90_i ],
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function build_coverage(): array {
		if ( ! class_exists( 'MNS_Admin_Coverage', true ) ) {
			return array(
				'columns' => array( 'سلول', 'عرضه', 'تقاضا' ),
				'rows'    => array(),
				'series'  => array(),
				'total'   => 0,
			);
		}
		$mtx = MNS_Admin_Coverage::matrix(
			array(
				'province' => 'THR',
				'city_id'  => 0,
			)
		);
		$cells = is_array( $mtx['cells'] ?? null ) ? $mtx['cells'] : array();
		$supply = 0;
		$demand = 0;
		$deficit = 0;
		$ok = 0;
		$districts = array(); // district number => whether any nurse is free there in any day and slot.
		foreach ( $cells as $key => $cell ) {
			if ( ! is_array( $cell ) ) {
				continue;
			}
			$s = (int) ( $cell['free'] ?? $cell['supply'] ?? 0 );
			$d = (int) ( $cell['orders'] ?? $cell['demand'] ?? 0 );
			$supply += $s;
			$demand += $d;
			$district = (int) $key; // the key is «district|date|slot».
			if ( $district > 0 ) {
				$districts[ $district ] = ! empty( $districts[ $district ] ) || $s > 0;
			}
			// Only places that have orders can be short: more orders than nurses.
			if ( $d > $s ) {
				++$deficit;
			} elseif ( $d > 0 ) {
				++$ok;
			}
		}
		$empty = array_keys( array_filter( $districts, static function ( bool $covered ): bool {
			return ! $covered;
		} ) );
		sort( $empty );
		$rows = array(
			array( 'جمع ظرفیت آزاد (سلول‌ها)', $supply ),
			array( 'جمع تقاضا/سفارش (سلول‌ها)', $demand ),
			array( 'موقعیت‌های کمبود (سفارش بیش از پرستار)', $deficit ),
			array( 'موقعیت‌های سفارش‌دار با پرستار کافی', $ok ),
			array( 'منطقه‌های بدون پرستار', count( $empty ) ),
		);
		$series = array(
			array( 'label' => 'ظرفیت', 'value' => $supply ),
			array( 'label' => 'تقاضا', 'value' => $demand ),
		);
		return array(
			'columns'         => array( 'شاخص', 'مقدار' ),
			'rows'            => $rows,
			'series'          => $series,
			'total'           => $supply + $demand,
			'empty_districts' => $empty,
		);
	}

	/**
	 * @param array<string,string> $range Range.
	 * @return array<string,mixed>
	 */
	private static function build_nurses_perf( array $range ): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$it = MNS_DB::table( 'invoices' );
		$sv = MNS_DB::table( 'surveys' );
		$from = $range['from'];
		$to   = $range['to'];

		$done = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT nurse_user_id AS uid, COUNT(*) AS services
				FROM {$ot}
				WHERE service_date BETWEEN %s AND %s
				AND nurse_user_id IS NOT NULL AND nurse_user_id > 0
				AND status IN ('service_ended','needs_review','completed','paid','invoiced')
				GROUP BY nurse_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			),
			ARRAY_A
		);
		$cancel = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT nurse_user_id AS uid, COUNT(*) AS c
				FROM {$ot}
				WHERE service_date BETWEEN %s AND %s AND status = 'cancelled'
				AND nurse_user_id IS NOT NULL AND nurse_user_id > 0
				GROUP BY nurse_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			),
			ARRAY_A
		);
		$rev = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT nurse_user_id AS uid, COALESCE(SUM(nurse_share),0) AS share
				FROM {$it}
				WHERE status = 'paid' AND DATE(paid_at) BETWEEN %s AND %s
				AND nurse_user_id IS NOT NULL AND nurse_user_id > 0
				GROUP BY nurse_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			),
			ARRAY_A
		);
		$ratings = array();
		$rrows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT nurse_user_id AS uid, scores FROM {$sv}
				WHERE status = 'submitted' AND scores IS NOT NULL
				AND nurse_user_id IS NOT NULL AND nurse_user_id > 0
				AND DATE(COALESCE(submitted_at, created_at)) BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			),
			ARRAY_A
		);
		$sum_r = array();
		$cnt_r = array();
		if ( is_array( $rrows ) ) {
			foreach ( $rrows as $rr ) {
				$uid = (int) ( $rr['uid'] ?? 0 );
				$sc  = json_decode( (string) ( $rr['scores'] ?? '' ), true );
				if ( $uid <= 0 || ! is_array( $sc ) ) {
					continue;
				}
				$vals = array();
				if ( ! isset( $sc['orderly'] ) && isset( $sc['order'] ) ) {
					$sc['orderly'] = $sc['order'];
				}
				foreach ( array( 'science', 'ethics', 'orderly' ) as $k ) {
					if ( isset( $sc[ $k ] ) ) {
						$vals[] = (float) $sc[ $k ];
					}
				}
				if ( ! $vals ) {
					continue;
				}
				if ( ! isset( $sum_r[ $uid ] ) ) {
					$sum_r[ $uid ] = 0.0;
					$cnt_r[ $uid ] = 0;
				}
				$sum_r[ $uid ] += array_sum( $vals ) / count( $vals );
				$cnt_r[ $uid ]++;
			}
		}
		foreach ( $cnt_r as $uid => $c ) {
			if ( $c > 0 ) {
				$ratings[ $uid ] = round( $sum_r[ $uid ] / $c, 1 );
			}
		}

		$by = array();
		foreach ( (array) $done as $r ) {
			$uid = (int) ( $r['uid'] ?? 0 );
			if ( $uid <= 0 ) {
				continue;
			}
			$by[ $uid ] = array(
				'uid'      => $uid,
				'services' => (int) ( $r['services'] ?? 0 ),
				'cancel'   => 0,
				'share'    => 0,
				'rating'   => $ratings[ $uid ] ?? null,
			);
		}
		foreach ( (array) $cancel as $r ) {
			$uid = (int) ( $r['uid'] ?? 0 );
			if ( $uid <= 0 ) {
				continue;
			}
			if ( ! isset( $by[ $uid ] ) ) {
				$by[ $uid ] = array(
					'uid'      => $uid,
					'services' => 0,
					'cancel'   => 0,
					'share'    => 0,
					'rating'   => $ratings[ $uid ] ?? null,
				);
			}
			$by[ $uid ]['cancel'] = (int) ( $r['c'] ?? 0 );
		}
		foreach ( (array) $rev as $r ) {
			$uid = (int) ( $r['uid'] ?? 0 );
			if ( $uid <= 0 ) {
				continue;
			}
			if ( ! isset( $by[ $uid ] ) ) {
				$by[ $uid ] = array(
					'uid'      => $uid,
					'services' => 0,
					'cancel'   => 0,
					'share'    => 0,
					'rating'   => $ratings[ $uid ] ?? null,
				);
			}
			$by[ $uid ]['share'] = (int) ( $r['share'] ?? 0 );
		}

		usort(
			$by,
			static function ( $a, $b ) {
				return ( (int) $b['services'] ) <=> ( (int) $a['services'] );
			}
		);
		$by = array_slice( array_values( $by ), 0, 30 );

		$rows   = array();
		$series = array();
		$total  = 0;
		foreach ( $by as $r ) {
			$name = class_exists( 'MNS_Admin_Ui', true )
				? MNS_Admin_Ui::nurse_display_name( (int) $r['uid'] )
				: ( '#' . (int) $r['uid'] );
			$rating = null !== $r['rating'] ? (string) $r['rating'] : '—';
			$rows[] = array( $name, (int) $r['services'], $rating, (int) $r['cancel'], (int) $r['share'] );
			$series[] = array( 'label' => mb_substr( $name, 0, 8 ), 'value' => (int) $r['services'] );
			$total += (int) $r['services'];
		}
		return array(
			'columns' => array( 'پرستار', 'خدمت', 'امتیاز', 'لغو', 'درآمد سهم' ),
			'rows'    => $rows,
			'series'  => $series,
			'total'   => $total,
		);
	}

	/**
	 * @param array<string,string> $range Range.
	 * @return array<string,mixed>
	 */
	private static function build_services( array $range ): array {
		global $wpdb;
		$it  = MNS_DB::table( 'invoices' );
		$oi  = MNS_DB::table( 'order_items' );
		$sv  = MNS_DB::table( 'services' );
		$from = $range['from'];
		$to   = $range['to'];

		$rows_raw = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(s.category_label, s.category, '—') AS cat,
					COALESCE(s.name, CONCAT('#', oi.service_id)) AS svc,
					COUNT(DISTINCT i.id) AS n,
					COALESCE(SUM(i.amount),0) AS revenue,
					COALESCE(AVG(i.amount),0) AS avg_amt
				FROM {$it} i
				INNER JOIN {$oi} oi ON oi.order_id = i.order_id AND oi.is_extra = 0
				LEFT JOIN {$sv} s ON s.id = oi.service_id
				WHERE i.status = 'paid' AND DATE(i.paid_at) BETWEEN %s AND %s
				GROUP BY cat, svc
				ORDER BY revenue DESC
				LIMIT 40", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			),
			ARRAY_A
		);
		$rows_raw = is_array( $rows_raw ) ? $rows_raw : array();
		$sum_rev  = 0;
		foreach ( $rows_raw as $r ) {
			$sum_rev += (int) ( $r['revenue'] ?? 0 );
		}
		$rows   = array();
		$series = array();
		foreach ( $rows_raw as $r ) {
			$rev = (int) ( $r['revenue'] ?? 0 );
			$pct = $sum_rev > 0 ? (int) round( 100 * $rev / $sum_rev ) : 0;
			$lab = (string) ( $r['cat'] ?? '—' ) . ' / ' . (string) ( $r['svc'] ?? '' );
			$rows[] = array( $lab, (int) ( $r['n'] ?? 0 ), $rev, $pct . '٪', (int) round( (float) ( $r['avg_amt'] ?? 0 ) ) );
			$series[] = array( 'label' => mb_substr( (string) ( $r['svc'] ?? '' ), 0, 10 ), 'value' => $rev );
		}
		return array(
			'columns' => array( 'دسته / خدمت', 'تعداد', 'درآمد', 'سهم', 'میانگین' ),
			'rows'    => $rows,
			'series'  => $series,
			'total'   => $sum_rev,
		);
	}

	/**
	 * @param array<string,string> $range Range.
	 * @return array<string,mixed>
	 */
	private static function build_patients( array $range ): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$from = $range['from'];
		$to   = $range['to'];

		$accounts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT account_user_id AS uid, MIN(service_date) AS first_d, COUNT(*) AS c
				FROM {$ot}
				WHERE service_date BETWEEN %s AND %s AND account_user_id IS NOT NULL AND account_user_id > 0
				GROUP BY account_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			),
			ARRAY_A
		);
		$accounts = is_array( $accounts ) ? $accounts : array();
		$uids = array();
		foreach ( $accounts as $a ) {
			$uids[] = (int) ( $a['uid'] ?? 0 );
		}
		$uids = array_values( array_filter( array_unique( $uids ) ) );
		$first_ever = array();
		if ( $uids ) {
			$in = implode( ',', array_map( 'intval', $uids ) );
			$fe = $wpdb->get_results(
				"SELECT account_user_id AS uid, MIN(service_date) AS first_d FROM {$ot}
				WHERE account_user_id IN ({$in}) GROUP BY account_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
			if ( is_array( $fe ) ) {
				foreach ( $fe as $r ) {
					$first_ever[ (int) ( $r['uid'] ?? 0 ) ] = (string) ( $r['first_d'] ?? '' );
				}
			}
		}
		$new = 0;
		$ret = 0;
		$new_orders = 0;
		$ret_orders = 0;
		foreach ( $accounts as $a ) {
			$uid = (int) ( $a['uid'] ?? 0 );
			$c   = (int) ( $a['c'] ?? 0 );
			$fe  = $first_ever[ $uid ] ?? '';
			if ( $fe && $fe >= $from && $fe <= $to ) {
				++$new;
				$new_orders += $c;
			} else {
				++$ret;
				$ret_orders += $c;
			}
		}
		$rows = array(
			array( 'بیمار جدید', $new, $new_orders ),
			array( 'بیمار تکراری', $ret, $ret_orders ),
		);
		$series = array(
			array( 'label' => 'جدید', 'value' => $new ),
			array( 'label' => 'تکراری', 'value' => $ret ),
		);
		return array(
			'columns' => array( 'نوع', 'تعداد بیمار', 'تعداد سفارش' ),
			'rows'    => $rows,
			'series'  => $series,
			'total'   => $new + $ret,
		);
	}

	/**
	 * Bar chart SVG; series values sum should match table total when used for counts/revenue.
	 *
	 * @param array<int,array{label:string,value:int}> $series Series.
	 */
	public static function bars_svg( array $series, string $aria = 'نمودار گزارش' ): string {
		if ( empty( $series ) ) {
			return '';
		}
		if ( class_exists( 'MNS_Admin_Finance_Stats', true ) ) {
			return MNS_Admin_Finance_Stats::revenue_svg( $series );
		}
		return '';
	}
}
