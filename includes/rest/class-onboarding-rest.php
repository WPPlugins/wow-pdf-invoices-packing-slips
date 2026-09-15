<?php //phpcs:ignore
/**
 * Onboarding REST API.
 *
 * @package WINV\Includes\Rest
 */

namespace WINV\Includes\Rest;

use WINV\Includes\DB;
use WINV\Includes\Utils\DurbinClient;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * OnboardingRest class.
 */
class OnboardingRest extends BaseRest {

	/**
	 * Get route path.
	 *
	 * @inheritDoc
	 */
	public function get_route_path() {
		return 'onboarding';
	}

	/**
	 * Get routes.
	 *
	 * @inheritDoc
	 */
	public function get_routes() {
		return array(
			array(
				'path'     => 'wizard',
				'methods'  => 'POST',
				'callback' => array( $this, 'api_send_wizard_analytics' ),
			),
			array(
				'path'     => 'status',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_onboarding_status' ),
			),
			array(
				'path'     => 'complete',
				'methods'  => 'POST',
				'callback' => array( $this, 'api_complete_onboarding' ),
			),
		);
	}

	/**
	 * Get onboarding completion status.
	 *
	 * @param WP_REST_Request $request request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_get_onboarding_status( WP_REST_Request $request ) {
		return rest_ensure_response( DB::get_instance()->get_onboarding_data() );
	}

	/**
	 * Mark onboarding as completed and store the selected onboarding data.
	 * Onboarding only ever runs once, so this is a no-op if it was already completed.
	 *
	 * @param WP_REST_Request $request request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_complete_onboarding( WP_REST_Request $request ) {
		$document_id = sanitize_text_field( wp_unslash( $request->get_param( 'documentId' ) ?? '' ) );
		$get_tips    = (bool) $request->get_param( 'getTips' );

		$onboarding = DB::get_instance()->complete_onboarding(
			array(
				'documentId' => $document_id,
				'getTips'    => $get_tips,
			)
		);

		return rest_ensure_response(
			array(
				'success'    => true,
				'onboarding' => $onboarding,
			)
		);
	}

	/**
	 * Send wizard analytics
	 *
	 * @param WP_REST_Request $request request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_send_wizard_analytics( WP_REST_Request $request ) {
		DurbinClient::send( DurbinClient::WIZARD_ACTION );

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => 'Wizard analytics sent successfully.',
			)
		);
	}

	/**
	 * Check route permission
	 *
	 * @return bool
	 */
	public function check_permission() {
		return Flags::is_user_admin();
	}
}
