<?php
/**
 * Invoice text messages: on issue, then reminders while unpaid. Both carry the payment link.
 *
 * Reminders: the n-th one is due `after_hours × n` after issue (setting «یادآوری فاکتور»), at most `count` times,
 * only between 9 and 21 Tehran time, and only for invoices issued after this feature was switched on,
 * so installing it never messages the owners of old invoices.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Invoice_Sms {

	public const CRON_HOOK    = 'mns_invoice_remind_sweep';
	public const SINCE_OPTION = 'mns_invoice_sms_since';
	private const DAY_FROM    = 9;
	private const DAY_TO      = 21;

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'sweep' ) );
		add_action( 'mns_invoice_issued', array( __CLASS__, 'on_issued' ), 10, 1 );
	}

	public static function ensure_scheduled(): void {
		if ( false === get_option( self::SINCE_OPTION, false ) ) {
			add_option( self::SINCE_OPTION, MNS_Time::now_utc(), '', false );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function on_issued( int $invoice_id ): void {
		// A message problem must never undo or hide an issued invoice.
		try {
			$invoice = self::invoice( $invoice_id );
			if ( $invoice && 'unpaid' === (string) $invoice['status'] ) {
				self::send( $invoice, MNS_Sms::EVT_INVOICE_ISSUED, 'mns:invoice_issued:' . $invoice_id );
			}
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'invoice_sms_failed', array( 'invoice_id' => $invoice_id, 'err' => $e->getMessage() ) );
		}
	}

	/**
	 * Sent again on the operator's request.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function resend( int $invoice_id ): array {
		$invoice = self::invoice( $invoice_id );
		if ( ! $invoice || 'unpaid' !== (string) $invoice['status'] ) {
			return array( 'ok' => false, 'message' => 'این فاکتور پرداخت‌نشده نیست.' );
		}
		if ( ! MNS_Settings::get( 'sms_enabled' ) ) {
			return array( 'ok' => false, 'message' => 'ارسال پیامک در تنظیمات خاموش است.' );
		}
		if ( ! self::has_text( MNS_Sms::EVT_INVOICE_ISSUED ) ) {
			return array( 'ok' => false, 'message' => 'متن یا پترن پیامک «صدور فاکتور» در تنظیمات پیامک وارد نشده است.' );
		}
		if ( '' === self::phone( $invoice ) ) {
			return array( 'ok' => false, 'message' => 'شماره‌ی موبایلی برای این بیمار ثبت نشده است.' );
		}
		if ( ! MNS_REST::rate_limit( 'invoice_resend_' . $invoice_id, 1, 60 ) ) {
			return array( 'ok' => false, 'message' => 'همین الان ارسال شده است. یک دقیقه بعد دوباره تلاش کنید.' );
		}
		if ( ! self::send( $invoice, MNS_Sms::EVT_INVOICE_ISSUED, 'mns:invoice_issued:' . $invoice_id . ':again:' . time() ) ) {
			return array( 'ok' => false, 'message' => 'پیامک در صف قرار نگرفت. صف پیامک مدیار را بررسی کنید.' );
		}
		return array( 'ok' => true, 'message' => 'پیامک در صف ارسال قرار گرفت.' );
	}

	public static function sweep(): void {
		$setting = (array) MNS_Settings::get( 'invoice_remind' );
		$hours   = (int) ( $setting['after_hours'] ?? 72 );
		$count   = (int) ( $setting['count'] ?? 2 );
		if ( $hours < 1 || $count < 1 || ! MNS_Settings::get( 'sms_enabled' ) || ! self::has_text( MNS_Sms::EVT_INVOICE_REMIND ) ) {
			return;
		}
		$hour = (int) MNS_Time::dt( 'now', new DateTimeZone( MNS_Time::TZ ) )->format( 'G' );
		if ( $hour < self::DAY_FROM || $hour >= self::DAY_TO ) {
			return;
		}
		$now   = (int) strtotime( MNS_Time::now_utc() . ' UTC' );
		$since = (string) get_option( self::SINCE_OPTION, MNS_Time::now_utc() );

		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . " WHERE status = 'unpaid' AND issued_at >= %s AND issued_at <= %s ORDER BY issued_at ASC LIMIT 300", // phpcs:ignore WordPress.DB.PreparedSQL
				$since,
				gmdate( 'Y-m-d H:i:s', $now - $hours * HOUR_IN_SECONDS )
			),
			ARRAY_A
		);
		foreach ( (array) $rows as $invoice ) {
			$meta = self::meta( $invoice );
			$sent = (int) ( $meta['reminders'] ?? 0 );
			if ( $sent >= $count ) {
				continue;
			}
			$due  = (int) strtotime( (string) $invoice['issued_at'] . ' UTC' ) + $hours * HOUR_IN_SECONDS * ( $sent + 1 );
			$last = (int) ( $meta['reminded_ts'] ?? 0 );
			// After an outage the missed ones are not sent in a burst.
			if ( $now < $due || ( $last && $now < $last + $hours * HOUR_IN_SECONDS ) ) {
				continue;
			}
			$id = (int) $invoice['id'];
			if ( self::send( $invoice, MNS_Sms::EVT_INVOICE_REMIND, 'mns:invoice_remind:' . $id . ':' . ( $sent + 1 ) ) ) {
				// Read again: the row may have changed while earlier messages were being queued.
				$fresh = self::invoice( $id );
				if ( $fresh ) {
					$meta                = self::meta( $fresh );
					$meta['reminders']   = $sent + 1;
					$meta['reminded_ts'] = $now;
					$wpdb->update( MNS_DB::table( 'invoices' ), array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
				}
			}
		}
	}

	/**
	 * @param array<string,mixed> $invoice Invoice row.
	 */
	private static function send( array $invoice, string $event, string $dedupe ): bool {
		$phone = self::phone( $invoice );
		if ( '' === $phone ) {
			MNS_Log::info( 'invoice_sms_no_phone', array( 'invoice_id' => (int) $invoice['id'] ) );
			return false;
		}
		$order = MNS_Order_Machine::get_order( (int) $invoice['order_id'] );
		return MNS_Sms::send(
			$event,
			$phone,
			array(
				'code'   => (string) ( $order['code'] ?? $invoice['number'] ),
				'amount' => (string) (int) $invoice['amount'],
				'role'   => 'patient',
				// The payment link needs no login; the text holds its fixed part and gets only the token.
				'token'  => MNS_Pay_Link::token( $invoice ),
				'url'    => MNS_Pay_Link::url( $invoice ), // for a text saved before the token existed.
			),
			$dedupe . ':' . $phone
		);
	}

	/** The account's mobile; for a phone order without one, the contact number of the order. */
	private static function phone( array $invoice ): string {
		$phone = '';
		$uid   = (int) $invoice['account_user_id'];
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$phone = (string) \DrPlus\Utils\User::get_phone( $uid );
		}
		foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $key ) {
			if ( '' === $phone ) {
				$phone = (string) get_user_meta( $uid, $key, true );
			}
		}
		if ( '' === $phone ) {
			$order = MNS_Order_Machine::get_order( (int) $invoice['order_id'] );
			$phone = (string) ( $order['contact_phone'] ?? '' );
		}
		return $phone;
	}

	private static function has_text( string $event ): bool {
		if ( '' !== trim( (string) MNS_Settings::get( 'sms_pattern_' . $event ) ) ) {
			return true;
		}
		if ( class_exists( 'MNS_Sms', true ) && '' !== trim( MNS_Sms::template_for( $event ) ) ) {
			return true;
		}
		return '' !== trim( (string) MNS_Settings::get( 'sms_template_' . $event ) );
	}

	/**
	 * @param array<string,mixed> $invoice Invoice row.
	 * @return array<string,mixed>
	 */
	private static function meta( array $invoice ): array {
		$meta = json_decode( (string) ( $invoice['meta'] ?? '' ), true );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function invoice( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', $id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}
}
