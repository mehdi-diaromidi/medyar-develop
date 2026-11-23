<?php
/**
 * Structured service checklist v2 (RUN-M / T-M.1).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Checklist {

	public const FIELD_TYPES = array( 'check', 'choice', 'multi', 'number', 'text', 'note' );

	/**
	 * Normalize any service checklist storage into v2 with steps.
	 *
	 * @param array<string,mixed> $service Service row from MNS_Services::get.
	 * @return array{v:int,mode:string,builtin?:string,steps:array<int,array<string,mixed>>,items:array<int,string>}
	 */
	public static function resolve( array $service ): array {
		$raw = $service['checklist'] ?? null;
		$cat = (string) ( $service['category'] ?? '' );

		if ( is_array( $raw ) && isset( $raw['v'] ) && 2 === (int) $raw['v'] ) {
			$mode = sanitize_key( (string) ( $raw['mode'] ?? 'custom' ) );
			if ( 'builtin' === $mode ) {
				$id  = sanitize_key( (string) ( $raw['builtin'] ?? '' ) );
				$tpl = class_exists( 'MNS_Checklist_Templates', true ) ? MNS_Checklist_Templates::get( $id ) : null;
				if ( $tpl ) {
					return self::pack( 'builtin', $tpl['steps'], $id );
				}
				// Fall through to custom steps if builtin missing.
			}
			$steps = self::sanitize_steps_loose( isset( $raw['steps'] ) && is_array( $raw['steps'] ) ? $raw['steps'] : array() );
			if ( $steps ) {
				return self::pack( 'custom' === $mode ? 'custom' : $mode, $steps, isset( $raw['builtin'] ) ? (string) $raw['builtin'] : null );
			}
			return self::pack( 'none', array(), null );
		}

		if ( is_array( $raw ) && self::is_legacy_string_list( $raw ) ) {
			return self::pack( 'legacy', self::from_legacy( $raw ), null );
		}

		// Empty / unknown → category default builtin, else generic, else empty.
		if ( class_exists( 'MNS_Checklist_Templates', true ) ) {
			$id = MNS_Checklist_Templates::default_for_category( $cat );
			$tpl = $id ? MNS_Checklist_Templates::get( $id ) : null;
			if ( $tpl ) {
				return self::pack( 'builtin', $tpl['steps'], $id );
			}
		}
		return self::pack( 'none', array(), null );
	}

	/**
	 * @param array<int,string> $lines Legacy string list.
	 * @return array<int,array<string,mixed>>
	 */
	public static function from_legacy( array $lines ): array {
		$fields = array();
		$i      = 0;
		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			++$i;
			$fields[] = array(
				'key'      => 'f_leg' . $i,
				'type'     => 'check',
				'label'    => function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 120 ) : substr( $line, 0, 120 ),
				'help'     => '',
				'required' => true,
			);
		}
		if ( ! $fields ) {
			return array();
		}
		return array(
			array(
				'key'   => 's_actions',
				'title' => 'اقدامات',
				'hint'  => '',
				'needs' => '',
				'fields'=> $fields,
			),
		);
	}

	/**
	 * Validate admin template. Returns normalized array or throws MNS_Error with field path.
	 *
	 * @param array<string,mixed> $raw Raw template.
	 * @param array<string,mixed> $service Service (for order_fields prefill allow-list).
	 * @return array{v:int,mode:string,builtin?:string,steps?:array}
	 * @throws MNS_Error On validation failure.
	 */
	public static function validate_template( array $raw, array $service = array() ): array {
		$mode = sanitize_key( (string) ( $raw['mode'] ?? 'custom' ) );
		if ( 'none' === $mode || '' === $mode ) {
			return array( 'v' => 2, 'mode' => 'none', 'steps' => array() );
		}
		if ( 'builtin' === $mode ) {
			$id = sanitize_key( (string) ( $raw['builtin'] ?? '' ) );
			if ( ! class_exists( 'MNS_Checklist_Templates', true ) || ! MNS_Checklist_Templates::get( $id ) ) {
				throw MNS_Error::validation( 'الگوی آماده نامعتبر است.', 'builtin' );
			}
			return array(
				'v'       => 2,
				'mode'    => 'builtin',
				'builtin' => $id,
			);
		}

		$steps = isset( $raw['steps'] ) && is_array( $raw['steps'] ) ? $raw['steps'] : array();
		if ( count( $steps ) < 1 ) {
			throw MNS_Error::validation( 'حداقل یک بخش لازم است.', 'steps' );
		}
		if ( count( $steps ) > 12 ) {
			throw MNS_Error::validation( 'حداکثر ۱۲ بخش مجاز است.', 'steps' );
		}

		$order_field_keys = self::order_field_keys( $service );
		$seen_s           = array();
		$seen_f           = array();
		$out_steps        = array();
		$any_field        = false;

		foreach ( $steps as $si => $step ) {
			if ( ! is_array( $step ) ) {
				throw MNS_Error::validation( 'بخش نامعتبر است.', 'steps.' . $si );
			}
			$title = trim( sanitize_text_field( (string) ( $step['title'] ?? '' ) ) );
			if ( '' === $title || ( function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title ) ) > 120 ) {
				throw MNS_Error::validation( 'عنوان بخش الزامی و حداکثر ۱۲۰ نویسه است.', 'steps.' . $si . '.title' );
			}
			$skey = sanitize_key( (string) ( $step['key'] ?? '' ) );
			if ( '' === $skey ) {
				$skey = self::slugify_key( 's' );
			}
			if ( isset( $seen_s[ $skey ] ) ) {
				$skey = self::slugify_key( 's' );
			}
			$seen_s[ $skey ] = true;

			$needs = sanitize_key( (string) ( $step['needs'] ?? '' ) );
			if ( 'ended' !== $needs ) {
				$needs = '';
			}
			$fields = isset( $step['fields'] ) && is_array( $step['fields'] ) ? $step['fields'] : array();
			if ( count( $fields ) < 1 ) {
				throw MNS_Error::validation( 'هر بخش حداقل یک فیلد می‌خواهد.', 'steps.' . $si . '.fields' );
			}
			if ( count( $fields ) > 30 ) {
				throw MNS_Error::validation( 'حداکثر ۳۰ فیلد در هر بخش.', 'steps.' . $si . '.fields' );
			}

			$out_fields = array();
			foreach ( $fields as $fi => $field ) {
				if ( ! is_array( $field ) ) {
					throw MNS_Error::validation( 'فیلد نامعتبر است.', 'steps.' . $si . '.fields.' . $fi );
				}
				$type = sanitize_key( (string) ( $field['type'] ?? 'check' ) );
				if ( ! in_array( $type, self::FIELD_TYPES, true ) ) {
					throw MNS_Error::validation( 'نوع فیلد نامعتبر است.', 'steps.' . $si . '.fields.' . $fi . '.type' );
				}
				$label = trim( sanitize_text_field( (string) ( $field['label'] ?? '' ) ) );
				if ( '' === $label || ( function_exists( 'mb_strlen' ) ? mb_strlen( $label ) : strlen( $label ) ) > 120 ) {
					throw MNS_Error::validation( 'برچسب فیلد الزامی و حداکثر ۱۲۰ نویسه است.', 'steps.' . $si . '.fields.' . $fi . '.label' );
				}
				$fkey = sanitize_key( (string) ( $field['key'] ?? '' ) );
				if ( '' === $fkey || isset( $seen_f[ $fkey ] ) ) {
					$fkey = self::slugify_key( 'f' );
				}
				$seen_f[ $fkey ] = true;

				$row = array(
					'key'      => $fkey,
					'type'     => $type,
					'label'    => $label,
					'help'     => sanitize_text_field( (string) ( $field['help'] ?? '' ) ),
					'required' => ! empty( $field['required'] ),
				);

				if ( in_array( $type, array( 'choice', 'multi' ), true ) ) {
					$opts = array();
					foreach ( (array) ( $field['options'] ?? array() ) as $opt ) {
						$opt = trim( sanitize_text_field( (string) $opt ) );
						if ( '' !== $opt && ! in_array( $opt, $opts, true ) ) {
							$opts[] = $opt;
						}
					}
					if ( count( $opts ) < 2 ) {
						throw MNS_Error::validation( 'حداقل دو گزینهٔ یکتا لازم است.', 'steps.' . $si . '.fields.' . $fi . '.options' );
					}
					if ( count( $opts ) > 30 ) {
						throw MNS_Error::validation( 'حداکثر ۳۰ گزینه.', 'steps.' . $si . '.fields.' . $fi . '.options' );
					}
					$row['options'] = $opts;
					if ( 'choice' === $type && isset( $field['normal'] ) && '' !== (string) $field['normal'] ) {
						$normal = sanitize_text_field( (string) $field['normal'] );
						if ( ! in_array( $normal, $opts, true ) ) {
							throw MNS_Error::validation( 'گزینهٔ معمول باید یکی از گزینه‌ها باشد.', 'steps.' . $si . '.fields.' . $fi . '.normal' );
						}
						$row['normal'] = $normal;
					}
				}

				if ( 'number' === $type ) {
					$row['unit'] = sanitize_text_field( (string) ( $field['unit'] ?? '' ) );
					foreach ( array( 'min', 'max', 'warn_min', 'warn_max' ) as $nk ) {
						if ( array_key_exists( $nk, $field ) && null !== $field[ $nk ] && '' !== $field[ $nk ] ) {
							$row[ $nk ] = (float) $field[ $nk ];
						} else {
							$row[ $nk ] = null;
						}
					}
					self::assert_range_order( $row, 'steps.' . $si . '.fields.' . $fi );
				}

				if ( in_array( $type, array( 'text', 'note' ), true ) ) {
					$row['max_len'] = max( 1, min( 2000, (int) ( $field['max_len'] ?? 200 ) ) );
				}

				$prefill = isset( $field['prefill'] ) ? sanitize_key( (string) $field['prefill'] ) : '';
				if ( '' !== $prefill ) {
					if ( ! in_array( $prefill, $order_field_keys, true ) ) {
						throw MNS_Error::validation( 'پیش‌پر فقط از فیلدهای فرم سفارش همان خدمت.', 'steps.' . $si . '.fields.' . $fi . '.prefill' );
					}
					$row['prefill'] = $prefill;
				} else {
					$row['prefill'] = null;
				}

				$out_fields[] = $row;
				$any_field    = true;
			}

			$out_steps[] = array(
				'key'         => $skey,
				'title'       => $title,
				'hint'        => sanitize_text_field( (string) ( $step['hint'] ?? '' ) ),
				'needs'       => $needs,
				'locked_hint' => sanitize_text_field( (string) ( $step['locked_hint'] ?? ( 'ended' === $needs ? 'بعد از پایان خدمت باز می‌شود' : '' ) ) ),
				'fields'      => $out_fields,
			);
		}

		if ( ! $any_field ) {
			throw MNS_Error::validation( 'حداقل یک فیلد لازم است.', 'steps' );
		}

		return array(
			'v'     => 2,
			'mode'  => 'custom',
			'steps' => $out_steps,
		);
	}

	/**
	 * Preserve existing keys when editing; assign new keys only to new fields/sections.
	 *
	 * @param array<string,mixed> $incoming Incoming template (may omit keys).
	 * @param array<string,mixed> $previous Previous stored template.
	 * @return array<string,mixed>
	 */
	public static function merge_keys( array $incoming, array $previous ): array {
		if ( ( $incoming['mode'] ?? '' ) !== 'custom' ) {
			return $incoming;
		}
		$prev_steps = array();
		if ( isset( $previous['v'] ) && 2 === (int) $previous['v'] && 'custom' === ( $previous['mode'] ?? '' ) && ! empty( $previous['steps'] ) && is_array( $previous['steps'] ) ) {
			$prev_steps = $previous['steps'];
		}
		$prev_by_title = array();
		foreach ( $prev_steps as $ps ) {
			if ( ! is_array( $ps ) ) {
				continue;
			}
			$prev_by_title[ (string) ( $ps['title'] ?? '' ) ] = $ps;
		}
		$steps = isset( $incoming['steps'] ) && is_array( $incoming['steps'] ) ? $incoming['steps'] : array();
		foreach ( $steps as $i => $st ) {
			if ( ! is_array( $st ) ) {
				continue;
			}
			$title = (string) ( $st['title'] ?? '' );
			$pkey  = (string) ( $st['key'] ?? '' );
			if ( '' === $pkey && isset( $prev_by_title[ $title ]['key'] ) ) {
				$steps[ $i ]['key'] = (string) $prev_by_title[ $title ]['key'];
				$pkey               = $steps[ $i ]['key'];
			}
			$prev_fields = array();
			foreach ( $prev_steps as $ps ) {
				if ( (string) ( $ps['key'] ?? '' ) === $pkey || (string) ( $ps['title'] ?? '' ) === $title ) {
					foreach ( (array) ( $ps['fields'] ?? array() ) as $pf ) {
						if ( is_array( $pf ) && ! empty( $pf['label'] ) ) {
							$prev_fields[ (string) $pf['label'] ] = $pf;
						}
					}
				}
			}
			$fields = isset( $st['fields'] ) && is_array( $st['fields'] ) ? $st['fields'] : array();
			foreach ( $fields as $j => $f ) {
				if ( ! is_array( $f ) ) {
					continue;
				}
				if ( empty( $f['key'] ) && isset( $prev_fields[ (string) ( $f['label'] ?? '' ) ]['key'] ) ) {
					$fields[ $j ]['key'] = (string) $prev_fields[ (string) $f['label'] ]['key'];
				}
			}
			$steps[ $i ]['fields'] = $fields;
		}
		$incoming['steps'] = $steps;
		return $incoming;
	}

	/**
	 * Validate nurse answers against template steps.
	 *
	 * @param array<int,array<string,mixed>> $steps Template steps.
	 * @param array<string,mixed>            $values Field key => value.
	 * @return array{ok:bool,errors:array<string,string>,warnings:array<string,string>,acked:array<string,bool>}
	 */
	public static function validate_answers( array $steps, array $values, string $order_status, bool $final, array $warn_ack = array() ): array {
		$errors   = array();
		$warnings = array();
		$ended_ok = in_array( $order_status, array( 'service_ended', 'needs_review' ), true );

		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			$needs = (string) ( $step['needs'] ?? '' );
			foreach ( (array) ( $step['fields'] ?? array() ) as $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				$key  = (string) ( $field['key'] ?? '' );
				$type = (string) ( $field['type'] ?? 'check' );
				if ( '' === $key ) {
					continue;
				}
				$has = array_key_exists( $key, $values );
				$val = $has ? $values[ $key ] : null;

				if ( 'ended' === $needs && $has && ! $ended_ok ) {
					$errors[ $key ] = 'این بخش بعد از پایان خدمت باز می‌شود.';
					continue;
				}
				if ( 'ended' === $needs && ! $ended_ok ) {
					continue; // Locked: ignore missing required until ended.
				}

				$empty = self::is_empty_value( $val, $type );
				if ( ! empty( $field['required'] ) && ( $final || $has ) && $empty ) {
					if ( $final || $has ) {
						$errors[ $key ] = 'این مورد الزامی است.';
					}
					continue;
				}
				if ( $empty ) {
					continue;
				}

				if ( 'number' === $type ) {
					if ( ! is_numeric( $val ) ) {
						$errors[ $key ] = 'عدد نامعتبر است.';
						continue;
					}
					$n = (float) $val;
					if ( isset( $field['min'] ) && null !== $field['min'] && $n < (float) $field['min'] ) {
						$errors[ $key ] = 'کمتر از حداقل مجاز است.';
						continue;
					}
					if ( isset( $field['max'] ) && null !== $field['max'] && $n > (float) $field['max'] ) {
						$errors[ $key ] = 'بیشتر از حداکثر مجاز است.';
						continue;
					}
					$warn = false;
					if ( isset( $field['warn_min'] ) && null !== $field['warn_min'] && $n < (float) $field['warn_min'] ) {
						$warn = true;
					}
					if ( isset( $field['warn_max'] ) && null !== $field['warn_max'] && $n > (float) $field['warn_max'] ) {
						$warn = true;
					}
					if ( $warn ) {
						$warnings[ $key ] = 'عدد درست است؟';
						if ( $final && empty( $warn_ack[ $key ] ) ) {
							$errors[ $key ] = 'عدد درست است؟ تأیید کنید.';
						}
					}
				}

				if ( 'choice' === $type ) {
					$opts = array_map( 'strval', (array) ( $field['options'] ?? array() ) );
					if ( ! in_array( (string) $val, $opts, true ) ) {
						$errors[ $key ] = 'گزینه نامعتبر است.';
					}
				}
				if ( 'multi' === $type ) {
					$opts = array_map( 'strval', (array) ( $field['options'] ?? array() ) );
					$arr  = is_array( $val ) ? $val : array( $val );
					foreach ( $arr as $one ) {
						if ( ! in_array( (string) $one, $opts, true ) ) {
							$errors[ $key ] = 'گزینه نامعتبر است.';
							break;
						}
					}
				}
				if ( in_array( $type, array( 'text', 'note' ), true ) ) {
					$max = (int) ( $field['max_len'] ?? 200 );
					$len = function_exists( 'mb_strlen' ) ? mb_strlen( (string) $val ) : strlen( (string) $val );
					if ( $len > $max ) {
						$errors[ $key ] = 'متن طولانی است.';
					}
				}
			}
		}

		// Drop unknown keys silently by not listing them as errors.
		return array(
			'ok'       => empty( $errors ),
			'errors'   => $errors,
			'warnings' => $warnings,
			'acked'    => $warn_ack,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $steps Steps.
	 * @param array<string,mixed>            $values Values.
	 * @return array{done:int,total:int}
	 */
	public static function required_progress( array $steps, array $values, string $order_status ): array {
		$total = 0;
		$done  = 0;
		$ended_ok = in_array( $order_status, array( 'service_ended', 'needs_review' ), true );
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			$needs = (string) ( $step['needs'] ?? '' );
			if ( 'ended' === $needs && ! $ended_ok ) {
				continue;
			}
			foreach ( (array) ( $step['fields'] ?? array() ) as $field ) {
				if ( ! is_array( $field ) || empty( $field['required'] ) ) {
					continue;
				}
				++$total;
				$key  = (string) ( $field['key'] ?? '' );
				$type = (string) ( $field['type'] ?? 'check' );
				if ( $key && ! self::is_empty_value( $values[ $key ] ?? null, $type ) ) {
					++$done;
				}
			}
		}
		return array(
			'done'  => $done,
			'total' => $total,
		);
	}

	public static function slugify_key( string $prefix = 'f' ): string {
		$prefix = sanitize_key( $prefix );
		if ( '' === $prefix ) {
			$prefix = 'f';
		}
		try {
			$rand = bin2hex( random_bytes( 2 ) );
		} catch ( \Throwable $e ) {
			$rand = substr( md5( uniqid( (string) mt_rand(), true ) ), 0, 4 );
		}
		return $prefix . '_' . $rand;
	}

	/**
	 * Flat labels for legacy UI compatibility.
	 *
	 * @param array<int,array<string,mixed>> $steps Steps.
	 * @return array<int,string>
	 */
	public static function flat_labels( array $steps ): array {
		$out = array();
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			foreach ( (array) ( $step['fields'] ?? array() ) as $field ) {
				if ( is_array( $field ) && ! empty( $field['label'] ) ) {
					$out[] = (string) $field['label'];
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $service Service.
	 * @return array<int,string>
	 */
	public static function order_field_keys( array $service ): array {
		$cfg = isset( $service['config'] ) && is_array( $service['config'] ) ? $service['config'] : array();
		$of  = isset( $cfg['order_fields'] ) && is_array( $cfg['order_fields'] ) ? $cfg['order_fields'] : array();
		return array_map( 'strval', array_keys( $of ) );
	}

	/**
	 * Mode chip label for admin lists.
	 *
	 * @param array<string,mixed> $service Service.
	 */
	public static function mode_label( array $service ): string {
		$raw = $service['checklist'] ?? null;
		if ( ! is_array( $raw ) || array() === $raw ) {
			return 'ندارد';
		}
		if ( isset( $raw['v'] ) && 2 === (int) $raw['v'] ) {
			$mode = (string) ( $raw['mode'] ?? '' );
			if ( 'none' === $mode ) {
				return 'ندارد';
			}
			if ( 'builtin' === $mode ) {
				$id  = (string) ( $raw['builtin'] ?? '' );
				$tpl = class_exists( 'MNS_Checklist_Templates', true ) ? MNS_Checklist_Templates::get( $id ) : null;
				return $tpl ? ( 'الگو: ' . (string) $tpl['label'] ) : 'الگوی آماده';
			}
			if ( 'custom' === $mode ) {
				return 'سفارشی';
			}
		}
		if ( self::is_legacy_string_list( $raw ) ) {
			return 'ساده (قدیمی)';
		}
		return 'سفارشی';
	}

	/**
	 * @param mixed $raw Raw checklist.
	 */
	public static function is_legacy_string_list( $raw ): bool {
		if ( ! is_array( $raw ) || isset( $raw['v'] ) ) {
			return false;
		}
		if ( array() === $raw ) {
			return false;
		}
		foreach ( $raw as $k => $v ) {
			if ( ! is_int( $k ) && ! ctype_digit( (string) $k ) ) {
				return false;
			}
			if ( ! is_string( $v ) && ! is_numeric( $v ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param array<int,array<string,mixed>> $steps Steps.
	 * @return array{v:int,mode:string,builtin?:string,steps:array,items:array<int,string>}
	 */
	private static function pack( string $mode, array $steps, ?string $builtin ): array {
		$out = array(
			'v'     => 2,
			'mode'  => $mode,
			'steps' => $steps,
			'items' => self::flat_labels( $steps ),
		);
		if ( null !== $builtin && '' !== $builtin ) {
			$out['builtin'] = $builtin;
		}
		return $out;
	}

	/**
	 * @param array<int,mixed> $steps Steps.
	 * @return array<int,array<string,mixed>>
	 */
	private static function sanitize_steps_loose( array $steps ): array {
		$out = array();
		foreach ( $steps as $st ) {
			if ( ! is_array( $st ) ) {
				continue;
			}
			$fields = array();
			foreach ( (array) ( $st['fields'] ?? array() ) as $f ) {
				if ( is_array( $f ) && ! empty( $f['key'] ) && ! empty( $f['label'] ) ) {
					$fields[] = $f;
				}
			}
			if ( ! $fields ) {
				continue;
			}
			$out[] = array(
				'key'         => (string) ( $st['key'] ?? self::slugify_key( 's' ) ),
				'title'       => (string) ( $st['title'] ?? '' ),
				'hint'        => (string) ( $st['hint'] ?? '' ),
				'needs'       => (string) ( $st['needs'] ?? '' ),
				'locked_hint' => (string) ( $st['locked_hint'] ?? '' ),
				'fields'      => $fields,
			);
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row Number field row.
	 * @throws MNS_Error On bad range.
	 */
	private static function assert_range_order( array $row, string $path ): void {
		$vals = array();
		foreach ( array( 'min', 'warn_min', 'warn_max', 'max' ) as $k ) {
			if ( isset( $row[ $k ] ) && null !== $row[ $k ] ) {
				$vals[ $k ] = (float) $row[ $k ];
			}
		}
		$ordered = array_values( $vals );
		for ( $i = 1; $i < count( $ordered ); $i++ ) {
			if ( $ordered[ $i ] < $ordered[ $i - 1 ] ) {
				throw MNS_Error::validation( 'ترتیب بازه باید حداقل ≤ بازهٔ معمول ≤ حداکثر باشد.', $path );
			}
		}
	}

	/**
	 * @param mixed $val Value.
	 */
	private static function is_empty_value( $val, string $type ): bool {
		if ( null === $val ) {
			return true;
		}
		if ( 'check' === $type ) {
			return empty( $val ) || '0' === (string) $val || 'false' === (string) $val;
		}
		if ( 'multi' === $type ) {
			return ! is_array( $val ) || array() === $val;
		}
		return '' === trim( (string) $val );
	}
}
