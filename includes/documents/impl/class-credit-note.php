<?php // phpcs:ignore
/**
 * Invoice document.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents\Impl;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\Documents\Abstracts\EmailAttachableDocument;
use WINV\Includes\Documents\Abstracts\BaseNumberedDocument;
use WINV\Includes\Utils\Flags;
use WINV\Traits\CustomId;

defined( 'ABSPATH' ) || exit;

/**
 * Invoice
 */
final class CreditNote extends BaseNumberedDocument implements EmailAttachableDocument {

	use CustomId;

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'cn';
	}

	/**
	 * Initialize document
	 *
	 * @return void
	 */
	public function init_document() {
		parent::init_document();

		// ID.
		if ( ! $this->order_meta->has_metadata( 'id' ) ) {
			$this->assign_id();
		}
	}

	/**
	 * Get document timestamp
	 *
	 * @return int
	 */
	public function get_timestamp(): int {
		$date = $this->get_settings( 'date' );

		if ( 'order' === $date ) {
			$order_date = $this->order->get_date_created();
			if ( $order_date ) {
				return $order_date->getTimestamp();
			}
		}

		return (int) $this->order_meta->get_metadata( 'timestamp' );
	}

	/**
	 * Get filename.
	 *
	 * @return string
	 */
	public function get_filename(): string {
		$order_number = $this->order->get_order_number();
		return 'credit-note-' . preg_replace( '/[^a-zA-Z0-9\-_]/', '-', (string) $order_number ) . '.pdf';
	}

	/**
	 * Should generate.
	 *
	 * @return boolean
	 */
	public function should_generate(): bool {
		if ( $this->order instanceof WC_Order ) {
			return method_exists( $this->order, 'get_total_refunded' ) && $this->order->get_total_refunded() > 0;
		}

		if ( $this->order instanceof WC_Order_Refund ) {
			if ( method_exists( $this->order, 'get_amount' ) ) {
				return (float) $this->order->get_amount() > 0;
			}

			return method_exists( $this->order, 'get_total' ) && abs( (float) $this->order->get_total() ) > 0;
		}

		return false;
	}

	/**
	 * Get invoice email attachments.
	 *
	 * @param string $email_id WooCommerce email id.
	 * @return array
	 */
	public function get_email_attachment_paths( string $email_id = '' ): array {
		$attachments = parent::get_primary_email_attachment_paths( $email_id );

		if ( Flags::is_pro_active() ) {
			$attachments = array_merge(
				$attachments,
				$this->resolve_selected_attachment_paths( (array) $this->get_settings( 'emailAttachmentFiles' ) )
			);
		}

		return array_values( array_unique( $attachments ) );
	}
}
