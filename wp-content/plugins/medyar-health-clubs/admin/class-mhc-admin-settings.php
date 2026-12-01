<?php
/**
 * Admin settings — general tab (phase 1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_Settings {

	public static function boot(): void {
		add_action( 'admin_post_mhc_settings_save', array( __CLASS__, 'handle_save' ) );
	}

	public static function handle_save(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این کار را ندارید.', 'medyar-health-clubs' ) );
		}
		check_admin_referer( 'mhc_settings_save' );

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

		MHC_Settings::update_many(
			array(
				'price'                => $price,
				'doctor_share_percent' => $share,
				'sms_mode'             => $sms_mode,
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

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => MHC_Admin_Menu::SLUG_SETTINGS,
					'tab'     => 'general',
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function render_page(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'شما اجازهٔ این صفحه را ندارید.', 'medyar-health-clubs' ) );
		}
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$price = (int) MHC_Settings::get( 'price' );
		$share = (int) MHC_Settings::get( 'doctor_share_percent' );
		$sms   = (string) MHC_Settings::get( 'sms_mode' );
		$ptest   = (int) MHC_Settings::get( 'payment_test_mode' );
		$ok    = isset( $_GET['updated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap"><h1>' . esc_html__( 'تنظیمات باشگاه‌های سلامت', 'medyar-health-clubs' ) . '</h1>';
		echo MHC_Admin_UI::hint( 'در فاز ۱ فقط تب عمومی فعال است. بقیهٔ تب‌ها در فازهای بعد اضافه می‌شوند.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( $ok ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'تنظیمات ذخیره شد.', 'medyar-health-clubs' ) . '</p></div>';
		}

		echo '<h2 class="nav-tab-wrapper">';
		echo '<a class="nav-tab nav-tab-active" href="' . esc_url( admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_SETTINGS . '&tab=general' ) ) . '">' . esc_html__( 'عمومی', 'medyar-health-clubs' ) . '</a>';
		echo '</h2>';

		if ( 'general' !== $tab ) {
			$tab = 'general';
		}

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

		echo '</tbody></table>';
		submit_button( __( 'ذخیرهٔ تنظیمات', 'medyar-health-clubs' ) );
		echo '</form></div>';
	}
}
