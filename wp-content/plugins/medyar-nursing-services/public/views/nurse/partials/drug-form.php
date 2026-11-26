<?php
/**
 * The nurse's medicine form: used on its own page and, folded, on top of the checklist (same data).
 *
 * Styles: assets/css/nurse-checklist.css · behaviour: initNurseDrugLive() in assets/js/public.js.
 *
 * @var array  $ord         API order.
 * @var array  $steps_db    Execution steps.
 * @var string $code_q      Order code.
 * @var bool   $dr_embedded True inside the checklist page.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dr_status = (string) ( $ord['status'] ?? '' );
$dr_step   = isset( $steps_db['drug'] ) && is_array( $steps_db['drug'] ) ? $steps_db['drug'] : array();
$dr_done   = 'done' === (string) ( $dr_step['state'] ?? '' );
$dr_open   = ! $dr_done && in_array( $dr_status, MNS_Checklist::OPEN_STATUSES, true );
$dr_ended  = in_array( $dr_status, array( 'service_ended', 'needs_review' ), true );
$dr_s      = isset( $dr_step['sections'] ) && is_array( $dr_step['sections'] ) ? $dr_step['sections'] : array();
$dr_drugs  = isset( $dr_s['drugs'] ) && is_array( $dr_s['drugs'] ) ? $dr_s['drugs'] : array();
$dr_path   = (string) ( $dr_s['path'] ?? '' );
$dr_cons   = isset( $dr_s['consult'] ) && is_array( $dr_s['consult'] ) ? $dr_s['consult'] : null;
$dr_tries  = isset( $dr_s['attempts'] ) && is_array( $dr_s['attempts'] ) ? $dr_s['attempts'] : array();
$dr_phone  = preg_replace( '/\D+/', '', (string) MNS_Settings::get( 'support_phone' ) );

$dr_fa   = static function ( $v ): string {
	return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $v ) : (string) $v;
};
$dr_icon = static function ( string $name, string $class = '' ): void {
	echo mns_icon( $name, $class ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
};
$dr_nonce    = wp_create_nonce( 'wp_rest' );
$dr_file_url = static function ( int $fid ) use ( $dr_nonce ): string {
	return add_query_arg( '_wpnonce', $dr_nonce, rest_url( 'mns/v1/files/' . $fid ) );
};
$dr_make  = require __DIR__ . '/sheet-field.php';
$dr_field = $dr_make( ! $dr_open, $dr_fa, $dr_icon, $dr_file_url );
$dr_time  = static function ( string $utc ) use ( $dr_fa ): string {
	$ts = strtotime( $utc . ' UTC' );
	return $ts ? $dr_fa( ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( MNS_Time::TZ ) )->format( 'H:i' ) ) : '';
};

/* What the nurse must read before giving anything. */
$dr_info = array();
try {
	$dr_vm = MNS_Nurse_Orders_Api::view_model_for( get_current_user_id(), $code_q );
	foreach ( array_merge( (array) ( $dr_vm['patient_profile'] ?? array() ), (array) ( $dr_vm['essentials'] ?? array() ) ) as $chip ) {
		if ( ! empty( $chip['label'] ) ) {
			$dr_info[ (string) $chip['label'] ] = true;
		}
	}
} catch ( \Throwable $e ) {
	$dr_info = array();
}

/** One medicine; $i is its position, or «__i__» in the template the script copies. */
$dr_card = static function ( array $values, string $i ) use ( $dr_field, $dr_icon, $dr_open, $dr_fa ): void {
	?>
	<div class="mns-dr__drug" data-mns-dr-drug>
		<header class="mns-cl__sechead">
			<i aria-hidden="true"></i>
			<h3 data-mns-dr-title><?php echo esc_html( '__i__' === $i ? 'دارو' : 'داروی ' . $dr_fa( (int) $i + 1 ) ); ?></h3>
			<?php if ( $dr_open ) : ?>
				<button type="button" class="mns-cl__trash" data-mns-dr-remove aria-label="حذف دارو"><?php $dr_icon( 'trash' ); ?></button>
			<?php endif; ?>
		</header>
		<div class="mns-cl__items">
			<?php
			foreach ( MNS_Drug_Step::drug_fields() as $f ) {
				$dr_field( $f, $values, array(), 'd' . $i );
			}
			?>
		</div>
	</div>
	<?php
};
?>
<div
	class="mns-dr<?php echo $dr_embedded ? ' mns-dr--embedded' : ''; ?>"
	data-mns-dr
	data-rest="<?php echo esc_url( rest_url( 'mns/v1/nurse/orders/' . rawurlencode( $code_q ) . '/steps/drug' ) ); ?>"
	data-file-api="<?php echo esc_url( rest_url( 'mns/v1/nurse/orders/' . rawurlencode( $code_q ) . '/checklist-file' ) ); ?>"
	<?php echo $dr_open ? '' : 'data-readonly'; ?>
	data-done-url="<?php echo esc_url( add_query_arg( array( 'mns_order' => $code_q, 'mns_done' => 'drug' ), MNS_Pages::panel_url( 'nurse', 'order-view' ) ) ); ?>"
>
	<p class="mns-cl__guide mns-cl__guide--warn mns-dr__info">
		<?php $dr_icon( 'alert' ); ?>
		<span>
			<?php
			echo esc_html(
				$dr_info
					? 'اطلاعات ضروری بیمار: ' . implode( ' · ', array_keys( $dr_info ) )
					: 'حساسیت یا اطلاعات ضروری ثبت نشده است. پیش از دادن دارو از بیمار بپرسید.'
			);
			?>
		</span>
	</p>

	<?php if ( ! $dr_open && ! $dr_done ) : ?>
		<p class="mns-cl__empty"><?php echo esc_html( 'assigned' === $dr_status ? 'ثبت دارو با شروع خدمت فعال می‌شود.' : 'برای این سفارش دیگر نمی‌توان دارو ثبت کرد.' ); ?></p>
	<?php else : ?>
		<form class="mns-cl__form" data-mns-dr-form novalidate>
			<div class="mns-cl__sheet">
				<div data-mns-dr-list>
					<?php
					foreach ( array_values( $dr_drugs ) as $i => $d ) {
						$dr_card( (array) $d, (string) $i );
					}
					?>
				</div>
				<p class="mns-dr__none" data-mns-dr-none<?php echo $dr_drugs ? ' hidden' : ''; ?>>هنوز دارویی اضافه نشده است.</p>
				<?php if ( $dr_open ) : ?>
					<div class="mns-dr__addrow">
						<button type="button" class="mns-cl__btn mns-cl__btn--line" data-mns-dr-add><span>+ افزودن دارو</span></button>
					</div>
					<template data-mns-dr-template><?php $dr_card( array( 'status' => MNS_Drug_Step::GIVEN ), '__i__' ); ?></template>
				<?php endif; ?>

				<div data-mns-dr-approval hidden>
					<header class="mns-cl__sechead"><i aria-hidden="true"></i><h3>تأیید پزشک</h3></header>
					<div class="mns-cl__items">
						<p class="mns-cl__guide"><?php $dr_icon( 'info' ); ?><span data-mns-dr-needing></span></p>
						<div class="mns-cl__item mns-cl__field" data-mns-dr-path>
							<span class="mns-cl__lab"><span class="mns-cl__lab-t">بیمار نسخهٔ این داروها را دارد؟</span></span>
							<div class="mns-cl__opts mns-cl__opts--2" style="--mns-cl-n:2" role="group">
								<?php foreach ( MNS_Drug_Step::PATHS as $pk => $pl ) : ?>
									<label class="mns-cl__opt"><input type="radio" name="mns-dr-path" value="<?php echo esc_attr( $pk ); ?>"<?php checked( $dr_path, $pk ); ?><?php echo ( ! $dr_open || $dr_cons ) ? ' disabled' : ''; ?>><span><?php echo esc_html( $pl ); ?></span></label>
								<?php endforeach; ?>
							</div>
						</div>

						<div data-mns-dr-rx hidden>
							<?php
							$dr_field(
								array( 'key' => 'rx_photos', 'type' => 'photo', 'label' => 'عکس نسخه', 'help' => 'فقط نسخه را عکس بگیرید.', 'required' => true, 'max_count' => MNS_Drug_Step::RX_PHOTOS ),
								$dr_s,
								array(),
								'rx'
							);
							$dr_field(
								array( 'key' => 'rx_doctor', 'type' => 'text', 'label' => 'نام پزشک', 'help' => '', 'required' => false, 'max_len' => 100 ),
								$dr_s,
								array(),
								'rx'
							);
							?>
						</div>

						<div class="mns-cl__item mns-cl__field" data-mns-dr-consult hidden>
							<span class="mns-cl__lab"><span class="mns-cl__lab-t">مشاورهٔ تلفنی با پزشک</span></span>
							<?php foreach ( $dr_tries as $try ) : ?>
								<p class="mns-dr__try">تماس بی‌پاسخ، ساعت <?php echo esc_html( $dr_time( (string) $try ) ); ?></p>
							<?php endforeach; ?>
							<div data-mns-dr-log></div>
							<p class="mns-dr__result<?php echo $dr_cons && 'denied' === $dr_cons['result'] ? ' is-denied' : ''; ?>" data-mns-dr-result<?php echo $dr_cons ? '' : ' hidden'; ?>>
								<?php if ( $dr_cons ) : ?>
									<b>نتیجه: <?php echo esc_html( MNS_Drug_Step::RESULTS[ $dr_cons['result'] ] ?? '' ); ?></b>
									<small>ثبت در ساعت <?php echo esc_html( $dr_time( (string) $dr_cons['at'] ) ); ?><?php echo '' !== (string) $dr_cons['note'] ? ' · ' . esc_html( (string) $dr_cons['note'] ) : ''; ?></small>
									<?php if ( 'denied' === $dr_cons['result'] ) : ?>
										<small>دارو نباید داده شود. پشتیبانی با شما تماس می‌گیرد.</small>
									<?php endif; ?>
								<?php endif; ?>
							</p>
							<?php if ( $dr_open && ! $dr_cons ) : ?>
								<div data-mns-dr-register-box>
									<?php if ( $dr_phone ) : ?>
										<a class="mns-cl__btn mns-cl__btn--line mns-dr__call" href="tel:<?php echo esc_attr( $dr_phone ); ?>"><?php $dr_icon( 'phone' ); ?><span>تماس با پشتیبانی پزشکی <bdi dir="ltr"><?php echo esc_html( $dr_fa( $dr_phone ) ); ?></bdi></span></a>
									<?php endif; ?>
									<div class="mns-cl__opts mns-cl__opts--3" style="--mns-cl-n:3" role="group" aria-label="نتیجهٔ مشاوره">
										<?php foreach ( MNS_Drug_Step::RESULTS as $rk => $rl ) : ?>
											<label class="mns-cl__opt"><input type="radio" name="mns-dr-result" value="<?php echo esc_attr( $rk ); ?>"><span><?php echo esc_html( $rl ); ?></span></label>
										<?php endforeach; ?>
									</div>
									<input type="text" class="arp-field-block__control mns-dr__cnote" maxlength="300" autocomplete="off" aria-label="توضیح پزشک" placeholder="توضیح پزشک (اختیاری)" data-mns-dr-cnote>
									<p class="mns-dr__hint">«تأیید شد» و «تأیید نشد» بعد از ثبت تغییر نمی‌کنند.</p>
									<button type="button" class="mns-cl__btn mns-cl__btn--primary mns-dr__reg" data-mns-dr-register><span>ثبت نتیجهٔ مشاوره</span></button>
								</div>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>

			<div class="mns-cl__bar mns-dr__bar">
				<?php if ( $dr_open ) : ?>
					<div class="mns-cl__main" data-mns-dr-main>
						<div class="mns-cl__stat">
							<span class="mns-cl__status" data-mns-dr-status role="status" aria-live="polite"></span>
							<?php if ( ! $dr_ended ) : ?>
								<span>ثبت نهایی دارو بعد از پایان خدمت ممکن است.</span>
							<?php endif; ?>
							<span class="mns-cl__tag" data-mns-dr-save hidden></span>
						</div>
						<div class="<?php echo $dr_ended ? 'mns-cl__two' : 'mns-dr__one'; ?>">
							<button type="button" class="mns-cl__btn mns-cl__btn--line" data-mns-dr-draft><span>ذخیرهٔ دارو</span></button>
							<?php if ( $dr_ended ) : ?>
								<button type="button" class="mns-cl__btn mns-cl__btn--primary" data-mns-dr-final><span>ثبت نهایی دارو</span></button>
							<?php endif; ?>
						</div>
					</div>
					<div class="mns-cl__confirm" data-mns-dr-confirm hidden>
						<p class="mns-cl__q"><b data-mns-dr-confirm-q></b><small>بعد از ثبت، دیگر قابل ویرایش نیست.</small></p>
						<p class="mns-cl__status" data-mns-dr-confirm-status role="alert"></p>
						<div class="mns-cl__two">
							<button type="button" class="mns-cl__btn" data-mns-dr-no><span>انصراف</span></button>
							<button type="button" class="mns-cl__btn mns-cl__btn--primary" data-mns-dr-yes><span>بله، ثبت شود</span></button>
						</div>
					</div>
				<?php endif; ?>
				<p class="mns-cl__closed is-done" data-mns-dr-closed<?php echo $dr_done ? '' : ' hidden'; ?>><?php $dr_icon( 'check' ); ?>مرحلهٔ دارو ثبت نهایی شده است.</p>
			</div>
		</form>
	<?php endif; ?>
</div>
