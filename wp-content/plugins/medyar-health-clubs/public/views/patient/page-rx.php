<?php
/**
 * P-09 Patient prescription view.
 *
 * @var WP_User $user
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cid = isset( $_GET['course'] ) ? absint( $_GET['course'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$uid = (int) $user->ID;
$course = null;
if ( $cid > 0 ) {
	global $wpdb;
	$t = MHC_DB::table( 'courses' );
	$row = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND club = %s LIMIT 1", $cid, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		ARRAY_A
	);
	if ( is_array( $row ) && (int) ( $row['patient_user_id'] ?? 0 ) === $uid ) {
		$course = $row;
	}
}
if ( ! $course ) {
	echo '<p class="bp-muted">' . esc_html__( 'نسخه پیدا نشد.', 'medyar-health-clubs' ) . '</p>';
	return;
}
$rx = MHC_Prescriptions::for_course( $cid );
if ( ! $rx ) {
	echo '<p class="bp-muted">' . esc_html__( 'هنوز نسخه‌ای ثبت نشده است.', 'medyar-health-clubs' ) . '</p>';
	return;
}
$doctor = null;
$did = (int) ( $course['doctor_id'] ?? 0 );
if ( $did > 0 ) {
	global $wpdb;
	$dt = MHC_DB::table( 'doctors' );
	$doctor = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE id = %d", $did ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
$back = MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $cid;
$print = MHC_Print::rx_url( $cid );
?>
<header class="mns-page-header">
	<p class="mns-breadcrumb"><a href="<?php echo esc_url( $back ); ?>"><span class="mns-breadcrumb__icon"><?php echo mhc_icon( 'chevron-right' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php echo esc_html__( 'بازگشت به دوره', 'medyar-health-clubs' ); ?></a></p>
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'rx' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html__( 'دستور دارویی پزشک', 'medyar-health-clubs' ); ?></span>
			</h1>
		</div>
		<div class="mns-page-header__actions">
			<a class="bp-btn" href="<?php echo esc_url( $print ); ?>" target="_blank" rel="noopener"><?php echo mhc_icon( 'download' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'دانلود PDF', 'medyar-health-clubs' ); ?></a>
		</div>
	</div>
</header>
<?php
$print_mode = false;
include MHC_PLUGIN_DIR . 'public/views/partials/partial-rx-sheet.php';
