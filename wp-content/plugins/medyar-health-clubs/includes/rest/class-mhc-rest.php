<?php
/**
 * REST namespace mhc/v1.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_REST {

	public const NS = 'mhc/v1';

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		MHC_REST_Doctor::register();
		MHC_REST_Payments::register();
		MHC_REST_Course::register();
	}

	/**
	 * @param mixed $data Payload.
	 * @return WP_REST_Response
	 */
	public static function success( $data, int $status = 200 ) {
		return new WP_REST_Response(
			array(
				'ok'   => true,
				'data' => $data,
			),
			$status
		);
	}

	/**
	 * @return WP_REST_Response
	 */
	public static function fail( string $message, int $status = 400, string $code = 'ERR_MHC' ) {
		// The CDN in front of the site swaps any 4xx body for its own HTML page, so the form could not show
		// the reason. Plain validation errors (400) therefore go out as 200 with ok:false; access errors keep
		// their real code.
		$http = 400 === $status ? 200 : $status;
		return new WP_REST_Response(
			array(
				'ok'    => false,
				'error' => array(
					'code'    => $code,
					'message' => $message,
					'status'  => $status,
				),
			),
			$http
		);
	}
}
