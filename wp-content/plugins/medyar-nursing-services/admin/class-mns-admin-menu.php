<?php
/**
 * Admin menu — single source of truth (T-L.5).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Menu {

	public const SLUG_DASHBOARD = 'mns-dashboard';
	public const SLUG_MONITOR   = 'mns-monitor';
	public const SLUG_ASSIGN    = 'mns-assign';
	public const SLUG_MANUAL    = 'mns-manual-order';
	public const SLUG_NURSES    = 'mns-nurses';
	public const SLUG_COVERAGE  = 'mns-coverage';
	public const SLUG_PATIENTS  = 'mns-patients';
	public const SLUG_FINANCE   = 'mns-finance';
	public const SLUG_REPORTS   = 'mns-reports';
	public const SLUG_SERVICES  = 'mns-services';
	public const SLUG_SETTINGS  = 'mns-settings';
	public const SLUG_SMS       = 'mns-sms';
	public const SLUG_AUDIT     = 'mns-audit';

	/** @var self|null */
	private static $instance = null;

	/** @var array<string,string> slug => hook suffix */
	private $hooks = array();

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_head', array( $this, 'maybe_help_tabs' ) );
	}

	/**
	 * @return string[]
	 */
	public function hooks(): array {
		return array_values( $this->hooks );
	}

	public function is_mns_screen( string $hook_suffix ): bool {
		if ( in_array( $hook_suffix, $this->hooks(), true ) ) {
			return true;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return is_string( $page ) && 0 === strpos( $page, 'mns-' );
	}

	/**
	 * @return array{nurses_pending:int,needs_review:int,urgent_open:int,unassigned:int,today:int,in_progress:int,total:int,finance_attention:int}
	 */
	public function bubble_counts(): array {
		if ( class_exists( 'MNS_Admin_Stats', true ) && class_exists( 'MNS_DB', true ) && MNS_DB::table( 'orders' ) ) {
			try {
				$b = MNS_Admin_Stats::bubbles();
				$b['finance_attention'] = class_exists( 'MNS_Admin_Stats', true ) ? MNS_Admin_Stats::unpaid_followup_count() : 0;
				return $b;
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// fall through.
			}
		}
		return array(
			'nurses_pending'    => 0,
			'needs_review'      => 0,
			'urgent_open'       => 0,
			'unassigned'        => 0,
			'today'             => 0,
			'in_progress'       => 0,
			'total'             => 0,
			'finance_attention' => 0,
		);
	}

	public function register_menus(): void {
		$bubbles = $this->bubble_counts();
		$root    = 'خدمات پرستاری';
		$root_n  = (int) ( $bubbles['unassigned'] ?? 0 ) + (int) ( $bubbles['nurses_pending'] ?? 0 ) + (int) ( $bubbles['finance_attention'] ?? 0 );
		if ( $root_n > 0 ) {
			$root .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>',
				$root_n,
				esc_html( MNS_Admin_Ui::fa_n( $root_n ) )
			);
		}

		$hook = add_menu_page(
			'خدمات پرستاری',
			$root,
			MNS_Roles::cap_for_page( self::SLUG_DASHBOARD ),
			self::SLUG_DASHBOARD,
			array( $this, 'render_dashboard' ),
			'dashicons-heart',
			27
		);
		if ( is_string( $hook ) ) {
			$this->hooks[ self::SLUG_DASHBOARD ] = $hook;
		}

		$assign_label = 'تخصیص';
		if ( ! empty( $bubbles['unassigned'] ) ) {
			$assign_label .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>',
				(int) $bubbles['unassigned'],
				esc_html( MNS_Admin_Ui::fa_n( $bubbles['unassigned'] ) )
			);
		}

		$nurses_label = 'عضویت پرستاران';
		if ( ! empty( $bubbles['nurses_pending'] ) ) {
			$nurses_label .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>',
				(int) $bubbles['nurses_pending'],
				esc_html( MNS_Admin_Ui::fa_n( $bubbles['nurses_pending'] ) )
			);
		}

		$finance_label = 'مالی';
		if ( ! empty( $bubbles['finance_attention'] ) ) {
			$finance_label .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>',
				(int) $bubbles['finance_attention'],
				esc_html( MNS_Admin_Ui::fa_n( $bubbles['finance_attention'] ) )
			);
		}

		// Daily work order (T-L.5).
		$sections = array(
			self::SLUG_DASHBOARD => array( 'پیشخوان', 'پیشخوان', array( $this, 'render_dashboard' ), null ),
			self::SLUG_MONITOR   => array( 'رصد مرکزی', 'سفارش‌ها (رصد)', array( 'MNS_Admin_Monitor', 'render' ), array( 'MNS_Admin_Monitor', 'load' ) ),
			self::SLUG_ASSIGN    => array( 'تخصیص', $assign_label, array( 'MNS_Admin_Orders', 'render_page' ), null ),
			self::SLUG_MANUAL    => array( 'سفارش تلفنی', 'سفارش تلفنی', array( 'MNS_Admin_Manual', 'render' ), null ),
			self::SLUG_NURSES    => array( 'عضویت پرستاران', $nurses_label, array( 'MNS_Admin_Nurses', 'render' ), array( 'MNS_Admin_Nurses', 'load' ) ),
			self::SLUG_COVERAGE  => array( 'پوشش و تقاضا', 'پوشش و تقاضا', array( 'MNS_Admin_Coverage', 'render' ), array( 'MNS_Admin_Coverage', 'load' ) ),
			self::SLUG_PATIENTS  => array( 'بیماران', 'بیماران', array( 'MNS_Admin_Patients', 'render' ), array( 'MNS_Admin_Patients', 'load' ) ),
			self::SLUG_FINANCE   => array( 'مالی', $finance_label, array( 'MNS_Admin_Finance', 'render' ), array( 'MNS_Admin_Finance', 'load' ) ),
			self::SLUG_REPORTS   => array( 'گزارش‌ها', 'گزارش‌ها', array( $this, 'render_reports' ), null ),
			self::SLUG_SERVICES  => array( 'خدمات', 'خدمات', array( 'MNS_Admin_Services', 'render_page' ), null ),
			self::SLUG_SETTINGS  => array( 'تنظیمات', 'تنظیمات', array( 'MNS_Admin_Settings', 'render_page' ), null ),
			self::SLUG_SMS       => array( 'پیامک', 'پیامک', array( $this, 'render_sms' ), null ),
			self::SLUG_AUDIT     => array( 'گزارش تغییرات', 'گزارش تغییرات', array( 'MNS_Admin_Audit', 'render' ), array( 'MNS_Admin_Audit', 'load' ) ),
			MNS_Admin_Search::PAGE => array( 'جستجو', 'جستجو', array( 'MNS_Admin_Search', 'render' ), null ),
		);

		foreach ( $sections as $slug => $meta ) {
			$cb = $meta[2];
			if ( ! is_callable( $cb ) ) {
				$cb = array( $this, 'render_fallback' );
			}
			$page_cap = MNS_Roles::cap_for_page( $slug );
			// Hide search from sidebar (admin bar + in-page); still register URL.
			$menu_title = ( MNS_Admin_Search::PAGE === $slug ) ? null : $meta[1];
			$parent     = self::SLUG_DASHBOARD;
			if ( null === $menu_title ) {
				$sub = add_submenu_page( null, $meta[0], $meta[0], $page_cap, $slug, $cb );
			} else {
				$sub = add_submenu_page( $parent, $meta[0], $menu_title, $page_cap, $slug, $cb );
			}
			if ( is_string( $sub ) ) {
				$this->hooks[ $slug ] = $sub;
				if ( ! empty( $meta[3] ) && is_callable( $meta[3] ) ) {
					add_action( 'load-' . $sub, $meta[3] );
				}
			}
		}
	}

	public function render_dashboard(): void {
		$this->guard_page( self::SLUG_DASHBOARD );
		$view = MNS_PLUGIN_DIR . 'admin/views/dashboard.php';
		if ( is_readable( $view ) ) {
			require $view;
			return;
		}
		$this->render_fallback();
	}

	public function render_reports(): void {
		$this->guard_page( self::SLUG_REPORTS );
		$_GET['tab'] = 'reports'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( class_exists( 'MNS_Admin_Finance', true ) ) {
			MNS_Admin_Finance::render();
			return;
		}
		$this->render_fallback();
	}

	public function render_sms(): void {
		$this->guard_page( self::SLUG_SMS );
		$_GET['tab'] = 'sms'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( class_exists( 'MNS_Admin_Settings', true ) ) {
			MNS_Admin_Settings::render_page();
			return;
		}
		$this->render_fallback();
	}

	public function render_fallback(): void {
		$this->guard_page( self::SLUG_DASHBOARD );
		MNS_Admin_Ui::header( 'خدمات پرستاری' );
		echo '<div class="notice notice-warning inline"><p>این بخش هنوز بارگذاری نشده است. ماژول بک‌اند را بررسی کنید.</p></div>';
		MNS_Admin_Ui::footer();
	}

	private function guard_page( string $slug ): void {
		if ( ! MNS_Roles::user_can_page( $slug ) ) {
			wp_die( esc_html( 'شما اجازه دسترسی به این صفحه را ندارید.' ) );
		}
	}

	public function maybe_help_tabs(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || empty( $screen->id ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $page || 0 !== strpos( $page, 'mns-' ) ) {
			return;
		}
		$helps = array(
			'mns-dashboard'    => 'پیشخوان خلاصهٔ روز را نشان می‌دهد. هشدارها را اول بررسی کنید، سپس بورد امروز و صف تخصیص.',
			'mns-monitor'      => 'رصد مرکزی فهرست همهٔ سفارش‌هاست. برای جزئیات روی کد سفارش کلیک کنید؛ فیلترها و خروجی CSV در نوار بالا هستند.',
			'mns-assign'       => 'اینجا سفارش‌های بدون پرستار را تخصیص می‌دهید. پیشنهاد امتیازدار را ببینید و در صورت نیاز «اجبار» را با دلیل بزنید.',
			'mns-manual-order' => 'سفارش تلفنی برای تماس‌های پشتیبانی است. موبایل را وارد کنید تا حساب/نشانی قبلی پر شود.',
			'mns-nurses'       => 'عضویت و پروفایل پرستاران. صف «در انتظار» را روزانه خالی کنید؛ تعلیق همیشه با دلیل.',
			'mns-coverage'     => 'ماتریس پوشش نشان می‌دهد کجا کمبود نیرو داریم. خروجی CSV برای برنامه‌ریزی شیفت مفید است.',
			'mns-patients'     => 'حساب مشتری و بیماران زیر آن. از نمای ۳۶۰ برای تماس، سفارش تلفنی و یادداشت داخلی استفاده کنید.',
			'mns-finance'      => 'صدور فاکتور، پیگیری پرداخت و گزارش مالی. تب «نیازمند پیگیری» را روزانه چک کنید.',
			'mns-reports'      => 'گزارش‌های تحلیلی فروش و عملکرد. خروجی CSV از هر گزارش در دسترس است.',
			'mns-services'     => 'کاتالوگ خدمات و قیمت‌ها. قبل از غیرفعال کردن دسته، وابستگی سفارش‌های باز را بررسی کنید.',
			'mns-settings'     => 'آستانه‌ها، اسلات‌ها و وزن تخصیص. هر تغییر در گزارش تغییرات ثبت می‌شود.',
			'mns-sms'          => 'الگوهای پیامک و تست ارسال. الگوی خالی ارسال نمی‌شود.',
			'mns-audit'        => 'تاریخچهٔ تغییرات موجودیت‌ها برای ممیزی و پشتیبانی.',
		);
		if ( empty( $helps[ $page ] ) ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'mns-help',
				'title'   => 'راهنما',
				'content' => '<p>' . esc_html( $helps[ $page ] ) . '</p>',
			)
		);
	}
}
