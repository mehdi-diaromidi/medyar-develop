<?php
/**
 * Central order monitor — ops-ready list + detail.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Monitor {

	/** @var MNS_Orders_Table|null */
	private static $table = null;

	public static function boot(): void {
		add_action( 'admin_post_mns_monitor_assign', array( __CLASS__, 'handle_assign' ) );
		add_action( 'admin_post_mns_monitor_cancel', array( __CLASS__, 'handle_cancel' ) );
		add_action( 'admin_post_mns_monitor_note', array( __CLASS__, 'handle_note' ) );
		add_action( 'admin_post_mns_monitor_start', array( __CLASS__, 'handle_start' ) );
		add_action( 'admin_post_mns_monitor_end', array( __CLASS__, 'handle_end' ) );
		add_action( 'admin_post_mns_monitor_unlock', array( __CLASS__, 'handle_unlock' ) );
		add_action( 'admin_post_mns_monitor_edit', array( __CLASS__, 'handle_edit' ) );
		add_action( 'admin_post_mns_monitor_issue', array( __CLASS__, 'handle_issue' ) );
		add_action( 'admin_post_mns_monitor_pay', array( __CLASS__, 'handle_pay' ) );
		add_action( 'admin_post_mns_monitor_pay_sms', array( __CLASS__, 'handle_pay_sms' ) );
		add_action( 'admin_post_mns_monitor_bulk', array( __CLASS__, 'handle_bulk' ) );
		add_action( 'admin_post_mns_monitor_bulk_assign_confirm', array( __CLASS__, 'handle_bulk_assign_confirm' ) );
		add_filter( 'set_screen_option_mns_orders_per_page', array( __CLASS__, 'set_per_page' ), 10, 3 );
	}

	/**
	 * @param mixed $status Unused.
	 * @param string $option Option.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function set_per_page( $status, string $option, $value ) {
		return ( 'mns_orders_per_page' === $option ) ? max( 1, min( 100, (int) $value ) ) : $status;
	}

	public static function handle_bulk(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, __( 'دسترسی ندارید.', 'medyar-nursing-services' ) );
		}
		check_admin_referer( 'mns_monitor_bulk' );
		$bulk = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['bulk_action'] ) ) : '';
		$ids  = array();
		if ( ! empty( $_POST['order_ids_csv'] ) ) {
			$ids = array_filter( array_map( 'absint', explode( ',', (string) wp_unslash( $_POST['order_ids_csv'] ) ) ) );
		}
		if ( empty( $ids ) ) {
			$ids = get_transient( 'mns_bulk_cancel_ids_' . get_current_user_id() );
			$ids = is_array( $ids ) ? $ids : array();
		}
		if ( 'cancel' !== $bulk || empty( $ids ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, 'سفارشی برای لغو انتخاب نشده است.' );
		}
		$reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['reason'] ) ) : '';
		$fault  = isset( $_POST['fault'] ) ? sanitize_key( wp_unslash( (string) $_POST['fault'] ) ) : 'other';
		$done   = 0;
		foreach ( $ids as $oid ) {
			try {
				MNS_Order_Machine::transition(
					'cancel_admin',
					array(
						'order_id'                => (int) $oid,
						'reason'                  => $reason,
						'actor_user_id'           => get_current_user_id(),
						'actor_role'              => 'admin',
						'cancel_counts_for_nurse' => ( 'nurse' === $fault ) ? 1 : 0,
						'fault'                   => $fault,
					)
				);
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'cancel_admin', 'order', (int) $oid, null, array( 'bulk' => 1, 'fault' => $fault ) );
				}
				$done++;
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Continue other ids.
			}
		}
		delete_transient( 'mns_bulk_cancel_ids_' . get_current_user_id() );
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'bulk_updated', array( 'mns_count' => $done ) );
	}

	public static function handle_bulk_assign_confirm(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, __( 'دسترسی ندارید.', 'medyar-nursing-services' ) );
		}
		check_admin_referer( 'mns_monitor_bulk_assign' );
		$pack = get_transient( 'mns_bulk_assign_preview_' . get_current_user_id() );
		if ( ! is_array( $pack ) || empty( $pack['preview'] ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, 'پیش‌نمایش تخصیص منقضی شده است.' );
		}
		$done = 0;
		foreach ( (array) $pack['preview'] as $row ) {
			$oid   = (int) ( $row['order_id'] ?? 0 );
			$nurse = (int) ( $row['nurse_id'] ?? 0 );
			if ( $oid <= 0 || $nurse <= 0 ) {
				continue;
			}
			try {
				MNS_Assignment::admin_set_nurse( $oid, $nurse, get_current_user_id(), false );
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'assign', 'order', $oid, null, array( 'bulk' => 1, 'nurse_user_id' => $nurse ) );
				}
				$done++;
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}
		delete_transient( 'mns_bulk_assign_preview_' . get_current_user_id() );
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'bulk_updated', array( 'mns_count' => $done ) );
	}

	public static function load(): void {
		if ( 'view' === self::action() ) {
			return;
		}
		add_screen_option(
			'per_page',
			array(
				'label'   => 'تعداد در هر صفحه',
				'default' => 20,
				'option'  => 'mns_orders_per_page',
			)
		);
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		self::$table = new MNS_Orders_Table();
		self::$table->process_bulk_action_safe();
	}

	private static function action(): string {
		return isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'medyar-nursing-services' ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'view' === self::action() && $id ) {
			self::render_detail( $id );
			return;
		}
		if ( ! self::$table ) {
			self::$table = new MNS_Orders_Table();
		}
		self::$table->prepare_items();

		$bubbles = MNS_Admin_Stats::bubbles();
		MNS_Admin_Ui::header(
			'سفارش‌ها',
			array(
				array( 'label' => 'تخصیص', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ) ),
				array( 'label' => 'سفارش تلفنی', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL ) ),
			)
		);

		// Summary cards removed: the status views below already show the same counts.

		if ( ! empty( $_GET['mns_bulk_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$pack = get_transient( 'mns_bulk_assign_preview_' . get_current_user_id() );
			if ( is_array( $pack ) && ! empty( $pack['preview'] ) ) {
				echo '<div class="notice notice-info inline"><p>پیش‌نمایش تخصیص خودکار — تأیید کنید.</p>';
				echo '<table class="widefat striped mns-compact"><thead><tr><th>سفارش</th><th>پرستار پیشنهادی</th></tr></thead><tbody>';
				foreach ( (array) $pack['preview'] as $row ) {
					$oid = (int) ( $row['order_id'] ?? 0 );
					$ord = $oid ? MNS_Order_Machine::get_order( $oid ) : null;
					$code = is_array( $ord ) ? (string) $ord['code'] : '#' . $oid;
					printf(
						'<tr><td dir="ltr">%s</td><td>%s</td></tr>',
						esc_html( $code ),
						esc_html( (string) ( $row['nurse'] ?? '—' ) )
					);
				}
				echo '</tbody></table>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px">';
				wp_nonce_field( 'mns_monitor_bulk_assign' );
				echo '<input type="hidden" name="action" value="mns_monitor_bulk_assign_confirm" />';
				submit_button( 'تأیید تخصیص خودکار', 'primary', 'submit', false, array( 'data-mns-confirm' => 'تخصیص خودکار برای این سفارش‌ها انجام شود؟' ) );
				echo ' <a class="button" href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ) . '">انصراف</a>';
				echo '</form></div>';
			}
		}
		if ( ! empty( $_GET['mns_bulk_cancel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$ids = get_transient( 'mns_bulk_cancel_ids_' . get_current_user_id() );
			if ( is_array( $ids ) && $ids ) {
				echo '<div class="notice notice-warning inline"><p>لغو گروهی ' . esc_html( MNS_Admin_Ui::fa_n( count( $ids ) ) ) . ' سفارش</p>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'mns_monitor_bulk' );
				echo '<input type="hidden" name="action" value="mns_monitor_bulk" />';
				echo '<input type="hidden" name="bulk_action" value="cancel" />';
				echo '<p><label for="mns-bulk-reason">علت لغو</label><textarea id="mns-bulk-reason" name="reason" required rows="2" class="large-text">' . esc_textarea( (string) MNS_Admin_Ui::old( 'reason', '' ) ) . '</textarea></p>';
				echo '<p><label for="mns-bulk-fault">مقصر</label> ';
				MNS_Admin_Ui::keyed_select( 'fault', array( 'patient' => 'بیمار', 'nurse' => 'پرستار', 'system' => 'سیستم / پشتیبانی', 'other' => 'سایر' ), (string) MNS_Admin_Ui::old( 'fault', 'other' ), '', 'mns-bulk-fault' );
				echo '</p>';
				submit_button( 'لغو انتخاب‌شده‌ها', 'delete', 'submit', false, array( 'data-mns-confirm' => 'این سفارش‌ها لغو شوند؟' ) );
				echo ' <a class="button" href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ) . '">انصراف</a>';
				echo '</form></div>';
			}
		}

		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_MONITOR ) . '" />';
		self::$table->views();
		self::$table->search_box( 'جستجوی کد / تلفن / نشانی / نام', 'mns-order' );
		self::$table->display();
		echo '</form>';

		// Bulk cancel reason (shown when bulk cancel chosen — progressive enhancement).
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="mns-bulk-cancel-form" class="mns-bulk-cancel" hidden>';
		wp_nonce_field( 'mns_monitor_bulk' );
		echo '<input type="hidden" name="action" value="mns_monitor_bulk" />';
		echo '<input type="hidden" name="bulk_action" value="cancel" />';
		echo '<input type="hidden" name="order_ids_csv" value="" />';
		echo '<p><label>علت لغو <textarea name="reason" required rows="2" class="large-text"></textarea></label></p>';
		echo '<p><label>مقصر ';
		MNS_Admin_Ui::keyed_select( 'fault', array( 'patient' => 'بیمار', 'nurse' => 'پرستار', 'system' => 'سیستم / پشتیبانی', 'other' => 'سایر' ), 'other' );
		echo '</label></p>';
		submit_button( 'لغو انتخاب‌شده‌ها', 'delete', 'submit', false );
		echo '</form>';

		MNS_Admin_Ui::footer();
	}

	private static function render_detail( int $id ): void {
		global $wpdb;
		// A finished visit that has no invoice yet (finished before invoices became automatic) gets one now.
		MNS_Pricing::invoice_when_finished( $id );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'orders' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! is_array( $row ) ) {
			MNS_Admin_Ui::header( 'سفارش‌ها' );
			echo '<div class="notice notice-error inline"><p>سفارش یافت نشد.</p></div>';
			MNS_Admin_Ui::footer();
			return;
		}

		$pack   = MNS_Admin_Stats::hydrate_orders( array( $row ) );
		$row    = $pack[0];
		$svc    = MNS_Services::get( (int) $row['service_id'] );
		$logs   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'order_log' ) . ' WHERE order_id = %d ORDER BY id ASC', $id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		$logs   = is_array( $logs ) ? $logs : array();
		$edits  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'order_edits' ) . ' WHERE order_id = %d ORDER BY id DESC LIMIT 30', $id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		$edits  = is_array( $edits ) ? $edits : array();
		$items  = class_exists( 'MNS_Order_Items', true ) ? MNS_Order_Items::for_order( $id ) : array();
		$steps  = MNS_Execution::steps_for( $id );
		$notes  = class_exists( 'MNS_Notes', true ) ? MNS_Notes::list( 'order', $id, 30 ) : array();
		$inv    = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE order_id = %d ORDER BY id DESC LIMIT 1', $id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		$inv    = is_array( $inv ) ? $inv : null;
		$pay    = ( $inv && class_exists( 'MNS_Payments', true ) ) ? MNS_Payments::latest_payment_for_invoice( (int) $inv['id'] ) : null;
		$att_rows = array();
		if ( $inv ) {
			$att_rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'payment_attempts' ) . ' WHERE invoice_id = %d ORDER BY id DESC LIMIT 8', (int) $inv['id'] ), // phpcs:ignore WordPress.DB.PreparedSQL
				ARRAY_A
			);
			$att_rows = is_array( $att_rows ) ? $att_rows : array();
		}

		$ess = json_decode( (string) ( $row['essentials'] ?? '{}' ), true );
		$ess = is_array( $ess ) ? $ess : array();

		$patient_name = (string) ( $row['patient_name'] ?? '' );
		if ( '' === $patient_name && ! empty( $row['patient_id'] ) ) {
			$patient_name = (string) $wpdb->get_var(
				$wpdb->prepare( 'SELECT name FROM ' . MNS_DB::table( 'patients' ) . ' WHERE id = %d', (int) $row['patient_id'] ) // phpcs:ignore WordPress.DB.PreparedSQL
			);
		}

		$acct = (int) ( $row['account_user_id'] ?? 0 );
		$other_orders = $acct > 0
			? (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . MNS_DB::table( 'orders' ) . ' WHERE account_user_id = %d AND id <> %d', $acct, $id ) // phpcs:ignore WordPress.DB.PreparedSQL
			)
			: 0;

		$phone   = (string) ( $row['contact_phone'] ?? '' );
		$address = (string) ( $row['address'] ?? '' );
		$area    = MNS_Admin_Ui::area_label( (string) ( $row['province_code'] ?? '' ), (int) ( $row['city_id'] ?? 0 ), (int) ( $row['district_no'] ?? 0 ) );
		$status  = (string) $row['status'];
		$can_ops = in_array( $status, array( 'submitted', 'assigned' ), true );
		$can_edit = $can_ops;
		$nurse_id = (int) ( $row['nurse_user_id'] ?? 0 );
		$suggest_amt = self::suggested_invoice_amount( $row, $svc );
		$chips_html  = self::detail_alert_chips( $row );

		MNS_Admin_Ui::header(
			'سفارش ' . MNS_Admin_Ui::code( $row['code'] ),
			array(
				array( 'label' => 'بازگشت به سفارش‌ها', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR ) ),
				array( 'label' => 'صف تخصیص', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ) ),
			)
		);

		echo '<p class="mns-toolbar mns-detail-head">';
		echo MNS_Admin_Ui::status_badge( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $chips_html;
		$src_label = MNS_Admin_Ui::source_label( (string) ( $row['source'] ?? '' ) );
		if ( '—' !== $src_label ) {
			echo ' <span class="mns-muted">منبع: ' . esc_html( $src_label ) . '</span>';
		}
		if ( $phone ) {
			echo ' <a class="button button-small" href="tel:' . esc_attr( $phone ) . '"><span class="dashicons dashicons-phone" aria-hidden="true"></span>تماس</a>';
		}
		echo '</p>';

		?>
		<div id="poststuff">
			<div id="post-body" class="metabox-holder columns-2">
				<div id="post-body-content">
					<div class="postbox mns-box">
						<div class="postbox-header"><h2>خلاصه</h2></div>
						<div class="inside">
							<table class="mns-details widefat striped">
								<tr><th>خدمت اصلی</th><td><?php echo esc_html( $svc ? (string) $svc['name'] : '—' ); ?></td></tr>
								<tr><th>زمان خدمت</th><td><?php echo esc_html( MNS_Admin_Ui::jdate( (string) $row['service_date'] ) . ' · ' . MNS_Admin_Ui::slot_label( (string) $row['slot_id'] ) ); ?></td></tr>
								<tr><th>محل</th><td><?php echo esc_html( $area ); ?></td></tr>
								<tr>
									<th>نشانی</th>
									<td>
										<?php echo '' !== $address ? esc_html( $address ) : '<span class="mns-muted">—</span>'; ?>
										<?php $point = MNS_Geo_Point::for_order( $row ); ?>
										<?php if ( $address ) : ?>
											<button type="button" class="button button-small mns-copy" data-copy="<?php echo esc_attr( $address ); ?>">کپی نشانی</button>
											<?php if ( ! $point ) : ?>
												<a class="button button-small" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( MNS_Geo_Point::map_url( null, $address ) ); ?>">نقشه</a>
											<?php endif; ?>
										<?php endif; ?>
										<?php if ( $point ) : ?>
											<a class="button button-small" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( MNS_Geo_Point::map_url( $point ) ); ?>">موقعیت ثبت‌شده‌ی بیمار</a>
											<button type="button" class="button button-small mns-copy" data-copy="<?php echo esc_attr( MNS_Geo_Point::pair( $point ) ); ?>">کپی مختصات</button>
										<?php endif; ?>
									</td>
								</tr>
								<tr>
									<th>تماس</th>
									<td>
										<?php if ( $phone ) : ?>
											<a class="mns-phone" href="tel:<?php echo esc_attr( $phone ); ?>" dir="ltr"><?php echo esc_html( MNS_Admin_Ui::phone( $phone ) ); ?></a>
											<button type="button" class="button button-small mns-copy" data-copy="<?php echo esc_attr( $phone ); ?>">کپی</button>
										<?php else : ?>
											<span class="mns-muted">—</span>
										<?php endif; ?>
									</td>
								</tr>
								<tr><th>جنسیت پرستار</th><td><?php echo esc_html( MNS_Admin_Ui::gender_label( (string) ( $row['gender_pref'] ?? '' ) ) ); ?></td></tr>
								<tr><th>ثبت</th><td><?php echo esc_html( MNS_Admin_Ui::jdate( (string) $row['created_at'], true ) ); ?> <span class="mns-muted"><?php echo esc_html( MNS_Admin_Ui::rel( (string) $row['created_at'] ) ); ?></span></td></tr>
								<?php if ( $ess ) : ?>
									<tr><th>اطلاعات ضروری</th><td><ul class="mns-plain-list">
										<?php foreach ( $ess as $k => $v ) : ?>
											<?php if ( is_scalar( $v ) ) : ?>
												<li><strong><?php echo esc_html( MNS_Admin_Ui::essential_key_label( (string) $k, $svc ) ); ?>:</strong>
													<?php
													if ( 'rx_file_id' === (string) $k ) {
														// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
														echo MNS_Admin_Ui::essential_value_display( (string) $k, $v, $svc );
													} else {
														echo esc_html( MNS_Admin_Ui::essential_value_display( (string) $k, $v, $svc ) );
													}
													?>
												</li>
											<?php endif; ?>
										<?php endforeach; ?>
									</ul></td></tr>
								<?php endif; ?>
							</table>
						</div>
					</div>

					<div class="postbox mns-box">
						<div class="postbox-header"><h2>بیمار</h2></div>
						<div class="inside">
							<table class="mns-details widefat striped">
								<tr><th>نام</th><td><strong><?php echo esc_html( $patient_name ? $patient_name : '—' ); ?></strong></td></tr>
								<tr><th>سفارش‌های دیگر</th><td>
									<?php
									echo esc_html( MNS_Admin_Ui::fa_n( $other_orders ) );
									if ( $other_orders > 0 && $phone ) {
										printf(
											' <a href="%s">مشاهده‌ی فهرست فیلترشده</a>',
											esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 's' => $phone ) ) )
										);
									}
									?>
								</td></tr>
								<tr><th>یادداشت سفارش</th><td><?php echo '' !== (string) ( $row['notes'] ?? '' ) ? esc_html( (string) $row['notes'] ) : '<span class="mns-muted">—</span>'; ?></td></tr>
							</table>
							<?php if ( $notes ) : ?>
								<h3 class="mns-subhead">یادداشت‌های داخلی</h3>
								<ul class="mns-timeline">
									<?php foreach ( $notes as $n ) : ?>
										<li class="is-note">
											<div class="mns-timeline__head">
												<strong><?php echo esc_html( MNS_Admin_Ui::user_name( (int) ( $n['user_id'] ?? 0 ) ) ); ?></strong>
												<span class="mns-muted"><?php echo esc_html( MNS_Admin_Ui::rel( (string) ( $n['created_at'] ?? '' ) ) ); ?></span>
											</div>
											<div class="mns-timeline__note"><?php echo esc_html( (string) ( $n['note'] ?? '' ) ); ?></div>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					</div>

					<div class="postbox mns-box">
						<div class="postbox-header"><h2>اقلام خدمت</h2></div>
						<div class="inside">
							<?php if ( ! $items ) : ?>
								<?php MNS_Admin_Ui::empty_state( 'اقلامی ثبت نشده.', 'dashicons-info' ); ?>
							<?php else : ?>
								<table class="widefat striped">
									<thead><tr><th>خدمت</th><th>نوع</th><th>بازه‌ی قیمت</th></tr></thead>
									<tbody>
									<?php
									$sum_from = 0;
									$sum_to   = 0;
									foreach ( $items as $li ) :
										$sum_from += (int) $li['price_from'];
										$sum_to   += (int) $li['price_to'];
										?>
										<tr>
											<td><?php echo esc_html( (string) $li['name'] ); ?></td>
											<td><?php echo ! empty( $li['is_extra'] ) ? MNS_Admin_Ui::flag_chip( 'اضافه', 'info' ) : MNS_Admin_Ui::flag_chip( 'اصلی', 'ok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
											<td><?php echo esc_html( MNS_Admin_Ui::money( (int) $li['price_from'] ) . ' – ' . MNS_Admin_Ui::money( (int) $li['price_to'] ) ); ?></td>
										</tr>
									<?php endforeach; ?>
									</tbody>
									<tfoot><tr><th colspan="2">جمع بازه</th><td><?php echo esc_html( MNS_Admin_Ui::money( $sum_from ) . ' – ' . MNS_Admin_Ui::money( $sum_to ) ); ?></td></tr></tfoot>
								</table>
							<?php endif; ?>
						</div>
					</div>

					<div class="postbox mns-box">
						<div class="postbox-header"><h2>اجرای خدمت</h2></div>
						<div class="inside">
							<table class="widefat striped">
								<thead><tr><th>مرحله</th><th>وضعیت</th><th>باز کردن</th></tr></thead>
								<tbody>
								<?php $step_keys = MNS_Order_Items::needs_drug( (int) $id ) ? array( 'checklist', 'drug', 'report' ) : array( 'checklist', 'report' ); ?>
								<?php foreach ( $step_keys as $step_key ) : ?>
									<?php
									$st = is_array( $steps[ $step_key ] ?? null ) ? (string) ( $steps[ $step_key ]['state'] ?? 'locked' ) : 'locked';
									?>
									<tr>
										<td><?php echo esc_html( MNS_Admin_Ui::label( 'step', $step_key ) ); ?></td>
										<td><?php echo MNS_Admin_Ui::flag_chip( MNS_Admin_Ui::label( 'step_state', $st ), in_array( $st, array( 'locked', 'none' ), true ) ? 'neutral' : 'ok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
										<td>
											<?php if ( 'locked' !== $st ) : ?>
												<span class="mns-muted">—</span>
											<?php else : ?>
											<details class="mns-unlock">
											<summary class="button button-small">باز کردن…</summary>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mns-inline-form mns-unlock-form">
												<?php wp_nonce_field( 'mns_monitor_unlock' ); ?>
												<input type="hidden" name="action" value="mns_monitor_unlock" />
												<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
												<input type="hidden" name="step" value="<?php echo esc_attr( $step_key ); ?>" />
												<label class="screen-reader-text" for="mns-unlock-<?php echo esc_attr( $step_key ); ?>">دلیل باز کردن</label>
												<input type="text" id="mns-unlock-<?php echo esc_attr( $step_key ); ?>" name="unlock_reason" class="regular-text" placeholder="دلیل باز کردن" required maxlength="200" />
												<?php submit_button( 'باز کردن', 'secondary', 'submit', false, array( 'data-mns-confirm' => 'این مرحله برای پرستار باز شود؟' ) ); ?>
											</form>
											</details>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
							<?php self::render_step_snapshot( array_intersect_key( $steps, array_flip( $step_keys ) ), $status ); ?>
						</div>
					</div>

					<div class="postbox mns-box">
						<div class="postbox-header"><h2>تایم‌لاین</h2></div>
						<div class="inside">
							<p class="mns-toolbar">
								<label for="mns-tl-filter">نمایش:</label>
								<select id="mns-tl-filter">
									<option value="all">همه رویدادها</option>
									<option value="notes">فقط یادداشت‌ها</option>
								</select>
							</p>
							<?php if ( ! $logs ) : ?>
								<?php MNS_Admin_Ui::empty_state( 'رویدادی ثبت نشده.', 'dashicons-info' ); ?>
							<?php else : ?>
								<ul class="mns-timeline" id="mns-order-timeline">
									<?php foreach ( $logs as $log ) : ?>
										<?php
										$payload  = json_decode( (string) ( $log['payload'] ?? '' ), true );
										$note_txt = is_array( $payload ) ? (string) ( $payload['note'] ?? '' ) : '';
										$action_k = (string) ( $log['action'] ?? '' );
										$action_l = MNS_Admin_Ui::label( 'order_action', $action_k );
										$actor_id = (int) ( $log['actor_user_id'] ?? 0 );
										$role     = self::actor_role_label( (string) ( $log['actor_role'] ?? '' ) );
										if ( $actor_id <= 0 ) {
											$actor_line = 'سیستم';
										} else {
											$actor_line = MNS_Admin_Ui::user_name( $actor_id );
											if ( '' !== $role && 'سیستم' !== $role ) {
												$actor_line .= ' (' . $role . ')';
											}
										}
										$is_note  = 'note' === $action_k;
										?>
										<li class="<?php echo $is_note ? 'is-note' : ''; ?>" data-tl-kind="<?php echo $is_note ? 'note' : 'event'; ?>">
											<div class="mns-timeline__head">
												<strong><?php echo esc_html( $action_l ); ?></strong>
												<span class="mns-muted"><?php echo esc_html( $actor_line ); ?></span>
												<span class="mns-muted"><?php echo esc_html( MNS_Admin_Ui::jdate( (string) ( $log['created_at'] ?? '' ), true ) ); ?></span>
											</div>
											<?php if ( '' !== $note_txt ) : ?>
												<div class="mns-timeline__note"><?php echo esc_html( $note_txt ); ?></div>
											<?php elseif ( ! empty( $log['from_status'] ) || ! empty( $log['to_status'] ) ) : ?>
												<div class="mns-timeline__note">
													<?php if ( ! empty( $log['from_status'] ) ) : ?>
														<?php echo MNS_Admin_Ui::status_badge( (string) $log['from_status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
														<span class="mns-arrow" aria-label="به">←</span>
													<?php endif; ?>
													<?php echo MNS_Admin_Ui::status_badge( (string) ( $log['to_status'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												</div>
											<?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
								<script>
								(function () {
									var sel = document.getElementById('mns-tl-filter');
									var list = document.getElementById('mns-order-timeline');
									if (!sel || !list) return;
									sel.addEventListener('change', function () {
										var notesOnly = sel.value === 'notes';
										list.querySelectorAll('li').forEach(function (li) {
											var kind = li.getAttribute('data-tl-kind') || 'event';
											li.style.display = (!notesOnly || kind === 'note') ? '' : 'none';
										});
									});
								})();
								</script>
							<?php endif; ?>
						</div>
					</div>

					<?php if ( $edits ) : ?>
						<div class="postbox mns-box">
							<div class="postbox-header"><h2>تغییرات اخیر</h2></div>
							<div class="inside">
								<table class="widefat striped">
									<thead><tr><th>فیلد</th><th>قبل</th><th>بعد</th><th>توسط</th><th>زمان</th></tr></thead>
									<tbody>
									<?php foreach ( $edits as $ed ) : ?>
										<tr>
											<td><?php echo esc_html( MNS_Admin_Ui::label( 'essential_key', (string) ( $ed['field'] ?? '' ) ) !== '—' ? MNS_Admin_Ui::label( 'essential_key', (string) ( $ed['field'] ?? '' ) ) : (string) ( $ed['field'] ?? '' ) ); ?></td>
											<td class="mns-ellipsis"><?php echo esc_html( (string) ( $ed['old_value'] ?? '' ) ); ?></td>
											<td class="mns-ellipsis"><?php echo esc_html( (string) ( $ed['new_value'] ?? '' ) ); ?></td>
											<td><?php echo esc_html( MNS_Admin_Ui::user_name( (int) ( $ed['edited_by'] ?? 0 ) ) ); ?></td>
											<td><span class="mns-muted"><?php echo esc_html( MNS_Admin_Ui::rel( (string) ( $ed['created_at'] ?? '' ) ) ); ?></span></td>
										</tr>
									<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						</div>
					<?php endif; ?>
				</div>

				<div id="postbox-container-1" class="postbox-container">
					<div class="postbox mns-box">
						<div class="postbox-header"><h2>اقدامات</h2></div>
						<div class="inside mns-action-stack">
							<?php if ( $can_ops ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'mns_monitor_assign' ); ?>
									<input type="hidden" name="action" value="mns_monitor_assign" />
									<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
									<?php self::render_nurse_picker( 'nurse_id', $nurse_id ); ?>
									<?php if ( $nurse_id > 0 ) : ?>
										<label class="mns-label" for="reassign_reason">دلیل تغییر پرستار</label>
										<textarea class="large-text" name="reassign_reason" id="reassign_reason" rows="2" placeholder="اجباری هنگام تغییر پرستار"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'reassign_reason' ) ); ?></textarea>
									<?php endif; ?>
									<p><label><input type="checkbox" name="force" value="1" <?php checked( ! empty( MNS_Admin_Ui::old( 'force' ) ) ); ?> /> اجبار (حتی اگر واجد نباشد)</label></p>
									<label class="mns-label" for="force_reason">دلیل اجبار</label>
									<textarea class="large-text" name="force_reason" id="force_reason" rows="2" placeholder="در صورت تیک اجبار، الزامی است"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'force_reason' ) ); ?></textarea>
									<?php submit_button( $nurse_id > 0 ? 'تغییر پرستار' : 'تخصیص پرستار', 'primary', 'submit', false ); ?>
								</form>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'mns_monitor_cancel' ); ?>
									<input type="hidden" name="action" value="mns_monitor_cancel" />
									<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
									<label class="mns-label" for="cancel_reason">لغو سفارش</label>
									<textarea name="reason" id="cancel_reason" class="large-text" rows="2" required placeholder="علت لغو"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'reason' ) ); ?></textarea>
									<label class="mns-label" for="cancel_fault">مقصر</label>
									<?php
									MNS_Admin_Ui::keyed_select(
										'fault',
										array(
											'patient' => MNS_Admin_Ui::label( 'cancel_fault', 'patient' ),
											'nurse'   => MNS_Admin_Ui::label( 'cancel_fault', 'nurse' ),
											'system'  => MNS_Admin_Ui::label( 'cancel_fault', 'system' ),
											'other'   => MNS_Admin_Ui::label( 'cancel_fault', 'other' ),
										),
										(string) MNS_Admin_Ui::old( 'fault', 'other' )
									);
									?>
									<?php submit_button( 'لغو سفارش', 'delete', 'submit', false, array( 'data-mns-confirm' => 'سفارش لغو شود؟' ) ); ?>
								</form>
							<?php endif; ?>
							<?php
							if ( class_exists( 'MNS_Admin_Trash', true ) ) {
								MNS_Admin_Trash::render_trash_button(
									'order',
									$id,
									MNS_Admin_Menu::SLUG_MONITOR,
									array(),
									'سفارش و فاکتور/فایل/نظرسنجی مرتبط به زباله‌دان بروند؟'
								);
							}
							?>
							<?php if ( 'assigned' === $status ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'mns_monitor_start' ); ?>
									<input type="hidden" name="action" value="mns_monitor_start" />
									<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
									<p class="description">شروع دستی توسط اپراتور</p>
									<?php submit_button( 'شروع خدمت', 'secondary', 'submit', false, array( 'data-mns-confirm' => 'شروع خدمت ثبت شود؟' ) ); ?>
								</form>
							<?php endif; ?>
							<?php if ( 'in_progress' === $status ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'mns_monitor_end' ); ?>
									<input type="hidden" name="action" value="mns_monitor_end" />
									<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
									<?php submit_button( 'پایان خدمت', 'secondary', 'submit', false, array( 'data-mns-confirm' => 'پایان خدمت ثبت شود؟' ) ); ?>
								</form>
							<?php endif; ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mns-ajax data-mns-ajax-note="">
								<?php wp_nonce_field( 'mns_monitor_note' ); ?>
								<input type="hidden" name="action" value="mns_monitor_note" />
								<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
								<label class="mns-label" for="staff_note">یادداشت داخلی</label>
								<textarea name="note" id="staff_note" class="large-text" rows="3"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'note' ) ); ?></textarea>
								<?php submit_button( 'ثبت یادداشت', 'secondary', 'submit', false ); ?>
							</form>
						</div>
					</div>

					<div class="postbox mns-box">
						<div class="postbox-header"><h2>پرستار</h2></div>
						<div class="inside">
							<?php if ( $nurse_id <= 0 ) : ?>
								<?php MNS_Admin_Ui::empty_state( 'پرستاری تخصیص نشده.', 'dashicons-admin-users' ); ?>
							<?php else : ?>
								<?php
								$nphone = self::nurse_phone( $nurse_id );
								$nurl   = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $nurse_id ) );
								?>
								<table class="mns-details widefat striped">
									<tr><th>نام</th><td><a href="<?php echo esc_url( $nurl ); ?>"><?php echo esc_html( MNS_Admin_Ui::user_name( $nurse_id ) ); ?></a></td></tr>
									<tr><th>تلفن</th><td><?php echo $nphone ? '<a href="tel:' . esc_attr( $nphone ) . '" dir="ltr">' . esc_html( MNS_Admin_Ui::phone( $nphone ) ) . '</a>' : '<span class="mns-muted">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
									<tr><th>امتیاز</th><td><?php echo esc_html( self::nurse_rating_summary( $nurse_id ) ); ?></td></tr>
									<tr><th>تخصیص</th><td><?php echo ! empty( $row['assigned_at'] ) ? esc_html( MNS_Admin_Ui::rel( (string) $row['assigned_at'] ) ) : '<span class="mns-muted">—</span>'; ?></td></tr>
								</table>
							<?php endif; ?>
						</div>
					</div>

					<?php
					if ( $nurse_id > 0 ) {
						MNS_Nurse_Review::admin_box( $id );
					}
					?>

					<div class="postbox mns-box">
						<div class="postbox-header"><h2>مالی</h2></div>
						<div class="inside">
							<?php if ( $inv ) : ?>
								<table class="mns-details widefat striped">
									<tr><th>فاکتور</th><td dir="ltr"><?php echo esc_html( (string) $inv['number'] ); ?></td></tr>
									<tr><th>مبلغ</th><td><?php echo esc_html( MNS_Admin_Ui::money( (int) $inv['amount'] ) ); ?></td></tr>
									<tr><th>سهم پرستار</th><td><?php echo esc_html( MNS_Admin_Ui::money( (int) $inv['nurse_share'] ) ); ?></td></tr>
									<tr><th>وضعیت</th><td><?php echo MNS_Admin_Ui::status_badge( (string) $inv['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
								</table>
								<?php if ( is_array( $pay ) ) : ?>
									<p class="description">آخرین پرداخت: <?php echo esc_html( MNS_Admin_Ui::pay_method_label( (string) ( $pay['method'] ?? '' ) ) . ' · ' . MNS_Admin_Ui::jdate( (string) ( $pay['created_at'] ?? '' ), true ) ); ?></p>
								<?php endif; ?>
								<?php if ( $att_rows ) : ?>
									<h3 class="mns-subhead">تلاش‌های پرداخت</h3>
									<ul class="mns-plain-list">
										<?php foreach ( $att_rows as $a ) : ?>
											<li><strong><?php echo esc_html( MNS_Admin_Ui::label( 'attempt_status', (string) ( $a['status'] ?? '' ) ) ); ?></strong> <span class="mns-muted"><?php echo esc_html( MNS_Admin_Ui::rel( (string) ( $a['created_at'] ?? '' ) ) ); ?></span></li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
								<?php if ( 'unpaid' === (string) $inv['status'] ) : ?>
										<h3 class="mns-subhead">پیوند پرداخت</h3>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mns-paylink">
											<?php wp_nonce_field( 'mns_monitor_pay_sms' ); ?>
											<input type="hidden" name="action" value="mns_monitor_pay_sms" />
											<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
											<input type="hidden" name="invoice_id" value="<?php echo esc_attr( (string) (int) $inv['id'] ); ?>" />
											<input type="text" class="large-text" dir="ltr" readonly aria-label="پیوند پرداخت" value="<?php echo esc_attr( MNS_Pay_Link::url( $inv ) ); ?>" />
											<span class="mns-paylink__row">
												<button type="button" class="button" data-copy="<?php echo esc_attr( MNS_Pay_Link::url( $inv ) ); ?>">کپی پیوند</button>
												<?php submit_button( 'ارسال پیامک به بیمار', 'secondary', 'submit', false, array( 'data-mns-confirm' => 'پیامک پیوند پرداخت برای بیمار ارسال شود؟' ) ); ?>
											</span>
											<p class="description">بیمار با این پیوند بدون ورود به حساب پرداخت می‌کند. پیامک خودکار هم هنگام صدور فاکتور ارسال می‌شود.</p>
										</form>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<?php wp_nonce_field( 'mns_monitor_pay' ); ?>
										<input type="hidden" name="action" value="mns_monitor_pay" />
										<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
										<input type="hidden" name="invoice_id" value="<?php echo esc_attr( (string) (int) $inv['id'] ); ?>" />
										<label class="mns-label" for="pay_method">ثبت پرداخت</label>
										<p class="description">برای پرداخت زرین‌پالی که خودکار ثبت نشده است. سهم پرستار به کیف پولش واریز می‌شود.</p>
										<input type="text" class="regular-text" name="tracking" placeholder="کد پیگیری زرین‌پال (اختیاری)" />
										<?php submit_button( 'ثبت پرداخت', 'primary', 'submit', false, array( 'data-mns-confirm' => 'پرداخت این فاکتور ثبت شود؟' ) ); ?>
									</form>
								<?php endif; ?>
							<?php else : ?>
								<p class="description">فاکتوری صادر نشده.</p>
								<?php if ( in_array( $status, array( 'completed', 'service_ended', 'needs_review' ), true ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<?php wp_nonce_field( 'mns_monitor_issue' ); ?>
										<input type="hidden" name="action" value="mns_monitor_issue" />
										<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
										<label class="mns-label" for="inv_amount">مبلغ فاکتور (تومان)</label>
										<input type="text" class="regular-text mns-money" name="amount" id="inv_amount" value="<?php echo esc_attr( $suggest_amt > 0 ? number_format_i18n( $suggest_amt ) : '' ); ?>" />
										<p class="description">محاسبه‌شده از هزینه‌ی پایه، خدمات اضافه و اقلام مصرفی: <?php echo esc_html( MNS_Admin_Ui::money( $suggest_amt ) ); ?>. اگر مبلغ را عوض نکنید، تخفیف سفارش اول و وفاداری (اگر شامل شود) هنگام صدور کم می‌شود؛ مبلغ دیگری بنویسید تا همان مبلغ نهایی باشد.</p>
										<?php submit_button( 'صدور فاکتور', 'primary', 'submit', false, array( 'data-mns-confirm' => 'فاکتور صادر شود؟' ) ); ?>
									</form>
								<?php endif; ?>
							<?php endif; ?>
						</div>
					</div>

					<?php if ( $can_edit ) : ?>
						<div class="postbox mns-box">
							<div class="postbox-header"><h2>ویرایش سفارش</h2></div>
							<div class="inside">
								<details class="mns-details-fold" open>
									<summary>فیلدهای قابل ویرایش (ثبت‌شده / تخصیص پرستار)</summary>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<?php wp_nonce_field( 'mns_monitor_edit' ); ?>
										<input type="hidden" name="action" value="mns_monitor_edit" />
										<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $id ); ?>" />
										<p class="description">تغییر تاریخ یا بازه اگر پرستار تخصیص‌یافته دارد، باید با همان قوانین دسترسی پرستار سازگار باشد؛ در غیر این صورت «اجبار + دلیل». تغییرات برای پرستار اعلان می‌شود.</p>
										<?php
										$horizon   = max( 1, (int) MNS_Settings::get( 'order_horizon' ) );
										$date_opts = self::edit_date_options( $horizon );
										$slots     = MNS_Admin_Ui::slot_options();
										$cur_date  = (string) ( $row['service_date'] ?? '' );
										$cur_slot  = (string) ( $row['slot_id'] ?? '' );
										?>
										<label class="mns-label" for="edit_service_date">تاریخ خدمت</label>
										<select name="service_date" id="edit_service_date" class="regular-text">
											<?php foreach ( $date_opts as $d ) : ?>
												<option value="<?php echo esc_attr( (string) $d['id'] ); ?>" <?php selected( $cur_date, (string) $d['id'] ); ?>><?php echo esc_html( (string) $d['label'] ); ?></option>
											<?php endforeach; ?>
										</select>
										<label class="mns-label" for="edit_slot_id">بازه</label>
										<select name="slot_id" id="edit_slot_id">
											<?php foreach ( $slots as $sid => $slab ) : ?>
												<option value="<?php echo esc_attr( (string) $sid ); ?>" <?php selected( $cur_slot, (string) $sid ); ?>><?php echo esc_html( $slab ); ?></option>
											<?php endforeach; ?>
										</select>
										<?php if ( $nurse_id > 0 ) : ?>
											<p><label><input type="checkbox" name="force_edit_time" value="1" <?php checked( ! empty( MNS_Admin_Ui::old( 'force_edit_time' ) ) ); ?> /> اجبار تغییر زمان (اگر با پرستار فعلی ناسازگار است)</label></p>
											<label class="mns-label" for="edit_force_reason">دلیل اجبار زمان</label>
											<textarea class="large-text" name="edit_force_reason" id="edit_force_reason" rows="2" placeholder="در صورت تیک اجبار، الزامی است"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'edit_force_reason' ) ); ?></textarea>
										<?php endif; ?>
										<label class="mns-label" for="edit_phone">تلفن تماس</label>
										<input type="text" class="regular-text" dir="ltr" name="contact_phone" id="edit_phone" value="<?php echo esc_attr( (string) MNS_Admin_Ui::old( 'contact_phone', $phone ) ); ?>" />
										<label class="mns-label" for="edit_address">نشانی</label>
										<textarea class="large-text" name="address" id="edit_address" rows="3"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'address', $address ) ); ?></textarea>
										<?php if ( MNS_Geo_Point::for_order( $row ) ) : ?>
											<p class="description">با تغییر نشانی، موقعیتی که بیمار روی نقشه ثبت کرده از این سفارش برداشته می‌شود.</p>
										<?php endif; ?>
										<label class="mns-label" for="edit_notes">یادداشت بیمار</label>
										<textarea class="large-text" name="notes" id="edit_notes" rows="3"><?php echo esc_textarea( (string) MNS_Admin_Ui::old( 'notes', (string) ( $row['notes'] ?? '' ) ) ); ?></textarea>
										<?php if ( $ess ) : ?>
											<h3 class="mns-subhead">اطلاعات ضروری</h3>
											<?php foreach ( $ess as $ek => $ev ) : ?>
												<?php if ( ! is_scalar( $ev ) ) { continue; } ?>
												<?php if ( 0 === strpos( (string) $ek, 'pref_' ) ) : // the patient's nurse wish: kept, not typed. ?>
													<input type="hidden" name="essentials[<?php echo esc_attr( (string) $ek ); ?>]" value="<?php echo esc_attr( (string) $ev ); ?>" />
													<?php if ( 'pref_nurse' === (string) $ek ) : ?>
														<p class="description">پرستار درخواستی بیمار: <strong><?php echo esc_html( MNS_Preferred_Nurse::name( (int) $ev ) ); ?></strong><?php echo empty( $ess['pref_only'] ) ? '' : ' (فقط همین پرستار)'; ?></p>
													<?php endif; ?>
													<?php continue; ?>
												<?php endif; ?>
												<label class="mns-label" for="ess_<?php echo esc_attr( sanitize_key( (string) $ek ) ); ?>"><?php echo esc_html( MNS_Admin_Ui::label( 'essential_key', (string) $ek ) ); ?></label>
												<input type="text" class="regular-text" name="essentials[<?php echo esc_attr( (string) $ek ); ?>]" id="ess_<?php echo esc_attr( sanitize_key( (string) $ek ) ); ?>" value="<?php echo esc_attr( (string) $ev ); ?>" />
											<?php endforeach; ?>
										<?php endif; ?>
										<?php submit_button( 'ذخیره‌ی تغییرات', 'primary', 'submit', false ); ?>
									</form>
								</details>
							</div>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
		MNS_Admin_Ui::footer();
	}

	/**
	 * @param array<string,mixed> $steps Execution steps.
	 */
	private static function render_step_snapshot( array $steps, string $order_status = '' ): void {
		$has = false;
		foreach ( array( 'checklist', 'drug', 'report' ) as $sk ) {
			$block = $steps[ $sk ] ?? null;
			if ( ! is_array( $block ) ) {
				continue;
			}
			$body = self::execution_step_html( $sk, $block );
			if ( '' === $body ) {
				continue;
			}
			$has = true;
			echo '<h3 class="mns-subhead">' . esc_html( MNS_Admin_Ui::label( 'step', $sk ) . ' — ثبت پرستار' ) . '</h3>';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $body;
		}
		if ( ! $has ) {
			$msg = in_array( $order_status, array( 'completed', 'invoiced', 'paid' ), true ) ? 'ثبت نشده' : 'ثبت اجرایی از طرف پرستار هنوز نیست.';
			echo '<p class="mns-muted">' . esc_html( $msg ) . '</p>';
		}
	}

	/**
	 * @param array<string,mixed> $block Step payload.
	 */
	private static function execution_step_html( string $step_key, array $block ): string {
		$state = (string) ( $block['state'] ?? '' );
		if ( in_array( $state, array( 'locked', '' ), true ) ) {
			return '';
		}
		$out = '';
		if ( 'drug' === $step_key && isset( $block['sections']['drugs'] ) && is_array( $block['sections']['drugs'] ) ) {
			$sec  = $block['sections'];
			$out .= '<p class="mns-muted">وضعیت: ' . esc_html( MNS_Admin_Ui::label( 'step_state', $state ) ) . '</p>';
			$file = static function ( $ids ): string {
				$links = array();
				foreach ( (array) $ids as $i => $fid ) {
					$url     = add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( 'mns/v1/files/' . (int) $fid ) );
					$links[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">عکس ' . esc_html( MNS_Format::digits( (string) ( $i + 1 ) ) ) . '</a>';
				}
				return $links ? implode( '، ', $links ) : '—';
			};
			$out .= '<ul class="mns-plain-list">';
			foreach ( $sec['drugs'] as $d ) {
				$route = (string) $d['route'] . ( '' !== (string) ( $d['route__other'] ?? '' ) ? ' (' . $d['route__other'] . ')' : '' );
				$out  .= '<li><strong>' . esc_html( (string) $d['name'] ) . '</strong> · ' . esc_html( implode( ' · ', array_filter( array( (string) $d['dose'], $route, (string) $d['status'], MNS_Drug_Step::YES === $d['needs'] ? 'نیازمند تأیید پزشک' : '', (string) $d['note'] ) ) ) ) . ' · ' . $file( $d['photos'] ) . '</li>';
			}
			$out .= '</ul>';
			if ( 'rx' === ( $sec['path'] ?? '' ) ) {
				$out .= '<p>نسخه: ' . $file( $sec['rx_photos'] ?? array() ) . ( ! empty( $sec['rx_doctor'] ) ? ' · ' . esc_html( (string) $sec['rx_doctor'] ) : '' ) . '</p>';
			}
			if ( ! empty( $sec['consult'] ) ) {
				$c    = $sec['consult'];
				$out .= '<p><strong>مشاوره‌ی پزشک: ' . esc_html( MNS_Drug_Step::RESULTS[ $c['result'] ] ?? '' ) . '</strong> · ' . esc_html( (string) $c['at'] ) . ' UTC' . ( ! empty( $c['note'] ) ? ' · ' . esc_html( (string) $c['note'] ) : '' ) . '</p>';
			}
			if ( ! empty( $sec['attempts'] ) ) {
				$out .= '<p class="mns-muted">تماس بی‌پاسخ: ' . esc_html( MNS_Format::digits( (string) count( $sec['attempts'] ) ) ) . ' بار</p>';
			}
			return $out;
		}
		if ( 'report' === $step_key && isset( $block['sections']['values'] ) && is_array( $block['sections']['values'] ) ) {
			$values = $block['sections']['values'];
			$out   .= '<p class="mns-muted">وضعیت: ' . esc_html( MNS_Admin_Ui::label( 'step_state', $state ) ) . '</p>';
			foreach ( MNS_Report_Form::visible_steps( $values ) as $st ) {
				// A section this order's report did not have (or left empty) is not listed.
				if ( 'extra' === $st['key'] && ! array_intersect_key( $values, array_flip( array_column( $st['fields'], 'key' ) ) ) ) {
					continue;
				}
				$out .= '<p><strong>' . esc_html( (string) $st['title'] ) . '</strong></p><ul class="mns-plain-list">';
				foreach ( $st['fields'] as $f ) {
					$raw = $values[ $f['key'] ] ?? '';
					if ( 'photo' === $f['type'] ) {
						$disp = array() === (array) $raw || '' === $raw ? '—' : MNS_Format::digits( (string) count( (array) $raw ) ) . ' عکس';
					} elseif ( 'check' === $f['type'] ) {
						$disp = '' === $raw ? '—' : 'تأیید';
					} else {
						$disp    = '' === $raw ? '—' : (string) $raw;
						$written = (string) ( $values[ $f['key'] . MNS_Checklist::OTHER_SUFFIX ] ?? '' );
						$disp   .= '' !== $written ? ' — ' . $written : '';
					}
					$out .= '<li>' . esc_html( (string) $f['label'] ) . ': <strong>' . esc_html( $disp ) . '</strong></li>';
				}
				$out .= '</ul>';
			}
			return $out;
		}
		if ( 'checklist' === $step_key && ! empty( $block['by_service'] ) && is_array( $block['by_service'] ) ) {
			$tpl = isset( $block['tpl'] ) && is_array( $block['tpl'] ) ? $block['tpl'] : array();
			$out .= '<p class="mns-muted">وضعیت: ' . esc_html( MNS_Admin_Ui::label( 'step_state', $state ) ) . '</p>';
			if ( ! empty( $block['notes'] ) ) {
				$out .= '<p><strong>یادداشت پرستار:</strong> ' . esc_html( (string) $block['notes'] ) . '</p>';
			}
			$bought = MNS_Pricing::clean_consumables( $block['consumables'] ?? array() );
			if ( $bought ) {
				$out .= '<p><strong>اقلام مصرفی تهیه‌شده توسط پرستار</strong></p><ul class="mns-plain-list">';
				foreach ( $bought as $row ) {
					$out .= '<li>' . esc_html( $row['name'] ) . ': <strong>' . esc_html( MNS_Admin_Ui::money( $row['amount'] ) ) . '</strong>' . ( '' !== $row['note'] ? ' — ' . esc_html( $row['note'] ) : '' ) . '</li>';
				}
				$out .= '</ul>';
			}
			$asked = array();
			foreach ( $block['by_service'] as $sid => $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$sid_s  = (string) $sid;
				$values = isset( $entry['values'] ) && is_array( $entry['values'] ) ? $entry['values'] : array();
				$acks   = isset( $entry['warn_ack'] ) && is_array( $entry['warn_ack'] ) ? $entry['warn_ack'] : array();
				$steps  = isset( $tpl[ $sid_s ]['steps'] ) && is_array( $tpl[ $sid_s ]['steps'] ) ? MNS_Checklist::supported_steps( $tpl[ $sid_s ]['steps'] ) : array();
				$kept   = array();
				foreach ( MNS_Checklist::once_per_order( $steps, $asked ) as $st ) {
					$kept = array_merge( $kept, array_column( $st['fields'], 'key' ) );
				}
				foreach ( $steps as $i => $st ) {
					// A shared item asked in an earlier service is listed here only if this one holds its own answer.
					$steps[ $i ]['fields'] = array_values(
						array_filter(
							(array) $st['fields'],
							static function ( $f ) use ( $kept, $values ): bool {
								return in_array( $f['key'] ?? '', $kept, true ) || isset( $values[ $f['key'] ?? '' ] );
							}
						)
					);
				}
				$steps  = array_values( array_filter( $steps, static function ( $st ): bool { return ! empty( $st['fields'] ); } ) );
				$svc    = class_exists( 'MNS_Services', true ) ? MNS_Services::get( (int) $sid_s ) : null;
				$title  = $svc ? (string) ( $svc['name'] ?? $sid_s ) : $sid_s;
				$out   .= '<div class="mns-cl-ans"><h4>' . esc_html( $title ) . '</h4>';
				if ( ! $steps && $values ) {
					$out .= '<ul class="mns-plain-list">';
					foreach ( $values as $vk => $vv ) {
						$out .= '<li><span class="mns-muted">' . esc_html( (string) $vk ) . ':</span> ' . esc_html( is_array( $vv ) ? implode( '، ', array_map( 'strval', $vv ) ) : (string) $vv ) . '</li>';
					}
					$out .= '</ul></div>';
					continue;
				}
				foreach ( $steps as $st ) {
					if ( ! is_array( $st ) ) {
						continue;
					}
					$out .= '<p><strong>' . esc_html( (string) ( $st['title'] ?? '' ) ) . '</strong></p><ul class="mns-plain-list">';
					foreach ( (array) ( $st['fields'] ?? array() ) as $f ) {
						if ( ! is_array( $f ) || empty( $f['key'] ) ) {
							continue;
						}
						$fkey = (string) $f['key'];
						$flab = (string) ( $f['label'] ?? $fkey );
						$raw  = $values[ $fkey ] ?? null;
						if ( null === $raw || '' === $raw || array() === $raw ) {
							$disp = '—';
						} elseif ( is_array( $raw ) ) {
							$disp = implode( '، ', array_map( 'strval', $raw ) );
						} elseif ( 'check' === (string) ( $f['type'] ?? '' ) ) {
							$disp = ( '1' === (string) $raw || 'yes' === (string) $raw ) ? 'تأیید' : (string) $raw;
						} else {
							$disp = (string) $raw;
							if ( ! empty( $f['unit'] ) && '' !== $disp ) {
								$disp .= ' ' . (string) $f['unit'];
							}
						}
						if ( 'extra' === (string) ( $f['type'] ?? '' ) && '—' !== $disp ) {
							$disp = MNS_Format::digits( $disp ) . ' بار · هر بار ' . MNS_Admin_Ui::money( (int) ( $f['price'] ?? 0 ) );
						}
						$written = trim( (string) ( $values[ $fkey . ( 'extra' === (string) ( $f['type'] ?? '' ) ? MNS_Checklist::NOTE_SUFFIX : MNS_Checklist::OTHER_SUFFIX ) ] ?? '' ) );
						if ( '' !== $written ) {
							$disp .= ' — ' . $written;
						}
						$flag = ! empty( $acks[ $fkey ] ) ? ' <span class="mns-flag-chip mns-flag-chip--neutral">عدد تأییدشده با هشدار</span>' : '';
						$out .= '<li>' . esc_html( $flab ) . ': <strong>' . esc_html( $disp ) . '</strong>' . $flag . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					$out .= '</ul>';
				}
				$out .= '</div>';
			}
			return $out;
		}
		if ( ! empty( $block['by_service'] ) && is_array( $block['by_service'] ) ) {
			foreach ( $block['by_service'] as $svc_name => $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				// Legacy flat list shape (pre–T-M).
				if ( isset( $group['values'] ) ) {
					continue;
				}
				$out .= '<p><strong>' . esc_html( (string) $svc_name ) . '</strong></p><ul class="mns-plain-list">';
				foreach ( $group as $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$lab = (string) ( $item['label'] ?? $item['name'] ?? $item['id'] ?? '' );
					$done = ! empty( $item['done'] ) || ! empty( $item['checked'] );
					$note = (string) ( $item['note'] ?? $item['text'] ?? '' );
					$out .= '<li>' . ( $done ? '✓ ' : '○ ' ) . esc_html( $lab );
					if ( '' !== $note ) {
						$out .= ' <span class="mns-muted">— ' . esc_html( $note ) . '</span>';
					}
					$out .= '</li>';
				}
				$out .= '</ul>';
			}
		}
		if ( ! empty( $block['items'] ) && is_array( $block['items'] ) ) {
			$out .= '<ul class="mns-plain-list">';
			foreach ( $block['items'] as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$lab = (string) ( $item['label'] ?? $item['name'] ?? $item['id'] ?? '' );
				$done = ! empty( $item['done'] ) || ! empty( $item['checked'] );
				$note = (string) ( $item['note'] ?? $item['text'] ?? '' );
				$out .= '<li>' . ( $done ? '✓ ' : '○ ' ) . esc_html( $lab );
				if ( '' !== $note ) {
					$out .= ' <span class="mns-muted">— ' . esc_html( $note ) . '</span>';
				}
				$out .= '</li>';
			}
			$out .= '</ul>';
		}
		if ( ! empty( $block['sections'] ) && is_array( $block['sections'] ) ) {
			foreach ( $block['sections'] as $sec_key => $sec ) {
				if ( ! is_array( $sec ) ) {
					$out .= '<p>' . esc_html( (string) $sec ) . '</p>';
					continue;
				}
				$title = (string) ( $sec['title'] ?? $sec_key );
				$text  = (string) ( $sec['text'] ?? $sec['body'] ?? $sec['value'] ?? '' );
				if ( '' !== $title ) {
					$out .= '<p><strong>' . esc_html( $title ) . '</strong></p>';
				}
				if ( '' !== $text ) {
					$out .= '<p>' . esc_html( $text ) . '</p>';
				}
			}
		}
		return $out;
	}

	/**
	 * @return array<int,array{id:string,label:string}>
	 */
	private static function edit_date_options( int $horizon ): array {
		$tz  = wp_timezone();
		$now = MNS_Time::dt( 'now', $tz );
		$out = array();
		for ( $i = 0; $i <= $horizon; $i++ ) {
			$day = $now->modify( '+' . $i . ' days' );
			$rel = 0 === $i ? 'امروز' : ( 1 === $i ? 'فردا' : '' );
			$label = MNS_Format::jdate_short( $day->format( 'Y-m-d' ) . ' 12:00:00' ) . ( '' !== $rel ? ' (' . $rel . ')' : '' );
			$out[] = array(
				'id'    => $day->format( 'Y-m-d' ),
				'label' => $label,
			);
		}
		return $out;
	}

	private static function detail_back( int $oid ): array {
		return array( 'action' => 'view', 'id' => $oid );
	}

	private static function actor_role_label( string $role ): string {
		$map = array(
			'admin'   => 'اپراتور',
			'nurse'   => 'پرستار',
			'patient' => 'بیمار',
			'system'  => 'سیستم',
		);
		return $map[ $role ] ?? ( $role ? '—' : 'سیستم' );
	}

	private static function nurse_phone( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}
		if ( class_exists( '\DrPlus\Utils\User', false ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			return (string) \DrPlus\Utils\User::get_phone( $user_id );
		}
		foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $mk ) {
			$v = (string) get_user_meta( $user_id, $mk, true );
			if ( '' !== $v ) {
				return $v;
			}
		}
		return '';
	}

	private static function nurse_rating_summary( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '—';
		}
		global $wpdb;
		$sv    = MNS_DB::table( 'surveys' );
		$srows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT scores FROM {$sv} WHERE nurse_user_id = %d AND status = 'submitted' AND scores IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		);
		$sum = 0.0;
		$cnt = 0;
		foreach ( (array) $srows as $json ) {
			$sc = json_decode( (string) $json, true );
			if ( ! is_array( $sc ) ) {
				continue;
			}
			$vals = array_filter(
				array_map( 'floatval', array_intersect_key( $sc, array_flip( array( 'science', 'ethics', 'order' ) ) ) )
			);
			if ( empty( $vals ) ) {
				continue;
			}
			$sum += array_sum( $vals ) / count( $vals );
			++$cnt;
		}
		if ( $cnt <= 0 ) {
			return '—';
		}
		return MNS_Admin_Ui::fa_n( round( $sum / $cnt, 1 ) ) . ' (' . MNS_Admin_Ui::fa_n( $cnt ) . ' نظر)';
	}

	private static function order_is_unassigned( array $row ): bool {
		return 'submitted' === (string) ( $row['status'] ?? '' ) && empty( $row['nurse_user_id'] );
	}

	private static function order_is_urgent( array $row ): bool {
		if ( 'needs_review' === (string) ( $row['status'] ?? '' ) ) {
			return true;
		}
		if ( ! self::order_is_unassigned( $row ) ) {
			return false;
		}
		$mins = (int) MNS_Settings::get( 'admin_alert_unassigned_min' );
		if ( $mins <= 0 ) {
			$mins = 120;
		}
		$slot   = (string) ( $row['slot_id'] ?? '' );
		$date   = (string) ( $row['service_date'] ?? '' );
		$start  = ( $date && $slot ) ? MNS_Time::slot_start_ts( $date, $slot ) : 0;
		return $start > 0 && $start - MNS_Time::now() <= ( $mins * 60 ) && $start > MNS_Time::now();
	}

	private static function order_is_late( array $row ): bool {
		$status = (string) ( $row['status'] ?? '' );
		if ( 'assigned' !== $status ) {
			return false;
		}
		$mins = (int) MNS_Settings::get( 'admin_alert_late_min' );
		if ( $mins <= 0 ) {
			$mins = 30;
		}
		$slot  = (string) ( $row['slot_id'] ?? '' );
		$date  = (string) ( $row['service_date'] ?? '' );
		$start = ( $date && $slot ) ? MNS_Time::slot_start_ts( $date, $slot ) : 0;
		return $start > 0 && MNS_Time::now() >= ( $start + ( $mins * 60 ) );
	}

	private static function detail_alert_chips( array $row ): string {
		$out = '';
		if ( self::order_is_urgent( $row ) ) {
			$out .= MNS_Admin_Ui::flag_chip( 'فوری', 'warn' );
		}
		if ( self::order_is_late( $row ) ) {
			$out .= MNS_Admin_Ui::flag_chip( 'تأخیر', 'danger' );
		}
		if ( self::order_is_unassigned( $row ) ) {
			$out .= MNS_Admin_Ui::flag_chip( 'بدون پرستار', 'danger' );
		}
		return $out;
	}

	private static function suggested_invoice_amount( array $row, $svc ): int {
		return MNS_Pricing::order_total( (int) $row['id'] );
	}

	private static function render_nurse_picker( string $input_name, int $selected_id ): void {
		$rows   = MNS_Admin_Ui::approved_nurse_rows();
		$sel_nm = '';
		foreach ( $rows as $r ) {
			if ( (int) $r['id'] === $selected_id ) {
				$sel_nm = (string) $r['name'];
				break;
			}
		}
		$nurses_json = wp_json_encode( $rows );
		?>
		<div class="mns-nurse-picker" data-mns-nurse-picker data-nurses="<?php echo esc_attr( $nurses_json ); ?>">
			<label class="mns-label" for="<?php echo esc_attr( $input_name ); ?>_search">پرستار</label>
			<input type="search" id="<?php echo esc_attr( $input_name ); ?>_search" data-mns-picker-input placeholder="جستجو…" value="<?php echo esc_attr( $sel_nm ); ?>" autocomplete="off" />
			<input type="hidden" name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo esc_attr( (string) $selected_id ); ?>" />
			<div class="mns-picker-list" data-mns-picker-list hidden></div>
		</div>
		<?php
	}

	/**
	 * @param array<string,mixed> $row Order.
	 * @param array<string,mixed> $params Fields to apply (patch_for rules + address/phone for admin).
	 */
	private static function apply_admin_order_edit( array $row, array $params ): void {
		if ( ! in_array( (string) $row['status'], array( 'submitted', 'assigned' ), true ) ) {
			throw MNS_Error::bad_state();
		}
		$force_time = ! empty( $params['force_edit_time'] );
		$force_reason = isset( $params['edit_force_reason'] ) ? trim( sanitize_textarea_field( (string) $params['edit_force_reason'] ) ) : '';

		$new_date = null;
		if ( array_key_exists( 'service_date', $params ) ) {
			$new_date = sanitize_text_field( (string) $params['service_date'] );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $new_date ) ) {
				throw MNS_Error::validation( 'تاریخ خدمت نامعتبر است.' );
			}
		}
		$new_slot = null;
		if ( array_key_exists( 'slot_id', $params ) ) {
			$new_slot = sanitize_text_field( (string) $params['slot_id'] );
			$slots    = MNS_Admin_Ui::slot_options();
			if ( ! isset( $slots[ $new_slot ] ) ) {
				throw MNS_Error::validation( 'بازه‌ی زمانی نامعتبر است.' );
			}
		}
		$time_changed = ( null !== $new_date && (string) ( $row['service_date'] ?? '' ) !== $new_date )
			|| ( null !== $new_slot && (string) ( $row['slot_id'] ?? '' ) !== $new_slot );
		if ( $time_changed ) {
			$eff_date = null !== $new_date ? $new_date : (string) ( $row['service_date'] ?? '' );
			$eff_slot = null !== $new_slot ? $new_slot : (string) ( $row['slot_id'] ?? '' );
			$nurse_id = (int) ( $row['nurse_user_id'] ?? 0 );
			if ( $nurse_id > 0 && class_exists( 'MNS_Eligibility', true ) ) {
				$scope = array(
					'service_id'    => (int) $row['service_id'],
					'province_code' => (string) ( $row['province_code'] ?? '' ),
					'city_id'       => (int) ( $row['city_id'] ?? 0 ),
					'district_no'   => (int) ( $row['district_no'] ?? 0 ),
					'service_date'  => $eff_date,
					'slot_id'       => $eff_slot,
					'gender_pref'   => (string) ( $row['gender_pref'] ?? '' ),
				);
				if ( class_exists( 'MNS_Order_Items', true ) ) {
					$irows = MNS_Order_Items::for_order( (int) $row['id'] );
					$sids  = array();
					foreach ( (array) $irows as $li ) {
						$sids[] = (int) ( $li['service_id'] ?? 0 );
					}
					if ( $sids ) {
						$scope['service_ids'] = $sids;
					}
				}
				$eligible = array_map(
					static function ( $r ) {
						return (int) ( $r['user_id'] ?? 0 );
					},
					MNS_Eligibility::nurses_for( $scope )
				);
				if ( ! in_array( $nurse_id, $eligible, true ) ) {
					if ( ! $force_time || '' === $force_reason ) {
						throw MNS_Error::validation( 'پرستار تخصیص‌یافته برای زمان جدید واجد نیست؛ اجبار + دلیل لازم است.' );
					}
				}
			}
		}

		$fields  = array();
		$formats = array();
		$edits   = array();
		$before  = array();
		$after   = array();
		if ( null !== $new_date && (string) ( $row['service_date'] ?? '' ) !== $new_date ) {
			$old = (string) ( $row['service_date'] ?? '' );
			$fields['service_date'] = $new_date;
			$formats[]              = '%s';
			$edits[]                = array( 'field' => 'service_date', 'old' => $old, 'new' => $new_date );
			$before['service_date'] = $old;
			$after['service_date']  = $new_date;
		}
		if ( null !== $new_slot && (string) ( $row['slot_id'] ?? '' ) !== $new_slot ) {
			$old = (string) ( $row['slot_id'] ?? '' );
			$fields['slot_id'] = $new_slot;
			$formats[]         = '%s';
			$edits[]           = array( 'field' => 'slot_id', 'old' => $old, 'new' => $new_slot );
			$before['slot_id'] = $old;
			$after['slot_id']  = $new_slot;
		}
		if ( array_key_exists( 'notes', $params ) ) {
			$new = sanitize_textarea_field( (string) $params['notes'] );
			$new = function_exists( 'mb_substr' ) ? mb_substr( $new, 0, 500 ) : substr( $new, 0, 500 );
			$old = (string) ( $row['notes'] ?? '' );
			if ( $new !== $old ) {
				$fields['notes'] = $new;
				$formats[]       = '%s';
				$edits[]         = array( 'field' => 'notes', 'old' => $old, 'new' => $new );
				$before['notes'] = $old;
				$after['notes']  = $new;
			}
		}
		if ( array_key_exists( 'contact_phone', $params ) ) {
			$new = sanitize_text_field( (string) $params['contact_phone'] );
			$old = (string) ( $row['contact_phone'] ?? '' );
			if ( $new !== $old ) {
				$fields['contact_phone'] = $new;
				$formats[]               = '%s';
				$edits[]                 = array( 'field' => 'contact_phone', 'old' => $old, 'new' => $new );
				$before['contact_phone'] = $old;
				$after['contact_phone']  = $new;
			}
		}
		if ( array_key_exists( 'address', $params ) ) {
			$new = sanitize_textarea_field( (string) $params['address'] );
			$new = function_exists( 'mb_substr' ) ? mb_substr( $new, 0, 500 ) : substr( $new, 0, 500 );
			$old = (string) ( $row['address'] ?? '' );
			if ( $new !== $old ) {
				$fields['address'] = $new;
				$formats[]         = '%s';
				$edits[]           = array( 'field' => 'address', 'old' => $old, 'new' => $new );
				$before['address'] = $old;
				$after['address']  = $new;
			}
		}
		if ( array_key_exists( 'essentials', $params ) && is_array( $params['essentials'] ) ) {
			$svc = MNS_Services::get( (int) $row['service_id'] );
			if ( $svc ) {
				MNS_Orders::validate_essentials( $svc, $params['essentials'] );
			}
			$new = wp_json_encode( $params['essentials'] );
			$old = (string) ( $row['essentials'] ?? '' );
			if ( $new !== $old ) {
				$fields['essentials']  = $new;
				$formats[]             = '%s';
				$edits[]               = array( 'field' => 'essentials', 'old' => $old, 'new' => $new );
				$before['essentials']  = $old;
				$after['essentials']   = $new;
			}
		}
		if ( empty( $fields ) ) {
			return;
		}
		$fields['updated_at'] = MNS_Time::now_utc();
		$formats[]            = '%s';
		global $wpdb;
		$r = $wpdb->update( MNS_DB::table( 'orders' ), $fields, array( 'id' => (int) $row['id'] ), $formats, array( '%d' ) );
		if ( false === $r ) {
			throw MNS_Error::server();
		}
		if ( isset( $fields['address'] ) ) {
			MNS_Geo_Point::set_order( $row, null ); // the old pin belongs to the old address.
		}
		$actor = get_current_user_id();
		foreach ( $edits as $e ) {
			$wpdb->insert(
				MNS_DB::table( 'order_edits' ),
				array(
					'order_id'   => (int) $row['id'],
					'field'      => $e['field'],
					'old_value'  => $e['old'],
					'new_value'  => $e['new'],
					'edited_by'  => $actor,
					'created_at' => MNS_Time::now_utc(),
				)
			);
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'edit', 'order', (int) $row['id'], $before, $after );
		}
		$moved = isset( $fields['service_date'] ) || isset( $fields['slot_id'] );
		if ( ! empty( $row['nurse_user_id'] ) && class_exists( 'MNS_Notifications', true ) ) {
			MNS_Notifications::add( (int) $row['nurse_user_id'], $moved ? 'order_time_changed' : 'patient_edit', (int) $row['id'] );
		}
		if ( ! $moved && ! empty( $row['nurse_user_id'] ) && class_exists( 'MNS_Sms', true ) ) {
			try {
				MNS_Sms::order_edited( $row );
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// An SMS failure must not undo the saved edit.
			}
		}
		// Support moved the visit: patient and assigned nurse get «تغییر زمان سفارش» (SMS page, two events).
		if ( $moved && class_exists( 'MNS_Sms', true ) ) {
			$fresh = MNS_Order_Machine::get_order( (int) $row['id'] );
			if ( is_array( $fresh ) ) {
				try {
					MNS_Sms::time_changed( $fresh );
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// An SMS failure must not undo the saved edit.
				}
			}
		}
	}

	public static function handle_edit(): void {
		self::guard_post( 'mns_monitor_edit' );
		$oid = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$back = self::detail_back( $oid );
		$order = $oid ? MNS_Order_Machine::get_order( $oid ) : null;
		if ( ! is_array( $order ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, __( 'سفارش یافت نشد.', 'medyar-nursing-services' ), $back, wp_unslash( $_POST ) );
		}
		$ess = array();
		if ( isset( $_POST['essentials'] ) && is_array( $_POST['essentials'] ) ) {
			foreach ( $_POST['essentials'] as $k => $v ) {
				$key = preg_replace( '/[^a-z0-9_]/i', '', (string) $k );
				if ( '' === $key ) {
					continue;
				}
				$ess[ $key ] = sanitize_text_field( wp_unslash( (string) $v ) );
			}
		}
		$params = array(
			'notes'             => isset( $_POST['notes'] ) ? wp_unslash( (string) $_POST['notes'] ) : null,
			'contact_phone'     => isset( $_POST['contact_phone'] ) ? wp_unslash( (string) $_POST['contact_phone'] ) : null,
			'address'           => isset( $_POST['address'] ) ? wp_unslash( (string) $_POST['address'] ) : null,
			'essentials'        => $ess ? $ess : null,
			'service_date'      => isset( $_POST['service_date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['service_date'] ) ) : null,
			'slot_id'           => isset( $_POST['slot_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['slot_id'] ) ) : null,
			'force_edit_time'   => ! empty( $_POST['force_edit_time'] ),
			'edit_force_reason' => isset( $_POST['edit_force_reason'] ) ? wp_unslash( (string) $_POST['edit_force_reason'] ) : '',
		);
		try {
			self::apply_admin_order_edit( $order, array_filter( $params, static function ( $v ) {
				return null !== $v;
			} ) );
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'saved', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, $e->getMessage(), $back, wp_unslash( $_POST ) );
		}
	}

	public static function handle_issue(): void {
		self::guard_post( 'mns_monitor_issue' );
		$oid = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$back = self::detail_back( $oid );
		$raw = isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['amount'] ) ) : '';
		$raw = preg_replace( '/[^\d]/', '', $raw );
		$amount = absint( $raw );
		try {
			$inv = MNS_Invoices::issue_for_order( $oid, get_current_user_id(), $amount );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'invoice', 'order', $oid, null, array( 'invoice_id' => (int) ( is_array( $inv ) ? ( $inv['id'] ?? 0 ) : 0 ), 'amount' => $amount ) );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'invoice_issued', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, $e->getMessage(), $back, wp_unslash( $_POST ) );
		}
	}

	public static function handle_pay_sms(): void {
		self::guard_post( 'mns_monitor_pay_sms' );
		$oid     = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$invoice = isset( $_POST['invoice_id'] ) ? (int) $_POST['invoice_id'] : 0;
		$back    = self::detail_back( $oid );
		$result  = MNS_Invoice_Sms::resend( $invoice );
		if ( empty( $result['ok'] ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, $result['message'], $back );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'invoice', 'order', $oid, null, array( 'invoice_id' => $invoice, 'sms' => 'pay_link' ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'pay_sms_sent', $back );
	}

	public static function handle_pay(): void {
		self::guard_post( 'mns_monitor_pay' );
		$oid = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$back = self::detail_back( $oid );
		$id = isset( $_POST['invoice_id'] ) ? (int) $_POST['invoice_id'] : 0;
		$method = 'zarinpal';
		$tracking = isset( $_POST['tracking'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['tracking'] ) ) : '';
		$credit = true; // the money reached Medyar.
		try {
			MNS_Invoices::record_payment( $id, $method, $tracking, get_current_user_id(), $credit );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'pay', 'invoice', $id, null, array( 'method' => $method, 'tracking' => $tracking, 'order_id' => $oid, 'credit_nurse' => $credit ? 1 : 0 ) );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'payment_recorded', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, $e->getMessage(), $back, wp_unslash( $_POST ) );
		}
	}
	public static function handle_assign(): void {
		self::guard_post( 'mns_monitor_assign' );
		$oid   = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$nurse = isset( $_POST['nurse_id'] ) ? (int) $_POST['nurse_id'] : 0;
		$force = ! empty( $_POST['force'] );
		$back  = self::detail_back( $oid );
		$force_reason = isset( $_POST['force_reason'] ) ? trim( sanitize_textarea_field( wp_unslash( (string) $_POST['force_reason'] ) ) ) : '';
		$reassign_reason = isset( $_POST['reassign_reason'] ) ? trim( sanitize_textarea_field( wp_unslash( (string) $_POST['reassign_reason'] ) ) ) : '';
		$prev = 0;
		$order = $oid ? MNS_Order_Machine::get_order( $oid ) : null;
		if ( is_array( $order ) ) {
			$prev = (int) ( $order['nurse_user_id'] ?? 0 );
		}
		if ( $force && '' === $force_reason ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, 'برای تخصیص اجباری، دلیل را وارد کنید.', $back, wp_unslash( $_POST ) );
		}
		if ( $prev > 0 && $nurse > 0 && $nurse !== $prev && '' === $reassign_reason ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, 'برای تغییر پرستار، دلیل الزامی است.', $back, wp_unslash( $_POST ) );
		}
		if ( $nurse <= 0 ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, 'پرستار را انتخاب کنید.', $back, wp_unslash( $_POST ) );
		}
		$is_reassign = $prev > 0 && $nurse !== $prev;
		try {
			MNS_Assignment::admin_set_nurse( $oid, $nurse, get_current_user_id(), $force );
			if ( $is_reassign && '' !== $reassign_reason ) {
				global $wpdb;
				$wpdb->insert(
					MNS_DB::table( 'order_log' ),
					array(
						'order_id'      => $oid,
						'actor_user_id' => get_current_user_id(),
						'actor_role'    => 'admin',
						'action'        => 'note',
						'from_status'   => (string) ( $order['status'] ?? 'assigned' ),
						'to_status'     => (string) ( $order['status'] ?? 'assigned' ),
						'payload'       => wp_json_encode( array( 'note' => 'دلیل تغییر پرستار: ' . $reassign_reason ) ),
						'created_at'    => MNS_Time::now_utc(),
					)
				);
			}
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log(
					$is_reassign ? 'reassign' : 'assign',
					'order',
					$oid,
					null,
					array(
						'nurse_user_id'  => $nurse,
						'force'          => $force,
						'force_reason'   => $force_reason,
						'reassign_reason'=> $reassign_reason,
					)
				);
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'assigned', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, $e->getMessage(), $back, wp_unslash( $_POST ) );
		}
	}

	public static function handle_cancel(): void {
		self::guard_post( 'mns_monitor_cancel' );
		$oid    = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['reason'] ) ) : '';
		$fault  = isset( $_POST['fault'] ) ? sanitize_key( wp_unslash( (string) $_POST['fault'] ) ) : '';
		$back   = self::detail_back( $oid );
		$counts = ( 'nurse' === $fault ) ? 1 : 0;
		try {
			MNS_Order_Machine::transition(
				'cancel_admin',
				array(
					'order_id'                => $oid,
					'reason'                  => $reason,
					'actor_user_id'           => get_current_user_id(),
					'actor_role'              => 'admin',
					'cancel_counts_for_nurse' => $counts,
					'fault'                   => $fault,
				)
			);
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'cancel_admin', 'order', $oid, null, array( 'reason' => $reason, 'fault' => $fault ) );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'cancelled', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, $e->getMessage(), $back, wp_unslash( $_POST ) );
		}
	}

	public static function handle_note(): void {
		self::guard_post( 'mns_monitor_note' );
		$oid  = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['note'] ) ) : '';
		$back = self::detail_back( $oid );
		if ( $oid && '' !== $note ) {
			global $wpdb;
			$wpdb->insert(
				MNS_DB::table( 'order_log' ),
				array(
					'order_id'      => $oid,
					'actor_user_id' => get_current_user_id(),
					'actor_role'    => 'admin',
					'action'        => 'note',
					'from_status'   => null,
					'to_status'     => null,
					'payload'       => wp_json_encode( array( 'note' => $note ) ),
					'created_at'    => MNS_Time::now_utc(),
				)
			);
			if ( class_exists( 'MNS_Notes', true ) ) {
				MNS_Notes::add( 'order', $oid, $note );
			}
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'note', 'order', $oid, null, array( 'note' => $note ) );
			}
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'saved', $back );
	}

	public static function handle_start(): void {
		self::guard_post( 'mns_monitor_start' );
		$oid  = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$back = self::detail_back( $oid );
		try {
			MNS_Order_Machine::transition(
				'start',
				array(
					'order_id'      => $oid,
					'actor_user_id' => get_current_user_id(),
					'actor_role'    => 'admin',
				)
			);
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'start', 'order', $oid, null, array( 'by' => 'admin' ) );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'started', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, $e->getMessage(), $back, wp_unslash( $_POST ) );
		}
	}

	public static function handle_end(): void {
		self::guard_post( 'mns_monitor_end' );
		$oid  = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$back = self::detail_back( $oid );
		try {
			MNS_Order_Machine::transition(
				'end',
				array(
					'order_id'      => $oid,
					'actor_user_id' => get_current_user_id(),
					'actor_role'    => 'admin',
				)
			);
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log( 'end', 'order', $oid, null, array( 'by' => 'admin' ) );
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'ended', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, $e->getMessage(), $back, wp_unslash( $_POST ) );
		}
	}

	public static function handle_unlock(): void {
		self::guard_post( 'mns_monitor_unlock' );
		$oid    = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$step   = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( (string) $_POST['step'] ) ) : '';
		$reason = isset( $_POST['unlock_reason'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['unlock_reason'] ) ) : '';
		$back   = self::detail_back( $oid );
		if ( '' === $reason ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, 'برای باز کردن مرحله، دلیل را وارد کنید.', $back, wp_unslash( $_POST ) );
			return;
		}
		try {
			MNS_Execution::unlock( $oid, $step, get_current_user_id() );
			if ( class_exists( 'MNS_Audit', true ) ) {
				MNS_Audit::log(
					'unlock',
					'order',
					$oid,
					null,
					array(
						'step'   => $step,
						'reason' => $reason,
					)
				);
			}
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_MONITOR, 'step_unlocked', $back );
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, $e->getMessage(), $back, wp_unslash( $_POST ) );
		}
	}

	private static function guard_post( string $nonce_action ): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( MNS_Roles::CAP_MANAGE ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_MONITOR, __( 'دسترسی ندارید.', 'medyar-nursing-services' ) );
		}
		check_admin_referer( $nonce_action );
	}
}

