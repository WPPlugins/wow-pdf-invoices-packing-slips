<?php // phpcs:ignore

namespace WINV\Includes\Documents\Abstracts;

defined( 'ABSPATH' ) || exit;

/**
 * Email attachable document interface.
 */
interface EmailAttachableDocument extends Document {

	/**
	 * Get all attachment paths for the given email.
	 *
	 * @param string $email_id WooCommerce email id.
	 * @return array
	 */
	public function get_email_attachment_paths( string $email_id = '' ): array;
}
