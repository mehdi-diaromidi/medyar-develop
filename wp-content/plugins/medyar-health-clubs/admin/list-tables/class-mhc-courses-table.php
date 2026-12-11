<?php
/**
 * Admin courses list (WP_List_Table).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class MHC_Courses_Table extends WP_List_Table {

	private const CLUB = 'bp';

	/** @var array<string,mixed> */
	private $filters;

	/** @var array<string,int> */
	private $counts = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'course',
				'plural'   => 'courses',
				'ajax'     => false,
			)
		);
		$this->filters = self::filters_from_request();
		$this->counts  = self::view_counts();
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function filters_from_request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$mhc_st = isset( $_GET['mhc_st'] ) ? sanitize_key( wp_unslash( (string) $_GET['mhc_st'] ) ) : '';
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : '';
		$view   = '';
		if ( 'active' === $mhc_st ) {
			$mhc_st = 'running'; // old links («دوره‌های فعال»).
		}
		if ( '' !== $status && isset( MHC_Labels::course_statuses()[ $status ] ) ) {
			$view = $status; // a single status (from the status filter) wins over the stage tab.
		} elseif ( '' !== $mhc_st ) {
			$view = $mhc_st;
		} else {
			$view = 'all';
		}
		if ( ! self::is_valid_view( $view ) ) {
			$view = 'all';
		}

		return array(
			'view'             => $view,
			'mhc_st'           => $mhc_st,
			'status'           => $status,
			's'                => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '',
			'doctor_id'        => isset( $_GET['doctor_id'] ) ? absint( $_GET['doctor_id'] ) : 0,
			'date_from'        => self::date_arg( 'date_from' ),
			'date_to'          => self::date_arg( 'date_to' ),
			'mhc_paid_from'    => self::date_arg( 'mhc_paid_from' ),
			'mhc_paid_to'      => self::date_arg( 'mhc_paid_to' ),
			'date_from_j'      => self::jalali_display_arg( 'date_from' ),
			'date_to_j'        => self::jalali_display_arg( 'date_to' ),
			'mhc_paid_from_j'  => self::jalali_display_arg( 'mhc_paid_from' ),
			'mhc_paid_to_j'    => self::jalali_display_arg( 'mhc_paid_to' ),
		);
		// phpcs:enable
	}

	private static function date_arg( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET[ $key ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw = sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			return $raw;
		}
		return self::jalali_to_ymd( $raw );
	}

	/** Keep raw jalali display value from request. */
	private static function jalali_display_arg( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET[ $key ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) );
	}

	public static function jalali_to_ymd( string $j ): string {
		$j = trim( $j );
		if ( '' === $j ) {
			return '';
		}
		if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_latin_digits' ) ) ) {
			$j = MNS_Format::to_latin_digits( $j );
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $j ) ) {
			return $j;
		}
		$p = preg_split( '#[/\-.]#', $j );
		if ( 3 !== count( (array) $p ) || ! class_exists( 'MNS_Format' ) || ! is_callable( array( 'MNS_Format', 'j2g' ) ) ) {
			return '';
		}
		list( $y, $m, $d ) = array_map( 'intval', $p );
		$g = MNS_Format::j2g( $y, $m, $d );
		if ( ! is_array( $g ) || empty( $g[0] ) ) {
			return '';
		}
		return sprintf( '%04d-%02d-%02d', $g[0], $g[1], $g[2] );
	}

	private static function is_valid_view( string $view ): bool {
		if ( in_array( $view, array( 'all', 'review' ), true ) || isset( MHC_Labels::course_phases()[ $view ] ) ) {
			return true;
		}
		return isset( MHC_Labels::course_statuses()[ $view ] );
	}

	/**
	 * @return array<string,int>
	 */
	public static function view_counts(): array {
		if ( ! MHC_Migrations::tables_ready() ) {
			return array( 'all' => 0, 'active' => 0, 'review' => 0 );
		}
		global $wpdb;
		$t    = MHC_DB::table( 'courses' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, COUNT(*) AS n FROM {$t} WHERE club = %s GROUP BY status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::CLUB
			),
			ARRAY_A
		);
		$by_status = array();
		$all       = 0;
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$s = (string) ( $row['status'] ?? '' );
			$n = (int) ( $row['n'] ?? 0 );
			$by_status[ $s ] = $n;
			$all            += $n;
		}
		$closed   = (int) ( $by_status['closed'] ?? 0 );
		$expired  = (int) ( $by_status['expired'] ?? 0 );
		$pending  = (int) ( $by_status['pending_payment'] ?? 0 );
		$active   = max( 0, $all - $closed - $expired - $pending );
		$review   = (int) ( $by_status['review'] ?? 0 ) + (int) ( $by_status['review_after'] ?? 0 );
		$out      = array(
			'all'    => $all,
			'active' => $active,
			'review' => $review,
		);
		foreach ( MHC_Labels::course_phases() as $pk => $phase ) {
			$out[ $pk ] = 0;
			foreach ( $phase['statuses'] as $st ) {
				$out[ $pk ] += (int) ( $by_status[ $st ] ?? 0 );
			}
		}
		foreach ( MHC_Labels::course_statuses() as $key => $_label ) {
			$out[ $key ] = (int) ( $by_status[ $key ] ?? 0 );
		}
		return $out;
	}

	/**
	 * @return array<string,int>
	 */
	public function counts(): array {
		return $this->counts;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function filters(): array {
		return $this->filters;
	}

	public function get_columns(): array {
		return array(
			'patient'     => 'بیمار',
			'number'      => 'دوره',
			'doctor'      => 'پزشک',
			'status'      => 'وضعیت',
			'progress'    => 'نوبت‌های پایش',
			'paid_amount' => 'پرداخت',
			'created_at'  => 'ثبت',
			'pdf'         => 'PDF',
		);
	}

	protected function get_primary_column_name(): string {
		return 'patient';
	}

	protected function get_views(): array {
		$current = (string) $this->filters['view'];
		$phase   = isset( MHC_Labels::course_phases()[ $current ] ) ? $current : MHC_Labels::phase_of( $current );
		$base    = admin_url( 'admin.php?page=' . MHC_Admin_Courses::SLUG );
		$link    = function ( string $url, bool $on, string $label, int $n ): string {
			return sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$on ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( self::fa_count( $n ) )
			);
		};
		$views        = array();
		$views['all'] = $link( $base, 'all' === $current, 'همه', (int) ( $this->counts['all'] ?? 0 ) );
		foreach ( MHC_Labels::course_phases() as $pk => $p ) {
			$views[ $pk ] = $link( add_query_arg( 'mhc_st', $pk, $base ), $phase === $pk, $p['label'], (int) ( $this->counts[ $pk ] ?? 0 ) );
		}
		if ( (int) ( $this->counts['expired'] ?? 0 ) > 0 || 'expired' === $current ) {
			$views['expired'] = $link( add_query_arg( 'status', 'expired', $base ), 'expired' === $current, 'منقضی‌شده (پرداخت نشد)', (int) ( $this->counts['expired'] ?? 0 ) );
		}
		return $views;
	}

	/** Second row under the stage tabs: the statuses inside the chosen stage. */
	public function phase_steps(): void {
		$current = (string) $this->filters['view'];
		$phase   = isset( MHC_Labels::course_phases()[ $current ] ) ? $current : MHC_Labels::phase_of( $current );
		if ( '' === $phase ) {
			return;
		}
		$p    = MHC_Labels::course_phases()[ $phase ];
		$base = admin_url( 'admin.php?page=' . MHC_Admin_Courses::SLUG );
		if ( count( $p['statuses'] ) < 2 ) {
			return;
		}
		echo '<ul class="subsubsub mhc-steps-row">';
		$items   = array();
		$items[] = sprintf( '<li><a href="%1$s"%2$s>همه‌ی %3$s</a></li>', esc_url( add_query_arg( 'mhc_st', $phase, $base ) ), $current === $phase ? ' class="current"' : '', esc_html( $p['label'] ) );
		foreach ( $p['statuses'] as $st ) {
			$items[] = sprintf(
				'<li><a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a></li>',
				esc_url( add_query_arg( array( 'mhc_st' => $phase, 'status' => $st ), $base ) ),
				$current === $st ? ' class="current"' : '',
				esc_html( MHC_Labels::course_status( $st ) ),
				esc_html( self::fa_count( (int) ( $this->counts[ $st ] ?? 0 ) ) )
			);
		}
		echo implode( ' | ', $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</ul>';
	}

	public function prepare_items(): void {
		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = array();
		$this->_column_headers = array( $columns, $hidden, $sortable );

		$per_page = $this->get_items_per_page( 'mhc_courses_per_page', 20 );
		$total    = self::count_rows( $this->filters );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$paged    = min( $this->get_pagenum(), $pages );

		$this->items = self::query_rows(
			$this->filters,
			array(
				'limit'  => $per_page,
				'offset' => ( $paged - 1 ) * $per_page,
			)
		);

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/** Whether any non-view filter is active (for reset link). */
	public function has_extra_filters(): bool {
		$f = $this->filters;
		if ( (int) ( $f['doctor_id'] ?? 0 ) > 0 ) {
			return true;
		}
		foreach ( array( 's', 'date_from', 'date_to', 'mhc_paid_from', 'mhc_paid_to' ) as $k ) {
			if ( '' !== trim( (string) ( $f[ $k ] ?? '' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** CSV export URL for current filters. */
	public function csv_url(): string {
		$export_args = array_filter(
			array_merge(
				array( 'action' => 'mhc_courses_csv' ),
				self::export_query_args( $this->filters )
			),
			static function ( $v ) {
				return '' !== $v && null !== $v && 0 !== $v && false !== $v;
			}
		);
		return wp_nonce_url( admin_url( 'admin-post.php?' . http_build_query( $export_args ) ), 'mhc_courses_csv' );
	}

	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		$f    = $this->filters;
		$base = admin_url( 'admin.php?page=' . MHC_Admin_Courses::SLUG );

		echo '<div class="alignleft actions mns-filters">';
		if ( 'all' !== $f['view'] ) {
			if ( '' !== $f['mhc_st'] ) {
				printf( '<input type="hidden" name="mhc_st" value="%s" />', esc_attr( $f['mhc_st'] ) );
			}
			if ( '' !== $f['status'] && $f['status'] === $f['view'] ) {
				printf( '<input type="hidden" name="status" value="%s" />', esc_attr( $f['view'] ) );
			}
		}
		// Searchable picker, the same component as the nurse filter on the MNS orders list (MNS admin.js).
		$doc_rows = array();
		$doc_name = '';
		foreach ( self::doctor_options() as $doc ) {
			$doc_rows[] = array(
				'id'   => (int) $doc['id'],
				'name' => (string) $doc['label'],
			);
			if ( (int) $doc['id'] === (int) $f['doctor_id'] ) {
				$doc_name = (string) $doc['label'];
			}
		}
		echo '<span class="mns-nurse-picker" data-mns-nurse-picker data-nurses="' . esc_attr( (string) wp_json_encode( $doc_rows ) ) . '">';
		echo '<input type="hidden" name="doctor_id" value="' . esc_attr( (string) (int) $f['doctor_id'] ) . '" />';
		printf( '<label class="screen-reader-text" for="mhc-filter-doctor">پزشک</label><input type="search" id="mhc-filter-doctor" data-mns-picker-input placeholder="پزشک…" value="%s" autocomplete="off" />', esc_attr( $doc_name ) );
		echo '<div class="mns-picker-list" data-mns-picker-list hidden></div></span> ';
		$dates = array(
			'date_from'     => array( 'date_from_j', 'ثبت از' ),
			'date_to'       => array( 'date_to_j', 'ثبت تا' ),
			'mhc_paid_from' => array( 'mhc_paid_from_j', 'پرداخت از' ),
			'mhc_paid_to'   => array( 'mhc_paid_to_j', 'پرداخت تا' ),
		);
		foreach ( $dates as $name => $d ) {
			printf(
				'<label class="screen-reader-text" for="mhc-f-%1$s">%2$s</label><input type="text" class="mns-date-input" id="mhc-f-%1$s" name="%1$s" dir="ltr" value="%3$s" placeholder="%2$s" autocomplete="off" /> ',
				esc_attr( $name ),
				esc_attr( $d[1] ),
				esc_attr( (string) ( $f[ $d[0] ] ?? '' ) )
			);
		}
		submit_button( __( 'فیلتر', 'medyar-health-clubs' ), '', 'filter_action', false );
		if ( $this->has_extra_filters() ) {
			$view_args = array();
			if ( 'all' !== (string) $f['view'] ) {
				if ( '' !== $f['mhc_st'] ) {
					$view_args['mhc_st'] = $f['mhc_st'];
				}
				if ( '' !== $f['status'] && $f['status'] === $f['view'] ) {
					$view_args['status'] = $f['view'];
				}
			}
			printf(
				' <a class="button" href="%s">%s</a>',
				esc_url( add_query_arg( $view_args, $base ) ),
				esc_html__( 'حذف همه فیلترها', 'medyar-health-clubs' )
			);
		}
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 * @return array<string,string|int>
	 */
	public static function export_query_args( array $filters ): array {
		$args = array();
		if ( 'all' !== (string) ( $filters['view'] ?? 'all' ) ) {
			if (
				in_array( $filters['view'], array( 'active', 'review' ), true )
				|| ( ! empty( $filters['mhc_st'] ) && $filters['mhc_st'] === $filters['view'] )
			) {
				$args['mhc_st'] = $filters['view'];
			} else {
				$args['status'] = $filters['view'];
			}
		}
		foreach ( array( 's', 'date_from', 'date_to', 'mhc_paid_from', 'mhc_paid_to' ) as $k ) {
			if ( ! empty( $filters[ $k ] ) ) {
				$args[ $k ] = $filters[ $k ];
			}
		}
		if ( ! empty( $filters['doctor_id'] ) ) {
			$args['doctor_id'] = (int) $filters['doctor_id'];
		}
		return $args;
	}

	public function no_items(): void {
		esc_html_e( 'دوره‌ای با این مشخصات پیدا نشد.', 'medyar-health-clubs' );
	}

	/** @var array<int,array<string,mixed>>|null Slot stats of the rows on this page (one query). */
	private $slot_map = null;

	/**
	 * @return array<string,mixed> total, recorded, missed, last (sys/dia text).
	 */
	private function slot_stats( int $course_id ): array {
		if ( null === $this->slot_map ) {
			$this->slot_map = array();
			$ids            = array_filter( array_map( static fn( $r ) => (int) ( $r['id'] ?? 0 ), (array) $this->items ) );
			if ( $ids && MHC_Migrations::tables_ready() ) {
				global $wpdb;
				$t    = MHC_DB::table( 'slots' );
				$list = implode( ',', array_map( 'intval', $ids ) );
				$rows = $wpdb->get_results( "SELECT course_id, round, COUNT(*) AS total, SUM(status = 'recorded') AS rec, SUM(status = 'missed') AS mis FROM {$t} WHERE course_id IN ({$list}) GROUP BY course_id, round ORDER BY course_id, MIN(id)", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				foreach ( (array) $rows as $r ) {
					$cid = (int) $r['course_id'];
					if ( ! isset( $this->slot_map[ $cid ] ) ) {
						$this->slot_map[ $cid ] = array( 'total' => 0, 'recorded' => 0, 'missed' => 0, 'last' => '', 'rounds' => array() );
					}
					$this->slot_map[ $cid ]['total']     += (int) $r['total'];
					$this->slot_map[ $cid ]['recorded']  += (int) $r['rec'];
					$this->slot_map[ $cid ]['missed']    += (int) $r['mis'];
					$this->slot_map[ $cid ]['rounds'][]   = array( (string) $r['round'], (int) $r['rec'], (int) $r['total'] );
				}
				$last = $wpdb->get_results( "SELECT course_id, r_sys, r_dia, l_sys, l_dia FROM {$t} WHERE id IN (SELECT MAX(id) FROM {$t} WHERE course_id IN ({$list}) AND status = 'recorded' GROUP BY course_id)", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				foreach ( (array) $last as $r ) {
					$sys = max( (int) $r['r_sys'], (int) $r['l_sys'] );
					$dia = max( (int) $r['r_dia'], (int) $r['l_dia'] );
					if ( $sys > 0 && isset( $this->slot_map[ (int) $r['course_id'] ] ) ) {
						$this->slot_map[ (int) $r['course_id'] ]['last'] = $sys . '/' . $dia;
					}
				}
			}
		}
		return $this->slot_map[ $course_id ] ?? array( 'total' => 0, 'recorded' => 0, 'missed' => 0, 'last' => '', 'rounds' => array() );
	}

	/** Colour of each course status badge (same badge as the nurse lists). */
	public static function status_badge( string $st ): string {
		$colors = array(
			'pending_payment' => '#64748B',
			'awaiting_doctor' => '#EA580C',
			'intake'          => '#0EA5E9',
			'scheduling'      => '#0EA5E9',
			'monitoring'      => '#2271B1',
			'review'          => '#9333EA',
			'prescribed'      => '#16A34A',
			'repeat_pending'  => '#0EA5E9',
			'review_after'    => '#9333EA',
			'awaiting_result' => '#CA8A04',
			'closed'          => '#475569',
			'expired'         => '#E11D48',
		);
		return sprintf(
			'<span class="mns-badge" style="--mns-c:%1$s">%2$s</span>',
			esc_attr( $colors[ $st ] ?? '#64748B' ),
			esc_html( MHC_Admin_UI::label( 'course_status', $st ) )
		);
	}

	private static function hours_since( string $mysql ): int {
		$ts = '' !== $mysql ? strtotime( $mysql . ' UTC' ) : false;
		return $ts ? (int) floor( ( time() - $ts ) / HOUR_IN_SECONDS ) : 0;
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_patient( $item ): string {
		$id    = (int) ( $item['id'] ?? 0 );
		$url   = admin_url( 'admin.php?page=' . MHC_Admin_Courses::SLUG . '&course=' . $id );
		$phone = MHC_Sms::user_phone( (int) ( $item['patient_user_id'] ?? 0 ) );
		$st    = (string) ( $item['status'] ?? '' );
		$chips = '';
		if ( 'awaiting_doctor' === $st && self::hours_since( (string) ( $item['paid_at'] ?? $item['updated_at'] ?? '' ) ) >= 24 ) {
			$chips .= '<span class="mns-chip mns-chip--danger">منتظر پزشک &gt; ۲۴س</span>';
		}
		if ( in_array( $st, array( 'review', 'review_after' ), true ) && self::hours_since( (string) ( $item['updated_at'] ?? '' ) ) >= 24 ) {
			$chips .= '<span class="mns-chip mns-chip--warn">بررسی پزشک &gt; ۲۴س</span>';
		}
		$stats = $this->slot_stats( $id );
		if ( $stats['missed'] > 0 && in_array( $st, array( 'monitoring', 'review', 'repeat_pending', 'review_after' ), true ) ) {
			$chips .= '<span class="mns-chip mns-chip--warn">' . esc_html( self::fa_count( (int) $stats['missed'] ) ) . ' نوبت جاافتاده</span>';
		}
		$out  = '<span class="mns-nurse-cell__body">';
		$out .= '<a class="row-title" href="' . esc_url( $url ) . '"><strong>' . esc_html( self::patient_name( $item ) ) . '</strong></a>';
		if ( '' !== $phone ) {
			$out .= '<span class="mns-nurse-cell__phone" dir="ltr">' . esc_html( self::fa_digits( $phone ) ) . '</span>';
		}
		if ( '' !== $chips ) {
			$out .= '<span class="mns-nurse-cell__chips">' . $chips . '</span>';
		}
		$out .= '</span>';
		return $out . $this->row_actions( array( 'view' => '<a href="' . esc_url( $url ) . '">جزئیات</a>' ) );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_number( $item ): string {
		$url = admin_url( 'admin.php?page=' . MHC_Admin_Courses::SLUG . '&course=' . (int) ( $item['id'] ?? 0 ) );
		return '<a href="' . esc_url( $url ) . '"><strong>' . esc_html( 'دوره‌ی ' . self::fa_count( (int) ( $item['number'] ?? 0 ) ) ) . '</strong></a><br /><span class="mhc-muted">#' . esc_html( self::fa_count( (int) ( $item['id'] ?? 0 ) ) ) . '</span>';
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_doctor( $item ): string {
		$name = self::doctor_name( $item );
		if ( '' === $name ) {
			return 'awaiting_doctor' === (string) ( $item['status'] ?? '' )
				? '<a href="' . esc_url( admin_url( 'admin.php?page=' . MHC_Admin_Assign::SLUG . '&cid=' . (int) $item['id'] ) ) . '">تخصیص پزشک</a>'
				: '<span class="mhc-muted">—</span>';
		}
		$did = (int) ( $item['doctor_id'] ?? 0 );
		return $did > 0 ? '<a href="' . esc_url( MHC_Admin_Doctors::detail_url( $did ) ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_status( $item ): string {
		return self::status_badge( (string) ( $item['status'] ?? '' ) );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_progress( $item ): string {
		$s = $this->slot_stats( (int) ( $item['id'] ?? 0 ) );
		if ( $s['total'] < 1 ) {
			return '<span class="mhc-muted">—</span>';
		}
		// One line per monitoring phase: «مرحله‌ی اول: ۸ از ۸» (phase 2 and repeats have their own count).
		$out    = '';
		$repeat = 0;
		foreach ( (array) ( $s['rounds'] ?? array() ) as $rd ) {
			if ( '1' === $rd[0] ) {
				$name = 'مرحله‌ی اول';
			} elseif ( '2' === $rd[0] ) {
				$name = 'مرحله‌ی دوم';
			} else {
				++$repeat;
				$name = 'تکرار پایش' . ( $repeat > 1 ? ' ' . self::fa_count( $repeat ) : '' );
			}
			$pct  = (int) round( 100 * $rd[1] / max( 1, $rd[2] ) );
			$out .= '<span class="mhc-progress__phase" title="' . esc_attr( 'نوبت‌های ثبت‌شده از کل نوبت‌های ' . $name ) . '"><span class="mhc-progress__txt mhc-progress__line">' . esc_html( $name . ': ' . self::fa_count( $rd[1] ) . ' از ' . self::fa_count( $rd[2] ) ) . '</span>';
			$out .= '<span class="mhc-progress"><span class="mhc-progress__bar" style="width:' . esc_attr( (string) $pct ) . '%"></span></span></span>';
		}
		if ( '' !== $s['last'] ) {
			// «۱۵۷ روی ۱۰۱» reads the same in RTL; «157/101» flipped into «101/157» on the page.
			$bp   = explode( '/', (string) $s['last'] );
			$out .= '<span class="mhc-progress__last mhc-progress__line" title="بالاترین عدد (سیستول) روی پایین‌ترین عدد (دیاستول)">' . esc_html( 'آخرین فشار: ' . self::fa_digits( (string) ( $bp[0] ?? '' ) ) . ' روی ' . self::fa_digits( (string) ( $bp[1] ?? '' ) ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_paid_amount( $item ): string {
		return esc_html( self::money( (int) ( $item['paid_amount'] ?? 0 ) ) );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_created_at( $item ): string {
		return esc_html( MHC_Admin_UI::jdate( (string) ( $item['created_at'] ?? '' ), true ) );
	}

	/** @var array<int,array<string,string>>|null PDF links of the rows on this page (one query). */
	private $pdf_map = null;

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_pdf( $item ): string {
		if ( null === $this->pdf_map ) {
			$this->pdf_map = MHC_Print::pdf_links( (array) $this->items );
		}
		$links = $this->pdf_map[ (int) ( $item['id'] ?? 0 ) ] ?? array();
		if ( ! $links ) {
			return '<span aria-hidden="true">—</span>';
		}
		$out = array();
		if ( ! empty( $links['report'] ) ) {
			$out[] = '<a href="' . esc_url( $links['report'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'گزارش', 'medyar-health-clubs' ) . '</a>';
		}
		if ( ! empty( $links['rx'] ) ) {
			$out[] = '<a href="' . esc_url( $links['rx'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'نسخه', 'medyar-health-clubs' ) . '</a>';
		}
		return implode( ' | ', $out );
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 */
	public static function count_rows( array $filters ): int {
		$built = self::build_query( $filters, true );
		if ( ! $built ) {
			return 0;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $built['sql'] );
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 * @param array<string,int>   $page    limit/offset.
	 * @return array<int,array<string,mixed>>
	 */
	public static function query_rows( array $filters, array $page = array() ): array {
		$built = self::build_query( $filters, false, $page );
		if ( ! $built ) {
			return array();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $built['sql'], ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Stream CSV rows with current filters (no pagination).
	 *
	 * @param resource $out File handle.
	 * @param array<string,mixed> $filters Filters.
	 */
	public static function stream_csv( $out, array $filters ): void {
		fputcsv(
			$out,
			array(
				'شناسه',
				'بیمار',
				'موبایل',
				'پزشک',
				'وضعیت',
				'مبلغ پرداخت‌شده',
				'تاریخ ثبت',
			)
		);
		$offset = 0;
		$batch  = 500;
		while ( true ) {
			$rows = self::query_rows(
				$filters,
				array(
					'limit'  => $batch,
					'offset' => $offset,
				)
			);
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $row ) {
				$uid = (int) ( $row['patient_user_id'] ?? 0 );
				fputcsv(
					$out,
					array(
						(int) ( $row['id'] ?? 0 ),
						self::patient_name( $row ),
						MHC_Sms::user_phone( $uid ),
						self::doctor_name( $row ),
						MHC_Admin_UI::label( 'course_status', (string) ( $row['status'] ?? '' ) ),
						(int) ( $row['paid_amount'] ?? 0 ),
						MHC_Admin_UI::jdate( (string) ( $row['created_at'] ?? '' ), true ),
					)
				);
			}
			if ( count( $rows ) < $batch ) {
				break;
			}
			$offset += $batch;
		}
	}

	/**
	 * @param array<string,mixed> $filters Filters.
	 * @param bool                $count   Count-only.
	 * @param array<string,int>   $page    limit/offset.
	 * @return array{sql:string}|null
	 */
	private static function build_query( array $filters, bool $count = false, array $page = array() ): ?array {
		if ( ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$ct = MHC_DB::table( 'courses' );
		$pt = MHC_DB::table( 'patients' );
		$dt = MHC_DB::table( 'doctors' );
		$ut = $wpdb->users;
		$mt = $wpdb->usermeta;

		$join  = " FROM {$ct} c
			LEFT JOIN {$pt} pat ON pat.user_id = c.patient_user_id AND pat.club = %s AND pat.mns_patient_id = c.mns_patient_id
			LEFT JOIN {$dt} doc ON doc.id = c.doctor_id
			LEFT JOIN {$ut} u ON u.ID = c.patient_user_id";
		$where = ' WHERE c.club = %s';
		$args  = array( self::CLUB, self::CLUB );

		$view = (string) ( $filters['view'] ?? 'all' );
		if ( isset( MHC_Labels::course_phases()[ $view ] ) ) {
			$where .= ' AND c.status IN (' . MHC_Labels::phase_sql( $view ) . ')';
		} elseif ( 'review' === $view ) {
			$where .= " AND c.status IN ('review','review_after')";
		} elseif ( 'all' !== $view ) {
			$where .= ' AND c.status = %s';
			$args[] = $view;
		}

		$doctor_id = (int) ( $filters['doctor_id'] ?? 0 );
		if ( $doctor_id > 0 ) {
			$where .= ' AND c.doctor_id = %d';
			$args[] = $doctor_id;
		}

		$date_from = (string) ( $filters['date_from'] ?? '' );
		if ( '' !== $date_from ) {
			$where .= ' AND c.created_at >= %s';
			$args[] = $date_from . ' 00:00:00';
		}
		$date_to = (string) ( $filters['date_to'] ?? '' );
		if ( '' !== $date_to ) {
			$where .= ' AND c.created_at <= %s';
			$args[] = $date_to . ' 23:59:59';
		}
		$paid_from = (string) ( $filters['mhc_paid_from'] ?? '' );
		if ( '' !== $paid_from ) {
			$where .= ' AND c.paid_at >= %s';
			$args[] = $paid_from . ' 00:00:00';
		}
		$paid_to = (string) ( $filters['mhc_paid_to'] ?? '' );
		if ( '' !== $paid_to ) {
			$where .= ' AND c.paid_at <= %s';
			$args[] = $paid_to . ' 23:59:59';
		}

		$search = trim( (string) ( $filters['s'] ?? '' ) );
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where  .= " AND (
				pat.first_name LIKE %s OR pat.last_name LIKE %s
				OR CONCAT(pat.first_name, ' ', pat.last_name) LIKE %s
				OR pat.national_id LIKE %s
				OR u.display_name LIKE %s
				OR EXISTS (
					SELECT 1 FROM {$mt} m
					WHERE m.user_id = c.patient_user_id
					AND m.meta_key IN ('drplus_mobile','mobile','billing_phone')
					AND m.meta_value LIKE %s
				)
			)";
			$args = array_merge( $args, array_fill( 0, 6, $like ) );
		}

		if ( $count ) {
			$sql = 'SELECT COUNT(DISTINCT c.id)' . $join . $where; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$select = "SELECT c.*,
				pat.first_name AS pat_first,
				pat.last_name AS pat_last,
				doc.first_name AS doc_first,
				doc.last_name AS doc_last";
			$sql = $select . $join . $where . ' ORDER BY c.id DESC'; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$limit  = max( 1, (int) ( $page['limit'] ?? 20 ) );
			$offset = max( 0, (int) ( $page['offset'] ?? 0 ) );
			$sql   .= ' LIMIT %d OFFSET %d';
			$args[] = $limit;
			$args[] = $offset;
		}

		return array(
			'sql' => $wpdb->prepare( $sql, $args ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);
	}

	/**
	 * @return array<int,array{id:int,label:string}>
	 */
	private static function doctor_options(): array {
		if ( ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$t    = MHC_DB::table( 'doctors' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, first_name, last_name FROM {$t} WHERE club = %s AND status = %s ORDER BY first_name, last_name, id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::CLUB,
				'approved'
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = trim( (string) ( $row['first_name'] ?? '' ) . ' ' . (string) ( $row['last_name'] ?? '' ) );
			$out[] = array(
				'id'    => (int) $row['id'],
				'label' => $name !== '' ? $name : '#' . (int) $row['id'],
			);
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row Row.
	 */
	public static function patient_name( array $row ): string {
		$from_pat = trim( (string) ( $row['pat_first'] ?? '' ) . ' ' . (string) ( $row['pat_last'] ?? '' ) );
		if ( '' !== $from_pat ) {
			return $from_pat;
		}
		$uid = (int) ( $row['patient_user_id'] ?? 0 );
		if ( $uid < 1 ) {
			return '—';
		}
		$user = get_userdata( $uid );
		return $user ? (string) $user->display_name : ( '#' . $uid );
	}

	/**
	 * @param array<string,mixed> $row Row.
	 */
	public static function doctor_name( array $row ): string {
		$name = trim( (string) ( $row['doc_first'] ?? '' ) . ' ' . (string) ( $row['doc_last'] ?? '' ) );
		if ( '' !== $name ) {
			return $name;
		}
		$did = (int) ( $row['doctor_id'] ?? 0 );
		if ( $did < 1 ) {
			return '';
		}
		// Doctor row missing (deleted) but course still references id.
		return sprintf(
			/* translators: %d doctor id */
			__( 'پزشک حذف‌شده (#%d)', 'medyar-health-clubs' ),
			$did
		);
	}

	public static function fa_count( int $n ): string {
		$s = number_format_i18n( $n );
		return self::fa_digits( $s );
	}

	public static function fa_digits( string $s ): string {
		if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'digits' ) ) ) {
			return (string) MNS_Format::digits( $s );
		}
		return strtr(
			$s,
			array(
				'0' => '۰',
				'1' => '۱',
				'2' => '۲',
				'3' => '۳',
				'4' => '۴',
				'5' => '۵',
				'6' => '۶',
				'7' => '۷',
				'8' => '۸',
				'9' => '۹',
			)
		);
	}

	public static function money( int $amount ): string {
		return self::fa_digits( number_format_i18n( $amount ) ) . ' ' . __( 'تومان', 'medyar-health-clubs' );
	}
}