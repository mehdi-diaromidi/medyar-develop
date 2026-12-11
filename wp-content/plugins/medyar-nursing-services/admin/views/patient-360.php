<?php
/**
 * Patient account 360 (T-L.1).
 *
 * Same layout as the nurse profile (affiliate plugin style): summary cards, then main column (orders,
 * invoices, surveys) and side boxes (notes, sub-patients, addresses, recurring). Styles: admin.css (.mns-n360).
 *
 * @var array<string,mixed> $profile
 * @var int                 $uid
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$phone = (string) ( $profile['phone'] ?? '' );
$loy   = isset( $profile['loyalty'] ) && is_array( $profile['loyalty'] ) ? $profile['loyalty'] : array();
$name  = (string) ( $profile['display_name'] ?? '' );

MNS_Admin_Ui::header(
	'' !== $name ? $name : ( 'حساب #' . $uid ),
	array_filter(
		array(
			array(
				'label' => 'بازگشت به فهرست',
				'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_PATIENTS ),
			),
			array(
				'label' => 'سفارش تلفنی',
				'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL, array( 'lookup_mobile' => $phone ) ),
			),
			$phone ? array(
				'label' => 'تماس',
				'url'   => 'tel:' . preg_replace( '/\D+/', '', $phone ),
			) : null,
		)
	)
);

$list = static function ( string $key ) use ( $profile ): array {
	return isset( $profile[ $key ] ) && is_array( $profile[ $key ] ) ? $profile[ $key ] : array();
};
$box_open  = static function ( string $heading ): void {
	echo '<div class="postbox mns-box"><div class="postbox-header"><h2>' . esc_html( $heading ) . '</h2></div><div class="inside">';
};
$box_close = static function (): void {
	echo '</div></div>';
};

$unpaid  = (int) ( $profile['unpaid_sum'] ?? 0 );
$loyalty = MNS_Admin_Ui::fa_n( (int) ( $loy['filled'] ?? 0 ) ) . ' از ' . MNS_Admin_Ui::fa_n( (int) ( $loy['required'] ?? 5 ) );

echo '<div class="mns-n360 mns-patient-360">';

MNS_Admin_Ui::stats(
	array(
		array( 'label' => 'سفارش‌ها', 'value' => MNS_Admin_Ui::fa_n( (int) ( $profile['orders_n'] ?? 0 ) ), 'meta' => '' !== $phone ? MNS_Admin_Ui::phone( $phone ) : 'بدون شماره' ),
		array( 'label' => 'پرداخت‌شده', 'value' => MNS_Admin_Ui::money_num( (int) ( $profile['paid_sum'] ?? 0 ) ), 'unit' => 'تومان' ),
		array( 'label' => 'معوق', 'value' => MNS_Admin_Ui::money_num( $unpaid ), 'unit' => 'تومان', 'tone' => $unpaid > 0 ? 'warn' : 'neutral', 'meta' => $unpaid > 0 ? 'نیازمند پیگیری' : 'بدهی ندارد' ),
		array( 'label' => 'مهر وفاداری', 'value' => $loyalty ),
	)
);

echo '<div class="mns-two"><div class="mns-two__main">';

/* ---------------------------------------------------------------- orders */
$orders = $list( 'orders' );
$box_open( 'سفارش‌ها' );
if ( ! $orders ) {
	MNS_Admin_Ui::empty_state( 'هنوز سفارشی ثبت نشده است.', 'dashicons-clipboard' );
} else {
	echo '<table class="widefat striped mns-compact"><thead><tr><th scope="col">کد</th><th scope="col">خدمت</th><th scope="col">تاریخ خدمت</th><th scope="col">وضعیت</th></tr></thead><tbody>';
	foreach ( $orders as $o ) {
		$oid  = (int) ( $o['id'] ?? 0 );
		$url  = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => $oid ) );
		$date = (string) ( $o['service_date'] ?? '' );
		echo '<tr><td><strong><a class="row-title" dir="ltr" href="' . esc_url( $url ) . '">' . esc_html( MNS_Admin_Ui::code( $o['code'] ?? $oid ) ) . '</a></strong></td>';
		echo '<td>' . esc_html( (string) ( $o['service_name'] ?? '—' ) ) . '</td>';
		echo '<td>' . esc_html( '' !== $date ? MNS_Admin_Ui::jdate( $date . ' 00:00:00', false ) : '—' ) . '</td>';
		echo '<td>' . MNS_Admin_Ui::status_badge( (string) ( $o['status'] ?? '' ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	echo '</tbody></table>';
}
$box_close();

/* ---------------------------------------------------------------- invoices */
$invoices = $list( 'invoices' );
$box_open( 'فاکتورها' );
if ( ! $invoices ) {
	MNS_Admin_Ui::empty_state( 'هنوز فاکتوری صادر نشده است.', 'dashicons-media-text' );
} else {
	echo '<table class="widefat striped mns-compact"><thead><tr><th scope="col">شماره</th><th scope="col">مبلغ</th><th scope="col">وضعیت</th></tr></thead><tbody>';
	foreach ( $invoices as $inv ) {
		echo '<tr><td><bdi dir="ltr">' . esc_html( (string) ( $inv['number'] ?? $inv['id'] ?? '' ) ) . '</bdi></td>';
		echo '<td><strong>' . esc_html( MNS_Admin_Ui::money( (int) ( $inv['amount'] ?? 0 ) ) ) . '</strong></td>';
		echo '<td>' . MNS_Admin_Ui::status_badge( (string) ( $inv['status'] ?? '' ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	echo '</tbody></table>';
}
$box_close();

/* ---------------------------------------------------------------- surveys */
$surveys = $list( 'surveys' );
$done    = isset( $surveys['done'] ) && is_array( $surveys['done'] ) ? $surveys['done'] : array();
$open    = isset( $surveys['open'] ) && is_array( $surveys['open'] ) ? $surveys['open'] : array();
$box_open( 'نظرسنجی‌ها' );
echo '<p class="description mns-n360-lead">در انتظار پاسخ: ' . esc_html( MNS_Admin_Ui::fa_n( count( $open ) ) ) . ' · پاسخ‌داده‌شده: ' . esc_html( MNS_Admin_Ui::fa_n( count( $done ) ) ) . '</p>';
if ( ! $done ) {
	MNS_Admin_Ui::empty_state( 'هنوز نظری ثبت نشده است.', 'dashicons-star-filled' );
} else {
	echo '<table class="widefat striped mns-compact"><thead><tr><th scope="col">خدمت</th><th scope="col">نظر</th></tr></thead><tbody>';
	foreach ( array_slice( $done, 0, 10 ) as $sv ) {
		echo '<tr><td>' . esc_html( (string) ( $sv['service'] ?? '—' ) ) . '</td><td>' . ( ! empty( $sv['comment'] ) ? esc_html( (string) $sv['comment'] ) : '<span class="mns-muted">—</span>' ) . '</td></tr>';
	}
	echo '</tbody></table>';
}
$box_close();

echo '</div><div class="mns-two__side">';

/* ---------------------------------------------------------------- notes */
$notes = $list( 'notes' );
$box_open( 'یادداشت داخلی' );
echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
echo '<input type="hidden" name="action" value="mns_patient_note" /><input type="hidden" name="account_id" value="' . esc_attr( (string) $uid ) . '" />';
wp_nonce_field( 'mns_patient_note' );
echo '<p><label class="screen-reader-text" for="mns-patient-note">یادداشت داخلی</label><textarea name="note" id="mns-patient-note" rows="3" class="widefat" required placeholder="مثلاً: برای زمان مراجعه تلفنی هماهنگ شود."></textarea>';
echo '<span class="description">فقط کارکنان مدیار این یادداشت را می‌بینند.</span></p><div class="mns-n360-actions">';
submit_button( 'افزودن یادداشت', 'primary', 'submit', false );
echo '</div></form>';
if ( $notes ) {
	echo '<ol class="mns-timeline mns-n360-notes">';
	foreach ( $notes as $n ) {
		echo '<li class="is-note"><div class="mns-timeline__head"><span class="mns-muted">' . esc_html( MNS_Admin_Ui::jdate( (string) ( $n['created_at'] ?? '' ), true ) ) . '</span></div>';
		echo '<div class="mns-timeline__note">' . nl2br( esc_html( (string) ( $n['note'] ?? '' ) ) ) . '</div></li>';
	}
	echo '</ol>';
}
$box_close();

/* ---------------------------------------------------------------- people under the account */
$patients = $list( 'patients' );
$ages     = array(
	'adult'  => 'بزرگسال',
	'child'  => 'کودک',
	'infant' => 'نوزاد',
	'elder'  => 'سالمند',
);
$kinds    = array(
	'self'  => 'خود حساب',
	'other' => 'دیگری',
);
$box_open( 'بیماران زیر حساب' );
if ( ! $patients ) {
	MNS_Admin_Ui::empty_state( 'بیماری ثبت نشده است.', 'dashicons-groups' );
} else {
	echo '<ul class="mns-n360-people">';
	foreach ( $patients as $pt ) {
		$ag   = (string) ( $pt['age_group'] ?? '' );
		$kind = (string) ( $pt['kind'] ?? '' );
		$bits = array_filter(
			array(
				$kinds[ $kind ] ?? ( '' !== $kind ? MNS_Admin_Ui::humanize_key( $kind ) : '' ),
				$ages[ $ag ] ?? ( '' !== $ag ? MNS_Admin_Ui::humanize_key( $ag ) : '' ),
				'' !== (string) ( $pt['gender'] ?? '' ) ? MNS_Admin_Ui::label( 'gender', (string) $pt['gender'] ) : '',
			)
		);
		echo '<li><strong>' . esc_html( (string) ( $pt['name'] ?? '—' ) ) . '</strong><span class="mns-muted">' . esc_html( implode( ' · ', $bits ) ) . '</span></li>';
	}
	echo '</ul>';
}
$box_close();

/* ---------------------------------------------------------------- addresses */
$addrs = $list( 'addresses' );
$box_open( 'نشانی‌های استفاده‌شده' );
if ( ! $addrs ) {
	MNS_Admin_Ui::empty_state( 'نشانی‌ای ثبت نشده است.', 'dashicons-location-alt' );
} else {
	echo '<ul class="mns-n360-people">';
	foreach ( $addrs as $addr => $cnt ) {
		echo '<li><span>' . esc_html( (string) $addr ) . '</span><span class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( (int) $cnt ) ) . ' سفارش</span></li>';
	}
	echo '</ul>';
}
$box_close();

/* ---------------------------------------------------------------- recurring */
$rec        = $list( 'recurring' );
$rec_states = array(
	'active'    => 'فعال',
	'paused'    => 'متوقف',
	'cancelled' => 'لغوشده',
	'ended'     => 'پایان‌یافته',
);
$box_open( 'دوره‌ای / وفاداری' );
echo '<p class="mns-n360-lead">مهرها: <strong>' . esc_html( $loyalty ) . '</strong></p>';
if ( ! $rec ) {
	echo '<p class="description">برنامه‌ی دوره‌ای فعالی ندارد.</p>';
} else {
	echo '<ul class="mns-n360-people">';
	foreach ( $rec as $r ) {
		$rs = (string) ( $r['status'] ?? '' );
		echo '<li><strong>برنامه‌ی ' . esc_html( MNS_Admin_Ui::fa_n( (int) ( $r['id'] ?? 0 ) ) ) . '</strong><span class="mns-muted">' . esc_html( $rec_states[ $rs ] ?? MNS_Admin_Ui::humanize_key( $rs ) );
		if ( ! empty( $r['next_date'] ) ) {
			echo esc_html( ' · نوبت بعدی ' . MNS_Admin_Ui::jdate( (string) $r['next_date'] . ' 00:00:00', false ) );
		}
		echo '</span></li>';
	}
	echo '</ul>';
}
$box_close();

if ( class_exists( 'MNS_Admin_Trash', true ) && class_exists( 'MNS_Trash', true ) && MNS_Trash::ready() ) {
	$box_open( 'حذف (زباله‌دان)' );
	echo '<p class="description">کل حساب، بیماران زیرمجموعه، سفارش‌ها و فاکتورهای مرتبط به زباله‌دان می‌روند.</p>';
	MNS_Admin_Trash::render_trash_button(
		'account',
		(int) $uid,
		MNS_Admin_Menu::SLUG_PATIENTS,
		array(),
		'این حساب و همه‌ی موارد مرتبط به زباله‌دان منتقل شوند؟'
	);
	$box_close();
}

echo '</div></div></div>';

MNS_Admin_Ui::footer();
