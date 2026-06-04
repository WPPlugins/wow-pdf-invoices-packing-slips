<?php // phpcs:ignore
/**
 * Picklist document.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents\Impl;

use WINV\Includes\Documents\Abstracts\BaseDocument;

defined( 'ABSPATH' ) || exit;

/**
 * Picklist
 */
final class Picklist extends BaseDocument {

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'pl';
	}

	/**
	 * Get the default filename prefix.
	 *
	 * @return string
	 */
	protected function get_filename_prefix(): string {
		return 'picklist';
	}
}
