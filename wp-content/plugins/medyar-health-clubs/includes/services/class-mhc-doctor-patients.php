<?php
/**
 * Doctor "my patients" list (D-04).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Doctor_Patients {

	/**
	 * Filter chip groups for the list UI.
	 *
	 * @return array<string,array{label:string,statuses:array<int,string>}>
	 */
	public static function filters(): array {
		return array(
			'all'         => array(
				'label'    => 'همه',
				'statuses' => array(),
			),
			'review'      => array(
				'label'    => 'آماده بررسی',
				'statuses' => array( 'review', 'review_after' ),
			),
			'monitoring'  => array(
				'label'    => 'در حال پایش',
				'statuses' => array( 'monitoring', 'scheduling', 'intake', 'prescribed', 'repeat_pending' ),
			),
			'pending_pay' => array(
				'label'    => 'در انتظار پرداخت',
				'statuses' => array( 'pending_payment', 'awaiting_doctor' ),
			),
			'closed'      => array(
				'label'    => 'پایان',
				'statuses' => array( 'closed', 'awaiting_result', 'expired' ),
			),
		);
	}

	/**
	 * @return array{rows:array<int,array<string,mixed>>,counts:array<string,int>,total:int,pages:int}
	 */
	public static function query( int $doctor_id, string $filter, string $q, int $page, int $per_page = 20 ): array {
		$filters = self::filters();
		$filter  = isset( $filters[ $filter ] ) ? $filter : 'all';
		$page    = max( 1, $page );
		$per_page = max( 1, min( 50, $per_page ) );
		$counts  = self::counts( $doctor_id );
		if ( $doctor_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return array(
				'rows'   => array(),
				'counts' => $counts,
				'total'  => 0,
				'pages'  => 1,
			);
		}

		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$pt = MHC_DB::table( 'patients' );
		$st = MHC_DB::table( 'slots' );
		$where = array( 'c.doctor_id = %d', "c.club = 'bp'" );
		$args  = array( $doctor_id );
		$statuses = $filters[ $filter ]['statuses'];
		if ( $statuses ) {
			$in = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			$where[] = "c.status IN ($in)";
			foreach ( $statuses as $s ) {
				$args[] = $s;
			}
		}
		$q = trim( $q );
		if ( '' !== $q && class_exists( 'MNS_Format', false ) ) {
			$q = MNS_Format::to_latin_digits( $q ); // «۰۹۱۲» typed on a Persian keyboard.
		}
		$join_users = '';
		if ( '' !== $q ) {
			$like = '%' . $wpdb->esc_like( $q ) . '%';
			$digits = preg_replace( '/\D+/', '', $q );
			$join_users = "LEFT JOIN {$wpdb->users} u ON u.ID = c.patient_user_id
				LEFT JOIN {$wpdb->usermeta} um_fn ON um_fn.user_id = c.patient_user_id AND um_fn.meta_key = 'first_name'
				LEFT JOIN {$wpdb->usermeta} um_ln ON um_ln.user_id = c.patient_user_id AND um_ln.meta_key = 'last_name'
				LEFT JOIN {$wpdb->usermeta} um_ph ON um_ph.user_id = c.patient_user_id AND um_ph.meta_key IN ('billing_phone','phone','mobile')";
			$where[] = '(um_fn.meta_value LIKE %s OR um_ln.meta_value LIKE %s OR u.display_name LIKE %s OR p.first_name LIKE %s OR p.last_name LIKE %s OR um_ph.meta_value LIKE %s)';
			$args[]  = $like;
			$args[]  = $like;
			$args[]  = $like;
			$args[]  = $like;
			$args[]  = $like;
			$args[]  = '' !== $digits ? ( '%' . $wpdb->esc_like( $digits ) . '%' ) : $like;
		}

		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(DISTINCT c.id) FROM {$ct} c
			LEFT JOIN {$pt} p ON p.user_id = c.patient_user_id AND p.club = 'bp' AND p.mns_patient_id = c.mns_patient_id
			{$join_users}
			WHERE {$sql_where}";
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$pages = max( 1, (int) ceil( $total / $per_page ) );
		$offset = ( $page - 1 ) * $per_page;

		$list_sql = "SELECT c.*, p.gender AS p_gender, p.birth_date AS p_birth, p.first_name AS p_first, p.last_name AS p_last
			FROM {$ct} c
			LEFT JOIN {$pt} p ON p.user_id = c.patient_user_id AND p.club = 'bp' AND p.mns_patient_id = c.mns_patient_id
			{$join_users}
			WHERE {$sql_where}
			ORDER BY CASE WHEN c.status IN ('review','review_after') THEN 0 ELSE 1 END ASC, c.updated_at DESC
			LIMIT %d OFFSET %d";
		$list_args = array_merge( $args, array( $per_page, $offset ) );
		$raw = $wpdb->get_results( $wpdb->prepare( $list_sql, ...$list_args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$rows = array();
		foreach ( (array) $raw as $course ) {
			if ( ! is_array( $course ) ) {
				continue;
			}
			$rows[] = self::enrich_row( $course, $st );
		}

		return array(
			'rows'   => $rows,
			'counts' => $counts,
			'total'  => $total,
			'pages'  => $pages,
		);
	}

	/**
	 * @return array<string,int>
	 */
	public static function counts( int $doctor_id ): array {
		$out = array(
			'all'         => 0,
			'review'      => 0,
			'monitoring'  => 0,
			'pending_pay' => 0,
			'closed'      => 0,
		);
		if ( $doctor_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return $out;
		}
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, COUNT(*) AS n FROM {$ct} WHERE doctor_id = %d AND club = 'bp' GROUP BY status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id
			),
			ARRAY_A
		);
		$map = array();
		foreach ( (array) $rows as $r ) {
			$map[ (string) ( $r['status'] ?? '' ) ] = (int) ( $r['n'] ?? 0 );
			$out['all'] += (int) ( $r['n'] ?? 0 );
		}
		foreach ( self::filters() as $key => $meta ) {
			if ( 'all' === $key ) {
				continue;
			}
			$n = 0;
			foreach ( $meta['statuses'] as $st ) {
				$n += (int) ( $map[ $st ] ?? 0 );
			}
			$out[ $key ] = $n;
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $course Course row + patient cols.
	 * @return array<string,mixed>
	 */
	private static function enrich_row( array $course, string $slots_table ): array {
		$uid    = (int) ( $course['patient_user_id'] ?? 0 );
		$cid    = (int) ( $course['id'] ?? 0 );
		$status = (string) ( $course['status'] ?? '' );
		$name   = trim( (string) ( $course['p_first'] ?? '' ) . ' ' . (string) ( $course['p_last'] ?? '' ) );
		if ( '' === $name ) {
			$name = trim( (string) get_user_meta( $uid, 'first_name', true ) . ' ' . (string) get_user_meta( $uid, 'last_name', true ) );
		}
		if ( '' === $name ) {
			$u = get_userdata( $uid );
			$name = $u ? (string) $u->display_name : 'بیمار';
		}
		$age = self::age_from_birth( (string) ( $course['p_birth'] ?? '' ) );
		$gender = (string) ( $course['p_gender'] ?? '' );
		$gender_fa = ( 'female' === $gender ) ? 'زن' : ( ( 'male' === $gender ) ? 'مرد' : '' );
		$meta_bits = array();
		if ( null !== $age ) {
			$meta_bits[] = $age . ' سال';
		}
		if ( '' !== $gender_fa ) {
			$meta_bits[] = $gender_fa;
		}

		$detail = MHC_Labels::course_status( $status );
		$recorded = $total = 0;
		if ( in_array( $status, array( 'monitoring', 'review', 'review_after', 'prescribed', 'repeat_pending' ), true ) ) {
			global $wpdb;
			$round = ( 'review_after' === $status || 'prescribed' === $status ) ? '2' : '1';
			$stats = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS total, SUM(status='recorded') AS recorded FROM {$slots_table} WHERE course_id = %d AND round = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$cid,
					$round
				),
				ARRAY_A
			);
			$total    = (int) ( $stats['total'] ?? 0 );
			$recorded = (int) ( $stats['recorded'] ?? 0 );
			if ( 'review' === $status || 'review_after' === $status ) {
				$detail = ( 'review_after' === $status ? 'پایش بعد از دارو تمام شد' : 'پایش اولیه تمام شد' )
					. ' · ' . $recorded . ' نوبت از ' . $total;
			} elseif ( 'monitoring' === $status ) {
				$detail = $recorded . ' نوبت ثبت شد · از ' . $total;
			}
		} elseif ( 'pending_payment' === $status ) {
			$detail = 'در انتظار پرداخت';
		}

		$reviewable = in_array( $status, array( 'review', 'review_after' ), true );
		return array(
			'course'     => $course,
			'name'       => $name,
			'meta'       => implode( ' · ', $meta_bits ),
			'status'     => $status,
			'badge'      => in_array( $status, array( 'review', 'review_after' ), true )
				? 'آماده بررسی شما'
				: MHC_Labels::course_status( $status ),
			'detail'     => $detail,
			'updated'    => (string) ( $course['updated_at'] ?? '' ),
			'reviewable' => $reviewable,
			'url'        => MHC_Pages::panel_url( 'doctor', 'course' ) . '&course=' . $cid,
		);
	}

	private static function age_from_birth( string $birth ): ?int {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birth ) ) {
			return null;
		}
		try {
			$b = new DateTimeImmutable( $birth . ' 00:00:00', new DateTimeZone( 'UTC' ) );
			return (int) $b->diff( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->y;
		} catch ( \Throwable $e ) {
			return null;
		}
	}
}
