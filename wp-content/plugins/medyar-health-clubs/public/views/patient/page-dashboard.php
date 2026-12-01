<?php
/**
 * Patient dashboard placeholder.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<header class="mns-page-header">
	<div class="mns-page-header__title-row">
		<span class="mns-page-header__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'home' ) : mhc_icon( 'home-measure' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<h1 class="mns-page-header__title"><?php echo esc_html__( 'داشبورد', 'medyar-health-clubs' ); ?></h1>
	</div>
	<p class="mns-page-header__desc"><?php echo esc_html__( 'خلاصهٔ وضعیت باشگاه فشار خون شما.', 'medyar-health-clubs' ); ?></p>
</header>
<div class="bp-card">
	<h2 class="bp-card__title">
		<span aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'clock' ) : mhc_icon( 'start-phase' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<?php echo esc_html__( 'به‌زودی', 'medyar-health-clubs' ); ?>
	</h2>
	<p class="bp-muted"><?php echo esc_html__( 'داشبورد بیمار در فازهای بعدی تکمیل می‌شود.', 'medyar-health-clubs' ); ?></p>
</div>
