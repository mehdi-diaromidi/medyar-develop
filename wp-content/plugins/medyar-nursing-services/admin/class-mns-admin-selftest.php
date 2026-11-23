<?php
/**
 * Tools → MNS Self-test (T-0.6).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Selftest {

	public const PAGE = 'mns-selftest';

	public static function boot(): void {
		if ( ! class_exists( 'MNS_Admin_Dev_Hub', true ) || ! MNS_Admin_Dev_Hub::allowed() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_post_mns_selftest_run', array( __CLASS__, 'handle' ) );
	}

	public static function menu(): void {
		add_submenu_page(
			MNS_Admin_Menu::SLUG_DASHBOARD,
			'MNS Self-test',
			'MNS Self-test',
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) || ! MNS_Admin_Dev_Hub::allowed() ) {
			wp_die( 'یافت نشد', '', array( 'response' => 404 ) );
		}
		check_admin_referer( 'mns_selftest_run' );
		// Supervisor fix: scenarios switch the current user; remember the admin so the report is stored under them.
		$admin_id = get_current_user_id();
		// Supervisor fix: a crashing scenario or invalid UTF-8 in a detail must never silently drop the whole report.
		try {
			// Long runs can hit the proxy time limit; allow running a group at a time.
			$suites = array(
				'core'    => array( 'AC-M0-*', 'AC-ELG-*', 'AC-A13-*', 'AC-M2-*', 'AC-M3-1', 'AC-M3-2' ),
				'orders'  => array( 'AC-M3-*', 'AC-ASG-*', 'AC-FIL-*' ),
				'money'   => array( 'AC-M5-*', 'AC-M4-*', 'AC-M6-*' ),
				'catalog' => array( 'AC-G-*' ),
				'admin'   => array( 'AC-H-*', 'AC-I-*', 'AC-J-*', 'AC-K-*', 'AC-L-*', 'AC-M-*' ),
			);
			$suite  = isset( $_POST['suite'] ) ? sanitize_key( wp_unslash( (string) $_POST['suite'] ) ) : 'all';
			$result = MNS_Selftest::run( isset( $suites[ $suite ] ) ? $suites[ $suite ] : null );
		} catch ( \Throwable $e ) {
			$result = array(
				'pass' => 0,
				'fail' => 1,
				'rows' => array(
					array(
						'id'     => 'RUNNER',
						'title'  => 'Self-test runner crashed',
						'ok'     => false,
						'detail' => get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine(),
					),
				),
			);
		}
		if ( ! empty( $result['rows'] ) && is_array( $result['rows'] ) ) {
			foreach ( $result['rows'] as $i => $row ) {
				$detail = isset( $row['detail'] ) ? (string) $row['detail'] : '';
				$detail = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $detail, 'UTF-8', 'UTF-8' ) : $detail;
				$result['rows'][ $i ]['detail'] = mb_substr( (string) wp_check_invalid_utf8( $detail, true ), 0, 400 );
			}
		}
		wp_set_current_user( $admin_id );
		set_transient( 'mns_selftest_flash_' . $admin_id, $result, 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) || ! MNS_Admin_Dev_Hub::allowed() ) {
			wp_die( 'یافت نشد', '', array( 'response' => 404 ) );
		}

		$flash = get_transient( 'mns_selftest_flash_' . get_current_user_id() );
		if ( false !== $flash ) {
			delete_transient( 'mns_selftest_flash_' . get_current_user_id() );
		}

		$pass = is_array( $flash ) ? (int) $flash['pass'] : 0;
		$fail = is_array( $flash ) ? (int) $flash['fail'] : 0;

		MNS_Admin_Ui::header( __( 'MNS Self-test', 'medyar-nursing-services' ) );

		echo '<div id="mns-selftest-summary" data-pass="' . esc_attr( (string) $pass ) . '" data-fail="' . esc_attr( (string) $fail ) . '">';
		if ( is_array( $flash ) ) {
			echo esc_html( sprintf( 'PASS=%d FAIL=%d', $pass, $fail ) );
		} else {
			echo esc_html__( 'هنوز اجرا نشده', 'medyar-nursing-services' );
		}
		echo '</div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mns_selftest_run' );
		echo '<input type="hidden" name="action" value="mns_selftest_run" />';
		submit_button( __( 'اجرای همه', 'medyar-nursing-services' ) );
		echo '<p>';
		foreach ( array( 'core' => 'هسته', 'orders' => 'سفارش و تخصیص', 'money' => 'مالی', 'catalog' => 'کاتالوگ خدمات', 'admin' => 'ادمین' ) as $suite_key => $suite_label ) {
			echo '<button type="submit" name="suite" value="' . esc_attr( $suite_key ) . '" class="button">' . esc_html( 'فقط ' . $suite_label ) . '</button> ';
		}
		echo '</p>';
		echo '</form>';

		if ( is_array( $flash ) && ! empty( $flash['rows'] ) ) {
			echo '<table class="widefat striped"><thead><tr><th>AC</th><th>عنوان</th><th>نتیجه</th><th>جزئیات</th></tr></thead><tbody>';
			foreach ( $flash['rows'] as $row ) {
				echo '<tr>';
				echo '<td><code>' . esc_html( (string) $row['id'] ) . '</code></td>';
				echo '<td>' . esc_html( (string) $row['title'] ) . '</td>';
				echo '<td>' . esc_html( ! empty( $row['ok'] ) ? 'PASS' : 'FAIL' ) . '</td>';
				echo '<td>' . esc_html( (string) $row['detail'] ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		MNS_Admin_Ui::footer();
	}
}
