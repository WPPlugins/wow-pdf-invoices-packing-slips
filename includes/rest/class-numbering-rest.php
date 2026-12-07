<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The plugin autoloader uses hyphenated class filenames.
/**
 * REST endpoints for the Numbering settings tab.
 *
 * @package WINV\Includes\Rest
 */

namespace WINV\Includes\Rest;

use WINV\Includes\Documents\NumberingSettings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Expose numbering controls to users who can edit orders.
 */
final class NumberingRest extends BaseRest {

	/**
	 * Use the WowInvoice API namespace.
	 *
	 * @return string
	 */
	protected function get_namespace(): string {
		return 'winv/v1';
	}

	/**
	 * Get the route base.
	 *
	 * @return string
	 */
	public function get_route_path() {
		return 'numbering';
	}

	/**
	 * Register the list, preview, and save endpoints.
	 *
	 * @return array
	 */
	public function get_routes() {
		$next     = array(
			'type'     => 'integer',
			'minimum'  => 1,
			'maximum'  => NumberingSettings::MAX_NEXT,
			'required' => true,
		);
		$expected = array_replace( $next, array( 'maximum' => min( PHP_INT_MAX, 9007199254740991 ) ) );
		return array(
			array(
				'path'     => '',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_list' ),
			),
			array(
				'path'     => '(?P<type>[a-z0-9_-]+)',
				'methods'  => 'POST',
				'callback' => array( $this, 'api_save' ),
				'args'     => array(
					'next'          => $next,
					'expected_next' => $expected,
				),
			),
			array(
				'path'     => '(?P<type>[a-z0-9_-]+)/preview',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_preview' ),
				'args'     => array( 'next' => $next ),
			),
		);
	}

	/**
	 * Require the order editing capability and a valid REST nonce.
	 *
	 * @param WP_REST_Request|null $request REST request.
	 * @return bool|WP_Error
	 */
	public function check_permission( $request = null ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers the order-editing capability.
			return false;
		}
		if ( ! $request || ! wp_verify_nonce( $request->get_header( 'x-wp-nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'rest_cookie_invalid_nonce', __( 'Invalid REST nonce.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Return every Numbering settings card.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_list() {
		return $this->read( array( NumberingSettings::class, 'entries' ) );
	}

	/**
	 * Preview a proposed number for a registered type.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_preview( WP_REST_Request $request ) {
		$type = $this->get_type( $request );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		return $this->read(
			static function () use ( $type, $request ) {
				return NumberingSettings::preview( $type, (int) $request->get_param( 'next' ) );
			}
		);
	}

	/**
	 * Update the next number using the caller's expected value.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_save( WP_REST_Request $request ) {
		$type = $this->get_type( $request );
		if ( is_wp_error( $type ) ) {
			return $type;
		}

		$next   = (int) $request->get_param( 'next' );
		$result = NumberingSettings::save( $type, $next, (int) $request->get_param( 'expected_next' ) );
		if ( is_wp_error( $result ) ) {
			if ( 'below_floor' === $result->get_error_code() ) {
				$data             = $result->get_error_data();
				$data['blockers'] = NumberingSettings::with_edit_links( $data['blockers'] );
				$result->add_data( $data );
			}
			return $result;
		}
		return rest_ensure_response( array( 'next' => $next ) );
	}

	/**
	 * Read a numbered type from the path and check the registered allowlist.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return string|WP_Error
	 */
	private function get_type( WP_REST_Request $request ) {
		$type = sanitize_key( $request->get_url_params()['type'] ?? '' );
		if ( ! isset( NumberingSettings::types()[ $type ] ) ) {
			return new WP_Error( 'unknown_numbering_type', __( 'This document type has no numbering settings.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 404 ) );
		}
		return $type;
	}

	/**
	 * Convert storage failures to a REST error without exposing internals.
	 *
	 * @param callable $callback Read operation.
	 * @return WP_REST_Response|WP_Error
	 */
	private function read( callable $callback ) {
		try {
			return rest_ensure_response( $callback() );
		} catch ( \RuntimeException $error ) {
			return new WP_Error( 'numbering_read_failed', __( 'Could not load document numbering.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 500 ) );
		}
	}
}
