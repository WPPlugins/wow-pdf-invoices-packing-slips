<?php // phpcs:ignore

namespace WINV\Includes;

defined( 'ABSPATH' ) || exit;

/**
 * Core class for managing plugin actions and integrations.
 */
class Xpo {

	/**
	 * Read an option through the WordPress Options API.
	 *
	 * The legacy method name remains for callers; WordPress manages caching.
	 *
	 * @param string $option Option name.
	 * @param mixed  $default_value Value returned for a missing option.
	 * @return mixed
	 */
	public static function get_option_without_cache( $option, $default_value = false ) {
		if ( ! is_scalar( $option ) || '' === trim( (string) $option ) ) {
			return false;
		}

		$option  = trim( (string) $option );
		$missing = new \stdClass();
		$value   = get_option( $option, $missing );

		return $missing === $value
			? apply_filters( "winv_default_option_{$option}", $default_value, $option )
			: apply_filters( "winv_option_{$option}", $value, $option );
	}

	/**
	 * Add an option through the WordPress Options API.
	 *
	 * @param string      $option Option name.
	 * @param mixed       $value Option value.
	 * @param bool|string $autoload Whether to autoload the option.
	 * @return bool
	 */
	public static function add_option_without_cache( $option, $value = '', $autoload = 'yes' ) {
		if ( ! is_scalar( $option ) || '' === trim( (string) $option ) ) {
			return false;
		}

		return add_option( trim( (string) $option ), $value, '', 'no' !== $autoload && false !== $autoload );
	}

	/**
	 * Read a transient using WordPress expiry and object-cache handling.
	 *
	 * @param string $transient Transient name.
	 * @return mixed
	 */
	public static function get_transient_without_cache( $transient ) {
		return apply_filters( "winv_transient_{$transient}", get_transient( $transient ), $transient );
	}

	/**
	 * Store a transient through the WordPress Transients API.
	 *
	 * @param string $transient Transient name.
	 * @param mixed  $value Transient value.
	 * @param int    $expiration Lifetime in seconds.
	 * @return bool
	 */
	public static function set_transient_without_cache( $transient, $value, $expiration = 0 ) {
		return set_transient( $transient, $value, max( 0, (int) $expiration ) );
	}

	/**
	 * Add UTM params to link.
	 *
	 * @param array $params params.
	 * @return string
	 */
	public static function generate_utm_link( $params = array() ) {
		$default_config = array(
			'new_year'           => array(
				'source'   => 'db-wowinvoice-notice',
				'medium'   => 'new-year-sale',
				'campaign' => 'wowaddons-dashboard',
			),
			'preco_insider_deal' => array(
				'source'   => 'db-wowinvoice-notice',
				'medium'   => 'insider-deal',
				'campaign' => 'wowinvoice-dashboard',
			),
			'preco_early_bird'   => array(
				'source'   => 'db-wowinvoice-notice',
				'medium'   => 'early-bird',
				'campaign' => 'wowinvoice-dashboard',
			),
			'plugin_meta_48deal' => array(
				'source'   => 'db-wowinvoice-plugin-meta',
				'medium'   => 'base-price',
				'campaign' => 'wowinvoice-dashboard',
			),
			'flash-sale'         => array(
				'source'   => 'db-wowinvoice-notice',
				'medium'   => 'flash-sale',
				'campaign' => 'wowinvoice-dashboard',
			),
			'halloween_meta'     => array(
				'source'   => 'db-wowinvoice-plugin-meta',
				'medium'   => 'halloween-sale',
				'campaign' => 'wowinvoice-dashboard',
			),
			'bfcm-plugin-meta'   => array(
				'source'   => 'db-wowinvoice',
				'medium'   => 'bfcm-plugin-meta',
				'campaign' => 'wowinvoice-dashboard',
			),
		);

		$base_url      = $params['url'] ?? 'https://www.wpxpo.com/product/wowinvoice/';
		$utm_key       = $params['utmKey'] ?? null;
		$affiliate     = $params['affiliate'] ?? apply_filters( 'winv_affiliate_id', '' );
		$hash          = $params['hash'] ?? '#pricing';
		$custom_config = $params['config'] ?? null;

		$parsed_url = wp_parse_url( $base_url );
		$scheme     = $parsed_url['scheme'] ?? 'https';
		$host       = $parsed_url['host'] ?? '';
		$path       = $parsed_url['path'] ?? '';
		$query      = array();

		if ( isset( $parsed_url['query'] ) ) {
			parse_str( $parsed_url['query'], $query );
		}

		$utm_config = $custom_config ?? ( $utm_key && isset( $default_config[ $utm_key ] ) ? $default_config[ $utm_key ] : array() );

		if ( ! empty( $utm_config ) ) {
			$query = array_merge(
				$query,
				array(
					'utm_source'   => $utm_config['source'],
					'utm_medium'   => $utm_config['medium'],
					'utm_campaign' => $utm_config['campaign'],
				)
			);
		}

		if ( $affiliate ) {
			$query['ref'] = $affiliate;
		}

		$final_url = $scheme . '://' . $host . $path;

		if ( ! empty( $query ) ) {
			$final_url .= '?' . http_build_query( $query );
		}

		if ( $hash ) {
			$final_url .= ( strpos( $hash, '#' ) === false ? '#' : '' ) . $hash;
		}

		return $final_url;
	}
}
