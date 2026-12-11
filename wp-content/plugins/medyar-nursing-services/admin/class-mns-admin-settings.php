<?php
/**
 * Admin settings — task tabs, human editors, SMS matrix (T-K.2 / T-K.3).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Settings {

	public static function boot(): void {
		add_action( 'admin_post_mns_settings_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mns_sms_test', array( __CLASS__, 'handle_sms_test' ) );
		add_action( 'wp_ajax_mns_sms_make_pattern', array( __CLASS__, 'ajax_make_pattern' ) );
	}

	/** «ساخت پترن در فراز»: creates it from the text on screen and keeps both the text and the new code. */
	public static function ajax_make_pattern(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SETTINGS ) ) {
			wp_send_json_error( array( 'message' => 'شما اجازه‌ی این کار را ندارید.' ), 403 );
		}
		check_ajax_referer( 'mns_sms_pattern' );
		$event    = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( (string) $_POST['event'] ) ) : '';
		$template = isset( $_POST['template'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['template'] ) ) : '';
		if ( ! MNS_REST::rate_limit( 'sms_pattern_' . get_current_user_id(), 60, 60 ) ) {
			wp_send_json_error( array( 'message' => 'تعداد درخواست‌ها زیاد است؛ یک دقیقه بعد دوباره تلاش کنید.' ), 429 );
		}
		try {
			$code = MNS_Faraz_Patterns::create( $event, $template );
		} catch ( MNS_Error $e ) {
			// A missing plugin or key stops «create all» at once.
			wp_send_json_error( array( 'message' => $e->getMessage(), 'stop' => '' !== MNS_Faraz_Patterns::unavailable_reason() ) );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'faraz_pattern_exception', array( 'event' => $event, 'err' => $e->getMessage() ) );
			wp_send_json_error( array( 'message' => 'ساخت پترن ممکن نشد.' ) );
		}
		// The text is saved with its code, because a send takes its variables from the text.
		$saved = MNS_Settings::set( 'sms_template_' . $event, $template ) && MNS_Settings::set( 'sms_pattern_' . $event, $code );
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'sms_pattern', 'settings', 0, null, array( 'event' => $event, 'pattern' => $code ) );
		}
		if ( ! $saved ) {
			wp_send_json_error( array( 'message' => 'پترن ساخته شد (کد ' . $code . ') ولی ذخیره نشد؛ کد را دستی وارد و ذخیره کنید.', 'code' => $code ) );
		}
		wp_send_json_success( array( 'code' => $code ) );
	}

	public static function handle_save(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SETTINGS ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_SETTINGS, 'شما اجازه‌ی این کار را ندارید.' );
		}
		check_admin_referer( 'mns_settings_save' );

		$defs   = MNS_Settings::definitions();
		$before = MNS_Settings::all();
		$errors = array();
		$saved  = 0;
		$changed = array();
		$tab    = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['tab'] ) ) : '';

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = isset( $_POST['mns'] ) ? wp_unslash( $_POST['mns'] ) : array();
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		// Structured editors → normalize into $raw.
		if ( isset( $_POST['mns_slots'] ) && is_array( $_POST['mns_slots'] ) ) {
			$raw['slots'] = self::parse_slots_post( wp_unslash( $_POST['mns_slots'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( isset( $_POST['mns_weights'] ) && is_array( $_POST['mns_weights'] ) ) {
			$w = array();
			foreach ( wp_unslash( $_POST['mns_weights'] ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$w[ sanitize_key( (string) $k ) ] = (int) $v;
			}
			$raw['asg_weights'] = $w;
		}
		if ( 'regions' === $tab || ( isset( $_POST['mns_districts'] ) && is_array( $_POST['mns_districts'] ) ) ) {
			$raw['reg_districts'] = self::parse_tehran_districts_post(
				isset( $_POST['mns_districts'] ) && is_array( $_POST['mns_districts'] )
					? wp_unslash( $_POST['mns_districts'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					: array()
			);
		}
		if ( isset( $_POST['mns_remind'] ) && is_array( $_POST['mns_remind'] ) ) {
			$r = array();
			foreach ( wp_unslash( $_POST['mns_remind'] ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$r[ sanitize_key( (string) $k ) ] = (int) $v;
			}
			$raw['invoice_remind'] = $r;
		}

		// SMS tab: admin recipients are checkboxes — empty submit must clear the list.
		if ( 'sms' === $tab ) {
			$ids = array();
			if ( isset( $raw['sms_admins'] ) && is_array( $raw['sms_admins'] ) ) {
				foreach ( $raw['sms_admins'] as $id ) {
					$uid = absint( $id );
					if ( ! $uid ) {
						continue;
					}
					$user = get_userdata( $uid );
					if ( $user && in_array( 'administrator', (array) $user->roles, true ) ) {
						$ids[] = (string) $uid;
					}
				}
			}
			$raw['sms_admins'] = array_values( array_unique( $ids ) );
		}

		// Regions tab: province checkboxes — empty stored value = all provinces active.
		if ( 'regions' === $tab ) {
			$known = array();
			if ( class_exists( 'MNS_Locations', true ) ) {
				foreach ( MNS_Locations::all_provinces() as $p ) {
					$known[ (string) $p['code'] ] = true;
				}
			}
			$codes = array();
			if ( isset( $raw['reg_active'] ) && is_array( $raw['reg_active'] ) ) {
				foreach ( $raw['reg_active'] as $code ) {
					$code = strtoupper( sanitize_text_field( (string) $code ) );
					if ( '' !== $code && ( empty( $known ) || isset( $known[ $code ] ) ) ) {
						$codes[] = $code;
					}
				}
			}
			$codes = array_values( array_unique( $codes ) );
			// All checked (or none posted) → store empty = everyone active.
			if ( empty( $codes ) || ( ! empty( $known ) && count( $codes ) >= count( $known ) ) ) {
				$codes = array();
			}
			$raw['reg_active'] = $codes;
		}

		$tab_keys = array();
		foreach ( $defs as $key => $def ) {
			if ( MNS_Settings::ui_group( $key, $def ) === $tab ) {
				$tab_keys[ $key ] = true;
			}
		}
		if ( 'slots' === $tab ) {
			$tab_keys['slots'] = true;
		}

		foreach ( $defs as $key => $def ) {
			if ( $tab && empty( $tab_keys[ $key ] ) ) {
				continue;
			}
			$type = $def['type'];
			if ( 'bool' === $type ) {
				if ( ! array_key_exists( $key, $raw ) && empty( $_POST['mns_bool_section'] ) ) {
					continue;
				}
				$val = isset( $raw[ $key ] ) ? $raw[ $key ] : '0';
				$old = MNS_Settings::get( $key );
				if ( MNS_Settings::set( $key, $val ) ) {
					++$saved;
					if ( (bool) $old !== (bool) MNS_Settings::get( $key ) ) {
						$changed[ $key ] = array( 'before' => $old, 'after' => MNS_Settings::get( $key ) );
					}
				} else {
					$errors[ $key ] = 'مقدار نامعتبر.';
				}
				continue;
			}

			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			$value = $raw[ $key ];
			if ( in_array( $type, array( 'json', 'assoc_int', 'assoc_list', 'slots' ), true ) && is_string( $value ) ) {
				$decoded = json_decode( $value, true );
				$value   = ( JSON_ERROR_NONE === json_last_error() ) ? $decoded : $value;
			}

			if ( in_array( $key, array( 'disc_first', 'disc_loyalty' ), true ) && is_array( $value ) ) {
				$value = MNS_Discounts::clean_config( $value, 'disc_loyalty' === $key ) + ( 'disc_first' === $key ? array( 'services' => array() ) : array() );
			}
			if ( 'slots' === $type && is_array( $value ) ) {
				$biz = MNS_Settings::slots_business_error( $value );
				if ( null !== $biz ) {
					$errors[ $key ] = $biz;
					continue;
				}
			}
			if ( 'asg_weights' === $key && is_array( $value ) ) {
				$sum = 0;
				foreach ( $value as $wv ) {
					$sum += (int) $wv;
				}
				if ( 100 !== $sum ) {
					$errors[ $key ] = 'مجموع وزن‌ها باید ۱۰۰ باشد (الان ' . $sum . ').';
					continue;
				}
			}

			$old = MNS_Settings::get( $key );
			if ( MNS_Settings::set( $key, $value ) ) {
				++$saved;
				$new = MNS_Settings::get( $key );
				if ( wp_json_encode( $old ) !== wp_json_encode( $new ) ) {
					$changed[ $key ] = array( 'before' => $old, 'after' => $new );
				}
			} else {
				$errors[ $key ] = 'مقدار نامعتبر؛ مقدار قبلی حفظ شد.';
			}
		}

		if ( $errors ) {
			set_transient(
				'mns_settings_errors_' . get_current_user_id(),
				$errors,
				300
			);
			MNS_Admin_Ui::fail(
				MNS_Admin_Menu::SLUG_SETTINGS,
				'برخی فیلدها رد شدند؛ جزئیات کنار همان فیلد.',
				array( 'tab' => $tab ),
				$raw
			);
		}

		if ( class_exists( 'MNS_Audit', true ) && $changed ) {
			MNS_Audit::log( 'settings_save', 'setting', 0, array( 'snapshot_keys' => array_keys( $before ) ), array( 'changed' => array_keys( $changed ), 'detail' => $changed ) );
		}

		set_transient(
			'mns_settings_flash_' . get_current_user_id(),
			array(
				'saved'   => $saved,
				'skipped' => 0,
			),
			60
		);
		// Switched to automatic: assign the orders already waiting in the queue right away.
		if ( 'auto' === (string) MNS_Settings::get( 'assignment_mode' ) && class_exists( 'MNS_Assignment', true ) ) {
			try {
				MNS_Assignment::sweep( 30 );
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_SETTINGS, 'saved', array( 'tab' => $tab ) );
	}

	public static function handle_sms_test(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SMS ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_SETTINGS, 'دسترسی ندارید.', array( 'tab' => 'sms' ) );
		}
		check_admin_referer( 'mns_sms_test' );
		$event = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( (string) $_POST['event'] ) ) : '';
		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['phone'] ) ) : '';
		$res   = MNS_Sms::test_send( $event, $phone );
		set_transient(
			'mns_sms_test_' . get_current_user_id(),
			$res,
			120
		);
		if ( empty( $res['ok'] ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_SETTINGS, (string) ( $res['message'] ?? 'ناموفق' ), array( 'tab' => 'sms' ), array( 'phone' => $phone, 'event' => $event ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_SETTINGS, 'sms_test_ok', array( 'tab' => 'sms' ) );
	}

	/**
	 * @param array<int,mixed> $rows Posted slots.
	 * @return array<int,array<string,mixed>>
	 */
	private static function parse_slots_post( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = sanitize_text_field( (string) ( $row['id'] ?? '' ) );
			if ( '' === $id ) {
				continue;
			}
			$out[] = array(
				'id'         => $id,
				'start_hour' => (int) ( $row['start_hour'] ?? 0 ),
				'end_hour'   => (int) ( $row['end_hour'] ?? 0 ),
				'name'       => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
				'closed'     => ! empty( $row['closed'] ),
			);
		}
		return $out;
	}

	/**
	 * Only Tehran has districts; keep the fixed ۲۲ labels (checkbox subset).
	 *
	 * @param array<string,mixed> $posted Posted districts (checkbox values or legacy lines).
	 * @return array<string,array<int,string>>
	 */
	private static function parse_tehran_districts_post( array $posted ): array {
		$key   = class_exists( 'MNS_Locations', true ) ? MNS_Locations::tehran_districts_key() : 'THR|تهران';
		$canon = class_exists( 'MNS_Locations', true ) ? MNS_Locations::tehran_districts() : array();
		if ( empty( $canon ) ) {
			for ( $i = 1; $i <= 22; $i++ ) {
				$canon[] = sprintf( 'منطقه %d', $i );
			}
		}
		$allowed = array_fill_keys( $canon, true );
		$picked  = array();

		$raw_list = array();
		if ( isset( $posted[ $key ] ) ) {
			$raw_list = is_array( $posted[ $key ] ) ? $posted[ $key ] : array( $posted[ $key ] );
		} elseif ( isset( $posted['THR'] ) ) {
			$raw_list = is_array( $posted['THR'] ) ? $posted['THR'] : array( $posted['THR'] );
		} else {
			// Flat checkbox list: mns_districts[] = "منطقه N".
			foreach ( $posted as $k => $v ) {
				if ( is_int( $k ) || ctype_digit( (string) $k ) ) {
					$raw_list[] = $v;
				} elseif ( is_array( $v ) ) {
					foreach ( $v as $item ) {
						$raw_list[] = $item;
					}
				}
			}
		}

		foreach ( $raw_list as $label ) {
			$label = sanitize_text_field( (string) $label );
			if ( '' !== $label && isset( $allowed[ $label ] ) ) {
				$picked[] = $label;
			}
		}
		$picked = array_values( array_unique( $picked ) );
		// None or all checked → keep the full canonical set.
		if ( empty( $picked ) || count( $picked ) >= count( $canon ) ) {
			$picked = $canon;
		} else {
			// Preserve official order ۱…۲۲.
			$picked = array_values( array_intersect( $canon, $picked ) );
		}

		return array( $key => $picked );
	}

	/**
	 * @param array<string,mixed> $posted Posted districts.
	 * @return array<string,array<int,string>>
	 */
	private static function parse_districts_post( array $posted ): array {
		return self::parse_tehran_districts_post( $posted );
	}

	/** The settings tab row, shared with the change log screen (its last tab). */
	public static function tabs_html( string $current ): string {
		$filled = array();
		foreach ( MNS_Settings::definitions() as $key => $def ) {
			$filled[ MNS_Settings::ui_group( $key, $def ) ] = true;
		}
		$tabs = array();
		if ( MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SETTINGS ) ) {
			foreach ( MNS_Settings::groups() as $gid => $label ) {
				if ( ! empty( $filled[ $gid ] ) || 'sms' === $gid ) {
					$tabs[ $gid ] = array( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_SETTINGS, array( 'tab' => $gid ) ), $label );
				}
			}
		}
		if ( MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_AUDIT ) ) {
			$tabs['audit'] = array( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_AUDIT ), 'گزارش تغییرات' );
		}
		if ( MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_TRASH ) ) {
			$n = class_exists( 'MNS_Trash', true ) ? MNS_Trash::count_roots() : 0;
			$lab = 'زباله‌دان';
			if ( $n > 0 ) {
				$lab .= ' (' . MNS_Admin_Ui::fa_n( $n ) . ')';
			}
			$tabs['trash'] = array( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_TRASH ), $lab );
		}
		$html = '';
		foreach ( $tabs as $id => $tab ) {
			$html .= sprintf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( $tab[0] ),
				$id === $current ? ' nav-tab-active' : '',
				$id === $current ? ' aria-current="page"' : '',
				esc_html( $tab[1] )
			);
		}
		return '<nav class="nav-tab-wrapper wp-clearfix mns-tabs mns-tabs--compact" aria-label="بخش‌های تنظیمات">' . $html . '</nav>';
	}

	public static function render_page(): void {
		if ( ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SETTINGS ) && ! MNS_Roles::user_can_page( MNS_Admin_Menu::SLUG_SMS ) ) {
			wp_die( esc_html( 'شما اجازه‌ی این کار را ندارید.' ) );
		}

		$flash = get_transient( 'mns_settings_flash_' . get_current_user_id() );
		if ( false !== $flash ) {
			delete_transient( 'mns_settings_flash_' . get_current_user_id() );
		}
		$errors = get_transient( 'mns_settings_errors_' . get_current_user_id() );
		if ( false !== $errors ) {
			delete_transient( 'mns_settings_errors_' . get_current_user_id() );
		}
		if ( ! is_array( $errors ) ) {
			$errors = array();
		}

		$defs = MNS_Settings::definitions();
		$by_g = array();
		foreach ( $defs as $key => $def ) {
			$g = MNS_Settings::ui_group( $key, $def );
			$by_g[ $g ][ $key ] = $def;
		}
		$group_labels = MNS_Settings::groups();
		$tabs         = array();
		foreach ( $group_labels as $gid => $glabel ) {
			if ( ! empty( $by_g[ $gid ] ) || 'sms' === $gid ) {
				$tabs[ $gid ] = $glabel;
			}
		}
		$tab = MNS_Admin_Ui::current_tab( $tabs );

		MNS_Admin_Ui::header( 'تنظیمات' );
		if ( is_array( $flash ) ) {
			echo '<div class="notice notice-success inline is-dismissible"><p>ذخیره شد: ' . esc_html( MNS_Admin_Ui::fa_n( (int) $flash['saved'] ) ) . ' مورد.</p></div>';
		}
		echo self::tabs_html( $tab ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

		echo '<div class="mns-set mns-tab-body"><div class="mns-set__main">';
		if ( 'sms' === $tab ) {
			self::render_sms_tab( $by_g['sms'] ?? array(), $errors );
		} elseif ( 'regions' === $tab ) {
			self::render_regions_tab( $errors );
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-mns-settings-form>';
			wp_nonce_field( 'mns_settings_save' );
			echo '<input type="hidden" name="action" value="mns_settings_save" />';
			echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
			echo '<input type="hidden" name="mns_bool_section" value="1" />';
			self::card_start( (string) ( $tabs[ $tab ] ?? '' ), self::lead_for( $tab ) );
			if ( 'slots' === $tab ) {
				self::render_slots_editor( MNS_Settings::get( 'slots' ), $errors['slots'] ?? '' );
			} else {
				self::render_blocks( $tab, $by_g[ $tab ] ?? array(), $errors );
			}
			echo '</section>';
			submit_button( 'ذخیره تنظیمات' );
			echo '</form>';
		}
		echo '</div><aside class="mns-set__side">';
		self::render_checks( $tab );
		if ( 'sms' === $tab ) {
			self::render_sms_test();
		}
		self::render_history_panel();
		echo '</aside></div>';
		MNS_Admin_Ui::footer();
	}

	private static function card_start( string $title, string $lead ): void {
		echo '<section class="mns-set-card"><h2 class="title">' . esc_html( $title ) . '</h2>';
		if ( '' !== $lead ) {
			echo '<p class="mns-set-card__lead">' . esc_html( $lead ) . '</p>';
		}
	}

	private static function lead_for( string $tab ): string {
		$leads = array(
			'assignment' => 'سفارش تازه چطور به پرستار برسد و تا چند روز جلوتر بتوان سفارش ثبت کرد.',
			'slots'      => 'ساعت‌هایی که بیمار هنگام ثبت سفارش انتخاب می‌کند.',
			'regions'    => 'استان‌های فعال خدمت، و ۲۲ منطقه‌ی شهرداری تهران که بیمار هنگام ثبت سفارش می‌بیند.',
			'finance'    => 'فاکتور، سهم پرستار و هزینه‌های جانبی.',
			'alerts'     => 'چه وقت پیشخوان به شما هشدار بدهد.',
			'loyalty'    => 'نشان پرستاران، تخفیف بیماران و خدمات تکراری.',
			'advanced'   => 'این موارد به‌ندرت تغییر می‌کنند. اگر مطمئن نیستید، دست نزنید.',
			'general'    => 'تنظیماتی که در همه‌ی بخش‌ها استفاده می‌شود.',
		);
		return $leads[ $tab ] ?? '';
	}

	/**
	 * The fields of a tab in small titled groups. Every field of the tab is printed (unlisted ones go last).
	 *
	 * @param array<string,array<string,mixed>> $defs   Definitions of the tab.
	 * @param array<string,string>              $errors Errors.
	 */
	private static function render_blocks( string $tab, array $defs, array $errors ): void {
		$plan = array(
			'assignment' => array(
				array( 'روش تخصیص', 'پرستار چطور انتخاب شود.', array( 'assignment_mode', 'asg_weights' ) ),
				array( 'ظرفیت و زمان‌بندی', 'محدودیت‌های ثبت و شروع خدمت.', array( 'slot_capacity', 'schedule_horizon', 'order_horizon', 'start_before_minutes', 'release_notice_hours', 'release_needs_replacement', 'long_wait_days' ) ),
				array( 'سفارش و عضویت', '', array( 'order_code_digits', 'nurse_reject_reasons' ) ),
			),
			'regions'    => array(
				array( 'استان‌ها و مناطق', '', array( 'reg_active', 'reg_districts' ) ),
			),
			'finance'    => array(
				array( 'فاکتور', 'صدور، شماره‌گذاری و یادآوری.', array( 'invoice_after', 'invoice_number', 'invoice_remind' ) ),
				array( 'سهم و هزینه‌ها', '', array( 'nurse_share_percent', 'consult_fee', 'pricing_night', 'pricing_holiday', 'pricing_urgent' ) ),
				array( 'اجرای خدمت', '', array( 'exe_long_minutes' ) ),
			),
			'alerts'     => array(
				array( 'سفارش‌ها', '', array( 'admin_alert_unassigned_min', 'admin_alert_late_min' ) ),
				array( 'عملکرد پرستاران', '', array( 'nurse_cancel_rate_warn', 'nurse_rating_warn' ) ),
			),
			'loyalty'    => array(
				array( 'نشان پرستاران', '', array( 'badge_threshold', 'badge_min_surveys' ) ),
				array( 'تخفیف بیماران', 'تخفیف‌ها خودکار روی فاکتور اعمال می‌شوند و بیمار کدی وارد نمی‌کند.', array( 'disc_first', 'loyalty_n', 'disc_loyalty', 'disc_combine' ) ),
				array( 'خدمات دوره‌ای', '', array( 'rec_max' ) ),
			),
			'advanced'   => array(
				array( 'نرخ', '', array( 'a13_rate' ) ),
				array( 'محدودیت فایل‌ها', 'بزرگ‌ترین فایلی که کاربر می‌تواند بفرستد.', array( 'fil_doc_max', 'fil_photo_max', 'fil_report_max' ) ),
			),
		);

		$blocks = $plan[ $tab ] ?? array();
		$listed = array();
		foreach ( $blocks as $block ) {
			$listed = array_merge( $listed, $block[2] );
		}
		$rest = array_diff( array_keys( $defs ), $listed, array( 'slots' ) );
		if ( $rest ) {
			$blocks[] = array( $blocks ? 'سایر' : '', '', array_values( $rest ) );
		}
		$blocks = array_values(
			array_filter(
				$blocks,
				static function ( $block ) use ( $defs ): bool {
					return (bool) array_intersect( $block[2], array_keys( $defs ) );
				}
			)
		);
		foreach ( $blocks as $i => $block ) {
			echo '<div class="mns-set-block">';
			if ( count( $blocks ) > 1 ) {
				echo '<h3 class="mns-set-block__title">' . esc_html( MNS_Admin_Ui::fa_n( $i + 1 ) . '. ' . $block[0] ) . '</h3>';
			}
			if ( '' !== $block[1] ) {
				echo '<p class="description mns-set-block__hint">' . esc_html( $block[1] ) . '</p>';
			}
			echo '<table class="form-table" role="presentation"><tbody>';
			foreach ( $block[2] as $key ) {
				if ( isset( $defs[ $key ] ) ) {
					self::render_field_row( $key, $defs[ $key ], $errors[ $key ] ?? '' );
				}
			}
			echo '</tbody></table></div>';
		}
	}

	/** Side box: is what this tab controls in working order? */
	private static function render_checks( string $tab ): void {
		$checks = array(); // array( ok, sentence ).
		if ( 'assignment' === $tab ) {
			$auto     = 'auto' === (string) MNS_Settings::get( 'assignment_mode' );
			$checks[] = array( true, $auto ? 'تخصیص خودکار است.' : 'تخصیص دستی است؛ سفارش‌ها در صفحه‌ی «تخصیص» منتظر می‌مانند.' );
			$sum      = array_sum( array_map( 'intval', (array) MNS_Settings::get( 'asg_weights' ) ) );
			$checks[] = array( 100 === $sum, 100 === $sum ? 'جمع وزن‌های رتبه‌بندی ۱۰۰ است.' : 'جمع وزن‌های رتبه‌بندی ۱۰۰ نیست.' );
		} elseif ( 'slots' === $tab ) {
			$error    = MNS_Settings::slots_business_error( (array) MNS_Settings::get( 'slots' ) );
			$checks[] = array( null === $error, null === $error ? 'بازه‌ها هم‌پوشانی ندارند.' : (string) $error );
		} elseif ( 'sms' === $tab ) {
			$on       = (bool) MNS_Settings::get( 'sms_enabled' );
			$checks[] = array( $on, $on ? 'ارسال پیامک روشن است.' : 'ارسال پیامک خاموش است.' );
			$events   = array_keys( MNS_Sms::events_catalog() );
			$ready    = 0;
			foreach ( $events as $event ) {
				$has_pat = '' !== trim( (string) MNS_Settings::get( 'sms_pattern_' . $event ) );
				$has_tpl = '' !== trim( (string) MNS_Settings::get( 'sms_template_' . $event ) );
				$ready  += ( $has_pat || $has_tpl ) ? 1 : 0;
			}
			$checks[] = array( count( $events ) === $ready, sprintf( 'پترن یا متن %1$s رویداد از %2$s رویداد آماده است.', MNS_Admin_Ui::fa_n( $ready ), MNS_Admin_Ui::fa_n( count( $events ) ) ) );
			$admins   = array_filter( array_map( 'absint', (array) MNS_Settings::get( 'sms_admins' ) ) );
			$checks[] = array( ! empty( $admins ), $admins ? 'گیرندگان ادمین انتخاب شده‌اند.' : 'گیرنده‌ای برای اعلان ادمین انتخاب نشده است.' );
			$queue    = class_exists( 'MSQ_Client', false ) && is_callable( array( 'MSQ_Client', 'is_ready' ) ) && MSQ_Client::is_ready();
			$checks[] = array( $queue, $queue ? 'صف پیامک مدیار در دسترس است.' : 'صف پیامک مدیار در دسترس نیست.' );
		} elseif ( 'regions' === $tab ) {
			$active = (array) MNS_Settings::get( 'reg_active' );
			$checks[] = array(
				true,
				empty( $active )
					? 'همه‌ی استان‌ها فعال‌اند.'
					: sprintf( '%s استان فعال است.', MNS_Admin_Ui::fa_n( count( $active ) ) ),
			);
			$map = (array) MNS_Settings::get( 'reg_districts' );
			$n   = 0;
			foreach ( $map as $list ) {
				$n += is_array( $list ) ? count( $list ) : 0;
			}
			$checks[] = array(
				$n > 0,
				$n > 0
					? sprintf( '%s منطقه‌ی شهری تعریف شده است.', MNS_Admin_Ui::fa_n( $n ) )
					: 'هیچ منطقه‌ی شهری تعریف نشده است.',
			);
		} elseif ( 'general' === $tab ) {
			$phone    = '' !== trim( (string) MNS_Settings::get( 'support_phone' ) );
			$checks[] = array( $phone, $phone ? 'تلفن پشتیبانی وارد شده است.' : 'تلفن پشتیبانی خالی است.' );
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

	/**
	 * @param array<string,mixed> $def Def.
	 */
	private static function render_field_row( string $key, array $def, string $error ): void {
		$val   = MNS_Settings::get( $key );
		$label = isset( $def['label'] ) ? (string) $def['label'] : $key;
		$type  = $def['type'];
		$name  = 'mns[' . $key . ']';
		$help  = isset( $def['help'] ) ? (string) $def['help'] : '';
		$unit  = isset( $def['unit'] ) ? (string) $def['unit'] : '';
		$id    = 'mns-' . $key;

		echo '<tr class="' . ( $error ? 'mns-field-error' : '' ) . '"><th scope="row"><label for="' . esc_attr( $id ) . '">';
		echo esc_html( $label );
		echo '</label>';
		if ( 'advanced' === MNS_Settings::ui_group( $key, $def ) ) {
			echo '<code class="mns-settings-key" dir="ltr">' . esc_html( $key ) . '</code>';
		}
		echo '</th><td>';

		if ( 'asg_weights' === $key && is_array( $val ) ) {
			self::render_weights_editor( $val );
		} elseif ( 'reg_districts' === $key && is_array( $val ) ) {
			self::render_districts_editor( $val );
		} elseif ( 'invoice_remind' === $key && is_array( $val ) ) {
			self::render_remind_editor( $val );
		} elseif ( in_array( $key, array( 'disc_first', 'disc_loyalty' ), true ) ) {
			self::render_discount_editor( $key, is_array( $val ) ? $val : array() );
		} elseif ( 'bool' === $type ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="1" ' . checked( (bool) $val, true, false ) . ' /> فعال</label>';
		} elseif ( 'enum' === $type ) {
			$labels = isset( $def['labels'] ) && is_array( $def['labels'] ) ? $def['labels'] : array();
			if ( 'invoice_after' === $key ) {
				$labels += array( 'all_required_steps' => 'پس از تکمیل همه‌ی مراحل لازم' );
			}
			echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
			foreach ( (array) ( $def['enum'] ?? array() ) as $opt ) {
				$opt = (string) $opt;
				$lab = isset( $labels[ $opt ] ) ? (string) $labels[ $opt ] : MNS_Admin_Ui::label( $opt, $opt );
				echo '<option value="' . esc_attr( $opt ) . '" ' . selected( (string) $val, $opt, false ) . '>' . esc_html( $lab ) . '</option>';
			}
			echo '</select>';
		} elseif ( in_array( $type, array( 'int', 'float', 'string' ), true ) ) {
			$min = isset( $def['min'] ) ? ' min="' . esc_attr( (string) $def['min'] ) . '"' : '';
			$max = isset( $def['max'] ) ? ' max="' . esc_attr( (string) $def['max'] ) . '"' : '';
			echo '<input class="' . ( 'string' === $type ? 'regular-text' : 'small-text mns-num' ) . '" type="' . ( 'string' === $type ? 'text' : 'number' ) . '" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( is_scalar( $val ) ? (string) $val : '' ) . '"' . $min . $max . ' />';
			if ( $unit ) {
				echo ' <span class="description">' . esc_html( $unit ) . '</span>';
			}
		} elseif ( 'list' === $type ) {
			$joined = is_array( $val ) ? implode( ', ', $val ) : '';
			echo '<input class="large-text" type="text" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( $joined ) . '" />';
			echo '<p class="description">با ویرگول جدا کنید</p>';
		} else {
			$json = wp_json_encode( $val, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
			echo '<textarea class="large-text code" rows="6" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" dir="ltr">';
			echo esc_textarea( is_string( $json ) ? $json : '' );
			echo '</textarea>';
		}

		if ( $help && 'asg_weights' !== $key ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		self::render_default_button( $id, $def, $val );
		if ( $error ) {
			echo '<p class="mns-field-error__msg">' . esc_html( $error ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Offered only when a simple field differs from its default.
	 *
	 * @param array<string,mixed> $def Definition.
	 * @param mixed               $val Current value.
	 */
	private static function render_default_button( string $id, array $def, $val ): void {
		$type = (string) $def['type'];
		if ( ! array_key_exists( 'default', $def ) || ! in_array( $type, array( 'int', 'float', 'string', 'enum', 'bool' ), true ) ) {
			return;
		}
		$default = $def['default'];
		if ( 'bool' === $type ) {
			$same  = (bool) $val === (bool) $default;
			$raw   = $default ? '1' : '0';
			$shown = $default ? 'فعال' : 'غیرفعال';
		} else {
			$same  = (string) $val === (string) $default;
			$raw   = (string) $default;
			$shown = (string) ( $def['labels'][ $raw ] ?? ( class_exists( 'MNS_Format', true ) ? MNS_Format::digits( $raw ) : $raw ) );
		}
		if ( $same ) {
			return;
		}
		printf(
			'<p class="mns-reset-default"><button type="button" class="button-link" data-mns-reset-default="%1$s" data-default="%2$s"><span class="dashicons dashicons-image-rotate" aria-hidden="true"></span>بازگشت به پیش‌فرض (%3$s)</button></p>',
			esc_attr( $id ),
			esc_attr( $raw ),
			esc_html( '' === $shown ? 'خالی' : $shown )
		);
	}

	/**
	 * @param mixed $slots Slots.
	 */
	private static function render_slots_editor( $slots, string $error ): void {
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		echo '<p class="description">هر ردیف یک بازه؛ هم‌پوشانی مجاز نیست. تغییر بازه‌ای که سفارش فعال دارد را با احتیاط انجام دهید.</p>';
		if ( $error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
		}
		echo '<table class="widefat striped mns-slots-editor"><thead><tr><th>شناسه</th><th>عنوان</th><th>شروع</th><th>پایان</th><th>بسته</th></tr></thead><tbody>';
		foreach ( $slots as $i => $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$i = (int) $i;
			echo '<tr>';
			printf( '<td><input type="text" name="mns_slots[%d][id]" class="small-text" dir="ltr" value="%s" /></td>', $i, esc_attr( (string) ( $s['id'] ?? '' ) ) );
			printf( '<td><input type="text" name="mns_slots[%d][name]" class="regular-text" value="%s" /></td>', $i, esc_attr( (string) ( $s['name'] ?? '' ) ) );
			printf( '<td><input name="mns_slots[%d][start_hour]" type="number" min="0" max="24" class="small-text" value="%s" /></td>', $i, esc_attr( (string) (int) ( $s['start_hour'] ?? 0 ) ) );
			printf( '<td><input name="mns_slots[%d][end_hour]" type="number" min="0" max="24" class="small-text" value="%s" /></td>', $i, esc_attr( (string) (int) ( $s['end_hour'] ?? 0 ) ) );
			echo '<td><label><input type="checkbox" name="mns_slots[' . $i . '][closed]" value="1" ' . checked( ! empty( $s['closed'] ), true, false ) . ' /> بسته</label></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * @param array<string,int> $weights Weights.
	 */
	private static function render_weights_editor( array $weights ): void {
		$labels = array(
			'prev'   => 'سابقه با بیمار',
			'rating' => 'امتیاز',
			'fair'   => 'عدالت نوبت',
			'cancel' => 'جریمه لغو',
		);
		echo '<div class="mns-weights" data-mns-weights>';
		$sum = 0;
		foreach ( $labels as $k => $lab ) {
			$v = isset( $weights[ $k ] ) ? (int) $weights[ $k ] : 0;
			$sum += $v;
			echo '<label class="mns-weights__row"><span class="mns-weights__label">' . esc_html( $lab ) . '</span>';
			echo ' <input type="range" min="0" max="100" name="mns_weights[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $v ) . '" data-mns-weight />';
			echo ' <output>' . esc_html( MNS_Admin_Ui::fa_n( $v ) ) . '</output></label>';
		}
		echo '<p class="description">مجموع زنده: <strong data-mns-weight-sum>' . esc_html( MNS_Admin_Ui::fa_n( $sum ) ) . '</strong> (باید ۱۰۰ باشد)</p></div>';
	}

	/**
	 * Dedicated regions tab: province checkboxes + per-city district rows.
	 *
	 * @param array<string,string> $errors Errors.
	 */
	private static function render_regions_tab( array $errors ): void {
		$active     = (array) MNS_Settings::get( 'reg_active' );
		$map        = (array) MNS_Settings::get( 'reg_districts' );
		$provs      = class_exists( 'MNS_Locations', true ) ? MNS_Locations::all_provinces() : array();
		$all_active = empty( $active );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-mns-settings-form data-mns-regions-form>';
		wp_nonce_field( 'mns_settings_save' );
		echo '<input type="hidden" name="action" value="mns_settings_save" />';
		echo '<input type="hidden" name="tab" value="regions" />';
		echo '<input type="hidden" name="mns_bool_section" value="1" />';

		self::card_start( 'مناطق و شهرها', self::lead_for( 'regions' ) );

		echo '<div class="mns-set-block" data-mns-reg-prov-block>';
		echo '<h3 class="mns-set-block__title">۱. استان‌های فعال</h3>';
		echo '<p class="description mns-set-block__hint">استان‌های تیک‌خورده در فرم سفارش و پنل پرستار دیده می‌شوند. اگر همه تیک باشند، همه‌ی استان‌ها فعال‌اند.</p>';
		if ( ! empty( $errors['reg_active'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $errors['reg_active'] ) . '</p></div>';
		}
		echo '<div class="mns-reg-toolbar">';
		echo '<label class="screen-reader-text" for="mns-reg-prov-q">جستجوی استان</label>';
		echo '<input type="search" id="mns-reg-prov-q" class="mns-reg-search" placeholder="جستجوی استان…" data-mns-reg-prov-q autocomplete="off" />';
		echo '<button type="button" class="button button-secondary" data-mns-reg-prov-all>انتخاب همه</button> ';
		echo '<button type="button" class="button button-secondary" data-mns-reg-prov-none>برداشتن همه</button>';
		echo '<span class="mns-reg-toolbar__meta" data-mns-reg-prov-count></span>';
		echo '</div>';
		echo '<div class="mns-reg-grid" role="group" aria-label="استان‌های فعال" data-mns-reg-prov-grid>';
		foreach ( $provs as $p ) {
			$code = (string) $p['code'];
			$name = (string) $p['name'];
			$id   = 'mns_reg_prov_' . strtolower( $code );
			$on   = $all_active || in_array( $code, $active, true );
			$q    = mb_strtolower( $name . ' ' . $code, 'UTF-8' );
			echo '<label class="mns-reg-chip" for="' . esc_attr( $id ) . '" data-mns-reg-chip data-q="' . esc_attr( $q ) . '">';
			echo '<input type="checkbox" name="mns[reg_active][]" id="' . esc_attr( $id ) . '" value="' . esc_attr( $code ) . '" ' . checked( $on, true, false ) . ' data-mns-reg-prov />';
			echo '<span class="mns-reg-chip__name">' . esc_html( $name ) . '</span>';
			echo '<span class="mns-reg-chip__code" dir="ltr">' . esc_html( $code ) . '</span>';
			echo '</label>';
		}
		echo '</div>';
		echo '<p class="mns-reg-empty is-hidden" data-mns-reg-prov-empty hidden>استانی با این جستجو پیدا نشد.</p>';
		echo '</div>';

		$thr_key  = class_exists( 'MNS_Locations', true ) ? MNS_Locations::tehran_districts_key() : 'THR|تهران';
		$canon    = class_exists( 'MNS_Locations', true ) ? MNS_Locations::tehran_districts() : array();
		$saved    = isset( $map[ $thr_key ] ) && is_array( $map[ $thr_key ] ) ? array_map( 'strval', $map[ $thr_key ] ) : array();
		$all_dist = empty( $saved ) || count( array_intersect( $canon, $saved ) ) >= count( $canon );

		echo '<div class="mns-set-block" data-mns-reg-dist-block>';
		echo '<h3 class="mns-set-block__title">۲. مناطق تهران</h3>';
		echo '<p class="description mns-set-block__hint">فقط تهران منطقه‌بندی دارد؛ همین ۲۲ منطقه‌ی شهرداری. مناطق تیک‌خورده در فرم سفارش دیده می‌شوند.</p>';
		if ( ! empty( $errors['reg_districts'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $errors['reg_districts'] ) . '</p></div>';
		}
		echo '<div class="mns-reg-toolbar">';
		echo '<label class="screen-reader-text" for="mns-reg-dist-q">جستجوی منطقه</label>';
		echo '<input type="search" id="mns-reg-dist-q" class="mns-reg-search" placeholder="جستجوی منطقه…" data-mns-reg-dist-q autocomplete="off" />';
		echo '<button type="button" class="button button-secondary" data-mns-reg-dist-all>انتخاب همه</button> ';
		echo '<button type="button" class="button button-secondary" data-mns-reg-dist-none>برداشتن همه</button>';
		echo '<span class="mns-reg-toolbar__meta" data-mns-reg-dist-count></span>';
		echo '</div>';
		echo '<div class="mns-reg-grid" role="group" aria-label="مناطق تهران" data-mns-reg-dist-grid>';
		foreach ( $canon as $i => $label ) {
			$id = 'mns_reg_dist_' . ( $i + 1 );
			$on = $all_dist || in_array( $label, $saved, true );
			$q  = mb_strtolower( $label, 'UTF-8' );
			echo '<label class="mns-reg-chip" for="' . esc_attr( $id ) . '" data-mns-reg-dist-chip data-q="' . esc_attr( $q ) . '">';
			echo '<input type="checkbox" name="mns_districts[' . esc_attr( $thr_key ) . '][]" id="' . esc_attr( $id ) . '" value="' . esc_attr( $label ) . '" ' . checked( $on, true, false ) . ' data-mns-reg-dist />';
			echo '<span class="mns-reg-chip__name">' . esc_html( $label ) . '</span>';
			echo '<span class="mns-reg-chip__idx" aria-hidden="true">' . esc_html( MNS_Admin_Ui::fa_n( $i + 1 ) ) . '</span>';
			echo '</label>';
		}
		echo '</div>';
		echo '<p class="mns-reg-empty is-hidden" data-mns-reg-dist-empty hidden>منطقه‌ای با این جستجو پیدا نشد.</p>';
		echo '</div>';

		echo '</section>';
		submit_button( 'ذخیره تنظیمات' );
		echo '</form>';
	}

	/**
	 * @param array<string,array<int,string>> $districts Map.
	 */
	private static function render_districts_editor( array $districts ): void {
		unset( $districts );
		// Legacy field-row path: regions tab uses render_regions_tab instead.
	}

	/**
	 * @param array<string,int> $remind Remind map.
	 */
	/**
	 * Discount editor: kind (percent / toman), amount, cap and (loyalty) validity in days.
	 *
	 * @param array<string,mixed> $val Current value.
	 */
	private static function render_discount_editor( string $key, array $val ): void {
		$cfg  = MNS_Discounts::clean_config( $val, 'disc_loyalty' === $key );
		$name = 'mns[' . $key . ']';
		echo '<div class="mns-disc-editor">';
		echo '<label>نوع <select name="' . esc_attr( $name . '[type]' ) . '" id="' . esc_attr( 'mns-' . $key ) . '">';
		echo '<option value="percent" ' . selected( $cfg['type'], 'percent', false ) . '>درصد</option>';
		echo '<option value="amount" ' . selected( $cfg['type'], 'amount', false ) . '>مبلغ ثابت (تومان)</option>';
		echo '</select></label> ';
		echo '<label>مقدار <input type="number" min="0" class="small-text mns-num" name="' . esc_attr( $name . '[value]' ) . '" value="' . esc_attr( (string) $cfg['value'] ) . '" /></label> ';
		echo '<label>سقف (تومان، ۰ = بدون سقف) <input type="number" min="0" class="regular-text mns-num" name="' . esc_attr( $name . '[cap]' ) . '" value="' . esc_attr( (string) $cfg['cap'] ) . '" /></label>';
		if ( 'disc_loyalty' === $key ) {
			echo ' <label>اعتبار <input type="number" min="1" max="365" class="small-text mns-num" name="' . esc_attr( $name . '[days]' ) . '" value="' . esc_attr( (string) $cfg['days'] ) . '" /> روز پس از پرشدن کارت</label>';
		}
		echo '</div>';
		echo '<p class="description">' . esc_html(
			'disc_loyalty' === $key
				? 'وقتی کارت وفاداری پر شود، این تخفیف خودکار روی فاکتور بعدی همان حساب اعمال می‌شود و کارت از صفر شروع می‌شود. مقدار ۰ یعنی خاموش.'
				: 'روی اولین فاکتور هر حساب خودکار اعمال می‌شود (یک بار برای هر شماره‌ی موبایل). مقدار ۰ یعنی خاموش.'
		) . '</p>';
	}

	private static function render_remind_editor( array $remind ): void {
		$after = isset( $remind['after_hours'] ) ? (int) $remind['after_hours'] : 72;
		$count = isset( $remind['count'] ) ? (int) $remind['count'] : 2;
		echo '<label class="mns-remind-row">اولین یادآوری پس از ';
		echo '<input type="number" min="1" max="720" name="mns_remind[after_hours]" value="' . esc_attr( (string) $after ) . '" class="small-text" /> ساعت از صدور</label><br />';
		echo '<label class="mns-remind-row">تعداد یادآوری ';
		echo '<input type="number" min="0" max="10" name="mns_remind[count]" value="' . esc_attr( (string) $count ) . '" class="small-text" /> بار</label>';
	}

	/**
	 * @param array<string,array<string,mixed>> $sms_defs SMS setting defs.
	 * @param array<string,string>              $errors Errors.
	 */
	private static function render_sms_tab( array $sms_defs, array $errors ): void {
		unset( $sms_defs );
		$catalog = MNS_Sms::events_catalog();
		$groups  = array(
			'admin'   => array(
				'title' => 'پیامک‌های ادمین',
				'lead'  => 'پیامک‌هایی که برای ادمین‌های انتخاب‌شده (و در صورت نیاز پرستار متقاضی) ارسال می‌شود. اگر کد پترن پر باشد از پترن فراز استفاده می‌شود؛ در غیر این صورت متن آزاد.',
			),
			'nurse'   => array(
				'title' => 'پیامک‌های پرستار',
				'lead'  => 'پیامک‌هایی که برای پرستار ارسال می‌شود (عضویت، تخصیص، لغو تخصیص).',
			),
			'patient' => array(
				'title' => 'پیامک‌های بیمار',
				'lead'  => 'پیامک‌هایی که برای بیمار / حساب سفارش ارسال می‌شود.',
			),
		);

		$enabled     = (bool) MNS_Settings::get( 'sms_enabled' );
		$admin_ids   = array_map( 'absint', (array) MNS_Settings::get( 'sms_admins' ) );
		$admin_users = get_users(
			array(
				'role'    => 'administrator',
				'orderby' => 'display_name',
				'number'  => 200,
			)
		);
		$msq_ready = class_exists( 'MSQ_Client' ) && is_callable( array( 'MSQ_Client', 'is_ready' ) ) && MSQ_Client::is_ready();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-mns-settings-form>';
		wp_nonce_field( 'mns_settings_save' );
		echo '<input type="hidden" name="action" value="mns_settings_save" />';
		echo '<input type="hidden" name="tab" value="sms" />';
		echo '<input type="hidden" name="mns_bool_section" value="1" />';
		echo '<div class="notice notice-info inline"><p>برای ساخت پترن، دکمه‌ی «کپی پترن فراز» زیر هر متن را بزنید و در پنل فراز اس‌ام‌اس جای‌گذاری کنید؛ متغیرها خودکار به شکل <code dir="ltr">%name%</code> درمی‌آیند و لینک‌ها همان‌طور ثابت می‌مانند. سپس کد پترن را در همان ردیف وارد کنید. اگر بعداً متن را عوض کردید، پترن را هم دوباره بسازید.</p></div>';

		$missing = MNS_Faraz_Patterns::unavailable_reason();
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		echo '<div class="mns-set-card mns-sms-bulk" data-mns-pattern-box data-nonce="' . esc_attr( wp_create_nonce( 'mns_sms_pattern' ) ) . '" data-host="' . esc_attr( $host ) . '">';
		echo '<h2 class="title">ساخت خودکار پترن در فراز</h2>';
		if ( '' !== $missing ) {
			echo '<p class="mns-sms-bulk__warn">' . esc_html( $missing ) . '</p>';
		} else {
			echo '<p class="mns-set-card__lead">پترن‌ها در حساب فراز ساخته می‌شوند و کدشان خودکار در همین صفحه ذخیره می‌شود. آدرس داخل متن‌ها <strong dir="ltr">' . esc_html( $host ) . '</strong> است؛ پترن نهایی را روی سایت اصلی بسازید.</p>';
		}
		echo '<p class="mns-sms-bulk__row"><button type="button" class="button button-primary" data-mns-make-all' . ( '' !== $missing ? ' disabled' : '' ) . '>ساخت همه‌ی پترن‌های خالی</button> <button type="button" class="button" data-mns-make-all="again"' . ( '' !== $missing ? ' disabled' : '' ) . '>ساخت دوباره‌ی همه</button> <span data-mns-make-progress aria-live="polite"></span></p>';
		echo '<ul class="mns-sms-bulk__errors" data-mns-make-errors></ul></div>';

		foreach ( $groups as $gid => $gmeta ) {
			self::card_start( $gmeta['title'], $gmeta['lead'] );

			if ( 'admin' === $gid ) {
				echo '<div class="mns-set-block">';
				echo '<h3 class="mns-set-block__title">تنظیمات مشترک ادمین</h3>';
				echo '<table class="form-table" role="presentation"><tbody>';
				echo '<tr class="' . ( ! empty( $errors['sms_enabled'] ) ? 'mns-field-error' : '' ) . '"><th scope="row">ارسال پیامک</th><td>';
				echo '<label for="mns_sms_enabled"><input type="checkbox" name="mns[sms_enabled]" id="mns_sms_enabled" value="1" ' . checked( $enabled, true, false ) . ' /> پیامک‌های خدمات پرستاری فعال باشد</label>';
				echo '</td></tr>';

				echo '<tr><th scope="row">وضعیت صف پیامک</th><td>';
				if ( $msq_ready && class_exists( 'MSQ_Admin' ) && class_exists( 'MSQ_Queue' ) ) {
					$counts  = MSQ_Queue::counts();
					$pending = (int) ( $counts['pending'] ?? 0 ) + (int) ( $counts['reserved'] ?? 0 );
					$dead    = (int) ( $counts['dead'] ?? 0 );
					echo '<p class="description" style="margin:0;">ارسال از طریق «صف پیامک Medyar» با تلاش مجدد خودکار — در صف: <strong>' . esc_html( (string) $pending ) . '</strong> · ناموفق: <strong>' . esc_html( (string) $dead ) . '</strong>';
					echo ' · <a href="' . esc_url( MSQ_Admin::url( array( 'channel' => 'nursing' ) ) ) . '">گزارش ارسال پیامک‌های پرستاری</a></p>';
				} elseif ( $msq_ready ) {
					echo '<p class="description" style="margin:0;">صف پیامک Medyar آماده است.</p>';
				} else {
					echo '<p class="description" style="margin:0;color:#b32d2e;">افزونه‌ی medyar-sms-queue آماده نیست — پیامک‌ها ارسال نمی‌شوند.</p>';
				}
				echo '</td></tr>';

				echo '<tr class="' . ( ! empty( $errors['sms_admins'] ) ? 'mns-field-error' : '' ) . '"><th scope="row">گیرندگان</th><td>';
				if ( empty( $admin_users ) ) {
					echo '<p class="description" style="margin:0;">کاربری با نقش مدیرکل یافت نشد.</p>';
				} else {
					echo '<div class="mns-admin-picker" id="mns-admin-sms-recipients">';
					foreach ( $admin_users as $admin_user ) {
						if ( ! $admin_user instanceof WP_User ) {
							continue;
						}
						$uid     = (int) $admin_user->ID;
						$display = $admin_user->display_name ?: $admin_user->user_login;
						$mobile  = '';
						foreach ( array( 'billing_phone', 'drplus_mobile', 'mobile' ) as $mk ) {
							$v = get_user_meta( $uid, $mk, true );
							if ( is_string( $v ) && '' !== trim( $v ) ) {
								$mobile = trim( $v );
								break;
							}
						}
						$input_id = 'mns_sms_admin_' . $uid;
						echo '<label class="mns-admin-picker__item" for="' . esc_attr( $input_id ) . '">';
						echo '<input type="checkbox" name="mns[sms_admins][]" id="' . esc_attr( $input_id ) . '" value="' . esc_attr( (string) $uid ) . '" ' . checked( in_array( $uid, $admin_ids, true ), true, false ) . ' />';
						echo get_avatar( $uid, 32, '', $display, array( 'class' => 'mns-admin-picker__avatar' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo '<span class="mns-admin-picker__meta"><span class="mns-admin-picker__name">' . esc_html( $display ) . '</span>';
						echo '<span class="mns-admin-picker__sub">@' . esc_html( $admin_user->user_login );
						if ( '' !== $mobile ) {
							echo ' · <span dir="ltr">' . esc_html( $mobile ) . '</span>';
						} else {
							echo ' · <span class="mns-admin-picker__no-mobile">بدون موبایل</span>';
						}
						echo '</span></span></label>';
					}
					echo '</div>';
					echo '<p class="description">فقط کاربران با نقش مدیرکل. شماره از فیلد Billing phone (تلفن صورتحساب) خوانده می‌شود؛ ادمین بدون این فیلد پیامک نمی‌گیرد.</p>';
				}
				echo '</td></tr></tbody></table></div>';
			}

			$n = 0;
			foreach ( $catalog as $evt => $meta ) {
				if ( ( $meta['group'] ?? '' ) !== $gid ) {
					continue;
				}
				++$n;
				self::render_sms_event_item( $evt, $meta, $n );
			}
			echo '</section>';
		}

		submit_button( 'ذخیره تنظیمات' );
		echo '</form>';
		self::render_sms_log_hint();
	}

	/**
	 * One ARP-style SMS event block (free text + optional Faraz pattern).
	 *
	 * @param array{title?:string,hint?:string,vars?:array<int,string>} $meta Meta.
	 */
	private static function render_sms_event_item( string $evt, array $meta, int $n ): void {
		$pkey = 'sms_pattern_' . $evt;
		$tkey = 'sms_template_' . $evt;
		$pat  = (string) MNS_Settings::get( $pkey );
		$tpl  = (string) MNS_Settings::get( $tkey );
		if ( '' === trim( $tpl ) && class_exists( 'MNS_Sms', true ) ) {
			$tpl = MNS_Sms::default_template( $evt );
		}
		$vars = array_map( 'strval', (array) ( $meta['vars'] ?? array() ) );
		$hint = (string) ( $meta['hint'] ?? '' );

		echo '<div class="mns-set-block">';
		echo '<h3 class="mns-set-block__title">' . esc_html( MNS_Admin_Ui::fa_n( $n ) . '. ' . (string) ( $meta['title'] ?? $evt ) ) . '</h3>';
		if ( '' !== $hint ) {
			echo '<p class="description mns-set-block__hint">' . esc_html( $hint ) . '</p>';
		}
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row"><label for="' . esc_attr( $tkey ) . '">متن پیامک</label></th><td>';
		echo '<textarea name="mns[' . esc_attr( $tkey ) . ']" id="' . esc_attr( $tkey ) . '" class="large-text" rows="4">' . esc_textarea( $tpl ) . '</textarea>';
		if ( $vars ) {
			echo '<p class="description">متغیرها (برای درج کلیک کنید): ';
			$parts = array();
			foreach ( $vars as $v ) {
				$token   = '{' . $v . '}';
				$parts[] = '<button type="button" class="button-link mns-insert-var" data-target="' . esc_attr( $tkey ) . '" data-var="' . esc_attr( $token ) . '"><code>' . esc_html( $token ) . '</code></button>';
			}
			echo implode( '، ', $parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</p>';
		}
		echo '<p class="mns-sms-copy"><button type="button" class="button" data-mns-copy-pattern="' . esc_attr( $tkey ) . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span data-mns-copy-label>کپی پترن فراز</span></button>';
		echo ' <button type="button" class="button button-secondary" data-mns-make-pattern="' . esc_attr( $evt ) . '"' . ( '' !== MNS_Faraz_Patterns::unavailable_reason() ? ' disabled' : '' ) . '><span class="dashicons dashicons-cloud-upload" aria-hidden="true"></span><span data-mns-make-label>ساخت پترن در فراز</span></button>';
		echo '<span class="mns-sms-copy__msg" data-mns-make-msg aria-live="polite"></span></p>';
		echo '<p class="description mns-sms-counter" data-for="' . esc_attr( $tkey ) . '" aria-live="polite"></p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="' . esc_attr( $pkey ) . '">کد پترن فراز</label></th><td>';
		echo '<input type="text" name="mns[' . esc_attr( $pkey ) . ']" id="' . esc_attr( $pkey ) . '" class="regular-text" dir="ltr" autocomplete="off" value="' . esc_attr( $pat ) . '" placeholder="خالی = ارسال متن آزاد" />';
		echo '<p class="description">اگر پر باشد، به‌جای متن آزاد از پترن فراز ارسال می‌شود.';
		if ( $vars ) {
			echo ' متغیرهای پترن: <code dir="ltr">' . esc_html( implode( ', ', $vars ) ) . '</code>';
		}
		echo '</p></td></tr>';
		echo '</tbody></table></div>';
	}

	private static function render_sms_test(): void {
		$test = get_transient( 'mns_sms_test_' . get_current_user_id() );
		if ( false !== $test ) {
			delete_transient( 'mns_sms_test_' . get_current_user_id() );
		}
		$catalog   = MNS_Sms::events_catalog();
		$msq_ready = class_exists( 'MSQ_Client' ) && is_callable( array( 'MSQ_Client', 'is_ready' ) ) && MSQ_Client::is_ready();
		$admin_phone = '';
		$user        = wp_get_current_user();
		if ( $user && $user->ID ) {
			foreach ( array( 'billing_phone', 'drplus_mobile', 'mobile' ) as $mk ) {
				$v = get_user_meta( $user->ID, $mk, true );
				if ( is_string( $v ) && $v ) {
					$admin_phone = $v;
					break;
				}
			}
		}

		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>ارسال پیامک آزمایشی</h2></div><div class="inside mns-set-test">';
		if ( is_array( $test ) ) {
			$class = ! empty( $test['ok'] ) ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . esc_html( (string) ( $test['message'] ?? '' ) ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mns_sms_test' );
		echo '<input type="hidden" name="action" value="mns_sms_test" />';
		echo '<p>متن/پترن ذخیره‌شده با مقادیر نمونه به این شماره فرستاده می‌شود (حتی اگر ارسال خودکار خاموش باشد).</p>';
		echo '<p><label for="mns-test-event" class="screen-reader-text">کدام پیامک</label>';
		echo '<select name="event" id="mns-test-event" class="widefat" ' . disabled( ! $msq_ready, true, false ) . '>';
		$opt_labels = array( 'admin' => 'ادمین', 'nurse' => 'پرستار', 'patient' => 'بیمار' );
		foreach ( $opt_labels as $og => $olab ) {
			echo '<optgroup label="' . esc_attr( $olab ) . '">';
			foreach ( $catalog as $evt => $meta ) {
				if ( ( $meta['group'] ?? '' ) !== $og ) {
					continue;
				}
				echo '<option value="' . esc_attr( $evt ) . '">' . esc_html( (string) $meta['title'] ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '</select></p>';
		echo '<p><label for="mns-test-phone" class="screen-reader-text">شماره موبایل</label>';
		echo '<input type="tel" name="phone" id="mns-test-phone" class="widefat" dir="ltr" placeholder="09123456789" required value="' . esc_attr( $admin_phone ) . '" ' . disabled( ! $msq_ready, true, false ) . ' /></p>';
		submit_button( 'ارسال آزمایشی', 'secondary', 'submit', false, $msq_ready ? array() : array( 'disabled' => 'disabled' ) );
		echo '</form>';
		echo '<p class="description">بدون پترن و بدون متن آزاد ارسال نمی‌شود.</p>';
		echo '</div></div>';
	}

	private static function render_sms_log_hint(): void {
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>لاگ پیامک</h2></div><div class="inside">';
		if ( class_exists( 'MSQ_Client', false ) ) {
			echo '<p>صف و لاگ ارسال در افزونه‌ی <strong>medyar-sms-queue</strong> نگه داشته می‌شود؛ اینجا تکرار نمی‌شود.</p>';
		} else {
			echo '<p class="description">MSQ در دسترس نیست. هشدارهای محلی در لاگ چرخشی MNS (`pattern_missing` / `msq_unavailable`) ثبت می‌شوند.</p>';
		}
		if ( class_exists( 'MNS_Log', true ) && method_exists( 'MNS_Log', 'tail' ) ) {
			// optional
		}
		$lines = array();
		if ( class_exists( 'MNS_Log', true ) && method_exists( 'MNS_Log', 'all' ) ) {
			foreach ( array_reverse( MNS_Log::all() ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$msg = (string) ( $row['message'] ?? '' );
				$smsish = ( false !== strpos( $msg, 'sms' ) || false !== strpos( $msg, 'pattern' ) || false !== strpos( $msg, 'msq' ) );
				if ( ! $smsish ) {
					continue;
				}
				$lines[] = $row;
				if ( count( $lines ) >= 30 ) {
					break;
				}
			}
		}
		if ( $lines ) {
			echo '<table class="widefat striped"><thead><tr><th>زمان</th><th>پیام</th><th>جزئیات</th></tr></thead><tbody>';
			foreach ( $lines as $row ) {
				$ts = (int) ( $row['time'] ?? 0 );
				$dt = $ts > 0 ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
				echo '<tr><td>' . esc_html( MNS_Admin_Ui::jdate( $dt, true ) ) . '</td>';
				echo '<td><code>' . esc_html( (string) ( $row['message'] ?? '' ) ) . '</code></td>';
				$ctx = isset( $row['context'] ) ? wp_json_encode( $row['context'], JSON_UNESCAPED_UNICODE ) : '';
				if ( is_string( $ctx ) && false !== strpos( $ctx, 'token' ) ) {
					$ctx = preg_replace( '/"(token|api_key|password)"\s*:\s*"[^"]*"/i', '"$1":"***"', $ctx );
				}
				echo '<td><code dir="ltr">' . esc_html( is_string( $ctx ) ? $ctx : '' ) . '</code></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			MNS_Admin_Ui::empty_state( 'لاگ پیامک محلی خالی است.', 'dashicons-email-alt' );
		}
		echo '</div></div>';
	}

	private static function render_history_panel(): void {
		$pack = MNS_Audit::query(
			array(
				'entity' => 'setting',
				'p'      => 1,
				'per'    => 5,
			)
		);
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2>آخرین تغییرات</h2></div><div class="inside">';
		if ( empty( $pack['rows'] ) ) {
			MNS_Admin_Ui::empty_state( 'هنوز تغییری ثبت نشده.', 'dashicons-backup' );
		} else {
			echo '<ul class="mns-settings-history">';
			foreach ( $pack['rows'] as $r ) {
				$diff = MNS_Audit::diff_lines(
					is_array( $r['before_arr'] ?? null ) ? $r['before_arr'] : array(),
					is_array( $r['after_arr'] ?? null ) ? $r['after_arr'] : array()
				);
				echo '<li><strong>' . esc_html( MNS_Admin_Ui::jdate( (string) ( $r['created_at'] ?? '' ), true ) ) . '</strong> — ';
				echo esc_html( MNS_Admin_Ui::user_name( (int) ( $r['actor_user_id'] ?? 0 ) ) );
				if ( $diff ) {
					echo '<div class="mns-muted">' . esc_html( implode( ' · ', array_slice( $diff, 0, 3 ) ) ) . '</div>';
				}
				echo '</li>';
			}
			echo '</ul>';
			echo '<p><a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_AUDIT, array( 'entity' => 'setting' ) ) ) . '">مشاهده‌ی کامل</a></p>';
		}
		echo '</div></div>';
	}
}
