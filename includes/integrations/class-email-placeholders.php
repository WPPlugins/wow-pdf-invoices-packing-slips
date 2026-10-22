<?php // phpcs:ignore
/**
 * WooCommerce email placeholders for WowInvoice data.
 *
 * @package WINV\Includes\Integrations
 */

namespace WINV\Includes\Integrations;

use WINV\Includes\Documents\OrderMeta;
use WC_Order;
use WC_Order_Refund;

defined( 'ABSPATH' ) || exit;

/**
 * Adds {invoice_id} to WooCommerce email subject, heading, and additional content.
 */
final class EmailPlaceholders {

	/**
	 * Placeholder token replaced in formatted email strings.
	 */
	private const INVOICE_ID_PLACEHOLDER = '{invoice_id}';

	/**
	 * Form fields whose descriptions list available placeholders.
	 */
	private const PLACEHOLDER_SETTING_FIELDS = array(
		'subject',
		'heading',
		'additional_content',
		'preheader',
	);

	/**
	 * Setup.
	 */
	public function __construct() {
		add_filter( 'woocommerce_email_format_string', array( $this, 'replace_invoice_id_placeholder' ), 10, 2 );
		add_action( 'woocommerce_email_settings_before', array( $this, 'register_invoice_id_in_setting_tooltips' ), 10, 1 );
	}

	/**
	 * HTML list of placeholders shown in WowInvoice document notification email settings.
	 *
	 * @return string
	 */
	public static function get_document_notification_placeholders_html(): string {
		return '<code>{order_date}</code>, <code>{order_number}</code>, <code>' . esc_html( self::INVOICE_ID_PLACEHOLDER ) . '</code>';
	}

	/**
	 * Append {invoice_id} to WooCommerce email setting placeholder tooltips.
	 *
	 * @param \WC_Email $email WooCommerce email instance.
	 * @return void
	 */
	public function register_invoice_id_in_setting_tooltips( $email ) {
		if ( ! is_object( $email ) || empty( $email->form_fields ) || ! is_array( $email->form_fields ) ) {
			return;
		}

		$email->placeholders[ self::INVOICE_ID_PLACEHOLDER ] = '';

		$placeholder_markup = '<code>' . esc_html( self::INVOICE_ID_PLACEHOLDER ) . '</code>';

		foreach ( self::PLACEHOLDER_SETTING_FIELDS as $field_key ) {
			if ( empty( $email->form_fields[ $field_key ]['description'] ) ) {
				continue;
			}

			$description = (string) $email->form_fields[ $field_key ]['description'];

			if ( false !== strpos( $description, self::INVOICE_ID_PLACEHOLDER ) || false === strpos( $description, 'Available placeholders' ) ) {
				continue;
			}

			$email->form_fields[ $field_key ]['description'] = $description . ', ' . $placeholder_markup;
		}
	}

	/**
	 * Replace {invoice_id} with the issued invoice number for the email order.
	 *
	 * @param string    $formatted_string Formatted email string.
	 * @param \WC_Email $email            WooCommerce email instance.
	 * @return string
	 */
	public function replace_invoice_id_placeholder( $formatted_string, $email ) {
		if ( ! is_string( $formatted_string ) || ! is_object( $email ) ) {
			return $formatted_string;
		}

		if ( false === strpos( $formatted_string, self::INVOICE_ID_PLACEHOLDER ) ) {
			return $formatted_string;
		}

		$order = $this->resolve_order_from_email( $email );
		$value = $order ? $this->get_invoice_id_for_order( $order ) : '';

		return str_replace( self::INVOICE_ID_PLACEHOLDER, $value, $formatted_string );
	}

	/**
	 * Resolve the order associated with the current email.
	 *
	 * @param \WC_Email $email WooCommerce email instance.
	 * @return WC_Order|null
	 */
	private function resolve_order_from_email( $email ) {
		$object = $email->object ?? null;

		if ( $object instanceof WC_Order_Refund ) {
			$parent = wc_get_order( $object->get_parent_id() );

			return $parent instanceof WC_Order ? $parent : null;
		}

		if ( $object instanceof WC_Order ) {
			return $object;
		}

		return null;
	}

	/**
	 * Get the issued invoice id stored on the order.
	 *
	 * @param WC_Order $order Order instance.
	 * @return string
	 */
	private function get_invoice_id_for_order( WC_Order $order ) {
		$order_meta = new OrderMeta( $order, 'inv' );

		return (string) $order_meta->get_metadata( 'id', '' );
	}
}
