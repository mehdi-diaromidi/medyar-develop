<?php
/**
 * Summary meta box on the main WordPress dashboard (wp-admin/index.php).
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Dashboard_Widget {

	private const ID = 'mns_summary_widget';

	public static function init(): void {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
	}

	public static function register(): void {
		if ( ! self::can_manage() ) {
			return;
		}
		wp_add_dashboard_widget(
			self::ID,
			'خدمات پرستاری مدیار',
			array( __CLASS__, 'render' ),
			null,
			null,
			'normal',
			'high'
		);
	}

	private static function can_manage(): bool {
		$cap = class_exists( 'MNS_Roles', true ) ? MNS_Roles::CAP_MANAGE : 'manage_options';
		return current_user_can( 'manage_options' ) || current_user_can( $cap );
	}

	public static function styles( string $hook ): void {
		if ( 'index.php' !== $hook || ! self::can_manage() ) {
			return;
		}
		$w = '#' . self::ID;
		wp_add_inline_style(
			'dashboard',
			$w . ' .inside{margin:0;padding:0}'
			. $w . ' .mns-w-stats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));border-bottom:1px solid #f0f0f1}'
			. $w . ' .mns-w-stat{display:block;padding:12px 14px;text-decoration:none;color:#1d2327;border-inline-start:3px solid var(--c,#2271b1);border-bottom:1px solid #f0f0f1}'
			. $w . ' .mns-w-stat:hover{background:#f6f7f7}'
			. $w . ' .mns-w-stat strong{display:block;font-size:20px;line-height:1.4;color:var(--c,#2271b1)}'
			. $w . ' .mns-w-stat span{color:#646970;font-size:12px}'
			. $w . ' .mns-w-sec{padding:10px 14px}'
			. $w . ' .mns-w-sec h3{margin:0 0 8px;font-size:13px;font-weight:600}'
			. $w . ' .mns-w-list{margin:0}'
			. $w . ' .mns-w-list li{display:flex;justify-content:space-between;gap:8px;margin:0;padding:6px 0;border-bottom:1px solid #f0f0f1}'
			. $w . ' .mns-w-list li:last-child{border-bottom:0}'
			. $w . ' .mns-w-list .mns-w-age{color:#646970;font-size:12px;white-space:nowrap}'
			. $w . ' .mns-w-links{display:flex;flex-wrap:wrap;gap:6px;padding:10px 14px 14px;border-top:1px solid #f0f0f1}'
			. $w . ' .mns-w-links .button .dashicons{font-size:16px;width:16px;height:16px;vertical-align:text-bottom;margin-inline-end:2px}'
		);
	}

	public static function render(): void {
		$stats    = MNS_Admin_Stats::bubbles();
		$unpaid   = MNS_Admin_Stats::unpaid_totals();
		$waiting  = MNS_Admin_Stats::hydrate_orders( MNS_Admin_Stats::unassigned( 5 ) );
		$dash_url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_DASHBOARD );

		$stats_rows = array(
			array(
				MNS_Admin_Ui::fa_n( $stats['today'] ),
				'سفارش امروز',
				MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'view' => 'today' ) ),
				'#2271b1',
			),
			array(
				MNS_Admin_Ui::fa_n( $stats['unassigned'] ),
				'بدون تخصیص',
				MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ),
				$stats['unassigned'] ? '#d63638' : '#00a32a',
			),
			array(
				MNS_Admin_Ui::money( $unpaid['amount'] ),
				'پرداخت‌نشده',
				MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'unpaid' ) ),
				$unpaid['count'] ? '#b26200' : '#0f766e',
			),
			array(
				MNS_Admin_Ui::fa_n( $stats['nurses_pending'] ),
				'عضویت در انتظار',
				MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_status' => 'pending' ) ),
				'#6b3fa0',
			),
		);

		$links = array(
			array( 'dashicons-dashboard', 'پیشخوان عملیاتی', $dash_url ),
			array( 'dashicons-visibility', 'رصد مرکزی', MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ),
			array( 'dashicons-randomize', 'تخصیص', MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ) ),
			array( 'dashicons-phone', 'سفارش تلفنی', MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL ) ),
			array( 'dashicons-money-alt', 'مالی', MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE ) ),
		);
		?>
		<div class="mns-w-stats">
			<?php foreach ( $stats_rows as $s ) : ?>
				<a class="mns-w-stat" href="<?php echo esc_url( $s[2] ); ?>" style="--c:<?php echo esc_attr( $s[3] ); ?>">
					<strong><?php echo esc_html( $s[0] ); ?></strong>
					<span><?php echo esc_html( $s[1] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>

		<div class="mns-w-sec">
			<h3>قدیمی‌ترین سفارش‌های بدون پرستار</h3>
			<?php if ( ! $waiting ) : ?>
				<p class="mns-w-age">موردی در صف نیست.</p>
			<?php else : ?>
				<ul class="mns-w-list">
					<?php foreach ( $waiting as $row ) : ?>
						<li>
							<span>
								<a href="<?php echo esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => (int) $row['id'] ) ) ); ?>"><?php echo esc_html( (string) $row['code'] ); ?></a>
								<span class="mns-w-age">— <?php echo esc_html( (string) ( $row['service_name'] ?? '' ) ); ?> — <?php echo esc_html( (string) ( $row['patient_name'] ?? '' ) ); ?></span>
							</span>
							<span class="mns-w-age"><?php echo esc_html( MNS_Admin_Ui::rel( (string) ( $row['created_at'] ?? '' ) ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>

		<div class="mns-w-links">
			<?php foreach ( $links as $l ) : ?>
				<a class="button" href="<?php echo esc_url( $l[2] ); ?>"><span class="dashicons <?php echo esc_attr( $l[0] ); ?>" aria-hidden="true"></span><?php echo esc_html( $l[1] ); ?></a>
			<?php endforeach; ?>
		</div>
		<?php
	}
}