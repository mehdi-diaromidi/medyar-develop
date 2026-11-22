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
$chart         = MNS_Admin_Stats::chart_daily_14();
$alerts        = MNS_Admin_Stats::ops_alerts();
$unassigned_m  = (int) MNS_Settings::get( 'admin_alert_unassigned_min' );
if ( $unassigned_m <= 0 ) {
	$unassigned_m = 120;
}

$kpis = array(
	array(
		'icon'  => 'dashicons-calendar-alt',
		'label' => 'سفارش‌های امروز',
		'value' => MNS_Admin_Ui::fa_n( $stats['today'] ),
		'meta'  => 'در حال انجام: ' . MNS_Admin_Ui::fa_n( $stats['in_progress'] ),
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'view' => 'today' ) ),
		'tone'  => 'blue',
	),
	array(
		'icon'  => 'dashicons-warning',
		'label' => 'بدون تخصیص',
		'value' => MNS_Admin_Ui::fa_n( $stats['unassigned'] ),
		'meta'  => $near_un > 0
			? 'شروع تا ' . MNS_Admin_Ui::fa_n( $unassigned_m ) . ' دقیقه: ' . MNS_Admin_Ui::fa_n( $near_un )
			: ( $stats['unassigned'] ? 'صف تخصیص' : 'صف خالی است' ),
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ),
		'tone'  => $stats['unassigned'] ? 'orange' : 'green',
	),
	array(
		'icon'  => 'dashicons-flag',
		'label' => 'نیازمند بررسی',
		'value' => MNS_Admin_Ui::fa_n( $stats['needs_review'] ),
		'meta'  => 'رصد مرکزی',
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'view' => 'needs_review' ) ),
		'tone'  => 'teal',
	),
	array(
		'icon'  => 'dashicons-money-alt',
		'label' => 'پرداخت‌نشده',
		'value' => MNS_Admin_Ui::money( $unpaid['amount'] ),
		'meta'  => MNS_Admin_Ui::fa_n( $unpaid['count'] ) . ' فاکتور',
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'unpaid' ) ),
		'tone'  => $unpaid['count'] > 0 ? 'red' : 'green',
	),
	array(
		'icon'  => 'dashicons-groups',
		'label' => 'عضویت در انتظار',
		'value' => MNS_Admin_Ui::fa_n( $stats['nurses_pending'] ),
		'meta'  => 'صف تأیید پرستار',
		'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_status' => 'pending' ) ),
		'tone'  => 'purple',
	),
);

MNS_Admin_Ui::header(
	'پیشخوان عملیاتی',
	array(
		array( 'label' => 'سفارش تلفنی', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL ) ),
		array( 'label' => 'رصد مرکزی', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ),
	)
);
?>
	<div class="mns-alert-bar" role="region" aria-label="هشدارهای عملیاتی">
		<?php if ( $alerts ) : ?>
			<?php foreach ( $alerts as $alert ) : ?>
				<a class="mns-alert-bar__item mns-alert-bar__item--<?php echo esc_attr( $alert['tone'] ); ?>" href="<?php echo esc_url( $alert['url'] ); ?>">
					<strong><?php echo esc_html( MNS_Admin_Ui::fa_n( (int) $alert['count'] ) ); ?></strong>
					<span><?php echo esc_html( $alert['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		<?php else : ?>
			<span class="mns-alert-bar__item mns-alert-bar__item--ok">
				<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				<span>همه‌چیز مرتب است</span>
			</span>
		<?php endif; ?>
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mns-alert-bar__test">
				<input type="hidden" name="action" value="mns_digest_test" />
				<?php wp_nonce_field( 'mns_digest_test' ); ?>
				<button type="submit" class="button button-small">ارسال آزمایشی خلاصهٔ هشدار</button>
			</form>
		<?php endif; ?>
	</div>

	<div class="mns-kpis">
		<?php foreach ( $kpis as $kpi ) : ?>
			<a class="mns-kpi mns-kpi--<?php echo esc_attr( $kpi['tone'] ); ?>" href="<?php echo esc_url( $kpi['url'] ); ?>">
				<span class="mns-kpi__icon dashicons <?php echo esc_attr( $kpi['icon'] ); ?>" aria-hidden="true"></span>
				<span class="mns-kpi__body">
					<span class="mns-kpi__label"><?php echo esc_html( $kpi['label'] ); ?></span>
					<span class="mns-kpi__value"><?php echo esc_html( $kpi['value'] ); ?></span>
					<span class="mns-kpi__meta"><?php echo esc_html( $kpi['meta'] ); ?></span>
				</span>
			</a>
		<?php endforeach; ?>
	</div>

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
								<span class="mns-muted"><?php echo esc_html( MNS_Admin_Ui::fa_n( count( $col_orders ) ) ); ?></span>
							</div>
							<?php if ( ! $col_orders ) : ?>
								<p class="mns-muted mns-today-board__empty">—</p>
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
												<span class="mns-chip mns-chip--<?php echo esc_attr( $chip['tone'] ); ?>"><?php echo esc_html( $chip['label'] ); ?></span>
												<strong dir="ltr"><?php echo esc_html( class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $row['code'] ) : (string) $row['code'] ); ?></strong>
												<span class="mns-muted"><?php echo esc_html( $name ); ?></span>
												<span class="mns-muted"><?php echo esc_html( $svc ? $svc : '—' ); ?></span>
											</a>
											<div class="mns-today-board__acts">
												<?php if ( $phone ) : ?>
													<a class="button button-small mns-phone-btn" href="tel:<?php echo esc_attr( is_string( $tel ) ? $tel : $phone ); ?>" title="تماس سریع" dir="ltr"><?php echo esc_html( MNS_Admin_Ui::phone( $phone ) ); ?></a>
												<?php endif; ?>
												<a class="button button-small" href="<?php echo esc_url( $detail ); ?>">جزئیات</a>
											</div>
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

	<div class="mns-toolbar">
		<a class="button button-primary" href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL ) ); ?>"><span class="dashicons dashicons-phone" aria-hidden="true"></span>سفارش تلفنی</a>
		<a class="button" href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ) ); ?>"><span class="dashicons dashicons-randomize" aria-hidden="true"></span>تخصیص</a>
		<a class="button" href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE ) ); ?>"><span class="dashicons dashicons-money-alt" aria-hidden="true"></span>مالی</a>
	</div>

	<div class="mns-grid">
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
								<th></th>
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
									<a href="<?php echo esc_url( $detail ); ?>"><strong dir="ltr"><?php echo esc_html( class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $r['code'] ) : (string) $r['code'] ); ?></strong></a>
								</td>
								<td><?php echo esc_html( MNS_Admin_Ui::display_person_name( (string) ( $r['patient_name'] ?? '' ) ) ); ?></td>
								<td><?php echo esc_html( (string) ( $r['service_name'] ?? '—' ) ); ?></td>
								<td><?php echo esc_html( MNS_Admin_Ui::service_day( (string) $r['service_date'] ) . ' · ' . MNS_Admin_Ui::slot_label( (string) $r['slot_id'] ) ); ?></td>
								<td><?php echo esc_html( MNS_Admin_Ui::area_label( (string) ( $r['province_code'] ?? '' ), (int) ( $r['city_id'] ?? 0 ), (int) ( $r['district_no'] ?? 0 ) ) ); ?></td>
								<td>
									<?php if ( $phone ) : ?>
										<a class="button button-small" href="tel:<?php echo esc_attr( $phone ); ?>" dir="ltr">تماس</a>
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
								<td><a href="<?php echo esc_url( $detail ); ?>"><strong dir="ltr"><?php echo esc_html( class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) $r['code'] ) : (string) $r['code'] ); ?></strong></a></td>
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
			<div class="postbox-header"><h2>روند ۱۴ روز اخیر</h2></div>
			<div class="inside">
				<?php if ( ! $chart ) : ?>
					<?php MNS_Admin_Ui::empty_state( 'داده‌ای نیست.', 'dashicons-chart-bar' ); ?>
				<?php else : ?>
					<div class="mns-chart-wrap">
						<?php echo MNS_Admin_Stats::chart_svg_14( $chart ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
<?php
MNS_Admin_Ui::footer();