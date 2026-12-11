<?php
/**
 * Admin settings — tabbed (general, schedule, assign, SMS, texts, lists, health).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Settings {

	/**
	 * @return array<string,string>
	 */
	private static function tabs(): array {
		return array(
			'general'  => 'عمومی و قیمت',
			'schedule' => 'زمان‌بندی پایش',
			'assign'   => 'تخصیص',
			'sms'      => 'پیامک‌ها',
			'coupons'  => 'کد تخفیف',
			'texts'    => 'متن‌ها',
			'lists'    => 'فهرست‌ها',
			'health'   => 'سلامت',
		);
	}

	public static function boot(): void {
		add_action( 'admin_post_mhc_settings_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mhc_sms_test', array( __CLASS__, 'handle_sms_test' ) );
	}

	public static function handle_save(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی این کار را ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_settings_save' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['tab'] ) ) : 'general';
		$tabs = self::tabs();
		if ( ! isset( $tabs[ $tab ] ) || 'health' === $tab || 'coupons' === $tab ) {
			self::redirect_tab( 'health' );
			return;
		}
		if ( 'sms' === $tab ) {
			self::save_sms();
			return;
		}
		if ( 'general' === $tab ) {
			self::save_general();
			return;
		}
		if ( 'schedule' === $tab ) {
			self::save_schedule();
			return;
		}
		if ( 'assign' === $tab ) {
			self::save_assign();
			return;
		}
		if ( 'texts' === $tab ) {
			self::save_texts();
			return;
		}
		if ( 'lists' === $tab ) {
			self::save_lists();
			return;
		}
		self::redirect_tab( 'general' );
	}

	private static function save_general(): void {
		$before = MHC_Settings::all();
		$price  = isset( $_POST['mhc_price'] ) ? absint( wp_unslash( $_POST['mhc_price'] ) ) : (int) MHC_Settings::get( 'price' );
		$share  = isset( $_POST['mhc_doctor_share_percent'] ) ? absint( wp_unslash( $_POST['mhc_doctor_share_percent'] ) ) : (int) MHC_Settings::get( 'doctor_share_percent' );
		if ( $share > 100 ) {
			$share = 100;
		}
		$pay_test = isset( $_POST['mhc_payment_test_mode'] ) ? 1 : 0;
		MHC_Settings::update_many(
			array(
				'price'                => $price,
				'doctor_share_percent' => $share,
				'payment_test_mode'    => $pay_test,
			)
		);
		MHC_Audit::log(
			'settings_save',
			'setting',
			0,
			array(
				'price'                => $before['price'] ?? null,
				'doctor_share_percent' => $before['doctor_share_percent'] ?? null,
				'payment_test_mode'    => $before['payment_test_mode'] ?? null,
			),
			array(
				'price'                => $price,
				'doctor_share_percent' => $share,
				'payment_test_mode'    => $pay_test,
			)
		);
		self::redirect_tab( 'general' );
	}

	private static function save_schedule(): void {
		$from = isset( $_POST['mhc_start_hour_from'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['mhc_start_hour_from'] ) ) : '06:00';
		$to   = isset( $_POST['mhc_start_hour_to'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['mhc_start_hour_to'] ) ) : '10:00';
		$from = self::normalize_hhmm( $from, '06:00' );
		$to   = self::normalize_hhmm( $to, '10:00' );
		$offsets = self::parse_offsets_post();
		$window  = isset( $_POST['mhc_window_minutes'] ) ? absint( wp_unslash( $_POST['mhc_window_minutes'] ) ) : (int) MHC_Settings::get( 'window_minutes' );
		$window  = max( 5, $window );
		$p2_days = isset( $_POST['mhc_phase2_reminder_days'] ) ? absint( wp_unslash( $_POST['mhc_phase2_reminder_days'] ) ) : (int) MHC_Settings::get( 'phase2_reminder_days' );
		$p2_days = max( 1, $p2_days );
		MHC_Settings::update_many(
			array(
				'start_hour_from'      => $from,
				'start_hour_to'        => $to,
				'offsets'              => $offsets,
				'window_minutes'       => $window,
				'phase2_reminder_days' => $p2_days,
			)
		);
		MHC_Audit::log( 'settings_schedule', 'setting', 0, null, array( 'window_minutes' => $window ) );
		self::redirect_tab( 'schedule' );
	}

	private static function save_assign(): void {
		$assign = isset( $_POST['mhc_assignment_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['mhc_assignment_mode'] ) ) : 'manual';
		if ( ! in_array( $assign, array( 'manual', 'auto' ), true ) ) {
			$assign = 'manual';
		}
		$invite_days = isset( $_POST['mhc_invite_valid_days'] ) ? absint( wp_unslash( $_POST['mhc_invite_valid_days'] ) ) : (int) MHC_Settings::get( 'invite_valid_days' );
		$invite_days = max( 1, $invite_days );
		$sms_limit   = isset( $_POST['mhc_invite_sms_daily_limit'] ) ? absint( wp_unslash( $_POST['mhc_invite_sms_daily_limit'] ) ) : (int) MHC_Settings::get( 'invite_sms_daily_limit' );
		$sms_limit   = max( 1, $sms_limit );
		$review_days = isset( $_POST['mhc_review_after_auto_days'] ) ? absint( wp_unslash( $_POST['mhc_review_after_auto_days'] ) ) : (int) MHC_Settings::get( 'review_after_auto_days' );
		$review_days = max( 1, $review_days );
		MHC_Settings::update_many(
			array(
				'assignment_mode'        => $assign,
				'invite_valid_days'      => $invite_days,
				'invite_sms_daily_limit' => $sms_limit,
				'review_after_auto_days' => $review_days,
			)
		);
		MHC_Audit::log( 'settings_assign', 'setting', 0, null, array( 'assignment_mode' => $assign ) );
		self::redirect_tab( 'assign' );
	}

	private static function save_texts(): void {
		$patient_rules = isset( $_POST['mhc_rules_text'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['mhc_rules_text'] ) ) : (string) MHC_Settings::get( 'rules_text' );
		$rules         = isset( $_POST['mhc_doctor_rules_text'] ) ? wp_kses_post( wp_unslash( (string) $_POST['mhc_doctor_rules_text'] ) ) : (string) MHC_Settings::get( 'doctor_rules_text' );
		$prev_patient  = (string) MHC_Settings::get( 'rules_text' );
		$patient_ver   = (string) MHC_Settings::get( 'rules_version' );
		if ( $prev_patient !== $patient_rules ) {
			$patient_ver = (string) ( max( 1, (int) $patient_ver ) + 1 );
		}
		$prev_rules = (string) MHC_Settings::get( 'doctor_rules_text' );
		$rules_ver  = (string) MHC_Settings::get( 'doctor_rules_version' );
		if ( $prev_rules !== $rules ) {
			$rules_ver = (string) ( max( 1, (int) $rules_ver ) + 1 );
		}
		MHC_Settings::update_many(
			array(
				'rules_text'           => $patient_rules,
				'rules_version'        => $patient_ver,
				'doctor_rules_text'    => $rules,
				'doctor_rules_version' => $rules_ver,
			)
		);
		MHC_Audit::log( 'settings_texts', 'setting', 0, null, array( 'rules_version' => $patient_ver, 'doctor_rules_version' => $rules_ver ) );
		self::redirect_tab( 'texts' );
	}

	private static function save_lists(): void {
		$reasons = self::lines_from_post( 'mhc_doctor_reject_reasons' );
		if ( ! $reasons ) {
			$reasons = MHC_Settings::reject_reasons();
		}
		$specs = self::lines_from_post( 'mhc_specialties' );
		if ( ! $specs ) {
			$specs = MHC_Settings::specialties();
		}
		$ins = self::lines_from_post( 'mhc_insurances' );
		if ( ! $ins ) {
			$ins = MHC_Settings::insurances();
		}
		$ins_x = self::lines_from_post( 'mhc_insurances_extra' );
		if ( ! $ins_x ) {
			$ins_x = MHC_Settings::insurances_extra();
		}
		MHC_Settings::update_many(
			array(
				'doctor_reject_reasons' => $reasons,
				'specialties'           => $specs,
				'insurances'            => $ins,
				'insurances_extra'      => $ins_x,
			)
		);
		MHC_Audit::log( 'settings_lists', 'setting', 0, null, array( 'specialties' => count( $specs ) ) );
		self::redirect_tab( 'lists' );
	}

	private static function save_sms(): void {
		$sms_mode = isset( $_POST['mhc_sms_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['mhc_sms_mode'] ) ) : 'log_only';
		if ( ! in_array( $sms_mode, array( 'log_only', 'live' ), true ) ) {
			$sms_mode = 'log_only';
		}
		$posted = isset( $_POST['mhc_sms'] ) && is_array( $_POST['mhc_sms'] ) ? wp_unslash( $_POST['mhc_sms'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$sms    = array();
		foreach ( MHC_Sms::events() as $event => $meta ) {
			$row = isset( $posted[ $event ] ) && is_array( $posted[ $event ] ) ? $posted[ $event ] : array();
			$text    = isset( $row['text'] ) ? sanitize_textarea_field( (string) $row['text'] ) : '';
			$pattern = isset( $row['pattern'] ) ? sanitize_text_field( (string) $row['pattern'] ) : '';
			$before  = MHC_Sms::config( $event );
			// A pattern keeps the text it was built from; a code typed in by hand goes with the text on screen.
			$sms[ $event ] = array(
				'enabled'      => empty( $row['enabled'] ) ? 0 : 1,
				'text'         => $text,
				'pattern'      => $pattern,
				'pattern_text' => '' === $pattern ? '' : ( $pattern === $before['pattern'] ? MHC_Sms::without_admin_head( $before['pattern_text'] ) : $text ),
			);
			unset( $meta );
		}
		$phones = array();
		if ( isset( $_POST['mhc_admin_ids'] ) && is_array( $_POST['mhc_admin_ids'] ) ) {
			foreach ( wp_unslash( $_POST['mhc_admin_ids'] ) as $id ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$uid = absint( $id );
				if ( $uid > 0 ) {
					$phones[] = (string) $uid;
				}
			}
		}
		$extra = isset( $_POST['mhc_admin_extra'] ) ? (string) wp_unslash( $_POST['mhc_admin_extra'] ) : '';
		foreach ( preg_split( '/\r\n|\r|\n/', $extra ) as $line ) {
			$line = trim( (string) $line );
			$norm = MHC_Sms::normalize_phone( $line );
			if ( '' !== $norm ) {
				$phones[] = $norm;
			}
		}
		MHC_Settings::update_many(
			array(
				'sms_mode'     => $sms_mode,
				'sms'          => $sms,
				'admin_phones' => array_values( array_unique( $phones ) ),
			)
		);
		MHC_Audit::log( 'settings_sms', 'setting', 0, null, array( 'events' => array_keys( $sms ), 'sms_mode' => $sms_mode ) );
		self::redirect_tab( 'sms' );
	}

	public static function handle_sms_test(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی این کار را ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_sms_test' );
		$event = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( (string) $_POST['event'] ) ) : '';
		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['phone'] ) ) : '';
		$result = MHC_Sms::test_send( $event, $phone );
		set_transient( 'mhc_sms_test_' . get_current_user_id(), $result, 60 );
		self::redirect_tab( 'sms' );
	}

	private static function redirect_tab( string $tab ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => MHC_Admin_Menu::SLUG_SETTINGS,
					'tab'     => $tab,
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * @return array<int,string>
	 */
	private static function lines_from_post( string $key ): array {
		$raw = isset( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = sanitize_text_field( trim( (string) $line ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	private static function normalize_hhmm( string $raw, string $fallback ): string {
		$raw = trim( $raw );
		if ( preg_match( '/^(\d{1,2}):(\d{2})$/', $raw, $m ) ) {
			$h = max( 0, min( 23, (int) $m[1] ) );
			$mi = max( 0, min( 59, (int) $m[2] ) );
			return sprintf( '%02d:%02d', $h, $mi );
		}
		return $fallback;
	}

	/**
	 * @return array<int,int>
	 */
	private static function parse_offsets_post(): array {
		$raw = isset( $_POST['mhc_offsets'] ) ? (string) wp_unslash( $_POST['mhc_offsets'] ) : '';
		$out = array();
		foreach ( preg_split( '/[,،\s]+/u', trim( $raw ) ) as $part ) {
			$part = trim( (string) $part );
			if ( '' === $part ) {
				continue;
			}
			if ( class_exists( 'MNS_Format', false ) ) {
				$part = MNS_Format::to_latin_digits( $part );
			}
			$n = (int) $part;
			if ( $n >= 0 && ! in_array( $n, $out, true ) ) {
				$out[] = $n;
			}
		}
		if ( ! $out ) {
			$defaults = MHC_Settings::defaults();
			$fallback = $defaults['offsets'] ?? array( 0, 4, 8, 14 );
			return is_array( $fallback ) ? array_map( 'intval', $fallback ) : array( 0, 4, 8, 14 );
		}
		sort( $out );
		return $out;
	}

	public static function render_page(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازه‌ی این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = self::tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'general';
		}
		$ok   = isset( $_GET['updated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_SETTINGS );

		MHC_Admin_Doctors::header( 'تنظیمات' );
		if ( $ok ) {
			echo '<div class="notice notice-success inline is-dismissible"><p>تنظیمات ذخیره شد.</p></div>';
		}
		echo '<nav class="nav-tab-wrapper wp-clearfix mns-tabs mns-tabs--compact" aria-label="بخش‌های تنظیمات">';
		foreach ( $tabs as $key => $label ) {
			$active = $tab === $key;
			echo '<a class="nav-tab' . ( $active ? ' nav-tab-active' : '' ) . '"' . ( $active ? ' aria-current="page"' : '' ) . ' href="' . esc_url( add_query_arg( 'tab', $key, $base ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		echo '<div class="mns-set mns-tab-body"><div class="mns-set__main">';
		switch ( $tab ) {
			case 'sms':
				self::render_sms_tab();
				break;
			case 'schedule':
				self::render_schedule_tab();
				break;
			case 'assign':
				self::render_assign_tab();
				break;
			case 'texts':
				self::render_texts_tab();
				break;
			case 'lists':
				self::render_lists_tab();
				break;
			case 'health':
				self::render_health_tab();
				break;
			case 'coupons':
				MHC_Admin_Coupons::render();
				break;
			default:
				self::render_general_tab();
		}
		echo '</div><aside class="mns-set__side">';
		self::render_checks( $tab );
		if ( 'sms' === $tab ) {
			self::render_sms_test();
		}
		self::render_history_panel();
		echo '</aside></div>';
		MHC_Admin_Doctors::footer();
	}

	/* ------------------------------------------------------------------ shared pieces (nurse settings markup) */

	private static function form_open( string $tab ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mhc_settings_save' );
		echo '<input type="hidden" name="action" value="mhc_settings_save" />';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
	}

	private static function form_close(): void {
		submit_button( 'ذخیره تنظیمات' );
		echo '</form>';
	}

	private static function card_start( string $title, string $lead ): void {
		echo '<section class="mns-set-card"><h2 class="title">' . esc_html( $title ) . '</h2>';
		if ( '' !== $lead ) {
			echo '<p class="mns-set-card__lead">' . esc_html( $lead ) . '</p>';
		}
	}

	private static function card_end(): void {
		echo '</section>';
	}

	/**
	 * @param int $n 0 = no number.
	 */
	private static function block_open( int $n, string $title, string $hint = '' ): void {
		echo '<div class="mns-set-block">';
		if ( '' !== $title ) {
			echo '<h3 class="mns-set-block__title">' . esc_html( ( $n > 0 ? MHC_Admin_Doctors::fa( $n ) . '. ' : '' ) . $title ) . '</h3>';
		}
		if ( '' !== $hint ) {
			echo '<p class="description mns-set-block__hint">' . esc_html( $hint ) . '</p>';
		}
		echo '<table class="form-table" role="presentation"><tbody>';
	}

	private static function block_close(): void {
		echo '</tbody></table></div>';
	}

	/** Side box «وضعیت»: is what this tab controls in working order? */
	private static function render_checks( string $tab ): void {
		$checks = array();
		if ( 'general' === $tab ) {
			$price    = (int) MHC_Settings::get( 'price' );
			$share    = (int) MHC_Settings::get( 'doctor_share_percent' );
			$ptest    = (bool) MHC_Settings::get( 'payment_test_mode' );
			$checks[] = array( $price > 0, $price > 0 ? 'مبلغ دوره ' . MHC_Admin_Doctors::fa( $price ) . ' تومان است.' : 'مبلغ دوره صفر است.' );
			$checks[] = array( $share > 0 && $share < 100, 'سهم پزشک ' . MHC_Admin_Doctors::fa( $share ) . '٪ است.' );
			$checks[] = array( ! $ptest, $ptest ? 'پرداخت آزمایشی روشن است.' : 'پرداخت آزمایشی خاموش است.' );
		} elseif ( 'schedule' === $tab ) {
			$offsets  = (array) MHC_Settings::get( 'offsets' );
			$checks[] = array( count( $offsets ) > 0, MHC_Admin_Doctors::fa( count( $offsets ) ) . ' روز پایش در هر دوره.' );
			$checks[] = array( true, 'ساعت شروع از ' . (string) MHC_Settings::get( 'start_hour_from' ) . ' تا ' . (string) MHC_Settings::get( 'start_hour_to' ) . '.' );
		} elseif ( 'assign' === $tab ) {
			$auto     = 'auto' === (string) MHC_Settings::get( 'assignment_mode' );
			$avail    = class_exists( 'MHC_Doctors_Table' ) ? (int) ( MHC_Doctors_Table::view_counts()['available'] ?? 0 ) : 0;
			$checks[] = array( true, $auto ? 'تخصیص پزشک خودکار است.' : 'تخصیص دستی است؛ دوره‌ها در صفحه‌ی «صف تخصیص» منتظر می‌مانند.' );
			$checks[] = array( $avail > 0, $avail > 0 ? MHC_Admin_Doctors::fa( $avail ) . ' پزشک پذیرش بیمار را روشن دارند.' : 'هیچ پزشکی پذیرش بیمار را روشن ندارد.' );
		} elseif ( 'coupons' === $tab && MHC_Coupons::ready() ) {
			$all      = MHC_Coupons::all();
			$on       = count( array_filter( $all, static function ( $c ) { return 'فعال' === MHC_Coupons::state( $c ); } ) );
			$used     = array_sum( array_map( 'intval', array_column( $all, 'used' ) ) );
			$given    = array_sum( array_map( 'intval', array_column( $all, 'given' ) ) );
			$sms      = MHC_Sms::config( 'patient_coupon' );
			$checks[] = array( $on > 0, MHC_Admin_Doctors::fa( $on ) . ' کد قابل استفاده از ' . MHC_Admin_Doctors::fa( count( $all ) ) . ' کد.' );
			$checks[] = array( true, MHC_Admin_Doctors::fa( $used ) . ' بار استفاده، جمعاً ' . MNS_Format::toman( $given ) . ' تخفیف.' );
			$checks[] = array( ! empty( $sms['enabled'] ), ! empty( $sms['enabled'] ) ? 'پیامک «کد تخفیف» روشن است.' : 'پیامک «کد تخفیف» خاموش است.' );
		} elseif ( 'texts' === $tab ) {
			$p        = '' !== trim( (string) MHC_Settings::get( 'rules_text' ) );
			$d        = '' !== trim( (string) MHC_Settings::get( 'doctor_rules_text' ) );
			$checks[] = array( true, $p ? 'متن قوانین بیمار نوشته شده است.' : 'متن پیش‌فرض قوانین بیمار استفاده می‌شود.' );
			$checks[] = array( $d, $d ? 'متن قوانین پزشکان نوشته شده است.' : 'متن قوانین پزشکان خالی است.' );
		} elseif ( 'lists' === $tab ) {
			$checks[] = array( count( MHC_Settings::specialties() ) > 0, MHC_Admin_Doctors::fa( count( MHC_Settings::specialties() ) ) . ' تخصص در فهرست.' );
			$checks[] = array( count( MHC_Settings::insurances() ) > 0, MHC_Admin_Doctors::fa( count( MHC_Settings::insurances() ) ) . ' بیمه‌ی پایه و ' . MHC_Admin_Doctors::fa( count( MHC_Settings::insurances_extra() ) ) . ' بیمه‌ی تکمیلی.' );
			$checks[] = array( count( MHC_Settings::reject_reasons() ) > 0, MHC_Admin_Doctors::fa( count( MHC_Settings::reject_reasons() ) ) . ' دلیل آماده‌ی رد.' );
		} elseif ( 'sms' === $tab ) {
			$live     = 'live' === (string) MHC_Settings::get( 'sms_mode' );
			$msq      = class_exists( 'MSQ_Client', false ) && is_callable( array( 'MSQ_Client', 'is_ready' ) ) && MSQ_Client::is_ready();
			$admins   = array_filter( (array) MHC_Settings::get( 'admin_phones' ) );
			$checks[] = array( $live, $live ? 'پیامک‌ها واقعاً ارسال می‌شوند.' : 'فقط لاگ؛ پیامک واقعی نمی‌رود.' );
			$checks[] = array( $msq, $msq ? 'صف پیامک مدیار در دسترس است.' : 'صف پیامک مدیار در دسترس نیست.' );
			$checks[] = array( ! empty( $admins ), $admins ? 'گیرندگان مدیر انتخاب شده‌اند.' : 'گیرنده‌ای برای پیامک مدیر انتخاب نشده است.' );
		}
		if ( ! $checks ) {
			return;
		}
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>وضعیت</h2></div><div class="inside"><ul class="mns-set-checks">';
		foreach ( $checks as $check ) {
			echo '<li class="' . ( $check[0] ? 'is-ok' : 'is-bad' ) . '"><span class="dashicons ' . ( $check[0] ? 'dashicons-yes-alt' : 'dashicons-warning' ) . '" aria-hidden="true"></span><span>' . esc_html( $check[1] ) . '</span></li>';
		}
		echo '</ul></div></div>';
	}

	/** Side box «آخرین تغییرات» (club audit, settings only). */
	private static function render_history_panel(): void {
		$rows = array();
		if ( MHC_Migrations::tables_ready() ) {
			global $wpdb;
			$t    = MHC_DB::table( 'audit' );
			$rows = $wpdb->get_results( "SELECT actor_id, action, created_at FROM {$t} WHERE object_type = 'setting' ORDER BY id DESC LIMIT 5", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$names = array(
			'settings_save'     => 'عمومی و قیمت',
			'settings_schedule' => 'زمان‌بندی پایش',
			'settings_assign'   => 'تخصیص',
			'settings_texts'    => 'متن‌ها',
			'settings_lists'    => 'فهرست‌ها',
			'settings_sms'      => 'پیامک‌ها',
		);
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>آخرین تغییرات</h2></div><div class="inside">';
		if ( ! $rows ) {
			echo '<p class="mns-empty"><span class="dashicons dashicons-backup" aria-hidden="true"></span> هنوز تغییری ثبت نشده.</p>';
		} else {
			echo '<ul class="mns-settings-history">';
			foreach ( $rows as $r ) {
				$u = get_userdata( (int) $r['actor_id'] );
				echo '<li><strong>' . esc_html( MHC_Admin_UI::jdate( (string) $r['created_at'], true ) ) . '</strong> — ' . esc_html( $u ? (string) $u->display_name : '—' );
				echo '<div class="mns-muted">' . esc_html( $names[ (string) $r['action'] ] ?? (string) $r['action'] ) . '</div></li>';
			}
			echo '</ul>';
		}
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------ tabs */

	private static function render_general_tab(): void {
		$price = (int) MHC_Settings::get( 'price' );
		$share = (int) MHC_Settings::get( 'doctor_share_percent' );
		$ptest = (int) MHC_Settings::get( 'payment_test_mode' );

		self::form_open( 'general' );
		self::card_start( 'عمومی و قیمت', 'مبلغ دوره، سهم پزشک و پرداخت آزمایشی.' );
		self::block_open( 1, 'قیمت و سهم' );
		echo '<tr><th scope="row"><label for="mhc_price">مبلغ دوره</label></th>';
		echo '<td><input name="mhc_price" id="mhc_price" type="number" min="0" step="1000" class="regular-text mns-num" value="' . esc_attr( (string) $price ) . '" /> <span class="description">تومان</span></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_doctor_share_percent">سهم پزشک</label></th>';
		echo '<td><input name="mhc_doctor_share_percent" id="mhc_doctor_share_percent" type="number" min="0" max="100" class="small-text mns-num" value="' . esc_attr( (string) $share ) . '" /> <span class="description">٪</span>';
		echo '<p class="description">از مبلغ پرداخت‌شده‌ی دوره هنگام بستن دوره محاسبه می‌شود.</p></td></tr>';
		self::block_close();
		self::block_open( 2, 'پرداخت' );
		echo '<tr><th scope="row"><label for="mhc_payment_test_mode">پرداخت آزمایشی</label></th><td>';
		echo '<label><input type="checkbox" name="mhc_payment_test_mode" id="mhc_payment_test_mode" value="1" ' . checked( 1, $ptest, false ) . ' /> فعال</label>';
		echo '<p class="description">فقط روی develop و فقط برای مدیر.</p></td></tr>';
		self::block_close();
		self::card_end();
		self::form_close();
	}

	private static function render_schedule_tab(): void {
		$from    = (string) MHC_Settings::get( 'start_hour_from' );
		$to      = (string) MHC_Settings::get( 'start_hour_to' );
		$offsets = MHC_Settings::get( 'offsets' );
		$off_txt = is_array( $offsets ) ? implode( ', ', array_map( 'intval', $offsets ) ) : '0, 4, 8, 14';
		$window  = (int) MHC_Settings::get( 'window_minutes' );
		$p2      = (int) MHC_Settings::get( 'phase2_reminder_days' );

		self::form_open( 'schedule' );
		self::card_start( 'زمان‌بندی پایش', 'ساعت شروع، ساعت نوبت‌ها و یادآوری پایش بعد از دارو.' );
		self::block_open( 1, 'ساعت و پنجره‌ی ثبت' );
		echo '<tr><th scope="row"><label for="mhc_start_hour_from">ساعت شروع (از)</label></th>';
		echo '<td><input name="mhc_start_hour_from" id="mhc_start_hour_from" type="text" class="small-text" dir="ltr" value="' . esc_attr( $from ) . '" placeholder="06:00" />';
		echo '<p class="description">زودترین ساعتی که بیمار می‌تواند برای نوبت اول هر روز پایش انتخاب کند.</p></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_start_hour_to">ساعت شروع (تا)</label></th>';
		echo '<td><input name="mhc_start_hour_to" id="mhc_start_hour_to" type="text" class="small-text" dir="ltr" value="' . esc_attr( $to ) . '" placeholder="10:00" />';
		echo '<p class="description">دیرترین ساعت قابل انتخاب؛ ساعت‌ها هر نیم ساعت بین «از» و «تا» به بیمار نشان داده می‌شود.</p></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_window_minutes">پنجره‌ی ثبت هر نوبت</label></th>';
		echo '<td><input name="mhc_window_minutes" id="mhc_window_minutes" type="number" min="5" step="5" class="small-text mns-num" value="' . esc_attr( (string) $window ) . '" /> <span class="description">دقیقه</span>';
		echo '<p class="description">از ساعت هر نوبت، بیمار تا این مدت فرصت دارد فشارش را ثبت کند؛ بعد از آن نوبت جاافتاده حساب می‌شود.</p></td></tr>';
		self::block_close();
		self::block_open( 2, 'نوبت‌های هر روز' );
		echo '<tr><th scope="row"><label for="mhc_offsets">ساعت نوبت‌ها بعد از شروع</label></th>';
		echo '<td><input name="mhc_offsets" id="mhc_offsets" type="text" class="regular-text" dir="ltr" value="' . esc_attr( $off_txt ) . '" />';
		echo '<p class="description">چند ساعت بعد از ساعت شروع، هر نوبت روز باز می‌شود؛ مثلاً 0, 4, 8, 14 یعنی ۴ نوبت در ساعت شروع، ۴، ۸ و ۱۴ ساعت بعد (هر مرحله‌ی پایش: ۲ روز با همین نوبت‌ها).</p></td></tr>';
		self::block_close();
		self::block_open( 3, 'بعد از دارو' );
		echo '<tr><th scope="row"><label for="mhc_phase2_reminder_days">یادآوری شروع پایش بعد از دارو</label></th>';
		echo '<td><input name="mhc_phase2_reminder_days" id="mhc_phase2_reminder_days" type="number" min="1" class="small-text mns-num" value="' . esc_attr( (string) $p2 ) . '" /> <span class="description">روز</span>';
		echo '<p class="description">اگر بیمار این تعداد روز بعد از صدور نسخه پایش بعد از دارو را شروع نکند، یک پیامک یادآوری می‌گیرد.</p></td></tr>';
		self::block_close();
		self::card_end();
		self::form_close();
	}

	private static function render_assign_tab(): void {
		$assign      = (string) MHC_Settings::get( 'assignment_mode' );
		$invite_days = (int) MHC_Settings::get( 'invite_valid_days' );
		$sms_limit   = (int) MHC_Settings::get( 'invite_sms_daily_limit' );
		$review_days = (int) MHC_Settings::get( 'review_after_auto_days' );

		self::form_open( 'assign' );
		self::card_start( 'تخصیص', 'دوره‌ی تازه چطور به پزشک برسد و لینک دعوت پزشک چقدر معتبر باشد.' );
		self::block_open( 1, 'روش تخصیص' );
		echo '<tr><th scope="row"><label for="mhc_assignment_mode">حالت تخصیص پزشک</label></th><td>';
		echo '<select name="mhc_assignment_mode" id="mhc_assignment_mode">';
		echo '<option value="manual"' . selected( $assign, 'manual', false ) . '>دستی (صف تخصیص)</option>';
		echo '<option value="auto"' . selected( $assign, 'auto', false ) . '>خودکار (هم‌شهر / هم‌استان)</option>';
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_review_after_auto_days">بررسی خودکار پس از نسخه</label></th>';
		echo '<td><input name="mhc_review_after_auto_days" id="mhc_review_after_auto_days" type="number" min="1" class="small-text mns-num" value="' . esc_attr( (string) $review_days ) . '" /> <span class="description">روز</span>';
		echo '<p class="description">اگر پزشک در این مدت نسخه را نبیند، دوره خودکار «دیده شد» می‌شود.</p></td></tr>';
		self::block_close();
		self::block_open( 2, 'دعوت پزشک' );
		echo '<tr><th scope="row"><label for="mhc_invite_valid_days">اعتبار لینک دعوت</label></th>';
		echo '<td><input name="mhc_invite_valid_days" id="mhc_invite_valid_days" type="number" min="1" class="small-text mns-num" value="' . esc_attr( (string) $invite_days ) . '" /> <span class="description">روز</span></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_invite_sms_daily_limit">سقف پیامک دعوت روزانه</label></th>';
		echo '<td><input name="mhc_invite_sms_daily_limit" id="mhc_invite_sms_daily_limit" type="number" min="1" class="small-text mns-num" value="' . esc_attr( (string) $sms_limit ) . '" /> <span class="description">برای هر پزشک</span></td></tr>';
		self::block_close();
		self::card_end();
		self::form_close();
	}

	private static function render_texts_tab(): void {
		$prules = (string) MHC_Settings::get( 'rules_text' );
		if ( '' === trim( $prules ) ) {
			$prules = MHC_Rules::default_patient_text();
		}
		$rules = (string) MHC_Settings::get( 'doctor_rules_text' );
		if ( '' === trim( $rules ) ) {
			$rules = MHC_Rules::default_doctor_text();
		}
		$pver  = (string) MHC_Settings::get( 'rules_version' );
		$dver  = (string) MHC_Settings::get( 'doctor_rules_version' );

		self::form_open( 'texts' );
		self::card_start( 'متن‌ها', 'قوانینی که بیمار و پزشک هنگام عضویت می‌پذیرند.' );
		self::block_open( 1, 'قوانین بیمار' );
		echo '<tr><th scope="row"><label for="mhc_rules_text">متن قوانین بیمار</label></th>';
		echo '<td><textarea name="mhc_rules_text" id="mhc_rules_text" class="large-text" rows="10" dir="rtl">' . esc_textarea( $prules ) . '</textarea>';
		echo '<p class="description">نسخه‌ی فعلی رضایت: <strong>' . esc_html( $pver ) . '</strong>. با تغییر متن، نسخه یک واحد بالا می‌رود.</p></td></tr>';
		self::block_close();
		self::block_open( 2, 'قوانین پزشکان' );
		echo '<tr><th scope="row"><label for="mhc_doctor_rules_text">متن قوانین پزشکان</label></th>';
		echo '<td><textarea name="mhc_doctor_rules_text" id="mhc_doctor_rules_text" class="large-text" rows="8">' . esc_textarea( $rules ) . '</textarea>';
		echo '<p class="description">نسخه‌ی پذیرش: <strong>' . esc_html( $dver ) . '</strong></p></td></tr>';
		self::block_close();
		self::card_end();
		self::form_close();
	}

	private static function render_lists_tab(): void {
		$reasons = implode( "\n", MHC_Settings::reject_reasons() );
		$specs   = implode( "\n", MHC_Settings::specialties() );
		$ins     = implode( "\n", MHC_Settings::insurances() );
		$ins_x   = implode( "\n", MHC_Settings::insurances_extra() );

		self::form_open( 'lists' );
		self::card_start( 'فهرست‌ها', 'گزینه‌های کشوهای فرم عضویت و دلایل آماده‌ی رد. هر مورد در یک خط.' );
		self::block_open( 1, 'پزشک' );
		echo '<tr><th scope="row"><label for="mhc_specialties">تخصص‌های پزشک</label></th>';
		echo '<td><textarea name="mhc_specialties" id="mhc_specialties" class="large-text" rows="8">' . esc_textarea( $specs ) . '</textarea></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_doctor_reject_reasons">دلایل آماده‌ی رد پزشک</label></th>';
		echo '<td><textarea name="mhc_doctor_reject_reasons" id="mhc_doctor_reject_reasons" class="large-text" rows="6">' . esc_textarea( $reasons ) . '</textarea></td></tr>';
		self::block_close();
		self::block_open( 2, 'بیمه‌ها', 'کشوهای «بیمه‌ی پایه» و «بیمه‌ی تکمیلی» فرم عضویت بیمار.' );
		echo '<tr><th scope="row"><label for="mhc_insurances">بیمه‌های پایه</label></th>';
		echo '<td><textarea name="mhc_insurances" id="mhc_insurances" class="large-text" rows="6">' . esc_textarea( $ins ) . '</textarea></td></tr>';
		echo '<tr><th scope="row"><label for="mhc_insurances_extra">بیمه‌های تکمیلی</label></th>';
		echo '<td><textarea name="mhc_insurances_extra" id="mhc_insurances_extra" class="large-text" rows="8">' . esc_textarea( $ins_x ) . '</textarea></td></tr>';
		self::block_close();
		self::card_end();
		self::form_close();
	}

	private static function render_health_tab(): void {
		$yes  = static function ( bool $ok, string $text ): string {
			return '<span class="dashicons ' . ( $ok ? 'dashicons-yes-alt' : 'dashicons-warning' ) . '" aria-hidden="true" style="color:' . ( $ok ? '#16a34a' : '#d63638' ) . '"></span> ' . esc_html( $text );
		};
		$deps = array(
			'MNS_Time'             => class_exists( 'MNS_Time', false ),
			'MNS_Format'           => class_exists( 'MNS_Format', false ),
			'MNS_Locations'        => class_exists( 'MNS_Locations', false ),
			'MNS_Payment_Gateways' => class_exists( 'MNS_Payment_Gateways', false ),
			'MSQ_Client'           => class_exists( 'MSQ_Client', false ),
			'MHC_Migrations'       => class_exists( 'MHC_Migrations', false ),
			'Wallet_Manager'       => class_exists( 'Wallet_Manager', false ),
		);
		$msq_ok = class_exists( 'MSQ_Client', false ) && is_callable( array( 'MSQ_Client', 'is_ready' ) ) && MSQ_Client::is_ready();
		$tables = MHC_Migrations::tables_ready();
		$sms    = (string) MHC_Settings::get( 'sms_mode' );
		$ptest  = (int) MHC_Settings::get( 'payment_test_mode' );
		$next   = wp_next_scheduled( MHC_Cron::HOOK );

		self::card_start( 'سلامت سیستم', 'وابستگی‌ها، جدول‌ها، پیامک و کران باشگاه. فقط خواندنی.' );
		self::block_open( 1, 'وابستگی‌ها' );
		foreach ( $deps as $class => $ok ) {
			echo '<tr><th scope="row"><code dir="ltr">' . esc_html( $class ) . '</code></th><td>' . $yes( $ok, $ok ? 'موجود' : 'نیست' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		self::block_close();
		self::block_open( 2, 'وضعیت اجرا' );
		echo '<tr><th scope="row">جدول‌های باشگاه</th><td>' . $yes( $tables, $tables ? 'آماده' : 'نسخه‌ی ' . MHC_Migrations::current_version() . ' از ' . MHC_Schema::LATEST ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th scope="row">صف پیامک</th><td>' . $yes( $msq_ok, $msq_ok ? 'آماده' : 'آماده نیست' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th scope="row">حالت پیامک باشگاه</th><td><strong>' . esc_html( 'live' === $sms ? 'ارسال واقعی' : 'فقط لاگ' ) . '</strong></td></tr>';
		echo '<tr><th scope="row">پرداخت آزمایشی</th><td>' . esc_html( $ptest ? 'روشن' : 'خاموش' ) . ( MHC_Settings::payment_test_allowed() ? ' · الان مجاز است' : '' ) . '</td></tr>';
		echo '<tr><th scope="row">کران بعدی</th><td>' . esc_html( $next ? MHC_Admin_UI::jdate( $next, true ) : 'زمان‌بندی نشده' ) . '</td></tr>';
		echo '<tr><th scope="row">ساعت باشگاه (UTC)</th><td dir="ltr">' . esc_html( MHC_Clock::now_utc() ) . '</td></tr>';
		$bounds = MHC_Admin_Menu::jalali_month_bounds();
		if ( $bounds ) {
			echo '<tr><th scope="row">بازه‌ی ماه شمسی پیشخوان</th><td dir="ltr">' . esc_html( (string) ( $bounds['j_from'] ?? '' ) . ' … ' . (string) ( $bounds['j_to'] ?? '' ) ) . '</td></tr>';
		}
		self::block_close();
		$tick_url = wp_nonce_url( admin_url( 'admin-post.php?action=mhc_tick_now' ), 'mhc_tick_now' );
		echo '<p><a class="button" href="' . esc_url( $tick_url ) . '">اجرای یک‌بار کران باشگاه</a></p>';
		self::card_end();
	}

	private static function render_sms_tab(): void {
		$groups = array(
			'admin'   => array(
				'title' => 'پیامک‌های مدیر',
				'lead'  => 'برای شماره‌های مدیر. اگر کد پترن پر باشد در حالت ارسال واقعی از پترن استفاده می‌شود؛ وگرنه متن آزاد.',
			),
			'doctor'  => array(
				'title' => 'پیامک‌های پزشک',
				'lead'  => 'عضویت، گزارش پایش، تخصیص و انقضای لینک.',
			),
			'patient' => array(
				'title' => 'پیامک‌های بیمار',
				'lead'  => 'پرداخت، پایش، نسخه و دعوت.',
			),
		);
		$stored_phones = (array) MHC_Settings::get( 'admin_phones' );
		$admin_ids     = array();
		$extra_lines   = array();
		foreach ( $stored_phones as $item ) {
			$item = (string) $item;
			if ( ctype_digit( $item ) && ! preg_match( '/^09\d{9}$/', $item ) ) {
				$admin_ids[] = (int) $item;
			} else {
				$extra_lines[] = $item;
			}
		}
		$admin_users = get_users(
			array(
				'role'    => 'administrator',
				'orderby' => 'display_name',
				'number'  => 200,
			)
		);
		$mode = (string) MHC_Settings::get( 'sms_mode' );

		self::form_open( 'sms' );
		echo '<div class="notice notice-info inline"><p>برای ساخت پترن، دکمه‌ی «کپی پترن فراز» زیر هر متن را بزنید و در پنل فراز جای‌گذاری کنید؛ سپس کد پترن را در همان ردیف وارد کنید. در حالت «فقط لاگ» پیامک واقعی نمی‌رود و متن کامل در لاگ پایین همین صفحه می‌ماند.</p></div>';
		$missing = MHC_Faraz_Patterns::unavailable_reason();
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		echo '<div class="mns-set-card mns-sms-bulk" data-mhc-pattern-box data-nonce="' . esc_attr( wp_create_nonce( 'mhc_sms_pattern' ) ) . '" data-host="' . esc_attr( $host ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '">';
		echo '<h2 class="title">ساخت خودکار پترن در فراز</h2>';
		if ( '' !== $missing ) {
			echo '<p class="mns-sms-bulk__warn">' . esc_html( $missing ) . '</p>';
		} else {
			echo '<p class="mns-set-card__lead">پترن‌ها در حساب فراز ساخته می‌شوند و کدشان خودکار در همین صفحه ذخیره می‌شود. آدرس داخل متن‌ها <strong dir="ltr">' . esc_html( $host ) . '</strong> است.</p>';
		}
		echo '<p class="mns-sms-bulk__row"><button type="button" class="button button-primary" data-mhc-make-all' . ( '' !== $missing ? ' disabled' : '' ) . '>ساخت همه‌ی پترن‌های خالی</button> <button type="button" class="button" data-mhc-make-all="again"' . ( '' !== $missing ? ' disabled' : '' ) . '>ساخت دوباره‌ی همه</button> <span data-mhc-make-progress aria-live="polite"></span></p>';
		echo '<ul class="mns-sms-bulk__errors" data-mhc-make-errors></ul></div>';

		foreach ( $groups as $gid => $gmeta ) {
			self::card_start( $gmeta['title'], $gmeta['lead'] );
			if ( 'admin' === $gid ) {
				self::block_open( 0, 'تنظیمات مشترک' );
				echo '<tr><th scope="row"><label for="mhc_sms_mode">حالت پیامک باشگاه</label></th><td>';
				echo '<select name="mhc_sms_mode" id="mhc_sms_mode">';
				echo '<option value="log_only"' . selected( $mode, 'log_only', false ) . '>فقط لاگ (بدون ارسال واقعی)</option>';
				echo '<option value="live"' . selected( $mode, 'live', false ) . '>ارسال واقعی</option>';
				echo '</select></td></tr>';
				echo '<tr><th scope="row">گیرندگان</th><td>';
				if ( $admin_users ) {
					echo '<div class="mns-admin-picker">';
					foreach ( $admin_users as $admin_user ) {
						if ( ! $admin_user instanceof WP_User ) {
							continue;
						}
						$uid      = (int) $admin_user->ID;
						$display  = $admin_user->display_name ? $admin_user->display_name : $admin_user->user_login;
						$mobile   = MHC_Sms::admin_user_phone( $uid );
						$input_id = 'mhc_sms_admin_' . $uid;
						echo '<label class="mns-admin-picker__item" for="' . esc_attr( $input_id ) . '">';
						echo '<input type="checkbox" name="mhc_admin_ids[]" id="' . esc_attr( $input_id ) . '" value="' . esc_attr( (string) $uid ) . '" ' . checked( in_array( $uid, $admin_ids, true ), true, false ) . ' />';
						echo get_avatar( $uid, 32, '', $display, array( 'class' => 'mns-admin-picker__avatar' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo '<span class="mns-admin-picker__meta"><span class="mns-admin-picker__name">' . esc_html( $display ) . '</span>';
						echo '<span class="mns-admin-picker__sub">@' . esc_html( $admin_user->user_login ) . ' · ';
						echo '' !== $mobile ? '<span dir="ltr">' . esc_html( $mobile ) . '</span>' : '<span class="mns-admin-picker__no-mobile">بدون موبایل</span>';
						echo '</span></span></label>';
					}
					echo '</div>';
				}
				echo '<p class="description">شماره از فیلد Billing phone (تلفن صورتحساب) خوانده می‌شود؛ ادمین بدون این فیلد پیامک نمی‌گیرد.</p></td></tr>';
				echo '<tr><th scope="row"><label for="mhc_admin_extra">شماره‌های اضافه</label></th>';
				echo '<td><textarea name="mhc_admin_extra" id="mhc_admin_extra" class="large-text" rows="3" dir="ltr">' . esc_textarea( implode( "\n", $extra_lines ) ) . '</textarea>';
				echo '<p class="description">هر شماره در یک خط.</p></td></tr>';
				self::block_close();
			}
			$n = 0;
			foreach ( MHC_Sms::events() as $event => $meta ) {
				if ( ( $meta['group'] ?? '' ) !== $gid ) {
					continue;
				}
				++$n;
				self::render_sms_event( (string) $event, (array) $meta, $n );
			}
			self::card_end();
		}
		self::form_close();
		self::render_sms_log();
	}

	/**
	 * One SMS event block (nurse settings layout).
	 *
	 * @param array<string,mixed> $meta Event meta.
	 */
	private static function render_sms_event( string $event, array $meta, int $n ): void {
		$cfg  = MHC_Sms::config( $event );
		$tkey = 'mhc_sms_' . $event . '_text';
		$pkey = 'mhc_sms_' . $event . '_pattern';
		self::block_open( $n, (string) $meta['title'], (string) ( $meta['hint'] ?? '' ) );
		echo '<tr><th scope="row">ارسال</th><td><label><input type="hidden" name="mhc_sms[' . esc_attr( $event ) . '][enabled]" value="0" />';
		echo '<input type="checkbox" name="mhc_sms[' . esc_attr( $event ) . '][enabled]" value="1" ' . checked( 1, (int) $cfg['enabled'], false ) . ' /> این پیامک روشن باشد</label></td></tr>';
		echo '<tr><th scope="row"><label for="' . esc_attr( $tkey ) . '">متن پیامک</label></th><td>';
		echo '<textarea name="mhc_sms[' . esc_attr( $event ) . '][text]" id="' . esc_attr( $tkey ) . '" class="large-text" rows="4">' . esc_textarea( $cfg['text'] ) . '</textarea>';
		$vars = (array) ( $meta['vars'] ?? array() );
		if ( $vars ) {
			echo '<p class="description">متغیرها (برای درج کلیک کنید): ';
			$parts = array();
			foreach ( $vars as $var ) {
				$token   = '{' . $var . '}';
				$parts[] = '<button type="button" class="button-link" data-mhc-insert="' . esc_attr( $tkey ) . '" data-mhc-token="' . esc_attr( $token ) . '"><code>' . esc_html( $token ) . '</code></button>';
			}
			echo implode( '، ', $parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</p>';
		}
		echo '<p class="mns-sms-copy"><button type="button" class="button" data-mhc-copy="' . esc_attr( $tkey ) . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span> کپی پترن فراز</button>';
		echo ' <button type="button" class="button button-secondary" data-mhc-make-pattern="' . esc_attr( $event ) . '"' . ( '' !== MHC_Faraz_Patterns::unavailable_reason() ? ' disabled' : '' ) . '><span class="dashicons dashicons-cloud-upload" aria-hidden="true"></span><span data-mhc-make-label>ساخت پترن در فراز</span></button>';
		echo ' <span class="mns-sms-copy__msg" data-mhc-copy-msg data-mhc-make-msg aria-live="polite"></span></p>';
		if ( 'admin' === ( $meta['group'] ?? '' ) ) {
			echo '<p class="description">دو خط «' . esc_html( MHC_Sms::ADMIN_TITLE ) . '» و «' . esc_html( MHC_Sms::ADMIN_GREETING ) . '» همیشه بالای این پیامک می‌آید.</p>';
		}
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="' . esc_attr( $pkey ) . '">کد پترن فراز</label></th><td>';
		echo '<input type="text" name="mhc_sms[' . esc_attr( $event ) . '][pattern]" id="' . esc_attr( $pkey ) . '" class="regular-text" dir="ltr" autocomplete="off" value="' . esc_attr( $cfg['pattern'] ) . '" placeholder="خالی = ارسال متن آزاد" />';
		$norm = static function ( string $t ): string {
			return (string) preg_replace( '/\s+/u', ' ', trim( MHC_Sms::without_admin_head( $t ) ) );
		};
		if ( '' !== $cfg['pattern'] && $norm( $cfg['pattern_text'] ) !== $norm( $cfg['text'] ) ) {
			echo '<p class="mhc-sms-old"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span> این پترن با متن قبلی ساخته شده و تا پترن تازه نسازید، همان متن قبلی ارسال می‌شود. برای ارسال متن بالا «ساخت پترن در فراز» را بزنید.</p>';
		}
		echo '<p class="description">اگر پر باشد، به‌جای متن آزاد از پترن فراز ارسال می‌شود.';
		if ( $vars ) {
			echo ' متغیرهای پترن: <code dir="ltr">' . esc_html( implode( ', ', array_map( 'strval', $vars ) ) ) . '</code>';
		}
		echo '</p></td></tr>';
		self::block_close();
	}

	private static function render_sms_test(): void {
		$test = get_transient( 'mhc_sms_test_' . get_current_user_id() );
		if ( false !== $test ) {
			delete_transient( 'mhc_sms_test_' . get_current_user_id() );
		}
		$phone = MHC_Sms::user_phone( get_current_user_id() );
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>ارسال پیامک آزمایشی</h2></div><div class="inside mns-set-test">';
		if ( is_array( $test ) ) {
			$class = ! empty( $test['ok'] ) ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . esc_html( (string) ( $test['message'] ?? '' ) ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mhc_sms_test' );
		echo '<input type="hidden" name="action" value="mhc_sms_test" />';
		echo '<p>متن ذخیره‌شده با مقادیر نمونه فرستاده می‌شود. در حالت فقط لاگ، فقط در لاگ باشگاه می‌نشیند.</p>';
		echo '<p><label for="mhc-test-event" class="screen-reader-text">کدام پیامک</label>';
		echo '<select name="event" id="mhc-test-event" class="widefat">';
		foreach ( array( 'admin' => 'مدیر', 'doctor' => 'پزشک', 'patient' => 'بیمار' ) as $gid => $glabel ) {
			echo '<optgroup label="' . esc_attr( $glabel ) . '">';
			foreach ( MHC_Sms::events() as $event => $meta ) {
				if ( ( $meta['group'] ?? '' ) !== $gid ) {
					continue;
				}
				echo '<option value="' . esc_attr( (string) $event ) . '">' . esc_html( (string) $meta['title'] ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '</select></p>';
		echo '<p><label for="mhc-test-phone" class="screen-reader-text">شماره موبایل</label>';
		echo '<input type="tel" name="phone" id="mhc-test-phone" class="widefat" dir="ltr" required value="' . esc_attr( $phone ) . '" placeholder="09123456789" /></p>';
		submit_button( 'ارسال آزمایشی', 'secondary', 'submit', false );
		echo '</form></div></div>';
	}

	private static function render_sms_log(): void {
		$rows = MHC_Sms::log_tail( 30 );
		self::card_start( 'لاگ پیامک باشگاه', 'آخرین ۳۰ پیامک (واقعی، آزمایشی یا فقط لاگ).' );
		if ( ! $rows ) {
			echo '<p class="mns-empty"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span> هنوز پیامی ثبت نشده است.</p>';
			self::card_end();
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>زمان</th><th>رویداد</th><th>شماره</th><th>متن</th><th>حالت</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			echo '<tr>';
			echo '<td>' . esc_html( (string) ( $row['time'] ?? '' ) ) . '</td>';
			echo '<td><code>' . esc_html( (string) ( $row['event'] ?? '' ) ) . '</code>';
			if ( ! empty( $row['test'] ) ) {
				echo ' ' . MHC_Admin_Doctors::chip( 'آزمایشی', 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</td>';
			echo '<td dir="ltr">' . esc_html( (string) ( $row['phone'] ?? '' ) ) . '</td>';
			echo '<td>' . nl2br( esc_html( (string) ( $row['body'] ?? '' ) ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $row['mode'] ?? '' ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		self::card_end();
	}
}
