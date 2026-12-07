<?php // phpcs:ignore

namespace WINV\Traits;

use WINV\Includes\Documents\DocumentNumberFormatter;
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
				$parent        = wc_get_order( $this->order->get_parent_id() );
				$parent_number = $parent instanceof \WC_Order ? $parent->get_order_number() : $this->order->get_parent_id();
				$id            = $parent_number . '-R' . $this->order->get_id();
			} else {
				$id = $this->order->get_order_number();
			}
			$this->order_meta->update_metadata( 'id', $this->format_id( $id ) );
			return;
		}

		SequentialIdGenerator::issue(
			$this->get_type(),
			fn( $sequence ) => $this->format_id( $sequence ),
			function ( $id, $sequence, $cycle ) {
				$this->order_meta->update_many(
					array(
						'seq'   => $sequence,
						'cycle' => $cycle,
						'id'    => $id,
					)
				);
			}
		);
	}

	/**
	 * Format a sequence or order number with the document's live settings.
	 *
	 * @param int|string $id Number to format.
	 * @return string
	 */
	protected function format_id( $id ): string {
		$order_date = $this->order->get_date_created();
		return DocumentNumberFormatter::format(
			$id,
			(array) $this->get_settings(),
			$order_date ? $order_date->getTimestamp() : 0,
			(int) $this->order_meta->get_metadata( 'timestamp' )
		);
	}
}
