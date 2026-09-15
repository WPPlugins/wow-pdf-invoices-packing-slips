<?php //phpcs:ignore
/**
 * Options Action.
 *
 * @package WINV\Options
 */

namespace WINV\Includes\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Rest class.
 */
class Rest {

	/**
	 * Setup class.
	 */
	public function __construct() {
		BulkExportRest::register_background_hooks();
		add_action( 'rest_api_init', array( $this, 'register_api_endpoints' ) );
	}

	/**
	 * Register REST API endpoints.
	 */
	public function register_api_endpoints() {

		$classes = array(
			SettingsRest::class,
			StatusRest::class,
			DocumentDownloadCountsRest::class,
			BuilderRest::class,
			FontsRest::class,
			OnboardingRest::class,
			'WINV\\Includes\\Rest\\BulkExportRest',
		);

		foreach ( $classes as $class ) {
			$instance = new $class();
			$instance->register_routes();
		}
	}
}
