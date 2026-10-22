<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Plugin autoloader uses hyphenated class names.
/**
 * Private storage failure.
 *
 * @package WINV\Includes\Filesystem
 */

namespace WINV\Includes\Filesystem;

defined( 'ABSPATH' ) || exit;

/** Storage cannot safely hold customer documents. */
final class PrivateStorageException extends \RuntimeException {

	/** Construct a safe, actionable message for callers. */
	public function __construct() {
		parent::__construct( __( 'Private document storage is unavailable. Configure WINV_PRIVATE_TEMP_DIR outside web-served directories.', 'wow-pdf-invoices-packing-slips' ) );
	}
}
