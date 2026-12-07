<?php //phpcs:ignore

namespace WINV\Includes\Documents;

use WC_Order;
use WC_Order_Refund;

defined( 'ABSPATH' ) || exit;

/**
 * Order Meta
 */
class OrderMeta {

	/**
	 * Supported product sorting modes.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const PRODUCT_SORTING_CONFIG = array(
		'name_asc'  => array(
			'field'     => 'name',
			'direction' => 'asc',
		),
		'name_desc' => array(
			'field'     => 'name',
			'direction' => 'desc',
		),
		'sku_asc'   => array(
			'field'     => 'sku',
			'direction' => 'asc',
		),
		'sku_desc'  => array(
			'field'     => 'sku',
			'direction' => 'desc',
		),
	);

	/**
	 * Meta keys
	 *
	 * @var array
	 */
	private static $keys = array(
		'id'               => 'id',
		'seq'              => 'seq',
		'seq_checked'      => 'seq_checked',
		'cycle'            => 'seq_cycle',
		'removed'          => 'removed',
		'data'             => 'settings',
		'timestamp'        => 'timestamp',
		'reset_count'      => 'reset_count',
		'dl_count'         => 'dl_count',
		'hash'             => 'hash',
		'tracking_started' => 'mcp_tracking_started',
		'original_at'      => 'mcp_original_at',
		'delivered'        => 'mcp_delivered',
		'print_assertion'  => 'mcp_print_assertion',
	);

	/**
	 * Order
	 *
	 * @var WC_Order|WC_Order_Refund
	 */
	private $order;

	/**
	 * Doc type
	 *
	 * @var string
	 */
	private $doc_type;

	/**
	 * Constructor
	 *
	 * @param WC_Order|WC_Order_Refund $order The order object.
	 * @param string                   $doc_type The document type.
	 */
	public function __construct( $order, $doc_type ) {
		$this->order    = $order;
		$this->doc_type = $doc_type;
	}

	/**
	 * Get Order meta key
	 *
	 * @param string $key The key to retrieve.
	 * @return string|null
	 */
	public function get_key( $key ) {
		return self::key_for_type( $this->doc_type, $key );
	}

	/**
	 * Resolve a document meta key without loading an order.
	 *
	 * @param string $doc_type Document type.
	 * @param string $key      Document meta key.
	 * @return string
	 */
	public static function key_for_type( $doc_type, $key ) {
		if ( isset( self::$keys[ $key ] ) ) {
			return "_winv_{$doc_type}_" . self::$keys[ $key ];
		}

		return $key;
	}

	/**
	 * Get Invoice ID meta key
	 *
	 * @return string
	 */
	public static function get_invoice_id_key() {
		return self::key_for_type( 'inv', 'id' );
	}

	/**
	 * Get order metadata
	 *
	 * @param string $key The key to retrieve.
	 * @param mixed  $default_value Default value if key does not exist.
	 * @return mixed
	 */
	public function get_metadata( $key, $default_value = null ) {
		$meta_key = $this->get_key( $key );
		if ( $meta_key ) {
			$value = $this->order->get_meta( $meta_key, true );
			if ( ! empty( $value ) || ( 'cycle' === $key && in_array( $value, array( 0, '0' ), true ) ) ) {
				return $value;
			}
		}
		return $default_value;
	}

	/**
	 * Check if order has metadata
	 *
	 * @param string $key The key to check.
	 * @return boolean
	 */
	public function has_metadata( $key ) {
		return '' !== $this->get_metadata( $key, '' );
	}

	/**
	 * Update order metadata
	 *
	 * @param string $key The key to update.
	 * @param mixed  $value The value to set.
	 * @return void
	 */
	public function update_metadata( $key, $value ) {
		$this->update_many( array( $key => $value ) );
	}

	/**
	 * Update several document fields in a single order save.
	 *
	 * @param array $values        Document meta values keyed by field name.
	 * @param bool  $metadata_only Save only metadata during a migration.
	 * @return void
	 */
	public function update_many( array $values, bool $metadata_only = false ) {
		$updated = false;
		foreach ( $values as $key => $value ) {
			$meta_key = $this->get_key( $key );
			if ( $meta_key ) {
				$this->order->update_meta_data( $meta_key, $value );
				$updated = true;
			}
		}
		if ( $updated && $metadata_only ) {
			$this->order->save_meta_data();
		} elseif ( $updated ) {
			$this->save();
		}
	}

	/**
	 * Delete order meta data
	 *
	 * @param string $key The key to delete.
	 * @return void
	 */
	public function delete_metadata( $key ) {
		$this->delete_many( array( $key ) );
	}

	/**
	 * Delete several document fields in a single order save.
	 *
	 * @param array $keys Document meta keys to delete.
	 * @return void
	 */
	public function delete_many( array $keys ) {
		$deleted = false;
		foreach ( $keys as $key ) {
			$meta_key = $this->get_key( $key );
			if ( $meta_key ) {
				$this->order->delete_meta_data( $meta_key );
				$deleted = true;
			}
		}
		if ( $deleted ) {
			$this->save();
		}
	}

	/**
	 * Persist through the order's authoritative WooCommerce data store.
	 *
	 * @return void
	 */
	private function save() {
		if ( $this->order instanceof WC_Order_Refund ) {
			$this->order->save_meta_data();
		} else {
			$this->order->save();
		}
	}

	/**
	 * Normalize product sorting mode.
	 *
	 * @param mixed $sorting Sorting value.
	 * @return string
	 */
	public static function normalize_product_sorting( $sorting ) {
		$sorting = sanitize_key( (string) $sorting );

		if ( isset( self::PRODUCT_SORTING_CONFIG[ $sorting ] ) ) {
			return $sorting;
		}

		return '';
	}

	/**
	 * Sort prepared product rows for document output.
	 *
	 * @param array $items Prepared product rows.
	 * @param mixed $sorting Sorting value.
	 * @return array
	 */
	public static function sort_prepared_product_rows( array $items, $sorting ) {
		$sorting = self::normalize_product_sorting( $sorting );

		if ( '' === $sorting || count( $items ) < 2 ) {
			return array_values( $items );
		}

		$config    = self::PRODUCT_SORTING_CONFIG[ $sorting ];
		$direction = 'desc' === $config['direction'] ? -1 : 1;
		$indexed   = array();

		foreach ( array_values( $items ) as $index => $item ) {
			$indexed[] = array(
				'index' => $index,
				'item'  => $item,
			);
		}

		usort(
			$indexed,
			static function ( array $left, array $right ) use ( $config, $direction ) {
				$field       = $config['field'];
				$left_value  = self::normalize_sortable_value( $left['item'][ $field ] ?? '' );
				$right_value = self::normalize_sortable_value( $right['item'][ $field ] ?? '' );
				$comparison  = strnatcasecmp( $left_value, $right_value );

				if ( 0 !== $comparison ) {
					return $comparison * $direction;
				}

				return $left['index'] <=> $right['index'];
			}
		);

		return array_map(
			static function ( array $entry ) {
				return $entry['item'];
			},
			$indexed
		);
	}

	/**
	 * Normalize values before sorting.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function normalize_sortable_value( $value ) {
		$value = trim( wp_strip_all_tags( (string) $value ) );

		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $value, 'UTF-8' );
		}

		return strtolower( $value );
	}
}
