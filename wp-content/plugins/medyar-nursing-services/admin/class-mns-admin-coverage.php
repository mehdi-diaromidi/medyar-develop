<?php
/**
 * Coverage / demand matrix (T-I.4).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Coverage {

	public const CACHE_VER_OPTION = 'mns_cov_cache_ver';

	public static function boot(): void {
		add_action( 'mns_order_transitioned', array( __CLASS__, 'bump_cache' ), 30, 0 );
		add_action( 'mns_nurse_schedule_saved', array( __CLASS__, 'bump_cache' ), 30, 0 );
		add_action( 'mns_nurse_regions_saved', array( __CLASS__, 'bump_cache' ), 30, 0 );
	}

	public static function bump_cache(): void {
		$v = (int) get_option( self::CACHE_VER_OPTION, 1 );
		update_option( self::CACHE_VER_OPTION, $v + 1, false );
	}

	public static function cache_ver(): int {
		return max( 1, (int) get_option( self::CACHE_VER_OPTION, 1 ) );
	}

	/**
	 * Resolve default city for province (Tehran ⇒ real id from locations, not 1).
	 */
	public static function default_city_id( string $prov ): int {
		$prov = strtoupper( $prov );
		if ( class_exists( 'MNS_Locations', true ) ) {
			if ( 'THR' === $prov ) {
				$id = MNS_Locations::city_id( 'THR', 'تهران' );
				if ( $id ) {
					return (int) $id;
				}
			}
			$p = MNS_Locations::province( $prov );
			if ( is_array( $p ) && ! empty( $p['cities'][0]['id'] ) ) {
				return (int) $p['cities'][0]['id'];
			}
		}
		return 0;
	}

	private static function filters_from_request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$prov = isset( $_GET['province'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_GET['province'] ) ) ) : 'THR';
		$city_raw = isset( $_GET['city_id'] ) ? absint( $_GET['city_id'] ) : 0;
		$filters = array(
			'province'    => $prov,
			'city_id'     => $city_raw > 0 ? $city_raw : self::default_city_id( $prov ),
			'gender'      => isset( $_GET['gender'] ) ? sanitize_key( wp_unslash( (string) $_GET['gender'] ) ) : '',
			'category'    => isset( $_GET['category'] ) ? sanitize_key( wp_unslash( (string) $_GET['category'] ) ) : '',
			'district_no' => isset( $_GET['district_no'] ) ? absint( $_GET['district_no'] ) : 0,
			'day'         => isset( $_GET['day'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['day'] ) ) : '',
		);
		// phpcs:enable
		return $filters;
	}

	/** Streams the CSV before any admin HTML (load-* hook). */
	public static function load(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) ) {
			return;
		}
		if ( isset( $_GET['mns_dl'] ) && 'areas' === sanitize_key( (string) $_GET['mns_dl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'mns_export_areas' );
			MNS_Admin_Nurse_Areas::stream_csv();
		}
		if ( isset( $_GET['mns_dl'] ) && 'coverage' === sanitize_key( (string) $_GET['mns_dl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'mns_export_coverage' );
			self::stream_csv( self::filters_from_request() );
			exit;
		}
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'medyar-nursing-services' ) );
		}
		if ( ! MNS_Migrations::tables_ready() ) {
			MNS_Admin_Ui::header( 'پوشش و تقاضا' );
			echo '<div class="notice notice-warning"><p>ابتدا migration دیتابیس را اجرا کنید (schema v6 برای demand_misses).</p></div>';
			MNS_Admin_Ui::footer();
			return;
		}

		$tabs = array(
			'capacity'                 => 'ظرفیت و تقاضا',
			MNS_Admin_Nurse_Areas::TAB => 'پرستاران هر منطقه',
		);
		$tab  = MNS_Admin_Ui::current_tab( $tabs );
		if ( MNS_Admin_Nurse_Areas::TAB === $tab ) {
			self::page_start( $tabs, $tab );
			MNS_Admin_Nurse_Areas::render();
			MNS_Admin_Ui::footer();
			return;
		}

		$filters = self::filters_from_request();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['mns_cov_refresh'] ) ) {
			self::bump_cache();
		}
		// phpcs:enable

		$pack = self::matrix( $filters );
		$days = $pack['days'] ?? array();
		$day  = $filters['day'];
		if ( ! $day || ! in_array( $day, $days, true ) ) {
			$day = $days[0] ?? gmdate( 'Y-m-d' );
		}

		self::page_start( $tabs, $tab );

		echo '<form method="get" class="mns-filters" id="mns-cov-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_COVERAGE ) . '" />';
		echo '<input type="hidden" name="city_id" value="' . esc_attr( (string) (int) $filters['city_id'] ) . '" />';
		$provs = array( 'THR' => 'تهران' );
		if ( class_exists( 'MNS_Locations', true ) ) {
			foreach ( MNS_Locations::provinces() as $p ) {
				$provs[ (string) $p['code'] ] = (string) $p['name'];
			}
		}
		MNS_Admin_Ui::keyed_select( 'province', $provs, (string) $filters['province'], 'mns-autosubmit' );
		echo ' ';
		$day_opts = array();
		foreach ( $days as $d ) {
			$day_opts[ $d ] = MNS_Admin_Ui::service_day( $d );
		}
		MNS_Admin_Ui::keyed_select( 'day', $day_opts, $day, 'mns-autosubmit' );
		echo ' ';
		MNS_Admin_Ui::keyed_select(
			'gender',
			array(
				''       => 'همه جنسیت‌ها',
				'male'   => 'مرد',
				'female' => 'زن',
			),
			(string) $filters['gender'],
			'mns-autosubmit'
		);
		echo ' ';
		$cats = array( '' => 'همه دسته‌ها' );
		if ( class_exists( 'MNS_Services', true ) ) {
			foreach ( MNS_Services::categories() as $c ) {
				$cats[ (string) $c['slug'] ] = (string) $c['label'];
			}
		}
		MNS_Admin_Ui::keyed_select( 'category', $cats, (string) $filters['category'], 'mns-autosubmit' );
		submit_button( 'اعمال', '', 'filter_action', false );
		$export = wp_nonce_url(
			add_query_arg(
				array_merge(
					array(
						'page'       => MNS_Admin_Menu::SLUG_COVERAGE,
						'mns_dl' => 'coverage',
					),
					$filters
				),
				admin_url( 'admin.php' )
			),
			'mns_export_coverage'
		);
		echo ' <a class="button" href="' . esc_url( $export ) . '">خروجی CSV (۷ روز)</a>';
		$refresh = MNS_Admin_Ui::url(
			MNS_Admin_Menu::SLUG_COVERAGE,
			array_merge(
				$filters,
				array(
					'day'             => $day,
					'mns_cov_refresh' => 1,
				)
			)
		);
		echo ' <a class="button" href="' . esc_url( $refresh ) . '">تازه‌سازی</a>';
		echo '</form>';

		$slots = $pack['slots'] ?? array();
		$cells = $pack['cells'] ?? array();
		$districts = $pack['districts'] ?? array();

		echo '<p class="mns-cov-legend">';
		echo '<span>هر خانه: <strong>پرستار آزاد</strong> / سفارش</span>';
		echo '<span><i class="mns-cov-swatch mns-cov-green" aria-hidden="true"></i>ظرفیت کافی</span>';
		echo '<span><i class="mns-cov-swatch mns-cov-yellow" aria-hidden="true"></i>ظرفیت کم</span>';
		echo '<span><i class="mns-cov-swatch mns-cov-red" aria-hidden="true"></i>بدون پرستار یا سفارش بیش از ظرفیت</span>';
		echo '</p>';
		echo '<div class="mns-cov-scroll"><table class="widefat striped mns-cov-matrix"><thead><tr><th>منطقه</th>';
		foreach ( $slots as $sl ) {
			echo '<th>' . esc_html( MNS_Admin_Ui::slot_label( (string) $sl ) ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $districts as $dno ) {
			echo '<tr><th scope="row">' . esc_html( MNS_Admin_Ui::area_label( (string) $filters['province'], (int) $filters['city_id'], (int) $dno ) ) . '</th>';
			foreach ( $slots as $sl ) {
				$key  = $dno . '|' . $day . '|' . $sl;
				$cell = $cells[ $key ] ?? array( 'free' => 0, 'orders' => 0, 'color' => 'red' );
				$free = (int) ( $cell['free'] ?? 0 );
				$ords = (int) ( $cell['orders'] ?? 0 );
				$color = (string) ( $cell['color'] ?? 'red' );
				printf(
					'<td class="mns-cov-%1$s" title="آزاد: %2$s · سفارش: %3$s"><bdi><span class="mns-cov-n">%2$s</span> / <span class="mns-cov-o">%3$s</span></bdi></td>',
					esc_attr( $color ),
					esc_html( MNS_Admin_Ui::fa_n( $free ) ),
					esc_html( MNS_Admin_Ui::fa_n( $ords ) )
				);
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';

		echo '<div class="postbox mns-box mns-box--spaced"><div class="postbox-header"><h2>مناطق قرمز ۳۰ روز اخیر</h2></div><div class="inside">';
		$misses = class_exists( 'MNS_Demand_Misses', true ) ? MNS_Demand_Misses::top_districts( 30, 40 ) : array();
		if ( empty( $misses ) ) {
			echo '<p class="mns-muted">هنوز شمارنده‌ای ثبت نشده (پس از migration v6 و درخواست‌های قرمز پر می‌شود).</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>منطقه</th><th>دفعات</th><th>آخرین</th></tr></thead><tbody>';
			foreach ( $misses as $m ) {
				echo '<tr><td>' . esc_html( MNS_Admin_Ui::area_label( (string) ( $m['province_code'] ?? '' ), (int) ( $m['city_id'] ?? 0 ), (int) ( $m['district_no'] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $m['hits'] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $m['last_at'] ?? '' ), true ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div></div>';
		MNS_Admin_Ui::footer();
	}

	/** Page title; the tab row comes from the nurses group (MNS_Admin_Menu::group_header). */
	private static function page_start( array $tabs, string $tab ): void {
		MNS_Admin_Ui::header(
			'پوشش و تقاضا',
			array( array( 'label' => 'پرستاران', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES ) ) )
		);
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 * @return array<string,mixed>
	 */
	public static function matrix( array $filters ): array {
		$prov = (string) ( $filters['province'] ?? 'THR' );
		$city = (int) ( $filters['city_id'] ?? 0 );
		if ( $city <= 0 ) {
			$city = self::default_city_id( $prov );
		}
		$cache_key = 'mns_cov_mtx_v' . self::cache_ver() . '_' . md5(
			(string) wp_json_encode(
				array(
					'province' => $prov,
					'city_id'  => $city,
					'gender'   => $filters['gender'] ?? '',
					'category' => $filters['category'] ?? '',
					'district' => $filters['district_no'] ?? 0,
				)
			)
		);
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) && ! empty( $cached['cells'] ) ) {
			return $cached;
		}
		$gender   = (string) ( $filters['gender'] ?? '' );
		$category = (string) ( $filters['category'] ?? '' );

		$slot_defs = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slot_defs ) ) {
			$slot_defs = class_exists( 'MNS_Settings', true ) ? MNS_Settings::default_slots() : array();
		}
		$slots = array();
		foreach ( $slot_defs as $sl ) {
			if ( ! is_array( $sl ) || empty( $sl['id'] ) || ! empty( $sl['closed'] ) ) {
				continue;
			}
			$slots[] = (string) $sl['id'];
		}

		$days = array();
		try {
			$tz    = new DateTimeZone( MNS_Time::TZ );
			$today = MNS_Time::dt( 'today', $tz );
			for ( $i = 0; $i < 7; $i++ ) {
				$days[] = $today->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
			}
		} catch ( \Exception $e ) {
			$days = array( gmdate( 'Y-m-d' ) );
		}

		$districts = array();
		if ( 'THR' === $prov ) {
			for ( $d = 1; $d <= 22; $d++ ) {
				$districts[] = $d;
			}
		} else {
			$districts[] = 0;
		}
		if ( ! empty( $filters['district_no'] ) ) {
			$districts = array( (int) $filters['district_no'] );
		}

		global $wpdb;
		$nt = MNS_DB::table( 'nurses' );
		$nr = MNS_DB::table( 'nurse_regions' );
		$ot = MNS_DB::table( 'orders' );
		$nw = MNS_DB::table( 'nurse_week' );
		$nd = MNS_DB::table( 'nurse_day_slots' );

		$nurse_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT n.user_id, n.gender, r.district_no
				FROM {$nt} n
				INNER JOIN {$nr} r ON r.nurse_id = n.user_id
				WHERE n.status = 'approved' AND n.accepting = 1
				AND r.province_code = %s AND r.city_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$prov,
				$city
			),
			ARRAY_A
		);

		$by_dist = array();
		$all_uids = array();
		if ( is_array( $nurse_rows ) ) {
			foreach ( $nurse_rows as $nrw ) {
				$uid = (int) ( $nrw['user_id'] ?? 0 );
				if ( $uid <= 0 ) {
					continue;
				}
				$g = (string) ( $nrw['gender'] ?? '' );
				if ( $gender && $g && $gender !== $g ) {
					continue;
				}
				$all_uids[ $uid ] = true;
				$dno = (int) ( $nrw['district_no'] ?? 0 );
				if ( 0 === $dno ) {
					foreach ( $districts as $d ) {
						$by_dist[ $d ][ $uid ] = true;
					}
				} elseif ( in_array( $dno, $districts, true ) ) {
					$by_dist[ $dno ][ $uid ] = true;
				}
			}
		}
		$uid_list = array_keys( $all_uids );

		// Category filter via nurse_services.
		$service_ids = array();
		if ( $category && class_exists( 'MNS_Services', true ) ) {
			foreach ( MNS_Services::list_active() as $svc ) {
				if ( (string) ( $svc['category'] ?? '' ) === $category ) {
					$service_ids[] = (int) $svc['id'];
				}
			}
		}
		$limited_map = array(); // nurse_id => list of service_ids (empty key = default-all)
		if ( $uid_list && $service_ids ) {
			$in = implode( ',', array_map( 'intval', $uid_list ) );
			$ns = MNS_DB::table( 'nurse_services' );
			$srows = $wpdb->get_results( "SELECT nurse_id, service_id FROM {$ns} WHERE nurse_id IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $srows ) ) {
				foreach ( $srows as $sr ) {
					$limited_map[ (int) $sr['nurse_id'] ][] = (int) $sr['service_id'];
				}
			}
			foreach ( $uid_list as $uid ) {
				if ( ! isset( $limited_map[ $uid ] ) ) {
					continue; // default all — keep
				}
				$ok = false;
				foreach ( $limited_map[ $uid ] as $sid ) {
					if ( in_array( $sid, $service_ids, true ) ) {
						$ok = true;
						break;
					}
				}
				if ( ! $ok ) {
					unset( $all_uids[ $uid ] );
					foreach ( $by_dist as $d => $set ) {
						unset( $by_dist[ $d ][ $uid ] );
					}
				}
			}
			$uid_list = array_keys( $all_uids );
		}

		// Batch week + per-slot day overrides (same rules as MNS_Nurse_Schedule::effective).
		$week = array(); // uid => dow => [slot_ids]
		$day_slot = array(); // "uid|day|slot" => bool available
		if ( $uid_list ) {
			$in = implode( ',', array_map( 'intval', $uid_list ) );
			$wrows = $wpdb->get_results( "SELECT nurse_id, weekday, slot_id FROM {$nw} WHERE nurse_id IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $wrows ) ) {
				foreach ( $wrows as $wr ) {
					$week[ (int) $wr['nurse_id'] ][ (int) $wr['weekday'] ][] = (string) $wr['slot_id'];
				}
			}
			$day_from = $days[0];
			$day_to   = $days[ count( $days ) - 1 ];
			$drows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT nurse_id, day, slot_id, available FROM {$nd} WHERE nurse_id IN ({$in}) AND day BETWEEN %s AND %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$day_from,
					$day_to
				),
				ARRAY_A
			);
			if ( is_array( $drows ) ) {
				foreach ( $drows as $dr ) {
					$key = (int) $dr['nurse_id'] . '|' . (string) $dr['day'] . '|' . (string) $dr['slot_id'];
					$day_slot[ $key ] = ! empty( $dr['available'] );
				}
			}
		}

		$day_from = $days[0] ?? gmdate( 'Y-m-d' );
		$day_to   = $days[ count( $days ) - 1 ] ?? $day_from;
		$order_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT district_no, service_date, slot_id, COUNT(*) AS c FROM {$ot}
				WHERE province_code = %s AND city_id = %d
				AND service_date BETWEEN %s AND %s
				AND status NOT IN ('cancelled')
				GROUP BY district_no, service_date, slot_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$prov,
				$city,
				$day_from,
				$day_to
			),
			ARRAY_A
		);
		$orders_map = array();
		if ( is_array( $order_rows ) ) {
			foreach ( $order_rows as $or ) {
				$k = (int) ( $or['district_no'] ?? 0 ) . '|' . (string) ( $or['service_date'] ?? '' ) . '|' . (string) ( $or['slot_id'] ?? '' );
				$orders_map[ $k ] = (int) ( $or['c'] ?? 0 );
			}
		}

		$cells = array();
		foreach ( $districts as $dno ) {
			$candidates = array_keys( $by_dist[ $dno ] ?? array() );
			foreach ( $days as $day ) {
				$dow = class_exists( 'MNS_Time', true ) ? MNS_Time::weekday_tehran( $day ) : (int) gmdate( 'N', strtotime( $day ) );
				foreach ( $slots as $sl ) {
					$free = 0;
					foreach ( $candidates as $uid ) {
						$dk = $uid . '|' . $day . '|' . $sl;
						if ( array_key_exists( $dk, $day_slot ) ) {
							if ( ! $day_slot[ $dk ] ) {
								continue;
							}
						} else {
							$base = $week[ $uid ][ $dow ] ?? array();
							if ( ! in_array( $sl, $base, true ) ) {
								continue;
							}
						}
						$free++;
					}
					$key   = $dno . '|' . $day . '|' . $sl;
					$ords  = (int) ( $orders_map[ $key ] ?? 0 );
					$color = 'green';
					if ( 0 === $free || $ords > $free ) {
						$color = 'red';
					} elseif ( $free < 2 || ( $ords > 0 && $free <= $ords + 1 ) ) {
						$color = 'yellow';
					}
					$cells[ $key ] = array(
						'free'   => $free,
						'orders' => $ords,
						'color'  => $color,
					);
				}
			}
		}

		$pack = array(
			'slots'     => $slots,
			'days'      => $days,
			'districts' => $districts,
			'cells'     => $cells,
			'built_at'  => time(),
		);
		set_transient( $cache_key, $pack, 5 * MINUTE_IN_SECONDS );
		return $pack;
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 */
	private static function stream_csv( array $filters ): void {
		$pack = self::matrix( $filters );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mns-coverage.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'منطقه', 'تاریخ', 'بازه', 'پرستار آزاد', 'سفارش', 'رنگ' ) );
		foreach ( (array) ( $pack['districts'] ?? array() ) as $dno ) {
			foreach ( (array) ( $pack['days'] ?? array() ) as $day ) {
				foreach ( (array) ( $pack['slots'] ?? array() ) as $sl ) {
					$key  = $dno . '|' . $day . '|' . $sl;
					$cell = $pack['cells'][ $key ] ?? array();
					$slot_lab = class_exists( 'MNS_Admin_Ui', true ) && method_exists( 'MNS_Admin_Ui', 'slot_label' )
						? MNS_Admin_Ui::slot_label( (string) $sl )
						: (string) $sl;
					fputcsv(
						$out,
						array(
							MNS_Admin_Ui::area_label( (string) ( $filters['province'] ?? '' ), (int) ( $filters['city_id'] ?? 0 ), (int) $dno ),
							$day,
							$slot_lab,
							(int) ( $cell['free'] ?? 0 ),
							(int) ( $cell['orders'] ?? 0 ),
							(string) ( $cell['color'] ?? '' ),
						)
					);
				}
			}
		}
		fclose( $out );
		exit;
	}
}
