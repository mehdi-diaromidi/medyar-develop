<?php
/**
 * Doctor application review — same layout as the nurse review (nurse-review.php):
 * main column (applicant + documents), side boxes (action, rejection, checklist).
 * Status, mobile, specialty and request date are in the identity bar above and are not repeated.
 *
 * @var array<string,mixed> $row
 * @var string              $phone
 * @var array<int,string>   $reasons
 * @var int                 $next_id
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
$nid       = (string) ( $row['national_id'] ?? '' );
$nid_ok    = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::national_id_valid( $nid ) : ( 10 === strlen( $nid ) );
$mc        = trim( (string) ( $row['mc_number'] ?? '' ) );
$dash      = '<span class="mns-muted">—</span>';

global $wpdb;
$dup = 0;
if ( '' !== $nid && MHC_Migrations::tables_ready() ) {
	$dup = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM ' . MHC_DB::table( 'doctors' ) . " WHERE club = 'bp' AND national_id = %s AND id <> %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$nid,
			$doctor_id
		)
	);
}

$docs      = array();
$req_ok    = true;
foreach ( MHC_Doctor_Fields::files() as $kind => $def ) {
	$meta = $files[ $kind ] ?? null;
	if ( ! $meta ) {
		if ( ! empty( $def['required'] ) ) {
			$req_ok = false;
		}
		continue;
	}
	$docs[] = array(
		'label'    => (string) $def['label'],
		'url'      => MHC_Files::url( $doctor_id, $kind ),
		'is_image' => MHC_Files::is_image_meta( $meta ),
	);
}

$mobile_ok = (bool) preg_match( '/^09\d{9}$/', (string) preg_replace( '/\D+/', '', $phone ) );
$checks    = array(
	array( 'کد ملی معتبر است', $nid_ok ),
	array( 'کد ملی تکراری نیست', 0 === $dup ),
	array( 'شماره موبایل خوانا است', $mobile_ok ),
	array( 'شماره نظام پزشکی وارد شده است', '' !== $mc ),
	array( 'مدارک اجباری پیوست شده‌اند', $req_ok ),
);
$fail_n = 0;
foreach ( $checks as $c ) {
	if ( empty( $c[1] ) ) {
		++$fail_n;
	}
}
$post_url = admin_url( 'admin-post.php' );
?>
<div class="mns-two mns-review">
	<div class="mns-two__main">
		<div class="postbox mns-box">
			<div class="postbox-header"><h2>اطلاعات متقاضی</h2></div>
			<div class="inside">
				<table class="mns-details" role="presentation">
					<tr>
						<th scope="row">کد ملی</th>
						<td>
							<?php if ( '' === $nid ) : ?>
								<?php echo $dash; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php else : ?>
								<bdi dir="ltr"><?php echo esc_html( MHC_Admin_Doctors::fa( $nid ) ); ?></bdi>
								<?php
								echo MHC_Admin_Doctors::chip( $nid_ok ? 'معتبر' : 'نامعتبر', $nid_ok ? 'ok' : 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								if ( $dup > 0 ) {
									echo ' ' . MHC_Admin_Doctors::chip( 'تکراری', 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								}
								?>
							<?php endif; ?>
						</td>
					</tr>
					<tr><th scope="row">شماره نظام پزشکی</th><td><?php echo '' !== $mc ? '<bdi dir="ltr">' . esc_html( MHC_Admin_Doctors::fa( $mc ) ) . '</bdi>' : $dash; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
					<tr><th scope="row">استان / شهر</th><td><?php echo esc_html( trim( implode( ' / ', array_filter( array( (string) $place[0], (string) $place[1] ) ) ) ) ?: '—' ); ?></td></tr>
					<tr><th scope="row">آدرس مطب</th><td><?php echo '' !== trim( (string) ( $row['address'] ?? '' ) ) ? esc_html( (string) $row['address'] ) : $dash; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
				</table>
			</div>
		</div>

		<div class="postbox mns-box">
			<div class="postbox-header"><h2>مدارک پیوست</h2></div>
			<div class="inside">
				<?php if ( empty( $docs ) ) : ?>
					<p class="mns-empty"><span class="dashicons dashicons-media-document" aria-hidden="true"></span> مدرکی پیوست نشده است.</p>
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
		<?php MHC_Admin_Doctors::photo_box( $row ); ?>
		<?php if ( 'pending' === $status ) : ?>
			<div class="postbox mns-box">
				<div class="postbox-header"><h2>اقدام</h2></div>
				<div class="inside">
					<p class="mns-n360-lead">
						<?php if ( $fail_n > 0 ) : ?>
							<?php echo MHC_Admin_Doctors::chip( MHC_Admin_Doctors::fa( $fail_n ) . ' مورد نیاز به توجه', 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php else : ?>
							<?php echo MHC_Admin_Doctors::chip( 'چک‌لیست کامل', 'ok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php endif; ?>
						پس از تأیید، پنل پزشک و کد دعوت یکتا فعال می‌شود.
					</p>
					<div class="mns-n360-actions">
						<?php if ( $next_id > 0 ) : ?>
							<form method="post" action="<?php echo esc_url( $post_url ); ?>">
								<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
								<input type="hidden" name="action" value="mhc_doctor_approve" />
								<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
								<input type="hidden" name="next_pending" value="<?php echo esc_attr( (string) $next_id ); ?>" />
								<?php submit_button( 'تأیید و بعدی', 'secondary', 'submit', false, array( 'data-mns-confirm' => 'تأیید و رفتن به درخواست بعدی؟' ) ); ?>
							</form>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( $post_url ); ?>">
							<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
							<input type="hidden" name="action" value="mhc_doctor_approve" />
							<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
							<?php submit_button( 'تأیید عضویت', 'primary', 'submit', false, array( 'data-mns-confirm' => 'عضویت پزشک تأیید شود؟' ) ); ?>
						</form>
					</div>
					<?php if ( $next_id > 0 ) : ?>
						<p class="mns-n360-next"><a href="<?php echo esc_url( MHC_Admin_Doctors::detail_url( $next_id ) ); ?>">درخواست بعدی بدون اقدام</a></p>
					<?php endif; ?>
				</div>
			</div>

			<div class="postbox mns-box">
				<div class="postbox-header"><h2>رد درخواست</h2></div>
				<div class="inside">
					<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mns-status-form" data-mns-reject-form>
						<?php wp_nonce_field( 'mhc_doctor_mod' ); ?>
						<input type="hidden" name="action" value="mhc_doctor_reject" />
						<input type="hidden" name="doctor_id" value="<?php echo esc_attr( (string) $doctor_id ); ?>" />
						<?php if ( $next_id > 0 ) : ?>
							<input type="hidden" name="next_pending" value="<?php echo esc_attr( (string) $next_id ); ?>" />
						<?php endif; ?>
						<p>
							<label class="mns-label" for="reject_preset">دلیل رد</label>
							<select name="reject_preset" id="reject_preset" class="widefat" data-mns-reject-preset required>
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
		<?php else : ?>
			<div class="postbox mns-box">
				<div class="postbox-header"><h2>رد درخواست</h2></div>
				<div class="inside">
					<p><?php echo MHC_Admin_Doctors::status_badge( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php if ( ! empty( $row['reviewed_at'] ) ) : ?>
						<span class="mns-muted"><?php echo esc_html( MHC_Admin_UI::jdate( (string) $row['reviewed_at'], true ) ); ?></span>
					<?php endif; ?></p>
					<?php if ( ! empty( $row['reject_note'] ) ) : ?>
						<p><strong>دلیل:</strong> <?php echo esc_html( (string) $row['reject_note'] ); ?></p>
					<?php endif; ?>
					<p class="description">پزشک می‌تواند فرم را اصلاح و دوباره ارسال کند؛ آن‌وقت درخواست دوباره در انتظار بررسی می‌آید.</p>
				</div>
			</div>
		<?php endif; ?>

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
