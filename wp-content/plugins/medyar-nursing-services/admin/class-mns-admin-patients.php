<?php
/**
 * Admin: patient accounts list + 360 (T-L.1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Patients {

	/** @var MNS_Patients_Table|null */
	private static $table = null;

	public static function boot(): void {
		add_action( 'admin_post_mns_patient_note', array( __CLASS__, 'handle_note' ) );
		add_filter( 'set_screen_option_mns_patients_per_page', array( __CLASS__, 'set_per_page' ), 10, 3 );
	}

	/**
	 * @param mixed  $status Unused.
	 * @param string $option Option.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	public static function set_per_page( $status, string $option, $value ) {
		return ( 'mns_patients_per_page' === $option ) ? max( 1, min( 100, (int) $value ) ) : $status;
	}

	private static function guard(): void {
		if ( ! self::can_access() ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_DASHBOARD, 'شما اجازه‌ی این کار را ندارید.' );
		}
	}

	public static function can_access(): bool {
		return current_user_can( 'manage_options' )
			|| current_user_can( MNS_Roles::CAP_MANAGE )
			|| current_user_can( MNS_Roles::CAP_MANAGE_ORDERS );
	}

	public static function load(): void {
		if ( isset( $_GET['mns_account'] ) && absint( $_GET['mns_account'] ) > 0 ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( isset( $_GET['mns_dl'] ) && 'patients' === sanitize_key( (string) $_GET['mns_dl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'mns_export_patients' );
			self::guard();
			MNS_Patients_Table::stream_filtered_csv( MNS_Patients_Table::filters_from_request() );
			return;
		}
		add_screen_option(
			'per_page',
			array(
				'label'   => 'تعداد در هر صفحه',
				'default' => 20,
				'option'  => 'mns_patients_per_page',
			)
		);
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		self::$table = new MNS_Patients_Table();
	}

	public static function render(): void {
		self::guard();
		$uid = isset( $_GET['mns_account'] ) ? absint( $_GET['mns_account'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $uid > 0 ) {
			self::render_360( $uid );
			return;
		}
		if ( ! self::$table ) {
			self::$table = new MNS_Patients_Table();
		}
		self::$table->prepare_items();
		MNS_Admin_Ui::header(
			'بیماران',
			array(
				array( 'label' => 'سفارش تلفنی', 'url' => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL ) ),
			)
		);
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( MNS_Admin_Menu::SLUG_PATIENTS ) . '" />';
		self::$table->views();
		self::$table->search_box( 'جستجوی موبایل یا نام', 'mns-patients' );
		self::$table->display();
		echo '</form>';
		MNS_Admin_Ui::footer();
	}

	private static function render_360( int $uid ): void {
		$profile = MNS_Admin_Accounts::profile( $uid );
		if ( ! $profile ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_PATIENTS, 'حساب یافت نشد.' );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'view', 'patient', $uid, null, array( 'screen' => '360' ) );
		}
		$view = MNS_PLUGIN_DIR . 'admin/views/patient-360.php';
		if ( is_readable( $view ) ) {
			require $view;
			return;
		}
		MNS_Admin_Ui::header( 'بیمار' );
		echo '<p>نمای ۳۶۰ در دسترس نیست.</p>';
		MNS_Admin_Ui::footer();
	}

	public static function handle_note(): void {
		self::guard();
		check_admin_referer( 'mns_patient_note' );
		$uid  = isset( $_POST['account_id'] ) ? absint( $_POST['account_id'] ) : 0;
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['note'] ) ) : '';
		if ( $uid <= 0 || '' === trim( $note ) ) {
			MNS_Admin_Ui::fail( MNS_Admin_Menu::SLUG_PATIENTS, 'یادداشت خالی است.', array( 'mns_account' => $uid ) );
		}
		if ( class_exists( 'MNS_Notes', true ) ) {
			MNS_Notes::add( 'patient', $uid, $note, get_current_user_id() );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'note', 'patient', $uid, null, array( 'len' => strlen( $note ) ) );
		}
		MNS_Admin_Ui::redirect( MNS_Admin_Menu::SLUG_PATIENTS, 'saved', array( 'mns_account' => $uid ) );
	}
}
