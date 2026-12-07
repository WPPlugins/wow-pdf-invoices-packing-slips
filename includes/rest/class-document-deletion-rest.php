<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Plugin autoloader naming convention.
/**
 * Document deletion routes.
 *
 * @package WINV\Includes\Rest
 */

namespace WINV\Includes\Rest;

use WINV\Includes\Documents\DocumentDeletion;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Inspect, delete, and restore a single order document.
 */
final class DocumentDeletionRest extends BaseRest {

	/**
	 * Get the document routes namespace.
	 *
	 * @return string
	 */
	protected function get_namespace(): string {
		return 'winv/v1';
	}

	/**
	 * Get the document routes prefix.
	 *
	 * @return string
	 */
	public function get_route_path() {
		return 'documents';
	}

	/**
	 * Declare the document endpoints.
	 *
	 * @return array
	 */
	public function get_routes() {
		$path = '(?P<order_id>[1-9][0-9]*)/(?P<type>[a-z0-9_-]+)';
		return array(
			array(
				'path'     => $path,
				'methods'  => 'GET',
				'callback' => array( $this, 'inspect' ),
			),
			array(
				'path'     => $path,
				'methods'  => 'DELETE',
				'callback' => array( $this, 'delete' ),
				'args'     => array(
					'expect_no_gap' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			),
			array(
				'path'     => $path . '/restore',
				'methods'  => 'POST',
				'callback' => array( $this, 'restore' ),
			),
		);
	}

	/**
	 * Require the order editing capability, the REST nonce, and access to this order.
	 *
	 * @param WP_REST_Request|null $request REST request.
	 * @return bool|WP_Error
	 */
	public function check_permission( $request = null ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			return false;
		}
		if ( ! $request || ! wp_verify_nonce( $request->get_header( 'x-wp-nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'rest_cookie_invalid_nonce', __( 'Invalid REST nonce.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 403 ) );
		}
		$order = $this->resolve_order( $request );
		return is_wp_error( $order ) ? $order : DocumentDeletion::can_edit( $order );
	}

	/**
	 * Inspect the target document.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return mixed
	 */
	public function inspect( WP_REST_Request $request ) {
		$order = $this->resolve_order( $request );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		try {
			return rest_ensure_response( DocumentDeletion::inspect( $order, $this->type( $request ) ) );
		} catch ( \RuntimeException $error ) {
			return new WP_Error( 'document_inspection_failed', __( 'Could not inspect the document.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 500 ) );
		}
	}

	/**
	 * Delete the target document.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return mixed
	 */
	public function delete( WP_REST_Request $request ) {
		$order = $this->resolve_order( $request );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		return rest_ensure_response(
			DocumentDeletion::delete(
				$order,
				$this->type( $request ),
				rest_sanitize_boolean( $request->get_param( 'expect_no_gap' ) )
			)
		);
	}

	/**
	 * Restore the target document's ability to issue its next copy.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return mixed
	 */
	public function restore( WP_REST_Request $request ) {
		$order = $this->resolve_order( $request );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( ! DocumentDeletion::restore( $order, $this->type( $request ) ) ) {
			return new WP_Error( 'document_restore_failed', __( 'Could not restore this document. Please try again.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 503 ) );
		}
		return rest_ensure_response( array( 'restored' => true ) );
	}

	/**
	 * Read a document type from the path.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return string
	 */
	private function type( WP_REST_Request $request ): string {
		return sanitize_key( $request->get_url_params()['type'] ?? '' );
	}

	/**
	 * Resolve a deletable document's order or refund.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return \WC_Order|\WC_Order_Refund|WP_Error
	 */
	private function resolve_order( WP_REST_Request $request ) {
		$type  = $this->type( $request );
		$id    = absint( $request->get_url_params()['order_id'] ?? 0 );
		$order = in_array( $type, DocumentDeletion::types(), true ) ? wc_get_order( $id ) : false;

		if ( ! $order instanceof \WC_Order && ! $order instanceof \WC_Order_Refund ) {
			return new WP_Error( 'document_not_found', __( 'The order document is unavailable.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 404 ) );
		}
		return $order;
	}
}
