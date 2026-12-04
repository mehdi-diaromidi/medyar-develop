$op = isset( $_GET['op'] ) ? sanitize_key( (string) $_GET['op'] ) : 'cycle';
@set_time_limit( 180 );

if ( ! class_exists( 'MHC_Demo' ) || ! class_exists( 'MHC_DB' ) ) {
	echo wp_json_encode( array( 'ok' => false, 'error' => 'bootstrap' ), JSON_UNESCAPED_UNICODE );
	return;
}

global $wpdb;
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => array( 'ID' ) ) );
wp_set_current_user( (int) ( $admin[0]->ID ?? 1 ) );

function p10_counts(): array {
	global $wpdb;
	$ct = MHC_DB::table( 'courses' );
	$dt = MHC_DB::table( 'doctors' );
	$pt = MHC_DB::table( 'patients' );
	$total_courses = (int) $wpdb->get_var( "SELECT COUNT(1) FROM {$ct}" ); // phpcs:ignore
	$demo_courses  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM {$ct} WHERE source=%s", 'demo' ) ); // phpcs:ignore
	$non_demo      = $total_courses - $demo_courses;
	$demo_users    = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(1) FROM {$wpdb->usermeta} WHERE meta_key=%s",
			MHC_Demo::META
		)
	); // phpcs:ignore
	$total_users = (int) $wpdb->get_var( "SELECT COUNT(1) FROM {$wpdb->users}" ); // phpcs:ignore
	$store = get_option( MHC_Demo::OPT, array() );
	return array(
		'total_courses'   => $total_courses,
		'demo_courses'    => $demo_courses,
		'non_demo_courses'=> $non_demo,
		'total_users'     => $total_users,
		'demo_users'      => $demo_users,
		'non_demo_users'  => max( 0, $total_users - $demo_users ),
		'store'           => is_array( $store ) ? $store : array(),
	);
}

$ref = new ReflectionClass( 'MHC_Demo' );
$create = $ref->getMethod( 'create_all' );
$create->setAccessible( true );
$delete = $ref->getMethod( 'delete_all' );
$delete->setAccessible( true );

$before = p10_counts();
// Ensure clean slate then create.
$delete->invoke( null );
$after_delete_pre = p10_counts();
$create->invoke( null );
$after_create = p10_counts();
$delete->invoke( null );
$after_delete = p10_counts();

$out = array(
	'ok' => true,
	'op' => $op,
	'before' => $before,
	'after_delete_pre' => $after_delete_pre,
	'after_create' => $after_create,
	'after_delete' => $after_delete,
	'non_demo_courses_unchanged' => ( (int) $before['non_demo_courses'] === (int) $after_delete['non_demo_courses'] ),
	'non_demo_users_unchanged'   => ( (int) $before['non_demo_users'] === (int) $after_delete['non_demo_users'] ),
	'demo_created_count' => (int) $after_create['demo_courses'],
	'demo_remaining_after_delete' => (int) $after_delete['demo_courses'],
);
echo wp_json_encode( $out, JSON_UNESCAPED_UNICODE );
