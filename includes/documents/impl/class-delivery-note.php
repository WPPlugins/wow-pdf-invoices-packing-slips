<?php // phpcs:ignore
/**
 * Delivery Note document.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents\Impl;

use WINV\Includes\Documents\Abstracts\BaseDocument;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery Note
 */
final class DeliveryNote extends BaseDocument {

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'dn';
	}

	/**
	 * Get the default filename prefix.
	 *
	 * @return string
	 */
	protected function get_filename_prefix(): string {
		return 'delivery-note';
	}
}
