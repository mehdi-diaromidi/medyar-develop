<?php
/**
 * A place on the map (latitude, longitude) that the patient chose for a visit.
 *
 * Kept apart from the order's «essentials» (which admins and patients may rewrite) and without a schema change:
 *  - account: user meta MNS_Patients::META_GEO_POINT, beside the remembered province, city and address;
 *  - order:   one user-meta row of the account per order, stamped with the order code so a reused id never
 *             picks up an older order's place.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Geo_Point {

	public const ORDER_META = 'mns_order_geo_';

	/** A box around Iran. A point outside it is a wrong reading (often a VPN on a computer without GPS). */
	public const LAT_MIN = 24.0;
	public const LAT_MAX = 40.0;
	public const LNG_MIN = 43.9;
	public const LNG_MAX = 63.5;

	/**
	 * A usable point or null.
	 *
	 * @param mixed $raw array( 'lat' => …, 'lng' => … ).
	 * @return array{lat:float,lng:float}|null
	 */
	public static function clean( $raw ): ?array {
		if ( ! is_array( $raw ) || ! isset( $raw['lat'], $raw['lng'] ) || ! is_numeric( $raw['lat'] ) || ! is_numeric( $raw['lng'] ) ) {
			return null;
		}
		$lat = round( (float) $raw['lat'], 6 );
		$lng = round( (float) $raw['lng'], 6 );
		if ( ! is_finite( $lat ) || ! is_finite( $lng ) || $lat < self::LAT_MIN || $lat > self::LAT_MAX || $lng < self::LNG_MIN || $lng > self::LNG_MAX ) {
			return null;
		}
		return array(
			'lat' => $lat,
			'lng' => $lng,
		);
	}

	/** «35.700000,51.400000» (always a dot, whatever the server locale). */
	public static function pair( array $point ): string {
		return number_format( (float) $point['lat'], 6, '.', '' ) . ',' . number_format( (float) $point['lng'], 6, '.', '' );
	}

	/**
	 * Save (or, with null, remove) the place of one order.
	 *
	 * @param array<string,mixed>                $order Order row (id, code, account_user_id).
	 * @param array{lat:float,lng:float}|null $point Cleaned point.
	 */
	public static function set_order( array $order, ?array $point ): void {
		$account = (int) ( $order['account_user_id'] ?? 0 );
		$id      = (int) ( $order['id'] ?? 0 );
		if ( $account <= 0 || $id <= 0 ) {
			return;
		}
		if ( null === $point ) {
			delete_user_meta( $account, self::ORDER_META . $id );
			return;
		}
		update_user_meta( $account, self::ORDER_META . $id, (string) ( $order['code'] ?? '' ) . '|' . self::pair( $point ) );
	}

	/**
	 * @param array<string,mixed> $order Order row (id, code, account_user_id).
	 * @return array{lat:float,lng:float}|null
	 */
	public static function for_order( array $order ): ?array {
		$account = (int) ( $order['account_user_id'] ?? 0 );
		$id      = (int) ( $order['id'] ?? 0 );
		if ( $account <= 0 || $id <= 0 ) {
			return null;
		}
		$parts = explode( '|', (string) get_user_meta( $account, self::ORDER_META . $id, true ), 2 );
		if ( 2 !== count( $parts ) || $parts[0] !== (string) ( $order['code'] ?? '' ) ) {
			return null;
		}
		$pair = explode( ',', $parts[1] );
		return 2 === count( $pair ) ? self::clean( array( 'lat' => $pair[0], 'lng' => $pair[1] ) ) : null;
	}

	/**
	 * The map link of a visit: the chosen place when there is one, else a search for the written address.
	 *
	 * @param array{lat:float,lng:float}|null $point Point.
	 */
	public static function map_url( ?array $point, string $address = '' ): string {
		$query = null !== $point ? self::pair( $point ) : trim( $address );
		return '' === $query ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $query );
	}
}
