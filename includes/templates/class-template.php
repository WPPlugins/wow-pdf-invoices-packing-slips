<?php // phpcs:ignore

namespace WINV\Includes\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Template
 */
interface Template {

	/**
	 * Echo HTML.
	 *
	 * @return string
	 */
	public function get_html();
}
