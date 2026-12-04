<?php
/**
 * Admin: doctor applications and approved doctors.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Doctors {

	public static function boot(): void {
		add_action( 'admin_post_mhc_doctor_approve', array( __CLASS__, 'handle_approve' ) );
		add_action( 'admin_post_mhc_doctor_reject', array( __CLASS__, 'handle_reject' ) );
		add_action( 'admin_post_mhc_doctor_suspend', array( __CLASS__, 'handle_suspend' ) );
		add_action( 'admin_post_mhc_doctor_reinstate', array( __CLASS__, 'handle_reinstate' ) );
		add_action( 'admin_post_mhc_doctor_admin_save', array( __CLASS__, 'handle_admin_save' ) );
	}

	public static function status_label( string $status ): string {
		$map = array(
			'pending'   => 'در صف بررسی',
			'approved'  => 'تأییدشده',
			'rejected'  => 'رد شده',
			'suspended' => 'تعلیق',
		);
		return $map[ $status ] ?? $status;
	}

	public static function render_apps(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$doctor_id = isset( $_GET['doctor'] ) ? absint( wp_unslash( $_GET['doctor'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'درخواست‌های پزشک', 'medyar-health-clubs' ) . '</h1>';
		self::flash();
		if ( $doctor_id > 0 ) {
			$row = MHC_Doctor_Applications::get( $doctor_id );
			if ( ! $row ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'درخواست پیدا نشد.', 'medyar-health-clubs' ) . '</p></div></div>';
				return;
			}
			$phone   = MHC_Sms::user_phone( (int) $row['user_id'] );
			$reasons = MHC_Settings::reject_reasons();
			require MHC_PLUGIN_DIR . 'admin/views/doctor-review.php';
			echo '</div>';
			return;
		}

		echo MHC_Admin_UI::hint( 'درخواست‌های در صف بررسی. ردشده‌ها را هم می‌توانید از صافی وضعیت ببینید.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : 'pending'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $view, array( 'pending', 'rejected' ), true ) ) {
			$view = 'pending';
		}
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pack   = MHC_Doctor_Applications::query(
			array(
				'status'   => $view,
				'search'   => $search,
				'paged'    => $paged,
				'per_page' => 20,
			)
		);
		$base = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTOR_APPS );
		echo '<ul class="subsubsub">';
		echo '<li><a href="' . esc_url( add_query_arg( 'view', 'pending', $base ) ) . '"' . ( 'pending' === $view ? ' class="current"' : '' ) . '>' . esc_html__( 'در صف', 'medyar-health-clubs' ) . ' <span class="count">(' . esc_html( (string) MHC_Doctor_Applications::count_status( 'pending' ) ) . ')</span></a> | </li>';
		echo '<li><a href="' . esc_url( add_query_arg( 'view', 'rejected', $base ) ) . '"' . ( 'rejected' === $view ? ' class="current"' : '' ) . '>' . esc_html__( 'رد شده', 'medyar-health-clubs' ) . ' <span class="count">(' . esc_html( (string) MHC_Doctor_Applications::count_status( 'rejected' ) ) . ')</span></a></li>';
		echo '</ul>';
		echo '<form method="get" style="margin:12px 0">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MHC_Admin_Menu::SLUG_DOCTOR_APPS ) . '" />';
		echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '" />';
		echo '<p class="search-box">';
		echo '<label class="screen-reader-text" for="mhc-app-s">' . esc_html__( 'جست‌وجو', 'medyar-health-clubs' ) . '</label>';
		echo '<input type="search" id="mhc-app-s" name="s" value="' . esc_attr( $search ) . '" />';
		submit_button( __( 'جست‌وجو', 'medyar-health-clubs' ), '', '', false );
		echo '</p></form>';
		self::table( $pack['rows'], $pack['total'], $paged, 20, $base, $view, $search, false );
		echo '</div>';
	}

	public static function render_doctors(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$doctor_id = isset( $_GET['doctor'] ) ? absint( wp_unslash( $_GET['doctor'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'پزشکان', 'medyar-health-clubs' ) . '</h1>';
		self::flash();
		if ( $doctor_id > 0 ) {
			self::render_doctor_detail( $doctor_id );
			echo '</div>';
			return;
		}
		echo MHC_Admin_UI::hint( 'پزشکان تأییدشده و تعلیق‌شده. امتیاز میانگین و تعداد دورهٔ فعال از دادهٔ واقعی خوانده می‌شود.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $view, array( 'all', 'approved', 'suspended' ), true ) ) {
			$view = 'all';
		}
		$status = ( 'all' === $view ) ? array( 'approved', 'suspended' ) : $view;
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pack   = MHC_Doctor_Applications::query(
			array(
				'status'   => $status,
				'search'   => $search,
				'paged'    => $paged,
				'per_page' => 20,
			)
		);
		$base      = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTORS );
		$n_approved  = MHC_Doctor_Applications::count_status( 'approved' );
		$n_suspended = MHC_Doctor_Applications::count_status( 'suspended' );
		$n_all       = $n_approved + $n_suspended;
		echo '<ul class="subsubsub">';
		echo '<li><a href="' . esc_url( add_query_arg( 'view', 'all', $base ) ) . '"' . ( 'all' === $view ? ' class="current"' : '' ) . '>' . esc_html__( 'همه', 'medyar-health-clubs' ) . ' <span class="count">(' . esc_html( (string) $n_all ) . ')</span></a> | </li>';
		echo '<li><a href="' . esc_url( add_query_arg( 'view', 'approved', $base ) ) . '"' . ( 'approved' === $view ? ' class="current"' : '' ) . '>' . esc_html__( 'تأییدشده', 'medyar-health-clubs' ) . ' <span class="count">(' . esc_html( (string) $n_approved ) . ')</span></a> | </li>';
		echo '<li><a href="' . esc_url( add_query_arg( 'view', 'suspended', $base ) ) . '"' . ( 'suspended' === $view ? ' class="current"' : '' ) . '>' . esc_html__( 'تعلیق‌شده', 'medyar-health-clubs' ) . ' <span class="count">(' . esc_html( (string) $n_suspended ) . ')</span></a></li>';
		echo '</ul>';
		echo '<form method="get" style="margin:12px 0">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MHC_Admin_Menu::SLUG_DOCTORS ) . '" />';
		echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '" />';
		echo '<p class="search-box">';
		echo '<label class="screen-reader-text" for="mhc-doc-s">' . esc_html__( 'جست‌وجو', 'medyar-health-clubs' ) . '</label>';
		echo '<input type="search" id="mhc-doc-s" name="s" value="' . esc_attr( $search ) . '" />';
		submit_button( __( 'جست‌وجو', 'medyar-health-clubs' ), '', '', false );
		echo '</p></form>';
		self::table( $pack['rows'], $pack['total'], $paged, 20, $base, $view, $search, true );
		echo '</div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows.
	 */
	private static function table( array $rows, int $total, int $paged, int $per, string $base, string $view, string $search, bool $manage ): void {
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'نام', 'medyar-health-clubs' ) . '</th>';
		echo '<th>' . esc_html__( 'موبایل', 'medyar-health-clubs' ) . '</th>';
		echo '<th>' . esc_html__( 'تخصص', 'medyar-health-clubs' ) . '</th>';
		echo '<th>' . esc_html__( 'شهر', 'medyar-health-clubs' ) . '</th>';
		echo '<th>' . esc_html__( 'وضعیت', 'medyar-health-clubs' ) . '</th>';
		if ( $manage ) {
			echo '<th>' . esc_html__( 'امتیاز', 'medyar-health-clubs' ) . '</th>';
			echo '<th>' . esc_html__( 'دورهٔ فعال', 'medyar-health-clubs' ) . '</th>';
			echo '<th>' . esc_html__( 'در دسترس', 'medyar-health-clubs' ) . '</th>';
			echo '<th>' . esc_html__( 'کد دعوت', 'medyar-health-clubs' ) . '</th>';
		}
		echo '<th>' . esc_html__( 'اقدام', 'medyar-health-clubs' ) . '</th>';
		echo '</tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="' . ( $manage ? '10' : '6' ) . '">' . esc_html__( 'موردی نیست.', 'medyar-health-clubs' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$id    = (int) $row['id'];
			$place = MHC_Doctor_Fields::place_labels( (string) $row['province'], (string) $row['city_id'] );
			$phone = MHC_Sms::user_phone( (int) $row['user_id'] );
			$name  = trim( (string) $row['first_name'] . ' ' . (string) $row['last_name'] );
			$apps_page = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTOR_APPS );
			$docs_page = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTORS );
			$link      = $manage ? add_query_arg( 'doctor', (string) $id, $docs_page ) : add_query_arg( 'doctor', (string) $id, $apps_page );
			echo '<tr>';
			echo '<td><a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a></td>';
			echo '<td dir="ltr">' . ( '' !== $phone ? esc_html( $phone ) : '—' ) . '</td>';
			echo '<td>' . esc_html( (string) $row['specialty'] ) . '</td>';
			echo '<td>' . esc_html( $place[1] ) . '</td>';
			echo '<td>' . esc_html( self::status_label( (string) $row['status'] ) ) . '</td>';
			if ( $manage ) {
				$avg = MHC_Ratings::doctor_avg( $id );
				$act = 0;
				if ( MHC_Migrations::tables_ready() ) {
					global $wpdb;
					$act = (int) $wpdb->get_var(
						$wpdb->prepare(
							'SELECT COUNT(1) FROM ' . MHC_DB::table( 'courses' ) . " WHERE doctor_id=%d AND status NOT IN ('closed','expired','pending_payment')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							$id
						)
					);
				}
				$avg_txt = $avg > 0 ? ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'digits' ) ) ? MNS_Format::digits( number_format( $avg, 1 ) ) : number_format( $avg, 1 ) ) : '—';
				echo '<td>' . esc_html( $avg_txt ) . '</td>';
				echo '<td>' . esc_html( (string) $act ) . '</td>';
				echo '<td>' . esc_html( ! empty( $row['available'] ) ? __( 'بله', 'medyar-health-clubs' ) : __( 'خیر', 'medyar-health-clubs' ) ) . '</td>';
				echo '<td dir="ltr">' . esc_html( (string) ( $row['invite_code'] ?? '' ) ) . '</td>';
			}
			echo '<td>';
			if ( $manage ) {
				echo '<a class="button" href="' . esc_url( $link ) . '">' . esc_html__( 'مشاهده', 'medyar-health-clubs' ) . '</a>';
			} else {
				echo '<a class="button" href="' . esc_url( $link ) . '">' . esc_html__( 'بررسی', 'medyar-health-clubs' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			$args = array();
			if ( '' !== $view ) {
				$args['view'] = $view;
			}
			if ( '' !== $search ) {
				$args['s'] = $search;
			}
			$link = add_query_arg( $args, $base );
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => $link . '%_%',
						'format'    => '&paged=%#%',
						'current'   => $paged,
						'total'     => $pages,
						'prev_text' => '‹',
						'next_text' => '›',
					)
				)
			);
			echo '</div></div>';
		}
	}

	private static function action_form( string $action, int $doctor_id, string $label, string $confirm ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline" data-mhc-confirm="' . esc_attr( $confirm ) . '">';
		wp_nonce_field( 'mhc_doctor_mod' );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		echo '<input type="hidden" name="doctor_id" value="' . esc_attr( (string) $doctor_id ) . '" />';
		submit_button( $label, 'secondary', 'submit', false );
		echo '</form>';
	}

	public static function handle_approve(): void {
		self::guard();
		$id = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		try {
			MHC_Doctor_Applications::approve( $id, get_current_user_id() );
			self::redirect_apps( 'approved', $id );
		} catch ( MNS_Error $e ) {
			self::redirect_apps( 'error', $id, $e->getMessage() );
		}
	}

	public static function handle_reject(): void {
		self::guard();
		$id     = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		$note   = isset( $_POST['reject_note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['reject_note'] ) ) : '';
		$preset = isset( $_POST['reject_preset'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['reject_preset'] ) ) : '';
		if ( '' === trim( $note ) && '' !== $preset && '__other__' !== $preset ) {
			$note = $preset;
		}
		try {
			MHC_Doctor_Applications::reject( $id, get_current_user_id(), $note );
			self::redirect_apps( 'rejected', 0 );
		} catch ( MNS_Error $e ) {
			self::redirect_apps( 'error', $id, $e->getMessage() );
		}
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
		$id = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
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
		try {
			MHC_Doctor_Applications::admin_update( $id, get_current_user_id(), $data, $available );
			self::redirect_doctors( 'saved', '', $id );
		} catch ( MNS_Error $e ) {
			self::redirect_doctors( 'error', $e->getMessage(), $id );
		}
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

	private static function redirect_apps( string $msg, int $doctor_id, string $error = '' ): void {
		$args = array(
			'page'    => MHC_Admin_Menu::SLUG_DOCTOR_APPS,
			'mhc_msg' => $msg,
		);
		if ( $doctor_id > 0 && 'error' === $msg ) {
			$args['doctor'] = $doctor_id;
		}
		if ( '' !== $error ) {
			set_transient( 'mhc_admin_error_' . get_current_user_id(), $error, 60 );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function redirect_doctors( string $msg, string $error = '', int $doctor_id = 0 ): void {
		if ( '' !== $error ) {
			set_transient( 'mhc_admin_error_' . get_current_user_id(), $error, 60 );
		}
		$args = array(
			'page'    => MHC_Admin_Menu::SLUG_DOCTORS,
			'mhc_msg' => $msg,
		);
		if ( $doctor_id > 0 ) {
			$args['doctor'] = $doctor_id;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function render_doctor_detail( int $doctor_id ): void {
		$row = MHC_Doctor_Applications::get( $doctor_id );
		if ( ! $row || ! in_array( (string) $row['status'], array( 'approved', 'suspended' ), true ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'پزشک در فهرست تأییدشده‌ها پیدا نشد.', 'medyar-health-clubs' ) . '</p></div>';
			return;
		}
		$phone       = MHC_Sms::user_phone( (int) $row['user_id'] );
		$reasons     = MHC_Settings::reject_reasons();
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
	}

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
		$t = MHC_DB::table( 'courses' );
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

	private static function flash(): void {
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
		$map = array(
			'approved'   => 'پزشک تأیید شد.',
			'rejected'   => 'درخواست رد شد.',
			'suspended'  => 'پزشک تعلیق شد.',
			'reinstated' => 'پزشک دوباره فعال شد.',
			'saved'      => 'تغییرات پزشک ذخیره شد.',
		);
		if ( isset( $map[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $msg ] ) . '</p></div>';
		}
	}
}
