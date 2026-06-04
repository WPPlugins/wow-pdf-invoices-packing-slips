<?php // phpcs:ignore
/**
 * Packing Slip document.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents\Impl;

use WINV\Includes\Documents\Abstracts\BaseDocument;
use WINV\Includes\Documents\Abstracts\EmailAttachableDocument;

defined( 'ABSPATH' ) || exit;

/**
 * Packing Slip
 */
final class PackingSlip extends BaseDocument implements EmailAttachableDocument {

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'ps';
	}

	/**
	 * Get the default filename prefix.
	 *
	 * @return string
	 */
	protected function get_filename_prefix(): string {
		return 'packing-slip';
	}

	/**
	 * Get packing slip email attachments.
	 *
	 * @param string $email_id WooCommerce email id.
	 * @return array
	 */
	public function get_email_attachment_paths( string $email_id = '' ): array {
		return parent::get_primary_email_attachment_paths( $email_id );
	}
}
