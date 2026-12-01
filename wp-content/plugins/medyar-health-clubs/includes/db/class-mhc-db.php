<?php
/**
 * Database helpers for MHC tables.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_DB {

	/**
	 * Short table names (without prefix / mhc_).
	 *
	 * @var array<int,string>
	 */
	public const TABLES = array(
		'doctors',
		'patients',
		'invites',
		'courses',
		'intakes',
		'slots',
		'prescriptions',
		'payments',
		'ratings',
		'earnings',
		'audit',
	);

	/** @var int */
	private static $tx_depth = 0;

	/**
	 * @param string $name Short name from TABLES.
	 * @throws \InvalidArgumentException When name is unknown.
	 */
	public static function table( string $name ): string {
		if ( ! in_array( $name, self::TABLES, true ) ) {
			throw new \InvalidArgumentException(
				sprintf( 'Unknown MHC table short name: %s', $name )
			);
		}
		global $wpdb;
		return $wpdb->prefix . 'mhc_' . $name;
	}

	public static function charset_collate(): string {
		global $wpdb;
		return $wpdb->get_charset_collate();
	}

	public static function in_tx(): bool {
		return self::$tx_depth > 0;
	}

	/**
	 * @param callable $fn Callback.
	 * @return mixed
	 * @throws \Throwable Re-throws after ROLLBACK.
	 */
	public static function tx( callable $fn ) {
		global $wpdb;

		self::$tx_depth++;
		$outer = ( 1 === self::$tx_depth );

		try {
			if ( $outer ) {
				$wpdb->query( 'START TRANSACTION' );
			}
			$result = call_user_func( $fn );
			if ( $outer ) {
				$wpdb->query( 'COMMIT' );
			}
			return $result;
		} catch ( \Throwable $e ) {
			if ( $outer ) {
				$wpdb->query( 'ROLLBACK' );
			}
			throw $e;
		} finally {
			self::$tx_depth--;
		}
	}

	/**
	 * @param string $table Short name.
	 * @param string $pk    id|user_id|course_id.
	 * @param int    $id    Value.
	 * @return array<string,mixed>|null
	 */
	public static function lock_row( string $table, string $pk, int $id ): ?array {
		if ( ! self::in_tx() ) {
			throw new \RuntimeException( 'lock_row requires an open transaction' );
		}
		$allowed = array( 'id', 'user_id', 'course_id' );
		if ( ! in_array( $pk, $allowed, true ) ) {
			throw new \InvalidArgumentException( 'Invalid lock PK' );
		}
		global $wpdb;
		$t = self::table( $table );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE {$pk} = %d FOR UPDATE", $id ),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}
}
