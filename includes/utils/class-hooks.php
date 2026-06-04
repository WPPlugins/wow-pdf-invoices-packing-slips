<?php //phpcs:ignore
/**
 * Class Hooks
 */

namespace WINV\Includes\Utils;

use WINV\Includes\Documents\DocumentService;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Hooks class.
 */
class Hooks {

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'woocommerce_new_order', array( $this, 'automate_document_generation' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'automate_document_generation_on_status_change' ), 10, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'automate_credit_note_generation_on_refund' ), 10, 2 );
		add_filter( 'winv_get_allowed_html_tags', array( $this, 'allowed_html_tags' ), 10, 1 );
	}

	/**
	 * Initialize configured documents when the order is created.
	 *
	 * @param int                        $order_id WooCommerce order ID.
	 * @param \WC_Order|\WC_Order_Refund $order WooCommerce order object.
	 * @return void
	 */
	public function automate_document_generation( $order_id, $order ) {
		unset( $order_id );
		DocumentService::initialize_documents_for_creation_trigger( $order );
	}

	/**
	 * Initialize configured documents when an order status changes.
	 *
	 * @param int                        $order_id WooCommerce order ID.
	 * @param string                     $old_status Previous WooCommerce order status slug.
	 * @param string                     $new_status New WooCommerce order status slug.
	 * @param \WC_Order|\WC_Order_Refund $order WooCommerce order object.
	 * @return void
	 */
	public function automate_document_generation_on_status_change( $order_id, $old_status, $new_status, $order ) {
		unset( $old_status, $new_status );
		$this->automate_document_generation( $order_id, $order );
	}

	/**
	 * Initialize configured credit notes when a refund is created.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @param int $refund_id WooCommerce refund ID.
	 * @return void
	 */
	public function automate_credit_note_generation_on_refund( $order_id, $refund_id ) {
		unset( $refund_id );

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		DocumentService::initialize_credit_note_for_refund( $order );
	}

	/**
	 * Set Allowed Html
	 *
	 * @param array $extras Allowed htmls.
	 *
	 * @return array
	 */
	public function allowed_html_tags( $extras = array() ) {
		$allowed = array(
			'del'      => array(),
			'ins'      => array(),
			'select'   => array(
				'multiple' => true,
				'data-*'   => true,
			),
			'option'   => array(
				'value'  => true,
				'data-*' => true,
			),
			'strong'   => array(),
			'b'        => array(),
			'input'    => array(
				'data-*'       => true,
				'type'         => true,
				'value'        => true,
				'placeholder'  => true,
				'name'         => true,
				'id'           => true,
				'min'          => true,
				'max'          => true,
				'format'       => true,
				'class'        => true,
				'step'         => true,
				'disabled'     => true,
				'readonly'     => true,
				'required'     => true,
				'maxlength'    => true,
				'minlength'    => true,
				'pattern'      => true,
				'autocomplete' => true,
				'accept'       => true,
			),
			'textarea' => array(
				'data-*'       => true,
				'type'         => true,
				'value'        => true,
				'placeholder'  => true,
				'name'         => true,
				'id'           => true,
				'min'          => true,
				'max'          => true,
				'rows'         => true,
				'format'       => true,
				'class'        => true,
				'disabled'     => true,
				'readonly'     => true,
				'required'     => true,
				'maxlength'    => true,
				'minlength'    => true,
				'pattern'      => true,
				'autocomplete' => true,
				'accept'       => true,
			),
			'svg'      => array(
				'xmlns'        => true,
				'width'        => true,
				'height'       => true,
				'viewbox'      => true,
				'fill'         => true,
				'stroke'       => true,
				'stroke-width' => true,
			),
			'g'        => array(
				'fill'            => true,
				'stroke'          => true,
				'opacity'         => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'stroke-width'    => true,
				'clip-path'       => true,
			),
			'path'     => array(
				'd'               => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'stroke-width'    => true,
				'clip-rule'       => true,
			),
			'rect'     => array(
				'rx'           => true,
				'width'        => true,
				'height'       => true,
				'fill'         => true,
				'stroke'       => true,
				'stroke-width' => true,
			),
			'defs'     => array(),
			'clipPath' => array(
				'id' => true,
			),
			'style'    => array(
				'id'     => true,
				'type'   => true,
				'media'  => true,
				'title'  => true,
				'scoped' => true,
				'data-*' => true,
			),
		);

		return array_merge( wp_kses_allowed_html( 'post' ), $allowed, $extras );
	}
}
