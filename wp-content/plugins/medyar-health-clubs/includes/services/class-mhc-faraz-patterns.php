<?php
/**
 * Faraz SMS patterns of the club messages, created from the SMS settings tab the same way the nursing plugin
 * does it (Faraz SMS plugin's API key and transport; text and variable rules shared with MNS_Faraz_Patterns).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Faraz_Patterns {

	private const LENGTHS = array(
		'name'      => 60,
		'doctor'    => 60,
		'mc_number' => 20,
		'reason'    => 200,
		'code'      => 20,
		'invite'    => 12,
		'course'    => 12,
		'doctor_id' => 12,
	);

	private const DEFAULT_LENGTH = 100;

	public static function boot(): void {
		add_action( 'wp_ajax_mhc_sms_make_pattern', array( __CLASS__, 'ajax_make' ) );
	}

	/** '' when patterns can be created from here, otherwise what is missing. */
	public static function unavailable_reason(): string {
		if ( ! class_exists( 'MNS_Faraz_Patterns' ) ) {
			return 'افزونه‌ی خدمات پرستاری فعال نیست.';
		}
		return MNS_Faraz_Patterns::unavailable_reason();
	}

	/** «ساخت پترن در فراز»: creates it from the text on screen and keeps both the text and the new code. */
	public static function ajax_make(): void {
		if ( ! current_user_can( MHC_Roles::CAP_MANAGE ) ) {
			wp_send_json_error( array( 'message' => 'شما اجازه‌ی این کار را ندارید.' ), 403 );
		}
		check_ajax_referer( 'mhc_sms_pattern' );
		$event    = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( (string) $_POST['event'] ) ) : '';
		$template = isset( $_POST['template'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['template'] ) ) : '';
		$events   = MHC_Sms::events();
		if ( isset( $events[ $event ] ) && 'admin' === ( $events[ $event ]['group'] ?? '' ) ) {
			$template = MHC_Sms::with_admin_head( $template );
		}
		$hits = (int) get_transient( 'mhc_sms_pattern_rl_' . get_current_user_id() );
		if ( $hits >= 60 ) {
			wp_send_json_error( array( 'message' => 'تعداد درخواست‌ها زیاد است؛ یک دقیقه بعد دوباره تلاش کنید.' ), 429 );
		}
		set_transient( 'mhc_sms_pattern_rl_' . get_current_user_id(), $hits + 1, 60 );
		try {
			$code = self::create( $event, $template );
		} catch ( RuntimeException $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage(), 'stop' => '' !== self::unavailable_reason() ) );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'ساخت پترن ممکن نشد.' ) );
		}
		// The text is saved with its code, because a send takes its variables from the text.
		$sms = MHC_Settings::get( 'sms' );
		$sms = is_array( $sms ) ? $sms : array();
		$row = isset( $sms[ $event ] ) && is_array( $sms[ $event ] ) ? $sms[ $event ] : array( 'enabled' => MHC_Sms::config( $event )['enabled'] );
		$row['text']         = $template;
		$row['pattern']      = $code;
		$row['pattern_text'] = $template;
		$sms[ $event ]  = $row;
		MHC_Settings::update_many( array( 'sms' => $sms ) );
		wp_send_json_success( array( 'code' => $code, 'text' => $template ) );
	}

	/**
	 * Creates the pattern of one club event in the Faraz panel.
	 *
	 * @return string The new pattern code.
	 * @throws RuntimeException With Faraz's own message when it refuses.
	 */
	public static function create( string $event, string $template ): string {
		$catalog = MHC_Sms::events();
		if ( ! isset( $catalog[ $event ] ) ) {
			throw new RuntimeException( 'رویداد نامعتبر است.' );
		}
		$missing = self::unavailable_reason();
		if ( '' !== $missing ) {
			throw new RuntimeException( $missing );
		}
		if ( '' === trim( $template ) ) {
			throw new RuntimeException( 'متن پیامک خالی است.' );
		}
		preg_match_all( '/[{%]([a-z_]+)[}%]/', $template, $found );
		$names = $found[1];
		$alien = array_diff( $names, array_map( 'strval', (array) $catalog[ $event ]['vars'] ) );
		if ( $alien ) {
			throw new RuntimeException( 'این متغیر در این پیامک مقدار ندارد: ' . implode( '، ', $alien ) );
		}
		// Faraz wants a label in front of every variable: «{name} {url}» is refused.
		if ( preg_match( '/\{[a-z_]+\}[^\p{L}{}]*\{[a-z_]+\}/u', $template ) ) {
			throw new RuntimeException( 'فراز دو متغیر پشت سر هم را نمی‌پذیرد؛ پیش از هر متغیر نام آن را بنویسید.' );
		}
		if ( count( $names ) !== count( array_unique( $names ) ) ) {
			throw new RuntimeException( 'فراز هر متغیر را فقط یک بار می‌پذیرد؛ تکرارها را حذف کنید.' );
		}

		$body = array(
			'text'        => MNS_Faraz_Patterns::pattern_text( $template ),
			'share'       => 0,
			'website'     => get_site_url(),
			'category'    => 255,
			'description' => 'باشگاه سلامت مدیار / ' . (string) $catalog[ $event ]['title'],
		);
		foreach ( $names as $name ) {
			$body['vars'][] = array(
				'var'    => MNS_Faraz_Patterns::safe_name( $name ),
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
			throw new RuntimeException( 'فراز نپذیرفت: ' . sanitize_text_field( $why ) );
		}
		return $code;
	}
}
