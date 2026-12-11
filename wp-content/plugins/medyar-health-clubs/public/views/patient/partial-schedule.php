<?php
/**
 * P-06 start schedule.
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

$cid     = (int) ( $course['id'] ?? 0 );
$hours   = MHC_Slots::start_hour_options();
$days    = MHC_Slots::day_options();
$per_day = count( MHC_Slots::offsets() );
$fa      = static function ( string $v ): string {
	return class_exists( 'MNS_Format' ) ? MNS_Format::digits( $v ) : $v;
};
$hour_label = static function ( string $hh ) use ( $fa ): string {
	return $fa( (string) (int) substr( $hh, 0, 2 ) . ':' . substr( $hh, 3, 2 ) );
};
// Wake-up hour is the patient's own answer: nothing preselected. Day: first open one.
$first_ymd = '';
foreach ( $days as $d ) {
	if ( empty( $d['disabled'] ) ) {
		$first_ymd = (string) $d['ymd'];
		break;
	}
}
$rest  = esc_url_raw( rest_url( MHC_REST::NS . '/' ) );
$nonce = wp_create_nonce( 'wp_rest' );
$lead_doc = $doctor_name ? ( 'دکتر ' . $doctor_name ) : __( 'هنوز مشخص نشده', 'medyar-health-clubs' );
?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<div class="mns-page-header__badge"><span class="bp-badge"><?php echo esc_html__( 'آماده‌ی شروع پایش', 'medyar-health-clubs' ); ?></span></div>
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'bp-monitor' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'دوره‌ی پایش فشار خون', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html( sprintf( __( 'دوره‌ی شماره‌ی %1$d · پزشک: %2$s', 'medyar-health-clubs' ), $num, $lead_doc ) ); ?></p>
		</div>
	</div>
</header>
<?php include MHC_PLUGIN_DIR . 'public/views/patient/partial-track.php'; ?>

<div
	class="bp-sched"
	data-mhc-schedule
	data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>"
	data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>"
	data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-mhc-start-ymd="<?php echo esc_attr( $first_ymd ); ?>"
	data-mhc-start-hour=""
>
	<section class="bp-card bp-sched__form">
		<header class="bp-sched__head">
			<h2 class="bp-card__title"><?php echo esc_html__( 'برنامه‌ی اندازه‌گیری‌تان را بسازیم', 'medyar-health-clubs' ); ?></h2>
			<p><?php echo esc_html( sprintf( /* translators: %s: readings per day */ __( 'پایش دو روز طول می‌کشد و روزی %s بار فشارتان را اندازه می‌گیرید. به دو سؤال کوتاه زیر جواب دهید تا ساعت‌ها را با روال روزانه‌تان هماهنگ کنیم.', 'medyar-health-clubs' ), $fa( (string) $per_day ) ) ); ?></p>
		</header>

		<div class="bp-sched__step" role="group" aria-labelledby="bp-sched-hour">
			<p class="bp-sched__label" id="bp-sched-hour"><span class="bp-sec__n">۱</span><?php echo esc_html__( 'صبح‌ها معمولاً چه ساعتی بیدار می‌شوید؟', 'medyar-health-clubs' ); ?></p>
			<p class="bp-sched__hint"><?php echo esc_html__( 'اولین اندازه‌گیری هر روز همین ساعت است؛ پیش از صبحانه و داروی فشار.', 'medyar-health-clubs' ); ?></p>
			<div class="bp-sched__hours" data-mhc-hour-chips>
				<?php foreach ( $hours as $hh ) : ?>
					<button type="button" class="bp-houropt" data-hour="<?php echo esc_attr( $hh ); ?>" aria-pressed="false"><?php echo esc_html( $hour_label( $hh ) ); ?></button>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="bp-sched__step" role="group" aria-labelledby="bp-sched-day">
			<p class="bp-sched__label" id="bp-sched-day"><span class="bp-sec__n">۲</span><?php echo esc_html__( 'از کدام روز شروع کنیم؟', 'medyar-health-clubs' ); ?></p>
			<div class="bp-sched__days" data-mhc-day-chips>
				<?php foreach ( $days as $d ) : ?>
					<?php
					$off = ! empty( $d['disabled'] );
					$on  = $first_ymd === $d['ymd'];
					?>
					<button
						type="button"
						class="bp-dayopt<?php echo $on ? ' is-on' : ''; ?>"
						data-ymd="<?php echo esc_attr( (string) $d['ymd'] ); ?>"
						data-past="<?php echo esc_attr( implode( ',', (array) ( $d['past_hours'] ?? array() ) ) ); ?>"
						data-date="<?php echo esc_attr( (string) $d['date'] ); ?>"
						aria-pressed="<?php echo $on ? 'true' : 'false'; ?>"
						<?php echo $off ? ' disabled data-closed="1"' : ''; ?>
					>
						<small><?php echo esc_html( (string) $d['rel'] ); ?></small>
						<b><?php echo esc_html( (string) $d['weekday'] ); ?></b>
						<span data-mhc-day-note><?php echo esc_html( $off ? __( 'ساعت‌های امروز گذشته', 'medyar-health-clubs' ) : (string) $d['date'] ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="bp-sched__build" data-mhc-build-wrap>
			<p class="bp-sched__err" data-mhc-schedule-err hidden role="alert" aria-live="polite"></p>
			<button type="button" class="mns-submit-btn bp-sched__go" data-mhc-schedule-build><span><?php echo esc_html__( 'ساخت برنامه‌ی من', 'medyar-health-clubs' ); ?></span></button>
		</div>

		<div class="bp-fold bp-sched__result" data-mhc-plan-wrap inert>
			<div class="bp-fold__in">
				<div class="bp-sched__result-in">
					<p class="bp-sched__label"><?php echo esc_html__( 'برنامه‌ی شما', 'medyar-health-clubs' ); ?></p>
					<div class="bp-plan" data-mhc-schedule-preview aria-live="polite"></div>
					<div class="bp-sched__go-row">
						<p class="bp-sched__note">
							<span aria-hidden="true"><?php echo mhc_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php echo esc_html__( 'سر هر نوبت پیامک یادآوری برایتان می‌فرستیم.', 'medyar-health-clubs' ); ?>
						</p>
						<button type="button" class="mns-submit-btn bp-sched__go" data-mhc-schedule-submit><span><?php echo esc_html__( 'شروع پایش', 'medyar-health-clubs' ); ?></span></button>
					</div>
					<p class="bp-sched__err" data-mhc-start-err hidden role="alert" aria-live="polite"></p>
				</div>
			</div>
		</div>
	</section>
</div>
