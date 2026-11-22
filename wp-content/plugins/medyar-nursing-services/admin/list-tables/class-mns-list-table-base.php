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
		if ( class_exists( 'MNS_Format', true ) && method_exists( 'MNS_Format', 'digits' ) ) {
			return (string) preg_replace_callback(
				'/\d+/',
				static function ( $m ) {
					return MNS_Format::digits( $m[0] );
				},
				$html
			);
		}
		if ( class_exists( 'MNS_Admin_Ui', true ) && method_exists( 'MNS_Admin_Ui', 'fa_n' ) ) {
			return (string) preg_replace_callback(
				'/\d+/',
				static function ( $m ) {
					return MNS_Admin_Ui::fa_n( $m[0] );
				},
				$html
			);
		}
		return $html;
	}
}
