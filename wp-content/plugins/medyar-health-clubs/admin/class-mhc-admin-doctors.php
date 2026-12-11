<?php
/**
 * Admin: one «پزشکان» page, built like the nurse list (mns-nurses):
 * status views (pending applications included), search, bulk approve, and a profile per doctor.
 * A pending doctor's profile opens on the review (approve / reject, then the next request).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Doctors {

	/** @var MHC_Doctors_Table|null */
	private static $table = null;

	public static function boot(): void {
		add_action( 'admin_post_mhc_doctor_approve', array( __CLASS__, 'handle_approve' ) );
		add_action( 'admin_post_mhc_doctor_reject', array( __CLASS__, 'handle_reject' ) );
		add_action( 'admin_post_mhc_doctor_suspend', array( __CLASS__, 'handle_suspend' ) );
		add_action( 'admin_post_mhc_doctor_reinstate', array( __CLASS__, 'handle_reinstate' ) );
		add_action( 'admin_post_mhc_doctor_admin_save', array( __CLASS__, 'handle_admin_save' ) );
		add_action( 'admin_post_mhc_doctor_photo_mod', array( __CLASS__, 'handle_photo' ) );
		// After MNS_Admin_Ui strips foreign notices (current_screen, priority 1), so it shows on every admin screen.
		add_action(
			'current_screen',
			static function () {
				add_action( 'admin_notices', array( __CLASS__, 'photo_notice' ) );
			},
			20
		);
		add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_apps_page' ) );
		add_filter( 'set_screen_option_mhc_doctors_per_page', array( __CLASS__, 'set_per_page' ), 10, 3 );
	}

	/** Old «درخواست‌های پزشک» links (SMS, bookmarks) open the same request on the doctors page. */
	public static function redirect_legacy_apps_page(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) || MHC_Admin_Menu::SLUG_DOCTOR_APPS !== sanitize_key( wp_unslash( (string) $_GET['page'] ) ) ) {
			return;
		}
		$id   = isset( $_GET['doctor'] ) ? absint( $_GET['doctor'] ) : 0;
		$view = isset( $_GET['view'] ) && 'rejected' === $_GET['view'] ? 'rejected' : 'pending';
		// phpcs:enable
		wp_safe_redirect( $id > 0 ? self::detail_url( $id ) : add_query_arg( 'view', $view, self::list_url() ) );
		exit;
	}

	/**
	 * @param mixed  $status Unused.
	 * @param string $option Option.
	 * @param mixed  $value  Value.
	 * @return mixed
	 */
	public static function set_per_page( $status, string $option, $value ) {
		return ( 'mhc_doctors_per_page' === $option ) ? max( 1, min( 100, (int) $value ) ) : $status;
	}

	/** load-{page}: screen options + bulk action before any output. */
	public static function load(): void {
		if ( MHC_Admin_Doctor_Add::is_screen() || ( isset( $_GET['doctor'] ) && absint( $_GET['doctor'] ) > 0 ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( isset( $_GET['mhc_dl'] ) && 'doctors' === sanitize_key( wp_unslash( (string) $_GET['mhc_dl'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'mhc_export_doctors' );
			if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
				wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ), '', array( 'response' => 403 ) );
			}
			MHC_Doctors_Table::stream_filtered_csv( MHC_Doctors_Table::filters_from_request() );
		}
		add_screen_option(
			'per_page',
			array(
				'label'   => 'تعداد در هر صفحه',
				'default' => 20,
				'option'  => 'mhc_doctors_per_page',
			)
		);
		self::$table = new MHC_Doctors_Table();
		self::$table->process_bulk_action_safe();
	}

	/* ------------------------------------------------------------------ small shared helpers */

	public static function list_url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => MHC_Admin_Menu::SLUG_DOCTORS ), $args ), admin_url( 'admin.php' ) );
	}

	public static function detail_url( int $doctor_id ): string {
		return self::list_url( array( 'doctor' => $doctor_id ) );
	}

	public static function status_label( string $status ): string {
		$map = array(
			'pending'   => 'در انتظار بررسی',
			'approved'  => 'تأییدشده',
			'rejected'  => 'ردشده',
			'suspended' => 'تعلیق',
		);
		return $map[ $status ] ?? $status;
	}

	public static function status_badge( string $status ): string {
		$colors = array(
			'pending'   => '#0EA5E9',
			'approved'  => '#16A34A',
			'rejected'  => '#E11D48',
			'suspended' => '#EA580C',
		);
		return sprintf(
			'<span class="mns-badge" style="--mns-c:%1$s">%2$s</span>',
			esc_attr( $colors[ $status ] ?? '#64748B' ),
			esc_html( self::status_label( $status ) )
		);
	}

	public static function chip( string $label, string $tone = 'neutral' ): string {
		return sprintf( '<span class="mns-chip mns-chip--%1$s">%2$s</span>', esc_attr( $tone ), esc_html( $label ) );
	}

	/**
	 * @param int|float|string $n Number or numeric text.
	 */
	public static function fa( $n ): string {
		$s = is_int( $n ) ? number_format_i18n( $n ) : (string) $n;
		return class_exists( 'MNS_Format', true ) && is_callable( array( 'MNS_Format', 'digits' ) ) ? MNS_Format::digits( $s ) : $s;
	}

	public static function phone( string $raw ): string {
		if ( class_exists( 'MNS_Admin_Ui', true ) ) {
			return MNS_Admin_Ui::phone( $raw );
		}
		return '' !== trim( $raw ) ? $raw : '—';
	}

	/**
	 * Page shell, same as the nurse screens (title, title actions, notices; icons on box headings).
	 *
	 * @param array<int,array{label:string,url:string}> $actions Title actions.
	 */
	public static function header( string $title, array $actions = array() ): void {
		if ( class_exists( 'MNS_Admin_Ui', true ) ) {
			MNS_Admin_Ui::header( $title, $actions );
			return;
		}
		echo '<div class="wrap mns-wrap"><h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
		foreach ( $actions as $a ) {
			echo '<a class="page-title-action" href="' . esc_url( (string) $a['url'] ) . '">' . esc_html( (string) $a['label'] ) . '</a>';
		}
		echo '<hr class="wp-header-end" />';
	}

	public static function footer(): void {
		if ( class_exists( 'MNS_Admin_Ui', true ) ) {
			MNS_Admin_Ui::footer();
			return;
		}
		echo '</div>';
	}

	/** Oldest pending request other than $except (0 = none). */
	public static function next_pending( int $except ): int {
		if ( ! MHC_Migrations::tables_ready() ) {
			return 0;
		}
		global $wpdb;
		$t = MHC_DB::table( 'doctors' );
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$t} WHERE club = 'bp' AND status = 'pending' AND id <> %d ORDER BY created_at ASC, id ASC LIMIT 1", $except ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/* ------------------------------------------------------------------ screens */

	public static function render_doctors(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$doctor_id = isset( $_GET['doctor'] ) ? absint( wp_unslash( $_GET['doctor'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $doctor_id > 0 ) {
			self::render_doctor_detail( $doctor_id );
			return;
		}
		if ( MHC_Admin_Doctor_Add::is_screen() ) {
			MHC_Admin_Doctor_Add::render();
			return;
		}
		if ( ! self::$table ) {
			self::$table = new MHC_Doctors_Table();
		}
		self::$table->prepare_items();

		self::header( 'پزشکان', array( array( 'label' => 'افزودن پزشک', 'url' => MHC_Admin_Doctor_Add::url() ) ) );
		self::flash();
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MHC_Admin_Menu::SLUG_DOCTORS ) . '" />';
		self::$table->views();
		self::$table->search_box( 'جستجوی نام / موبایل / کد ملی / نظام', 'mhc-doctor' );
		self::$table->display();
		echo '</form>';
		self::footer();
	}

	private static function render_doctor_detail( int $doctor_id ): void {
		$row = MHC_Doctor_Applications::get( $doctor_id );
		if ( ! $row ) {
			self::header( 'پزشکان', array( array( 'label' => 'بازگشت به فهرست', 'url' => self::list_url() ) ) );
			echo '<div class="notice notice-error inline"><p>پزشک پیدا نشد.</p></div>';
			self::footer();
			return;
		}
		$status  = (string) $row['status'];
		$phone   = MHC_Sms::user_phone( (int) $row['user_id'] );
		$reasons = MHC_Settings::reject_reasons();
		$name    = trim( (string) $row['first_name'] . ' ' . (string) $row['last_name'] );
		$back    = 'pending' === $status || 'rejected' === $status ? self::list_url( array( 'view' => $status ) ) : self::list_url();

		self::header( '' !== $name ? $name : 'پزشک #' . $doctor_id, array( array( 'label' => 'بازگشت به فهرست', 'url' => $back ) ) );
		self::flash();
		echo '<div class="mns-n360 mhc-d360">';
		self::identity_bar( $row, $phone );
		if ( in_array( $status, array( 'approved', 'suspended' ), true ) ) {
			$stats       = self::doctor_stats( $doctor_id );
			$courses     = self::doctor_courses( $doctor_id, 10 );
			$courses_url = add_query_arg(
				array(
					'page'      => MHC_Admin_Courses::SLUG,
					'doctor_id' => $doctor_id,
				),
				admin_url( 'admin.php' )
			);
			require MHC_PLUGIN_DIR . 'admin/views/doctor-detail.php';
		} else {
			$next_id = 'pending' === $status ? self::next_pending( $doctor_id ) : 0;
			require MHC_PLUGIN_DIR . 'admin/views/doctor-review.php';
		}
		echo '</div>';
		self::footer();
	}

	/**
	 * Status, mobile and request date above the profile (nurse-360 identity bar).
	 *
	 * @param array<string,mixed> $row Doctor row.
	 */
	private static function identity_bar( array $row, string $phone ): void {
		$status  = (string) $row['status'];
		$created = (string) ( $row['created_at'] ?? '' );
		echo '<div class="mns-n360-id"><div class="mns-n360-id__who">';
		echo MHC_Doctor_Photo::img( (int) $row['user_id'], 48, 'mhc-d360-photo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<dl class="mns-n360-id__facts">';
		echo '<div><dt>وضعیت</dt><dd>' . self::status_badge( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( 'approved' === $status ) {
			echo ' ' . self::chip( ! empty( $row['available'] ) ? 'پذیرش روشن' : 'پذیرش خاموش', ! empty( $row['available'] ) ? 'ok' : 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</dd></div>';
		echo '<div><dt>موبایل</dt><dd>';
		if ( '' !== $phone ) {
			echo '<a dir="ltr" href="tel:' . esc_attr( (string) preg_replace( '/\D+/', '', $phone ) ) . '">' . esc_html( self::phone( $phone ) ) . '</a>';
		} else {
			echo '<span class="mns-muted">—</span>';
		}
		echo '</dd></div>';
		echo '<div><dt>تخصص</dt><dd>' . ( '' !== (string) $row['specialty'] ? esc_html( (string) $row['specialty'] ) : '<span class="mns-muted">—</span>' ) . '</dd></div>';
		echo '<div><dt>تاریخ درخواست</dt><dd>' . esc_html( '' !== $created ? MHC_Admin_UI::jdate( $created, true ) : '—' ) . '</dd></div>';
		echo '</dl></div></div>';
	}

	/* ------------------------------------------------------------------ actions */

	public static function handle_approve(): void {
		self::guard();
		$id   = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		$next = isset( $_POST['next_pending'] ) ? absint( wp_unslash( $_POST['next_pending'] ) ) : 0;
		try {
			MHC_Doctor_Applications::approve( $id, get_current_user_id() );
		} catch ( MNS_Error $e ) {
			self::redirect_doctors( 'error', $e->getMessage(), $id );
		}
		self::redirect_doctors( 'approved', '', $next > 0 ? $next : $id );
	}

	public static function handle_reject(): void {
		self::guard();
		$id     = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		$next   = isset( $_POST['next_pending'] ) ? absint( wp_unslash( $_POST['next_pending'] ) ) : 0;
		$note   = isset( $_POST['reject_note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['reject_note'] ) ) : '';
		$preset = isset( $_POST['reject_preset'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['reject_preset'] ) ) : '';
		if ( '' === trim( $note ) && '' !== $preset && '__other__' !== $preset ) {
			$note = $preset;
		}
		try {
			MHC_Doctor_Applications::reject( $id, get_current_user_id(), $note );
		} catch ( MNS_Error $e ) {
			self::redirect_doctors( 'error', $e->getMessage(), $id );
		}
		if ( $next > 0 ) {
			self::redirect_doctors( 'rejected', '', $next );
		}
		self::redirect_doctors( 'rejected', '', 0, array( 'view' => 'pending' ) );
	}

	public static function handle_suspend(): void {
		self::guard();
		$id     = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		$note   = isset( $_POST['suspend_note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['suspend_note'] ) ) : '';
		$preset = isset( $_POST['reject_preset'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['reject_preset'] ) ) : '';
		if ( '' === trim( $note ) && '' !== $preset && '__other__' !== $preset ) {
			$note = $preset;
		}
		try {
			MHC_Doctor_Applications::suspend( $id, get_current_user_id(), $note );
			self::redirect_doctors( 'suspended', '', $id );
		} catch ( MNS_Error $e ) {
			self::redirect_doctors( 'error', $e->getMessage(), $id );
		}
	}

	public static function handle_admin_save(): void {
		self::guard();
		$id   = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		$data = array(
			'first_name'  => isset( $_POST['first_name'] ) ? wp_unslash( (string) $_POST['first_name'] ) : '',
			'last_name'   => isset( $_POST['last_name'] ) ? wp_unslash( (string) $_POST['last_name'] ) : '',
			'national_id' => isset( $_POST['national_id'] ) ? wp_unslash( (string) $_POST['national_id'] ) : '',
			'mc_number'   => isset( $_POST['mc_number'] ) ? wp_unslash( (string) $_POST['mc_number'] ) : '',
			'specialty'   => isset( $_POST['specialty'] ) ? wp_unslash( (string) $_POST['specialty'] ) : '',
			'province'    => isset( $_POST['province'] ) ? wp_unslash( (string) $_POST['province'] ) : '',
			'city_id'     => isset( $_POST['city_id'] ) ? wp_unslash( (string) $_POST['city_id'] ) : '',
			'address'     => isset( $_POST['address'] ) ? wp_unslash( (string) $_POST['address'] ) : '',
		);
		$available = isset( $_POST['mhc_available'] ) ? 1 : 0;
		$gender    = isset( $_POST['gender'] ) ? sanitize_key( wp_unslash( (string) $_POST['gender'] ) ) : '';
		try {
			MHC_Doctor_Applications::admin_update( $id, get_current_user_id(), $data, $available );
			$drow = MHC_Doctor_Applications::get( $id );
			if ( $drow && in_array( $gender, array( 'male', 'female' ), true ) ) {
				update_user_meta( (int) $drow['user_id'], 'gender', $gender );
			}
			self::redirect_doctors( 'saved', '', $id );
		} catch ( MNS_Error $e ) {
			self::redirect_doctors( 'error', $e->getMessage(), $id );
		}
	}

	/** Approve or turn down the doctor's waiting profile photo. */
	public static function handle_photo(): void {
		self::guard();
		check_admin_referer( 'mhc_doctor_photo_mod' );
		$id      = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		$row     = MHC_Doctor_Applications::get( $id );
		$approve = ! isset( $_POST['photo_reject'] );
		$uid     = $row ? (int) $row['user_id'] : 0;
		$done    = $uid > 0 && ( $approve ? MHC_Doctor_Photo::approve( $uid ) : MHC_Doctor_Photo::reject( $uid ) );
		if ( ! $done ) {
			self::redirect_doctors( 'error', 'عکسی در انتظار تأیید نیست.', $id );
		}
		if ( class_exists( 'MHC_Audit' ) ) {
			MHC_Audit::log( $approve ? 'photo_approve' : 'photo_reject', 'doctor', $id );
		}
		self::redirect_doctors( $approve ? 'photo_ok' : 'photo_rejected', '', $id );
	}

	/** Side box on the doctor page: the new photo next to the current one, with approve / reject (nurse 360 style). */
	public static function photo_box( array $row ): void {
		$uid = (int) $row['user_id'];
		if ( ! MHC_Doctor_Photo::has_pending( $uid ) ) {
			return;
		}
		$new = MHC_Doctor_Photo::file_url( MHC_Doctor_Photo::pending_rel( $uid ) );
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>عکس پروفایل</h2></div><div class="inside">';
		echo '<div class="mns-n360-photo">';
		echo '<div class="mns-n360-photo__head">' . self::chip( 'عکس جدید در انتظار تأیید', 'warn' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div class="mns-n360-photo__pair">';
		echo '<figure><img src="' . esc_url( MHC_Doctor_Photo::url( $uid ) ) . '" alt="" width="72" height="72" /><figcaption>عکس فعلی</figcaption></figure>';
		echo '<figure><a href="' . esc_url( $new ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $new ) . '" alt="" width="72" height="72" /></a><figcaption>عکس جدید</figcaption></figure>';
		echo '</div><div class="mns-n360-photo__actions">';
		foreach ( array( array( 'تأیید عکس', 'primary small', false ), array( 'رد عکس', 'delete small', true ) ) as $btn ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mhc_doctor_photo_mod' );
			echo '<input type="hidden" name="action" value="mhc_doctor_photo_mod" /><input type="hidden" name="doctor_id" value="' . esc_attr( (string) (int) $row['id'] ) . '" />';
			if ( $btn[2] ) {
				echo '<input type="hidden" name="photo_reject" value="1" />';
			}
			submit_button( $btn[0], $btn[1], 'submit', false );
			echo '</form>';
		}
		echo '</div></div>';
		echo '<p class="description">تا تأیید نشود، بیماران عکس فعلی را می‌بینند.</p>';
		echo '</div></div>';
	}

	/** WordPress notice for the admin: doctors whose new profile photo waits for approval. */
	public static function photo_notice(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			return;
		}
		$uids = MHC_Doctor_Photo::pending_user_ids();
		if ( ! $uids ) {
			return;
		}
		// The doctor's own admin page already shows the photo with approve / reject.
		$open = isset( $_GET['page'], $_GET['doctor'] ) && MHC_Admin_Menu::SLUG_DOCTORS === sanitize_key( wp_unslash( $_GET['page'] ) ) ? absint( $_GET['doctor'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$links = array();
		$count = 0;
		foreach ( $uids as $uid ) {
			$d = MHC_Access::doctor_row( $uid );
			if ( ! $d || (int) $d['id'] === $open ) {
				continue;
			}
			++$count;
			if ( count( $links ) < 5 ) {
				$name    = trim( (string) $d['first_name'] . ' ' . (string) $d['last_name'] );
				$links[] = '<a href="' . esc_url( self::detail_url( (int) $d['id'] ) ) . '">' . esc_html( '' !== $name ? 'دکتر ' . $name : 'پزشک #' . (int) $d['id'] ) . '</a>';
			}
		}
		if ( 0 === $count ) {
			return;
		}
		$more = $count > 5 ? ' و ' . esc_html( self::fa( $count - 5 ) ) . ' نفر دیگر' : '';
		$text = 1 === $count
			? 'عکس پروفایل جدید ' . $links[0] . ' منتظر تأیید شماست. تا تأیید نشود، بیماران عکس قبلی را می‌بینند.'
			: esc_html( self::fa( $count ) ) . ' پزشک منتظر تأیید عکس پروفایل جدید هستند: ' . implode( '، ', $links ) . $more . '.';
		echo '<div class="notice notice-warning"><p><strong>تأیید عکس پزشک:</strong> ' . $text . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public static function handle_reinstate(): void {
		self::guard();
		$id = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		try {
			MHC_Doctor_Applications::reinstate( $id, get_current_user_id() );
			self::redirect_doctors( 'reinstated', '', $id );
		} catch ( MNS_Error $e ) {
			self::redirect_doctors( 'error', $e->getMessage(), $id );
		}
	}

	private static function guard(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ), esc_html__( 'ممنوع', 'medyar-health-clubs' ), array( 'response' => 403 ) );
		}
		check_admin_referer( 'mhc_doctor_mod' );
	}

	/**
	 * @param array<string,scalar> $extra Extra query args.
	 */
	private static function redirect_doctors( string $msg, string $error = '', int $doctor_id = 0, array $extra = array() ): void {
		if ( '' !== $error ) {
			set_transient( 'mhc_admin_error_' . get_current_user_id(), $error, 60 );
		}
		$args = array_merge( array( 'mhc_msg' => $msg ), $extra );
		if ( $doctor_id > 0 ) {
			$args['doctor'] = $doctor_id;
		}
		wp_safe_redirect( self::list_url( $args ) );
		exit;
	}

	/* ------------------------------------------------------------------ profile data */

	/**
	 * @return array{active:int,closed:int,avg:float,earned:int}
	 */
	private static function doctor_stats( int $doctor_id ): array {
		$stats = array(
			'active' => 0,
			'closed' => 0,
			'avg'    => MHC_Ratings::doctor_avg( $doctor_id ),
			'earned' => 0,
		);
		if ( ! MHC_Migrations::tables_ready() ) {
			return $stats;
		}
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$stats['active'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(1) FROM ' . $ct . " WHERE doctor_id=%d AND club='bp' AND status NOT IN ('closed','expired','pending_payment')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id
			)
		);
		$stats['closed'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(1) FROM ' . $ct . " WHERE doctor_id=%d AND club='bp' AND status='closed'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id
			)
		);
		$et = MHC_DB::table( 'earnings' );
		$stats['earned'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount),0) FROM {$et} WHERE doctor_id=%d AND club='bp' AND status='paid'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id
			)
		);
		return $stats;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function doctor_courses( int $doctor_id, int $limit ): array {
		if ( $doctor_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$t    = MHC_DB::table( 'courses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, number, status, updated_at FROM {$t} WHERE doctor_id = %d AND club = %s ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id,
				'bp',
				max( 1, $limit )
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	public static function flash(): void {
		$msg = isset( $_GET['mhc_msg'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $msg ) {
			return;
		}
		if ( 'error' === $msg ) {
			$text = (string) get_transient( 'mhc_admin_error_' . get_current_user_id() );
			delete_transient( 'mhc_admin_error_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html( '' !== $text ? $text : __( 'اقدام انجام نشد.', 'medyar-health-clubs' ) ) . '</p></div>';
			return;
		}
		if ( 'bulk_approve' === $msg ) {
			$pack = get_transient( 'mhc_doctor_bulk_' . get_current_user_id() );
			delete_transient( 'mhc_doctor_bulk_' . get_current_user_id() );
			if ( is_array( $pack ) ) {
				echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( sprintf( 'تأیید گروهی: موفق %1$s · بدون تغییر %2$s', self::fa( (int) ( $pack['ok'] ?? 0 ) ), self::fa( (int) ( $pack['bad'] ?? 0 ) ) ) ) . '</p></div>';
			}
			return;
		}
		$map = array(
			'approved'   => 'پزشک تأیید شد.',
			'rejected'   => 'درخواست رد شد.',
			'suspended'  => 'پزشک تعلیق شد.',
			'reinstated' => 'پزشک دوباره فعال شد.',
			'saved'      => 'تغییرات پزشک ذخیره شد.',
			'added'            => 'پزشک ثبت و فعال شد.',
			'imported'         => 'پزشک از متخصصان سایت ایمپورت و فعال شد.',
			'imported_partial' => 'پزشک از متخصصان سایت ایمپورت و فعال شد. اطلاعات ناقص را از «ویرایش اطلاعات» کامل کنید.',
			'photo_ok'       => 'عکس پروفایل پزشک تأیید شد و از این پس به بیماران نمایش داده می‌شود.',
			'photo_rejected' => 'عکس پروفایل جدید رد شد؛ عکس قبلی سر جایش ماند.',
		);
		if ( isset( $map[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $msg ] ) . '</p></div>';
		}
	}
}
