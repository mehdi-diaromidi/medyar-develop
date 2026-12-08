<?php
/**
 * Front assets: MNS_Assets::enqueue_public() + club.css / club.js.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Assets {

	public const HANDLE_CLUB        = 'mhc-club';
	public const HANDLE_LANDING     = 'mhc-landing';
	public const HANDLE_LANDING_JS  = 'mhc-landing-js';
	public const HANDLE_JS          = 'mhc-club-js';

	public static function boot(): void {
		// Enqueued from page templates.
	}

	private static function asset_ver( string $rel ): string {
		$path  = MHC_PLUGIN_DIR . $rel;
		$mtime = is_file( $path ) ? (string) filemtime( $path ) : '0';
		return MHC_VERSION . '.' . $mtime;
	}

	/**
	 * Same list kit as the nurse finance page (MNS_Assets::enqueue_arp_list_kit, which is private):
	 * the affiliate panel's filter form, Jalali range picker, custom selects and auto-submit.
	 */
	private static function enqueue_list_kit(): void {
		if ( ! defined( 'ARP_PLUGIN_URL' ) || ! defined( 'ARP_PLUGIN_DIR' ) ) {
			return;
		}
		$css_path = ARP_PLUGIN_DIR . 'assets/css/public.css';
		$js_path  = ARP_PLUGIN_DIR . 'assets/js/public.js';
		if ( ! is_readable( $css_path ) || ! is_readable( $js_path ) ) {
			return;
		}
		wp_enqueue_style( 'arp-public', ARP_PLUGIN_URL . 'assets/css/public.css', array(), (string) filemtime( $css_path ) );
		$deps = array( 'jquery' );
		if ( function_exists( 'PW' ) && defined( 'PW_VERSION' ) ) {
			wp_enqueue_script( 'pw-datepicker-js', PW()->plugin_url( 'assets/js/persian-datepicker.min.js' ), array( 'jquery' ), PW_VERSION, true );
			$deps[] = 'pw-datepicker-js';
			add_action(
				'wp_enqueue_scripts',
				static function () {
					wp_dequeue_script( 'drplus-pdp' );
					wp_dequeue_script( 'drplus-pd' );
					wp_dequeue_style( 'drplus-pdp' );
				},
				1000
			);
		}
		wp_enqueue_script( 'arp-public', ARP_PLUGIN_URL . 'assets/js/public.js', $deps, (string) filemtime( $js_path ), true );
		global $wp_styles;
		if ( isset( $wp_styles->registered['mns-public'] ) && ! in_array( 'arp-public', (array) $wp_styles->registered['mns-public']->deps, true ) ) {
			$wp_styles->registered['mns-public']->deps[] = 'arp-public';
		}
	}

	public static function enqueue_public( bool $landing = false ): void {
		if ( class_exists( 'MNS_Assets', false ) && is_callable( array( 'MNS_Assets', 'enqueue_public' ) ) ) {
			if ( is_callable( array( 'MNS_Assets', 'enqueue_arp_css' ) ) ) {
				MNS_Assets::enqueue_arp_css();
			}
			MNS_Assets::enqueue_public();
		}
		if ( 'doctor' === MHC_Pages::current_panel() && 'finance' === MHC_Pages::current_page( 'doctor' ) ) {
			self::enqueue_list_kit();
		}
		$needs_picker = 'patient' === MHC_Pages::current_panel() && 'signup' === MHC_Pages::current_page( 'patient' );
		if ( $needs_picker && function_exists( 'PW' ) && defined( 'PW_VERSION' ) ) {
			// Same Jalali picker as the nurse profile birthday (theme's babakhani picker breaks it, so it is dropped here).
			wp_enqueue_script( 'pw-datepicker-js', PW()->plugin_url( 'assets/js/persian-datepicker.min.js' ), array( 'jquery' ), PW_VERSION, true );
			add_action(
				'wp_enqueue_scripts',
				static function () {
					wp_dequeue_script( 'drplus-pdp' );
					wp_dequeue_script( 'drplus-pd' );
					wp_dequeue_style( 'drplus-pdp' );
				},
				1000
			);
		}

		wp_enqueue_style(
			self::HANDLE_CLUB,
			MHC_PLUGIN_URL . 'assets/css/club.css',
			array( 'mns-public' ),
			self::asset_ver( 'assets/css/club.css' )
		);

		if ( $landing ) {
			wp_enqueue_style(
				self::HANDLE_LANDING,
				MHC_PLUGIN_URL . 'assets/css/landing.css',
				array( self::HANDLE_CLUB ),
				self::asset_ver( 'assets/css/landing.css' )
			);
			wp_enqueue_script(
				self::HANDLE_LANDING_JS,
				MHC_PLUGIN_URL . 'assets/js/landing.js',
				array(),
				self::asset_ver( 'assets/js/landing.js' ),
				true
			);
		}

		wp_enqueue_script(
			self::HANDLE_JS,
			MHC_PLUGIN_URL . 'assets/js/club.js',
			wp_script_is( 'pw-datepicker-js', 'enqueued' ) ? array( 'mns-public', 'jquery', 'pw-datepicker-js' ) : array( 'mns-public' ),
			self::asset_ver( 'assets/js/club.js' ),
			true
		);

		wp_localize_script(
			self::HANDLE_JS,
			'mhcPublic',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'mhc/v1' ) ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'clubUrl'   => MHC_Pages::club_url(),
			)
		);
	}

	public static function enqueue_rules(): void {
		self::enqueue_public();
		$rel  = 'assets/css/nurse-rules.css';
		$path = WP_PLUGIN_DIR . '/medyar-nursing-services/' . $rel;
		if ( is_file( $path ) ) {
			$ver = defined( 'MNS_VERSION' ) ? MNS_VERSION . '.' . (string) filemtime( $path ) : (string) filemtime( $path );
			wp_enqueue_style(
				'mns-nurse-rules',
				plugins_url( 'medyar-nursing-services/' . $rel ),
				array( 'mns-public' ),
				$ver
			);
		}
	}
}
