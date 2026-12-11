<?php
/**
 * Doctor profile photo, with admin approval — the same rules as the nurse photo (MNS_Nurse_Avatar):
 * every new photo waits for the admin; until then patients keep seeing the approved photo, or the default
 * avatar for the doctor's gender. Only the doctor's own profile page shows the waiting photo.
 *
 * Photos are public files (patients and the invite page see them without signing in), stored square-cropped
 * under uploads/mhc-doctors/ with random names. User meta holds the relative paths.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Doctor_Photo {

	public const LIVE_META     = 'mhc_photo';
	public const PENDING_META  = 'mhc_photo_pending';
	public const REJECTED_META = 'mhc_photo_rejected';
	public const DIR           = 'mhc-doctors';
	public const SIZE          = 512;
	public const MAX_BYTES     = 5242880;

	/** @var array<int,bool> */
	private static $is_doctor = array();

	public static function boot(): void {
		add_action( 'wp_ajax_mhc_doctor_photo', array( __CLASS__, 'ajax' ) );
		// After the nurse (30) and affiliate filters: a doctor's photo always comes from here.
		add_filter( 'get_avatar_url', array( __CLASS__, 'filter_url' ), 40, 3 );
		add_filter( 'get_avatar', array( __CLASS__, 'filter_html' ), 40, 6 );
	}

	/* ------------------------------------------------------------------ reading */

	public static function gender( int $user_id ): string {
		return 'female' === (string) get_user_meta( $user_id, 'gender', true ) ? 'female' : 'male';
	}

	public static function default_url( string $gender ): string {
		$base = 'assets/img/doctor-avatar-' . ( 'female' === $gender ? 'female' : 'male' );
		// The illustrated WebP wins as soon as it is uploaded; the SVG is the fallback.
		$file = is_readable( MHC_PLUGIN_DIR . $base . '.webp' ) ? $base . '.webp' : $base . '.svg';
		return MHC_PLUGIN_URL . $file . '?v=' . (string) @filemtime( MHC_PLUGIN_DIR . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	private static function rel( int $user_id, string $key ): string {
		$rel = (string) get_user_meta( $user_id, $key, true );
		return ( '' !== $rel && is_readable( self::base_dir() . '/' . $rel ) ) ? $rel : '';
	}

	public static function live_rel( int $user_id ): string {
		return $user_id > 0 ? self::rel( $user_id, self::LIVE_META ) : '';
	}

	public static function pending_rel( int $user_id ): string {
		return $user_id > 0 ? self::rel( $user_id, self::PENDING_META ) : '';
	}

	public static function has_pending( int $user_id ): bool {
		return '' !== self::pending_rel( $user_id );
	}

	public static function was_rejected( int $user_id ): bool {
		return (bool) get_user_meta( $user_id, self::REJECTED_META, true );
	}

	public static function file_url( string $rel ): string {
		if ( '' === $rel ) {
			return '';
		}
		$up = wp_upload_dir( null, false );
		return set_url_scheme( trailingslashit( (string) $up['baseurl'] ) . self::DIR . '/' . $rel );
	}

	/** The approved photo, else the default by gender. What patients and the admin see. */
	public static function url( int $user_id ): string {
		$live = self::live_rel( $user_id );
		return '' !== $live ? self::file_url( $live ) : self::default_url( self::gender( $user_id ) );
	}

	/** The doctor's own view: the waiting photo if there is one, else the approved one, else the default. */
	public static function own_url( int $user_id ): string {
		$pending = self::pending_rel( $user_id );
		return '' !== $pending ? self::file_url( $pending ) : self::url( $user_id );
	}

	/** <img> for a doctor (by user id). */
	public static function img( int $user_id, int $size, string $class = '', string $alt = '' ): string {
		return sprintf(
			'<img src="%s" alt="%s" width="%d" height="%d" class="%s" loading="lazy" decoding="async" />',
			esc_url( $user_id > 0 ? self::url( $user_id ) : self::default_url( 'male' ) ),
			esc_attr( $alt ),
			$size,
			$size,
			esc_attr( trim( 'mhc-doc-photo ' . $class ) )
		);
	}

	/**
	 * Doctors whose new photo waits for approval.
	 *
	 * @return int[]
	 */
	public static function pending_user_ids(): array {
		global $wpdb;
		if ( ! class_exists( 'MHC_Migrations' ) || ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		$dt  = MHC_DB::table( 'doctors' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.user_id FROM {$wpdb->usermeta} m INNER JOIN {$dt} d ON d.user_id = m.user_id WHERE m.meta_key = %s AND m.meta_value <> '' ORDER BY m.umeta_id ASC", self::PENDING_META ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
	}

	/* ------------------------------------------------------------------ changes */

	/** A new photo from the doctor: it waits; the approved one stays in use. */
	public static function submit( int $user_id, string $rel ): void {
		self::delete_file( self::pending_rel( $user_id ) );
		update_user_meta( $user_id, self::PENDING_META, $rel );
		delete_user_meta( $user_id, self::REJECTED_META );
	}

	/** The doctor withdraws the waiting photo, or (with none waiting) removes the approved one. */
	public static function remove( int $user_id ): void {
		$pending = self::pending_rel( $user_id );
		if ( '' !== $pending ) {
			self::delete_file( $pending );
			delete_user_meta( $user_id, self::PENDING_META );
			return;
		}
		self::delete_file( self::live_rel( $user_id ) );
		delete_user_meta( $user_id, self::LIVE_META );
	}

	/** Admin: the waiting photo becomes the doctor's photo. */
	public static function approve( int $user_id ): bool {
		$pending = self::pending_rel( $user_id );
		if ( '' === $pending ) {
			return false;
		}
		self::delete_file( self::live_rel( $user_id ) );
		update_user_meta( $user_id, self::LIVE_META, $pending );
		delete_user_meta( $user_id, self::PENDING_META );
		delete_user_meta( $user_id, self::REJECTED_META );
		return true;
	}

	/** Admin: the waiting photo is turned down; the approved one stays and the doctor is told on their profile. */
	public static function reject( int $user_id ): bool {
		$pending = self::pending_rel( $user_id );
		if ( '' === $pending ) {
			return false;
		}
		self::delete_file( $pending );
		delete_user_meta( $user_id, self::PENDING_META );
		update_user_meta( $user_id, self::REJECTED_META, 1 );
		return true;
	}

	/**
	 * Validate, square-crop to 512px and store an uploaded image. Returns the path relative to the photo folder.
	 *
	 * @param array<string,mixed> $file One $_FILES entry.
	 * @throws MNS_Error When the file is not an acceptable image.
	 */
	public static function store( array $file ): string {
		$tmp = (string) ( $file['tmp_name'] ?? '' );
		if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			throw MNS_Error::validation( 'بارگذاری تصویر ناموفق بود؛ دوباره تلاش کنید.', 'photo' );
		}
		$size = (int) ( $file['size'] ?? 0 );
		if ( $size <= 0 || $size > self::MAX_BYTES ) {
			throw MNS_Error::validation( 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.', 'photo' );
		}
		$check = wp_check_filetype_and_ext( $tmp, (string) ( $file['name'] ?? '' ) );
		$ext   = strtolower( (string) ( $check['ext'] ?? '' ) );
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'gif' ), true ) || ! @getimagesize( $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			throw MNS_Error::validation( 'فقط فایل تصویری (JPG، PNG، WEBP، GIF) مجاز است.', 'photo' );
		}

		$ym  = gmdate( 'Y' ) . '/' . gmdate( 'm' );
		$dir = self::base_dir() . '/' . $ym;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		try {
			$name = bin2hex( random_bytes( 16 ) );
		} catch ( \Throwable $e ) {
			$name = wp_generate_password( 32, false, false );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$editor = wp_get_image_editor( $tmp );
		if ( ! is_wp_error( $editor ) ) {
			$editor->resize( self::SIZE, self::SIZE, true );
			$editor->set_quality( 85 );
			$out_ext = $editor->supports_mime_type( 'image/webp' ) ? 'webp' : 'jpg';
			$saved   = $editor->save( $dir . '/' . $name . '.' . $out_ext, 'webp' === $out_ext ? 'image/webp' : 'image/jpeg' );
			if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
				return $ym . '/' . basename( (string) $saved['path'] );
			}
		}
		// No image editor on the server: keep the original file as it is.
		$dest = $dir . '/' . $name . '.' . ( 'jpeg' === $ext ? 'jpg' : $ext );
		if ( ! @move_uploaded_file( $tmp, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			throw MNS_Error::server( 'ذخیره‌ی تصویر ممکن نشد؛ دوباره تلاش کنید.' );
		}
		return $ym . '/' . basename( $dest );
	}

	private static function base_dir(): string {
		$up = wp_upload_dir( null, false );
		return untrailingslashit( (string) $up['basedir'] ) . '/' . self::DIR;
	}

	private static function delete_file( string $rel ): void {
		if ( '' === $rel || false !== strpos( $rel, '..' ) ) {
			return;
		}
		$path = self::base_dir() . '/' . $rel;
		if ( is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/* ------------------------------------------------------------------ doctor's own upload (AJAX) */

	public static function ajax(): void {
		check_ajax_referer( 'mhc_doctor_photo', 'nonce' );
		$uid = get_current_user_id();
		if ( $uid <= 0 || ! MHC_Access::doctor_row( $uid ) ) {
			wp_send_json_error( array( 'message' => 'اجازه‌ی این کار را ندارید.' ), 403 );
		}
		try {
			$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( (string) $_POST['op'] ) ) : 'upload';
			if ( 'remove' === $op ) {
				self::remove( $uid );
			} else {
				if ( empty( $_FILES['photo'] ) || ! is_array( $_FILES['photo'] ) ) {
					throw MNS_Error::validation( 'تصویری انتخاب نشده است.', 'photo' );
				}
				self::submit( $uid, self::store( $_FILES['photo'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				if ( class_exists( 'MHC_Audit' ) ) {
					MHC_Audit::log( 'photo_submit', 'doctor', $uid );
				}
			}
			wp_send_json_success(
				array(
					'avatar_url'    => self::url( $uid ),
					'photo_pending' => self::has_pending( $uid ),
					'photo_live'    => '' !== self::live_rel( $uid ),
				)
			);
		} catch ( MNS_Error $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ), 422 );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'تصویر ذخیره نشد؛ دوباره تلاش کنید.' ), 500 );
		}
	}

	/* ------------------------------------------------------------------ get_avatar for doctors */

	private static function is_doctor( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		if ( ! isset( self::$is_doctor[ $user_id ] ) ) {
			self::$is_doctor[ $user_id ] = class_exists( 'MHC_Migrations' ) && MHC_Migrations::tables_ready() && (bool) MHC_Access::doctor_row( $user_id );
		}
		return self::$is_doctor[ $user_id ];
	}

	/** @param mixed $id_or_email User. */
	private static function user_id( $id_or_email ): int {
		if ( is_a( $id_or_email, 'WP_User' ) ) {
			return (int) $id_or_email->ID;
		}
		if ( is_numeric( $id_or_email ) ) {
			return (int) $id_or_email;
		}
		if ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$u = get_user_by( 'email', $id_or_email );
			return $u ? (int) $u->ID : 0;
		}
		return 0;
	}

	/**
	 * @param string $url         Avatar URL.
	 * @param mixed  $id_or_email User.
	 * @param mixed  $args        Args.
	 */
	public static function filter_url( $url, $id_or_email, $args ) {
		$uid = self::user_id( $id_or_email );
		return self::is_doctor( $uid ) ? self::url( $uid ) : $url;
	}

	/**
	 * @param string $avatar      HTML.
	 * @param mixed  $id_or_email User.
	 * @param int    $size        Size.
	 * @param string $default     Default.
	 * @param string $alt         Alt.
	 * @param mixed  $args        Args.
	 */
	public static function filter_html( $avatar, $id_or_email, $size, $default, $alt, $args ) {
		$uid = self::user_id( $id_or_email );
		if ( ! self::is_doctor( $uid ) ) {
			return $avatar;
		}
		$size  = max( 1, absint( $size ) );
		$class = 'avatar avatar-' . $size . ' photo';
		if ( is_array( $args ) && ! empty( $args['class'] ) ) {
			$class .= ' ' . ( is_array( $args['class'] ) ? implode( ' ', $args['class'] ) : (string) $args['class'] );
		}
		return self::img( $uid, $size, $class, is_string( $alt ) ? $alt : '' );
	}
}
