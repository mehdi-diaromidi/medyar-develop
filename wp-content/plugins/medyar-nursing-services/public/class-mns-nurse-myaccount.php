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
	public const QV_PAGE      = 'mns_nurse_apply';
	public const SLUG         = 'nurse-panel';

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'add_endpoint' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_vars' ), 0 );
		add_filter( 'request', array( __CLASS__, 'route_request' ), 5 );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'add_wc_query_var' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'add_menu_item' ), 41 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render' ) );
		add_filter( 'the_title', array( __CLASS__, 'endpoint_title' ), 10, 2 );
		// The form itself lives at /nurse-panel/ (not under /my-account/); the My-account menu link points there.
		add_filter( 'woocommerce_get_endpoint_url', array( __CLASS__, 'endpoint_url' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		add_filter( 'template_include', array( __CLASS__, 'template' ), 99 );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ), 20 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'icon_styles' ), 31 );
		add_filter( 'drplus/account_menu_items', array( __CLASS__, 'header_account_item' ), 20, 2 );
	}

	public static function add_endpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		add_rewrite_rule( '^' . self::SLUG . '/?$', 'index.php?' . self::QV_PAGE . '=1', 'top' );
	}

	/**
	 * /nurse-panel/ must work without depending on a rewrite-rules flush: match the path itself.
	 *
	 * @param array<string,mixed> $query_vars Parsed query vars.
	 * @return array<string,mixed>
	 */
	public static function route_request( $query_vars ) {
		global $wp;
		if ( is_array( $query_vars ) && isset( $wp->request ) && self::SLUG === trim( (string) $wp->request, '/' ) ) {
			return array( self::QV_PAGE => '1' );
		}
		return $query_vars;
	}

	/** Whether this request is the standalone application page (/nurse-panel/). */
	public static function is_page_request(): bool {
		global $wp;
		if ( '' !== (string) get_query_var( self::QV_PAGE ) ) {
			return true;
		}
		// The root endpoint rule (`nurse-panel(/…)?`) also matches /nurse-panel/ when the page rule is not flushed yet.
		return isset( $wp->query_vars[ self::ENDPOINT ] ) && ! ( function_exists( 'is_account_page' ) && is_account_page() );
	}

	/**
	 * @param string $url      Endpoint URL.
	 * @param string $endpoint Endpoint.
	 */
	public static function endpoint_url( $url, $endpoint ) {
		return self::ENDPOINT === $endpoint ? home_url( '/' . self::SLUG . '/' ) : $url;
	}

	/** Guests log in first; the old /my-account/nurse-panel/ address moves to the new one. */
	public static function maybe_redirect(): void {
		if ( self::is_page_request() ) {
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( MNS_Nurse_Access::login_url( self::url() ) );
				exit;
			}
			// Approved nurses go straight into the operational panel (searching /nurse-panel/ should open it).
			$force_form = isset( $_GET['mns_form'] ) && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin-only preview flag.
			if ( ! $force_form && 'approved' === MNS_Nurse_Access::status() && class_exists( 'MNS_Pages', true ) ) {
				wp_safe_redirect( MNS_Pages::panel_url( 'nurse', 'dashboard' ) );
				exit;
			}
			return;
		}
		if ( function_exists( 'is_account_page' ) && is_account_page() && self::is_endpoint() ) {
			wp_safe_redirect( add_query_arg( wp_unslash( $_GET ), self::url() ), 301 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			exit;
		}
	}

	/** @param string $tpl Template path. */
	public static function template( $tpl ) {
		if ( ! self::is_page_request() ) {
			return $tpl;
		}
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );
		$file = MNS_PLUGIN_DIR . 'public/views/nurse/application-page.php';
		return is_readable( $file ) ? $file : $tpl;
	}

	/** @param string $title Title. */
	public static function document_title( $title ) {
		return self::is_page_request() ? self::label() . ' - ' . get_bloginfo( 'name' ) : $title;
	}

	/**
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( self::is_page_request() ) {
			$classes[] = 'mns-nurse-apply-page';
		}
		return $classes;
	}

	/**
	 * @param string[] $vars Query vars.
	 * @return string[]
	 */
	public static function add_query_vars( array $vars ): array {
		$vars[] = self::ENDPOINT;
		$vars[] = self::QV_PAGE;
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
	 * Sit directly under «درخواست پنل متخصص» when that item exists; otherwise before logout.
	 *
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
			$new[ $key ] = $label;
			if ( ! $inserted && 'specialist-dashboard' === $key ) {
				$new[ self::ENDPOINT ] = self::label();
				$inserted              = true;
			}
		}
		if ( ! $inserted ) {
			$fallback = array();
			foreach ( $new as $key => $label ) {
				if ( 'customer-logout' === $key ) {
					$fallback[ self::ENDPOINT ] = self::label();
					$inserted                     = true;
				}
				$fallback[ $key ] = $label;
			}
			$new = $fallback;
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
		return home_url( '/' . self::SLUG . '/' );
	}

	public static function is_endpoint(): bool {
		global $wp;
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( self::ENDPOINT ) ) {
			return true;
		}
		return isset( $wp->query_vars[ self::ENDPOINT ] );
	}

	public static function enqueue(): void {
		if ( ! self::is_page_request() ) {
			return;
		}
		MNS_Assets::enqueue_public();
		MNS_Assets::enqueue_arp_css();
	}

	/**
	 * Nurse icon (assets/img/nurse-panel.svg) as a CSS mask, so it takes the colour of the text around it like
	 * the theme's icon font. Used by: the header account popover, the "My account" side menu and the dashboard card.
	 * The class `drplus-icon-mns-nurse` is the single hook for all three.
	 */
	public static function icon_styles(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$file = MNS_PLUGIN_DIR . 'assets/img/nurse-panel.svg';
		if ( ! is_readable( $file ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$svg  = (string) file_get_contents( $file );
		$mask = 'url("data:image/svg+xml;base64,' . base64_encode( $svg ) . '")'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$sel  = '.drplus-icon-mns-nurse::before,.woocommerce-MyAccount-navigation-link--' . self::ENDPOINT . ' a > i:first-child::before';
		$css  = $sel . '{content:"";display:block;width:1em;height:1em;background:currentColor;'
			. '-webkit-mask:' . $mask . ' center/contain no-repeat;mask:' . $mask . ' center/contain no-repeat}';
		$handle = 'mns-nurse-icon';
		wp_register_style( $handle, false, array(), MNS_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $css );
	}

	/**
	 * Entry in the theme's header account popover (`ul.account-items.header-account-items.header-popover`), through
	 * the theme's own `drplus/account_menu_items` filter (the same one the affiliate plugin uses) — no theme file edit.
	 * It goes before "log out" and carries the class `account-nurse` on the `li`.
	 *
	 * @param mixed $items     Items (label/link/icon).
	 * @param mixed $logged_in Whether the visitor is logged in.
	 * @return mixed
	 */
	public static function header_account_item( $items, $logged_in ) {
		if ( ! is_array( $items ) || ! $logged_in ) {
			return $items;
		}
		$entry = array(
			'label' => esc_html( self::label() ),
			'link'  => esc_url( self::url() ),
			'icon'  => 'drplus-icon-mns-nurse',
		);
		$out   = array();
		$added = false;
		foreach ( $items as $key => $item ) {
			if ( ! $added && is_array( $item ) && ! empty( $item['link'] ) && false !== strpos( (string) $item['link'], 'customer-logout' ) ) {
				$out['nurse'] = $entry;
				$added        = true;
			}
			$out[ $key ] = $item;
		}
		if ( ! $added ) {
			$out['nurse'] = $entry;
		}
		return $out;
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
