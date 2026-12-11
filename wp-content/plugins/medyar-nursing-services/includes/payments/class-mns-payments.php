<?php
/**
 * Online invoice payment orchestration (RUN-F / T-F.2–T-F.3).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Payments {

	public const CRON_HOOK     = 'mns_payment_attempts_sweep';
	public const PENDING_TTL   = 900;  // 15 minutes — reuse pending attempt.
	public const EXPIRE_AFTER  = 1800; // 30 minutes — sweep pending → inquiry/expired.

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'sweep_pending' ) );
		add_action( 'mns_nurse_share_credited', array( 'MNS_Nurse_Wallet', 'on_share_credited' ), 10, 3 );
	}

	public static function ensure_scheduled(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'fifteen_minutes', self::CRON_HOOK );
		}
	}

	public static function unschedule(): void {
		$ts = wp_next_scheduled( self::CRON_HOOK );
		while ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
			$ts = wp_next_scheduled( self::CRON_HOOK );
		}
	}

	/**
	 * Register a custom 15-minute schedule if missing.
	 *
	 * @param array<string,mixed> $schedules Schedules.
	 * @return array<string,mixed>
	 */
	public static function cron_schedules( array $schedules ): array {
		if ( ! isset( $schedules['fifteen_minutes'] ) ) {
			$schedules['fifteen_minutes'] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => 'Every 15 minutes (MNS payments)',
			);
		}
		return $schedules;
	}

	/**
	 * The invoice and its order, only if this account may pay it right now.
	 *
	 * @return array{0:array<string,mixed>,1:array<string,mixed>}
	 */
	private static function payable_invoice( string $invoice_number, int $user_id ): array {
		$inv = self::invoice_by_number( $invoice_number );
		if ( ! $inv || (int) $inv['account_user_id'] !== $user_id ) {
			throw MNS_Error::not_found();
		}
		if ( 'dispute' === (string) $inv['status'] ) {
			throw MNS_Error::bad_state( 'این فاکتور در حال بررسی اعتراض است و فعلاً قابل پرداخت نیست.' );
		}
		if ( 'unpaid' !== (string) $inv['status'] ) {
			throw MNS_Error::bad_state( 'این فاکتور قابل پرداخت نیست.' );
		}
		$order = MNS_Order_Machine::get_order( (int) $inv['order_id'] );
		if ( ! $order || 'invoiced' !== (string) $order['status'] ) {
			throw MNS_Error::bad_state( 'وضعیت سفارش برای پرداخت مناسب نیست.' );
		}
		if ( (int) $inv['amount'] <= 0 ) {
			throw MNS_Error::validation( 'مبلغ فاکتور نامعتبر است.', 'amount' );
		}
		return array( $inv, $order );
	}

	/** The smallest amount sent to the gateway (toman). */
	public const MIN_ONLINE = 1000;

	/**
	 * How much of an invoice the wallet can contribute when it cannot pay all of it (0 = no split).
	 */
	public static function wallet_part( int $amount, int $balance ): int {
		if ( $balance <= 0 || $balance >= $amount ) {
			return 0;
		}
		return max( 0, min( $balance, $amount - self::MIN_ONLINE ) );
	}

	/**
	 * The wallet share saved with a gateway attempt.
	 *
	 * @param array<string,mixed> $attempt Attempt row.
	 */
	private static function attempt_wallet_part( array $attempt ): int {
		$meta = json_decode( (string) ( $attempt['meta'] ?? '' ), true );
		return is_array( $meta ) ? max( 0, (int) ( $meta['wallet'] ?? 0 ) ) : 0;
	}

	private static function wallet_lock_name( int $invoice_id ): string {
		global $wpdb;
		return $wpdb->prefix . 'mns_wallet_pay_' . $invoice_id;
	}

	/**
	 * A verified gateway payment that was only part of the invoice: take the rest from the wallet and record it.
	 * If that is no longer possible (balance spent, invoice changed or already paid), the money paid at the gateway
	 * goes into the patient's wallet and the invoice stays as it is. Nothing is ever kept without a record.
	 *
	 * The wallet runs its own transaction, so this never runs inside MNS_DB::tx().
	 *
	 * @param array<string,mixed> $attempt Pending attempt row.
	 * @return string success|to_wallet|failed|skipped
	 */
	private static function finalize_split( array $attempt, int $part, string $ref ): string {
		global $wpdb;
		$aid  = (int) $attempt['id'];
		$iid  = (int) $attempt['invoice_id'];
		$uid  = (int) $attempt['account_user_id'];
		$lock = self::wallet_lock_name( $iid );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
			return 'skipped'; // stays pending; the sweep finishes it.
		}
		$outcome = 'failed';
		try {
			$claimed = $wpdb->query(
				$wpdb->prepare(
					'UPDATE ' . MNS_DB::table( 'payment_attempts' ) . " SET status = 'processing', ref_id = %s, verified_at = %s, updated_at = %s WHERE id = %d AND status = 'pending'", // phpcs:ignore WordPress.DB.PreparedSQL
					$ref,
					MNS_Time::now_utc(),
					MNS_Time::now_utc(),
					$aid
				)
			);
			if ( 1 !== (int) $claimed ) {
				return 'skipped';
			}
			$inv    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', $iid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			$online = (int) $attempt['amount'];
			$wallet = null !== self::wallet_balance( $uid ) ? Wallet_Manager::get_instance() : null;
			$why    = 'invoice_changed';

			if ( $wallet && is_array( $inv ) && 'unpaid' === (string) $inv['status'] && (int) $inv['amount'] === $online + $part ) {
				$code  = 'MNSW' . $iid . '-' . wp_generate_password( 8, false, false );
				$taken = $wallet->reduce_balance(
					$uid,
					$part,
					'spend',
					array(
						'status'           => 'completed',
						'transaction_code' => $code,
						'description'      => 'بخشی از فاکتور ' . (string) $inv['number'],
					)
				);
				if ( is_wp_error( $taken ) ) {
					$why = 'wallet_debit_failed';
				} else {
					$recorded = true;
					try {
						MNS_Invoices::record_payment( $iid, 'split', $ref, 0 );
					} catch ( \Throwable $e ) {
						$last     = self::latest_payment_for_invoice( $iid );
						$recorded = $last && (string) ( $last['tracking'] ?? '' ) === $ref;
						MNS_Log::error( 'split_pay_record_error', array( 'attempt_id' => $aid, 'invoice_id' => $iid, 'err' => $e->getMessage() ) );
					}
					if ( $recorded ) {
						self::mark_attempt( $aid, 'paid', $ref, array( 'wallet' => $part, 'wallet_code' => $code ) );
						$outcome = 'success';
					} else {
						$why  = 'record_failed';
						$back = $wallet->add_balance(
							$uid,
							$part,
							'refund_order',
							array(
								'status'           => 'completed',
								'transaction_code' => 'MNSR' . substr( $code, 4 ),
								'description'      => 'برگشت وجه فاکتور ' . (string) $inv['number'],
							)
						);
						if ( is_wp_error( $back ) ) {
							MNS_Log::error( 'split_pay_refund_failed', array( 'attempt_id' => $aid, 'invoice_id' => $iid, 'code' => $code, 'amount' => $part ) );
							$why = 'refund_failed';
						}
					}
				}
			}

			if ( 'success' !== $outcome ) {
				$credit = $wallet
					? $wallet->add_balance(
						$uid,
						$online,
						'refund_order',
						array(
							'status'           => 'completed',
							'transaction_code' => 'MNSG' . $aid, // one per attempt, so it can never be credited twice.
							'description'      => 'مبلغ پرداخت درگاه که روی فاکتور ثبت نشد',
						)
					)
					: null;
				$ok     = $wallet && ! is_wp_error( $credit ) && 'refund_failed' !== $why;
				self::mark_attempt( $aid, $ok ? 'paid_to_wallet' : 'paid_error', $ref, array( 'wallet' => $part, 'reason' => $why ) );
				MNS_Log::error( $ok ? 'split_pay_moved_to_wallet' : 'split_pay_needs_manual_refund', array( 'attempt_id' => $aid, 'invoice_id' => $iid, 'online' => $online, 'reason' => $why ) );
				$outcome = $ok ? 'to_wallet' : 'failed';
			}
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		if ( 'success' === $outcome ) {
			self::sms_payment_ok( $iid );
		}
		return $outcome;
	}

	/**
	 * The account's Toman wallet balance, or null when the wallet plugin is not available.
	 */
	public static function wallet_balance( int $user_id ): ?int {
		if ( $user_id <= 0 || ! class_exists( 'Wallet_Manager' ) || ! is_callable( array( 'Wallet_Manager', 'get_instance' ) ) ) {
			return null;
		}
		return (int) Wallet_Manager::get_instance()->get_balance( $user_id );
	}

	/**
	 * Pay a whole invoice from the wallet. The amount always comes from the invoice row; `$seen_amount` is only
	 * compared with it, so a patient never pays a figure that changed after the page was opened.
	 *
	 * The wallet runs its own transaction, so the order is: lock the invoice → take the money → record the payment.
	 * If recording fails the money goes straight back.
	 *
	 * @return array{paid:bool}
	 */
	public static function pay_with_wallet( string $invoice_number, int $user_id, int $seen_amount ): array {
		global $wpdb;
		list( $inv ) = self::payable_invoice( $invoice_number, $user_id );
		$iid         = (int) $inv['id'];
		if ( null === self::wallet_balance( $user_id ) ) {
			throw MNS_Error::bad_state( 'کیف پول در حال حاضر در دسترس نیست.' );
		}

		$lock = self::wallet_lock_name( $iid );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			throw MNS_Error::bad_state( 'پرداخت این فاکتور در حال انجام است. چند لحظه بعد صفحه را تازه کنید.' );
		}
		try {
			// Read again under the lock: another request may have paid it a moment ago.
			list( $inv ) = self::payable_invoice( $invoice_number, $user_id );
			$amount      = (int) $inv['amount'];
			if ( $seen_amount !== $amount ) {
				throw MNS_Error::bad_state( 'مبلغ فاکتور تغییر کرده است. صفحه را تازه کنید.' );
			}
			if ( (int) self::wallet_balance( $user_id ) < $amount ) {
				throw MNS_Error::bad_state( 'موجودی کیف پول کافی نیست.' );
			}

			$wallet = Wallet_Manager::get_instance();
			$code   = 'MNSW' . $iid . '-' . wp_generate_password( 8, false, false );
			$taken  = $wallet->reduce_balance(
				$user_id,
				$amount,
				'spend',
				array(
					'status'           => 'completed',
					'transaction_code' => $code,
					'description'      => 'پرداخت فاکتور ' . (string) $inv['number'],
				)
			);
			if ( is_wp_error( $taken ) ) {
				MNS_Log::warn( 'wallet_pay_debit_failed', array( 'invoice_id' => $iid, 'err' => $taken->get_error_message() ) );
				throw MNS_Error::bad_state( 'برداشت از کیف پول انجام نشد. دوباره تلاش کنید.' );
			}

			try {
				MNS_Invoices::record_payment( $iid, 'wallet', $code, 0 );
			} catch ( \Throwable $e ) {
				// The payment row may already be saved and only a later step failed.
				$last = self::latest_payment_for_invoice( $iid );
				if ( ! $last || (string) ( $last['tracking'] ?? '' ) !== $code ) {
					$back = $wallet->add_balance(
						$user_id,
						$amount,
						'refund_order',
						array(
							'status'           => 'completed',
							'transaction_code' => 'MNSR' . substr( $code, 4 ),
							'description'      => 'برگشت وجه فاکتور ' . (string) $inv['number'],
						)
					);
					MNS_Log::error(
						is_wp_error( $back ) ? 'wallet_pay_refund_failed' : 'wallet_pay_refunded',
						array( 'invoice_id' => $iid, 'code' => $code, 'amount' => $amount, 'err' => $e->getMessage() )
					);
					throw MNS_Error::server(
						is_wp_error( $back )
							? 'پرداخت ثبت نشد. برای برگشت مبلغ با پشتیبانی تماس بگیرید.'
							: 'پرداخت ثبت نشد و مبلغ به کیف پول برگشت.'
					);
				}
				MNS_Log::error( 'wallet_pay_after_record_failed', array( 'invoice_id' => $iid, 'err' => $e->getMessage() ) );
			}
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}

		self::sms_payment_ok( $iid );
		return array( 'paid' => true );
	}

	/**
	 * Start (or reuse) a payment attempt for an unpaid invoice owned by $user_id.
	 *
	 * @return array{redirect_url:string,authority:string,attempt_id:int}
	 */
	public static function start_pay( string $invoice_number, int $user_id, int $wallet_part = 0 ): array {
		global $wpdb;
		list( $inv, $order ) = self::payable_invoice( $invoice_number, $user_id );
		$amount             = (int) $inv['amount'];
		// Split payment: only the rest goes to the gateway. The wallet is charged after the gateway succeeds.
		if ( $wallet_part > 0 ) {
			if ( $wallet_part !== self::wallet_part( $amount, (int) self::wallet_balance( $user_id ) ) ) {
				throw MNS_Error::bad_state( 'موجودی کیف پول یا مبلغ فاکتور تغییر کرده است. صفحه را تازه کنید.' );
			}
			$amount -= $wallet_part;
		} else {
			$wallet_part = 0;
		}

		$iid = (int) $inv['id'];
		$now = MNS_Time::now_utc();
		$cut = gmdate( 'Y-m-d H:i:s', time() - self::PENDING_TTL );

		$existing = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'payment_attempts' ) . " WHERE invoice_id = %d AND status = 'pending' AND created_at >= %s ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				$iid,
				$cut
			),
			ARRAY_A
		);
		// An open attempt is reused only when it asks the gateway for the same split.
		if ( is_array( $existing ) && ! empty( $existing['authority'] )
			&& (int) $existing['amount'] === $amount && self::attempt_wallet_part( $existing ) === $wallet_part ) {
			$auth = (string) $existing['authority'];
			$redir = ( 0 === strpos( $auth, 'FAKE' ) )
				? 'https://example.test/mns-fake-pay/' . rawurlencode( $auth )
				: MNS_Payment_Gateway_Zarinpal::STARTPAY_URL . $auth;
			return array(
				'redirect_url' => $redir,
				'authority'    => $auth,
				'attempt_id'   => (int) $existing['id'],
				'reused'       => true,
			);
		}

		$gw = MNS_Payment_Gateways::get();
		// Placeholder authority until gateway returns real one (UNIQUE requires non-empty unique).
		$placeholder = 'PEND-' . wp_generate_password( 24, false, false );
		$ins         = $wpdb->insert(
			MNS_DB::table( 'payment_attempts' ),
			( $wallet_part > 0 ? array( 'meta' => wp_json_encode( array( 'wallet' => $wallet_part ) ) ) : array() ) + array(
				'invoice_id'      => $iid,
				'account_user_id' => $user_id,
				'authority'       => $placeholder,
				'amount'          => $amount,
				'status'          => 'pending',
				'created_at'      => $now,
				'updated_at'      => $now,
			)
		);
		if ( false === $ins ) {
			throw MNS_Error::server( 'ثبت تلاش پرداخت ممکن نشد.' );
		}
		$attempt_id = (int) $wpdb->insert_id;

		$mobile = '';
		foreach ( array( 'mobile', 'drplus_mobile', 'billing_phone' ) as $mk ) {
			$v = get_user_meta( $user_id, $mk, true );
			if ( is_string( $v ) && '' !== $v ) {
				$mobile = $v;
				break;
			}
		}

		$result = $gw->initiate(
			array(
				'id'           => $attempt_id,
				'invoice_id'   => $iid,
				'amount'       => $amount,
				'callback_url' => rest_url( 'mns/v1/payments/return' ),
				'description'  => 'پرداخت فاکتور ' . (string) $inv['number'],
				'mobile'       => $mobile,
				'order_id'     => (string) ( $order['code'] ?? $inv['number'] ),
			)
		);

		if ( empty( $result['ok'] ) || empty( $result['authority'] ) || empty( $result['redirect_url'] ) ) {
			$wpdb->update(
				MNS_DB::table( 'payment_attempts' ),
				array(
					'status'     => 'failed',
					'updated_at' => MNS_Time::now_utc(),
					'meta'       => wp_json_encode( array( 'error' => (string) ( $result['error'] ?? '' ), 'code' => $result['code'] ?? null ) ),
				),
				array( 'id' => $attempt_id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			throw MNS_Error::conflict( 'ERR_GATEWAY', (string) ( $result['error'] ?? 'شروع پرداخت ممکن نشد.' ) );
		}

		$authority = sanitize_text_field( (string) $result['authority'] );
		$upd       = $wpdb->update(
			MNS_DB::table( 'payment_attempts' ),
			array(
				'authority'  => $authority,
				'updated_at' => MNS_Time::now_utc(),
			),
			array( 'id' => $attempt_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		if ( false === $upd ) {
			throw MNS_Error::server( 'ذخیره‌ی شناسه‌ی درگاه ممکن نشد.' );
		}

		$redirect = (string) $result['redirect_url'];
		if ( 0 !== strpos( $redirect, 'http' ) ) {
			$redirect = MNS_Payment_Gateway_Zarinpal::STARTPAY_URL . $authority;
		}

		return array(
			'redirect_url' => $redirect,
			'authority'    => $authority,
			'attempt_id'   => $attempt_id,
			'reused'       => false,
		);
	}

	/** Remember where an open attempt was started from, keeping the rest of its meta. */
	public static function mark_source( int $attempt_id, string $source ): void {
		global $wpdb;
		$table = MNS_DB::table( 'payment_attempts' );
		$meta  = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta FROM {$table} WHERE id = %d", $attempt_id ) ), true ); // phpcs:ignore WordPress.DB.PreparedSQL
		$meta  = is_array( $meta ) ? $meta : array();
		$meta['source'] = sanitize_key( $source );
		$wpdb->update( $table, array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => $attempt_id, 'status' => 'pending' ), array( '%s' ), array( '%d', '%s' ) );
	}

	/**
	 * Public callback from Zarinpal (or Fake). Always redirects; never dumps data.
	 *
	 * @return string Absolute redirect URL.
	 */
	public static function handle_return( string $authority, string $status ): string {
		$authority = sanitize_text_field( $authority );
		$status    = sanitize_text_field( $status );
		$list_url  = MNS_Pages::panel_url( 'patient', 'invoices' );

		if ( '' === $authority ) {
			return add_query_arg( array( 'mns_pay' => 'error' ), $list_url );
		}

		global $wpdb;
		$attempt = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'payment_attempts' ) . ' WHERE authority = %s LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL
				$authority
			),
			ARRAY_A
		);
		if ( ! is_array( $attempt ) ) {
			return add_query_arg( array( 'mns_pay' => 'error' ), $list_url );
		}

		$inv = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', (int) $attempt['invoice_id'] ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		$number = is_array( $inv ) ? (string) $inv['number'] : '';
		$view   = $number ? MNS_Patient_Invoices::view_url( $number ) : $list_url;
		// Started from the payment link: back to that page, which needs no login.
		$meta = json_decode( (string) ( $attempt['meta'] ?? '' ), true );
		if ( is_array( $inv ) && is_array( $meta ) && 'link' === ( $meta['source'] ?? '' ) ) {
			$view = MNS_Pay_Link::url( $inv );
		}

		if ( 'paid' === (string) $attempt['status'] || 'paid_duplicate' === (string) $attempt['status'] ) {
			return add_query_arg( array( 'mns_result' => 'success' ), $view );
		}

		if ( 'paid_to_wallet' === (string) $attempt['status'] ) {
			return add_query_arg( array( 'mns_result' => 'credited' ), $view );
		}
		if ( 'processing' === (string) $attempt['status'] ) {
			return add_query_arg( array( 'mns_result' => 'pending' ), $view );
		}

		if ( 'OK' !== strtoupper( $status ) ) {
			self::mark_attempt( (int) $attempt['id'], 'failed', null, array( 'gateway_status' => $status ) );
			return add_query_arg( array( 'mns_result' => 'failed', 'mns_pay' => 'cancelled' ), $view );
		}

		$result = self::finalize_attempt( $attempt, 'OK' );
		if ( 'success' === $result ) {
			return add_query_arg( array( 'mns_result' => 'success' ), $view );
		}
		if ( 'duplicate' === $result ) {
			return add_query_arg( array( 'mns_result' => 'success' ), $view );
		}
		if ( 'skipped' === $result ) {
			// A simultaneous callback finalized it first: show the real outcome, not a false failure.
			$now_status = (string) $wpdb->get_var(
				$wpdb->prepare( 'SELECT status FROM ' . MNS_DB::table( 'payment_attempts' ) . ' WHERE id = %d', (int) $attempt['id'] ) // phpcs:ignore WordPress.DB.PreparedSQL
			);
			if ( in_array( $now_status, array( 'paid', 'paid_duplicate' ), true ) ) {
				return add_query_arg( array( 'mns_result' => 'success' ), $view );
			}
			if ( 'paid_to_wallet' === $now_status ) {
				return add_query_arg( array( 'mns_result' => 'credited' ), $view );
			}
			if ( in_array( $now_status, array( 'pending', 'processing' ), true ) ) {
				return add_query_arg( array( 'mns_result' => 'pending' ), $view );
			}
		}
		if ( 'to_wallet' === $result ) {
			return add_query_arg( array( 'mns_result' => 'credited' ), $view );
		}
		return add_query_arg( array( 'mns_result' => 'failed' ), $view );
	}

	/**
	 * Finalize a pending attempt after OK callback or successful inquiry.
	 *
	 * @param array<string,mixed> $attempt Attempt row.
	 * @return string success|duplicate|failed|mismatch|skipped|to_wallet
	 */
	public static function finalize_attempt( array $attempt, string $gateway_status = 'OK' ): string {
		$aid = (int) $attempt['id'];
		if ( 'pending' !== (string) $attempt['status'] ) {
			if ( in_array( (string) $attempt['status'], array( 'paid', 'paid_duplicate' ), true ) ) {
				return 'success';
			}
			return 'skipped';
		}

		$amount    = (int) $attempt['amount'];
		$authority = (string) $attempt['authority'];
		$gw        = MNS_Payment_Gateways::get();
		$verify    = $gw->verify( $authority, $amount, $gateway_status );

		if ( empty( $verify['ok'] ) ) {
			$code = $verify['code'] ?? null;
			if ( -50 === (int) $code || ! empty( $verify['amount'] ) && (int) $verify['amount'] !== $amount ) {
				self::mark_attempt( $aid, 'amount_mismatch', null, array( 'verify' => $verify ) );
				MNS_Log::error(
					'payment_amount_mismatch',
					array(
						'attempt_id' => $aid,
						'authority'  => $authority,
						'expected'   => $amount,
					)
				);
				return 'mismatch';
			}
			self::mark_attempt( $aid, 'failed', null, array( 'verify' => $verify ) );
			return 'failed';
		}

		$ref = sanitize_text_field( (string) ( $verify['ref_id'] ?? '' ) );

		$part = self::attempt_wallet_part( $attempt );
		if ( $part > 0 ) {
			return self::finalize_split( $attempt, $part, $ref );
		}

		$outcome = 'failed';
		try {
			MNS_DB::tx(
				static function () use ( $aid, $attempt, $ref, &$outcome ) {
					global $wpdb;
					$rows = $wpdb->query(
						$wpdb->prepare(
							'UPDATE ' . MNS_DB::table( 'payment_attempts' ) . " SET status = 'paid', ref_id = %s, verified_at = %s, updated_at = %s WHERE id = %d AND status = 'pending'", // phpcs:ignore WordPress.DB.PreparedSQL
							$ref,
							MNS_Time::now_utc(),
							MNS_Time::now_utc(),
							$aid
						)
					);
					if ( 1 !== (int) $rows ) {
						$outcome = 'skipped';
						return true;
					}

					$invoice_id = (int) $attempt['invoice_id'];
					$inv        = $wpdb->get_row(
						$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', $invoice_id ), // phpcs:ignore WordPress.DB.PreparedSQL
						ARRAY_A
					);
					if ( ! is_array( $inv ) || 'unpaid' !== (string) $inv['status'] ) {
						$wpdb->update(
							MNS_DB::table( 'payment_attempts' ),
							array(
								'status'     => 'paid_duplicate',
								'ref_id'     => $ref,
								'updated_at' => MNS_Time::now_utc(),
							),
							array( 'id' => $aid ),
							array( '%s', '%s', '%s' ),
							array( '%d' )
						);
						MNS_Log::warn(
							'payment_paid_duplicate_needs_manual_refund',
							array(
								'attempt_id' => $aid,
								'invoice_id' => $invoice_id,
								'ref_id'     => $ref,
							)
						);
						self::sms_attempt( $aid, 'paid_duplicate' );
						$outcome = 'duplicate';
						return true;
					}

					// Actor 0 = system (gateway callback).
					MNS_Invoices::record_payment( $invoice_id, 'zarinpal', $ref, 0 );
					$outcome = 'success';
					return true;
				}
			);
		} catch ( MNS_Error $e ) {
			// Concurrent payment may have won — treat as duplicate if invoice already paid.
			global $wpdb;
			$st = $wpdb->get_var(
				$wpdb->prepare( 'SELECT status FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', (int) $attempt['invoice_id'] ) // phpcs:ignore WordPress.DB.PreparedSQL
			);
			if ( 'paid' === (string) $st ) {
				self::mark_attempt( $aid, 'paid_duplicate', $ref, array( 'note' => 'record_payment_race' ) );
				MNS_Log::warn(
					'payment_paid_duplicate_needs_manual_refund',
					array(
						'attempt_id' => $aid,
						'invoice_id' => (int) $attempt['invoice_id'],
						'ref_id'     => $ref,
					)
				);
				return 'duplicate';
			}
			// Supervisor fix: the gateway already verified (the customer HAS paid); never label this plain "failed".
			self::mark_attempt( $aid, 'paid_error', $ref, array( 'error' => $e->getMessage() ) );
			MNS_Log::error( 'payment_verified_but_not_recorded', array( 'attempt_id' => $aid, 'invoice_id' => (int) $attempt['invoice_id'], 'ref_id' => $ref, 'err' => $e->getMessage() ) );
			return 'failed';
		} catch ( \Throwable $e ) {
			self::mark_attempt( $aid, 'paid_error', $ref, array( 'error' => $e->getMessage() ) );
			MNS_Log::error( 'payment_verified_but_not_recorded', array( 'attempt_id' => $aid, 'invoice_id' => (int) $attempt['invoice_id'], 'ref_id' => $ref, 'err' => $e->getMessage() ) );
			return 'failed';
		}

		if ( 'success' === $outcome ) {
			self::sms_payment_ok( (int) $attempt['invoice_id'] );
		}
		return $outcome;
	}

	/**
	 * Cron: expire or finalize old pending attempts.
	 */
	public static function sweep_pending(): void {
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', time() - self::EXPIRE_AFTER );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'payment_attempts' ) . " WHERE status = 'pending' AND created_at < %s ORDER BY id ASC LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL
				$cut
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return;
		}
		$gw = MNS_Payment_Gateways::get();
		foreach ( $rows as $attempt ) {
			$inq = $gw->inquiry( (string) $attempt['authority'] );
			if ( ! empty( $inq['ok'] ) && ! empty( $inq['payable'] ) ) {
				self::finalize_attempt( $attempt, 'OK' );
				continue;
			}
			self::mark_attempt( (int) $attempt['id'], 'expired', null, array( 'inquiry' => $inq ) );
		}
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_attention( int $limit = 50 ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'payment_attempts' ) . " WHERE status IN ('paid_duplicate','amount_mismatch','paid_error','processing') ORDER BY updated_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Latest payment row for an invoice (for admin display).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function latest_payment_for_invoice( int $invoice_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'payments' ) . ' WHERE invoice_id = %d ORDER BY id DESC LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL
				$invoice_id
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function invoice_by_number( string $number ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE number = %s LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL
				$number
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @param array<string,mixed>|null $meta Meta.
	 */
	private static function mark_attempt( int $id, string $status, ?string $ref_id, $meta = null ): void {
		global $wpdb;
		$data = array(
			'status'     => $status,
			'updated_at' => MNS_Time::now_utc(),
		);
		$fmt  = array( '%s', '%s' );
		if ( null !== $ref_id && '' !== $ref_id ) {
			$data['ref_id'] = $ref_id;
			$fmt[]          = '%s';
		}
		if ( in_array( $status, array( 'paid', 'paid_duplicate' ), true ) ) {
			$data['verified_at'] = MNS_Time::now_utc();
			$fmt[]               = '%s';
		}
		if ( null !== $meta ) {
			$data['meta'] = wp_json_encode( $meta );
			$fmt[]        = '%s';
		}
		$wpdb->update( MNS_DB::table( 'payment_attempts' ), $data, array( 'id' => $id ), $fmt, array( '%d' ) );
		self::sms_attempt( $id, $status );
	}

	/** A message problem must never change what happened to the money. */
	private static function sms_attempt( int $id, string $status ): void {
		try {
			MNS_Sms::payment_attempt( $id, $status );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'payment_sms_failed', array( 'attempt_id' => $id, 'err' => $e->getMessage() ) );
		}
	}

	private static function sms_payment_ok( int $invoice_id ): void {
		global $wpdb;
		$inv = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE id = %d', $invoice_id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		if ( ! is_array( $inv ) || ! class_exists( 'MNS_Sms', true ) ) {
			return;
		}
		$uid = (int) $inv['account_user_id'];
		$phone = '';
		foreach ( array( 'mobile', 'drplus_mobile', 'billing_phone' ) as $mk ) {
			$v = get_user_meta( $uid, $mk, true );
			if ( is_string( $v ) && '' !== $v ) {
				$phone = $v;
				break;
			}
		}
		if ( '' === $phone ) {
			MNS_Log::info( 'sms_payment_ok_no_phone', array( 'invoice_id' => $invoice_id ) );
			return;
		}
		$number = (string) $inv['number'];
		MNS_Sms::send(
			MNS_Sms::EVT_PAYMENT_OK,
			$phone,
			array(
				'number' => $number,
				'code'   => $number,
				'amount' => (string) (int) $inv['amount'],
				'role'   => 'patient',
				'url'    => class_exists( 'MNS_Patient_Invoices' ) ? MNS_Patient_Invoices::view_url( $number ) : '',
			),
			'mns:payment_ok:' . $invoice_id . ':' . $phone
		);
	}
}
