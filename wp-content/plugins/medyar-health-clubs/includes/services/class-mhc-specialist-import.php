<?php
/**
 * Doctors from the site's own specialists (dr-plus «متخصصان», table drplus_specialists).
 *
 * Reads what the specialist file has and turns it into the club's doctor fields. Missing or wrong
 * values are simply left empty: an import never fails because a specialist's file is incomplete.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Specialist_Import {

	/** Specialist document titles => club document kind. */
	private const DOCS = array(
		'کارت ملی'              => 'national_card',
		'کارت نظام پزشکی'       => 'mc_card',
		'پروانه مطب'            => 'office_license',
		'پروانه‌ی مطب'          => 'office_license',
		'مهر و امضا'            => 'stamp',
		'تصویر مهر و امضا'      => 'stamp',
	);

	/** Site speciality names that do not read like the club's list. */
	private const ALIASES = array(
		'پزشکعمومی'     => 'عمومی',
		'داخلی'         => 'داخلی',
		'اطفال'         => 'کودکان',
		'عفونی'         => 'بیماری‌های عفونی و گرمسیری',
		'پوستومو'       => 'پوست',
		'حلقوبینی'      => 'گوش، حلق و بینی',
		'گوشوحلق'       => 'گوش، حلق و بینی',
		'گوشحلقوبینی'   => 'گوش، حلق و بینی',
		'چشمپزشکی'      => 'چشم‌پزشکی',
		'مغزواعصاب'     => 'مغز و اعصاب (نورولوژی)',
		'نورولوژی'      => 'مغز و اعصاب (نورولوژی)',
		'کلیه'          => 'نفرولوژی (کلیه)',
		'نفرولوژی'      => 'نفرولوژی (کلیه)',
		'غدد'           => 'غدد درون‌ریز و متابولیسم',
		'روانپزشکی'     => 'روان‌پزشکی',
	);

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'drplus_specialists';
	}

	public static function available(): bool {
		global $wpdb;
		static $ok = null;
		if ( null === $ok ) {
			$ok = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) );
		}
		return $ok;
	}

	/** @return array<string,mixed>|null Raw specialist row of this account. */
	public static function row_of( int $user_id ): ?array {
		if ( $user_id < 1 || ! self::available() ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE user_id = %d LIMIT 1', $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Specialists that are not club doctors yet (a rejected club request counts as «not yet»).
	 *
	 * @return array<int,array{user_id:int,name:string,subtitle:string,specialty:string,status:string,phone:string,missing:array<int,string>}>
	 */
	public static function candidates(): array {
		if ( ! self::available() ) {
			return array();
		}
		global $wpdb;
		$doctors = MHC_DB::table( 'doctors' );
		$rows    = $wpdb->get_results( 'SELECT s.* FROM ' . self::table() . " s WHERE s.user_id > 0 AND NOT EXISTS ( SELECT 1 FROM {$doctors} d WHERE d.user_id = s.user_id AND d.status <> 'rejected' ) ORDER BY s.id DESC LIMIT 500", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out     = array();
		foreach ( (array) $rows as $row ) {
			$uid = (int) $row['user_id'];
			if ( ! get_userdata( $uid ) ) {
				continue;
			}
			$data  = self::prefill_from( $row );
			$out[] = array(
				'user_id'  => $uid,
				'name'     => trim( $data['first_name'] . ' ' . $data['last_name'] ),
				'subtitle' => sanitize_text_field( (string) $row['subtitle'] ),
				'specialty' => (string) $data['specialty'],
				'status'   => (string) $row['status'],
				'phone'    => self::phone_of( $uid ),
				'missing'  => MHC_Doctor_Applications::missing_labels( $data ),
			);
		}
		return $out;
	}

	/**
	 * Club doctor fields read from the specialist file of this account (empty values when unknown).
	 *
	 * @return array<string,mixed> first_name, last_name, gender, national_id, mc_number, specialty, province,
	 *                             city_id, address, docs (kind => attachment id).
	 */
	public static function prefill( int $user_id ): array {
		$row = self::row_of( $user_id );
		return $row ? self::prefill_from( $row ) : array();
	}

	/**
	 * @param array<string,mixed> $row Specialist row.
	 * @return array<string,mixed>
	 */
	private static function prefill_from( array $row ): array {
		$uid  = (int) $row['user_id'];
		$user = get_userdata( $uid );
		$strip = static function ( string $v ): string {
			return trim( (string) preg_replace( '/^\s*(دکتر|دکتـر|dr\.?)(\s+|$)/iu', '', $v ) );
		};
		$first = $user ? $strip( (string) $user->first_name ) : '';
		$last  = $user ? trim( (string) $user->last_name ) : '';
		if ( '' === $first || '' === $last ) {
			// «دکتر فریبا امیری» → فریبا / امیری.
			$full  = $strip( '' !== trim( (string) $row['name'] ) ? (string) $row['name'] : $first . ' ' . $last );
			$parts = preg_split( '/\s+/u', $full, 2 );
			$first = (string) ( $parts[0] ?? '' );
			$last  = (string) ( $parts[1] ?? '' );
		}

		$nid = self::digits( (string) get_user_meta( $uid, 'nid', true ) );
		if ( '' !== $nid && class_exists( 'MNS_Nurse_Applications', false ) && '' !== MNS_Nurse_Applications::national_id_error( $nid ) ) {
			$nid = '';
		}
		$mc = self::digits( (string) get_user_meta( $uid, 'specialist_code', true ) );
		if ( strlen( $mc ) < 4 || strlen( $mc ) > 10 ) {
			$mc = '';
		}
		$gender = (string) get_user_meta( $uid, 'gender', true );

		list( $province, $city, $address ) = self::place_of( $row );

		$docs = array();
		foreach ( (array) json_decode( (string) $row['documents'], true ) as $title => $att ) {
			$kind = self::DOCS[ trim( (string) $title ) ] ?? '';
			if ( '' !== $kind && absint( $att ) > 0 && ! isset( $docs[ $kind ] ) && get_attached_file( absint( $att ) ) ) {
				$docs[ $kind ] = absint( $att );
			}
		}

		return array(
			'first_name'  => $first,
			'last_name'   => $last,
			'gender'      => in_array( $gender, array( 'male', 'female' ), true ) ? $gender : '',
			'national_id' => $nid,
			'mc_number'   => $mc,
			'specialty'   => self::specialty_of( $uid, (string) $row['subtitle'] ),
			'province'    => $province,
			'city_id'     => $city,
			'address'     => $address,
			'docs'        => $docs,
		);
	}

	/** The club specialty that matches the specialist's specialities (or subtitle), or ''. */
	private static function specialty_of( int $user_id, string $subtitle ): string {
		global $wpdb;
		$names = array();
		$rel   = $wpdb->prefix . 'drplus_specialist_speciality_rel';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rel ) ) ) {
			$ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( "SELECT speciality_id FROM {$rel} WHERE user_id = %d", $user_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $ids as $id ) {
				$names[] = (string) get_the_title( $id );
			}
		}
		array_unshift( $names, $subtitle ); // the subtitle is the most exact («فوق تخصص نفرولوژی»).
		$allowed = MHC_Settings::specialties();
		$keyed   = array();
		foreach ( $allowed as $label ) {
			$core           = trim( (string) preg_replace( '/\s*\(.*\)\s*$/u', '', $label ) );
			$keyed[ $label ] = self::norm( $core );
		}
		// Longest club names first, so «جراحی قلب» wins over «قلب و عروق» inside «جراحی قلب و عروق».
		uasort( $keyed, static function ( $a, $b ) { return mb_strlen( $b ) <=> mb_strlen( $a ); } );
		foreach ( $names as $name ) {
			$n = self::norm( $name );
			if ( '' === $n ) {
				continue;
			}
			foreach ( self::ALIASES as $alias => $label ) {
				if ( ( $n === $alias || false !== mb_strpos( $n, $alias ) ) && in_array( $label, $allowed, true ) ) {
					foreach ( $keyed as $club => $core ) {
						if ( '' !== $core && mb_strlen( $core ) > mb_strlen( $alias ) && false !== mb_strpos( $n, $core ) ) {
							return $club;
						}
					}
					return $label;
				}
			}
			foreach ( $keyed as $club => $core ) {
				if ( '' !== $core && false !== mb_strpos( $n, $core ) ) {
					return $club;
				}
			}
		}
		return '';
	}

	/**
	 * Province code, city id and address from the main office (a custom office or a hospital).
	 *
	 * @param array<string,mixed> $row Specialist row.
	 * @return array{0:string,1:string,2:string}
	 */
	private static function place_of( array $row ): array {
		$offices = (array) json_decode( (string) $row['offices'], true );
		uasort(
			$offices,
			static function ( $a, $b ) {
				return (int) ! empty( $b['main'] ) <=> (int) ! empty( $a['main'] );
			}
		);
		foreach ( $offices as $office ) {
			if ( ! is_array( $office ) ) {
				continue;
			}
			$type = (string) ( $office['type'] ?? '' );
			if ( 'custom' === $type ) {
				$prov_term = get_term( absint( $office['province'] ?? 0 ) );
				$city_term = get_term( absint( $office['city'] ?? 0 ) );
				$found     = self::match_place( $prov_term && ! is_wp_error( $prov_term ) ? $prov_term->name : '', '', $city_term && ! is_wp_error( $city_term ) ? $city_term->name : '' );
				if ( '' !== $found[0] ) {
					return array( $found[0], $found[1], sanitize_text_field( (string) ( $office['address'] ?? '' ) ) );
				}
			} elseif ( 'hospital' === $type && absint( $office['id'] ?? 0 ) > 0 ) {
				$hid   = absint( $office['id'] );
				$found = self::match_place( '', (string) get_post_meta( $hid, '_province', true ), (string) get_post_meta( $hid, '_hospital_city', true ) );
				if ( '' !== $found[0] ) {
					$address = implode( '، ', array_filter( array( trim( (string) get_the_title( $hid ) ), trim( (string) get_post_meta( $hid, '_address', true ) ) ) ) );
					return array( $found[0], $found[1], sanitize_text_field( $address ) );
				}
			}
		}
		return array( '', '', '' );
	}

	/**
	 * @return array{0:string,1:string} Province code and city id from the nursing catalog ('' when not found).
	 */
	private static function match_place( string $province_name, string $province_code, string $city_name ): array {
		if ( ! class_exists( 'MNS_Locations', false ) ) {
			return array( '', '' );
		}
		$pn = self::norm( $province_name );
		$cn = self::norm( $city_name );
		foreach ( MNS_Locations::all_provinces() as $p ) {
			if ( ! is_array( $p ) ) {
				continue;
			}
			$code = strtoupper( (string) ( $p['code'] ?? '' ) );
			if ( ! ( ( '' !== $province_code && strtoupper( $province_code ) === $code ) || ( '' !== $pn && self::norm( (string) ( $p['name'] ?? '' ) ) === $pn ) ) ) {
				continue;
			}
			foreach ( (array) ( $p['cities'] ?? array() ) as $c ) {
				if ( is_array( $c ) && '' !== $cn && self::norm( (string) ( $c['name'] ?? '' ) ) === $cn ) {
					return array( $code, (string) $c['id'] );
				}
			}
			return array( $code, '' );
		}
		return array( '', '' );
	}

	/**
	 * Copy the specialist's document files into the club's private store.
	 *
	 * @param array<string,int> $docs Kind => attachment id.
	 * @return array<string,array<string,mixed>> Kind => stored meta (files that cannot be copied are skipped).
	 */
	public static function copy_docs( array $docs ): array {
		$out = array();
		foreach ( $docs as $kind => $att ) {
			$path = get_attached_file( (int) $att );
			if ( ! $path ) {
				continue;
			}
			try {
				$out[ $kind ] = MHC_Files::store_copy( $path, basename( $path ) );
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// A missing or unusable file is left out; the admin can upload it later.
			}
		}
		return $out;
	}

	public static function phone_of( int $user_id ): string {
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$phone = \DrPlus\Utils\User::get_phone( $user_id );
			if ( is_string( $phone ) && '' !== $phone ) {
				return $phone;
			}
		}
		foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $key ) {
			$value = get_user_meta( $user_id, $key, true );
			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	private static function digits( string $raw ): string {
		if ( class_exists( 'MNS_Format', false ) ) {
			$raw = MNS_Format::to_latin_digits( $raw );
		}
		return (string) preg_replace( '/\D+/', '', $raw );
	}

	/** Letters only, Arabic forms folded to Persian: for comparing names. */
	private static function norm( string $s ): string {
		$s = str_replace( array( 'ي', 'ك', 'ة', 'أ', 'إ', 'آ' ), array( 'ی', 'ک', 'ه', 'ا', 'ا', 'ا' ), $s );
		$s = (string) preg_replace( '/^\s*(متخصص|فوق\s*تخصص|دکترای|دکتر)\s+/u', '', $s );
		$s = (string) preg_replace( '/بیماری[\s\x{200C}]*(ها[ی]?)?/u', ' ', $s ); // «بیماری‌های…» hides «ریه» in its letters.
		return (string) preg_replace( '/[\s\x{200C}\x{200D}\-،,()]+/u', '', $s );
	}
}
