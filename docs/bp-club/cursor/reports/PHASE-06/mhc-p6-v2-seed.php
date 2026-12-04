<?php
/**
 * Phase-06 v2 one-shot seed + ACL/logic probes. DELETE after use.
 * Upload to WP root on develop, open as admin, then delete.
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
$ct = MHC_DB::table( 'courses' );
$st = MHC_DB::table( 'slots' );
$dt = MHC_DB::table( 'doctors' );
$now = MHC_Clock::now_utc();

// 1) Revert wrongly prescribed (rx without real prescription phase).
$rx_rows = $wpdb->get_results(
	"SELECT id, status, decision FROM {$ct} WHERE club='bp' AND status='prescribed' AND (decision='rx' OR decision IS NULL OR decision='')", // phpcs:ignore
	ARRAY_A
);
$reverted = array();
foreach ( (array) $rx_rows as $r ) {
	$cid = (int) ( $r['id'] ?? 0 );
	if ( $cid < 1 ) {
		continue;
	}
	$wpdb->update(
		$ct,
		array(
			'status'         => 'review',
			'decision'       => null,
			'doctor_message' => null,
			'decided_at'     => null,
			'updated_at'     => $now,
		),
		array( 'id' => $cid )
	);
	$reverted[] = $cid;
}
echo 'reverted_prescribed=' . implode( ',', $reverted ) . "\n";

/**
 * Fill 8 slots for a round with known readings.
 *
 * @param int    $cid   Course.
 * @param string $round Round.
 * @param int    $days_ago Base day offset.
 */
$fill_slots = static function ( int $cid, string $round, int $days_ago = 2 ) use ( $wpdb, $st, $now ): array {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$st} WHERE course_id=%d AND round=%s", $cid, $round ) ); // phpcs:ignore
	$tz = new DateTimeZone( MHC_Clock::tz() );
	$base = ( new DateTimeImmutable( 'now', $tz ) )->modify( '-' . $days_ago . ' days' )->setTime( 8, 0, 0 );
	$offsets = MHC_Slots::offsets();
	$plan = array(
		array( 140, 90, 138, 88, 72 ),
		array( 150, 95, 148, 92, 80 ),
		null,
		array( 130, 85, 128, 82, 70 ),
		array( 142, 91, 140, 89, 74 ),
		array( 145, 93, 143, 90, 76 ),
		null,
		array( 128, 84, 126, 80, 68 ),
	);
	$n = 0;
	for ( $day = 1; $day <= 2; $day++ ) {
		$day_base = $base->modify( '+' . ( $day - 1 ) . ' day' );
		foreach ( $offsets as $idx => $hours ) {
			$due = $day_base->modify( '+' . (int) $hours . ' hours' );
			$vals = $plan[ $n ];
			$row = array(
				'club'       => 'bp',
				'course_id'  => $cid,
				'round'      => $round,
				'day'        => $day,
				'idx'        => (int) $idx,
				'due_at'     => $due->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'closes_at'  => $due->modify( '+30 minutes' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'status'     => null === $vals ? 'missed' : 'recorded',
				'created_at' => $now,
				'updated_at' => $now,
			);
			if ( is_array( $vals ) ) {
				$row['r_sys'] = $vals[0];
				$row['r_dia'] = $vals[1];
				$row['l_sys'] = $vals[2];
				$row['l_dia'] = $vals[3];
				$row['pulse'] = $vals[4];
				$row['recorded_at'] = $now;
				$row['states'] = '["rest"]';
				$row['symptoms'] = '["none"]';
			}
			$wpdb->insert( $st, $row );
			++$n;
		}
	}
	$slots = MHC_Slots::for_course( $cid, $round );
	return MHC_Reports::summarize( $slots );
};

// 2) Course 12 → review for D-04/D-05 UI.
$cid = 12;
$course = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
if ( ! $course ) {
	echo "no course 12\n";
	exit;
}
$owner_doc_id = (int) ( $course['doctor_id'] ?? 0 );
$owner_doc = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE id=%d", $owner_doc_id ), ARRAY_A ); // phpcs:ignore
$owner_uid = (int) ( $owner_doc['user_id'] ?? 0 );
$patient_uid = (int) ( $course['patient_user_id'] ?? 0 );

// Real patient ACL subject: prefer a subscriber who is NOT an approved doctor.
$acl_patient_uid = 0;
$candidates = get_users(
	array(
		'role'   => 'subscriber',
		'number' => 30,
		'fields' => array( 'ID' ),
	)
);
foreach ( (array) $candidates as $uobj ) {
	$uid = (int) ( is_object( $uobj ) ? $uobj->ID : $uobj );
	if ( $uid < 1 || $uid === $owner_uid ) {
		continue;
	}
	if ( is_array( MHC_Access::approved_doctor( $uid ) ) || is_array( MHC_Access::doctor_row( $uid ) ) ) {
		continue;
	}
	if ( user_can( $uid, 'manage_options' ) ) {
		continue;
	}
	$acl_patient_uid = $uid;
	break;
}
if ( $acl_patient_uid < 1 ) {
	$login = 'mhc_p6_pat_' . wp_generate_password( 4, false );
	$acl_patient_uid = (int) wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password( 16, true ),
			'user_email' => $login . '@example.invalid',
			'role'       => 'subscriber',
			'first_name' => 'بیمار',
			'last_name'  => 'ACL',
		)
	);
}
echo 'acl_patient_uid=' . $acl_patient_uid . "\n";

$wpdb->update(
	$ct,
	array(
		'status'         => 'review',
		'decision'       => null,
		'doctor_message' => null,
		'decided_at'     => null,
		'updated_at'     => $now,
	),
	array( 'id' => $cid )
);
$sum = $fill_slots( $cid, '1', 2 );
echo "course12=review\n";
echo 'morning_summary=' . (string) ( $sum['morning']['summary'] ?? '' ) . "\n";
echo 'night_summary=' . (string) ( $sum['night']['summary'] ?? '' ) . "\n";
echo 'missed_n=' . (int) ( $sum['missed_n'] ?? 0 ) . "\n";
echo 'high_n=' . (int) ( $sum['high_n'] ?? 0 ) . "\n";
echo "avg_note=morning first-idx/day: ((140+138)/2 + (142+140)/2)/2 = 140 and ((90+88)/2+(91+89)/2)/2=89.5 → round 140/90\n";

// 3) Ensure a second approved doctor for ACL.
$other = $wpdb->get_row(
	$wpdb->prepare(
		"SELECT * FROM {$dt} WHERE club='bp' AND status='approved' AND id<>%d ORDER BY id ASC LIMIT 1",
		$owner_doc_id
	),
	ARRAY_A
); // phpcs:ignore
if ( ! is_array( $other ) ) {
	$login = 'mhc_p6_other_' . wp_generate_password( 4, false );
	$ouid = wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password( 16, true ),
			'user_email' => $login . '@example.invalid',
			'role'       => 'subscriber',
			'first_name' => 'پزشک',
			'last_name'  => 'دیگر',
		)
	);
	$wpdb->insert(
		$dt,
		array(
			'club'        => 'bp',
			'user_id'     => (int) $ouid,
			'status'      => 'approved',
			'first_name'  => 'پزشک',
			'last_name'   => 'دیگر',
			'national_id' => '0099887766',
			'mc_number'   => '998877',
			'specialty'   => 'عمومی',
			'province'    => 'THR',
			'city_id'     => '1',
			'address'     => 'seed',
			'files'       => '{}',
			'available'   => 1,
			'invite_code' => 'p6o' . wp_generate_password( 5, false ),
			'created_at'  => $now,
			'updated_at'  => $now,
		)
	);
	$other = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE id=%d", (int) $wpdb->insert_id ), ARRAY_A ); // phpcs:ignore
}
$other_uid = (int) ( $other['user_id'] ?? 0 );
echo 'owner_doc_id=' . $owner_doc_id . ' owner_uid=' . $owner_uid . "\n";
echo 'other_doc_id=' . (int) ( $other['id'] ?? 0 ) . ' other_uid=' . $other_uid . "\n";
echo 'patient_uid=' . $patient_uid . "\n";

// 4) ACL via wp_set_current_user (real capability path).
$admin_uid = get_current_user_id();
wp_set_current_user( $other_uid );
$acl_other_course = MHC_Doctor_Decisions::owned_course( $cid, $other_uid );
echo 'acl_other_doctor_course=' . ( is_wp_error( $acl_other_course ) ? $acl_other_course->get_error_message() : 'UNEXPECTED_OK' ) . "\n";
wp_set_current_user( $acl_patient_uid );
$acl_patient_course = MHC_Doctor_Decisions::owned_course( $cid, $acl_patient_uid );
echo 'acl_patient_course=' . ( is_wp_error( $acl_patient_course ) ? $acl_patient_course->get_error_message() : 'UNEXPECTED_OK' ) . "\n";
// Print gate mirrors MHC_Print (non-admin path).
$print_other = MHC_Doctor_Decisions::owned_course( $cid, $other_uid );
$print_pat   = MHC_Doctor_Decisions::owned_course( $cid, $acl_patient_uid );
echo 'acl_print_other_doctor=' . ( is_wp_error( $print_other ) ? $print_other->get_error_message() : 'UNEXPECTED_OK' ) . "\n";
echo 'acl_print_patient=' . ( is_wp_error( $print_pat ) ? $print_pat->get_error_message() : 'UNEXPECTED_OK' ) . "\n";
wp_set_current_user( $owner_uid );
$acl_owner = MHC_Doctor_Decisions::owned_course( $cid, $owner_uid );
echo 'acl_owner_course=' . ( is_wp_error( $acl_owner ) ? $acl_owner->get_error_message() : 'OK' ) . "\n";
wp_set_current_user( $admin_uid );

// 5) Decision courses: clone patient into two temporary review courses.
$mk = static function ( string $tag ) use ( $wpdb, $ct, $patient_uid, $owner_doc_id, $now, $fill_slots ): int {
	$wpdb->insert(
		$ct,
		array(
			'club'            => 'bp',
			'number'          => 9000 + wp_rand( 1, 99 ),
			'patient_user_id' => $patient_uid,
			'doctor_id'       => $owner_doc_id,
			'source'          => 'link',
			'status'          => 'review',
			'price'           => 100000,
			'paid_amount'     => 100000,
			'created_at'      => $now,
			'updated_at'      => $now,
		)
	);
	$nid = (int) $wpdb->insert_id;
	$fill_slots( $nid, '1', 2 );
	echo "decision_course_{$tag}={$nid}\n";
	return $nid;
};
$cid_repeat = $mk( 'repeat' );
$cid_person = $mk( 'in_person' );
$cid_rx     = $mk( 'rx' );

wp_set_current_user( $owner_uid );
$rx_try = MHC_Doctor_Decisions::decide( $cid_rx, $owner_uid, array( 'decision' => 'rx', 'message' => 'should fail' ) );
echo 'rx_decide=' . ( is_wp_error( $rx_try ) ? ( 'ERR:' . $rx_try->get_error_message() ) : 'UNEXPECTED_OK' ) . "\n";
$rx_row = $wpdb->get_row( $wpdb->prepare( "SELECT status,decision FROM {$ct} WHERE id=%d", $cid_rx ), ARRAY_A ); // phpcs:ignore
echo 'rx_status_after=' . (string) ( $rx_row['status'] ?? '' ) . ' decision=' . (string) ( $rx_row['decision'] ?? '' ) . "\n";

$rep = MHC_Doctor_Decisions::decide( $cid_repeat, $owner_uid, array( 'decision' => 'repeat', 'message' => 'دو روز دیگر پایش کنید.' ) );
echo 'repeat_decide=' . ( is_wp_error( $rep ) ? $rep->get_error_message() : ( 'OK status=' . (string) ( $rep['status'] ?? '' ) ) ) . "\n";
$rep2 = MHC_Doctor_Decisions::decide( $cid_repeat, $owner_uid, array( 'decision' => 'repeat', 'message' => 'دوباره' ) );
echo 'repeat_double=' . ( is_wp_error( $rep2 ) ? ( 'ERR:' . $rep2->get_error_message() ) : 'UNEXPECTED_OK' ) . "\n";

$inp = MHC_Doctor_Decisions::decide( $cid_person, $owner_uid, array( 'decision' => 'in_person', 'message' => 'لطفاً حضوری بیایید.' ) );
echo 'in_person_decide=' . ( is_wp_error( $inp ) ? $inp->get_error_message() : ( 'OK status=' . (string) ( $inp['status'] ?? '' ) ) ) . "\n";
wp_set_current_user( $admin_uid );

$log = get_option( MHC_Sms::LOG_OPTION, array() );
$sms_bits = array();
if ( is_array( $log ) ) {
	foreach ( array_reverse( $log ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( ( $row['event'] ?? '' ) !== 'patient_decision_ready' ) {
			continue;
		}
		$sms_bits[] = (string) ( $row['body'] ?? $row['text'] ?? '' );
		if ( count( $sms_bits ) >= 2 ) {
			break;
		}
	}
}
echo 'sms_decision_1=' . ( $sms_bits[0] ?? '' ) . "\n";
echo 'sms_decision_2=' . ( $sms_bits[1] ?? '' ) . "\n";

// 6) Auto-seen FIRST (clock shift), then UI review_after courses so tick does not swallow them.
$wpdb->insert(
	$ct,
	array(
		'club'            => 'bp',
		'number'          => 9200 + wp_rand( 1, 99 ),
		'patient_user_id' => $patient_uid,
		'doctor_id'       => $owner_doc_id,
		'source'          => 'link',
		'status'          => 'review_after',
		'price'           => 100000,
		'paid_amount'     => 100000,
		'created_at'      => $now,
		'updated_at'      => gmdate( 'Y-m-d H:i:s', time() - ( 6 * DAY_IN_SECONDS ) ),
	)
);
$cid_auto = (int) $wpdb->insert_id;
$fill_slots( $cid_auto, '2', 8 );
echo "auto_seen_course={$cid_auto}\n";
if ( class_exists( 'MNS_Time', false ) && is_callable( array( 'MNS_Time', 'set_offset' ) ) ) {
	MNS_Time::set_offset( 5 * DAY_IN_SECONDS );
}
MHC_Doctor_Decisions::tick_auto_seen();
$auto_row = $wpdb->get_row( $wpdb->prepare( "SELECT status,updated_at FROM {$ct} WHERE id=%d", $cid_auto ), ARRAY_A ); // phpcs:ignore
echo 'auto_seen_status=' . (string) ( $auto_row['status'] ?? '' ) . "\n";
if ( class_exists( 'MNS_Time', false ) && is_callable( array( 'MNS_Time', 'set_offset' ) ) ) {
	MNS_Time::set_offset( 0 );
}
echo 'clock_restored=1 sms_mode=' . (string) MHC_Settings::get( 'sms_mode' ) . "\n";

// UI review_after (must stay review_after after tick).
$wpdb->insert(
	$ct,
	array(
		'club'            => 'bp',
		'number'          => 9100 + wp_rand( 1, 99 ),
		'patient_user_id' => $patient_uid,
		'doctor_id'       => $owner_doc_id,
		'source'          => 'link',
		'status'          => 'review_after',
		'price'           => 100000,
		'paid_amount'     => 100000,
		'created_at'      => MHC_Clock::now_utc(),
		'updated_at'      => MHC_Clock::now_utc(),
	)
);
$cid_ra = (int) $wpdb->insert_id;
$fill_slots( $cid_ra, '1', 10 );
$fill_slots( $cid_ra, '2', 3 );
echo "review_after_course={$cid_ra}\n";
$ra_row = $wpdb->get_row( $wpdb->prepare( "SELECT status FROM {$ct} WHERE id=%d", $cid_ra ), ARRAY_A ); // phpcs:ignore
echo 'review_after_status=' . (string) ( $ra_row['status'] ?? '' ) . "\n";

$wpdb->insert(
	$ct,
	array(
		'club'            => 'bp',
		'number'          => 9150 + wp_rand( 1, 99 ),
		'patient_user_id' => $patient_uid,
		'doctor_id'       => $owner_doc_id,
		'source'          => 'link',
		'status'          => 'review_after',
		'price'           => 100000,
		'paid_amount'     => 100000,
		'created_at'      => MHC_Clock::now_utc(),
		'updated_at'      => MHC_Clock::now_utc(),
	)
);
$cid_seen = (int) $wpdb->insert_id;
$fill_slots( $cid_seen, '2', 3 );
echo "seen_course={$cid_seen}\n";
wp_set_current_user( $owner_uid );
$seen = MHC_Doctor_Decisions::mark_seen( $cid_seen, $owner_uid );
echo 'seen_decide=' . ( is_wp_error( $seen ) ? $seen->get_error_message() : ( 'OK status=' . (string) ( $seen['status'] ?? '' ) ) ) . "\n";
wp_set_current_user( $admin_uid );

// Open monitoring course for field-icon CSS evidence (patient panel).
$wpdb->insert(
	$ct,
	array(
		'club'            => 'bp',
		'number'          => 9300 + wp_rand( 1, 99 ),
		'patient_user_id' => $patient_uid,
		'doctor_id'       => $owner_doc_id,
		'source'          => 'link',
		'status'          => 'monitoring',
		'price'           => 100000,
		'paid_amount'     => 100000,
		'start_hour'      => '8',
		'created_at'      => $now,
		'updated_at'      => $now,
	)
);
$cid_mon = (int) $wpdb->insert_id;
$now_ts = MHC_Clock::now();
$wpdb->insert(
	$st,
	array(
		'club'       => 'bp',
		'course_id'  => $cid_mon,
		'round'      => '1',
		'day'        => 1,
		'idx'        => 0,
		'due_at'     => gmdate( 'Y-m-d H:i:s', $now_ts - 300 ),
		'closes_at'  => gmdate( 'Y-m-d H:i:s', $now_ts + 2400 ),
		'status'     => 'open',
		'created_at' => $now,
		'updated_at' => $now,
	)
);
$mon_slots = MHC_Slots::for_course( $cid_mon, '1' );
$mon_open  = MHC_Slots::current_open( $mon_slots );
echo "monitor_course={$cid_mon} open=" . ( is_array( $mon_open ) ? '1' : '0' ) . "\n";

echo 'url_course=/bp-club/?mhc_panel=doctor&mhc_page=course&course=12\n';
echo 'url_review_after=/bp-club/?mhc_panel=doctor&mhc_page=course&course=' . $cid_ra . "\n";
echo 'url_print=' . MHC_Print::report_url( 12 ) . "\n";
echo 'url_dash=/bp-club/?mhc_panel=doctor&mhc_page=dashboard\n';
echo 'url_monitor=/bp-club/?mhc_panel=patient&mhc_page=course&course=' . $cid_mon . "\n";
echo "DONE\n";
