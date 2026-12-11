<?php
/**
 * Patient intake (P-05) storage and submit.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Intakes {

	/**
	 * @return array<string,mixed>|null
	 */
	public static function for_course( int $course_id ): ?array {
		if ( $course_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t = MHC_DB::table( 'intakes' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE course_id = %d LIMIT 1", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		$data = json_decode( (string) ( $row['data'] ?? '' ), true );
		$row['data'] = is_array( $data ) ? $data : array();
		return $row;
	}

	/**
	 * @param array<string,mixed> $input Raw intake payload.
	 * @return array<string,mixed>|\WP_Error Updated course.
	 */
	public static function submit( int $course_id, int $user_id, array $input ) {
		$course = self::owned_course( $course_id, $user_id );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		if ( 'intake' !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_intake', 'پرونده در این وضعیت قابل ثبت نیست.' );
		}
		if ( self::for_course( $course_id ) ) {
			return new WP_Error( 'mhc_intake', 'پرونده قبلاً ثبت شده است.' );
		}

		$data = self::sanitize( $input, $course );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		global $wpdb;
		$now = MHC_Clock::now_utc();
		$ok  = $wpdb->insert(
			MHC_DB::table( 'intakes' ),
			array(
				'club'         => 'bp',
				'course_id'    => $course_id,
				'data'         => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ),
				'submitted_at' => $now,
				'created_at'   => $now,
				'updated_at'   => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new WP_Error( 'mhc_intake', 'ذخیره‌ی پرونده ممکن نشد.' );
		}

		$updated = MHC_Course_Machine::transition( $course_id, 'scheduling' );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		MHC_Audit::log( 'intake_submitted', 'course', $course_id, null, array( 'user_id' => $user_id ) );
		return $updated;
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function owned_course( int $course_id, int $user_id ) {
		if ( $course_id < 1 || $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return new WP_Error( 'mhc_intake', 'دوره پیدا نشد.' );
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND club = %s LIMIT 1", $course_id, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) || (int) ( $row['patient_user_id'] ?? 0 ) !== $user_id ) {
			return new WP_Error( 'mhc_intake', 'اجازه‌ی این کار را ندارید.' );
		}
		return $row;
	}

	/**
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function sanitize( array $input, array $course ) {
		$height = isset( $input['height_cm'] ) ? (float) $input['height_cm'] : 0;
		$weight = isset( $input['weight_kg'] ) ? (float) $input['weight_kg'] : 0;
		if ( $height < 100 || $height > 250 ) {
			return new WP_Error( 'mhc_intake', 'قد را بین ۱۰۰ تا ۲۵۰ سانتی‌متر بنویسید.', array( 'field' => 'height_cm' ) );
		}
		if ( $weight < 30 || $weight > 300 ) {
			return new WP_Error( 'mhc_intake', 'وزن را بین ۳۰ تا ۳۰۰ کیلوگرم بنویسید.', array( 'field' => 'weight_kg' ) );
		}
		$bmi = round( $weight / pow( $height / 100, 2 ), 1 );
		if ( $bmi < 10 || $bmi > 70 ) {
			return new WP_Error( 'mhc_intake', 'قد و وزن با هم جور نیستند و شاخص توده‌ی بدن حساب نمی‌شود؛ هر دو را دوباره بررسی کنید.', array( 'field' => 'weight_kg' ) );
		}

		$hx_diag = ! empty( $input['hx_diagnosed'] );
		$hx_since = sanitize_text_field( (string) ( $input['hx_since'] ?? '' ) );
		$since_ok = array( '<1', '1-3', '3-5', '>5' );
		if ( $hx_diag && ! in_array( $hx_since, $since_ok, true ) ) {
			return new WP_Error( 'mhc_intake', 'مشخص کنید از چه زمانی فشار خون بالا دارید.', array( 'field' => 'hx_since' ) );
		}

		$conds_allowed = array( 'heart', 'kidney', 'diabetes', 'lipid', 'stroke', 'other' );
		$conds = array();
		foreach ( (array) ( $input['conditions'] ?? array() ) as $c ) {
			$c = sanitize_key( (string) $c );
			if ( in_array( $c, $conds_allowed, true ) ) {
				$conds[] = $c;
			}
		}

		$meds = array();
		foreach ( array_values( (array) ( $input['meds'] ?? array() ) ) as $mi => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			$dose = sanitize_text_field( (string) ( $row['dose'] ?? '' ) );
			$freq = sanitize_text_field( (string) ( $row['freq'] ?? '' ) );
			$when = sanitize_text_field( (string) ( $row['when'] ?? '' ) );
			if ( '' === $name && '' === $dose ) {
				continue;
			}
			$missing = array(
				'med_name' => array( $name, 'نام دارو را بنویسید.' ),
				'med_dose' => array( $dose, 'مقدار دارو را بنویسید.' ),
				'med_freq' => array( $freq, 'دفعات مصرف در روز را انتخاب کنید.' ),
				'med_when' => array( $when, 'زمان مصرف را انتخاب کنید.' ),
			);
			foreach ( $missing as $key => $pair ) {
				if ( '' === $pair[0] ) {
					return new WP_Error( 'mhc_intake', $pair[1], array( 'field' => $key, 'row' => (int) $mi ) );
				}
			}
			$meds[] = array(
				'name' => $name,
				'dose' => $dose,
				'freq' => $freq,
				'when' => $when,
			);
		}

		$sym_allowed = array( 'none', 'headache', 'dizzy', 'palpitation', 'blurred' );
		$syms = array();
		foreach ( (array) ( $input['symptoms'] ?? array() ) as $s ) {
			$s = sanitize_key( (string) $s );
			if ( in_array( $s, $sym_allowed, true ) ) {
				$syms[] = $s;
			}
		}
		if ( in_array( 'none', $syms, true ) ) {
			$syms = array( 'none' );
		}
		$sym_other = sanitize_text_field( (string) ( $input['symptom_other'] ?? '' ) );
		$notes     = sanitize_textarea_field( (string) ( $input['notes'] ?? '' ) );

		$patient = MHC_Patients::for_course( $course );
		$gender  = is_array( $patient ) ? (string) ( $patient['gender'] ?? '' ) : '';
		$birth   = is_array( $patient ) ? (string) ( $patient['birth_date'] ?? '' ) : '';
		$age     = self::age_years( $birth );

		return array(
			'height_cm'      => $height,
			'weight_kg'      => $weight,
			'bmi'            => $bmi,
			'age'            => $age,
			'gender'         => $gender,
			'hx_diagnosed'   => $hx_diag ? 1 : 0,
			'hx_since'       => $hx_diag ? $hx_since : '',
			'hx_on_meds'     => ! empty( $input['hx_on_meds'] ) ? 1 : 0,
			'hx_hospitalized'=> ! empty( $input['hx_hospitalized'] ) ? 1 : 0,
			'conditions'     => array_values( array_unique( $conds ) ),
			'meds'           => $meds,
			'symptoms'       => array_values( array_unique( $syms ) ),
			'symptom_other'  => $sym_other,
			'notes'          => $notes,
		);
	}

	private static function age_years( string $birth_ymd ): ?int {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birth_ymd ) ) {
			return null;
		}
		try {
			$b = new DateTimeImmutable( $birth_ymd . ' 00:00:00', new DateTimeZone( 'UTC' ) );
			$n = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
			return (int) $b->diff( $n )->y;
		} catch ( \Throwable $e ) {
			return null;
		}
	}
}
