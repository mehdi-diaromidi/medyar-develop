<?php
/**
 * One-shot Phase-05 v2 seed. DELETE after use.
 * - Reset clock, rebuild course 12 slots for tomorrow 08:00, jump to 08:05.
 * - Purge course-12 SMS log rows so reminder count is clean.
 * - Ensure scheduling course for P-06 today-disabled.
 * - Ensure intake-status course with copied intake for P-05 readonly.
 */
require __DIR__ . '/wp-load.php';
if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'admin only' );
}
nocache_headers();
header( 'Content-Type: text/plain; charset=utf-8' );
header( 'Cache-Control: no-store' );

if ( isset( $_GET['count'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$cid = 12;
	$log = get_option( MHC_Sms::LOG_OPTION, array() );
	$rem = $closed = $doc = 0;
	$samples = array();
	if ( is_array( $log ) ) {
		foreach ( $log as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$event = (string) ( $row['event'] ?? '' );
			$body  = (string) ( $row['body'] ?? '' );
			$url   = '';
			if ( isset( $row['vars'] ) && is_array( $row['vars'] ) ) {
				$url = (string) ( $row['vars']['url'] ?? '' );
			}
			$hit = ( false !== strpos( $body, 'course=' . $cid ) ) || ( false !== strpos( $url, 'course=' . $cid ) );
			if ( ! $hit && 'doctor_report_ready' !== $event ) {
				continue;
			}
			if ( 'patient_slot_reminder' === $event && $hit ) {
				++$rem;
				if ( count( $samples ) < 3 ) {
					$samples[] = array( $event, (string) ( $row['time'] ?? '' ), $url );
				}
			} elseif ( 'patient_monitoring_closed' === $event && $hit ) {
				++$closed;
			} elseif ( 'doctor_report_ready' === $event ) {
				// Body has no course id; count only since last purge marker if present.
				++$doc;
			}
		}
	}
	echo "reminders12={$rem}\nclosed12={$closed}\ndoctorReady={$doc}\nsms_mode=" . (string) MHC_Settings::get( 'sms_mode' ) . "\n";
	echo 'samples=' . wp_json_encode( $samples, JSON_UNESCAPED_UNICODE ) . "\n";
	exit;
}

/**
 * REST reject evidence via rest_do_request (bypasses edge WAF that returns HTML 400 on browser fetch).
 * Builds a throwaway monitoring course with one recorded + one open slot.
 */
if ( isset( $_GET['rest_probe'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$uid = get_current_user_id();
	global $wpdb;
	$ct  = MHC_DB::table( 'courses' );
	$st  = MHC_DB::table( 'slots' );
	$now = MHC_Clock::now_utc();
	$src = $wpdb->get_row( 'SELECT * FROM ' . $ct . ' WHERE id=12', ARRAY_A ); // phpcs:ignore
	$did = (int) ( $src['doctor_id'] ?? 0 );
	$wpdb->insert(
		$ct,
		array(
			'club'            => 'bp',
			'patient_user_id' => $uid,
			'doctor_id'       => $did,
			'status'          => 'monitoring',
			'created_at'      => $now,
			'updated_at'      => $now,
		),
		array( '%s', '%d', '%d', '%s', '%s', '%s' )
	);
	$probe_cid = (int) $wpdb->insert_id;
	$tz   = new DateTimeZone( MHC_Clock::tz() );
	$base = ( new DateTimeImmutable( '@' . MHC_Clock::now() ) )->setTimezone( $tz );
	$due1 = $base->modify( '-2 hours' );
	$cl1  = $due1->modify( '+30 minutes' );
	$due2 = $base->modify( '-5 minutes' );
	$cl2  = $due2->modify( '+30 minutes' );
	$wpdb->insert(
		$st,
		array(
			'club'       => 'bp',
			'course_id'  => $probe_cid,
			'round'      => '1',
			'day'        => 1,
			'idx'        => 0,
			'due_at'     => $due1->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'closes_at'  => $cl1->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'status'     => 'recorded',
			'r_sys'      => 120,
			'r_dia'      => 80,
			'l_sys'      => 118,
			'l_dia'      => 78,
			'pulse'      => 70,
			'recorded_at'=> $now,
			'created_at' => $now,
			'updated_at' => $now,
		)
	);
	$recorded_id = (int) $wpdb->insert_id;
	$wpdb->insert(
		$st,
		array(
			'club'       => 'bp',
			'course_id'  => $probe_cid,
			'round'      => '1',
			'day'        => 1,
			'idx'        => 1,
			'due_at'     => $due2->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'closes_at'  => $cl2->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'status'     => 'open',
			'created_at' => $now,
			'updated_at' => $now,
		)
	);
	$open_id = (int) $wpdb->insert_id;
	// Past-window waiting slot.
	$due3 = $base->modify( '-3 hours' );
	$cl3  = $due3->modify( '+30 minutes' );
	$wpdb->insert(
		$st,
		array(
			'club'       => 'bp',
			'course_id'  => $probe_cid,
			'round'      => '1',
			'day'        => 1,
			'idx'        => 2,
			'due_at'     => $due3->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'closes_at'  => $cl3->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'status'     => 'waiting',
			'created_at' => $now,
			'updated_at' => $now,
		)
	);
	$past_id = (int) $wpdb->insert_id;

	$run = static function ( int $slot_id, array $body ) {
		$req = new WP_REST_Request( 'POST', '/' . MHC_REST::NS . '/slots/' . $slot_id . '/record' );
		$req->set_header( 'Content-Type', 'application/json' );
		$req->set_body( wp_json_encode( $body ) );
		foreach ( $body as $k => $v ) {
			$req->set_param( $k, $v );
		}
		$res  = rest_do_request( $req );
		$data = $res->get_data();
		return array(
			'status' => (int) $res->get_status(),
			'body'   => $data,
		);
	};
	$base_body = array(
		'states'         => array( 'rest' ),
		'symptoms'       => array( 'none' ),
		'symptom_other'  => '',
		'note'           => '',
		'r_sys'          => 140,
		'r_dia'          => 88,
		'l_sys'          => 136,
		'l_dia'          => 86,
		'pulse'          => 74,
	);
	$out = array(
		'probe_course'   => $probe_cid,
		'fields_range'   => $run( $open_id, array_merge( $base_body, array( 'r_sys' => 10 ) ) ),
		'fields_order'   => $run( $open_id, array_merge( $base_body, array( 'r_sys' => 80, 'r_dia' => 90 ) ) ),
		'duplicate'      => $run( $recorded_id, $base_body ),
		'out_of_window'  => $run( $past_id, $base_body ),
	);
	// Cleanup throwaway course+slots (test only).
	$wpdb->delete( $st, array( 'course_id' => $probe_cid ) );
	$wpdb->delete( $ct, array( 'id' => $probe_cid ) );
	echo wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	exit;
}

/**
 * Mid-state course 12 for full P-07 shot: mix recorded/missed/open + chart bridges.
 * Does not touch SMS log.
 */
if ( isset( $_GET['mid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	global $wpdb;
	$ct  = MHC_DB::table( 'courses' );
	$st  = MHC_DB::table( 'slots' );
	$cid = 12;
	$course = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
	if ( ! $course ) {
		echo "no course 12\n";
		exit;
	}
	$now_utc = MHC_Clock::now_utc();
	$wpdb->update( $ct, array( 'status' => 'monitoring', 'updated_at' => $now_utc ), array( 'id' => $cid ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$st} WHERE course_id=%d AND round=%s", $cid, '1' ) ); // phpcs:ignore
	$tz    = new DateTimeZone( MHC_Clock::tz() );
	$now   = ( new DateTimeImmutable( '@' . MHC_Clock::now() ) )->setTimezone( $tz );
	$start = $now->modify( '+1 day' )->setTime( 8, 0, 0 );
	$offsets = MHC_Slots::offsets();
	$win     = MHC_Slots::window_minutes();
	// Pattern: R, R, M, R, open(current), waiting...
	$plan = array( 'recorded', 'recorded', 'missed', 'recorded', 'open', 'waiting', 'waiting', 'waiting' );
	$n = 0;
	for ( $day = 1; $day <= 2; $day++ ) {
		$day_base = $start->modify( '+' . ( $day - 1 ) . ' day' );
		foreach ( $offsets as $idx => $hours ) {
			$due_local = $day_base->modify( '+' . (int) $hours . ' hours' );
			$closes_l  = $due_local->modify( '+' . $win . ' minutes' );
			$status    = $plan[ $n ] ?? 'waiting';
			$row       = array(
				'club'       => 'bp',
				'course_id'  => $cid,
				'round'      => '1',
				'day'        => $day,
				'idx'        => (int) $idx,
				'due_at'     => $due_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'closes_at'  => $closes_l->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'status'     => $status,
				'created_at' => $now_utc,
				'updated_at' => $now_utc,
			);
			if ( 'recorded' === $status ) {
				$row['r_sys']       = 140 + $n;
				$row['r_dia']       = 88;
				$row['l_sys']       = 136 + $n;
				$row['l_dia']       = 86;
				$row['pulse']       = 74 + $n;
				$row['recorded_at'] = $now_utc;
				$row['states']      = wp_json_encode( array( 'rest' ), JSON_UNESCAPED_UNICODE );
				$row['symptoms']    = wp_json_encode( array( 'none' ), JSON_UNESCAPED_UNICODE );
			}
			$wpdb->insert( $st, $row );
			++$n;
		}
	}
	// Jump clock into open slot (plan[4] = day 2 first offset = 08:00).
	$open_due = $start->modify( '+1 day' )->setTime( 8, 0, 0 );
	if ( class_exists( 'MNS_Time', false ) ) {
		$target = $open_due->getTimestamp() + 5 * MINUTE_IN_SECONDS;
		MNS_Time::set_offset( $target - time() );
		echo 'clock_jumped_to=' . $open_due->modify( '+5 minutes' )->format( 'Y-m-d H:i' ) . "\n";
	}
	echo "mid_seed course={$cid} slots={$n}\n";
	echo "url_monitor=/bp-club/?mhc_panel=patient&mhc_page=course&course={$cid}\n";
	exit;
}

if ( class_exists( 'MNS_Time', false ) && is_callable( array( 'MNS_Time', 'set_offset' ) ) ) {
	MNS_Time::set_offset( 0 );
	echo "clock_reset=1\n";
}

global $wpdb;
$ct = MHC_DB::table( 'courses' );
$st = MHC_DB::table( 'slots' );
$it = MHC_DB::table( 'intakes' );
$cid = 12;
$course = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ct} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
if ( ! $course ) {
	echo "no course 12\n";
	exit;
}

$now_utc = MHC_Clock::now_utc();
$wpdb->update( $ct, array( 'status' => 'monitoring', 'updated_at' => $now_utc ), array( 'id' => $cid ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$st} WHERE course_id=%d AND round=%s", $cid, '1' ) ); // phpcs:ignore

$tz    = new DateTimeZone( MHC_Clock::tz() );
$now   = ( new DateTimeImmutable( '@' . MHC_Clock::now() ) )->setTimezone( $tz );
$start = $now->modify( '+1 day' )->setTime( 8, 0, 0 );
$offsets = MHC_Slots::offsets();
$win     = MHC_Slots::window_minutes();
$n = 0;
for ( $day = 1; $day <= 2; $day++ ) {
	$day_base = $start->modify( '+' . ( $day - 1 ) . ' day' );
	foreach ( $offsets as $idx => $hours ) {
		$due_local = $day_base->modify( '+' . (int) $hours . ' hours' );
		$closes_l  = $due_local->modify( '+' . $win . ' minutes' );
		$wpdb->insert(
			$st,
			array(
				'club'       => 'bp',
				'course_id'  => $cid,
				'round'      => '1',
				'day'        => $day,
				'idx'        => (int) $idx,
				'due_at'     => $due_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'closes_at'  => $closes_l->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'status'     => 'waiting',
				'created_at' => $now_utc,
				'updated_at' => $now_utc,
			),
			array( '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		++$n;
	}
}
if ( class_exists( 'MNS_Time', false ) ) {
	$target = $start->getTimestamp() + 5 * MINUTE_IN_SECONDS;
	MNS_Time::set_offset( $target - time() );
	echo 'clock_jumped_to=' . $start->modify( '+5 minutes' )->format( 'Y-m-d H:i' ) . "\n";
}
echo "reslot course {$cid} slots={$n}\n";

// Purge course-12 SMS noise so acceptance can count exactly 8 reminders.
$log = get_option( MHC_Sms::LOG_OPTION, array() );
if ( is_array( $log ) ) {
	$kept = array();
	$purged = 0;
	foreach ( $log as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$event = (string) ( $row['event'] ?? '' );
		$body  = (string) ( $row['body'] ?? '' );
		$url   = '';
		if ( isset( $row['vars'] ) && is_array( $row['vars'] ) ) {
			$url = (string) ( $row['vars']['url'] ?? '' );
		}
		$hit = ( false !== strpos( $body, 'course=' . $cid ) ) || ( false !== strpos( $url, 'course=' . $cid ) );
		if ( $hit && in_array( $event, array( 'patient_slot_reminder', 'patient_monitoring_closed', 'doctor_report_ready' ), true ) ) {
			++$purged;
			continue;
		}
		$kept[] = $row;
	}
	update_option( MHC_Sms::LOG_OPTION, $kept, false );
	echo "sms_purged={$purged}\n";
}

// Scheduling course for P-06 (same patient).
$uid = (int) ( $course['patient_user_id'] ?? 0 );
$did = (int) ( $course['doctor_id'] ?? 0 );
$sched = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$ct} WHERE patient_user_id=%d AND status='scheduling' ORDER BY id DESC LIMIT 1", $uid ) ); // phpcs:ignore
if ( ! $sched ) {
	$wpdb->insert(
		$ct,
		array(
			'club'            => 'bp',
			'patient_user_id' => $uid,
			'doctor_id'       => $did,
			'status'          => 'scheduling',
			'created_at'      => $now_utc,
			'updated_at'      => $now_utc,
		),
		array( '%s', '%d', '%d', '%s', '%s', '%s' )
	);
	$sched = (int) $wpdb->insert_id;
	echo "created scheduling course {$sched}\n";
} else {
	echo "scheduling course {$sched}\n";
}

// Intake readonly course: status=intake with intake row copied from course 12.
$src_intake = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$it} WHERE course_id=%d LIMIT 1", $cid ), ARRAY_A ); // phpcs:ignore
$intake_cid = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT c.id FROM {$ct} c INNER JOIN {$it} i ON i.course_id=c.id WHERE c.patient_user_id=%d AND c.status='intake' ORDER BY c.id DESC LIMIT 1",
		$uid
	)
); // phpcs:ignore
if ( ! $intake_cid ) {
	$wpdb->insert(
		$ct,
		array(
			'club'            => 'bp',
			'patient_user_id' => $uid,
			'doctor_id'       => $did,
			'status'          => 'intake',
			'created_at'      => $now_utc,
			'updated_at'      => $now_utc,
		),
		array( '%s', '%d', '%d', '%s', '%s', '%s' )
	);
	$intake_cid = (int) $wpdb->insert_id;
	echo "created intake course {$intake_cid}\n";
} else {
	echo "intake course {$intake_cid}\n";
}
$has_intake = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$it} WHERE course_id=%d", $intake_cid ) ); // phpcs:ignore
if ( ! $has_intake && is_array( $src_intake ) ) {
	$wpdb->insert(
		$it,
		array(
			'club'         => 'bp',
			'course_id'    => $intake_cid,
			'data'         => (string) ( $src_intake['data'] ?? '{}' ),
			'submitted_at' => $now_utc,
			'created_at'   => $now_utc,
			'updated_at'   => $now_utc,
		),
		array( '%s', '%d', '%s', '%s', '%s', '%s' )
	);
	echo "copied_intake=1\n";
} elseif ( ! $has_intake ) {
	$wpdb->insert(
		$it,
		array(
			'club'         => 'bp',
			'course_id'    => $intake_cid,
			'data'         => wp_json_encode(
				array(
					'height_cm'       => 170,
					'weight_kg'       => 70,
					'bmi'             => 24.2,
					'conditions'      => array( 'diabetes' ),
					'symptoms'        => array(),
					'meds'            => array(),
					'hx_diagnosed'    => 1,
					'hx_on_meds'      => 0,
					'hx_hospitalized' => 0,
					'notes'           => 'v2 readonly seed',
				),
				JSON_UNESCAPED_UNICODE
			),
			'submitted_at' => $now_utc,
			'created_at'   => $now_utc,
			'updated_at'   => $now_utc,
		),
		array( '%s', '%d', '%s', '%s', '%s', '%s' )
	);
	echo "seeded_intake=1\n";
}

echo 'token=' . time() . "\n";
echo "url_monitor=/bp-club/?mhc_panel=patient&mhc_page=course&course={$cid}\n";
echo "url_sched=/bp-club/?mhc_panel=patient&mhc_page=course&course={$sched}\n";
echo "url_intake=/bp-club/?mhc_panel=patient&mhc_page=course&course={$intake_cid}\n";
echo "sms_mode=" . (string) MHC_Settings::get( 'sms_mode' ) . "\n";
