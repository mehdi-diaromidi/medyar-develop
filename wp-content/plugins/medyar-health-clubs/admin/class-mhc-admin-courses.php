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
			wp_die( esc_html__( 'شما اجازه‌ی این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}

		$table = new MHC_Courses_Table();
		$table->prepare_items();

		MHC_Admin_Doctors::header( 'دوره‌ها', array( array( 'label' => 'خروجی CSV', 'url' => $table->csv_url() ), array( 'label' => 'صف تخصیص', 'url' => admin_url( 'admin.php?page=' . MHC_Admin_Assign::SLUG ) ) ) );
		echo '<p class="mns-lead">جست‌وجو با نام، موبایل یا کد ملی بیمار. فیلترها روی خروجی CSV هم اعمال می‌شوند.</p>';

		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		$table->views();
		$table->phase_steps();
		$table->search_box( __( 'جست‌وجوی دوره', 'medyar-health-clubs' ), 'mhc-course-search' );
		$table->display();
		echo '</form>';
		MHC_Admin_Doctors::footer();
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
			wp_die( esc_html__( 'شما اجازه‌ی این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$row      = self::course( $course_id );
		$list_url = admin_url( 'admin.php?page=' . self::SLUG );
		if ( ! $row ) {
			MHC_Admin_Doctors::header( 'جزئیات دوره', array( array( 'label' => 'همه‌ی دوره‌ها', 'url' => $list_url ) ) );
			echo MHC_Admin_UI::empty_state( __( 'دوره یافت نشد.', 'medyar-health-clubs' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			MHC_Admin_Doctors::footer();
			return;
		}

		$uid     = (int) ( $row['patient_user_id'] ?? 0 );
		$user    = get_userdata( $uid );
		$pat     = MHC_Patients::for_course( $row ) ?: array();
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
		$post_url    = admin_url( 'admin-post.php' );
		$pat_name    = self::display_name( $pat, $user, $uid );
		$pat_phone   = MHC_Sms::user_phone( $uid );
		$fa          = array( 'MHC_Courses_Table', 'fa_count' );
		$print_url   = $round_slots ? add_query_arg( 'round', $round, MHC_Print::report_url( $course_id ) ) : '';

		/* Whole-course numbers for the stat cards. */
		$tot = 0;
		$rec = 0;
		$mis = 0;
		$sys = 0;
		$dia = 0;
		$bpn = 0;
		foreach ( $slots as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			++$tot;
			$sst = (string) ( $s['status'] ?? '' );
			if ( 'missed' === $sst ) {
				++$mis;
			}
			if ( 'recorded' !== $sst ) {
				continue;
			}
			++$rec;
			$arms = 0;
			$ss   = 0;
			$dd   = 0;
			foreach ( array( 'r', 'l' ) as $arm ) {
				if ( (int) ( $s[ $arm . '_sys' ] ?? 0 ) > 0 ) {
					$ss += (int) $s[ $arm . '_sys' ];
					$dd += (int) ( $s[ $arm . '_dia' ] ?? 0 );
					++$arms;
				}
			}
			if ( $arms > 0 ) {
				$sys += $ss / $arms;
				$dia += $dd / $arms;
				++$bpn;
			}
		}

		$actions = array( array( 'label' => 'همه‌ی دوره‌ها', 'url' => $list_url ) );
		if ( '' !== $print_url ) {
			$actions[] = array( 'label' => 'چاپ گزارش و نمودار', 'url' => $print_url );
		}
		MHC_Admin_Doctors::header( 'دوره‌ی ' . MHC_Courses_Table::fa_digits( (string) (int) ( $row['number'] ?? 0 ) ) . ' — ' . $pat_name, $actions );
		self::detail_notices();
		echo MHC_Admin_UI::hint( 'تغییر پزشک فقط قبل از شروع پایش امکان‌پذیر است. نمودار کامل از لینک چاپ گزارش در دسترس است.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '<div class="mns-n360 mhc-d360">';

		/* Identity bar */
		echo '<div class="mns-n360-id"><div class="mns-n360-id__who">';
		echo '<span class="mhc-d360-avatar dashicons dashicons-heart" aria-hidden="true"></span>';
		echo '<dl class="mns-n360-id__facts">';
		echo '<div><dt>وضعیت</dt><dd>' . MHC_Courses_Table::status_badge( $status ) . '</dd></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div><dt>بیمار</dt><dd>' . esc_html( $pat_name );
		if ( '' !== $pat_phone ) {
			echo ' · <a dir="ltr" href="tel:' . esc_attr( (string) preg_replace( '/\D+/', '', $pat_phone ) ) . '">' . esc_html( MHC_Courses_Table::fa_digits( $pat_phone ) ) . '</a>';
		}
		echo '</dd></div>';
		echo '<div><dt>پزشک</dt><dd>';
		if ( $doc ) {
			$dname = trim( (string) ( $doc['first_name'] ?? '' ) . ' ' . (string) ( $doc['last_name'] ?? '' ) );
			echo '<a href="' . esc_url( MHC_Admin_Doctors::detail_url( $did ) ) . '">' . esc_html( $dname ) . '</a>';
		} elseif ( 'awaiting_doctor' === $status ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . MHC_Admin_Assign::SLUG . '&cid=' . $course_id ) ) . '">تخصیص پزشک</a>';
		} else {
			echo '<span class="mns-muted">—</span>';
		}
		echo '</dd></div>';
		echo '<div><dt>ثبت دوره</dt><dd>' . esc_html( MHC_Admin_UI::jdate( (string) ( $row['created_at'] ?? '' ), true ) ) . '</dd></div>';
		echo '</dl></div></div>';

		/* Stat cards */
		if ( class_exists( 'MNS_Admin_Ui' ) && is_callable( array( 'MNS_Admin_Ui', 'stats' ) ) ) {
			$cards = array(
				array(
					'label' => 'میانگین فشار',
					'value' => $bpn > 0 ? MHC_Courses_Table::fa_digits( (int) round( $sys / $bpn ) . '/' . (int) round( $dia / $bpn ) ) : '—',
					'unit'  => $bpn > 0 ? 'mmHg' : '',
					'meta'  => $bpn > 0 ? 'از ' . call_user_func( $fa, $bpn ) . ' ثبت' : 'هنوز ثبتی نیست',
				),
				array(
					'label' => 'نوبت ثبت‌شده',
					'value' => call_user_func( $fa, $rec ),
					'unit'  => 'از ' . call_user_func( $fa, $tot ),
				),
				array(
					'label' => 'نوبت جاافتاده',
					'value' => call_user_func( $fa, $mis ),
					'tone'  => $mis > 0 ? 'danger' : '',
				),
				array(
					'label' => 'پرداخت‌شده',
					'value' => MHC_Courses_Table::fa_digits( number_format_i18n( (int) ( $row['paid_amount'] ?? 0 ) ) ),
					'unit'  => 'تومان',
					'meta'  => ! empty( $row['paid_at'] ) ? MHC_Admin_UI::jdate( (string) $row['paid_at'], false ) : 'پرداخت نشده',
				),
			);
			MNS_Admin_Ui::stats( $cards );
		}

		echo '<div class="mns-two"><div class="mns-two__main">';

		/* Summary */
		self::box_open( 'خلاصه‌ی دوره' );
		echo '<table class="mns-details" role="presentation"><tbody>';
		self::detail_row( 'شناسه', '#' . MHC_Courses_Table::fa_digits( (string) $course_id ) );
		self::detail_row( 'شماره‌ی دوره', MHC_Courses_Table::fa_digits( (string) (int) ( $row['number'] ?? 0 ) ) );
		self::detail_row( 'منبع', self::source_label( (string) ( $row['source'] ?? '' ) ) );
		self::detail_row( 'مبلغ دوره', MHC_Courses_Table::money( (int) ( $row['price'] ?? 0 ) ) );
		self::detail_row( 'پرداخت‌شده', MHC_Courses_Table::money( (int) ( $row['paid_amount'] ?? 0 ) ) );
		if ( ! empty( $row['paid_at'] ) ) {
			self::detail_row( 'زمان پرداخت', MHC_Admin_UI::jdate( (string) $row['paid_at'], true ) );
		}
		self::detail_row( 'ثبت', MHC_Admin_UI::jdate( (string) ( $row['created_at'] ?? '' ), true ) );
		self::detail_row( 'به‌روزرسانی', MHC_Admin_UI::jdate( (string) ( $row['updated_at'] ?? '' ), true ) );
		echo '</tbody></table>';
		self::box_close();

		/* Monitoring slots */
		self::box_open( 'نوبت‌های پایش', '' !== $print_url ? array( 'چاپ گزارش و نمودار', $print_url ) : null );
		if ( count( $rounds_avail ) > 1 ) {
			echo '<p class="mhc-round-switch">';
			foreach ( $rounds_avail as $rk => $lab ) {
				$cls = ( (string) $rk === (string) $round ) ? 'button button-primary' : 'button';
				printf( '<a class="%s" href="%s">%s</a>', esc_attr( $cls ), esc_url( add_query_arg( 'mhc_round', $rk, $detail_base ) ), esc_html( $lab ) );
			}
			echo '</p>';
		}
		if ( $round_slots ) {
			$chart = MHC_Slots::chart_payload( $round_slots );
			if ( $report ) {
				$round_lab = $rounds_avail[ $round ] ?? ( 'گردش ' . $round );
				echo '<p class="mhc-round-meta"><strong>' . esc_html( $round_lab ) . '</strong>';
				echo ' · ثبت‌شده: <strong>' . esc_html( call_user_func( $fa, (int) ( $report['recorded_n'] ?? 0 ) ) ) . '</strong>';
				echo ' · جاافتاده: <strong>' . esc_html( call_user_func( $fa, (int) ( $report['missed_n'] ?? 0 ) ) ) . '</strong>';
				if ( (int) ( $report['high_n'] ?? 0 ) > 0 ) {
					echo ' · ' . MHC_Admin_Doctors::chip( 'فشار بالا: ' . call_user_func( $fa, (int) $report['high_n'] ), 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</p>';
			}
			echo '<div class="mhc-admin-chart" data-mhc-chart="' . esc_attr( wp_json_encode( $chart, JSON_UNESCAPED_UNICODE ) ?: '{}' ) . '">';
			echo '<div data-mhc-chart-bp></div><div data-mhc-chart-hr class="mhc-chart-hr"></div>';
			echo '</div>';
			echo '<table class="widefat striped mhc-slots-table"><thead><tr><th>نوبت</th><th>زمان</th><th>وضعیت</th><th>فشار / ضربان</th></tr></thead><tbody>';
			foreach ( $round_slots as $i => $sl ) {
				if ( ! is_array( $sl ) ) {
					continue;
				}
				echo '<tr><td>' . esc_html( call_user_func( $fa, $i + 1 ) ) . '</td>';
				echo '<td>' . esc_html( MHC_Admin_UI::jdate( (string) ( $sl['due_at'] ?? $sl['opens_at'] ?? '' ), true ) ) . '</td>';
				echo '<td>' . self::slot_status_html( (string) ( $sl['status'] ?? '' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td dir="ltr"><bdi>' . esc_html( self::slot_bp_text( $sl ) ) . '</bdi></td></tr>';
			}
			echo '</tbody></table>';
			echo '<script>document.addEventListener("DOMContentLoaded",function(){var r=document.querySelector(".mhc-admin-chart");if(!r||!window.MhcChart)return;var d={};try{d=JSON.parse(r.getAttribute("data-mhc-chart")||"{}")||{};}catch(e){d={};}window.MhcChart.bp(r.querySelector("[data-mhc-chart-bp]"),d);window.MhcChart.hr(r.querySelector("[data-mhc-chart-hr]"),d);});</script>';
		} else {
			echo '<p class="mns-empty">نوبتی ثبت نشده است.</p>';
		}
		self::box_close();

		/* Intake */
		self::box_open( 'پرونده‌ی اولیه' );
		if ( $intake ) {
			$patient_uid = $uid;
			$partial     = MHC_PLUGIN_DIR . 'public/views/doctor/partial-intake-summary.php';
			if ( is_readable( $partial ) ) {
				include $partial;
			} else {
				echo '<p>پرونده ثبت شده است.</p>';
			}
		} else {
			echo '<p class="mns-empty">پرونده هنوز تکمیل نشده است.</p>';
		}
		self::box_close();

		/* Prescription */
		self::box_open( 'نسخه', $rx ? array( 'مشاهده / چاپ نسخه', MHC_Print::rx_url( $course_id ) ) : null );
		if ( $rx ) {
			$drugs = is_array( $rx['items'] ?? null ) ? $rx['items'] : array();
			$track = (string) ( $rx['tracking_code'] ?? '' );
			if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_latin_digits' ) ) ) {
				$track = MNS_Format::to_latin_digits( $track );
			}
			echo '<table class="mns-details" role="presentation"><tbody>';
			echo '<tr><th>شماره</th><td><bdi class="mhc-code" dir="ltr">' . esc_html( self::rx_number_latin( $rx ) ) . '</bdi></td></tr>';
			echo '<tr><th>تاریخ</th><td>' . esc_html( MHC_Admin_UI::jdate( (string) ( $rx['created_at'] ?? '' ), true ) ) . '</td></tr>';
			echo '<tr><th>تعداد دارو</th><td>' . esc_html( call_user_func( $fa, count( $drugs ) ) ) . '</td></tr>';
			echo '<tr><th>کد پیگیری</th><td><bdi class="mhc-code" dir="ltr">' . esc_html( '' !== $track ? $track : '—' ) . '</bdi></td></tr>';
			echo '</tbody></table>';
		} else {
			echo '<p class="mns-empty">نسخه‌ای ثبت نشده است.</p>';
		}
		self::box_close();

		/* Timeline */
		self::box_open( 'تاریخچه‌ی دوره' );
		if ( ! $events ) {
			echo '<p class="mns-empty">رویدادی ثبت نشده است.</p>';
		} else {
			echo '<ol class="mns-timeline">';
			foreach ( $events as $ev ) {
				echo '<li><div class="mns-timeline__head"><strong>' . esc_html( self::audit_label( $ev ) ) . '</strong> <span class="mns-muted">' . esc_html( MHC_Admin_UI::jdate( (string) ( $ev['created_at'] ?? '' ), true ) ) . '</span></div>';
				$detail = self::audit_detail( $ev );
				if ( '' !== $detail ) {
					echo '<div class="mns-timeline__note">' . esc_html( $detail ) . '</div>';
				}
				echo '</li>';
			}
			echo '</ol>';
		}
		self::box_close();

		echo '</div><div class="mns-two__side">';

		/* Result first: it is the action that waits on the admin. */
		if ( 'awaiting_result' === $status ) {
			self::box_open( 'ثبت نتیجه و بستن دوره' );
			echo '<form method="post" action="' . esc_url( $post_url ) . '">';
			wp_nonce_field( 'mhc_close_course' );
			echo '<input type="hidden" name="action" value="mhc_close_course" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
			echo '<p><label class="mns-label" for="mhc_result">نتیجه</label><select name="result" id="mhc_result" class="widefat" required><option value="">انتخاب کنید</option>';
			foreach ( MHC_Course_Close::RESULTS as $k => $lab ) {
				echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $lab ) . '</option>';
			}
			echo '</select></p>';
			echo '<p><label class="mns-label" for="mhc_result_note">توضیح (اختیاری)</label><textarea name="result_note" id="mhc_result_note" rows="3" class="widefat"></textarea></p>';
			echo '<div class="mns-n360-actions"><button type="submit" class="button button-primary" data-mns-confirm="دوره بسته شود و پیامک امتیاز برود؟">ثبت نتیجه و بستن دوره</button></div>';
			echo '</form>';
			self::box_close();
		} elseif ( 'closed' === $status ) {
			self::box_open( 'نتیجه‌ی دوره' );
			$rk = (string) ( $row['result'] ?? '' );
			echo '' === $rk ? '<p class="mns-muted">ثبت نشده</p>' : '<p><strong>' . esc_html( MHC_Admin_UI::label( 'result', $rk ) ) . '</strong></p>';
			if ( ! empty( $row['result_note'] ) ) {
				echo '<p>' . esc_html( (string) $row['result_note'] ) . '</p>';
			}
			if ( $earn ) {
				$est = (string) ( $earn['status'] ?? '' );
				echo '<p>سهم پزشک: <strong>' . esc_html( MHC_Courses_Table::money( (int) ( $earn['amount'] ?? 0 ) ) ) . '</strong> ' . MHC_Admin_Doctors::chip( MHC_Admin_UI::label( 'earning_status', $est ), 'pending' === $est ? 'warn' : 'ok' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				if ( 'pending' === $est ) {
					echo '<form method="post" action="' . esc_url( $post_url ) . '">';
					wp_nonce_field( 'mhc_retry_earning' );
					echo '<input type="hidden" name="action" value="mhc_retry_earning" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
					echo '<button class="button">تلاش دوباره برای واریز</button></form>';
				}
			}
			self::box_close();
		}

		/* Patient */
		self::box_open( 'بیمار' );
		echo '<table class="mns-details" role="presentation"><tbody>';
		self::detail_row( 'نام', $pat_name );
		if ( '' !== $pat_phone ) {
			echo '<tr><th>موبایل</th><td><a dir="ltr" href="tel:' . esc_attr( (string) preg_replace( '/\D+/', '', $pat_phone ) ) . '">' . esc_html( MHC_Courses_Table::fa_digits( $pat_phone ) ) . '</a></td></tr>';
		}
		$pat_place = MHC_Admin_UI::place_text( (string) ( $pat['province'] ?? '' ), $pat['city_id'] ?? 0 );
		if ( '' !== $pat_place ) {
			self::detail_row( 'شهر', $pat_place );
		}
		echo '</tbody></table>';
		self::box_close();

		/* Doctor */
		self::box_open( 'پزشک', $doc ? array( 'پروفایل پزشک', MHC_Admin_Doctors::detail_url( $did ) ) : null );
		if ( $doc ) {
			$spec = MHC_Admin_UI::specialty_text( $doc['specialty'] ?? '' );
			$city = MHC_Admin_UI::place_text( (string) ( $doc['province'] ?? '' ), $doc['city_id'] ?? 0 );
			$dph  = MHC_Sms::user_phone( (int) ( $doc['user_id'] ?? 0 ) );
			echo '<p class="mhc-doc-line">' . MHC_Doctor_Photo::img( (int) ( $doc['user_id'] ?? 0 ), 44, 'mhc-mini-photo' ) . '<span><strong>' . esc_html( trim( (string) ( $doc['first_name'] ?? '' ) . ' ' . (string) ( $doc['last_name'] ?? '' ) ) ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$sub = trim( $spec . ( '' !== $city ? ( '' !== $spec ? ' · ' : '' ) . $city : '' ) );
			if ( '' !== $sub ) {
				echo '<br><span class="mns-muted">' . esc_html( $sub ) . '</span>';
			}
			if ( '' !== $dph ) {
				echo '<br><a dir="ltr" href="tel:' . esc_attr( (string) preg_replace( '/\D+/', '', $dph ) ) . '">' . esc_html( MHC_Courses_Table::fa_digits( $dph ) ) . '</a>';
			}
			echo '</span></p>';
		} else {
			echo '<p class="mns-muted">هنوز پزشکی تعیین نشده است.</p>';
		}
		if ( in_array( $status, $reassign_allowed, true ) ) {
			$ranked = MHC_Assignment::rank_doctors( $pat );
			echo '<form method="post" action="' . esc_url( $post_url ) . '">';
			wp_nonce_field( 'mhc_change_doctor' );
			echo '<input type="hidden" name="action" value="mhc_change_doctor" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
			// Searchable picker (MNS admin.js), the same component as the nurse picker on the MNS orders page.
			$doc_rows = array();
			$cur_name = '';
			foreach ( $ranked as $d ) {
				$dn    = trim( (string) ( $d['first_name'] ?? '' ) . ' ' . (string) ( $d['last_name'] ?? '' ) );
				$spec  = MHC_Admin_UI::specialty_text( $d['specialty'] ?? '' );
				$label = $dn . ( '' !== $spec ? ' — ' . $spec : '' ) . ' · فعال: ' . call_user_func( $fa, (int) ( $d['active_courses'] ?? 0 ) );
				$doc_rows[] = array(
					'id'   => (int) $d['id'],
					'name' => $label,
				);
				if ( (int) $d['id'] === $did ) {
					$cur_name = $label;
				}
			}
			echo '<div class="mhc-field"><label class="mns-label" for="mhc_doctor_id">' . esc_html( $doc ? 'تغییر پزشک' : 'انتخاب پزشک' ) . '</label>';
			echo '<span class="mns-nurse-picker mhc-side-picker" data-mns-nurse-picker data-nurses="' . esc_attr( (string) wp_json_encode( $doc_rows ) ) . '">';
			echo '<input type="hidden" name="doctor_id" value="' . esc_attr( (string) $did ) . '" />';
			echo '<input type="search" id="mhc_doctor_id" class="widefat" data-mns-picker-input placeholder="جست‌وجوی پزشک…" value="' . esc_attr( $cur_name ) . '" autocomplete="off" />';
			echo '<div class="mns-picker-list" data-mns-picker-list hidden></div></span></div>';
			echo '<div class="mns-n360-actions"><button type="submit" class="button button-primary">ذخیره‌ی پزشک</button></div>';
			echo '</form>';
		} elseif ( $doc ) {
			echo '<p class="description">بعد از شروع پایش پزشک قابل تغییر نیست.</p>';
		}
		self::box_close();

		/* Coordinating nurse */
		self::box_open( 'پرستار هماهنگ‌کننده' );
		$nid = (int) ( $row['nurse_user_id'] ?? 0 );
		if ( $nid > 0 ) {
			$nu = get_userdata( $nid );
			echo '<form method="post" action="' . esc_url( $post_url ) . '" class="mhc-nurse-now">';
			wp_nonce_field( 'mhc_set_nurse' );
			echo '<input type="hidden" name="action" value="mhc_set_nurse" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" /><input type="hidden" name="mhc_clear_nurse" value="1" />';
			echo '<strong>' . esc_html( $nu ? $nu->display_name : ( '#' . $nid ) ) . '</strong>';
			echo '<button class="button-link mhc-link-danger" data-mns-confirm="پرستار از این دوره برداشته شود؟">حذف</button></form>';
		} else {
			echo '<p class="mns-muted">پرستاری تعیین نشده است.</p>';
		}
		$nurses = MHC_Course_Close::search_nurses( '', 30 );
		echo '<form method="post" action="' . esc_url( $post_url ) . '">';
		wp_nonce_field( 'mhc_set_nurse' );
		echo '<input type="hidden" name="action" value="mhc_set_nurse" /><input type="hidden" name="course_id" value="' . esc_attr( (string) $course_id ) . '" />';
		$nurse_rows = array();
		$nurse_cur  = '';
		foreach ( $nurses as $n ) {
			$nurse_rows[] = array(
				'id'   => (int) $n['id'],
				'name' => (string) $n['name'],
			);
			if ( (int) $n['id'] === $nid ) {
				$nurse_cur = (string) $n['name'];
			}
		}
		echo '<div class="mhc-field"><label class="mns-label" for="mhc_nurse_id">' . esc_html( $nid > 0 ? 'تغییر پرستار' : 'انتخاب پرستار' ) . '</label>';
		echo '<span class="mns-nurse-picker mhc-side-picker" data-mns-nurse-picker data-nurses="' . esc_attr( (string) wp_json_encode( $nurse_rows ) ) . '">';
		echo '<input type="hidden" name="nurse_user_id" value="' . esc_attr( (string) $nid ) . '" />';
		echo '<input type="search" id="mhc_nurse_id" class="widefat" data-mns-picker-input placeholder="جست‌وجوی پرستار…" value="' . esc_attr( $nurse_cur ) . '" autocomplete="off" />';
		echo '<div class="mns-picker-list" data-mns-picker-list hidden></div></span></div>';
		echo '<div class="mns-n360-actions"><button type="submit" class="button">ذخیره‌ی پرستار</button></div></form>';
		self::box_close();

		echo '</div></div></div>';
		MHC_Admin_Doctors::footer();
	}

	/**
	 * @param array{0:string,1:string}|null $link Header link: label, url.
	 */
	private static function box_open( string $title, ?array $link = null ): void {
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>' . esc_html( $title ) . '</h2>';
		if ( $link ) {
			echo '<a class="mns-box__link" href="' . esc_url( $link[1] ) . '"' . ( false !== strpos( $link[1], 'admin.php' ) ? '' : ' target="_blank" rel="noopener"' ) . '>' . esc_html( $link[0] ) . '</a>';
		}
		echo '</div><div class="inside">';
	}

	private static function box_close(): void {
		echo '</div></div>';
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