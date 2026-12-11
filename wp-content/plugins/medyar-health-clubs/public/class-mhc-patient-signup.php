<?php
/**
 * Patient signup (P-03) form handler.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Patient_Signup {

	public static function boot(): void {
		add_action( 'admin_post_mhc_patient_register', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_mhc_patient_register', array( __CLASS__, 'require_login' ) );
	}

	public static function require_login(): void {
		wp_safe_redirect( MHC_Access::login_url( MHC_Pages::panel_url( 'patient', 'signup' ) ) );
		exit;
	}

	public static function handle(): void {
		if ( ! is_user_logged_in() ) {
			self::require_login();
		}
		check_admin_referer( 'mhc_patient_register' );
		$user_id = get_current_user_id();
		$data    = self::posted();
		$result  = MHC_Patients::register( $user_id, $data );
		if ( is_wp_error( $result ) ) {
			$err_data = $result->get_error_data();
			self::flash( $user_id, $data, $result->get_error_message(), is_array( $err_data ) ? (string) ( $err_data['field'] ?? '' ) : '' );
			wp_safe_redirect( MHC_Pages::panel_url( 'patient', 'signup' ) );
			exit;
		}
		$course_id = (int) ( $result['id'] ?? 0 );
		$url       = add_query_arg( 'course', $course_id, MHC_Pages::panel_url( 'patient', 'course' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function posted(): array {
		$birth_raw = isset( $_POST['birth_date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['birth_date'] ) ) : '';
		return array(
			'patient_pick'     => isset( $_POST['patient_pick'] ) ? sanitize_key( wp_unslash( (string) $_POST['patient_pick'] ) ) : 'self',
			'first_name'       => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['first_name'] ) ) : '',
			'last_name'        => isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['last_name'] ) ) : '',
			'national_id'      => isset( $_POST['national_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['national_id'] ) ) : '',
			'birth_date'       => self::jalali_to_ymd( $birth_raw ),
			'birth_date_raw'   => $birth_raw,
			'gender'           => isset( $_POST['gender'] ) ? sanitize_key( wp_unslash( (string) $_POST['gender'] ) ) : '',
			'province'         => isset( $_POST['province'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['province'] ) ) : '',
			'city_id'          => isset( $_POST['city_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['city_id'] ) ) : '',
			'insurance_base'   => isset( $_POST['insurance_base'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['insurance_base'] ) ) : '',
			'insurance_no'     => isset( $_POST['insurance_no'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['insurance_no'] ) ) : '',
			'insurance_extra'  => isset( $_POST['insurance_extra'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['insurance_extra'] ) ) : '',
			'consent'          => ! empty( $_POST['consent'] ),
		);
	}

	/** Convert «۱۴۰۰/۰۱/۰۲» or «1400/1/2» to Y-m-d Gregorian, or '' on failure. */
	public static function jalali_to_ymd( string $raw ): string {
		if ( class_exists( 'MNS_Format' ) ) {
			$raw = MNS_Format::to_latin_digits( $raw );
		} else {
			$raw = strtr(
				$raw,
				array(
					'۰' => '0',
					'۱' => '1',
					'۲' => '2',
					'۳' => '3',
					'۴' => '4',
					'۵' => '5',
					'۶' => '6',
					'۷' => '7',
					'۸' => '8',
					'۹' => '9',
				)
			);
		}
		$raw = trim( str_replace( array( '-', '.' ), '/', $raw ) );
		if ( ! preg_match( '#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $raw, $m ) ) {
			return '';
		}
		$jy = (int) $m[1];
		$jm = (int) $m[2];
		$jd = (int) $m[3];
		// Autoload MNS_Format if needed (admin-post may not have front assets loaded).
		if ( ! class_exists( 'MNS_Format' ) || ! is_callable( array( 'MNS_Format', 'j2g' ) ) ) {
			return '';
		}
		$g = MNS_Format::j2g( $jy, $jm, $jd );
		if ( ! is_array( $g ) || count( $g ) < 3 ) {
			return '';
		}
		return sprintf( '%04d-%02d-%02d', (int) $g[0], (int) $g[1], (int) $g[2] );
	}

	/**
	 * @param array<string,mixed> $data Posted fields.
	 */
	private static function flash( int $user_id, array $data, string $message, string $field = '' ): void {
		set_transient(
			'mhc_patient_signup_' . $user_id,
			array(
				'data'    => $data,
				'message' => $message,
				'field'   => sanitize_key( $field ),
			),
			10 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * @return array{data:array<string,mixed>,message:string,field?:string}|null
	 */
	public static function pull_flash( int $user_id ): ?array {
		$key = 'mhc_patient_signup_' . $user_id;
		$v   = get_transient( $key );
		delete_transient( $key );
		return is_array( $v ) ? $v : null;
	}
}
