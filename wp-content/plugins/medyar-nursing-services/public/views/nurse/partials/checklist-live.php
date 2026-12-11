<?php
/**
 * Live nurse checklist: one continuous sheet, every section open, progress and actions in a bar at the bottom.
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
$cl_step  = isset( $steps_db['checklist'] ) && is_array( $steps_db['checklist'] ) ? $steps_db['checklist'] : array();
$locked   = 'done' === (string) ( $cl_step['state'] ?? 'todo' );
$open     = ! $locked && in_array( $status, MNS_Checklist::OPEN_STATUSES, true );
$disabled = ! $open;
$groups   = isset( $ord['checklist_groups'] ) && is_array( $ord['checklist_groups'] ) ? $ord['checklist_groups'] : array();
$by_svc   = isset( $cl_step['by_service'] ) && is_array( $cl_step['by_service'] ) ? $cl_step['by_service'] : array();
$tpl_snap = isset( $cl_step['tpl'] ) && is_array( $cl_step['tpl'] ) ? $cl_step['tpl'] : array();
$notes    = (string) ( $cl_step['notes'] ?? '' );

$fa = static function ( $v ): string {
	return class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $v ) : (string) $v;
};
$icon = static function ( string $name, string $class = '' ): void {
	echo mns_icon( $name, $class ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
};

/* What the screen shows, per service: the saved snapshot wins over today's template. */
$services  = array();
$has_note  = false;
$sec_count = 0;
$asked     = array(); // shared items an earlier service of this order already asks.
foreach ( $groups as $g ) {
	$sid       = (string) (int) ( $g['service_id'] ?? 0 );
	$use_steps = MNS_Checklist::supported_steps(
		isset( $tpl_snap[ $sid ]['steps'] ) && is_array( $tpl_snap[ $sid ]['steps'] ) ? $tpl_snap[ $sid ]['steps'] : (array) ( $g['steps'] ?? array() )
	);
	foreach ( $services as $earlier ) {
		if ( $earlier['id'] === $sid ) {
			continue 2; // the same service twice has one checklist.
		}
	}
	$use_steps = MNS_Checklist::once_per_order( $use_steps, $asked );
	if ( ! $use_steps ) {
		continue;
	}
	foreach ( $use_steps as $st ) {
		foreach ( $st['fields'] as $f ) {
			if ( 'note' === (string) ( $f['type'] ?? '' ) ) {
				$has_note = true;
			}
		}
	}
	$sec_count += count( $use_steps );
	$services[] = array(
		'id'    => $sid,
		'name'  => (string) ( $g['name'] ?? '' ) . ( ! empty( $g['is_extra'] ) ? ' — مورد اضافه' : '' ),
		'steps' => $use_steps,
		'vals'  => isset( $by_svc[ $sid ]['values'] ) && is_array( $by_svc[ $sid ]['values'] ) ? $by_svc[ $sid ]['values'] : array(),
		'ack'   => isset( $by_svc[ $sid ]['warn_ack'] ) && is_array( $by_svc[ $sid ]['warn_ack'] ) ? $by_svc[ $sid ]['warn_ack'] : array(),
	);
}

$file_nonce = wp_create_nonce( 'wp_rest' );
$file_url   = static function ( int $fid ) use ( $file_nonce ): string {
	return add_query_arg( '_wpnonce', $file_nonce, rest_url( 'mns/v1/files/' . $fid ) );
};

$make_field   = require __DIR__ . '/sheet-field.php';
$render_field = $make_field( $disabled, $fa, $icon, $file_url );

$back_url = add_query_arg( array( 'mns_order' => $code_q ), MNS_Pages::panel_url( 'nurse', 'order-view' ) );
$rest_url = rest_url( 'mns/v1/nurse/orders/' . rawurlencode( $code_q ) . '/steps/checklist' );
$file_api = rest_url( 'mns/v1/nurse/orders/' . rawurlencode( $code_q ) . '/checklist-file' );
?>
<div
	class="mns-cl<?php echo $locked ? ' is-locked' : ''; ?><?php echo $disabled ? ' is-readonly' : ''; ?>"
	data-mns-cl
	data-rest="<?php echo esc_url( $rest_url ); ?>"
	data-file-api="<?php echo esc_url( $file_api ); ?>"
	data-done-url="<?php echo esc_url( add_query_arg( 'mns_done', 'checklist', $back_url ) ); ?>"
>
	<p class="mns-breadcrumb mns-cl__back">
		<a href="<?php echo esc_url( $back_url ); ?>">
			<span class="mns-breadcrumb__icon" aria-hidden="true"><?php $icon( 'chevron', 'mns-icon--dir' ); ?></span>
			بازگشت به سفارش
		</a>
	</p>

	<header class="arp-refs__head mns-cl__head">
		<div class="arp-refs__intro">
			<h1 class="arp-refs__title"><span class="arp-refs__title-icon" aria-hidden="true"><?php $icon( 'checklist' ); ?></span><span class="arp-refs__title-text">چک‌لیست خدمت</span></h1>
			<p class="arp-refs__lead"><?php echo esc_html( (string) ( $ord['service'] ?? '' ) ); ?> · کد <?php echo esc_html( $fa( $code_q ) ); ?></p>
		</div>
	</header>

	<?php if ( $oid && MNS_Order_Items::needs_drug( (int) $oid ) ) : ?>
		<?php
		$dr_state = (string) ( $steps_db['drug']['state'] ?? '' );
		$dr_shown = isset( $_GET['mns_drug'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<section class="mns-dr-fold">
			<button type="button" class="mns-dr-fold__head" data-mns-dr-toggle aria-expanded="<?php echo $dr_shown ? 'true' : 'false'; ?>" aria-controls="mns-dr-fold">
				<span class="mns-dr-fold__ico" aria-hidden="true"><?php $icon( 'pill' ); ?></span>
				<span class="mns-dr-fold__text"><b>ثبت دارو</b><small>مشاوره با پزشک پیش از دادن دارو</small></span>
				<span class="mns-cl__tag<?php echo 'done' === $dr_state ? ' is-ok' : ''; ?>"><?php echo esc_html( 'done' === $dr_state ? 'ثبت‌شده' : ( 'draft' === $dr_state ? 'پیش‌نویس' : 'شروع‌نشده' ) ); ?></span>
				<span class="mns-dr-fold__chev" aria-hidden="true"><?php $icon( 'chevron-down' ); ?></span>
			</button>
			<div id="mns-dr-fold" data-mns-dr-fold<?php echo $dr_shown ? '' : ' hidden'; ?>>
				<?php
				$dr_embedded = true;
				require __DIR__ . '/drug-form.php';
				?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! $services ) : ?>
		<p class="mns-cl__empty">چک‌لیستی برای این سفارش تعریف نشده است.</p>
	<?php else : ?>
		<form class="mns-cl__form" data-mns-cl-form novalidate>
			<div class="mns-cl__sheet">
				<?php foreach ( $services as $si => $svc ) : ?>
					<div class="mns-cl__svc" data-mns-cl-service="<?php echo esc_attr( $svc['id'] ); ?>">
						<?php if ( count( $services ) > 1 ) : ?>
							<h2 class="mns-cl__svcname"><?php echo esc_html( $svc['name'] ); ?></h2>
						<?php endif; ?>
						<?php
						foreach ( $svc['steps'] as $i => $st ) :
							$has_normal = false;
							foreach ( $st['fields'] as $f ) {
								if ( isset( $f['normal'] ) && '' !== (string) $f['normal'] ) {
									$has_normal = true;
								}
							}
							$title = (string) ( $st['title'] ?? '' );
							?>
							<section class="mns-cl__sec" data-mns-cl-sec data-title="<?php echo esc_attr( $title ); ?>">
								<header class="mns-cl__sechead">
									<i aria-hidden="true"></i>
									<h3><?php echo esc_html( $title ); ?></h3>
									<?php if ( $has_normal && ! $disabled ) : ?>
										<button type="button" class="mns-cl__btn mns-cl__btn--line mns-cl__btn--sm" data-mns-cl-normal>همه عادی</button>
									<?php endif; ?>
									<span class="mns-cl__tag" data-mns-cl-count hidden></span>
								</header>
								<div class="mns-cl__items">
									<?php
									foreach ( $st['fields'] as $f ) {
										$render_field( $f, $svc['vals'], $svc['ack'], $si . '-' . $i );
									}
									?>
								</div>
							</section>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>

				<?php
				$bought = MNS_Pricing::clean_consumables( $cl_step['consumables'] ?? array() );
				if ( ! $disabled || $bought ) :
					$row_html = static function ( array $row ) use ( $disabled, $fa, $icon ): void {
						?>
						<li class="mns-cl__buy" data-mns-cl-buy>
							<input type="text" class="arp-field-block__control" maxlength="80" autocomplete="off" aria-label="نام قلم" placeholder="نام قلم؛ مثلاً سرنگ" data-mns-cl-buy-name value="<?php echo esc_attr( (string) ( $row['name'] ?? '' ) ); ?>"<?php disabled( $disabled ); ?>>
							<span class="arp-field-block__control mns-cl__buy-amount">
								<input type="text" inputmode="numeric" maxlength="12" autocomplete="off" aria-label="مبلغ به تومان" placeholder="مبلغ" data-mns-cl-buy-amount value="<?php echo esc_attr( ! empty( $row['amount'] ) ? $fa( number_format( (int) $row['amount'] ) ) : '' ); ?>"<?php disabled( $disabled ); ?>>
								<span class="mns-cl__unit">تومان</span>
							</span>
							<?php if ( ! $disabled ) : ?>
								<button type="button" class="mns-cl__trash" data-mns-cl-buy-remove aria-label="حذف قلم"><?php $icon( 'trash' ); ?></button>
							<?php endif; ?>
							<textarea class="arp-field-block__control mns-cl__buy-note" rows="2" maxlength="500" aria-label="توضیح قلم" placeholder="دقیقاً چه بود و برای چه استفاده شد؟" data-mns-cl-buy-note<?php disabled( $disabled ); ?>><?php echo esc_textarea( (string) ( $row['note'] ?? '' ) ); ?></textarea>
						</li>
						<?php
					};
					?>
					<section class="mns-cl__bought">
						<header class="mns-cl__sechead"><i aria-hidden="true"></i><h3>اقلام مصرفی که خودتان تهیه کردید</h3></header>
						<ul class="mns-cl__buys" data-mns-cl-buys>
							<?php array_map( $row_html, $bought ); ?>
						</ul>
						<?php if ( ! $disabled ) : ?>
							<div class="mns-cl__buy-add">
								<button type="button" class="mns-cl__btn mns-cl__btn--line" data-mns-cl-buy-add><span>+ افزودن قلم</span></button>
							</div>
							<template data-mns-cl-buy-template><?php $row_html( array() ); ?></template>
						<?php endif; ?>
					</section>
				<?php endif; ?>

				<?php if ( ! $has_note || '' !== $notes ) : ?>
					<div class="mns-cl__item mns-cl__field mns-cl__general">
						<span class="mns-cl__lab">
							<label class="mns-cl__lab-t" for="mns-cl-notes"><?php echo $has_note ? 'یادداشت' : 'مشاهدات و توضیحات'; ?></label>
							<small class="mns-cl__opttag">اختیاری</small>
						</span>
						<textarea class="arp-field-block__control" id="mns-cl-notes" data-mns-cl-notes rows="3" maxlength="1000" <?php disabled( $disabled ); ?>><?php echo esc_textarea( $notes ); ?></textarea>
					</div>
				<?php endif; ?>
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
						<div class="mns-cl__two">
							<button type="button" class="mns-cl__btn mns-cl__btn--line" data-mns-cl-draft><span>ذخیره‌ی پیش‌نویس</span></button>
							<button type="button" class="mns-cl__btn mns-cl__btn--primary" data-mns-cl-final><span>ثبت نهایی</span></button>
						</div>
					</div>
					<div class="mns-cl__confirm" data-mns-cl-confirm hidden>
						<p class="mns-cl__q"><b>چک‌لیست ثبت نهایی شود؟</b><small>بعد از ثبت، دیگر قابل ویرایش نیست.</small></p>
						<p class="mns-cl__status" data-mns-cl-confirm-status role="alert"></p>
						<div class="mns-cl__two">
							<button type="button" class="mns-cl__btn" data-mns-cl-no><span>انصراف</span></button>
							<button type="button" class="mns-cl__btn mns-cl__btn--primary" data-mns-cl-yes><span>بله، ثبت شود</span></button>
						</div>
					</div>
				<?php else : ?>
					<p class="mns-cl__closed<?php echo $locked ? ' is-done' : ''; ?>">
						<?php
						$icon( $locked ? 'check' : 'lock' );
						if ( $locked ) {
							echo esc_html( 'چک‌لیست ثبت نهایی شده و فقط خواندنی است.' );
						} elseif ( 'assigned' === $status ) {
							echo esc_html( 'چک‌لیست با شروع خدمت فعال می‌شود.' );
						} else {
							echo esc_html( 'برای این سفارش دیگر نمی‌توان چک‌لیست ثبت کرد.' );
						}
						?>
					</p>
					<a class="mns-cl__btn mns-cl__btn--primary" href="<?php echo esc_url( $back_url ); ?>">بازگشت به سفارش</a>
				<?php endif; ?>
			</div>
		</form>
	<?php endif; ?>
</div>
