<?php
/**
 * Plugin Name: باشگاه‌های سلامت مدیار
 * Description: باشگاه‌های پایش سلامت مدیار (اولین باشگاه: فشار خون)
 * Version: 0.1.23
 * Author: M.Mehdi Diaromidi
 * Text Domain: medyar-health-clubs
 * Requires at least: 5.8
 * Requires PHP: 8.0
 * Domain Path: /languages
 * Requires Plugins: medyar-nursing-services
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MHC_VERSION', '0.1.23' );
define( 'MHC_PLUGIN_FILE', __FILE__ );
define( 'MHC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MHC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MHC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once MHC_PLUGIN_DIR . 'includes/class-mhc-autoloader.php';
MHC_Autoloader::register();

register_activation_hook( __FILE__, array( 'MHC_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MHC_Activator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! MHC_Plugin::mns_ready() ) {
			add_action( 'admin_notices', array( 'MHC_Plugin', 'mns_missing_notice' ) );
			return;
		}
		MHC_Plugin::instance()->init();
	},
	20
);
