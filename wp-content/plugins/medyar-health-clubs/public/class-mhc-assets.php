<?php
/**
 * Front assets: MNS_Assets::enqueue_public() + club.css / club.js.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Assets {

	public const HANDLE_CLUB    = 'mhc-club';
	public const HANDLE_LANDING = 'mhc-landing';
	public const HANDLE_JS      = 'mhc-club-js';

	public static function boot(): void {
		// Enqueued from page templates.
	}

	private static function asset_ver( string $rel ): string {
		$path  = MHC_PLUGIN_DIR . $rel;
		$mtime = is_file( $path ) ? (string) filemtime( $path ) : '0';
		return MHC_VERSION . '.' . $mtime;
	}

	public static function enqueue_public( bool $landing = false ): void {
		if ( class_exists( 'MNS_Assets', false ) && is_callable( array( 'MNS_Assets', 'enqueue_public' ) ) ) {
			if ( is_callable( array( 'MNS_Assets', 'enqueue_arp_css' ) ) ) {
				MNS_Assets::enqueue_arp_css();
			}
			MNS_Assets::enqueue_public();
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
		}

		wp_enqueue_script(
			self::HANDLE_JS,
			MHC_PLUGIN_URL . 'assets/js/club.js',
			array( 'mns-public' ),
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
