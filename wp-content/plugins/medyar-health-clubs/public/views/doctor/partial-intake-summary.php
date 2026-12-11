<?php
/**
 * Compact readonly intake summary for doctor/print/admin.
 *
 * @var array<string,mixed>|null $intake
 * @var array<string,mixed>|null $patient
 * @var int                      $patient_uid
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$data = ( is_array( $intake ) && isset( $intake['data'] ) && is_array( $intake['data'] ) ) ? $intake['data'] : array();
$patient = is_array( $patient ?? null ) ? $patient : ( class_exists( 'MHC_Patients' ) ? MHC_Patients::row_for_user( (int) ( $patient_uid ?? 0 ) ) : null );
$gender = is_array( $patient ) ? (string) ( $patient['gender'] ?? '' ) : '';
$gender_fa = ( 'female' === $gender ) ? 'زن' : ( ( 'male' === $gender ) ? 'مرد' : '—' );
$birth = is_array( $patient ) ? (string) ( $patient['birth_date'] ?? '' ) : '';
$age = '—';
if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birth ) ) {
	try {
		$b = new DateTimeImmutable( $birth . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		$age = (string) (int) $b->diff( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->y;
	} catch ( \Throwable $e ) {
		$age = '—';
	}
}
$fa = static function ( $n ) {
	$s = (string) $n;
	$s = strtr( $s, array( '.' => '٫' ) );
	if ( class_exists( 'MNS_Format', false ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		return MNS_Format::digits( $s );
	}
	return strtr( $s, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
};
$h = (string) ( $data['height_cm'] ?? '' );
$w = (string) ( $data['weight_kg'] ?? '' );
$bmi = (string) ( $data['bmi'] ?? '' );
$hw = ( '' !== $h || '' !== $w )
	? trim( ( '' !== $h ? $fa( $h ) : '—' ) . ' · ' . ( '' !== $w ? $fa( $w ) : '—' ) )
	: '—';
$ins = is_array( $patient ) ? trim( (string) ( $patient['insurance_base'] ?? '' ) ) : '';
$conds_map = array(
	'heart' => 'بیماری قلبی', 'kidney' => 'بیماری کلیوی', 'diabetes' => 'دیابت',
	'lipid' => 'چربی خون', 'stroke' => 'سابقه‌ی سکته‌ی مغزی', 'other' => 'سایر',
);
$conds = array();
foreach ( (array) ( $data['conditions'] ?? array() ) as $c ) {
	$conds[] = $conds_map[ (string) $c ] ?? (string) $c;
}
$yn = static function ( $v ) {
	return ! empty( $v ) ? 'بله' : 'خیر';
};
$hx = array();
$hx[] = 'تشخیص قبلی: ' . $yn( $data['hx_diagnosed'] ?? 0 );
if ( ! empty( $data['hx_years'] ) ) {
	$hx[] = 'مدت: ' . (string) $data['hx_years'];
}
$hx[] = 'داروی فعلی فشار: ' . $yn( $data['hx_on_meds'] ?? 0 );
$hx[] = 'بستری: ' . $yn( $data['hx_hospitalized'] ?? 0 );
$meds = array();
foreach ( (array) ( $data['meds'] ?? array() ) as $m ) {
	if ( ! is_array( $m ) ) {
		continue;
	}
	$line = trim( (string) ( $m['name'] ?? '' ) );
	if ( '' === $line ) {
		continue;
	}
	$extra = array();
	foreach ( array( (string) ( $m['dose'] ?? '' ), (string) ( $m['freq'] ?? '' ), (string) ( $m['when'] ?? '' ) ) as $bit ) {
		if ( '' !== $bit ) {
			$extra[] = $fa( $bit );
		}
	}
	if ( $extra ) {
		$line .= ' (' . implode( ' · ', $extra ) . ')';
	}
	$meds[] = $line;
}
$syms = array();
foreach ( (array) ( $data['symptoms'] ?? array() ) as $s ) {
	$syms[] = MHC_Slots::SYMPTOMS[ (string) $s ] ?? (string) $s;
}
if ( ! empty( $data['symptom_other'] ) ) {
	$syms[] = (string) $data['symptom_other'];
}
$notes = (string) ( $data['notes'] ?? '' );
?>
<div class="bp-intake-sum" data-mhc-intake-summary>
	<div class="bp-intake-sum__tiles">
		<div class="bp-intake-sum__tile"><span>سن و جنسیت</span><b><?php echo esc_html( $fa( $age ) . ' سال · ' . $gender_fa ); ?></b></div>
		<div class="bp-intake-sum__tile"><span>قد و وزن</span><b dir="rtl"><?php echo esc_html( $hw ); ?></b></div>
		<div class="bp-intake-sum__tile"><span>BMI</span><b><?php echo esc_html( $bmi !== '' ? $fa( $bmi ) : '—' ); ?></b></div>
		<div class="bp-intake-sum__tile"><span>بیمه</span><b><?php echo esc_html( $ins !== '' ? $ins : '—' ); ?></b></div>
	</div>
	<dl class="bp-intake-sum__dl">
		<div><dt>سابقه‌ی فشار خون</dt><dd><?php echo esc_html( implode(' · ', $hx) ); ?></dd></div>
		<div><dt>سوابق بیماری</dt><dd><?php echo esc_html( $conds ? implode('، ', $conds) : '—' ); ?></dd></div>
		<div><dt>داروهای فعلی</dt><dd><?php echo esc_html( $meds ? implode('؛ ', $meds) : '—' ); ?></dd></div>
		<div><dt>وضعیت فعلی</dt><dd><?php echo esc_html( $syms ? implode('، ', $syms) : '—' ); ?></dd></div>
		<div><dt>توضیح بیمار</dt><dd><?php echo esc_html( $notes !== '' ? $notes : '—' ); ?></dd></div>
	</dl>
</div>
