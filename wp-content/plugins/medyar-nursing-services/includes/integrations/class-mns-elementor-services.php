<?php
/**
 * Elementor widget «خدمات مدیار»: the five service cards of the home page.
 *
 * Plain CSS grid, no slider: 5 columns on desktop, 3 on tablet, 2 on mobile.
 * No controls for now; the cards are fixed here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Elementor_Services {

	const STYLE = 'mns-home-services';

	public static function boot(): void {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widget' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_style' ), 5 );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'register_style' ) );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'enqueue_style' ) );
	}

	public static function register_style(): void {
		wp_register_style(
			self::STYLE,
			MNS_PLUGIN_URL . 'assets/css/home-services.css',
			array(),
			MNS_VERSION
		);
	}

	public static function enqueue_style(): void {
		self::register_style();
		wp_enqueue_style( self::STYLE );
	}

	/**
	 * @param \Elementor\Widgets_Manager $manager
	 */
	public static function register_widget( $manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once MNS_PLUGIN_DIR . 'includes/integrations/class-mns-home-services-widget.php';
		$manager->register( new MNS_Home_Services_Widget() );
	}

	/**
	 * The fixed cards.
	 *
	 * @return array<int,array{title:string,sub:string,url:string,icon:string}>
	 */
	public static function items(): array {
		return array(
			array(
				'title' => 'پرونده پزشکی دیجیتال',
				'sub'   => 'پشتیبانی 24/7',
				'url'   => home_url( '/پرونده-پزشکی-دیجیتال/' ),
				'icon'  => 'clipboard',
			),
			array(
				'title' => 'خدمات پرستاری',
				'sub'   => 'خدمات پرستاری در منزل',
				'url'   => home_url( '/خدمات-پرستاری-در-منزل/' ),
				'icon'  => 'nurse',
			),
			array(
				'title' => 'نوبت مشاوره',
				'sub'   => 'مشاوره',
				'url'   => home_url( '/specialists/' ),
				'icon'  => 'chat',
			),
			array(
				'title' => 'آزمایش در محل',
				'sub'   => 'محل کار، در منزل',
				'url'   => home_url( '/آزمایش-در-محل/' ),
				'icon'  => 'kit',
			),
			array(
				'title' => 'باشگاه فشار خون',
				'sub'   => 'پایش فشار خون در منزل',
				'url'   => home_url( '/blood-pressure-club/' ),
				'icon'  => 'heart',
			),
		);
	}

	public static function icon( string $name ): string {
		$icons = array(
			'clipboard' => '<svg viewBox="0 0 384 512"><path d="M336 64h-80c0-35.3-28.7-64-64-64s-64 28.7-64 64H48C21.5 64 0 85.5 0 112v352c0 26.5 21.5 48 48 48h288c26.5 0 48-21.5 48-48V112c0-26.5-21.5-48-48-48zM192 40c13.3 0 24 10.7 24 24s-10.7 24-24 24-24-10.7-24-24 10.7-24 24-24zm144 418c0 3.3-2.7 6-6 6H54c-3.3 0-6-2.7-6-6V118c0-3.3 2.7-6 6-6h42v36c0 6.6 5.4 12 12 12h168c6.6 0 12-5.4 12-12v-36h42c3.3 0 6 2.7 6 6z"/></svg>',
			'nurse'     => '<svg viewBox="0 0 448 512"><path d="M319.41,320,224,415.39,128.59,320C57.1,323.1,0,381.6,0,453.79A58.21,58.21,0,0,0,58.21,512H389.79A58.21,58.21,0,0,0,448,453.79C448,381.6,390.9,323.1,319.41,320ZM224,304A128,128,0,0,0,352,176V65.82a32,32,0,0,0-20.76-30L246.47,4.07a64,64,0,0,0-44.94,0L116.76,35.86A32,32,0,0,0,96,65.82V176A128,128,0,0,0,224,304ZM184,71.67a5,5,0,0,1,5-5h21.67V45a5,5,0,0,1,5-5h16.66a5,5,0,0,1,5,5V66.67H259a5,5,0,0,1,5,5V88.33a5,5,0,0,1-5,5H237.33V115a5,5,0,0,1-5,5H215.67a5,5,0,0,1-5-5V93.33H189a5,5,0,0,1-5-5ZM144,160H304v16a80,80,0,0,1-160,0Z"/></svg>',
			'chat'      => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path fill="none" d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path fill="none" d="M8 12h.01M12 12h.01M16 12h.01" stroke-width="2.4"/></svg>',
			'kit'       => '<svg viewBox="0 0 512 512"><path d="M464 128h-80V80c0-26.5-21.5-48-48-48H176c-26.5 0-48 21.5-48 48v48H48c-26.5 0-48 21.5-48 48v288c0 26.5 21.5 48 48 48h416c26.5 0 48-21.5 48-48V176c0-26.5-21.5-48-48-48zM192 96h128v32H192V96zm160 248c0 4.4-3.6 8-8 8h-56v56c0 4.4-3.6 8-8 8h-48c-4.4 0-8-3.6-8-8v-56h-56c-4.4 0-8-3.6-8-8v-48c0-4.4 3.6-8 8-8h56v-56c0-4.4 3.6-8 8-8h48c4.4 0 8 3.6 8 8v56h56c4.4 0 8 3.6 8 8v48z"/></svg>',
			'heart'     => '<svg viewBox="0 0 512 512"><path d="M320.2 243.8l-49.7 99.4c-6 12.1-23.4 11.7-28.9-.6l-56.9-126.3-30 71.7H60.6l182.5 186.5c7.1 7.3 18.6 7.3 25.7 0L451.4 288H342.3l-22.1-44.2zM473.7 73.9l-2.4-2.5c-51.5-52.6-135.8-52.6-187.4 0L256 100l-27.9-28.5c-51.5-52.7-135.9-52.7-187.4 0l-2.4 2.4C-10.4 123.7-12.5 203 31 256h102.4l35.9-86.2c5.4-12.9 23.6-13.2 29.4-.4l58.2 129.3 49-97.9c5.9-11.8 22.7-11.8 28.6 0l27.6 55.2H481c43.5-53 41.4-132.3-7.3-182.1z"/></svg>',
		);
		$svg = $icons[ $name ] ?? '';
		return str_replace( '<svg ', '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" ', $svg );
	}

	public static function render(): void {
		echo '<div class="mns-hs" role="list">';
		foreach ( self::items() as $item ) {
			printf(
				'<a class="mns-hs-card" role="listitem" href="%1$s"><span class="mns-hs-icon">%2$s</span><span class="mns-hs-texts"><span class="mns-hs-title">%3$s</span><span class="mns-hs-sub">%4$s</span></span></a>',
				esc_url( $item['url'] ),
				self::icon( $item['icon'] ), // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG markup above.
				esc_html( $item['title'] ),
				esc_html( $item['sub'] )
			);
		}
		echo '</div>';
	}
}
