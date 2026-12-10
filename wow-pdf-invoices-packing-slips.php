<?php
/**
 * Plugin Name: WowInvoice - PDF Invoices & Packing Slips
 * Plugin URI:  https://www.wpxpo.com/product/wowinvoice/
 * Description: Create PDF invoices, packing slips and delivery notes with customizable templates and attach invoices to order emails.
 * Version:     1.2.10
 * Author:      WPXPO
 * Author URI:  https://www.wpxpo.com/about
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: wow-pdf-invoices-packing-slips
 * Domain Path: /languages
 * License:     GPLv3
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 *
 * @package wow-pdf-invoices-packing-slips
 */

use WINV\Includes\Init;

defined( 'ABSPATH' ) || exit;

// Define Vars.
define( 'WINV_VER', '1.2.10' );
define( 'WINV_URL', plugin_dir_url( __FILE__ ) );
define( 'WINV_BASE', plugin_basename( __FILE__ ) );
define( 'WINV_PATH', plugin_dir_path( __FILE__ ) );
define( 'WINV_REWRITE_VER', '1' );
define( 'WINV_WOO_MARKETPLACE', true );

if ( ! function_exists( 'winv_autoloader' ) ) {
	/**
	 * Autoloader function
	 *
	 * @param string $class_name class name.
	 * @return void
	 */
	function winv_autoloader( $class_name ) {
		$namespace = 'WINV\\';
		$base_dir  = WINV_PATH;

		$len = strlen( $namespace );
		if ( strncmp( $namespace, $class_name, $len ) !== 0 ) {
			return;
		}

		$relative_class = substr( $class_name, $len );

		$segments  = explode( '\\', $relative_class );
		$file_name = array_pop( $segments );
		$subfolder = strtolower( implode( '/', $segments ) );

		$prefix = ( strpos( $subfolder, 'traits' ) !== false ) ? 'trait-' : 'class-';

		$file_name = strtolower(
			preg_replace( '/([a-z])([A-Z])/', '$1-$2', $file_name )
		);

		$file = rtrim( $base_dir . $subfolder, '/' ) . '/' . $prefix . $file_name . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
			return;
		}
	}

}

spl_autoload_register( 'winv_autoloader' );

register_activation_hook( __FILE__, array( \WINV\Includes\Mcp\OAuthStore::class, 'reactivate' ) );
register_deactivation_hook( __FILE__, array( \WINV\Includes\Mcp\OAuthStore::class, 'deactivate' ) );

require_once WINV_PATH . 'vendor_prefixed/vendor/autoload.php';

// HPOS compatibility declaration.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
		}
	}
);

if ( ! function_exists( 'winv_init' ) ) {
	/**
	 * Init plugin
	 *
	 * @return void
	 */
	function winv_init() {
		new Init();
	}
}

winv_init();
