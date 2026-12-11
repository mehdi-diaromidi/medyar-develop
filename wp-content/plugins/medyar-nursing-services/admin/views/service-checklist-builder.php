<?php
/**
 * Structured checklist builder (T-M.2).
 *
 * @var array<string,mixed> $edit
 * @var array               $cl
 * @var array               $of
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$resolved = class_exists( 'MNS_Checklist', true ) ? MNS_Checklist::resolve( $edit ) : array( 'mode' => 'none', 'steps' => array(), 'builtin' => '' );
$mode     = (string) ( $resolved['mode'] ?? 'none' );
if ( 'legacy' === $mode ) {
	$mode = 'custom';
}
if ( isset( $cl['v'] ) && 2 === (int) $cl['v'] && isset( $cl['mode'] ) ) {
	$mode = sanitize_key( (string) $cl['mode'] );
}
if ( ! in_array( $mode, array( 'none', 'builtin', 'custom' ), true ) ) {
	$mode = ( empty( $cl ) || ( is_array( $cl ) && array() === $cl ) ) ? 'none' : 'custom';
}
$builtin = (string) ( $cl['builtin'] ?? $resolved['builtin'] ?? '' );
$steps   = array();
if ( isset( $cl['v'] ) && 2 === (int) $cl['v'] && 'custom' === ( $cl['mode'] ?? '' ) && ! empty( $cl['steps'] ) ) {
	$steps = $cl['steps'];
} elseif ( 'custom' === $mode || 'legacy' === ( $resolved['mode'] ?? '' ) ) {
	$steps = $resolved['steps'] ?? array();
}
$templates   = class_exists( 'MNS_Checklist_Templates', true ) ? MNS_Checklist_Templates::all() : array();
$order_keys  = class_exists( 'MNS_Checklist', true ) ? MNS_Checklist::order_field_keys( $edit ) : array_keys( $of );
$draft       = ! empty( $edit['checklist_draft'] );
$siblings    = array();
$cat         = (string) ( $edit['category'] ?? '' );
foreach ( MNS_Services::list_active() as $s ) {
	if ( (int) $s['id'] === (int) ( $edit['id'] ?? 0 ) ) {
		continue;
	}
	if ( $cat && (string) ( $s['category'] ?? '' ) === $cat ) {
		$siblings[] = $s;
	}
}

$type_labels = array(
	'check'  => 'تیک',
	'choice' => 'انتخاب یکی',
	'multi'  => 'انتخاب چندتایی',
	'number' => 'عدد',
	'text'   => 'متن کوتاه',
	'note'   => 'توضیح چندخطی',
);

$payload = array(
	'v'       => 2,
	'mode'    => $mode,
	'builtin' => $builtin,
	'steps'   => $steps,
);
?>
<input type="hidden" name="checklist_json" id="mns-cl-json" value="<?php echo esc_attr( (string) wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ) ); ?>" />
<?php if ( $draft ) : ?>
	<input type="hidden" name="checklist_draft" value="1" />
<?php endif; ?>

<div class="mns-clb" data-mns-cl-builder
	data-templates="<?php echo esc_attr( (string) wp_json_encode( $templates, JSON_UNESCAPED_UNICODE ) ); ?>"
	data-order-fields="<?php echo esc_attr( (string) wp_json_encode( array_values( $order_keys ), JSON_UNESCAPED_UNICODE ) ); ?>"
	data-type-labels="<?php echo esc_attr( (string) wp_json_encode( $type_labels, JSON_UNESCAPED_UNICODE ) ); ?>">

	<p class="mns-lead">
		نوع چک‌لیست را انتخاب کنید.
		<span class="mns-clb__dirty" data-mns-cl-dirty hidden>تغییر ذخیره‌نشده</span>
		<?php if ( $draft ) : ?>
			<?php echo MNS_Admin_Ui::flag_chip( 'پیش‌نویس', 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php endif; ?>
	</p>

	<fieldset class="mns-clb__modes">
		<label><input type="radio" name="cl_mode_ui" value="none" <?php checked( $mode, 'none' ); ?> /> بدون چک‌لیست</label>
		<label><input type="radio" name="cl_mode_ui" value="builtin" <?php checked( $mode, 'builtin' ); ?> /> الگوی آماده</label>
		<label><input type="radio" name="cl_mode_ui" value="custom" <?php checked( $mode, 'custom' ); ?> /> سفارشی (ساخته‌ی ادمین)</label>
	</fieldset>

	<div class="mns-clb__panel" data-mns-cl-panel="builtin" <?php echo 'builtin' === $mode ? '' : 'hidden'; ?>>
		<p>
			<label for="mns-cl-builtin">الگو
				<select id="mns-cl-builtin" data-mns-cl-builtin>
					<?php foreach ( $templates as $tid => $tpl ) : ?>
						<option value="<?php echo esc_attr( $tid ); ?>" <?php selected( $builtin, $tid ); ?>>
							<?php echo esc_html( (string) $tpl['label'] ); ?>
							<?php if ( ! empty( $tpl['note'] ) ) : ?>
								— <?php echo esc_html( (string) $tpl['note'] ); ?>
							<?php endif; ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>
			<button type="button" class="button" data-mns-cl-copy-builtin>کپی به سفارشی برای ویرایش</button>
		</p>
		<div class="mns-clb__readonly" data-mns-cl-builtin-preview></div>
	</div>

	<div class="mns-clb__panel" data-mns-cl-panel="custom" <?php echo 'custom' === $mode ? '' : 'hidden'; ?>>
		<p class="mns-muted">بخش‌ها و فیلدها را بسازید. کلیدها خودکارند. حداقل/حداکثر مجاز عدد غیرممکن را رد می‌کند؛ بازه‌ی معمول فقط می‌پرسد «عدد درست است؟».</p>
		<div data-mns-cl-steps class="mns-clb__steps"></div>
		<p>
			<button type="button" class="button" data-mns-cl-add-step>افزودن بخش</button>
			<span class="mns-muted">بخش‌ها: <strong data-mns-cl-step-count>۰</strong> · فیلدها: <strong data-mns-cl-field-count>۰</strong></span>
		</p>
	</div>

	<div class="mns-clb__tools">
		<h3>میان‌بُرها</h3>
		<p>
			<label>کپی از خدمت دیگر
				<select name="checklist_copy_from">
					<option value="">—</option>
					<?php foreach ( MNS_Services::list_active() as $s ) : ?>
						<?php if ( (int) $s['id'] === (int) ( $edit['id'] ?? 0 ) ) { continue; } ?>
						<option value="<?php echo esc_attr( (string) (int) $s['id'] ); ?>"><?php echo esc_html( (string) $s['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<span class="description">با ذخیره، قالب آن خدمت به‌صورت سفارشی کپی می‌شود.</span>
		</p>
		<?php if ( $siblings ) : ?>
			<details>
				<summary>اعمال روی خدمات هم‌دسته</summary>
				<ul class="mns-clb__apply">
					<?php foreach ( $siblings as $s ) : ?>
						<li><label><input type="checkbox" name="checklist_apply_ids[]" value="<?php echo esc_attr( (string) (int) $s['id'] ); ?>" /> <?php echo esc_html( (string) $s['name'] ); ?></label></li>
					<?php endforeach; ?>
				</ul>
				<p class="description">با تأیید ذخیره، قالب فعلی روی انتخاب‌شده‌ها به‌صورت پیش‌نویس اعمال می‌شود.</p>
			</details>
		<?php endif; ?>
	</div>

	<?php if ( $draft ) : ?>
		<p><button type="submit" name="confirm_checklist" value="1" class="button button-primary" data-mns-confirm="چک‌لیست تأیید و از حالت پیش‌نویس خارج شود؟">تأیید چک‌لیست</button></p>
	<?php endif; ?>
</div>

<template id="mns-cl-step-tpl">
	<section class="mns-clb__step" data-mns-cl-step>
		<header class="mns-clb__step-head">
			<span class="dashicons dashicons-menu mns-cl-handle" aria-hidden="true"></span>
			<input type="text" data-cl="title" class="regular-text" placeholder="عنوان بخش" maxlength="120" />
			<button type="button" class="button-link" data-mns-cl-step-up aria-label="بالا">↑</button>
			<button type="button" class="button-link" data-mns-cl-step-down aria-label="پایین">↓</button>
			<button type="button" class="button-link-delete" data-mns-cl-del-step aria-label="حذف بخش"><span class="dashicons dashicons-trash" style="color:#b32d2e"></span></button>
		</header>
		<p><input type="text" data-cl="hint" class="regular-text" placeholder="راهنما (اختیاری)" /></p>
		<label><input type="checkbox" data-cl="needs_ended" /> بعد از پایان خدمت باز شود</label>
		<input type="text" data-cl="locked_hint" class="regular-text" placeholder="متن قفل" value="بعد از پایان خدمت باز می‌شود" />
		<input type="hidden" data-cl="key" value="" />
		<div class="mns-clb__fields" data-mns-cl-fields></div>
		<p><button type="button" class="button" data-mns-cl-add-field>افزودن فیلد</button></p>
	</section>
</template>

<template id="mns-cl-field-tpl">
	<details class="mns-clb__field" data-mns-cl-field>
		<summary>
			<span class="dashicons dashicons-menu mns-cl-handle" aria-hidden="true"></span>
			<strong data-cl-sum-label>فیلد</strong>
			<span class="mns-flag-chip" data-cl-sum-type></span>
			<span class="mns-flag-chip" data-cl-sum-req hidden>الزامی</span>
			<button type="button" class="button-link" data-mns-cl-field-up>↑</button>
			<button type="button" class="button-link" data-mns-cl-field-down>↓</button>
			<button type="button" class="button-link" data-mns-cl-field-dup>کپی</button>
			<button type="button" class="button-link-delete" data-mns-cl-del-field aria-label="حذف"><span class="dashicons dashicons-trash" style="color:#b32d2e"></span></button>
		</summary>
		<input type="hidden" data-cl="key" value="" />
		<p>
			<label>نوع
				<select data-cl="type">
					<option value="check">تیک</option>
					<option value="choice">انتخاب یکی</option>
					<option value="multi">انتخاب چندتایی</option>
					<option value="number">عدد</option>
					<option value="text">متن کوتاه</option>
					<option value="note">توضیح چندخطی</option>
				</select>
			</label>
			<label>برچسب <input type="text" data-cl="label" class="regular-text" maxlength="120" /></label>
			<label><input type="checkbox" data-cl="required" /> الزامی</label>
		</p>
		<p><label>راهنما <input type="text" data-cl="help" class="regular-text" /></label></p>
		<div data-cl-box="options" hidden>
			<label>گزینه‌ها (هر خط یکی)<textarea data-cl="options" rows="3" class="large-text"></textarea></label>
			<label data-cl-box="normal">گزینه‌ی معمول <select data-cl="normal"></select></label>
		</div>
		<div data-cl-box="number" hidden>
			<label>واحد <input type="text" data-cl="unit" class="small-text" /></label>
			<label>حداقل مجاز <input type="number" data-cl="min" class="small-text" step="any" /></label>
			<label>حداکثر مجاز <input type="number" data-cl="max" class="small-text" step="any" /></label>
			<label>بازه‌ی معمول از <input type="number" data-cl="warn_min" class="small-text" step="any" /></label>
			<label>تا <input type="number" data-cl="warn_max" class="small-text" step="any" /></label>
		</div>
		<div data-cl-box="text" hidden>
			<label>حداکثر طول <input type="number" data-cl="max_len" class="small-text" value="200" /></label>
		</div>
		<p>
			<label>پیش‌پر از فرم سفارش
				<select data-cl="prefill">
					<option value="">—</option>
					<?php foreach ( $order_keys as $ok ) : ?>
						<option value="<?php echo esc_attr( (string) $ok ); ?>"><?php echo esc_html( (string) $ok ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</p>
	</details>
</template>
