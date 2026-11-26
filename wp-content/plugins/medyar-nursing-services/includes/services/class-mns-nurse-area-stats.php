<?php
/**
 * How many active (approved) nurses cover each province, city and district.
 *
 * A nurse is counted once per area. «All cities of a province» (city_id 0) counts in every city and district of
 * that province; a city saved without districts (district_no 0) counts in every district of that city.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Area_Stats {

	/** Data from the database, summarised. */
	public static function load(): array {
		global $wpdb;
		$nurses  = MNS_DB::table( 'nurses' );
		$regions = MNS_DB::table( 'nurse_regions' );
		$rows    = $wpdb->get_results(
			"SELECT n.user_id AS nurse_id, n.gender, n.accepting, r.province_code, r.city_id, r.district_no
			FROM {$nurses} n INNER JOIN {$regions} r ON r.nurse_id = n.user_id
			WHERE n.status = 'approved'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return self::summarize( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Group region rows into sets of nurse ids.
	 *
	 * @param array<int,array<string,mixed>> $rows nurse_id, gender, accepting, province_code, city_id, district_no.
	 * @return array{nurses:array,provinces:array}
	 */
	public static function summarize( array $rows ): array {
		$nurses    = array();
		$provinces = array();
		foreach ( $rows as $r ) {
			$id = (int) ( $r['nurse_id'] ?? 0 );
			$p  = strtoupper( (string) ( $r['province_code'] ?? '' ) );
			if ( $id <= 0 || '' === $p ) {
				continue;
			}
			$city          = (int) ( $r['city_id'] ?? 0 );
			$district      = (int) ( $r['district_no'] ?? 0 );
			$nurses[ $id ] = array(
				'gender'    => (string) ( $r['gender'] ?? '' ),
				'accepting' => ! empty( $r['accepting'] ),
			);
			if ( ! isset( $provinces[ $p ] ) ) {
				$provinces[ $p ] = array(
					'any'    => array(),
					'whole'  => array(),
					'cities' => array(),
				);
			}
			$provinces[ $p ]['any'][ $id ] = true;
			if ( $city <= 0 ) {
				$provinces[ $p ]['whole'][ $id ] = true;
				continue;
			}
			if ( ! isset( $provinces[ $p ]['cities'][ $city ] ) ) {
				$provinces[ $p ]['cities'][ $city ] = array(
					'any'       => array(),
					'whole'     => array(),
					'districts' => array(),
				);
			}
			$provinces[ $p ]['cities'][ $city ]['any'][ $id ] = true;
			if ( $district > 0 ) {
				$provinces[ $p ]['cities'][ $city ]['districts'][ $district ][ $id ] = true;
			} else {
				$provinces[ $p ]['cities'][ $city ]['whole'][ $id ] = true;
			}
		}
		return array(
			'nurses'    => $nurses,
			'provinces' => $provinces,
		);
	}

	/** Nurse set covering any part of a province. */
	public static function province_set( array $data, string $prov ): array {
		return $data['provinces'][ $prov ]['any'] ?? array();
	}

	/** Nurse set covering a city (its own selections plus whole-province ones). */
	public static function city_set( array $data, string $prov, int $city ): array {
		$p = $data['provinces'][ $prov ] ?? array();
		return ( $p['cities'][ $city ]['any'] ?? array() ) + ( $p['whole'] ?? array() );
	}

	/** Nurse set covering one district. */
	public static function district_set( array $data, string $prov, int $city, int $district ): array {
		$p = $data['provinces'][ $prov ] ?? array();
		$c = $p['cities'][ $city ] ?? array();
		return ( $c['districts'][ $district ] ?? array() ) + ( $c['whole'] ?? array() ) + ( $p['whole'] ?? array() );
	}

	/**
	 * @param array<int,mixed> $set Nurse ids as keys.
	 * @return array{active:int,accepting:int,female:int,male:int}
	 */
	public static function count( array $data, array $set ): array {
		$out = array(
			'active'    => 0,
			'accepting' => 0,
			'female'    => 0,
			'male'      => 0,
		);
		foreach ( array_keys( $set ) as $id ) {
			$n = $data['nurses'][ $id ] ?? null;
			if ( ! $n ) {
				continue;
			}
			++$out['active'];
			if ( $n['accepting'] ) {
				++$out['accepting'];
			}
			if ( 'female' === $n['gender'] || 'male' === $n['gender'] ) {
				++$out[ $n['gender'] ];
			}
		}
		return $out;
	}
}
