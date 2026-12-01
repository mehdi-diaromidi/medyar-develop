<?php
/**
 * Default nurse avatars (female / male SVG) for nurses who have no profile photo. Same idea as the affiliate
 * plugin's gender avatars for partners: runs after it (priority 30) and only for people who are nurses.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Avatar {

	/** @var array<int,string> user id => 'female'|'male'|'' (not a nurse). */
	private static $cache = array();

	public static function boot(): void {
		add_filter( 'get_avatar_url', array( __CLASS__, 'filter_url' ), 30, 3 );
		add_filter( 'get_avatar', array( __CLASS__, 'filter_html' ), 30, 6 );
	}

	public static function default_url( string $gender ): string {
		$base = 'assets/img/nurse-avatar-' . ( 'female' === $gender ? 'female' : 'male' );
		// The illustrated WebP (same style as the colleague avatars) wins as soon as it is uploaded; SVG is the fallback.
		$file = is_readable( MNS_PLUGIN_DIR . $base . '.webp' ) ? $base . '.webp' : $base . '.svg';
		return MNS_PLUGIN_URL . $file . '?v=' . (string) @filemtime( MNS_PLUGIN_DIR . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/** Gender of the nurse behind this user ('' when the user is not a nurse). */
	public static function nurse_gender( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}
		if ( ! isset( self::$cache[ $user_id ] ) ) {
			$row                     = class_exists( 'MNS_Nurse_Access', true ) && MNS_Migrations::tables_ready() ? MNS_Nurse_Access::nurse_row( $user_id ) : null;
			self::$cache[ $user_id ] = is_array( $row ) ? ( 'female' === (string) ( $row['gender'] ?? '' ) ? 'female' : 'male' ) : '';
		}
		return self::$cache[ $user_id ];
	}

	/** Avatar for the nurse-facing UI: the approved photo, else the default by gender. */
	public static function for_user( int $user_id ): string {
		$row = class_exists( 'MNS_Nurse_Access', true ) ? MNS_Nurse_Access::nurse_row( $user_id ) : null;
		if ( is_array( $row ) && ! empty( $row['profile_photo_file_id'] ) && ! empty( $row['photo_approved'] ) ) {
			// With the REST nonce: an <img> sends only the cookie, which WordPress ignores without it.
			return add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( MNS_REST::NS . '/files/' . (int) $row['profile_photo_file_id'] ) );
		}
		return self::default_url( is_array( $row ) && 'female' === (string) ( $row['gender'] ?? '' ) ? 'female' : 'male' );
	}

	private static function has_custom( int $user_id ): bool {
		if ( class_exists( '\DrPlus\Utils\User' ) ) {
			return (bool) \DrPlus\Utils\User::get_avatar_id( $user_id );
		}
		return (bool) absint( get_user_meta( $user_id, 'avatar', true ) );
	}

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
	 * @param array  $args        Args.
	 */
	public static function filter_url( $url, $id_or_email, $args ) {
		$uid = self::user_id( $id_or_email );
		$g   = self::nurse_gender( $uid );
		if ( '' === $g || self::has_custom( $uid ) ) {
			return $url;
		}
		return self::default_url( $g );
	}

	/**
	 * @param string $avatar      HTML.
	 * @param mixed  $id_or_email User.
	 * @param int    $size        Size.
	 * @param string $default     Default.
	 * @param string $alt         Alt.
	 * @param array  $args        Args.
	 */
	public static function filter_html( $avatar, $id_or_email, $size, $default, $alt, $args ) {
		$uid = self::user_id( $id_or_email );
		$g   = self::nurse_gender( $uid );
		if ( '' === $g || self::has_custom( $uid ) ) {
			return $avatar;
		}
		$size  = max( 1, absint( $size ) );
		$class = 'avatar avatar-' . $size . ' photo mns-avatar-default';
		if ( ! empty( $args['class'] ) ) {
			$class .= ' ' . ( is_array( $args['class'] ) ? implode( ' ', $args['class'] ) : (string) $args['class'] );
		}
		return sprintf(
			'<img src="%s" alt="%s" width="%d" height="%d" class="%s" loading="lazy" decoding="async" />',
			esc_url( self::default_url( $g ) ),
			esc_attr( is_string( $alt ) ? $alt : '' ),
			$size,
			$size,
			esc_attr( $class )
		);
	}
}
