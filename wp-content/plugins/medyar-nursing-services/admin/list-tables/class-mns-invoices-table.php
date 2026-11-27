<?php
/**
 * WP_List_Table for invoices (T-J.2).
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

class MNS_Invoices_Table extends MNS_List_Table_Base {

	/** @var array<string,mixed> */
	private $filters = array();

	/** @var int */
	public $sum_amount = 0;

	/** @var int */
	public $sum_share = 0;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'mns_invoice',
				'plural'   => 'mns_invoices',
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
		$filters = array(
			'view'        => isset( $_REQUEST['view'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['view'] ) ) : '',
			'status'      => isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['status'] ) ) : '',
			'nurse_id'    => isset( $_REQUEST['nurse_id'] ) ? absint( $_REQUEST['nurse_id'] ) : 0,
			'method'      => isset( $_REQUEST['method'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['method'] ) ) : '',
			'amount_min'  => isset( $_REQUEST['amount_min'] ) ? absint( preg_replace( '/\D+/', '', (string) $_REQUEST['amount_min'] ) ) : 0,
			'amount_max'  => isset( $_REQUEST['amount_max'] ) ? absint( preg_replace( '/\D+/', '', (string) $_REQUEST['amount_max'] ) ) : 0,
			'date_from'   => isset( $_REQUEST['date_from'] ) ? MNS_Admin_Ui::parse_service_date_filter( wp_unslash( (string) $_REQUEST['date_from'] ) ) : '',
			'date_to'     => isset( $_REQUEST['date_to'] ) ? MNS_Admin_Ui::parse_service_date_filter( wp_unslash( (string) $_REQUEST['date_to'] ) ) : '',
			's'           => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '',
			'orderby'     => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['orderby'] ) ) : '',
			'order'       => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['order'] ) ) : '',
		);
		// phpcs:enable
		// Opening the tab shows the work to do; a search or a filter from elsewhere looks through everything.
		if ( '' === $filters['view'] && '' === $filters['s'] && ! $filters['nurse_id'] && '' === $filters['method']
			&& '' === $filters['status'] && '' === $filters['date_from'] && '' === $filters['date_to'] ) {
			$filters['view'] = 'unpaid';
		}
		if ( 'paid' === $filters['view'] && '' === $filters['orderby'] ) {
			$filters['orderby'] = 'paid_at';
		}
		return $filters;
	}

	public function get_columns() {
		return array(
			'number'  => 'فاکتور',
			'patient' => 'بیمار',
			'nurse'   => 'پرستار',
			'amount'  => 'مبلغ',
			'status'  => 'وضعیت',
			'issued'  => 'صدور',
			'next'    => 'کار بعدی',
		);
	}

	protected function get_sortable_columns() {
		return array(
			'amount' => array( 'amount', false ),
			'issued' => array( 'issued_at', true ),
		);
	}

	protected function get_views() {
		$counts  = MNS_Admin_Finance_Stats::invoice_view_counts();
		$current = (string) ( $this->filters['view'] ?? '' );
		$current = '' === $current ? 'all' : $current;
		$labels  = array(
			'unpaid' => 'منتظر پرداخت',
			'ready'  => 'منتظر صدور فاکتور',
			'paid'   => 'پرداخت‌شده',
			'all'    => 'همه',
		);
		$views = array();
		foreach ( $labels as $key => $lab ) {
			$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_FINANCE, array( 'tab' => 'invoices', 'view' => $key ) );
			$views[ $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$current === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $lab ),
				esc_html( MNS_Admin_Ui::fa_n( (int) ( $counts[ $key ] ?? 0 ) ) )
			);
		}
		return $views;
	}

	public function prepare_items(): void {
		$per = $this->get_items_per_page( 'mns_invoices_per_page', 20 );
		$pack = MNS_Admin_Finance_Stats::query_invoices(
			array_merge(
				$this->filters,
				array(
					'p'   => $this->get_pagenum(),
					'per' => $per,
				)
			)
		);
		$this->items = $pack['rows'];
		$this->sum_amount = (int) $pack['sum_amount'];
		$this->sum_share  = (int) $pack['sum_share'];
		$this->set_pagination_args(
			array(
				'total_items' => $pack['total'],
				'per_page'    => $per,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'number' );
	}

	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		$f = $this->filters;
		echo '<div class="alignleft actions mns-filters">';
		if ( ! empty( $f['view'] ) ) {
			printf( '<input type="hidden" name="view" value="%s" />', esc_attr( (string) $f['view'] ) );
		}
		printf(
			'<input type="text" class="mns-date-input" name="date_from" dir="ltr" value="%s" placeholder="از تاریخ" /> ',
			esc_attr( MNS_Admin_Ui::jalali_ymd_input( (string) $f['date_from'] ) )
		);
		printf(
			'<input type="text" class="mns-date-input" name="date_to" dir="ltr" value="%s" placeholder="تا تاریخ" /> ',
			esc_attr( MNS_Admin_Ui::jalali_ymd_input( (string) $f['date_to'] ) )
		);
		$nurse_rows = MNS_Admin_Ui::approved_nurse_rows();
		echo '<span class="mns-nurse-picker" data-mns-nurse-picker data-nurses="' . esc_attr( wp_json_encode( $nurse_rows ) ) . '">';
		echo '<input type="hidden" name="nurse_id" value="' . esc_attr( (string) (int) $f['nurse_id'] ) . '" />';
		$nurse_name = '';
		foreach ( $nurse_rows as $nr ) {
			if ( (int) $nr['id'] === (int) $f['nurse_id'] ) {
				$nurse_name = (string) $nr['name'];
				break;
			}
		}
		printf( '<input type="search" data-mns-picker-input placeholder="پرستار…" value="%s" autocomplete="off" />', esc_attr( $nurse_name ) );
		echo '<div class="mns-picker-list" data-mns-picker-list hidden></div></span> ';
		MNS_Admin_Ui::keyed_select(
			'method',
			array(
				''         => 'همه روش‌ها',
				'cash'     => 'نقدی',
				'card'     => 'کارت‌به‌کارت',
				'zarinpal' => 'زرین‌پال',
				'wallet'   => 'کیف پول',
				'split'    => 'کیف پول و زرین‌پال',
			),
			(string) $f['method'],
			'mns-autosubmit'
		);
		submit_button( 'فیلتر', '', 'filter_action', false );
		$export = wp_nonce_url(
			add_query_arg(
				array_filter(
					array(
						'page'      => MNS_Admin_Menu::SLUG_FINANCE,
						'tab'       => 'invoices',
						'mns_dl'=> 'invoices',
						'view'      => $f['view'],
						'nurse_id'  => $f['nurse_id'],
						'method'    => $f['method'],
						'date_from' => $f['date_from'],
						'date_to'   => $f['date_to'],
						's'         => $f['s'],
					)
				),
				admin_url( 'admin.php' )
			),
			'mns_export_invoices'
		);
		echo ' <a class="button" href="' . esc_url( $export ) . '">CSV</a>';
		echo '</div>';
	}

	public function column_number( $item ) {
		$num  = (string) ( $item['number'] ?? '' );
		$oid  = (int) ( $item['order_id'] ?? 0 );
		$code = (string) ( $item['order_code'] ?? ( '#' . $oid ) );
		$url  = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => $oid ) );
		return '<code dir="ltr">' . esc_html( $num ) . '</code><div class="mns-muted">سفارش <a href="' . esc_url( $url ) . '">' . esc_html( MNS_Admin_Ui::code( $code ) ) . '</a></div>';
	}

	public function column_default( $item, $col ) {
		$paid = 'paid' === (string) ( $item['status'] ?? '' );
		switch ( $col ) {
			case 'patient':
				$name  = (string) ( $item['patient_name'] ?? '' );
				$phone = (string) ( $item['contact_phone'] ?? '' );
				return esc_html( $name ?: '—' ) . ( $phone ? '<div class="mns-muted" dir="ltr">' . esc_html( MNS_Admin_Ui::phone( $phone ) ) . '</div>' : '' );
			case 'nurse':
				return esc_html( MNS_Admin_Ui::nurse_display_name( (int) ( $item['nurse_user_id'] ?? 0 ) ) );
			case 'amount':
				return '<strong>' . esc_html( MNS_Admin_Ui::money( $item['amount'] ?? 0 ) ) . '</strong><div class="mns-muted">سهم پرستار: ' . esc_html( MNS_Admin_Ui::money( $item['nurse_share'] ?? 0 ) ) . '</div>';
			case 'status':
				if ( ! $paid ) {
					$issued = strtotime( (string) ( $item['issued_at'] ?? '' ) . ' UTC' );
					$days   = $issued ? max( 0, (int) floor( ( MNS_Time::now() - $issued ) / DAY_IN_SECONDS ) ) : 0;
					return MNS_Admin_Ui::flag_chip( 'منتظر پرداخت · ' . ( $days > 0 ? MNS_Admin_Ui::fa_n( $days ) . ' روز' : 'امروز' ), 'warn' );
				}
				$out = MNS_Admin_Ui::flag_chip( 'پرداخت‌شده', 'ok' );
				$pay = isset( $item['payment'] ) && is_array( $item['payment'] ) ? $item['payment'] : null;
				if ( ! $pay && class_exists( 'MNS_Payments', true ) ) {
					$pay = MNS_Payments::latest_payment_for_invoice( (int) ( $item['id'] ?? 0 ) );
				}
				$line = array();
				if ( ! empty( $item['paid_at'] ) ) {
					$line[] = MNS_Admin_Ui::jdate( (string) $item['paid_at'], true );
				}
				if ( is_array( $pay ) ) {
					$line[] = MNS_Admin_Ui::pay_method_label( (string) ( $pay['method'] ?? '' ) );
				}
				if ( $line ) {
					$out .= '<div class="mns-muted">' . esc_html( implode( ' · ', $line ) ) . '</div>';
				}
				$track = is_array( $pay ) ? (string) ( $pay['tracking'] ?? ( $pay['ref_id'] ?? '' ) ) : '';
				if ( '' !== $track ) {
					$out .= '<div class="mns-muted">پیگیری: <code dir="ltr">' . esc_html( $track ) . '</code></div>';
				}
				return $out;
			case 'issued':
				return esc_html( MNS_Admin_Ui::jdate( (string) ( $item['issued_at'] ?? '' ), true ) );
			case 'next':
				$out = '';
				if ( ! $paid ) {
					$out = '<a class="button button-small" href="#mns-pay-' . (int) $item['id'] . '">ثبت پرداخت دستی</a>';
				} else {
					$out = '<a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => (int) ( $item['order_id'] ?? 0 ) ) ) ) . '">جزئیات سفارش</a>';
				}
				if ( class_exists( 'MNS_Admin_Trash', true ) && class_exists( 'MNS_Trash', true ) && MNS_Trash::ready() ) {
					ob_start();
					MNS_Admin_Trash::render_trash_button(
						'invoice',
						(int) ( $item['id'] ?? 0 ),
						MNS_Admin_Menu::SLUG_FINANCE,
						array( 'tab' => 'invoices' ),
						'این فاکتور به زباله‌دان منتقل شود؟'
					);
					$out .= ' ' . (string) ob_get_clean();
				}
				return $out;
			default:
				return '';
		}
	}

	public function no_items(): void {
		MNS_Admin_Ui::empty_state( 'فاکتوری با این فیلترها نیست.', 'dashicons-media-spreadsheet' );
	}
}
