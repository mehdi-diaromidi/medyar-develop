<?php
/**
 * Patient course REST: intake, schedule, slot record.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_REST_Course {

	public static function register(): void {
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/intake',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_intake' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/schedule',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_schedule' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/schedule-preview',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_preview' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/slots/(?P<id>\d+)/record',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_record' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/slots',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_slots' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/start-phase2',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_start_phase2' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/start-repeat',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_start_repeat' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/rate',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_rate' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/new',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_new_course' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/test-reset',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_test_reset' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/test-fill',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_test_fill' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
	}

	/**
	 * Test tool: course back to its first step.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_test_reset( $request ) {
		$result = MHC_Course_Reset::reset( (int) $request['id'], get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		return MHC_REST::success( $result );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_test_fill( $request ) {
		$result = MHC_Course_Reset::fill_random( (int) $request['id'], get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		return MHC_REST::success( $result );
	}

	/**
	 * @return bool|WP_Error
	 */
	public static function perm_patient() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'ERR_AUTH', 'برای ادامه وارد شوید.', array( 'status' => 401 ) );
		}
		return true;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_intake( $request ) {
		$uid    = get_current_user_id();
		$id     = (int) $request['id'];
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$result = MHC_Intakes::submit( $id, $uid, $params );
		if ( is_wp_error( $result ) ) {
			$resp = MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
			$info = $result->get_error_data();
			if ( is_array( $info ) && ! empty( $info['field'] ) ) {
				// Say which field is wrong so the form can mark it.
				$body                   = $resp->get_data();
				$body['error']['field'] = (string) $info['field'];
				if ( isset( $info['row'] ) ) {
					$body['error']['row'] = (int) $info['row'];
				}
				$resp->set_data( $body );
			}
			return $resp;
		}
		return MHC_REST::success(
			array(
				'course_id' => $id,
				'status'    => (string) ( $result['status'] ?? 'scheduling' ),
				'redirect'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $id,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_schedule( $request ) {
		$uid    = get_current_user_id();
		$id     = (int) $request['id'];
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$ymd  = sanitize_text_field( (string) ( $params['start_ymd'] ?? '' ) );
		$hhmm = sanitize_text_field( (string) ( $params['start_hour'] ?? '' ) );
		$result = MHC_Slots::start_schedule( $id, $uid, $ymd, $hhmm );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		return MHC_REST::success(
			array(
				'course_id' => $id,
				'status'    => (string) ( $result['status'] ?? 'monitoring' ),
				'redirect'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $id,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_preview( $request ) {
		$ymd  = sanitize_text_field( (string) $request->get_param( 'start_ymd' ) );
		$hhmm = sanitize_text_field( (string) $request->get_param( 'start_hour' ) );
		$rows = MHC_Slots::preview( $ymd, $hhmm );
		$out  = array();
		foreach ( $rows as $r ) {
			$due = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $r['due_local'], new DateTimeZone( MHC_Clock::tz() ) );
			$cls = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $r['closes_local'], new DateTimeZone( MHC_Clock::tz() ) );
			$jday = '';
			if ( $due && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
				$jday = MNS_Format::jdate_short( $due->getTimestamp() );
			}
			$out[] = array(
				'day'   => (int) $r['day'],
				'idx'   => (int) $r['idx'],
				'time'  => $due ? $due->format( 'G:i' ) : '',
				'until' => $cls ? $cls->format( 'G:i' ) : '',
				'jday'  => $jday,
				'jlong' => ( $due && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate' ) ) ) ? MNS_Format::jdate( $due->getTimestamp(), false ) : '',
			);
		}
		return MHC_REST::success( array( 'slots' => $out ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_record( $request ) {
		$uid    = get_current_user_id();
		$id     = (int) $request['id'];
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$result = MHC_Slots::record( $id, $uid, $params );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$extra = is_array( $data ) ? $data : array();
			$resp = MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
			if ( ! empty( $extra['fields'] ) ) {
				$body = $resp->get_data();
				if ( is_array( $body ) ) {
					$body['error']['fields'] = $extra['fields'];
					$resp->set_data( $body );
				}
			}
			return $resp;
		}
		$slots = $result['slots'] ?? array();
		return MHC_REST::success(
			array(
				'slot'  => self::public_slot( $result['slot'] ?? null ),
				'chart' => MHC_Slots::chart_payload( $slots ),
				'slots' => array_map( array( __CLASS__, 'public_slot' ), $slots ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_slots( $request ) {
		$uid = get_current_user_id();
		$id  = (int) $request['id'];
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND club = %s LIMIT 1", $id, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) || (int) ( $row['patient_user_id'] ?? 0 ) !== $uid ) {
			return MHC_REST::fail( 'اجازه‌ی این کار را ندارید.', 403, 'mhc_forbidden' );
		}
		$round = sanitize_key( (string) $request->get_param( 'round' ) );
		if ( '' === $round ) {
			$round = MHC_Slots::active_round( $row );
		}
		$slots = MHC_Slots::for_course( $id, $round );
		return MHC_REST::success(
			array(
				'round' => $round,
				'chart' => MHC_Slots::chart_payload( $slots ),
				'slots' => array_map( array( __CLASS__, 'public_slot' ), $slots ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_start_phase2( $request ) {
		$uid = get_current_user_id();
		$id  = (int) $request['id'];
		$result = MHC_Slots::start_phase2( $id, $uid );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		return MHC_REST::success(
			array(
				'course_id' => $id,
				'status'    => (string) ( $result['status'] ?? 'monitoring' ),
				'redirect'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $id,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_start_repeat( $request ) {
		$uid = get_current_user_id();
		$id  = (int) $request['id'];
		$result = MHC_Slots::start_repeat( $id, $uid );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		return MHC_REST::success(
			array(
				'course_id' => $id,
				'status'    => (string) ( $result['status'] ?? 'monitoring' ),
				'redirect'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $id,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_rate( $request ) {
		$uid = get_current_user_id();
		$id  = (int) $request['id'];
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$result = MHC_Ratings::submit( $id, $uid, $body );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		return MHC_REST::success( array( 'ok' => true ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_new_course( $request ) {
		$uid  = get_current_user_id();
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$result = MHC_Patients::open_new_course( $uid, $body );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		$cid = (int) ( $result['id'] ?? 0 );
		return MHC_REST::success(
			array(
				'course_id' => $cid,
				'status'    => (string) ( $result['status'] ?? 'pending_payment' ),
				'redirect'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $cid,
			)
		);
	}

	/**
	 * @param array<string,mixed>|null $slot Slot.
	 * @return array<string,mixed>|null
	 */
	private static function public_slot( $slot ) {
		if ( ! is_array( $slot ) ) {
			return null;
		}
		$due    = MHC_Slots::utc_to_tehran( (string) ( $slot['due_at'] ?? '' ) );
		$closes = MHC_Slots::utc_to_tehran( (string) ( $slot['closes_at'] ?? '' ) );
		$rec    = ! empty( $slot['recorded_at'] ) ? MHC_Slots::utc_to_tehran( (string) $slot['recorded_at'] ) : null;
		$states = array();
		foreach ( (array) ( $slot['states'] ?? array() ) as $k ) {
			$states[] = MHC_Slots::STATES[ $k ] ?? (string) $k;
		}
		$syms = array();
		foreach ( (array) ( $slot['symptoms'] ?? array() ) as $k ) {
			$syms[] = MHC_Slots::SYMPTOMS[ $k ] ?? (string) $k;
		}
		return array(
			'id'           => (int) ( $slot['id'] ?? 0 ),
			'day'          => (int) ( $slot['day'] ?? 1 ),
			'idx'          => (int) ( $slot['idx'] ?? 0 ),
			'status'       => (string) ( $slot['status'] ?? '' ),
			'due_hm'       => MHC_Slots::format_hm( $due ),
			'closes_hm'    => MHC_Slots::format_hm( $closes ),
			'recorded_hm'  => MHC_Slots::format_hm( $rec ),
			'r_sys'        => isset( $slot['r_sys'] ) ? (int) $slot['r_sys'] : null,
			'r_dia'        => isset( $slot['r_dia'] ) ? (int) $slot['r_dia'] : null,
			'l_sys'        => isset( $slot['l_sys'] ) ? (int) $slot['l_sys'] : null,
			'l_dia'        => isset( $slot['l_dia'] ) ? (int) $slot['l_dia'] : null,
			'pulse'        => isset( $slot['pulse'] ) ? (int) $slot['pulse'] : null,
			'states'       => $states,
			'symptoms'     => $syms,
			'symptom_other'=> (string) ( $slot['symptom_other'] ?? '' ),
			'note'         => (string) ( $slot['note'] ?? '' ),
		);
	}

	/**
	 * Respect WP_Error HTTP status when available.
	 */
	private static function error_status( WP_Error $error ): int {
		$data = $error->get_error_data();
		if ( is_array( $data ) && isset( $data['status'] ) ) {
			return max( 100, (int) $data['status'] );
		}
		return 400;
	}
}
