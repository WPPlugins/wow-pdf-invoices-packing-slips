<?php // phpcs:ignore

namespace WINV\Includes\Utils;

use WC_Order;
use WC_Order_Refund;

defined( 'ABSPATH' ) || exit;

/**
 * Utils class
 */
class Utils {

	/**
	 * Load style path
	 *
	 * @param string $style_name style name.
	 * @return string
	 */
	public static function get_style_path( $style_name ) {
		return WINV_URL . 'assets/css/' . $style_name . ( is_rtl() ? '-rtl' : '' ) . '.css';
	}

	/**
	 * Enqueue style
	 *
	 * @param string $handle handle.
	 * @param string $style_name style name.
	 * @param array  $deps dependencies.
	 * @return void
	 */
	public static function enqueue_style( $handle, $style_name, $deps = array() ) {
		wp_enqueue_style(
			$handle,
			self::get_style_path( $style_name ),
			$deps,
			WINV_VER
		);
	}

	/**
	 * Enqueue style
	 *
	 * @param string $handle handle.
	 * @param string $script_name script name.
	 * @param array  $args args.
	 * @return void
	 */
	public static function enqueue_script( $handle, $script_name, $args = true ) {
		if ( 'winv-editor-script' === $handle ) {
			$core = self::get_script_asset( 'assets/js/winv-ui.js' );
			wp_register_script( 'winv-ui', WINV_URL . 'assets/js/winv-ui.js', $core['dependencies'], $core['version'], true );
			wp_set_script_translations( 'winv-ui', 'wow-pdf-invoices-packing-slips', WINV_PATH . 'languages/' );
			self::enqueue_style( 'winv-ui-css', 'style-winv-ui', array( 'wp-components' ) );
		}
		$relative_script_path = 'assets/js/' . $script_name . '.js';
		$script_path          = WINV_URL . $relative_script_path;
		$assets               = self::get_script_asset( $relative_script_path );
		$dependencies         = apply_filters( 'winv_script_dependencies', $assets['dependencies'], $handle, $script_name );
		if ( 'winv-editor-script' === $handle ) {
			$dependencies[] = 'winv-ui';
			$dependencies   = array_values( array_unique( $dependencies ) );
		}
		wp_enqueue_script( $handle, $script_path, $dependencies, $assets['version'], $args );
	}

	/**
	 * Read a wp-scripts generated asset file for a built script.
	 *
	 * WP Scripts (DependencyExtractionWebpackPlugin) generates a sibling
	 * `{entry}.asset.php` file containing `dependencies` and `version`.
	 *
	 * @since 1.5.8
	 *
	 * @param string $relative_js_path Relative JS path inside the plugin, e.g. 'assets/js/frontend-script.js'.
	 * @param array  $fallback_deps    Dependencies to use if the asset file does not exist.
	 *
	 * @return array { dependencies: string[], version: string }
	 */
	public static function get_script_asset( $relative_js_path, $fallback_deps = array() ) {
		$relative_js_path = ltrim( (string) $relative_js_path, '/\\' );
		$asset_path       = preg_replace( '/\\.js$/', '.asset.php', $relative_js_path );
		$asset_file       = trailingslashit( WINV_PATH ) . str_replace( array( '\\', '//' ), '/', $asset_path );

		$asset = null;
		if ( $asset_file && file_exists( $asset_file ) ) {
			$asset = include $asset_file;
		}

		if ( is_array( $asset ) && isset( $asset['dependencies'], $asset['version'] ) ) {
			return array(
				'dependencies' => is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
				'version'      => (string) $asset['version'],
			);
		}

		return array(
			'dependencies' => is_array( $fallback_deps ) ? $fallback_deps : array(),
			'version'      => defined( 'WINV_VER' ) ? WINV_VER : false,
		);
	}

		/**
		 * Build a signed download URL.
		 *
		 * @param int    $order_id Order id.
		 * @param string $doc Doc type.
		 * @param string $type Type of action, either 'download' or 'regenerate'.
		 * @param bool   $inline Whether the document should be streamed inline.
		 * @return string|null
		 */
	public static function build_doc_download_url( $order_id, $doc, $type = 'download', $inline = false ) {
		$order_id = absint( $order_id );
		$doc      = sanitize_key( $doc );
		if ( ! $order_id || '' === $doc ) {
			return null;
		}
		$action = 'regenerate' === $type ? 'winv_regenerate_document' : 'winv_download_document';

		$args = array(
			'action'   => $action,
			'order_id' => $order_id,
			'doc'      => $doc,
			'_wpnonce' => wp_create_nonce( $action . ':' . $order_id . ':' . $doc ),
		);

		if ( $inline ) {
			$args['inline'] = 1;
		}

		return add_query_arg( $args, admin_url( 'regenerate' === $type ? 'admin-ajax.php' : 'admin-post.php' ) );
	}

	/**
	 * Normalize a list of order IDs.
	 *
	 * @param array $order_ids Order IDs.
	 * @return array
	 */
	public static function normalize_order_ids( $order_ids ) {
		if ( ! is_array( $order_ids ) ) {
			$order_ids = array();
		}

		$normalized = array();
		foreach ( $order_ids as $order_id ) {
			$order_id = absint( $order_id );
			if ( $order_id > 0 ) {
				$normalized[] = $order_id;
			}
		}

		return array_values( array_unique( $normalized ) );
	}

	/**
	 * Get localized store defaults for the builder.
	 *
	 * @return array
	 */
	public static function get_localized_store_defaults() {
		list( $store_country, $store_state ) = self::get_store_country_state_codes();

		return array(
			'storeName'        => trim( (string) get_bloginfo( 'name' ) ),
			'storeTaxLabel'    => '',
			'storeTaxId'       => '',
			'storeAddress1'    => trim( (string) get_option( 'woocommerce_store_address', '' ) ),
			'storeAddress2'    => trim( (string) get_option( 'woocommerce_store_address_2', '' ) ),
			'storeCountry'     => self::get_store_country_label( $store_country ),
			'storeState'       => self::get_store_state_label( $store_country, $store_state ),
			'storeCity'        => trim( (string) get_option( 'woocommerce_store_city', '' ) ),
			'storeZip'         => trim( (string) get_option( 'woocommerce_store_postcode', '' ) ),
			'storePhoneNumber' => trim( (string) get_option( 'woocommerce_store_phone', '' ) ),
			'storeEmail'       => trim( (string) get_option( 'admin_email', '' ) ),
			'storeLogo'        => self::get_store_logo_url(),
			'footer'           => '',
			'additionalInfo'   => '',
		);
	}

	/**
	 * Resolve store country and state codes from WooCommerce base location.
	 *
	 * @return array{0:string,1:string}
	 */
	private static function get_store_country_state_codes() {
		$base  = (string) get_option( 'woocommerce_default_country', '' );
		$parts = explode( ':', $base );

		return array(
			strtoupper( trim( (string) ( $parts[0] ?? '' ) ) ),
			trim( (string) ( $parts[1] ?? '' ) ),
		);
	}

	/**
	 * Resolve a store country code to its WooCommerce display label.
	 *
	 * @param string $country_code Country code.
	 * @return string
	 */
	private static function get_store_country_label( $country_code ) {
		$country_code = strtoupper( trim( (string) $country_code ) );

		if ( '' === $country_code ) {
			return '';
		}

		if ( function_exists( 'WC' ) && WC() && isset( WC()->countries->countries[ $country_code ] ) ) {
			$country = trim( (string) WC()->countries->countries[ $country_code ] );

			if ( '' !== $country ) {
				return $country;
			}
		}

		if ( class_exists( 'WC_Countries' ) ) {
			$countries = new \WC_Countries();

			if ( isset( $countries->countries[ $country_code ] ) ) {
				$country = trim( (string) $countries->countries[ $country_code ] );

				if ( '' !== $country ) {
					return $country;
				}
			}
		}

		return $country_code;
	}

	/**
	 * Resolve a store state code to its WooCommerce display label.
	 *
	 * @param string $country_code Country code.
	 * @param string $state_code State code.
	 * @return string
	 */
	private static function get_store_state_label( $country_code, $state_code ) {
		$country_code = strtoupper( trim( (string) $country_code ) );
		$state_code   = trim( (string) $state_code );

		if ( '' === $state_code ) {
			return '';
		}

		if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) && method_exists( WC()->countries, 'get_states' ) ) {
			$states = WC()->countries->get_states( $country_code );

			if ( isset( $states[ $state_code ] ) && '' !== trim( (string) $states[ $state_code ] ) ) {
				return (string) $states[ $state_code ];
			}
		}

		if ( class_exists( 'WC_Countries' ) ) {
			$states = ( new \WC_Countries() )->get_states( $country_code );

			if ( isset( $states[ $state_code ] ) && '' !== trim( (string) $states[ $state_code ] ) ) {
				return (string) $states[ $state_code ];
			}
		}

		return $state_code;
	}

	/**
	 * Resolve the store logo URL used as the initial builder default.
	 *
	 * @return string
	 */
	public static function get_store_logo_url() {
		$custom_logo_id = (int) get_theme_mod( 'custom_logo', 0 );

		if ( $custom_logo_id <= 0 ) {
			$site_icon_id = (int) get_option( 'site_icon', 0 );
			if ( $site_icon_id > 0 ) {
				$site_icon_url = wp_get_attachment_image_url( $site_icon_id, 'full' );
				return $site_icon_url ? (string) $site_icon_url : '';
			}
			return '';
		}

		$custom_logo_url = wp_get_attachment_image_url( $custom_logo_id, 'full' );

		return $custom_logo_url ? (string) $custom_logo_url : '';
	}
}
