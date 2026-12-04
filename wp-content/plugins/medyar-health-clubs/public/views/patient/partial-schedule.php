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
$default = in_array( '08:00', $hours, true ) ? '08:00' : ( $hours[0] ?? '08:00' );
$days    = MHC_Slots::day_options( $default );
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
			<div class="mns-page-header__badge"><span class="bp-badge"><?php echo esc_html__( 'آمادهٔ شروع پایش', 'medyar-health-clubs' ); ?></span></div>
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'bp-monitor' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'دورهٔ پایش فشار خون', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html( sprintf( __( 'دورهٔ شمارهٔ %1$d · پزشک: %2$s', 'medyar-health-clubs' ), $num, $lead_doc ) ); ?></p>
		</div>
	</div>
</header>
<?php include MHC_PLUGIN_DIR . 'public/views/patient/partial-track.php'; ?>

<div
	class="bp-grid"
	style="grid-template-columns:minmax(0,1fr) 380px;align-items:start"
	data-mhc-schedule
	data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>"
	data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>"
	data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-mhc-start-ymd="<?php echo esc_attr( $first_ymd ); ?>"
	data-mhc-start-hour="<?php echo esc_attr( $default ); ?>"
>
	<section class="bp-card mns-na">
		<h2 class="bp-card__title" style="margin-bottom:6px"><?php echo mhc_icon( 'clock' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'زمان شروع پایش', 'medyar-health-clubs' ); ?></h2>
		<p class="bp-muted" style="margin-bottom:20px"><?php echo esc_html__( 'نوبت اول در ساعتی است که انتخاب می‌کنید؛ سه نوبت بعد ۴، ۸ و ۱۴ ساعت بعد از آن است.', 'medyar-health-clubs' ); ?></p>

		<label class="bp-field-label"><?php echo esc_html__( 'روز شروع', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></label>
		<div class="bp-chips" data-mhc-day-chips>
			<?php foreach ( $days as $d ) : ?>
				<button
					type="button"
					class="bp-chip<?php echo ( $first_ymd === $d['ymd'] ) ? ' is-on' : ''; ?><?php echo ! empty( $d['disabled'] ) ? ' is-disabled' : ''; ?>"
					data-ymd="<?php echo esc_attr( (string) $d['ymd'] ); ?>"
					<?php echo ! empty( $d['disabled'] ) ? ' disabled' : ''; ?>
				><?php echo esc_html( (string) $d['label'] ); ?></button>
			<?php endforeach; ?>
		</div>

		<div class="bp-divider"></div>

		<label class="bp-field-label"><?php echo esc_html__( 'ساعت نوبت اول', 'medyar-health-clubs' ); ?> <small><?php echo esc_html__( 'بین بازهٔ تنظیمات', 'medyar-health-clubs' ); ?></small><span class="mns-req" aria-hidden="true">*</span></label>
		<div class="bp-chips" data-mhc-hour-chips>
			<?php foreach ( $hours as $hh ) : ?>
				<?php
				$lab = $hh;
				if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_persian_digits' ) ) ) {
					$lab = MNS_Format::to_persian_digits( ltrim( substr( $hh, 0, 2 ), '0' ) . ':' . substr( $hh, 3, 2 ) );
					if ( '0' === substr( $hh, 0, 1 ) ) {
						$lab = MNS_Format::to_persian_digits( (string) (int) substr( $hh, 0, 2 ) . ':' . substr( $hh, 3, 2 ) );
					}
				}
				?>
				<button type="button" class="bp-chip<?php echo ( $default === $hh ) ? ' is-on' : ''; ?>" data-hour="<?php echo esc_attr( $hh ); ?>"><?php echo esc_html( $lab ); ?></button>
			<?php endforeach; ?>
		</div>

		<div class="bp-note bp-note--info" style="margin-top:20px">
			<?php echo mhc_icon( 'info' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo esc_html__( 'سر هر نوبت پیامک یادآوری می‌گیرید. هر نوبت نیم ساعت باز است.', 'medyar-health-clubs' ); ?>
		</div>

		<div class="bp-actions" style="margin-top:20px">
			<button type="button" class="mns-submit-btn" data-mhc-schedule-submit><span><?php echo esc_html__( 'شروع پایش', 'medyar-health-clubs' ); ?></span></button>
		</div>
		<p class="bp-small" data-mhc-schedule-err hidden style="color:#b32d2e;margin-top:10px" role="alert" aria-live="polite"></p>
	</section>

	<section class="bp-card bp-card--flush">
		<div class="bp-card__head" style="padding:18px 20px 0">
			<h2 class="bp-card__title"><?php echo mhc_icon( 'calendar' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'برنامهٔ شما', 'medyar-health-clubs' ); ?></h2>
			<span class="bp-badge"><?php echo esc_html__( '۸ نوبت', 'medyar-health-clubs' ); ?></span>
		</div>
		<ul class="bp-slots" data-mhc-schedule-preview></ul>
	</section>
</div>
<style>
.bp-chip.is-disabled,.bp-chip:disabled{opacity:.45;cursor:not-allowed}
.bp-chip{cursor:pointer;border:1px solid var(--mns-border);background:#fff}
button.bp-chip{font:inherit}
@media (max-width:900px){
  [data-mhc-schedule].bp-grid{grid-template-columns:minmax(0,1fr) !important}
}
</style>
