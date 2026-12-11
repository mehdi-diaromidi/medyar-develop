<?php
/**
 * Patient course page — pending_payment (P-04) / awaiting_doctor (P-04b) / other stubs.
 *
 * @var WP_User $user
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$uid = (int) $user->ID;
$course_id = isset( $_GET['course'] ) ? absint( $_GET['course'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$course = null;
$foreign_course = false;
if ( $course_id > 0 ) {
	global $wpdb;
	$t = MHC_DB::table( 'courses' );
	$row = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND club = %s LIMIT 1", $course_id, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		ARRAY_A
	);
	if ( is_array( $row ) && (int) ( $row['patient_user_id'] ?? 0 ) === $uid ) {
		$course = $row;
	} elseif ( is_array( $row ) ) {
		$foreign_course = true;
	}
}
if ( $foreign_course ) {
	?>
	<header class="mns-page-header">
		<div class="arp-refs__head mns-page-header__row">
			<div class="arp-refs__intro mns-page-header__intro">
				<h1 class="arp-refs__title mns-page-header__title"><span class="arp-refs__title-text"><?php echo esc_html__( 'دسترسی ندارید', 'medyar-health-clubs' ); ?></span></h1>
				<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'این دوره متعلق به حساب شما نیست.', 'medyar-health-clubs' ); ?></p>
			</div>
		</div>
	</header>
	<p data-mhc-ownership="denied"><a class="mns-submit-btn" href="<?php echo esc_url( MHC_Pages::panel_url( 'patient', 'course' ) ); ?>"><?php echo esc_html__( 'بازگشت به دوره‌ی من', 'medyar-health-clubs' ); ?></a></p>
	<?php
	return;
}
if ( ! $course ) {
	$course = MHC_Patients::open_course( $uid );
}
if ( ! $course ) {
	?>
	<header class="mns-page-header">
		<div class="arp-refs__head mns-page-header__row">
			<div class="arp-refs__intro mns-page-header__intro">
				<h1 class="arp-refs__title mns-page-header__title"><span class="arp-refs__title-text"><?php echo esc_html__( 'دوره‌ی فعلی', 'medyar-health-clubs' ); ?></span></h1>
				<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'هنوز دوره‌ای ندارید.', 'medyar-health-clubs' ); ?></p>
			</div>
		</div>
	</header>
	<p><a class="mns-submit-btn" href="<?php echo esc_url( MHC_Pages::panel_url( 'patient', 'signup' ) ); ?>"><?php echo esc_html__( 'شروع عضویت', 'medyar-health-clubs' ); ?></a></p>
	<?php
	return;
}

$status = (string) ( $course['status'] ?? '' );
$label  = MHC_Labels::course_status( $status );
$num    = (int) ( $course['number'] ?? 1 );
$price  = (int) ( $course['price'] ?? 0 );
// A held discount code: the box shows the full price, the discount and what is left to pay.
$quote = ( 'pending_payment' === $status && class_exists( 'MHC_Coupons' ) && MHC_Coupons::ready() ) ? MHC_Coupons::quote( $course ) : null;
if ( $quote ) {
	$price = (int) $quote['final'];
}
$price_txt = class_exists( 'MNS_Format', false ) ? MNS_Format::toman( $price ) : number_format( $price );
$result = isset( $_GET['mhc_result'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$track = array( 'ثبت‌نام', 'پرداخت', 'پرونده', 'پایش اولیه', 'بررسی پزشک', 'پایش بعد از دارو', 'پایان دوره' );
$steps = array(
	'pending_payment' => 2,
	'awaiting_doctor' => 3,
	'intake'           => 3,
	'scheduling'      => 4,
	'monitoring'      => 4,
	'review'          => 5,
	'prescribed'      => 6,
	'repeat_pending'  => 4,
	'review_after'    => 6,
	'awaiting_result' => 7,
	'closed'          => 7,
	'expired'         => 2,
);
$step_i = $steps[ $status ] ?? 2;
if ( 'monitoring' === $status ) {
	$active_round = MHC_Slots::active_round( $course );
	if ( '2' === $active_round ) {
		$step_i = 6;
	} elseif ( preg_match( '/^r\d+$/', $active_round ) ) {
		$step_i = 4;
	}
}

$doctor_name = '';
$did = (int) ( $course['doctor_id'] ?? 0 );
if ( $did > 0 ) {
	global $wpdb;
	$dt = MHC_DB::table( 'doctors' );
	$drow = $wpdb->get_row(
		$wpdb->prepare( "SELECT user_id, first_name, last_name FROM {$dt} WHERE id = %d", $did ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		ARRAY_A
	);
	if ( is_array( $drow ) ) {
		$doctor_name = trim( (string) ( $drow['first_name'] ?? '' ) . ' ' . (string) ( $drow['last_name'] ?? '' ) );
	}
}
$lead_doc = $doctor_name ? ( 'دکتر ' . $doctor_name ) : __( 'هنوز مشخص نشده', 'medyar-health-clubs' );
$lead = sprintf(
	/* translators: 1: course number, 2: doctor label */
	__( 'دوره‌ی شماره‌ی %1$d · پزشک: %2$s', 'medyar-health-clubs' ),
	$num,
	$lead_doc
);

$badge_class = 'bp-badge--warn';
if ( 'awaiting_doctor' === $status ) {
	$badge_class = 'bp-badge--navy';
	$label       = __( 'در حال انتخاب پزشک', 'medyar-health-clubs' );
} elseif ( 'prescribed' === $status ) {
	$badge_class = 'bp-badge--ok';
	$label       = __( 'نسخه‌ی پزشک آماده است', 'medyar-health-clubs' );
} elseif ( in_array( $status, array( 'intake', 'scheduling', 'monitoring', 'review', 'awaiting_result', 'closed' ), true ) ) {
	$badge_class = 'bp-badge--ok';
} elseif ( 'repeat_pending' === $status || 'review_after' === $status ) {
	$badge_class = 'bp-badge--navy';
} elseif ( 'expired' === $status ) {
	$badge_class = 'bp-badge--warn';
}

$wallet = MHC_Payments::wallet_balance( $uid );
$wallet = null === $wallet ? 0 : (int) $wallet;
$split  = MHC_Payments::wallet_part( $price, $wallet );
$can_full_wallet = $wallet >= $price && $price > 0;
$test_ok = MHC_Settings::payment_test_allowed();
$rest = esc_url_raw( rest_url( MHC_REST::NS . '/' ) );
$nonce = wp_create_nonce( 'wp_rest' );
$cid = (int) $course['id'];
$check_svg = '<svg class="mns-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 6 9 17l-5-5"/></svg>';
$header_in_partial = in_array( $status, array( 'intake', 'scheduling', 'monitoring', 'closed' ), true );
$rx_row = ( in_array( $status, array( 'prescribed', 'monitoring', 'review_after', 'awaiting_result', 'closed' ), true ) )
	? MHC_Prescriptions::for_course( $cid )
	: null;
$rx_url = add_query_arg( 'course', $cid, MHC_Pages::panel_url( 'patient', 'rx' ) );
$doc_msg = trim( (string) ( $course['doctor_message'] ?? '' ) );
$decided_fa = '';
if ( ! empty( $course['decided_at'] ) && class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
	$decided_fa = MNS_Format::jdate_short( (string) $course['decided_at'] );
	if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'time' ) ) ) {
		$decided_fa .= ' · ' . MNS_Format::time( (string) $course['decided_at'] );
	}
}
$av_doc = $doctor_name ? ( function_exists( 'mb_substr' ) ? mb_substr( $doctor_name, 0, 1 ) : substr( $doctor_name, 0, 1 ) ) : 'پ';
?>
<?php if ( ! $header_in_partial ) : ?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<div class="mns-page-header__badge"><span class="bp-badge <?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $label ); ?></span></div>
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'bp-monitor' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html__( 'دوره‌ی پایش فشار خون', 'medyar-health-clubs' ); ?></span>
			</h1>
			<?php if ( (int) ( $course['mns_patient_id'] ?? 0 ) > 0 ) : ?>
				<p class="bp-for"><?php echo esc_html( sprintf( /* translators: %s: patient name */ __( 'برای %s', 'medyar-health-clubs' ), MHC_Patients::course_patient_name( $course ) ) ); ?></p>
			<?php endif; ?>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html( $lead ); ?></p>
		</div>
	</div>
</header>
<?php include MHC_PLUGIN_DIR . 'public/views/patient/partial-track.php'; ?>
<?php endif; ?>

<?php if ( '' !== $result ) : ?>
	<?php
	$msgs = array(
		// A successful payment shows no notice: the next step on the page says enough.
		'failed'  => 'پرداخت ناموفق بود. دوباره تلاش کنید.',
		'pending' => 'وضعیت پرداخت هنوز مشخص نیست.',
	);
	$msg = $msgs[ $result ] ?? '';
	?>
	<?php if ( '' !== $msg ) : ?>
		<div class="bp-note<?php echo 'success' === $result ? ' bp-note--ok' : ''; ?>" role="status"><?php echo esc_html( $msg ); ?></div>
	<?php endif; ?>
<?php endif; ?>

<?php if ( 'pending_payment' === $status ) : ?>
	<div class="mns-invd bp-grid bp-grid--course">
		<section class="bp-card">
			<h2 class="bp-card__title" style="margin-bottom:12px"><?php echo esc_html__( 'این دوره شامل', 'medyar-health-clubs' ); ?></h2>
			<ul class="bp-steps4">
				<li>
					<i aria-hidden="true">۱</i>
					<div><b><?php echo esc_html__( 'دو روز پایش اولیه', 'medyar-health-clubs' ); ?></b><span><?php echo esc_html__( 'روزی ۴ نوبت، با پیامک یادآوری', 'medyar-health-clubs' ); ?></span></div>
				</li>
				<li>
					<i aria-hidden="true">۲</i>
					<div><b><?php echo esc_html__( 'بررسی و نسخه‌ی پزشک', 'medyar-health-clubs' ); ?></b><span><?php echo esc_html( $doctor_name ? ( 'دکتر ' . $doctor_name ) : __( 'پس از پرداخت مشخص می‌شود', 'medyar-health-clubs' ) ); ?></span></div>
				</li>
				<li>
					<i aria-hidden="true">۳</i>
					<div><b><?php echo esc_html__( 'پایش بعد از دارو', 'medyar-health-clubs' ); ?></b><span><?php echo esc_html__( '۲ روز، ۸ نوبت', 'medyar-health-clubs' ); ?></span></div>
				</li>
				<li>
					<i aria-hidden="true">۴</i>
					<div><b><?php echo esc_html__( 'پیگیری مدیار', 'medyar-health-clubs' ); ?></b><span><?php echo esc_html__( 'بررسی نتیجه‌ی دارو و ثبت نتیجه‌ی دوره', 'medyar-health-clubs' ); ?></span></div>
				</li>
			</ul>
			<p class="bp-small" style="margin:12px 0 0"><?php echo esc_html__( 'بعد از پرداخت، پرونده و پایش باز می‌شود. دوره بعد از شروع پایش قابل لغو نیست.', 'medyar-health-clubs' ); ?></p>
		</section>

		<section
			class="mns-invd__card mns-invd__pay"
			data-mhc-course-pay
			data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>"
			data-mhc-course-total="<?php echo esc_attr( (string) $price ); ?>"
			data-mhc-wallet="<?php echo esc_attr( (string) $wallet ); ?>"
			data-mhc-split="<?php echo esc_attr( (string) $split ); ?>"
			data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>"
			data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>"
			data-mhc-live="1"
		>
			<h2 class="mns-invd__card-title"><?php echo esc_html__( 'پرداخت هزینه‌ی دوره', 'medyar-health-clubs' ); ?></h2>
			<?php $has_off = $quote && $quote['discount'] > 0; ?>
			<div class="bp-coupon__sum">
				<?php if ( $quote ) : ?>
					<div class="bp-between bp-coupon__line" data-mhc-cpn-show<?php echo $has_off ? '' : ' hidden'; ?>>
						<span class="bp-small"><?php echo esc_html__( 'مبلغ دوره', 'medyar-health-clubs' ); ?></span>
						<span data-mhc-cpn-list><?php echo esc_html( MNS_Format::toman( (int) $quote['list'] ) ); ?></span>
					</div>
					<div class="bp-between bp-coupon__line bp-coupon__line--off" data-mhc-cpn-show<?php echo $has_off ? '' : ' hidden'; ?>>
						<span class="bp-coupon__label">
							<span class="bp-small"><?php echo esc_html__( 'تخفیف', 'medyar-health-clubs' ); ?></span>
							<span class="bp-coupon__chip">
								<bdi dir="ltr" class="bp-coupon__code" data-mhc-cpn-code><?php echo esc_html( (string) $quote['code'] ); ?></bdi>
								<button type="button" class="bp-coupon__remove" data-mhc-coupon-remove aria-label="<?php echo esc_attr__( 'حذف کد تخفیف', 'medyar-health-clubs' ); ?>"><?php echo esc_html__( 'حذف', 'medyar-health-clubs' ); ?></button>
							</span>
						</span>
						<span class="bp-coupon__amount"><bdi dir="ltr" class="bp-coupon__num"><span aria-hidden="true">−</span><span data-mhc-cpn-off><?php echo esc_html( MNS_Format::number( (int) $quote['discount'] ) ); ?></span></bdi> <span><?php echo esc_html__( 'تومان', 'medyar-health-clubs' ); ?></span></span>
					</div>
				<?php endif; ?>
				<div class="bp-between bp-coupon__total">
					<span class="bp-small" data-mhc-cpn-total-label><?php echo esc_html( $has_off ? __( 'مبلغ قابل پرداخت', 'medyar-health-clubs' ) : __( 'مبلغ دوره', 'medyar-health-clubs' ) ); ?></span>
					<b data-mhc-cpn-final><?php echo esc_html( $price > 0 ? $price_txt : __( 'رایگان', 'medyar-health-clubs' ) ); ?></b>
				</div>
			</div>
			<?php if ( $quote ) : ?>
				<details class="bp-coupon" data-mhc-coupon<?php echo $has_off ? ' hidden' : ''; ?>>
					<summary><?php echo esc_html__( 'کد تخفیف دارید؟', 'medyar-health-clubs' ); ?></summary>
					<div class="bp-coupon__body" data-mhc-coupon-body>
						<div class="bp-coupon__row">
							<input type="text" class="bp-coupon__input" dir="ltr" maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-label="<?php echo esc_attr__( 'کد تخفیف', 'medyar-health-clubs' ); ?>" placeholder="<?php echo esc_attr__( 'کد تخفیف', 'medyar-health-clubs' ); ?>" data-mhc-coupon-input />
							<button type="button" class="mns-obtn mns-obtn--outline" data-mhc-coupon-apply><span><?php echo esc_html__( 'اعمال', 'medyar-health-clubs' ); ?></span></button>
						</div>
						<p class="bp-coupon__err" role="alert" data-mhc-coupon-err hidden></p>
					</div>
				</details>
			<?php endif; ?>

			<?php if ( $wallet > 0 && $price > 0 ) : ?>
				<div class="mns-invd__wallet">
					<label class="mns-invd__wallet-pick">
						<span class="mns-invd__wallet-text">
							<strong><?php echo esc_html__( 'پرداخت از کیف پول', 'medyar-health-clubs' ); ?></strong>
							<small><?php echo esc_html__( 'موجودی:', 'medyar-health-clubs' ); ?> <span><?php echo esc_html( class_exists( 'MNS_Format', false ) ? MNS_Format::toman( $wallet ) : (string) $wallet ); ?></span></small>
						</span>
						<input type="checkbox" class="mns-invd__switch" data-mhc-wallet-switch role="switch" <?php echo $can_full_wallet ? 'checked' : ''; ?> />
					</label>
				</div>
				<p class="bp-small" data-mhc-split-note <?php echo ( $split > 0 && ! $can_full_wallet ) ? '' : 'hidden'; ?>>
					<?php echo esc_html__( 'از کیف پول', 'medyar-health-clubs' ); ?>
					<span data-mhc-split-amt><?php echo esc_html( class_exists( 'MNS_Format', false ) ? MNS_Format::toman( $split ) : (string) $split ); ?></span>
					<?php echo esc_html__( 'و باقی از درگاه پرداخت می‌شود.', 'medyar-health-clubs' ); ?>
				</p>
			<?php endif; ?>

			<?php $pay_label = $price > 0 ? __( 'پرداخت و ادامه', 'medyar-health-clubs' ) : __( 'ثبت و ادامه', 'medyar-health-clubs' ); ?>
			<button type="button" class="mns-obtn mns-obtn--primary mns-invd__paybtn" data-mhc-pay-btn data-mhc-pay-label="<?php echo esc_attr( $pay_label ); ?>">
				<span><?php echo esc_html( $pay_label ); ?></span>
			</button>
			<p class="mns-invd__gateway" data-mhc-gateway-note<?php echo $price > 0 ? '' : ' hidden'; ?>><?php echo esc_html__( 'پرداخت از طریق درگاه انجام می‌شود. با انتخاب کیف پول، مبلغ از موجودی کیف پول شما کسر می‌شود.', 'medyar-health-clubs' ); ?></p>
			<p class="bp-small" data-mhc-pay-err hidden style="color:#b32d2e;margin-top:10px"></p>

			<?php if ( $test_ok ) : ?>
				<p style="margin-top:16px">
					<button type="button" class="button" data-mhc-pay-test><?php echo esc_html__( 'پرداخت آزمایشی موفق', 'medyar-health-clubs' ); ?></button>
				</p>
			<?php endif; ?>
		</section>

		<div class="mns-invd__paybar" data-mhc-paybar>
			<?php if ( $wallet > 0 && $price > 0 ) : ?>
				<div class="mns-invd__wallet">
					<label class="mns-invd__wallet-pick">
						<span class="mns-invd__wallet-text">
							<strong><?php echo esc_html__( 'پرداخت از کیف پول', 'medyar-health-clubs' ); ?></strong>
							<small><?php echo esc_html__( 'موجودی:', 'medyar-health-clubs' ); ?> <span><?php echo esc_html( class_exists( 'MNS_Format', false ) ? MNS_Format::toman( $wallet ) : (string) $wallet ); ?></span></small>
						</span>
						<input type="checkbox" class="mns-invd__switch" data-mhc-wallet-switch role="switch" <?php echo $can_full_wallet ? 'checked' : ''; ?> />
					</label>
				</div>
			<?php endif; ?>
			<button type="button" class="mns-obtn mns-obtn--primary mns-invd__paybtn" data-mhc-pay-btn data-mhc-pay-label="<?php echo esc_attr( $pay_label ); ?>"><?php echo esc_html( $pay_label ); ?></button>
		</div>
	</div>

<?php elseif ( 'awaiting_doctor' === $status ) : ?>
	<?php $wait_pic = MHC_UI::picture( 'waiting-doctor', 400, 300, '' ); ?>
	<section class="bp-card bp-now-card bp-now-card--rx bp-now-card--wait">
		<div class="bp-now">
			<div class="bp-now__body">
				<span class="bp-badge bp-badge--ok bp-now__badge"><?php echo esc_html__( 'پرداخت شد', 'medyar-health-clubs' ); ?></span>
				<p class="bp-now__title"><?php echo esc_html__( 'در حال انتخاب پزشک برای شما هستیم', 'medyar-health-clubs' ); ?></p>
				<p class="bp-now__text"><?php echo esc_html__( 'پرداخت شما ثبت شد. به‌زودی پزشک دوره مشخص می‌شود و پیامک می‌گیرید.', 'medyar-health-clubs' ); ?></p>
			</div>
		</div>
		<?php if ( $wait_pic ) : ?>
			<div class="bp-illu" aria-hidden="true"><?php echo $wait_pic; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>
	</section>
<?php elseif ( 'intake' === $status ) : ?>
	<?php
	$intake = class_exists( 'MHC_Intakes' ) ? MHC_Intakes::for_course( $cid ) : null;
	include MHC_PLUGIN_DIR . 'public/views/patient/partial-intake.php';
	?>
<?php elseif ( 'scheduling' === $status ) : ?>
	<?php
	include MHC_PLUGIN_DIR . 'public/views/patient/partial-schedule.php';
	?>
<?php elseif ( 'monitoring' === $status ) : ?>
	<?php
	include MHC_PLUGIN_DIR . 'public/views/patient/partial-monitor.php';
	?>
<?php elseif ( 'review' === $status ) : ?>
	<section class="bp-card bp-now-card bp-now-card--ok">
		<div class="bp-now">
			<div class="bp-now__ico bp-now__ico--ok" aria-hidden="true"><?php echo mhc_icon( 'check' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<div class="bp-now__text">
				<div class="bp-now__title"><?php echo esc_html__( 'پایش تمام شد و برای پزشک رفت', 'medyar-health-clubs' ); ?></div>
				<p class="bp-muted" style="margin:8px 0 0"><?php echo esc_html__( 'پزشک گزارش را می‌بیند و نتیجه را اعلام می‌کند.', 'medyar-health-clubs' ); ?></p>
			</div>
			<span class="bp-badge bp-badge--ok"><?php echo esc_html( $label ); ?></span>
		</div>
	</section>
	<?php
	$mhc_monitor_charts_only = true;
	include MHC_PLUGIN_DIR . 'public/views/patient/partial-monitor.php';
	?>
<?php elseif ( 'prescribed' === $status ) : ?>
	<?php
	$rx_pic = MHC_UI::picture( 'prescription-ready', 400, 300, '' );
	?>
	<section class="bp-card bp-now-card bp-now-card--ok bp-now-card--rx">
		<div class="bp-now">
			<span class="bp-now__ico bp-now__ico--ok" aria-hidden="true"><?php echo mhc_icon( 'rx' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<div class="bp-now__body">
				<p class="bp-now__title"><?php echo esc_html( $doctor_name ? sprintf( __( 'دکتر %s نسخه‌ی شما را نوشت', 'medyar-health-clubs' ), $doctor_name ) : __( 'نسخه‌ی شما آماده است', 'medyar-health-clubs' ) ); ?></p>
				<p class="bp-now__text"><?php echo esc_html__( 'کد پیگیری را در داروخانه بدهید و دارو را طبق دستور مصرف کنید. بعد از چند روز مصرف، پایش بعد از دارو را شروع کنید.', 'medyar-health-clubs' ); ?></p>
				<a class="bp-btn bp-btn--primary bp-now__go" href="<?php echo esc_url( $rx_url ); ?>"><?php echo mhc_icon( 'rx' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'مشاهده‌ی نسخه', 'medyar-health-clubs' ); ?></a>
			</div>
		</div>
		<?php if ( $rx_pic ) : ?>
			<div class="bp-illu" aria-hidden="true"><?php echo $rx_pic; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>
	</section>
	<div class="bp-grid bp-grid--side" style="margin-top:24px">
		<section class="bp-card">
			<h2 class="bp-card__title"><?php echo mhc_icon( 'edit' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'پیام پزشک', 'medyar-health-clubs' ); ?></h2>
			<p style="margin:0;font-size:.9375rem;line-height:2.1;padding:16px 18px;background:#fafcfe;border-radius:12px;border:1px solid var(--mns-border)"><?php echo esc_html( $doc_msg !== '' ? $doc_msg : __( 'نسخه آماده است. طبق دستور مصرف کنید.', 'medyar-health-clubs' ) ); ?></p>
			<div class="bp-divider"></div>
			<div class="bp-doc">
				<span class="bp-doc__av"><?php echo MHC_Doctor_Photo::img( is_array( $drow ?? null ) ? (int) ( $drow['user_id'] ?? 0 ) : 0, 56 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<div>
					<b><?php echo esc_html( $doctor_name ? ( 'دکتر ' . $doctor_name ) : __( 'پزشک دوره', 'medyar-health-clubs' ) ); ?></b>
					<span><?php echo esc_html__( 'پزشک باشگاه فشار خون', 'medyar-health-clubs' ); ?></span>
				</div>
				<div><?php if ( $decided_fa ) : ?><span class="bp-small"><?php echo esc_html( $decided_fa ); ?></span><?php endif; ?></div>
			</div>
		</section>
		<section
			class="bp-card"
			style="display:flex;flex-direction:column;gap:16px"
			data-mhc-phase2
			data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>"
			data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>"
			data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>"
			data-mhc-mode="phase2"
		>
			<h2 class="bp-card__title" style="margin:0 !important"><?php echo mhc_icon( 'play' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'پایش بعد از دارو', 'medyar-health-clubs' ); ?></h2>
			<p class="bp-muted" style="margin:0 !important"><?php echo esc_html__( 'هر وقت آماده بودید، با دکمه‌ی زیر پایش را شروع کنید. نوبت‌ها در همان ساعت‌های پایش اولیه است و سر هر نوبت پیامک می‌گیرید.', 'medyar-health-clubs' ); ?></p>
			<button type="button" class="mns-submit-btn" data-mhc-phase2-start><?php echo mhc_icon( 'play' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'شروع پایش بعد از دارو', 'medyar-health-clubs' ); ?></button>
			<div data-mhc-phase2-confirm hidden style="padding:12px;border:1px solid var(--mns-border);border-radius:12px;background:#fafcfe">
				<p style="margin:0 0 10px"><?php echo esc_html__( 'پایش بعد از دارو شروع شود؟', 'medyar-health-clubs' ); ?></p>
				<button type="button" class="mns-submit-btn" data-mhc-phase2-yes style="width:auto;min-width:140px"><?php echo esc_html__( 'بله، شروع کن', 'medyar-health-clubs' ); ?></button>
				<button type="button" class="bp-btn" data-mhc-phase2-no style="margin-inline-start:8px"><?php echo esc_html__( 'انصراف', 'medyar-health-clubs' ); ?></button>
			</div>
			<p class="bp-small" data-mhc-phase2-err hidden style="color:#b32d2e" role="alert"></p>
		</section>
	</div>
<?php elseif ( 'repeat_pending' === $status ) : ?>
	<section class="bp-card bp-now-card bp-now-card--ok">
		<div class="bp-now">
			<div class="bp-now__ico bp-now__ico--ok" aria-hidden="true"><?php echo mhc_icon( 'bp-monitor' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<div class="bp-now__text">
				<div class="bp-now__title"><?php echo esc_html__( 'پزشک خواسته دو روز دیگر هم فشارتان را ثبت کنید', 'medyar-health-clubs' ); ?></div>
				<p class="bp-muted" style="margin:8px 0 0"><?php echo esc_html( $doc_msg !== '' ? $doc_msg : __( 'با دکمه‌ی زیر پایش تکراری را شروع کنید.', 'medyar-health-clubs' ) ); ?></p>
			</div>
		</div>
	</section>
	<section
		class="bp-card"
		style="margin-top:24px;display:flex;flex-direction:column;gap:16px"
		data-mhc-phase2
		data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>"
		data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>"
		data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>"
		data-mhc-mode="repeat"
	>
		<button type="button" class="mns-submit-btn" data-mhc-phase2-start><?php echo esc_html__( 'شروع پایش دوباره', 'medyar-health-clubs' ); ?></button>
		<div data-mhc-phase2-confirm hidden style="padding:12px;border:1px solid var(--mns-border);border-radius:12px;background:#fafcfe">
			<p style="margin:0 0 10px"><?php echo esc_html__( 'پایش دوباره شروع شود؟', 'medyar-health-clubs' ); ?></p>
			<button type="button" class="mns-submit-btn" data-mhc-phase2-yes style="width:auto;min-width:140px"><?php echo esc_html__( 'بله، شروع کن', 'medyar-health-clubs' ); ?></button>
			<button type="button" class="bp-btn" data-mhc-phase2-no style="margin-inline-start:8px"><?php echo esc_html__( 'انصراف', 'medyar-health-clubs' ); ?></button>
		</div>
		<p class="bp-small" data-mhc-phase2-err hidden style="color:#b32d2e" role="alert"></p>
	</section>
<?php elseif ( 'review_after' === $status ) : ?>
	<section class="bp-card bp-now-card bp-now-card--ok">
		<div class="bp-now">
			<div class="bp-now__ico bp-now__ico--ok" aria-hidden="true"><?php echo mhc_icon( 'check' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<div class="bp-now__text">
				<div class="bp-now__title"><?php echo esc_html__( 'پایش بعد از دارو تمام شد', 'medyar-health-clubs' ); ?></div>
				<p class="bp-muted" style="margin:8px 0 0"><?php echo esc_html__( 'گزارش برای پزشک ارسال شد.', 'medyar-health-clubs' ); ?></p>
			</div>
			<?php if ( $rx_row ) : ?>
				<a class="bp-btn" href="<?php echo esc_url( $rx_url ); ?>"><?php echo esc_html__( 'مشاهده‌ی نسخه', 'medyar-health-clubs' ); ?></a>
			<?php endif; ?>
		</div>
	</section>
	<?php
	$mhc_monitor_charts_only = true;
	$mhc_monitor_round = '2';
	include MHC_PLUGIN_DIR . 'public/views/patient/partial-monitor.php';
	?>
<?php elseif ( 'awaiting_result' === $status ) : ?>
	<section class="bp-card bp-now-card">
		<div class="bp-now">
			<div class="bp-now__ico" aria-hidden="true"><?php echo mhc_icon( 'user' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<div class="bp-now__text">
				<div class="bp-now__title"><?php echo esc_html__( 'پیگیری مدیار', 'medyar-health-clubs' ); ?></div>
				<p class="bp-muted" style="margin:8px 0 0"><?php echo esc_html__( 'کارشناس ما نتیجه‌ی دوره را بررسی می‌کند.', 'medyar-health-clubs' ); ?></p>
			</div>
			<span class="bp-badge bp-badge--navy"><?php echo esc_html( $label ); ?></span>
		</div>
	</section>
	<?php if ( $rx_row ) : ?>
		<p style="margin-top:16px"><a class="bp-btn" href="<?php echo esc_url( $rx_url ); ?>"><?php echo esc_html__( 'مشاهده‌ی نسخه', 'medyar-health-clubs' ); ?></a></p>
	<?php endif; ?>
<?php elseif ( 'closed' === $status ) : ?>
	<?php include MHC_PLUGIN_DIR . 'public/views/patient/partial-course-closed.php'; ?>
<?php else : ?>
	<section class="bp-card">
		<h2 style="margin:0 0 8px"><?php echo esc_html( $label ); ?></h2>
		<p class="bp-muted"><?php echo esc_html__( 'ادامه‌ی این مرحله در فازهای بعد فعال می‌شود.', 'medyar-health-clubs' ); ?></p>
	</section>
<?php endif; ?>
