<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The plugin autoloader uses hyphenated class filenames.
/**
 * Read issued document numbers from the authoritative WooCommerce order store.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

use Automattic\WooCommerce\Utilities\OrderUtil;

defined( 'ABSPATH' ) || exit;

/**
 * Query document identity independently of order status.
 */
final class SequenceLedger {

	/**
	 * Get the authoritative WooCommerce metadata table.
	 *
	 * @return string
	 */
	public static function meta_table(): string {
		return self::storage()[0];
	}

	/**
	 * Identify the authoritative store so migration progress survives a storage switch.
	 *
	 * @return string
	 */
	public static function storage_name(): string {
		return class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ? 'hpos' : 'posts';
	}

	/**
	 * Check for a formatted number, including documents without a saved sequence.
	 *
	 * @param string $type         Document type.
	 * @param string $formatted_id Formatted document number.
	 * @return bool
	 */
	public static function exists( string $type, string $formatted_id ): bool {
		global $wpdb;

		list( $table ) = self::storage();
		$found         = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the authoritative metadata within the sequence lock.
			$wpdb->prepare(
				'SELECT 1 FROM %i WHERE meta_key = %s AND BINARY meta_value = %s LIMIT 1',
				$table,
				OrderMeta::key_for_type( $type, 'id' ),
				$formatted_id
			)
		);
		self::check_query();

		return null !== $found;
	}

	/**
	 * Get the highest sequence still in use in a cycle.
	 *
	 * @param string $type  Document type.
	 * @param int    $cycle Sequence cycle.
	 * @return int
	 */
	public static function floor( string $type, int $cycle ): int {
		global $wpdb;

		list( $table, $order_column ) = self::storage();
		$highest                      = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A cached floor cannot protect against concurrent issuance.
			$wpdb->prepare(
				'SELECT MAX(CAST(seq.meta_value AS SIGNED)) FROM %i AS seq
				INNER JOIN %i AS cycle ON cycle.%i = seq.%i AND cycle.meta_key = %s AND cycle.meta_value = %s
				INNER JOIN %i AS doc ON doc.%i = seq.%i AND doc.meta_key = %s AND doc.meta_value <> %s
				WHERE seq.meta_key = %s',
				$table,
				$table,
				$order_column,
				$order_column,
				OrderMeta::key_for_type( $type, 'cycle' ),
				(string) $cycle,
				$table,
				$order_column,
				$order_column,
				OrderMeta::key_for_type( $type, 'id' ),
				'',
				OrderMeta::key_for_type( $type, 'seq' )
			)
		);
		self::check_query();

		return max( 0, (int) $highest );
	}

	/**
	 * List issued numbers at or above the requested next number.
	 *
	 * @param string $type  Document type.
	 * @param int    $cycle Sequence cycle.
	 * @param int    $from  Inclusive lower bound.
	 * @param int    $limit Maximum number of documents.
	 * @return array
	 */
	public static function blockers( string $type, int $cycle, int $from, int $limit = 10 ): array {
		global $wpdb;

		list( $table, $order_column ) = self::storage();
		$rows                         = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- List blockers directly from the active order store.
			$wpdb->prepare(
				'SELECT DISTINCT seq.%i AS order_id, doc.meta_value AS formatted_id, CAST(seq.meta_value AS SIGNED) AS seq
				FROM %i AS seq
				INNER JOIN %i AS cycle ON cycle.%i = seq.%i AND cycle.meta_key = %s AND cycle.meta_value = %s
				INNER JOIN %i AS doc ON doc.%i = seq.%i AND doc.meta_key = %s AND doc.meta_value <> %s
				WHERE seq.meta_key = %s AND CAST(seq.meta_value AS SIGNED) >= %d
				ORDER BY seq DESC, order_id DESC LIMIT %d',
				$order_column,
				$table,
				$table,
				$order_column,
				$order_column,
				OrderMeta::key_for_type( $type, 'cycle' ),
				(string) $cycle,
				$table,
				$order_column,
				$order_column,
				OrderMeta::key_for_type( $type, 'id' ),
				'',
				OrderMeta::key_for_type( $type, 'seq' ),
				$from,
				max( 0, $limit )
			),
			ARRAY_A
		);
		self::check_query();

		foreach ( $rows as &$row ) {
			$row['order_id'] = (int) $row['order_id'];
			$row['seq']      = (int) $row['seq'];
		}

		return $rows;
	}

	/**
	 * Count issued documents without a usable sequence.
	 *
	 * @param string $type Document type.
	 * @return int
	 */
	public static function unchecked_count( string $type ): int {
		global $wpdb;

		list( $table, $order_column ) = self::storage();
		$count                        = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scan the active order store for issued documents missing a sequence.
			$wpdb->prepare(
				'SELECT COUNT(DISTINCT doc.%i) FROM %i AS doc
				WHERE doc.meta_key = %s AND doc.meta_value <> %s
				AND NOT EXISTS (
					SELECT 1 FROM %i AS seq WHERE seq.%i = doc.%i AND seq.meta_key = %s AND CAST(seq.meta_value AS SIGNED) > %d
				)',
				$order_column,
				$table,
				OrderMeta::key_for_type( $type, 'id' ),
				'',
				$table,
				$order_column,
				$order_column,
				OrderMeta::key_for_type( $type, 'seq' ),
				0
			)
		);
		self::check_query();

		return (int) $count;
	}

	/**
	 * Page through legacy identities, including refunds and trashed orders.
	 *
	 * @param string $type  Document type.
	 * @param int    $after Last processed order ID.
	 * @param int    $limit Maximum candidates.
	 * @return string[]
	 */
	public static function backfill_candidates( string $type, int $after, int $limit ): array {
		global $wpdb;

		list( $table, $order_column ) = self::storage();
		$ids                          = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read migration candidates from the active order store.
			$wpdb->prepare(
				'SELECT DISTINCT doc.%i AS order_id FROM %i AS doc
				WHERE doc.meta_key = %s AND doc.meta_value <> %s AND doc.%i > %d
				AND NOT EXISTS (
					SELECT 1 FROM %i AS checked
					WHERE checked.%i = doc.%i AND checked.meta_key = %s AND checked.meta_value = %s
				)
				AND NOT EXISTS (
					SELECT 1 FROM %i AS seq
					INNER JOIN %i AS cycle ON cycle.%i = seq.%i AND cycle.meta_key = %s AND cycle.meta_value <> %s
					WHERE seq.%i = doc.%i AND seq.meta_key = %s AND CAST(seq.meta_value AS SIGNED) > %d
				)
				ORDER BY order_id ASC LIMIT %d',
				$order_column,
				$table,
				OrderMeta::key_for_type( $type, 'id' ),
				'',
				$order_column,
				$after,
				$table,
				$order_column,
				$order_column,
				OrderMeta::key_for_type( $type, 'seq_checked' ),
				'1',
				$table,
				$table,
				$order_column,
				$order_column,
				OrderMeta::key_for_type( $type, 'cycle' ),
				'',
				$order_column,
				$order_column,
				OrderMeta::key_for_type( $type, 'seq' ),
				0,
				$limit
			)
		);
		self::check_query();

		return $ids;
	}

	/**
	 * Resolve the active metadata table and its owning order column.
	 *
	 * @return array
	 */
	private static function storage(): array {
		global $wpdb;

		if ( 'hpos' === self::storage_name() ) {
			return array( $wpdb->prefix . 'wc_orders_meta', 'order_id' );
		}

		return array( $wpdb->postmeta, 'post_id' );
	}

	/**
	 * Stop issuance and counter changes if the ledger could not be read.
	 *
	 * @throws \RuntimeException If the order store could not be queried.
	 * @return void
	 */
	private static function check_query(): void {
		global $wpdb;

		if ( $wpdb->last_error ) {
			throw new \RuntimeException( esc_html__( 'Could not read the issued document numbers.', 'wow-pdf-invoices-packing-slips' ) );
		}
	}
}
