<?php
/**
 * One-shot Phase-06 seed. DELETE after use.
 * Put course 12 in review with known recorded values for average proof.
 */
require __DIR__ . '/wp-load.php';
if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'admin only' );
}
nocache_headers();
header( 'Content-Type: text/plain; charset=utf-8' );

if ( class_exists( 'MNS_Time', false ) ) {
	MNS_Time::set_offset( 0 );
}

global $wpdb;
$ct = MHC_DB::table( 'courses' );
$st = MHC_DB::table( 'slots' );
$cid = 12;
$now = MHC_Clock::now_utc();
$course = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
if ( ! $course ) {
	echo "no course\n";
	exit;
}
$wpdb->update( $ct, array( 'status' => 'review', 'updated_at' => $now ), array( 'id' => $cid ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$st} WHERE course_id=%d AND round=%s", $cid, '1' ) ); // phpcs:ignore

$tz = new DateTimeZone( MHC_Clock::tz() );
$base = ( new DateTimeImmutable( 'now', $tz ) )->modify( '-2 days' )->setTime( 8, 0, 0 );
$offsets = MHC_Slots::offsets();
$plan = array(
	array( 140, 90, 138, 88, 72 ), // day1 morning
	array( 150, 95, 148, 92, 80 ),
	null, // missed
	array( 130, 85, 128, 82, 70 ), // day1 night
	array( 142, 91, 140, 89, 74 ), // day2 morning
	array( 145, 93, 143, 90, 76 ),
	null,
	array( 128, 84, 126, 80, 68 ), // day2 night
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
			'round'      => '1',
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
$slots = MHC_Slots::for_course( $cid, '1' );
$summary = MHC_Reports::summarize( $slots );
echo "course={$cid} status=review slots=" . count( $slots ) . "\n";
echo 'morning_summary=' . (string) ( $summary['morning']['summary'] ?? '' ) . "\n";
echo 'night_summary=' . (string) ( $summary['night']['summary'] ?? '' ) . "\n";
echo 'missed_n=' . (int) ( $summary['missed_n'] ?? 0 ) . "\n";
echo 'high_n=' . (int) ( $summary['high_n'] ?? 0 ) . "\n";
echo 'doctor_id=' . (int) ( $course['doctor_id'] ?? 0 ) . "\n";
echo 'proof_morning_expected=141/89.5 (avg mornings (140+142)/2 / (90+91)/2 and arms averaged)' . "\n";
echo "url_patients=/bp-club/?mhc_panel=doctor&mhc_page=patients\n";
echo "url_course=/bp-club/?mhc_panel=doctor&mhc_page=course&course={$cid}\n";
echo 'url_print=' . MHC_Print::report_url( $cid ) . "\n";
echo 'sms_mode=' . (string) MHC_Settings::get( 'sms_mode' ) . "\n";
$doc_id = (int) ( $course['doctor_id'] ?? 0 );
$q = MHC_Doctor_Patients::query( $doc_id, 'all', '', 1, 20 );
echo 'list_total=' . (int) ( $q['total'] ?? 0 ) . ' rows=' . count( $q['rows'] ?? array() ) . "\n";
if ( ! empty( $q['rows'][0]['name'] ) ) {
	echo 'first=' . (string) $q['rows'][0]['name'] . ' status=' . (string) ( $q['rows'][0]['status'] ?? '' ) . "\n";
}
if ( $wpdb->last_error ) {
	echo 'db_err=' . $wpdb->last_error . "\n";
}
$patient_uid = (int) ( $course['patient_user_id'] ?? 0 );
$acl = MHC_Doctor_Decisions::owned_course( $cid, $patient_uid );
echo 'patient_acl=' . ( is_wp_error( $acl ) ? $acl->get_error_message() : 'UNEXPECTED_OK' ) . "\n";
$missing = MHC_Doctor_Decisions::owned_course( 99999, (int) get_current_user_id() );
echo 'missing_acl=' . ( is_wp_error( $missing ) ? $missing->get_error_message() : 'UNEXPECTED_OK' ) . "\n";
