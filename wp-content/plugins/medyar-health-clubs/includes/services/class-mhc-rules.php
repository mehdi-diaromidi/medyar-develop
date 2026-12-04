<?php
/**
 * Parse nurse-style rules text into sections for mns-rules markup.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Rules {

	/**
	 * Default patient rules (mockup P-03b) until admin overrides.
	 */
	public static function default_patient_text(): string {
		return implode(
			"\n",
			array(
				'۱. ماهیت خدمت',
				'۱ـ۱. این سامانه برای پایش فشار خون در خانه و ارسال نتیجه به پزشک شماست و پایش اورژانسی یا لحظه‌ای نیست.',
				'۱ـ۲. در صورت درد قفسهٔ سینه، تنگی نفس شدید یا علائم شدید دیگر با ۱۱۵ تماس بگیرید.',
				'۲. اطلاعات پزشکی و حریم خصوصی',
				'۲ـ۱. اطلاعات پرونده و نوبت‌های شما فقط برای پزشک همان دوره و مدیر مدیار نمایش داده می‌شود.',
				'۲ـ۲. با پذیرش این رضایت‌نامه، اجازه می‌دهید این اطلاعات با پزشک دوره به اشتراک گذاشته شود.',
				'۳. پرداخت و لغو',
				'۳ـ۱. هزینهٔ دوره قبل از شروع پایش پرداخت می‌شود.',
				'۳ـ۲. بعد از شروع پایش، دوره قابل لغو نیست.',
				'۴. ثبت درست اعداد',
				'۴ـ۱. اعداد را همان‌طور که دستگاه نشان می‌دهد وارد کنید؛ نوبت ثبت‌شده قابل اصلاح نیست.',
			)
		);
	}

	/**
	 * @return array<int,array{no:string,title:string,clauses:array<int,array{no:string,lines:array<int,string>,subs:array<int,array{mark:string,lines:array<int,string>}>}>}>
	 */
	public static function parse( string $text ): array {
		$sections = array();
		$lines    = preg_split( '/\r\n|\r|\n/', $text ) ?: array();
		foreach ( $lines as $line ) {
			$line = trim( (string) preg_replace( '/^\x{FEFF}/u', '', (string) $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^([۰-۹]+)ـ([۰-۹]+)\.\s*(.+)$/u', $line, $m ) ) {
				$s = count( $sections ) - 1;
				if ( $s >= 0 ) {
					$sections[ $s ]['clauses'][] = array(
						'no'    => $m[1] . 'ـ' . $m[2],
						'lines' => array( $m[3] ),
						'subs'  => array(),
					);
				}
				continue;
			}
			if ( preg_match( '/^([۰-۹]+)\.\s*(.+)$/u', $line, $m ) ) {
				$sections[] = array(
					'no'      => $m[1],
					'title'   => $m[2],
					'clauses' => array(),
				);
				continue;
			}
			$s = count( $sections ) - 1;
			$c = $s >= 0 ? count( $sections[ $s ]['clauses'] ) - 1 : -1;
			if ( $c < 0 ) {
				continue;
			}
			if ( preg_match( '/^(الف|ب|ج|د)\)\s*(.+)$/u', $line, $m ) ) {
				$sections[ $s ]['clauses'][ $c ]['subs'][] = array(
					'mark'  => $m[1],
					'lines' => array( $m[2] ),
				);
				continue;
			}
			$u = count( $sections[ $s ]['clauses'][ $c ]['subs'] ) - 1;
			if ( $u >= 0 ) {
				$sections[ $s ]['clauses'][ $c ]['subs'][ $u ]['lines'][] = $line;
			} else {
				$sections[ $s ]['clauses'][ $c ]['lines'][] = $line;
			}
		}
		return $sections;
	}
}
