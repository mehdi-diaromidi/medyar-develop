<?php
/**
 * Plugin bootstrap.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Plugin {

	/** @var self|null */
	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Oldest nursing-plugin version whose shared parts (pickers, formats, gateways, nav groups) the club uses. */
	public const MNS_MIN_VERSION = '0.9.4';

	public static function mns_ready(): bool {
		return defined( 'MNS_VERSION' ) && class_exists( 'MNS_Time', false )
			&& version_compare( (string) MNS_VERSION, self::MNS_MIN_VERSION, '>=' );
	}

	public static function mns_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html( sprintf( 'افزونه‌ی «باشگاه‌های سلامت مدیار» به «خدمات پرستاری مدیار» نسخه‌ی %1$s یا بالاتر نیاز دارد (نسخه‌ی فعلی: %2$s). آن را فعال یا به‌روز کنید.', self::MNS_MIN_VERSION, defined( 'MNS_VERSION' ) ? (string) MNS_VERSION : 'نصب‌نشده' ) );
		echo '</p></div>';
	}

	public function init(): void {
		MHC_Roles::register();
		MHC_Settings::boot();
		// Autoload icons file so mhc_icon() exists for templates.
		class_exists( 'MHC_Icons', true );
		MHC_Pages::boot();
		MHC_Page_Templates::instance()->init();
		MHC_Rewrite::boot();
		MHC_Assets::boot();
		MHC_Account_Entry::boot();
		MHC_Shortcodes::boot();
		MHC_Access::boot();
		MHC_Files::boot();
		MHC_Sms::boot();
		MHC_Invites::boot();
		MHC_Payments::boot();
		MHC_Cron::boot();
		MHC_Print::boot();
		MHC_REST::boot();
		MHC_Doctor_Signup::boot();
		MHC_Doctor_Photo::boot();
		MHC_Patient_Signup::boot();
		MHC_Admin_Doctors::boot();
		MHC_Admin_Doctor_Add::boot();
		MHC_Admin_Assign::boot();
		MHC_Admin_Courses::boot();
		MHC_Admin_Menu::boot();
		MHC_Admin_Settings::boot();
		MHC_Admin_Coupons::boot();
		MHC_Coupons::boot();
		MHC_Demo::boot();
		MHC_Faraz_Patterns::boot();

		add_action( 'admin_init', array( $this, 'maybe_migrate' ) );
		add_action( 'admin_init', array( $this, 'maybe_ensure_pages' ) );
		add_action( 'admin_notices', array( 'MHC_Pages', 'maybe_conflict_notice' ) );
	}

	public function maybe_migrate(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( MHC_Migrations::needs_run() ) {
			MHC_Migrations::run();
		}
	}

	/** Idempotent page creation if activation missed them. */
	public function maybe_ensure_pages(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$ids  = get_option( MHC_Pages::OPT_PAGE_IDS, array() );
		$need = ! is_array( $ids )
			|| empty( $ids['bp-club'] )
			|| empty( $ids['bp-club-doctor-rules'] )
			|| ! get_page_by_path( 'bp-club' )
			|| ! get_page_by_path( 'bp-club-doctor-rules' );
		if ( $need ) {
			MHC_Pages::ensure_pages();
		}
	}
}
