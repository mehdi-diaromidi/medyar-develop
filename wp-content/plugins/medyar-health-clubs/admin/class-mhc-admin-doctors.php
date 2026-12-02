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
		add_action( 'admin_post_mhc_doctor_dev_reset_rejected', array( __CLASS__, 'handle_dev_reset_rejected' ) );
	}

	/**
	 * True only on develop while SMS stays log_only (retest harness).
	 */
	public static function allow_dev_reset(): bool {
		if ( 'log_only' !== (string) MHC_Settings::get( 'sms_mode' ) ) {
			return false;
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) && false !== strpos( $host, 'develop.' );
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
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'پزشکان', 'medyar-health-clubs' ) . '</h1>';
		self::flash();
		echo MHC_Admin_UI::hint( 'پزشکان تأییدشده و تعلیق‌شده. امتیاز و دورهٔ فعال در فازهای بعد پر می‌شود.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
			echo '<th>' . esc_html__( 'کد دعوت', 'medyar-health-clubs' ) . '</th>';
		}
		echo '<th>' . esc_html__( 'اقدام', 'medyar-health-clubs' ) . '</th>';
		echo '</tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="' . ( $manage ? '9' : '6' ) . '">' . esc_html__( 'موردی نیست.', 'medyar-health-clubs' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$id    = (int) $row['id'];
			$place = MHC_Doctor_Fields::place_labels( (string) $row['province'], (string) $row['city_id'] );
			$phone = MHC_Sms::user_phone( (int) $row['user_id'] );
			$name  = trim( (string) $row['first_name'] . ' ' . (string) $row['last_name'] );
			$link  = add_query_arg( 'doctor', (string) $id, admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTOR_APPS ) );
			echo '<tr>';
			echo '<td><a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a></td>';
			echo '<td dir="ltr">' . ( '' !== $phone ? esc_html( $phone ) : '—' ) . '</td>';
			echo '<td>' . esc_html( (string) $row['specialty'] ) . '</td>';
			echo '<td>' . esc_html( $place[1] ) . '</td>';
			echo '<td>' . esc_html( self::status_label( (string) $row['status'] ) ) . '</td>';
			if ( $manage ) {
				echo '<td>—</td><td>—</td>';
				echo '<td dir="ltr">' . esc_html( (string) ( $row['invite_code'] ?? '' ) ) . '</td>';
			}
			echo '<td>';
			if ( $manage && 'approved' === (string) $row['status'] ) {
				self::action_form( 'mhc_doctor_suspend', $id, __( 'تعلیق', 'medyar-health-clubs' ), __( 'این پزشک تعلیق شود؟', 'medyar-health-clubs' ) );
			} elseif ( $manage && 'suspended' === (string) $row['status'] ) {
				self::action_form( 'mhc_doctor_reinstate', $id, __( 'فعال‌سازی', 'medyar-health-clubs' ), __( 'این پزشک دوباره فعال شود؟', 'medyar-health-clubs' ) );
			} else {
				echo '<a class="button" href="' . esc_url( $link ) . '">' . esc_html__( 'بررسی', 'medyar-health-clubs' ) . '</a>';
			}
			if ( $manage && self::allow_dev_reset() && in_array( (string) $row['status'], array( 'approved', 'suspended', 'pending' ), true ) ) {
				echo ' ';
				self::action_form( 'mhc_doctor_dev_reset_rejected', $id, 'بازنشانی آزمایشی→رد', 'فقط تست: وضعیت رد شود؟' );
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
		$id = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		try {
			MHC_Doctor_Applications::suspend( $id, get_current_user_id() );
			self::redirect_doctors( 'suspended' );
		} catch ( MNS_Error $e ) {
			self::redirect_doctors( 'error', $e->getMessage() );
		}
	}

	public static function handle_reinstate(): void {
		self::guard();
		$id = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		try {
			MHC_Doctor_Applications::reinstate( $id, get_current_user_id() );
			self::redirect_doctors( 'reinstated' );
		} catch ( MNS_Error $e ) {
			self::redirect_doctors( 'error', $e->getMessage() );
		}
	}

	public static function handle_dev_reset_rejected(): void {
		self::guard();
		if ( ! self::allow_dev_reset() ) {
			wp_die( esc_html__( 'بازنشانی آزمایشی فقط روی develop با sms_mode=log_only مجاز است.', 'medyar-health-clubs' ) );
		}
		$id = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		try {
			MHC_Doctor_Applications::force_rejected_retest( $id, get_current_user_id(), 'بازنشانی آزمایشی برای تست اعتبارسنجی' );
			self::redirect_doctors( 'rejected' );
		} catch ( MNS_Error $e ) {
			self::redirect_doctors( 'error', $e->getMessage() );
		}
	}

	private static function guard(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این کار را ندارید.', 'medyar-health-clubs' ) );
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

	private static function redirect_doctors( string $msg, string $error = '' ): void {
		if ( '' !== $error ) {
			set_transient( 'mhc_admin_error_' . get_current_user_id(), $error, 60 );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => MHC_Admin_Menu::SLUG_DOCTORS,
					'mhc_msg' => $msg,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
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
		);
		if ( isset( $map[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $msg ] ) . '</p></div>';
		}
	}
}
