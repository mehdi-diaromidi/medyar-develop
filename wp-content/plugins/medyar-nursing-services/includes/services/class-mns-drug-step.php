<?php
/**
 * The medicine step (decisions 44–46, page P-33/34).
 *
 * One list of medicines; each one says whether it needs a prescription or a doctor's approval. When at least one
 * does, the approval is either photos of the prescription, or a phone consult whose result is registered at once and
 * can never be changed. «Not approved» marks those medicines «not given» and sends the order to support.
 * Drafts and the final submit are possible from the start of the visit, so the medicine can be registered before
 * the end-of-visit report.
 *
 * Stored in orders.steps: drug = { state, sections: { drugs[], path, rx_photos[], rx_doctor, consult, attempts[] } }.
 * `consult` and `attempts` are only ever written by the server.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Drug_Step {

	public const MAX_DRUGS     = 20;
	public const DRUG_PHOTOS   = 3;
	public const RX_PHOTOS     = 5;
	public const GIVEN         = 'تجویز شد';
	public const NOT_GIVEN     = 'تجویز نشد';
	public const YES           = 'بله';
	public const NO            = 'خیر';
	public const ROUTES        = array( 'تزریقی', 'سرم', 'خوراکی', 'موضعی', 'سایر' );
	public const PATHS         = array(
		'rx'      => 'بله، نسخه دارد',
		'consult' => 'خیر، نسخه ندارد',
	);
	public const RESULTS       = array(
		'ok'     => 'تأیید شد',
		'denied' => 'تأیید نشد',
		'none'   => 'پاسخ نداد',
	);

	/** @return array<int,array<string,mixed>> The questions of one medicine (same blocks as the checklist sheet). */
	public static function drug_fields(): array {
		$f = static function ( string $key, string $type, string $label, bool $required, array $extra = array() ): array {
			return array_merge( array( 'key' => $key, 'type' => $type, 'label' => $label, 'help' => '', 'required' => $required ), $extra );
		};
		return array(
			$f( 'name', 'text', 'نام دارو', true, array( 'max_len' => 120 ) ),
			$f( 'dose', 'text', 'دوز یا مقدار', true, array( 'max_len' => 60 ) ),
			$f( 'route', 'choice', 'راه مصرف', true, array( 'options' => self::ROUTES ) ),
			$f( 'needs', 'choice', 'نسخه یا تأیید پزشک لازم است؟', true, array( 'options' => array( self::NO, self::YES ) ) ),
			$f( 'status', 'choice', 'وضعیت', true, array( 'options' => array( self::GIVEN, self::NOT_GIVEN ) ) ),
			$f( 'photos', 'photo', 'عکس دارو', true, array( 'max_count' => self::DRUG_PHOTOS, 'help' => 'برچسب و نام دارو خوانا باشد؛ عکس بیمار لازم نیست.' ) ),
			$f( 'note', 'text', 'توضیح', false, array( 'max_len' => 300 ) ),
		);
	}

	private static function text( $v, int $max ): string {
		$v = is_scalar( $v ) ? trim( sanitize_text_field( (string) $v ) ) : '';
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}

	/**
	 * @param mixed $v        Ids.
	 * @param int[] $order_id Order the files must belong to.
	 * @return int[]
	 */
	private static function files( $v, int $order_id, int $max ): array {
		$ids = array();
		foreach ( is_array( $v ) ? $v : array() as $one ) {
			$fid  = (int) $one;
			$file = $fid > 0 ? MNS_Files::get( $fid ) : null;
			if ( $file && (int) ( $file['order_id'] ?? 0 ) === $order_id && count( $ids ) < $max ) {
				$ids[] = $fid;
			}
		}
		return $ids;
	}

	/**
	 * The new stored value of the step from what the nurse sent.
	 *
	 * @param array<string,mixed> $prev  Stored step.
	 * @param array<string,mixed> $data  Incoming payload (state, sections).
	 * @return array<string,mixed>
	 * @throws MNS_Error On a rule that is not met.
	 */
	public static function apply( int $order_id, string $status, array $prev, array $data ): array {
		if ( 'done' === (string) ( $prev['state'] ?? '' ) ) {
			throw MNS_Error::bad_state( 'مرحله‌ی دارو ثبت نهایی شده و قابل ویرایش نیست.' );
		}
		$in    = isset( $data['sections'] ) && is_array( $data['sections'] ) ? $data['sections'] : array();
		$old   = isset( $prev['sections'] ) && is_array( $prev['sections'] ) ? $prev['sections'] : array();
		$final = 'done' === (string) ( $data['state'] ?? '' );

		$drugs = array();
		foreach ( array_slice( is_array( $in['drugs'] ?? null ) ? array_values( $in['drugs'] ) : array(), 0, self::MAX_DRUGS ) as $d ) {
			if ( ! is_array( $d ) ) {
				continue;
			}
			$route = self::text( $d['route'] ?? '', 40 );
			$needs = self::text( $d['needs'] ?? '', 10 );
			$state = self::text( $d['status'] ?? '', 20 );
			$one   = array(
				'name'         => self::text( $d['name'] ?? '', 120 ),
				'dose'         => self::text( $d['dose'] ?? '', 60 ),
				'route'        => in_array( $route, self::ROUTES, true ) ? $route : '',
				'route__other' => 'سایر' === $route ? self::text( $d['route__other'] ?? '', 80 ) : '',
				'needs'        => in_array( $needs, array( self::NO, self::YES ), true ) ? $needs : '',
				'status'       => self::NOT_GIVEN === $state ? self::NOT_GIVEN : self::GIVEN,
				'photos'       => self::files( $d['photos'] ?? array(), $order_id, self::DRUG_PHOTOS ),
				'note'         => self::text( $d['note'] ?? '', 300 ),
			);
			if ( '' === $one['name'] . $one['dose'] . $one['route'] . $one['needs'] . $one['note'] && ! $one['photos'] ) {
				continue;
			}
			$drugs[] = $one;
		}

		$consult  = isset( $old['consult'] ) && is_array( $old['consult'] ) ? $old['consult'] : null;
		$attempts = isset( $old['attempts'] ) && is_array( $old['attempts'] ) ? $old['attempts'] : array();
		$path     = self::text( $in['path'] ?? '', 10 );
		$path     = isset( self::PATHS[ $path ] ) ? $path : '';

		$register = isset( $in['register'] ) && is_array( $in['register'] ) ? $in['register'] : null;
		if ( $register ) {
			$result = self::text( $register['result'] ?? '', 10 );
			if ( $consult ) {
				throw MNS_Error::bad_state( 'نتیجه‌ی مشاوره قبلاً ثبت شده و قابل تغییر نیست.' );
			}
			if ( ! isset( self::RESULTS[ $result ] ) ) {
				throw MNS_Error::validation( 'نتیجه‌ی مشاوره را انتخاب کنید.', 'drug' );
			}
			$asked = array();
			foreach ( $drugs as $d ) {
				if ( self::YES === $d['needs'] && '' !== $d['name'] ) {
					$asked[] = $d['name'];
				}
			}
			if ( ! $asked ) {
				throw MNS_Error::validation( 'اول نام داروی نیازمند تأیید را بنویسید.', 'drug' );
			}
			if ( 'none' === $result ) {
				$attempts[] = MNS_Time::now_utc();
			} else {
				$consult = array(
					'result' => $result,
					'note'   => self::text( $register['note'] ?? '', 300 ),
					'at'     => MNS_Time::now_utc(),
					'drugs'  => $asked,
				);
			}
			$path = 'consult';
		}
		if ( $consult ) {
			$path = 'consult';
			if ( 'denied' === $consult['result'] ) {
				foreach ( $drugs as $i => $d ) {
					if ( self::YES === $d['needs'] ) {
						$drugs[ $i ]['status'] = self::NOT_GIVEN;
					}
				}
			}
		}

		$sections = array(
			'drugs'     => $drugs,
			'path'      => $path,
			'rx_photos' => self::files( $in['rx_photos'] ?? array(), $order_id, self::RX_PHOTOS ),
			'rx_doctor' => self::text( $in['rx_doctor'] ?? '', 100 ),
			'consult'   => $consult,
			'attempts'  => array_slice( $attempts, -10 ),
		);

		if ( $final ) {
			$error = self::final_error( $sections, $status );
			if ( '' !== $error ) {
				throw MNS_Error::validation( $error, 'drug' );
			}
		}
		$out = array(
			'state'    => $final ? 'done' : 'draft',
			'sections' => $sections,
		);
		if ( $final ) {
			$out['submitted_at'] = MNS_Time::now_utc();
		}
		return $out;
	}

	/**
	 * Why the step cannot be submitted ('' when it can).
	 *
	 * @param array<string,mixed> $s Sections.
	 */
	public static function final_error( array $s, string $status ): string {
		if ( ! in_array( $status, MNS_Checklist::OPEN_STATUSES, true ) ) {
			return 'ثبت نهایی دارو بعد از شروع خدمت ممکن است.';
		}
		if ( empty( $s['drugs'] ) ) {
			return 'دست‌کم یک دارو اضافه کنید.';
		}
		$needing = array();
		foreach ( $s['drugs'] as $d ) {
			if ( '' === $d['name'] || '' === $d['dose'] || '' === $d['route'] || '' === $d['needs'] || ! $d['photos'] ) {
				return 'اطلاعات و عکس هر دارو را کامل کنید.';
			}
			if ( 'سایر' === $d['route'] && '' === $d['route__other'] ) {
				return 'برای «سایر» توضیح بنویسید.';
			}
			if ( self::YES === $d['needs'] ) {
				$needing[] = $d['name'];
			}
		}
		if ( ! $needing ) {
			return '';
		}
		if ( 'rx' === $s['path'] ) {
			return $s['rx_photos'] ? '' : 'عکس نسخه را اضافه کنید.';
		}
		if ( 'consult' !== $s['path'] ) {
			return 'مسیر تأیید پزشک را انتخاب کنید.';
		}
		if ( empty( $s['consult'] ) ) {
			return 'نتیجه‌ی مشاوره (تأیید شد یا تأیید نشد) ثبت نشده است.';
		}
		if ( array_diff( $needing, (array) $s['consult']['drugs'] ) ) {
			return 'یکی از داروهای نیازمند تأیید در مشاوره‌ی ثبت‌شده نبوده است؛ با پشتیبانی تماس بگیرید.';
		}
		return '';
	}

	/**
	 * The doctor did not approve: support has to look at this order.
	 *
	 * @param array<string,mixed> $step Stored step.
	 */
	public static function needs_review( array $step ): bool {
		return 'denied' === (string) ( $step['sections']['consult']['result'] ?? '' );
	}
}
