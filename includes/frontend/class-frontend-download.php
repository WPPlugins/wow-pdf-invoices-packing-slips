<?php // phpcs:ignore

/**
 * Frontend Download
 *
 * @package WINV\Includes\Frontend
 */

namespace WINV\Includes\Frontend;

use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Utils\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * FrontendDownload
 */
final class FrontendDownload {

	/**
	 * Setup.
	 */
	public function __construct() {
		add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'add_my_account_actions' ), 10, 2 );
	}

	/**
	 * Add document actions in My Account orders list.
	 *
	 * @param array     $actions Existing actions.
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	public function add_my_account_actions( $actions, $order ) {
		if ( ! $this->can_render_actions_for_order( $order ) ) {
			return $actions;
		}

		foreach ( $this->get_enabled_document_actions( $order ) as $doc => $action ) {
			$actions[ 'winv_' . $doc ] = $action;
		}

		return $actions;
	}

	/**
	 * Build frontend document actions that are enabled for a given location.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<string, array<string, string>>
	 */
	private function get_enabled_document_actions( $order ) {
		$actions     = array();
		$doc_actions = DocumentRegistry::get_frontend_download_labels();

		foreach ( $doc_actions as $doc => $default_label ) {
			if ( ! CustomerDocumentAccess::is_customer_download_allowed( $doc, $order ) ) {
				continue;
			}

			if ( DocumentService::should_skip_document( $order, $doc ) ) {
				continue;
			}

			$url = Utils::build_doc_download_url( (int) $order->get_id(), $doc );
			if ( ! $url ) {
				continue;
			}

			$actions[ $doc ] = array(
				'url'  => $url,
				'name' => CustomerDocumentAccess::get_download_button_label( $doc, $default_label ),
			);
		}

		return $actions;
	}

	/**
	 * Validate shared preconditions for frontend action rendering.
	 *
	 * @param mixed $order Order candidate.
	 * @return bool
	 */
	private function can_render_actions_for_order( $order ) {
		if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_id' ) ) {
			return false;
		}

		return is_user_logged_in();
	}
}
