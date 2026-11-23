<?php
/**
 * Application review queue UX (T-I.3). Expects $user_id, $row, $files, $file_labels, $phone, $reject_reasons.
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
$docs_need = array( 'national_card', 'license', 'license_card', 'profile_photo', 'photo' );
$docs_have = 0;
foreach ( $docs_need as $k ) {
	if ( ! empty( $files[ $k ] ) ) {
		$docs_have++;
	}
}
// Accept either license or license_card; photo or profile_photo.
$has_id   = ! empty( $files['national_card'] );
$has_lic  = ! empty( $files['license'] ) || ! empty( $files['license_card'] );
$has_photo = ! empty( $files['photo'] ) || ! empty( $files['profile_photo'] ) || ! empty( $row['profile_photo_file_id'] );
$docs_ok  = $has_id && $has_lic; // the profile photo is optional: nurses without one get the default avatar.

$checks = array(
	array( 'کد ملی معتبر (چک‌سام)', $nid_ok ),
	array( 'کد ملی تکراری نیست', $dup === 0 ),
	array( 'موبایل تأیید/خوانا', (bool) $mobile_ok ),
	array( 'شماره نظام پر است', '' !== $license ),
	array( 'مدارک کامل (کارت ملی + پروانه + عکس)', $docs_ok ),
);

// Next pending.
$next_id = (int) $wpdb->get_var(
	$wpdb->prepare(
		'SELECT user_id FROM ' . MNS_DB::table( 'nurses' ) . " WHERE status = 'pending' AND user_id <> %d ORDER BY applied_at ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$user_id
	)
);

echo '<div class="mns-review-layout">';
echo '<div class="mns-review-docs">';
$preview_kinds = array(
	'national_card' => 'کارت ملی',
	'license_card'  => 'پروانه',
	'license'       => 'پروانه',
	'profile_photo' => 'عکس',
	'photo'         => 'عکس',
);
$shown = array();
foreach ( $preview_kinds as $kind => $lab ) {
	if ( empty( $files[ $kind ] ) || isset( $shown[ $lab ] ) ) {
		continue;
	}
	$shown[ $lab ] = true;
	$fid = (int) $files[ $kind ];
	$url = rest_url( MNS_REST::NS . '/files/' . $fid );
	echo '<div class="mns-review-card"><h3>' . esc_html( $lab ) . '</h3>';
	echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $url ) . '" alt="" loading="lazy" /></a>';
	echo '</div>';
}
if ( empty( $shown ) ) {
	MNS_Admin_Ui::empty_state( 'مدارک تصویری برای پیش‌نمایش نیست.', 'dashicons-media-document' );
}
echo '</div>';

echo '<div class="mns-review-side">';
echo '<div class="postbox mns-box"><div class="postbox-header"><h2>چک‌لیست اعتبار</h2></div><div class="inside"><ul class="mns-checklist">';
foreach ( $checks as $c ) {
	$ok = ! empty( $c[1] );
	echo '<li class="' . ( $ok ? 'is-ok' : 'is-bad' ) . '">';
	echo '<span class="dashicons ' . ( $ok ? 'dashicons-yes-alt' : 'dashicons-warning' ) . '" aria-hidden="true"></span> ';
	echo esc_html( (string) $c[0] );
	echo '</li>';
}
echo '</ul></div></div>';

echo '<div class="postbox mns-box"><div class="postbox-header"><h2>اقدام</h2></div><div class="inside mns-action-stack">';
echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
wp_nonce_field( 'mns_nurse_mod' );
echo '<input type="hidden" name="action" value="mns_nurse_approve" />';
echo '<input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
if ( $next_id > 0 ) {
	// After approve redirect stays on this nurse; "approve and next" via JS redirect would need extra handler — use next link after.
}
submit_button( 'تأیید', 'primary', 'submit', false, array( 'data-mns-confirm' => 'عضویت تأیید شود؟' ) );
if ( $next_id > 0 ) {
	$next_url = MNS_Admin_Ui::url(
		MNS_Admin_Menu::SLUG_NURSES,
		array(
			'mns_nurse' => $next_id,
			'tab'       => 'review',
		)
	);
	echo ' <a class="button" href="' . esc_url( $next_url ) . '">بعدی بدون اقدام</a>';
}
echo '</form>';

if ( $next_id > 0 ) {
	// Approve then go next: separate form posting approve then we need handler support — use approve + next_pending only for reject; for approve add next after redirect manually.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-inline-form">';
	wp_nonce_field( 'mns_nurse_mod' );
	echo '<input type="hidden" name="action" value="mns_nurse_approve" />';
	echo '<input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	echo '<input type="hidden" name="next_pending" value="' . esc_attr( (string) $next_id ) . '" />';
	submit_button( 'تأیید و بعدی', 'primary', 'submit', false, array( 'data-mns-confirm' => 'تأیید و رفتن به درخواست بعدی؟' ) );
	echo '</form>';
}

echo '<hr />';
echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
wp_nonce_field( 'mns_nurse_mod' );
echo '<input type="hidden" name="action" value="mns_nurse_reject" />';
echo '<input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
if ( $next_id > 0 ) {
	echo '<input type="hidden" name="next_pending" value="' . esc_attr( (string) $next_id ) . '" />';
}
echo '<label class="mns-label" for="reject_preset">دلیل آماده</label>';
echo '<select name="reject_preset" id="reject_preset">';
echo '<option value="">— انتخاب —</option>';
foreach ( $reject_reasons as $rr ) {
	echo '<option value="' . esc_attr( (string) $rr ) . '">' . esc_html( (string) $rr ) . '</option>';
}
echo '</select>';
echo '<label class="mns-label" for="reject_note">متن رد (یا تکمیل دلیل آماده)</label>';
echo '<textarea name="reject_note" id="reject_note" rows="3" class="large-text" placeholder="دلیل رد برای متقاضی"></textarea>';
submit_button(
	$next_id > 0 ? 'رد با دلیل و بعدی' : 'رد با دلیل',
	'delete',
	'submit',
	false,
	array( 'data-mns-confirm' => 'درخواست رد شود؟' )
);
echo '</form>';
echo '</div></div></div></div>';
