<?php
/**
 * The nurse's end-of-visit report: its questions and their rules (decisions 48–53, page P-31).
 *
 * The same blocks as a checklist, plus:
 *  - `show_if` (key => allowed values): the question exists only then; a hidden answer is never stored;
 *  - `force`: picking a value also picks another answer («needs follow-up» means a follow-up is needed).
 * The report is submitted once, only after the service ended, and cannot be edited by the nurse afterwards.
 * It does not ask again what the checklist already records.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Report_Form {

	public const RESULT_DONE = 'کامل انجام شد';

	public const PHOTOS_MAX = 10;

	/**
	 * @param string $key      Field key.
	 * @param string $label    Question.
	 * @param array  $options  Options.
	 * @param array  $extra    Extra field settings.
	 * @return array<string,mixed>
	 */
	private static function choice( string $key, string $label, array $options, array $extra = array() ): array {
		return array_merge(
			array( 'key' => $key, 'type' => 'choice', 'label' => $label, 'help' => '', 'required' => true, 'options' => $options ),
			$extra
		);
	}

	private static function note( string $key, string $label, bool $required, int $max, array $extra = array() ): array {
		return array_merge(
			array( 'key' => $key, 'type' => 'note', 'label' => $label, 'help' => '', 'required' => $required, 'max_len' => $max ),
			$extra
		);
	}

	/**
	 * The sections of one order's report: «توضیحات و عکس» exists only when the checklist of one of its services
	 * asks for a photo.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function steps_for_order( int $order_id ): array {
		$steps = self::steps();
		if ( self::checklist_has_photo( $order_id ) ) {
			return $steps;
		}
		return array_values(
			array_filter(
				$steps,
				static function ( array $step ): bool {
					return 'extra' !== $step['key'];
				}
			)
		);
	}

	/** Same checklist the nurse filled: the saved snapshot of a service wins over today's template. */
	private static function checklist_has_photo( int $order_id ): bool {
		$saved = MNS_Execution::steps_for( $order_id );
		$tpl   = isset( $saved['checklist']['tpl'] ) && is_array( $saved['checklist']['tpl'] ) ? $saved['checklist']['tpl'] : array();
		foreach ( MNS_Order_Items::checklist_groups( $order_id ) as $group ) {
			$sid = (string) (int) ( $group['service_id'] ?? 0 );
			foreach ( (array) ( $tpl[ $sid ]['steps'] ?? $group['steps'] ?? array() ) as $step ) {
				foreach ( (array) ( $step['fields'] ?? array() ) as $field ) {
					if ( 'photo' === (string) ( $field['type'] ?? '' ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/** @return array<int,array<string,mixed>> Every section the report can have. */
	public static function steps(): array {
		$not_done = array( 'result' => array( 'ناقص انجام شد', 'انجام نشد' ) );
		$problem  = array( 'problem' => array( 'بله' ) );
		$follow   = array( 'follow' => array( 'بله' ) );
		return array(
			array(
				'key'    => 'result',
				'title'  => 'نتیجه‌ی مراجعه',
				'fields' => array(
					self::choice( 'result', 'نتیجه‌ی مراجعه', array( self::RESULT_DONE, 'ناقص انجام شد', 'انجام نشد' ), array( 'normal' => self::RESULT_DONE ) ),
					self::choice( 'reason', 'علت', array( 'بیمار موافقت نکرد', 'شرایط بیمار اجازه نداد', 'کمبود تجهیزات یا دارو', 'دسترسی به بیمار یا نشانی ممکن نشد', 'سایر' ), array( 'show_if' => $not_done ) ),
				),
			),
			array(
				'key'    => 'problem',
				'title'  => 'مشکل حین مراجعه',
				'fields' => array(
					self::choice( 'problem', 'مشکل یا شرایط غیرعادی داشتید؟', array( 'خیر', 'بله' ), array( 'normal' => 'خیر' ) ),
					self::choice( 'problem_type', 'نوع مشکل', array( 'واکنش یا عارضه حین خدمت', 'دشواری در انجام اقدام', 'مشکل تجهیزات', 'مشکل هماهنگی با بیمار یا همراه', 'سایر' ), array( 'show_if' => $problem ) ),
					self::note( 'problem_desc', 'چه شد و چه کردید؟', true, 800, array( 'show_if' => $problem ) ),
				),
			),
			array(
				'key'    => 'patient',
				'title'  => 'بیمار و پیگیری',
				'fields' => array(
					self::choice( 'patient_status', 'وضعیت بیمار در پایان', array( 'پایدار', 'نیازمند پیگیری' ), array( 'normal' => 'پایدار', 'force' => array( 'value' => 'نیازمند پیگیری', 'key' => 'follow', 'set' => 'بله' ) ) ),
					self::choice( 'follow', 'نیاز به پیگیری بعدی؟', array( 'نیازی نیست', 'بله' ), array( 'normal' => 'نیازی نیست' ) ),
					self::choice( 'follow_type', 'نوع پیگیری', array( 'مراجعه مجدد پرستار', 'ویزیت پزشک', 'آزمایش یا تصویربرداری', 'پیگیری تلفنی', 'سایر' ), array( 'show_if' => $follow ) ),
					self::note( 'follow_desc', 'شرح پیگیری', false, 500, array( 'show_if' => $follow ) ),
				),
			),
			array(
				'key'    => 'extra',
				'title'  => 'توضیحات و عکس',
				'fields' => array(
					self::note( 'notes', 'توضیحات تکمیلی', false, 1500 ),
					array( 'key' => 'photo_consent', 'type' => 'check', 'label' => 'رضایت بیمار برای گرفتن عکس گرفته شد', 'help' => '', 'required' => false ),
					array( 'key' => 'photos', 'type' => 'photo', 'label' => 'عکس', 'help' => 'فقط ناحیه‌ی مرتبط؛ چهره نباید دیده شود', 'required' => false, 'max_count' => self::PHOTOS_MAX, 'show_if' => array( 'photo_consent' => array( '1' ) ) ),
					self::note( 'support_message', 'پیام برای پشتیبانی', false, 600 ),
				),
			),
		);
	}

	/**
	 * @param array<string,mixed> $field  Field.
	 * @param array<string,mixed> $values Answers.
	 */
	public static function visible( array $field, array $values ): bool {
		foreach ( (array) ( $field['show_if'] ?? array() ) as $key => $allowed ) {
			$val = $values[ $key ] ?? '';
			if ( ! is_scalar( $val ) || ! in_array( (string) $val, (array) $allowed, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The questions that exist for these answers, without the hidden ones.
	 *
	 * @param array<string,mixed> $values Answers.
	 * @return array<int,array<string,mixed>>
	 */
	public static function visible_steps( array $values, ?array $steps = null ): array {
		$out = array();
		foreach ( $steps ?? self::steps() as $step ) {
			$step['fields'] = array_values(
				array_filter(
					$step['fields'],
					static function ( array $f ) use ( $values ): bool {
						return self::visible( $f, $values );
					}
				)
			);
			$out[] = $step;
		}
		return $out;
	}

	/**
	 * Answers that send the order to support instead of straight to the invoice.
	 *
	 * @param array<string,mixed> $values Answers.
	 */
	public static function needs_review( array $values ): bool {
		return self::RESULT_DONE !== (string) ( $values['result'] ?? '' );
	}
}
