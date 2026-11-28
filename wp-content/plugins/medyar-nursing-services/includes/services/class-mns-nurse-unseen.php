<?php
/**
 * «New» visits of a nurse: assigned, not started, and whose page the nurse has not opened since that assignment.
 * Kept on the account as order id => assignment time, so an order given back and assigned again counts again.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Unseen {

	public const META = 'mns_nurse_seen_orders';

	/** @return array<int,array{id:string,code:string,assigned_at:string}> */
	private static function assigned( int $nurse_id ): array {
		global $wpdb;
		$alive = class_exists( 'MNS_Trash', true ) ? ' AND ' . MNS_Trash::alive_sql() : '';
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, code, assigned_at FROM ' . MNS_DB::table( 'orders' ) . " WHERE nurse_user_id = %d AND status = 'assigned'{$alive}", $nurse_id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/** @return array<int,string> */
	private static function seen( int $nurse_id ): array {
		$seen = get_user_meta( $nurse_id, self::META, true );
		return is_array( $seen ) ? $seen : array();
	}

	public static function count( int $nurse_id ): int {
		if ( $nurse_id <= 0 ) {
			return 0;
		}
		$seen = self::seen( $nurse_id );
		$new  = 0;
		foreach ( self::assigned( $nurse_id ) as $row ) {
			if ( ( $seen[ (int) $row['id'] ] ?? null ) !== (string) $row['assigned_at'] ) {
				++$new;
			}
		}
		return $new;
	}

	/** The nurse opened the page of this order. */
	public static function mark( int $nurse_id, string $code ): void {
		if ( $nurse_id <= 0 || '' === $code ) {
			return;
		}
		$seen = self::seen( $nurse_id );
		$keep = array(); // only orders that can still be new are remembered.
		foreach ( self::assigned( $nurse_id ) as $row ) {
			$id = (int) $row['id'];
			if ( (string) $row['code'] === $code ) {
				$keep[ $id ] = (string) $row['assigned_at'];
			} elseif ( isset( $seen[ $id ] ) ) {
				$keep[ $id ] = $seen[ $id ];
			}
		}
		if ( $keep !== $seen ) {
			update_user_meta( $nurse_id, self::META, $keep );
		}
	}
}
