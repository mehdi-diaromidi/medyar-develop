<?php
/**
 * Patient membership placeholder (phase 4).
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<header class="mns-page-header">
	<div class="mns-page-header__title-row">
		<span class="mns-page-header__icon" aria-hidden="true"><?php echo mhc_icon( 'pulse-heart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<h1 class="mns-page-header__title"><?php echo esc_html__( 'عضویت بیمار', 'medyar-health-clubs' ); ?></h1>
	</div>
	<p class="mns-page-header__desc"><?php echo esc_html__( 'فرم عضویت در فاز ۴ آماده می‌شود.', 'medyar-health-clubs' ); ?></p>
</header>
<div class="bp-card">
	<p class="bp-muted" style="margin:0"><?php echo esc_html__( 'به‌زودی می‌توانید پروندهٔ عضویت خود را تکمیل کنید.', 'medyar-health-clubs' ); ?></p>
</div>
