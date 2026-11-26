<?php
/**
 * Activation / deactivation / lightweight upgrades (no domain tables in phase 0).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Activator {

	public static function activate(): void {
		MNS_Roles::register();

		if ( false === get_option( 'mns_settings', false ) ) {
			add_option( 'mns_settings', self::default_settings() );
		}

		update_option( 'mns_db_version', MNS_DB_VERSION );
	}

	public static function deactivate(): void {
		MNS_Roles::remove_caps_on_deactivate();
		if ( class_exists( 'MNS_Notifications', false ) || class_exists( 'MNS_Notifications', true ) ) {
			MNS_Notifications::unschedule();
		}
		if ( class_exists( 'MNS_Files', false ) || class_exists( 'MNS_Files', true ) ) {
			MNS_Files::unschedule_orphan_cron();
		}
		if ( class_exists( 'MNS_E2E', false ) || class_exists( 'MNS_E2E', true ) ) {
			MNS_E2E::unschedule_cron();
		}
		if ( class_exists( 'MNS_Payments', false ) || class_exists( 'MNS_Payments', true ) ) {
			MNS_Payments::unschedule();
			wp_clear_scheduled_hook( 'mns_invoice_remind_sweep' );
		}
	}

	public static function maybe_upgrade(): void {
		$current = (string) get_option( 'mns_db_version', '' );
		if ( $current === MNS_DB_VERSION ) {
			return;
		}

		MNS_Roles::register();
		update_option( 'mns_db_version', MNS_DB_VERSION );
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function default_settings(): array {
		return array(
			'assignment_mode' => 'manual',
			'ui_static'       => true,
			'assumptions_ver' => 1,
		);
	}
}
