<?php
/**
 * Admin doctors list (WP_List_Table) — same layout as the nurse list: status views, search, bulk approve.
 * Pending applications live here too (view=pending); the old «درخواست‌های پزشک» page is gone.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class MHC_Doctors_Table extends WP_List_Table {

	private const CLUB = 'bp';

	public const VIEWS = array(
		''          => 'همه',
		'pending'   => 'در انتظار بررسی',
		'approved'  => 'تأییدشده',
		'available' => 'در دسترس',
		'suspended' => 'تعلیق',
		'rejected'  => 'ردشده',
	);

	/** @var array<string,mixed> */
	private $filters;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'mhc_doctor',
				'plural'   => 'mhc_doctors',
				'ajax'     => false,
			)
		);
		$this->filters = self::filters_from_request();
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function filters_from_request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$view = isset( $_REQUEST['view'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['view'] ) ) : '';
		if ( ! isset( self::VIEWS[ $view ] ) ) {
			$view = '';
		}
		$order = isset( $_REQUEST['order'] ) && 'asc' === strtolower( (string) $_REQUEST['order'] ) ? 'ASC' : 'DESC';
		return array(
			'view'      => $view,
			'specialty' => isset( $_REQUEST['specialty'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['specialty'] ) ) : '',
			'province'  => isset( $_REQUEST['province'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_REQUEST['province'] ) ) ) : '',
			'city_id'   => isset( $_REQUEST['city_id'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['city_id'] ) ) : '',
			'has_docs'  => isset( $_REQUEST['has_docs'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['has_docs'] ) ) : '',
			'off_only'  => ! empty( $_REQUEST['off_only'] ) ? 1 : 0,
			's'         => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '',
			'orderby'   => isset( $_REQUEST['orderby'] ) && 'created_at' === $_REQUEST['orderby'] ? 'created_at' : '',
			'order'     => $order,
		);
		// phpcs:enable
	}

	/**
	 * Counts per view (one query).
	 *
	 * @return array<string,int>
	 */
	public static function view_counts(): array {
		$out = array_fill_keys( array( 'all', 'pending', 'approved', 'available', 'suspended', 'rejected' ), 0 );
		if ( ! MHC_Migrations::tables_ready() ) {
			return $out;
		}
		global $wpdb;
		$t    = MHC_DB::table( 'doctors' );
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT status, available, COUNT(*) AS n FROM {$t} WHERE club = %s GROUP BY status, available", self::CLUB ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		foreach ( (array) $rows as $r ) {
			$st = (string) $r['status'];
			$n  = (int) $r['n'];
			$out['all'] += $n;
			if ( isset( $out[ $st ] ) ) {
				$out[ $st ] += $n;
			}
			if ( 'approved' === $st && ! empty( $r['available'] ) ) {
				$out['available'] += $n;
			}
		}
		return $out;
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'name'       => 'نام',
			'status'     => 'وضعیت',
			'specialty'  => 'تخصص',
			'city'       => 'استان / شهر',
			'rating'     => 'امتیاز',
			'courses'    => 'دوره‌ی فعال',
			'available'  => 'پذیرش بیمار',
			'created_at' => 'درخواست',
		);
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		return array( 'created_at' => array( 'created_at', true ) );
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_views() {
		$counts  = self::view_counts();
		$current = (string) $this->filters['view'];
		$base    = admin_url( 'admin.php?page=' . MHC_Admin_Menu::SLUG_DOCTORS );
		$views   = array();
		foreach ( self::VIEWS as $key => $lab ) {
			$count_key = '' === $key ? 'all' : $key;
			$url       = '' === $key ? $base : add_query_arg( 'view', $key, $base );
			$views[ '' === $key ? 'all' : $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$current === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $lab ),
				esc_html( MHC_Admin_Doctors::fa( (int) ( $counts[ $count_key ] ?? 0 ) ) )
			);
		}
		return $views;
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return array(
			'approve'    => 'تأیید انتخاب‌شده‌ها (فقط در انتظار)',
			'export_csv' => 'خروجی CSV انتخاب‌شده‌ها',
		);
	}

	/**
	 * Bulk approve (runs on load-*, before output).
	 */
	public function process_bulk_action_safe(): void {
		$action = $this->current_action();
		if ( 'approve' !== $action && 'export_csv' !== $action ) {
			return;
		}
		check_admin_referer( 'bulk-' . $this->_args['plural'] );
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'اجازه ندارید.', 'medyar-health-clubs' ), '', array( 'response' => 403 ) );
		}
		$ids = isset( $_REQUEST['doctor_ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_REQUEST['doctor_ids'] ) ) ) : array();
		if ( 'export_csv' === $action ) {
			$rows = array();
			foreach ( $ids as $id ) {
				$row = MHC_Doctor_Applications::get( $id );
				if ( $row ) {
					$rows[] = $row;
				}
			}
			self::stream_csv( self::hydrate( $rows ), 'mhc-doctors-selected.csv' );
		}
		$ok  = 0;
		$bad = 0;
		foreach ( $ids as $id ) {
			$row = MHC_Doctor_Applications::get( $id );
			if ( ! $row || 'pending' !== (string) $row['status'] ) {
				++$bad;
				continue;
			}
			try {
				MHC_Doctor_Applications::approve( $id, get_current_user_id() );
				++$ok;
			} catch ( \Throwable $e ) {
				++$bad;
			}
		}
		set_transient( 'mhc_doctor_bulk_' . get_current_user_id(), array( 'ok' => $ok, 'bad' => $bad ), 60 );
		$args = array(
			'page'    => MHC_Admin_Menu::SLUG_DOCTORS,
			'mhc_msg' => 'bulk_approve',
		);
		if ( '' !== $this->filters['view'] ) {
			$args['view'] = $this->filters['view'];
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function prepare_items(): void {
		$per  = $this->get_items_per_page( 'mhc_doctors_per_page', 20 );
		$pack = self::query( $this->filters, $this->get_pagenum(), $per );
		$this->items = self::hydrate( $pack['rows'] );
		$this->set_pagination_args(
			array(
				'total_items' => $pack['total'],
				'per_page'    => $per,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );
	}

	/**
	 * Filtered doctors (list + CSV).
	 *
	 * @param array<string,mixed> $f Filters (filters_from_request()).
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $f, int $page, int $per ): array {
		if ( ! MHC_Migrations::tables_ready() ) {
			return array( 'rows' => array(), 'total' => 0 );
		}
		global $wpdb;
		$t      = MHC_DB::table( 'doctors' );
		$where  = array( 'club = %s' );
		$params = array( self::CLUB );
		if ( 'available' === $f['view'] ) {
			$where[] = "status = 'approved' AND available = 1";
		} elseif ( '' !== $f['view'] ) {
			$where[]  = 'status = %s';
			$params[] = $f['view'];
		}
		if ( '' !== $f['specialty'] ) {
			$where[]  = 'specialty = %s';
			$params[] = $f['specialty'];
		}
		if ( '' !== $f['province'] ) {
			$where[]  = 'UPPER(province) = %s';
			$params[] = $f['province'];
			if ( '' !== $f['city_id'] && MHC_Doctor_Fields::city_in_province( $f['province'], $f['city_id'] ) ) {
				$where[]  = 'city_id = %s';
				$params[] = $f['city_id'];
			}
		}
		if ( ! empty( $f['off_only'] ) ) {
			$where[] = "status = 'approved' AND available = 0";
		}
		if ( '' !== $f['s'] ) {
			$like   = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			$uids   = self::user_ids_by_phone( $f['s'] );
			$or     = "first_name LIKE %s OR last_name LIKE %s OR CONCAT(first_name, ' ', last_name) LIKE %s OR national_id LIKE %s OR mc_number LIKE %s OR invite_code LIKE %s";
			$params = array_merge( $params, array_fill( 0, 6, $like ) );
			if ( $uids ) {
				$or .= ' OR user_id IN (' . implode( ',', array_map( 'intval', $uids ) ) . ')';
			}
			$where[] = '(' . $or . ')';
		}
		$sql_where = implode( ' AND ', $where );
		// Pending first in «همه» (oldest request first), like the nurse list; otherwise newest first.
		if ( 'created_at' === $f['orderby'] ) {
			$order_sql = 'created_at ' . $f['order'] . ', id ' . $f['order'];
		} elseif ( '' === $f['view'] || 'pending' === $f['view'] ) {
			$order_sql = "(status = 'pending') DESC, CASE WHEN status = 'pending' THEN created_at END ASC, updated_at DESC, id DESC";
		} else {
			$order_sql = 'updated_at DESC, id DESC';
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE {$sql_where} ORDER BY {$order_sql}", $params ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$rows = is_array( $rows ) ? $rows : array();
		// «مدارک»: complete = every required file attached (files are JSON, so filtered here).
		if ( 'missing' === $f['has_docs'] || 'complete' === $f['has_docs'] ) {
			$want = 'complete' === $f['has_docs'];
			$rows = array_values(
				array_filter(
					$rows,
					static function ( $r ) use ( $want ) {
						return self::docs_complete( $r ) === $want;
					}
				)
			);
		}
		$total = count( $rows );
		return array(
			'rows'  => array_slice( $rows, ( max( 1, $page ) - 1 ) * $per, $per ),
			'total' => $total,
		);
	}

	/**
	 * @param array<string,mixed> $row Doctor row.
	 */
	public static function docs_complete( array $row ): bool {
		$files = MHC_Doctor_Applications::files_of( $row );
		foreach ( MHC_Doctor_Fields::files() as $kind => $def ) {
			if ( ! empty( $def['required'] ) && empty( $files[ $kind ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * CSV of the filtered list (button next to the filters).
	 *
	 * @param array<string,mixed> $f Filters.
	 */
	public static function stream_filtered_csv( array $f ): void {
		$pack = self::query( $f, 1, 5000 );
		self::stream_csv( self::hydrate( $pack['rows'] ), 'mhc-doctors-filtered.csv' );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Hydrated rows.
	 */
	private static function stream_csv( array $rows, string $filename ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'شناسه', 'نام', 'موبایل', 'وضعیت', 'تخصص', 'استان', 'شهر', 'کد ملی', 'نظام پزشکی', 'کد دعوت', 'پذیرش بیمار', 'دوره‌ی فعال', 'امتیاز', 'درخواست' ) );
		foreach ( $rows as $r ) {
			$place = MHC_Doctor_Fields::place_labels( (string) $r['province'], (string) $r['city_id'] );
			$avg   = in_array( (string) $r['status'], array( 'approved', 'suspended' ), true ) ? MHC_Ratings::doctor_avg( (int) $r['id'] ) : 0;
			fputcsv(
				$out,
				array(
					(int) $r['id'],
					trim( (string) $r['first_name'] . ' ' . (string) $r['last_name'] ),
					(string) ( $r['phone'] ?? '' ),
					MHC_Admin_Doctors::status_label( (string) $r['status'] ),
					(string) $r['specialty'],
					(string) $place[0],
					(string) $place[1],
					(string) $r['national_id'],
					(string) $r['mc_number'],
					(string) $r['invite_code'],
					'approved' === (string) $r['status'] ? ( ! empty( $r['available'] ) ? 'روشن' : 'خاموش' ) : '',
					(int) ( $r['active_courses'] ?? 0 ),
					$avg > 0 ? number_format( $avg, 1 ) : '',
					'' !== (string) $r['created_at'] ? MHC_Admin_UI::jdate( (string) $r['created_at'] ) : '',
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * @return array<int,int>
	 */
	private static function user_ids_by_phone( string $s ): array {
		$s      = strtr( $s, array_combine( array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ) ) );
		$digits = preg_replace( '/\D+/', '', $s );
		if ( ! is_string( $digits ) || strlen( $digits ) < 4 ) {
			return array();
		}
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $digits ) . '%';
		$ids  = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ('drplus_mobile','mobile','billing_phone') AND meta_value LIKE %s LIMIT 200",
				$like
			)
		);
		$logins = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login LIKE %s LIMIT 200", $like ) );
		return array_values( array_unique( array_map( 'intval', array_merge( (array) $ids, (array) $logins ) ) ) );
	}

	/**
	 * Active-course counts for the page in one query.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array<int,array<string,mixed>>
	 */
	private static function hydrate( array $rows ): array {
		if ( ! $rows ) {
			return array();
		}
		$ids = array_map( static fn( $r ) => (int) $r['id'], $rows );
		$act = array();
		if ( $ids ) {
			global $wpdb;
			$ct   = MHC_DB::table( 'courses' );
			$list = implode( ',', array_map( 'intval', $ids ) );
			$res  = $wpdb->get_results( "SELECT doctor_id, COUNT(*) AS n FROM {$ct} WHERE doctor_id IN ({$list}) AND club = 'bp' AND status NOT IN ('closed','expired','pending_payment') GROUP BY doctor_id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $res as $r ) {
				$act[ (int) $r['doctor_id'] ] = (int) $r['n'];
			}
		}
		foreach ( $rows as $i => $r ) {
			$rows[ $i ]['active_courses'] = $act[ (int) $r['id'] ] ?? 0;
			$rows[ $i ]['phone']          = MHC_Sms::user_phone( (int) $r['user_id'] );
		}
		return $rows;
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
		if ( '' !== $f['view'] ) {
			printf( '<input type="hidden" name="view" value="%s" />', esc_attr( (string) $f['view'] ) );
		}

		$specs = array( '' => 'همه تخصص‌ها' );
		foreach ( MHC_Settings::specialties() as $spec ) {
			$specs[ $spec ] = $spec;
		}
		self::select( 'specialty', $specs, (string) $f['specialty'], 'mhc-filter-spec' );
		echo ' ';

		$provs  = array( '' => 'همه استان‌ها' );
		$cities = array();
		if ( class_exists( 'MNS_Locations', true ) ) {
			foreach ( MNS_Locations::all_provinces() as $p ) {
				if ( ! is_array( $p ) ) {
					continue;
				}
				$code           = strtoupper( (string) ( $p['code'] ?? '' ) );
				$provs[ $code ] = (string) ( $p['name'] ?? $code );
				if ( $code === $f['province'] && isset( $p['cities'] ) && is_array( $p['cities'] ) ) {
					foreach ( $p['cities'] as $c ) {
						if ( is_array( $c ) && isset( $c['id'] ) ) {
							$cities[ (string) $c['id'] ] = (string) ( $c['name'] ?? $c['id'] );
						}
					}
				}
			}
		}
		self::select( 'province', $provs, (string) $f['province'], 'mhc-filter-prov' );
		if ( $cities ) {
			echo ' ';
			self::select( 'city_id', array( '' => 'همه شهرها' ) + $cities, (string) $f['city_id'], 'mhc-filter-city' );
		}
		echo ' ';

		self::select(
			'has_docs',
			array(
				''         => 'همه مدارک',
				'complete' => 'مدارک کامل',
				'missing'  => 'مدارک ناقص',
			),
			(string) $f['has_docs'],
			'mhc-filter-docs'
		);
		echo ' ';
		printf(
			'<label><input type="checkbox" name="off_only" value="1" %s /> فقط پذیرش خاموش</label> ',
			checked( (int) $f['off_only'], 1, false )
		);
		submit_button( 'فیلتر', '', 'filter_action', false );

		$export_args = array_filter(
			array(
				'page'      => MHC_Admin_Menu::SLUG_DOCTORS,
				'mhc_dl'    => 'doctors',
				'view'      => $f['view'],
				'specialty' => $f['specialty'],
				'province'  => $f['province'],
				'city_id'   => $f['city_id'],
				'has_docs'  => $f['has_docs'],
				'off_only'  => $f['off_only'],
				's'         => $f['s'],
			),
			static function ( $v ) {
				return '' !== $v && null !== $v && 0 !== $v;
			}
		);
		$export = wp_nonce_url( add_query_arg( $export_args, admin_url( 'admin.php' ) ), 'mhc_export_doctors' );
		echo ' <a class="button" href="' . esc_url( $export ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span> خروجی CSV</a>';
		echo '</div>';
	}

	/**
	 * @param array<string,string> $options Value => label.
	 */
	private static function select( string $name, array $options, string $selected, string $id ): void {
		printf( '<select name="%1$s" id="%2$s" class="mns-autosubmit">', esc_attr( $name ), esc_attr( $id ) );
		foreach ( $options as $val => $lab ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $val ), selected( $selected, (string) $val, false ), esc_html( $lab ) );
		}
		echo '</select>';
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="doctor_ids[]" value="%d" />', (int) $item['id'] );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_name( $item ) {
		$id     = (int) $item['id'];
		$name   = trim( (string) $item['first_name'] . ' ' . (string) $item['last_name'] );
		$name   = '' !== $name ? $name : 'پزشک #' . $id;
		$url    = MHC_Admin_Doctors::detail_url( $id );
		$status = (string) $item['status'];
		$phone  = (string) ( $item['phone'] ?? '' );
		$sub    = '' !== $phone ? '<span class="mns-nurse-cell__phone" dir="ltr">' . esc_html( MHC_Admin_Doctors::phone( $phone ) ) . '</span>' : '';
		$chips  = '';
		if ( 'pending' === $status ) {
			$chips .= MHC_Admin_Doctors::chip( 'نیاز به بررسی', 'warn' );
			$created = (string) ( $item['created_at'] ?? '' );
			if ( '' !== $created && ( time() - (int) strtotime( $created . ' UTC' ) ) > DAY_IN_SECONDS ) {
				$chips .= MHC_Admin_Doctors::chip( 'در انتظار > ۲۴س', 'danger' );
			}
		}
		if ( MHC_Doctor_Photo::has_pending( (int) $item['user_id'] ) ) {
			$chips .= MHC_Admin_Doctors::chip( 'عکس در انتظار تأیید', 'warn' );
		}
		if ( '' !== $chips ) {
			$chips = '<span class="mns-nurse-cell__chips">' . $chips . '</span>';
		}
		$out = '<span class="mns-nurse-cell">'
			. MHC_Doctor_Photo::img( (int) $item['user_id'], 32, 'mns-nurse-avatar' )
			. '<span class="mns-nurse-cell__body">'
			. '<a class="row-title" href="' . esc_url( $url ) . '"><strong>' . esc_html( $name ) . '</strong></a>'
			. $sub
			. $chips
			. '</span></span>';
		$actions = array( 'view' => '<a href="' . esc_url( $url ) . '">' . ( 'pending' === $status ? 'بررسی درخواست' : 'پروفایل' ) . '</a>' );
		return $out . $this->row_actions( $actions );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @param string              $col  Column.
	 */
	public function column_default( $item, $col ) {
		$status = (string) $item['status'];
		$live   = in_array( $status, array( 'approved', 'suspended' ), true );
		$dash   = '<span class="mns-muted">—</span>';
		switch ( $col ) {
			case 'status':
				return MHC_Admin_Doctors::status_badge( $status );
			case 'specialty':
				return '' !== (string) $item['specialty'] ? esc_html( (string) $item['specialty'] ) : $dash;
			case 'city':
				$place = MHC_Doctor_Fields::place_labels( (string) $item['province'], (string) $item['city_id'] );
				$txt   = trim( implode( ' / ', array_filter( array( (string) $place[0], (string) $place[1] ) ) ) );
				return '' !== $txt ? esc_html( $txt ) : $dash;
			case 'rating':
				if ( ! $live ) {
					return $dash;
				}
				$avg = MHC_Ratings::doctor_avg( (int) $item['id'] );
				return $avg > 0 ? esc_html( MHC_Admin_Doctors::fa( number_format( $avg, 1 ) ) ) : $dash;
			case 'courses':
				return $live ? esc_html( MHC_Admin_Doctors::fa( (int) $item['active_courses'] ) ) : $dash;
			case 'available':
				if ( 'approved' !== $status ) {
					return $dash;
				}
				return ! empty( $item['available'] ) ? MHC_Admin_Doctors::chip( 'روشن', 'ok' ) : MHC_Admin_Doctors::chip( 'خاموش', 'warn' );
			case 'created_at':
				$c = (string) ( $item['created_at'] ?? '' );
				return '' !== $c ? esc_html( MHC_Admin_UI::jdate( $c ) ) : $dash;
		}
		return '';
	}

	public function no_items() {
		echo 'پزشکی با این شرایط پیدا نشد.';
	}

	/**
	 * Persian digits in pagination, like the nurse list.
	 *
	 * @param string $which top|bottom.
	 */
	protected function pagination( $which ): void {
		ob_start();
		parent::pagination( $which );
		$html = (string) ob_get_clean();
		if ( '' !== $html && class_exists( 'MNS_List_Table_Base', true ) ) {
			$html = MNS_List_Table_Base::fa_digits_in_html( $html );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
