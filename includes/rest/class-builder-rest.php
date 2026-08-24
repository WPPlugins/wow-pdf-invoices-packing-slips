<?php //phpcs:ignore
/**
 * Settings REST API.
 *
 * @package WINV\Includes\Rest
 */

namespace WINV\Includes\Rest;

use WINV\Includes\DB;
use WP_Error;
use WP_REST_Response;
use WINV\Includes\Utils\Flags;
use WINV\Includes\Utils\OrderHelper;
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
						'validate_callback' => function ( $param ) {
							return is_array( $param );
						},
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
								'order_meta',
								'product_meta',
								'country',
								'state',
							);
							return in_array( $param, $allowed_types, true );
						},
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

			array(
				'path'     => 'order-meta-values',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_order_meta_values' ),
				'args'     => $this->get_meta_values_route_args(),
			),

			array(
				'path'     => 'product-meta-values',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_product_meta_values' ),
				'args'     => $this->get_meta_values_route_args(),
			),
		);
	}

	/**
	 * Get route args for meta value endpoints.
	 *
	 * @return array
	 */
	private function get_meta_values_route_args() {
		return array(
			'order_id'  => array(
				'required'          => false,
				'type'              => 'integer',
				'validate_callback' => function ( $value ) {
					return empty( $value ) || ( is_numeric( $value ) && intval( $value ) > 0 );
				},
				'sanitize_callback' => 'absint',
			),
			'meta_keys' => array(
				'required'          => true,
				'type'              => 'array',
				'validate_callback' => function ( $value ) {
					if ( ! is_array( $value ) || empty( $value ) ) {
						return false;
					}

					foreach ( $value as $meta_key ) {
						if ( ! is_string( $meta_key ) || '' === trim( $meta_key ) ) {
							return false;
						}
					}

					return true;
				},
				'sanitize_callback' => function ( $value ) {
					return array_values(
						array_filter(
							array_map( 'sanitize_text_field', (array) $value ),
							static function ( $meta_key ) {
								return '' !== trim( $meta_key );
							}
						)
					);
				},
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
		$data    = $request->get_param( 'data' );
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
			case 'order_meta':
				$data = self::get_order_meta_keys( $search, $per_page );
				break;
			case 'product_meta':
				$data = self::get_product_meta_keys( $search, $per_page );
				break;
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

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => OrderHelper::get_preview_data( $order, $doc_type ),
			)
		);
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
	 * Get order meta values for a specific meta key.
	 *
	 * @param WP_REST_Request $request Request data.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_get_order_meta_values( $request ) {
		$meta_keys = self::sanitize_meta_keys( $request->get_param( 'meta_keys' ) );
		$order_id  = absint( $request->get_param( 'order_id' ) );

		$data = self::get_order_meta_values( $order_id, $meta_keys );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $data,
			)
		);
	}

	/**
	 * Get product meta values for a specific meta key.
	 *
	 * @param WP_REST_Request $request Request data.
	 * @return WP_REST_Response|WP_Error
	 */
	public function api_get_product_meta_values( $request ) {
		$meta_keys = self::sanitize_meta_keys( $request->get_param( 'meta_keys' ) );

		$data = self::get_product_meta_values( $meta_keys );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $data,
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
	private static function get_locations( $type, $search = '', $per_page = 50 ) {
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

	/**
	 * Get order meta keys as option values.
	 *
	 * @param string  $search search term.
	 * @param integer $per_page number of items per page.
	 * @return array
	 */
	private static function get_order_meta_keys( $search = '', $per_page = 99999 ) {
		$keys = self::get_post_meta_keys_by_types(
			array( 'shop_order', 'shop_order_refund' ),
			$search,
			$per_page
		);

		global $wpdb;
		$orders_meta_table = $wpdb->prefix . 'wc_orders_meta';
		$table_exists      = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders_meta_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( $table_exists === $orders_meta_table ) {
			$params = array();
			$sql    = "SELECT DISTINCT meta_key FROM {$orders_meta_table} WHERE meta_key != ''";

			if ( ! empty( $search ) ) {
				$sql     .= ' AND meta_key LIKE %s';
				$params[] = '%' . $wpdb->esc_like( $search ) . '%';
			}

			$sql     .= ' ORDER BY meta_key ASC LIMIT %d';
			$params[] = absint( $per_page );

			$query    = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$hpos_key = $wpdb->get_col( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $query built via $wpdb->prepare() above.

			if ( is_array( $hpos_key ) && ! empty( $hpos_key ) ) {
				$keys = array_values( array_unique( array_merge( $keys, $hpos_key ) ) );
				sort( $keys );
			}
		}

		return self::format_meta_keys( $keys, $per_page );
	}

	/**
	 * Get product meta keys as option values.
	 *
	 * @param string  $search search term.
	 * @param integer $per_page number of items per page.
	 * @return array
	 */
	private static function get_product_meta_keys( $search = '', $per_page = 99999 ) {
		$keys = self::get_post_meta_keys_by_types(
			array( 'product', 'product_variation' ),
			$search,
			$per_page
		);

		return self::format_meta_keys( $keys, $per_page );
	}

	// phpcs:disable Squiz.Commenting.FunctionComment.Missing
	private static function get_order_meta_values( $order_id, $meta_keys ) {
		$meta_keys = self::sanitize_meta_keys( $meta_keys );

		if ( $order_id <= 0 ) {
			return new WP_Error( 'invalid_order_id', __( 'Order ID is required.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 400 ) );
		}

		if ( empty( $meta_keys ) ) {
			return new WP_Error( 'invalid_meta_keys', __( 'Meta keys are required.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 400 ) );
		}

		$values = self::get_post_meta_values_by_post_id(
			$order_id,
			$meta_keys
		);

		global $wpdb;
		$orders_meta_table = $wpdb->prefix . 'wc_orders_meta';
		$table_exists      = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders_meta_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( $table_exists === $orders_meta_table ) {
			$hpos_values = self::get_order_meta_values_from_table( $orders_meta_table, $order_id, $meta_keys );

			if ( is_wp_error( $hpos_values ) ) {
				return $hpos_values;
			}

			foreach ( $hpos_values as $meta_key => $meta_values ) {
				$values[ $meta_key ] = array_merge( $values[ $meta_key ] ?? array(), $meta_values );
			}
		}

		return self::format_meta_values_map( $values, $meta_keys );
	}

	private static function get_product_meta_values( $meta_keys ) {
		$meta_keys = self::sanitize_meta_keys( $meta_keys );

		if ( empty( $meta_keys ) ) {
			return new WP_Error( 'invalid_meta_keys', __( 'Meta keys are required.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 400 ) );
		}

		$values = self::get_post_meta_values_by_types(
			array( 'product', 'product_variation' ),
			$meta_keys
		);

		return self::format_meta_values_map( $values, $meta_keys );
	}

	/**
	 * Search orders for preview selection.
	 *
	 * @param string  $search Search term.
	 * @param integer $per_page Number of results.
	 * @return array
	 */
	private static function search_preview_orders( $search = '', $per_page = 10 ) {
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

	/**
	 * Get unique meta keys by post types.
	 *
	 * @param array   $post_types post types.
	 * @param string  $search search term.
	 * @param integer $per_page number of items per page.
	 * @return array
	 */
	private static function get_post_meta_keys_by_types( $post_types, $search = '', $per_page = 99999 ) {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
		$params       = $post_types;
		$sql          = "
			SELECT DISTINCT pm.meta_key
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.post_type IN ({$placeholders})
				AND pm.meta_key != ''
		";

		if ( ! empty( $search ) ) {
			$sql     .= ' AND pm.meta_key LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		$sql     .= ' ORDER BY pm.meta_key ASC LIMIT %d';
		$params[] = absint( $per_page );

		$query = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$keys  = $wpdb->get_col( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $query built via $wpdb->prepare() above.

		return is_array( $keys ) ? $keys : array();
	}

	private static function get_post_meta_values_by_types( $post_types, $meta_keys ) {
		global $wpdb;

		$meta_keys         = self::sanitize_meta_keys( $meta_keys );
		$post_placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
		$key_placeholders  = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
		$params            = array_merge( $post_types, $meta_keys );
		$sql               = "
			SELECT pm.meta_key, pm.meta_value
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.post_type IN ({$post_placeholders})
				AND pm.meta_key IN ({$key_placeholders})
				AND pm.meta_value != ''
		";

		$sql .= ' ORDER BY pm.meta_key ASC, pm.meta_value ASC';

		$query = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows  = $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $query built via $wpdb->prepare() above.

		return self::group_meta_value_rows( is_array( $rows ) ? $rows : array(), $meta_keys );
	}

	private static function get_post_meta_values_by_post_id( $post_id, $meta_keys ) {
		global $wpdb;

		$meta_keys    = self::sanitize_meta_keys( $meta_keys );
		$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
		$params       = array_merge( array( absint( $post_id ) ), $meta_keys );
		$sql          = "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ({$placeholders}) AND meta_value != '' ORDER BY meta_key ASC, meta_value ASC";

		$query = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows  = $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

		return self::group_meta_value_rows( is_array( $rows ) ? $rows : array(), $meta_keys );
	}

	private static function get_meta_values_from_table( $table, $value_column, $key_column, $meta_keys ) {
		global $wpdb;

		$allowed_identifier_pattern = '/^[A-Za-z0-9_]+$/';

		foreach ( array( $table, $value_column, $key_column ) as $identifier ) {
			if ( ! is_string( $identifier ) || ! preg_match( $allowed_identifier_pattern, $identifier ) ) {
				return new WP_Error( 'invalid_meta_table', __( 'Invalid metadata source.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 400 ) );
			}
		}

		$meta_keys    = self::sanitize_meta_keys( $meta_keys );
		$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
		$params       = $meta_keys;
		$sql          = "SELECT {$key_column} AS meta_key, {$value_column} AS meta_value FROM {$table} WHERE {$key_column} IN ({$placeholders}) AND {$value_column} != '' ORDER BY {$key_column} ASC, {$value_column} ASC";

		$query = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$rows = $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $query built via $wpdb->prepare() above.

		return self::group_meta_value_rows( is_array( $rows ) ? $rows : array(), $meta_keys );
	}

	private static function get_order_meta_values_from_table( $table, $order_id, $meta_keys ) {
		global $wpdb;

		$allowed_identifier_pattern = '/^[A-Za-z0-9_]+$/';

		if ( ! is_string( $table ) || ! preg_match( $allowed_identifier_pattern, $table ) ) {
			return new WP_Error( 'invalid_meta_table', __( 'Invalid metadata source.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 400 ) );
		}

		$meta_keys    = self::sanitize_meta_keys( $meta_keys );
		$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
		$params       = array_merge( array( absint( $order_id ) ), $meta_keys );
		$sql          = "SELECT meta_key, meta_value FROM {$table} WHERE order_id = %d AND meta_key IN ({$placeholders}) AND meta_value != '' ORDER BY meta_key ASC, meta_value ASC";

		$query = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows  = $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $query built via $wpdb->prepare() above.

		return self::group_meta_value_rows( is_array( $rows ) ? $rows : array(), $meta_keys );
	}

	/**
	 * Format meta keys to value/label array.
	 *
	 * @param array   $keys meta keys.
	 * @param integer $per_page number of items per page.
	 * @return array
	 */
	private static function format_meta_keys( $keys, $per_page = 99999 ) {
		$items = array();

		foreach ( $keys as $key ) {
			if ( ! is_string( $key ) || '' === $key ) {
				continue;
			}

			$items[] = array(
				'value' => $key,
				'label' => $key,
			);

			if ( count( $items ) >= absint( $per_page ) ) {
				break;
			}
		}

		return $items;
	}

	private static function format_meta_values_map( $values_map, $meta_keys ) {
		$items = array();

		foreach ( self::sanitize_meta_keys( $meta_keys ) as $meta_key ) {
			$items[ $meta_key ] = self::format_meta_values(
				$values_map[ $meta_key ] ?? array()
			);
		}

		return $items;
	}

	private static function format_meta_values( $values ) {
		$items = array();
		$seen  = array();

		foreach ( $values as $value ) {
			$normalized_value = self::normalize_meta_value_for_option( $value );

			if ( '' === $normalized_value || isset( $seen[ $normalized_value ] ) ) {
				continue;
			}

			$seen[ $normalized_value ] = true;
			$items[]                   = array(
				'value' => $normalized_value,
				'label' => $normalized_value,
			);
		}

		return $items;
	}
	// phpcs:enable Squiz.Commenting.FunctionComment.Missing

	/**
	 * Group metadata rows by key.
	 *
	 * @param array $rows Metadata rows.
	 * @param array $meta_keys Meta keys.
	 * @return array
	 */
	private static function group_meta_value_rows( $rows, $meta_keys ) {
		$grouped = array_fill_keys( self::sanitize_meta_keys( $meta_keys ), array() );

		foreach ( $rows as $row ) {
			$meta_key = isset( $row['meta_key'] ) ? sanitize_text_field( (string) $row['meta_key'] ) : '';
			if ( '' === $meta_key || ! array_key_exists( $meta_key, $grouped ) ) {
				continue;
			}

			$grouped[ $meta_key ][] = $row['meta_value'] ?? '';
		}

		return $grouped;
	}

	/**
	 * Sanitize a list of meta keys.
	 *
	 * @param mixed $meta_keys Meta keys.
	 * @return array
	 */
	private static function sanitize_meta_keys( $meta_keys ) {
		return array_values(
			array_unique(
				array_filter(
					array_map( 'sanitize_text_field', (array) $meta_keys ),
					static function ( $meta_key ) {
						return '' !== trim( $meta_key );
					}
				)
			)
		);
	}

	/**
	 * Normalize a metadata value for select options.
	 *
	 * @param mixed $value Meta value.
	 * @return string
	 */
	private static function normalize_meta_value_for_option( $value ) {
		$value = maybe_unserialize( $value );

		if ( is_array( $value ) || is_object( $value ) ) {
			$value = wp_json_encode( $value );
		}

		return trim( wp_strip_all_tags( (string) $value ) );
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
