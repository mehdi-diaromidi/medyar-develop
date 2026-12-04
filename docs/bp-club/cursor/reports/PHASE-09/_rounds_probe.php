<?php
require __DIR__ . '/wp-load.php';
if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'no' );
}
header( 'Content-Type: text/plain; charset=utf-8' );
global $wpdb;
$t = MHC_DB::table( 'slots' );
$rows = $wpdb->get_results(
	"SELECT course_id, round, COUNT(*) n FROM {$t} GROUP BY course_id, round ORDER BY course_id DESC, round ASC LIMIT 40", // phpcs:ignore
	ARRAY_A
);
foreach ( (array) $rows as $r ) {
	echo (int) $r['course_id'] . "\t" . $r['round'] . "\t" . (int) $r['n'] . "\n";
}
echo "course12=\n";
$c12 = $wpdb->get_results( $wpdb->prepare( "SELECT id,round,day,status,r_sys,pulse FROM {$t} WHERE course_id=%d ORDER BY round,day,id", 12 ), ARRAY_A ); // phpcs:ignore
foreach ( (array) $c12 as $s ) {
	echo wp_json_encode( $s, JSON_UNESCAPED_UNICODE ) . "\n";
}
