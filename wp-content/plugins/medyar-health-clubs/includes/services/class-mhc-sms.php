<?php
/**
 * Club SMS catalog and send. sms_mode=log_only writes the full text to the club log and does not enqueue a real send.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Sms {

	public const LOG_OPTION = 'mhc_sms_log';
	public const LOG_MAX    = 200;
	private const INVITE_COPY_FLAG = 'mhc_sms_migrated_invite_v1';

	public static function boot(): void {
		add_action( 'mhc_doctor_applied', array( __CLASS__, 'on_applied' ), 10, 1 );
		add_action( 'mhc_doctor_approved', array( __CLASS__, 'on_approved' ), 10, 2 );
		add_action( 'mhc_doctor_rejected', array( __CLASS__, 'on_rejected' ), 10, 2 );
		add_action( 'mhc_doctor_profile_changed', array( __CLASS__, 'on_profile_changed' ), 10, 2 );
		self::migrate_patient_invited_copy();
	}

	/**
	 * One-shot: replace legacy patient_invited copy that used the doctor's name as {name}.
	 */
	private static function migrate_patient_invited_copy(): void {
		if ( get_option( self::INVITE_COPY_FLAG ) ) {
			return;
		}
		$sms = MHC_Settings::get( 'sms' );
		if ( ! is_array( $sms ) ) {
			$sms = array();
		}
		$row  = ( isset( $sms['patient_invited'] ) && is_array( $sms['patient_invited'] ) ) ? $sms['patient_invited'] : array();
		$text = isset( $row['text'] ) ? (string) $row['text'] : '';
		$legacy = ( '' === trim( $text ) )
			|| false !== strpos( $text, '{name}' )
			|| false !== strpos( $text, 'پزشک شما را به باشگاه' );
		if ( $legacy ) {
			$defaults    = self::events()['patient_invited'];
			$row['text'] = (string) $defaults['text'];
			if ( ! array_key_exists( 'enabled', $row ) ) {
				$row['enabled'] = 1;
			}
			$sms['patient_invited'] = $row;
			MHC_Settings::set( 'sms', $sms );
		}
		update_option( self::INVITE_COPY_FLAG, 1, false );
	}

	/**
	 * Every product-spec §11 event. Fired events in this phase: doctor_applied, admin_doctor_applied, doctor_approved, doctor_rejected, admin_doctor_profile_changed.
	 *
	 * @return array<string,array{title:string,group:string,hint:string,vars:array<int,string>,text:string,enabled:int}>
	 */
	/** Every message to an admin opens with these two lines (like the nursing plugin's admin messages). */
	public const ADMIN_TITLE    = 'پروژه باشگاه سلامت';
	public const ADMIN_GREETING = 'سلام مدیر';

	/** A text without whatever heading it already opens with. */
	public static function without_admin_head( string $text ): string {
		$text = trim( str_replace( "\r\n", "\n", $text ) );
		do {
			$before = $text;
			foreach ( array( self::ADMIN_TITLE, self::ADMIN_GREETING ) as $line ) {
				if ( 0 === strpos( $text, $line ) ) {
					$text = ltrim( substr( $text, strlen( $line ) ) );
				}
			}
		} while ( $before !== $text );
		return $text;
	}

	public static function with_admin_head( string $text ): string {
		return self::ADMIN_TITLE . "\n" . self::ADMIN_GREETING . "\n" . self::without_admin_head( $text );
	}

	public static function events(): array {
		return self::static_links( array(
			'admin_doctor_applied'          => array(
				'title'   => 'درخواست پزشک جدید',
				'group'   => 'admin',
				'hint'    => 'برای مدیران وقتی پزشک درخواست عضویت می‌دهد.',
				'vars'    => array( 'name', 'mc_number', 'url' ),
				'text'    => "درخواست پزشک جدید در باشگاه فشار خون ثبت شد.\nنام: {name}\nنظام پزشکی: {mc_number}\nمشاهده:\n{url}",
				'enabled' => 1,
			),
			'admin_patient_unassigned'      => array(
				'title'   => 'بیمار بی‌پزشک در صف',
				'group'   => 'admin',
				'hint'    => 'وقتی بیماری بدون پزشک در صف تخصیص بماند.',
				'vars'    => array( 'url' ),
				'text'    => "بیماری در باشگاه فشار خون بدون پزشک در صف تخصیص مانده است.\n{url}",
				'enabled' => 1,
			),
			'admin_doctor_profile_changed'  => array(
				'title'   => 'تغییر اطلاعات پزشک',
				'group'   => 'admin',
				'hint'    => 'وقتی پزشک شماره‌ی نظام پزشکی یا مدارک پروفایل را عوض کند.',
				'vars'    => array( 'name', 'mc_number', 'url' ),
				'text'    => "اطلاعات پزشک در باشگاه فشار خون تغییر کرد.\nنام: {name}\nنظام پزشکی: {mc_number}\nمشاهده:\n{url}",
				'enabled' => 1,
			),
			'doctor_applied'                => array(
				'title'   => 'درخواست پزشک ثبت شد',
				'group'   => 'doctor',
				'hint'    => 'برای خود پزشک وقتی درخواست در صف بررسی قرار می‌گیرد.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، درخواست عضویت شما در باشگاه فشار خون مدیار ثبت شد و در صف بررسی است. نتیجه با پیامک اطلاع داده می‌شود.",
				'enabled' => 1,
			),
			'doctor_approved'               => array(
				'title'   => 'تأیید پزشک',
				'group'   => 'doctor',
				'hint'    => 'وقتی مدیر درخواست پزشک را تأیید کند.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، عضویت شما در باشگاه فشار خون مدیار تأیید شد. لینک اختصاصی معرفی بیمار در پنل پزشکان فعال است.\n{url}",
				'enabled' => 1,
			),
			'doctor_rejected'               => array(
				'title'   => 'رد درخواست پزشک',
				'group'   => 'doctor',
				'hint'    => 'وقتی مدیر درخواست را با دلیل رد کند. متغیر reason دلیل رد است.',
				'vars'    => array( 'name', 'reason', 'url' ),
				'text'    => "{name} عزیز، درخواست عضویت شما در باشگاه فشار خون تأیید نشد.\nدلیل: {reason}\nمی‌توانید اطلاعات را اصلاح و دوباره ارسال کنید.\n{url}",
				'enabled' => 1,
			),
			'doctor_patient_registered'     => array(
				'title'   => 'ثبت‌نام بیمار با لینک پزشک',
				'group'   => 'doctor',
				'hint'    => 'وقتی بیماری از لینک اختصاصی پزشک ثبت‌نام کند.',
				'vars'    => array( 'url' ),
				'text'    => "پزشک گرامی، بیماری با لینک شما در باشگاه فشار خون ثبت‌نام کرد.\n{url}",
				'enabled' => 1,
			),
			'doctor_report_ready'           => array(
				'title'   => 'گزارش پایش آماده بررسی است',
				'group'   => 'doctor',
				'hint'    => 'متن کارفرما. نام بیمار در پیامک نمی‌آید.',
				'vars'    => array(),
				'text'    => 'پزشک گرامی، گزارش پایش اولیه فشار خون یکی از بیماران معرفی‌شده توسط شما آماده بررسی است. برای مشاهده گزارش وارد پنل پزشکان مدیار شوید.',
				'enabled' => 1,
			),
			'doctor_report_phase2'          => array(
				'title'   => 'گزارش پایش بعد از دارو آماده است',
				'group'   => 'doctor',
				'hint'    => 'وقتی گزارش نوبت‌های بعد از دارو برای پزشک آماده شود.',
				'vars'    => array(),
				'text'    => 'پزشک گرامی، گزارش پایش بعد از دارو یکی از بیماران شما آماده بررسی است. برای مشاهده گزارش وارد پنل پزشکان مدیار شوید.',
				'enabled' => 1,
			),
			'doctor_assigned'               => array(
				'title'   => 'دوره به پزشک سپرده شد',
				'group'   => 'doctor',
				'hint'    => 'وقتی یک دوره به پزشک تخصیص داده شود.',
				'vars'    => array( 'url' ),
				'text'    => "پزشک گرامی، یک دوره‌ی پایش فشار خون به شما سپرده شد.\n{url}",
				'enabled' => 1,
			),
			'doctor_link_expired'           => array(
				'title'   => 'انقضای لینک بیمار (پزشک)',
				'group'   => 'doctor',
				'hint'    => 'وقتی بیمار از لینک پزشک ثبت‌نام کرده ولی پرداخت نکرده و لینک منقضی شود.',
				'vars'    => array(),
				'text'    => 'پزشک گرامی، لینک معرفی یکی از بیماران به دلیل عدم پرداخت منقضی شد.',
				'enabled' => 1,
			),
			'patient_paid'                  => array(
				'title'   => 'پرداخت موفق',
				'group'   => 'patient',
				'hint'    => 'بعد از پرداخت موفق دوره برای بیمار.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، پرداخت دوره‌ی باشگاه فشار خون با موفقیت ثبت شد.\n{url}",
				'enabled' => 1,
			),
			'patient_doctor_assigned'       => array(
				'title'   => 'پزشک برای بیمار مشخص شد',
				'group'   => 'patient',
				'hint'    => 'وقتی پزشک دوره برای بیمار تعیین شود.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، پزشک دوره‌ی شما در باشگاه فشار خون مشخص شد.\n{url}",
				'enabled' => 1,
			),
			'patient_slot_reminder'         => array(
				'title'   => 'یادآوری نوبت پایش',
				'group'   => 'patient',
				'hint'    => 'سر هر نوبت ثبت فشار.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، زمان ثبت فشار خون این نوبت رسیده است.\n{url}",
				'enabled' => 1,
			),
			'patient_monitoring_closed'     => array(
				'title'   => 'بسته شدن پایش',
				'group'   => 'patient',
				'hint'    => 'وقتی پنجره‌ی پایش بسته شود و گزارش برای پزشک برود.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، پنجره‌ی پایش بسته شد و گزارش برای پزشک ارسال شد.\n{url}",
				'enabled' => 1,
			),
			'patient_decision_ready'        => array(
				'title'   => 'نسخه یا تصمیم پزشک آماده است',
				'group'   => 'patient',
				'hint'    => 'وقتی پزشک نسخه یا تصمیم را ثبت کند.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، نتیجه‌ی بررسی پزشک آماده است.\n{url}",
				'enabled' => 1,
			),
			'patient_phase2_reminder'       => array(
				'title'   => 'یادآوری شروع پایش بعد از دارو',
				'group'   => 'patient',
				'hint'    => 'اگر بیمار پایش بعد از دارو را در مهلت تنظیمات شروع نکند.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، پایش بعد از دارو را از پنل باشگاه شروع کنید.\n{url}",
				'enabled' => 1,
			),
			'patient_link_expired'          => array(
				'title'   => 'انقضای لینک (بیمار)',
				'group'   => 'patient',
				'hint'    => 'وقتی بیمار ثبت‌نام کرده ولی پرداخت نکرده و لینک پزشک منقضی شود.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، لینک پزشک به دلیل عدم پرداخت منقضی شد.\n{url}",
				'enabled' => 1,
			),
			'patient_course_closed'         => array(
				'title'   => 'پایان دوره و دعوت به امتیاز',
				'group'   => 'patient',
				'hint'    => 'وقتی مدیر نتیجه‌ی دوره را ثبت کند.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، دوره‌ی شما بسته شد. از پنل به پزشک امتیاز دهید.\n{url}",
				'enabled' => 1,
			),
			'patient_invited'               => array(
				'title'   => 'دعوت پزشک',
				'group'   => 'patient',
				'hint'    => 'پیامک دعوت که پزشک برای بیمار می‌فرستد. نام بیمار را نداریم؛ از نام پزشک و لینک استفاده کنید.',
				'vars'    => array( 'doctor', 'url' ),
				'text'    => "دکتر {doctor} شما را به باشگاه فشار خون مدیار دعوت کرده است. ثبت‌نام: {url}",
				'enabled' => 1,
			),
		) );
	}

	/**
	 * Fixed address of each message. SMS links are plain text, never a {url} variable;
	 * only the record code at the end stays a variable ({doctor_id}, {course}, {code}, {invite}).
	 *
	 * @return array<string,string>
	 */
	public static function links(): array {
		$doctors = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTORS ) . '&doctor={doctor_id}';
		$course  = MHC_Pages::panel_url( 'patient', 'course' ) . '&course={course}';
		return array(
			'admin_doctor_applied'         => $doctors,
			'admin_patient_unassigned'     => admin_url( 'admin.php?page=mhc-assign' ),
			'admin_doctor_profile_changed' => $doctors,
			'doctor_approved'              => MHC_Pages::panel_url( 'doctor', 'dashboard' ),
			'doctor_rejected'              => MHC_Pages::panel_url( 'doctor', 'signup' ),
			'doctor_patient_registered'    => MHC_Pages::panel_url( 'doctor', 'patients' ),
			'doctor_assigned'              => MHC_Pages::panel_url( 'doctor', 'patients' ),
			'patient_paid'                 => $course,
			'patient_doctor_assigned'      => $course,
			'patient_slot_reminder'        => $course,
			'patient_monitoring_closed'    => $course,
			'patient_decision_ready'       => $course,
			'patient_phase2_reminder'      => $course,
			'patient_link_expired'         => MHC_Pages::club_url(),
			'patient_course_closed'        => $course,
			'patient_invited'              => home_url( '/bp/' ) . '{code}/?' . MHC_Invites::QV_INVITE . '={invite}',
		);
	}

	/** A text with any old {url} turned into the event's fixed address. */
	public static function static_text( string $event, string $text ): string {
		if ( false === strpos( $text, '{url}' ) ) {
			return $text;
		}
		return str_replace( '{url}', self::links()[ $event ] ?? MHC_Pages::club_url(), $text );
	}

	/**
	 * @param array<string,array<string,mixed>> $events Catalog written with {url}.
	 * @return array<string,array<string,mixed>>
	 */
	private static function static_links( array $events ): array {
		foreach ( $events as $key => $meta ) {
			$events[ $key ]['text'] = self::static_text( $key, (string) $meta['text'] );
			$vars                   = array_values( array_diff( (array) $meta['vars'], array( 'url' ) ) );
			// The codes inside the fixed address are this message's variables too.
			if ( preg_match_all( '/\{([a-z_]+)\}/', self::links()[ $key ] ?? '', $m ) ) {
				$vars = array_values( array_unique( array_merge( $vars, $m[1] ) ) );
			}
			$events[ $key ]['vars'] = $vars;
		}
		return $events;
	}

	/**
	 * Effective settings for one event (saved values over defaults).
	 *
	 * @return array{enabled:int,text:string,pattern:string}
	 */
	public static function config( string $event ): array {
		$catalog = self::events();
		$base    = array(
			'enabled' => 0,
			'text'    => '',
			'pattern' => '',
		);
		if ( ! isset( $catalog[ $event ] ) ) {
			return $base;
		}
		$base['enabled'] = ! empty( $catalog[ $event ]['enabled'] ) ? 1 : 0;
		$base['text']    = (string) $catalog[ $event ]['text'];
		$saved           = MHC_Settings::get( 'sms' );
		if ( ! is_array( $saved ) || ! isset( $saved[ $event ] ) || ! is_array( $saved[ $event ] ) ) {
			return self::headed( $event, $base );
		}
		$row = $saved[ $event ];
		if ( array_key_exists( 'enabled', $row ) ) {
			$base['enabled'] = ! empty( $row['enabled'] ) ? 1 : 0;
		}
		if ( isset( $row['text'] ) && '' !== trim( (string) $row['text'] ) ) {
			$base['text'] = self::static_text( $event, (string) $row['text'] );
		}
		if ( isset( $row['pattern'] ) ) {
			$base['pattern'] = sanitize_text_field( (string) $row['pattern'] );
		}
		return self::headed( $event, $base );
	}

	/**
	 * Admin texts always carry the two heading lines, saved or default.
	 *
	 * @param array{enabled:int,text:string,pattern:string} $cfg Config.
	 * @return array{enabled:int,text:string,pattern:string}
	 */
	private static function headed( string $event, array $cfg ): array {
		if ( 'admin' === ( self::events()[ $event ]['group'] ?? '' ) && '' !== trim( $cfg['text'] ) ) {
			$cfg['text'] = self::with_admin_head( $cfg['text'] );
		}
		return $cfg;
	}

	/**
	 * @param array<string,string> $vars Replacement values.
	 */
	public static function send( string $event, string $phone, array $vars, string $dedupe_key, int $priority = 20 ): bool {
		$vars = self::codes_from_url( $vars );
		return self::dispatch( $event, $phone, $vars, $dedupe_key, $priority, false );
	}

	/**
	 * @param array<string,string> $vars Vars.
	 * @return array{ok:bool,message:string}
	 */
	public static function test_send( string $event, string $phone ): array {
		$event = sanitize_key( $event );
		$phone = self::normalize_phone( $phone );
		if ( '' === $phone ) {
			return array(
				'ok'      => false,
				'message' => 'شماره موبایل نامعتبر است.',
			);
		}
		if ( ! isset( self::events()[ $event ] ) ) {
			return array(
				'ok'      => false,
				'message' => 'رویداد نامعتبر است.',
			);
		}
		$ok = self::dispatch( $event, $phone, self::sample_vars( $event ), 'mhc:test:' . $event . ':' . $phone . ':' . time(), 5, true );
		if ( ! $ok ) {
			return array(
				'ok'      => false,
				'message' => 'ارسال آزمایشی ناموفق بود.',
			);
		}
		if ( 'live' === (string) MHC_Settings::get( 'sms_mode' ) ) {
			return array(
				'ok'      => true,
				'message' => 'در صف ارسال قرار گرفت.',
			);
		}
		return array(
			'ok'      => true,
			'message' => 'حالت پیامک «فقط لاگ» است. متن در لاگ باشگاه ثبت شد و پیامک واقعی ارسال نشد.',
		);
	}

	/**
	 * @param array<string,mixed> $row Doctor row.
	 */
	public static function on_applied( array $row ): void {
		$user_id = (int) ( $row['user_id'] ?? 0 );
		$name    = self::person_name( $row );
		$stamp   = (string) ( $row['updated_at'] ?? $row['id'] ?? '' );
		self::send(
			'doctor_applied',
			self::user_phone( $user_id ),
			array(
				'name' => $name,
				'url'  => MHC_Pages::panel_url( 'doctor', 'signup' ),
			),
			'mhc:doctor_applied:' . (int) ( $row['id'] ?? 0 ) . ':' . $stamp
		);
		$url = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTORS . '&doctor=' . (int) ( $row['id'] ?? 0 ) );
		self::send_admins(
			'admin_doctor_applied',
			array(
				'name'      => $name,
				'mc_number' => (string) ( $row['mc_number'] ?? '' ),
				'url'       => $url,
			),
			'mhc:admin_doctor_applied:' . (int) ( $row['id'] ?? 0 ) . ':' . $stamp
		);
	}

	/**
	 * @param array<string,mixed> $row Doctor row.
	 */
	public static function on_approved( array $row, int $admin_id ): void {
		unset( $admin_id );
		$user_id = (int) ( $row['user_id'] ?? 0 );
		self::send(
			'doctor_approved',
			self::user_phone( $user_id ),
			array(
				'name' => self::person_name( $row ),
				'url'  => MHC_Pages::panel_url( 'doctor', 'dashboard' ),
			),
			'mhc:doctor_approved:' . (int) ( $row['id'] ?? 0 ) . ':' . (string) ( $row['reviewed_at'] ?? '' )
		);
	}

	/**
	 * @param array<string,mixed> $row Doctor row.
	 */
	public static function on_rejected( array $row, string $note ): void {
		$user_id = (int) ( $row['user_id'] ?? 0 );
		self::send(
			'doctor_rejected',
			self::user_phone( $user_id ),
			array(
				'name'   => self::person_name( $row ),
				'reason' => $note,
				'url'    => MHC_Pages::panel_url( 'doctor', 'signup' ),
			),
			'mhc:doctor_rejected:' . (int) ( $row['id'] ?? 0 ) . ':' . (string) ( $row['reviewed_at'] ?? '' )
		);
	}

	/**
	 * @param array<string,mixed> $row Doctor row.
	 * @param array<int,string>   $changed Changed keys.
	 */
	public static function on_profile_changed( array $row, array $changed ): void {
		unset( $changed );
		$stamp = (string) ( $row['updated_at'] ?? '' );
		self::send_admins(
			'admin_doctor_profile_changed',
			array(
				'name'      => self::person_name( $row ),
				'mc_number' => (string) ( $row['mc_number'] ?? '' ),
				'url'       => admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTORS . '&doctor=' . (int) ( $row['id'] ?? 0 ) ),
			),
			'mhc:doctor_profile:' . (int) ( $row['id'] ?? 0 ) . ':' . $stamp
		);
	}

	/**
	 * @param array<string,string> $vars Vars.
	 */
	public static function send_admins( string $event, array $vars, string $dedupe_prefix ): bool {
		$phones = self::admin_phones();
		if ( ! $phones ) {
			return self::send( $event, '', $vars, $dedupe_prefix . ':none', 10 );
		}
		$ok = false;
		foreach ( $phones as $phone ) {
			$sent = self::send( $event, $phone, $vars, $dedupe_prefix . ':' . $phone, 10 );
			$ok   = $ok || $sent;
		}
		return $ok;
	}

	/**
	 * @return array<int,string>
	 */
	public static function admin_phones(): array {
		$list = MHC_Settings::get( 'admin_phones' );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$phones = array();
		foreach ( $list as $item ) {
			$raw = trim( (string) $item );
			if ( '' === $raw ) {
				continue;
			}
			if ( self::normalize_phone( $raw ) ) {
				$phones[] = self::normalize_phone( $raw );
				continue;
			}
			$uid = absint( $raw );
			if ( $uid > 0 ) {
				$p = self::admin_user_phone( $uid );
				if ( '' !== $p ) {
					$phones[] = $p;
				}
			}
		}
		return array_values( array_unique( $phones ) );
	}

	/**
	 * Admin recipient number, read like the nursing plugin's SMS settings:
	 * Billing phone first, then drplus_mobile, then mobile.
	 */
	public static function admin_user_phone( int $user_id ): string {
		foreach ( array( 'billing_phone', 'drplus_mobile', 'mobile' ) as $key ) {
			$v = get_user_meta( $user_id, $key, true );
			if ( is_string( $v ) && '' !== trim( $v ) ) {
				$n = self::normalize_phone( $v );
				if ( '' !== $n ) {
					return $n;
				}
			}
		}
		return '';
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function log_tail( int $limit = 30 ): array {
		$all = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}
		return array_slice( array_reverse( $all ), 0, max( 1, $limit ) );
	}

	/**
	 * @param array<string,string> $vars Vars.
	 */
	private static function dispatch( string $event, string $phone, array $vars, string $dedupe_key, int $priority, bool $test ): bool {
		if ( ! isset( self::events()[ $event ] ) ) {
			return false;
		}
		$cfg = self::config( $event );
		if ( ! $test && empty( $cfg['enabled'] ) ) {
			return false;
		}
		$phone   = self::normalize_phone( $phone );
		$body    = self::fill( $cfg['text'], $vars );
		$pattern = trim( $cfg['pattern'] );
		if ( '' === $phone ) {
			self::append_log( $event, '', $body, $pattern, $vars, $test, 'بدون شماره' );
			return false;
		}
		$mode = (string) MHC_Settings::get( 'sms_mode' );
		if ( 'live' !== $mode ) {
			$mode = 'log_only';
		}
		self::append_log( $event, $phone, $body, $pattern, $vars, $test, $mode );
		if ( 'log_only' === $mode ) {
			return true;
		}
		if ( '' === trim( $body ) && '' === $pattern ) {
			return false;
		}
		if ( ! class_exists( 'MSQ_Client' ) || ! is_callable( array( 'MSQ_Client', 'is_ready' ) ) || ! MSQ_Client::is_ready() ) {
			return false;
		}
		$id = MSQ_Client::enqueue(
			array(
				'channel'    => 'mhc',
				'event'      => $event,
				'phone'      => $phone,
				'body'       => $body,
				'pattern'    => $pattern,
				'vars'       => '' !== $pattern && class_exists( 'MNS_Faraz_Patterns' ) ? MNS_Faraz_Patterns::send_vars( self::vars_in_text( $cfg['text'], $vars ) ) : $vars,
				'priority'   => $priority,
				'dedupe_key' => $dedupe_key,
				'dedupe'     => 'skip',
			)
		);
		return $id > 0;
	}

	/**
	 * Record codes for the fixed links, read from the page address the caller passed:
	 * «…&course=12» gives {course}, «…&doctor=3» gives {doctor_id}.
	 *
	 * @param array<string,string> $vars Vars.
	 * @return array<string,string>
	 */
	private static function codes_from_url( array $vars ): array {
		$query = (string) wp_parse_url( (string) ( $vars['url'] ?? '' ), PHP_URL_QUERY );
		parse_str( $query, $q );
		if ( ! isset( $vars['course'] ) && ! empty( $q['course'] ) ) {
			$vars['course'] = (string) absint( $q['course'] );
		}
		if ( ! isset( $vars['doctor_id'] ) && ! empty( $q['doctor'] ) ) {
			$vars['doctor_id'] = (string) absint( $q['doctor'] );
		}
		return $vars;
	}

	/**
	 * Only the variables the text really uses (a pattern is built from the text).
	 *
	 * @param array<string,string> $vars Vars.
	 * @return array<string,string>
	 */
	private static function vars_in_text( string $text, array $vars ): array {
		$out = array();
		foreach ( $vars as $key => $value ) {
			if ( false !== strpos( $text, '{' . $key . '}' ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,string> $vars Vars.
	 */
	private static function fill( string $template, array $vars ): string {
		$out = $template;
		foreach ( $vars as $key => $value ) {
			$out = str_replace( '{' . $key . '}', (string) $value, $out );
		}
		return $out;
	}

	/**
	 * @return array<string,string>
	 */
	public static function sample_vars( string $event ): array {
		$meta = self::events()[ $event ] ?? array();
		$vars = array();
		foreach ( (array) ( $meta['vars'] ?? array() ) as $key ) {
			$key = (string) $key;
			if ( 'name' === $key ) {
				$vars[ $key ] = 'مهدی سعادت';
			} elseif ( 'doctor' === $key ) {
				$vars[ $key ] = 'مهدی تست‌پزشک';
			} elseif ( 'reason' === $key ) {
				$vars[ $key ] = 'مدارک ناخوانا یا ناقص است.';
			} elseif ( 'mc_number' === $key ) {
				$vars[ $key ] = '123456';
			} elseif ( 'course' === $key || 'doctor_id' === $key ) {
				$vars[ $key ] = '12';
			} elseif ( 'code' === $key ) {
				$vars[ $key ] = 'DR1234';
			} elseif ( 'invite' === $key ) {
				$vars[ $key ] = '1';
			} else {
				$vars[ $key ] = 'نمونه';
			}
		}
		return $vars;
	}

	/**
	 * @param array<string,string> $vars Vars.
	 */
	private static function append_log( string $event, string $phone, string $body, string $pattern, array $vars, bool $test, string $mode ): void {
		$all = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[] = array(
			'time'    => MHC_Clock::now_utc(),
			'event'   => $event,
			'phone'   => $phone,
			'body'    => $body,
			'pattern' => $pattern,
			'vars'    => $vars,
			'test'    => $test ? 1 : 0,
			'mode'    => $mode,
		);
		if ( count( $all ) > self::LOG_MAX ) {
			$all = array_slice( $all, -1 * self::LOG_MAX );
		}
		update_option( self::LOG_OPTION, $all, false );
	}

	/**
	 * @param array<string,mixed> $row Doctor row.
	 */
	private static function person_name( array $row ): string {
		$name = trim( (string) ( $row['first_name'] ?? '' ) . ' ' . (string) ( $row['last_name'] ?? '' ) );
		return '' !== $name ? $name : 'پزشک';
	}

	public static function user_phone( int $user_id ): string {
		if ( $user_id < 1 ) {
			return '';
		}
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$p = \DrPlus\Utils\User::get_phone( $user_id );
			if ( is_string( $p ) && '' !== $p ) {
				$n = self::normalize_phone( $p );
				if ( '' !== $n ) {
					return $n;
				}
			}
		}
		foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $key ) {
			$v = get_user_meta( $user_id, $key, true );
			if ( is_string( $v ) && '' !== $v ) {
				$n = self::normalize_phone( $v );
				if ( '' !== $n ) {
					return $n;
				}
			}
		}
		return '';
	}

	public static function normalize_phone( string $raw ): string {
		// Persian and Arabic digits (profiles often hold «۰۹۱۲…») become Latin first.
		$raw    = strtr( $raw, array_combine( array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ), array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ) ) );
		$digits = preg_replace( '/\D+/', '', $raw );
		if ( ! is_string( $digits ) || '' === $digits ) {
			return '';
		}
		if ( 0 === strpos( $digits, '0098' ) ) {
			$digits = '0' . substr( $digits, 4 );
		} elseif ( 0 === strpos( $digits, '98' ) && strlen( $digits ) >= 12 ) {
			$digits = '0' . substr( $digits, 2 );
		} elseif ( 10 === strlen( $digits ) && '9' === $digits[0] ) {
			$digits = '0' . $digits;
		}
		return preg_match( '/^09\d{9}$/', $digits ) ? $digits : '';
	}
}
