<?php
/**
 * WooCommerce "My account" page "درخواست پنل پرستار": the nurse application (info + documents, then the
 * schedule and the regions she can cover) and its status. Follows the pattern of the affiliate plugin's
 * "invited colleagues" endpoint.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_MyAccount {

	public const ENDPOINT     = 'nurse-panel';
	public const FLUSH_OPTION = 'mns_nurse_endpoint_flushed';

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'add_endpoint' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_vars' ), 0 );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'add_wc_query_var' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'add_menu_item' ), 41 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render' ) );
		add_filter( 'the_title', array( __CLASS__, 'endpoint_title' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'account_menu_styles' ), 31 );
	}

	public static function add_endpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	/**
	 * @param string[] $vars Query vars.
	 * @return string[]
	 */
	public static function add_query_vars( array $vars ): array {
		$vars[] = self::ENDPOINT;
		return $vars;
	}

	/**
	 * @param array<string,string> $vars WC query vars.
	 * @return array<string,string>
	 */
	public static function add_wc_query_var( array $vars ): array {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public static function maybe_flush_rewrites(): void {
		if ( get_option( self::FLUSH_OPTION ) === MNS_VERSION ) {
			return;
		}
		self::add_endpoint();
		flush_rewrite_rules( false );
		update_option( self::FLUSH_OPTION, MNS_VERSION, true );
	}

	/**
	 * The menu text follows where the person is: ask → follow up → open the panel.
	 */
	public static function label(): string {
		$status = is_user_logged_in() ? MNS_Nurse_Access::status() : 'none';
		if ( 'pending' === $status ) {
			return 'وضعیت درخواست پرستار';
		}
		if ( in_array( $status, array( 'approved', 'suspended' ), true ) ) {
			return 'پنل پرستار';
		}
		return 'درخواست پنل پرستار';
	}

	/**
	 * @param array<string,string> $items Menu.
	 * @return array<string,string>
	 */
	public static function add_menu_item( array $items ): array {
		if ( ! is_user_logged_in() ) {
			return $items;
		}
		unset( $items[ self::ENDPOINT ] );
		$new      = array();
		$inserted = false;
		foreach ( $items as $key => $label ) {
			if ( ! $inserted && 'customer-logout' === $key ) {
				$new[ self::ENDPOINT ] = self::label();
				$inserted              = true;
			}
			$new[ $key ] = $label;
		}
		if ( ! $inserted ) {
			$new[ self::ENDPOINT ] = self::label();
		}
		return $new;
	}

	public static function endpoint_title( string $title, $id = 0 ): string {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( self::ENDPOINT ) && in_the_loop() ) {
			return self::label();
		}
		return $title;
	}

	public static function url(): string {
		return function_exists( 'wc_get_account_endpoint_url' ) ? (string) wc_get_account_endpoint_url( self::ENDPOINT ) : home_url( '/my-account/' . self::ENDPOINT . '/' );
	}

	public static function is_endpoint(): bool {
		global $wp;
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( self::ENDPOINT ) ) {
			return true;
		}
		return isset( $wp->query_vars[ self::ENDPOINT ] );
	}

	public static function enqueue(): void {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || ! self::is_endpoint() ) {
			return;
		}
		MNS_Assets::enqueue_public();
		MNS_Assets::enqueue_arp_css();
	}

	/**
	 * The theme falls back to a generic icon for unknown endpoints; give this one the "people" glyph.
	 */
	public static function account_menu_styles(): void {
		if ( ! is_user_logged_in() || ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		$handle = 'mns-account-menu-nurse';
		wp_register_style( $handle, false, array(), MNS_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, '.woocommerce-MyAccount-navigation-link--' . self::ENDPOINT . ' a > i:first-child::before{content:"\\e80b"}' );
	}

	public static function render(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$view = MNS_PLUGIN_DIR . 'public/views/nurse/application.php';
		if ( is_readable( $view ) ) {
			require $view;
		}
	}
}
