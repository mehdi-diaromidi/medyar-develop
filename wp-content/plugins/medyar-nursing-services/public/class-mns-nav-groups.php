<?php
/**
 * Account navigation in groups (owner, 2026-11-29: «only group the existing buttons, nothing special»).
 *
 * The header account popover and the My account sidebar keep exactly the same buttons; they are only put in
 * one fixed order and given a small heading per group, so people see where they are:
 *   پیشخوان · خدمات من · کیف پول و پرداخت · پنل‌ها و همکاری · حساب کاربری · خروج
 * No button is added, removed or renamed. Filters only; no theme or plugin file is edited. No JavaScript.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nav_Groups {

	/** Group id => heading ('' = no heading). Order = order on screen. */
	private const GROUPS = array(
		'top'      => '',
		'services' => 'خدمات مدیار',
		'money'    => 'کیف پول و پرداخت',
		'panels'   => 'پنل‌ها و همکاری',
		'account'  => 'حساب کاربری',
		'end'      => '',
	);

	/** Endpoint / item key => group. Anything not listed goes to «حساب کاربری». */
	private const MAP = array(
		'dashboard'            => 'top',
		'nursing'              => 'services',
		'nursing-request'      => 'services',
		'appointments'         => 'services',
		'orders'               => 'services',
		'chats'                => 'services',
		'my-cases'             => 'services',
		'notifications'        => 'services',
		'wallet'               => 'money',
		'sheyda-wallet'        => 'money',
		'wallet-topup'         => 'money',
		'payment-methods'      => 'money',
		'specialist-dashboard' => 'panels',
		'nurse-panel'          => 'panels',
		'nurse'                => 'panels',
		'bp-club'              => 'panels',
		'arp-panel'            => 'panels',
		'affiliate'            => 'panels',
		'invited-colleagues'   => 'panels',
		'customer-logout'      => 'end',
		'logout'               => 'end',
	);

	private const HEAD = 'mns-nav-head';

	public static function boot(): void {
		add_filter( 'drplus/account_menu_items', array( __CLASS__, 'header' ), 999, 2 );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'sidebar' ), 1000 );
		add_filter( 'woocommerce_account_menu_item_classes', array( __CLASS__, 'item_classes' ), 20, 2 );
		add_filter( 'woocommerce_get_endpoint_url', array( __CLASS__, 'heading_url' ), 20, 2 );
		add_action( 'wp_head', array( __CLASS__, 'styles' ), 99 );
	}

	private static function group_of( string $key ): string {
		return self::MAP[ $key ] ?? 'account';
	}

	/** The endpoint a header link points at (last part of its path), or '' for logout links. */
	private static function key_of_link( string $link ): string {
		$link = html_entity_decode( $link );
		if ( false !== strpos( $link, 'customer-logout' ) || false !== strpos( $link, 'action=logout' ) ) {
			return 'logout';
		}
		$path  = trim( (string) wp_parse_url( $link, PHP_URL_PATH ), '/' );
		$parts = '' === $path ? array() : explode( '/', $path );
		$last  = (string) end( $parts );
		return 'my-account' === $last ? 'dashboard' : sanitize_key( $last );
	}

	/* ------------------------------------------------------------------ header popover */

	/**
	 * @param mixed $items     Theme and plugin entries (logged in: a list; plugins add string keys).
	 * @param mixed $logged_in Logged in.
	 * @return mixed
	 */
	public static function header( $items, $logged_in ) {
		if ( ! is_array( $items ) || ! $logged_in || count( $items ) < 4 ) {
			return $items;
		}
		$buckets = array_fill_keys( array_keys( self::GROUPS ), array() );
		foreach ( $items as $key => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$k = is_string( $key ) && isset( self::MAP[ $key ] ) ? $key : self::key_of_link( (string) ( $item['link'] ?? '' ) );
			$buckets[ self::group_of( $k ) ][ $key ] = $item;
		}
		$out = array();
		foreach ( self::GROUPS as $group => $title ) {
			if ( ! $buckets[ $group ] ) {
				continue;
			}
			// Header popover: same order, no group titles (owner, 2026-11-29); titles are only in the sidebar.
			foreach ( $buckets[ $group ] as $key => $item ) {
				// Numeric keys of the theme stay numeric-looking so the theme adds no class for them.
				if ( is_int( $key ) ) {
					$out[] = $item;
				} else {
					$out[ $key ] = $item;
				}
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ My account sidebar */

	/**
	 * @param mixed $items endpoint => label.
	 * @return mixed
	 */
	public static function sidebar( $items ) {
		if ( ! is_array( $items ) || count( $items ) < 4 ) {
			return $items;
		}
		// Inside the specialist panel the theme shows that panel's own sections: leave them alone.
		foreach ( array_keys( $items ) as $key ) {
			if ( 0 === strpos( (string) $key, 'specialist-dashboard/' ) ) {
				return $items;
			}
		}
		$buckets = array_fill_keys( array_keys( self::GROUPS ), array() );
		foreach ( $items as $key => $label ) {
			$buckets[ self::group_of( (string) $key ) ][ $key ] = $label;
		}
		$out = array();
		foreach ( self::GROUPS as $group => $title ) {
			if ( ! $buckets[ $group ] ) {
				continue;
			}
			if ( '' !== $title ) {
				$out[ self::HEAD . '-' . $group ] = $title;
			}
			$out += $buckets[ $group ];
		}
		return $out;
	}

	/**
	 * @param string[] $classes  Classes of the menu `li`.
	 * @param string   $endpoint Endpoint key.
	 * @return string[]
	 */
	public static function item_classes( $classes, $endpoint ) {
		if ( 0 === strpos( (string) $endpoint, self::HEAD . '-' ) ) {
			$classes   = array_diff( (array) $classes, array( 'is-active' ) );
			$classes[] = self::HEAD;
		}
		return $classes;
	}

	/**
	 * A heading is not a page.
	 *
	 * @param string $url      URL.
	 * @param string $endpoint Endpoint key.
	 */
	public static function heading_url( $url, $endpoint ) {
		return 0 === strpos( (string) $endpoint, self::HEAD . '-' ) ? '#' : $url;
	}

	/* ------------------------------------------------------------------ styles (small, inline) */

	public static function styles(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		?>
		<style id="mns-nav-groups">
			/* Sidebar group titles: blue text + a pale blue line to the end of the row, so they never look like the
			   thin gray borders the theme draws under every button. Titles are not links: no hover, no animation. */
			.woocommerce-MyAccount-navigation li.mns-nav-head{margin-top:12px !important;margin-bottom:0 !important;padding-bottom:0 !important;pointer-events:none}
			.woocommerce-MyAccount-navigation li.mns-nav-head::after{display:none !important}
			.woocommerce-MyAccount-navigation li.mns-nav-head > a,.woocommerce-MyAccount-navigation li.mns-nav-head:hover > a,.woocommerce-MyAccount-navigation li.mns-nav-head:focus-within > a{pointer-events:none;cursor:default;font-size:.75rem;font-weight:700;color:var(--primary-100,#0272b1) !important;background:none !important;padding:6px 0 6px !important;min-height:0;display:flex;align-items:center;gap:10px;white-space:nowrap;transition:none !important}
			.woocommerce-MyAccount-navigation li.mns-nav-head > a > i,.woocommerce-MyAccount-navigation li.mns-nav-head .woocommerce-MyAccount-navigation-active-icon,.woocommerce-MyAccount-navigation li.mns-nav-head > a::before{display:none !important}
			.woocommerce-MyAccount-navigation li.mns-nav-head .woocommerce-MyAccount-navigation-link-text{transition:none !important}
			.woocommerce-MyAccount-navigation li.mns-nav-head > a::after{content:"";display:block;flex:1;height:2px;border-radius:2px;background:rgba(2,114,177,.22);position:static;width:auto;border:0;transform:none;opacity:1}
			/* Phones: the «» tab that opens the My account menu sits above the drawer (z-index 100001, set by
			   medyar-myaccount-dashboard); hide it while the drawer is open, show it again once it closes. */
			@media screen and (max-width:767px){
				.woocommerce:has(.myaccount-sidebar-wrap.mobile-expanded) .myaccount-sidebar-mobile-expand,
				body:has(.myaccount-sidebar-wrap.mobile-expanded) .myaccount-sidebar-mobile-expand{opacity:0 !important;visibility:hidden !important;pointer-events:none !important;transition:opacity .15s ease,visibility .15s ease}
			}
		</style>
		<?php
	}
}
