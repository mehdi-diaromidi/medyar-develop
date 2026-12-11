<?php
/**
 * Doctor course decision (D-05) and review_after "seen".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Doctor_Decisions {

	/**
	 * @param array<string,mixed> $input decision + message.
	 * @return array<string,mixed>|\WP_Error Updated course.
	 */
	public static function decide( int $course_id, int $doctor_user_id, array $input ) {
		$course = self::owned_course( $course_id, $doctor_user_id );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		$status = (string) ( $course['status'] ?? '' );
		if ( 'review' !== $status ) {
			return new WP_Error( 'mhc_decision', 'در این وضعیت نمی‌توان تصمیم ثبت کرد.' );
		}

		$decision = sanitize_key( (string) ( $input['decision'] ?? '' ) );
		$message  = sanitize_textarea_field( (string) ( $input['message'] ?? '' ) );
		// rx → D-06 (phase 07) writes the prescription then transitions to prescribed.
		if ( 'rx' === $decision ) {
			return new WP_Error( 'mhc_decision', 'برای نوشتن نسخه از صفحه‌ی نسخه استفاده کنید؛ وضعیت دوره عوض نمی‌شود.' );
		}
		$map = array(
			'repeat'    => 'repeat_pending',
			'in_person' => 'awaiting_result',
		);
		if ( ! isset( $map[ $decision ] ) ) {
			return new WP_Error( 'mhc_decision', 'گزینه‌ی تصمیم نامعتبر است.' );
		}
		// After a completed "repeat" monitoring round the course returns to review;
		// the doctor must be able to decide again (rx / another repeat / in_person).
		$prev_decision = (string) ( $course['decision'] ?? '' );
		if ( ( ! empty( $course['decision'] ) || ! empty( $course['decided_at'] ) ) && 'repeat' !== $prev_decision ) {
			return new WP_Error( 'mhc_decision', 'تصمیم این دوره قبلاً ثبت شده است.' );
		}
		$to  = $map[ $decision ];
		$now = MHC_Clock::now_utc();
		$updated = MHC_Course_Machine::transition(
			$course_id,
			$to,
			array(
				'decision'       => $decision,
				'doctor_message' => $message,
				'decided_at'     => $now,
			)
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		self::sms_patient( $updated );
		return $updated;
	}

	/**
	 * review_after → awaiting_result ("گزارش را دیدم").
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function mark_seen( int $course_id, int $doctor_user_id ) {
		$course = self::owned_course( $course_id, $doctor_user_id );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		if ( 'review_after' !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_decision', 'این گزارش برای تأیید دیده شدن نیست.' );
		}
		$updated = MHC_Course_Machine::transition( $course_id, 'awaiting_result' );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		self::sms_patient( $updated );
		return $updated;
	}

	/**
	 * Cron: auto move stale review_after → awaiting_result.
	 */
	public static function tick_auto_seen(): void {
		if ( ! MHC_Migrations::tables_ready() ) {
			return;
		}
		$days = (int) MHC_Settings::get( 'review_after_auto_days' );
		if ( $days < 1 ) {
			$days = 5;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() - ( $days * DAY_IN_SECONDS ) );
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$ct} WHERE status = 'review_after' AND updated_at <= %s LIMIT 40", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);
		foreach ( (array) $ids as $id ) {
			$cid = (int) $id;
			if ( $cid < 1 ) {
				continue;
			}
			$updated = MHC_Course_Machine::transition( $cid, 'awaiting_result' );
			if ( ! is_wp_error( $updated ) ) {
				self::sms_patient( $updated );
			}
		}
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function owned_course( int $course_id, int $doctor_user_id ) {
		if ( $course_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return new WP_Error( 'mhc_course', 'دوره پیدا نشد.' );
		}
		$doc = MHC_Access::approved_doctor( $doctor_user_id );
		if ( ! is_array( $doc ) && current_user_can( 'manage_options' ) ) {
			$doc = MHC_Access::doctor_row( $doctor_user_id );
		}
		if ( ! is_array( $doc ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'mhc_course', 'اجازه‌ی این کار را ندارید.', array( 'status' => 403 ) );
		}
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d AND club = 'bp' LIMIT 1", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'mhc_course', 'دوره پیدا نشد.' );
		}
		$did = (int) ( $doc['id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) && (int) ( $row['doctor_id'] ?? 0 ) !== $did ) {
			return new WP_Error( 'mhc_course', 'اجازه‌ی این کار را ندارید.', array( 'status' => 403 ) );
		}
		return $row;
	}

	/**
	 * @param array<string,mixed> $course Course.
	 */
	private static function sms_patient( array $course ): void {
		$uid = (int) ( $course['patient_user_id'] ?? 0 );
		$cid = (int) ( $course['id'] ?? 0 );
		$name = trim( (string) get_user_meta( $uid, 'first_name', true ) );
		if ( '' === $name ) {
			$name = 'بیمار';
		}
		$phone = '';
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$phone = (string) \DrPlus\Utils\User::get_phone( $uid );
		}
		MHC_Sms::send(
			'patient_decision_ready',
			$phone,
			array(
				'name' => $name,
				'url'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $cid,
			),
			'mhc:decision:' . $cid . ':' . (string) ( $course['status'] ?? '' )
		);
	}
}
