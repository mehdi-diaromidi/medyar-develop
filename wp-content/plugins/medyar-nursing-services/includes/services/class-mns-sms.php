<?php
/**
 * SMS via medyar-sms-queue only (T-1.5 / 05 §4).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Sms {

	public const EVT_NURSE_APPLY       = 'nurse_apply';
	public const EVT_NURSE_APPLY_ADMIN = 'nurse_apply_admin';
	public const EVT_NURSE_APPROVED    = 'nurse_approved';
	public const EVT_NURSE_ADDED       = 'nurse_added';
	public const EVT_NURSE_REJECTED    = 'nurse_rejected';
	public const EVT_ORDER_CREATED         = 'order_created';
	public const EVT_ORDER_ASSIGNED        = 'order_assigned';
	public const EVT_ORDER_ASSIGNED_NURSE  = 'order_assigned_nurse';
	public const EVT_ORDER_ASSIGNED_ADMIN  = 'order_assigned_admin';
	public const EVT_SERVICE_ENDED         = 'service_ended';
	public const EVT_URGENT_ADMIN          = 'urgent_admin';
	public const EVT_INVOICE_ISSUED        = 'invoice_issued';
	public const EVT_INVOICE_REMIND        = 'invoice_remind';
	public const EVT_PAYMENT_OK            = 'payment_ok';
	public const EVT_ORDER_UNASSIGNED      = 'order_unassigned';
	public const EVT_ORDER_CANCELLED       = 'order_cancelled';
	public const EVT_ADMIN_DIGEST          = 'admin_digest';
	// Added 2026-11-27 (SMS review): every message any role should get, each with its own text and pattern.
	public const EVT_ORDER_WAITING_ADMIN   = 'order_waiting_admin';
	public const EVT_NURSE_RELEASE_ADMIN   = 'nurse_release_admin';
	public const EVT_VISIT_REMINDER        = 'visit_reminder';
	public const EVT_ORDER_REVIEW          = 'order_review';
	public const EVT_TIME_CHANGED          = 'order_time_changed';
	public const EVT_LOYALTY_REWARD        = 'loyalty_reward';
	public const EVT_VISIT_REMINDER_NURSE  = 'visit_reminder_nurse';
	public const EVT_TIME_CHANGED_NURSE    = 'order_time_changed_nurse';
	public const EVT_ORDER_MISSED_NURSE    = 'order_missed_nurse';
	public const EVT_REPORT_PENDING_NURSE  = 'report_pending_nurse';
	public const EVT_NURSE_SHARE_PAID      = 'nurse_share_paid';
	public const EVT_NURSE_SUSPENDED       = 'nurse_suspended';
	public const EVT_NURSE_REINSTATED      = 'nurse_reinstated';

	// Added 2026-11-28: the remaining places where somebody has to hear about something.
	public const EVT_DISPUTE_ADMIN          = 'dispute_admin';
	public const EVT_DISPUTE_CLOSED         = 'dispute_closed';
	public const EVT_PAY_PROBLEM_ADMIN      = 'pay_problem_admin';
	public const EVT_PAY_TO_WALLET          = 'pay_to_wallet';
	public const EVT_WALLET_FAIL_ADMIN      = 'wallet_fail_admin';
	public const EVT_ORDER_CANCELLED_ADMIN  = 'order_cancelled_admin';
	public const EVT_ORDER_EDITED_NURSE     = 'order_edited_nurse';
	public const EVT_RECURRING_FAILED_ADMIN = 'recurring_failed_admin';

	// Added 2026-11-28 (owner): full new-order notice and the two «how was it?» messages.
	public const EVT_ORDER_CREATED_ADMIN = 'order_created_admin';
	public const EVT_SURVEY_PATIENT      = 'survey_patient';
	public const EVT_SURVEY_NURSE        = 'survey_nurse';
	// Added 2026-12-01 (owner): «سفارش فوری» has its own messages (with the arrive-by time).
	public const EVT_URGENT_CREATED        = 'urgent_created';
	public const EVT_URGENT_CREATED_ADMIN  = 'urgent_created_admin';
	public const EVT_URGENT_ASSIGNED       = 'urgent_assigned';
	public const EVT_URGENT_ASSIGNED_NURSE = 'urgent_assigned_nurse';
	public const EVT_URGENT_WAITING_ADMIN  = 'urgent_waiting_admin';
	/** Admins are reminded once when an urgent order is still without a nurse this many minutes after it was placed. */
	public const URGENT_REMIND_MIN = 15;
	// Auto mode: one admin SMS for «created + auto-assigned» (manual keeps created + assigned separate).
	public const EVT_ORDER_AUTO_ASSIGNED_ADMIN = 'order_auto_assigned_admin';

	/** Every message to an admin opens with these two lines. */
	public const ADMIN_TITLE    = 'پروژه پرستاری';
	public const ADMIN_GREETING = 'سلام مدیر';

	/** A text without whatever heading it already opens with. */
	private static function without_admin_head( string $text ): string {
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

	private static function with_admin_head( string $text ): string {
		return self::ADMIN_TITLE . "\n" . self::ADMIN_GREETING . "\n" . self::without_admin_head( $text );
	}

	/** Hour (Tehran) of the «فردا نوبت دارید» reminders, and hours after «پایان خدمت» before the report reminder. */
	public const REMINDER_HOUR       = 18;
	public const REPORT_PENDING_HOURS = 3;

	/**
	 * Event catalog for admin SMS UI (T-K.3).
	 *
	 * @return array<string,array{title:string,audience:string,group:string,hint:string,vars:array<int,string>}>
	 */
	public static function events_catalog(): array {
		return array(
			self::EVT_URGENT_ADMIN            => array(
				'title'    => 'هشدار فوری ادمین',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'وقتی سفارشی «نیازمند بررسی» می‌شود: گزارش ناقص، تأییدنشدن دارو، شروع‌نشدن خدمت یا نبود پرستار.',
				'vars'     => array( 'code', 'oid' ),
			),
			self::EVT_NURSE_APPLY_ADMIN       => array(
				'title'    => 'ثبت درخواست عضویت پرستار (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'برای ادمین‌های انتخاب‌شده وقتی پرستار درخواست عضویت می‌دهد.',
				'vars'     => array( 'name', 'nid' ),
			),
			self::EVT_ORDER_ASSIGNED_ADMIN    => array(
				'title'    => 'تخصیص پرستار — حالت دستی (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'وقتی پشتیبانی پرستار را دستی تخصیص یا تغییر می‌دهد. در حالت خودکار از پیامک «تخصیص خودکار» استفاده می‌شود.',
				'vars'     => array( 'code', 'patient_name', 'phone', 'service', 'date', 'shift', 'province', 'city', 'area', 'address', 'nurse_name', 'nurse_phone', 'nurse_gender', 'license', 'oid' ),
			),
			self::EVT_ORDER_AUTO_ASSIGNED_ADMIN => array(
				'title'    => 'ثبت و تخصیص خودکار (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'فقط وقتی حالت تخصیص «خودکار» است و پرستار همان لحظه پیدا شد؛ یک پیامک ترکیبی به‌جای جدا کردن ثبت و تخصیص.',
				'vars'     => array( 'code', 'patient_name', 'phone', 'service', 'date', 'shift', 'province', 'city', 'area', 'address', 'nurse_name', 'nurse_phone', 'nurse_gender', 'license', 'oid' ),
			),
			self::EVT_NURSE_APPLY             => array(
				'title'    => 'درخواست عضویت در صف بررسی',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'برای خود پرستار وقتی درخواستش در صف بررسی قرار می‌گیرد.',
				'vars'     => array( 'name' ),
			),
			self::EVT_NURSE_APPROVED          => array(
				'title'    => 'تأیید عضویت پرستار',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی درخواست عضویت پرستار تأیید شود.',
				'vars'     => array( 'name' ),
			),
			self::EVT_NURSE_ADDED             => array(
				'title'    => 'افزودن پرستار توسط ادمین',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی ادمین پرستار را دستی ثبت و فعال می‌کند.',
				'vars'     => array( 'name' ),
			),
			self::EVT_NURSE_REJECTED          => array(
				'title'    => 'رد عضویت پرستار',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی درخواست عضویت پرستار رد شود.',
				'vars'     => array( 'name' ),
			),
			self::EVT_ORDER_ASSIGNED_NURSE    => array(
				'title'    => 'تخصیص سفارش (پرستار)',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'برای پرستار تخصیص‌یافته هنگام assign/reassign.',
				'vars'     => array( 'code', 'patient_name', 'phone', 'service', 'date', 'shift', 'area', 'address', 'loc', 'ref' ),
			),
			self::EVT_ORDER_UNASSIGNED        => array(
				'title'    => 'لغو تخصیص پرستار',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی تخصیص پرستار لغو شود (مثلاً با کنسل سفارش).',
				'vars'     => array( 'code' ),
			),
			self::EVT_ORDER_CREATED           => array(
				'title'    => 'ثبت سفارش',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'بعد از ثبت موفق سفارش برای بیمار.',
				'vars'     => array( 'code', 'ref' ),
			),
			self::EVT_ORDER_ASSIGNED          => array(
				'title'    => 'تخصیص پرستار (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'برای بیمار هنگام assign/reassign.',
				'vars'     => array( 'code', 'nurse_name', 'nurse_gender', 'license', 'nurse_phone', 'service', 'date', 'shift', 'ref' ),
			),
			self::EVT_SERVICE_ENDED           => array(
				'title'    => 'پایان خدمت',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'وقتی خدمت توسط پرستار پایان یابد.',
				'vars'     => array( 'code', 'ref' ),
			),
			self::EVT_INVOICE_ISSUED          => array(
				'title'    => 'صدور فاکتور / لینک پرداخت',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'بعد از پایان خدمت و صدور خودکار فاکتور. %token% بخش آخر لینک پرداخت است و تنها متغیر لینک است.',
				'vars'     => array( 'code', 'amount', 'token' ),
			),
			self::EVT_INVOICE_REMIND          => array(
				'title'    => 'یادآوری پرداخت فاکتور',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'یادآوری خودکار فاکتورهای باز. مثل صدور فاکتور، %token% بخش آخر لینک پرداخت است.',
				'vars'     => array( 'code', 'amount', 'token' ),
			),
			self::EVT_PAYMENT_OK              => array(
				'title'    => 'پرداخت موفق',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'بعد از پرداخت موفق فاکتور.',
				'vars'     => array( 'code', 'amount', 'ref' ),
			),
			self::EVT_ORDER_CANCELLED         => array(
				'title'    => 'لغو سفارش',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'وقتی سفارش توسط بیمار یا ادمین لغو شود.',
				'vars'     => array( 'code', 'ref' ),
			),
			self::EVT_ADMIN_DIGEST            => array(
				'title'    => 'خلاصه‌ی شبانه‌ی هشدارها (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'ساعت ۲۲ هر شب برای ادمین‌های انتخاب‌شده، فقط اگر هشداری باشد (همراه ایمیل).',
				'vars'     => array( 'no_nurse', 'not_started', 'applications', 'unpaid', 'sms_fail', 'wallet_fail' ),
			),
			self::EVT_ORDER_WAITING_ADMIN     => array(
				'title'    => 'سفارش بدون پرستار — شکست تخصیص خودکار (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'فقط وقتی حالت تخصیص خودکار است و برای سفارش تازه‌ثبت‌شده پرستار آزاد پیدا نشد. در حالت دستی از «ثبت سفارش» استفاده می‌شود.',
				'vars'     => array( 'code', 'patient_name', 'date', 'shift', 'oid' ),
			),
			self::EVT_NURSE_RELEASE_ADMIN     => array(
				'title'    => 'انصراف پرستار از سفارش (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'وقتی پرستار سفارش تخصیص‌یافته را پس می‌دهد؛ می‌گوید پرستار جایگزین خودکار پیدا شد یا نه.',
				'vars'     => array( 'code', 'name', 'reason', 'replacement', 'date', 'shift', 'oid' ),
			),
			self::EVT_VISIT_REMINDER_NURSE    => array(
				'title'    => 'یادآوری سفارش‌های فردا (پرستار)',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'ساعت ۱۸ روز قبل، یک پیامک برای هر پرستاری که فردا سفارش دارد.',
				'vars'     => array( 'count', 'date' ),
			),
			self::EVT_TIME_CHANGED_NURSE      => array(
				'title'    => 'تغییر زمان سفارش (پرستار)',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی پشتیبانی تاریخ یا بازه‌ی سفارشِ تخصیص‌یافته را عوض می‌کند.',
				'vars'     => array( 'code', 'patient_name', 'date', 'shift', 'ref' ),
			),
			self::EVT_ORDER_MISSED_NURSE      => array(
				'title'    => 'سفارش شروع‌نشده (پرستار)',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی روز خدمت گذشت و «شروع خدمت» زده نشد و سفارش به بررسی پشتیبانی رفت.',
				'vars'     => array( 'code', 'ref' ),
			),
			self::EVT_REPORT_PENDING_NURSE    => array(
				'title'    => 'یادآوری ثبت گزارش (پرستار)',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'سه ساعت پس از «پایان خدمت» اگر چک‌لیست/دارو/گزارش هنوز ثبت نهایی نشده باشد (یک بار). تا ثبت نهایی، فاکتور و سهم صادر نمی‌شود.',
				'vars'     => array( 'code', 'ref' ),
			),
			self::EVT_NURSE_SHARE_PAID        => array(
				'title'    => 'واریز سهم پرستار',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی سهم پرستار از یک فاکتور پرداخت‌شده به کیف پولش واریز شد.',
				'vars'     => array( 'code', 'amount' ),
			),
			self::EVT_NURSE_SUSPENDED         => array(
				'title'    => 'تعلیق حساب پرستار',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی ادمین حساب پرستار را تعلیق می‌کند.',
				'vars'     => array( 'name' ),
			),
			self::EVT_NURSE_REINSTATED        => array(
				'title'    => 'فعال‌شدن دوباره‌ی حساب پرستار',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی ادمین تعلیق پرستار را برمی‌دارد.',
				'vars'     => array( 'name' ),
			),
			self::EVT_VISIT_REMINDER          => array(
				'title'    => 'یادآوری نوبت فردا (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'ساعت ۱۸ روز قبل از خدمت، برای سفارش‌هایی که پرستارشان تعیین شده است؛ نام و شماره‌ی پرستار هم در متن است.',
				'vars'     => array( 'code', 'date', 'shift', 'nurse_name', 'nurse_phone', 'ref' ),
			),
			self::EVT_ORDER_REVIEW            => array(
				'title'    => 'سفارش در حال بررسی (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'وقتی زمان سفارش رسید و پرستاری تعیین نشده بود؛ پشتیبانی پیگیری می‌کند.',
				'vars'     => array( 'code', 'ref' ),
			),
			self::EVT_TIME_CHANGED            => array(
				'title'    => 'تغییر زمان سفارش (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'وقتی پشتیبانی تاریخ یا بازه‌ی سفارش را عوض می‌کند.',
				'vars'     => array( 'code', 'date', 'shift', 'ref' ),
			),
			self::EVT_DISPUTE_ADMIN => array(
				'title'    => 'اعتراض بیمار به مبلغ (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'وقتی بیمار به مبلغ فاکتور اعتراض می‌کند. فاکتور تا رسیدگی قفل است.',
				'vars'     => array( 'code', 'amount' ),
			),
			self::EVT_PAY_PROBLEM_ADMIN => array(
				'title'    => 'پرداخت مشکل‌دار (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'پرداخت تکراری، مغایرت مبلغ، یا پولی که گرفته شده و ثبت نشده است.',
				'vars'     => array( 'code' ),
			),
			self::EVT_WALLET_FAIL_ADMIN => array(
				'title'    => 'واریز ناموفق سهم پرستار (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'وقتی سهم پرستار به کیف پولش نرسید و باید دوباره تلاش شود.',
				'vars'     => array( 'code' ),
			),
			self::EVT_ORDER_CANCELLED_ADMIN => array(
				'title'    => 'لغو سفارش توسط بیمار (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'وقتی خود بیمار سفارش را لغو می‌کند.',
				'vars'     => array( 'code', 'patient_name', 'date', 'shift', 'oid' ),
			),
			self::EVT_RECURRING_FAILED_ADMIN => array(
				'title'    => 'ثبت‌نشدن نوبت دوره‌ای (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'وقتی ساخت خودکار یک نوبت دوره‌ای ناموفق شد (برای هر نوبت یک بار).',
				'vars'     => array( 'patient_name', 'date' ),
			),
			self::EVT_ORDER_EDITED_NURSE => array(
				'title'    => 'تغییر اطلاعات سفارش (پرستار)',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی بیمار یا پشتیبانی اطلاعات سفارشِ تخصیص‌یافته را عوض می‌کند (غیر از زمان).',
				'vars'     => array( 'code', 'ref' ),
			),
			self::EVT_DISPUTE_CLOSED => array(
				'title'    => 'نتیجه‌ی اعتراض به مبلغ (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'پس از رسیدگی ادمین. %token% بخش آخر لینک پرداخت است و تنها متغیر لینک است.',
				'vars'     => array( 'code', 'amount', 'token' ),
			),
			self::EVT_PAY_TO_WALLET => array(
				'title'    => 'برگشت مبلغ به کیف پول (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'وقتی پول پرداخت‌شده روی فاکتور ثبت نشد و به کیف پول بیمار برگشت.',
				'vars'     => array( 'amount', 'code', 'ref' ),
			),
			self::EVT_ORDER_CREATED_ADMIN => array(
				'title'    => 'ثبت سفارش — حالت دستی (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'وقتی حالت تخصیص دستی است (یا خدمت نیاز به هماهنگی پشتیبانی دارد) و سفارش بدون پرستار ثبت می‌شود. استان، شهر و نشانی در متن هستند.',
				'vars'     => array( 'code', 'patient_name', 'phone', 'service', 'date', 'shift', 'province', 'city', 'area', 'address', 'nurse_gender', 'source', 'oid' ),
			),
			self::EVT_URGENT_CREATED => array(
				'title'    => 'ثبت سفارش فوری (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'به جای «ثبت سفارش» وقتی بیمار سفارش فوری می‌دهد؛ هنوز قول رسیدن نمی‌دهد.',
				'vars'     => array( 'code', 'arrive_by', 'ref' ),
			),
			self::EVT_URGENT_CREATED_ADMIN => array(
				'title'    => 'سفارش فوری بدون پرستار (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'به جای «سفارش جدید» و «سفارش بدون پرستار» برای سفارش فوری؛ تخصیص آن همیشه دستی است.',
				'vars'     => array( 'code', 'arrive_by', 'patient_name', 'phone', 'service', 'area', 'address', 'nurse_gender', 'oid' ),
			),
			self::EVT_URGENT_ASSIGNED => array(
				'title'    => 'تعیین پرستار سفارش فوری (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'به جای «تخصیص پرستار (بیمار)» برای سفارش فوری؛ با ساعت رسیدن.',
				'vars'     => array( 'code', 'arrive_by', 'nurse_name', 'nurse_gender', 'license', 'nurse_phone', 'service', 'ref' ),
			),
			self::EVT_URGENT_ASSIGNED_NURSE => array(
				'title'    => 'تخصیص سفارش فوری (پرستار)',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'به جای «تخصیص سفارش (پرستار)» برای سفارش فوری؛ پرستار باید تا این ساعت برسد.',
				'vars'     => array( 'code', 'arrive_by', 'patient_name', 'phone', 'service', 'area', 'address', 'loc', 'ref' ),
			),
			self::EVT_URGENT_WAITING_ADMIN => array(
				'title'    => 'یادآوری سفارش فوری بی‌پرستار (ادمین)',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'یک بار، اگر ' . self::URGENT_REMIND_MIN . ' دقیقه بعد از ثبت هنوز پرستاری تعیین نشده باشد.',
				'vars'     => array( 'code', 'arrive_by', 'patient_name', 'minutes', 'oid' ),
			),
			self::EVT_SURVEY_PATIENT => array(
				'title'    => 'نظرسنجی پس از تکمیل (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'وقتی سفارش تکمیل و فاکتور آن صادر شد.',
				'vars'     => array( 'code' ),
			),
			self::EVT_SURVEY_NURSE => array(
				'title'    => 'ثبت نظر پس از تکمیل (پرستار)',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی سفارش تکمیل شد؛ پرستار در همان صفحه‌ی سفارش نظر می‌دهد.',
				'vars'     => array( 'code', 'ref' ),
			),
			self::EVT_LOYALTY_REWARD          => array(
				'title'    => 'تکمیل کارت وفاداری (بیمار)',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'وقتی کارت مهر پر شد و تخفیف برای فاکتور بعدی فعال شد.',
				'vars'     => array( 'discount' ),
			),
		);
	}

	/**
	 * Default free-text bodies for the SMS settings page (and fallback when pattern is empty).
	 * Panel links are absolute for the current site; invoice/remind keep {url} for the dynamic pay link.
	 *
	 * @return array<string,string>
	 */
	public static function default_templates(): array {
		$nurse_dash    = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=dashboard' );
		$nurse_orders  = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'orders' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=orders' );
		$patient_orders = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'orders' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=orders' );
		$patient_surveys = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'surveys' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=surveys' );
		$patient_inv   = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'invoices' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=invoices' );
		$admin_monitor = admin_url( 'admin.php?page=mns-monitor' );
		$admin_nurses  = admin_url( 'admin.php?page=mns-nurses&tab=review' );
		$admin_assign  = admin_url( 'admin.php?page=mns-assign' );
		$admin_finance = admin_url( 'admin.php?page=mns-finance&tab=attention' );
		$admin_people  = admin_url( 'admin.php?page=mns-patients' );
		$nurse_finance = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'finance' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=finance' );
		$patient_loyalty = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'loyalty' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=loyalty' );
		$site          = home_url( '/' );
		$pay           = home_url( '/pay/' ); // the only part that differs per invoice is its token.
		// Links to one record: the address is fixed text, only the last part is a variable.
		$with          = static function ( string $url, string $query ): string {
			return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $query;
		};
		$patient_order = $with( class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'order-view' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=order-view' ), 'mns_order={ref}' );
		$patient_bill  = $with( class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'invoice-view' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=invoice-view' ), 'mns_invoice={ref}' );
		$nurse_order   = $with( class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'order-view' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=order-view' ), 'mns_order={ref}' );
		$admin_order   = admin_url( 'admin.php?page=mns-monitor&action=view&id={oid}' );
		$admin_nurse   = admin_url( 'admin.php?page=mns-nurses&tab=review&mns_nurse={nid}' );
		$route         = 'https://www.google.com/maps/search/?api=1&query={loc}';

		$texts = array(
			self::EVT_URGENT_ADMIN         => "هشدار فوری سفارش پرستاری\nکد سفارش: {code}\nلطفاً بررسی کنید:\n" . $admin_order,
			self::EVT_NURSE_APPLY_ADMIN    => "درخواست عضویت پرستاری در صف بررسی است.\nنام: {name}\nبررسی و تأیید:\n" . $admin_nurse,
			self::EVT_ORDER_ASSIGNED_ADMIN => "پرستار برای سفارش تخصیص داده شد.\nکد سفارش: {code}\n\nاطلاعات بیمار\nنام: {patient_name}\nتماس: {phone}\nخدمت: {service}\nتاریخ: {date}\nبازه: {shift}\nاستان: {province}\nشهر: {city}\nمنطقه: {area}\nنشانی: {address}\n\nاطلاعات پرستار\nنام: {nurse_name}\nتماس: {nurse_phone}\nجنسیت: {nurse_gender}\nکد نظام پرستاری: {license}\n\nمشاهده:\n" . $admin_order,
			self::EVT_ORDER_AUTO_ASSIGNED_ADMIN => "سفارش جدید با کد {code} ثبت شد و پرستار {nurse_name} برای سفارش به طور خودکار تخصیص داده شد.\n\nاطلاعات بیمار\nنام: {patient_name}\nتماس: {phone}\nخدمت: {service}\nتاریخ: {date}\nبازه: {shift}\nاستان: {province}\nشهر: {city}\nمنطقه: {area}\nنشانی: {address}\n\nاطلاعات پرستار\nنام: {nurse_name}\nتماس: {nurse_phone}\nجنسیت: {nurse_gender}\nکد نظام پرستاری: {license}\n\nمشاهده:\n" . $admin_order,
			self::EVT_NURSE_APPLY          => "درخواست شما برای عضویت در پنل پرستاری مدیار در صف بررسی قرار گرفت. نتیجه با پیامک اطلاع داده می‌شود.\nنام: {name}\n" . $site,
			self::EVT_NURSE_APPROVED       => "درخواست عضویت پرستاری شما تأیید شد و می‌توانید وارد پنل پرستار شوید.\nنام: {name}\n" . $nurse_dash,
			self::EVT_NURSE_ADDED          => "حساب پرستاری شما در مدیار فعال شد. با همین شماره وارد سایت شوید.\nنام: {name}\n" . $nurse_dash,
			self::EVT_NURSE_REJECTED       => "متأسفانه درخواست عضویت پرستاری شما رد شد. برای اطلاعات بیشتر با پشتیبانی مدیار تماس بگیرید.\nنام: {name}\n" . $site,
			self::EVT_ORDER_ASSIGNED_NURSE => "پرستار گرامی، سفارش تازه‌ای به شما تخصیص داده شد.\nکد سفارش: {code}\nبیمار: {patient_name}\nتماس: {phone}\nخدمت: {service}\nتاریخ: {date}\nبازه: {shift}\nمنطقه: {area}\nنشانی: {address}\nمسیریابی:\n" . $route . "\nجزئیات سفارش:\n" . $nurse_order,
			self::EVT_ORDER_UNASSIGNED     => "پرستار گرامی، تخصیص شما برای این سفارش لغو شد.\nکد سفارش: {code}\n" . $nurse_orders,
			self::EVT_ORDER_CREATED        => "سلام، سفارش پرستاری شما ثبت شد.\nکد سفارش: {code}\n" . $patient_order,
			self::EVT_ORDER_ASSIGNED       => "پرستار سفارش شما تعیین شد.\nکد سفارش: {code}\nنام پرستار: {nurse_name}\nجنسیت: {nurse_gender}\nکد نظام پرستاری: {license}\nتماس پرستار: {nurse_phone}\nخدمت: {service}\nتاریخ: {date}\nبازه: {shift}\nجزئیات:\n" . $patient_order,
			self::EVT_SERVICE_ENDED        => "خدمت پرستاری شما پایان یافت.\nکد سفارش: {code}\n" . $patient_order,
			self::EVT_INVOICE_ISSUED       => "فاکتور سفارش پرستاری شما صادر شد.\nکد سفارش: {code}\nمبلغ: {amount} تومان\nپرداخت:\n" . $pay . '{token}',
			self::EVT_INVOICE_REMIND       => "یادآوری: فاکتور سفارش پرستاری شما هنوز پرداخت نشده است.\nکد سفارش: {code}\nمبلغ: {amount} تومان\nپرداخت:\n" . $pay . '{token}',
			self::EVT_PAYMENT_OK           => "پرداخت فاکتور شما با موفقیت انجام شد.\nشماره‌ی فاکتور: {code}\nمبلغ: {amount} تومان\n" . $patient_bill,
			self::EVT_ORDER_CANCELLED      => "سفارش پرستاری شما لغو شد.\nکد سفارش: {code}\n" . $patient_order,
			self::EVT_ADMIN_DIGEST         => "گزارش شبانه‌ی پرستاری مدیار:\nبدون پرستار نزدیک شروع: {no_nurse}\nخدمت شروع‌نشده: {not_started}\nدرخواست عضویت بیش از ۲۴ ساعت: {applications}\nفاکتور نیازمند پیگیری: {unpaid}\nپیامک ناموفق: {sms_fail}\nواریز ناموفق کیف پول: {wallet_fail}\n" . admin_url( 'admin.php?page=mns-dashboard' ),
			self::EVT_ORDER_WAITING_ADMIN  => "سفارش بدون پرستار ثبت شد.\nکد سفارش: {code}\nبیمار: {patient_name}\nتاریخ: {date}\nبازه: {shift}\nتخصیص:\n" . $admin_order,
			self::EVT_NURSE_RELEASE_ADMIN  => "پرستار از سفارش انصراف داد.\nکد سفارش: {code}\nپرستار: {name}\nدلیل: {reason}\nوضعیت جایگزین: {replacement}\nتاریخ: {date}\nبازه: {shift}\n" . $admin_order,
			self::EVT_VISIT_REMINDER_NURSE => "پرستار گرامی، فردا سفارش دارید.\nتاریخ: {date}\nتعداد سفارش: {count}\nجزئیات و نشانی‌ها:\n" . $nurse_orders,
			self::EVT_TIME_CHANGED_NURSE   => "پرستار گرامی، زمان سفارش تغییر کرد.\nکد سفارش: {code}\nبیمار: {patient_name}\nتاریخ: {date}\nبازه: {shift}\n" . $nurse_order,
			self::EVT_ORDER_MISSED_NURSE   => "پرستار گرامی، سفارش در روز خدمت شروع نشد و برای بررسی به پشتیبانی رفت. لطفاً با پشتیبانی مدیار تماس بگیرید.\nکد سفارش: {code}\n" . $nurse_order,
			self::EVT_REPORT_PENDING_NURSE => "پرستار گرامی، فرم‌های سفارش هنوز ثبت نهایی نشده است. تا ثبت نهایی، فاکتور صادر و سهم شما واریز نمی‌شود.\nکد سفارش: {code}\n" . $nurse_order,
			self::EVT_NURSE_SHARE_PAID     => "پرستار گرامی، سهم شما به کیف پولتان واریز شد.\nکد سفارش: {code}\nمبلغ: {amount} تومان\n" . $nurse_finance,
			self::EVT_NURSE_SUSPENDED      => "حساب پرستاری شما موقتاً تعلیق شد و سفارش جدید نمی‌گیرید. برای اطلاعات بیشتر با پشتیبانی تماس بگیرید.\nنام: {name}\n" . $site,
			self::EVT_NURSE_REINSTATED     => "حساب پرستاری شما دوباره فعال شد و می‌توانید سفارش بگیرید.\nنام: {name}\n" . $nurse_dash,
			self::EVT_VISIT_REMINDER       => "یادآوری: خدمت پرستاری شما فردا انجام می‌شود.\nکد سفارش: {code}\nتاریخ: {date}\nبازه: {shift}\nنام پرستار: {nurse_name}\nتماس پرستار: {nurse_phone}\n" . $patient_order,
			self::EVT_ORDER_REVIEW         => "سفارش شما هنوز پرستار ندارد و پشتیبانی آن را بررسی می‌کند. به‌زودی با شما تماس می‌گیریم.\nکد سفارش: {code}\n" . $patient_order,
			self::EVT_TIME_CHANGED         => "زمان سفارش پرستاری شما تغییر کرد.\nکد سفارش: {code}\nتاریخ: {date}\nبازه: {shift}\n" . $patient_order,
			self::EVT_DISPUTE_ADMIN          => "بیمار به مبلغ فاکتور اعتراض کرد و فاکتور تا رسیدگی قفل است.\nکد سفارش: {code}\nمبلغ: {amount} تومان\n" . $admin_finance,
			self::EVT_PAY_PROBLEM_ADMIN      => "پرداختی نیاز به بررسی دستی دارد.\nشماره‌ی فاکتور: {code}\n" . $admin_finance,
			self::EVT_WALLET_FAIL_ADMIN      => "واریز سهم پرستار به کیف پول ناموفق بود.\nشماره‌ی فاکتور: {code}\n" . $admin_finance,
			self::EVT_ORDER_CANCELLED_ADMIN  => "بیمار سفارش را لغو کرد.\nکد سفارش: {code}\nبیمار: {patient_name}\nتاریخ: {date}\nبازه: {shift}\n" . $admin_order,
			self::EVT_RECURRING_FAILED_ADMIN => "ساخت نوبت دوره‌ای ناموفق بود؛ لطفاً پیگیری کنید.\nبیمار: {patient_name}\nتاریخ: {date}\n" . $admin_people,
			self::EVT_ORDER_EDITED_NURSE     => "پرستار گرامی، اطلاعات سفارش تغییر کرد. پیش از مراجعه دوباره بخوانید.\nکد سفارش: {code}\n" . $nurse_order,
			self::EVT_DISPUTE_CLOSED         => "اعتراض شما به مبلغ فاکتور بررسی شد.\nکد سفارش: {code}\nمبلغ قابل پرداخت: {amount} تومان\nپرداخت:\n" . $pay . '{token}',
			self::EVT_PAY_TO_WALLET          => "پرداخت شما روی فاکتور ثبت نشد و مبلغ آن به کیف پولتان برگشت.\nشماره‌ی فاکتور: {code}\nمبلغ: {amount} تومان\n" . $patient_bill,
			self::EVT_ORDER_CREATED_ADMIN    => "سفارش جدید ثبت شد.\nکد سفارش: {code}\nثبت از: {source}\n\nاطلاعات بیمار\nنام: {patient_name}\nتماس: {phone}\nخدمت: {service}\nتاریخ: {date}\nبازه: {shift}\nاستان: {province}\nشهر: {city}\nمنطقه: {area}\nنشانی: {address}\nجنسیت پرستار درخواستی: {nurse_gender}\n\nمشاهده:\n" . $admin_order,
			self::EVT_SURVEY_PATIENT         => "سفارش پرستاری شما تکمیل شد. لطفاً به خدمت پرستار امتیاز دهید.\nکد سفارش: {code}\n" . $patient_surveys,
			self::EVT_SURVEY_NURSE           => "پرستار گرامی، سفارش تکمیل شد. لطفاً نظر خود را درباره‌ی این مراجعه ثبت کنید.\nکد سفارش: {code}\n" . $nurse_order,
			self::EVT_LOYALTY_REWARD       => "کارت وفاداری شما کامل شد و تخفیف روی فاکتور بعدی خودکار اعمال می‌شود.\nتخفیف: {discount}\n" . $patient_loyalty,
			self::EVT_URGENT_CREATED        => "سفارش فوری شما ثبت شد.\nکد سفارش: {code}\nدرخواست رسیدن پرستار: تا ساعت {arrive_by}\nهمکاران ما همین حالا پرستار را تعیین می‌کنند و نام و شماره‌ی او را برایتان پیامک می‌کنیم.\n" . $patient_order,
			self::EVT_URGENT_CREATED_ADMIN  => "سفارش فوری بدون پرستار!\nکد سفارش: {code}\nرسیدن تا ساعت: {arrive_by}\nبیمار: {patient_name}\nتماس: {phone}\nخدمت: {service}\nمنطقه: {area}\nنشانی: {address}\nجنسیت پرستار: {nurse_gender}\nتخصیص:\n" . $admin_order,
			self::EVT_URGENT_ASSIGNED       => "پرستار سفارش فوری شما تعیین شد و تا ساعت {arrive_by} می‌رسد.\nکد سفارش: {code}\nنام پرستار: {nurse_name}\nجنسیت: {nurse_gender}\nکد نظام پرستاری: {license}\nتماس پرستار: {nurse_phone}\nخدمت: {service}\nجزئیات:\n" . $patient_order,
			self::EVT_URGENT_ASSIGNED_NURSE => "پرستار گرامی، سفارش فوری به شما تخصیص داده شد.\nتا ساعت {arrive_by} برسید.\nکد سفارش: {code}\nبیمار: {patient_name}\nتماس: {phone}\nخدمت: {service}\nمنطقه: {area}\nنشانی: {address}\nمسیریابی:\n" . $route . "\nجزئیات سفارش:\n" . $nurse_order,
			self::EVT_URGENT_WAITING_ADMIN  => "سفارش فوری هنوز پرستار ندارد.\nکد سفارش: {code}\nرسیدن تا ساعت: {arrive_by}\nبیمار: {patient_name}\nثبت: {minutes} دقیقه پیش\nتخصیص:\n" . $admin_order,
		);

		foreach ( self::events_catalog() as $event => $meta ) {
			if ( 'admin' === $meta['group'] && isset( $texts[ $event ] ) ) {
				$texts[ $event ] = self::with_admin_head( $texts[ $event ] );
			}
		}
		return $texts;
	}

	/** The texts before every variable got its own label (used once, by upgrade_templates_v3). */
	private static function linked_templates(): array {
		$nurse_dash    = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=dashboard' );
		$nurse_orders  = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'orders' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=orders' );
		$patient_orders = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'orders' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=orders' );
		$patient_surveys = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'surveys' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=surveys' );
		$patient_inv   = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'invoices' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=invoices' );
		$admin_monitor = admin_url( 'admin.php?page=mns-monitor' );
		$admin_nurses  = admin_url( 'admin.php?page=mns-nurses&tab=review' );
		$admin_assign  = admin_url( 'admin.php?page=mns-assign' );
		$admin_finance = admin_url( 'admin.php?page=mns-finance&tab=attention' );
		$admin_people  = admin_url( 'admin.php?page=mns-patients' );
		$nurse_finance = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'finance' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=finance' );
		$patient_loyalty = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'loyalty' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=loyalty' );
		$site          = home_url( '/' );
		$pay           = home_url( '/pay/' ); // the only part that differs per invoice is its token.
		// Links to one record: the address is fixed text, only the last part is a variable.
		$with          = static function ( string $url, string $query ): string {
			return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $query;
		};
		$patient_order = $with( class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'order-view' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=order-view' ), 'mns_order={ref}' );
		$patient_bill  = $with( class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'invoice-view' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=invoice-view' ), 'mns_invoice={ref}' );
		$nurse_order   = $with( class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'order-view' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=order-view' ), 'mns_order={ref}' );
		$admin_order   = admin_url( 'admin.php?page=mns-monitor&action=view&id={oid}' );
		$admin_nurse   = admin_url( 'admin.php?page=mns-nurses&tab=review&mns_nurse={nid}' );
		$route         = 'https://www.google.com/maps/search/?api=1&query={loc}';

		$texts = array(
			self::EVT_URGENT_ADMIN         => "هشدار فوری سفارش پرستاری.\nکد: {code}\nلطفاً بررسی کنید:\n" . $admin_order,
			self::EVT_NURSE_APPLY_ADMIN    => "درخواست عضویت پرستاری در صف بررسی است.\nنام: {name}\nبررسی و تأیید:\n" . $admin_nurse,
			self::EVT_ORDER_ASSIGNED_ADMIN => "پرستار برای سفارش {code} تخصیص داده شد.\nبیمار: {patient_name}\nتاریخ: {date}\nشیفت: {shift}\n" . $admin_order,
			self::EVT_NURSE_APPLY          => "{name} عزیز، درخواست شما برای عضویت در پنل پرستاری مدیار در صف بررسی قرار گرفت. نتیجه از طریق پیامک اطلاع‌رسانی می‌شود.\n" . $site,
			self::EVT_NURSE_APPROVED       => "{name} عزیز، درخواست عضویت پرستاری شما تأیید شد. هم‌اکنون می‌توانید وارد پنل پرستار شوید.\n" . $nurse_dash,
			self::EVT_NURSE_ADDED          => "{name} عزیز، حساب پرستاری شما در مدیار فعال شد. با همین شماره وارد سایت شوید و پنل پرستار را ببینید.\n" . $nurse_dash,
			self::EVT_NURSE_REJECTED       => "{name} عزیز، متأسفانه درخواست عضویت پرستاری شما رد شد.\nبرای اطلاعات بیشتر با پشتیبانی مدیار تماس بگیرید.\n" . $site,
			self::EVT_ORDER_ASSIGNED_NURSE => "پرستار گرامی، سفارش {code} به شما تخصیص داده شد.\nبیمار: {patient_name}\nتماس: {phone}\nخدمت: {service}\nزمان: {date} - {shift}\nمنطقه: {area}\nنشانی: {address}\nمسیریابی:\n" . $route . "\nجزئیات سفارش:\n" . $nurse_order,
			self::EVT_ORDER_UNASSIGNED     => "پرستار گرامی، تخصیص شما برای سفارش {code} لغو شد.\n" . $nurse_orders,
			self::EVT_ORDER_CREATED        => "سلام، سفارش پرستاری شما با کد {code} ثبت شد.\n" . $patient_order,
			self::EVT_ORDER_ASSIGNED       => "سفارش پرستاری {code}: پرستار شما تعیین شد.\nنام: {nurse_name} ({nurse_gender})\nکد نظام پرستاری: {license}\nتماس پرستار: {nurse_phone}\nخدمت: {service}\nزمان: {date} - {shift}\nجزئیات:\n" . $patient_order,
			self::EVT_SERVICE_ENDED        => "خدمت سفارش پرستاری {code} پایان یافت.\n" . $patient_order,
			self::EVT_INVOICE_ISSUED       => "فاکتور سفارش پرستاری {code} به مبلغ {amount} تومان صادر شد.\nپرداخت:\n" . $pay . '{token}',
			self::EVT_INVOICE_REMIND       => "یادآوری: فاکتور سفارش پرستاری {code} به مبلغ {amount} تومان هنوز پرداخت نشده است.\nپرداخت:\n" . $pay . '{token}',
			self::EVT_PAYMENT_OK           => "پرداخت فاکتور سفارش پرستاری {code} به مبلغ {amount} تومان با موفقیت انجام شد.\n" . $patient_bill,
			self::EVT_ORDER_CANCELLED      => "سفارش پرستاری {code} لغو شد.\n" . $patient_order,
			self::EVT_ADMIN_DIGEST         => "گزارش شبانه‌ی پرستاری مدیار:\nبدون پرستار نزدیک شروع: {no_nurse}\nخدمت شروع‌نشده: {not_started}\nدرخواست عضویت بیش از ۲۴ ساعت: {applications}\nفاکتور نیازمند پیگیری: {unpaid}\nپیامک ناموفق: {sms_fail}\nواریز ناموفق کیف پول: {wallet_fail}\n" . admin_url( 'admin.php?page=mns-dashboard' ),
			self::EVT_ORDER_WAITING_ADMIN  => "سفارش {code} بدون پرستار ثبت شد.\nبیمار: {patient_name}\nتاریخ: {date}\nشیفت: {shift}\nتخصیص:\n" . $admin_order,
			self::EVT_NURSE_RELEASE_ADMIN  => "انصراف پرستار از سفارش {code}\nپرستار: {name}\nدلیل: {reason}\n{replacement}\nزمان خدمت: {date} - {shift}\n" . $admin_order,
			self::EVT_VISIT_REMINDER_NURSE => "پرستار گرامی، فردا {date} {count} سفارش دارید. جزئیات و نشانی‌ها:\n" . $nurse_orders,
			self::EVT_TIME_CHANGED_NURSE   => "پرستار گرامی، زمان سفارش {code} ({patient_name}) تغییر کرد.\nزمان جدید: {date} - {shift}\n" . $nurse_order,
			self::EVT_ORDER_MISSED_NURSE   => "پرستار گرامی، سفارش {code} در روز خدمت شروع نشد و برای بررسی به پشتیبانی رفت. لطفاً با پشتیبانی مدیار تماس بگیرید.\n" . $nurse_order,
			self::EVT_REPORT_PENDING_NURSE => "پرستار گرامی، فرم‌های سفارش {code} هنوز ثبت نهایی نشده است. تا ثبت نهایی، فاکتور صادر و سهم شما واریز نمی‌شود.\n" . $nurse_order,
			self::EVT_NURSE_SHARE_PAID     => "پرستار گرامی، سهم شما از سفارش {code} به مبلغ {amount} تومان به کیف پولتان واریز شد.\n" . $nurse_finance,
			self::EVT_NURSE_SUSPENDED      => "{name} عزیز، حساب پرستاری شما در مدیار موقتاً تعلیق شد و سفارش جدید نمی‌گیرید. برای اطلاعات بیشتر با پشتیبانی تماس بگیرید.\n" . $site,
			self::EVT_NURSE_REINSTATED     => "{name} عزیز، حساب پرستاری شما دوباره فعال شد و می‌توانید سفارش بگیرید.\n" . $nurse_dash,
			self::EVT_VISIT_REMINDER       => "یادآوری: خدمت پرستاری سفارش {code} فردا {date}، بازه‌ی {shift} انجام می‌شود.\n" . $patient_order,
			self::EVT_ORDER_REVIEW         => "سفارش پرستاری {code} هنوز پرستار ندارد و در حال بررسی توسط پشتیبانی است. به‌زودی با شما تماس می‌گیریم.\n" . $patient_order,
			self::EVT_TIME_CHANGED         => "زمان سفارش پرستاری {code} تغییر کرد.\nزمان جدید: {date} - {shift}\n" . $patient_order,
			self::EVT_DISPUTE_ADMIN          => "بیمار به مبلغ فاکتور سفارش {code} ({amount} تومان) اعتراض کرد. فاکتور تا رسیدگی قفل است.\n" . $admin_finance,
			self::EVT_PAY_PROBLEM_ADMIN      => "پرداخت فاکتور {code} نیاز به بررسی دستی دارد.\n" . $admin_finance,
			self::EVT_WALLET_FAIL_ADMIN      => "واریز سهم پرستار برای فاکتور {code} به کیف پول ناموفق بود.\n" . $admin_finance,
			self::EVT_ORDER_CANCELLED_ADMIN  => "سفارش {code} توسط بیمار لغو شد.\nبیمار: {patient_name}\nتاریخ: {date}\nشیفت: {shift}\n" . $admin_order,
			self::EVT_RECURRING_FAILED_ADMIN => "نوبت دوره‌ای {patient_name} برای {date} ثبت نشد. لطفاً پیگیری کنید.\n" . $admin_people,
			self::EVT_ORDER_EDITED_NURSE     => "پرستار گرامی، اطلاعات سفارش {code} تغییر کرد. پیش از مراجعه دوباره بخوانید.\n" . $nurse_order,
			self::EVT_DISPUTE_CLOSED         => "اعتراض شما درباره‌ی فاکتور سفارش {code} بررسی شد. مبلغ قابل پرداخت: {amount} تومان.\nپرداخت:\n" . $pay . '{token}',
			self::EVT_PAY_TO_WALLET          => "مبلغ {amount} تومان پرداختی شما برای فاکتور {code} روی فاکتور ثبت نشد و به کیف پولتان برگشت.\n" . $patient_bill,
			self::EVT_ORDER_CREATED_ADMIN    => "سفارش جدید {code}\nبیمار: {patient_name}\nتماس: {phone}\nخدمت: {service}\nزمان: {date} - {shift}\nمنطقه: {area}\nنشانی: {address}\nجنسیت پرستار: {nurse_gender}\nثبت از: {source}\n" . $admin_order,
			self::EVT_SURVEY_PATIENT         => "سفارش پرستاری {code} تکمیل شد. لطفاً به خدمت پرستار امتیاز دهید:\n" . $patient_surveys,
			self::EVT_SURVEY_NURSE           => "پرستار گرامی، سفارش {code} تکمیل شد. لطفاً نظر خود را درباره‌ی این مراجعه ثبت کنید:\n" . $nurse_order,
			self::EVT_LOYALTY_REWARD       => "کارت وفاداری شما در مدیار کامل شد؛ {discount} روی فاکتور بعدی شما خودکار اعمال می‌شود.\n" . $patient_loyalty,
		);

		foreach ( self::events_catalog() as $event => $meta ) {
			if ( 'admin' === $meta['group'] && isset( $texts[ $event ] ) ) {
				$texts[ $event ] = self::ADMIN_GREETING . "\n" . $texts[ $event ];
			}
		}
		return $texts;
	}

	/** The texts before the per-record links (used once, by upgrade_templates_v3). */
	private static function previous_templates(): array {
		$nurse_dash    = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=dashboard' );
		$nurse_orders  = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'orders' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=orders' );
		$patient_orders = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'orders' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=orders' );
		$patient_surveys = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'surveys' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=surveys' );
		$patient_inv   = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'invoices' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=invoices' );
		$admin_monitor = admin_url( 'admin.php?page=mns-monitor' );
		$admin_nurses  = admin_url( 'admin.php?page=mns-nurses&tab=review' );
		$admin_assign  = admin_url( 'admin.php?page=mns-assign' );
		$admin_finance = admin_url( 'admin.php?page=mns-finance&tab=attention' );
		$admin_people  = admin_url( 'admin.php?page=mns-patients' );
		$nurse_finance = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'finance' ) : home_url( '/nursing-nurse-panel/?mns_panel=nurse&mns_page=finance' );
		$patient_loyalty = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'loyalty' ) : home_url( '/nursing-patient-panel/?mns_panel=patient&mns_page=loyalty' );
		$site          = home_url( '/' );
		$pay           = home_url( '/pay/' ); // the only part that differs per invoice is its token.

		return array(
			self::EVT_URGENT_ADMIN         => "هشدار فوری سفارش پرستاری.\nکد: {code}\nلطفاً در پیشخوان بررسی کنید.\n" . $admin_monitor,
			self::EVT_NURSE_APPLY_ADMIN    => "درخواست عضویت پرستاری در صف بررسی است.\nنام: {name}\nلطفاً در پیشخوان تأیید یا رد کنید.\n" . $admin_nurses,
			self::EVT_ORDER_ASSIGNED_ADMIN => "پرستار برای سفارش {code} تخصیص داده شد.\nبیمار: {patient_name}\nتاریخ: {date}\nشیفت: {shift}\n" . $admin_monitor,
			self::EVT_NURSE_APPLY          => "{name} عزیز، درخواست شما برای عضویت در پنل پرستاری مدیار در صف بررسی قرار گرفت. نتیجه از طریق پیامک اطلاع‌رسانی می‌شود.\n" . $site,
			self::EVT_NURSE_APPROVED       => "{name} عزیز، درخواست عضویت پرستاری شما تأیید شد. هم‌اکنون می‌توانید وارد پنل پرستار شوید.\n" . $nurse_dash,
			self::EVT_NURSE_ADDED          => "{name} عزیز، حساب پرستاری شما در مدیار فعال شد. با همین شماره وارد سایت شوید و پنل پرستار را ببینید.\n" . $nurse_dash,
			self::EVT_NURSE_REJECTED       => "{name} عزیز، متأسفانه درخواست عضویت پرستاری شما رد شد.\nبرای اطلاعات بیشتر با پشتیبانی مدیار تماس بگیرید.\n" . $site,
			self::EVT_ORDER_ASSIGNED_NURSE => "پرستار گرامی، سفارش {code} به شما تخصیص داده شد.\nبیمار: {patient_name}\nتاریخ: {date}\nشیفت: {shift}\n" . $nurse_orders,
			self::EVT_ORDER_UNASSIGNED     => "پرستار گرامی، تخصیص شما برای سفارش {code} لغو شد.\n" . $nurse_orders,
			self::EVT_ORDER_CREATED        => "سلام، سفارش پرستاری شما با کد {code} ثبت شد.\n" . $patient_orders,
			self::EVT_ORDER_ASSIGNED       => "برای سفارش پرستاری {code} پرستار تعیین شد.\n" . $patient_orders,
			self::EVT_SERVICE_ENDED        => "خدمت سفارش پرستاری {code} پایان یافت. لطفاً نظر خود را ثبت کنید.\n" . $patient_surveys,
			self::EVT_INVOICE_ISSUED       => "فاکتور سفارش پرستاری {code} به مبلغ {amount} تومان صادر شد.\nپرداخت:\n" . $pay . '{token}',
			self::EVT_INVOICE_REMIND       => "یادآوری: فاکتور سفارش پرستاری {code} به مبلغ {amount} تومان هنوز پرداخت نشده است.\nپرداخت:\n" . $pay . '{token}',
			self::EVT_PAYMENT_OK           => "پرداخت فاکتور سفارش پرستاری {code} به مبلغ {amount} تومان با موفقیت انجام شد.\n" . $patient_inv,
			self::EVT_ORDER_CANCELLED      => "سفارش پرستاری {code} لغو شد.\n" . $patient_orders,
			self::EVT_ADMIN_DIGEST         => "هشدارهای امروز پرستاری مدیار:\n{summary}\n" . admin_url( 'admin.php?page=mns-dashboard' ),
			self::EVT_ORDER_WAITING_ADMIN  => "سفارش {code} بدون پرستار ثبت شد.\nبیمار: {patient_name}\nتاریخ: {date}\nشیفت: {shift}\nتخصیص:\n" . $admin_assign,
			self::EVT_NURSE_RELEASE_ADMIN  => "انصراف پرستار از سفارش {code}\nپرستار: {name}\nدلیل: {reason}\n{replacement}\nزمان خدمت: {date} - {shift}\n" . $admin_monitor,
			self::EVT_VISIT_REMINDER_NURSE => "پرستار گرامی، فردا {date} {count} سفارش دارید. جزئیات و نشانی‌ها:\n" . $nurse_orders,
			self::EVT_TIME_CHANGED_NURSE   => "پرستار گرامی، زمان سفارش {code} ({patient_name}) تغییر کرد.\nزمان جدید: {date} - {shift}\n" . $nurse_orders,
			self::EVT_ORDER_MISSED_NURSE   => "پرستار گرامی، سفارش {code} در روز خدمت شروع نشد و برای بررسی به پشتیبانی رفت. لطفاً با پشتیبانی مدیار تماس بگیرید.\n" . $nurse_orders,
			self::EVT_REPORT_PENDING_NURSE => "پرستار گرامی، فرم‌های سفارش {code} هنوز ثبت نهایی نشده است. تا ثبت نهایی، فاکتور صادر و سهم شما واریز نمی‌شود.\n" . $nurse_orders,
			self::EVT_NURSE_SHARE_PAID     => "پرستار گرامی، سهم شما از سفارش {code} به مبلغ {amount} تومان به کیف پولتان واریز شد.\n" . $nurse_finance,
			self::EVT_NURSE_SUSPENDED      => "{name} عزیز، حساب پرستاری شما در مدیار موقتاً تعلیق شد و سفارش جدید نمی‌گیرید. برای اطلاعات بیشتر با پشتیبانی تماس بگیرید.\n" . $site,
			self::EVT_NURSE_REINSTATED     => "{name} عزیز، حساب پرستاری شما دوباره فعال شد و می‌توانید سفارش بگیرید.\n" . $nurse_dash,
			self::EVT_VISIT_REMINDER       => "یادآوری: خدمت پرستاری سفارش {code} فردا {date}، بازه‌ی {shift} انجام می‌شود.\n" . $patient_orders,
			self::EVT_ORDER_REVIEW         => "سفارش پرستاری {code} هنوز پرستار ندارد و در حال بررسی توسط پشتیبانی است. به‌زودی با شما تماس می‌گیریم.\n" . $patient_orders,
			self::EVT_TIME_CHANGED         => "زمان سفارش پرستاری {code} تغییر کرد.\nزمان جدید: {date} - {shift}\n" . $patient_orders,
			self::EVT_DISPUTE_ADMIN          => "بیمار به مبلغ فاکتور سفارش {code} ({amount} تومان) اعتراض کرد. فاکتور تا رسیدگی قفل است.\n" . $admin_finance,
			self::EVT_PAY_PROBLEM_ADMIN      => "پرداخت فاکتور {code} نیاز به بررسی دستی دارد.\n" . $admin_finance,
			self::EVT_WALLET_FAIL_ADMIN      => "واریز سهم پرستار برای فاکتور {code} به کیف پول ناموفق بود.\n" . $admin_finance,
			self::EVT_ORDER_CANCELLED_ADMIN  => "سفارش {code} توسط بیمار لغو شد.\nبیمار: {patient_name}\nتاریخ: {date}\nشیفت: {shift}\n" . $admin_monitor,
			self::EVT_RECURRING_FAILED_ADMIN => "نوبت دوره‌ای {patient_name} برای {date} ثبت نشد. لطفاً پیگیری کنید.\n" . $admin_people,
			self::EVT_ORDER_EDITED_NURSE     => "پرستار گرامی، اطلاعات سفارش {code} تغییر کرد. پیش از مراجعه دوباره بخوانید.\n" . $nurse_orders,
			self::EVT_DISPUTE_CLOSED         => "اعتراض شما درباره‌ی فاکتور سفارش {code} بررسی شد. مبلغ قابل پرداخت: {amount} تومان.\nپرداخت:\n" . $pay . '{token}',
			self::EVT_PAY_TO_WALLET          => "مبلغ {amount} تومان پرداختی شما برای فاکتور {code} روی فاکتور ثبت نشد و به کیف پولتان برگشت.\n" . $patient_inv,
			self::EVT_LOYALTY_REWARD       => "کارت وفاداری شما در مدیار کامل شد؛ {discount} روی فاکتور بعدی شما خودکار اعمال می‌شود.\n" . $patient_loyalty,
		);
	}

	/**
	 * New texts take over from every earlier version, without breaking a Faraz pattern: where a pattern code exists,
	 * the text it was made from stays (a send takes its variables from the text). An edited text keeps its words.
	 * Every admin text without a pattern opens with the current heading.
	 */
	public static function upgrade_templates_v3(): void {
		// Rev 6: re-run after owner still saw previous_templates on the SMS tab (rev 5 had already fired,
		// then a settings save wrote the old form values back into mns_settings).
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( __FILE__, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( '6' === (string) get_option( 'mns_sms_text_rev3', '' ) ) {
			return;
		}
		$catalog = self::events_catalog();
		$now     = self::default_templates();
		$earlier = array( self::previous_templates(), self::linked_templates() );
		$norm    = static function ( string $text ): string {
			return trim( str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		};
		foreach ( $catalog as $event => $meta ) {
			$key     = 'sms_template_' . $event;
			$saved   = MNS_Settings::has_saved( $key ) ? $norm( (string) MNS_Settings::get( $key ) ) : '';
			$pattern = trim( (string) MNS_Settings::get( 'sms_pattern_' . $event ) );
			$admin   = 'admin' === $meta['group'];
			if ( '' === $saved ) {
				// Pattern without a saved body: keep the previous stock text so Faraz vars stay aligned.
				if ( '' !== $pattern && isset( $earlier[1][ $event ] ) ) {
					$old = (string) $earlier[1][ $event ];
					MNS_Settings::set( $key, $admin ? self::ADMIN_GREETING . "\n" . self::without_admin_head( $old ) : $old );
				}
				continue;
			}
			$bare = $norm( self::without_admin_head( $saved ) );
			// Unedited copy of any earlier stock text → current default (even if a Faraz code is set;
			// changed variables mean the owner should recreate that pattern).
			$is_earlier = false;
			foreach ( $earlier as $version ) {
				if ( isset( $version[ $event ] ) && $bare === $norm( self::without_admin_head( (string) $version[ $event ] ) ) ) {
					$is_earlier = true;
					break;
				}
			}
			if ( $is_earlier && isset( $now[ $event ] ) ) {
				MNS_Settings::set( $key, (string) $now[ $event ] );
				continue;
			}
			if ( isset( $now[ $event ] ) && $bare === $norm( self::without_admin_head( (string) $now[ $event ] ) ) ) {
				MNS_Settings::forget( $key );
				continue;
			}
			if ( $admin && isset( $now[ $event ] ) && $saved !== self::with_admin_head( $saved ) ) {
				MNS_Settings::set( $key, self::with_admin_head( $saved ) );
			}
		}
		update_option( 'mns_sms_text_rev3', '6', false );
	}

	/**
	 * Texts of the first version whose link was a variable. A saved copy that was never edited gives way to the
	 * current default (fixed link at the end).
	 */
	public static function upgrade_templates(): void {
		if ( '2' === (string) get_option( 'mns_sms_text_rev', '' ) ) {
			return;
		}
		$old = array(
			self::EVT_NURSE_APPLY => '{name} عزیز، درخواست شما برای عضویت در پنل پرستاری مدیار در صف بررسی قرار گرفت. نتیجه از طریق پیامک اطلاع‌رسانی می‌شود.',
			self::EVT_NURSE_REJECTED => "{name} عزیز، متأسفانه درخواست عضویت پرستاری شما رد شد.\nبرای اطلاعات بیشتر با پشتیبانی مدیار تماس بگیرید.",
			self::EVT_INVOICE_ISSUED => "فاکتور سفارش پرستاری {code} به مبلغ {amount} تومان صادر شد.\nپرداخت:\n{url}",
			self::EVT_INVOICE_REMIND => "یادآوری: فاکتور سفارش پرستاری {code} به مبلغ {amount} تومان هنوز پرداخت نشده است.\nپرداخت:\n{url}",
			self::EVT_ORDER_WAITING_ADMIN => "سفارش {code} بدون پرستار ثبت شد.\nبیمار: {patient_name}\nتاریخ: {date}\nشیفت: {shift}\nتخصیص: {url}",
			self::EVT_NURSE_RELEASE_ADMIN => "انصراف پرستار از سفارش {code}\nپرستار: {name}\nدلیل: {reason}\n{replacement}\nزمان خدمت: {date} - {shift}\n{url}",
			self::EVT_VISIT_REMINDER_NURSE => "پرستار گرامی، فردا {date} {count} سفارش دارید. جزئیات و نشانی‌ها:\n{url}",
			self::EVT_TIME_CHANGED_NURSE => "پرستار گرامی، زمان سفارش {code} ({patient_name}) تغییر کرد.\nزمان جدید: {date} - {shift}\n{url}",
			self::EVT_ORDER_MISSED_NURSE => "پرستار گرامی، سفارش {code} در روز خدمت شروع نشد و برای بررسی به پشتیبانی رفت. لطفاً با پشتیبانی مدیار تماس بگیرید.\n{url}",
			self::EVT_REPORT_PENDING_NURSE => "پرستار گرامی، فرم‌های سفارش {code} هنوز ثبت نهایی نشده است. تا ثبت نهایی، فاکتور صادر و سهم شما واریز نمی‌شود.\n{url}",
			self::EVT_NURSE_SHARE_PAID => "پرستار گرامی، سهم شما از سفارش {code} به مبلغ {amount} تومان به کیف پولتان واریز شد.\n{url}",
			self::EVT_NURSE_SUSPENDED => "{name} عزیز، حساب پرستاری شما در مدیار موقتاً تعلیق شد و سفارش جدید نمی‌گیرید. برای اطلاعات بیشتر با پشتیبانی تماس بگیرید.",
			self::EVT_NURSE_REINSTATED => "{name} عزیز، حساب پرستاری شما دوباره فعال شد و می‌توانید سفارش بگیرید.\n{url}",
			self::EVT_VISIT_REMINDER => "یادآوری: خدمت پرستاری سفارش {code} فردا {date}، بازه‌ی {shift} انجام می‌شود.\n{url}",
			self::EVT_ORDER_REVIEW => "سفارش پرستاری {code} هنوز پرستار ندارد و در حال بررسی توسط پشتیبانی است. به‌زودی با شما تماس می‌گیریم.\n{url}",
			self::EVT_TIME_CHANGED => "زمان سفارش پرستاری {code} تغییر کرد.\nزمان جدید: {date} - {shift}\n{url}",
			self::EVT_LOYALTY_REWARD => "کارت وفاداری شما در مدیار کامل شد؛ {discount} روی فاکتور بعدی شما خودکار اعمال می‌شود.\n{url}",
		);
		$same = static function ( string $text ): string {
			return trim( str_replace( "\r\n", "\n", $text ) );
		};
		foreach ( $old as $event => $text ) {
			$key = 'sms_template_' . $event;
			if ( $same( (string) MNS_Settings::get( $key ) ) === $same( $text ) ) {
				MNS_Settings::forget( $key );
			}
		}
		update_option( 'mns_sms_text_rev', '2', false );
	}

	public static function default_template( string $event ): string {
		$map = self::default_templates();
		return isset( $map[ $event ] ) ? (string) $map[ $event ] : '';
	}

	/** Effective free-text template (saved value, else default). */
	public static function template_for( string $event ): string {
		$saved = trim( (string) MNS_Settings::get( 'sms_template_' . $event ) );
		return '' !== $saved ? $saved : self::default_template( $event );
	}

	/**
	 * Sample vars for preview / test send.
	 *
	 * @return array<string,string>
	 */
	public static function sample_vars( string $event ): array {
		$cat  = self::events_catalog();
		$vars = array();
		foreach ( (array) ( $cat[ $event ]['vars'] ?? array( 'code' ) ) as $k ) {
			if ( 'name' === $k || 'patient_name' === $k ) {
				$vars[ $k ] = 'علی نمونه';
			} elseif ( 'amount' === $k ) {
				$vars[ $k ] = '1500000';
			} elseif ( 'date' === $k ) {
				$vars[ $k ] = '1404/09/06';
			} elseif ( 'shift' === $k ) {
				$vars[ $k ] = '8 تا 12';
			} elseif ( 'url' === $k ) {
				$vars[ $k ] = self::resolve_url( $event, array( 'code' => 'MNS-1404-0001', 'number' => 'INV-1001', 'role' => 'patient' ) );
			} elseif ( 'count' === $k ) {
				$vars[ $k ] = '3';
			} elseif ( 'arrive_by' === $k ) {
				$vars[ $k ] = '۱۴:۳۰';
			} elseif ( 'minutes' === $k ) {
				$vars[ $k ] = '15';
			} elseif ( 'discount' === $k ) {
				$vars[ $k ] = '۱۵٪ تخفیف';
			} elseif ( 'reason' === $k ) {
				$vars[ $k ] = 'بیماری ناگهانی';
			} elseif ( 'replacement' === $k ) {
				$vars[ $k ] = 'پرستار جایگزین (خودکار): مریم نمونه';
			} elseif ( in_array( $k, array( 'ref', 'oid', 'nid' ), true ) ) {
				$vars[ $k ] = 'ref' === $k ? '48215' : '12';
			} elseif ( 'loc' === $k ) {
				$vars[ $k ] = '35.75580,51.30390';
			} elseif ( in_array( $k, array( 'phone', 'nurse_phone' ), true ) ) {
				$vars[ $k ] = '09120000000';
			} elseif ( in_array( $k, array( 'service', 'area', 'address', 'source', 'nurse_name', 'nurse_gender', 'license', 'province', 'city' ), true ) ) {
				$vars[ $k ] = array(
					'service'      => 'تزریق و سرم',
					'area'         => 'منطقه‌ی ۷',
					'address'      => 'جنت‌آباد، پلاک ۱۲',
					'source'       => 'سایت',
					'nurse_name'   => 'مریم نمونه',
					'nurse_gender' => 'خانم',
					'license'      => '123456',
					'province'     => 'تهران',
					'city'         => 'تهران',
				)[ $k ];
			} elseif ( 'token' === $k ) {
				$vars[ $k ] = '1-0123456789abcdef0123';
			} elseif ( in_array( $k, array( 'no_nurse', 'not_started', 'applications', 'unpaid', 'sms_fail', 'wallet_fail' ), true ) ) {
				$vars[ $k ] = '2';
			} elseif ( 'summary' === $k ) {
				$vars[ $k ] = 'بدون پرستار نزدیک شروع: 1، پرداخت پیگیری: 2';
			} else {
				$vars[ $k ] = '48215';
			}
		}
		return $vars;
	}

	/**
	 * Admin test send (sends even if auto-send is off — same as ARP test UX).
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function test_send( string $event, string $phone ): array {
		$event = sanitize_key( $event );
		$phone = preg_replace( '/\D+/', '', $phone );
		if ( ! is_string( $phone ) || strlen( $phone ) < 10 ) {
			return array( 'ok' => false, 'message' => 'شماره موبایل نامعتبر است.' );
		}
		if ( ! isset( self::events_catalog()[ $event ] ) ) {
			return array( 'ok' => false, 'message' => 'رویداد نامعتبر است.' );
		}
		$pattern  = trim( (string) MNS_Settings::get( 'sms_pattern_' . $event ) );
		$template = self::template_for( $event );
		if ( '' === $pattern && '' === $template ) {
			MNS_Log::warn( 'pattern_missing', array( 'event' => $event, 'phone' => $phone, 'test' => 1 ) );
			return array( 'ok' => false, 'message' => 'پترن یا متن آزاد تنظیم‌نشده — ارسال نشد.' );
		}
		$ok = self::enqueue_now( $event, $phone, self::sample_vars( $event ), 'mns:test:' . $event . ':' . $phone . ':' . time(), 5 );
		if ( $ok ) {
			$how = '' !== $pattern ? ( 'پترن ' . $pattern ) : 'متن آزاد';
			return array( 'ok' => true, 'message' => 'در صف ارسال قرار گرفت (' . $how . ').' );
		}
		return array( 'ok' => false, 'message' => 'ارسال ناموفق — صف پیامک یا ارائه‌دهنده در دسترس نیست (جزئیات در لاگ).' );
	}

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'upgrade_templates' ) );
		add_action( 'init', array( __CLASS__, 'upgrade_templates_v3' ), 20 );
		add_action( 'mns_invoice_issued', array( __CLASS__, 'survey_invites' ), 20, 1 );
		add_action( 'mns_nurse_applied', array( __CLASS__, 'on_applied' ), 10, 2 );
		add_action( 'mns_nurse_approved', array( __CLASS__, 'on_approved' ), 10, 2 );
		add_action( 'mns_nurse_rejected', array( __CLASS__, 'on_rejected' ), 10, 3 );
		add_action( 'mns_order_transitioned', array( __CLASS__, 'on_order_transitioned' ), 10, 1 );
		add_action( 'mns_nurse_suspended', array( __CLASS__, 'on_suspended' ), 10, 2 );
		add_action( 'mns_nurse_reinstated', array( __CLASS__, 'on_reinstated' ), 10, 2 );
	}

	/**
	 * SMS #4 create, #5 assign/reassign, #11 unassigned (cancel freeing nurse), #12 cancelled (T-3.8).
	 *
	 * @param array<string,mixed> $h Hook payload after commit.
	 */
	public static function on_order_transitioned( array $h ): void {
		$action = isset( $h['action'] ) ? (string) $h['action'] : '';
		$order  = isset( $h['order'] ) && is_array( $h['order'] ) ? $h['order'] : array();
		$code   = isset( $order['code'] ) ? (string) $order['code'] : '';
		$oid    = isset( $h['order_id'] ) ? (int) $h['order_id'] : 0;
		$account = isset( $order['account_user_id'] ) ? (int) $order['account_user_id'] : 0;
		$phone   = self::user_phone( $account );
		if ( ! $phone && ! empty( $order['contact_phone'] ) ) {
			$phone = (string) $order['contact_phone'];
		}

		// «سفارش فوری»: its own messages, with the time the nurse should arrive by.
		$urgent = ! empty( $order['urgent_flag'] );
		$arrive = $urgent && class_exists( 'MNS_Urgent', true ) ? MNS_Format::digits( MNS_Urgent::arrive_by( $order ) ) : '';

		if ( 'create' === $action && $phone ) {
			self::send(
				$urgent ? self::EVT_URGENT_CREATED : self::EVT_ORDER_CREATED,
				$phone,
				array(
					'code'      => $code,
					'arrive_by' => $arrive,
					'role'      => 'patient',
					'url'       => self::patient_order_url( $code ),
				),
				( $urgent ? 'mns:urgent_created:' : 'mns:order_created:' ) . $oid . ':' . $phone
			);
		}
		if ( 'assign' === $action || 'reassign' === $action ) {
			$ctx = self::order_context_vars( $order ) + self::order_detail_vars( $order ) + array( 'arrive_by' => $arrive );
			if ( $phone ) {
				self::send(
					$urgent ? self::EVT_URGENT_ASSIGNED : self::EVT_ORDER_ASSIGNED,
					$phone,
					$ctx + array(
						'code' => $code,
						'role' => 'patient',
						'url'  => self::patient_order_url( $code ),
					),
					'mns:order_assigned:' . $oid . ':' . $action . ':' . (int) ( $order['nurse_user_id'] ?? 0 ) . ':' . (string) ( $order['assigned_at'] ?? '' ) . ':' . $phone
				);
			}
			if ( ! empty( $order['nurse_user_id'] ) ) {
				$nphone = self::user_phone( (int) $order['nurse_user_id'] );
				if ( $nphone ) {
					self::send(
						$urgent ? self::EVT_URGENT_ASSIGNED_NURSE : self::EVT_ORDER_ASSIGNED_NURSE,
						$nphone,
						$ctx + array(
							'role' => 'nurse',
							'url'  => self::nurse_order_url( $code ),
						),
						'mns:order_assigned_nurse:' . $oid . ':' . $action . ':' . (string) ( $order['assigned_at'] ?? '' ) . ':' . $nphone
					);
				}
			}
			$admin_url = $oid > 0
				? admin_url( 'admin.php?page=mns-monitor&action=view&id=' . $oid )
				: admin_url( 'admin.php?page=mns-monitor' );
			// Auto first-assign → one combined admin SMS; manual / reassign → dedicated assign SMS.
			$asg_mode = (string) ( $order['assignment_mode'] ?? '' );
			$admin_evt = ( 'assign' === $action && 'auto' === $asg_mode )
				? self::EVT_ORDER_AUTO_ASSIGNED_ADMIN
				: self::EVT_ORDER_ASSIGNED_ADMIN;
			foreach ( self::admin_phones() as $admin_phone ) {
				self::send(
					$admin_evt,
					$admin_phone,
					$ctx + array(
						'role' => 'admin',
						'url'  => $admin_url,
					),
					'mns:' . $admin_evt . ':' . $oid . ':' . $action . ':' . $admin_phone,
					10
				);
			}
		}
		// Previous nurse of a reassigned order: her assignment was taken away.
		if ( 'reassign' === $action && ! empty( $h['prev_nurse'] ) && (int) $h['prev_nurse'] !== (int) ( $order['nurse_user_id'] ?? 0 ) ) {
			$pphone = self::user_phone( (int) $h['prev_nurse'] );
			if ( $pphone ) {
				self::send(
					self::EVT_ORDER_UNASSIGNED,
					$pphone,
					array(
						'code' => $code,
						'role' => 'nurse',
						'url'  => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'orders' ) : '',
					),
					'mns:order_unassigned:' . $oid . ':reassign:' . (int) $h['prev_nurse'] . ':' . time(),
					10
				);
			}
		}
		// End of service: survey link for the patient.
		if ( 'end' === $action && $phone ) {
			self::send(
				self::EVT_SERVICE_ENDED,
				$phone,
				array(
					'code' => $code,
					'role' => 'patient',
					'url'  => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'surveys' ) : '',
				),
				'mns:service_ended:' . $oid . ':' . $phone
			);
		}
		// Needs review because of the visit itself (report not complete / doctor did not approve): admins, code only.
		if ( 'needs_review' === $action ) {
			self::urgent_admin( $order ); // every reason: the admin has to act on it.
		}
		if ( 'cancel' === $action ) {
			self::send_admins(
				self::EVT_ORDER_CANCELLED_ADMIN,
				self::order_context_vars( $order ),
				'mns:order_cancelled_admin:' . $oid
			);
		}
		// Time came and no nurse: the patient hears that support is on it.
		if ( 'needs_review' === $action && 'no_nurse' === (string) ( $h['reason'] ?? '' ) && $phone ) {
			self::send(
				self::EVT_ORDER_REVIEW,
				$phone,
				array( 'code' => $code, 'role' => 'patient', 'url' => self::patient_order_url( $code ) ),
				'mns:order_review:' . $oid . ':' . $phone
			);
		}
		// The day passed without «شروع خدمت»: the nurse is asked to call support.
		if ( 'needs_review' === $action && 'not_started' === (string) ( $h['reason'] ?? '' ) && ! empty( $order['nurse_user_id'] ) ) {
			$nphone = self::user_phone( (int) $order['nurse_user_id'] );
			if ( $nphone ) {
				self::send(
					self::EVT_ORDER_MISSED_NURSE,
					$nphone,
					array( 'code' => $code, 'role' => 'nurse', 'url' => self::nurse_order_url( $code ) ),
					'mns:order_missed:' . $oid . ':' . $nphone
				);
			}
		}
		if ( 'cancel' === $action || 'cancel_admin' === $action ) {
			if ( $phone ) {
				self::send(
					self::EVT_ORDER_CANCELLED,
					$phone,
					array(
						'code' => $code,
						'role' => 'patient',
						'url'  => self::patient_order_url( $code ),
					),
					'mns:order_cancelled:' . $oid . ':' . $phone
				);
			}
			// #11: previous nurse notified of unassign via cancel.
			if ( ! empty( $order['nurse_user_id'] ) ) {
				$nphone = self::user_phone( (int) $order['nurse_user_id'] );
				if ( $nphone ) {
					self::send(
						self::EVT_ORDER_UNASSIGNED,
						$nphone,
						array(
							'code' => $code,
							'role' => 'nurse',
							'url'  => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'orders' ) : '',
						),
						'mns:order_unassigned:' . $oid . ':' . $nphone
					);
				}
			}
		}
	}

	/**
	 * @param int                 $user_id User.
	 * @param array<string,mixed> $row     Nurse row.
	 */
	public static function on_applied( int $user_id, array $row ): void {
		$name  = self::user_name( $user_id );
		$phone = self::user_phone( $user_id );
		if ( $phone ) {
			self::send(
				self::EVT_NURSE_APPLY,
				$phone,
				array(
					'name' => $name,
					'role' => 'nurse',
					'url'  => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : '',
				),
				'mns:nurse_apply:' . $user_id . ':' . $phone
			);
		}
		$admin_url = admin_url( 'admin.php?page=mns-nurses&tab=review&mns_nurse=' . absint( $user_id ) );
		foreach ( self::admin_phones() as $admin_phone ) {
			self::send(
				self::EVT_NURSE_APPLY_ADMIN,
				$admin_phone,
				array(
					'name' => $name,
					'nid'  => (string) $user_id,
					'role' => 'admin',
					'url'  => $admin_url,
				),
				'mns:nurse_apply_admin:' . $user_id . ':' . $admin_phone,
				10
			);
		}
	}

	public static function on_approved( int $user_id, int $admin_id ): void {
		$phone = self::user_phone( $user_id );
		if ( $phone ) {
			$event = get_user_meta( $user_id, 'mns_nurse_added_by', true ) ? self::EVT_NURSE_ADDED : self::EVT_NURSE_APPROVED;
			self::send(
				$event,
				$phone,
				array(
					'name' => self::user_name( $user_id ),
					'role' => 'nurse',
					'url'  => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : '',
				),
				'mns:' . $event . ':' . $user_id . ':' . $phone
			);
		}
	}

	public static function on_rejected( int $user_id, int $admin_id, string $note ): void {
		$phone = self::user_phone( $user_id );
		if ( $phone ) {
			self::send(
				self::EVT_NURSE_REJECTED,
				$phone,
				array(
					'name' => self::user_name( $user_id ),
					'role' => 'nurse',
					'url'  => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : '',
				),
				'mns:nurse_rejected:' . $user_id . ':' . $phone
			);
		}
	}

	/**
	 * One event to every admin number from the SMS page (pattern/text from settings, respects sms_enabled).
	 *
	 * @param array<string,string> $vars Vars.
	 */
	public static function send_admins( string $event, array $vars, string $dedupe_prefix, int $priority = 10 ): bool {
		$ok = false;
		foreach ( self::admin_phones() as $admin_phone ) {
			$sent = self::send( $event, $admin_phone, $vars + array( 'role' => 'admin' ), $dedupe_prefix . ':' . $admin_phone, $priority );
			$ok   = $ok || $sent;
		}
		return $ok;
	}

	/**
	 * Everything the full order messages carry: who and where, the route, and the assigned nurse.
	 *
	 * @param array<string,mixed> $order Order row.
	 * @return array<string,string>
	 */
	private static function order_detail_vars( array $order ): array {
		$service = class_exists( 'MNS_Services', true ) ? MNS_Services::get( (int) ( $order['service_id'] ?? 0 ) ) : null;
		$name    = $service ? (string) $service['name'] : 'خدمت پرستاری';
		if ( class_exists( 'MNS_Order_Items', true ) ) {
			$name = MNS_Order_Items::title_for( (int) ( $order['id'] ?? 0 ), $name );
		}
		$address = trim( preg_replace( '/\s+/u', ' ', (string) ( $order['address'] ?? '' ) ) );
		$point   = class_exists( 'MNS_Geo_Point', true ) ? MNS_Geo_Point::for_order( $order ) : null;
		$prov    = strtoupper( (string) ( $order['province_code'] ?? '' ) );
		$city_id = (int) ( $order['city_id'] ?? 0 );
		$district = (int) ( $order['district_no'] ?? 0 );
		$province_name = '';
		$city_name     = '';
		if ( class_exists( 'MNS_Locations', true ) ) {
			$prow          = '' !== $prov ? MNS_Locations::province( $prov ) : null;
			$province_name = is_array( $prow ) ? (string) ( $prow['name'] ?? '' ) : '';
			$city_name     = $city_id > 0 ? MNS_Locations::city_name( $prov, $city_id ) : '';
			if ( '*' === $city_name ) {
				$city_name = '';
			}
		}
		$sources = array( 'site' => 'سایت', 'phone' => 'سفارش تلفنی', 'admin' => 'مدیریت', 'recurring' => 'برنامه‌ی دوره‌ای' );
		$vars    = array(
			'service'      => $name,
			'phone'        => (string) ( $order['contact_phone'] ?? '' ),
			'province'     => $province_name,
			'city'         => $city_name,
			'area'         => class_exists( 'MNS_Locations', true ) ? MNS_Locations::place_label( $prov, $city_id, $district ) : '',
			'address'      => $address,
			// The chosen place on the map, otherwise a search for the written address.
			'loc'          => $point ? MNS_Geo_Point::pair( $point ) : rawurlencode( $address ),
			'source'       => $sources[ (string) ( $order['source'] ?? '' ) ] ?? 'سایت',
			'nurse_gender' => 'male' === (string) ( $order['gender_pref'] ?? '' ) ? 'آقا' : 'خانم',
			'nurse_name'   => '',
			'nurse_phone'  => '',
			'license'      => '',
		);
		$nurse = (int) ( $order['nurse_user_id'] ?? 0 );
		if ( $nurse > 0 ) {
			$row                  = class_exists( 'MNS_Nurse_Access', true ) ? MNS_Nurse_Access::nurse_row( $nurse ) : null;
			$vars['nurse_name']   = self::user_name( $nurse );
			$vars['nurse_phone']  = self::user_phone( $nurse );
			$vars['license']      = is_array( $row ) ? (string) ( $row['license_no'] ?? '' ) : '';
			$vars['nurse_gender'] = is_array( $row ) && 'male' === (string) ( $row['gender'] ?? '' ) ? 'آقا' : 'خانم';
		}
		return $vars;
	}

	/** A new urgent order (never assigned automatically): one alert with the arrive-by time and how to assign it. */
	public static function urgent_created_admin( array $order ): void {
		$oid = (int) ( $order['id'] ?? 0 );
		if ( $oid <= 0 ) {
			return;
		}
		$vars = array(
			'arrive_by'    => MNS_Format::digits( MNS_Urgent::arrive_by( $order ) ),
			'nurse_gender' => 'male' === (string) ( $order['gender_pref'] ?? '' ) ? 'آقا' : 'خانم',
		);
		self::send_admins( self::EVT_URGENT_CREATED_ADMIN, $vars + self::order_context_vars( $order ) + self::order_detail_vars( $order ), 'mns:urgent_created_admin:' . $oid, 5 );
	}

	/**
	 * Cron (every 10 minutes): urgent orders still without a nurse URGENT_REMIND_MIN minutes after they were placed
	 * remind the admins once each.
	 *
	 * @return int Orders reminded in this run.
	 */
	public static function urgent_reminders(): int {
		global $wpdb;
		$ot   = MNS_DB::table( 'orders' );
		$now  = MNS_Time::now();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$ot} WHERE urgent_flag = 1 AND status = 'submitted' AND (nurse_user_id IS NULL OR nurse_user_id = 0) AND created_at <= %s AND service_date >= %s ORDER BY id ASC LIMIT 20", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s', $now - self::URGENT_REMIND_MIN * MINUTE_IN_SECONDS ),
				MNS_Time::today_tehran()
			),
			ARRAY_A
		);
		$done = 0;
		foreach ( (array) $rows as $order ) {
			$created = strtotime( (string) $order['created_at'] . ' UTC' );
			$vars    = array(
				'arrive_by' => MNS_Format::digits( MNS_Urgent::arrive_by( $order ) ),
				'minutes'   => (string) max( self::URGENT_REMIND_MIN, (int) floor( ( $now - (int) $created ) / 60 ) ),
			);
			if ( self::send_admins( self::EVT_URGENT_WAITING_ADMIN, $vars + self::order_context_vars( $order ), 'mns:urgent_waiting:' . (int) $order['id'], 5 ) ) {
				++$done;
			}
		}
		return $done;
	}

	/** Every saved order, with all its details, to the admins. */
	public static function order_created_admin( array $order ): void {
		$oid = (int) ( $order['id'] ?? 0 );
		if ( $oid > 0 ) {
			self::send_admins( self::EVT_ORDER_CREATED_ADMIN, array( 'nurse_gender' => 'male' === (string) ( $order['gender_pref'] ?? '' ) ? 'آقا' : 'خانم' ) + self::order_context_vars( $order ) + self::order_detail_vars( $order ), 'mns:order_created_admin:' . $oid );
		}
	}

	/** The order is complete (its invoice exists): both sides are asked how it went. */
	public static function survey_invites( int $invoice_id ): void {
		try {
			$inv = self::invoice_row( $invoice_id );
			if ( ! $inv ) {
				return;
			}
			$code  = (string) $inv['order_code'];
			$oid   = (int) $inv['order_id'];
			$phone = self::user_phone( (int) $inv['account_user_id'] );
			if ( '' === $phone ) {
				$phone = (string) $inv['contact_phone'];
			}
			if ( '' !== $phone ) {
				self::send( self::EVT_SURVEY_PATIENT, $phone, array( 'code' => $code, 'role' => 'patient' ), 'mns:survey_patient:' . $oid . ':' . $phone, 25 );
			}
			$nphone = ! empty( $inv['nurse_user_id'] ) ? self::user_phone( (int) $inv['nurse_user_id'] ) : '';
			if ( '' !== $nphone ) {
				self::send( self::EVT_SURVEY_NURSE, $nphone, array( 'code' => $code, 'role' => 'nurse' ), 'mns:survey_nurse:' . $oid . ':' . $nphone, 25 );
			}
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'survey_sms_failed', array( 'invoice_id' => $invoice_id, 'err' => $e->getMessage() ) );
		}
	}

	/** A new order is still without a nurse once it was saved (manual mode, or nobody free). */
	public static function order_waiting_admin( array $order ): void {
		$oid = (int) ( $order['id'] ?? 0 );
		if ( $oid <= 0 ) {
			return;
		}
		self::send_admins(
			self::EVT_ORDER_WAITING_ADMIN,
			self::order_context_vars( $order ) + array( 'url' => class_exists( 'MNS_Admin_Menu' ) ? admin_url( 'admin.php?page=' . MNS_Admin_Menu::SLUG_ASSIGN ) : admin_url() ),
			'mns:order_waiting:' . $oid
		);
	}

	/** Support moved the date/slot of an order: patient and (if any) assigned nurse. */
	public static function time_changed( array $order ): void {
		$oid  = (int) ( $order['id'] ?? 0 );
		$code = (string) ( $order['code'] ?? '' );
		if ( $oid <= 0 ) {
			return;
		}
		$ctx   = self::order_context_vars( $order );
		$key   = md5( (string) ( $order['service_date'] ?? '' ) . '|' . (string) ( $order['slot_id'] ?? '' ) );
		$phone = self::user_phone( (int) ( $order['account_user_id'] ?? 0 ) );
		if ( ! $phone && ! empty( $order['contact_phone'] ) ) {
			$phone = (string) $order['contact_phone'];
		}
		if ( $phone ) {
			self::send( self::EVT_TIME_CHANGED, $phone, $ctx + array( 'role' => 'patient', 'url' => self::patient_order_url( $code ) ), 'mns:time_changed:' . $oid . ':' . $key . ':' . $phone );
		}
		if ( ! empty( $order['nurse_user_id'] ) ) {
			$nphone = self::user_phone( (int) $order['nurse_user_id'] );
			if ( $nphone ) {
				self::send( self::EVT_TIME_CHANGED_NURSE, $nphone, $ctx + array( 'role' => 'nurse', 'url' => self::nurse_order_url( $code ) ), 'mns:time_changed_nurse:' . $oid . ':' . $key . ':' . $nphone );
			}
		}
	}

	/** The assigned nurse is told that something other than the time changed. */
	public static function order_edited( array $order ): void {
		$oid   = (int) ( $order['id'] ?? 0 );
		$phone = ! empty( $order['nurse_user_id'] ) ? self::user_phone( (int) $order['nurse_user_id'] ) : '';
		if ( $oid > 0 && $phone ) {
			// At most one message per order in ten minutes, however many fields were saved.
			self::send( self::EVT_ORDER_EDITED_NURSE, $phone, array( 'code' => (string) $order['code'], 'role' => 'nurse' ), 'mns:order_edited:' . $oid . ':' . (int) floor( time() / 600 ) . ':' . $phone );
		}
	}

	/** A nurse gave the visit back and nobody took it over: the patient hears that support is on it. */
	public static function order_unstaffed( array $order, int $left_nurse ): void {
		$oid   = (int) ( $order['id'] ?? 0 );
		$phone = self::user_phone( (int) ( $order['account_user_id'] ?? 0 ) );
		if ( ! $phone && ! empty( $order['contact_phone'] ) ) {
			$phone = (string) $order['contact_phone'];
		}
		if ( $oid > 0 && $phone ) {
			self::send( self::EVT_ORDER_REVIEW, $phone, array( 'code' => (string) $order['code'], 'role' => 'patient' ), 'mns:order_unstaffed:' . $oid . ':' . $left_nurse . ':' . $phone );
		}
	}

	/** @return array<string,mixed>|null */
	private static function invoice_row( int $invoice_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT i.*, o.code AS order_code, o.contact_phone FROM ' . MNS_DB::table( 'invoices' ) . ' i LEFT JOIN ' . MNS_DB::table( 'orders' ) . ' o ON o.id = i.order_id WHERE i.id = %d', $invoice_id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/** A patient questioned an amount: the admins have to look at it. */
	public static function dispute_opened( int $invoice_id ): void {
		$inv = self::invoice_row( $invoice_id );
		if ( $inv ) {
			self::send_admins( self::EVT_DISPUTE_ADMIN, array( 'code' => (string) $inv['order_code'], 'amount' => (string) (int) $inv['amount'] ), 'mns:dispute:' . $invoice_id . ':' . time() );
		}
	}

	/** The objection was answered: the patient gets the amount and the pay link. */
	public static function dispute_closed( int $invoice_id ): bool {
		$inv = self::invoice_row( $invoice_id );
		if ( ! $inv ) {
			return false;
		}
		$phone = self::user_phone( (int) $inv['account_user_id'] );
		if ( '' === $phone ) {
			$phone = (string) $inv['contact_phone'];
		}
		if ( '' === $phone ) {
			return false;
		}
		return self::send(
			self::EVT_DISPUTE_CLOSED,
			$phone,
			array(
				'code'   => (string) $inv['order_code'],
				'amount' => (string) (int) $inv['amount'],
				'token'  => MNS_Pay_Link::token( $inv ),
				'role'   => 'patient',
			),
			'mns:dispute_closed:' . $invoice_id . ':' . time()
		);
	}

	/** A gateway payment ended in a state somebody has to know about. */
	public static function payment_attempt( int $attempt_id, string $status ): void {
		if ( ! in_array( $status, array( 'paid_duplicate', 'amount_mismatch', 'paid_error', 'paid_to_wallet' ), true ) ) {
			return;
		}
		global $wpdb;
		$attempt = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'payment_attempts' ) . ' WHERE id = %d', $attempt_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$inv     = is_array( $attempt ) ? self::invoice_row( (int) $attempt['invoice_id'] ) : null;
		if ( ! $inv ) {
			return;
		}
		if ( 'paid_to_wallet' !== $status ) {
			self::send_admins( self::EVT_PAY_PROBLEM_ADMIN, array( 'code' => (string) $inv['number'] ), 'mns:pay_problem:' . $attempt_id );
			return;
		}
		$phone = self::user_phone( (int) $inv['account_user_id'] );
		if ( '' !== $phone ) {
			self::send( self::EVT_PAY_TO_WALLET, $phone, array( 'code' => (string) $inv['number'], 'amount' => (string) (int) $attempt['amount'], 'role' => 'patient' ), 'mns:pay_to_wallet:' . $attempt_id . ':' . $phone );
		}
	}

	public static function wallet_failed( int $invoice_id ): void {
		$inv = self::invoice_row( $invoice_id );
		if ( $inv ) {
			self::send_admins( self::EVT_WALLET_FAIL_ADMIN, array( 'code' => (string) $inv['number'] ), 'mns:wallet_fail:' . $invoice_id );
		}
	}

	/** A visit of a recurring plan could not be placed (told once per visit, the run retries by itself). */
	public static function recurring_failed( int $plan_id, int $patient_id, int $session, string $date ): void {
		global $wpdb;
		$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . MNS_DB::table( 'patients' ) . ' WHERE id = %d', $patient_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		self::send_admins(
			self::EVT_RECURRING_FAILED_ADMIN,
			array( 'patient_name' => $name, 'date' => class_exists( 'MNS_Format', true ) ? MNS_Format::jdate_short( $date ) : $date ),
			'mns:recurring_failed:' . $plan_id . ':' . $session
		);
	}

	/** The loyalty card filled up and the discount is ready for the next invoice. */
	public static function loyalty_reward( int $account_user_id ): void {
		$phone = self::user_phone( $account_user_id );
		if ( ! $phone ) {
			return;
		}
		$discount = class_exists( 'MNS_Loyalty', true ) ? preg_replace( '/\s*فاکتور بعدی$/u', '', MNS_Loyalty::reward_label() ) : '';
		self::send(
			self::EVT_LOYALTY_REWARD,
			$phone,
			array(
				'discount' => (string) $discount,
				'role'     => 'patient',
				'url'      => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'loyalty' ) : '',
			),
			'mns:loyalty_reward:' . $account_user_id . ':' . wp_date( 'Y-m-d' )
		);
	}

	/** The nurse's share of a paid invoice reached her wallet. */
	public static function share_paid( int $nurse_id, int $share, int $invoice_id ): void {
		$phone = self::user_phone( $nurse_id );
		if ( ! $phone || $share <= 0 ) {
			return;
		}
		global $wpdb;
		$code = (string) $wpdb->get_var(
			$wpdb->prepare( 'SELECT o.code FROM ' . MNS_DB::table( 'invoices' ) . ' i INNER JOIN ' . MNS_DB::table( 'orders' ) . ' o ON o.id = i.order_id WHERE i.id = %d', $invoice_id ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		self::send(
			self::EVT_NURSE_SHARE_PAID,
			$phone,
			array(
				'code'   => $code,
				'amount' => (string) $share,
				'role'   => 'nurse',
				'url'    => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'finance' ) : '',
			),
			'mns:share_paid:' . $invoice_id . ':' . $phone
		);
	}

	public static function on_suspended( int $user_id, int $admin_id = 0 ): void {
		$phone = self::user_phone( $user_id );
		if ( $phone ) {
			self::send( self::EVT_NURSE_SUSPENDED, $phone, array( 'name' => self::user_name( $user_id ), 'role' => 'nurse' ), 'mns:nurse_suspended:' . $user_id . ':' . time() );
		}
	}

	public static function on_reinstated( int $user_id, int $admin_id = 0 ): void {
		$phone = self::user_phone( $user_id );
		if ( $phone ) {
			self::send(
				self::EVT_NURSE_REINSTATED,
				$phone,
				array(
					'name' => self::user_name( $user_id ),
					'role' => 'nurse',
					'url'  => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : '',
				),
				'mns:nurse_reinstated:' . $user_id . ':' . time()
			);
		}
	}

	/**
	 * Hourly (MNS_Ops_Cron): «فردا نوبت دارید» at 18:00 Tehran, and the report reminder 3 hours after the visit ended.
	 */
	public static function hourly_reminders(): void {
		global $wpdb;
		$ot    = MNS_DB::table( 'orders' );
		$alive = class_exists( 'MNS_Trash', true ) ? ' AND ' . MNS_Trash::alive_sql() : '';

		$tz  = new DateTimeZone( MNS_Time::TZ );
		$now = MNS_Time::dt( 'now', $tz );
		if ( self::REMINDER_HOUR === (int) $now->format( 'G' ) ) {
			$tomorrow = $now->modify( '+1 day' )->format( 'Y-m-d' );
			$rows     = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$ot} WHERE status = 'assigned' AND service_date = %s{$alive} ORDER BY nurse_user_id, slot_id", $tomorrow ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
			$per_nurse = array();
			foreach ( (array) $rows as $o ) {
				$code  = (string) $o['code'];
				$phone = self::user_phone( (int) $o['account_user_id'] );
				if ( ! $phone && ! empty( $o['contact_phone'] ) ) {
					$phone = (string) $o['contact_phone'];
				}
				if ( $phone ) {
					$ctx = self::order_context_vars( $o ) + self::order_detail_vars( $o );
					self::send( self::EVT_VISIT_REMINDER, $phone, $ctx + array( 'role' => 'patient', 'url' => self::patient_order_url( $code ) ), 'mns:visit_reminder:' . (int) $o['id'] . ':' . $tomorrow, 30 );
				}
				$nid = (int) ( $o['nurse_user_id'] ?? 0 );
				if ( $nid > 0 ) {
					$per_nurse[ $nid ] = ( $per_nurse[ $nid ] ?? 0 ) + 1;
				}
			}
			$date_fa = class_exists( 'MNS_Format', true ) ? MNS_Format::jdate_short( $tomorrow ) : $tomorrow;
			foreach ( $per_nurse as $nid => $count ) {
				$nphone = self::user_phone( $nid );
				if ( $nphone ) {
					self::send(
						self::EVT_VISIT_REMINDER_NURSE,
						$nphone,
						array(
							'count' => (string) $count,
							'date'  => $date_fa,
							'role'  => 'nurse',
							'url'   => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'orders' ) : '',
						),
						'mns:visit_reminder_nurse:' . $nid . ':' . $tomorrow,
						30
					);
				}
			}
		}

		// Visit ended a while ago, forms not all final: one reminder per order (dedupe key).
		$cut  = gmdate( 'Y-m-d H:i:s', MNS_Time::now() - self::REPORT_PENDING_HOURS * HOUR_IN_SECONDS );
		$late = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$ot} WHERE status = 'service_ended' AND ended_at IS NOT NULL AND ended_at <= %s{$alive} LIMIT 100", $cut ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		foreach ( (array) $late as $o ) {
			$nid = (int) ( $o['nurse_user_id'] ?? 0 );
			$nphone = $nid > 0 ? self::user_phone( $nid ) : '';
			if ( $nphone ) {
				$code = (string) $o['code'];
				self::send( self::EVT_REPORT_PENDING_NURSE, $nphone, array( 'code' => $code, 'role' => 'nurse', 'url' => self::nurse_order_url( $code ) ), 'mns:report_pending:' . (int) $o['id'] . ':' . $nphone, 20 );
			}
		}
	}

	/**
	 * «هشدار فوری ادمین»: order code + nurse name only, never clinical details.
	 *
	 * @param array<string,mixed> $order Order row.
	 */
	public static function urgent_admin( array $order ): void {
		$oid  = (int) ( $order['id'] ?? 0 );
		$code = (string) ( $order['code'] ?? '' );
		if ( $oid <= 0 ) {
			return;
		}
		$nurse = ! empty( $order['nurse_user_id'] ) ? self::user_name( (int) $order['nurse_user_id'] ) : '';
		foreach ( self::admin_phones() as $admin_phone ) {
			self::send(
				self::EVT_URGENT_ADMIN,
				$admin_phone,
				array(
					'code' => $code,
					'name' => $nurse,
					'role' => 'admin',
					'url'  => admin_url( 'admin.php?page=mns-monitor&action=view&id=' . $oid ),
				),
				'mns:urgent_admin:' . $oid . ':' . $admin_phone,
				5
			);
		}
	}

	/**
	 * Nightly digest by SMS to the chosen admins (MNS_Ops_Cron sends the e-mail too).
	 */
	public static function admin_digest( array $counts, string $summary, string $day ): bool {
		// One number per line of the text; on the right, the key MNS_Ops_Cron collects it under.
		$keys    = array(
			'no_nurse'     => 'unassigned_near',
			'not_started'  => 'late_start',
			'applications' => 'nurse_pending',
			'unpaid'       => 'payment_follow',
			'sms_fail'     => 'sms_fail',
			'wallet_fail'  => 'wallet_fail',
		);
		$numbers = array();
		foreach ( $keys as $var => $key ) {
			$numbers[ $var ] = (string) (int) ( $counts[ $key ] ?? 0 );
		}
		$ok = false;
		foreach ( self::admin_phones() as $admin_phone ) {
			$sent = self::send(
				self::EVT_ADMIN_DIGEST,
				$admin_phone,
				$numbers + array(
					'summary' => $summary, // for a text (and Faraz pattern) saved before the separate numbers.
					'role'    => 'admin',
					'url'     => admin_url( 'admin.php?page=mns-dashboard' ),
				),
				'mns:admin_digest:' . $day . ':' . $admin_phone,
				30
			);
			$ok = $ok || $sent;
		}
		return $ok;
	}

	/**
	 * @param array<string,string> $vars Pattern / template vars.
	 */
	public static function send( string $event, string $phone, array $vars, string $dedupe_key, int $priority = 20 ): bool {
		if ( ! MNS_Settings::get( 'sms_enabled' ) ) {
			MNS_Log::info( 'sms_disabled', array( 'event' => $event ) );
			return false;
		}
		return self::enqueue_now( $event, $phone, $vars, $dedupe_key, $priority );
	}

	/**
	 * Enqueue without checking sms_enabled (used by test send).
	 *
	 * @param array<string,string> $vars Vars.
	 */
	private static function enqueue_now( string $event, string $phone, array $vars, string $dedupe_key, int $priority = 20 ): bool {
		if ( class_exists( 'MNS_Demo', true ) && MNS_Demo::is_demo_phone( $phone ) ) {
			return false; // made-up numbers of the demo accounts.
		}
		$vars     = self::enrich_vars( $event, $vars );
		$pattern  = trim( (string) MNS_Settings::get( 'sms_pattern_' . $event ) );
		$template = self::template_for( $event );
		$body     = '';

		if ( '' === $pattern ) {
			$body = self::fill_template( $template, $vars );
			if ( '' === trim( $body ) ) {
				MNS_Log::warn( 'pattern_missing', array( 'event' => $event, 'phone' => $phone ) );
				return false;
			}
		}

		if ( ! class_exists( 'MSQ_Client' ) || ! is_callable( array( 'MSQ_Client', 'is_ready' ) ) || ! MSQ_Client::is_ready() ) {
			MNS_Log::warn( 'msq_unavailable', array( 'event' => $event ) );
			return false;
		}

		// A pattern gets exactly the variables of the text it was made from («کپی پترن فراز» on the SMS page).
		preg_match_all( '/[{%]([a-z_]+)[}%]/', $template, $used );
		$out_vars = array_intersect_key( $vars, array_flip( $used[1] ) );
		unset( $out_vars['role'] );
		if ( '' !== $pattern ) {
			$out_vars = MNS_Faraz_Patterns::send_vars( $out_vars ); // «date» is «vdate» inside a pattern.
		}

		$args = array(
			'channel'    => 'nursing',
			'event'      => $event,
			'phone'      => $phone,
			'pattern'    => $pattern,
			'body'       => $body,
			'vars'       => $out_vars,
			'priority'   => $priority,
			'dedupe_key' => $dedupe_key,
			'dedupe'     => 'skip',
		);

		try {
			MSQ_Client::enqueue( $args );
			return true;
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'sms_enqueue_failed', array( 'event' => $event, 'err' => $e->getMessage() ) );
			return false;
		}
	}

	/**
	 * Ensure every event has a useful {url} when we can build one.
	 *
	 * @param array<string,string> $vars Vars.
	 * @return array<string,string>
	 */
	private static function enrich_vars( string $event, array $vars ): array {
		$url = isset( $vars['url'] ) ? trim( (string) $vars['url'] ) : '';
		if ( '' === $url ) {
			$url = self::resolve_url( $event, $vars );
		}
		if ( '' !== $url ) {
			$vars['url'] = $url;
		}
		if ( empty( $vars['code'] ) && ! empty( $vars['number'] ) ) {
			$vars['code'] = (string) $vars['number'];
		}
		// «ref»: the order code or invoice number a link ends with. «oid»: the admin page of the order.
		if ( empty( $vars['ref'] ) && ! empty( $vars['code'] ) ) {
			$vars['ref'] = (string) $vars['code'];
		}
		if ( empty( $vars['oid'] ) && ! empty( $vars['code'] ) && false !== strpos( self::template_for( $event ), '{oid}' ) ) {
			global $wpdb;
			$vars['oid'] = (string) (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s LIMIT 1', (string) $vars['code'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return $vars;
	}

	/**
	 * Best-effort deep link for an event.
	 *
	 * @param array<string,string> $vars Context (code, number, role, nurse_id…).
	 */
	public static function resolve_url( string $event, array $vars = array() ): string {
		$code   = isset( $vars['code'] ) ? (string) $vars['code'] : '';
		$number = isset( $vars['number'] ) ? (string) $vars['number'] : $code;
		$role   = isset( $vars['role'] ) ? (string) $vars['role'] : '';
		$nurse  = isset( $vars['nurse_id'] ) ? absint( $vars['nurse_id'] ) : 0;

		switch ( $event ) {
			case self::EVT_URGENT_ADMIN:
				if ( $code && class_exists( 'MNS_Admin_Menu' ) ) {
					return admin_url( 'admin.php?page=' . MNS_Admin_Menu::SLUG_MONITOR . '&s=' . rawurlencode( $code ) );
				}
				return class_exists( 'MNS_Admin_Menu' ) ? admin_url( 'admin.php?page=' . MNS_Admin_Menu::SLUG_MONITOR ) : admin_url();

			case self::EVT_NURSE_APPLY:
				return class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : home_url( '/' );

			case self::EVT_NURSE_APPLY_ADMIN:
				$uid = $nurse > 0 ? $nurse : ( isset( $vars['user_id'] ) ? absint( $vars['user_id'] ) : 0 );
				$q   = array( 'page' => 'mns-nurses', 'tab' => 'review' );
				if ( $uid ) {
					$q['mns_nurse'] = $uid;
				}
				return add_query_arg( $q, admin_url( 'admin.php' ) );

			case self::EVT_NURSE_APPROVED:
			case self::EVT_NURSE_ADDED:
			case self::EVT_NURSE_REJECTED:
				return class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : home_url( '/' );

			case self::EVT_ORDER_ASSIGNED:
				return self::patient_order_url( $code );

			case self::EVT_ORDER_ASSIGNED_NURSE:
				return self::nurse_order_url( $code );

			case self::EVT_ORDER_ASSIGNED_ADMIN:
			case self::EVT_ORDER_AUTO_ASSIGNED_ADMIN:
			case self::EVT_ORDER_CREATED_ADMIN:
				$oid = isset( $vars['oid'] ) ? absint( $vars['oid'] ) : 0;
				if ( $oid > 0 ) {
					return admin_url( 'admin.php?page=mns-monitor&action=view&id=' . $oid );
				}
				return class_exists( 'MNS_Admin_Menu' ) ? admin_url( 'admin.php?page=' . MNS_Admin_Menu::SLUG_MONITOR ) : admin_url();

			case self::EVT_ORDER_UNASSIGNED:
				return class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'orders' ) : home_url( '/' );

			case self::EVT_ORDER_CREATED:
			case self::EVT_SERVICE_ENDED:
			case self::EVT_ORDER_CANCELLED:
				return self::patient_order_url( $code );

			case self::EVT_INVOICE_ISSUED:
			case self::EVT_INVOICE_REMIND:
			case self::EVT_PAYMENT_OK:
				if ( $number && class_exists( 'MNS_Patient_Invoices' ) ) {
					return MNS_Patient_Invoices::view_url( $number );
				}
				return class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'invoices' ) : home_url( '/' );
		}

		return class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'dashboard' ) : home_url( '/' );
	}

	/**
	 * Shared assign-context vars (short values for Faraz limits).
	 *
	 * @param array<string,mixed> $order Order row.
	 * @return array{code:string,patient_name:string,date:string,shift:string}
	 */
	private static function order_context_vars( array $order ): array {
		$code = isset( $order['code'] ) ? (string) $order['code'] : '';
		$name = '';
		$pid  = isset( $order['patient_id'] ) ? (int) $order['patient_id'] : 0;
		if ( $pid > 0 ) {
			global $wpdb;
			$name = (string) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT name FROM ' . MNS_DB::table( 'patients' ) . ' WHERE id = %d LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					$pid
				)
			);
		}
		if ( '' === $name && ! empty( $order['account_user_id'] ) ) {
			$name = self::user_name( (int) $order['account_user_id'] );
		}
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 40 );
		} else {
			$name = substr( $name, 0, 40 );
		}

		$raw_date = isset( $order['service_date'] ) ? (string) $order['service_date'] : '';
		$date     = '';
		if ( '' !== $raw_date && class_exists( 'MNS_Format', true ) ) {
			$date = MNS_Format::jdate_short( $raw_date );
		}
		if ( '' === $date ) {
			$date = $raw_date;
		}

		$slot  = isset( $order['slot_id'] ) ? (string) $order['slot_id'] : '';
		$shift = '';
		if ( '' !== $slot && class_exists( 'MNS_Admin_Ui', true ) ) {
			$shift = MNS_Admin_Ui::slot_label( $slot );
		}
		if ( '' === $shift ) {
			$shift = $slot;
		}

		return array(
			'code'         => $code,
			'patient_name' => $name,
			'date'         => $date,
			'shift'        => $shift,
			'oid'          => isset( $order['id'] ) ? (string) (int) $order['id'] : '',
		);
	}

	private static function patient_order_url( string $code ): string {
		if ( '' === $code ) {
			return class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'orders' ) : home_url( '/' );
		}
		if ( class_exists( 'MNS_Patient_Invoices' ) ) {
			return MNS_Patient_Invoices::order_url( $code );
		}
		return add_query_arg( 'mns_order', rawurlencode( $code ), class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'patient', 'order-view' ) : home_url( '/' ) );
	}

	private static function nurse_order_url( string $code ): string {
		$base = class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'order-view' ) : home_url( '/' );
		if ( '' === $code ) {
			return class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'orders' ) : $base;
		}
		return add_query_arg( 'mns_order', rawurlencode( $code ), $base );
	}

	/**
	 * @param array<string,string> $vars Vars.
	 */
	private static function fill_template( string $template, array $vars ): string {
		if ( '' === trim( $template ) ) {
			return '';
		}
		$out = $template;
		foreach ( $vars as $k => $v ) {
			if ( 'role' === $k ) {
				continue;
			}
			$out = str_replace( array( '{' . $k . '}', '%' . $k . '%' ), (string) $v, $out );
		}
		return $out;
	}

	/**
	 * Resolve admin recipient phones from user IDs (preferred) or legacy raw mobiles.
	 *
	 * @return array<int,string>
	 */
	public static function admin_phones(): array {
		$list = MNS_Settings::get( 'sms_admins' );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$phones = array();
		foreach ( $list as $item ) {
			$raw = trim( (string) $item );
			if ( '' === $raw ) {
				continue;
			}
			if ( self::looks_like_mobile( $raw ) ) {
				$phones[] = $raw;
				continue;
			}
			$uid = absint( $raw );
			if ( ! $uid ) {
				continue;
			}
			$p = self::user_phone( $uid );
			if ( '' !== $p ) {
				$phones[] = $p;
			}
		}
		return array_values( array_unique( $phones ) );
	}

	private static function looks_like_mobile( string $raw ): bool {
		$digits = preg_replace( '/\D+/', '', $raw );
		if ( ! is_string( $digits ) ) {
			return false;
		}
		return (bool) preg_match( '/^(98|0)?9\d{9}$/', $digits );
	}

	private static function user_phone( int $user_id ): string {
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$p = \DrPlus\Utils\User::get_phone( $user_id );
			if ( is_string( $p ) && '' !== $p ) {
				return $p;
			}
		}
		foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $key ) {
			$v = get_user_meta( $user_id, $key, true );
			if ( is_string( $v ) && '' !== $v ) {
				return $v;
			}
		}
		return '';
	}

	private static function user_name( int $user_id ): string {
		$user = get_userdata( $user_id );
		return $user ? (string) $user->display_name : '';
	}
}
