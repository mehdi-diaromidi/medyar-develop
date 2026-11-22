<?php
/**
 * Admin CSV exports with nonce + current filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Export_Csv {

	public static function boot(): void {
		add_action( 'admin_init', array( __CLASS__, 'maybe_export' ) );
	}

	public static function maybe_export(): void {
		if ( empty( $_GET['mns_dl'] ) || empty( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! current_user_can( 'manage_options' ) && ! ( class_exists( 'MNS_Roles', true ) && current_user_can( MNS_Roles::CAP_MANAGE ) ) ) {
			return;
		}
		$kind = sanitize_key( wp_unslash( (string) $_GET['mns_dl'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// Only the two generic kinds are ours; other kinds (report_*, audit, coverage, nurses) are streamed by their own screens.
		if ( ! in_array( $kind, array( 'orders', 'invoices' ), true ) ) {
			return;
		}
		$page = sanitize_key( wp_unslash( (string) $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( MNS_Admin_Menu::SLUG_FINANCE !== $page && MNS_Admin_Menu::SLUG_MONITOR !== $page ) {
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mns_dl' ) || wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mns_export_invoices' ) ) ) {
			wp_die( esc_html__( 'لینک خروجی منقضی شده است؛ صفحه را تازه کنید.', 'medyar-nursing-services' ), '', array( 'response' => 403 ) );
		}

		if ( 'invoices' === $kind ) {
			self::stream_invoices();
		} else {
			self::stream_orders();
		}
	}

	private static function stream_orders(): void {
		$filters = class_exists( 'MNS_Orders_Table', true )
			? MNS_Orders_Table::filters_from_request()
			: array();
		$filters['per'] = 50000;
		$filters['p']   = 1;
		$pack           = MNS_Admin_Stats::query_orders( $filters );
		$rows           = MNS_Admin_Stats::hydrate_orders( $pack['rows'] );
		if ( count( $rows ) > 50000 ) {
			$rows = array_slice( $rows, 0, 50000 );
		}
		self::headers( 'mns-orders.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'کد', 'بیمار', 'تلفن', 'خدمت', 'تعداد اقلام', 'تاریخ خدمت', 'بازه', 'محل', 'پرستار', 'وضعیت', 'مبلغ فاکتور', 'وضعیت فاکتور', 'منبع', 'ثبت' ) );
		foreach ( $rows as $r ) {
			$amt = $r['invoice_amount'] ?? null;
			if ( null !== $amt && '' !== $amt ) {
				$amt = MNS_Admin_Ui::money( (int) $amt );
			} else {
				$amt = '';
			}
			fputcsv(
				$out,
				array(
					$r['code'] ?? '',
					$r['patient_name'] ?? '',
					$r['contact_phone'] ?? '',
					$r['service_name'] ?? '',
					$r['items_count'] ?? '',
					MNS_Admin_Ui::service_day( (string) ( $r['service_date'] ?? '' ) ),
					MNS_Admin_Ui::slot_label( (string) ( $r['slot_id'] ?? '' ) ),
					MNS_Admin_Ui::area_label( (string) ( $r['province_code'] ?? '' ), (int) ( $r['city_id'] ?? 0 ), (int) ( $r['district_no'] ?? 0 ) ),
					$r['nurse_name'] ?? '',
					MNS_Admin_Ui::status_label( (string) ( $r['status'] ?? '' ) ),
					$amt,
					$r['invoice_status'] ?? '',
					MNS_Admin_Ui::source_label( (string) ( $r['source'] ?? '' ) ),
					MNS_Admin_Ui::jdate( (string) ( $r['created_at'] ?? '' ), true ),
				)
			);
		}
		fclose( $out );
		exit;
	}

	private static function stream_invoices(): void {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . MNS_DB::table( 'invoices' ) . ' ORDER BY id DESC LIMIT 500', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		self::headers( 'mns-invoices.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'شناسه', 'شماره', 'سفارش', 'مبلغ', 'سهم پرستار', 'وضعیت', 'پرداخت', 'ایجاد' ) );
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				fputcsv(
					$out,
					array(
						$r['id'],
						$r['number'] ?? '',
						$r['order_id'] ?? '',
						$r['amount'] ?? '',
						$r['nurse_share'] ?? '',
						$r['status'] ?? '',
						$r['paid_at'] ?? '',
						$r['created_at'] ?? '',
					)
				);
			}
		}
		fclose( $out );
		exit;
	}

	private static function headers( string $filename ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
	}
}
