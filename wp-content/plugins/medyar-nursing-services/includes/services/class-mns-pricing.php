<?php
/**
 * The one place prices are worked out (rule of 26 Nov 2026).
 *
 *  - Every service has a base price (`price_from`).
 *  - Checklist questions of type «extra» are the things a nurse may do beyond the normal visit; each has a unit
 *    price and a highest count. The service's range is: base … base + every extra at its highest count.
 *  - Consumables the nurse bought are typed in the checklist as name + amount. They are added to the invoice but
 *    never to the range.
 *  - Each marked extra and each consumable carries the nurse's words about it; they appear under the invoice row.
 *  - The invoice = base of each ordered service + the extras the nurse marked + the consumables
 *    + the consult fee when the doctor approved a medicine.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Pricing {

	public const MAX_CONSUMABLES = 30;
	public const MAX_AMOUNT      = 100000000;

	/**
	 * Everything the extras of a checklist can add.
	 *
	 * @param array<int,mixed> $steps Checklist steps.
	 */
	public static function extras_max( array $steps ): int {
		$sum = 0;
		foreach ( $steps as $step ) {
			foreach ( (array) ( $step['fields'] ?? array() ) as $f ) {
				if ( is_array( $f ) && 'extra' === ( $f['type'] ?? '' ) ) {
					$sum += max( 0, (int) ( $f['price'] ?? 0 ) ) * max( 1, (int) ( $f['max_qty'] ?? 1 ) );
				}
			}
		}
		return $sum;
	}

	/**
	 * Highest price of a service (without consumables).
	 *
	 * @param array<string,mixed> $service Normalized service row.
	 */
	public static function service_max( array $service ): int {
		$base = max( 0, (int) ( $service['price_from'] ?? 0 ) );
		if ( ! class_exists( 'MNS_Checklist', true ) ) {
			return $base;
		}
		$list = MNS_Checklist::resolve( $service );
		return $base + self::extras_max( (array) ( $list['steps'] ?? array() ) );
	}

	/**
	 * Consumable rows as they may be stored: a name, a whole positive amount in toman and what it was used for.
	 *
	 * @param mixed $raw Incoming rows.
	 * @return array<int,array{name:string,amount:int,note:string}>
	 */
	public static function clean_consumables( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			if ( ! is_array( $row ) || count( $out ) >= self::MAX_CONSUMABLES ) {
				continue;
			}
			$name   = trim( sanitize_text_field( (string) ( $row['name'] ?? '' ) ) );
			$name   = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 80 ) : substr( $name, 0, 80 );
			$digits = strtr( (string) ( $row['amount'] ?? '' ), array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ) );
			$amount = min( self::MAX_AMOUNT, (int) preg_replace( '/[^0-9]/', '', $digits ) );
			$note   = self::words( $row['note'] ?? '' );
			if ( '' === $name && 0 === $amount && '' === $note ) {
				continue;
			}
			$out[] = array( 'name' => $name, 'amount' => $amount, 'note' => $note );
		}
		return $out;
	}

	/** The nurse's words about one billed item, as stored. */
	private static function words( $raw ): string {
		$v = trim( sanitize_textarea_field( is_scalar( $raw ) ? (string) $raw : '' ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, 500 ) : substr( $v, 0, 500 );
	}

	/**
	 * Invoice rows of one order, from its services and what the nurse recorded.
	 *
	 * @return array<int,array{kind:string,title:string,qty:int,unit:int,sub?:string}>
	 */
	public static function order_lines( int $order_id ): array {
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! $order ) {
			return array();
		}
		$steps     = MNS_Execution::steps_for( $order_id );
		$checklist = (array) ( $steps['checklist'] ?? array() );
		$items     = MNS_Order_Items::for_order( $order_id );
		if ( ! $items ) {
			// Legacy orders: single service on the order row.
			$svc = MNS_Services::get( (int) $order['service_id'] );
			if ( $svc ) {
				$items = array( array( 'service_id' => (int) $svc['id'], 'name' => (string) $svc['name'], 'price_from' => (int) $svc['price_from'], 'is_extra' => false ) );
			}
		}
		$lines  = array();
		$extras = array();
		$seen   = array();
		foreach ( $items as $item ) {
			$sid = (int) $item['service_id'];
			// The base price the patient saw when ordering.
			$lines[] = array( 'kind' => 'base', 'title' => (string) $item['name'], 'qty' => 1, 'unit' => (int) $item['price_from'] );
			if ( isset( $seen[ $sid ] ) ) {
				continue; // the checklist (and so its extras) is per service.
			}
			$seen[ $sid ] = true;
			$svc          = MNS_Services::get( $sid );
			// Prices as they were when the nurse filled the checklist; today's only if nothing was saved.
			$list   = $checklist['tpl'][ (string) $sid ]['steps'] ?? ( $svc ? MNS_Checklist::resolve( $svc )['steps'] : array() );
			$values = (array) ( $checklist['by_service'][ (string) $sid ]['values'] ?? array() );
			foreach ( (array) $list as $step ) {
				foreach ( (array) ( $step['fields'] ?? array() ) as $f ) {
					if ( 'extra' !== ( $f['type'] ?? '' ) ) {
						continue;
					}
					$qty = min( max( 1, (int) ( $f['max_qty'] ?? 1 ) ), max( 0, (int) ( $values[ $f['key'] ] ?? 0 ) ) );
					if ( $qty > 0 ) {
						$extras[] = array( 'kind' => 'extra', 'title' => (string) $f['label'], 'qty' => $qty, 'unit' => max( 0, (int) ( $f['price'] ?? 0 ) ), 'sub' => self::words( $values[ $f['key'] . '__note' ] ?? '' ) );
					}
				}
			}
		}
		$lines = array_merge( $lines, $extras );
		foreach ( self::clean_consumables( $checklist['consumables'] ?? array() ) as $row ) {
			$lines[] = array( 'kind' => 'supply', 'title' => $row['name'], 'qty' => 1, 'unit' => $row['amount'], 'sub' => $row['note'] );
		}
		$fee = (int) MNS_Settings::get( 'consult_fee' );
		if ( $fee > 0 && 'ok' === (string) ( $steps['drug']['sections']['consult']['result'] ?? '' ) ) {
			$lines[] = array( 'kind' => 'drug', 'title' => 'مشاوره‌ی پزشک', 'qty' => 1, 'unit' => $fee );
		}
		return $lines;
	}

	/**
	 * @param array<int,array{qty:int,unit:int}> $lines Rows.
	 */
	public static function total( array $lines ): int {
		$sum = 0;
		foreach ( $lines as $line ) {
			$sum += (int) $line['qty'] * (int) $line['unit'];
		}
		return $sum;
	}

	public static function order_total( int $order_id ): int {
		return self::total( self::order_lines( $order_id ) );
	}

	/**
	 * Issue the invoice as soon as the nurse has finalised everything the order needs (decision 55).
	 * An order waiting for support («نیازمند بررسی») is left to the admin. A failure never loses the nurse's save.
	 */
	public static function invoice_when_finished( int $order_id ): void {
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! $order || 'service_ended' !== (string) $order['status'] ) {
			return;
		}
		$steps = MNS_Execution::steps_for( $order_id );
		$done  = static function ( string $key ) use ( $steps ): bool {
			return 'done' === (string) ( $steps[ $key ]['state'] ?? '' );
		};
		if ( ! $done( 'checklist' ) || ! $done( 'report' ) || ( MNS_Order_Items::needs_drug( $order_id ) && ! $done( 'drug' ) ) ) {
			return;
		}
		if ( MNS_Drug_Step::needs_review( (array) ( $steps['drug'] ?? array() ) ) ) {
			return;
		}
		try {
			MNS_Invoices::issue_for_order( $order_id, 0, 0 );
		} catch ( \Throwable $e ) {
			error_log( 'MNS: automatic invoice failed for order ' . $order_id . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
