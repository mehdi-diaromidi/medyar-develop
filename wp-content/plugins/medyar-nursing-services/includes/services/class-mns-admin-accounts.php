<?php
/**
 * Admin patient accounts aggregates (T-L.1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Accounts {

	/**
	 * @param array<string,mixed> $args Filters.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args ): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$it = MNS_DB::table( 'invoices' );

		$view = isset( $args['view'] ) ? sanitize_key( (string) $args['view'] ) : '';
		$q    = isset( $args['s'] ) ? trim( sanitize_text_field( (string) $args['s'] ) ) : '';
		$per  = max( 1, min( 100, isset( $args['per'] ) ? (int) $args['per'] : 20 ) );
		$p    = max( 1, isset( $args['p'] ) ? (int) $args['p'] : 1 );
		$off  = ( $p - 1 ) * $per;

		$having = array();
		$extra  = '';

		if ( 'unpaid' === $view ) {
			$extra = " AND EXISTS (SELECT 1 FROM {$it} i WHERE i.account_user_id = o.account_user_id AND i.status = 'unpaid')";
		} elseif ( 'stale' === $view ) {
			$having[] = 'MAX(o.service_date) < DATE_SUB(CURDATE(), INTERVAL 60 DAY)';
		} elseif ( 'new_month' === $view ) {
			$having[] = "DATE_FORMAT(MIN(o.created_at), '%Y-%m') = DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m')";
		}

		$having_sql = $having ? ( ' HAVING ' . implode( ' AND ', $having ) ) : '';

		$base_from = "FROM {$ot} o WHERE o.account_user_id IS NOT NULL AND o.account_user_id > 0{$extra} GROUP BY o.account_user_id{$having_sql}";

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT o.account_user_id {$base_from}) t" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$list_sql = $wpdb->prepare(
			"SELECT o.account_user_id AS id,
				COUNT(*) AS orders_n,
				MAX(o.service_date) AS last_service,
				MAX(o.created_at) AS last_created
				{$base_from}
				ORDER BY last_service DESC
				LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$per,
			$off
		);
		$rows = $wpdb->get_results( $list_sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = is_array( $rows ) ? $rows : array();
		$rows = self::hydrate( $rows );

		if ( '' !== $q ) {
			$qq    = mb_strtolower( $q );
			$rows  = array_values(
				array_filter(
					$rows,
					static function ( $r ) use ( $qq ) {
						$hay = mb_strtolower(
							(string) ( $r['display_name'] ?? '' ) . ' ' .
							(string) ( $r['phone'] ?? '' ) . ' ' .
							(string) ( $r['patient_names'] ?? '' )
						);
						return false !== mb_strpos( $hay, $qq );
					}
				)
			);
			// When searching, re-count after hydrate filter (page-local is OK for admin search).
			$total = count( $rows );
		}

		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * View counts for list tabs.
	 *
	 * @return array<string,int>
	 */
	public static function view_counts(): array {
		$all     = self::query( array( 'view' => '', 'p' => 1, 'per' => 1 ) );
		$unpaid  = self::query( array( 'view' => 'unpaid', 'p' => 1, 'per' => 1 ) );
		$stale   = self::query( array( 'view' => 'stale', 'p' => 1, 'per' => 1 ) );
		$new_m   = self::query( array( 'view' => 'new_month', 'p' => 1, 'per' => 1 ) );
		return array(
			'all'       => (int) ( $all['total'] ?? 0 ),
			'unpaid'    => (int) ( $unpaid['total'] ?? 0 ),
			'stale'     => (int) ( $stale['total'] ?? 0 ),
			'new_month' => (int) ( $new_m['total'] ?? 0 ),
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function hydrate( array $rows ): array {
		if ( ! $rows ) {
			return $rows;
		}
		$ids = array();
		foreach ( $rows as $r ) {
			$id = (int) ( $r['id'] ?? 0 );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		$ids = array_values( array_unique( $ids ) );
		if ( ! $ids ) {
			return $rows;
		}
		global $wpdb;
		$in = implode( ',', array_map( 'intval', $ids ) );
		$it = MNS_DB::table( 'invoices' );
		$pt = MNS_DB::table( 'patients' );

		$paid = $wpdb->get_results(
			"SELECT account_user_id AS id, COALESCE(SUM(amount),0) AS paid_sum
			FROM {$it} WHERE status = 'paid' AND account_user_id IN ({$in}) GROUP BY account_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$unpaid = $wpdb->get_results(
			"SELECT account_user_id AS id, COALESCE(SUM(amount),0) AS unpaid_sum, COUNT(*) AS unpaid_n
			FROM {$it} WHERE status = 'unpaid' AND account_user_id IN ({$in}) GROUP BY account_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$names = $wpdb->get_results(
			"SELECT owner_user_id AS id, GROUP_CONCAT(name SEPARATOR '، ') AS names
			FROM {$pt} WHERE deleted_at IS NULL AND owner_user_id IN ({$in}) GROUP BY owner_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$paid_m = array();
		foreach ( (array) $paid as $r ) {
			$paid_m[ (int) ( $r['id'] ?? 0 ) ] = (int) ( $r['paid_sum'] ?? 0 );
		}
		$un_m = array();
		foreach ( (array) $unpaid as $r ) {
			$un_m[ (int) ( $r['id'] ?? 0 ) ] = array(
				'amount' => (int) ( $r['unpaid_sum'] ?? 0 ),
				'n'      => (int) ( $r['unpaid_n'] ?? 0 ),
			);
		}
		$nm = array();
		foreach ( (array) $names as $r ) {
			$nm[ (int) ( $r['id'] ?? 0 ) ] = (string) ( $r['names'] ?? '' );
		}

		foreach ( $rows as $i => $r ) {
			$uid  = (int) ( $r['id'] ?? 0 );
			$user = get_userdata( $uid );
			$phone = '';
			if ( class_exists( '\DrPlus\Utils\User', false ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
				$phone = (string) \DrPlus\Utils\User::get_phone( $uid );
			}
			if ( '' === $phone ) {
				foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $mk ) {
					$v = get_user_meta( $uid, $mk, true );
					if ( is_string( $v ) && $v ) {
						$phone = $v;
						break;
					}
				}
			}
			$loyalty = class_exists( 'MNS_Loyalty', true ) ? MNS_Loyalty::for_account( $uid ) : array( 'filled' => 0, 'required' => 5 );
			$rec     = class_exists( 'MNS_Recurring', true ) ? MNS_Recurring::for_account( $uid ) : array();
			$rows[ $i ]['display_name']  = $user ? (string) $user->display_name : ( '#' . $uid );
			$rows[ $i ]['phone']         = $phone;
			$rows[ $i ]['patient_names'] = $nm[ $uid ] ?? '';
			$rows[ $i ]['paid_sum']      = $paid_m[ $uid ] ?? 0;
			$rows[ $i ]['unpaid_sum']    = $un_m[ $uid ]['amount'] ?? 0;
			$rows[ $i ]['unpaid_n']      = $un_m[ $uid ]['n'] ?? 0;
			$rows[ $i ]['loyalty']       = is_array( $loyalty ) ? $loyalty : array();
			$rows[ $i ]['recurring_n']   = is_array( $rec ) ? count( $rec ) : 0;
			$rows[ $i ]['orders_n']      = (int) ( $r['orders_n'] ?? 0 );
			$rows[ $i ]['last_service']  = (string) ( $r['last_service'] ?? '' );
		}
		return $rows;
	}

	/**
	 * Full 360 payload for one account.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function profile( int $uid ): ?array {
		if ( $uid <= 0 ) {
			return null;
		}
		$user = get_userdata( $uid );
		if ( ! $user ) {
			return null;
		}
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$agg = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS orders_n, MAX(service_date) AS last_service, MAX(created_at) AS last_created
				FROM {$ot} WHERE account_user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid
			),
			ARRAY_A
		);
		$hyd = self::hydrate(
			array(
				array(
					'id'           => $uid,
					'orders_n'     => (int) ( $agg['orders_n'] ?? 0 ),
					'last_service' => (string) ( $agg['last_service'] ?? '' ),
					'last_created' => (string) ( $agg['last_created'] ?? '' ),
				),
			)
		);
		$base     = $hyd[0] ?? array( 'id' => $uid );
		$patients = class_exists( 'MNS_Patients', true ) ? MNS_Patients::list_for( $uid ) : array();
		$orows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$ot} WHERE account_user_id = %d ORDER BY service_date DESC, id DESC LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid
			),
			ARRAY_A
		);
		$orows = is_array( $orows ) ? $orows : array();
		if ( class_exists( 'MNS_Admin_Stats', true ) ) {
			$orows = MNS_Admin_Stats::hydrate_orders( $orows );
		}
		$addrs = array();
		foreach ( $orows as $o ) {
			$a = trim( (string) ( $o['address'] ?? '' ) );
			if ( '' === $a ) {
				continue;
			}
			if ( ! isset( $addrs[ $a ] ) ) {
				$addrs[ $a ] = 0;
			}
			$addrs[ $a ]++;
		}
		arsort( $addrs );
		$invoices = class_exists( 'MNS_Invoices', true ) && method_exists( 'MNS_Invoices', 'list_for_account' )
			? MNS_Invoices::list_for_account( $uid, 50 )
			: array();
		$surveys = class_exists( 'MNS_Surveys', true ) ? MNS_Surveys::for_account( $uid ) : array( 'open' => array(), 'done' => array() );
		$notes   = class_exists( 'MNS_Notes', true ) ? MNS_Notes::list( 'patient', $uid, 40 ) : array();
		return array_merge(
			$base,
			array(
				'patients'  => is_array( $patients ) ? $patients : array(),
				'orders'    => $orows,
				'addresses' => $addrs,
				'invoices'  => is_array( $invoices ) ? $invoices : array(),
				'surveys'   => is_array( $surveys ) ? $surveys : array(),
				'notes'     => is_array( $notes ) ? $notes : array(),
				'recurring' => class_exists( 'MNS_Recurring', true ) ? MNS_Recurring::for_account( $uid ) : array(),
			)
		);
	}
}
