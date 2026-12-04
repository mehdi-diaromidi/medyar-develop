<?php
/**
 * Printable report / prescription HTML (?mhc_print=report|rx&course=ID).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Print {

	public static function boot(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_print' ), 1 );
	}

	public static function report_url( int $course_id ): string {
		return add_query_arg(
			array(
				'mhc_print' => 'report',
				'course'    => $course_id,
			),
			home_url( '/' )
		);
	}

	public static function rx_url( int $course_id ): string {
		return add_query_arg(
			array(
				'mhc_print' => 'rx',
				'course'    => $course_id,
			),
			home_url( '/' )
		);
	}

	public static function maybe_print(): void {
		$kind = isset( $_GET['mhc_print'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_print'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $kind, array( 'report', 'rx' ), true ) ) {
			return;
		}
		$course_id = isset( $_GET['course'] ) ? absint( $_GET['course'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $course_id < 1 ) {
			wp_die( esc_html__( 'دوره نامعتبر است.', 'medyar-health-clubs' ), 400 );
		}
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		$uid = get_current_user_id();
		$course = self::load_course_acl( $course_id, $uid, $kind );
		if ( is_wp_error( $course ) ) {
			status_header( 403 );
			wp_die( esc_html( $course->get_error_message() ), esc_html__( 'دسترسی ندارید', 'medyar-health-clubs' ), array( 'response' => 403 ) );
		}
		if ( ! is_array( $course ) ) {
			wp_die( esc_html__( 'دوره پیدا نشد.', 'medyar-health-clubs' ), 404 );
		}

		if ( 'rx' === $kind ) {
			$rx = MHC_Prescriptions::for_course( $course_id );
			if ( ! $rx ) {
				wp_die( esc_html__( 'نسخه‌ای برای این دوره ثبت نشده است.', 'medyar-health-clubs' ), 404 );
			}
			$patient_uid = (int) ( $course['patient_user_id'] ?? 0 );
			$patient     = MHC_Patients::row_for_user( $patient_uid );
			$doctor      = self::doctor_for_course( $course );
			nocache_headers();
			status_header( 200 );
			include MHC_PLUGIN_DIR . 'public/views/print/rx.php';
			exit;
		}

		$status = (string) ( $course['status'] ?? '' );
		$round  = in_array( $status, array( 'review_after', 'prescribed', 'awaiting_result' ), true ) && 'review' !== $status
			? ( ( 'review_after' === $status || (string) ( $_GET['round'] ?? '' ) === '2' ) ? '2' : '1' ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			: '1';
		if ( isset( $_GET['round'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$r = sanitize_key( (string) wp_unslash( $_GET['round'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $r, array( '1', '2' ), true ) || preg_match( '/^r\d+$/', $r ) ) {
				$round = $r;
			}
		}
		$slots   = MHC_Slots::for_course( $course_id, $round );
		$report  = MHC_Reports::summarize( $slots );
		$intake  = MHC_Intakes::for_course( $course_id );
		$patient_uid = (int) ( $course['patient_user_id'] ?? 0 );
		$patient = MHC_Patients::row_for_user( $patient_uid );

		nocache_headers();
		status_header( 200 );
		include MHC_PLUGIN_DIR . 'public/views/print/report.php';
		exit;
	}

	/**
	 * @return array<string,mixed>|\WP_Error|null
	 */
	private static function load_course_acl( int $course_id, int $uid, string $kind ) {
		if ( current_user_can( 'manage_options' ) ) {
			global $wpdb;
			$ct = MHC_DB::table( 'courses' );
			return $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d LIMIT 1", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
		}
		if ( 'rx' === $kind ) {
			global $wpdb;
			$ct = MHC_DB::table( 'courses' );
			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d AND club = 'bp' LIMIT 1", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
			if ( ! is_array( $row ) ) {
				return new WP_Error( 'mhc_print', 'دوره پیدا نشد.' );
			}
			if ( (int) ( $row['patient_user_id'] ?? 0 ) === $uid ) {
				return $row;
			}
			$as_doc = MHC_Doctor_Decisions::owned_course( $course_id, $uid );
			if ( ! is_wp_error( $as_doc ) ) {
				return $as_doc;
			}
			return new WP_Error( 'mhc_print', 'اجازهٔ این کار را ندارید.' );
		}
		return MHC_Doctor_Decisions::owned_course( $course_id, $uid );
	}

	/**
	 * @param array<string,mixed> $course Course.
	 * @return array<string,mixed>|null
	 */
	private static function doctor_for_course( array $course ): ?array {
		$did = (int) ( $course['doctor_id'] ?? 0 );
		if ( $did < 1 ) {
			return null;
		}
		global $wpdb;
		$dt = MHC_DB::table( 'doctors' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$dt} WHERE id = %d", $did ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}
}
