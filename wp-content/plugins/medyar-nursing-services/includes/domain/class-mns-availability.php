<?php
/**
 * A-13 availability check (R-A13-1..3 / T-0.5) + step-1 diagnose reasons.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Availability {

	public const DIAG_CACHE_PREFIX = 'mns_avail_diag_v1_';
	public const DIAG_CACHE_TTL    = 45;

	/**
	 * Reason codes returned to the patient wizard.
	 */
	public const REASON_GEO      = 'geo';
	public const REASON_GENDER   = 'gender';
	public const REASON_SCHEDULE = 'schedule';
	public const REASON_CAPACITY = 'capacity';

	/**
	 * Check availability for a booking scope.
	 *
	 * @param array<string,mixed> $scope Same keys as MNS_Eligibility::nurses_for.
	 * @return array{state:string,message:string,reasons?:array<int,array{code:string,message:string}>,alt?:array<int,array<string,string>>}
	 */
	public static function check( array $scope ): array {
		$service_ids = MNS_Eligibility::resolve_service_ids( $scope );
		foreach ( $service_ids as $sid ) {
			$svc = MNS_Services::get( $sid );
			if ( $svc && ! empty( $svc['manual_assign'] ) ) {
				return array(
					'state'   => 'manual',
					'message' => 'برای این خدمت همکاران ما برای هماهنگی با شما تماس می‌گیرند.',
					'reasons' => array(),
				);
			}
		}

		$mode = (string) MNS_Settings::get( 'assignment_mode' );

		// Fast path: coverage index says green for probe-compatible services.
		$snap_state = self::snapshot_fast_state( $scope );
		if ( 'green' === $snap_state && 'manual' !== $mode ) {
			return array(
				'state'   => 'green',
				'message' => 'پرستار برای این زمان موجود است.',
				'reasons' => array(),
			);
		}

		// Diagnose geo/gender first — cheap index/SQL; avoid horizon scans when coverage is impossible.
		$diag    = self::diagnose( $scope );
		$reasons = isset( $diag['reasons'] ) && is_array( $diag['reasons'] ) ? $diag['reasons'] : array();
		$primary = isset( $diag['message'] ) ? (string) $diag['message'] : '';
		$codes   = array();
		foreach ( $reasons as $r ) {
			if ( is_array( $r ) && ! empty( $r['code'] ) ) {
				$codes[] = (string) $r['code'];
			}
		}
		if ( in_array( self::REASON_GEO, $codes, true ) || in_array( self::REASON_GENDER, $codes, true ) ) {
			self::record_miss( $scope );
			return array(
				'state'   => 'red',
				'message' => $primary !== '' ? $primary : 'برای این منطقه یا جنسیت پرستار نداریم. با پشتیبانی تماس بگیرید.',
				'reasons' => $reasons,
			);
		}

		$eligible = MNS_Eligibility::nurses_for( $scope );
		$count    = count( $eligible );

		// R-A13-2: in manual mode, subtract unassigned submitted matching same scope.
		if ( 'manual' === $mode && $count > 0 ) {
			$free = $count - MNS_Eligibility::unassigned_matching_count( $scope );
			if ( $free <= 0 ) {
				$count = 0;
			}
		}

		if ( $count > 0 ) {
			return array(
				'state'   => 'green',
				'message' => 'پرستار برای این زمان موجود است.',
				'reasons' => array(),
			);
		}

		// Re-diagnose schedule/capacity after empty eligibility (may already be cached).
		if ( empty( $reasons ) ) {
			$diag    = self::diagnose( $scope );
			$reasons = isset( $diag['reasons'] ) && is_array( $diag['reasons'] ) ? $diag['reasons'] : array();
			$primary = isset( $diag['message'] ) ? (string) $diag['message'] : '';
		}

		$alts = self::alternatives( $scope );
		if ( ! empty( $alts ) ) {
			return array(
				'state'   => 'yellow',
				'message' => $primary !== '' ? $primary : 'در این بازه پرستار نیست؛ زمان‌های نزدیک را ببینید.',
				'reasons' => $reasons,
				'alt'     => $alts,
			);
		}

		// Red: no nurse for region+gender+service across horizon.
		if ( self::any_in_horizon( $scope ) ) {
			return array(
				'state'   => 'yellow',
				'message' => $primary !== '' ? $primary : 'در این بازه پرستار نیست؛ زمان دیگری را انتخاب کنید.',
				'reasons' => $reasons,
				'alt'     => array(),
			);
		}

		$red_msg = $primary !== '' ? $primary : 'برای این منطقه یا جنسیت پرستار نداریم. با پشتیبانی تماس بگیرید.';
		self::record_miss( $scope );
		return array(
			'state'   => 'red',
			'message' => $red_msg,
			'reasons' => $reasons,
		);
	}

	/** The development copy of the site (host «develop.…»). Define MNS_DEBUG_REFUSALS as false to stay silent there. */
	private static function on_test_site(): bool {
		if ( defined( 'MNS_DEBUG_REFUSALS' ) && ! MNS_DEBUG_REFUSALS ) {
			return false;
		}
		return function_exists( 'home_url' ) && 0 === strpos( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'develop.' );
	}

	/**
	 * The «this time cannot be booked» error. Everyone gets the reason and nearby free times. `error.data.debug`
	 * (the exact cause, rule by rule) goes to admins, and on the development site to any tester — without nurse names.
	 *
	 * @param array<string,mixed> $scope Scope that was checked.
	 * @param array<string,mixed> $check Result of check().
	 */
	public static function refusal( string $message, array $scope, array $check, string $where, string $code = 'ERR_NO_NURSE' ): MNS_Error {
		$data  = array(
			'reasons' => array_values( (array) ( $check['reasons'] ?? array() ) ),
			'alt'     => array_values( (array) ( $check['alt'] ?? array() ) ),
		);
		$admin = class_exists( 'MNS_Dev', true ) && MNS_Dev::enabled();
		if ( $admin || self::on_test_site() ) {
			try {
				$data['debug'] = array( 'where' => $where, 'check' => $check ) + self::explain( $scope );
				if ( ! $admin ) {
					foreach ( (array) $data['debug']['nurses'] as $i => $nurse ) {
						unset( $data['debug']['nurses'][ $i ]['name'] );
					}
				}
			} catch ( \Throwable $e ) {
				$data['debug'] = array( 'where' => $where, 'check' => $check, 'explain_failed' => $e->getMessage() );
			}
		}
		return MNS_Error::conflict( $code, $message, $data );
	}

	/**
	 * Every eligibility rule, nurse by nurse, computed fresh (no cache). For developers only: it names nurses.
	 *
	 * @param array<string,mixed> $scope Same keys as MNS_Eligibility::nurses_for.
	 * @return array<string,mixed>
	 */
	public static function explain( array $scope ): array {
		global $wpdb;

		$ids      = MNS_Eligibility::resolve_service_ids( $scope );
		$province = (string) ( $scope['province_code'] ?? '' );
		$city     = (int) ( $scope['city_id'] ?? 0 );
		$district = (int) ( $scope['district_no'] ?? 0 );
		$date     = (string) ( $scope['service_date'] ?? '' );
		$slot     = (string) ( $scope['slot_id'] ?? '' );
		$gender   = (string) ( $scope['gender_pref'] ?? '' );
		$mode     = (string) MNS_Settings::get( 'assignment_mode' );
		$cap      = max( 1, (int) MNS_Settings::get( 'slot_capacity' ) );

		$causes   = array();
		$services = array();
		$rows     = array();
		foreach ( $ids as $sid ) {
			$svc        = MNS_Services::get( $sid );
			$services[] = $svc
				? array( 'id' => $sid, 'name' => (string) $svc['name'], 'active' => ! empty( $svc['active'] ), 'manual_assign' => ! empty( $svc['manual_assign'] ), 'needs_explicit_nurse' => ! empty( $svc['needs_explicit_nurse'] ) )
				: array( 'id' => $sid, 'missing' => true );
			if ( ! $svc || empty( $svc['active'] ) ) {
				$causes[] = sprintf( 'خدمت %d وجود ندارد یا غیرفعال است.', $sid );
			} else {
				$rows[] = $svc;
			}
		}
		if ( ! $ids || '' === $province || '' === $date || '' === $slot || '' === $gender ) {
			$causes[] = 'یکی از ورودی‌ها خالی است (خدمت، استان، تاریخ، بازه یا جنسیت).';
		}
		if ( '' !== $slot && MNS_Time::slot_closed( $slot ) ) {
			$causes[] = sprintf( 'بازهٔ %s در تنظیمات بسته است.', $slot );
		}

		$nurses = $wpdb->get_results( 'SELECT user_id, status, accepting, gender FROM ' . MNS_DB::table( 'nurses' ) . ' ORDER BY user_id ASC LIMIT 300', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$list   = array();
		$funnel = array( 'all' => 0, 'approved' => 0, 'accepting' => 0, 'gender' => 0, 'region' => 0, 'services' => 0, 'schedule' => 0, 'capacity' => 0 );
		foreach ( (array) $nurses as $n ) {
			$uid  = (int) $n['user_id'];
			$user = get_userdata( $uid );
			$covers = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM ' . MNS_DB::table( 'nurse_regions' ) . ' WHERE nurse_id = %d AND province_code = %s AND ( city_id = 0 OR city_id = %d ) AND ( district_no = 0 OR district_no = %d )', // phpcs:ignore WordPress.DB.PreparedSQL
					$uid,
					$province,
					$city,
					$district
				)
			);
			$busy  = MNS_Eligibility::active_slot_count( $uid, $date, $slot );
			// Same order as nurses_for(); each rule is «why not» when it fails.
			$rules = array(
				'approved'  => array( 'approved' === (string) $n['status'] && $user, 'وضعیت پرستار «' . $n['status'] . '» است' . ( $user ? '' : ' و حساب کاربری ندارد' ) ),
				'accepting' => array( 1 === (int) $n['accepting'], 'پذیرش سفارش خاموش است' ),
				'gender'    => array( (string) $n['gender'] === $gender, 'جنسیت «' . $n['gender'] . '» است' ),
				'region'    => array( $covers > 0, 'این استان/شهر/منطقه در مناطق پرستار نیست' ),
				'services'  => array( $user && $rows && MNS_Eligibility::nurse_covers_services( $uid, $rows ), 'همهٔ خدمات سفارش را پوشش نمی‌دهد' ),
				'schedule'  => array( '' !== $date && '' !== $slot && MNS_Nurse_Schedule::effective( $uid, $date, $slot ), 'در این روز و بازه در برنامه‌اش نیست' ),
				'capacity'  => array( $busy < $cap, sprintf( 'ظرفیت بازه پر است (%d از %d سفارش فعال)', $busy, $cap ) ),
			);
			++$funnel['all'];
			$passing = true;
			$why     = array();
			foreach ( $rules as $key => $rule ) {
				if ( ! $rule[0] ) {
					$passing = false;
					$why[]   = $rule[1];
				}
				if ( $passing ) {
					++$funnel[ $key ];
				}
			}
			$list[] = array( 'user_id' => $uid, 'name' => $user ? (string) $user->display_name : '', 'ok' => ! $why, 'why_not' => $why );
		}
		// The nurses who failed the fewest rules come first: usually the ones you expected to match.
		usort( $list, static function ( array $a, array $b ): int { return count( $a['why_not'] ) <=> count( $b['why_not'] ); } );

		$eligible = count( MNS_Eligibility::nurses_for( $scope ) );
		$backlog  = 'manual' === $mode ? MNS_Eligibility::unassigned_matching_count( $scope ) : 0;
		$labels   = array(
			'all'       => 'هیچ پرستاری ثبت نشده است.',
			'approved'  => 'هیچ پرستار تأییدشده‌ای نیست.',
			'accepting' => 'هیچ پرستار تأییدشده‌ای پذیرش سفارش را روشن ندارد.',
			'gender'    => 'پرستارِ آمادهٔ پذیرش با این جنسیت نیست.',
			'region'    => 'هیچ‌کدام از پرستارانِ این جنسیت این منطقه را پوشش نمی‌دهند.',
			'services'  => 'پرستاران منطقه همهٔ خدمات سفارش را ارائه نمی‌دهند.',
			'schedule'  => 'پرستاران مناسب در این روز و بازه برنامهٔ کاری ندارند.',
			'capacity'  => 'ظرفیت این بازه برای پرستاران مناسب پر است.',
		);
		foreach ( $funnel as $key => $count ) {
			if ( 0 === $count ) {
				$causes[] = $labels[ $key ];
				break;
			}
		}
		if ( $funnel['capacity'] > 0 && 0 === $eligible && ! $causes ) {
			$causes[] = 'پرستار واجد شرایط هست اما فیلتر mns_eligibility_candidate_ids او را حذف کرده است.';
		}
		if ( 'manual' === $mode && $eligible > 0 && $eligible - $backlog <= 0 ) {
			$causes[] = sprintf( 'حالت تخصیص دستی: %d سفارشِ بدون پرستار همین بازه، %d پرستار آزاد را پر کرده است.', $backlog, $eligible );
		}
		if ( ! $causes && $eligible > 0 ) {
			$causes[] = 'اکنون پرستار واجد شرایط هست؛ خطا احتمالاً از کش پوشش یا تغییر هم‌زمان است (snapshot و diagnose_cached را ببینید).';
		}

		return array(
			'cause'           => implode( ' ', $causes ),
			'scope'           => array( 'service_ids' => $ids, 'province_code' => $province, 'city_id' => $city, 'district_no' => $district, 'service_date' => $date, 'slot_id' => $slot, 'gender_pref' => $gender ),
			'settings'        => array( 'assignment_mode' => $mode, 'slot_capacity' => $cap ),
			'services'        => $services,
			'funnel'          => $funnel,
			'eligible_now'    => $eligible,
			'manual_backlog'  => $backlog,
			'snapshot'        => self::snapshot_fast_state( $scope ),
			'diagnose_cached' => self::diagnose( $scope ),
			'nurses'          => array_slice( $list, 0, 40 ),
		);
	}

	/**
	 * @param array<string,mixed> $scope Scope.
	 */
	private static function record_miss( array $scope ): void {
		if ( class_exists( 'MNS_Demand_Misses', true ) ) {
			try {
				MNS_Demand_Misses::record( $scope );
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}
	}

	/**
	 * @param array<string,mixed> $scope Scope.
	 * @return string green|red|unknown
	 */
	private static function snapshot_fast_state( array $scope ): string {
		// Only use a warm snapshot; never rebuild mid-request.
		$cached = get_transient( MNS_Availability_Snapshot::TRANSIENT );
		if ( ! is_array( $cached ) || empty( $cached['regions'] ) ) {
			return 'unknown';
		}
		$province = isset( $scope['province_code'] ) ? (string) $scope['province_code'] : '';
		$city_id  = isset( $scope['city_id'] ) ? (int) $scope['city_id'] : 0;
		$district = isset( $scope['district_no'] ) ? (int) $scope['district_no'] : 0;
		$gender   = isset( $scope['gender_pref'] ) ? (string) $scope['gender_pref'] : '';
		$date     = isset( $scope['service_date'] ) ? (string) $scope['service_date'] : '';
		$slot     = isset( $scope['slot_id'] ) ? (string) $scope['slot_id'] : '';
		if ( '' === $province || '' === $gender || '' === $date || '' === $slot ) {
			return 'unknown';
		}
		return MNS_Availability_Snapshot::slot_state(
			$province,
			$city_id,
			$district,
			$gender,
			$date,
			$slot,
			MNS_Eligibility::resolve_service_ids( $scope )
		);
	}

	/**
	 * Progressive diagnose: geo → gender → schedule → capacity.
	 * Uses coverage index (snapshot flags) when possible, then cheap SQL/live filters.
	 *
	 * @param array<string,mixed> $scope Scope.
	 * @return array{reasons:array<int,array{code:string,message:string}>,message:string}
	 */
	public static function diagnose( array $scope ): array {
		$cache_key = self::DIAG_CACHE_PREFIX . md5( wp_json_encode( self::diag_cache_payload( $scope ) ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['reasons'] ) ) {
			return $cached;
		}

		$province = isset( $scope['province_code'] ) ? (string) $scope['province_code'] : '';
		$city_id  = isset( $scope['city_id'] ) ? (int) $scope['city_id'] : 0;
		$district = isset( $scope['district_no'] ) ? (int) $scope['district_no'] : 0;
		$gender   = isset( $scope['gender_pref'] ) ? (string) $scope['gender_pref'] : '';
		$date     = isset( $scope['service_date'] ) ? (string) $scope['service_date'] : '';
		$slot     = isset( $scope['slot_id'] ) ? (string) $scope['slot_id'] : '';

		$reasons = array();
		$message = '';

		$flags = MNS_Availability_Snapshot::coverage_flags( $province, $city_id, $district );
		$geo_ok = null;
		$gender_ok = null;

		if ( is_array( $flags ) ) {
			$geo_ok    = ! empty( $flags['any'] );
			$gender_ok = ( '' !== $gender && ! empty( $flags[ $gender ] ) );
		}

		if ( null === $geo_ok ) {
			$geo_ok = self::region_has_nurse( $province, $city_id, $district, '' );
		}
		if ( ! $geo_ok ) {
			$reasons[] = array(
				'code'    => self::REASON_GEO,
				'message' => 'پرستار در موقعیت جغرافیایی شما موجود نیست.',
			);
			$message = $reasons[0]['message'];
			$result  = array(
				'reasons' => $reasons,
				'message' => $message,
			);
			set_transient( $cache_key, $result, self::DIAG_CACHE_TTL );
			return $result;
		}

		if ( null === $gender_ok ) {
			$gender_ok = self::region_has_nurse( $province, $city_id, $district, $gender );
		}
		if ( ! $gender_ok ) {
			$reasons[] = array(
				'code'    => self::REASON_GENDER,
				'message' => 'پرستار با جنسیت انتخابی شما موجود نیست.',
			);
			$message = $reasons[0]['message'];
			$result  = array(
				'reasons' => $reasons,
				'message' => $message,
			);
			set_transient( $cache_key, $result, self::DIAG_CACHE_TTL );
			return $result;
		}

		// Schedule (ignore capacity).
		$sched_scope                     = $scope;
		$sched_scope['require_capacity'] = false;
		$sched_list                      = MNS_Eligibility::nurses_for( $sched_scope );
		if ( empty( $sched_list ) ) {
			$reasons[] = array(
				'code'    => self::REASON_SCHEDULE,
				'message' => 'در تاریخ و شیفت انتخابی پرستار موجود نیست.',
			);
			$message = $reasons[0]['message'];
			$result  = array(
				'reasons' => $reasons,
				'message' => $message,
			);
			set_transient( $cache_key, $result, self::DIAG_CACHE_TTL );
			return $result;
		}

		// Capacity / manual backlog.
		$cap_list = MNS_Eligibility::nurses_for( $scope );
		$mode     = (string) MNS_Settings::get( 'assignment_mode' );
		$ok       = count( $cap_list ) > 0;
		if ( $ok && 'manual' === $mode ) {
			$ok = ( count( $cap_list ) - MNS_Eligibility::unassigned_matching_count( $scope ) ) > 0;
		}
		if ( ! $ok ) {
			$reasons[] = array(
				'code'    => self::REASON_CAPACITY,
				'message' => 'ظرفیت این شیفت تکمیل است؛ زمان دیگری را انتخاب کنید.',
			);
			$message = $reasons[0]['message'];
		}

		$result = array(
			'reasons' => $reasons,
			'message' => $message,
		);
		set_transient( $cache_key, $result, self::DIAG_CACHE_TTL );
		return $result;
	}

	/**
	 * @param array<string,mixed> $scope Scope.
	 * @return array<string,mixed>
	 */
	private static function diag_cache_payload( array $scope ): array {
		return array(
			'service_ids'   => MNS_Eligibility::resolve_service_ids( $scope ),
			'province_code' => isset( $scope['province_code'] ) ? (string) $scope['province_code'] : '',
			'city_id'       => isset( $scope['city_id'] ) ? (int) $scope['city_id'] : 0,
			'district_no'   => isset( $scope['district_no'] ) ? (int) $scope['district_no'] : 0,
			'service_date'  => isset( $scope['service_date'] ) ? (string) $scope['service_date'] : '',
			'slot_id'       => isset( $scope['slot_id'] ) ? (string) $scope['slot_id'] : '',
			'gender_pref'   => isset( $scope['gender_pref'] ) ? (string) $scope['gender_pref'] : '',
		);
	}

	/**
	 * Fast DB probe: any approved+accepting nurse covering region (optional gender).
	 */
	public static function region_has_nurse( string $province, int $city_id, int $district_no, string $gender = '' ): bool {
		if ( '' === $province ) {
			return false;
		}
		global $wpdb;
		$nurses_t = MNS_DB::table( 'nurses' );
		$reg_t    = MNS_DB::table( 'nurse_regions' );

		if ( '' !== $gender ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sql = $wpdb->prepare(
				"SELECT 1
				FROM {$nurses_t} n
				INNER JOIN {$reg_t} r ON r.nurse_id = n.user_id
					AND r.province_code = %s
					AND ( r.city_id = 0 OR r.city_id = %d )
					AND ( r.district_no = 0 OR r.district_no = %d )
				WHERE n.status = 'approved'
				  AND n.accepting = 1
				  AND n.gender = %s
				LIMIT 1",
				$province,
				$city_id,
				$district_no,
				$gender
			);
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sql = $wpdb->prepare(
				"SELECT 1
				FROM {$nurses_t} n
				INNER JOIN {$reg_t} r ON r.nurse_id = n.user_id
					AND r.province_code = %s
					AND ( r.city_id = 0 OR r.city_id = %d )
					AND ( r.district_no = 0 OR r.district_no = %d )
				WHERE n.status = 'approved'
				  AND n.accepting = 1
				LIMIT 1",
				$province,
				$city_id,
				$district_no
			);
		}

		$hit = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return null !== $hit && '' !== (string) $hit;
	}

	/**
	 * Up to 3 nearby alternative date/slot chips.
	 *
	 * @param array<string,mixed> $scope Scope.
	 * @return array<int,array{date:string,slot:string,label:string}>
	 */
	private static function alternatives( array $scope ): array {
		$date    = isset( $scope['service_date'] ) ? (string) $scope['service_date'] : MNS_Time::today_tehran();
		$slot_id = isset( $scope['slot_id'] ) ? (string) $scope['slot_id'] : '';
		$horizon = (int) MNS_Settings::get( 'order_horizon' );
		if ( $horizon < 1 ) {
			$horizon = 30;
		}

		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		$open_slots = array();
		foreach ( $slots as $s ) {
			if ( is_array( $s ) && empty( $s['closed'] ) && ! empty( $s['id'] ) ) {
				$open_slots[] = (string) $s['id'];
			}
		}

		$alts  = array();
		$tz    = new DateTimeZone( MNS_Time::TZ );
		$start = DateTimeImmutable::createFromFormat( 'Y-m-d', $date, $tz );
		if ( ! $start ) {
			$start = MNS_Time::dt( 'now', $tz );
		}

		for ( $d = 0; $d <= $horizon && count( $alts ) < 3; $d++ ) {
			$day = $start->modify( '+' . $d . ' day' )->format( 'Y-m-d' );
			foreach ( $open_slots as $sid ) {
				if ( 0 === $d && $sid === $slot_id ) {
					continue;
				}
				if ( MNS_Time::slot_started( $day, $sid ) ) {
					continue; // Never suggest a window that has already begun.
				}
				$try           = $scope;
				$try['service_date'] = $day;
				$try['slot_id']      = $sid;
				$list          = MNS_Eligibility::nurses_for( $try );
				$mode          = (string) MNS_Settings::get( 'assignment_mode' );
				$ok            = count( $list ) > 0;
				if ( $ok && 'manual' === $mode ) {
					$ok = ( count( $list ) - MNS_Eligibility::unassigned_matching_count( $try ) ) > 0;
				}
				if ( $ok ) {
					$alts[] = array(
						'date'  => $day,
						'slot'  => $sid,
						'label' => $day . ' · ' . $sid,
					);
					if ( count( $alts ) >= 3 ) {
						break 2;
					}
				}
			}
		}

		return $alts;
	}

	/**
	 * Whether any open slot in horizon has an eligible nurse (ignore capacity for red detection).
	 *
	 * @param array<string,mixed> $scope Scope.
	 */
	private static function any_in_horizon( array $scope ): bool {
		$horizon = (int) MNS_Settings::get( 'order_horizon' );
		if ( $horizon < 1 ) {
			$horizon = 30;
		}
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		$tz    = new DateTimeZone( MNS_Time::TZ );
		$start = MNS_Time::dt( 'now', $tz );

		for ( $d = 0; $d <= $horizon; $d++ ) {
			$day = $start->modify( '+' . $d . ' day' )->format( 'Y-m-d' );
			foreach ( $slots as $s ) {
				if ( ! is_array( $s ) || ! empty( $s['closed'] ) || empty( $s['id'] ) ) {
					continue;
				}
				if ( MNS_Time::slot_started( $day, (string) $s['id'] ) ) {
					continue;
				}
				$try = $scope;
				$try['service_date']     = $day;
				$try['slot_id']          = (string) $s['id'];
				$try['require_capacity'] = false;
				if ( ! empty( MNS_Eligibility::nurses_for( $try ) ) ) {
					return true;
				}
			}
		}
		return false;
	}
}
