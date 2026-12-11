<?php
/**
 * Activation / deactivation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Activator {

	public static function activate(): void {
		if ( ! self::ensure_mns() ) {
			deactivate_plugins( MHC_PLUGIN_BASENAME );
			wp_die(
				esc_html( sprintf( 'برای فعال‌سازی باشگاه‌های سلامت، افزونه‌ی خدمات پرستاری مدیار نسخه‌ی %s یا بالاتر باید فعال باشد.', MHC_Plugin::MNS_MIN_VERSION ) ),
				esc_html__( 'وابستگی ناقص', 'medyar-health-clubs' ),
				array( 'back_link' => true )
			);
		}

		MHC_Roles::register();

		if ( false === get_option( MHC_Settings::OPTION, false ) ) {
			add_option( MHC_Settings::OPTION, MHC_Settings::defaults(), '', false );
		}

		MHC_Migrations::run();
		MHC_Pages::ensure_pages();
		MHC_Rewrite::add_rules();
		flush_rewrite_rules( false );
		update_option( 'mhc_rewrite_flushed', MHC_VERSION, false );
	}

	public static function deactivate(): void {
		flush_rewrite_rules( false );
	}

	private static function ensure_mns(): bool {
		if ( defined( 'MNS_VERSION' ) ) {
			return version_compare( (string) MNS_VERSION, MHC_Plugin::MNS_MIN_VERSION, '>=' );
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'medyar-nursing-services/medyar-nursing-services.php' );
	}
}
