<?php
/**
 * Patient ratings of doctors (one per course).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Ratings {

	public const CRITERIA = array(
		'speed'        => 'سرعت پاسخ',
		'clarity'      => 'وضوح توضیحات',
		'satisfaction' => 'رضایت از روند درمان',
	);

	/** Subtitles shown under criterion titles (P-11 / D-08). */
	public const CRITERIA_HINT = array(
		'speed'        => 'از پایان پایش تا نوشتن نسخه',
		'clarity'      => 'دستور مصرف و پیام پزشک',
		'satisfaction' => 'نتیجه‌ی کلی این دوره',
	);

	/**
	 * @return array<string,mixed>|null
	 */
	public static function for_course( int $course_id ): ?array {
		if ( $course_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t = MHC_DB::table( 'ratings' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE course_id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @param array<string,mixed> $input speed/clarity/satisfaction 1-5 + comment.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function submit( int $course_id, int $patient_user_id, array $input ) {
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$course = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $course ) || (int) ( $course['patient_user_id'] ?? 0 ) !== $patient_user_id ) {
			return new WP_Error( 'mhc_rate', 'اجازه ندارید.', array( 'status' => 403 ) );
		}
		if ( 'closed' !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_rate', 'فقط بعد از بستن دوره می‌توان امتیاز داد.' );
		}
		if ( self::for_course( $course_id ) ) {
			return new WP_Error( 'mhc_rate', 'امتیاز این دوره قبلاً ثبت شده است.' );
		}
		$doctor_id = (int) ( $course['doctor_id'] ?? 0 );
		if ( $doctor_id < 1 ) {
			return new WP_Error( 'mhc_rate', 'پزشک دوره مشخص نیست.' );
		}
		$vals = array();
		foreach ( array_keys( self::CRITERIA ) as $k ) {
			$n = (int) ( $input[ $k ] ?? 0 );
			if ( $n < 1 || $n > 5 ) {
				return new WP_Error( 'mhc_rate', 'امتیاز هر معیار باید بین ۱ تا ۵ باشد.' );
			}
			$vals[ $k ] = $n;
		}
		$comment = sanitize_textarea_field( (string) ( $input['comment'] ?? '' ) );
		$now     = MHC_Clock::now_utc();
		$t       = MHC_DB::table( 'ratings' );
		$ok      = $wpdb->insert(
			$t,
			array(
				'club'            => 'bp',
				'course_id'       => $course_id,
				'doctor_id'       => $doctor_id,
				'patient_user_id' => $patient_user_id,
				'speed'           => $vals['speed'],
				'clarity'         => $vals['clarity'],
				'satisfaction'    => $vals['satisfaction'],
				'comment'         => $comment,
				'created_at'      => $now,
				'updated_at'      => $now,
			),
			array( '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new WP_Error( 'mhc_rate', 'ثبت امتیاز ممکن نشد.' );
		}
		$row = self::for_course( $course_id );
		MHC_Audit::log( 'rating_submitted', 'course', $course_id, null, $vals );
		return $row ?: array();
	}

	/**
	 * Aggregate for doctor D-08.
	 *
	 * @return array{avg:float,n:int,closed:int,speed:float,clarity:float,satisfaction:float,rows:array<int,array<string,mixed>>}
	 */
	public static function doctor_summary( int $doctor_id ): array {
		global $wpdb;
		$rt = MHC_DB::table( 'ratings' );
		$ct = MHC_DB::table( 'courses' );
		$agg = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(1) AS n,
					AVG(speed) AS speed,
					AVG(clarity) AS clarity,
					AVG(satisfaction) AS satisfaction
				FROM {$rt} WHERE doctor_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id
			),
			ARRAY_A
		);
		$n = (int) ( $agg['n'] ?? 0 );
		$speed = (float) ( $agg['speed'] ?? 0 );
		$clarity = (float) ( $agg['clarity'] ?? 0 );
		$sat = (float) ( $agg['satisfaction'] ?? 0 );
		$avg = $n > 0 ? round( ( $speed + $clarity + $sat ) / 3, 1 ) : 0.0;
		$closed = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(1) FROM {$ct} WHERE doctor_id = %d AND status = 'closed'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id
			)
		);
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$rt} WHERE doctor_id = %d ORDER BY id DESC LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id
			),
			ARRAY_A
		);
		return array(
			'avg'          => $avg,
			'n'            => $n,
			'closed'       => $closed,
			'speed'        => round( $speed, 1 ),
			'clarity'      => round( $clarity, 1 ),
			'satisfaction' => round( $sat, 1 ),
			'rows'         => is_array( $rows ) ? $rows : array(),
		);
	}

	/**
	 * Mean overall rating for a doctor (for admin / assignment).
	 */
	public static function doctor_avg( int $doctor_id ): float {
		$s = self::doctor_summary( $doctor_id );
		return (float) ( $s['avg'] ?? 0 );
	}
}
