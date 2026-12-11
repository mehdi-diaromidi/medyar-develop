<?php
/**
 * Patient order create orchestration (T-3.4): slot lock + validation + machine.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Orders {

	/**
	 * What «درخواست مجدد» repeats, read from the account's own order.
	 *
	 * @return array{service_ids:int[],patient_id:int,shift_note:string,missing:int}|null
	 */
	public static function repeat_source( int $account_user_id, string $code ): ?array {
		if ( $account_user_id <= 0 || '' === $code ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . MNS_DB::table( 'orders' ) . ' WHERE code = %s AND account_user_id = %d LIMIT 1', $code, $account_user_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		$ids = array_map( 'intval', wp_list_pluck( MNS_Order_Items::for_order( (int) $row['id'] ), 'service_id' ) );
		if ( ! $ids ) {
			$ids = array( (int) $row['service_id'] ); // orders from before multi-service.
		}
		$note = preg_match( '/^مدت\/شیفت: (.+)$/mu', (string) ( $row['notes'] ?? '' ), $m ) ? trim( $m[1] ) : '';
		return array(
			'service_ids' => array_values( array_unique( array_filter( $ids ) ) ),
			'patient_id'  => (int) ( $row['patient_id'] ?? 0 ),
			'shift_note'  => $note,
			'missing'     => 0,
		);
	}

	/**
	 * Create order from API body.
	 *
	 * @param array<string,mixed> $params Params.
	 * @return array<string,mixed> {order, next}
	 */
	public static function create_from_request( int $account_user_id, array $params ): array {
		$patient_id = isset( $params['patient_id'] ) ? (int) $params['patient_id'] : 0;
		$service_id = isset( $params['service_id'] ) ? (int) $params['service_id'] : 0;
		if ( ! $service_id && ! empty( $params['service'] ) ) {
			$svc = MNS_Services::get( (string) $params['service'] );
			$service_id = $svc ? (int) $svc['id'] : 0;
		}
		$raw_items = isset( $params['items'] ) && is_array( $params['items'] ) ? $params['items'] : array();
		if ( empty( $raw_items ) && $service_id > 0 ) {
			$raw_items = array( array( 'service_id' => $service_id, 'is_extra' => 0 ) );
		}
		$pack = MNS_Order_Items::validate_items( $raw_items );
		$svc  = $pack['primary'];
		$service_id = (int) $svc['id'];
		$service_ids = array();
		foreach ( $pack['rows'] as $r ) {
			$service_ids[] = (int) $r['service']['id'];
		}
		$manual_assign = ! empty( $pack['manual_assign'] );

		$prov     = isset( $params['prov'] ) ? strtoupper( sanitize_text_field( (string) $params['prov'] ) ) : '';
		$city_id  = isset( $params['city_id'] ) ? (int) $params['city_id'] : 0;
		$district = isset( $params['district'] ) ? (int) $params['district'] : ( isset( $params['district_no'] ) ? (int) $params['district_no'] : 0 );
		$address  = isset( $params['address'] ) ? sanitize_textarea_field( (string) $params['address'] ) : '';
		$address  = function_exists( 'mb_substr' ) ? mb_substr( $address, 0, 500 ) : substr( $address, 0, 500 );
		$phone    = isset( $params['contact_phone'] ) ? sanitize_text_field( (string) $params['contact_phone'] ) : '';
		$date     = isset( $params['date'] ) ? sanitize_text_field( (string) $params['date'] ) : ( isset( $params['service_date'] ) ? sanitize_text_field( (string) $params['service_date'] ) : '' );
		$slot     = isset( $params['slot'] ) ? sanitize_text_field( (string) $params['slot'] ) : ( isset( $params['slot_id'] ) ? sanitize_text_field( (string) $params['slot_id'] ) : '' );
		$gender   = isset( $params['gender'] ) ? sanitize_key( (string) $params['gender'] ) : ( isset( $params['gender_pref'] ) ? sanitize_key( (string) $params['gender_pref'] ) : '' );
		$essentials = isset( $params['essentials'] ) && is_array( $params['essentials'] ) ? $params['essentials'] : array();
		$notes    = isset( $params['notes'] ) ? sanitize_textarea_field( (string) $params['notes'] ) : '';
		$notes    = function_exists( 'mb_substr' ) ? mb_substr( $notes, 0, 500 ) : substr( $notes, 0, 500 );

		// «همان پرستار»: checked here; the chosen nurse fixes the gender.
		$wish = MNS_Preferred_Nurse::from_params( $account_user_id, $params );
		if ( $wish ) {
			$gender = $wish['gender'];
		}

		$patient = MNS_Patients::get_owned( $patient_id, $account_user_id );
		if ( ! $svc || empty( $svc['active'] ) ) {
			throw MNS_Error::validation( 'خدمت نامعتبر است.', 'service_id' );
		}

		// Time validation (same as A-13 API layer). Manual-assign: date/slot optional; placeholders for DB.
		$today   = MNS_Time::today_tehran();
		$horizon = (int) MNS_Settings::get( 'order_horizon' );
		if ( $horizon < 1 ) {
			$horizon = 30;
		}
		$tz = new DateTimeZone( MNS_Time::TZ );
		// «فوری» (the form's default): today, in the shift running now, with «arrive by»; the admin assigns the nurse.
		// Services coordinated by support stay as they are (their time is agreed by phone anyway).
		$urgent    = ! $manual_assign && ! empty( $params['urgent'] );
		// The admin picks the nurse for urgent orders, in «دستی» assignment mode and for support-coordinated services:
		// a requested nurse is then only a preference, never «only this nurse» (owner, 2026-12-02).
		if ( $wish && ( $urgent || $manual_assign || 'auto' !== (string) MNS_Settings::get( 'assignment_mode' ) ) ) {
			$wish['only'] = false;
		}
		$arrive_by = $urgent && isset( $params['arrive_by'] ) ? MNS_Format::to_latin_digits( sanitize_text_field( (string) $params['arrive_by'] ) ) : '';
		if ( $urgent ) {
			if ( ! MNS_Urgent::valid( $arrive_by ) ) {
				throw MNS_Error::validation( 'ساعت رسیدن پرستار را از فهرست انتخاب کنید (حداقل یک ساعت بعد).', 'arrive_by' );
			}
			$date = $today;
			$slot = MNS_Urgent::current_slot(); // the shift running now: the nurse may start as soon as they arrive.
			if ( ! in_array( $gender, array( 'female', 'male' ), true ) ) {
				throw MNS_Error::validation( 'جنسیت پرستار را انتخاب کنید.', 'gender' );
			}
		} elseif ( $manual_assign ) {
			if ( '' === $date || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$date = $today;
			}
			if ( '' === $slot || ! MNS_Time::slot_known( $slot ) ) {
				$slots_cfg = MNS_Settings::get( 'slots' );
				if ( ! is_array( $slots_cfg ) ) {
					$slots_cfg = MNS_Settings::default_slots();
				}
				$slot = ! empty( $slots_cfg[0]['id'] ) ? (string) $slots_cfg[0]['id'] : '8-12';
			}
			if ( ! in_array( $gender, array( 'female', 'male' ), true ) ) {
				$gender = 'female';
			}
			$shift_note = isset( $params['shift_note'] ) ? sanitize_textarea_field( (string) $params['shift_note'] ) : '';
			$shift_note = function_exists( 'mb_substr' ) ? mb_substr( $shift_note, 0, 500 ) : substr( $shift_note, 0, 500 );
			if ( '' !== $shift_note ) {
				$notes = trim( $notes . "\n" . 'مدت/شیفت: ' . $shift_note );
				$notes = function_exists( 'mb_substr' ) ? mb_substr( $notes, 0, 500 ) : substr( $notes, 0, 500 );
			}
		} else {
			$d = DateTimeImmutable::createFromFormat( 'Y-m-d', $date, $tz );
			$t = DateTimeImmutable::createFromFormat( 'Y-m-d', $today, $tz );
			if ( ! $d || ! $t || $d->format( 'Y-m-d' ) !== $date || $d < $t || $d > $t->modify( '+' . $horizon . ' days' ) ) {
				throw MNS_Error::validation( 'تاریخ خارج از بازه‌ی مجاز است.', 'date' );
			}
			if ( ! MNS_Time::slot_known( $slot ) ) {
				throw MNS_Error::validation( 'بازه‌ی زمانی نامعتبر است.', 'slot' );
			}
			if ( ! in_array( $gender, array( 'female', 'male' ), true ) ) {
				throw MNS_Error::validation( 'جنسیت پرستار را انتخاب کنید.', 'gender' );
			}
			if ( MNS_Time::slot_closed( $slot ) ) {
				throw MNS_Error::validation( 'این بازه بسته است.', 'slot' );
			}
			if ( MNS_Time::slot_started( $date, $slot ) ) {
				throw MNS_Error::validation( 'شروع این بازه گذشته است.', 'slot' );
			}
		}
		// Supervisor fixes: reject unknown cities, require an address, never trust client essentials.
		if ( ! preg_match( '/^[A-Z]{3}$/', $prov ) || $city_id <= 0 || ! MNS_Locations::is_valid_city( $prov, $city_id ) ) {
			throw MNS_Error::validation( 'شهر نامعتبر است.', 'city_id' );
		}
		if ( '' === trim( $address ) ) {
			throw MNS_Error::validation( 'نشانی الزامی است.', 'address' );
		}
		// The place on the map is optional. When the request says nothing about it (a phone order, an old page), the
		// remembered place is used only for exactly the remembered city and address.
		$point_said = array_key_exists( 'location', $params );
		$point      = $point_said ? MNS_Geo_Point::clean( $params['location'] ) : null;
		if ( $point_said && null !== $params['location'] && null === $point ) {
			throw MNS_Error::validation( 'موقعیت روی نقشه معتبر نیست؛ دوباره انتخاب کنید.', 'location' );
		}
		if ( ! $point_said ) {
			$known = MNS_Patients::get_saved_geo( $account_user_id );
			if ( (string) $city_id === (string) ( $known['city_id'] ?? '' ) && trim( $address ) === (string) ( $known['address'] ?? '' ) ) {
				$point = MNS_Geo_Point::clean( $known );
			}
		}
		$essentials = self::clean_essentials( $essentials, $account_user_id );
		/* Catalog / non-serum services: drop serum-panel defaults the wizard still POSTs. */
		$order_fields = isset( $svc['config']['order_fields'] ) && is_array( $svc['config']['order_fields'] ) ? $svc['config']['order_fields'] : array();
		$serum_types  = isset( $order_fields['serum_types'] ) && is_array( $order_fields['serum_types'] ) ? $order_fields['serum_types'] : array();
		if ( empty( $serum_types ) ) {
			unset( $essentials['serum_type'], $essentials['vein_access'], $essentials['allergy'], $essentials['allergy_name'] );
		}

		$account_phone = '';
		if ( class_exists( '\DrPlus\Utils\User' ) && is_callable( array( '\DrPlus\Utils\User', 'get_phone' ) ) ) {
			$account_phone = (string) \DrPlus\Utils\User::get_phone( $account_user_id );
		}
		$norm = static function ( string $p ): string {
			if ( class_exists( 'MNS_Format', true ) ) {
				return MNS_Format::normalize_mobile( $p );
			}
			$digits = preg_replace( '/\D+/', '', $p );
			return is_string( $digits ) ? $digits : '';
		};
		$account_phone = $norm( $account_phone );
		if ( '' !== $phone ) {
			$phone = $norm( $phone );
			if ( ! preg_match( '/^09\d{9}$/', $phone ) ) {
				throw MNS_Error::validation( 'شماره‌ی موبایل نامعتبر است.', 'contact_phone' );
			}
		}
		// «Call this number about the order» on the patient: their number is the order's contact.
		// A different contact phone is accepted without an SMS code (owner decision 2026-11-27): the account itself
		// signed in with OTP, and this number is only for coordinating the visit.
		if ( ! empty( $patient['call'] ) ) {
			$phone = (string) $patient['phone'];
		}
		if ( '' === $phone ) {
			$phone = $account_phone;
		}

		self::validate_essentials( $svc, $essentials );
		if ( class_exists( 'MNS_Service_Questions', true ) ) {
			$asked = array_map( static function ( $r ) { return (array) ( $r['service'] ?? array() ); }, (array) ( $pack['rows'] ?? array() ) );
			MNS_Service_Questions::validate( $asked, $essentials );
			$essentials = MNS_Service_Questions::merge_other( $asked, $essentials );
		}
		$essentials = MNS_Preferred_Nurse::stamp( $essentials, $wish );
		unset( $essentials[ MNS_Urgent::KEY ] );
		if ( $urgent ) {
			$essentials[ MNS_Urgent::KEY ] = $arrive_by;
		}
		$rx_later   = ! empty( $essentials['rx_later'] );
		if ( ! empty( $pack['requires_rx'] ) && empty( $essentials['rx_file_id'] ) && ! $rx_later ) {
			throw MNS_Error::validation( 'تصویر نسخه الزامی است.', 'rx' );
		}

		$source          = isset( $params['source'] ) ? sanitize_key( (string) $params['source'] ) : 'site';
		if ( ! in_array( $source, array( 'site', 'phone', 'admin', 'recurring' ), true ) ) {
			$source = 'site';
		}
		$actor_user_id   = isset( $params['actor_user_id'] ) ? (int) $params['actor_user_id'] : $account_user_id;
		$actor_role      = isset( $params['actor_role'] ) ? sanitize_key( (string) $params['actor_role'] ) : 'patient';
		if ( ! in_array( $actor_role, array( 'patient', 'admin', 'nurse', 'system' ), true ) ) {
			$actor_role = 'patient';
		}
		$admin_force_avail = ! empty( $params['admin_force_avail'] );
		// «این خدمت تکرار شود»: checked before anything is written. A visit placed by a plan never starts another one.
		$repeat       = 'recurring' === $source ? null : MNS_Recurring::wanted( $params );
		$from_program = 'recurring' === $source;

		$new_plan  = 0;
		$lock_name = 'mns_slot_' . $date . '_' . $slot;
		$lock_ok   = false;
		global $wpdb;
		try {
			$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) );
			$lock_ok = ( '1' === (string) $got || 1 === (int) $got );
			if ( ! $lock_ok ) {
				throw MNS_Error::conflict(
					'ERR_SLOT_TAKEN',
					'همین حالا این زمان پر شد.',
					array()
				);
			}

			$scope = array(
				'service_id'    => (int) $svc['id'],
				'service_ids'   => $service_ids,
				'province_code' => $prov,
				'city_id'       => $city_id,
				'district_no'   => $district,
				'service_date'  => $date,
				'slot_id'       => $slot,
				'gender_pref'   => $gender,
			);
			if ( ! $manual_assign && ! $admin_force_avail && ! $urgent ) {
				$check = MNS_Availability::check( $scope );
				if ( 'green' !== $check['state'] ) {
					// Say the real reason (area, gender, shift or capacity) whenever the check found one.
					$why = ! empty( $check['reasons'] ) && ! empty( $check['message'] ) ? (string) $check['message'] : 'برای این زمان پرستار موجود نیست.';
					throw MNS_Availability::refusal( $why, $scope, $check, 'orders.create' );
				}
			}
			if ( $wish && $wish['only'] && ! $manual_assign && ! $admin_force_avail && ! $urgent ) {
				$free = MNS_Preferred_Nurse::status( $wish['nurse_id'], $scope );
				if ( 'free' !== $free['state'] ) {
					throw MNS_Error::conflict( 'ERR_PREF_BUSY', $wish['name'] . ': ' . $free['message'] . ' زمان دیگری انتخاب کنید یا اجازه دهید پرستار دیگری اعزام شود.' );
				}
			}

			$order = MNS_Order_Machine::transition(
				'create',
				array(
					'account_user_id' => $account_user_id,
					'patient_id'      => $patient_id,
					'service_id'      => (int) $svc['id'],
					'province_code'   => $prov,
					'city_id'         => $city_id,
					'district_no'     => $district,
					'address'         => $address,
					'contact_phone'   => $phone,
					'service_date'    => $date,
					'slot_id'         => $slot,
					'gender_pref'     => $gender,
					'essentials'      => $essentials,
					'notes'           => $notes,
					'actor_user_id'   => $actor_user_id,
					'actor_role'      => $actor_role,
					'source'          => $source,
					// Supervisor fix: manual-assign services (hourly/shift/other) are coordinated by support, so the
					// machine must not re-run A-13 for them (it demanded a green nurse and rejected the order).
					'skip_a13'        => $manual_assign || $admin_force_avail || $urgent,
					'urgent'          => $urgent,
				)
			);

			MNS_Order_Items::insert_for_order( (int) $order['id'], $pack['rows'] );
			MNS_Geo_Point::set_order(
				array( 'id' => $order['id'], 'code' => $order['code'], 'account_user_id' => $account_user_id ),
				$point
			);

			$mode = (string) MNS_Settings::get( 'assignment_mode' );
			if ( ! $manual_assign && ! $urgent && 'auto' === $mode ) {
				try {
					$order = MNS_Assignment::auto_assign( (int) $order['id'], $account_user_id );
				} catch ( MNS_Error $e ) {
					if ( 'ERR_SLOT_TAKEN' === $e->error_code() || 'ERR_NO_NURSE' === $e->error_code() ) {
						// keep submitted
					} else {
						throw $e;
					}
				}
			}
			if ( $urgent && class_exists( 'MNS_Sms', true ) ) {
				try {
					MNS_Sms::urgent_created_admin( $order ); // one «فوری» SMS instead of «سفارش جدید» + «بدون پرستار».
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// An SMS failure must not fail the order.
				}
			} elseif ( MNS_Order_Status::SUBMITTED === (string) ( $order['status'] ?? '' ) && class_exists( 'MNS_Sms', true ) ) {
				// Saved without a nurse: manual → full «سفارش جدید» admin SMS; auto tried and failed → waiting alert.
				// (Auto-assigned at once → one combined «ثبت و تخصیص خودکار» SMS from the assign hook.) Same as main.
				try {
					if ( 'auto' === $mode && ! $manual_assign ) {
						MNS_Sms::order_waiting_admin( $order );
					} else {
						MNS_Sms::order_created_admin( $order );
					}
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// An SMS failure must not fail the order.
				}
			}

			// T-C.2: link prescription file(s) so orphan cron will not delete them.
			$rx_attach = array();
			if ( ! empty( $essentials['rx_file_ids'] ) ) {
				foreach ( preg_split( '/[,\s]+/', (string) $essentials['rx_file_ids'] ) as $raw_id ) {
					$fid = (int) $raw_id;
					if ( $fid > 0 ) {
						$rx_attach[] = $fid;
					}
				}
			}
			if ( ! empty( $essentials['rx_file_id'] ) ) {
				$rx_attach[] = (int) $essentials['rx_file_id'];
			}
			// The prescription stays with the first visit's order; later visits only refer to it.
			foreach ( $from_program ? array() : array_unique( $rx_attach ) as $fid ) {
				MNS_Files::attach_order( (int) $fid, (int) $order['id'], $account_user_id );
			}

			$area_label = isset( $params['area'] ) ? sanitize_text_field( (string) $params['area'] ) : '';
			if ( ! $from_program ) { // a plan keeps its old address; it must not replace the one the patient uses now.
				MNS_Patients::save_geo( $account_user_id, $prov, $city_id, $area_label, $address, $point_said ? $point : false );
			}

			$plan_id = 0;
			if ( $repeat ) {
				$plan_id = MNS_Recurring::start(
					array(
						'id'              => $order['id'],
						'account_user_id' => $account_user_id,
						'patient_id'      => $patient_id,
						'service_id'      => (int) $svc['id'],
						'service_date'    => $date,
						'slot_id'         => $slot,
						'contact_phone'   => $phone,
					),
					$repeat,
					array_merge( $params, array( 'items' => $raw_items, 'location' => $point ) )
				);
			}

			$new_plan = $plan_id;
			return array(
				'order' => self::public_order_summary( $order ),
				'plan'  => $plan_id,
				'next'  => array(
					'track_url' => add_query_arg( 'mns_order', (string) $order['code'], MNS_Pages::panel_url( 'patient', 'order-view' ) ),
				),
			);
		} finally {
			if ( $lock_ok ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
			}
			if ( $new_plan ) {
				MNS_Recurring::run( $new_plan ); // visits already inside the lead time.
			}
		}
	}

	/**
	 * Sanitize client essentials (flat scalars only, size capped) and verify the prescription file belongs to the account.
	 *
	 * @param array<string,mixed> $essentials Raw essentials.
	 * @return array<string,mixed>
	 */
	private static function clean_essentials( array $essentials, int $account_user_id ): array {
		$out = array();
		foreach ( $essentials as $k => $v ) {
			$key = sanitize_key( (string) $k );
			if ( '' === $key || ! is_scalar( $v ) || count( $out ) >= 40 ) {
				continue;
			}
			$out[ $key ] = mb_substr( sanitize_text_field( (string) $v ), 0, 200 );
		}
		$rx_ids = array();
		if ( ! empty( $out['rx_file_ids'] ) ) {
			foreach ( preg_split( '/[,\s]+/', (string) $out['rx_file_ids'] ) as $raw_id ) {
				$fid = (int) $raw_id;
				if ( $fid > 0 ) {
					$rx_ids[] = $fid;
				}
			}
		}
		if ( ! empty( $out['rx_file_id'] ) ) {
			$rx_ids[] = (int) $out['rx_file_id'];
		}
		$rx_ids = array_values( array_unique( array_filter( $rx_ids ) ) );
		$valid  = array();
		foreach ( $rx_ids as $fid ) {
			$file = MNS_Files::get( $fid );
			if ( ! $file || (int) $file['owner_user_id'] !== $account_user_id ) {
				throw MNS_Error::validation( 'فایل نسخه نامعتبر است.', 'rx' );
			}
			$valid[] = $fid;
		}
		if ( $valid ) {
			$out['rx_file_id']  = (string) (int) $valid[0];
			$out['rx_file_ids'] = implode( ',', $valid );
		} else {
			unset( $out['rx_file_id'], $out['rx_file_ids'] );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $svc        Service.
	 * @param array<string,mixed> $essentials Essentials.
	 */
	public static function validate_essentials( array $svc, array $essentials ): void {
		$fields = isset( $svc['config']['order_fields'] ) && is_array( $svc['config']['order_fields'] ) ? $svc['config']['order_fields'] : array();
		if ( empty( $fields ) ) {
			return;
		}
		$serum_types = isset( $fields['serum_types'] ) && is_array( $fields['serum_types'] ) ? $fields['serum_types'] : array();
		$rx_types    = isset( $fields['rx_types'] ) && is_array( $fields['rx_types'] ) ? $fields['rx_types'] : array();
		if ( ! empty( $serum_types ) ) {
			$type = isset( $essentials['serum_type'] ) ? sanitize_text_field( (string) $essentials['serum_type'] ) : '';
			if ( '' === $type || ! in_array( $type, $serum_types, true ) ) {
				throw MNS_Error::validation( 'نوع سرم را انتخاب کنید.', 'serum_type' );
			}
			if ( in_array( $type, $rx_types, true ) && empty( $essentials['rx_file_id'] ) ) {
				throw MNS_Error::validation( 'تصویر نسخه الزامی است.', 'rx' );
			}
		}
		$allergy = isset( $essentials['allergy'] ) ? sanitize_key( (string) $essentials['allergy'] ) : '';
		if ( 'yes' === $allergy ) {
			$name = isset( $essentials['allergy_name'] ) ? sanitize_text_field( (string) $essentials['allergy_name'] ) : '';
			if ( '' === $name ) {
				throw MNS_Error::validation( 'نام ماده حساسیت‌زا را بنویسید.', 'allergy_name' );
			}
		}
	}

	/**
	 * @param array<string,mixed> $order Order row.
	 * @return array<string,mixed>
	 */
	public static function public_order_summary( array $order ): array {
		$svc = MNS_Services::get( (int) $order['service_id'] );
		$pat = null;
		try {
			$pat = MNS_Patients::get_owned( (int) $order['patient_id'], (int) $order['account_user_id'] );
		} catch ( MNS_Error $e ) {
			$pat = null;
		}
		$nurse = null;
		if ( ! empty( $order['nurse_user_id'] ) ) {
			$u = get_userdata( (int) $order['nurse_user_id'] );
			$nurse = $u ? array( 'name' => $u->display_name ) : null;
		}
		$items     = class_exists( 'MNS_Order_Items', true ) ? MNS_Order_Items::for_order( (int) $order['id'] ) : array();
		$names     = array();
		$price_min = 0;
		$price_max = 0;
		foreach ( $items as $it ) {
			$names[]    = (string) $it['name'] . ( ! empty( $it['is_extra'] ) ? ' (اضافه)' : '' );
			$price_min += (int) $it['price_from'];
			$price_max += (int) $it['price_to'];
		}
		if ( empty( $names ) && $svc ) {
			$names[]    = (string) $svc['name'];
			$price_min  = (int) $svc['price_from'];
			$price_max  = (int) $svc['price_to'];
		}
		return array(
			'id'            => (int) $order['id'],
			'code'          => (string) $order['code'],
			'status'        => (string) $order['status'],
			'service'       => $svc ? $svc['name'] : '',
			'services'      => $names,
			'items'         => $items,
			'patient'       => $pat ? $pat['name'] : '',
			'when'          => (string) $order['service_date'] . ' ' . (string) $order['slot_id'],
			'address_short' => mb_substr( (string) $order['address'], 0, 40 ),
			'price_min'     => $price_min,
			'price_max'     => $price_max,
			'nurse'         => $nurse,
		);
	}
}
