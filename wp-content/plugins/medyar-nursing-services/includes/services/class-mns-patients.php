<?php
/**
 * Patient profiles for an account (R-PAT-1 / T-3.2).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Patients {

	public const META_GEO_PROV = 'mns_geo_prov';
	public const META_GEO_CITY = 'mns_geo_city_id';
	public const META_GEO_AREA = 'mns_geo_area';
	public const META_GEO_ADDRESS = 'mns_geo_address';
	/** The place chosen on the map: array( lat, lng, city_id ). */
	public const META_GEO_POINT = 'mns_geo_point';
	/** Account meta: patient id => array( phone, call ) — a patient's own number and «call this number about the order». */
	public const META_CONTACTS = 'mns_patient_contacts';

	/**
	 * Last order location for the account (province / city / district label).
	 *
	 * @return array{prov:string,city_id:string,area:string}
	 */
	public static function get_saved_geo( int $owner_user_id ): array {
		if ( $owner_user_id <= 0 ) {
			return array(
				'prov'    => '',
				'city_id' => '',
				'area'    => '',
				'address' => '',
				'lat'     => '',
				'lng'     => '',
			);
		}
		$saved = array(
			'prov'    => strtoupper( sanitize_text_field( (string) get_user_meta( $owner_user_id, self::META_GEO_PROV, true ) ) ),
			'city_id' => (string) absint( get_user_meta( $owner_user_id, self::META_GEO_CITY, true ) ),
			'area'    => sanitize_text_field( (string) get_user_meta( $owner_user_id, self::META_GEO_AREA, true ) ),
			'address' => sanitize_textarea_field( (string) get_user_meta( $owner_user_id, self::META_GEO_ADDRESS, true ) ),
		);
		// The place belongs to one city: it is only offered together with that city.
		$stored = get_user_meta( $owner_user_id, self::META_GEO_POINT, true );
		$point  = MNS_Geo_Point::clean( $stored );
		$mine   = $point && (string) absint( $stored['city_id'] ?? 0 ) === $saved['city_id'];
		return $saved + array(
			'lat' => $mine ? (string) $point['lat'] : '',
			'lng' => $mine ? (string) $point['lng'] : '',
		);
	}

	/**
	 * Persist account geo so the next order wizard can prefill.
	 *
	 * @param array{lat:float,lng:float}|null|false $point A cleaned place to remember; null to forget it; false when
	 *        nothing was said about it — it then stays only while the city and the written address stay the same.
	 */
	public static function save_geo( int $owner_user_id, string $prov, int $city_id, string $area = '', string $address = '', $point = false ): void {
		if ( $owner_user_id <= 0 ) {
			return;
		}
		$prov = strtoupper( sanitize_text_field( $prov ) );
		$area = sanitize_text_field( $area );
		$area = function_exists( 'mb_substr' ) ? mb_substr( $area, 0, 80 ) : substr( $area, 0, 80 );
		if ( '' === $prov || $city_id <= 0 ) {
			return;
		}
		$before  = self::get_saved_geo( $owner_user_id );
		$written = trim( sanitize_textarea_field( $address ) );
		if ( is_array( $point ) ) {
			update_user_meta( $owner_user_id, self::META_GEO_POINT, array( 'lat' => $point['lat'], 'lng' => $point['lng'], 'city_id' => $city_id ) );
		} elseif ( null === $point || (string) $city_id !== $before['city_id'] || ( '' !== $written && '' !== $before['address'] && $written !== $before['address'] ) ) {
			// Never route a nurse to the place of another address.
			delete_user_meta( $owner_user_id, self::META_GEO_POINT );
		}
		update_user_meta( $owner_user_id, self::META_GEO_PROV, $prov );
		update_user_meta( $owner_user_id, self::META_GEO_CITY, (string) $city_id );
		update_user_meta( $owner_user_id, self::META_GEO_AREA, $area );
		$address = trim( sanitize_textarea_field( $address ) );
		if ( '' !== $address ) { // An empty value never wipes a remembered address.
			update_user_meta( $owner_user_id, self::META_GEO_ADDRESS, function_exists( 'mb_substr' ) ? mb_substr( $address, 0, 500 ) : substr( $address, 0, 500 ) );
		}
	}

	/**
	 * Ensure "خودم" row exists for owner (R-PAT-1).
	 *
	 * @return array<string,mixed>
	 */
	public static function ensure_self( int $owner_user_id ): array {
		global $wpdb;
		$table = MNS_DB::table( 'patients' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE owner_user_id = %d AND kind = 'self' AND deleted_at IS NULL LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$owner_user_id
			),
			ARRAY_A
		);
		if ( is_array( $row ) ) {
			return self::normalize( $row );
		}

		$lock_name = 'mns_self_' . $owner_user_id;
		$lock_ok   = false;
		try {
			$got     = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) );
			$lock_ok = ( '1' === (string) $got || 1 === (int) $got );
			$row     = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE owner_user_id = %d AND kind = 'self' AND deleted_at IS NULL LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$owner_user_id
				),
				ARRAY_A
			);
			if ( is_array( $row ) ) {
				return self::normalize( $row );
			}
			$user = get_userdata( $owner_user_id );
			$name = $user ? trim( $user->first_name . ' ' . $user->last_name ) : '';
			if ( '' === $name && $user ) {
				$name = $user->display_name;
			}
			if ( '' === $name ) {
				$name = 'خودم';
			}
			$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 100 ) : substr( $name, 0, 100 );
			$ins  = $wpdb->insert(
				$table,
				array(
					'owner_user_id' => $owner_user_id,
					'kind'          => 'self',
					'name'          => $name,
					'age_group'     => 'adult',
					'gender'        => '',
					'created_at'    => MNS_Time::now_utc(),
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s' )
			);
			if ( false === $ins ) {
				throw MNS_Error::server( 'ساخت پروفایل خودم ناموفق بود.' );
			}
			return self::get_owned( (int) $wpdb->insert_id, $owner_user_id );
		} finally {
			if ( $lock_ok ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
			}
		}
	}

	/** The account has no first name or no last name yet. */
	public static function needs_account_name( int $user_id ): bool {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;
		return $user && ( '' === trim( (string) $user->first_name ) || '' === trim( (string) $user->last_name ) );
	}

	/**
	 * Before an order for «myself» is saved: an account without a name must send one. It becomes the WordPress
	 * first name, last name and display name, and the name of the «myself» patient.
	 *
	 * @param array<string,mixed> $params Order request.
	 * @throws MNS_Error When a name is missing.
	 */
	public static function take_account_name( int $user_id, array $params ): void {
		if ( ! self::needs_account_name( $user_id ) ) {
			return;
		}
		$self = self::ensure_self( $user_id );
		if ( (int) ( $params['patient_id'] ?? 0 ) !== (int) $self['id'] ) {
			return;
		}
		$clean = array();
		foreach ( array(
			'account_first_name' => 'نام خود را وارد کنید.',
			'account_last_name'  => 'نام خانوادگی خود را وارد کنید.',
		) as $key => $message ) {
			$value = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) ( $params[ $key ] ?? '' ) ) ) );
			$value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 60 ) : substr( $value, 0, 60 );
			if ( '' === $value ) {
				throw MNS_Error::validation( $message, $key );
			}
			$clean[ $key ] = $value;
		}
		$full   = $clean['account_first_name'] . ' ' . $clean['account_last_name'];
		$result = wp_update_user(
			array(
				'ID'           => $user_id,
				'first_name'   => $clean['account_first_name'],
				'last_name'    => $clean['account_last_name'],
				'display_name' => $full,
			)
		);
		if ( is_wp_error( $result ) ) {
			throw MNS_Error::server( 'ذخیره‌ی نام ممکن نشد. دوباره تلاش کنید.' );
		}
		self::update( (int) $self['id'], $user_id, array( 'name' => $full ) );
	}

	/** Account meta: patient id => the details of «کاربران من» that have no database column. */
	public const META_PROFILES = 'mns_patient_profiles';

	public const RELATIONS = array(
		'self'   => 'خودم',
		'father' => 'پدر',
		'mother' => 'مادر',
		'spouse' => 'همسر',
		'child'  => 'فرزند',
		'other'  => 'سایر',
	);

	public const CONDITIONS = array(
		'diabetes'     => 'دیابت',
		'hypertension' => 'فشار خون',
		'heart'        => 'بیماری قلبی',
		'kidney'       => 'بیماری کلیوی',
		'respiratory'  => 'آسم و تنفسی',
		'epilepsy'     => 'صرع',
		'bleeding'     => 'رقیق‌کننده‌ی خون یا اختلال انعقاد',
		'pregnancy'    => 'بارداری',
	);

	public const MOBILITY = array(
		'assisted'  => 'نیازمند کمک',
		'bedridden' => 'زمین‌گیر',
	);

	/**
	 * The two parts of a person's name. The saved parts are used while they still make up the current name (an order
	 * form or support may have renamed the person); otherwise the first word is the first name, the rest the family name.
	 *
	 * @param array<string,mixed> $profile Saved profile.
	 * @return array{0:string,1:string}
	 */
	public static function name_parts( string $name, array $profile = array() ): array {
		$first = (string) ( $profile['first_name'] ?? '' );
		$last  = (string) ( $profile['last_name'] ?? '' );
		if ( '' !== $first && trim( $first . ' ' . $last ) === trim( $name ) ) {
			return array( $first, $last );
		}
		$split = preg_split( '/\s+/u', trim( $name ), 2 );
		return array( (string) ( $split[0] ?? '' ), (string) ( $split[1] ?? '' ) );
	}

	/** @return array<string,mixed> relation, age, conditions, conditions_other, allergy, allergy_detail, mobility, medications. */
	public static function profile( int $owner_user_id, int $patient_id ): array {
		$all = get_user_meta( $owner_user_id, self::META_PROFILES, true );
		return is_array( $all ) && isset( $all[ $patient_id ] ) && is_array( $all[ $patient_id ] ) ? $all[ $patient_id ] : array();
	}

	/**
	 * Save the whole «add / edit user» form.
	 *
	 * @param array<string,mixed> $data Form values.
	 * @return array<string,mixed> Patient row.
	 * @throws MNS_Error On validation.
	 */
	public static function save_from_form( int $owner_user_id, int $id, array $data ): array {
		$current = $id ? self::get_owned( $id, $owner_user_id ) : null;
		$is_self = $current && 'self' === $current['kind'];

		$text = static function ( string $key, int $max ) use ( $data ): string {
			$v = trim( sanitize_text_field( (string) ( $data[ $key ] ?? '' ) ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
		};
		// Two fields; the patients table keeps the joined «name», the parts live with the other profile details.
		$first = $text( 'first_name', 50 );
		if ( '' === $first ) {
			throw MNS_Error::validation( 'نام را وارد کنید.', 'first_name' );
		}
		$last = $text( 'last_name', 49 );
		if ( '' === $last ) {
			throw MNS_Error::validation( 'نام خانوادگی را وارد کنید.', 'last_name' );
		}
		$name = $first . ' ' . $last;
		$age_raw = trim( MNS_Format::to_latin_digits( (string) ( $data['age'] ?? '' ) ) );
		if ( ! preg_match( '/^\d{1,3}$/', $age_raw ) || (int) $age_raw > 120 ) {
			throw MNS_Error::validation( 'سن را بین ۰ تا ۱۲۰ وارد کنید.', 'age' );
		}
		$age    = (int) $age_raw;
		$gender = sanitize_key( (string) ( $data['gender'] ?? '' ) );
		if ( ! in_array( $gender, array( 'female', 'male' ), true ) ) {
			throw MNS_Error::validation( 'جنسیت را انتخاب کنید.', 'gender' );
		}
		$relation = sanitize_key( (string) ( $data['relation'] ?? '' ) );
		if ( $is_self ) {
			$relation = 'self';
		} elseif ( 'self' === $relation || ! isset( self::RELATIONS[ $relation ] ) ) {
			throw MNS_Error::validation( 'نسبت را انتخاب کنید.', 'relation' );
		}
		$relation_other = 'other' === $relation ? $text( 'relation_other', 40 ) : '';
		if ( 'other' === $relation && '' === $relation_other ) {
			throw MNS_Error::validation( 'نسبت را بنویسید.', 'relation_other' );
		}
		$contact = self::clean_contact( $data );

		$allergy  = sanitize_key( (string) ( $data['allergy'] ?? 'no' ) );
		$mobility = sanitize_key( (string) ( $data['mobility'] ?? 'independent' ) );
		$profile  = array(
			'first_name'       => $first,
			'last_name'        => $last,
			'relation'         => $relation,
			'relation_other'   => $relation_other,
			'age'              => $age,
			'conditions'       => array_values( array_intersect( array_map( 'sanitize_key', (array) ( $data['conditions'] ?? array() ) ), array_keys( self::CONDITIONS ) ) ),
			'conditions_other' => $text( 'conditions_other', 120 ),
			'allergy'          => in_array( $allergy, array( 'no', 'yes', 'unknown' ), true ) ? $allergy : 'no',
			'allergy_detail'   => 'yes' === $allergy ? $text( 'allergy_detail', 120 ) : '',
			'mobility'         => in_array( $mobility, array( 'independent', 'assisted', 'bedridden' ), true ) ? $mobility : 'independent',
			'medications'      => $text( 'medications', 200 ),
		);
		$row = array(
			'name'      => $name,
			'gender'    => $gender,
			'age_group' => $age < 2 ? 'infant' : ( $age < 13 ? 'child' : ( $age < 60 ? 'adult' : 'elder' ) ),
		);
		if ( $id ) {
			self::update( $id, $owner_user_id, $row );
		} else {
			$id = (int) self::create( $owner_user_id, $row )['id'];
		}
		self::save_contact( $owner_user_id, $id, $contact );
		$all        = get_user_meta( $owner_user_id, self::META_PROFILES, true );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = $profile;
		update_user_meta( $owner_user_id, self::META_PROFILES, $all );
		return self::get_owned( $id, $owner_user_id );
	}

	/**
	 * What a nurse should read before the visit, as short chips.
	 *
	 * @return array<int,array{label:string,tone:string}>
	 */
	public static function medical_chips( int $owner_user_id, int $patient_id ): array {
		$p   = self::profile( $owner_user_id, $patient_id );
		$out = array();
		if ( 'yes' === ( $p['allergy'] ?? '' ) ) {
			$out[] = array(
				'label' => 'حساسیت دارویی' . ( ! empty( $p['allergy_detail'] ) ? ': ' . $p['allergy_detail'] : '' ),
				'tone'  => 'danger',
			);
		}
		foreach ( (array) ( $p['conditions'] ?? array() ) as $c ) {
			if ( isset( self::CONDITIONS[ $c ] ) ) {
				$out[] = array( 'label' => self::CONDITIONS[ $c ], 'tone' => 'info' );
			}
		}
		if ( ! empty( $p['conditions_other'] ) ) {
			$out[] = array( 'label' => (string) $p['conditions_other'], 'tone' => 'info' );
		}
		if ( isset( self::MOBILITY[ $p['mobility'] ?? '' ] ) ) {
			$out[] = array( 'label' => 'حرکت: ' . self::MOBILITY[ $p['mobility'] ], 'tone' => 'info' );
		}
		if ( ! empty( $p['medications'] ) ) {
			$out[] = array( 'label' => 'داروها: ' . $p['medications'], 'tone' => 'info' );
		}
		return $out;
	}

	/** @return array{phone:string,call:bool} */
	public static function contact( int $owner_user_id, int $patient_id ): array {
		$all = get_user_meta( $owner_user_id, self::META_CONTACTS, true );
		$one = is_array( $all ) && isset( $all[ $patient_id ] ) && is_array( $all[ $patient_id ] ) ? $all[ $patient_id ] : array();
		return array(
			'phone' => (string) ( $one['phone'] ?? '' ),
			'call'  => ! empty( $one['call'] ) && ! empty( $one['phone'] ),
		);
	}

	/**
	 * Check a patient's number as typed. No SMS confirmation: it is only used to coordinate this patient's orders.
	 *
	 * @param array<string,mixed> $data phone, call.
	 * @return array{phone:string,call:bool}
	 * @throws MNS_Error On a bad or missing number.
	 */
	public static function clean_contact( array $data ): array {
		$typed = trim( sanitize_text_field( (string) ( $data['phone'] ?? '' ) ) );
		$call  = ! empty( $data['call'] );
		$phone = '' === $typed ? '' : MNS_Format::normalize_mobile( $typed );
		if ( '' !== $typed && ! preg_match( '/^09\d{9}$/', $phone ) ) {
			throw MNS_Error::validation( 'شماره‌ی تماس بیمار معتبر نیست.', 'new_patient_phone' );
		}
		if ( $call && '' === $phone ) {
			throw MNS_Error::validation( 'برای تماس هماهنگی، شماره‌ی بیمار را وارد کنید.', 'new_patient_phone' );
		}
		return array(
			'phone' => $phone,
			'call'  => $call,
		);
	}

	public static function save_contact( int $owner_user_id, int $patient_id, array $contact ): void {
		$all = get_user_meta( $owner_user_id, self::META_CONTACTS, true );
		$all = is_array( $all ) ? $all : array();
		if ( '' === (string) ( $contact['phone'] ?? '' ) ) {
			unset( $all[ $patient_id ] );
		} else {
			$all[ $patient_id ] = array(
				'phone' => (string) $contact['phone'],
				'call'  => ! empty( $contact['call'] ),
			);
		}
		update_user_meta( $owner_user_id, self::META_CONTACTS, $all );
	}

	/**
	 * The «new patient» filled in on the order form. Sending the same name again (a retried order) reuses the row.
	 *
	 * @param array<string,mixed> $data name, age_group, gender, phone, call.
	 * @return int Patient id.
	 * @throws MNS_Error On validation.
	 */
	public static function from_order_form( int $owner_user_id, array $data ): int {
		$contact = self::clean_contact( $data );
		$parts   = array();
		if ( isset( $data['first_name'] ) || isset( $data['last_name'] ) ) {
			foreach ( array( 'first_name' => 'نام کاربر را وارد کنید.', 'last_name' => 'نام خانوادگی کاربر را وارد کنید.' ) as $key => $message ) {
				$value = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) ( $data[ $key ] ?? '' ) ) ) );
				$value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 'first_name' === $key ? 50 : 49 ) : substr( $value, 0, 'first_name' === $key ? 50 : 49 );
				if ( '' === $value ) {
					throw MNS_Error::validation( $message, $key );
				}
				$parts[ $key ] = $value;
			}
			$data['name'] = $parts['first_name'] . ' ' . $parts['last_name'];
		}
		$name = trim( sanitize_text_field( (string) ( $data['name'] ?? '' ) ) );
		$id   = 0;
		foreach ( self::list_for( $owner_user_id ) as $row ) {
			if ( 'self' !== $row['kind'] && $row['name'] === $name ) {
				$id = (int) $row['id'];
				break;
			}
		}
		if ( $id ) {
			self::update( $id, $owner_user_id, array_intersect_key( $data, array( 'age_group' => 1, 'gender' => 1 ) ) );
		} else {
			$id = (int) self::create( $owner_user_id, $data )['id'];
		}
		self::save_contact( $owner_user_id, $id, $contact );
		if ( $parts ) {
			$all        = get_user_meta( $owner_user_id, self::META_PROFILES, true );
			$all        = is_array( $all ) ? $all : array();
			$all[ $id ] = array_merge( isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array(), $parts );
			update_user_meta( $owner_user_id, self::META_PROFILES, $all );
		}
		return $id;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_for( int $owner_user_id ): array {
		self::ensure_self( $owner_user_id );
		global $wpdb;
		$table = MNS_DB::table( 'patients' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE owner_user_id = %d AND deleted_at IS NULL ORDER BY kind = 'self' DESC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$owner_user_id
			),
			ARRAY_A
		);
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$out[] = self::normalize( $row );
			}
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>
	 * @throws MNS_Error not_found for non-owner / missing.
	 */
	public static function get_owned( int $id, int $owner_user_id ): array {
		global $wpdb;
		$table = MNS_DB::table( 'patients' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d AND deleted_at IS NULL LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) || (int) $row['owner_user_id'] !== $owner_user_id ) {
			throw MNS_Error::not_found( 'بیمار یافت نشد.' );
		}
		return self::normalize( $row );
	}

	/**
	 * @param array<string,mixed> $data Data.
	 * @return array<string,mixed>
	 */
	public static function create( int $owner_user_id, array $data ): array {
		$name = isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '';
		if ( '' === $name ) {
			throw MNS_Error::validation( 'نام بیمار الزامی است.', 'name' );
		}
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 100 ) : substr( $name, 0, 100 );
		$age = isset( $data['age_group'] ) ? sanitize_key( (string) $data['age_group'] ) : 'adult';
		if ( ! in_array( $age, array( 'adult', 'child', 'infant', 'elder' ), true ) ) {
			throw MNS_Error::validation( 'گروه سنی نامعتبر است.', 'age_group' );
		}
		$gender = isset( $data['gender'] ) ? sanitize_key( (string) $data['gender'] ) : '';
		if ( $gender && ! in_array( $gender, array( 'female', 'male' ), true ) ) {
			throw MNS_Error::validation( 'جنسیت نامعتبر است.', 'gender' );
		}
		global $wpdb;
		$table = MNS_DB::table( 'patients' );
		$cnt   = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE owner_user_id = %d AND deleted_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$owner_user_id
			)
		);
		if ( $cnt >= 20 ) {
			throw MNS_Error::validation( 'سقف تعداد بیماران این حساب پر شده است.', 'name' );
		}
		$ins = $wpdb->insert(
			MNS_DB::table( 'patients' ),
			array(
				'owner_user_id' => $owner_user_id,
				'kind'          => 'other',
				'name'          => $name,
				'age_group'     => $age,
				'gender'        => $gender,
				'created_at'    => MNS_Time::now_utc(),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( false === $ins ) {
			throw MNS_Error::server( 'ثبت بیمار ناموفق بود.' );
		}
		return self::get_owned( (int) $wpdb->insert_id, $owner_user_id );
	}

	/**
	 * @param array<string,mixed> $data Data.
	 * @return array<string,mixed>
	 */
	public static function update( int $id, int $owner_user_id, array $data ): array {
		$current = self::get_owned( $id, $owner_user_id );
		$fields  = array();
		$formats = array();
		if ( isset( $data['name'] ) ) {
			$name = sanitize_text_field( (string) $data['name'] );
			if ( '' === $name ) {
				throw MNS_Error::validation( 'نام بیمار الزامی است.', 'name' );
			}
			$fields['name'] = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 100 ) : substr( $name, 0, 100 );
			$formats[]      = '%s';
		}
		if ( isset( $data['age_group'] ) ) {
			$age = sanitize_key( (string) $data['age_group'] );
			if ( ! in_array( $age, array( 'adult', 'child', 'infant', 'elder' ), true ) ) {
				throw MNS_Error::validation( 'گروه سنی نامعتبر است.', 'age_group' );
			}
			$fields['age_group'] = $age;
			$formats[]           = '%s';
		}
		if ( isset( $data['gender'] ) ) {
			$gender = sanitize_key( (string) $data['gender'] );
			if ( $gender && ! in_array( $gender, array( 'female', 'male' ), true ) ) {
				throw MNS_Error::validation( 'جنسیت نامعتبر است.', 'gender' );
			}
			$fields['gender'] = $gender;
			$formats[]        = '%s';
		}
		if ( empty( $fields ) ) {
			return $current;
		}
		global $wpdb;
		$r = $wpdb->update( MNS_DB::table( 'patients' ), $fields, array( 'id' => $id ), $formats, array( '%d' ) );
		if ( false === $r ) {
			throw MNS_Error::server( 'ویرایش بیمار ناموفق بود.' );
		}
		return self::get_owned( $id, $owner_user_id );
	}

	public static function soft_delete( int $id, int $owner_user_id ): void {
		$row = self::get_owned( $id, $owner_user_id );
		if ( 'self' === $row['kind'] ) {
			throw MNS_Error::validation( 'پروفایل «خودم» حذف نمی‌شود.' );
		}
		if ( class_exists( 'MNS_Trash', true ) && MNS_Trash::ready() ) {
			MNS_Trash::trash( 'patient', $id, $owner_user_id );
			return;
		}
		global $wpdb;
		$r = $wpdb->update(
			MNS_DB::table( 'patients' ),
			array( 'deleted_at' => MNS_Time::now_utc() ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
		if ( false === $r ) {
			throw MNS_Error::server( 'حذف بیمار ناموفق بود.' );
		}
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private static function normalize( array $row ): array {
		$kind  = (string) $row['kind'];
		$name  = (string) $row['name'];
		$label   = ( 'self' === $kind ) ? 'خودم' : $name;
		$contact = self::contact( (int) $row['owner_user_id'], (int) $row['id'] );
		return array(
			'phone'     => $contact['phone'],
			'call'      => $contact['call'],
			'id'        => (int) $row['id'],
			'kind'      => $kind,
			'name'      => $name,
			'label'     => $label,
			'meta'      => $name,
			'age_group' => (string) $row['age_group'],
			'gender'    => (string) $row['gender'],
		);
	}
}
