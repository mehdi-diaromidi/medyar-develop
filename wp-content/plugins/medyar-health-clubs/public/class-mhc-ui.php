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
	 * Avatar of a site user: their own photo, else the user-panel default by gender (man / woman).
	 */
	public static function user_avatar_url( int $user_id ): string {
		// Shared rule with the nursing patient panel: profile photo, else doctor / nurse / colleague / user default.
		if ( class_exists( 'MNS_User_Avatar' ) ) {
			return MNS_User_Avatar::url( $user_id );
		}
		if ( class_exists( 'Arp_Avatars' ) ) {
			if ( ! Arp_Avatars::has_custom( $user_id ) ) {
				return Arp_Avatars::default_url( $user_id );
			}
		}
		$url = (string) get_avatar_url( $user_id, array( 'size' => 128 ) );
		return '' !== $url ? $url : MHC_Doctor_Photo::default_url( MHC_Doctor_Photo::gender( $user_id ) );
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
		$count = count( $nav );
		echo '<nav class="mns-bottom-nav" aria-label="' . esc_attr__( 'منوی پایین', 'medyar-health-clubs' ) . '">';
		echo '<ul class="mns-bottom-nav__list" style="--mns-bottom-cols: ' . esc_attr( (string) max( 1, $count ) ) . '">';
		foreach ( $nav as $item ) {
			$slug   = (string) ( $item['slug'] ?? '' );
			$label  = (string) ( $item['label'] ?? '' );
			$icon   = (string) ( $item['icon'] ?? 'home' );
			$url    = MHC_Pages::panel_url( $panel, $slug );
			$active = ( $slug === $current );
			$ico    = mhc_icon( $icon );
			if ( '' === $ico && function_exists( 'mns_icon' ) ) {
				$ico = mns_icon( $icon );
			}
			$class = 'mns-bottom-nav__item' . ( $active ? ' is-active' : '' );
			echo '<li class="' . esc_attr( $class ) . '">';
			echo '<a class="mns-bottom-nav__link" href="' . esc_url( $url ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>';
			echo '<span class="mns-bottom-nav__icon" aria-hidden="true">' . $ico . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span class="mns-bottom-nav__label">' . esc_html( $label ) . '</span>';
			echo '</a></li>';
		}
		echo '</ul></nav>';
	}
}
