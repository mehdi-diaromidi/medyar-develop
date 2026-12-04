<?php
/**
 * Phase-09 security probe. Deploy to WP root as mhc-p9-sec.php then DELETE.
 * Captures capability denial with valid patient nonce (uid=83) and admin-without-nonce.
 */
require __DIR__ . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	status_header( 403 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo "admin_only\n";
	exit;
}

nocache_headers();
header( 'Content-Type: text/plain; charset=utf-8' );

$captured = array();
add_filter(
	'wp_die_handler',
	static function () use ( &$captured ) {
		return static function ( $message, $title = '', $args = array() ) use ( &$captured ) {
			$code = 500;
			if ( is_array( $args ) && isset( $args['response'] ) ) {
				$code = (int) $args['response'];
			}
			$msg = is_string( $message ) ? wp_strip_all_tags( $message ) : wp_strip_all_tags( (string) $message );
			$captured = array(
				'code'  => $code,
				'title' => is_string( $title ) ? $title : '',
				'msg'   => $msg,
			);
			throw new Exception( 'mhc_probe_die:' . $code );
		};
	},
	9999
);

/**
 * @param callable $fn Handler call.
 * @return array{code:int,title:string,msg:string,exception:string}
 */
function mhc_p9_run( callable $fn ): array {
	global $captured;
	$captured = array();
	try {
		$fn();
		return array(
			'code'      => 0,
			'title'     => '',
			'msg'       => 'NO_DIE_UNEXPECTED',
			'exception' => '',
		);
	} catch ( Exception $e ) {
		$out = $captured ? $captured : array(
			'code'  => 0,
			'title' => '',
			'msg'   => '',
		);
		$out['exception'] = $e->getMessage();
		return $out;
	}
}

global $wpdb;
$ct = MHC_DB::table( 'courses' );

// Pick a course for change_doctor / close / retry.
$course_id = (int) $wpdb->get_var( "SELECT id FROM {$ct} WHERE club='bp' ORDER BY id DESC LIMIT 1" ); // phpcs:ignore
$before_doc = (int) $wpdb->get_var( $wpdb->prepare( "SELECT doctor_id FROM {$ct} WHERE id=%d", $course_id ) ); // phpcs:ignore

echo "course_id={$course_id}\n";
echo "doctor_before={$before_doc}\n";
echo "sms_mode=" . (string) MHC_Settings::get( 'sms_mode' ) . "\n";

$patient = 83;
$actions = array(
	'change_doctor' => static function () use ( $course_id, $patient ) {
		wp_set_current_user( $patient );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'mhc_change_doctor' );
		$_POST['_wpnonce']    = $_REQUEST['_wpnonce'];
		$_POST['action']      = 'mhc_change_doctor';
		$_POST['course_id']   = (string) $course_id;
		$_POST['doctor_id']   = '1';
		MHC_Admin_Courses::handle_change_doctor();
	},
	'csv'           => static function () use ( $patient ) {
		wp_set_current_user( $patient );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'mhc_courses_csv' );
		$_GET['_wpnonce']     = $_REQUEST['_wpnonce'];
		$_GET['action']       = 'mhc_courses_csv';
		MHC_Admin_Courses::handle_csv();
	},
	'doctor_save'   => static function () use ( $patient ) {
		wp_set_current_user( $patient );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'mhc_doctor_mod' );
		$_POST['_wpnonce']    = $_REQUEST['_wpnonce'];
		$_POST['action']      = 'mhc_doctor_admin_save';
		$_POST['doctor_id']   = '1';
		$_POST['first_name']  = 'x';
		MHC_Admin_Doctors::handle_admin_save();
	},
	'retry'         => static function () use ( $course_id, $patient ) {
		wp_set_current_user( $patient );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'mhc_retry_earning' );
		$_POST['_wpnonce']    = $_REQUEST['_wpnonce'];
		$_POST['action']      = 'mhc_retry_earning';
		$_POST['course_id']   = (string) $course_id;
		MHC_Admin_Courses::handle_retry_earning();
	},
	'close'         => static function () use ( $course_id, $patient ) {
		wp_set_current_user( $patient );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'mhc_close_course' );
		$_POST['_wpnonce']    = $_REQUEST['_wpnonce'];
		$_POST['action']      = 'mhc_close_course';
		$_POST['course_id']   = (string) $course_id;
		$_POST['result']      = 'improved';
		MHC_Admin_Courses::handle_close();
	},
);

echo "== patient_uid83_valid_nonce ==\n";
foreach ( $actions as $name => $fn ) {
	$r = mhc_p9_run( $fn );
	printf(
		"%s: rejected code=%d msg=%s\n",
		$name,
		(int) ( $r['code'] ?? 0 ),
		str_replace( array( "\n", "\r" ), ' ', (string) ( $r['msg'] ?? '' ) )
	);
}

$after_doc = (int) $wpdb->get_var( $wpdb->prepare( "SELECT doctor_id FROM {$ct} WHERE id=%d", $course_id ) ); // phpcs:ignore
echo "doctor_after={$after_doc}\n";
echo 'doctor_unchanged=' . ( $before_doc === $after_doc ? '1' : '0' ) . "\n";

// Restore admin for no-nonce tests.
$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => array( 'ID' ),
	)
);
$admin_id = (int) ( $admins[0]->ID ?? get_current_user_id() );
wp_set_current_user( $admin_id );

$admin_actions = array(
	'change_doctor' => static function () use ( $course_id ) {
		unset( $_REQUEST['_wpnonce'], $_POST['_wpnonce'] );
		$_POST['action']    = 'mhc_change_doctor';
		$_POST['course_id'] = (string) $course_id;
		$_POST['doctor_id'] = '1';
		MHC_Admin_Courses::handle_change_doctor();
	},
	'csv'           => static function () {
		unset( $_REQUEST['_wpnonce'], $_GET['_wpnonce'] );
		$_GET['action'] = 'mhc_courses_csv';
		MHC_Admin_Courses::handle_csv();
	},
	'doctor_save'   => static function () {
		unset( $_REQUEST['_wpnonce'], $_POST['_wpnonce'] );
		$_POST['action']     = 'mhc_doctor_admin_save';
		$_POST['doctor_id']  = '1';
		$_POST['first_name'] = 'x';
		MHC_Admin_Doctors::handle_admin_save();
	},
	'retry'         => static function () use ( $course_id ) {
		unset( $_REQUEST['_wpnonce'], $_POST['_wpnonce'] );
		$_POST['action']    = 'mhc_retry_earning';
		$_POST['course_id'] = (string) $course_id;
		MHC_Admin_Courses::handle_retry_earning();
	},
	'close'         => static function () use ( $course_id ) {
		unset( $_REQUEST['_wpnonce'], $_POST['_wpnonce'] );
		$_POST['action']    = 'mhc_close_course';
		$_POST['course_id'] = (string) $course_id;
		$_POST['result']    = 'improved';
		MHC_Admin_Courses::handle_close();
	},
);

echo "== admin_no_nonce ==\n";
foreach ( $admin_actions as $name => $fn ) {
	$r = mhc_p9_run( $fn );
	printf(
		"%s: rejected code=%d msg=%s\n",
		$name,
		(int) ( $r['code'] ?? 0 ),
		str_replace( array( "\n", "\r" ), ' ', (string) ( $r['msg'] ?? '' ) )
	);
}

$after2 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT doctor_id FROM {$ct} WHERE id=%d", $course_id ) ); // phpcs:ignore
echo "doctor_after_admin_tests={$after2}\n";
echo 'doctor_still_unchanged=' . ( $before_doc === $after2 ? '1' : '0' ) . "\n";

// Jalali month bounds self-check (Azar=30, leap Esfand 1403).
$bounds = MHC_Admin_Menu::jalali_month_bounds();
echo "== jalali_bounds_now ==\n";
echo wp_json_encode( $bounds, JSON_UNESCAPED_UNICODE ) . "\n";

/**
 * Local copy of last-day logic for known months (without clock).
 *
 * @return array{j_to:string,to:string}|null
 */
$month_end = static function ( int $jy, int $jm ): ?array {
	if ( ! class_exists( 'MNS_Format' ) || ! is_callable( array( 'MNS_Format', 'j2g' ) ) ) {
		return null;
	}
	$ny     = ( 12 === $jm ) ? ( $jy + 1 ) : $jy;
	$nm     = ( 12 === $jm ) ? 1 : ( $jm + 1 );
	$g_next = MNS_Format::j2g( $ny, $nm, 1 );
	if ( ! is_array( $g_next ) || empty( $g_next[0] ) ) {
		return null;
	}
	$ts = gmmktime( 0, 0, 0, (int) $g_next[1], (int) $g_next[2], (int) $g_next[0] ) - DAY_IN_SECONDS;
	$gy = (int) gmdate( 'Y', $ts );
	$gm = (int) gmdate( 'n', $ts );
	$gd = (int) gmdate( 'j', $ts );
	$jd = $gd;
	if ( is_callable( array( 'MNS_Format', 'g2j' ) ) ) {
		$jl = MNS_Format::g2j( $gy, $gm, $gd );
		if ( is_array( $jl ) && isset( $jl[2] ) ) {
			$jd = (int) $jl[2];
		}
	}
	return array(
		'j_to' => sprintf( '%d/%02d/%02d', $jy, $jm, $jd ),
		'to'   => sprintf( '%04d-%02d-%02d 23:59:59', $gy, $gm, $gd ),
	);
};

echo "== jalali_checks ==\n";
$azar = $month_end( 1405, 9 );
echo 'azar1405=' . wp_json_encode( $azar, JSON_UNESCAPED_UNICODE ) . "\n";
$esf03 = $month_end( 1403, 12 );
echo 'esfand1403_leap=' . wp_json_encode( $esf03, JSON_UNESCAPED_UNICODE ) . "\n";
$esf04 = $month_end( 1404, 12 );
echo 'esfand1404=' . wp_json_encode( $esf04, JSON_UNESCAPED_UNICODE ) . "\n";

echo "DONE\n";
