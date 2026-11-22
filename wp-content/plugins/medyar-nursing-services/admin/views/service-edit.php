<?php
/**
 * Service edit tabs (T-K.1). Expects $edit array.
 *
 * @var array<string,mixed> $edit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$id       = (int) ( $edit['id'] ?? 0 );
$cfg      = is_array( $edit['config'] ?? null ) ? $edit['config'] : array();
$of       = isset( $cfg['order_fields'] ) && is_array( $cfg['order_fields'] ) ? $cfg['order_fields'] : array();
$cl       = is_array( $edit['checklist'] ?? null ) ? $edit['checklist'] : array();
$cfg_json = wp_json_encode( $cfg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
$tab      = isset( $_GET['tab'] ) ? sanitize_key( (string) $_GET['tab'] ) : 'basics'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$tabs     = array(
	'basics'    => 'مشخصات',
	'pricing'   => 'قیمت و قواعد',
	'checklist' => 'چک‌لیست',
	'fields'    => 'فیلدهای فرم سفارش',
	'preview'   => 'پیش‌نمایش',
	'advanced'  => 'پیشرفته (JSON)',
);
if ( ! isset( $tabs[ $tab ] ) ) {
	$tab = 'basics';
}

echo '<nav class="nav-tab-wrapper mns-tabs">';
foreach ( $tabs as $slug => $lab ) {
	$url = MNS_Admin_Ui::url( MNS_Admin_Services::SLUG, array( 'edit' => $id, 'tab' => $slug ) );
	printf(
		'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
		esc_url( $url ),
		$slug === $tab ? ' nav-tab-active' : '',
		esc_html( $lab )
	);
}
echo '</nav>';

echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mns-panel mns-svc-edit" data-mns-svc-edit>';
wp_nonce_field( 'mns_service_save' );
echo '<input type="hidden" name="action" value="mns_service_save" />';
echo '<input type="hidden" name="service_id" value="' . esc_attr( (string) $id ) . '" />';

if ( 'basics' === $tab ) {
	echo '<table class="form-table" role="presentation"><tbody>';
	printf( '<tr><th><label for="svc-name">نام</label></th><td><input name="name" id="svc-name" class="regular-text" required value="%s" /></td></tr>', esc_attr( (string) MNS_Admin_Ui::old( 'name', $edit['name'] ?? '' ) ) );
	echo '<tr><th>شناسه</th><td><code dir="ltr">' . esc_html( (string) ( $edit['slug'] ?? '' ) ) . '</code><p class="description">فقط هنگام ساخت قابل تنظیم است.</p></td></tr>';
	printf( '<tr><th><label for="svc-catk">کلید دسته</label></th><td><input name="category" id="svc-catk" class="regular-text" dir="ltr" value="%s" /></td></tr>', esc_attr( (string) MNS_Admin_Ui::old( 'category', $edit['category'] ?? '' ) ) );
	printf( '<tr><th><label for="svc-cat">برچسب دسته</label></th><td><input name="category_label" id="svc-cat" class="regular-text" value="%s" /></td></tr>', esc_attr( (string) MNS_Admin_Ui::old( 'category_label', $edit['category_label'] ?? '' ) ) );
	$act_on = ! empty( $edit['active'] );
	$old_act = MNS_Admin_Ui::old( 'active', $act_on ? '1' : '' );
	$act_on  = ( '1' === (string) $old_act || true === $old_act );
	echo '<tr><th>وضعیت</th><td><label><input type="checkbox" name="active" value="1" ' . checked( $act_on, true, false ) . ' /> فعال در کاتالوگ بیمار</label></td></tr>';
	printf( '<tr><th><label for="svc-sort">ترتیب</label></th><td><input name="sort" id="svc-sort" type="number" class="small-text" value="%s" /></td></tr>', esc_attr( (string) (int) MNS_Admin_Ui::old( 'sort', $edit['sort'] ?? 0 ) ) );
	echo '</tbody></table>';
}

if ( 'pricing' === $tab ) {
	// Preserve basics when saving from this tab.
	echo '<input type="hidden" name="name" value="' . esc_attr( (string) ( $edit['name'] ?? '' ) ) . '" />';
	echo '<input type="hidden" name="category_label" value="' . esc_attr( (string) ( $edit['category_label'] ?? '' ) ) . '" />';
	if ( ! empty( $edit['active'] ) ) {
		echo '<input type="hidden" name="active" value="1" />';
	}
	echo '<input type="hidden" name="flags_section" value="1" />';
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th>بازه قیمت (تومان)</th><td>';
	printf(
		'<input name="price_from" class="regular-text mns-money" inputmode="numeric" value="%s" /> تا <input name="price_to" class="regular-text mns-money" inputmode="numeric" value="%s" />',
		esc_attr( (string) (int) MNS_Admin_Ui::old( 'price_from', $edit['price_from'] ?? 0 ) ),
		esc_attr( (string) (int) MNS_Admin_Ui::old( 'price_to', $edit['price_to'] ?? 0 ) )
	);
	echo '<p class="description">مبلغ نهایی هنگام صدور فاکتور وارد می‌شود؛ این بازهٔ پیشنهادی آزمایشی است.</p></td></tr>';
	echo '<tr><th>فلگ‌های عملیاتی</th><td class="mns-checkgrid">';
	foreach ( MNS_Admin_Services::FLAG_META as $k => $meta ) {
		if ( 'checklist_draft' === $k ) {
			continue;
		}
		$on = ! empty( $edit[ $k ] );
		echo '<label title="' . esc_attr( $meta['help'] ) . '"><input type="checkbox" name="' . esc_attr( $k ) . '" value="1" ' . checked( $on, true, false ) . ' /> ' . esc_html( $meta['label'] ) . '<span class="description"> — ' . esc_html( $meta['help'] ) . '</span></label>';
	}
	echo '</td></tr></tbody></table>';
	if ( ! empty( $edit['checklist_draft'] ) ) {
		echo '<input type="hidden" name="checklist_draft" value="1" />';
	}
	foreach ( (array) $cl as $line ) {
		echo '<input type="hidden" name="checklist_items[]" value="' . esc_attr( (string) $line ) . '" />';
	}
}

if ( 'checklist' === $tab ) {
	echo '<input type="hidden" name="name" value="' . esc_attr( (string) ( $edit['name'] ?? '' ) ) . '" />';
	echo '<input type="hidden" name="category_label" value="' . esc_attr( (string) ( $edit['category_label'] ?? '' ) ) . '" />';
	if ( ! empty( $edit['active'] ) ) {
		echo '<input type="hidden" name="active" value="1" />';
	}
	foreach ( array( 'requires_rx', 'needs_explicit_nurse', 'manual_assign', 'has_drug_step' ) as $fk ) {
		if ( ! empty( $edit[ $fk ] ) ) {
			echo '<input type="hidden" name="' . esc_attr( $fk ) . '" value="1" />';
		}
	}
	echo '<input type="hidden" name="price_from" value="' . esc_attr( (string) (int) ( $edit['price_from'] ?? 0 ) ) . '" />';
	echo '<input type="hidden" name="price_to" value="' . esc_attr( (string) (int) ( $edit['price_to'] ?? 0 ) ) . '" />';

	$draft = ! empty( $edit['checklist_draft'] );
	echo '<p class="mns-lead">بندهای چک‌لیست را مرتب کنید. شمارنده: <strong data-mns-cl-count>' . esc_html( MNS_Admin_Ui::fa_n( count( $cl ) ) ) . '</strong>';
	if ( $draft ) {
		echo ' ' . MNS_Admin_Ui::flag_chip( 'پیش‌نویس', 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	echo '</p>';
	echo '<ul class="mns-cl-editor" data-mns-cl-editor>';
	foreach ( $cl as $i => $line ) {
		echo '<li class="mns-cl-editor__row"><span class="dashicons dashicons-menu mns-cl-handle" aria-hidden="true"></span>';
		echo '<input type="text" name="checklist_items[]" value="' . esc_attr( (string) $line ) . '" class="regular-text" />';
		echo '<button type="button" class="button-link-delete" data-mns-cl-remove aria-label="حذف">حذف</button></li>';
	}
	echo '</ul>';
	echo '<p><button type="button" class="button" data-mns-cl-add>افزودن بند</button></p>';
	if ( $draft ) {
		echo '<input type="hidden" name="checklist_draft" value="1" />';
		echo '<p><button type="submit" name="confirm_checklist" value="1" class="button button-primary" data-mns-confirm="چک‌لیست تأیید و از حالت پیش‌نویس خارج شود؟">تأیید چک‌لیست</button></p>';
	}
}

if ( 'fields' === $tab ) {
	echo '<input type="hidden" name="name" value="' . esc_attr( (string) ( $edit['name'] ?? '' ) ) . '" />';
	echo '<input type="hidden" name="category_label" value="' . esc_attr( (string) ( $edit['category_label'] ?? '' ) ) . '" />';
	if ( ! empty( $edit['active'] ) ) {
		echo '<input type="hidden" name="active" value="1" />';
	}
	foreach ( array( 'requires_rx', 'needs_explicit_nurse', 'manual_assign', 'has_drug_step', 'checklist_draft' ) as $fk ) {
		if ( ! empty( $edit[ $fk ] ) ) {
			echo '<input type="hidden" name="' . esc_attr( $fk ) . '" value="1" />';
		}
	}
	echo '<input type="hidden" name="price_from" value="' . esc_attr( (string) (int) ( $edit['price_from'] ?? 0 ) ) . '" />';
	echo '<input type="hidden" name="price_to" value="' . esc_attr( (string) (int) ( $edit['price_to'] ?? 0 ) ) . '" />';
	foreach ( (array) $cl as $line ) {
		echo '<input type="hidden" name="checklist_items[]" value="' . esc_attr( (string) $line ) . '" />';
	}
	echo '<p class="description">هر فهرست: یک گزینه در هر خط. بدون JSON خام.</p>';
	$keys = array_unique( array_merge( array( 'serum_types', 'rx_types', 'vein_access', 'allergy' ), array_keys( $of ) ) );
	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( $keys as $key ) {
		$vals = $of[ $key ] ?? array();
		$lines = array();
		if ( is_array( $vals ) ) {
			foreach ( $vals as $v ) {
				if ( is_array( $v ) ) {
					$lines[] = (string) ( $v['label'] ?? $v['value'] ?? '' );
				} else {
					$lines[] = (string) $v;
				}
			}
		}
		$lab = array(
			'serum_types' => 'انواع سرم',
			'rx_types'    => 'انواع دارو/نسخه',
			'vein_access' => 'دسترسی وریدی',
			'allergy'     => 'حساسیت',
		);
		$title = $lab[ $key ] ?? $key;
		echo '<tr><th><label for="of-' . esc_attr( $key ) . '">' . esc_html( $title ) . '</label></th>';
		echo '<td><textarea name="order_fields[' . esc_attr( $key ) . ']" id="of-' . esc_attr( $key ) . '" rows="4" class="large-text">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea></td></tr>';
	}
	echo '</tbody></table>';
}

if ( 'preview' === $tab ) {
	echo '<div class="mns-svc-preview">';
	echo '<div class="mns-svc-preview__card"><h3>نمای بیمار</h3>';
	echo '<strong>' . esc_html( (string) ( $edit['name'] ?? '' ) ) . '</strong>';
	echo '<p>' . esc_html( MNS_Admin_Ui::money( $edit['price_from'] ?? 0 ) ) . ' – ' . esc_html( MNS_Admin_Ui::money( $edit['price_to'] ?? 0 ) ) . '</p>';
	echo '<p class="mns-muted">' . esc_html( (string) ( $edit['category_label'] ?? '' ) ) . '</p></div>';
	echo '<div class="mns-svc-preview__card"><h3>نمای پرستار — چک‌لیست</h3><ol>';
	if ( $cl ) {
		foreach ( $cl as $line ) {
			echo '<li>' . esc_html( (string) $line ) . '</li>';
		}
	} else {
		echo '<li class="mns-muted">بندی ثبت نشده.</li>';
	}
	echo '</ol></div></div>';
	echo '<p class="description">پیش‌نمایش فقط‌خواندنی است؛ برای ذخیره به تب دیگر بروید.</p>';
}

if ( 'advanced' === $tab ) {
	echo '<input type="hidden" name="name" value="' . esc_attr( (string) ( $edit['name'] ?? '' ) ) . '" />';
	echo '<input type="hidden" name="category_label" value="' . esc_attr( (string) ( $edit['category_label'] ?? '' ) ) . '" />';
	if ( ! empty( $edit['active'] ) ) {
		echo '<input type="hidden" name="active" value="1" />';
	}
	foreach ( array( 'requires_rx', 'needs_explicit_nurse', 'manual_assign', 'has_drug_step', 'checklist_draft' ) as $fk ) {
		if ( ! empty( $edit[ $fk ] ) ) {
			echo '<input type="hidden" name="' . esc_attr( $fk ) . '" value="1" />';
		}
	}
	echo '<input type="hidden" name="price_from" value="' . esc_attr( (string) (int) ( $edit['price_from'] ?? 0 ) ) . '" />';
	echo '<input type="hidden" name="price_to" value="' . esc_attr( (string) (int) ( $edit['price_to'] ?? 0 ) ) . '" />';
	foreach ( (array) $cl as $line ) {
		echo '<input type="hidden" name="checklist_items[]" value="' . esc_attr( (string) $line ) . '" />';
	}
	echo '<details open class="mns-advanced"><summary>پیکربندی JSON</summary>';
	echo '<textarea name="config" rows="14" class="large-text code" dir="ltr">' . esc_textarea( (string) $cfg_json ) . '</textarea>';
	echo '<p class="description">در صورت JSON نامعتبر، ذخیره رد می‌شود و مقدار قبلی می‌ماند.</p></details>';
}

if ( 'preview' !== $tab ) {
	submit_button( 'ذخیره خدمت' );
}
echo '</form>';
