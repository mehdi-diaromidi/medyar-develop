<?php
/**
 * Faraz SMS patterns of the nursing messages: the text form their panel accepts, and creating a pattern there
 * through the Faraz SMS plugin (its API key and transport).
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Faraz_Patterns {

	/** Longest value each variable may carry; anything not listed gets the default. */
	private const LENGTHS = array(
		'code'         => 30,
		'amount'       => 20,
		'count'        => 10,
		'token'        => 50,
		'patient_name' => 50,
		'name'         => 50,
		'date'         => 40,
		'shift'        => 40,
		'discount'     => 60,
		'reason'       => 200,
		'replacement'  => 100,
		'summary'      => 300,
		'service'      => 120,
		'address'      => 300,
		'area'         => 60,
		'loc'          => 600,
		'phone'        => 20,
		'nurse_phone'  => 20,
		'nurse_name'   => 60,
		'nurse_gender' => 10,
		'license'      => 32,
		'source'       => 30,
		'ref'          => 30,
		'oid'          => 20,
		'nid'          => 20,
	);

	private const DEFAULT_LENGTH = 100;

	/**
	 * The name a variable has inside a pattern. Faraz's panel percent-decodes the text, so a name starting with two
	 * hex characters («date») is eaten; such names get a «v» in front, here and when sending.
	 */
	public static function safe_name( string $name ): string {
		return preg_match( '/^[0-9a-fA-F]{2}/', $name ) ? 'v' . $name : $name;
	}

	/** «{code}» → «%code%», with the safe names. */
	public static function pattern_text( string $template ): string {
		return trim(
			(string) preg_replace_callback(
				'/[{%]([a-z_]+)[}%]/',
				static function ( array $m ): string {
					return '%' . self::safe_name( $m[1] ) . '%';
				},
				str_replace( "\r\n", "\n", $template )
			)
		);
	}

	/**
	 * The values as the pattern API wants them: safe names, and never empty (an empty one refuses the whole message).
	 *
	 * @param array<string,mixed> $vars Variables by their name in our texts.
	 * @return array<string,string>
	 */
	public static function send_vars( array $vars ): array {
		$out = array();
		foreach ( $vars as $name => $value ) {
			$value = trim( (string) $value );
			$out[ self::safe_name( (string) $name ) ] = '' === $value ? '-' : $value;
		}
		return $out;
	}

	/** '' when patterns can be created from here, otherwise what is missing. */
	public static function unavailable_reason(): string {
		if ( ! function_exists( 'farazsms_sms_pattern_request' ) || ! function_exists( 'farazsms_get_apikey' ) ) {
			return 'افزونه‌ی فراز اس‌ام‌اس فعال نیست.';
		}
		if ( '' === trim( (string) farazsms_get_apikey() ) ) {
			return 'کلید دسترسی (Api-Key) در تنظیمات افزونه‌ی فراز اس‌ام‌اس وارد نشده است.';
		}
		return '';
	}

	/**
	 * Creates the pattern of one event in the Faraz panel.
	 *
	 * @return string The new pattern code.
	 * @throws MNS_Error With Faraz's own message when it refuses.
	 */
	public static function create( string $event, string $template ): string {
		$catalog = MNS_Sms::events_catalog();
		if ( ! isset( $catalog[ $event ] ) ) {
			throw MNS_Error::validation( 'رویداد نامعتبر است.', 'event' );
		}
		$missing = self::unavailable_reason();
		if ( '' !== $missing ) {
			throw MNS_Error::validation( $missing, 'faraz' );
		}
		if ( '' === trim( $template ) ) {
			throw MNS_Error::validation( 'متن پیامک خالی است.', 'template' );
		}
		preg_match_all( '/[{%]([a-z_]+)[}%]/', $template, $found );
		$names = $found[1];
		$known = array_map( 'strval', (array) $catalog[ $event ]['vars'] );
		$alien = array_diff( $names, $known );
		if ( $alien ) {
			throw MNS_Error::validation( 'این متغیر در این پیامک مقدار ندارد: ' . implode( '، ', $alien ), 'template' );
		}
		// Faraz wants a label in front of every variable: «{date} - {shift}» is refused.
		if ( preg_match( '/\{[a-z_]+\}[^\p{L}{}]*\{[a-z_]+\}/u', $template ) ) {
			throw MNS_Error::validation( 'فراز دو متغیر پشت سر هم را نمی‌پذیرد؛ پیش از هر متغیر نام آن را بنویسید.', 'template' );
		}
		if ( count( $names ) !== count( array_unique( $names ) ) ) {
			throw MNS_Error::validation( 'فراز هر متغیر را فقط یک بار می‌پذیرد؛ تکرارها را حذف کنید.', 'template' );
		}

		$body = array(
			'text'        => self::pattern_text( $template ),
			'share'       => 0,
			'website'     => get_site_url(),
			'category'    => 255,
			'description' => 'خدمات پرستاری مدیار / ' . (string) $catalog[ $event ]['title'],
		);
		foreach ( $names as $name ) {
			$body['vars'][] = array(
				'var'    => self::safe_name( $name ),
				'type'   => 'str',
				'length' => self::LENGTHS[ $name ] ?? self::DEFAULT_LENGTH,
			);
		}

		$res  = farazsms_sms_pattern_request( 'POST', 'patterns', $body, (string) farazsms_get_apikey() );
		$data = json_decode( (string) ( $res['body'] ?? '' ), true );
		$code = '';
		if ( is_array( $data ) && 'success' === ( $data['status'] ?? '' ) ) {
			$inner = $data['data'] ?? '';
			$code  = is_array( $inner ) ? (string) ( $inner['code'] ?? '' ) : (string) $inner;
		}
		$code = sanitize_text_field( $code );
		if ( '' === $code ) {
			$why = is_array( $data ) ? ( $data['message'] ?? '' ) : '';
			$why = is_scalar( $why ) && '' !== (string) $why ? (string) $why : (string) wp_json_encode( $why, JSON_UNESCAPED_UNICODE );
			if ( '' === trim( $why, '"[]{}' ) ) {
				$why = 'پاسخ نامعتبر (کد ' . (int) ( $res['code'] ?? 0 ) . ')';
			}
			MNS_Log::error( 'faraz_pattern_refused', array( 'event' => $event, 'http' => (int) ( $res['code'] ?? 0 ), 'why' => $why ) );
			throw MNS_Error::validation( 'فراز نپذیرفت: ' . sanitize_text_field( $why ), 'faraz' );
		}
		return $code;
	}
}
