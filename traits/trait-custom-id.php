<?php // phpcs:ignore

namespace WINV\Traits;

use WINV\Includes\Documents\SequentialIdGenerator;

/**
 * Trait to handle custom ID assignment for documents.
 *
 * @package WINV\Traits
 */
trait CustomId {
	/**
	 * Assign sequential id to order
	 *
	 * @return void
	 */
	protected function assign_id() {
		if ( 'order' === $this->get_settings( 'numberType' ) ) {
			if ( $this->order instanceof \WC_Order_Refund ) {
				$parent = wc_get_order( $this->order->get_parent_id() );
				$parent_number = $parent instanceof \WC_Order ? $parent->get_order_number() : $this->order->get_parent_id();
				$id = $parent_number . '-R' . $this->order->get_id();
			} else {
				$id = $this->order->get_order_number();
			}
		} else {
			$id = SequentialIdGenerator::get_next_sequence( $this->get_type() );
			if ( $id < 1 ) {
				throw new \RuntimeException( 'Could not allocate a document sequence number.' );
			}
		}

		$prefix = trim( $this->get_settings( 'customPrefix', '' ) );

		if ( ! empty( $prefix ) ) {
			$prefix = $this->do_date_shortcode( $prefix );
		}

		$suffix = trim( $this->get_settings( 'customSuffix', '' ) );

		if ( ! empty( $suffix ) ) {
			$suffix = $this->do_date_shortcode( $suffix );
		}

		$length = (int) $this->get_settings( 'customLength', 0 );

		if ( $length > 0 ) {
			$id = str_pad( $id, $length, '0', STR_PAD_LEFT );
		}

		$id = implode( '', array_filter( array( $prefix, $id, $suffix ) ) );

		$this->order_meta->update_metadata( 'id', $id );
	}

	/**
	 * Replace [order_*] and [doc_*] date shortcodes in a string.
	 *
	 * @param string $sc String that may contain date shortcodes.
	 * @return string
	 */
	private function do_date_shortcode( $sc ) {
		if ( ! is_string( $sc ) || false === strpos( $sc, '[' ) ) {
			return $sc;
		}

		$order_date      = $this->order->get_date_created();
		$order_timestamp = $order_date ? $order_date->getTimestamp() : null;
		$doc_timestamp   = $this->order_meta->get_metadata( 'timestamp' );

		return preg_replace_callback(
			'/\[(order|doc)_([^\]]+)\]/',
			function ( $matches ) use ( $order_timestamp, $doc_timestamp ) {
				$timestamp = 'order' === $matches[1] ? $order_timestamp : $doc_timestamp;

				if ( empty( $timestamp ) ) {
					return $matches[0];
				}

				return wp_date( $matches[2], (int) $timestamp );
			},
			$sc
		);
	}
}
