<?php
/**
 * Operational admin dashboard (T-H.6).
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$stats         = MNS_Admin_Stats::bubbles();
$unpaid        = MNS_Admin_Stats::unpaid_totals();
$near_un       = MNS_Admin_Stats::unassigned_near_start_count();
$slots         = MNS_Admin_Ui::slot_options();
$board         = MNS_Admin_Stats::today_board_slots();
$waiting       = MNS_Admin_Stats::hydrate_orders( MNS_Admin_Stats::unassigned( 8 ) );
$recent        = MNS_Admin_Stats::hydrate_orders( MNS_Admin_Stats::recent_orders( 8 ) );
$chart_metrics = array(
	'revenue' => array( 'label' => 'درآمد پرداخت‌شده', 'unit' => 'تومان' ),
	'orders'  => array( 'label' => 'سفارش ثبت‌شده', 'unit' => 'سفارش' ),
);
$chart_metric  = isset( $_GET['chart'] ) ? sanitize_key( wp_unslash( (string) $_GET['chart'] ) ) : 'revenue'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$chart_metric  = isset( $chart_metrics[ $chart_metric ] ) ? $chart_metric : 'revenue';
$chart_short   = static function ( array $days ): array {
	foreach ( $days as $i => $day ) {
		$days[ $i ]['label'] = MNS_Admin_Ui::chart_label( (string) $day['label'] );
	}
	return $days;
};
$chart         = $chart_short( MNS_Admin_Stats::chart_daily_14() );
$chart_prev    = $chart_short( MNS_Admin_Stats::chart_daily_14( 1 ) );
$alerts        = MNS_Admin_Stats::ops_alerts();
$unassigned_m  = (int) MNS_Settings::get( 'admin_alert_unassigned_min' );
if ( $unassigned_m <= 0 ) {
	$unassigned_m = 120;
}

$near_meta = $near_un > 0
	? MNS_Admin_Ui::fa_n( $near_un ) . ' سفارش تا ' . MNS_Admin_Ui::fa_n( $unassigned_m ) . ' دقیقه‌ی دیگر شروع می‌شود'
	: ( $stats['unassigned'] ? 'هیچ‌کدام به‌زودی شروع نمی‌شود' : 'صف خالی است' );

// One stat-card component for every screen (MNS_Admin_Ui::stats); colour only when a number needs attention.
$kpis = array(
	array(
		'label' => 'سفارش‌های امروز',
		'value' => MNS_Admin_Ui::fa_n( $stats['today'] ),
		'meta'  => MNS_Admin_Ui::fa_n( $stats['in_progress'] ) . ' در حال انجام',
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'view' => 'today' ) ),
	),
	array(
		'label' => 'بدون پرستار',
		'value' => MNS_Admin_Ui::fa_n( $stats['unassigned'] ),
		'meta'  => $near_meta,
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ),
		'tone'  => $near_un > 0 ? 'danger' : ( $stats['unassigned'] ? 'warn' : 'neutral' ),
	),
	array(
		'label' => 'نیازمند بررسی',
		'value' => MNS_Admin_Ui::fa_n( $stats['needs_review'] ),
		'meta'  => $stats['needs_review'] ? 'منتظر بازبینی پشتیبانی' : 'موردی نیست',
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'view' => 'needs_review' ) ),
		'tone'  => $stats['needs_review'] ? 'warn' : 'neutral',
	),
	array(
		'label' => 'پرداخت‌نشده',
		'value' => MNS_Admin_Ui::money_num( $unpaid['amount'] ),
		'unit'  => 'تومان',
		'meta'  => MNS_Admin_Ui::fa_n( $unpaid['count'] ) . ' فاکتور باز',
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 'view' => 'unpaid' ) ),
		'tone'  => $unpaid['count'] > 0 ? 'danger' : 'neutral',
	),
	array(
		'label' => 'عضویت در انتظار',
		'value' => MNS_Admin_Ui::fa_n( $stats['nurses_pending'] ),
		'meta'  => $stats['nurses_pending'] ? 'منتظر بررسی مدارک' : 'صف خالی است',
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_status' => 'pending' ) ),
		'tone'  => $stats['nurses_pending'] ? 'warn' : 'neutral',
	),
);

MNS_Admin_Ui::header(
	'پیشخوان عملیاتی',
	array(
		array( 'label' => 'سفارش تلفنی', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL ) ),
		array( 'label' => 'همه‌ی سفارش‌ها', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ),
	)
);
?>
	<?php if ( $alerts ) : ?>
		<div class="notice notice-warning inline mns-alerts" role="region" aria-label="هشدارهای عملیاتی">
			<p>
				<span class="mns-alerts__title">نیازمند توجه:</span>
				<?php foreach ( $alerts as $alert ) : ?>
					<a class="mns-alerts__item mns-alerts__item--<?php echo esc_attr( $alert['tone'] ); ?>" href="<?php echo esc_url( $alert['url'] ); ?>"><strong><?php echo esc_html( MNS_Admin_Ui::fa_n( (int) $alert['count'] ) ); ?></strong> <?php echo esc_html( $alert['label'] ); ?></a>
				<?php endforeach; ?>
			</p>
		</div>
	<?php else : ?>
		<div class="notice notice-success inline mns-alerts"><p>همه‌چیز مرتب است؛ هشداری نیست.</p></div>
	<?php endif; ?>

	<?php
	if ( class_exists( 'MNS_Release_Alerts', true ) ) {
		MNS_Release_Alerts::render_box(); // nurses who gave an order back, until marked as seen.
	}
	?>

	<?php MNS_Admin_Ui::stats( $kpis ); ?>

	<div class="postbox mns-box mns-today-board">
		<div class="postbox-header">
			<h2>بورد امروز</h2>
			<a class="mns-box__link" href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'view' => 'today' ) ) ); ?>">رصد امروز</a>
		</div>
		<div class="inside">
			<?php if ( ! $slots ) : ?>
				<?php MNS_Admin_Ui::empty_state( 'بازه‌ای در تنظیمات فعال نیست.', 'dashicons-clock' ); ?>
			<?php else : ?>
				<div class="mns-today-board__cols">
					<?php foreach ( $slots as $slot_id => $slot_label ) : ?>
						<?php
						$col_orders = $board[ $slot_id ] ?? array();
						?>
						<div class="mns-today-board__col">
							<div class="mns-today-board__head">
								<strong><?php echo esc_html( $slot_label ); ?></strong>
								<?php echo MNS_Admin_Ui::count_pill( count( $col_orders ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</div>
							<?php if ( ! $col_orders ) : ?>
								<p class="mns-today-board__empty">خالی</p>
							<?php else : ?>
								<ul class="mns-today-board__list">
									<?php foreach ( $col_orders as $row ) : ?>
										<?php
										$chip   = MNS_Admin_Stats::board_chip( $row );
										$detail = MNS_Admin_Ui::url(
											MNS_Admin_Menu::SLUG_MONITOR,
											array(
												'action' => 'view',
												'id'     => (int) $row['id'],
											)
										);
										$phone  = (string) ( $row['contact_phone'] ?? '' );
										$tel    = preg_replace( '/\D+/', '', $phone );
										$name   = MNS_Admin_Ui::display_person_name( (string) ( $row['patient_name'] ?? '' ) );
										$svc    = (string) ( $row['service_name'] ?? '' );
										?>
										<li class="mns-today-board__card">
												<a class="mns-today-board__main" href="<?php echo esc_url( $detail ); ?>">
													<span class="mns-today-board__top">
														<strong><?php echo esc_html( MNS_Admin_Ui::code( $row['code'] ) ); ?></strong>
														<span class="mns-chip mns-chip--<?php echo esc_attr( $chip['tone'] ); ?>"><?php echo esc_html( $chip['label'] ); ?></span>
													</span>
													<span class="mns-today-board__name"><?php echo esc_html( $name ); ?></span>
													<span class="mns-muted"><?php echo esc_html( $svc ? $svc : '—' ); ?></span>
												</a>
												<?php if ( $phone ) : ?>
													<a class="mns-today-board__tel" href="tel:<?php echo esc_attr( is_string( $tel ) ? $tel : $phone ); ?>" title="تماس با بیمار"><span class="dashicons dashicons-phone" aria-hidden="true"></span><bdi><?php echo esc_html( MNS_Admin_Ui::phone( $phone ) ); ?></bdi></a>
												<?php endif; ?>
											</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<div class="mns-grid mns-grid--stack">
		<div class="postbox mns-box">
			<div class="postbox-header">
				<h2>صف بدون تخصیص</h2>
				<a class="mns-box__link" href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ) ); ?>">مشاهده همه</a>
			</div>
			<div class="inside">
				<?php if ( ! $waiting ) : ?>
					<?php MNS_Admin_Ui::empty_state( 'همه سفارش‌ها تخصیص یافته‌اند.' ); ?>
				<?php else : ?>
					<table class="widefat striped mns-compact">
						<thead>
							<tr>
								<th>کد</th>
								<th>بیمار</th>
								<th>خدمت</th>
								<th>زمان</th>
								<th>محل</th>
								<th><span class="screen-reader-text">اقدام</span></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $waiting as $r ) : ?>
							<?php
							$detail = MNS_Admin_Ui::url(
								MNS_Admin_Menu::SLUG_MONITOR,
								array(
									'action' => 'view',
									'id'     => (int) $r['id'],
								)
							);
							$phone = (string) ( $r['contact_phone'] ?? '' );
							?>
							<tr>
								<td>
									<a href="<?php echo esc_url( $detail ); ?>"><strong><?php echo esc_html( MNS_Admin_Ui::code( $r['code'] ) ); ?></strong></a>
								</td>
								<td><?php echo esc_html( MNS_Admin_Ui::display_person_name( (string) ( $r['patient_name'] ?? '' ) ) ); ?></td>
								<td><?php echo esc_html( (string) ( $r['service_name'] ?? '—' ) ); ?></td>
								<td class="mns-nowrap"><?php echo esc_html( MNS_Admin_Ui::service_day( (string) $r['service_date'] ) . ' · ' . MNS_Admin_Ui::slot_label( (string) $r['slot_id'] ) ); ?></td>
								<td><?php echo esc_html( MNS_Admin_Ui::area_label( (string) ( $r['province_code'] ?? '' ), (int) ( $r['city_id'] ?? 0 ), (int) ( $r['district_no'] ?? 0 ) ) ); ?></td>
								<td class="mns-row-actions">
									<?php if ( $phone ) : ?>
										<a class="button button-small mns-call-btn" href="tel:<?php echo esc_attr( (string) preg_replace( '/[^0-9+]/', '', MNS_Format::to_latin_digits( $phone ) ) ); ?>"><span class="dashicons dashicons-phone" aria-hidden="true"></span><span>تماس</span><bdi dir="ltr"><?php echo esc_html( MNS_Admin_Ui::phone( $phone ) ); ?></bdi></a>
									<?php endif; ?>
									<a class="button button-small" href="<?php echo esc_url( $detail ); ?>">پیگیری</a>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>

		<div class="postbox mns-box">
			<div class="postbox-header">
				<h2>آخرین سفارش‌ها</h2>
				<a class="mns-box__link" href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ); ?>">رصد</a>
			</div>
			<div class="inside">
				<?php if ( ! $recent ) : ?>
					<?php MNS_Admin_Ui::empty_state( 'هنوز سفارشی ثبت نشده.', 'dashicons-info' ); ?>
				<?php else : ?>
					<table class="widefat striped mns-compact">
						<thead>
							<tr>
								<th>کد</th>
								<th>بیمار</th>
								<th>خدمت</th>
								<th>پرستار</th>
								<th>محل</th>
								<th>وضعیت</th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $recent as $r ) : ?>
							<?php
							$detail = MNS_Admin_Ui::url(
								MNS_Admin_Menu::SLUG_MONITOR,
								array(
									'action' => 'view',
									'id'     => (int) $r['id'],
								)
							);
							$nid = (int) ( $r['nurse_user_id'] ?? 0 );
							?>
							<tr>
								<td><a href="<?php echo esc_url( $detail ); ?>"><strong><?php echo esc_html( MNS_Admin_Ui::code( $r['code'] ) ); ?></strong></a></td>
								<td><?php echo esc_html( MNS_Admin_Ui::display_person_name( (string) ( $r['patient_name'] ?? '' ) ) ); ?></td>
								<td><?php echo esc_html( (string) ( $r['service_name'] ?? '—' ) ); ?></td>
								<td>
									<?php
									if ( $nid > 0 ) {
										echo esc_html( (string) ( $r['nurse_name'] ?? MNS_Admin_Ui::user_name( $nid ) ) );
									} else {
										echo '<span class="mns-muted">—</span>';
									}
									?>
								</td>
								<td><?php echo esc_html( MNS_Admin_Ui::area_label( (string) ( $r['province_code'] ?? '' ), (int) ( $r['city_id'] ?? 0 ), (int) ( $r['district_no'] ?? 0 ) ) ); ?></td>
								<td><?php echo MNS_Admin_Ui::status_badge( (string) $r['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>

		<div class="postbox mns-box mns-box--wide">
			<div class="postbox-header" id="mns-trend"><h2>روند ۱۴ روز اخیر</h2></div>
			<div class="inside">
				<?php if ( ! $chart ) : ?>
					<?php MNS_Admin_Ui::empty_state( 'داده‌ای نیست.', 'dashicons-chart-bar' ); ?>
				<?php else : ?>
					<?php $chart_meta = $chart_metrics[ $chart_metric ]; ?>
					<div class="mns-fin-head">
						<p class="mns-fin-legend">
							<span><i></i><?php echo esc_html( '۱۴ روز اخیر: ' . MNS_Admin_Ui::money_num( array_sum( array_column( $chart, $chart_metric ) ) ) . ' ' . $chart_meta['unit'] ); ?></span>
							<span><i class="is-prev"></i><?php echo esc_html( '۱۴ روز قبل از آن: ' . MNS_Admin_Ui::money_num( array_sum( array_column( $chart_prev, $chart_metric ) ) ) . ' ' . $chart_meta['unit'] ); ?></span>
						</p>
						<span class="mns-seg" role="group" aria-label="داده‌ی نمودار">
							<?php foreach ( $chart_metrics as $key => $meta ) : ?>
								<a href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_DASHBOARD, array( 'chart' => $key ) ) . '#mns-trend' ); ?>"<?php echo $key === $chart_metric ? ' class="is-on" aria-current="true"' : ''; ?>><?php echo esc_html( $meta['label'] ); ?></a>
							<?php endforeach; ?>
						</span>
					</div>
					<div class="mns-fin-scroll"><?php echo MNS_Admin_Finance::trend_svg( $chart, $chart_prev, $chart_metric, $chart_meta ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php if ( current_user_can( 'manage_options' ) ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mns-page-tools">
			<input type="hidden" name="action" value="mns_digest_test" />
			<?php wp_nonce_field( 'mns_digest_test' ); ?>
			<span class="dashicons dashicons-email" aria-hidden="true"></span>
			<button type="submit" class="button-link">ارسال آزمایشی خلاصه‌ی هشدارها به ادمین‌ها</button>
		</form>
	<?php endif; ?>
<?php
MNS_Admin_Ui::footer();