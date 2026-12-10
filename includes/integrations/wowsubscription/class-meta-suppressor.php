<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * Hides WowSubscription's own line details while a document renders.
 *
 * @package WINV\Includes\Integrations\WowSubscription
 */

namespace WINV\Includes\Integrations\WowSubscription;

use WC_Order;
use WC_Order_Item;

defined( 'ABSPATH' ) || exit;

/**
 * Drops the formatted-meta rows WowSubscription owns, only for the duration of one callback.
 *
 * WooCommerce emails, My Account and the admin order screen are unaffected.
 */
class MetaSuppressor {

	/**
	 * Owned formatted-meta keys, keyed by order item ID.
	 *
	 * @var array<int,array<int|string,bool>>
	 */
	private $owned;

	/**
	 * Parent order, used to resolve refund lines to the lines they refund.
	 *
	 * @var WC_Order|null
	 */
	private $order;

	/**
	 * Stored meta keys of owned rows, keyed by original order item ID.
	 *
	 * @var array<int,array<string,bool>>
	 */
	private $owned_keys = array();

	/**
	 * Create a suppressor from a subscription context.
	 *
	 * @param array|null    $context Subscription context.
	 * @param WC_Order|null $order   Parent order.
	 */
	public function __construct( $context, $order = null ) {
		$this->order = $order instanceof WC_Order ? $order : null;
		$this->owned = array();
		foreach ( (array) ( $context['items'] ?? array() ) as $item_id => $facts ) {
			$ids = (array) ( $facts['owned_meta_ids'] ?? array() );
			if ( ! empty( $ids ) ) {
				$this->owned[ (int) $item_id ] = array_fill_keys( $ids, true );
			}
		}
	}

	/**
	 * Run a callback with owned details hidden. The filter is always removed afterwards.
	 *
	 * @param callable $callback Work that builds document rows.
	 * @return mixed The callback's result.
	 */
	public function run( callable $callback ) {
		if ( empty( $this->owned ) || ! function_exists( 'add_filter' ) ) {
			return call_user_func( $callback );
		}

		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'filter' ), 999, 2 );
		try {
			return call_user_func( $callback );
		} finally {
			remove_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'filter' ), 999 );
		}
	}

	/**
	 * Drop owned rows from one item's formatted meta.
	 *
	 * @param array              $formatted Formatted meta keyed by meta ID or display key.
	 * @param WC_Order_Item|null $item      Item being displayed.
	 * @return array
	 */
	public function filter( $formatted, $item = null ) {
		if ( ! is_array( $formatted ) || ! $item instanceof WC_Order_Item ) {
			return $formatted;
		}

		$item_id = (int) $item->get_id();
		if ( isset( $this->owned[ $item_id ] ) ) {
			return array_diff_key( $formatted, $this->owned[ $item_id ] );
		}

		// A refund line copies the refunded line's meta under new IDs; match by stored key.
		$original_id = (int) $item->get_meta( '_refunded_item_id', true );
		if ( $original_id < 1 || ! isset( $this->owned[ $original_id ] ) ) {
			return $formatted;
		}
		$keys = $this->owned_keys( $original_id );
		foreach ( $formatted as $key => $meta ) {
			if ( isset( $this->owned[ $original_id ][ $key ] ) || ( is_object( $meta ) && isset( $keys[ (string) ( $meta->key ?? '' ) ] ) ) ) {
				unset( $formatted[ $key ] );
			}
		}
		return $formatted;
	}

	/**
	 * Stored meta keys of the owned rows on an original line.
	 *
	 * @param int $item_id Original order item ID.
	 * @return array<string,bool>
	 */
	private function owned_keys( $item_id ) {
		if ( isset( $this->owned_keys[ $item_id ] ) ) {
			return $this->owned_keys[ $item_id ];
		}
		$keys = array();
		$item = $this->order ? $this->order->get_item( $item_id ) : null;
		if ( $item instanceof WC_Order_Item ) {
			foreach ( $item->get_meta_data() as $meta ) {
				if ( null !== $meta->id && isset( $this->owned[ $item_id ][ (int) $meta->id ] ) ) {
					$keys[ (string) $meta->key ] = true;
				}
			}
		}
		$this->owned_keys[ $item_id ] = $keys;
		return $keys;
	}
}
