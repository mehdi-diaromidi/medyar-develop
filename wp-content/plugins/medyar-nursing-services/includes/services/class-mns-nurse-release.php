<?php
/**
 * A nurse gives back an order that was assigned to them, before starting it. The patient's order stays: it returns
 * to «waiting for a nurse», another nurse is picked when assignment is automatic, otherwise support assigns one.
 *
 * An order the admin forced onto the nurse (outside the rules, with a reason) cannot be given back.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Release {

	/** Start of the payload of the order-log note that records a release (the nurse is the actor). */
	public const MARK = '{"release_nurse":';

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'route' ) );
		add_filter( 'mns_eligibility_candidate_ids', array( __CLASS__, 'without_released' ), 10, 2 );
	}

	public static function route(): void {
		register_rest_route(
			MNS_REST::NS,
			'/nurse/orders/(?P<code>[0-9]{5,6})/release',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_release' ),
				'permission_callback' => array( 'MNS_REST_Nurse', 'perm_approved' ),
			)
		);
	}

	/**
	 * Whether the nurse sees the cancel button for this order, and why it may be locked.
	 *
	 * @return array{forced:bool,reason:string}|null Null: not this nurse's order, or already started or closed.
	 */
	public static function state( string $code, int $nurse_id ): ?array {
		$order = self::own_order( $code, $nurse_id );
		if ( ! $order || MNS_Order_Status::ASSIGNED !== (string) $order['status'] ) {
			return null;
		}
		$reason = self::forced_reason( (int) $order['id'], $nurse_id );
		return array(
			'forced' => null !== $reason,
			'reason' => (string) $reason,
			'late'   => self::too_late( $order ),
			'hours'  => self::notice_hours(),
		);
	}

	/** Setting release_notice_hours: how long before the slot starts a nurse may still give an order back. */
	public static function notice_hours(): int {
		return max( 0, min( 72, (int) MNS_Settings::get( 'release_notice_hours' ) ) );
	}

	/** Past the notice period (or the slot already began): only support can change the order now. */
	public static function too_late( array $order ): bool {
		$start = MNS_Time::slot_start_ts( (string) $order['service_date'], (string) $order['slot_id'] );
		return $start <= 0 || MNS_Time::now() > $start - self::notice_hours() * HOUR_IN_SECONDS;
	}

	/** The admin's reason when the current assignment to this nurse was forced, otherwise null. */
	public static function forced_reason( int $order_id, int $nurse_id ): ?string {
		global $wpdb;
		$table = MNS_DB::table( 'audit' );
		if ( ! $table ) {
			return null;
		}
		// The latest assignment the admin made to this nurse decides.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT `after` FROM {$table} WHERE entity = 'order' AND entity_id = %d AND action IN ('assign','reassign') ORDER BY id DESC LIMIT 20", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id
			)
		);
		foreach ( (array) $rows as $json ) {
			$data = json_decode( (string) $json, true );
			if ( ! is_array( $data ) || (int) ( $data['nurse_user_id'] ?? 0 ) !== $nurse_id ) {
				continue;
			}
			return empty( $data['force'] ) ? null : trim( (string) ( $data['force_reason'] ?? '' ) );
		}
		return null;
	}

	/**
	 * @return string The order's status afterwards: «assigned» to somebody else, or «submitted» (waiting).
	 */
	public static function release( string $code, int $nurse_id, string $reason ): string {
		$reason = trim( $reason );
		if ( function_exists( 'mb_substr' ) ) {
			$reason = mb_substr( $reason, 0, 300 );
		}
		if ( strlen( $reason ) < 4 ) {
			throw MNS_Error::validation( 'دلیل لغو را بنویسید.', 'reason' );
		}
		$order = self::own_order( $code, $nurse_id );
		if ( ! $order ) {
			throw MNS_Error::not_found();
		}
		$order_id = (int) $order['id'];
		if ( null !== self::forced_reason( $order_id, $nurse_id ) ) {
			throw MNS_Error::forbidden( 'این سفارش به‌صورت اجباری به شما تخصیص داده شده و قابل لغو نیست.' );
		}

		if ( self::too_late( $order ) ) {
			throw MNS_Error::bad_state(
				sprintf( 'لغو فقط تا %s ساعت پیش از شروع بازه ممکن است؛ با پشتیبانی تماس بگیرید.', class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) self::notice_hours() ) : (string) self::notice_hours() )
			);
		}

		if ( MNS_Settings::get( 'release_needs_replacement' ) && ! self::has_replacement( $order, $nurse_id ) ) {
			throw MNS_Error::bad_state( 'پرستار جایگزینی برای این سفارش پیدا نشد و لغو ممکن نیست؛ با پشتیبانی تماس بگیرید.' );
		}

		// Through the order machine: one status change, one log row (with the release marker) and one
		// mns_order_transitioned hook (action «release», prev_nurse) for alerts and caches.
		MNS_Order_Machine::transition(
			'release',
			array(
				'order_id'      => $order_id,
				'nurse_user_id' => $nurse_id,
				'log_payload'   => self::MARK . $nurse_id . ',"note":' . wp_json_encode( 'انصراف پرستار: ' . $reason, JSON_UNESCAPED_UNICODE ) . '}',
			)
		);

		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'nurse_release', 'order', $order_id, array( 'nurse_user_id' => $nurse_id ), array( 'reason' => $reason ) );
		}

		// Automatic mode: hand it to the next suitable nurse now (the filter below leaves this one out).
		if ( 'auto' === (string) MNS_Settings::get( 'assignment_mode' ) && ! self::needs_support( $order_id, (int) $order['service_id'] ) ) {
			try {
				MNS_Assignment::auto_assign( $order_id, 0 );
				return MNS_Order_Status::ASSIGNED;
			} catch ( \Throwable $e ) {
				MNS_Log::error( 'release_reassign ' . $order_id . ': ' . $e->getMessage() );
			}
		}
		try {
			MNS_Sms::order_unstaffed( $order, $nurse_id );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'release_sms ' . $order_id . ': ' . $e->getMessage() );
		}
		return MNS_Order_Status::SUBMITTED;
	}

	/**
	 * Whether the system could hand the order to another nurse by itself right now. Checked before anything is
	 * changed, so a refused cancel leaves the order, the log and the messages untouched.
	 *
	 * @param array<string,mixed> $order    Order row.
	 * @param int                 $nurse_id The nurse who wants to leave.
	 */
	public static function has_replacement( array $order, int $nurse_id ): bool {
		$order_id = (int) $order['id'];
		if ( 'auto' !== (string) MNS_Settings::get( 'assignment_mode' ) || self::needs_support( $order_id, (int) $order['service_id'] ) ) {
			return false;
		}
		// Same candidates and ranking as the automatic assignment.
		$others = array_values(
			array_filter(
				array_map( 'intval', array_column( MNS_Assignment::suggestions( $order_id ), 'user_id' ) ),
				static function ( int $id ) use ( $nurse_id ): bool {
					return $id !== $nurse_id;
				}
			)
		);
		if ( ! $others ) {
			return false;
		}
		// «Only this nurse» (the patient's wish): nobody else may take it automatically.
		if ( class_exists( 'MNS_Preferred_Nurse', true ) ) {
			$wish = MNS_Preferred_Nurse::of_order( $order );
			if ( ! empty( $wish['only'] ) && ! empty( $wish['nurse_id'] ) && (int) $wish['nurse_id'] !== $others[0] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Orders this nurse gave back and no longer holds, latest visit first.
	 *
	 * @return array<int,array<string,mixed>> Order rows.
	 */
	public static function released_orders( int $nurse_id, string $code = '' ): array {
		global $wpdb;
		if ( $nurse_id <= 0 ) {
			return array();
		}
		$log    = MNS_DB::table( 'order_log' );
		$orders = MNS_DB::table( 'orders' );
		$alive  = class_exists( 'MNS_Trash', true ) ? ' AND ' . MNS_Trash::alive_sql() : '';
		$one    = '' !== $code ? $wpdb->prepare( ' AND code = %s', $code ) : '';
		$sql    = $wpdb->prepare(
			"SELECT * FROM {$orders} WHERE id IN (SELECT order_id FROM {$log} WHERE actor_user_id = %d AND actor_role = 'nurse' AND action = 'note' AND payload LIKE %s) AND (nurse_user_id IS NULL OR nurse_user_id <> %d)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$nurse_id,
			$wpdb->esc_like( self::MARK ) . '%',
			$nurse_id
		);
		$rows = $wpdb->get_results( $sql . $alive . $one . ' ORDER BY service_date DESC, id DESC LIMIT 50', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/** Whether one of the order's services is always coordinated by support. */
	private static function needs_support( int $order_id, int $service_id ): bool {
		$ids = array_map( 'intval', wp_list_pluck( MNS_Order_Items::for_order( $order_id ), 'service_id' ) );
		foreach ( $ids ? $ids : array( $service_id ) as $id ) {
			$service = MNS_Services::get( $id );
			if ( $service && ! empty( $service['manual_assign'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A nurse who gave back a visit is not offered another one for that same day and window.
	 *
	 * @param mixed $ids   Candidate nurse user ids.
	 * @param mixed $scope Eligibility scope (service_date, slot_id, …).
	 * @return mixed
	 */
	public static function without_released( $ids, $scope ) {
		if ( ! is_array( $ids ) || ! $ids || empty( $scope['service_date'] ) || empty( $scope['slot_id'] ) ) {
			return $ids;
		}
		global $wpdb;
		$log      = MNS_DB::table( 'order_log' );
		$orders   = MNS_DB::table( 'orders' );
		$released = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT l.actor_user_id FROM {$log} l INNER JOIN {$orders} o ON o.id = l.order_id WHERE o.service_date = %s AND o.slot_id = %s AND l.actor_role = 'nurse' AND l.action = 'note' AND l.payload LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(string) $scope['service_date'],
				(string) $scope['slot_id'],
				$wpdb->esc_like( self::MARK ) . '%'
			)
		);
		if ( ! $released ) {
			return $ids;
		}
		$released = array_map( 'intval', $released );
		return array_values(
			array_filter(
				$ids,
				static function ( $id ) use ( $released ) {
					return ! in_array( (int) $id, $released, true );
				}
			)
		);
	}

	/** @return array<string,mixed>|null */
	private static function own_order( string $code, int $nurse_id ): ?array {
		if ( $nurse_id <= 0 || '' === $code ) {
			return null;
		}
		$row = MNS_Nurse_Orders_Api::resolve_order_row( $code );
		return $row && (int) ( $row['nurse_user_id'] ?? 0 ) === $nurse_id ? $row : null;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_release( $request ) {
		try {
			$params = (array) $request->get_json_params();
			$status = self::release(
				sanitize_text_field( (string) $request['code'] ),
				get_current_user_id(),
				sanitize_textarea_field( (string) ( $params['reason'] ?? '' ) )
			);
			return MNS_REST::success( array( 'status' => $status ), $request );
		} catch ( MNS_Error $e ) {
			return MNS_REST::fail( $e, $request );
		}
	}

	/**
	 * How many orders each nurse gave back since a date (they count in the cancel rate, owner decision 2026-11-27).
	 *
	 * @param array<int,int> $nurse_ids Nurses.
	 * @return array<int,int> nurse_id => count.
	 */
	public static function counts_since( array $nurse_ids, string $since_date ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $nurse_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', $ids );
		$log  = MNS_DB::table( 'order_log' );
		$ord  = MNS_DB::table( 'orders' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.actor_user_id AS nid, COUNT(DISTINCT l.order_id) AS c FROM {$log} l INNER JOIN {$ord} o ON o.id = l.order_id WHERE l.actor_role = 'nurse' AND l.action = 'note' AND l.actor_user_id IN ({$in}) AND o.service_date >= %s AND l.payload LIKE %s GROUP BY l.actor_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$since_date,
				$wpdb->esc_like( self::MARK ) . '%'
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['nid'] ] = (int) $r['c'];
		}
		return $out;
	}
}
