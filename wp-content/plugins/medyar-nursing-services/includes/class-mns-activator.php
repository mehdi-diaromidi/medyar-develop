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
		wp_clear_scheduled_hook( 'mns_e2e_expire' );
		if ( class_exists( 'MNS_Payments', false ) || class_exists( 'MNS_Payments', true ) ) {
			MNS_Payments::unschedule();
			wp_clear_scheduled_hook( 'mns_invoice_remind_sweep' );
		}
	}

	public static function maybe_upgrade(): void {
		self::normalize_birthdays();
		$current = (string) get_option( 'mns_db_version', '' );
		if ( $current === MNS_DB_VERSION ) {
			return;
		}

		MNS_Roles::register();
		update_option( 'mns_db_version', MNS_DB_VERSION );
	}

	/**
	 * One time (2026-12-02): every «birthday» user meta to the theme's Gregorian "Y-m-d". Older saves held a Unix
	 * timestamp or a Jalali "Y/m/d", which the theme's account page misreads. See MNS_Format::birthday_raw_to_jalali().
	 */
	private static function normalize_birthdays(): void {
		if ( '1' === (string) get_option( 'mns_birthday_ymd', '' ) || ! class_exists( 'MNS_Format' ) ) {
			return;
		}
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT umeta_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> ''", 'birthday' ),
			ARRAY_A
		);
		foreach ( (array) $rows as $r ) {
			$raw = (string) $r['meta_value'];
			if ( preg_match( '/^(1[89]|20)\d{2}-\d{2}-\d{2}$/', $raw ) ) {
				continue;
			}
			$j = MNS_Format::birthday_raw_to_jalali( $raw );
			if ( '' === $j ) {
				continue;
			}
			list( $jy, $jm, $jd ) = array_map( 'intval', explode( '/', $j ) );
			list( $gy, $gm, $gd ) = MNS_Format::j2g( $jy, $jm, $jd );
			$wpdb->update( $wpdb->usermeta, array( 'meta_value' => sprintf( '%04d-%02d-%02d', $gy, $gm, $gd ) ), array( 'umeta_id' => (int) $r['umeta_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
		}
		if ( $rows && function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'user_meta' );
		}
		update_option( 'mns_birthday_ymd', '1', true );
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function default_settings(): array {
		return array(
			'assignment_mode' => 'manual',
			'assumptions_ver' => 1,
		);
	}
}
