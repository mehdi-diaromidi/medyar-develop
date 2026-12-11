<?php
/**
 * P-05 intake form / readonly.
 *
 * @var array<string,mixed> $course
 * @var WP_User             $user
 * @var array<string,mixed>|null $intake
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$uid      = (int) $user->ID;
$cid      = (int) ( $course['id'] ?? 0 );
$readonly = is_array( $intake );
$data     = $readonly ? (array) ( $intake['data'] ?? array() ) : array();
$patient  = MHC_Patients::for_course( $course );
$gender   = is_array( $patient ) ? (string) ( $patient['gender'] ?? '' ) : '';
$birth    = is_array( $patient ) ? (string) ( $patient['birth_date'] ?? '' ) : '';
$age      = null;
if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birth ) ) {
	try {
		$b   = new DateTimeImmutable( $birth . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		$age = (int) $b->diff( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->y;
	} catch ( \Throwable $e ) {
		$age = null;
	}
}
$gender_label = ( 'female' === $gender ) ? 'زن' : ( ( 'male' === $gender ) ? 'مرد' : ( $gender ?: '—' ) );
$age_label    = null !== $age ? ( $age . ' سال (از تاریخ تولد)' ) : '—';
$h            = $readonly ? (string) ( $data['height_cm'] ?? '' ) : '';
$w            = $readonly ? (string) ( $data['weight_kg'] ?? '' ) : '';
$bmi          = $readonly ? (string) ( $data['bmi'] ?? '' ) : '—';
$conds_sel    = $readonly ? (array) ( $data['conditions'] ?? array() ) : array();
$syms_sel     = $readonly ? (array) ( $data['symptoms'] ?? array() ) : array();
$meds         = $readonly ? (array) ( $data['meds'] ?? array() ) : array( array( 'name' => '', 'dose' => '', 'freq' => '', 'when' => '' ) );
if ( ! $meds ) {
	$meds = array( array( 'name' => '', 'dose' => '', 'freq' => '', 'when' => '' ) );
}
$conds = array(
	'heart'    => 'بیماری قلبی',
	'kidney'   => 'بیماری کلیوی',
	'diabetes' => 'دیابت',
	'lipid'    => 'چربی خون',
	'stroke'   => 'سابقه‌ی سکته‌ی مغزی',
	'other'    => 'سایر بیماری‌ها',
);
$sym_labels = array(
	'none'        => 'هیچ‌کدام',
	'headache'    => 'سردرد',
	'dizzy'       => 'سرگیجه',
	'palpitation' => 'تپش قلب',
	'blurred'     => 'تاری دید',
);
$since_map = array(
	'<1'  => 'کمتر از ۱ سال',
	'1-3' => '۱ تا ۳ سال',
	'3-5' => '۳ تا ۵ سال',
	'>5'  => 'بیش از ۵ سال',
);
if ( ! defined( 'MHC_MED_ROWS_MAX' ) ) {
	define( 'MHC_MED_ROWS_MAX', 8 );
}
$freq_opts = array( 'روزی ۱ بار', 'روزی ۲ بار', 'روزی ۳ بار', 'روزی ۴ بار', 'هر شب', 'هفته‌ای چند بار' );
$when_opts = array( 'صبح', 'ظهر', 'عصر', 'شب', 'هنگام نیاز' );
$rest      = esc_url_raw( rest_url( MHC_REST::NS . '/' ) );
$nonce     = wp_create_nonce( 'wp_rest' );
$dis       = $readonly ? ' disabled' : '';

$yn = static function ( string $name, $val, bool $ro ) {
	$yes = ! empty( $val );
	echo '<div class="mns-field-block"><span class="arp-field-block__control mns-na__gender">';
	echo '<label class="mns-na__opt"><input type="radio" name="' . esc_attr( $name ) . '" value="1"' . checked( $yes, true, false ) . ( $ro ? ' disabled' : '' ) . '><span>بله</span></label>';
	echo '<label class="mns-na__opt"><input type="radio" name="' . esc_attr( $name ) . '" value="0"' . checked( $yes, false, false ) . ( $ro ? ' disabled' : '' ) . '><span>خیر</span></label>';
	echo '</span></div>';
};
?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'file-text' ) ?: ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'پرونده‌ی اولیه', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'این اطلاعات را پزشک قبل از دیدن نمودار فشار شما می‌خواند. بعد از ثبت قابل ویرایش نیست.', 'medyar-health-clubs' ); ?></p>
		</div>
	</div>
</header>
<?php include MHC_PLUGIN_DIR . 'public/views/patient/partial-track.php'; ?>

<form
	class="bp-sheet mns-na"
	data-mhc-intake
	data-mhc-course-id="<?php echo esc_attr( (string) $cid ); ?>"
	data-mhc-rest-url="<?php echo esc_attr( $rest ); ?>"
	data-mhc-rest-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-mhc-readonly="<?php echo $readonly ? '1' : '0'; ?>"
	novalidate
>
	<div class="bp-sec">
		<div class="bp-sec__head"><span class="bp-sec__n">۱</span><h2 class="bp-sec__title"><?php echo esc_html__( 'اطلاعات فردی', 'medyar-health-clubs' ); ?></h2></div>
		<div class="mns-na__row bp-info-row">
			<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'سن', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><input type="text" value="<?php echo esc_attr( $age_label ); ?>" disabled data-mhc-age></span></label>
			<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'جنسیت', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><input type="text" value="<?php echo esc_attr( $gender_label ); ?>" disabled></span></label>
			<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'قد (سانتی‌متر)', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control"><input type="text" name="height_cm" inputmode="decimal" dir="ltr" value="<?php echo esc_attr( $h ); ?>" required<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-mhc-height></span></label>
			<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'وزن (کیلوگرم)', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span><span class="arp-field-block__control"><input type="text" name="weight_kg" inputmode="decimal" dir="ltr" value="<?php echo esc_attr( $w ); ?>" required<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-mhc-weight></span></label>
		</div>
		<?php $bmi_on = '' !== $h && '' !== $w && '—' !== $bmi && '' !== $bmi; ?>
		<div class="bp-fold bp-fold--bmi<?php echo $bmi_on ? ' is-open' : ''; ?>" data-mhc-bmi-wrap aria-live="polite">
			<div class="bp-fold__in"><p class="bp-bmi"><?php echo esc_html__( 'شاخص توده‌ی بدن:', 'medyar-health-clubs' ); ?> <b data-mhc-bmi><?php echo esc_html( $bmi ); ?></b></p></div>
		</div>
	</div>

	<div class="bp-sec">
		<div class="bp-sec__head"><span class="bp-sec__n">۲</span><h2 class="bp-sec__title"><?php echo esc_html__( 'سابقه‌ی فشار خون', 'medyar-health-clubs' ); ?></h2></div>
		<div class="bp-qs">
		<div class="bp-q"><p><?php echo esc_html__( 'قبلاً تشخیص فشار خون بالا داشته‌اید؟', 'medyar-health-clubs' ); ?></p><div class="bp-q__ctl"><?php $yn( 'hx_diagnosed', $data['hx_diagnosed'] ?? 0, $readonly ); ?></div></div>
		<?php $hx_yes = ! empty( $data['hx_diagnosed'] ); ?>
		<div class="bp-fold<?php echo $hx_yes ? ' is-open' : ''; ?>" data-mhc-hx-since-wrap<?php echo $hx_yes ? '' : ' inert'; ?>>
		<div class="bp-fold__in">
		<div class="bp-q bp-q--sub">
			<p><?php echo esc_html__( 'از چه زمانی؟', 'medyar-health-clubs' ); ?></p>
			<div class="bp-q__ctl bp-q__ctl--select">
				<label class="mns-field-block">
					<span class="arp-field-block__control arp-field-block__control--select">
						<select name="hx_since" class="arp-select-native" data-mns-select aria-label="<?php echo esc_attr__( 'از چه زمانی؟', 'medyar-health-clubs' ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
							<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option>
							<?php foreach ( $since_map as $k => $lab ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( (string) ( $data['hx_since'] ?? '' ), $k ); ?>><?php echo esc_html( $lab ); ?></option>
							<?php endforeach; ?>
						</select><span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					</span>
				</label>
			</div>
		</div>
		</div>
		</div>
		<div class="bp-q"><p><?php echo esc_html__( 'الان داروی فشار خون مصرف می‌کنید؟', 'medyar-health-clubs' ); ?></p><div class="bp-q__ctl"><?php $yn( 'hx_on_meds', $data['hx_on_meds'] ?? 0, $readonly ); ?></div></div>
		<div class="bp-q"><p><?php echo esc_html__( 'تا حالا به خاطر فشار خون بستری شده‌اید؟', 'medyar-health-clubs' ); ?></p><div class="bp-q__ctl"><?php $yn( 'hx_hospitalized', $data['hx_hospitalized'] ?? 0, $readonly ); ?></div></div>
		</div>
	</div>

	<div class="bp-sec">
		<div class="bp-sec__head"><span class="bp-sec__n">۳</span><h2 class="bp-sec__title"><?php echo esc_html__( 'سوابق بیماری', 'medyar-health-clubs' ); ?></h2><span class="bp-small"><?php echo esc_html__( 'هر کدام را دارید انتخاب کنید', 'medyar-health-clubs' ); ?></span></div>
		<div class="bp-chips" data-mhc-chips="conditions">
			<?php foreach ( $conds as $k => $lab ) : ?>
				<button type="button" class="bp-chip<?php echo in_array( $k, $conds_sel, true ) ? ' is-on' : ''; ?>" data-value="<?php echo esc_attr( $k ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $lab ); ?></button>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="bp-sec">
		<div class="bp-sec__head"><span class="bp-sec__n">۴</span><h2 class="bp-sec__title"><?php echo esc_html__( 'داروهای مصرفی', 'medyar-health-clubs' ); ?></h2></div>
		<?php
		$med_rows  = $readonly ? $meds : array_pad( array_values( $meds ), MHC_MED_ROWS_MAX, array() );
		$med_shown = max( 1, count( $meds ) );
		?>
		<div class="bp-meds" data-mhc-meds>
			<?php foreach ( $med_rows as $mi => $med ) : ?>
				<?php
				$med_hidden = $mi >= $med_shown;
				$med_dis    = ( $readonly || $med_hidden ) ? ' disabled' : '';
				?>
				<div class="mns-na__row bp-med-row" data-mhc-med-row<?php echo $med_hidden ? ' hidden' : ''; ?>>
					<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'نام دارو', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><input type="text" name="med_name[]" maxlength="120" autocomplete="off" placeholder="<?php echo esc_attr__( 'مثلاً لوزارتان', 'medyar-health-clubs' ); ?>" value="<?php echo esc_attr( (string) ( $med['name'] ?? '' ) ); ?>"<?php echo $med_dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>></span></label>
					<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'مقدار', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><input type="text" name="med_dose[]" maxlength="60" autocomplete="off" placeholder="<?php echo esc_attr__( 'مثلاً ۵۰ میلی‌گرم', 'medyar-health-clubs' ); ?>" value="<?php echo esc_attr( (string) ( $med['dose'] ?? '' ) ); ?>"<?php echo $med_dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>></span></label>
					<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'دفعات در روز', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control arp-field-block__control--select"><select name="med_freq[]" class="arp-select-native" data-mns-select aria-label="<?php echo esc_attr__( 'دفعات در روز', 'medyar-health-clubs' ); ?>"<?php echo $med_dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option><?php foreach ( $freq_opts as $fo ) : ?><option value="<?php echo esc_attr( $fo ); ?>" <?php selected( (string) ( $med['freq'] ?? '' ), $fo ); ?>><?php echo esc_html( $fo ); ?></option><?php endforeach; ?></select><span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span></label>
					<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'زمان مصرف', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control arp-field-block__control--select"><select name="med_when[]" class="arp-select-native" data-mns-select aria-label="<?php echo esc_attr__( 'زمان مصرف', 'medyar-health-clubs' ); ?>"<?php echo $med_dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option><?php foreach ( $when_opts as $wo ) : ?><option value="<?php echo esc_attr( $wo ); ?>" <?php selected( (string) ( $med['when'] ?? '' ), $wo ); ?>><?php echo esc_html( $wo ); ?></option><?php endforeach; ?></select><span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span></label>
					<?php if ( ! $readonly && $mi > 0 ) : ?>
						<button type="button" class="bp-trash bp-med-row__del" data-mhc-med-del aria-label="<?php echo esc_attr__( 'حذف دارو', 'medyar-health-clubs' ); ?>"><?php echo mhc_icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
					<?php else : ?>
						<span></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php if ( ! $readonly ) : ?>
			<button type="button" class="mns-btn-outline bp-med-add" data-mhc-med-add<?php echo $med_shown >= MHC_MED_ROWS_MAX ? ' hidden' : ''; ?>>
				<span aria-hidden="true"><?php echo mhc_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span><?php echo esc_html__( 'افزودن دارو', 'medyar-health-clubs' ); ?></span>
			</button>
		<?php endif; ?>
	</div>

	<div class="bp-sec">
		<div class="bp-sec__head"><span class="bp-sec__n">۵</span><h2 class="bp-sec__title"><?php echo esc_html__( 'وضعیت فعلی', 'medyar-health-clubs' ); ?></h2></div>
		<label class="bp-field-label"><?php echo esc_html__( 'اخیراً کدام را داشته‌اید؟', 'medyar-health-clubs' ); ?></label>
		<div class="bp-chips" data-mhc-chips="symptoms" data-mhc-exclusive-none="1">
			<?php foreach ( $sym_labels as $k => $lab ) : ?>
				<button type="button" class="bp-chip<?php echo in_array( $k, $syms_sel, true ) ? ' is-on' : ''; ?>" data-value="<?php echo esc_attr( $k ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $lab ); ?></button>
			<?php endforeach; ?>
		</div>
		<div style="margin-top:20px">
			<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'علامت یا مشکل دیگری دارید؟', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control"><input type="text" name="symptom_other" value="<?php echo esc_attr( (string) ( $data['symptom_other'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr__( 'اختیاری', 'medyar-health-clubs' ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>></span></label>
		</div>
	</div>

	<div class="bp-sec">
		<div class="bp-sec__head"><span class="bp-sec__n">۶</span><h2 class="bp-sec__title"><?php echo esc_html__( 'توضیحات تکمیلی', 'medyar-health-clubs' ); ?></h2></div>
		<label class="mns-field-block"><span class="mns-field-block__label"><?php echo esc_html__( 'هر نکته‌ای که پزشک باید بداند', 'medyar-health-clubs' ); ?></span><span class="arp-field-block__control arp-field-block__control--textarea"><textarea name="notes" rows="3" placeholder="<?php echo esc_attr__( 'مثلاً داروهایی که قبلاً اثر نکرده یا عارضه داشته…', 'medyar-health-clubs' ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_textarea( (string) ( $data['notes'] ?? '' ) ); ?></textarea></span></label>
	</div>

	<?php if ( ! $readonly ) : ?>
		<div class="bp-sticky">
			<span class="bp-small"><?php echo esc_html__( 'بعد از ثبت، انتخاب زمان شروع پایش باز می‌شود.', 'medyar-health-clubs' ); ?></span>
			<button type="submit" class="mns-submit-btn" style="width:auto;min-width:220px" data-mhc-intake-submit><span><?php echo esc_html__( 'ثبت پرونده', 'medyar-health-clubs' ); ?></span></button>
		</div>
		<p class="bp-small" data-mhc-intake-err hidden style="color:#b32d2e;padding:0 24px 16px" role="alert" aria-live="polite"></p>
	<?php else : ?>
		<div class="bp-sticky">
			<span class="bp-small"><?php echo esc_html__( 'پرونده ثبت شده و فقط‌خواندنی است.', 'medyar-health-clubs' ); ?></span>
			<a class="mns-submit-btn" style="width:auto;min-width:220px" href="<?php echo esc_url( MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $cid ); ?>"><?php echo esc_html__( 'ادامه', 'medyar-health-clubs' ); ?></a>
		</div>
	<?php endif; ?>
</form>
