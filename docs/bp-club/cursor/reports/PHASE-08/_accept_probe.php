<?php
/**
 * Phase-08 acceptance probe. DELETE after use. Admin only.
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
$uid = 79; // patient+doctor user in this fixture

$action = isset( $_GET['action'] ) ? sanitize_key( (string) $_GET['action'] ) : 'summary'; // phpcs:ignore

if ( 'double_close' === $action ) {
	$r = MHC_Course_Close::close(
		$cid,
		array(
			'result'      => 'controlled',
			'result_note' => 'دوباره',
		)
	);
	echo is_wp_error( $r ) ? ( 'double_close=REJECTED msg=' . $r->get_error_message() ) : 'double_close=UNEXPECTED_OK';
	echo "\n";
}

if ( 'double_rate' === $action ) {
	$r = MHC_Ratings::submit(
		$cid,
		$uid,
		array(
			'speed'        => 5,
			'clarity'      => 5,
			'satisfaction' => 5,
			'comment'      => 'دوباره',
		)
	);
	echo is_wp_error( $r ) ? ( 'double_rate=REJECTED msg=' . $r->get_error_message() ) : 'double_rate=UNEXPECTED_OK';
	echo "\n";
}

if ( 'rate_if_needed' === $action ) {
	$existing = MHC_Ratings::for_course( $cid );
	if ( $existing ) {
		echo "rate_exists=1 speed={$existing['speed']} clarity={$existing['clarity']} sat={$existing['satisfaction']}\n";
	} else {
		$r = MHC_Ratings::submit(
			$cid,
			$uid,
			array(
				'speed'        => 5,
				'clarity'      => 4,
				'satisfaction' => 5,
				'comment'      => 'تست فاز ۸',
			)
		);
		if ( is_wp_error( $r ) ) {
			echo 'rate_err=' . $r->get_error_message() . "\n";
		} else {
			echo "rate_ok=1 speed=5 clarity=4 sat=5\n";
		}
	}
}

if ( 'summary' === $action ) {
	$course = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
	$earn   = MHC_Earnings::for_course( $cid );
	$rate   = MHC_Ratings::for_course( $cid );
	$doc    = $wpdb->get_row( $wpdb->prepare( 'SELECT id,user_id FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE id=%d', (int) ( $course['doctor_id'] ?? 0 ) ), ARRAY_A ); // phpcs:ignore
	$duid   = (int) ( $doc['user_id'] ?? 0 );
	$sum    = MHC_Ratings::doctor_summary( (int) ( $doc['id'] ?? 0 ) );
	echo 'course_status=' . (string) ( $course['status'] ?? '' ) . "\n";
	echo 'result=' . (string) ( $course['result'] ?? '' ) . "\n";
	echo 'nurse_user_id=' . (string) (int) ( $course['nurse_user_id'] ?? 0 ) . "\n";
	echo 'earn_status=' . (string) ( $earn['status'] ?? '' ) . "\n";
	echo 'earn_amount=' . (string) (int) ( $earn['amount'] ?? 0 ) . "\n";
	echo 'earn_ref=' . (string) ( $earn['wallet_ref'] ?? '' ) . "\n";
	echo 'balance=' . (string) (int) MHC_Payments::wallet_balance( $duid ) . "\n";
	echo 'rate_n=' . (string) (int) ( $sum['n'] ?? 0 ) . "\n";
	echo 'rate_avg=' . (string) ( $sum['avg'] ?? 0 ) . "\n";
	echo 'rate_speed=' . (string) ( $sum['speed'] ?? 0 ) . "\n";
	echo 'rate_clarity=' . (string) ( $sum['clarity'] ?? 0 ) . "\n";
	echo 'rate_sat=' . (string) ( $sum['satisfaction'] ?? 0 ) . "\n";
	echo 'closed_n=' . (string) (int) ( $sum['closed'] ?? 0 ) . "\n";
	echo 'sms_mode=' . (string) MHC_Settings::get( 'sms_mode' ) . "\n";
	$logs = MHC_Sms::log_tail( 50 );
	$found = '';
	foreach ( $logs as $row ) {
		$tpl = (string) ( $row['event'] ?? '' );
		if ( 'patient_course_closed' === $tpl ) {
			$found = (string) ( $row['body'] ?? '' );
			break;
		}
	}
	echo "sms_closed_text=\n" . $found . "\n---\n";
}

if ( 'set_nurse' === $action ) {
	$nurses = MHC_Course_Close::search_nurses( '', 5 );
	$nid    = (int) ( $nurses[0]['id'] ?? 0 );
	if ( $nid < 1 ) {
		echo "nurse_search=EMPTY\n";
	} else {
		$r = MHC_Course_Close::set_nurse( $cid, $nid );
		echo is_wp_error( $r ) ? ( 'set_nurse=ERR ' . $r->get_error_message() ) : ( 'set_nurse=OK nid=' . $nid . ' name=' . (string) ( $nurses[0]['name'] ?? '' ) );
		echo "\n";
	}
}

if ( 'new_same' === $action ) {
	// Remove leftover pending opens first.
	$open = MHC_Patients::open_course( $uid );
	if ( $open && 'pending_payment' === (string) ( $open['status'] ?? '' ) && (int) ( $open['id'] ?? 0 ) !== $cid ) {
		$wpdb->update(
			$ct,
			array(
				'status'     => 'expired',
				'updated_at' => MHC_Clock::now_utc(),
			),
			array( 'id' => (int) $open['id'] ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		echo 'expired_open=' . (int) $open['id'] . "\n";
	}
	$r = MHC_Patients::open_new_course(
		$uid,
		array(
			'consent' => 1,
			'mode'    => 'same_doctor',
		)
	);
	if ( is_wp_error( $r ) ) {
		echo 'new_same=ERR ' . $r->get_error_message() . "\n";
	} else {
		$row = is_array( $r ) ? $r : array();
		echo 'new_same=OK id=' . (int) ( $row['id'] ?? 0 ) . ' status=' . (string) ( $row['status'] ?? '' ) . ' doctor_id=' . (string) (int) ( $row['doctor_id'] ?? 0 ) . ' source=' . (string) ( $row['source'] ?? '' ) . "\n";
	}
}

if ( 'new_medyar' === $action ) {
	$open = MHC_Patients::open_course( $uid );
	if ( $open && 'pending_payment' === (string) ( $open['status'] ?? '' ) && (int) ( $open['id'] ?? 0 ) !== $cid ) {
		$wpdb->update(
			$ct,
			array(
				'status'     => 'expired',
				'updated_at' => MHC_Clock::now_utc(),
			),
			array( 'id' => (int) $open['id'] ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		echo 'expired_open=' . (int) $open['id'] . "\n";
	}
	$r = MHC_Patients::open_new_course(
		$uid,
		array(
			'consent' => 1,
			'mode'    => 'medyar',
		)
	);
	if ( is_wp_error( $r ) ) {
		echo 'new_medyar=ERR ' . $r->get_error_message() . "\n";
	} else {
		$row = is_array( $r ) ? $r : array();
		echo 'new_medyar=OK id=' . (int) ( $row['id'] ?? 0 ) . ' status=' . (string) ( $row['status'] ?? '' ) . ' doctor_id=' . (string) (int) ( $row['doctor_id'] ?? 0 ) . ' source=' . (string) ( $row['source'] ?? '' ) . "\n";
	}
}

if ( 'cleanup_pending' === $action || 'list_open' === $action ) {
	$opens = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id,status,doctor_id FROM {$ct} WHERE patient_user_id=%d AND club='bp' AND status NOT IN ('closed','expired') ORDER BY id DESC", // phpcs:ignore
			$uid
		),
		ARRAY_A
	);
	foreach ( (array) $opens as $o ) {
		echo 'open id=' . (int) $o['id'] . ' status=' . (string) $o['status'] . ' doctor_id=' . (int) ( $o['doctor_id'] ?? 0 ) . "\n";
	}
	if ( 'cleanup_pending' === $action ) {
		$n = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$ct} SET status='expired', updated_at=%s WHERE patient_user_id=%d AND club='bp' AND status NOT IN ('closed','expired') AND id<>%d", // phpcs:ignore
				MHC_Clock::now_utc(),
				$uid,
				$cid
			)
		);
		echo 'cleanup_open=' . (string) (int) $n . "\n";
	}
}

if ( 'acl_rate' === $action ) {
	$r = MHC_Ratings::submit(
		$cid,
		83,
		array(
			'speed'        => 1,
			'clarity'      => 1,
			'satisfaction' => 1,
		)
	);
	echo is_wp_error( $r ) ? ( 'acl_rate=DENIED msg=' . $r->get_error_message() ) : 'acl_rate=UNEXPECTED_OK';
	echo "\n";
}

echo "ok\n";
