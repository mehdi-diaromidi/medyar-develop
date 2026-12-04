<?php
/**
 * Printable report HTML (?mhc_print=report&course=ID).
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

	public static function maybe_print(): void {
		$kind = isset( $_GET['mhc_print'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_print'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'report' !== $kind ) {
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
		$course = null;
		if ( current_user_can( 'manage_options' ) ) {
			global $wpdb;
			$ct = MHC_DB::table( 'courses' );
			$course = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d LIMIT 1", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
		} else {
			// Patients and non-owner doctors are denied (no self-print in this phase).
			$course = MHC_Doctor_Decisions::owned_course( $course_id, $uid );
			if ( is_wp_error( $course ) ) {
				status_header( 403 );
				wp_die( esc_html( $course->get_error_message() ), esc_html__( 'دسترسی ندارید', 'medyar-health-clubs' ), array( 'response' => 403 ) );
			}
		}
		if ( ! is_array( $course ) ) {
			wp_die( esc_html__( 'دوره پیدا نشد.', 'medyar-health-clubs' ), 404 );
		}

		$status = (string) ( $course['status'] ?? '' );
		$round  = in_array( $status, array( 'review_after', 'prescribed', 'awaiting_result' ), true ) && 'review' !== $status
			? ( ( 'review_after' === $status || (string) ( $_GET['round'] ?? '' ) === '2' ) ? '2' : '1' ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			: '1';
		if ( isset( $_GET['round'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$r = sanitize_key( (string) wp_unslash( $_GET['round'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $r, array( '1', '2' ), true ) ) {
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
}
