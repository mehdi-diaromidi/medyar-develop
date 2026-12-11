<?php
/**
 * Service editor — one page, four sections + live preview, one save (replaces the six tabs).
 *
 * Sections: details & price · operational rules · nurse checklist (block builder) · patient order form
 * (option lists + custom questions). A read-only developer section shows the stored JSON.
 * The side column previews what the patient and the nurse will see, live, and holds the save button.
 *
 * @var array<string,mixed> $edit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$id       = (int) ( $edit['id'] ?? 0 );
$cfg      = is_array( $edit['config'] ?? null ) ? $edit['config'] : array();
$of       = isset( $cfg['order_fields'] ) && is_array( $cfg['order_fields'] ) ? $cfg['order_fields'] : array();
$resolved = class_exists( 'MNS_Checklist', true ) ? MNS_Checklist::resolve( $edit ) : array( 'mode' => 'none', 'steps' => array() );
$def      = class_exists( 'MNS_Checklist_Defaults', true ) ? MNS_Checklist::with_shared_flags( MNS_Checklist_Defaults::for_service( $edit ) ) : array();
$cl_mode  = (string) ( $resolved['mode'] ?? 'none' );
$cl_mode  = in_array( $cl_mode, array( 'default', 'none' ), true ) ? $cl_mode : 'custom';
$questions = class_exists( 'MNS_Service_Questions', true ) ? MNS_Service_Questions::for_service( $edit ) : array();
$enc      = static function ( $v ): string {
	$j = wp_json_encode( $v, JSON_UNESCAPED_UNICODE );
	return is_string( $j ) ? $j : '[]';
};

$cats = array();
foreach ( MNS_Services::categories() as $c ) {
	$cats[ (string) $c['slug'] ] = (string) $c['label'];
}
$cur_cat = (string) ( $edit['category'] ?? '' );
if ( '' !== $cur_cat && ! isset( $cats[ $cur_cat ] ) ) {
	$cats[ $cur_cat ] = (string) ( $edit['category_label'] ?? $cur_cat );
}

$types = array(
	'check'     => array( 'تیک', 'yes' ),
	'choice'    => array( 'انتخاب یکی', 'marker' ),
	'multi'     => array( 'انتخاب چندتایی', 'forms' ),
	'number'    => array( 'فیلد عددی', 'calculator' ),
	'text'      => array( 'متن کوتاه', 'editor-textcolor' ),
	'note'      => array( 'توضیح چندخطی', 'text' ),
	'bp'        => array( 'فشار خون', 'heart' ),
	'vitals'    => array( 'علائم حیاتی', 'performance' ),
	'pain'      => array( 'شدت درد', 'chart-line' ),
	'photo'     => array( 'عکس', 'camera' ),
	'extra'     => array( 'خدمت اضافه (با قیمت)', 'money-alt' ),
	'guide'     => array( 'متن راهنما', 'info-outline' ),
);
$vital_parts = array();
foreach ( MNS_Checklist::VITAL_PARTS as $k => $m ) {
	$vital_parts[ $k ] = $m[0];
}
$fixed_labels = array(
	'serum_types' => 'انواع سرم',
	'rx_types'    => 'انواع نسخه/دارو',
	'vein_access' => 'وضعیت رگ',
	'allergy'     => 'حساسیت',
);
$flag_icons = array(
	'requires_rx'          => 'media-document',
	'needs_explicit_nurse' => 'shield',
	'manual_assign'        => 'admin-users',
	'has_drug_step'        => 'clipboard',
);
$money_in = static function ( $v ): string {
	return number_format( (int) $v );
};
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mns-svc-ed" data-mns-svc-ed
	data-cl="<?php echo esc_attr( $enc( array( 'mode' => $cl_mode, 'steps' => array_values( (array) ( $resolved['steps'] ?? array() ) ) ) ) ); ?>"
	data-cl-default="<?php echo esc_attr( $enc( $def ) ); ?>"
	data-questions="<?php echo esc_attr( $enc( $questions ) ); ?>"
	data-types="<?php echo esc_attr( $enc( $types ) ); ?>"
	data-q-types="<?php echo esc_attr( $enc( MNS_Service_Questions::TYPES ) ); ?>"
	data-vital-parts="<?php echo esc_attr( $enc( $vital_parts ) ); ?>">
	<?php wp_nonce_field( 'mns_service_save' ); ?>
	<input type="hidden" name="action" value="mns_service_save" />
	<input type="hidden" name="service_id" value="<?php echo esc_attr( (string) $id ); ?>" />
	<input type="hidden" name="flags_section" value="1" />
	<input type="hidden" name="checklist_json" value="" data-mns-ed-cl-json />
	<input type="hidden" name="questions_json" value="" data-mns-ed-q-json />
	<input type="hidden" name="category_label" value="<?php echo esc_attr( (string) ( $edit['category_label'] ?? '' ) ); ?>" data-mns-ed-catlabel />

	<div class="mns-svc-ed__main">

		<?php /* ---------------- 1. Details & price ---------------- */ ?>
		<section class="postbox mns-box mns-svc-ed__sec" id="mns-ed-basics">
			<div class="postbox-header"><h2>مشخصات و قیمت</h2></div>
			<div class="inside">
				<div class="mns-ed-grid">
					<label class="mns-ed-field mns-ed-field--wide">
						<span>نام خدمت</span>
						<input type="text" name="name" required maxlength="120" value="<?php echo esc_attr( (string) MNS_Admin_Ui::old( 'name', $edit['name'] ?? '' ) ); ?>" data-mns-ed-name />
					</label>
					<label class="mns-ed-field">
						<span>دسته</span>
						<select name="category" data-mns-ed-cat>
							<?php foreach ( $cats as $slug => $lab ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $cur_cat, $slug ); ?>><?php echo esc_html( $lab ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<div class="mns-ed-field">
						<span>وضعیت</span>
						<label class="mns-switch mns-ed-switch">
							<input type="checkbox" name="active" value="1" <?php checked( ! empty( $edit['active'] ) ); ?> data-mns-ed-active />
							<span class="mns-switch__ui" aria-hidden="true"></span>
							<span data-mns-ed-active-label><?php echo ! empty( $edit['active'] ) ? 'فعال در کاتالوگ بیمار' : 'غیرفعال'; ?></span>
						</label>
					</div>
					<div class="mns-ed-field mns-ed-field--wide">
						<span>هزینه‌ی پایه (تومان)</span>
						<div class="mns-ed-range">
							<input type="text" name="price_from" class="mns-money" inputmode="numeric" dir="ltr" value="<?php echo esc_attr( $money_in( $edit['price_from'] ?? 0 ) ); ?>" aria-label="هزینه‌ی پایه" data-mns-ed-pfrom />
						</div>
						<small>
							بازه‌ای که بیمار می‌بیند: از <b><?php echo esc_html( MNS_Admin_Ui::money( (int) ( $edit['price_from'] ?? 0 ) ) ); ?></b> تا <b><?php echo esc_html( MNS_Admin_Ui::money( (int) ( $edit['price_to'] ?? 0 ) ) ); ?></b>.
							حداکثر = هزینه‌ی پایه + همه‌ی «خدمت اضافه»های چک‌لیست در بیشترین تعدادشان (پس از ذخیره به‌روز می‌شود). اقلام مصرفی در بازه حساب نمی‌شوند.
						</small>
					</div>
					<label class="mns-ed-field">
						<span>ترتیب نمایش</span>
						<input type="number" name="sort" min="0" class="small-text" value="<?php echo esc_attr( (string) (int) ( $edit['sort'] ?? 0 ) ); ?>" />
					</label>
					<div class="mns-ed-field">
						<span>شناسه</span>
						<code dir="ltr"><?php echo esc_html( (string) ( $edit['slug'] ?? '' ) ); ?></code>
					</div>
				</div>
			</div>
		</section>

		<?php /* ---------------- 2. Operational rules ---------------- */ ?>
		<?php /* All «extra» questions of the checklist with their prices in one place (the same data as in the builder below). */ ?>
		<section class="postbox mns-box mns-svc-ed__sec" id="mns-ed-extras">
			<div class="postbox-header">
				<h2><span class="dashicons dashicons-money-alt mns-h-icon" aria-hidden="true"></span>خدمات اضافه و قیمت‌ها</h2>
				<span class="mns-ed-head-tools"><button type="button" class="button button-small" data-mns-ex-add><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>افزودن خدمت اضافه</button></span>
			</div>
			<div class="inside">
				<p class="mns-ed-hint">کارهایی که پرستار ممکن است علاوه بر خود خدمت انجام دهد. تغییر قیمت یا تعداد در همین جدول، در چک‌لیست پرستار هم اعمال می‌شود و با «ذخیره» ثبت می‌شود.</p>
				<div data-mns-ex></div>
			</div>
		</section>

		<section class="postbox mns-box mns-svc-ed__sec" id="mns-ed-rules">
			<div class="postbox-header"><h2>قواعد عملیاتی</h2></div>
			<div class="inside">
				<div class="mns-ed-rules">
					<?php
					foreach ( MNS_Admin_Services::FLAG_META as $k => $meta ) :
						if ( 'checklist_draft' === $k ) {
							continue;
						}
						?>
						<label class="mns-ed-rule">
							<span class="dashicons dashicons-<?php echo esc_attr( $flag_icons[ $k ] ?? 'admin-generic' ); ?>" aria-hidden="true"></span>
							<span class="mns-ed-rule__text"><strong><?php echo esc_html( $meta['label'] ); ?></strong><small><?php echo esc_html( $meta['help'] ); ?></small></span>
							<span class="mns-switch">
								<input type="checkbox" name="<?php echo esc_attr( $k ); ?>" value="1" <?php checked( ! empty( $edit[ $k ] ) ); ?> data-mns-ed-flag="<?php echo esc_attr( $k ); ?>" />
								<span class="mns-switch__ui" aria-hidden="true"></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			</div>
		</section>

		<?php /* ---------------- 3. Nurse checklist ---------------- */ ?>
		<section class="postbox mns-box mns-svc-ed__sec" id="mns-ed-checklist">
			<div class="postbox-header">
				<h2>چک‌لیست پرستار</h2>
				<span class="mns-ed-head-tools">
					<span class="mns-ed-mode" data-mns-ed-cl-mode></span>
					<label class="mns-ed-draft"><input type="checkbox" name="checklist_draft" value="1" <?php checked( ! empty( $edit['checklist_draft'] ) ); ?> /> پیش‌نویس (هنوز تأیید بالینی نشده)</label>
					<button type="button" class="button button-small" data-mns-ed-cl-reset>بازگشت به پیش‌فرض</button>
				</span>
			</div>
			<div class="inside">
				<p class="mns-ed-hint">پرستار این چک‌لیست را حین خدمت پر می‌کند. از نوار زیر یک جزء را به بخشِ انتخاب‌شده اضافه کنید؛ ترتیب را با کشیدن ⋮⋮ یا دکمه‌های بالا/پایین عوض کنید.</p>
				<div class="mns-clb2" data-mns-clb2>
					<div class="mns-clb2__palette" role="toolbar" aria-label="اجزای چک‌لیست" data-mns-clb2-palette>
						<button type="button" class="mns-clb2__pal mns-clb2__pal--section" data-add-section><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>بخش جدید</button>
						<?php foreach ( $types as $t => $meta ) : ?>
							<button type="button" class="mns-clb2__pal" data-add-field="<?php echo esc_attr( $t ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $meta[1] ); ?>" aria-hidden="true"></span><?php echo esc_html( $meta[0] ); ?></button>
						<?php endforeach; ?>
					</div>
					<div class="mns-clb2__sections" data-mns-clb2-sections></div>
				</div>
			</div>
		</section>

		<?php /* ---------------- 4. Patient order form ---------------- */ ?>
		<section class="postbox mns-box mns-svc-ed__sec" id="mns-ed-order">
			<div class="postbox-header"><h2>فرم سفارش بیمار</h2></div>
			<div class="inside">
				<?php if ( $of ) : ?>
					<h3 class="mns-ed-sub">گزینه‌های سؤال‌های ثابت</h3>
					<div class="mns-ed-lists">
						<?php
						foreach ( $of as $okey => $vals ) :
							$lines = array();
							foreach ( (array) $vals as $v ) {
								$lines[] = is_array( $v ) ? (string) ( $v['label'] ?? $v['value'] ?? '' ) : (string) $v;
							}
							?>
							<div class="mns-ed-list" data-mns-chipedit>
								<span class="mns-ed-list__title"><?php echo esc_html( $fixed_labels[ $okey ] ?? $okey ); ?></span>
								<textarea name="order_fields[<?php echo esc_attr( (string) $okey ); ?>]" hidden data-mns-chipedit-src><?php echo esc_textarea( implode( "\n", array_filter( $lines ) ) ); ?></textarea>
								<div class="mns-chipedit" data-mns-chipedit-ui></div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<h3 class="mns-ed-sub">سؤال‌های اختصاصی این خدمت</h3>
				<p class="mns-ed-hint">در مرحله‌ی «جزئیات خدمت» از بیمار پرسیده می‌شود و پاسخ‌ها در جزئیات سفارش برای ادمین و پرستار دیده می‌شود.</p>
				<div class="mns-qb" data-mns-qb>
					<div class="mns-qb__list" data-mns-qb-list></div>
					<div class="mns-qb__add" role="toolbar" aria-label="افزودن سؤال">
						<span>افزودن سؤال:</span>
						<?php foreach ( MNS_Service_Questions::TYPES as $qt => $ql ) : ?>
							<button type="button" class="button button-small" data-add-q="<?php echo esc_attr( $qt ); ?>"><?php echo esc_html( $ql ); ?></button>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</section>

		<?php /* ---------------- Developer (read-only) ---------------- */ ?>
		<details class="mns-ed-dev">
			<summary><span class="dashicons dashicons-editor-code" aria-hidden="true"></span>اطلاعات فنی (فقط‌خواندنی)</summary>
			<p class="mns-ed-hint">برای عیب‌یابی؛ تغییرات را از بخش‌های بالا انجام دهید.</p>
			<textarea class="large-text code" rows="10" dir="ltr" readonly><?php echo esc_textarea( (string) wp_json_encode( array( 'checklist' => $edit['checklist'] ?? null, 'config' => $cfg ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ); ?></textarea>
		</details>
	</div>

	<?php /* ---------------- Side: navigation, live preview, save ---------------- */ ?>
	<aside class="mns-svc-ed__side">
		<div class="mns-svc-ed__sticky">
			<nav class="mns-ed-nav" aria-label="بخش‌ها">
				<a href="#mns-ed-basics">مشخصات و قیمت</a>
				<a href="#mns-ed-extras">خدمات اضافه و قیمت‌ها <span class="mns-count" data-mns-ed-count-ex>۰</span></a>
				<a href="#mns-ed-rules">قواعد عملیاتی</a>
				<a href="#mns-ed-checklist">چک‌لیست پرستار <span class="mns-count" data-mns-ed-count-cl>۰</span></a>
				<a href="#mns-ed-order">فرم سفارش بیمار <span class="mns-count" data-mns-ed-count-q>۰</span></a>
			</nav>
			<div class="mns-ed-preview">
				<div class="mns-ed-preview__tabs" role="tablist">
					<button type="button" role="tab" aria-selected="true" class="is-active" data-mns-ed-pv="patient">نمای بیمار</button>
					<button type="button" role="tab" aria-selected="false" data-mns-ed-pv="nurse">نمای پرستار</button>
				</div>
				<div class="mns-ed-preview__body" data-mns-ed-pv-patient></div>
				<div class="mns-ed-preview__body" data-mns-ed-pv-nurse hidden></div>
			</div>
			<div class="mns-ed-save">
				<span class="mns-ed-save__state" data-mns-ed-dirty>همه‌چیز ذخیره شده است</span>
				<button type="submit" class="button button-primary button-large">ذخیره‌ی خدمت</button>
			</div>
		</div>
	</aside>
</form>
