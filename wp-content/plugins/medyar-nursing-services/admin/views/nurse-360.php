<?php
/**
 * Nurse 360 profile (T-I.2). Expects $user_id (int) and $row (array).
 *
 * Layout follows the affiliate plugin's admin screens: title + title actions, one identity bar, tabs,
 * then "referral edit" columns (main content + side boxes), striped list tables with status views,
 * and a timeline for history and notes. Styles: assets/css/admin.css (.mns-n360).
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

/** URL of one tab of this profile. */
$tab_url = static function ( string $slug, array $extra = array() ) use ( $user_id ): string {
	return MNS_Admin_Ui::url(
		MNS_Admin_Menu::SLUG_NURSES,
		array_merge(
			array(
				'mns_nurse' => $user_id,
				'tab'       => $slug,
			),
			$extra
		)
	);
};

$gender     = (string) ( $row['gender'] ?? '' );
$avatar_fid = MNS_Nurse_Avatar::live_file_id( $user_id ); // the photo patients see
$avatar_url = $avatar_fid > 0 ? MNS_Admin_Ui::file_url( $avatar_fid ) : '';
if ( '' === $avatar_url && class_exists( 'MNS_Nurse_Avatar', true ) ) {
	$avatar_url = MNS_Nurse_Avatar::default_url( $gender );
}

$actions = array( array( 'label' => 'بازگشت به فهرست', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES ) ) );
if ( ! function_exists( 'is_plugin_active' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
if ( is_plugin_active( 'login-as-user/login-as-user.php' ) || class_exists( 'Login_As_User', false ) ) {
	$actions[] = array(
		'label' => 'ورود به‌جای کاربر',
		'url'   => html_entity_decode( wp_nonce_url( admin_url( 'user-edit.php?user_id=' . $user_id . '&action=login_as_user' ), 'login_as_user_' . $user_id ) ),
	);
}

MNS_Admin_Ui::header( $title, $actions );

$reject_reasons = class_exists( 'MNS_Settings', true ) ? MNS_Settings::get( 'nurse_reject_reasons' ) : array();
if ( ! is_array( $reject_reasons ) ) {
	$reject_reasons = array();
}

echo '<div class="mns-n360">';

/* ---------------------------------------------------------------- identity bar (all tabs) */
$applied = (string) ( $row['applied_at'] ?? '' );
echo '<div class="mns-n360-id">';
echo '<div class="mns-n360-id__who">';
if ( $avatar_url ) {
	echo '<img class="mns-n360-id__avatar" src="' . esc_url( $avatar_url ) . '" alt="" width="48" height="48" />';
}
echo '<dl class="mns-n360-id__facts">';
echo '<div><dt>وضعیت</dt><dd>' . MNS_Admin_Ui::status_badge( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
if ( 'approved' === $status ) {
	echo ' ' . MNS_Admin_Ui::flag_chip( ! empty( $row['accepting'] ) ? 'پذیرش روشن' : 'پذیرش خاموش', ! empty( $row['accepting'] ) ? 'ok' : 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
echo '</dd></div>';
echo '<div><dt>موبایل</dt><dd>';
if ( '' !== $phone ) {
	echo '<a dir="ltr" href="tel:' . esc_attr( preg_replace( '/\D+/', '', $phone ) ?: $phone ) . '">' . esc_html( MNS_Admin_Ui::phone( $phone ) ) . '</a>';
} else {
	echo '<span class="mns-muted">—</span>';
}
echo '</dd></div>';
echo '<div><dt>تاریخ درخواست</dt><dd>' . esc_html( '' !== $applied ? MNS_Admin_Ui::jdate( $applied, true ) : '—' );
if ( '' !== $applied ) {
	echo ' <span class="mns-muted">' . esc_html( MNS_Admin_Ui::rel( $applied ) ) . '</span>';
}
echo '</dd></div>';
echo '</dl></div>';

echo '<div class="mns-n360-id__actions">';
if ( 'pending' === $status && 'review' !== $tab ) {
	echo '<a class="button button-primary" href="' . esc_url( $tab_url( 'review' ) ) . '">بررسی درخواست</a>';
}
if ( 'approved' === $status ) {
	echo '<a class="button" href="' . esc_url( $tab_url( 'overview' ) . '#mns-accepting-box' ) . '">خاموش‌کردن پذیرش</a>';
	echo '<a class="button mns-btn-danger-outline" href="' . esc_url( $tab_url( 'overview' ) . '#mns-suspend-box' ) . '">تعلیق</a>';
}
if ( 'suspended' === $status ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mns_nurse_mod' );
	echo '<input type="hidden" name="action" value="mns_nurse_reinstate" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	submit_button( 'بازگردانی', 'primary', 'submit', false );
	echo '</form>';
}
echo '</div></div>';

$tabs = array(
	'overview'    => 'نمای کلی',
	'coverage'    => 'پوشش',
	'performance' => 'عملکرد',
	'earnings'    => 'درآمد',
	'orders'      => 'سفارش‌ها',
	'notes'       => 'یادداشت‌ها',
);
if ( 'pending' === $status ) {
	$tabs = array( 'review' => 'بررسی درخواست' ) + $tabs;
}
echo '<nav class="nav-tab-wrapper wp-clearfix mns-tabs" aria-label="منوی فرعی">';
foreach ( $tabs as $slug => $lab ) {
	printf(
		'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
		esc_url( $tab_url( $slug ) ),
		$slug === $tab ? ' nav-tab-active' : '',
		$slug === $tab ? ' aria-current="page"' : '',
		esc_html( $lab )
	);
}
echo '</nav>';
echo '<div class="mns-tab-body">';

$file_labels = array(
	'national_card' => 'کارت ملی',
	'license'       => 'پروانه / نظام',
	'license_card'  => 'پروانه / نظام',
	'military_card' => 'کارت پایان خدمت',
	'photo'         => 'عکس پرسنلی',
	'profile_photo' => 'عکس پرسنلی',
	'cv'            => 'رزومه',
);

/** Postbox open / close, same markup everywhere on this profile. */
$box_open  = static function ( string $heading, string $id = '', string $link_label = '', string $link_url = '' ): void {
	echo '<div class="postbox mns-box"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><div class="postbox-header"><h2>' . esc_html( $heading ) . '</h2>';
	if ( '' !== $link_url ) {
		echo '<a class="mns-box__link" href="' . esc_url( $link_url ) . '">' . esc_html( $link_label ) . '</a>';
	}
	echo '</div><div class="inside">';
};
$box_close = static function (): void {
	echo '</div></div>';
};
/** One label/value row of a details table; $value_html must already be escaped. */
$detail = static function ( string $label, string $value_html ): void {
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . ( '' !== trim( $value_html ) ? $value_html : '<span class="mns-muted">—</span>' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
};

/* ================================================================= overview */
if ( 'overview' === $tab ) {
	$nid    = (string) ( $row['national_id'] ?? '' );
	$nid_ok = MNS_Admin_Ui::national_id_valid( $nid );
	$qual   = (string) ( $row['qualification'] ?? '' );

	$contract_lab = '';
	$cid          = (int) ( $row['contract_version_id'] ?? 0 );
	if ( $cid > 0 ) {
		global $wpdb;
		$ct = MNS_DB::table( 'contract_versions' );
		$cv = $wpdb->get_row( $wpdb->prepare( "SELECT version, title FROM {$ct} WHERE id = %d", $cid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $cv ) ) {
			$contract_lab = 'نسخه ' . MNS_Admin_Ui::fa_n( (int) ( $cv['version'] ?? 0 ) ) . ' — ' . (string) ( $cv['title'] ?? '' );
		}
	}

	echo '<div class="mns-two"><div class="mns-two__main">';

	$box_open( 'اطلاعات حرفه‌ای' );
	echo '<table class="mns-details" role="presentation">';
	$detail( 'جنسیت', esc_html( MNS_Admin_Ui::gender_label( $gender ) ) );
	$detail(
		'کد ملی',
		'' === $nid ? '' : '<bdi dir="ltr">' . esc_html( MNS_Admin_Ui::phone( $nid ) ) . '</bdi> ' . MNS_Admin_Ui::flag_chip( $nid_ok ? 'معتبر' : 'نامعتبر', $nid_ok ? 'ok' : 'danger' )
	);
	$detail( 'شماره نظام', '' === (string) ( $row['license_no'] ?? '' ) ? '' : '<bdi dir="ltr">' . esc_html( (string) $row['license_no'] ) . '</bdi>' );
	$detail( 'مدرک', esc_html( MNS_Admin_Ui::qualification_label( $qual ) ) );
	$detail( 'سابقه', esc_html( MNS_Admin_Ui::experience_label( $row['experience'] ?? '' ) ) );
	$detail( 'محل کار', esc_html( (string) ( $row['workplace'] ?? '' ) ) );
	$detail( 'درباره', nl2br( esc_html( (string) ( $row['about'] ?? '' ) ) ) );
	$detail( 'ایمیل', $user && '' !== (string) $user->user_email ? '<bdi dir="ltr">' . esc_html( (string) $user->user_email ) . '</bdi>' : '' );
	$accepted = ! empty( $row['contract_accepted_at'] )
		? '<br /><span class="mns-muted">پذیرش: ' . esc_html( MNS_Admin_Ui::jdate( (string) $row['contract_accepted_at'], true ) ) . '</span>'
		: '';
	$detail( 'قرارداد', '' === $contract_lab ? $accepted : esc_html( $contract_lab ) . $accepted );
	if ( ! empty( $row['reject_note'] ) ) {
		$detail( 'دلیل رد', esc_html( (string) $row['reject_note'] ) );
	}
	echo '</table>';
	$box_close();

	$audit = MNS_Admin_Stats::nurse_audit( $user_id );
	$box_open( 'تاریخچه وضعیت' );
	echo '<ol class="mns-timeline">';
	foreach ( (array) $audit as $a ) {
		$actor = MNS_Admin_Ui::user_name( (int) ( $a['actor_user_id'] ?? 0 ) );
		$when  = (string) ( $a['created_at'] ?? '' );
		echo '<li><div class="mns-timeline__head"><strong>' . esc_html( $actor ) . '</strong> — ' . esc_html( MNS_Admin_Ui::label( 'audit_action', (string) ( $a['action'] ?? '' ) ) );
		echo ' <span class="mns-muted">' . esc_html( MNS_Admin_Ui::jdate( $when, true ) . ' · ' . MNS_Admin_Ui::rel( $when ) ) . '</span></div></li>';
	}
	if ( '' !== $applied ) {
		echo '<li class="is-start"><div class="mns-timeline__head"><strong>' . esc_html( $title ) . '</strong> درخواست عضویت را ثبت کرد <span class="mns-muted">' . esc_html( MNS_Admin_Ui::jdate( $applied, true ) ) . '</span></div></li>';
	}
	echo '</ol>';
	$box_close();

	echo '</div><div class="mns-two__side">';

	$box_open( 'عکس و مدارک' );
	$pending_fid = MNS_Nurse_Avatar::pending_file_id( $user_id );
	if ( $pending_fid > 0 ) {
		// A new profile photo waits: patients keep seeing the current one until it is approved.
		$cur_url = $avatar_fid > 0 ? MNS_Admin_Ui::file_url( $avatar_fid ) : MNS_Nurse_Avatar::default_url( $gender );
		echo '<div class="mns-n360-photo">';
		echo '<div class="mns-n360-photo__head">' . MNS_Admin_Ui::flag_chip( 'عکس جدید در انتظار تأیید', 'warn' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div class="mns-n360-photo__pair">';
		echo '<figure><img src="' . esc_url( $cur_url ) . '" alt="" width="72" height="72" /><figcaption>عکس فعلی</figcaption></figure>';
		echo '<figure><a href="' . esc_url( MNS_Admin_Ui::file_url( $pending_fid ) ) . '" target="_blank" rel="noopener"><img src="' . esc_url( MNS_Admin_Ui::file_url( $pending_fid ) ) . '" alt="" width="72" height="72" /></a><figcaption>عکس جدید</figcaption></figure>';
		echo '</div><div class="mns-n360-photo__actions">';
		foreach ( array( array( 'تأیید عکس', 'primary small', false ), array( 'رد عکس', 'delete small', true ) ) as $btn ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mns_nurse_mod' );
			echo '<input type="hidden" name="action" value="mns_nurse_photo_approve" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
			if ( $btn[2] ) {
				echo '<input type="hidden" name="photo_reject" value="1" />';
			}
			submit_button( $btn[0], $btn[1], 'submit', false );
			echo '</form>';
		}
		echo '</div></div>';
	}
	if ( ! $files ) {
		MNS_Admin_Ui::empty_state( 'مدرکی پیوست نشده است.', 'dashicons-media-document' );
	} else {
		echo '<ul class="mns-n360-files">';
		foreach ( $files as $kind => $fid ) {
			$fid = (int) $fid;
			$url = $fid > 0 ? MNS_Admin_Ui::file_url( $fid ) : '';
			if ( '' === $url ) {
				continue;
			}
			$frow = class_exists( 'MNS_Files', true ) ? MNS_Files::get( $fid ) : null;
			echo '<li>';
			if ( MNS_Admin_Ui::file_is_image( $frow ) ) {
				echo '<img src="' . esc_url( $url ) . '" alt="" width="40" height="40" loading="lazy" />';
			} else {
				echo '<span class="dashicons dashicons-media-document" aria-hidden="true"></span>';
			}
			echo '<span>' . esc_html( $file_labels[ (string) $kind ] ?? (string) $kind ) . '</span>';
			echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">مشاهده</a></li>';
		}
		echo '</ul>';
	}
	$box_close();

	if ( 'approved' === $status ) {
		$moderation = array(
			array( 'mns-accepting-box', 'خاموش‌کردن پذیرش', 'mns_nurse_accepting_off', 'accepting_reason', 'secondary', 'پذیرش خاموش شود؟', 'سفارش تازه‌ای به پرستار پیشنهاد نمی‌شود.' ),
			array( 'mns-suspend-box', 'تعلیق', 'mns_nurse_suspend', 'suspend_reason', 'delete', 'پرستار تعلیق شود؟', 'دسترسی پرستار به پنل بسته می‌شود.' ),
		);
		foreach ( $moderation as $m ) {
			$box_open( $m[1], $m[0] );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mns_nurse_mod' );
			echo '<input type="hidden" name="action" value="' . esc_attr( $m[2] ) . '" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
			echo '<p><label class="mns-label" for="' . esc_attr( $m[3] ) . '">دلیل (اجباری)</label>';
			echo '<textarea name="' . esc_attr( $m[3] ) . '" id="' . esc_attr( $m[3] ) . '" required rows="2" class="widefat"></textarea>';
			echo '<span class="description">' . esc_html( $m[6] ) . '</span></p>';
			echo '<div class="mns-n360-actions">';
			submit_button( $m[1], $m[4], 'submit', false, array( 'data-mns-confirm' => $m[5] ) );
			echo '</div></form>';
			$box_close();
		}
	}

	if ( class_exists( 'MNS_Admin_Trash', true ) && class_exists( 'MNS_Trash', true ) && MNS_Trash::ready() ) {
		$box_open( 'حذف (زباله‌دان)' );
		echo '<p class="description">پرستار، فایل‌ها و سفارش‌های باز مرتبط به زباله‌دان می‌روند.</p>';
		MNS_Admin_Trash::render_trash_button(
			'nurse',
			(int) $user_id,
			MNS_Admin_Menu::SLUG_NURSES,
			array(),
			'پرستار و موارد مرتبط به زباله‌دان منتقل شوند؟'
		);
		$box_close();
	}

	echo '</div></div>';
}

/* ================================================================= review */
if ( 'review' === $tab ) {
	require MNS_PLUGIN_DIR . 'admin/views/nurse-review.php';
}

/* ================================================================= coverage */
if ( 'coverage' === $tab ) {
	$bundle  = class_exists( 'MNS_Nurse_Schedule', true ) ? MNS_Nurse_Schedule::availability_bundle( $user_id ) : array();
	$regions = isset( $bundle['regions'] ) && is_array( $bundle['regions'] ) ? $bundle['regions'] : MNS_Nurse_Regions::list_for( $user_id );
	$slots   = isset( $bundle['slots'] ) && is_array( $bundle['slots'] ) ? $bundle['slots'] : array();
	$slots   = array_values(
		array_filter(
			$slots,
			static function ( $s ) {
				return empty( $s['closed'] );
			}
		)
	);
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

	$box_open( 'مناطق' );
	echo '<p class="description mns-n360-lead">پرستار مناطق را خودش مدیریت می‌کند؛ اینجا فقط نمایش داده می‌شود.</p>';
	if ( empty( $regions ) ) {
		MNS_Admin_Ui::empty_state( 'منطقه‌ای ثبت نشده است.', 'dashicons-location-alt' );
	} else {
		echo '<table class="widefat striped mns-compact"><thead><tr><th scope="col" class="mns-n360-col-city">شهر</th><th scope="col">پوشش</th></tr></thead><tbody>';
		foreach ( $regions as $reg ) {
			$prov  = (string) ( $reg['prov'] ?? $reg['province_code'] ?? '' );
			$city  = (int) ( $reg['city_id'] ?? 0 );
			$label = (string) ( $reg['city'] ?? '' );
			if ( '' === $label ) {
				$label = MNS_Admin_Ui::area_label( $prov, $city, 0 );
			}
			$dists = isset( $reg['districts'] ) && is_array( $reg['districts'] ) ? array_map( 'intval', $reg['districts'] ) : array();
			sort( $dists );
			echo '<tr><td><strong>' . esc_html( $label ) . '</strong></td><td>';
			if ( empty( $dists ) ) {
				echo MNS_Admin_Ui::flag_chip( 'همه‌ی مناطق', 'ok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo esc_html( ( 1 === count( $dists ) ? 'منطقه‌ی ' : 'منطقه‌های ' ) . implode( '، ', array_map( array( 'MNS_Admin_Ui', 'fa_n' ), $dists ) ) );
				echo ' <span class="mns-muted">(' . esc_html( MNS_Admin_Ui::fa_n( count( $dists ) ) ) . ' منطقه)</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	$box_close();

	$box_open( 'برنامه ۱۴ روز آینده' );
	if ( empty( $days14 ) || empty( $slots ) ) {
		MNS_Admin_Ui::empty_state( 'برنامه‌ای برای نمایش نیست.', 'dashicons-calendar-alt' );
	} else {
		$weekdays = array( 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه' );
		echo '<p class="mns-n360-legend"><span><i class="mns-cell-on"></i>آماده</span><span><i class="mns-cell-order"></i>دارای سفارش</span><span><i class="mns-cell-off"></i>خاموش</span></p>';
		echo '<div class="mns-sched-scroll"><table class="widefat mns-compact mns-sched-grid"><thead><tr><th scope="col">روز</th>';
		foreach ( $slots as $sl ) {
			echo '<th scope="col">' . esc_html( MNS_Admin_Ui::slot_label( (string) ( $sl['id'] ?? '' ) ) ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $days14 as $day ) {
			$on   = isset( $day['on'] ) && is_array( $day['on'] ) ? $day['on'] : array();
			$ords = isset( $day['orders'] ) && is_array( $day['orders'] ) ? $day['orders'] : array();
			$iso  = substr( (string) ( $day['iso'] ?? '' ), 0, 10 );
			$ts   = strtotime( $iso . ' 12:00:00 UTC' );
			echo '<tr><th scope="row">';
			if ( $ts ) {
				echo '<strong>' . esc_html( $weekdays[ (int) gmdate( 'w', $ts ) ] ) . '</strong> ';
			}
			echo '<span class="mns-muted">' . esc_html( MNS_Admin_Ui::service_day( $iso ) ) . '</span></th>';
			foreach ( $slots as $sl ) {
				$sid = (string) ( $sl['id'] ?? '' );
				$cls = 'mns-cell-off';
				$lab = 'خاموش';
				$txt = '—';
				if ( in_array( $sid, $ords, true ) ) {
					$cls = 'mns-cell-order';
					$lab = 'دارای سفارش';
					$txt = 'سفارش';
				} elseif ( in_array( $sid, $on, true ) ) {
					$cls = 'mns-cell-on';
					$lab = 'آماده';
					$txt = '✓';
				}
				echo '<td class="' . esc_attr( $cls ) . '" title="' . esc_attr( $lab ) . '"><span aria-hidden="true">' . esc_html( $txt ) . '</span><span class="screen-reader-text">' . esc_html( $lab ) . '</span></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}
	$box_close();

	global $wpdb;
	$mine = $wpdb->get_col( $wpdb->prepare( 'SELECT service_id FROM ' . MNS_DB::table( 'nurse_services' ) . ' WHERE nurse_id = %d', $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$mine = array_map( 'intval', is_array( $mine ) ? $mine : array() );
	$cats = class_exists( 'MNS_Services', true ) ? MNS_Services::categories() : array();

	$box_open( 'خدمات مجاز' );
	echo '<p class="description mns-n360-lead">اگر چیزی انتخاب نشود، پرستار همه‌ی خدمات را دارد، مگر خدمت‌هایی که صلاحیت صریح می‌خواهند.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mns_nurse_mod' );
	echo '<input type="hidden" name="action" value="mns_nurse_services" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	echo '<p><label class="screen-reader-text" for="mns-svc-search">جستجوی خدمت</label><input type="search" id="mns-svc-search" data-mns-svc-filter placeholder="جستجوی خدمت…" class="regular-text" /></p>';
	foreach ( $cats as $cat ) {
		$services = isset( $cat['services'] ) && is_array( $cat['services'] ) ? $cat['services'] : array();
		if ( empty( $services ) ) {
			continue;
		}
		$cat_slug = (string) ( $cat['slug'] ?? 'other' );
		echo '<details class="mns-svc-cat" open><summary><strong>' . esc_html( (string) ( $cat['label'] ?? $cat_slug ) ) . '</strong>';
		echo ' <button type="button" class="button-link" data-mns-cat-all="' . esc_attr( $cat_slug ) . '">انتخاب همه‌ی دسته</button></summary>';
		echo '<div class="mns-checkgrid" data-mns-cat="' . esc_attr( $cat_slug ) . '">';
		foreach ( $services as $svc ) {
			$sid  = (int) ( $svc['id'] ?? 0 );
			$name = (string) ( $svc['name'] ?? '' );
			$need = ! empty( $svc['needs_explicit_nurse'] );
			echo '<label data-mns-svc-name="' . esc_attr( mb_strtolower( $name ) ) . '">';
			echo '<input type="checkbox" name="service_ids[]" value="' . esc_attr( (string) $sid ) . '" ' . checked( in_array( $sid, $mine, true ), true, false ) . ' />';
			echo '<span>' . esc_html( $name );
			if ( $need ) {
				echo ' ' . MNS_Admin_Ui::flag_chip( 'صلاحیت صریح', 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</span></label>';
		}
		echo '</div></details>';
	}
	echo '<div class="mns-n360-actions">';
	submit_button( 'ذخیره خدمات مجاز', 'primary', 'submit', false );
	echo '</div></form>';
	$box_close();
}

/* ================================================================= performance */
if ( 'performance' === $tab ) {
	$perf = MNS_Admin_Stats::nurse_performance( $user_id );
	$none = 'هنوز داده‌ای نیست';
	MNS_Admin_Ui::stats(
		array(
			array( 'label' => 'خدمت تکمیل‌شده', 'value' => MNS_Admin_Ui::fa_n( (int) $perf['completed'] ), 'meta' => '۹۰ روز اخیر' ),
			array( 'label' => 'نرخ تکمیل', 'value' => null === $perf['completion_rate'] ? '—' : MNS_Admin_Ui::fa_n( (int) $perf['completion_rate'] ) . '٪', 'meta' => null === $perf['completion_rate'] ? $none : '۹۰ روز اخیر' ),
			array(
				'label' => 'نرخ لغو',
				'value' => null === $perf['cancel_rate'] ? '—' : MNS_Admin_Ui::fa_n( (int) $perf['cancel_rate'] ) . '٪',
				'meta'  => 'لغوهایی که مقصر آن پرستار بوده',
				'tone'  => ( null !== $perf['cancel_rate'] && (int) $perf['cancel_rate'] >= 20 ) ? 'warn' : 'neutral',
			),
			array(
				'label' => 'امتیاز',
				'value' => null === $perf['rating'] ? '—' : MNS_Admin_Ui::fa_n( number_format( (float) $perf['rating'], 1 ) ),
				'unit'  => null === $perf['rating'] ? '' : 'از ۵',
				'meta'  => MNS_Admin_Ui::fa_n( (int) $perf['rating_count'] ) . ' نظر',
			),
		)
	);
	echo '<div class="mns-grid mns-n360-grid">';
	$box_open( 'به تفکیک وضعیت' );
	echo '<table class="widefat striped mns-compact"><tbody>';
	foreach ( (array) $perf['by_status'] as $st => $c ) {
		echo '<tr><td>' . MNS_Admin_Ui::status_badge( (string) $st ) . '</td><td class="mns-n360-num">' . esc_html( MNS_Admin_Ui::fa_n( (int) $c ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	if ( empty( $perf['by_status'] ) ) {
		echo '<tr><td colspan="2" class="mns-muted">در ۹۰ روز اخیر سفارشی نبوده است.</td></tr>';
	}
	echo '<tr><td>میانگین مدت خدمت</td><td class="mns-n360-num">' . esc_html( null === $perf['avg_duration_min'] ? '—' : MNS_Admin_Ui::fa_n( (int) $perf['avg_duration_min'] ) . ' دقیقه' ) . '</td></tr>';
	echo '<tr><td>تأخیر در شروع</td><td class="mns-n360-num">' . esc_html( MNS_Admin_Ui::fa_n( (int) $perf['late_starts'] ) ) . '</td></tr>';
	echo '</tbody></table>';
	echo '<p class="description">تأخیر یعنی شروع خدمت بیش از ۳۰ دقیقه بعد از آغاز بازه‌ی زمانی.</p>';
	$box_close();

	$box_open( 'امتیازها' );
	echo '<table class="widefat striped mns-compact"><tbody>';
	foreach ( array( 'science' => 'علمی', 'ethics' => 'اخلاق', 'order' => 'نظم' ) as $k => $lab ) {
		$v = $perf['rating_axes'][ $k ] ?? null;
		echo '<tr><td>' . esc_html( $lab ) . '</td><td class="mns-n360-num">' . esc_html( null === $v ? '—' : MNS_Admin_Ui::fa_n( number_format( (float) $v, 1 ) ) . ' از ۵' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="description">میانگین نظرسنجی بیماران؛ تعداد نظر: ' . esc_html( MNS_Admin_Ui::fa_n( (int) $perf['rating_count'] ) ) . '</p>';
	$box_close();
	echo '</div>';

	$weeks = (array) $perf['weeks12'];
	$total = array_sum( array_map( 'intval', array_column( $weeks, 'count' ) ) );
	$box_open( '۱۲ هفته خدمت' );
	if ( $total <= 0 ) {
		MNS_Admin_Ui::empty_state( 'در ۱۲ هفته‌ی اخیر خدمتی ثبت نشده است.', 'dashicons-chart-bar' );
	} else {
		echo '<div class="mns-chart-wrap">' . MNS_Admin_Stats::nurse_weeks_svg( $weeks ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	$box_close();
}

/* ================================================================= earnings */
if ( 'earnings' === $tab ) {
	$dash   = class_exists( 'MNS_Nurse_Dashboard', true ) ? MNS_Nurse_Dashboard::build( $user_id ) : array();
	$wallet = isset( $dash['wallet'] ) && is_array( $dash['wallet'] ) ? $dash['wallet'] : null;
	global $wpdb;
	$it     = MNS_DB::table( 'invoices' );
	$paid   = $wpdb->get_row(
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
	$earn = array(
		array( 'label' => 'پرداخت‌شده', 'value' => MNS_Admin_Ui::money_num( (int) ( $paid['amount'] ?? 0 ) ), 'unit' => 'تومان', 'meta' => MNS_Admin_Ui::fa_n( (int) ( $paid['n'] ?? 0 ) ) . ' فاکتور' ),
		array(
			'label' => 'در انتظار پرداخت',
			'value' => MNS_Admin_Ui::money_num( (int) ( $unpaid['amount'] ?? 0 ) ),
			'unit'  => 'تومان',
			'meta'  => MNS_Admin_Ui::fa_n( (int) ( $unpaid['n'] ?? 0 ) ) . ' فاکتور',
			'tone'  => (int) ( $unpaid['n'] ?? 0 ) > 0 ? 'warn' : 'neutral',
		),
	);
	if ( is_array( $wallet ) ) {
		$avail  = $wallet['available'] ?? null;
		$earn[] = array( 'label' => 'موجودی کیف پول', 'value' => null === $avail ? '—' : MNS_Admin_Ui::money_num( (int) $avail ), 'unit' => null === $avail ? '' : 'تومان', 'meta' => 'قابل برداشت' );
	}
	MNS_Admin_Ui::stats( $earn );

	$invoice_states = array(
		'paid'      => array( 'پرداخت‌شده', '#0F766E' ),
		'unpaid'    => array( 'در انتظار پرداخت', '#EA580C' ),
		'cancelled' => array( 'لغوشده', '#E11D48' ),
		'void'      => array( 'باطل‌شده', '#64748B' ),
	);
	$box_open(
		'آخرین فاکتورها',
		'',
		class_exists( 'Wallet_Manager', false ) ? 'کیف پول و برداشت‌ها' : '',
		class_exists( 'Wallet_Manager', false ) ? admin_url( 'admin.php?page=mtw-wallet&user_id=' . $user_id ) : ''
	);
	if ( empty( $recent ) ) {
		MNS_Admin_Ui::empty_state( 'هنوز فاکتوری برای این پرستار صادر نشده است.', 'dashicons-money-alt' );
	} else {
		echo '<table class="widefat striped mns-compact"><thead><tr><th scope="col">شناسه</th><th scope="col">وضعیت</th><th scope="col">سهم پرستار</th><th scope="col">صدور</th><th scope="col">پرداخت</th></tr></thead><tbody>';
		foreach ( $recent as $inv ) {
			$st = (string) ( $inv['status'] ?? '' );
			$sv = $invoice_states[ $st ] ?? array( MNS_Admin_Ui::label( 'value', $st ), '#64748B' );
			echo '<tr>';
			echo '<td><bdi>#' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $inv['id'] ?? 0 ) ) ) . '</bdi></td>';
			echo '<td>' . MNS_Admin_Ui::badge( $sv[0], $sv[1] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td><strong>' . esc_html( MNS_Admin_Ui::money( (int) ( $inv['nurse_share'] ?? 0 ) ) ) . '</strong></td>';
			echo '<td>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $inv['issued_at'] ?? '' ), true ) ) . '</td>';
			echo '<td>' . esc_html( ! empty( $inv['paid_at'] ) ? MNS_Admin_Ui::jdate( (string) $inv['paid_at'], true ) : '—' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
	$box_close();
}

/* ================================================================= orders */
if ( 'orders' === $tab ) {
	$ostatus = isset( $_GET['ostatus'] ) ? sanitize_key( wp_unslash( (string) $_GET['ostatus'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	global $wpdb;
	$ot     = MNS_DB::table( 'orders' );
	$counts = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$ot} WHERE nurse_user_id = %d GROUP BY status", $user_id ), ARRAY_A ) as $c ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts[ (string) $c['status'] ] = (int) $c['n'];
	}
	$sql    = "SELECT * FROM {$ot} WHERE nurse_user_id = %d";
	$params = array( $user_id );
	if ( $ostatus ) {
		$sql     .= ' AND status = %s';
		$params[] = $ostatus;
	}
	$sql  .= ' ORDER BY service_date DESC, id DESC LIMIT 50';
	$orows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$orows = MNS_Admin_Stats::hydrate_orders( is_array( $orows ) ? $orows : array() );

	$views = array( '' => array( 'همه', array_sum( $counts ) ) );
	foreach ( $counts as $st => $n ) {
		$views[ $st ] = array( MNS_Admin_Ui::status_label( $st ), $n );
	}
	echo '<ul class="subsubsub">';
	$i = 0;
	foreach ( $views as $st => $v ) {
		$current = (string) $st === $ostatus;
		echo '<li>' . ( $i++ ? ' | ' : '' ) . '<a href="' . esc_url( $tab_url( 'orders', '' === (string) $st ? array() : array( 'ostatus' => $st ) ) ) . '"' . ( $current ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $v[0] ) . ' <span class="count">(' . esc_html( MNS_Admin_Ui::fa_n( (int) $v[1] ) ) . ')</span></a></li>';
	}
	echo '</ul>';

	echo '<table class="wp-list-table widefat striped mns-n360-orders"><thead><tr><th scope="col">کد</th><th scope="col">خدمت</th><th scope="col">زمان</th><th scope="col">وضعیت</th><th scope="col">چک‌لیست</th></tr></thead><tbody>';
	if ( empty( $orows ) ) {
		echo '<tr><td colspan="5">سفارشی با این مشخصات پیدا نشد.</td></tr>';
	}
	foreach ( $orows as $o ) {
		$url    = MNS_Admin_Ui::url(
			MNS_Admin_Menu::SLUG_MONITOR,
			array(
				'action' => 'view',
				'id'     => (int) ( $o['id'] ?? 0 ),
			)
		);
		$st_raw = json_decode( (string) ( $o['steps'] ?? '' ), true );
		$cl_st  = is_array( $st_raw['checklist'] ?? null ) ? (string) ( $st_raw['checklist']['state'] ?? '' ) : '';
		echo '<tr>';
		echo '<td><strong><a class="row-title" href="' . esc_url( $url ) . '" dir="ltr">' . esc_html( MNS_Admin_Ui::code( $o['code'] ?? '' ) ) . '</a></strong></td>';
		echo '<td>' . esc_html( (string) ( $o['service_name'] ?? '—' ) ) . '</td>';
		echo '<td>' . esc_html( MNS_Admin_Ui::service_day( (string) ( $o['service_date'] ?? '' ) ) ) . '<br /><span class="mns-muted">' . esc_html( MNS_Admin_Ui::slot_label( (string) ( $o['slot_id'] ?? '' ) ) ) . '</span></td>';
		echo '<td>' . MNS_Admin_Ui::status_badge( (string) ( $o['status'] ?? '' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( '' === $cl_st ) {
			echo '<td><span class="mns-muted">—</span></td>';
		} else {
			echo '<td><a href="' . esc_url( $url ) . '#اجرای-خدمت">' . esc_html( MNS_Admin_Ui::label( 'step_state', $cl_st ) ) . '</a></td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
	if ( count( $orows ) >= 50 ) {
		echo '<p class="description">۵۰ سفارش آخر نمایش داده می‌شود.</p>';
	}
}

/* ================================================================= notes */
if ( 'notes' === $tab ) {
	$notes = class_exists( 'MNS_Notes', true ) ? MNS_Notes::list( 'nurse', $user_id, 50 ) : array();
	echo '<div class="mns-two"><div class="mns-two__main">';
	$box_open( 'تایم‌لاین' );
	if ( empty( $notes ) ) {
		MNS_Admin_Ui::empty_state( 'هنوز یادداشتی ثبت نشده است.', 'dashicons-edit' );
	}
	echo '<ol class="mns-timeline" data-mns-notes>';
	foreach ( (array) $notes as $n ) {
		echo '<li class="is-note"><div class="mns-timeline__head"><strong>' . esc_html( MNS_Admin_Ui::user_name( (int) ( $n['user_id'] ?? 0 ) ) ) . '</strong> <span class="mns-muted">' . esc_html( MNS_Admin_Ui::jdate( (string) ( $n['created_at'] ?? '' ), true ) ) . '</span></div>';
		echo '<div class="mns-timeline__note">' . nl2br( esc_html( (string) ( $n['note'] ?? '' ) ) ) . '</div></li>';
	}
	echo '</ol>';
	$box_close();
	echo '</div><div class="mns-two__side">';
	$box_open( 'یادداشت جدید' );
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-mns-ajax data-mns-ajax-note="[data-mns-notes]">';
	wp_nonce_field( 'mns_nurse_mod' );
	echo '<input type="hidden" name="action" value="mns_nurse_note" /><input type="hidden" name="user_id" value="' . esc_attr( (string) $user_id ) . '" />';
	echo '<p><label class="mns-label" for="mns-nurse-note">یادداشت داخلی</label><textarea name="note" id="mns-nurse-note" required rows="4" class="widefat" placeholder="مثلاً: مدارک تلفنی پیگیری شد."></textarea>';
	echo '<span class="description">فقط کارکنان مدیار این یادداشت را می‌بینند.</span></p>';
	echo '<div class="mns-n360-actions">';
	submit_button( 'افزودن یادداشت', 'primary', 'submit', false );
	echo '</div></form>';
	$box_close();
	echo '</div></div>';
}

echo '</div>'; // .mns-tab-body
echo '</div>'; // .mns-n360

MNS_Admin_Ui::footer();
