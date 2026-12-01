<?php
/**
 * Thin wrapper over MNS_Time so the nursing test clock drives the club.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Clock {

	/** Unix timestamp (respects MNS test clock). */
	public static function now(): int {
		if ( class_exists( 'MNS_Time', false ) ) {
			return (int) MNS_Time::now();
		}
		return time();
	}

	/** UTC datetime string for DB. */
	public static function now_utc(): string {
		if ( class_exists( 'MNS_Time', false ) && is_callable( array( 'MNS_Time', 'now_utc' ) ) ) {
			return (string) MNS_Time::now_utc();
		}
		return gmdate( 'Y-m-d H:i:s', self::now() );
	}

	public static function tz(): string {
		return 'Asia/Tehran';
	}
}
