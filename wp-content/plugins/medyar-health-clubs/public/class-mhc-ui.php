<?php
/**
 * Small UI helpers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_UI {

	public static function boot_icons(): void {
		if ( class_exists( 'MNS_UI', false ) && is_callable( array( 'MNS_UI', 'boot_icons' ) ) ) {
			MNS_UI::boot_icons();
		}
		// mhc_icon() loads from assets/icons; no extra boot needed.
	}

	/**
	 * Optional vector slot: prints <img> only when webp exists; otherwise empty string.
	 */
	public static function picture( string $name, int $w, int $h, string $alt = '' ): string {
		$name = sanitize_file_name( $name );
		$rel  = 'assets/img/' . $name . '.webp';
		$path = MHC_PLUGIN_DIR . $rel;
		if ( ! is_file( $path ) ) {
			return '';
		}
		$ver = (int) filemtime( $path );
		return sprintf(
			'<img class="bp-pic" src="%1$s" width="%2$d" height="%3$d" alt="%4$s" decoding="async" loading="lazy" />',
			esc_url( MHC_PLUGIN_URL . $rel . '?v=' . $ver ),
			$w,
			$h,
			esc_attr( $alt )
		);
	}

	/**
	 * @param array<int,array{slug:string,label:string,icon:string}> $nav Nav items.
	 */
	public static function bottom_nav( string $panel, string $current, array $nav ): void {
		if ( class_exists( 'MNS_UI', false ) && is_callable( array( 'MNS_UI', 'bottom_nav' ) ) ) {
			$items = array();
			foreach ( $nav as $item ) {
				$items[] = array(
					'slug'  => (string) ( $item['slug'] ?? '' ),
					'label' => (string) ( $item['label'] ?? '' ),
					'icon'  => (string) ( $item['icon'] ?? 'list' ),
				);
			}
			// MNS bottom_nav expects panel patient|nurse; reuse CSS by rendering our own if needed.
		}
		if ( empty( $nav ) ) {
			return;
		}
		echo '<nav class="mns-bottom-nav" aria-label="' . esc_attr__( 'منوی پایین', 'medyar-health-clubs' ) . '"><ul>';
		foreach ( $nav as $item ) {
			$slug  = (string) ( $item['slug'] ?? '' );
			$label = (string) ( $item['label'] ?? '' );
			$icon  = (string) ( $item['icon'] ?? 'home' );
			$url   = MHC_Pages::panel_url( $panel, $slug );
			$active = ( $slug === $current );
			echo '<li class="' . ( $active ? 'is-active' : '' ) . '">';
			echo '<a href="' . esc_url( $url ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>';
			echo '<span class="mns-bottom-nav__ico" aria-hidden="true">' . mhc_icon( $icon ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span class="mns-bottom-nav__label">' . esc_html( $label ) . '</span>';
			echo '</a></li>';
		}
		echo '</ul></nav>';
	}
}
