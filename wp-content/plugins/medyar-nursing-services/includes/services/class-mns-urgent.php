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

	/** User meta: hour ranges in which the nurse takes no urgent orders, every day ("HH:MM-HH:MM", owner 2026-12-02). */
	public const OFF_META = 'mns_urgent_off_ranges';

	/** Earlier meta (whole shifts); read once and turned into ranges. */
	private const OFF_SLOTS_META = 'mns_urgent_off_slots';

	/** At most this many ranges per nurse. */
	public const MAX_RANGES = 12;

	/** "HH:MM" (24:00 allowed as an end) to minutes, or -1. */
	private static function minutes( string $hhmm ): int {
		if ( ! preg_match( '/^(\d{1,2}):([0-5]\d)$/', trim( $hhmm ), $m ) ) {
			return -1;
		}
		$v = (int) $m[1] * 60 + (int) $m[2];
		return $v <= 24 * 60 ? $v : -1;
	}

	private static function hhmm( int $min ): string {
		return sprintf( '%02d:%02d', intdiv( $min, 60 ), $min % 60 );
	}

	/**
	 * Clean list: ranges past midnight split in two, overlapping or touching ranges merged, sorted.
	 *
	 * @param array<int,mixed> $list "HH:MM-HH:MM" strings or {from,to} arrays.
	 * @return array<int,array{from:string,to:string}>
	 */
	public static function normalize_ranges( array $list ): array {
		$pairs = array();
		foreach ( $list as $r ) {
			if ( is_array( $r ) ) {
				$f = self::minutes( (string) ( $r['from'] ?? '' ) );
				$t = self::minutes( (string) ( $r['to'] ?? '' ) );
			} else {
				$parts = explode( '-', (string) $r );
				$f     = self::minutes( (string) ( $parts[0] ?? '' ) );
				$t     = self::minutes( (string) ( $parts[1] ?? '' ) );
			}
			if ( $f < 0 || $t < 0 || $f === $t || $f >= 24 * 60 ) {
				continue;
			}
			if ( $t < $f ) {
				/* Past midnight (e.g. 22:00 → 06:00): two pieces, joined again by the panel. */
				$pairs[] = array( $f, 24 * 60 );
				if ( $t > 0 ) {
					$pairs[] = array( 0, $t );
				}
				continue;
			}
			$pairs[] = array( $f, $t );
		}
		usort(
			$pairs,
			static function ( $x, $y ) {
				return $x[0] <=> $y[0];
			}
		);
		$merged = array();
		foreach ( $pairs as $p ) {
			$n = count( $merged );
			if ( $n && $p[0] <= $merged[ $n - 1 ][1] ) {
				$merged[ $n - 1 ][1] = max( $merged[ $n - 1 ][1], $p[1] );
			} else {
				$merged[] = $p;
			}
		}
		$out = array();
		foreach ( array_slice( $merged, 0, self::MAX_RANGES ) as $p ) {
			$out[] = array( 'from' => self::hhmm( $p[0] ), 'to' => self::hhmm( $p[1] ) );
		}
		return $out;
	}

	/**
	 * The nurse's «no urgent orders» hour ranges.
	 *
	 * @return array<int,array{from:string,to:string}>
	 */
	public static function off_ranges( int $nurse_user_id ): array {
		$v = get_user_meta( $nurse_user_id, self::OFF_META, true );
		if ( is_array( $v ) ) {
			return self::normalize_ranges( $v );
		}
		/* Shifts saved by the first version of this tab become their hour ranges. */
		$old = get_user_meta( $nurse_user_id, self::OFF_SLOTS_META, true );
		if ( ! is_array( $old ) || ! $old ) {
			return array();
		}
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		$old  = array_map( 'strval', $old );
		$list = array();
		foreach ( $slots as $s ) {
			if ( is_array( $s ) && in_array( (string) ( $s['id'] ?? '' ), $old, true ) ) {
				$list[] = array(
					'from' => self::hhmm( (int) ( $s['start_hour'] ?? 0 ) * 60 ),
					'to'   => self::hhmm( (int) ( $s['end_hour'] ?? 0 ) * 60 ),
				);
			}
		}
		return self::normalize_ranges( $list );
	}

	/**
	 * Saves the ranges (cleaned and merged).
	 *
	 * @param array<int,mixed> $ranges Ranges.
	 * @return array<int,array{from:string,to:string}>
	 */
	public static function save_off_ranges( int $nurse_user_id, array $ranges ): array {
		$clean = self::normalize_ranges( $ranges );
		$store = array();
		foreach ( $clean as $r ) {
			$store[] = $r['from'] . '-' . $r['to'];
		}
		update_user_meta( $nurse_user_id, self::OFF_META, $store );
		delete_user_meta( $nurse_user_id, self::OFF_SLOTS_META );
		return $clean;
	}

	/** Whether the nurse takes an urgent order whose arrive-by time is this "HH:MM". */
	public static function nurse_takes( int $nurse_user_id, string $hhmm ): bool {
		$at = self::minutes( $hhmm );
		if ( $at < 0 ) {
			return true;
		}
		foreach ( self::off_ranges( $nurse_user_id ) as $r ) {
			if ( $at >= self::minutes( $r['from'] ) && $at < self::minutes( $r['to'] ) ) {
				return false;
			}
		}
		return true;
	}

	/** Eligibility scope key for an urgent order: its arrive-by time ('' when not urgent). */
	public static function scope_time( array $order ): string {
		return self::arrive_by( $order );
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
