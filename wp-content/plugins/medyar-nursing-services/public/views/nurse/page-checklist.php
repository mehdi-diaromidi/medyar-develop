<?php
/**
 * Nurse checklist (P-29/30): a guided list of steps, one open at a time.
 *
 * Finished steps fold into a one-line summary; order-known values are prefilled; end-of-service answers have a
 * one-tap "all normal" shortcut. Autosaved draft while the service runs; final submit only after the service
 * ended; read-only afterwards. Phases (static UI preview): draft (in service), ended (can submit), submitted.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$use_real = MNS_Nurse_Access::is_real_panel_user( 'nurse' );
$code_q   = isset( $_GET['mns_order'] ) ? sanitize_text_field( wp_unslash( $_GET['mns_order'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $use_real ) {
	if ( '' === $code_q || ! class_exists( 'MNS_Nurse_Orders_Api', true ) || ! class_exists( 'MNS_Execution', true ) ) {
		MNS_UI::empty_state(
			array(
				'title' => 'چک‌لیست',
				'text'  => 'سفارشی انتخاب نشده است.',
				'icon'  => 'checklist',
			)
		);
		return;
	}
	try {
		$ord      = MNS_Nurse_Orders_Api::get_for( get_current_user_id(), $code_q );
		global $wpdb;
		$oid      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s', $code_q ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$steps_db = $oid ? MNS_Execution::steps_for( $oid ) : MNS_Execution::empty_steps();
		require __DIR__ . '/partials/checklist-live.php';
	} catch ( \Throwable $e ) {
		MNS_UI::partial( 'not-found', array( 'panel' => 'nurse' ) );
	}
	return;
}

MNS_UI::empty_state(
	array(
		'title' => 'چک‌لیست',
		'text'  => 'چک‌لیست را از صفحه‌ی همان سفارش باز کنید.',
		'icon'  => 'checklist',
	)
);
