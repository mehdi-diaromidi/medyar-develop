<?php
/**
 * Admin: nurses list + profile (T-I.1 / T-I.2).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Nurses {

	/** @var MNS_Nurses_Table|null */
	private static $table = null;

	public static function boot(): void {
		add_action( 'admin_post_mns_nurse_approve', array( __CLASS__, 'handle_approve' ) );
		add_action( 'admin_post_mns_nurse_reject', array( __CLASS__, 'handle_reject' ) );
		add_action( 'admin_post_mns_nurse_suspend', array( __CLASS__, 'handle_suspend' ) );
		add_action( 'admin_post_mns_nurse_reinstate', array( __CLASS__, 'handle_reinstate' ) );
		add_action( 'admin_post_mns_nurse_services', array( __CLASS__, 'handle_services' ) );
		add_action( 'admin_post_mns_nurse_bulk_suspend', array( __CLASS__, 'handle_bulk_suspend' ) );
		add_action( 'admin_post_mns_nurse_accepting_off', array( __CLASS__, 'handle_accepting_off' ) );
		add_action( 'admin_post_mns_nurse_note', array( __CLASS__, 'handle_note' ) );
		add_filter( 'set_screen_option_mns_nurses_per_page', array( __CLASS__, 'set_per_page' ), 10, 3 );
		MNS_Admin_Nurse_Add::boot();
		add_action( 'admin_post_mns_nurse_photo_approve', array( __CLASS__, 'handle_photo' ) );
		// After MNS_Admin_Ui strips foreign notices (current_screen, priority 1), so it shows on every admin screen.
		add_action(
			'current_screen',
			static function () {
				add_action( 'admin_notices', array( __CLASS__, 'photo_notice' ) );
			},
			20
		);
	}

	/** WordPress notice for the admin: nurses whose new profile photo waits for approval. */
	public static function photo_notice(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_NURSES ) || ! class_exists( 'MNS_Nurse_Avatar', true ) ) {
			return;
		}
		$ids = MNS_Nurse_Avatar::pending_user_ids();
		// The nurse's own page already shows the photo with its approve / reject buttons.
		$open = isset( $_GET['page'], $_GET['mns_nurse'] ) && MNS_Admin_Menu::SLUG_NURSES === sanitize_key( wp_unslash( $_GET['page'] ) ) ? absint( $_GET['mns_nurse'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ids  = array_values( array_diff( $ids, array( $open ) ) );
		if ( ! $ids ) {
			return;
		}
		$links = array();
		foreach ( array_slice( $ids, 0, 5 ) as $uid ) {
			$u       = get_userdata( $uid );
			$name    = $u ? (string) $u->display_name : '#' . $uid;
			$links[] = '<a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $uid ) ) ) . '">' . esc_html( $name ) . '</a>';
		}
		$more = count( $ids ) > 5 ? ' و ' . esc_html( MNS_Admin_Ui::fa_n( count( $ids ) - 5 ) ) . ' نفر دیگر' : '';
		$text = 1 === count( $ids )
			? 'عکس پروفایل جدید ' . $links[0] . ' منتظر تأیید شماست. تا تأیید نشود، بیماران عکس قبلی را می‌بینند.'
			: esc_html( MNS_Admin_Ui::fa_n( count( $ids ) ) ) . ' پرستار منتظر تأیید عکس پروفایل جدید هستند: ' . implode( '، ', $links ) . $more . '.';
		echo '<div class="notice notice-warning"><p><strong>تأیید عکس پرستار:</strong> ' . $text . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * @param mixed  $status Unused.
	 * @param string $option Option.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	public static function set_per_page( $status, string $option, $value ) {
		return ( 'mns_nurses_per_page' === $option ) ? max( 1, min( 100, (int) $value ) ) : $status;
	}

	public static function load(): void {
		if ( isset( $_GET['mns_nurse'] ) && absint( $_GET['mns_nurse'] ) > 0 ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( isset( $_GET['mns_dl'] ) && 'nurses' === sanitize_key( (string) $_GET['mns_dl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'mns_export_nurses' );
			self::guard();
			MNS_Nurses_Table::stream_filtered_csv( MNS_Nurses_Table::filters_from_request() );
			return;
		}
		add_screen_option(
			'per_page',
			array(
				'label'   => 'تعداد در هر صفحه',
				'default' => 20,
				'option'  => 'mns_nurses_per_page',
			)
		);
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		self::$table = new MNS_Nurses_Table();
		self::$table->process_bulk_action_safe();
	}

	/**
	 * Run a moderation action; a wrong-state / validation error shows a clean message, never a white screen.
	 */
	private static function run( callable $fn ): void {
		try {
			$fn();
		} catch ( MNS_Error $e ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, $e->getMessage(), array(), wp_unslash( $_POST ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'admin_nurse_action_failed', array( 'err' => $e->getMessage() ) );
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, __( 'عملیات ناموفق بود.', 'medyar-nursing-services' ), array(), wp_unslash( $_POST ) );
		}
	}

	private static function guard(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_NURSES ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, 'شما اجازه‌ی این کار را ندارید.' );
		}
	}

	public static function handle_approve(): void {
		self::guard();
		check_admin_referer( 'mns_nurse_mod' );
		$uid = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		self::run(
			static function () use ( $uid ) {
				MNS_Nurse_Applications::approve( $uid, get_current_user_id() );
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'approve', 'nurse', $uid, null, array( 'status' => 'approved' ) );
				}
			}
		);
		$next = isset( $_POST['next_pending'] ) ? absint( $_POST['next_pending'] ) : 0;
		if ( $next > 0 ) {
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'approved', array( 'mns_nurse' => $next, 'tab' => 'review' ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'approved', array( 'mns_nurse' => $uid ) );
	}

	public static function handle_reject(): void {
		self::guard();
		check_admin_referer( 'mns_nurse_mod' );
		$uid  = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$note   = isset( $_POST['reject_note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['reject_note'] ) ) : '';
		$preset = isset( $_POST['reject_preset'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['reject_preset'] ) ) : '';
		if ( '__other__' === $preset ) {
			// Free-text only — reject_note must carry the reason.
		} elseif ( '' === trim( $note ) && '' !== $preset ) {
			$note = $preset;
		}
		if ( '' === trim( $note ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, 'دلیل رد الزامی است.', array( 'mns_nurse' => $uid, 'tab' => 'review' ), wp_unslash( $_POST ) );
		}
		self::run(
			static function () use ( $uid, $note ) {
				MNS_Nurse_Applications::reject( $uid, get_current_user_id(), $note );
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'reject', 'nurse', $uid, null, array( 'note' => $note ) );
				}
				if ( class_exists( 'MNS_Notes', true ) && '' !== trim( $note ) ) {
					MNS_Notes::add( 'nurse', $uid, 'رد عضویت: ' . $note, get_current_user_id() );
				}
			}
		);
		$next = isset( $_POST['next_pending'] ) ? absint( $_POST['next_pending'] ) : 0;
		if ( $next > 0 ) {
			MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'rejected', array( 'mns_nurse' => $next, 'tab' => 'review' ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'rejected', array( 'mns_nurse' => $uid ) );
	}

	public static function handle_suspend(): void {
		self::guard();
		check_admin_referer( 'mns_nurse_mod' );
		$uid    = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$reason = isset( $_POST['suspend_reason'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['suspend_reason'] ) ) : '';
		if ( '' === trim( $reason ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, 'دلیل تعلیق الزامی است.', array( 'mns_nurse' => $uid ), wp_unslash( $_POST ) );
		}
		self::run(
			static function () use ( $uid, $reason ) {
				MNS_Nurse_Applications::suspend( $uid, get_current_user_id() );
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'suspend', 'nurse', $uid, null, array( 'status' => 'suspended', 'reason' => $reason ) );
				}
				if ( class_exists( 'MNS_Notes', true ) ) {
					MNS_Notes::add( 'nurse', $uid, 'تعلیق: ' . $reason, get_current_user_id() );
				}
			}
		);
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'suspended', array( 'mns_nurse' => $uid ) );
	}

	public static function handle_bulk_suspend(): void {
		self::guard();
		check_admin_referer( 'mns_nurse_bulk_suspend' );
		$reason = isset( $_POST['suspend_reason'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['suspend_reason'] ) ) : '';
		if ( '' === trim( $reason ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, 'دلیل تعلیق الزامی است.' );
		}
		$ids = get_transient( 'mns_nurse_bulk_suspend_ids_' . get_current_user_id() );
		$ids = is_array( $ids ) ? array_filter( array_map( 'absint', $ids ) ) : array();
		if ( empty( $ids ) && ! empty( $_POST['nurse_ids_csv'] ) ) {
			$ids = array_filter( array_map( 'absint', explode( ',', (string) wp_unslash( $_POST['nurse_ids_csv'] ) ) ) );
		}
		$ok = 0;
		$fail = 0;
		foreach ( $ids as $uid ) {
			try {
				MNS_Nurse_Applications::suspend( (int) $uid, get_current_user_id() );
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'suspend', 'nurse', (int) $uid, null, array( 'bulk' => 1, 'reason' => $reason ) );
				}
				if ( class_exists( 'MNS_Notes', true ) ) {
					MNS_Notes::add( 'nurse', (int) $uid, 'تعلیق گروهی: ' . $reason, get_current_user_id() );
				}
				$ok++;
			} catch ( \Throwable $e ) {
				$fail++;
			}
		}
		delete_transient( 'mns_nurse_bulk_suspend_ids_' . get_current_user_id() );
		MNS_Admin_Ui::redirect(
			MNS_Admin_Menu::SLUG_NURSES,
			'bulk_suspend',
			array(
				'mns_ok'   => $ok,
				'mns_fail' => $fail,
			)
		);
	}

	public static function handle_reinstate(): void {
		self::guard();
		check_admin_referer( 'mns_nurse_mod' );
		$uid = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		self::run(
			static function () use ( $uid ) {
				MNS_Nurse_Applications::reinstate( $uid, get_current_user_id() );
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'reinstate', 'nurse', $uid, null, array( 'status' => 'approved' ) );
				}
			}
		);
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'reinstated', array( 'mns_nurse' => $uid ) );
	}

	public static function handle_accepting_off(): void {
		self::guard();
		check_admin_referer( 'mns_nurse_mod' );
		$uid    = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$reason = isset( $_POST['accepting_reason'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['accepting_reason'] ) ) : '';
		if ( '' === trim( $reason ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, 'دلیل خاموش‌کردن پذیرش الزامی است.', array( 'mns_nurse' => $uid ), wp_unslash( $_POST ) );
		}
		self::run(
			static function () use ( $uid, $reason ) {
				global $wpdb;
				$updated = $wpdb->update(
					MNS_DB::table( 'nurses' ),
					array( 'accepting' => 0 ),
					array(
						'user_id' => $uid,
						'status'  => 'approved',
					),
					array( '%d' ),
					array( '%d', '%s' )
				);
				if ( false === $updated || 0 === (int) $updated ) {
					throw MNS_Error::validation( 'پرستار تأییدشده یافت نشد یا پذیرش از قبل خاموش است.' );
				}
				if ( class_exists( 'MNS_Audit', true ) ) {
					MNS_Audit::log( 'accepting_off', 'nurse', $uid, array( 'accepting' => 1 ), array( 'accepting' => 0, 'reason' => $reason ) );
				}
				if ( class_exists( 'MNS_Notes', true ) ) {
					MNS_Notes::add( 'nurse', $uid, 'خاموش‌کردن پذیرش: ' . $reason, get_current_user_id() );
				}
			}
		);
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'saved', array( 'mns_nurse' => $uid ) );
	}

	public static function handle_note(): void {
		self::guard();
		check_admin_referer( 'mns_nurse_mod' );
		$uid  = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['note'] ) ) : '';
		if ( '' === trim( $note ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_NURSES, 'متن یادداشت خالی است.', array( 'mns_nurse' => $uid ), wp_unslash( $_POST ) );
		}
		if ( class_exists( 'MNS_Notes', true ) ) {
			MNS_Notes::add( 'nurse', $uid, $note, get_current_user_id() );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'saved', array( 'mns_nurse' => $uid, 'tab' => 'notes' ) );
	}

	public static function handle_services(): void {
		self::guard();
		check_admin_referer( 'mns_nurse_mod' );
		$uid = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$ids = isset( $_POST['service_ids'] ) && is_array( $_POST['service_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['service_ids'] ) ) : array();
		global $wpdb;
		$wpdb->delete( MNS_DB::table( 'nurse_services' ), array( 'nurse_id' => $uid ), array( '%d' ) );
		foreach ( $ids as $sid ) {
			if ( $sid > 0 ) {
				$wpdb->replace(
					MNS_DB::table( 'nurse_services' ),
					array(
						'nurse_id'   => $uid,
						'service_id' => $sid,
					),
					array( '%d', '%d' )
				);
			}
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'services', 'nurse', $uid, null, array( 'service_ids' => array_values( array_filter( $ids ) ) ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'saved', array( 'mns_nurse' => $uid, 'tab' => 'coverage' ) );
	}

	public static function handle_photo(): void {
		self::guard();
		check_admin_referer( 'mns_nurse_mod' );
		$uid     = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$approve = ! isset( $_POST['photo_reject'] );
		$done    = $approve ? MNS_Nurse_Avatar::approve( $uid ) : MNS_Nurse_Avatar::reject( $uid );
		if ( $done && class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( $approve ? 'photo_approve' : 'photo_reject', 'nurse', $uid, null, array( 'photo_approved' => $approve ? 1 : 0 ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_NURSES, 'saved', array( 'mns_nurse' => $uid ) );
	}

	public static function render(): void {
		self::guard();
		if ( ! MNS_Migrations::tables_ready() ) {
			MNS_Admin_Ui::header( 'عضویت پرستاران' );
			echo '<div class="notice notice-warning inline"><p>ابتدا migration دیتابیس را از Tools → وضعیت دیتابیس MNS اجرا کنید.</p></div>';
			MNS_Admin_Ui::footer();
			return;
		}
		MNS_Services_Seed::ensure_slice1();

		if ( ! empty( $_GET['mns_add'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			MNS_Admin_Nurse_Add::render();
			return;
		}

		$detail = isset( $_GET['mns_nurse'] ) ? absint( $_GET['mns_nurse'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $detail > 0 ) {
			self::render_detail( $detail );
			return;
		}

		if ( ! empty( $_GET['mns_bulk_suspend'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::render_bulk_suspend_form();
			return;
		}

		if ( ! self::$table ) {
			self::$table = new MNS_Nurses_Table();
		}
		self::$table->prepare_items();
		$counts = class_exists( 'MNS_Admin_Stats', true ) ? MNS_Admin_Stats::nurse_view_counts() : array();

		MNS_Admin_Ui::header( 'عضویت پرستاران', array( array( 'label' => 'افزودن پرستار', 'url' => MNS_Admin_Nurse_Add::url() ) ) );
		self::render_flash();
		// Summary cards removed: the status views below already show the same counts.
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="mns-nurses" />';
		self::$table->views();
		self::$table->search_box( 'جستجوی نام / موبایل / کد ملی / نظام', 'mns-nurse' );
		self::$table->display();
		echo '</form>';
		MNS_Admin_Ui::footer();
	}

	private static function render_flash(): void {
		$msg = isset( $_GET['mns_msg'] ) ? sanitize_key( (string) $_GET['mns_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'bulk_approve' === $msg ) {
			$pack = get_transient( 'mns_nurse_bulk_result_' . get_current_user_id() );
			delete_transient( 'mns_nurse_bulk_result_' . get_current_user_id() );
			if ( is_array( $pack ) ) {
				echo '<div class="notice notice-info is-dismissible"><p>';
				echo esc_html(
					sprintf(
						'تأیید گروهی: موفق %1$s · ردشده (غیرpending) %2$s · خطا %3$s',
						MNS_Admin_Ui::fa_n( (int) ( $pack['ok'] ?? 0 ) ),
						MNS_Admin_Ui::fa_n( (int) ( $pack['skip'] ?? 0 ) ),
						MNS_Admin_Ui::fa_n( (int) ( $pack['fail'] ?? 0 ) )
					)
				);
				echo '</p></div>';
			}
		}
	}

	private static function render_bulk_suspend_form(): void {
		$ids = get_transient( 'mns_nurse_bulk_suspend_ids_' . get_current_user_id() );
		$ids = is_array( $ids ) ? array_filter( array_map( 'absint', $ids ) ) : array();
		MNS_Admin_Ui::header(
			'تعلیق گروهی',
			array( array( 'label' => 'بازگشت', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES ) ) )
		);
		if ( empty( $ids ) ) {
			echo '<div class="notice notice-error"><p>هیچ پرستاری برای تعلیق انتخاب نشده است.</p></div>';
			MNS_Admin_Ui::footer();
			return;
		}
		echo '<div class="mns-settle"><div class="postbox mns-box"><div class="postbox-header"><h2>تعلیق گروهی</h2></div><div class="inside">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mns_nurse_bulk_suspend' );
		echo '<input type="hidden" name="action" value="mns_nurse_bulk_suspend" />';
		echo '<input type="hidden" name="nurse_ids_csv" value="' . esc_attr( implode( ',', $ids ) ) . '" />';
		echo '<div class="mns-summary"><div class="mns-summary__item"><span class="mns-muted">تعداد انتخاب‌شده</span><strong>' . esc_html( MNS_Admin_Ui::fa_n( count( $ids ) ) ) . '</strong></div></div>';
		echo '<label class="mns-label" for="suspend_reason">دلیل تعلیق (اجباری)</label>';
		echo '<textarea name="suspend_reason" id="suspend_reason" required rows="3" class="large-text"></textarea>';
		echo '<p class="mns-form-actions">';
		submit_button( 'تعلیق همه', 'delete', 'submit', false, array( 'data-mns-confirm' => 'پرستاران انتخاب‌شده تعلیق شوند؟' ) );
		echo '</p></form></div></div></div>';
		MNS_Admin_Ui::footer();
	}

	private static function render_detail( int $user_id ): void {
		$row = MNS_Nurse_Access::nurse_row( $user_id );
		if ( ! $row ) {
			MNS_Admin_Ui::header( 'عضویت پرستاران' );
			echo '<div class="notice notice-error inline"><p>یافت نشد.</p></div>';
			MNS_Admin_Ui::footer();
			return;
		}
		$view = MNS_PLUGIN_DIR . 'admin/views/nurse-360.php';
		if ( is_readable( $view ) ) {
			require $view;
			return;
		}
		MNS_Admin_Ui::header( 'پرستار' );
		echo '<div class="notice notice-error"><p>ویوی پروفایل یافت نشد.</p></div>';
		MNS_Admin_Ui::footer();
	}
}
