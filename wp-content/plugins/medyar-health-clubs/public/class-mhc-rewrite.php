<?php
/**
 * Rewrite for /bp/<CODE> invite links (P-02).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Rewrite {

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'add_rules' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_invite' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_flush' ) );
	}

	public static function add_rules(): void {
		add_rewrite_rule( '^bp/([^/]+)/?$', 'index.php?mhc_bp_code=$matches[1]', 'top' );
	}

	public static function maybe_flush(): void {
		$flushed = (string) get_option( 'mhc_rewrite_flushed', '' );
		if ( $flushed === MHC_VERSION ) {
			return;
		}
		self::add_rules();
		flush_rewrite_rules( false );
		update_option( 'mhc_rewrite_flushed', MHC_VERSION, false );
	}

	public static function handle_invite(): void {
		$code = get_query_var( 'mhc_bp_code' );
		if ( ! is_string( $code ) || '' === $code ) {
			return;
		}

		$code   = strtoupper( sanitize_text_field( $code ) );
		$doctor = MHC_Invites::doctor_by_code( $code );
		$ok     = MHC_Invites::code_is_active( $doctor );

		if ( $ok && is_array( $doctor ) ) {
			$invite_id = isset( $_GET[ MHC_Invites::QV_INVITE ] ) ? absint( wp_unslash( (string) $_GET[ MHC_Invites::QV_INVITE ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$ch_hint   = isset( $_GET[ MHC_Invites::QV_CHANNEL ] ) ? sanitize_key( wp_unslash( (string) $_GET[ MHC_Invites::QV_CHANNEL ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $invite_id > 0 ) {
				$ch_hint = 'sms';
			}
			MHC_Invites::record_click( $doctor, $invite_id, $ch_hint );
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		status_header( 200 );
		nocache_headers();
		header( 'CDN-Cache-Control: no-store' );

		$mhc_invite_doctor = $doctor;
		$mhc_invite_ok     = $ok;
		$mhc_invite_code   = $code;

		add_action(
			'wp_enqueue_scripts',
			static function () {
				MHC_Assets::enqueue_public();
			},
			5
		);
		// Enqueue immediately if scripts already fired.
		if ( did_action( 'wp_enqueue_scripts' ) ) {
			MHC_Assets::enqueue_public();
		} else {
			MHC_Assets::enqueue_public();
		}

		get_header();
		require MHC_PLUGIN_DIR . 'public/views/public/page-invite-landing.php';
		get_footer();
		exit;
	}
}
