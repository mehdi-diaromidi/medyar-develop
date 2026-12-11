<?php
/**
 * Prescriptions (D-06 write → prescribed + SMS). Immutable after create.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Prescriptions {

	public const ROUTES = array(
		'oral'       => 'خوراکی',
		'inhaled'    => 'استنشاقی',
		'injection'  => 'تزریقی',
		'topical'    => 'موضعی',
		'sublingual' => 'زیرزبانی',
	);

	public const FREQS = array(
		'1d' => 'روزی ۱ بار',
		'2d' => 'روزی ۲ بار',
		'3d' => 'روزی ۳ بار',
		'4d' => 'روزی ۴ بار',
		'qod'=> 'یک روز در میان',
		'prn'=> 'در صورت نیاز',
	);

	public const TIMES = array(
		'morning' => 'صبح',
		'noon'    => 'ظهر',
		'evening' => 'عصر',
		'night'   => 'شب',
		'bedtime' => 'قبل خواب',
		'with_meal' => 'همراه غذا',
	);

	/**
	 * @return array<string,mixed>|null
	 */
	public static function for_course( int $course_id ): ?array {
		if ( $course_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t = MHC_DB::table( 'prescriptions' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE course_id = %d ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$course_id
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		$row['items'] = self::decode_items( (string) ( $row['items'] ?? '' ) );
		return $row;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		if ( $id < 1 || ! MHC_Migrations::tables_ready() ) {
			return null;
		}
		global $wpdb;
		$t = MHC_DB::table( 'prescriptions' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d LIMIT 1", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		$row['items'] = self::decode_items( (string) ( $row['items'] ?? '' ) );
		return $row;
	}

	/**
	 * Create prescription for a course in review. Transitions to prescribed.
	 *
	 * @param array<string,mixed> $input items, tracking_code, valid_until, message.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create( int $course_id, int $doctor_user_id, array $input ) {
		$course = MHC_Doctor_Decisions::owned_course( $course_id, $doctor_user_id );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		if ( self::for_course( $course_id ) ) {
			return new WP_Error( 'mhc_rx', 'برای این دوره قبلاً نسخه ثبت شده و قابل تغییر نیست.' );
		}
		if ( 'review' !== (string) ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'mhc_rx', 'فقط در وضعیت بررسی پزشک می‌توان نسخه نوشت.' );
		}

		$items = self::sanitize_items( $input['items'] ?? array() );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		$tracking = self::latin_digits( sanitize_text_field( (string) ( $input['tracking_code'] ?? '' ) ) );
		$tracking = preg_replace( '/\s+/', '', $tracking ?? '' ) ?? '';
		if ( '' === $tracking ) {
			return new WP_Error( 'mhc_rx', 'کد پیگیری نسخه الزامی است.' );
		}
		$valid = self::parse_valid_until( (string) ( $input['valid_until'] ?? '' ) );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$message = sanitize_textarea_field( (string) ( $input['message'] ?? '' ) );
		$number  = self::next_number();
		$now     = MHC_Clock::now_utc();

		global $wpdb;
		$table = MHC_DB::table( 'prescriptions' );
		$ok    = $wpdb->insert(
			$table,
			array(
				'club'          => 'bp',
				'course_id'     => $course_id,
				'number'        => $number,
				'items'         => wp_json_encode( $items, JSON_UNESCAPED_UNICODE ),
				'tracking_code' => $tracking,
				'valid_until'   => $valid,
				'message'       => $message,
				'created_by'    => $doctor_user_id,
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new WP_Error( 'mhc_rx', 'ذخیره‌ی نسخه ممکن نشد.' );
		}
		$rx_id = (int) $wpdb->insert_id;

		$updated = MHC_Course_Machine::transition(
			$course_id,
			'prescribed',
			array(
				'decision'       => 'rx',
				'doctor_message' => $message,
				'decided_at'     => $now,
			)
		);
		if ( is_wp_error( $updated ) ) {
			$wpdb->delete( $table, array( 'id' => $rx_id ), array( '%d' ) );
			return $updated;
		}

		MHC_Audit::log(
			'rx_created',
			'prescription',
			$rx_id,
			null,
			array(
				'course_id' => $course_id,
				'number'    => $number,
			)
		);

		self::sms_patient( $updated );

		$rx = self::get( $rx_id );
		return array(
			'prescription' => $rx,
			'course'       => $updated,
		);
	}

	/**
	 * Latin drug-name suggestions from this doctor's prior prescriptions.
	 *
	 * @return array<int,string>
	 */
	public static function suggest_names( int $doctor_user_id, int $limit = 40 ): array {
		if ( $doctor_user_id < 1 || ! MHC_Migrations::tables_ready() ) {
			return array();
		}
		global $wpdb;
		$rx = MHC_DB::table( 'prescriptions' );
		$ct = MHC_DB::table( 'courses' );
		$dt = MHC_DB::table( 'doctors' );
		$doc = $wpdb->get_row(
			$wpdb->prepare( "SELECT id FROM {$dt} WHERE user_id = %d LIMIT 1", $doctor_user_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$did = (int) ( $doc['id'] ?? 0 );
		if ( $did < 1 ) {
			return array();
		}
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.items FROM {$rx} p
				INNER JOIN {$ct} c ON c.id = p.course_id
				WHERE c.doctor_id = %d
				ORDER BY p.id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$did,
				max( 5, $limit )
			)
		);
		$out = array();
		foreach ( (array) $rows as $json ) {
			foreach ( self::decode_items( (string) $json ) as $item ) {
				$name = trim( (string) ( $item['name_en'] ?? '' ) );
				if ( '' !== $name ) {
					$out[ $name ] = $name;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * @param mixed $raw Raw items.
	 * @return array<int,array<string,string>>|\WP_Error
	 */
	private static function sanitize_items( $raw ) {
		if ( ! is_array( $raw ) || ! $raw ) {
			return new WP_Error( 'mhc_rx', 'حداقل یک دارو لازم است.' );
		}
		$out = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name_en = sanitize_text_field( (string) ( $row['name_en'] ?? '' ) );
			$name_fa = sanitize_text_field( (string) ( $row['name_fa'] ?? '' ) );
			$dose    = sanitize_text_field( (string) ( $row['dose'] ?? '' ) );
			$route   = sanitize_key( (string) ( $row['route'] ?? 'oral' ) );
			$freq    = sanitize_key( (string) ( $row['freq'] ?? '1d' ) );
			$time    = sanitize_key( (string) ( $row['time'] ?? 'morning' ) );
			$duration = sanitize_text_field( (string) ( $row['duration'] ?? '' ) );
			$note    = sanitize_text_field( (string) ( $row['note'] ?? '' ) );
			if ( '' === $name_en || '' === $dose || '' === $duration ) {
				return new WP_Error( 'mhc_rx', 'نام لاتین، دوز و مدت هر دارو الزامی است.' );
			}
			if ( ! isset( self::ROUTES[ $route ] ) ) {
				$route = 'oral';
			}
			if ( ! isset( self::FREQS[ $freq ] ) ) {
				$freq = '1d';
			}
			if ( ! isset( self::TIMES[ $time ] ) ) {
				$time = 'morning';
			}
			$out[] = array(
				'name_en'  => $name_en,
				'name_fa'  => $name_fa,
				'dose'     => $dose,
				'route'    => $route,
				'freq'     => $freq,
				'time'     => $time,
				'duration' => $duration,
				'note'     => $note,
			);
		}
		if ( ! $out ) {
			return new WP_Error( 'mhc_rx', 'حداقل یک دارو لازم است.' );
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	private static function decode_items( string $json ): array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( $data as $row ) {
			if ( is_array( $row ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * @return string|\WP_Error Y-m-d
	 */
	private static function parse_valid_until( string $raw ) {
		$raw = trim( self::latin_digits( $raw ) );
		if ( '' === $raw ) {
			return new WP_Error( 'mhc_rx', 'تاریخ اعتبار الزامی است.' );
		}
		// Already gregorian Y-m-d.
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) ) {
			return sprintf( '%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3] );
		}
		// Jalali YYYY/MM/DD (years ~1300–1600) or already-latin digits.
		if ( preg_match( '/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $raw, $m ) ) {
			$y = (int) $m[1];
			$mo = (int) $m[2];
			$d  = (int) $m[3];
			// Jalali range used in product UI.
			if ( $y >= 1300 && $y <= 1600 ) {
				if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'j2g' ) ) ) {
					list( $gy, $gm, $gd ) = MNS_Format::j2g( $y, $mo, $d );
					return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
				}
				return new WP_Error( 'mhc_rx', 'تبدیل تاریخ اعتبار ممکن نشد.' );
			}
			return new WP_Error( 'mhc_rx', 'تاریخ اعتبار نامعتبر است.' );
		}
		return new WP_Error( 'mhc_rx', 'تاریخ اعتبار نامعتبر است.' );
	}

	private static function next_number(): string {
		$jy = 1405;
		if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'g2j' ) ) ) {
			$dt = ( new DateTimeImmutable( '@' . MHC_Clock::now() ) )->setTimezone( new DateTimeZone( MHC_Clock::tz() ) );
			list( $jy ) = MNS_Format::g2j( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
		}
		global $wpdb;
		$t = MHC_DB::table( 'prescriptions' );
		$prefix = 'MDY-' . $jy . '-';
		$like   = $wpdb->esc_like( $prefix ) . '%';
		$max = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT number FROM {$t} WHERE number LIKE %s ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$like
			)
		);
		$seq = 1;
		if ( is_string( $max ) && preg_match( '/-(\d+)$/', $max, $m ) ) {
			$seq = (int) $m[1] + 1;
		}
		return $prefix . sprintf( '%05d', max( 1, $seq ) );
	}

	/**
	 * @param array<string,mixed> $course Course.
	 */
	private static function sms_patient( array $course ): void {
		$uid = (int) ( $course['patient_user_id'] ?? 0 );
		$cid = (int) ( $course['id'] ?? 0 );
		$name = trim( (string) get_user_meta( $uid, 'first_name', true ) );
		if ( '' === $name ) {
			$name = 'بیمار';
		}
		$phone = '';
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$phone = (string) \DrPlus\Utils\User::get_phone( $uid );
		}
		MHC_Sms::send(
			'patient_decision_ready',
			$phone,
			array(
				'name' => $name,
				'url'  => MHC_Pages::panel_url( 'patient', 'course' ) . '&course=' . $cid,
			),
			'mhc:decision:' . $cid . ':prescribed'
		);
	}

	private static function latin_digits( string $s ): string {
		if ( class_exists( 'MNS_Format' ) && is_callable( array( 'MNS_Format', 'to_latin_digits' ) ) ) {
			return (string) MNS_Format::to_latin_digits( $s );
		}
		$map = array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
			'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
			'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		);
		return strtr( $s, $map );
	}

	public static function route_label( string $key ): string {
		return self::ROUTES[ $key ] ?? $key;
	}

	public static function freq_label( string $key ): string {
		return self::FREQS[ $key ] ?? $key;
	}

	public static function time_label( string $key ): string {
		return self::TIMES[ $key ] ?? $key;
	}
}
