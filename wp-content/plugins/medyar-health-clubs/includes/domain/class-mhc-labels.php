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

	/**
	 * The three stages a course goes through, for admin lists and counts.
	 * «منقضی‌شده» (unpaid sign-up that timed out) belongs to none of them.
	 *
	 * @return array<string,array{label:string,statuses:array<int,string>}>
	 */
	public static function course_phases(): array {
		return array(
			'signup'  => array(
				'label'    => 'ثبت‌نام',
				'statuses' => array( 'pending_payment', 'awaiting_doctor', 'intake', 'scheduling' ),
			),
			'running' => array(
				'label'    => 'در حال تکمیل',
				'statuses' => array( 'monitoring', 'review', 'prescribed', 'repeat_pending', 'review_after', 'awaiting_result' ),
			),
			'done'    => array(
				'label'    => 'تکمیل‌شده',
				'statuses' => array( 'closed' ),
			),
		);
	}

	/** Stage key of a status ('' for expired / unknown). */
	public static function phase_of( string $status ): string {
		foreach ( self::course_phases() as $key => $phase ) {
			if ( in_array( $status, $phase['statuses'], true ) ) {
				return $key;
			}
		}
		return '';
	}

	/** SQL list of a stage's statuses: 'a','b'. Values are fixed keys, never user input. */
	public static function phase_sql( string $phase ): string {
		$list = self::course_phases()[ $phase ]['statuses'] ?? array( '__none__' );
		return "'" . implode( "','", $list ) . "'";
	}

	public static function course_status( string $key ): string {
		$map = self::course_statuses();
		return $map[ $key ] ?? $key;
	}
}
