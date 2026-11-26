<?php
/**
 * Develop-only tools hub (T-L.4).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Dev_Hub {

	public const PAGE = 'mns-dev-tools';

	public static function allowed(): bool {
		if ( defined( 'MNS_DEV_TOOLS' ) && MNS_DEV_TOOLS ) {
			return true;
		}
		return class_exists( 'MNS_E2E', true ) && MNS_E2E::host_allowed();
	}

	public static function boot(): void {
		if ( ! self::allowed() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 98 );
	}

	public static function menu(): void {
		add_submenu_page(
			MNS_Admin_Menu::SLUG_DASHBOARD,
			'ابزار توسعه',
			'ابزار توسعه',
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function guard_or_die(): void {
		if ( ! current_user_can( 'manage_options' ) || ! self::allowed() ) {
			wp_die( 'این ابزار روی این محیط در دسترس نیست.', 'یافت نشد', array( 'response' => 404 ) );
		}
	}

	/**
	 * @return array<int,array{slug:string,label:string,desc:string,url:string}>
	 */
	public static function tools(): array {
		return array(
			array(
				'slug'  => MNS_Admin_TestCenter::PAGE,
				'label' => 'مرکز تست',
				'desc'  => 'سناریوهای آزمایش دستی و پیوند ورود آزمایشی',
				'url'   => admin_url( 'admin.php?page=' . MNS_Admin_TestCenter::PAGE ),
			),
			array(
				'slug'  => MNS_Admin_Selftest::PAGE,
				'label' => 'Self-test',
				'desc'  => 'بررسی خودکار سلامت افزونه',
				'url'   => admin_url( 'admin.php?page=' . MNS_Admin_Selftest::PAGE ),
			),
			array(
				'slug'  => MNS_Admin_E2E::PAGE,
				'label' => 'E2E',
				'desc'  => 'محیط آزمایش سرتاسری سفارش',
				'url'   => admin_url( 'admin.php?page=' . MNS_Admin_E2E::PAGE ),
			),
			array(
				'slug'  => MNS_Admin_Db_Status::PAGE_SLUG,
				'label' => 'وضعیت دیتابیس',
				'desc'  => 'جدول‌ها و نسخهٔ پایگاه داده',
				'url'   => admin_url( 'admin.php?page=' . MNS_Admin_Db_Status::PAGE_SLUG ),
			),
			array(
				'slug'  => MNS_Admin_Reset::PAGE,
				'label' => 'بازنشانی',
				'desc'  => 'پاک کردن داده‌های آزمایشی',
				'url'   => admin_url( 'admin.php?page=' . MNS_Admin_Reset::PAGE ),
			),
		);
	}

	public static function render(): void {
		self::guard_or_die();
		MNS_Admin_Ui::header( 'ابزار توسعه' );
		echo '<p>این صفحات فقط روی محیط توسعه (یا با ثابت <code>MNS_DEV_TOOLS</code>) در دسترس‌اند. قبل از لانچ، چک‌لیست <code>docs/knowledge/09-development/LAUNCH-ADMIN.md</code> را ببینید.</p>';
		echo '<div class="mns-dev-cards">';
		foreach ( self::tools() as $t ) {
			echo '<a class="mns-dev-card" href="' . esc_url( $t['url'] ) . '"><strong>' . esc_html( $t['label'] ) . '</strong><span>' . esc_html( $t['desc'] ) . '</span></a>';
		}
		echo '</div>';
		MNS_Admin_Ui::footer();
	}
}
