<?php
/**
 * Nurse membership applications (T-1.1 / R-NRS-1..5).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Nurse_Applications {

	/** «مدرک پرستاری» choices: one list for the signup form, the nurse profile and the admin add screen. */
	public const QUALIFICATIONS = array(
		'diploma' => 'بهیار / کمک‌پرستار',
		'assoc'   => 'کاردانی پرستاری',
		'bsc'     => 'کارشناس پرستاری',
		'msc'     => 'کارشناس ارشد پرستاری',
		'phd'     => 'دکترای پرستاری',
	);

	/** «سابقه‌ی کار» choices (keys fit the varchar(8) column). */
	public const EXPERIENCE = array(
		'0-1'  => 'کمتر از ۱ سال',
		'1-3'  => '۱ تا ۳ سال',
		'3-5'  => '۳ تا ۵ سال',
		'5-10' => '۵ تا ۱۰ سال',
		'10+'  => 'بیش از ۱۰ سال',
	);

	/**
	 * Iranian national ID checksum.
	 */
	public static function valid_national_id( string $nid ): bool {
		if ( ! preg_match( '/^\d{10}$/', $nid ) ) {
			return false;
		}
		if ( preg_match( '/^(\d)\1{9}$/', $nid ) ) {
			return false;
		}
		$check = (int) $nid[9];
		$sum   = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += ( (int) $nid[ $i ] ) * ( 10 - $i );
		}
		$r = $sum % 11;
		return ( $r < 2 && $check === $r ) || ( $r >= 2 && $check === ( 11 - $r ) );
	}

	/**
	 * What is wrong with a typed national ID, in words the applicant can act on ('' when it is fine).
	 * Persian/Arabic digits, spaces and dashes are accepted.
	 */
	public static function national_id_error( string $raw ): string {
		$value = (string) preg_replace( '/[\s\-\x{200C}\x{200E}\x{200F}]+/u', '', MNS_Format::to_latin_digits( $raw ) );
		if ( '' === $value ) {
			return 'کد ملی را وارد کنید.';
		}
		if ( ! preg_match( '/^[0-9]+$/', $value ) ) {
			return 'کد ملی فقط باید شامل عدد باشد.';
		}
		if ( 10 !== strlen( $value ) ) {
			return 'کد ملی باید دقیقاً ۱۰ رقم باشد.';
		}
		if ( ! self::valid_national_id( $value ) ) {
			return 'کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.';
		}
		return '';
	}

	/**
	 * Submit / resubmit application.
	 *
	 * @param int                 $user_id User.
	 * @param array<string,mixed> $data    Fields.
	 * @param array<string,array> $files   $_FILES subsets keyed by kind.
	 * @return array<string,mixed> Nurse row.
	 * @throws MNS_Error On validation/conflict.
	 */
	public static function apply( int $user_id, array $data, array $files ): array {
		if ( $user_id <= 0 ) {
			throw MNS_Error::auth();
		}

		$existing = MNS_Nurse_Access::nurse_row( $user_id );
		if ( $existing && in_array( (string) $existing['status'], array( 'pending', 'approved', 'suspended' ), true ) ) {
			throw MNS_Error::conflict( 'ERR_CONFLICT', 'درخواست فعال دارید.' );
		}

		$gender = isset( $data['gender'] ) ? sanitize_key( (string) $data['gender'] ) : '';
		if ( ! in_array( $gender, array( 'female', 'male' ), true ) ) {
			throw MNS_Error::validation( 'جنسیت را انتخاب کنید.', 'gender' );
		}

		$nid_raw   = MNS_Format::to_latin_digits( (string) ( $data['national_id'] ?? '' ) );
		$nid_error = self::national_id_error( $nid_raw );
		if ( '' !== $nid_error ) {
			throw MNS_Error::validation( $nid_error, 'national_id' );
		}
		$nid = (string) preg_replace( '/[^0-9]+/', '', $nid_raw );

		// Supervisor fix: the UNIQUE national_id must give a clear conflict, never a silent failed insert.
		global $wpdb;
		$nurses_t = MNS_DB::table( 'nurses' );
		$dup      = $wpdb->get_var(
			$wpdb->prepare( "SELECT user_id FROM {$nurses_t} WHERE national_id = %s AND user_id <> %d LIMIT 1", $nid, $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( null !== $dup ) {
			throw MNS_Error::conflict( 'ERR_CONFLICT', 'برای این کد ملی قبلاً درخواست ثبت شده است.', array( 'field' => 'national_id' ) );
		}

		$required = array( 'license_no', 'qualification', 'experience', 'workplace' );
		foreach ( $required as $f ) {
			if ( empty( $data[ $f ] ) ) {
				throw MNS_Error::validation( 'این فیلد الزامی است.', $f );
			}
		}

		$contract = MNS_Contract::active();
		if ( ! $contract ) {
			throw MNS_Error::server( 'قرارداد فعال نیست.' );
		}
		if ( empty( $data['accept_contract'] ) ) {
			throw new MNS_Error( 'ERR_CONTRACT_REQUIRED', 'پذیرش قرارداد الزامی است.', 422, 'accept_contract' );
		}

		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		$ip_bin = null;
		$by_admin = ! empty( $data['by_admin'] ); // filled in by an admin: their address is not the nurse's.
		if ( $ip && ! $by_admin && function_exists( 'inet_pton' ) ) {
			$packed = inet_pton( $ip );
			if ( false !== $packed ) {
				$ip_bin = $packed;
			}
		}

		$pending_hooks = array();

		$row = MNS_DB::tx(
			static function () use ( $user_id, $data, $files, $gender, $nid, $contract, $ip_bin, $existing, &$pending_hooks ) {
				global $wpdb;

				$file_ids = array();
				$need = array( 'national_card', 'license_card' );
				if ( 'male' === $gender ) {
					$need[] = 'military_card';
				}
				$reused = array(); // Uploaded in the background earlier; kept if this attempt fails.
				try {
				foreach ( $need as $kind ) {
					if ( empty( $files[ $kind ] ) || ! is_array( $files[ $kind ] ) ) {
						$temp_id = (int) ( $data['uploaded'][ $kind ] ?? 0 );
						$temp    = $temp_id ? MNS_Files::get( $temp_id ) : null;
						if ( $temp && (int) $temp['owner_user_id'] === $user_id && 'tmp_' . $kind === (string) $temp['kind'] ) {
							$reused[ $kind ] = $temp_id;
							continue;
						}
						throw MNS_Error::validation( 'آپلود این مدرک الزامی است.', $kind );
					}
					$is_photo = ( 'profile_photo' === $kind );
					$file_ids[ $kind ] = MNS_Files::store_upload( $files[ $kind ], $user_id, $kind, null, $is_photo );
				}
				} catch ( \Throwable $e ) {
					self::discard_files( $file_ids );
					throw $e;
				}

				$new_ids  = $file_ids;
				$file_ids = array_merge( $file_ids, $reused );

				$now = MNS_Time::now_utc();
				$table = MNS_DB::table( 'nurses' );
				$payload = array(
					'user_id'                 => $user_id,
					'status'                  => 'pending',
					'gender'                  => $gender,
					'national_id'             => $nid,
					'license_no'              => sanitize_text_field( (string) $data['license_no'] ),
					'qualification'           => sanitize_text_field( (string) $data['qualification'] ),
					'experience'              => sanitize_text_field( (string) $data['experience'] ),
					'workplace'               => sanitize_text_field( (string) $data['workplace'] ),
					'about'                   => isset( $data['about'] ) ? sanitize_text_field( (string) $data['about'] ) : '',
					'accepting'               => 1,
					'profile_photo_file_id'   => $file_ids['profile_photo'] ?? null,
					'photo_approved'          => 0,
					'contract_version_id'     => (int) $contract['id'],
					'contract_accepted_at'    => $now,
					'contract_accepted_ip'    => $ip_bin,
					'applied_at'              => $now,
					'reviewed_at'             => null,
					'reviewed_by'             => null,
					'reject_note'             => null,
					'meta'                    => wp_json_encode(
						array(
							'files' => $file_ids,
						)
					),
				);

				if ( $existing ) {
					$saved = $wpdb->update( $table, $payload, array( 'user_id' => $user_id ) );
				} else {
					$saved = $wpdb->insert( $table, $payload );
				}
				if ( false === $saved ) {
					self::discard_files( $new_ids );
					throw MNS_Error::server( 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.' );
				}
				foreach ( $reused as $kind => $temp_id ) {
					$wpdb->update( MNS_DB::table( 'files' ), array( 'kind' => $kind ), array( 'id' => $temp_id ), array( '%s' ), array( '%d' ) );
				}

				// The applicant's name waits here; it becomes the WordPress name only when the application is approved.
				foreach ( array( 'first_name' => 'mns_nurse_first_name', 'last_name' => 'mns_nurse_last_name' ) as $name_key => $meta_key ) {
					if ( ! empty( $data[ $name_key ] ) ) {
						update_user_meta( $user_id, $meta_key, sanitize_text_field( (string) $data[ $name_key ] ) );
					}
				}

				$row = MNS_Nurse_Access::nurse_row( $user_id );
				$pending_hooks[] = array( 'user_id' => $user_id, 'row' => $row );
				return $row ? $row : array();
			}
		);

		// No «waiting for review» messages when the admin adds the nurse: approval follows at once.
		foreach ( $by_admin ? array() : $pending_hooks as $h ) {
			do_action( 'mns_nurse_applied', $h['user_id'], $h['row'] );
		}

		return $row;
	}

	/**
	 * Ids of the bookable (open) time slots from the settings, in order.
	 *
	 * @return array<int,string>
	 */
	public static function open_slot_ids(): array {
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		$out = array();
		foreach ( $slots as $s ) {
			if ( is_array( $s ) && empty( $s['closed'] ) && ! empty( $s['id'] ) ) {
				$out[] = (string) $s['id'];
			}
		}
		return $out;
	}

	/**
	 * Check the schedule and the regions picked on the application form.
	 *
	 * Week: JSON object {"0":["8-12","12-16"],…} (0 = Saturday … 6 = Friday). Regions: JSON list of {prov, city_id, districts}.
	 * Both are required: without a day and a place the nurse could never receive an order.
	 *
	 * @return array{week:array<int,array<int,string>>,regions:array<int,array<string,mixed>>}
	 * @throws MNS_Error When something is missing or invalid.
	 */
	public static function normalize_availability( string $week_json, string $regions_json ): array {
		$raw_week = json_decode( $week_json, true );
		$open     = self::open_slot_ids();
		$week     = array();
		$any      = false;
		if ( is_array( $raw_week ) ) {
			foreach ( $raw_week as $wd => $list ) {
				$wd = (int) $wd;
				if ( $wd < 0 || $wd > 6 || ! is_array( $list ) ) {
					continue;
				}
				$keep = array();
				foreach ( $list as $sid ) {
					$sid = (string) $sid;
					if ( in_array( $sid, $open, true ) ) {
						$keep[ $sid ] = $sid;
					}
				}
				if ( $keep ) {
					$week[ $wd ] = array_values( $keep );
					$any         = true;
				}
			}
		}
		if ( ! $any ) {
			throw MNS_Error::validation( 'حداقل یک روز و یک بازه‌ی ساعتی برای کار انتخاب کنید.', 'week' );
		}

		$raw_regions = json_decode( $regions_json, true );
		$regions     = array();
		if ( is_array( $raw_regions ) ) {
			foreach ( $raw_regions as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$prov    = isset( $item['prov'] ) ? strtoupper( sanitize_text_field( (string) $item['prov'] ) ) : '';
				$city_id = isset( $item['city_id'] ) ? (int) $item['city_id'] : -1;
				if ( ! preg_match( '/^[A-Z]{3}$/', $prov ) || $city_id < 0 || ! MNS_Locations::is_valid_city( $prov, $city_id ) ) {
					throw MNS_Error::validation( 'یکی از شهرهای انتخاب‌شده نامعتبر است.', 'regions' );
				}
				$dists = array();
				foreach ( (array) ( $item['districts'] ?? array() ) as $d ) {
					if ( (int) $d > 0 ) {
						$dists[] = (int) $d;
					}
				}
				$dists = array_values( array_unique( $dists ) );
				sort( $dists );
				if ( $city_id > 0 ) {
					$has_districts = null !== MNS_Locations::districts_for( $prov, MNS_Locations::city_name( $prov, $city_id ) );
					if ( $has_districts && ! $dists ) {
						throw MNS_Error::validation( 'برای شهرِ دارای منطقه، حداقل یک منطقه انتخاب کنید.', 'regions' );
					}
					if ( ! $has_districts ) {
						$dists = array();
					}
				} else {
					$dists = array();
				}
				$regions[] = array(
					'prov'      => $prov,
					'city_id'   => $city_id,
					'districts' => $dists,
				);
			}
		}
		if ( ! $regions ) {
			throw MNS_Error::validation( 'حداقل یک شهر برای کار انتخاب کنید.', 'regions' );
		}

		return array(
			'week'    => $week,
			'regions' => $regions,
		);
	}

	/**
	 * Store the base week pattern and the regions (the nurse can change both later from her panel).
	 *
	 * @param array<int,array<int,string>>   $week    Weekday (0 = Saturday) → slot ids.
	 * @param array<int,array<string,mixed>> $regions Regions as returned by normalize_availability().
	 */
	public static function save_availability( int $user_id, array $week, array $regions ): void {
		global $wpdb;
		$table = MNS_DB::table( 'nurse_week' );
		$wpdb->delete( $table, array( 'nurse_id' => $user_id ), array( '%d' ) );
		foreach ( $week as $wd => $slots ) {
			foreach ( $slots as $sid ) {
				$wpdb->insert(
					$table,
					array(
						'nurse_id' => $user_id,
						'weekday'  => (int) $wd,
						'slot_id'  => (string) $sid,
					),
					array( '%d', '%d', '%s' )
				);
			}
		}
		try {
			MNS_Nurse_Regions::save_regions( $user_id, $regions );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'nurse_apply_regions_failed', array( 'err' => $e->getMessage() ) );
		}
	}

	public static function approve( int $user_id, int $admin_id ): void {
		self::set_status( $user_id, 'approved', $admin_id, '', array( 'pending' ) );
		$user = new WP_User( $user_id );
		$user->add_role( MNS_Roles::ROLE_NURSE );
		self::publish_name( $user_id );
		do_action( 'mns_nurse_approved', $user_id, $admin_id );
	}

	/**
	 * On approval the applicant's first and last name become the WordPress first name, last name and display name.
	 */
	private static function publish_name( int $user_id ): void {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$first = trim( (string) get_user_meta( $user_id, 'mns_nurse_first_name', true ) );
		$last  = trim( (string) get_user_meta( $user_id, 'mns_nurse_last_name', true ) );
		// Applications sent before the name was held back already saved it on the account.
		$first = '' !== $first ? $first : trim( (string) $user->first_name );
		$last  = '' !== $last ? $last : trim( (string) $user->last_name );
		if ( '' === $first || '' === $last ) {
			return;
		}
		$result = wp_update_user(
			array(
				'ID'           => $user_id,
				'first_name'   => $first,
				'last_name'    => $last,
				'display_name' => $first . ' ' . $last,
			)
		);
		if ( ! is_wp_error( $result ) ) {
			delete_user_meta( $user_id, 'mns_nurse_first_name' );
			delete_user_meta( $user_id, 'mns_nurse_last_name' );
		}
	}

	public static function reject( int $user_id, int $admin_id, string $note ): void {
		if ( '' === trim( $note ) ) {
			throw MNS_Error::validation( 'دلیل رد الزامی است.', 'reject_note' );
		}
		self::set_status( $user_id, 'rejected', $admin_id, $note, array( 'pending' ) );
		do_action( 'mns_nurse_rejected', $user_id, $admin_id, $note );
	}

	public static function suspend( int $user_id, int $admin_id ): void {
		self::set_status( $user_id, 'suspended', $admin_id, '', array( 'approved' ) );
		do_action( 'mns_nurse_suspended', $user_id, $admin_id );
	}

	public static function reinstate( int $user_id, int $admin_id ): void {
		self::set_status( $user_id, 'approved', $admin_id, '', array( 'suspended' ) );
		$user = new WP_User( $user_id );
		$user->add_role( MNS_Roles::ROLE_NURSE );
		do_action( 'mns_nurse_reinstated', $user_id, $admin_id );
	}

	/**
	 * Supervisor fix: guarded status change (only from expected statuses, exactly one row),
	 * so a missing or wrong-state row can never get a status change or the nurse role.
	 *
	 * @param array<int,string> $allowed_from Allowed current statuses.
	 * @throws MNS_Error When the nurse row is missing or in the wrong state.
	 */
	private static function set_status( int $user_id, string $status, int $admin_id, string $note, array $allowed_from ): void {
		global $wpdb;
		$table = MNS_DB::table( 'nurses' );

		$placeholders = implode( ',', array_fill( 0, count( $allowed_from ), '%s' ) );
		$args         = array_merge(
			array( $status, MNS_Time::now_utc(), $admin_id, $note, $user_id ),
			$allowed_from
		);
		$sql          = "UPDATE {$table} SET status = %s, reviewed_at = %s, reviewed_by = %d, reject_note = NULLIF(%s, '') WHERE user_id = %d AND status IN ({$placeholders})"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows         = $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( 1 !== (int) $rows ) {
			throw MNS_Error::bad_state( 'این درخواست در وضعیت مناسب برای این اقدام نیست.' );
		}
	}

	/**
	 * Remove stored upload files from disk after a failed application (privacy: no orphans).
	 *
	 * @param array<string,int> $file_ids File ids by kind.
	 */
	private static function discard_files( array $file_ids ): void {
		foreach ( $file_ids as $id ) {
			$row = MNS_Files::get( (int) $id );
			if ( is_array( $row ) ) {
				$path = MNS_Files::abs_path( $row );
				if ( $path ) {
					wp_delete_file( $path );
				}
			}
		}
	}
}
