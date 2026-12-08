<?php
/**
 * Elementor widget class. Loaded only after Elementor is ready.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MNS_Home_Services_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'mns_home_services';
	}

	public function get_title() {
		return 'خدمات مدیار';
	}

	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'medyar', 'services', 'خدمات', 'مدیار' );
	}

	public function get_style_depends() {
		return array( MNS_Elementor_Services::STYLE );
	}

	protected function register_controls() {
		// No settings for now.
	}

	protected function render() {
		MNS_Elementor_Services::render();
	}
}
