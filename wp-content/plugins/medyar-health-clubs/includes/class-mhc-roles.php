<?php
/**
 * Roles and capabilities.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Roles {

	public const ROLE_DOCTOR = 'mhc_doctor';

	public const CAP_DOCTOR_PANEL = 'mhc_doctor_panel';
	public const CAP_MANAGE       = 'mhc_manage';

	public static function register(): void {
		$doctor_caps = array(
			'read'                  => true,
			self::CAP_DOCTOR_PANEL  => true,
		);

		$role = get_role( self::ROLE_DOCTOR );
		if ( ! $role ) {
			add_role( self::ROLE_DOCTOR, 'پزشک باشگاه سلامت', $doctor_caps );
		} else {
			foreach ( $doctor_caps as $cap => $grant ) {
				if ( $grant ) {
					$role->add_cap( $cap );
				}
			}
		}

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CAP_MANAGE );
			$admin->add_cap( self::CAP_DOCTOR_PANEL );
		}
	}

	public static function current_user_is_doctor_role(): bool {
		$user = wp_get_current_user();
		return $user instanceof WP_User && in_array( self::ROLE_DOCTOR, (array) $user->roles, true );
	}
}
