<?php
/**
 * Admin audit log writer (schema v5 / T-H.1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Audit {

	/**
	 * Persist an admin/system action.
	 *
	 * @param string                   $action Action key (e.g. assign, cancel, settings_save).
	 * @param string                   $entity Entity type (order|nurse|patient|setting|invoice).
	 * @param int                      $id     Entity id (0 when N/A).
	 * @param array<string,mixed>|null $before Prior state.
	 * @param array<string,mixed>|null $after  New state.
	 * @return int Insert id (0 on failure / schema not ready).
	 */
	public static function log( string $action, string $entity, int $id, $before = null, $after = null ): int {
		if ( ! class_exists( 'MNS_DB', true ) || ! MNS_Migrations::tables_ready() ) {
			return 0;
		}
		if ( MNS_Migrations::current_version() < 5 ) {
			return 0;
		}

		$action = sanitize_key( $action );
		$entity = sanitize_key( $entity );
		if ( '' === $action || '' === $entity ) {
			return 0;
		}

		global $wpdb;
		$table = MNS_DB::table( 'audit' );
		$ip    = self::pack_ip();

		$ok = $wpdb->insert(
			$table,
			array(
				'actor_user_id' => get_current_user_id(),
				'action'        => function_exists( 'mb_substr' ) ? mb_substr( $action, 0, 48 ) : substr( $action, 0, 48 ),
				'entity'        => function_exists( 'mb_substr' ) ? mb_substr( $entity, 0, 24 ) : substr( $entity, 0, 24 ),
				'entity_id'     => max( 0, $id ),
				'before'        => null === $before ? null : self::clip_json( $before ),
				'after'         => null === $after ? null : self::clip_json( $after ),
				'ip'            => $ip,
				'created_at'    => class_exists( 'MNS_Time', true ) ? MNS_Time::now_utc() : gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Paginated audit query (T-K.4).
	 *
	 * @param array<string,mixed> $args Filters: actor, entity, action, date_from, date_to, p, per.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args ): array {
		if ( ! class_exists( 'MNS_DB', true ) || ! MNS_Migrations::tables_ready() || MNS_Migrations::current_version() < 5 ) {
			return array( 'rows' => array(), 'total' => 0 );
		}
		global $wpdb;
		$t      = MNS_DB::table( 'audit' );
		$where  = array( '1=1' );
		$params = array();
		$actor  = isset( $args['actor'] ) ? (int) $args['actor'] : 0;
		if ( $actor > 0 ) {
			$where[]  = 'actor_user_id = %d';
			$params[] = $actor;
		}
		$entity = isset( $args['entity'] ) ? sanitize_key( (string) $args['entity'] ) : '';
		if ( $entity ) {
			$where[]  = 'entity = %s';
			$params[] = $entity;
		}
		$action = isset( $args['action'] ) ? sanitize_key( (string) $args['action'] ) : '';
		if ( $action ) {
			$where[]  = 'action = %s';
			$params[] = $action;
		}
		$from = isset( $args['date_from'] ) ? (string) $args['date_from'] : '';
		$to   = isset( $args['date_to'] ) ? (string) $args['date_to'] : '';
		if ( $from && class_exists( 'MNS_Admin_Ui', true ) ) {
			$from = MNS_Admin_Ui::parse_service_date_filter( $from );
		}
		if ( $to && class_exists( 'MNS_Admin_Ui', true ) ) {
			$to = MNS_Admin_Ui::parse_service_date_filter( $to );
		}
		if ( $from ) {
			$where[]  = 'DATE(created_at) >= %s';
			$params[] = $from;
		}
		if ( $to ) {
			$where[]  = 'DATE(created_at) <= %s';
			$params[] = $to;
		}
		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$t} WHERE {$sql_where}";
		if ( $params ) {
			$count_sql = $wpdb->prepare( $count_sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$per   = max( 1, min( 100, isset( $args['per'] ) ? (int) $args['per'] : 20 ) );
		$p     = max( 1, isset( $args['p'] ) ? (int) $args['p'] : 1 );
		$off   = ( $p - 1 ) * $per;
		$list  = "SELECT * FROM {$t} WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d";
		$list_params = array_merge( $params, array( $per, $off ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( $list, $list_params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows  = is_array( $rows ) ? $rows : array();
		foreach ( $rows as $i => $r ) {
			$before = json_decode( (string) ( $r['before'] ?? '' ), true );
			$after  = json_decode( (string) ( $r['after'] ?? '' ), true );
			$rows[ $i ]['before_arr'] = is_array( $before ) ? $before : array();
			$rows[ $i ]['after_arr']  = is_array( $after ) ? $after : array();
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Human-readable before/after diff lines (not raw JSON).
	 *
	 * @param array<string,mixed> $before Before.
	 * @param array<string,mixed> $after  After.
	 * @return array<int,string>
	 */
	public static function diff_lines( array $before, array $after ): array {
		// A settings save stores the list of changed keys: show their Persian field names, not the keys.
		if ( isset( $after['changed'] ) && is_array( $after['changed'] ) && class_exists( 'MNS_Settings', true ) ) {
			$defs  = MNS_Settings::definitions();
			$names = array();
			foreach ( $after['changed'] as $key ) {
				$key     = (string) $key;
				$names[] = isset( $defs[ $key ]['label'] ) ? (string) $defs[ $key ]['label'] : MNS_Admin_Ui::humanize_key( $key );
			}
			if ( ! $names ) {
				return array();
			}
			$shown = array_slice( $names, 0, 4 );
			$more  = count( $names ) - count( $shown );
			$line  = 'تغییر: ' . implode( '، ', $shown );
			if ( $more > 0 ) {
				$line .= ' و ' . MNS_Admin_Ui::fa_n( $more ) . ' مورد دیگر';
			}
			return array( $line );
		}
		$keys = array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) );
		$out  = array();
		foreach ( $keys as $k ) {
			$k = (string) $k;
			$b = array_key_exists( $k, $before ) ? $before[ $k ] : null;
			$a = array_key_exists( $k, $after ) ? $after[ $k ] : null;
			$bs = self::format_value( $k, $b );
			$as = self::format_value( $k, $a );
			if ( $bs === $as ) {
				continue;
			}
			$lab = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::label( 'field', $k ) : $k;
			$out[] = $lab . ': «' . $bs . '» ← «' . $as . '»';
		}
		return $out;
	}

	/**
	 * @param mixed $v Value.
	 */
	private static function format_value( string $key, $v ): string {
		if ( null === $v ) {
			return '—';
		}
		if ( is_bool( $v ) ) {
			return $v ? 'بله' : 'خیر';
		}
		if ( is_array( $v ) || is_object( $v ) ) {
			$j = wp_json_encode( $v, JSON_UNESCAPED_UNICODE );
			return is_string( $j ) ? $j : '—';
		}
		$raw = is_scalar( $v ) ? (string) $v : '';
		if ( '' === $raw ) {
			return '—';
		}

		$money_keys = array( 'amount', 'price_from', 'price_to', 'nurse_share', 'suggested_amount', 'paid_sum', 'unpaid_sum' );
		if ( in_array( $key, $money_keys, true ) && is_numeric( $raw ) ) {
			if ( class_exists( 'MNS_Admin_Ui', true ) ) {
				return MNS_Admin_Ui::money( (int) $raw );
			}
			return number_format( (int) $raw ) . ' تومان';
		}

		if ( class_exists( 'MNS_Admin_Ui', true ) ) {
			if ( 'source' === $key ) {
				return MNS_Admin_Ui::source_label( $raw );
			}
			if ( 'method' === $key || 'pay_method' === $key ) {
				$pm = MNS_Admin_Ui::pay_method_label( $raw );
				return ( '—' === $pm && '' !== $raw ) ? $raw : $pm;
			}
			if ( 'status' === $key ) {
				return MNS_Admin_Ui::label( 'order_status', $raw );
			}
			// Known enum values (phone/cash/…) without relying on humanize fallback.
			$val_map = array(
				'phone'    => 'تلفنی',
				'cash'     => 'نقدی',
				'card'     => 'کارت‌به‌کارت',
				'zarinpal' => 'زرین‌پال',
				'wallet'   => 'کیف پول',
				'split'    => 'کیف پول و زرین‌پال',
				'site'     => 'سایت',
				'admin'    => 'ادمین',
				'demo'     => 'نمایشی',
				'true'     => 'بله',
				'false'    => 'خیر',
				'1'        => 'بله',
				'0'        => 'خیر',
			);
			if ( isset( $val_map[ $raw ] ) ) {
				return $val_map[ $raw ];
			}
			if ( 'force' === $key ) {
				return isset( $val_map[ $raw ] ) ? $val_map[ $raw ] : $raw;
			}
		}

		return $raw;
	}

	/**
	 * @param array<string,mixed> $data Payload.
	 */
	private static function clip_json( array $data ): string {
		$json = wp_json_encode( $data );
		if ( ! is_string( $json ) ) {
			return '{}';
		}
		if ( strlen( $json ) <= 8192 ) {
			return $json;
		}
		return substr( $json, 0, 8180 ) . '…';
	}

	/**
	 * @return string|null Packed IPv4/IPv6 or null.
	 */
	private static function pack_ip(): ?string {
		$raw = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		if ( '' === $raw || ! function_exists( 'inet_pton' ) ) {
			return null;
		}
		$packed = @inet_pton( $raw ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return false === $packed ? null : $packed;
	}
}
