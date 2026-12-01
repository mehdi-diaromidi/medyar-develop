<?php
/**
 * Shared admin UI bits.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Admin_UI {

	/** Small hint under a title. */
	public static function hint( string $text ): string {
		return '<p class="mhc-hint"><span class="dashicons dashicons-info" aria-hidden="true"></span> ' . esc_html( $text ) . '</p>';
	}

	public static function enqueue_hint_css(): void {
		$css = '.mhc-hint{display:flex;align-items:flex-start;gap:6px;margin:6px 0 14px;color:#646970;font-size:13px;line-height:1.5}.mhc-hint .dashicons{width:18px;height:18px;font-size:18px;color:#2271b1;margin-top:1px}';
		wp_register_style( 'mhc-admin-hint', false, array(), MHC_VERSION );
		wp_enqueue_style( 'mhc-admin-hint' );
		wp_add_inline_style( 'mhc-admin-hint', $css );
	}
}
