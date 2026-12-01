<?php
/**
 * Generic patient soon / placeholder page.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<header class="mns-page-header">
	<div class="mns-page-header__title-row">
		<span class="mns-page-header__icon" aria-hidden="true"><?php echo mhc_icon( 'club-card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<h1 class="mns-page-header__title"><?php echo esc_html__( 'به‌زودی', 'medyar-health-clubs' ); ?></h1>
	</div>
	<p class="mns-page-header__desc"><?php echo esc_html__( 'این بخش در فازهای بعدی آماده می‌شود.', 'medyar-health-clubs' ); ?></p>
</header>
<div class="bp-card">
	<h2 class="bp-card__title">
		<span aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'clock' ) : mhc_icon( 'start-phase' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<?php echo esc_html__( 'به‌زودی', 'medyar-health-clubs' ); ?>
	</h2>
	<p class="bp-muted" style="margin:0"><?php echo esc_html__( 'فعلاً محتوایی برای نمایش نیست.', 'medyar-health-clubs' ); ?></p>
</div>
