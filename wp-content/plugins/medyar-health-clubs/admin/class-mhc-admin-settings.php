<?php
/**
 * Admin settings — general tab and SMS tab.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Settings {

	public static function boot(): void {
		add_action( 'admin_post_mhc_settings_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mhc_sms_test', array( __CLASS__, 'handle_sms_test' ) );
	}

	public static function handle_save(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این کار را ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_settings_save' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['tab'] ) ) : 'general';
		if ( 'sms' === $tab ) {
			self::save_sms();
			return;
		}

		$before = MHC_Settings::all();
		$price  = isset( $_POST['mhc_price'] ) ? absint( wp_unslash( $_POST['mhc_price'] ) ) : (int) MHC_Settings::get( 'price' );
		$share  = isset( $_POST['mhc_doctor_share_percent'] ) ? absint( wp_unslash( $_POST['mhc_doctor_share_percent'] ) ) : (int) MHC_Settings::get( 'doctor_share_percent' );
		if ( $share > 100 ) {
			$share = 100;
		}
		$sms_mode = isset( $_POST['mhc_sms_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['mhc_sms_mode'] ) ) : 'log_only';
		if ( ! in_array( $sms_mode, array( 'log_only', 'live' ), true ) ) {
			$sms_mode = 'log_only';
		}
		$pay_test = isset( $_POST['mhc_payment_test_mode'] ) ? 1 : 0;
		$assign   = isset( $_POST['mhc_assignment_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['mhc_assignment_mode'] ) ) : 'manual';
		if ( ! in_array( $assign, array( 'manual', 'auto' ), true ) ) {
			$assign = 'manual';
		}
		$patient_rules = isset( $_POST['mhc_rules_text'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['mhc_rules_text'] ) ) : (string) MHC_Settings::get( 'rules_text' );
		$rules         = isset( $_POST['mhc_doctor_rules_text'] ) ? wp_kses_post( wp_unslash( (string) $_POST['mhc_doctor_rules_text'] ) ) : (string) MHC_Settings::get( 'doctor_rules_text' );
		$reasons       = self::lines_from_post( 'mhc_doctor_reject_reasons' );
		if ( ! $reasons ) {
			$reasons = MHC_Settings::reject_reasons();
		}
		$specs = self::lines_from_post( 'mhc_specialties' );
		if ( ! $specs ) {
			$specs = MHC_Settings::specialties();
		}
		$prev_patient = (string) MHC_Settings::get( 'rules_text' );
		$patient_ver  = (string) MHC_Settings::get( 'rules_version' );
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
				'price'                 => $price,
				'doctor_share_percent'  => $share,
				'sms_mode'              => $sms_mode,
				'payment_test_mode'     => $pay_test,
				'assignment_mode'       => $assign,
				'rules_text'            => $patient_rules,
				'rules_version'         => $patient_ver,
				'doctor_rules_text'     => $rules,
				'doctor_rules_version'  => $rules_ver,
				'doctor_reject_reasons' => $reasons,
				'specialties'           => $specs,
			)
		);

		MHC_Audit::log(
			'settings_save',
			'setting',
			0,
			array(
				'price'                => $before['price'] ?? null,
				'doctor_share_percent' => $before['doctor_share_percent'] ?? null,
				'sms_mode'             => $before['sms_mode'] ?? null,
				'payment_test_mode'    => $before['payment_test_mode'] ?? null,
			),
			array(
				'price'                => $price,
				'doctor_share_percent' => $share,
				'sms_mode'             => $sms_mode,
				'payment_test_mode'    => $pay_test,
			)
		);

		self::redirect_tab( 'general' );
	}

	private static function save_sms(): void {
		$posted = isset( $_POST['mhc_sms'] ) && is_array( $_POST['mhc_sms'] ) ? wp_unslash( $_POST['mhc_sms'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$sms    = array();
		foreach ( MHC_Sms::events() as $event => $meta ) {
			$row = isset( $posted[ $event ] ) && is_array( $posted[ $event ] ) ? $posted[ $event ] : array();
			$text = isset( $row['text'] ) ? sanitize_textarea_field( (string) $row['text'] ) : '';
			$sms[ $event ] = array(
				'enabled' => empty( $row['enabled'] ) ? 0 : 1,
				'text'    => $text,
				'pattern' => isset( $row['pattern'] ) ? sanitize_text_field( (string) $row['pattern'] ) : '',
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
				'sms'          => $sms,
				'admin_phones' => array_values( array_unique( $phones ) ),
			)
		);
		MHC_Audit::log( 'settings_sms', 'setting', 0, null, array( 'events' => array_keys( $sms ) ) );
		self::redirect_tab( 'sms' );
	}

	public static function handle_sms_test(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این کار را ندارید.', 'medyar-health-clubs' ) );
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

	public static function render_page(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'general', 'sms' ), true ) ) {
			$tab = 'general';
		}
		$ok = isset( $_GET['updated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap"><h1>' . esc_html__( 'تنظیمات باشگاه‌های سلامت', 'medyar-health-clubs' ) . '</h1>';
		echo MHC_Admin_UI::hint( 'تب عمومی قیمت و حالت پیامک را نگه می‌دارد. متن هر رویداد و ارسال آزمایشی در تب پیامک‌هاست.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $ok ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'تنظیمات ذخیره شد.', 'medyar-health-clubs' ) . '</p></div>';
		}
		echo '<h2 class="nav-tab-wrapper">';
		echo '<a class="nav-tab' . ( 'general' === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_SETTINGS . '&tab=general' ) ) . '">' . esc_html__( 'عمومی', 'medyar-health-clubs' ) . '</a>';
		echo '<a class="nav-tab' . ( 'sms' === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_SETTINGS . '&tab=sms' ) ) . '">' . esc_html__( 'پیامک‌ها', 'medyar-health-clubs' ) . '</a>';
		echo '</h2>';

		if ( 'sms' === $tab ) {
			self::render_sms_tab();
			echo '</div>';
			return;
		}
		self::render_general_tab();
		echo '</div>';
	}

	private static function render_general_tab(): void {
		$price   = (int) MHC_Settings::get( 'price' );
		$share   = (int) MHC_Settings::get( 'doctor_share_percent' );
		$sms     = (string) MHC_Settings::get( 'sms_mode' );
		$ptest   = (int) MHC_Settings::get( 'payment_test_mode' );
		$assign  = (string) MHC_Settings::get( 'assignment_mode' );
		$prules  = (string) MHC_Settings::get( 'rules_text' );
		if ( '' === trim( $prules ) ) {
			$prules = MHC_Rules::default_patient_text();
		}
		$rules   = (string) MHC_Settings::get( 'doctor_rules_text' );
		$reasons = implode( "\n", MHC_Settings::reject_reasons() );
		$specs   = implode( "\n", MHC_Settings::specialties() );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mhc_settings_save' );
		echo '<input type="hidden" name="action" value="mhc_settings_save" />';
		echo '<input type="hidden" name="tab" value="general" />';
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row"><label for="mhc_price">' . esc_html__( 'مبلغ دوره (تومان)', 'medyar-health-clubs' ) . '</label></th>';
		echo '<td><input name="mhc_price" id="mhc_price" type="number" min="0" step="1000" class="regular-text" value="' . esc_attr( (string) $price ) . '" /></td></tr>';

		echo '<tr><th scope="row"><label for="mhc_doctor_share_percent">' . esc_html__( 'سهم پزشک (٪)', 'medyar-health-clubs' ) . '</label></th>';
		echo '<td><input name="mhc_doctor_share_percent" id="mhc_doctor_share_percent" type="number" min="0" max="100" class="small-text" value="' . esc_attr( (string) $share ) . '" /></td></tr>';

		echo '<tr><th scope="row"><label for="mhc_sms_mode">' . esc_html__( 'حالت پیامک', 'medyar-health-clubs' ) . '</label></th><td>';
		echo '<select name="mhc_sms_mode" id="mhc_sms_mode">';
		echo '<option value="log_only"' . selected( $sms, 'log_only', false ) . '>' . esc_html__( 'فقط لاگ (بدون ارسال واقعی)', 'medyar-health-clubs' ) . '</option>';
		echo '<option value="live"' . selected( $sms, 'live', false ) . '>' . esc_html__( 'ارسال واقعی', 'medyar-health-clubs' ) . '</option>';
		echo '</select></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'پرداخت آزمایشی', 'medyar-health-clubs' ) . '</th><td>';
		echo '<label><input type="checkbox" name="mhc_payment_test_mode" value="1" ' . checked( 1, $ptest, false ) . ' /> ';
		echo esc_html__( 'فعال (فقط روی develop و فقط برای مدیر)', 'medyar-health-clubs' ) . '</label>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="mhc_assignment_mode">' . esc_html__( 'حالت تخصیص پزشک', 'medyar-health-clubs' ) . '</label></th><td>';
		echo '<select name="mhc_assignment_mode" id="mhc_assignment_mode">';
		echo '<option value="manual"' . selected( $assign, 'manual', false ) . '>' . esc_html__( 'دستی (صف تخصیص)', 'medyar-health-clubs' ) . '</option>';
		echo '<option value="auto"' . selected( $assign, 'auto', false ) . '>' . esc_html__( 'خودکار (هم‌شهر / هم‌استان)', 'medyar-health-clubs' ) . '</option>';
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="mhc_specialties">' . esc_html__( 'تخصص‌های پزشک', 'medyar-health-clubs' ) . '</label></th>';
		echo '<td><textarea name="mhc_specialties" id="mhc_specialties" class="large-text" rows="5">' . esc_textarea( $specs ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'هر تخصص در یک خط؛ در فرم عضویت و پروفایل پزشک به‌صورت کشو نشان داده می‌شود.', 'medyar-health-clubs' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="mhc_rules_text">' . esc_html__( 'متن قوانین بیمار (P-03b)', 'medyar-health-clubs' ) . '</label></th>';
		echo '<td><textarea name="mhc_rules_text" id="mhc_rules_text" class="large-text" rows="10" dir="rtl">' . esc_textarea( $prules ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'ساختار مثل منشور پرستار: «۱. عنوان» و «۱ـ۱. بند». با تغییر متن، نسخهٔ رضایت بالا می‌رود.', 'medyar-health-clubs' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="mhc_doctor_rules_text">' . esc_html__( 'متن قوانین پزشکان', 'medyar-health-clubs' ) . '</label></th>';
		echo '<td><textarea name="mhc_doctor_rules_text" id="mhc_doctor_rules_text" class="large-text" rows="8">' . esc_textarea( $rules ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'در صفحهٔ /bp-club-doctor-rules/ نشان داده می‌شود. با تغییر متن، نسخهٔ پذیرش یک واحد بالا می‌رود.', 'medyar-health-clubs' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="mhc_doctor_reject_reasons">' . esc_html__( 'دلایل آمادهٔ رد پزشک', 'medyar-health-clubs' ) . '</label></th>';
		echo '<td><textarea name="mhc_doctor_reject_reasons" id="mhc_doctor_reject_reasons" class="large-text" rows="6">' . esc_textarea( $reasons ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'هر دلیل در یک خط.', 'medyar-health-clubs' ) . '</p></td></tr>';

		echo '</tbody></table>';
		submit_button( __( 'ذخیرهٔ تنظیمات', 'medyar-health-clubs' ) );
		echo '</form>';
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
				'lead'  => 'پرداخت، پایش، نسخه و دعوت. ارسال واقعی‌شان در فازهای بعد به این متن‌ها وصل می‌شود.',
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

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mhc_settings_save' );
		echo '<input type="hidden" name="action" value="mhc_settings_save" />';
		echo '<input type="hidden" name="tab" value="sms" />';
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'حالت فعلی:', 'medyar-health-clubs' ) . ' <strong>' . esc_html( 'live' === $mode ? __( 'ارسال واقعی', 'medyar-health-clubs' ) : __( 'فقط لاگ', 'medyar-health-clubs' ) ) . '</strong>. ';
		echo esc_html__( 'در حالت فقط لاگ، متن کامل در پایین همین صفحه می‌ماند و پیامک واقعی نمی‌رود.', 'medyar-health-clubs' ) . '</p></div>';

		echo '<h2>' . esc_html__( 'گیرندگان مدیر', 'medyar-health-clubs' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'شماره از فیلد موبایل حساب خوانده می‌شود. شمارهٔ اضافه را هر کدام در یک خط بنویسید.', 'medyar-health-clubs' ) . '</p>';
		if ( $admin_users ) {
			echo '<div style="display:flex;flex-wrap:wrap;gap:8px 16px;margin:8px 0 12px">';
			foreach ( $admin_users as $admin_user ) {
				if ( ! $admin_user instanceof WP_User ) {
					continue;
				}
				$uid = (int) $admin_user->ID;
				echo '<label><input type="checkbox" name="mhc_admin_ids[]" value="' . esc_attr( (string) $uid ) . '" ' . checked( in_array( $uid, $admin_ids, true ), true, false ) . ' /> ';
				echo esc_html( $admin_user->display_name ? $admin_user->display_name : $admin_user->user_login );
				$mobile = MHC_Sms::user_phone( $uid );
				if ( '' !== $mobile ) {
					echo ' <span dir="ltr">' . esc_html( $mobile ) . '</span>';
				} else {
					echo ' <span>' . esc_html__( '(بدون موبایل)', 'medyar-health-clubs' ) . '</span>';
				}
				echo '</label>';
			}
			echo '</div>';
		}
		echo '<p><label for="mhc_admin_extra">' . esc_html__( 'شماره‌های اضافه', 'medyar-health-clubs' ) . '</label><br />';
		echo '<textarea name="mhc_admin_extra" id="mhc_admin_extra" class="large-text" rows="3" dir="ltr">' . esc_textarea( implode( "\n", $extra_lines ) ) . '</textarea></p>';

		$n = 0;
		foreach ( $groups as $gid => $gmeta ) {
			echo '<h2>' . esc_html( $gmeta['title'] ) . '</h2>';
			echo '<p class="description">' . esc_html( $gmeta['lead'] ) . '</p>';
			foreach ( MHC_Sms::events() as $event => $meta ) {
				if ( ( $meta['group'] ?? '' ) !== $gid ) {
					continue;
				}
				++$n;
				$cfg  = MHC_Sms::config( $event );
				$tkey = 'mhc_sms_' . $event . '_text';
				$pkey = 'mhc_sms_' . $event . '_pattern';
				echo '<div class="postbox" style="margin-top:12px"><div class="postbox-header"><h2 style="padding:8px 12px">' . esc_html( (string) $n . '. ' . (string) $meta['title'] ) . '</h2></div><div class="inside">';
				if ( ! empty( $meta['hint'] ) ) {
					echo '<p class="description">' . esc_html( (string) $meta['hint'] ) . '</p>';
				}
				echo '<p><label><input type="hidden" name="mhc_sms[' . esc_attr( $event ) . '][enabled]" value="0" />';
				echo '<input type="checkbox" name="mhc_sms[' . esc_attr( $event ) . '][enabled]" value="1" ' . checked( 1, (int) $cfg['enabled'], false ) . ' /> ';
				echo esc_html__( 'این پیامک روشن باشد', 'medyar-health-clubs' ) . '</label></p>';
				echo '<p><label for="' . esc_attr( $tkey ) . '">' . esc_html__( 'متن پیامک', 'medyar-health-clubs' ) . '</label><br />';
				echo '<textarea name="mhc_sms[' . esc_attr( $event ) . '][text]" id="' . esc_attr( $tkey ) . '" class="large-text" rows="4">' . esc_textarea( $cfg['text'] ) . '</textarea></p>';
				$vars = (array) ( $meta['vars'] ?? array() );
				if ( $vars ) {
					echo '<p>' . esc_html__( 'متغیرها:', 'medyar-health-clubs' ) . ' ';
					foreach ( $vars as $var ) {
						$token = '{' . $var . '}';
						echo '<button type="button" class="button button-small" data-mhc-insert="' . esc_attr( $tkey ) . '" data-mhc-token="' . esc_attr( $token ) . '"><code>' . esc_html( $token ) . '</code></button> ';
					}
					echo '</p>';
				}
				echo '<p><button type="button" class="button" data-mhc-copy="' . esc_attr( $tkey ) . '">' . esc_html__( 'کپی پترن فراز', 'medyar-health-clubs' ) . '</button> <span data-mhc-copy-msg></span></p>';
				echo '<p><label for="' . esc_attr( $pkey ) . '">' . esc_html__( 'کد پترن', 'medyar-health-clubs' ) . '</label><br />';
				echo '<input type="text" name="mhc_sms[' . esc_attr( $event ) . '][pattern]" id="' . esc_attr( $pkey ) . '" class="regular-text" dir="ltr" value="' . esc_attr( $cfg['pattern'] ) . '" placeholder="' . esc_attr__( 'خالی = متن آزاد', 'medyar-health-clubs' ) . '" /></p>';
				echo '</div></div>';
			}
		}
		submit_button( __( 'ذخیرهٔ پیامک‌ها', 'medyar-health-clubs' ) );
		echo '</form>';

		self::render_sms_test();
		self::render_sms_log();
	}

	private static function render_sms_test(): void {
		$test = get_transient( 'mhc_sms_test_' . get_current_user_id() );
		if ( false !== $test ) {
			delete_transient( 'mhc_sms_test_' . get_current_user_id() );
		}
		$phone = MHC_Sms::user_phone( get_current_user_id() );
		echo '<div class="postbox" style="margin-top:16px"><div class="postbox-header"><h2 style="padding:8px 12px">' . esc_html__( 'ارسال آزمایشی', 'medyar-health-clubs' ) . '</h2></div><div class="inside">';
		if ( is_array( $test ) ) {
			$class = ! empty( $test['ok'] ) ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . esc_html( (string) ( $test['message'] ?? '' ) ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mhc_sms_test' );
		echo '<input type="hidden" name="action" value="mhc_sms_test" />';
		echo '<p>' . esc_html__( 'متن ذخیره‌شده با مقادیر نمونه فرستاده می‌شود. در حالت فقط لاگ، فقط در لاگ باشگاه می‌نشیند.', 'medyar-health-clubs' ) . '</p>';
		echo '<p><label for="mhc-test-event" class="screen-reader-text">' . esc_html__( 'رویداد', 'medyar-health-clubs' ) . '</label>';
		echo '<select name="event" id="mhc-test-event">';
		$labels = array(
			'admin'   => 'مدیر',
			'doctor'  => 'پزشک',
			'patient' => 'بیمار',
		);
		foreach ( $labels as $gid => $glabel ) {
			echo '<optgroup label="' . esc_attr( $glabel ) . '">';
			foreach ( MHC_Sms::events() as $event => $meta ) {
				if ( ( $meta['group'] ?? '' ) !== $gid ) {
					continue;
				}
				echo '<option value="' . esc_attr( $event ) . '">' . esc_html( (string) $meta['title'] ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '</select></p>';
		echo '<p><input type="tel" name="phone" class="regular-text" dir="ltr" required value="' . esc_attr( $phone ) . '" placeholder="09123456789" /></p>';
		submit_button( __( 'ارسال آزمایشی', 'medyar-health-clubs' ), 'secondary', 'submit', false );
		echo '</form></div></div>';
	}

	private static function render_sms_log(): void {
		$rows = MHC_Sms::log_tail( 30 );
		echo '<div class="postbox" style="margin-top:16px"><div class="postbox-header"><h2 style="padding:8px 12px">' . esc_html__( 'لاگ پیامک باشگاه', 'medyar-health-clubs' ) . '</h2></div><div class="inside">';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'هنوز پیامی ثبت نشده است.', 'medyar-health-clubs' ) . '</p></div></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'زمان', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'رویداد', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'شماره', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'متن', 'medyar-health-clubs' ) . '</th><th>' . esc_html__( 'حالت', 'medyar-health-clubs' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			echo '<tr>';
			echo '<td>' . esc_html( (string) ( $row['time'] ?? '' ) ) . '</td>';
			echo '<td><code>' . esc_html( (string) ( $row['event'] ?? '' ) ) . '</code>';
			if ( ! empty( $row['test'] ) ) {
				echo ' <em>' . esc_html__( 'آزمایشی', 'medyar-health-clubs' ) . '</em>';
			}
			echo '</td>';
			echo '<td dir="ltr">' . esc_html( (string) ( $row['phone'] ?? '' ) ) . '</td>';
			echo '<td>' . nl2br( esc_html( (string) ( $row['body'] ?? '' ) ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $row['mode'] ?? '' ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div></div>';
	}
}
