<?php
/**
 * Rewrite for /bp/<CODE> invite links.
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
		// Phase 1 placeholder: polite message until doctor invites land in phase 2+.
		status_header( 200 );
		nocache_headers();
		get_header();
		echo '<div class="bp-public"><div class="bp-card">';
		echo '<span class="bp-badge">' . esc_html__( 'باشگاه فشار خون مدیار', 'medyar-health-clubs' ) . '</span>';
		echo '<h1 class="bp-hero__title" style="font-size:1.5rem">' . esc_html__( 'لینک دعوت پزشک', 'medyar-health-clubs' ) . '</h1>';
		echo '<p class="bp-muted">' . esc_html__( 'این بخش به‌زودی فعال می‌شود.', 'medyar-health-clubs' ) . '</p>';
		echo '<p><a class="mns-submit-btn" href="' . esc_url( MHC_Pages::landing_url() ) . '">' . esc_html__( 'مشاهدهٔ لندینگ باشگاه', 'medyar-health-clubs' ) . '</a></p>';
		echo '</div></div>';
		get_footer();
		exit;
	}
}
