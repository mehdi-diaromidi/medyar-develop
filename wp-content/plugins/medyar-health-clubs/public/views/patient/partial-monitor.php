<?php
/**
 * P-07 monitoring UI.
 *
 * @var array<string,mixed> $course
 * @var WP_User             $user
 * @var string              $doctor_name
 * @var int                 $num
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cid   = (int) ( $course['id'] ?? 0 );
$round = isset( $mhc_monitor_round ) ? (string) $mhc_monitor_round : MHC_Slots::active_round( $course );
$slots = MHC_Slots::for_course( $cid, $round );
$open  = MHC_Slots::current_open( $slots );
$next  = $open ? null : MHC_Slots::next_waiting( $slots );
$chart = MHC_Slots::chart_payload( $slots );
$rest  = esc_url_raw( rest_url( MHC_REST::NS . '/' ) );
$nonce = wp_create_nonce( 'wp_rest' );
$lead_doc = $doctor_name ? ( 'دکتر ' . $doctor_name ) : __( 'هنوز مشخص نشده', 'medyar-health-clubs' );
$states_list = MHC_Slots::states_for_round( $round );

$recorded_n = 0;
$max_day    = 1;
foreach ( $slots as $s ) {
	if ( 'recorded' === (string) ( $s['status'] ?? '' ) ) {
		++$recorded_n;
	}
	$max_day = max( $max_day, (int) ( $s['day'] ?? 1 ) );
}
$cur_day = 1;
if ( $open ) {
	$cur_day = (int) ( $open['day'] ?? 1 );
} elseif ( $next ) {
	$cur_day = (int) ( $next['day'] ?? 1 );
} else {
	$cur_day = $max_day;
}
if ( '2' === $round ) {
	$badge = sprintf(
		/* translators: 1: current day, 2: total days */
		__( 'پایش بعد از دارو · روز %1$d از %2$d', 'medyar-health-clubs' ),
		$cur_day,
		$max_day
	);
} elseif ( preg_match( '/^r\d+$/', $round ) ) {
	$badge = sprintf(
		/* translators: 1: current day, 2: total days */
		__( 'پایش دوباره · روز %1$d از %2$d', 'medyar-health-clubs' ),
		$cur_day,
		$max_day
	);
} else {
	$badge = sprintf(
		/* translators: 1: current day, 2: total days */
		__( 'پایش اولیه · روز %1$d از %2$d', 'medyar-health-clubs' ),
		$cur_day,
		$max_day
	);
}

$fa = static function ( $n ) {
	$s = (string) $n;
	if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_persian_digits' ) ) ) {
		return MNS_Format::to_persian_digits( $s );
	}
	return $s;
};

$charts_only = ! empty( $mhc_monitor_charts_only );

$slot_title = '';
$until_lab  = '';
if ( $open && ! $charts_only ) {
	$due    = MHC_Slots::utc_to_tehran( (string) $open['due_at'] );
	$closes = MHC_Slots::utc_to_tehran( (string) $open['closes_at'] );
	$idx    = (int) ( $open['idx'] ?? 0 ) + 1;
	$day    = (int) ( $open['day'] ?? 1 );
	$slot_title = sprintf(
		/* translators: 1: slot index, 2: day, 3: time */
		__( 'نوبت %1$s روز %2$s · ساعت %3$s', 'medyar-health-clubs' ),
		$fa( $idx ),
		$fa( $day ),
		MHC_Slots::format_hm( $due )
	);
	$until_lab = sprintf(
		/* translators: time */
		__( 'تا %s باز است', 'medyar-health-clubs' ),
		MHC_Slots::format_hm( $closes )
	);
}

$next_card = '';
if ( ! $charts_only && ! $open && $next ) {
	$due = MHC_Slots::utc_to_tehran( (string) $next['due_at'] );
	$day_names = array( 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه' );
	$day_lab = $due ? ( $day_names[ (int) $due->format( 'w' ) ] ?? '' ) : '';
	$hm = MHC_Slots::format_hm( $due );
	$next_card = sprintf(
		/* translators: 1: weekday, 2: time */
		__( 'نوبت بعدی: %1$s ساعت %2$s', 'medyar-health-clubs' ),
		$day_lab,
		$hm
	);
}
?>
<?php if ( ! $charts_only ) : ?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<div class="mns-page-header__badge"><span class="bp-badge bp-badge--navy"><?php echo esc_html( $badge ); ?></span></div>
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'bp-monitor' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'دوره‌ی پایش فشار خون', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html( sprintf( __( 'دوره‌ی شماره‌ی %1$d · پزشک: %2$s', 'medyar-health-clubs' ), $num, $lead_doc ) ); ?></p>
		</div>
	</div>
</header>
<?php include MHC_PLUGIN_DIR . 'public/views/patient/partial-track.php'; ?>
<?php endif; ?>

<div
	data-mhc-monitor
	data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>"
	data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>"
	data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-mhc-chart="<?php echo esc_attr( wp_json_encode( $chart, JSON_UNESCAPED_UNICODE ) ); ?>"
>
<?php if ( ! $charts_only && $open ) : ?>
	<section class="bp-card mns-na" data-mhc-record-card data-mhc-slot-id="<?php echo esc_attr( (string) (int) $open['id'] ); ?>">
		<div class="bp-card__head">
			<h2 class="bp-card__title"><?php echo mhc_icon( 'arm-cuff' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( $slot_title ); ?></h2>
			<span class="bp-badge bp-badge--navy"><?php echo mhc_icon( 'clock' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( $until_lab ); ?></span>
		</div>
		<div class="bp-arms">
			<div class="bp-arm">
				<div class="bp-arm__head"><i style="background:var(--bp-right)"></i><?php echo esc_html__( 'فشار دست راست', 'medyar-health-clubs' ); ?></div>
				<div class="mns-na__row" style="grid-template-columns:repeat(2,minmax(0,1fr))">
					<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'بالا (سیستولیک)', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><span class="mhc-field-ico" aria-hidden="true"><?php echo mhc_icon( 'activity' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" inputmode="numeric" dir="ltr" data-mhc-f="r_sys" placeholder="۱۲۰"></span><span class="mns-na__err" data-mhc-err="r_sys"></span></label>
					<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'پایین (دیاستولیک)', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><span class="mhc-field-ico" aria-hidden="true"><?php echo mhc_icon( 'activity' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" inputmode="numeric" dir="ltr" data-mhc-f="r_dia" placeholder="۸۰"></span><span class="mns-na__err" data-mhc-err="r_dia"></span></label>
				</div>
			</div>
			<div class="bp-arm">
				<div class="bp-arm__head"><i style="background:var(--bp-left)"></i><?php echo esc_html__( 'فشار دست چپ', 'medyar-health-clubs' ); ?></div>
				<div class="mns-na__row" style="grid-template-columns:repeat(2,minmax(0,1fr))">
					<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'بالا (سیستولیک)', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><span class="mhc-field-ico" aria-hidden="true"><?php echo mhc_icon( 'activity' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" inputmode="numeric" dir="ltr" data-mhc-f="l_sys" placeholder="۱۲۰"></span><span class="mns-na__err" data-mhc-err="l_sys"></span></label>
					<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'پایین (دیاستولیک)', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><span class="mhc-field-ico" aria-hidden="true"><?php echo mhc_icon( 'activity' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" inputmode="numeric" dir="ltr" data-mhc-f="l_dia" placeholder="۸۰"></span><span class="mns-na__err" data-mhc-err="l_dia"></span></label>
				</div>
			</div>
			<div class="bp-arm">
				<div class="bp-arm__head"><?php echo mhc_icon( 'pulse-heart' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'ضربان قلب', 'medyar-health-clubs' ); ?></div>
				<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'در دقیقه', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><span class="mhc-field-ico" aria-hidden="true"><?php echo mhc_icon( 'pulse-heart' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" inputmode="numeric" dir="ltr" data-mhc-f="pulse" placeholder="۷۵"></span><span class="mns-na__err" data-mhc-err="pulse"></span></label>
			</div>
		</div>

		<div class="bp-grid bp-grid--2" style="margin-top:20px;gap:20px">
			<div>
				<label class="bp-field-label"><?php echo esc_html__( 'در چه حالتی فشار گرفتید؟', 'medyar-health-clubs' ); ?> <small><?php echo esc_html__( 'چند انتخاب', 'medyar-health-clubs' ); ?></small></label>
				<div class="bp-chips" data-mhc-chips="states">
					<?php foreach ( $states_list as $k => $lab ) : ?>
						<button type="button" class="bp-chip" data-value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $lab ); ?></button>
					<?php endforeach; ?>
				</div>
				<span class="mns-na__err" data-mhc-err="states"></span>
			</div>
			<div>
				<label class="bp-field-label"><?php echo esc_html__( 'علائم این نوبت', 'medyar-health-clubs' ); ?> <small><?php echo esc_html__( 'چند انتخاب', 'medyar-health-clubs' ); ?></small></label>
				<div class="bp-chips" data-mhc-chips="symptoms" data-mhc-exclusive-none="1">
					<?php foreach ( MHC_Slots::SYMPTOMS as $k => $lab ) : ?>
						<button type="button" class="bp-chip<?php echo 'chest' === $k ? ' bp-chip--bad' : ''; ?>" data-value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $lab ); ?></button>
					<?php endforeach; ?>
				</div>
				<span class="mns-na__err" data-mhc-err="symptoms"></span>
				<p class="bp-small" data-mhc-chest-note hidden style="margin-top:10px"><?php echo esc_html__( 'اگر این علامت شدید است، با ۱۱۵ تماس بگیرید.', 'medyar-health-clubs' ); ?></p>
				<label class="mns-field-block" data-mhc-other-wrap hidden style="margin-top:12px"><span class="mns-field-block__label"><?php echo esc_html__( 'سایر علائم', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><input type="text" data-mhc-f="symptom_other"></span><span class="mns-na__err" data-mhc-err="symptom_other"></span></label>
			</div>
		</div>

		<div style="margin-top:20px">
			<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'توضیحات', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control arp-field-block__control--textarea"><textarea rows="3" data-mhc-f="note" placeholder="<?php echo esc_attr__( 'اگر نکته‌ای هست بنویسید…', 'medyar-health-clubs' ); ?>"></textarea></span></label>
		</div>
		<div class="bp-actions" style="margin-top:20px;justify-content:space-between">
			<span class="bp-small"><?php echo esc_html__( 'بعد از ثبت، عدد قابل اصلاح نیست؛ قبل از ثبت دوباره نگاه کنید.', 'medyar-health-clubs' ); ?></span>
			<button type="button" class="mns-submit-btn" data-mhc-record-submit><span><?php echo esc_html__( 'ثبت این نوبت', 'medyar-health-clubs' ); ?></span></button>
		</div>
		<p class="bp-small" data-mhc-record-err hidden style="color:#b32d2e;margin-top:10px" role="alert" aria-live="polite"></p>
	</section>
<?php elseif ( ! $charts_only && $next_card ) : ?>
	<section class="bp-card bp-now-card">
		<div class="bp-now">
			<div class="bp-now__ico" aria-hidden="true"><?php echo mhc_icon( 'clock' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<div class="bp-now__text">
				<div class="bp-now__title"><?php echo esc_html( $next_card ); ?></div>
				<p class="bp-muted" style="margin:8px 0 0"><?php echo esc_html__( 'سر همان ساعت پیامک یادآوری می‌گیرید و فرم ثبت باز می‌شود.', 'medyar-health-clubs' ); ?></p>
			</div>
			<span class="bp-badge bp-badge--warn"><?php echo esc_html__( 'در انتظار', 'medyar-health-clubs' ); ?></span>
		</div>
	</section>
<?php elseif ( ! $charts_only ) : ?>
	<section class="bp-card bp-now-card bp-now-card--ok">
		<div class="bp-now">
			<div class="bp-now__ico bp-now__ico--ok" aria-hidden="true"><?php echo mhc_icon( 'check' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<div class="bp-now__text">
				<div class="bp-now__title"><?php echo esc_html__( 'پنجره‌ی پایش در حال بسته شدن است', 'medyar-health-clubs' ); ?></div>
				<p class="bp-muted" style="margin:8px 0 0"><?php echo esc_html__( 'پس از بسته شدن آخرین نوبت، گزارش برای پزشک می‌رود.', 'medyar-health-clubs' ); ?></p>
			</div>
		</div>
	</section>
<?php endif; ?>

	<section class="bp-card" style="margin-top:24px">
		<div class="bp-card__head">
			<h2 class="bp-card__title"><?php echo mhc_icon( 'chart-trend' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'نمودار فشار خون', 'medyar-health-clubs' ); ?></h2>
			<span class="bp-small"><?php echo esc_html__( 'با هر ثبت به‌روز می‌شود', 'medyar-health-clubs' ); ?></span>
		</div>
		<div data-mhc-chart-bp></div>
		<div style="margin-top:12px">
			<div class="bp-legend">
				<span class="r"><i></i><b><?php echo esc_html__( 'دست راست · بالا', 'medyar-health-clubs' ); ?></b></span>
				<span class="r"><i class="dash"></i><b><?php echo esc_html__( 'دست راست · پایین', 'medyar-health-clubs' ); ?></b></span>
				<span class="l"><i></i><b><?php echo esc_html__( 'دست چپ · بالا', 'medyar-health-clubs' ); ?></b></span>
				<span class="l"><i class="dash"></i><b><?php echo esc_html__( 'دست چپ · پایین', 'medyar-health-clubs' ); ?></b></span>
				<span class="ref"><i class="dash"></i><b><?php echo esc_html__( 'مرز ۱۴۰ / ۹۰', 'medyar-health-clubs' ); ?></b></span>
				<span class="miss"><i class="miss-dot" aria-hidden="true"></i><b><?php echo esc_html__( 'نوبت ثبت‌نشده (خط از رویش رد می‌شود)', 'medyar-health-clubs' ); ?></b></span>
			</div>
		</div>
		<div class="bp-divider"></div>
		<h2 class="bp-card__title" style="margin-bottom:6px"><?php echo mhc_icon( 'pulse-heart' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'ضربان قلب', 'medyar-health-clubs' ); ?></h2>
		<div data-mhc-chart-hr></div>
	</section>

	<?php if ( empty( $mhc_monitor_hide_slots ) ) : ?>
	<section class="bp-card bp-card--flush" style="margin-top:24px">
		<div class="bp-card__head" style="padding:18px 20px 0">
			<h2 class="bp-card__title"><?php echo mhc_icon( 'list' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'نوبت‌ها', 'medyar-health-clubs' ); ?></h2>
			<span class="bp-badge" data-mhc-slots-count><?php echo esc_html( sprintf( __( '%1$s نوبت از %2$s ثبت شد', 'medyar-health-clubs' ), $fa( $recorded_n ), $fa( count( $slots ) ) ) ); ?></span>
		</div>
		<ul class="bp-slots" data-mhc-slots-table>
			<?php
			$now_utc = MHC_Clock::now_utc();
			$last_day = 0;
			echo '<li class="bp-slot bp-slot--head"><span>نوبت</span><span>زمان ثبت</span><span>دست راست</span><span>دست چپ</span><span>ضربان</span><span>حالت</span></li>';
			foreach ( $slots as $s ) {
				$day = (int) ( $s['day'] ?? 1 );
				if ( $day !== $last_day ) {
					$due = MHC_Slots::utc_to_tehran( (string) $s['due_at'] );
					$j   = ( $due && class_exists( 'MNS_Format' ) ) ? MNS_Format::jdate_short( $due->getTimestamp() ) : '';
					echo '<li class="bp-day">روز ' . esc_html( $fa( $day ) ) . '<span class="bp-small">' . esc_html( $j ) . '</span></li>';
					$last_day = $day;
				}
				$status = (string) ( $s['status'] ?? '' );
				$due_s  = (string) ( $s['due_at'] ?? '' );
				$cls_s  = (string) ( $s['closes_at'] ?? '' );
				$hm     = MHC_Slots::format_hm( MHC_Slots::utc_to_tehran( $due_s ) );
				$is_open = in_array( $status, array( 'waiting', 'open' ), true ) && $due_s <= $now_utc && $now_utc < $cls_s;
				$is_later = in_array( $status, array( 'waiting', 'open' ), true ) && $due_s > $now_utc;
				if ( $is_open ) {
					$until = MHC_Slots::format_hm( MHC_Slots::utc_to_tehran( $cls_s ) );
					echo '<li class="bp-slot is-now"><span class="bp-slot__time">' . esc_html( $hm ) . '</span><span class="bp-slot__span"><span class="bp-badge bp-badge--navy">الان باز است</span><span class="bp-small">تا ' . esc_html( $until ) . ' ثبت کنید؛ فرم بالای همین صفحه است.</span></span></li>';
					continue;
				}
				if ( $is_later ) {
					echo '<li class="bp-slot is-later"><span class="bp-slot__time">' . esc_html( $hm ) . '</span><span class="bp-slot__span bp-small">ساعت ' . esc_html( $hm ) . ' باز می‌شود و پیامک یادآوری می‌گیرید.</span></li>';
					continue;
				}
				if ( 'missed' === $status ) {
					echo '<li class="bp-slot is-missed"><span class="bp-slot__time">' . esc_html( $hm ) . '</span><span class="bp-slot__span"><span class="bp-badge bp-badge--muted">ثبت نشد</span><span class="bp-small">زمان این نوبت گذشت؛ به پزشک گفته می‌شود که این نوبت داده ندارد.</span></span></li>';
					continue;
				}
				if ( 'recorded' === $status ) {
					$rec_hm = MHC_Slots::format_hm( MHC_Slots::utc_to_tehran( (string) ( $s['recorded_at'] ?? '' ) ) );
					$states = array();
					foreach ( (array) ( $s['states'] ?? array() ) as $k ) {
						$states[] = MHC_Slots::STATES[ $k ] ?? $k;
					}
					$meta = implode( ' · ', $states );
					echo '<li class="bp-slot"><span class="bp-slot__time">' . esc_html( $hm ) . '</span><span class="bp-small">' . esc_html( $rec_hm ) . '</span>';
					echo '<span class="bp-slot__val"><i style="background:var(--bp-right)"></i><bdi dir="ltr">' . esc_html( $fa( (int) $s['r_sys'] ) . '/' . $fa( (int) $s['r_dia'] ) ) . '</bdi></span>';
					echo '<span class="bp-slot__val"><i style="background:var(--bp-left)"></i><bdi dir="ltr">' . esc_html( $fa( (int) $s['l_sys'] ) . '/' . $fa( (int) $s['l_dia'] ) ) . '</bdi></span>';
					echo '<span>' . esc_html( $fa( (int) $s['pulse'] ) ) . '</span><span class="bp-small">' . esc_html( $meta ) . '</span></li>';
				}
			}
			?>
		</ul>
	</section>
	<?php endif; ?>
</div>
<style>
@media (max-width:900px){
  .bp-arms{grid-template-columns:minmax(0,1fr) !important}
  .bp-grid--2{grid-template-columns:minmax(0,1fr) !important}
}
button.bp-chip{cursor:pointer;font:inherit}
.mns-na__err:empty{display:none}
.mns-na__err{display:block;margin-top:6px;color:var(--mns-danger,#b32d2e);font-size:.8125rem;font-weight:600}
</style>
