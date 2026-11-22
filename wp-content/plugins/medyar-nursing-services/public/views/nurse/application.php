<?php
/**
 * "My account → درخواست پنل پرستار": the nurse application in the look of the affiliate plugin's membership form.
 * Tab 1: personal and professional information + documents. Tab 2: the weekly schedule and the regions she can cover
 * (both can be edited later from the nurse panel). One submit sends everything.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$uid    = get_current_user_id();
$user   = wp_get_current_user();
$status = MNS_Nurse_Access::status( $uid );
$row    = MNS_Nurse_Access::nurse_row( $uid );
$state  = in_array( $status, array( 'pending', 'approved', 'suspended' ), true ) ? $status : 'form';
if ( isset( $_GET['mns_form'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin-only preview of the empty form.
	$state = 'form';
}
$sent   = isset( $_GET['mns_sent'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

/* What the person typed last time (after an error) wins over what is stored. */
$saved = get_transient( 'mns_nurse_apply_form_' . $uid );
if ( is_array( $saved ) ) {
	delete_transient( 'mns_nurse_apply_form_' . $uid );
} else {
	$saved = array();
}
$typed   = isset( $saved['data'] ) && is_array( $saved['data'] ) ? $saved['data'] : array();
$err_msg = isset( $saved['message'] ) ? (string) $saved['message'] : '';
$err_fld = isset( $saved['field'] ) ? (string) $saved['field'] : '';
$err_tab = in_array( $err_fld, array( 'week', 'regions' ), true ) ? 2 : 1;

$val = static function ( string $key, string $fallback = '' ) use ( $typed, $row ): string {
	if ( isset( $typed[ $key ] ) ) {
		return (string) $typed[ $key ];
	}
	if ( is_array( $row ) && isset( $row[ $key ] ) && '' !== (string) $row[ $key ] ) {
		return (string) $row[ $key ];
	}
	return $fallback;
};
$first  = isset( $typed['first_name'] ) ? (string) $typed['first_name'] : (string) $user->first_name;
$last   = isset( $typed['last_name'] ) ? (string) $typed['last_name'] : (string) $user->last_name;
$mobile = '';
if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
	$mobile = (string) \DrPlus\Utils\User::get_phone( $uid );
}
$contract = class_exists( 'MNS_Contract' ) ? MNS_Contract::active() : null;
$panel    = MNS_Pages::panel_url( 'nurse', 'dashboard' );
$avail    = MNS_Pages::panel_url( 'nurse', 'availability' );
$support  = MNS_UI::support_tel_href();

/* Schedule and regions: typed JSON, else what is stored, else empty. */
$days  = array( 'شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه' );
$slots = array();
$cfg   = MNS_Settings::get( 'slots' );
$cfg   = is_array( $cfg ) ? $cfg : MNS_Settings::default_slots();
foreach ( $cfg as $s ) {
	if ( ! is_array( $s ) || ! empty( $s['closed'] ) || empty( $s['id'] ) ) {
		continue;
	}
	$slots[] = array(
		'id'    => (string) $s['id'],
		'name'  => (string) ( $s['name'] ?? '' ),
		'range' => MNS_Format::digits( sprintf( '%02d:00 تا %02d:00', (int) ( $s['start_hour'] ?? 0 ), (int) ( $s['end_hour'] ?? 0 ) ) ),
	);
}
$week_init = array();
if ( isset( $saved['week'] ) && '' !== (string) $saved['week'] ) {
	$decoded = json_decode( (string) $saved['week'], true );
	$week_init = is_array( $decoded ) ? $decoded : array();
} elseif ( $row ) {
	foreach ( MNS_Nurse_Schedule::week_pattern( $uid ) as $wd => $list ) {
		if ( $list ) {
			$week_init[ (string) $wd ] = $list;
		}
	}
}
$regions_init = array();
if ( isset( $saved['regions'] ) && '' !== (string) $saved['regions'] ) {
	$decoded      = json_decode( (string) $saved['regions'], true );
	$regions_init = is_array( $decoded ) ? $decoded : array();
} elseif ( $row ) {
	foreach ( MNS_Nurse_Regions::list_for( $uid ) as $r ) {
		$regions_init[] = array(
			'prov'      => (string) $r['prov'],
			'city_id'   => (int) $r['city_id'],
			'districts' => array_map( 'intval', (array) $r['districts'] ),
		);
	}
}
$prov_list = array();
foreach ( MNS_Locations::provinces() as $p ) {
	$prov_list[] = array(
		'code' => (string) $p['code'],
		'name' => (string) $p['name'],
	);
}
$config = array(
	'locationsUrl' => MNS_PLUGIN_URL . 'assets/data/iran-locations.json',
	'provinces'    => $prov_list,
	'districts'    => MNS_Locations::districts_map(),
	'days'         => $days,
	'slots'        => $slots,
	'week'         => (object) $week_init,
	'regions'      => $regions_init,
	'startTab'     => $err_tab,
	'errField'     => $err_fld,
);

$steps = array(
	array( 'user', __( 'اطلاعات و مدارک', 'medyar-nursing-services' ), __( 'مشخصات حرفه‌ای و مدارک خود را ارسال کنید.', 'medyar-nursing-services' ) ),
	array( 'calendar', __( 'برنامه و مناطق', 'medyar-nursing-services' ), __( 'روزها، ساعت‌ها و شهرهایی را که می‌توانید پوشش دهید مشخص کنید.', 'medyar-nursing-services' ) ),
	array( 'shield', __( 'بررسی مدیار', 'medyar-nursing-services' ), __( 'درخواست شما بررسی می‌شود و نتیجه پیامک می‌شود.', 'medyar-nursing-services' ) ),
	array( 'check-circle', __( 'دریافت سفارش', 'medyar-nursing-services' ), __( 'پس از تأیید، هر زمان برنامه و مناطق را از پنل ویرایش کنید.', 'medyar-nursing-services' ) ),
);

$quals = array(
	'diploma' => 'دیپلم',
	'assoc'   => 'کاردانی',
	'bsc'     => 'کارشناسی',
	'msc'     => 'کارشناسی ارشد',
	'phd'     => 'دکتری',
);
$exps  = array(
	'0-1' => 'کمتر از ۱ سال',
	'1-3' => '۱ تا ۳ سال',
	'3-5' => '۳ تا ۵ سال',
	'5-10' => '۵ تا ۱۰ سال',
	'10+' => 'بیش از ۱۰ سال',
);
?>
<section class="arp-submit arp-signup mns-na" dir="rtl" data-mns-na data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">

	<header class="arp-refs__head">
		<div class="arp-refs__intro">
			<h1 class="arp-refs__title">
				<span class="drplus-simple-icon-wrap icon-has-bg arp-refs__title-icon" aria-hidden="true">
					<i class="drplus-icon-profile-2user drplus-simple-icon"></i>
				</span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'درخواست پنل پرستار', 'medyar-nursing-services' ); ?></span>
			</h1>
			<p class="arp-refs__lead"><?php echo esc_html__( 'برای ارائهٔ خدمات پرستاری در منزل، اطلاعات خود را کامل کنید و برنامه و مناطق کاری‌تان را مشخص کنید.', 'medyar-nursing-services' ); ?></p>
		</div>
	</header>

	<?php if ( $sent && 'pending' === $state ) : ?>
		<div class="arp-notice" role="status"><?php echo esc_html__( 'درخواست شما ثبت شد. نتیجهٔ بررسی را پیامک می‌کنیم.', 'medyar-nursing-services' ); ?></div>
	<?php endif; ?>

	<?php if ( 'pending' === $state ) : ?>
		<div class="arp-submit-card mns-na__status">
			<div class="arp-submit-card__head"><h2 class="arp-submit-card__title"><?php echo esc_html__( 'درخواست شما در حال بررسی است', 'medyar-nursing-services' ); ?></h2></div>
			<p class="mns-na__status-text"><?php echo esc_html__( 'همکاران مدیار اطلاعات و مدارک شما را بررسی می‌کنند. پس از تأیید، پنل پرستار فعال می‌شود و می‌توانید برنامه و مناطق را هر زمان ویرایش کنید.', 'medyar-nursing-services' ); ?></p>
			<ul class="mns-na__facts">
				<?php if ( $row && ! empty( $row['applied_at'] ) ) : ?>
					<li><span><?php echo esc_html__( 'ثبت درخواست', 'medyar-nursing-services' ); ?></span><b><?php echo esc_html( MNS_Format::human( (string) $row['applied_at'] ) ); ?></b></li>
				<?php endif; ?>
				<li><span><?php echo esc_html__( 'مناطق انتخاب‌شده', 'medyar-nursing-services' ); ?></span><b><?php echo esc_html( MNS_Format::digits( (string) count( $regions_init ) ) ); ?></b></li>
				<li><span><?php echo esc_html__( 'بازه‌های کاری هفته', 'medyar-nursing-services' ); ?></span><b><?php echo esc_html( MNS_Format::digits( (string) array_sum( array_map( 'count', $week_init ) ) ) ); ?></b></li>
			</ul>
		</div>
	<?php elseif ( 'approved' === $state ) : ?>
		<div class="arp-submit-card mns-na__status">
			<div class="arp-submit-card__head"><h2 class="arp-submit-card__title"><?php echo esc_html__( 'پنل پرستار شما فعال است', 'medyar-nursing-services' ); ?></h2></div>
			<p class="mns-na__status-text"><?php echo esc_html__( 'سفارش‌ها، برنامه، مناطق و کیف پول را از پنل پرستار ببینید.', 'medyar-nursing-services' ); ?></p>
			<div class="mns-na__status-actions">
				<a class="arp-submit-btn mns-na__btn" href="<?php echo esc_url( $panel ); ?>"><?php echo esc_html__( 'ورود به پنل پرستار', 'medyar-nursing-services' ); ?></a>
				<a class="mns-na__btn mns-na__btn--ghost" href="<?php echo esc_url( $avail ); ?>"><?php echo esc_html__( 'ویرایش برنامه و مناطق', 'medyar-nursing-services' ); ?></a>
			</div>
		</div>
	<?php elseif ( 'suspended' === $state ) : ?>
		<div class="arp-submit-card mns-na__status">
			<div class="arp-submit-card__head"><h2 class="arp-submit-card__title"><?php echo esc_html__( 'حساب پرستاری موقتاً غیرفعال است', 'medyar-nursing-services' ); ?></h2></div>
			<p class="mns-na__status-text"><?php echo esc_html__( 'برای پیگیری با پشتیبانی تماس بگیرید.', 'medyar-nursing-services' ); ?></p>
			<div class="mns-na__status-actions"><a class="arp-submit-btn mns-na__btn" href="<?php echo esc_url( $support ); ?>"><?php echo esc_html__( 'تماس با پشتیبانی', 'medyar-nursing-services' ); ?></a></div>
		</div>
	<?php else : ?>
		<?php if ( 'rejected' === $status ) : ?>
			<div class="arp-notice arp-notice--error" role="alert">
				<?php echo esc_html__( 'درخواست قبلی شما تأیید نشد.', 'medyar-nursing-services' ); ?>
				<?php echo $row && ! empty( $row['reject_note'] ) ? esc_html( ' ' . (string) $row['reject_note'] ) : ''; ?>
				<?php echo esc_html__( 'می‌توانید اطلاعات را اصلاح و دوباره ارسال کنید.', 'medyar-nursing-services' ); ?>
			</div>
		<?php endif; ?>
		<?php if ( '' !== $err_msg ) : ?>
			<div class="arp-notice arp-notice--error" role="alert" data-mns-na-error><?php echo esc_html( $err_msg ); ?></div>
		<?php endif; ?>

		<div class="arp-submit__grid">
			<div class="arp-submit-card arp-submit-card--form">
				<div class="arp-submit-card__head">
					<h2 class="arp-submit-card__title"><?php echo esc_html__( 'اطلاعات درخواست', 'medyar-nursing-services' ); ?></h2>
				</div>

				<div class="mns-na__tabs" role="tablist" aria-label="<?php echo esc_attr__( 'مراحل درخواست', 'medyar-nursing-services' ); ?>">
					<button type="button" class="mns-na__tab is-active" role="tab" id="mns-na-tab-1" aria-selected="true" aria-controls="mns-na-panel-1" data-mns-na-tab="1">
						<span class="mns-na__tab-n">۱</span><span><?php echo esc_html__( 'اطلاعات و مدارک', 'medyar-nursing-services' ); ?></span>
					</button>
					<button type="button" class="mns-na__tab" role="tab" id="mns-na-tab-2" aria-selected="false" aria-controls="mns-na-panel-2" data-mns-na-tab="2">
						<span class="mns-na__tab-n">۲</span><span><?php echo esc_html__( 'برنامه و مناطق', 'medyar-nursing-services' ); ?></span>
					</button>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="arp-submit-form mns-na__form" data-mns-na-form novalidate>
					<?php wp_nonce_field( 'mns_nurse_apply' ); ?>
					<input type="hidden" name="action" value="mns_nurse_apply" />
					<input type="hidden" name="week" value="" data-mns-na-week />
					<input type="hidden" name="regions" value="" data-mns-na-regions />

					<div class="mns-na__panel" role="tabpanel" id="mns-na-panel-1" aria-labelledby="mns-na-tab-1" data-mns-na-panel="1">
						<div class="mns-na__row">
							<label class="mns-field-block" data-field="first_name">
								<span class="mns-field-block__label"><?php echo esc_html__( 'نام', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<span class="mns-field-block__control">
									<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input type="text" name="first_name" required maxlength="60" autocomplete="given-name" value="<?php echo esc_attr( $first ); ?>" />
								</span>
							</label>
							<label class="mns-field-block" data-field="last_name">
								<span class="mns-field-block__label"><?php echo esc_html__( 'نام خانوادگی', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<span class="mns-field-block__control">
									<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input type="text" name="last_name" required maxlength="60" autocomplete="family-name" value="<?php echo esc_attr( $last ); ?>" />
								</span>
							</label>
						</div>
						<div class="mns-na__row">
							<label class="mns-field-block">
								<span class="mns-field-block__label"><?php echo esc_html__( 'شماره موبایل', 'medyar-nursing-services' ); ?></span>
								<span class="mns-field-block__control">
									<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input type="text" value="<?php echo esc_attr( $mobile ); ?>" dir="ltr" disabled />
								</span>
							</label>
							<label class="mns-field-block" data-field="gender">
								<span class="mns-field-block__label"><?php echo esc_html__( 'جنسیت', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<span class="mns-field-block__control mns-field-block__control--select">
									<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<select name="gender" required class="mns-select-native" data-mns-select data-mns-na-gender>
										<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
										<option value="female" <?php selected( $val( 'gender' ), 'female' ); ?>><?php echo esc_html__( 'زن', 'medyar-nursing-services' ); ?></option>
										<option value="male" <?php selected( $val( 'gender' ), 'male' ); ?>><?php echo esc_html__( 'مرد', 'medyar-nursing-services' ); ?></option>
									</select>
									<span class="mns-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								</span>
							</label>
						</div>
						<div class="mns-na__row">
							<label class="mns-field-block" data-field="national_id">
								<span class="mns-field-block__label"><?php echo esc_html__( 'کد ملی', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<span class="mns-field-block__control">
									<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'shield' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input type="text" name="national_id" required maxlength="10" inputmode="numeric" dir="ltr" value="<?php echo esc_attr( $val( 'national_id' ) ); ?>" />
								</span>
							</label>
							<label class="mns-field-block" data-field="license_no">
								<span class="mns-field-block__label"><?php echo esc_html__( 'شماره نظام پرستاری', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<span class="mns-field-block__control">
									<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'file-text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input type="text" name="license_no" required maxlength="32" inputmode="numeric" dir="ltr" value="<?php echo esc_attr( $val( 'license_no' ) ); ?>" />
								</span>
							</label>
						</div>
						<div class="mns-na__row">
							<label class="mns-field-block" data-field="qualification">
								<span class="mns-field-block__label"><?php echo esc_html__( 'مدرک تحصیلی', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<span class="mns-field-block__control mns-field-block__control--select">
									<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'doc-list' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<select name="qualification" required class="mns-select-native" data-mns-select>
										<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
										<?php foreach ( $quals as $k => $lab ) : ?>
											<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $val( 'qualification' ), $k ); ?>><?php echo esc_html( $lab ); ?></option>
										<?php endforeach; ?>
									</select>
									<span class="mns-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								</span>
							</label>
							<label class="mns-field-block" data-field="experience">
								<span class="mns-field-block__label"><?php echo esc_html__( 'سابقهٔ کار', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
								<span class="mns-field-block__control mns-field-block__control--select">
									<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<select name="experience" required class="mns-select-native" data-mns-select>
										<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
										<?php foreach ( $exps as $k => $lab ) : ?>
											<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $val( 'experience' ), $k ); ?>><?php echo esc_html( $lab ); ?></option>
										<?php endforeach; ?>
									</select>
									<span class="mns-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								</span>
							</label>
						</div>
						<label class="mns-field-block" data-field="workplace">
							<span class="mns-field-block__label"><?php echo esc_html__( 'محل کار فعلی', 'medyar-nursing-services' ); ?><span class="mns-req" aria-hidden="true">*</span></span>
							<span class="mns-field-block__control">
								<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'home' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<input type="text" name="workplace" required maxlength="120" value="<?php echo esc_attr( $val( 'workplace' ) ); ?>" />
							</span>
						</label>

						<div class="mns-na__files">
							<p class="mns-na__subhead"><?php echo esc_html__( 'مدارک', 'medyar-nursing-services' ); ?> <span><?php echo esc_html__( 'JPG، PNG، WEBP یا PDF؛ فقط برای بررسی مدیار استفاده می‌شود', 'medyar-nursing-services' ); ?></span></p>
							<?php
							$files_def = array(
								array( 'national_card', __( 'کارت ملی', 'medyar-nursing-services' ), true, 'camera', '.jpg,.jpeg,.png,.webp,.pdf', '' ),
								array( 'license_card', __( 'کارت نظام پرستاری', 'medyar-nursing-services' ), true, 'camera', '.jpg,.jpeg,.png,.webp,.pdf', '' ),
								array( 'profile_photo', __( 'عکس پروفایل', 'medyar-nursing-services' ), true, 'user', '.jpg,.jpeg,.png,.webp', '' ),
								array( 'military_card', __( 'کارت پایان خدمت یا معافیت', 'medyar-nursing-services' ), false, 'file', '.jpg,.jpeg,.png,.webp,.pdf', 'male' ),
							);
							foreach ( $files_def as $fd ) :
								?>
								<label class="mns-na__file" data-field="<?php echo esc_attr( $fd[0] ); ?>"<?php echo 'male' === $fd[5] ? ' data-mns-na-male hidden' : ''; ?>>
									<span class="mns-na__file-ico" aria-hidden="true"><?php echo mns_icon( $fd[3] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<span class="mns-na__file-text">
										<b><?php echo esc_html( $fd[1] ); ?><?php echo $fd[2] ? '<span class="mns-req" aria-hidden="true">*</span>' : ''; ?></b>
										<small data-mns-na-file-name><?php echo esc_html__( 'فایلی انتخاب نشده', 'medyar-nursing-services' ); ?></small>
									</span>
									<span class="mns-na__file-btn"><?php echo esc_html__( 'انتخاب فایل', 'medyar-nursing-services' ); ?></span>
									<input type="file" name="<?php echo esc_attr( $fd[0] ); ?>" accept="<?php echo esc_attr( $fd[4] ); ?>" <?php echo $fd[2] ? 'data-required' : ''; ?> />
								</label>
							<?php endforeach; ?>
						</div>

						<label class="mns-field-block mns-field-block--area">
							<span class="mns-field-block__label"><?php echo esc_html__( 'دربارهٔ من', 'medyar-nursing-services' ); ?> <span class="mns-field-block__opt"><?php echo esc_html__( 'اختیاری، تا ۲۰۰ نویسه', 'medyar-nursing-services' ); ?></span></span>
							<span class="mns-field-block__control mns-field-block__control--area">
								<textarea name="about" maxlength="200" rows="3"><?php echo esc_textarea( $val( 'about' ) ); ?></textarea>
							</span>
						</label>

						<?php if ( $contract ) : ?>
							<details class="mns-nsu-contract mns-na__contract">
								<summary><?php echo esc_html( (string) $contract['title'] ); ?></summary>
								<div class="mns-nsu-contract__body"><?php echo wp_kses_post( nl2br( esc_html( (string) $contract['body'] ) ) ); ?></div>
							</details>
							<label class="mns-na__check" data-field="accept_contract">
								<input type="checkbox" name="accept_contract" value="1" required />
								<span><?php echo esc_html__( 'متن قرارداد را مطالعه کرده‌ام و می‌پذیرم', 'medyar-nursing-services' ); ?></span>
							</label>
						<?php endif; ?>
					</div>

					<div class="mns-na__panel" role="tabpanel" id="mns-na-panel-2" aria-labelledby="mns-na-tab-2" data-mns-na-panel="2" hidden>
						<div class="mns-na__section" data-field="week">
							<h3 class="mns-na__h"><span class="mns-na__h-ico" aria-hidden="true"><?php echo mns_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php echo esc_html__( 'برنامهٔ دسترسی', 'medyar-nursing-services' ); ?></h3>
							<p class="mns-na__hint"><?php echo esc_html__( 'روزها و بازه‌های ساعتی که معمولاً می‌توانید سفارش بگیرید را انتخاب کنید.', 'medyar-nursing-services' ); ?></p>
							<div class="mns-na__group">
								<div class="mns-na__group-head"><b><?php echo esc_html__( 'روزهای هفته', 'medyar-nursing-services' ); ?></b><button type="button" class="mns-na__link" data-mns-na-all="days"><?php echo esc_html__( 'همه', 'medyar-nursing-services' ); ?></button></div>
								<div class="mns-na__chips" data-mns-na-days role="group" aria-label="<?php echo esc_attr__( 'روزهای هفته', 'medyar-nursing-services' ); ?>"></div>
							</div>
							<div class="mns-na__group">
								<div class="mns-na__group-head"><b><?php echo esc_html__( 'بازه‌های ساعتی', 'medyar-nursing-services' ); ?></b><button type="button" class="mns-na__link" data-mns-na-all="slots"><?php echo esc_html__( 'همه', 'medyar-nursing-services' ); ?></button></div>
								<div class="mns-na__chips mns-na__chips--slots" data-mns-na-slots role="group" aria-label="<?php echo esc_attr__( 'بازه‌های ساعتی', 'medyar-nursing-services' ); ?>"></div>
							</div>
							<p class="mns-na__sum" data-mns-na-sum role="status" aria-live="polite"></p>
							<p class="mns-na__err" data-mns-na-err="week" role="alert"></p>
						</div>

						<div class="mns-na__section" data-field="regions" data-mns-na-rg>
							<h3 class="mns-na__h"><span class="mns-na__h-ico" aria-hidden="true"><?php echo mns_icon( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php echo esc_html__( 'مناطق قابل پوشش', 'medyar-nursing-services' ); ?></h3>
							<p class="mns-na__hint"><?php echo esc_html__( 'شهرهایی را که می‌توانید برای خدمت به آن‌ها بروید اضافه کنید.', 'medyar-nursing-services' ); ?></p>
							<div class="mns-na__row">
								<label class="mns-field-block">
									<span class="mns-field-block__label"><?php echo esc_html__( 'استان', 'medyar-nursing-services' ); ?></span>
									<span class="mns-field-block__control mns-field-block__control--select">
										<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<select class="mns-select-native" data-mns-select data-mns-na-prov>
											<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-nursing-services' ); ?></option>
											<?php foreach ( $prov_list as $p ) : ?>
												<option value="<?php echo esc_attr( $p['code'] ); ?>"><?php echo esc_html( $p['name'] ); ?></option>
											<?php endforeach; ?>
										</select>
										<span class="mns-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									</span>
								</label>
								<label class="mns-field-block">
									<span class="mns-field-block__label"><?php echo esc_html__( 'شهر', 'medyar-nursing-services' ); ?></span>
									<span class="mns-field-block__control mns-field-block__control--select">
										<span class="mns-field-block__lead-ico" aria-hidden="true"><?php echo mns_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<select class="mns-select-native" data-mns-select data-mns-na-city disabled>
											<option value=""><?php echo esc_html__( 'ابتدا استان را انتخاب کنید', 'medyar-nursing-services' ); ?></option>
										</select>
										<span class="mns-field-block__chevron" aria-hidden="true"><?php echo mns_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									</span>
								</label>
							</div>
							<div class="mns-na__addrow">
								<button type="button" class="mns-na__btn mns-na__btn--soft" data-mns-na-add><span aria-hidden="true"><?php echo mns_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php echo esc_html__( 'افزودن شهر', 'medyar-nursing-services' ); ?></button>
								<button type="button" class="mns-na__btn mns-na__btn--ghost" data-mns-na-addall><?php echo esc_html__( 'همهٔ شهرهای این استان', 'medyar-nursing-services' ); ?></button>
							</div>
							<p class="mns-na__err" data-mns-na-err="add" role="alert"></p>
							<div class="mns-na__picked" data-mns-na-picked></div>
							<p class="mns-na__err" data-mns-na-err="regions" role="alert"></p>
						</div>

						<div class="mns-na__note">
							<span class="mns-na__note-ico" aria-hidden="true"><?php echo mns_icon( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span><?php echo esc_html__( 'برنامه و مناطق را بعداً هم می‌توانید از «برنامه و دسترسی» در پنل پرستار ویرایش کنید؛ حتی روز به روز و ماه به ماه.', 'medyar-nursing-services' ); ?></span>
						</div>
					</div>

					<p class="mns-na__err mns-na__err--form" data-mns-na-err="form" role="alert"></p>
					<div class="arp-submit-form__foot mns-na__foot">
						<button type="button" class="mns-na__btn mns-na__btn--ghost" data-mns-na-back hidden><?php echo esc_html__( 'مرحلهٔ قبل', 'medyar-nursing-services' ); ?></button>
						<button type="button" class="arp-submit-btn mns-na__go" data-mns-na-next><?php echo esc_html__( 'ادامه: برنامه و مناطق', 'medyar-nursing-services' ); ?></button>
						<button type="submit" class="arp-submit-btn mns-na__go" data-mns-na-submit hidden><?php echo esc_html__( 'ارسال درخواست', 'medyar-nursing-services' ); ?></button>
					</div>
				</form>
			</div>

			<aside class="arp-submit-card arp-submit-card--how">
				<div class="arp-submit-card__head">
					<h2 class="arp-submit-card__title"><?php echo esc_html__( 'مسیر پنل پرستار', 'medyar-nursing-services' ); ?></h2>
				</div>
				<ol class="arp-how-steps">
					<?php foreach ( $steps as $st ) : ?>
						<li class="arp-how-steps__item">
							<span class="arp-how-steps__bubble" aria-hidden="true"><?php echo mns_icon( $st[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<div class="arp-how-steps__text">
								<strong class="arp-how-steps__title"><?php echo esc_html( $st[1] ); ?></strong>
								<span class="arp-how-steps__desc"><?php echo esc_html( $st[2] ); ?></span>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
			</aside>
		</div>
	<?php endif; ?>
</section>
