<?php
/**
 * Landing page «خدمات پرستاری در منزل» — a live page built from the catalogue (services, prices), written to answer
 * what someone searching «پرستار در منزل» asks, in that order. Requests are taken from all over Iran.
 *
 * - Shortcode [mns_care_landing] (usable anywhere).
 * - On the existing page (slug «home-nursing-services») the page content is replaced automatically; the theme's own
 *   title box is switched off there so the page has one H1. ?mns_classic=1 shows the old Elementor content.
 * - The former Persian address redirects (301) to the new one.
 * - Pictures are optional: a file dropped into assets/img/landing/ (see LANDING-IMAGES-PROMPT.txt) appears in its
 *   place; without it the layout closes up.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Care_Landing {

	public const PAGE_SLUG = 'home-nursing-services';
	/** The page's address before it got an English one. */
	public const OLD_SLUG  = 'خدمات-پرستاری-در-منزل';
	public const STYLE     = 'mns-care-landing';

	private const SEO_TITLE = 'پرستار در منزل | خدمات پرستاری در منزل با قیمت شفاف | مدیار';
	private const SEO_DESC  = 'پرستار در منزل مدیار برای تزریق و سرم، پانسمان، سوند و مراقبت از سالمند. قیمت را پیش از ثبت ببینید، زمان و جنسیت پرستار را انتخاب کنید و پس از خدمت پرداخت کنید.';

	/** Dispatch line (phone requests are handled by the dispatch team) and when it answers. */
	private const DISPATCH_PHONE = '09195914889';
	private const DISPATCH_HOURS = '۹ تا ۲۱';

	/** Gravity Forms lead form kept as the «call me back» option. */
	private const CALLBACK_FORM_ID = 6;

	/** Services shown in the price table, in this order, when the catalogue has them. */
	private const PRICE_ROWS = array( 'im_injection', 'iv_infusion', 'iv_cannula', 'wound_surg_dress', 'wound_pressure', 'foley_manage', 'bp_check', 'nebulizer', 'hourly_elder' );

	public static function boot(): void {
		add_shortcode( 'mns_care_landing', array( __CLASS__, 'render' ) );
		add_filter( 'the_content', array( __CLASS__, 'replace_page_content' ), 999 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 31 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'get_post_metadata', array( __CLASS__, 'theme_page_options' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_address' ), 1 );
		add_filter( 'rank_math/frontend/title', array( __CLASS__, 'seo_title' ), 99 );
		add_filter( 'rank_math/frontend/description', array( __CLASS__, 'seo_description' ), 99 );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'seo_title' ), 99 );
		add_action( 'wp_head', array( __CLASS__, 'structured_data' ), 30 );
	}

	/** WordPress does not redirect renamed pages by itself, so old links and search results are sent on here. */
	public static function redirect_old_address(): void {
		if ( ! is_404() || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri  = wp_unslash( (string) $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared.
		$path = trim( rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) ), '/' );
		$base = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
			$path = substr( $path, strlen( $base ) + 1 );
		}
		if ( self::OLD_SLUG !== $path ) {
			return;
		}
		$page = get_page_by_path( self::PAGE_SLUG );
		if ( ! $page instanceof WP_Post || 'publish' !== $page->post_status ) {
			return;
		}
		$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		wp_safe_redirect( get_permalink( $page ) . ( '' !== $query ? '?' . $query : '' ), 301 );
		exit;
	}

	/**
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( is_array( $classes ) && self::active() ) {
			$classes[] = 'mns-lp-page';
		}
		return $classes;
	}

	/**
	 * The theme reads its page switches from post meta: here without its title box (our H1 replaces it), content
	 * card and sidebar.
	 *
	 * @param mixed  $value     Short-circuit value.
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Key.
	 * @return mixed
	 */
	public static function theme_page_options( $value, $object_id, $meta_key ) {
		if ( ! in_array( $meta_key, array( '_show_title', '_use_content_style', '_show_sidebar' ), true )
			|| is_admin() || ! empty( $_GET['mns_classic'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return $value;
		}
		return self::is_landing_post( get_post( (int) $object_id ) ) ? array( '0' ) : $value;
	}

	private static function is_landing_post( $post ): bool {
		// The old slug still counts, so a site that has not renamed the page yet keeps its landing page.
		return $post instanceof WP_Post && 'page' === $post->post_type
			&& in_array( rawurldecode( (string) $post->post_name ), array( self::PAGE_SLUG, self::OLD_SLUG ), true );
	}

	/** The landing page itself is being shown. */
	private static function active(): bool {
		return is_page() && empty( $_GET['mns_classic'] ) && self::is_landing_post( get_queried_object() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public static function enqueue(): void {
		if ( self::active() ) {
			self::style();
		}
	}

	private static function style(): void {
		$js = 'assets/js/care-landing.js';
		wp_enqueue_script( self::STYLE, MNS_PLUGIN_URL . $js, array(), MNS_VERSION . '.' . (string) @filemtime( MNS_PLUGIN_DIR . $js ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$rel = 'assets/css/care-landing.css';
		wp_enqueue_style( self::STYLE, MNS_PLUGIN_URL . $rel, array(), MNS_VERSION . '.' . (string) @filemtime( MNS_PLUGIN_DIR . $rel ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * @param string $title Title.
	 * @return string
	 */
	public static function seo_title( $title ) {
		return self::active() ? (string) apply_filters( 'mns_care_landing_title', self::SEO_TITLE ) : $title;
	}

	/**
	 * @param string $text Description.
	 * @return string
	 */
	public static function seo_description( $text ) {
		return self::active() ? (string) apply_filters( 'mns_care_landing_description', self::SEO_DESC ) : $text;
	}

	/**
	 * @param string $content Content (Elementor output on this page).
	 */
	public static function replace_page_content( $content ) {
		if ( ! in_the_loop() || ! is_main_query() || ! self::active() ) {
			return $content;
		}
		if ( is_string( $content ) && false !== strpos( $content, 'class="mns-lp"' ) ) {
			return $content;
		}
		return self::render();
	}

	/* ------------------------------------------------------------------ data */

	private static function fa( $s ): string {
		return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $s ) : (string) $s;
	}

	private static function money( int $n ): string {
		return self::fa( number_format( $n, 0, '.', '٬' ) );
	}

	private static function phone(): string {
		return (string) preg_replace( '/\D+/', '', (string) apply_filters( 'mns_care_landing_phone', self::DISPATCH_PHONE ) );
	}

	private static function phone_display(): string {
		$d = self::phone();
		if ( 11 === strlen( $d ) && 0 === strpos( $d, '021' ) ) {
			$d = substr( $d, 0, 3 ) . ' ' . substr( $d, 3, 4 ) . ' ' . substr( $d, 7 ); // Tehran landline.
		} elseif ( 11 === strlen( $d ) ) {
			$d = substr( $d, 0, 4 ) . ' ' . substr( $d, 4, 3 ) . ' ' . substr( $d, 7 );
		}
		return self::fa( $d );
	}

	/**
	 * Active services grouped by category, with the lowest price of each group.
	 *
	 * @return array{cats:array<string,array<string,mixed>>,by:array<string,array<string,mixed>>}
	 */
	private static function catalogue(): array {
		$cats = array();
		$by   = array();
		try {
			$services = class_exists( 'MNS_Services', true ) ? MNS_Services::list_active() : array();
		} catch ( \Throwable $e ) {
			$services = array();
		}
		foreach ( $services as $s ) {
			$slug = (string) ( $s['category'] ?? '' );
			$slug = '' !== $slug ? $slug : 'other';
			if ( ! isset( $cats[ $slug ] ) ) {
				$cats[ $slug ] = array( 'label' => (string) ( $s['category_label'] ?? $slug ), 'names' => array(), 'min' => 0 );
			}
			$cats[ $slug ]['names'][] = (string) $s['name'];
			$from                     = (int) ( $s['price_from'] ?? 0 );
			if ( $from > 0 && ( ! $cats[ $slug ]['min'] || $from < $cats[ $slug ]['min'] ) ) {
				$cats[ $slug ]['min'] = $from;
			}
			$by[ (string) ( $s['slug'] ?? '' ) ] = $s;
		}
		return array( 'cats' => $cats, 'by' => $by );
	}

	/** The map of Iran (inline, so the page font and styles apply), or '' when the drawing is missing. */
	private static function map(): string {
		$file = MNS_PLUGIN_DIR . 'assets/img/landing/iran-map.svg';
		return is_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/** @return string[] Province names. */
	private static function provinces(): array {
		$out = array();
		try {
			foreach ( (array) MNS_Locations::provinces() as $p ) {
				if ( ! empty( $p['name'] ) ) {
					$out[] = (string) $p['name'];
				}
			}
		} catch ( \Throwable $e ) {
			$out = array();
		}
		usort( $out, static function ( string $x, string $y ): int { return strcmp( self::alphabet_key( $x ), self::alphabet_key( $y ) ); } );
		return $out;
	}

	/** A sort key in Persian alphabetical order (byte order puts پ چ ژ گ ک ی in the wrong places). */
	private static function alphabet_key( string $name ): string {
		static $map = null;
		if ( null === $map ) {
			$map = array();
			foreach ( preg_split( '//u', 'آابپتثجچحخدذرزژسشصضطظعغفقکگلمنوهی', -1, PREG_SPLIT_NO_EMPTY ) as $i => $letter ) {
				$map[ $letter ] = chr( 65 + $i );
			}
		}
		return strtr( $name, $map );
	}

	/** An optional picture from assets/img/landing/, or '' when it has not been added. */
	private static function picture( string $name, int $w, int $h, string $alt, bool $first = false ): string {
		$rel = 'assets/img/landing/' . $name . '.webp';
		if ( ! is_file( MNS_PLUGIN_DIR . $rel ) ) {
			return '';
		}
		return sprintf(
			'<img class="mns-lp-img" src="%1$s" width="%2$d" height="%3$d" alt="%4$s" decoding="async" %5$s />',
			esc_url( MNS_PLUGIN_URL . $rel . '?v=' . (int) filemtime( MNS_PLUGIN_DIR . $rel ) ),
			$w,
			$h,
			esc_attr( $alt ),
			$first ? 'fetchpriority="high"' : 'loading="lazy"'
		);
	}

	/**
	 * Questions and answers (the page and the structured data use the same list).
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	private static function faq(): array {
		return array(
			array( 'هزینه‌ی پرستار در منزل چقدر است؟', 'هزینه به نوع خدمت بستگی دارد. محدوده‌ی قیمت هر خدمت را پیش از ثبت درخواست می‌بینید و مبلغ نهایی، همراه با اقلام مصرفی و خدمات اضافه، پس از انجام کار در فاکتور ثبت می‌شود.' ),
			array( 'خدمات پرستاری در منزل در کدام شهرها ارائه می‌شود؟', 'از سراسر ایران می‌توانید درخواست ثبت کنید. هنگام ثبت، موجود بودن پرستار برای نشانی و زمان انتخابی شما بررسی می‌شود.' ),
			array( 'چطور درخواست پرستار در منزل ثبت کنم؟', 'خدمت را در همین صفحه انتخاب کنید، سپس بیمار، نشانی، روز و ساعت را مشخص کنید. برای ثبت تلفنی نیز می‌توانید هر روز از ساعت ' . self::DISPATCH_HOURS . ' با ما تماس بگیرید.' ),
			array( 'برای تزریق و وصل سرم در منزل نسخه لازم است؟', 'بله. تزریق دارو و وصل سرم فقط با دستور پزشک انجام می‌شود. تصویر نسخه را هنگام ثبت درخواست بارگذاری کنید.' ),
			array( 'می‌توانم پرستار خانم یا آقا انتخاب کنم؟', 'بله. هنگام ثبت درخواست جنسیت پرستار را انتخاب می‌کنید و پرستاری با همان جنسیت اعزام می‌شود.' ),
			array( 'پرستار چه زمانی مراجعه می‌کند؟', 'روز و بازه‌ی زمانی را خودتان انتخاب می‌کنید و پیش از ثبت، موجود بودن پرستار بررسی می‌شود. در موارد فوری با ما تماس بگیرید.' ),
			array( 'برای مراقبت چندروزه یا تکرارشونده چه کنم؟', 'در آخرین مرحله‌ی ثبت درخواست، گزینه‌ی «این خدمت تکرار شود» را فعال کنید و فاصله و تعداد نوبت‌ها را مشخص کنید. برنامه‌ی شما در بخش «خدمات دوره‌ای» قابل مشاهده و توقف است.' ),
			array( 'هزینه را چگونه پرداخت کنم؟', 'پیش‌پرداختی لازم نیست. پس از انجام خدمت فاکتور صادر می‌شود و می‌توانید آن را اینترنتی یا از کیف پول پرداخت کنید.' ),
			array( 'امکان لغو یا تغییر زمان وجود دارد؟', 'تا پیش از شروع خدمت می‌توانید درخواست را از پنل خود لغو کنید. برای تغییر زمان با پشتیبانی هماهنگ شوید.' ),
		);
	}

	public static function structured_data(): void {
		if ( ! self::active() ) {
			return;
		}
		$data  = self::catalogue();
		$low   = 0;
		$high  = 0;
		$count = 0;
		foreach ( $data['by'] as $s ) {
			$from = (int) ( $s['price_from'] ?? 0 );
			if ( $from <= 0 ) {
				continue;
			}
			++$count;
			$low  = $low ? min( $low, $from ) : $from;
			$high = max( $high, (int) ( $s['price_to'] ?? $from ) );
		}
		$url      = (string) get_permalink();
		$provider = array(
			'@type'     => 'Organization',
			'name'      => (string) get_bloginfo( 'name' ),
			'url'       => home_url( '/' ),
			'telephone' => '+98' . ltrim( self::phone(), '0' ),
		);
		$service  = array(
			'@type'       => 'Service',
			'@id'         => $url . '#service',
			'name'        => 'خدمات پرستاری در منزل',
			'alternateName' => 'پرستار در منزل',
			'serviceType' => 'پرستاری در منزل',
			'description' => self::SEO_DESC,
			'url'         => $url,
			'provider'    => $provider,
		);
		$service['areaServed'] = array( '@type' => 'Country', 'name' => 'ایران' );
		if ( $count ) {
			// Stored prices are in tomans; the currency code of the rial is the only standard one.
			$service['offers'] = array(
				'@type'         => 'AggregateOffer',
				'priceCurrency' => 'IRR',
				'lowPrice'      => $low * 10,
				'highPrice'     => $high * 10,
				'offerCount'    => $count,
			);
		}
		$questions = array();
		foreach ( self::faq() as $q ) {
			$questions[] = array(
				'@type'          => 'Question',
				'name'           => $q[0],
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $q[1] ),
			);
		}
		$graph = array(
			'@context' => 'https://schema.org',
			'@graph'   => array( $service, array( '@type' => 'FAQPage', '@id' => $url . '#faq', 'mainEntity' => $questions ) ),
		);
		echo "\n" . '<script type="application/ld+json">' . wp_json_encode( $graph, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n";
	}

	/* ------------------------------------------------------------------ the page */

	/** @param string $path SVG path markup. */
	private static function line_icon( string $path ): string {
		return '<svg class="mns-lp-ln" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
	}

	/**
	 * @param array<string,string>|string $atts Unused.
	 */
	public static function render( $atts = array() ): string {
		self::style();
		$data  = self::catalogue();
		$cats  = $data['cats'];
		$order = MNS_Patient_Entry::order_url();
		$tel   = 'tel:' . self::phone();
		$shown = self::phone_display();
		$map   = self::map();
		$check = self::line_icon( '<path d="M20 6 9 17l-5-5"/>' );
		$call  = self::line_icon( '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>' );
		$arrow = self::line_icon( '<path d="M19 12H5M11 18l-6-6 6-6"/>' );
		$icon  = static function ( string $slug ): string {
			return MNS_Patient_Entry::icon( $slug, 'mns-lp-ico' );
		};
		$to    = static function ( string $slug ) use ( $cats, $order ): string {
			return isset( $cats[ $slug ] ) ? MNS_Patient_Entry::order_url( $slug ) : $order;
		};

		$short = array(
			'inj_serum'   => 'تزریق عضلانی و وریدی، وصل سرم و رگ‌گیری با دستور پزشک',
			'wound'       => 'مراقبت اصولی از زخم جراحی، زخم بستر و زخم دیابتی',
			'catheter'    => 'وصل، تعویض و مراقبت از سوند ادراری',
			'tube_stoma'  => 'رسیدگی به لوله‌ی تغذیه و استوما و آموزش مراقبت از آن',
			'vitals'      => 'کنترل فشار خون، قند، اکسیژن خون و علائم حیاتی',
			'post_dis'    => 'ادامه‌ی درمان در خانه و رسیدگی به محل جراحی',
			'hourly'      => 'همراهی و مراقبت از سالمند و بیمار، ساعتی یا شیفتی',
			'respiratory' => 'اکسیژن‌درمانی، نبولایزر و ساکشن ترشحات',
			'education'   => 'آموزش مراقبت درست به بیمار و اعضای خانواده',
			'other'       => 'ارزیابی اولیه و درخواست خارج از فهرست',
		);
		$quick = array(
			'inj_serum' => 'تزریق و سرم',
			'wound'     => 'پانسمان',
			'catheter'  => 'سوند',
			'hourly'    => 'پرستار سالمند',
			'post_dis'  => 'پس از ترخیص',
			'vitals'    => 'علائم حیاتی',
		);
		$quick = array_intersect_key( $quick, $cats );

		$rows = array();
		foreach ( self::PRICE_ROWS as $slug ) {
			if ( ! empty( $data['by'][ $slug ]['price_from'] ) ) {
				$rows[] = $data['by'][ $slug ];
			}
		}
		if ( count( $rows ) < 4 ) {
			$rows = array_slice( array_values( array_filter( $data['by'], static function ( $s ) { return ! empty( $s['price_from'] ); } ) ), 0, 9 );
		}

		$cases = array(
			array( 'case-elderly-care', 'hourly', 'مراقبت از سالمند', 'کنترل علائم حیاتی، کمک در مصرف دارو و همراهی ساعتی یا شیفتی.', 'کمک پرستار در منزل به سالمند برای مصرف دارو' ),
			array( 'case-after-discharge', 'post_dis', 'بعد از ترخیص یا جراحی', 'ادامه‌ی درمان و رسیدگی به محل جراحی و درن در خانه.', 'پرستار در منزل کنار بیمار پس از ترخیص' ),
			array( 'case-wound-care', 'wound', 'زخم بستر و زخم دیابتی', 'تعویض اصولی پانسمان و آموزش مراقبت به خانواده.', 'تعویض پانسمان در منزل توسط پرستار' ),
			array( 'case-iv-serum', 'inj_serum', 'تزریقات و سرم‌تراپی', 'بدون مراجعه به درمانگاه و طبق نسخه‌ی پزشک.', 'وصل سرم در منزل توسط پرستار' ),
		);
		$why = array(
			array( 'vitals', 'بررسی صلاحیت پرستاران', 'مدارک، پروانه و سوابق هر پرستار پیش از شروع همکاری بررسی می‌شود.' ),
			array( 'post_dis', 'پرستار خانم یا آقا', 'جنسیت پرستار را خودتان انتخاب می‌کنید.' ),
			array( 'request', 'گزارش هر مراجعه', 'کارهای انجام‌شده در هر مراجعه ثبت و نگهداری می‌شود.' ),
			array( 'hourly', 'نظر شما مهم است', 'پس از پایان خدمت می‌توانید به پرستار خود امتیاز دهید.' ),
		);

		$hero_img     = self::picture( 'hero-nurse-home', 1200, 1020, 'پرستار در منزل در حال اندازه‌گیری فشار خون سالمند', true );
		$arrival_img  = self::picture( 'nurse-arrival', 1000, 1050, 'پرستار در حال رسیدن به درِ خانه برای خدمات پرستاری در منزل' );
		$kit_img      = self::picture( 'nursing-kit', 1200, 900, 'وسایل پرستار در منزل: کیف، فشارسنج، گوشی پزشکی و دستگاه قند خون' );
		$request_img  = self::picture( 'request-online', 1600, 900, 'درخواست آنلاین پرستار در منزل با انتخاب روز و ساعت' );
		$quick_html   = '';
		if ( $quick ) {
			ob_start();
			?>
			<nav class="mns-lp-quick" aria-label="<?php echo esc_attr__( 'انتخاب سریع خدمت', 'medyar-nursing-services' ); ?>">
				<span class="mns-lp-quick__title">چه خدمتی نیاز دارید؟</span>
				<?php foreach ( $quick as $slug => $label ) : ?>
					<a href="<?php echo esc_url( $to( $slug ) ); ?>"><?php echo $icon( $slug ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $label ); ?></span></a>
				<?php endforeach; ?>
			</nav>
			<?php
			$quick_html = (string) ob_get_clean();
		}

		ob_start();
		?>
		<div class="mns-lp" dir="rtl">

			<section class="mns-lp-hero<?php echo '' === $hero_img ? ' mns-lp-hero--noimg' : ''; ?>" aria-labelledby="mns-lp-h1">
				<div class="mns-lp-hero__text">
					<h1 id="mns-lp-h1">خدمات پرستاری در منزل<span>مراقبت حرفه‌ای، در آرامش خانه‌ی خودتان</span></h1>
					<?php if ( '' !== $hero_img ) : ?>
						<div class="mns-lp-hero__media"><?php echo $hero_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<?php endif; ?>
					<p class="mns-lp-lead">از تزریق و سرم تا پانسمان و مراقبت از سالمند، <strong>پرستار در منزل</strong> مدیار در روز و ساعت دلخواهتان به خانه‌ی شما می‌آید. خدمت را انتخاب کنید و در چند دقیقه درخواست خود را ثبت کنید.</p>
					<div class="mns-lp-cta">
						<a class="mns-lp-btn mns-lp-btn--big" href="<?php echo esc_url( $order ); ?>">درخواست پرستار <?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
						<a class="mns-lp-btn mns-lp-btn--big mns-lp-btn--ghost" href="<?php echo esc_attr( $tel ); ?>"><?php echo $call; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><small><?php echo esc_html( 'تماس با کارشناس · ' . self::DISPATCH_HOURS ); ?></small><bdi><?php echo esc_html( $shown ); ?></bdi></span></a>
					</div>
					<ul class="mns-lp-trust">
						<li><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>پرستاران تأییدشده</li>
						<li><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>قیمت مشخص پیش از ثبت</li>
						<li><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>پرداخت پس از دریافت خدمت</li>
					</ul>
				</div>
				<?php if ( '' === $hero_img ) : ?>
					<?php echo $quick_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</section>
			<?php if ( '' !== $hero_img ) : ?>
				<?php echo $quick_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>

			<?php if ( $cats ) : ?>
			<section class="mns-lp-sec" id="services" aria-labelledby="mns-lp-services">
				<div class="mns-lp-head">
					<h2 id="mns-lp-services">خدمات پرستار در منزل</h2>
					<p>خدمت موردنظرتان را انتخاب کنید و درخواست خود را ثبت کنید.</p>
				</div>
				<div class="mns-lp-cards">
					<?php foreach ( $cats as $slug => $c ) : ?>
						<?php if ( 'other' === $slug ) { continue; } /* reachable through the full request form */ ?>
						<a class="mns-lp-card" href="<?php echo esc_url( $to( (string) $slug ) ); ?>">
							<span class="mns-lp-card__ico"><?php echo $icon( (string) $slug ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<h3><?php echo esc_html( $c['label'] ); ?></h3>
							<p><?php echo esc_html( $short[ $slug ] ?? implode( '، ', array_slice( $c['names'], 0, 3 ) ) ); ?></p>
							<span class="mns-lp-card__foot">
								<span class="mns-lp-price">
									<?php if ( $c['min'] ) : ?>
										از <b><?php echo esc_html( self::money( (int) $c['min'] ) ); ?></b> تومان<?php echo 'hourly' === $slug ? ' / ساعت' : ''; ?>
									<?php else : ?>
										قیمت پس از بررسی
									<?php endif; ?>
								</span>
								<span class="mns-lp-go">ثبت درخواست <?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							</span>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
			<?php endif; ?>

			<?php if ( $rows ) : ?>
			<section class="mns-lp-sec mns-lp-sec--soft mns-lp-sec--price" id="price" aria-labelledby="mns-lp-price">
				<div class="mns-lp-two">
					<div>
						<?php echo $kit_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<div class="mns-lp-head mns-lp-head--start">
							<h2 id="mns-lp-price">هزینه پرستار در منزل</h2>
							<p>قیمت پرتقاضاترین خدمات را پیش از ثبت درخواست ببینید.</p>
						</div>
						<ul class="mns-lp-notes">
							<li><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>هزینه‌ی نهایی پس از انجام خدمت در فاکتور ثبت می‌شود.</li>
							<li><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>اقلام مصرفی و خدمات اضافه، جداگانه و شفاف درج می‌شوند.</li>
							<li><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>پرداخت اینترنتی یا از کیف پول.</li>
						</ul>
						<a class="mns-lp-btn" href="<?php echo esc_url( $order ); ?>">ثبت درخواست و دیدن قیمت</a>
					</div>
					<table class="mns-lp-prices">
						<caption class="screen-reader-text">هزینه پرستار در منزل به تفکیک خدمت</caption>
						<thead><tr><th scope="col">خدمت</th><th scope="col">محدوده‌ی قیمت (تومان)</th></tr></thead>
						<tbody>
							<?php foreach ( $rows as $s ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( str_replace( '(قیمت هر ساعت)', '(هر ساعت)', (string) $s['name'] ) ); ?></th>
									<td><?php echo esc_html( self::money( (int) $s['price_from'] ) . ( (int) ( $s['price_to'] ?? 0 ) > (int) $s['price_from'] ? ' تا ' . self::money( (int) $s['price_to'] ) : '' ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
			<?php endif; ?>

			<section class="mns-lp-sec" aria-labelledby="mns-lp-when">
				<div class="mns-lp-head"><h2 id="mns-lp-when">چه زمانی به پرستار در منزل نیاز دارید؟</h2></div>
				<div class="mns-lp-cases">
					<?php foreach ( $cases as $c ) : ?>
						<?php $img = self::picture( $c[0], 1200, 900, $c[4] ); ?>
						<a class="mns-lp-case" href="<?php echo esc_url( $to( $c[1] ) ); ?>">
							<?php if ( '' !== $img ) : ?>
								<?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php else : ?>
								<span class="mns-lp-card__ico"><?php echo $icon( $c[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php endif; ?>
							<h3><?php echo esc_html( $c[2] ); ?></h3>
							<p><?php echo esc_html( $c[3] ); ?></p>
							<span class="mns-lp-go">ثبت درخواست <?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="mns-lp-sec mns-lp-sec--dark" aria-labelledby="mns-lp-steps">
				<div class="mns-lp-head"><h2 id="mns-lp-steps">دریافت پرستار در سه گام ساده</h2></div>
				<ol class="mns-lp-steps">
					<li><span class="mns-lp-num" aria-hidden="true">۱</span><h3>درخواست خود را ثبت کنید</h3><p>خدمت، نشانی و زمان مناسب را آنلاین انتخاب کنید یا با ما تماس بگیرید.</p></li>
					<li><span class="mns-lp-num" aria-hidden="true">۲</span><h3>پرستار شما مشخص می‌شود</h3><p>پرستاری متناسب با خدمت و جنسیت انتخابی‌تان تعیین و به شما اطلاع داده می‌شود.</p></li>
					<li><span class="mns-lp-num" aria-hidden="true">۳</span><h3>خدمت بگیرید، بعد پرداخت کنید</h3><p>پرستار در زمان مقرر مراجعه می‌کند و فاکتور پس از پایان کار صادر می‌شود.</p></li>
				</ol>
				<p class="mns-lp-center"><a class="mns-lp-btn mns-lp-btn--light mns-lp-btn--big" href="<?php echo esc_url( $order ); ?>">ثبت درخواست پرستار</a></p>
			</section>

			<section class="mns-lp-sec" aria-labelledby="mns-lp-why">
				<div class="mns-lp-who<?php echo '' === $arrival_img ? ' mns-lp-who--noimg' : ''; ?>">
					<?php echo $arrival_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<div>
						<div class="mns-lp-head<?php echo '' !== $arrival_img ? ' mns-lp-head--start' : ''; ?>">
							<h2 id="mns-lp-why">با خیال راحت در را باز کنید</h2>
							<p>مراقبت از عزیزان شما کار مهمی است و ما آن را جدی می‌گیریم.</p>
						</div>
						<ul class="mns-lp-why">
							<?php foreach ( $why as $w ) : ?>
								<li><span class="mns-lp-card__ico"><?php echo $icon( $w[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><h3><?php echo esc_html( $w[1] ); ?></h3><p><?php echo esc_html( $w[2] ); ?></p></div></li>
							<?php endforeach; ?>
						</ul>
					</div>
				</div>
			</section>

			<section class="mns-lp-sec mns-lp-sec--soft mns-lp-cover" aria-labelledby="mns-lp-areas">
				<div class="mns-lp-cover__grid<?php echo '' === $map ? ' mns-lp-cover__grid--nomap' : ''; ?>">
					<div class="mns-lp-cover__text">
						<h2 id="mns-lp-areas">پرستار در منزل، در سراسر ایران</h2>
						<p>از هر استانی می‌توانید درخواست دهید. موجود بودن پرستار برای نشانی و زمان شما هنگام ثبت بررسی می‌شود.</p>
						<ul class="mns-lp-areas" aria-label="<?php echo esc_attr__( 'استان‌ها', 'medyar-nursing-services' ); ?>">
							<?php foreach ( self::provinces() as $province ) : ?>
								<li><?php echo esc_html( $province ); ?></li>
							<?php endforeach; ?>
						</ul>
						<a class="mns-lp-btn" href="<?php echo esc_url( $order ); ?>">ثبت درخواست در شهر شما</a>
					</div>
					<?php if ( '' !== $map ) : ?>
						<div class="mns-lp-map">
							<?php echo $map; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- our own drawing from the plugin folder. ?>
						</div>
					<?php endif; ?>
				</div>
			</section>

			<section class="mns-lp-sec" aria-labelledby="mns-lp-guide">
				<div class="mns-lp-article">
					<nav class="mns-lp-toc" aria-label="<?php echo esc_attr__( 'فهرست راهنما', 'medyar-nursing-services' ); ?>">
						<strong>در این راهنما</strong>
						<a href="#guide-work">پرستار در منزل چه کارهایی انجام می‌دهد؟</a>
						<a href="#guide-diff">تفاوت پرستار و مراقب سالمند</a>
						<a href="#guide-cost">هزینه چگونه محاسبه می‌شود؟</a>
						<a href="#guide-ready">پیش از آمدن پرستار چه آماده کنیم؟</a>
						<a href="#guide-urgent">چه زمانی باید با اورژانس تماس بگیریم؟</a>
					</nav>
					<article>
						<?php echo $request_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<h2 id="mns-lp-guide">راهنمای خدمات پرستاری در منزل</h2>
						<p>با خدمات پرستاری در منزل، بسیاری از مراقبت‌های درمانی بدون رفت‌وآمد و در محیط آشنای خانه انجام می‌شود. در ادامه می‌خوانید پرستار چه کارهایی انجام می‌دهد، هزینه چگونه محاسبه می‌شود و پیش از مراجعه چه چیزهایی را آماده کنید.</p>

						<h3 id="guide-work">پرستار در منزل چه کارهایی انجام می‌دهد؟</h3>
						<p>پرستار برای کارهایی به منزل می‌آید که به دانش و مهارت پرستاری نیاز دارند، از جمله:</p>
						<ul>
							<li><a href="<?php echo esc_url( $to( 'inj_serum' ) ); ?>">تزریقات و سرم‌تراپی در منزل</a> طبق دستور پزشک، همراه با رگ‌گیری و تعویض آنژیوکت</li>
							<li><a href="<?php echo esc_url( $to( 'wound' ) ); ?>">پانسمان در منزل</a> برای زخم جراحی، زخم بستر و زخم پای دیابتی</li>
							<li>گذاشتن و تعویض <a href="<?php echo esc_url( $to( 'catheter' ) ); ?>">سوند ادراری</a> و مراقبت از <a href="<?php echo esc_url( $to( 'tube_stoma' ) ); ?>">لوله تغذیه و استوما</a></li>
							<li><a href="<?php echo esc_url( $to( 'vitals' ) ); ?>">پایش فشار خون، قند خون و اکسیژن خون</a> و گزارش آن</li>
							<li><a href="<?php echo esc_url( $to( 'post_dis' ) ); ?>">مراقبت پس از ترخیص و جراحی</a> و آموزش خانواده</li>
						</ul>

						<h3 id="guide-diff">تفاوت پرستار و مراقب سالمند</h3>
						<p>پرستار دانش‌آموخته‌ی پرستاری است و اقدامات درمانی مانند تزریق، پانسمان و مراقبت از سوند را انجام می‌دهد. مراقب سالمند در امور روزمره مثل غذا خوردن، جابه‌جایی و نظافت کمک می‌کند و اقدام درمانی انجام نمی‌دهد. اگر بیمار به تزریق، پانسمان، سوند، لوله‌ی تغذیه یا دستگاه تنفسی نیاز دارد، درخواست پرستار ثبت کنید و شرایط او را دقیق بنویسید تا فرد مناسب اعزام شود.</p>

						<h3 id="guide-cost">هزینه‌ی پرستار در منزل چگونه محاسبه می‌شود؟</h3>
						<p>مهم‌ترین عامل، <strong>نوع خدمت</strong> است. در مراقبت‌های <strong>ساعتی یا شیفتی</strong>، مدت حضور پرستار هم در هزینه اثر دارد. اگر هنگام مراجعه به <strong>اقلام مصرفی</strong> یا <strong>خدمت دیگری</strong> نیاز باشد، با توضیح در فاکتور ثبت می‌شود. محدوده‌ی قیمت را پیش از ثبت می‌بینید و هزینه را پس از انجام خدمت پرداخت می‌کنید.</p>

						<h3 id="guide-ready">پیش از آمدن پرستار چه آماده کنیم؟</h3>
						<ul>
							<li>نسخه یا دستور پزشک و داروهای تجویزشده</li>
							<li>برگه‌ی ترخیص و آخرین آزمایش‌ها، اگر بیمار تازه بستری بوده است</li>
							<li>فهرست داروهای مصرفی و حساسیت‌های دارویی بیمار</li>
							<li>فضایی تمیز و پرنور برای انجام کار و دسترسی به سرویس بهداشتی</li>
							<li>نشانی دقیق و موقعیت روی نقشه تا پرستار به‌موقع برسد</li>
						</ul>

						<h3 id="guide-urgent">چه زمانی باید با اورژانس تماس بگیریم؟</h3>
						<p class="mns-lp-alert">خدمات پرستاری در منزل جایگزین اورژانس نیست. در صورت <strong>درد قفسه‌ی سینه، تنگی نفس شدید، کاهش هوشیاری، تشنج، خونریزی شدید یا ضعف ناگهانی یک سمت بدن</strong>، بی‌درنگ با <a href="tel:115"><strong>۱۱۵</strong></a> تماس بگیرید.</p>
					</article>
				</div>
			</section>

			<section class="mns-lp-sec mns-lp-sec--soft" id="faq" aria-labelledby="mns-lp-faq">
				<div class="mns-lp-faq">
					<div class="mns-lp-head"><h2 id="mns-lp-faq">پرسش‌های متداول درباره‌ی پرستار در منزل</h2></div>
					<?php foreach ( self::faq() as $i => $q ) : ?>
						<details<?php echo 0 === $i ? ' open' : ''; ?>>
							<summary><?php echo esc_html( $q[0] ); ?></summary>
							<p><?php echo esc_html( $q[1] ); ?></p>
						</details>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="mns-lp-final" aria-labelledby="mns-lp-final">
				<div class="mns-lp-final__row">
					<div>
						<h2 id="mns-lp-final">برای عزیزتان پرستار می‌خواهید؟</h2>
						<p><?php echo esc_html( 'ثبت آنلاین فقط چند دقیقه زمان می‌برد. تلفنی هم هر روز از ساعت ' . self::DISPATCH_HOURS . ' پاسخ‌گو هستیم.' ); ?></p>
					</div>
					<div class="mns-lp-cta">
						<a class="mns-lp-btn mns-lp-btn--light mns-lp-btn--big" href="<?php echo esc_url( $order ); ?>">ثبت آنلاین درخواست</a>
						<a class="mns-lp-btn mns-lp-btn--line mns-lp-btn--big" href="<?php echo esc_attr( $tel ); ?>"><?php echo $call; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><bdi><?php echo esc_html( $shown ); ?></bdi></a>
					</div>
				</div>
				<?php if ( shortcode_exists( 'gravityform' ) ) : ?>
					<details class="mns-lp-callback">
						<summary>می‌خواهید ما با شما تماس بگیریم؟</summary>
						<div class="mns-lp-callback__form">
							<?php echo do_shortcode( '[gravityform id="' . (int) self::CALLBACK_FORM_ID . '" title="false" description="false" ajax="true"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					</details>
				<?php endif; ?>
				<?php if ( class_exists( 'MNS_Nurse_Myaccount', true ) ) : ?>
					<p class="mns-lp-recruit">پرستار هستید؟ <a href="<?php echo esc_url( MNS_Nurse_Myaccount::url() ); ?>">به تیم پرستاران مدیار بپیوندید</a></p>
				<?php endif; ?>
			</section>

			<div class="mns-lp-bar">
				<a class="mns-lp-btn" href="<?php echo esc_url( $order ); ?>">درخواست پرستار</a>
				<a class="mns-lp-btn mns-lp-btn--ghost" href="<?php echo esc_attr( $tel ); ?>"><?php echo $call; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>تماس</span></a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
