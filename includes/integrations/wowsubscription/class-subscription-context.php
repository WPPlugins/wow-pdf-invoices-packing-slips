<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * Reads WowSubscription's document facts for an order.
 *
 * @package WINV\Includes\Integrations\WowSubscription
 */

namespace WINV\Includes\Integrations\WowSubscription;

use WC_Abstract_Order;
use WC_Order;
use WC_Order_Refund;

defined( 'ABSPATH' ) || exit;

/**
 * Calls `wowsub_document_order_context` once per order and request.
 *
 * WowInvoice never reads WowSubscription meta or tables; this filter is the only source.
 */
class SubscriptionContext {

	/**
	 * Context shape version this integration understands.
	 */
	const VERSION = 1;

	/**
	 * Contexts already resolved in this request, keyed by order ID.
	 *
	 * @var array<int,array|null>
	 */
	private static $cache = array();

	/**
	 * Whether WowSubscription answers document questions on this site.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return function_exists( 'has_filter' ) && false !== has_filter( 'wowsub_document_order_context' );
	}

	/**
	 * Get the subscription context of an order. A refund uses its parent order.
	 *
	 * @param WC_Abstract_Order|null $order Order or refund.
	 * @return array|null Context, or null when the order has no subscription items.
	 */
	public static function for_order( $order ) {
		$order = self::source_order( $order );
		if ( ! $order || ! self::is_available() ) {
			return null;
		}

		$order_id = (int) $order->get_id();
		if ( array_key_exists( $order_id, self::$cache ) ) {
			return self::$cache[ $order_id ];
		}

		$context = apply_filters( 'wowsub_document_order_context', null, $order );
		$context = self::is_valid( $context ) ? $context : null;

		self::$cache[ $order_id ] = $context;
		return $context;
	}

	/**
	 * Get what the installed WowSubscription editions can supply.
	 *
	 * @return array{split_plans:bool}
	 */
	public static function capabilities() {
		$capabilities = self::is_available() ? apply_filters( 'wowsub_document_capabilities', array() ) : array();
		return array(
			'split_plans' => is_array( $capabilities ) && ! empty( $capabilities['split_plans'] ),
		);
	}

	/**
	 * Forget cached contexts, for example after an order changes.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = array();
	}

	/**
	 * Resolve the order whose context describes a document.
	 *
	 * @param WC_Abstract_Order|null $order Order or refund.
	 * @return WC_Order|null
	 */
	private static function source_order( $order ) {
		if ( $order instanceof WC_Order_Refund ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order->get_parent_id() ) : null;
		}
		return $order instanceof WC_Order ? $order : null;
	}

	/**
	 * Check that a context has the documented shape.
	 *
	 * @param array|null $context Filter result.
	 * @return bool
	 */
	private static function is_valid( $context ) {
		return is_array( $context )
			&& self::VERSION === (int) ( $context['version'] ?? 0 )
			&& is_array( $context['contracts'] ?? null )
			&& is_array( $context['items'] ?? null )
			&& ! empty( $context['items'] );
	}
}
