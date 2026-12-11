<?php
/**
 * Nurse execution steps stored on orders.steps JSON (M4).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Execution {

	/**
	 * @return array<string,mixed>
	 */
	public static function steps_for( int $order_id ): array {
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! $order ) {
			return self::empty_steps();
		}
		$raw = json_decode( (string) ( $order['steps'] ?? '' ), true );
		if ( ! is_array( $raw ) ) {
			return self::empty_steps();
		}
		$out = self::empty_steps();
		foreach ( array( 'checklist', 'drug', 'report' ) as $key ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			$val = $raw[ $key ];
			/* Legacy rows may store a bare state string instead of a step object. */
			if ( is_string( $val ) ) {
				$out[ $key ] = array_merge( $out[ $key ], array( 'state' => sanitize_key( $val ) ) );
				continue;
			}
			if ( is_array( $val ) ) {
				$out[ $key ] = array_merge( $out[ $key ], $val );
			}
		}
		return $out;
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	public static function empty_steps(): array {
		return array(
			'checklist' => array( 'state' => 'locked', 'items' => array() ),
			'drug'      => array( 'state' => 'locked', 'items' => array() ),
			'report'    => array( 'state' => 'locked', 'sections' => array() ),
		);
	}

	/**
	 * @param array<string,mixed> $data Step payload.
	 */
	public static function save_step( int $order_id, string $step, array $data, int $actor, string $role = 'nurse' ): array {
		$order = MNS_Order_Machine::get_order( $order_id );
		if ( ! $order ) {
			throw MNS_Error::not_found();
		}
		if ( 'nurse' === $role && (int) $order['nurse_user_id'] !== $actor ) {
			throw MNS_Error::forbidden();
		}
		$steps = self::steps_for( $order_id );
		$step  = sanitize_key( $step );
		if ( ! isset( $steps[ $step ] ) ) {
			throw MNS_Error::validation( 'مرحله نامعتبر است.' );
		}

		// Supervisor fix: a nurse may only fill an unlocked step while the visit is running or just ended
		// (never after completion/invoice/payment/cancel), and only whitelisted, sanitized, size-capped data.
		if ( 'nurse' === $role ) {
			if ( ! in_array( (string) $order['status'], array( 'in_progress', 'medication', 'service_ended', 'needs_review' ), true ) ) {
				throw MNS_Error::bad_state();
			}
			if ( 'drug' === $step && ! MNS_Order_Items::needs_drug( $order_id ) ) {
				throw MNS_Error::forbidden( 'این سفارش مرحله‌ی دارو ندارد.' );
			}
			$current_state = isset( $steps[ $step ]['state'] ) ? (string) $steps[ $step ]['state'] : 'locked';
			if ( 'locked' === $current_state ) {
				// Same opening rule the nurse view uses: checklist/drug open during the visit, everything after it ends.
				$ostatus = (string) $order['status'];
				$opened  = ( in_array( $ostatus, array( 'in_progress', 'medication' ), true ) && in_array( $step, array( 'checklist', 'drug' ), true ) )
					|| in_array( $ostatus, array( 'service_ended', 'needs_review' ), true );
				if ( ! $opened ) {
					throw MNS_Error::forbidden( 'این مرحله هنوز باز نشده است.' );
				}
			}
			if ( 'report' === $step ) {
				// Only after the service ended, once, and complete.
				if ( ! in_array( (string) $order['status'], array( 'service_ended', 'needs_review' ), true ) ) {
					throw MNS_Error::bad_state( 'گزارش بعد از پایان خدمت ثبت می‌شود.' );
				}
				if ( 'done' === $current_state ) {
					throw MNS_Error::bad_state( 'گزارش ثبت نهایی شده و قابل ویرایش نیست.' );
				}
				if ( 'done' !== (string) ( $data['state'] ?? '' ) ) {
					throw MNS_Error::validation( 'گزارش فقط به صورت نهایی ثبت می‌شود.', 'report' );
				}
			}
			$clean = array();
			if ( isset( $data['state'] ) && in_array( (string) $data['state'], array( 'draft', 'done' ), true ) ) {
				$clean['state'] = (string) $data['state'];
			}
			foreach ( array( 'items', 'sections', 'by_service' ) as $list_key ) {
				if ( isset( $data[ $list_key ] ) && is_array( $data[ $list_key ] ) ) {
					$clean[ $list_key ] = map_deep( $data[ $list_key ], 'sanitize_textarea_field' );
				}
			}
			if ( isset( $data['notes'] ) ) {
				$clean['notes'] = sanitize_textarea_field( (string) $data['notes'] );
			}
			if ( 'checklist' === $step && isset( $data['consumables'] ) ) {
				$clean['consumables'] = MNS_Pricing::clean_consumables( $data['consumables'] );
				if ( 'done' === ( $clean['state'] ?? '' ) ) {
					foreach ( $clean['consumables'] as $row ) {
						if ( '' === $row['name'] || $row['amount'] <= 0 || '' === $row['note'] ) {
							throw MNS_Error::validation( 'نام، مبلغ و توضیح هر قلم مصرفی را کامل کنید.', 'checklist' );
						}
					}
				}
			}
			// RUN-M: structured checklist + tpl snapshots need more headroom (48KB → 96KB).
			if ( strlen( (string) wp_json_encode( $clean ) ) > 96000 ) {
				throw MNS_Error::validation( 'حجم اطلاعات مرحله بیش از حد مجاز است.' );
			}
			$data = $clean;
			if ( 'checklist' === $step && class_exists( 'MNS_Checklist', true ) ) {
				$data = self::enrich_checklist_payload( $order_id, $order, $steps['checklist'] ?? array(), $data );
			}
			if ( 'report' === $step ) {
				$data = self::enrich_report_payload( $order_id, $order, $data );
			}
			if ( 'drug' === $step ) {
				$data = MNS_Drug_Step::apply( $order_id, (string) $order['status'], (array) $steps['drug'], $data );
			}
		}
		$steps[ $step ] = array_merge( is_array( $steps[ $step ] ) ? $steps[ $step ] : array(), $data );
		if ( empty( $steps[ $step ]['state'] ) ) {
			$steps[ $step ]['state'] = 'draft';
		}
		global $wpdb;
		$saved = $wpdb->update(
			MNS_DB::table( 'orders' ),
			array(
				'steps'      => wp_json_encode( $steps ),
				'updated_at' => MNS_Time::now_utc(),
			),
			array( 'id' => $order_id )
		);
		if ( false === $saved ) {
			throw MNS_Error::server( 'ذخیره‌ی مرحله ممکن نشد.' );
		}
		// A visit that was not fully done, or a medicine the doctor did not approve, goes to support before any invoice.
		// A refusal registered during the visit is picked up here when the report arrives.
		$bad_report = 'report' === $step && MNS_Report_Form::needs_review( (array) ( $data['sections']['values'] ?? array() ) );
		$bad_drug   = ( 'drug' === $step || 'report' === $step )
			&& 'done' === (string) ( $steps['drug']['state'] ?? '' ) && MNS_Drug_Step::needs_review( (array) $steps['drug'] );
		if ( 'nurse' === $role && 'service_ended' === (string) $order['status'] && ( $bad_report || $bad_drug ) ) {
			MNS_Order_Machine::transition(
				'needs_review',
				array(
					'order_id'      => $order_id,
					'actor_user_id' => $actor,
					'actor_role'    => 'nurse',
					'reason'        => $bad_report ? 'report' : 'drug',
				)
			);
		}
		// «پزشک تأیید نکرد» is recorded during the visit: admins hear at once, without waiting for the end
		// (same dedupe key as the needs_review alert, so it is sent only once per order).
		if ( 'nurse' === $role && 'drug' === $step && class_exists( 'MNS_Sms', true ) && MNS_Drug_Step::needs_review( $steps['drug'] ) ) {
			try {
				MNS_Sms::urgent_admin( $order );
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// An SMS failure must never lose what the nurse saved.
			}
		}
		if ( 'nurse' === $role && 'done' === (string) ( $data['state'] ?? '' ) ) {
			MNS_Pricing::invoice_when_finished( $order_id );
		}
		return $steps;
	}

	public static function unlock( int $order_id, string $step, int $actor ): array {
		return self::save_step(
			$order_id,
			$step,
			array( 'state' => 'todo' ),
			$actor,
			'admin'
		);
	}

	/**
	 * Keep the report's own answers only (never a hidden one), check them and stamp the time.
	 *
	 * @param array<string,mixed> $order Order row.
	 * @param array<string,mixed> $data  Incoming clean payload.
	 * @return array<string,mixed>
	 * @throws MNS_Error On validation failure.
	 */
	private static function enrich_report_payload( int $order_id, array $order, array $data ): array {
		$raw    = isset( $data['sections']['values'] ) && is_array( $data['sections']['values'] ) ? $data['sections']['values'] : array();
		$values = array();
		// Questions are in order, so an answer that others depend on is cleaned before them.
		$steps = MNS_Report_Form::steps_for_order( $order_id );
		foreach ( $steps as $step ) {
			foreach ( $step['fields'] as $f ) {
				$key = (string) $f['key'];
				if ( ! isset( $raw[ $key ] ) || ! MNS_Report_Form::visible( $f, $values ) ) {
					continue;
				}
				$val = self::clean_answer( (string) $f['type'], $raw[ $key ], $order_id, MNS_Report_Form::PHOTOS_MAX );
				if ( null === $val || '' === $val || array() === $val ) {
					continue;
				}
				$values[ $key ] = $val;
				$other          = MNS_Checklist::other_option( $f );
				$words          = $key . MNS_Checklist::OTHER_SUFFIX;
				if ( '' !== $other && $val === $other && isset( $raw[ $words ] ) ) {
					$values[ $words ] = self::clean_answer( 'text', $raw[ $words ], $order_id );
				}
			}
		}
		$check = MNS_Checklist::validate_answers( MNS_Report_Form::visible_steps( $values, $steps ), $values, (string) $order['status'], true );
		if ( ! $check['ok'] ) {
			$first = reset( $check['errors'] );
			throw MNS_Error::validation( is_string( $first ) ? $first : 'گزارش ناقص است.', 'report' );
		}
		if ( 'نیازمند پیگیری' === ( $values['patient_status'] ?? '' ) && 'بله' !== ( $values['follow'] ?? '' ) ) {
			throw MNS_Error::validation( 'برای بیمارِ نیازمند پیگیری، «نیاز به پیگیری بعدی» باید «بله» باشد.', 'report' );
		}
		return array(
			'state'        => 'done',
			'sections'     => array( 'values' => $values ),
			'submitted_at' => MNS_Time::now_utc(),
		);
	}

	/**
	 * Server-side validate answers + snapshot templates on first save per service.
	 *
	 * @param array<string,mixed> $order Order row.
	 * @param array<string,mixed> $prev  Previous checklist step.
	 * @param array<string,mixed> $data  Incoming clean payload.
	 * @return array<string,mixed>
	 * @throws MNS_Error On validation failure.
	 */
	private static function enrich_checklist_payload( int $order_id, array $order, array $prev, array $data ): array {
		$final   = isset( $data['state'] ) && 'done' === (string) $data['state'];
		$status  = (string) ( $order['status'] ?? '' );
		$prev_st = (string) ( $prev['state'] ?? '' );
		if ( 'done' === $prev_st && $final ) {
			throw MNS_Error::bad_state( 'چک‌لیست ثبت نهایی شده و قفل است.' );
		}
		if ( 'done' === $prev_st && ! $final ) {
			throw MNS_Error::bad_state( 'چک‌لیست ثبت نهایی شده؛ برای ویرایش باز کردن ادمین لازم است.' );
		}

		$by_service = isset( $data['by_service'] ) && is_array( $data['by_service'] ) ? $data['by_service'] : array();
		$tpl_store  = isset( $prev['tpl'] ) && is_array( $prev['tpl'] ) ? $prev['tpl'] : array();
		$groups     = class_exists( 'MNS_Order_Items', true ) ? MNS_Order_Items::checklist_groups( $order_id ) : array();
		$cleaned_by = array();
		$asked      = array(); // shared items an earlier service of this order already asks.

		foreach ( $groups as $g ) {
			$sid = (string) (int) ( $g['service_id'] ?? 0 );
			if ( isset( $cleaned_by[ $sid ] ) ) {
				continue; // the same service twice has one checklist.
			}
			$steps = isset( $g['steps'] ) && is_array( $g['steps'] ) ? $g['steps'] : array();
			if ( ! isset( $tpl_store[ $sid ] ) && $steps ) {
				$tpl_store[ $sid ] = array(
					'v'     => 2,
					'mode'  => (string) ( $g['mode'] ?? 'custom' ),
					'steps' => $steps,
				);
			}
			$use_steps = MNS_Checklist::supported_steps(
				isset( $tpl_store[ $sid ]['steps'] ) && is_array( $tpl_store[ $sid ]['steps'] ) ? $tpl_store[ $sid ]['steps'] : $steps
			);
			$use_steps = MNS_Checklist::once_per_order( $use_steps, $asked );

			$entry  = isset( $by_service[ $sid ] ) && is_array( $by_service[ $sid ] ) ? $by_service[ $sid ] : array();
			$values = isset( $entry['values'] ) && is_array( $entry['values'] ) ? $entry['values'] : array();
			$ack    = isset( $entry['warn_ack'] ) && is_array( $entry['warn_ack'] ) ? $entry['warn_ack'] : array();

			// Keep only known field keys, each value cleaned for its type.
			$allowed = array();
			foreach ( $use_steps as $st ) {
				foreach ( (array) ( $st['fields'] ?? array() ) as $f ) {
					if ( ! empty( $f['key'] ) ) {
						$allowed[ (string) $f['key'] ] = (string) ( $f['type'] ?? 'check' );
						if ( '' !== MNS_Checklist::other_option( $f ) ) {
							$allowed[ $f['key'] . MNS_Checklist::OTHER_SUFFIX ] = 'text';
						}
						if ( 'extra' === ( $f['type'] ?? '' ) ) {
							$allowed[ $f['key'] . MNS_Checklist::NOTE_SUFFIX ] = 'note';
						}
					}
				}
			}
			$filtered = array();
			foreach ( $values as $k => $v ) {
				if ( ! isset( $allowed[ (string) $k ] ) ) {
					continue;
				}
				$clean = self::clean_answer( $allowed[ (string) $k ], $v, $order_id );
				if ( null !== $clean ) {
					$filtered[ (string) $k ] = $clean;
				}
			}

			// Words for «سایر» are kept only while «سایر» is the answer.
			foreach ( $use_steps as $st ) {
				foreach ( (array) ( $st['fields'] ?? array() ) as $f ) {
					$other = MNS_Checklist::other_option( (array) $f );
					$fkey  = (string) ( $f['key'] ?? '' );
					if ( '' !== $other && ! in_array( $other, array_map( 'strval', (array) ( $filtered[ $fkey ] ?? array() ) ), true ) ) {
						unset( $filtered[ $fkey . MNS_Checklist::OTHER_SUFFIX ] );
					}
				}
			}

			// An extra is billed to the patient: the nurse says what it was. Words without a marked extra are dropped.
			foreach ( $use_steps as $st ) {
				foreach ( (array) ( $st['fields'] ?? array() ) as $f ) {
					if ( 'extra' !== ( $f['type'] ?? '' ) ) {
						continue;
					}
					$fkey  = (string) ( $f['key'] ?? '' );
					$nkey  = $fkey . MNS_Checklist::NOTE_SUFFIX;
					$words = trim( (string) ( $filtered[ $nkey ] ?? '' ) );
					if ( empty( $filtered[ $fkey ] ) || '' === $words ) {
						unset( $filtered[ $nkey ] );
						if ( $final && ! empty( $filtered[ $fkey ] ) ) {
							throw MNS_Error::validation( sprintf( 'توضیح «%s» را بنویسید.', (string) ( $f['label'] ?? '' ) ), 'checklist' );
						}
						continue;
					}
					$filtered[ $nkey ] = function_exists( 'mb_substr' ) ? mb_substr( $words, 0, MNS_Checklist::NOTE_MAX ) : substr( $words, 0, MNS_Checklist::NOTE_MAX );
				}
			}

			$check = MNS_Checklist::validate_answers( $use_steps, $filtered, $status, $final, $ack );
			if ( ! $check['ok'] ) {
				$first = reset( $check['errors'] );
				throw MNS_Error::validation( is_string( $first ) ? $first : 'چک‌لیست ناقص است.', 'checklist' );
			}

			$cleaned_by[ $sid ] = array(
				'values'    => $filtered,
				// Only what the nurse really confirmed, and only while the number is still unusual.
				'warn_ack'  => array_intersect_key( array_filter( $ack ), $check['warnings'] ),
				'saved_at'  => class_exists( 'MNS_Time', true ) ? MNS_Time::now_utc() : gmdate( 'Y-m-d H:i:s' ),
			);
		}

		if ( $final ) {
			// All required across groups.
			$asked   = array();
			$counted = array();
			foreach ( $groups as $g ) {
				$sid = (string) (int) ( $g['service_id'] ?? 0 );
				if ( isset( $counted[ $sid ] ) ) {
					continue;
				}
				$counted[ $sid ] = true;
				$use_steps       = MNS_Checklist::once_per_order( MNS_Checklist::supported_steps( (array) ( $tpl_store[ $sid ]['steps'] ?? ( $g['steps'] ?? array() ) ) ), $asked );
				$vals      = $cleaned_by[ $sid ]['values'] ?? array();
				$prog      = MNS_Checklist::required_progress( is_array( $use_steps ) ? $use_steps : array(), $vals, $status );
				if ( $prog['total'] > 0 && $prog['done'] < $prog['total'] ) {
					throw MNS_Error::validation( 'همه‌ی موارد الزامی باید تکمیل شوند.', 'checklist' );
				}
			}
		}

		$data['by_service'] = $cleaned_by;
		$data['tpl']        = $tpl_store;
		return $data;
	}

	/**
	 * One checklist answer, cleaned for its element type (null = drop it).
	 *
	 * @param mixed $v Raw value from the nurse panel.
	 * @return mixed
	 */
	private static function clean_answer( string $type, $v, int $order_id, int $max_files = 4 ) {
		if ( 'guide' === $type ) {
			return null;
		}
		if ( 'extra' === $type ) {
			$qty = is_scalar( $v ) ? min( 20, max( 0, (int) $v ) ) : 0;
			return $qty > 0 ? (string) $qty : null;
		}
		if ( 'vitals' === $type ) {
			if ( ! is_array( $v ) ) {
				return null;
			}
			$out = array();
			foreach ( $v as $part => $pv ) {
				$part = sanitize_key( (string) $part );
				if ( isset( MNS_Checklist::VITAL_PARTS[ $part ] ) && is_scalar( $pv ) ) {
					$out[ $part ] = substr( sanitize_text_field( (string) $pv ), 0, 12 );
				}
			}
			return $out;
		}
		if ( 'multi' === $type ) {
			$arr = is_array( $v ) ? $v : array( $v );
			$out = array();
			foreach ( array_slice( $arr, 0, 30 ) as $one ) {
				if ( is_scalar( $one ) ) {
					$out[] = substr( sanitize_text_field( (string) $one ), 0, 120 );
				}
			}
			return $out;
		}
		if ( 'photo' === $type ) {
			$ids = array();
			foreach ( array_slice( is_array( $v ) ? $v : explode( ',', (string) $v ), 0, $max_files ) as $one ) {
				$fid  = (int) $one;
				$file = $fid > 0 && class_exists( 'MNS_Files', true ) ? MNS_Files::get( $fid ) : null;
				if ( $file && (int) ( $file['order_id'] ?? 0 ) === $order_id ) {
					$ids[] = $fid;
				}
			}
			return $ids;
		}
		if ( is_array( $v ) ) {
			return null;
		}
		$max = 'note' === $type ? 2000 : 200;
		$str = 'note' === $type ? sanitize_textarea_field( (string) $v ) : sanitize_text_field( (string) $v );
		return function_exists( 'mb_substr' ) ? mb_substr( $str, 0, $max ) : substr( $str, 0, $max );
	}
}
