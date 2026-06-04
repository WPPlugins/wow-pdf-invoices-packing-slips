<?php // phpcs:ignore

namespace WINV\Includes\Rest;

use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * Document download counts REST API.
 */
class DocumentDownloadCountsRest extends BaseRest {

	/**
	 * Get route path.
	 *
	 * @inheritDoc
	 */
	public function get_route_path() {
		return 'documents';
	}

	/**
	 * Get routes.
	 *
	 * @inheritDoc
	 */
	public function get_routes() {
		return array(
			array(
				'path'     => 'download-counts',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_download_counts' ),
			),
		);
	}

	/**
	 * Fetch total download counts for each document type.
	 *
	 * @return \WP_REST_Response
	 */
	public function api_get_download_counts() {
		$counts = DocumentService::get_total_download_counts();

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array(
					'counts' => $counts,
					'total'  => array_sum( $counts ),
				),
			)
		);
	}

	/**
	 * Check permission for API access.
	 *
	 * @return bool
	 */
	public function check_permission() {
		return Flags::is_user_admin();
	}
}
