<?php // phpcs:ignore
/**
 * Bulk export REST API.
 *
 * @package WINV\Includes\Rest
 */

namespace WINV\Includes\Rest;

use WINV\Includes\Documents\BulkExportPdfCombiner;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Filesystem\TempDirs;
use WINV\Includes\Utils\Flags;
use WINV\Includes\Utils\Logger;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * BulkExportRest class.
 */
class BulkExportRest extends BaseRest {

	/**
	 * Option key prefix.
	 */
	private const OPTION_PREFIX = 'winv_bulk_export_';

	/**
	 * User meta key for the latest job.
	 */
	private const USER_META_CURRENT_JOB = 'winv_bulk_export_current_job';

	/**
	 * Action Scheduler group.
	 */
	private const ACTION_GROUP = 'winv-bulk-export';

	/**
	 * Action Scheduler hook.
	 */
	private const ACTION_HOOK = 'winv_bulk_export_process';

	/**
	 * Constructor.
	 */
	public function __construct() {
		self::register_background_hooks();
	}

	/**
	 * Register background processing hooks.
	 *
	 * @return void
	 */
	public static function register_background_hooks() {
		if ( has_action( self::ACTION_HOOK, array( __CLASS__, 'process_bulk_export' ) ) ) {
			return;
		}

		add_action( self::ACTION_HOOK, array( __CLASS__, 'process_bulk_export' ) );
	}

	/**
	 * Get route path.
	 *
	 * @inheritDoc
	 */
	public function get_route_path() {
		return 'bulk-export';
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
				'methods'  => 'POST',
				'callback' => array( $this, 'api_create_job' ),
			),
			array(
				'path'     => 'current',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_current_job' ),
			),
			array(
				'path'                => 'customers',
				'methods'             => 'GET',
				'callback'            => array( $this, 'api_search_customers' ),
				'permission_callback' => array( $this, 'check_customer_permission' ),
			),
			array(
				'path'                => 'payment-methods',
				'methods'             => 'GET',
				'callback'            => array( $this, 'api_get_payment_methods' ),
				'permission_callback' => array( $this, 'check_customer_permission' ),
			),
			array(
				'path'     => '(?P<job_id>[a-zA-Z0-9_]+)',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_job_status' ),
			),
			array(
				'path'     => '(?P<job_id>[a-zA-Z0-9_]+)',
				'methods'  => 'POST',
				'callback' => array( $this, 'api_cancel_job' ),
			),
			array(
				'path'     => '(?P<job_id>[a-zA-Z0-9_]+)/download',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_download_job' ),
			),
		);
	}

	/**
	 * Check route permission.
	 *
	 * @inheritDoc
	 */
	public function check_permission() {
		return Flags::is_user_admin();
	}

	/**
	 * Check permission for customer search style endpoints.
	 *
	 * @return bool
	 */
	public function check_customer_permission() {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown
		return current_user_can( 'edit_shop_orders' ) || Flags::is_user_admin();
	}

	/**
	 * Create a new bulk export job.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function api_create_job( $request ) {
		$guard = $this->validate_job_creation_dependencies();
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$doc_type = sanitize_key( (string) $request->get_param( 'doc_type' ) );
		if ( ! DocumentService::is_valid_document_type( $doc_type ) ) {
			return new WP_Error( 'invalid_doc_type', __( 'Invalid document type.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 400 ) );
		}

		$current_job_id = $this->get_current_job_id();
		$current_job    = $current_job_id ? self::get_job_state( $current_job_id ) : null;

		if ( $this->is_stale_active_job( $current_job ) ) {
			self::reset_job_state( $current_job );
			$current_job = null;
		}

		if ( ! empty( $current_job ) && $this->is_active_status( $current_job['status'] ?? '' ) ) {
			return new WP_Error( 'bulk_export_in_progress', __( 'A bulk export is already in progress.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 409 ) );
		}

		$filters = $this->sanitize_filters( $request );
		if ( 0 === count( self::query_order_ids( $filters ) ) ) {
			return new WP_Error(
				'bulk_export_no_orders',
				__( 'No orders match the selected filters.', 'wow-pdf-invoices-packing-slips' ),
				array( 'status' => 404 )
			);
		}

		$job_id = $this->create_job( $doc_type, $filters );

		if ( is_wp_error( $job_id ) ) {
			return $job_id;
		}

		$job = self::get_job_state( $job_id );

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->prepare_job_response( $job ),
			)
		);
	}

	/**
	 * Get the current job for the user.
	 *
	 * @return \WP_REST_Response
	 */
	public function api_get_current_job() {
		$job    = null;
		$job_id = $this->get_current_job_id();

		if ( $job_id ) {
			$job = self::get_job_state( $job_id );
			if ( ! $this->user_owns_job( $job ) ) {
				$this->clear_current_job_id();
				$job = null;
			} elseif ( $this->is_stale_active_job( $job ) ) {
				self::reset_job_state( $job );
				$job = null;
			} elseif ( 'cancelled' === ( $job['status'] ?? '' ) ) {
				$this->clear_current_job_id();
				$job = null;
			}
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $job ? $this->prepare_job_response( $job ) : null,
			)
		);
	}

	/**
	 * Get job status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function api_get_job_status( $request ) {
		$job = $this->get_owned_job_or_error( $request->get_param( 'job_id' ) );
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		if ( $this->is_stale_active_job( $job ) ) {
			self::update_job_state(
				$job['job_id'],
				array(
					'status'       => 'failed',
					'errors'       => array(
						array(
							'orderId' => 0,
							'message' => __( 'The bulk export stopped unexpectedly. Please try again.', 'wow-pdf-invoices-packing-slips' ),
						),
					),
					'updated_at'   => time(),
					'completed_at' => time(),
				)
			);
			$this->clear_current_job_id_for_user( (int) ( $job['user_id'] ?? 0 ), $job['job_id'] );
			$job = self::get_job_state( $job['job_id'] );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->prepare_job_response( $job ),
			)
		);
	}

	/**
	 * Cancel a job.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function api_cancel_job( $request ) {
		$job = $this->get_owned_job_or_error( $request->get_param( 'job_id' ) );
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$action = sanitize_key( (string) $request->get_param( 'action' ) );
		if ( ! in_array( $action, array( 'cancel', 'reset' ), true ) ) {
			return new WP_Error( 'invalid_action', __( 'Invalid bulk export action.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 400 ) );
		}

		if ( 'reset' === $action ) {
			self::reset_job_state( $job );

			return rest_ensure_response(
				array(
					'success' => true,
					'data'    => null,
				)
			);
		}

		self::set_cancelled( $job['job_id'] );
		if ( function_exists( 'as_unschedule_action' ) ) {
			as_unschedule_action( self::ACTION_HOOK, array( $job['job_id'] ), self::ACTION_GROUP );
		}

		$status = $job['status'] ?? 'queued';
		if ( in_array( $status, array( 'queued', 'pending' ), true ) ) {
			self::update_job_state(
				$job['job_id'],
				array(
					'status'       => 'cancelled',
					'updated_at'   => time(),
					'completed_at' => time(),
				)
			);
			$this->clear_current_job_id();
		} elseif ( ! $this->is_terminal_status( $status ) ) {
			self::update_job_state(
				$job['job_id'],
				array(
					'status'     => 'cancelling',
					'updated_at' => time(),
				)
			);
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->prepare_job_response( self::get_job_state( $job['job_id'] ) ),
			)
		);
	}

	/**
	 * Download the generated zip archive.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return void|WP_Error
	 */
	public function api_download_job( $request ) {
		$job = $this->get_owned_job_or_error( $request->get_param( 'job_id' ) );
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		if ( 'completed' !== ( $job['status'] ?? '' ) ) {
			return new WP_Error( 'bulk_export_not_ready', __( 'This bulk export is not ready to download yet.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 409 ) );
		}

		$zip_path     = isset( $job['zip_path'] ) ? (string) $job['zip_path'] : '';
		$zip_filename = isset( $job['zip_filename'] ) ? (string) $job['zip_filename'] : '';

		if ( '' === $zip_path || ! file_exists( $zip_path ) ) {
			return new WP_Error( 'bulk_export_missing_file', __( 'The generated archive could not be found.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 404 ) );
		}

		$this->stream_zip_file( $zip_path, $zip_filename ? $zip_filename : basename( $zip_path ) );
	}

	/**
	 * Search customers for token suggestions.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function api_search_customers( $request ) {
		$search = sanitize_text_field( (string) $request->get_param( 's' ) );

		$args = array(
			'role__in' => array( 'customer', 'subscriber' ),
			'number'   => -1,
			'orderby'  => 'display_name',
			'order'    => 'ASC',
			'fields'   => array( 'ID', 'display_name', 'user_email' ),
		);

		if ( '' !== $search ) {
			$args['search'] = '*' . $search . '*';
		}

		$users = get_users( $args );

		$results = array();
		foreach ( $users as $user ) {
			$results[] = array(
				'value' => (int) $user->ID,
				'label' => trim( sprintf( '%s (%s)', $user->display_name, $user->user_email ) ),
			);
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $results,
			)
		);
	}

	/**
	 * Get payment method options.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function api_get_payment_methods() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->payment_gateways() ) {
			return new WP_Error( 'woocommerce_required', __( 'WooCommerce is required.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 400 ) );
		}

		$gateways = WC()->payment_gateways()->get_available_payment_gateways();
		$methods  = array();

		foreach ( $gateways as $key => $gateway ) {
			$methods[] = array(
				'value' => (string) $key,
				'label' => isset( $gateway->title ) ? (string) $gateway->title : (string) $key,
			);
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $methods,
			)
		);
	}

	/**
	 * Process the bulk export job in the background.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	public static function process_bulk_export( $job_id ) {
		$job_id = sanitize_key( (string) $job_id );
		$job    = self::get_job_state( $job_id );

		if ( empty( $job ) || ! in_array( $job['status'] ?? '', array( 'queued', 'processing', 'cancelling' ), true ) ) {
			return;
		}

		if ( self::is_cancel_requested( $job_id ) ) {
			self::update_job_state(
				$job_id,
				array(
					'status'       => 'cancelled',
					'updated_at'   => time(),
					'completed_at' => time(),
				)
			);
			self::clear_current_job_id_for_user( (int) ( $job['user_id'] ?? 0 ), $job_id );
			return;
		}

		try {
			self::update_job_state(
				$job_id,
				array(
					'status'     => 'processing',
					'updated_at' => time(),
				)
			);

			$order_ids = self::query_order_ids( $job['filters'] ?? array() );
			$total     = count( $order_ids );

			self::update_job_state(
				$job_id,
				array(
					'total'      => $total,
					'updated_at' => time(),
				)
			);

			$documents      = array();
			$errors         = array();
			$processed      = 0;
			$failed         = 0;
			$filename_count = array();

			foreach ( $order_ids as $index => $order_id ) {
				if ( $index > 0 && 0 === $index % 5 ) {
					if ( self::is_cancel_requested( $job_id ) ) {
						self::update_job_state(
							$job_id,
							array(
								'status'       => 'cancelled',
								'processed'    => $processed,
								'failed'       => $failed,
								'errors'       => $errors,
								'updated_at'   => time(),
								'completed_at' => time(),
							)
						);
						self::clear_current_job_id_for_user( (int) ( $job['user_id'] ?? 0 ), $job_id );
						return;
					}

					self::update_job_state(
						$job_id,
						array(
							'processed'  => $processed,
							'failed'     => $failed,
							'errors'     => $errors,
							'updated_at' => time(),
						)
					);
				}

				$order_id = absint( $order_id );
				if ( ! $order_id ) {
					++$processed;
					++$failed;
					$errors[] = array(
						'orderId' => 0,
						'message' => __( 'Order not found.', 'wow-pdf-invoices-packing-slips' ),
					);
					continue;
				}

				$result = DocumentService::render_document_for_order( $order_id, $job['doc_type'] );
				++$processed;

				if ( empty( $result ) || empty( $result['bytes'] ) || empty( $result['filename'] ) ) {
					++$failed;
					$errors[] = array(
						'orderId' => $order_id,
						'message' => __( 'Document type not configured for this order.', 'wow-pdf-invoices-packing-slips' ),
					);
					continue;
				}

				$filename    = self::resolve_unique_filename( (string) $result['filename'], $filename_count );
				$documents[] = array(
					'filename' => $filename,
					'bytes'    => (string) $result['bytes'],
				);
			}

			if ( self::is_cancel_requested( $job_id ) ) {
				self::update_job_state(
					$job_id,
					array(
						'status'       => 'cancelled',
						'processed'    => $processed,
						'failed'       => $failed,
						'errors'       => $errors,
						'updated_at'   => time(),
						'completed_at' => time(),
					)
				);
				self::clear_current_job_id_for_user( (int) ( $job['user_id'] ?? 0 ), $job_id );
				return;
			}

			if ( self::should_combine_documents( $job ) ) {
				$combined       = BulkExportPdfCombiner::combine(
					$documents,
					array(
						'doc_type'      => (string) $job['doc_type'],
						'rows_per_page' => self::get_rows_per_page( $job ),
						'job_id'        => (string) $job['job_id'],
					)
				);
				$combine_errors = BulkExportPdfCombiner::get_last_errors();

				foreach ( $combine_errors as $combine_error ) {
					++$failed;
					$errors[] = array(
						'orderId' => 0,
						'message' => sprintf(
							/* translators: 1: PDF filename, 2: error message. */
							__( 'Could not import %1$s into the combined PDF: %2$s', 'wow-pdf-invoices-packing-slips' ),
							(string) ( $combine_error['filename'] ?? '' ),
							(string) ( $combine_error['message'] ?? '' )
						),
					);
				}

				$zip_payload = self::create_zip_archive(
					$job,
					array(
						array(
							'filename' => self::build_combined_pdf_filename( $job ),
							'bytes'    => $combined,
						),
					)
				);
			} else {
				$zip_payload = self::create_zip_archive( $job, $documents );
			}

			self::update_job_state(
				$job_id,
				array(
					'status'       => 'completed',
					'processed'    => $processed,
					'failed'       => $failed,
					'errors'       => $errors,
					'zip_path'     => $zip_payload['zip_path'],
					'zip_filename' => $zip_payload['zip_filename'],
					'updated_at'   => time(),
					'completed_at' => time(),
				)
			);
		} catch ( \Throwable $exception ) {
			Logger::log_exception(
				'Bulk export job failed.',
				$exception,
				array(
					'source' => __METHOD__,
					'job_id' => $job_id,
				)
			);

			self::update_job_state(
				$job_id,
				array(
					'status'       => 'failed',
					'errors'       => array(
						array(
							'orderId' => 0,
							'message' => $exception->getMessage(),
						),
					),
					'updated_at'   => time(),
					'completed_at' => time(),
				)
			);
		}
	}

	/**
	 * Create a job and schedule it.
	 *
	 * @param string $doc_type Document type.
	 * @param array  $filters Filters.
	 * @return string|WP_Error
	 */
	private function create_job( $doc_type, array $filters ) {
		$user_id = get_current_user_id();
		$job_id  = sprintf( '%d_%d_%s', $user_id, time(), strtolower( wp_generate_password( 4, false, false ) ) );

		$state = array(
			'job_id'       => $job_id,
			'user_id'      => $user_id,
			'doc_type'     => $doc_type,
			'filters'      => $filters,
			'status'       => 'queued',
			'total'        => 0,
			'processed'    => 0,
			'failed'       => 0,
			'errors'       => array(),
			'zip_path'     => '',
			'zip_filename' => '',
			'created_at'   => time(),
			'updated_at'   => time(),
			'completed_at' => 0,
		);

		self::update_job_state( $job_id, $state );
		delete_option( self::cancel_option_key( $job_id ) );
		update_user_meta( $user_id, self::USER_META_CURRENT_JOB, $job_id );

		$scheduled = as_schedule_single_action( time() + 1, self::ACTION_HOOK, array( $job_id ), self::ACTION_GROUP );
		if ( ! $scheduled ) {
			self::delete_job_state( $job_id );
			delete_user_meta( $user_id, self::USER_META_CURRENT_JOB );
			return new WP_Error( 'bulk_export_schedule_failed', __( 'Could not schedule the bulk export job.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 500 ) );
		}

		return $job_id;
	}

	/**
	 * Get job state.
	 *
	 * @param string $job_id Job ID.
	 * @return array<string, mixed>|null
	 */
	private static function get_job_state( $job_id ) {
		$state = get_option( self::job_option_key( $job_id ), null );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Update job state.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $data Data.
	 * @return void
	 */
	private static function update_job_state( $job_id, array $data ) {
		$current = self::get_job_state( $job_id );
		$current = is_array( $current ) ? $current : array();
		update_option( self::job_option_key( $job_id ), array_replace( $current, $data ), false );
	}

	/**
	 * Delete job state.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	private static function delete_job_state( $job_id ) {
		delete_option( self::job_option_key( $job_id ) );
		delete_option( self::cancel_option_key( $job_id ) );
	}

	/**
	 * Validate runtime dependencies for job creation.
	 *
	 * @return true|WP_Error
	 */
	private function validate_job_creation_dependencies() {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return new WP_Error( 'woocommerce_required', __( 'WooCommerce is required.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 400 ) );
		}

		if ( Flags::is_free_user() ) {
			return new WP_Error( 'pro_required', __( 'Bulk export requires a Pro license.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 403 ) );
		}

		if ( ! class_exists( '\\ZipArchive' ) ) {
			return new WP_Error( 'zip_required', __( 'ZIP extension is required.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 500 ) );
		}

		if ( ! function_exists( 'as_schedule_single_action' ) || ! class_exists( '\\ActionScheduler' ) || ! \ActionScheduler::is_initialized() ) {
			return new WP_Error( 'action_scheduler_unavailable', __( 'Background processing is unavailable.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 500 ) );
		}

		$export_dir = TempDirs::ensure_subdir( 'bulk-export' );
		if ( '' === $export_dir || ! wp_is_writable( $export_dir ) ) {
			return new WP_Error( 'temp_dir_unavailable', __( 'Cannot write to the temp directory.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 500 ) );
		}

		return true;
	}

	/**
	 * Sanitize request filters.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function sanitize_filters( $request ) {
		$user_ids = array_values(
			array_filter(
				array_map( 'absint', (array) $request->get_param( 'user_ids' ) )
			)
		);

		$statuses = array_values(
			array_filter(
				array_map( 'sanitize_text_field', (array) $request->get_param( 'statuses' ) )
			)
		);

		$multiple_documents_per_page = rest_sanitize_boolean( $request->get_param( 'multiple_documents_per_page' ) );
		$rows_per_page               = absint( $request->get_param( 'rows_per_page' ) );
		$rows_per_page               = max( 1, min( 10, $rows_per_page ) );

		if ( ! $multiple_documents_per_page ) {
			$rows_per_page = 1;
		} elseif ( $rows_per_page < 2 ) {
			$rows_per_page = 2;
		}

		return array(
			'date_from'                   => sanitize_text_field( (string) $request->get_param( 'date_from' ) ),
			'date_to'                     => sanitize_text_field( (string) $request->get_param( 'date_to' ) ),
			'user_ids'                    => $user_ids,
			'statuses'                    => $statuses,
			'payment_method'              => sanitize_text_field( (string) $request->get_param( 'payment_method' ) ),
			'skip_free'                   => rest_sanitize_boolean( $request->get_param( 'skip_free' ) ),
			'multiple_documents_per_page' => $multiple_documents_per_page,
			'rows_per_page'               => $rows_per_page,
		);
	}

	/**
	 * Prepare job data for REST responses.
	 *
	 * @param array<string, mixed>|null $job Job state.
	 * @return array<string, mixed>|null
	 */
	private function prepare_job_response( $job ) {
		if ( ! is_array( $job ) ) {
			return null;
		}

		$download_url = '';
		if ( 'completed' === ( $job['status'] ?? '' ) && ! empty( $job['zip_path'] ) ) {
			$download_url = add_query_arg(
				'_wpnonce',
				wp_create_nonce( 'wp_rest' ),
				rest_url( sprintf( 'wow-pdf-invoices-packing-slips/v1/bulk-export/%s/download', rawurlencode( (string) $job['job_id'] ) ) )
			);
		}

		return array(
			'jobId'       => (string) $job['job_id'],
			'docType'     => (string) $job['doc_type'],
			'status'      => (string) $job['status'],
			'total'       => (int) ( $job['total'] ?? 0 ),
			'processed'   => (int) ( $job['processed'] ?? 0 ),
			'failed'      => (int) ( $job['failed'] ?? 0 ),
			'generated'   => max( 0, (int) ( $job['processed'] ?? 0 ) - (int) ( $job['failed'] ?? 0 ) ),
			'errors'      => array_values( is_array( $job['errors'] ?? null ) ? $job['errors'] : array() ),
			'filters'     => is_array( $job['filters'] ?? null ) ? $job['filters'] : array(),
			'zipFilename' => (string) ( $job['zip_filename'] ?? '' ),
			'createdAt'   => (int) ( $job['created_at'] ?? 0 ),
			'completedAt' => (int) ( $job['completed_at'] ?? 0 ),
			'downloadUrl' => $download_url,
		);
	}

	/**
	 * Get an owned job or return an error.
	 *
	 * @param string $job_id Job ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private function get_owned_job_or_error( $job_id ) {
		$job_id = sanitize_key( (string) $job_id );
		$job    = self::get_job_state( $job_id );

		if ( empty( $job ) ) {
			return new WP_Error( 'bulk_export_not_found', __( 'Bulk export job not found.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 404 ) );
		}

		if ( ! $this->user_owns_job( $job ) ) {
			return new WP_Error( 'bulk_export_forbidden', __( 'You do not have permission to access this bulk export job.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 403 ) );
		}

		return $job;
	}

	/**
	 * Check whether the current user owns a job.
	 *
	 * @param array<string, mixed>|null $job Job state.
	 * @return bool
	 */
	private function user_owns_job( $job ) {
		return is_array( $job ) && (int) ( $job['user_id'] ?? 0 ) === get_current_user_id();
	}

	/**
	 * Get current job id from user meta.
	 *
	 * @return string
	 */
	private function get_current_job_id() {
		return sanitize_key( (string) get_user_meta( get_current_user_id(), self::USER_META_CURRENT_JOB, true ) );
	}

	/**
	 * Clear the current job id for the current user.
	 *
	 * @return void
	 */
	private function clear_current_job_id() {
		delete_user_meta( get_current_user_id(), self::USER_META_CURRENT_JOB );
	}

	/**
	 * Check whether a status represents an active job.
	 *
	 * @param string $status Status.
	 * @return bool
	 */
	private function is_active_status( $status ) {
		return in_array( $status, array( 'queued', 'pending', 'processing', 'cancelling' ), true );
	}

	/**
	 * Check whether an active job has no queued or running action.
	 *
	 * @param array<string, mixed>|null $job Job state.
	 * @return bool
	 */
	private function is_stale_active_job( $job ) {
		if ( ! is_array( $job ) || ! $this->is_active_status( $job['status'] ?? '' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return false;
		}

		$job_id = sanitize_key( (string) ( $job['job_id'] ?? '' ) );

		return '' !== $job_id && ! as_has_scheduled_action( self::ACTION_HOOK, array( $job_id ), self::ACTION_GROUP );
	}

	/**
	 * Check whether a status is terminal.
	 *
	 * @param string $status Status.
	 * @return bool
	 */
	private function is_terminal_status( $status ) {
		return in_array( $status, array( 'completed', 'failed', 'cancelled', 'expired' ), true );
	}

	/**
	 * Query matching order ids.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<int, int>
	 */
	private static function query_order_ids( array $filters ) {
		$args = array(
			'type'   => 'shop_order',
			'limit'  => -1,
			'return' => 'ids',
		);

		$date_from = isset( $filters['date_from'] ) ? trim( (string) $filters['date_from'] ) : '';
		$date_to   = isset( $filters['date_to'] ) ? trim( (string) $filters['date_to'] ) : '';

		if ( '' !== $date_from && '' !== $date_to ) {
			$args['date_created'] = $date_from . '...' . $date_to . ' 23:59:59';
		} elseif ( '' !== $date_from ) {
			$args['date_created'] = '>=' . $date_from;
		} elseif ( '' !== $date_to ) {
			$args['date_created'] = '<=' . $date_to . ' 23:59:59';
		}

		if ( ! empty( $filters['statuses'] ) ) {
			$args['status'] = array_values(
				array_filter(
					array_map(
						static function ( $status ) {
							$status = sanitize_text_field( (string) $status );
							return 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
						},
						(array) $filters['statuses']
					)
				)
			);
		}

		if ( ! empty( $filters['user_ids'] ) ) {
			$args['customer_id'] = array_values( array_map( 'absint', (array) $filters['user_ids'] ) );
		}

		if ( ! empty( $filters['payment_method'] ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args['meta_query'] = array(
				array(
					'key'   => '_payment_method',
					'value' => sanitize_text_field( (string) $filters['payment_method'] ),
				),
			);
		}

		$order_ids = wc_get_orders( $args );
		$order_ids = array_values( array_map( 'absint', is_array( $order_ids ) ? $order_ids : array() ) );

		if ( ! empty( $filters['skip_free'] ) ) {
			$order_ids = array_values(
				array_filter(
					$order_ids,
					static function ( $order_id ) {
						$order = wc_get_order( $order_id );
						return $order && (float) $order->get_total() > 0;
					}
				)
			);
		}

		return $order_ids;
	}

	/**
	 * Create the zip archive for generated files.
	 *
	 * @param array<string, mixed>             $job Job.
	 * @param array<int, array<string,string>> $documents Documents.
	 * @return array{zip_path:string,zip_filename:string}
	 * @throws \RuntimeException When the archive cannot be created.
	 */
	private static function create_zip_archive( array $job, array $documents ) {
		$export_dir = TempDirs::ensure_subdir( 'bulk-export' );
		if ( '' === $export_dir || ! wp_is_writable( $export_dir ) ) {
			throw new \RuntimeException( esc_html__( 'Cannot write to the temp directory.', 'wow-pdf-invoices-packing-slips' ) );
		}

		$zip_filename = self::build_zip_filename(
			(string) $job['doc_type'],
			(string) ( $job['filters']['date_from'] ?? '' ),
			(string) ( $job['filters']['date_to'] ?? '' )
		);
		$zip_path     = untrailingslashit( $export_dir ) . '/' . sanitize_file_name( $job['job_id'] . '-' . $zip_filename );

		$zip         = new \ZipArchive();
		$open_result = $zip->open( $zip_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );

		if ( true !== $open_result ) {
			throw new \RuntimeException( esc_html__( 'Could not create the ZIP archive.', 'wow-pdf-invoices-packing-slips' ) );
		}

		foreach ( $documents as $document ) {
			$zip->addFromString( $document['filename'], $document['bytes'] );
		}

		if ( ! $zip->close() ) {
			throw new \RuntimeException( esc_html__( 'Could not finalize the ZIP archive.', 'wow-pdf-invoices-packing-slips' ) );
		}

		return array(
			'zip_path'     => $zip_path,
			'zip_filename' => $zip_filename,
		);
	}

	/**
	 * Build the zip filename.
	 *
	 * @param string $doc_type Document type.
	 * @param string $date_from Date from.
	 * @param string $date_to Date to.
	 * @return string
	 */
	private static function build_zip_filename( $doc_type, $date_from, $date_to ) {
		$parts = array_filter(
			array(
				'bulk-export',
				sanitize_key( $doc_type ),
				$date_from ? preg_replace( '/[^0-9\-]/', '', $date_from ) : '',
				$date_to ? preg_replace( '/[^0-9\-]/', '', $date_to ) : '',
			)
		);

		return sanitize_file_name( implode( '-', $parts ) . '.zip' );
	}

	/**
	 * Check whether a bulk export should create a combined PDF.
	 *
	 * @param array<string, mixed> $job Job.
	 * @return bool
	 */
	private static function should_combine_documents( array $job ) {
		return ! empty( $job['filters']['multiple_documents_per_page'] ) && self::get_rows_per_page( $job ) > 1;
	}

	/**
	 * Get normalized document count per row for a bulk export job.
	 *
	 * @param array<string, mixed> $job Job.
	 * @return int
	 */
	private static function get_rows_per_page( array $job ) {
		$rows_per_page = max( 1, min( 10, absint( $job['filters']['rows_per_page'] ?? 1 ) ) );

		if ( empty( $job['filters']['multiple_documents_per_page'] ) ) {
			return 1;
		}

		return max( 2, $rows_per_page );
	}

	/**
	 * Build the combined PDF filename.
	 *
	 * @param array<string, mixed> $job Job.
	 * @return string
	 */
	private static function build_combined_pdf_filename( array $job ) {
		$filters = is_array( $job['filters'] ?? null ) ? $job['filters'] : array();
		$parts   = array_filter(
			array(
				'bulk-export',
				sanitize_key( (string) ( $job['doc_type'] ?? '' ) ),
				! empty( $filters['date_from'] ) ? preg_replace( '/[^0-9\-]/', '', (string) $filters['date_from'] ) : '',
				! empty( $filters['date_to'] ) ? preg_replace( '/[^0-9\-]/', '', (string) $filters['date_to'] ) : '',
				'combined',
			)
		);

		return sanitize_file_name( implode( '-', $parts ) . '.pdf' );
	}

	/**
	 * Stream the zip archive to the browser.
	 *
	 * @param string $zip_path File path.
	 * @param string $filename Download filename.
	 * @return void
	 */
	private function stream_zip_file( $zip_path, $filename ) {
		if ( headers_sent() ) {
			return;
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . filesize( $zip_path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $zip_path );
		exit;
	}

	/**
	 * Reset a stored job and remove related artifacts.
	 *
	 * @param array<string, mixed> $job Job state.
	 * @return void
	 */
	private static function reset_job_state( array $job ) {
		$job_id = sanitize_key( (string) ( $job['job_id'] ?? '' ) );
		if ( '' === $job_id ) {
			return;
		}

		if ( function_exists( 'as_unschedule_action' ) ) {
			as_unschedule_action( self::ACTION_HOOK, array( $job_id ), self::ACTION_GROUP );
		}

		$zip_path = isset( $job['zip_path'] ) ? (string) $job['zip_path'] : '';
		if ( '' !== $zip_path && file_exists( $zip_path ) ) {
			wp_delete_file( $zip_path );
		}

		self::clear_current_job_id_for_user( (int) ( $job['user_id'] ?? 0 ), $job_id );
		self::delete_job_state( $job_id );
	}

	/**
	 * Resolve a unique filename within the zip.
	 *
	 * @param string             $filename Filename.
	 * @param array<string, int> &$filename_count Filename counts.
	 * @return string
	 */
	private static function resolve_unique_filename( $filename, array &$filename_count ) {
		$filename = sanitize_file_name( $filename );
		if ( ! isset( $filename_count[ $filename ] ) ) {
			$filename_count[ $filename ] = 1;
			return $filename;
		}

		++$filename_count[ $filename ];
		$path_info = pathinfo( $filename );
		$base_name = isset( $path_info['filename'] ) ? (string) $path_info['filename'] : $filename;
		$extension = isset( $path_info['extension'] ) ? (string) $path_info['extension'] : '';

		return $base_name . '-' . $filename_count[ $filename ] . ( $extension ? '.' . $extension : '' );
	}

	/**
	 * Get the option key for a job.
	 *
	 * @param string $job_id Job ID.
	 * @return string
	 */
	private static function job_option_key( $job_id ) {
		return self::OPTION_PREFIX . sanitize_key( (string) $job_id );
	}

	/**
	 * Get the cancel option key for a job.
	 *
	 * @param string $job_id Job ID.
	 * @return string
	 */
	private static function cancel_option_key( $job_id ) {
		return self::OPTION_PREFIX . sanitize_key( (string) $job_id ) . '_cancel';
	}

	/**
	 * Mark a job as cancelled.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	private static function set_cancelled( $job_id ) {
		update_option( self::cancel_option_key( $job_id ), 1, false );
	}

	/**
	 * Clear the saved current job id for a specific user when it matches the job.
	 *
	 * @param int    $user_id User ID.
	 * @param string $job_id Job ID.
	 * @return void
	 */
	private static function clear_current_job_id_for_user( $user_id, $job_id ) {
		$user_id = absint( $user_id );
		$job_id  = sanitize_key( (string) $job_id );

		if ( ! $user_id || '' === $job_id ) {
			return;
		}

		$current_job_id = sanitize_key( (string) get_user_meta( $user_id, self::USER_META_CURRENT_JOB, true ) );
		if ( $job_id !== $current_job_id ) {
			return;
		}

		delete_user_meta( $user_id, self::USER_META_CURRENT_JOB );
	}

	/**
	 * Check whether a job has a cancel flag.
	 *
	 * @param string $job_id Job ID.
	 * @return bool
	 */
	private static function is_cancel_requested( $job_id ) {
		return '1' === (string) get_option( self::cancel_option_key( $job_id ), '0' );
	}
}
