<?php
/**
 * Patient profile + open-course creation after signup (P-03).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Patients {

	/**
	 * @return array<string,mixed>|null
	 */
	public static function row_for_user( int $user_id ): ?array {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t   = MHC_DB::table( 'patients' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d AND club = %s LIMIT 1", $user_id, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Open course = not closed/expired.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function open_course( int $user_id ): ?array {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE patient_user_id = %d AND club = %s AND status NOT IN ('closed','expired') ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				'bp'
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Next course number for this patient (1, 2, …).
	 */
	public static function next_course_number( int $user_id ): int {
		if ( $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return 1;
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		// Expired abandoned carts do not consume patient-facing course numbers.
		$max = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(number) FROM {$t} WHERE patient_user_id = %d AND club = %s AND status <> 'expired'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				'bp'
			)
		);
		return max( 1, $max + 1 );
	}

	/**
	 * Patient-facing sequential course number (1…n among non-expired courses).
	 */
	public static function patient_course_ordinal( int $user_id, int $course_id ): int {
		if ( $user_id < 1 || $course_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return 1;
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$rows = self::all_courses( $user_id );
		$n    = 0;
		foreach ( $rows as $row ) {
			if ( (int) ( $row['id'] ?? 0 ) <= $course_id ) {
				++$n;
			}
		}
		return max( 1, $n );
	}

	/**
	 * Register patient + create pending_payment course. Returns course row or WP_Error.
	 *
	 * @param array<string,mixed> $input Sanitized field bag.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function register( int $user_id, array $input ) {
		if ( $user_id < 1 ) {
			return new WP_Error( 'mhc_auth', 'برای ادامه وارد شوید.' );
		}
		if ( ! MHC_Migrations::tables_ready() ) {
			return new WP_Error( 'mhc_schema', 'جداول آماده نیست.' );
		}
		$existing = self::row_for_user( $user_id );
		if ( $existing ) {
			$open = self::open_course( $user_id );
			if ( $open ) {
				return $open;
			}
			// Returning patient (closed/expired): open next course without re-creating profile.
			return self::open_new_course( $user_id, $input );
		}
		if ( self::open_course( $user_id ) ) {
			return new WP_Error( 'mhc_open', 'یک دورهٔ باز دارید؛ دورهٔ جدید ممکن نیست.' );
		}

		$first = sanitize_text_field( (string) ( $input['first_name'] ?? '' ) );
		$last  = sanitize_text_field( (string) ( $input['last_name'] ?? '' ) );
		$nid   = preg_replace( '/\D+/', '', (string) ( $input['national_id'] ?? '' ) ) ?? '';
		if ( class_exists( 'MNS_Format' ) ) {
			$nid = MNS_Format::to_latin_digits( $nid );
			$nid = preg_replace( '/\D+/', '', $nid ) ?? '';
		}
		$gender   = sanitize_key( (string) ( $input['gender'] ?? '' ) );
		$province = sanitize_text_field( (string) ( $input['province'] ?? '' ) );
		$city_id  = sanitize_text_field( (string) ( $input['city_id'] ?? '' ) );
		$ins_base = sanitize_text_field( (string) ( $input['insurance_base'] ?? '' ) );
		$ins_no   = sanitize_text_field( (string) ( $input['insurance_no'] ?? '' ) );
		$ins_x    = sanitize_text_field( (string) ( $input['insurance_extra'] ?? '' ) );
		$birth    = sanitize_text_field( (string) ( $input['birth_date'] ?? '' ) ); // Y-m-d expected after convert.
		$consent  = ! empty( $input['consent'] );

		if ( '' === $first || '' === $last ) {
			return new WP_Error( 'mhc_validation', 'نام و نام خانوادگی الزامی است.', array( 'field' => '' === $first ? 'first_name' : 'last_name' ) );
		}
		$nid_ok = false;
		if ( class_exists( 'MNS_Nurse_Applications' ) && is_callable( array( 'MNS_Nurse_Applications', 'valid_national_id' ) ) ) {
			$nid_ok = (bool) MNS_Nurse_Applications::valid_national_id( $nid );
		} else {
			$nid_ok = self::national_id_ok( $nid );
		}
		if ( ! $nid_ok ) {
			return new WP_Error( 'mhc_validation', 'کد ملی نامعتبر است.', array( 'field' => 'national_id' ) );
		}
		if ( ! in_array( $gender, array( 'male', 'female' ), true ) ) {
			return new WP_Error( 'mhc_validation', 'جنسیت را انتخاب کنید.', array( 'field' => 'gender' ) );
		}
		if ( '' === $province || '' === $city_id ) {
			return new WP_Error( 'mhc_validation', 'استان و شهر الزامی است.', array( 'field' => '' === $province ? 'province' : 'city_id' ) );
		}
		if ( '' === $ins_base ) {
			return new WP_Error( 'mhc_validation', 'بیمهٔ پایه الزامی است.', array( 'field' => 'insurance_base' ) );
		}
		if ( ! $consent ) {
			return new WP_Error( 'mhc_validation', 'پذیرش قوانین الزامی است.', array( 'field' => 'consent' ) );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birth ) ) {
			return new WP_Error( 'mhc_validation', 'تاریخ تولد نامعتبر است.', array( 'field' => 'birth_date' ) );
		}

		$ref       = MHC_Invites::current_ref( $user_id );
		$doctor_id = 0;
		$invite_id = 0;
		$source    = 'auto';
		if ( is_array( $ref ) && ! empty( $ref['doctor_id'] ) ) {
			$doc = self::approved_doctor_by_id( (int) $ref['doctor_id'] );
			if ( $doc ) {
				$doctor_id = (int) $doc['id'];
				$invite_id = (int) ( $ref['invite_id'] ?? 0 );
				$source    = 'link';
			}
		}

		$rules_ver = (string) MHC_Settings::get( 'rules_version' );
		if ( '' === $rules_ver ) {
			$rules_ver = '1';
		}
		$now   = MHC_Clock::now_utc();
		$price = (int) MHC_Settings::get( 'price' );
		$num   = self::next_course_number( $user_id );

		try {
			$course = MHC_DB::tx(
				static function () use (
					$user_id,
					$first,
					$last,
					$nid,
					$birth,
					$gender,
					$province,
					$city_id,
					$ins_base,
					$ins_no,
					$ins_x,
					$rules_ver,
					$now,
					$price,
					$num,
					$doctor_id,
					$invite_id,
					$source
				) {
					global $wpdb;
					$pt = MHC_DB::table( 'patients' );
					$ok = $wpdb->insert(
						$pt,
						array(
							'club'            => 'bp',
							'user_id'         => $user_id,
							'first_name'      => $first,
							'last_name'       => $last,
							'national_id'     => $nid,
							'birth_date'      => $birth,
							'gender'          => $gender,
							'province'        => $province,
							'city_id'         => $city_id,
							'insurance_base'  => $ins_base,
							'insurance_no'    => $ins_no,
							'insurance_extra' => $ins_x,
							'consent_version' => $rules_ver,
							'consent_at'      => $now,
							'created_at'      => $now,
							'updated_at'      => $now,
						),
						array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
					);
					if ( ! $ok ) {
						throw new RuntimeException( 'patient_insert' );
					}

					$ct     = MHC_DB::table( 'courses' );
					$course = array(
						'club'            => 'bp',
						'number'          => $num,
						'patient_user_id' => $user_id,
						'source'          => $source,
						'status'          => 'pending_payment',
						'price'           => $price,
						'created_at'      => $now,
						'updated_at'      => $now,
					);
					$formats = array( '%s', '%d', '%d', '%s', '%s', '%d', '%s', '%s' );
					if ( $doctor_id > 0 ) {
						$course['doctor_id'] = $doctor_id;
						$formats[]           = '%d';
					}
					if ( $invite_id > 0 ) {
						$course['invite_id'] = $invite_id;
						$formats[]           = '%d';
					}
					$ok = $wpdb->insert( $ct, $course, $formats );
					if ( ! $ok ) {
						throw new RuntimeException( 'course_insert' );
					}
					$course_id = (int) $wpdb->insert_id;
					$row       = $wpdb->get_row(
						$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						ARRAY_A
					);
					if ( ! is_array( $row ) ) {
						throw new RuntimeException( 'course_reload' );
					}

					if ( $invite_id > 0 ) {
						$it = MHC_DB::table( 'invites' );
						$wpdb->update(
							$it,
							array(
								'user_id'        => $user_id,
								'registered_at'  => $now,
								'status'         => 'registered',
								'updated_at'     => $now,
							),
							array( 'id' => $invite_id ),
							array( '%d', '%s', '%s', '%s' ),
							array( '%d' )
						);
					}

					$user = get_userdata( $user_id );
					if ( $user instanceof WP_User ) {
						wp_update_user(
							array(
								'ID'         => $user_id,
								'first_name' => $first,
								'last_name'  => $last,
							)
						);
					}

					return $row;
				}
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'mhc_register', 'ثبت عضویت ممکن نشد.' );
		}

		// After commit: notify doctor if linked (phase 04 acceptance).
		if ( $doctor_id > 0 ) {
			$doc = self::approved_doctor_by_id( $doctor_id );
			if ( $doc ) {
				MHC_Invites::notify_doctor_patient_registered( $doc );
			}
		}

		MHC_Audit::log(
			'patient_registered',
			'course',
			(int) ( $course['id'] ?? 0 ),
			null,
			array(
				'user_id'   => $user_id,
				'doctor_id' => $doctor_id,
				'source'    => $source,
			)
		);

		return $course;
	}

	/**
	 * Create next pending_payment course for an existing patient (after closed/expired).
	 *
	 * @param array<string,mixed> $input Optional consent/link context.
	 * @return array<string,mixed>|\WP_Error
	 */
	/**
	 * @return array<string,mixed>|null
	 */
	public static function last_closed_course( int $user_id ): ?array {
		if ( $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE patient_user_id = %d AND club = %s AND status = 'closed' ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				'bp'
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function all_courses( int $user_id ): array {
		if ( $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE patient_user_id = %d AND club = %s ORDER BY id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				'bp'
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			$st = (string) ( $row['status'] ?? '' );
			if ( 'expired' === $st ) {
				$paid_at = trim( (string) ( $row['paid_at'] ?? '' ) );
				$paid_amt = (int) ( $row['paid_amount'] ?? 0 );
				// Abandoned unpaid checkout carts are not courses.
				if ( '' === $paid_at || $paid_amt < 1 ) {
					continue;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	public static function open_new_course( int $user_id, array $input = array() ) {
		if ( $user_id < 1 || ! self::row_for_user( $user_id ) ) {
			return new WP_Error( 'mhc_patient', 'پروفایل بیمار یافت نشد.' );
		}
		if ( self::open_course( $user_id ) ) {
			return new WP_Error( 'mhc_open', 'یک دورهٔ باز دارید؛ دورهٔ جدید ممکن نیست.' );
		}
		if ( empty( $input['consent'] ) ) {
			return new WP_Error( 'mhc_validation', 'پذیرش قوانین الزامی است.', array( 'field' => 'consent' ) );
		}

		$mode      = sanitize_key( (string) ( $input['mode'] ?? '' ) );
		$ref       = MHC_Invites::current_ref( $user_id );
		$doctor_id = 0;
		$invite_id = 0;
		$source    = 'auto';
		if ( 'same_doctor' === $mode ) {
			$prev = self::last_closed_course( $user_id );
			$did  = (int) ( $prev['doctor_id'] ?? 0 );
			if ( $did > 0 && self::approved_doctor_by_id( $did ) ) {
				$doctor_id = $did;
				$source    = 'previous';
			}
		} elseif ( 'medyar' === $mode ) {
			$doctor_id = 0;
			$source    = 'auto';
		} elseif ( is_array( $ref ) && ! empty( $ref['doctor_id'] ) ) {
			$doc = self::approved_doctor_by_id( (int) $ref['doctor_id'] );
			if ( $doc ) {
				$doctor_id = (int) $doc['id'];
				$invite_id = (int) ( $ref['invite_id'] ?? 0 );
				$source    = 'link';
			}
		}

		$now   = MHC_Clock::now_utc();
		$price = (int) MHC_Settings::get( 'price' );
		$num   = self::next_course_number( $user_id );
		$rules_ver = (string) MHC_Settings::get( 'rules_version' );
		if ( '' === $rules_ver ) {
			$rules_ver = '1';
		}

		try {
			$course = MHC_DB::tx(
				static function () use ( $user_id, $now, $price, $num, $doctor_id, $invite_id, $source, $rules_ver ) {
					global $wpdb;
					$pt = MHC_DB::table( 'patients' );
					$wpdb->update(
						$pt,
						array(
							'consent_version' => $rules_ver,
							'consent_at'      => $now,
							'updated_at'      => $now,
						),
						array(
							'user_id' => $user_id,
							'club'    => 'bp',
						),
						array( '%s', '%s', '%s' ),
						array( '%d', '%s' )
					);

					$ct     = MHC_DB::table( 'courses' );
					$course = array(
						'club'            => 'bp',
						'number'          => $num,
						'patient_user_id' => $user_id,
						'source'          => $source,
						'status'          => 'pending_payment',
						'price'           => $price,
						'created_at'      => $now,
						'updated_at'      => $now,
					);
					$formats = array( '%s', '%d', '%d', '%s', '%s', '%d', '%s', '%s' );
					if ( $doctor_id > 0 ) {
						$course['doctor_id'] = $doctor_id;
						$formats[]           = '%d';
					}
					if ( $invite_id > 0 ) {
						$course['invite_id'] = $invite_id;
						$formats[]           = '%d';
					}
					$ok = $wpdb->insert( $ct, $course, $formats );
					if ( ! $ok ) {
						throw new RuntimeException( 'course_insert' );
					}
					$course_id = (int) $wpdb->insert_id;
					$row       = $wpdb->get_row(
						$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						ARRAY_A
					);
					if ( ! is_array( $row ) ) {
						throw new RuntimeException( 'course_reload' );
					}
					if ( $invite_id > 0 ) {
						$it = MHC_DB::table( 'invites' );
						$wpdb->update(
							$it,
							array(
								'user_id'       => $user_id,
								'registered_at' => $now,
								'status'        => 'registered',
								'updated_at'    => $now,
							),
							array( 'id' => $invite_id ),
							array( '%d', '%s', '%s', '%s' ),
							array( '%d' )
						);
					}
					return $row;
				}
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'mhc_register', 'شروع دورهٔ جدید ممکن نشد.' );
		}

		if ( $doctor_id > 0 ) {
			$doc = self::approved_doctor_by_id( $doctor_id );
			if ( $doc ) {
				MHC_Invites::notify_doctor_patient_registered( $doc );
			}
		}

		MHC_Audit::log(
			'patient_course_opened',
			'course',
			(int) ( $course['id'] ?? 0 ),
			null,
			array(
				'user_id'   => $user_id,
				'doctor_id' => $doctor_id,
				'source'    => $source,
			)
		);

		return $course;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function approved_doctor_by_id( int $doctor_id ): ?array {
		if ( $doctor_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t   = MHC_DB::table( 'doctors' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE id = %d AND club = %s AND status = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id,
				'bp',
				'approved'
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	private static function national_id_ok( string $nid ): bool {
		if ( ! preg_match( '/^\d{10}$/', $nid ) ) {
			return false;
		}
		if ( preg_match( '/^(\d)\1{9}$/', $nid ) ) {
			return false;
		}
		$check = (int) $nid[9];
		$sum   = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += (int) $nid[ $i ] * ( 10 - $i );
		}
		$r = $sum % 11;
		return ( $r < 2 && $check === $r ) || ( $r >= 2 && $check === 11 - $r );
	}
}
