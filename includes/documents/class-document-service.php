<?php // phpcs:ignore
/**
 * Document service.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use WC_Order;
use WC_Order_Refund;
use WINV\Includes\DB;
use WINV\Includes\Documents\Abstracts\Document;
use WINV\Includes\Documents\Abstracts\EmailAttachableDocument;
use WINV\Includes\Documents\Abstracts\HistoricalSettingsDocument;
use WINV\Includes\Documents\Abstracts\NumberedDocument;
use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Filesystem\TempDirs;
use WINV\Includes\Filesystem\PrivateStorageException;
use WINV\Includes\Makers\MpdfMaker;
use WINV\Includes\Utils\OrderHelper;
use WINV\Includes\Utils\Sanitizer;
use WINV\Includes\Utils\BuilderValidator;

defined( 'ABSPATH' ) || exit;

/**
 * DocumentService
 */
final class DocumentService {

	/**
	 * Get next number
	 *
	 * @param string|null $doc_type Document type.
	 * @return int
	 */
	public static function get_preview_next_number( $doc_type = null ) {
		if ( ! $doc_type ) {
			$ret = array();
			foreach ( DocumentRegistry::get_custom_id_supported_documents() as $type ) {
				$ret[ $type ] = SequentialIdGenerator::get_next_sequence( $type, true );
			}
			return $ret;
		}

		return SequentialIdGenerator::get_next_sequence( $doc_type, true );
	}

	/**
	 * Get file extension for a document output.
	 *
	 * @param string $doc_type Document type.
	 * @return string
	 */
	public static function get_document_file_extension( $doc_type ) {
		unset( $doc_type );

		return 'pdf';
	}

	/**
	 * Check document type
	 *
	 * @param string $doc_type Document type.
	 * @return boolean
	 */
	public static function is_valid_document_type( $doc_type ) {
		return array_key_exists( $doc_type, DocumentRegistry::get_document_classes() );
	}

	/**
	 * Get supported document types.
	 *
	 * @return array
	 */
	private static function get_registered_document_types() {
		return DocumentRegistry::get_types();
	}

	/**
	 * Get total download counts grouped by document type.
	 *
	 * @return array<string, int>
	 */
	public static function get_total_download_counts() {
		$counts    = array_fill_keys( self::get_registered_document_types(), 0 );
		$meta_keys = array();

		foreach ( array_keys( $counts ) as $doc_type ) {
			$meta_keys[] = "_winv_{$doc_type}_dl_count";
		}

		if ( empty( $meta_keys ) ) {
			return $counts;
		}

		$rows = self::query_total_download_count_rows( $meta_keys );

		foreach ( $rows as $row ) {
			$meta_key = isset( $row['meta_key'] ) ? (string) $row['meta_key'] : '';
			$doc_type = self::resolve_document_type_from_download_meta_key( $meta_key );

			if ( '' === $doc_type || ! array_key_exists( $doc_type, $counts ) ) {
				continue;
			}

			$counts[ $doc_type ] = isset( $row['download_count'] ) ? (int) $row['download_count'] : 0;
		}

		return $counts;
	}

	/**
	 * Check if document is published.
	 *
	 * @param string $doc_type Document type.
	 * @return boolean
	 */
	public static function is_document_published( $doc_type ) {
		$doc_data = DB::get_instance()->get_data()[ $doc_type ] ?? array();
		return 'published' === ( $doc_data['status'] ?? '' );
	}

	/**
	 * Check if document is downloaded.
	 *
	 * @param WC_Order|WC_Order_Refund $order The WooCommerce order object.
	 * @param string                   $doc_type Document type.
	 * @return boolean
	 */
	public static function is_document_downloaded( $order, $doc_type ) {
		$doc_cls = self::get_registered_document_class( $doc_type );
		if ( is_null( $doc_cls ) ) {
			return false;
		}
		$doc = new $doc_cls( $order );
		return intval( $doc->metadata()->get_metadata( 'dl_count' ) ) > 0;
	}

	/**
	 * Get document class.
	 *
	 * @param string $doc_type Document type.
	 * @return \WINV\Includes\Documents\Abstracts\Document|null
	 */
	private static function get_registered_document_class( $doc_type ) {
		$classes = DocumentRegistry::get_document_classes();

		return $classes[ $doc_type ] ?? null;
	}

	/**
	 * Query aggregated download totals from the active WooCommerce order storage.
	 *
	 * @param array<int, string> $meta_keys Download meta keys.
	 * @return array<int, array<string, mixed>>
	 */
	private static function query_total_download_count_rows( array $meta_keys ) {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );

		if ( self::should_query_hpos_order_meta() ) {
			$table = $wpdb->prefix . 'wc_orders_meta';
			$sql   = "SELECT meta_key, SUM(CAST(meta_value AS UNSIGNED)) AS download_count FROM {$table} WHERE meta_key IN ({$placeholders}) AND meta_value != '' GROUP BY meta_key";
		} else {
			$post_type_placeholders = implode( ', ', array_fill( 0, 2, '%s' ) );
			$sql                    = "SELECT pm.meta_key AS meta_key, SUM(CAST(pm.meta_value AS UNSIGNED)) AS download_count FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type IN ({$post_type_placeholders}) AND pm.meta_key IN ({$placeholders}) AND pm.meta_value != '' GROUP BY pm.meta_key";
			$meta_keys              = array_merge( array( 'shop_order', 'shop_order_refund' ), $meta_keys );
		}

		$query = $wpdb->prepare( $sql, $meta_keys ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are properly prepared above, but PHPCS cannot verify due to dynamic query structure.

		$rows = $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $query built via $wpdb->prepare() above.

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Check whether HPOS order storage is active and queryable.
	 *
	 * @return bool
	 */
	private static function should_query_hpos_order_meta() {
		if ( ! function_exists( 'wc_get_container' ) || ! class_exists( CustomOrdersTableController::class ) ) {
			return false;
		}

		$controller = wc_get_container()->get( CustomOrdersTableController::class );

		if ( ! $controller || ! $controller->custom_orders_table_usage_is_enabled() ) {
			return false;
		}

		global $wpdb;

		$table        = $wpdb->prefix . 'wc_orders_meta';
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return $table_exists === $table;
	}

	/**
	 * Resolve a document type from its download counter meta key.
	 *
	 * @param string $meta_key Meta key.
	 * @return string
	 */
	private static function resolve_document_type_from_download_meta_key( $meta_key ) {
		if ( 1 !== preg_match( '/^_winv_([a-z0-9]+)_dl_count$/', $meta_key, $matches ) ) {
			return '';
		}

		return isset( $matches[1] ) ? sanitize_key( $matches[1] ) : '';
	}

	/**
	 * Create a document instance for a supported document type.
	 *
	 * @param WC_Order|WC_Order_Refund $order The WooCommerce order object.
	 * @param string                   $doc_type Document type.
	 * @param bool                     $init Whether to initialize document metadata.
	 * @param array                    $settings_override Optional settings override.
	 * @param bool                     $is_preview Whether this is a preview render.
	 * @return Document|null
	 */
	public static function instantiate_document( $order, $doc_type, $init = false, $settings_override = array(), $is_preview = false ) {
		$doc_class = self::get_registered_document_class( $doc_type );

		if ( ! is_string( $doc_class ) || ! class_exists( $doc_class ) ) {
			return null;
		}

		if ( ! $init || $is_preview ) {
			return new $doc_class( $order, $init, $settings_override, $is_preview, ! $is_preview );
		}
		$result = \WINV\Includes\Mcp\Configuration::lock( static function () use ( $doc_class, $order, $doc_type, $settings_override ) {
			$order->read_meta_data( true );
			if ( self::is_removed( $order, $doc_type ) ) {
				return null;
			}
			if ( is_a( $doc_class, '\\WINV_PRO\\Includes\\Documents\\Impl\\CreditNote', true )
				&& ! ( new $doc_class( $order, false, $settings_override, false, false ) )->should_generate() ) {
				return null;
			}
			return new $doc_class( $order, true, $settings_override, false );
		} );
		return is_wp_error( $result ) ? null : $result;
	}

	/**
	 * Determine if old orders should be skipped based on document settings.
	 *
	 * @param WC_Order|WC_Order_Refund $order The WooCommerce order object.
	 * @param string                   $doc_type Document type.
	 * @return boolean
	 */
	public static function should_skip_order_for_document( $order, $doc_type ) {
		if ( ! $order instanceof WC_Order && ! $order instanceof WC_Order_Refund ) {
			return true;
		}
		if ( self::is_removed( $order, $doc_type ) ) {
			return true;
		}

		$document = self::instantiate_document( $order, $doc_type );

		if ( is_null( $document ) ) {
			return false;
		}

		return ! $document->should_generate();
	}

	/**
	 * Explain when the selected order is ineligible for an invoice preview.
	 *
	 * @param WC_Order $order             Selected order.
	 * @param string   $doc_type          Selected document type.
	 * @param array    $settings_override Draft invoice settings.
	 * @return string Empty for an eligible invoice or another document type.
	 */
	public static function invoice_preview_notice( $order, $doc_type, array $settings_override = array() ): string {
		if ( 'inv' !== $doc_type || ! $order instanceof WC_Order ) {
			return '';
		}

		$invoice = self::instantiate_document( $order, $doc_type, false, $settings_override, true );
		if ( $invoice && $invoice->should_generate() ) {
			return '';
		}

		return (float) $order->get_total() <= 0.0
			? __( 'This order has no billable amount.', 'wow-pdf-invoices-packing-slips' )
			: __( 'The current invoice rules prevent printing for this order.', 'wow-pdf-invoices-packing-slips' );
	}

	/**
	 * Skip action with doc type for a order
	 *
	 * @param WC_Order|WC_Order_Refund $order The WooCommerce order object.
	 * @param string                   $doc_type Document type.
	 * @param string                   $context Context for skipping.
	 * @return boolean
	 */
	public static function should_skip_document( $order, $doc_type, $context = '' ) {
		unset( $context );
		return self::should_skip_order_for_document( $order, $doc_type ) || ! self::is_document_published( $doc_type );
	}

	/**
	 * Tell whether a document was explicitly deleted.
	 *
	 * @param WC_Order|WC_Order_Refund $order Document record.
	 * @param string                   $doc_type Document type.
	 * @return bool
	 */
	public static function is_removed( $order, string $doc_type ): bool {
		return ( new OrderMeta( $order, $doc_type ) )->has_metadata( 'removed' );
	}

	/**
	 * Check whether document type supports regenerate/reset behavior.
	 *
	 * @param WC_Order|WC_Order_Refund $order The WooCommerce order object.
	 * @param string                   $doc_type Document type.
	 * @return boolean
	 */
	public static function can_regenerate_document( $order, $doc_type ) {
		if ( ! $order || ! self::is_valid_document_type( $doc_type ) || self::is_removed( $order, $doc_type ) ) {
			return false;
		}

		$document = self::instantiate_document( $order, $doc_type );

		return $document instanceof HistoricalSettingsDocument;
	}

	/**
	 * Get email attachable document instances.
	 *
	 * @param WC_Order|WC_Order_Refund $order The WooCommerce order object.
	 * @return EmailAttachableDocument[]
	 */
	public static function get_email_attachable_documents( $order ) {
		$documents = array();

		if ( ! $order instanceof WC_Order && ! $order instanceof WC_Order_Refund ) {
			return $documents;
		}

		foreach ( self::get_registered_document_types() as $doc_type ) {
			if ( self::should_skip_document( $order, $doc_type ) ) {
				continue;
			}

			$document = self::instantiate_document( $order, $doc_type );

			if ( ! $document instanceof EmailAttachableDocument ) {
				continue;
			}

			$documents[] = $document;
		}

		return $documents;
	}

	/**
	 * Initialize documents for an order based on configured creation trigger.
	 *
	 * @param WC_Order|WC_Order_Refund $order WooCommerce order object.
	 * @return void
	 */
	public static function initialize_documents_for_creation_trigger( $order ) {
		if ( ! $order || ! is_callable( array( $order, 'get_status' ) ) ) {
			return;
		}

		$status = sanitize_key( (string) $order->get_status() );
		if ( '' === $status ) {
			return;
		}

		$trigger = 'wc-' . $status;

		/**
		 * Opt registered document types into status-triggered initialization.
		 *
		 * @param string[] $types Document types, defaulting to Invoice and Packing Slip.
		 */
		$types = apply_filters( 'winv_creation_trigger_document_types', array( 'inv', 'ps' ) );
		$types = array_intersect( array_unique( array_filter( (array) $types, 'is_string' ) ), DocumentRegistry::get_types() );
		foreach ( $types as $type ) {
			if ( self::should_skip_document( $order, $type, 'creation_trigger' ) ) {
				continue;
			}
			$doc_data = DB::get_instance()->get_data( $type ) ?? array();
			$creation_triggers = array_map( 'strval', (array) ( $doc_data['creationTrigger'] ?? array() ) );
			if ( in_array( $trigger, $creation_triggers, true ) ) {
				self::instantiate_document( $order, $type, true );
			}
		}
	}


	/**
	 * Render a preview PDF without persisting document metadata.
	 *
	 * @param int    $order_id Order id.
	 * @param string $doc_type Doc type.
	 * @param array  $preview_data Unsaved builder settings.
	 * @return array{bytes:string,filename:string}|null
	 */
	public static function render_preview_pdf_for_order( $order_id, $doc_type, $preview_data = array() ) {
		return self::render_document_for_order(
			$order_id,
			$doc_type,
			array(
				'preview_data' => $preview_data,
				'is_preview'   => true,
			)
		);
	}

	/**
	 * Render a preview document without persisting document metadata.
	 *
	 * @param int    $order_id Order id.
	 * @param string $doc_type Doc type.
	 * @param array  $preview_data Unsaved builder settings.
	 * @return array{bytes:string,filename:string,mime:string}|null
	 * @throws PrivateStorageException When private storage is unavailable.
	 */
	public static function render_preview_document_for_order( $order_id, $doc_type, $preview_data = array() ) {
		return self::render_preview_pdf_for_order( $order_id, $doc_type, $preview_data );
	}

	/**
	 * Render a PDF and return bytes + filename.
	 *
	 * @param int    $order_id Order id.
	 * @param string $doc_type Doc type.
	 * @param array  $args Render options. Set existing_only to render without initializing or retaining an original.
	 * @return array{bytes:string,filename:string,mime:string}|null
	 * @throws PrivateStorageException When private storage is unavailable.
	 */
	public static function render_document_for_order( $order_id, $doc_type, $args = array() ) {
		$order_id      = absint( $order_id );
		$doc_type      = sanitize_key( $doc_type );
		$args          = is_array( $args ) ? $args : array();
		$is_preview    = ! empty( $args['is_preview'] );
		$existing_only = ! empty( $args['existing_only'] );
		$preview_data  = is_array( $args['preview_data'] ?? null ) ? $args['preview_data'] : array();

		if ( ! $order_id || ! self::is_valid_document_type( $doc_type ) ) {
			return null;
		}

		$order = OrderHelper::get_order( $order_id );

		if ( ! $order ) {
			return null;
		}
		if ( ! $is_preview ) {
			$order->read_meta_data( true );
			if ( self::is_removed( $order, $doc_type ) ) {
				return null;
			}
		}

		$doc_data = DB::get_instance()->get_data()[ $doc_type ] ?? array();

		if ( $is_preview ) {
			if ( is_wp_error( BuilderValidator::validate_preview( $preview_data, $doc_type ) ) ) {
				return null;
			}
			// Defense in depth: this is a public static entry point, so re-sanitize
			// the preview payload here even though callers should sanitize at intake.
			$preview_data = BuilderValidator::without_unknown_document_fields( $preview_data );
			$preview_data = Sanitizer::sanitize_document_data( $preview_data, $doc_type );
			$doc_data     = array_replace( $doc_data, $preview_data );
		} elseif ( empty( $doc_data ) ) {
			return null;
		}

		if ( empty( $doc_data['templateId'] ?? '' ) ) {
			return null;
		}

		// Check storage before document construction can persist invoice metadata.
		$dirs = TempDirs::ensure_all();
		if ( $existing_only ) {
			$doc_class    = self::get_registered_document_class( $doc_type );
			$doc_instance = new $doc_class( $order, false, $doc_data, $is_preview, false );
		} else {
			$doc_instance = self::instantiate_document( $order, $doc_type, ! $is_preview, $doc_data, $is_preview );
		}

		if ( is_null( $doc_instance ) ) {
			return null;
		}

		$html = $doc_instance->generate_document();

		if ( empty( $html ) ) {
			return null;
		}

		$maker = new MpdfMaker();

		$bytes = $maker->render_pdf_bytes(
			$html,
			array(
				'doc'      => $doc_type,
				'order_id' => $order_id,
				'doc_data' => $doc_data,
				'preview'  => $is_preview,
				'dirs'     => $dirs,
				'settings' => DB::get_instance()->get_settings(),
			)
		);

		if ( ! $is_preview && ! $existing_only && '' !== $bytes ) {
			\WINV\Includes\Mcp\IssuedFiles::retain( $order, $doc_type, $bytes );
		}

		return array(
			'bytes'    => $bytes,
			'filename' => $doc_instance->get_filename(),
			'mime'     => 'application/pdf',
		);
	}

	/**
	 * Get or create a cached PDF file path for attachments.
	 *
	 * @param int    $order_id Order id.
	 * @param string $doc_type Doc type.
	 * @return string|null
	 */
	public static function get_or_create_pdf_path( $order_id, $doc_type ) {
		if ( ! self::is_valid_document_type( $doc_type ) ) {
			return null;
		}

		$order = OrderHelper::get_order( $order_id );

		if ( ! $order ) {
			return null;
		}

		try {
			// No caching: always regenerate. A transient file is written only
			// because email attachments require a real file path; it lives in the
			// private temp dir (never the public uploads folder) and is not reused.
			$result = self::render_document_for_order( $order_id, $doc_type );
			if ( ! $result || '' === $result['bytes'] ) {
				return null;
			}

			$path = self::get_attachment_path( $doc_type, $order, (string) ( $result['filename'] ?? '' ) );
			TempDirs::write_cache( $path, $result['bytes'] );

			return TempDirs::cache_exists( $path ) ? $path : null;
		} catch ( PrivateStorageException $error ) {
			// Email delivery can continue without an unsafe document attachment.
			return null;
		}
	}

	/**
	 * Clears any stored historical settings snapshot for a document.
	 *
	 * @param string $doc_type Doc type.
	 * @param int    $order_id Order ID.
	 * @return boolean
	 */
	public static function clear_document_settings_snapshot( $doc_type, $order_id ) {
		$order_id = absint( $order_id );
		$doc_type = sanitize_key( $doc_type );

		if ( ! $order_id || ! self::is_valid_document_type( $doc_type ) ) {
			return false;
		}

		if ( ! function_exists( 'wc_get_order' ) ) {
			return false;
		}

		$order = OrderHelper::get_order( $order_id );

		if ( ! $order || self::is_removed( $order, $doc_type ) ) {
			return false;
		}

		$doc_data = DB::get_instance()->get_data()[ $doc_type ] ?? array();

		if ( empty( $doc_data ) || ! self::is_document_published( $doc_type ) ) {
			return false;
		}

		$doc_instance = self::instantiate_document( $order, $doc_type );

		if ( is_null( $doc_instance ) ) {
			return false;
		}

		if ( $doc_instance instanceof HistoricalSettingsDocument ) {
			$doc_instance->clear_settings_snapshot();
		}

		return true;
	}

	/**
	 * Resets historical settings of a document.
	 *
	 * @param WC_Order|WC_Order_Refund $order The WooCommerce order object.
	 * @return array<string, mixed>
	 */
	public static function get_invoice_admin_metadata( $order ) {
		if ( self::is_removed( $order, 'inv' ) ) {
			return array( 'error' => 'deleted' );
		}
		$doc_data = DB::get_instance()->get_data()['inv'] ?? array();

		if ( empty( $doc_data ) ) {
			return array(
				'error' => 'not_configured',
			);
		}

		if ( 'published' !== ( $doc_data['status'] ?? '' ) ) {
			return array(
				'error' => 'not_published',
			);
		}

		$doc_instance = self::instantiate_document( $order, 'inv' );

		if ( is_null( $doc_instance ) || ! $doc_instance instanceof NumberedDocument ) {
			return array(
				'error' => 'not_issued',
			);
		}

		$id = $doc_instance->get_id();

		if ( empty( $id ) ) {
			return array(
				'error' => 'not_issued',
			);
		}

		return array(
			'id'   => $id,
			'date' => $doc_instance->get_timestamp(),
		);
	}

	/**
	 * Stream Bytes with appropriate headers for inline display or download.
	 *
	 * @param string $bytes bytes.
	 * @param string $filename Filename.
	 * @param string $mime_type MIME type.
	 * @param bool   $inline Show document inline.
	 * @return void
	 */
	public static function stream_download( $bytes, $filename, $mime_type, $inline = false ) {
		nocache_headers();

		// Clean any buffered output.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$content_disposition = $inline ? 'inline' : 'attachment';

		header( 'Content-Type: ' . sanitize_text_field( (string) $mime_type ) );
		header( 'Content-Disposition: ' . $content_disposition . '; filename="' . rawurlencode( $filename ) . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );

		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- We are outputting raw PDF bytes with appropriate headers for download/inline display, so escaping is not needed here.
		exit;
	}

	/**
	 * Build the transient attachment file path for an email PDF.
	 *
	 * Lives in the private temp dir (never public uploads). The file is
	 * rewritten on every send — it is not a cache. Each send gets its own
	 * random subfolder so concurrent sends for the same order don't clash,
	 * while the file itself keeps the document's normal name, because mail
	 * clients show the attachment's file name to the customer.
	 *
	 * @param string    $doc_type Doc type.
	 * @param \WC_Order $order Order.
	 * @param string    $filename Document file name, e.g. invoice-1234.pdf.
	 * @return string
	 */
	private static function get_attachment_path( $doc_type, $order, $filename = '' ) {
		$dirs = TempDirs::ensure_all();

		$doc_type = sanitize_key( $doc_type );
		$suffix   = sanitize_key( function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : str_replace( '.', '', uniqid( '', true ) ) );
		$filename = sanitize_file_name( $filename );

		if ( '' === $filename || '.pdf' !== strtolower( substr( $filename, -4 ) ) ) {
			$filename = sanitize_file_name( $doc_type . '-' . $order->get_order_number() . '.pdf' );
		}

		if ( '' === $suffix || '.pdf' === $filename ) {
			$suffix   = '' === $suffix ? sanitize_key( md5( uniqid( '', true ) ) ) : $suffix;
			$filename = '.pdf' === $filename ? 'document-' . absint( $order->get_id() ) . '.pdf' : $filename;
		}

		return untrailingslashit( $dirs['attachments'] ) . '/' . $suffix . '/' . $filename;
	}
}
