<?php
/**
 * Top-level admin menu «باشگاه‌های سلامت».
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Menu {

	public const SLUG             = 'mhc-clubs';
	public const SLUG_SETTINGS    = 'mhc-settings';
	public const SLUG_DOCTOR_APPS = 'mhc-doctor-apps';
	public const SLUG_DOCTORS     = 'mhc-doctors';
	public const SLUG_ASSIGN      = 'mhc-assign';
	public const SLUG_COURSES     = 'mhc-courses';

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function register(): void {
		add_menu_page(
			'باشگاه‌های سلامت',
			'باشگاه‌های سلامت',
			MHC_Roles::CAP_MANAGE,
			self::SLUG,
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-heart',
			58
		);
		add_submenu_page( self::SLUG, 'پیشخوان', 'پیشخوان', MHC_Roles::CAP_MANAGE, self::SLUG, array( __CLASS__, 'render_dashboard' ) );
		add_submenu_page( self::SLUG, 'دوره‌ها', 'دوره‌ها', MHC_Roles::CAP_MANAGE, self::SLUG_COURSES, array( 'MHC_Admin_Courses', 'render_page' ) );
		$pending = class_exists( 'MHC_Doctor_Applications' ) ? MHC_Doctor_Applications::count_status( 'pending' ) : 0;
		$apps_label = 'درخواست‌های پزشک';
		if ( $pending > 0 ) {
			$apps_label .= ' <span class="awaiting-mod count-' . esc_attr( (string) $pending ) . '"><span class="pending-count">' . esc_html( number_format_i18n( $pending ) ) . '</span></span>';
		}
		add_submenu_page( self::SLUG, 'درخواست‌های پزشک', $apps_label, MHC_Roles::CAP_MANAGE, self::SLUG_DOCTOR_APPS, array( 'MHC_Admin_Doctors', 'render_apps' ) );
		add_submenu_page( self::SLUG, 'پزشکان', 'پزشکان', MHC_Roles::CAP_MANAGE, self::SLUG_DOCTORS, array( 'MHC_Admin_Doctors', 'render_doctors' ) );
		$awaiting = class_exists( 'MHC_Assignment' ) ? count( MHC_Assignment::awaiting_list( 200 ) ) : 0;
		$assign_label = 'صف تخصیص';
		if ( $awaiting > 0 ) {
			$assign_label .= ' <span class="awaiting-mod count-' . esc_attr( (string) $awaiting ) . '"><span class="pending-count">' . esc_html( number_format_i18n( $awaiting ) ) . '</span></span>';
		}
		add_submenu_page( self::SLUG, 'صف تخصیص', $assign_label, MHC_Roles::CAP_MANAGE, self::SLUG_ASSIGN, array( 'MHC_Admin_Assign', 'render_page' ) );
		add_submenu_page( self::SLUG, 'تنظیمات', 'تنظیمات', MHC_Roles::CAP_MANAGE, self::SLUG_SETTINGS, array( 'MHC_Admin_Settings', 'render_page' ) );
	}

	public static function assets( string $hook ): void {
		if ( false === strpos( $hook, 'mhc-' ) && false === strpos( $hook, 'mhc_clubs' ) && false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		MHC_Admin_UI::enqueue_hint_css();
		if ( class_exists( 'MNS_Assets', false ) && is_callable( array( 'MNS_Assets', 'enqueue_admin' ) ) ) {
			MNS_Assets::enqueue_admin();
		}
		$rel = 'assets/js/admin-settings.js';
		wp_enqueue_script(
			'mhc-admin-settings',
			MHC_PLUGIN_URL . $rel,
			array(),
			MHC_VERSION . '.' . (string) ( is_file( MHC_PLUGIN_DIR . $rel ) ? filemtime( MHC_PLUGIN_DIR . $rel ) : '0' ),
			true
		);
		// Course detail needs chart + club CSS (MhcChart).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'], $_GET['course'] ) && self::SLUG_COURSES === $_GET['page'] && absint( $_GET['course'] ) > 0 ) {
			MHC_Assets::enqueue_public();
		}
	}

	/**
	 * KPI counts (defaults per Q-09-1 until answered).
	 *
	 * @return array<string,int>
	 */
	public static function kpi_counts(): array {
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$active = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$t} WHERE club='bp' AND status NOT IN ('closed','expired','pending_payment')" // phpcs:ignore
		);
		$review = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$t} WHERE club='bp' AND status IN ('review','review_after')" // phpcs:ignore
		);
		$await_result = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$t} WHERE club='bp' AND status='awaiting_result'" // phpcs:ignore
		);
		$no_doc = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$t} WHERE club='bp' AND status='awaiting_doctor'" // phpcs:ignore
		);
		// Current Jalali month: club revenue (paid_amount) + doctor share (earnings excl. cancelled).
		$revenue    = 0;
		$doc_share  = 0;
		$month_from = '';
		$month_to   = '';
		$j_from     = '';
		$j_to       = '';
		$bounds     = self::jalali_month_bounds();
		if ( $bounds ) {
			$month_from = $bounds['from'];
			$month_to   = $bounds['to'];
			$j_from     = (string) ( $bounds['j_from'] ?? '' );
			$j_to       = (string) ( $bounds['j_to'] ?? '' );
			$revenue    = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(paid_amount),0) FROM {$t} WHERE club='bp' AND paid_at IS NOT NULL AND paid_at >= %s AND paid_at <= %s", // phpcs:ignore
					$month_from,
					$month_to
				)
			);
			$et = MHC_DB::table( 'earnings' );
			$doc_share = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(amount),0) FROM {$et} WHERE status <> 'cancelled' AND created_at >= %s AND created_at <= %s", // phpcs:ignore
					$month_from,
					$month_to
				)
			);
		}
		$apps = class_exists( 'MHC_Doctor_Applications' ) ? MHC_Doctor_Applications::count_status( 'pending' ) : 0;
		return array(
			'active'       => $active,
			'review'       => $review,
			'await_result' => $await_result,
			'no_doctor'    => $no_doc,
			'revenue'      => $revenue,
			'doc_share'    => $doc_share,
			'month_from'   => $month_from,
			'month_to'     => $month_to,
			'j_from'       => $j_from,
			'j_to'         => $j_to,
			'apps'         => $apps,
			'assign'       => class_exists( 'MHC_Assignment' ) ? count( MHC_Assignment::awaiting_list( 200 ) ) : 0,
		);
	}

	/**
	 * Gregorian datetime bounds for current Jalali month.
	 *
	 * @return array{from:string,to:string}|null
	 */
	public static function jalali_month_bounds(): ?array {
		if ( ! class_exists( 'MNS_Format' ) || ! is_callable( array( 'MNS_Format', 'j2g' ) ) || ! is_callable( array( 'MNS_Format', 'jdate_short' ) ) ) {
			return null;
		}
		// Respect nursing test clock (same clock as paid_at writes).
		$today = (string) MNS_Format::jdate_short( MHC_Clock::now_utc() );
		if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_latin_digits' ) ) ) {
			$today = MNS_Format::to_latin_digits( $today );
		}
		$parts = preg_split( '#[/\-.]#', $today );
		if ( 3 !== count( (array) $parts ) ) {
			return null;
		}
		$jy = (int) $parts[0];
		$jm = (int) $parts[1];
		if ( $jy < 1300 || $jm < 1 || $jm > 12 ) {
			return null;
		}
		$g0 = MNS_Format::j2g( $jy, $jm, 1 );
		if ( ! is_array( $g0 ) || empty( $g0[0] ) || (int) $g0[0] < 1900 ) {
			return null;
		}
		// Last day = day before 1st of next Jalali month (handles 29/30/31 and leap Esfand).
		$ny = ( 12 === $jm ) ? ( $jy + 1 ) : $jy;
		$nm = ( 12 === $jm ) ? 1 : ( $jm + 1 );
		$g_next = MNS_Format::j2g( $ny, $nm, 1 );
		if ( ! is_array( $g_next ) || empty( $g_next[0] ) || (int) $g_next[0] < 1900 ) {
			return null;
		}
		$ts_last = gmmktime( 0, 0, 0, (int) $g_next[1], (int) $g_next[2], (int) $g_next[0] ) - DAY_IN_SECONDS;
		$gy = (int) gmdate( 'Y', $ts_last );
		$gm = (int) gmdate( 'n', $ts_last );
		$gd = (int) gmdate( 'j', $ts_last );
		$last_jday = $gd;
		if ( is_callable( array( 'MNS_Format', 'g2j' ) ) ) {
			$j_last = MNS_Format::g2j( $gy, $gm, $gd );
			if ( is_array( $j_last ) && isset( $j_last[2] ) ) {
				$last_jday = (int) $j_last[2];
			}
		}
		return array(
			'from'   => sprintf( '%04d-%02d-%02d 00:00:00', (int) $g0[0], (int) $g0[1], (int) $g0[2] ),
			'to'     => sprintf( '%04d-%02d-%02d 23:59:59', $gy, $gm, $gd ),
			'j_from' => sprintf( '%d/%02d/01', $jy, $jm ),
			'j_to'   => sprintf( '%d/%02d/%02d', $jy, $jm, $last_jday ),
			'jy'     => $jy,
			'jm'     => $jm,
		);
	}

	public static function render_dashboard(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$k   = self::kpi_counts();
		$fa  = static function ( $n ) {
			$s = number_format_i18n( (int) $n );
			return class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'digits' ) ) ? MNS_Format::digits( (string) $s ) : $s;
		};
		$courses = admin_url( 'admin.php?page=' . self::SLUG_COURSES );
		$rev_url = $courses;
		if ( ! empty( $k['j_from'] ) && ! empty( $k['j_to'] ) ) {
			$rev_url = add_query_arg(
				array(
					'mhc_paid_from' => (string) $k['j_from'],
					'mhc_paid_to'   => (string) $k['j_to'],
				),
				$courses
			);
		}
		echo '<div class="wrap" dir="rtl">';
		echo '<h1>' . esc_html__( 'پیشخوان باشگاه فشار خون', 'medyar-health-clubs' ) . '</h1>';
		$hint = 'شاخص‌ها به فهرست دوره‌ها با فیلتر مرتبط لینک می‌شوند. درآمد = جمع مبلغ پرداخت‌شدهٔ دوره‌ها در ماه شمسی جاری.';
		if ( ! empty( $k['month_from'] ) && ! empty( $k['j_from'] ) ) {
			$hint .= ' بازهٔ محاسبه‌شده: ' . (string) $k['j_from'] . ' تا ' . (string) $k['j_to'] . ' (' . substr( (string) $k['month_from'], 0, 10 ) . ' … ' . substr( (string) $k['month_to'], 0, 10 ) . ').';
		}
		$hint .= ' ساعت باشگاه: ' . MHC_Clock::now_utc() . '.';
		echo MHC_Admin_UI::hint( $hint ); // phpcs:ignore
		echo '<div class="mhc-kpi">';
		$cards = array(
			array( 'n' => $k['active'], 'l' => 'دوره‌های فعال', 'url' => add_query_arg( 'mhc_st', 'active', $courses ), 'sub' => '' ),
			array( 'n' => $k['review'], 'l' => 'آماده بررسی پزشک', 'url' => add_query_arg( 'mhc_st', 'review', $courses ), 'sub' => '' ),
			array( 'n' => $k['await_result'], 'l' => 'در انتظار نتیجه', 'url' => add_query_arg( 'mhc_st', 'awaiting_result', $courses ), 'sub' => '' ),
			array( 'n' => $k['no_doctor'], 'l' => 'بی‌پزشک در صف', 'url' => admin_url( 'admin.php?page=' . self::SLUG_ASSIGN ), 'sub' => '' ),
			array(
				'n'   => $k['revenue'],
				'l'   => 'درآمد این ماه (تومان)',
				'url' => $rev_url,
				'sub' => 'سهم پزشکان: ' . $fa( $k['doc_share'] ) . ' تومان',
			),
		);
		foreach ( $cards as $c ) {
			printf(
				'<a href="%s"><span class="mhc-kpi__n">%s</span><span class="mhc-kpi__l">%s</span>%s</a>',
				esc_url( $c['url'] ),
				esc_html( $fa( $c['n'] ) ),
				esc_html( $c['l'] ),
				! empty( $c['sub'] ) ? '<span class="mhc-kpi__sub">' . esc_html( $c['sub'] ) . '</span>' : ''
			);
		}
		echo '</div>';

		echo '<div class="mhc-admin-grid">';
		echo '<div>';
		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'منتظر نتیجه', 'medyar-health-clubs' ) . '</h2>';
		self::render_course_box( 'awaiting_result', 8 );
		echo '</div>';
		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'صف تخصیص', 'medyar-health-clubs' ) . '</h2>';
		echo '<p>' . esc_html( sprintf( __( '%s دوره بی‌پزشک', 'medyar-health-clubs' ), $fa( $k['assign'] ) ) ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG_ASSIGN ) ) . '">' . esc_html__( 'رفتن به صف تخصیص', 'medyar-health-clubs' ) . '</a></p>';
		echo '</div></div>';

		echo '<div><div class="mhc-admin-card"><h2>' . esc_html__( 'درخواست‌های پزشک', 'medyar-health-clubs' ) . '</h2>';
		echo '<p>' . esc_html( sprintf( __( '%s درخواست در انتظار', 'medyar-health-clubs' ), $fa( $k['apps'] ) ) ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG_DOCTOR_APPS ) ) . '">' . esc_html__( 'بررسی درخواست‌ها', 'medyar-health-clubs' ) . '</a></p>';
		echo '</div>';
		echo '<div class="mhc-admin-card"><h2>' . esc_html__( 'نسخه', 'medyar-health-clubs' ) . '</h2>';
		echo '<p>' . esc_html( 'افزونه ' . MHC_VERSION . ' · اسکیما ' . MHC_Migrations::current_version() ) . '</p>';
		echo '</div></div></div></div>';
	}

	private static function render_course_box( string $status, int $limit ): void {
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, patient_user_id, status, updated_at FROM {$t} WHERE club='bp' AND status=%s ORDER BY id DESC LIMIT %d", // phpcs:ignore
				$status,
				$limit
			),
			ARRAY_A
		);
		if ( ! $rows ) {
			echo MHC_Admin_UI::empty_state( 'موردی نیست.', 'فعلاً دوره‌ای در این وضعیت نیست.' ); // phpcs:ignore
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>شناسه</th><th>بیمار</th><th>به‌روز</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$uid = (int) ( $r['patient_user_id'] ?? 0 );
			$u   = $uid ? get_userdata( $uid ) : null;
			$url = admin_url( 'admin.php?page=' . self::SLUG_COURSES . '&course=' . (int) $r['id'] );
			echo '<tr><td><a href="' . esc_url( $url ) . '">#' . esc_html( (string) (int) $r['id'] ) . '</a></td>';
			echo '<td>' . esc_html( $u ? $u->display_name : ( '#' . $uid ) ) . '</td>';
			echo '<td>' . esc_html( MHC_Admin_UI::jdate( $r['updated_at'] ?? '' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
