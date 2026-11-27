<?php
/**
 * Patient surveys (M6).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Surveys {

	/**
	 * @return array{open:array<int,array>,done:array<int,array>}
	 */
	public static function for_account( int $account_user_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'surveys' ) . ' WHERE account_user_id = %d ORDER BY created_at DESC LIMIT 50', // phpcs:ignore WordPress.DB.PreparedSQL
				$account_user_id
			),
			ARRAY_A
		);
		$open = array();
		$done = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$mapped = self::map_row( $r );
				if ( 'open' === (string) $r['status'] ) {
					$open[] = $mapped;
				} else {
					$done[] = $mapped;
				}
			}
		}
		return array( 'open' => $open, 'done' => $done );
	}

	/**
	 * @param array<string,mixed> $r DB row.
	 * @return array<string,mixed>
	 */
	private static function map_row( array $r ): array {
		$order = MNS_Order_Machine::get_order( (int) $r['order_id'] );
		$svc   = $order ? MNS_Services::get( (int) $order['service_id'] ) : null;
		$nid   = ! empty( $r['nurse_user_id'] ) ? (int) $r['nurse_user_id'] : 0;
		$nurse_name = '';
		$photo      = '';
		if ( $nid > 0 ) {
			$u = get_userdata( $nid );
			$nurse_name = $u ? (string) $u->display_name : '';
			if ( class_exists( 'MNS_Nurse_Avatar', true ) ) {
				$photo = MNS_Nurse_Avatar::for_user( $nid );
			}
		}
		$when = '';
		if ( $order && ! empty( $order['service_date'] ) ) {
			/* Date only — MNS_Format::human parses Y-m-d; slot labels break that. */
			$when = (string) $order['service_date'];
		} elseif ( ! empty( $r['submitted_at'] ) ) {
			$when = (string) $r['submitted_at'];
		} elseif ( ! empty( $r['created_at'] ) ) {
			$when = (string) $r['created_at'];
		}
		$scores = array();
		if ( ! empty( $r['scores'] ) ) {
			$decoded = json_decode( (string) $r['scores'], true );
			if ( is_array( $decoded ) ) {
				$scores = $decoded;
			}
		}
		$orderly = (int) ( $scores['orderly'] ?? ( $scores['order'] ?? 0 ) );
		return array(
			'id'            => (string) $r['id'],
			'order'         => $order ? (string) ( $order['code'] ?? '' ) : '',
			'service'       => MNS_Order_Items::title_for( (int) $r['order_id'], $svc ? (string) $svc['name'] : '' ),
			'when'          => $when,
			'nurse'         => $nurse_name,
			'nurse_user_id' => $nid,
			'photo'         => $photo,
			'status'        => (string) $r['status'],
			'comment'       => (string) ( $r['comment'] ?? '' ),
			'science'       => (int) ( $scores['science'] ?? 0 ),
			'ethics'        => (int) ( $scores['ethics'] ?? 0 ),
			'orderly'       => $orderly,
		);
	}

	/**
	 * Persist a patient rating for an open survey.
	 *
	 * @param array<string,mixed> $input science, ethics, orderly|order, comment, reasons, why_*.
	 * @return array{id:int,negative:bool}
	 */
	public static function submit( int $survey_id, int $account_user_id, array $input ): array {
		if ( $survey_id <= 0 || $account_user_id <= 0 ) {
			throw MNS_Error::not_found( 'پرسشنامه یافت نشد.' );
		}
		global $wpdb;
		$table = MNS_DB::table( 'surveys' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d AND account_user_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$survey_id,
				$account_user_id
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			throw MNS_Error::not_found( 'پرسشنامه یافت نشد.' );
		}
		if ( 'open' !== (string) ( $row['status'] ?? '' ) ) {
			throw MNS_Error::bad_state( 'این پرسشنامه قبلاً ارسال شده است.' );
		}

		$science = max( 0, min( 5, (int) ( $input['science'] ?? 0 ) ) );
		$ethics  = max( 0, min( 5, (int) ( $input['ethics'] ?? 0 ) ) );
		$orderly = max( 0, min( 5, (int) ( $input['orderly'] ?? ( $input['order'] ?? 0 ) ) ) );
		if ( $science < 1 || $ethics < 1 || $orderly < 1 ) {
			throw MNS_Error::validation( 'به هر سه بخش امتیاز بدهید.', 'scores' );
		}

		$allowed = array(
			'science' => array( 'wrong', 'hygiene', 'explain', 'pain' ),
			'ethics'  => array( 'rude', 'impatient', 'privacy', 'pay' ),
			'orderly' => array( 'late', 'noshow', 'tools', 'appearance' ),
		);
		$reasons_in = isset( $input['reasons'] ) && is_array( $input['reasons'] ) ? $input['reasons'] : array();
		$reasons    = array();
		$why        = array();
		$negative   = false;
		foreach ( array( 'science' => $science, 'ethics' => $ethics, 'orderly' => $orderly ) as $axis => $score ) {
			$low = $score <= 2;
			if ( $low ) {
				$negative = true;
			}
			$picked = array();
			if ( isset( $reasons_in[ $axis ] ) && is_array( $reasons_in[ $axis ] ) ) {
				foreach ( $reasons_in[ $axis ] as $rk ) {
					$key = sanitize_key( (string) $rk );
					if ( in_array( $key, $allowed[ $axis ], true ) ) {
						$picked[] = $key;
					}
				}
			}
			$why_key = 'why_' . $axis;
			$text    = isset( $input[ $why_key ] ) ? sanitize_text_field( (string) $input[ $why_key ] ) : '';
			if ( strlen( $text ) > 160 ) {
				$text = substr( $text, 0, 160 );
			}
			if ( $low && empty( $picked ) && '' === trim( $text ) ) {
				throw MNS_Error::validation( 'برای امتیاز پایین، علت را مشخص کنید.', $axis );
			}
			if ( $picked ) {
				$reasons[ $axis ] = array_values( array_unique( $picked ) );
			}
			if ( '' !== $text ) {
				$why[ $axis ] = $text;
			}
		}

		$scores = array(
			'science' => $science,
			'ethics'  => $ethics,
			'order'   => $orderly,
		);
		if ( $reasons ) {
			$scores['reasons'] = $reasons;
		}
		if ( $why ) {
			$scores['why'] = $why;
		}
		if ( $negative ) {
			$scores['negative'] = true;
		}

		$comment = isset( $input['comment'] ) ? sanitize_textarea_field( (string) $input['comment'] ) : '';
		if ( strlen( $comment ) > 400 ) {
			$comment = substr( $comment, 0, 400 );
		}

		$now = MNS_Time::now_utc();
		$ok  = $wpdb->update(
			$table,
			array(
				'scores'       => wp_json_encode( $scores, JSON_UNESCAPED_UNICODE ),
				'comment'      => $comment,
				'status'       => 'submitted',
				'submitted_at' => $now,
			),
			array(
				'id'              => $survey_id,
				'account_user_id' => $account_user_id,
				'status'          => 'open',
			),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d', '%d', '%s' )
		);
		if ( false === $ok || 0 === (int) $ok ) {
			$again = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT status FROM {$table} WHERE id = %d AND account_user_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$survey_id,
					$account_user_id
				)
			);
			if ( 'submitted' === (string) $again ) {
				throw MNS_Error::bad_state( 'این پرسشنامه قبلاً ارسال شده است.' );
			}
			throw MNS_Error::server( 'ثبت نظر انجام نشد؛ دوباره تلاش کنید.' );
		}

		return array(
			'id'       => $survey_id,
			'negative' => $negative,
		);
	}

	public static function open_for_order( int $order_id, int $account, int $nurse = 0 ): int {
		global $wpdb;
		$existing = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'surveys' ) . ' WHERE order_id = %d LIMIT 1', $order_id ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		if ( $existing ) {
			return (int) $existing;
		}
		$now = MNS_Time::now_utc();
		$wpdb->insert(
			MNS_DB::table( 'surveys' ),
			array(
				'order_id'         => $order_id,
				'account_user_id'  => $account,
				'nurse_user_id'    => $nurse ? $nurse : null,
				'status'           => 'open',
				'created_at'       => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Nurse "My ratings" bundle (P-32): averages only — never patient comments.
	 *
	 * @return array{
	 *   overall:float,science:float,ethics:float,order:float,
	 *   sample:int,services:int,badge_threshold:float,badge_min_sample:int
	 * }
	 */
	public static function ratings_for_nurse( int $nurse_user_id ): array {
		$threshold = (float) MNS_Settings::get( 'badge_threshold' );
		$min       = (int) MNS_Settings::get( 'badge_min_surveys' );
		$out       = array(
			'overall'          => 0.0,
			'science'          => 0.0,
			'ethics'           => 0.0,
			'order'            => 0.0,
			'sample'           => 0,
			'services'         => 0,
			'badge_threshold'  => $threshold > 0 ? $threshold : 4.8,
			'badge_min_sample' => $min > 0 ? $min : 5,
		);
		if ( $nurse_user_id <= 0 || ! MNS_Migrations::tables_ready() ) {
			return $out;
		}

		global $wpdb;
		$sv    = MNS_DB::table( 'surveys' );
		$ot    = MNS_DB::table( 'orders' );
		$srows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT scores FROM {$sv} WHERE nurse_user_id = %d AND status = 'submitted' AND scores IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$nurse_user_id
			)
		);
		$axes = array( 'science' => array(), 'ethics' => array(), 'order' => array() );
		$sum  = 0.0;
		$cnt  = 0;
		foreach ( (array) $srows as $json ) {
			$sc = json_decode( (string) $json, true );
			if ( ! is_array( $sc ) ) {
				continue;
			}
			$vals = array();
			foreach ( array( 'science', 'ethics', 'order' ) as $k ) {
				if ( isset( $sc[ $k ] ) ) {
					$v            = (float) $sc[ $k ];
					$axes[ $k ][] = $v;
					$vals[]       = $v;
				}
			}
			if ( empty( $vals ) ) {
				continue;
			}
			$sum += array_sum( $vals ) / count( $vals );
			++$cnt;
		}
		$out['sample'] = $cnt;
		if ( $cnt > 0 ) {
			$out['overall'] = round( $sum / $cnt, 1 );
			foreach ( $axes as $k => $vals ) {
				$out[ $k ] = $vals ? round( array_sum( $vals ) / count( $vals ), 1 ) : 0.0;
			}
		}

		$done = "'service_ended','needs_review','invoiced','paid','completed'";
		$out['services'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$ot} WHERE nurse_user_id = %d AND status IN ({$done})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$nurse_user_id
			)
		);

		return $out;
	}
}
