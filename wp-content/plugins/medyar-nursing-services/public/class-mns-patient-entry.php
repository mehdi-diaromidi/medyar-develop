<?php
/**
 * Ways into the patient order flow from the rest of the site:
 *
 * 1. [mns_service_categories] — home-page section listing the service categories in the theme's
 *    "دنبال چه تخصصی هستی" style (same proicon / section-title classes). Each card deep-links to the
 *    order wizard with ?mns_cat=<slug> (whitelisted on the order page).
 * 2. WooCommerce My account menu + header account popover: «درخواست خدمات پرستاری».
 * 3. A call-to-action card at the top of .woocommerce-MyAccount-content (dashboard only); when the
 *    patient already has an open order it turns into a live status card for that order.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Patient_Entry {

	public const MENU_KEY  = 'nursing-request';
	public const STYLE     = 'mns-patient-entry';
	private const CACHE_KEY = 'mns_entry_cats_v1';

	public static function boot(): void {
		add_shortcode( 'mns_service_categories', array( __CLASS__, 'shortcode_categories' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu_item' ), 15 );
		add_filter( 'woocommerce_get_endpoint_url', array( __CLASS__, 'menu_url' ), 10, 2 );
		add_filter( 'drplus/account_menu_items', array( __CLASS__, 'header_item' ), 15, 2 );
		add_action( 'woocommerce_account_content', array( __CLASS__, 'account_cta' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
	}

	/* ------------------------------------------------------------------ URLs */

	/**
	 * Order wizard URL; with a category slug the wizard opens with that category already chosen.
	 */
	public static function order_url( string $cat = '' ): string {
		$url = MNS_Pages::panel_url( 'patient', 'new-order' );
		return '' !== $cat ? add_query_arg( 'mns_cat', rawurlencode( sanitize_key( $cat ) ), $url ) : $url;
	}

	/* ------------------------------------------------------------ Categories */

	/**
	 * Active categories (slug, label, count), cached 10 minutes so the home page adds no query per visit.
	 *
	 * @return array<int,array{slug:string,label:string,count:int}>
	 */
	public static function categories(): array {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$out = array();
		try {
			if ( class_exists( 'MNS_Services', true ) && class_exists( 'MNS_Migrations', true ) && MNS_Migrations::tables_ready() ) {
				foreach ( MNS_Services::categories() as $cat ) {
					$slug = (string) ( $cat['slug'] ?? '' );
					$n    = count( (array) ( $cat['services'] ?? array() ) );
					if ( '' === $slug || $n < 1 ) {
						continue;
					}
					$out[] = array(
						'slug'  => $slug,
						'label' => (string) ( $cat['label'] ?? $slug ),
						'count' => $n,
					);
				}
			}
		} catch ( \Throwable $e ) {
			$out = array();
		}
		set_transient( self::CACHE_KEY, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Line icons drawn for the home page (48px grid, 1.5 stroke) to sit next to the theme's own line icons.
	 */
	public static function icon( string $slug, string $class = '' ): string {
		$paths = array(
			// IV bag with drip chamber and line.
			'inj_serum'   => '<path d="M24 3.5v4.5"/><rect x="15" y="8" width="18" height="21" rx="5"/><path d="M24 13.5c2 2.4 3.2 3.9 3.2 5.4a3.2 3.2 0 0 1-6.4 0c0-1.5 1.2-3 3.2-5.4z"/><path d="M24 29v4"/><rect x="21.5" y="33" width="5" height="5.5" rx="1.5"/><path d="M24 38.5V41a3.5 3.5 0 0 0 3.5 3.5H39"/>',
			// Adhesive bandage across a small wound mark.
			'wound'       => '<g transform="rotate(-45 24 24)"><rect x="4" y="16.5" width="40" height="15" rx="7.5"/><path d="M17.5 16.5v15M30.5 16.5v15"/><path d="M21 21.5h.01M27 21.5h.01M24 24h.01M21 26.5h.01M27 26.5h.01"/></g>',
			// Drainage bag with tube.
			'catheter'    => '<path d="M24 15V9.5a4.5 4.5 0 0 0-4.5-4.5H12"/><path d="M13 15h22v19a8 8 0 0 1-8 8h-6a8 8 0 0 1-8-8z"/><path d="M18 24h12M18 29.5h8"/><path d="M24 42v3"/>',
			// Feeding tube loop with two ports.
			'tube_stoma'  => '<circle cx="9.5" cy="10" r="3.5"/><path d="M13 10h17a7 7 0 0 1 0 14H18a7 7 0 0 0 0 14h16.5"/><circle cx="38" cy="38" r="3.5"/>',
			// Stethoscope.
			'vitals'      => '<path d="M11 5.5v10a8 8 0 0 0 16 0v-10"/><path d="M8 5.5h6M24 5.5h6"/><path d="M19 23.5v6.5a8.5 8.5 0 0 0 17 0v-3.5"/><circle cx="36" cy="22.5" r="4"/>',
			// Home with a heart: care after discharge.
			'post_dis'    => '<path d="M5.5 22 24 6.5 42.5 22"/><path d="M10.5 18v21.5a2.5 2.5 0 0 0 2.5 2.5h22a2.5 2.5 0 0 0 2.5-2.5V18"/><path d="M24 36.5s-7-4.2-7-9a3.9 3.9 0 0 1 7-2.4 3.9 3.9 0 0 1 7 2.4c0 4.8-7 9-7 9z"/>',
			// Stopwatch: hourly / shift care.
			'hourly'      => '<circle cx="24" cy="27" r="16"/><path d="M24 17.5V27l6 4"/><path d="M19 4h10M24 4v7"/><path d="m36.5 13.5 3-3"/>',
			// Lungs with trachea.
			'respiratory' => '<path d="M24 5v14M24 19l-4 3M24 19l4 3"/><path d="M20 16.5c-3-2.8-7-1.2-9 4-2.4 6-3 13.5-2 16.6.8 2.4 3.4 3 5.8 2l4.3-2c1.4-.8 1.9-2 1.9-3.4V21"/><path d="M28 16.5c3-2.8 7-1.2 9 4 2.4 6 3 13.5 2 16.6-.8 2.4-3.4 3-5.8 2l-4.3-2c-1.4-.8-1.9-2-1.9-3.4V21"/>',
			// Open book: family education.
			'education'   => '<path d="M4 9h12a8 8 0 0 1 8 8v24a5 5 0 0 0-5-5H4z"/><path d="M44 9H32a8 8 0 0 0-8 8v24a5 5 0 0 1 5-5h15z"/><path d="M9 17h7M9 23h7M32 17h7M32 23h7"/>',
			// Clipboard with a tick: a request being filled in.
			'request'     => '<rect x="10" y="7" width="28" height="35" rx="4"/><path d="M18 7V5.5A2.5 2.5 0 0 1 20.5 3h7A2.5 2.5 0 0 1 30 5.5V7"/><path d="M17 20h14M17 27h9"/><path d="m18 34 3 3 6-6"/>',
			// Medical bag: everything else.
			'other'       => '<rect x="5" y="14" width="38" height="26" rx="4"/><path d="M17 14v-4a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v4"/><path d="M24 21v12M18 27h12"/>',
		);
		$d = $paths[ $slug ] ?? $paths['other'];
		return '<svg class="' . esc_attr( trim( 'mns-entry-ico ' . $class ) ) . '" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $d . '</svg>';
	}

	private static function fa( $n ): string {
		return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $n ) : (string) $n;
	}

	/* ------------------------------------------------------------- Shortcode */

	/**
	 * [mns_service_categories title="…" button="…" frame="1" limit="10"]
	 *
	 * @param array<string,string>|string $atts Attributes.
	 */
	public static function shortcode_categories( $atts ): string {
		$atts = shortcode_atts(
			array(
				'title'  => 'خدمات پرستاری در منزل',
				'button' => 'ثبت درخواست پرستار',
				'frame'  => '1',
				'limit'  => '10',
			),
			is_array( $atts ) ? $atts : array(),
			'mns_service_categories'
		);
		$cats = array_slice( self::categories(), 0, max( 1, (int) $atts['limit'] ) );
		if ( ! $cats ) {
			return '';
		}
		wp_enqueue_style( self::STYLE );
		$all = self::order_url();

		ob_start();
		?>
		<section class="mns-home-cats<?php echo '1' === (string) $atts['frame'] ? ' mns-home-cats--framed' : ''; ?>" dir="rtl" aria-labelledby="mns-home-cats-title">
			<div class="mns-home-cats__head">
				<div class="section-title-wrap">
					<div class="section-title">
						<h2 class="section-title-inner" id="mns-home-cats-title">
							<span class="drplus-simple-icon-wrap icon-has-bg section-title-icon-wrap mns-home-cats__title-ico" aria-hidden="true">
								<?php echo self::icon( 'vitals', 'mns-home-cats__title-svg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</span>
							<a href="<?php echo esc_url( $all ); ?>" class="section-title-title"><?php echo esc_html( (string) $atts['title'] ); ?></a>
						</h2>
					</div>
				</div>
				<a href="<?php echo esc_url( $all ); ?>" class="button rounded button-action small mns-home-cats__more">
					<span class="button-text"><?php echo esc_html( (string) $atts['button'] ); ?></span>
					<i class="drplusicon- drplus-icon-arrow-square-left button-icon" aria-hidden="true"></i>
				</a>
			</div>
			<div class="mns-home-cats__grid">
				<?php foreach ( $cats as $cat ) : ?>
					<a href="<?php echo esc_url( self::order_url( $cat['slug'] ) ); ?>" class="proicon proicon-icon-center proicon-hover-bordered proicon-style-1 mns-home-cat">
						<div class="proicon-img-wrap"><?php echo self::icon( $cat['slug'], 'proicon-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
						<div class="proicon-texts">
							<h4 class="proicon-title"><?php echo esc_html( $cat['label'] ); ?></h4>
						</div>
						<i class="proicon-btn drplus-icon-arrow-square-left" aria-hidden="true"></i>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/* --------------------------------------------------- My account entries */

	public static function menu_label(): string {
		return 'درخواست خدمات پرستاری';
	}

	/**
	 * Right after «پیشخوان»: the most useful action of the panel.
	 *
	 * @param array<string,string> $items Items.
	 * @return array<string,string>
	 */
	public static function menu_item( $items ) {
		if ( ! is_array( $items ) || ! is_user_logged_in() ) {
			return $items;
		}
		unset( $items[ self::MENU_KEY ] );
		$out   = array();
		$added = false;
		foreach ( $items as $key => $label ) {
			$out[ $key ] = $label;
			if ( ! $added && 'dashboard' === $key ) {
				$out[ self::MENU_KEY ] = self::menu_label();
				$added                 = true;
			}
		}
		if ( ! $added ) {
			$out = array( self::MENU_KEY => self::menu_label() ) + $out;
		}
		return $out;
	}

	/**
	 * @param string $url      URL.
	 * @param string $endpoint Endpoint key.
	 */
	public static function menu_url( $url, $endpoint ) {
		return self::MENU_KEY === $endpoint ? self::order_url() : $url;
	}

	/**
	 * Theme header account popover (same filter the nurse entry uses).
	 *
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
			'link'  => esc_url( self::order_url() ),
			'icon'  => 'drplus-icon-mns-care',
		);
		return array( 'nursing' => $entry ) + $items;
	}

	public static function enqueue(): void {
		$rel = 'assets/css/patient-entry.css';
		$ver = MNS_VERSION . '.' . (string) @filemtime( MNS_PLUGIN_DIR . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_register_style( self::STYLE, MNS_PLUGIN_URL . $rel, array(), $ver );
		$account = function_exists( 'is_account_page' ) && is_account_page();
		if ( $account || is_front_page() ) {
			wp_enqueue_style( self::STYLE );
		}
		if ( is_user_logged_in() ) {
			// Menu / popover icon: the same line drawing as the «مراقبت پس از ترخیص» card (home + heart).
			$svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" fill="none" stroke="#000" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5.5 22 24 6.5 42.5 22"/><path d="M10.5 18v21.5a2.5 2.5 0 0 0 2.5 2.5h22a2.5 2.5 0 0 0 2.5-2.5V18"/><path d="M24 36.5s-7-4.2-7-9a3.9 3.9 0 0 1 7-2.4 3.9 3.9 0 0 1 7 2.4c0 4.8-7 9-7 9z"/></svg>';
			$mask = 'url("data:image/svg+xml;base64,' . base64_encode( $svg ) . '")'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			$sel  = '.drplus-icon-mns-care::before,.woocommerce-MyAccount-navigation-link--' . self::MENU_KEY . ' a > i:first-child::before';
			$css  = $sel . '{content:"";display:block;width:1em;height:1em;background:currentColor;-webkit-mask:' . $mask . ' center/contain no-repeat;mask:' . $mask . ' center/contain no-repeat}';
			wp_register_style( 'mns-care-icon', false, array(), MNS_VERSION );
			wp_enqueue_style( 'mns-care-icon' );
			wp_add_inline_style( 'mns-care-icon', $css );
		}
	}

	/* ----------------------------------------------------------- Account CTA */

	/**
	 * Patient's next open order (one indexed query on the dashboard only).
	 *
	 * @return array<string,mixed>|null
	 */
	private static function open_order( int $uid ): ?array {
		if ( $uid <= 0 || ! class_exists( 'MNS_DB', true ) || ! MNS_DB::table( 'orders' ) ) {
			return null;
		}
		global $wpdb;
		$t   = MNS_DB::table( 'orders' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, code, status, service_date, slot_id, nurse_user_id, service_id, patient_id FROM {$t} WHERE account_user_id = %d AND status IN ('submitted','assigned','in_progress') ORDER BY service_date ASC, id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * «A visit is on its way»: which service, where it stands and what happens next, when, for whom and by whom.
	 *
	 * @param array<string,mixed> $order Open order row.
	 */
	private static function live_order( array $order, int $uid ): void {
		global $wpdb;
		$id     = (int) $order['id'];
		$status = (string) $order['status'];
		$next   = array(
			'submitted'   => 'در حال تعیین پرستار هستیم؛ به‌محض تعیین، خبرتان می‌کنیم.',
			'assigned'    => 'پرستار تعیین شد و در زمان مقرر به نشانی شما می‌آید.',
			'in_progress' => 'پرستار در حال انجام خدمت است. پس از پایان، فاکتور صادر می‌شود.',
		);
		$steps   = array( 'ثبت سفارش', 'تعیین پرستار', 'انجام خدمت', 'پرداخت' );
		$current = array( 'submitted' => 1, 'assigned' => 2, 'in_progress' => 2 )[ $status ] ?? 1;

		$service = MNS_Services::get( (int) $order['service_id'] );
		$title   = MNS_Order_Items::title_for( $id, $service ? (string) $service['name'] : 'خدمت پرستاری' );

		$date = (string) $order['service_date'];
		$day  = MNS_Format::jdate( $date . ' 12:00:00', false );
		$tz   = new DateTimeZone( MNS_Time::TZ );
		$near = array(
			MNS_Time::today_tehran() => 'امروز',
			( new DateTimeImmutable( MNS_Time::today_tehran(), $tz ) )->modify( '+1 day' )->format( 'Y-m-d' ) => 'فردا',
		);
		$when = ( isset( $near[ $date ] ) ? $near[ $date ] . '، ' : '' ) . $day;
		$hour = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::slot_label( (string) $order['slot_id'] ) : '';

		$patient = (string) $wpdb->get_var(
			$wpdb->prepare( 'SELECT name FROM ' . MNS_DB::table( 'patients' ) . ' WHERE id = %d AND owner_user_id = %d', (int) $order['patient_id'], $uid ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		$nurse = '';
		if ( (int) $order['nurse_user_id'] > 0 ) {
			$user  = get_userdata( (int) $order['nurse_user_id'] );
			$nurse = $user ? (string) $user->display_name : '';
		}
		$others = max(
			0,
			(int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . MNS_DB::table( 'orders' ) . " WHERE account_user_id = %d AND status IN ('submitted','assigned','in_progress')", $uid ) // phpcs:ignore WordPress.DB.PreparedSQL
			) - 1
		);
		$facts = array_filter(
			array(
				'زمان مراجعه' => $when . ( '' !== $hour && '—' !== $hour ? '، ساعت ' . $hour : '' ),
				'برای'        => $patient,
				'پرستار'      => $nurse,
			),
			'strlen'
		);
		$track = add_query_arg( 'mns_order', rawurlencode( (string) $order['code'] ), MNS_Pages::panel_url( 'patient', 'order-view' ) );
		?>
		<p class="mns-entry-cta__eyebrow"><span class="mns-entry-cta__dot"></span><?php echo esc_html( 'سفارش در جریان شما · کد پیگیری ' . self::fa( $order['code'] ) ); ?></p>
		<h2 class="mns-entry-cta__title" id="mns-entry-cta-title"><?php echo esc_html( $title ); ?></h2>
		<p class="mns-entry-cta__lead"><?php echo esc_html( $next[ $status ] ?? 'سفارش شما در جریان است.' ); ?></p>
		<ol class="mns-entry-cta__steps" aria-label="مراحل سفارش">
			<?php foreach ( $steps as $i => $label ) : ?>
				<li class="<?php echo $i < $current ? 'is-done' : ( $i === $current ? 'is-now' : '' ); ?>"<?php echo $i === $current ? ' aria-current="step"' : ''; ?>>
					<span class="mns-entry-cta__mark" aria-hidden="true"><?php echo $i < $current ? '' : esc_html( self::fa( $i + 1 ) ); ?></span>
					<span><?php echo esc_html( $label ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>
		<dl class="mns-entry-cta__facts">
			<?php foreach ( $facts as $label => $value ) : ?>
				<div>
					<dt><?php echo esc_html( $label ); ?></dt>
					<dd><?php echo esc_html( $value ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
		<div class="mns-entry-cta__actions">
			<a class="mns-entry-cta__btn" href="<?php echo esc_url( $track ); ?>">پیگیری همین سفارش</a>
			<a class="mns-entry-cta__link" href="<?php echo esc_url( self::order_url() ); ?>">ثبت درخواست تازه</a>
			<?php if ( $others > 0 ) : ?>
				<a class="mns-entry-cta__link" href="<?php echo esc_url( MNS_Pages::panel_url( 'patient', 'orders' ) ); ?>"><?php echo esc_html( self::fa( $others ) . ' سفارش باز دیگر' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function account_cta(): void {
		// Only the WooCommerce My Account dashboard (empty endpoint / "dashboard") — not orders, wallet, etc.
		if ( ! is_user_logged_in() ) {
			return;
		}
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		$endpoint = ( function_exists( 'WC' ) && WC()->query ) ? (string) WC()->query->get_current_endpoint() : '';
		if ( '' !== $endpoint && 'dashboard' !== $endpoint ) {
			return;
		}
		wp_enqueue_style( self::STYLE );
		$uid    = get_current_user_id();
		$order  = null;
		try {
			$order = self::open_order( $uid );
		} catch ( \Throwable $e ) {
			$order = null;
		}
		$cats   = array_slice( self::categories(), 0, 4 );
		$avatar = class_exists( 'MNS_Nurse_Avatar', true ) ? MNS_Nurse_Avatar::default_url( 'female' ) : MNS_PLUGIN_URL . 'assets/img/nurse-avatar-female.svg';
		$orders = MNS_Pages::panel_url( 'patient', 'orders' );
		$floats = array( 'inj_serum', 'wound', 'vitals' );
		if ( $order ) {
			$service = class_exists( 'MNS_Services', true ) ? MNS_Services::get( (int) $order['service_id'] ) : null;
			$floats  = $service ? array( (string) $service['category'] ) : array( 'request' );
			if ( (int) $order['nurse_user_id'] > 0 && class_exists( 'MNS_Nurse_Avatar', true ) ) {
				$avatar = MNS_Nurse_Avatar::for_user( (int) $order['nurse_user_id'] );
			}
		}
		?>
		<section class="mns-entry-cta<?php echo $order ? ' mns-entry-cta--live' : ''; ?>" dir="rtl" aria-labelledby="mns-entry-cta-title">
			<div class="mns-entry-cta__art" aria-hidden="true">
				<img class="mns-entry-cta__avatar" src="<?php echo esc_url( $avatar ); ?>" alt="" width="96" height="96" loading="lazy" decoding="async" />
				<?php foreach ( $floats as $i => $f ) : ?>
					<span class="mns-entry-cta__float mns-entry-cta__float--<?php echo (int) $i + 1; ?>"><?php echo self::icon( $f ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php endforeach; ?>
				<?php if ( ! $order ) : ?><span class="mns-entry-cta__pulse"></span><?php endif; ?>
			</div>
			<div class="mns-entry-cta__body">
				<?php if ( $order ) : ?>
					<?php self::live_order( $order, $uid ); ?>
				<?php else : ?>
					<p class="mns-entry-cta__eyebrow">خدمات پرستاری در منزل مدیار</p>
					<h2 class="mns-entry-cta__title" id="mns-entry-cta-title">پرستار، همین امروز در خانه‌ی شما</h2>
					<p class="mns-entry-cta__lead">تزریق، سرم، پانسمان و مراقبت در منزل؛ با پرستار تأییدشده، در بازه‌ی زمانی که خودتان انتخاب می‌کنید.</p>
					<?php if ( $cats ) : ?>
						<p class="mns-entry-cta__ask">چه خدمتی لازم دارید؟</p>
						<div class="mns-entry-cta__chips">
							<?php foreach ( $cats as $cat ) : ?>
								<a class="mns-entry-cta__chip" href="<?php echo esc_url( self::order_url( $cat['slug'] ) ); ?>"><?php echo self::icon( $cat['slug'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $cat['label'] ); ?></span></a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					<div class="mns-entry-cta__actions">
						<a class="mns-entry-cta__btn" href="<?php echo esc_url( self::order_url() ); ?>">درخواست پرستار</a>
						<a class="mns-entry-cta__link" href="<?php echo esc_url( $orders ); ?>">سفارش‌های من</a>
					</div>
					<ul class="mns-entry-cta__trust">
						<li>پرستار تأییدشده</li>
						<li>دیدن بازه‌ی قیمت پیش از ثبت</li>
						<li>پیگیری آنلاین سفارش</li>
					</ul>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}
}
