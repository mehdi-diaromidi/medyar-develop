<?php
/**
 * REST: invoice pay + Zarinpal return (RUN-F / T-F.2–T-F.3).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_REST_Payments {

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		register_rest_route(
			MNS_REST::NS,
			'/invoices/(?P<number>[A-Za-z0-9\-_]+)/pay',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'pay' ),
				'permission_callback' => array( 'MNS_REST', 'permission_patient' ),
			)
		);
		register_rest_route(
			MNS_REST::NS,
			'/invoices/(?P<number>[A-Za-z0-9\-_]+)/pay-wallet',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'pay_wallet' ),
				'permission_callback' => array( 'MNS_REST', 'permission_patient' ),
			)
		);
		register_rest_route(
			MNS_REST::NS,
			'/invoices/(?P<number>[A-Za-z0-9\-_]+)/dispute',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'dispute' ),
				'permission_callback' => array( 'MNS_REST', 'permission_patient' ),
			)
		);
		register_rest_route(
			MNS_REST::NS,
			'/payments/return',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'gateway_return' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function pay( $request ) {
		$uid = get_current_user_id();
		if ( ! MNS_REST::rate_limit( 'inv_pay_' . $uid, 10, 60 ) ) {
			return MNS_REST::fail( MNS_Error::rate_limit(), $request );
		}
		$number = sanitize_text_field( (string) $request['number'] );
		// Ignore any client-supplied amount — server reads invoice row only.
		// «wallet_part» is only compared with what the server works out from the balance.
		try {
			$out = MNS_Payments::start_pay( $number, $uid, absint( $request->get_param( 'wallet_part' ) ) );
			return MNS_REST::success(
				array(
					'redirect_url' => (string) $out['redirect_url'],
					'reused'       => ! empty( $out['reused'] ),
				),
				$request
			);
		} catch ( MNS_Error $e ) {
			return MNS_REST::fail( $e, $request );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'invoice_pay_exception', array( 'err' => $e->getMessage() ) );
			return MNS_REST::fail( MNS_Error::server(), $request );
		}
	}

	/**
	 * Pay from the wallet.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function pay_wallet( $request ) {
		$uid = get_current_user_id();
		if ( ! MNS_REST::rate_limit( 'inv_pay_' . $uid, 10, 60 ) ) {
			return MNS_REST::fail( MNS_Error::rate_limit(), $request );
		}
		$number = sanitize_text_field( (string) $request['number'] );
		try {
			$out = MNS_Payments::pay_with_wallet( $number, $uid, absint( $request->get_param( 'amount' ) ) );
			return MNS_REST::success(
				array(
					'paid'         => ! empty( $out['paid'] ),
					'redirect_url' => add_query_arg( 'mns_result', 'success', MNS_Patient_Invoices::view_url( $number ) ),
				),
				$request
			);
		} catch ( MNS_Error $e ) {
			return MNS_REST::fail( $e, $request );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'invoice_wallet_pay_exception', array( 'err' => $e->getMessage() ) );
			return MNS_REST::fail( MNS_Error::server(), $request );
		}
	}

	/**
	 * «اعتراض به مبلغ»: locks the invoice until support has looked at it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function dispute( $request ) {
		$uid = get_current_user_id();
		if ( ! MNS_REST::rate_limit( 'inv_dispute_' . $uid, 5, 60 ) ) {
			return MNS_REST::fail( MNS_Error::rate_limit(), $request );
		}
		try {
			MNS_Invoice_Disputes::submit(
				sanitize_text_field( (string) $request['number'] ),
				$uid,
				(array) $request->get_param( 'lines' ),
				(string) $request->get_param( 'reason' )
			);
			return MNS_REST::success( array( 'status' => MNS_Invoice_Disputes::STATUS ), $request );
		} catch ( MNS_Error $e ) {
			return MNS_REST::fail( $e, $request );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'invoice_dispute_exception', array( 'err' => $e->getMessage() ) );
			return MNS_REST::fail( MNS_Error::server(), $request );
		}
	}

	/**
	 * Public gateway callback — redirect only.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function gateway_return( $request ) {
		$authority = (string) $request->get_param( 'Authority' );
		if ( '' === $authority ) {
			$authority = (string) $request->get_param( 'authority' );
		}
		$status = (string) $request->get_param( 'Status' );
		if ( '' === $status ) {
			$status = (string) $request->get_param( 'status' );
		}
		$url = MNS_Payments::handle_return( $authority, $status );
		$res = new WP_REST_Response( null, 302 );
		$res->header( 'Location', $url );
		$res->header( 'Cache-Control', 'private, no-store' );
		return $res;
	}
}
