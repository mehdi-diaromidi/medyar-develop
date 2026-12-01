<?php
/**
 * Doctor membership placeholder (phase 2).
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<header class="mns-page-header">
	<div class="mns-page-header__title-row">
		<span class="mns-page-header__icon" aria-hidden="true"><?php echo mhc_icon( 'stethoscope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<h1 class="mns-page-header__title"><?php echo esc_html__( 'عضویت پزشک', 'medyar-health-clubs' ); ?></h1>
	</div>
	<p class="mns-page-header__desc"><?php echo esc_html__( 'فرم عضویت پزشک در فاز ۲ آماده می‌شود.', 'medyar-health-clubs' ); ?></p>
</header>
<div class="bp-card">
	<p class="bp-muted" style="margin:0"><?php echo esc_html__( 'به‌زودی می‌توانید درخواست همکاری پزشک را ارسال کنید.', 'medyar-health-clubs' ); ?></p>
</div>
