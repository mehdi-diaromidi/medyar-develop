<?php
/**
 * Patient account 360 (T-L.1).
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
	$name !== '' ? $name : ( 'حساب #' . $uid ),
	array_filter(
		array(
			array(
				'label' => 'سفارش تلفنی',
				'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL, array( 'lookup_mobile' => $phone ) ),
			),
			$phone ? array(
				'label' => 'تماس',
				'url'   => 'tel:' . preg_replace( '/\D+/', '', $phone ),
			) : null,
			array(
				'label' => 'بازگشت به لیست',
				'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_PATIENTS ),
			),
		)
	)
);
?>
<div class="mns-nurse-360 mns-patient-360">
	<div class="mns-nurse-360__meta">
		<p>
			<?php if ( $phone ) : ?>
				<span dir="ltr"><?php echo esc_html( MNS_Admin_Ui::phone( $phone ) ); ?></span>
				·
			<?php endif; ?>
			سفارش‌ها: <?php echo esc_html( MNS_Admin_Ui::fa_n( (int) ( $profile['orders_n'] ?? 0 ) ) ); ?>
			· پرداخت‌شده: <?php echo esc_html( MNS_Admin_Ui::money( (int) ( $profile['paid_sum'] ?? 0 ) ) ); ?>
			· معوق: <?php echo esc_html( MNS_Admin_Ui::money( (int) ( $profile['unpaid_sum'] ?? 0 ) ) ); ?>
			· وفاداری: <?php echo esc_html( MNS_Admin_Ui::fa_n( (int) ( $loy['filled'] ?? 0 ) ) . '/' . MNS_Admin_Ui::fa_n( (int) ( $loy['required'] ?? 5 ) ) ); ?>
		</p>
	</div>

	<div class="mns-cards mns-cards--2">
		<section class="mns-card">
			<h2>بیماران زیر حساب</h2>
			<table class="widefat striped">
				<thead><tr><th>نام</th><th>گروه سنی</th><th>جنسیت</th><th>نوع</th></tr></thead>
				<tbody>
				<?php
				$patients = isset( $profile['patients'] ) && is_array( $profile['patients'] ) ? $profile['patients'] : array();
				if ( ! $patients ) :
					?>
					<tr><td colspan="4">موردی ثبت نشده.</td></tr>
				<?php else : ?>
					<?php foreach ( $patients as $pt ) : ?>
						<tr>
							<td><?php echo esc_html( (string) ( $pt['name'] ?? '' ) ); ?></td>
							<td><?php
							$ag = (string) ( $pt['age_group'] ?? '' );
							$ag_map = array(
								'adult'  => 'بزرگسال',
								'child'  => 'کودک',
								'infant' => 'نوزاد',
								'elder'  => 'سالمند',
							);
							echo esc_html( $ag_map[ $ag ] ?? MNS_Admin_Ui::humanize_key( $ag ) );
							?></td>
							<td><?php echo esc_html( MNS_Admin_Ui::label( 'gender', (string) ( $pt['gender'] ?? '' ) ) ); ?></td>
							<td><?php
							$kind = (string) ( $pt['kind'] ?? '' );
							$kind_map = array(
								'self'  => 'خود حساب',
								'other' => 'دیگری',
							);
							echo esc_html( $kind_map[ $kind ] ?? MNS_Admin_Ui::humanize_key( $kind ) );
							?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</section>

		<section class="mns-card">
			<h2>نشانی‌های استفاده‌شده</h2>
			<?php
			$addrs = isset( $profile['addresses'] ) && is_array( $profile['addresses'] ) ? $profile['addresses'] : array();
			if ( ! $addrs ) :
				?>
				<p class="mns-muted">نشانی‌ای ثبت نشده.</p>
			<?php else : ?>
				<ul>
					<?php foreach ( $addrs as $addr => $cnt ) : ?>
						<li><?php echo esc_html( (string) $addr ); ?> <span class="mns-muted">(<?php echo esc_html( MNS_Admin_Ui::fa_n( (int) $cnt ) ); ?>)</span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	</div>

	<section class="mns-card">
		<h2>سفارش‌ها</h2>
		<table class="widefat striped">
			<thead><tr><th>کد</th><th>خدمت</th><th>تاریخ</th><th>وضعیت</th></tr></thead>
			<tbody>
			<?php
			$orders = isset( $profile['orders'] ) && is_array( $profile['orders'] ) ? $profile['orders'] : array();
			if ( ! $orders ) :
				?>
				<tr><td colspan="4">سفارشی نیست.</td></tr>
			<?php else : ?>
				<?php foreach ( $orders as $o ) : ?>
					<?php
					$oid = (int) ( $o['id'] ?? 0 );
					$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => $oid ) );
					?>
					<tr>
						<td dir="ltr"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( (string) ( $o['code'] ?? $oid ) ); ?></a></td>
						<td><?php echo esc_html( (string) ( $o['service_name'] ?? '' ) ); ?></td>
						<td><?php echo esc_html( MNS_Admin_Ui::jdate( (string) ( $o['service_date'] ?? '' ) . ' 00:00:00', false ) ); ?></td>
						<td><?php echo esc_html( MNS_Admin_Ui::label( 'order_status', (string) ( $o['status'] ?? '' ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</section>

	<div class="mns-cards mns-cards--2">
		<section class="mns-card">
			<h2>فاکتورها</h2>
			<table class="widefat striped">
				<thead><tr><th>شماره</th><th>مبلغ</th><th>وضعیت</th></tr></thead>
				<tbody>
				<?php
				$invoices = isset( $profile['invoices'] ) && is_array( $profile['invoices'] ) ? $profile['invoices'] : array();
				if ( ! $invoices ) :
					?>
					<tr><td colspan="3">فاکتوری نیست.</td></tr>
				<?php else : ?>
					<?php foreach ( $invoices as $inv ) : ?>
						<tr>
							<td dir="ltr"><?php echo esc_html( (string) ( $inv['number'] ?? $inv['id'] ?? '' ) ); ?></td>
							<td><?php echo esc_html( MNS_Admin_Ui::money( (int) ( $inv['amount'] ?? 0 ) ) ); ?></td>
							<td><?php echo esc_html( MNS_Admin_Ui::label( 'invoice_status', (string) ( $inv['status'] ?? '' ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</section>

		<section class="mns-card">
			<h2>نظرسنجی‌ها</h2>
			<?php
			$surveys = isset( $profile['surveys'] ) && is_array( $profile['surveys'] ) ? $profile['surveys'] : array();
			$done    = isset( $surveys['done'] ) && is_array( $surveys['done'] ) ? $surveys['done'] : array();
			$open    = isset( $surveys['open'] ) && is_array( $surveys['open'] ) ? $surveys['open'] : array();
			?>
			<p class="mns-muted">باز: <?php echo esc_html( MNS_Admin_Ui::fa_n( count( $open ) ) ); ?> · انجام‌شده: <?php echo esc_html( MNS_Admin_Ui::fa_n( count( $done ) ) ); ?></p>
			<ul>
				<?php foreach ( array_slice( $done, 0, 10 ) as $sv ) : ?>
					<li>
						<?php echo esc_html( (string) ( $sv['service'] ?? '' ) ); ?>
						<?php if ( ! empty( $sv['comment'] ) ) : ?>
							— <?php echo esc_html( (string) $sv['comment'] ); ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	</div>

	<div class="mns-cards mns-cards--2">
		<section class="mns-card">
			<h2>دوره‌ای / وفاداری</h2>
			<p>مهرها: <?php echo esc_html( MNS_Admin_Ui::fa_n( (int) ( $loy['filled'] ?? 0 ) ) . '/' . MNS_Admin_Ui::fa_n( (int) ( $loy['required'] ?? 5 ) ) ); ?></p>
			<?php
			$rec = isset( $profile['recurring'] ) && is_array( $profile['recurring'] ) ? $profile['recurring'] : array();
			if ( ! $rec ) :
				?>
				<p class="mns-muted">برنامهٔ دوره‌ای فعال نیست.</p>
			<?php else : ?>
				<ul>
					<?php foreach ( $rec as $r ) : ?>
						<li>
							#<?php echo esc_html( (string) ( $r['id'] ?? '' ) ); ?>
							· وضعیت <?php echo esc_html( (string) ( $r['status'] ?? '' ) ); ?>
							<?php if ( ! empty( $r['next_date'] ) ) : ?>
								· بعدی <?php echo esc_html( MNS_Admin_Ui::jdate( (string) $r['next_date'] . ' 00:00:00', false ) ); ?>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>

		<section class="mns-card">
			<h2>یادداشت داخلی</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mns_patient_note" />
				<input type="hidden" name="account_id" value="<?php echo esc_attr( (string) $uid ); ?>" />
				<?php wp_nonce_field( 'mns_patient_note' ); ?>
				<textarea name="note" rows="3" class="large-text" required></textarea>
				<?php submit_button( 'افزودن یادداشت', 'secondary', 'submit', false ); ?>
			</form>
			<ul class="mns-notes-list">
				<?php
				$notes = isset( $profile['notes'] ) && is_array( $profile['notes'] ) ? $profile['notes'] : array();
				foreach ( $notes as $n ) :
					?>
					<li>
						<span class="mns-muted"><?php echo esc_html( MNS_Admin_Ui::jdate( (string) ( $n['created_at'] ?? '' ), true ) ); ?></span>
						— <?php echo esc_html( (string) ( $n['note'] ?? '' ) ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	</div>
</div>
<?php
MNS_Admin_Ui::footer();
