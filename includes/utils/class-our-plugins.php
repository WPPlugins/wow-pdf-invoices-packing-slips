<?php // phpcs:ignore

namespace WINV\Includes\Utils;

use WINV\Includes\Xpo;

defined( 'ABSPATH' ) || exit;

/**
 * WPXPO Plugins Page
 */
class OurPlugins {


	/**
	 * Constructor. Hooks into various WordPress actions.
	 */
	public function __construct() {
		// Our Plugin Activation Hooks.
		add_action( 'wp_ajax_winv_install_plugin', array( $this, 'winv_install_plugin_callback' ) );
	}

	/**
	 * Handles plugin installation and activation via AJAX.
	 *
	 * @return void
	 */
	public function winv_install_plugin_callback() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_send_json_error( array( 'message' => 'You do not have permission to install plugins' ) );
		}

		$nonce = isset( $_POST['wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'winv-nonce' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce' ) );
		}

		$res = false;

		$plugin = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : '';

		if ( $plugin ) {
			$res = Xpo::install_and_active_plugin( $plugin );
		}

		$res ? wp_send_json_success( array( 'message' => 'Plugin installed successfully' ) ) : wp_send_json_error( array( 'message' => 'Failed to install plugin' ) );
	}
}
