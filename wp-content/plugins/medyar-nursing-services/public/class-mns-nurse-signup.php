<?php
/**
 * Nurse application: the form lives in "My account" (MNS_Nurse_MyAccount); this class handles the submit
 * and keeps the old /nursing-nurse-signup/ address working by sending people to the new place.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Signup {

	public static function boot(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_gate' ) );
		add_action( 'admin_post_mns_nurse_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_nopriv_mns_nurse_apply', array( __CLASS__, 'handle_apply_guest' ) );
	}

	/**
	 * Where the application form is (My account → "درخواست پنل پرستار").
	 */
	public static function form_url(): string {
		return class_exists( 'MNS_Nurse_MyAccount', true ) ? MNS_Nurse_MyAccount::url() : home_url( '/my-account/' );
	}

	/**
	 * The old signup page address: guests log in first, everybody then lands on the new form.
	 */
	public static function maybe_gate(): void {
		if ( ! is_page() ) {
			return;
		}
		$tpl = get_page_template_slug();
		if ( 'mns-nurse-signup.php' !== $tpl && false === strpos( (string) $tpl, 'mns-nurse-signup' ) ) {
			global $post;
			if ( ! $post || 'nursing-nurse-signup' !== $post->post_name ) {
				return;
			}
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( MNS_Nurse_Access::login_url( self::form_url() ) );
			exit;
		}
		wp_safe_redirect( self::form_url() );
		exit;
	}

	public static function handle_apply_guest(): void {
		wp_safe_redirect( MNS_Nurse_Access::login_url( self::form_url() ) );
		exit;
	}

	public static function handle_apply(): void {
		if ( ! is_user_logged_in() ) {
			self::handle_apply_guest();
		}
		check_admin_referer( 'mns_nurse_apply' );

		$user_id = get_current_user_id();
		// One "full name" input: the first word is the first name, the rest the last name.
		$full_name  = isset( $_POST['full_name'] ) ? trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( wp_unslash( $_POST['full_name'] ) ) ) ) : '';
		$name_split = '' === $full_name ? array() : explode( ' ', $full_name, 2 );
		$name_parts = array( (string) ( $name_split[0] ?? '' ), (string) ( $name_split[1] ?? '' ) );
		$data    = array(
			'first_name'      => $name_parts[0],
			'last_name'       => $name_parts[1],
			'gender'          => isset( $_POST['gender'] ) ? sanitize_key( wp_unslash( $_POST['gender'] ) ) : '',
			'national_id'     => isset( $_POST['national_id'] ) ? sanitize_text_field( wp_unslash( $_POST['national_id'] ) ) : '',
			'license_no'      => isset( $_POST['license_no'] ) ? sanitize_text_field( wp_unslash( $_POST['license_no'] ) ) : '',
			'qualification'   => isset( $_POST['qualification'] ) ? sanitize_text_field( wp_unslash( $_POST['qualification'] ) ) : '',
			'experience'      => isset( $_POST['experience'] ) ? sanitize_text_field( wp_unslash( $_POST['experience'] ) ) : '',
			'workplace'       => isset( $_POST['workplace'] ) ? sanitize_text_field( wp_unslash( $_POST['workplace'] ) ) : '',
			'about'           => isset( $_POST['about'] ) ? sanitize_text_field( wp_unslash( $_POST['about'] ) ) : '',
			'accept_contract' => ! empty( $_POST['accept_contract'] ) ? 1 : 0,
		);
		$week_json    = isset( $_POST['week'] ) ? (string) wp_unslash( $_POST['week'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and validated below.
		$regions_json = isset( $_POST['regions'] ) ? (string) wp_unslash( $_POST['regions'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and validated below.

		$files = array();
		foreach ( array( 'national_card', 'military_card', 'license_card' ) as $kind ) {
			if ( ! empty( $_FILES[ $kind ] ) && is_array( $_FILES[ $kind ] ) ) {
				$files[ $kind ] = $_FILES[ $kind ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in MNS_Files.
			}
		}

		try {
			// The schedule and regions are checked first so a bad pick never leaves a half-saved application.
			$avail = MNS_Nurse_Applications::normalize_availability( $week_json, $regions_json );
			MNS_Nurse_Applications::apply( $user_id, $data, $files );
			MNS_Nurse_Applications::save_availability( $user_id, $avail['week'], $avail['regions'] );
			wp_safe_redirect( add_query_arg( 'mns_sent', '1', self::form_url() ) );
			exit;
		} catch ( MNS_Error $e ) {
			// Same as affiliate signup: an already-queued application lands on the pending screen, not the form.
			if ( in_array( MNS_Nurse_Access::status( $user_id ), array( 'pending', 'approved', 'suspended' ), true ) ) {
				wp_safe_redirect( add_query_arg( 'mns_sent', '1', self::form_url() ) );
				exit;
			}
			self::remember_failure( $user_id, $data, $week_json, $regions_json, $e->getMessage(), (string) $e->field() );
			wp_safe_redirect( self::form_url() );
			exit;
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'nurse_apply_failed', array( 'err' => $e->getMessage() ) );
			if ( in_array( MNS_Nurse_Access::status( $user_id ), array( 'pending', 'approved', 'suspended' ), true ) ) {
				wp_safe_redirect( add_query_arg( 'mns_sent', '1', self::form_url() ) );
				exit;
			}
			self::remember_failure( $user_id, $data, $week_json, $regions_json, 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.', '' );
			wp_safe_redirect( self::form_url() );
			exit;
		}
	}

	/**
	 * Keep what was typed (not the files) and the reason for a few minutes so the form can show it again.
	 *
	 * @param array<string,mixed> $data Posted scalars.
	 */
	private static function remember_failure( int $user_id, array $data, string $week_json, string $regions_json, string $message, string $field ): void {
		set_transient(
			'mns_nurse_apply_form_' . $user_id,
			array(
				'data'    => $data,
				'week'    => $week_json,
				'regions' => $regions_json,
				'message' => $message,
				'field'   => $field,
			),
			600
		);
	}
}
