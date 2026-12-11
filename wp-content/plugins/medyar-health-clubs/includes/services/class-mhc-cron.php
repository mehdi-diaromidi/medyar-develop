<?php
/**
 * Club cron: expire pending payments / invites; auto-assign sweep.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Cron {

	public const HOOK = 'mhc_tick';

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( 'admin_post_mhc_tick_now', array( __CLASS__, 'handle_tick_now' ) );
	}

	/** Develop helper: run one tick immediately (admins only). */
	public static function handle_tick_now(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی این کار را ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_tick_now' );
		delete_transient( 'mhc_tick_lock' );
		self::tick();
		$back = wp_get_referer();
		if ( ! $back ) {
			$back = admin_url( 'admin.php?page=mhc-courses' );
		}
		wp_safe_redirect( add_query_arg( 'mhc_ticked', '1', $back ) );
		exit;
	}

	/**
	 * @param array<string,mixed> $schedules Schedules.
	 * @return array<string,mixed>
	 */
	public static function schedules( array $schedules ): array {
		if ( ! isset( $schedules['five_minutes'] ) ) {
			$schedules['five_minutes'] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => 'Every 5 minutes (MHC tick)',
			);
		}
		return $schedules;
	}

	public static function ensure_scheduled(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'five_minutes', self::HOOK );
		}
	}

	public static function tick(): void {
		$lock = 'mhc_tick_lock';
		if ( get_transient( $lock ) ) {
			return;
		}
		set_transient( $lock, 1, 4 * MINUTE_IN_SECONDS );
		try {
			self::expire_pending_payments();
			self::expire_invites();
			self::sweep_auto_assign();
			MHC_Slots::tick();
			MHC_Doctor_Decisions::tick_auto_seen();
			self::phase2_reminders();
		} finally {
			delete_transient( $lock );
		}
	}

	/** One SMS when prescribed too long without starting phase-2. */
	private static function phase2_reminders(): void {
		if ( ! MHC_Migrations::tables_ready() ) {
			return;
		}
		$days = (int) MHC_Settings::get( 'phase2_reminder_days' );
		if ( $days < 1 ) {
			$days = 7;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() - ( $days * DAY_IN_SECONDS ) );
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, patient_user_id FROM {$ct}
				WHERE club = %s AND status = %s AND phase2_reminded_at IS NULL
				AND decided_at IS NOT NULL AND decided_at <= %s
				LIMIT 30", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'bp',
				'prescribed',
				$cutoff
			),
			ARRAY_A
		);
		$now = MHC_Clock::now_utc();
		foreach ( (array) $rows as $row ) {
			$cid = (int) ( $row['id'] ?? 0 );
			$uid = (int) ( $row['patient_user_id'] ?? 0 );
			if ( $cid < 1 ) {
				continue;
			}
			$name = trim( (string) get_user_meta( $uid, 'first_name', true ) );
			if ( '' === $name ) {
				$name = 'بیمار';
			}
			$phone = '';
			if ( $uid > 0 && class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
				$phone = (string) \DrPlus\Utils\User::get_phone( $uid );
			}
			MHC_Sms::send(
				'patient_phase2_reminder',
				$phone,
				array(
					'name' => $name,
					'url'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $cid,
				),
				'mhc:phase2_remind:' . $cid
			);
			$wpdb->update(
				$ct,
				array(
					'phase2_reminded_at' => $now,
					'updated_at'         => $now,
				),
				array( 'id' => $cid ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		}
	}

	private static function expire_pending_payments(): void {
		if ( ! MHC_Migrations::tables_ready() ) {
			return;
		}
		$days = max( 1, (int) MHC_Settings::get( 'invite_valid_days' ) );
		$cut  = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() - ( $days * DAY_IN_SECONDS ) );
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, patient_user_id, doctor_id FROM {$t} WHERE club = %s AND status = %s AND created_at < %s LIMIT 40", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'bp',
				'pending_payment',
				$cut
			),
			ARRAY_A
		);
		foreach ( (array) $rows as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			$r  = MHC_Course_Machine::transition( $id, 'expired' );
			if ( is_wp_error( $r ) ) {
				continue;
			}
			$uid = (int) ( $row['patient_user_id'] ?? 0 );
			$phone = '';
			if ( $uid > 0 && class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
				$phone = (string) \DrPlus\Utils\User::get_phone( $uid );
			}
			$name = trim( (string) get_user_meta( $uid, 'first_name', true ) );
			if ( '' === $name ) {
				$name = 'بیمار';
			}
			MHC_Sms::send(
				'patient_link_expired',
				$phone,
				array(
					'name' => $name,
					'url'  => MHC_Pages::club_url(),
				),
				'mhc:course_expired:' . $id
			);
			$did = (int) ( $row['doctor_id'] ?? 0 );
			if ( $did > 0 ) {
				$dt = MHC_DB::table( 'doctors' );
				$doc = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE id = %d", $did ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( is_array( $doc ) ) {
					$dphone = '';
					$duid   = (int) ( $doc['user_id'] ?? 0 );
					if ( $duid > 0 && class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
						$dphone = (string) \DrPlus\Utils\User::get_phone( $duid );
					}
					MHC_Sms::send(
						'doctor_link_expired',
						$dphone,
						array( 'course' => (string) $id ),
						'mhc:doctor_link_expired:' . $id
					);
				}
			}
		}
	}

	private static function expire_invites(): void {
		if ( ! MHC_Migrations::tables_ready() ) {
			return;
		}
		$now = MHC_Clock::now_utc();
		global $wpdb;
		$t = MHC_DB::table( 'invites' );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$t} SET status = %s, updated_at = %s WHERE status IN ('sent','clicked') AND expires_at IS NOT NULL AND expires_at < %s AND registered_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'expired',
				$now,
				$now
			)
		);
	}

	private static function sweep_auto_assign(): void {
		if ( 'auto' !== (string) MHC_Settings::get( 'assignment_mode' ) ) {
			return;
		}
		foreach ( MHC_Assignment::awaiting_list( 20 ) as $row ) {
			MHC_Assignment::auto_assign_course( (int) ( $row['id'] ?? 0 ) );
		}
	}
}
