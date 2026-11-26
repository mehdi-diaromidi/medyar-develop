<?php
/**
 * «You have unpaid invoices»: shown on top of every patient panel page.
 *
 * @var array<int,array{number:string,amount:int}> $unpaid
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$due_sum = array_sum( array_column( $unpaid, 'amount' ) );
?>
<div class="mns-inv-due mns-inv-due--global" role="status">
	<span class="mns-inv-due__icon" aria-hidden="true"><?php echo mns_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<div class="mns-inv-due__text">
		<strong>
			<?php
			/* translators: %s: count */
			echo esc_html( sprintf( __( '%s فاکتور پرداخت‌نشده دارید', 'medyar-nursing-services' ), MNS_Format::digits( (string) count( $unpaid ) ) ) );
			?>
		</strong>
		<span>
			<?php
			/* translators: %s: amount */
			echo esc_html( sprintf( __( 'مجموع: %s تومان', 'medyar-nursing-services' ), MNS_Format::number( $due_sum ) ) );
			?>
		</span>
	</div>
	<?php if ( 1 === count( $unpaid ) ) : ?>
		<a class="mns-obtn mns-obtn--pay mns-inv-due__btn" href="<?php echo esc_url( MNS_Patient_Invoices::view_url( $unpaid[0]['number'] ) . '#mns-pay' ); ?>"><?php echo esc_html__( 'پرداخت', 'medyar-nursing-services' ); ?></a>
	<?php else : ?>
		<a class="mns-obtn mns-obtn--pay mns-inv-due__btn" href="<?php echo esc_url( add_query_arg( 'mns_tab', 'unpaid', MNS_Pages::panel_url( 'patient', 'invoices' ) ) ); ?>"><?php echo esc_html__( 'مشاهده', 'medyar-nursing-services' ); ?></a>
	<?php endif; ?>
</div>
