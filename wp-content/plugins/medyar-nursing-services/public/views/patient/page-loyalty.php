<?php
/**
 * Loyalty: stamp card with the way to the next reward, the earned discount (applied automatically, no code), first-order discount.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

if ( MNS_Nurse_Access::is_real_panel_user( 'patient' ) && class_exists( 'MNS_Loyalty', true ) ) {
	$d        = MNS_Loyalty::for_account( get_current_user_id() );
	$filled   = max( 0, (int) $d['filled'] );
	$required = max( 1, (int) $d['required'] );
	$reward   = is_array( $d['reward'] ?? null ) ? $d['reward'] : null;
} else {
	$d        = array();
	$filled   = 0;
	$required = 5;
	$reward   = null;
}
$filled    = min( $filled, $required );
$left      = $required - $filled;
$complete  = 0 === $left;
$percent   = (int) round( $filled / $required * 100 );
$new_url   = MNS_Pages::panel_url( 'patient', 'new-order' );
$first     = (string) ( $d['first_order'] ?? '' );
$first_used = false !== strpos( $first, 'استفاده' );

MNS_UI::page_header(
	array(
		'title' => __( 'کارت وفاداری و تخفیف', 'medyar-nursing-services' ),
		'icon'  => 'gift',
	)
);
?>
<div class="mns-loy">
	<div class="mns-form-notice mns-notice" data-mns-notice hidden tabindex="-1"></div>

	<?php /* ---- Stamp card ---- */ ?>
	<section class="mns-loy__card mns-loy__hero" aria-labelledby="mns-loy-title">
		<div class="mns-loy__hero-top">
			<div>
				<h2 class="mns-loy__title" id="mns-loy-title">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: stamps, 2: required stamps */
							__( '%1$s از %2$s مهر', 'medyar-nursing-services' ),
							MNS_Format::digits( (string) $filled ),
							MNS_Format::digits( (string) $required )
						)
					);
					?>
				</h2>
				<p class="mns-loy__sub">
					<?php
					echo $complete
						? esc_html__( 'کارت کامل شد؛ تخفیف شما روی فاکتور بعدی اعمال می‌شود.', 'medyar-nursing-services' )
						: esc_html(
							sprintf(
								/* translators: %s: remaining stamps */
								__( '%s مهر دیگر تا تخفیف بعدی', 'medyar-nursing-services' ),
								MNS_Format::digits( (string) $left )
							)
						);
					?>
				</p>
			</div>
			<a class="mns-submit-btn mns-loy__cta" href="<?php echo esc_url( $new_url ); ?>">
				<span><?php echo esc_html__( 'ثبت سفارش', 'medyar-nursing-services' ); ?></span>
			</a>
		</div>

		<ol class="mns-loy__stamps" aria-label="<?php echo esc_attr__( 'مهرها', 'medyar-nursing-services' ); ?>">
			<?php for ( $i = 1; $i <= $required; $i++ ) : ?>
				<li class="mns-loy__stamp<?php echo $i <= $filled ? ' is-filled' : ''; ?><?php echo $i === $required ? ' is-reward' : ''; ?>">
					<span class="mns-loy__dot" aria-hidden="true">
						<?php
						if ( $i === $required ) {
							echo mns_icon( 'gift' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						} elseif ( $i <= $filled ) {
							echo mns_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						} else {
							echo esc_html( MNS_Format::digits( (string) $i ) );
						}
						?>
					</span>
					<span class="screen-reader-text"><?php echo esc_html( MNS_Format::digits( (string) $i ) ); ?></span>
				</li>
			<?php endfor; ?>
		</ol>

		<p class="mns-loy__rule"><?php echo esc_html( (string) ( $d['rules'] ?? '' ) ); ?></p>
	</section>

	<?php /* ---- Earned discount (automatic, no code to type) ---- */ ?>
	<section class="mns-loy__section" aria-labelledby="mns-loy-codes">
		<h2 class="mns-loy__h" id="mns-loy-codes"><?php echo esc_html__( 'تخفیف آماده', 'medyar-nursing-services' ); ?></h2>
		<?php if ( ! $reward ) : ?>
			<div class="mns-loy__empty">
				<span class="mns-loy__empty-ico" aria-hidden="true"><?php echo mns_icon( 'gift' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<p><?php echo esc_html__( 'فعلاً تخفیف آماده‌ای ندارید. با تکمیل کارت مهر، تخفیف خودکار روی فاکتور بعدی شما اعمال می‌شود.', 'medyar-nursing-services' ); ?></p>
			</div>
		<?php else : ?>
			<?php
			$label = (string) ( $reward['label'] ?? '' );
			$value = '';
			if ( preg_match( '/^(\S+)/u', $label, $m ) ) {
				$value = $m[1];
			}
			?>
			<ul class="mns-loy__codes">
				<li class="mns-loy__coupon">
					<div class="mns-loy__coupon-stub">
						<strong><?php echo esc_html( '' !== $value ? $value : '٪' ); ?></strong>
						<small><?php echo esc_html__( 'تخفیف', 'medyar-nursing-services' ); ?></small>
					</div>
					<div class="mns-loy__coupon-body">
						<p class="mns-loy__coupon-label"><?php echo esc_html( $label ); ?></p>
						<p class="mns-loy__coupon-exp"><?php echo esc_html__( 'خودکار روی فاکتور بعدی شما کم می‌شود؛ لازم نیست کدی وارد کنید.', 'medyar-nursing-services' ); ?></p>
						<?php if ( ! empty( $reward['expires'] ) ) : ?>
							<p class="mns-loy__coupon-exp"><?php echo esc_html__( 'اعتبار تا:', 'medyar-nursing-services' ); ?> <?php echo esc_html( MNS_Format::human( (string) $reward['expires'], false ) ); ?></p>
						<?php endif; ?>
					</div>
				</li>
			</ul>
		<?php endif; ?>
	</section>

	<?php /* ---- First-order discount ---- */ ?>
	<?php if ( '' !== $first ) : ?>
		<section class="mns-loy__card mns-loy__first">
			<span class="mns-loy__first-ico" aria-hidden="true"><?php echo mns_icon( 'check-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="mns-loy__first-text">
				<strong><?php echo esc_html__( 'تخفیف سفارش اول', 'medyar-nursing-services' ); ?></strong>
				<small><?php echo esc_html__( 'یک بار برای هر شماره‌ی موبایل تأییدشده', 'medyar-nursing-services' ); ?></small>
			</span>
			<span class="mns-loy__chip<?php echo $first_used ? ' is-used' : ''; ?>"><?php echo esc_html( $first ); ?></span>
		</section>
	<?php endif; ?>
</div>
