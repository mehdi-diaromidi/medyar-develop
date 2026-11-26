<?php
/**
 * Shared UI helpers and renderers. Views prefer these over inline markup
 * so every page stays consistent with the design system.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_UI {

	/**
	 * Ensure icon helper is loaded.
	 */
	public static function boot_icons(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		require_once MNS_PLUGIN_DIR . 'public/views/partials/icons.php';
		$done = true;
	}

	/**
	 * Support phone (digits only for tel:). Overridable via mns_settings[support_phone].
	 */
	public static function support_phone(): string {
		$phone = MNS_Config::setting( 'support_phone', '02188607015' );
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		return is_string( $digits ) && '' !== $digits ? $digits : '02188607015';
	}

	public static function support_tel_href(): string {
		return 'tel:' . self::support_phone();
	}

	/**
	 * @param array<string,mixed> $args See status-badge.php.
	 */
	public static function status_badge( string $slug, array $args = array() ): void {
		$args['slug'] = $slug;
		self::partial( 'status-badge', $args );
	}

	/**
	 * @param array<string,mixed> $args See order-timeline.php.
	 */
	public static function order_timeline( string $slug, array $args = array() ): void {
		$args['slug'] = $slug;
		self::partial( 'order-timeline', $args );
	}

	/**
	 * @param array<string,mixed> $args title, lead, actions (HTML), back_url, back_label.
	 */
	public static function page_header( array $args ): void {
		self::partial( 'page-header', $args );
	}

	/**
	 * @param array<string,mixed> $args See empty-state.php.
	 */
	public static function empty_state( array $args = array() ): void {
		self::partial( 'empty-state', $args );
	}

	/**
	 * @param array<string,mixed> $args See error-state.php.
	 */
	public static function error_state( array $args = array() ): void {
		self::partial( 'error-state', $args );
	}

	/**
	 * @param array<string,mixed> $args See skeleton.php.
	 */
	public static function skeleton( array $args = array() ): void {
		self::partial( 'skeleton', $args );
	}

	/**
	 * @param array<string,mixed> $args See alert.php.
	 */
	public static function alert( array $args ): void {
		self::partial( 'alert', $args );
	}

	/**
	 * @param array<string,mixed> $args See alert-card.php.
	 */
	public static function alert_card( array $args ): void {
		self::partial( 'alert-card', $args );
	}

	/**
	 * @param array<string,mixed> $args See section-head.php.
	 */
	public static function section_head( array $args ): void {
		self::partial( 'section-head', $args );
	}

	/**
	 * @param array<string,mixed> $args See list-item.php.
	 */
	public static function list_item( array $args ): void {
		self::partial( 'list-item', $args );
	}

	/**
	 * Resolve sidebar/bottom-nav active key for a panel page slug.
	 */
	public static function nav_active( string $panel, string $page ): string {
		if ( 'nurse' === $panel ) {
			if ( in_array( $page, array( 'order-view', 'checklist', 'report', 'drug' ), true ) ) {
				return 'orders';
			}
			if ( 'ratings' === $page ) {
				return 'profile';
			}
			return $page;
		}
		if ( 'order-view' === $page ) {
			return 'orders';
		}
		if ( 'invoice-view' === $page ) {
			return 'invoices';
		}
		/* Mobile "more" hub covers secondary patient pages. */
		if ( in_array( $page, array( 'patients', 'recurring', 'loyalty', 'surveys' ), true ) ) {
			return 'more';
		}
		return $page;
	}

	/**
	 * Whether a sidebar item slug should show as active for the current page.
	 */
	public static function nav_item_is_active( string $panel, string $page, string $slug ): bool {
		if ( $slug === $page ) {
			return true;
		}
		/* The desktop sidebar has its own "My ratings" item; the mobile bottom nav files it under "profile". */
		if ( 'nurse' === $panel && 'ratings' === $page && 'profile' === $slug ) {
			return false;
		}
		$active = self::nav_active( $panel, $page );
		if ( $slug === $active ) {
			return true;
		}
		/* Parent highlight for detail pages on desktop sidebar. */
		if ( in_array( $page, array( 'order-view', 'checklist', 'report', 'drug' ), true ) && 'orders' === $slug ) {
			return true;
		}
		if ( 'invoice-view' === $page && 'invoices' === $slug ) {
			return true;
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $args See support-call.php.
	 */
	public static function support_call( array $args = array() ): void {
		self::partial( 'support-call', $args );
	}

	/**
	 * @param array<string,mixed> $args See price-summary.php.
	 */
	public static function price_summary( array $args ): void {
		self::partial( 'price-summary', $args );
	}

	/**
	 * @param array<string,mixed> $args See nurse-card.php.
	 */
	public static function nurse_card( array $args ): void {
		self::partial( 'nurse-card', $args );
	}

	/**
	 * @param array<string,mixed> $args See stamp-card.php.
	 */
	public static function stamp_card( array $args ): void {
		self::partial( 'stamp-card', $args );
	}

	/**
	 * @param array<string,mixed> $args See star-rating.php.
	 */
	public static function star_rating( array $args ): void {
		self::partial( 'star-rating', $args );
	}

	/**
	 * @param array<string,mixed> $args See sticky-action.php.
	 */
	public static function sticky_action( array $args ): void {
		self::partial( 'sticky-action', $args );
	}

	/**
	 * Bottom nav for a panel. Items: key/slug, label, icon, url, primary?, external?.
	 *
	 * @param array<int,array<string,mixed>> $items  Nav items; empty = defaults.
	 * @param array<string,int>              $badges Optional count badges keyed by item key.
	 */
	public static function bottom_nav( string $panel, string $current, array $items = array(), array $badges = array() ): void {
		self::partial(
			'bottom-nav',
			array(
				'panel'   => $panel,
				'current' => $current,
				'items'   => $items,
				'badges'  => $badges,
			)
		);
	}

	/**
	 * Default mobile bottom-nav items for a panel.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function default_bottom_nav_items( string $panel ): array {
		if ( 'nurse' === $panel ) {
			return array(
				array(
					'key'   => 'dashboard',
					'label' => MNS_Copy::t( 'nav.dashboard' ),
					'icon'  => 'home',
					'url'   => MNS_Pages::panel_url( 'nurse', 'dashboard' ),
				),
				array(
					'key'   => 'orders',
					'label' => MNS_Copy::t( 'nav.orders' ),
					'icon'  => 'orders',
					'url'   => MNS_Pages::panel_url( 'nurse', 'orders' ),
				),
				array(
					'key'   => 'availability',
					'label' => MNS_Copy::t( 'nav.schedule' ),
					'icon'  => 'schedule',
					'url'   => MNS_Pages::panel_url( 'nurse', 'availability' ),
				),
				array(
					'key'   => 'profile',
					'label' => MNS_Copy::t( 'nav.profile' ),
					'icon'  => 'user',
					'url'   => MNS_Pages::panel_url( 'nurse', 'profile' ),
				),
			);
		}

		return array(
			array(
				'key'   => 'dashboard',
				'label' => MNS_Copy::t( 'nav.dashboard' ),
				'icon'  => 'home',
				'url'   => MNS_Pages::panel_url( 'patient', 'dashboard' ),
			),
			array(
				'key'   => 'orders',
				'label' => MNS_Copy::t( 'nav.orders' ),
				'icon'  => 'orders',
				'url'   => MNS_Pages::panel_url( 'patient', 'orders' ),
			),
			array(
				'key'     => 'new-order',
				'label'   => MNS_Copy::t( 'nav.new' ),
				'icon'    => 'plus',
				'url'     => MNS_Pages::panel_url( 'patient', 'new-order' ),
				'primary' => true,
			),
			array(
				'key'   => 'invoices',
				'label' => MNS_Copy::t( 'nav.invoices' ),
				'icon'  => 'invoice',
				'url'   => MNS_Pages::panel_url( 'patient', 'invoices' ),
			),
			array(
				'key'   => 'more',
				'label' => MNS_Copy::t( 'nav.more' ),
				'icon'  => 'more',
				'url'   => MNS_Pages::panel_url( 'patient', 'patients' ),
			),
		);
	}

	/**
	 * Icon classes for links that leave the nursing patient/nurse panel.
	 */
	public static function exit_icon_class(): string {
		return 'drplus-icon-arrow-up-left-square button-icon';
	}

	/**
	 * Compact exit-panel mark (Medyar account, wallet, …).
	 */
	public static function exit_icon(): string {
		return '<i class="' . esc_attr( self::exit_icon_class() ) . '" aria-hidden="true"></i>';
	}

	/**
	 * Compact external-link mark (alias of exit_icon for older call sites).
	 */
	public static function external_mark(): string {
		return self::exit_icon();
	}

	/**
	 * Human page titles for document.title / headers.
	 *
	 * @return array<string,string>
	 */
	public static function page_titles( string $panel ): array {
		if ( 'nurse' === $panel ) {
			return array(
				'dashboard'    => __( 'داشبورد', 'medyar-nursing-services' ),
				'orders'       => __( 'سفارش‌های من', 'medyar-nursing-services' ),
				'order-view'   => __( 'جزئیات سفارش', 'medyar-nursing-services' ),
				'checklist'    => __( 'چک‌لیست', 'medyar-nursing-services' ),
				'report'       => __( 'گزارش پایان مراجعه', 'medyar-nursing-services' ),
				'drug'         => __( 'مرحلهٔ دارو', 'medyar-nursing-services' ),
				'availability' => __( 'برنامه و دسترسی', 'medyar-nursing-services' ),
				'finance'      => __( 'مالی', 'medyar-nursing-services' ),
				'ratings'      => __( 'امتیازهای من', 'medyar-nursing-services' ),
				'profile'      => __( 'پروفایل', 'medyar-nursing-services' ),
				'ui-kit'       => __( 'کیت کامپوننت‌ها', 'medyar-nursing-services' ),
			);
		}
		return array(
			'dashboard'    => __( 'داشبورد', 'medyar-nursing-services' ),
			'new-order'    => __( 'ثبت سفارش', 'medyar-nursing-services' ),
			'orders'       => __( 'سفارش‌های من', 'medyar-nursing-services' ),
			'order-view'   => __( 'جزئیات سفارش', 'medyar-nursing-services' ),
			'patients'     => __( 'بیماران من', 'medyar-nursing-services' ),
			'invoices'     => __( 'فاکتورها و پرداخت‌ها', 'medyar-nursing-services' ),
			'invoice-view' => __( 'جزئیات فاکتور', 'medyar-nursing-services' ),
			'recurring'    => __( 'خدمات دوره‌ای', 'medyar-nursing-services' ),
			'loyalty'      => __( 'کارت وفاداری و تخفیف', 'medyar-nursing-services' ),
			'surveys'      => __( 'پرسشنامه‌ها', 'medyar-nursing-services' ),
			'ui-kit'       => __( 'کیت کامپوننت‌ها', 'medyar-nursing-services' ),
		);
	}

	/**
	 * M4+ placeholder for real panel users (T-E.4): no fixture data.
	 */
	public static function soon_for_real( string $panel ): bool {
		if ( ! class_exists( 'MNS_Nurse_Access', true ) || ! MNS_Nurse_Access::is_real_panel_user( $panel ) ) {
			return false;
		}
		echo '<div class="mns-preview-banner" role="status">' . esc_html__( 'این بخش به‌زودی فعال می‌شود', 'medyar-nursing-services' ) . '</div>';
		self::empty_state(
			array(
				'title' => __( 'به‌زودی', 'medyar-nursing-services' ),
				'text'  => __( 'این بخش هنوز برای حساب شما فعال نشده است. از منو به بخش‌های فعال بروید.', 'medyar-nursing-services' ),
				'icon'  => 'clock',
			)
		);
		return true;
	}

	/**
	 * Render a partial relative to public/views/partials/.
	 *
	 * @param array<string,mixed> $args Variables extracted into the partial.
	 */
	public static function partial( string $name, array $args = array() ): void {
		$file = MNS_PLUGIN_DIR . 'public/views/partials/' . $name . '.php';
		if ( ! is_readable( $file ) ) {
			return;
		}
		self::boot_icons();
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- intentional for view partials.
		extract( $args, EXTR_SKIP );
		require $file;
	}
}
