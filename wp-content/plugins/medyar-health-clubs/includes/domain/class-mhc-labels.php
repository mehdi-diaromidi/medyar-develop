<?php
/**
 * Central Persian labels (statuses never shown as English keys).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Labels {

	/**
	 * Course status labels.
	 *
	 * @return array<string,string>
	 */
	public static function course_statuses(): array {
		return array(
			'pending_payment'  => 'در انتظار پرداخت',
			'awaiting_doctor'  => 'در حال انتخاب پزشک',
			'intake'            => 'تکمیل پرونده',
			'scheduling'       => 'انتخاب زمان شروع',
			'monitoring'       => 'در حال پایش',
			'review'           => 'آماده بررسی پزشک',
			'prescribed'       => 'نسخه آماده است',
			'repeat_pending'   => 'در انتظار پایش دوباره',
			'review_after'     => 'بررسی بعد از دارو',
			'awaiting_result'  => 'در انتظار نتیجه',
			'closed'           => 'پایان دوره',
			'expired'          => 'منقضی‌شده',
		);
	}

	public static function course_status( string $key ): string {
		$map = self::course_statuses();
		return $map[ $key ] ?? $key;
	}
}
