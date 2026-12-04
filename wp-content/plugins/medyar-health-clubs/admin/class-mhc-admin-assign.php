<?php
/**
 * Admin assignment queue for awaiting_doctor courses.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Assign {

	public const SLUG = 'mhc-assign';

	public static function boot(): void {
		add_action( 'admin_post_mhc_assign_doctor', array( __CLASS__, 'handle_assign' ) );
	}

	public static function render_page(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$rows = MHC_Assignment::awaiting_list( 100 );
		echo '<div class="wrap"><h1>' . esc_html__( 'صف تخصیص پزشک', 'medyar-health-clubs' ) . '</h1>';
		echo MHC_Admin_UI::hint( 'دوره‌های در انتظار پزشک. در حالت خودکار، کران هم تخصیص می‌زند.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'دوره‌ای در صف نیست.', 'medyar-health-clubs' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>ID</th><th>' . esc_html__( 'بیمار', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'منبع', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'تخصیص', 'medyar-health-clubs' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$uid  = (int) ( $row['patient_user_id'] ?? 0 );
			$user = get_userdata( $uid );
			$name = $user ? $user->display_name : ( '#' . $uid );
			$pat  = MHC_Patients::row_for_user( $uid ) ?: array();
			$ranked = MHC_Assignment::rank_doctors( $pat );
			echo '<tr>';
			echo '<td>' . esc_html( (string) (int) $row['id'] ) . '</td>';
			echo '<td>' . esc_html( $name ) . '</td>';
			echo '<td>' . esc_html( (string) ( $row['source'] ?? '' ) ) . '</td>';
			echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:8px;align-items:center">';
			wp_nonce_field( 'mhc_assign_doctor' );
			echo '<input type="hidden" name="action" value="mhc_assign_doctor" />';
			echo '<input type="hidden" name="course_id" value="' . esc_attr( (string) (int) $row['id'] ) . '" />';
			echo '<select name="doctor_id" required>';
			echo '<option value="">' . esc_html__( 'پزشک…', 'medyar-health-clubs' ) . '</option>';
			foreach ( $ranked as $d ) {
				$dn = trim( (string) ( $d['first_name'] ?? '' ) . ' ' . (string) ( $d['last_name'] ?? '' ) );
				$label = $dn . ' — ' . (string) ( $d['specialty'] ?? '' ) . ' (فعال: ' . (int) ( $d['active_courses'] ?? 0 ) . ')';
				echo '<option value="' . esc_attr( (string) (int) $d['id'] ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'تخصیص', 'medyar-health-clubs' ) . '</button>';
			echo '</form></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function handle_assign(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این کار را ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_assign_doctor' );
		$course_id = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$doctor_id = isset( $_POST['doctor_id'] ) ? absint( $_POST['doctor_id'] ) : 0;
		$res = MHC_Assignment::assign( $course_id, $doctor_id, get_current_user_id() );
		$back = admin_url( 'admin.php?page=' . self::SLUG );
		if ( is_wp_error( $res ) ) {
			$back = add_query_arg( 'mhc_err', rawurlencode( $res->get_error_message() ), $back );
		} else {
			$back = add_query_arg( 'mhc_ok', '1', $back );
		}
		wp_safe_redirect( $back );
		exit;
	}
}
