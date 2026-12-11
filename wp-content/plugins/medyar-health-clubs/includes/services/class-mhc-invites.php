<?php
/**
 * Doctor invite links, SMS invites, signed mhc_ref cookie, and click tracking.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Invites {

	public const COOKIE_NAME = 'mhc_ref';
	public const META_KEY    = 'mhc_bp_ref';
	public const QV_INVITE   = 'mhc_i';
	public const QV_CHANNEL  = 'mhc_ch';

	public static function boot(): void {
		// Click capture runs from MHC_Rewrite; here the referral is tied to the account once the visitor logs in.
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 20, 2 );
		add_action( 'user_register', array( __CLASS__, 'attach_cookie_to_user' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'attach_current' ), 1 );
	}

	/**
	 * @param array<string,mixed> $doctor Doctor row.
	 */
	public static function invite_url_for_doctor( array $doctor, int $invite_id = 0 ): string {
		$code = trim( (string) ( $doctor['invite_code'] ?? '' ) );
		if ( '' === $code ) {
			return '';
		}
		$url = MHC_Pages::invite_url( $code );
		if ( $invite_id > 0 ) {
			$url = add_query_arg( self::QV_INVITE, (string) $invite_id, $url );
		}
		return $url;
	}

	/**
	 * Display form without scheme (mockups).
	 */
	public static function display_url( string $url ): string {
		$url = preg_replace( '#^https?://#i', '', $url );
		return is_string( $url ) ? untrailingslashit( $url ) : '';
	}

	/**
	 * @return array{start:string,end:string} UTC datetimes for Tehran «today».
	 */
	public static function today_utc_bounds(): array {
		$tz = new DateTimeZone( MHC_Clock::tz() );
		$now = ( new DateTimeImmutable( '@' . MHC_Clock::now() ) )->setTimezone( $tz );
		$start = $now->setTime( 0, 0, 0 );
		$end   = $start->modify( '+1 day' );
		$utc   = new DateTimeZone( 'UTC' );
		return array(
			'start' => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'end'   => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
		);
	}

	public static function daily_limit(): int {
		$n = (int) MHC_Settings::get( 'invite_sms_daily_limit' );
		return $n > 0 ? $n : 10;
	}

	public static function valid_days(): int {
		$n = (int) MHC_Settings::get( 'invite_valid_days' );
		return $n > 0 ? $n : 7;
	}

	public static function sms_sent_today( int $doctor_id ): int {
		if ( $doctor_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return 0;
		}
		$bounds = self::today_utc_bounds();
		global $wpdb;
		$t = MHC_DB::table( 'invites' );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t} WHERE doctor_id = %d AND channel = %s AND created_at >= %s AND created_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id,
				'sms',
				$bounds['start'],
				$bounds['end']
			)
		);
	}

	public static function phone_invited_today( int $doctor_id, string $phone ): bool {
		$phone = MHC_Sms::normalize_phone( $phone );
		if ( '' === $phone || $doctor_id < 1 ) {
			return false;
		}
		$bounds = self::today_utc_bounds();
		global $wpdb;
		$t = MHC_DB::table( 'invites' );
		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$t} WHERE doctor_id = %d AND channel = %s AND phone = %s AND created_at >= %s AND created_at < %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id,
				'sms',
				$phone,
				$bounds['start'],
				$bounds['end']
			)
		);
		return $id > 0;
	}

	/**
	 * @return array{ok:bool,message:string,invite_id?:int,sent?:int,limit?:int}
	 */
	public static function send_sms_invite( array $doctor, string $phone ): array {
		$doctor_id = (int) ( $doctor['id'] ?? 0 );
		$code      = trim( (string) ( $doctor['invite_code'] ?? '' ) );
		$phone     = MHC_Sms::normalize_phone( $phone );
		$limit     = self::daily_limit();
		$sent      = self::sms_sent_today( $doctor_id );

		if ( $doctor_id < 1 || '' === $code || 'approved' !== (string) ( $doctor['status'] ?? '' ) ) {
			return array(
				'ok'      => false,
				'message' => 'لینک دعوت در دسترس نیست.',
				'sent'    => $sent,
				'limit'   => $limit,
			);
		}
		if ( '' === $phone ) {
			return array(
				'ok'      => false,
				'message' => 'شماره موبایل معتبر نیست.',
				'sent'    => $sent,
				'limit'   => $limit,
			);
		}
		if ( $sent >= $limit ) {
			return array(
				'ok'      => false,
				'message' => sprintf( 'امروز به سقف %s پیامک دعوت رسیده‌اید. فردا دوباره می‌توانید بفرستید.', class_exists( 'MNS_Format', false ) ? MNS_Format::digits( (string) $limit ) : (string) $limit ),
				'sent'    => $sent,
				'limit'   => $limit,
			);
		}
		if ( self::phone_invited_today( $doctor_id, $phone ) ) {
			return array(
				'ok'      => false,
				'message' => 'امروز برای این شماره پیامک دعوت فرستاده‌اید.',
				'sent'    => $sent,
				'limit'   => $limit,
			);
		}

		$now = MHC_Clock::now_utc();
		$exp = gmdate( 'Y-m-d H:i:s', MHC_Clock::now() + self::valid_days() * DAY_IN_SECONDS );
		global $wpdb;
		$table = MHC_DB::table( 'invites' );
		$ok = $wpdb->insert(
			$table,
			array(
				'club'       => 'bp',
				'doctor_id'  => $doctor_id,
				'channel'    => 'sms',
				'phone'      => $phone,
				'status'     => 'sent',
				'expires_at' => $exp,
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return array(
				'ok'      => false,
				'message' => 'ثبت دعوت ممکن نشد.',
				'sent'    => $sent,
				'limit'   => $limit,
			);
		}
		$invite_id = (int) $wpdb->insert_id;
		$url       = self::invite_url_for_doctor( $doctor, $invite_id );
		$doctor_nm = trim( (string) ( $doctor['first_name'] ?? '' ) . ' ' . (string) ( $doctor['last_name'] ?? '' ) );
		if ( '' === $doctor_nm ) {
			$doctor_nm = 'پزشک';
		}
		// Strip leading «دکتر» so template «دکتر {doctor}…» does not double the title.
		$doctor_nm = preg_replace( '/^\s*دکتر\s+/u', '', $doctor_nm );
		$doctor_nm = is_string( $doctor_nm ) && '' !== trim( $doctor_nm ) ? trim( $doctor_nm ) : 'پزشک';
		MHC_Sms::send(
			'patient_invited',
			$phone,
			array(
				'doctor' => $doctor_nm,
				'code'   => strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) ( $doctor['invite_code'] ?? '' ) ) ?? '' ),
				'invite' => (string) $invite_id,
				'url'    => $url,
			),
			'mhc:patient_invited:' . $invite_id
		);
		MHC_Audit::log(
			'invite_sms',
			'invite',
			$invite_id,
			null,
			array(
				'doctor_id' => $doctor_id,
				'phone'     => $phone,
			)
		);

		return array(
			'ok'        => true,
			'message'   => 'پیامک دعوت ثبت شد.',
			'invite_id' => $invite_id,
			'sent'      => $sent + 1,
			'limit'     => $limit,
		);
	}

	/**
	 * Resolve approved doctor by invite code, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function doctor_by_code( string $code ): ?array {
		$code = strtoupper( trim( $code ) );
		if ( '' === $code || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t   = MHC_DB::table( 'doctors' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE invite_code = %s AND club = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$code,
				'bp'
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Whether the invite landing may activate for this doctor row.
	 *
	 * @param array<string,mixed>|null $doctor Doctor row.
	 */
	public static function code_is_active( ?array $doctor ): bool {
		if ( ! is_array( $doctor ) ) {
			return false;
		}
		return 'approved' === (string) ( $doctor['status'] ?? '' )
			&& '' !== trim( (string) ( $doctor['invite_code'] ?? '' ) );
	}

	/**
	 * Record a click: create/update invite, set signed cookie, optional user meta.
	 *
	 * @param array<string,mixed> $doctor Doctor row (must be active).
	 * @return array{ok:bool,invite_id:int,channel:string}
	 */
	public static function record_click( array $doctor, int $invite_id = 0, string $channel_hint = '' ): array {
		$doctor_id = (int) ( $doctor['id'] ?? 0 );
		$code      = trim( (string) ( $doctor['invite_code'] ?? '' ) );
		$channel   = ( 'sms' === $channel_hint ) ? 'sms' : 'link';
		$user_id   = get_current_user_id();
		$now       = MHC_Clock::now_utc();
		$exp_ts    = MHC_Clock::now() + self::valid_days() * DAY_IN_SECONDS;
		$exp       = gmdate( 'Y-m-d H:i:s', $exp_ts );

		global $wpdb;
		$table = MHC_DB::table( 'invites' );

		$row = null;
		if ( $invite_id > 0 ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE id = %d AND doctor_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$invite_id,
					$doctor_id
				),
				ARRAY_A
			);
		}

		if ( is_array( $row ) ) {
			$channel = (string) ( $row['channel'] ?? $channel );
			$update  = array(
				'clicked_at' => $now,
				'updated_at' => $now,
				'expires_at' => $exp,
				'status'     => 'clicked',
			);
			$formats = array( '%s', '%s', '%s', '%s' );
			if ( $user_id > 0 && empty( $row['user_id'] ) ) {
				$update['user_id'] = $user_id;
				$formats[]         = '%d';
			}
			$wpdb->update( $table, $update, array( 'id' => $invite_id ), $formats, array( '%d' ) );
		} else {
			$insert = array(
				'club'       => 'bp',
				'doctor_id'  => $doctor_id,
				'channel'    => $channel,
				'clicked_at' => $now,
				'status'     => 'clicked',
				'expires_at' => $exp,
				'created_at' => $now,
				'updated_at' => $now,
			);
			$formats = array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' );
			if ( $user_id > 0 ) {
				$insert['user_id'] = $user_id;
				$formats[]         = '%d';
			}
			$wpdb->insert( $table, $insert, $formats );
			$invite_id = (int) $wpdb->insert_id;
		}

		self::set_cookie( $code, $invite_id, $doctor_id, $exp_ts );
		if ( $user_id > 0 ) {
			update_user_meta(
				$user_id,
				self::META_KEY,
				array(
					'code'       => $code,
					'doctor_id'  => $doctor_id,
					'invite_id'  => $invite_id,
					'clicked_at' => $now,
					'expires_at' => $exp,
				)
			);
		}

		return array(
			'ok'        => true,
			'invite_id' => $invite_id,
			'channel'   => $channel,
		);
	}

	public static function set_cookie( string $code, int $invite_id, int $doctor_id, int $expires_ts ): void {
		$payload = self::sign_payload( $code, $invite_id, $doctor_id, $expires_ts );
		$path    = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
		$domain  = defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '';
		$secure  = is_ssl();
		if ( PHP_VERSION_ID >= 70300 ) {
			setcookie(
				self::COOKIE_NAME,
				$payload,
				array(
					'expires'  => $expires_ts,
					'path'     => $path,
					'domain'   => $domain,
					'secure'   => $secure,
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		} else {
			setcookie( self::COOKIE_NAME, $payload, $expires_ts, $path, $domain, $secure, true );
		}
		$_COOKIE[ self::COOKIE_NAME ] = $payload;
	}

	private static function sign_payload( string $code, int $invite_id, int $doctor_id, int $expires_ts ): string {
		$base = strtoupper( $code ) . '|' . $invite_id . '|' . $doctor_id . '|' . $expires_ts;
		$sig  = hash_hmac( 'sha256', $base, wp_salt( 'auth' ) );
		return rawurlencode( $base . '|' . $sig );
	}

	/**
	 * @return array{code:string,invite_id:int,doctor_id:int,expires:int}|null
	 */
	public static function read_cookie(): ?array {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_scalar( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return null;
		}
		$raw   = rawurldecode( wp_unslash( (string) $_COOKIE[ self::COOKIE_NAME ] ) );
		$parts = explode( '|', $raw );
		if ( count( $parts ) < 5 ) {
			return null;
		}
		$code      = strtoupper( (string) $parts[0] );
		$invite_id = (int) $parts[1];
		$doctor_id = (int) $parts[2];
		$expires   = (int) $parts[3];
		$sig       = (string) $parts[4];
		$base      = $code . '|' . $invite_id . '|' . $doctor_id . '|' . $expires;
		$expect    = hash_hmac( 'sha256', $base, wp_salt( 'auth' ) );
		if ( ! hash_equals( $expect, $sig ) ) {
			return null;
		}
		if ( $expires < MHC_Clock::now() ) {
			return null;
		}
		return array(
			'code'      => $code,
			'invite_id' => $invite_id,
			'doctor_id' => $doctor_id,
			'expires'   => $expires,
		);
	}

	/*
	 * Keeping the referring doctor (same idea as the affiliate plugin's inviter code): the signed cookie is set
	 * when the invite link is opened; the moment the visitor is logged in (login, new account, or any later visit
	 * with the cookie) it is also stored on the account. So a patient who browses first, signs up days later, or
	 * comes back on another device still lands with the same doctor until the invite expires.
	 */

	/** Copy a valid referral cookie onto the logged-in account (and the invite row). */
	public static function attach_cookie_to_user( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		$ref = self::read_cookie();
		if ( ! $ref || empty( $ref['doctor_id'] ) ) {
			return;
		}
		$have = get_user_meta( $user_id, self::META_KEY, true );
		if ( is_array( $have ) && (int) ( $have['doctor_id'] ?? 0 ) === (int) $ref['doctor_id'] && (int) ( $have['invite_id'] ?? 0 ) === (int) $ref['invite_id'] ) {
			return;
		}
		update_user_meta(
			$user_id,
			self::META_KEY,
			array(
				'code'       => (string) $ref['code'],
				'doctor_id'  => (int) $ref['doctor_id'],
				'invite_id'  => (int) $ref['invite_id'],
				'clicked_at' => MHC_Clock::now_utc(),
				'expires_at' => gmdate( 'Y-m-d H:i:s', (int) $ref['expires'] ),
			)
		);
		if ( (int) $ref['invite_id'] > 0 && MHC_Migrations::tables_ready() ) {
			global $wpdb;
			$t = MHC_DB::table( 'invites' );
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET user_id = %d, updated_at = %s WHERE id = %d AND (user_id IS NULL OR user_id = 0)", $user_id, MHC_Clock::now_utc(), (int) $ref['invite_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/** @param string $login Login. @param WP_User $user User. */
	public static function on_login( $login, $user ): void {
		if ( $user instanceof WP_User ) {
			self::attach_cookie_to_user( (int) $user->ID );
		}
	}

	/** Every front-end request of a logged-in visitor who carries the cookie (covers OTP logins without wp_login). */
	public static function attach_current(): void {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_user_logged_in() || wp_doing_ajax() ) {
			return;
		}
		self::attach_cookie_to_user( get_current_user_id() );
	}

	/**
	 * The referral that applies now: the cookie, else the one saved on the account while it is still valid.
	 *
	 * @return array{code:string,invite_id:int,doctor_id:int,expires:int}|null
	 */
	public static function current_ref( int $user_id = 0 ): ?array {
		$ref = self::read_cookie();
		if ( $ref ) {
			return $ref;
		}
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return null;
		}
		$m = get_user_meta( $user_id, self::META_KEY, true );
		if ( ! is_array( $m ) || empty( $m['doctor_id'] ) ) {
			return null;
		}
		$exp = (int) strtotime( (string) ( $m['expires_at'] ?? '' ) . ' UTC' );
		if ( $exp <= 0 || $exp < MHC_Clock::now() ) {
			return null;
		}
		return array(
			'code'      => strtoupper( (string) ( $m['code'] ?? '' ) ),
			'invite_id' => (int) ( $m['invite_id'] ?? 0 ),
			'doctor_id' => (int) $m['doctor_id'],
			'expires'   => $exp,
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_for_doctor( int $doctor_id, int $limit = 50 ): array {
		if ( $doctor_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$t = MHC_DB::table( 'invites' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE doctor_id = %d ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$doctor_id,
				max( 1, min( 200, $limit ) )
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Invite status label for UI.
	 */
	public static function status_label( string $status ): string {
		$map = array(
			'sent'       => 'ارسال شد',
			'clicked'    => 'لینک باز شد',
			'registered' => 'ثبت‌نام کرد · در انتظار پرداخت',
			'paid'       => 'پرداخت کرد',
			'expired'    => 'منقضی شد',
		);
		return $map[ $status ] ?? $status;
	}

	public static function status_badge_class( string $status ): string {
		switch ( $status ) {
			case 'paid':
				return 'bp-badge--ok';
			case 'registered':
				return 'bp-badge--warn';
			case 'expired':
				return 'bp-badge--muted';
			case 'clicked':
				return 'bp-badge--navy';
			default:
				return '';
		}
	}

	/**
	 * Placeholder hook for phase 4: notify doctor when patient registers via link.
	 *
	 * @param array<string,mixed> $doctor Doctor row.
	 */
	public static function notify_doctor_patient_registered( array $doctor, int $patient_user_id = 0 ): void {
		$user_id = (int) ( $doctor['user_id'] ?? 0 );
		$patient = $patient_user_id > 0 ? get_userdata( $patient_user_id ) : false;
		$pname   = $patient ? trim( $patient->first_name . ' ' . $patient->last_name ) : '';
		MHC_Sms::send(
			'doctor_patient_registered',
			MHC_Sms::user_phone( $user_id ),
			array(
				'patient' => '' !== $pname ? $pname : 'جدید',
				'url'     => MHC_Pages::panel_url( 'doctor', 'patients' ),
			),
			'mhc:doctor_patient_registered:' . (int) ( $doctor['id'] ?? 0 ) . ':' . MHC_Clock::now()
		);
	}
}
