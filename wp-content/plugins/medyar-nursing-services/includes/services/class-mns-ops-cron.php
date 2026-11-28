<?php
/**
 * Ops cron: needs_review + admin alert digest (T-L.6).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Ops_Cron {

	public const HOOK        = 'mns_hourly_needs_review';
	public const HOOK_OLD    = 'mns_daily_needs_review';
	public const HOOK_DIGEST = 'mns_admin_alert_digest_tick';
	public const OPT_SENT    = 'mns_admin_digest_last_sent_ymd';
	public const OPT_ENABLE  = 'mns_admin_digest_enabled';
	public const OPT_DEDUPE  = 'mns_admin_digest_fingerprint';

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
		add_action( self::HOOK, array( __CLASS__, 'run_needs_review' ) );
		add_action( self::HOOK_DIGEST, array( __CLASS__, 'digest_tick' ) );
		add_action( 'mns_order_transitioned', array( __CLASS__, 'on_transition' ), 10, 1 );
		add_action( 'admin_post_mns_digest_test', array( __CLASS__, 'handle_test_digest' ) );
	}

	public static function ensure_scheduled(): void {
		// The old daily 21:00 job moved every «پایان خدمت» order to «نیازمند بررسی» (and so blocked its invoice).
		if ( wp_next_scheduled( self::HOOK_OLD ) ) {
			wp_clear_scheduled_hook( self::HOOK_OLD );
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
		if ( ! wp_next_scheduled( self::HOOK_DIGEST ) ) {
			wp_schedule_event( time() + 120, 'hourly', self::HOOK_DIGEST );
		}
	}

	/**
	 * Orders whose time passed without anything happening go to support (owner decision 2026-11-27):
	 * - assigned, and the service day ended without «شروع خدمت» → needs_review (reason not_started);
	 * - submitted (no nurse) and the slot already began → needs_review (reason no_nurse).
	 * «پایان خدمت» orders are left alone: the nurse may still be filling the report, and the invoice follows it.
	 */
	public static function run_needs_review(): void {
		if ( class_exists( 'MNS_Sms', true ) ) {
			try {
				MNS_Sms::hourly_reminders(); // «فردا نوبت دارید» (18:00) + report reminder.
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}
		global $wpdb;
		$table = MNS_DB::table( 'orders' );
		$today = MNS_Time::today_tehran();
		$alive = class_exists( 'MNS_Trash', true ) ? ' AND ' . MNS_Trash::alive_sql() : '';

		$late = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE status = 'assigned' AND service_date < %s{$alive} ORDER BY id ASC LIMIT 100", $today ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		foreach ( (array) $late as $id ) {
			self::to_review( (int) $id, 'assigned', 'not_started' );
		}

		$waiting = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, service_date, slot_id FROM {$table} WHERE status = 'submitted' AND service_date <= %s{$alive} ORDER BY id ASC LIMIT 200", $today ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		foreach ( (array) $waiting as $row ) {
			if ( MNS_Time::slot_started( (string) $row['service_date'], (string) $row['slot_id'] ) ) {
				self::to_review( (int) $row['id'], 'submitted', 'no_nurse' );
			}
		}
	}

	private static function to_review( int $order_id, string $from, string $reason ): void {
		try {
			MNS_Order_Machine::transition(
				'needs_review',
				array(
					'order_id'      => $order_id,
					'from_status'   => $from,
					'reason'        => $reason,
					'actor_user_id' => 0,
					'actor_role'    => 'system',
				)
			);
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Changed meanwhile (started, assigned, cancelled): nothing to do.
		}
	}

	/**
	 * Hourly tick; send once at 22:00 Tehran if enabled and fingerprint changed.
	 */
	public static function digest_tick(): void {
		if ( '0' === (string) get_option( self::OPT_ENABLE, '1' ) ) {
			return;
		}
		try {
			$tz  = new DateTimeZone( 'Asia/Tehran' );
			$now = new DateTime( 'now', $tz );
		} catch ( \Exception $e ) {
			return;
		}
		if ( 22 !== (int) $now->format( 'G' ) ) {
			return;
		}
		$ymd = $now->format( 'Y-m-d' );
		if ( (string) get_option( self::OPT_SENT, '' ) === $ymd ) {
			return;
		}
		$result = self::send_digest( false );
		if ( ! empty( $result['sent'] ) || ! empty( $result['skipped'] ) ) {
			update_option( self::OPT_SENT, $ymd, false );
		}
	}

	/**
	 * @return array{counts:array<string,int>,fingerprint:string,lines:string,total:int}
	 */
	public static function collect_alert_counts(): array {
		$near  = class_exists( 'MNS_Admin_Stats', true ) ? MNS_Admin_Stats::unassigned_near_start_count() : 0;
		$late  = class_exists( 'MNS_Admin_Stats', true ) ? MNS_Admin_Stats::late_today_count() : 0;
		$stale = class_exists( 'MNS_Admin_Stats', true ) ? MNS_Admin_Stats::stale_nurse_applications_count() : 0;
		$unpd  = class_exists( 'MNS_Admin_Stats', true ) ? MNS_Admin_Stats::unpaid_followup_count() : 0;
		$sms   = self::count_recent_sms_failures();
		$wallet = self::count_wallet_failures();
		$counts = array(
			'unassigned_near' => (int) $near,
			'late_start'      => (int) $late,
			'nurse_pending'   => (int) $stale,
			'payment_follow'  => (int) $unpd,
			'sms_fail'        => (int) $sms,
			'wallet_fail'     => (int) $wallet,
		);
		$total = array_sum( $counts );
		$lines = array();
		$map   = array(
			'unassigned_near' => 'بدون پرستار نزدیک شروع',
			'late_start'      => 'شروع‌نشده',
			'nurse_pending'   => 'عضویت >۲۴س',
			'payment_follow'  => 'پرداخت پیگیری',
			'sms_fail'        => 'پیامک ناموفق',
			'wallet_fail'     => 'کیف پول ناموفق',
		);
		foreach ( $map as $k => $lab ) {
			if ( ( $counts[ $k ] ?? 0 ) > 0 ) {
				$lines[] = $lab . ': ' . (int) $counts[ $k ];
			}
		}
		$fp = md5( wp_json_encode( $counts ) );
		return array(
			'counts'      => $counts,
			'fingerprint' => $fp,
			'lines'       => implode( "\n", $lines ),
			'total'       => $total,
		);
	}

	private static function count_recent_sms_failures(): int {
		$log = get_option( 'mns_sms_fail_log', array() );
		if ( ! is_array( $log ) ) {
			return 0;
		}
		$cut = time() - DAY_IN_SECONDS;
		$n   = 0;
		foreach ( $log as $row ) {
			$ts = isset( $row['ts'] ) ? (int) $row['ts'] : 0;
			if ( $ts >= $cut ) {
				++$n;
			}
		}
		return $n;
	}

	private static function count_wallet_failures(): int {
		$n = (int) get_option( 'mns_wallet_fail_count_24h', 0 );
		return max( 0, $n );
	}

	/**
	 * @return array{sent:bool,skipped:bool,detail:string}
	 */
	public static function send_digest( bool $force = false ): array {
		$pack = self::collect_alert_counts();
		if ( $pack['total'] <= 0 ) {
			return array( 'sent' => false, 'skipped' => true, 'detail' => 'empty' );
		}
		$prev = (string) get_option( self::OPT_DEDUPE, '' );
		if ( ! $force && $prev === $pack['fingerprint'] ) {
			return array( 'sent' => false, 'skipped' => true, 'detail' => 'dedupe' );
		}
		$body = "هشدارهای مدیار پرستاری\n" . $pack['lines'] . "\n" . admin_url( 'admin.php?page=mns-dashboard' );
		$ok   = false;
		// SMS to the admins chosen on the SMS page (owner decision 2026-11-27), next to the e-mail below.
		if ( class_exists( 'MNS_Sms', true ) ) {
			$day  = wp_date( 'Y-m-d' ) . ( $force ? ':' . time() : '' );
			$sent = MNS_Sms::admin_digest( $pack['counts'], str_replace( "\n", '، ', (string) $pack['lines'] ), $day );
			$ok   = $ok || $sent;
		}
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'fields' => array( 'ID', 'user_email' ),
				'number' => 20,
			)
		);
		foreach ( $admins as $u ) {
			$email = (string) ( $u->user_email ?? '' );
			if ( $email && is_email( $email ) ) {
				$sent = wp_mail( $email, 'هشدارهای عملیاتی مدیار', $body );
				$ok   = $ok || $sent;
			}
		}
		if ( $ok || $force ) {
			update_option( self::OPT_DEDUPE, $pack['fingerprint'], false );
		}
		return array( 'sent' => $ok, 'skipped' => false, 'detail' => $ok ? 'sent' : 'no_mail' );
	}

	public static function handle_test_digest(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'mns_digest_test' );
		$res = self::send_digest( true );
		MNS_Admin_Ui::redirect(
			MNS_Admin_Menu::SLUG_DASHBOARD,
			$res['sent'] ? 'digest_sent' : 'digest_empty',
			array()
		);
	}

	/**
	 * @param array<string,mixed> $h Hook payload.
	 */
	public static function on_transition( array $h ): void {
		$action = (string) ( $h['action'] ?? '' );
		$order  = isset( $h['order'] ) && is_array( $h['order'] ) ? $h['order'] : array();
		if ( 'complete' === $action || 'end' === $action ) {
			$oid     = (int) ( $h['order_id'] ?? ( $order['id'] ?? 0 ) );
			$account = (int) ( $order['account_user_id'] ?? 0 );
			$nurse   = (int) ( $order['nurse_user_id'] ?? 0 );
			if ( $oid && $account && class_exists( 'MNS_Surveys', true ) ) {
				try {
					MNS_Surveys::open_for_order( $oid, $account, $nurse );
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				}
			}
		}
		// The loyalty stamp for a payment is added in MNS_Invoices::record_payment(), not here (it would count twice
		// now that «pay» fires this hook).
	}
}
