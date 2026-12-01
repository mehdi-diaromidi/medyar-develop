<?php
/**
 * Register and load MHC page templates.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MHC_Page_Templates {

	/** @var self|null */
	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_filter( 'theme_page_templates', array( $this, 'register_templates' ) );
		add_filter( 'template_include', array( $this, 'load_template' ) );
	}

	/**
	 * @param array<string,string> $templates Theme templates.
	 * @return array<string,string>
	 */
	public function register_templates( array $templates ): array {
		return array_merge( $templates, MHC_Pages::templates() );
	}

	public function load_template( string $template ): string {
		if ( ! is_singular( 'page' ) ) {
			return $template;
		}
		$slug = (string) get_page_template_slug();
		if ( ! MHC_Pages::is_mhc_template( $slug ) ) {
			return $template;
		}
		$file = MHC_PLUGIN_DIR . 'public/templates/' . $slug;
		if ( is_readable( $file ) ) {
			MHC_Assets::enqueue_public();
			return $file;
		}
		return $template;
	}
}
