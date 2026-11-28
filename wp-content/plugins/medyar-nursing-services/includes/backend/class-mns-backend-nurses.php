<?php
/**
 * Backend module: nurse applications + SMS hooks (T-1.1 / T-1.5).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Backend_Nurses {

	public static function boot(): void {
		if ( MNS_Migrations::tables_ready() ) {
			MNS_Contract::ensure_seed();
		}
		MNS_Sms::boot();
		MNS_Nurse_Signup::boot();
		MNS_Nurse_MyAccount::boot();
		MNS_Patient_Entry::boot();
		MNS_Care_Landing::boot();
		MNS_Nav_Groups::boot(); // header popover + My account sidebar: same buttons, in titled groups.
		MNS_Nurse_Release::boot();
		MNS_Release_Alerts::boot();
		MNS_Demo::boot();
		if ( class_exists( 'MNS_Test_Clock', true ) ) {
			MNS_Test_Clock::boot();
		}
		MNS_Assignment::boot_cron();
		MNS_Nurse_Avatar::boot();
		MNS_REST_Nurse::boot();
		if ( is_admin() ) {
			MNS_Admin_Nurses::boot();
			if ( class_exists( 'MNS_Admin_Coverage', true ) ) {
				MNS_Admin_Coverage::boot();
			}
		}
	}
}
