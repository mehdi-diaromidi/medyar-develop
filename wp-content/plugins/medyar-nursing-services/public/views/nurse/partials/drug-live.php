<?php
/**
 * The medicine step on its own page.
 *
 * @var array  $ord      API order.
 * @var array  $steps_db Execution steps.
 * @var string $code_q   Order code.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();
$back_url = add_query_arg( array( 'mns_order' => $code_q ), MNS_Pages::panel_url( 'nurse', 'order-view' ) );
?>
<div class="mns-cl mns-cl--drug">
	<p class="mns-breadcrumb mns-cl__back">
		<a href="<?php echo esc_url( $back_url ); ?>">
			<span class="mns-breadcrumb__icon" aria-hidden="true"><?php echo mns_icon( 'chevron', 'mns-icon--dir' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			بازگشت به سفارش
		</a>
	</p>
	<header class="arp-refs__head mns-cl__head">
		<div class="arp-refs__intro">
			<h1 class="arp-refs__title"><span class="arp-refs__title-icon" aria-hidden="true"><?php echo mns_icon( 'pill' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="arp-refs__title-text">ثبت دارو</span></h1>
			<p class="arp-refs__lead"><?php echo esc_html( (string) ( $ord['service'] ?? '' ) ); ?> · کد <?php echo esc_html( MNS_Format::digits( $code_q ) ); ?></p>
		</div>
	</header>
	<?php
	if ( ! $needs_drug ) {
		echo '<p class="mns-cl__empty">این سفارش مرحله‌ی دارو ندارد.</p>';
	} else {
		$dr_embedded = false;
		require __DIR__ . '/drug-form.php';
	}
	?>
</div>
