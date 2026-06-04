<?php // phpcs:ignore
/**
 * Shared rules for customer-facing document downloads.
 *
 * @package WINV\Includes\Frontend
 */

namespace WINV\Includes\Frontend;

use WINV\Includes\DB;
use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\DocumentVerification;
use WINV\Includes\Utils\Flags;
use WC_Order;
use WC_Order_Refund;

defined( 'ABSPATH' ) || exit;

/**
 * CustomerDocumentAccess
 */
final class CustomerDocumentAccess {

	/**
	 * Document types that may expose customer download actions.
	 *
	 * @return array<string, string> Document type => default label.
	 */
	public static function get_frontend_download_labels() {
		return DocumentRegistry::get_frontend_download_labels();
	}

	/**
	 * Whether customer downloads are allowed for this order and document type.
	 *
	 * @param string        $doc_type Document type.
	 * @param WC_Order|null $order    Order instance.
	 * @return bool
	 */
	public static function is_customer_download_allowed( $doc_type, $order ) {
		if ( ! $order || ! method_exists( $order, 'get_status' ) ) {
			return false;
		}

		$doc_settings = DB::get_instance()->get_data( $doc_type );

		if ( ! is_array( $doc_settings ) ) {
			return false;
		}

		$setting = isset( $doc_settings['allowCustomerDownloadType'] )
			? (string) $doc_settings['allowCustomerDownloadType']
			: 'never';

		if ( 'always' === $setting ) {
			return true;
		}

		if ( 'specific' !== $setting ) {
			return false;
		}

		$allowed_statuses = array_map(
			'strval',
			(array) ( $doc_settings['allowCustomerDownloadOrderStatus'] ?? array() )
		);
		$current_status     = sanitize_key( (string) $order->get_status() );

		return in_array( 'wc-' . $current_status, $allowed_statuses, true );
	}

	/**
	 * Whether the print button should appear in WooCommerce order emails.
	 *
	 * @param string $doc_type Document type.
	 * @return bool
	 */
	public static function is_email_print_button_enabled( $doc_type ) {
		$doc_settings = DB::get_instance()->get_data( $doc_type );

		if ( ! is_array( $doc_settings ) ) {
			return false;
		}

		if ( ! array_key_exists( 'enablePrintButtonInOrderEmail', $doc_settings ) ) {
			return 'inv' === $doc_type;
		}

		return ! empty( $doc_settings['enablePrintButtonInOrderEmail'] );
	}

	/**
	 * Get the configured customer-facing button label.
	 *
	 * @param string $doc_type      Document type.
	 * @param string $default_label Fallback label.
	 * @return string
	 */
	public static function get_download_button_label( $doc_type, $default_label ) {
		$doc_settings = DB::get_instance()->get_data( $doc_type );

		if ( ! is_array( $doc_settings ) ) {
			return $default_label;
		}

		$label = isset( $doc_settings['downloadButtonLabel'] )
			? sanitize_text_field( (string) $doc_settings['downloadButtonLabel'] )
			: '';

		return '' !== $label ? $label : $default_label;
	}

	/**
	 * Build a signed public print URL suitable for email recipients.
	 *
	 * Opens the PDF inline in the browser so the customer can print it.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $doc_type Document type.
	 * @return string|null
	 */
	public static function get_email_print_url( $order_id, $doc_type ) {
		$url = DocumentVerification::get_document_secure_url( $order_id, $doc_type, 'p' );

		return is_string( $url ) && '' !== $url ? $url : null;
	}

	/**
	 * Whether the document type supports print actions.
	 *
	 * @param string $doc_type Document type.
	 * @return bool
	 */
	public static function can_print_document( $doc_type ) {
		$definition = DocumentRegistry::get_definition( $doc_type );

		return is_array( $definition ) && ! empty( $definition['can_print'] );
	}

	/**
	 * Get the configured print button label for WooCommerce order emails.
	 *
	 * @param string $doc_type      Document type.
	 * @param string $default_label Document label.
	 * @return string
	 */
	public static function get_email_print_button_label( $doc_type, $default_label ) {
		$doc_settings = DB::get_instance()->get_data( $doc_type );

		if ( ! is_array( $doc_settings ) ) {
			/* translators: %s: document label, e.g. Invoice */
			return sprintf( __( 'Print %s', 'wow-pdf-invoices-packing-slips' ), $default_label );
		}

		$label = isset( $doc_settings['emailPrintButtonLabel'] )
			? sanitize_text_field( (string) $doc_settings['emailPrintButtonLabel'] )
			: '';

		if ( '' !== $label ) {
			return $label;
		}

		/* translators: %s: document label, e.g. Invoice */
		return sprintf( __( 'Print %s', 'wow-pdf-invoices-packing-slips' ), $default_label );
	}

	/**
	 * Resolve print buttons for an order email.
	 *
	 * @param WC_Order $order Order instance.
	 * @return array<int, array{doc_type:string,label:string,url:string}>
	 */
	public static function get_email_print_buttons( $order ) {
		$order = self::resolve_order( $order );

		if ( ! $order ) {
			return array();
		}

		$buttons = array();

		foreach ( self::get_frontend_download_labels() as $doc_type => $default_label ) {
			if ( ! self::is_email_print_button_enabled( $doc_type ) ) {
				continue;
			}

			if ( ! self::can_print_document( $doc_type ) ) {
				continue;
			}

			if ( Flags::is_pro_document_type( $doc_type ) && Flags::is_free_user() ) {
				continue;
			}

			if ( DocumentService::should_skip_document( $order, $doc_type ) ) {
				continue;
			}

			$print_url = self::get_email_print_url( (int) $order->get_id(), $doc_type );

			if ( ! $print_url ) {
				continue;
			}

			$buttons[] = array(
				'doc_type' => $doc_type,
				'label'    => self::get_email_print_button_label( $doc_type, $default_label ),
				'url'      => $print_url,
			);
		}

		/**
		 * Filter print buttons rendered in WooCommerce customer emails.
		 *
		 * @param array<int, array{doc_type:string,label:string,url:string}> $buttons Buttons.
		 * @param WC_Order                                                   $order   Order.
		 */
		return apply_filters( 'winv_email_document_print_buttons', $buttons, $order );
	}

	/**
	 * Normalize order objects, including refund emails.
	 *
	 * @param mixed $order Order or refund.
	 * @return WC_Order|null
	 */
	public static function resolve_order( $order ) {
		if ( $order instanceof WC_Order_Refund ) {
			$parent = wc_get_order( $order->get_parent_id() );

			return $parent instanceof WC_Order ? $parent : null;
		}

		if ( $order instanceof WC_Order ) {
			return $order;
		}

		return null;
	}
}
