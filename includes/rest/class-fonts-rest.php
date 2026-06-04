<?php //phpcs:ignore
/**
 * Fonts REST API.
 *
 * @package WINV\Includes\Rest
 */

namespace WINV\Includes\Rest;

use WINV\Includes\Filesystem\FontDownloader;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * FontsRest class.
 */
class FontsRest extends BaseRest {

	/**
	 * Get route path.
	 *
	 * @inheritDoc
	 */
	public function get_route_path() {
		return 'fonts';
	}

	/**
	 * Get routes.
	 *
	 * @inheritDoc
	 */
	public function get_routes() {
		return array(
			array(
				'path'     => 'status',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_status' ),
			),
			array(
				'path'     => 'redownload',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_redownload_fonts' ),
			),
		);
	}

	/**
	 * Get current download status.
	 *
	 * @return \WP_REST_Response
	 */
	public function api_get_status() {
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => FontDownloader::get_progress(),
			)
		);
	}

	/**
	 * Redownload fonts by re-queuing the download task.
	 *
	 * @return \WP_REST_Response
	 */
	public function api_redownload_fonts() {
		$result = FontDownloader::redownload_fonts();

		return rest_ensure_response(
			array(
				'success' => false !== $result,
				'data'    => $result,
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
