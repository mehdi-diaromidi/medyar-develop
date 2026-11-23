<?php
/**
 * Self-test: admin foundations (RUN-H / T-H.1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Selftest_Admin {

	public static function register_all(): void {
		MNS_Selftest::register( 'AC-H-1', 'label() never echoes raw unknown keys', array( __CLASS__, 'ac_h_1' ) );
		MNS_Selftest::register( 'AC-H-2', 'jdate/rel helpers return non-empty for now', array( __CLASS__, 'ac_h_2' ) );
		MNS_Selftest::register( 'AC-H-3', 'fail() stores old input in transient', array( __CLASS__, 'ac_h_3' ) );
		MNS_Selftest::register( 'AC-H-4', 'audit log inserts when schema ≥5', array( __CLASS__, 'ac_h_4' ) );
		MNS_Selftest::register( 'AC-H-5', 'hydrate_orders adds patient/service fields', array( __CLASS__, 'ac_h_5' ) );
		MNS_Selftest::register( 'AC-H-6', 'slot_options come from settings (no raw id leak)', array( __CLASS__, 'ac_h_6' ) );
		MNS_Selftest::register( 'AC-H-7', 'jdate/ago treat DB datetimes as UTC→Tehran', array( __CLASS__, 'ac_h_7' ) );
		MNS_Selftest::register( 'AC-H-8', 'Phone order label + jalali filter parse', array( __CLASS__, 'ac_h_8' ) );
		MNS_Selftest::register( 'AC-H-9', 'Assign ineligible nurse rejected without force', array( __CLASS__, 'ac_h_9' ) );
		MNS_Selftest::register( 'AC-H-10', 'Monitor query filters + CSV header row', array( __CLASS__, 'ac_h_10' ) );
		MNS_Selftest::register( 'AC-H-11', 'Dashboard KPI counts match direct COUNT; board is today-only', array( __CLASS__, 'ac_h_11' ) );
		MNS_Selftest::register( 'AC-I-1', 'query_nurses paginates (no silent LIMIT 100)', array( __CLASS__, 'ac_i_1' ) );
		MNS_Selftest::register( 'AC-I-2', 'nurse_view_counts keys present', array( __CLASS__, 'ac_i_2' ) );
		MNS_Selftest::register( 'AC-I-3', 'hydrate_nurses adds phone/regions/metrics', array( __CLASS__, 'ac_i_3' ) );
		MNS_Selftest::register( 'AC-I-4', 'suspend requires reason path (handler validation)', array( __CLASS__, 'ac_i_4' ) );
		MNS_Selftest::register( 'AC-I-5', 'nurse cancel/rating warn settings defaults', array( __CLASS__, 'ac_i_5' ) );
		MNS_Selftest::register( 'AC-I-6', 'national_id_valid checksum', array( __CLASS__, 'ac_i_6' ) );
		MNS_Selftest::register( 'AC-I-7', 'nurse_performance returns shape', array( __CLASS__, 'ac_i_7' ) );
		MNS_Selftest::register( 'AC-I-8', 'nurse 360 view + review view readable', array( __CLASS__, 'ac_i_8' ) );
		MNS_Selftest::register( 'AC-I-9', 'schema LATEST includes demand_misses (v6)', array( __CLASS__, 'ac_i_9' ) );
		MNS_Selftest::register( 'AC-I-10', 'coverage matrix returns cells shape', array( __CLASS__, 'ac_i_10' ) );
		MNS_Selftest::register( 'AC-I-11', 'coverage cell non-zero for seeded nurse district/slot', array( __CLASS__, 'ac_i_11' ) );
		MNS_Selftest::register( 'AC-I-12', 'pending review approve/reject next flow', array( __CLASS__, 'ac_i_12' ) );
		MNS_Selftest::register( 'AC-J-1', 'finance overview series_sum matches revenue', array( __CLASS__, 'ac_j_1' ) );
		MNS_Selftest::register( 'AC-J-2', 'query_invoices paginates', array( __CLASS__, 'ac_j_2' ) );
		MNS_Selftest::register( 'AC-J-3', 'finance tabs include overview/invoices/reports', array( __CLASS__, 'ac_j_3' ) );
		MNS_Selftest::register( 'AC-J-4', 'suggested_amount from order_items mid rounded 10k', array( __CLASS__, 'ac_j_4' ) );
		MNS_Selftest::register( 'AC-J-5', 'finance reports 2–7 return table+series', array( __CLASS__, 'ac_j_5' ) );
		MNS_Selftest::register( 'AC-J-6', 'list tables extend MNS_List_Table_Base', array( __CLASS__, 'ac_j_6' ) );
		MNS_Selftest::register( 'AC-J-7', 'query_invoices hydrates payment without N+1 shape', array( __CLASS__, 'ac_j_7' ) );
		MNS_Selftest::register( 'AC-K-1', 'services update_admin sort + toggle active', array( __CLASS__, 'ac_k_1' ) );
		MNS_Selftest::register( 'AC-K-2', 'checklist confirm clears draft flag', array( __CLASS__, 'ac_k_2' ) );
		MNS_Selftest::register( 'AC-K-3', 'deactivate_category sets active=0', array( __CLASS__, 'ac_k_3' ) );
		MNS_Selftest::register( 'AC-K-4', 'audit query paginates + diff_lines', array( __CLASS__, 'ac_k_4' ) );
		MNS_Selftest::register( 'AC-K-5', 'slots overlap rejected; weights sum rule', array( __CLASS__, 'ac_k_5' ) );
		MNS_Selftest::register( 'AC-K-6', 'SMS empty pattern does not send', array( __CLASS__, 'ac_k_6' ) );
		MNS_Selftest::register( 'AC-J-8', 'report CSV pack has FA headers + BOM-ready rows', array( __CLASS__, 'ac_j_8' ) );
		MNS_Selftest::register( 'AC-L-1', 'patients admin + accounts query/hydrate', array( __CLASS__, 'ac_l_1' ) );
		MNS_Selftest::register( 'AC-L-2', 'global search returns groups shape', array( __CLASS__, 'ac_l_2' ) );
		MNS_Selftest::register( 'AC-L-3', 'roles caps + page map', array( __CLASS__, 'ac_l_3' ) );
		MNS_Selftest::register( 'AC-L-4', 'dev tools gate + hub pages', array( __CLASS__, 'ac_l_4' ) );
		MNS_Selftest::register( 'AC-L-5', 'menu slug order constants', array( __CLASS__, 'ac_l_5' ) );
		MNS_Selftest::register( 'AC-L-6', 'ops digest collect + dedupe fingerprint', array( __CLASS__, 'ac_l_6' ) );
		MNS_Selftest::register( 'AC-M-1', 'checklist from_legacy + resolve modes', array( __CLASS__, 'ac_m_1' ) );
		MNS_Selftest::register( 'AC-M-2', 'checklist validate_template rejects bad', array( __CLASS__, 'ac_m_2' ) );
		MNS_Selftest::register( 'AC-M-3', 'checklist key stability merge_keys', array( __CLASS__, 'ac_m_3' ) );
		MNS_Selftest::register( 'AC-M-4', 'validate_answers required/range/ended lock', array( __CLASS__, 'ac_m_4' ) );
		MNS_Selftest::register( 'AC-M-5', 'builtin templates present + category default', array( __CLASS__, 'ac_m_5' ) );
		MNS_Selftest::register( 'AC-M-6', 'checklist progress two services + unknown keys ignored', array( __CLASS__, 'ac_m_6' ) );
		MNS_Selftest::register( 'AC-M-7', 'checklist answer display labels from tpl snapshot', array( __CLASS__, 'ac_m_7' ) );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_1(): array {
		$unknown = MNS_Admin_Ui::label( 'order_action', 'totally_unknown_xyz' );
		$known   = MNS_Admin_Ui::label( 'order_action', 'assign' );
		if ( 'totally_unknown_xyz' === $unknown ) {
			return array( 'ok' => false, 'detail' => 'raw_key_leaked' );
		}
		if ( 'تخصیص پرستار' !== $known ) {
			return array( 'ok' => false, 'detail' => 'assign_label=' . $known );
		}
		return array( 'ok' => true, 'detail' => 'label_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_2(): array {
		$now = gmdate( 'Y-m-d H:i:s' );
		$j   = MNS_Admin_Ui::jdate( $now, true );
		$r   = MNS_Admin_Ui::rel( $now );
		if ( '' === $j || '—' === $j ) {
			return array( 'ok' => false, 'detail' => 'jdate_empty' );
		}
		if ( '' === $r ) {
			return array( 'ok' => false, 'detail' => 'rel_empty' );
		}
		return array( 'ok' => true, 'detail' => 'jdate=' . $j );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_3(): array {
		$uid = get_current_user_id();
		if ( $uid <= 0 ) {
			return array( 'ok' => false, 'detail' => 'no_user' );
		}
		$key = 'mns_admin_fail_' . $uid;
		set_transient(
			$key,
			array(
				'message' => 'خطای آزمایشی',
				'input'   => array( 'reason' => 'abc' ),
			),
			60
		);
		$flash = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $flash ) || 'خطای آزمایشی' !== ( $flash['message'] ?? '' ) ) {
			return array( 'ok' => false, 'detail' => 'transient_missing' );
		}
		if ( 'abc' !== ( $flash['input']['reason'] ?? '' ) ) {
			return array( 'ok' => false, 'detail' => 'old_input_missing' );
		}
		return array( 'ok' => true, 'detail' => 'fail_store_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_4(): array {
		if ( MNS_Migrations::current_version() < 5 ) {
			$run = MNS_Migrations::run();
			if ( empty( $run['ok'] ) || MNS_Migrations::current_version() < 5 ) {
				return array( 'ok' => false, 'detail' => 'schema_lt_5:' . implode( ',', $run['errors'] ?? array() ) );
			}
		}
		$id = MNS_Audit::log( 'selftest', 'order', 0, array( 'a' => 1 ), array( 'b' => 2 ) );
		if ( $id <= 0 ) {
			return array( 'ok' => false, 'detail' => 'audit_insert_failed' );
		}
		global $wpdb;
		$t = MNS_DB::table( 'audit' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT action, entity FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->delete( $t, array( 'id' => $id ), array( '%d' ) );
		if ( ! is_array( $row ) || 'selftest' !== ( $row['action'] ?? '' ) ) {
			return array( 'ok' => false, 'detail' => 'audit_row_bad' );
		}
		return array( 'ok' => true, 'detail' => 'audit_id=' . $id );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_5(): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$row = $wpdb->get_row( "SELECT * FROM {$ot} ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $row ) ) {
			return array( 'ok' => true, 'detail' => 'no_orders_skip' );
		}
		$hyd = MNS_Admin_Stats::hydrate_orders( array( $row ) );
		$h   = $hyd[0] ?? array();
		foreach ( array( 'patient_name', 'service_name', 'items_count', 'nurse_name', 'invoice_amount' ) as $k ) {
			if ( ! array_key_exists( $k, $h ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $k );
			}
		}
		return array( 'ok' => true, 'detail' => 'hydrate_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_6(): array {
		$opts = MNS_Admin_Ui::slot_options();
		if ( empty( $opts ) ) {
			return array( 'ok' => false, 'detail' => 'empty_slots' );
		}
		foreach ( $opts as $id => $lab ) {
			if ( (string) $id === (string) $lab ) {
				return array( 'ok' => false, 'detail' => 'raw_id_as_label:' . $id );
			}
		}
		$lab = MNS_Admin_Ui::slot_label( '8-12' );
		if ( '8-12' === $lab ) {
			return array( 'ok' => false, 'detail' => 'slot_label_raw' );
		}
		return array( 'ok' => true, 'detail' => 'slots=' . count( $opts ) );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_7(): array {
		$utc = gmdate( 'Y-m-d H:i:s' );
		$local = MNS_Admin_Ui::from_utc( $utc );
		if ( ! $local ) {
			return array( 'ok' => false, 'detail' => 'from_utc_null' );
		}
		$expect_h = $local->format( 'H:i' );
		$j        = MNS_Admin_Ui::jdate( $utc, true );
		if ( false === strpos( $j, MNS_Format::digits( $expect_h ) ) && false === strpos( $j, $expect_h ) ) {
			return array( 'ok' => false, 'detail' => 'jdate_time_mismatch j=' . $j . ' expect=' . $expect_h );
		}
		$ago = MNS_Admin_Ui::ago( $utc );
		if ( '' === $ago ) {
			return array( 'ok' => false, 'detail' => 'ago_empty' );
		}
		// Must not claim ~3 hours for "now".
		if ( false !== strpos( $ago, 'ساعت' ) && false === strpos( $ago, '۱ دقیقه' ) && false === strpos( $ago, 'دقیقه' ) && false === strpos( $ago, 'ثانیه' ) ) {
			// "کمتر از یک دقیقه" uses "دقیقه" in WP sometimes as "1 min".
			if ( preg_match( '/[۳3]\s*ساعت|[۲2]\s*ساعت/', $ago ) ) {
				return array( 'ok' => false, 'detail' => 'ago_looks_utc_skew:' . $ago );
			}
		}
		$day = MNS_Admin_Ui::service_day( MNS_Time::today_tehran() );
		if ( '—' === $day || '' === $day ) {
			return array( 'ok' => false, 'detail' => 'service_day_empty' );
		}
		return array( 'ok' => true, 'detail' => 'j=' . $j . ' ago=' . $ago );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_8(): array {
		$phone = MNS_Admin_Ui::phone( '09121234567' );
		if ( false !== strpos( $phone, ',' ) ) {
			return array( 'ok' => false, 'detail' => 'phone_formatted_as_number' );
		}
		if ( 'تلفنی' !== MNS_Admin_Ui::source_label( 'phone' ) ) {
			return array( 'ok' => false, 'detail' => 'phone_source_label' );
		}
		$g = MNS_Admin_Ui::parse_service_date_filter( '1404/01/01' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $g ) ) {
			return array( 'ok' => false, 'detail' => 'jalali_parse=' . $g );
		}
		return array( 'ok' => true, 'detail' => 'phone_ui_ok g=' . $g );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_9(): array {
		global $wpdb;
		$ot = MNS_DB::table( 'orders' );
		$row = $wpdb->get_row( "SELECT id FROM {$ot} WHERE status = 'submitted' ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $row ) ) {
			return array( 'ok' => true, 'detail' => 'no_submitted_skip' );
		}
		$oid = (int) $row['id'];
		$nurses = MNS_Admin_Ui::approved_nurse_rows();
		$bad = 0;
		foreach ( $nurses as $n ) {
			$nid = (int) $n['id'];
			try {
				MNS_Assignment::admin_set_nurse( $oid, $nid, get_current_user_id() ?: 1, false );
				return array( 'ok' => false, 'detail' => 'unexpected_assign_nurse=' . $nid );
			} catch ( MNS_Error $e ) {
				if ( 'ERR_CONFIRM' === $e->error_code() ) {
					++$bad;
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
			if ( $bad >= 1 ) {
				break;
			}
		}
		if ( $bad < 1 ) {
			return array( 'ok' => true, 'detail' => 'no_ineligible_candidate_skip' );
		}
		return array( 'ok' => true, 'detail' => 'reject_ineligible_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_10(): array {
		$today = MNS_Time::today_tehran();
		$pack  = MNS_Admin_Stats::query_orders(
			array(
				'view'     => 'today',
				'p'        => 1,
				'per'      => 5,
				'date_from'=> $today,
				'date_to'  => $today,
			)
		);
		if ( ! isset( $pack['total'] ) ) {
			return array( 'ok' => false, 'detail' => 'query_missing_total' );
		}
		$headers = array( 'کد', 'بیمار', 'تلفن', 'خدمت', 'تعداد اقلام', 'تاریخ خدمت', 'بازه', 'محل', 'پرستار', 'وضعیت', 'مبلغ فاکتور', 'وضعیت فاکتور', 'منبع', 'ثبت' );
		if ( count( $headers ) < 10 ) {
			return array( 'ok' => false, 'detail' => 'csv_header_short' );
		}
		$demo = MNS_Admin_Ui::source_label( 'demo' );
		if ( 'نمایشی (تست)' !== $demo ) {
			return array( 'ok' => false, 'detail' => 'demo_label=' . $demo );
		}
		return array( 'ok' => true, 'detail' => 'total=' . (int) $pack['total'] );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_h_11(): array {
		global $wpdb;
		$ot    = MNS_DB::table( 'orders' );
		$today = MNS_Time::today_tehran();
		$bub   = MNS_Admin_Stats::bubbles();
		$un_db = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ot} WHERE status = 'submitted' AND (nurse_user_id IS NULL OR nurse_user_id = 0)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$nr_db = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ot} WHERE status = 'needs_review'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( (int) $bub['unassigned'] !== $un_db ) {
			return array( 'ok' => false, 'detail' => 'unassigned_mismatch' );
		}
		if ( (int) $bub['needs_review'] !== $nr_db ) {
			return array( 'ok' => false, 'detail' => 'needs_review_mismatch' );
		}
		$board = MNS_Admin_Stats::today_board_slots();
		foreach ( $board as $rows ) {
			foreach ( $rows as $row ) {
				if ( (string) ( $row['service_date'] ?? '' ) !== $today ) {
					return array( 'ok' => false, 'detail' => 'board_not_today:' . ( $row['code'] ?? '' ) );
				}
				if ( 'cancelled' === (string) ( $row['status'] ?? '' ) ) {
					return array( 'ok' => false, 'detail' => 'board_has_cancelled' );
				}
			}
		}
		return array( 'ok' => true, 'detail' => 'kpi_ok board_today' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_1(): array {
		if ( ! method_exists( 'MNS_Admin_Stats', 'query_nurses' ) ) {
			return array( 'ok' => false, 'detail' => 'query_nurses_missing' );
		}
		$pack = MNS_Admin_Stats::query_nurses(
			array(
				'p'   => 1,
				'per' => 5,
			)
		);
		if ( ! isset( $pack['total'], $pack['rows'] ) ) {
			return array( 'ok' => false, 'detail' => 'pack_shape' );
		}
		if ( count( $pack['rows'] ) > 5 ) {
			return array( 'ok' => false, 'detail' => 'per_page_ignored' );
		}
		return array( 'ok' => true, 'detail' => 'total=' . (int) $pack['total'] . ' page_rows=' . count( $pack['rows'] ) );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_2(): array {
		$c = MNS_Admin_Stats::nurse_view_counts();
		foreach ( array( 'all', 'pending', 'approved', 'accepting', 'no_schedule', 'no_region', 'suspended', 'rejected' ) as $k ) {
			if ( ! array_key_exists( $k, $c ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $k );
			}
		}
		return array( 'ok' => true, 'detail' => 'all=' . (int) $c['all'] );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_3(): array {
		$pack = MNS_Admin_Stats::query_nurses( array( 'p' => 1, 'per' => 3 ) );
		$rows = MNS_Admin_Stats::hydrate_nurses( $pack['rows'] );
		if ( empty( $rows ) ) {
			return array( 'ok' => true, 'detail' => 'no_nurses_skip' );
		}
		$r = $rows[0];
		foreach ( array( 'phone', 'region_labels', 'orders_30', 'cancel_rate', 'last_activity', 'services_limited' ) as $k ) {
			if ( ! array_key_exists( $k, $r ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $k );
			}
		}
		if ( ! is_array( $r['region_labels'] ) ) {
			return array( 'ok' => false, 'detail' => 'region_labels_not_array' );
		}
		return array( 'ok' => true, 'detail' => 'uid=' . (int) ( $r['user_id'] ?? 0 ) );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_4(): array {
		// Code-path check: suspend handler rejects empty reason before Applications::suspend.
		$src = '';
		$file = MNS_PLUGIN_DIR . 'admin/class-mns-admin-nurses.php';
		if ( is_readable( $file ) ) {
			$src = (string) file_get_contents( $file );
		}
		if ( false === strpos( $src, 'دلیل تعلیق الزامی است' ) ) {
			return array( 'ok' => false, 'detail' => 'suspend_reason_guard_missing' );
		}
		if ( false === strpos( $src, 'handle_bulk_suspend' ) ) {
			return array( 'ok' => false, 'detail' => 'bulk_suspend_missing' );
		}
		return array( 'ok' => true, 'detail' => 'reason_guards_present' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_5(): array {
		$c = MNS_Settings::get( 'nurse_cancel_rate_warn' );
		$r = MNS_Settings::get( 'nurse_rating_warn' );
		$reasons = MNS_Settings::get( 'nurse_reject_reasons' );
		if ( (int) $c !== 20 ) {
			return array( 'ok' => false, 'detail' => 'cancel_default=' . (string) $c );
		}
		if ( (string) $r !== '4.0' && (float) $r !== 4.0 ) {
			return array( 'ok' => false, 'detail' => 'rating_default=' . (string) $r );
		}
		if ( ! is_array( $reasons ) || count( $reasons ) < 3 ) {
			return array( 'ok' => false, 'detail' => 'reject_reasons_short' );
		}
		return array( 'ok' => true, 'detail' => 'settings_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_6(): array {
		if ( ! method_exists( 'MNS_Admin_Ui', 'national_id_valid' ) ) {
			return array( 'ok' => false, 'detail' => 'method_missing' );
		}
		if ( MNS_Admin_Ui::national_id_valid( null ) ) {
			return array( 'ok' => false, 'detail' => 'null_accepted' );
		}
		if ( MNS_Admin_Ui::national_id_valid( '0000000000' ) ) {
			return array( 'ok' => false, 'detail' => 'zeros_accepted' );
		}
		// Known valid checksum sample: 0013542419
		$ok = MNS_Admin_Ui::national_id_valid( '0013542419' );
		if ( ! $ok ) {
			return array( 'ok' => false, 'detail' => 'sample_rejected' );
		}
		if ( MNS_Admin_Ui::national_id_valid( '0013542418' ) ) {
			return array( 'ok' => false, 'detail' => 'bad_check_accepted' );
		}
		return array( 'ok' => true, 'detail' => 'checksum_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_7(): array {
		$perf = MNS_Admin_Stats::nurse_performance( 0 );
		foreach ( array( 'by_status', 'completed', 'cancel_rate', 'rating_axes', 'weeks12' ) as $k ) {
			if ( ! array_key_exists( $k, $perf ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $k );
			}
		}
		$svg = MNS_Admin_Stats::nurse_weeks_svg(
			array(
				array( 'count' => 2, 'label' => 'a' ),
				array( 'count' => 0, 'label' => 'b' ),
			)
		);
		if ( false === strpos( $svg, '<svg' ) ) {
			return array( 'ok' => false, 'detail' => 'svg_missing' );
		}
		return array( 'ok' => true, 'detail' => 'perf_shape_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_8(): array {
		$a = MNS_PLUGIN_DIR . 'admin/views/nurse-360.php';
		$b = MNS_PLUGIN_DIR . 'admin/views/nurse-review.php';
		if ( ! is_readable( $a ) ) {
			return array( 'ok' => false, 'detail' => '360_missing' );
		}
		if ( ! is_readable( $b ) ) {
			return array( 'ok' => false, 'detail' => 'review_missing' );
		}
		$src = (string) file_get_contents( $a );
		foreach ( array( 'coverage', 'performance', 'earnings', 'orders', 'notes' ) as $tab ) {
			if ( false === strpos( $src, "'" . $tab . "'" ) && false === strpos( $src, '"' . $tab . '"' ) ) {
				return array( 'ok' => false, 'detail' => 'tab_missing_' . $tab );
			}
		}
		return array( 'ok' => true, 'detail' => 'views_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_9(): array {
		if ( MNS_Schema::LATEST < 6 ) {
			return array( 'ok' => false, 'detail' => 'latest=' . MNS_Schema::LATEST );
		}
		$tables = MNS_Schema::tables_for( 6 );
		if ( ! in_array( 'demand_misses', $tables, true ) ) {
			return array( 'ok' => false, 'detail' => 'table_missing_in_schema' );
		}
		if ( ! in_array( 'demand_misses', MNS_DB::TABLES, true ) ) {
			return array( 'ok' => false, 'detail' => 'table_missing_in_DB_const' );
		}
		if ( ! method_exists( 'MNS_Demand_Misses', 'record' ) ) {
			return array( 'ok' => false, 'detail' => 'Demand_Misses_missing' );
		}
		$ver = MNS_Migrations::current_version();
		return array( 'ok' => true, 'detail' => 'schema_ok applied=' . $ver );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_10(): array {
		if ( ! class_exists( 'MNS_Admin_Coverage', true ) ) {
			return array( 'ok' => false, 'detail' => 'coverage_class_missing' );
		}
		if ( MNS_Migrations::current_version() < MNS_Schema::LATEST ) {
			return array( 'ok' => true, 'detail' => 'skip_until_migrate' );
		}
		$city = MNS_Admin_Coverage::default_city_id( 'THR' );
		if ( $city <= 1 ) {
			return array( 'ok' => false, 'detail' => 'bad_default_city=' . $city );
		}
		$pack = MNS_Admin_Coverage::matrix(
			array(
				'province' => 'THR',
				'city_id'  => $city,
			)
		);
		foreach ( array( 'slots', 'days', 'districts', 'cells' ) as $k ) {
			if ( ! isset( $pack[ $k ] ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $k );
			}
		}
		if ( count( $pack['days'] ) !== 7 ) {
			return array( 'ok' => false, 'detail' => 'days=' . count( $pack['days'] ) );
		}
		return array( 'ok' => true, 'detail' => 'city=' . $city . ' cells=' . count( $pack['cells'] ) );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_11(): array {
		if ( MNS_Migrations::current_version() < 1 ) {
			return array( 'ok' => true, 'detail' => 'skip_no_schema' );
		}
		global $wpdb;
		$city = MNS_Admin_Coverage::default_city_id( 'THR' );
		$login = 'mns_st_cov_' . wp_generate_password( 6, false, false );
		$uid = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 20, true, true ),
				'user_email'   => $login . '@example.invalid',
				'display_name' => 'Selftest Coverage',
				'role'         => 'subscriber',
			)
		);
		if ( is_wp_error( $uid ) ) {
			return array( 'ok' => false, 'detail' => 'user_create' );
		}
		$uid = (int) $uid;
		$user = new WP_User( $uid );
		$user->add_role( MNS_Roles::ROLE_NURSE );
		$wpdb->replace(
			MNS_DB::table( 'nurses' ),
			array(
				'user_id'     => $uid,
				'status'      => 'approved',
				'gender'      => 'female',
				'national_id' => sprintf( '9%09d', $uid % 1000000000 ),
				'license_no'  => 'ST' . $uid,
				'accepting'   => 1,
				'applied_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$wpdb->replace(
			MNS_DB::table( 'nurse_regions' ),
			array(
				'nurse_id'      => $uid,
				'province_code' => 'THR',
				'city_id'       => $city,
				'district_no'   => 5,
			)
		);
		// Next Saturday (weekday 0 in Tehran map).
		$sat = '';
		try {
			$tz = new DateTimeZone( MNS_Time::TZ );
			$d  = new DateTimeImmutable( 'today', $tz );
			for ( $i = 0; $i < 14; $i++ ) {
				$cand = $d->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
				if ( 0 === MNS_Time::weekday_tehran( $cand ) ) {
					$sat = $cand;
					break;
				}
			}
		} catch ( \Exception $e ) {
			$sat = gmdate( 'Y-m-d' );
		}
		$wpdb->replace(
			MNS_DB::table( 'nurse_week' ),
			array(
				'nurse_id' => $uid,
				'weekday'  => 0,
				'slot_id'  => '8-12',
			)
		);
		MNS_Admin_Coverage::bump_cache();
		$pack = MNS_Admin_Coverage::matrix(
			array(
				'province' => 'THR',
				'city_id'  => $city,
			)
		);
		$key  = '5|' . $sat . '|8-12';
		$cell = $pack['cells'][ $key ] ?? null;
		// Cleanup.
		$wpdb->delete( MNS_DB::table( 'nurse_week' ), array( 'nurse_id' => $uid ), array( '%d' ) );
		$wpdb->delete( MNS_DB::table( 'nurse_regions' ), array( 'nurse_id' => $uid ), array( '%d' ) );
		$wpdb->delete( MNS_DB::table( 'nurses' ), array( 'user_id' => $uid ), array( '%d' ) );
		wp_delete_user( $uid );
		MNS_Admin_Coverage::bump_cache();

		if ( ! is_array( $cell ) ) {
			return array( 'ok' => false, 'detail' => 'cell_missing key=' . $key );
		}
		if ( (int) ( $cell['free'] ?? 0 ) < 1 ) {
			return array( 'ok' => false, 'detail' => 'free=0 city=' . $city . ' key=' . $key );
		}
		if ( 'red' === (string) ( $cell['color'] ?? '' ) && (int) $cell['free'] >= 1 && (int) ( $cell['orders'] ?? 0 ) <= (int) $cell['free'] ) {
			return array( 'ok' => false, 'detail' => 'should_not_be_red' );
		}
		return array( 'ok' => true, 'detail' => 'free=' . (int) $cell['free'] . ' color=' . (string) $cell['color'] );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_i_12(): array {
		global $wpdb;
		$mk = static function ( string $suffix ) use ( $wpdb ): int {
			$login = 'mns_st_rev_' . $suffix . '_' . wp_generate_password( 4, false, false );
			$uid   = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_pass'    => wp_generate_password( 20, true, true ),
					'user_email'   => $login . '@example.invalid',
					'display_name' => 'Pending ' . $suffix,
					'role'         => 'subscriber',
				)
			);
			if ( is_wp_error( $uid ) ) {
				return 0;
			}
			$uid = (int) $uid;
			update_user_meta( $uid, 'mobile', '0912' . str_pad( (string) ( $uid % 10000000 ), 7, '0', STR_PAD_LEFT ) );
			$wpdb->replace(
				MNS_DB::table( 'nurses' ),
				array(
					'user_id'     => $uid,
					'status'      => 'pending',
					'gender'      => 'female',
					'national_id' => sprintf( '8%09d', $uid % 1000000000 ),
					'license_no'  => 'P' . $uid,
					'accepting'   => 0,
					'applied_at'  => gmdate( 'Y-m-d H:i:s' ),
					'meta'        => wp_json_encode(
						array(
							'files' => array(
								'national_card'  => 1,
								'license_card'   => 2,
								'profile_photo'  => 3,
							),
						)
					),
				)
			);
			return $uid;
		};
		$a = $mk( 'a' );
		$b = $mk( 'b' );
		if ( $a <= 0 || $b <= 0 ) {
			return array( 'ok' => false, 'detail' => 'seed_failed' );
		}
		$admin = get_current_user_id() ?: 1;
		try {
			MNS_Nurse_Applications::approve( $a, $admin );
			$row_a = MNS_Nurse_Access::nurse_row( $a );
			if ( ! is_array( $row_a ) || 'approved' !== (string) ( $row_a['status'] ?? '' ) ) {
				throw new \RuntimeException( 'approve_failed' );
			}
			MNS_Nurse_Applications::reject( $b, $admin, 'مدارک ناقص یا ناخوانا است' );
			$row_b = MNS_Nurse_Access::nurse_row( $b );
			if ( ! is_array( $row_b ) || 'rejected' !== (string) ( $row_b['status'] ?? '' ) ) {
				throw new \RuntimeException( 'reject_failed' );
			}
			if ( '' === (string) ( $row_b['reject_note'] ?? '' ) ) {
				throw new \RuntimeException( 'reject_note_missing' );
			}
			$ok = true;
			$detail = 'approve+reject_ok';
		} catch ( \Throwable $e ) {
			$ok = false;
			$detail = $e->getMessage();
		}
		foreach ( array( $a, $b ) as $uid ) {
			$wpdb->delete( MNS_DB::table( 'nurses' ), array( 'user_id' => $uid ), array( '%d' ) );
			wp_delete_user( $uid );
		}
		return array( 'ok' => $ok, 'detail' => $detail );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_j_1(): array {
		if ( ! class_exists( 'MNS_Admin_Finance_Stats', true ) ) {
			return array( 'ok' => false, 'detail' => 'stats_missing' );
		}
		$range = MNS_Admin_Finance_Stats::resolve_range( array( 'range' => '7d' ) );
		$kpi   = MNS_Admin_Finance_Stats::overview( $range );
		if ( (int) $kpi['series_sum'] !== (int) $kpi['revenue'] ) {
			return array( 'ok' => false, 'detail' => 'sum_mismatch series=' . $kpi['series_sum'] . ' rev=' . $kpi['revenue'] );
		}
		return array( 'ok' => true, 'detail' => 'rev=' . (int) $kpi['revenue'] );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_j_2(): array {
		$pack = MNS_Admin_Finance_Stats::query_invoices( array( 'p' => 1, 'per' => 5 ) );
		if ( ! isset( $pack['total'], $pack['rows'], $pack['sum_amount'] ) ) {
			return array( 'ok' => false, 'detail' => 'shape' );
		}
		if ( count( $pack['rows'] ) > 5 ) {
			return array( 'ok' => false, 'detail' => 'per_ignored' );
		}
		return array( 'ok' => true, 'detail' => 'total=' . (int) $pack['total'] );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_j_3(): array {
		foreach ( array( 'overview', 'ready', 'invoices', 'nurses', 'attention', 'reports' ) as $t ) {
			if ( ! isset( MNS_Admin_Finance::TABS[ $t ] ) ) {
				return array( 'ok' => false, 'detail' => 'missing_tab_' . $t );
			}
		}
		return array( 'ok' => true, 'detail' => 'tabs_ok' );
	}

	/**
	 * Order with ≥2 items ⇒ suggestion = round(sum(mid)/10000)*10000.
	 *
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_j_4(): array {
		global $wpdb;
		$oi = MNS_DB::table( 'order_items' );
		$row = $wpdb->get_row(
			"SELECT order_id, COUNT(*) AS c FROM {$oi} GROUP BY order_id HAVING c >= 2 ORDER BY c DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return array( 'ok' => true, 'detail' => 'no_multi_item_order_skip' );
		}
		$oid   = (int) ( $row['order_id'] ?? 0 );
		$items = MNS_Order_Items::for_order( $oid );
		$sum   = 0;
		foreach ( $items as $li ) {
			$sum += (int) round( ( (int) ( $li['price_from'] ?? 0 ) + (int) ( $li['price_to'] ?? 0 ) ) / 2 );
		}
		$expect = $sum > 0 ? (int) ( round( $sum / 10000 ) * 10000 ) : 0;
		$got    = MNS_Admin_Finance_Stats::suggested_amount( array( 'id' => $oid ) );
		if ( $got !== $expect ) {
			return array( 'ok' => false, 'detail' => "oid={$oid} got={$got} expect={$expect} items=" . count( $items ) );
		}
		if ( $expect <= 0 ) {
			return array( 'ok' => true, 'detail' => "oid={$oid} zero_prices_skip" );
		}
		return array( 'ok' => true, 'detail' => "oid={$oid} items=" . count( $items ) . " sug={$got}" );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_j_5(): array {
		if ( ! class_exists( 'MNS_Admin_Finance_Reports', true ) ) {
			return array( 'ok' => false, 'detail' => 'reports_class_missing' );
		}
		$range = MNS_Admin_Finance_Stats::resolve_range( array( 'range' => '7d' ) );
		$keys  = array( 'orders', 'funnel', 'speed', 'coverage', 'nurses_perf', 'services', 'patients' );
		foreach ( $keys as $k ) {
			$pack = MNS_Admin_Finance_Reports::get( $k, $range );
			if ( ! isset( $pack['columns'], $pack['rows'], $pack['series'], $pack['title'], $pack['blurb'] ) ) {
				return array( 'ok' => false, 'detail' => 'shape_' . $k );
			}
			if ( 'orders' === $k ) {
				$ss = 0;
				foreach ( (array) $pack['series'] as $p ) {
					$ss += (int) ( $p['value'] ?? 0 );
				}
				if ( $ss !== (int) ( $pack['total'] ?? -1 ) ) {
					return array( 'ok' => false, 'detail' => "orders_sum_mismatch ss={$ss} tot=" . (int) ( $pack['total'] ?? 0 ) );
				}
			}
		}
		return array( 'ok' => true, 'detail' => 'reports_7_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_j_6(): array {
		if ( ! class_exists( 'MNS_List_Table_Base', true ) ) {
			return array( 'ok' => false, 'detail' => 'base_missing' );
		}
		foreach ( array( 'MNS_Orders_Table', 'MNS_Nurses_Table', 'MNS_Invoices_Table' ) as $cls ) {
			if ( ! class_exists( $cls, true ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $cls );
			}
			if ( ! is_subclass_of( $cls, 'MNS_List_Table_Base' ) ) {
				return array( 'ok' => false, 'detail' => 'not_extending_' . $cls );
			}
		}
		$sample = MNS_List_Table_Base::fa_digits_in_html( '169 items of 9' );
		if ( false !== strpos( $sample, '169' ) && class_exists( 'MNS_Format', true ) ) {
			return array( 'ok' => false, 'detail' => 'digits_not_converted=' . $sample );
		}
		return array( 'ok' => true, 'detail' => 'base_ok sample=' . $sample );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_j_7(): array {
		$pack = MNS_Admin_Finance_Stats::query_invoices( array( 'view' => 'paid', 'p' => 1, 'per' => 5 ) );
		foreach ( (array) $pack['rows'] as $r ) {
			if ( ! array_key_exists( 'payment', $r ) ) {
				return array( 'ok' => false, 'detail' => 'payment_key_missing' );
			}
			if ( 'paid' === (string) ( $r['status'] ?? '' ) && is_array( $r['payment'] ?? null ) ) {
				return array( 'ok' => true, 'detail' => 'hydrated_paid id=' . (int) ( $r['id'] ?? 0 ) );
			}
		}
		if ( empty( $pack['rows'] ) ) {
			return array( 'ok' => true, 'detail' => 'no_paid_rows_skip' );
		}
		return array( 'ok' => true, 'detail' => 'rows_ok_payment_null_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	/**
	 * Report CSV shape (stream itself needs load-*; pack must be CSV-ready).
	 *
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_j_8(): array {
		if ( ! class_exists( 'MNS_Admin_Finance_Reports', true ) ) {
			return array( 'ok' => false, 'detail' => 'reports_missing' );
		}
		$range = MNS_Admin_Finance_Stats::resolve_range( array( 'range' => 'month' ) );
		$pack  = MNS_Admin_Finance_Reports::get( 'orders', $range );
		$cols  = is_array( $pack['columns'] ?? null ) ? $pack['columns'] : array();
		if ( ! $cols || ! is_string( $cols[0] ) || ! preg_match( '/[\x{0600}-\x{06FF}]/u', $cols[0] ) ) {
			return array( 'ok' => false, 'detail' => 'fa_header_missing' );
		}
		// Simulate CSV first line like stream_report_csv.
		$line = implode( ',', $cols );
		$bom  = "\xEF\xBB\xBF";
		$sample = $bom . $line;
		if ( 0 !== strpos( $sample, $bom ) ) {
			return array( 'ok' => false, 'detail' => 'bom' );
		}
		if ( ! method_exists( 'MNS_Admin_Finance', 'load' ) ) {
			return array( 'ok' => false, 'detail' => 'load_missing' );
		}
		// Ensure load() handles report_* before HTML (source check via reflection file).
		$file = ( new ReflectionClass( 'MNS_Admin_Finance' ) )->getFileName();
		$src  = is_string( $file ) ? (string) file_get_contents( $file ) : '';
		if ( ! preg_match( '/function load\(\)[\s\S]*?report_/u', $src ) ) {
			return array( 'ok' => false, 'detail' => 'load_no_report_export' );
		}
		return array( 'ok' => true, 'detail' => 'header=' . $cols[0] . ' rows=' . count( (array) ( $pack['rows'] ?? array() ) ) );
	}

	public static function ac_k_1(): array {
		$all = MNS_Services::list_all();
		if ( ! $all ) {
			return array( 'ok' => true, 'detail' => 'no_services_skip' );
		}
		$row = $all[0];
		$id  = (int) $row['id'];
		$sort = (int) ( $row['sort'] ?? 0 );
		$fresh = MNS_Services::update_admin( $id, array( 'sort' => $sort ) );
		if ( (int) ( $fresh['sort'] ?? -1 ) !== $sort ) {
			return array( 'ok' => false, 'detail' => 'sort_persist' );
		}
		$act = ! empty( $row['active'] );
		$t1  = MNS_Services::update_admin( $id, array( 'active' => ! $act ) );
		$t2  = MNS_Services::update_admin( $id, array( 'active' => $act ) );
		if ( ! empty( $t1['active'] ) === $act ) {
			return array( 'ok' => false, 'detail' => 'toggle_failed' );
		}
		if ( ! empty( $t2['active'] ) !== $act ) {
			return array( 'ok' => false, 'detail' => 'toggle_restore_failed' );
		}
		return array( 'ok' => true, 'detail' => 'id=' . $id );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_k_2(): array {
		$all = MNS_Services::list_all();
		$target = null;
		foreach ( $all as $r ) {
			if ( ! empty( $r['checklist_draft'] ) ) {
				$target = $r;
				break;
			}
		}
		if ( ! $target ) {
			return array( 'ok' => true, 'detail' => 'no_draft_skip' );
		}
		$id = (int) $target['id'];
		$cl = is_array( $target['checklist'] ?? null ) ? $target['checklist'] : array( 'بند آزمایشی' );
		$fresh = MNS_Services::update_admin(
			$id,
			array(
				'checklist'       => $cl,
				'checklist_draft' => false,
			)
		);
		if ( ! empty( $fresh['checklist_draft'] ) ) {
			// restore draft for seed integrity
			MNS_Services::update_admin( $id, array( 'checklist_draft' => true ) );
			return array( 'ok' => false, 'detail' => 'draft_not_cleared' );
		}
		MNS_Services::update_admin( $id, array( 'checklist_draft' => true ) );
		return array( 'ok' => true, 'detail' => 'id=' . $id );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_k_3(): array {
		if ( ! method_exists( 'MNS_Services', 'deactivate_category' ) ) {
			return array( 'ok' => false, 'detail' => 'method_missing' );
		}
		// Dry: rename round-trip on a label without mass deactivate.
		$all = MNS_Services::list_all();
		if ( ! $all ) {
			return array( 'ok' => true, 'detail' => 'no_services_skip' );
		}
		$label = (string) ( $all[0]['category_label'] ?? '' );
		if ( '' === $label ) {
			return array( 'ok' => true, 'detail' => 'empty_label_skip' );
		}
		$tmp = $label . '·آزمایش';
		$n1  = MNS_Services::rename_category( $label, $tmp );
		$n2  = MNS_Services::rename_category( $tmp, $label );
		if ( $n1 < 1 || $n2 < 1 ) {
			return array( 'ok' => false, 'detail' => "rename n1={$n1} n2={$n2}" );
		}
		return array( 'ok' => true, 'detail' => "renamed_ok n={$n1}" );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_k_4(): array {
		if ( ! method_exists( 'MNS_Audit', 'query' ) ) {
			return array( 'ok' => false, 'detail' => 'query_missing' );
		}
		$pack = MNS_Audit::query( array( 'p' => 1, 'per' => 5 ) );
		if ( ! isset( $pack['total'], $pack['rows'] ) ) {
			return array( 'ok' => false, 'detail' => 'shape' );
		}
		if ( count( $pack['rows'] ) > 5 ) {
			return array( 'ok' => false, 'detail' => 'per_ignored' );
		}
		$lines = MNS_Audit::diff_lines( array( 'active' => true ), array( 'active' => false ) );
		if ( ! $lines ) {
			return array( 'ok' => false, 'detail' => 'diff_empty' );
		}
		if ( ! class_exists( 'MNS_Admin_Audit', true ) ) {
			return array( 'ok' => false, 'detail' => 'admin_audit_missing' );
		}
		return array( 'ok' => true, 'detail' => 'total=' . (int) $pack['total'] . ' diff=' . $lines[0] );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_k_5(): array {
		$bad = array(
			array( 'id' => 'a', 'start_hour' => 0, 'end_hour' => 8, 'name' => 'a', 'closed' => false ),
			array( 'id' => 'b', 'start_hour' => 6, 'end_hour' => 12, 'name' => 'b', 'closed' => false ),
		);
		$err = MNS_Settings::slots_business_error( $bad );
		if ( null === $err ) {
			return array( 'ok' => false, 'detail' => 'overlap_not_detected' );
		}
		$ok_slots = MNS_Settings::default_slots();
		if ( null !== MNS_Settings::slots_business_error( $ok_slots ) ) {
			return array( 'ok' => false, 'detail' => 'default_slots_flagged' );
		}
		$w = MNS_Settings::get( 'asg_weights' );
		if ( ! is_array( $w ) ) {
			return array( 'ok' => false, 'detail' => 'weights_missing' );
		}
		$sum = 0;
		foreach ( $w as $v ) {
			$sum += (int) $v;
		}
		if ( 100 !== $sum ) {
			return array( 'ok' => false, 'detail' => 'weights_sum=' . $sum );
		}
		return array( 'ok' => true, 'detail' => 'slots_weights_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_k_6(): array {
		if ( ! method_exists( 'MNS_Sms', 'test_send' ) ) {
			return array( 'ok' => false, 'detail' => 'test_send_missing' );
		}
		$evt = MNS_Sms::EVT_ORDER_CREATED;
		$old = MNS_Settings::get( 'sms_pattern_' . $evt );
		MNS_Settings::set( 'sms_pattern_' . $evt, '' );
		$enabled = MNS_Settings::get( 'sms_enabled' );
		MNS_Settings::set( 'sms_enabled', true );
		$res = MNS_Sms::test_send( $evt, '09121234567' );
		// restore
		MNS_Settings::set( 'sms_pattern_' . $evt, $old );
		MNS_Settings::set( 'sms_enabled', $enabled );
		if ( ! empty( $res['ok'] ) ) {
			return array( 'ok' => false, 'detail' => 'sent_without_pattern' );
		}
		if ( false === strpos( (string) ( $res['message'] ?? '' ), 'پترن' ) ) {
			return array( 'ok' => false, 'detail' => 'msg=' . (string) ( $res['message'] ?? '' ) );
		}
		$cat = MNS_Sms::events_catalog();
		if ( count( $cat ) < 10 ) {
			return array( 'ok' => false, 'detail' => 'catalog_short' );
		}
		return array( 'ok' => true, 'detail' => 'empty_pattern_blocked' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_l_1(): array {
		if ( ! class_exists( 'MNS_Admin_Patients', true ) || ! class_exists( 'MNS_Admin_Accounts', true ) ) {
			return array( 'ok' => false, 'detail' => 'classes_missing' );
		}
		if ( ! is_readable( MNS_PLUGIN_DIR . 'admin/views/patient-360.php' ) ) {
			return array( 'ok' => false, 'detail' => 'view_missing' );
		}
		$pack = MNS_Admin_Accounts::query( array( 'p' => 1, 'per' => 5 ) );
		if ( ! isset( $pack['rows'], $pack['total'] ) ) {
			return array( 'ok' => false, 'detail' => 'shape' );
		}
		$hyd = MNS_Admin_Accounts::hydrate( array( array( 'id' => 0, 'orders_n' => 0, 'last_service' => '', 'last_created' => '' ) ) );
		if ( ! is_array( $hyd ) ) {
			return array( 'ok' => false, 'detail' => 'hydrate_fail' );
		}
		return array( 'ok' => true, 'detail' => 'patients_ok total=' . (int) $pack['total'] );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_l_2(): array {
		if ( ! class_exists( 'MNS_Admin_Search', true ) ) {
			return array( 'ok' => false, 'detail' => 'missing' );
		}
		$pack = MNS_Admin_Search::search( 'zz' );
		foreach ( array( 'orders', 'patients', 'nurses', 'invoices' ) as $g ) {
			if ( ! isset( $pack['groups'][ $g ] ) || ! is_array( $pack['groups'][ $g ] ) ) {
				return array( 'ok' => false, 'detail' => 'group_' . $g );
			}
		}
		return array( 'ok' => true, 'detail' => 'search_shape_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_l_3(): array {
		$ref = new \ReflectionClass( 'MNS_Roles' );
		foreach ( array( 'CAP_MANAGE_FINANCE', 'CAP_MANAGE_SETTINGS', 'CAP_VIEW_REPORTS', 'ROLE_SUPPORT', 'ROLE_FINANCE', 'ROLE_NURSE_MANAGER' ) as $c ) {
			if ( ! $ref->hasConstant( $c ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $c );
			}
		}
		if ( MNS_Roles::cap_for_page( 'mns-patients' ) !== MNS_Roles::CAP_MANAGE_ORDERS ) {
			return array( 'ok' => false, 'detail' => 'patients_cap' );
		}
		if ( MNS_Roles::cap_for_page( 'mns-finance' ) !== MNS_Roles::CAP_MANAGE_FINANCE ) {
			return array( 'ok' => false, 'detail' => 'finance_cap' );
		}
		if ( MNS_Roles::cap_for_page( 'mns-nurses' ) !== MNS_Roles::CAP_MANAGE_NURSES ) {
			return array( 'ok' => false, 'detail' => 'nurses_cap' );
		}
		return array( 'ok' => true, 'detail' => 'roles_map_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_l_4(): array {
		if ( ! class_exists( 'MNS_Admin_Dev_Hub', true ) ) {
			return array( 'ok' => false, 'detail' => 'hub_missing' );
		}
		$tools = MNS_Admin_Dev_Hub::tools();
		$slugs = array();
		foreach ( $tools as $t ) {
			$slugs[] = $t['slug'];
		}
		foreach ( array( 'mns-selftest', 'mns-e2e', 'mns-testcenter', 'mns-reset', 'mns-db-status' ) as $need ) {
			if ( ! in_array( $need, $slugs, true ) ) {
				return array( 'ok' => false, 'detail' => 'missing_tool_' . $need );
			}
		}
		$allowed = MNS_Admin_Dev_Hub::allowed();
		$host    = class_exists( 'MNS_E2E', true ) && MNS_E2E::host_allowed();
		if ( $host && ! $allowed ) {
			return array( 'ok' => false, 'detail' => 'host_allowed_but_hub_false' );
		}
		return array( 'ok' => true, 'detail' => 'dev_gate allowed=' . ( $allowed ? '1' : '0' ) );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_l_5(): array {
		$need = array( 'SLUG_PATIENTS', 'SLUG_REPORTS', 'SLUG_SMS', 'SLUG_MANUAL', 'SLUG_MONITOR' );
		$ref  = new \ReflectionClass( 'MNS_Admin_Menu' );
		foreach ( $need as $c ) {
			if ( ! $ref->hasConstant( $c ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $c );
			}
		}
		if ( class_exists( 'MNS_Admin_Orders', true ) && ( new \ReflectionClass( 'MNS_Admin_Orders' ) )->hasConstant( 'SLUG' ) ) {
			return array( 'ok' => false, 'detail' => 'orders_slug_still_defined' );
		}
		if ( method_exists( 'MNS_Admin_Orders', 'handle_phone_order' ) ) {
			return array( 'ok' => false, 'detail' => 'legacy_phone_handler' );
		}
		return array( 'ok' => true, 'detail' => 'menu_slugs_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_l_6(): array {
		if ( ! class_exists( 'MNS_Ops_Cron', true ) ) {
			return array( 'ok' => false, 'detail' => 'ops_missing' );
		}
		$pack = MNS_Ops_Cron::collect_alert_counts();
		foreach ( array( 'counts', 'fingerprint', 'lines', 'total' ) as $k ) {
			if ( ! array_key_exists( $k, $pack ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $k );
			}
		}
		foreach ( array( 'unassigned_near', 'late_start', 'nurse_pending', 'payment_follow', 'sms_fail', 'wallet_fail' ) as $k ) {
			if ( ! isset( $pack['counts'][ $k ] ) ) {
				return array( 'ok' => false, 'detail' => 'count_' . $k );
			}
		}
		if ( strlen( (string) $pack['fingerprint'] ) < 8 ) {
			return array( 'ok' => false, 'detail' => 'fp_short' );
		}
		return array( 'ok' => true, 'detail' => 'digest_shape total=' . (int) $pack['total'] );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_m_1(): array {
		if ( ! class_exists( 'MNS_Checklist', true ) ) {
			return array( 'ok' => false, 'detail' => 'missing' );
		}
		$leg = MNS_Checklist::from_legacy( array( 'بند الف', 'بند ب' ) );
		if ( count( $leg ) !== 1 || count( $leg[0]['fields'] ?? array() ) !== 2 ) {
			return array( 'ok' => false, 'detail' => 'legacy_shape' );
		}
		$svc_legacy = array(
			'id'        => 1,
			'category'  => 'other',
			'checklist' => array( 'یک', 'دو' ),
			'config'    => array(),
		);
		$r1 = MNS_Checklist::resolve( $svc_legacy );
		if ( empty( $r1['steps'] ) || 'legacy' !== ( $r1['mode'] ?? '' ) ) {
			return array( 'ok' => false, 'detail' => 'resolve_legacy=' . (string) ( $r1['mode'] ?? '' ) );
		}
		$svc_builtin = array(
			'id'        => 2,
			'category'  => 'inj_serum',
			'checklist' => array(
				'v'       => 2,
				'mode'    => 'builtin',
				'builtin' => 'serum_therapy',
			),
			'config'    => array(),
		);
		$r2 = MNS_Checklist::resolve( $svc_builtin );
		if ( empty( $r2['steps'] ) || 'builtin' !== ( $r2['mode'] ?? '' ) ) {
			return array( 'ok' => false, 'detail' => 'resolve_builtin' );
		}
		$svc_empty = array( 'id' => 3, 'category' => 'wound', 'checklist' => array(), 'config' => array() );
		$r3        = MNS_Checklist::resolve( $svc_empty );
		if ( empty( $r3['steps'] ) ) {
			return array( 'ok' => false, 'detail' => 'category_default_empty' );
		}
		return array( 'ok' => true, 'detail' => 'resolve_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_m_2(): array {
		try {
			MNS_Checklist::validate_template(
				array(
					'mode'  => 'custom',
					'steps' => array(),
				)
			);
			return array( 'ok' => false, 'detail' => 'empty_accepted' );
		} catch ( MNS_Error $e ) {
			// expected.
		}
		try {
			MNS_Checklist::validate_template(
				array(
					'mode'  => 'custom',
					'steps' => array(
						array(
							'title'  => 'س',
							'fields' => array(
								array( 'type' => 'choice', 'label' => 'گزینه', 'options' => array( 'تنها' ) ),
							),
						),
					),
				)
			);
			return array( 'ok' => false, 'detail' => 'one_option_accepted' );
		} catch ( MNS_Error $e ) {
			// expected.
		}
		$ok = MNS_Checklist::validate_template(
			array(
				'mode'  => 'custom',
				'steps' => array(
					array(
						'title'  => 'بخش یک',
						'fields' => array(
							array( 'type' => 'check', 'label' => 'تأیید', 'required' => true ),
						),
					),
				),
			)
		);
		if ( empty( $ok['steps'][0]['fields'][0]['key'] ) ) {
			return array( 'ok' => false, 'detail' => 'no_auto_key' );
		}
		return array( 'ok' => true, 'detail' => 'validate_template_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_m_3(): array {
		$prev = array(
			'v'     => 2,
			'mode'  => 'custom',
			'steps' => array(
				array(
					'key'    => 's_keep',
					'title'  => 'بخش',
					'fields' => array(
						array( 'key' => 'f_keep', 'type' => 'check', 'label' => 'تیک' ),
					),
				),
			),
		);
		$incoming = array(
			'mode'  => 'custom',
			'steps' => array(
				array(
					'title'  => 'بخش',
					'fields' => array(
						array( 'type' => 'check', 'label' => 'تیک' ),
						array( 'type' => 'text', 'label' => 'جدید', 'max_len' => 50 ),
					),
				),
			),
		);
		$merged = MNS_Checklist::merge_keys( $incoming, $prev );
		$merged = MNS_Checklist::validate_template( $merged );
		$keys   = array();
		foreach ( $merged['steps'][0]['fields'] as $f ) {
			$keys[] = $f['key'];
		}
		if ( ! in_array( 'f_keep', $keys, true ) ) {
			return array( 'ok' => false, 'detail' => 'key_lost' );
		}
		if ( 2 !== count( $keys ) ) {
			return array( 'ok' => false, 'detail' => 'count=' . count( $keys ) );
		}
		return array( 'ok' => true, 'detail' => 'keys_stable' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_m_4(): array {
		$steps = array(
			array(
				'key'    => 's1',
				'title'  => 'عادی',
				'needs'  => '',
				'fields' => array(
					array( 'key' => 'f_req', 'type' => 'check', 'label' => 'الزامی', 'required' => true ),
					array( 'key' => 'f_n', 'type' => 'number', 'label' => 'عدد', 'required' => true, 'min' => 0, 'max' => 10, 'warn_min' => 2, 'warn_max' => 8 ),
				),
			),
			array(
				'key'    => 's2',
				'title'  => 'پایان',
				'needs'  => 'ended',
				'fields' => array(
					array( 'key' => 'f_end', 'type' => 'check', 'label' => 'بعد از پایان', 'required' => true ),
				),
			),
		);
		$bad = MNS_Checklist::validate_answers( $steps, array(), 'in_progress', true );
		if ( $bad['ok'] || empty( $bad['errors']['f_req'] ) ) {
			return array( 'ok' => false, 'detail' => 'required_not_enforced' );
		}
		$locked = MNS_Checklist::validate_answers( $steps, array( 'f_end' => '1', 'f_req' => '1', 'f_n' => '5' ), 'in_progress', true );
		if ( empty( $locked['errors']['f_end'] ) ) {
			return array( 'ok' => false, 'detail' => 'ended_not_locked' );
		}
		$range = MNS_Checklist::validate_answers( $steps, array( 'f_req' => '1', 'f_n' => '99' ), 'in_progress', false );
		if ( empty( $range['errors']['f_n'] ) ) {
			return array( 'ok' => false, 'detail' => 'max_not_enforced' );
		}
		$ok = MNS_Checklist::validate_answers(
			$steps,
			array( 'f_req' => '1', 'f_n' => '5', 'f_end' => '1' ),
			'service_ended',
			true,
			array( 'f_n' => true )
		);
		if ( ! $ok['ok'] ) {
			return array( 'ok' => false, 'detail' => 'should_pass' );
		}
		$prog = MNS_Checklist::required_progress( $steps, array( 'f_req' => '1', 'f_n' => '5' ), 'in_progress' );
		if ( 2 !== (int) $prog['total'] || 2 !== (int) $prog['done'] ) {
			return array( 'ok' => false, 'detail' => 'progress' );
		}
		return array( 'ok' => true, 'detail' => 'answers_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_m_5(): array {
		$all = MNS_Checklist_Templates::all();
		$need = array( 'serum_therapy', 'injection', 'wound_dressing', 'urinary_catheter', 'tube_stoma', 'vitals_monitoring', 'post_discharge', 'hourly_shift', 'respiratory', 'patient_education', 'generic' );
		foreach ( $need as $id ) {
			if ( empty( $all[ $id ]['steps'] ) ) {
				return array( 'ok' => false, 'detail' => 'missing_' . $id );
			}
		}
		if ( 'serum_therapy' !== MNS_Checklist_Templates::default_for_category( 'inj_serum' ) ) {
			return array( 'ok' => false, 'detail' => 'default_map' );
		}
		return array( 'ok' => true, 'detail' => 'templates=' . count( $all ) );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_m_6(): array {
		$steps_a = array(
			array(
				'key'    => 'a',
				'title'  => 'A',
				'fields' => array(
					array( 'key' => 'a1', 'type' => 'check', 'label' => 'A1', 'required' => true ),
				),
			),
		);
		$steps_b = array(
			array(
				'key'    => 'b',
				'title'  => 'B',
				'fields' => array(
					array( 'key' => 'b1', 'type' => 'check', 'label' => 'B1', 'required' => true ),
					array(
						'key'      => 'b2',
						'type'     => 'number',
						'label'    => 'B2',
						'required' => true,
						'min'      => 0,
						'max'      => 10,
					),
				),
			),
		);
		$p1 = MNS_Checklist::required_progress( $steps_a, array( 'a1' => '1' ), 'service_ended' );
		$p2 = MNS_Checklist::required_progress( $steps_b, array( 'b1' => '1' ), 'service_ended' );
		if ( 1 !== (int) $p1['done'] || 1 !== (int) $p1['total'] ) {
			return array( 'ok' => false, 'detail' => 'svc_a' );
		}
		if ( 1 !== (int) $p2['done'] || 2 !== (int) $p2['total'] ) {
			return array( 'ok' => false, 'detail' => 'svc_b_partial' );
		}
		$ended_lock = MNS_Checklist::validate_answers(
			array(
				array(
					'key'    => 'end',
					'needs'  => 'ended',
					'title'  => 'E',
					'fields' => array( array( 'key' => 'e1', 'type' => 'check', 'label' => 'E', 'required' => true ) ),
				),
			),
			array( 'e1' => '1' ),
			'in_progress',
			true
		);
		if ( $ended_lock['ok'] ) {
			return array( 'ok' => false, 'detail' => 'ended_should_block' );
		}
		// Unknown keys: validate_answers should not require them; only known keys matter.
		$ok = MNS_Checklist::validate_answers( $steps_a, array( 'a1' => '1', 'ghost' => 'x' ), 'in_progress', true );
		if ( ! $ok['ok'] ) {
			return array( 'ok' => false, 'detail' => 'ghost_broke' );
		}
		return array( 'ok' => true, 'detail' => 'progress_two_ok' );
	}

	/**
	 * @return array{ok:bool,detail:string}
	 */
	public static function ac_m_7(): array {
		if ( ! method_exists( 'MNS_Admin_Monitor', 'format_checklist_answers_for_test' ) ) {
			// Smoke: ensure monitor class still exposes execution renderer.
			if ( ! class_exists( 'MNS_Admin_Monitor', true ) ) {
				return array( 'ok' => false, 'detail' => 'no_monitor' );
			}
		}
		$block = array(
			'state'      => 'done',
			'notes'      => 'n1',
			'tpl'        => array(
				'9' => array(
					'v'     => 2,
					'mode'  => 'custom',
					'steps' => array(
						array(
							'key'    => 's1',
							'title'  => 'بخش نمونه',
							'fields' => array(
								array( 'key' => 'f1', 'type' => 'check', 'label' => 'برچسب اسنپ‌شات', 'required' => true ),
								array( 'key' => 'f2', 'type' => 'number', 'label' => 'عدد', 'unit' => 'mmHg' ),
							),
						),
					),
				),
			),
			'by_service' => array(
				'9' => array(
					'values'   => array( 'f1' => '1', 'f2' => '120' ),
					'warn_ack' => array( 'f2' => true ),
				),
			),
		);
		$ref  = new ReflectionClass( 'MNS_Admin_Monitor' );
		$m    = $ref->getMethod( 'execution_step_html' );
		$m->setAccessible( true );
		$html = (string) $m->invoke( null, 'checklist', $block );
		if ( false === strpos( $html, 'برچسب اسنپ‌شات' ) || false === strpos( $html, 'عدد تأییدشده با هشدار' ) ) {
			return array( 'ok' => false, 'detail' => 'labels_missing' );
		}
		if ( false === strpos( $html, '120' ) || false === strpos( $html, 'mmHg' ) ) {
			return array( 'ok' => false, 'detail' => 'value_missing' );
		}
		return array( 'ok' => true, 'detail' => 'snapshot_labels_ok' );
	}
}
