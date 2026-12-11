<?php
/**
 * Approved / suspended doctor profile — nurse-360 layout: stat cards, then main column + side boxes.
 *
 * @var array<string,mixed>            $row
 * @var array<string,int|float>        $stats
 * @var array<int,array<string,mixed>> $courses
 * @var string                         $phone
 * @var array<int,string>              $reasons
 * @var string                         $courses_url
 *
 * @package medyar-health-clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$doctor_id = (int) ( $row['id'] ?? 0 );
$status    = (string) ( $row['status'] ?? '' );
$files     = MHC_Doctor_Applications::files_of( $row );
$place     = MHC_Doctor_Fields::place_labels( (string) ( $row['province'] ?? '' ), (string) ( $row['city_id'] ?? '' ) );
$available = ! empty( $row['available'] );
$specs     = MHC_Settings::specialties();
$post_url  = admin_url( 'admin-post.php' );
$avg       = (float) ( $stats['avg'] ?? 0 );

$cards = array(
	array( 'label' => 'دوره‌ی فعال', 'value' => MHC_Admin_Doctors::fa( (int) ( $stats['active'] ?? 0 ) ), 'url' => $courses_url ),
	array( 'label' => 'دوره‌ی بسته', 'value' => MHC_Admin_Doctors::fa( (int) ( $stats['closed'] ?? 0 ) ) ),
	array( 'label' => 'میانگین امتیاز', 'value' => $avg > 0 ? MHC_Admin_Doctors::fa( number_format( $avg, 1 ) ) : '—' ),
	array( 'label' => 'درآمد واریزشده', 'value' => MHC_Admin_Doctors::fa( (int) ( $stats['earned'] ?? 0 ) ), 'unit' => 'تومان' ),
);
if ( class_exists( 'MNS_Admin_Ui', true ) ) {
	MNS_Admin_Ui::stats( $cards );
}
?>
<div class="mns-two">
	<div class="mns-two__main">
		<div class="postbox mns-box">
			<div class="postbox-header"><h2>اطلاعات پزشک</h2></div>
			<div class="inside">
				<form method="post" action="<?php echo esc_url( $post_url ); ?>">
					<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
					<input type="hidden" name="action" value="mhc_doctor_admin_save" />
					<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
					<?php
					$g_cur    = (string) get_user_meta( (int) $row['user_id'], 'gender', true );
					$cur_prov = strtoupper( (string) $row['province'] );
					$cur_city = (string) $row['city_id'];
					$all_prov = class_exists( 'MNS_Locations', true ) ? MNS_Locations::all_provinces() : array();
					?>
					<div class="mhc-dform">
						<fieldset class="mhc-dform__group">
							<legend class="mhc-dform__title">اطلاعات فردی</legend>
							<div class="mhc-dform__grid">
								<p class="mhc-dform__field"><label for="mhc_doc_first">نام</label>
									<input type="text" name="first_name" id="mhc_doc_first" value="<?php echo esc_attr( (string) $row['first_name'] ); ?>" required /></p>
								<p class="mhc-dform__field"><label for="mhc_doc_last">نام خانوادگی</label>
									<input type="text" name="last_name" id="mhc_doc_last" value="<?php echo esc_attr( (string) $row['last_name'] ); ?>" required /></p>
								<p class="mhc-dform__field"><label for="mhc_doc_nid">کد ملی</label>
									<input type="text" name="national_id" id="mhc_doc_nid" dir="ltr" inputmode="numeric" maxlength="10" value="<?php echo esc_attr( (string) $row['national_id'] ); ?>" required /></p>
								<p class="mhc-dform__field"><label for="mhc_doc_gender">جنسیت</label>
									<select name="gender" id="mhc_doc_gender">
										<?php if ( '' === $g_cur ) : ?><option value="" selected>انتخاب کنید</option><?php endif; ?>
										<option value="male" <?php selected( $g_cur, 'male' ); ?>>آقا</option>
										<option value="female" <?php selected( $g_cur, 'female' ); ?>>خانم</option>
									</select>
									<span class="mhc-dform__hint">تصویر پیش‌فرض پزشک بی‌عکس با همین انتخاب می‌شود.</span></p>
							</div>
						</fieldset>

						<fieldset class="mhc-dform__group">
							<legend class="mhc-dform__title">اطلاعات حرفه‌ای</legend>
							<div class="mhc-dform__grid">
								<p class="mhc-dform__field"><label for="mhc_doc_mc">شماره‌ی نظام پزشکی</label>
									<input type="text" name="mc_number" id="mhc_doc_mc" dir="ltr" inputmode="numeric" value="<?php echo esc_attr( (string) $row['mc_number'] ); ?>" required /></p>
								<p class="mhc-dform__field"><label for="mhc_doc_spec">تخصص</label>
									<select name="specialty" id="mhc_doc_spec">
										<?php foreach ( $specs as $spec ) : ?>
											<option value="<?php echo esc_attr( $spec ); ?>" <?php selected( (string) $row['specialty'], $spec ); ?>><?php echo esc_html( $spec ); ?></option>
										<?php endforeach; ?>
										<?php if ( (string) $row['specialty'] && ! in_array( (string) $row['specialty'], $specs, true ) ) : ?>
											<option value="<?php echo esc_attr( (string) $row['specialty'] ); ?>" selected><?php echo esc_html( (string) $row['specialty'] ); ?></option>
										<?php endif; ?>
									</select></p>
							</div>
						</fieldset>

						<fieldset class="mhc-dform__group">
							<legend class="mhc-dform__title">محل مطب</legend>
							<div class="mhc-dform__grid">
								<p class="mhc-dform__field"><label for="mhc_doc_prov">استان</label>
									<select name="province" id="mhc_doc_prov" required data-mhc-prov>
										<option value="">انتخاب کنید</option>
										<?php foreach ( MHC_Doctor_Fields::provinces() as $p ) : ?>
											<?php $code = strtoupper( (string) ( $p['code'] ?? '' ) ); ?>
											<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $cur_prov, $code ); ?>><?php echo esc_html( (string) ( $p['name'] ?? $code ) ); ?></option>
										<?php endforeach; ?>
									</select></p>
								<p class="mhc-dform__field"><label for="mhc_doc_city">شهر</label>
									<select name="city_id" id="mhc_doc_city" required data-mhc-city>
										<option value="">انتخاب کنید</option>
										<?php foreach ( $all_prov as $p ) : ?>
											<?php
											if ( ! is_array( $p ) ) {
												continue;
											}
											$code = strtoupper( (string) ( $p['code'] ?? '' ) );
											foreach ( (array) ( $p['cities'] ?? array() ) as $c ) :
												if ( ! is_array( $c ) ) {
													continue;
												}
												$cid = (string) ( $c['id'] ?? '' );
												?>
												<option value="<?php echo esc_attr( $cid ); ?>" data-prov="<?php echo esc_attr( $code ); ?>" <?php selected( $code === $cur_prov && ( $cid === $cur_city || (string) ( $c['name'] ?? '' ) === $cur_city ) ); ?>><?php echo esc_html( (string) ( $c['name'] ?? $cid ) ); ?></option>
											<?php endforeach; ?>
										<?php endforeach; ?>
									</select></p>
								<p class="mhc-dform__field mhc-dform__field--wide"><label for="mhc_doc_addr">آدرس مطب</label>
									<textarea name="address" id="mhc_doc_addr" rows="2" maxlength="500"><?php echo esc_textarea( (string) $row['address'] ); ?></textarea></p>
							</div>
						</fieldset>

						<fieldset class="mhc-dform__group">
							<legend class="mhc-dform__title">باشگاه</legend>
							<div class="mhc-dform__grid">
								<p class="mhc-dform__field"><span class="mhc-dform__label">کد دعوت</span>
									<code class="mhc-dform__code" dir="ltr"><?php echo esc_html( '' !== (string) ( $row['invite_code'] ?? '' ) ? (string) $row['invite_code'] : '—' ); ?></code></p>
								<p class="mhc-dform__field"><span class="mhc-dform__label">پذیرش بیمار جدید</span>
									<label class="mhc-dform__check"><input type="checkbox" name="mhc_available" value="1" <?php checked( $available ); ?> />
									در تخصیص خودکار و صف دیده می‌شود</label></p>
							</div>
						</fieldset>

						<div class="mhc-dform__foot">
							<?php submit_button( 'ذخیره‌ی تغییرات', 'primary', 'submit', false ); ?>
						</div>
					</div>
				</form>
				<script>
				( function () {
					var prov = document.querySelector( '[data-mhc-prov]' ), city = document.querySelector( '[data-mhc-city]' );
					if ( ! prov || ! city ) { return; }
					function sync() {
						var code = prov.value, keep = false;
						Array.prototype.forEach.call( city.options, function ( o ) {
							if ( ! o.value ) { return; }
							var show = o.getAttribute( 'data-prov' ) === code;
							o.hidden = ! show; o.disabled = ! show;
							if ( show && o.selected ) { keep = true; }
						} );
						if ( ! keep ) { city.value = ''; }
						city.disabled = ! code;
					}
					prov.addEventListener( 'change', sync );
					sync();
				} )();
				</script>
			</div>
		</div>

		<div class="postbox mns-box">
			<div class="postbox-header"><h2>آخرین دوره‌ها</h2><a class="mns-box__link" href="<?php echo esc_url( $courses_url ); ?>">همه‌ی دوره‌های این پزشک</a></div>
			<div class="inside">
				<?php if ( ! $courses ) : ?>
					<p class="mns-empty"><span class="dashicons dashicons-list-view" aria-hidden="true"></span> دوره‌ای نیست.</p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th>شماره</th><th>وضعیت</th><th>به‌روزرسانی</th><th></th></tr></thead>
						<tbody>
						<?php foreach ( $courses as $c ) : ?>
							<tr>
								<td><?php echo esc_html( MHC_Admin_Doctors::fa( (int) ( $c['number'] ?? 0 ) ) ); ?></td>
								<td><?php echo esc_html( MHC_Labels::course_status( (string) ( $c['status'] ?? '' ) ) ); ?></td>
								<td><?php echo esc_html( MHC_Admin_UI::jdate( (string) ( $c['updated_at'] ?? '' ), true ) ); ?></td>
								<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . MHC_Admin_Courses::SLUG . '&course=' . (int) $c['id'] ) ); ?>">مشاهده</a></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>

		<div class="postbox mns-box">
			<div class="postbox-header"><h2>مدارک پیوست</h2></div>
			<div class="inside">
				<div class="mns-review-docs">
					<?php foreach ( MHC_Doctor_Fields::files() as $kind => $def ) : ?>
						<?php
						$meta = $files[ $kind ] ?? null;
						$url  = $meta ? MHC_Files::url( $doctor_id, $kind ) : '';
						?>
						<figure class="mns-review-card">
							<?php if ( $url ) : ?>
								<a class="mns-review-card__frame" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">
									<?php if ( $meta && MHC_Files::is_image_meta( $meta ) ) : ?>
										<img src="<?php echo esc_url( $url ); ?>" alt="<?php echo esc_attr( (string) $def['label'] ); ?>" loading="lazy" />
									<?php else : ?>
										<span class="dashicons dashicons-media-document" aria-hidden="true"></span>
									<?php endif; ?>
								</a>
							<?php else : ?>
								<span class="mns-review-card__frame"><span class="dashicons dashicons-media-document" aria-hidden="true"></span></span>
							<?php endif; ?>
							<figcaption class="mns-review-card__head">
								<strong><?php echo esc_html( (string) $def['label'] ); ?></strong>
								<?php if ( $url ) : ?>
									<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">مشاهده</a>
								<?php else : ?>
									<span class="mns-muted">پیوست نشده</span>
								<?php endif; ?>
							</figcaption>
						</figure>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
	</div>

	<div class="mns-two__side">
		<?php MHC_Admin_Doctors::photo_box( $row ); ?>
		<?php if ( 'approved' === $status ) : ?>
			<div class="postbox mns-box" id="mhc-suspend-box">
				<div class="postbox-header"><h2>تعلیق</h2></div>
				<div class="inside">
					<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mns-status-form" data-mns-reject-form>
						<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
						<input type="hidden" name="action" value="mhc_doctor_suspend" />
						<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
						<p>
							<label class="mns-label" for="suspend_preset">دلیل تعلیق</label>
							<select name="reject_preset" id="suspend_preset" class="widefat" data-mns-reject-preset required>
								<option value="">انتخاب کنید</option>
								<?php foreach ( $reasons as $rr ) : ?>
									<?php
									$rr = (string) $rr;
									if ( '' === $rr || preg_match( '/سایر|دیگر/u', $rr ) ) {
										continue;
									}
									?>
									<option value="<?php echo esc_attr( $rr ); ?>"><?php echo esc_html( $rr ); ?></option>
								<?php endforeach; ?>
								<option value="__other__">دلایل دیگر</option>
							</select>
						</p>
						<p class="mns-reject-note" data-mns-reject-note hidden>
							<label class="mns-label" for="suspend_note">متن دلیل تعلیق</label>
							<textarea name="suspend_note" id="suspend_note" rows="3" class="widefat" placeholder="دلیل تعلیق را بنویسید…"></textarea>
						</p>
						<div class="mns-n360-actions">
							<button type="submit" class="button mns-btn-danger-outline" data-mns-confirm="این پزشک تعلیق شود؟">تعلیق پزشک</button>
						</div>
					</form>
				</div>
			</div>
		<?php elseif ( 'suspended' === $status ) : ?>
			<div class="postbox mns-box">
				<div class="postbox-header"><h2>تعلیق</h2></div>
				<div class="inside">
					<?php if ( ! empty( $row['reject_note'] ) ) : ?>
						<p><strong>دلیل تعلیق:</strong> <?php echo esc_html( (string) $row['reject_note'] ); ?></p>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( $post_url ); ?>">
						<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
						<input type="hidden" name="action" value="mhc_doctor_reinstate" />
						<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
						<?php submit_button( 'بازگردانی', 'primary', 'submit', false, array( 'data-mns-confirm' => 'این پزشک دوباره فعال شود؟' ) ); ?>
					</form>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>
