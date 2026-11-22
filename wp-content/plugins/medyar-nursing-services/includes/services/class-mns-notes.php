<?php
/**
 * Internal admin notes on order|nurse|patient (schema v5 / T-H.1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Notes {

	/**
	 * @param string $entity order|nurse|patient.
	 * @return int Insert id (0 on failure).
	 */
	public static function add( string $entity, int $entity_id, string $note, int $user_id = 0 ): int {
		if ( MNS_Migrations::current_version() < 5 || $entity_id <= 0 ) {
			return 0;
		}
		$entity = sanitize_key( $entity );
		if ( ! in_array( $entity, array( 'order', 'nurse', 'patient', 'invoice' ), true ) ) {
			return 0;
		}
		$note = sanitize_textarea_field( $note );
		$note = trim( $note );
		if ( '' === $note ) {
			return 0;
		}
		if ( $user_id <= 0 ) {
			$user_id = get_current_user_id();
		}

		global $wpdb;
		$ok = $wpdb->insert(
			MNS_DB::table( 'notes' ),
			array(
				'entity'     => $entity,
				'entity_id'  => $entity_id,
				'user_id'    => $user_id,
				'note'       => $note,
				'created_at' => class_exists( 'MNS_Time', true ) ? MNS_Time::now_utc() : gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%d', '%d', '%s', '%s' )
		);

		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function list( string $entity, int $entity_id, int $limit = 50 ): array {
		if ( MNS_Migrations::current_version() < 5 || $entity_id <= 0 ) {
			return array();
		}
		$entity = sanitize_key( $entity );
		$limit  = max( 1, min( 200, $limit ) );

		global $wpdb;
		$t    = MNS_DB::table( 'notes' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE entity = %s AND entity_id = %d ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$entity,
				$entity_id,
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}
}
