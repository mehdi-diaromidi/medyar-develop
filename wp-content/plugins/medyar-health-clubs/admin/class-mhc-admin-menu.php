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
	public const SLUG_DOCTOR_APPS = 'mhc-doctor-apps';
	public const SLUG_DOCTORS     = 'mhc-doctors';
	public const SLUG_ASSIGN      = 'mhc-assign';
	public const SLUG_COURSES     = 'mhc-courses';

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
			'دوره‌ها',
			'دوره‌ها',
			MHC_Roles::CAP_MANAGE,
			self::SLUG_COURSES,
			array( 'MHC_Admin_Courses', 'render_page' )
		);
		$pending = class_exists( 'MHC_Doctor_Applications' ) ? MHC_Doctor_Applications::count_status( 'pending' ) : 0;
		$apps_label = 'درخواست‌های پزشک';
		if ( $pending > 0 ) {
			$apps_label .= ' <span class="awaiting-mod count-' . esc_attr( (string) $pending ) . '"><span class="pending-count">' . esc_html( number_format_i18n( $pending ) ) . '</span></span>';
		}
		add_submenu_page(
			self::SLUG,
			'درخواست‌های پزشک',
			$apps_label,
			MHC_Roles::CAP_MANAGE,
			self::SLUG_DOCTOR_APPS,
			array( 'MHC_Admin_Doctors', 'render_apps' )
		);
		add_submenu_page(
			self::SLUG,
			'پزشکان',
			'پزشکان',
			MHC_Roles::CAP_MANAGE,
			self::SLUG_DOCTORS,
			array( 'MHC_Admin_Doctors', 'render_doctors' )
		);
		$awaiting = class_exists( 'MHC_Assignment' ) ? count( MHC_Assignment::awaiting_list( 200 ) ) : 0;
		$assign_label = 'صف تخصیص';
		if ( $awaiting > 0 ) {
			$assign_label .= ' <span class="awaiting-mod count-' . esc_attr( (string) $awaiting ) . '"><span class="pending-count">' . esc_html( number_format_i18n( $awaiting ) ) . '</span></span>';
		}
		add_submenu_page(
			self::SLUG,
			'صف تخصیص',
			$assign_label,
			MHC_Roles::CAP_MANAGE,
			self::SLUG_ASSIGN,
			array( 'MHC_Admin_Assign', 'render_page' )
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
		$rel = 'assets/js/admin-settings.js';
		wp_enqueue_script(
			'mhc-admin-settings',
			MHC_PLUGIN_URL . $rel,
			array(),
			MHC_VERSION . '.' . (string) ( is_file( MHC_PLUGIN_DIR . $rel ) ? filemtime( MHC_PLUGIN_DIR . $rel ) : '0' ),
			true
		);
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
