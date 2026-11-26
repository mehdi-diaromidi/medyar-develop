<?php
/**
 * Custom questions a service asks the patient while ordering (admin builder → order wizard → order essentials).
 *
 * Stored in service config as config.questions = [ {key, type, label, help, required, options[], unit} ].
 * Answers travel in order essentials under the question key (always prefixed "q_"), as plain strings.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Service_Questions {

	public const TYPES = array(
		'choice' => 'انتخاب یکی',
		'multi'  => 'انتخاب چندتایی',
		'text'   => 'متن کوتاه',
		'number' => 'عدد',
		'check'  => 'بله / خیر',
	);

	public const MAX = 10;

	/**
	 * @param array<string,mixed> $service Service row.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_service( array $service ): array {
		$q = $service['config']['questions'] ?? array();
		return is_array( $q ) ? array_values( array_filter( $q, 'is_array' ) ) : array();
	}

	/**
	 * Clean what the admin builder sent. Throws on a question that cannot work.
	 *
	 * @param mixed $raw Decoded JSON.
	 * @return array<int,array<string,mixed>>
	 * @throws MNS_Error On invalid question.
	 */
	public static function sanitize_admin( $raw ): array {
		$out  = array();
		$seen = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, self::MAX ) as $i => $q ) {
			if ( ! is_array( $q ) ) {
				continue;
			}
			$type  = sanitize_key( (string) ( $q['type'] ?? 'text' ) );
			$label = trim( sanitize_text_field( (string) ( $q['label'] ?? '' ) ) );
			if ( ! isset( self::TYPES[ $type ] ) ) {
				$type = 'text';
			}
			if ( '' === $label ) {
				throw MNS_Error::validation( 'متن سؤال ' . ( $i + 1 ) . ' خالی است.', 'questions' );
			}
			$key = sanitize_key( (string) ( $q['key'] ?? '' ) );
			if ( 0 !== strpos( $key, 'q_' ) || isset( $seen[ $key ] ) ) {
				$key = 'q_' . substr( md5( $label . microtime() . $i ), 0, 6 );
			}
			$seen[ $key ] = true;
			$row = array(
				'key'      => $key,
				'type'     => $type,
				'label'    => function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 120 ) : substr( $label, 0, 120 ),
				'help'     => sanitize_text_field( (string) ( $q['help'] ?? '' ) ),
				'required' => ! empty( $q['required'] ),
			);
			if ( in_array( $type, array( 'choice', 'multi' ), true ) ) {
				$opts = array();
				foreach ( (array) ( $q['options'] ?? array() ) as $o ) {
					$o = trim( sanitize_text_field( (string) $o ) );
					if ( '' !== $o && ! in_array( $o, $opts, true ) ) {
						$opts[] = $o;
					}
				}
				if ( count( $opts ) < 2 ) {
					throw MNS_Error::validation( 'سؤال «' . $label . '» حداقل دو گزینه لازم دارد.', 'questions' );
				}
				$row['options'] = array_slice( $opts, 0, 20 );
			}
			if ( 'number' === $type ) {
				$row['unit'] = sanitize_text_field( (string) ( $q['unit'] ?? '' ) );
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Check the patient's answers for every service in the order.
	 *
	 * @param array<int,array<string,mixed>> $services   Service rows.
	 * @param array<string,mixed>            $essentials Cleaned essentials.
	 * @throws MNS_Error On a missing / invalid answer.
	 */
	public static function validate( array $services, array $essentials ): void {
		foreach ( $services as $svc ) {
			foreach ( self::for_service( $svc ) as $q ) {
				$key = (string) ( $q['key'] ?? '' );
				$val = isset( $essentials[ $key ] ) ? trim( (string) $essentials[ $key ] ) : '';
				if ( '' === $val ) {
					if ( ! empty( $q['required'] ) ) {
						throw MNS_Error::validation( 'به سؤال «' . (string) $q['label'] . '» پاسخ دهید.', $key );
					}
					continue;
				}
				$type = (string) ( $q['type'] ?? 'text' );
				if ( 'choice' === $type && ! in_array( $val, (array) ( $q['options'] ?? array() ), true ) ) {
					throw MNS_Error::validation( 'پاسخ «' . (string) $q['label'] . '» معتبر نیست.', $key );
				}
				if ( 'multi' === $type ) {
					foreach ( array_map( 'trim', explode( '،', $val ) ) as $one ) {
						if ( '' !== $one && ! in_array( $one, (array) ( $q['options'] ?? array() ), true ) ) {
							throw MNS_Error::validation( 'پاسخ «' . (string) $q['label'] . '» معتبر نیست.', $key );
						}
					}
				}
				if ( 'number' === $type && ! is_numeric( strtr( $val, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ) ) ) ) {
					throw MNS_Error::validation( 'پاسخ «' . (string) $q['label'] . '» باید عدد باشد.', $key );
				}
			}
		}
	}

	/**
	 * Join what the patient wrote about «سایر» into the answer itself («سایر: …»), so every screen shows it.
	 *
	 * @param array<int,array<string,mixed>> $services   Service rows.
	 * @param array<string,mixed>            $essentials Validated essentials.
	 * @return array<string,mixed>
	 * @throws MNS_Error When «سایر» is picked without a word about it.
	 */
	public static function merge_other( array $services, array $essentials ): array {
		foreach ( $services as $svc ) {
			foreach ( self::for_service( $svc ) as $q ) {
				if ( ! in_array( (string) ( $q['type'] ?? '' ), array( 'choice', 'multi' ), true ) ) {
					continue;
				}
				$key = (string) ( $q['key'] ?? '' );
				if ( ! isset( $essentials[ $key ] ) ) {
					continue;
				}
				$picked = 'multi' === $q['type'] ? array_map( 'trim', explode( '،', (string) $essentials[ $key ] ) ) : array( trim( (string) $essentials[ $key ] ) );
				foreach ( $picked as $i => $one ) {
					if ( ! preg_match( '/^سایر($|[\s(（])/u', $one ) ) {
						continue;
					}
					$written = trim( (string) ( $essentials[ $key . '_other' ] ?? '' ) );
					if ( '' === $written ) {
						throw MNS_Error::validation( 'برای «سایر» در سؤال «' . (string) $q['label'] . '» توضیح بنویسید.', $key );
					}
					$picked[ $i ]       = $one . ': ' . $written;
					$essentials[ $key ] = implode( '، ', $picked );
					break;
				}
				unset( $essentials[ $key . '_other' ] );
			}
		}
		return $essentials;
	}

	/**
	 * Label of a question key for the given service (admin order detail).
	 *
	 * @param array<string,mixed>|null $service Service.
	 */
	public static function label_for( string $key, $service ): string {
		if ( ! is_array( $service ) ) {
			return '';
		}
		foreach ( self::for_service( $service ) as $q ) {
			if ( (string) ( $q['key'] ?? '' ) === $key ) {
				return (string) $q['label'];
			}
		}
		return '';
	}
}
