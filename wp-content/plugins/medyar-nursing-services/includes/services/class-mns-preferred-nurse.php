<?php
/**
 * «همان پرستار»: a patient asks for a nurse who has already visited them.
 *
 * Rules (checked on the server, whatever the browser sends):
 * - only a nurse who finished a visit for this account, and is still approved, can be asked for;
 * - the nurse fixes the gender of the order;
 * - the wish is saved on the order (essentials: pref_nurse, pref_only) and puts that nurse first for
 *   automatic assignment and for the admin's suggestions; the assignment mode itself is not overridden;
 * - «only this nurse» refuses an order when they are not free, and never hands it to somebody else automatically.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Preferred_Nurse {

	public const KEY  = 'pref_nurse';
	public const ONLY = 'pref_only';

	/** Order states that count as «this nurse has visited me». */
	private const DONE = "'service_ended','needs_review','completed','invoiced','paid'";

	private const LIMIT      = 6;
	private const LOOK_AHEAD = 14; // days searched for the nurse's next free times.
	private const TIMES      = 4;
	private const REMEMBER   = 20; // seconds the same question is answered from cache.
	private const PER_MINUTE = 20; // questions per account.

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/* ------------------------------------------------------------ who */

	/**
	 * Nurses who have visited this account, latest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function history( int $account_user_id, int $limit = self::LIMIT ): array {
		if ( $account_user_id <= 0 ) {
			return array();
		}
		global $wpdb;
		$ot   = MNS_DB::table( 'orders' );
		$nt   = MNS_DB::table( 'nurses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.nurse_user_id AS uid, COUNT(*) AS visits, MAX(o.id) AS last_id, n.gender, n.accepting
				FROM {$ot} o
				INNER JOIN {$nt} n ON n.user_id = o.nurse_user_id AND n.status = 'approved'
				WHERE o.account_user_id = %d AND o.nurse_user_id > 0 AND o.status IN (" . self::DONE . ')
				GROUP BY o.nurse_user_id, n.gender, n.accepting
				ORDER BY last_id DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL
				$account_user_id,
				max( 1, $limit )
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$uid  = (int) $row['uid'];
			$user = get_userdata( $uid );
			if ( ! $user ) {
				continue;
			}
			$last = MNS_Order_Machine::get_order( (int) $row['last_id'] );
			$svc  = $last ? MNS_Services::get( (int) $last['service_id'] ) : null;
			$out[] = array(
				'user_id'      => $uid,
				'name'         => (string) $user->display_name,
				'gender'       => 'female' === (string) $row['gender'] ? 'female' : 'male',
				'avatar'       => class_exists( 'MNS_Nurse_Avatar', true ) ? MNS_Nurse_Avatar::for_user( $uid ) : '',
				'accepting'    => ! empty( $row['accepting'] ),
				'visits'       => (int) $row['visits'],
				'last_date'    => (string) ( $last['service_date'] ?? '' ),
				'last_code'    => (string) ( $last['code'] ?? '' ),
				'last_service' => $last ? MNS_Order_Items::title_for( (int) $last['id'], $svc ? (string) $svc['name'] : '' ) : '',
				'my_rating'    => self::my_rating( $account_user_id, $uid ),
			);
		}
		return $out;
	}

	/**
	 * The nurse's entry in this account's history, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function find( int $account_user_id, int $nurse_id ): ?array {
		foreach ( self::history( $account_user_id, 100 ) as $nurse ) {
			if ( $nurse['user_id'] === $nurse_id ) {
				return $nurse;
			}
		}
		return null;
	}

	/** The cheap yes/no behind find(): has this approved nurse finished a visit for the account? */
	public static function served( int $account_user_id, int $nurse_id ): bool {
		if ( $account_user_id <= 0 || $nurse_id <= 0 ) {
			return false;
		}
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$nt = MNS_DB::table( 'nurses' );
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$ot} o INNER JOIN {$nt} n ON n.user_id = o.nurse_user_id AND n.status = 'approved'
				WHERE o.account_user_id = %d AND o.nurse_user_id = %d AND o.status IN (" . self::DONE . ') LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL
				$account_user_id,
				$nurse_id
			)
		);
	}

	/** Average of the scores this account itself gave the nurse (null = none yet). */
	private static function my_rating( int $account_user_id, int $nurse_id ): ?float {
		global $wpdb;
		$st   = MNS_DB::table( 'surveys' );
		$ot   = MNS_DB::table( 'orders' );
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT s.scores FROM {$st} s INNER JOIN {$ot} o ON o.id = s.order_id
				WHERE o.account_user_id = %d AND s.nurse_user_id = %d AND s.status = 'submitted'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$account_user_id,
				$nurse_id
			)
		);
		$all = array();
		foreach ( (array) $rows as $json ) {
			$scores = json_decode( (string) $json, true );
			$values = is_array( $scores ) ? array_filter( array_map( 'floatval', array_filter( $scores, 'is_numeric' ) ) ) : array();
			if ( $values ) {
				$all[] = array_sum( $values ) / count( $values );
			}
		}
		return $all ? round( array_sum( $all ) / count( $all ), 1 ) : null;
	}

	/* ------------------------------------------------------------ is the nurse free? */

	/**
	 * Whether the nurse can take a visit with this scope. Never says why beyond what the patient can act on.
	 *
	 * @param array<string,mixed> $scope Eligibility scope without gender.
	 * @return array{state:string,message:string,times:array<int,array{date:string,slot:string,label:string}>}
	 */
	public static function status( int $nurse_id, array $scope ): array {
		$say   = static function ( string $state, string $message, array $times = array() ): array {
			return array( 'state' => $state, 'message' => $message, 'times' => $times );
		};
		$nurse = MNS_Nurse_Access::nurse_row( $nurse_id );
		if ( ! $nurse || 'approved' !== (string) $nurse['status'] ) {
			return $say( 'gone', 'این پرستار در حال حاضر در دسترس نیست.' );
		}
		if ( empty( $nurse['accepting'] ) ) {
			return $say( 'paused', 'این پرستار فعلاً سفارش تازه نمی‌پذیرد.' );
		}
		$services = array();
		foreach ( MNS_Eligibility::resolve_service_ids( $scope ) as $sid ) {
			$svc = MNS_Services::get( $sid );
			if ( $svc ) {
				$services[] = $svc;
			}
		}
		if ( $services && ! MNS_Eligibility::nurse_covers_services( $nurse_id, $services ) ) {
			return $say( 'service', 'این پرستار همه‌ی خدمت‌های انتخابی شما را انجام نمی‌دهد.' );
		}
		$province = (string) ( $scope['province_code'] ?? '' );
		if ( '' !== $province && ! self::covers_area( $nurse_id, $province, (int) ( $scope['city_id'] ?? 0 ), (int) ( $scope['district_no'] ?? 0 ) ) ) {
			return $say( 'area', 'این پرستار در منطقه‌ی انتخابی شما خدمت نمی‌دهد.' );
		}
		$date = (string) ( $scope['service_date'] ?? '' );
		$slot = (string) ( $scope['slot_id'] ?? '' );
		if ( '' === $date || '' === $slot || '' === $province || ! $services ) {
			return $say( 'unknown', 'پس از انتخاب نشانی و زمان، آزاد بودن پرستار بررسی می‌شود.' );
		}
		$scope['gender_pref'] = (string) $nurse['gender'];
		$ids                  = array_map( 'intval', wp_list_pluck( MNS_Eligibility::nurses_for( $scope ), 'user_id' ) );
		if ( in_array( $nurse_id, $ids, true ) && ! MNS_Time::slot_started( $date, $slot ) ) {
			return $say( 'free', 'در این زمان آزاد است.' );
		}
		return $say( 'busy', 'در این زمان آزاد نیست.', self::next_times( $nurse_id, $date ) );
	}

	private static function covers_area( int $nurse_id, string $province, int $city_id, int $district ): bool {
		global $wpdb;
		$table = MNS_DB::table( 'nurse_regions' );
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$table} WHERE nurse_id = %d AND province_code = %s AND ( city_id = 0 OR city_id = %d ) AND ( district_no = 0 OR district_no = %d ) LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$nurse_id,
				$province,
				$city_id,
				$district
			)
		);
	}

	/**
	 * The nurse's next free windows from the wanted day on.
	 *
	 * @return array<int,array{date:string,slot:string,label:string}>
	 */
	private static function next_times( int $nurse_id, string $from ): array {
		$tz    = new DateTimeZone( MNS_Time::TZ );
		$today = MNS_Time::today_tehran();
		$start = DateTimeImmutable::createFromFormat( 'Y-m-d', max( $from, $today ), $tz );
		if ( ! $start ) {
			return array();
		}
		$horizon = max( 1, (int) MNS_Settings::get( 'order_horizon' ) ?: 30 );
		$last    = ( new DateTimeImmutable( $today, $tz ) )->modify( '+' . $horizon . ' days' )->format( 'Y-m-d' );
		$slots   = MNS_Settings::get( 'slots' );
		$slots   = is_array( $slots ) ? $slots : MNS_Settings::default_slots();
		$cap     = max( 1, (int) MNS_Settings::get( 'slot_capacity' ) );
		$out     = array();
		for ( $i = 0; $i < self::LOOK_AHEAD && count( $out ) < self::TIMES; $i++ ) {
			$date = $start->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
			if ( $date > $last ) {
				break;
			}
			foreach ( $slots as $s ) {
				$id = (string) ( $s['id'] ?? '' );
				if ( '' === $id || MNS_Time::slot_closed( $id ) || MNS_Time::slot_started( $date, $id )
					|| ! MNS_Nurse_Schedule::effective( $nurse_id, $date, $id )
					|| MNS_Eligibility::active_slot_count( $nurse_id, $date, $id ) >= $cap ) {
					continue;
				}
				$hours = array_map( array( 'MNS_Format', 'digits' ), explode( '-', $id ) );
				$out[] = array(
					'date'  => $date,
					'slot'  => $id,
					'day'   => MNS_Format::jdate( $date . ' 12:00:00', false ),
					'hours' => implode( ' تا ', $hours ),
					'label' => MNS_Format::jdate_short( $date . ' 12:00:00' ) . '، ' . implode( ' تا ', $hours ),
				);
				if ( count( $out ) >= self::TIMES ) {
					break;
				}
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------ the order */

	/**
	 * The wish sent with a new order, checked. Null when there is none.
	 *
	 * @param array<string,mixed> $params Order parameters.
	 * @return array{nurse_id:int,gender:string,only:bool,name:string}|null
	 * @throws MNS_Error When the nurse never served this account.
	 */
	public static function from_params( int $account_user_id, array $params ): ?array {
		$nurse_id = isset( $params['preferred_nurse'] ) ? absint( $params['preferred_nurse'] ) : 0;
		if ( $nurse_id <= 0 ) {
			return null;
		}
		$recurring = 'recurring' === (string) ( $params['source'] ?? '' );
		$nurse     = self::find( $account_user_id, $nurse_id );
		if ( ! $nurse ) {
			if ( $recurring ) {
				return null; // a plan keeps running when its nurse leaves.
			}
			throw MNS_Error::validation( 'این پرستار را نمی‌توان درخواست داد. پرستار دیگری انتخاب کنید.', 'preferred_nurse' );
		}
		return array(
			'nurse_id' => $nurse_id,
			'gender'   => (string) $nurse['gender'],
			// A repeating visit is never blocked by the wish.
			'only'     => ! $recurring && ! empty( $params['preferred_only'] ),
			'name'     => (string) $nurse['name'],
		);
	}

	/**
	 * Replace whatever the client put under the reserved keys with the checked wish.
	 *
	 * @param array<string,mixed>      $essentials Essentials.
	 * @param array<string,mixed>|null $wish       Result of from_params().
	 * @return array<string,mixed>
	 */
	public static function stamp( array $essentials, ?array $wish ): array {
		unset( $essentials[ self::KEY ], $essentials[ self::ONLY ] );
		if ( $wish ) {
			$essentials[ self::KEY ] = (string) (int) $wish['nurse_id'];
			if ( ! empty( $wish['only'] ) ) {
				$essentials[ self::ONLY ] = '1';
			}
		}
		return $essentials;
	}

	/**
	 * Keep the saved wish when the order details are edited later.
	 *
	 * @param array<string,mixed> $essentials New essentials.
	 * @param string              $stored     Stored essentials JSON.
	 * @return array<string,mixed>
	 */
	public static function keep( array $essentials, string $stored ): array {
		$wish = self::of_order( array( 'essentials' => $stored ) );
		return self::stamp( $essentials, $wish['nurse_id'] ? $wish : null );
	}

	/**
	 * @param array<string,mixed> $order Order row.
	 * @return array{nurse_id:int,only:bool}
	 */
	public static function of_order( array $order ): array {
		$ess = $order['essentials'] ?? array();
		$ess = is_array( $ess ) ? $ess : json_decode( (string) $ess, true );
		$ess = is_array( $ess ) ? $ess : array();
		return array(
			'nurse_id' => (int) ( $ess[ self::KEY ] ?? 0 ),
			'only'     => ! empty( $ess[ self::ONLY ] ),
		);
	}

	public static function name( int $nurse_id ): string {
		$user = $nurse_id > 0 ? get_userdata( $nurse_id ) : null;
		return $user ? (string) $user->display_name : '';
	}

	/**
	 * One sentence for the patient's order page, or '' when there is nothing to say.
	 */
	public static function patient_note( string $code, int $account_user_id ): string {
		global $wpdb;
		$order = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s AND account_user_id = %d LIMIT 1', $code, $account_user_id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		if ( ! is_array( $order ) ) {
			return '';
		}
		$wish = self::of_order( $order );
		$name = self::name( $wish['nurse_id'] );
		if ( '' === $name || 'cancelled' === (string) $order['status'] ) {
			return '';
		}
		$assigned = (int) ( $order['nurse_user_id'] ?? 0 );
		if ( $assigned === $wish['nurse_id'] ) {
			return ''; // the wish was met: the nurse card below already says who is coming.
		}
		if ( $assigned > 0 ) {
			return sprintf( '%s برای این زمان در دسترس نبود و پرستار دیگری تعیین شد.', $name );
		}
		return $wish['only']
			? sprintf( 'درخواست شما: فقط %s. پس از تأیید، نام پرستار پیامک می‌شود.', $name )
			: sprintf( 'درخواست شما: %s. اگر در دسترس نباشد، پرستار دیگری تعیین می‌شود.', $name );
	}

	/* ------------------------------------------------------------ REST */

	public static function register(): void {
		register_rest_route(
			MNS_REST::NS,
			'/patient/preferred-nurse',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_status' ),
				'permission_callback' => array( 'MNS_REST', 'permission_patient' ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_status( $request ) {
		$uid = get_current_user_id();
		if ( ! MNS_REST::rate_limit( 'pref_nurse_' . $uid, self::PER_MINUTE, 60 ) ) {
			return MNS_REST::fail( MNS_Error::rate_limit(), $request );
		}
		$nurse_id = absint( $request->get_param( 'nurse_id' ) );
		// Only about a nurse this account already knows: nobody can probe other nurses' schedules.
		if ( ! self::served( $uid, $nurse_id ) ) {
			return MNS_REST::fail( MNS_Error::not_found(), $request );
		}
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'services' ) ) ) ) ) ), 0, 20 );
		sort( $ids );
		$date  = sanitize_text_field( (string) $request->get_param( 'date' ) );
		$slot  = sanitize_text_field( (string) $request->get_param( 'slot' ) );
		$scope = array(
			'service_ids'   => $ids,
			'province_code' => strtoupper( sanitize_key( (string) $request->get_param( 'prov' ) ) ),
			'city_id'       => absint( $request->get_param( 'city' ) ),
			'district_no'   => absint( $request->get_param( 'district' ) ),
			'service_date'  => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '',
			'slot_id'       => MNS_Time::slot_known( $slot ) ? $slot : '',
		);
		// The search for free times is the costly part: the same question is not computed again for a moment.
		// (Submitting the order always checks afresh.)
		$key    = 'mns_pn_' . md5( $nurse_id . '|' . wp_json_encode( $scope ) );
		$status = get_transient( $key );
		if ( ! is_array( $status ) ) {
			$status = self::status( $nurse_id, $scope );
			set_transient( $key, $status, self::REMEMBER );
		}
		$response = MNS_REST::success( $status, $request );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}
}
