<?php
/**
 * The account menus, in one order for the whole site: the header popover is a short list of shortcuts, the
 * My account sidebar is grouped, and every role (specialist, nurse, partner) is shown to its owner only.
 * Roles a user can still ask for live behind one entry, «همکاری با مدیار».
 *
 * Works only through filters; neither the theme nor the other plugins are edited. Nothing is removed from
 * My account itself: an entry that leaves a menu is hidden or moved, its page stays where it was.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Account_Menu {

	public const ENDPOINT      = 'cooperation';
	private const ORDERS_KEY   = 'nursing-orders';
	private const FLUSH_OPTION = 'mns_account_menu_flushed';

	/** @var array<string,string> Sidebar key => extra class, filled while the menu is built. */
	private static $classes = array();

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'add_endpoint' ) );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'query_var' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render_page' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( __CLASS__, 'page_title' ) );
		// After every other plugin has added its own entry.
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'sidebar' ), 1000 );
		add_filter( 'woocommerce_account_menu_item_classes', array( __CLASS__, 'item_classes' ), 20, 2 );
		add_filter( 'woocommerce_get_endpoint_url', array( __CLASS__, 'endpoint_url' ), 20, 2 );
		add_filter( 'drplus/account_menu_items', array( __CLASS__, 'header' ), 999, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 40 );
	}

	public static function add_endpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_PAGES );
		if ( '1' !== get_option( self::FLUSH_OPTION ) ) {
			add_action(
				'init',
				static function (): void {
					flush_rewrite_rules( false );
					update_option( self::FLUSH_OPTION, '1', true );
				},
				100
			);
		}
	}

	/**
	 * @param array<string,string> $vars WooCommerce query vars.
	 * @return array<string,string>
	 */
	public static function query_var( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public static function page_title(): string {
		return 'همکاری با مدیار';
	}

	/**
	 * @param string $url      URL.
	 * @param string $endpoint Endpoint key.
	 */
	public static function endpoint_url( $url, $endpoint ) {
		return self::ORDERS_KEY === $endpoint ? self::orders_url() : $url;
	}

	private static function orders_url(): string {
		return MNS_Pages::panel_url( 'patient', 'orders' );
	}

	/* ----------------------------------------------------------------- Roles */

	/**
	 * The three ways of working with Medyar, for the current user.
	 *
	 * @return array<string,array{key:string,menu:string,state:string,panel:string,title:string,text:string,url:string,icon:string}>
	 *         state: active | pending | none.
	 */
	public static function roles(): array {
		static $cache = array();
		$uid = get_current_user_id();
		if ( isset( $cache[ $uid ] ) ) {
			return $cache[ $uid ];
		}
		$out = array();

		try {
			$utils = '\\DrPlus\\Utils\\UtilsSpecialists';
			$links = class_exists( '\\DrPlus\\Utils\\WC' ) ? \DrPlus\Utils\WC::my_account_custom_links() : array();
			if ( isset( $links['specialist-dashboard'] ) && class_exists( $utils ) && function_exists( 'wc_get_account_endpoint_url' ) ) {
				$state = 'none';
				if ( $utils::is_user_specialist( $uid, true ) ) {
					$state = 'active';
				} else {
					$row    = $utils::get_by_user_id( $uid );
					$status = is_object( $row ) ? (string) ( $row->status ?? '' ) : '';
					if ( ! empty( $row ) && 'rejected' !== $status ) {
						$state = 'pending';
					}
				}
				$out['specialist'] = array(
					'menu'  => 'specialist-dashboard',
					'state' => $state,
					'panel' => 'پنل متخصص',
					'title' => 'متخصص',
					'text'  => 'برای پزشک و متخصصی که از بیماران نوبت می‌پذیرد.',
					'url'   => wc_get_account_endpoint_url( 'specialist-dashboard' ),
					'icon'  => 'drplus-icon-stethoscope',
				);
			}
		} catch ( \Throwable $e ) {
			unset( $out['specialist'] );
		}

		if ( class_exists( 'MNS_Nurse_Access', true ) && class_exists( 'MNS_Nurse_MyAccount', true ) ) {
			$status       = MNS_Nurse_Access::status();
			$out['nurse'] = array(
				'menu'  => MNS_Nurse_MyAccount::ENDPOINT,
				'state' => in_array( $status, array( 'approved', 'suspended' ), true ) ? 'active' : ( 'pending' === $status ? 'pending' : 'none' ),
				'panel' => 'پنل پرستار',
				'title' => 'پرستار',
				'text'  => 'برای پرستاری که خدمات پرستاری را در منزل انجام می‌دهد.',
				'url'   => MNS_Nurse_MyAccount::url(),
				'icon'  => 'drplus-icon-mns-nurse',
			);
		}

		if ( class_exists( 'Arp_Roles' ) && class_exists( 'Arp_Pages' ) ) {
			$state = 'none';
			if ( Arp_Roles::user_is_affiliate() ) {
				$state = 'active';
			} elseif ( class_exists( 'Arp_Affiliate_Applications' ) && Arp_Affiliate_Applications::is_pending( $uid ) ) {
				$state = 'pending';
			}
			$out['partner'] = array(
				'menu'  => 'arp-panel',
				'state' => $state,
				'panel' => 'پنل همکاران',
				'title' => 'طرح همکاران',
				'text'  => 'برای کسی که مدیار را به دیگران معرفی می‌کند و پورسانت می‌گیرد.',
				'url'   => Arp_Pages::dashboard_url(),
				'icon'  => 'drplus-icon-profile-2user',
			);
		}

		foreach ( $out as $key => $role ) {
			$out[ $key ]['key'] = $key;
		}
		$cache[ $uid ] = $out;
		return $out;
	}

	/** Whether the user can still ask for at least one role. */
	private static function can_request(): bool {
		return in_array( 'none', array_column( self::roles(), 'state' ), true );
	}

	/** @param array<string,string> $role Role. */
	private static function panel_label( array $role ): string {
		return $role['panel'] . ( 'pending' === $role['state'] ? ' (در حال بررسی)' : '' );
	}

	/* --------------------------------------------------------------- Sidebar */

	/**
	 * @param mixed $items endpoint => label.
	 * @return mixed
	 */
	public static function sidebar( $items ) {
		if ( ! is_array( $items ) || ! is_user_logged_in() ) {
			return $items;
		}
		// Inside the specialist panel the theme shows that panel's own sections.
		foreach ( array_keys( $items ) as $key ) {
			if ( 0 === strpos( (string) $key, 'specialist-dashboard/' ) ) {
				return $items;
			}
		}

		$items[ self::ORDERS_KEY ] = 'سفارش‌های پرستاری';
		self::$classes             = array();
		$panels                    = array();
		$hidden                    = array();
		foreach ( self::roles() as $role ) {
			$key = $role['menu'];
			if ( ! isset( $items[ $key ] ) ) {
				continue;
			}
			if ( 'none' === $role['state'] ) {
				// Kept in the list (the theme finds the current page by it), only not shown.
				$hidden[]                     = $key;
				self::$classes[ $key ]        = 'mns-am-hidden';
			} else {
				$panels[]      = $key;
				$items[ $key ] = self::panel_label( $role );
			}
		}
		if ( in_array( 'arp-panel', $panels, true ) ) {
			$panels[] = 'invited-colleagues';
		}
		if ( self::can_request() ) {
			$items[ self::ENDPOINT ] = 'همکاری با مدیار';
		} else {
			$items[ self::ENDPOINT ]         = 'همکاری با مدیار';
			self::$classes[ self::ENDPOINT ] = 'mns-am-hidden';
		}

		$groups = array(
			'top'      => array( 'dashboard', 'nursing-request' ),
			'panels'   => $panels,
			'services' => array( self::ORDERS_KEY, 'appointments', 'chats', 'my-cases' ),
			'money'    => array( 'wallet', 'sheyda-wallet', 'wallet-topup', 'orders', 'downloads' ),
			'messages' => array( 'notifications', 'tickets' ),
			'account'  => array( 'edit-account', 'edit-address', 'wishlist' ),
		);
		$end    = array( self::ENDPOINT, 'customer-logout' );

		// Anything this class does not know (another plugin's page) stays, with the account entries.
		$known = array_merge( $end, $hidden );
		foreach ( $groups as $keys ) {
			$known = array_merge( $known, $keys );
		}
		$groups['account'] = array_merge( $groups['account'], array_diff( array_keys( $items ), $known ) );

		$out = array();
		foreach ( $groups as $group => $keys ) {
			$first = true;
			foreach ( $keys as $key ) {
				if ( ! isset( $items[ $key ] ) || isset( $out[ $key ] ) ) {
					continue;
				}
				$out[ $key ] = $items[ $key ];
				if ( $first && 'top' !== $group ) {
					self::$classes[ $key ] = 'mns-am-group mns-am-group--' . $group;
				}
				$first = false;
			}
		}
		foreach ( array_merge( $hidden, $end ) as $key ) {
			if ( isset( $items[ $key ] ) ) {
				$out[ $key ] = $items[ $key ];
			}
		}
		if ( isset( $out[ self::ENDPOINT ] ) && empty( self::$classes[ self::ENDPOINT ] ) ) {
			self::$classes[ self::ENDPOINT ] = 'mns-am-group mns-am-group--end';
		}
		return $out;
	}

	/**
	 * @param string[] $classes  Classes of the menu `li`.
	 * @param string   $endpoint Endpoint key.
	 * @return string[]
	 */
	public static function item_classes( $classes, $endpoint ) {
		if ( ! empty( self::$classes[ $endpoint ] ) ) {
			$classes = array_merge( (array) $classes, explode( ' ', self::$classes[ $endpoint ] ) );
		}
		return $classes;
	}

	/** Whether the last built sidebar keeps this entry out of sight (a role the user does not have). */
	public static function is_hidden( string $endpoint ): bool {
		return 'mns-am-hidden' === ( self::$classes[ $endpoint ] ?? '' );
	}

	/* ---------------------------------------------------------------- Header */

	/**
	 * @param mixed $items     Theme and plugin entries (label/link/icon; label and link are printed as they are).
	 * @param mixed $logged_in Logged in.
	 * @return mixed
	 */
	public static function header( $items, $logged_in ) {
		if ( ! is_array( $items ) || ! $logged_in || ! function_exists( 'wc_get_account_endpoint_url' ) ) {
			return $items;
		}
		$account = (string) get_permalink( (int) get_option( 'woocommerce_myaccount_page_id' ) );
		$custom  = array();
		$wallet  = null;
		$logout  = wc_logout_url( home_url() );

		// Entries that now live inside «حساب من», a panel or «همکاری با مدیار».
		$moved = array_map(
			static function ( string $endpoint ): string {
				return self::path( wc_get_account_endpoint_url( $endpoint ) );
			},
			array( 'orders', 'downloads', 'edit-address', 'wishlist', 'edit-account', 'appointments', 'notifications', 'specialist-dashboard', 'dashboard', self::ENDPOINT )
		);
		$moved[] = self::path( $account );
		$moved[] = self::path( MNS_Patient_Entry::order_url() );
		$moved[] = self::path( self::orders_url() );
		foreach ( self::roles() as $role ) {
			$moved[] = self::path( $role['url'] );
		}

		foreach ( $items as $key => $item ) {
			if ( ! is_array( $item ) || empty( $item['link'] ) ) {
				continue;
			}
			$link = html_entity_decode( (string) $item['link'] );
			if ( in_array( $key, array( 'nursing', 'nurse', 'affiliate' ), true ) ) {
				continue;
			}
			if ( false !== strpos( $link, 'customer-logout' ) || false !== strpos( $link, 'action=logout' ) ) {
				$logout = $link;
			} elseif ( preg_match( '#/(sheyda-)?wallet$#', self::path( $link ) ) ) {
				$wallet = $item;
			} elseif ( ! in_array( self::path( $link ), $moved, true ) ) {
				$custom[ 'mns-custom-' . $key ] = $item;
			}
		}

		$name  = '<span class="mns-am-name">' . esc_html( wp_get_current_user()->display_name ) . '</span>';
		$money = '';
		if ( $wallet && class_exists( 'Wallet_Manager' ) ) {
			$balance = absint( (int) \Wallet_Manager::get_instance()->get_balance( get_current_user_id() ) );
			$money   = '<span class="mns-am-money">کیف پول: ' . esc_html( MNS_Format::digits( number_format( $balance, 0, '.', '٬' ) ) ) . ' تومان</span>';
		}
		$entry = static function ( string $label, string $url, string $icon ): array {
			return array(
				'label' => esc_html( $label ),
				'link'  => esc_url( $url ),
				'icon'  => $icon,
			);
		};

		$out = array(
			'mns-user' => array(
				'label' => $name . $money,
				'link'  => esc_url( $money ? (string) $wallet['link'] : $account ),
				'icon'  => '',
			),
		);
		$out['mns-request']   = $entry( 'درخواست پرستار', MNS_Patient_Entry::order_url(), 'drplus-icon-mns-care' );
		$out['mns-dashboard'] = $entry( 'پیشخوان', $account, 'drplus-icon-element-3' );
		if ( $wallet && ! $money ) {
			$out['mns-wallet'] = $wallet;
		}
		$out['mns-orders'] = $entry( 'سفارش‌های پرستاری', self::orders_url(), 'drplus-icon-document-text' );
		$links             = class_exists( '\\DrPlus\\Utils\\WC' ) ? \DrPlus\Utils\WC::my_account_custom_links() : array();
		if ( isset( $links['appointments'] ) ) {
			$out['mns-appointments'] = $entry( 'نوبت‌های من', wc_get_account_endpoint_url( 'appointments' ), 'drplus-icon-edit' );
		}
		if ( isset( $links['notifications'] ) ) {
			// The theme adds the unread count to the entry whose address ends in /notifications.
			$out['mns-notifications'] = $entry( 'اعلان‌ها', wc_get_account_endpoint_url( 'notifications' ), 'drplus-icon-notification' );
		}
		$out += $custom;
		$out['mns-account'] = $entry( 'حساب من', wc_get_account_endpoint_url( 'edit-account' ), 'drplus-icon-message-edit' );

		$first = true;
		foreach ( self::roles() as $role ) {
			if ( 'none' === $role['state'] ) {
				continue;
			}
			$out[ $first ? 'mns-panel-first' : 'mns-panel-' . $role['key'] ] = $entry( self::panel_label( $role ), $role['url'], $role['icon'] );
			$first = false;
		}
		if ( self::can_request() ) {
			$out['mns-end']    = $entry( 'همکاری با مدیار', wc_get_account_endpoint_url( self::ENDPOINT ), 'drplus-icon-user-add' );
			$out['mns-logout'] = $entry( 'خروج', $logout, 'drplus-icon-logout' );
		} else {
			$out['mns-end account-mns-logout'] = $entry( 'خروج', $logout, 'drplus-icon-logout' );
		}
		return $out;
	}

	/** The path of an address, for comparing entries whatever their query string or trailing slash. */
	private static function path( string $url ): string {
		return untrailingslashit( rawurldecode( (string) wp_parse_url( html_entity_decode( $url ), PHP_URL_PATH ) ) );
	}

	/* ------------------------------------------------------- «همکاری با مدیار» */

	public static function render_page(): void {
		$actions = array(
			'active'  => 'ورود به پنل',
			'pending' => 'مشاهدهٔ وضعیت درخواست',
			'none'    => 'ثبت درخواست',
		);
		?>
		<div class="mns-coop" dir="rtl">
			<h2 class="drplus-myaccount-page-title">همکاری با مدیار</h2>
			<p class="mns-coop__lead">مسیر همکاری خود را انتخاب کنید.</p>
			<ul class="mns-coop__list">
				<?php foreach ( self::roles() as $role ) : ?>
					<li class="mns-coop__item">
						<i class="mns-coop__icon <?php echo esc_attr( $role['icon'] ); ?>" aria-hidden="true"></i>
						<div class="mns-coop__text">
							<h3><?php echo esc_html( $role['title'] ); ?></h3>
							<p><?php echo esc_html( $role['text'] ); ?></p>
						</div>
						<a class="mns-coop__go<?php echo 'none' === $role['state'] ? ' mns-coop__go--new' : ''; ?>" href="<?php echo esc_url( $role['url'] ); ?>"><?php echo esc_html( $actions[ $role['state'] ] ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------- Styles */

	public static function enqueue(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$rel = 'assets/css/account-menu.css';
		wp_enqueue_style( 'mns-account-menu', MNS_PLUGIN_URL . $rel, array(), MNS_VERSION . '.' . (string) @filemtime( MNS_PLUGIN_DIR . $rel ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
