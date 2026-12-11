<?php
/**
 * Recurring care plans (M7): «این خدمت تکرار شود».
 *
 * A plan is a pattern for one patient; each visit («نوبت») is an ordinary order. The first visit is the order placed
 * in the wizard; the next ones are placed LEAD_DAYS before their date through the same MNS_Orders function, without
 * prepayment. Nothing is stored beyond the existing table: everything about the visits lives in the plan's `meta`
 * and in orders.plan_id / orders.session_no (unique together).
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Recurring {

	public const CRON      = 'mns_recurring_tick';
	public const LEAD_DAYS = 3;
	public const MIN       = 2;
	public const MAX       = 30;

	/** Pattern => days between two visits. */
	public const EVERY = array(
		'weekly'      => 7,
		'every_other' => 2,
		'daily'       => 1,
	);

	/** Order statuses that mean the visit itself took place. */
	private const DONE = array( 'service_ended', 'needs_review', 'completed', 'invoiced', 'paid' );

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
		add_action( self::CRON, array( __CLASS__, 'run_all' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function ensure_scheduled(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	public static function register_routes(): void {
		register_rest_route(
			MNS_REST::NS,
			'/patient/recurring/(?P<id>\\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_change' ),
				'permission_callback' => array( 'MNS_REST', 'permission_patient' ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request action: pause|resume|end|skip; session for skip.
	 * @return WP_REST_Response
	 */
	public static function rest_change( $request ) {
		try {
			self::change(
				get_current_user_id(),
				(int) $request['id'],
				sanitize_key( (string) $request->get_param( 'action' ) ),
				(int) $request->get_param( 'session' )
			);
			return MNS_REST::success( array( 'ok' => true ), $request );
		} catch ( MNS_Error $e ) {
			return MNS_REST::fail( $e, $request );
		}
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_account( int $account_user_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'recurring_plans' ) . ' WHERE account_user_id = %d ORDER BY id DESC LIMIT 50', // phpcs:ignore WordPress.DB.PreparedSQL
				$account_user_id
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/* ------------------------------------------------------------------ making a plan */

	/**
	 * What the order form asked for, or null. Checked before the first order is placed.
	 *
	 * @param array<string,mixed> $params Order request.
	 * @return array{pattern:string,count:int}|null
	 * @throws MNS_Error When the request is not a usable plan.
	 */
	public static function wanted( array $params ): ?array {
		$raw = $params['recurring'] ?? null;
		if ( empty( $raw ) || ! is_array( $raw ) ) {
			return null;
		}
		$pattern = sanitize_key( (string) ( $raw['pattern'] ?? '' ) );
		$count   = (int) ( $raw['count'] ?? 0 );
		if ( ! isset( self::EVERY[ $pattern ] ) ) {
			throw MNS_Error::validation( 'فاصله‌ی تکرار را انتخاب کنید.', 'recurring_pattern' );
		}
		if ( $count < self::MIN || $count > self::MAX ) {
			throw MNS_Error::validation( 'تعداد تکرار باید بین ۲ تا ۳۰ باشد.', 'recurring_count' );
		}
		return array( 'pattern' => $pattern, 'count' => $count );
	}

	/** Date (Y-m-d) of visit number $n (1 = the start). */
	public static function session_date( string $start, int $every, int $n ): string {
		return ( new DateTimeImmutable( $start ) )->modify( '+' . ( max( 1, $n ) - 1 ) * $every . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Store the plan whose first visit is the order just placed, then place any visit that is already due.
	 *
	 * @param array<string,mixed>              $order  First order (id, code, account_user_id, patient_id, service_id, service_date, slot_id, contact_phone).
	 * @param array{pattern:string,count:int}  $wanted From wanted().
	 * @param array<string,mixed>              $params The order request, kept to place the next visits the same way.
	 * @return int Plan id, 0 when it could not be stored.
	 */
	public static function start( array $order, array $wanted, array $params ): int {
		global $wpdb;
		$keep = array();
		foreach ( array( 'items', 'service_id', 'prov', 'city_id', 'district', 'area', 'address', 'gender', 'essentials', 'notes', 'shift_note', 'location' ) as $key ) {
			if ( array_key_exists( $key, $params ) ) {
				$keep[ $key ] = $params[ $key ];
			}
		}
		$every = self::EVERY[ $wanted['pattern'] ];
		$start = (string) $order['service_date'];
		$meta  = array(
			'start'    => $start,
			'every'    => $every,
			'total'    => (int) $wanted['count'],
			'slot'     => (string) $order['slot_id'],
			'phone'    => (string) ( $order['contact_phone'] ?? '' ),
			'request'  => $keep,
			'sessions' => array(
				'1' => array( 'order_id' => (int) $order['id'], 'date' => $start ),
			),
			'skipped'  => array(),
		);
		$now   = MNS_Time::now_utc();
		$ok    = $wpdb->insert(
			MNS_DB::table( 'recurring_plans' ),
			array(
				'account_user_id' => (int) $order['account_user_id'],
				'patient_id'      => (int) $order['patient_id'],
				'service_id'      => (int) $order['service_id'],
				'status'          => 'active',
				'pattern'         => $wanted['pattern'],
				'remaining'       => (int) $wanted['count'] - 1,
				'next_date'       => self::session_date( $start, $every, 2 ),
				'meta'            => wp_json_encode( $meta ),
				'created_at'      => $now,
				'updated_at'      => $now,
			)
		);
		if ( false === $ok ) {
			MNS_Log::error( 'recurring_plan_not_saved', array( 'order_id' => (int) $order['id'], 'db' => (string) $wpdb->last_error ) );
			return 0;
		}
		$plan_id = (int) $wpdb->insert_id;
		$wpdb->update( MNS_DB::table( 'orders' ), array( 'plan_id' => $plan_id, 'session_no' => 1 ), array( 'id' => (int) $order['id'] ) );
		return $plan_id;
	}

	/* ------------------------------------------------------------------ placing the due visits */

	public static function run_all(): void {
		global $wpdb;
		$ids = $wpdb->get_col( 'SELECT id FROM ' . MNS_DB::table( 'recurring_plans' ) . " WHERE status = 'active' ORDER BY next_date ASC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( (array) $ids as $id ) {
			self::run( (int) $id );
		}
	}

	/** The patient's own plans (the page calls this so a due visit never waits for the next cron tick). */
	public static function run_account( int $account_user_id ): void {
		foreach ( self::for_account( $account_user_id ) as $plan ) {
			if ( 'active' === (string) $plan['status'] ) {
				self::run( (int) $plan['id'] );
			}
		}
	}

	/**
	 * Place every visit of one plan whose date is within LEAD_DAYS. One request at a time per plan.
	 */
	public static function run( int $plan_id ): void {
		self::locked(
			$plan_id,
			static function ( array $plan, array $meta ): void {
				if ( 'active' !== (string) $plan['status'] ) {
					return;
				}
				$today = MNS_Time::today_tehran();
				$until = ( new DateTimeImmutable( $today ) )->modify( '+' . self::LEAD_DAYS . ' days' )->format( 'Y-m-d' );
				foreach ( self::pending( $meta ) as $n ) {
					$date = self::session_date( (string) $meta['start'], (int) $meta['every'], $n );
					if ( $date > $until ) {
						break;
					}
					if ( $date < $today || ( $date === $today && MNS_Time::slot_started( $date, (string) $meta['slot'] ) ) ) {
						$meta['skipped'][ (string) $n ] = 'missed';
						continue;
					}
					try {
						$meta['sessions'][ (string) $n ] = array( 'order_id' => self::place( $plan, $meta, $n, $date ), 'date' => $date );
						unset( $meta['last_error'] );
					} catch ( \Throwable $e ) {
						/* tried again on the next run, until its date has passed */
						$meta['last_error'] = array( 'session' => $n, 'message' => $e->getMessage(), 'at' => MNS_Time::now_utc() );
						MNS_Log::error( 'recurring_visit_not_placed', array( 'plan_id' => (int) $plan['id'], 'session' => $n, 'err' => $e->getMessage() ) );
						try {
							MNS_Sms::recurring_failed( (int) $plan['id'], (int) $plan['patient_id'], $n, $date );
						} catch ( \Throwable $sms ) {
							MNS_Log::error( 'recurring_sms_failed', array( 'plan_id' => (int) $plan['id'], 'err' => $sms->getMessage() ) );
						}
						break;
					}
					self::save( $plan, $meta ); // after each order, so a crash cannot place it twice.
				}
				self::save( $plan, $meta );
			}
		);
	}

	/**
	 * One visit as an ordinary order (no nurse found = it stays «ثبت‌شده» for support, like any order).
	 *
	 * @return int Order id.
	 */
	private static function place( array $plan, array $meta, int $n, string $date ): int {
		global $wpdb;
		$orders   = MNS_DB::table( 'orders' );
		$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$orders} WHERE plan_id = %d AND session_no = %d", (int) $plan['id'], $n ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $existing > 0 ) {
			return $existing;
		}
		$params = array_merge(
			(array) $meta['request'],
			array(
				'patient_id'        => (int) $plan['patient_id'],
				'date'              => $date,
				'slot'              => (string) $meta['slot'],
				'source'            => 'recurring',
				'actor_user_id'     => 0,
				'actor_role'        => 'system',
				'admin_force_avail' => true,
			)
		);
		$result = MNS_Orders::create_from_request( (int) $plan['account_user_id'], $params );
		$id     = (int) ( $result['order']['id'] ?? 0 );
		if ( $id <= 0 ) {
			throw MNS_Error::server( 'ثبت نوبت ممکن نشد.' );
		}
		$set = array( 'plan_id' => (int) $plan['id'], 'session_no' => $n );
		if ( '' !== (string) ( $meta['phone'] ?? '' ) ) {
			$set['contact_phone'] = (string) $meta['phone']; // the number confirmed for the first visit.
		}
		$wpdb->update( $orders, $set, array( 'id' => $id ) );
		return $id;
	}

	/* ------------------------------------------------------------------ the patient's actions */

	/**
	 * @throws MNS_Error When the plan is not the account's or the action does not fit its state.
	 */
	public static function change( int $account_user_id, int $plan_id, string $action, int $session = 0 ): void {
		$found = false;
		$error = null;
		self::locked(
			$plan_id,
			static function ( array $plan, array $meta ) use ( $account_user_id, $action, $session, &$found, &$error ): void {
				if ( (int) $plan['account_user_id'] !== $account_user_id ) {
					return;
				}
				$found  = true;
				$status = (string) $plan['status'];
				if ( 'pause' === $action && 'active' === $status ) {
					$plan['status'] = 'paused';
				} elseif ( 'resume' === $action && 'paused' === $status ) {
					$plan['status'] = 'active';
					$today          = MNS_Time::today_tehran();
					foreach ( self::pending( $meta ) as $n ) {
						if ( self::session_date( (string) $meta['start'], (int) $meta['every'], $n ) < $today ) {
							$meta['skipped'][ (string) $n ] = 'paused';
						}
					}
				} elseif ( 'end' === $action && in_array( $status, array( 'active', 'paused' ), true ) ) {
					$plan['status'] = 'ended';
				} elseif ( 'skip' === $action && in_array( $status, array( 'active', 'paused' ), true ) && in_array( $session, self::pending( $meta ), true ) ) {
					$meta['skipped'][ (string) $session ] = 'patient';
				} else {
					$error = 'این کار در وضعیت فعلی برنامه ممکن نیست.';
					return;
				}
				self::save( $plan, $meta );
			}
		);
		if ( ! $found ) {
			throw MNS_Error::not_found( 'این برنامه پیدا نشد.' );
		}
		if ( $error ) {
			throw MNS_Error::bad_state( $error );
		}
		if ( 'resume' === $action ) {
			self::run( $plan_id );
		}
	}

	/* ------------------------------------------------------------------ storage */

	/** Visit numbers that have no order yet and were not skipped. */
	public static function pending( array $meta ): array {
		$out = array();
		for ( $n = 2; $n <= (int) ( $meta['total'] ?? 0 ); $n++ ) {
			if ( ! isset( $meta['sessions'][ (string) $n ] ) && ! isset( $meta['skipped'][ (string) $n ] ) ) {
				$out[] = $n;
			}
		}
		return $out;
	}

	/** Run $work with the freshly read plan while holding its lock. */
	private static function locked( int $plan_id, callable $work ): void {
		global $wpdb;
		$lock = 'mns_plan_' . $plan_id;
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) ) ) {
			return;
		}
		try {
			$plan = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'recurring_plans' ) . ' WHERE id = %d', $plan_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			$meta = is_array( $plan ) ? json_decode( (string) $plan['meta'], true ) : null;
			if ( is_array( $meta ) && ! empty( $meta['start'] ) ) {
				$work( $plan, $meta );
			}
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/** Write the plan back with the figures that follow from its visits. */
	private static function save( array $plan, array $meta ): void {
		global $wpdb;
		$pending = self::pending( $meta );
		$status  = (string) $plan['status'];
		if ( 'active' === $status && ! $pending ) {
			$status = 'finished';
		}
		$next = $pending ? self::session_date( (string) $meta['start'], (int) $meta['every'], $pending[0] ) : null;
		$wpdb->update(
			MNS_DB::table( 'recurring_plans' ),
			array(
				'status'     => $status,
				'remaining'  => count( $pending ),
				'next_date'  => $next,
				'meta'       => wp_json_encode( $meta ),
				'updated_at' => MNS_Time::now_utc(),
			),
			array( 'id' => (int) $plan['id'] )
		);
	}

	/* ------------------------------------------------------------------ what the pages show */

	/** «هر شنبه» · «یک‌روز در میان» · «هر روز». */
	public static function pattern_label( string $pattern, string $start ): string {
		if ( 'daily' === $pattern ) {
			return 'هر روز';
		}
		if ( 'every_other' === $pattern ) {
			return 'یک‌روز در میان';
		}
		$weekday = (int) ( new DateTimeImmutable( $start ) )->format( 'w' ); // 0 = Sunday.
		return 'هر ' . MNS_Format::weekday_names()[ ( $weekday + 1 ) % 7 ];
	}

	/** The window as «ساعت ۸ تا ۱۲» and its first hour. */
	private static function slot( string $slot_id ): array {
		$slots = MNS_Settings::get( 'slots' );
		foreach ( is_array( $slots ) ? $slots : MNS_Settings::default_slots() as $s ) {
			if ( is_array( $s ) && (string) ( $s['id'] ?? '' ) === $slot_id ) {
				$from = (int) ( $s['start_hour'] ?? 0 );
				return array( 'from' => $from, 'label' => MNS_Format::digits( 'ساعت ' . $from . ' تا ' . (int) ( $s['end_hour'] ?? 0 ) ) );
			}
		}
		return array( 'from' => (int) $slot_id, 'label' => '' );
	}

	/**
	 * Programs of an account for the «خدمات دوره‌ای» page, running ones first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function programs( int $account_user_id ): array {
		$plans = self::for_account( $account_user_id );
		if ( ! $plans ) {
			return array();
		}
		global $wpdb;
		$ids    = implode( ',', array_map( static function ( $p ) { return (int) $p['id']; }, $plans ) );
		$orders = MNS_DB::table( 'orders' );
		$rows   = $wpdb->get_results( "SELECT id, code, status, service_date, slot_id, session_no, plan_id FROM {$orders} WHERE plan_id IN ({$ids})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$by     = array();
		foreach ( (array) $rows as $r ) {
			$by[ (int) $r['plan_id'] ][ (int) $r['session_no'] ] = $r;
		}
		$view_url = MNS_Pages::panel_url( 'patient', 'order-view' );
		$out      = array();
		foreach ( $plans as $plan ) {
			$meta = json_decode( (string) $plan['meta'], true );
			if ( ! is_array( $meta ) || empty( $meta['start'] ) ) {
				continue;
			}
			$total  = (int) $meta['total'];
			$status = (string) $plan['status'];
			$slot   = self::slot( (string) $meta['slot'] );
			$mine   = $by[ (int) $plan['id'] ] ?? array();
			$done   = 0;
			$lost   = count( (array) ( $meta['skipped'] ?? array() ) );
			$next   = array();
			for ( $n = 1; $n <= $total; $n++ ) {
				$order = $mine[ $n ] ?? null;
				if ( $order ) {
					if ( in_array( (string) $order['status'], self::DONE, true ) ) {
						++$done;
					} elseif ( 'cancelled' === (string) $order['status'] ) {
						++$lost;
					} else {
						$next[] = array(
							'session' => $n,
							'when'    => (string) $order['service_date'] . ' ' . sprintf( '%02d:00', self::slot( (string) $order['slot_id'] )['from'] ),
							'status'  => 'submitted',
							'url'     => add_query_arg( 'mns_order', (string) $order['code'], $view_url ),
						);
					}
				} elseif ( in_array( $status, array( 'active', 'paused' ), true ) && in_array( $n, self::pending( $meta ), true ) ) {
					$next[] = array(
						'session' => $n,
						'when'    => self::session_date( (string) $meta['start'], (int) $meta['every'], $n ) . ' ' . sprintf( '%02d:00', $slot['from'] ),
						'status'  => 'planned',
						'url'     => '',
					);
				}
			}
			foreach ( $next as $k => $row ) {
				$next[ $k ]['label'] = MNS_Format::digits( 'نوبت ' . $row['session'] . ' از ' . $total );
			}
			$over  = 'ended' === $status || ( 'finished' === $status && ! $next );
			$names = array();
			foreach ( (array) ( $meta['request']['items'] ?? array() ) as $item ) {
				$service = MNS_Services::get( (int) ( $item['service_id'] ?? 0 ) );
				if ( $service ) {
					$names[] = (string) $service['name'];
				}
			}
			if ( ! $names ) {
				$service = MNS_Services::get( (int) $plan['service_id'] );
				$names[] = $service ? (string) $service['name'] : 'خدمت';
			}
			$patient = '';
			try {
				$row     = MNS_Patients::get_owned( (int) $plan['patient_id'], $account_user_id );
				$patient = (string) ( $row['name'] ?? '' );
			} catch ( MNS_Error $e ) {
				$patient = '';
			}
			$out[] = array(
				'id'             => (string) (int) $plan['id'],
				'service'        => MNS_Order_Items::title( $names ),
				'patient'        => $patient,
				'pattern'        => self::pattern_label( (string) $plan['pattern'], (string) $meta['start'] ),
				'pattern_detail' => $slot['label'],
				'status'         => $over ? 'ended' : ( 'paused' === $status ? 'paused' : 'active' ),
				'status_label'   => $over ? 'پایان‌یافته' : ( 'paused' === $status ? 'متوقف' : 'فعال' ),
				'closed'         => 'finished' === $status || 'ended' === $status,
				'done'           => $done,
				'total'          => max( 1, $total - $lost ),
				'slots'          => $over ? array() : $next,
				'error'          => 'active' === $status ? (string) ( $meta['last_error']['message'] ?? '' ) : '',
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$rank = array( 'active' => 0, 'paused' => 1, 'ended' => 2 );
				return $rank[ $a['status'] ] <=> $rank[ $b['status'] ];
			}
		);
		return $out;
	}

	/**
	 * «نوبت n از m» of an order, or null when it belongs to no plan.
	 *
	 * @param array<string,mixed> $order Order row.
	 * @return array{n:int,of:int}|null
	 */
	public static function session_info( array $order ): ?array {
		$plan_id = (int) ( $order['plan_id'] ?? 0 );
		if ( $plan_id <= 0 ) {
			return null;
		}
		global $wpdb;
		$meta = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT meta FROM ' . MNS_DB::table( 'recurring_plans' ) . ' WHERE id = %d', $plan_id ) ), true ); // phpcs:ignore WordPress.DB.PreparedSQL
		return is_array( $meta ) && ! empty( $meta['total'] ) ? array( 'n' => (int) $order['session_no'], 'of' => (int) $meta['total'] ) : null;
	}
}

MNS_Recurring::boot();
