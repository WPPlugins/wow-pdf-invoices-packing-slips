<?php //phpcs:ignore
/**
 * Options Action.
 *
 * @package WINV\Options
 */

namespace WINV\Includes\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Options class.
 */
class Options {

	/**
	 * Setup class.
	 */
	public function __construct() {
		// Add WooCommerce submenu: Table Rate Shipping.
		add_action( 'admin_menu', array( $this, 'register_wc_submenu' ), 60 );
		// Reorder Woo submenu to appear right after Settings.
		add_action( 'admin_menu', array( $this, 'reorder_wc_submenu' ), 100 );
		// Strip unrelated admin notices on the WowInvoice dashboard. Runs just before
		// admin_notices renders, so every registered notice callback is already present.
		// add_action( 'in_admin_header', array( __CLASS__, 'remove_all_notices' ) );
	}

	/**
	 * Add WooCommerce -> Table Rate Shipping submenu linking to the dashboard.
	 *
	 * @return void
	 */
	public function register_wc_submenu() {
		// Keep permission aligned with WooCommerce screens; ignore PHPCS for custom cap.
		$capability = apply_filters( 'winv_wc_submenu_capability', 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown

		add_submenu_page(
			'woocommerce',
			__( 'WowInvoice', 'wow-pdf-invoices-packing-slips' ),
			__( 'WowInvoice', 'wow-pdf-invoices-packing-slips' ),
			$capability, // phpcs:ignore WordPress.WP.Capabilities.Unknown
			'winv-dashboard',
			array( __CLASS__, 'tab_page_content' )
		);
	}

	/**
	 * Reorder WooCommerce submenu so our item appears just after Settings.
	 *
	 * @return void
	 */
	public function reorder_wc_submenu() {
		global $submenu;
		if ( empty( $submenu['woocommerce'] ) || ! is_array( $submenu['woocommerce'] ) ) {
			return;
		}

		$wc_menu        = $submenu['woocommerce'];
		$settings_index = null;
		$our_index      = null;

		foreach ( $wc_menu as $index => $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			if ( 'wc-settings' === $slug || 'woocommerce_settings' === $slug ) {
				$settings_index = $index;
			}
			if ( 'winv-dashboard' === $slug ) {
				$our_index = $index;
			}
		}

		if ( null === $our_index ) {
			return;
		}

		if ( null !== $settings_index ) {
			$our_item = $wc_menu[ $our_index ];
			unset( $wc_menu[ $our_index ] );

			$before = array_slice( $wc_menu, 0, $settings_index + 1, true );
			$after  = array_slice( $wc_menu, $settings_index + 1, null, true );

			$wc_menu                = $before + array( 'winv-temp-key' => $our_item ) + $after;
			$submenu['woocommerce'] = array_values( $wc_menu ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}

	/**
	 * Initial Plugin Setting
	 *
	 * @return void
	 */
	public static function tab_page_content() {
		echo wp_kses( '<div id="winv-dashboard-wrap"></div>', apply_filters( 'winv_get_allowed_html_tags', array() ) );
	}


	/**
	 * Remove All Notification From Menu Page
	 *
	 * @return void
	 */
	public static function remove_all_notices() {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash($_GET['page']) ) : ''; // phpcs:ignore
		if ( 'winv-dashboard' === $page ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
			remove_all_actions( 'in_admin_header' );
		}
	}
}
