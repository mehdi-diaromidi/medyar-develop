<?php
/**
 * «اعتراض به مبلغ»: a patient questions an unpaid invoice, the invoice is locked, support looks at it and either
 * confirms the amount or corrects it. The open objection lives in the invoice meta (`dispute`), closed ones in
 * `disputes`; the invoice status is `dispute` while one is open.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Invoice_Disputes {

	public const STATUS     = 'dispute';
	public const REASON_MAX = 500;

	/**
	 * @param array<int,mixed> $line_indexes Rows the patient picked (optional), as numbered on the invoice page.
	 * @throws MNS_Error When the invoice is not the account's, not payable any more, or the reason is empty.
	 */
	public static function submit( string $number, int $user_id, array $line_indexes, string $reason ): void {
		$inv = MNS_Payments::invoice_by_number( $number );
		if ( ! $inv || (int) $inv['account_user_id'] !== $user_id ) {
			throw MNS_Error::not_found();
		}
		if ( self::STATUS === (string) $inv['status'] ) {
			throw MNS_Error::bad_state( 'اعتراض این فاکتور قبلاً ثبت شده و در حال بررسی است.' );
		}
		if ( 'unpaid' !== (string) $inv['status'] ) {
			throw MNS_Error::bad_state( 'فقط به فاکتور پرداخت‌نشده می‌توان اعتراض کرد.' );
		}
		$reason = trim( sanitize_textarea_field( $reason ) );
		if ( '' === $reason ) {
			throw MNS_Error::validation( 'دلیل اعتراض را بنویسید.', 'reason' );
		}
		$reason = mb_substr( $reason, 0, self::REASON_MAX );

		// The titles are taken from the stored invoice, never from the browser.
		$shown  = MNS_Patient_Invoices::totals( MNS_Patient_Invoices::live_lines( $inv, MNS_Patient_Invoices::live_item( $inv ) ) )['lines'];
		$picked = array();
		foreach ( array_unique( array_map( 'intval', $line_indexes ) ) as $i ) {
			if ( isset( $shown[ $i ] ) && (int) $shown[ $i ]['total'] >= 0 ) {
				$picked[] = array( 'title' => (string) $shown[ $i ]['title'], 'total' => (int) $shown[ $i ]['total'] );
			}
		}

		$meta            = self::meta( $inv );
		$meta['dispute'] = array(
			'reason' => $reason,
			'lines'  => $picked,
			'amount' => (int) $inv['amount'],
			'at'     => MNS_Time::now_utc(),
		);

		global $wpdb;
		$done = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . MNS_DB::table( 'invoices' ) . " SET status = %s, meta = %s, updated_at = %s WHERE id = %d AND status = 'unpaid'", // phpcs:ignore WordPress.DB.PreparedSQL
				self::STATUS,
				wp_json_encode( $meta ),
				MNS_Time::now_utc(),
				(int) $inv['id']
			)
		);
		if ( 1 !== (int) $done ) {
			throw MNS_Error::bad_state( 'وضعیت فاکتور تغییر کرده است. صفحه را تازه کنید.' );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'dispute', 'invoice', (int) $inv['id'], null, array( 'reason' => $reason ) );
		}
		try {
			MNS_Sms::dispute_opened( (int) $inv['id'] );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'dispute_sms_failed', array( 'invoice_id' => (int) $inv['id'], 'err' => $e->getMessage() ) );
		}
	}

	/**
	 * Closes the open objection and makes the invoice payable again.
	 *
	 * @param int $new_amount 0 keeps the amount; otherwise the corrected total (the nurse share follows it).
	 * @return int The amount the patient now has to pay.
	 * @throws MNS_Error When there is no open objection or the note is empty.
	 */
	public static function resolve( int $invoice_id, int $new_amount, string $note, int $actor ): int {
		global $wpdb;
		$table = MNS_DB::table( 'invoices' );
		$inv   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $invoice_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $inv ) ) {
			throw MNS_Error::not_found();
		}
		if ( self::STATUS !== (string) $inv['status'] ) {
			throw MNS_Error::bad_state( 'این فاکتور اعتراض باز ندارد.' );
		}
		$note = trim( sanitize_textarea_field( $note ) );
		if ( '' === $note ) {
			throw MNS_Error::validation( 'نتیجه‌ی بررسی را بنویسید.', 'note' );
		}
		$old    = (int) $inv['amount'];
		$amount = $new_amount > 0 ? $new_amount : $old;
		if ( $amount > 1000000000 ) {
			throw MNS_Error::validation( 'مبلغ اصلاح‌شده خیلی بزرگ است.', 'amount' );
		}
		// The share keeps the percentage it was issued with.
		$share = (int) $inv['nurse_share'];
		if ( $amount !== $old && $old > 0 ) {
			$share = (int) round( $share * $amount / $old );
		}

		$meta               = self::meta( $inv );
		$meta['disputes']   = isset( $meta['disputes'] ) && is_array( $meta['disputes'] ) ? $meta['disputes'] : array();
		$meta['disputes'][] = array_merge(
			isset( $meta['dispute'] ) && is_array( $meta['dispute'] ) ? $meta['dispute'] : array(),
			array( 'note' => $note, 'new_amount' => $amount, 'by' => $actor, 'closed_at' => MNS_Time::now_utc() )
		);
		unset( $meta['dispute'] );

		$done = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'unpaid', amount = %d, nurse_share = %d, meta = %s, updated_at = %s WHERE id = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$amount,
				$share,
				wp_json_encode( $meta ),
				MNS_Time::now_utc(),
				$invoice_id,
				self::STATUS
			)
		);
		if ( 1 !== (int) $done ) {
			throw MNS_Error::bad_state( 'وضعیت فاکتور تغییر کرده است. صفحه را تازه کنید.' );
		}
		if ( class_exists( 'MNS_Notes', true ) ) {
			MNS_Notes::add( 'invoice', $invoice_id, 'رسیدگی به اعتراض: ' . $note, $actor );
		}
		if ( class_exists( 'MNS_Audit', true ) ) {
			MNS_Audit::log( 'dispute_resolve', 'invoice', $invoice_id, array( 'amount' => $old ), array( 'amount' => $amount, 'note' => $note ) );
		}
		return $amount;
	}

	public static function open_count(): int {
		global $wpdb;
		if ( ! class_exists( 'MNS_DB', true ) || MNS_Migrations::current_version() < 2 ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE status = %s', self::STATUS ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Waiting objections, the oldest first.
	 *
	 * @return array<int,array<string,mixed>> Invoice rows, each with its `dispute` decoded.
	 */
	public static function open_list( int $limit = 100 ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE status = %s ORDER BY updated_at ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL
				self::STATUS,
				$limit
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$meta           = self::meta( $row );
			$row['dispute'] = isset( $meta['dispute'] ) && is_array( $meta['dispute'] ) ? $meta['dispute'] : array();
			$out[]          = $row;
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $invoice Invoice row.
	 * @return array<string,mixed>
	 */
	private static function meta( array $invoice ): array {
		$meta = json_decode( (string) ( $invoice['meta'] ?? '' ), true );
		return is_array( $meta ) ? $meta : array();
	}
}
