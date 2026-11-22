<?php
/**
 * Compact patient availability snapshot (RUN-G / T-G.6). Booleans only — no nurse PII.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Availability_Snapshot {

	public const TRANSIENT = 'mns_avail_snap_v2';
	public const TTL       = 60;

	public static function boot(): void {
		add_action( 'mns_order_transitioned', array( __CLASS__, 'invalidate' ), 20, 0 );
		add_action( 'mns_nurse_schedule_saved', array( __CLASS__, 'invalidate' ), 20, 0 );
		add_action( 'mns_nurse_regions_saved', array( __CLASS__, 'invalidate' ), 20, 0 );
		add_action( 'mns_nurse_profile_saved', array( __CLASS__, 'invalidate' ), 20, 0 );
		add_action( 'mns_warm_availability_snapshot', array( __CLASS__, 'get' ), 10, 0 );
	}

	public static function invalidate(): void {
		delete_transient( self::TRANSIENT );
		// Drop diagnose caches; prefix scan is not available for all object caches —
		// TTL (45s) is short enough that stale reasons clear quickly after invalidate.
		self::schedule_warm();
	}

	/**
	 * O(1) coverage flags for a region from a warm snapshot only.
	 * Never triggers a cold rebuild — patient AJAX must stay fast.
	 *
	 * @return array{any:bool,female?:bool,male?:bool}|null Null when index is cold/unknown.
	 */
	public static function coverage_flags( string $province, int $city_id, int $district_no ): ?array {
		$cached = get_transient( self::TRANSIENT );
		if ( ! is_array( $cached ) ) {
			self::schedule_warm();
			return null;
		}
		$key = self::region_key( $province, $city_id, $district_no );
		if ( ! isset( $cached['flags'] ) || ! is_array( $cached['flags'] ) ) {
			return null;
		}
		if ( ! isset( $cached['flags'][ $key ] ) || ! is_array( $cached['flags'][ $key ] ) ) {
			if ( ! empty( $cached['flags_complete'] ) ) {
				return array( 'any' => false );
			}
			return null;
		}
		$f = $cached['flags'][ $key ];
		return array(
			'any'    => ! empty( $f['any'] ),
			'female' => ! empty( $f['female'] ),
			'male'   => ! empty( $f['male'] ),
		);
	}

	/** Queue a non-blocking rebuild via WP-Cron (never on the patient request). */
	public static function schedule_warm(): void {
		if ( is_array( get_transient( self::TRANSIENT ) ) ) {
			return;
		}
		if ( wp_next_scheduled( 'mns_warm_availability_snapshot' ) ) {
			return;
		}
		wp_schedule_single_event( time() + 5, 'mns_warm_availability_snapshot' );
	}

	public static function region_key( string $province, int $city_id, int $district_no ): string {
		return (string) $province . ':' . (int) $city_id . ':' . (int) $district_no;
	}

	/**
	 * Fast slot lookup from bitmask index. Returns green|red|unknown.
	 *
	 * @param array<int,int> $service_ids Service ids in the request.
	 */
	public static function slot_state( string $province, int $city_id, int $district_no, string $gender, string $date, string $slot, array $service_ids = array() ): string {
		$data = self::get();
		if ( ! is_array( $data ) || empty( $data['regions'] ) ) {
			return 'unknown';
		}
		$restricted = isset( $data['svc_restricted'] ) && is_array( $data['svc_restricted'] ) ? $data['svc_restricted'] : array();
		foreach ( $service_ids as $sid ) {
			if ( in_array( (int) $sid, array_map( 'intval', $restricted ), true ) ) {
				return 'unknown';
			}
		}
		$key  = self::region_key( $province, $city_id, $district_no );
		$gmap = isset( $data['regions'][ $key ][ $gender ] ) ? $data['regions'][ $key ][ $gender ] : null;
		if ( ! is_array( $gmap ) ) {
			return 'red';
		}
		$today = MNS_Time::today_tehran();
		$tz    = new DateTimeZone( MNS_Time::TZ );
		$t0    = DateTimeImmutable::createFromFormat( 'Y-m-d', $today, $tz );
		$t1    = DateTimeImmutable::createFromFormat( 'Y-m-d', $date, $tz );
		if ( ! $t0 || ! $t1 ) {
			return 'unknown';
		}
		$off     = (int) round( ( $t1->getTimestamp() - $t0->getTimestamp() ) / DAY_IN_SECONDS );
		$horizon = isset( $data['horizon'] ) ? (int) $data['horizon'] : 0;
		if ( $off < 0 || $off >= $horizon ) {
			return 'unknown';
		}
		$mask = isset( $gmap[ (string) $off ] ) ? (int) $gmap[ (string) $off ] : 0;
		if ( $mask <= 0 ) {
			return 'red';
		}
		$slots = isset( $data['slots'] ) && is_array( $data['slots'] ) ? $data['slots'] : array();
		$si    = array_search( $slot, $slots, true );
		if ( false === $si ) {
			return 'unknown';
		}
		return ( ( $mask & ( 1 << (int) $si ) ) !== 0 ) ? 'green' : 'red';
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$data = self::build();
		set_transient( self::TRANSIENT, $data, self::TTL );
		return $data;
	}

	/**
	 * regions[key][gender][dayOffset] = bitmask of open slots with ≥1 eligible nurse.
	 * svc_restricted: service ids that need_explicit_nurse.
	 *
	 * @return array<string,mixed>
	 */
	public static function build(): array {
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		$open = array();
		foreach ( $slots as $s ) {
			if ( is_array( $s ) && empty( $s['closed'] ) && ! empty( $s['id'] ) ) {
				$open[] = (string) $s['id'];
			}
		}
		$horizon = (int) MNS_Settings::get( 'order_horizon' );
		if ( $horizon < 1 ) {
			$horizon = 14;
		}
		$horizon = min( 21, $horizon );

		$restricted = array();
		foreach ( MNS_Services::list_active() as $svc ) {
			if ( ! empty( $svc['needs_explicit_nurse'] ) ) {
				$restricted[] = (int) $svc['id'];
			}
		}

		global $wpdb;
		$reg_rows = $wpdb->get_results(
			'SELECT DISTINCT province_code, city_id, district_no FROM ' . MNS_DB::table( 'nurse_regions' ) . ' LIMIT 200', // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		if ( ! is_array( $reg_rows ) ) {
			$reg_rows = array();
		}

		$today = MNS_Time::today_tehran();
		$tz    = new DateTimeZone( MNS_Time::TZ );
		$start = DateTimeImmutable::createFromFormat( 'Y-m-d', $today, $tz );
		if ( ! $start ) {
			$start = new DateTimeImmutable( 'now', $tz );
		}

		// Use first non-manual active service as coverage probe for "any nurse free".
		$probe_id = 0;
		foreach ( MNS_Services::list_active() as $svc ) {
			if ( empty( $svc['manual_assign'] ) && empty( $svc['needs_explicit_nurse'] ) ) {
				$probe_id = (int) $svc['id'];
				break;
			}
		}

		$regions = array();
		$flags   = array();
		foreach ( $reg_rows as $reg ) {
			$pkey = self::region_key( (string) $reg['province_code'], (int) $reg['city_id'], (int) $reg['district_no'] );
			$flag = array(
				'any'    => false,
				'female' => false,
				'male'   => false,
			);
			// Geo×gender accepting coverage (schedule-agnostic) — O(1) diagnose stage.
			foreach ( array( 'female', 'male' ) as $gender ) {
				if ( MNS_Availability::region_has_nurse( (string) $reg['province_code'], (int) $reg['city_id'], (int) $reg['district_no'], $gender ) ) {
					$flag[ $gender ] = true;
					$flag['any']     = true;
				}
			}
			$flags[ $pkey ] = $flag;

			foreach ( array( 'female', 'male' ) as $gender ) {
				$days = array();
				for ( $d = 0; $d < $horizon; $d++ ) {
					$day  = $start->modify( '+' . $d . ' day' )->format( 'Y-m-d' );
					$mask = 0;
					foreach ( $open as $i => $slot_id ) {
						if ( $i > 30 ) {
							break;
						}
						if ( $probe_id <= 0 ) {
							continue;
						}
						$list = MNS_Eligibility::nurses_for(
							array(
								'service_id'    => $probe_id,
								'province_code' => (string) $reg['province_code'],
								'city_id'       => (int) $reg['city_id'],
								'district_no'   => (int) $reg['district_no'],
								'service_date'  => $day,
								'slot_id'       => $slot_id,
								'gender_pref'   => $gender,
							)
						);
						if ( ! empty( $list ) ) {
							$mask |= ( 1 << $i );
						}
					}
					if ( $mask > 0 ) {
						$days[ (string) $d ] = $mask;
					}
				}
				if ( ! empty( $days ) ) {
					if ( ! isset( $regions[ $pkey ] ) ) {
						$regions[ $pkey ] = array();
					}
					$regions[ $pkey ][ $gender ] = $days;
				}
			}
		}

		return array(
			'generated'       => time(),
			'slots'           => $open,
			'horizon'         => $horizon,
			'regions'         => $regions,
			'flags'           => $flags,
			'flags_complete'  => true,
			'svc_restricted'  => $restricted,
		);
	}
}
