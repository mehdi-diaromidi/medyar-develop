<?php
/**
 * Patient rules page (text from settings; full styling in later phase).
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MHC_Assets::enqueue_rules();
get_header();
$text = (string) MHC_Settings::get( 'rules_text' );
?>
<div class="bp-public mns-rules">
	<div class="bp-card">
		<h1 class="bp-hero__title" style="font-size:1.5rem"><?php echo esc_html__( 'قوانین و رضایت‌نامه', 'medyar-health-clubs' ); ?></h1>
		<?php if ( '' === trim( $text ) ) : ?>
			<p class="bp-muted"><?php echo esc_html__( 'متن قوانین هنوز در تنظیمات وارد نشده است.', 'medyar-health-clubs' ); ?></p>
		<?php else : ?>
			<div class="mns-rules__body"><?php echo wp_kses_post( wpautop( $text ) ); ?></div>
		<?php endif; ?>
	</div>
</div>
<?php
get_footer();
