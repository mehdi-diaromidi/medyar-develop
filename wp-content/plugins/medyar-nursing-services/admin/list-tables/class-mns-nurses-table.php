<?php
/**
 * WP_List_Table for nurses (T-I.1 — ARP-style).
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

class MNS_Nurses_Table extends MNS_List_Table_Base {

	/** @var array<string,mixed> */
	private $filters = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'mns_nurse',
				'plural'   => 'mns_nurses',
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
		$view = isset( $_REQUEST['view'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['view'] ) ) : '';
		if ( ! $view && isset( $_REQUEST['mns_status'] ) ) {
			$view = sanitize_key( wp_unslash( (string) $_REQUEST['mns_status'] ) );
		}
		return array(
			'view'             => $view,
			'status'           => isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['status'] ) ) : '',
			'gender'           => isset( $_REQUEST['gender'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['gender'] ) ) : '',
			'qualification'    => isset( $_REQUEST['qualification'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['qualification'] ) ) : '',
			'experience_min'   => isset( $_REQUEST['experience_min'] ) ? absint( $_REQUEST['experience_min'] ) : 0,
			'province'         => isset( $_REQUEST['province'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_REQUEST['province'] ) ) ) : '',
			'city_id'          => isset( $_REQUEST['city_id'] ) ? absint( $_REQUEST['city_id'] ) : 0,
			'district_no'      => isset( $_REQUEST['district_no'] ) ? absint( $_REQUEST['district_no'] ) : 0,
			'services_limited' => ! empty( $_REQUEST['services_limited'] ) ? 1 : 0,
			's'                => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '',
			'orderby'          => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['orderby'] ) ) : '',
			'order'            => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['order'] ) ) : '',
		);
		// phpcs:enable
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'            => '<input type="checkbox" />',
			'name'          => 'نام',
			'status'        => 'وضعیت',
			'gender'        => 'جنسیت',
			'regions'       => 'شهر / مناطق',
			'accepting'     => 'پذیرش',
			'rating'        => 'امتیاز',
			'last_activity' => 'آخرین فعالیت',
			'applied_at'    => 'درخواست',
		);
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'rating'     => array( 'rating', true ),
			'applied_at' => array( 'applied_at', true ),
		);
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_views() {
		$counts  = class_exists( 'MNS_Admin_Stats', true ) ? MNS_Admin_Stats::nurse_view_counts() : array();
		$current = (string) ( $this->filters['view'] ?? '' );
		$base    = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES );
		$labels  = array(
			''            => 'همه',
			'pending'     => 'در انتظار بررسی',
			'approved'    => 'تأییدشده',
			'accepting'   => 'در دسترس الان',
			'no_schedule' => 'بدون برنامه',
			'no_region'   => 'بدون منطقه',
			'suspended'   => 'تعلیق',
			'rejected'    => 'ردشده',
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
			'approve'    => 'تأیید انتخاب‌شده‌ها (فقط در انتظار)',
			'suspend'    => 'تعلیق با دلیل',
			'export_csv' => 'خروجی CSV انتخاب‌شده‌ها',
		);
	}

	public function prepare_items(): void {
		$per = $this->get_items_per_page( 'mns_nurses_per_page', 20 );
		$p   = $this->get_pagenum();
		$f   = $this->filters;

		$pack = MNS_Admin_Stats::query_nurses(
			array_merge(
				$f,
				array(
					'p'   => $p,
					'per' => $per,
				)
			)
		);
		$this->items = MNS_Admin_Stats::hydrate_nurses( $pack['rows'] );
		$this->set_pagination_args(
			array(
				'total_items' => $pack['total'],
				'per_page'    => $per,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );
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

		MNS_Admin_Ui::keyed_select(
			'gender',
			array(
				''      => 'همه جنسیت‌ها',
				'male'  => 'مرد',
				'female'=> 'زن',
			),
			(string) $f['gender'],
			'mns-autosubmit'
		);
		echo ' ';

		$quals = array( '' => 'همه مدارک' );
		foreach ( MNS_Admin_Ui::qualification_options() as $qv => $ql ) {
			$quals[ $qv ] = $ql;
		}
		MNS_Admin_Ui::keyed_select( 'qualification', $quals, (string) $f['qualification'], 'mns-autosubmit' );
		echo ' ';

		$exp_opts = array(
			''  => 'حداقل سابقه',
			'1' => '۱+ سال',
			'3' => '۳+ سال',
			'5' => '۵+ سال',
			'10'=> '۱۰+ سال',
		);
		MNS_Admin_Ui::keyed_select( 'experience_min', $exp_opts, (string) (int) $f['experience_min'], 'mns-autosubmit' );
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
			'<label><input type="checkbox" name="services_limited" value="1" %s /> فقط خدمات محدودشده</label> ',
			checked( (int) $f['services_limited'], 1, false )
		);
		submit_button( 'فیلتر', '', 'filter_action', false );

		$export_args = array_filter(
			array(
				'page'             => MNS_Admin_Menu::SLUG_NURSES,
				'mns_dl'       => 'nurses',
				'view'             => $f['view'],
				'gender'           => $f['gender'],
				'qualification'    => $f['qualification'],
				'experience_min'   => $f['experience_min'],
				'province'         => $f['province'],
				'city_id'          => $f['city_id'],
				'district_no'      => $f['district_no'],
				'services_limited' => $f['services_limited'],
				's'                => $f['s'],
			),
			static function ( $v ) {
				return '' !== $v && null !== $v && 0 !== $v && '0' !== $v;
			}
		);
		$export = wp_nonce_url( add_query_arg( $export_args, admin_url( 'admin.php' ) ), 'mns_export_nurses' );
		echo ' <a class="button" href="' . esc_url( $export ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span> خروجی CSV</a>';
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="nurse_ids[]" value="%d" />', (int) ( $item['user_id'] ?? 0 ) );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 */
	public function column_name( $item ) {
		$uid  = (int) ( $item['user_id'] ?? 0 );
		$name = (string) ( $item['display_name'] ?? '' );
		if ( '' === $name ) {
			$name = 'User #' . $uid;
		}
		$display = class_exists( 'MNS_Admin_Ui', true ) ? MNS_Admin_Ui::nurse_display_name( $uid, $name ) : $name;
		$url     = MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_nurse' => $uid ) );
		$gender  = (string) ( $item['gender'] ?? '' );

		$fid = ! empty( $item['photo_approved'] ) ? (int) ( $item['profile_photo_file_id'] ?? 0 ) : 0; // the photo patients see
		$src = $fid > 0 ? MNS_Admin_Ui::file_url( $fid ) : '';
		if ( '' !== $src ) {
			$photo = '<img class="mns-nurse-avatar" src="' . esc_url( $src ) . '" alt="" width="32" height="32" loading="lazy" decoding="async" />';
		} elseif ( class_exists( 'MNS_Nurse_Avatar', true ) ) {
			$src   = MNS_Nurse_Avatar::default_url( 'female' === $gender ? 'female' : 'male' );
			$photo = '<img class="mns-nurse-avatar" src="' . esc_url( $src ) . '" alt="" width="32" height="32" loading="lazy" decoding="async" />';
		} else {
			$photo = '<span class="mns-nurse-avatar mns-nurse-avatar--empty dashicons dashicons-admin-users" aria-hidden="true"></span>';
		}

		$phone = (string) ( $item['phone'] ?? '' );
		// If title already is the phone (login-like names), do not print it again.
		$sub = '';
		if ( $phone && false === strpos( $display, MNS_Admin_Ui::phone( $phone ) ) && 0 !== strpos( $name, 'mns_' ) ) {
			$sub = '<span class="mns-nurse-cell__phone" dir="ltr">' . esc_html( MNS_Admin_Ui::phone( $phone ) ) . '</span>';
		}

		$chips = '';
		$status = (string) ( $item['status'] ?? '' );
		if ( 'pending' === $status ) {
			$chips .= MNS_Admin_Ui::flag_chip( 'نیاز به بررسی', 'warn' );
			$applied = (string) ( $item['applied_at'] ?? '' );
			if ( $applied && ( MNS_Time::now() - strtotime( $applied . ' UTC' ) ) > DAY_IN_SECONDS ) {
				$chips .= MNS_Admin_Ui::flag_chip( 'در انتظار > ۲۴س', 'danger' );
			}
		}
		if ( $uid > 0 && MNS_Nurse_Avatar::pending_file_id( $uid ) > 0 ) {
			$chips .= MNS_Admin_Ui::flag_chip( 'عکس در انتظار تأیید', 'warn' );
		}
		if ( ! empty( $item['services_limited'] ) ) {
			$chips .= MNS_Admin_Ui::flag_chip( 'خدمات محدود', 'info' );
		}
		if ( '' !== $chips ) {
			$chips = '<span class="mns-nurse-cell__chips">' . $chips . '</span>';
		}

		$out = '<span class="mns-nurse-cell">'
			. $photo
			. '<span class="mns-nurse-cell__body">'
			. '<a class="row-title" href="' . esc_url( $url ) . '"><strong>' . esc_html( $display ) . '</strong></a>'
			. $sub
			. $chips
			. '</span></span>';

		$actions = array(
			'view' => '<a href="' . esc_url( $url ) . '">پروفایل</a>',
		);
		return $out . $this->row_actions( $actions );
	}

	/**
	 * @param array<string,mixed> $item Item.
	 * @param string              $col  Column.
	 */
	public function column_default( $item, $col ) {
		$rating_warn = 4.0;
		if ( class_exists( 'MNS_Settings', true ) ) {
			$rw = MNS_Settings::get( 'nurse_rating_warn' );
			if ( null !== $rw && '' !== $rw ) {
				$rating_warn = (float) $rw;
			}
		}

		switch ( $col ) {
			case 'status':
				return MNS_Admin_Ui::status_badge( (string) ( $item['status'] ?? '' ) );
			case 'gender':
				return esc_html( MNS_Admin_Ui::gender_label( (string) ( $item['gender'] ?? '' ) ) );
			case 'regions':
				$labs = isset( $item['region_labels'] ) && is_array( $item['region_labels'] ) ? $item['region_labels'] : array();
				if ( empty( $labs ) ) {
					return '<span class="mns-muted">—</span>';
				}
				$show = array_slice( $labs, 0, 2 );
				$html = esc_html( implode( ' · ', $show ) );
				$more = count( $labs ) - 2;
				if ( $more > 0 ) {
					$html .= ' <span class="mns-muted">+' . esc_html( MNS_Admin_Ui::fa_n( $more ) ) . '</span>';
				}
				return $html;
			case 'accepting':
				$on    = ! empty( $item['accepting'] ) && 'approved' === (string) ( $item['status'] ?? '' );
				$cls   = $on ? 'mns-dot mns-dot--on' : 'mns-dot mns-dot--off';
				$title = $on ? 'پذیرش روشن' : 'پذیرش خاموش';
				return '<span class="' . esc_attr( $cls ) . '" title="' . esc_attr( $title ) . '" aria-label="' . esc_attr( $title ) . '"></span>';
			case 'rating':
				$r = $item['rating'] ?? null;
				if ( null === $r || '' === $r ) {
					return '<span class="mns-muted">—</span>';
				}
				$rf  = (float) $r;
				$txt = esc_html( MNS_Admin_Ui::fa_n( number_format( $rf, 1 ) ) );
				if ( $rf < $rating_warn ) {
					return '<span class="mns-warn-text">' . $txt . '</span>';
				}
				return $txt;
			case 'last_activity':
				$la = (string) ( $item['last_activity'] ?? '' );
				if ( '' === $la || '0000-00-00' === substr( $la, 0, 10 ) ) {
					return '<span class="mns-muted">—</span>';
				}
				return esc_html( MNS_Admin_Ui::rel( $la ) );
			case 'applied_at':
				return esc_html( MNS_Admin_Ui::jdate( (string) ( $item['applied_at'] ?? '' ), true ) );
			default:
				return isset( $item[ $col ] ) ? esc_html( (string) $item[ $col ] ) : '';
		}
	}

	public function no_items(): void {
		MNS_Admin_Ui::empty_state( 'پرستاری با این فیلترها یافت نشد.', 'dashicons-groups' );
	}

	/**
	 * Process bulk from list table (called on load-*).
	 */
	public function process_bulk_action_safe(): void {
		$action = $this->current_action();
		if ( ! $action ) {
			return;
		}
		$ids = isset( $_REQUEST['nurse_ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_REQUEST['nurse_ids'] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $ids ) ) {
			return;
		}
		check_admin_referer( 'bulk-' . $this->_args['plural'] );

		if ( 'export_csv' === $action ) {
			self::stream_selected_csv( $ids );
			return;
		}
		if ( 'approve' === $action ) {
			$ok = 0;
			$skip = 0;
			$fail = 0;
			$details = array();
			foreach ( $ids as $uid ) {
				$row = class_exists( 'MNS_Nurse_Access', true ) ? MNS_Nurse_Access::nurse_row( (int) $uid ) : null;
				if ( ! is_array( $row ) || 'pending' !== (string) ( $row['status'] ?? '' ) ) {
					$skip++;
					$details[] = (int) $uid . ':skip_not_pending';
					continue;
				}
				try {
					MNS_Nurse_Applications::approve( (int) $uid, get_current_user_id() );
					if ( class_exists( 'MNS_Audit', true ) ) {
						MNS_Audit::log( 'approve', 'nurse', (int) $uid, null, array( 'bulk' => 1 ) );
					}
					$ok++;
					$details[] = (int) $uid . ':ok';
				} catch ( \Throwable $e ) {
					$fail++;
					$details[] = (int) $uid . ':fail';
				}
			}
			set_transient(
				'mns_nurse_bulk_result_' . get_current_user_id(),
				array(
					'ok'      => $ok,
					'skip'    => $skip,
					'fail'    => $fail,
					'details' => $details,
				),
				120
			);
			wp_safe_redirect( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_msg' => 'bulk_approve' ) ) );
			exit;
		}
		if ( 'suspend' === $action ) {
			set_transient( 'mns_nurse_bulk_suspend_ids_' . get_current_user_id(), $ids, 600 );
			wp_safe_redirect( MNS_Admin_Ui::url( MNS_Admin_Menu::SLUG_NURSES, array( 'mns_bulk_suspend' => 1 ) ) );
			exit;
		}
	}

	/**
	 * @param array<int,int> $ids Nurse user ids.
	 */
	public static function stream_selected_csv( array $ids ): void {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( empty( $ids ) ) {
			return;
		}
		$in = implode( ',', $ids );
		$nt = MNS_DB::table( 'nurses' );
		$rows = $wpdb->get_results(
			"SELECT n.*, u.display_name, u.user_email, u.user_login FROM {$nt} n LEFT JOIN {$wpdb->users} u ON u.ID = n.user_id WHERE n.user_id IN ({$in}) ORDER BY FIELD(n.user_id,{$in})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		self::stream_csv_rows( MNS_Admin_Stats::hydrate_nurses( is_array( $rows ) ? $rows : array() ), 'mns-nurses-selected.csv' );
	}

	/**
	 * Full filtered export (paginated fetch).
	 *
	 * @param array<string,mixed> $filters Filters.
	 */
	public static function stream_filtered_csv( array $filters ): void {
		$filters['p']   = 1;
		$filters['per'] = 5000;
		$pack = MNS_Admin_Stats::query_nurses( $filters );
		$rows = MNS_Admin_Stats::hydrate_nurses( $pack['rows'] );
		self::stream_csv_rows( $rows, 'mns-nurses-filtered.csv' );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @param string                         $filename Filename.
	 */
	private static function stream_csv_rows( array $rows, string $filename ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv(
			$out,
			array(
				'شناسه کاربر',
				'نام',
				'موبایل',
				'ایمیل',
				'وضعیت',
				'جنسیت',
				'مدرک',
				'سابقه',
				'کد ملی',
				'نظام',
				'مناطق',
				'پذیرش',
				'امتیاز',
				'آخرین فعالیت',
				'درخواست',
			)
		);
		foreach ( $rows as $r ) {
			$labs   = isset( $r['region_labels'] ) && is_array( $r['region_labels'] ) ? $r['region_labels'] : array();
			$rating = $r['rating'] ?? null;
			fputcsv(
				$out,
				array(
					(int) ( $r['user_id'] ?? 0 ),
					MNS_Admin_Ui::nurse_display_name( (int) ( $r['user_id'] ?? 0 ), (string) ( $r['display_name'] ?? '' ) ),
					(string) ( $r['phone'] ?? '' ),
					(string) ( $r['user_email'] ?? '' ),
					(string) ( $r['status'] ?? '' ),
					(string) ( $r['gender'] ?? '' ),
					(string) ( $r['qualification'] ?? '' ),
					(string) ( $r['experience'] ?? '' ),
					(string) ( $r['national_id'] ?? '' ),
					(string) ( $r['license_no'] ?? '' ),
					implode( ' | ', $labs ),
					! empty( $r['accepting'] ) ? '1' : '0',
					null === $rating ? '' : (string) $rating,
					(string) ( $r['last_activity'] ?? '' ),
					(string) ( $r['applied_at'] ?? '' ),
				)
			);
		}
		fclose( $out );
		exit;
	}
}
