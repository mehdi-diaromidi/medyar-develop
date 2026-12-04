<?php
/**
 * Phase-08 seed. DELETE after use. Admin only.
 */
require __DIR__ . '/wp-load.php';
if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'admin only' );
}
nocache_headers();
header( 'Content-Type: text/plain; charset=utf-8' );
MHC_Settings::set( 'sms_mode', 'log_only' );
if ( class_exists( 'MNS_Time', false ) && is_callable( array( 'MNS_Time', 'set_offset' ) ) ) {
	MNS_Time::set_offset( 0 );
}

global $wpdb;
$ct  = MHC_DB::table( 'courses' );
$cid = 12;
$action = isset( $_GET['action'] ) ? sanitize_key( (string) $_GET['action'] ) : 'awaiting'; // phpcs:ignore

if ( 'awaiting' === $action ) {
	$wpdb->update(
		$ct,
		array(
			'status'     => 'awaiting_result',
			'updated_at' => MHC_Clock::now_utc(),
		),
		array( 'id' => $cid ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	echo "status=awaiting_result\n";
}

if ( 'close' === $action ) {
	$r = MHC_Course_Close::close(
		$cid,
		array(
			'result'      => 'controlled',
			'result_note' => 'تست فاز ۸',
		)
	);
	if ( is_wp_error( $r ) ) {
		echo 'err=' . $r->get_error_message() . "\n";
	} else {
		echo 'closed=1 earn_ok=' . ( ! empty( $r['earn_ok'] ) ? '1' : '0' ) . "\n";
		if ( ! empty( $r['earning'] ) && is_array( $r['earning'] ) ) {
			echo 'earn_status=' . (string) ( $r['earning']['status'] ?? '' ) . "\n";
			echo 'earn_amount=' . (string) (int) ( $r['earning']['amount'] ?? 0 ) . "\n";
		}
	}
}

if ( 'bal' === $action ) {
	$doc = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE id=1' ), ARRAY_A ); // phpcs:ignore
	$uid = (int) ( $doc['user_id'] ?? 0 );
	echo 'doctor_uid=' . $uid . "\n";
	echo 'balance=' . (string) (int) MHC_Payments::wallet_balance( $uid ) . "\n";
}

$fresh = $wpdb->get_row( $wpdb->prepare( "SELECT status,result FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
echo 'status_now=' . (string) ( $fresh['status'] ?? '' ) . "\n";
echo 'result=' . (string) ( $fresh['result'] ?? '' ) . "\n";
echo "ok\n";
