<?php
/**
 * One-shot: expire MHC courses with missing doctor_id or leftover open test courses.
 */
header( 'Content-Type: application/json; charset=utf-8' );
require __DIR__ . '/wp-load.php';

if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
	status_header( 403 );
	echo wp_json_encode( array( 'ok' => false, 'error' => 'forbidden' ) );
	exit;
}

if ( ! class_exists( 'MHC_DB' ) || ! MHC_Migrations::tables_ready() ) {
	echo wp_json_encode( array( 'ok' => false, 'error' => 'mhc_missing' ) );
	exit;
}

global $wpdb;
$ct  = MHC_DB::table( 'courses' );
$dt  = MHC_DB::table( 'doctors' );
$now = gmdate( 'Y-m-d H:i:s' );

$candidates = $wpdb->get_results(
	"SELECT c.id, c.status, c.doctor_id, c.patient_user_id, c.number
	 FROM {$ct} c
	 LEFT JOIN {$dt} d ON d.id = c.doctor_id
	 WHERE c.club = 'bp'
	   AND c.status <> 'expired'
	   AND (
	     (c.doctor_id IS NOT NULL AND c.doctor_id > 0 AND d.id IS NULL)
	     OR (c.patient_user_id = 79 AND c.status NOT IN ('closed','expired'))
	   )
	 ORDER BY c.id ASC",
	ARRAY_A
);

$ids = array();
foreach ( (array) $candidates as $row ) {
	$id = (int) ( $row['id'] ?? 0 );
	if ( $id < 1 ) {
		continue;
	}
	$wpdb->update(
		$ct,
		array(
			'status'     => 'expired',
			'updated_at' => $now,
		),
		array( 'id' => $id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	$ids[] = array(
		'id'         => $id,
		'number'     => (int) ( $row['number'] ?? 0 ),
		'doctor_id'  => $row['doctor_id'],
		'before'     => (string) ( $row['status'] ?? '' ),
		'after'      => 'expired',
		'patient'    => (int) ( $row['patient_user_id'] ?? 0 ),
	);
}

$sample = $wpdb->get_results(
	"SELECT id, status, doctor_id, patient_user_id, number FROM {$ct}
	 WHERE club='bp' AND id IN (7,8,9,10) ORDER BY id ASC",
	ARRAY_A
);
$open_left = $wpdb->get_results(
	"SELECT id, status, doctor_id, patient_user_id, number FROM {$ct}
	 WHERE club='bp' AND status NOT IN ('closed','expired') ORDER BY id ASC LIMIT 50",
	ARRAY_A
);

echo wp_json_encode(
	array(
		'ok'        => true,
		'expired'   => $ids,
		'sample_7_10' => $sample,
		'open_left' => $open_left,
	),
	JSON_UNESCAPED_UNICODE
);
exit;
