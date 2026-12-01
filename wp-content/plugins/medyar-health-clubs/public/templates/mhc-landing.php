<?php
/**
 * Landing placeholder (full L-01 in a later phase).
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MHC_Assets::enqueue_public( true );
get_header();
?>
<div class="bp-public">
	<div class="bp-card" style="padding:36px">
		<span class="bp-badge"><?php echo esc_html__( 'باشگاه فشار خون مدیار', 'medyar-health-clubs' ); ?></span>
		<h1 class="bp-hero__title"><?php echo esc_html__( 'پایش فشار خون در منزل', 'medyar-health-clubs' ); ?></h1>
		<p class="bp-muted"><?php echo esc_html__( 'لندینگ کامل در فازهای بعدی آماده می‌شود.', 'medyar-health-clubs' ); ?></p>
		<p style="margin-top:20px;margin-bottom:0">
			<a class="mns-submit-btn" href="<?php echo esc_url( MHC_Pages::club_url() ); ?>"><?php echo esc_html__( 'ورود به باشگاه', 'medyar-health-clubs' ); ?></a>
		</p>
	</div>
</div>
<?php
get_footer();
