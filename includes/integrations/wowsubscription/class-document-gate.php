<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * Keeps invoices off $0 prepaid delivery orders.
 *
 * @package WINV\Includes\Integrations\WowSubscription
 */

namespace WINV\Includes\Integrations\WowSubscription;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * A prepaid delivery is already paid for by its funding order, so a $0 delivery
 * order never gets an invoice or proforma invoice, even when zero-total invoices are on.
 * A delivery with a fee or tax added (a non-zero total) is invoiced normally.
 */
class DocumentGate {

	/**
	 * Documents that bill the customer.
	 */
	const BILLING_DOCUMENTS = array( 'inv', 'pi' );

	/**
	 * Decide whether a document may be generated.
	 *
	 * @param bool          $should Earlier decision.
	 * @param string        $type   Document type.
	 * @param WC_Order|null $order  Order.
	 * @return bool
	 */
	public static function filter( $should, $type, $order ) {
		if ( ! $should || ! in_array( $type, self::BILLING_DOCUMENTS, true ) || ! $order instanceof WC_Order ) {
			return $should;
		}
		return ! self::is_zero_total_delivery( $order, SubscriptionContext::for_order( $order ) );
	}

	/**
	 * Check whether an order is a prepaid delivery with nothing to bill.
	 *
	 * @param WC_Order   $order   Order.
	 * @param array|null $context Subscription context.
	 * @return bool
	 */
	public static function is_zero_total_delivery( $order, $context ) {
		return is_array( $context )
			&& 'prepaid_delivery' === ( $context['order_kind'] ?? '' )
			&& (float) $order->get_total() <= 0.0;
	}
}
