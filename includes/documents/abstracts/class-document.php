<?php // phpcs:ignore

namespace WINV\Includes\Documents\Abstracts;

use WINV\Includes\Documents\OrderMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Document Interface
 */
interface Document {

	/**
	 * Order Meta Helper
	 *
	 * @var OrderMeta
	 */
	public function metadata(): OrderMeta;

	/**
	 * Get the document type.
	 *
	 * @return string
	 */
	public function get_type(): string;

	/**
	 * Get the document timestamp.
	 *
	 * @return string
	 */
	public function get_timestamp(): int;

	/**
	 * Initialize the document.
	 */
	public function init_document();

	/**
	 * Generate the document content.
	 *
	 * @return string
	 */
	public function generate_document(): string;

	/**
	 * Get the filename for the document.
	 *
	 * @return string
	 */
	public function get_filename(): string;

	/**
	 * Should generate for old orders
	 *
	 * @return boolean
	 */
	public function should_generate(): bool;

	/**
	 * Generate hash
	 *
	 * @param bool $regenerate Whether to regenerate the hash even if it already exists.
	 */
	public function generate_hash( $regenerate = false );

	/**
	 * Get hash
	 *
	 * @return string
	 */
	public function get_hash(): string;
}
