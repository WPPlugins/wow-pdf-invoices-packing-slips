<?php // phpcs:ignore
/**
 * Shipping Label document.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents\Impl;

use WINV\Includes\Documents\Abstracts\BaseDocument;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping Label
 */
final class ShippingLabel extends BaseDocument {

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'sl';
	}

	/**
	 * Get the default filename prefix.
	 *
	 * @return string
	 */
	protected function get_filename_prefix(): string {
		return 'shipping-label';
	}
}
