<?php
/**
 * Develop-only demo data: create/delete showcase courses for client demos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Demo {

	public const PAGE = 'mhc-demo';
	public const META = 'mhc_demo_user';
	public const OPT  = 'mhc_demo_ids';
	private const RUN = 'mhc_demo_run';

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 100 );
		add_action( 'admin_post_' . self::RUN, array( __CLASS__, 'handle_run' ) );
	}

	public static function host_allowed(): bool {
		return class_exists( 'MNS_Test_Clock', true ) && MNS_Test_Clock::host_allowed();
	}

	public static function menu(): void {
		if ( ! self::host_allowed() ) {
			return;
		}
		add_submenu_page(
			MHC_Admin_Menu::SLUG,
			'داده‌های نمایشی',
			'داده‌های نمایشی',
			MHC_Roles::CAP_MANAGE,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	private static function guard(): void {
		if ( ! self::host_allowed() || ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html( 'این صفحه فقط برای مدیر سایت توسعه است.' ), '', array( 'response' => 403 ) );
		}
	}

	/** @return array{users:int[],courses:int[],doctor_ids:int[]} */
	private static function store(): array {
		$raw = get_option( self::OPT, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		return array(
			'users'      => array_values( array_filter( array_map( 'intval', (array) ( $raw['users'] ?? array() ) ) ) ),
			'courses'    => array_values( array_filter( array_map( 'intval', (array) ( $raw['courses'] ?? array() ) ) ) ),
			'doctor_ids' => array_values( array_filter( array_map( 'intval', (array) ( $raw['doctor_ids'] ?? array() ) ) ) ),
		);
	}

	/** @param array{users?:int[],courses?:int[],doctor_ids?:int[]} $data */
	private static function save( array $data ): void {
		update_option(
			self::OPT,
			array(
				'users'      => array_values( array_filter( array_map( 'intval', (array) ( $data['users'] ?? array() ) ) ) ),
				'courses'    => array_values( array_filter( array_map( 'intval', (array) ( $data['courses'] ?? array() ) ) ) ),
				'doctor_ids' => array_values( array_filter( array_map( 'intval', (array) ( $data['doctor_ids'] ?? array() ) ) ) ),
			),
			false
		);
	}

	public static function handle_run(): void {
		self::guard();
		$op = isset( $_REQUEST['op'] ) ? sanitize_key( wp_unslash( $_REQUEST['op'] ) ) : '';
		if ( ! in_array( $op, array( 'create', 'delete' ), true ) ) {
			wp_die( esc_html( 'درخواست نامعتبر است.' ) );
		}
		check_admin_referer( self::RUN . $op );
		if ( 'create' === $op ) {
			self::create_all();
		} else {
			self::delete_all();
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'done' => $op ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render(): void {
		self::guard();
		$store = self::store();
		$done  = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="wrap"><h1>داده‌های نمایشی باشگاه فشار خون</h1>';
		if ( 'create' === $done ) {
			echo '<div class="notice notice-success"><p>داده‌های نمایشی ساخته شد.</p></div>';
		} elseif ( 'delete' === $done ) {
			echo '<div class="notice notice-success"><p>داده‌های نمایشی حذف شد.</p></div>';
		}
		echo '<p>کاربر نمایشی: <b>' . esc_html( (string) count( $store['users'] ) ) . '</b> · دوره: <b>' . esc_html( (string) count( $store['courses'] ) ) . '</b></p>';
		echo '<p class="description">فقط روی develop. شمارهٔ موبایل ساختگی ۹۹۸/۹۹۹؛ پیامک واقعی نمی‌رود. برای نمایش به کارفرما یک پزشک و یک بیمار با چند دوره در وضعیت‌های مختلف می‌سازد.</p>';
		$create = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::RUN . '&op=create' ), self::RUN . 'create' );
		$delete = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::RUN . '&op=delete' ), self::RUN . 'delete' );
		echo '<p><a class="button button-primary button-large" href="' . esc_url( $create ) . '">ساخت داده‌های نمایشی</a> ';
		echo '<a class="button button-large" href="' . esc_url( $delete ) . '" onclick="return confirm(\'همهٔ حساب‌ها و دوره‌های نمایشی حذف شوند؟\')">حذف داده‌های نمایشی</a></p>';
		echo '</div>';
	}

	private static function create_all(): void {
		$store = self::store();
		if ( $store['courses'] ) {
			return;
		}
		$now = MHC_Clock::now_utc();
		$price = (int) MHC_Settings::get( 'price' );
		if ( $price < 1 ) {
			$price = 1500000;
		}

		$doc_uid = self::ensure_user( 'mhc_demo_doc', 'پزشک نمایشی', '09981234001', 'doctor' );
		$pat_uid = self::ensure_user( 'mhc_demo_pat', 'بیمار نمایشی', '09981234002', 'patient' );
		$users   = array( $doc_uid, $pat_uid );

		global $wpdb;
		$dt = MHC_DB::table( 'doctors' );
		$doc = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$dt} WHERE user_id = %d LIMIT 1", $doc_uid ), ARRAY_A ); // phpcs:ignore
		if ( ! $doc ) {
			$code = 'DR-DEMO' . wp_generate_password( 4, false, false );
			$wpdb->insert(
				$dt,
				array(
					'club'        => 'bp',
					'user_id'     => $doc_uid,
					'status'      => 'approved',
					'first_name'  => 'پزشک',
					'last_name'   => 'نمایشی',
					'national_id' => '0011223344',
					'mc_number'   => 'DEMO-MC-1',
					'specialty'   => 'قلب و عروق',
					'province'    => 'THR',
					'city_id'     => '1',
					'address'     => 'تهران · نمایشی',
					'files'       => '{}',
					'available'   => 1,
					'invite_code' => $code,
					'reviewed_by' => get_current_user_id(),
					'reviewed_at' => $now,
					'created_at'  => $now,
					'updated_at'  => $now,
				)
			);
			$doctor_id = (int) $wpdb->insert_id;
		} else {
			$doctor_id = (int) $doc['id'];
			if ( 'approved' !== (string) $doc['status'] ) {
				$wpdb->update( $dt, array( 'status' => 'approved', 'updated_at' => $now ), array( 'id' => $doctor_id ) );
			}
		}

		$pt = MHC_DB::table( 'patients' );
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$pt} WHERE user_id = %d", $pat_uid ) ) ) { // phpcs:ignore
			$wpdb->insert(
				$pt,
				array(
					'club'            => 'bp',
					'user_id'         => $pat_uid,
					'first_name'      => 'بیمار',
					'last_name'       => 'نمایشی',
					'national_id'     => '0099887766',
					'birth_date'      => '1985-01-01',
					'gender'          => 'male',
					'province'        => 'THR',
					'city_id'         => '1',
					'insurance_base'  => 'تأمین اجتماعی',
					'insurance_no'    => '',
					'insurance_extra' => '',
					'consent_version' => (string) MHC_Settings::get( 'rules_version' ),
					'consent_at'      => $now,
					'created_at'      => $now,
					'updated_at'      => $now,
				)
			);
		}

		$ct = MHC_DB::table( 'courses' );
		$plan = array(
			array( 'status' => 'pending_payment', 'doctor_id' => $doctor_id, 'paid' => 0, 'number' => 1 ),
			array( 'status' => 'intake', 'doctor_id' => $doctor_id, 'paid' => $price, 'number' => 2 ),
			array( 'status' => 'monitoring', 'doctor_id' => $doctor_id, 'paid' => $price, 'number' => 3 ),
			array( 'status' => 'review', 'doctor_id' => $doctor_id, 'paid' => $price, 'number' => 4 ),
			array( 'status' => 'awaiting_result', 'doctor_id' => $doctor_id, 'paid' => $price, 'number' => 5, 'decision' => 'in_person' ),
			array( 'status' => 'closed', 'doctor_id' => $doctor_id, 'paid' => $price, 'number' => 6, 'result' => 'improved' ),
			array( 'status' => 'awaiting_doctor', 'doctor_id' => 0, 'paid' => $price, 'number' => 7 ),
		);
		$course_ids = array();
		foreach ( $plan as $row ) {
			$paid_at = $row['paid'] > 0 ? $now : null;
			$data    = array(
				'club'            => 'bp',
				'number'          => (int) $row['number'],
				'patient_user_id' => $pat_uid,
				'doctor_id'       => (int) $row['doctor_id'] > 0 ? (int) $row['doctor_id'] : null,
				'source'          => 'demo',
				'status'          => (string) $row['status'],
				'price'           => $price,
				'paid_amount'     => (int) $row['paid'],
				'wallet_amount'   => 0,
				'paid_at'         => $paid_at,
				'decision'        => $row['decision'] ?? null,
				'result'          => $row['result'] ?? null,
				'closed_at'       => 'closed' === $row['status'] ? $now : null,
				'created_at'      => $now,
				'updated_at'      => $now,
			);
			$wpdb->insert( $ct, $data );
			$cid = (int) $wpdb->insert_id;
			if ( $cid > 0 ) {
				$course_ids[] = $cid;
			}
		}

		self::save(
			array(
				'users'      => $users,
				'courses'    => $course_ids,
				'doctor_ids' => array( $doctor_id ),
			)
		);
	}

	private static function delete_all(): void {
		$store = self::store();
		global $wpdb;
		if ( $store['courses'] ) {
			$ids = implode( ',', array_map( 'intval', $store['courses'] ) );
			foreach ( array( 'slots', 'intakes', 'prescriptions', 'payments', 'ratings', 'earnings' ) as $short ) {
				$t = MHC_DB::table( $short );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "DELETE FROM {$t} WHERE course_id IN ({$ids})" );
			}
			$ct = MHC_DB::table( 'courses' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DELETE FROM {$ct} WHERE id IN ({$ids})" );
		}
		if ( $store['doctor_ids'] ) {
			$dt  = MHC_DB::table( 'doctors' );
			$ids = implode( ',', array_map( 'intval', $store['doctor_ids'] ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DELETE FROM {$dt} WHERE id IN ({$ids})" );
			$it = MHC_DB::table( 'invites' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DELETE FROM {$it} WHERE doctor_id IN ({$ids})" );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$pt = MHC_DB::table( 'patients' );
		foreach ( $store['users'] as $uid ) {
			$wpdb->delete( $pt, array( 'user_id' => $uid ), array( '%d' ) );
			wp_delete_user( $uid );
		}
		foreach ( array( 'mhc_demo_doc', 'mhc_demo_pat' ) as $login ) {
			$u = get_user_by( 'login', $login );
			if ( $u ) {
				$wpdb->delete( $pt, array( 'user_id' => (int) $u->ID ), array( '%d' ) );
				wp_delete_user( (int) $u->ID );
			}
		}
		delete_option( self::OPT );
	}

	private static function ensure_user( string $login, string $display, string $phone, string $kind ): int {
		$existing = get_user_by( 'login', $login );
		if ( $existing ) {
			update_user_meta( (int) $existing->ID, self::META, $kind );
			return (int) $existing->ID;
		}
		$uid = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 20 ),
				'user_email'   => $login . '@demo.medyar.local',
				'display_name' => $display,
				'role'         => 'subscriber',
			)
		);
		if ( is_wp_error( $uid ) ) {
			throw new RuntimeException( $uid->get_error_message() );
		}
		update_user_meta( (int) $uid, self::META, $kind );
		update_user_meta( (int) $uid, 'billing_phone', $phone );
		update_user_meta( (int) $uid, 'digits_phone', $phone );
		return (int) $uid;
	}
}
