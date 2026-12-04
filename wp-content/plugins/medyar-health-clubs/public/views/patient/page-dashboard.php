<?php
/**
 * Patient dashboard P-12.
 *
 * @var WP_User $user
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$uid    = (int) $user->ID;
$course = MHC_Patients::open_course( $uid );
$name   = trim( (string) get_user_meta( $uid, 'first_name', true ) );
if ( '' === $name ) {
	$name = trim( (string) $user->display_name );
}
$doctor_name = '';
$nurse_name  = '';
$status      = '';
$label       = '';
$num         = 0;
$next_txt    = '';
$last_txt    = '';
$cid         = 0;

if ( $course ) {
	$cid    = (int) ( $course['id'] ?? 0 );
	$status = (string) ( $course['status'] ?? '' );
	$label  = MHC_Labels::course_status( $status );
	$num    = (int) ( $course['number'] ?? 1 );
	$did    = (int) ( $course['doctor_id'] ?? 0 );
	if ( $did > 0 ) {
		global $wpdb;
		$dt = MHC_DB::table( 'doctors' );
		$drow = $wpdb->get_row(
			$wpdb->prepare( "SELECT first_name, last_name FROM {$dt} WHERE id = %d", $did ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( is_array( $drow ) ) {
			$doctor_name = trim( (string) ( $drow['first_name'] ?? '' ) . ' ' . (string) ( $drow['last_name'] ?? '' ) );
		}
	}
	$nid = (int) ( $course['nurse_user_id'] ?? 0 );
	if ( $nid > 0 ) {
		$nurse_name = trim( (string) get_user_meta( $nid, 'first_name', true ) . ' ' . (string) get_user_meta( $nid, 'last_name', true ) );
	}
	if ( 'monitoring' === $status ) {
		$slots = MHC_Slots::for_course( $cid, '1' );
		$open  = MHC_Slots::current_open( $slots );
		$next  = $open ? $open : MHC_Slots::next_waiting( $slots );
		if ( $next ) {
			$due = MHC_Slots::utc_to_tehran( (string) $next['due_at'] );
			$next_txt = 'نوبت بعدی: ' . MHC_Slots::format_hm( $due );
		}
		foreach ( array_reverse( $slots ) as $s ) {
			if ( 'recorded' === (string) ( $s['status'] ?? '' ) ) {
				$last_txt = sprintf(
					'آخرین ثبت: %s/%s و %s/%s · ضربان %s',
					(string) (int) $s['r_sys'],
					(string) (int) $s['r_dia'],
					(string) (int) $s['l_sys'],
					(string) (int) $s['l_dia'],
					(string) (int) $s['pulse']
				);
				break;
			}
		}
	}
}

$track = array( 'ثبت‌نام', 'پرداخت', 'پرونده', 'پایش اولیه', 'بررسی پزشک', 'پایش بعد از دارو', 'پایان دوره' );
$steps = array(
	'pending_payment' => 2,
	'awaiting_doctor' => 3,
	'intake'           => 3,
	'scheduling'      => 4,
	'monitoring'      => 4,
	'review'          => 5,
	'closed'          => 7,
);
$step_i = $course ? ( $steps[ $status ] ?? 2 ) : 0;
$check_svg = '<svg class="mns-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 6 9 17l-5-5"/></svg>';

global $wpdb;
$prev = array();
if ( MHC_Migrations::tables_ready() ) {
	$t = MHC_DB::table( 'courses' );
	$prev = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, number, status, closed_at FROM {$t} WHERE patient_user_id = %d AND club = %s AND status IN ('closed','expired') ORDER BY id DESC LIMIT 5", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$uid,
			'bp'
		),
		ARRAY_A
	);
	if ( ! is_array( $prev ) ) {
		$prev = array();
	}
}
?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'home' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'داشبورد', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html( sprintf( __( 'سلام %s', 'medyar-health-clubs' ), $name ?: 'کاربر' ) ); ?></p>
		</div>
	</div>
</header>

<section class="bp-card bp-welcome" style="margin-bottom:24px">
	<div>
		<h2 class="bp-card__title" style="margin-bottom:8px"><?php echo esc_html__( 'باشگاه فشار خون', 'medyar-health-clubs' ); ?></h2>
		<?php if ( $course ) : ?>
			<p class="bp-muted" style="margin:0 0 12px"><?php echo esc_html( $label ); ?><?php echo $next_txt ? ' · ' . esc_html( $next_txt ) : ''; ?></p>
			<?php if ( $last_txt ) : ?>
				<p class="bp-small" style="margin:0 0 12px"><?php echo esc_html( $last_txt ); ?></p>
			<?php endif; ?>
			<a class="mns-submit-btn" style="width:auto;min-width:200px" href="<?php echo esc_url( MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $cid ); ?>"><?php echo esc_html__( 'ادامهٔ دوره', 'medyar-health-clubs' ); ?></a>
		<?php else : ?>
			<p class="bp-muted" style="margin:0 0 12px"><?php echo esc_html__( 'هنوز دورهٔ بازی ندارید.', 'medyar-health-clubs' ); ?></p>
			<a class="mns-submit-btn" style="width:auto;min-width:200px" href="<?php echo esc_url( MHC_Pages::panel_url( 'patient', 'signup' ) ); ?>"><?php echo esc_html__( 'شروع عضویت', 'medyar-health-clubs' ); ?></a>
		<?php endif; ?>
	</div>
	<?php echo MHC_UI::picture( 'patient-home', 280, 180, '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</section>

<?php if ( $course && $step_i > 0 ) : ?>
	<div class="bp-card bp-track-card" style="margin-bottom:24px">
		<nav class="bp-track" style="--n:7" aria-label="<?php echo esc_attr__( 'مراحل دوره', 'medyar-health-clubs' ); ?>">
			<?php foreach ( $track as $i => $t ) : ?>
				<?php
				$n = $i + 1;
				$cls = 'bp-track__step';
				if ( $n < $step_i ) {
					$cls .= ' is-done';
				} elseif ( $n === $step_i ) {
					$cls .= ' is-now';
				}
				?>
				<div class="<?php echo esc_attr( $cls ); ?>">
					<span class="bp-track__dot"><?php echo $n < $step_i ? $check_svg : esc_html( (string) $n ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="bp-track__label"><?php echo esc_html( $t ); ?></span>
				</div>
			<?php endforeach; ?>
		</nav>
	</div>
<?php endif; ?>

<div class="bp-grid bp-grid--2" style="gap:24px;margin-bottom:24px">
	<section class="bp-card">
		<h2 class="bp-card__title" style="margin-bottom:12px"><?php echo esc_html__( 'پزشک شما', 'medyar-health-clubs' ); ?></h2>
		<p class="bp-muted" style="margin:0"><?php echo esc_html( $doctor_name ? ( 'دکتر ' . $doctor_name ) : __( 'هنوز مشخص نشده', 'medyar-health-clubs' ) ); ?></p>
	</section>
	<section class="bp-card">
		<h2 class="bp-card__title" style="margin-bottom:12px"><?php echo esc_html__( 'پرستار هماهنگ‌کننده', 'medyar-health-clubs' ); ?></h2>
		<p class="bp-muted" style="margin:0"><?php echo esc_html( $nurse_name ?: __( 'اختصاص داده نشده', 'medyar-health-clubs' ) ); ?></p>
	</section>
</div>

<section class="bp-card">
	<h2 class="bp-card__title" style="margin-bottom:12px"><?php echo esc_html__( 'دوره‌های قبلی', 'medyar-health-clubs' ); ?></h2>
	<?php if ( ! $prev ) : ?>
		<p class="bp-muted" style="margin:0"><?php echo esc_html__( 'هنوز دورهٔ بسته‌شده‌ای ندارید.', 'medyar-health-clubs' ); ?></p>
	<?php else : ?>
		<ul class="bp-slots">
			<?php foreach ( $prev as $p ) : ?>
				<li class="bp-slot" style="grid-template-columns:120px 1fr auto">
					<span class="bp-slot__time"><?php echo esc_html( 'دوره ' . (int) ( $p['number'] ?? 0 ) ); ?></span>
					<span><?php echo esc_html( MHC_Labels::course_status( (string) ( $p['status'] ?? '' ) ) ); ?></span>
					<a class="bp-small" href="<?php echo esc_url( MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . (int) ( $p['id'] ?? 0 ) ); ?>"><?php echo esc_html__( 'مشاهده', 'medyar-health-clubs' ); ?></a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
