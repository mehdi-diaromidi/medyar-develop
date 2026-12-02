<?php
/**
 * Doctor application review (admin only).
 *
 * @var array<string,mixed> $row
 * @var string $phone
 * @var array<int,string> $reasons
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
$back      = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTOR_APPS );
$nid       = (string) ( $row['national_id'] ?? '' );
$nid_ok    = class_exists( 'MNS_Admin_Ui', false ) ? MNS_Admin_Ui::national_id_valid( $nid ) : ( class_exists( 'MNS_Nurse_Applications', false ) && MNS_Nurse_Applications::valid_national_id( $nid ) );
?>
<p><a href="<?php echo esc_url( $back ); ?>">&larr; <?php echo esc_html__( 'بازگشت به فهرست', 'medyar-health-clubs' ); ?></a></p>
<div style="display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:16px;align-items:start">
	<div>
		<div class="postbox">
			<div class="postbox-header"><h2><?php echo esc_html__( 'اطلاعات متقاضی', 'medyar-health-clubs' ); ?></h2></div>
			<div class="inside">
				<table class="widefat striped">
					<tbody>
						<tr><th><?php echo esc_html__( 'نام', 'medyar-health-clubs' ); ?></th><td><?php echo esc_html( trim( (string) $row['first_name'] . ' ' . (string) $row['last_name'] ) ); ?></td></tr>
						<tr><th><?php echo esc_html__( 'موبایل', 'medyar-health-clubs' ); ?></th><td dir="ltr"><?php echo '' !== $phone ? esc_html( $phone ) : '—'; ?></td></tr>
						<tr><th><?php echo esc_html__( 'کد ملی', 'medyar-health-clubs' ); ?></th><td dir="ltr"><?php echo esc_html( $nid ); ?><?php echo $nid_ok ? '' : ' <span style="color:#b32d2e">' . esc_html__( '(نامعتبر)', 'medyar-health-clubs' ) . '</span>'; ?></td></tr>
						<tr><th><?php echo esc_html__( 'نظام پزشکی', 'medyar-health-clubs' ); ?></th><td dir="ltr"><?php echo esc_html( (string) $row['mc_number'] ); ?></td></tr>
						<tr><th><?php echo esc_html__( 'تخصص', 'medyar-health-clubs' ); ?></th><td><?php echo esc_html( (string) $row['specialty'] ); ?></td></tr>
						<tr><th><?php echo esc_html__( 'استان / شهر', 'medyar-health-clubs' ); ?></th><td><?php echo esc_html( $place[0] . ' — ' . $place[1] ); ?></td></tr>
						<tr><th><?php echo esc_html__( 'آدرس مطب', 'medyar-health-clubs' ); ?></th><td><?php echo '' !== trim( (string) $row['address'] ) ? esc_html( (string) $row['address'] ) : '—'; ?></td></tr>
						<tr><th><?php echo esc_html__( 'وضعیت', 'medyar-health-clubs' ); ?></th><td><?php echo esc_html( MHC_Admin_Doctors::status_label( $status ) ); ?></td></tr>
						<?php if ( ! empty( $row['invite_code'] ) ) : ?>
							<tr><th><?php echo esc_html__( 'کد دعوت', 'medyar-health-clubs' ); ?></th><td dir="ltr"><code><?php echo esc_html( (string) $row['invite_code'] ); ?></code></td></tr>
						<?php endif; ?>
						<tr><th><?php echo esc_html__( 'کاربر', 'medyar-health-clubs' ); ?></th><td>#<?php echo esc_html( (string) $user_id ); ?></td></tr>
					</tbody>
				</table>
			</div>
		</div>
		<div class="postbox">
			<div class="postbox-header"><h2><?php echo esc_html__( 'مدارک', 'medyar-health-clubs' ); ?></h2></div>
			<div class="inside">
				<?php echo MHC_Admin_UI::hint( 'پیش‌نمایش فقط برای مدیر باشگاه است. نشانی مستقیم فایل برای دیگران باز نمی‌شود.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
								<div style="height:140px;display:flex;align-items:center;justify-content:center;background:#f6f7f7">
									<span class="dashicons dashicons-media-document" aria-hidden="true"></span>
								</div>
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
		<?php if ( 'pending' === $status ) : ?>
			<div class="postbox">
				<div class="postbox-header"><h2><?php echo esc_html__( 'تأیید', 'medyar-health-clubs' ); ?></h2></div>
				<div class="inside">
					<p><?php echo esc_html__( 'با تأیید، نقش پزشک باشگاه و کد دعوت یکتا ساخته می‌شود.', 'medyar-health-clubs' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mhc-confirm="<?php echo esc_attr__( 'درخواست پزشک تأیید شود؟', 'medyar-health-clubs' ); ?>">
						<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
						<input type="hidden" name="action" value="mhc_doctor_approve" />
						<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
						<?php submit_button( __( 'تأیید پزشک', 'medyar-health-clubs' ), 'primary', 'submit', false ); ?>
					</form>
				</div>
			</div>
			<div class="postbox">
				<div class="postbox-header"><h2><?php echo esc_html__( 'رد با دلیل', 'medyar-health-clubs' ); ?></h2></div>
				<div class="inside">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mhc-confirm="<?php echo esc_attr__( 'درخواست رد شود؟', 'medyar-health-clubs' ); ?>">
						<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
						<input type="hidden" name="action" value="mhc_doctor_reject" />
						<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
						<p>
							<label for="mhc_reject_preset"><?php echo esc_html__( 'دلیل آماده', 'medyar-health-clubs' ); ?></label>
							<select name="reject_preset" id="mhc_reject_preset" class="widefat" data-mhc-reject-preset>
								<option value=""><?php echo esc_html__( 'انتخاب کنید یا پایین بنویسید', 'medyar-health-clubs' ); ?></option>
								<?php foreach ( $reasons as $reason ) : ?>
									<option value="<?php echo esc_attr( $reason ); ?>"><?php echo esc_html( $reason ); ?></option>
								<?php endforeach; ?>
								<option value="__other__"><?php echo esc_html__( 'متن آزاد', 'medyar-health-clubs' ); ?></option>
							</select>
						</p>
						<p>
							<label for="mhc_reject_note"><?php echo esc_html__( 'متن دلیل برای پزشک', 'medyar-health-clubs' ); ?></label>
							<textarea name="reject_note" id="mhc_reject_note" class="widefat" rows="4" required data-mhc-reject-note placeholder="<?php echo esc_attr__( 'دلیل رد را بنویسید', 'medyar-health-clubs' ); ?>"></textarea>
						</p>
						<?php submit_button( __( 'رد با دلیل', 'medyar-health-clubs' ), 'delete', 'submit', false ); ?>
					</form>
				</div>
			</div>
		<?php else : ?>
			<div class="postbox">
				<div class="postbox-header"><h2><?php echo esc_html__( 'نتیجهٔ بررسی', 'medyar-health-clubs' ); ?></h2></div>
				<div class="inside">
					<p><?php echo esc_html( MHC_Admin_Doctors::status_label( $status ) ); ?></p>
					<?php if ( ! empty( $row['reject_note'] ) ) : ?>
						<p><?php echo esc_html( (string) $row['reject_note'] ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>
