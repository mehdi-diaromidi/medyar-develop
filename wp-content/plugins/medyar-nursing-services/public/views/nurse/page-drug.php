<?php
/**
 * Nurse medication step (P-33/34): one form, all sections open.
 *
 * Path (prescription / no prescription), a consult result that is recorded at once and then locked, drug cards
 * with their own photo. Nothing is saved in between; only the final submit (after the service ended).
 * Phases (static UI preview): early (service not started), draft (in service), ended, submitted.
 * Cases: none, rx, ok, denied, noanswer.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$use_real = MNS_Nurse_Access::is_real_panel_user( 'nurse' );
$code_q   = isset( $_GET['mns_order'] ) ? sanitize_text_field( wp_unslash( $_GET['mns_order'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $use_real && '' !== $code_q ) {
	try {
		$ord = MNS_Nurse_Orders_Api::get_for( get_current_user_id(), $code_q );
		global $wpdb;
		$oid        = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s', $code_q ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$steps_db   = $oid ? MNS_Execution::steps_for( $oid ) : MNS_Execution::empty_steps();
		$needs_drug = $oid && MNS_Order_Items::needs_drug( $oid );
		require __DIR__ . '/partials/drug-live.php';
	} catch ( \Throwable $e ) {
		MNS_UI::partial( 'not-found', array( 'panel' => 'nurse' ) );
	}
	return;
}
MNS_UI::empty_state(
	array(
		'title' => __( 'مرحله دارو', 'medyar-nursing-services' ),
		'text'  => __( 'ثبت دارو را از صفحه‌ی همان سفارش باز کنید.', 'medyar-nursing-services' ),
		'icon'  => 'pill',
	)
);
