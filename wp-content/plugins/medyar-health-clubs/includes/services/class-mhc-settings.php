<?php
/**
 * Single-option settings store with defaults.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Settings {

	/** Medical specialties (Iranian residency fields + subspecialties that treat blood pressure). The first three names stay as before. */
	const SPECIALTIES = array( 'قلب و عروق', 'داخلی', 'عمومی', 'نفرولوژی (کلیه)', 'غدد درون‌ریز و متابولیسم', 'طب سالمندان', 'مغز و اعصاب (نورولوژی)', 'کودکان', 'زنان و زایمان', 'طب اورژانس', 'طب خانواده', 'گوارش و کبد', 'ریه', 'روماتولوژی', 'خون و سرطان (هماتولوژی و انکولوژی)', 'بیماری‌های عفونی و گرمسیری', 'جراحی عمومی', 'جراحی قلب', 'جراحی مغز و اعصاب', 'ارتوپدی', 'اورولوژی', 'چشم‌پزشکی', 'گوش، حلق و بینی', 'پوست', 'روان‌پزشکی', 'بیهوشی', 'رادیولوژی', 'رادیوانکولوژی', 'پزشکی هسته‌ای', 'پاتولوژی', 'طب فیزیکی و توانبخشی', 'پزشکی ورزشی', 'پزشکی قانونی', 'پزشکی اجتماعی', 'طب کار', 'طب ایرانی', 'ژنتیک پزشکی' );

	/** Iranian basic health insurers (بیمهٔ پایه). */
	const BASE_INSURANCES = array( 'تأمین اجتماعی', 'سلامت ایران (خدمات درمانی)', 'نیروهای مسلح', 'کمیته امداد امام خمینی', 'صنعت نفت', 'بانک‌ها', 'سایر' );

	/** Iranian supplementary health insurers (بیمهٔ تکمیلی). */
	const EXTRA_INSURANCES = array( 'بیمه ایران', 'بیمه آسیا', 'بیمه البرز', 'بیمه دانا', 'بیمه پاسارگاد', 'بیمه ملت', 'بیمه معلم', 'بیمه سامان', 'بیمه رازی', 'بیمه سینا', 'بیمه دی', 'بیمه نوین', 'بیمه پارسیان', 'بیمه تعاون', 'بیمه کوثر', 'بیمه ما', 'بیمه میهن', 'بیمه کارآفرین', 'بیمه سرمد', 'بیمه حافظ', 'بیمه آرمان', 'بیمه تجارت نو', 'بیمه حکمت صبا', 'بیمه ایران معین', 'بیمه امید', 'سایر' );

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
			'specialties'             => self::SPECIALTIES,
			'insurances'              => self::BASE_INSURANCES,
			'insurances_extra'        => self::EXTRA_INSURANCES,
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
		// The first short list was never edited by hand: replace it with the full list.
		if ( array( 'قلب و عروق', 'داخلی', 'عمومی' ) === $list ) {
			$list = self::SPECIALTIES;
		}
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
		// The first short list was never edited by hand: replace it with the full list.
		if ( array( 'تأمین اجتماعی', 'خدمات درمانی', 'نیروهای مسلح', 'سایر' ) === $list ) {
			$list = self::BASE_INSURANCES;
		}
		return self::clean_list( $list );
	}

	/** Supplementary (تکمیلی) insurers for the patient form. */
	public static function insurances_extra(): array {
		$list = self::get( 'insurances_extra' );
		return self::clean_list( is_array( $list ) && $list ? $list : self::EXTRA_INSURANCES );
	}

	/**
	 * @param mixed $list Saved list.
	 * @return array<int,string>
	 */
	private static function clean_list( $list ): array {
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
