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
		add_action( 'rest_api_init', array( $this, 'register_api_endpoints' ) );
	}

	/**
	 * Register REST API endpoints.
	 */
	public function register_api_endpoints() {

		$classes = array(
			SettingsRest::class,
			NumberingRest::class,
			DocumentDeletionRest::class,
			StatusRest::class,
			DocumentDownloadCountsRest::class,
			BuilderRest::class,
			OnboardingRest::class,
		);

		foreach ( apply_filters( 'winv_rest_classes', $classes ) as $class ) {
			$instance = new $class();
			$instance->register_routes();
		}
	}
}
