<?php
/**
 * Discount codes for the patient's course payment («کد تخفیف»).
 *
 * A code is percent or fixed (toman), with optional cap, minimum price, dates, total and per-person limits,
 * «first course only» and «only people who got it by SMS». The patient applies it on the payment box; it is
 * held on that course and counted as used only when the payment succeeds. A code that covers the whole price
 * finishes the payment without the gateway.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Coupons {

	private const DB_VERSION = 1;
	private const DB_OPTION  = 'mhc_coupons_db';

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 5 );
	}

	public static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'mhc_' . $name;
	}

	public static function maybe_install(): void {
		if ( (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cc = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::t( 'coupons' ) . " (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
code varchar(40) NOT NULL,
title varchar(120) NOT NULL DEFAULT '',
type varchar(8) NOT NULL DEFAULT 'percent',
value bigint(20) unsigned NOT NULL DEFAULT 0,
max_discount bigint(20) unsigned NOT NULL DEFAULT 0,
min_price bigint(20) unsigned NOT NULL DEFAULT 0,
starts_on date DEFAULT NULL,
ends_on date DEFAULT NULL,
usage_limit int(11) unsigned NOT NULL DEFAULT 0,
per_user_limit int(11) unsigned NOT NULL DEFAULT 1,
first_course_only tinyint(1) NOT NULL DEFAULT 0,
recipients_only tinyint(1) NOT NULL DEFAULT 0,
active tinyint(1) NOT NULL DEFAULT 1,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY code (code)
) {$cc};"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'coupon_uses' ) . " (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
coupon_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL,
status varchar(8) NOT NULL DEFAULT 'held',
list_price bigint(20) unsigned NOT NULL DEFAULT 0,
discount bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
used_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY course_id (course_id),
KEY coupon_status (coupon_id,status),
KEY user_id (user_id)
) {$cc};"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'coupon_sends' ) . " (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
coupon_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL,
phone varchar(20) NOT NULL DEFAULT '',
sent_by bigint(20) unsigned NOT NULL DEFAULT 0,
sent_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY coupon_user (coupon_id,user_id)
) {$cc};"
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::t( 'coupon_sends' ) ) ) ) {
			update_option( self::DB_OPTION, self::DB_VERSION, false );
		}
	}

	public static function ready(): bool {
		return (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERSION;
	}

	/* ------------------------------------------------------------------ codes */

	public static function normalize_code( string $raw ): string {
		if ( class_exists( 'MNS_Format', false ) ) {
			$raw = MNS_Format::to_latin_digits( $raw );
		}
		return strtoupper( (string) preg_replace( '/[^A-Za-z0-9\-]+/', '', $raw ) );
	}

	/** @return array<string,mixed>|null */
	public static function get( int $id ): ?array {
		if ( $id < 1 || ! self::ready() ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'coupons' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $row ) ? $row : null;
	}

	/** @return array<string,mixed>|null */
	public static function by_code( string $code ): ?array {
		$code = self::normalize_code( $code );
		if ( '' === $code || ! self::ready() ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'coupons' ) . ' WHERE code = %s', $code ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $row ) ? $row : null;
	}

	/** @return array<int,array<string,mixed>> Every code with its use count and total discount, newest first. */
	public static function all(): array {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		$c = self::t( 'coupons' );
		$u = self::t( 'coupon_uses' );
		$s = self::t( 'coupon_sends' );
		return (array) $wpdb->get_results( "SELECT c.*, ( SELECT COUNT(*) FROM {$u} WHERE coupon_id = c.id AND status = 'used' ) AS used, ( SELECT COALESCE(SUM(discount),0) FROM {$u} WHERE coupon_id = c.id AND status = 'used' ) AS given, ( SELECT COUNT(*) FROM {$s} WHERE coupon_id = c.id ) AS sent FROM {$c} c ORDER BY c.id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * @param array<string,mixed> $data Clean values (see MHC_Admin_Coupons::read_post()).
	 * @throws MNS_Error When the code is taken.
	 */
	public static function save( int $id, array $data ): int {
		global $wpdb;
		$c   = self::t( 'coupons' );
		$dup = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$c} WHERE code = %s AND id <> %d", $data['code'], $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $dup ) {
			throw MNS_Error::validation( 'این کد قبلاً ساخته شده است.', 'code' );
		}
		$now                = MHC_Clock::now_utc();
		$data['updated_at'] = $now;
		if ( $id > 0 ) {
			$wpdb->update( $c, $data, array( 'id' => $id ) );
		} else {
			$data['created_at'] = $now;
			$data['created_by'] = get_current_user_id();
			$wpdb->insert( $c, $data );
			$id = (int) $wpdb->insert_id;
		}
		if ( $id < 1 || '' !== (string) $wpdb->last_error ) {
			throw MNS_Error::server( 'ذخیره‌ی کد تخفیف ممکن نشد.' );
		}
		return $id;
	}

	public static function set_active( int $id, bool $on ): void {
		global $wpdb;
		$wpdb->update( self::t( 'coupons' ), array( 'active' => $on ? 1 : 0, 'updated_at' => MHC_Clock::now_utc() ), array( 'id' => $id ) );
	}

	/** A code nobody has used can be deleted; holds on unpaid courses go with it. */
	public static function delete( int $id ): bool {
		global $wpdb;
		$u = self::t( 'coupon_uses' );
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$u} WHERE coupon_id = %d AND status = 'used'", $id ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return false;
		}
		$wpdb->delete( $u, array( 'coupon_id' => $id ) );
		$wpdb->delete( self::t( 'coupon_sends' ), array( 'coupon_id' => $id ) );
		$wpdb->delete( self::t( 'coupons' ), array( 'id' => $id ) );
		return true;
	}

	/** «۲۰٪ (تا ۵۰٬۰۰۰ تومان)» or «۵۰٬۰۰۰ تومان». */
	public static function value_text( array $c ): string {
		$toman = static function ( int $n ): string {
			return class_exists( 'MNS_Format', false ) ? MNS_Format::toman( $n ) : number_format( $n ) . ' تومان';
		};
		$fa = static function ( string $s ): string {
			return class_exists( 'MNS_Format', false ) ? MNS_Format::digits( $s ) : $s;
		};
		if ( 'percent' === (string) $c['type'] ) {
			$text = $fa( (string) (int) $c['value'] ) . '٪';
			if ( (int) $c['max_discount'] > 0 ) {
				$text .= ' (تا ' . $toman( (int) $c['max_discount'] ) . ')';
			}
			return $text;
		}
		return $toman( (int) $c['value'] );
	}

	public static function jdate( ?string $ymd ): string {
		$ymd = (string) $ymd;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) || '0000-00-00' === $ymd ) {
			return '';
		}
		if ( class_exists( 'MNS_Admin_Ui', false ) ) {
			return MNS_Admin_Ui::jalali_ymd_input( $ymd );
		}
		return $ymd;
	}

	/** Gregorian Y-m-d in the site's timezone (wp_date() may answer in Jalali on this site). */
	private static function today( string $format = 'Y-m-d' ): string {
		return ( new DateTimeImmutable( '@' . MHC_Clock::now() ) )->setTimezone( wp_timezone() )->format( $format );
	}

	/** «فعال», «غیرفعال», «منقضی», «شروع نشده» or «ظرفیت تمام». */
	public static function state( array $c ): string {
		if ( empty( $c['active'] ) ) {
			return 'غیرفعال';
		}
		$today = self::today();
		if ( ! empty( $c['ends_on'] ) && $today > (string) $c['ends_on'] ) {
			return 'منقضی';
		}
		if ( ! empty( $c['starts_on'] ) && $today < (string) $c['starts_on'] ) {
			return 'شروع نشده';
		}
		if ( (int) $c['usage_limit'] > 0 && (int) ( $c['used'] ?? self::used_count( (int) $c['id'] ) ) >= (int) $c['usage_limit'] ) {
			return 'ظرفیت تمام';
		}
		return 'فعال';
	}

	private static function used_count( int $coupon_id, int $user_id = 0 ): int {
		global $wpdb;
		$u = self::t( 'coupon_uses' );
		if ( $user_id > 0 ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$u} WHERE coupon_id = %d AND user_id = %d AND status = 'used'", $coupon_id, $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$u} WHERE coupon_id = %d AND status = 'used'", $coupon_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* ------------------------------------------------------------------ checks and money */

	/**
	 * The discount this code gives on this course, or a refusal.
	 *
	 * @param array<string,mixed> $c      Coupon row.
	 * @param array<string,mixed> $course Course row (price = list price).
	 * @return int Discount in toman.
	 * @throws MNS_Error With the reason the code cannot be used.
	 */
	public static function check( array $c, array $course ): int {
		$user_id = (int) $course['patient_user_id'];
		$list    = (int) $course['price'];
		$today   = self::today();
		if ( empty( $c['active'] ) ) {
			throw MNS_Error::validation( 'این کد تخفیف فعال نیست.', 'code' );
		}
		if ( ! empty( $c['starts_on'] ) && $today < (string) $c['starts_on'] ) {
			throw MNS_Error::validation( 'اعتبار این کد از ' . self::jdate( (string) $c['starts_on'] ) . ' شروع می‌شود.', 'code' );
		}
		if ( ! empty( $c['ends_on'] ) && $today > (string) $c['ends_on'] ) {
			throw MNS_Error::validation( 'اعتبار این کد تمام شده است.', 'code' );
		}
		if ( (int) $c['usage_limit'] > 0 && self::used_count( (int) $c['id'] ) >= (int) $c['usage_limit'] ) {
			throw MNS_Error::validation( 'ظرفیت این کد تمام شده است.', 'code' );
		}
		if ( (int) $c['per_user_limit'] > 0 && self::used_count( (int) $c['id'], $user_id ) >= (int) $c['per_user_limit'] ) {
			throw MNS_Error::validation( 'شما قبلاً از این کد استفاده کرده‌اید.', 'code' );
		}
		if ( ! empty( $c['recipients_only'] ) && ! self::was_sent( (int) $c['id'], $user_id ) ) {
			throw MNS_Error::validation( 'این کد برای حساب شما نیست.', 'code' );
		}
		if ( ! empty( $c['first_course_only'] ) ) {
			global $wpdb;
			$t    = MHC_DB::table( 'courses' );
			$paid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE patient_user_id = %d AND paid_at IS NOT NULL AND id <> %d", $user_id, (int) $course['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $paid > 0 ) {
				throw MNS_Error::validation( 'این کد فقط برای اولین دوره است.', 'code' );
			}
		}
		if ( (int) $c['min_price'] > 0 && $list < (int) $c['min_price'] ) {
			throw MNS_Error::validation( 'این کد برای دوره‌های ' . MNS_Format::toman( (int) $c['min_price'] ) . ' به بالا است.', 'code' );
		}
		if ( 'percent' === (string) $c['type'] ) {
			$off = (int) floor( $list * min( 100, (int) $c['value'] ) / 100 );
			if ( (int) $c['max_discount'] > 0 ) {
				$off = min( $off, (int) $c['max_discount'] );
			}
		} else {
			$off = min( $list, (int) $c['value'] );
		}
		$final = $list - $off;
		// The gateway takes no tiny amounts: anything left is at least the online minimum, or nothing.
		if ( $final > 0 && $final < MHC_Payments::MIN_ONLINE ) {
			$off = max( 0, $list - MHC_Payments::MIN_ONLINE );
		}
		return max( 0, $off );
	}

	/**
	 * What the course costs now: list price, held code and the discount.
	 *
	 * @param array<string,mixed> $course Course row.
	 * @return array{list:int,discount:int,final:int,code:string,coupon_id:int,value:string}
	 */
	public static function quote( array $course ): array {
		$list = (int) $course['price'];
		$out  = array( 'list' => $list, 'discount' => 0, 'final' => $list, 'code' => '', 'coupon_id' => 0, 'value' => '' );
		if ( ! self::ready() ) {
			return $out;
		}
		$hold = self::hold_of( (int) $course['id'] );
		if ( ! $hold || 'held' !== (string) $hold['status'] ) {
			return $out;
		}
		$c = self::get( (int) $hold['coupon_id'] );
		if ( ! $c ) {
			self::release( (int) $course['id'] );
			return $out;
		}
		try {
			$off = self::check( $c, $course );
		} catch ( MNS_Error $e ) {
			// The code stopped working (dates, limits): the course goes back to its full price.
			self::release( (int) $course['id'] );
			return $out;
		}
		return array( 'list' => $list, 'discount' => $off, 'final' => $list - $off, 'code' => (string) $c['code'], 'coupon_id' => (int) $c['id'], 'value' => self::value_text( $c ) );
	}

	/** @return array<string,mixed>|null */
	private static function hold_of( int $course_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'coupon_uses' ) . ' WHERE course_id = %d', $course_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $row ) ? $row : null;
	}

	/**
	 * The patient applies a code on an unpaid course.
	 *
	 * @param array<string,mixed> $course Course row (already checked: owner, pending_payment).
	 * @return array{list:int,discount:int,final:int,code:string,coupon_id:int,value:string}
	 * @throws MNS_Error With the reason.
	 */
	public static function apply( array $course, string $code ): array {
		if ( ! self::ready() ) {
			throw MNS_Error::validation( 'کد تخفیف در دسترس نیست.', 'code' );
		}
		$code = self::normalize_code( $code );
		if ( '' === $code ) {
			throw MNS_Error::validation( 'کد تخفیف را بنویسید.', 'code' );
		}
		$c = self::by_code( $code );
		if ( ! $c ) {
			throw MNS_Error::validation( 'این کد تخفیف پیدا نشد.', 'code' );
		}
		$off = self::check( $c, $course );
		if ( $off < 1 ) {
			throw MNS_Error::validation( 'این کد روی این دوره تخفیفی نمی‌دهد.', 'code' );
		}
		global $wpdb;
		$u = self::t( 'coupon_uses' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$u} WHERE course_id = %d AND status = 'held'", (int) $course['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->insert(
			$u,
			array(
				'coupon_id'  => (int) $c['id'],
				'user_id'    => (int) $course['patient_user_id'],
				'course_id'  => (int) $course['id'],
				'status'     => 'held',
				'list_price' => (int) $course['price'],
				'discount'   => $off,
				'created_at' => MHC_Clock::now_utc(),
			)
		);
		return self::quote( $course );
	}

	public static function release( int $course_id ): void {
		global $wpdb;
		$u = self::t( 'coupon_uses' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$u} WHERE course_id = %d AND status = 'held'", $course_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Payment succeeded: the held code counts as used, with the discount actually given. */
	public static function consume( int $course_id, ?int $discount = null ): void {
		if ( ! self::ready() ) {
			return;
		}
		global $wpdb;
		$set = array( 'status' => 'used', 'used_at' => MHC_Clock::now_utc() );
		if ( null !== $discount ) {
			$set['discount'] = $discount;
		}
		$wpdb->update( self::t( 'coupon_uses' ), $set, array( 'course_id' => $course_id, 'status' => 'held' ) );
	}

	/** @return array<int,array<string,mixed>> Uses of one code (paid courses), newest first. */
	public static function uses( int $coupon_id, int $limit = 50 ): array {
		global $wpdb;
		$u = self::t( 'coupon_uses' );
		$t = MHC_DB::table( 'courses' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT u.*, c.number FROM {$u} u LEFT JOIN {$t} c ON c.id = u.course_id WHERE u.coupon_id = %d AND u.status = 'used' ORDER BY u.used_at DESC LIMIT %d", $coupon_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* ------------------------------------------------------------------ SMS */

	public static function was_sent( int $coupon_id, int $user_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'coupon_sends' ) . ' WHERE coupon_id = %d AND user_id = %d', $coupon_id, $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** @return array<int,string> user_id => sent_at (UTC) for one code. */
	public static function sent_map( int $coupon_id ): array {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, sent_at FROM ' . self::t( 'coupon_sends' ) . ' WHERE coupon_id = %d', $coupon_id ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$out[ (int) $r['user_id'] ] = (string) $r['sent_at'];
		}
		return $out;
	}

	/**
	 * People the admin can text: every account with a club patient file or a course.
	 *
	 * @return array<int,array{user_id:int,name:string,phone:string,courses:int,paid:int,pending:int}>
	 */
	public static function audience(): array {
		global $wpdb;
		$courses  = MHC_DB::table( 'courses' );
		$patients = MHC_DB::table( 'patients' );
		$rows     = (array) $wpdb->get_results(
			"SELECT x.user_id, COUNT(c.id) AS courses, SUM(c.paid_at IS NOT NULL) AS paid, SUM(c.status = 'pending_payment') AS pending FROM ( SELECT DISTINCT user_id FROM {$patients} WHERE user_id > 0 UNION SELECT DISTINCT patient_user_id FROM {$courses} WHERE patient_user_id > 0 ) x LEFT JOIN {$courses} c ON c.patient_user_id = x.user_id GROUP BY x.user_id ORDER BY MAX(c.id) DESC, x.user_id DESC LIMIT 3000", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $r ) {
			$uid  = (int) $r['user_id'];
			$user = get_userdata( $uid );
			if ( ! $user ) {
				continue;
			}
			$name  = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
			$out[] = array(
				'user_id' => $uid,
				'name'    => '' !== $name ? $name : (string) $user->display_name,
				'phone'   => MHC_Sms::user_phone( $uid ),
				'courses' => (int) $r['courses'],
				'paid'    => (int) $r['paid'],
				'pending' => (int) $r['pending'],
			);
		}
		return $out;
	}

	/**
	 * Text the code to these accounts (through the SMS queue) and remember who got it.
	 *
	 * @param array<int,int> $user_ids Accounts.
	 * @return array{sent:int,no_phone:int}
	 */
	public static function send( array $c, array $user_ids ): array {
		global $wpdb;
		$sent    = 0;
		$no      = 0;
		$expires = ! empty( $c['ends_on'] ) ? 'اعتبار تا ' . self::jdate( (string) $c['ends_on'] ) . '.' : '';
		foreach ( array_unique( array_map( 'absint', $user_ids ) ) as $uid ) {
			$user = $uid ? get_userdata( $uid ) : false;
			if ( ! $user ) {
				continue;
			}
			$phone = MHC_Sms::user_phone( $uid );
			if ( '' === $phone ) {
				++$no;
				continue;
			}
			$name = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
			MHC_Sms::send(
				'patient_coupon',
				$phone,
				array(
					'name'     => '' !== $name ? $name : 'کاربر',
					'code'     => (string) $c['code'],
					'discount' => self::value_text( $c ),
					'expires'  => $expires,
				),
				'mhc:coupon:' . (int) $c['id'] . ':' . $uid . ':' . self::today( 'Ymd' )
			);
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::t( 'coupon_sends' ) . ' (coupon_id, user_id, phone, sent_by, sent_at) VALUES (%d, %d, %s, %d, %s) ON DUPLICATE KEY UPDATE phone = VALUES(phone), sent_by = VALUES(sent_by), sent_at = VALUES(sent_at)', (int) $c['id'], $uid, $phone, get_current_user_id(), MHC_Clock::now_utc() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			++$sent;
		}
		return array( 'sent' => $sent, 'no_phone' => $no );
	}
}
