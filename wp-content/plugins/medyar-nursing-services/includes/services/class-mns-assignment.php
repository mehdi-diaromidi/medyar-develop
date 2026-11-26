<?php
/**
 * Assignment helpers (T-3.5 / R-ASG-*).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Assignment {

	/**
	 * Auto-pick best eligible nurse and assign.
	 *
	 * @return array<string,mixed> Order row.
	 */
	public static function auto_assign( int $order_id, int $actor_user_id = 0 ): array {
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! $order ) {
			throw MNS_Error::not_found();
		}
		if ( MNS_Order_Status::SUBMITTED !== $order['status'] ) {
			throw MNS_Error::bad_state();
		}
		$scope = self::scope_from_order( $order );
		$list  = MNS_Eligibility::nurses_for( $scope );
		if ( empty( $list ) ) {
			throw MNS_Error::conflict( 'ERR_NO_NURSE', 'پرستار واجد یافت نشد.' );
		}
		$ranked = self::rank( $list, $order );
		$best   = (int) $ranked[0]['user_id'];
		return MNS_Order_Machine::transition(
			'assign',
			array(
				'order_id'      => $order_id,
				'nurse_user_id' => $best,
				'mode'          => 'auto',
				'actor_user_id' => $actor_user_id,
				'actor_role'    => 'system',
			)
		);
	}

	/**
	 * Up to 5 suggestions with reasons.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function suggestions( int $order_id ): array {
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! $order ) {
			return array();
		}
		$list = MNS_Eligibility::nurses_for( self::scope_from_order( $order ) );
		$ranked = self::rank( $list, $order );
		$out = array();
		foreach ( array_slice( $ranked, 0, 5 ) as $i => $n ) {
			$u = get_userdata( (int) $n['user_id'] );
			$out[] = array(
				'user_id' => (int) $n['user_id'],
				'name'    => $u ? $u->display_name : ( '#' . $n['user_id'] ),
				'reason'  => isset( $n['_why'] ) && '' !== $n['_why'] ? (string) $n['_why'] : ( 0 === $i ? 'بهترین رتبه' : 'نامزد جایگزین' ),
				'score'   => isset( $n['_score'] ) ? $n['_score'] : 0,
				'breakdown' => (string) ( $n['_breakdown'] ?? '' ),
				'open_ids'  => (array) ( $n['_open_ids'] ?? array() ),
			);
		}
		return $out;
	}

	/**
	 * Admin assign / reassign with R-ASG-4 guards.
	 *
	 * @param array<string,mixed> $args force=1 to allow ineligible (not suspended).
	 * @return array<string,mixed>
	 */
	public static function admin_set_nurse( int $order_id, int $nurse_id, int $actor, bool $force = false ): array {
		$nurse = MNS_Nurse_Access::nurse_row( $nurse_id );
		if ( ! $nurse || 'approved' !== (string) $nurse['status'] ) {
			if ( $nurse && 'suspended' === (string) $nurse['status'] ) {
				throw MNS_Error::forbidden( 'پرستار تعلیق‌شده قابل تخصیص نیست.' );
			}
			throw MNS_Error::validation( 'پرستار تأییدشده نیست.' );
		}
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! $order ) {
			throw MNS_Error::not_found();
		}
		$scope = self::scope_from_order( $order );
		$eligible_ids = array_map(
			static function ( $r ) {
				return (int) $r['user_id'];
			},
			MNS_Eligibility::nurses_for( $scope )
		);
		$eligible = in_array( $nurse_id, $eligible_ids, true );
		if ( ! $eligible && ! $force ) {
			throw MNS_Error::conflict( 'ERR_CONFIRM', 'پرستار واجد شرایط نیست؛ برای ادامه تأیید صریح لازم است.', array( 'needs_force' => true ) );
		}

		if ( MNS_Order_Status::SUBMITTED === $order['status'] ) {
			return MNS_Order_Machine::transition(
				'assign',
				array(
					'order_id'          => $order_id,
					'nurse_user_id'     => $nurse_id,
					'mode'              => 'manual',
					'actor_user_id'     => $actor,
					'actor_role'        => 'admin',
					'skip_eligibility'  => ( $force && ! $eligible ),
				)
			);
		}
		if ( MNS_Order_Status::ASSIGNED === $order['status'] ) {
			return MNS_Order_Machine::transition(
				'reassign',
				array(
					'order_id'      => $order_id,
					'nurse_user_id' => $nurse_id,
					'actor_user_id' => $actor,
					'actor_role'    => 'admin',
				)
			);
		}
		throw MNS_Error::bad_state();
	}

	/**
	 * Unassigned submitted orders.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function unassigned( int $limit = 50 ): array {
		global $wpdb;
		$table = MNS_DB::table( 'orders' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = %s AND (nurse_user_id IS NULL OR nurse_user_id = 0) ORDER BY created_at ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				MNS_Order_Status::SUBMITTED,
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @return array<string,mixed>
	 */
	private static function scope_from_order( array $order ): array {
		return array(
			'service_id'    => (int) $order['service_id'],
			'province_code' => (string) $order['province_code'],
			'city_id'       => (int) $order['city_id'],
			'district_no'   => (int) $order['district_no'],
			'service_date'  => (string) $order['service_date'],
			'slot_id'       => (string) $order['slot_id'],
			'gender_pref'   => (string) $order['gender_pref'],
		);
	}

	/**
	 * Simple ranking: fewer active assigned today first (fairness), then user_id.
	 *
	 * @param array<int,array<string,mixed>> $list  Nurses.
	 * @param array<string,mixed>            $order Order.
	 * @return array<int,array<string,mixed>>
	 */
	/**
	 * Priority for automatic assignment and for the suggestions shown to the admin.
	 *
	 * Hard filters come first (MNS_Eligibility: service, region, gender, free in that slot). Among the eligible
	 * nurses each gets a 0–100 score from the weights in settings (asg_weights, sum 100):
	 * - prev   : has already served this patient (continuity of care);
	 * - rating : average patient survey (a nurse without surveys gets a neutral 0.7 so newcomers still get work);
	 * - fair   : fewer open orders and fewer assignments in the last 7 days → higher (spreads the work);
	 * - cancel : fewer cancellations caused by the nurse in the last 90 days → higher.
	 * Ties: fewer recent assignments, then the lower user id.
	 *
	 * @param array<int,array<string,mixed>> $list  Eligible nurses (user_id …).
	 * @param array<string,mixed>            $order Order row.
	 * @return array<int,array<string,mixed>>
	 */
	private static function rank( array $list, array $order ): array {
		if ( empty( $list ) ) {
			return $list;
		}
		global $wpdb;
		$ot  = MNS_DB::table( 'orders' );
		$ids = array_values( array_unique( array_map( static function ( $n ) { return (int) $n['user_id']; }, $list ) ) );
		$in  = implode( ',', array_map( 'intval', $ids ) );

		$w = class_exists( 'MNS_Settings', true ) ? MNS_Settings::get( 'asg_weights' ) : array();
		$w = is_array( $w ) ? $w : array();
		$weights = array(
			'prev'   => max( 0, (int) ( $w['prev'] ?? 35 ) ),
			'rating' => max( 0, (int) ( $w['rating'] ?? 30 ) ),
			'fair'   => max( 0, (int) ( $w['fair'] ?? 20 ) ),
			'cancel' => max( 0, (int) ( $w['cancel'] ?? 15 ) ),
		);
		$wsum = array_sum( $weights );
		if ( $wsum <= 0 ) {
			$weights = array( 'prev' => 35, 'rating' => 30, 'fair' => 20, 'cancel' => 15 );
			$wsum    = 100;
		}

		$map = static function ( $rows, string $col = 'c' ): array {
			$out = array();
			foreach ( (array) $rows as $r ) {
				$out[ (int) $r['nurse_user_id'] ] = (int) $r[ $col ];
			}
			return $out;
		};
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$load   = $map( $wpdb->get_results( "SELECT nurse_user_id, COUNT(*) AS c FROM {$ot} WHERE nurse_user_id IN ({$in}) AND status IN ('assigned','in_progress') GROUP BY nurse_user_id", ARRAY_A ) );
		$codes  = array(); // The open orders themselves, so the admin can check the count.
		$ids_of = array();
		foreach ( (array) $wpdb->get_results( "SELECT nurse_user_id, id, code FROM {$ot} WHERE nurse_user_id IN ({$in}) AND status IN ('assigned','in_progress') ORDER BY service_date ASC, id ASC", ARRAY_A ) as $r ) {
			$codes[ (int) $r['nurse_user_id'] ][]  = (string) $r['code'];
			$ids_of[ (int) $r['nurse_user_id'] ][] = (int) $r['id'];
		}
		$recent = $map( $wpdb->get_results( $wpdb->prepare( "SELECT nurse_user_id, COUNT(*) AS c FROM {$ot} WHERE nurse_user_id IN ({$in}) AND assigned_at >= %s AND status <> 'cancelled' GROUP BY nurse_user_id", gmdate( 'Y-m-d H:i:s', MNS_Time::now() - 7 * DAY_IN_SECONDS ) ), ARRAY_A ) );
		$prev   = $map( $wpdb->get_results( $wpdb->prepare( "SELECT nurse_user_id, COUNT(*) AS c FROM {$ot} WHERE nurse_user_id IN ({$in}) AND patient_id = %d AND id <> %d AND status IN ('service_ended','needs_review','completed','invoiced','paid') GROUP BY nurse_user_id", (int) ( $order['patient_id'] ?? 0 ), (int) ( $order['id'] ?? 0 ) ), ARRAY_A ) );
		$since  = gmdate( 'Y-m-d', MNS_Time::now() - 90 * DAY_IN_SECONDS );
		$done90 = $map( $wpdb->get_results( $wpdb->prepare( "SELECT nurse_user_id, COUNT(*) AS c FROM {$ot} WHERE nurse_user_id IN ({$in}) AND service_date >= %s AND status IN ('service_ended','needs_review','completed','invoiced','paid','cancelled') GROUP BY nurse_user_id", $since ), ARRAY_A ) );
		$bad90  = $map( $wpdb->get_results( $wpdb->prepare( "SELECT nurse_user_id, COUNT(*) AS c FROM {$ot} WHERE nurse_user_id IN ({$in}) AND service_date >= %s AND status = 'cancelled' AND cancel_counts_for_nurse = 1 GROUP BY nurse_user_id", $since ), ARRAY_A ) );
		$last   = array();
		foreach ( (array) $wpdb->get_results( "SELECT nurse_user_id, MAX(assigned_at) AS t FROM {$ot} WHERE nurse_user_id IN ({$in}) GROUP BY nurse_user_id", ARRAY_A ) as $r ) {
			$last[ (int) $r['nurse_user_id'] ] = (string) $r['t'];
		}
		$rating = array();
		$sv     = MNS_DB::table( 'surveys' );
		if ( $sv ) {
			$sum = array();
			$cnt = array();
			foreach ( (array) $wpdb->get_results( "SELECT nurse_user_id, scores FROM {$sv} WHERE nurse_user_id IN ({$in}) AND status = 'submitted' AND scores IS NOT NULL", ARRAY_A ) as $r ) {
				$sc = json_decode( (string) $r['scores'], true );
				if ( ! is_array( $sc ) ) {
					continue;
				}
				$vals = array();
				foreach ( $sc as $v ) {
					if ( is_numeric( $v ) ) {
						$vals[] = (float) $v;
					}
				}
				if ( ! $vals ) {
					continue;
				}
				$nid         = (int) $r['nurse_user_id'];
				$sum[ $nid ] = ( $sum[ $nid ] ?? 0 ) + array_sum( $vals ) / count( $vals );
				$cnt[ $nid ] = ( $cnt[ $nid ] ?? 0 ) + 1;
			}
			foreach ( $sum as $nid => $s ) {
				$rating[ $nid ] = $s / max( 1, $cnt[ $nid ] );
			}
		}
		// phpcs:enable

		foreach ( $list as &$n ) {
			$uid  = (int) $n['user_id'];
			$p    = min( 3, (int) ( $prev[ $uid ] ?? 0 ) ) / 3;
			$r    = isset( $rating[ $uid ] ) ? max( 0, min( 1, $rating[ $uid ] / 5 ) ) : 0.7;
			$f    = 1 - min( 10, 2 * (int) ( $load[ $uid ] ?? 0 ) + (int) ( $recent[ $uid ] ?? 0 ) ) / 10;
			$den  = (int) ( $done90[ $uid ] ?? 0 );
			$c    = $den > 0 ? 1 - min( 1, (int) ( $bad90[ $uid ] ?? 0 ) / $den ) : 1;
			$score = ( $weights['prev'] * $p + $weights['rating'] * $r + $weights['fair'] * $f + $weights['cancel'] * $c ) * 100 / $wsum;
			$n['_score']  = (int) round( $score );
			$n['_recent'] = (int) ( $recent[ $uid ] ?? 0 );
			$n['_last']   = (string) ( $last[ $uid ] ?? '' );
			$why = array();
			if ( $p > 0 ) {
				$why[] = 'قبلاً به این بیمار خدمت داده';
			}
			if ( isset( $rating[ $uid ] ) ) {
				$why[] = 'امتیاز ' . ( class_exists( 'MNS_Format', true ) ? MNS_Format::digits( number_format( $rating[ $uid ], 1 ) ) : number_format( $rating[ $uid ], 1 ) );
			}
			$open  = $codes[ $uid ] ?? array();
			$why[] = ! $open ? 'الان سفارش باز ندارد' : 'سفارش باز: ' . MNS_Format::digits( (string) count( $open ) ) . ' (کد ' . MNS_Format::digits( implode( '، ', array_slice( $open, 0, 3 ) ) ) . ( count( $open ) > 3 ? '، …' : '' ) . ')';
			if ( (int) ( $bad90[ $uid ] ?? 0 ) > 0 ) {
				$why[] = 'لغو در ۹۰ روز: ' . ( class_exists( 'MNS_Format', true ) ? MNS_Format::digits( (string) (int) $bad90[ $uid ] ) : (string) (int) $bad90[ $uid ] );
			}
			$n['_why']      = implode( ' · ', $why );
			$n['_open_ids'] = $ids_of[ $uid ] ?? array();
			// Where the score comes from: points earned out of each weight.
			$part = static function ( string $label, float $value, int $weight ) use ( $wsum ): string {
				return $label . ' ' . MNS_Format::digits( (string) round( $weight * $value * 100 / $wsum ) ) . ' از ' . MNS_Format::digits( (string) round( $weight * 100 / $wsum ) );
			};
			$n['_breakdown'] = implode(
				' · ',
				array(
					$part( 'سابقه با همین بیمار', $p, $weights['prev'] ),
					$part( isset( $rating[ $uid ] ) ? 'رضایت بیماران' : 'رضایت (بدون نظرسنجی، امتیاز پیش‌فرض)', $r, $weights['rating'] ),
					$part( 'توزیع عادلانهٔ کار', $f, $weights['fair'] ),
					$part( 'لغو نکردن', $c, $weights['cancel'] ),
				)
			);
		}
		unset( $n );
		usort(
			$list,
			static function ( $a, $b ) {
				if ( (int) $a['_score'] !== (int) $b['_score'] ) {
					return (int) $b['_score'] <=> (int) $a['_score'];
				}
				if ( (int) $a['_recent'] !== (int) $b['_recent'] ) {
					return (int) $a['_recent'] <=> (int) $b['_recent'];
				}
				if ( (string) $a['_last'] !== (string) $b['_last'] ) {
					return strcmp( (string) $a['_last'], (string) $b['_last'] );
				}
				return (int) $a['user_id'] <=> (int) $b['user_id'];
			}
		);
		return $list;
	}

	/**
	 * Automatic mode: assign waiting orders (orders placed while no nurse was free, or before the switch to auto).
	 * Skips services that are always coordinated by support. Bounded per run; called by cron and right after
	 * the admin switches the setting to «خودکار».
	 *
	 * @return int Orders assigned in this run.
	 */
	public static function sweep( int $limit = 20 ): int {
		if ( ! class_exists( 'MNS_Settings', true ) || 'auto' !== (string) MNS_Settings::get( 'assignment_mode' ) ) {
			return 0;
		}
		global $wpdb;
		$ot   = MNS_DB::table( 'orders' );
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$ot} WHERE status = 'submitted' AND (nurse_user_id IS NULL OR nurse_user_id = 0) AND service_date >= %s ORDER BY service_date ASC, id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				class_exists( 'MNS_Time', true ) ? MNS_Time::today_tehran() : gmdate( 'Y-m-d' ),
				max( 1, min( 100, $limit ) )
			)
		);
		$done = 0;
		foreach ( (array) $rows as $oid ) {
			$oid = (int) $oid;
			if ( self::needs_support( $oid ) ) {
				continue;
			}
			try {
				self::auto_assign( $oid, 0 );
				++$done;
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// No eligible / free nurse yet: stays in the queue for the admin or the next run.
			}
		}
		return $done;
	}

	/** Whether any service in the order is «تخصیص دستی» (coordinated by support). */
	private static function needs_support( int $order_id ): bool {
		$items = class_exists( 'MNS_Order_Items', true ) ? MNS_Order_Items::for_order( $order_id ) : array();
		foreach ( (array) $items as $it ) {
			$svc = MNS_Services::get( (int) ( $it['service_id'] ?? 0 ) );
			if ( $svc && ! empty( $svc['manual_assign'] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function boot_cron(): void {
		add_filter(
			'cron_schedules',
			static function ( $s ) {
				$s['mns_10min'] = array( 'interval' => 600, 'display' => 'MNS every 10 minutes' );
				return $s;
			}
		);
		add_action( 'mns_auto_assign_sweep', array( __CLASS__, 'cron_sweep' ) );
		add_action(
			'init',
			static function () {
				if ( ! wp_next_scheduled( 'mns_auto_assign_sweep' ) ) {
					wp_schedule_event( time() + 120, 'mns_10min', 'mns_auto_assign_sweep' );
				}
			}
		);
	}

	public static function cron_sweep(): void {
		try {
			self::sweep( 20 );
		} catch ( \Throwable $e ) {
			if ( class_exists( 'MNS_Log', true ) ) {
				MNS_Log::error( 'auto_assign_sweep: ' . $e->getMessage() );
			}
		}
	}
}
