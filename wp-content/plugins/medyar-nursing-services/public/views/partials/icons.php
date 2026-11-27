<?php
/**
 * Inline SVG icons for MNS (24×24, stroke 1.8, Feather-like). Add new icons in the same style only.
 *
 * @package medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mns_icon' ) ) {
	/**
	 * @param string $name  Icon key.
	 * @param string $class Extra classes (e.g. `mns-icon--dir` to mirror in RTL).
	 */
	function mns_icon( string $name, string $class = '' ): string {
		$paths = array(
			'home'         => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5z"/>',
			'plus'         => '<path d="M12 5v14M5 12h14"/>',
			'list'         => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
			'users'        => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
			'invoice'      => '<path d="M5 3.5 7.3 5l2.4-1.5L12 5l2.3-1.5L16.7 5 19 3.5v17L16.7 19l-2.4 1.5L12 19l-2.3 1.5L7.3 19 5 20.5z"/><path d="M8.5 9.5h7M8.5 13.5h7"/>',
			'calendar'     => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
			'star'         => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.8 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/>',
			'heart'        => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/>',
			'grid'         => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
			'user'         => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
			'gender-female' => '<circle cx="12" cy="9" r="5"/><path d="M12 14v7M9 18h6"/>',
			'gender-male'  => '<circle cx="10" cy="14" r="5"/><path d="m14 10 6-6M15 4h5v5"/>',
			'user-check'   => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m16 11 2 2 4-4"/>',
			'wallet'       => '<path d="M19 7V5.5A1.5 1.5 0 0 0 17.5 4H5a2 2 0 0 0 0 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6"/><path d="M16.5 14h.01"/>',
			'clock'        => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'logout'       => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l-5-5 5-5M5 12h11"/>',
			'external'     => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14 21 3"/>',
			'chevron'      => '<path d="m15 18-6-6 6-6"/>',
			'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
			'check'        => '<path d="M20 6 9 17l-5-5"/>',
			'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
			'x'            => '<path d="M18 6 6 18M6 6l12 12"/>',
			'x-circle'     => '<circle cx="12" cy="12" r="9"/><path d="m15 9-6 6M9 9l6 6"/>',
			'alert'        => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
			'info'         => '<circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>',
			'phone'        => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.5 2.7.6a2 2 0 0 1 1.7 2z"/>',
			'copy'         => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
			'lock'         => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			'camera'       => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
			'upload'       => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
			'file'         => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
			'trash'        => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>',
			'edit'         => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
			'crosshair'    => '<circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2.5"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
			'map-pin'      => '<path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
			'activity'     => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
			'pill'         => '<path d="M10.5 20.5 3.5 13.5a5 5 0 0 1 7-7l7 7a5 5 0 0 1-7 7z"/><path d="m8.5 8.5 7 7"/>',
			'flag'         => '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><path d="M4 22v-7"/>',
			'shield'       => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
			'search'       => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
			'more'         => '<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>',
			'timer'        => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2M9 2h6"/>',
			'repeat'       => '<path d="m17 1 4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
			'bandage'      => '<path d="M12 12h.01"/><path d="M10 10v4h4v-4z"/><path d="m14.5 5.5 4 4a3.5 3.5 0 0 1-5 5l-4-4a3.5 3.5 0 0 1 5-5z"/><path d="m5.5 14.5 4 4a3.5 3.5 0 0 0 5-5l-4-4a3.5 3.5 0 0 0-5 5z"/>',
			'droplet'      => '<path d="M12 2.7c.3 0 6 6.3 6 10.3a6 6 0 1 1-12 0c0-4 5.7-10.3 6-10.3z"/>',
			'filter'       => '<path d="M4 7h16M7 12h10M10 17h4"/>',
			'headphones'   => '<path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>',
			'download'     => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
			'card'         => '<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="M2.5 10h19M6.5 15h3"/>',
			'user-plus'    => '<path d="M15 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
			'file-text'    => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
			'doc-list'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 12h8M8 16h8"/>',
			'cap'          => '<path d="m2 9 10-5 10 5-10 5z"/><path d="M6 11.5V16c0 1.5 2.7 3 6 3s6-1.5 6-3v-4.5"/>',
			'gift'         => '<rect x="3" y="8" width="18" height="13" rx="1"/><path d="M12 8v13M3 12h18M12 8H7.5a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8zM12 8h4.5a2.5 2.5 0 0 0 0-5C13 3 12 8 12 8z"/>',

			/* One meaning, one icon: panel sections, documents and actions. */
			'orders'         => '<path d="M9 4.5H7a2 2 0 0 0-2 2V19a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V6.5a2 2 0 0 0-2-2h-2"/><rect x="9" y="2.5" width="6" height="4" rx="1.2"/><path d="M8.5 11.5h.01M11.5 11.5h4M8.5 16h.01M11.5 16h4"/>',
			'checklist'      => '<path d="M9 4.5H7a2 2 0 0 0-2 2V19a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V6.5a2 2 0 0 0-2-2h-2"/><rect x="9" y="2.5" width="6" height="4" rx="1.2"/><path d="m8 11.5 1.2 1.2 2.2-2.4M14 11.7h2M8 16.5l1.2 1.2 2.2-2.4M14 16.7h2"/>',
			'report'         => '<path d="M11 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v4"/><path d="M8 8h5M8 12h3"/><path d="M17.9 12.6a1.7 1.7 0 0 1 2.4 2.4L15 20.3l-3.1.7.7-3.1z"/>',
			'earnings'       => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.8"/><path d="M6 12h.01M18 12h.01"/>',
			'schedule'       => '<path d="M10 21H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2v4"/><path d="M15.5 2v4M7.5 2v4M3 10h8"/><circle cx="16.5" cy="16.5" r="4.8"/><path d="M16.5 14.3v2.4l1.7 1.1"/>',
			'recurring'      => '<path d="M10 21H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2v4"/><path d="M15.5 2v4M7.5 2v4M3 10h8"/><path d="M12.6 15.6a4.3 4.3 0 0 1 7.6-1.2M20.7 11.8v2.8h-2.8M20.9 17.4a4.3 4.3 0 0 1-7.6 1.2M12.8 21.2v-2.8h2.8"/>',
			'calendar-check' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8.5 15.5l2.3 2.3 4.7-4.6"/>',
			'survey'         => '<path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="m12 6.3 1.15 2.3 2.55.37-1.85 1.8.44 2.53L12 12.1l-2.29 1.2.44-2.53-1.85-1.8 2.55-.37z"/>',
			'nurse'          => '<path d="M7.3 8 6.5 3.9c3.6-1.7 7.4-1.7 11 0L16.7 8z"/><path d="M12 4.1v2.8M10.6 5.5h2.8"/><path d="M8.2 8v1.3a3.8 3.8 0 0 0 7.6 0V8"/><path d="M4.5 21v-1a5 5 0 0 1 5-5h5a5 5 0 0 1 5 5v1"/>',
			'track'          => '<path d="M17 2.5a4 4 0 0 1 4 4c0 3-4 7-4 7s-4-4-4-7a4 4 0 0 1 4-4z"/><path d="M17 6.5h.01"/><circle cx="5" cy="19" r="2"/><path d="M9.5 19h2M14.5 19H15a2 2 0 0 0 2-2M5 14.5V13a2 2 0 0 1 2-2h1.5"/>',
			'navigate'       => '<path d="M10.6 2.6a2 2 0 0 1 2.8 0l8 8a2 2 0 0 1 0 2.8l-8 8a2 2 0 0 1-2.8 0l-8-8a2 2 0 0 1 0-2.8z"/><path d="M8.5 15.5V13a2 2 0 0 1 2-2h5"/><path d="M13 8.5l2.5 2.5-2.5 2.5"/>',
			'map'            => '<path d="M9 4 3 6.5V20l6-2.5 6 2.5 6-2.5V4l-6 2.5z"/><path d="M9 4v13.5M15 6.5V20"/>',
			'id-card'        => '<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><circle cx="8.5" cy="10.3" r="2"/><path d="M5.5 16a3 3 0 0 1 6 0M14 10h4.5M14 14h3"/>',
			'license'        => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M12 6.5v5M9.5 9h5M8 15h8M8 18h5"/>',
			'military'       => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m12 7.3 1.2 2.4 2.65.38-1.92 1.87.45 2.64L12 13.35l-2.38 1.24.45-2.64-1.92-1.87 2.65-.38z"/>',
			'building'       => '<path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M16 9h2a2 2 0 0 1 2 2v10M2.5 21h19"/><path d="M8 7h.01M12 7h.01M8 11h.01M12 11h.01M10 21v-4"/>',
			'briefcase'      => '<rect x="2.5" y="7" width="19" height="13" rx="2"/><path d="M8.5 7V5a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v2M2.5 12.5h19M12 11.5v2"/>',
			'login'          => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5M15 12H3"/>',
			'transfer'       => '<path d="m17 3 4 4-4 4M21 7H8M7 13l-4 4 4 4M3 17h13"/>',
			'medkit'         => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8.5 7V5a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v2M12 10.5v6M9 13.5h6"/>',
			'sliders'        => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',

			/* Service categories (one per catalog category slug, see MNS_Services::category_icon). Same grid, stroke and caps as the set above. */
			'cat-inj_serum'   => '<rect x="6" y="4" width="12" height="10" rx="3"/><path d="M12 2v2"/><path d="M12 7c1.2 1.4 2 2.3 2 3.3a2 2 0 0 1-4 0c0-1 .8-1.9 2-3.3z"/><path d="M12 14v3a3 3 0 0 0 3 3h5"/>',
			'cat-wound'       => '<g transform="rotate(-45 12 12)"><rect x="1.5" y="8" width="21" height="8" rx="4"/><path d="M9 8v8M15 8v8M12 11h.01M12 13h.01"/></g>',
			'cat-catheter'    => '<path d="M6.5 9h11l.9 11.2a.8.8 0 0 1-.8.8H6.4a.8.8 0 0 1-.8-.8z"/><path d="M12 9V6a3 3 0 0 0-3-3H6"/><path d="M9.5 14h5M9.5 17.5h5"/>',
			'cat-tube_stoma'  => '<circle cx="5" cy="6" r="2"/><circle cx="19" cy="18" r="2"/><path d="M7 6h8a3 3 0 0 1 0 6H9a3 3 0 0 0 0 6h8"/>',
			'cat-vitals'      => '<path d="M6 3v6a5 5 0 0 0 10 0V3M4.5 3H7.5M14.5 3h3"/><path d="M11 14v3a4 4 0 0 0 8 0v-3"/><circle cx="19" cy="12" r="2"/>',
			'cat-post_dis'    => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-9.5z"/><path d="M12 11v6M9 14h6"/>',
			'cat-hourly'      => '<path d="M6 2h12M6 22h12"/><path d="M7 2c0 5 5 6 5 10s-5 5-5 10M17 2c0 5-5 6-5 10s5 5 5 10"/>',
			'cat-respiratory' => '<path d="M12 3v8"/><path d="M12 11v6c0 1.8-2.5 3-4.7 4-1.9.9-3.8.5-3.8-1.5 0-3 1.5-7 3.5-9.2C8.6 8.5 11 9 12 11z"/><path d="M12 11v6c0 1.8 2.5 3 4.7 4 1.9.9 3.8.5 3.8-1.5 0-3-1.5-7-3.5-9.2C15.4 8.5 13 9 12 11z"/>',
			'cat-education'   => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
			'cat-other'       => '<circle cx="12" cy="12" r="9"/><path d="M8 12h.01M12 12h.01M16 12h.01"/>',
		);

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		$classes = trim( 'mns-icon ' . $class );
		return '<svg class="' . esc_attr( $classes ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}
}
