<?php
/**
 * Admin courses list + course detail.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Courses {

	public const SLUG = 'mhc-courses';

	/** @var array<int,array<string,mixed>> */
	private static $slot_cache = array();

	/** @var array<int,string> */
	private static $actor_names = array();

	public static function boot(): void {
		add_action( 'load-mhc-clubs_page_' . self::SLUG, array( __CLASS__, 'load_list_screen' ) );
		add_action( 'admin_post_mhc_close_course', array( __CLASS__, 'handle_close' ) );
		add_action( 'admin_post_mhc_retry_earning', array( __CLASS__, 'handle_retry_earning' ) );
		add_action( 'admin_post_mhc_set_nurse', array( __CLASS__, 'handle_set_nurse' ) );
		add_action( 'admin_post_mhc_change_doctor', array( __CLASS__, 'handle_change_doctor' ) );
		add_action( 'admin_post_mhc_courses_csv', array( __CLASS__, 'handle_csv' ) );
	}

	public static function load_list_screen(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['course'] ) && absint( $_GET['course'] ) > 0 ) {
			return;
		}
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'دوره در هر صفحه', 'medyar-health-clubs' ),
				'default' => 20,
				'option'  => 'mhc_courses_per_page',
			)
		);

		if ( ! empty( $_GET['_wp_http_referer'] ) && isset( $_SERVER['REQUEST_URI'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( remove_query_arg( array( '_wp_http_referer', '_wpnonce', 'action', 'action2', 'filter_action' ), wp_unslash( $_SERVER['REQUEST_URI'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			exit;
		}
	}

	public static function handle_close(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ), esc_html__( 'ممنوع', 'medyar-health-clubs' ), array( 'response' => 403 ) );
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
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ), esc_html__( 'ممنوع', 'medyar-health-clubs' ), array( 'response' => 403 ) );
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
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ), esc_html__( 'ممنوع', 'medyar-health-clubs' ), array( 'response' => 403 ) );
		}
		check_admin_referer( 'mhc_set_nurse' );
		$cid = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$nid = isset( $_POST['nurse_user_id'] ) ? absint( $_POST['nurse_user_id'] ) : 0;
		if ( ! empty( $_POST['mhc_clear_nurse'] ) ) {
			$nid = 0;
		}
		$r   = MHC_Course_Close::set_nurse( $cid, $nid );
		$url = admin_url( 'admin.php?page=' . self::SLUG . '&course=' . $cid );
		if ( is_wp_error( $r ) ) {
			wp_safe_redirect( add_query_arg( 'mhc_err', rawurlencode( $r->get_error_message() ), $url ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'mhc_nurse', '1', $url ) );
		exit;
	}

	public static function handle_change_doctor(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ), esc_html__( 'ممنوع', 'medyar-health-clubs' ), array( 'response' => 403 ) );
		}
		check_admin_referer( 'mhc_change_doctor' );
		$cid = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$did = isset( $_POST['doctor_id'] ) ? absint( $_POST['doctor_id'] ) : 0;
		$r   = MHC_Assignment::reassign( $cid, $did, get_current_user_id() );
		$url = admin_url( 'admin.php?page=' . self::SLUG . '&course=' . $cid );
		if ( is_wp_error( $r ) ) {
			wp_safe_redirect( add_query_arg( 'mhc_err', rawurlencode( $r->get_error_message() ), $url ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'mhc_doc_ok', '1', $url ) );
		exit;
	}

	public static function handle_csv(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ), esc_html__( 'ممنوع', 'medyar-health-clubs' ), array( 'response' => 403 ) );
		}
		check_admin_referer( 'mhc_courses_csv' );
		$filters = MHC_Courses_Table::filters_from_request();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mhc-courses-' . gmdate( 'Ymd-His' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		MHC_Courses_Table::stream_csv( $out, $filters );
		fclose( $out );
		exit;
	}

	public static function render_list(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}

		$table = new MHC_Courses_Table();
		$table->prepare_items();

		echo '<div class="wrap" dir="rtl"><h1 class="wp-heading-inline">' . esc_html__( 'دوره‌ها', 'medyar-health-clubs' ) . '</h1>';
		printf(
			'<a class="page-title-action" href="%s"><span class="dashicons dashicons-download" aria-hidden="true" style="vertical-align:middle;margin-inline-end:4px"></span>%s</a>',
			esc_url( $table->csv_url() ),
			esc_html__( 'خروجی CSV', 'medyar-health-clubs' )
		);
		echo MHC_Admin_UI::hint( 'جست‌وجو بر اساس نام، موبایل یا کد ملی بیمار. فیلترها روی خروجی CSV هم اعمال می‌شوند.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		$table->views();
		$table->search_box( __( 'جست‌وجوی دوره', 'medyar-health-clubs' ), 'mhc-course-search' );
		$table->display();
		echo '</form></div>';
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
		echo '<div class="wrap" dir="rtl"><h1>' . esc_html__( 'جزئیات دوره', 'medyar-health-clubs' ) . '</h1>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">&larr; ' . esc_html__( 'بازگشت به فهرست', 'medyar-health-clubs' ) . '</a></p>';
		echo MHC_Admin_UI::hint( 'تغییر پزشک فقط قبل از شروع پایش امکان‌پذیر است. نمودار کامل از لینک چاپ گزارش در دسترس است.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( ! $row ) {
			echo MHC_Admin_UI::empty_state( __( 'دوره یافت نشد.', 'medyar-health-clubs' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div>';
			return;
		}

		self::detail_notices();

		$uid     = (int) ( $row['patient_user_id'] ?? 0 );
		$user    = get_userdata( $uid );
		$pat     = MHC_Patients::row_for_user( $uid ) ?: array();
		$did     = (int) ( $row['doctor_id'] ?? 0 );
		$doc     = $did > 0 ? self::doctor( $did ) : null;
		$intake  = MHC_Intakes::for_course( $course_id );
		$rx      = MHC_Prescriptions::for_course( $course_id );
		$slots   = MHC_Slots::for_course_all( $course_id );
		$rounds_avail = self::rounds_available( $slots );
		$req_round    = isset( $_GET['mhc_round'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_round'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$round        = ( $req_round && isset( $rounds_avail[ $req_round ] ) ) ? $req_round : self::default_report_round( $row, $slots );
		if ( ! isset( $rounds_avail[ $round ] ) && $rounds_avail ) {
			$round = (string) array_key_first( $rounds_avail );
		}
		$round_slots = array_values(
			array_filter(
				$slots,
				static function ( $s ) use ( $round ) {
					return is_array( $s ) && (string) ( $s['round'] ?? '' ) === $round;
				}
			)
		);
		$report  = $round_slots ? MHC_Reports::summarize( $round_slots ) : null;
		$status  = (string) ( $row['status'] ?? '' );
		$earn    = MHC_Earnings::for_course( $course_id );
		$events  = self::timeline( $course_id );
		self::warm_detail_caches( $slots, $events );
		$reassign_allowed = array( 'pending_payment', 'awaiting_doctor', 'intake', 'scheduling' );
		$detail_base = admin_url( 'admin.php?page=' . self::SLUG . '&course=' . $course_id );

		echo '<div class="mhc-admin-grid">';
		echo '<div>';

		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'بیمار و دوره', 'medyar-health-clubs' ) . '</h2>';
		echo '<table class="widefat striped"><tbody>';
		self::detail_row( __( 'شناسه', 'medyar-health-clubs' ), MHC_Courses_Table::fa_count( $course_id ) );
		self::detail_row( __( 'شمارهٔ دوره', 'medyar-health-clubs' ), MHC_Courses_Table::fa_count( (int) ( $row['number'] ?? 0 ) ) );
		self::detail_row( __( 'وضعیت', 'medyar-health-clubs' ), MHC_Admin_UI::label( 'course_status', $status ) );
		self::detail_row( __( 'منبع', 'medyar-health-clubs' ), self::source_label( (string) ( $row['source'] ?? '' ) ) );
		self::detail_row( __( 'مبلغ دوره', 'medyar-health-clubs' ), MHC_Courses_Table::money( (int) ( $row['price'] ?? 0 ) ) );
		self::detail_row( __( 'پرداخت‌شده', 'medyar-health-clubs' ), MHC_Courses_Table::money( (int) ( $row['paid_amount'] ?? 0 ) ) );
		self::detail_row( __( 'ثبت', 'medyar-health-clubs' ), MHC_Admin_UI::jdate( (string) ( $row['created_at'] ?? '' ), true ) );
		self::detail_row( __( 'به‌روزرسانی', 'medyar-health-clubs' ), MHC_Admin_UI::jdate( (string) ( $row['updated_at'] ?? '' ), true ) );
		echo '</tbody></table></div>';

		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'پروندهٔ اولیه', 'medyar-health-clubs' ) . '</h2>';
		if ( $intake ) {
			$patient_uid = $uid;
			$partial     = MHC_PLUGIN_DIR . 'public/views/doctor/partial-intake-summary.php';
			if ( is_readable( $partial ) ) {
				include $partial;
			} else {
				echo '<p>' . esc_html__( 'پرونده ثبت شده است.', 'medyar-health-clubs' ) . '</p>';
			}
		} else {
			echo '<p class="mhc-muted">' . esc_html__( 'پرونده هنوز تکمیل نشده است.', 'medyar-health-clubs' ) . '</p>';
		}
		echo '</div>';

		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'نوبت‌های پایش', 'medyar-health-clubs' ) . '</h2>';
		if ( count( $rounds_avail ) > 1 ) {
			echo '<p class="mhc-round-switch" style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px">';
			foreach ( $rounds_avail as $rk => $lab ) {
				$url = add_query_arg( 'mhc_round', $rk, $detail_base );
				$cls = ( (string) $rk === (string) $round ) ? 'button button-primary' : 'button';
				printf( '<a class="%s" href="%s">%s</a>', esc_attr( $cls ), esc_url( $url ), esc_html( $lab ) );
			}
			echo '</p>';
		}
		if ( $round_slots ) {
			$chart = MHC_Slots::chart_payload( $round_slots );
			if ( $report ) {
				$round_lab = $rounds_avail[ $round ] ?? ( __( 'گردش', 'medyar-health-clubs' ) . ' ' . $round );
				echo '<p><strong>' . esc_html( $round_lab ) . '</strong>';
				echo ' · ' . esc_html__( 'ثبت‌شده', 'medyar-health-clubs' ) . ': <strong>' . esc_html( MHC_Courses_Table::fa_count( (int) ( $report['recorded_n'] ?? 0 ) ) ) . '</strong>';
				echo ' · ' . esc_html__( 'از دست رفته', 'medyar-health-clubs' ) . ': <strong>' . esc_html( MHC_Courses_Table::fa_count( (int) ( $report['missed_n'] ?? 0 ) ) ) . '</strong></p>';
			}
			echo '<div class="mhc-admin-chart" data-mhc-chart="' . esc_attr( wp_json_encode( $chart, JSON_UNESCAPED_UNICODE ) ?: '{}' ) . '">';
			echo '<div data-mhc-chart-bp></div><div data-mhc-chart-hr style="margin-top:12px"></div>';
			echo '</div>';
			echo '<table class="widefat striped" style="margin-top:12px"><thead><tr>';
			echo '<th>' . esc_html__( 'نوبت', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'زمان', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'وضعیت', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'فشار / ضربان', 'medyar-health-clubs' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $round_slots as $i => $sl ) {
				if ( ! is_array( $sl ) ) {
					continue;
				}
				$st = (string) ( $sl['status'] ?? '' );
				$bp = self::slot_bp_text( $sl );
				echo '<tr><td>' . esc_html( MHC_Courses_Table::fa_count( $i + 1 ) ) . '</td>';
				echo '<td>' . esc_html( MHC_Admin_UI::jdate( (string) ( $sl['due_at'] ?? $sl['opens_at'] ?? '' ), true ) ) . '</td>';
				echo '<td>' . self::slot_status_html( $st ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td dir="ltr"><bdi>' . esc_html( $bp ) . '</bdi></td></tr>';
			}
			echo '</tbody></table>';
			$print_url = add_query_arg( 'round', $round, MHC_Print::report_url( $course_id ) );
			echo '<p style="margin-top:10px"><a class="button" href="' . esc_url( $print_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'چاپ گزارش و نمودار', 'medyar-health-clubs' ) . '</a></p>';
			echo '<script>document.addEventListener("DOMContentLoaded",function(){var r=document.querySelector(".mhc-admin-chart");if(!r||!window.MhcChart)return;var d={};try{d=JSON.parse(r.getAttribute("data-mhc-chart")||"{}")||{};}catch(e){d={};}window.MhcChart.bp(r.querySelector("[data-mhc-chart-bp]"),d);window.MhcChart.hr(r.querySelector("[data-mhc-chart-hr]"),d);});</script>';
		} else {
			echo '<p class="mhc-muted">' . esc_html__( 'نوبتی ثبت نشده است.', 'medyar-health-clubs' ) . '</p>';
		}
		echo '</div>';

		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'نسخه', 'medyar-health-clubs' ) . '</h2>';
		if ( $rx ) {
			$drugs = is_array( $rx['items'] ?? null ) ? $rx['items'] : array();
			$rx_no = self::rx_number_latin( $rx );
			$track = (string) ( $rx['tracking_code'] ?? '' );
			if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_latin_digits' ) ) ) {
				$track = MNS_Format::to_latin_digits( $track );
			}
			echo '<table class="widefat striped"><tbody>';
			echo '<tr><th>' . esc_html__( 'شماره', 'medyar-health-clubs' ) . '</th><td><bdi class="mhc-code" dir="ltr">' . esc_html( $rx_no ) . '</bdi></td></tr>';
			echo '<tr><th>' . esc_html__( 'تاریخ', 'medyar-health-clubs' ) . '</th><td>' . esc_html( MHC_Admin_UI::jdate( (string) ( $rx['created_at'] ?? '' ), true ) ) . '</td></tr>';
			echo '<tr><th>' . esc_html__( 'تعداد دارو', 'medyar-health-clubs' ) . '</th><td>' . esc_html( MHC_Courses_Table::fa_count( count( $drugs ) ) ) . '</td></tr>';
			echo '<tr><th>' . esc_html__( 'کد پیگیری', 'medyar-health-clubs' ) . '</th><td><bdi class="mhc-code" dir="ltr">' . esc_html( $track !== '' ? $track : '—' ) . '</bdi></td></tr>';
			echo '</tbody></table>';
			$rx_print = MHC_Print::rx_url( $course_id );
			echo '<p style="margin-top:10px"><a class="button button-primary" href="' . esc_url( $rx_print ) . '" target="_blank" rel="noopener">' . esc_html__( 'مشاهده / چاپ نسخه', 'medyar-health-clubs' ) . '</a></p>';
		} else {
			echo '<p class="mhc-muted">' . esc_html__( 'نسخه‌ای ثبت نشده است.', 'medyar-health-clubs' ) . '</p>';
		}
		echo '</div>';

		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'تایم‌لاین وضعیت و audit', 'medyar-health-clubs' ) . '</h2>';
		if ( ! $events ) {
			echo '<p class="mhc-muted">' . esc_html__( 'رویدادی ثبت نشده است.', 'medyar-health-clubs' ) . '</p>';
		} else {
			echo '<ul class="mhc-admin-timeline" style="list-style:none;margin:0;padding:0;border-right:2px solid #dcdcde">';
			foreach ( $events as $ev ) {
				echo '<li style="position:relative;padding:10px 16px 10px 0;margin:0">';
				echo '<span style="position:absolute;right:-6px;top:14px;width:10px;height:10px;border-radius:50%;background:#2271b1"></span>';
				echo '<div><strong>' . esc_html( self::audit_label( $ev ) ) . '</strong></div>';
				echo '<div class="mhc-muted" style="font-size:12px">' . esc_html( MHC_Admin_UI::jdate( (string) ( $ev['created_at'] ?? '' ), true ) ) . '</div>';
				$detail = self::audit_detail( $ev );
				if ( '' !== $detail ) {
					echo '<div style="margin-top:4px;font-size:13px">' . esc_html( $detail ) . '</div>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
		echo '</div>';

		echo '<div>';
		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'تغییر پزشک', 'medyar-health-clubs' ) . '</h2>';
		if ( in_array( $status, $reassign_allowed, true ) ) {
			$ranked = MHC_Assignment::rank_doctors( $pat );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mhc_change_doctor' );
			echo '<input type="hidden" name="action" value="mhc_change_doctor" />';
			echo '<input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
			echo '<p><select name="doctor_id" class="widefat" required>';
			echo '<option value="">' . esc_html__( 'انتخاب پزشک…', 'medyar-health-clubs' ) . '</option>';
			foreach ( $ranked as $d ) {
				$dn = trim( (string) ( $d['first_name'] ?? '' ) . ' ' . (string) ( $d['last_name'] ?? '' ) );
				$spec = MHC_Admin_UI::specialty_text( $d['specialty'] ?? '' );
				$label = $dn . ( '' !== $spec ? ' — ' . $spec : '' ) . ' (فعال: ' . MHC_Courses_Table::fa_count( (int) ( $d['active_courses'] ?? 0 ) ) . ')';
				printf(
					'<option value="%d"%s>%s</option>',
					(int) $d['id'],
					selected( $did, (int) $d['id'], false ),
					esc_html( $label )
				);
			}
			echo '</select></p>';
			submit_button( __( 'ذخیرهٔ پزشک', 'medyar-health-clubs' ), 'primary', '', false );
			echo '</form>';
		} else {
			echo '<p><button type="button" class="button" disabled>' . esc_html__( 'تغییر پزشک', 'medyar-health-clubs' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'بعد از شروع پایش پزشک قابل تغییر نیست.', 'medyar-health-clubs' ) . '</p>';
		}
		echo '</div>';

		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'پرستار هماهنگ‌کننده', 'medyar-health-clubs' ) . '</h2>';
		$nid = (int) ( $row['nurse_user_id'] ?? 0 );
		if ( $nid > 0 ) {
			$nu = get_userdata( $nid );
			echo '<p>' . esc_html( $nu ? $nu->display_name : ( '#' . $nid ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-bottom:10px">';
			wp_nonce_field( 'mhc_set_nurse' );
			echo '<input type="hidden" name="action" value="mhc_set_nurse" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
			echo '<input type="hidden" name="mhc_clear_nurse" value="1" />';
			echo '<button class="button">' . esc_html__( 'حذف پرستار', 'medyar-health-clubs' ) . '</button></form>';
		}
		$nurses = MHC_Course_Close::search_nurses( '', 30 );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mhc_set_nurse' );
		echo '<input type="hidden" name="action" value="mhc_set_nurse" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
		echo '<select name="nurse_user_id" class="widefat"><option value="0">' . esc_html__( 'انتخاب پرستار…', 'medyar-health-clubs' ) . '</option>';
		foreach ( $nurses as $n ) {
			echo '<option value="' . esc_attr( (string) $n['id'] ) . '"' . selected( $nid, (int) $n['id'], false ) . '>' . esc_html( $n['name'] ) . '</option>';
		}
		echo '</select><p>';
		submit_button( __( 'ذخیره پرستار', 'medyar-health-clubs' ), 'secondary', '', false );
		echo '</p></form></div>';

		if ( 'awaiting_result' === $status ) {
			echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'نتیجهٔ دوره', 'medyar-health-clubs' ) . '</h2>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mhc_close_course' );
			echo '<input type="hidden" name="action" value="mhc_close_course" />';
			echo '<input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
			echo '<p><label>' . esc_html__( 'نتیجه', 'medyar-health-clubs' ) . '<br><select name="result" class="widefat" required>';
			echo '<option value="">' . esc_html__( 'انتخاب کنید', 'medyar-health-clubs' ) . '</option>';
			foreach ( MHC_Course_Close::RESULTS as $k => $lab ) {
				echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $lab ) . '</option>';
			}
			echo '</select></label></p>';
			echo '<p><label>' . esc_html__( 'توضیح (اختیاری)', 'medyar-health-clubs' ) . '<br><textarea name="result_note" rows="3" class="widefat"></textarea></label></p>';
			echo '<p><button type="submit" class="button button-primary" onclick="return confirm(\'' . esc_js( __( 'دوره بسته شود و پیامک امتیاز برود؟', 'medyar-health-clubs' ) ) . '\')">' . esc_html__( 'ثبت نتیجه و بستن دوره', 'medyar-health-clubs' ) . '</button></p>';
			echo '</form></div>';
		} elseif ( 'closed' === $status ) {
			echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'نتیجهٔ ثبت‌شده', 'medyar-health-clubs' ) . '</h2>';
			$rk = (string) ( $row['result'] ?? '' );
			if ( '' === $rk ) {
				echo '<p class="mhc-muted">' . esc_html__( 'ثبت نشده', 'medyar-health-clubs' ) . '</p>';
			} else {
				echo '<p><strong>' . esc_html( MHC_Admin_UI::label( 'result', $rk ) ) . '</strong></p>';
			}
			if ( ! empty( $row['result_note'] ) ) {
				echo '<p>' . esc_html( (string) $row['result_note'] ) . '</p>';
			}
			if ( $earn ) {
				echo '<p>' . esc_html__( 'سهم پزشک', 'medyar-health-clubs' ) . ': ' . esc_html( MHC_Courses_Table::money( (int) ( $earn['amount'] ?? 0 ) ) );
				echo ' — ' . esc_html( MHC_Admin_UI::label( 'earning_status', (string) ( $earn['status'] ?? '' ) ) ) . '</p>';
				if ( 'pending' === (string) ( $earn['status'] ?? '' ) ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					wp_nonce_field( 'mhc_retry_earning' );
					echo '<input type="hidden" name="action" value="mhc_retry_earning" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
					echo '<button class="button">' . esc_html__( 'تلاش دوباره برای واریز', 'medyar-health-clubs' ) . '</button></form>';
				}
			}
			echo '</div>';
		}

		$pat_place = is_array( $pat )
			? MHC_Admin_UI::place_text( (string) ( $pat['province'] ?? '' ), $pat['city_id'] ?? 0 )
			: '';
		self::person_card(
			__( 'بیمار', 'medyar-health-clubs' ),
			self::display_name( $pat, $user, $uid ),
			MHC_Sms::user_phone( $uid ),
			$pat_place
		);
		if ( $doc ) {
			$dname = trim( (string) ( $doc['first_name'] ?? '' ) . ' ' . (string) ( $doc['last_name'] ?? '' ) );
			$city  = MHC_Admin_UI::place_text( (string) ( $doc['province'] ?? '' ), $doc['city_id'] ?? 0 );
			$spec  = MHC_Admin_UI::specialty_text( $doc['specialty'] ?? '' );
			$sub   = trim( $spec . ( '' !== $city ? ( '' !== $spec ? ' · ' : '' ) . $city : '' ) );
			self::person_card(
				__( 'پزشک', 'medyar-health-clubs' ),
				$dname,
				MHC_Sms::user_phone( (int) ( $doc['user_id'] ?? 0 ) ),
				$sub
			);
		}

		echo '</div></div></div>';
	}

	private static function detail_notices(): void {
		if ( ! empty( $_GET['mhc_closed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>' . esc_html__( 'دوره بسته شد.', 'medyar-health-clubs' ) . '</p></div>';
		}
		if ( ! empty( $_GET['mhc_earn_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>' . esc_html__( 'واریز سهم پزشک انجام شد.', 'medyar-health-clubs' ) . '</p></div>';
		}
		if ( ! empty( $_GET['mhc_doc_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>' . esc_html__( 'پزشک دوره به‌روز شد.', 'medyar-health-clubs' ) . '</p></div>';
		}
		if ( ! empty( $_GET['mhc_nurse'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>' . esc_html__( 'پرستار ذخیره شد.', 'medyar-health-clubs' ) . '</p></div>';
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
	}

	private static function detail_row( string $label, string $value ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}

	private static function person_card( string $title, string $name, string $phone, string $sub = '' ): void {
		echo '<div class="mhc-admin-card"><h2>' . esc_html( $title ) . '</h2>';
		echo '<p><strong>' . esc_html( $name ) . '</strong></p>';
		if ( '' !== $sub ) {
			echo '<p class="mhc-muted" style="margin-top:4px">' . esc_html( $sub ) . '</p>';
		}
		if ( '' !== $phone ) {
			$tel = preg_replace( '/\D+/', '', $phone );
			echo '<p><a href="tel:' . esc_attr( $tel ) . '">' . esc_html( MHC_Courses_Table::fa_digits( $phone ) ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * @param array<string,mixed>|null $pat   Patient row.
	 * @param \WP_User|bool|null       $user  WP user.
	 */
	private static function display_name( $pat, $user, int $uid ): string {
		if ( is_array( $pat ) ) {
			$n = trim( (string) ( $pat['first_name'] ?? '' ) . ' ' . (string) ( $pat['last_name'] ?? '' ) );
			if ( '' !== $n ) {
				return $n;
			}
		}
		return $user ? (string) $user->display_name : ( '#' . $uid );
	}

	private static function source_label( string $source ): string {
		if ( 'link' === $source ) {
			return 'ثبت‌نام با لینک پزشک';
		}
		if ( 'manual' === $source ) {
			return 'ثبت دستی';
		}
		return 'ثبت خودکار';
	}

	/**
	 * @param array<string,mixed> $arm Summary arm.
	 */
	private static function bp_pair( array $arm ): string {
		if ( null === ( $arm['sys'] ?? null ) ) {
			return '—';
		}
		return MHC_Courses_Table::fa_count( (int) $arm['sys'] ) . '/' . MHC_Courses_Table::fa_count( (int) $arm['dia'] );
	}

	/**
	 * @param array<int,array<string,mixed>> $slots All slots.
	 * @return array<string,string>
	 */
	private static function rounds_available( array $slots ): array {
		$seen = array();
		foreach ( $slots as $s ) {
			if ( is_array( $s ) ) {
				$seen[ (string) ( $s['round'] ?? '1' ) ] = true;
			}
		}
		$out = array();
		if ( ! empty( $seen['1'] ) ) {
			$out['1'] = __( 'پایش اولیه', 'medyar-health-clubs' );
		}
		if ( ! empty( $seen['2'] ) ) {
			$out['2'] = __( 'بعد از دارو', 'medyar-health-clubs' );
		}
		foreach ( array_keys( $seen ) as $rk ) {
			if ( preg_match( '/^r\d+$/', (string) $rk ) ) {
				$out[ (string) $rk ] = __( 'تکرار', 'medyar-health-clubs' );
			}
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $slots All slots.
	 */
	private static function default_report_round( array $row, array $slots ): string {
		$status = (string) ( $row['status'] ?? '' );
		$rounds = array();
		foreach ( $slots as $s ) {
			if ( is_array( $s ) && isset( $s['round'] ) ) {
				$rounds[ (string) $s['round'] ] = true;
			}
		}
		if ( 'review_after' === $status && isset( $rounds['2'] ) ) {
			return '2';
		}
		$repeat = array();
		foreach ( array_keys( $rounds ) as $r ) {
			if ( preg_match( '/^r\d+$/', $r ) ) {
				$repeat[] = $r;
			}
		}
		if ( 'review' === $status && $repeat ) {
			sort( $repeat );
			return $repeat[ count( $repeat ) - 1 ];
		}
		if ( isset( $rounds['2'] ) ) {
			return '2';
		}
		return isset( $rounds['1'] ) ? '1' : ( $rounds ? (string) array_key_first( $rounds ) : '1' );
	}

	/**
	 * @param array<string,mixed> $sl Slot row.
	 */
	private static function slot_bp_text( array $sl ): string {
		if ( 'recorded' !== (string) ( $sl['status'] ?? '' ) ) {
			return '—';
		}
		$sys = (int) ( $sl['r_sys'] ?? $sl['sys_r'] ?? $sl['sys'] ?? 0 );
		$dia = (int) ( $sl['r_dia'] ?? $sl['dia_r'] ?? $sl['dia'] ?? 0 );
		$hr  = (int) ( $sl['pulse'] ?? $sl['hr'] ?? 0 );
		if ( $sys < 1 && $dia < 1 ) {
			return '—';
		}
		$bp = MHC_Courses_Table::fa_count( $sys ) . '/' . MHC_Courses_Table::fa_count( $dia );
		if ( $hr > 0 ) {
			$bp .= ' · ' . MHC_Courses_Table::fa_count( $hr );
		}
		return $bp;
	}

	private static function slot_status_html( string $st ): string {
		$map = array(
			'recorded' => __( 'ثبت شد', 'medyar-health-clubs' ),
			'missed'   => __( 'از دست رفت', 'medyar-health-clubs' ),
			'open'     => __( 'باز', 'medyar-health-clubs' ),
			'pending'  => __( 'در انتظار', 'medyar-health-clubs' ),
			'scheduled'=> __( 'زمان‌بندی‌شده', 'medyar-health-clubs' ),
		);
		$label = $map[ $st ] ?? ( $st !== '' ? $st : '—' );
		if ( 'recorded' === $st ) {
			return '<span class="mhc-pill mhc-pill--ok">' . esc_html( $label ) . '</span>';
		}
		if ( 'missed' === $st ) {
			return '<span class="mhc-pill mhc-pill--miss">' . esc_html( $label ) . '</span>';
		}
		return esc_html( $label );
	}

	/**
	 * @param array<string,mixed> $rx Prescription row.
	 */
	private static function rx_number_latin( array $rx ): string {
		$n = (string) ( $rx['number'] ?? '' );
		if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_latin_digits' ) ) ) {
			$n = MNS_Format::to_latin_digits( $n );
		}
		return $n !== '' ? $n : '—';
	}

	/** Doctor display name for audit/timeline. */
	private static function doctor_label( int $doctor_id ): string {
		if ( $doctor_id < 1 ) {
			return __( 'بدون پزشک', 'medyar-health-clubs' );
		}
		$doc = self::doctor( $doctor_id );
		if ( ! $doc ) {
			return sprintf(
				/* translators: %d doctor id */
				__( 'پزشک حذف‌شده (#%d)', 'medyar-health-clubs' ),
				$doctor_id
			);
		}
		$name = trim( (string) ( $doc['first_name'] ?? '' ) . ' ' . (string) ( $doc['last_name'] ?? '' ) );
		return $name !== '' ? $name : ( '#' . $doctor_id );
	}

	/**
	 * @param array<string,mixed> $ev Audit row.
	 */
	private static function audit_label( array $ev ): string {
		$action = (string) ( $ev['action'] ?? '' );
		$after  = json_decode( (string) ( $ev['after_json'] ?? '' ), true );
		$before = json_decode( (string) ( $ev['before_json'] ?? '' ), true );
		if ( 'course_transition' === $action && is_array( $after ) && isset( $after['status'] ) ) {
			$from = is_array( $before ) && isset( $before['status'] ) ? MHC_Admin_UI::label( 'course_status', (string) $before['status'] ) : '—';
			$to   = MHC_Admin_UI::label( 'course_status', (string) $after['status'] );
			return sprintf(
				/* translators: %1$s old status, %2$s new status */
				__( 'تغییر وضعیت: %1$s ← %2$s', 'medyar-health-clubs' ),
				$from,
				$to
			);
		}
		if ( 'slot_recorded' === $action ) {
			$sid = (int) ( $ev['object_id'] ?? 0 );
			$ord = $sid > 0 ? self::slot_ordinal_label( $sid ) : '';
			return $ord !== '' ? $ord : __( 'نوبت ثبت شد', 'medyar-health-clubs' );
		}
		$map = array(
			'course_assigned'        => __( 'تخصیص پزشک', 'medyar-health-clubs' ),
			'course_doctor_changed'  => __( 'تغییر پزشک', 'medyar-health-clubs' ),
			'intake_submitted'       => __( 'ثبت پرونده', 'medyar-health-clubs' ),
			'rating_submitted'       => __( 'امتیاز ثبت شد', 'medyar-health-clubs' ),
			'course_closed'          => __( 'بستن دوره', 'medyar-health-clubs' ),
			'schedule_started'       => __( 'شروع پایش', 'medyar-health-clubs' ),
			'followup_started'       => __( 'شروع پایش بعد از دارو', 'medyar-health-clubs' ),
			'rx_created'             => __( 'نسخه صادر شد', 'medyar-health-clubs' ),
			'earning_paid'           => __( 'سهم پزشک واریز شد', 'medyar-health-clubs' ),
			'nurse_assigned'         => __( 'پرستار هماهنگ‌کننده', 'medyar-health-clubs' ),
			'slot_missed'            => __( 'نوبت از دست رفت', 'medyar-health-clubs' ),
			'patient_course_opened'  => __( 'دوره توسط بیمار باز شد', 'medyar-health-clubs' ),
		);
		return $map[ $action ] ?? __( 'رویداد سیستم', 'medyar-health-clubs' );
	}

	/**
	 * Prefetch slot rows + actor display names for timeline rendering (avoid N+1).
	 *
	 * @param array<int,array<string,mixed>> $slots Slots.
	 * @param array<int,array<string,mixed>> $events Audit rows.
	 */
	private static function warm_detail_caches( array $slots, array $events ): void {
		self::$slot_cache = array();
		foreach ( $slots as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$sid = (int) ( $s['id'] ?? 0 );
			if ( $sid > 0 ) {
				self::$slot_cache[ $sid ] = $s;
			}
		}
		$actor_ids = array();
		foreach ( $events as $ev ) {
			if ( ! is_array( $ev ) ) {
				continue;
			}
			$actor = (int) ( $ev['actor_id'] ?? 0 );
			if ( $actor < 1 ) {
				$after = json_decode( (string) ( $ev['after_json'] ?? '' ), true );
				if ( is_array( $after ) ) {
					$actor = (int) ( $after['actor'] ?? $after['user_id'] ?? 0 );
				}
			}
			if ( $actor > 0 ) {
				$actor_ids[ $actor ] = $actor;
			}
		}
		self::$actor_names = array();
		if ( $actor_ids ) {
			$users = get_users(
				array(
					'include' => array_values( $actor_ids ),
					'fields'  => array( 'ID', 'display_name' ),
					'number'  => count( $actor_ids ),
				)
			);
			foreach ( $users as $u ) {
				self::$actor_names[ (int) $u->ID ] = (string) $u->display_name;
			}
		}
	}

	private static function slot_ordinal_label( int $slot_id ): string {
		$slot = self::$slot_cache[ $slot_id ] ?? null;
		if ( ! is_array( $slot ) && class_exists( 'MHC_Slots' ) ) {
			$slot = MHC_Slots::get( $slot_id );
			if ( is_array( $slot ) ) {
				self::$slot_cache[ $slot_id ] = $slot;
			}
		}
		if ( ! is_array( $slot ) ) {
			return '';
		}
		$day = (int) ( $slot['day'] ?? 0 );
		$hm  = '';
		$due = (string) ( $slot['due_at'] ?? '' );
		if ( $due && class_exists( 'MHC_Slots' ) && is_callable( array( 'MHC_Slots', 'utc_to_tehran' ) ) ) {
			$dt = MHC_Slots::utc_to_tehran( $due );
			if ( $dt ) {
				$hm = $dt->format( 'G:i' );
			}
		}
		if ( $day > 0 && $hm !== '' ) {
			return sprintf(
				/* translators: %1$s day number, %2$s time */
				__( 'نوبت روز %1$s ساعت %2$s ثبت شد', 'medyar-health-clubs' ),
				MHC_Courses_Table::fa_count( $day ),
				MHC_Courses_Table::fa_digits( $hm )
			);
		}
		if ( $day > 0 ) {
			return sprintf(
				/* translators: %s day number */
				__( 'نوبت روز %s ثبت شد', 'medyar-health-clubs' ),
				MHC_Courses_Table::fa_count( $day )
			);
		}
		return __( 'نوبت ثبت شد', 'medyar-health-clubs' );
	}

	/**
	 * @param array<string,mixed> $ev Audit row.
	 */
	private static function audit_detail( array $ev ): string {
		$action = (string) ( $ev['action'] ?? '' );
		$before = json_decode( (string) ( $ev['before_json'] ?? '' ), true );
		$after  = json_decode( (string) ( $ev['after_json'] ?? '' ), true );
		$parts  = array();
		if ( in_array( $action, array( 'course_assigned', 'course_doctor_changed' ), true ) ) {
			$prev = is_array( $before ) ? (int) ( $before['doctor_id'] ?? 0 ) : 0;
			$next = is_array( $after ) ? (int) ( $after['doctor_id'] ?? 0 ) : 0;
			$parts[] = self::doctor_label( $prev ) . ' ⇒ ' . self::doctor_label( $next );
		}
		if ( 'rx_created' === $action && is_array( $after ) && ! empty( $after['number'] ) ) {
			$num = (string) $after['number'];
			if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_latin_digits' ) ) ) {
				$num = MNS_Format::to_latin_digits( $num );
			}
			$parts[] = $num;
		}
		if ( 'earning_paid' === $action && is_array( $after ) && isset( $after['amount'] ) ) {
			$parts[] = MHC_Courses_Table::money( (int) $after['amount'] );
		}
		$actor = (int) ( $ev['actor_id'] ?? 0 );
		if ( $actor < 1 && is_array( $after ) ) {
			$actor = (int) ( $after['actor'] ?? $after['user_id'] ?? 0 );
		}
		if ( $actor > 0 ) {
			if ( isset( self::$actor_names[ $actor ] ) ) {
				$parts[] = self::$actor_names[ $actor ];
			} else {
				$u = get_userdata( $actor );
				$parts[] = $u ? $u->display_name : ( '#' . $actor );
			}
		}
		return implode( ' · ', array_filter( $parts ) );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function course( int $id ): ?array {
		global $wpdb;
		$t   = MHC_DB::table( 'courses' );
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
		$t   = MHC_DB::table( 'doctors' );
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
		$t    = MHC_DB::table( 'audit' );
		$like = '%"course_id":' . (int) $course_id . '%';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action, object_type, object_id, actor_id, before_json, after_json, created_at
				FROM {$t}
				WHERE (object_type = %s AND object_id = %d)
				   OR (object_type IN ('slot','prescription','earning') AND after_json LIKE %s)
				ORDER BY id ASC LIMIT 300", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'course',
				$course_id,
				$like
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}
}