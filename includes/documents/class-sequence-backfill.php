<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Plugin autoloader naming convention.
/**
 * Backfill sequence metadata without modifying issued numbers or dates.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

use RuntimeException;
use WINV\Includes\DB;
use WINV\Includes\Mcp\Configuration;

defined( 'ABSPATH' ) || exit;

/**
 * Process legacy document numbers in Action Scheduler.
 */
final class SequenceBackfill {

	public const HOOK = 'winv_backfill_document_sequences';

	private const GROUP      = 'wow-invoice';
	private const BATCH_SIZE = 200;

	/**
	 * Queue any pending migration for the active order store.
	 *
	 * @return void
	 */
	public static function maybe_schedule(): void {
		if ( ! function_exists( 'as_enqueue_async_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			return;
		}

		$store = SequenceLedger::storage_name();
		foreach ( DocumentRegistry::get_custom_id_supported_documents() as $doc_type ) {
			$cursor = get_option( self::progress_key( $doc_type, $store ), '0' );
			if ( 'done' !== $cursor ) {
				self::enqueue( $doc_type, $store, (int) $cursor );
			}
		}
	}

	/**
	 * Fill at most one page of legacy identities for one document type.
	 *
	 * @param string $doc_type Document type.
	 * @param string $store    Authoritative store when the action was scheduled.
	 * @param int    $after    Last order ID processed.
	 * @throws RuntimeException If a batch cannot be completed.
	 * @return void
	 */
	public static function run_batch( string $doc_type, string $store, int $after ): void {
		if ( SequenceLedger::storage_name() !== $store || ! in_array( $doc_type, DocumentRegistry::get_custom_id_supported_documents(), true ) ) {
			return;
		}

		$key = self::progress_key( $doc_type, $store );
		if ( get_option( $key, '0' ) !== (string) $after ) {
			return;
		}

		$ids = SequenceLedger::backfill_candidates( $doc_type, $after, self::BATCH_SIZE );
		foreach ( $ids as $order_id ) {
			$saved = Configuration::lock(
				static function () use ( $doc_type, $order_id, $store ) {
					if ( SequenceLedger::storage_name() !== $store ) {
						return false;
					}
					self::backfill_document( $doc_type, (int) $order_id );
					return true;
				}
			);
			if ( true !== $saved ) {
				throw new RuntimeException( esc_html__( 'Could not backfill document numbering metadata.', 'wow-pdf-invoices-packing-slips' ) );
			}
		}

		$next     = self::BATCH_SIZE === count( $ids ) ? (string) end( $ids ) : 'done';
		$advanced = Configuration::lock(
			static function () use ( $key, $after, $next ) {
				if ( Configuration::get( $key, '0' ) !== (string) $after ) {
					return false;
				}
				Configuration::put( $key, $next );
				return true;
			}
		);
		if ( is_wp_error( $advanced ) ) {
			throw new RuntimeException( esc_html__( 'Could not save document numbering backfill progress.', 'wow-pdf-invoices-packing-slips' ) );
		}
		if ( $advanced && 'done' !== $next ) {
			self::enqueue( $doc_type, $store, (int) $next );
		}
	}

	/**
	 * Inspect one legacy identity under the same lock as issuance and deletion.
	 *
	 * @param string $doc_type Document type.
	 * @param int    $order_id Order or refund ID.
	 * @throws RuntimeException If WooCommerce did not persist the metadata.
	 * @return void
	 */
	private static function backfill_document( string $doc_type, int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$order->read_meta_data( true );
		$meta     = new OrderMeta( $order, $doc_type );
		$number   = (string) $meta->get_metadata( 'id', '' );
		$sequence = (int) $meta->get_metadata( 'seq' );
		if ( '' === $number || $meta->has_metadata( 'removed' ) || $meta->has_metadata( 'seq_checked' ) || ( $sequence > 0 && $meta->has_metadata( 'cycle' ) ) ) {
			return;
		}

		$current   = (array) DB::get_instance()->get_data( $doc_type );
		$snapshot  = (array) $meta->get_metadata( 'data', array() );
		$timestamp = (int) $meta->get_metadata( 'timestamp' );
		if ( $sequence < 1 ) {
			$settings        = array_replace( $current, $snapshot );
			$order_date      = $order->get_date_created();
			$order_time      = $order_date ? $order_date->getTimestamp() : 0;
			$is_order_number = 'order' === ( $settings['numberType'] ?? '' );
			if ( ! isset( $snapshot['numberType'] ) && $order instanceof \WC_Order ) {
				$order_number    = DocumentNumberFormatter::format( $order->get_order_number(), $settings, $order_time, $timestamp );
				$is_order_number = $is_order_number || $number === $order_number;
			}
			if ( ! $is_order_number ) {
				$sequence = DocumentNumberFormatter::parse_sequence( $number, $settings, $order_time, $timestamp );
			}
		}

		$values = $sequence > 0
			? array(
				'cycle' => self::cycle( $doc_type, $current, $timestamp ),
				'seq'   => $sequence,
			)
			: array( 'seq_checked' => 1 );
		$meta->update_many( $values, true );
		$order->read_meta_data( true );
		foreach ( $values as $field => $value ) {
			if ( ! $meta->has_metadata( $field ) || $value !== (int) $meta->get_metadata( $field ) ) {
				throw new RuntimeException( esc_html__( 'Could not backfill document numbering metadata.', 'wow-pdf-invoices-packing-slips' ) );
			}
		}
	}

	/**
	 * Determine which numbering cycle owned the legacy identity.
	 *
	 * @param string $doc_type  Document type.
	 * @param array  $settings  Current document settings.
	 * @param int    $timestamp Stored document date.
	 * @return int
	 */
	private static function cycle( string $doc_type, array $settings, int $timestamp ): int {
		$cycle = SequentialIdGenerator::current_cycle( $doc_type );
		if ( 'none' === ( $settings['yearlyResetMonth'] ?? 'none' ) ) {
			return $cycle;
		}

		$boundary = SequentialIdGenerator::latest_reset_time( $doc_type );
		return $timestamp > 0 && $timestamp >= $boundary ? $cycle : 0;
	}

	/**
	 * Resolve the storage-specific progress option for a document type.
	 *
	 * @param string $doc_type Document type.
	 * @param string $store    WooCommerce order store.
	 * @return string
	 */
	private static function progress_key( string $doc_type, string $store ): string {
		return 'winv_sequence_backfill_' . $store . '_' . $doc_type;
	}

	/**
	 * Queue a page once. A different cursor can queue while the current page is running.
	 *
	 * @param string $doc_type Document type.
	 * @param string $store    WooCommerce order store.
	 * @param int    $after    Last processed order ID.
	 * @return void
	 */
	private static function enqueue( string $doc_type, string $store, int $after ): void {
		$args = array( $doc_type, $store, $after );
		if ( ! as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, $args, self::GROUP, true );
		}
	}
}
