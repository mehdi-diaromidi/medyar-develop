from pathlib import Path

p = Path(__file__).with_name("e2e_driver_payload.php")
t = p.read_text(encoding="utf-8")
start = t.find("if ( 'b' === $scenario || 'all' === $scenario ) {")
end = t.find("if ( 'c' === $scenario || 'all' === $scenario ) {")
if start < 0 or end < 0:
    raise SystemExit(f"markers not found start={start} end={end}")

new_b = r'''if ( 'b' === $scenario || 'all' === $scenario ) {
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

'''

p.write_text(t[:start] + new_b + t[end:], encoding="utf-8")
print("patched B ok")
