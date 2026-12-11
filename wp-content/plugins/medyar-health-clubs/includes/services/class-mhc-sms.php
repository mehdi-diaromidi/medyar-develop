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

	/**
	 * The texts every pattern made before 2026-12 was built from (the first defaults). A pattern with no
	 * text of its own keeps sending these variables.
	 *
	 * @return array<string,string>
	 */
	public static function legacy_texts(): array {
		return array(
			'admin_doctor_applied' => "درخواست پزشک جدید در باشگاه فشار خون ثبت شد.\nنام: {name}\nنظام پزشکی: {mc_number}\nمشاهده:\n{url}",
			'admin_patient_unassigned' => "بیماری در باشگاه فشار خون بدون پزشک در صف تخصیص مانده است.\n{url}",
			'admin_doctor_profile_changed' => "اطلاعات پزشک در باشگاه فشار خون تغییر کرد.\nنام: {name}\nنظام پزشکی: {mc_number}\nمشاهده:\n{url}",
			'doctor_applied' => "{name} عزیز، درخواست عضویت شما در باشگاه فشار خون مدیار ثبت شد و در صف بررسی است. نتیجه با پیامک اطلاع داده می‌شود.",
			'doctor_approved' => "{name} عزیز، عضویت شما در باشگاه فشار خون مدیار تأیید شد. لینک اختصاصی معرفی بیمار در پنل پزشکان فعال است.\n{url}",
			'doctor_rejected' => "{name} عزیز، درخواست عضویت شما در باشگاه فشار خون تأیید نشد.\nدلیل: {reason}\nمی‌توانید اطلاعات را اصلاح و دوباره ارسال کنید.\n{url}",
			'doctor_patient_registered' => "پزشک گرامی، بیماری با لینک شما در باشگاه فشار خون ثبت‌نام کرد.\n{url}",
			'doctor_report_phase2' => 'پزشک گرامی، گزارش پایش بعد از دارو یکی از بیماران شما آماده بررسی است. برای مشاهده گزارش وارد پنل پزشکان مدیار شوید.',
			'doctor_assigned' => "پزشک گرامی، یک دوره‌ی پایش فشار خون به شما سپرده شد.\n{url}",
			'doctor_link_expired' => 'پزشک گرامی، لینک معرفی یکی از بیماران به دلیل عدم پرداخت منقضی شد.',
			'patient_paid' => "{name} عزیز، پرداخت دوره‌ی باشگاه فشار خون با موفقیت ثبت شد.\n{url}",
			'patient_doctor_assigned' => "{name} عزیز، پزشک دوره‌ی شما در باشگاه فشار خون مشخص شد.\n{url}",
			'patient_slot_reminder' => "{name} عزیز، زمان ثبت فشار خون این نوبت رسیده است.\n{url}",
			'patient_monitoring_closed' => "{name} عزیز، پنجره‌ی پایش بسته شد و گزارش برای پزشک ارسال شد.\n{url}",
			'patient_decision_ready' => "{name} عزیز، نتیجه‌ی بررسی پزشک آماده است.\n{url}",
			'patient_phase2_reminder' => "{name} عزیز، پایش بعد از دارو را از پنل باشگاه شروع کنید.\n{url}",
			'patient_link_expired' => "{name} عزیز، لینک پزشک به دلیل عدم پرداخت منقضی شد.\n{url}",
			'patient_course_closed' => "{name} عزیز، دوره‌ی شما بسته شد. از پنل به پزشک امتیاز دهید.\n{url}",
			'patient_coupon' => "{name} عزیز، با کد {code} دوره‌ی باشگاه فشار خون مدیار را با {discount} تخفیف بگیرید. {expires}\n{url}",
			'patient_invited' => "دکتر {doctor} شما را به باشگاه فشار خون مدیار دعوت کرده است. ثبت‌نام: {url}",
		);
	}

	/**
	 * Texts were rewritten (same variables, so pattern codes keep working). A saved text that is still an old
	 * default is cleared so the new default is used; texts the admin wrote and every pattern code stay.
	 */
	public static function upgrade_texts(): void {
		if ( (int) get_option( 'mhc_sms_texts_v', 1 ) >= 2 ) {
			return;
		}
		$old   = self::legacy_texts();
		$norm  = static function ( string $event, string $t ): string {
			$t = self::static_text( $event, self::without_admin_head( $t ) );
			$t = str_replace( array( 'هٔ', 'ۀ', "\r" ), array( 'ه‌ی', 'ه‌ی', '' ), $t );
			return (string) preg_replace( '/\s+/u', ' ', trim( $t ) );
		};
		$saved = MHC_Settings::get( 'sms' );
		if ( is_array( $saved ) ) {
			foreach ( $old as $event => $text ) {
				if ( isset( $saved[ $event ]['text'] ) && '' !== trim( (string) $saved[ $event ]['text'] ) && $norm( $event, (string) $saved[ $event ]['text'] ) === $norm( $event, $text ) ) {
					$saved[ $event ]['text'] = '';
				}
			}
			MHC_Settings::update_many( array( 'sms' => $saved ) );
		}
		update_option( 'mhc_sms_texts_v', 2, false );
	}

	/**
	 * Doctor texts now name the patient. Every pattern first gets the text it was built from written down
	 * (so it keeps its variables); then a saved text that is still the previous default is cleared.
	 */
	public static function upgrade_texts_v3(): void {
		if ( (int) get_option( 'mhc_sms_texts_v', 1 ) >= 3 || (int) get_option( 'mhc_sms_texts_v', 1 ) < 2 ) {
			return;
		}
		$prev  = array(
			'doctor_report_ready' => 'پزشک گرامی، گزارش پایش اولیه فشار خون یکی از بیماران معرفی‌شده توسط شما آماده بررسی است. برای مشاهده گزارش وارد پنل پزشکان مدیار شوید.',
			'doctor_report_phase2' => "پزشک گرامی، گزارش پایش بعد از دارو یکی از بیماران شما آماده‌ی بررسی است. لطفاً وارد پنل پزشکان مدیار شوید و نتیجه‌ی درمان را بررسی و تصمیم خود را ثبت کنید.",
			'doctor_assigned' => "پزشک گرامی، یک دوره‌ی پایش فشار خون در باشگاه مدیار به شما سپرده شد. گزارش پایش این بیمار پس از تکمیل، برای بررسی در پنل پزشکان قرار می‌گیرد.\n{url}",
			'doctor_patient_registered' => "پزشک گرامی، بیماری با لینک اختصاصی شما در باشگاه فشار خون مدیار ثبت‌نام کرد. پس از پرداخت و پایش اولیه، گزارش او برای بررسی به پنل شما می‌رسد.\n{url}",
			'doctor_link_expired' => "پزشک گرامی، یکی از بیمارانی که با لینک شما ثبت‌نام کرده بود ظرف {days} روز پرداخت نکرد و لینک معرفی او منقضی شد. در صورت تمایل می‌توانید دوباره او را دعوت کنید.",
		);
		$saved = MHC_Settings::get( 'sms' );
		if ( is_array( $saved ) ) {
			foreach ( $saved as $event => $row ) {
				if ( ! is_array( $row ) || '' === (string) ( $row['pattern'] ?? '' ) || array_key_exists( 'pattern_text', $row ) ) {
					continue;
				}
				if ( isset( $row['text'] ) && '' !== trim( (string) $row['text'] ) ) {
					$saved[ $event ]['pattern_text'] = (string) $row['text'];
				} else {
					$legacy                          = self::legacy_texts();
					$saved[ $event ]['pattern_text'] = (string) ( $legacy[ $event ] ?? $prev[ $event ] ?? '' );
				}
			}
			$norm = static function ( string $event, string $t ): string {
				$t = self::static_text( $event, self::without_admin_head( $t ) );
				$t = str_replace( array( 'هٔ', 'ۀ', "\r" ), array( 'ه‌ی', 'ه‌ی', '' ), $t );
				return (string) preg_replace( '/\s+/u', ' ', trim( $t ) );
			};
			$legacy = self::legacy_texts();
			foreach ( $prev as $event => $text ) {
				$now = (string) ( $saved[ $event ]['text'] ?? '' );
				if ( '' === trim( $now ) ) {
					continue;
				}
				$olds = array( $text );
				if ( isset( $legacy[ $event ] ) ) {
					$olds[] = $legacy[ $event ];
				}
				foreach ( $olds as $old ) {
					if ( $norm( $event, $now ) === $norm( $event, $old ) ) {
						$saved[ $event ]['text'] = '';
						break;
					}
				}
			}
			MHC_Settings::update_many( array( 'sms' => $saved ) );
		}
		update_option( 'mhc_sms_texts_v', 3, false );
	}

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'upgrade_texts' ), 20 );
		add_action( 'init', array( __CLASS__, 'upgrade_texts_v3' ), 21 );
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
				'vars'    => array( 'name', 'specialty', 'mc_number', 'url' ),
				'text'    => "درخواست عضویت پزشک جدید در باشگاه فشار خون ثبت شد و منتظر بررسی شماست.\nنام: {name}\nتخصص: {specialty}\nنظام پزشکی: {mc_number}\nبررسی و تأیید:\n{url}",
				'enabled' => 1,
			),
			'admin_patient_unassigned'      => array(
				'title'   => 'بیمار بی‌پزشک در صف',
				'group'   => 'admin',
				'hint'    => 'وقتی بیماری بدون پزشک در صف تخصیص بماند.',
				'vars'    => array( 'patient', 'url' ),
				'text'    => "بیمار {patient} دوره‌ی باشگاه فشار خون را پرداخت کرده ولی هنوز پزشکی برایش تعیین نشده است. لطفاً از صف تخصیص، پزشک او را مشخص کنید.\n{url}",
				'enabled' => 1,
			),
			'admin_doctor_profile_changed'  => array(
				'title'   => 'تغییر اطلاعات پزشک',
				'group'   => 'admin',
				'hint'    => 'وقتی پزشک شماره‌ی نظام پزشکی یا مدارک پروفایل را عوض کند.',
				'vars'    => array( 'name', 'mc_number', 'url' ),
				'text'    => "پزشک {name} شماره‌ی نظام پزشکی یا مدارک پروفایل خود را در باشگاه فشار خون تغییر داد.\nنظام پزشکی: {mc_number}\nبررسی تغییرات:\n{url}",
				'enabled' => 1,
			),
			'doctor_applied'                => array(
				'title'   => 'درخواست پزشک ثبت شد',
				'group'   => 'doctor',
				'hint'    => 'برای خود پزشک وقتی درخواست در صف بررسی قرار می‌گیرد.',
				'vars'    => array( 'name', 'url' ),
				'text'    => "{name} عزیز، درخواست عضویت شما در باشگاه فشار خون مدیار ثبت شد. اطلاعات و مدارک شما توسط تیم مدیار بررسی می‌شود و نتیجه را با پیامک به شما اطلاع می‌دهیم.",
				'enabled' => 1,
			),
			'doctor_approved'               => array(
				'title'   => 'تأیید پزشک',
				'group'   => 'doctor',
				'hint'    => 'وقتی مدیر درخواست پزشک را تأیید کند.',
				'vars'    => array( 'name', 'invite_code', 'url' ),
				'text'    => "{name} عزیز، عضویت شما در باشگاه فشار خون مدیار تأیید شد.\nکد معرفی شما: {invite_code}\nلینک اختصاصی‌تان را از پنل پزشکان برای بیماران بفرستید تا دوره‌ی پایش فشار خون زیر نظر شما انجام شود.\n{url}",
				'enabled' => 1,
			),
			'doctor_rejected'               => array(
				'title'   => 'رد درخواست پزشک',
				'group'   => 'doctor',
				'hint'    => 'وقتی مدیر درخواست را با دلیل رد کند. متغیر reason دلیل رد است.',
				'vars'    => array( 'name', 'reason', 'url' ),
				'text'    => "{name} عزیز، درخواست عضویت شما در باشگاه فشار خون مدیار تأیید نشد.\nدلیل: {reason}\nپس از اصلاح اطلاعات یا مدارک، می‌توانید درخواست را از این لینک دوباره ارسال کنید:\n{url}",
				'enabled' => 1,
			),
			'doctor_patient_registered'     => array(
				'title'   => 'ثبت‌نام بیمار با لینک پزشک',
				'group'   => 'doctor',
				'hint'    => 'وقتی بیماری از لینک اختصاصی پزشک ثبت‌نام کند.',
				'vars'    => array( 'patient', 'url' ),
				'text'    => "پزشک گرامی، بیمار {patient} با لینک اختصاصی شما در باشگاه فشار خون مدیار ثبت‌نام کرد. پس از پرداخت و پایش اولیه، گزارش او برای بررسی به پنل شما می‌رسد.\n{url}",
				'enabled' => 1,
			),
			'doctor_report_ready'           => array(
				'title'   => 'گزارش پایش آماده بررسی است',
				'group'   => 'doctor',
				'hint'    => 'وقتی پایش اولیه‌ی بیمار تمام شود و گزارش برای پزشک برود. patient نام بیمار است.',
				'vars'    => array( 'patient' ),
				'text'    => "پزشک گرامی، گزارش پایش اولیه‌ی فشار خون بیمار {patient} که توسط شما معرفی شده آماده‌ی بررسی است. برای مشاهده‌ی گزارش و ثبت نسخه وارد پنل پزشکان مدیار شوید.",
				'enabled' => 1,
			),
			'doctor_report_phase2'          => array(
				'title'   => 'گزارش پایش بعد از دارو آماده است',
				'group'   => 'doctor',
				'hint'    => 'وقتی گزارش نوبت‌های بعد از دارو برای پزشک آماده شود.',
				'vars'    => array( 'patient' ),
				'text'    => "پزشک گرامی، گزارش پایش بعد از دارو بیمار {patient} آماده‌ی بررسی است. لطفاً وارد پنل پزشکان مدیار شوید و نتیجه‌ی درمان را بررسی و تصمیم خود را ثبت کنید.",
				'enabled' => 1,
			),
			'doctor_assigned'               => array(
				'title'   => 'دوره به پزشک سپرده شد',
				'group'   => 'doctor',
				'hint'    => 'وقتی یک دوره به پزشک تخصیص داده شود.',
				'vars'    => array( 'patient', 'url' ),
				'text'    => "پزشک گرامی، دوره‌ی پایش فشار خون بیمار {patient} در باشگاه مدیار به شما سپرده شد. گزارش پایش او پس از تکمیل، برای بررسی در پنل پزشکان قرار می‌گیرد.\n{url}",
				'enabled' => 1,
			),
			'doctor_link_expired'           => array(
				'title'   => 'انقضای لینک بیمار (پزشک)',
				'group'   => 'doctor',
				'hint'    => 'وقتی بیمار از لینک پزشک ثبت‌نام کرده ولی پرداخت نکرده و لینک منقضی شود.',
				'vars'    => array( 'patient', 'days' ),
				'text'    => "پزشک گرامی، بیمار {patient} که با لینک شما ثبت‌نام کرده بود ظرف {days} روز پرداخت نکرد و لینک معرفی او منقضی شد. در صورت تمایل می‌توانید دوباره او را دعوت کنید.",
				'enabled' => 1,
			),
			'patient_paid'                  => array(
				'title'   => 'پرداخت موفق',
				'group'   => 'patient',
				'hint'    => 'بعد از پرداخت موفق دوره برای بیمار.',
				'vars'    => array( 'name', 'amount', 'url' ),
				'text'    => "{name} عزیز، پرداخت دوره‌ی پایش فشار خون باشگاه مدیار با موفقیت انجام شد.\nمبلغ: {amount}\nاز لینک زیر وارد پنل شوید و مراحل بعدی دوره را دنبال کنید.\n{url}",
				'enabled' => 1,
			),
			'patient_doctor_assigned'       => array(
				'title'   => 'پزشک برای بیمار مشخص شد',
				'group'   => 'patient',
				'hint'    => 'وقتی پزشک دوره برای بیمار تعیین شود.',
				'vars'    => array( 'name', 'doctor', 'url' ),
				'text'    => "{name} عزیز، پزشک دوره‌ی شما در باشگاه فشار خون مدیار مشخص شد: دکتر {doctor}\nگزارش پایش شما را ایشان بررسی می‌کنند؛ مراحل بعدی را از لینک زیر ببینید.\n{url}",
				'enabled' => 1,
			),
			'patient_slot_reminder'         => array(
				'title'   => 'یادآوری نوبت پایش',
				'group'   => 'patient',
				'hint'    => 'سر هر نوبت ثبت فشار.',
				'vars'    => array( 'name', 'window', 'url' ),
				'text'    => "{name} عزیز، زمان ثبت فشار خون این نوبت رسیده و تا {window} دقیقه فرصت ثبت دارید. پس از ۵ دقیقه استراحت در حالت نشسته، فشار خود را اندازه بگیرید و در پنل ثبت کنید.\n{url}",
				'enabled' => 1,
			),
			'patient_monitoring_closed'     => array(
				'title'   => 'بسته شدن پایش',
				'group'   => 'patient',
				'hint'    => 'وقتی پنجره‌ی پایش بسته شود و گزارش برای پزشک برود.',
				'vars'    => array( 'name', 'doctor', 'url' ),
				'text'    => "{name} عزیز، پایش این مرحله به پایان رسید و گزارش فشار خون شما برای دکتر {doctor} ارسال شد. پس از بررسی، نتیجه را با پیامک به شما اطلاع می‌دهیم.\n{url}",
				'enabled' => 1,
			),
			'patient_decision_ready'        => array(
				'title'   => 'نسخه یا تصمیم پزشک آماده است',
				'group'   => 'patient',
				'hint'    => 'وقتی پزشک نسخه یا تصمیم را ثبت کند.',
				'vars'    => array( 'name', 'doctor', 'url' ),
				'text'    => "{name} عزیز، دکتر {doctor} گزارش پایش شما را بررسی کرد و نسخه یا توصیه‌ی ایشان آماده است. برای دیدن نتیجه و مراحل بعدی وارد پنل شوید.\n{url}",
				'enabled' => 1,
			),
			'patient_phase2_reminder'       => array(
				'title'   => 'یادآوری شروع پایش بعد از دارو',
				'group'   => 'patient',
				'hint'    => 'اگر بیمار پایش بعد از دارو را در مهلت تنظیمات شروع نکند.',
				'vars'    => array( 'name', 'days', 'url' ),
				'text'    => "{name} عزیز، {days} روز از ثبت نسخه گذشته و پایش فشار خون بعد از دارو هنوز آغاز نشده است. برای اینکه پزشک بتواند اثر درمان را بررسی کند، از لینک زیر پایش را شروع کنید.\n{url}",
				'enabled' => 1,
			),
			'patient_link_expired'          => array(
				'title'   => 'انقضای لینک (بیمار)',
				'group'   => 'patient',
				'hint'    => 'وقتی بیمار ثبت‌نام کرده ولی پرداخت نکرده و لینک پزشک منقضی شود.',
				'vars'    => array( 'name', 'days', 'url' ),
				'text'    => "{name} عزیز، چون پرداخت دوره ظرف {days} روز انجام نشد، لینک دعوت پزشک شما منقضی شد. برای شروع دوره می‌توانید دوباره از سایت باشگاه ثبت‌نام کنید.\n{url}",
				'enabled' => 1,
			),
			'patient_course_closed'         => array(
				'title'   => 'پایان دوره و دعوت به امتیاز',
				'group'   => 'patient',
				'hint'    => 'وقتی مدیر نتیجه‌ی دوره را ثبت کند.',
				'vars'    => array( 'name', 'doctor', 'url' ),
				'text'    => "{name} عزیز، دوره‌ی باشگاه فشار خون شما به پایان رسید. نتیجه‌ی دوره را در پنل ببینید و با امتیاز دادن به دکتر {doctor}، به بهتر شدن خدمات کمک کنید.\n{url}",
				'enabled' => 1,
			),
			'patient_coupon'                => array(
				'title'   => 'کد تخفیف',
				'group'   => 'patient',
				'hint'    => 'وقتی مدیر از تنظیمات «کد تخفیف» کدی را برای کاربران پیامک کند. discount مقدار تخفیف است و expires جمله‌ی تاریخ اعتبار (اگر تاریخ پایان داشته باشد).',
				'vars'    => array( 'name', 'code', 'discount', 'expires', 'url' ),
				'text'    => "{name} عزیز، با کد تخفیف {code} دوره‌ی پایش فشار خون باشگاه مدیار را با {discount} تخفیف تهیه کنید. کد را هنگام پرداخت دوره وارد کنید. {expires}\n{url}",
				'enabled' => 1,
			),
			'patient_invited'               => array(
				'title'   => 'دعوت پزشک',
				'group'   => 'patient',
				'hint'    => 'پیامک دعوت که پزشک برای بیمار می‌فرستد. نام بیمار را نداریم؛ از نام پزشک و لینک استفاده کنید.',
				'vars'    => array( 'doctor', 'url' ),
				'text'    => "دکتر {doctor} شما را به دوره‌ی پایش فشار خون باشگاه مدیار دعوت کرده است. فشار خون را در خانه ثبت می‌کنید و پزشک گزارش آن را بررسی می‌کند. ثبت‌نام: {url}",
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
			'patient_coupon'               => MHC_Pages::panel_url( 'patient', 'course' ),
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
			'enabled'      => 0,
			'text'         => '',
			'pattern'      => '',
			'pattern_text' => '',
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
		if ( '' !== $base['pattern'] ) {
			// The variables a pattern takes are those of the text it was built from.
			if ( isset( $row['pattern_text'] ) && '' !== trim( (string) $row['pattern_text'] ) ) {
				$base['pattern_text'] = self::static_text( $event, (string) $row['pattern_text'] );
			} elseif ( ! array_key_exists( 'pattern_text', $row ) && isset( $row['text'] ) && '' !== trim( (string) $row['text'] ) ) {
				$base['pattern_text'] = self::static_text( $event, (string) $row['text'] );
			} else {
				$legacy               = self::legacy_texts();
				$base['pattern_text'] = self::static_text( $event, (string) ( $legacy[ $event ] ?? $base['text'] ) );
			}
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
		$vars = self::details( $event, self::codes_from_url( $vars ) );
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
				'specialty' => '' !== (string) ( $row['specialty'] ?? '' ) ? (string) $row['specialty'] : 'ثبت نشده',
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
				'name'        => self::person_name( $row ),
				'invite_code' => (string) ( $row['invite_code'] ?? '' ),
				'url'         => MHC_Pages::panel_url( 'doctor', 'dashboard' ),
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
				'vars'       => '' !== $pattern && class_exists( 'MNS_Faraz_Patterns' ) ? MNS_Faraz_Patterns::send_vars( self::vars_in_text( '' !== $cfg['pattern_text'] ? $cfg['pattern_text'] : $cfg['text'], $vars ) ) : $vars,
				'priority'   => $priority,
				'dedupe_key' => $dedupe_key,
				'dedupe'     => 'skip',
			)
		);
		return $id > 0;
	}

	/**
	 * Details any text may use, filled from the course the message is about and the settings:
	 * {number} course number, {doctor} its doctor, {patient} the patient, {amount} what was paid,
	 * {window} minutes to record a reading, {days} the deadline of the reminder or expiry.
	 *
	 * @param array<string,string> $vars Vars.
	 * @return array<string,string>
	 */
	private static function details( string $event, array $vars ): array {
		$fa  = static function ( $s ): string {
			return class_exists( 'MNS_Format' ) ? MNS_Format::digits( (string) $s ) : (string) $s;
		};
		$set = static function ( string $k, $v ) use ( &$vars ): void {
			if ( ! isset( $vars[ $k ] ) && '' !== (string) $v ) {
				$vars[ $k ] = (string) $v;
			}
		};
		$set( 'window', $fa( (int) MHC_Settings::get( 'window_minutes' ) ) );
		if ( 'patient_phase2_reminder' === $event ) {
			$set( 'days', $fa( max( 1, (int) MHC_Settings::get( 'phase2_reminder_days' ) ) ) );
		} elseif ( in_array( $event, array( 'patient_link_expired', 'doctor_link_expired' ), true ) ) {
			$set( 'days', $fa( max( 1, (int) MHC_Settings::get( 'invite_valid_days' ) ) ) );
		}
		$cid = isset( $vars['course'] ) ? absint( $vars['course'] ) : 0;
		if ( $cid < 1 || ! class_exists( 'MHC_DB' ) ) {
			return $vars;
		}
		global $wpdb;
		$c = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MHC_DB::table( 'courses' ) . ' WHERE id = %d', $cid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! is_array( $c ) ) {
			return $vars;
		}
		$set( 'number', $fa( (int) $c['number'] ) );
		$paid = (int) $c['paid_amount'];
		$set( 'amount', class_exists( 'MNS_Format' ) ? MNS_Format::toman( $paid ) : number_format( $paid ) . ' تومان' );
		$user = get_userdata( (int) $c['patient_user_id'] );
		if ( $user ) {
			$set( 'patient', trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name );
		}
		if ( (int) $c['doctor_id'] > 0 ) {
			$d = $wpdb->get_row( $wpdb->prepare( 'SELECT first_name, last_name FROM ' . MHC_DB::table( 'doctors' ) . ' WHERE id = %d', (int) $c['doctor_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( is_array( $d ) ) {
				$set( 'doctor', trim( (string) preg_replace( '/^\s*دکتر\s+/u', '', trim( $d['first_name'] . ' ' . $d['last_name'] ) ) ) );
			}
		}
		return $vars;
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
