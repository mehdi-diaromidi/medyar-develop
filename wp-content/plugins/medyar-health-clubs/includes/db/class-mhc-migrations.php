<?php
/**
 * Versioned schema migrations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Migrations {

	public const OPTION_VERSION = 'mhc_schema_version';
	public const OPTION_LOG     = 'mhc_migration_log';
	public const LOCK_NAME      = 'mhc_migrate';

	public static function current_version(): int {
		return max( 0, (int) get_option( self::OPTION_VERSION, 0 ) );
	}

	public static function needs_run(): bool {
		return self::current_version() < MHC_Schema::LATEST;
	}

	public static function tables_ready(): bool {
		return self::current_version() >= MHC_Schema::LATEST;
	}

	/**
	 * @return array{ok:bool,from:int,to:int,errors:array<int,string>,error?:string}
	 */
	public static function run(): array {
		global $wpdb;

		$from = self::current_version();
		$to   = $from;

		$got = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK_NAME, 0 )
		);
		if ( 1 !== $got ) {
			return array(
				'ok'     => false,
				'from'   => $from,
				'to'     => $from,
				'errors' => array( 'locked' ),
				'error'  => 'locked',
			);
		}

		$errors = array();

		try {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			for ( $v = $from + 1; $v <= MHC_Schema::LATEST; $v++ ) {
				if ( 2 === $v || 3 === $v ) {
					$alt = 2 === $v ? self::migrate_v2() : self::migrate_v3();
					if ( ! empty( $alt['errors'] ) ) {
						foreach ( $alt['errors'] as $err ) {
							$errors[] = $err;
						}
						self::append_log(
							array(
								'version' => $v,
								'time'    => time(),
								'ok'      => false,
								'error'   => implode( '; ', $alt['errors'] ),
							)
						);
						break;
					}
					update_option( self::OPTION_VERSION, $v, false );
					$to = $v;
					self::append_log(
						array(
							'version' => $v,
							'time'    => time(),
							'ok'      => true,
							'note'    => 2 === $v ? 'invite_code NULL + club_user unique' : 'courses for saved patients (mns_patient_id)',
						)
					);
					continue;
				}

				$statements = MHC_Schema::sql( $v );
				if ( empty( $statements ) ) {
					$errors[] = sprintf( 'No SQL for schema version %d', $v );
					break;
				}

				foreach ( $statements as $sql ) {
					dbDelta( $sql );
				}

				$verify = self::verify_tables( MHC_Schema::tables_for( $v ) );
				if ( ! empty( $verify['errors'] ) ) {
					foreach ( $verify['errors'] as $err ) {
						$errors[] = $err;
					}
					self::append_log(
						array(
							'version' => $v,
							'time'    => time(),
							'ok'      => false,
							'error'   => implode( '; ', $verify['errors'] ),
						)
					);
					break;
				}

				update_option( self::OPTION_VERSION, $v, false );
				$to = $v;
				self::append_log(
					array(
						'version'        => $v,
						'time'           => time(),
						'ok'             => true,
						'tables_created' => $verify['present'],
					)
				);
			}
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK_NAME ) );
		}

		return array(
			'ok'     => empty( $errors ),
			'from'   => $from,
			'to'     => $to,
			'errors' => $errors,
		);
	}

	/**
	 * Schema v2: nullable invite_code; UNIQUE (club,user_id) on doctors/patients.
	 *
	 * @return array{errors:array<int,string>}
	 */
	private static function migrate_v2(): array {
		global $wpdb;
		$errors  = array();
		$doctors = MHC_DB::table( 'doctors' );
		$patients = MHC_DB::table( 'patients' );

		// invite_code: allow NULL (multiple pending doctors without a code).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "ALTER TABLE {$doctors} MODIFY invite_code varchar(32) DEFAULT NULL" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$doctors} SET invite_code = NULL WHERE invite_code = ''" );

		foreach ( array( $doctors, $patients ) as $table ) {
			$indexes = $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$has_user_unique = false;
			$has_club_user   = false;
			if ( is_array( $indexes ) ) {
				foreach ( $indexes as $idx ) {
					$key = (string) ( $idx['Key_name'] ?? '' );
					$col = (string) ( $idx['Column_name'] ?? '' );
					$non = (int) ( $idx['Non_unique'] ?? 1 );
					if ( 'user_id' === $key && 0 === $non ) {
						$has_user_unique = true;
					}
					if ( 'club_user' === $key ) {
						$has_club_user = true;
					}
					unset( $col );
				}
			}
			if ( $has_user_unique ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ok = $wpdb->query( "ALTER TABLE {$table} DROP INDEX user_id" );
				if ( false === $ok ) {
					$errors[] = 'DROP INDEX user_id failed on ' . $table . ': ' . $wpdb->last_error;
				}
			}
			if ( ! $has_club_user ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ok = $wpdb->query( "ALTER TABLE {$table} ADD UNIQUE KEY club_user (club,user_id)" );
				if ( false === $ok ) {
					$errors[] = 'ADD UNIQUE club_user failed on ' . $table . ': ' . $wpdb->last_error;
				}
			}
		}

		return array( 'errors' => $errors );
	}

	/**
	 * Schema v3: a course can be for one of the account's saved patients (nursing «کاربران من»).
	 * mns_patient_id = 0 is the account holder; patients get one profile per (account, patient).
	 *
	 * @return array{errors:array<int,string>}
	 */
	private static function migrate_v3(): array {
		global $wpdb;
		$errors   = array();
		$patients = MHC_DB::table( 'patients' );
		$courses  = MHC_DB::table( 'courses' );
		foreach ( array( $patients, $courses ) as $table ) {
			$has = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'mns_patient_id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $has ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ok = $wpdb->query( "ALTER TABLE {$table} ADD COLUMN mns_patient_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER " . ( $table === $patients ? 'user_id' : 'patient_user_id' ) );
				if ( false === $ok ) {
					$errors[] = 'ADD COLUMN mns_patient_id failed on ' . $table . ': ' . $wpdb->last_error;
				}
			}
		}
		if ( $errors ) {
			return array( 'errors' => $errors );
		}
		$keys = array();
		foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM {$patients}", ARRAY_A ) as $idx ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$keys[ (string) ( $idx['Key_name'] ?? '' ) ] = true;
		}
		if ( ! isset( $keys['club_user_patient'] ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ok = $wpdb->query( "ALTER TABLE {$patients} ADD UNIQUE KEY club_user_patient (club,user_id,mns_patient_id)" );
			if ( false === $ok ) {
				$errors[] = 'ADD UNIQUE club_user_patient failed: ' . $wpdb->last_error;
			}
		}
		foreach ( array( 'club_user', 'user_id' ) as $old ) {
			if ( empty( $errors ) && isset( $keys[ $old ] ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ok = $wpdb->query( "ALTER TABLE {$patients} DROP INDEX {$old}" );
				if ( false === $ok ) {
					$errors[] = 'DROP INDEX ' . $old . ' failed: ' . $wpdb->last_error;
				}
			}
		}
		$ckeys = array();
		foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM {$courses}", ARRAY_A ) as $idx ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ckeys[ (string) ( $idx['Key_name'] ?? '' ) ] = true;
		}
		if ( ! isset( $ckeys['user_patient'] ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$courses} ADD KEY user_patient (patient_user_id,mns_patient_id)" );
		}
		return array( 'errors' => $errors );
	}

	/**
	 * @param array<int,string> $short_names Short table names.
	 * @return array{present:array<int,string>,errors:array<int,string>}
	 */
	private static function verify_tables( array $short_names ): array {
		global $wpdb;
		$present = array();
		$errors  = array();
		foreach ( $short_names as $name ) {
			$full = MHC_DB::table( $name );
			$hit  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) );
			if ( $hit === $full ) {
				$present[] = $name;
			} else {
				$errors[] = 'Missing table: ' . $full;
			}
		}
		return array(
			'present' => $present,
			'errors'  => $errors,
		);
	}

	/**
	 * @param array<string,mixed> $row Log row.
	 */
	private static function append_log( array $row ): void {
		$log = get_option( self::OPTION_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		$log[] = $row;
		$log   = array_slice( $log, -20 );
		update_option( self::OPTION_LOG, $log, false );
	}
}
