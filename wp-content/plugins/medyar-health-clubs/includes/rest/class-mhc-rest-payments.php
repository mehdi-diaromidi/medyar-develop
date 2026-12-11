<?php
/**
 * Patient course payment REST.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_REST_Payments {

	public static function register(): void {
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/pay',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_pay' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/pay-wallet',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_pay_wallet' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/courses/(?P<id>\d+)/pay-test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_pay_test' ),
				'permission_callback' => array( __CLASS__, 'perm_patient' ),
			)
		);
		register_rest_route(
			MHC_REST::NS,
			'/payments/return',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_return' ),
				'permission_callback' => '__return_true',
			)
		);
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
	public static function post_pay( $request ) {
		$uid = get_current_user_id();
		$id  = (int) $request['id'];
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$wallet = isset( $params['wallet_part'] ) ? (int) $params['wallet_part'] : 0;
		try {
			$out = MHC_Payments::start_pay( $id, $uid, $wallet );
			return MHC_REST::success( $out );
		} catch ( \Throwable $e ) {
			return self::map_error( $e );
		}
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_pay_wallet( $request ) {
		$uid = get_current_user_id();
		$id  = (int) $request['id'];
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$seen = isset( $params['amount'] ) ? (int) $params['amount'] : 0;
		try {
			$out = MHC_Payments::pay_with_wallet( $id, $uid, $seen );
			return MHC_REST::success( $out );
		} catch ( \Throwable $e ) {
			return self::map_error( $e );
		}
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_pay_test( $request ) {
		$uid = get_current_user_id();
		$id  = (int) $request['id'];
		try {
			$out = MHC_Payments::test_pay( $id, $uid );
			return MHC_REST::success( $out );
		} catch ( \Throwable $e ) {
			return self::map_error( $e );
		}
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_return( $request ) {
		$authority = isset( $_GET['Authority'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['Authority'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status    = isset( $_GET['Status'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['Status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$result    = MHC_Payments::handle_return( $authority, $status );
		$course_id = 0;
		if ( '' !== $authority && MHC_Migrations::tables_ready() ) {
			global $wpdb;
			$pt = MHC_DB::table( 'payments' );
			$course_id = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT course_id FROM {$pt} WHERE authority = %s ORDER BY id DESC LIMIT 1", $authority ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}
		$url = add_query_arg(
			array(
				'mhc_result' => $result,
				'course'     => $course_id > 0 ? $course_id : null,
			),
			MHC_Pages::course_url( $course_id )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * @return WP_REST_Response
	 */
	private static function map_error( \Throwable $e ) {
		$code = $e->getMessage();
		$map  = array(
			'not_found'          => array( 'دوره پیدا نشد.', 404 ),
			'forbidden'          => array( 'اجازه‌ی این کار را ندارید.', 403 ),
			'not_payable'        => array( 'این دوره قابل پرداخت نیست.', 400 ),
			'bad_amount'         => array( 'مبلغ نامعتبر است.', 400 ),
			'wallet_unavailable' => array( 'کیف پول در حال حاضر در دسترس نیست.', 400 ),
			'busy'               => array( 'پرداخت در حال انجام است. کمی بعد تازه کنید.', 409 ),
			'stale_amount'       => array( 'مبلغ تغییر کرده است. صفحه را تازه کنید.', 409 ),
			'insufficient'       => array( 'موجودی کیف پول کافی نیست.', 400 ),
			'debit_failed'       => array( 'برداشت از کیف پول انجام نشد.', 500 ),
			'gateway_missing'    => array( 'درگاه پرداخت در دسترس نیست.', 500 ),
			'initiate_failed'    => array( 'شروع پرداخت ناموفق بود.', 502 ),
			'transition_failed'  => array( 'ثبت پرداخت کامل نشد.', 500 ),
		);
		$pair = $map[ $code ] ?? array( 'پرداخت ممکن نشد.', 400 );
		return MHC_REST::fail( $pair[0], (int) $pair[1], 'ERR_PAY' );
	}
}
