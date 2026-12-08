<?php
/**
 * Main plugin bootstrap.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Plugin {

	/** @var self|null */
	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		MNS_Activator::maybe_upgrade();
		MNS_Settings::migrate_night_slot();
		MNS_Roles::register();

		add_action( 'init', array( $this, 'load_textdomain' ), 0 );

		if ( is_admin() ) {
			MNS_Admin::instance()->init();
		}

		MNS_Public::instance()->init();
		MNS_Assets::init();
		MNS_Elementor_Services::boot();
		MNS_Rewrite::instance()->init();

		// T-0.1: safe boot for backend modules (after existing UI bootstrap).
		MNS_Backend::boot();
	}

	public function load_textdomain(): void {
		load_plugin_textdomain(
			'medyar-nursing-services',
			false,
			dirname( MNS_PLUGIN_BASENAME ) . '/languages'
		);
	}

}
