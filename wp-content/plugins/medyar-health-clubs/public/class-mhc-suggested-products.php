<?php
/**
 * «محصولات پیشنهادی» slider on the club sign-up page.
 *
 * Reuses the dr-plus theme's own product slider (same markup and script as the
 * home page «محصولات جدید» box), filled with blood-pressure monitors.
 *
 * @package Medyar_Health_Clubs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MHC_Suggested_Products {

	/** Product category names searched for the suggestions (first match wins). */
	private const CATEGORY_NAMES = array( 'فشارسنج', 'فشار سنج' );

	/**
	 * Products to suggest: in-stock items of the blood-pressure monitor category, newest first.
	 *
	 * @return array<int,\WC_Product>
	 */
	private static function products(): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$slug = '';
		foreach ( self::CATEGORY_NAMES as $name ) {
			$term = get_term_by( 'name', $name, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$slug = (string) $term->slug;
				break;
			}
		}
		$slug = (string) apply_filters( 'mhc_suggested_products_category', $slug );
		if ( '' === $slug ) {
			return array();
		}
		$list = wc_get_products(
			array(
				'status'       => 'publish',
				'limit'        => 10,
				'category'     => array( $slug ),
				'stock_status' => 'instock',
				'orderby'      => 'date',
				'order'        => 'DESC',
				'visibility'   => 'catalog',
			)
		);
		return is_array( $list ) ? $list : array();
	}

	/** Theme parts the slider needs; without them nothing is printed. */
	private static function theme_ready(): bool {
		return class_exists( '\DrPlus\Utils', true )
			&& class_exists( '\DrPlus\Utils\Product', true )
			&& class_exists( '\DrPlus\Utils\Elementor', true )
			&& class_exists( '\DrPlus\Components\SectionTitle', true )
			&& class_exists( '\DrPlus\PublicScripts', true );
	}

	public static function render(): void {
		if ( ! self::theme_ready() ) {
			return;
		}
		$products = self::products();
		if ( ! $products ) {
			return;
		}

		\DrPlus\PublicScripts::slider();

		$props = array(
			'default_wc_products_style' => 'style-1',
			'desktop_slider'            => true,
			'desktop_slides_type'       => 'count',
			'desktop_slides'            => 5, // same as the home page «محصولات جدید» box
			'desktop_slides_space'      => 16,
			'tablet_slider'             => true,
			'tablet_slides_type'        => 'auto',
			'tablet_slides_space'       => 16,
			'mobile_slider'             => true,
			'mobile_slides_type'        => 'auto',
			'mobile_slides_space'       => 16,
		);
		$props   = \DrPlus\Utils::check_default( $props, \DrPlus\Utils\Product::get_default_props() );
		$display = \DrPlus\Utils\Elementor::get_display_attributes( $props );
		$attrs   = array(
			'class'         => array_merge(
				array( 'drplus-slider-wrap', 'drplus-products-slider', 'columns-4', 'products-style-1' ),
				(array) $display['wrap_classes']
			),
			'data-settings' => $display['args'],
			'style'         => $display['style'],
		);

		echo '<section class="bp-suggest" aria-label="' . esc_attr__( 'فشارسنج‌های مدیار', 'medyar-health-clubs' ) . '">';
		echo '<div ' . \DrPlus\Utils::get_html_attributes( $attrs ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div class="drplus-slider-head">';
		\DrPlus\Components\SectionTitle::view(
			array(
				'icon'     => 'drplus-icon-grid-fill',
				'title'    => esc_html__( 'فشارسنج‌های مدیار', 'medyar-health-clubs' ),
				'tag'      => 'h2',
				'nav_btns' => true,
			)
		);
		echo '</div>';

		$props['remove_swiper_div'] = true;
		wc_set_loop_prop( 'drplus_loop_props', $props );
		woocommerce_product_loop_start();
		foreach ( $products as $product ) {
			$GLOBALS['post'] = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $GLOBALS['post'] );
			wc_get_template_part( 'content', 'product' );
		}
		woocommerce_product_loop_end();
		wp_reset_postdata();
		wc_reset_loop();

		echo '</div></section>';
	}
}
