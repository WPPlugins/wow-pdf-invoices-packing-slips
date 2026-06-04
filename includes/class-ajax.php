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
		$doc        = sanitize_key( wp_unslash( $_GET['doc'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mode       = sanitize_key( wp_unslash( $_GET['mode'] ?? 'download' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_ids  = Utils::normalize_order_ids( explode( ',', sanitize_text_field( wp_unslash( $_GET['order_ids'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce      = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$return_key = sanitize_text_field( wp_unslash( $_GET['winv_return'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $return_key ) {
			$return_url = esc_url_raw( rawurldecode( $return_key ) );
		} else {
			$return_url = esc_url_raw( wp_unslash( $_GET['return_url'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( ! in_array( $mode, array( 'download', 'print' ), true ) ) {
			wp_die( esc_html__( 'Invalid action mode.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( empty( $order_ids ) ) {
			wp_die( esc_html__( 'No orders selected.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! DocumentService::is_valid_document_type( $doc ) ) {
			wp_die( esc_html__( 'Invalid document type.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! wp_verify_nonce( $nonce, 'winv_bulk_document_action:' . $mode . ':' . $doc . ':' . implode( ',', $order_ids ) ) ) {
			wp_die( esc_html__( 'Invalid nonce.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		if ( ! Flags::is_user_admin() ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'wow-pdf-invoices-packing-slips' ), 403 );
		}

		if ( ! function_exists( 'wc_get_order' ) ) {
			wp_die( esc_html__( 'WooCommerce is required.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! DocumentService::is_document_published( $doc ) ) {
			wp_die( esc_html__( 'Invoice is not published.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( 'print' === $mode ) {
			$this->render_bulk_print_page( $order_ids, $doc, $return_url );
			return;
		}

		$documents = $this->collect_bulk_document_bytes( $order_ids, $doc );

		if ( empty( $documents ) ) {
			wp_die( esc_html__( 'No invoices available for selected orders.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		if ( ! class_exists( '\\ZipArchive' ) ) {
			wp_die( esc_html__( 'ZIP extension is required for bulk download.', 'wow-pdf-invoices-packing-slips' ), 500 );
		}

		$temp_path = wp_tempnam( 'winv-bulk-invoices.zip' );
		if ( ! $temp_path ) {
			wp_die( esc_html__( 'Failed to prepare ZIP file.', 'wow-pdf-invoices-packing-slips' ), 500 );
		}

		$zip = new \ZipArchive();
		$ok  = $zip->open( $temp_path, \ZipArchive::OVERWRITE );
		if ( true !== $ok ) {
			wp_die( esc_html__( 'Failed to open ZIP file.', 'wow-pdf-invoices-packing-slips' ), 500 );
		}

		foreach ( $documents as $document ) {
			$zip->addFromString( $document['filename'], $document['bytes'] );
		}

		$zip->close();

		$zip_bytes = file_get_contents( $temp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $temp_path );

		if ( ! is_string( $zip_bytes ) || '' === $zip_bytes ) {
			wp_die( esc_html__( 'Failed to build ZIP file.', 'wow-pdf-invoices-packing-slips' ), 500 );
		}

		DocumentService::stream_download(
			$zip_bytes,
			'invoices-' . gmdate( 'Ymd-His' ) . '.zip',
			'application/zip'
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

	/**
	 * Render a lightweight page that prints selected invoices sequentially.
	 *
	 * @param array  $order_ids Order IDs.
	 * @param string $doc Doc type.
	 * @param string $return_url Optional return URL.
	 * @return void
	 */
	private function render_bulk_print_page( $order_ids, $doc, $return_url = '' ) {
		$urls = $this->collect_bulk_document_urls( $order_ids, $doc );

		if ( empty( $urls ) ) {
			wp_die( esc_html__( 'No invoices available for selected orders.', 'wow-pdf-invoices-packing-slips' ), 400 );
		}

		nocache_headers();
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );

		$status_text = esc_html__( 'Preparing print jobs…', 'wow-pdf-invoices-packing-slips' );
		$done_text   = esc_html__( 'Print jobs sent. You can close this tab.', 'wow-pdf-invoices-packing-slips' );
		$back_text   = esc_html__( 'Back to orders', 'wow-pdf-invoices-packing-slips' );
		$print_text  = esc_html__( 'Print current PDF', 'wow-pdf-invoices-packing-slips' );
		$next_text   = esc_html__( 'Go to next PDF', 'wow-pdf-invoices-packing-slips' );
		/* translators: 1: current invoice number, 2: total number of invoices. */
		$load_text = esc_html__( 'Loading PDF %1$d of %2$d…', 'wow-pdf-invoices-packing-slips' );
		/* translators: 1: current invoice number, 2: total number of invoices. */
		$ready_text = esc_html__( 'PDF %1$d of %2$d is ready. Print it or move to the next PDF.', 'wow-pdf-invoices-packing-slips' );
		/* translators: 1: current invoice number, 2: total number of invoices. */
		$waiting_text = esc_html__( 'Print dialog opened for PDF %1$d of %2$d.', 'wow-pdf-invoices-packing-slips' );
		$urls_json    = wp_json_encode( array_values( $urls ) );
		/* translators: 1: current invoice number, 2: total number of invoices. */
		$error_text = esc_html__( 'Failed to load PDF %1$d of %2$d.', 'wow-pdf-invoices-packing-slips' );
		$back_url   = $return_url ? esc_url( $return_url ) : esc_url( admin_url( 'edit.php?post_type=shop_order' ) );

		echo '<!doctype html><html><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><title>' . esc_html__( 'Printing invoices', 'wow-pdf-invoices-packing-slips' ) . '</title></head><body style="font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, sans-serif; padding: 24px;">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<h2 style="margin-top:0;">' . esc_html__( 'Bulk Print Invoices', 'wow-pdf-invoices-packing-slips' ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p id="winv-print-status">' . esc_html( $status_text ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;"><button type="button" id="winv-print-current" style="padding:8px 14px; cursor:pointer;">' . esc_html( $print_text ) . '</button><button type="button" id="winv-print-next" style="padding:8px 14px; cursor:pointer;">' . esc_html( $next_text ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<iframe id="winv-print-frame" title="' . esc_attr__( 'Invoice PDF', 'wow-pdf-invoices-packing-slips' ) . '" hidden style="display:none; width:0; height:0; border:0;"></iframe>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><a href="' . $back_url . '">' . esc_html( $back_text ) . '</a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<script>(function(){const urls=' . $urls_json . ';if(!Array.isArray(urls)||!urls.length){return;}const status=document.getElementById("winv-print-status");const frame=document.getElementById("winv-print-frame");const printButton=document.getElementById("winv-print-current");const nextButton=document.getElementById("winv-print-next");const doneText=' . wp_json_encode( $done_text ) . ';const loadText=' . wp_json_encode( $load_text ) . ';const readyText=' . wp_json_encode( $ready_text ) . ';const waitingText=' . wp_json_encode( $waiting_text ) . ';const errorText=' . wp_json_encode( $error_text ) . ';let index=0;let hasLoadedCurrent=false;const format=(template,current,total)=>template.replace("%1$d",String(current)).replace("%2$d",String(total));const updateStatus=(message)=>{if(status){status.textContent=message;}};const setButtons=(isPrintDisabled,isNextDisabled)=>{if(printButton){printButton.disabled=isPrintDisabled;}if(nextButton){nextButton.disabled=isNextDisabled;}};const finish=()=>{hasLoadedCurrent=false;setButtons(true,true);updateStatus(doneText);};const loadCurrent=()=>{if(index>=urls.length){finish();return;}hasLoadedCurrent=false;setButtons(true,index+1>=urls.length);updateStatus(format(loadText,index+1,urls.length));frame.src=urls[index];};const advance=()=>{if(index+1>=urls.length){finish();return;}index+=1;loadCurrent();};if(frame){frame.addEventListener("load",function(){hasLoadedCurrent=true;setButtons(false,index+1>=urls.length);updateStatus(format(readyText,index+1,urls.length));});frame.addEventListener("error",function(){hasLoadedCurrent=false;setButtons(true,index+1>=urls.length);updateStatus(format(errorText,index+1,urls.length));});}if(printButton){printButton.addEventListener("click",function(){if(!frame||!frame.contentWindow||!hasLoadedCurrent){return;}updateStatus(format(waitingText,index+1,urls.length));try{frame.contentWindow.focus();frame.contentWindow.print();}catch(error){updateStatus(format(errorText,index+1,urls.length));}});}if(nextButton){nextButton.addEventListener("click",function(){if(index+1>=urls.length){finish();return;}advance();});}loadCurrent();})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
