<?php
/**
 * P-01 — role selection.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MHC_UI::boot_icons();

$patient_url = add_query_arg( 'mhc_role', 'patient', MHC_Pages::club_url() );
$doctor_url  = add_query_arg( 'mhc_role', 'doctor', MHC_Pages::club_url() );
$pic_patient = MHC_UI::picture( 'role-patient', 240, 240, '' );
$pic_doctor  = MHC_UI::picture( 'role-doctor', 240, 240, '' );
?>
<div class="bp-public bp-public--entry">
	<div class="bp-card bp-card--entry">
		<span class="bp-badge"><?php echo esc_html__( 'باشگاه فشار خون مدیار', 'medyar-health-clubs' ); ?></span>
		<h1 class="bp-hero__title"><?php echo esc_html__( 'ورود به باشگاه فشار خون', 'medyar-health-clubs' ); ?></h1>
		<p class="bp-muted"><?php echo esc_html__( 'نقش خود را انتخاب کنید. دفعه‌های بعد مستقیم به پنل خودتان می‌روید.', 'medyar-health-clubs' ); ?></p>
		<div class="bp-choices">
			<a class="bp-choice bp-choice--role" href="<?php echo esc_url( $patient_url ); ?>">
				<div class="bp-choice__art" aria-hidden="true">
					<?php
					if ( '' !== $pic_patient ) {
						echo $pic_patient; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					} else {
						echo mhc_icon( 'pulse-heart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					?>
				</div>
				<div>
					<b><?php echo esc_html__( 'بیمار هستم', 'medyar-health-clubs' ); ?></b>
					<span><?php echo esc_html__( 'فشار خونم را دو روز ثبت می‌کنم تا پزشک بررسی کند و نسخه بنویسد.', 'medyar-health-clubs' ); ?></span>
				</div>
				<span class="bp-go" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'chevron' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</a>
			<a class="bp-choice bp-choice--role" href="<?php echo esc_url( $doctor_url ); ?>">
				<div class="bp-choice__art" aria-hidden="true">
					<?php
					if ( '' !== $pic_doctor ) {
						echo $pic_doctor; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					} else {
						echo mhc_icon( 'stethoscope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					?>
				</div>
				<div>
					<b><?php echo esc_html__( 'پزشک هستم', 'medyar-health-clubs' ); ?></b>
					<span><?php echo esc_html__( 'بعد از تأیید مدارک، لینک اختصاصی معرفی بیمار می‌گیرم و گزارش بیمارانم را می‌بینم.', 'medyar-health-clubs' ); ?></span>
				</div>
				<span class="bp-go" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'chevron' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</a>
		</div>
	</div>
</div>
