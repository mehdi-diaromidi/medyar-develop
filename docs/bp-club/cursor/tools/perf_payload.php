if ( ! defined( 'SAVEQUERIES' ) ) {
	define( 'SAVEQUERIES', true );
}
$out = array( 'ok' => true, 'pages' => array(), 'time_utc' => gmdate( 'c' ) );
@set_time_limit( 300 );
@ini_set( 'memory_limit', '512M' );

if ( ! class_exists( 'MHC_DB' ) ) {
	echo wp_json_encode( array( 'ok' => false, 'error' => 'bootstrap' ), JSON_UNESCAPED_UNICODE );
	return;
}

global $wpdb;
$wpdb->queries = array();
$wpdb->num_queries = 0;

$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => array( 'ID' ) ) );
$admin_id = (int) ( $admin[0]->ID ?? 1 );

$pat = get_user_by( 'login', 'p10_pat_1' );
$doc = get_user_by( 'login', 'p10_doc_a' );
$pat_id = $pat ? (int) $pat->ID : 0;
$doc_id = $doc ? (int) $doc->ID : 0;

$ct = MHC_DB::table( 'courses' );
$course_pat = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT id FROM {$ct} WHERE patient_user_id=%d ORDER BY id DESC LIMIT 1",
		$pat_id
	)
); // phpcs:ignore
$course_doc = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT c.id FROM {$ct} c INNER JOIN " . MHC_DB::table( 'doctors' ) . " d ON d.id=c.doctor_id WHERE d.user_id=%d ORDER BY c.id DESC LIMIT 1",
		$doc_id
	)
); // phpcs:ignore
$admin_course = (int) $wpdb->get_var( "SELECT id FROM {$ct} ORDER BY id DESC LIMIT 1" ); // phpcs:ignore

function p10_perf_page( string $code, int $uid, callable $render ): array {
	global $wpdb;
	wp_set_current_user( $uid );
	$wpdb->queries = array();
	$wpdb->num_queries = 0;
	$err = '';
	$t0 = microtime( true );
	$m0 = memory_get_usage( true );
	ob_start();
	try {
		$html = (string) $render();
		echo $html; // phpcs:ignore
	} catch ( Throwable $e ) {
		$err = $e->getMessage() . ' @' . basename( $e->getFile() ) . ':' . $e->getLine();
	}
	$buf = ob_get_clean();
	$elapsed_ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
	$peak = memory_get_peak_usage( true );
	$n = (int) $wpdb->num_queries;
	$dup = array();
	if ( ! empty( $wpdb->queries ) && is_array( $wpdb->queries ) ) {
		$counts = array();
		foreach ( $wpdb->queries as $q ) {
			$sql = is_array( $q ) ? (string) ( $q[0] ?? '' ) : (string) $q;
			$sql = preg_replace( '/\d+/', 'N', $sql );
			$counts[ $sql ] = ( $counts[ $sql ] ?? 0 ) + 1;
		}
		foreach ( $counts as $sql => $c ) {
			if ( $c >= 5 ) {
				$dup[] = array( 'count' => $c, 'sql' => substr( (string) $sql, 0, 180 ) );
			}
		}
	}
	usort(
		$dup,
		static function ( $a, $b ) {
			return (int) $b['count'] <=> (int) $a['count'];
		}
	);
	return array(
		'code'        => $code,
		'uid'         => $uid,
		'queries'     => $n,
		'elapsed_ms'  => $elapsed_ms,
		'peak_mem'    => $peak,
		'delta_mem'   => max( 0, $peak - $m0 ),
		'html_len'    => strlen( (string) $buf ),
		'n_plus_1'    => array_slice( $dup, 0, 5 ),
		'over_budget' => $n > 80,
		'error'       => $err,
	);
}

$pages = array();

if ( $pat_id > 0 && $course_pat > 0 ) {
	$pages[] = p10_perf_page(
		'P-04/P-07',
		$pat_id,
		static function () use ( $pat_id, $course_pat ) {
			$user = get_userdata( $pat_id );
			$_GET['course'] = (string) $course_pat;
			ob_start();
			require MHC_PLUGIN_DIR . 'public/views/patient/page-course.php';
			return (string) ob_get_clean();
		}
	);
	$pages[] = p10_perf_page(
		'P-10',
		$pat_id,
		static function () use ( $pat_id ) {
			$user = get_userdata( $pat_id );
			ob_start();
			require MHC_PLUGIN_DIR . 'public/views/patient/page-courses.php';
			return (string) ob_get_clean();
		}
	);
}

if ( $doc_id > 0 ) {
	$pages[] = p10_perf_page(
		'D-02',
		$doc_id,
		static function () use ( $doc_id ) {
			$user = get_userdata( $doc_id );
			ob_start();
			require MHC_PLUGIN_DIR . 'public/views/doctor/page-patients.php';
			return (string) ob_get_clean();
		}
	);
	if ( $course_doc > 0 ) {
		$pages[] = p10_perf_page(
			'D-05',
			$doc_id,
			static function () use ( $doc_id, $course_doc ) {
				$user = get_userdata( $doc_id );
				$_GET['course'] = (string) $course_doc;
				ob_start();
				require MHC_PLUGIN_DIR . 'public/views/doctor/page-course.php';
				return (string) ob_get_clean();
			}
		);
	}
}

$pages[] = p10_perf_page(
	'admin-dashboard',
	$admin_id,
	static function () {
		ob_start();
		if ( class_exists( 'MHC_Admin_Menu' ) && is_callable( array( 'MHC_Admin_Menu', 'render_dashboard' ) ) ) {
			MHC_Admin_Menu::render_dashboard();
		}
		return (string) ob_get_clean();
	}
);

$pages[] = p10_perf_page(
	'admin-course-detail',
	$admin_id,
	static function () use ( $admin_course ) {
		ob_start();
		$ref = new ReflectionClass( 'MHC_Admin_Courses' );
		$m = $ref->getMethod( 'render_detail' );
		$m->setAccessible( true );
		$m->invoke( null, (int) max( 1, $admin_course ) );
		return (string) ob_get_clean();
	}
);

$out['course_pat'] = $course_pat;
$out['course_doc'] = $course_doc;
$out['pages'] = $pages;
echo wp_json_encode( $out, JSON_UNESCAPED_UNICODE );
