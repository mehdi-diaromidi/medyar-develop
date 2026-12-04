<?php
/**
 * Approved doctor detail (admin).
 *
 * @var array<string,mixed> $row
 * @var array<string,int|float> $stats
 * @var array<int,array<string,mixed>> $courses
 * @var string $phone
 * @var array<int,string> $reasons
 * @var string $courses_url
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$doctor_id = (int) ( $row['id'] ?? 0 );
$user_id   = (int) ( $row['user_id'] ?? 0 );
$status    = (string) ( $row['status'] ?? '' );
$files     = MHC_Doctor_Applications::files_of( $row );
$place     = MHC_Doctor_Fields::place_labels( (string) ( $row['province'] ?? '' ), (string) ( $row['city_id'] ?? '' ) );
$back      = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTORS );
$available = ! empty( $row['available'] );
$specs     = MHC_Settings::specialties();
$fa        = static function ( $n ) {
	if ( class_exists( 'MNS_Format', false ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
		return MNS_Format::digits( (string) $n );
	}
	return (string) $n;
};
?>
<p><a href="<?php echo esc_url( $back ); ?>">&larr; <?php echo esc_html__( 'بازگشت به فهرست پزشکان', 'medyar-health-clubs' ); ?></a></p>

<div class="mhc-admin-kpi" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin:16px 0">
	<div class="mhc-admin-card"><strong><?php echo esc_html( $fa( (int) ( $stats['active'] ?? 0 ) ) ); ?></strong><br /><?php echo esc_html__( 'دورهٔ فعال', 'medyar-health-clubs' ); ?></div>
	<div class="mhc-admin-card"><strong><?php echo esc_html( $fa( (int) ( $stats['closed'] ?? 0 ) ) ); ?></strong><br /><?php echo esc_html__( 'دورهٔ بسته', 'medyar-health-clubs' ); ?></div>
	<div class="mhc-admin-card"><strong><?php echo esc_html( (float) ( $stats['avg'] ?? 0 ) > 0 ? $fa( number_format( (float) $stats['avg'], 1 ) ) : '—' ); ?></strong><br /><?php echo esc_html__( 'میانگین امتیاز', 'medyar-health-clubs' ); ?></div>
	<div class="mhc-admin-card"><strong><?php echo esc_html( $fa( (int) ( $stats['earned'] ?? 0 ) ) ); ?></strong><br /><?php echo esc_html__( 'درآمد واریزشده (تومان)', 'medyar-health-clubs' ); ?></div>
</div>

<div style="display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:16px;align-items:start">
	<div>
		<div class="postbox">
			<div class="postbox-header"><h2><?php echo esc_html__( 'اطلاعات و ویرایش', 'medyar-health-clubs' ); ?></h2></div>
			<div class="inside">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
					<input type="hidden" name="action" value="mhc_doctor_admin_save" />
					<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
					<table class="form-table" role="presentation"><tbody>
						<tr><th><?php echo esc_html__( 'وضعیت', 'medyar-health-clubs' ); ?></th><td><?php echo esc_html( MHC_Admin_Doctors::status_label( $status ) ); ?></td></tr>
						<tr><th><label for="mhc_doc_first"><?php echo esc_html__( 'نام', 'medyar-health-clubs' ); ?></label></th>
							<td><input class="regular-text" name="first_name" id="mhc_doc_first" value="<?php echo esc_attr( (string) $row['first_name'] ); ?>" required /></td></tr>
						<tr><th><label for="mhc_doc_last"><?php echo esc_html__( 'نام خانوادگی', 'medyar-health-clubs' ); ?></label></th>
							<td><input class="regular-text" name="last_name" id="mhc_doc_last" value="<?php echo esc_attr( (string) $row['last_name'] ); ?>" required /></td></tr>
						<tr><th><?php echo esc_html__( 'موبایل', 'medyar-health-clubs' ); ?></th><td dir="ltr"><?php echo '' !== $phone ? esc_html( $phone ) : '—'; ?></td></tr>
						<tr><th><label for="mhc_doc_nid"><?php echo esc_html__( 'کد ملی', 'medyar-health-clubs' ); ?></label></th>
							<td><input class="regular-text" name="national_id" id="mhc_doc_nid" dir="ltr" value="<?php echo esc_attr( (string) $row['national_id'] ); ?>" required /></td></tr>
						<tr><th><label for="mhc_doc_mc"><?php echo esc_html__( 'نظام پزشکی', 'medyar-health-clubs' ); ?></label></th>
							<td><input class="regular-text" name="mc_number" id="mhc_doc_mc" dir="ltr" value="<?php echo esc_attr( (string) $row['mc_number'] ); ?>" required /></td></tr>
						<tr><th><label for="mhc_doc_spec"><?php echo esc_html__( 'تخصص', 'medyar-health-clubs' ); ?></label></th>
							<td><select name="specialty" id="mhc_doc_spec" class="regular-text">
								<?php foreach ( $specs as $spec ) : ?>
									<option value="<?php echo esc_attr( $spec ); ?>" <?php selected( (string) $row['specialty'], $spec ); ?>><?php echo esc_html( $spec ); ?></option>
								<?php endforeach; ?>
								<?php if ( (string) $row['specialty'] && ! in_array( (string) $row['specialty'], $specs, true ) ) : ?>
									<option value="<?php echo esc_attr( (string) $row['specialty'] ); ?>" selected><?php echo esc_html( (string) $row['specialty'] ); ?></option>
								<?php endif; ?>
							</select></td></tr>
						<tr><th><label for="mhc_doc_prov"><?php echo esc_html__( 'کد استان', 'medyar-health-clubs' ); ?></label></th>
							<td><input class="small-text" name="province" id="mhc_doc_prov" dir="ltr" value="<?php echo esc_attr( (string) $row['province'] ); ?>" />
							<span class="description"><?php echo esc_html( $place[0] ); ?></span></td></tr>
						<tr><th><label for="mhc_doc_city"><?php echo esc_html__( 'شناسه شهر', 'medyar-health-clubs' ); ?></label></th>
							<td><input class="regular-text" name="city_id" id="mhc_doc_city" value="<?php echo esc_attr( (string) $row['city_id'] ); ?>" />
							<span class="description"><?php echo esc_html( $place[1] ); ?></span></td></tr>
						<tr><th><label for="mhc_doc_addr"><?php echo esc_html__( 'آدرس مطب', 'medyar-health-clubs' ); ?></label></th>
							<td><input class="large-text" name="address" id="mhc_doc_addr" value="<?php echo esc_attr( (string) $row['address'] ); ?>" /></td></tr>
						<tr><th><?php echo esc_html__( 'کد دعوت', 'medyar-health-clubs' ); ?></th><td dir="ltr"><code><?php echo esc_html( (string) ( $row['invite_code'] ?? '' ) ); ?></code></td></tr>
						<tr><th><?php echo esc_html__( 'در دسترس برای بیمار جدید', 'medyar-health-clubs' ); ?></th>
							<td><label><input type="checkbox" name="mhc_available" value="1" <?php checked( $available ); ?> />
							<?php echo esc_html__( 'پزشک در تخصیص خودکار و صف دیده می‌شود', 'medyar-health-clubs' ); ?></label></td></tr>
					</tbody></table>
					<?php submit_button( __( 'ذخیرهٔ تغییرات', 'medyar-health-clubs' ) ); ?>
				</form>
			</div>
		</div>

		<div class="postbox">
			<div class="postbox-header"><h2><?php echo esc_html__( 'آخرین دوره‌ها', 'medyar-health-clubs' ); ?></h2></div>
			<div class="inside">
				<p><a href="<?php echo esc_url( $courses_url ); ?>"><?php echo esc_html__( 'همهٔ دوره‌های این پزشک', 'medyar-health-clubs' ); ?></a></p>
				<?php if ( ! $courses ) : ?>
					<p><?php echo esc_html__( 'دوره‌ای نیست.', 'medyar-health-clubs' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr>
							<th><?php echo esc_html__( 'شماره', 'medyar-health-clubs' ); ?></th>
							<th><?php echo esc_html__( 'وضعیت', 'medyar-health-clubs' ); ?></th>
							<th><?php echo esc_html__( 'به‌روزرسانی', 'medyar-health-clubs' ); ?></th>
							<th></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $courses as $c ) : ?>
							<tr>
								<td><?php echo esc_html( $fa( (int) ( $c['number'] ?? 0 ) ) ); ?></td>
								<td><?php echo esc_html( MHC_Labels::course_status( (string) ( $c['status'] ?? '' ) ) ); ?></td>
								<td><?php echo esc_html( MHC_Admin_UI::jdate( (string) ( $c['updated_at'] ?? '' ), true ) ); ?></td>
								<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . MHC_Admin_Courses::SLUG . '&course=' . (int) $c['id'] ) ); ?>"><?php echo esc_html__( 'مشاهده', 'medyar-health-clubs' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>

		<div class="postbox">
			<div class="postbox-header"><h2><?php echo esc_html__( 'مدارک عضویت', 'medyar-health-clubs' ); ?></h2></div>
			<div class="inside">
				<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px">
					<?php foreach ( MHC_Doctor_Fields::files() as $kind => $def ) : ?>
						<?php
						$meta = $files[ $kind ] ?? null;
						$url  = $meta ? MHC_Files::url( $doctor_id, $kind ) : '';
						?>
						<figure style="margin:0;border:1px solid #dcdcde;border-radius:8px;padding:8px">
							<?php if ( $url && $meta && MHC_Files::is_image_meta( $meta ) ) : ?>
								<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $url ); ?>" alt="<?php echo esc_attr( (string) $def['label'] ); ?>" style="width:100%;height:140px;object-fit:contain;background:#f6f7f7" /></a>
							<?php else : ?>
								<div style="height:140px;display:flex;align-items:center;justify-content:center;background:#f6f7f7"><span class="dashicons dashicons-media-document" aria-hidden="true"></span></div>
							<?php endif; ?>
							<figcaption>
								<strong><?php echo esc_html( (string) $def['label'] ); ?></strong><br />
								<?php if ( $url ) : ?>
									<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'مشاهده', 'medyar-health-clubs' ); ?></a>
								<?php else : ?>
									<span><?php echo esc_html__( 'پیوست نشده', 'medyar-health-clubs' ); ?></span>
								<?php endif; ?>
							</figcaption>
						</figure>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
	</div>

	<div>
		<?php if ( 'approved' === $status ) : ?>
			<div class="postbox">
				<div class="postbox-header"><h2><?php echo esc_html__( 'تعلیق پزشک', 'medyar-health-clubs' ); ?></h2></div>
				<div class="inside">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mhc-confirm="<?php echo esc_attr__( 'این پزشک تعلیق شود؟', 'medyar-health-clubs' ); ?>">
						<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
						<input type="hidden" name="action" value="mhc_doctor_suspend" />
						<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
						<p>
							<label for="mhc_suspend_preset"><?php echo esc_html__( 'دلیل آماده', 'medyar-health-clubs' ); ?></label>
							<select name="reject_preset" id="mhc_suspend_preset" class="widefat" data-mhc-reject-preset>
								<option value=""><?php echo esc_html__( 'انتخاب کنید یا پایین بنویسید', 'medyar-health-clubs' ); ?></option>
								<?php foreach ( $reasons as $reason ) : ?>
									<option value="<?php echo esc_attr( $reason ); ?>"><?php echo esc_html( $reason ); ?></option>
								<?php endforeach; ?>
								<option value="__other__"><?php echo esc_html__( 'متن آزاد', 'medyar-health-clubs' ); ?></option>
							</select>
						</p>
						<p>
							<label for="mhc_suspend_note"><?php echo esc_html__( 'دلیل تعلیق (الزامی)', 'medyar-health-clubs' ); ?></label>
							<textarea name="suspend_note" id="mhc_suspend_note" class="widefat" rows="4" required data-mhc-reject-note></textarea>
						</p>
						<?php submit_button( __( 'تعلیق', 'medyar-health-clubs' ), 'delete', 'submit', false ); ?>
					</form>
				</div>
			</div>
		<?php elseif ( 'suspended' === $status ) : ?>
			<div class="postbox">
				<div class="postbox-header"><h2><?php echo esc_html__( 'فعال‌سازی مجدد', 'medyar-health-clubs' ); ?></h2></div>
				<div class="inside">
					<?php if ( ! empty( $row['reject_note'] ) ) : ?>
						<p><strong><?php echo esc_html__( 'دلیل تعلیق:', 'medyar-health-clubs' ); ?></strong> <?php echo esc_html( (string) $row['reject_note'] ); ?></p>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mhc-confirm="<?php echo esc_attr__( 'این پزشک دوباره فعال شود؟', 'medyar-health-clubs' ); ?>">
						<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
						<input type="hidden" name="action" value="mhc_doctor_reinstate" />
						<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
						<?php submit_button( __( 'فعال‌سازی', 'medyar-health-clubs' ), 'primary', 'submit', false ); ?>
					</form>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>