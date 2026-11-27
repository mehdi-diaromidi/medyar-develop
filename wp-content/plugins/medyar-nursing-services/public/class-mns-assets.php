<?php
/**
 * Asset registration and conditional enqueue.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Assets {

	public const HANDLE_PUBLIC = 'mns-public';
	public const HANDLE_ADMIN  = 'mns-admin';

	public static function init(): void {
		// Front assets are enqueued explicitly when an MNS screen renders (phase 3).
		// Admin enqueue is triggered from MNS_Admin on mns_* screens.
	}

	/**
	 * Cache-busting version: the host serves assets with a one-year max-age, so the URL must change
	 * whenever a file does (plugin version + file mtime).
	 */
	private static function asset_ver( string $relative ): string {
		$path = MNS_PLUGIN_DIR . $relative;
		return is_readable( $path ) ? MNS_VERSION . '.' . (string) filemtime( $path ) : MNS_VERSION;
	}

	public static function enqueue_public(): void {
		// The nurse's order list keeps its own row layout; it loads first so later refinements in public.css still win.
		$base = array();
		if ( 'nurse' === MNS_Pages::current_panel() && 'orders' === MNS_Pages::current_page( 'nurse' ) ) {
			wp_register_style( 'mns-nurse-orders', MNS_PLUGIN_URL . 'assets/css/nurse-orders.css', array(), self::asset_ver( 'assets/css/nurse-orders.css' ) );
			$base[] = 'mns-nurse-orders';
		}

		wp_enqueue_style(
			self::HANDLE_PUBLIC,
			MNS_PLUGIN_URL . 'assets/css/public.css',
			$base,
			self::asset_ver( 'assets/css/public.css' )
		);

		// Every panel dropdown is styled here and nowhere else (after public.css and the affiliate stylesheet).
		wp_enqueue_style(
			'mns-dropdown',
			MNS_PLUGIN_URL . 'assets/css/dropdown.css',
			array( self::HANDLE_PUBLIC ),
			self::asset_ver( 'assets/css/dropdown.css' )
		);

		// Every panel text field is styled here (it borrows the variables of dropdown.css).
		wp_enqueue_style(
			'mns-fields',
			MNS_PLUGIN_URL . 'assets/css/fields.css',
			array( 'mns-dropdown' ),
			self::asset_ver( 'assets/css/fields.css' )
		);

		// Nurse checklist sheet (after the shared field styles it builds on).
		wp_enqueue_style(
			'mns-nurse-checklist',
			MNS_PLUGIN_URL . 'assets/css/nurse-checklist.css',
			array( 'mns-fields' ),
			self::asset_ver( 'assets/css/nurse-checklist.css' )
		);

		// Page headers of both panels.
		wp_enqueue_style(
			'mns-headers',
			MNS_PLUGIN_URL . 'assets/css/headers.css',
			array( self::HANDLE_PUBLIC ),
			self::asset_ver( 'assets/css/headers.css' )
		);

		wp_enqueue_script(
			self::HANDLE_PUBLIC,
			MNS_PLUGIN_URL . 'assets/js/public.js',
			array(),
			self::asset_ver( 'assets/js/public.js' ),
			true
		);

		wp_localize_script(
			self::HANDLE_PUBLIC,
			'mnsPublic',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'restUrl'   => esc_url_raw( rest_url( 'mns/v1' ) ),
				'nonce'     => wp_create_nonce( 'mns_public' ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'      => MNS_Copy::for_js(),
				'calendar'  => MNS_Format::js_calendar(),
				'supportTel'=> MNS_UI::support_tel_href(),
			)
		);

		if ( 'patient' === MNS_Pages::current_panel() && 'new-order' === MNS_Pages::current_page( 'patient' ) ) {
			self::enqueue_jalali_datepicker();
			// The location picker; it loads the map library only when the map is first opened.
			wp_enqueue_script(
				'mns-map-picker',
				MNS_PLUGIN_URL . 'assets/js/map-picker.js',
				array(),
				self::asset_ver( 'assets/js/map-picker.js' ),
				true
			);
		}

		if ( 'nurse' === MNS_Pages::current_panel() && 'profile' === MNS_Pages::current_page( 'nurse' ) ) {
			self::enqueue_jalali_datepicker();
		}

		if ( 'patient' === MNS_Pages::current_panel() && in_array( MNS_Pages::current_page( 'patient' ), array( 'orders', 'invoices', 'invoice-view' ), true ) ) {
			self::enqueue_arp_list_kit();
		}

		if ( 'nurse' === MNS_Pages::current_panel() && in_array( MNS_Pages::current_page( 'nurse' ), array( 'orders', 'finance' ), true ) ) {
			self::enqueue_arp_list_kit();
		}
	}

	/**
	 * Jalali datepicker (Persian WooCommerce's persianDatepicker, themed "mns" in public.css) for the
	 * order wizard's date field. Without Persian WooCommerce the field accepts a typed, validated date.
	 */
	private static function enqueue_jalali_datepicker(): void {
		if ( ! function_exists( 'PW' ) || ! defined( 'PW_VERSION' ) ) {
			return;
		}
		wp_enqueue_script( 'pw-datepicker-js', PW()->plugin_url( 'assets/js/persian-datepicker.min.js' ), array( 'jquery' ), PW_VERSION, true );
		// The wizard script must load after the picker (and jQuery).
		global $wp_scripts;
		if ( isset( $wp_scripts->registered[ self::HANDLE_PUBLIC ] ) ) {
			$wp_scripts->registered[ self::HANDLE_PUBLIC ]->deps = array_merge( $wp_scripts->registered[ self::HANDLE_PUBLIC ]->deps, array( 'jquery', 'pw-datepicker-js' ) );
		}
		// The theme's babakhani picker redefines the global `persianDate` the PW picker needs.
		add_action(
			'wp_enqueue_scripts',
			static function () {
				wp_dequeue_script( 'drplus-pdp' );
				wp_dequeue_script( 'drplus-pd' );
				wp_dequeue_style( 'drplus-pdp' );
			},
			1000
		);
	}

	/**
	 * Only the affiliate plugin's stylesheet (cards, step list, header) for pages that borrow its form look,
	 * like the nurse application in "My account". Without the ARP plugin nothing is added.
	 */
	public static function enqueue_arp_css(): void {
		if ( ! defined( 'ARP_PLUGIN_URL' ) || ! defined( 'ARP_PLUGIN_DIR' ) ) {
			return;
		}
		$css_path = ARP_PLUGIN_DIR . 'assets/css/public.css';
		if ( ! is_readable( $css_path ) ) {
			return;
		}
		wp_enqueue_style( 'arp-public', ARP_PLUGIN_URL . 'assets/css/public.css', array(), (string) filemtime( $css_path ) );
		global $wp_styles;
		if ( isset( $wp_styles->registered[ self::HANDLE_PUBLIC ] ) && ! in_array( 'arp-public', (array) $wp_styles->registered[ self::HANDLE_PUBLIC ]->deps, true ) ) {
			$wp_styles->registered[ self::HANDLE_PUBLIC ]->deps[] = 'arp-public';
		}
	}

	/**
	 * «My orders» reuses the affiliate panel's filter form, table and pager
	 * (`.arp-refs-filters`, `.arp-table`, `.arp-refs-pager`) with its CSS + JS
	 * (Jalali pickers, custom selects, auto-submit). Without the ARP plugin the
	 * form still works with native selects and typed dates.
	 */
	private static function enqueue_arp_list_kit(): void {
		if ( ! defined( 'ARP_PLUGIN_URL' ) || ! defined( 'ARP_PLUGIN_DIR' ) ) {
			return;
		}
		$css_path = ARP_PLUGIN_DIR . 'assets/css/public.css';
		$js_path  = ARP_PLUGIN_DIR . 'assets/js/public.js';
		if ( ! is_readable( $css_path ) || ! is_readable( $js_path ) ) {
			return;
		}
		wp_enqueue_style( 'arp-public', ARP_PLUGIN_URL . 'assets/css/public.css', array(), (string) filemtime( $css_path ) );

		$deps = array( 'jquery' );
		if ( function_exists( 'PW' ) && defined( 'PW_VERSION' ) ) {
			wp_enqueue_script( 'pw-datepicker-js', PW()->plugin_url( 'assets/js/persian-datepicker.min.js' ), array( 'jquery' ), PW_VERSION, true );
			$deps[] = 'pw-datepicker-js';
			// The theme's babakhani picker redefines the global `persianDate` the PW picker needs.
			add_action(
				'wp_enqueue_scripts',
				static function () {
					wp_dequeue_script( 'drplus-pdp' );
					wp_dequeue_script( 'drplus-pd' );
					wp_dequeue_style( 'drplus-pdp' );
				},
				1000
			);
		}
		wp_enqueue_script( 'arp-public', ARP_PLUGIN_URL . 'assets/js/public.js', $deps, (string) filemtime( $js_path ), true );

		// MNS overrides must win over ARP rules of equal specificity.
		global $wp_styles;
		if ( isset( $wp_styles->registered[ self::HANDLE_PUBLIC ] ) ) {
			$wp_styles->registered[ self::HANDLE_PUBLIC ]->deps[] = 'arp-public';
		}
	}

	public static function enqueue_admin(): void {
		wp_enqueue_style(
			self::HANDLE_ADMIN,
			MNS_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			self::asset_ver( 'assets/css/admin.css' )
		);

		$date_deps = array();
		if ( function_exists( 'PW' ) && defined( 'PW_VERSION' ) ) {
			wp_enqueue_script( 'pw-datepicker-js', PW()->plugin_url( 'assets/js/persian-datepicker.min.js' ), array( 'jquery' ), PW_VERSION, true );
			$date_deps[] = 'pw-datepicker-js';
		}

		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_enqueue_script(
			self::HANDLE_ADMIN,
			MNS_PLUGIN_URL . 'assets/js/admin.js',
			array_merge( array( 'jquery', 'jquery-ui-sortable' ), $date_deps ),
			self::asset_ver( 'assets/js/admin.js' ),
			true
		);

		wp_localize_script(
			self::HANDLE_ADMIN,
			'mnsAdmin',
			array(
				'locations'     => class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::locations_payload() : array( 'provinces' => array() ),
				'nurses'        => class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::approved_nurse_rows() : array(),
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'assignNonce'   => wp_create_nonce( 'mns_order_assign' ),
				'serviceNonce'  => wp_create_nonce( 'mns_service_ajax' ),
				'searchNonce'   => wp_create_nonce( 'mns_admin_search' ),
				'searchPage'    => class_exists( 'MNS_Admin_Search', true ) ? MNS_Admin_Ui::url( MNS_Admin_Search::PAGE ) : '',
			)
		);
	}
}
