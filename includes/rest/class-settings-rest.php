<?php //phpcs:ignore
/**
 * Settings REST API.
 *
 * @package WINV\Includes\Rest
 */

namespace WINV\Includes\Rest;

use WINV\Includes\DB;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WINV\Includes\Utils\Flags;
use WINV\Includes\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * SettingsRest class.
 */
class SettingsRest extends BaseRest {

	/**
	 * Database object
	 *
	 * @var DB
	 */
	private $db;

	/**
	 * Setup class.
	 */
	public function __construct() {
		$this->db = DB::get_instance();
	}

	/**
	 * Get route path.
	 *
	 * @inheritDoc
	 */
	public function get_route_path() {
		return 'settings';
	}

	/**
	 * Get routes.
	 *
	 * @inheritDoc
	 */
	public function get_routes() {
		return array(
			array(
				'path'     => '',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_settings' ),
			),
			array(
				'path'     => '',
				'methods'  => 'POST',
				'callback' => array( $this, 'api_update_settings' ),
				'args'     => array(
					'data' => array(
						'required'          => true,
						'type'              => 'object',
						'validate_callback' => function ( $param ) {
							if ( ! is_array( $param ) || 0 === count( $param ) ) {
								return false;
							}

							// Validate against the settings the plugin actually
							// recognizes; reject unknown keys and wrong-typed values.
							$boolean_keys = array(
								'extendCurrencySymbolSupport',
								'fontSubSettings',
								'isRTL',
								'debugMode',
							);
							$string_keys  = array(
								'dateFormatting',
								'timeFormatting',
							);
							$allowed      = array_merge( $boolean_keys, $string_keys );

							foreach ( $param as $key => $value ) {
								if ( ! in_array( $key, $allowed, true ) ) {
									return false;
								}

								if ( in_array( $key, $boolean_keys, true ) && ! is_bool( $value ) ) {
									return false;
								}

								if ( in_array( $key, $string_keys, true ) && ! is_string( $value ) ) {
									return false;
								}
							}

							return true;
						},
						'sanitize_callback' => array( Sanitizer::class, 'rest_sanitize_settings' ),
					),
				),
			),
		);
	}

	/**
	 * Get settings
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_get_settings() {
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => DB::get_instance()->get_settings(),
			)
		);
	}

	/**
	 * Update settings
	 *
	 * @param WP_REST_Request $request request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_update_settings( WP_REST_Request $request ) {
		$success = $this->db->update_settings( $request->get_param( 'data' ) );
		return rest_ensure_response(
			array(
				'success' => $success,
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
