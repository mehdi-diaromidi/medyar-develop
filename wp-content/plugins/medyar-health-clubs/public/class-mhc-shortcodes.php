<?php
/**
 * Shortcodes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Shortcodes {

	public static function boot(): void {
		add_shortcode( 'mhc_bp_banner', array( __CLASS__, 'bp_banner' ) );
	}

	/**
	 * Simple banner linking to the landing page.
	 *
	 * @param array<string,string>|string $atts Attributes.
	 */
	public static function bp_banner( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'title' => 'باشگاه فشار خون مدیار',
				'text'  => 'فشار خون را در منزل ثبت کنید؛ پزشک بررسی می‌کند و در صورت نیاز نسخه می‌نویسد.',
				'btn'   => 'ورود به باشگاه',
			),
			is_array( $atts ) ? $atts : array(),
			'mhc_bp_banner'
		);

		MHC_Assets::enqueue_public();

		ob_start();
		?>
		<div class="bp-banner bp-card">
			<span class="bp-badge"><?php echo esc_html( $atts['title'] ); ?></span>
			<p class="bp-muted" style="margin-top:12px"><?php echo esc_html( $atts['text'] ); ?></p>
			<p style="margin-top:16px;margin-bottom:0">
				<a class="mns-submit-btn" href="<?php echo esc_url( MHC_Pages::landing_url() ); ?>"><?php echo esc_html( $atts['btn'] ); ?></a>
			</p>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
