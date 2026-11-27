<?php
/**
 * Time helpers: UTC storage, Asia/Tehran service dates (T-0.5).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Time {

	public const TZ = 'Asia/Tehran';

	/** Seconds added to the real clock by the test clock (development hosts only, see MNS_Test_Clock). */
	public const OFFSET_OPTION = 'mns_test_clock_offset';

	public static function offset(): int {
		$offset = (int) get_option( self::OFFSET_OPTION, 0 );
		if ( 0 === $offset || ! class_exists( 'MNS_Test_Clock', true ) || ! MNS_Test_Clock::host_allowed() ) {
			return 0;
		}
		return $offset;
	}

	public static function set_offset( int $seconds ): void {
		if ( 0 === $seconds ) {
			delete_option( self::OFFSET_OPTION );
			return;
		}
		update_option( self::OFFSET_OPTION, $seconds, true );
	}

	/** «Now» for everything the nursing system decides or records. */
	public static function now(): int {
		return time() + self::offset();
	}

	/** «now» or «today» (midnight) in a time zone, following the same clock. */
	public static function dt( string $what, DateTimeZone $tz ): DateTimeImmutable {
		$d = ( new DateTimeImmutable( '@' . self::now() ) )->setTimezone( $tz );
		return 'today' === $what ? $d->setTime( 0, 0 ) : $d;
	}

	/**
	 * Current UTC datetime string for DB.
	 */
	public static function now_utc(): string {
		return gmdate( 'Y-m-d H:i:s', self::now() );
	}

	/**
	 * Today's service date in Asia/Tehran (Y-m-d).
	 */
	public static function today_tehran(): string {
		$tz = new DateTimeZone( self::TZ );
		$dt = self::dt( 'now', $tz );
		return $dt->format( 'Y-m-d' );
	}

	/**
	 * Unix timestamp for slot start on a service date (Tehran wall clock).
	 *
	 * @param string $date    Y-m-d (Tehran calendar day).
	 * @param string $slot_id Slot id from S-SLOTS.
	 */
	public static function slot_start_ts( string $date, string $slot_id ): int {
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		$start_hour = 0;
		foreach ( $slots as $slot ) {
			if ( is_array( $slot ) && isset( $slot['id'] ) && (string) $slot['id'] === $slot_id ) {
				$start_hour = isset( $slot['start_hour'] ) ? (int) $slot['start_hour'] : 0;
				break;
			}
		}
		$tz = new DateTimeZone( self::TZ );
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . ' ' . sprintf( '%02d:00:00', $start_hour ), $tz );
		if ( ! $dt ) {
			return 0;
		}
		return $dt->getTimestamp();
	}

	/**
	 * When a nurse may press «شروع خدمت»: from N minutes (S-START-BEFORE) before the slot until the end of
	 * that service day (Tehran). Returns [open_ts, close_ts]; [0, 0] when the date or slot is unknown.
	 *
	 * @return array{0:int,1:int}
	 */
	public static function start_window( string $date, string $slot_id ): array {
		$start = self::slot_start_ts( $date, $slot_id );
		if ( $start <= 0 ) {
			return array( 0, 0 );
		}
		$before = (int) MNS_Settings::get( 'start_before_minutes' );
		$before = max( 0, min( 240, $before ) );
		$end    = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . ' 23:59:59', new DateTimeZone( self::TZ ) );
		return array( $start - $before * MINUTE_IN_SECONDS, $end ? $end->getTimestamp() : $start + DAY_IN_SECONDS );
	}

	/** Whether «شروع خدمت» is allowed right now for this date/slot. */
	public static function can_start( string $date, string $slot_id ): bool {
		list( $open, $close ) = self::start_window( $date, $slot_id );
		$now = self::now();
		return $open > 0 && $now >= $open && $now <= $close;
	}

	/**
	 * Why «شروع خدمت» is locked, in words for the nurse; '' while it is allowed. «امروز» is said only when the
	 * button really opens today, otherwise the day itself is named.
	 *
	 * @param string $date     Y-m-d service day (Tehran).
	 * @param int    $start_ts Slot start, see slot_start_ts().
	 */
	public static function start_block_reason( string $date, int $start_ts ): string {
		$tz  = new DateTimeZone( self::TZ );
		$end = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . ' 23:59:59', $tz );
		if ( $start_ts <= 0 || ! $end ) {
			return 'زمان این سفارش مشخص نیست. با پشتیبانی تماس بگیرید.';
		}
		$now = self::now();
		if ( $now > $end->getTimestamp() ) {
			return 'زمان شروع این سفارش گذشته است. با پشتیبانی تماس بگیرید.';
		}
		$before = max( 0, min( 240, (int) MNS_Settings::get( 'start_before_minutes' ) ) );
		$open   = $start_ts - $before * MINUTE_IN_SECONDS;
		if ( $now >= $open ) {
			return '';
		}
		$opens = ( new DateTimeImmutable( '@' . $open ) )->setTimezone( $tz );
		$clock = MNS_Format::digits( $opens->format( 'H:i' ) );
		if ( $opens->format( 'Y-m-d' ) === self::today_tehran() ) {
			return sprintf( 'شروع از ساعت %s امروز ممکن است.', $clock );
		}
		return sprintf( 'شروع خدمت از %1$s، ساعت %2$s ممکن است.', MNS_Format::jdate( $opens->format( 'Y-m-d' ) . ' 12:00:00', false ), $clock );
	}

	/**
	 * The window has already begun (Tehran clock), so it can no longer be offered or booked.
	 */
	public static function slot_started( string $date, string $slot_id ): bool {
		$start = self::slot_start_ts( $date, $slot_id );
		return $start > 0 && $start <= self::now();
	}

	/**
	 * Weekday index for a Y-m-d in Tehran: 0=Saturday … 6=Friday.
	 */
	public static function weekday_tehran( string $date ): int {
		$tz = new DateTimeZone( self::TZ );
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d', $date, $tz );
		if ( ! $dt ) {
			return 0;
		}
		// PHP: 0=Sun … 6=Sat. Map to 0=Sat … 6=Fri.
		$php = (int) $dt->format( 'w' );
		return ( $php + 1 ) % 7;
	}

	/**
	 * Whether slot is closed per settings.
	 */
	public static function slot_known( string $slot_id ): bool {
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		foreach ( $slots as $slot ) {
			if ( is_array( $slot ) && isset( $slot['id'] ) && (string) $slot['id'] === $slot_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether slot is closed per settings.
	 */
	public static function slot_closed( string $slot_id ): bool {
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			return ( '0-4' === $slot_id );
		}
		foreach ( $slots as $slot ) {
			if ( is_array( $slot ) && isset( $slot['id'] ) && (string) $slot['id'] === $slot_id ) {
				return ! empty( $slot['closed'] );
			}
		}
		return false;
	}
}
