<?php
/**
 * Club icons (17 new) with fallback to mns_icon().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Icons {

	/**
	 * @var array<string,string>|null
	 */
	private static $cache = null;

	/**
	 * Inline SVG like mns_icon(); class always includes mns-icon.
	 */
	public static function get( string $name, string $class = '' ): string {
		$name = sanitize_key( $name );
		$map  = self::paths();
		if ( isset( $map[ $name ] ) ) {
			$cls = trim( 'mns-icon ' . $class );
			return '<svg class="' . esc_attr( $cls ) . '" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $map[ $name ] . '</svg>';
		}
		if ( function_exists( 'mns_icon' ) ) {
			return (string) mns_icon( $name, $class );
		}
		return '';
	}

	/**
	 * Inner path markup from assets/icons/*.svg.
	 *
	 * @return array<string,string>
	 */
	private static function paths(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		self::$cache = array();
		$dir = MHC_PLUGIN_DIR . 'assets/icons/';
		if ( ! is_dir( $dir ) ) {
			return self::$cache;
		}
		foreach ( glob( $dir . '*.svg' ) as $file ) {
			$key = sanitize_key( basename( $file, '.svg' ) );
			$raw = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( '' === $raw ) {
				continue;
			}
			if ( preg_match( '#<svg[^>]*>(.*)</svg>#si', $raw, $m ) ) {
				self::$cache[ $key ] = trim( $m[1] );
			}
		}
		return self::$cache;
	}
}

/**
 * Convenience wrapper matching mns_icon() style.
 */
function mhc_icon( string $name, string $class = '' ): string {
	return MHC_Icons::get( $name, $class );
}
