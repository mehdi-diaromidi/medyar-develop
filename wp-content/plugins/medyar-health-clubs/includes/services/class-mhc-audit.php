<?php
/**
 * Audit log writer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Audit {

	/**
	 * @param string                   $action      Action key.
	 * @param string                   $object_type Object type.
	 * @param int                      $object_id   Object id.
	 * @param array<string,mixed>|null $before      Prior state.
	 * @param array<string,mixed>|null $after       New state.
	 * @return int Insert id.
	 */
	public static function log( string $action, string $object_type, int $object_id, $before = null, $after = null ): int {
		if ( ! MHC_Migrations::tables_ready() ) {
			return 0;
		}

		$action      = sanitize_key( $action );
		$object_type = sanitize_key( $object_type );
		if ( '' === $action || '' === $object_type ) {
			return 0;
		}

		global $wpdb;
		$table = MHC_DB::table( 'audit' );

		$ok = $wpdb->insert(
			$table,
			array(
				'actor_id'    => get_current_user_id(),
				'action'      => self::clip( $action, 48 ),
				'object_type' => self::clip( $object_type, 24 ),
				'object_id'   => max( 0, $object_id ),
				'before_json' => null === $before ? null : wp_json_encode( $before, JSON_UNESCAPED_UNICODE ),
				'after_json'  => null === $after ? null : wp_json_encode( $after, JSON_UNESCAPED_UNICODE ),
				'created_at'  => MHC_Clock::now_utc(),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	private static function clip( string $s, int $max ): string {
		return function_exists( 'mb_substr' ) ? (string) mb_substr( $s, 0, $max ) : substr( $s, 0, $max );
	}
}
