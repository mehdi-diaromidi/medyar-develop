<?php
/**
 * Monitoring slots: schedule, record, cron open/remind/miss/close.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Slots {

	public const STATES = array(
		'rest'           => 'استراحت',
		'after_sleep'    => 'بعد از خواب',
		'after_activity' => 'بعد از فعالیت',
		'stress'         => 'استرس',
		'after_meal'     => 'بعد از غذا یا قهوه',
		'med_taken'      => 'داروی فشارم را امروز خورده‌ام',
	);

	/**
	 * States for a given round (med_taken only on round 2).
	 *
	 * @return array<string,string>
	 */
	public static function states_for_round( string $round ): array {
		$all = self::STATES;
		if ( '2' !== $round ) {
			unset( $all['med_taken'] );
		}
		return $all;
	}

	public const SYMPTOMS = array(
		'none'        => 'بدون علامت',
		'headache'    => 'سردرد',
		'dizzy'       => 'سرگیجه',
		'blurred'     => 'تاری دید',
		'palpitation' => 'تپش قلب',
		'chest'       => 'درد قفسه سینه یا تنگی نفس',
		'other'       => 'سایر',
	);

	/**
	 * @return array<int,array<string,mixed>>
	 */
	/**
	 * All slots for a course (any round), oldest round/day first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_course_all( int $course_id ): array {
		if ( $course_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$t = MHC_DB::table( 'slots' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE course_id = %d ORDER BY round ASC, day ASC, idx ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$course_id
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row['states']   = self::decode_list( (string) ( $row['states'] ?? '' ) );
			$row['symptoms'] = self::decode_list( (string) ( $row['symptoms'] ?? '' ) );
			$out[]           = $row;
		}
		return $out;
	}

	public static function for_course( int $course_id, string $round = '1' ): array {
		if ( $course_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$t = MHC_DB::table( 'slots' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE course_id = %d AND round = %s ORDER BY day ASC, idx ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$course_id,
				$round
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row['states']   = self::decode_list( (string) ( $row['states'] ?? '' ) );
			$row['symptoms'] = self::decode_list( (string) ( $row['symptoms'] ?? '' ) );
			$out[]           = $row;
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function get( int $slot_id ): ?array {
		if ( $slot_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t = MHC_DB::table( 'slots' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d LIMIT 1", $slot_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		$row['states']   = self::decode_list( (string) ( $row['states'] ?? '' ) );
		$row['symptoms'] = self::decode_list( (string) ( $row['symptoms'] ?? '' ) );
		return $row;
	}

	/**
	 * Half-hour start times between settings from/to (inclusive).
	 *
	 * @return array<int,string> HH:MM
	 */
	public static function start_hour_options(): array {
		$from = self::parse_hhmm( (string) MHC_Settings::get( 'start_hour_from' ), '06:00' );
		$to   = self::parse_hhmm( (string) MHC_Settings::get( 'start_hour_to' ), '10:00' );
		$out  = array();
		for ( $m = $from; $m <= $to; $m += 30 ) {
			$out[] = sprintf( '%02d:%02d', intdiv( $m, 60 ), $m % 60 );
		}
		return $out;
	}

	/**
	 * Offsets in hours from settings.
	 *
	 * @return array<int,int>
	 */
	public static function offsets(): array {
		$raw = MHC_Settings::get( 'offsets' );
		if ( ! is_array( $raw ) || ! $raw ) {
			return array( 0, 4, 8, 14 );
		}
		$out = array();
		foreach ( $raw as $v ) {
			$out[] = (int) $v;
		}
		return $out ?: array( 0, 4, 8, 14 );
	}

	public static function window_minutes(): int {
		return max( 5, (int) MHC_Settings::get( 'window_minutes' ) );
	}

	/**
	 * Preview 8 slots for UI (local Tehran datetimes).
	 *
	 * @return array<int,array{day:int,idx:int,due_local:string,closes_local:string,label:string}>
	 */
	public static function preview( string $start_ymd, string $start_hhmm ): array {
		$base = self::tehran_datetime( $start_ymd, $start_hhmm );
		if ( ! $base ) {
			return array();
		}
		$win     = self::window_minutes();
		$offsets = self::offsets();
		$out     = array();
		for ( $day = 1; $day <= 2; $day++ ) {
			$day_base = $base->modify( '+' . ( $day - 1 ) . ' day' );
			foreach ( $offsets as $idx => $hours ) {
				$due    = $day_base->modify( '+' . (int) $hours . ' hours' );
				$closes = $due->modify( '+' . $win . ' minutes' );
				$out[]  = array(
					'day'          => $day,
					'idx'          => (int) $idx,
					'due_local'    => $due->format( 'Y-m-d H:i:s' ),
					'closes_local' => $closes->format( 'Y-m-d H:i:s' ),
					'label'        => $due->format( 'H:i' ) . ' تا ' . $closes->format( 'H:i' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Start monitoring: create 8 slots round=1 and transition.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function start_schedule( int $course_id, int $user_id, string $start_ymd, string $start_hhmm ) {
		$course = self::owned_course( $course_id, $user_id );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		if ( 'scheduling' !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_schedule', 'در این وضعیت نمی‌توان پایش را شروع کرد.' );
		}
		if ( self::for_course( $course_id, '1' ) ) {
			return new WP_Error( 'mhc_schedule', 'برنامهٔ پایش قبلاً ساخته شده است.' );
		}

		$allowed = self::start_hour_options();
		$start_hhmm = self::normalize_hhmm( $start_hhmm );
		if ( ! in_array( $start_hhmm, $allowed, true ) ) {
			return new WP_Error( 'mhc_schedule', 'ساعت شروع نامعتبر است.' );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_ymd ) ) {
			return new WP_Error( 'mhc_schedule', 'روز شروع نامعتبر است.' );
		}

		$today = self::tehran_today_ymd();
		$max   = self::tehran_ymd_plus( $today, 3 );
		if ( $start_ymd < $today || $start_ymd > $max ) {
			return new WP_Error( 'mhc_schedule', 'روز شروع باید امروز تا سه روز بعد باشد.' );
		}

		$first_due = self::tehran_datetime( $start_ymd, $start_hhmm );
		if ( ! $first_due ) {
			return new WP_Error( 'mhc_schedule', 'زمان شروع نامعتبر است.' );
		}
		$now_local = self::tehran_now();
		if ( $start_ymd === $today && $first_due <= $now_local ) {
			return new WP_Error( 'mhc_schedule', 'این ساعت امروز گذشته است؛ ساعت یا روز دیگری انتخاب کنید.' );
		}

		$preview = self::preview( $start_ymd, $start_hhmm );
		if ( 8 !== count( $preview ) ) {
			return new WP_Error( 'mhc_schedule', 'ساخت برنامه ممکن نشد.' );
		}

		$now = MHC_Clock::now_utc();
		$win = self::window_minutes();
		global $wpdb;
		$table = MHC_DB::table( 'slots' );

		try {
			MHC_DB::tx(
				static function () use ( $wpdb, $table, $course_id, $preview, $now, $win ) {
					foreach ( $preview as $p ) {
						$due_utc    = self::local_to_utc( (string) $p['due_local'] );
						$closes_utc = self::local_to_utc( (string) $p['closes_local'] );
						$ok = $wpdb->insert(
							$table,
							array(
								'club'       => 'bp',
								'course_id'  => $course_id,
								'round'      => '1',
								'day'        => (int) $p['day'],
								'idx'        => (int) $p['idx'],
								'due_at'     => $due_utc,
								'closes_at'  => $closes_utc,
								'status'     => 'waiting',
								'created_at' => $now,
								'updated_at' => $now,
							),
							array( '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
						);
						if ( ! $ok ) {
							throw new RuntimeException( 'slot_insert' );
						}
					}
					unset( $win );
				}
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'mhc_schedule', 'ذخیرهٔ نوبت‌ها ممکن نشد.' );
		}

		$updated = MHC_Course_Machine::transition(
			$course_id,
			'monitoring',
			array( 'start_hour' => $start_hhmm )
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		MHC_Audit::log(
			'schedule_started',
			'course',
			$course_id,
			null,
			array(
				'start_ymd'  => $start_ymd,
				'start_hour' => $start_hhmm,
			)
		);
		return $updated;
	}

	/**
	 * Start phase-2 monitoring (round=2, 10 slots from round2_pattern).
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function start_phase2( int $course_id, int $user_id ) {
		return self::start_followup( $course_id, $user_id, 'prescribed', '2', self::round2_pattern() );
	}

	/**
	 * Start repeat monitoring (round=rN, 8 slots like round 1).
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function start_repeat( int $course_id, int $user_id ) {
		$course = self::owned_course( $course_id, $user_id );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		$round = self::next_repeat_round( $course_id );
		$pattern = array(
			array( 0, 1, 2, 3 ),
			array( 0, 1, 2, 3 ),
		);
		return self::start_followup( $course_id, $user_id, 'repeat_pending', $round, $pattern );
	}

	/**
	 * @return array<int,array<int,int>>
	 */
	public static function round2_pattern(): array {
		$raw = MHC_Settings::get( 'round2_pattern' );
		if ( ! is_array( $raw ) || ! $raw ) {
			return array(
				array( 0, 1, 2, 3 ),
				array( 0, 2, 3 ),
				array( 0, 3 ),
				array( 0 ),
			);
		}
		$out = array();
		foreach ( $raw as $day ) {
			if ( ! is_array( $day ) ) {
				continue;
			}
			$row = array();
			foreach ( $day as $idx ) {
				$row[] = (int) $idx;
			}
			$out[] = $row;
		}
		return $out ?: array(
			array( 0, 1, 2, 3 ),
			array( 0, 2, 3 ),
			array( 0, 3 ),
			array( 0 ),
		);
	}

	/**
	 * Next unused repeat round key: r1, r2, …
	 */
	public static function next_repeat_round( int $course_id ): string {
		global $wpdb;
		$t = MHC_DB::table( 'slots' );
		$rounds = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT round FROM {$t} WHERE course_id = %d AND round LIKE 'r%%'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$course_id
			)
		);
		$n = 1;
		foreach ( (array) $rounds as $r ) {
			if ( preg_match( '/^r(\d+)$/', (string) $r, $m ) ) {
				$n = max( $n, ( (int) $m[1] ) + 1 );
			}
		}
		return 'r' . $n;
	}

	/**
	 * Active monitoring round for a course (highest non-finished follow-up, else 1).
	 */
	public static function active_round( array $course ): string {
		$status = (string) ( $course['status'] ?? '' );
		$cid    = (int) ( $course['id'] ?? 0 );
		if ( $cid < 1 ) {
			return '1';
		}
		if ( in_array( $status, array( 'review_after', 'prescribed', 'awaiting_result' ), true ) ) {
			$r2 = self::for_course( $cid, '2' );
			if ( $r2 ) {
				return '2';
			}
		}
		if ( 'monitoring' === $status ) {
			global $wpdb;
			$t = MHC_DB::table( 'slots' );
			$round = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT round FROM {$t} WHERE course_id = %d ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$cid
				)
			);
			if ( is_string( $round ) && '' !== $round ) {
				return $round;
			}
		}
		return '1';
	}

	/**
	 * @param array<int,array<int,int>> $pattern Day => list of offset indexes.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function start_followup( int $course_id, int $user_id, string $need_status, string $round, array $pattern ) {
		$course = self::owned_course( $course_id, $user_id );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		if ( $need_status !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_schedule', 'در این وضعیت نمی‌توان این پایش را شروع کرد.' );
		}
		if ( self::for_course( $course_id, $round ) ) {
			return new WP_Error( 'mhc_schedule', 'برنامهٔ این پایش قبلاً ساخته شده است.' );
		}

		$start_hhmm = self::normalize_hhmm( (string) ( $course['start_hour'] ?? '' ) );
		if ( '' === $start_hhmm ) {
			$opts = self::start_hour_options();
			$start_hhmm = $opts[0] ?? '08:00';
		}
		$offsets = self::offsets();
		$start_ymd = self::first_open_start_ymd( $start_hhmm );
		$preview   = self::preview_pattern( $start_ymd, $start_hhmm, $pattern, $offsets );
		if ( ! $preview ) {
			return new WP_Error( 'mhc_schedule', 'ساخت برنامه ممکن نشد.' );
		}

		$now = MHC_Clock::now_utc();
		global $wpdb;
		$table = MHC_DB::table( 'slots' );

		try {
			MHC_DB::tx(
				static function () use ( $wpdb, $table, $course_id, $preview, $now, $round ) {
					foreach ( $preview as $p ) {
						$due_utc    = self::local_to_utc( (string) $p['due_local'] );
						$closes_utc = self::local_to_utc( (string) $p['closes_local'] );
						$ok = $wpdb->insert(
							$table,
							array(
								'club'       => 'bp',
								'course_id'  => $course_id,
								'round'      => $round,
								'day'        => (int) $p['day'],
								'idx'        => (int) $p['idx'],
								'due_at'     => $due_utc,
								'closes_at'  => $closes_utc,
								'status'     => 'waiting',
								'created_at' => $now,
								'updated_at' => $now,
							),
							array( '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
						);
						if ( ! $ok ) {
							throw new RuntimeException( 'slot_insert' );
						}
					}
				}
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'mhc_schedule', 'ذخیرهٔ نوبت‌ها ممکن نشد.' );
		}

		$updated = MHC_Course_Machine::transition( $course_id, 'monitoring' );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		MHC_Audit::log(
			'followup_started',
			'course',
			$course_id,
			null,
			array(
				'round'      => $round,
				'start_ymd'  => $start_ymd,
				'start_hour' => $start_hhmm,
				'slots'      => count( $preview ),
			)
		);
		return $updated;
	}

	/**
	 * First day (today or tomorrow) where start hour is still in the future.
	 */
	public static function first_open_start_ymd( string $start_hhmm ): string {
		$start_hhmm = self::normalize_hhmm( $start_hhmm );
		$today = self::tehran_today_ymd();
		$now   = self::tehran_now();
		$due   = self::tehran_datetime( $today, $start_hhmm );
		if ( $due && $due > $now ) {
			return $today;
		}
		return self::tehran_ymd_plus( $today, 1 );
	}

	/**
	 * @param array<int,array<int,int>> $pattern Pattern.
	 * @param array<int,int>            $offsets Hour offsets by idx.
	 * @return array<int,array{day:int,idx:int,due_local:string,closes_local:string}>
	 */
	public static function preview_pattern( string $start_ymd, string $start_hhmm, array $pattern, array $offsets ): array {
		$base = self::tehran_datetime( $start_ymd, $start_hhmm );
		if ( ! $base ) {
			return array();
		}
		$win = self::window_minutes();
		$out = array();
		foreach ( $pattern as $day_i => $idxs ) {
			$day = (int) $day_i + 1;
			$day_base = $base->modify( '+' . ( $day - 1 ) . ' day' );
			foreach ( (array) $idxs as $idx ) {
				$idx = (int) $idx;
				$hours = isset( $offsets[ $idx ] ) ? (int) $offsets[ $idx ] : $idx;
				$due    = $day_base->modify( '+' . $hours . ' hours' );
				$closes = $due->modify( '+' . $win . ' minutes' );
				$out[]  = array(
					'day'          => $day,
					'idx'          => $idx,
					'due_local'    => $due->format( 'Y-m-d H:i:s' ),
					'closes_local' => $closes->format( 'Y-m-d H:i:s' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Record a reading inside the open window.
	 *
	 * @param array<string,mixed> $input Payload.
	 * @return array<string,mixed>|\WP_Error Slot row + course meta.
	 */
	public static function record( int $slot_id, int $user_id, array $input ) {
		$slot = self::get( $slot_id );
		if ( ! $slot ) {
			return new WP_Error( 'mhc_slot', 'نوبت پیدا نشد.' );
		}
		$course = self::owned_course( (int) $slot['course_id'], $user_id );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		if ( 'monitoring' !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_slot', 'پایش در این وضعیت قابل ثبت نیست.' );
		}
		if ( 'recorded' === (string) ( $slot['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_slot', 'این نوبت قبلاً ثبت شده است.' );
		}
		if ( 'missed' === (string) ( $slot['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_slot', 'زمان این نوبت گذشته است.' );
		}

		$now_utc = MHC_Clock::now_utc();
		$due     = (string) ( $slot['due_at'] ?? '' );
		$closes  = (string) ( $slot['closes_at'] ?? '' );
		if ( $now_utc < $due || $now_utc >= $closes ) {
			return new WP_Error( 'mhc_slot_window', 'الان پنجرهٔ این نوبت باز نیست.' );
		}

		$clean = self::sanitize_reading( $input );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		global $wpdb;
		$t = MHC_DB::table( 'slots' );
		// Allow waiting|open so a concurrent tick open does not reject a valid in-window record.
		$ok = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$t} SET status = %s, recorded_at = %s, r_sys = %d, r_dia = %d, l_sys = %d, l_dia = %d, pulse = %d,
				states = %s, symptoms = %s, symptom_other = %s, note = %s, updated_at = %s
				WHERE id = %d AND status IN ('waiting','open')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'recorded',
				$now_utc,
				$clean['r_sys'],
				$clean['r_dia'],
				$clean['l_sys'],
				$clean['l_dia'],
				$clean['pulse'],
				wp_json_encode( $clean['states'], JSON_UNESCAPED_UNICODE ),
				wp_json_encode( $clean['symptoms'], JSON_UNESCAPED_UNICODE ),
				$clean['symptom_other'],
				$clean['note'],
				$now_utc,
				$slot_id
			)
		);
		if ( false === $ok || 0 === (int) $ok ) {
			$fresh = self::get( $slot_id );
			if ( $fresh && 'recorded' === (string) ( $fresh['status'] ?? '' ) ) {
				return new WP_Error( 'mhc_slot', 'این نوبت قبلاً ثبت شده است.' );
			}
			if ( $fresh && 'missed' === (string) ( $fresh['status'] ?? '' ) ) {
				return new WP_Error( 'mhc_slot', 'زمان این نوبت گذشته است.' );
			}
			return new WP_Error( 'mhc_slot', 'ثبت نوبت ممکن نشد.' );
		}

		MHC_Audit::log( 'slot_recorded', 'slot', $slot_id, null, array( 'course_id' => (int) $slot['course_id'] ) );
		self::maybe_close( (int) $slot['course_id'] );
		$fresh = self::get( $slot_id );
		return array(
			'slot'   => $fresh,
			'course' => $course,
			'slots'  => self::for_course( (int) $slot['course_id'], (string) ( $slot['round'] ?? '1' ) ),
		);
	}

	/** Cron: open + remind + miss + close monitoring → review. */
	public static function tick(): void {
		if ( ! MHC_Migrations::tables_ready() ) {
			return;
		}
		$now = MHC_Clock::now_utc();
		self::open_and_remind( $now );
		self::mark_missed( $now );
		self::close_finished_courses( $now );
	}

	private static function open_and_remind( string $now ): void {
		global $wpdb;
		$t = MHC_DB::table( 'slots' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE status IN ('waiting','open') AND due_at <= %s AND closes_at > %s LIMIT 80", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now,
				$now
			),
			ARRAY_A
		);
		foreach ( (array) $rows as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			if ( $id < 1 ) {
				continue;
			}
			if ( 'waiting' === (string) ( $row['status'] ?? '' ) ) {
				$wpdb->update(
					$t,
					array(
						'status'     => 'open',
						'updated_at' => $now,
					),
					array( 'id' => $id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
			}
			if ( empty( $row['reminded_at'] ) ) {
				self::send_reminder( $row );
				$wpdb->update(
					$t,
					array(
						'reminded_at' => $now,
						'updated_at'  => $now,
					),
					array( 'id' => $id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
			}
		}
	}

	private static function mark_missed( string $now ): void {
		global $wpdb;
		$t = MHC_DB::table( 'slots' );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$t} SET status = %s, updated_at = %s WHERE status IN ('waiting','open') AND closes_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'missed',
				$now,
				$now
			)
		);
	}

	private static function close_finished_courses( string $now ): void {
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$st = MHC_DB::table( 'slots' );
		$courses = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.patient_user_id, c.doctor_id, c.decision,
					(SELECT s.round FROM {$st} s WHERE s.course_id = c.id ORDER BY s.id DESC LIMIT 1) AS active_round
				FROM {$ct} c
				WHERE c.club = %s AND c.status = %s
				LIMIT 40", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'bp',
				'monitoring'
			),
			ARRAY_A
		);
		foreach ( (array) $courses as $c ) {
			self::close_if_done( $c, $now );
		}
	}

	/**
	 * Close one monitoring course right away when its active round needs nothing more
	 * (every slot recorded, or its window already passed). Called after each record too,
	 * so the report reaches the doctor at once instead of waiting for the last window to end.
	 */
	public static function maybe_close( int $course_id ): bool {
		if ( $course_id < 1 ) {
			return false;
		}
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$st = MHC_DB::table( 'slots' );
		$c  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT c.id, c.patient_user_id, c.doctor_id, c.decision,
					(SELECT s.round FROM {$st} s WHERE s.course_id = c.id ORDER BY s.id DESC LIMIT 1) AS active_round
				FROM {$ct} c
				WHERE c.id = %d AND c.club = %s AND c.status = %s
				LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$course_id,
				'bp',
				'monitoring'
			),
			ARRAY_A
		);
		return is_array( $c ) ? self::close_if_done( $c, MHC_Clock::now_utc() ) : false;
	}

	/**
	 * @param array<string,mixed> $c Course row (id, patient_user_id, doctor_id, decision, active_round).
	 */
	private static function close_if_done( array $c, string $now ): bool {
		global $wpdb;
		$st    = MHC_DB::table( 'slots' );
		$cid   = (int) ( $c['id'] ?? 0 );
		$round = (string) ( $c['active_round'] ?? '1' );
		if ( $cid < 1 || '' === $round ) {
			return false;
		}
		// Still to come: not recorded/missed and its window not over yet.
		$pending = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(1) FROM {$st} WHERE course_id = %d AND round = %s AND status IN ('waiting','open') AND closes_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cid,
				$round,
				$now
			)
		);
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(1) FROM {$st} WHERE course_id = %d AND round = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cid,
				$round
			)
		);
		if ( $total < 1 || $pending > 0 ) {
			return false;
		}
		$to        = 'review';
		$sms_event = 'doctor_report_ready';
		if ( '2' === $round ) {
			$to        = 'review_after';
			$sms_event = 'doctor_report_phase2';
		}
		$r = MHC_Course_Machine::transition( $cid, $to );
		if ( is_wp_error( $r ) ) {
			return false;
		}
		self::sms_monitoring_closed( $c, $sms_event );
		return true;
	}

	/**
	 * @param array<string,mixed> $slot Slot row.
	 */
	private static function send_reminder( array $slot ): void {
		$course_id = (int) ( $slot['course_id'] ?? 0 );
		if ( $course_id < 1 ) {
			return;
		}
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$course = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d LIMIT 1", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $course ) ) {
			return;
		}
		$uid = (int) ( $course['patient_user_id'] ?? 0 );
		$phone = self::user_phone( $uid );
		$name  = trim( (string) get_user_meta( $uid, 'first_name', true ) );
		if ( '' === $name ) {
			$name = 'بیمار';
		}
		MHC_Sms::send(
			'patient_slot_reminder',
			$phone,
			array(
				'name' => $name,
				'url'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $course_id,
			),
			'mhc:slot_remind:' . (int) ( $slot['id'] ?? 0 )
		);
	}

	/**
	 * @param array<string,mixed> $course Course row.
	 */
	private static function sms_monitoring_closed( array $course, string $doctor_event = 'doctor_report_ready' ): void {
		$cid = (int) ( $course['id'] ?? 0 );
		$uid = (int) ( $course['patient_user_id'] ?? 0 );
		$name = trim( (string) get_user_meta( $uid, 'first_name', true ) );
		if ( '' === $name ) {
			$name = 'بیمار';
		}
		$url = MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $cid;
		MHC_Sms::send(
			'patient_monitoring_closed',
			self::user_phone( $uid ),
			array(
				'name' => $name,
				'url'  => $url,
			),
			'mhc:monitor_closed_patient:' . $cid . ':' . $doctor_event
		);

		$did = (int) ( $course['doctor_id'] ?? 0 );
		if ( $did < 1 ) {
			return;
		}
		global $wpdb;
		$dt = MHC_DB::table( 'doctors' );
		$doc = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE id = %d", $did ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $doc ) ) {
			return;
		}
		$duid = (int) ( $doc['user_id'] ?? 0 );
		MHC_Sms::send(
			$doctor_event,
			self::user_phone( $duid ),
			array(),
			'mhc:monitor_closed_doctor:' . $cid . ':' . $doctor_event
		);
	}

	private static function user_phone( int $uid ): string {
		if ( $uid < 1 ) {
			return '';
		}
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			return (string) \DrPlus\Utils\User::get_phone( $uid );
		}
		return '';
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function owned_course( int $course_id, int $user_id ) {
		if ( $course_id < 1 || $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return new WP_Error( 'mhc_course', 'دوره پیدا نشد.' );
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND club = %s LIMIT 1", $course_id, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) || (int) ( $row['patient_user_id'] ?? 0 ) !== $user_id ) {
			return new WP_Error( 'mhc_course', 'اجازهٔ این کار را ندارید.', array( 'status' => 403 ) );
		}
		return $row;
	}

	/**
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function sanitize_reading( array $input ) {
		$r_sys = isset( $input['r_sys'] ) ? (int) $input['r_sys'] : 0;
		$r_dia = isset( $input['r_dia'] ) ? (int) $input['r_dia'] : 0;
		$l_sys = isset( $input['l_sys'] ) ? (int) $input['l_sys'] : 0;
		$l_dia = isset( $input['l_dia'] ) ? (int) $input['l_dia'] : 0;
		$pulse = isset( $input['pulse'] ) ? (int) $input['pulse'] : 0;

		$field_errs = array();
		foreach (
			array(
				'r_sys' => array( $r_sys, 60, 260, 'فشار بالای دست راست' ),
				'r_dia' => array( $r_dia, 30, 160, 'فشار پایین دست راست' ),
				'l_sys' => array( $l_sys, 60, 260, 'فشار بالای دست چپ' ),
				'l_dia' => array( $l_dia, 30, 160, 'فشار پایین دست چپ' ),
				'pulse' => array( $pulse, 30, 220, 'ضربان' ),
			) as $key => $meta
		) {
			$v = $meta[0];
			if ( $v < $meta[1] || $v > $meta[2] ) {
				$field_errs[ $key ] = $meta[3] . ' باید بین ' . $meta[1] . ' و ' . $meta[2] . ' باشد.';
			}
		}
		if ( empty( $field_errs['r_sys'] ) && empty( $field_errs['r_dia'] ) && $r_sys <= $r_dia ) {
			$field_errs['r_sys'] = 'فشار بالای دست راست باید از پایین بیشتر باشد.';
		}
		if ( empty( $field_errs['l_sys'] ) && empty( $field_errs['l_dia'] ) && $l_sys <= $l_dia ) {
			$field_errs['l_sys'] = 'فشار بالای دست چپ باید از پایین بیشتر باشد.';
		}

		$states = array();
		foreach ( (array) ( $input['states'] ?? array() ) as $s ) {
			$s = sanitize_key( (string) $s );
			if ( isset( self::STATES[ $s ] ) ) {
				$states[] = $s;
			}
		}
		$states = array_values( array_unique( $states ) );
		if ( ! $states ) {
			$field_errs['states'] = 'حداقل یک حالت را انتخاب کنید.';
		}

		$syms = array();
		foreach ( (array) ( $input['symptoms'] ?? array() ) as $s ) {
			$s = sanitize_key( (string) $s );
			if ( isset( self::SYMPTOMS[ $s ] ) ) {
				$syms[] = $s;
			}
		}
		$syms = array_values( array_unique( $syms ) );
		if ( in_array( 'none', $syms, true ) ) {
			$syms = array( 'none' );
		}
		if ( ! $syms ) {
			$field_errs['symptoms'] = 'علائم این نوبت را انتخاب کنید.';
		}
		$other = sanitize_text_field( (string) ( $input['symptom_other'] ?? '' ) );
		if ( in_array( 'other', $syms, true ) && '' === $other ) {
			$field_errs['symptom_other'] = 'علامت «سایر» را بنویسید.';
		}
		if ( ! in_array( 'other', $syms, true ) ) {
			$other = '';
		}
		$note = sanitize_textarea_field( (string) ( $input['note'] ?? '' ) );

		if ( $field_errs ) {
			return new WP_Error( 'mhc_slot_fields', (string) reset( $field_errs ), array( 'fields' => $field_errs ) );
		}

		return array(
			'r_sys'         => $r_sys,
			'r_dia'         => $r_dia,
			'l_sys'         => $l_sys,
			'l_dia'         => $l_dia,
			'pulse'         => $pulse,
			'states'        => $states,
			'symptoms'      => $syms,
			'symptom_other' => $other,
			'note'          => $note,
		);
	}

	/**
	 * @return array<int,string>
	 */
	private static function decode_list( string $json ): array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( $data as $v ) {
			$out[] = (string) $v;
		}
		return $out;
	}

	private static function parse_hhmm( string $raw, string $fallback ): int {
		$raw = self::normalize_hhmm( $raw );
		if ( ! preg_match( '/^(\d{2}):(\d{2})$/', $raw, $m ) ) {
			$raw = $fallback;
			preg_match( '/^(\d{2}):(\d{2})$/', $raw, $m );
		}
		return ( (int) $m[1] * 60 ) + (int) $m[2];
	}

	private static function normalize_hhmm( string $raw ): string {
		$raw = trim( $raw );
		if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_latin_digits' ) ) ) {
			$raw = MNS_Format::to_latin_digits( $raw );
		}
		if ( preg_match( '/^(\d{1,2}):(\d{2})$/', $raw, $m ) ) {
			return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
		}
		return $raw;
	}

	private static function tehran_now(): DateTimeImmutable {
		return ( new DateTimeImmutable( '@' . MHC_Clock::now() ) )->setTimezone( new DateTimeZone( MHC_Clock::tz() ) );
	}

	private static function tehran_today_ymd(): string {
		return self::tehran_now()->format( 'Y-m-d' );
	}

	private static function tehran_ymd_plus( string $ymd, int $days ): string {
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $ymd . ' 12:00:00', new DateTimeZone( MHC_Clock::tz() ) );
		if ( ! $dt ) {
			return $ymd;
		}
		return $dt->modify( '+' . $days . ' day' )->format( 'Y-m-d' );
	}

	private static function tehran_datetime( string $ymd, string $hhmm ): ?DateTimeImmutable {
		$hhmm = self::normalize_hhmm( $hhmm );
		$dt   = DateTimeImmutable::createFromFormat(
			'Y-m-d H:i:s',
			$ymd . ' ' . $hhmm . ':00',
			new DateTimeZone( MHC_Clock::tz() )
		);
		return $dt instanceof DateTimeImmutable ? $dt : null;
	}

	private static function local_to_utc( string $local_ymd_his ): string {
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $local_ymd_his, new DateTimeZone( MHC_Clock::tz() ) );
		if ( ! $dt ) {
			return gmdate( 'Y-m-d H:i:s' );
		}
		return $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/** Public helpers for views. */
	public static function utc_to_tehran( string $utc ): ?DateTimeImmutable {
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $utc, new DateTimeZone( 'UTC' ) );
		if ( ! $dt ) {
			return null;
		}
		return $dt->setTimezone( new DateTimeZone( MHC_Clock::tz() ) );
	}

	public static function format_hm( ?DateTimeImmutable $dt ): string {
		if ( ! $dt ) {
			return '';
		}
		$s = $dt->format( 'G:i' );
		if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_persian_digits' ) ) ) {
			return MNS_Format::to_persian_digits( $s );
		}
		return $s;
	}

	/**
	 * Day options for P-06: today .. +3.
	 *
	 * @return array<int,array{ymd:string,label:string,disabled:bool}>
	 */
	public static function day_options( string $prefer_hhmm = '' ): array {
		$today = self::tehran_today_ymd();
		$now   = self::tehran_now();
		$names = array( 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه' );
		$out   = array();
		for ( $i = 0; $i <= 3; $i++ ) {
			$dt  = $now->modify( '+' . $i . ' day' );
			$ymd = $dt->format( 'Y-m-d' );
			$j   = '';
			if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
				$j = MNS_Format::jdate_short( $dt->getTimestamp() );
			}
			$w = (int) $dt->format( 'w' ); // 0=Sun
			$label = ( 0 === $i ? 'امروز' : ( 1 === $i ? 'فردا' : ( 2 === $i ? 'پس‌فردا' : 'سه روز بعد' ) ) );
			$label .= ' · ' . ( $names[ $w ] ?? '' );
			if ( $j ) {
				$label .= ' · ' . $j;
			}
			$disabled = false;
			if ( 0 === $i && '' !== $prefer_hhmm ) {
				$due = self::tehran_datetime( $ymd, $prefer_hhmm );
				if ( $due && $due <= $now ) {
					$disabled = true;
				}
			}
			// If every start hour today is past, disable today entirely.
			if ( 0 === $i ) {
				$any = false;
				foreach ( self::start_hour_options() as $hh ) {
					$due = self::tehran_datetime( $ymd, $hh );
					if ( $due && $due > $now ) {
						$any = true;
						break;
					}
				}
				if ( ! $any ) {
					$disabled = true;
				}
			}
			$long = '';
			if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'jdate' ) ) ) {
				$long = MNS_Format::jdate( $dt->getTimestamp(), false ); // «سه‌شنبه ۱۷ آذر»
			}
			$past = array();
			if ( 0 === $i ) {
				foreach ( self::start_hour_options() as $hh ) {
					$due = self::tehran_datetime( $ymd, $hh );
					if ( $due && $due <= $now ) {
						$past[] = $hh;
					}
				}
			}
			$out[] = array(
				'ymd'        => $ymd,
				'label'      => $label,
				'disabled'   => $disabled,
				'rel'        => 0 === $i ? 'امروز' : ( 1 === $i ? 'فردا' : ( 2 === $i ? 'پس‌فردا' : 'سه روز بعد' ) ),
				'weekday'    => $names[ $w ] ?? '',
				'date'       => '' !== $long ? trim( (string) preg_replace( '/^\S+\s+/u', '', $long ) ) : $j,
				'past_hours' => $past,
			);
			unset( $today );
		}
		return $out;
	}

	/**
	 * Chart-ready payload for JS.
	 *
	 * @param array<int,array<string,mixed>> $slots Slots.
	 * @return array{reads:array<int,array<string,mixed>>,future_from:int}
	 */
	public static function chart_payload( array $slots ): array {
		$now = MHC_Clock::now_utc();
		$reads = array();
		$future_from = count( $slots );
		foreach ( $slots as $i => $s ) {
			$status = (string) ( $s['status'] ?? '' );
			$due    = (string) ( $s['due_at'] ?? '' );
			$is_future = ( 'waiting' === $status || 'open' === $status ) && $due > $now;
			if ( $is_future && $i < $future_from ) {
				$future_from = $i;
			}
			$local = self::utc_to_tehran( $due );
			$reads[] = array(
				'day'     => (int) ( $s['day'] ?? 1 ),
				'idx'     => (int) ( $s['idx'] ?? 0 ),
				'time'    => $local ? $local->format( 'G:i' ) : '',
				'status'  => $status,
				'missed'  => 'missed' === $status,
				'r'       => ( 'recorded' === $status ) ? array( (int) $s['r_sys'], (int) $s['r_dia'] ) : null,
				'l'       => ( 'recorded' === $status ) ? array( (int) $s['l_sys'], (int) $s['l_dia'] ) : null,
				'pulse'   => ( 'recorded' === $status ) ? (int) $s['pulse'] : null,
			);
		}
		return array(
			'reads'       => $reads,
			'future_from' => $future_from,
		);
	}

	/**
	 * Open slot for recording if any.
	 *
	 * @param array<int,array<string,mixed>> $slots Slots.
	 * @return array<string,mixed>|null
	 */
	public static function current_open( array $slots ): ?array {
		$now = MHC_Clock::now_utc();
		foreach ( $slots as $s ) {
			$status = (string) ( $s['status'] ?? '' );
			if ( ! in_array( $status, array( 'waiting', 'open' ), true ) ) {
				continue;
			}
			$due    = (string) ( $s['due_at'] ?? '' );
			$closes = (string) ( $s['closes_at'] ?? '' );
			if ( $due <= $now && $now < $closes ) {
				return $s;
			}
		}
		return null;
	}

	/**
	 * Next upcoming slot (not yet open or future).
	 *
	 * @param array<int,array<string,mixed>> $slots Slots.
	 * @return array<string,mixed>|null
	 */
	public static function next_waiting( array $slots ): ?array {
		$now = MHC_Clock::now_utc();
		foreach ( $slots as $s ) {
			$status = (string) ( $s['status'] ?? '' );
			if ( ! in_array( $status, array( 'waiting', 'open' ), true ) ) {
				continue;
			}
			$due = (string) ( $s['due_at'] ?? '' );
			if ( $due > $now ) {
				return $s;
			}
		}
		return null;
	}
}
