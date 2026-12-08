<?php
/**
 * My Account + header menu: «ورود به باشگاه فشار خون».
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Account_Entry {

	public const MENU_KEY = 'bp-club';

	public static function boot(): void {
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu_item' ), 42 );
		add_filter( 'woocommerce_get_endpoint_url', array( __CLASS__, 'menu_url' ), 10, 2 );
		add_filter( 'drplus/account_menu_items', array( __CLASS__, 'header_item' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_icon' ), 40 );
	}

	public static function menu_label(): string {
		return 'ورود به باشگاه فشار خون';
	}

	/**
	 * @param array<string,string> $items Items.
	 * @return array<string,string>
	 */
	public static function menu_item( $items ) {
		if ( ! is_array( $items ) ) {
			return $items;
		}
		unset( $items[ self::MENU_KEY ] );
		$out   = array();
		$added = false;
		foreach ( $items as $key => $label ) {
			$out[ $key ] = $label;
			if ( in_array( (string) $key, array( 'nurse-panel', 'nurse', 'arp-panel', 'affiliate' ), true ) && ! $added ) {
				$out[ self::MENU_KEY ] = self::menu_label();
				$added = true;
			}
		}
		if ( ! $added ) {
			$new = array();
			foreach ( $items as $key => $label ) {
				if ( 'customer-logout' === $key || 'logout' === $key ) {
					$new[ self::MENU_KEY ] = self::menu_label();
				}
				$new[ $key ] = $label;
			}
			if ( ! isset( $new[ self::MENU_KEY ] ) ) {
				$new[ self::MENU_KEY ] = self::menu_label();
			}
			return $new;
		}
		return $out;
	}

	/**
	 * @param string $url      URL.
	 * @param string $endpoint Endpoint.
	 */
	public static function menu_url( $url, $endpoint ) {
		return self::MENU_KEY === $endpoint ? MHC_Pages::club_url() : $url;
	}

	/**
	 * @param mixed $items     Items.
	 * @param mixed $logged_in Logged in.
	 * @return mixed
	 */
	public static function header_item( $items, $logged_in ) {
		if ( ! is_array( $items ) || ! $logged_in ) {
			return $items;
		}
		$entry = array(
			'label' => esc_html( self::menu_label() ),
			'link'  => esc_url( MHC_Pages::club_url() ),
			'icon'  => 'drplus-icon-mhc-bp',
		);
		// Prefer after nurse / affiliate keys when present.
		$out   = array();
		$added = false;
		foreach ( $items as $key => $item ) {
			$out[ $key ] = $item;
			if ( ! $added && in_array( (string) $key, array( 'nurse-panel', 'nurse', 'arp-panel', 'affiliate' ), true ) ) {
				$out[ self::MENU_KEY ] = $entry;
				$added = true;
			}
		}
		if ( ! $added ) {
			$out = array( self::MENU_KEY => $entry ) + $out;
		}
		return $out;
	}

	public static function enqueue_icon(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#000" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M3.22 12H9.5l.5-1 2 4.5 2-7 1.5 3.5h5.27"/></svg>';
		$mask = 'url("data:image/svg+xml;base64,' . base64_encode( $svg ) . '")'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$sel  = '.drplus-icon-mhc-bp::before,.woocommerce-MyAccount-navigation-link--' . self::MENU_KEY . ' a > i:first-child::before';
		$css  = $sel . '{content:"";display:block;width:1em;height:1em;background:currentColor;-webkit-mask:' . $mask . ' center/contain no-repeat;mask:' . $mask . ' center/contain no-repeat}';
		wp_register_style( 'mhc-bp-icon', false, array(), MHC_VERSION );
		wp_enqueue_style( 'mhc-bp-icon' );
		wp_add_inline_style( 'mhc-bp-icon', $css );
	}
}
