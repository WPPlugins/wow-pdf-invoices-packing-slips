<?php // phpcs:ignore

namespace WINV\Includes;

defined( 'ABSPATH' ) || exit;

/**
 * Core class for managing plugin actions and integrations.
 */
class Xpo {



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
