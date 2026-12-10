<?php //phpcs:ignore
/**
 * Settings REST API.
 *
 * @package WINV\Includes\Rest
 */

namespace WINV\Includes\Rest;

use WINV\Includes\DB;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Utils\BuilderValidator;
use WP_Error;
use WP_REST_Response;
use WINV\Includes\Utils\Flags;
use WINV\Includes\Utils\OrderHelper;
use WINV\Includes\Utils\Sanitizer;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * SettingsRest class.
 */
class BuilderRest extends BaseRest {

	/**
	 * DB instance
	 *
	 * @var \WINV\Includes\DB
	 */
	private $db;

	/**
	 * Constructor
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
		return 'builder';
	}

	/**
	 * Get routes.
	 *
	 * @inheritDoc
	 */
	public function get_routes() {
		return array(

			array(
				'path'     => 'data',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_data' ),
			),

			array(
				'path'     => 'data',
				'methods'  => 'POST',
				'callback' => array( $this, 'api_update_data' ),
				'args'     => array(
					'data' => array(
						'required'          => true,
						'validate_callback' => array( BuilderValidator::class, 'validate' ),
						'sanitize_callback' => array( Sanitizer::class, 'rest_sanitize_document_data' ),
					),
				),
			),

			array(
				'path'     => 'values',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_values' ),
				'args'     => array(
					'type'     => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {
							$allowed_types = array(
								'country',
								'state',
							);
							return in_array( $param, $allowed_types, true );
						},
						'sanitize_callback' => 'sanitize_key',
					),
					'search'   => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'validate_callback' => function ( $value ) {
							return is_string( $value );
						},
						'sanitize_callback' => 'sanitize_text_field',
					),
					'per_page' => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 99999,
						'validate_callback' => function ( $value ) {
							return is_numeric( $value ) && intval( $value ) > 0;
						},
						'sanitize_callback' => 'absint',
					),
				),
			),

			array(
				'path'     => 'preview-order',
				'methods'  => 'POST',
				'callback' => array( $this, 'api_get_preview_order' ),
				'args'     => array(
					'order_id' => array(
						'required'          => false,
						'type'              => 'integer',
						'validate_callback' => function ( $value ) {
							return empty( $value ) || ( is_numeric( $value ) && intval( $value ) > 0 );
						},
						'sanitize_callback' => 'absint',
					),
					'doc_type' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'enableGenerateForFreeOrder' => array(
						'type' => 'boolean',
					),
					'enableGenerateForOldOrder' => array(
						'type' => 'boolean',
					),
				),
			),

			array(
				'path'     => 'preview-order/search',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_search_preview_orders' ),
				'args'     => array(
					'search'   => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'validate_callback' => function ( $value ) {
							return is_string( $value );
						},
						'sanitize_callback' => 'sanitize_text_field',
					),
					'per_page' => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 10,
						'validate_callback' => function ( $value ) {
							return is_numeric( $value ) && intval( $value ) > 0;
						},
						'sanitize_callback' => 'absint',
					),
				),
			),

		);
	}


	/**
	 * Get Values
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_get_data( $request ) {
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->db->get_data(),
			)
		);
	}

	/**
	 * Get Values
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_update_data( $request ) {
		$data  = $request->get_param( 'data' );
		$valid = BuilderValidator::validate( $data );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$success = $this->db->update_data( $data );
		return rest_ensure_response(
			array(
				'success' => $success,
				'data'    => $this->db->get_data(),
			)
		);
	}

	/**
	 * Get Values
	 *
	 * @param WP_REST_Request $request data.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_get_values( $request ) {
		$type     = $request->get_param( 'type' );
		$search   = $request->get_param( 'search' );
		$per_page = $request->get_param( 'per_page' );
		$data     = array();

		switch ( $type ) {
			case 'country':
			case 'state':
				$data = self::get_locations( $type, $search, $per_page );
				break;
			default:
				return new WP_Error( 'invalid_type', 'Invalid type parameter', array( 'status' => 400 ) );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $data,
			)
		);
	}

	/**
	 * Get the selected preview order or the latest order.
	 *
	 * @param WP_REST_Request $request Request data.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_get_preview_order( $request ) {
		$doc_type = $request->get_param( 'doc_type' );
		$order_id = absint( $request->get_param( 'order_id' ) );
		$order    = $order_id > 0 ? OrderHelper::get_order( $order_id ) : OrderHelper::get_latest_order();

		if ( ! $order ) {
			return new WP_Error(
				'order_not_found',
				__( 'No order found for preview.', 'wow-pdf-invoices-packing-slips' ),
				array( 'status' => 404 )
			);
		}

		$preview = \WINV\Includes\Integrations\WowSubscription\Integration::prepare_preview(
			$order,
			(string) $doc_type,
			static function () use ( $order, $doc_type ) {
				return OrderHelper::get_preview_data( $order, $doc_type );
			}
		);
		$settings = array_filter(
			array(
				'enableGenerateForFreeOrder' => $request->get_param( 'enableGenerateForFreeOrder' ),
				'enableGenerateForOldOrder'  => $request->get_param( 'enableGenerateForOldOrder' ),
			),
			'is_bool'
		);
		$notice = DocumentService::invoice_preview_notice( $order, $doc_type, $settings );
		if ( '' !== $notice ) {
			$preview['invoicePreviewNotice'] = $notice;
		}

		return rest_ensure_response( array( 'success' => true, 'data' => $preview ) );
	}

	/**
	 * Search preview orders by ID, name, or email.
	 *
	 * @param WP_REST_Request $request Request data.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_search_preview_orders( $request ) {
		$search   = trim( (string) $request->get_param( 'search' ) );
		$per_page = max( 1, absint( $request->get_param( 'per_page' ) ) );

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => self::search_preview_orders( $search, $per_page ),
			)
		);
	}


	/**
	 * Get location data
	 *
	 * @param string  $type location type.
	 * @param string  $search search term.
	 * @param integer $per_page number of items per page.
	 * @return array
	 */
	protected static function get_locations( $type, $search = '', $per_page = 50 ) {
		if ( ! class_exists( 'WC_Countries' ) ) {
			if ( function_exists( 'WC' ) ) {
				include_once WC()->plugin_path() . '/includes/class-wc-countries.php';
			} else {
				return new \WP_Error( 'woocommerce_not_loaded', 'WooCommerce is not active or loaded', array( 'status' => 500 ) );
			}
		}

		$countries_obj = new \WC_Countries();

		$items = array();
		$count = 0;

		if ( 'country' === $type ) {
			$countries = $countries_obj->get_countries();
			foreach ( $countries as $country_code => $country_name ) {
				if ( ! empty( $search ) ) {
					if ( false === strpos( strtolower( $country_name ), strtolower( $search ) ) ) {
						continue;
					}
				}
				$items[] = array(
					'value' => $country_code,
					'label' => $country_name,
				);
				++$count;

				if ( $count >= $per_page ) {
					break;
				}
			}
		} elseif ( 'state' === $type ) {
			$states = $countries_obj->get_states();
			foreach ( $states as $country_code => $_states ) {
				foreach ( $_states as $state_code => $state_name ) {
					if ( ! empty( $search ) ) {
						if ( false === strpos( strtolower( $state_name ), strtolower( $search ) ) ) {
							continue;
						}
					}

					$items[] = array(
						'value' => $country_code . '#' . $state_code,
						'label' => $state_name,
					);
					++$count;

					if ( $count >= $per_page ) {
						break;
					}
				}

				if ( $count >= $per_page ) {
					break;
				}
			}
		}

		return $items;
	}


	// phpcs:disable Squiz.Commenting.FunctionComment.Missing


	/**
	 * Search orders for preview selection.
	 *
	 * @param string  $search Search term.
	 * @param integer $per_page Number of results.
	 * @return array
	 */
	protected static function search_preview_orders( $search = '', $per_page = 10 ) {
		$search = trim( (string) $search );

		if ( '' === $search ) {
			return array();
		}

		$results = array();

		if ( is_numeric( $search ) ) {
			$order = OrderHelper::get_order( absint( $search ) );
			if ( $order ) {
				$results[] = (int) $order->get_id();
			}
		}

		if ( empty( $results ) ) {
			$default_args = array(
				'type'    => 'shop_order',
				'limit'   => $per_page,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'ids',
			);

			if ( is_email( $search ) ) {
				$results = wc_get_orders(
					array_merge(
						$default_args,
						array( 'customer' => $search )
					)
				);
			} else {
				$fields = array(
					'billing_first_name',
					'billing_last_name',
					'billing_company',
				);

				foreach ( $fields as $field ) {
					$results = wc_get_orders(
						array_merge(
							$default_args,
							array( $field => $search )
						)
					);

					if ( ! empty( $results ) ) {
						break;
					}
				}
			}
		}

		$results = array_slice( array_values( array_unique( array_map( 'absint', $results ) ) ), 0, $per_page );

		return array_values(
			array_filter(
				array_map(
					function ( $order_id ) {
						$order = OrderHelper::get_order( $order_id );

						if ( ! $order ) {
							return null;
						}

						$preview = OrderHelper::get_preview_data( $order );

						return array(
							'value' => (string) $preview['id'],
							'label' => $preview['label'],
						);
					},
					$results
				)
			)
		);
	}


	// phpcs:enable Squiz.Commenting.FunctionComment.Missing


	/**
	 * Check permission for API access.
	 *
	 * @return bool
	 */
	public function check_permission() {
		return Flags::is_user_admin();
	}
}
