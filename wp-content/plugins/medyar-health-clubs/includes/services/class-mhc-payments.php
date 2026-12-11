<?php
/**
 * Course payments: wallet, Zarinpal via MNS_Payment_Gateways, test mode.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Payments {

	public const MIN_ONLINE   = 1000;
	public const PENDING_TTL  = 900;
	public const CRON_HOOK    = 'mhc_payment_sweep';

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'sweep_pending' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
	}

	/**
	 * @param array<string,mixed> $schedules Schedules.
	 * @return array<string,mixed>
	 */
	public static function cron_schedules( array $schedules ): array {
		if ( ! isset( $schedules['fifteen_minutes'] ) ) {
			$schedules['fifteen_minutes'] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => 'Every 15 minutes (MHC payments)',
			);
		}
		return $schedules;
	}

	public static function ensure_scheduled(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'fifteen_minutes', self::CRON_HOOK );
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function payable_course( int $course_id, int $user_id ): array {
		if ( $course_id < 1 || $user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			throw new RuntimeException( 'not_found' );
		}
		global $wpdb;
		$t   = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND club = %s LIMIT 1", $course_id, 'bp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) || (int) ( $row['patient_user_id'] ?? 0 ) !== $user_id ) {
			throw new RuntimeException( 'forbidden' );
		}
		if ( 'pending_payment' !== (string) ( $row['status'] ?? '' ) ) {
			throw new RuntimeException( 'not_payable' );
		}
		if ( (int) ( $row['price'] ?? 0 ) < 1 ) {
			throw new RuntimeException( 'bad_amount' );
		}
		// A held discount code: «price» is what is paid now, the full price stays in list_price.
		$quote             = class_exists( 'MHC_Coupons' ) ? MHC_Coupons::quote( $row ) : array( 'list' => (int) $row['price'], 'discount' => 0, 'final' => (int) $row['price'] );
		$row['list_price'] = (int) $quote['list'];
		$row['discount']   = (int) $quote['discount'];
		$row['price']      = (int) $quote['final'];
		return $row;
	}

	public static function wallet_balance( int $user_id ): ?int {
		if ( $user_id <= 0 || ! class_exists( 'Wallet_Manager' ) || ! is_callable( array( 'Wallet_Manager', 'get_instance' ) ) ) {
			return null;
		}
		return (int) Wallet_Manager::get_instance()->get_balance( $user_id );
	}

	public static function wallet_part( int $amount, int $balance ): int {
		if ( $balance <= 0 || $balance >= $amount ) {
			return 0;
		}
		return max( 0, min( $balance, $amount - self::MIN_ONLINE ) );
	}

	/**
	 * @return array{paid:bool,course:array<string,mixed>}
	 */
	public static function pay_with_wallet( int $course_id, int $user_id, int $seen_amount ): array {
		global $wpdb;
		$course = self::payable_course( $course_id, $user_id );
		$amount = (int) $course['price'];
		if ( $amount < 1 ) {
			return self::pay_free( $course, $user_id );
		}
		if ( null === self::wallet_balance( $user_id ) ) {
			throw new RuntimeException( 'wallet_unavailable' );
		}
		$lock = $wpdb->prefix . 'mhc_wallet_pay_' . $course_id;
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			throw new RuntimeException( 'busy' );
		}
		try {
			$course = self::payable_course( $course_id, $user_id );
			$amount = (int) $course['price'];
			if ( $seen_amount !== $amount ) {
				throw new RuntimeException( 'stale_amount' );
			}
			if ( (int) self::wallet_balance( $user_id ) < $amount ) {
				throw new RuntimeException( 'insufficient' );
			}
			$code  = 'MHCW' . $course_id . '-' . wp_generate_password( 8, false, false );
			$taken = Wallet_Manager::get_instance()->reduce_balance(
				$user_id,
				$amount,
				'spend',
				array(
					'status'           => 'completed',
					'transaction_code' => $code,
					'description'      => 'پرداخت دوره باشگاه فشار خون #' . $course_id,
				)
			);
			if ( is_wp_error( $taken ) ) {
				throw new RuntimeException( 'debit_failed' );
			}
			$fresh = self::mark_paid( $course, $user_id, $amount, $amount, 'wallet', $code, '' );
			return array(
				'paid'   => true,
				'course' => $fresh,
			);
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * @return array{redirect_url?:string,authority?:string,payment_id?:int,paid?:bool,course?:array<string,mixed>}
	 */
	public static function start_pay( int $course_id, int $user_id, int $wallet_part = 0 ): array {
		$course = self::payable_course( $course_id, $user_id );
		$amount = (int) $course['price'];
		if ( $amount < 1 ) {
			return self::pay_free( $course, $user_id );
		}
		$wallet_part = max( 0, min( $wallet_part, $amount ) );
		if ( $wallet_part > 0 ) {
			$bal = (int) ( self::wallet_balance( $user_id ) ?? 0 );
			if ( $wallet_part > $bal || ( $amount - $wallet_part ) < self::MIN_ONLINE ) {
				$wallet_part = self::wallet_part( $amount, $bal );
			}
		}
		$gateway_amount = $amount - $wallet_part;
		if ( $gateway_amount < 1 ) {
			return self::pay_with_wallet( $course_id, $user_id, $amount );
		}

		if ( ! class_exists( 'MNS_Payment_Gateways' ) ) {
			throw new RuntimeException( 'gateway_missing' );
		}

		global $wpdb;
		$lock = $wpdb->prefix . 'mhc_pay_start_' . $course_id;
		$got  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 8 ) );
		if ( 1 !== $got ) {
			throw new RuntimeException( 'busy' );
		}
		try {
			return self::start_pay_locked( $course_id, $user_id, $course, $amount, $wallet_part, $gateway_amount );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * @param array<string,mixed> $course Course row.
	 * @return array{redirect_url?:string,authority?:string,payment_id?:int,paid?:bool,course?:array<string,mixed>}
	 */
	private static function start_pay_locked( int $course_id, int $user_id, array $course, int $amount, int $wallet_part, int $gateway_amount ): array {
		global $wpdb;
		$pt   = MHC_DB::table( 'payments' );
		$now  = MHC_Clock::now_utc();
		$cut  = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() - self::PENDING_TTL );
		$reuse = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$pt} WHERE course_id = %d AND user_id = %d AND status = %s AND amount = %d AND created_at >= %s ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$course_id,
				$user_id,
				'pending',
				$gateway_amount,
				$cut
			),
			ARRAY_A
		);
		if ( is_array( $reuse ) && '' !== (string) ( $reuse['authority'] ?? '' ) ) {
			$raw = json_decode( (string) ( $reuse['raw'] ?? '' ), true );
			$url = is_array( $raw ) ? (string) ( $raw['redirect_url'] ?? '' ) : '';
			if ( '' !== $url ) {
				return array(
					'redirect_url' => $url,
					'authority'    => (string) $reuse['authority'],
					'payment_id'   => (int) $reuse['id'],
				);
			}
		}

		$wpdb->insert(
			$pt,
			array(
				'club'          => 'bp',
				'course_id'     => $course_id,
				'user_id'       => $user_id,
				'amount'        => $gateway_amount,
				'wallet_amount' => $wallet_part,
				'gateway'       => 'zarinpal',
				'authority'     => '',
				'status'        => 'pending',
				'raw'           => wp_json_encode( array( 'wallet' => $wallet_part ) ),
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		$payment_id = (int) $wpdb->insert_id;
		$mobile     = '';
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$mobile = (string) \DrPlus\Utils\User::get_phone( $user_id );
		}
		$callback = rest_url( MHC_REST::NS . '/payments/return' );
		$init     = MNS_Payment_Gateways::get()->initiate(
			array(
				'id'           => $payment_id,
				'amount'       => $gateway_amount,
				'callback_url' => $callback,
				'description'  => 'دوره باشگاه فشار خون #' . (int) ( $course['number'] ?? $course_id ),
				'mobile'       => $mobile,
				'order_id'     => (string) $course_id,
			)
		);
		if ( empty( $init['ok'] ) || empty( $init['authority'] ) || empty( $init['redirect_url'] ) ) {
			$wpdb->update(
				$pt,
				array(
					'status'     => 'failed',
					'updated_at' => MHC_Clock::now_utc(),
					'raw'        => wp_json_encode( $init ),
				),
				array( 'id' => $payment_id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			throw new RuntimeException( 'initiate_failed' );
		}
		$wpdb->update(
			$pt,
			array(
				'authority'  => (string) $init['authority'],
				'updated_at' => MHC_Clock::now_utc(),
				'raw'        => wp_json_encode(
					array(
						'wallet'       => $wallet_part,
						'redirect_url' => (string) $init['redirect_url'],
						'init'         => $init,
					)
				),
			),
			array( 'id' => $payment_id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
		return array(
			'redirect_url' => (string) $init['redirect_url'],
			'authority'    => (string) $init['authority'],
			'payment_id'   => $payment_id,
		);
	}

	/**
	 * A discount code covers the whole price: the course is paid without the gateway.
	 *
	 * @param array<string,mixed> $course Payable course (price 0).
	 * @return array{paid:bool,course:array<string,mixed>}
	 */
	private static function pay_free( array $course, int $user_id ): array {
		if ( (int) ( $course['discount'] ?? 0 ) < 1 ) {
			throw new RuntimeException( 'bad_amount' );
		}
		$course_id = (int) $course['id'];
		$fresh     = self::mark_paid( $course, $user_id, 0, 0, 'coupon', 'CPN' . $course_id, 'CPN-' . $course_id . '-' . wp_generate_password( 6, false, false ) );
		return array(
			'paid'   => true,
			'course' => $fresh,
		);
	}

	/**
	 * Develop-only instant success (admin + payment_test_mode).
	 *
	 * @return array{paid:bool,course:array<string,mixed>}
	 */
	public static function test_pay( int $course_id, int $user_id ): array {
		if ( ! MHC_Settings::payment_test_allowed() ) {
			throw new RuntimeException( 'forbidden' );
		}
		$course = self::payable_course( $course_id, $user_id );
		$amount = (int) $course['price'];
		$fresh  = self::mark_paid( $course, $user_id, $amount, 0, 'test', 'TEST' . $course_id, 'TEST-' . wp_generate_password( 6, false, false ) );
		return array(
			'paid'   => true,
			'course' => $fresh,
		);
	}

	public static function handle_return( string $authority, string $status ): string {
		$authority = sanitize_text_field( $authority );
		if ( '' === $authority || ! MHC_Migrations::tables_ready() ) {
			return 'failed';
		}
		global $wpdb;
		$pt  = MHC_DB::table( 'payments' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$pt} WHERE authority = %s ORDER BY id DESC LIMIT 1", $authority ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return 'failed';
		}
		if ( 'paid' === (string) $row['status'] ) {
			return 'success';
		}
		if ( 'pending' !== (string) $row['status'] ) {
			return 'failed';
		}
		if ( ! class_exists( 'MNS_Payment_Gateways' ) ) {
			return 'failed';
		}
		$verify = MNS_Payment_Gateways::get()->verify( $authority, (int) $row['amount'], $status );
		if ( empty( $verify['ok'] ) ) {
			$wpdb->update(
				$pt,
				array(
					'status'     => 'failed',
					'updated_at' => MHC_Clock::now_utc(),
					'raw'        => wp_json_encode( array_merge( (array) json_decode( (string) $row['raw'], true ), array( 'verify' => $verify ) ) ),
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			return 'failed';
		}
		$course = self::course_row( (int) $row['course_id'] );
		if ( ! $course ) {
			return 'failed';
		}
		if ( 'pending_payment' !== (string) ( $course['status'] ?? '' ) ) {
			$wpdb->update(
				$pt,
				array(
					'status'     => 'paid',
					'ref_id'     => (string) ( $verify['ref_id'] ?? '' ),
					'updated_at' => MHC_Clock::now_utc(),
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			return 'success';
		}
		$wallet_part = (int) ( $row['wallet_amount'] ?? 0 );
		$gateway_amt = (int) $row['amount'];
		$total       = $wallet_part + $gateway_amt;
		if ( $wallet_part > 0 ) {
			$uid = (int) $row['user_id'];
			if ( null === self::wallet_balance( $uid ) || (int) self::wallet_balance( $uid ) < $wallet_part ) {
				return 'failed';
			}
			$code  = 'MHCS' . (int) $row['id'] . '-' . wp_generate_password( 6, false, false );
			$taken = Wallet_Manager::get_instance()->reduce_balance(
				$uid,
				$wallet_part,
				'spend',
				array(
					'status'           => 'completed',
					'transaction_code' => $code,
					'description'      => 'سهم کیف پول دوره #' . (int) $row['course_id'],
				)
			);
			if ( is_wp_error( $taken ) ) {
				return 'failed';
			}
		}
		self::mark_paid(
			$course,
			(int) $row['user_id'],
			$total,
			$wallet_part,
			'zarinpal',
			(string) ( $verify['ref_id'] ?? '' ),
			$authority,
			(int) $row['id']
		);
		return 'success';
	}

	public static function sweep_pending(): void {
		if ( ! MHC_Migrations::tables_ready() || ! class_exists( 'MNS_Payment_Gateways' ) ) {
			return;
		}
		global $wpdb;
		$pt  = MHC_DB::table( 'payments' );
		$cut = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() - 1800 );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$pt} WHERE status = %s AND created_at < %s AND authority <> '' ORDER BY id ASC LIMIT 20", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'pending',
				$cut
			),
			ARRAY_A
		);
		foreach ( (array) $rows as $row ) {
			$inq = MNS_Payment_Gateways::get()->inquiry( (string) $row['authority'] );
			if ( ! empty( $inq['ok'] ) && ! empty( $inq['payable'] ) ) {
				self::handle_return( (string) $row['authority'], 'OK' );
			} else {
				$wpdb->update(
					$pt,
					array(
						'status'     => 'cancelled',
						'updated_at' => MHC_Clock::now_utc(),
					),
					array( 'id' => (int) $row['id'] ),
					array( '%s', '%s' ),
					array( '%d' )
				);
			}
		}
	}

	/**
	 * @param array<string,mixed> $course Course row.
	 * @return array<string,mixed>
	 */
	private static function mark_paid( array $course, int $user_id, int $paid_amount, int $wallet_amount, string $gateway, string $ref, string $authority, int $payment_id = 0 ): array {
		$course_id = (int) ( $course['id'] ?? 0 );
		$now       = MHC_Clock::now_utc();
		global $wpdb;
		$pt = MHC_DB::table( 'payments' );
		if ( $payment_id > 0 ) {
			$wpdb->update(
				$pt,
				array(
					'status'        => 'paid',
					'ref_id'        => $ref,
					'wallet_amount' => $wallet_amount,
					'updated_at'    => $now,
				),
				array( 'id' => $payment_id ),
				array( '%s', '%s', '%d', '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert(
				$pt,
				array(
					'club'          => 'bp',
					'course_id'     => $course_id,
					'user_id'       => $user_id,
					'amount'        => max( 0, $paid_amount - $wallet_amount ),
					'wallet_amount' => $wallet_amount,
					'gateway'       => $gateway,
					'authority'     => $authority,
					'ref_id'        => $ref,
					'status'        => 'paid',
					'created_at'    => $now,
					'updated_at'    => $now,
				),
				array( '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
			);
		}

		$to = ! empty( $course['doctor_id'] ) ? 'intake' : 'awaiting_doctor';
		$updated = MHC_Course_Machine::transition(
			$course_id,
			$to,
			array(
				'paid_amount'   => $paid_amount,
				'wallet_amount' => $wallet_amount,
				'paid_at'       => $now,
			)
		);
		if ( is_wp_error( $updated ) ) {
			throw new RuntimeException( 'transition_failed' );
		}
		if ( class_exists( 'MHC_Coupons' ) ) {
			MHC_Coupons::consume( $course_id, isset( $course['discount'] ) ? (int) $course['discount'] : null );
		}

		if ( $user_id > 0 ) {
			$phone = '';
			if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
				$phone = (string) \DrPlus\Utils\User::get_phone( $user_id );
			}
			$name = trim( (string) get_user_meta( $user_id, 'first_name', true ) . ' ' . get_user_meta( $user_id, 'last_name', true ) );
			if ( '' === $name ) {
				$name = 'بیمار';
			}
			MHC_Sms::send(
				'patient_paid',
				$phone,
				array(
					'name' => $name,
					'url'  => MHC_Pages::course_url( $course_id ),
				),
				'mhc:patient_paid:' . $course_id
			);
		}

		return is_array( $updated ) ? $updated : $course;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function course_row( int $course_id ): ?array {
		if ( $course_id < 1 ) {
			return null;
		}
		global $wpdb;
		$t = MHC_DB::table( 'courses' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $course_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}
}
