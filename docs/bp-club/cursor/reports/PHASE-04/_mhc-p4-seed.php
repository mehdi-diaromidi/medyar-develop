<?php
/**
 * One-shot Phase-04 assign/wallet seed (outside plugin). Upload to site root, run, delete.
 *
 * GET ?mhc_p4=seed|cleanup|close_open|info&patient_user=<id>
 */
header( 'Content-Type: application/json; charset=utf-8' );
header( 'X-MHC-Seed: v2' );

require __DIR__ . '/wp-load.php';
if ( function_exists( 'opcache_invalidate' ) ) {
	opcache_invalidate( __FILE__, true );
}

if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
	status_header( 403 );
	echo wp_json_encode( array( 'ok' => false, 'error' => 'forbidden' ) );
	exit;
}

$action = isset( $_GET['mhc_p4'] ) ? sanitize_key( (string) $_GET['mhc_p4'] ) : 'info';
$patient_user = isset( $_GET['patient_user'] ) ? absint( $_GET['patient_user'] ) : get_current_user_id();

if ( ! class_exists( 'MHC_DB' ) || ! MHC_Migrations::tables_ready() ) {
	echo wp_json_encode( array( 'ok' => false, 'error' => 'mhc_missing' ) );
	exit;
}

global $wpdb;
$dt = MHC_DB::table( 'doctors' );
$ct = MHC_DB::table( 'courses' );
$pt = MHC_DB::table( 'patients' );
$opt_key = 'mhc_p4_seed_state';

function mhc_p4_cities() {
	$provs = class_exists( 'MNS_Locations' ) ? MNS_Locations::all_provinces() : array();
	$thr = null;
	$isf = null;
	foreach ( $provs as $p ) {
		$code = strtoupper( (string) ( $p['code'] ?? $p['id'] ?? '' ) );
		$name = (string) ( $p['name'] ?? '' );
		$cities = isset( $p['cities'] ) && is_array( $p['cities'] ) ? $p['cities'] : array();
		if ( ! $thr && ( 'THR' === $code || false !== strpos( $name, 'تهران' ) ) ) {
			$thr = array(
				'province' => $code ?: 'THR',
				'cities'   => $cities,
			);
		}
		if ( ! $isf && ( 'ESF' === $code || 'ISF' === $code || false !== strpos( $name, 'اصفهان' ) ) ) {
			$isf = array(
				'province' => $code ?: 'ESF',
				'cities'   => $cities,
			);
		}
	}
	$thr_city = '';
	$thr_city2 = '';
	if ( $thr && $thr['cities'] ) {
		$thr_city = (string) ( $thr['cities'][0]['id'] ?? $thr['cities'][0]['code'] ?? '' );
		if ( count( $thr['cities'] ) > 1 ) {
			$thr_city2 = (string) ( $thr['cities'][1]['id'] ?? $thr['cities'][1]['code'] ?? '' );
		}
		if ( '' === $thr_city2 ) {
			$thr_city2 = $thr_city . '-b';
		}
	}
	$isf_city = '';
	if ( $isf && $isf['cities'] ) {
		$isf_city = (string) ( $isf['cities'][0]['id'] ?? $isf['cities'][0]['code'] ?? '' );
	}
	return array(
		'thr_prov'  => $thr['province'] ?? 'THR',
		'thr_city'  => $thr_city,
		'thr_city2' => $thr_city2,
		'isf_prov'  => $isf['province'] ?? 'ESF',
		'isf_city'  => $isf_city,
	);
}

if ( 'info' === $action ) {
	$pat = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$pt} WHERE user_id=%d AND club='bp' LIMIT 1", $patient_user ), ARRAY_A );
	$all_courses = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id,status,doctor_id,price,number,patient_user_id,club FROM {$ct} WHERE patient_user_id=%d ORDER BY id DESC LIMIT 20",
			$patient_user
		),
		ARRAY_A
	);
	$open = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT id,status,doctor_id,price,number FROM {$ct} WHERE patient_user_id=%d AND club='bp' AND status NOT IN ('closed','expired') ORDER BY id DESC LIMIT 1",
			$patient_user
		),
		ARRAY_A
	);
	$docs = $wpdb->get_results( "SELECT id,user_id,status,available,province,city_id,first_name,last_name FROM {$dt} WHERE club='bp' ORDER BY id ASC LIMIT 30", ARRAY_A );
	echo wp_json_encode(
		array(
			'ok'           => true,
			'patient_user' => $patient_user,
			'patient'      => $pat,
			'open_course'  => $open,
			'all_courses'  => $all_courses,
			'table'        => $ct,
			'doctors'      => $docs,
			'settings'     => array(
				'assignment_mode' => MHC_Settings::get( 'assignment_mode' ),
				'price'           => MHC_Settings::get( 'price' ),
				'sms_mode'        => MHC_Settings::get( 'sms_mode' ),
			),
			'wallet'       => class_exists( 'MHC_Payments' ) ? MHC_Payments::wallet_balance( $patient_user ) : null,
			'cities'       => mhc_p4_cities(),
			'seed_state'   => get_option( $opt_key ),
			'sms_log'      => array_slice( array_reverse( (array) get_option( 'mhc_sms_log', array() ) ), 0, 30 ),
		),
		JSON_UNESCAPED_UNICODE
	);
	exit;
}

if ( 'close_open' === $action ) {
	$n = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$ct} SET status='closed', updated_at=%s WHERE patient_user_id=%d AND club='bp' AND status NOT IN ('closed','expired')",
			gmdate( 'Y-m-d H:i:s' ),
			$patient_user
		)
	);
	echo wp_json_encode( array( 'ok' => true, 'closed' => (int) $n ) );
	exit;
}

if ( 'seed' === $action ) {
	$prev = get_option( $opt_key );
	if ( is_array( $prev ) && ! empty( $prev['doctor_ids'] ) ) {
		echo wp_json_encode( array( 'ok' => true, 'already' => true, 'state' => $prev ) );
		exit;
	}
	$cities = mhc_p4_cities();
	$pat = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$pt} WHERE user_id=%d AND club='bp' LIMIT 1", $patient_user ), ARRAY_A );
	if ( is_array( $pat ) && ! empty( $pat['city_id'] ) ) {
		$cities['thr_prov'] = strtoupper( (string) $pat['province'] );
		$cities['thr_city'] = (string) $pat['city_id'];
	}

	$muted = $wpdb->get_col( "SELECT id FROM {$dt} WHERE club='bp' AND status='approved' AND available=1" );
	if ( $muted ) {
		$ids = implode( ',', array_map( 'absint', $muted ) );
		$wpdb->query( "UPDATE {$dt} SET available=0 WHERE id IN ({$ids})" ); // phpcs:ignore
	}

	$settings_before = array(
		'assignment_mode' => MHC_Settings::get( 'assignment_mode' ),
		'price'           => MHC_Settings::get( 'price' ),
		'sms_mode'        => MHC_Settings::get( 'sms_mode' ),
	);

	$specs = array(
		array( 'first' => 'شهرآزمایشی', 'last' => 'الف', 'prov' => $cities['thr_prov'], 'city' => $cities['thr_city'], 'tag' => 'city' ),
		array( 'first' => 'استان‌آزمایشی', 'last' => 'ب', 'prov' => $cities['thr_prov'], 'city' => $cities['thr_city2'], 'tag' => 'province' ),
		array( 'first' => 'دورآزمایشی', 'last' => 'ج', 'prov' => $cities['isf_prov'], 'city' => $cities['isf_city'], 'tag' => 'other' ),
	);

	$doctor_ids = array();
	$user_ids = array();
	$now = gmdate( 'Y-m-d H:i:s' );
	foreach ( $specs as $i => $s ) {
		$login = 'mhc_p4_doc_' . ( $i + 1 ) . '_' . wp_generate_password( 4, false );
		$uid = wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => wp_generate_password( 16, true ),
				'user_email' => $login . '@example.invalid',
				'role'       => 'subscriber',
				'first_name' => $s['first'],
				'last_name'  => $s['last'],
			)
		);
		if ( is_wp_error( $uid ) ) {
			echo wp_json_encode( array( 'ok' => false, 'error' => $uid->get_error_message(), 'partial' => $doctor_ids ) );
			exit;
		}
		$user_ids[] = (int) $uid;
		$ok = $wpdb->insert(
			$dt,
			array(
				'club'        => 'bp',
				'user_id'     => (int) $uid,
				'status'      => 'approved',
				'first_name'  => $s['first'],
				'last_name'   => $s['last'],
				'national_id' => sprintf( '00%08d', 10000000 + $i ),
				'mc_number'   => '9' . ( 100000 + $i ),
				'specialty'   => 'عمومی',
				'province'    => $s['prov'],
				'city_id'     => $s['city'],
				'address'     => 'seed',
				'files'       => '{}',
				'available'   => 1,
				'invite_code' => 'p4seed' . ( $i + 1 ) . wp_generate_password( 4, false ),
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			echo wp_json_encode( array( 'ok' => false, 'error' => 'doctor_insert', 'db' => $wpdb->last_error, 'spec' => $s ) );
			exit;
		}
		$doctor_ids[ $s['tag'] ] = (int) $wpdb->insert_id;
	}

	MHC_Settings::set( 'assignment_mode', 'auto' );
	MHC_Settings::set( 'sms_mode', 'log_only' );

	$state = array(
		'muted_ids'       => array_map( 'absint', (array) $muted ),
		'doctor_ids'      => $doctor_ids,
		'user_ids'        => $user_ids,
		'settings_before' => $settings_before,
		'cities'          => $cities,
		'patient_user'    => $patient_user,
	);
	update_option( $opt_key, $state, false );
	echo wp_json_encode( array( 'ok' => true, 'state' => $state ), JSON_UNESCAPED_UNICODE );
	exit;
}

if ( 'set_unavailable_city' === $action ) {
	$state = get_option( $opt_key );
	$id = is_array( $state ) ? (int) ( $state['doctor_ids']['city'] ?? 0 ) : 0;
	if ( $id > 0 ) {
		$wpdb->update( $dt, array( 'available' => 0, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%d', '%s' ), array( '%d' ) );
	}
	echo wp_json_encode( array( 'ok' => true, 'city_doctor' => $id ) );
	exit;
}

if ( 'set_all_unavailable' === $action ) {
	$state = get_option( $opt_key );
	$ids = is_array( $state ) ? array_map( 'absint', array_values( (array) ( $state['doctor_ids'] ?? array() ) ) ) : array();
	foreach ( $ids as $id ) {
		$wpdb->update( $dt, array( 'available' => 0, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%d', '%s' ), array( '%d' ) );
	}
	echo wp_json_encode( array( 'ok' => true, 'ids' => $ids ) );
	exit;
}

if ( 'set_price' === $action ) {
	$price = isset( $_GET['price'] ) ? absint( $_GET['price'] ) : 1500000;
	MHC_Settings::set( 'price', $price );
	echo wp_json_encode( array( 'ok' => true, 'price' => $price ) );
	exit;
}

if ( 'make_foreign_course' === $action ) {
	// Point an existing closed/expired course at a fake patient_user so ownership deny can be screenshotted.
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT id, patient_user_id FROM {$ct} WHERE club='bp' AND status IN ('closed','expired') AND patient_user_id=%d ORDER BY id ASC LIMIT 1",
			$patient_user
		),
		ARRAY_A
	);
	if ( ! $row ) {
		echo wp_json_encode( array( 'ok' => false, 'error' => 'no_closed' ) );
		exit;
	}
	$id = (int) $row['id'];
	update_option(
		'mhc_p4_foreign_restore',
		array(
			'id'              => $id,
			'patient_user_id' => (int) $row['patient_user_id'],
		),
		false
	);
	$wpdb->update(
		$ct,
		array(
			'patient_user_id' => 1,
			'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
		),
		array( 'id' => $id ),
		array( '%d', '%s' ),
		array( '%d' )
	);
	echo wp_json_encode( array( 'ok' => true, 'course_id' => $id, 'patient_user_id' => 1 ) );
	exit;
}

if ( 'restore_foreign_course' === $action ) {
	$st = get_option( 'mhc_p4_foreign_restore' );
	if ( is_array( $st ) && ! empty( $st['id'] ) ) {
		$wpdb->update(
			$ct,
			array(
				'patient_user_id' => (int) $st['patient_user_id'],
				'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $st['id'] ),
			array( '%d', '%s' ),
			array( '%d' )
		);
		delete_option( 'mhc_p4_foreign_restore' );
		echo wp_json_encode( array( 'ok' => true, 'restored' => $st ) );
		exit;
	}
	echo wp_json_encode( array( 'ok' => true, 'noop' => true ) );
	exit;
}

if ( 'cleanup' === $action ) {
	$state = get_option( $opt_key );
	if ( ! is_array( $state ) ) {
		echo wp_json_encode( array( 'ok' => true, 'noop' => true ) );
		exit;
	}
	$doc_ids = array_map( 'absint', array_values( (array) ( $state['doctor_ids'] ?? array() ) ) );
	if ( $doc_ids ) {
		$in = implode( ',', $doc_ids );
		$wpdb->query( "DELETE FROM {$dt} WHERE id IN ({$in})" ); // phpcs:ignore
	}
	foreach ( array_map( 'absint', (array) ( $state['user_ids'] ?? array() ) ) as $uid ) {
		if ( $uid > 0 ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $uid );
		}
	}
	$muted = array_map( 'absint', (array) ( $state['muted_ids'] ?? array() ) );
	if ( $muted ) {
		$in = implode( ',', $muted );
		$wpdb->query( "UPDATE {$dt} SET available=1 WHERE id IN ({$in})" ); // phpcs:ignore
	}
	$before = (array) ( $state['settings_before'] ?? array() );
	if ( isset( $before['assignment_mode'] ) ) {
		MHC_Settings::set( 'assignment_mode', (string) $before['assignment_mode'] );
	}
	if ( isset( $before['price'] ) ) {
		MHC_Settings::set( 'price', (int) $before['price'] );
	}
	if ( isset( $before['sms_mode'] ) ) {
		MHC_Settings::set( 'sms_mode', (string) $before['sms_mode'] );
	} else {
		MHC_Settings::set( 'sms_mode', 'log_only' );
	}
	delete_option( $opt_key );
	echo wp_json_encode( array( 'ok' => true, 'restored' => $before ), JSON_UNESCAPED_UNICODE );
	exit;
}

echo wp_json_encode( array( 'ok' => false, 'error' => 'bad_action', 'action' => $action ) );
exit;
