<?php // phpcs:ignore
/**
 * Ajax handlers
 *
 * @package WINV\Includes
 */

namespace WINV\Includes;

use WINV\Includes\Documents\BulkExportPdfCombiner;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\DocumentVerification;
use WINV\Includes\Filesystem\TempDirs;
use WINV\Includes\Filesystem\PrivateStorageException;
use WINV\Includes\Frontend\CustomerDocumentAccess;
use WINV\Includes\Utils\Flags;
use WINV\Includes\Utils\OrderHelper;
use WINV\Includes\Utils\Sanitizer;
use WINV\Includes\Utils\BuilderValidator;
use WINV\Includes\Utils\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Ajax handlers
 */
final class Ajax {

	/**
	 * Setup.
	 */
	public function __construct() {

		// AJAX: Download document.
		add_action( 'admin_post_winv_download_document', array( $this, 'handle_download' ) );
		add_action( 'admin_post_nopriv_winv_download_document', array( $this, 'handle_download' ) );
		add_action( 'wp_ajax_winv_download_document_qr', array( $this, 'handle_qr_download' ) );
		add_action( 'wp_ajax_nopriv_winv_download_document_qr', array( $this, 'handle_qr_download' ) );
		add_action( 'admin_post_winv_preview_document', array( $this, 'handle_preview' ) );

		// AJAX: Reset document.
		add_action( 'wp_ajax_winv_regenerate_document', array( $this, 'handle_regenerate' ) );
		add_action( 'wp_ajax_nopriv_winv_regenerate_document', array( $this, 'handle_regenerate' ) );

		// Bulk order-list actions: Download/print invoices.
		add_action( 'admin_post_winv_bulk_document_action', array( $this, 'handle_bulk_document_action' ) );
		add_action( 'admin_post_winv_bulk_print_document', array( $this, 'handle_bulk_print_document_action' ) );
		add_action( 'admin_post_winv_bulk_print_combined_document', array( $this, 'handle_bulk_print_combined_document' ) );
	}

	/**
	 * Handle document regeneration.
	 */
	public function handle_regenerate() {
		$doc      = sanitize_key( wp_unslash( $_GET['doc'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_id = absint( wp_unslash( $_GET['order_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce    = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( empty( $order_id ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid Order ID.', 'wow-pdf-invoices-packing-slips' ) ), 400 );
		}

		if ( ! DocumentService::is_valid_document_type( $doc ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid Doc Type.', 'wow-pdf-invoices-packing-slips' ) ), 400 );
		}

		if ( ! wp_verify_nonce( $nonce, 'winv_regenerate_document:' . $order_id . ':' . $doc ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid nonce.', 'wow-pdf-invoices-packing-slips' ) ), 403 );
		}

		if ( ! Flags::is_user_admin() ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to regenerate this order.', 'wow-pdf-invoices-packing-slips' ) ), 403 );
		}

		if ( ! function_exists( 'wc_get_order' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'WooCommerce is required.', 'wow-pdf-invoices-packing-slips' ) ), 400 );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Order not found.', 'wow-pdf-invoices-packing-slips' ) ), 404 );
		}

		$res = DocumentService::clear_document_settings_snapshot( $doc, $order_id );

		wp_send_json(
			array(
				'success' => $res,
				'data'    => array(
					'message' => $res ? esc_html__( 'Document regeneration successfully.', 'wow-pdf-invoices-packing-slips' ) : esc_html__( 'Failed to regenerate document.', 'wow-pdf-invoices-packing-slips' ),
				),
			)
		);
	}


	/**
	 * Handle document download.
	 */
	public function handle_download() {
		$doc      = sanitize_key( wp_unslash( $_GET['doc'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_id = absint( wp_unslash( $_GET['order_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce    = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$inline   = ! empty( $_GET['inline'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $order_id || ! DocumentService::is_valid_document_type( $doc ) ) {
			wp_die( esc_html__( 'Invalid request.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! wp_verify_nonce( $nonce, 'winv_download_document:' . $order_id . ':' . $doc ) ) {
			wp_die( esc_html__( 'Invalid nonce.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		$order = OrderHelper::get_order( $order_id );

		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'wow-pdf-invoices-packing-slips' ), 404 );
		}

		if ( ! $this->can_access_order( $order ) ) {
			wp_die( esc_html__( 'You do not have permission to access this order.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}
		if ( DocumentService::is_removed( $order, $doc ) ) {
			wp_die( esc_html__( 'This document has been deleted.', 'wow-pdf-invoices-packing-slips' ), '', array( 'response' => 404 ) );
		}

		if ( ! Flags::is_user_admin() && (
			! CustomerDocumentAccess::is_customer_download_allowed( $doc, $order ) ||
			DocumentService::should_skip_document( $order, $doc )
		) ) {
			wp_die( esc_html__( 'This document is not available for download.', 'wow-pdf-invoices-packing-slips' ), '', array( 'response' => 403 ) );
		}

		if ( 'cn' === $doc && DocumentService::should_skip_order_for_document( $order, $doc ) ) {
			wp_die( esc_html__( 'This order has no refund, so a credit note is not available.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		$this->render_and_stream_document( $order_id, $doc, array(), $inline );
	}

	/**
	 * Handle HMAC-signed public document downloads used by QR codes.
	 *
	 * @return void
	 */
	public function handle_qr_download() {
		$doc      = sanitize_key( wp_unslash( $_GET['doc'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_id = absint( wp_unslash( $_GET['order_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$hash     = sanitize_text_field( wp_unslash( $_GET['hash'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $order_id || ! DocumentService::is_valid_document_type( $doc ) ) {
			wp_die( esc_html__( 'Invalid request.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! DocumentVerification::verify_document_token( $order_id, $doc, $hash ) ) {
			wp_die( esc_html__( 'Invalid download hash.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		$order = OrderHelper::get_order( $order_id );

		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'wow-pdf-invoices-packing-slips' ), 404 );
		}

		if ( DocumentService::should_skip_document( $order, $doc ) ) {
			wp_die( esc_html__( 'This document is not available for download.', 'wow-pdf-invoices-packing-slips' ), '', array( 'response' => 403 ) );
		}

		$this->render_and_stream_document( $order_id, $doc );
	}

	/**
	 * Handle builder preview PDF request.
	 *
	 * @return void
	 */
	public function handle_preview() {
		$doc      = sanitize_key( wp_unslash( $_POST['doc'] ?? '' ) );
		$order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
		$nonce    = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if ( ! wp_verify_nonce( $nonce, 'winv_preview_document' ) ) {
			wp_die( esc_html__( 'Invalid nonce.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		if ( ! DocumentService::is_valid_document_type( $doc ) ) {
			wp_die( esc_html__( 'Invalid document type.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! Flags::is_user_admin() ) {
			wp_die( esc_html__( 'You do not have permission to preview this document.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		if ( ! $order_id ) {
			$order = OrderHelper::get_latest_order();
			if ( ! $order ) {
				wp_die( esc_html__( 'No order found for preview.', 'wow-pdf-invoices-packing-slips' ), 404 );
			}

			$order_id = (int) $order->get_id();
		}

		$order = OrderHelper::get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'wow-pdf-invoices-packing-slips' ), 404 );
		}

		$builder_data_json = wp_unslash( $_POST['builder_data'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw JSON string; decoded then sanitized via Sanitizer below.

		$builder_data = json_decode( (string) $builder_data_json, true );
		if ( ! is_array( $builder_data ) ) {
			wp_die( esc_html__( 'Invalid builder data.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		$valid = BuilderValidator::validate_preview( $builder_data, $doc );
		if ( is_wp_error( $valid ) ) {
			wp_die( esc_html( $valid->get_error_message() ), 400 );
		}

		$builder_data = BuilderValidator::without_unknown_document_fields( $builder_data );
		$builder_data = Sanitizer::sanitize_document_data( $builder_data, $doc );

		$notice = DocumentService::invoice_preview_notice( $order, $doc, $builder_data );
		if ( '' !== $notice ) {
			wp_die( esc_html( $notice ), esc_html__( 'The selected order can’t be invoiced.', 'wow-pdf-invoices-packing-slips' ), array( 'response' => 422 ) );
		}

		Flags::mark_current_req_as_preview();

		$this->render_and_stream_document( $order_id, $doc, $builder_data, true );
	}

	/**
	 * Render a document and stream it to the browser.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $doc Document type.
	 * @param array  $preview_data Optional preview-only builder data.
	 * @param bool   $show_inline Show document inline.
	 * @return void
	 */
	private function render_and_stream_document( $order_id, $doc, $preview_data = array(), $show_inline = false ) {
		$is_preview = ! empty( $preview_data );
		$message    = $is_preview
			? esc_html__( 'Failed to generate document preview.', 'wow-pdf-invoices-packing-slips' )
			: esc_html__( 'Document engine not available.', 'wow-pdf-invoices-packing-slips' );

		try {
			$result = $is_preview
				? DocumentService::render_preview_document_for_order( $order_id, $doc, $preview_data )
				: DocumentService::render_document_for_order( $order_id, $doc );
		} catch ( PrivateStorageException $error ) {
			wp_die( esc_html( $error->getMessage() ), '', array( 'response' => 503 ) );
		}

		if ( ! $result || '' === $result['bytes'] ) {
			wp_die( esc_html( $message ), 500 );
		}

		if ( ! $is_preview && ! headers_sent() ) {
			\WINV\Includes\Mcp\OrderDocuments::delivered( $order_id, $doc );
		}
		DocumentService::stream_download(
			$result['bytes'],
			$result['filename'],
			$result['mime'] ?? 'application/pdf',
			$show_inline,
		);
	}


	/**
	 * Check if current visitor can access order.
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	private function can_access_order( $order ) {
		if ( Flags::is_user_admin() ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			return false;
		}

		$user_id = (int) get_current_user_id();
		return $user_id > 0 && (int) $order->get_user_id() === $user_id;
	}

	/**
	 * Handle bulk document action endpoint.
	 *
	 * @return void
	 */
	public function handle_bulk_document_action() {
		$doc       = sanitize_key( wp_unslash( $_GET['doc'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mode      = sanitize_key( wp_unslash( $_GET['mode'] ?? 'download' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_ids = Utils::normalize_order_ids( explode( ',', sanitize_text_field( wp_unslash( $_GET['order_ids'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce     = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$send_error = static function ( $message, $status_code ) {
			wp_die(
				esc_html( (string) $message ),
				'',
				array( 'response' => (int) $status_code )
			);
		};

		if ( 'download' !== $mode ) {
			$send_error( esc_html__( 'Invalid action mode.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( empty( $order_ids ) ) {
			$send_error( esc_html__( 'No orders selected.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! DocumentService::is_valid_document_type( $doc ) ) {
			$send_error( esc_html__( 'Invalid document type.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! wp_verify_nonce( $nonce, 'winv_bulk_document_action:' . $mode . ':' . $doc . ':' . implode( ',', $order_ids ) ) ) {
			$send_error( esc_html__( 'Invalid nonce.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		if ( ! Flags::is_user_admin() ) {
			$send_error( esc_html__( 'You do not have permission to perform this action.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		if ( ! function_exists( 'wc_get_order' ) ) {
			$send_error( esc_html__( 'WooCommerce is required.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! DocumentService::is_document_published( $doc ) ) {
			$send_error( esc_html__( 'Invoice is not published.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		$documents = $this->collect_bulk_document_bytes( $order_ids, $doc );

		if ( empty( $documents ) ) {
			$send_error( esc_html__( 'No invoices available for selected orders.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! class_exists( '\\ZipArchive' ) ) {
			$send_error( esc_html__( 'ZIP extension is required for bulk download.', 'wow-pdf-invoices-packing-slips' ), 500 );
		}

		$temp_path = wp_tempnam( 'winv-bulk-invoices.zip' );
		if ( ! $temp_path ) {
			$send_error( esc_html__( 'Failed to prepare ZIP file.', 'wow-pdf-invoices-packing-slips' ), 500 );
		}

		$zip = new \ZipArchive();
		$ok  = $zip->open( $temp_path, \ZipArchive::OVERWRITE );
		if ( true !== $ok ) {
			$send_error( esc_html__( 'Failed to open ZIP file.', 'wow-pdf-invoices-packing-slips' ), 500 );
		}

		foreach ( $documents as $document ) {
			$zip->addFromString( $document['filename'], $document['bytes'] );
		}

		$zip->close();

		$zip_bytes = file_get_contents( $temp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $temp_path );

		if ( ! is_string( $zip_bytes ) || '' === $zip_bytes ) {
			$send_error( esc_html__( 'Failed to build ZIP file.', 'wow-pdf-invoices-packing-slips' ), 500 );
		}

		DocumentService::stream_download(
			$zip_bytes,
			'invoices-' . gmdate( 'Ymd-His' ) . '.zip',
			'application/zip'
		);
	}

	/**
	 * Handle bulk print action endpoint.
	 *
	 * @return void
	 */
	public function handle_bulk_print_document_action() {
		$doc       = sanitize_key( wp_unslash( $_GET['doc'] ?? 'inv' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_ids = Utils::normalize_order_ids( explode( ',', sanitize_text_field( wp_unslash( $_GET['order_ids'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce     = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$options   = $this->sanitize_document_packing_options(
			sanitize_text_field( wp_unslash( $_GET['multiple_documents_per_page'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			absint( wp_unslash( $_GET['rows_per_page'] ?? 1 ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);

		if ( empty( $order_ids ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No orders selected.', 'wow-pdf-invoices-packing-slips' ) ), 400 );
		}

		if ( ! DocumentService::is_valid_document_type( $doc ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid document type.', 'wow-pdf-invoices-packing-slips' ) ), 400 );
		}

		if ( ! wp_verify_nonce( $nonce, 'winv_bulk_print_document:' . $doc ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid nonce.', 'wow-pdf-invoices-packing-slips' ) ), 403 );
		}

		if ( ! Flags::is_user_admin() ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'wow-pdf-invoices-packing-slips' ) ), 403 );
		}

		if ( ! function_exists( 'wc_get_order' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'WooCommerce is required.', 'wow-pdf-invoices-packing-slips' ) ), 400 );
		}

		if ( ! DocumentService::is_document_published( $doc ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invoice is not published.', 'wow-pdf-invoices-packing-slips' ) ), 400 );
		}

		try {
			if ( ! empty( $options['multiple_documents_per_page'] ) ) {
				$urls = $this->collect_combined_bulk_print_urls( $order_ids, $doc, (int) $options['rows_per_page'] );
			} else {
				$urls = $this->collect_bulk_document_urls( $order_ids, $doc );
			}
		} catch ( \Throwable $exception ) {
			wp_send_json_error( array( 'message' => $exception->getMessage() ), $exception instanceof PrivateStorageException ? 503 : 500 );
		}

		if ( empty( $urls ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No invoices available for selected orders.', 'wow-pdf-invoices-packing-slips' ) ), 400 );
		}

		wp_send_json_success(
			array(
				'mode'  => 'print',
				'doc'   => $doc,
				'total' => count( $urls ),
				'urls'  => array_values( $urls ),
			)
		);
	}

	/**
	 * Handle a signed combined bulk print PDF request.
	 *
	 * @return void
	 */
	public function handle_bulk_print_combined_document() {
		$token = sanitize_key( wp_unslash( $_GET['token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $token || ! wp_verify_nonce( $nonce, 'winv_bulk_print_combined_document:' . $token ) ) {
			wp_die( esc_html__( 'Invalid nonce.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		if ( ! Flags::is_user_admin() ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		$payload = get_transient( $this->combined_print_transient_key( $token ) );
		if ( ! is_array( $payload ) || (int) ( $payload['user_id'] ?? 0 ) !== get_current_user_id() ) {
			wp_die( esc_html__( 'Combined print document not found.', 'wow-pdf-invoices-packing-slips' ), 404 );
		}

		$path     = isset( $payload['path'] ) ? (string) $payload['path'] : '';
		$filename = isset( $payload['filename'] ) ? (string) $payload['filename'] : 'combined-invoices.pdf';
		try {
			$base_dir = untrailingslashit( TempDirs::ensure_subdir( 'bulk-export' ) ) . '/';
		} catch ( PrivateStorageException $error ) {
			wp_die( esc_html( $error->getMessage() ), '', array( 'response' => 503 ) );
		}
		$resolved_path = realpath( $path );
		$path          = false === $resolved_path ? '' : wp_normalize_path( $resolved_path );

		if ( '' === $path || 0 !== strpos( $path, $base_dir ) || ! TempDirs::cache_exists( $path ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
			delete_transient( $this->combined_print_transient_key( $token ) );
			wp_die( esc_html__( 'Combined print document not found.', 'wow-pdf-invoices-packing-slips' ), 404 );
		}

		if ( headers_sent() ) {
			return;
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );

		wp_delete_file( $path );
		delete_transient( $this->combined_print_transient_key( $token ) );
		exit;
	}

	/**
	 * Collect generated PDF bytes for selected orders.
	 *
	 * @param array  $order_ids Order IDs.
	 * @param string $doc Doc type.
	 * @return array<int,array{filename:string,bytes:string}>
	 */
	private function collect_bulk_document_bytes( $order_ids, $doc ) {
		$docs       = array();
		$seen_names = array();

		foreach ( Utils::normalize_order_ids( $order_ids ) as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}

			if ( DocumentService::should_skip_order_for_document( $order, $doc ) ) {
				continue;
			}

			$result = DocumentService::render_document_for_order( $order_id, $doc );
			if ( ! $result || '' === (string) $result['bytes'] ) {
				continue;
			}

			$filename = sanitize_file_name( (string) $result['filename'] );
			if ( '' === $filename ) {
				$filename = 'document-' . $order_id . '.' . DocumentService::get_document_file_extension( $doc );
			}

			if ( isset( $seen_names[ $filename ] ) ) {
				$ext      = pathinfo( $filename, PATHINFO_EXTENSION );
				$base     = '' !== $ext ? substr( $filename, 0, - strlen( $ext ) - 1 ) : $filename;
				$filename = $base . '-' . $order_id . ( '' !== $ext ? '.' . $ext : '' );
			}

			$seen_names[ $filename ] = true;
			$docs[]                  = array(
				'filename' => $filename,
				'bytes'    => $result['bytes'],
			);
		}

		return $docs;
	}

	/**
	 * Collect per-order signed document URLs.
	 *
	 * @param array  $order_ids Order IDs.
	 * @param string $doc Doc type.
	 * @return array<int,string>
	 */
	private function collect_bulk_document_urls( $order_ids, $doc ) {
		$urls = array();

		foreach ( Utils::normalize_order_ids( $order_ids ) as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}

			if ( DocumentService::should_skip_order_for_document( $order, $doc ) ) {
				continue;
			}

			$url = Utils::build_doc_download_url( $order_id, $doc, 'download', true );
			if ( $url ) {
				$urls[] = $url;
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Collect a signed combined PDF URL for bulk print.
	 *
	 * @param array  $order_ids Order IDs.
	 * @param string $doc Doc type.
	 * @param int    $rows_per_page Documents per row.
	 * @return array<int,string>
	 */
	private function collect_combined_bulk_print_urls( $order_ids, $doc, $rows_per_page ) {
		$documents = $this->collect_bulk_document_bytes( $order_ids, $doc );

		if ( empty( $documents ) ) {
			return array();
		}

		$token    = sanitize_key( wp_generate_password( 32, false, false ) );
		$filename = sanitize_file_name( 'bulk-print-' . $doc . '-' . gmdate( 'Ymd-His' ) . '-combined.pdf' );
		$bytes    = BulkExportPdfCombiner::combine(
			$documents,
			array(
				'doc_type'      => $doc,
				'rows_per_page' => $rows_per_page,
				'job_id'        => 'print-' . $token,
			)
		);

		if ( '' === $bytes ) {
			return array();
		}

		$dir  = TempDirs::ensure_subdir( 'bulk-export' );
		$path = untrailingslashit( $dir ) . '/' . sanitize_file_name( $token . '-' . $filename );

		TempDirs::write_cache( $path, $bytes );

		set_transient(
			$this->combined_print_transient_key( $token ),
			array(
				'path'     => $path,
				'filename' => $filename,
				'user_id'  => get_current_user_id(),
			),
			HOUR_IN_SECONDS
		);

		return array(
			add_query_arg(
				array(
					'action'   => 'winv_bulk_print_combined_document',
					'token'    => $token,
					'_wpnonce' => wp_create_nonce( 'winv_bulk_print_combined_document:' . $token ),
				),
				admin_url( 'admin-post.php' )
			),
		);
	}

	/**
	 * Sanitize document packing options.
	 *
	 * @param mixed $multiple_documents_per_page Multiple documents flag.
	 * @param mixed $rows_per_page Documents per row.
	 * @return array{multiple_documents_per_page:bool,rows_per_page:int}
	 */
	private function sanitize_document_packing_options( $multiple_documents_per_page, $rows_per_page ) {
		$multiple_documents_per_page = rest_sanitize_boolean( $multiple_documents_per_page );
		$rows_per_page               = max( 1, min( 10, absint( $rows_per_page ) ) );

		if ( ! $multiple_documents_per_page ) {
			$rows_per_page = 1;
		} elseif ( $rows_per_page < 2 ) {
			$rows_per_page = 2;
		}

		return array(
			'multiple_documents_per_page' => $multiple_documents_per_page,
			'rows_per_page'               => $rows_per_page,
		);
	}

	/**
	 * Build combined print transient key.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private function combined_print_transient_key( $token ) {
		return 'winv_bulk_print_combined_' . sanitize_key( $token );
	}
}
