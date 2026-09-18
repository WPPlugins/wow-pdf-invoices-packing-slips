<?php // phpcs:ignore
/**
 * WooCommerce email attachments.
 *
 * @package WINV\Includes\Integrations
 */

namespace WINV\Includes\Integrations;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\Documents\DocumentService;

defined( 'ABSPATH' ) || exit;

/**
 * EmailAttachments
 */
final class EmailAttachments {

	/**
	 * Setup.
	 */
	public function __construct() {
		add_filter( 'woocommerce_email_attachments', array( $this, 'add_attachments' ), 10, 4 );
	}

	/**
	 * Attach invoice PDF to customer emails when enabled.
	 *
	 * @param array                    $attachments Attachments.
	 * @param string                   $email_id Email id.
	 * @param WC_Order|WC_Order_Refund $order Order.
	 * @param \WC_Email                $email Email.
	 * @return array
	 */
	public function add_attachments( $attachments, $email_id, $order, $email ) {
		unset( $email );

		if ( ! $order instanceof WC_Order && ! $order instanceof WC_Order_Refund ) {
			return $attachments;
		}

		foreach ( DocumentService::get_email_attachable_documents( $order ) as $document ) {
			$attachments = array_merge( $attachments, $document->get_email_attachment_paths( (string) $email_id ) );
		}

		return array_values( array_unique( $attachments ) );
	}
}
