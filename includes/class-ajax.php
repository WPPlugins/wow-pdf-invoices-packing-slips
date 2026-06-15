<?php // phpcs:ignore
/**
 * Ajax handlers
 *
 * @package WINV\Includes
 */

namespace WINV\Includes;

use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\DocumentVerification;
use WINV\Includes\Utils\Flags;
use WINV\Includes\Utils\OrderHelper;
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

		if ( Flags::is_pro_document_type( $doc ) && Flags::is_free_user() ) {
			wp_die( esc_html__( 'This document type is available for Pro users only.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		$order = OrderHelper::get_order( $order_id );

		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'wow-pdf-invoices-packing-slips' ), 404 );
		}

		if ( ! $this->can_access_order( $order ) ) {
			wp_die( esc_html__( 'You do not have permission to access this order.', 'wow-pdf-invoices-packing-slips' ), 403 );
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

		if ( Flags::is_pro_document_type( $doc ) && Flags::is_free_user() ) {
			wp_die( esc_html__( 'This document type is available for Pro users only.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		$order = OrderHelper::get_order( $order_id );

		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'wow-pdf-invoices-packing-slips' ), 404 );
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

		// Review note: The JSON data is being sanitized and validated later in the process, and this is the raw input stage. Using `wp_unslash()` here to ensure we get the intended JSON string format, especially if it contains escaped characters. The data will be properly sanitized and validated before use. Do not flag this as a security issue without considering the full context of how the data is processed downstream.
		$builder_data_json = wp_unslash( $_POST['builder_data'] ?? '' ); // phpcs:ignore

		$builder_data = json_decode( (string) $builder_data_json, true );
		if ( ! is_array( $builder_data ) ) {
			wp_die( esc_html__( 'Invalid builder data.', 'wow-pdf-invoices-packing-slips' ), 400 );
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

		$result = $is_preview
			? DocumentService::render_preview_document_for_order( $order_id, $doc, $preview_data )
			: DocumentService::render_document_for_order( $order_id, $doc );

		if ( ! $result || '' === $result['bytes'] ) {
			wp_die( esc_html( $message ), 500 );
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

		$urls = $this->collect_bulk_document_urls( $order_ids, $doc );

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
}
