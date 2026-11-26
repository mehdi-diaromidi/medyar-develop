<?php
/**
 * Shared WP_List_Table base: Persian digits in pagination (no global gettext).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

abstract class MNS_List_Table_Base extends WP_List_Table {

	/**
	 * Replace Latin digits in pagination HTML with Persian (Q-11 / Q-13).
	 *
	 * @param string $which top|bottom.
	 */
	protected function pagination( $which ): void {
		ob_start();
		parent::pagination( $which );
		$html = (string) ob_get_clean();
		if ( '' !== $html ) {
			$html = self::fa_digits_in_html( $html );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * @param string $html Raw HTML snippet.
	 */
	public static function fa_digits_in_html( string $html ): string {
		if ( ! class_exists( 'MNS_Format', true ) || ! method_exists( 'MNS_Format', 'digits' ) ) {
			return $html;
		}
		// Only visible text between tags: hrefs (paged=2), entities (&#038;), size/value attrs stay Latin.
		$parts = preg_split( '/(<[^>]*>|&#?[a-z0-9]+;)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $html;
		}
		foreach ( $parts as $i => $part ) {
			if ( '' === $part || '<' === $part[0] || '&' === $part[0] ) {
				continue;
			}
			$parts[ $i ] = (string) preg_replace_callback(
				'/\d+/',
				static function ( $m ) {
					return MNS_Format::digits( $m[0] );
				},
				$part
			);
		}
		return implode( '', $parts );
	}
}
