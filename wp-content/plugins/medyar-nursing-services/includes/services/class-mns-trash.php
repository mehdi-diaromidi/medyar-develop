<?php
/**
 * Soft-delete trash bin with cascade (زباله‌دان).
 *
 * Root trash → related rows soft-deleted in the same batch; restore/purge is batch-wide.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Trash {

	public const ENTITIES = array(
		'order'     => 'سفارش',
		'invoice'   => 'فاکتور',
		'patient'   => 'بیمار',
		'nurse'     => 'پرستار',
		'service'   => 'خدمت',
		'survey'    => 'نظرسنجی',
		'recurring' => 'برنامه تکراری',
		'file'      => 'فایل',
		'account'   => 'حساب بیمار',
	);

	/**
	 * Schema ready for trash operations.
	 */
	public static function ready(): bool {
		return class_exists( 'MNS_Migrations', true )
			&& MNS_Migrations::tables_ready()
			&& MNS_Migrations::current_version() >= 7;
	}

	/**
	 * SQL fragment: soft-deleted rows excluded. Empty when schema < 7.
	 *
	 * @param string $alias Table alias or short name used in FROM.
	 */
	public static function alive_sql( string $alias = '' ): string {
		if ( ! self::ready() ) {
			return '1=1';
		}
		$col = '' !== $alias ? $alias . '.deleted_at' : 'deleted_at';
		return $col . ' IS NULL';
	}

	public static function is_trashed( string $entity, int $id ): bool {
		if ( ! self::ready() || $id <= 0 ) {
			return false;
		}
		$entity = sanitize_key( $entity );
		global $wpdb;
		$t = MNS_DB::table( 'trash' );
		$n = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$t} WHERE entity = %s AND entity_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$entity,
				$id
			)
		);
		return $n > 0;
	}

	/**
	 * Trash an entity and cascade related rows.
	 *
	 * @return string batch_id
	 */
	public static function trash( string $entity, int $id, int $actor = 0 ): string {
		if ( ! self::ready() ) {
			throw MNS_Error::server( 'زباله‌دان هنوز آماده نیست؛ مهاجرت پایگاه‌داده را اجرا کنید.' );
		}
		$entity = sanitize_key( $entity );
		if ( ! isset( self::ENTITIES[ $entity ] ) || $id <= 0 ) {
			throw MNS_Error::validation( 'مورد نامعتبر برای حذف.' );
		}
		if ( self::is_trashed( $entity, $id ) ) {
			$row = self::row_for( $entity, $id );
			return $row ? (string) $row['batch_id'] : '';
		}
		$actor = $actor > 0 ? $actor : get_current_user_id();
		$batch = self::new_batch_id();
		$now   = MNS_Time::now_utc();

		MNS_DB::tx(
			static function () use ( $entity, $id, $actor, $batch, $now ) {
				self::cascade( $entity, $id, $batch, $actor, $now, true );
			}
		);

		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'trash', $entity, $id, null, array( 'batch_id' => $batch ) );
		}
		return $batch;
	}

	/**
	 * Restore every row in a batch (or the batch of a given entity).
	 */
	public static function restore( string $batch_or_entity, int $entity_id = 0, int $actor = 0 ): void {
		if ( ! self::ready() ) {
			throw MNS_Error::server( 'زباله‌دان آماده نیست.' );
		}
		$batch = self::resolve_batch( $batch_or_entity, $entity_id );
		if ( '' === $batch ) {
			throw MNS_Error::validation( 'مورد در زباله‌دان یافت نشد.' );
		}
		$actor = $actor > 0 ? $actor : get_current_user_id();
		$rows  = self::batch_rows( $batch );
		if ( ! $rows ) {
			throw MNS_Error::validation( 'بسته‌ی حذف خالی است.' );
		}

		MNS_DB::tx(
			static function () use ( $rows, $batch ) {
				global $wpdb;
				foreach ( array_reverse( $rows ) as $row ) {
					self::clear_deleted_at( (string) $row['entity'], (int) $row['entity_id'] );
				}
				$t = MNS_DB::table( 'trash' );
				$wpdb->delete( $t, array( 'batch_id' => $batch ), array( '%s' ) );
			}
		);

		$root = self::root_of( $rows );
		if ( $root && class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'restore', (string) $root['entity'], (int) $root['entity_id'], null, array( 'batch_id' => $batch, 'actor' => $actor ) );
		}
	}

	/**
	 * Permanently delete a batch (hard delete of soft-trashed rows).
	 */
	public static function purge( string $batch_or_entity, int $entity_id = 0, int $actor = 0 ): void {
		if ( ! self::ready() ) {
			throw MNS_Error::server( 'زباله‌دان آماده نیست.' );
		}
		$batch = self::resolve_batch( $batch_or_entity, $entity_id );
		if ( '' === $batch ) {
			throw MNS_Error::validation( 'مورد در زباله‌دان یافت نشد.' );
		}
		$actor = $actor > 0 ? $actor : get_current_user_id();
		$rows  = self::batch_rows( $batch );
		if ( ! $rows ) {
			throw MNS_Error::validation( 'بسته‌ی حذف خالی است.' );
		}
		$root = self::root_of( $rows );

		MNS_DB::tx(
			static function () use ( $rows, $batch ) {
				global $wpdb;
				foreach ( array_reverse( $rows ) as $row ) {
					self::hard_delete( (string) $row['entity'], (int) $row['entity_id'] );
				}
				$t = MNS_DB::table( 'trash' );
				$wpdb->delete( $t, array( 'batch_id' => $batch ), array( '%s' ) );
			}
		);

		if ( $root && class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'purge', (string) $root['entity'], (int) $root['entity_id'], null, array( 'batch_id' => $batch, 'actor' => $actor ) );
		}
	}

	/**
	 * Root trash items for admin list.
	 *
	 * @param array<string,mixed> $args entity, s, p, per.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query_roots( array $args ): array {
		if ( ! self::ready() ) {
			return array( 'rows' => array(), 'total' => 0 );
		}
		global $wpdb;
		$t      = MNS_DB::table( 'trash' );
		$where  = array( 'is_root = 1' );
		$params = array();
		$ent    = isset( $args['entity'] ) ? sanitize_key( (string) $args['entity'] ) : '';
		if ( $ent ) {
			$where[]  = 'entity = %s';
			$params[] = $ent;
		}
		$q = isset( $args['s'] ) ? sanitize_text_field( (string) $args['s'] ) : '';
		if ( '' !== $q ) {
			$where[]  = '(label LIKE %s OR batch_id LIKE %s OR CAST(entity_id AS CHAR) LIKE %s)';
			$like     = '%' . $wpdb->esc_like( $q ) . '%';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$t} WHERE {$sql_where}";
		if ( $params ) {
			$count_sql = $wpdb->prepare( $count_sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$per = max( 1, min( 100, isset( $args['per'] ) ? (int) $args['per'] : 20 ) );
		$p   = max( 1, isset( $args['p'] ) ? (int) $args['p'] : 1 );
		$off = ( $p - 1 ) * $per;
		$list_sql = "SELECT * FROM {$t} WHERE {$sql_where} ORDER BY trashed_at DESC LIMIT %d OFFSET %d";
		$list_params = array_merge( $params, array( $per, $off ) );
		$list_sql = $wpdb->prepare( $list_sql, $list_params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $list_sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out  = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$batch = (string) $r['batch_id'];
				$kids  = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$t} WHERE batch_id = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$batch
					)
				);
				$r['cascade_count'] = max( 0, $kids - 1 );
				$r['entity_label']  = self::ENTITIES[ (string) $r['entity'] ] ?? (string) $r['entity'];
				$out[]              = $r;
			}
		}
		return array( 'rows' => $out, 'total' => $total );
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function batch_rows( string $batch_id ): array {
		if ( ! self::ready() || '' === $batch_id ) {
			return array();
		}
		global $wpdb;
		$t = MNS_DB::table( 'trash' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE batch_id = %s ORDER BY is_root DESC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$batch_id
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	public static function count_roots(): int {
		if ( ! self::ready() ) {
			return 0;
		}
		global $wpdb;
		$t = MNS_DB::table( 'trash' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE is_root = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* ---------- cascade / mark ---------- */

	private static function cascade( string $entity, int $id, string $batch, int $actor, string $now, bool $is_root ): void {
		if ( $id <= 0 || self::is_trashed( $entity, $id ) ) {
			return;
		}

		switch ( $entity ) {
			case 'order':
				self::mark_order( $id, $batch, $actor, $now, $is_root );
				self::cascade_order_children( $id, $batch, $actor, $now );
				break;
			case 'invoice':
				self::mark_row( 'invoices', 'id', $id, 'invoice', $batch, $actor, $now, $is_root, self::label_invoice( $id ) );
				break;
			case 'patient':
				self::mark_row( 'patients', 'id', $id, 'patient', $batch, $actor, $now, $is_root, self::label_patient( $id ) );
				self::cascade_patient_children( $id, $batch, $actor, $now );
				break;
			case 'nurse':
				self::mark_row( 'nurses', 'user_id', $id, 'nurse', $batch, $actor, $now, $is_root, self::label_nurse( $id ) );
				self::cascade_nurse_children( $id, $batch, $actor, $now );
				break;
			case 'service':
				self::mark_service( $id, $batch, $actor, $now, $is_root );
				break;
			case 'survey':
				self::mark_row( 'surveys', 'id', $id, 'survey', $batch, $actor, $now, $is_root, 'نظرسنجی #' . $id );
				break;
			case 'recurring':
				self::mark_row( 'recurring_plans', 'id', $id, 'recurring', $batch, $actor, $now, $is_root, 'برنامه #' . $id );
				self::cascade_recurring_children( $id, $batch, $actor, $now );
				break;
			case 'file':
				self::mark_row( 'files', 'id', $id, 'file', $batch, $actor, $now, $is_root, 'فایل #' . $id );
				break;
			case 'account':
				self::mark_account( $id, $batch, $actor, $now, $is_root );
				break;
			default:
				throw MNS_Error::validation( 'نوع موجودیت پشتیبانی نمی‌شود.' );
		}
	}

	private static function cascade_order_children( int $order_id, string $batch, int $actor, string $now ): void {
		global $wpdb;
		$inv = MNS_DB::table( 'invoices' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$inv} WHERE order_id = %d AND deleted_at IS NULL", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $ids ) ) {
			foreach ( $ids as $iid ) {
				self::cascade( 'invoice', (int) $iid, $batch, $actor, $now, false );
			}
		}
		$sv = MNS_DB::table( 'surveys' );
		$sids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$sv} WHERE order_id = %d AND deleted_at IS NULL", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $sids ) ) {
			foreach ( $sids as $sid ) {
				self::cascade( 'survey', (int) $sid, $batch, $actor, $now, false );
			}
		}
		$ft = MNS_DB::table( 'files' );
		$fids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$ft} WHERE order_id = %d AND deleted_at IS NULL", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $fids ) ) {
			foreach ( $fids as $fid ) {
				self::cascade( 'file', (int) $fid, $batch, $actor, $now, false );
			}
		}
		$nt = MNS_DB::table( 'notifications' );
		$wpdb->update(
			$nt,
			array( 'deleted_at' => $now ),
			array( 'order_id' => $order_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	private static function cascade_patient_children( int $patient_id, string $batch, int $actor, string $now ): void {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$oids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$ot} WHERE patient_id = %d AND deleted_at IS NULL", $patient_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $oids ) ) {
			foreach ( $oids as $oid ) {
				self::cascade( 'order', (int) $oid, $batch, $actor, $now, false );
			}
		}
		$rp = MNS_DB::table( 'recurring_plans' );
		$rids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$rp} WHERE patient_id = %d AND deleted_at IS NULL", $patient_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $rids ) ) {
			foreach ( $rids as $rid ) {
				self::cascade( 'recurring', (int) $rid, $batch, $actor, $now, false );
			}
		}
	}

	private static function cascade_nurse_children( int $nurse_user_id, string $batch, int $actor, string $now ): void {
		global $wpdb;
		$ft = MNS_DB::table( 'files' );
		$fids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$ft} WHERE owner_user_id = %d AND deleted_at IS NULL LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$nurse_user_id
			)
		);
		if ( is_array( $fids ) ) {
			foreach ( $fids as $fid ) {
				self::cascade( 'file', (int) $fid, $batch, $actor, $now, false );
			}
		}
		// Open orders assigned to this nurse: trash them too (cascade).
		$ot = MNS_DB::table( 'orders' );
		$oids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$ot} WHERE nurse_user_id = %d AND deleted_at IS NULL AND status NOT IN ('completed','paid','cancelled')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$nurse_user_id
			)
		);
		if ( is_array( $oids ) ) {
			foreach ( $oids as $oid ) {
				self::cascade( 'order', (int) $oid, $batch, $actor, $now, false );
			}
		}
	}

	private static function cascade_recurring_children( int $plan_id, string $batch, int $actor, string $now ): void {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$oids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$ot} WHERE plan_id = %d AND deleted_at IS NULL AND status = 'submitted'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$plan_id
			)
		);
		if ( is_array( $oids ) ) {
			foreach ( $oids as $oid ) {
				self::cascade( 'order', (int) $oid, $batch, $actor, $now, false );
			}
		}
	}

	private static function mark_account( int $user_id, string $batch, int $actor, string $now, bool $is_root ): void {
		$user = get_userdata( $user_id );
		$label = $user ? (string) $user->display_name : ( 'حساب #' . $user_id );
		self::insert_trash( 'account', $user_id, $batch, $is_root, $label, array(), $actor, $now );

		global $wpdb;
		$pt = MNS_DB::table( 'patients' );
		$pids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$pt} WHERE owner_user_id = %d AND deleted_at IS NULL", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $pids ) ) {
			foreach ( $pids as $pid ) {
				self::cascade( 'patient', (int) $pid, $batch, $actor, $now, false );
			}
		}
		$ot = MNS_DB::table( 'orders' );
		$oids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$ot} WHERE account_user_id = %d AND deleted_at IS NULL", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $oids ) ) {
			foreach ( $oids as $oid ) {
				self::cascade( 'order', (int) $oid, $batch, $actor, $now, false );
			}
		}
		$inv = MNS_DB::table( 'invoices' );
		$iids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$inv} WHERE account_user_id = %d AND deleted_at IS NULL", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $iids ) ) {
			foreach ( $iids as $iid ) {
				self::cascade( 'invoice', (int) $iid, $batch, $actor, $now, false );
			}
		}
		$rp = MNS_DB::table( 'recurring_plans' );
		$rids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$rp} WHERE account_user_id = %d AND deleted_at IS NULL", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $rids ) ) {
			foreach ( $rids as $rid ) {
				self::cascade( 'recurring', (int) $rid, $batch, $actor, $now, false );
			}
		}
	}

	private static function mark_order( int $id, string $batch, int $actor, string $now, bool $is_root ): void {
		global $wpdb;
		$ot  = MNS_DB::table( 'orders' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, code, status FROM {$ot} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			throw MNS_Error::validation( 'سفارش یافت نشد.' );
		}
		$status = (string) $row['status'];
		if ( ! in_array( $status, array( 'cancelled', 'completed', 'paid' ), true ) && class_exists( 'MNS_Order_Machine', true ) ) {
			try {
				MNS_Order_Machine::transition(
					'cancel_admin',
					array(
						'order_id'                => $id,
						'reason'                  => 'حذف به زباله‌دان',
						'actor_user_id'           => $actor,
						'actor_role'              => 'admin',
						'cancel_counts_for_nurse' => 0,
						'fault'                   => 'other',
					)
				);
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Soft-delete anyway if cancel not allowed in current state.
			}
		}
		$label = 'سفارش ' . (string) ( $row['code'] ?: ( '#' . $id ) );
		self::mark_row( 'orders', 'id', $id, 'order', $batch, $actor, $now, $is_root, $label, array( 'code' => (string) $row['code'] ) );
	}

	private static function mark_service( int $id, string $batch, int $actor, string $now, bool $is_root ): void {
		global $wpdb;
		$st  = MNS_DB::table( 'services' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, name, active FROM {$st} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			throw MNS_Error::validation( 'خدمت یافت نشد.' );
		}
		$wpdb->update(
			$st,
			array(
				'deleted_at' => $now,
				'active'     => 0,
				'updated_at' => $now,
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);
		self::insert_trash(
			'service',
			$id,
			$batch,
			$is_root,
			(string) $row['name'],
			array( 'was_active' => (int) $row['active'] ),
			$actor,
			$now
		);
	}

	/**
	 * @param array<string,mixed> $meta Meta.
	 */
	private static function mark_row( string $table_short, string $pk, int $id, string $entity, string $batch, int $actor, string $now, bool $is_root, string $label, array $meta = array() ): void {
		global $wpdb;
		$table = MNS_DB::table( $table_short );
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT {$pk} FROM {$table} WHERE {$pk} = %d LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( null === $exists || false === $exists ) {
			if ( $is_root ) {
				throw MNS_Error::validation( 'مورد یافت نشد.' );
			}
			return;
		}
		$wpdb->update( $table, array( 'deleted_at' => $now ), array( $pk => $id ), array( '%s' ), array( '%d' ) );
		self::insert_trash( $entity, $id, $batch, $is_root, $label, $meta, $actor, $now );
	}

	/**
	 * @param array<string,mixed> $meta Meta.
	 */
	private static function insert_trash( string $entity, int $id, string $batch, bool $is_root, string $label, array $meta, int $actor, string $now ): void {
		if ( self::is_trashed( $entity, $id ) ) {
			return;
		}
		global $wpdb;
		$t = MNS_DB::table( 'trash' );
		$wpdb->insert(
			$t,
			array(
				'batch_id'   => $batch,
				'entity'     => $entity,
				'entity_id'  => $id,
				'is_root'    => $is_root ? 1 : 0,
				'label'      => function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 191 ) : substr( $label, 0, 191 ),
				'meta'       => $meta ? wp_json_encode( $meta ) : null,
				'trashed_at' => $now,
				'trashed_by' => $actor,
			),
			array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%d' )
		);
	}

	private static function clear_deleted_at( string $entity, int $id ): void {
		global $wpdb;
		$map = array(
			'order'     => array( 'orders', 'id' ),
			'invoice'   => array( 'invoices', 'id' ),
			'patient'   => array( 'patients', 'id' ),
			'nurse'     => array( 'nurses', 'user_id' ),
			'service'   => array( 'services', 'id' ),
			'survey'    => array( 'surveys', 'id' ),
			'recurring' => array( 'recurring_plans', 'id' ),
			'file'      => array( 'files', 'id' ),
		);
		if ( 'account' === $entity ) {
			return;
		}
		if ( 'service' === $entity ) {
			$row  = self::row_for( 'service', $id );
			$meta = array();
			if ( $row && ! empty( $row['meta'] ) ) {
				$decoded = json_decode( (string) $row['meta'], true );
				if ( is_array( $decoded ) ) {
					$meta = $decoded;
				}
			}
			$active_sql = isset( $meta['was_active'] ) ? ', active = ' . (int) $meta['was_active'] : '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . MNS_DB::table( 'services' ) . " SET deleted_at = NULL{$active_sql} WHERE id = %d", $id ) );
			return;
		}
		if ( ! isset( $map[ $entity ] ) ) {
			return;
		}
		list( $short, $pk ) = $map[ $entity ];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . MNS_DB::table( $short ) . " SET deleted_at = NULL WHERE {$pk} = %d", $id ) );
	}

	private static function hard_delete( string $entity, int $id ): void {
		global $wpdb;
		switch ( $entity ) {
			case 'order':
				$oid = $id;
				$wpdb->delete( MNS_DB::table( 'order_log' ), array( 'order_id' => $oid ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'order_edits' ), array( 'order_id' => $oid ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'order_items' ), array( 'order_id' => $oid ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'notifications' ), array( 'order_id' => $oid ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'orders' ), array( 'id' => $oid ), array( '%d' ) );
				break;
			case 'invoice':
				$pays = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'payments' ) . ' WHERE invoice_id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
				$wpdb->delete( MNS_DB::table( 'payment_attempts' ), array( 'invoice_id' => $id ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'payments' ), array( 'invoice_id' => $id ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'invoices' ), array( 'id' => $id ), array( '%d' ) );
				unset( $pays );
				break;
			case 'patient':
				$wpdb->delete( MNS_DB::table( 'patients' ), array( 'id' => $id ), array( '%d' ) );
				break;
			case 'nurse':
				$wpdb->delete( MNS_DB::table( 'nurse_services' ), array( 'nurse_id' => $id ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'nurse_regions' ), array( 'nurse_id' => $id ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'nurse_week' ), array( 'nurse_id' => $id ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'nurse_day_slots' ), array( 'nurse_id' => $id ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'nurses' ), array( 'user_id' => $id ), array( '%d' ) );
				break;
			case 'service':
				$wpdb->delete( MNS_DB::table( 'services' ), array( 'id' => $id ), array( '%d' ) );
				break;
			case 'survey':
				$wpdb->delete( MNS_DB::table( 'surveys' ), array( 'id' => $id ), array( '%d' ) );
				break;
			case 'recurring':
				$wpdb->delete( MNS_DB::table( 'recurring_plans' ), array( 'id' => $id ), array( '%d' ) );
				break;
			case 'file':
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'files' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
				if ( is_array( $row ) && class_exists( 'MNS_Files', true ) ) {
					$path = MNS_Files::abs_path( $row );
					if ( $path && is_file( $path ) ) {
						wp_delete_file( $path );
					}
				}
				$wpdb->delete( MNS_DB::table( 'files' ), array( 'id' => $id ), array( '%d' ) );
				break;
			case 'account':
				// WP user kept; related MNS rows already purged via cascade.
				break;
		}
	}

	/* ---------- helpers ---------- */

	private static function new_batch_id(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}
		return sprintf(
			'%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0x0fff ) | 0x4000,
			wp_rand( 0, 0x3fff ) | 0x8000,
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0xffff )
		);
	}

	private static function resolve_batch( string $batch_or_entity, int $entity_id ): string {
		if ( $entity_id <= 0 && preg_match( '/^[0-9a-f\\-]{36}$/i', $batch_or_entity ) ) {
			return $batch_or_entity;
		}
		if ( $entity_id > 0 ) {
			$row = self::row_for( sanitize_key( $batch_or_entity ), $entity_id );
			return $row ? (string) $row['batch_id'] : '';
		}
		// Treat as batch id even if format odd.
		return sanitize_text_field( $batch_or_entity );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function row_for( string $entity, int $id ): ?array {
		global $wpdb;
		$t = MNS_DB::table( 'trash' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE entity = %s AND entity_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$entity,
				$id
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array<string,mixed>|null
	 */
	private static function root_of( array $rows ): ?array {
		foreach ( $rows as $r ) {
			if ( ! empty( $r['is_root'] ) ) {
				return $r;
			}
		}
		return $rows[0] ?? null;
	}

	private static function label_invoice( int $id ): string {
		global $wpdb;
		$n = $wpdb->get_var( $wpdb->prepare( 'SELECT number FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $n ? ( 'فاکتور ' . $n ) : ( 'فاکتور #' . $id );
	}

	private static function label_patient( int $id ): string {
		global $wpdb;
		$n = $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . MNS_DB::table( 'patients' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $n ? (string) $n : ( 'بیمار #' . $id );
	}

	private static function label_nurse( int $user_id ): string {
		$u = get_userdata( $user_id );
		return $u ? (string) $u->display_name : ( 'پرستار #' . $user_id );
	}
}
