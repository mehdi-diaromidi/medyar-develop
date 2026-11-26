<?php
/**
 * Status / amount cells for a «my orders» row (div in grid rows, td in the history table).
 * Nurse identity sits under the status once the order is assigned (or later).
 *
 * @var array<string,mixed> $cells From MNS_Patient_Orders::cells().
 * @var string              $tag   div|td.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cells      = isset( $cells ) && is_array( $cells ) ? $cells : array();
$tag        = isset( $tag ) && 'td' === $tag ? 'td' : 'div';
$nurse      = $cells['nurse'] ?? null;
$amount     = $cells['amount'] ?? null;
$status     = (string) ( $cells['status'] ?? '' );
$show_nurse = ! empty( $cells['show_nurse'] ) && is_array( $nurse );
$avatar     = $show_nurse ? (string) ( $nurse['avatar'] ?? ( $nurse['photo'] ?? '' ) ) : '';
?>
<<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- whitelisted. ?> class="mns-order__status">
	<span class="mns-ostatus mns-ostatus--<?php echo esc_attr( $status ); ?>" data-mns-order-badge>
		<span class="mns-ostatus__dot" aria-hidden="true"></span>
		<span class="mns-ostatus__label"><?php echo esc_html( (string) ( $cells['status_label'] ?? '' ) ); ?></span>
	</span>
	<?php if ( $show_nurse ) : ?>
		<span class="mns-order__nurse mns-order__nurse--under">
			<span class="mns-order__avatar" aria-hidden="true">
				<?php if ( '' !== $avatar ) : ?>
					<img src="<?php echo esc_url( $avatar ); ?>" alt="" width="28" height="28" loading="lazy" decoding="async" />
				<?php else : ?>
					<?php echo mns_icon( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</span>
			<span class="mns-order__nurse-name"><?php echo esc_html( (string) ( $nurse['name'] ?? '' ) ); ?></span>
		</span>
	<?php endif; ?>
</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>

<<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="mns-order__amount">
	<?php if ( null !== $amount ) : ?>
		<span class="mns-order__price"><?php echo esc_html( MNS_Format::number( $amount ) ); ?></span>
		<span class="mns-order__currency"><?php echo esc_html__( 'تومان', 'medyar-nursing-services' ); ?></span>
	<?php elseif ( MNS_Order_Status::CANCELLED === $status ) : ?>
		<span class="mns-order__none">–</span>
	<?php else : ?>
		<span class="mns-order__tbd"><span><?php echo esc_html__( 'پس از خدمت', 'medyar-nursing-services' ); ?></span> <span><?php echo esc_html__( 'محاسبه می‌شود', 'medyar-nursing-services' ); ?></span></span>
	<?php endif; ?>
</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
