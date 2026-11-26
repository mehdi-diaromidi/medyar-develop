<?php
/**
 * SMS via medyar-sms-queue only (T-1.5 / 05 §4).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Sms {

	public const EVT_NURSE_APPLY      = 'nurse_apply';
	public const EVT_NURSE_APPROVED   = 'nurse_approved';
	public const EVT_NURSE_REJECTED   = 'nurse_rejected';
	public const EVT_ORDER_CREATED    = 'order_created';
	public const EVT_ORDER_ASSIGNED   = 'order_assigned';
	public const EVT_SERVICE_ENDED    = 'service_ended';
	public const EVT_URGENT_ADMIN     = 'urgent_admin';
	public const EVT_INVOICE_ISSUED   = 'invoice_issued';
	public const EVT_INVOICE_REMIND   = 'invoice_remind';
	public const EVT_PAYMENT_OK       = 'payment_ok';
	public const EVT_ORDER_UNASSIGNED = 'order_unassigned';
	public const EVT_ORDER_CANCELLED  = 'order_cancelled';

	/**
	 * Event catalog for admin SMS UI (T-K.3).
	 *
	 * @return array<string,array{title:string,audience:string,group:string,hint:string,vars:array<int,string>}>
	 */
	public static function events_catalog(): array {
		return array(
			self::EVT_URGENT_ADMIN     => array(
				'title'    => 'هشدار فوری ادمین',
				'audience' => 'ادمین',
				'group'    => 'admin',
				'hint'     => 'وقتی رویدادی فوری (مثل گزارش ناقص یا لغو بحرانی) برای مدیریت اعلام می‌شود. لینک: صفحهٔ سفارش‌ها در پیشخوان.',
				'vars'     => array( 'code', 'url' ),
			),
			self::EVT_NURSE_APPLY      => array(
				'title'    => 'ثبت درخواست عضویت پرستار',
				'audience' => 'پرستار / ادمین',
				'group'    => 'admin',
				'hint'     => 'برای پرستار متقاضی و ادمین‌های انتخاب‌شده ارسال می‌شود. لینک ادمین: بررسی درخواست؛ لینک پرستار: پنل.',
				'vars'     => array( 'name', 'url' ),
			),
			self::EVT_NURSE_APPROVED   => array(
				'title'    => 'تأیید عضویت پرستار',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی درخواست عضویت پرستار تأیید شود. لینک: داشبورد پنل پرستار.',
				'vars'     => array( 'name', 'url' ),
			),
			self::EVT_NURSE_REJECTED   => array(
				'title'    => 'رد عضویت پرستار',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی درخواست عضویت پرستار رد شود. لینک: پنل پرستار.',
				'vars'     => array( 'name', 'url' ),
			),
			self::EVT_ORDER_ASSIGNED   => array(
				'title'    => 'تخصیص پرستار',
				'audience' => 'بیمار / پرستار',
				'group'    => 'nurse',
				'hint'     => 'برای بیمار و پرستار تخصیص‌یافته هنگام assign/reassign. لینک: جزئیات همان سفارش.',
				'vars'     => array( 'code', 'url' ),
			),
			self::EVT_ORDER_UNASSIGNED => array(
				'title'    => 'لغو تخصیص پرستار',
				'audience' => 'پرستار',
				'group'    => 'nurse',
				'hint'     => 'وقتی تخصیص پرستار لغو شود (مثلاً با کنسل سفارش). لینک: فهرست سفارش‌های پرستار.',
				'vars'     => array( 'code', 'url' ),
			),
			self::EVT_ORDER_CREATED    => array(
				'title'    => 'ثبت سفارش',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'بعد از ثبت موفق سفارش برای بیمار. لینک: پیگیری سفارش.',
				'vars'     => array( 'code', 'url' ),
			),
			self::EVT_SERVICE_ENDED    => array(
				'title'    => 'پایان خدمت',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'وقتی خدمت توسط پرستار پایان یابد. لینک: جزئیات سفارش.',
				'vars'     => array( 'code', 'url' ),
			),
			self::EVT_INVOICE_ISSUED   => array(
				'title'    => 'صدور فاکتور',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'بعد از صدور فاکتور برای بیمار. لینک: مشاهده / پرداخت فاکتور.',
				'vars'     => array( 'code', 'amount', 'url' ),
			),
			self::EVT_INVOICE_REMIND   => array(
				'title'    => 'یادآوری پرداخت فاکتور',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'یادآوری خودکار پرداخت فاکتورهای باز. لینک: پرداخت فاکتور.',
				'vars'     => array( 'code', 'amount', 'url' ),
			),
			self::EVT_PAYMENT_OK       => array(
				'title'    => 'پرداخت موفق',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'بعد از پرداخت موفق فاکتور. لینک: مشاهده فاکتور.',
				'vars'     => array( 'code', 'amount', 'url' ),
			),
			self::EVT_ORDER_CANCELLED  => array(
				'title'    => 'لغو سفارش',
				'audience' => 'بیمار',
				'group'    => 'patient',
				'hint'     => 'وقتی سفارش توسط بیمار یا ادمین لغو شود. لینک: جزئیات سفارش.',
				'vars'     => array( 'code', 'url' ),
			),
		);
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
			if ( 'name' === $k ) {
				$vars[ $k ] = 'علی نمونه';
			} elseif ( 'amount' === $k ) {
				$vars[ $k ] = '1500000';
			} elseif ( 'url' === $k ) {
				$vars[ $k ] = self::resolve_url( $event, array( 'code' => 'MNS-1404-0001', 'number' => 'INV-1001', 'role' => 'patient' ) );
			} else {
				$vars[ $k ] = 'MNS-1404-0001';
			}
		}
		if ( empty( $vars['url'] ) ) {
			$vars['url'] = self::resolve_url( $event, $vars + array( 'role' => 'patient' ) );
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
		$template = trim( (string) MNS_Settings::get( 'sms_template_' . $event ) );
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
		add_action( 'mns_nurse_applied', array( __CLASS__, 'on_applied' ), 10, 2 );
		add_action( 'mns_nurse_approved', array( __CLASS__, 'on_approved' ), 10, 2 );
		add_action( 'mns_nurse_rejected', array( __CLASS__, 'on_rejected' ), 10, 3 );
		add_action( 'mns_order_transitioned', array( __CLASS__, 'on_order_transitioned' ), 10, 1 );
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

		if ( 'create' === $action && $phone ) {
			self::send(
				self::EVT_ORDER_CREATED,
				$phone,
				array(
					'code' => $code,
					'role' => 'patient',
					'url'  => self::patient_order_url( $code ),
				),
				'mns:order_created:' . $oid . ':' . $phone
			);
		}
		if ( ( 'assign' === $action || 'reassign' === $action ) && $phone ) {
			self::send(
				self::EVT_ORDER_ASSIGNED,
				$phone,
				array(
					'code' => $code,
					'role' => 'patient',
					'url'  => self::patient_order_url( $code ),
				),
				'mns:order_assigned:' . $oid . ':' . $action . ':' . $phone
			);
			if ( ! empty( $order['nurse_user_id'] ) ) {
				$nphone = self::user_phone( (int) $order['nurse_user_id'] );
				if ( $nphone ) {
					self::send(
						self::EVT_ORDER_ASSIGNED,
						$nphone,
						array(
							'code' => $code,
							'role' => 'nurse',
							'url'  => self::nurse_order_url( $code ),
						),
						'mns:order_assigned_nurse:' . $oid . ':' . $action . ':' . $nphone
					);
				}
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
				self::EVT_NURSE_APPLY,
				$admin_phone,
				array(
					'name' => $name,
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
			self::send(
				self::EVT_NURSE_APPROVED,
				$phone,
				array(
					'name' => self::user_name( $user_id ),
					'role' => 'nurse',
					'url'  => class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : '',
				),
				'mns:nurse_approved:' . $user_id . ':' . $phone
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
		$vars     = self::enrich_vars( $event, $vars );
		$pattern  = trim( (string) MNS_Settings::get( 'sms_pattern_' . $event ) );
		$template = (string) MNS_Settings::get( 'sms_template_' . $event );
		$body     = '';

		if ( '' === $pattern ) {
			$body = self::fill_template( $template, $vars );
			$body = self::ensure_url_in_body( $body, $template, $vars );
			if ( '' === trim( $body ) ) {
				MNS_Log::warn( 'pattern_missing', array( 'event' => $event, 'phone' => $phone ) );
				return false;
			}
		}

		if ( ! class_exists( 'MSQ_Client' ) || ! is_callable( array( 'MSQ_Client', 'is_ready' ) ) || ! MSQ_Client::is_ready() ) {
			MNS_Log::warn( 'msq_unavailable', array( 'event' => $event ) );
			return false;
		}

		// Internal-only keys must not go to Faraz pattern API.
		$out_vars = $vars;
		unset( $out_vars['role'] );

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
		return $vars;
	}

	/**
	 * If free-text template forgot {url}, append the link so the SMS still has it.
	 *
	 * @param array<string,string> $vars Vars.
	 */
	private static function ensure_url_in_body( string $body, string $template, array $vars ): string {
		$url = isset( $vars['url'] ) ? trim( (string) $vars['url'] ) : '';
		if ( '' === $url || '' === trim( $body ) ) {
			return $body;
		}
		if ( false !== strpos( $template, '{url}' ) || false !== strpos( $template, '%url%' ) ) {
			return $body;
		}
		if ( false !== strpos( $body, $url ) ) {
			return $body;
		}
		return rtrim( $body ) . "\n" . $url;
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
				if ( 'admin' === $role || $nurse > 0 ) {
					$uid = $nurse > 0 ? $nurse : ( isset( $vars['user_id'] ) ? absint( $vars['user_id'] ) : 0 );
					$q   = array( 'page' => 'mns-nurses', 'tab' => 'review' );
					if ( $uid ) {
						$q['mns_nurse'] = $uid;
					}
					return add_query_arg( $q, admin_url( 'admin.php' ) );
				}
				return class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : home_url( '/' );

			case self::EVT_NURSE_APPROVED:
			case self::EVT_NURSE_REJECTED:
				return class_exists( 'MNS_Pages' ) ? MNS_Pages::panel_url( 'nurse', 'dashboard' ) : home_url( '/' );

			case self::EVT_ORDER_ASSIGNED:
				if ( 'nurse' === $role ) {
					return self::nurse_order_url( $code );
				}
				return self::patient_order_url( $code );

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
	private static function admin_phones(): array {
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
