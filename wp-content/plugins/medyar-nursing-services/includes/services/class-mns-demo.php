<?php
/**
 * Demo data for showing the project («داده‌های نمایشی»): nurses, patients and 250 orders in every situation,
 * created and removed from one admin page, plus a one-click way into a demo account and back.
 *
 * Development hosts only. Demo accounts carry the user meta `mns_demo_user`; their phone numbers are not real
 * (0998/0999) and no text message is ever sent to them.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Demo {

	public const PAGE     = 'mns-demo';
	public const META     = 'mns_demo_user';
	public const NURSES   = 47; // 40 working, 5 waiting for review, 2 suspended.
	public const PATIENTS = 30;
	public const ORDERS   = 250;

	private const RUN    = 'mns_demo_run';
	private const WEEK   = 'mns_demo_week';
	private const RESET  = 'mns_demo_reset_checklist';
	private const LOGIN  = 'mns_demo_login';
	private const BACK   = 'mns_demo_back';
	private const COOKIE = 'mns_demo_return';
	private const CLEAN  = 'mns_demo_old_files_removed';

	/** Status => array( how many, first day offset, last day offset ). Together ORDERS. */
	private const PLAN = array(
		'submitted'     => array( 26, 1, 12 ),
		'assigned'      => array( 46, 0, 14 ),
		'in_progress'   => array( 7, 0, 0 ),
		'service_ended' => array( 6, -1, 0 ),
		'needs_review'  => array( 8, -12, -1 ),
		'invoiced'      => array( 24, -20, -1 ),
		'paid'          => array( 28, -30, -1 ),
		'completed'     => array( 80, -75, -2 ),
		'cancelled'     => array( 25, -40, 6 ),
	);

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 100 );
		add_action( 'admin_post_' . self::RUN, array( __CLASS__, 'handle_run' ) );
		add_action( 'admin_post_' . self::WEEK, array( __CLASS__, 'handle_week' ) );
		add_action( 'admin_post_' . self::RESET, array( __CLASS__, 'handle_reset_checklist' ) );
		add_action( 'admin_post_' . self::LOGIN, array( __CLASS__, 'handle_login' ) );
		add_action( 'admin_post_' . self::BACK, array( __CLASS__, 'handle_back' ) );
		add_action( 'admin_post_nopriv_' . self::BACK, array( __CLASS__, 'handle_back' ) );
		add_action( 'wp_footer', array( __CLASS__, 'return_bar' ), 98 );
		add_action( 'admin_footer', array( __CLASS__, 'return_bar' ), 98 );
		add_action( 'admin_init', array( __CLASS__, 'remove_old_files' ) );
	}

	public static function host_allowed(): bool {
		return class_exists( 'MNS_Test_Clock', true ) && MNS_Test_Clock::host_allowed();
	}

	/** The made-up numbers of demo accounts. */
	public static function is_demo_phone( string $phone ): bool {
		$digits = preg_replace( '/\D+/', '', $phone );
		return (bool) preg_match( '/^(?:0|98)?99[89]\d{7}$/', (string) $digits );
	}

	/* ------------------------------------------------------------- counting */

	/** @return array<int,int> */
	private static function user_ids( string $kind ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ORDER BY user_id ASC", self::META, $kind ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/** @return array{nurses:int,patients:int,orders:int} */
	public static function counts(): array {
		global $wpdb;
		return array(
			'nurses'   => count( self::user_ids( 'nurse' ) ),
			'patients' => count( self::user_ids( 'patient' ) ),
			'orders'   => (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM ' . MNS_DB::table( 'orders' ) . " WHERE account_user_id IN (SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = 'patient')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					self::META
				)
			),
		);
	}

	/* ------------------------------------------------------------- creating */

	/**
	 * One slice of the work, short enough for a single request.
	 *
	 * @return bool True when everything exists.
	 */
	public static function create_step(): bool {
		$have = self::counts();
		if ( $have['nurses'] < self::NURSES ) {
			self::create_nurses( 12 );
			return false;
		}
		if ( $have['patients'] < self::PATIENTS ) {
			self::make_patients( self::PATIENTS - $have['patients'] );
			return false;
		}
		if ( $have['orders'] < self::ORDERS ) {
			self::create_orders( 50 );
			return false;
		}
		self::add_surveys();
		self::add_releases();
		return true;
	}

	private static function create_nurses( int $batch ): void {
		$city = (int) MNS_Locations::city_id( 'THR', 'تهران' );
		if ( ! $city ) {
			throw MNS_Error::server( 'شهر تهران یافت نشد.' );
		}
		$taken = self::taken_indexes( 'mns_demo_n_' );
		for ( $idx = 1, $made = 0; $idx <= self::NURSES && $made < $batch; $idx++ ) {
			if ( ! isset( $taken[ $idx ] ) ) {
				self::make_nurse( $idx, $city );
				$made++;
			}
		}
	}

	/** @return array<int,bool> Index => true for logins that already exist. */
	private static function taken_indexes( string $prefix ): array {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT user_login FROM {$wpdb->users} WHERE user_login LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $login ) {
			$out[ (int) substr( (string) $login, strlen( $prefix ) ) ] = true;
		}
		return $out;
	}

	/**
	 * A different full name for every index: the first name walks its list, and each round of that list moves the
	 * family name on, so no pair repeats.
	 */
	private static function full_name( int $idx, bool $female ): array {
		$firsts = $female ? self::female_first() : self::male_first();
		$lasts  = self::last_names();
		$round  = intdiv( $idx, count( $firsts ) );
		return array( $firsts[ $idx % count( $firsts ) ], $lasts[ ( $idx + $round * 7 + ( $female ? 0 : 13 ) ) % count( $lasts ) ] );
	}

	private static function new_user( string $login, string $phone, string $first, string $last, string $kind ): int {
		$uid = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'user_email'   => $login . '@demo.invalid',
				'display_name' => $first . ' ' . $last,
				'first_name'   => $first,
				'last_name'    => $last,
				'role'         => 'subscriber',
			)
		);
		if ( is_wp_error( $uid ) ) {
			throw MNS_Error::server( $uid->get_error_message() );
		}
		$uid = (int) $uid;
		update_user_meta( $uid, self::META, $kind );
		update_user_meta( $uid, 'mobile', $phone );
		update_user_meta( $uid, 'billing_phone', $phone );
		return $uid;
	}

	private static function make_nurse( int $idx, int $city_id ): void {
		global $wpdb;
		mt_srand( 7000 + $idx );
		$female             = ( $idx % 5 ) !== 0; // four of five are women.
		list( $first, $last ) = self::full_name( $idx, $female );
		$status             = $idx <= 40 ? 'approved' : ( $idx <= 45 ? 'pending' : 'suspended' );
		$uid                = self::new_user( sprintf( 'mns_demo_n_%03d', $idx ), '0999' . str_pad( (string) ( 1000000 + $idx ), 7, '0', STR_PAD_LEFT ), $first, $last, 'nurse' );
		if ( 'pending' !== $status ) {
			( new WP_User( $uid ) )->add_role( MNS_Roles::ROLE_NURSE );
		}
		$wpdb->insert(
			MNS_DB::table( 'nurses' ),
			array(
				'user_id'       => $uid,
				'status'        => $status,
				'gender'        => $female ? 'female' : 'male',
				'national_id'   => self::national_id( 800000000 + $idx * 7919 ),
				'license_no'    => (string) ( 100000 + mt_rand( 0, 899999 ) ),
				'qualification' => self::pick( array( 'bsc', 'bsc', 'bsc', 'msc', 'associate' ) ),
				'experience'    => self::pick( array( '1-3', '3-5', '5-10', '10+' ) ),
				'workplace'     => self::pick( array( 'بیمارستان شریعتی', 'بیمارستان امام خمینی', 'بیمارستان لقمان', 'بیمارستان میلاد', 'بیمارستان مدرس', 'بیمارستان رسول اکرم', 'درمانگاه شبانه‌روزی ولیعصر', 'مرکز مراقبت در منزل مهر' ) ),
				'about'         => self::pick( array( 'آماده‌ی ارائه‌ی خدمات پرستاری در منزل با رعایت کامل اصول بهداشتی.', 'سابقه‌ی کار در بخش‌های ویژه و مراقبت از سالمندان.', 'تخصص در پانسمان و مراقبت از زخم.', 'تجربه‌ی تزریقات و سرم‌درمانی در منزل.' ) ),
				'accepting'     => 1,
				'applied_at'    => gmdate( 'Y-m-d H:i:s', time() - mt_rand( 10, 200 ) * DAY_IN_SECONDS ),
				'reviewed_at'   => 'pending' === $status ? null : gmdate( 'Y-m-d H:i:s', time() - mt_rand( 1, 9 ) * DAY_IN_SECONDS ),
			)
		);
		$districts = range( 1, 22 );
		shuffle( $districts );
		foreach ( array_slice( $districts, 0, mt_rand( 5, 9 ) ) as $district ) {
			$wpdb->insert(
				MNS_DB::table( 'nurse_regions' ),
				array( 'nurse_id' => $uid, 'province_code' => 'THR', 'city_id' => $city_id, 'district_no' => (int) $district )
			);
		}
		$open = self::open_slots();
		$days = range( 0, 6 );
		shuffle( $days );
		foreach ( array_slice( $days, 0, mt_rand( 5, 7 ) ) as $weekday ) {
			$slots = $open;
			shuffle( $slots );
			foreach ( array_slice( $slots, 0, min( count( $slots ), mt_rand( 2, 4 ) ) ) as $slot ) {
				$wpdb->replace( MNS_DB::table( 'nurse_week' ), array( 'nurse_id' => $uid, 'weekday' => (int) $weekday, 'slot_id' => (string) $slot ) );
			}
		}
	}

	private static function make_patients( int $how_many ): void {
		global $wpdb;
		$taken = self::taken_indexes( 'mns_demo_p_' );
		for ( $idx = 1, $made = 0; $idx <= self::PATIENTS && $made < $how_many; $idx++ ) {
			if ( isset( $taken[ $idx ] ) ) {
				continue;
			}
			$female               = (bool) ( $idx % 2 );
			list( $first, $last ) = self::full_name( $idx + 60, $female );
			$uid                  = self::new_user( sprintf( 'mns_demo_p_%02d', $idx ), '0998' . str_pad( (string) ( 2000000 + $idx ), 7, '0', STR_PAD_LEFT ), $first, $last, 'patient' );
			( new WP_User( $uid ) )->add_cap( MNS_Roles::CAP_PATIENT_PANEL );
			list( $other )        = self::full_name( $idx + 130, ! $female );
			$now                  = MNS_Time::now_utc();
			foreach ( array(
				array( 'self', $first . ' ' . $last, $female ),
				array( 'other', $other . ' ' . $last, ! $female ),
			) as $person ) {
				$wpdb->insert(
					MNS_DB::table( 'patients' ),
					array(
						'owner_user_id' => $uid,
						'kind'          => $person[0],
						'name'          => $person[1],
						'age_group'     => 'adult',
						'gender'        => $person[2] ? 'female' : 'male',
						'created_at'    => $now,
					)
				);
			}
			$made++;
		}
	}

	/** @return array{0:string,1:int} Status and day offset of the order with this sequence number. */
	private static function planned( int $seq ): array {
		$at = 0;
		foreach ( self::PLAN as $status => $row ) {
			list( $count, $from, $to ) = $row;
			if ( $seq < $at + $count ) {
				$n    = $seq - $at;
				$span = $to - $from + 1;
				// A handful of the assigned visits are today, so the board and the nurse's day are full.
				if ( 'assigned' === $status && $n < 9 ) {
					return array( $status, 0 );
				}
				return array( $status, $from + ( $n % $span ) );
			}
			$at += $count;
		}
		return array( 'completed', -10 );
	}

	private static function create_orders( int $batch ): void {
		global $wpdb;
		$patients = self::user_ids( 'patient' );
		$services = array();
		foreach ( MNS_Services::list_active() as $service ) {
			$services[ (string) $service['category'] ][] = $service;
		}
		if ( ! $services || ! $patients ) {
			throw MNS_Error::server( 'کاتالوگ خدمات یا حساب بیماران نمایشی خالی است.' );
		}
		$nurses = array( 'female' => array(), 'male' => array() );
		$rows   = $wpdb->get_results( 'SELECT n.user_id, n.gender FROM ' . MNS_DB::table( 'nurses' ) . " n INNER JOIN {$wpdb->usermeta} m ON m.user_id = n.user_id AND m.meta_key = '" . self::META . "' WHERE n.status = 'approved'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		foreach ( (array) $rows as $r ) {
			$nurses[ 'male' === $r['gender'] ? 'male' : 'female' ][] = (int) $r['user_id'];
		}
		$city = (int) MNS_Locations::city_id( 'THR', 'تهران' );
		$have = self::counts()['orders'];
		for ( $seq = $have; $seq < min( self::ORDERS, $have + $batch ); $seq++ ) {
			list( $status, $off ) = self::planned( $seq );
			if ( ! self::make_order( $seq, $patients, $services, $nurses, $city, array( 'status' => $status, 'off' => $off ) ) ) {
				throw MNS_Error::server( 'ساخت سفارش نمایشی انجام نشد: ' . $wpdb->last_error );
			}
		}
	}

	/** Ratings for most finished visits; an open questionnaire for some of the newly paid ones. */
	private static function add_surveys( int $nurse_id = 0 ): void {
		global $wpdb;
		$surveys = MNS_DB::table( 'surveys' );
		$only    = $nurse_id > 0 ? ' AND o.nurse_user_id = ' . $nurse_id : '';
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT o.id, o.account_user_id, o.nurse_user_id, o.status, o.ended_at FROM ' . MNS_DB::table( 'orders' ) . " o INNER JOIN {$wpdb->usermeta} m ON m.user_id = o.account_user_id AND m.meta_key = %s WHERE o.status IN ('completed','paid') AND o.nurse_user_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM {$surveys} s WHERE s.order_id = o.id){$only}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::META
			),
			ARRAY_A
		);
		$comments = array( 'خیلی با حوصله و دقیق بودند.', 'سر وقت رسیدند و کار تمیز انجام شد.', 'برخورد محترمانه‌ای داشتند.', 'کمی دیر رسیدند ولی کارشان خوب بود.', '' );
		foreach ( (array) $rows as $i => $row ) {
			mt_srand( 5000 + (int) $row['id'] );
			$open = 'paid' === $row['status'] && 0 === $i % 3;
			if ( ! $open && 0 === $i % 5 ) {
				continue;
			}
			$base = mt_rand( 1, 10 ) > 1 ? mt_rand( 4, 5 ) : 3;
			$when = (string) ( $row['ended_at'] ?: MNS_Time::now_utc() );
			$wpdb->insert(
				$surveys,
				array(
					'order_id'        => (int) $row['id'],
					'account_user_id' => (int) $row['account_user_id'],
					'nurse_user_id'   => (int) $row['nurse_user_id'],
					'scores'          => $open ? null : wp_json_encode( array( 'science' => $base, 'ethics' => min( 5, $base + mt_rand( 0, 1 ) ), 'order' => max( 3, $base - mt_rand( 0, 1 ) ) ) ),
					'comment'         => $open ? '' : $comments[ mt_rand( 0, count( $comments ) - 1 ) ],
					'status'          => $open ? 'open' : 'submitted',
					'created_at'      => $when,
					'submitted_at'    => $open ? null : $when,
				)
			);
		}
	}

	/** Three visits that a nurse gave back and that still wait, so the dashboard box has something to show. */
	private static function add_releases(): void {
		global $wpdb;
		if ( ! class_exists( 'MNS_Release_Alerts', true ) || get_option( 'mns_release_alerts' ) ) {
			return;
		}
		$orders = MNS_DB::table( 'orders' );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.* FROM {$orders} o INNER JOIN {$wpdb->usermeta} m ON m.user_id = o.account_user_id AND m.meta_key = %s WHERE o.status = 'submitted' ORDER BY o.service_date ASC LIMIT 3", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::META
			),
			ARRAY_A
		);
		$nurses  = self::user_ids( 'nurse' );
		$reasons = array( 'برایم مأموریت فوری بیمارستان پیش آمد.', 'کسالت دارم و نمی‌توانم حاضر شوم.', 'مسیر در این ساعت برایم ممکن نیست.' );
		$alerts  = array();
		foreach ( (array) $rows as $i => $order ) {
			$nurse = (int) ( $nurses[ $i ] ?? 0 );
			$now   = MNS_Time::now_utc();
			$wpdb->insert(
				MNS_DB::table( 'order_log' ),
				array(
					'order_id'      => (int) $order['id'],
					'actor_user_id' => $nurse,
					'actor_role'    => 'nurse',
					'action'        => 'note',
					'from_status'   => 'assigned',
					'to_status'     => 'submitted',
					'payload'       => '{"release_nurse":' . $nurse . ',"note":' . wp_json_encode( 'انصراف پرستار: ' . $reasons[ $i ], JSON_UNESCAPED_UNICODE ) . '}',
					'created_at'    => $now,
				)
			);
			$alerts[] = array(
				'id'       => (int) $wpdb->insert_id,
				'order_id' => (int) $order['id'],
				'code'     => (string) $order['code'],
				'nurse_id' => $nurse,
				'reason'   => $reasons[ $i ],
				'new_id'   => 0,
				'date'     => (string) $order['service_date'],
				'slot'     => (string) $order['slot_id'],
				'at'       => $now,
				'seen'     => false,
			);
		}
		update_option( 'mns_release_alerts', $alerts, false );
	}

	/* ------------------------------------------------------------- one nurse's busy week */

	/** Visits wanted on today and on each of the six days after it. */
	private const WEEK_DAYS = array( 3, 2, 3, 2, 2, 3, 1 );

	/** Finished visits wanted in the last thirty days, for the finance and rating pages. */
	private const WEEK_PAST = 18;

	/**
	 * Fills one demo nurse's panel: visits for the coming seven days and a month of finished work. Only what is
	 * missing is added, so running it again creates nothing twice.
	 *
	 * @return int Orders created.
	 */
	public static function fill_week( int $nurse_id ): int {
		global $wpdb;
		$gender = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT gender FROM ' . MNS_DB::table( 'nurses' ) . " WHERE user_id = %d AND status = 'approved'", $nurse_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( '' === $gender || 'nurse' !== (string) get_user_meta( $nurse_id, self::META, true ) ) {
			throw MNS_Error::server( 'پرستار نمایشیِ فعال پیدا نشد.' );
		}
		$patients = self::user_ids( 'patient' );
		$services = array();
		foreach ( MNS_Services::list_active() as $service ) {
			$services[ (string) $service['category'] ][] = $service;
		}
		if ( ! $services || ! $patients ) {
			throw MNS_Error::server( 'کاتالوگ خدمات یا حساب بیماران نمایشی خالی است.' );
		}
		$city      = (int) MNS_Locations::city_id( 'THR', 'تهران' );
		$districts = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT district_no FROM ' . MNS_DB::table( 'nurse_regions' ) . ' WHERE nurse_id = %d ORDER BY district_no ASC', $nurse_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$districts = $districts ? $districts : array( 3 );
		$slots     = self::open_slots();
		$orders    = MNS_DB::table( 'orders' );
		$now       = new DateTimeImmutable( 'now', new DateTimeZone( MNS_Time::TZ ) );
		$today     = $now->setTime( 0, 0 );
		$seq       = 4000 + $nurse_id * 100;
		$made      = 0;
		$add       = static function ( string $status, int $off, string $slot ) use ( &$seq, &$made, $patients, $services, $gender, $city, $districts, $nurse_id ): void {
			$seq++;
			$ok = self::make_order(
				$seq,
				$patients,
				$services,
				array( 'female' => array( $nurse_id ), 'male' => array( $nurse_id ) ),
				$city,
				array( 'status' => $status, 'off' => $off, 'slot' => $slot, 'nurse' => $nurse_id, 'gender' => $gender, 'district' => $districts[ $seq % count( $districts ) ] )
			);
			if ( $ok ) {
				$made++;
			}
		};

		foreach ( self::WEEK_DAYS as $off => $wanted ) {
			$date  = $today->modify( '+' . $off . ' days' )->format( 'Y-m-d' );
			$taken = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT slot_id FROM {$orders} WHERE nurse_user_id = %d AND service_date = %s AND status <> 'cancelled'", $nurse_id, $date ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$free  = array_values( array_diff( $slots, $taken ) );
			$need  = min( count( $free ), max( 0, $wanted - count( $taken ) ) );
			for ( $i = 0; $i < $need; $i++ ) {
				$slot = $free[ (int) floor( $i * count( $free ) / $need ) ]; // spread over the day's hours.
				// One of today's visits is under way once its hours have started.
				$running = 0 === $off && 0 === $i && ! $taken && (int) $slot <= (int) $now->format( 'G' );
				$add( $running ? 'in_progress' : 'assigned', $off, $slot );
			}
		}

		$past = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$orders} WHERE nurse_user_id = %d AND service_date >= %s AND service_date < %s AND status IN ('completed','paid','invoiced')", $nurse_id, $today->modify( '-30 days' )->format( 'Y-m-d' ), $today->format( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		for ( $i = $past; $i < self::WEEK_PAST; $i++ ) {
			$off    = -1 - (int) floor( $i * 29 / self::WEEK_PAST );
			$status = 1 === $i || 3 === $i ? 'invoiced' : ( 2 === $i || 5 === $i ? 'paid' : 'completed' );
			$add( $status, $off, $slots[ $i % count( $slots ) ] );
		}
		self::add_surveys( $nurse_id );
		return $made;
	}

	public static function handle_week(): void {
		self::guard();
		check_admin_referer( self::WEEK );
		$uid = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
		try {
			$made = self::fill_week( $uid );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'demo_week: ' . $e->getMessage() );
			wp_die( esc_html( 'کار ناتمام ماند: ' . $e->getMessage() ), '', array( 'back_link' => true ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'done' => 'week', 'made' => $made ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------- a checklist, once more */

	/**
	 * Puts one order back to the moment before the nurse filled its forms: checklist, medicine and end-of-visit
	 * report are emptied. A finished or invoiced visit goes back to «service ended» and its unpaid invoice (for a
	 * demo order, the payment too) is removed, so the nurse can file everything again.
	 *
	 * @return string The order's status afterwards.
	 */
	public static function reset_checklist( string $code ): string {
		global $wpdb;
		$orders = MNS_DB::table( 'orders' );
		$order  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$orders} WHERE code = %s LIMIT 1", $code ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $order ) ) {
			throw MNS_Error::validation( 'سفارشی با این کد پیدا نشد.' );
		}
		$demo   = 'patient' === (string) get_user_meta( (int) $order['account_user_id'], self::META, true );
		$status = (string) $order['status'];
		if ( 'cancelled' === $status || empty( $order['nurse_user_id'] ) ) {
			throw MNS_Error::validation( 'این سفارش لغو شده یا پرستار ندارد.' );
		}
		$steps              = MNS_Execution::steps_for( (int) $order['id'] );
		$empty              = MNS_Execution::empty_steps();
		foreach ( array( 'checklist', 'drug', 'report' ) as $key ) {
			$steps[ $key ] = $empty[ $key ];
		}
		$change             = array( 'steps' => wp_json_encode( $steps ), 'updated_at' => MNS_Time::now_utc() );
		$after              = $status;
		// Money really paid on a test account is never erased from here.
		if ( ! $demo && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'invoices' ) . " WHERE order_id = %d AND status = 'paid' LIMIT 1", (int) $order['id'] ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			throw MNS_Error::validation( 'فاکتور این سفارش پرداخت شده است و از اینجا برگردانده نمی‌شود.' );
		}
		if ( in_array( $status, array( 'needs_review', 'invoiced', 'paid', 'completed' ), true ) ) {
			$after                   = $order['ended_at'] ? 'service_ended' : ( $order['started_at'] ? 'in_progress' : 'assigned' );
			$change['status']        = $after;
			$change['completed_at']  = null;
			$change['review_flag']   = 0;
			$change['review_reason'] = null;
			$invoices                = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE order_id = %d', (int) $order['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			foreach ( $invoices as $invoice ) {
				$wpdb->delete( MNS_DB::table( 'payment_attempts' ), array( 'invoice_id' => (int) $invoice ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'payments' ), array( 'invoice_id' => (int) $invoice ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'invoices' ), array( 'id' => (int) $invoice ), array( '%d' ) );
			}
		}
		if ( false === $wpdb->update( $orders, $change, array( 'id' => (int) $order['id'] ) ) ) {
			throw MNS_Error::server( 'ذخیره انجام نشد.' );
		}
		$wpdb->insert(
			MNS_DB::table( 'order_log' ),
			array(
				'order_id'      => (int) $order['id'],
				'actor_user_id' => get_current_user_id(),
				'actor_role'    => 'admin',
				'action'        => 'note',
				'from_status'   => $status,
				'to_status'     => $after,
				'payload'       => wp_json_encode( array( 'note' => 'چک‌لیست، دارو و گزارش برای پر کردن دوباره خالی شدند.' ), JSON_UNESCAPED_UNICODE ),
				'created_at'    => MNS_Time::now_utc(),
			)
		);
		return $after;
	}

	public static function handle_reset_checklist(): void {
		self::guard();
		check_admin_referer( self::RESET );
		$code = isset( $_POST['code'] ) ? preg_replace( '/\D+/', '', strtr( (string) wp_unslash( $_POST['code'] ), array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		try {
			$after = self::reset_checklist( (string) $code );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'demo_reset_checklist: ' . $e->getMessage() );
			MNS_Admin_Ui::fail( self::PAGE, $e->getMessage(), array() );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'done' => 'reset', 'order' => $code, 'after' => $after ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------- removing */

	/** Everything that belongs to one account: its orders (either side), money, forms and records. */
	private static function purge_user( int $uid ): void {
		global $wpdb;
		$orders = MNS_DB::table( 'orders' );
		$ids    = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$orders} WHERE account_user_id = %d", $uid ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $ids as $oid ) {
			foreach ( array( 'order_items', 'order_log', 'order_edits', 'notifications', 'surveys' ) as $table ) {
				$wpdb->delete( MNS_DB::table( $table ), array( 'order_id' => $oid ), array( '%d' ) );
			}
			$invoices = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'invoices' ) . ' WHERE order_id = %d', $oid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			foreach ( $invoices as $invoice ) {
				$wpdb->delete( MNS_DB::table( 'payment_attempts' ), array( 'invoice_id' => (int) $invoice ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'payments' ), array( 'invoice_id' => (int) $invoice ), array( '%d' ) );
				$wpdb->delete( MNS_DB::table( 'invoices' ), array( 'id' => (int) $invoice ), array( '%d' ) );
			}
			$wpdb->delete( $orders, array( 'id' => $oid ), array( '%d' ) );
		}
		// Real orders a demo nurse held go back to the queue.
		$wpdb->query( $wpdb->prepare( "UPDATE {$orders} SET nurse_user_id = NULL, assigned_at = NULL, status = 'submitted' WHERE nurse_user_id = %d AND status = 'assigned'", $uid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( array( 'notifications' => 'user_id', 'files' => 'owner_user_id', 'patients' => 'owner_user_id', 'loyalty_stamps' => 'account_user_id', 'recurring_plans' => 'account_user_id', 'nurse_week' => 'nurse_id', 'nurse_day_slots' => 'nurse_id', 'nurse_regions' => 'nurse_id', 'nurse_services' => 'nurse_id', 'nurses' => 'user_id' ) as $table => $column ) {
			$wpdb->delete( MNS_DB::table( $table ), array( $column => $uid ), array( '%d' ) );
		}
	}

	/** @param array<int,int> $ids Accounts to purge and delete; administrators are never touched. */
	private static function delete_users( array $ids ): void {
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		foreach ( $ids as $uid ) {
			if ( $uid > 0 && $uid !== get_current_user_id() && ! user_can( $uid, 'manage_options' ) ) {
				self::purge_user( (int) $uid );
				wp_delete_user( (int) $uid );
			}
		}
	}

	/** @return bool True when no demo account is left. */
	public static function delete_step(): bool {
		$ids = array_merge( self::user_ids( 'patient' ), self::user_ids( 'nurse' ) );
		if ( ! $ids ) {
			delete_option( 'mns_release_alerts' );
			delete_option( 'mns_demo_nurses_match' );
			return true;
		}
		self::delete_users( array_slice( $ids, 0, 15 ) );
		return false;
	}

	/** @return array<int,int> Accounts that old test tools or this page created. */
	private static function test_user_ids(): array {
		global $wpdb;
		$by_meta  = (array) $wpdb->get_col( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ('mns_demo_user','mns_e2e_user')" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$by_login = array();
		foreach ( array( 'mns_demo_', 'mns_e2e_', 'mns_selftest_' ) as $prefix ) {
			$by_login = array_merge( $by_login, (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return array_values( array_unique( array_map( 'intval', array_merge( $by_meta, $by_login ) ) ) );
	}

	/**
	 * The clean slate: every order with its money and forms, every nurse and patient profile with its files, and
	 * every test account. Services, prices, settings, the audit log and the sign-in accounts of real people stay;
	 * balances kept by the wallet plugin are not this plugin's data and are not touched.
	 *
	 * @return bool True when finished.
	 */
	public static function wipe_step(): bool {
		global $wpdb;
		$tables = array( 'orders', 'order_items', 'order_log', 'order_edits', 'notifications', 'invoices', 'payments', 'payment_attempts', 'surveys', 'loyalty_stamps', 'recurring_plans', 'notes', 'demand_misses', 'trash', 'nurses', 'nurse_services', 'nurse_regions', 'nurse_week', 'nurse_day_slots', 'patients' );
		foreach ( $tables as $table ) {
			$wpdb->query( 'DELETE FROM ' . MNS_DB::table( $table ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		self::wipe_files();
		$wpdb->query( 'DELETE FROM ' . MNS_DB::table( 'services' ) . " WHERE slug LIKE 'mns\\_selftest%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		foreach ( array( 'mns_release_alerts', 'mns_demo_nurses_match', 'mns_e2e_enabled_until' ) as $option ) {
			delete_option( $option );
		}
		// The map pin saved beside each order.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'mns_order_geo_' ) . '%' ) ) as $option ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			delete_option( (string) $option );
		}
		// The nurses' notes about finished visits.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'mns_nurse_review_' ) . '%' ) ) as $option ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			delete_option( (string) $option );
		}
		wp_clear_scheduled_hook( 'mns_e2e_hourly_cleanup' );
		$ids = self::test_user_ids();
		if ( $ids ) {
			self::delete_users( array_slice( $ids, 0, 15 ) );
			// Another slice is needed while accounts still disappear (administrators among them never do).
			if ( self::test_user_ids() !== $ids ) {
				return false;
			}
		}
		// Last, because test accounts are found by their meta: what is left of the profiles on the accounts.
		self::wipe_account_profiles();
		return true;
	}

	/** Every private upload (prescriptions, nurse documents, photos), on disk and in the table. */
	private static function wipe_files(): void {
		global $wpdb;
		$base = MNS_Files::ensure_dir();
		foreach ( (array) $wpdb->get_col( 'SELECT rel_path FROM ' . MNS_DB::table( 'files' ) ) as $rel ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rel = ltrim( (string) $rel, '/' );
			if ( '' !== $rel && false === strpos( $rel, '..' ) && is_file( $base . '/' . $rel ) ) {
				wp_delete_file( $base . '/' . $rel );
			}
		}
		$wpdb->query( 'DELETE FROM ' . MNS_DB::table( 'files' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** Takes the nurse role and the plugin's personal data off the accounts that stay. */
	private static function wipe_account_profiles(): void {
		global $wpdb;
		foreach ( (array) get_users( array( 'role' => MNS_Roles::ROLE_NURSE, 'fields' => 'ID' ) ) as $uid ) {
			$user = new WP_User( (int) $uid );
			$user->remove_role( MNS_Roles::ROLE_NURSE );
			if ( ! $user->roles ) {
				$user->add_role( get_role( 'customer' ) ? 'customer' : 'subscriber' );
			}
		}
		$meta = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'mns_' ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $meta as $row ) {
			delete_user_meta( (int) $row['user_id'], (string) $row['meta_key'] );
		}
	}

	/* ------------------------------------------------------------- the page */

	public static function menu(): void {
		if ( self::host_allowed() ) {
			add_submenu_page( MNS_Admin_Menu::SLUG_DASHBOARD, 'داده‌های نمایشی', 'داده‌های نمایشی', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
		}
	}

	private static function guard(): void {
		if ( ! self::host_allowed() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( 'این صفحه فقط برای مدیر سایت توسعه است.' ), '', array( 'response' => 403 ) );
		}
	}

	private static function run_url( string $op ): string {
		return add_query_arg(
			array( 'action' => self::RUN, 'op' => $op, '_wpnonce' => wp_create_nonce( self::RUN . $op ) ),
			admin_url( 'admin-post.php' )
		);
	}

	public static function handle_run(): void {
		self::guard();
		$op = isset( $_REQUEST['op'] ) ? sanitize_key( wp_unslash( $_REQUEST['op'] ) ) : '';
		if ( ! in_array( $op, array( 'create', 'delete', 'wipe' ), true ) ) {
			wp_die( esc_html( 'درخواست نامعتبر است.' ) );
		}
		check_admin_referer( self::RUN . $op );
		if ( 'wipe' === $op && isset( $_POST['confirm'] ) && 'حذف' !== trim( sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) ) ) {
			MNS_Admin_Ui::fail( self::PAGE, 'برای پاک‌سازی کامل، کلمه‌ی «حذف» را بنویسید.', array() );
		}
		if ( 'wipe' === $op && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && ! isset( $_POST['confirm'] ) ) {
			wp_die( esc_html( 'تأیید لازم است.' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		try {
			$done = 'create' === $op ? self::create_step() : ( 'delete' === $op ? self::delete_step() : self::wipe_step() );
		} catch ( \Throwable $e ) {
			MNS_Log::error( 'demo_' . $op . ': ' . $e->getMessage() );
			wp_die( esc_html( 'کار ناتمام ماند: ' . $e->getMessage() ), '', array( 'back_link' => true ) );
		}
		if ( $done ) {
			wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'done' => $op ), admin_url( 'admin.php' ) ) );
			exit;
		}
		// The next slice: a small page that moves on by itself (a long chain of redirects would be cut by browsers).
		$c    = self::counts();
		$next = self::run_url( $op );
		header( 'Content-Type: text/html; charset=utf-8' );
		nocache_headers();
		echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta http-equiv="refresh" content="0;url=' . esc_url( $next ) . '"><body style="font-family:Tahoma;text-align:center;padding:60px">';
		echo '<p>' . esc_html( 'create' === $op ? 'در حال ساخت داده‌های نمایشی…' : 'در حال پاک کردن…' ) . '</p>';
		echo '<p>' . esc_html( sprintf( 'پرستار: %d · بیمار: %d · سفارش نمایشی: %d', $c['nurses'], $c['patients'], $c['orders'] ) ) . '</p>';
		echo '<p><a href="' . esc_url( $next ) . '">اگر صفحه خودکار ادامه نداد، اینجا را بزنید</a></p></body></html>';
		exit;
	}

	public static function render(): void {
		self::guard();
		$c    = self::counts();
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msgs = array( 'create' => 'داده‌های نمایشی ساخته شد.', 'delete' => 'داده‌های نمایشی حذف شد.', 'wipe' => 'پاک‌سازی کامل انجام شد.' );
		$made         = isset( $_GET['made'] ) ? (int) $_GET['made'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msgs['week'] = sprintf( '%s سفارش تازه برای پرستار ساخته شد.', MNS_Admin_Ui::fa_n( $made ) );
		$reset         = isset( $_GET['order'] ) ? preg_replace( '/\D+/', '', (string) wp_unslash( $_GET['order'] ) ) : ''; // phpcs:ignore WordPress.Security
		$after         = isset( $_GET['after'] ) ? sanitize_key( wp_unslash( $_GET['after'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$names         = array( 'assigned' => 'تخصیص پرستار', 'in_progress' => 'در حال انجام', 'service_ended' => 'پایان خدمت' );
		$msgs['reset'] = sprintf( 'چک‌لیست، دارو و گزارش سفارش %s خالی شدند. وضعیت سفارش: %s', $reset, $names[ $after ] ?? $after );
		MNS_Admin_Ui::header( 'داده‌های نمایشی' );
		if ( isset( $msgs[ $done ] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html( $msgs[ $done ] ) . '</p></div>';
		}
		echo '<div class="postbox mns-box"><div class="postbox-header"><h2 class="hndle">وضعیت فعلی</h2></div><div class="inside">';
		echo '<p>' . esc_html( sprintf( 'پرستار نمایشی: %s از %s · بیمار نمایشی: %s از %s · سفارش نمایشی: %s از %s', MNS_Admin_Ui::fa_n( $c['nurses'] ), MNS_Admin_Ui::fa_n( self::NURSES ), MNS_Admin_Ui::fa_n( $c['patients'] ), MNS_Admin_Ui::fa_n( self::PATIENTS ), MNS_Admin_Ui::fa_n( $c['orders'] ), MNS_Admin_Ui::fa_n( self::ORDERS ) ) ) . '</p>';
		echo '<p class="description">سفارش‌ها در همه‌ی وضعیت‌ها ساخته می‌شوند: بدون پرستار، تخصیص‌یافته (امروز و روزهای بعد)، در حال انجام، پایان خدمت، نیازمند بررسی، در انتظار پرداخت، پرداخت‌شده، تکمیل‌شده و لغوشده؛ همراه فاکتور، پرداخت، امتیازها و چند انصراف پرستار. تاریخ‌ها نسبت به امروز است، پس روز دمو یک بار حذف و دوباره بسازید. به شماره‌های نمایشی پیامک ارسال نمی‌شود.</p>';
		echo '<p><a class="button button-primary button-large" href="' . esc_url( self::run_url( 'create' ) ) . '">ساخت داده‌های نمایشی</a> ';
		echo '<a class="button button-large" href="' . esc_url( self::run_url( 'delete' ) ) . '" onclick="return confirm(\'همه‌ی حساب‌ها و سفارش‌های نمایشی حذف شوند؟\')">حذف داده‌های نمایشی</a></p>';
		echo '</div></div>';

		if ( $c['nurses'] || $c['patients'] ) {
			echo '<div class="postbox mns-box"><div class="postbox-header"><h2 class="hndle">ورود به پنل حساب‌های نمایشی</h2></div><div class="inside">';
			foreach ( array( 'nurse' => 'پرستار', 'patient' => 'بیمار' ) as $kind => $label ) {
				$ids = array_slice( self::user_ids( $kind ), 0, 'nurse' === $kind ? 40 : self::PATIENTS );
				if ( ! $ids ) {
					continue;
				}
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( self::LOGIN );
				echo '<input type="hidden" name="action" value="' . esc_attr( self::LOGIN ) . '">';
				echo '<p><label>' . esc_html( $label ) . ' <select name="user_id">';
				foreach ( $ids as $uid ) {
					$u = get_userdata( $uid );
					if ( $u ) {
						echo '<option value="' . esc_attr( (string) $uid ) . '">' . esc_html( $u->display_name ) . '</option>';
					}
				}
				echo '</select></label> <button type="submit" class="button">' . esc_html( 'ورود به پنل ' . $label ) . '</button></p></form>';
			}
			echo '<p class="description">پایین صفحه دکمه‌ی «بازگشت به مدیر» دیده می‌شود.</p></div></div>';
		}

		if ( $c['nurses'] && $c['patients'] ) {
			echo '<div class="postbox mns-box"><div class="postbox-header"><h2 class="hndle">پر کردن هفته‌ی یک پرستار</h2></div><div class="inside">';
			echo '<p class="description">برای امروز و شش روز بعد سفارش تخصیص‌یافته و برای سی روز گذشته کار تمام‌شده با فاکتور و امتیاز می‌سازد. فقط کمبودها اضافه می‌شوند.</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::WEEK );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::WEEK ) . '">';
			echo '<p><label>پرستار <select name="user_id">';
			foreach ( array_slice( self::user_ids( 'nurse' ), 0, 40 ) as $uid ) {
				$u = get_userdata( $uid );
				if ( $u ) {
					echo '<option value="' . esc_attr( (string) $uid ) . '"' . ( 'سارا کریمی' === $u->display_name ? ' selected' : '' ) . '>' . esc_html( $u->display_name ) . '</option>';
				}
			}
			echo '</select></label> <button type="submit" class="button">ساخت سفارش‌های هفته</button></p></form></div></div>';
		}

		if ( $c['orders'] ) {
			echo '<div class="postbox mns-box"><div class="postbox-header"><h2 class="hndle">پر کردن دوباره‌ی فرم‌های پرستار</h2></div><div class="inside">';
			echo '<p class="description">چک‌لیست، ثبت دارو و گزارش پایان یک سفارش خالی می‌شوند. اگر فاکتور خورده باشد، فاکتور و پرداخت آن حذف و سفارش به «پایان خدمت» برمی‌گردد.</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::RESET );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::RESET ) . '">';
			echo '<p><label>کد سفارش <input type="text" name="code" inputmode="numeric" dir="ltr" class="small-text" required></label> <button type="submit" class="button">خالی کردن فرم‌ها</button></p></form></div></div>';
		}

		echo '<div class="postbox mns-box"><div class="postbox-header"><h2 class="hndle">پاک‌سازی کامل</h2></div><div class="inside">';
		echo '<p class="description"><strong>برگشت ندارد.</strong> همه‌ی سفارش‌ها (واقعی و آزمایشی) با فاکتور، پرداخت، نظرسنجی و اعلان‌ها، پروفایل همه‌ی پرستاران و بیماران با برنامه، مناطق و فایل‌هایشان، و همه‌ی حساب‌های ساخته‌ی ابزارهای تست پاک می‌شوند. خدمت‌ها، قیمت‌ها، تنظیمات، گزارش رخدادها و حساب ورود کاربران واقعی می‌مانند. موجودی کیف پول (افزونه‌ی جداگانه) تغییر نمی‌کند.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::RUN . 'wipe' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::RUN ) . '"><input type="hidden" name="op" value="wipe">';
		echo '<p><label>برای تأیید بنویسید «حذف»: <input type="text" name="confirm" autocomplete="off" required></label> <button type="submit" class="button button-link-delete">پاک‌سازی کامل</button></p></form></div></div>';
		MNS_Admin_Ui::footer();
	}

	/* ------------------------------------------------------------- into a demo account and back */

	public static function handle_login(): void {
		self::guard();
		check_admin_referer( self::LOGIN );
		$uid = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
		$kind = (string) get_user_meta( $uid, self::META, true );
		if ( ! in_array( $kind, array( 'nurse', 'patient' ), true ) || user_can( $uid, 'manage_options' ) ) {
			wp_die( esc_html( 'فقط حساب‌های نمایشی.' ), '', array( 'response' => 403 ) );
		}
		$admin = get_current_user_id();
		$token = wp_generate_password( 40, false );
		set_transient( 'mns_demo_back_' . hash( 'sha256', $token ), $admin, 12 * HOUR_IN_SECONDS );
		setcookie( self::COOKIE, $token, array( 'expires' => time() + 12 * HOUR_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		wp_set_auth_cookie( $uid, false );
		wp_safe_redirect( MNS_Pages::panel_url( $kind, 'dashboard' ) );
		exit;
	}

	private static function token(): string {
		return isset( $_COOKIE[ self::COOKIE ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
	}

	/** The administrator who stepped into the current demo account, or 0. */
	public static function returning_admin(): int {
		$token = self::token();
		if ( '' === $token || ! self::host_allowed() || '' === (string) get_user_meta( get_current_user_id(), self::META, true ) ) {
			return 0;
		}
		$admin = (int) get_transient( 'mns_demo_back_' . hash( 'sha256', $token ) );
		return $admin > 0 && user_can( $admin, 'manage_options' ) ? $admin : 0;
	}

	public static function handle_back(): void {
		check_admin_referer( self::BACK );
		$admin = self::returning_admin();
		if ( ! $admin ) {
			wp_die( esc_html( 'امکان بازگشت نیست؛ دوباره وارد شوید.' ), '', array( 'response' => 403 ) );
		}
		delete_transient( 'mns_demo_back_' . hash( 'sha256', self::token() ) );
		setcookie( self::COOKIE, '', array( 'expires' => time() - DAY_IN_SECONDS, 'path' => '/' ) );
		wp_set_auth_cookie( $admin, false );
		wp_safe_redirect( add_query_arg( 'page', self::PAGE, admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function return_bar(): void {
		if ( ! is_user_logged_in() || ! self::returning_admin() ) {
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" dir="rtl" style="position:fixed;z-index:100000;left:12px;bottom:84px;margin:0">';
		wp_nonce_field( self::BACK );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::BACK ) . '">';
		echo '<button type="submit" style="min-height:40px;padding:0 16px;border:0;border-radius:999px;background:#12303f;color:#fff;font:inherit;font-size:13px;cursor:pointer">' . esc_html( 'حساب نمایشی · بازگشت به مدیر' ) . '</button></form>';
	}

	/* ------------------------------------------------------------- housekeeping */

	/** The removed test tools: delete their files left on the server (uploading cannot delete). */
	public static function remove_old_files(): void {
		if ( get_option( self::CLEAN ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$files = array(
			'includes/class-mns-selftest.php', 'includes/class-mns-selftest-admin.php', 'includes/class-mns-selftest-catalog.php',
			'includes/class-mns-selftest-money.php', 'includes/class-mns-selftest-orders.php', 'includes/class-mns-selftest-pay.php',
			'includes/class-mns-selftest-scenarios.php', 'includes/backend/class-mns-backend-selftest.php', 'includes/backend/_selftest/broken-syntax.php',
			'admin/class-mns-admin-selftest.php', 'admin/class-mns-admin-e2e.php', 'admin/class-mns-admin-testcenter.php', 'admin/class-mns-admin-reset.php',
			'admin/class-mns-admin-dev-hub.php', 'admin/class-mns-admin-db-status.php', 'includes/services/class-mns-e2e.php',
			'includes/services/class-mns-demo-data.php', 'includes/payments/class-mns-payment-gateway-fake.php', 'public/class-mns-role-switch.php',
			'assets/js/role-switch.js', 'public/class-mns-dev.php', 'public/views/partials/ui-kit.php', 'public/views/partials/demo-banner.php',
			'public/views/catalog/service.php', 'public/class-mns-static-fixtures.php',
		);
		foreach ( $files as $file ) {
			if ( is_file( MNS_PLUGIN_DIR . $file ) ) {
				wp_delete_file( MNS_PLUGIN_DIR . $file );
			}
		}
		foreach ( (array) glob( MNS_PLUGIN_DIR . 'public/static-fixtures/*/*.php' ) as $file ) {
			wp_delete_file( $file );
		}
		$probe = dirname( MNS_PLUGIN_DIR ) . '/medyar-toman-wallet/_mtw_probe.php';
		if ( is_file( $probe ) ) {
			wp_delete_file( $probe );
		}
		update_option( self::CLEAN, 1, false );
	}

	/* ------------------------------------------------------------- orders and names */

	/**
	 * @param array<int,int>                               $patients Demo patient user ids.
	 * @param array<string,array<int,array<string,mixed>>> $services Active services by category.
	 * @param array<string,array<int,int>>                 $nurses   Demo nurse ids by gender.
	 */
	private static function make_order( int $seq, array $patients, array $services, array $nurses, int $thr, array $force = array() ): array {
		global $wpdb;
		mt_srand( 91000 + $seq );
		$account = $patients[ $seq % count( $patients ) ];
		$pats    = $wpdb->get_results( $wpdb->prepare( 'SELECT id, gender FROM ' . MNS_DB::table( 'patients' ) . ' WHERE owner_user_id = %d AND deleted_at IS NULL ORDER BY id ASC', $account ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( empty( $pats ) ) {
			return array();
		}
		$pat = $pats[ mt_rand( 0, 9 ) < 7 ? 0 : count( $pats ) - 1 ];
		if ( isset( $force['patient_id'] ) ) {
			foreach ( $pats as $pp ) {
				if ( (int) $pp['id'] === (int) $force['patient_id'] ) {
					$pat = $pp;
					break;
				}
			}
		}

		// Services: 1-3 sub-services of one category; sometimes one extra from another category.
		$cats  = array_keys( $services );
		$cat   = $cats[ mt_rand( 0, count( $cats ) - 1 ) ];
		$pool  = $services[ $cat ];
		shuffle( $pool );
		$items = array();
		foreach ( array_slice( $pool, 0, mt_rand( 1, min( 3, count( $pool ) ) ) ) as $s ) {
			$items[] = array( 's' => $s, 'extra' => 0 );
		}
		if ( count( $cats ) > 1 && mt_rand( 0, 4 ) === 0 ) {
			$other = $cats[ mt_rand( 0, count( $cats ) - 1 ) ];
			if ( $other !== $cat ) {
				$o       = $services[ $other ][ mt_rand( 0, count( $services[ $other ] ) - 1 ) ];
				$items[] = array( 's' => $o, 'extra' => 1 );
			}
		}
		$primary = $items[0]['s'];
		$manual  = false;
		foreach ( $items as $it ) {
			if ( ! empty( $it['s']['manual_assign'] ) ) {
				$manual = true;
			}
		}

		// Date: from 75 days ago to 14 days ahead.
		$tz    = new DateTimeZone( MNS_Time::TZ );
		$today = new DateTimeImmutable( 'today', $tz );
		$off   = isset( $force['off'] ) ? (int) $force['off'] : mt_rand( -75, 14 );
		$day   = $today->modify( ( $off >= 0 ? '+' : '' ) . $off . ' days' );
		$date  = $day->format( 'Y-m-d' );
		$open  = self::open_slots();
		$slot  = isset( $force['slot'] ) ? (string) $force['slot'] : $open[ mt_rand( 0, count( $open ) - 1 ) ];
		[ $sh, $eh ] = array_map( 'intval', explode( '-', $slot ) + array( 0, 0 ) );
		$gender = 'female' === (string) $pat['gender'] ? ( mt_rand( 0, 9 ) < 8 ? 'female' : 'male' ) : ( mt_rand( 0, 9 ) < 5 ? 'male' : 'female' );
		$district = isset( $force['district'] ) ? (int) $force['district'] : mt_rand( 1, 22 );
		if ( isset( $force['gender'] ) ) {
			$gender = (string) $force['gender'];
		}

		// Status by timing.
		$status = 'submitted';
		$roll   = mt_rand( 1, 100 );
		if ( $off > 0 ) {
			$status = $roll <= 30 ? 'submitted' : ( $roll <= 92 ? 'assigned' : 'cancelled' );
		} elseif ( 0 === $off ) {
			$status = $roll <= 40 ? 'assigned' : ( $roll <= 85 ? 'in_progress' : 'submitted' );
		} else {
			if ( $roll <= 58 ) {
				$status = 'completed';
			} elseif ( $roll <= 68 ) {
				$status = 'paid';
			} elseif ( $roll <= 80 ) {
				$status = 'invoiced';
			} elseif ( $roll <= 85 ) {
				$status = 'needs_review';
			} elseif ( $roll <= 88 ) {
				$status = 'service_ended';
			} else {
				$status = 'cancelled';
			}
		}
		if ( isset( $force['status'] ) ) {
			$status = (string) $force['status'];
		}
		$cancelled_after_assign = ( 'cancelled' === $status && ( ! empty( $force['nurse'] ) || mt_rand( 0, 1 ) === 1 ) );
		$needs_nurse            = in_array( $status, array( 'assigned', 'in_progress', 'service_ended', 'invoiced', 'paid', 'completed', 'needs_review' ), true ) || $cancelled_after_assign;
		$nurse_id               = 0;
		if ( $needs_nurse ) {
			$list = ! empty( $nurses[ $gender ] ) ? $nurses[ $gender ] : array_merge( $nurses['female'], $nurses['male'] );
			if ( empty( $list ) ) {
				$status   = 'submitted';
				$nurse_id = 0;
			} else {
				$nurse_id = (int) $list[ mt_rand( 0, count( $list ) - 1 ) ];
			}
			if ( ! empty( $force['nurse'] ) ) {
				$nurse_id = (int) $force['nurse'];
				if ( 'submitted' === $status ) {
					$status = isset( $force['status'] ) ? (string) $force['status'] : 'assigned';
				}
			}
		}
		if ( 'submitted' === $status && $manual ) {
			$status = 'submitted';
		}

		$utc = static function ( DateTimeImmutable $d, int $hour, int $min = 0 ): string {
			return $d->setTime( $hour, $min )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		};
		$created = $utc( $day->modify( '-' . mt_rand( 1, 4 ) . ' days' ), mt_rand( 8, 21 ), mt_rand( 0, 59 ) );
		if ( $off > 0 ) {
			$created = $utc( $today->modify( '-' . mt_rand( 0, 2 ) . ' days' ), mt_rand( 8, 21 ), mt_rand( 0, 59 ) );
		}
		$started   = null;
		$ended     = null;
		$duration  = null;
		$completed = null;
		$cancelled = null;
		$steps     = array( 'checklist' => 'none', 'drug' => 'na', 'report' => 'none' );
		if ( in_array( $status, array( 'in_progress', 'service_ended', 'invoiced', 'paid', 'completed', 'needs_review' ), true ) ) {
			$started = $utc( $day, max( 0, $sh ), mt_rand( 0, 50 ) );
			$steps   = array( 'checklist' => 'draft', 'drug' => 'na', 'report' => 'none' );
		}
		if ( in_array( $status, array( 'service_ended', 'invoiced', 'paid', 'completed', 'needs_review' ), true ) ) {
			$duration = mt_rand( 25, 80 );
			$ended    = gmdate( 'Y-m-d H:i:s', strtotime( (string) $started . ' UTC' ) + $duration * 60 );
			$steps    = array( 'checklist' => 'done', 'drug' => 'na', 'report' => 'done' );
		}
		if ( isset( $force['steps'] ) && is_array( $force['steps'] ) ) {
			$steps = $force['steps'];
		}
		if ( 'completed' === $status ) {
			$completed = gmdate( 'Y-m-d H:i:s', strtotime( (string) $ended . ' UTC' ) + mt_rand( 600, 5400 ) );
		}
		if ( 'cancelled' === $status ) {
			$cancelled = $utc( $day->modify( '-1 day' ), mt_rand( 8, 20 ), mt_rand( 0, 59 ) );
		}
		$assigned_at = $nurse_id > 0 ? gmdate( 'Y-m-d H:i:s', strtotime( $created . ' UTC' ) + mt_rand( 600, 7200 ) ) : null;

		$notes = self::pick( array( '', '', '', 'لطفاً قبل از آمدن تماس بگیرید.', 'زنگ در خراب است، تماس بگیرید.', 'بیمار سالمند است و حرکت محدود دارد.', 'پارکینگ ساختمان طبقه‌ی منفی یک است.', 'آسانسور ندارد، طبقه‌ی سوم.', 'بیمار به پنی‌سیلین حساسیت دارد.' ) );
		$ok    = $wpdb->insert(
			MNS_DB::table( 'orders' ),
			array(
				'code'                    => self::unique_code(),
				'account_user_id'         => $account,
				'patient_id'              => (int) $pat['id'],
				'service_id'              => (int) $primary['id'],
				'source'                  => isset( $force['source'] ) ? (string) $force['source'] : ( mt_rand( 0, 9 ) < 8 ? 'site' : 'admin' ),
				'status'                  => $status,
				'review_flag'             => 'needs_review' === $status ? 1 : 0,
				'review_reason'           => 'needs_review' === $status ? 'overtime' : null,
				'urgent_flag'             => mt_rand( 0, 11 ) === 0 ? 1 : 0,
				'province_code'           => 'THR',
				'city_id'                 => $thr,
				'district_no'             => $district,
				'address'                 => self::address( $district ),
				'contact_phone'           => (string) get_user_meta( $account, 'mobile', true ),
				'service_date'            => $date,
				'slot_id'                 => $slot,
				'gender_pref'             => $gender,
				'nurse_user_id'           => $nurse_id > 0 ? $nurse_id : null,
				'assigned_at'             => $assigned_at,
				'assignment_mode'         => $nurse_id > 0 ? ( mt_rand( 0, 1 ) ? 'auto' : 'manual' ) : null,
				'essentials'              => wp_json_encode( array( 'allergy' => 'no', 'vein_access' => 'normal' ) ),
				'notes'                   => $notes,
				'started_at'              => $started,
				'ended_at'                => $ended,
				'duration_minutes'        => $duration,
				'completed_at'            => $completed,
				'cancelled_at'            => $cancelled,
				'cancelled_by'            => 'cancelled' === $status ? ( mt_rand( 0, 1 ) ? 'patient' : 'admin' ) : null,
				'cancel_reason'           => 'cancelled' === $status ? self::pick( array( 'تغییر برنامه‌ی بیمار', 'بیمار به بیمارستان منتقل شد', 'ثبت تکراری', 'هماهنگی زمان ممکن نشد' ) ) : null,
				'cancel_counts_for_nurse' => ( 'cancelled' === $status && ! empty( $force['nurse'] ) ) ? 1 : 0,
				'steps'                   => wp_json_encode( $steps ),
				'version'                 => 1,
				'created_at'              => $created,
				'updated_at'              => $completed ?: ( $ended ?: ( $cancelled ?: ( $assigned_at ?: $created ) ) ),
			)
		);
		if ( false === $ok ) {
			return array();
		}
		$order_id = (int) $wpdb->insert_id;

		// Line items and the amount.
		$total = 0;
		$now   = MNS_Time::now_utc();
		foreach ( $items as $it ) {
			$s = $it['s'];
			$wpdb->insert(
				MNS_DB::table( 'order_items' ),
				array(
					'order_id'   => $order_id,
					'service_id' => (int) $s['id'],
					'is_extra'   => (int) $it['extra'],
					'price_from' => (int) $s['price_from'],
					'price_to'   => (int) $s['price_to'],
					'created_at' => $created,
				)
			);
			$total += (int) round( ( (int) $s['price_from'] + (int) $s['price_to'] ) / 2 / 10000 ) * 10000;
		}

		// Timeline.
		$log = array( array( 'create', '', 'submitted', $created ) );
		if ( $nurse_id > 0 ) {
			$log[] = array( 'assign', 'submitted', 'assigned', (string) $assigned_at );
		}
		if ( null !== $started ) {
			$log[] = array( 'start', 'assigned', 'in_progress', $started );
		}
		if ( null !== $ended ) {
			$log[] = array( 'end', 'in_progress', 'service_ended', $ended );
		}
		if ( 'cancelled' === $status ) {
			$log[] = array( 'cancel', $nurse_id > 0 ? 'assigned' : 'submitted', 'cancelled', (string) $cancelled );
		}

		// Invoice + payment.
		$invoice_id = 0;
		if ( in_array( $status, array( 'invoiced', 'paid', 'completed' ), true ) && $total > 0 ) {
			$share_pct = (float) MNS_Settings::get( 'nurse_share_percent' );
			if ( $share_pct <= 0 ) {
				$share_pct = 90;
			}
			$issued = gmdate( 'Y-m-d H:i:s', strtotime( (string) $ended . ' UTC' ) + 900 );
			$paid   = in_array( $status, array( 'paid', 'completed' ), true );
			$share_amount = (int) round( $total * ( $share_pct / 100 ) );
			$meta   = array( 'items' => array() );
			foreach ( $items as $it ) {
				$meta['items'][] = array(
					'service_id' => (int) $it['s']['id'],
					'name'       => (string) $it['s']['name'],
					'is_extra'   => ! empty( $it['extra'] ),
					'price_from' => (int) $it['s']['price_from'],
					'price_to'   => (int) $it['s']['price_to'],
				);
			}
			$wpdb->insert(
				MNS_DB::table( 'invoices' ),
				array(
					'order_id'        => $order_id,
					'account_user_id' => $account,
					'nurse_user_id'   => $nurse_id > 0 ? $nurse_id : null,
					'number'          => 'INV-' . self::order_code( $order_id ),
					'status'          => $paid ? 'paid' : 'unpaid',
					'amount'          => $total,
					'nurse_share'     => (int) round( $total * ( $share_pct / 100 ) ),
					'issued_at'       => $issued,
					'paid_at'         => $paid ? gmdate( 'Y-m-d H:i:s', strtotime( $issued . ' UTC' ) + mt_rand( 300, 86400 ) ) : null,
					'meta'            => wp_json_encode( $meta ),
					'created_at'      => $issued,
					'updated_at'      => $issued,
				)
			);
			$invoice_id = (int) $wpdb->insert_id;
			$log[]      = array( 'invoice', 'service_ended', 'invoiced', $issued );
			if ( $paid && $invoice_id > 0 ) {
				$method = isset( $force['method'] ) ? (string) $force['method'] : self::pick( array( 'zarinpal', 'zarinpal', 'zarinpal', 'zarinpal', 'zarinpal', 'zarinpal', 'wallet', 'wallet', 'split', 'split' ) );
				$wpdb->insert(
					MNS_DB::table( 'payments' ),
					array(
						'invoice_id'    => $invoice_id,
						'method'        => $method,
						'amount'        => $total,
						'tracking'      => 'wallet' === $method ? 'DEMO-' . $order_id : (string) mt_rand( 100000000, 999999999 ),
						'actor_user_id' => 0,
						'created_at'    => $issued,
					)
				);
				$log[] = array( 'pay', 'invoiced', 'paid', $issued );
			}
			if ( 'completed' === $status ) {
				$log[] = array( 'complete', 'paid', 'completed', (string) $completed );
			}
		}
		foreach ( $log as $l ) {
			$wpdb->insert(
				MNS_DB::table( 'order_log' ),
				array(
					'order_id'      => $order_id,
					'actor_user_id' => 0,
					'actor_role'    => 'system',
					'action'        => $l[0],
					'from_status'   => '' === $l[1] ? null : $l[1],
					'to_status'     => $l[2],
					'payload'       => wp_json_encode( array( 'demo' => 1 ) ),
					'created_at'    => $l[3],
				)
			);
		}
		unset( $eh, $now );
		return array(
			'order_id'   => $order_id,
			'invoice_id' => $invoice_id,
			'status'     => $status,
			'method'     => isset( $method ) ? (string) $method : '',
			'share'      => isset( $share_amount ) ? (int) $share_amount : 0,
			'account'    => $account,
			'nurse'      => $nurse_id,
			'ended'      => (string) $ended,
		);
	}

	/** @return array<int,string> */
	private static function open_slots(): array {
		$slots = MNS_Settings::get( 'slots' );
		if ( ! is_array( $slots ) ) {
			$slots = MNS_Settings::default_slots();
		}
		$open = array();
		foreach ( $slots as $s ) {
			if ( is_array( $s ) && empty( $s['closed'] ) && ! empty( $s['id'] ) ) {
				$open[] = (string) $s['id'];
			}
		}
		return empty( $open ) ? array( '8-12' ) : $open;
	}

	private static function order_code( int $order_id ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT code FROM ' . MNS_DB::table( 'orders' ) . ' WHERE id = %d', $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private static function unique_code(): string {
		global $wpdb;
		$digits = (int) MNS_Settings::get( 'order_code_digits' );
		if ( $digits < 5 ) {
			$digits = 5;
		}
		$min = (int) str_pad( '1', $digits, '0' );
		$max = (int) str_repeat( '9', $digits );
		for ( $i = 0; $i < 30; $i++ ) {
			$code = (string) random_int( $min, $max );
			$hit  = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s LIMIT 1', $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( ! $hit ) {
				return $code;
			}
		}
		throw MNS_Error::server( 'کد سفارش یکتا ساخته نشد.' );
	}

	/** @param array<int,string> $list List. */
	private static function pick( array $list ): string {
		return (string) $list[ mt_rand( 0, count( $list ) - 1 ) ];
	}

	private static function national_id( int $seed ): string {
		$base = str_pad( (string) abs( $seed % 1000000000 ), 9, '0', STR_PAD_LEFT );
		$sum  = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += (int) $base[ $i ] * ( 10 - $i );
		}
		$r = $sum % 11;
		return $base . (string) ( $r < 2 ? $r : 11 - $r );
	}

	private static function address( int $district ): string {
		$streets = array( 'ولیعصر', 'شریعتی', 'مطهری', 'پاسداران', 'گاندی', 'سعادت‌آباد', 'ستارخان', 'انقلاب', 'کریمخان', 'جردن', 'دماوند', 'آزادی', 'نیاوران', 'فرمانیه', 'شهرک غرب', 'امام‌حسین', 'قیطریه', 'سید خندان', 'تهرانپارس', 'ایران‌زمین' );
		$alleys  = array( 'شهید احمدی', 'گلها', 'نسترن', 'بهار', 'یاس', 'شقایق', 'ارغوان', 'مهر', 'سپیدار', 'کوثر' );
		return sprintf(
			'تهران، منطقه %s، خیابان %s، کوچه‌ی %s، پلاک %s، واحد %s',
			self::fa( $district ),
			self::pick( $streets ),
			self::pick( $alleys ),
			self::fa( mt_rand( 2, 120 ) ),
			self::fa( mt_rand( 1, 12 ) )
		);
	}

	private static function fa( int $n ): string {
		return strtr( (string) $n, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
	}

	/** @return array<int,string> */
	private static function female_first(): array {
		return array( 'زهرا', 'فاطمه', 'مریم', 'سمیه', 'سارا', 'نرگس', 'الهام', 'مینا', 'زینب', 'لیلا', 'پروین', 'شیرین', 'فرزانه', 'مهسا', 'نازنین', 'آزاده', 'سمیرا', 'معصومه', 'رقیه', 'عاطفه', 'مرضیه', 'فریبا', 'ناهید', 'شبنم', 'پریسا', 'شیدا', 'یاسمن', 'المیرا', 'سپیده', 'هانیه', 'مهشید', 'طاهره', 'نسرین', 'آیدا', 'بهاره', 'الناز', 'ندا', 'سحر', 'کتایون', 'محبوبه' );
	}

	/** @return array<int,string> */
	private static function male_first(): array {
		return array( 'علی', 'محمد', 'حسین', 'رضا', 'مهدی', 'امیر', 'حمید', 'سعید', 'مجتبی', 'پوریا', 'کامران', 'بهروز', 'احسان', 'مسعود', 'وحید', 'ناصر', 'آرش', 'سینا', 'کیان', 'بابک' );
	}

	/** @return array<int,string> */
	private static function last_names(): array {
		return array( 'محمدی', 'حسینی', 'رضایی', 'احمدی', 'کریمی', 'موسوی', 'جعفری', 'صادقی', 'حیدری', 'قاسمی', 'نوری', 'رحیمی', 'کاظمی', 'عباسی', 'علوی', 'فتحی', 'یزدانی', 'مرادی', 'اکبری', 'بابایی', 'شریفی', 'زارعی', 'طاهری', 'ملکی', 'نجفی', 'رستمی', 'خسروی', 'سلطانی', 'امینی', 'پناهی', 'هاشمی', 'میرزایی', 'قنبری', 'دهقان', 'توکلی', 'ابراهیمی', 'غلامی', 'سلیمانی', 'رضوی', 'تقوی' );
	}
}
