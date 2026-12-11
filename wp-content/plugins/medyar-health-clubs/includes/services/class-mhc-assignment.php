<?php
/**
 * Doctor assignment for awaiting_doctor courses (auto + manual).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Assignment {

	/**
	 * @return array<string,mixed>|\WP_Error Updated course.
	 */
	public static function assign( int $course_id, int $doctor_id, int $actor = 0 ) {
		if ( $course_id < 1 || $doctor_id < 1 ) {
			return new WP_Error( 'mhc_bad', 'شناسه نامعتبر است.' );
		}
		$doc = self::doctor_eligible( $doctor_id );
		if ( ! $doc ) {
			return new WP_Error( 'mhc_doctor', 'این پزشک برای تخصیص در دسترس نیست.' );
		}
		$course = self::course( $course_id );
		if ( ! $course || 'awaiting_doctor' !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_course', 'دوره در صف تخصیص نیست.' );
		}
		$updated = MHC_Course_Machine::transition(
			$course_id,
			'intake',
			array( 'doctor_id' => $doctor_id )
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		self::notify_assigned( $updated, $doc );
		MHC_Audit::log(
			'course_assigned',
			'course',
			$course_id,
			array( 'doctor_id' => null ),
			array(
				'doctor_id' => $doctor_id,
				'actor'     => $actor,
			)
		);
		return $updated;
	}

	/**
	 * Change/assign doctor before monitoring (A-09-3).
	 * Allowed: pending_payment, awaiting_doctor, intake, scheduling.
	 *
	 * @return array<string,mixed>|\WP_Error Updated course.
	 */
	public static function reassign( int $course_id, int $doctor_id, int $actor = 0 ) {
		if ( $course_id < 1 || $doctor_id < 1 ) {
			return new WP_Error( 'mhc_bad', 'شناسه نامعتبر است.' );
		}
		$course = self::course( $course_id );
		if ( ! $course ) {
			return new WP_Error( 'mhc_course', 'دوره یافت نشد.' );
		}
		$status = (string) ( $course['status'] ?? '' );
		$allowed = array( 'pending_payment', 'awaiting_doctor', 'intake', 'scheduling' );
		if ( ! in_array( $status, $allowed, true ) ) {
			return new WP_Error( 'mhc_locked', 'بعد از شروع پایش پزشک قابل تغییر نیست.' );
		}
		$doc = self::doctor_eligible( $doctor_id );
		if ( ! $doc ) {
			return new WP_Error( 'mhc_doctor', 'این پزشک برای تخصیص در دسترس نیست.' );
		}
		$prev = (int) ( $course['doctor_id'] ?? 0 );
		if ( $prev === $doctor_id && 'awaiting_doctor' !== $status ) {
			return $course;
		}
		if ( 'awaiting_doctor' === $status ) {
			return self::assign( $course_id, $doctor_id, $actor );
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$ok = $wpdb->update(
			$t,
			array(
				'doctor_id'  => $doctor_id,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $course_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
		if ( false === $ok ) {
			return new WP_Error( 'mhc_db', 'ذخیره‌ی پزشک انجام نشد.' );
		}
		$updated = self::course( $course_id );
		if ( ! $updated ) {
			return new WP_Error( 'mhc_course', 'دوره یافت نشد.' );
		}
		self::notify_assigned( $updated, $doc );
		MHC_Audit::log(
			'course_doctor_changed',
			'course',
			$course_id,
			array( 'doctor_id' => $prev ?: null ),
			array(
				'doctor_id' => $doctor_id,
				'actor'     => $actor,
			)
		);
		return $updated;
	}

	/**
	 * Auto-assign one course if mode=auto. Returns true if assigned.
	 */
	public static function auto_assign_course( int $course_id ): bool {
		if ( 'auto' !== (string) MHC_Settings::get( 'assignment_mode' ) ) {
			return false;
		}
		$course = self::course( $course_id );
		if ( ! $course || 'awaiting_doctor' !== (string) ( $course['status'] ?? '' ) ) {
			return false;
		}
		$patient = MHC_Patients::for_course( $course );
		$ranked  = self::rank_doctors( $patient ?: array() );
		if ( empty( $ranked ) ) {
			self::notify_admin_no_doctor( $course );
			return false;
		}
		$best = $ranked[0];
		$res  = self::assign( $course_id, (int) $best['id'] );
		return ! is_wp_error( $res );
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function awaiting_list( int $limit = 50 ): array {
		if ( ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE club = %s AND status = %s ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'bp',
				'awaiting_doctor',
				$max = max( 1, $limit )
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Rank available approved doctors: same city > same province > others; fewer active courses; higher invite activity ignored for now.
	 *
	 * @param array<string,mixed> $patient Patient row (province/city_id).
	 * @return array<int,array<string,mixed>>
	 */
	public static function rank_doctors( array $patient ): array {
		if ( ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$dt = MHC_DB::table( 'doctors' );
		$ct = MHC_DB::table( 'courses' );
		$rt = MHC_DB::table( 'ratings' );
		$docs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.*, (
					SELECT COUNT(*) FROM {$ct} c
					WHERE c.doctor_id = d.id AND c.status NOT IN ('closed','expired','pending_payment')
				) AS active_courses,
				(
					SELECT COALESCE(AVG((r.speed + r.clarity + r.satisfaction) / 3), 0)
					FROM {$rt} r WHERE r.doctor_id = d.id
				) AS rating_avg
				FROM {$dt} d
				WHERE d.club = %s AND d.status = %s AND d.available = 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'bp',
				'approved'
			),
			ARRAY_A
		);
		if ( ! is_array( $docs ) ) {
			return array();
		}
		$p_prov = strtoupper( (string) ( $patient['province'] ?? '' ) );
		$p_city = (string) ( $patient['city_id'] ?? '' );
		usort(
			$docs,
			static function ( $a, $b ) use ( $p_prov, $p_city ) {
				$sa = self::geo_score( $a, $p_prov, $p_city );
				$sb = self::geo_score( $b, $p_prov, $p_city );
				if ( $sa !== $sb ) {
					return $sb <=> $sa;
				}
				$ca = (int) ( $a['active_courses'] ?? 0 );
				$cb = (int) ( $b['active_courses'] ?? 0 );
				if ( $ca !== $cb ) {
					return $ca <=> $cb;
				}
				$ra = (float) ( $a['rating_avg'] ?? 0 );
				$rb = (float) ( $b['rating_avg'] ?? 0 );
				if ( $ra !== $rb ) {
					return $rb <=> $ra;
				}
				return ( (int) $a['id'] ) <=> ( (int) $b['id'] );
			}
		);
		return $docs;
	}

	/**
	 * @param array<string,mixed> $doc Doctor.
	 */
	private static function geo_score( array $doc, string $p_prov, string $p_city ): int {
		$d_prov = strtoupper( (string) ( $doc['province'] ?? '' ) );
		$d_city = (string) ( $doc['city_id'] ?? '' );
		if ( '' !== $p_city && $d_city === $p_city ) {
			return 30;
		}
		if ( '' !== $p_prov && $d_prov === $p_prov ) {
			return 20;
		}
		return 10;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function doctor_eligible( int $doctor_id ): ?array {
		global $wpdb;
		$t = MHC_DB::table( 'doctors' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE id = %d AND club = %s AND status = %s AND available = 1 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id,
				'bp',
				'approved'
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function course( int $course_id ): ?array {
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @param array<string,mixed> $course Course.
	 * @param array<string,mixed> $doc Doctor.
	 */
	private static function notify_assigned( array $course, array $doc ): void {
		$uid = (int) ( $course['patient_user_id'] ?? 0 );
		$phone = '';
		if ( $uid > 0 && class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$phone = (string) \DrPlus\Utils\User::get_phone( $uid );
		}
		$name = trim( (string) get_user_meta( $uid, 'first_name', true ) );
		if ( '' === $name ) {
			$name = 'بیمار';
		}
		$url = MHC_Pages::course_url( (int) ( $course['id'] ?? 0 ) );
		MHC_Sms::send(
			'patient_doctor_assigned',
			$phone,
			array(
				'name' => $name,
				'url'  => $url,
			),
			'mhc:patient_doctor_assigned:' . (int) ( $course['id'] ?? 0 )
		);
		$dphone = '';
		$duid   = (int) ( $doc['user_id'] ?? 0 );
		if ( $duid > 0 && class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$dphone = (string) \DrPlus\Utils\User::get_phone( $duid );
		}
		MHC_Sms::send(
			'doctor_assigned',
			$dphone,
			array(
				'course' => (string) (int) ( $course['id'] ?? 0 ),
				'url'    => MHC_Pages::panel_url( 'doctor', 'patients' ),
			),
			'mhc:doctor_assigned:' . (int) ( $course['id'] ?? 0 )
		);
	}

	/**
	 * @param array<string,mixed> $course Course.
	 */
	private static function notify_admin_no_doctor( array $course ): void {
		$key = 'mhc_no_doctor_sms_' . (int) ( $course['id'] ?? 0 );
		if ( get_transient( $key ) ) {
			return;
		}
		MHC_Sms::send_admins(
			'admin_patient_unassigned',
			array(
				'course' => (string) (int) ( $course['id'] ?? 0 ),
				'url'    => admin_url( 'admin.php?page=mhc-assign' ),
			),
			'mhc:no_doctor:' . (int) ( $course['id'] ?? 0 )
		);
		set_transient( $key, 1, DAY_IN_SECONDS );
	}
}
