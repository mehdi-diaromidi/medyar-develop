<?php
/**
 * Patient discounts on the invoice (owner decision 2026-11-27): applied automatically, no code to type.
 *
 * - First order: the first invoice of an account (settings disc_first: percent|amount, value, cap, services).
 * - Loyalty: when the stamp card fills (loyalty_n stamps, one per paid order) the account earns one reward
 *   (settings disc_loyalty: percent|amount, value, cap, days valid). It is used on the next invoice and the
 *   card starts again from zero.
 * - disc_combine off: only the larger of the two applies.
 *
 * Discounts are separate negative lines on the invoice (kinds first_discount / loyalty, as MNS_Patient_Invoices::line_kinds()); the nurse share is taken from the amount after them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Discounts {

	public const META_REWARD = 'mns_loyalty_reward';

	/**
	 * Normalised discount config.
	 *
	 * @param array<string,mixed> $raw Raw setting.
	 * @return array{type:string,value:int,cap:int,days:int,services:array<int,string>}
	 */
	public static function clean_config( array $raw, bool $loyalty = false ): array {
		$type  = 'amount' === (string) ( $raw['type'] ?? '' ) ? 'amount' : 'percent';
		$value = max( 0, (int) ( $raw['value'] ?? 0 ) );
		if ( 'percent' === $type ) {
			$value = min( 100, $value );
		}
		$out = array(
			'type'  => $type,
			'value' => $value,
			'cap'   => max( 0, (int) ( $raw['cap'] ?? 0 ) ),
		);
		if ( $loyalty ) {
			$out['days'] = max( 1, min( 365, (int) ( $raw['days'] ?? 90 ) ) );
		} else {
			$out['services'] = array_values( array_filter( array_map( 'strval', (array) ( $raw['services'] ?? array() ) ) ) );
		}
		return $out;
	}

	/** @return array<string,mixed> */
	private static function config( string $key ): array {
		$raw = MNS_Settings::get( $key );
		return self::clean_config( is_array( $raw ) ? $raw : array(), 'disc_loyalty' === $key );
	}

	/** Toman off a subtotal for one config (0 when off). */
	private static function amount_off( array $cfg, int $subtotal ): int {
		if ( $subtotal <= 0 || $cfg['value'] <= 0 ) {
			return 0;
		}
		$off = 'percent' === $cfg['type'] ? (int) floor( $subtotal * $cfg['value'] / 100 ) : $cfg['value'];
		if ( $cfg['cap'] > 0 ) {
			$off = min( $off, $cfg['cap'] );
		}
		return max( 0, min( $off, $subtotal ) );
	}

	/** Whether this order would be the account's first invoice (and a listed service, when the setting limits them). */
	public static function first_order_applies( array $order, array $cfg ): bool {
		global $wpdb;
		$account = (int) ( $order['account_user_id'] ?? 0 );
		if ( $account <= 0 ) {
			return false;
		}
		$other = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE account_user_id = %d AND order_id <> %d', // phpcs:ignore WordPress.DB.PreparedSQL
				$account,
				(int) $order['id']
			)
		);
		if ( $other > 0 ) {
			return false;
		}
		if ( empty( $cfg['services'] ) ) {
			return true;
		}
		$ids = array( (int) ( $order['service_id'] ?? 0 ) );
		if ( class_exists( 'MNS_Order_Items', true ) ) {
			foreach ( MNS_Order_Items::for_order( (int) $order['id'] ) as $it ) {
				$ids[] = (int) $it['service_id'];
			}
		}
		foreach ( array_unique( $ids ) as $sid ) {
			$svc = $sid > 0 ? MNS_Services::get( $sid ) : null;
			if ( ! $svc ) {
				continue;
			}
			if ( in_array( (string) $sid, $cfg['services'], true ) || in_array( (string) ( $svc['slug'] ?? '' ), $cfg['services'], true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The account's unused, unexpired loyalty reward, or null.
	 *
	 * @return array{earned_at:string,expires_at:string}|null
	 */
	public static function reward_for( int $account_user_id ): ?array {
		$r = get_user_meta( $account_user_id, self::META_REWARD, true );
		if ( ! is_array( $r ) || empty( $r['expires_at'] ) ) {
			return null;
		}
		if ( strtotime( (string) $r['expires_at'] . ' UTC' ) < MNS_Time::now() ) {
			return null;
		}
		return $r;
	}

	/** Called by MNS_Loyalty when a card fills up. */
	public static function grant_reward( int $account_user_id ): bool {
		$cfg = self::config( 'disc_loyalty' );
		if ( $cfg['value'] <= 0 ) {
			return false;
		}
		update_user_meta(
			$account_user_id,
			self::META_REWARD,
			array(
				'earned_at'  => MNS_Time::now_utc(),
				'expires_at' => gmdate( 'Y-m-d H:i:s', MNS_Time::now() + $cfg['days'] * DAY_IN_SECONDS ),
			)
		);
		return true;
	}

	/**
	 * Discount lines for an invoice about to be issued.
	 *
	 * @param array<string,mixed> $order    Order row.
	 * @param int                 $subtotal Sum of the price lines.
	 * @return array<int,array<string,mixed>>
	 */
	public static function lines_for( array $order, int $subtotal ): array {
		if ( $subtotal <= 0 ) {
			return array();
		}
		$cands = array();
		$first = self::config( 'disc_first' );
		if ( $first['value'] > 0 && self::first_order_applies( $order, $first ) ) {
			$off = self::amount_off( $first, $subtotal );
			if ( $off > 0 ) {
				$cands[] = array( 'kind' => 'first_discount', 'title' => 'تخفیف سفارش اول', 'qty' => 1, 'unit' => -$off );
			}
		}
		$account = (int) ( $order['account_user_id'] ?? 0 );
		if ( $account > 0 && self::reward_for( $account ) ) {
			$off = self::amount_off( self::config( 'disc_loyalty' ), $subtotal );
			if ( $off > 0 ) {
				$cands[] = array( 'kind' => 'loyalty', 'title' => 'تخفیف کارت وفاداری', 'qty' => 1, 'unit' => -$off );
			}
		}
		if ( count( $cands ) < 2 ) {
			return $cands;
		}
		if ( MNS_Settings::get( 'disc_combine' ) ) {
			// Both together can never take the invoice below zero.
			$second = $cands[1];
			$second['unit'] = -min( -$second['unit'], max( 0, $subtotal + $cands[0]['unit'] ) );
			return $second['unit'] < 0 ? array( $cands[0], $second ) : array( $cands[0] );
		}
		return array( $cands[0]['unit'] <= $cands[1]['unit'] ? $cands[0] : $cands[1] );
	}

	/**
	 * After the invoice is stored: a used loyalty reward is spent.
	 *
	 * @param array<string,mixed>            $order Order row.
	 * @param array<int,array<string,mixed>> $lines Invoice lines.
	 */
	public static function consume( array $order, array $lines, int $invoice_id ): void {
		foreach ( $lines as $line ) {
			if ( 'loyalty' === ( $line['kind'] ?? '' ) ) {
				$account = (int) ( $order['account_user_id'] ?? 0 );
				delete_user_meta( $account, self::META_REWARD );
				if ( class_exists( 'MNS_Log', true ) ) {
					MNS_Log::info( 'loyalty_reward_used', array( 'account' => $account, 'invoice_id' => $invoice_id ) );
				}
				return;
			}
		}
	}
}
