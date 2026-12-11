<?php
/**
 * Doctor membership: apply, review, suspend, profile.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Doctor_Applications {

	public const CLUB     = 'bp';
	public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		if ( $id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t   = MHC_DB::table( 'doctors' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND club = %s LIMIT 1", $id, self::CLUB ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @param array<string,mixed> $row Doctor row.
	 * @return array<string,array<string,mixed>>
	 */
	public static function files_of( array $row ): array {
		$raw = $row['files'] ?? '';
		if ( is_array( $raw ) ) {
			$decoded = $raw;
		} else {
			$decoded = json_decode( (string) $raw, true );
		}
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		$out = array();
		foreach ( MHC_Doctor_Fields::file_kinds() as $kind ) {
			if ( isset( $decoded[ $kind ] ) && is_array( $decoded[ $kind ] ) && ! empty( $decoded[ $kind ]['rel'] ) ) {
				$out[ $kind ] = $decoded[ $kind ];
			}
		}
		return $out;
	}

	public static function count_status( string $status ): int {
		if ( ! MHC_Migrations::tables_ready() ) {
			return 0;
		}
		global $wpdb;
		$t = MHC_DB::table( 'doctors' );
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE club = %s AND status = %s", self::CLUB, $status ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * @param array<string,mixed> $args status (string|array), search, paged, per_page.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args ): array {
		if ( ! MHC_Migrations::tables_ready() ) {
			return array(
				'rows'  => array(),
				'total' => 0,
			);
		}
		global $wpdb;
		$t        = MHC_DB::table( 'doctors' );
		$statuses = $args['status'] ?? array( 'pending' );
		if ( is_string( $statuses ) ) {
			$statuses = array( $statuses );
		}
		$statuses = array_values( array_filter( array_map( 'sanitize_key', (array) $statuses ) ) );
		$where    = array( 'club = %s' );
		$params   = array( self::CLUB );
		if ( $statuses ) {
			$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			$where[]      = "status IN ({$placeholders})"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $statuses as $st ) {
				$params[] = $st;
			}
		}
		$search = isset( $args['search'] ) ? trim( (string) $args['search'] ) : '';
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = "(first_name LIKE %s OR last_name LIKE %s OR national_id LIKE %s OR mc_number LIKE %s OR invite_code LIKE %s OR CONCAT(first_name, ' ', last_name) LIKE %s)";
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$sql_where = implode( ' AND ', $where );
		$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$sql_where}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$per       = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page      = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$offset    = ( $page - 1 ) * $per;
		$list_args = array_merge( $params, array( $per, $offset ) );
		$rows      = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE {$sql_where} ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", $list_args ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Submit or resubmit a doctor application.
	 *
	 * @param array<string,mixed>                  $data  Posted scalars.
	 * @param array<string,array<string,mixed>>    $files Kind => file meta (already stored).
	 * @return array<string,mixed> Doctor row.
	 * @throws MNS_Error On validation failure.
	 */
	public static function apply( int $user_id, array $data, array $files ): array {
		if ( $user_id < 1 ) {
			throw MNS_Error::auth();
		}
		$existing = MHC_Access::doctor_row( $user_id );
		if ( $existing && in_array( (string) $existing['status'], array( 'pending', 'approved', 'suspended' ), true ) ) {
			throw MNS_Error::conflict( 'ERR_CONFLICT', 'درخواست فعال دارید.' );
		}

		$clean = self::validate_scalars( $data, $existing, true );
		if ( empty( $data['accept_rules'] ) ) {
			throw MNS_Error::validation( 'پذیرش قوانین همکاری پزشکان الزامی است.', 'accept_rules' );
		}
		self::assert_unique_identity( $user_id, $clean['national_id'], $clean['mc_number'] );

		$old_files = $existing ? self::files_of( $existing ) : array();
		// $files already merges temps + kept docs (minus cleared). Do not fall back to $old_files or ×-clear is undone.
		$stored    = self::resolve_files( $files, array(), true );

		$row = MHC_DB::tx(
			static function () use ( $user_id, $clean, $stored, $existing ) {
				global $wpdb;
				$now     = MHC_Clock::now_utc();
				$table   = MHC_DB::table( 'doctors' );
				$payload = array(
					'club'        => self::CLUB,
					'user_id'     => $user_id,
					'status'      => 'pending',
					'first_name'  => $clean['first_name'],
					'last_name'   => $clean['last_name'],
					'national_id' => $clean['national_id'],
					'mc_number'   => $clean['mc_number'],
					'specialty'   => $clean['specialty'],
					'province'    => $clean['province'],
					'city_id'     => $clean['city_id'],
					'address'     => $clean['address'],
					'files'       => wp_json_encode( $stored, JSON_UNESCAPED_UNICODE ),
					'available'   => 1,
					'updated_at'  => $now,
				);
				if ( $existing ) {
					$ok = $wpdb->update(
						$table,
						$payload,
						array(
							'id' => (int) $existing['id'],
						)
					);
					if ( false === $ok ) {
						throw MNS_Error::server( 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.' );
					}
					$cleared = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$table} SET invite_code = NULL, reject_note = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							(int) $existing['id']
						)
					);
					if ( false === $cleared ) {
						throw MNS_Error::server( 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.' );
					}
				} else {
					$payload['created_at'] = $now;
					$ok                    = $wpdb->insert( $table, $payload );
					if ( false === $ok ) {
						throw MNS_Error::server( 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.' );
					}
				}
				$fresh = MHC_Access::doctor_row( $user_id );
				if ( ! $fresh ) {
					throw MNS_Error::server( 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.' );
				}
				return $fresh;
			}
		);

		self::drop_replaced_files( $old_files, $stored );
		self::publish_name( $user_id, $clean['first_name'], $clean['last_name'] );
		update_user_meta( $user_id, 'mhc_doctor_rules_at', MHC_Clock::now_utc() );
		update_user_meta( $user_id, 'mhc_doctor_rules_version', (string) MHC_Settings::get( 'doctor_rules_version' ) );

		MHC_Audit::log( 'doctor_apply', 'doctor', (int) $row['id'], $existing ? self::audit_slice( $existing ) : null, self::audit_slice( $row ) );
		do_action( 'mhc_doctor_applied', $row );
		return $row;
	}

	/**
	 * «افزودن پزشک» by an admin (typed by hand or imported from the site's specialists): the doctor is
	 * saved and approved at once. Only the name is required; every other field may stay empty and be
	 * completed later, but anything that is given must be right.
	 *
	 * @param array<string,mixed>               $data  Scalars (same keys as the application form).
	 * @param array<string,array<string,mixed>> $files Kind => stored file meta.
	 * @return array<string,mixed> The approved doctor row.
	 * @throws MNS_Error On a wrong value or when the account already has a doctor file.
	 */
	public static function admin_add( int $user_id, array $data, array $files, int $admin_id ): array {
		if ( $user_id < 1 || ! get_userdata( $user_id ) ) {
			throw MNS_Error::validation( 'حساب کاربری پیدا نشد.', '' );
		}
		$existing = MHC_Access::doctor_row( $user_id );
		if ( $existing && 'rejected' !== (string) $existing['status'] ) {
			throw MNS_Error::conflict( 'ERR_CONFLICT', 'این حساب از قبل پرونده‌ی پزشک دارد.' );
		}
		$first = self::clean_name( (string) ( $data['first_name'] ?? '' ) );
		$last  = self::clean_name( (string) ( $data['last_name'] ?? '' ) );
		if ( '' === $first ) {
			throw MNS_Error::validation( 'نام را وارد کنید.', 'first_name' );
		}
		if ( '' === $last ) {
			throw MNS_Error::validation( 'نام خانوادگی را وارد کنید.', 'last_name' );
		}
		$digits = static function ( string $raw ): string {
			if ( class_exists( 'MNS_Format', false ) ) {
				$raw = MNS_Format::to_latin_digits( $raw );
			}
			return (string) preg_replace( '/\D+/', '', $raw );
		};
		$nid = $digits( (string) ( $data['national_id'] ?? '' ) );
		if ( '' !== $nid ) {
			$error = class_exists( 'MNS_Nurse_Applications', false ) ? MNS_Nurse_Applications::national_id_error( $nid ) : self::national_id_error( $nid );
			if ( '' !== $error ) {
				throw MNS_Error::validation( $error, 'national_id' );
			}
		}
		$mc = $digits( (string) ( $data['mc_number'] ?? '' ) );
		if ( '' !== $mc && ( strlen( $mc ) < 4 || strlen( $mc ) > 10 ) ) {
			throw MNS_Error::validation( 'شماره‌ی نظام پزشکی باید ۴ تا ۱۰ رقم باشد.', 'mc_number' );
		}
		$specialty = sanitize_text_field( (string) ( $data['specialty'] ?? '' ) );
		if ( '' !== $specialty && ! in_array( $specialty, MHC_Settings::specialties(), true ) ) {
			throw MNS_Error::validation( 'تخصص انتخاب‌شده در فهرست مجاز نیست.', 'specialty' );
		}
		$province = strtoupper( sanitize_text_field( (string) ( $data['province'] ?? '' ) ) );
		$city_id  = sanitize_text_field( (string) ( $data['city_id'] ?? '' ) );
		if ( '' === $province ) {
			$city_id = '';
		} elseif ( '' !== $city_id && ! MHC_Doctor_Fields::city_in_province( $province, $city_id ) ) {
			throw MNS_Error::validation( 'شهر با استان انتخاب‌شده هم‌خوان نیست.', 'city_id' );
		}
		$address = (string) mb_substr( sanitize_text_field( (string) ( $data['address'] ?? '' ) ), 0, 500 );
		$gender  = in_array( (string) ( $data['gender'] ?? '' ), array( 'male', 'female' ), true ) ? (string) $data['gender'] : '';
		self::assert_unique_identity( $user_id, $nid, $mc );
		$stored = self::resolve_files( $files, array(), false );

		$old_files = $existing ? self::files_of( $existing ) : array();
		global $wpdb;
		$table   = MHC_DB::table( 'doctors' );
		$now     = MHC_Clock::now_utc();
		$payload = array(
			'club'        => self::CLUB,
			'user_id'     => $user_id,
			'status'      => 'pending',
			'first_name'  => $first,
			'last_name'   => $last,
			'national_id' => $nid,
			'mc_number'   => $mc,
			'specialty'   => $specialty,
			'province'    => $province,
			'city_id'     => $city_id,
			'address'     => $address,
			'files'       => wp_json_encode( $stored, JSON_UNESCAPED_UNICODE ),
			'available'   => 1,
			'updated_at'  => $now,
		);
		if ( $existing ) {
			$ok = $wpdb->update( $table, $payload, array( 'id' => (int) $existing['id'] ) );
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET invite_code = NULL, reject_note = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = %d", (int) $existing['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$payload['created_at'] = $now;
			$ok                    = $wpdb->insert( $table, $payload );
		}
		$row = MHC_Access::doctor_row( $user_id );
		if ( false === $ok || ! $row ) {
			throw MNS_Error::server( 'ثبت پزشک ممکن نشد. دوباره تلاش کنید.' );
		}
		self::drop_replaced_files( $old_files, $stored );
		if ( '' !== $gender ) {
			update_user_meta( $user_id, 'gender', $gender );
		}
		update_user_meta( $user_id, 'mhc_doctor_added_by', $admin_id );
		MHC_Audit::log( 'doctor_admin_add', 'doctor', (int) $row['id'], $existing ? self::audit_slice( $existing ) : null, self::audit_slice( $row ) + array( 'admin_id' => $admin_id ) );
		return self::approve( (int) $row['id'], $admin_id );
	}

	/**
	 * Fields a doctor row still lacks (labels), for the «ناقص» notes.
	 *
	 * @param array<string,mixed> $row Doctor row.
	 * @return array<int,string>
	 */
	public static function missing_labels( array $row ): array {
		$out = array();
		foreach ( array( 'national_id' => 'کد ملی', 'mc_number' => 'شماره‌ی نظام پزشکی', 'specialty' => 'تخصص', 'province' => 'استان', 'city_id' => 'شهر' ) as $key => $label ) {
			if ( '' === trim( (string) ( $row[ $key ] ?? '' ) ) ) {
				$out[] = $label;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed>               $data Posted scalars. Mobile is ignored.
	 * @param array<string,array<string,mixed>> $files Kind => new meta; missing kinds keep the stored file.
	 * @return array<string,mixed>
	 * @throws MNS_Error On validation failure.
	 */
	public static function update_profile( int $user_id, array $data, array $files ): array {
		$row = MHC_Access::doctor_row( $user_id );
		if ( ! $row || 'approved' !== (string) $row['status'] ) {
			throw MNS_Error::bad_state( 'ویرایش پروفایل فقط برای پزشک تأییدشده ممکن است.' );
		}
		$clean = self::validate_scalars( $data, $row, false );
		self::assert_unique_identity( $user_id, $clean['national_id'], $clean['mc_number'] );

		$old_files = self::files_of( $row );
		// Same as apply: collect_files already applied keep/clear; empty fallback so cleared kinds stay missing.
		$stored    = self::resolve_files( $files, array(), true );
		$before    = self::audit_slice( $row );
		$changed   = array();

		foreach ( array( 'first_name', 'last_name', 'national_id', 'mc_number', 'specialty', 'province', 'city_id', 'address' ) as $key ) {
			if ( (string) ( $row[ $key ] ?? '' ) !== (string) $clean[ $key ] ) {
				$changed[] = $key;
			}
		}
		foreach ( MHC_Doctor_Fields::file_kinds() as $kind ) {
			$old_rel = (string) ( $old_files[ $kind ]['rel'] ?? '' );
			$new_rel = (string) ( $stored[ $kind ]['rel'] ?? '' );
			if ( $old_rel !== $new_rel ) {
				$changed[] = $kind;
			}
		}

		if ( $changed ) {
			global $wpdb;
			$now = MHC_Clock::now_utc();
			$ok  = $wpdb->update(
				MHC_DB::table( 'doctors' ),
				array(
					'first_name'  => $clean['first_name'],
					'last_name'   => $clean['last_name'],
					'national_id' => $clean['national_id'],
					'mc_number'   => $clean['mc_number'],
					'specialty'   => $clean['specialty'],
					'province'    => $clean['province'],
					'city_id'     => $clean['city_id'],
					'address'     => $clean['address'],
					'files'       => wp_json_encode( $stored, JSON_UNESCAPED_UNICODE ),
					'updated_at'  => $now,
				),
				array(
					'id'     => (int) $row['id'],
					'status' => 'approved',
				)
			);
			if ( false === $ok ) {
				throw MNS_Error::server( 'ذخیره‌ی پروفایل ممکن نشد.' );
			}
		}

		$fresh = MHC_Access::doctor_row( $user_id );
		if ( ! $fresh ) {
			throw MNS_Error::server( 'ذخیره‌ی پروفایل ممکن نشد.' );
		}
		if ( 'approved' !== (string) $fresh['status'] ) {
			throw MNS_Error::server( 'وضعیت پزشک نباید با ویرایش پروفایل عوض شود.' );
		}

		if ( $changed ) {
			self::drop_replaced_files( $old_files, $stored );
			self::publish_name( $user_id, $clean['first_name'], $clean['last_name'] );
			MHC_Audit::log( 'doctor_profile', 'doctor', (int) $fresh['id'], $before, self::audit_slice( $fresh ) );
			$sensitive = in_array( 'mc_number', $changed, true );
			if ( ! $sensitive ) {
				foreach ( MHC_Doctor_Fields::file_kinds() as $kind ) {
					if ( in_array( $kind, $changed, true ) ) {
						$sensitive = true;
						break;
					}
				}
			}
			if ( $sensitive ) {
				do_action( 'mhc_doctor_profile_changed', $fresh, $changed );
			}
		}
		return $fresh;
	}

	/**
	 * @return array<string,mixed>
	 * @throws MNS_Error When the row is missing or not pending.
	 */
	public static function approve( int $doctor_id, int $admin_id ): array {
		$row = MHC_DB::tx(
			static function () use ( $doctor_id, $admin_id ) {
				$locked = MHC_DB::lock_row( 'doctors', 'id', $doctor_id );
				if ( ! $locked || self::CLUB !== (string) $locked['club'] || 'pending' !== (string) $locked['status'] ) {
					throw MNS_Error::bad_state( 'این درخواست در وضعیت مناسب برای تأیید نیست.' );
				}
				global $wpdb;
				$table = MHC_DB::table( 'doctors' );
				$now   = MHC_Clock::now_utc();
				$code  = '';
				$saved = false;
				for ( $try = 0; $try < 8; $try++ ) {
					$code   = self::random_invite_code();
					$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE invite_code = %s LIMIT 1", $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					if ( $exists > 0 ) {
						continue;
					}
					$ok = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$table} SET status = %s, invite_code = %s, reviewed_by = %d, reviewed_at = %s, reject_note = NULL, updated_at = %s WHERE id = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							'approved',
							$code,
							$admin_id,
							$now,
							$now,
							$doctor_id,
							'pending'
						)
					);
					if ( 1 === (int) $ok ) {
						$saved = true;
						break;
					}
					if ( false === $ok && false !== strpos( (string) $wpdb->last_error, 'Duplicate' ) ) {
						continue;
					}
					break;
				}
				if ( ! $saved ) {
					throw MNS_Error::server( 'ساخت کد دعوت یکتا ممکن نشد. دوباره تلاش کنید.' );
				}
				$fresh = self::get( $doctor_id );
				if ( ! $fresh ) {
					throw MNS_Error::server( 'تأیید درخواست ممکن نشد.' );
				}
				return $fresh;
			}
		);

		$user = new WP_User( (int) $row['user_id'] );
		if ( $user->exists() ) {
			$user->add_role( MHC_Roles::ROLE_DOCTOR );
		}
		self::publish_name( (int) $row['user_id'], (string) $row['first_name'], (string) $row['last_name'] );
		MHC_Audit::log( 'doctor_approve', 'doctor', (int) $row['id'], null, self::audit_slice( $row ) );
		do_action( 'mhc_doctor_approved', $row, $admin_id );
		return $row;
	}

	/**
	 * @return array<string,mixed>
	 * @throws MNS_Error When the note is empty or the row is not pending.
	 */
	public static function reject( int $doctor_id, int $admin_id, string $note ): array {
		$note = trim( sanitize_textarea_field( $note ) );
		if ( '' === $note ) {
			throw MNS_Error::validation( 'دلیل رد الزامی است.', 'reject_note' );
		}
		if ( function_exists( 'mb_substr' ) ) {
			$note = (string) mb_substr( $note, 0, 500 );
		} else {
			$note = substr( $note, 0, 500 );
		}

		$row  = self::set_status( $doctor_id, 'rejected', $admin_id, $note, array( 'pending' ) );
		$user = new WP_User( (int) $row['user_id'] );
		if ( $user->exists() ) {
			$user->remove_role( MHC_Roles::ROLE_DOCTOR );
		}
		MHC_Audit::log(
			'doctor_reject',
			'doctor',
			(int) $row['id'],
			null,
			array(
				'status'      => 'rejected',
				'reject_note' => $note,
			)
		);
		do_action( 'mhc_doctor_rejected', $row, $note );
		return $row;
	}

	/**
	 * @return array<string,mixed>
	 * @throws MNS_Error When the row is not approved.
	 */
	public static function suspend( int $doctor_id, int $admin_id, string $note = '' ): array {
		$note = trim( $note );
		if ( '' === $note ) {
			throw MNS_Error::validation( 'دلیل تعلیق الزامی است.', 'suspend_note' );
		}
		$row  = self::set_status( $doctor_id, 'suspended', $admin_id, $note, array( 'approved' ) );
		$user = new WP_User( (int) $row['user_id'] );
		if ( $user->exists() ) {
			$user->remove_role( MHC_Roles::ROLE_DOCTOR );
		}
		MHC_Audit::log( 'doctor_suspend', 'doctor', (int) $row['id'], null, array( 'status' => 'suspended', 'note' => $note ) );
		do_action( 'mhc_doctor_suspended', $row, $admin_id );
		return $row;
	}

	/**
	 * Admin update of an approved/suspended doctor profile (scalars + availability).
	 *
	 * @param array<string,mixed> $data Posted scalars (no files).
	 * @return array<string,mixed>
	 * @throws MNS_Error On validation failure.
	 */
	public static function admin_update( int $doctor_id, int $admin_id, array $data, ?int $available = null ): array {
		$row = self::get( $doctor_id );
		if ( ! $row || ! in_array( (string) $row['status'], array( 'approved', 'suspended' ), true ) ) {
			throw MNS_Error::bad_state( 'ویرایش فقط برای پزشک تأییدشده یا تعلیق‌شده ممکن است.' );
		}
		$clean   = self::validate_scalars( $data, $row, false );
		$user_id = (int) $row['user_id'];
		self::assert_unique_identity( $user_id, $clean['national_id'], $clean['mc_number'] );
		$before = self::audit_slice( $row );
		$patch  = array(
			'first_name'  => $clean['first_name'],
			'last_name'   => $clean['last_name'],
			'national_id' => $clean['national_id'],
			'mc_number'   => $clean['mc_number'],
			'specialty'   => $clean['specialty'],
			'province'    => $clean['province'],
			'city_id'     => $clean['city_id'],
			'address'     => $clean['address'],
			'updated_at'  => MHC_Clock::now_utc(),
		);
		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );
		if ( null !== $available ) {
			$patch['available'] = $available ? 1 : 0;
			$formats[]          = '%d';
		}
		global $wpdb;
		$ok = $wpdb->update(
			MHC_DB::table( 'doctors' ),
			$patch,
			array( 'id' => $doctor_id ),
			$formats,
			array( '%d' )
		);
		if ( false === $ok ) {
			throw MNS_Error::server( 'ذخیره‌ی پزشک ممکن نشد.' );
		}
		$fresh = self::get( $doctor_id );
		if ( ! $fresh ) {
			throw MNS_Error::server( 'ذخیره‌ی پزشک ممکن نشد.' );
		}
		self::publish_name( $user_id, $clean['first_name'], $clean['last_name'] );
		$after = self::audit_slice( $fresh );
		$after['admin_id'] = $admin_id;
		MHC_Audit::log( 'doctor_admin_save', 'doctor', $doctor_id, $before, $after );
		return $fresh;
	}

	/**
	 * @return array<string,mixed>
	 * @throws MNS_Error When the row is not suspended.
	 */
	public static function reinstate( int $doctor_id, int $admin_id ): array {
		$row  = self::set_status( $doctor_id, 'approved', $admin_id, '', array( 'suspended' ) );
		$user = new WP_User( (int) $row['user_id'] );
		if ( $user->exists() ) {
			$user->add_role( MHC_Roles::ROLE_DOCTOR );
		}
		MHC_Audit::log( 'doctor_reinstate', 'doctor', (int) $row['id'], null, array( 'status' => 'approved' ) );
		do_action( 'mhc_doctor_reinstated', $row, $admin_id );
		return $row;
	}

	public static function random_invite_code(): string {
		$alphabet = self::ALPHABET;
		$len      = strlen( $alphabet );
		$code     = 'DR-';
		for ( $i = 0; $i < 5; $i++ ) {
			$code .= $alphabet[ random_int( 0, $len - 1 ) ];
		}
		return $code;
	}

	/**
	 * @param array<string,mixed> $data Posted values.
	 * @param array<string,mixed>|null $existing Current row.
	 * @return array{first_name:string,last_name:string,national_id:string,mc_number:string,specialty:string,province:string,city_id:string,address:string}
	 * @throws MNS_Error On validation failure.
	 */
	private static function validate_scalars( array $data, ?array $existing, bool $strict_specialty ): array {
		$first = self::clean_name( (string) ( $data['first_name'] ?? '' ) );
		$last  = self::clean_name( (string) ( $data['last_name'] ?? '' ) );
		if ( '' === $first ) {
			throw MNS_Error::validation( 'نام را وارد کنید.', 'first_name' );
		}
		if ( '' === $last ) {
			throw MNS_Error::validation( 'نام خانوادگی را وارد کنید.', 'last_name' );
		}

		$nid_raw = (string) ( $data['national_id'] ?? '' );
		if ( class_exists( 'MNS_Format', false ) ) {
			$nid_raw = MNS_Format::to_latin_digits( $nid_raw );
		}
		$nid_error = class_exists( 'MNS_Nurse_Applications', false )
			? MNS_Nurse_Applications::national_id_error( $nid_raw )
			: self::national_id_error( $nid_raw );
		if ( '' !== $nid_error ) {
			throw MNS_Error::validation( $nid_error, 'national_id' );
		}
		$nid = (string) preg_replace( '/[^0-9]+/', '', $nid_raw );

		$mc_raw = (string) ( $data['mc_number'] ?? '' );
		if ( class_exists( 'MNS_Format', false ) ) {
			$mc_raw = MNS_Format::to_latin_digits( $mc_raw );
		}
		$mc = (string) preg_replace( '/[^0-9]+/', '', $mc_raw );
		$len = strlen( $mc );
		if ( $len < 4 || $len > 10 ) {
			throw MNS_Error::validation( 'شماره‌ی نظام پزشکی باید ۴ تا ۱۰ رقم باشد.', 'mc_number' );
		}

		$specialty = sanitize_text_field( (string) ( $data['specialty'] ?? '' ) );
		$allowed   = MHC_Settings::specialties();
		$previous  = $existing ? (string) ( $existing['specialty'] ?? '' ) : '';
		if ( '' === $specialty ) {
			throw MNS_Error::validation( 'تخصص را انتخاب کنید.', 'specialty' );
		}
		$known = in_array( $specialty, $allowed, true ) || ( ! $strict_specialty && $specialty === $previous );
		if ( ! $known ) {
			throw MNS_Error::validation( 'تخصص انتخاب‌شده در فهرست مجاز نیست.', 'specialty' );
		}

		$province = strtoupper( sanitize_text_field( (string) ( $data['province'] ?? '' ) ) );
		$city_id  = sanitize_text_field( (string) ( $data['city_id'] ?? '' ) );
		if ( '' === $province ) {
			throw MNS_Error::validation( 'استان را انتخاب کنید.', 'province' );
		}
		if ( '' === $city_id ) {
			throw MNS_Error::validation( 'شهر را انتخاب کنید.', 'city_id' );
		}
		if ( ! MHC_Doctor_Fields::city_in_province( $province, $city_id ) ) {
			throw MNS_Error::validation( 'شهر با استان انتخاب‌شده هم‌خوان نیست.', 'city_id' );
		}

		$address = sanitize_text_field( (string) ( $data['address'] ?? '' ) );
		if ( function_exists( 'mb_substr' ) ) {
			$address = (string) mb_substr( $address, 0, 500 );
		} else {
			$address = substr( $address, 0, 500 );
		}

		return array(
			'first_name'  => $first,
			'last_name'   => $last,
			'national_id' => $nid,
			'mc_number'   => $mc,
			'specialty'   => $specialty,
			'province'    => $province,
			'city_id'     => $city_id,
			'address'     => $address,
		);
	}

	/**
	 * @param array<string,array<string,mixed>> $incoming New uploads keyed by kind (may be partial).
	 * @param array<string,array<string,mixed>> $existing Stored files.
	 * @return array<string,array<string,mixed>>
	 * @throws MNS_Error When a required document is missing.
	 */
	private static function resolve_files( array $incoming, array $existing, bool $required ): array {
		$out = array();
		foreach ( MHC_Doctor_Fields::files() as $kind => $def ) {
			if ( isset( $incoming[ $kind ] ) && is_array( $incoming[ $kind ] ) && MHC_Files::is_safe_rel( (string) ( $incoming[ $kind ]['rel'] ?? '' ) ) ) {
				$out[ $kind ] = self::file_meta( $incoming[ $kind ] );
				continue;
			}
			if ( isset( $existing[ $kind ] ) ) {
				$out[ $kind ] = self::file_meta( $existing[ $kind ] );
				continue;
			}
			if ( $required && ! empty( $def['required'] ) ) {
				throw MNS_Error::validation( 'آپلود این مدرک الزامی است.', $kind );
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $meta Raw meta.
	 * @return array{rel:string,name:string,mime:string,size:int}
	 */
	private static function file_meta( array $meta ): array {
		return array(
			'rel'  => (string) $meta['rel'],
			'name' => sanitize_file_name( (string) ( $meta['name'] ?? 'file' ) ),
			'mime' => sanitize_text_field( (string) ( $meta['mime'] ?? 'application/octet-stream' ) ),
			'size' => absint( $meta['size'] ?? 0 ),
		);
	}

	/**
	 * @param array<string,array<string,mixed>> $old Previous files.
	 * @param array<string,array<string,mixed>> $new New files.
	 */
	private static function drop_replaced_files( array $old, array $new ): void {
		foreach ( $old as $kind => $meta ) {
			$old_rel = (string) ( $meta['rel'] ?? '' );
			$new_rel = (string) ( $new[ $kind ]['rel'] ?? '' );
			if ( '' !== $old_rel && $old_rel !== $new_rel ) {
				MHC_Files::delete_meta( $meta );
			}
		}
	}

	/**
	 * @throws MNS_Error When national id or medical-council number is used by another doctor.
	 */
	private static function assert_unique_identity( int $user_id, string $nid, string $mc ): void {
		global $wpdb;
		$t   = MHC_DB::table( 'doctors' );
		$dup = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT user_id FROM {$t} WHERE club = %s AND national_id = %s AND user_id <> %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::CLUB,
				$nid,
				$user_id
			)
		);
		if ( null !== $dup && '' !== $nid ) {
			throw MNS_Error::validation( 'برای این کد ملی قبلاً درخواست ثبت شده است.', 'national_id' );
		}
		$dup_mc = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT user_id FROM {$t} WHERE club = %s AND mc_number = %s AND user_id <> %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::CLUB,
				$mc,
				$user_id
			)
		);
		if ( null !== $dup_mc && '' !== $mc ) {
			throw MNS_Error::validation( 'این شماره‌ی نظام پزشکی قبلاً ثبت شده است.', 'mc_number' );
		}
	}

	/**
	 * @param array<int,string> $allowed_from Current statuses that may change.
	 * @return array<string,mixed>
	 * @throws MNS_Error When the row is missing or in the wrong state.
	 */
	private static function set_status( int $doctor_id, string $status, int $admin_id, string $note, array $allowed_from ): array {
		global $wpdb;
		$table        = MHC_DB::table( 'doctors' );
		$placeholders = implode( ',', array_fill( 0, count( $allowed_from ), '%s' ) );
		$args         = array_merge(
			array( $status, MHC_Clock::now_utc(), $admin_id, $note, MHC_Clock::now_utc(), $doctor_id, self::CLUB ),
			$allowed_from
		);
		$sql          = "UPDATE {$table} SET status = %s, reviewed_at = %s, reviewed_by = %d, reject_note = NULLIF(%s, ''), updated_at = %s WHERE id = %d AND club = %s AND status IN ({$placeholders})"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows         = $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( 1 !== (int) $rows ) {
			throw MNS_Error::bad_state( 'این درخواست در وضعیت مناسب برای این اقدام نیست.' );
		}
		$fresh = self::get( $doctor_id );
		if ( ! $fresh ) {
			throw MNS_Error::server( 'به‌روزرسانی وضعیت ممکن نشد.' );
		}
		return $fresh;
	}

	private static function clean_name( string $value ): string {
		$value = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( $value ) ) );
		if ( function_exists( 'mb_substr' ) ) {
			return (string) mb_substr( $value, 0, 80 );
		}
		return substr( $value, 0, 80 );
	}

	private static function publish_name( int $user_id, string $first, string $last ): void {
		if ( $user_id < 1 || '' === $first || '' === $last ) {
			return;
		}
		wp_update_user(
			array(
				'ID'           => $user_id,
				'first_name'   => $first,
				'last_name'    => $last,
				'display_name' => $first . ' ' . $last,
			)
		);
	}

	/**
	 * @param array<string,mixed> $row Doctor row.
	 * @return array<string,mixed>
	 */
	private static function audit_slice( array $row ): array {
		$files = self::files_of( $row );
		$rels  = array();
		foreach ( $files as $kind => $meta ) {
			$rels[ $kind ] = (string) ( $meta['rel'] ?? '' );
		}
		return array(
			'status'      => (string) ( $row['status'] ?? '' ),
			'first_name'  => (string) ( $row['first_name'] ?? '' ),
			'last_name'   => (string) ( $row['last_name'] ?? '' ),
			'national_id' => (string) ( $row['national_id'] ?? '' ),
			'mc_number'   => (string) ( $row['mc_number'] ?? '' ),
			'specialty'   => (string) ( $row['specialty'] ?? '' ),
			'province'    => (string) ( $row['province'] ?? '' ),
			'city_id'     => (string) ( $row['city_id'] ?? '' ),
			'address'     => (string) ( $row['address'] ?? '' ),
			'files'       => $rels,
			'invite_code' => (string) ( $row['invite_code'] ?? '' ),
		);
	}

	/**
	 * Local checksum used only if the nursing helper is missing.
	 */
	private static function national_id_error( string $raw ): string {
		$value = (string) preg_replace( '/\D+/', '', $raw );
		if ( '' === $value ) {
			return 'کد ملی را وارد کنید.';
		}
		if ( 10 !== strlen( $value ) ) {
			return 'کد ملی باید دقیقاً ۱۰ رقم باشد.';
		}
		if ( preg_match( '/^(\d)\1{9}$/', $value ) ) {
			return 'کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.';
		}
		$check = (int) $value[9];
		$sum   = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += ( (int) $value[ $i ] ) * ( 10 - $i );
		}
		$r = $sum % 11;
		$ok = ( $r < 2 && $check === $r ) || ( $r >= 2 && $check === ( 11 - $r ) );
		return $ok ? '' : 'کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.';
	}
}
