<?php
/**
 * Doctor membership (D-01) and queue / rejected / suspended states (D-02).
 *
 * @var WP_User $user
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MHC_UI::boot_icons();

$uid  = get_current_user_id();
$row  = MHC_Access::doctor_row( $uid );
$stat = $row ? (string) $row['status'] : '';

$ico = static function ( string $name ): string {
	if ( function_exists( 'mns_icon' ) ) {
		$html = (string) mns_icon( $name );
		if ( '' !== $html ) {
			return $html;
		}
	}
	return mhc_icon( $name );
};

if ( 'pending' === $stat ) :
	?>
<?php $just_sent = ! empty( $_GET['mhc_sent'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
<main class="arp-page-template arp-page-template--dashboard mns-nurse-apply mhc-doctor-apply"><div class="arp-page-template__inner">
	<?php /* Same as the nurse application's pending state (header + notice), plus the illustration. */ ?>
	<section class="arp-submit arp-signup arp-signup--pending mns-na" dir="rtl">
		<header class="arp-refs__head">
			<div class="arp-refs__intro">
				<h1 class="arp-refs__title">
					<span class="drplus-simple-icon-wrap icon-has-bg arp-refs__title-icon" aria-hidden="true">
						<i class="drplus-icon-clock drplus-simple-icon"></i>
					</span>
					<span class="arp-refs__title-text"><?php echo esc_html__( 'درخواست در صف بررسی', 'medyar-health-clubs' ); ?></span>
				</h1>
				<p class="arp-refs__lead"><?php echo $just_sent
					? esc_html__( 'درخواست شما ثبت شد و در صف بررسی قرار گرفت. نتیجه از طریق پیامک اطلاع‌رسانی می‌شود.', 'medyar-health-clubs' )
					: esc_html__( 'درخواست شما برای عضویت پزشک در باشگاه فشار خون ثبت شده و در صف بررسی ادمین قرار دارد. نتیجه از طریق پیامک اطلاع‌رسانی می‌شود.', 'medyar-health-clubs' ); ?></p>
			</div>
		</header>
		<div class="arp-notice" role="status"><?php echo esc_html__( 'لطفاً تا اعلام نتیجه صبور باشید. نیازی به ارسال مجدد درخواست نیست.', 'medyar-health-clubs' ); ?></div>
		<div class="bp-pending-art">
			<?php echo MHC_UI::picture( 'doctor-review', 480, 320, '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p><?php echo esc_html__( 'مدارک شما برای احراز هویت و صلاحیت حرفه‌ای بررسی می‌شود. پس از تأیید، لینک اختصاصی معرفی بیمار در پنل شما فعال می‌شود.', 'medyar-health-clubs' ); ?></p>
		</div>
	</section>
</div></main>
	<?php
	return;
endif;

if ( 'suspended' === $stat ) :
	$support = ( class_exists( 'MNS_UI', false ) && is_callable( array( 'MNS_UI', 'support_tel_href' ) ) ) ? MNS_UI::support_tel_href() : '';
	?>
<main class="arp-page-template arp-page-template--dashboard mns-nurse-apply mhc-doctor-apply"><div class="arp-page-template__inner bp-entry-narrow">
	<section class="arp-submit arp-signup arp-signup--rejected mns-na" dir="rtl">
		<div class="bp-card bp-card--entry" style="text-align:center">
			<h1 class="bp-hero__title" style="font-size:1.375rem"><?php echo esc_html__( 'حساب پزشک موقتاً تعلیق شده است', 'medyar-health-clubs' ); ?></h1>
			<p class="bp-muted" style="max-width:560px;margin:12px auto 20px"><?php echo esc_html__( 'دسترسی شما به پنل پزشکان باشگاه فشار خون تا اطلاع بعدی غیرفعال است. برای پیگیری با پشتیبانی مدیار تماس بگیرید.', 'medyar-health-clubs' ); ?></p>
			<?php if ( '' !== $support ) : ?>
				<p style="margin:0"><a class="mns-submit-btn" href="<?php echo esc_url( $support ); ?>"><?php echo esc_html__( 'تماس با پشتیبانی', 'medyar-health-clubs' ); ?></a></p>
			<?php endif; ?>
		</div>
	</section>
</div></main>
	<?php
	return;
endif;

$fail    = MHC_Doctor_Signup::consume_failure( 'apply', $uid );
$typed   = $fail['data'];
$err_msg = $fail['message'];
$err_fld = $fail['field'];
$temps   = MHC_Doctor_Signup::temp_files( $uid );
$stored  = $row ? MHC_Doctor_Applications::files_of( $row ) : array();

$val = static function ( string $key ) use ( $typed, $row ): string {
	if ( isset( $typed[ $key ] ) ) {
		return (string) $typed[ $key ];
	}
	if ( is_array( $row ) && isset( $row[ $key ] ) ) {
		return (string) $row[ $key ];
	}
	return '';
};

$mobile = '';
if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
	$mobile = (string) \DrPlus\Utils\User::get_phone( $uid );
}
if ( '' !== $mobile && class_exists( 'MNS_Format', false ) ) {
	$mobile = MNS_Format::mobile( $mobile );
}

$specs = MHC_Settings::specialties();
$current_spec = $val( 'specialty' );
if ( '' !== $current_spec && ! in_array( $current_spec, $specs, true ) ) {
	$specs[] = $current_spec;
}
$provinces = MHC_Doctor_Fields::provinces();
$rules_url = MHC_Pages::page_url( 'bp-club-doctor-rules' );
$saved_city = $val( 'city_id' );
$saved_prov = strtoupper( $val( 'province' ) );
$place      = MHC_Doctor_Fields::place_labels( $saved_prov, $saved_city );

$err_text = static function ( string $key ) use ( $err_fld, $err_msg ): string {
	return $err_fld === $key ? $err_msg : '';
};
?>
<main class="arp-page-template arp-page-template--dashboard mns-nurse-apply mhc-doctor-apply">
<div class="arp-page-template__inner">
<section class="arp-submit arp-signup mns-na mhc-doctor-form" dir="rtl">
	<header class="arp-refs__head">
		<div class="arp-refs__intro">
			<h1 class="arp-refs__title">
				<span class="arp-refs__title-icon" aria-hidden="true"><?php echo $ico( 'id-card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text"><?php echo esc_html__( 'عضویت پزشک در باشگاه فشار خون', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead"><?php echo esc_html__( 'اطلاعات و مدارک خود را وارد کنید. بعد از تأیید، لینک اختصاصی معرفی بیمار برایتان فعال می‌شود.', 'medyar-health-clubs' ); ?></p>
		</div>
	</header>

	<?php if ( 'rejected' === $stat ) : ?>
		<div class="arp-notice arp-notice--error" role="alert">
			<?php echo esc_html__( 'درخواست قبلی شما تأیید نشد.', 'medyar-health-clubs' ); ?>
			<?php if ( $row && ! empty( $row['reject_note'] ) ) : ?>
				<br /><strong><?php echo esc_html__( 'دلیل:', 'medyar-health-clubs' ); ?></strong> <?php echo esc_html( (string) $row['reject_note'] ); ?>
			<?php endif; ?>
			<br /><?php echo esc_html__( 'اطلاعات را اصلاح کنید و دوباره بفرستید.', 'medyar-health-clubs' ); ?>
		</div>
	<?php endif; ?>
	<?php if ( '' !== $err_msg && '' === $err_fld ) : ?>
		<div class="arp-notice arp-notice--error" role="alert"><?php echo esc_html( $err_msg ); ?></div>
	<?php endif; ?>

	<div class="arp-submit__grid">
		<div class="arp-submit-card arp-submit-card--form">
			<div class="arp-submit-card__head">
				<h2 class="arp-submit-card__title"><?php echo esc_html__( 'اطلاعات و مدارک', 'medyar-health-clubs' ); ?></h2>
			</div>
			<div class="mns-na__panel">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="arp-submit-form mns-na__form" data-mhc-doctor-form data-mhc-locations="<?php echo esc_url( MHC_Doctor_Fields::locations_url() ); ?>" data-mhc-city="<?php echo esc_attr( $saved_city ); ?>" data-mhc-upload="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-mhc-nonce="<?php echo esc_attr( wp_create_nonce( 'mhc_doctor_doc' ) ); ?>" data-mhc-action="mhc_doctor_doc" novalidate>
					<?php wp_nonce_field( 'mhc_doctor_apply' ); ?>
					<input type="hidden" name="action" value="mhc_doctor_apply" />
					<?php
					$open = false;
					foreach ( MHC_Doctor_Fields::form_fields() as $key => $def ) :
						if ( ! empty( $def['new_row'] ) ) {
							if ( $open ) {
								echo '</div>';
							}
							$row_class = 'mns-na__row';
							if ( ! empty( $def['full'] ) ) {
								$row_class .= ' mhc-row-full';
							}
							echo '<div class="' . esc_attr( $row_class ) . '">';
							$open = true;
						}
						$input    = (string) ( $def['input'] ?? 'text' );
						$label    = (string) ( $def['label'] ?? $key );
						$required = ! empty( $def['required'] );
						$icon     = (string) ( $def['icon'] ?? 'user' );
						$message  = $err_text( $key );
						$invalid  = '' !== $message ? ' is-invalid' : '';
						?>
						<label class="mns-field-block<?php echo esc_attr( $invalid ); ?>" data-field="<?php echo esc_attr( $key ); ?>">
							<span class="mns-field-block__label">
								<?php echo esc_html( $label ); ?>
								<?php if ( $required ) : ?><span class="mns-req" aria-hidden="true">*</span><?php endif; ?>
								
							</span>
							<?php if ( 'locked' === $input ) : ?>
								<span class="arp-field-block__control">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input type="text" value="<?php echo esc_attr( $mobile ); ?>" dir="ltr" disabled />
								</span>
							<?php elseif ( 'specialty' === $input ) : ?>
								<span class="arp-field-block__control arp-field-block__control--select<?php echo '' !== $current_spec ? ' is-filled' : ''; ?>">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<select class="arp-select-native" name="specialty" data-mns-select <?php echo $required ? 'required' : ''; ?>>
										<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option>
										<?php foreach ( $specs as $spec ) : ?>
											<option value="<?php echo esc_attr( $spec ); ?>" <?php selected( $current_spec, $spec ); ?>><?php echo esc_html( $spec ); ?></option>
										<?php endforeach; ?>
									</select>
									<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								</span>
							<?php elseif ( 'gender' === $input ) : ?>
							<?php $g_cur = isset( $typed['gender'] ) ? (string) $typed['gender'] : (string) get_user_meta( get_current_user_id(), 'gender', true ); ?>
							<span class="arp-field-block__control arp-field-block__control--select<?php echo '' !== $g_cur ? ' is-filled' : ''; ?>">
								<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<select class="arp-select-native" name="gender" data-mns-select required>
									<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option>
									<option value="male" <?php selected( $g_cur, 'male' ); ?>><?php echo esc_html__( 'آقا', 'medyar-health-clubs' ); ?></option>
									<option value="female" <?php selected( $g_cur, 'female' ); ?>><?php echo esc_html__( 'خانم', 'medyar-health-clubs' ); ?></option>
								</select>
								<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							</span>
							<?php elseif ( 'province' === $input ) : ?>
								<span class="arp-field-block__control arp-field-block__control--select<?php echo '' !== $saved_prov ? ' is-filled' : ''; ?>">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<select class="arp-select-native" name="province" data-mns-select data-mns-prov data-mns-select-search <?php echo $required ? 'required' : ''; ?>>
										<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option>
										<?php foreach ( $provinces as $p ) : ?>
											<option value="<?php echo esc_attr( $p['code'] ); ?>" <?php selected( $saved_prov, $p['code'] ); ?>><?php echo esc_html( $p['name'] ); ?></option>
										<?php endforeach; ?>
									</select>
									<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								</span>
							<?php elseif ( 'city' === $input ) : ?>
								<span class="arp-field-block__control arp-field-block__control--select">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<select class="arp-select-native" name="city_id" data-mns-select data-mns-city data-mns-select-search <?php echo $required ? 'required' : ''; ?> <?php disabled( '' === $saved_prov ); ?>>
										<option value=""><?php echo esc_html( '' === $saved_prov ? __( 'ابتدا استان را انتخاب کنید', 'medyar-health-clubs' ) : __( 'انتخاب کنید', 'medyar-health-clubs' ) ); ?></option>
										<?php if ( '' !== $saved_city ) : ?>
											<option value="<?php echo esc_attr( $saved_city ); ?>" selected><?php echo esc_html( '' !== $place[1] ? $place[1] : $saved_city ); ?></option>
										<?php endif; ?>
									</select>
									<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								</span>
							<?php else : ?>
								<span class="arp-field-block__control">
									<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<input
										type="text"
										name="<?php echo esc_attr( $key ); ?>"
										<?php echo $required ? 'required' : ''; ?>
										maxlength="<?php echo esc_attr( (string) ( $def['max'] ?? 80 ) ); ?>"
										value="<?php echo esc_attr( $val( $key ) ); ?>"
										<?php echo in_array( $input, array( 'nid', 'digits' ), true ) ? 'dir="ltr" inputmode="numeric"' : ''; ?>
										<?php echo '' !== $message ? 'aria-invalid="true"' : ''; ?>
									/>
								</span>
							<?php endif; ?>
							<span class="mns-na__err" data-mhc-err="<?php echo esc_attr( $key ); ?>" role="alert"><?php echo esc_html( $message ); ?></span>
						</label>
					<?php endforeach; ?>
					<?php if ( $open ) : ?>
						</div>
					<?php endif; ?>

					<div class="mns-na__files">
						<p class="mns-na__subhead"><?php echo esc_html__( 'مدارک', 'medyar-health-clubs' ); ?> <span><?php echo esc_html__( 'JPG، PNG، WEBP یا PDF؛ فقط برای بررسی مدیار استفاده می‌شود', 'medyar-health-clubs' ); ?></span></p>
						<?php foreach ( MHC_Doctor_Fields::files() as $kind => $def ) : ?>
							<?php
							$temp    = $temps[ $kind ] ?? null;
							$cleared = MHC_Doctor_Signup::is_cleared( $uid, $kind );
							$kept    = ( ! $cleared && isset( $stored[ $kind ] ) ) ? $stored[ $kind ] : null;
							$filled  = $temp || $kept;
							$fname   = $temp ? (string) ( $temp['name'] ?? '' ) : ( $kept ? (string) ( $kept['name'] ?? '' ) : '' );
							$fmsg    = $err_text( $kind );
							?>
							<div class="mns-na__file-wrap<?php echo '' !== $fmsg ? ' is-invalid' : ''; ?>" data-field="<?php echo esc_attr( $kind ); ?>"<?php echo $filled ? ' data-uploaded="1"' : ''; ?><?php echo $kept && ! $temp ? ' data-mhc-kept="1"' : ''; ?>>
								<label class="mns-na__file<?php echo $filled ? ' is-filled' : ''; ?><?php echo '' !== $fmsg ? ' is-invalid' : ''; ?>">
									<span class="mns-na__file-ico" aria-hidden="true"><?php echo $ico( (string) $def['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<span class="mns-na__file-text">
										<b><?php echo esc_html( (string) $def['label'] ); ?><?php if ( ! empty( $def['required'] ) ) : ?><span class="mns-req" aria-hidden="true">*</span><?php else : ?><span class="bp-opt-badge"><?php echo esc_html__( 'اختیاری', 'medyar-health-clubs' ); ?></span><?php endif; ?></b>
										<small data-mhc-file-name><?php echo esc_html( '' !== $fname ? $fname : __( 'فایلی انتخاب نشده', 'medyar-health-clubs' ) ); ?></small>
									</span>
									<span class="mns-na__file-btn"><?php echo esc_html__( 'انتخاب فایل', 'medyar-health-clubs' ); ?></span>
									<input type="file" name="<?php echo esc_attr( $kind ); ?>" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" <?php echo ! empty( $def['required'] ) ? 'data-required' : ''; ?> />
								</label>
								<button type="button" class="mns-na__file-remove" data-mhc-file-remove aria-label="<?php echo esc_attr__( 'حذف فایل', 'medyar-health-clubs' ); ?>"<?php echo $filled ? '' : ' hidden'; ?>><?php echo mhc_icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
								<input type="hidden" name="mhc_clear_file[<?php echo esc_attr( $kind ); ?>]" value="1" data-mhc-clear-flag <?php echo ( $cleared && ! $temp ) ? '' : 'disabled'; ?> />
								<span class="mns-na__err" data-mhc-err="<?php echo esc_attr( $kind ); ?>" role="alert"><?php echo esc_html( $fmsg ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>

					<?php $rules_msg = $err_text( 'accept_rules' ); ?>
					<div class="mns-na__check mns-na__rules" data-field="accept_rules">
						<input type="checkbox" id="mhc-doctor-rules" name="accept_rules" value="1" required <?php checked( ! empty( $typed['accept_rules'] ) ); ?> />
						<span>
							<a href="<?php echo esc_url( $rules_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'قوانین همکاری پزشکان', 'medyar-health-clubs' ); ?></a>
							<label for="mhc-doctor-rules"><?php echo esc_html__( 'با باشگاه فشار خون مدیار را می‌پذیرم.', 'medyar-health-clubs' ); ?></label>
						</span>
						<span class="mns-na__err" data-mhc-err="accept_rules" role="alert"><?php echo esc_html( $rules_msg ); ?></span>
					</div>

					<button type="submit" class="arp-submit-btn mns-submit-btn bp-join-submit" data-mhc-submit><?php echo esc_html__( 'ثبت درخواست', 'medyar-health-clubs' ); ?></button>
				</form>
			</div>
		</div>

		<div class="arp-submit-card bp-join-aside">
			<?php echo MHC_UI::picture( 'doctor-join', 600, 400, '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<h2 class="bp-card__title" style="margin-top:20px">
				<span aria-hidden="true"><?php echo $ico( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php echo esc_html__( 'بعد از ثبت درخواست', 'medyar-health-clubs' ); ?>
			</h2>
			<ol class="bp-steps4">
				<li><i>۱</i><div><b><?php echo esc_html__( 'بررسی مدارک', 'medyar-health-clubs' ); ?></b><span><?php echo esc_html__( 'هویت و صلاحیت حرفه‌ای شما بررسی می‌شود', 'medyar-health-clubs' ); ?></span></div></li>
				<li><i>۲</i><div><b><?php echo esc_html__( 'پیامک نتیجه', 'medyar-health-clubs' ); ?></b><span><?php echo esc_html__( 'تأیید یا دلیل رد درخواست برایتان پیامک می‌شود', 'medyar-health-clubs' ); ?></span></div></li>
				<li><i>۳</i><div><b><?php echo esc_html__( 'لینک اختصاصی', 'medyar-health-clubs' ); ?></b><span><?php echo esc_html__( 'در پنل، لینک معرفی بیمار برایتان فعال می‌شود', 'medyar-health-clubs' ); ?></span></div></li>
			</ol>
		</div>
	</div>
</section>
</div>
</main>
