<?php
/**
 * Demo data: 5 doctors, 40 patients and 100 courses (every stage, plus earlier closed courses), real-looking blood-pressure
 * readings (so the charts and reports have something to show), intake files, prescriptions, ratings, doctor
 * earnings and a course history. Everything is written straight to the tables: no SMS, no payment, no wallet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Demo {

	public const PAGE = 'mhc-demo';
	public const META = 'mhc_demo_user';
	public const OPT  = 'mhc_demo_ids';
	private const RUN = 'mhc_demo_run';

	/** @var int Seeded random generator state (same data on every run). */
	private static $seed = 7;

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 100 );
		add_action( 'admin_post_' . self::RUN, array( __CLASS__, 'handle_run' ) );
	}

	/** Open on every site for now (the owner wants it on the main site too); admins only. */
	public static function host_allowed(): bool {
		return true;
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
			wp_die( esc_html( 'این صفحه فقط برای مدیر سایت است.' ), '', array( 'response' => 403 ) );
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
		if ( ! in_array( $op, array( 'create', 'delete', 'rebuild' ), true ) ) {
			wp_die( esc_html( 'درخواست نامعتبر است.' ) );
		}
		check_admin_referer( self::RUN . $op );
		if ( 'delete' === $op || 'rebuild' === $op ) {
			self::delete_all();
		}
		if ( 'create' === $op || 'rebuild' === $op ) {
			self::create_all();
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'done' => $op ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render(): void {
		self::guard();
		$store = self::store();
		$done  = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$fa    = static function ( int $n ): string {
			return class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'digits' ) ) ? (string) MNS_Format::digits( (string) $n ) : (string) $n;
		};
		echo '<div class="wrap"><h1>داده‌های نمایشی باشگاه فشار خون</h1>';
		if ( in_array( $done, array( 'create', 'rebuild' ), true ) ) {
			echo '<div class="notice notice-success"><p>داده‌های نمایشی ساخته شد.</p></div>';
		} elseif ( 'delete' === $done ) {
			echo '<div class="notice notice-success"><p>داده‌های نمایشی حذف شد.</p></div>';
		}
		echo '<p>حساب نمایشی: <b>' . esc_html( $fa( count( $store['users'] ) ) ) . '</b> · پزشک: <b>' . esc_html( $fa( count( $store['doctor_ids'] ) ) ) . '</b> · دوره: <b>' . esc_html( $fa( count( $store['courses'] ) ) ) . '</b></p>';
		echo '<p class="description">۵ پزشک (۴ تأییدشده، ۱ در انتظار بررسی)، ۴۰ بیمار و ۱۰۰ دوره در همه‌ی مرحله‌ها (همراه دوره‌های بسته‌شده‌ی قبلی)، نوبت‌های پایش با فشار واقعی‌نما برای نمودارها، پرونده‌ی اولیه، نسخه، امتیاز و سهم پزشک. شماره‌ها ساختگی (۰۹۹۸…) است و هیچ پیامک یا پرداختی انجام نمی‌شود. با «حذف داده‌های نمایشی» همه‌ی این حساب‌ها و دوره‌ها پاک می‌شوند.</p>';
		$url = static function ( string $op ): string {
			return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::RUN . '&op=' . $op ), self::RUN . $op );
		};
		echo '<p>';
		if ( $store['courses'] ) {
			echo '<a class="button button-primary button-large" href="' . esc_url( $url( 'rebuild' ) ) . '" onclick="return confirm(\'داده‌های نمایشی فعلی حذف و از نو ساخته شوند؟\')">ساخت دوباره</a> ';
			echo '<a class="button button-large" href="' . esc_url( $url( 'delete' ) ) . '" onclick="return confirm(\'همه‌ی حساب‌ها و دوره‌های نمایشی حذف شوند؟\')">حذف داده‌های نمایشی</a>';
		} else {
			echo '<a class="button button-primary button-large" href="' . esc_url( $url( 'create' ) ) . '">ساخت داده‌های نمایشی</a>';
		}
		echo '</p></div>';
	}

	/* ------------------------------------------------------------------ helpers */

	/** Small deterministic random (so a rebuild gives the same picture). */
	private static function rnd( int $min, int $max ): int {
		self::$seed = ( self::$seed * 1103515245 + 12345 ) & 0x7fffffff;
		return $min + ( self::$seed % ( $max - $min + 1 ) );
	}

	/** Tehran local "days ago at HH:MM" → UTC Y-m-d H:i:s. */
	private static function at( float $days_ago, string $hhmm = '' ): string {
		$tz  = new DateTimeZone( MHC_Clock::tz() );
		$now = ( new DateTimeImmutable( '@' . MHC_Clock::now() ) )->setTimezone( $tz );
		$dt  = $now->modify( '-' . (int) round( $days_ago * 1440 ) . ' minutes' );
		if ( '' !== $hhmm ) {
			list( $h, $m ) = array_map( 'intval', explode( ':', $hhmm ) );
			$dt = $dt->setTime( $h, $m );
		}
		return $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	private static function plus( string $utc, int $minutes ): string {
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( $utc . ' UTC' ) + $minutes * 60 );
	}

	/** @return array{0:string,1:string} Province code and city id for a province / city name. */
	private static function place( string $prov_name, string $city_name ): array {
		if ( class_exists( 'MNS_Locations' ) ) {
			foreach ( MNS_Locations::all_provinces() as $p ) {
				if ( ! is_array( $p ) || false === mb_strpos( (string) ( $p['name'] ?? '' ), $prov_name ) ) {
					continue;
				}
				foreach ( (array) ( $p['cities'] ?? array() ) as $c ) {
					if ( is_array( $c ) && (string) ( $c['name'] ?? '' ) === $city_name ) {
						return array( (string) $p['code'], (string) $c['id'] );
					}
				}
				$first = (array) ( ( (array) ( $p['cities'] ?? array() ) )[0] ?? array() );
				return array( (string) $p['code'], (string) ( $first['id'] ?? '' ) );
			}
		}
		return array( 'THR', '1' );
	}

	private static function audit( string $action, string $type, int $id, $before, $after, string $at, int $actor = 0 ): void {
		global $wpdb;
		$wpdb->insert(
			MHC_DB::table( 'audit' ),
			array(
				'actor_id'    => $actor,
				'action'      => $action,
				'object_type' => $type,
				'object_id'   => $id,
				'before_json' => null === $before ? null : wp_json_encode( $before, JSON_UNESCAPED_UNICODE ),
				'after_json'  => null === $after ? null : wp_json_encode( $after, JSON_UNESCAPED_UNICODE ),
				'created_at'  => $at,
			)
		);
	}

	private static function transition( int $cid, string $from, string $to, string $at, int $actor = 0 ): void {
		self::audit( 'course_transition', 'course', $cid, '' === $from ? null : array( 'status' => $from ), array( 'status' => $to ), $at, $actor );
	}

	/* ------------------------------------------------------------------ data */

	/** @return array<int,array<string,mixed>> */
	private static function doctors(): array {
		return array(
			array( 'f' => 'سارا', 'l' => 'احمدی', 'g' => 'female', 'spec' => 'قلب و عروق', 'prov' => 'تهران', 'city' => 'تهران', 'status' => 'approved', 'available' => 1, 'addr' => 'تهران، خیابان ولیعصر، ساختمان پزشکان پارس، طبقه‌ی ۳' ),
			array( 'f' => 'محمد', 'l' => 'رضایی', 'g' => 'male', 'spec' => 'داخلی', 'prov' => 'اصفهان', 'city' => 'اصفهان', 'status' => 'approved', 'available' => 1, 'addr' => 'اصفهان، خیابان چهارباغ بالا، مجتمع پزشکی سپاهان' ),
			array( 'f' => 'مریم', 'l' => 'کریمی', 'g' => 'female', 'spec' => 'نفرولوژی (کلیه)', 'prov' => 'فارس', 'city' => 'شیراز', 'status' => 'approved', 'available' => 1, 'addr' => 'شیراز، خیابان زند، کلینیک تخصصی ارم' ),
			array( 'f' => 'علی', 'l' => 'حسینی', 'g' => 'male', 'spec' => 'قلب و عروق', 'prov' => 'خراسان رضوی', 'city' => 'مشهد', 'status' => 'approved', 'available' => 0, 'addr' => 'مشهد، بلوار سجاد، ساختمان پزشکان سینا' ),
			array( 'f' => 'نرگس', 'l' => 'موسوی', 'g' => 'female', 'spec' => 'داخلی', 'prov' => 'آذربایجان شرقی', 'city' => 'تبریز', 'status' => 'pending', 'available' => 1, 'addr' => 'تبریز، خیابان امام، کوچه‌ی پزشکان' ),
		);
	}

	/**
	 * 40 patients; each with the stage of their current course, the doctor index, and the BP profile.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function patients(): array {
		return array(
			array( 'حسن', 'جعفری', 'male', '1962-04-11', 'تهران', 'تهران', 'تأمین اجتماعی', 'pending_payment', 0, 152, 94 ),
			array( 'زهرا', 'محمدی', 'female', '1970-09-02', 'اصفهان', 'اصفهان', 'سلامت ایران (خدمات درمانی)', 'pending_payment', 1, 146, 92 ),
			array( 'رضا', 'نوری', 'male', '1958-01-23', 'فارس', 'شیراز', 'تأمین اجتماعی', 'awaiting_doctor', -1, 158, 96 ),
			array( 'فاطمه', 'صادقی', 'female', '1966-06-30', 'تهران', 'تهران', 'سلامت ایران (خدمات درمانی)', 'awaiting_doctor', -1, 149, 90 ),
			array( 'مهدی', 'کاظمی', 'male', '1975-12-05', 'خراسان رضوی', 'مشهد', 'تأمین اجتماعی', 'intake', 3, 144, 93 ),
			array( 'لیلا', 'قاسمی', 'female', '1980-03-17', 'تهران', 'تهران', 'سایر', 'intake', 0, 141, 91 ),
			array( 'احمد', 'یوسفی', 'male', '1955-08-09', 'اصفهان', 'اصفهان', 'نیروهای مسلح', 'scheduling', 1, 163, 98 ),
			array( 'مریم', 'باقری', 'female', '1968-11-21', 'تهران', 'تهران', 'تأمین اجتماعی', 'monitoring', 0, 151, 95 ),
			array( 'سعید', 'رحیمی', 'male', '1972-02-14', 'فارس', 'شیراز', 'سلامت ایران (خدمات درمانی)', 'monitoring', 2, 147, 92 ),
			array( 'نسرین', 'اکبری', 'female', '1960-05-28', 'تهران', 'تهران', 'تأمین اجتماعی', 'monitoring', 0, 159, 97 ),
			array( 'جواد', 'شریفی', 'male', '1964-07-19', 'اصفهان', 'اصفهان', 'تأمین اجتماعی', 'review', 1, 155, 96 ),
			array( 'شیرین', 'ملکی', 'female', '1973-10-03', 'تهران', 'تهران', 'سلامت ایران (خدمات درمانی)', 'review', 0, 148, 93 ),
			array( 'کامران', 'فرهادی', 'male', '1959-12-30', 'فارس', 'شیراز', 'تأمین اجتماعی', 'review', 2, 166, 101 ),
			array( 'پروین', 'عباسی', 'female', '1957-03-08', 'تهران', 'تهران', 'سلامت ایران (خدمات درمانی)', 'prescribed', 0, 157, 95 ),
			array( 'بهرام', 'زمانی', 'male', '1969-09-25', 'اصفهان', 'اصفهان', 'تأمین اجتماعی', 'prescribed', 1, 150, 94 ),
			array( 'سمیه', 'نجفی', 'female', '1976-01-12', 'فارس', 'شیراز', 'سایر', 'review_after', 2, 145, 92 ),
			array( 'مجید', 'طاهری', 'male', '1961-06-06', 'تهران', 'تهران', 'تأمین اجتماعی', 'awaiting_result', 0, 168, 102 ),
			array( 'اعظم', 'رستمی', 'female', '1963-04-01', 'اصفهان', 'اصفهان', 'سلامت ایران (خدمات درمانی)', 'closed', 1, 154, 96, 'controlled' ),
			array( 'یوسف', 'خلیلی', 'male', '1956-11-16', 'تهران', 'تهران', 'تأمین اجتماعی', 'closed', 0, 161, 99, 'not_controlled' ),
			array( 'منیژه', 'سلیمانی', 'female', '1971-08-22', 'خراسان رضوی', 'مشهد', 'سلامت ایران (خدمات درمانی)', 'closed', 3, 149, 93, 'controlled' ),
			array( 'محسن', 'عسگری', 'male', '1967-02-19', 'تهران', 'تهران', 'تأمین اجتماعی', 'pending_payment', 0, 150, 93 ),
			array( 'فرشته', 'امینی', 'female', '1974-05-07', 'فارس', 'شیراز', 'سلامت ایران (خدمات درمانی)', 'awaiting_doctor', -1, 147, 91 ),
			array( 'داوود', 'حیدری', 'male', '1954-10-13', 'اصفهان', 'اصفهان', 'صنعت نفت', 'intake', 1, 162, 99 ),
			array( 'ناهید', 'پورمحمدی', 'female', '1965-12-24', 'تهران', 'تهران', 'تأمین اجتماعی', 'scheduling', 0, 153, 94 ),
			array( 'عباس', 'مرادی', 'male', '1960-03-03', 'خراسان رضوی', 'مشهد', 'تأمین اجتماعی', 'monitoring', 3, 158, 97 ),
			array( 'سیمین', 'فتحی', 'female', '1969-07-15', 'فارس', 'شیراز', 'سایر', 'monitoring', 2, 146, 92 ),
			array( 'هادی', 'نصیری', 'male', '1978-01-28', 'تهران', 'تهران', 'نیروهای مسلح', 'monitoring', 0, 143, 92 ),
			array( 'گلناز', 'رضوی', 'female', '1972-09-09', 'اصفهان', 'اصفهان', 'سلامت ایران (خدمات درمانی)', 'review', 1, 152, 95 ),
			array( 'منصور', 'کرمی', 'male', '1957-06-21', 'تهران', 'تهران', 'تأمین اجتماعی', 'review', 0, 165, 100 ),
			array( 'طاهره', 'بهرامی', 'female', '1961-11-02', 'فارس', 'شیراز', 'سلامت ایران (خدمات درمانی)', 'prescribed', 2, 156, 96 ),
			array( 'کیوان', 'شجاعی', 'male', '1970-04-26', 'خراسان رضوی', 'مشهد', 'تأمین اجتماعی', 'prescribed', 3, 149, 94 ),
			array( 'رویا', 'منصوری', 'female', '1977-08-11', 'تهران', 'تهران', 'سایر', 'prescribed', 0, 144, 90 ),
			array( 'غلامرضا', 'اسدی', 'male', '1953-12-18', 'اصفهان', 'اصفهان', 'کمیته امداد امام خمینی', 'review_after', 1, 160, 98 ),
			array( 'مینا', 'جلالی', 'female', '1966-02-05', 'تهران', 'تهران', 'تأمین اجتماعی', 'review_after', 0, 151, 93 ),
			array( 'اکبر', 'نیک‌نام', 'male', '1958-05-30', 'فارس', 'شیراز', 'تأمین اجتماعی', 'awaiting_result', 2, 167, 103 ),
			array( 'شهلا', 'قربانی', 'female', '1962-10-20', 'خراسان رضوی', 'مشهد', 'سلامت ایران (خدمات درمانی)', 'closed', 3, 155, 95, 'controlled' ),
			array( 'بهزاد', 'افشار', 'male', '1973-03-12', 'تهران', 'تهران', 'تأمین اجتماعی', 'closed', 0, 157, 97, 'not_controlled' ),
			array( 'ژیلا', 'وحیدی', 'female', '1968-07-04', 'اصفهان', 'اصفهان', 'سلامت ایران (خدمات درمانی)', 'closed', 1, 148, 92, 'controlled' ),
			array( 'فریدون', 'صالحی', 'male', '1955-09-27', 'فارس', 'شیراز', 'تأمین اجتماعی', 'monitoring', 2, 161, 99 ),
			array( 'معصومه', 'کیانی', 'female', '1979-01-09', 'تهران', 'تهران', 'سایر', 'pending_payment', 0, 142, 90 ),
		);
	}

	/* ------------------------------------------------------------------ create */

	private static function create_all(): void {
		if ( self::store()['courses'] ) {
			return;
		}
		self::$seed = 7;
		global $wpdb;
		$price   = (int) MHC_Settings::get( 'price' );
		$price   = $price > 0 ? $price : 1500000;
		$share   = max( 0, min( 100, (int) MHC_Settings::get( 'doctor_share_percent' ) ) );
		$share   = $share > 0 ? $share : 40;
		$admin   = get_current_user_id();
		$users   = array();
		$courses = array();
		$doc_ids = array();
		$doc_uid = array();

		/* Doctors */
		$dt = MHC_DB::table( 'doctors' );
		foreach ( self::doctors() as $i => $d ) {
			$n   = $i + 1;
			$uid = self::ensure_user( 'mhc_demo_d' . $n, $d['f'], $d['l'], sprintf( '0998100%04d', $n ), 'doctor', $d['g'] );
			$users[] = $uid;
			list( $pc, $cid ) = self::place( $d['prov'], $d['city'] );
			$created = self::at( 60 - $i * 6, '10:30' );
			$wpdb->delete( $dt, array( 'user_id' => $uid ), array( '%d' ) );
			$wpdb->insert(
				$dt,
				array(
					'club'        => 'bp',
					'user_id'     => $uid,
					'status'      => $d['status'],
					'first_name'  => $d['f'],
					'last_name'   => $d['l'],
					'national_id' => sprintf( '00%08d', 12345670 + $n ),
					'mc_number'   => (string) ( 81200 + $n * 137 ),
					'specialty'   => $d['spec'],
					'province'    => $pc,
					'city_id'     => $cid,
					'address'     => $d['addr'],
					'files'       => '{}',
					'available'   => (int) $d['available'],
					'invite_code' => 'DR-DEMO' . $n,
					'reviewed_by' => 'approved' === $d['status'] ? $admin : null,
					'reviewed_at' => 'approved' === $d['status'] ? self::at( 58 - $i * 6, '12:00' ) : null,
					'created_at'  => $created,
					'updated_at'  => $created,
				)
			);
			$doc_ids[] = (int) $wpdb->insert_id;
			if ( 'approved' === $d['status'] ) {
				( new WP_User( $uid ) )->add_role( MHC_Roles::ROLE_DOCTOR );
			}
			$doc_uid[] = $uid;
		}

		/* Patients and courses */
		$pt  = MHC_DB::table( 'patients' );
		$ct  = MHC_DB::table( 'courses' );
		$rxn = 0;
		foreach ( self::patients() as $i => $p ) {
			$n = $i + 1;
			list( $first, $last, $gender, $birth, $prov, $city, $ins, $stage, $di, $sys, $dia ) = $p;
			$result = (string) ( $p[11] ?? '' );
			$uid    = self::ensure_user( 'mhc_demo_p' . $n, $first, $last, sprintf( '0998200%04d', $n ), 'patient', $gender );
			$users[] = $uid;
			list( $pc, $cid_city ) = self::place( $prov, $city );
			$joined = self::at( 50 - $n, '09:00' );
			$wpdb->delete( $pt, array( 'user_id' => $uid ), array( '%d' ) );
			$wpdb->insert(
				$pt,
				array(
					'club'            => 'bp',
					'user_id'         => $uid,
					'first_name'      => $first,
					'last_name'       => $last,
					'national_id'     => sprintf( '01%08d', 23456700 + $n ),
					'birth_date'      => $birth,
					'gender'          => $gender,
					'province'        => $pc,
					'city_id'         => $cid_city,
					'insurance_base'  => $ins,
					'insurance_no'    => (string) ( 4400000 + $n * 911 ),
					'insurance_extra' => 0 === $n % 3 ? 'بیمه دی' : ( 1 === $n % 4 ? 'بیمه آسیا' : '' ),
					'consent_version' => (string) MHC_Settings::get( 'rules_version' ),
					'consent_at'      => $joined,
					'created_at'      => $joined,
					'updated_at'      => $joined,
				)
			);

			$doctor_id  = $di >= 0 ? $doc_ids[ $di ] : 0;
			$doctor_uid = $di >= 0 ? $doc_uid[ $di ] : 0;
			$number     = 1;

			// Earlier closed courses (1, 2, 3, 0 by turns → 60 in all, 100 with the current ones): history on the
			// patient page, the doctor profile and the reports.
			$hist = array( 1, 2, 3, 0 )[ ( $n - 1 ) % 4 ];
			$hdi  = ( $di >= 0 && 'approved' === self::doctors()[ $di ]['status'] ) ? $di : $n % 4;
			for ( $k = $hist; $k >= 1; $k-- ) {
				$courses[] = self::make_course( $uid, $doc_ids[ $hdi ], $doc_uid[ $hdi ], $number, 'closed', $sys + 4 * $k, $dia + 2 * $k, 0 === ( $n + $k ) % 3 ? 'not_controlled' : 'controlled', 30 + 38 * $k + ( $n % 5 ), $price, $share, $rxn );
				++$number;
			}
			$courses[] = self::make_course( $uid, $doctor_id, $doctor_uid, $number, $stage, $sys, $dia, $result, self::stage_age( $stage, $n ), $price, $share, $rxn );
		}

		self::save(
			array(
				'users'      => $users,
				'courses'    => array_values( array_filter( $courses ) ),
				'doctor_ids' => $doc_ids,
			)
		);
	}

	/** How many days ago the course was opened, by stage (later stages started earlier). */
	private static function stage_age( string $stage, int $n ): float {
		$base = array(
			'pending_payment' => 0.3,
			'awaiting_doctor' => 1.6,
			'intake'          => 1.2,
			'scheduling'      => 1.5,
			'monitoring'      => 3.0,
			'review'          => 4.5,
			'prescribed'      => 7.0,
			'review_after'    => 13.0,
			'awaiting_result' => 9.0,
			'closed'          => 20.0,
		);
		return ( $base[ $stage ] ?? 2 ) + ( $n % 3 ) * 0.4;
	}

	/**
	 * One course with everything its stage implies.
	 */
	private static function make_course( int $uid, int $doctor_id, int $doctor_uid, int $number, string $stage, int $sys, int $dia, string $result, float $age, int $price, int $share, int &$rxn ): int {
		global $wpdb;
		$order = array( 'pending_payment', 'awaiting_doctor', 'intake', 'scheduling', 'monitoring', 'review', 'prescribed', 'review_after', 'awaiting_result', 'closed' );
		$rank  = array_flip( $order );
		$at    = static function ( string $s ) use ( $rank, $stage ): bool {
			return $rank[ $stage ] >= $rank[ $s ];
		};
		$paid    = 'pending_payment' !== $stage;
		$created = self::at( $age );
		$paid_at = $paid ? self::plus( $created, 18 ) : null;
		$t       = $created;

		$wpdb->insert(
			MHC_DB::table( 'courses' ),
			array(
				'club'            => 'bp',
				'number'          => $number,
				'patient_user_id' => $uid,
				'doctor_id'       => $doctor_id > 0 && ( 'awaiting_doctor' !== $stage ) ? $doctor_id : null,
				'source'          => $doctor_id > 0 && 0 === $uid % 2 ? 'link' : 'auto',
				'status'          => $stage,
				'price'           => $price,
				'paid_amount'     => $paid ? $price : 0,
				'wallet_amount'   => 0,
				'paid_at'         => $paid_at,
				'start_hour'      => $at( 'monitoring' ) ? '07:00' : '',
				'created_at'      => $created,
				'updated_at'      => $created,
			)
		);
		$cid = (int) $wpdb->insert_id;
		if ( $cid <= 0 ) {
			return 0;
		}
		self::transition( $cid, '', 'pending_payment', $created, $uid );
		if ( ! $paid ) {
			return $cid;
		}

		/* Payment */
		$wpdb->insert(
			MHC_DB::table( 'payments' ),
			array(
				'club'       => 'bp',
				'course_id'  => $cid,
				'user_id'    => $uid,
				'amount'     => $price,
				'gateway'    => 'demo',
				'authority'  => 'DEMO' . $cid,
				'ref_id'     => (string) ( 7300000 + $cid ),
				'status'     => 'paid',
				'raw'        => '{}',
				'created_at' => $paid_at,
				'updated_at' => $paid_at,
			)
		);
		self::transition( $cid, 'pending_payment', 'awaiting_doctor', $paid_at, $uid );
		if ( 'awaiting_doctor' === $stage || $doctor_id <= 0 ) {
			return $cid;
		}
		$t = self::plus( $paid_at, 25 );
		self::audit( 'course_assigned', 'course', $cid, null, array( 'doctor_id' => $doctor_id ), $t );
		self::transition( $cid, 'awaiting_doctor', 'intake', $t );
		if ( 'intake' === $stage ) {
			return $cid;
		}

		/* Intake */
		$t = self::plus( $t, 95 );
		self::intake( $cid, $uid, $sys, $t );
		self::transition( $cid, 'intake', 'scheduling', $t, $uid );
		if ( 'scheduling' === $stage ) {
			return $cid;
		}

		/* Round 1: 2 days × 4 readings from the start day at 07:00 */
		$start_days_ago = 'monitoring' === $stage ? $uid % 2 : (int) floor( max( 0.2, $age - 0.6 ) );
		$r1_start       = self::at( $start_days_ago, '07:00' );
		self::audit( 'schedule_started', 'course', $cid, null, array( 'round' => '1' ), self::plus( $t, 30 ), $uid );
		self::transition( $cid, 'scheduling', 'monitoring', self::plus( $t, 30 ), $uid );
		$r1_end = self::round_slots( $cid, '1', $r1_start, array( array( 0, 1, 2, 3 ), array( 0, 1, 2, 3 ) ), $sys, $dia, 'monitoring' === $stage );
		if ( 'monitoring' === $stage ) {
			return $cid;
		}
		self::transition( $cid, 'monitoring', 'review', $r1_end );
		if ( 'review' === $stage ) {
			return $cid;
		}

		/* Doctor's decision */
		$dec_at = self::plus( $r1_end, 300 );
		if ( 'awaiting_result' === $stage ) {
			$wpdb->update(
				MHC_DB::table( 'courses' ),
				array(
					'decision'       => 'in_person',
					'doctor_message' => 'فشار شما در چند نوبت بالای ۱۶۰ بوده است. لطفاً این هفته برای معاینه‌ی حضوری و نوار قلب مراجعه کنید.',
					'decided_at'     => $dec_at,
				),
				array( 'id' => $cid )
			);
			self::transition( $cid, 'review', 'awaiting_result', $dec_at, $doctor_uid );
			return $cid;
		}

		/* Prescription */
		++$rxn;
		self::prescription( $cid, $doctor_uid, $sys, $dec_at, $rxn );
		$wpdb->update(
			MHC_DB::table( 'courses' ),
			array(
				'decision'       => 'rx',
				'doctor_message' => 'داروها را از فردا صبح شروع کنید و بعد از چند روز دوباره فشارتان را طبق برنامه ثبت کنید.',
				'decided_at'     => $dec_at,
			),
			array( 'id' => $cid )
		);
		self::audit( 'rx_created', 'course', $cid, null, null, $dec_at, $doctor_uid );
		self::transition( $cid, 'review', 'prescribed', $dec_at, $doctor_uid );
		if ( 'prescribed' === $stage ) {
			return $cid;
		}

		/* Round 2 after the medicine: lower readings (well controlled or only a little better). */
		$drop     = 'not_controlled' === $result ? 6 : 19;
		$r2_start = self::plus( self::at( (int) floor( $age - 4 ), '07:00' ), 0 );
		if ( strtotime( $r2_start . ' UTC' ) <= strtotime( $dec_at . ' UTC' ) ) {
			$r2_start = self::plus( $dec_at, 3 * 1440 );
		}
		self::audit( 'followup_started', 'course', $cid, null, array( 'round' => '2' ), self::plus( $r2_start, -600 ), $uid );
		self::transition( $cid, 'prescribed', 'monitoring', self::plus( $r2_start, -600 ), $uid );
		$r2_end = self::round_slots( $cid, '2', $r2_start, MHC_Slots::round2_pattern(), $sys - $drop, $dia - (int) round( $drop * 0.6 ), false );
		self::transition( $cid, 'monitoring', 'review_after', $r2_end );
		if ( 'review_after' === $stage ) {
			return $cid;
		}

		/* Closed: result, rating, doctor's share paid */
		$closed = self::plus( $r2_end, 600 );
		$notes  = array(
			'controlled'     => 'فشار با داروی فعلی کنترل شده است؛ ادامه‌ی دارو و پایش ماهانه.',
			'not_controlled' => 'فشار هنوز بالاست؛ دوز دارو افزایش یافت و ویزیت حضوری توصیه شد.',
			'in_person'      => 'برای بررسی بیشتر به مطب ارجاع شد.',
		);
		$result = '' !== $result ? $result : 'controlled';
		$wpdb->update(
			MHC_DB::table( 'courses' ),
			array(
				'result'      => $result,
				'result_note' => $notes[ $result ] ?? '',
				'closed_at'   => $closed,
				'updated_at'  => $closed,
			),
			array( 'id' => $cid )
		);
		self::transition( $cid, 'review_after', 'awaiting_result', self::plus( $r2_end, 240 ), $doctor_uid );
		self::transition( $cid, 'awaiting_result', 'closed', $closed );
		self::audit( 'course_closed', 'course', $cid, null, array( 'result' => $result ), $closed );

		$wpdb->insert(
			MHC_DB::table( 'earnings' ),
			array(
				'club'       => 'bp',
				'course_id'  => $cid,
				'doctor_id'  => $doctor_id,
				'amount'     => (int) round( $price * $share / 100 ),
				'status'     => 'paid',
				'paid_at'    => self::plus( $closed, 5 ),
				'wallet_ref' => 'DEMO-' . $cid,
				'created_at' => $closed,
				'updated_at' => $closed,
			)
		);
		self::audit( 'earning_paid', 'course', $cid, null, null, self::plus( $closed, 5 ) );

		$good = 'controlled' === $result;
		$wpdb->insert(
			MHC_DB::table( 'ratings' ),
			array(
				'club'            => 'bp',
				'course_id'       => $cid,
				'doctor_id'       => $doctor_id,
				'patient_user_id' => $uid,
				'speed'           => $good ? 5 : 4,
				'clarity'         => $good ? 5 : 4,
				'satisfaction'    => $good ? 5 : 3,
				'comment'         => $good ? 'پیگیری خیلی خوب بود و توضیح دارو کامل بود.' : 'پاسخ سریع بود ولی هنوز فشارم کامل پایین نیامده.',
				'created_at'      => self::plus( $closed, 180 ),
				'updated_at'      => self::plus( $closed, 180 ),
			)
		);
		self::audit( 'rating_submitted', 'course', $cid, null, null, self::plus( $closed, 180 ), $uid );
		return $cid;
	}

	private static function intake( int $cid, int $uid, int $sys, string $at ): void {
		$h   = self::rnd( 156, 182 );
		$w   = self::rnd( 62, 98 );
		$bmi = round( $w / ( ( $h / 100 ) ** 2 ), 1 );
		$pat = MHC_Patients::row_for_user( $uid ) ?: array();
		$age = ! empty( $pat['birth_date'] ) ? (int) floor( ( MHC_Clock::now() - (int) strtotime( (string) $pat['birth_date'] ) ) / ( 365.25 * DAY_IN_SECONDS ) ) : null;
		$on  = $sys >= 150;
		$data = array(
			'height_cm'       => $h,
			'weight_kg'       => $w,
			'bmi'             => $bmi,
			'age'             => $age,
			'gender'          => (string) ( $pat['gender'] ?? '' ),
			'hx_diagnosed'    => 1,
			'hx_since'        => $on ? '3-5' : '1-3',
			'hx_on_meds'      => $on ? 1 : 0,
			'hx_hospitalized' => $sys >= 165 ? 1 : 0,
			'conditions'      => $sys >= 160 ? array( 'diabetes', 'lipid' ) : ( $sys >= 150 ? array( 'lipid' ) : array() ),
			'meds'            => $on ? array( array( 'name' => 'لوزارتان', 'dose' => '۲۵ میلی‌گرم', 'freq' => 'روزی ۱ بار', 'when' => 'صبح' ) ) : array(),
			'symptoms'        => $sys >= 155 ? array( 'headache', 'dizzy' ) : array( 'none' ),
			'symptom_other'   => '',
			'notes'           => $sys >= 160 ? 'صبح‌ها سردرد پشت سر دارم و گاهی تاری دید.' : '',
		);
		global $wpdb;
		$wpdb->insert(
			MHC_DB::table( 'intakes' ),
			array(
				'club'         => 'bp',
				'course_id'    => $cid,
				'data'         => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ),
				'submitted_at' => $at,
				'created_at'   => $at,
				'updated_at'   => $at,
			)
		);
		self::audit( 'intake_submitted', 'course', $cid, null, array( 'user_id' => $uid ), $at, $uid );
	}

	private static function prescription( int $cid, int $doctor_uid, int $sys, string $at, int $n ): void {
		$items = array(
			array( 'name_en' => 'Losartan', 'name_fa' => 'لوزارتان', 'dose' => $sys >= 155 ? '50 mg' : '25 mg', 'route' => 'oral', 'freq' => '1d', 'time' => 'morning', 'duration' => '۳۰ روز', 'note' => '' ),
		);
		if ( $sys >= 155 ) {
			$items[] = array( 'name_en' => 'Amlodipine', 'name_fa' => 'آملودیپین', 'dose' => '5 mg', 'route' => 'oral', 'freq' => '1d', 'time' => 'night', 'duration' => '۳۰ روز', 'note' => 'در صورت ورم مچ پا اطلاع دهید' );
		}
		if ( $sys >= 162 ) {
			$items[] = array( 'name_en' => 'Hydrochlorothiazide', 'name_fa' => 'هیدروکلروتیازید', 'dose' => '12.5 mg', 'route' => 'oral', 'freq' => '1d', 'time' => 'morning', 'duration' => '۳۰ روز', 'note' => '' );
		}
		global $wpdb;
		$wpdb->insert(
			MHC_DB::table( 'prescriptions' ),
			array(
				'club'          => 'bp',
				'course_id'     => $cid,
				'number'        => sprintf( 'MDY-DEMO-%04d', $n ),
				'items'         => wp_json_encode( $items, JSON_UNESCAPED_UNICODE ),
				'tracking_code' => (string) ( 5520000 + $n * 73 ),
				'valid_until'   => gmdate( 'Y-m-d', (int) strtotime( $at . ' UTC' ) + 30 * DAY_IN_SECONDS ),
				'message'       => 'داروها را هر روز سر یک ساعت مصرف کنید و نمک غذا را کم کنید.',
				'created_by'    => $doctor_uid,
				'created_at'    => $at,
				'updated_at'    => $at,
			)
		);
	}

	/**
	 * Slots of one round, with readings for those already due. Returns the UTC time of the last slot.
	 *
	 * @param array<int,int[]> $pattern Per day, the reading indexes taken that day.
	 */
	private static function round_slots( int $cid, string $round, string $start_utc, array $pattern, int $sys, int $dia, bool $live ): string {
		global $wpdb;
		$table   = MHC_DB::table( 'slots' );
		$offsets = MHC_Slots::offsets();
		$win     = MHC_Slots::window_minutes();
		$now     = MHC_Clock::now();
		$last    = $start_utc;
		$states  = array( array( 'after_sleep' ), array( 'rest' ), array( 'after_meal' ), array( 'rest' ) );
		foreach ( $pattern as $d => $idxs ) {
			foreach ( $idxs as $idx ) {
				$due    = self::plus( $start_utc, $d * 1440 + (int) ( $offsets[ $idx ] ?? 0 ) * 60 );
				$closes = self::plus( $due, $win );
				$due_ts = (int) strtotime( $due . ' UTC' );
				$last   = $due;
				$row    = array(
					'club'       => 'bp',
					'course_id'  => $cid,
					'round'      => $round,
					'day'        => $d + 1,
					'idx'        => $idx,
					'due_at'     => $due,
					'closes_at'  => $closes,
					'status'     => 'waiting',
					'created_at' => $start_utc,
					'updated_at' => $start_utc,
				);
				if ( $live && $due_ts > $now ) {
					$row['status'] = $due_ts - $now < 3 * HOUR_IN_SECONDS ? 'open' : 'waiting';
				} elseif ( 0 === self::rnd( 0, 11 ) ) {
					$row['status'] = 'missed';
				} else {
					// Morning readings run higher; the right arm a little higher than the left.
					$m   = 0 === $idx ? 6 : ( 3 === $idx ? -3 : 0 );
					$rs  = $sys + $m + self::rnd( -7, 7 );
					$rd  = $dia + (int) round( $m / 2 ) + self::rnd( -5, 5 );
					$row = array_merge(
						$row,
						array(
							'status'      => 'recorded',
							'recorded_at' => self::plus( $due, self::rnd( 2, 25 ) ),
							'r_sys'       => $rs,
							'r_dia'       => $rd,
							'l_sys'       => $rs - self::rnd( 2, 7 ),
							'l_dia'       => $rd - self::rnd( 0, 4 ),
							'pulse'       => self::rnd( 64, 92 ),
							'states'      => wp_json_encode( '2' === $round && 0 === $idx ? array( 'med_taken', 'after_sleep' ) : ( $states[ $idx ] ?? array( 'rest' ) ), JSON_UNESCAPED_UNICODE ),
							'symptoms'    => wp_json_encode( $rs >= 165 ? array( 'headache' ) : array( 'none' ), JSON_UNESCAPED_UNICODE ),
							'note'        => $rs >= 170 ? 'کمی سردرد داشتم.' : '',
						)
					);
				}
				$wpdb->insert( $table, $row );
			}
		}
		return self::plus( $last, $win );
	}

	/* ------------------------------------------------------------------ delete */

	private static function delete_all(): void {
		$store = self::store();
		global $wpdb;
		$uids = $store['users'];
		foreach ( array_merge( array( 'mhc_demo_doc', 'mhc_demo_pat' ), self::logins() ) as $login ) {
			$u = get_user_by( 'login', $login );
			if ( $u ) {
				$uids[] = (int) $u->ID;
			}
		}
		$uids = array_values( array_unique( array_filter( $uids ) ) );
		$ct   = MHC_DB::table( 'courses' );
		$cids = $store['courses'];
		if ( $uids ) {
			$in   = implode( ',', array_map( 'intval', $uids ) );
			$cids = array_merge( $cids, array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$ct} WHERE patient_user_id IN ({$in})" ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$cids = array_values( array_unique( array_filter( $cids ) ) );
		if ( $cids ) {
			$ids = implode( ',', array_map( 'intval', $cids ) );
			foreach ( array( 'slots', 'intakes', 'prescriptions', 'payments', 'ratings', 'earnings' ) as $short ) {
				$t = MHC_DB::table( $short );
				$wpdb->query( "DELETE FROM {$t} WHERE course_id IN ({$ids})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			$at = MHC_DB::table( 'audit' );
			$wpdb->query( "DELETE FROM {$at} WHERE object_type = 'course' AND object_id IN ({$ids})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DELETE FROM {$ct} WHERE id IN ({$ids})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$dt   = MHC_DB::table( 'doctors' );
		$dids = $store['doctor_ids'];
		if ( $uids ) {
			$in   = implode( ',', array_map( 'intval', $uids ) );
			$dids = array_merge( $dids, array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$dt} WHERE user_id IN ({$in})" ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$dids = array_values( array_unique( array_filter( $dids ) ) );
		if ( $dids ) {
			$ids = implode( ',', array_map( 'intval', $dids ) );
			$wpdb->query( "DELETE FROM {$dt} WHERE id IN ({$ids})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$it = MHC_DB::table( 'invites' );
			$wpdb->query( "DELETE FROM {$it} WHERE doctor_id IN ({$ids})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$pt = MHC_DB::table( 'patients' );
		foreach ( $uids as $uid ) {
			$wpdb->delete( $pt, array( 'user_id' => $uid ), array( '%d' ) );
			if ( get_user_meta( $uid, self::META, true ) ) {
				wp_delete_user( $uid );
			}
		}
		delete_option( self::OPT );
	}

	/** @return string[] */
	private static function logins(): array {
		$out = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$out[] = 'mhc_demo_d' . $i;
		}
		for ( $i = 1; $i <= 40; $i++ ) {
			$out[] = 'mhc_demo_p' . $i;
		}
		return $out;
	}

	private static function ensure_user( string $login, string $first, string $last, string $phone, string $kind, string $gender ): int {
		$existing = get_user_by( 'login', $login );
		if ( $existing ) {
			$uid = (int) $existing->ID;
		} else {
			$uid = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_pass'    => wp_generate_password( 20 ),
					'user_email'   => $login . '@demo.medyar.local',
					'first_name'   => $first,
					'last_name'    => $last,
					'display_name' => trim( ( 'doctor' === $kind ? 'دکتر ' : '' ) . $first . ' ' . $last ),
					'role'         => 'subscriber',
				)
			);
			if ( is_wp_error( $uid ) ) {
				throw new RuntimeException( $uid->get_error_message() );
			}
			$uid = (int) $uid;
		}
		update_user_meta( $uid, self::META, $kind );
		update_user_meta( $uid, 'billing_phone', $phone );
		update_user_meta( $uid, 'digits_phone', $phone );
		update_user_meta( $uid, 'gender', $gender );
		return $uid;
	}
}
