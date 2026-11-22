<?php
/**
 * WP_List_Table for patient accounts (T-L.1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}
if ( ! class_exists( 'MNS_List_Table_Base', false ) ) {
	require_once __DIR__ . '/class-mns-list-table-base.php';
}

class MNS_Patients_Table extends MNS_List_Table_Base {

	/** @var array<string,mixed> */
	private $filters = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'mns_patient',
				'plural'   => 'mns_patients',
				'ajax'     => false,
			)
		);
		$this->filters = self::filters_from_request();
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function filters_from_request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		return array(
			'view' => isset( $_REQUEST['view'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['view'] ) ) : '',
			's'    => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '',
		);
		// phpcs:enable
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'account'   => 'حساب / موبایل',
			'patients'  => 'بیماران',
			'orders_n'  => 'سفارش‌ها',
			'last'      => 'آخرین خدمت',
			'paid'      => 'پرداخت‌شده',
			'unpaid'    => 'معوق',
			'loyalty'   => 'وفاداری / دوره‌ای',
		);
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_views() {
		$counts  = class_exists( 'MNS_Admin_Accounts', true ) ? MNS_Admin_Accounts::view_counts() : array();
		$current = (string) ( $this->filters['view'] ?? '' );
		$base    = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_PATIENTS );
		$labels  = array(
			''          => 'همه',
			'unpaid'    => 'دارای معوق',
			'stale'     => 'بدون سفارش ۶۰ روز',
			'new_month' => 'جدید این ماه',
		);
		$views = array();
		foreach ( $labels as $key => $lab ) {
			$count_key = '' === $key ? 'all' : $key;
			$url       = '' === $key ? $base : add_query_arg( 'view', $key, $base );
			$views[ $key ? $key : 'all' ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$current === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $lab ),
				esc_html( MNS_Admin_Ui::fa_n( (int) ( $counts[ $count_key ] ?? 0 ) ) )
			);
		}
		return $views;
	}

	public function prepare_items(): void {
		$per  = $this->get_items_per_page( 'mns_patients_per_page', 20 );
		$p    = $this->get_pagenum();
		$pack = MNS_Admin_Accounts::query(
			array_merge(
				$this->filters,
				array(
					'p'   => $p,
					'per' => $per,
				)
			)
		);
		$this->items = $pack['rows'];
		$this->set_pagination_args(
			array(
				'total_items' => (int) $pack['total'],
				'per_page'    => $per,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), array() );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_account( $item ) {
		$uid   = (int) ( $item['id'] ?? 0 );
		$name  = (string) ( $item['display_name'] ?? '' );
		$phone = (string) ( $item['phone'] ?? '' );
		$url   = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_PATIENTS, array( 'mns_account' => $uid ) );
		$out   = '<strong><a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a></strong>';
		if ( $phone ) {
			$out .= '<br><span dir="ltr">' . esc_html( MNS_Admin_Ui::phone( $phone ) ) . '</span>';
		}
		$actions = array(
			'view'   => '<a href="' . esc_url( $url ) . '">نمای ۳۶۰</a>',
			'manual' => '<a href="' . esc_url(
				MNS_Admin_Ui::url(
					MNS_Admin_Menu::SLUG_MANUAL,
					array( 'lookup_mobile' => $phone )
				)
			) . '">سفارش تلفنی</a>',
		);
		if ( $phone ) {
			$actions['call'] = '<a href="tel:' . esc_attr( preg_replace( '/\D+/', '', $phone ) ) . '">تماس</a>';
		}
		return $out . $this->row_actions( $actions );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_patients( $item ) {
		$n = (string) ( $item['patient_names'] ?? '' );
		return $n ? esc_html( $n ) : '—';
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_orders_n( $item ) {
		return esc_html( MNS_Admin_Ui::fa_n( (int) ( $item['orders_n'] ?? 0 ) ) );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_last( $item ) {
		$d = (string) ( $item['last_service'] ?? '' );
		if ( '' === $d ) {
			return '—';
		}
		$rel = method_exists( 'MNS_Admin_Ui', 'rel' ) ? MNS_Admin_Ui::rel( $d . ' 12:00:00' ) : '';
		$j   = MNS_Admin_Ui::jdate( $d . ' 00:00:00', false );
		return esc_html( $j ) . ( $rel ? '<br><span class="mns-muted">' . esc_html( $rel ) . '</span>' : '' );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_paid( $item ) {
		return esc_html( MNS_Admin_Ui::money( (int) ( $item['paid_sum'] ?? 0 ) ) );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_unpaid( $item ) {
		$a = (int) ( $item['unpaid_sum'] ?? 0 );
		$n = (int) ( $item['unpaid_n'] ?? 0 );
		if ( $a <= 0 ) {
			return '—';
		}
		return esc_html( MNS_Admin_Ui::money( $a ) ) . '<br><span class="mns-muted">' . esc_html( MNS_Admin_Ui::fa_n( $n ) ) . ' فاکتور</span>';
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_loyalty( $item ) {
		$loy = isset( $item['loyalty'] ) && is_array( $item['loyalty'] ) ? $item['loyalty'] : array();
		$f   = (int) ( $loy['filled'] ?? 0 );
		$r   = (int) ( $loy['required'] ?? 5 );
		$rec = (int) ( $item['recurring_n'] ?? 0 );
		$out = 'مهر ' . MNS_Admin_Ui::fa_n( $f ) . '/' . MNS_Admin_Ui::fa_n( $r );
		if ( $rec > 0 ) {
			$out .= ' · دوره‌ای ' . MNS_Admin_Ui::fa_n( $rec );
		}
		return esc_html( $out );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @param string              $column_name Column.
	 */
	public function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '—';
	}

	public function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$f = $this->filters;
		echo '<div class="alignleft actions">';
		echo '<input type="search" name="s" value="' . esc_attr( (string) ( $f['s'] ?? '' ) ) . '" placeholder="موبایل یا نام" />';
		submit_button( 'فیلتر', '', '', false );
		$export_args = array_filter(
			array(
				'page'   => MNS_Admin_Menu::SLUG_PATIENTS,
				'mns_dl' => 'patients',
				'view'   => $f['view'] ?? '',
				's'      => $f['s'] ?? '',
			),
			static function ( $v ) {
				return '' !== $v && null !== $v;
			}
		);
		$export = wp_nonce_url( add_query_arg( $export_args, admin_url( 'admin.php' ) ), 'mns_export_patients' );
		echo ' <a class="button" href="' . esc_url( $export ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span> خروجی CSV</a>';
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 */
	public static function stream_filtered_csv( array $filters ): void {
		$filters['p']   = 1;
		$filters['per'] = 5000;
		$pack = MNS_Admin_Accounts::query( $filters );
		$rows = $pack['rows'];
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mns-patients.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'شناسه', 'نام', 'موبایل', 'بیماران', 'سفارش‌ها', 'آخرین خدمت', 'پرداخت‌شده', 'معوق', 'وفاداری', 'دوره‌ای' ) );
		foreach ( $rows as $r ) {
			$loy = isset( $r['loyalty'] ) && is_array( $r['loyalty'] ) ? $r['loyalty'] : array();
			fputcsv(
				$out,
				array(
					(int) ( $r['id'] ?? 0 ),
					(string) ( $r['display_name'] ?? '' ),
					(string) ( $r['phone'] ?? '' ),
					(string) ( $r['patient_names'] ?? '' ),
					(int) ( $r['orders_n'] ?? 0 ),
					(string) ( $r['last_service'] ?? '' ),
					(int) ( $r['paid_sum'] ?? 0 ),
					(int) ( $r['unpaid_sum'] ?? 0 ),
					( (int) ( $loy['filled'] ?? 0 ) ) . '/' . ( (int) ( $loy['required'] ?? 5 ) ),
					(int) ( $r['recurring_n'] ?? 0 ),
				)
			);
		}
		fclose( $out );
		exit;
	}
}
