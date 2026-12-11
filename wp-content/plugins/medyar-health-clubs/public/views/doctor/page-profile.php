<?php
/**
 * Approved doctor profile. Mobile stays read-only; saving does not change approval status.
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MHC_UI::boot_icons();

$uid = get_current_user_id();
$row = MHC_Access::doctor_row( $uid );
if ( ! $row || 'approved' !== (string) $row['status'] ) {
	echo '<p class="bp-muted">' . esc_html__( 'پروفایل پزشک پس از تأیید درخواست در دسترس است.', 'medyar-health-clubs' ) . '</p>';
	return;
}

$fail    = MHC_Doctor_Signup::consume_failure( 'profile', $uid );
$typed   = $fail['data'];
$err_msg = $fail['message'];
$err_fld = $fail['field'];
$temps   = MHC_Doctor_Signup::temp_files( $uid );
$stored  = MHC_Doctor_Applications::files_of( $row );
$saved   = isset( $_GET['mhc_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$val = static function ( string $key ) use ( $typed, $row ): string {
	if ( isset( $typed[ $key ] ) ) {
		return (string) $typed[ $key ];
	}
	return (string) ( $row[ $key ] ?? '' );
};

$ico = static function ( string $name ): string {
	if ( function_exists( 'mns_icon' ) ) {
		$html = (string) mns_icon( $name );
		if ( '' !== $html ) {
			return $html;
		}
	}
	return mhc_icon( $name );
};

$mobile = '';
if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
	$mobile = (string) \DrPlus\Utils\User::get_phone( $uid );
}
$mobile_ui = $mobile;
if ( '' !== $mobile && class_exists( 'MNS_Format', false ) ) {
	$mobile_ui = MNS_Format::mobile( $mobile );
}
$name = trim( $val( 'first_name' ) . ' ' . $val( 'last_name' ) );
$specs = MHC_Settings::specialties();
$current_spec = $val( 'specialty' );
if ( '' !== $current_spec && ! in_array( $current_spec, $specs, true ) ) {
	$specs[] = $current_spec;
}
$provinces  = MHC_Doctor_Fields::provinces();
$saved_city = $val( 'city_id' );
$saved_prov = strtoupper( $val( 'province' ) );
$err_text   = static function ( string $key ) use ( $err_fld, $err_msg ): string {
	return $err_fld === $key ? $err_msg : '';
};
$place = MHC_Doctor_Fields::place_labels( $saved_prov, $saved_city );
?>
<section class="mns-pf mhc-doctor-form" dir="rtl">
	<header class="arp-refs__head mns-pf__head">
		<div class="arp-refs__intro mns-pf__intro">
			<h1 class="arp-refs__title mns-pf__title">
				<span class="arp-refs__title-icon mns-pf__title-icon" aria-hidden="true"><?php echo $ico( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="arp-refs__title-text mns-pf__title-text"><?php echo esc_html__( 'پروفایل من', 'medyar-health-clubs' ); ?></span>
			</h1>
			<p class="arp-refs__lead mns-pf__lead"><?php echo esc_html__( 'اطلاعات حرفه‌ای شما. شماره موبایل همان شماره‌ی ورود است و از اینجا عوض نمی‌شود.', 'medyar-health-clubs' ); ?></p>
		</div>
	</header>

	<div class="mns-pf-card mns-pf-hero">
		<div class="mns-pf-hero__info">
			<h2 class="mns-pf-hero__name"><?php echo esc_html( $name ); ?></h2>
			<span class="mns-pf-hero__status"><span aria-hidden="true"><?php echo $ico( 'check-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php echo esc_html__( 'تأییدشده', 'medyar-health-clubs' ); ?></span>
			<ul class="mns-pf-hero__meta">
				<li>
					<span class="mns-pf-hero__icon" aria-hidden="true"><?php echo $ico( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span dir="ltr"><?php echo '' !== $mobile_ui ? esc_html( $mobile_ui ) : '—'; ?></span>
				</li>
				<li>
					<span class="mns-pf-hero__icon" aria-hidden="true"><?php echo $ico( 'cap' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span><?php echo esc_html( $current_spec ); ?></span>
				</li>
				<?php $place_txt = implode( '، ', array_filter( array( trim( (string) ( $place[0] ?? '' ) ), trim( (string) ( $place[1] ?? '' ) ) ), 'strlen' ) ); ?>
				<?php if ( '' !== $place_txt ) : ?>
					<li>
						<span class="mns-pf-hero__icon" aria-hidden="true"><?php echo $ico( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span><?php echo esc_html( $place_txt ); ?></span>
					</li>
				<?php endif; ?>
			</ul>
		</div>

		<div class="mns-pf-hero__side">
			<?php
			// Own profile: the photo waiting for approval if there is one, else the approved one, else the default.
			$photo_pending  = MHC_Doctor_Photo::has_pending( $uid );
			$photo_rejected = ! $photo_pending && MHC_Doctor_Photo::was_rejected( $uid );
			$has_photo      = $photo_pending || '' !== MHC_Doctor_Photo::live_rel( $uid );
			$pf_svg         = array(
				'camera' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>',
				'trash'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>',
			);
			?>
			<div class="mns-pf-hero__avatar" data-mhc-pf-avatar data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'mhc_doctor_photo' ) ); ?>">
				<img class="mns-pf-hero__avatar-img" src="<?php echo esc_url( MHC_Doctor_Photo::own_url( $uid ) ); ?>" alt="<?php echo esc_attr( $name ); ?>" width="128" height="128" />
				<label class="mns-pf-hero__camera" for="mhc-pf-avatar-input" aria-label="<?php echo esc_attr__( 'تغییر تصویر پروفایل', 'medyar-health-clubs' ); ?>" title="<?php echo esc_attr__( 'آپلود تصویر پروفایل', 'medyar-health-clubs' ); ?>"><?php echo $pf_svg['camera']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
				<span class="mns-pf-hero__badge" data-mhc-pf-photo-badge<?php echo $photo_pending ? '' : ' hidden'; ?>><?php echo esc_html__( 'در انتظار تأیید', 'medyar-health-clubs' ); ?></span>
				<button type="button" class="mns-pf-hero__remove" data-mhc-pf-avatar-remove aria-label="<?php echo esc_attr__( 'حذف تصویر پروفایل', 'medyar-health-clubs' ); ?>" title="<?php echo esc_attr__( 'حذف تصویر پروفایل', 'medyar-health-clubs' ); ?>"<?php echo $has_photo ? '' : ' hidden'; ?>><?php echo $pf_svg['trash']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				<input type="file" id="mhc-pf-avatar-input" class="mns-pf-avatar-input" accept="image/jpeg,image/png,image/webp,image/gif,.jpg,.jpeg,.png,.webp,.gif" hidden />
			</div>
			<p class="mns-pf-hero__msg" role="status" aria-live="polite" data-mhc-pf-photo-msg hidden></p>
			<p class="mns-pf-hero__pending" data-mhc-pf-photo-pending<?php echo $photo_pending ? '' : ' hidden'; ?>><?php echo esc_html__( 'تصویر پروفایل شما بعد از تأیید نمایش داده خواهد شد. تا آن زمان تصویر قبلی شما نمایش داده می‌شود.', 'medyar-health-clubs' ); ?></p>
			<?php if ( $photo_rejected ) : ?>
				<p class="mns-pf-hero__pending is-rejected" data-mhc-pf-photo-rejected><?php echo esc_html__( 'تصویر جدید شما تأیید نشد. می‌توانید تصویر دیگری بارگذاری کنید.', 'medyar-health-clubs' ); ?></p>
			<?php endif; ?>
			<a class="mns-pf-hero__edit" href="#mhc-doctor-profile"><span aria-hidden="true"><?php echo $ico( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php echo esc_html__( 'ویرایش پروفایل', 'medyar-health-clubs' ); ?></a>
		</div>
	</div>

	<div class="mns-pf-card mns-pf-form-card" id="mhc-doctor-profile">
		<h2 class="mns-pf-form-card__title">
			<span aria-hidden="true"><?php echo $ico( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<?php echo esc_html__( 'اطلاعات و مدارک', 'medyar-health-clubs' ); ?>
		</h2>

		<?php if ( $saved && '' === $err_msg ) : ?>
			<div class="arp-notice" role="status"><?php echo esc_html__( 'پروفایل ذخیره شد. وضعیت تأیید شما تغییر نکرد.', 'medyar-health-clubs' ); ?></div>
		<?php endif; ?>
		<?php if ( '' !== $err_msg && '' === $err_fld ) : ?>
			<div class="arp-notice arp-notice--error" role="alert"><?php echo esc_html( $err_msg ); ?></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="mns-pf-form mns-na" data-mhc-doctor-form data-mhc-locations="<?php echo esc_url( MHC_Doctor_Fields::locations_url() ); ?>" data-mhc-city="<?php echo esc_attr( $saved_city ); ?>" data-mhc-upload="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-mhc-nonce="<?php echo esc_attr( wp_create_nonce( 'mhc_doctor_doc' ) ); ?>" data-mhc-action="mhc_doctor_doc" novalidate>
			<?php wp_nonce_field( 'mhc_doctor_profile' ); ?>
			<input type="hidden" name="action" value="mhc_doctor_profile" />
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
				?>
				<label class="mns-field-block" data-field="<?php echo esc_attr( $key ); ?>">
					<span class="mns-field-block__label">
						<?php echo esc_html( $label ); ?>
						<?php if ( $required ) : ?><span class="mns-req" aria-hidden="true">*</span><?php endif; ?>
						
					</span>
					<?php if ( 'locked' === $input ) : ?>
						<span class="arp-field-block__control">
							<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<input type="text" value="<?php echo esc_attr( $mobile_ui ); ?>" dir="ltr" readonly aria-readonly="true" />
						</span>
					<?php elseif ( 'specialty' === $input ) : ?>
						<span class="arp-field-block__control arp-field-block__control--select<?php echo '' !== $current_spec ? ' is-filled' : ''; ?>">
							<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<select class="arp-select-native" name="specialty" data-mns-select required>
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
						<span class="arp-field-block__control arp-field-block__control--select is-filled">
							<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<select class="arp-select-native" name="province" data-mns-select data-mns-prov data-mns-select-search required>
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
							<select class="arp-select-native" name="city_id" data-mns-select data-mns-city data-mns-select-search required>
								<option value=""><?php echo esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ); ?></option>
								<?php if ( '' !== $saved_city ) : ?>
									<option value="<?php echo esc_attr( $saved_city ); ?>" selected><?php echo esc_html( '' !== $place[1] ? $place[1] : $saved_city ); ?></option>
								<?php endif; ?>
							</select>
							<span class="arp-field-block__chevron" aria-hidden="true"><?php echo mhc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</span>
					<?php else : ?>
						<span class="arp-field-block__control">
							<span class="arp-field-block__icon" aria-hidden="true"><?php echo $ico( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<input type="text" name="<?php echo esc_attr( $key ); ?>" <?php echo $required ? 'required' : ''; ?> maxlength="<?php echo esc_attr( (string) ( $def['max'] ?? 80 ) ); ?>" value="<?php echo esc_attr( $val( $key ) ); ?>" <?php echo in_array( $input, array( 'nid', 'digits' ), true ) ? 'dir="ltr" inputmode="numeric"' : ''; ?> />
						</span>
					<?php endif; ?>
					<span class="mns-na__err" data-mhc-err="<?php echo esc_attr( $key ); ?>" role="alert"><?php echo esc_html( $message ); ?></span>
				</label>
			<?php endforeach; ?>
			<?php if ( $open ) : ?>
				</div>
			<?php endif; ?>

			<div class="mns-na__files">
				<p class="mns-na__subhead"><?php echo esc_html__( 'مدارک', 'medyar-health-clubs' ); ?> <span><?php echo esc_html__( 'برای جایگزینی، فایل تازه انتخاب کنید. فایل قبلی تا ذخیره‌ی موفق می‌ماند.', 'medyar-health-clubs' ); ?></span></p>
				<?php foreach ( MHC_Doctor_Fields::files() as $kind => $def ) : ?>
					<?php
					$temp    = $temps[ $kind ] ?? null;
					$cleared = MHC_Doctor_Signup::is_cleared( $uid, $kind );
					$kept    = ( ! $cleared && isset( $stored[ $kind ] ) ) ? $stored[ $kind ] : null;
					$filled  = $temp || $kept;
					$fname   = $temp ? (string) ( $temp['name'] ?? '' ) : ( $kept ? (string) ( $kept['name'] ?? '' ) : '' );
					$fmsg    = $err_text( $kind );
					$url     = ( ! $temp && $kept ) ? MHC_Files::url( (int) $row['id'], $kind ) : '';
					?>
					<div class="mns-na__file-wrap<?php echo '' !== $fmsg ? ' is-invalid' : ''; ?>" data-field="<?php echo esc_attr( $kind ); ?>"<?php echo $filled ? ' data-uploaded="1"' : ''; ?><?php echo $kept && ! $temp ? ' data-mhc-kept="1"' : ''; ?>>
						<label class="mns-na__file<?php echo $filled ? ' is-filled' : ''; ?><?php echo '' !== $fmsg ? ' is-invalid' : ''; ?>">
							<span class="mns-na__file-ico" aria-hidden="true"><?php echo $ico( (string) $def['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="mns-na__file-text">
								<b><?php echo esc_html( (string) $def['label'] ); ?><span class="mns-req" aria-hidden="true">*</span></b>
								<small data-mhc-file-name><?php echo esc_html( '' !== $fname ? $fname : __( 'فایلی انتخاب نشده', 'medyar-health-clubs' ) ); ?></small>
							</span>
							<span class="mns-na__file-btn"><?php echo esc_html__( 'انتخاب فایل', 'medyar-health-clubs' ); ?></span>
							<input type="file" name="<?php echo esc_attr( $kind ); ?>" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" />
						</label>
						<button type="button" class="mns-na__file-remove" data-mhc-file-remove aria-label="<?php echo esc_attr__( 'حذف فایل', 'medyar-health-clubs' ); ?>"<?php echo $filled ? '' : ' hidden'; ?>><?php echo mhc_icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
						<input type="hidden" name="mhc_clear_file[<?php echo esc_attr( $kind ); ?>]" value="1" data-mhc-clear-flag <?php echo ( $cleared && ! $temp ) ? '' : 'disabled'; ?> />
						<?php if ( '' !== $url ) : ?>
							<p class="mns-na__hint"><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'مشاهده‌ی فایل فعلی', 'medyar-health-clubs' ); ?></a></p>
						<?php endif; ?>
						<span class="mns-na__err" data-mhc-err="<?php echo esc_attr( $kind ); ?>" role="alert"><?php echo esc_html( $fmsg ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="mns-pf-form__foot">
				<button type="submit" class="mns-submit-btn mns-pf-form__btn" data-mhc-submit><?php echo esc_html__( 'ذخیره اطلاعات', 'medyar-health-clubs' ); ?></button>
			</div>
		</form>
	</div>
</section>
