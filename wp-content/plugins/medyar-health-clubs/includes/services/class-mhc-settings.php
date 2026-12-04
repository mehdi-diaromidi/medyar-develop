<?php
/**
 * Single-option settings store with defaults.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Settings {

	public const OPTION = 'mhc_settings';

	public static function boot(): void {
		// Reserved for future hooks (e.g. sanitize on update).
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'price'                   => 1500000,
			'doctor_share_percent'    => 5,
			'start_hour_from'         => '06:00',
			'start_hour_to'           => '10:00',
			'offsets'                 => array( 0, 4, 8, 14 ),
			'window_minutes'          => 30,
			'round2_pattern'          => array(
				array( 0, 1, 2, 3 ),
				array( 0, 2, 3 ),
				array( 0, 3 ),
				array( 0 ),
			),
			'invite_valid_days'       => 7,
			'invite_sms_daily_limit'  => 10,
			'phase2_reminder_days'    => 7,
			'review_after_auto_days'  => 5,
			'assignment_mode'         => 'manual',
			'specialties'             => array( 'قلب و عروق', 'داخلی', 'عمومی' ),
			'insurances'              => array( 'تأمین اجتماعی', 'خدمات درمانی', 'نیروهای مسلح', 'سایر' ),
			'rules_text'              => '',
			'rules_version'           => '1',
			'doctor_rules_text'       => '',
			'doctor_rules_version'    => '1',
			'doctor_reject_reasons'   => array(
				'مدارک ناخوانا یا ناقص است.',
				'شمارهٔ نظام پزشکی با مدارک هم‌خوان نیست.',
				'کد ملی با کارت ملی هم‌خوان نیست.',
				'تصویر مهر و امضا قابل استفاده نیست.',
			),
			'admin_phones'            => array(),
			'sms'                     => array(),
			'sms_mode'                => 'log_only',
			'payment_test_mode'       => 0,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * @param string $key   Setting key.
	 * @param mixed  $value Value.
	 */
	public static function set( string $key, $value ): bool {
		$all         = self::all();
		$all[ $key ] = $value;
		return update_option( self::OPTION, $all, false );
	}

	/**
	 * @param array<string,mixed> $patch Partial update.
	 */
	public static function update_many( array $patch ): bool {
		$all = self::all();
		foreach ( $patch as $key => $value ) {
			$all[ (string) $key ] = $value;
		}
		return update_option( self::OPTION, $all, false );
	}

	/**
	 * Preset rejection reasons (one non-empty line each).
	 *
	 * @return array<int,string>
	 */
	public static function reject_reasons(): array {
		$list = self::get( 'doctor_reject_reasons' );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$out = array();
		foreach ( $list as $item ) {
			$item = trim( (string) $item );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * @return array<int,string>
	 */
	public static function specialties(): array {
		$list = self::get( 'specialties' );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$out = array();
		foreach ( $list as $item ) {
			$item = trim( (string) $item );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * @return array<int,string>
	 */
	public static function insurances(): array {
		$list = self::get( 'insurances' );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$out = array();
		foreach ( $list as $item ) {
			$item = trim( (string) $item );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/** Whether payment test mode may be offered (develop + admin). */
	public static function payment_test_allowed(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( ! (int) self::get( 'payment_test_mode' ) ) {
			return false;
		}
		$home = (string) home_url();
		return false !== strpos( $home, 'develop.' );
	}
}
