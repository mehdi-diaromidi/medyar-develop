<?php
/**
 * Patient loyalty stamp card.
 *
 * One stamp per paid order (owner decision 2026-11-27). When the card reaches loyalty_n stamps the account earns
 * one automatic discount for its next invoice (MNS_Discounts) and the card starts again from zero.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Loyalty {

	/** Stamps needed for a reward (setting loyalty_n). */
	public static function required(): int {
		return max( 1, min( 50, (int) MNS_Settings::get( 'loyalty_n' ) ) );
	}

	/**
	 * @return array{filled:int,required:int,reward:?array,rules:string,first_order:string}
	 */
	public static function for_account( int $account_user_id ): array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'loyalty_stamps' ) . ' WHERE account_user_id = %d', $account_user_id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		$required = self::required();
		$filled   = is_array( $row ) ? min( $required, max( 0, (int) $row['filled'] ) ) : 0;

		$reward = null;
		if ( class_exists( 'MNS_Discounts', true ) ) {
			$r = MNS_Discounts::reward_for( $account_user_id );
			if ( $r ) {
				$reward = array(
					'label'   => self::reward_label(),
					'expires' => (string) $r['expires_at'],
				);
			}
		}

		$first = '';
		$cfg   = MNS_Settings::get( 'disc_first' );
		if ( is_array( $cfg ) && (int) ( $cfg['value'] ?? 0 ) > 0 ) {
			$has = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE account_user_id = %d', $account_user_id ) // phpcs:ignore WordPress.DB.PreparedSQL
			);
			$first = $has > 0 ? 'استفاده‌شده' : 'روی اولین فاکتور اعمال می‌شود';
		}

		return array(
			'filled'      => $filled,
			'required'    => $required,
			'reward'      => $reward,
			'rules'       => 'هر سفارش پرداخت‌شده یک مهر است. با تکمیل کارت، تخفیف خودکار روی فاکتور بعدی شما اعمال می‌شود.',
			'first_order' => $first,
		);
	}

	/** «۱۵٪ تخفیف فاکتور بعدی» / «۱۰۰٬۰۰۰ تومان تخفیف فاکتور بعدی». */
	public static function reward_label(): string {
		$cfg = MNS_Discounts::clean_config( (array) MNS_Settings::get( 'disc_loyalty' ), true );
		$num = class_exists( 'MNS_Format', true ) ? array( 'MNS_Format', 'digits' ) : 'strval';
		$val = 'percent' === $cfg['type']
			? call_user_func( $num, (string) $cfg['value'] ) . '٪'
			: call_user_func( $num, number_format( $cfg['value'] ) ) . ' تومان';
		return $val . ' تخفیف فاکتور بعدی';
	}

	public static function add_stamp( int $account_user_id ): void {
		global $wpdb;
		$now      = MNS_Time::now_utc();
		$t        = MNS_DB::table( 'loyalty_stamps' );
		$required = self::required();
		$row      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE account_user_id = %d", $account_user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$filled   = ( is_array( $row ) ? (int) $row['filled'] : 0 ) + 1;

		// Card full: the reward is earned and the card starts again. With the loyalty discount switched off the card
		// simply stays full (nothing is lost if the admin turns it on later).
		if ( $filled >= $required && class_exists( 'MNS_Discounts', true ) && MNS_Discounts::grant_reward( $account_user_id ) ) {
			$filled = 0;
			if ( class_exists( 'MNS_Sms', true ) ) {
				MNS_Sms::loyalty_reward( $account_user_id );
			}
		}
		$filled = min( $required, $filled );

		if ( ! is_array( $row ) ) {
			$wpdb->insert(
				$t,
				array(
					'account_user_id' => $account_user_id,
					'filled'          => $filled,
					'required'        => $required,
					'updated_at'      => $now,
				)
			);
			return;
		}
		$wpdb->update( $t, array( 'filled' => $filled, 'required' => $required, 'updated_at' => $now ), array( 'id' => (int) $row['id'] ) );
	}
}
