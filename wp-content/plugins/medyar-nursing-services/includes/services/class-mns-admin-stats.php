<?php
/**
 * Live admin dashboard / menu counts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Admin_Stats {

	/**
	 * @return array{nurses_pending:int,needs_review:int,urgent_open:int,unassigned:int,today:int,in_progress:int,total:int}
	 */
	public static function bubbles(): array {
		global $wpdb;
		$nurses = MNS_DB::table( 'nurses' );
		$orders = MNS_DB::table( 'orders' );
		$alive_n = class_exists( 'MNS_Trash', true ) ? MNS_Trash::alive_sql( 'n' ) : '1=1';
		$alive_o = class_exists( 'MNS_Trash', true ) ? MNS_Trash::alive_sql() : '1=1';
		$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$nurses} n WHERE n.status = 'pending' AND {$alive_n}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$review  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$orders} WHERE status = 'needs_review' AND {$alive_o}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$unassigned = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$orders} WHERE status = 'submitted' AND (nurse_user_id IS NULL OR nurse_user_id = 0) AND {$alive_o}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$today = MNS_Time::today_tehran();
		// Same rule as the «بورد امروز»: services due today, cancelled ones left out.
		$today_n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$orders} WHERE service_date = %s AND status <> 'cancelled' AND {$alive_o}", $today ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$in_prog = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$orders} WHERE status = 'in_progress' AND {$alive_o}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'nurses_pending' => $pending,
			'needs_review'   => $review,
			'urgent_open'    => $unassigned, // treat unassigned as urgent ops queue.
			'unassigned'     => $unassigned,
			'today'          => $today_n,
			'in_progress'    => $in_prog,
			'total'          => $pending + $review + $unassigned,
		);
	}

	/**
	 * @param array<string,mixed> $args Filters (view, status, unassigned, nurse_id, source,
	 *                                  date_from/to, province, city_id, district_no, category,
	 *                                  service_id, alerts_only, s, orderby, order, per, p).
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query_orders( array $args ): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$joins = '';
		$where = array( class_exists( 'MNS_Trash', true ) ? MNS_Trash::alive_sql( 'o' ) : '1=1' );
		$params = array();

		$view = isset( $args['view'] ) ? sanitize_key( (string) $args['view'] ) : '';
		if ( $view ) {
			$today = MNS_Time::today_tehran();
			switch ( $view ) {
				case 'today':
					$where[]  = 'o.service_date = %s';
					$params[] = $today;
					break;
				case 'unassigned':
					$where[] = "o.status = 'submitted' AND (o.nurse_user_id IS NULL OR o.nurse_user_id = 0)";
					break;
				case 'open': // Everything still on a nurse's hands.
					$where[] = "o.status IN ('assigned','in_progress')";
					break;
				case 'assigned':
					$where[]  = 'o.status = %s';
					$params[] = 'assigned';
					break;
				case 'in_progress':
					$where[]  = 'o.status = %s';
					$params[] = 'in_progress';
					break;
				case 'needs_review':
					$where[]  = 'o.status = %s';
					$params[] = 'needs_review';
					break;
				case 'service_ended':
					$where[]  = 'o.status = %s';
					$params[] = 'service_ended';
					break;
				case 'invoiced':
					$where[]  = 'o.status = %s';
					$params[] = 'invoiced';
					break;
				case 'paid':
					$where[]  = 'o.status = %s';
					$params[] = 'paid';
					break;
				case 'completed':
					$where[]  = 'o.status = %s';
					$params[] = 'completed';
					break;
				case 'cancelled':
					$where[]  = 'o.status = %s';
					$params[] = 'cancelled';
					break;
			}
		}

		$status = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		if ( $status && ! $view ) {
			$where[]  = 'o.status = %s';
			$params[] = $status;
		}
		if ( ! empty( $args['unassigned'] ) && 'unassigned' !== $view ) {
			$where[] = "o.status = 'submitted' AND (o.nurse_user_id IS NULL OR o.nurse_user_id = 0)";
		}
		$nurse = isset( $args['nurse_id'] ) ? (int) $args['nurse_id'] : 0;
		if ( $nurse > 0 ) {
			$where[]  = 'o.nurse_user_id = %d';
			$params[] = $nurse;
		}
		$source = isset( $args['source'] ) ? sanitize_key( (string) $args['source'] ) : '';
		if ( $source ) {
			$where[]  = 'o.source = %s';
			$params[] = $source;
		}
		$from = isset( $args['date_from'] ) ? sanitize_text_field( (string) $args['date_from'] ) : '';
		if ( $from ) {
			$where[]  = 'o.service_date >= %s';
			$params[] = $from;
		}
		$to = isset( $args['date_to'] ) ? sanitize_text_field( (string) $args['date_to'] ) : '';
		if ( $to ) {
			$where[]  = 'o.service_date <= %s';
			$params[] = $to;
		}
		$prov = isset( $args['province'] ) ? strtoupper( sanitize_text_field( (string) $args['province'] ) ) : '';
		if ( $prov ) {
			$where[]  = 'o.province_code = %s';
			$params[] = $prov;
		}
		$city = isset( $args['city_id'] ) ? (int) $args['city_id'] : 0;
		if ( $city > 0 ) {
			$where[]  = 'o.city_id = %d';
			$params[] = $city;
		}
		$dist = isset( $args['district_no'] ) ? (int) $args['district_no'] : 0;
		if ( $dist > 0 ) {
			$where[]  = 'o.district_no = %d';
			$params[] = $dist;
		}
		$svc = isset( $args['service_id'] ) ? (int) $args['service_id'] : 0;
		if ( $svc > 0 ) {
			$where[]  = 'o.service_id = %d';
			$params[] = $svc;
		}
		$cat = isset( $args['category'] ) ? sanitize_key( (string) $args['category'] ) : '';
		if ( $cat ) {
			$st    = MNS_DB::table( 'services' );
			$joins .= " INNER JOIN {$st} svc_f ON svc_f.id = o.service_id ";
			$where[]  = 'svc_f.category = %s';
			$params[] = $cat;
		}
		if ( ! empty( $args['alerts_only'] ) ) {
			// Broad alert set; fine-grained SLA chips use settings thresholds in the UI.
			$where[] = "(
				(o.status = 'needs_review')
				OR (o.status = 'submitted' AND (o.nurse_user_id IS NULL OR o.nurse_user_id = 0) AND o.service_date <= %s)
				OR (o.urgent_flag = 1 AND o.status NOT IN ('cancelled','completed','paid'))
			)";
			$params[] = class_exists( 'MNS_Time', true ) ? MNS_Time::today_tehran() : gmdate( 'Y-m-d' );
		}

		$q = isset( $args['s'] ) ? sanitize_text_field( (string) $args['s'] ) : '';
		if ( '' !== $q ) {
			$pt = MNS_DB::table( 'patients' );
			$joins .= " LEFT JOIN {$pt} pat_s ON pat_s.id = o.patient_id ";
			$joins .= " LEFT JOIN {$wpdb->users} nurse_s ON nurse_s.ID = o.nurse_user_id ";
			$where[]  = '(o.code LIKE %s OR o.contact_phone LIKE %s OR o.address LIKE %s OR pat_s.name LIKE %s OR nurse_s.display_name LIKE %s)';
			$like     = '%' . $wpdb->esc_like( $q ) . '%';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(DISTINCT o.id) FROM {$ot} o {$joins} WHERE {$sql_where}";
		if ( $params ) {
			$count_sql = $wpdb->prepare( $count_sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$orderby = isset( $args['orderby'] ) ? sanitize_key( (string) $args['orderby'] ) : '';
		$order   = ( isset( $args['order'] ) && 'asc' === strtolower( (string) $args['order'] ) ) ? 'ASC' : 'DESC';
		$order_sql = "CASE WHEN o.status = 'needs_review' THEN 0 WHEN o.status = 'submitted' AND (o.nurse_user_id IS NULL OR o.nurse_user_id = 0) THEN 1 ELSE 2 END, o.created_at DESC";
		if ( 'service_date' === $orderby ) {
			$order_sql = "o.service_date {$order}, o.slot_id ASC";
		} elseif ( 'created_at' === $orderby ) {
			$order_sql = "o.created_at {$order}";
		} elseif ( 'status' === $orderby ) {
			$order_sql = "o.status {$order}, o.created_at DESC";
		}

		$per = max( 1, min( 100, isset( $args['per'] ) ? (int) $args['per'] : 20 ) );
		$p   = max( 1, isset( $args['p'] ) ? (int) $args['p'] : 1 );
		$off = ( $p - 1 ) * $per;
		$list_sql = "SELECT o.* FROM {$ot} o {$joins} WHERE {$sql_where} ORDER BY {$order_sql} LIMIT %d OFFSET %d";
		$list_params = array_merge( $params, array( $per, $off ) );
		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Counts for list views.
	 *
	 * @return array<string,int>
	 */
	public static function order_view_counts(): array {
		global $wpdb;
		$ot    = MNS_DB::table( 'orders' );
		$today = MNS_Time::today_tehran();
		$base  = self::count_by_status();
		$unassigned = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ot} WHERE status = 'submitted' AND (nurse_user_id IS NULL OR nurse_user_id = 0)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$today_n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ot} WHERE service_date = %s", $today ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ot}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'all'           => $total,
			'today'         => $today_n,
			'unassigned'    => $unassigned,
			'assigned'      => (int) ( $base['assigned'] ?? 0 ),
			'in_progress'   => (int) ( $base['in_progress'] ?? 0 ),
			'needs_review'  => (int) ( $base['needs_review'] ?? 0 ),
			'service_ended' => (int) ( $base['service_ended'] ?? 0 ),
			'invoiced'      => (int) ( $base['invoiced'] ?? 0 ),
			'paid'          => (int) ( $base['paid'] ?? 0 ),
			'completed'     => (int) ( $base['completed'] ?? 0 ),
			'cancelled'     => (int) ( $base['cancelled'] ?? 0 ),
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function recent_orders( int $limit = 6 ): array {
		$pack = self::query_orders( array( 'per' => $limit, 'p' => 1 ) );
		return $pack['rows'];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function unassigned( int $limit = 6 ): array {
		$pack = self::query_orders( array( 'unassigned' => 1, 'per' => $limit, 'p' => 1 ) );
		return $pack['rows'];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function pending_nurses( int $limit = 6 ): array {
		global $wpdb;
		$t = MNS_DB::table( 'nurses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT n.*, u.display_name FROM {$t} n LEFT JOIN {$wpdb->users} u ON u.ID = n.user_id WHERE n.status = 'pending' ORDER BY n.applied_at ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @return array<string,int>
	 */
	public static function count_by_status(): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS c FROM {$ot} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$out[ (string) $r['status'] ] = (int) $r['c'];
			}
		}
		return $out;
	}

	/**
	 * Batch-hydrate list rows: primary service name, item count, patient name,
	 * nurse name, invoice amount/status. Three IN(...) queries — no N+1.
	 *
	 * @param array<int,array<string,mixed>> $rows Order rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function hydrate_orders( array $rows ): array {
		if ( empty( $rows ) ) {
			return $rows;
		}

		$order_ids   = array();
		$patient_ids = array();
		$nurse_ids   = array();
		$service_ids = array();
		foreach ( $rows as $r ) {
			$oid = (int) ( $r['id'] ?? 0 );
			if ( $oid > 0 ) {
				$order_ids[] = $oid;
			}
			$pid = (int) ( $r['patient_id'] ?? 0 );
			if ( $pid > 0 ) {
				$patient_ids[] = $pid;
			}
			$nid = (int) ( $r['nurse_user_id'] ?? 0 );
			if ( $nid > 0 ) {
				$nurse_ids[] = $nid;
			}
			$sid = (int) ( $r['service_id'] ?? 0 );
			if ( $sid > 0 ) {
				$service_ids[] = $sid;
			}
		}
		$order_ids   = array_values( array_unique( $order_ids ) );
		$patient_ids = array_values( array_unique( $patient_ids ) );
		$nurse_ids   = array_values( array_unique( $nurse_ids ) );
		$service_ids = array_values( array_unique( $service_ids ) );

		global $wpdb;

		$patient_names = array();
		if ( $patient_ids ) {
			$in   = implode( ',', array_map( 'intval', $patient_ids ) );
			$pt   = MNS_DB::table( 'patients' );
			$prows = $wpdb->get_results( "SELECT id, name FROM {$pt} WHERE id IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $prows ) ) {
				foreach ( $prows as $pr ) {
					$patient_names[ (int) $pr['id'] ] = (string) $pr['name'];
				}
			}
		}

		// Account holders: fallback name when the patient row has no usable name.
		$account_names = array();
		$account_ids   = array_values( array_unique( array_filter( array_map( static function ( $r ) { return (int) ( $r['account_user_id'] ?? 0 ); }, $rows ) ) ) );
		if ( $account_ids ) {
			$in    = implode( ',', array_map( 'intval', $account_ids ) );
			$arows = $wpdb->get_results( "SELECT ID, display_name FROM {$wpdb->users} WHERE ID IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $arows as $ar ) {
				$account_names[ (int) $ar['ID'] ] = (string) $ar['display_name'];
			}
		}

		$nurse_names = array();
		if ( $nurse_ids ) {
			$in   = implode( ',', array_map( 'intval', $nurse_ids ) );
			$urows = $wpdb->get_results( "SELECT ID, display_name FROM {$wpdb->users} WHERE ID IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $urows ) ) {
				foreach ( $urows as $ur ) {
					$nurse_names[ (int) $ur['ID'] ] = (string) $ur['display_name'];
				}
			}
		}

		$service_names = array();
		if ( $service_ids ) {
			$in   = implode( ',', array_map( 'intval', $service_ids ) );
			$st   = MNS_DB::table( 'services' );
			$srows = $wpdb->get_results( "SELECT id, name FROM {$st} WHERE id IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $srows ) ) {
				foreach ( $srows as $sr ) {
					$service_names[ (int) $sr['id'] ] = (string) $sr['name'];
				}
			}
		}

		$item_counts  = array();
		$item_extras  = array();
		$invoice_map  = array();
		if ( $order_ids ) {
			$in = implode( ',', array_map( 'intval', $order_ids ) );

			if ( MNS_Migrations::current_version() >= 4 ) {
				$it = MNS_DB::table( 'order_items' );
				$irows = $wpdb->get_results(
					"SELECT order_id, COUNT(*) AS c, SUM(CASE WHEN is_extra = 1 THEN 1 ELSE 0 END) AS extras FROM {$it} WHERE order_id IN ({$in}) GROUP BY order_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					ARRAY_A
				);
				if ( is_array( $irows ) ) {
					foreach ( $irows as $ir ) {
						$item_counts[ (int) $ir['order_id'] ] = (int) $ir['c'];
						$item_extras[ (int) $ir['order_id'] ] = (int) $ir['extras'];
					}
				}
			}

			if ( MNS_Migrations::current_version() >= 2 ) {
				$iv = MNS_DB::table( 'invoices' );
				$vrows = $wpdb->get_results(
					"SELECT i.order_id, i.amount, i.status, i.number, i.id FROM {$iv} i INNER JOIN (
						SELECT order_id, MAX(id) AS mid FROM {$iv} WHERE order_id IN ({$in}) GROUP BY order_id
					) t ON t.mid = i.id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					ARRAY_A
				);
				if ( is_array( $vrows ) ) {
					foreach ( $vrows as $vr ) {
						$invoice_map[ (int) $vr['order_id'] ] = array(
							'invoice_id'     => (int) $vr['id'],
							'invoice_amount' => (int) $vr['amount'],
							'invoice_status' => (string) $vr['status'],
							'invoice_number' => (string) $vr['number'],
						);
					}
				}
			}
		}

		foreach ( $rows as $i => $r ) {
			$oid = (int) ( $r['id'] ?? 0 );
			$pid = (int) ( $r['patient_id'] ?? 0 );
			$nid = (int) ( $r['nurse_user_id'] ?? 0 );
			$sid = (int) ( $r['service_id'] ?? 0 );

			// Patient name → account name → full contact phone (never a masked «4515***0937»).
			$rows[ $i ]['patient_name']    = MNS_Admin_Ui::patient_label(
				$patient_names[ $pid ] ?? '',
				$account_names[ (int) ( $r['account_user_id'] ?? 0 ) ] ?? '',
				(string) ( $r['contact_phone'] ?? '' )
			);
			$rows[ $i ]['nurse_name']      = $nurse_names[ $nid ] ?? '';
			$rows[ $i ]['service_name']    = $service_names[ $sid ] ?? '';
			$rows[ $i ]['items_count']     = $item_counts[ $oid ] ?? ( $sid > 0 ? 1 : 0 );
			$rows[ $i ]['items_extras']    = $item_extras[ $oid ] ?? 0;
			$rows[ $i ]['invoice_id']      = $invoice_map[ $oid ]['invoice_id'] ?? 0;
			$rows[ $i ]['invoice_amount']  = $invoice_map[ $oid ]['invoice_amount'] ?? null;
			$rows[ $i ]['invoice_status']  = $invoice_map[ $oid ]['invoice_status'] ?? '';
			$rows[ $i ]['invoice_number']  = $invoice_map[ $oid ]['invoice_number'] ?? '';
		}

		return $rows;
	}

	/**
	 * Operational board chip for today's orders (T-H.6).
	 *
	 * @param array<string,mixed> $row Hydrated order row.
	 * @return array{key:string,label:string,tone:string}
	 */
	public static function board_chip( array $row ): array {
		if ( self::order_is_late( $row ) ) {
			return array(
				'key'   => 'late',
				'label' => 'تأخیر',
				'tone'  => 'danger',
			);
		}
		if ( self::order_is_unassigned( $row ) ) {
			return array(
				'key'   => 'unassigned',
				'label' => 'بدون پرستار',
				'tone'  => 'danger',
			);
		}
		$status = (string) ( $row['status'] ?? '' );
		if ( 'in_progress' === $status ) {
			return array(
				'key'   => 'in_progress',
				'label' => 'در حال انجام',
				'tone'  => 'ok',
			);
		}
		if ( in_array( $status, array( 'service_ended', 'invoiced', 'paid', 'completed' ), true ) ) {
			return array(
				'key'   => 'ended',
				'label' => 'پایان‌یافته',
				'tone'  => 'neutral',
			);
		}
		if ( 'assigned' === $status ) {
			return array(
				'key'   => 'assigned',
				'label' => 'تخصیص پرستار',
				'tone'  => 'info',
			);
		}
		if ( 'needs_review' === $status ) {
			return array(
				'key'   => 'needs_review',
				'label' => 'نیازمند بررسی',
				'tone'  => 'warn',
			);
		}
		return array(
			'key'   => $status ? $status : 'other',
			'label' => class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::status_label( $status ) : $status,
			'tone'  => 'neutral',
		);
	}

	public static function order_is_unassigned( array $row ): bool {
		return 'submitted' === (string) ( $row['status'] ?? '' ) && empty( $row['nurse_user_id'] );
	}

	public static function order_is_late( array $row ): bool {
		$status = (string) ( $row['status'] ?? '' );
		if ( 'assigned' !== $status ) {
			return false;
		}
		$mins = (int) MNS_Settings::get( 'admin_alert_late_min' );
		if ( $mins <= 0 ) {
			$mins = 30;
		}
		$slot  = (string) ( $row['slot_id'] ?? '' );
		$date  = (string) ( $row['service_date'] ?? '' );
		$start = ( $date && $slot ) ? MNS_Time::slot_start_ts( $date, $slot ) : 0;
		return $start > 0 && MNS_Time::now() >= ( $start + ( $mins * 60 ) );
	}

	public static function order_unassigned_near_start( array $row ): bool {
		if ( ! self::order_is_unassigned( $row ) ) {
			return false;
		}
		$mins = (int) MNS_Settings::get( 'admin_alert_unassigned_min' );
		if ( $mins <= 0 ) {
			$mins = 120;
		}
		$slot  = (string) ( $row['slot_id'] ?? '' );
		$date  = (string) ( $row['service_date'] ?? '' );
		$start = ( $date && $slot ) ? MNS_Time::slot_start_ts( $date, $slot ) : 0;
		return $start > 0 && $start - MNS_Time::now() <= ( $mins * 60 ) && $start > MNS_Time::now();
	}

	/**
	 * Today's orders grouped by open slot id (keys follow slot_options order).
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	public static function today_board_slots(): array {
		$slots  = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::slot_options() : array();
		$board  = array();
		foreach ( array_keys( $slots ) as $sid ) {
			$board[ (string) $sid ] = array();
		}
		$pack = self::query_orders(
			array(
				'view'    => 'today',
				'per'     => 200,
				'p'       => 1,
				'orderby' => 'service_date',
				'order'   => 'asc',
			)
		);
		$rows = self::hydrate_orders( $pack['rows'] );
		foreach ( $rows as $row ) {
			// Today board is for active work — skip cancelled.
			if ( 'cancelled' === (string) ( $row['status'] ?? '' ) ) {
				continue;
			}
			$sid = (string) ( $row['slot_id'] ?? '' );
			if ( ! isset( $board[ $sid ] ) ) {
				if ( '' !== $sid ) {
					$board[ $sid ] = array();
				} else {
					continue;
				}
			}
			$board[ $sid ][] = $row;
		}
		foreach ( $board as $sid => $list ) {
			usort(
				$list,
				static function ( $a, $b ) {
					$ca = (string) ( $a['code'] ?? '' );
					$cb = (string) ( $b['code'] ?? '' );
					return strcmp( $ca, $cb );
				}
			);
			$board[ $sid ] = $list;
		}
		return $board;
	}

	public static function unassigned_near_start_count(): int {
		$pack = self::query_orders( array( 'unassigned' => 1, 'per' => 300, 'p' => 1 ) );
		$n    = 0;
		foreach ( $pack['rows'] as $row ) {
			if ( self::order_unassigned_near_start( $row ) ) {
				++$n;
			}
		}
		return $n;
	}

	public static function late_today_count(): int {
		$pack = self::query_orders( array( 'view' => 'today', 'per' => 200, 'p' => 1 ) );
		$n    = 0;
		foreach ( $pack['rows'] as $row ) {
			if ( self::order_is_late( $row ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * @return array{count:int,amount:int}
	 */
	public static function unpaid_totals(): array {
		global $wpdb;
		if ( ! class_exists( 'MNS_DB', true ) || MNS_Migrations::current_version() < 2 ) {
			return array(
				'count'  => 0,
				'amount' => 0,
			);
		}
		$t = MNS_DB::table( 'invoices' );
		$row = $wpdb->get_row( "SELECT COUNT(*) AS c, COALESCE(SUM(amount),0) AS s FROM {$t} WHERE status = 'unpaid'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'count'  => (int) ( $row['c'] ?? 0 ),
			'amount' => (int) ( $row['s'] ?? 0 ),
		);
	}

	public static function unpaid_followup_count(): int {
		global $wpdb;
		if ( ! class_exists( 'MNS_DB', true ) || MNS_Migrations::current_version() < 2 ) {
			return 0;
		}
		$remind = MNS_Settings::get( 'invoice_remind' );
		$hours  = 72;
		if ( is_array( $remind ) && isset( $remind['after_hours'] ) ) {
			$hours = max( 1, (int) $remind['after_hours'] );
		}
		$cut = gmdate( 'Y-m-d H:i:s', MNS_Time::now() - ( $hours * HOUR_IN_SECONDS ) );
		$t   = MNS_DB::table( 'invoices' );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t} WHERE status = 'unpaid' AND issued_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cut
			)
		);
	}

	public static function stale_nurse_applications_count(): int {
		global $wpdb;
		$t    = MNS_DB::table( 'nurses' );
		$cut  = gmdate( 'Y-m-d H:i:s', MNS_Time::now() - DAY_IN_SECONDS );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t} WHERE status = 'pending' AND applied_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cut
			)
		);
	}

	/**
	 * Actionable alert rows for the dashboard strip.
	 *
	 * @return array<int,array{label:string,url:string,tone:string,count:int}>
	 */
	public static function ops_alerts(): array {
		$near  = self::unassigned_near_start_count();
		$late  = self::late_today_count();
		$unpd  = self::unpaid_followup_count();
		$stale = self::stale_nurse_applications_count();
		$pack  = class_exists( 'MNS_Ops_Cron', true ) ? MNS_Ops_Cron::collect_alert_counts() : array( 'counts' => array() );
		$sms   = (int) ( $pack['counts']['sms_fail'] ?? 0 );
		$wallet = (int) ( $pack['counts']['wallet_fail'] ?? 0 );
		$out   = array();
		if ( $near > 0 ) {
			$out[] = array(
				'label' => 'بدون پرستار با شروع نزدیک',
				'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN ),
				'tone'  => 'danger',
				'count' => $near,
			);
		}
		if ( $late > 0 ) {
			$out[] = array(
				'label' => 'تأخیر شروع خدمت امروز',
				'url'   => MNS_Admin_Ui::url(
					MNS_Admin_Menu::SLUG_MONITOR,
					array(
						'view'        => 'today',
						'alerts_only' => 1,
					)
				),
				'tone'  => 'warn',
				'count' => $late,
			);
		}
		if ( $unpd > 0 ) {
			$out[] = array(
				'label' => 'پرداخت نیازمند پیگیری',
				'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'unpaid' ) ),
				'tone'  => 'warn',
				'count' => $unpd,
			);
		}
		if ( $stale > 0 ) {
			$out[] = array(
				'label' => 'درخواست عضویت بیش از ۲۴ ساعت',
				'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_status' => 'pending' ) ),
				'tone'  => 'info',
				'count' => $stale,
			);
		}
		if ( $sms > 0 ) {
			$out[] = array(
				'label' => 'پیامک ناموفق (۲۴س)',
				'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_SMS ),
				'tone'  => 'warn',
				'count' => $sms,
			);
		}
		if ( $wallet > 0 ) {
			$out[] = array(
				'label' => 'اعتبار کیف پول ناموفق',
				'url'   => MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'nurses' ) ),
				'tone'  => 'danger',
				'count' => $wallet,
			);
		}
		return $out;
	}

	/**
	 * Last 14 calendar days (Tehran) — order count + paid revenue per day.
	 *
	 * @return array<int,array{date:string,label:string,orders:int,revenue:int}>
	 */
	public static function chart_daily_14(): array {
		global $wpdb;
		$tz   = new DateTimeZone( MNS_Time::TZ );
		$end  = MNS_Time::dt( 'today', $tz );
		$days = array();
		for ( $i = 13; $i >= 0; $i-- ) {
			$days[] = $end->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
		}
		$from = $days[0];
		$to   = $days[ count( $days ) - 1 ];

		$order_map = array();
		$ot        = MNS_DB::table( 'orders' );
		$orows     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(created_at) AS d, COUNT(*) AS c FROM {$ot} WHERE DATE(created_at) >= %s AND DATE(created_at) <= %s GROUP BY DATE(created_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$from,
				$to
			),
			ARRAY_A
		);
		if ( is_array( $orows ) ) {
			foreach ( $orows as $r ) {
				$order_map[ (string) $r['d'] ] = (int) $r['c'];
			}
		}

		$rev_map = array();
		if ( MNS_Migrations::current_version() >= 2 ) {
			$pt    = MNS_DB::table( 'payments' );
			$prows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT DATE(created_at) AS d, COALESCE(SUM(amount),0) AS s FROM {$pt} WHERE DATE(created_at) >= %s AND DATE(created_at) <= %s GROUP BY DATE(created_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$from,
					$to
				),
				ARRAY_A
			);
			if ( is_array( $prows ) ) {
				foreach ( $prows as $r ) {
					$rev_map[ (string) $r['d'] ] = (int) $r['s'];
				}
			}
		}

		$out = array();
		foreach ( $days as $d ) {
			$label = class_exists( 'MNS_Admin_Ui', true )
				? MNS_Admin_Ui::jdate( $d . ' 12:00:00' )
				: $d;
			$out[] = array(
				'date'    => $d,
				'label'   => $label,
				'orders'  => $order_map[ $d ] ?? 0,
				'revenue' => $rev_map[ $d ] ?? 0,
			);
		}
		return $out;
	}

	/**
	 * Simple dual-series SVG for 14-day ops chart (orders + revenue).
	 *
	 * @param array<int,array{date:string,label:string,orders:int,revenue:int}> $series chart_daily_14().
	 */
	public static function chart_svg_14( array $series ): string {
		if ( empty( $series ) ) {
			return '';
		}
		// UI polish: bars = orders, line = paid revenue; short Jalali day labels; native tooltips per day.
		$w       = 720;
		$h       = 220;
		$pad     = array( 't' => 22, 'r' => 16, 'b' => 30, 'l' => 16 );
		$inner_w = $w - $pad['l'] - $pad['r'];
		$inner_h = $h - $pad['t'] - $pad['b'];
		$max_o   = max( 1, max( array_column( $series, 'orders' ) ) );
		$max_r   = max( 1, max( array_column( $series, 'revenue' ) ) );
		$n       = count( $series );
		$slot_w  = $inner_w / max( 1, $n );
		$bw      = max( 6, $slot_w * 0.5 );

		$grid = '';
		for ( $g = 0; $g <= 4; $g++ ) {
			$gy    = $pad['t'] + $inner_h * $g / 4;
			$grid .= sprintf( '<line x1="%1$d" x2="%2$d" y1="%3$.1f" y2="%3$.1f" stroke="#f0f0f1" stroke-width="1"/>', $pad['l'], $w - $pad['r'], $gy );
		}

		$pts_r  = array();
		$bars   = '';
		$labels = '';
		$label_every = $n > 10 ? 2 : 1;
		foreach ( $series as $i => $pt ) {
			$cx  = $pad['l'] + $slot_w * $i + $slot_w / 2;
			$ord = (int) $pt['orders'];
			$rev = (int) $pt['revenue'];
			$bh  = ( $ord / $max_o ) * $inner_h;
			$by  = $pad['t'] + $inner_h - $bh;
			$yr  = $pad['t'] + $inner_h - ( ( $rev / $max_r ) * $inner_h );
			$pts_r[] = round( $cx, 1 ) . ',' . round( $yr, 1 );
			$short   = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::chart_label( (string) $pt['label'] ) : (string) $pt['label'];
			$tip     = (string) $pt['label'] . ' — سفارش: ' . ( class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::fa_n( $ord ) : $ord )
				. ' · درآمد: ' . ( class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::money( $rev ) : $rev );
			$bars   .= sprintf(
				'<g><title>%5$s</title><rect x="%1$.1f" y="%6$d" width="%3$.1f" height="%7$d" fill="transparent"/><rect x="%1$.1f" y="%2$.1f" width="%3$.1f" height="%4$.1f" fill="#2271b1" opacity="0.28" rx="2"/></g>',
				$cx - $bw / 2,
				$by,
				$bw,
				max( 0.0, $bh ),
				esc_html( $tip ),
				$pad['t'],
				$inner_h
			);
			if ( $ord > 0 ) {
				$bars .= sprintf(
					'<text x="%1$.1f" y="%2$.1f" text-anchor="middle" font-size="10" fill="#2271b1">%3$s</text>',
					$cx,
					$by - 4,
					esc_html( class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::fa_n( $ord ) : (string) $ord )
				);
			}
			if ( 0 === ( $n - 1 - $i ) % $label_every ) {
				$labels .= sprintf(
					'<text x="%1$.1f" y="%2$d" text-anchor="middle" font-size="10" fill="#646970">%3$s</text>',
					$cx,
					$h - 10,
					esc_html( $short )
				);
			}
		}

		return '<svg class="mns-chart-svg" viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" role="img" aria-label="تعداد سفارش و درآمد ۱۴ روز اخیر">'
			. $grid
			. $bars
			. '<polyline fill="none" stroke="#0f766e" stroke-width="2.5" stroke-linejoin="round" points="' . esc_attr( implode( ' ', $pts_r ) ) . '"/>'
			. $labels
			. '</svg>';
	}

	/**
	 * Nurse list filters (T-I.1).
	 *
	 * @param array<string,mixed> $args Filters.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query_nurses( array $args ): array {
		global $wpdb;
		$nt = MNS_DB::table( 'nurses' );
		$joins = " LEFT JOIN {$wpdb->users} u ON u.ID = n.user_id ";
		$where = array( class_exists( 'MNS_Trash', true ) ? MNS_Trash::alive_sql( 'n' ) : '1=1' );
		$params = array();

		$view = isset( $args['view'] ) ? sanitize_key( (string) $args['view'] ) : '';
		if ( 'pending' === $view || 'approved' === $view || 'suspended' === $view || 'rejected' === $view ) {
			$where[]  = 'n.status = %s';
			$params[] = $view;
		} elseif ( 'accepting' === $view ) {
			$where[] = "n.status = 'approved' AND n.accepting = 1";
		} elseif ( 'no_schedule' === $view ) {
			$nw = MNS_DB::table( 'nurse_week' );
			$joins .= " LEFT JOIN {$nw} nw ON nw.nurse_id = n.user_id ";
			$where[] = 'nw.nurse_id IS NULL';
		} elseif ( 'no_region' === $view ) {
			$nr = MNS_DB::table( 'nurse_regions' );
			$joins .= " LEFT JOIN {$nr} nr0 ON nr0.nurse_id = n.user_id ";
			$where[] = 'nr0.id IS NULL';
		}

		$status = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		if ( $status && ! $view ) {
			$where[]  = 'n.status = %s';
			$params[] = $status;
		}
		$gender = isset( $args['gender'] ) ? sanitize_key( (string) $args['gender'] ) : '';
		if ( $gender ) {
			$where[]  = 'n.gender = %s';
			$params[] = $gender;
		}
		$qual = isset( $args['qualification'] ) ? sanitize_text_field( (string) $args['qualification'] ) : '';
		if ( '' !== $qual ) {
			$where[]  = 'n.qualification = %s';
			$params[] = $qual;
		}
		$exp_min = isset( $args['experience_min'] ) ? (int) $args['experience_min'] : 0;
		if ( $exp_min > 0 ) {
			$where[]  = 'CAST(n.experience AS UNSIGNED) >= %d';
			$params[] = $exp_min;
		}
		$prov = isset( $args['province'] ) ? strtoupper( sanitize_text_field( (string) $args['province'] ) ) : '';
		$city = isset( $args['city_id'] ) ? (int) $args['city_id'] : 0;
		$dist = isset( $args['district_no'] ) ? (int) $args['district_no'] : 0;
		if ( $prov || $city > 0 || $dist > 0 ) {
			$nr = MNS_DB::table( 'nurse_regions' );
			$joins .= " INNER JOIN {$nr} nrf ON nrf.nurse_id = n.user_id ";
			if ( $prov ) {
				$where[]  = 'nrf.province_code = %s';
				$params[] = $prov;
			}
			if ( $city > 0 ) {
				$where[]  = $prov ? '(nrf.city_id = %d OR nrf.city_id = 0)' : 'nrf.city_id = %d';
				$params[] = $city;
			}
			if ( $dist > 0 ) {
				$where[]  = '(nrf.district_no = %d OR nrf.district_no = 0)';
				$params[] = $dist;
			}
		}
		if ( ! empty( $args['services_limited'] ) ) {
			$ns = MNS_DB::table( 'nurse_services' );
			$joins .= " INNER JOIN {$ns} nsl ON nsl.nurse_id = n.user_id ";
		}

		$q = isset( $args['s'] ) ? sanitize_text_field( (string) $args['s'] ) : '';
		if ( '' !== $q ) {
			$digits = preg_replace( '/\D+/', '', $q );
			$phone_uids = array();
			if ( is_string( $digits ) && strlen( $digits ) >= 10 ) {
				$norm = $digits;
				if ( 0 === strpos( $norm, '98' ) && strlen( $norm ) >= 12 ) {
					$norm = '0' . substr( $norm, 2 );
				}
				$meta_keys = array( 'drplus_mobile', 'mobile', 'billing_phone' );
				foreach ( $meta_keys as $mk ) {
					$found = $wpdb->get_col(
						$wpdb->prepare(
							"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s LIMIT 50",
							$mk,
							'%' . $wpdb->esc_like( substr( $norm, -10 ) ) . '%'
						)
					);
					if ( is_array( $found ) ) {
						foreach ( $found as $fid ) {
							$phone_uids[] = (int) $fid;
						}
					}
				}
				$phone_uids = array_values( array_unique( array_filter( $phone_uids ) ) );
			}
			if ( $phone_uids ) {
				$in       = implode( ',', array_map( 'intval', $phone_uids ) );
				$where[]  = "(n.national_id LIKE %s OR n.license_no LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s OR u.user_email LIKE %s OR n.user_id IN ({$in}))";
			} else {
				$where[] = '(n.national_id LIKE %s OR n.license_no LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s OR u.user_email LIKE %s)';
			}
			$like     = '%' . $wpdb->esc_like( $q ) . '%';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(DISTINCT n.user_id) FROM {$nt} n {$joins} WHERE {$sql_where}";
		if ( $params ) {
			$count_sql = $wpdb->prepare( $count_sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$orderby = isset( $args['orderby'] ) ? sanitize_key( (string) $args['orderby'] ) : '';
		$order   = ( isset( $args['order'] ) && 'asc' === strtolower( (string) $args['order'] ) ) ? 'ASC' : 'DESC';
		$from30  = gmdate( 'Y-m-d', MNS_Time::now() - ( 30 * DAY_IN_SECONDS ) );
		if ( class_exists( 'MNS_Time', true ) ) {
			try {
				$tz    = new DateTimeZone( MNS_Time::TZ );
				$from30 = ( MNS_Time::dt( 'today', $tz ) )->modify( '-30 days' )->format( 'Y-m-d' );
			} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}
		$ot = MNS_DB::table( 'orders' );
		$agg_join = " LEFT JOIN (
			SELECT nurse_user_id,
				SUM(CASE WHEN service_date >= '{$from30}' AND status <> 'cancelled' THEN 1 ELSE 0 END) AS orders_30,
				SUM(CASE WHEN service_date >= '{$from30}' AND status = 'cancelled' AND cancel_counts_for_nurse = 1 THEN 1 ELSE 0 END) AS cancel_30
			FROM {$ot} WHERE nurse_user_id IS NOT NULL GROUP BY nurse_user_id
		) oagg ON oagg.nurse_user_id = n.user_id ";
		$order_sql = "FIELD(n.status,'pending','approved','suspended','rejected'), n.applied_at DESC";
		if ( 'applied_at' === $orderby ) {
			$order_sql = "n.applied_at {$order}";
		} elseif ( 'orders_30' === $orderby ) {
			$order_sql = "COALESCE(oagg.orders_30,0) {$order}";
		} elseif ( 'cancel_rate' === $orderby ) {
			$order_sql = "(CASE WHEN (COALESCE(oagg.orders_30,0)+COALESCE(oagg.cancel_30,0))>0 THEN COALESCE(oagg.cancel_30,0)/(COALESCE(oagg.orders_30,0)+COALESCE(oagg.cancel_30,0)) ELSE 0 END) {$order}";
		} elseif ( 'rating' === $orderby ) {
			$order_sql = "n.applied_at {$order}";
		}

		$per = max( 1, min( 100, isset( $args['per'] ) ? (int) $args['per'] : 20 ) );
		$p   = max( 1, isset( $args['p'] ) ? (int) $args['p'] : 1 );
		$off = ( $p - 1 ) * $per;
		$list_sql = "SELECT n.*, u.display_name, u.user_email, u.user_login, COALESCE(oagg.orders_30,0) AS orders_30_sql, COALESCE(oagg.cancel_30,0) AS cancel_30_sql FROM {$nt} n {$joins} {$agg_join} WHERE {$sql_where} GROUP BY n.user_id ORDER BY {$order_sql} LIMIT %d OFFSET %d";
		$list_params = array_merge( $params, array( $per, $off ) );
		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * @return array<string,int>
	 */
	public static function nurse_view_counts(): array {
		global $wpdb;
		$nt = MNS_DB::table( 'nurses' );
		$nw = MNS_DB::table( 'nurse_week' );
		$nr = MNS_DB::table( 'nurse_regions' );
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$nt}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$by = array();
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS c FROM {$nt} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$by[ (string) $r['status'] ] = (int) $r['c'];
			}
		}
		$accepting = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$nt} WHERE status = 'approved' AND accepting = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$no_sched  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$nt} n LEFT JOIN {$nw} w ON w.nurse_id = n.user_id WHERE w.nurse_id IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$no_reg    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$nt} n LEFT JOIN {$nr} r ON r.nurse_id = n.user_id WHERE r.id IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'all'         => $total,
			'pending'     => (int) ( $by['pending'] ?? 0 ),
			'approved'    => (int) ( $by['approved'] ?? 0 ),
			'accepting'   => $accepting,
			'no_schedule' => $no_sched,
			'no_region'   => $no_reg,
			'suspended'   => (int) ( $by['suspended'] ?? 0 ),
			'rejected'    => (int) ( $by['rejected'] ?? 0 ),
		);
	}

	/**
	 * Batch hydrate nurse list rows (regions, phone, orders30, rating, cancel_rate, last activity).
	 *
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function hydrate_nurses( array $rows ): array {
		if ( empty( $rows ) ) {
			return $rows;
		}
		$ids = array();
		foreach ( $rows as $r ) {
			$uid = (int) ( $r['user_id'] ?? 0 );
			if ( $uid > 0 ) {
				$ids[] = $uid;
			}
		}
		$ids = array_values( array_unique( $ids ) );
		if ( empty( $ids ) ) {
			return $rows;
		}
		$in = implode( ',', array_map( 'intval', $ids ) );
		global $wpdb;

		$regions = array();
		$nr = MNS_DB::table( 'nurse_regions' );
		$rrows = $wpdb->get_results( "SELECT nurse_id, province_code, city_id, district_no FROM {$nr} WHERE nurse_id IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $rrows ) ) {
			foreach ( $rrows as $rr ) {
				$nid = (int) $rr['nurse_id'];
				if ( ! isset( $regions[ $nid ] ) ) {
					$regions[ $nid ] = array();
				}
				$regions[ $nid ][] = array(
					'province'    => (string) ( $rr['province_code'] ?? '' ),
					'city_id'     => (int) ( $rr['city_id'] ?? 0 ),
					'district_no' => (int) ( $rr['district_no'] ?? 0 ),
				);
			}
		}

		$from = gmdate( 'Y-m-d', MNS_Time::now() - ( 30 * DAY_IN_SECONDS ) );
		if ( class_exists( 'MNS_Time', true ) ) {
			try {
				$tz   = new DateTimeZone( MNS_Time::TZ );
				$from = ( MNS_Time::dt( 'today', $tz ) )->modify( '-30 days' )->format( 'Y-m-d' );
			} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}
		$ot = MNS_DB::table( 'orders' );
		$orders_30 = array();
		$cancel_n  = array();
		$last_act  = array();
		$orows = $wpdb->get_results(
			"SELECT nurse_user_id,
				SUM(CASE WHEN service_date >= '{$from}' AND status <> 'cancelled' THEN 1 ELSE 0 END) AS done30,
				SUM(CASE WHEN service_date >= '{$from}' AND status = 'cancelled' AND cancel_counts_for_nurse = 1 THEN 1 ELSE 0 END) AS cancel30,
				MAX(COALESCE(NULLIF(ended_at,''), NULLIF(assigned_at,''), NULLIF(created_at,''))) AS last_at
			FROM {$ot} WHERE nurse_user_id IN ({$in}) GROUP BY nurse_user_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( is_array( $orows ) ) {
			foreach ( $orows as $or ) {
				$nid = (int) $or['nurse_user_id'];
				$orders_30[ $nid ] = (int) $or['done30'];
				$cancel_n[ $nid ]  = (int) $or['cancel30'];
				$last_act[ $nid ]  = (string) ( $or['last_at'] ?? '' );
			}
		}

		$ratings = array();
		if ( MNS_Migrations::current_version() >= 2 ) {
			$sv = MNS_DB::table( 'surveys' );
			$srows = $wpdb->get_results(
				"SELECT nurse_user_id, scores FROM {$sv} WHERE nurse_user_id IN ({$in}) AND status = 'submitted' AND scores IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
			$sum = array();
			$cnt = array();
			if ( is_array( $srows ) ) {
				foreach ( $srows as $sr ) {
					$nid = (int) $sr['nurse_user_id'];
					$sc  = json_decode( (string) ( $sr['scores'] ?? '' ), true );
					if ( ! is_array( $sc ) ) {
						continue;
					}
					$vals = array();
					foreach ( array( 'science', 'ethics', 'order' ) as $k ) {
						if ( isset( $sc[ $k ] ) ) {
							$vals[] = (float) $sc[ $k ];
						}
					}
					if ( empty( $vals ) ) {
						continue;
					}
					if ( ! isset( $sum[ $nid ] ) ) {
						$sum[ $nid ] = 0.0;
						$cnt[ $nid ] = 0;
					}
					$sum[ $nid ] += array_sum( $vals ) / count( $vals );
					$cnt[ $nid ]++;
				}
			}
			foreach ( $cnt as $nid => $c ) {
				if ( $c > 0 ) {
					$ratings[ $nid ] = round( $sum[ $nid ] / $c, 1 );
				}
			}
		}

		$phones = array();
		foreach ( $ids as $uid ) {
			$phone = '';
			if ( class_exists( '\DrPlus\Utils\User', false ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
				$phone = (string) \DrPlus\Utils\User::get_phone( $uid );
			}
			if ( '' === $phone ) {
				foreach ( array( 'drplus_mobile', 'mobile', 'billing_phone' ) as $mk ) {
					$v = (string) get_user_meta( $uid, $mk, true );
					if ( '' !== $v ) {
						$phone = $v;
						break;
					}
				}
			}
			$phones[ $uid ] = $phone;
		}

		foreach ( $rows as $i => $r ) {
			$uid = (int) ( $r['user_id'] ?? 0 );
			$done = (int) ( $orders_30[ $uid ] ?? 0 );
			$canc = (int) ( $cancel_n[ $uid ] ?? 0 );
			$rate = ( $done + $canc ) > 0 ? (int) round( 100 * $canc / ( $done + $canc ) ) : 0;
			$regs = $regions[ $uid ] ?? array();
			$labels = array();
			foreach ( $regs as $reg ) {
				$labels[] = class_exists( 'MNS_Admin_Ui', true )
					? MNS_Admin_Ui::area_label( (string) $reg['province'], (int) $reg['city_id'], (int) $reg['district_no'] )
					: '';
			}
			$labels = array_values( array_filter( array_unique( $labels ) ) );
			$rows[ $i ]['phone']          = $phones[ $uid ] ?? '';
			$rows[ $i ]['regions']        = $regs;
			$rows[ $i ]['region_labels']  = $labels;
			$rows[ $i ]['orders_30']      = $done;
			$rows[ $i ]['cancel_rate']    = $rate;
			$rows[ $i ]['rating']         = $ratings[ $uid ] ?? null;
			$rows[ $i ]['last_activity']  = $last_act[ $uid ] ?? '';
			$rows[ $i ]['services_limited'] = false;
		}

		$ns = MNS_DB::table( 'nurse_services' );
		$sids = $wpdb->get_col( "SELECT DISTINCT nurse_id FROM {$ns} WHERE nurse_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$limited = array();
		if ( is_array( $sids ) ) {
			foreach ( $sids as $sid ) {
				$limited[ (int) $sid ] = true;
			}
		}
		foreach ( $rows as $i => $r ) {
			$uid = (int) ( $r['user_id'] ?? 0 );
			$rows[ $i ]['services_limited'] = ! empty( $limited[ $uid ] );
		}

		return $rows;
	}

	/**
	 * Performance snapshot for nurse 360 (90 days).
	 *
	 * @return array<string,mixed>
	 */
	public static function nurse_performance( int $uid ): array {
		$out = array(
			'by_status'      => array(),
			'completed'      => 0,
			'cancelled'      => 0,
			'cancel_nurse'   => 0,
			'completion_rate'=> null,
			'cancel_rate'    => null,
			'avg_duration_min'=> null,
			'late_starts'    => 0,
			'rating'         => null,
			'rating_axes'    => array(),
			'rating_count'   => 0,
			'weeks12'        => array(),
		);
		if ( $uid <= 0 ) {
			return $out;
		}
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$from = gmdate( 'Y-m-d', MNS_Time::now() - ( 90 * DAY_IN_SECONDS ) );
		if ( class_exists( 'MNS_Time', true ) ) {
			try {
				$tz   = new DateTimeZone( MNS_Time::TZ );
				$from = ( MNS_Time::dt( 'today', $tz ) )->modify( '-90 days' )->format( 'Y-m-d' );
			} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, COUNT(*) AS c FROM {$ot} WHERE nurse_user_id = %d AND service_date >= %s GROUP BY status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$from
			),
			ARRAY_A
		);
		$total = 0;
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$st = (string) ( $r['status'] ?? '' );
				$c  = (int) ( $r['c'] ?? 0 );
				$out['by_status'][ $st ] = $c;
				$total += $c;
				if ( in_array( $st, array( 'completed', 'paid', 'service_ended', 'invoiced' ), true ) ) {
					$out['completed'] += $c;
				}
				if ( 'cancelled' === $st ) {
					$out['cancelled'] += $c;
				}
			}
		}
		$out['cancel_nurse'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE nurse_user_id = %d AND service_date >= %s AND status = 'cancelled' AND cancel_counts_for_nurse = 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$from
			)
		);
		// Orders the nurse gave back herself are her cancellations too (they no longer carry her id).
		if ( class_exists( 'MNS_Nurse_Release', true ) ) {
			$released            = (int) ( MNS_Nurse_Release::counts_since( array( $uid ), $from )[ $uid ] ?? 0 );
			$out['cancel_nurse'] += $released;
			$out['cancelled']    += $released;
		}
		$denom = $out['completed'] + $out['cancelled'];
		if ( $denom > 0 ) {
			$out['completion_rate'] = (int) round( 100 * $out['completed'] / $denom );
			$out['cancel_rate']     = (int) round( 100 * $out['cancel_nurse'] / $denom );
		}

		$dur = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT AVG(TIMESTAMPDIFF(MINUTE, started_at, ended_at)) AS avg_min
				FROM {$ot} WHERE nurse_user_id = %d AND service_date >= %s AND started_at IS NOT NULL AND ended_at IS NOT NULL AND status <> 'cancelled'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$from
			),
			ARRAY_A
		);
		if ( is_array( $dur ) && null !== ( $dur['avg_min'] ?? null ) && '' !== $dur['avg_min'] ) {
			$out['avg_duration_min'] = (int) round( (float) $dur['avg_min'] );
		}
		// Late start: started more than 30 min after slot start_hour (Tehran).
		$late_n = 0;
		$lrows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT service_date, slot_id, started_at FROM {$ot}
				WHERE nurse_user_id = %d AND service_date >= %s AND started_at IS NOT NULL AND status <> 'cancelled'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$from
			),
			ARRAY_A
		);
		$slot_starts = array();
		$slot_defs   = class_exists( 'MNS_Settings', true ) ? MNS_Settings::get( 'slots' ) : array();
		if ( is_array( $slot_defs ) ) {
			foreach ( $slot_defs as $sl ) {
				if ( is_array( $sl ) && ! empty( $sl['id'] ) ) {
					$slot_starts[ (string) $sl['id'] ] = isset( $sl['start_hour'] ) ? (int) $sl['start_hour'] : 0;
				}
			}
		}
		if ( is_array( $lrows ) ) {
			try {
				$tz = new DateTimeZone( MNS_Time::TZ );
				foreach ( $lrows as $lr ) {
					$sid = (string) ( $lr['slot_id'] ?? '' );
					$sh  = $slot_starts[ $sid ] ?? null;
					if ( null === $sh ) {
						continue;
					}
					$day = (string) ( $lr['service_date'] ?? '' );
					$st  = (string) ( $lr['started_at'] ?? '' );
					if ( '' === $day || '' === $st ) {
						continue;
					}
					$start_local = new DateTimeImmutable( sprintf( '%s %02d:00:00', $day, $sh ), $tz );
					$deadline    = $start_local->modify( '+30 minutes' );
					$started     = new DateTimeImmutable( $st, new DateTimeZone( 'UTC' ) );
					$started_l   = $started->setTimezone( $tz );
					if ( $started_l > $deadline ) {
						$late_n++;
					}
				}
			} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}
		$out['late_starts'] = $late_n;

		if ( MNS_Migrations::current_version() >= 2 ) {
			$sv = MNS_DB::table( 'surveys' );
			$srows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT scores FROM {$sv} WHERE nurse_user_id = %d AND status = 'submitted' AND scores IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$uid
				),
				ARRAY_A
			);
			$sum = 0.0;
			$cnt = 0;
			$axes = array( 'science' => array(), 'ethics' => array(), 'order' => array() );
			if ( is_array( $srows ) ) {
				foreach ( $srows as $sr ) {
					$sc = json_decode( (string) ( $sr['scores'] ?? '' ), true );
					if ( ! is_array( $sc ) ) {
						continue;
					}
					$vals = array();
					foreach ( array( 'science', 'ethics', 'order' ) as $k ) {
						if ( isset( $sc[ $k ] ) ) {
							$v = (float) $sc[ $k ];
							$axes[ $k ][] = $v;
							$vals[] = $v;
						}
					}
					if ( $vals ) {
						$sum += array_sum( $vals ) / count( $vals );
						$cnt++;
					}
				}
			}
			$out['rating_count'] = $cnt;
			if ( $cnt > 0 ) {
				$out['rating'] = round( $sum / $cnt, 1 );
			}
			foreach ( $axes as $k => $vals ) {
				$out['rating_axes'][ $k ] = $vals ? round( array_sum( $vals ) / count( $vals ), 1 ) : null;
			}
		}

		// 12-week completed services chart data.
		try {
			$tz    = new DateTimeZone( class_exists( 'MNS_Time', true ) ? MNS_Time::TZ : 'Asia/Tehran' );
			$today = MNS_Time::dt( 'today', $tz );
			for ( $w = 11; $w >= 0; $w-- ) {
				$start = $today->modify( '-' . ( $w * 7 ) . ' days' )->modify( 'monday this week' );
				$end   = $start->modify( '+6 days' );
				$n = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$ot} WHERE nurse_user_id = %d AND service_date BETWEEN %s AND %s AND status IN ('completed','paid','service_ended','invoiced')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$uid,
						$start->format( 'Y-m-d' ),
						$end->format( 'Y-m-d' )
					)
				);
				$out['weeks12'][] = array(
					'from'  => $start->format( 'Y-m-d' ),
					'to'    => $end->format( 'Y-m-d' ),
					'count' => $n,
					'label' => class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::service_day( $start->format( 'Y-m-d' ) ) : $start->format( 'Y-m-d' ),
				);
			}
		} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		}

		$out['total_90'] = $total;
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function nurse_audit( int $uid, int $limit = 40 ): array {
		if ( $uid <= 0 || MNS_Migrations::current_version() < 5 ) {
			return array();
		}
		global $wpdb;
		$t = MNS_DB::table( 'audit' );
		$limit = max( 1, min( 100, $limit ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE entity = 'nurse' AND entity_id = %d ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uid,
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * SVG bar chart for 12-week nurse services.
	 *
	 * @param array<int,array{count:int,label:string}> $weeks Weeks.
	 */
	public static function nurse_weeks_svg( array $weeks ): string {
		if ( empty( $weeks ) ) {
			return '';
		}
		$w = 560;
		$h = 160;
		$pad = array( 't' => 20, 'r' => 10, 'b' => 28, 'l' => 28 );
		$max = 1;
		foreach ( $weeks as $wk ) {
			$max = max( $max, (int) ( $wk['count'] ?? 0 ) );
		}
		$n = count( $weeks );
		$iw = $w - $pad['l'] - $pad['r'];
		$ih = $h - $pad['t'] - $pad['b'];
		$bw = $iw / max( 1, $n );
		$bars = '';
		$labels = '';
		foreach ( $weeks as $i => $wk ) {
			$c = (int) ( $wk['count'] ?? 0 );
			$bh = $ih * ( $c / $max );
			$x  = $pad['l'] + ( $i * $bw ) + 2;
			$y  = $pad['t'] + ( $ih - $bh );
			$bars .= sprintf(
				'<rect x="%1$.1f" y="%2$.1f" width="%3$.1f" height="%4$.1f" fill="#2271b1" rx="2"/>',
				$x,
				$y,
				max( 2, $bw - 4 ),
				max( 0.0, $bh )
			);
			if ( 0 === $i % 2 || $i === $n - 1 ) {
				$labels .= sprintf(
					'<text x="%1$.1f" y="%2$d" text-anchor="middle" font-size="9" fill="#646970">%3$s</text>',
					$x + ( $bw / 2 ),
					$h - 8,
					esc_html( (string) ( $wk['label'] ?? '' ) )
				);
			}
		}
		return '<svg class="mns-chart-svg" viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" role="img" aria-label="نمودار ۱۲ هفته">'
			. '<rect x="0" y="0" width="' . (int) $w . '" height="' . (int) $h . '" fill="#fff"/>'
			. $bars
			. $labels
			. '</svg>';
	}
}
