<?php
/**
 * Admin close course: result + SMS + earnings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Course_Close {

	public const RESULTS = array(
		'controlled'     => 'کنترل‌شده',
		'not_controlled' => 'کنترل‌نشده',
		'in_person'      => 'نیاز به ویزیت حضوری',
	);

	/** Patient-facing badge line for closed courses (P-10 / P-11). */
	public const RESULT_BADGES = array(
		'controlled'     => 'پایان · فشار کنترل شد',
		'not_controlled' => 'پایان · فشار کنترل نشد',
		'in_person'      => 'پایان · نیاز به مراجعه‌ی حضوری',
	);

	public static function result_badge( string $result ): string {
		return self::RESULT_BADGES[ $result ] ?? ( self::RESULTS[ $result ] ?? 'پایان دوره' );
	}

	public static function result_short( string $result ): string {
		$map = array(
			'controlled'     => 'فشار کنترل شد',
			'not_controlled' => 'فشار کنترل نشد',
			'in_person'      => 'نیاز به مراجعه‌ی حضوری',
		);
		return $map[ $result ] ?? ( self::RESULTS[ $result ] ?? '—' );
	}

	/**
	 * @param array<string,mixed> $input result + result_note.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function close( int $course_id, array $input ) {
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$course = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $course ) ) {
			return new WP_Error( 'mhc_close', 'دوره یافت نشد.' );
		}
		if ( 'closed' === (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_close', 'این دوره قبلاً بسته شده است.' );
		}
		if ( 'awaiting_result' !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_close', 'فقط در وضعیت انتظار نتیجه می‌توان دوره را بست.' );
		}
		$result = sanitize_key( (string) ( $input['result'] ?? '' ) );
		if ( ! isset( self::RESULTS[ $result ] ) ) {
			return new WP_Error( 'mhc_close', 'نتیجه نامعتبر است.' );
		}
		$note = sanitize_textarea_field( (string) ( $input['result_note'] ?? '' ) );
		$now  = MHC_Clock::now_utc();
		$updated = MHC_Course_Machine::transition(
			$course_id,
			'closed',
			array(
				'result'      => $result,
				'result_note' => $note,
				'closed_at'   => $now,
			)
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		$uid  = (int) ( $updated['patient_user_id'] ?? 0 );
		$name = trim( (string) get_user_meta( $uid, 'first_name', true ) );
		if ( '' === $name ) {
			$name = 'بیمار';
		}
		$url  = add_query_arg(
			array(
				'mhc_panel' => 'patient',
				'mhc_page'  => 'course',
				'course'    => $course_id,
			),
			MHC_Pages::club_url()
		);
		$phone = MHC_Sms::user_phone( $uid );
		MHC_Sms::send(
			'patient_course_closed',
			$phone,
			array(
				'name' => $name,
				'url'  => $url,
			),
			'mhc:course_closed:' . $course_id
		);

		$earn = MHC_Earnings::ensure_for_course( $course_id );
		return array(
			'course'   => $updated,
			'earning'  => is_wp_error( $earn ) ? array( 'error' => $earn->get_error_message() ) : $earn,
			'earn_ok'  => ! is_wp_error( $earn ),
		);
	}

	/**
	 * Set / clear coordinating nurse.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function set_nurse( int $course_id, int $nurse_user_id ) {
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$course = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $course ) ) {
			return new WP_Error( 'mhc_nurse', 'دوره یافت نشد.' );
		}
		if ( $nurse_user_id > 0 ) {
			if ( ! self::is_approved_nurse( $nurse_user_id ) ) {
				return new WP_Error( 'mhc_nurse', 'پرستار تأییدشده نیست.' );
			}
		}
		$now = MHC_Clock::now_utc();
		$wpdb->update(
			$ct,
			array(
				'nurse_user_id' => $nurse_user_id > 0 ? $nurse_user_id : null,
				'updated_at'    => $now,
			),
			array( 'id' => $course_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
		MHC_Audit::log(
			'nurse_assigned',
			'course',
			$course_id,
			array( 'nurse_user_id' => (int) ( $course['nurse_user_id'] ?? 0 ) ),
			array( 'nurse_user_id' => $nurse_user_id )
		);
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$ct} WHERE id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : $course;
	}

	public static function is_approved_nurse( int $user_id ): bool {
		if ( $user_id < 1 ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return false;
		}
		if ( class_exists( 'MNS_DB', false ) && is_callable( array( 'MNS_DB', 'table' ) ) ) {
			global $wpdb;
			$st = (string) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT status FROM ' . MNS_DB::table( 'nurses' ) . ' WHERE user_id = %d LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					$user_id
				)
			);
			if ( 'approved' === $st ) {
				return true;
			}
			if ( '' !== $st ) {
				return false;
			}
		}
		if ( class_exists( 'MNS_Roles', false ) && is_callable( array( 'MNS_Roles', 'user_is_nurse' ) ) ) {
			return (bool) MNS_Roles::user_is_nurse( $user_id );
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		return in_array( 'mns_nurse', (array) $user->roles, true );
	}

	/**
	 * @return array<int,array{id:int,name:string}>
	 */
	public static function search_nurses( string $q, int $limit = 20 ): array {
		$q     = trim( $q );
		$limit = max( 1, min( 50, $limit ) );
		$out   = array();

		// Prefer nursing plugin approved roster when available.
		if ( class_exists( 'MNS_DB', false ) && is_callable( array( 'MNS_DB', 'table' ) ) ) {
			global $wpdb;
			$nt = MNS_DB::table( 'nurses' );
			$sql = "SELECT n.user_id FROM {$nt} n WHERE n.status = 'approved'";
			$params = array();
			if ( '' !== $q ) {
				$sql .= " AND (n.user_id IN (SELECT ID FROM {$wpdb->users} WHERE display_name LIKE %s OR user_login LIKE %s OR user_email LIKE %s))";
				$like = '%' . $wpdb->esc_like( $q ) . '%';
				$params = array( $like, $like, $like );
			}
			$sql .= ' ORDER BY n.user_id ASC LIMIT %d';
			$params[] = $limit * 3;
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$ids = $params
				? $wpdb->get_col( $wpdb->prepare( $sql, $params ) )
				: $wpdb->get_col( $wpdb->prepare( $sql, $limit * 3 ) );
			$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
			if ( $ids ) {
				// Batch load users once (avoid N+1 get_userdata / nurse status re-checks).
				$users = get_users(
					array(
						'include' => array_slice( $ids, 0, max( $limit * 2, 1 ) ),
						'number'  => $limit * 2,
						'orderby' => 'display_name',
						'order'   => 'ASC',
					)
				);
				foreach ( $users as $u ) {
					$roles = (array) $u->roles;
					if ( in_array( 'administrator', $roles, true ) ) {
						continue;
					}
					$out[] = array(
						'id'   => (int) $u->ID,
						'name' => (string) $u->display_name,
					);
					if ( count( $out ) >= $limit ) {
						return $out;
					}
				}
			}
			if ( $out ) {
				return $out;
			}
		}

		$args = array(
			'role'    => 'mns_nurse',
			'number'  => $limit,
			'orderby' => 'display_name',
			'order'   => 'ASC',
		);
		if ( '' !== $q ) {
			$args['search']         = '*' . $q . '*';
			$args['search_columns'] = array( 'display_name', 'user_login', 'user_email' );
		}
		foreach ( get_users( $args ) as $u ) {
			if ( ! self::is_approved_nurse( (int) $u->ID ) ) {
				continue;
			}
			$out[] = array(
				'id'   => (int) $u->ID,
				'name' => (string) $u->display_name,
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}
}
