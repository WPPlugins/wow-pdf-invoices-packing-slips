<?php // phpcs:ignore

namespace WINV\Includes\Documents\Abstracts;

defined( 'ABSPATH' ) || exit;

/**
 * Shared behavior for documents that persist a document id.
 */
abstract class BaseNumberedDocument extends BaseDocument implements NumberedDocument {

	/**
	 * Get the document id.
	 *
	 * @return string
	 */
	public function get_id(): string {
		$id = (string) $this->order_meta->get_metadata( 'id' );

		if ( ! $id ) {
			return '';
		}

		return $id;
	}
}
