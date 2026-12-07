<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Plugin autoloader naming convention.
/**
 * Delete and restore an individual order document.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\DB;
use WINV\Includes\Documents\Abstracts\BaseNumberedDocument;
use WINV\Includes\Mcp\Configuration;
use WINV\Includes\Mcp\IssuedFiles;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinate document deletion, including a guarded sequence rollback.
 */
final class DocumentDeletion {

	private const FIELDS = array(
		'id',
		'seq',
		'seq_checked',
		'cycle',
		'data',
		'timestamp',
		'hash',
		'reset_count',
		'dl_count',
		'tracking_started',
		'original_at',
		'delivered',
		'print_assertion',
	);

	/**
	 * Return the document types that may be deleted.
	 *
	 * @return string[]
	 */
	public static function types(): array {
		$registered = DocumentRegistry::get_types();

		/**
		 * Filter the registered document types eligible for deletion.
		 *
		 * @param string[] $types Eligible document types.
		 */
		$allowed = apply_filters( 'winv_deletable_document_types', $registered );

		return array_values( array_intersect( $registered, array_filter( (array) $allowed, 'is_string' ) ) );
	}

	/**
	 * Check order-level access, using the parent order for a refund.
	 *
	 * @param WC_Order|WC_Order_Refund $order Document record.
	 * @return bool
	 */
	public static function can_edit( $order ): bool {
		$parent = self::parent_order( $order );
		return $parent instanceof WC_Order && current_user_can( 'edit_shop_orders' ) // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			&& current_user_can( 'edit_shop_order', $parent->get_id() ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce order-level capability.
	}

	/**
	 * Inspect the persisted identity and its deletion consequences.
	 *
	 * @param WC_Order|WC_Order_Refund $order Document record.
	 * @param string                   $type  Document type.
	 * @return array
	 */
	public static function inspect( $order, string $type ): array {
		$order->read_meta_data( true );
		$meta     = new OrderMeta( $order, $type );
		$number   = (string) $meta->get_metadata( 'id', '' );
		$sequence = (int) $meta->get_metadata( 'seq' );
		$cycle    = $meta->get_metadata( 'cycle' );
		$mode     = self::mode( $type, $sequence );
		$gap      = false;
		if ( 'sequence' === $mode ) {
			if ( $sequence < 1 || null === $cycle ) {
				$gap = 'unknown';
			} else {
				$state = SequentialIdGenerator::preview_state( $type );
				$gap   = $sequence !== $state['next'] - 1 || (int) $cycle !== $state['cycle'];
				if ( ! $gap ) {
					foreach ( SequenceLedger::blockers( $type, (int) $cycle, $sequence, 2 ) as $row ) {
						if ( $row['order_id'] !== $order->get_id() || $row['seq'] > $sequence ) {
							$gap = true;
							break;
						}
					}
				}
			}
		}

		/**
		 * Add reasons that this particular document cannot be deleted.
		 *
		 * @param array                   $blockers Deletion blockers, with code and message.
		 * @param WC_Order|WC_Order_Refund $order    Document record.
		 * @param string                  $type     Document type.
		 */
		$blockers = apply_filters( 'winv_document_delete_blockers', array(), $order, $type );

		return array(
			'number'    => $number,
			'sequence'  => $sequence > 0 ? $sequence : null,
			'mode'      => $mode,
			'gap'       => $gap,
			'delivered' => $meta->has_metadata( 'delivered' ),
			'issued'    => '' !== $number || $meta->has_metadata( 'timestamp' ),
			'removed'   => $meta->has_metadata( 'removed' ),
			'blockers'  => array_values( (array) $blockers ),
		);
	}

	/**
	 * Delete a document or return the fresh inspection when confirmation is needed.
	 *
	 * @param WC_Order|WC_Order_Refund $order         Document record.
	 * @param string                   $type          Document type.
	 * @param bool                     $expect_no_gap Whether the caller confirmed a gap-free deletion.
	 * @return array|WP_Error
	 */
	public static function delete( $order, string $type, bool $expect_no_gap ) {
		if ( ! in_array( $type, self::types(), true ) ) {
			return self::error( 'document_not_deletable', __( 'This document cannot be deleted.', 'wow-pdf-invoices-packing-slips' ), 404 );
		}

		return Configuration::lock(
			static function () use ( $order, $type, $expect_no_gap ) {
				$may_have_original = false;
				$inspection        = Configuration::transaction(
					static function () use ( $order, $type, $expect_no_gap, &$may_have_original ) {
						$inspection = self::inspect( $order, $type );
						if ( $inspection['removed'] || ! $inspection['issued'] ) {
							return self::error( 'document_not_issued', __( 'This document is no longer issued.', 'wow-pdf-invoices-packing-slips' ), 404 );
						}
						if ( $inspection['blockers'] ) {
							return self::error( 'document_delete_blocked', __( 'This document cannot be deleted.', 'wow-pdf-invoices-packing-slips' ), 409, $inspection );
						}
						if ( $expect_no_gap && false !== $inspection['gap'] ) {
							return self::error( 'document_gap_changed', __( 'Deleting this document now leaves a gap. Review the updated confirmation.', 'wow-pdf-invoices-packing-slips' ), 409, $inspection );
						}

						$meta              = new OrderMeta( $order, $type );
						$may_have_original = $meta->has_metadata( 'original_at' ) || $meta->has_metadata( 'tracking_started' );
						$order->update_meta_data( $meta->get_key( 'removed' ), time() );
						$meta->delete_many( self::FIELDS );
						$order->read_meta_data( true );
						foreach ( self::FIELDS as $field ) {
							if ( $meta->has_metadata( $field ) ) {
								return self::error( 'document_delete_failed', __( 'Could not clear the document metadata.', 'wow-pdf-invoices-packing-slips' ), 500 );
							}
						}
						if ( ! $meta->has_metadata( 'removed' ) ) {
							return self::error( 'document_delete_failed', __( 'Could not record the deletion.', 'wow-pdf-invoices-packing-slips' ), 500 );
						}

						if ( 'sequence' === $inspection['mode'] && false === $inspection['gap'] ) {
							$next   = $inspection['sequence'];
							$result = SequentialIdGenerator::set_next( $type, $next, $next + 1, 'delete' );
							if ( is_wp_error( $result ) ) {
								return $result;
							}
						}

						return $inspection;
					},
					array( SequenceLedger::meta_table() )
				);
				if ( is_wp_error( $inspection ) ) {
					$order->read_meta_data( true );
					return $inspection;
				}

				DocumentSettingsResolver::forget( (int) $order->get_id(), $type );
				$cleaned = ! $may_have_original || IssuedFiles::forget( $order, $type );
				self::add_order_note( $order, $type, $inspection );
				do_action( 'winv_document_deleted', $order, $type, $inspection );

				return $inspection + array(
					'deleted'         => true,
					'cleanup_pending' => ! $cleaned,
				);
			}
		);
	}

	/**
	 * Clear the deletion marker so the next explicit document request can issue it.
	 *
	 * @param WC_Order|WC_Order_Refund $order Document record.
	 * @param string                   $type  Document type.
	 * @return bool
	 */
	public static function restore( $order, string $type ): bool {
		if ( ! in_array( $type, self::types(), true ) ) {
			return false;
		}

		return true === Configuration::lock(
			static function () use ( $order, $type ) {
				$order->read_meta_data( true );
				$meta = new OrderMeta( $order, $type );
				if ( ! $meta->has_metadata( 'removed' ) ) {
					return true;
				}
				if ( ! IssuedFiles::forget( $order, $type ) ) {
					return false;
				}

				$meta->delete_metadata( 'removed' );
				$order->read_meta_data( true );
				DocumentSettingsResolver::forget( (int) $order->get_id(), $type );

				return ! $meta->has_metadata( 'removed' );
			}
		);
	}

	/**
	 * Resolve the mode of an issued document.
	 *
	 * @param string $type     Document type.
	 * @param int    $sequence Stored sequence, if known.
	 * @return string
	 */
	private static function mode( string $type, int $sequence ): string {
		$class = DocumentRegistry::get_definition( $type )['class'] ?? '';
		if ( ! is_a( $class, BaseNumberedDocument::class, true ) ) {
			return 'none';
		}
		$settings = DB::get_instance()->get_data( $type );
		return ! $sequence && 'order' === ( $settings['numberType'] ?? '' ) ? 'order' : 'sequence';
	}

	/**
	 * Select the ordinary order used for permissions and private notes.
	 *
	 * @param WC_Order|WC_Order_Refund $order Document record.
	 * @return WC_Order|false
	 */
	private static function parent_order( $order ) {
		return $order instanceof WC_Order_Refund ? wc_get_order( $order->get_parent_id() ) : $order;
	}

	/**
	 * Record the document number and deletion outcome in the private order notes.
	 *
	 * @param WC_Order|WC_Order_Refund $order      Document record.
	 * @param string                   $type       Document type.
	 * @param array                    $inspection State before deletion.
	 * @return void
	 */
	private static function add_order_note( $order, string $type, array $inspection ): void {
		$parent = self::parent_order( $order );
		if ( ! $parent instanceof WC_Order ) {
			return;
		}
		$label    = DocumentRegistry::get_definition( $type )['label'] ?? $type;
		$document = trim( $label . ' ' . $inspection['number'] );
		$user     = wp_get_current_user();
		$note     = sprintf(
			/* translators: 1: document name and number, 2: merchant's display name. */
			__( '%1$s deleted by %2$s.', 'wow-pdf-invoices-packing-slips' ),
			$document,
			$user->display_name ? $user->display_name : __( 'System', 'wow-pdf-invoices-packing-slips' )
		);
		if ( 'sequence' === $inspection['mode'] ) {
			if ( false === $inspection['gap'] ) {
				$note .= ' ' . __( 'The next number can be reused.', 'wow-pdf-invoices-packing-slips' );
			} elseif ( $inspection['sequence'] ) {
				/* translators: %d: plain sequence number. */
				$note .= ' ' . sprintf( __( 'A gap was left at #%d.', 'wow-pdf-invoices-packing-slips' ), $inspection['sequence'] );
			} else {
				$note .= ' ' . __( 'The sequence position was unknown.', 'wow-pdf-invoices-packing-slips' );
			}
		}
		$parent->add_order_note( sanitize_text_field( $note ) );
	}

	/**
	 * Build a deletion error with an optional updated inspection.
	 *
	 * @param string $code       Error code.
	 * @param string $message    Error message.
	 * @param int    $status     HTTP status.
	 * @param array  $inspection Current deletion state.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status, array $inspection = array() ): WP_Error {
		return new WP_Error(
			$code,
			$message,
			array(
				'status'     => $status,
				'inspection' => $inspection,
			)
		);
	}
}
