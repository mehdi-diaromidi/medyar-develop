<?php
/**
 * History table row (ARP `.arp-table` styling) — same columns as the active list.
 *
 * @var array<string,mixed> $row
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$row   = isset( $row ) && is_array( $row ) ? $row : array();
$code  = (string) ( $row['code'] ?? '' );
$cells = MNS_Patient_Orders::cells( $row );
?>
<tr
	class="arp-table__row mns-otable__row"
	data-mns-order
	data-mns-order-status="<?php echo esc_attr( $cells['status'] ); ?>"
	data-mns-order-title="<?php echo esc_attr( $cells['sheet_title'] ); ?>"
	data-mns-cancel-text="<?php echo esc_attr( $cells['cancel_text'] ); ?>"
>
	<td class="mns-otable__id">
		<a class="mns-order__title" href="<?php echo esc_url( $cells['view_url'] ); ?>" data-mns-order-link dir="ltr"><?php echo esc_html( MNS_Patient_Orders::code_label( $code ) ); ?></a>
		<span class="mns-otable__sub"><?php echo esc_html( (string) ( $cells['when_day'] ?? '' ) ); ?></span>
	</td>
	<td class="arp-table__name mns-otable__svc">
		<span class="mns-order__svc-name"><?php echo esc_html( $cells['service'] ); ?></span>
		<?php if ( '' !== (string) ( $cells['patient'] ?? '' ) ) : ?>
			<span class="mns-otable__sub"><?php echo esc_html( $cells['patient'] ); ?></span>
		<?php endif; ?>
	</td>
	<?php MNS_UI::partial( 'order-cells', array( 'cells' => $cells, 'tag' => 'td' ) ); ?>
	<td class="mns-otable__actions">
		<?php MNS_UI::partial( 'order-actions', array( 'row' => $row, 'menu_id' => 'mns-omt-' . sanitize_html_class( $code ) ) ); ?>
	</td>
</tr>
