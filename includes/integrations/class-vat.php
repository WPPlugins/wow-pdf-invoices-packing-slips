<?php // phpcs:ignore

namespace WINV\Includes\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Vat
 */
class Vat {

	/**
	 * VAT plugin
	 *
	 * @return array
	 */
	public static function get_supported_vat_plugins() {
		$is_plugin_active = static function ( $plugin_file ) {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			return is_plugin_active( $plugin_file )
			|| ( is_multisite() && is_plugin_active_for_network( $plugin_file ) );
		};

		$plugins = array(
			array(
				'label'          => 'Germanized for WooCommerce',
				'value'          => 'woocommerce-germanized',
				'order_meta_key' => '_billing_vat_id',
				'is_active'      => static function () use ( $is_plugin_active ) {
					return defined( 'WC_GERMANIZED_PLUGIN_FILE' )
						|| defined( 'WC_GERMANIZED_VERSION' )
						|| class_exists( 'WooCommerce_Germanized' )
						|| function_exists( 'WC_germanized' )
						|| $is_plugin_active( 'woocommerce-germanized/woocommerce-germanized.php' )
						|| $is_plugin_active( 'woocommerce-germanized-pro/woocommerce-germanized-pro.php' );
				},
			),
			array(
				'label'          => 'EU/UK VAT Validation Manager for WooCommerce',
				'value'          => 'eu-vat-for-woocommerce',
				'order_meta_key' => '_billing_eu_vat_number',
				'is_active'      => static function () use ( $is_plugin_active ) {
					return defined( 'ALG_WC_EU_VAT_FILE' )
						|| class_exists( 'Alg_WC_EU_VAT' )
						|| $is_plugin_active( 'eu-vat-for-woocommerce/eu-vat-for-woocommerce.php' )
						|| $is_plugin_active( 'eu-vat-for-woocommerce-pro/eu-vat-for-woocommerce-pro.php' );
				},
			),
			array(
				'label'          => 'EU VAT Assistant for WooCommerce',
				'value'          => 'woocommerce-eu-vat-assistant',
				'order_meta_key' => array( '_billing_eu_vat_number', '_vat_number' ),
				'is_active'      => static function () use ( $is_plugin_active ) {
					return class_exists( 'Aelia_WC_EU_VAT_Assistant_RequirementsChecks' )
						|| class_exists( 'WC_Aelia_EU_VAT_Assistant' )
						|| class_exists( 'Aelia\\WC\\EU_VAT_Assistant\\EU_VAT_Validation' )
						|| isset( $GLOBALS['wc-aelia-eu-vat-assistant'] )
						|| $is_plugin_active( 'woocommerce-eu-vat-assistant/woocommerce-eu-vat-assistant.php' );
				},
			),
			array(
				'label'          => 'European VAT Compliance Assistant for WooCommerce',
				'value'          => 'woocommerce-eu-vat-compliance',
				'order_meta_key' => 'VAT Number',
				'is_active'      => static function () use ( $is_plugin_active ) {
					return class_exists( 'WC_EU_VAT_Compliance' )
						|| $is_plugin_active( 'woocommerce-eu-vat-compliance/eu-vat-compliance.php' )
						|| $is_plugin_active( 'woocommerce-eu-vat-compliance/bootstrap.php' );
				},
			),
			array(
				'label'          => 'EU VAT Guard for WooCommerce',
				'value'          => 'eu-vat-guard-for-woocommerce',
				'order_meta_key' => '_eu_vat_guard_order_vat_number',
				'is_active'      => static function () use ( $is_plugin_active ) {
					return defined( 'EU_VAT_GUARD_PLUGIN_FILE' )
						|| class_exists( 'Stormlabs\\EUVATGuard\\VAT_Guard' )
						|| class_exists( 'EU_VAT_Guard' )
						|| $is_plugin_active( 'eu-vat-guard-for-woocommerce/eu-vat-guard-for-woocommerce.php' );
				},
			),
			array(
				'label'          => 'EU VAT Number for WooCommerce',
				'value'          => 'woocommerce-eu-vat-number',
				'order_meta_key' => array( '_billing_vat_number', '_vat_number' ),
				'is_active'      => static function () use ( $is_plugin_active ) {
					return defined( 'WC_EU_VAT_FILE' )
						|| defined( 'WC_EU_VAT_VERSION' )
						|| class_exists( 'WC_EU_VAT_Number' )
						|| class_exists( 'WC_EU_VAT_Number_Init' )
						|| function_exists( 'wc_eu_vat_get_vat_from_order' )
						|| $is_plugin_active( 'woocommerce-eu-vat-number/woocommerce-eu-vat-number.php' );
				},
			),
			array(
				'label'          => 'YITH WooCommerce EU VAT, OSS & IOSS',
				'value'          => 'yith-woocommerce-eu-vat',
				'order_meta_key' => '_billing_yweu_vat',
				'is_active'      => static function () use ( $is_plugin_active ) {
					return defined( 'YITH_YWEV_FILE' )
						|| defined( 'YITH_YWEV_FREE_INIT' )
						|| defined( 'YITH_YWEV_PREMIUM' )
						|| defined( 'YITH_YWEV_PREMIUM_INIT' )
						|| class_exists( 'YITH_WooCommerce_EU_VAT' )
						|| class_exists( 'YITH_WooCommerce_EU_VAT_Premium' )
						|| $is_plugin_active( 'yith-woocommerce-eu-vat/init.php' )
						|| $is_plugin_active( 'yith-woocommerce-eu-vat-premium/init.php' );
				},
			),
		);

		foreach ( $plugins as &$plugin ) {
			$plugin['is_active'] = $plugin['is_active']();
		}

		unset( $plugin );

		return $plugins;
	}

	/**
	 * Get VAT Id
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Order object.
	 * @param string                     $vat_source Source.
	 * @param string                     $key Custom meta key.
	 * @return string
	 */
	public static function get_vat_id( $order, $vat_source, $key ) {
		if ( ! method_exists( $order, 'get_meta' ) || empty( $vat_source ) ) {
			return '';
		}

		if ( 'wow-pdf-invoices-packing-slips' === $vat_source ) {
			return self::sanitize_vat_id( $order->get_meta( '_winv_checkout_field', true ) );
		}

		if ( 'other' === $vat_source && ! empty( $key ) ) {
			return self::sanitize_vat_id( $order->get_meta( $key, true ) );
		}

		$plugins = self::get_supported_vat_plugins();

		$meta_key = '';

		foreach ( $plugins as $plugin ) {
			if ( $plugin['value'] === $vat_source ) {
				$meta_key = $plugin['order_meta_key'];
				break;
			}
		}

		if ( ! empty( $meta_key ) ) {
			if ( is_array( $meta_key ) ) {
				foreach ( $meta_key as $mkey ) {
					$vat_id = self::sanitize_vat_id( $order->get_meta( $mkey, true ) );
					if ( ! empty( $vat_id ) ) {
						return $vat_id;
					}
				}
			} elseif ( is_string( $meta_key ) ) {
				return self::sanitize_vat_id( $order->get_meta( $meta_key, true ) );
			}
		}

		return '';
	}

	/**
	 * Sanitize VAT Id.
	 *
	 * @param string $vat_id VAT Id.
	 * @return string
	 */
	private static function sanitize_vat_id( $vat_id ) {
		if ( ! is_scalar( $vat_id ) ) {
			return '';
		}

		return trim( wp_strip_all_tags( (string) $vat_id ) );
	}
}
