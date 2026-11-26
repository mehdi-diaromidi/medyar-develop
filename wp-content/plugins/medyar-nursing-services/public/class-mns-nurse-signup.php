<?php
/**
 * Nurse application: the form lives in "My account" (MNS_Nurse_MyAccount); this class handles the submit
 * and keeps the old /nursing-nurse-signup/ address working by sending people to the new place.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Signup {

	const DOC_KINDS = array( 'national_card', 'license_card', 'military_card' );
	const TEMP_META = 'mns_nurse_tmp_files';

	public static function boot(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_gate' ) );
		add_action( 'admin_post_mns_nurse_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'wp_ajax_mns_nurse_doc', array( __CLASS__, 'ajax_upload_doc' ) );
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
		$clean_name = static function ( string $key ): string {
			return isset( $_POST[ $key ] ) ? trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		};
		$data    = array(
			'first_name'      => $clean_name( 'first_name' ),
			'last_name'       => $clean_name( 'last_name' ),
			'gender'          => isset( $_POST['gender'] ) ? sanitize_key( wp_unslash( $_POST['gender'] ) ) : '',
			'national_id'     => isset( $_POST['national_id'] ) ? sanitize_text_field( wp_unslash( $_POST['national_id'] ) ) : '',
			'license_no'      => isset( $_POST['license_no'] ) ? sanitize_text_field( wp_unslash( $_POST['license_no'] ) ) : '',
			'qualification'   => isset( $_POST['qualification'] ) ? sanitize_text_field( wp_unslash( $_POST['qualification'] ) ) : '',
			'experience'      => isset( $_POST['experience'] ) ? sanitize_text_field( wp_unslash( $_POST['experience'] ) ) : '',
			'workplace'       => isset( $_POST['workplace'] ) ? sanitize_text_field( wp_unslash( $_POST['workplace'] ) ) : '',
			'about'           => isset( $_POST['about'] ) ? sanitize_text_field( wp_unslash( $_POST['about'] ) ) : '',
			// The charter checkbox is the only acceptance on the form; it also records the contract acceptance.
			'accept_contract' => ! empty( $_POST['accept_rules'] ) ? 1 : 0,
			'accept_rules'    => ! empty( $_POST['accept_rules'] ) ? 1 : 0,
		);
		$week_json    = isset( $_POST['week'] ) ? (string) wp_unslash( $_POST['week'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and validated below.
		$regions_json = isset( $_POST['regions'] ) ? (string) wp_unslash( $_POST['regions'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and validated below.

		$files = array();
		foreach ( self::DOC_KINDS as $kind ) {
			// An emptied file input still arrives as an entry with UPLOAD_ERR_NO_FILE.
			if ( ! empty( $_FILES[ $kind ] ) && is_array( $_FILES[ $kind ] ) && UPLOAD_ERR_NO_FILE !== (int) ( $_FILES[ $kind ]['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
				$files[ $kind ] = $_FILES[ $kind ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in MNS_Files.
			}
		}
		// Documents already uploaded in the background (ids come from the server, never from the form).
		foreach ( self::temp_files( $user_id ) as $kind => $temp ) {
			$data['uploaded'][ $kind ] = $temp['id'];
		}

		try {
			// The schedule and regions are checked first so a bad pick never leaves a half-saved application.
			$avail = MNS_Nurse_Applications::normalize_availability( $week_json, $regions_json );
			foreach ( array( 'first_name' => 'نام را وارد کنید.', 'last_name' => 'نام خانوادگی را وارد کنید.' ) as $name_key => $name_msg ) {
				if ( '' === $data[ $name_key ] ) {
					throw MNS_Error::validation( $name_msg, $name_key );
				}
			}
			if ( empty( $data['accept_rules'] ) ) {
				throw MNS_Error::validation( 'پذیرش قوانین و مقررات همکاری الزامی است.', 'accept_rules' );
			}
			MNS_Nurse_Applications::apply( $user_id, $data, $files );
			// Who accepted the charter and when (charter clause 14-2).
			update_user_meta( $user_id, 'mns_nurse_rules_accepted_at', gmdate( 'Y-m-d H:i:s' ) );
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
	 * Background upload of one document while the applicant is still filling the form. The file waits as
	 * «tmp_<kind>» and is claimed when the form is submitted; unclaimed files are purged after a day.
	 */
	public static function ajax_upload_doc(): void {
		check_ajax_referer( 'mns_nurse_doc', 'nonce' );
		$user_id = get_current_user_id();
		$kind    = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		if ( ! $user_id || ! in_array( $kind, self::DOC_KINDS, true ) || empty( $_FILES['file'] ) ) {
			wp_send_json_error( array( 'message' => 'درخواست نامعتبر است.' ), 400 );
		}
		// Admins may still upload: they can preview the empty form (?mns_form=1).
		if ( ! current_user_can( 'manage_options' ) && in_array( MNS_Nurse_Access::status( $user_id ), array( 'pending', 'approved', 'suspended' ), true ) ) {
			wp_send_json_error( array( 'message' => 'درخواست شما قبلاً ثبت شده است.' ), 409 );
		}
		try {
			$id    = MNS_Files::store_upload( $_FILES['file'], $user_id, 'tmp_' . $kind ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in MNS_Files.
			$temps = self::temp_files( $user_id );
			if ( isset( $temps[ $kind ] ) ) {
				MNS_Files::remove( (int) $temps[ $kind ]['id'] );
			}
			$name = sanitize_file_name( (string) wp_unslash( $_FILES['file']['name'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// One meta key per document, so uploads running at the same time never overwrite each other.
			update_user_meta( $user_id, self::TEMP_META . '_' . $kind, array( 'id' => $id, 'name' => $name ) );
			wp_send_json_success( array( 'name' => $name ) );
		} catch ( MNS_Error $e ) {
			// Status 200 on purpose: the host's proxy swaps 4xx answers for its own error page.
			wp_send_json_error( array( 'message' => $e->getMessage(), 'rejected' => true ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'nurse_doc_upload_failed', array( 'err' => $e->getMessage() ) );
			wp_send_json_error( array( 'message' => 'بارگذاری ممکن نشد.' ), 500 );
		}
	}

	/**
	 * Background uploads still waiting for this applicant (only files that still exist and are theirs).
	 *
	 * @return array<string,array{id:int,name:string}>
	 */
	public static function temp_files( int $user_id ): array {
		$out = array();
		foreach ( self::DOC_KINDS as $kind ) {
			$temp = get_user_meta( $user_id, self::TEMP_META . '_' . $kind, true );
			$id   = is_array( $temp ) ? (int) ( $temp['id'] ?? 0 ) : 0;
			$row = $id ? MNS_Files::get( $id ) : null;
			if ( $row && (int) $row['owner_user_id'] === $user_id && 'tmp_' . $kind === (string) $row['kind'] ) {
				$out[ $kind ] = array(
					'id'   => $id,
					'name' => (string) ( $temp['name'] ?? '' ),
				);
			}
		}
		return $out;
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
