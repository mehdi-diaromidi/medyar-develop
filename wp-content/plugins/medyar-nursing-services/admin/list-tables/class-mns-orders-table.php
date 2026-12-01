<?php
/**
 * WP_List_Table for central order monitor (T-H.2 — ARP-style).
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

class MNS_Orders_Table extends MNS_List_Table_Base {

	/** @var array<string,mixed> */
	private $filters = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'mns_order',
				'plural'   => 'mns_orders',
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
			'view'        => isset( $_REQUEST['view'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['view'] ) ) : '',
			'status'      => isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['status'] ) ) : '',
			'source'      => isset( $_REQUEST['source'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['source'] ) ) : '',
			'nurse_id'    => isset( $_REQUEST['nurse_id'] ) ? absint( $_REQUEST['nurse_id'] ) : 0,
			'service_id'  => isset( $_REQUEST['service_id'] ) ? absint( $_REQUEST['service_id'] ) : 0,
			'category'    => isset( $_REQUEST['category'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['category'] ) ) : '',
			'province'    => isset( $_REQUEST['province'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_REQUEST['province'] ) ) ) : '',
			'city_id'     => isset( $_REQUEST['city_id'] ) ? absint( $_REQUEST['city_id'] ) : 0,
			'district_no' => isset( $_REQUEST['district_no'] ) ? absint( $_REQUEST['district_no'] ) : 0,
			'date_from'   => isset( $_REQUEST['date_from'] ) ? MNS_Admin_Ui::parse_service_date_filter( wp_unslash( (string) $_REQUEST['date_from'] ) ) : '',
			'date_to'     => isset( $_REQUEST['date_to'] ) ? MNS_Admin_Ui::parse_service_date_filter( wp_unslash( (string) $_REQUEST['date_to'] ) ) : '',
			'alerts_only' => ! empty( $_REQUEST['alerts_only'] ) ? 1 : 0,
			's'           => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '',
			'orderby'     => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['orderby'] ) ) : '',
			'order'       => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['order'] ) ) : '',
		);
		// phpcs:enable
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'       => '<input type="checkbox" />',
			'service'  => 'خدمات',
			'patient'  => 'بیمار',
			'code'     => 'کد',
			'when'     => 'زمان',
			'area'     => 'محل',
			'nurse'    => 'پرستار',
			'status'   => 'وضعیت',
			'finance'  => 'مالی',
			'created'  => 'ثبت',
		);
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'when'    => array( 'service_date', false ),
			'created' => array( 'created_at', true ),
			'status'  => array( 'status', false ),
		);
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_views() {
		$counts  = MNS_Admin_Stats::order_view_counts();
		$current = (string) ( $this->filters['view'] ?? '' );
		$base    = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR );
		$labels  = array(
			''              => 'همه',
			'today'         => 'امروز',
			'unassigned'    => 'بدون تخصیص',
			'assigned'      => 'تخصیص پرستار',
			'in_progress'   => 'در حال انجام',
			'needs_review'  => 'نیازمند بررسی',
			'service_ended' => 'پایان خدمت',
			'invoiced'      => 'فاکتورشده',
			'paid'          => 'پرداخت‌شده',
			'completed'     => 'تکمیل‌شده',
			'cancelled'     => 'لغوشده',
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

	/**
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return array(
			'auto_assign' => 'تخصیص خودکار انتخاب‌شده‌ها',
			'cancel'      => 'لغو با علت',
			'export_csv'  => 'خروجی CSV انتخاب‌شده‌ها',
		);
	}

	public function prepare_items(): void {
		$per = $this->get_items_per_page( 'mns_orders_per_page', 20 );
		$p   = $this->get_pagenum();
		$f   = $this->filters;

		$pack = MNS_Admin_Stats::query_orders(
			array_merge(
				$f,
				array(
					'p'   => $p,
					'per' => $per,
				)
			)
		);
		$this->items = MNS_Admin_Stats::hydrate_orders( $pack['rows'] );
		$this->set_pagination_args(
			array(
				'total_items' => $pack['total'],
				'per_page'    => $per,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'service' );
	}

	/**
	 * @param string $which top|bottom.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		$f = $this->filters;
		echo '<div class="alignleft actions mns-filters">';
		if ( ! empty( $f['view'] ) ) {
			printf( '<input type="hidden" name="view" value="%s" />', esc_attr( (string) $f['view'] ) );
		}
		echo '<label class="screen-reader-text" for="mns-date-from">از تاریخ خدمت</label>';
		printf(
			'<input type="text" class="mns-date-input" id="mns-date-from" name="date_from" dir="ltr" value="%s" placeholder="۱۴۰۵/۰۸/۰۱" autocomplete="off" /> ',
			esc_attr( MNS_Admin_Ui::jalali_ymd_input( (string) $f['date_from'] ) )
		);
		echo '<label class="screen-reader-text" for="mns-date-to">تا تاریخ خدمت</label>';
		printf(
			'<input type="text" class="mns-date-input" id="mns-date-to" name="date_to" dir="ltr" value="%s" placeholder="۱۴۰۵/۰۸/۳۰" autocomplete="off" /> ',
			esc_attr( MNS_Admin_Ui::jalali_ymd_input( (string) $f['date_to'] ) )
		);

		$nurse_rows = MNS_Admin_Ui::approved_nurse_rows();
		echo '<span class="mns-nurse-picker" data-mns-nurse-picker data-nurses="' . esc_attr( wp_json_encode( $nurse_rows ) ) . '">';
		echo '<input type="hidden" name="nurse_id" value="' . esc_attr( (string) (int) $f['nurse_id'] ) . '" />';
		$nurse_name = '';
		if ( (int) $f['nurse_id'] > 0 ) {
			foreach ( $nurse_rows as $nr ) {
				if ( (int) $nr['id'] === (int) $f['nurse_id'] ) {
					$nurse_name = (string) $nr['name'];
					break;
				}
			}
		}
		printf(
			'<input type="search" data-mns-picker-input placeholder="پرستار…" value="%s" autocomplete="off" />',
			esc_attr( $nurse_name )
		);
		echo '<div class="mns-picker-list" data-mns-picker-list hidden></div></span> ';

		$cats = array( '' => 'همه دسته‌ها' );
		if ( class_exists( 'MNS_Services', true ) ) {
			foreach ( MNS_Services::list_active() as $svc ) {
				$c = (string) ( $svc['category'] ?? '' );
				if ( $c && ! isset( $cats[ $c ] ) ) {
					$lab = (string) ( $svc['category_label'] ?? $c );
					$cats[ $c ] = $lab ? $lab : $c;
				}
			}
		}
		MNS_Admin_Ui::keyed_select( 'category', $cats, (string) $f['category'], 'mns-autosubmit' );
		echo ' ';
		MNS_Admin_Ui::keyed_select(
			'source',
			array(
				''      => 'همه منابع',
				'site'  => 'سایت',
				'phone' => 'تلفنی',
				'admin' => 'ادمین',
				'demo'  => 'نمایشی (تست)',
			),
			(string) $f['source'],
			'mns-autosubmit'
		);
		echo ' ';
		$provs = array( '' => 'همه استان‌ها' );
		if ( class_exists( 'MNS_Locations', true ) ) {
			foreach ( MNS_Locations::provinces() as $p ) {
				$provs[ (string) $p['code'] ] = (string) $p['name'];
			}
		}
		MNS_Admin_Ui::keyed_select( 'province', $provs, (string) $f['province'], 'mns-autosubmit', 'mns-filter-prov' );
		if ( 'THR' === (string) $f['province'] ) {
			$dist_opts = array( '' => 'همه مناطق' );
			for ( $d = 1; $d <= 22; ++$d ) {
				$dist_opts[ (string) $d ] = MNS_Admin_Ui::area_label( 'THR', 1, $d );
			}
			echo ' ';
			MNS_Admin_Ui::keyed_select( 'district_no', $dist_opts, (string) (int) $f['district_no'], 'mns-autosubmit', 'mns-filter-district' );
		}
		echo ' ';
		printf(
			'<label><input type="checkbox" name="alerts_only" value="1" %s /> فقط فوری/هشدار</label> ',
			checked( (int) $f['alerts_only'], 1, false )
		);
		submit_button( 'فیلتر', '', 'filter_action', false );

		$export_args = array_filter(
			array(
				'page'        => MNS_Admin_Menu::SLUG_MONITOR,
				'mns_dl'  => 'orders',
				'view'        => $f['view'],
				'status'      => $f['status'],
				'source'      => $f['source'],
				'nurse_id'    => $f['nurse_id'],
				'category'    => $f['category'],
				'province'    => $f['province'],
				'district_no' => $f['district_no'],
				'date_from'   => $f['date_from'],
				'date_to'     => $f['date_to'],
				'alerts_only' => $f['alerts_only'],
				's'           => $f['s'],
			)
		);
		$export = wp_nonce_url( add_query_arg( $export_args, admin_url( 'admin.php' ) ), 'mns_dl' );
		echo ' <a class="button" href="' . esc_url( $export ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span> خروجی CSV</a>';
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="order_ids[]" value="%d" />', (int) $item['id'] );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_service( $item ) {
		$url  = MNS_Admin_Ui::url(
			MNS_Admin_Menu::SLUG_MONITOR,
			array(
				'action' => 'view',
				'id'     => (int) $item['id'],
			)
		);
		$name  = (string) ( $item['service_name'] ?? '' );
		$title = esc_html( $name ? $name : '—' );
		$count = (int) ( $item['items_count'] ?? 1 );
		$more  = $count > 1 ? ' ' . MNS_Admin_Ui::flag_chip( '+' . MNS_Admin_Ui::fa_n( $count - 1 ) . ' مورد', 'info' ) : '';
		$pin  = '';
		if ( 'needs_review' === (string) $item['status'] ) {
			$pin .= ' <span title="نیازمند بررسی">' . MNS_Admin_Ui::flag_chip( 'اولویت', 'warn' ) . '</span>';
		}
		if ( 'submitted' === (string) $item['status'] && empty( $item['nurse_user_id'] ) ) {
			$pin .= ' <span title="بدون پرستار">' . MNS_Admin_Ui::flag_chip( 'بدون پرستار', 'warn' ) . '</span>';
		}
		if ( ! empty( $item['urgent_flag'] ) ) {
			$pin .= ' <span title="فوری">' . MNS_Admin_Ui::flag_chip( 'فوری', 'danger' ) . '</span>';
		}
		$actions = array(
			'view' => '<a href="' . esc_url( $url ) . '">مشاهده</a>',
		);
		// Assigning only makes sense while the order still waits for a nurse.
		if ( 'submitted' === (string) $item['status'] && empty( $item['nurse_user_id'] ) ) {
			$actions['assign'] = '<a href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_ASSIGN, array( 'oid' => (int) $item['id'] ) ) ) . '">تخصیص</a>';
		}
		$phone = (string) ( $item['contact_phone'] ?? '' );
		if ( $phone ) {
			$actions['call'] = '<a href="tel:' . esc_attr( $phone ) . '">تماس</a>';
		}
		return '<a class="row-title" href="' . esc_url( $url ) . '"><strong>' . $title . '</strong></a>' . $more . $pin . $this->row_actions( $actions );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @param string              $column_name Column.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'patient':
				$name  = (string) ( $item['patient_name'] ?? '' );
				$phone = (string) ( $item['contact_phone'] ?? '' );
				$out   = $name ? esc_html( $name ) : '—';
				if ( $phone ) {
					$tel = preg_replace( '/\D+/', '', $phone );
					$out .= '<br><a class="mns-phone" href="tel:' . esc_attr( is_string( $tel ) ? $tel : $phone ) . '" dir="ltr">' . esc_html( MNS_Admin_Ui::phone( $phone ) ) . '</a>';
				}
				return $out;
			case 'code':
				return '<a class="mns-code" dir="ltr" href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'action' => 'view', 'id' => (int) $item['id'] ) ) ) . '">' . esc_html( MNS_Admin_Ui::code( $item['code'] ) ) . '</a>';
			case 'when':
				// Urgent: the arrive-by time matters more than the shift it was filed under.
				$urgent = MNS_Urgent::label( (array) $item );
				return esc_html( MNS_Admin_Ui::service_day( (string) ( $item['service_date'] ?? '' ) ) . ' · ' . ( '' !== $urgent ? $urgent : MNS_Admin_Ui::slot_label( (string) ( $item['slot_id'] ?? '' ) ) ) );
			case 'area':
				return esc_html(
					MNS_Admin_Ui::area_label(
						(string) ( $item['province_code'] ?? '' ),
						(int) ( $item['city_id'] ?? 0 ),
						(int) ( $item['district_no'] ?? 0 )
					)
				);
			case 'nurse':
				$nid  = (int) ( $item['nurse_user_id'] ?? 0 );
				$name = (string) ( $item['nurse_name'] ?? '' );
				if ( $nid <= 0 ) {
					return '—';
				}
				$url = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $nid ) );
				return '<a href="' . esc_url( $url ) . '">' . esc_html( $name ? $name : MNS_Admin_Ui::user_name( $nid ) ) . '</a>';
			case 'status':
				return MNS_Admin_Ui::status_badge( (string) $item['status'] );
			case 'finance':
				$st = (string) ( $item['invoice_status'] ?? '' );
				$am = $item['invoice_amount'] ?? null;
				if ( '' === $st && null === $am ) {
					return '—';
				}
				$lab = $st ? MNS_Admin_Ui::label( 'order_status', $st === 'unpaid' ? 'invoiced' : $st ) : '';
				if ( 'unpaid' === $st ) {
					$lab = 'پرداخت‌نشده';
				}
				$out = $am !== null && '' !== $am ? esc_html( MNS_Admin_Ui::money( $am ) ) : '';
				if ( $lab ) {
					$out .= ( $out ? '<br>' : '' ) . esc_html( $lab );
				}
				return $out ? $out : '—';
			case 'created':
				$rel = MNS_Admin_Ui::rel( (string) $item['created_at'] );
				return esc_html( $rel ? $rel : MNS_Admin_Ui::jdate( (string) $item['created_at'], true ) );
			default:
				return '';
		}
	}

	public function no_items(): void {
		MNS_Admin_Ui::empty_state( 'سفارشی با این فیلترها یافت نشد. فیلتر را تغییر دهید یا سفارش تلفنی ثبت کنید.', 'dashicons-clipboard' );
		echo '<p><a class="button button-primary" href="' . esc_url( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MANUAL ) ) . '">ثبت سفارش تلفنی</a></p>';
	}

	/**
	 * Process bulk from list table (called on load-*).
	 */
	public function process_bulk_action_safe(): void {
		$action = $this->current_action();
		if ( ! $action ) {
			return;
		}
		$ids = isset( $_REQUEST['order_ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_REQUEST['order_ids'] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $ids ) ) {
			return;
		}
		check_admin_referer( 'bulk-' . $this->_args['plural'] );

		if ( 'export_csv' === $action ) {
			self::stream_selected_csv( $ids );
			return;
		}
		if ( 'auto_assign' === $action ) {
			$preview = array();
			foreach ( $ids as $oid ) {
				$sugs = MNS_Assignment::suggestions( (int) $oid );
				$top  = $sugs[0] ?? null;
				$preview[] = array(
					'order_id' => (int) $oid,
					'nurse_id' => $top ? (int) $top['user_id'] : 0,
					'nurse'    => $top ? (string) $top['name'] : '—',
				);
			}
			set_transient(
				'mns_bulk_assign_preview_' . get_current_user_id(),
				array(
					'ids'     => $ids,
					'preview' => $preview,
				),
				600
			);
			wp_safe_redirect(
				MNS_Admin_Ui::url(
					MNS_Admin_Menu::SLUG_MONITOR,
					array(
						'mns_bulk_preview' => 1,
					)
				)
			);
			exit;
		}
		if ( 'cancel' === $action ) {
			// Defer to POST form with reason; stash ids.
			set_transient( 'mns_bulk_cancel_ids_' . get_current_user_id(), $ids, 600 );
			wp_safe_redirect( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_MONITOR, array( 'mns_bulk_cancel' => 1 ) ) );
			exit;
		}
	}

	/**
	 * @param array<int,int> $ids Order ids.
	 */
	private static function stream_selected_csv( array $ids ): void {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( empty( $ids ) ) {
			return;
		}
		$in   = implode( ',', $ids );
		$ot   = MNS_DB::table( 'orders' );
		$rows = $wpdb->get_results( "SELECT * FROM {$ot} WHERE id IN ({$in}) ORDER BY FIELD(id,{$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = MNS_Admin_Stats::hydrate_orders( is_array( $rows ) ? $rows : array() );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mns-orders-selected.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'کد', 'بیمار', 'تلفن', 'خدمت', 'تاریخ خدمت', 'بازه', 'پرستار', 'وضعیت', 'مبلغ فاکتور', 'وضعیت فاکتور', 'منبع', 'ثبت' ) );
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
					MNS_Admin_Ui::service_day( (string) ( $r['service_date'] ?? '' ) ),
					MNS_Admin_Ui::slot_label( (string) ( $r['slot_id'] ?? '' ) ),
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
}
