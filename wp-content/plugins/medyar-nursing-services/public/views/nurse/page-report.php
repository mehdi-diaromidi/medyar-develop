<?php
/**
 * Nurse end-of-visit report (P-31): a list of sections (any order), one tap for the usual visit.
 *
 * Reads the checklist's answers instead of asking them again; sections complete themselves as their required
 * fields are answered; an always-reachable urgent notice; locked after the final submit. Only after the service ended.
 * Phases (static UI preview): open, normal, problem, submitted, early (service not ended yet).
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
		$oid      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s', $code_q ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$steps_db = $oid ? MNS_Execution::steps_for( $oid ) : MNS_Execution::empty_steps();
		require __DIR__ . '/partials/report-live.php';
	} catch ( \Throwable $e ) {
		MNS_UI::partial( 'not-found', array( 'panel' => 'nurse' ) );
	}
	return;
}
MNS_UI::empty_state(
	array(
		'title' => __( 'گزارش پایان خدمت', 'medyar-nursing-services' ),
		'text'  => __( 'گزارش را از صفحه‌ی همان سفارش باز کنید.', 'medyar-nursing-services' ),
		'icon'  => 'report',
	)
);
