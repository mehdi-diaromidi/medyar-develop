<?php
/**
 * D-06 Write prescription.
 *
 * @var WP_User $user
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cid = isset( $_GET['course'] ) ? absint( $_GET['course'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$course = MHC_Doctor_Decisions::owned_course( $cid, (int) $user->ID );
if ( is_wp_error( $course ) ) {
	echo '<p class="bp-muted" style="padding:24px">' . esc_html( $course->get_error_message() ) . '</p>';
	return;
}
$status = (string) ( $course['status'] ?? '' );
if ( 'review' !== $status ) {
	echo '<p class="bp-muted" style="padding:24px">' . esc_html__( 'این دوره در وضعیت نوشتن نسخه نیست.', 'medyar-health-clubs' ) . '</p>';
	echo '<p><a class="bp-btn" href="' . esc_url( add_query_arg( 'course', $cid, MHC_Pages::panel_url( 'doctor', 'course' ) ) ) . '">' . esc_html__( 'بازگشت به گزارش', 'medyar-health-clubs' ) . '</a></p>';
	return;
}
if ( MHC_Prescriptions::for_course( $cid ) ) {
	echo '<p class="bp-muted" style="padding:24px">' . esc_html__( 'نسخه قبلاً ثبت شده و قابل ویرایش نیست.', 'medyar-health-clubs' ) . '</p>';
	return;
}

$uid  = (int) ( $course['patient_user_id'] ?? 0 );
$name = trim( (string) get_user_meta( $uid, 'first_name', true ) . ' ' . (string) get_user_meta( $uid, 'last_name', true ) );
if ( '' === $name ) {
	$u    = get_userdata( $uid );
	$name = $u ? (string) $u->display_name : 'بیمار';
}
$patient = MHC_Patients::row_for_user( $uid );
$intake  = MHC_Intakes::for_course( $cid );
$slots   = MHC_Slots::for_course( $cid, '1' );
$report  = MHC_Reports::summarize( $slots );
$back    = add_query_arg( 'course', $cid, MHC_Pages::panel_url( 'doctor', 'course' ) );
$rest    = esc_url_raw( rest_url( MHC_REST::NS . '/' ) );
$nonce   = wp_create_nonce( 'wp_rest' );
$suggest = MHC_Prescriptions::suggest_names( (int) $user->ID );
$av      = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 );

$fa = static function ( $n ) {
	if ( null === $n || '' === $n ) {
		return '—';
	}
	$s = strtr( (string) $n, array( '.' => '٫' ) );
	$map = array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' );
	if ( class_exists( 'MNS_Format', false ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		$s = MNS_Format::digits( $s );
	}
	return strtr( $s, $map );
};

$age = '';
if ( ! empty( $patient['birth_date'] ) ) {
	try {
		$bd = new DateTimeImmutable( (string) $patient['birth_date'] );
		$age = (string) $bd->diff( new DateTimeImmutable( 'now' ) )->y;
	} catch ( \Throwable $e ) {
		$age = '';
	}
}
$gender = ( 'female' === (string) ( $patient['gender'] ?? '' ) ) ? 'زن' : ( ( 'male' === (string) ( $patient['gender'] ?? '' ) ) ? 'مرد' : '' );
$bmi = '';
$data = is_array( $intake['data'] ?? null ) ? $intake['data'] : ( is_string( $intake['data'] ?? null ) ? json_decode( (string) $intake['data'], true ) : array() );
if ( ! is_array( $data ) ) {
	$data = array();
}
$h = (float) ( $data['height_cm'] ?? $data['height'] ?? 0 );
$w = (float) ( $data['weight_kg'] ?? $data['weight'] ?? 0 );
if ( isset( $data['bmi'] ) && '' !== (string) $data['bmi'] && null !== $data['bmi'] ) {
	$bmi = (float) $data['bmi'];
} elseif ( $h > 0 && $w > 0 ) {
	$bmi = round( $w / ( ( $h / 100 ) * ( $h / 100 ) ), 1 );
}
$meds = array();
foreach ( (array) ( $data['meds'] ?? array() ) as $m ) {
	if ( is_array( $m ) && ! empty( $m['name'] ) ) {
		$meds[] = (string) $m['name'] . ( ! empty( $m['dose'] ) ? ' ' . $m['dose'] : '' );
	}
}
$sub = array();
if ( '' !== $age ) {
	$sub[] = $fa( $age ) . ' ساله';
}
if ( '' !== $gender ) {
	$sub[] = $gender;
}
if ( '' !== (string) $bmi ) {
	$sub[] = 'BMI ' . $fa( $bmi );
}
if ( $meds ) {
	$sub[] = 'داروهای فعلی: ' . implode('، ', $meds );
}
$pair = static function ( $arm ) use ( $fa ) {
	if ( ! is_array( $arm ) || null === ( $arm['sys'] ?? null ) ) {
		return '—';
	}
	return $fa( (int) $arm['sys'] ) . '/' . $fa( (int) $arm['dia'] );
};
$am = $report['morning'] ?? array();
$pm = $report['night'] ?? array();
$am_txt = (string) ( $am['summary'] ?? '' );
if ( '' === $am_txt || null === $am_txt ) {
	$am_txt = $pair( $am['r'] ?? null );
}
$pm_txt = (string) ( $pm['summary'] ?? '' );
if ( '' === $pm_txt || null === $pm_txt ) {
	$pm_txt = $pair( $pm['r'] ?? null );
}
$am_txt = $fa( $am_txt );
$pm_txt = $fa( $pm_txt );

$routes = MHC_Prescriptions::ROUTES;
$freqs  = MHC_Prescriptions::FREQS;
$times  = MHC_Prescriptions::TIMES;

$valid_default = '';
if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'g2j' ) ) ) {
	$dt = ( new DateTimeImmutable( '@' . MHC_Clock::now() ) )->setTimezone( new DateTimeZone( MHC_Clock::tz() ) )->modify( '+3 months' );
	list( $jy, $jm, $jd ) = MNS_Format::g2j( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
	$valid_default = sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
	if ( is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		$valid_default = MNS_Format::digits( $valid_default );
	}
}
?>
<header class="mns-page-header">
	<p class="mns-breadcrumb"><a href="<?php echo esc_url( $back ); ?>"><span class="mns-breadcrumb__icon"><?php echo mhc_icon( 'chevron-right' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php echo esc_html__( 'بازگشت به گزارش بیمار', 'medyar-health-clubs' ); ?></a></p>
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'rx' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html__( 'نوشتن نسخه', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'دستور دارویی را مثل نسخهٔ کاغذی پر کنید؛ بیمار همین را در پنل و PDF می‌بیند.', 'medyar-health-clubs' ); ?></p>
		</div>
	</div>
</header>

<div
	class="bp-stack mns-na"
	data-mhc-rx-form
	data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>"
	data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>"
	data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-mhc-suggest="<?php echo esc_attr( wp_json_encode( $suggest, JSON_UNESCAPED_UNICODE ) ); ?>"
>
	<div class="bp-card" style="margin-bottom:24px;padding:16px 20px">
		<div class="bp-grid bp-rx-summary">
			<div class="bp-doc">
				<span class="bp-doc__av"><?php echo esc_html( $av ); ?></span>
				<div>
					<b><?php echo esc_html( $name ); ?></b>
					<span><?php echo esc_html( implode( ' · ', $sub ) ); ?></span>
				</div>
			</div>
			<div class="bp-facts" style="--n:2">
				<div><span><?php echo esc_html__( 'میانگین صبح', 'medyar-health-clubs' ); ?></span><b><bdi dir="ltr"><?php echo esc_html( $am_txt ); ?></bdi></b></div>
				<div><span><?php echo esc_html__( 'میانگین شب', 'medyar-health-clubs' ); ?></span><b><bdi dir="ltr"><?php echo esc_html( $pm_txt ); ?></bdi></b></div>
			</div>
		</div>
	</div>

	<div data-mhc-rx-drugs>
		<?php
		$n = 1;
		include MHC_PLUGIN_DIR . 'public/views/doctor/partial-rx-drug.php';
		?>
	</div>
	<datalist id="mhc-rx-suggest">
		<?php foreach ( $suggest as $s ) : ?>
			<option value="<?php echo esc_attr( $s ); ?>"></option>
		<?php endforeach; ?>
	</datalist>
	<button type="button" class="bp-add" data-mhc-rx-add style="border:0;background:transparent;cursor:pointer;margin:0 0 16px"><?php echo mhc_icon( 'plus' ) ?: '+'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'افزودن دارو', 'medyar-health-clubs' ); ?></button>

	<div class="bp-card">
		<h2 class="bp-card__title" style="margin-bottom:16px"><?php echo mhc_icon( 'link' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'کد پیگیری و پیام', 'medyar-health-clubs' ); ?></h2>
		<div class="mns-na__row" style="grid-template-columns:repeat(2,minmax(0,1fr))">
			<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'کد پیگیری نسخه (سامانهٔ بیمه)', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control"><span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'file-text' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" data-mhc-rx-tracking dir="ltr" required></span></label>
			<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'اعتبار تا', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control"><span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'calendar' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><input type="text" data-mhc-rx-valid data-mns-jdate="rx_valid" readonly autocomplete="off" dir="ltr" placeholder="<?php echo esc_attr__( 'انتخاب تاریخ', 'medyar-health-clubs' ); ?>" value="<?php echo esc_attr( $valid_default ); ?>" required></span></label>
		</div>
		<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'پیام به بیمار', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control arp-field-block__control--textarea"><textarea rows="3" data-mhc-rx-msg placeholder="<?php echo esc_attr__( 'مثلاً از فردا صبح شروع کنید و بعد از ۵ روز دوباره فشار بگیرید…', 'medyar-health-clubs' ); ?>"></textarea></span></label>
	</div>

	<div class="bp-card" style="margin-top:24px;padding:16px 20px">
		<div class="bp-between bp-rx-actions">
			<span class="bp-small"><?php echo esc_html__( 'بعد از ثبت، نسخه قابل ویرایش نیست و به بیمار پیامک می‌رود.', 'medyar-health-clubs' ); ?></span>
			<div class="bp-row" style="gap:10px;display:flex;flex-wrap:wrap">
				<button type="button" class="bp-btn bp-btn--quiet" data-mhc-rx-preview><?php echo mhc_icon( 'file' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__( 'پیش‌نمایش نسخه', 'medyar-health-clubs' ); ?></button>
				<button type="button" class="mns-submit-btn" data-mhc-rx-submit style="width:auto;min-width:260px"><span><?php echo esc_html__( 'ثبت نسخه و ارسال پیامک', 'medyar-health-clubs' ); ?></span></button>
			</div>
		</div>
		<p class="bp-small" data-mhc-rx-err hidden style="color:#b32d2e;margin-top:10px" role="alert" aria-live="polite"></p>
		<div data-mhc-rx-confirm hidden style="margin-top:14px;padding:12px 14px;border:1px solid var(--mns-border);border-radius:12px;background:#fafcfe">
			<p style="margin:0 0 10px"><?php echo esc_html__( 'بعد از ثبت قابل ویرایش نیست و پیامک برای بیمار می‌رود. تأیید می‌کنید؟', 'medyar-health-clubs' ); ?></p>
			<div style="display:flex;gap:10px;flex-wrap:wrap">
				<button type="button" class="mns-submit-btn" data-mhc-rx-confirm-yes style="width:auto;min-width:160px"><?php echo esc_html__( 'بله، ثبت کن', 'medyar-health-clubs' ); ?></button>
				<button type="button" class="bp-btn" data-mhc-rx-confirm-no><?php echo esc_html__( 'انصراف', 'medyar-health-clubs' ); ?></button>
			</div>
		</div>
	</div>

	<dialog data-mhc-rx-dialog class="bp-rx-dialog">
		<form method="dialog" style="margin:0">
			<div class="bp-between" style="margin-bottom:12px">
				<strong><?php echo esc_html__( 'پیش‌نمایش نسخه', 'medyar-health-clubs' ); ?></strong>
				<button type="submit" class="bp-btn bp-btn--quiet"><?php echo esc_html__( 'بستن', 'medyar-health-clubs' ); ?></button>
			</div>
			<div data-mhc-rx-preview-body></div>
		</form>
	</dialog>

	<template data-mhc-rx-tpl>
		<?php
		$n = 0;
		include MHC_PLUGIN_DIR . 'public/views/doctor/partial-rx-drug.php';
		?>
	</template>
</div>
<?php
unset( $report, $intake );
