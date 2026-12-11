<?php
/**
 * Doctor REST: availability switch + invite SMS.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_REST_Doctor {

	public static function register(): void {
		register_rest_route(
			MHC_REST::NS,
			'/doctor/me/available',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_available' ),
				'permission_callback' => array( __CLASS__, 'perm_approved_doctor' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/doctor/me/invite-sms',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_invite_sms' ),
				'permission_callback' => array( __CLASS__, 'perm_approved_doctor' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/doctor/courses/(?P<id>\d+)/decision',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_decision' ),
				'permission_callback' => array( __CLASS__, 'perm_approved_doctor' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/doctor/courses/(?P<id>\d+)/seen',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_seen' ),
				'permission_callback' => array( __CLASS__, 'perm_approved_doctor' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/doctor/courses/(?P<id>\d+)/write-rx',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_prescription' ),
				'permission_callback' => array( __CLASS__, 'perm_approved_doctor' ),
			)
		);
	}

	/**
	 * @return bool|WP_Error
	 */
	public static function perm_approved_doctor() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'ERR_AUTH', 'برای ادامه وارد شوید.', array( 'status' => 401 ) );
		}
		if ( ! MHC_Access::is_approved_doctor() && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'ERR_FORBIDDEN', 'اجازه‌ی این کار را ندارید.', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_available( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		if ( ! is_array( $params ) || ! array_key_exists( 'on', $params ) ) {
			return MHC_REST::fail( 'مقدار پذیرش الزامی است.', 400, 'ERR_VALIDATION' );
		}
		$on  = (bool) $params['on'];
		$row = MHC_Access::approved_doctor();
		if ( ! $row && current_user_can( 'manage_options' ) ) {
			$row = MHC_Access::doctor_row();
		}
		if ( ! is_array( $row ) || empty( $row['id'] ) ) {
			return MHC_REST::fail( 'پزشک یافت نشد.', 404, 'ERR_NOT_FOUND' );
		}
		global $wpdb;
		$r = $wpdb->update(
			MHC_DB::table( 'doctors' ),
			array(
				'available'  => $on ? 1 : 0,
				'updated_at' => MHC_Clock::now_utc(),
			),
			array( 'id' => (int) $row['id'] ),
			array( '%d', '%s' ),
			array( '%d' )
		);
		if ( false === $r ) {
			return MHC_REST::fail( 'ذخیره ممکن نشد.', 500, 'ERR_SERVER' );
		}
		MHC_Audit::log(
			'doctor_available',
			'doctor',
			(int) $row['id'],
			array( 'available' => (int) ( $row['available'] ?? 0 ) ),
			array( 'available' => $on ? 1 : 0 )
		);
		return MHC_REST::success(
			array(
				'available' => $on,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_invite_sms( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$phone = isset( $params['phone'] ) ? (string) $params['phone'] : '';
		if ( class_exists( 'MNS_Format', false ) ) {
			$phone = MNS_Format::to_latin_digits( $phone );
		}
		$row = MHC_Access::approved_doctor();
		if ( ! is_array( $row ) ) {
			return MHC_REST::fail( 'پزشک یافت نشد.', 404, 'ERR_NOT_FOUND' );
		}
		$result = MHC_Invites::send_sms_invite( $row, $phone );
		if ( empty( $result['ok'] ) ) {
			$status = ( isset( $result['sent'], $result['limit'] ) && (int) $result['sent'] >= (int) $result['limit'] ) ? 429 : 400;
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => array(
						'code'    => 'ERR_INVITE',
						'message' => (string) ( $result['message'] ?? 'ارسال ناموفق بود.' ),
					),
					'data'  => array(
						'sent'  => (int) ( $result['sent'] ?? 0 ),
						'limit' => (int) ( $result['limit'] ?? MHC_Invites::daily_limit() ),
					),
				),
				$status
			);
		}
		return MHC_REST::success( $result );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_decision( $request ) {
		$id     = (int) $request['id'];
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$result = MHC_Doctor_Decisions::decide( $id, get_current_user_id(), is_array( $params ) ? $params : array() );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		$status   = (string) ( $result['status'] ?? '' );
		$redirect = MHC_Pages::panel_url( 'doctor', 'patients' );
		return MHC_REST::success(
			array(
				'course_id' => $id,
				'status'    => $status,
				'decision'  => (string) ( $result['decision'] ?? '' ),
				'redirect'  => $redirect,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_seen( $request ) {
		$id     = (int) $request['id'];
		$result = MHC_Doctor_Decisions::mark_seen( $id, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		return MHC_REST::success(
			array(
				'course_id' => $id,
				'status'    => (string) ( $result['status'] ?? '' ),
				'redirect'  => MHC_Pages::panel_url( 'doctor', 'patients' ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_prescription( $request ) {
		$id     = (int) $request['id'];
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$result = MHC_Prescriptions::create( $id, get_current_user_id(), is_array( $params ) ? $params : array() );
		if ( is_wp_error( $result ) ) {
			return MHC_REST::fail( $result->get_error_message(), self::error_status( $result ), $result->get_error_code() );
		}
		$rx = $result['prescription'] ?? null;
		return MHC_REST::success(
			array(
				'course_id' => $id,
				'status'    => (string) ( ( $result['course']['status'] ?? 'prescribed' ) ),
				'number'    => is_array( $rx ) ? (string) ( $rx['number'] ?? '' ) : '',
				'redirect'  => MHC_Pages::panel_url( 'doctor', 'patients' ),
			)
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
