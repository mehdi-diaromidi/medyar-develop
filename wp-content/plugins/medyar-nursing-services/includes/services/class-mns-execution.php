<?php
/**
 * Nurse execution steps stored on orders.steps JSON (M4).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Execution {

	/**
	 * @return array<string,mixed>
	 */
	public static function steps_for( int $order_id ): array {
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! $order ) {
			return self::empty_steps();
		}
		$raw = json_decode( (string) ( $order['steps'] ?? '' ), true );
		if ( ! is_array( $raw ) ) {
			return self::empty_steps();
		}
		return array_merge( self::empty_steps(), $raw );
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	public static function empty_steps(): array {
		return array(
			'checklist' => array( 'state' => 'locked', 'items' => array() ),
			'drug'      => array( 'state' => 'locked', 'items' => array() ),
			'report'    => array( 'state' => 'locked', 'sections' => array() ),
		);
	}

	/**
	 * @param array<string,mixed> $data Step payload.
	 */
	public static function save_step( int $order_id, string $step, array $data, int $actor, string $role = 'nurse' ): array {
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! $order ) {
			throw MNS_Error::not_found();
		}
		if ( 'nurse' === $role && (int) $order['nurse_user_id'] !== $actor ) {
			throw MNS_Error::forbidden();
		}
		$steps = self::steps_for( $order_id );
		$step  = sanitize_key( $step );
		if ( ! isset( $steps[ $step ] ) ) {
			throw MNS_Error::validation( 'مرحله نامعتبر است.' );
		}

		// Supervisor fix: a nurse may only fill an unlocked step while the visit is running or just ended
		// (never after completion/invoice/payment/cancel), and only whitelisted, sanitized, size-capped data.
		if ( 'nurse' === $role ) {
			if ( ! in_array( (string) $order['status'], array( 'in_progress', 'service_ended', 'needs_review' ), true ) ) {
				throw MNS_Error::bad_state();
			}
			$current_state = isset( $steps[ $step ]['state'] ) ? (string) $steps[ $step ]['state'] : 'locked';
			if ( 'locked' === $current_state ) {
				// Same opening rule the nurse view uses: checklist/drug open during the visit, everything after it ends.
				$ostatus = (string) $order['status'];
				$opened  = ( 'in_progress' === $ostatus && in_array( $step, array( 'checklist', 'drug' ), true ) )
					|| in_array( $ostatus, array( 'service_ended', 'needs_review' ), true );
				if ( ! $opened ) {
					throw MNS_Error::forbidden( 'این مرحله هنوز باز نشده است.' );
				}
			}
			$clean = array();
			if ( isset( $data['state'] ) && in_array( (string) $data['state'], array( 'draft', 'done' ), true ) ) {
				$clean['state'] = (string) $data['state'];
			}
			foreach ( array( 'items', 'sections', 'by_service' ) as $list_key ) {
				if ( isset( $data[ $list_key ] ) && is_array( $data[ $list_key ] ) ) {
					$clean[ $list_key ] = map_deep( $data[ $list_key ], 'sanitize_textarea_field' );
				}
			}
			if ( isset( $data['notes'] ) ) {
				$clean['notes'] = sanitize_textarea_field( (string) $data['notes'] );
			}
			// RUN-M: structured checklist + tpl snapshots need more headroom (48KB → 96KB).
			if ( strlen( (string) wp_json_encode( $clean ) ) > 96000 ) {
				throw MNS_Error::validation( 'حجم اطلاعات مرحله بیش از حد مجاز است.' );
			}
			$data = $clean;
			if ( 'checklist' === $step && class_exists( 'MNS_Checklist', true ) ) {
				$data = self::enrich_checklist_payload( $order_id, $order, $steps['checklist'] ?? array(), $data );
			}
		}
		$steps[ $step ] = array_merge( is_array( $steps[ $step ] ) ? $steps[ $step ] : array(), $data );
		if ( empty( $steps[ $step ]['state'] ) ) {
			$steps[ $step ]['state'] = 'draft';
		}
		global $wpdb;
		$saved = $wpdb->update(
			MNS_DB::table( 'orders' ),
			array(
				'steps'      => wp_json_encode( $steps ),
				'updated_at' => MNS_Time::now_utc(),
			),
			array( 'id' => $order_id )
		);
		if ( false === $saved ) {
			throw MNS_Error::server( 'ذخیرهٔ مرحله ممکن نشد.' );
		}
		return $steps;
	}

	public static function unlock( int $order_id, string $step, int $actor ): array {
		return self::save_step(
			$order_id,
			$step,
			array( 'state' => 'todo' ),
			$actor,
			'admin'
		);
	}

	/**
	 * Server-side validate answers + snapshot templates on first save per service.
	 *
	 * @param array<string,mixed> $order Order row.
	 * @param array<string,mixed> $prev  Previous checklist step.
	 * @param array<string,mixed> $data  Incoming clean payload.
	 * @return array<string,mixed>
	 * @throws MNS_Error On validation failure.
	 */
	private static function enrich_checklist_payload( int $order_id, array $order, array $prev, array $data ): array {
		$final   = isset( $data['state'] ) && 'done' === (string) $data['state'];
		$status  = (string) ( $order['status'] ?? '' );
		$prev_st = (string) ( $prev['state'] ?? '' );
		if ( 'done' === $prev_st && $final ) {
			throw MNS_Error::bad_state( 'چک‌لیست ثبت نهایی شده و قفل است.' );
		}
		if ( 'done' === $prev_st && ! $final ) {
			throw MNS_Error::bad_state( 'چک‌لیست ثبت نهایی شده؛ برای ویرایش باز کردن ادمین لازم است.' );
		}

		$by_service = isset( $data['by_service'] ) && is_array( $data['by_service'] ) ? $data['by_service'] : array();
		$tpl_store  = isset( $prev['tpl'] ) && is_array( $prev['tpl'] ) ? $prev['tpl'] : array();
		$groups     = class_exists( 'MNS_Order_Items', true ) ? MNS_Order_Items::checklist_groups( $order_id ) : array();
		$cleaned_by = array();

		foreach ( $groups as $g ) {
			$sid   = (string) (int) ( $g['service_id'] ?? 0 );
			$steps = isset( $g['steps'] ) && is_array( $g['steps'] ) ? $g['steps'] : array();
			if ( ! isset( $tpl_store[ $sid ] ) && $steps ) {
				$tpl_store[ $sid ] = array(
					'v'     => 2,
					'mode'  => (string) ( $g['mode'] ?? 'custom' ),
					'steps' => $steps,
				);
			}
			$use_steps = isset( $tpl_store[ $sid ]['steps'] ) && is_array( $tpl_store[ $sid ]['steps'] )
				? $tpl_store[ $sid ]['steps']
				: $steps;

			$entry  = isset( $by_service[ $sid ] ) && is_array( $by_service[ $sid ] ) ? $by_service[ $sid ] : array();
			$values = isset( $entry['values'] ) && is_array( $entry['values'] ) ? $entry['values'] : array();
			$ack    = isset( $entry['warn_ack'] ) && is_array( $entry['warn_ack'] ) ? $entry['warn_ack'] : array();

			// Keep only known field keys.
			$allowed = array();
			foreach ( $use_steps as $st ) {
				foreach ( (array) ( $st['fields'] ?? array() ) as $f ) {
					if ( ! empty( $f['key'] ) ) {
						$allowed[ (string) $f['key'] ] = true;
					}
				}
			}
			$filtered = array();
			foreach ( $values as $k => $v ) {
				if ( isset( $allowed[ (string) $k ] ) ) {
					$filtered[ (string) $k ] = $v;
				}
			}

			$check = MNS_Checklist::validate_answers( $use_steps, $filtered, $status, $final, $ack );
			if ( ! $check['ok'] ) {
				$first = reset( $check['errors'] );
				throw MNS_Error::validation( is_string( $first ) ? $first : 'چک‌لیست ناقص است.', 'checklist' );
			}

			$cleaned_by[ $sid ] = array(
				'values'    => $filtered,
				'warn_ack'  => $check['warnings'] ? array_fill_keys( array_keys( $check['warnings'] ), true ) : $ack,
				'saved_at'  => class_exists( 'MNS_Time', true ) ? MNS_Time::now_utc() : gmdate( 'Y-m-d H:i:s' ),
			);
		}

		if ( $final ) {
			// All required across groups.
			foreach ( $groups as $g ) {
				$sid       = (string) (int) ( $g['service_id'] ?? 0 );
				$use_steps = isset( $tpl_store[ $sid ]['steps'] ) ? $tpl_store[ $sid ]['steps'] : ( $g['steps'] ?? array() );
				$vals      = $cleaned_by[ $sid ]['values'] ?? array();
				$prog      = MNS_Checklist::required_progress( is_array( $use_steps ) ? $use_steps : array(), $vals, $status );
				if ( $prog['total'] > 0 && $prog['done'] < $prog['total'] ) {
					throw MNS_Error::validation( 'همهٔ موارد الزامی باید تکمیل شوند.', 'checklist' );
				}
			}
		}

		$data['by_service'] = $cleaned_by;
		$data['tpl']        = $tpl_store;
		return $data;
	}
}
