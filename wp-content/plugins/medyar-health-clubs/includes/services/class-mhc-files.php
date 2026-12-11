<?php
/**
 * Private doctor documents. Disk files live outside direct access; downloads go through a capability check.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Files {

	public static function boot(): void {
		add_action( 'admin_post_mhc_doctor_file', array( __CLASS__, 'serve' ) );
	}

	public static function ensure_dir(): string {
		$upload = wp_upload_dir();
		$base   = trailingslashit( $upload['basedir'] ) . 'mhc-private';
		if ( ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
		}
		$ht = $base . '/.htaccess';
		if ( ! file_exists( $ht ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $ht, "Require all denied\nDeny from all\n" );
		}
		$idx = $base . '/index.php';
		if ( ! file_exists( $idx ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $idx, "<?php\n// Silence is golden.\n" );
		}
		return $base;
	}

	public static function max_bytes(): int {
		$max = 8 * MB_IN_BYTES;
		if ( class_exists( 'MNS_Settings', false ) ) {
			$cfg = (int) MNS_Settings::get( 'fil_doc_max' );
			if ( $cfg > 0 ) {
				$max = $cfg;
			}
		}
		return $max;
	}

	/**
	 * Store one uploaded document.
	 *
	 * @param array<string,mixed> $file $_FILES element.
	 * @return array{rel:string,name:string,mime:string,size:int}
	 * @throws MNS_Error On validation failure.
	 */
	public static function store_upload( array $file ): array {
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			throw MNS_Error::validation( 'فایل معتبر نیست.', 'file' );
		}
		$err = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_OK;
		if ( UPLOAD_ERR_INI_SIZE === $err || UPLOAD_ERR_FORM_SIZE === $err ) {
			throw new MNS_Error( 'ERR_FILE_SIZE', 'حجم فایل بیش از حد مجاز است.', 422, 'file' );
		}
		if ( UPLOAD_ERR_OK !== $err ) {
			throw MNS_Error::validation( 'بارگذاری فایل ناموفق بود.', 'file' );
		}

		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( $size <= 0 || $size > self::max_bytes() ) {
			throw new MNS_Error( 'ERR_FILE_SIZE', 'حجم فایل بیش از حد مجاز است.', 422, 'file' );
		}

		$check = wp_check_filetype_and_ext( (string) $file['tmp_name'], isset( $file['name'] ) ? (string) $file['name'] : '' );
		$ext   = isset( $check['ext'] ) ? strtolower( (string) $check['ext'] ) : '';
		$type  = isset( $check['type'] ) ? (string) $check['type'] : '';
		$allowed = array( 'jpg', 'jpeg', 'png', 'webp', 'pdf' );
		if ( '' === $ext || ! in_array( $ext, $allowed, true ) ) {
			throw new MNS_Error( 'ERR_FILE_TYPE', 'نوع فایل مجاز نیست. فقط JPG، PNG، WEBP یا PDF.', 422, 'file' );
		}

		$base = self::ensure_dir();
		$ym   = gmdate( 'Y' ) . '/' . gmdate( 'm' );
		$dir  = $base . '/' . $ym;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		try {
			$rand = bin2hex( random_bytes( 16 ) );
		} catch ( \Throwable $e ) {
			$rand = wp_generate_password( 32, false, false );
		}
		$rel  = $ym . '/' . $rand . '.' . $ext;
		$dest = $base . '/' . $rel;
		$tmp  = (string) $file['tmp_name'];

		$moved = false;
		if ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) && function_exists( 'wp_get_image_editor' ) ) {
			$editor = wp_get_image_editor( $tmp );
			if ( ! is_wp_error( $editor ) ) {
				$saved = $editor->save( $dest, 'image/jpeg' );
				$moved = ! is_wp_error( $saved ) && is_file( $dest );
			}
		}
		if ( ! $moved ) {
			if ( ! move_uploaded_file( $tmp, $dest ) ) {
				throw MNS_Error::server( 'ذخیره‌ی فایل ممکن نشد.' );
			}
		}

		$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : ( 'file.' . $ext );
		if ( '' === $name ) {
			$name = 'file.' . $ext;
		}
		if ( function_exists( 'mb_substr' ) ) {
			$name = (string) mb_substr( $name, 0, 80 );
		} else {
			$name = substr( $name, 0, 80 );
		}

		return array(
			'rel'  => $rel,
			'name' => $name,
			'mime' => '' !== $type ? $type : 'application/octet-stream',
			'size' => (int) filesize( $dest ),
		);
	}

	/**
	 * Copy a file that is already on this server (a site media file) into the private store.
	 * Used when a doctor is imported from the site's specialists.
	 *
	 * @return array{rel:string,name:string,mime:string,size:int}
	 * @throws MNS_Error When the file is missing, too big or of a type the club does not keep.
	 */
	public static function store_copy( string $abs, string $name ): array {
		if ( '' === $abs || ! is_file( $abs ) || ! is_readable( $abs ) ) {
			throw MNS_Error::validation( 'فایل پیدا نشد.', 'file' );
		}
		$size = (int) filesize( $abs );
		if ( $size <= 0 || $size > self::max_bytes() ) {
			throw new MNS_Error( 'ERR_FILE_SIZE', 'حجم فایل بیش از حد مجاز است.', 422, 'file' );
		}
		$check = wp_check_filetype_and_ext( $abs, '' !== $name ? $name : basename( $abs ) );
		$ext   = isset( $check['ext'] ) ? strtolower( (string) $check['ext'] ) : '';
		$type  = isset( $check['type'] ) ? (string) $check['type'] : '';
		if ( '' === $ext || ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'pdf' ), true ) ) {
			throw new MNS_Error( 'ERR_FILE_TYPE', 'نوع فایل مجاز نیست. فقط JPG، PNG، WEBP یا PDF.', 422, 'file' );
		}
		$base = self::ensure_dir();
		$ym   = gmdate( 'Y' ) . '/' . gmdate( 'm' );
		if ( ! is_dir( $base . '/' . $ym ) ) {
			wp_mkdir_p( $base . '/' . $ym );
		}
		$rel  = $ym . '/' . bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		$dest = $base . '/' . $rel;
		if ( ! copy( $abs, $dest ) ) {
			throw MNS_Error::server( 'ذخیره‌ی فایل ممکن نشد.' );
		}
		$name = sanitize_file_name( '' !== $name ? $name : basename( $abs ) );
		$name = '' !== $name ? (string) mb_substr( $name, 0, 80 ) : 'file.' . $ext;
		return array(
			'rel'  => $rel,
			'name' => $name,
			'mime' => '' !== $type ? $type : 'application/octet-stream',
			'size' => (int) filesize( $dest ),
		);
	}

	/**
	 * @param array<string,mixed>|null $meta Stored file meta.
	 */
	public static function delete_meta( $meta ): void {
		if ( ! is_array( $meta ) || empty( $meta['rel'] ) ) {
			return;
		}
		$path = self::abs_path( (string) $meta['rel'] );
		if ( $path ) {
			wp_delete_file( $path );
		}
	}

	public static function abs_path( string $rel ): ?string {
		if ( ! self::is_safe_rel( $rel ) ) {
			return null;
		}
		$path = self::ensure_dir() . '/' . $rel;
		return is_readable( $path ) ? $path : null;
	}

	public static function is_safe_rel( string $rel ): bool {
		return (bool) preg_match( '#^\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|jpeg|png|webp|pdf)$#', $rel );
	}

	/**
	 * Authenticated URL. Nonce is bound to this doctor row and kind.
	 */
	public static function url( int $doctor_id, string $kind ): string {
		if ( $doctor_id < 1 || ! isset( MHC_Doctor_Fields::files()[ $kind ] ) ) {
			return '';
		}
		return add_query_arg(
			array(
				'action'   => 'mhc_doctor_file',
				'doctor'   => $doctor_id,
				'kind'     => $kind,
				'_wpnonce' => wp_create_nonce( 'mhc_doctor_file_' . $doctor_id . '_' . $kind ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	public static function is_image_meta( array $meta ): bool {
		$mime = strtolower( (string) ( $meta['mime'] ?? '' ) );
		if ( 0 === strpos( $mime, 'image/' ) ) {
			return true;
		}
		$ext = strtolower( pathinfo( (string) ( $meta['rel'] ?? '' ), PATHINFO_EXTENSION ) );
		return in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp' ), true );
	}

	/**
	 * Owner of the doctor row, or a club manager.
	 */
	public static function user_can_read( int $doctor_id, int $user_id ): bool {
		if ( $user_id < 1 || $doctor_id < 1 ) {
			return false;
		}
		if ( user_can( $user_id, MHC_Roles::CAP_MANAGE ) || user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		$row = MHC_Doctor_Applications::get( $doctor_id );
		return is_array( $row ) && (int) $row['user_id'] === $user_id;
	}

	public static function serve(): void {
		$doctor_id = isset( $_GET['doctor'] ) ? absint( wp_unslash( $_GET['doctor'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$kind      = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( (string) $_GET['kind'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $doctor_id < 1 || ! isset( MHC_Doctor_Fields::files()[ $kind ] ) ) {
			wp_die( esc_html__( 'فایل پیدا نشد.', 'medyar-health-clubs' ), '', array( 'response' => 404 ) );
		}
		check_admin_referer( 'mhc_doctor_file_' . $doctor_id . '_' . $kind );
		if ( ! self::user_can_read( $doctor_id, get_current_user_id() ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی دیدن این مدرک را ندارید.', 'medyar-health-clubs' ), '', array( 'response' => 403 ) );
		}
		$row   = MHC_Doctor_Applications::get( $doctor_id );
		$files = MHC_Doctor_Applications::files_of( is_array( $row ) ? $row : array() );
		$meta  = isset( $files[ $kind ] ) && is_array( $files[ $kind ] ) ? $files[ $kind ] : null;
		if ( ! $meta ) {
			$temp = MHC_Doctor_Signup::temp_meta( (int) ( $row['user_id'] ?? 0 ), $kind );
			$meta = $temp;
		}
		if ( ! is_array( $meta ) ) {
			wp_die( esc_html__( 'فایل پیدا نشد.', 'medyar-health-clubs' ), '', array( 'response' => 404 ) );
		}
		$path = self::abs_path( (string) ( $meta['rel'] ?? '' ) );
		if ( ! $path ) {
			wp_die( esc_html__( 'فایل پیدا نشد.', 'medyar-health-clubs' ), '', array( 'response' => 404 ) );
		}
		$mime = (string) ( $meta['mime'] ?? 'application/octet-stream' );
		$name = (string) ( $meta['name'] ?? 'file' );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Disposition: inline; filename="' . rawurlencode( $name ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );
		exit;
	}
}
