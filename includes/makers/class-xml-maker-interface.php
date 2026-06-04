<?php // phpcs:ignore
/**
 * Xml maker interface.
 *
 * @package WINV\Includes\Makers
 */

namespace WINV\Includes\Makers;

defined( 'ABSPATH' ) || exit;

/**
 * XmlMakerInterface
 */
interface XmlMakerInterface {

	/**
	 * Render XML bytes.
	 *
	 * @param array $context Normalized document context.
	 * @param array $settings UBL settings.
	 * @return string
	 */
	public function render_xml_bytes( array $context, array $settings = array() ): string;
}
