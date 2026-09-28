<?php // phpcs:ignore

namespace WINV\Includes\Templates;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * Template
 */
abstract class BaseTemplate implements Template {

	/**
	 * Template data.
	 *
	 * @var array
	 */
	protected $data;

	/**
	 * Prepared template data.
	 *
	 * @var array
	 */
	protected $prepared_data;

	/**
	 * Current order
	 *
	 * @var WC_Order|WC_Order_Refund
	 */
	protected $order;
	/**
	 * Constructor
	 *
	 * @param array                    $data data.
	 * @param WC_Order|WC_Order_Refund $order order.
	 * @param array                    $prepared_data prepared template data.
	 */
	public function __construct( $data, $order, $prepared_data = array() ) {
		$this->data          = $data;
		$this->order         = $order;
		$this->prepared_data = is_array( $prepared_data ) ? $prepared_data : array();
	}

	/**
	 * Echo html
	 *
	 * @return void
	 */
	abstract public function echo_html();

	/**
	 * Allowed price markup, including WooCommerce's bidirectional isolation tag.
	 *
	 * @return array HTML allowlist for late escaping of formatted money.
	 */
	protected static function price_allowed_html() {
		return array(
			'span'  => array(
				'class' => true,
				'style' => true,
			),
			'bdi'   => array( 'dir' => true ),
			'small' => array( 'class' => true ),
		);
	}

	/** Render HTML and release this renderer's buffer even when rendering fails.
	 *
	 * @return string Rendered HTML.
	 */
	public function get_html() {
		ob_start();
		try {
			echo '<!doctype html><html>';
			$this->echo_html();
			echo '</html>';
			return (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}
}
