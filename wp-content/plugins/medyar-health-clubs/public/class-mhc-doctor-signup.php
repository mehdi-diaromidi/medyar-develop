<?php
/**
 * Doctor signup and profile form handlers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Doctor_Signup {

	public const TEMP_PREFIX  = 'mhc_doc_tmp_';
	public const CLEAR_PREFIX = 'mhc_doc_cleared_';

	public static function boot(): void {
		add_action( 'admin_post_mhc_doctor_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_nopriv_mhc_doctor_apply', array( __CLASS__, 'require_login' ) );
		add_action( 'admin_post_mhc_doctor_profile', array( __CLASS__, 'handle_profile' ) );
		add_action( 'admin_post_nopriv_mhc_doctor_profile', array( __CLASS__, 'require_login' ) );
		add_action( 'wp_ajax_mhc_doctor_doc', array( __CLASS__, 'ajax_upload_doc' ) );
		add_action( 'wp_ajax_mhc_doctor_doc_clear', array( __CLASS__, 'ajax_clear_doc' ) );
	}

	public static function require_login(): void {
		wp_safe_redirect( MHC_Access::login_url( MHC_Pages::panel_url( 'doctor', 'signup' ) ) );
		exit;
	}

	public static function handle_apply(): void {
		if ( ! is_user_logged_in() ) {
			self::require_login();
		}
		check_admin_referer( 'mhc_doctor_apply' );
		$user_id = get_current_user_id();
		$data    = self::posted_scalars( true );

		try {
			self::persist_clear_flags_from_post( $user_id );
			self::save_gender( $user_id, (string) ( $data['gender'] ?? '' ) );
			self::absorb_posted_files( $user_id );
			$existing = MHC_Access::doctor_row( $user_id );
			$files    = self::collect_files( $user_id, $existing ? MHC_Doctor_Applications::files_of( $existing ) : array() );
			MHC_Doctor_Applications::apply( $user_id, $data, $files );
			self::clear_temps( $user_id );
			wp_safe_redirect( add_query_arg( 'mhc_sent', '1', MHC_Pages::panel_url( 'doctor', 'signup' ) ) );
			exit;
		} catch ( MNS_Error $e ) {
			self::persist_clear_flags_from_post( $user_id );
			$field = (string) $e->field();
			// Field-level validation must always flash under the field (never swallow into D-02).
			if ( '' !== $field ) {
				self::remember( 'apply', $user_id, $data, $e->getMessage(), $field );
				wp_safe_redirect( MHC_Pages::panel_url( 'doctor', 'signup' ) );
				exit;
			}
			if ( $existing = MHC_Access::doctor_row( $user_id ) ) {
				if ( in_array( (string) $existing['status'], array( 'pending', 'approved', 'suspended' ), true ) ) {
					$target = 'approved' === (string) $existing['status']
						? MHC_Pages::panel_url( 'doctor', 'dashboard' )
						: add_query_arg( 'mhc_sent', '1', MHC_Pages::panel_url( 'doctor', 'signup' ) );
					wp_safe_redirect( $target );
					exit;
				}
			}
			self::remember( 'apply', $user_id, $data, $e->getMessage(), '' );
			wp_safe_redirect( MHC_Pages::panel_url( 'doctor', 'signup' ) );
			exit;
		} catch ( \Throwable $e ) {
			self::remember( 'apply', $user_id, $data, 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.', '' );
			wp_safe_redirect( MHC_Pages::panel_url( 'doctor', 'signup' ) );
			exit;
		}
	}

	public static function handle_profile(): void {
		if ( ! is_user_logged_in() ) {
			self::require_login();
		}
		check_admin_referer( 'mhc_doctor_profile' );
		$user_id = get_current_user_id();
		$data    = self::posted_scalars( false );
		$back    = MHC_Pages::panel_url( 'doctor', 'profile' );

		try {
			if ( ! MHC_Access::is_approved_doctor( $user_id ) ) {
				throw MNS_Error::forbidden( 'ویرایش پروفایل فقط برای پزشک تأییدشده ممکن است.' );
			}
			self::persist_clear_flags_from_post( $user_id );
			self::save_gender( $user_id, (string) ( $data['gender'] ?? '' ) );
			self::absorb_posted_files( $user_id );
			$existing = MHC_Access::doctor_row( $user_id );
			$files    = self::collect_files( $user_id, $existing ? MHC_Doctor_Applications::files_of( $existing ) : array() );
			MHC_Doctor_Applications::update_profile( $user_id, $data, $files );
			self::clear_temps( $user_id );
			wp_safe_redirect( add_query_arg( 'mhc_saved', '1', $back ) );
			exit;
		} catch ( MNS_Error $e ) {
			self::persist_clear_flags_from_post( $user_id );
			self::remember( 'profile', $user_id, $data, $e->getMessage(), (string) $e->field() );
			wp_safe_redirect( $back );
			exit;
		} catch ( \Throwable $e ) {
			self::remember( 'profile', $user_id, $data, 'ذخیره‌ی پروفایل ممکن نشد.', '' );
			wp_safe_redirect( $back );
			exit;
		}
	}

	public static function ajax_upload_doc(): void {
		check_ajax_referer( 'mhc_doctor_doc', 'nonce' );
		$user_id = get_current_user_id();
		$kind    = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		if ( ! $user_id || ! isset( MHC_Doctor_Fields::files()[ $kind ] ) || empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
			wp_send_json_error( array( 'message' => 'درخواست نامعتبر است.' ), 400 );
		}
		$row    = MHC_Access::doctor_row( $user_id );
		$status = $row ? (string) $row['status'] : '';
		$ok_state = ( ! $row || 'rejected' === $status || 'approved' === $status );
		if ( ! $ok_state && ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_send_json_error( array( 'message' => 'در این وضعیت بارگذاری مدرک ممکن نیست.' ), 409 );
		}
		try {
			$meta = MHC_Files::store_upload( $_FILES['file'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$old  = self::temp_meta( $user_id, $kind );
			if ( $old ) {
				MHC_Files::delete_meta( $old );
			}
			update_user_meta( $user_id, self::TEMP_PREFIX . $kind, $meta );
			delete_user_meta( $user_id, self::CLEAR_PREFIX . $kind );
			wp_send_json_success( array( 'name' => (string) $meta['name'] ) );
		} catch ( MNS_Error $e ) {
			wp_send_json_error(
				array(
					'message'  => $e->getMessage(),
					'rejected' => true,
				)
			);
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'بارگذاری ممکن نشد.' ), 500 );
		}
	}

	/**
	 * Clear a temp upload so the user can re-pick or submit without that document.
	 */
	public static function ajax_clear_doc(): void {
		check_ajax_referer( 'mhc_doctor_doc', 'nonce' );
		$user_id = get_current_user_id();
		$kind    = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		if ( ! $user_id || ! isset( MHC_Doctor_Fields::files()[ $kind ] ) ) {
			wp_send_json_error( array( 'message' => 'درخواست نامعتبر است.' ), 400 );
		}
		$row    = MHC_Access::doctor_row( $user_id );
		$status = $row ? (string) $row['status'] : '';
		$ok_state = ( ! $row || 'rejected' === $status || 'approved' === $status );
		if ( ! $ok_state && ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_send_json_error( array( 'message' => 'در این وضعیت حذف مدرک ممکن نیست.' ), 409 );
		}
		$old = self::temp_meta( $user_id, $kind );
		if ( $old ) {
			MHC_Files::delete_meta( $old );
		}
		delete_user_meta( $user_id, self::TEMP_PREFIX . $kind );
		update_user_meta( $user_id, self::CLEAR_PREFIX . $kind, '1' );
		wp_send_json_success( array( 'cleared' => 1 ) );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function temp_meta( int $user_id, string $kind ): ?array {
		if ( $user_id < 1 || ! isset( MHC_Doctor_Fields::files()[ $kind ] ) ) {
			return null;
		}
		$temp = get_user_meta( $user_id, self::TEMP_PREFIX . $kind, true );
		if ( ! is_array( $temp ) || ! MHC_Files::is_safe_rel( (string) ( $temp['rel'] ?? '' ) ) ) {
			return null;
		}
		if ( ! MHC_Files::abs_path( (string) $temp['rel'] ) ) {
			return null;
		}
		return $temp;
	}

	/**
	 * @return array<string,array{id?:int,name:string,rel:string}>
	 */
	public static function temp_files( int $user_id ): array {
		$out = array();
		foreach ( MHC_Doctor_Fields::file_kinds() as $kind ) {
			$temp = self::temp_meta( $user_id, $kind );
			if ( $temp ) {
				$out[ $kind ] = $temp;
			}
		}
		return $out;
	}

	/**
	 * @return array{data:array<string,mixed>,message:string,field:string}
	 */
	public static function consume_failure( string $which, int $user_id ): array {
		$key  = 'mhc_doctor_' . $which . '_' . $user_id;
		$saved = get_transient( $key );
		if ( is_array( $saved ) ) {
			delete_transient( $key );
			return array(
				'data'    => isset( $saved['data'] ) && is_array( $saved['data'] ) ? $saved['data'] : array(),
				'message' => (string) ( $saved['message'] ?? '' ),
				'field'   => (string) ( $saved['field'] ?? '' ),
			);
		}
		return array(
			'data'    => array(),
			'message' => '',
			'field'   => '',
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	/**
	 * Gender goes to the site-wide user meta «gender» (it picks the doctor's default avatar).
	 *
	 * @throws MNS_Error When it is missing.
	 */
	private static function save_gender( int $user_id, string $gender ): void {
		if ( ! in_array( $gender, array( 'male', 'female' ), true ) ) {
			throw MNS_Error::validation( 'جنسیت را انتخاب کنید.', 'gender' );
		}
		update_user_meta( $user_id, 'gender', $gender );
	}

	private static function posted_scalars( bool $with_rules ): array {
		$keys = array( 'first_name', 'last_name', 'national_id', 'mc_number', 'specialty', 'province', 'city_id', 'gender', 'address' );
		$out  = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( $with_rules ) {
			$out['accept_rules'] = empty( $_POST['accept_rules'] ) ? 0 : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		return $out;
	}

	/**
	 * Move a same-request upload into the temp slot so a later field error does not drop it.
	 *
	 * @throws MNS_Error When the file type or size is rejected.
	 */
	private static function absorb_posted_files( int $user_id ): void {
		foreach ( MHC_Doctor_Fields::file_kinds() as $kind ) {
			if ( empty( $_FILES[ $kind ] ) || ! is_array( $_FILES[ $kind ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				continue;
			}
			$err = (int) ( $_FILES[ $kind ]['error'] ?? UPLOAD_ERR_NO_FILE ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( UPLOAD_ERR_NO_FILE === $err ) {
				continue;
			}
			try {
				$meta = MHC_Files::store_upload( $_FILES[ $kind ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing
			} catch ( MNS_Error $e ) {
				throw new MNS_Error( $e->error_code(), $e->getMessage(), $e->http(), $kind, $e->data() );
			}
			$old = self::temp_meta( $user_id, $kind );
			if ( $old ) {
				MHC_Files::delete_meta( $old );
			}
			update_user_meta( $user_id, self::TEMP_PREFIX . $kind, $meta );
			delete_user_meta( $user_id, self::CLEAR_PREFIX . $kind );
		}
	}

	/**
	 * Whether the user marked this document cleared (×) before re-upload.
	 */
	public static function is_cleared( int $user_id, string $kind ): bool {
		if ( $user_id < 1 || ! isset( MHC_Doctor_Fields::files()[ $kind ] ) ) {
			return false;
		}
		return (string) get_user_meta( $user_id, self::CLEAR_PREFIX . $kind, true ) === '1';
	}

	/**
	 * Persist ×-clears from the current POST so a validation redirect does not revive kept docs.
	 */
	private static function persist_clear_flags_from_post( int $user_id ): void {
		if ( $user_id < 1 || ! isset( $_POST['mhc_clear_file'] ) || ! is_array( $_POST['mhc_clear_file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		foreach ( array_keys( wp_unslash( $_POST['mhc_clear_file'] ) ) as $raw ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing
			$kind = sanitize_key( (string) $raw );
			if ( ! isset( MHC_Doctor_Fields::files()[ $kind ] ) ) {
				continue;
			}
			$old = self::temp_meta( $user_id, $kind );
			if ( $old ) {
				MHC_Files::delete_meta( $old );
			}
			delete_user_meta( $user_id, self::TEMP_PREFIX . $kind );
			update_user_meta( $user_id, self::CLEAR_PREFIX . $kind, '1' );
		}
	}

	/**
	 * Temps win over previously stored documents. Cleared kinds stay empty.
	 *
	 * @param array<string,array<string,mixed>> $existing Stored files.
	 * @return array<string,array<string,mixed>>
	 */
	private static function collect_files( int $user_id, array $existing ): array {
		$cleared = array();
		if ( isset( $_POST['mhc_clear_file'] ) && is_array( $_POST['mhc_clear_file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			foreach ( array_keys( wp_unslash( $_POST['mhc_clear_file'] ) ) as $raw ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing
				$kind = sanitize_key( (string) $raw );
				if ( isset( MHC_Doctor_Fields::files()[ $kind ] ) ) {
					$cleared[ $kind ] = true;
				}
			}
		}
		foreach ( MHC_Doctor_Fields::file_kinds() as $kind ) {
			if ( self::is_cleared( $user_id, $kind ) ) {
				$cleared[ $kind ] = true;
			}
		}
		$out = array();
		foreach ( MHC_Doctor_Fields::file_kinds() as $kind ) {
			// × / mhc_clear_file[] wins over leftover temps so a racey AJAX upload cannot revive the doc.
			if ( ! empty( $cleared[ $kind ] ) ) {
				continue;
			}
			$temp = self::temp_meta( $user_id, $kind );
			if ( $temp ) {
				$out[ $kind ] = $temp;
				continue;
			}
			if ( isset( $existing[ $kind ] ) ) {
				$out[ $kind ] = $existing[ $kind ];
			}
		}
		return $out;
	}

	private static function clear_temps( int $user_id ): void {
		foreach ( MHC_Doctor_Fields::file_kinds() as $kind ) {
			delete_user_meta( $user_id, self::TEMP_PREFIX . $kind );
			delete_user_meta( $user_id, self::CLEAR_PREFIX . $kind );
		}
	}

	/**
	 * @param array<string,mixed> $data Posted scalars.
	 */
	private static function remember( string $which, int $user_id, array $data, string $message, string $field ): void {
		set_transient(
			'mhc_doctor_' . $which . '_' . $user_id,
			array(
				'data'    => $data,
				'message' => $message,
				'field'   => $field,
			),
			600
		);
	}
}
