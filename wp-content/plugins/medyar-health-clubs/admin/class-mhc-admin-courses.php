<?php
/**
 * Admin courses list + basic course detail (timeline).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Courses {

	public const SLUG = 'mhc-courses';

	public static function boot(): void {
		// No develop-only close tool: use test clock expire for new-course tests.
	}

	public static function render_list(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$allowed = array(
			'',
			'pending_payment',
			'awaiting_doctor',
			'intake',
			'scheduling',
			'monitoring',
			'review',
			'closed',
			'expired',
		);
		if ( ! in_array( $status, $allowed, true ) ) {
			$status = '';
		}
		$rows = self::query( $status, 100 );

		echo '<div class="wrap"><h1>' . esc_html__( 'دوره‌ها', 'medyar-health-clubs' ) . '</h1>';
		echo MHC_Admin_UI::hint( 'لیست ساده با فیلتر وضعیت. جزئیات کامل پرونده و نمودار در فاز ۹.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! empty( $_GET['mhc_ticked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'کران باشگاه یک‌بار اجرا شد.', 'medyar-health-clubs' ) . '</p></div>';
		}
		$tick_url = wp_nonce_url( admin_url( 'admin-post.php?action=mhc_tick_now' ), 'mhc_tick_now' );
		echo '<p><a class="button" href="' . esc_url( $tick_url ) . '">' . esc_html__( 'اجرای فوری کران (mhc_tick)', 'medyar-health-clubs' ) . '</a></p>';

		echo '<form method="get" style="margin:12px 0">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		echo '<label>' . esc_html__( 'وضعیت', 'medyar-health-clubs' ) . ' ';
		echo '<select name="status"><option value="">' . esc_html__( 'همه', 'medyar-health-clubs' ) . '</option>';
		foreach ( $allowed as $st ) {
			if ( '' === $st ) {
				continue;
			}
			echo '<option value="' . esc_attr( $st ) . '"' . selected( $status, $st, false ) . '>' . esc_html( MHC_Labels::course_status( $st ) ) . '</option>';
		}
		echo '</select></label> ';
		submit_button( __( 'فیلتر', 'medyar-health-clubs' ), 'secondary', '', false );
		echo '</form>';

		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'دوره‌ای یافت نشد.', 'medyar-health-clubs' ) . '</p></div>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>ID</th><th>' . esc_html__( 'شماره', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'بیمار', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'پزشک', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'وضعیت', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'منبع', 'medyar-health-clubs' ) . '</th><th></th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$uid  = (int) ( $row['patient_user_id'] ?? 0 );
			$user = get_userdata( $uid );
			$name = $user ? $user->display_name : ( '#' . $uid );
			$doc  = '—';
			$did  = (int) ( $row['doctor_id'] ?? 0 );
			if ( $did > 0 ) {
				$drow = self::doctor( $did );
				if ( $drow ) {
					$doc = trim( (string) ( $drow['first_name'] ?? '' ) . ' ' . (string) ( $drow['last_name'] ?? '' ) );
				} else {
					$doc = '#' . $did;
				}
			}
			$view = admin_url( 'admin.php?page=' . self::SLUG . '&course=' . (int) $row['id'] );
			echo '<tr>';
			echo '<td>' . esc_html( (string) (int) $row['id'] ) . '</td>';
			echo '<td>' . esc_html( (string) (int) ( $row['number'] ?? 0 ) ) . '</td>';
			echo '<td>' . esc_html( $name ) . '</td>';
			echo '<td>' . esc_html( $doc ) . '</td>';
			echo '<td>' . esc_html( MHC_Labels::course_status( (string) ( $row['status'] ?? '' ) ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $row['source'] ?? '' ) ) . '</td>';
			echo '<td><a href="' . esc_url( $view ) . '">' . esc_html__( 'مشاهده', 'medyar-health-clubs' ) . '</a></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function render_page(): void {
		$course_id = isset( $_GET['course'] ) ? absint( $_GET['course'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $course_id > 0 ) {
			self::render_detail( $course_id );
			return;
		}
		self::render_list();
	}

	private static function render_detail( int $course_id ): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$row = self::course( $course_id );
		echo '<div class="wrap"><h1>' . esc_html__( 'صفحهٔ دوره', 'medyar-health-clubs' ) . '</h1>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">&larr; ' . esc_html__( 'بازگشت به فهرست', 'medyar-health-clubs' ) . '</a></p>';
		if ( ! $row ) {
			echo '<p>' . esc_html__( 'دوره یافت نشد.', 'medyar-health-clubs' ) . '</p></div>';
			return;
		}
		$uid  = (int) ( $row['patient_user_id'] ?? 0 );
		$user = get_userdata( $uid );
		$pat  = MHC_Patients::row_for_user( $uid ) ?: array();
		$did  = (int) ( $row['doctor_id'] ?? 0 );
		$doc  = $did > 0 ? self::doctor( $did ) : null;

		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th>' . esc_html__( 'شناسه', 'medyar-health-clubs' ) . '</th><td>' . esc_html( (string) $course_id ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'شمارهٔ دوره', 'medyar-health-clubs' ) . '</th><td>' . esc_html( (string) (int) ( $row['number'] ?? 0 ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'وضعیت', 'medyar-health-clubs' ) . '</th><td>' . esc_html( MHC_Labels::course_status( (string) ( $row['status'] ?? '' ) ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'منبع', 'medyar-health-clubs' ) . '</th><td>' . esc_html( (string) ( $row['source'] ?? '' ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'بیمار', 'medyar-health-clubs' ) . '</th><td>' . esc_html( $user ? $user->display_name : ( '#' . $uid ) );
		if ( $pat ) {
			echo ' — ' . esc_html( trim( (string) ( $pat['first_name'] ?? '' ) . ' ' . (string) ( $pat['last_name'] ?? '' ) ) );
			echo ' · ' . esc_html( (string) ( $pat['province'] ?? '' ) . '/' . (string) ( $pat['city_id'] ?? '' ) );
		}
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'پزشک', 'medyar-health-clubs' ) . '</th><td>';
		if ( $doc ) {
			echo esc_html( trim( (string) ( $doc['first_name'] ?? '' ) . ' ' . (string) ( $doc['last_name'] ?? '' ) ) );
		} else {
			echo esc_html__( 'هنوز مشخص نشده', 'medyar-health-clubs' );
		}
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'مبلغ', 'medyar-health-clubs' ) . '</th><td>' . esc_html( (string) (int) ( $row['price'] ?? 0 ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'ایجاد', 'medyar-health-clubs' ) . '</th><td dir="ltr">' . esc_html( (string) ( $row['created_at'] ?? '' ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'به‌روزرسانی', 'medyar-health-clubs' ) . '</th><td dir="ltr">' . esc_html( (string) ( $row['updated_at'] ?? '' ) ) . '</td></tr>';
		echo '</tbody></table>';

		$events = self::timeline( $course_id );
		echo '<h2>' . esc_html__( 'تایم‌لاین وضعیت', 'medyar-health-clubs' ) . '</h2>';
		if ( ! $events ) {
			echo '<p>' . esc_html__( 'رویدادی ثبت نشده است.', 'medyar-health-clubs' ) . '</p>';
		} else {
			echo '<ol>';
			foreach ( $events as $ev ) {
				$action = (string) ( $ev['action'] ?? '' );
				$at     = (string) ( $ev['created_at'] ?? '' );
				echo '<li><code dir="ltr">' . esc_html( $at ) . '</code> — ' . esc_html( $action ) . '</li>';
			}
			echo '</ol>';
		}
		echo '</div>';
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function query( string $status, int $limit ): array {
		if ( ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		if ( '' === $status ) {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$t} WHERE club = %s ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'bp',
				max( 1, $limit )
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$t} WHERE club = %s AND status = %s ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'bp',
				$status,
				max( 1, $limit )
			);
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function course( int $id ): ?array {
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function doctor( int $id ): ?array {
		global $wpdb;
		$t = MHC_DB::table( 'doctors' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function timeline( int $course_id ): array {
		if ( ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$t = MHC_DB::table( 'audit' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action, created_at FROM {$t} WHERE object_type = %s AND object_id = %d ORDER BY id ASC LIMIT 100", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'course',
				$course_id
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}
}
