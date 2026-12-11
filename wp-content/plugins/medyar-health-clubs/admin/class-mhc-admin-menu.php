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
	/** Old applications page; now only redirects to the doctors page (MHC_Admin_Doctors::redirect_legacy_apps_page). */
	public const SLUG_DOCTOR_APPS = 'mhc-doctor-apps';
	public const SLUG_DOCTORS     = 'mhc-doctors';
	public const SLUG_ASSIGN      = 'mhc-assign';
	public const SLUG_COURSES     = 'mhc-courses';

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register' ) );
		add_filter( 'custom_menu_order', '__return_true' );
		add_filter( 'menu_order', array( __CLASS__, 'after_nursing' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Keep «باشگاه‌های سلامت» right under «خدمات پرستاری» in the admin menu.
	 *
	 * @param mixed $order Menu slugs in order.
	 * @return mixed
	 */
	public static function after_nursing( $order ) {
		if ( ! is_array( $order ) ) {
			return $order;
		}
		$club  = array_search( self::SLUG, $order, true );
		$nurse = array_search( 'mns-dashboard', $order, true );
		if ( false === $club || false === $nurse ) {
			return $order;
		}
		unset( $order[ $club ] );
		$order = array_values( $order );
		$at    = (int) array_search( 'mns-dashboard', $order, true );
		array_splice( $order, $at + 1, 0, array( self::SLUG ) );
		return $order;
	}

	public static function register(): void {
		add_menu_page(
			'باشگاه‌های سلامت',
			'باشگاه‌های سلامت',
			MHC_Roles::CAP_MANAGE,
			self::SLUG,
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-heart',
			'27.1' // right under «خدمات پرستاری» (27).
		);
		add_submenu_page( self::SLUG, 'پیشخوان', 'پیشخوان', MHC_Roles::CAP_MANAGE, self::SLUG, array( __CLASS__, 'render_dashboard' ) );
		add_submenu_page( self::SLUG, 'دوره‌ها', 'دوره‌ها', MHC_Roles::CAP_MANAGE, self::SLUG_COURSES, array( 'MHC_Admin_Courses', 'render_page' ) );
		$pending = class_exists( 'MHC_Doctor_Applications' ) ? MHC_Doctor_Applications::count_status( 'pending' ) : 0;
		// Doctor applications are reviewed on the doctors page (view «در انتظار بررسی»), like nurses.
		$doctors_label = 'پزشکان';
		if ( $pending > 0 ) {
			$doctors_label .= ' <span class="awaiting-mod count-' . esc_attr( (string) $pending ) . '"><span class="pending-count">' . esc_html( number_format_i18n( $pending ) ) . '</span></span>';
		}
		$doctors_hook = add_submenu_page( self::SLUG, 'پزشکان', $doctors_label, MHC_Roles::CAP_MANAGE, self::SLUG_DOCTORS, array( 'MHC_Admin_Doctors', 'render_doctors' ) );
		if ( $doctors_hook ) {
			add_action( 'load-' . $doctors_hook, array( 'MHC_Admin_Doctors', 'load' ) );
		}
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
		// «افزودن پزشک» (same screen as «افزودن پرستار»).
		if ( isset( $_GET['page'], $_GET['mhc_add'] ) && self::SLUG_DOCTORS === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$rel = 'assets/js/admin-doctor-add.js';
			wp_enqueue_script( 'mhc-admin-doctor-add', MHC_PLUGIN_URL . $rel, array(), MHC_VERSION . '.' . (string) ( is_file( MHC_PLUGIN_DIR . $rel ) ? filemtime( MHC_PLUGIN_DIR . $rel ) : '0' ), true );
		}
		// «کد تخفیف» tab: code generator, percent/fixed fields, Jalali dates, bulk SMS picker.
		if ( isset( $_GET['page'], $_GET['tab'] ) && self::SLUG_SETTINGS === $_GET['page'] && 'coupons' === $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$deps = array( 'jquery' );
			if ( function_exists( 'PW' ) && defined( 'PW_VERSION' ) ) {
				wp_enqueue_script( 'pw-datepicker-js', PW()->plugin_url( 'assets/js/persian-datepicker.min.js' ), array( 'jquery' ), PW_VERSION, true );
				$deps[] = 'pw-datepicker-js';
			}
			$rel = 'assets/js/admin-coupons.js';
			wp_enqueue_script( 'mhc-admin-coupons', MHC_PLUGIN_URL . $rel, $deps, MHC_VERSION . '.' . (string) ( is_file( MHC_PLUGIN_DIR . $rel ) ? filemtime( MHC_PLUGIN_DIR . $rel ) : '0' ), true );
		}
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
		$phase_n = array();
		foreach ( array_keys( MHC_Labels::course_phases() ) as $pk ) {
			$phase_n[ $pk ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE club='bp' AND status IN (" . MHC_Labels::phase_sql( $pk ) . ')' ); // phpcs:ignore
		}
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
			'signup'       => $phase_n['signup'],
			'running'      => $phase_n['running'],
			'done'         => $phase_n['done'],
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
			wp_die( esc_html__( 'شما اجازه‌ی این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$k       = self::kpi_counts();
		$fa      = static fn( $n ) => MHC_Admin_Doctors::fa( (int) $n );
		$courses = admin_url( 'admin.php?page=' . self::SLUG_COURSES );
		$assign  = admin_url( 'admin.php?page=' . self::SLUG_ASSIGN );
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
		$ready = MHC_Migrations::tables_ready();
		$d     = $ready ? self::dashboard_data() : array();

		MHC_Admin_Doctors::header(
			'پیشخوان باشگاه فشار خون',
			array(
				array( 'label' => 'همه‌ی دوره‌ها', 'url' => $courses ),
				array( 'label' => 'صف تخصیص', 'url' => $assign ),
			)
		);

		/* Needs attention */
		$alerts = array();
		if ( ! empty( $d['late_assign'] ) ) {
			$alerts[] = array( $d['late_assign'], 'دوره بیش از ۲۴ ساعت بی‌پزشک', $assign, 'danger' );
		}
		if ( ! empty( $d['late_review'] ) ) {
			$alerts[] = array( $d['late_review'], 'گزارش بیش از ۲۴ ساعت منتظر پزشک', add_query_arg( 'mhc_st', 'review', $courses ), 'warn' );
		}
		if ( (int) $k['apps'] > 0 ) {
			$alerts[] = array( (int) $k['apps'], 'درخواست عضویت پزشک', admin_url( 'admin.php?page=' . self::SLUG_DOCTORS . '&view=pending' ), 'warn' );
		}
		if ( ! empty( $d['missed_7'] ) ) {
			$alerts[] = array( $d['missed_7'], 'نوبت پایش جاافتاده در ۷ روز اخیر', add_query_arg( 'mhc_st', 'running', $courses ), 'warn' );
		}
		if ( $alerts ) {
			echo '<div class="notice notice-warning inline mns-alerts" role="region" aria-label="هشدارها"><p><span class="mns-alerts__title">نیازمند توجه:</span>';
			foreach ( $alerts as $a ) {
				echo '<a class="mns-alerts__item mns-alerts__item--' . esc_attr( $a[3] ) . '" href="' . esc_url( $a[2] ) . '"><strong>' . esc_html( $fa( $a[0] ) ) . '</strong> ' . esc_html( $a[1] ) . '</a>';
			}
			echo '</p></div>';
		} else {
			echo '<div class="notice notice-success inline mns-alerts"><p>همه‌چیز مرتب است؛ هشداری نیست.</p></div>';
		}

		/* Stat cards */
		$cards = array(
			array( 'label' => 'دوره در مرحله‌ی ثبت‌نام', 'value' => $fa( $k['signup'] ), 'url' => add_query_arg( 'mhc_st', 'signup', $courses ) ),
			array( 'label' => 'دوره در حال تکمیل', 'value' => $fa( $k['running'] ), 'url' => add_query_arg( 'mhc_st', 'running', $courses ) ),
			array( 'label' => 'دوره‌ی تکمیل‌شده', 'value' => $fa( $k['done'] ), 'url' => add_query_arg( 'mhc_st', 'done', $courses ) ),
			array( 'label' => 'آماده بررسی پزشک', 'value' => $fa( $k['review'] ), 'url' => add_query_arg( 'mhc_st', 'review', $courses ), 'tone' => (int) $k['review'] > 0 ? 'warn' : 'neutral' ),
			array( 'label' => 'بی‌پزشک در صف', 'value' => $fa( $k['no_doctor'] ), 'url' => $assign, 'tone' => (int) $k['no_doctor'] > 0 ? 'danger' : 'ok' ),
			array( 'label' => 'درآمد این ماه', 'value' => $fa( $k['revenue'] ), 'unit' => 'تومان', 'meta' => 'سهم پزشکان: ' . $fa( $k['doc_share'] ) . ' تومان', 'url' => $rev_url ),
		);
		if ( class_exists( 'MNS_Admin_Ui', true ) ) {
			echo '<div class="mhc-dash-stats">';
			MNS_Admin_Ui::stats( $cards );
			echo '</div>';
		}

		if ( ! $ready ) {
			echo '<div class="notice notice-warning inline"><p>جدول‌های باشگاه آماده نیستند.</p></div>';
			MHC_Admin_Doctors::footer();
			return;
		}

		/* Today board: what happened today in each course stage. */
		$today = (array) $d['today'];
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>امروز به تفکیک مرحله</h2></div><div class="inside">';
		$rec_cell = $fa( (int) $today['recorded'] ) . ' از ' . $fa( (int) $today['total'] );
		$groups   = array(
			array(
				'ثبت‌نام',
				add_query_arg( 'mhc_st', 'signup', $courses ),
				array(
					array( 'ثبت‌نام جدید', $fa( (int) $d['new_today'] ), '' ),
					array( 'پرداخت‌شده', $fa( (int) $d['paid_today'] ), 'ok' ),
				),
			),
			array(
				'در حال تکمیل',
				add_query_arg( 'mhc_st', 'running', $courses ),
				array(
					array( 'فشار ثبت‌شده از نوبت‌ها', $rec_cell, 'ok' ),
					array( 'نوبت جاافتاده', $fa( (int) $today['missed'] ), (int) $today['missed'] > 0 ? 'danger' : '' ),
					array( 'گزارش ارسال‌شده به پزشک', $fa( (int) $d['sent_today'] ), '' ),
					array( 'نسخه‌ی صادرشده', $fa( (int) $d['rx_today'] ), 'ok' ),
				),
			),
			array(
				'تکمیل‌شده',
				add_query_arg( 'mhc_st', 'done', $courses ),
				array(
					array( 'دوره‌ی تکمیل‌شده', $fa( (int) $d['closed_today'] ), 'ok' ),
				),
			),
		);
		echo '<div class="mhc-stage-board">';
		foreach ( $groups as $g ) {
			echo '<section class="mhc-stage-board__col"><h3 class="mhc-stage-board__title"><a href="' . esc_url( $g[1] ) . '">' . esc_html( $g[0] ) . '</a></h3><div class="mhc-stage-board__cells">';
			foreach ( $g[2] as $c ) {
				echo '<div class="mhc-today__cell' . ( '' !== $c[2] ? ' is-' . esc_attr( $c[2] ) : '' ) . '"><span class="mhc-today__n">' . esc_html( (string) $c[1] ) . '</span><span class="mhc-today__l">' . esc_html( $c[0] ) . '</span></div>';
			}
			echo '</div></section>';
		}
		echo '</div>';
		echo '</div></div>';

		echo '<div class="mns-two mhc-dash">';
		echo '<div class="mns-two__main">';

		/* 14-day trend: one bar per stage, side by side for each day, on one shared scale. */
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>روند ۱۴ روز اخیر به تفکیک مرحله</h2></div><div class="inside">';
		$series = array(
			array( 'paid', 'ثبت‌نام', 'دوره‌ی پرداخت‌شده' ),
			array( 'rec', 'در حال تکمیل', 'فشار ثبت‌شده' ),
			array( 'closed', 'تکمیل‌شده', 'دوره‌ی تکمیل‌شده' ),
		);
		$max  = 1;
		$sums = array();
		foreach ( $series as $se ) {
			$sums[ $se[0] ] = 0;
			foreach ( (array) $d['trend'] as $day ) {
				$max                = max( $max, (int) $day[ $se[0] ] );
				$sums[ $se[0] ]    += (int) $day[ $se[0] ];
			}
		}
		echo '<div class="mhc-trend mhc-trend--group" role="img" aria-label="ثبت‌نام، ثبت فشار و دوره‌های تکمیل‌شده در ۱۴ روز اخیر">';
		foreach ( (array) $d['trend'] as $day ) {
			$tip = $day['label'];
			foreach ( $series as $se ) {
				$tip .= ' — ' . $se[2] . ': ' . $fa( (int) $day[ $se[0] ] );
			}
			echo '<div class="mhc-trend__day" title="' . esc_attr( $tip ) . '"><div class="mhc-trend__bars">';
			foreach ( $series as $se ) {
				echo '<span class="mhc-trend__bar mhc-trend__bar--' . esc_attr( $se[0] ) . '" style="height:' . esc_attr( (string) round( 100 * (int) $day[ $se[0] ] / $max ) ) . '%"></span>';
			}
			echo '</div><span class="mhc-trend__lab">' . esc_html( $day['short'] ) . '</span></div>';
		}
		echo '</div><p class="mhc-trend__legend">';
		foreach ( $series as $se ) {
			echo '<span class="mhc-trend__item"><span class="mhc-trend__key mhc-trend__key--' . esc_attr( $se[0] ) . '"></span> ' . esc_html( $se[1] . ' — ' . $se[2] . ' (' . $fa( $sums[ $se[0] ] ) . ')' ) . '</span>';
		}
		echo '</p></div></div>';

		/* Latest courses */
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>آخرین دوره‌ها</h2><a class="mns-box__link" href="' . esc_url( $courses ) . '">همه‌ی دوره‌ها</a></div><div class="inside">';
		if ( empty( $d['latest'] ) ) {
			echo '<p class="mns-empty"><span class="dashicons dashicons-list-view" aria-hidden="true"></span> هنوز دوره‌ای ثبت نشده.</p>';
		} else {
			echo '<table class="widefat striped mns-compact"><thead><tr><th>بیمار</th><th>پزشک</th><th>وضعیت</th><th>به‌روزرسانی</th></tr></thead><tbody>';
			foreach ( (array) $d['latest'] as $r ) {
				$url = admin_url( 'admin.php?page=' . self::SLUG_COURSES . '&course=' . (int) $r['id'] );
				echo '<tr><td><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( MHC_Courses_Table::patient_name( $r ) ) . '</a></td>';
				$doc = MHC_Courses_Table::doctor_name( $r );
				echo '<td>' . ( '' !== $doc ? esc_html( $doc ) : '<span class="mns-muted">—</span>' ) . '</td>';
				echo '<td>' . MHC_Courses_Table::status_badge( (string) $r['status'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td>' . esc_html( MHC_Admin_UI::jdate( (string) $r['updated_at'], true ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div></div>';
		echo '</div>';

		/* Side */
		echo '<div class="mns-two__side">';
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>صف تخصیص</h2><a class="mns-box__link" href="' . esc_url( $assign ) . '">همه‌ی صف</a></div><div class="inside">';
		if ( empty( $d['queue'] ) ) {
			echo '<p class="mns-empty"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> صف خالی است.</p>';
		} else {
			echo '<ul class="mhc-side-list">';
			foreach ( (array) $d['queue'] as $r ) {
				$wait = (string) ( $r['paid_at'] ?? '' ) ?: (string) $r['created_at'];
				echo '<li><a href="' . esc_url( add_query_arg( 'cid', (int) $r['id'], $assign ) ) . '">' . esc_html( MHC_Courses_Table::patient_name( $r ) ) . '</a>';
				echo '<span class="mns-muted">' . esc_html( class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::ago( $wait ) : MHC_Admin_UI::jdate( $wait ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '</div></div>';

		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>دوره‌ها به تفکیک مرحله</h2></div><div class="inside">';
		$by  = (array) $d['by_status'];
		$top = max( 1, ...array_values( $by ?: array( 1 ) ) );
		$grp = MHC_Labels::course_phases();
		$grp['expired'] = array( 'label' => 'منقضی‌شده (پرداخت نشد)', 'statuses' => array( 'expired' ) );
		foreach ( $grp as $pk => $p ) {
			$sum = 0;
			foreach ( $p['statuses'] as $st ) {
				$sum += (int) ( $by[ $st ] ?? 0 );
			}
			if ( 'expired' === $pk && $sum < 1 ) {
				continue;
			}
			$purl = 'expired' === $pk ? add_query_arg( 'status', 'expired', $courses ) : add_query_arg( 'mhc_st', $pk, $courses );
			echo '<h3 class="mhc-phase-head"><a href="' . esc_url( $purl ) . '">' . esc_html( $p['label'] ) . '</a><span>' . esc_html( $fa( $sum ) ) . '</span></h3>';
			if ( count( $p['statuses'] ) < 2 ) {
				continue;
			}
			echo '<ul class="mhc-status-bars">';
			foreach ( $p['statuses'] as $st ) {
				$n = (int) ( $by[ $st ] ?? 0 );
				if ( $n < 1 ) {
					continue;
				}
				$url = add_query_arg( array( 'mhc_st' => $pk, 'status' => $st ), $courses );
				echo '<li><a href="' . esc_url( $url ) . '"><span class="mhc-status-bars__lab">' . esc_html( MHC_Labels::course_status( $st ) ) . '</span><span class="mhc-status-bars__n">' . esc_html( $fa( $n ) ) . '</span></a>';
				echo '<span class="mhc-progress"><span class="mhc-progress__bar" style="width:' . esc_attr( (string) round( 100 * $n / $top ) ) . '%"></span></span></li>';
			}
			echo '</ul>';
		}
		echo '</div></div>';

		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>پزشکان</h2><a class="mns-box__link" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG_DOCTORS ) ) . '">همه‌ی پزشکان</a></div><div class="inside">';
		$dc = class_exists( 'MHC_Doctors_Table' ) ? MHC_Doctors_Table::view_counts() : array();
		echo '<ul class="mhc-side-list">';
		echo '<li><span>تأییدشده</span><strong>' . esc_html( $fa( $dc['approved'] ?? 0 ) ) . '</strong></li>';
		echo '<li><span>پذیرش بیمار روشن</span><strong>' . esc_html( $fa( $dc['available'] ?? 0 ) ) . '</strong></li>';
		echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG_DOCTORS . '&view=pending' ) ) . '">در انتظار بررسی</a><strong>' . esc_html( $fa( $dc['pending'] ?? 0 ) ) . '</strong></li>';
		echo '</ul></div></div>';
		echo '</div></div>';

		echo '<p class="mns-muted mhc-dash__foot">افزونه ' . esc_html( MHC_VERSION ) . ' · اسکیما ' . esc_html( (string) MHC_Migrations::current_version() ) . ' · ساعت باشگاه ' . esc_html( MHC_Clock::now_utc() ) . ' UTC</p>';
		MHC_Admin_Doctors::footer();
	}

	/**
	 * Numbers for the dashboard boxes (a few small queries).
	 *
	 * @return array<string,mixed>
	 */
	private static function dashboard_data(): array {
		global $wpdb;
		$ct  = MHC_DB::table( 'courses' );
		$st  = MHC_DB::table( 'slots' );
		$rt  = MHC_DB::table( 'prescriptions' );
		$now = strtotime( MHC_Clock::now_utc() . ' UTC' );
		$now = $now ? $now : time();
		$tz  = wp_timezone();
		$utc = new DateTimeZone( 'UTC' );
		$day = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( 0, 0 );
		$f   = static fn( DateTimeImmutable $t ) => $t->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$from = $f( $day );
		$to   = $f( $day->modify( '+1 day' ) );
		$h24  = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS );

		$out = array();
		$t   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, SUM(status='recorded') AS rec, SUM(status='missed') AS mis FROM {$st} WHERE club='bp' AND due_at >= %s AND due_at < %s", $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['today'] = array(
			'total'    => (int) ( $t['total'] ?? 0 ),
			'recorded' => (int) ( $t['rec'] ?? 0 ),
			'missed'   => (int) ( $t['mis'] ?? 0 ),
		);
		$out['today']['open'] = max( 0, $out['today']['total'] - $out['today']['recorded'] - $out['today']['missed'] );
		$out['sent_today']    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ct} WHERE club='bp' AND status IN ('review','review_after') AND updated_at >= %s AND updated_at < %s", $from, $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['new_today']     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ct} WHERE club='bp' AND created_at >= %s AND created_at < %s", $from, $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['paid_today']    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ct} WHERE club='bp' AND paid_at >= %s AND paid_at < %s", $from, $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['closed_today']  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ct} WHERE club='bp' AND status='closed' AND closed_at >= %s AND closed_at < %s", $from, $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['rx_today']      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$rt} WHERE created_at >= %s AND created_at < %s", $from, $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['late_assign']   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ct} WHERE club='bp' AND status='awaiting_doctor' AND COALESCE(paid_at, created_at) < %s", $h24 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['late_review']   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ct} WHERE club='bp' AND status IN ('review','review_after') AND updated_at < %s", $h24 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['missed_7']      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$st} s JOIN {$ct} c ON c.id = s.course_id WHERE s.club='bp' AND s.status='missed' AND s.due_at >= %s AND c.status NOT IN ('closed','expired')", gmdate( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		/* 14 days */
		$start = $day->modify( '-13 days' );
		$paid  = $wpdb->get_results( $wpdb->prepare( "SELECT paid_at AS t FROM {$ct} WHERE club='bp' AND paid_at >= %s", $f( $start ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$clos  = $wpdb->get_results( $wpdb->prepare( "SELECT closed_at AS t FROM {$ct} WHERE club='bp' AND status='closed' AND closed_at >= %s", $f( $start ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$recs  = $wpdb->get_results( $wpdb->prepare( "SELECT recorded_at AS t FROM {$st} WHERE club='bp' AND status='recorded' AND recorded_at >= %s", $f( $start ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$bucket = static function ( array $rows ) use ( $utc, $tz ): array {
			$b = array();
			foreach ( $rows as $r ) {
				if ( empty( $r['t'] ) ) {
					continue;
				}
				$k       = ( new DateTimeImmutable( (string) $r['t'], $utc ) )->setTimezone( $tz )->format( 'Y-m-d' );
				$b[ $k ] = ( $b[ $k ] ?? 0 ) + 1;
			}
			return $b;
		};
		$bp    = $bucket( (array) $paid );
		$br    = $bucket( (array) $recs );
		$bc    = $bucket( (array) $clos );
		$trend = array();
		for ( $i = 0; $i < 14; $i++ ) {
			$dd      = $start->modify( '+' . $i . ' days' );
			$key     = $dd->format( 'Y-m-d' );
			$label   = MHC_Admin_UI::jdate( $f( $dd->setTime( 12, 0 ) ) );
			$parts   = preg_split( '#[/\s]#u', (string) $label );
			$trend[] = array(
				'label' => $label,
				'short' => is_array( $parts ) && count( $parts ) >= 3 ? (string) $parts[2] : $label,
				'paid'  => (int) ( $bp[ $key ] ?? 0 ),
				'rec'   => (int) ( $br[ $key ] ?? 0 ),
				'closed' => (int) ( $bc[ $key ] ?? 0 ),
			);
		}
		$out['trend']      = $trend;
		$out['trend_paid'] = array_sum( array_column( $trend, 'paid' ) );
		$out['trend_rec']  = array_sum( array_column( $trend, 'rec' ) );

		$by = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$ct} WHERE club='bp' GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['by_status'] = array();
		foreach ( (array) $by as $r ) {
			$out['by_status'][ (string) $r['status'] ] = (int) $r['n'];
		}

		$out['latest'] = MHC_Courses_Table::query_rows( MHC_Courses_Table::filters_from_request(), array( 'limit' => 8, 'offset' => 0 ) );
		$out['queue']  = array_slice( MHC_Assignment::awaiting_list( 5 ), 0, 5 );
		foreach ( $out['queue'] as $i => $r ) {
			$pat = MHC_Patients::for_course( $r ) ?: array();
			$out['queue'][ $i ]['pat_first'] = (string) ( $pat['first_name'] ?? '' );
			$out['queue'][ $i ]['pat_last']  = (string) ( $pat['last_name'] ?? '' );
		}
		return $out;
	}
}
