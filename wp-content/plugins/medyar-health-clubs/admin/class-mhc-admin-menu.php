<?php
/**
 * Top-level admin menu «باشگاه‌های سلامت».
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Menu {

	public const SLUG          = 'mhc-clubs';
	public const SLUG_SETTINGS = 'mhc-settings';

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function register(): void {
		add_menu_page(
			'باشگاه‌های سلامت',
			'باشگاه‌های سلامت',
			MHC_Roles::CAP_MANAGE,
			self::SLUG,
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-heart',
			58
		);
		add_submenu_page(
			self::SLUG,
			'پیشخوان',
			'پیشخوان',
			MHC_Roles::CAP_MANAGE,
			self::SLUG,
			array( __CLASS__, 'render_dashboard' )
		);
		add_submenu_page(
			self::SLUG,
			'تنظیمات',
			'تنظیمات',
			MHC_Roles::CAP_MANAGE,
			self::SLUG_SETTINGS,
			array( 'MHC_Admin_Settings', 'render_page' )
		);
	}

	public static function assets( string $hook ): void {
		if ( false === strpos( $hook, 'mhc-' ) && false === strpos( $hook, 'mhc_clubs' ) && false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		MHC_Admin_UI::enqueue_hint_css();
	}

	public static function render_dashboard(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'باشگاه‌های سلامت', 'medyar-health-clubs' ) . '</h1>';
		echo MHC_Admin_UI::hint( 'پیشخوان کامل در فازهای بعدی؛ فعلاً اسکلت افزونه فعال است.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p>' . esc_html__( 'نسخهٔ افزونه:', 'medyar-health-clubs' ) . ' ' . esc_html( MHC_VERSION ) . '</p>';
		echo '<p>' . esc_html__( 'نسخهٔ اسکیما:', 'medyar-health-clubs' ) . ' ' . esc_html( (string) MHC_Migrations::current_version() ) . '</p>';
		echo '</div>';
	}
}
