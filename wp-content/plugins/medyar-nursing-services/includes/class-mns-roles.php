<?php
/**
 * Roles and capabilities (T-L.3).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Roles {

	public const ROLE_NURSE          = 'mns_nurse';
	public const ROLE_SUPPORT        = 'mns_support';
	public const ROLE_FINANCE        = 'mns_finance';
	public const ROLE_NURSE_MANAGER  = 'mns_nurse_manager';

	public const CAP_MANAGE          = 'manage_mns';
	public const CAP_MANAGE_ORDERS   = 'mns_manage_orders';
	public const CAP_MANAGE_NURSES   = 'mns_manage_nurses';
	public const CAP_MANAGE_FINANCE  = 'mns_manage_finance';
	public const CAP_MANAGE_SETTINGS = 'mns_manage_settings';
	public const CAP_VIEW_REPORTS    = 'mns_view_reports';
	public const CAP_NURSE_PANEL     = 'mns_view_nurse_panel';
	public const CAP_PATIENT_PANEL   = 'mns_view_patient_panel';

	public static function register(): void {
		$nurse_caps = array(
			'read'                => true,
			self::CAP_NURSE_PANEL => true,
		);

		$role = get_role( self::ROLE_NURSE );
		if ( ! $role ) {
			add_role( self::ROLE_NURSE, 'پرستار', $nurse_caps );
		} else {
			foreach ( $nurse_caps as $cap => $grant ) {
				if ( $grant ) {
					$role->add_cap( $cap );
				}
			}
		}

		self::ensure_role(
			self::ROLE_SUPPORT,
			'اپراتور پشتیبانی',
			array(
				'read'                 => true,
				self::CAP_MANAGE_ORDERS => true,
			)
		);
		self::ensure_role(
			self::ROLE_FINANCE,
			'مالی',
			array(
				'read'                  => true,
				self::CAP_MANAGE_FINANCE => true,
				self::CAP_VIEW_REPORTS   => true,
			)
		);
		self::ensure_role(
			self::ROLE_NURSE_MANAGER,
			'مدیر پرستاران',
			array(
				'read'                 => true,
				self::CAP_MANAGE_NURSES => true,
			)
		);

		$admin_caps = array(
			self::CAP_MANAGE,
			self::CAP_MANAGE_ORDERS,
			self::CAP_MANAGE_NURSES,
			self::CAP_MANAGE_FINANCE,
			self::CAP_MANAGE_SETTINGS,
			self::CAP_VIEW_REPORTS,
			self::CAP_NURSE_PANEL,
			self::CAP_PATIENT_PANEL,
		);

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( $admin_caps as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		foreach ( array( 'subscriber', 'customer' ) as $role_name ) {
			$patient_role = get_role( $role_name );
			if ( $patient_role ) {
				$patient_role->add_cap( self::CAP_PATIENT_PANEL );
			}
		}
	}

	/**
	 * @param array<string,bool> $caps Caps.
	 */
	private static function ensure_role( string $slug, string $label, array $caps ): void {
		$role = get_role( $slug );
		if ( ! $role ) {
			add_role( $slug, $label, $caps );
			return;
		}
		foreach ( $caps as $cap => $grant ) {
			if ( $grant ) {
				$role->add_cap( $cap );
			}
		}
	}

	public static function remove_caps_on_deactivate(): void {
		$admin = get_role( 'administrator' );
		if ( ! $admin ) {
			return;
		}

		foreach (
			array(
				self::CAP_MANAGE,
				self::CAP_MANAGE_ORDERS,
				self::CAP_MANAGE_NURSES,
				self::CAP_MANAGE_FINANCE,
				self::CAP_MANAGE_SETTINGS,
				self::CAP_VIEW_REPORTS,
			) as $cap
		) {
			$admin->remove_cap( $cap );
		}
		// Keep nurse role and patient caps so users are not broken.
	}

	public static function user_is_nurse( ?int $user_id = null ): bool {
		$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
		if ( ! $user || ! $user->ID ) {
			return false;
		}
		return in_array( self::ROLE_NURSE, (array) $user->roles, true )
			|| user_can( $user, self::CAP_NURSE_PANEL );
	}

	public static function user_can_manage( ?int $user_id = null ): bool {
		$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
		if ( ! $user || ! $user->ID ) {
			return false;
		}
		return user_can( $user, self::CAP_MANAGE ) || user_can( $user, 'manage_options' );
	}

	/**
	 * Cap required for an admin page slug.
	 */
	public static function cap_for_page( string $slug ): string {
		$map = array(
			'mns-dashboard'    => self::CAP_MANAGE_ORDERS,
			'mns-monitor'      => self::CAP_MANAGE_ORDERS,
			'mns-assign'       => self::CAP_MANAGE_ORDERS,
			'mns-manual-order' => self::CAP_MANAGE_ORDERS,
			'mns-patients'     => self::CAP_MANAGE_ORDERS,
			'mns-search'       => self::CAP_MANAGE_ORDERS,
			'mns-nurses'       => self::CAP_MANAGE_NURSES,
			'mns-coverage'     => self::CAP_MANAGE_NURSES,
			'mns-finance'      => self::CAP_MANAGE_FINANCE,
			'mns-reports'      => self::CAP_VIEW_REPORTS,
			'mns-services'     => self::CAP_MANAGE_SETTINGS,
			'mns-settings'     => self::CAP_MANAGE_SETTINGS,
			'mns-sms'          => self::CAP_MANAGE_SETTINGS,
			'mns-audit'        => 'manage_options',
			'mns-trash'        => self::CAP_MANAGE_ORDERS,
		);
		return $map[ $slug ] ?? self::CAP_MANAGE;
	}

	public static function user_can_page( string $slug, ?int $user_id = null ): bool {
		$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
		if ( ! $user || ! $user->ID ) {
			return false;
		}
		if ( user_can( $user, 'manage_options' ) || user_can( $user, self::CAP_MANAGE ) ) {
			return true;
		}
		return user_can( $user, self::cap_for_page( $slug ) );
	}
}
