<?php
/**
 * Live nurse end-of-visit report: the same sheet as the checklist, submitted once after the service ended.
 *
 * Styles: assets/css/nurse-checklist.css · behaviour: initNurseChecklistLive() in assets/js/public.js.
 *
 * @var array  $ord      API order.
 * @var int    $oid      Order id.
 * @var array  $steps_db Execution steps.
 * @var string $code_q   Order code.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

MNS_UI::boot_icons();

$status   = (string) ( $ord['status'] ?? '' );
$rp_step  = isset( $steps_db['report'] ) && is_array( $steps_db['report'] ) ? $steps_db['report'] : array();
$locked   = 'done' === (string) ( $rp_step['state'] ?? '' );
$ended    = in_array( $status, array( 'service_ended', 'needs_review' ), true );
$open     = ! $locked && $ended;
$disabled = ! $open;
$values   = isset( $rp_step['sections']['values'] ) && is_array( $rp_step['sections']['values'] ) ? $rp_step['sections']['values'] : array();

$fa = static function ( $v ): string {
	return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $v ) : (string) $v;
};
$icon = static function ( string $name, string $class = '' ): void {
	echo mns_icon( $name, $class ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
};
$file_nonce = wp_create_nonce( 'wp_rest' );
$file_url   = static function ( int $fid ) use ( $file_nonce ): string {
	return add_query_arg( '_wpnonce', $file_nonce, rest_url( 'mns/v1/files/' . $fid ) );
};
$make_field   = require __DIR__ . '/sheet-field.php';
$render_field = $make_field( $disabled, $fa, $icon, $file_url );

$back_url = add_query_arg( array( 'mns_order' => $code_q ), MNS_Pages::panel_url( 'nurse', 'order-view' ) );
$rest_url = rest_url( 'mns/v1/nurse/orders/' . rawurlencode( $code_q ) . '/steps/report' );
$file_api = rest_url( 'mns/v1/nurse/orders/' . rawurlencode( $code_q ) . '/checklist-file' );
?>
<div
	class="mns-cl<?php echo $locked ? ' is-locked' : ''; ?><?php echo $disabled ? ' is-readonly' : ''; ?>"
	data-mns-cl
	data-payload="report"
	data-unsaved="ثبت‌نشده"
	data-rest="<?php echo esc_url( $rest_url ); ?>"
	data-file-api="<?php echo esc_url( $file_api ); ?>"
	data-done-url="<?php echo esc_url( add_query_arg( 'mns_done', 'report', $back_url ) ); ?>"
>
	<p class="mns-breadcrumb mns-cl__back">
		<a href="<?php echo esc_url( $back_url ); ?>">
			<span class="mns-breadcrumb__icon" aria-hidden="true"><?php $icon( 'chevron', 'mns-icon--dir' ); ?></span>
			بازگشت به سفارش
		</a>
	</p>

	<header class="arp-refs__head mns-cl__head">
		<div class="arp-refs__intro">
			<h1 class="arp-refs__title"><span class="arp-refs__title-icon" aria-hidden="true"><?php $icon( 'report' ); ?></span><span class="arp-refs__title-text">گزارش پایان خدمت</span></h1>
			<p class="arp-refs__lead"><?php echo esc_html( (string) ( $ord['service'] ?? '' ) ); ?> · کد <?php echo esc_html( $fa( $code_q ) ); ?></p>
		</div>
	</header>

	<?php if ( ! $ended && ! $locked ) : ?>
		<div class="mns-cl__empty">
			<p>گزارش بعد از «پایان خدمت» باز می‌شود. از صفحه‌ی سفارش خدمت را به پایان برسانید.</p>
			<a class="mns-cl__btn mns-cl__btn--primary" href="<?php echo esc_url( $back_url ); ?>">بازگشت به سفارش</a>
		</div>
	<?php else : ?>
		<form class="mns-cl__form" data-mns-cl-form novalidate>
			<?php if ( $open ) : ?>
				<div class="mns-cl__quick">
					<p><b>مراجعه عادی بود؟</b><small>کامل انجام شد، بدون مشکل، بیمار پایدار و بدون پیگیری</small></p>
					<button type="button" class="mns-cl__btn mns-cl__btn--line mns-cl__btn--sm" data-mns-cl-normal-all>بله، همه عادی</button>
				</div>
			<?php endif; ?>

			<div class="mns-cl__sheet">
				<div class="mns-cl__svc" data-mns-cl-service="report">
					<?php foreach ( MNS_Report_Form::steps_for_order( (int) $oid ) as $i => $st ) : ?>
						<section class="mns-cl__sec" data-mns-cl-sec data-title="<?php echo esc_attr( (string) $st['title'] ); ?>">
							<header class="mns-cl__sechead">
								<i aria-hidden="true"></i>
								<h3><?php echo esc_html( (string) $st['title'] ); ?></h3>
								<span class="mns-cl__tag" data-mns-cl-count hidden></span>
							</header>
							<div class="mns-cl__items">
								<?php
								foreach ( $st['fields'] as $f ) {
									$f['hidden'] = ! MNS_Report_Form::visible( $f, $values );
									$render_field( $f, $values, array(), 'r-' . $i );
								}
								?>
							</div>
						</section>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="mns-cl__bar" data-mns-cl-bar>
				<?php if ( $open ) : ?>
					<div class="mns-cl__main" data-mns-cl-main>
						<div class="mns-cl__track" data-mns-cl-track></div>
						<div class="mns-cl__stat">
							<span class="mns-cl__status" data-mns-cl-status role="status" aria-live="polite"></span>
							<span data-mns-cl-total></span>
							<span class="mns-cl__tag" data-mns-cl-save hidden></span>
						</div>
						<button type="button" class="mns-cl__btn mns-cl__btn--primary mns-cl__btn--wide" data-mns-cl-final><span>ثبت نهایی گزارش</span></button>
					</div>
					<div class="mns-cl__confirm" data-mns-cl-confirm hidden>
						<p class="mns-cl__q"><b>گزارش ثبت نهایی شود؟</b><small>بعد از ثبت، دیگر قابل ویرایش نیست.</small></p>
						<p class="mns-cl__status" data-mns-cl-confirm-status role="alert"></p>
						<div class="mns-cl__two">
							<button type="button" class="mns-cl__btn" data-mns-cl-no><span>انصراف</span></button>
							<button type="button" class="mns-cl__btn mns-cl__btn--primary" data-mns-cl-yes><span>بله، ثبت شود</span></button>
						</div>
					</div>
				<?php else : ?>
					<p class="mns-cl__closed is-done">
						<?php $icon( 'check' ); ?>
						<?php echo esc_html( 'needs_review' === $status ? 'گزارش ثبت شد و سفارش برای بررسی نزد پشتیبانی است.' : 'گزارش ثبت شده و فقط خواندنی است.' ); ?>
					</p>
					<a class="mns-cl__btn mns-cl__btn--primary" href="<?php echo esc_url( $back_url ); ?>">بازگشت به سفارش</a>
				<?php endif; ?>
			</div>
		</form>
	<?php endif; ?>
</div>
