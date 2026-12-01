<?php
/**
 * Urgent orders (owner, 2026-12-01).
 *
 * The patient's new-order form starts on «فوری»: no date or shift, only «the nurse should arrive by HH:MM» today.
 * «زمان‌بندی» switches to the usual date + shift. An urgent order is saved for today, in the shift that holds the
 * current time (so the nurse may start on arrival), with urgent_flag = 1; it is never assigned automatically (the admin picks the nurse), whatever
 * the assignment setting says. The time sits in the order's essentials under KEY.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Urgent {

	/** essentials key of the arrive-by time ("HH:MM", Tehran). */
	public const KEY = 'urgent_arrive_by';

	/** The earliest arrive-by time is this many minutes from now. */
	public const LEAD_MIN = 60;

	/** Choices are offered every STEP_MIN minutes. */
	public const STEP_MIN = 30;

	/** Minutes since Tehran midnight, now (follows the test clock). */
	public static function now_minutes(): int {
		$dt = MNS_Time::dt( 'now', new DateTimeZone( MNS_Time::TZ ) );
		return (int) $dt->format( 'G' ) * 60 + (int) $dt->format( 'i' );
	}

	/**
	 * Arrive-by choices for today: from now + LEAD_MIN (rounded up to STEP_MIN) to 23:30.
	 *
	 * @return string[] "HH:MM" values.
	 */
	public static function options(): array {
		$from = self::now_minutes() + self::LEAD_MIN;
		$from = (int) ( ceil( $from / self::STEP_MIN ) * self::STEP_MIN );
		$out  = array();
		for ( $m = $from; $m <= 23 * 60 + 30; $m += self::STEP_MIN ) {
			$out[] = sprintf( '%02d:%02d', intdiv( $m, 60 ), $m % 60 );
		}
		return $out;
	}

	/** Whether "HH:MM" is a time a patient may still pick now (a few minutes of grace for a slow form). */
	public static function valid( string $hhmm ): bool {
		if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m ) ) {
			return false;
		}
		$min = (int) $m[1] * 60 + (int) $m[2];
		return $min >= self::now_minutes() + self::LEAD_MIN - 10;
	}

	/** The shift (slot id) that holds this time; the first shift when none does. */
	public static function slot_for( string $hhmm ): string {
		$hour  = (int) substr( $hhmm, 0, 2 );
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		$first = '';
		foreach ( $slots as $s ) {
			if ( ! is_array( $s ) || empty( $s['id'] ) ) {
				continue;
			}
			if ( '' === $first ) {
				$first = (string) $s['id'];
			}
			if ( $hour >= (int) ( $s['start_hour'] ?? 0 ) && $hour < (int) ( $s['end_hour'] ?? 0 ) ) {
				return (string) $s['id'];
			}
		}
		return '' !== $first ? $first : '8-12';
	}

	/** The shift running now (Tehran): urgent orders are saved in it, so «شروع خدمت» is open at once. */
	public static function current_slot(): string {
		$m = self::now_minutes();
		return self::slot_for( sprintf( '%02d:%02d', intdiv( $m, 60 ), $m % 60 ) );
	}

	/** Arrive-by time of an order ("HH:MM"), or '' when it is not urgent. */
	public static function arrive_by( array $order ): string {
		if ( empty( $order['urgent_flag'] ) ) {
			return '';
		}
		$ess = $order['essentials'] ?? array();
		if ( is_string( $ess ) ) {
			$ess = json_decode( $ess, true );
		}
		$v = is_array( $ess ) ? (string) ( $ess[ self::KEY ] ?? '' ) : '';
		return preg_match( '/^\d{2}:\d{2}$/', $v ) ? $v : '';
	}

	/** User meta: shifts in which the nurse takes no urgent orders (owner, 2026-12-02; every day). */
	public const OFF_META = 'mns_urgent_off_slots';

	/** Open shift ids in settings order. */
	public static function slot_ids(): array {
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		$out = array();
		foreach ( $slots as $s ) {
			if ( is_array( $s ) && ! empty( $s['id'] ) && empty( $s['closed'] ) ) {
				$out[] = (string) $s['id'];
			}
		}
		return $out;
	}

	/** Shifts in which this nurse takes no urgent orders. */
	public static function off_slots( int $nurse_user_id ): array {
		$v = get_user_meta( $nurse_user_id, self::OFF_META, true );
		if ( ! is_array( $v ) ) {
			return array();
		}
		return array_values( array_intersect( self::slot_ids(), array_map( 'strval', $v ) ) );
	}

	/**
	 * Saves the nurse's «no urgent orders» shifts; unknown ids are dropped.
	 *
	 * @param string[] $ids Slot ids.
	 * @return string[] Saved ids in settings order.
	 */
	public static function save_off_slots( int $nurse_user_id, array $ids ): array {
		$ids = array_values( array_intersect( self::slot_ids(), array_map( 'strval', $ids ) ) );
		if ( $ids ) {
			update_user_meta( $nurse_user_id, self::OFF_META, $ids );
		} else {
			delete_user_meta( $nurse_user_id, self::OFF_META );
		}
		return $ids;
	}

	/** Whether the nurse takes urgent orders whose arrive-by time falls in this shift. */
	public static function nurse_takes( int $nurse_user_id, string $slot_id ): bool {
		return '' === $slot_id || ! in_array( $slot_id, self::off_slots( $nurse_user_id ), true );
	}

	/** Eligibility scope key for an urgent order: the shift of its arrive-by time ('' when not urgent). */
	public static function scope_slot( array $order ): string {
		$t = self::arrive_by( $order );
		if ( '' !== $t ) {
			return self::slot_for( $t );
		}
		return empty( $order['urgent_flag'] ) ? '' : self::current_slot();
	}

	/** «فوری · رسیدن تا ساعت ۱۴:۳۰» for an urgent order, '' otherwise. */
	public static function label( array $order ): string {
		if ( empty( $order['urgent_flag'] ) ) {
			return '';
		}
		$t = self::arrive_by( $order );
		return '' !== $t ? 'فوری · رسیدن تا ساعت ' . MNS_Format::digits( $t ) : 'فوری';
	}
}
