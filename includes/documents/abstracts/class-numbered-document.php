<?php // phpcs:ignore

namespace WINV\Includes\Documents\Abstracts;

defined( 'ABSPATH' ) || exit;

/**
 * Document capability for documents that expose a persistent id.
 */
interface NumberedDocument {

	/**
	 * Get the document id.
	 *
	 * @return string
	 */
	public function get_id(): string;
}
