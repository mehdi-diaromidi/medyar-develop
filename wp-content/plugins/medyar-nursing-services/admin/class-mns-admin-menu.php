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

	/**
	 * Pages that share one sidebar entry. The first one the user may open carries the entry; the others
	 * keep their own address and are reached through tabs or buttons inside the page.
	 */
	private const GROUPS = array(
		'orders'   => array(
			'label' => 'سفارش‌ها',
			'pages' => array( self::SLUG_MONITOR, self::SLUG_MANUAL ),
		),
		'nurses'   => array(
			'label' => 'پرستاران',
			'pages' => array( self::SLUG_NURSES, self::SLUG_COVERAGE ),
		),
		'settings' => array(
			'label' => 'تنظیمات',
			'pages' => array( self::SLUG_SETTINGS, self::SLUG_SMS, self::SLUG_AUDIT ),
		),
	);

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_head', array( $this, 'maybe_help_tabs' ) );
		// admin_head runs after the access check and before the menu is printed: hidden pages stay reachable.
		add_action( 'admin_head', array( $this, 'hide_grouped_pages' ) );
		add_filter( 'parent_file', array( $this, 'highlight_parent' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_submenu' ) );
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

		$badge = static function ( int $n ): string {
			if ( $n < 1 ) {
				return '';
			}
			return sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>', $n, esc_html( MNS_Admin_Ui::fa_n( $n ) ) );
		};
		$group_badges  = array( 'nurses' => $badge( (int) ( $bubbles['nurses_pending'] ?? 0 ) ) );
		$assign_label  = 'تخصیص' . $badge( (int) ( $bubbles['unassigned'] ?? 0 ) );
		$finance_label = 'مالی' . $badge( (int) ( $bubbles['finance_attention'] ?? 0 ) );

		// Daily work order (T-L.5).
		$sections = array(
			self::SLUG_DASHBOARD => array( 'پیشخوان', 'پیشخوان', array( $this, 'render_dashboard' ), null ),
			self::SLUG_MONITOR   => array( 'سفارش‌ها', 'سفارش‌ها', array( 'MNS_Admin_Monitor', 'render' ), array( 'MNS_Admin_Monitor', 'load' ) ),
			self::SLUG_ASSIGN    => array( 'تخصیص سفارش‌ها', $assign_label, array( 'MNS_Admin_Orders', 'render_page' ), null ),
			self::SLUG_MANUAL    => array( 'سفارش تلفنی', 'سفارش تلفنی', array( 'MNS_Admin_Manual', 'render' ), null ),
			self::SLUG_NURSES    => array( 'پرستاران', 'پرستاران', array( 'MNS_Admin_Nurses', 'render' ), array( 'MNS_Admin_Nurses', 'load' ) ),
			self::SLUG_COVERAGE  => array( 'پوشش و تقاضا', 'پوشش و تقاضا', array( 'MNS_Admin_Coverage', 'render' ), array( 'MNS_Admin_Coverage', 'load' ) ),
			self::SLUG_PATIENTS  => array( 'بیماران', 'بیماران', array( 'MNS_Admin_Patients', 'render' ), array( 'MNS_Admin_Patients', 'load' ) ),
			self::SLUG_FINANCE   => array( 'مالی', $finance_label, array( 'MNS_Admin_Finance', 'render' ), array( 'MNS_Admin_Finance', 'load' ) ),
			self::SLUG_REPORTS   => array( 'گزارش عملیات', 'گزارش عملیات', array( 'MNS_Admin_Reports', 'render' ), array( 'MNS_Admin_Finance', 'load' ) ),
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
			$group      = self::group_of( $slug );
			if ( null !== $menu_title && '' !== $group && self::visible_slug( $group ) === $slug ) {
				$menu_title = self::GROUPS[ $group ]['label'] . ( $group_badges[ $group ] ?? '' );
			}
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

	/** Group id of a page, or '' when it has its own sidebar entry. */
	public static function group_of( string $slug ): string {
		foreach ( self::GROUPS as $id => $group ) {
			if ( in_array( $slug, $group['pages'], true ) ) {
				return $id;
			}
		}
		return '';
	}

	/** The page that carries the group's sidebar entry for this user. */
	public static function visible_slug( string $group ): string {
		foreach ( self::GROUPS[ $group ]['pages'] as $slug ) {
			if ( MNS_Roles::user_can_page( $slug ) ) {
				return $slug;
			}
		}
		return self::GROUPS[ $group ]['pages'][0];
	}

	/** The develop tool pages are listed on the tools hub, not in the sidebar. */
	private static function dev_slugs(): array {
		if ( ! class_exists( 'MNS_Admin_Dev_Hub', true ) || ! MNS_Admin_Dev_Hub::allowed() || ! current_user_can( 'manage_options' ) ) {
			return array();
		}
		return array_column( MNS_Admin_Dev_Hub::tools(), 'slug' );
	}

	public function hide_grouped_pages(): void {
		foreach ( self::GROUPS as $id => $group ) {
			$visible = self::visible_slug( $id );
			foreach ( $group['pages'] as $slug ) {
				if ( $slug !== $visible ) {
					remove_submenu_page( self::SLUG_DASHBOARD, $slug );
				}
			}
		}
		foreach ( self::dev_slugs() as $slug ) {
			remove_submenu_page( self::SLUG_DASHBOARD, $slug );
		}
	}

	private static function current_page(): string {
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * @param string|null $parent_file Core value.
	 * @return string|null
	 */
	public function highlight_parent( $parent_file ) {
		$page = self::current_page();
		if ( '' !== self::group_of( $page ) || in_array( $page, self::dev_slugs(), true ) ) {
			return self::SLUG_DASHBOARD;
		}
		return $parent_file;
	}

	/**
	 * @param string|null $submenu_file Core value.
	 * @return string|null
	 */
	public function highlight_submenu( $submenu_file ) {
		$page  = self::current_page();
		$group = self::group_of( $page );
		if ( '' !== $group ) {
			return self::visible_slug( $group );
		}
		if ( in_array( $page, self::dev_slugs(), true ) ) {
			return MNS_Admin_Dev_Hub::PAGE;
		}
		return $submenu_file;
	}

	/**
	 * Title, header buttons and tab row of a grouped list screen. Detail screens are left as they are.
	 *
	 * @param array<int,array<string,string>> $actions Header buttons.
	 * @return array{0:string,1:array<int,array<string,string>>,2:string}
	 */
	public static function group_header( string $title, array $actions ): array {
		$page = self::current_page();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['id'] ) || ! empty( $_GET['mns_nurse'] ) || ! empty( $_GET['mns_bulk_suspend'] ) ) {
			return array( $title, $actions, '' );
		}
		if ( self::SLUG_AUDIT === $page ) {
			return array( 'تنظیمات', $actions, MNS_Admin_Settings::tabs_html( 'audit' ) );
		}

		$tabs    = array(); // key => array( page, extra args, label, waiting count ).
		$current = $page;
		$group   = self::group_of( $page );
		if ( 'nurses' === $group ) {
			$counts = self::instance()->bubble_counts();
			$tabs   = array(
				self::SLUG_NURSES => array( self::SLUG_NURSES, array(), 'فهرست پرستاران', (int) ( $counts['nurses_pending'] ?? 0 ) ),
			);
			// Same rule as the coverage screen itself.
			if ( current_user_can( 'manage_options' ) || current_user_can( MNS_Roles::CAP_MANAGE ) ) {
				$tabs['capacity'] = array( self::SLUG_COVERAGE, array( 'tab' => 'capacity' ), 'ظرفیت و تقاضا', 0 );
				$tabs['areas']    = array( self::SLUG_COVERAGE, array( 'tab' => MNS_Admin_Nurse_Areas::TAB ), 'پرستاران هر منطقه', 0 );
			}
			if ( self::SLUG_COVERAGE === $page ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$current = ( isset( $_GET['tab'] ) && MNS_Admin_Nurse_Areas::TAB === sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) ) ? 'areas' : 'capacity';
			}
			$title = self::GROUPS['nurses']['label'];
		} else {
			$dev = self::dev_slugs();
			if ( ! $dev || ( MNS_Admin_Dev_Hub::PAGE !== $page && ! in_array( $page, $dev, true ) ) ) {
				return array( $title, $actions, '' );
			}
			$tabs = array( MNS_Admin_Dev_Hub::PAGE => array( MNS_Admin_Dev_Hub::PAGE, array(), 'همهٔ ابزارها', 0 ) );
			foreach ( MNS_Admin_Dev_Hub::tools() as $tool ) {
				$tabs[ $tool['slug'] ] = array( $tool['slug'], array(), $tool['label'], 0 );
			}
			$title = 'ابزار توسعه';
		}

		$html  = '';
		$pages = array();
		foreach ( $tabs as $key => $tab ) {
			if ( 'nurses' === $group && ! MNS_Roles::user_can_page( $tab[0] ) ) {
				continue;
			}
			$pages[] = $tab[0];
			$html   .= sprintf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s%5$s</a>',
				esc_url( MNS_Admin_Ui::url( $tab[0], $tab[1] ) ),
				$key === $current ? ' nav-tab-active' : '',
				$key === $current ? ' aria-current="page"' : '',
				esc_html( $tab[2] ),
				$tab[3] > 0 ? ' <span class="mns-fin-bub">' . esc_html( MNS_Admin_Ui::fa_n( $tab[3] ) ) . '</span>' : ''
			);
		}
		// A header button that only repeats a tab is dropped.
		$actions = array_values(
			array_filter(
				$actions,
				static function ( $action ) use ( $pages ): bool {
					parse_str( (string) wp_parse_url( (string) ( $action['url'] ?? '' ), PHP_URL_QUERY ), $query );
					return ! in_array( (string) ( $query['page'] ?? '' ), $pages, true );
				}
			)
		);
		if ( count( $pages ) < 2 ) {
			return array( $title, $actions, '' );
		}
		return array( $title, $actions, '<nav class="nav-tab-wrapper wp-clearfix mns-tabs" aria-label="منوی فرعی">' . $html . '</nav>' );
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
			'mns-monitor'      => 'این صفحه فهرست همهٔ سفارش‌هاست. برای جزئیات روی کد سفارش کلیک کنید؛ فیلترها و خروجی CSV در نوار بالا هستند.',
			'mns-assign'       => 'اینجا سفارش‌های بدون پرستار را تخصیص می‌دهید. پیشنهاد امتیازدار را ببینید و در صورت نیاز «اجبار» را با دلیل بزنید.',
			'mns-manual-order' => 'سفارش تلفنی برای تماس‌های پشتیبانی است. موبایل را وارد کنید تا حساب/نشانی قبلی پر شود.',
			'mns-nurses'       => 'عضویت و پروفایل پرستاران. صف «در انتظار» را روزانه خالی کنید؛ تعلیق همیشه با دلیل.',
			'mns-coverage'     => 'ماتریس پوشش نشان می‌دهد کجا کمبود نیرو داریم. خروجی CSV برای برنامه‌ریزی شیفت مفید است. تب «پرستاران هر منطقه» تعداد پرستاران فعال هر استان، شهر و منطقه را نشان می‌دهد.',
			'mns-patients'     => 'حساب مشتری و بیماران زیر آن. از نمای ۳۶۰ برای تماس، سفارش تلفنی و یادداشت داخلی استفاده کنید.',
			'mns-finance'      => 'صدور فاکتور، پیگیری پرداخت و گزارش مالی. تب «نیازمند پیگیری» را روزانه چک کنید.',
			'mns-reports'      => 'وضعیت کارها به زبان ساده. زیر هر کادر توضیح داده شده که عدد آن یعنی چه؛ از هر کادر خروجی CSV می‌گیرید.',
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
