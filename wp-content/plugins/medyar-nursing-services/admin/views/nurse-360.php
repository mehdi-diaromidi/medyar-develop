<?php
/**
 * Nurse 360 profile (T-I.2). Expects $user_id (int) and $row (array).
 *
 * @var int                  $user_id
 * @var array<string,mixed>  $row
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$user = get_userdata( $user_id );
$meta = array();
if ( ! empty( $row['meta'] ) ) {
	$decoded = json_decode( (string) $row['meta'], true );
	$meta    = is_array( $decoded ) ? $decoded : array();
}
$files   = isset( $meta['files'] ) && is_array( $meta['files'] ) ? $meta['files'] : array();
$status  = (string) ( $row['status'] ?? '' );
$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$allowed = array( 'overview', 'coverage', 'performance', 'earnings', 'orders', 'notes', 'review' );
if ( ! in_array( $tab, $allowed, true ) ) {
	$tab = 'overview';
}
if ( 'pending' === $status && ! isset( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tab = 'review';
}

$phone = '';
if ( class_exists( '\DrPlus\Utils\User', false ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
	$phone = (string) \DrPlus\Utils\User::get_phone( $user_id );
}
if ( '' === $phone ) {
	foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $mk ) {
		$v = (string) get_user_meta( $user_id, $mk, true );
		if ( '' !== $v ) {
			$phone = $v;
			break;
		}
	}
}

$title = $user ? (string) $user->display_name : ( 'پرستار #' . $user_id );
$title = MNS_Admin_Ui::nurse_display_name( $user_id, $title );

MNS_Admin_Ui::header(
	$title,
	array( array( 'label' => 'بازگشت به فهرست', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES ) ) )
);

$reject_reasons = class_exists( 'MNS_Settings', true ) ? MNS_Settings::get( 'nurse_reject_reasons' ) : array();
if ( ! is_array( $reject_reasons ) ) {
	$reject_reasons = array();
}

// Sticky action bar.
echo '<div class="mns-nurse-actions mns-nurse-actions--sticky">';
echo MNS_Admin_Ui::status_badge( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
if ( ! empty( $row['accepting'] ) && 'approved' === $status ) {
	echo ' ' . MNS_Admin_Ui::flag_chip( 'پذیرش روشن', 'ok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
} elseif ( 'approved' === $status ) {
	echo ' ' . MNS_Admin_Ui::flag_chip( 'پذیرش خاموش', 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
echo '<span class="mns-nurse-actions__btns">';
if ( 'pending' === $status ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-inline-form">';
	wp_nonce_field( 'mns_nurse_mod' );
	echo '<input type="hidden" name="action" value="mns_nurse_approve" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	submit_button( 'تأیید', 'primary small', 'submit', false, array( 'data-mns-confirm' => 'عضویت تأیید شود؟' ) );
	echo '</form>';
}
if ( 'approved' === $status ) {
	echo '<a class="button button-small" href="#mns-suspend-box">تعلیق</a> ';
	echo '<a class="button button-small" href="#mns-accepting-box">خاموش پذیرش</a> ';
}
if ( 'suspended' === $status ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-inline-form">';
	wp_nonce_field( 'mns_nurse_mod' );
	echo '<input type="hidden" name="action" value="mns_nurse_reinstate" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	submit_button( 'بازگردانی', 'primary small', 'submit', false );
	echo '</form>';
}
if ( function_exists( 'is_plugin_active' ) ) {
	// login-as-user optional.
	$lau = 'login-as-user/login-as-user.php';
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( is_plugin_active( $lau ) || class_exists( 'Login_As_User', false ) ) {
		$url = wp_nonce_url( admin_url( 'user-edit.php?user_id=' . $user_id . '&action=login_as_user' ), 'login_as_user_' . $user_id );
		echo ' <a class="button button-small" href="' . esc_url( $url ) . '">ورود به‌جای کاربر</a>';
	}
}
echo '</span></div>';

$tabs = array(
	'overview'     => 'نمای کلی',
	'coverage'     => 'پوشش',
	'performance'  => 'عملکرد',
	'earnings'     => 'درآمد',
	'orders'       => 'سفارش‌ها',
	'notes'        => 'یادداشت‌ها',
);
if ( 'pending' === $status ) {
	$tabs = array( 'review' => 'بررسی درخواست' ) + $tabs;
}
echo '<nav class="nav-tab-wrapper wp-clearfix mns-tabs">';
foreach ( $tabs as $slug => $lab ) {
	$url = MNS_Admin_Ui::url(
		MNS_Admin_Menu::SLUG_NURSES,
		array(
			'mns_nurse' => $user_id,
			'tab'       => $slug,
		)
	);
	printf(
		'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
		esc_url( $url ),
		$slug === $tab ? ' nav-tab-active' : '',
		$slug === $tab ? ' aria-current="page"' : '',
		esc_html( $lab )
	);
}
echo '</nav>';

$file_labels = array(
	'national_card'  => 'کارت ملی',
	'license'        => 'پروانه / نظام',
	'license_card'   => 'پروانه / نظام',
	'military_card'  => 'کارت پایان خدمت',
	'photo'          => 'عکس پرسنلی',
	'profile_photo'  => 'عکس پرسنلی',
	'cv'             => 'رزومه',
);

if ( 'overview' === $tab ) {
	$nid = (string) ( $row['national_id'] ?? '' );
	$nid_ok = MNS_Admin_Ui::national_id_valid( $nid );
	$qual = (string) ( $row['qualification'] ?? '' );

	$contract_lab = '—';
	$cid = (int) ( $row['contract_version_id'] ?? 0 );
	if ( $cid > 0 ) {
		global $wpdb;
		$ct = MNS_DB::table( 'contract_versions' );
		$cv = $wpdb->get_row( $wpdb->prepare( "SELECT version, title FROM {$ct} WHERE id = %d", $cid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $cv ) ) {
			$contract_lab = 'نسخه ' . MNS_Admin_Ui::fa_n( (int) ( $cv['version'] ?? 0 ) ) . ' — ' . (string) ( $cv['title'] ?? '' );
		}
	}

	echo '<div class="mns-grid">';
	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>ثبت‌نام</h2></div><div class="inside">';
	echo '<table class="mns-details widefat striped">';
	echo '<tr><th>نام</th><td>' . esc_html( $title ) . '</td></tr>';
	echo '<tr><th>موبایل</th><td dir="ltr">' . esc_html( $phone ? MNS_Admin_Ui::phone( $phone ) : '—' ) . '</td></tr>';
	echo '<tr><th>ایمیل</th><td dir="ltr">' . esc_html( $user ? (string) $user->user_email : '—' ) . '</td></tr>';
	echo '<tr><th>جنسیت</th><td>' . esc_html( MNS_Admin_Ui::gender_label( (string) ( $row['gender'] ?? '' ) ) ) . '</td></tr>';
	echo '<tr><th>کد ملی</th><td dir="ltr">' . esc_html( MNS_Admin_Ui::phone( $nid ) ) . ' ';
	echo $nid_ok ? MNS_Admin_Ui::flag_chip( 'کد ملی معتبر ✓', 'ok' ) : MNS_Admin_Ui::flag_chip( 'کد ملی نامعتبر ✗', 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '</td></tr>';
	echo '<tr><th>شماره نظام</th><td dir="ltr">' . esc_html( (string) ( $row['license_no'] ?? '' ) ) . '</td></tr>';
	echo '<tr><th>مدرک</th><td>' . esc_html( MNS_Admin_Ui::qualification_label( $qual ) ) . '</td></tr>';
	echo '<tr><th>سابقه</th><td>' . esc_html( MNS_Admin_Ui::experience_label( $row['experience'] ?? '' ) ) . '</td></tr>';
	echo '<tr><th>محل کار</th><td>' . esc_html( (string) ( $row['workplace'] ?? '' ) ) . '</td></tr>';
	echo '<tr><th>درباره</th><td>' . esc_html( (string) ( $row['about'] ?? '' ) ) . '</td></tr>';
	echo '<tr><th>قرارداد</th><td>' . esc_html( $contract_lab );
	if ( ! empty( $row['contract_accepted_at'] ) ) {
		echo '<div class="mns-muted">پذیرش: ' . esc_html( MNS_Admin_Ui::jdate( (string) $row['contract_accepted_at'], true ) ) . '</div>';
	}
	echo '</td></tr>';
	echo '<tr><th>درخواست</th><td>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $row['applied_at'] ?? '' ), true ) ) . '</td></tr>';
	if ( ! empty( $row['reject_note'] ) ) {
		echo '<tr><th>دلیل رد</th><td>' . esc_html( (string) $row['reject_note'] ) . '</td></tr>';
	}
	echo '</table></div></div>';

	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>عکس و مدارک</h2></div><div class="inside">';
	$pfid = (int) ( $row['profile_photo_file_id'] ?? 0 );
	if ( $pfid > 0 ) {
		$purl = rest_url( MNS_REST::NS . '/files/' . $pfid );
		echo '<div class="mns-photo-preview"><img src="' . esc_url( $purl ) . '" alt="" /></div>';
		echo '<p>';
		echo ! empty( $row['photo_approved'] ) ? MNS_Admin_Ui::flag_chip( 'عکس تأییدشده', 'ok' ) : MNS_Admin_Ui::flag_chip( 'عکس تأیید نشده', 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</p>';
		if ( empty( $row['photo_approved'] ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-inline-form">';
			wp_nonce_field( 'mns_nurse_mod' );
			echo '<input type="hidden" name="action" value="mns_nurse_photo_approve" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
			submit_button( 'تأیید عکس', 'secondary small', 'submit', false );
			echo '</form> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-inline-form">';
			wp_nonce_field( 'mns_nurse_mod' );
			echo '<input type="hidden" name="action" value="mns_nurse_photo_approve" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" /><input type="hidden" name="photo_reject" value="1" />';
			submit_button( 'رد عکس', 'delete small', 'submit', false );
			echo '</form>';
		}
	} else {
		MNS_Admin_Ui::empty_state( 'عکس پروفایل ندارد.', 'dashicons-format-image' );
	}
	echo '<h3 class="mns-subhead">مدارک</h3>';
	if ( ! $files ) {
		MNS_Admin_Ui::empty_state( 'مدرکی پیوست نشده.', 'dashicons-media-document' );
	} else {
		echo '<ul class="mns-doc-list mns-doc-list--preview">';
		foreach ( $files as $kind => $fid ) {
			$fid = (int) $fid;
			$url = $fid > 0 ? rest_url( MNS_REST::NS . '/files/' . $fid ) : '';
			$lab = $file_labels[ (string) $kind ] ?? (string) $kind;
			echo '<li><strong>' . esc_html( $lab ) . '</strong> ';
			if ( $url ) {
				echo '<a class="button button-small" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">مشاهده / PDF</a>';
				echo '<div class="mns-doc-inline"><img src="' . esc_url( $url ) . '" alt="" loading="lazy" onerror="this.style.display=\'none\'" /></div>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}
	echo '</div></div>';

	$audit = MNS_Admin_Stats::nurse_audit( $user_id );
	echo '<div class="postbox mns-box mns-box--full"><div class="postbox-header"><h2>تاریخچه وضعیت</h2></div><div class="inside">';
	if ( ! $audit ) {
		MNS_Admin_Ui::empty_state( 'هنوز رخدادی ثبت نشده.', 'dashicons-backup' );
	} else {
		echo '<ol class="mns-timeline">';
		foreach ( $audit as $a ) {
			$actor = MNS_Admin_Ui::user_name( (int) ( $a['actor_user_id'] ?? 0 ) );
			$act   = (string) ( $a['action'] ?? '' );
			echo '<li><strong>' . esc_html( $act ) . '</strong> · ' . esc_html( $actor );
			echo '<div class="mns-muted">' . esc_html( MNS_Admin_Ui::jdate( (string) ( $a['created_at'] ?? '' ), true ) ) . ' — ' . esc_html( MNS_Admin_Ui::rel( (string) ( $a['created_at'] ?? '' ) ) ) . '</div>';
			echo '</li>';
		}
		echo '</ol>';
	}
	echo '</div></div></div>';

	if ( 'approved' === $status ) {
		echo '<div id="mns-suspend-box" class="postbox mns-box"><div class="postbox-header"><h2>تعلیق</h2></div><div class="inside">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mns_nurse_mod' );
		echo '<input type="hidden" name="action" value="mns_nurse_suspend" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
		echo '<label class="mns-label" for="suspend_reason">دلیل (اجباری)</label>';
		echo '<textarea name="suspend_reason" id="suspend_reason" required rows="2" class="large-text"></textarea>';
		submit_button( 'تعلیق', 'delete', 'submit', false, array( 'data-mns-confirm' => 'پرستار تعلیق شود؟' ) );
		echo '</form></div></div>';

		echo '<div id="mns-accepting-box" class="postbox mns-box"><div class="postbox-header"><h2>خاموش‌کردن پذیرش</h2></div><div class="inside">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mns_nurse_mod' );
		echo '<input type="hidden" name="action" value="mns_nurse_accepting_off" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
		echo '<label class="mns-label" for="accepting_reason">دلیل (اجباری)</label>';
		echo '<textarea name="accepting_reason" id="accepting_reason" required rows="2" class="large-text"></textarea>';
		submit_button( 'خاموش‌کردن پذیرش', 'secondary', 'submit', false, array( 'data-mns-confirm' => 'پذیرش خاموش شود؟' ) );
		echo '</form></div></div>';
	}
}

if ( 'review' === $tab ) {
	require MNS_PLUGIN_DIR . 'admin/views/nurse-review.php';
}

if ( 'coverage' === $tab ) {
	$bundle = class_exists( 'MNS_Nurse_Schedule', true ) ? MNS_Nurse_Schedule::availability_bundle( $user_id ) : array();
	$regions = isset( $bundle['regions'] ) && is_array( $bundle['regions'] ) ? $bundle['regions'] : MNS_Nurse_Regions::list_for( $user_id );
	$slots   = isset( $bundle['slots'] ) && is_array( $bundle['slots'] ) ? $bundle['slots'] : array();
	$days    = isset( $bundle['days'] ) && is_array( $bundle['days'] ) ? $bundle['days'] : array();
	$days14  = array_slice(
		array_values(
			array_filter(
				$days,
				static function ( $d ) {
					return empty( $d['past'] );
				}
			)
		),
		0,
		14
	);

	echo '<div class="mns-grid">';
	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>مناطق (فقط‌خواندنی)</h2></div><div class="inside">';
	if ( empty( $regions ) ) {
		MNS_Admin_Ui::empty_state( 'منطقه‌ای ثبت نشده.', 'dashicons-location-alt' );
	} else {
		foreach ( $regions as $reg ) {
			$prov = (string) ( $reg['prov'] ?? $reg['province_code'] ?? '' );
			$city = (int) ( $reg['city_id'] ?? 0 );
			$label = (string) ( $reg['city'] ?? '' );
			if ( '' === $label ) {
				$label = MNS_Admin_Ui::area_label( $prov, $city, 0 );
			}
			$dists = isset( $reg['districts'] ) && is_array( $reg['districts'] ) ? $reg['districts'] : array();
			echo '<div class="mns-region-group"><strong>' . esc_html( $label ) . '</strong> ';
			if ( empty( $dists ) ) {
				echo '<span class="mns-chip">همه مناطق</span> ';
			} else {
				foreach ( $dists as $dno ) {
					echo '<span class="mns-chip">' . esc_html( MNS_Admin_Ui::area_label( $prov, $city, (int) $dno ) ) . '</span> ';
				}
			}
			echo '</div>';
		}
	}
	echo '<p class="description">ادمین مناطق را ویرایش نمی‌کند؛ پرستار خودش مدیریت می‌کند.</p>';
	echo '</div></div>';

	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>پذیرش</h2></div><div class="inside">';
	echo ! empty( $row['accepting'] ) ? MNS_Admin_Ui::flag_chip( 'روشن', 'ok' ) : MNS_Admin_Ui::flag_chip( 'خاموش', 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '</div></div>';

	echo '<div class="postbox mns-box mns-box--full"><div class="postbox-header"><h2>برنامه ۱۴ روز آینده (فقط‌خواندنی)</h2></div><div class="inside">';
	if ( empty( $days14 ) || empty( $slots ) ) {
		MNS_Admin_Ui::empty_state( 'برنامه‌ای برای نمایش نیست.', 'dashicons-calendar-alt' );
	} else {
		echo '<div class="mns-sched-scroll"><table class="widefat striped mns-sched-grid"><thead><tr><th>روز</th>';
		foreach ( $slots as $sl ) {
			if ( ! empty( $sl['closed'] ) ) {
				continue;
			}
			echo '<th>' . esc_html( MNS_Admin_Ui::slot_label( (string) ( $sl['id'] ?? '' ) ) ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $days14 as $day ) {
			$on = isset( $day['on'] ) && is_array( $day['on'] ) ? $day['on'] : array();
			$ords = isset( $day['orders'] ) && is_array( $day['orders'] ) ? $day['orders'] : array();
			echo '<tr><th scope="row">' . esc_html( MNS_Admin_Ui::service_day( (string) ( $day['iso'] ?? '' ) ) ) . '</th>';
			foreach ( $slots as $sl ) {
				if ( ! empty( $sl['closed'] ) ) {
					continue;
				}
				$sid = (string) ( $sl['id'] ?? '' );
				$cls = 'mns-cell-off';
				$lab = 'خاموش';
				if ( in_array( $sid, $ords, true ) ) {
					$cls = 'mns-cell-order';
					$lab = 'سفارش';
				} elseif ( in_array( $sid, $on, true ) ) {
					$cls = 'mns-cell-on';
					$lab = 'روشن';
				}
				echo '<td class="' . esc_attr( $cls ) . '"><span class="screen-reader-text">' . esc_html( $lab ) . '</span></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="mns-muted"><span class="mns-cell-on mns-legend"></span> روشن · <span class="mns-cell-order mns-legend"></span> دارای سفارش · <span class="mns-cell-off mns-legend"></span> خاموش</p>';
	}
	echo '</div></div>';

	// Services checklist.
	global $wpdb;
	$mine = $wpdb->get_col( $wpdb->prepare( 'SELECT service_id FROM ' . MNS_DB::table( 'nurse_services' ) . ' WHERE nurse_id = %d', $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$mine = array_map( 'intval', is_array( $mine ) ? $mine : array() );
	$cats = class_exists( 'MNS_Services', true ) ? MNS_Services::categories() : array();

	echo '<div class="postbox mns-box mns-box--full"><div class="postbox-header"><h2>خدمات مجاز</h2></div><div class="inside">';
	echo '<p class="description">خالی = همهٔ خدمات مگر نیازمند صلاحیت صریح. ادمین فقط این فهرست را ویرایش می‌کند.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mns_nurse_mod' );
	echo '<input type="hidden" name="action" value="mns_nurse_services" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	echo '<p><label>جستجو <input type="search" data-mns-svc-filter placeholder="نام خدمت…" class="regular-text" /></label></p>';
	foreach ( $cats as $cat ) {
		$services = isset( $cat['services'] ) && is_array( $cat['services'] ) ? $cat['services'] : array();
		if ( empty( $services ) ) {
			continue;
		}
		$cat_slug = (string) ( $cat['slug'] ?? 'other' );
		echo '<details class="mns-svc-cat" open><summary><strong>' . esc_html( (string) ( $cat['label'] ?? $cat_slug ) ) . '</strong>';
		echo ' <button type="button" class="button-link" data-mns-cat-all="' . esc_attr( $cat_slug ) . '">انتخاب همهٔ دسته</button></summary>';
		echo '<div class="mns-checkgrid" data-mns-cat="' . esc_attr( $cat_slug ) . '">';
		foreach ( $services as $svc ) {
			$sid = (int) ( $svc['id'] ?? 0 );
			$name = (string) ( $svc['name'] ?? '' );
			$need = ! empty( $svc['needs_explicit_nurse'] );
			echo '<label data-mns-svc-name="' . esc_attr( mb_strtolower( $name ) ) . '">';
			echo '<input type="checkbox" name="service_ids[]" value="' . esc_attr( (string) $sid ) . '" ' . checked( in_array( $sid, $mine, true ), true, false ) . ' />';
			echo '<span>' . esc_html( $name );
			if ( $need ) {
				echo ' ' . MNS_Admin_Ui::flag_chip( 'نیازمند صلاحیت صریح', 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</span></label>';
		}
		echo '</div></details>';
	}
	submit_button( 'ذخیره خدمات مجاز', 'primary' );
	echo '</form></div></div></div>';
}

if ( 'performance' === $tab ) {
	$perf = MNS_Admin_Stats::nurse_performance( $user_id );
	echo '<div class="mns-summary">';
	echo '<div class="mns-summary__item"><span class="mns-muted">تکمیل (۹۰ روز)</span><strong>' . esc_html( MNS_Admin_Ui::fa_n( (int) $perf['completed'] ) ) . '</strong></div>';
	echo '<div class="mns-summary__item"><span class="mns-muted">نرخ تکمیل</span><strong>' . esc_html( null === $perf['completion_rate'] ? '—' : MNS_Admin_Ui::fa_n( (int) $perf['completion_rate'] ) . '٪' ) . '</strong></div>';
	echo '<div class="mns-summary__item"><span class="mns-muted">نرخ لغو (سهم پرستار)</span><strong>' . esc_html( null === $perf['cancel_rate'] ? '—' : MNS_Admin_Ui::fa_n( (int) $perf['cancel_rate'] ) . '٪' ) . '</strong></div>';
	echo '<div class="mns-summary__item"><span class="mns-muted">امتیاز</span><strong>' . esc_html( null === $perf['rating'] ? '—' : MNS_Admin_Ui::fa_n( number_format( (float) $perf['rating'], 1 ) ) ) . '</strong></div>';
	echo '</div>';
	echo '<div class="mns-grid">';
	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>به تفکیک وضعیت</h2></div><div class="inside"><table class="widefat striped">';
	foreach ( (array) $perf['by_status'] as $st => $c ) {
		echo '<tr><th>' . esc_html( MNS_Admin_Ui::status_label( (string) $st ) ) . '</th><td>' . esc_html( MNS_Admin_Ui::fa_n( (int) $c ) ) . '</td></tr>';
	}
	if ( empty( $perf['by_status'] ) ) {
		echo '<tr><td colspan="2">سفارشی در ۹۰ روز نیست.</td></tr>';
	}
	echo '</table>';
	echo '<p>میانگین مدت خدمت: <strong>' . esc_html( null === $perf['avg_duration_min'] ? '—' : MNS_Admin_Ui::fa_n( (int) $perf['avg_duration_min'] ) . ' دقیقه' ) . '</strong></p>';
	echo '<p>تأخیر در شروع: <strong>' . esc_html( MNS_Admin_Ui::fa_n( (int) $perf['late_starts'] ) ) . '</strong></p>';
	echo '<p class="description mns-muted">خدمت‌هایی که بیش از ۳۰ دقیقه بعد از شروع بازهٔ زمانی آغاز شدند (۹۰ روز).</p>';
	echo '</div></div>';
	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>امتیازها</h2></div><div class="inside">';
	$axes = array( 'science' => 'علمی', 'ethics' => 'اخلاق', 'order' => 'نظم' );
	echo '<table class="widefat striped">';
	foreach ( $axes as $k => $lab ) {
		$v = $perf['rating_axes'][ $k ] ?? null;
		echo '<tr><th>' . esc_html( $lab ) . '</th><td>' . esc_html( null === $v ? '—' : MNS_Admin_Ui::fa_n( number_format( (float) $v, 1 ) ) ) . '</td></tr>';
	}
	echo '</table>';
	echo '<p class="mns-muted">تعداد نظر: ' . esc_html( MNS_Admin_Ui::fa_n( (int) $perf['rating_count'] ) ) . '</p>';
	echo '</div></div>';
	echo '<div class="postbox mns-box mns-box--full"><div class="postbox-header"><h2>۱۲ هفته خدمت</h2></div><div class="inside">';
	echo MNS_Admin_Stats::nurse_weeks_svg( $perf['weeks12'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '</div></div></div>';
}

if ( 'earnings' === $tab ) {
	$dash = class_exists( 'MNS_Nurse_Dashboard', true ) ? MNS_Nurse_Dashboard::build( $user_id ) : array();
	$wallet = isset( $dash['wallet'] ) && is_array( $dash['wallet'] ) ? $dash['wallet'] : null;
	global $wpdb;
	$it = MNS_DB::table( 'invoices' );
	$paid = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT COUNT(*) AS n, COALESCE(SUM(nurse_share),0) AS amount FROM {$it} WHERE nurse_user_id = %d AND status = 'paid'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$user_id
		),
		ARRAY_A
	);
	$unpaid = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT COUNT(*) AS n, COALESCE(SUM(nurse_share),0) AS amount FROM {$it} WHERE nurse_user_id = %d AND status = 'unpaid'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$user_id
		),
		ARRAY_A
	);
	$recent = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, status, nurse_share, issued_at, paid_at FROM {$it} WHERE nurse_user_id = %d ORDER BY id DESC LIMIT 15", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$user_id
		),
		ARRAY_A
	);
	echo '<div class="mns-summary">';
	echo '<div class="mns-summary__item"><span class="mns-muted">پرداخت‌شده</span><strong>' . esc_html( MNS_Admin_Ui::money( (int) ( $paid['amount'] ?? 0 ) ) ) . '</strong><div class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $paid['n'] ?? 0 ) ) ) . ' فاکتور</div></div>';
	echo '<div class="mns-summary__item"><span class="mns-muted">در انتظار</span><strong>' . esc_html( MNS_Admin_Ui::money( (int) ( $unpaid['amount'] ?? 0 ) ) ) . '</strong><div class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $unpaid['n'] ?? 0 ) ) ) . ' فاکتور</div></div>';
	if ( is_array( $wallet ) ) {
		$avail = $wallet['available'] ?? null;
		echo '<div class="mns-summary__item"><span class="mns-muted">کیف پول</span><strong>' . esc_html( null === $avail ? '—' : MNS_Admin_Ui::money( (int) $avail ) ) . '</strong></div>';
	}
	echo '</div>';
	if ( class_exists( 'Wallet_Manager', false ) ) {
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=mtw-wallet&user_id=' . $user_id ) ) . '">مدیریت کیف‌پول / برداشت‌ها</a></p>';
	}
	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>آخرین فاکتورها</h2></div><div class="inside">';
	if ( empty( $recent ) ) {
		MNS_Admin_Ui::empty_state( 'فاکتوری نیست.', 'dashicons-money-alt' );
	} else {
		echo '<table class="widefat striped"><thead><tr><th>شناسه</th><th>وضعیت</th><th>سهم</th><th>صدور</th><th>پرداخت</th></tr></thead><tbody>';
		foreach ( $recent as $inv ) {
			echo '<tr>';
			echo '<td dir="ltr">#' . esc_html( (string) (int) ( $inv['id'] ?? 0 ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $inv['status'] ?? '' ) ) . '</td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::money( (int) ( $inv['nurse_share'] ?? 0 ) ) ) . '</td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $inv['issued_at'] ?? '' ), true ) ) . '</td>';
			echo '<td>' . esc_html( ! empty( $inv['paid_at'] ) ? MNS_Admin_Ui::jdate( (string) $inv['paid_at'], true ) : '—' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div></div>';
}

if ( 'orders' === $tab ) {
	$ostatus = isset( $_GET['ostatus'] ) ? sanitize_key( wp_unslash( (string) $_GET['ostatus'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	global $wpdb;
	$ot = MNS_DB::table( 'orders' );
	$sql = "SELECT * FROM {$ot} WHERE nurse_user_id = %d";
	$params = array( $user_id );
	if ( $ostatus ) {
		$sql .= ' AND status = %s';
		$params[] = $ostatus;
	}
	$sql .= ' ORDER BY service_date DESC, id DESC LIMIT 50';
	$orows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$orows = MNS_Admin_Stats::hydrate_orders( is_array( $orows ) ? $orows : array() );
	echo '<form method="get" class="mns-filters">';
	echo '<input type="hidden" name="page" value="mns-nurses" />';
	echo '<input type="hidden" name="mns_nurse" value="' . esc_attr( (string) $user_id ) . '" />';
	echo '<input type="hidden" name="tab" value="orders" />';
	MNS_Admin_Ui::keyed_select( 'ostatus', MNS_Admin_Ui::status_options( true ), $ostatus, 'mns-autosubmit' );
	submit_button( 'فیلتر', '', 'filter_action', false );
	echo '</form>';
	echo '<table class="widefat striped"><thead><tr><th>کد</th><th>خدمت</th><th>زمان</th><th>وضعیت</th><th>چک‌لیست</th></tr></thead><tbody>';
	if ( empty( $orows ) ) {
		echo '<tr><td colspan="5">سفارشی یافت نشد.</td></tr>';
	}
	foreach ( $orows as $o ) {
		$url = MNS_Admin_Ui::url(
			MNS_Admin_Menu::SLUG_MONITOR,
			array(
				'action' => 'view',
				'id'     => (int) ( $o['id'] ?? 0 ),
			)
		);
		$st_raw = json_decode( (string) ( $o['steps'] ?? '' ), true );
		$cl_st  = is_array( $st_raw['checklist'] ?? null ) ? (string) ( $st_raw['checklist']['state'] ?? '' ) : '';
		$cl_lab = '' === $cl_st ? '—' : MNS_Admin_Ui::label( 'step_state', $cl_st );
		echo '<tr>';
		echo '<td><a href="' . esc_url( $url ) . '" dir="ltr">' . esc_html( (string) ( $o['code'] ?? '' ) ) . '</a></td>';
		echo '<td>' . esc_html( (string) ( $o['service_name'] ?? '' ) ) . '</td>';
		echo '<td>' . esc_html( MNS_Admin_Ui::service_day( (string) ( $o['service_date'] ?? '' ) ) . ' · ' . MNS_Admin_Ui::slot_label( (string) ( $o['slot_id'] ?? '' ) ) ) . '</td>';
		echo '<td>' . MNS_Admin_Ui::status_badge( (string) ( $o['status'] ?? '' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td><a href="' . esc_url( $url ) . '#اجرای-خدمت">' . esc_html( $cl_lab ) . '</a></td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
}

if ( 'notes' === $tab ) {
	$notes = class_exists( 'MNS_Notes', true ) ? MNS_Notes::list( 'nurse', $user_id, 50 ) : array();
	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>یادداشت جدید</h2></div><div class="inside">';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mns_nurse_mod' );
	echo '<input type="hidden" name="action" value="mns_nurse_note" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	echo '<textarea name="note" required rows="3" class="large-text" placeholder="یادداشت داخلی…"></textarea>';
	submit_button( 'افزودن یادداشت', 'primary' );
	echo '</form></div></div>';
	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>تایم‌لاین</h2></div><div class="inside">';
	if ( empty( $notes ) ) {
		MNS_Admin_Ui::empty_state( 'یادداشتی نیست.', 'dashicons-edit' );
	} else {
		echo '<ol class="mns-timeline">';
		foreach ( $notes as $n ) {
			echo '<li>' . esc_html( (string) ( $n['note'] ?? '' ) );
			echo '<div class="mns-muted">' . esc_html( MNS_Admin_Ui::user_name( (int) ( $n['user_id'] ?? 0 ) ) ) . ' · ' . esc_html( MNS_Admin_Ui::jdate( (string) ( $n['created_at'] ?? '' ), true ) ) . '</div>';
			echo '</li>';
		}
		echo '</ol>';
	}
	echo '</div></div>';
}

MNS_Admin_Ui::footer();
