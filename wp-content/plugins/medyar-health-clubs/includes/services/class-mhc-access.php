<?php
/**
 * Role detection and panel gating.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Access {

	public static function boot(): void {
		add_action( 'template_redirect', array( __CLASS__, 'gate_panels' ), 10 );
		add_action( 'template_redirect', array( __CLASS__, 'mark_uncacheable' ), 0 );
	}

	public static function login_url( string $redirect_to = '' ): string {
		if ( class_exists( 'MNS_Nurse_Access', false ) && is_callable( array( 'MNS_Nurse_Access', 'login_url' ) ) ) {
			return (string) MNS_Nurse_Access::login_url( $redirect_to );
		}
		$base = home_url( '/?login=1' );
		if ( '' !== $redirect_to ) {
			$base = add_query_arg( 'redirect_to', rawurlencode( $redirect_to ), $base );
		}
		return $base;
	}

	public static function current_url(): string {
		$scheme = is_ssl() ? 'https' : 'http';
		$host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_HOST'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return $scheme . '://' . $host . $uri;
	}

	public static function gate_panels(): void {
		if ( ! is_page() || is_user_logged_in() ) {
			return;
		}
		$slug = get_page_template_slug();
		$name = get_post_field( 'post_name', get_queried_object_id() );
		$need = in_array(
			$slug,
			array( 'mhc-club.php', 'mhc-patient.php', 'mhc-doctor.php' ),
			true
		) || in_array( $name, array( 'bp-club' ), true );
		if ( ! $need ) {
			return;
		}
		wp_safe_redirect( self::login_url( self::current_url() ) );
		exit;
	}

	public static function mark_uncacheable(): void {
		if ( ! is_page() ) {
			return;
		}
		$slug = get_page_template_slug();
		// Landing is public SEO and must stay cacheable.
		if ( ! in_array( $slug, array( 'mhc-club.php', 'mhc-patient.php', 'mhc-doctor.php' ), true ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'CDN-Cache-Control: no-store' );
	}

	/** Whether the user has a club patient profile. */
	public static function is_patient( int $user_id = 0 ): bool {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return false;
		}
		global $wpdb;
		$t = MHC_DB::table( 'patients' );
		$id = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$t} WHERE user_id = %d AND club = %s LIMIT 1", $user_id, 'bp' ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		return $id > 0;
	}

	/**
	 * Approved doctor row for user, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function approved_doctor( int $user_id = 0 ): ?array {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t   = MHC_DB::table( 'doctors' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE user_id = %d AND club = %s AND status = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				'bp',
				'approved'
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	public static function is_approved_doctor( int $user_id = 0 ): bool {
		return null !== self::approved_doctor( $user_id );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function doctor_row( int $user_id = 0 ): ?array {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t   = MHC_DB::table( 'doctors' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d AND club = %s LIMIT 1", $user_id, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Resolve entry destination for the current user.
	 *
	 * @return array{mode:string,url?:string}
	 */
	public static function entry_decision(): array {
		if ( ! is_user_logged_in() ) {
			return array(
				'mode' => 'login',
				'url'  => self::login_url( MHC_Pages::club_url() ),
			);
		}
		$patient = self::is_patient();
		$doctor  = self::is_approved_doctor();
		if ( $patient && ! $doctor ) {
			return array(
				'mode' => 'redirect',
				'url'  => MHC_Pages::panel_url( 'patient', 'dashboard' ),
			);
		}
		if ( $doctor && ! $patient ) {
			return array(
				'mode' => 'redirect',
				'url'  => MHC_Pages::panel_url( 'doctor', 'dashboard' ),
			);
		}
		return array( 'mode' => 'choose' );
	}
}
