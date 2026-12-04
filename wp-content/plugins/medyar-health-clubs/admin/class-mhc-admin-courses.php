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
		add_action( 'admin_post_mhc_close_course', array( __CLASS__, 'handle_close' ) );
		add_action( 'admin_post_mhc_retry_earning', array( __CLASS__, 'handle_retry_earning' ) );
		add_action( 'admin_post_mhc_set_nurse', array( __CLASS__, 'handle_set_nurse' ) );
	}

	public static function handle_close(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_close_course' );
		$cid = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$r   = MHC_Course_Close::close(
			$cid,
			array(
				'result'      => isset( $_POST['result'] ) ? sanitize_key( wp_unslash( (string) $_POST['result'] ) ) : '',
				'result_note' => isset( $_POST['result_note'] ) ? wp_unslash( (string) $_POST['result_note'] ) : '',
			)
		);
		$url = admin_url( 'admin.php?page=' . self::SLUG . '&course=' . $cid );
		if ( is_wp_error( $r ) ) {
			wp_safe_redirect( add_query_arg( 'mhc_err', rawurlencode( $r->get_error_message() ), $url ) );
			exit;
		}
		$q = array( 'mhc_closed' => '1' );
		if ( empty( $r['earn_ok'] ) ) {
			$q['mhc_earn_err'] = '1';
		}
		wp_safe_redirect( add_query_arg( $q, $url ) );
		exit;
	}

	public static function handle_retry_earning(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_retry_earning' );
		$cid = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$r   = MHC_Earnings::ensure_for_course( $cid );
		$url = admin_url( 'admin.php?page=' . self::SLUG . '&course=' . $cid );
		if ( is_wp_error( $r ) ) {
			wp_safe_redirect( add_query_arg( 'mhc_earn_err', rawurlencode( $r->get_error_message() ), $url ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'mhc_earn_ok', '1', $url ) );
		exit;
	}

	public static function handle_set_nurse(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_set_nurse' );
		$cid = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$nid = isset( $_POST['nurse_user_id'] ) ? absint( $_POST['nurse_user_id'] ) : 0;
		if ( ! empty( $_POST['mhc_clear_nurse'] ) ) {
			$nid = 0;
		}
		$r = MHC_Course_Close::set_nurse( $cid, $nid );
		$url = admin_url( 'admin.php?page=' . self::SLUG . '&course=' . $cid );
		if ( is_wp_error( $r ) ) {
			wp_safe_redirect( add_query_arg( 'mhc_err', rawurlencode( $r->get_error_message() ), $url ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'mhc_nurse', '1', $url ) );
		exit;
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

		if ( ! empty( $_GET['mhc_closed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>' . esc_html__( 'دوره بسته شد.', 'medyar-health-clubs' ) . '</p></div>';
		}
		if ( ! empty( $_GET['mhc_earn_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>' . esc_html__( 'واریز سهم پزشک انجام شد.', 'medyar-health-clubs' ) . '</p></div>';
		}
		if ( ! empty( $_GET['mhc_earn_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$em = sanitize_text_field( wp_unslash( (string) $_GET['mhc_earn_err'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'سهم پزشک در وضعیت در انتظار ماند.', 'medyar-health-clubs' );
			if ( '1' !== $em && '' !== $em ) {
				echo ' ' . esc_html( $em );
			}
			echo '</p></div>';
		}
		if ( ! empty( $_GET['mhc_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( (string) $_GET['mhc_err'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$status = (string) ( $row['status'] ?? '' );
		$earn   = MHC_Earnings::for_course( $course_id );

		if ( 'awaiting_result' === $status ) {
			echo '<h2>' . esc_html__( 'نتیجهٔ دوره', 'medyar-health-clubs' ) . '</h2>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="max-width:560px;padding:16px;border:1px solid #c3c4c7;background:#fff;border-radius:8px">';
			wp_nonce_field( 'mhc_close_course' );
			echo '<input type="hidden" name="action" value="mhc_close_course" />';
			echo '<input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
			echo '<p><label>' . esc_html__( 'نتیجه', 'medyar-health-clubs' ) . '<br><select name="result" required>';
			echo '<option value="">' . esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ) . '</option>';
			foreach ( MHC_Course_Close::RESULTS as $k => $lab ) {
				echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $lab ) . '</option>';
			}
			echo '</select></label></p>';
			echo '<p><label>' . esc_html__( 'توضیح (اختیاری)', 'medyar-health-clubs' ) . '<br><textarea name="result_note" rows="3" class="large-text"></textarea></label></p>';
			echo '<p><button type="submit" class="button button-primary" onclick="return confirm(\'' . esc_js( __( 'دوره بسته شود و پیامک امتیاز برود؟', 'medyar-health-clubs' ) ) . '\')">' . esc_html__( 'ثبت نتیجه و بستن دوره', 'medyar-health-clubs' ) . '</button></p>';
			echo '</form>';
		} elseif ( 'closed' === $status ) {
			echo '<h2>' . esc_html__( 'نتیجهٔ ثبت‌شده', 'medyar-health-clubs' ) . '</h2>';
			$rk = (string) ( $row['result'] ?? '' );
			echo '<p><b>' . esc_html( MHC_Course_Close::RESULTS[ $rk ] ?? $rk ) . '</b></p>';
			if ( ! empty( $row['result_note'] ) ) {
				echo '<p>' . esc_html( (string) $row['result_note'] ) . '</p>';
			}
			if ( $earn ) {
				echo '<p>' . esc_html__( 'سهم پزشک', 'medyar-health-clubs' ) . ': ' . esc_html( (string) (int) ( $earn['amount'] ?? 0 ) ) . ' — ' . esc_html( (string) ( $earn['status'] ?? '' ) ) . '</p>';
				if ( 'pending' === (string) ( $earn['status'] ?? '' ) ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					wp_nonce_field( 'mhc_retry_earning' );
					echo '<input type="hidden" name="action" value="mhc_retry_earning" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
					echo '<button class="button">' . esc_html__( 'تلاش دوباره برای واریز', 'medyar-health-clubs' ) . '</button></form>';
				}
			}
		}

		echo '<h2>' . esc_html__( 'پرستار هماهنگ‌کننده', 'medyar-health-clubs' ) . '</h2>';
		$nid = (int) ( $row['nurse_user_id'] ?? 0 );
		if ( $nid > 0 ) {
			$nu = get_userdata( $nid );
			echo '<p>' . esc_html( $nu ? $nu->display_name : ( '#' . $nid ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
			wp_nonce_field( 'mhc_set_nurse' );
			echo '<input type="hidden" name="action" value="mhc_set_nurse" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
			echo '<input type="hidden" name="mhc_clear_nurse" value="1" />';
			echo '<button class="button">' . esc_html__( 'حذف پرستار', 'medyar-health-clubs' ) . '</button></form>';
		}
		$nurses = MHC_Course_Close::search_nurses( '', 30 );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:10px">';
		wp_nonce_field( 'mhc_set_nurse' );
		echo '<input type="hidden" name="action" value="mhc_set_nurse" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
		echo '<select name="nurse_user_id"><option value="0">' . esc_html__( 'انتخاب پرستار…', 'medyar-health-clubs' ) . '</option>';
		foreach ( $nurses as $n ) {
			echo '<option value="' . esc_attr( (string) $n['id'] ) . '"' . selected( $nid, (int) $n['id'], false ) . '>' . esc_html( $n['name'] ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'ذخیره پرستار', 'medyar-health-clubs' ), 'secondary', '', false );
		echo '</form>';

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
