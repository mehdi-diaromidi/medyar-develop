<?php
/**
 * Patient signup P-03.
 *
 * @var WP_User $user
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$uid   = (int) $user->ID;
$flash = MHC_Patient_Signup::pull_flash( $uid );
$data  = is_array( $flash['data'] ?? null ) ? $flash['data'] : array();
$err   = is_array( $flash ) ? (string) ( $flash['message'] ?? '' ) : '';
$err_field = is_array( $flash ) ? sanitize_key( (string) ( $flash['field'] ?? '' ) ) : '';
/*
 * «این دوره برای کیست؟» — the same people as the nursing order form (MNS «کاربران من»): the account holder,
 * each saved patient, or a new one. Each choice carries its saved club profile so the form refills in place.
 */
$to_jalali = static function ( string $ymd ): string {
	$parts = explode( '-', $ymd );
	if ( 3 !== count( $parts ) || ! class_exists( 'MNS_Format', false ) ) {
		return '';
	}
	$j = MNS_Format::g2j( (int) $parts[0], (int) $parts[1], (int) $parts[2] );
	return sprintf( '%04d/%02d/%02d', $j[0], $j[1], $j[2] );
};
$profile_of = static function ( ?array $row, array $fallback ) use ( $to_jalali ): array {
	if ( ! $row ) {
		return $fallback;
	}
	$out = array();
	foreach ( array( 'first_name', 'last_name', 'national_id', 'gender', 'province', 'city_id', 'insurance_base', 'insurance_no', 'insurance_extra' ) as $k ) {
		$out[ $k ] = (string) ( $row[ $k ] ?? '' );
	}
	$out['birth_date']     = (string) ( $row['birth_date'] ?? '' );
	$out['birth_date_raw'] = $to_jalali( $out['birth_date'] );
	return $out;
};
$people = array();
$self_row = MHC_Patients::row_for_user( $uid, 0 );
$people['self'] = array(
	'label'   => 'خودم',
	'meta'    => trim( (string) $user->first_name . ' ' . (string) $user->last_name ),
	'kind'    => 'self',
	'open'    => (bool) MHC_Patients::open_course( $uid, 0 ),
	'profile' => $profile_of( $self_row, array( 'first_name' => trim( (string) $user->first_name ), 'last_name' => trim( (string) $user->last_name ) ) ),
);
if ( class_exists( 'MNS_Patients' ) ) {
	try {
		foreach ( MNS_Patients::list_for( $uid ) as $mp ) {
			if ( 'self' === (string) ( $mp['kind'] ?? '' ) ) {
				continue;
			}
			$mpid  = (int) $mp['id'];
			$parts = MNS_Patients::name_parts( (string) ( $mp['name'] ?? '' ), MNS_Patients::profile( $uid, $mpid ) );
			$rel   = (string) ( MNS_Patients::profile( $uid, $mpid )['relation'] ?? '' );
			$people[ (string) $mpid ] = array(
				'label'   => trim( (string) ( $mp['name'] ?? '' ) ),
				'meta'    => (string) ( MNS_Patients::RELATIONS[ $rel ] ?? '' ),
				'kind'    => 'saved',
				'open'    => (bool) MHC_Patients::open_course( $uid, $mpid ),
				'profile' => $profile_of(
					MHC_Patients::row_for_user( $uid, $mpid ),
					array( 'first_name' => $parts[0], 'last_name' => $parts[1], 'gender' => (string) ( $mp['gender'] ?? '' ) )
				),
			);
		}
	} catch ( \Throwable $e ) {
		unset( $e ); // The picker then only offers «خودم» and «بیمار جدید».
	}
}
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preselect from a link.
$want = isset( $_GET['patient'] ) ? sanitize_key( wp_unslash( (string) $_GET['patient'] ) ) : '';
$pick = (string) ( $data['patient_pick'] ?? '' );
if ( '' === $pick ) {
	$pick = ( '' !== $want && ( isset( $people[ $want ] ) || 'new' === $want ) ) ? $want : 'self';
}
if ( 'new' !== $pick && ! isset( $people[ $pick ] ) ) {
	$pick = 'self';
}
if ( ! $data ) {
	$data = 'new' === $pick ? array() : $people[ $pick ]['profile'];
}
$pick_map = array( 'new' => new stdClass() );
foreach ( $people as $key => $person ) {
	$pick_map[ $key ] = $person['profile'];
}

$val = static function ( string $key, string $default = '' ) use ( $data ): string {
	return isset( $data[ $key ] ) ? (string) $data[ $key ] : $default;
};

$phone = '';
if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
	$phone = (string) \DrPlus\Utils\User::get_phone( $uid );
}
// Same fallbacks as the nursing SMS: the number the user signed in with.
foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $phone_key ) {
	if ( '' !== $phone ) {
		break;
	}
	$phone = (string) get_user_meta( $uid, $phone_key, true );
}
if ( '' === $phone && preg_match( '/^(\+98|0098|98|0)?9\d{9}$/', (string) $user->user_login ) ) {
	$phone = (string) $user->user_login;
}
$phone_ui = ( '' !== $phone && class_exists( 'MNS_Format', false ) ) ? MNS_Format::mobile( $phone ) : $phone;

$provinces = MHC_Doctor_Fields::provinces();
$insurances = MHC_Settings::insurances();
$ins_extra  = MHC_Settings::insurances_extra();
// A value saved under an older list stays selectable.
if ( '' !== $val( 'insurance_base' ) && ! in_array( $val( 'insurance_base' ), $insurances, true ) ) {
	array_unshift( $insurances, $val( 'insurance_base' ) );
}
if ( '' !== $val( 'insurance_extra' ) && ! in_array( $val( 'insurance_extra' ), $ins_extra, true ) ) {
	array_unshift( $ins_extra, $val( 'insurance_extra' ) );
}
$saved_prov = strtoupper( $val( 'province' ) );
$saved_city = $val( 'city_id' );
$gender     = $val( 'gender' );
$birth_ui   = $val( 'birth_date_raw' );
if ( '' === $birth_ui && '' !== $val( 'birth_date' ) && class_exists( 'MNS_Format', false ) ) {
	$parts = explode( '-', $val( 'birth_date' ) );
	if ( 3 === count( $parts ) ) {
		$j = MNS_Format::g2j( (int) $parts[0], (int) $parts[1], (int) $parts[2] );
		$birth_ui = sprintf( '%04d/%02d/%02d', $j[0], $j[1], $j[2] );
	}
}

$ref_doc = null;
$ref     = MHC_Invites::current_ref( get_current_user_id() );
if ( is_array( $ref ) && ! empty( $ref['doctor_id'] ) ) {
	global $wpdb;
	$t = MHC_DB::table( 'doctors' );
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM {$t} WHERE id = %d AND club = %s AND status = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			(int) $ref['doctor_id'],
			'bp',
			'approved'
		),
		ARRAY_A
	);
	if ( is_array( $row ) ) {
		$ref_doc = $row;
	}
}

$rules_url = MHC_Pages::rules_url();
$fn_def    = '';
$ln_def    = '';
?>
<header class="mns-page-header">
	<div class="arp-refs__head mns-page-header__row">
		<div class="arp-refs__intro mns-page-header__intro">
			<h1 class="arp-refs__title mns-page-header__title">
				<span class="arp-refs__title-icon mns-page-header__title-icon" aria-hidden="true"><?php echo mhc_icon( 'user-plus' ) ?: ( function_exists( 'mns_icon' ) ? mns_icon( 'user' ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-page-header__title-text"><?php echo esc_html__( 'عضویت در باشگاه فشار خون', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-page-header__lead"><?php echo esc_html__( 'دوره را برای خودتان یا یکی از بیماران‌تان ثبت کنید. بعد از ثبت، صفحه‌ی دوره و پرداخت باز می‌شود.', 'medyar-health-clubs' ); ?></p>
		</div>
	</div>
</header>

<?php if ( '' !== $err && '' === $err_field ) : // A field error is shown under its field (club.js); anything else here. ?>
	<div class="arp-notice arp-notice--error" role="alert" data-mhc-signup-err style="margin-bottom:16px"><?php echo esc_html( $err ); ?></div>
<?php endif; ?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bp-sheet mns-na arp-submit-form" data-mhc-patient-form data-mhc-locations="<?php echo esc_url( MHC_Doctor_Fields::locations_url() ); ?>" data-mhc-city="<?php echo esc_attr( $saved_city ); ?>"<?php if ( '' !== $err_field ) : ?> data-mhc-err-field="<?php echo esc_attr( $err_field ); ?>" data-mhc-err-msg="<?php echo esc_attr( $err ); ?>"<?php endif; ?> novalidate>
	<input type="hidden" name="action" value="mhc_patient_register" />
	<?php wp_nonce_field( 'mhc_patient_register' ); ?>
	<input type="hidden" name="patient_pick" value="<?php echo esc_attr( $pick ); ?>" data-mhc-pick-input />
	<script type="application/json" data-mhc-pick-map><?php echo wp_json_encode( $pick_map ); ?></script>

	<div class="bp-sec">
		<div class="bp-sec__head"><span class="bp-sec__n">۱</span><h2 class="bp-sec__title"><?php echo esc_html__( 'این دوره برای کیست؟', 'medyar-health-clubs' ); ?></h2></div>
		<div class="mns-owizard bp-who">
			<div class="mns-patient-cards" role="radiogroup" aria-label="<?php echo esc_attr__( 'انتخاب بیمار', 'medyar-health-clubs' ); ?>" data-mhc-pick>
				<?php foreach ( $people as $key => $person ) : ?>
					<?php
					$on   = (string) $key === $pick;
					$meta = $person['open'] ? __( 'دوره‌ی باز دارد', 'medyar-health-clubs' ) : (string) $person['meta'];
					?>
					<button type="button" class="mns-patient-cards__item<?php echo $on ? ' is-selected' : ''; ?>" role="radio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" data-mns-patient-card="<?php echo esc_attr( $person['kind'] ); ?>" data-value="<?php echo esc_attr( (string) $key ); ?>"<?php echo $person['open'] ? ' data-open="1"' : ''; ?>>
						<span class="mns-patient-cards__ico" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'self' === $key ? 'user' : 'users' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<strong><?php echo esc_html( (string) $person['label'] ); ?></strong>
						<span class="mns-patient-cards__meta"><?php echo esc_html( $meta ); ?></span>
					</button>
				<?php endforeach; ?>
				<button type="button" class="mns-patient-cards__item<?php echo 'new' === $pick ? ' is-selected' : ''; ?>" role="radio" aria-checked="<?php echo 'new' === $pick ? 'true' : 'false'; ?>" data-mns-patient-card="new" data-value="new">
					<span class="mns-patient-cards__ico" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'user-plus' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<strong><?php echo esc_html__( 'افزودن بیمار جدید', 'medyar-health-clubs' ); ?></strong>
				</button>
			</div>
			<div class="mns-collapse<?php echo 'new' === $pick ? ' is-open' : ''; ?>" data-mhc-new-collapse><div class="mns-collapse__inner"><div class="mns-patient-cards__new bp-who__new" data-mhc-new-panel></div></div></div>
			<p class="mns-field-hint bp-who__hint" data-mhc-pick-hint data-open="<?php echo esc_attr__( 'این بیمار یک دوره‌ی باز دارد؛ با «ثبت» به همان دوره می‌روید.', 'medyar-health-clubs' ); ?>" data-new="<?php echo esc_attr__( 'بیمار جدید در «بیماران من» هم ذخیره می‌شود.', 'medyar-health-clubs' ); ?>" hidden></p>
		</div>
	</div>

	<div class="bp-sec" data-mhc-details>
		<div class="bp-sec__head"><span class="bp-sec__n">۲</span><h2 class="bp-sec__title"><?php echo esc_html__( 'مشخصات بیمار', 'medyar-health-clubs' ); ?></h2></div>
		<div class="bp-details-body" data-mhc-details-body>
		<div class="mns-na__row bp-signup-row bp-signup-row--3">
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'نام', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
				<span class="arp-field-block__control">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'user' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<input type="text" name="first_name" required value="<?php echo esc_attr( $val( 'first_name', $fn_def ) ); ?>" />
				</span>
			</label>
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'نام خانوادگی', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
				<span class="arp-field-block__control">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'user' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<input type="text" name="last_name" required value="<?php echo esc_attr( $val( 'last_name', $ln_def ) ); ?>" />
				</span>
			</label>
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'کد ملی', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
				<span class="arp-field-block__control">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'id-card' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<input type="text" name="national_id" required dir="ltr" inputmode="numeric" maxlength="10" value="<?php echo esc_attr( $val( 'national_id' ) ); ?>" />
				</span>
			</label>
		</div>
		<div class="mns-na__row bp-signup-row bp-signup-row--3">
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'تاریخ تولد', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
				<span class="arp-field-block__control">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'calendar' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<input type="text" name="birth_date" required readonly autocomplete="off" data-mns-jdate="birthday" data-mhc-birthday placeholder="<?php echo esc_attr__( 'انتخاب تاریخ', 'medyar-health-clubs' ); ?>" value="<?php echo esc_attr( $birth_ui ); ?>" />
				</span>
			</label>
			<div class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'جنسیت', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
				<span class="arp-field-block__control mns-na__gender">
					<label class="mns-na__opt"><input type="radio" name="gender" value="female" <?php checked( $gender, 'female' ); ?> required /><span><?php echo esc_html__( 'زن', 'medyar-health-clubs' ); ?></span></label>
					<label class="mns-na__opt"><input type="radio" name="gender" value="male" <?php checked( $gender, 'male' ); ?> /><span><?php echo esc_html__( 'مرد', 'medyar-health-clubs' ); ?></span></label>
				</span>
			</div>
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'موبایل حساب', 'medyar-health-clubs' ); ?></span>
				<span class="arp-field-block__control bp-locked" title="<?php echo esc_attr__( 'شماره‌ای که با آن وارد شده‌اید؛ قابل تغییر نیست.', 'medyar-health-clubs' ); ?>">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'phone' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<input type="text" dir="ltr" value="<?php echo esc_attr( $phone_ui ); ?>" readonly disabled aria-label="<?php echo esc_attr__( 'شماره موبایل (قفل)', 'medyar-health-clubs' ); ?>" />
					<span class="bp-locked__ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
				</span>
			</label>
		</div>
		</div>
	</div>

	<div class="bp-sec">
		<div class="bp-sec__head">
			<span class="bp-sec__n">۳</span>
			<h2 class="bp-sec__title"><?php echo esc_html__( 'محل زندگی', 'medyar-health-clubs' ); ?></h2>
			<span class="bp-small"><?php echo esc_html__( 'برای انتخاب پزشک نزدیک به شما', 'medyar-health-clubs' ); ?></span>
		</div>
		<div class="mns-na__row bp-signup-row bp-signup-row--2">
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'استان', 'medyar-health-clubs' ); ?><span class="mns-req">*</span><span class="mns-field-block__opt"><?php echo esc_html__( 'جستجو کنید', 'medyar-health-clubs' ); ?></span></span>
				<span class="arp-field-block__control arp-field-block__control--select">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'map-pin' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<select class="arp-select-native" name="province" data-mns-select data-mns-prov data-mns-select-search required>
						<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option>
						<?php foreach ( $provinces as $p ) : ?>
							<?php
							$code = strtoupper( (string) ( $p['code'] ?? $p['id'] ?? '' ) );
							$name = (string) ( $p['name'] ?? $code );
							?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $saved_prov, $code ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</span>
			</label>
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'شهر', 'medyar-health-clubs' ); ?><span class="mns-req">*</span><span class="mns-field-block__opt"><?php echo esc_html__( 'جستجو کنید', 'medyar-health-clubs' ); ?></span></span>
				<span class="arp-field-block__control arp-field-block__control--select">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'search' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<select class="arp-select-native" name="city_id" data-mns-select data-mns-city data-mns-select-search required>
						<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option>
					</select>
					<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</span>
			</label>
		</div>
	</div>

	<div class="bp-sec">
		<div class="bp-sec__head"><span class="bp-sec__n">۴</span><h2 class="bp-sec__title"><?php echo esc_html__( 'بیمه', 'medyar-health-clubs' ); ?></h2></div>
		<div class="mns-na__row bp-signup-row bp-signup-row--3">
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'بیمه‌ی پایه', 'medyar-health-clubs' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
				<span class="arp-field-block__control arp-field-block__control--select">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'shield' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<select class="arp-select-native" name="insurance_base" data-mns-select required>
						<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option>
						<?php foreach ( $insurances as $ins ) : ?>
							<option value="<?php echo esc_attr( $ins ); ?>" <?php selected( $val( 'insurance_base' ), $ins ); ?>><?php echo esc_html( $ins ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</span>
			</label>
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'شماره‌ی بیمه', 'medyar-health-clubs' ); ?></span>
				<span class="arp-field-block__control">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'file-text' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<input type="text" name="insurance_no" dir="ltr" placeholder="<?php echo esc_attr__( 'اختیاری', 'medyar-health-clubs' ); ?>" value="<?php echo esc_attr( $val( 'insurance_no' ) ); ?>" />
				</span>
			</label>
			<label class="mns-field-block">
				<span class="mns-field-block__label"><?php echo esc_html__( 'بیمه‌ی تکمیلی', 'medyar-health-clubs' ); ?></span>
				<span class="arp-field-block__control arp-field-block__control--select">
					<span class="arp-field-block__icon" aria-hidden="true"><?php echo function_exists( 'mns_icon' ) ? mns_icon( 'shield' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<select class="arp-select-native" name="insurance_extra" data-mns-select data-mns-select-search>
						<option value=""><?php echo esc_html__( 'ندارم', 'medyar-health-clubs' ); ?></option>
						<?php foreach ( $ins_extra as $ins ) : ?>
							<option value="<?php echo esc_attr( $ins ); ?>" <?php selected( $val( 'insurance_extra' ), $ins ); ?>><?php echo esc_html( $ins ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</span>
			</label>
		</div>
	</div>

	<?php if ( $ref_doc ) : ?>
		<?php
		$dn = trim( (string) ( $ref_doc['first_name'] ?? '' ) . ' ' . (string) ( $ref_doc['last_name'] ?? '' ) );
		$dn = '' !== $dn ? ( 0 === strpos( $dn, 'دکتر' ) ? $dn : 'دکتر ' . $dn ) : 'پزشک';
		$spec = trim( (string) ( $ref_doc['specialty'] ?? '' ) );
		$city = MHC_Doctor_Fields::city_name( (string) ( $ref_doc['province'] ?? '' ), (string) ( $ref_doc['city_id'] ?? '' ) );
		$meta = trim( $spec . ( '' !== $spec && '' !== $city ? ' · ' : '' ) . $city );
		$ini  = function_exists( 'mb_substr' ) ? (string) mb_substr( (string) ( $ref_doc['last_name'] ?? $dn ), 0, 1 ) : substr( (string) ( $ref_doc['last_name'] ?? $dn ), 0, 1 );
		?>
		<div class="bp-sec">
			<div class="bp-sec__head"><span class="bp-sec__n">۵</span><h2 class="bp-sec__title"><?php echo esc_html__( 'پزشک شما', 'medyar-health-clubs' ); ?></h2></div>
			<div class="bp-card" style="padding:16px 18px;background:#fafcfe">
				<div class="bp-doc">
					<span class="bp-doc__av" aria-hidden="true"><?php echo MHC_Doctor_Photo::img( (int) ( $ref_doc['user_id'] ?? 0 ), 56 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div>
						<b><?php echo esc_html( $dn ); ?></b>
						<span><?php echo esc_html( $meta ); ?></span>
					</div>
					<div></div>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<div class="bp-sec bp-sec--rules">
		<div class="mns-na__check mns-na__rules" style="display:flex;flex-wrap:nowrap;align-items:center;gap:10px">
			<input type="checkbox" name="consent" value="1" required style="flex:0 0 20px;width:20px;height:20px;accent-color:var(--mns-primary);margin:0" <?php checked( ! empty( $data['consent'] ) || empty( $flash ) ); ?> />
			<span style="flex:1 1 auto;min-width:0;font-size:.875rem;line-height:1.8">
				<a href="<?php echo esc_url( $rules_url ); ?>" target="_blank" rel="noopener" style="color:var(--mns-primary);font-weight:600"><?php echo esc_html__( 'قوانین و رضایت‌نامه', 'medyar-health-clubs' ); ?></a>
				<?php echo esc_html__( ' پایش فشار خون و اشتراک اطلاعات پزشکی با پزشکم را می‌پذیرم.', 'medyar-health-clubs' ); ?>
			</span>
		</div>
	</div>

	<div class="bp-sticky bp-signup-foot">
		<span class="bp-small"><?php echo esc_html__( 'بعد از ثبت، صفحه‌ی دوره و پرداخت باز می‌شود.', 'medyar-health-clubs' ); ?></span>
		<button type="submit" class="mns-submit-btn bp-signup-submit"><?php echo esc_html__( 'ثبت و رفتن به پرداخت', 'medyar-health-clubs' ); ?></button>
	</div>
</form>
