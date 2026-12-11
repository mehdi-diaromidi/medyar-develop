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
			'/courses/(?P<id>\d+)/coupon',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'post_coupon' ),
					'permission_callback' => array( __CLASS__, 'perm_patient' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'delete_coupon' ),
					'permission_callback' => array( __CLASS__, 'perm_patient' ),
				),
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
	 * The patient applies a discount code on the unpaid course.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function post_coupon( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$code = isset( $params['code'] ) ? sanitize_text_field( (string) $params['code'] ) : '';
		try {
			$course = self::unpaid_course( (int) $request['id'] );
			// Repeated wrong tries from one account are slowed down.
			$key  = 'mhc_cpn_try_' . get_current_user_id();
			$hits = (int) get_transient( $key );
			if ( $hits >= 10 ) {
				return MHC_REST::fail( 'چند بار پشت سر هم کد اشتباه وارد شد؛ چند دقیقه بعد دوباره امتحان کنید.', 400, 'ERR_COUPON' );
			}
			try {
				$quote = MHC_Coupons::apply( $course, $code );
			} catch ( MNS_Error $e ) {
				set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );
				return MHC_REST::fail( $e->getMessage(), 400, 'ERR_COUPON' );
			}
			return MHC_REST::success( self::coupon_payload( $quote ) );
		} catch ( \Throwable $e ) {
			return self::map_error( $e );
		}
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function delete_coupon( $request ) {
		try {
			$course = self::unpaid_course( (int) $request['id'] );
			MHC_Coupons::release( (int) $course['id'] );
			return MHC_REST::success( self::coupon_payload( MHC_Coupons::quote( $course ) ) );
		} catch ( \Throwable $e ) {
			return self::map_error( $e );
		}
	}

	/**
	 * The quote plus what the payment box shows: formatted amounts and the wallet split for the new total.
	 *
	 * @param array<string,mixed> $quote MHC_Coupons::quote().
	 * @return array<string,mixed>
	 */
	private static function coupon_payload( array $quote ): array {
		$balance = (int) MHC_Payments::wallet_balance( get_current_user_id() );
		$final   = (int) $quote['final'];
		$split   = $final > 0 ? MHC_Payments::wallet_part( $final, $balance ) : 0;
		return $quote + array(
			'list_txt'  => MNS_Format::toman( (int) $quote['list'] ),
			'off_txt'   => MNS_Format::number( (int) $quote['discount'] ),
			'final_txt' => $final > 0 ? MNS_Format::toman( $final ) : 'رایگان',
			'split'     => $split,
			'split_txt' => MNS_Format::toman( $split ),
		);
	}

	/**
	 * The current user's unpaid course with its full price (no discount applied).
	 *
	 * @return array<string,mixed>
	 */
	private static function unpaid_course( int $id ): array {
		$course = MHC_Payments::payable_course( $id, get_current_user_id() );
		$course['price'] = (int) $course['list_price'];
		return $course;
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
