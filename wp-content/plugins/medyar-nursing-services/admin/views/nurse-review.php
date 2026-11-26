<?php
/**
 * Application review queue UX (T-I.3). Expects $user_id, $row, $files, $file_labels, $phone, $reject_reasons.
 *
 * Layout mirrors the affiliate plugin's referral edit: main column (applicant + documents) + side boxes
 * (action first, then rejection and the checklist). Name, photo, phone and request date are in the
 * identity bar above the tabs and are not repeated here.
 *
 * @var int                     $user_id
 * @var array<string,mixed>     $row
 * @var array<string,mixed>     $files
 * @var array<string,string>    $file_labels
 * @var string                  $phone
 * @var array<int,string>       $reject_reasons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$nid     = (string) ( $row['national_id'] ?? '' );
$nid_ok  = MNS_Admin_Ui::national_id_valid( $nid );
$license = trim( (string) ( $row['license_no'] ?? '' ) );
$qual    = (string) ( $row['qualification'] ?? '' );
$gender  = (string) ( $row['gender'] ?? '' );

global $wpdb;
$dup = 0;
if ( '' !== $nid ) {
	$dup = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM ' . MNS_DB::table( 'nurses' ) . ' WHERE national_id = %s AND user_id <> %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$nid,
			$user_id
		)
	);
}

$mobile_ok = '' !== $phone && preg_match( '/^09\d{9}$/', preg_replace( '/\D+/', '', $phone ) ?: '' );
$has_id    = ! empty( $files['national_card'] );
$has_lic   = ! empty( $files['license'] ) || ! empty( $files['license_card'] );
$docs_ok   = $has_id && $has_lic;

// Profile photo is optional — not part of attention checklist.
$checks = array(
	array( 'کد ملی معتبر است', $nid_ok ),
	array( 'کد ملی تکراری نیست', 0 === $dup ),
	array( 'شماره موبایل خوانا است', (bool) $mobile_ok ),
	array( 'شماره نظام وارد شده است', '' !== $license ),
	array( 'کارت ملی و پروانه پیوست شده‌اند', $docs_ok ),
);

$fail_n = 0;
foreach ( $checks as $c ) {
	if ( empty( $c[1] ) ) {
		++$fail_n;
	}
}

$next_id = (int) $wpdb->get_var(
	$wpdb->prepare(
		'SELECT user_id FROM ' . MNS_DB::table( 'nurses' ) . " WHERE status = 'pending' AND user_id <> %d ORDER BY applied_at ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$user_id
	)
);

$preview_kinds = array(
	'national_card' => 'کارت ملی',
	'license_card'  => 'پروانه',
	'license'       => 'پروانه',
	'profile_photo' => 'عکس پرسنلی',
	'photo'         => 'عکس پرسنلی',
	'military_card' => 'پایان خدمت',
);
$shown = array();
$docs  = array();
foreach ( $preview_kinds as $kind => $lab ) {
	if ( empty( $files[ $kind ] ) || isset( $shown[ $lab ] ) ) {
		continue;
	}
	$shown[ $lab ] = true;
	$fid           = (int) $files[ $kind ];
	$frow          = class_exists( 'MNS_Files', true ) ? MNS_Files::get( $fid ) : null;
	$docs[]        = array(
		'label'    => $lab,
		'url'      => MNS_Admin_Ui::file_url( $fid ),
		'is_image' => MNS_Admin_Ui::file_is_image( $frow ),
	);
}
?>
<div class="mns-two mns-review">
	<div class="mns-two__main">
		<div class="postbox mns-box">
			<div class="postbox-header"><h2>اطلاعات متقاضی</h2></div>
			<div class="inside">
				<table class="mns-details" role="presentation">
					<tr><th scope="row">جنسیت</th><td><?php echo esc_html( MNS_Admin_Ui::gender_label( $gender ) ); ?></td></tr>
					<tr>
						<th scope="row">کد ملی</th>
						<td>
							<?php if ( '' === $nid ) : ?>
								<span class="mns-muted">—</span>
							<?php else : ?>
								<bdi dir="ltr"><?php echo esc_html( MNS_Admin_Ui::phone( $nid ) ); ?></bdi>
								<?php
								echo MNS_Admin_Ui::flag_chip( $nid_ok ? 'معتبر' : 'نامعتبر', $nid_ok ? 'ok' : 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								if ( $dup > 0 ) {
									echo ' ' . MNS_Admin_Ui::flag_chip( 'تکراری', 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								}
								?>
							<?php endif; ?>
						</td>
					</tr>
					<tr><th scope="row">شماره نظام</th><td><?php echo '' !== $license ? '<bdi dir="ltr">' . esc_html( $license ) . '</bdi>' : '<span class="mns-muted">—</span>'; ?></td></tr>
					<tr><th scope="row">مدرک</th><td><?php echo esc_html( MNS_Admin_Ui::qualification_label( $qual ) ); ?></td></tr>
					<tr><th scope="row">سابقه</th><td><?php echo esc_html( MNS_Admin_Ui::experience_label( $row['experience'] ?? '' ) ); ?></td></tr>
					<tr><th scope="row">محل کار</th><td><?php echo '' !== trim( (string) ( $row['workplace'] ?? '' ) ) ? esc_html( (string) $row['workplace'] ) : '<span class="mns-muted">—</span>'; ?></td></tr>
					<tr><th scope="row">درباره</th><td><?php echo ! empty( $row['about'] ) ? nl2br( esc_html( (string) $row['about'] ) ) : '<span class="mns-muted">—</span>'; ?></td></tr>
				</table>
			</div>
		</div>

		<div class="postbox mns-box">
			<div class="postbox-header"><h2>مدارک پیوست</h2></div>
			<div class="inside">
				<?php if ( empty( $docs ) ) : ?>
					<?php MNS_Admin_Ui::empty_state( 'مدرکی پیوست نشده است.', 'dashicons-media-document' ); ?>
				<?php else : ?>
					<div class="mns-review-docs">
						<?php foreach ( $docs as $doc ) : ?>
							<figure class="mns-review-card">
								<a class="mns-review-card__frame" href="<?php echo esc_url( $doc['url'] ); ?>" target="_blank" rel="noopener">
									<?php if ( $doc['is_image'] && $doc['url'] ) : ?>
										<img src="<?php echo esc_url( $doc['url'] ); ?>" alt="<?php echo esc_attr( $doc['label'] ); ?>" loading="lazy" />
									<?php else : ?>
										<span class="dashicons dashicons-media-document" aria-hidden="true"></span>
									<?php endif; ?>
								</a>
								<figcaption class="mns-review-card__head">
									<strong><?php echo esc_html( $doc['label'] ); ?></strong>
									<a href="<?php echo esc_url( $doc['url'] ); ?>" target="_blank" rel="noopener">مشاهده</a>
								</figcaption>
							</figure>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<div class="mns-two__side">
		<div class="postbox mns-box">
			<div class="postbox-header"><h2>اقدام</h2></div>
			<div class="inside">
				<p class="mns-n360-lead">
					<?php if ( $fail_n > 0 ) : ?>
						<?php echo MNS_Admin_Ui::flag_chip( MNS_Admin_Ui::fa_n( $fail_n ) . ' مورد نیاز به توجه', 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php else : ?>
						<?php echo MNS_Admin_Ui::flag_chip( 'چک‌لیست کامل', 'ok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
					پس از تأیید، پنل پرستار فعال می‌شود.
				</p>
				<div class="mns-n360-actions">
					<?php if ( $next_id > 0 ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'mns_nurse_mod' ); ?>
							<input type="hidden" name="action" value="mns_nurse_approve" />
							<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>" />
							<input type="hidden" name="next_pending" value="<?php echo esc_attr( (string) $next_id ); ?>" />
							<?php submit_button( 'تأیید و بعدی', 'secondary', 'submit', false, array( 'data-mns-confirm' => 'تأیید و رفتن به درخواست بعدی؟' ) ); ?>
						</form>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'mns_nurse_mod' ); ?>
						<input type="hidden" name="action" value="mns_nurse_approve" />
						<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>" />
						<?php submit_button( 'تأیید عضویت', 'primary', 'submit', false, array( 'data-mns-confirm' => 'عضویت تأیید شود؟' ) ); ?>
					</form>
				</div>
				<?php if ( $next_id > 0 ) : ?>
					<p class="mns-n360-next"><a href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $next_id, 'tab' => 'review' ) ) ); ?>">درخواست بعدی بدون اقدام</a></p>
				<?php endif; ?>
			</div>
		</div>

		<div class="postbox mns-box">
			<div class="postbox-header"><h2>رد درخواست</h2></div>
			<div class="inside">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mns-status-form" data-mns-reject-form>
					<?php wp_nonce_field( 'mns_nurse_mod' ); ?>
					<input type="hidden" name="action" value="mns_nurse_reject" />
					<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>" />
					<?php if ( $next_id > 0 ) : ?>
						<input type="hidden" name="next_pending" value="<?php echo esc_attr( (string) $next_id ); ?>" />
					<?php endif; ?>
					<p>
						<label class="mns-label" for="reject_preset">دلیل رد</label>
						<select name="reject_preset" id="reject_preset" class="widefat" data-mns-reject-preset required>
							<option value="">انتخاب کنید</option>
							<?php foreach ( $reject_reasons as $rr ) : ?>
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
						<span class="description">متن دلیل برای متقاضی ارسال می‌شود.</span>
					</p>
					<p class="mns-reject-note" data-mns-reject-note hidden>
						<label class="mns-label" for="reject_note">متن رد برای متقاضی</label>
						<textarea name="reject_note" id="reject_note" rows="3" class="widefat" placeholder="دلیل رد را بنویسید…"></textarea>
					</p>
					<div class="mns-n360-actions">
						<button type="submit" class="button mns-btn-danger-outline" data-mns-confirm="درخواست رد شود؟">
							<?php echo esc_html( $next_id > 0 ? 'رد با دلیل و بعدی' : 'رد با دلیل' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div>

		<div class="postbox mns-box">
			<div class="postbox-header"><h2>چک‌لیست اعتبار</h2></div>
			<div class="inside">
				<ul class="mns-checklist">
					<?php foreach ( $checks as $c ) : ?>
						<?php $ok = ! empty( $c[1] ); ?>
						<li class="<?php echo $ok ? 'is-ok' : 'is-bad'; ?>">
							<span class="dashicons <?php echo $ok ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
							<span><?php echo esc_html( (string) $c[0] ); ?></span><span class="screen-reader-text"><?php echo esc_html( $ok ? 'بله' : 'خیر' ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
	</div>
</div>
