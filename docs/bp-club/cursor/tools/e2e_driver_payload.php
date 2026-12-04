$scenario = isset($_GET['scenario']) ? sanitize_key((string) $_GET['scenario']) : 'all';

$out = array(
	'scenario' => $scenario,
	'time_utc' => gmdate('c'),
);

$p10_trace = array();

function p10_trace_add( string $step, array $extra = array() ): void {
	global $p10_trace;
	$p10_trace[] = array_merge(
		array(
			'step' => $step,
			't'    => microtime( true ),
			'mem'  => memory_get_usage( true ),
		),
		$extra
	);
	update_option( 'mhc_p10_trace', $p10_trace, false );
}

register_shutdown_function(
	static function () {
		$e = error_get_last();
		if ( is_array( $e ) && in_array( (int) ( $e['type'] ?? 0 ), array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			p10_trace_add(
				'fatal',
				array(
					'type' => (int) $e['type'],
					'msg'  => (string) $e['message'],
					'file' => basename( (string) $e['file'] ),
					'line' => (int) $e['line'],
				)
			);
		}
	}
);

if ( ! function_exists( 'rest_do_request' ) || ! class_exists( 'MHC_DB' ) ) {
	echo wp_json_encode( array( 'ok' => false, 'error' => 'bootstrap_failed' ), JSON_UNESCAPED_UNICODE );
	return;
}
@set_time_limit( 300 );
@ini_set( 'memory_limit', '512M' );

if ( 'trace' === $scenario ) {
	$trace = get_option( 'mhc_p10_trace', array() );
	echo wp_json_encode( array( 'ok' => true, 'trace' => $trace ), JSON_UNESCAPED_UNICODE );
	return;
}

function p10_user( string $login, string $name, string $phone ): int {
	$u = get_user_by( 'login', $login );
	if ( ! $u ) {
		$id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 20 ),
				'user_email'   => $login . '@p10.local',
				'display_name' => $name,
				'role'         => 'subscriber',
			)
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		$uid = (int) $id;
	} else {
		$uid = (int) $u->ID;
	}
	update_user_meta( $uid, 'first_name', explode( ' ', $name )[0] ?? $name );
	update_user_meta( $uid, 'last_name', trim( str_replace( explode( ' ', $name )[0] ?? '', '', $name ) ) );
	update_user_meta( $uid, 'billing_phone', $phone );
	update_user_meta( $uid, 'digits_phone', $phone );
	update_user_meta( $uid, 'mhc_p10_marker', '1' );
	return $uid;
}

function p10_doctor_row( int $user_id, string $first, string $last, string $mc ): int {
	global $wpdb;
	$t = MHC_DB::table( 'doctors' );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE user_id=%d LIMIT 1", $user_id ), ARRAY_A ); // phpcs:ignore
	$now = MHC_Clock::now_utc();
	if ( $row ) {
		$wpdb->update(
			$t,
			array(
				'status'      => 'approved',
				'first_name'  => $first,
				'last_name'   => $last,
				'mc_number'   => $mc,
				'specialty'   => 'قلب و عروق',
				'available'   => 1,
				'updated_at'  => $now,
			),
			array( 'id' => (int) $row['id'] ),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s' ),
			array( '%d' )
		);
		return (int) $row['id'];
	}
	$wpdb->insert(
		$t,
		array(
			'club'        => 'bp',
			'user_id'     => $user_id,
			'status'      => 'approved',
			'first_name'  => $first,
			'last_name'   => $last,
			'national_id' => str_pad( (string) wp_rand( 1, 9999999999 ), 10, '0', STR_PAD_LEFT ),
			'mc_number'   => $mc,
			'specialty'   => 'قلب و عروق',
			'province'    => 'THR',
			'city_id'     => '1',
			'address'     => 'p10',
			'files'       => '{}',
			'available'   => 1,
			'invite_code' => 'P10-' . wp_generate_password( 6, false, false ),
			'reviewed_by' => get_current_user_id(),
			'reviewed_at' => $now,
			'created_at'  => $now,
			'updated_at'  => $now,
		)
	);
	return (int) $wpdb->insert_id;
}

function p10_patient_row( int $user_id ): void {
	global $wpdb;
	$t = MHC_DB::table( 'patients' );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$t} WHERE user_id=%d LIMIT 1", $user_id ), ARRAY_A ); // phpcs:ignore
	$now = MHC_Clock::now_utc();
	if ( $row ) {
		return;
	}
	$wpdb->insert(
		$t,
		array(
			'club'            => 'bp',
			'user_id'         => $user_id,
			'first_name'      => (string) get_user_meta( $user_id, 'first_name', true ),
			'last_name'       => (string) get_user_meta( $user_id, 'last_name', true ),
			'national_id'     => str_pad( (string) wp_rand( 1, 9999999999 ), 10, '0', STR_PAD_LEFT ),
			'birth_date'      => '1989-02-01',
			'gender'          => 'male',
			'province'        => 'THR',
			'city_id'         => '1',
			'insurance_base'  => 'تأمین اجتماعی',
			'insurance_no'    => '',
			'insurance_extra' => '',
			'consent_version' => (string) MHC_Settings::get( 'rules_version' ),
			'consent_at'      => $now,
			'created_at'      => $now,
			'updated_at'      => $now,
		)
	);
}

function p10_rest( string $method, string $route, int $uid, array $params = array() ): array {
	wp_set_current_user( $uid );
	$req = new WP_REST_Request( $method, '/mhc/v1' . $route );
	if ( 'GET' === strtoupper( $method ) ) {
		foreach ( $params as $k => $v ) {
			$req->set_param( (string) $k, $v );
		}
	} else {
		$req->set_body( wp_json_encode( $params ) );
		$req->set_body_params( $params );
		$req->set_header( 'content-type', 'application/json' );
	}
	$res = rest_do_request( $req );
	$data = $res->get_data();
	return array(
		'status' => (int) $res->get_status(),
		'data'   => $data,
	);
}

function p10_course( int $cid ): ?array {
	global $wpdb;
	$t = MHC_DB::table( 'courses' );
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id=%d", $cid ), ARRAY_A ); // phpcs:ignore
	return is_array( $r ) ? $r : null;
}

function p10_wallet_balance( int $uid ): ?int {
	if ( class_exists( 'Wallet_Manager' ) && is_callable( array( Wallet_Manager::get_instance(), 'get_balance' ) ) ) {
		return (int) Wallet_Manager::get_instance()->get_balance( $uid );
	}
	return null;
}

function p10_wallet_add( int $uid, int $amount, string $code ): bool {
	if ( $uid < 1 || $amount < 1 || ! class_exists( 'Wallet_Manager' ) || ! is_callable( array( Wallet_Manager::get_instance(), 'add_balance' ) ) ) {
		return false;
	}
	$r = Wallet_Manager::get_instance()->add_balance(
		$uid,
		$amount,
		'charge',
		array(
			'status'           => 'completed',
			'transaction_code' => $code,
			'description'      => 'شارژ تست فاز ۱۰',
		)
	);
	return ! is_wp_error( $r );
}

function p10_force_close_open_courses( int $uid ): void {
	global $wpdb;
	$ct = MHC_DB::table( 'courses' );
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id,status FROM {$ct} WHERE patient_user_id=%d AND status NOT IN ('closed','expired')",
			$uid
		),
		ARRAY_A
	); // phpcs:ignore
	$now = MHC_Clock::now_utc();
	foreach ( (array) $rows as $r ) {
		$cid = (int) ( $r['id'] ?? 0 );
		if ( $cid < 1 ) {
			continue;
		}
		$wpdb->update(
			$ct,
			array(
				'status'     => 'closed',
				'result'     => 'improved',
				'closed_at'  => $now,
				'updated_at' => $now,
			),
			array( 'id' => $cid ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}
}

function p10_set_clock_to( string $utc ): void {
	$target = strtotime( $utc . ' UTC' );
	if ( false === $target ) {
		return;
	}
	$offset = $target - time();
	if ( class_exists( 'MNS_Time' ) ) {
		MNS_Time::set_offset( (int) $offset );
	}
}

function p10_reset_clock(): void {
	if ( class_exists( 'MNS_Time' ) ) {
		MNS_Time::set_offset( 0 );
	}
}

function p10_tick(): void {
	MHC_Cron::tick();
}

$admin = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => array( 'ID' ),
	)
);
$admin_id = (int) ( $admin[0]->ID ?? 1 );
wp_set_current_user( $admin_id );

$uids = array(
	'doctor_a'   => p10_user( 'p10_doc_a', 'پزشک p10 الف', '09981234011' ),
	'doctor_b'   => p10_user( 'p10_doc_b', 'پزشک p10 ب', '09981234012' ),
	'patient_1'  => p10_user( 'p10_pat_1', 'بیمار p10 یک', '09981234021' ),
	'patient_2'  => p10_user( 'p10_pat_2', 'بیمار p10 دو', '09981234022' ),
	'patient_x'  => p10_user( 'p10_pat_x', 'بیمار p10 دیگر', '09981234023' ),
);
$doc_ids = array(
	'doctor_a' => p10_doctor_row( $uids['doctor_a'], 'پزشک', 'p10 الف', 'P10-MC-A' ),
	'doctor_b' => p10_doctor_row( $uids['doctor_b'], 'پزشک', 'p10 ب', 'P10-MC-B' ),
);
p10_patient_row( $uids['patient_1'] );
p10_patient_row( $uids['patient_2'] );
p10_patient_row( $uids['patient_x'] );

$out['users']   = $uids;
$out['doctors'] = $doc_ids;

if ( 'a' === $scenario || 'all' === $scenario ) {
	$a = array();
	p10_force_close_open_courses( $uids['patient_1'] );
	$r = p10_rest( 'POST', '/courses/new', $uids['patient_1'], array( 'consent' => 1, 'mode' => 'medyar' ) );
	$a['new_course'] = $r;
	$cid = (int) ( $r['data']['data']['course_id'] ?? 0 );
	if ( $cid > 0 ) {
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$wpdb->update(
			$ct,
			array(
				'doctor_id' => $doc_ids['doctor_a'],
				'source'    => 'auto',
				'updated_at'=> MHC_Clock::now_utc(),
			),
			array( 'id' => $cid ),
			array( '%d', '%s', '%s' ),
			array( '%d' )
		);
		$course0 = p10_course( $cid );
		$a['wallet_before'] = p10_wallet_balance( $uids['doctor_a'] );
		$price = (int) ( $course0['price'] ?? 1500000 );
		$a['patient_wallet_topup'] = p10_wallet_add( $uids['patient_1'], $price + 200000, 'P10-A-' . wp_generate_password( 6, false, false ) );
		$a['pay_wallet'] = p10_rest(
			'POST',
			"/courses/{$cid}/pay-wallet",
			$uids['patient_1'],
			array(
				'amount' => $price,
			)
		);
		$a['intake'] = p10_rest(
			'POST',
			"/courses/{$cid}/intake",
			$uids['patient_1'],
			array(
				'height_cm'     => 175,
				'weight_kg'     => 80,
				'hx_diagnosed'  => 1,
				'hx_since'      => '1-3',
				'hx_on_meds'    => 1,
				'hx_hospitalized'=> 0,
				'conditions'    => array( 'lipid' ),
				'meds'          => array(
					array(
						'name' => 'Losartan',
						'dose' => '50',
						'freq' => '1d',
						'when' => 'morning',
					),
				),
				'symptoms'      => array( 'none' ),
				'notes'         => 'p10-a',
			)
		);
		$start_ymd = gmdate( 'Y-m-d', time() + DAY_IN_SECONDS );
		$a['schedule'] = p10_rest(
			'POST',
			"/courses/{$cid}/schedule",
			$uids['patient_1'],
			array(
				'start_ymd'  => $start_ymd,
				'start_hour' => '08:00',
			)
		);
		$slots = MHC_Slots::for_course( $cid, '1' );
		$rec = array();
		$done = 0;
		foreach ( $slots as $s ) {
			$sid = (int) $s['id'];
			$due = (string) $s['due_at'];
			$closes = (string) $s['closes_at'];
			if ( $done < 7 ) {
				p10_set_clock_to( gmdate( 'Y-m-d H:i:s', strtotime( $due . ' UTC' ) + 60 ) );
				$rec[] = p10_rest(
					'POST',
					"/slots/{$sid}/record",
					$uids['patient_1'],
					array(
						'r_sys'    => 142,
						'r_dia'    => 92,
						'l_sys'    => 138,
						'l_dia'    => 88,
						'pulse'    => 78,
						'states'   => array( 'rest' ),
						'symptoms' => array( 'none' ),
						'note'     => 'p10-a',
					)
				);
				$done++;
			} else {
				p10_set_clock_to( gmdate( 'Y-m-d H:i:s', strtotime( $closes . ' UTC' ) + 60 ) );
				p10_tick();
			}
		}
		p10_set_clock_to( gmdate( 'Y-m-d H:i:s', strtotime( end( $slots )['closes_at'] . ' UTC' ) + 120 ) );
		p10_tick();
		$a['records'] = $rec;
		$a['write_rx'] = p10_rest(
			'POST',
			"/doctor/courses/{$cid}/write-rx",
			$uids['doctor_a'],
			array(
				'tracking_code' => 'MDY-1405-100200',
				'valid_until'   => gmdate( 'Y-m-d', time() + 20 * DAY_IN_SECONDS ),
				'message'       => 'p10-a rx',
				'items'         => array(
					array(
						'name_en'  => 'Losartan',
						'name_fa'  => 'لوزارتان',
						'dose'     => '50mg',
						'route'    => 'oral',
						'freq'     => '1d',
						'time'     => 'morning',
						'duration' => '14d',
						'note'     => '',
					),
				),
			)
		);
		$a['start_phase2'] = p10_rest( 'POST', "/courses/{$cid}/start-phase2", $uids['patient_1'], array() );
		$slots2 = MHC_Slots::for_course( $cid, '2' );
		$rec2 = array();
		$done2 = 0;
		foreach ( $slots2 as $s2 ) {
			$sid2 = (int) $s2['id'];
			$due2 = (string) $s2['due_at'];
			$cls2 = (string) $s2['closes_at'];
			if ( $done2 < 9 ) {
				p10_set_clock_to( gmdate( 'Y-m-d H:i:s', strtotime( $due2 . ' UTC' ) + 60 ) );
				$rec2[] = p10_rest(
					'POST',
					"/slots/{$sid2}/record",
					$uids['patient_1'],
					array(
						'r_sys'    => 132,
						'r_dia'    => 84,
						'l_sys'    => 130,
						'l_dia'    => 82,
						'pulse'    => 72,
						'states'   => array( 'rest', 'med_taken' ),
						'symptoms' => array( 'none' ),
						'note'     => 'p10-a2',
					)
				);
				$done2++;
			} else {
				p10_set_clock_to( gmdate( 'Y-m-d H:i:s', strtotime( $cls2 . ' UTC' ) + 60 ) );
				p10_tick();
			}
		}
		$a['records_round2'] = $rec2;
		if ( ! empty( $slots2 ) ) {
			p10_set_clock_to( gmdate( 'Y-m-d H:i:s', strtotime( end( $slots2 )['closes_at'] . ' UTC' ) + 120 ) );
			p10_tick();
		}
		$a['seen'] = p10_rest( 'POST', "/doctor/courses/{$cid}/seen", $uids['doctor_a'], array() );
		$a['close'] = MHC_Course_Close::close(
			$cid,
			array(
				'result'      => 'controlled',
				'result_note' => 'p10-a close',
			)
		);
		$a['rate'] = p10_rest(
			'POST',
			"/courses/{$cid}/rate",
			$uids['patient_1'],
			array(
				'speed'        => 5,
				'clarity'      => 5,
				'satisfaction' => 5,
				'comment'      => 'ok',
			)
		);
		$a['wallet_after'] = p10_wallet_balance( $uids['doctor_a'] );
		$a['course'] = p10_course( $cid );
		$out['A'] = $a;
	}
}

if ( 'b' === $scenario || 'all' === $scenario ) {
	$b = array();
	p10_force_close_open_courses( $uids['patient_2'] );
	$r = p10_rest( 'POST', '/courses/new', $uids['patient_2'], array( 'consent' => 1, 'mode' => 'medyar' ) );
	$cid = (int) ( $r['data']['data']['course_id'] ?? 0 );
	$b['new_course'] = $r;
	$b['status_after_new'] = $cid > 0 ? (string) ( p10_course( $cid )['status'] ?? '' ) : '';
	if ( $cid > 0 ) {
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		// Seed only doctor + status=review so first decision can be recorded.
		$wpdb->update(
			$ct,
			array(
				'doctor_id'  => $doc_ids['doctor_a'],
				'status'     => 'review',
				'updated_at' => MHC_Clock::now_utc(),
			),
			array( 'id' => $cid ),
			array( '%d', '%s', '%s' ),
			array( '%d' )
		);
		$b['seeded_to_review'] = true;
		$b['status_after_seed_review'] = (string) ( p10_course( $cid )['status'] ?? '' );

		$b['decision_repeat'] = p10_rest(
			'POST',
			"/doctor/courses/{$cid}/decision",
			$uids['doctor_a'],
			array(
				'decision' => 'repeat',
				'message'  => 'دو روز دیگر',
			)
		);
		$b['status_after_repeat'] = (string) ( p10_course( $cid )['status'] ?? '' );

		$b['start_repeat'] = p10_rest( 'POST', "/courses/{$cid}/start-repeat", $uids['patient_2'], array() );
		$b['status_after_start_repeat'] = (string) ( p10_course( $cid )['status'] ?? '' );

		$slots_r = MHC_Slots::for_course( $cid, MHC_Slots::active_round( p10_course( $cid ) ) );
		if ( ! $slots_r ) {
			$slots_r = MHC_Slots::for_course( $cid, 'r1' );
		}
		$rec_r = array();
		foreach ( $slots_r as $s ) {
			$sid = (int) $s['id'];
			$due = (string) $s['due_at'];
			p10_set_clock_to( gmdate( 'Y-m-d H:i:s', strtotime( $due . ' UTC' ) + 60 ) );
			$rec_r[] = p10_rest(
				'POST',
				"/slots/{$sid}/record",
				$uids['patient_2'],
				array(
					'r_sys'    => 140,
					'r_dia'    => 90,
					'l_sys'    => 136,
					'l_dia'    => 88,
					'pulse'    => 76,
					'states'   => array( 'rest' ),
					'symptoms' => array( 'none' ),
					'note'     => 'p10-b-r1',
				)
			);
		}
		$b['records_repeat_count'] = count( $rec_r );
		$b['records_repeat'] = $rec_r;
		if ( ! empty( $slots_r ) ) {
			p10_set_clock_to( gmdate( 'Y-m-d H:i:s', strtotime( end( $slots_r )['closes_at'] . ' UTC' ) + 120 ) );
			p10_tick();
		}
		$b['status_after_repeat_slots'] = (string) ( p10_course( $cid )['status'] ?? '' );

		// Same course: after repeat round, doctor chooses in_person.
		$b['decision_in_person'] = p10_rest(
			'POST',
			"/doctor/courses/{$cid}/decision",
			$uids['doctor_a'],
			array(
				'decision' => 'in_person',
				'message'  => 'مراجعه حضوری',
			)
		);
		$b['status_after_in_person'] = (string) ( p10_course( $cid )['status'] ?? '' );

		$b['close'] = MHC_Course_Close::close(
			$cid,
			array(
				'result'      => 'in_person',
				'result_note' => 'p10-b close same course',
			)
		);
		$b['status_after_close'] = (string) ( p10_course( $cid )['status'] ?? '' );
		$b['course'] = p10_course( $cid );
		$b['same_course_id'] = $cid;
		$b['repeat_seeded_closed_directly'] = false;
		$b['second_course_created'] = false;
	}
	$out['B'] = $b;
}

if ( 'c' === $scenario || 'all' === $scenario ) {
	$c = array();
	p10_trace_add( 'c:start' );
	try {
		p10_force_close_open_courses( $uids['patient_x'] );
		p10_force_close_open_courses( $uids['patient_1'] );
		p10_force_close_open_courses( $uids['patient_2'] );
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$now = MHC_Clock::now_utc();
		// create a prior closed course with doctor_a to enable same_doctor.
		$seed = p10_rest( 'POST', '/courses/new', $uids['patient_x'], array( 'consent' => 1, 'mode' => 'medyar' ) );
		$seed_id = (int) ( $seed['data']['data']['course_id'] ?? 0 );
		$c['seed'] = $seed;
		if ( $seed_id > 0 ) {
			$wpdb->update(
				$ct,
				array(
					'doctor_id'    => $doc_ids['doctor_a'],
					'status'       => 'closed',
					'result'       => 'improved',
					'paid_amount'  => (int) MHC_Settings::get( 'price' ),
					'wallet_amount'=> 0,
					'paid_at'      => $now,
					'closed_at'    => $now,
					'updated_at'   => $now,
				),
				array( 'id' => $seed_id ),
				array( '%d','%s','%s','%d','%d','%s','%s','%s' ),
				array( '%d' )
			);
			$c['seeded_directly'] = true;
		}
		p10_trace_add( 'c:seeded', array( 'seed_id' => $seed_id ) );
		// emulate doctor invite link context for next course.
		$doc = MHC_Access::approved_doctor( $uids['doctor_a'] );
		$doc_code = is_array( $doc ) ? (string) ( $doc['invite_code'] ?? '' ) : '';
		MHC_Invites::set_cookie( $doc_code, 0, (int) $doc_ids['doctor_a'], MHC_Clock::now() + 2 * DAY_IN_SECONDS );
		$base = p10_rest( 'POST', '/courses/new', $uids['patient_x'], array( 'consent' => 1 ) );
		$cid = (int) ( $base['data']['data']['course_id'] ?? 0 );
		$c['pending'] = $base;
		p10_trace_add( 'c:pending', array( 'course_id' => $cid ) );
		if ( $cid > 0 ) {
			p10_set_clock_to( gmdate( 'Y-m-d H:i:s', time() + 8 * DAY_IN_SECONDS ) );
			p10_trace_add( 'c:before_tick' );
			p10_tick();
			p10_trace_add( 'c:after_tick' );
			$c['after_expire'] = p10_course( $cid );
			$new = p10_rest( 'POST', '/courses/new', $uids['patient_x'], array( 'consent' => 1, 'mode' => 'same_doctor' ) );
			$cid2 = (int) ( $new['data']['data']['course_id'] ?? 0 );
			$c['new_same_doctor'] = $new;
			if ( $cid2 > 0 ) {
				$c['course2'] = p10_course( $cid2 );
			}
			$c['sms_log'] = MHC_Sms::log_tail( 60 );
		}
	} catch ( Throwable $e ) {
		$c['exception'] = array(
			'msg'  => $e->getMessage(),
			'file' => basename( $e->getFile() ),
			'line' => (int) $e->getLine(),
		);
		p10_trace_add( 'c:exception', $c['exception'] );
	}
	$out['C'] = $c;
}

if ( 'sec' === $scenario || 'all' === $scenario ) {
	$sec = array();
	$target = (int) ( $out['A']['course']['id'] ?? 0 );
	if ( $target < 1 ) {
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$target = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$ct} WHERE patient_user_id=%d ORDER BY id DESC LIMIT 1", $uids['patient_1'] ) ); // phpcs:ignore
	}
	$sec['target_course'] = $target;
	$sec['guest_slots']   = p10_rest( 'GET', "/courses/{$target}/slots", 0, array() );
	$sec['other_pay_wallet'] = p10_rest( 'POST', "/courses/{$target}/pay-wallet", $uids['patient_x'], array( 'seen_amount' => 1500000 ) );
	$sec['other_rate'] = p10_rest( 'POST', "/courses/{$target}/rate", $uids['patient_x'], array( 'stars' => 5 ) );
	$sec['other_record'] = p10_rest(
		'POST',
		'/slots/1/record',
		$uids['patient_x'],
		array(
			'r_sys' => 120,
			'r_dia' => 80,
			'l_sys' => 120,
			'l_dia' => 80,
			'pulse' => 70,
			'states' => array( 'rest' ),
			'symptoms' => array( 'none' ),
		)
	);
	$sec['doctor_other_decision'] = p10_rest( 'POST', "/doctor/courses/{$target}/decision", $uids['doctor_b'], array( 'decision' => 'repeat' ) );
	$sec['doctor_other_rx'] = p10_rest( 'POST', "/doctor/courses/{$target}/write-rx", $uids['doctor_b'], array() );
	$before = p10_course( $target );
	$sec['payments_return_fake'] = MHC_Payments::handle_return( 'P10_FAKE_' . wp_generate_password( 6, false, false ), 'OK' );
	$after = p10_course( $target );
	$sec['db_unchanged_status'] = (string) ( $before['status'] ?? '' ) === (string) ( $after['status'] ?? '' );
	$out['SEC'] = $sec;
}

p10_reset_clock();
wp_set_current_user( $admin_id );

echo wp_json_encode( array( 'ok' => true, 'out' => $out ), JSON_UNESCAPED_UNICODE );
