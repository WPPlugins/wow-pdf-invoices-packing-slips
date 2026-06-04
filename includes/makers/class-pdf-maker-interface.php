<?php // phpcs:ignore
/**
 * Pdf maker interface.
 *
 * @package WINV\Includes\Makers
 */

namespace WINV\Includes\Makers;

defined( 'ABSPATH' ) || exit;

/**
 * PdfMakerInterface
 */
interface PdfMakerInterface {

	/**
	 * Render PDF bytes.
	 *
	 * @param string $html HTML body.
	 * @param array  $context Extra context/options.
	 * @return string PDF binary string.
	 */
	public function render_pdf_bytes( $html, $context = array() );
}
