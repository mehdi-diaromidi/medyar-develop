<?php
/**
 * Phase-07 one-shot seed. DELETE after use. Admin only.
 */
require __DIR__ . '/wp-load.php';
if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'admin only' );
}
nocache_headers();
header( 'Content-Type: text/plain; charset=utf-8' );

MHC_Settings::set( 'sms_mode', 'log_only' );

global $wpdb;
$ct  = MHC_DB::table( 'courses' );
$st  = MHC_DB::table( 'slots' );
$rx  = MHC_DB::table( 'prescriptions' );
$now = MHC_Clock::now_utc();

$cid    = 12;
$course = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
if ( ! $course ) {
	echo "no course 12\n";
	exit;
}

$dump_only = isset( $_GET['dump'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$action    = isset( $_GET['action'] ) ? sanitize_key( (string) $_GET['action'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

if ( 'restore_clock' === $action ) {
	if ( class_exists( 'MNS_Time', false ) && is_callable( array( 'MNS_Time', 'set_offset' ) ) ) {
		MNS_Time::set_offset( 0 );
	}
	echo "clock_offset=0\n";
	echo "ok\n";
	exit;
}

if ( 'clock' === $action ) {
	$hhmm = isset( $_GET['hhmm'] ) ? (string) $_GET['hhmm'] : '08:00'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$hhmm = preg_match( '/^\d{1,2}:\d{2}$/', $hhmm ) ? $hhmm : '08:00';
	$mode = isset( $_GET['mode'] ) ? sanitize_key( (string) $_GET['mode'] ) : 'before'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tz   = new DateTimeZone( MHC_Clock::tz() );
	$now_local = new DateTimeImmutable( 'now', $tz );
	list( $h, $m ) = array_map( 'intval', explode( ':', $hhmm ) );
	$target = $now_local->setTime( $h, $m, 0 );
	if ( 'before' === $mode ) {
		$target = $target->modify( '-30 minutes' );
	} else {
		$target = $target->modify( '+30 minutes' );
	}
	$offset = $target->getTimestamp() - $now_local->getTimestamp();
	if ( class_exists( 'MNS_Time', false ) && is_callable( array( 'MNS_Time', 'set_offset' ) ) ) {
		MNS_Time::set_offset( $offset );
	}
	echo 'clock_mode=' . $mode . "\n";
	echo 'clock_target=' . $target->format( 'Y-m-d H:i:s' ) . "\n";
	echo 'clock_offset=' . $offset . "\n";
	echo 'mhc_now=' . gmdate( 'Y-m-d H:i:s', MHC_Clock::now() ) . " UTC\n";
	echo "ok\n";
	exit;
}

if ( 'sms' === $action ) {
	$all = get_option( MHC_SMS::LOG_OPTION, array() );
	if ( ! is_array( $all ) ) {
		$all = array();
	}
	$want = isset( $_GET['event'] ) ? sanitize_key( (string) $_GET['event'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$n    = 0;
	foreach ( array_reverse( $all ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$ev = (string) ( $row['event'] ?? $row['key'] ?? '' );
		if ( $want && $ev !== $want ) {
			continue;
		}
		++$n;
		echo '--- event=' . $ev . " ---\n";
		echo (string) ( $row['text'] ?? $row['body'] ?? $row['message'] ?? '' ) . "\n";
		if ( $n >= 8 ) {
			break;
		}
	}
	echo 'sms_rows=' . $n . "\n";
	echo 'sms_mode=' . (string) MHC_Settings::get( 'sms_mode' ) . "\n";
	echo "ok\n";
	exit;
}

if ( 'acl' === $action ) {
	$other   = isset( $_GET['uid'] ) ? absint( $_GET['uid'] ) : 83; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$row     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
	$patient = (int) ( $row['patient_user_id'] ?? 0 );
	$doc_id  = (int) ( $row['doctor_id'] ?? 0 );
	$doc_uid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE id=%d', $doc_id ) ); // phpcs:ignore
	$allowed = ( $other === $patient ) || ( $other === $doc_uid ) || user_can( $other, 'manage_options' );
	echo 'acl_uid=' . $other . "\n";
	echo 'acl_rx=' . ( $allowed ? 'ALLOWED' : 'DENIED' ) . "\n";
	echo 'patient_uid=' . $patient . "\n";
	echo 'doctor_uid=' . $doc_uid . "\n";
	echo "ok\n";
	exit;
}

if ( 'close_r2' === $action ) {
	$past = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() - HOUR_IN_SECONDS );
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$st} SET status='recorded', r_sys=130, r_dia=85, l_sys=128, l_dia=82, pulse=70, states=%s, recorded_at=%s, closes_at=%s, updated_at=%s WHERE course_id=%d AND round='2' AND status IN ('waiting','open','missed')", // phpcs:ignore
			'["rest","med_taken"]',
			$now,
			$past,
			$now,
			$cid
		)
	);
	// Force last closes_at in the past so tick closes course.
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$st} SET closes_at=%s, updated_at=%s WHERE course_id=%d AND round='2'", // phpcs:ignore
			$past,
			$now,
			$cid
		)
	);
	MHC_Cron::tick();
	$fresh = $wpdb->get_row( $wpdb->prepare( "SELECT status FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
	echo 'status_after_tick=' . (string) ( $fresh['status'] ?? '' ) . "\n";
	echo "ok\n";
	exit;
}

if ( 'close_repeat' === $action ) {
	$past = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() - HOUR_IN_SECONDS );
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$st} SET status='recorded', r_sys=125, r_dia=80, l_sys=124, l_dia=78, pulse=68, states=%s, recorded_at=%s, closes_at=%s, updated_at=%s WHERE course_id=%d AND round LIKE 'r%%' AND status IN ('waiting','open','missed','recorded')", // phpcs:ignore
			'["rest"]',
			$now,
			$past,
			$now,
			$cid
		)
	);
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$st} SET closes_at=%s WHERE course_id=%d AND round LIKE 'r%%'", // phpcs:ignore
			$past,
			$cid
		)
	);
	MHC_Cron::tick();
	$fresh = $wpdb->get_row( $wpdb->prepare( "SELECT status FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
	echo 'status_after_tick=' . (string) ( $fresh['status'] ?? '' ) . "\n";
	echo "ok\n";
	exit;
}

if ( 'force_remind' === $action ) {
	$days = (int) MHC_Settings::get( 'phase2_reminder_days' );
	$old  = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() - ( ( $days + 1 ) * DAY_IN_SECONDS ) );
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$ct} SET status='prescribed', phase2_reminded_at=NULL, decided_at=%s, updated_at=%s WHERE id=%d", // phpcs:ignore
			$old,
			$now,
			$cid
		)
	);
	MHC_Cron::tick();
	MHC_Cron::tick();
	$fresh = $wpdb->get_row( $wpdb->prepare( "SELECT phase2_reminded_at,status FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
	echo 'phase2_reminded_at=' . (string) ( $fresh['phase2_reminded_at'] ?? '' ) . "\n";
	echo 'status=' . (string) ( $fresh['status'] ?? '' ) . "\n";
	echo "ok\n";
	exit;
}

if ( 'seed_suggest' === $action ) {
	// Ensure doctor has at least one historical rx name for datalist (on another course if possible).
	$other = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$ct} WHERE doctor_id=%d AND id<>%d ORDER BY id ASC LIMIT 1", // phpcs:ignore
			(int) ( $course['doctor_id'] ?? 0 ),
			$cid
		)
	);
	$target = $other > 0 ? $other : $cid;
	$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM {$rx} WHERE course_id=%d", $target ) ); // phpcs:ignore
	if ( $exists < 1 ) {
		$wpdb->insert(
			$rx,
			array(
				'club'          => 'bp',
				'course_id'     => $target,
				'number'        => 'MDY-1405-99999',
				'items'         => wp_json_encode(
					array(
						array(
							'name_en'  => 'Losartan 50 mg',
							'name_fa'  => 'لوزارتان',
							'dose'     => '50 mg',
							'route'    => 'oral',
							'freq'     => '1d',
							'time'     => 'morning',
							'duration' => '۳ ماه',
							'note'     => '',
						),
					),
					JSON_UNESCAPED_UNICODE
				),
				'tracking_code' => '00000',
				'valid_until'   => '2027-01-01',
				'message'       => 'history',
				'created_at'    => $now,
				'updated_at'    => $now,
			)
		);
		echo 'suggest_seeded_course=' . $target . "\n";
	} else {
		echo 'suggest_already=' . $target . "\n";
	}
	if ( $target === $cid ) {
		// Keep form usable: move history row off course 12 if that was the only option.
		$alt = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$ct} WHERE doctor_id=%d AND id<>%d ORDER BY id DESC LIMIT 1", // phpcs:ignore
				(int) ( $course['doctor_id'] ?? 0 ),
				$cid
			)
		);
		if ( $alt > 0 ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$rx} SET course_id=%d WHERE course_id=%d AND number=%s", $alt, $cid, 'MDY-1405-99999' ) ); // phpcs:ignore
			echo 'suggest_moved_to=' . $alt . "\n";
		}
	}
	echo "ok\n";
	exit;
}

if ( 'double_rx' === $action ) {
	// Keep existing rx row; put course back to review so both guards are exercised.
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$ct} SET status='review', decision=NULL, decided_at=NULL, updated_at=%s WHERE id=%d", // phpcs:ignore
			$now,
			$cid
		)
	);
	$dt   = MHC_DB::table( 'doctors' );
	$doc  = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$dt} WHERE id=%d", (int) ( $course['doctor_id'] ?? 0 ) ), ARRAY_A ); // phpcs:ignore
	$duid = (int) ( $doc['user_id'] ?? 0 );
	$r    = MHC_Prescriptions::create(
		$cid,
		$duid,
		array(
			'items'         => array(
				array(
					'name_en'  => 'Amlodipine',
					'dose'     => '5 mg',
					'route'    => 'oral',
					'freq'     => '1d',
					'time'     => 'morning',
					'duration' => '1',
				),
			),
			'tracking_code' => '999',
			'valid_until'   => '1405/12/01',
			'message'       => 'x',
		)
	);
	if ( is_wp_error( $r ) ) {
		echo "double_rx=REJECTED\n";
		echo 'code=' . $r->get_error_code() . "\n";
		echo 'msg=' . $r->get_error_message() . "\n";
	} else {
		echo "double_rx=ALLOWED_BUG\n";
	}
	echo "ok\n";
	exit;
}

if ( 'set_repeat' === $action ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$st} WHERE course_id=%d AND round LIKE 'r%%'", $cid ) ); // phpcs:ignore
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$ct} SET status='repeat_pending', decision='repeat', doctor_message=%s, decided_at=%s, updated_at=%s WHERE id=%d", // phpcs:ignore
			'دو روز دیگر فشار بگیرید.',
			$now,
			$now,
			$cid
		)
	);
	echo "status=repeat_pending\n";
	echo "ok\n";
	exit;
}

if ( 'reset' === $action || ( ! $dump_only && '' === $action && ! isset( $_GET['create'] ) && ! isset( $_GET['open'] ) ) ) { // phpcs:ignore
	if ( class_exists( 'MNS_Time', false ) && is_callable( array( 'MNS_Time', 'set_offset' ) ) ) {
		MNS_Time::set_offset( 0 );
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$rx} WHERE course_id=%d", $cid ) ); // phpcs:ignore
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$st} WHERE course_id=%d AND round IN ('2','r1','r2','r3')", $cid ) ); // phpcs:ignore

	$has_r1 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM {$st} WHERE course_id=%d AND round='1'", $cid ) ); // phpcs:ignore
	if ( $has_r1 < 8 ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$st} WHERE course_id=%d AND round='1'", $cid ) ); // phpcs:ignore
		$tz      = new DateTimeZone( MHC_Clock::tz() );
		$base    = ( new DateTimeImmutable( 'now', $tz ) )->modify( '-2 days' )->setTime( 8, 0, 0 );
		$offsets = MHC_Slots::offsets();
		$n       = 0;
		for ( $day = 1; $day <= 2; $day++ ) {
			$day_base = $base->modify( '+' . ( $day - 1 ) . ' day' );
			foreach ( $offsets as $idx => $hours ) {
				$due = $day_base->modify( '+' . (int) $hours . ' hours' );
				$wpdb->insert(
					$st,
					array(
						'club'        => 'bp',
						'course_id'   => $cid,
						'round'       => '1',
						'day'         => $day,
						'idx'         => (int) $idx,
						'due_at'      => $due->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
						'closes_at'   => $due->modify( '+30 minutes' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
						'status'      => 'recorded',
						'r_sys'       => 140 + $n,
						'r_dia'       => 90,
						'l_sys'       => 138 + $n,
						'l_dia'       => 88,
						'pulse'       => 72,
						'recorded_at' => $now,
						'states'      => '["rest"]',
						'symptoms'    => '["none"]',
						'created_at'  => $now,
						'updated_at'  => $now,
					)
				);
				++$n;
			}
		}
	} else {
		// Ensure recorded values for averages.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$st} SET status='recorded', r_sys=140, r_dia=90, l_sys=138, l_dia=88, pulse=72 WHERE course_id=%d AND round='1' AND (r_sys IS NULL OR r_sys=0)", // phpcs:ignore
				$cid
			)
		);
	}

	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$ct} SET status=%s, decision=NULL, doctor_message=NULL, decided_at=NULL, phase2_reminded_at=NULL, start_hour=%s, updated_at=%s WHERE id=%d", // phpcs:ignore
			'review',
			'08:00',
			$now,
			$cid
		)
	);
}

echo "course={$cid}\n";
echo 'status=' . (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$ct} WHERE id=%d", $cid ) ) . "\n"; // phpcs:ignore
echo 'patient=' . (int) ( $course['patient_user_id'] ?? 0 ) . "\n";
echo 'doctor_id=' . (int) ( $course['doctor_id'] ?? 0 ) . "\n";
echo 'rx_count=' . (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM {$rx} WHERE course_id=%d", $cid ) ) . "\n"; // phpcs:ignore
echo 'r1_slots=' . (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM {$st} WHERE course_id=%d AND round='1'", $cid ) ) . "\n"; // phpcs:ignore

if ( isset( $_GET['create'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$dt  = MHC_DB::table( 'doctors' );
	$doc = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$dt} WHERE id=%d", (int) ( $course['doctor_id'] ?? 0 ) ), ARRAY_A ); // phpcs:ignore
	$duid = (int) ( $doc['user_id'] ?? 0 );
	$r    = MHC_Prescriptions::create(
		$cid,
		$duid,
		array(
			'items'         => array(
				array(
					'name_en'  => 'Losartan 50 mg',
					'name_fa'  => 'لوزارتان ۵۰ میلی‌گرم',
					'dose'     => '50 mg',
					'route'    => 'oral',
					'freq'     => '1d',
					'time'     => 'morning',
					'duration' => '۳ ماه · ۹۰ عدد',
					'note'     => 'کنترل فشار خون',
				),
				array(
					'name_en'  => 'Bisoprolol 5 mg',
					'name_fa'  => 'بیسوپرولول ۵ میلی‌گرم',
					'dose'     => '5 mg',
					'route'    => 'oral',
					'freq'     => '1d',
					'time'     => 'morning',
					'duration' => '۳ ماه · ۹۰ عدد',
					'note'     => 'کنترل ضربان',
				),
			),
			'tracking_code' => '48273',
			'valid_until'   => '1405/12/14',
			'message'       => 'از فردا صبح لوزارتان را شروع کنید.',
		)
	);
	if ( is_wp_error( $r ) ) {
		echo 'create_err=' . $r->get_error_message() . "\n";
	} else {
		echo 'create_ok=' . (string) ( $r['prescription']['number'] ?? '' ) . "\n";
		echo 'status_after=' . (string) ( $r['course']['status'] ?? '' ) . "\n";
	}
}

if ( isset( $_GET['open'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$due    = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() - 60 );
	$closes = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() + 20 * MINUTE_IN_SECONDS );
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$st} SET due_at=%s, closes_at=%s, status='open', updated_at=%s WHERE course_id=%d AND round='2' AND day=1 AND idx=0 LIMIT 1", // phpcs:ignore
			$due,
			$closes,
			$now,
			$cid
		)
	);
	echo "opened_slot=1\n";
}

if ( $dump_only || isset( $_GET['dump'] ) ) { // phpcs:ignore
	$fresh = $wpdb->get_row( $wpdb->prepare( "SELECT status,start_hour FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
	echo 'status_now=' . (string) ( $fresh['status'] ?? '' ) . "\n";
	echo 'start_hour=' . (string) ( $fresh['start_hour'] ?? '' ) . "\n";
	$round = isset( $_GET['round'] ) ? sanitize_text_field( (string) $_GET['round'] ) : '2'; // phpcs:ignore
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT round,day,idx,status,due_at FROM {$st} WHERE course_id=%d AND round=%s ORDER BY day,idx,id", // phpcs:ignore
			$cid,
			$round
		),
		ARRAY_A
	);
	echo 'round=' . $round . "\n";
	echo 'slot_count=' . count( (array) $rows ) . "\n";
	$pattern = array();
	foreach ( (array) $rows as $row ) {
		$day = (int) ( $row['day'] ?? 0 );
		$idx = (int) ( $row['idx'] ?? 0 );
		$pattern[ $day ][] = $idx;
		$local = MHC_Slots::utc_to_tehran( (string) ( $row['due_at'] ?? '' ) );
		$hm    = $local ? $local->format( 'Y-m-d H:i' ) : '';
		echo "slot day={$day} idx={$idx} status={$row['status']} due={$hm}\n";
	}
	echo 'pattern=' . wp_json_encode( $pattern ) . "\n";
	if ( '2' === $round ) {
		$expected = array( 1 => array( 0, 1, 2, 3 ), 2 => array( 0, 2, 3 ), 3 => array( 0, 3 ), 4 => array( 0 ) );
		echo 'pattern_ok=' . ( $pattern === $expected ? '1' : '0' ) . "\n";
	}
}

echo "ok\n";
