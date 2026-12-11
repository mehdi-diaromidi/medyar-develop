<?php
/**
 * Central doctor membership fields (D-01). Views and validation read this list.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Doctor_Fields {

	/**
	 * Scalar fields in form order. `new_row` starts a new `.mns-na__row`.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function form_fields(): array {
		return array(
			'first_name'  => array(
				'label'    => 'نام',
				'required' => true,
				'input'    => 'text',
				'max'      => 80,
				'icon'     => 'user',
				'new_row'  => true,
			),
			'last_name'   => array(
				'label'    => 'نام خانوادگی',
				'required' => true,
				'input'    => 'text',
				'max'      => 80,
				'icon'     => 'user',
			),
			'mobile'      => array(
				'label'    => 'شماره موبایل',
				'required' => false,
				'input'    => 'locked',
				'icon'     => 'phone',
				'new_row'  => true,
			),
			'national_id' => array(
				'label'    => 'کد ملی',
				'required' => true,
				'input'    => 'nid',
				'max'      => 10,
				'icon'     => 'id-card',
			),
			'mc_number'   => array(
				'label'    => 'شماره‌ی نظام پزشکی',
				'required' => true,
				'input'    => 'digits',
				'max'      => 10,
				'icon'     => 'license',
				'new_row'  => true,
			),
			'specialty'   => array(
				'label'    => 'تخصص',
				'required' => true,
				'input'    => 'specialty',
				'icon'     => 'cap',
			),
			'province'    => array(
				'label'    => 'استان',
				'required' => true,
				'input'    => 'province',
				'icon'     => 'map-pin',
				'new_row'  => true,
				'search'   => true,
			),
			'city_id'     => array(
				'label'    => 'شهر',
				'required' => true,
				'input'    => 'city',
				'icon'     => 'search',
				'search'   => true,
			),
			// Site-wide user meta «gender»: picks the male / female default avatar when there is no photo.
			'gender'      => array(
				'label'    => 'جنسیت',
				'required' => true,
				'input'    => 'gender',
				'icon'     => 'user',
				'new_row'  => true,
			),
			'address'     => array(
				'label'    => 'آدرس مطب',
				'required' => false,
				'input'    => 'text',
				'max'      => 500,
				'icon'     => 'building',
			),
		);
	}

	/**
	 * Document uploaders. Keys are stored in doctors.files JSON.
	 *
	 * @return array<string,array{label:string,required:bool,icon:string}>
	 */
	public static function files(): array {
		return array(
			'national_card'  => array(
				'label'    => 'کارت ملی',
				'required' => true,
				'icon'     => 'id-card',
			),
			'mc_card'        => array(
				'label'    => 'کارت نظام پزشکی',
				'required' => true,
				'icon'     => 'license',
			),
			'office_license' => array(
				'label'    => 'پروانه‌ی مطب',
				'required' => false,
				'icon'     => 'file-text',
			),
			'stamp'          => array(
				'label'    => 'تصویر مهر و امضا',
				'required' => false,
				'icon'     => 'edit',
			),
		);
	}

	/**
	 * @return array<int,string>
	 */
	public static function file_kinds(): array {
		return array_keys( self::files() );
	}

	/**
	 * Provinces from the nursing locations catalog (full Iran list, same JSON as the patient order).
	 *
	 * @return array<int,array{code:string,name:string}>
	 */
	public static function provinces(): array {
		$out = array();
		if ( ! class_exists( 'MNS_Locations', false ) ) {
			return $out;
		}
		$list = MNS_Locations::all_provinces();
		foreach ( $list as $p ) {
			if ( ! is_array( $p ) || empty( $p['code'] ) ) {
				continue;
			}
			$out[] = array(
				'code' => (string) $p['code'],
				'name' => (string) ( $p['name'] ?? $p['code'] ),
			);
		}
		if ( class_exists( 'Collator' ) ) {
			$collator = new Collator( 'fa' );
			usort(
				$out,
				static function ( $a, $b ) use ( $collator ) {
					return $collator->compare( (string) $a['name'], (string) $b['name'] );
				}
			);
		}
		return $out;
	}

	/**
	 * @return array{0:string,1:string} Province name, city name.
	 */
	public static function place_labels( string $province, string $city_id ): array {
		$province = strtoupper( $province );
		$prov     = $province;
		$city     = $city_id;
		if ( ! class_exists( 'MNS_Locations', false ) ) {
			return array( $prov, $city );
		}
		foreach ( MNS_Locations::all_provinces() as $p ) {
			if ( ! is_array( $p ) || strtoupper( (string) ( $p['code'] ?? '' ) ) !== $province ) {
				continue;
			}
			$prov   = (string) ( $p['name'] ?? $province );
			$cities = isset( $p['cities'] ) && is_array( $p['cities'] ) ? $p['cities'] : array();
			foreach ( $cities as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				if ( (string) ( $c['id'] ?? '' ) === (string) $city_id ) {
					$city = (string) ( $c['name'] ?? $city_id );
					break;
				}
			}
			break;
		}
		return array( $prov, $city );
	}

	/**
	 * Whether city_id belongs to the province in the nursing catalog.
	 */
	public static function city_in_province( string $province, string $city_id ): bool {
		if ( '' === $province || '' === $city_id || ! class_exists( 'MNS_Locations', false ) ) {
			return false;
		}
		$province = strtoupper( $province );
		foreach ( MNS_Locations::all_provinces() as $p ) {
			if ( ! is_array( $p ) || strtoupper( (string) ( $p['code'] ?? '' ) ) !== $province ) {
				continue;
			}
			foreach ( (array) ( $p['cities'] ?? array() ) as $c ) {
				if ( is_array( $c ) && ( (string) ( $c['id'] ?? '' ) === (string) $city_id || (string) ( $c['name'] ?? '' ) === (string) $city_id ) ) {
					return true;
				}
			}
			return false;
		}
		return false;
	}

	/**
	 * Resolve city display name from nursing locations catalog.
	 */
	public static function city_name( string $province, string $city_id ): string {
		if ( '' === $city_id ) {
			return '';
		}
		if ( ! class_exists( 'MNS_Locations', false ) ) {
			return $city_id;
		}
		$province = strtoupper( $province );
		foreach ( MNS_Locations::all_provinces() as $p ) {
			if ( ! is_array( $p ) ) {
				continue;
			}
			if ( '' !== $province && strtoupper( (string) ( $p['code'] ?? '' ) ) !== $province ) {
				continue;
			}
			foreach ( (array) ( $p['cities'] ?? array() ) as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				if ( (string) ( $c['id'] ?? '' ) === (string) $city_id || (string) ( $c['name'] ?? '' ) === (string) $city_id ) {
					return (string) ( $c['name'] ?? $city_id );
				}
			}
		}
		return $city_id;
	}

	/**
	 * Public URL of the nursing locations JSON (city dropdown).
	 */
	public static function locations_url(): string {
		$file = WP_PLUGIN_DIR . '/medyar-nursing-services/assets/data/iran-locations.json';
		$url  = plugins_url( 'medyar-nursing-services/assets/data/iran-locations.json' );
		if ( is_file( $file ) ) {
			$url = add_query_arg( 'v', (string) filemtime( $file ), $url );
		}
		return $url;
	}
}
