<?php
/** Storage-portable order and refund discovery and staff print assertions. */

namespace WINV\Includes\Mcp;

use WINV\Includes\Documents\Abstracts\NumberedDocument;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\OrderMeta;

defined( 'ABSPATH' ) || exit;

final class OrderDocuments {
	public static function resolve( int $id, string $type, ?int $refund_id = null, bool $default_refund = false ) {
		$order = isset( Documents::types()[ $type ] ) ? wc_get_order( $id ) : null;
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || $order->has_status( array( 'trash', 'checkout-draft', 'draft', 'auto-draft' ) ) ) {
			return Access::error( 'not_found', 404 );
		}
		$refund = null;
		if ( 'cn' === $type ) {
			$refund = $refund_id ? wc_get_order( $refund_id ) : null;
			if ( ! $refund_id && $default_refund ) {
				$refund = $order->get_refunds()[0] ?? null;
				if ( ! $refund ) {
					return new \WP_Error( 'refund_required', 'This order has no refund to preview. Provide the ID or editor link of a refunded order.', array( 'status' => 422 ) );
				}
			}
			if ( ! $refund instanceof \WC_Order_Refund || $id !== (int) $refund->get_parent_id() ) {
				return new \WP_Error( 'refund_required', 'Provide an exact refund ID belonging to this order.', array( 'status' => 422 ) );
			}
		} elseif ( $refund_id ) {
			return Access::error( 'invalid_input' );
		}
		return array( 'order' => $order, 'refund' => $refund );
	}

	public static function describe( array $context, string $type ): array {
		$order = $context['order'];
		$record = $context['refund'] ?? $order;
		$meta = new OrderMeta( $record, $type );
		$timestamp = (int) $meta->get_metadata( 'timestamp' );
		$tracking = $meta->has_metadata( 'tracking_started' );
		$delivered = $meta->get_metadata( 'delivered' );
		$printed = $meta->get_metadata( 'print_assertion' );
		$definition = Documents::types()[ $type ];
		$class = $definition['class'];
		$doc = new $class( $record, false, array(), false, false );
		$eligible = DocumentService::is_document_published( $type ) && ! $meta->has_metadata( 'removed' ) && $doc->should_generate();
		$original = (int) $meta->get_metadata( 'original_at' );
		$issued = $timestamp > 0 || $meta->has_metadata( 'id' );
		$legacy_aggregate = 'cn' === $type && ( new OrderMeta( $order, $type ) )->has_metadata( 'timestamp' );

		return array(
			'orderId' => $order->get_id(),
			'refundId' => $context['refund'] ? $record->get_id() : null,
			'documentType' => $type,
			'orderStatus' => $order->get_status(),
			'createdAt' => $record->get_date_created() ? $record->get_date_created()->getTimestamp() : null,
			'eligible' => $eligible,
			'issued' => $issued,
			'issuedAt' => $timestamp ?: null,
			'originalRecorded' => $original && $original + 30 * DAY_IN_SECONDS > time(),
			'aggregateCreditNoteExists' => $legacy_aggregate,
			'canRegenerate' => $eligible && $issued && ! $legacy_aggregate && ( ! $doc instanceof NumberedDocument || $meta->has_metadata( 'id' ) ),
			'legacyRenderCount' => (int) $meta->get_metadata( 'dl_count' ),
			'delivery' => $delivered ? 'served' : ( $tracking ? 'none_recorded' : 'unknown' ),
			'lastPdfResponseAt' => $delivered ? (int) $delivered : null,
			'printing' => is_array( $printed ) ? ( $printed['printed'] ? 'confirmed' : 'corrected' ) : ( $tracking ? 'none_recorded' : 'unknown' ),
			'printAssertion' => $printed ?: null,
			'revision' => Settings::revision( array( $record->get_id(), $type, $timestamp, $meta->get_metadata( 'id' ), $printed ) ),
		);
	}

	public static function query( array $input, int $limit = 25 ) {
		$type = $input['documentType'];
		if ( ! isset( Documents::types()[ $type ] ) ) {
			return Access::error( 'not_found', 404 );
		}
		$statuses = array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft', 'wc-trash' ) );
		if ( isset( $input['statuses'] ) && array_diff( $input['statuses'], $statuses ) ) {
			return Access::error( 'invalid_input' );
		}
		$dates = array();
		foreach ( array( 'from', 'to' ) as $bound ) {
			if ( isset( $input[ $bound ] ) ) {
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $input[ $bound ], wp_timezone() );
				if ( ! $date || $date->format( 'Y-m-d' ) !== $input[ $bound ] ) {
					return Access::error( 'invalid_input' );
				}
				$dates[ $bound ] = 'to' === $bound ? $date->modify( '+1 day' )->getTimestamp() - 1 : $date->getTimestamp();
			}
		}
		if ( isset( $dates['from'], $dates['to'] ) && $dates['from'] > $dates['to'] ) {
			return Access::error( 'invalid_input' );
		}
		$is_refund = 'cn' === $type;
		$parent_statuses = $input['statuses'] ?? array_values( $statuses );
		$args = array(
			'type' => $is_refund ? 'shop_order_refund' : 'shop_order',
			'status' => $is_refund ? array( 'wc-completed', 'wc-refunded' ) : $parent_statuses,
			'limit' => $limit,
			'paged' => $input['page'] ?? 1,
			'paginate' => true,
			'orderby' => 'ID',
			'order' => 'DESC',
		);
		if ( $dates ) {
			$args['date_created'] = isset( $dates['from'], $dates['to'] ) ? $dates['from'] . '...' . $dates['to'] : ( isset( $dates['from'] ) ? '>=' . $dates['from'] : '<=' . $dates['to'] );
		}
		if ( ! $is_refund && isset( $input['paymentMethod'] ) ) {
			$args['payment_method'] = $input['paymentMethod'];
		}
		$results = wc_get_orders( $args );
		$rows = array();
		foreach ( $results->orders as $record ) {
			$order = $is_refund && $record instanceof \WC_Order_Refund ? wc_get_order( $record->get_parent_id() ) : $record;
			if ( ! $order instanceof \WC_Order || ! in_array( 'wc-' . $order->get_status(), $parent_statuses, true )
				|| ( ! empty( $input['skipFreeOrders'] ) && (float) $order->get_total() <= 0 )
				|| ( isset( $input['paymentMethod'] ) && $input['paymentMethod'] !== $order->get_payment_method() ) ) {
				continue;
			}
			$row = self::describe( array( 'order' => $order, 'refund' => $is_refund ? $record : null ), $type );
			if ( ! $row['eligible'] && ! $row['issued'] ) {
				continue;
			}
			foreach ( array( 'issued', 'delivery', 'printing' ) as $filter ) {
				if ( isset( $input[ $filter ] ) && $input[ $filter ] !== $row[ $filter ] ) {
					continue 2;
				}
			}
			$rows[] = $row;
		}
		return array( 'documents' => $rows, 'page' => $args['paged'], 'more' => $args['paged'] < $results->max_num_pages );
	}

	public static function listing( array $input ) {
		return self::query( $input, $input['pageSize'] ?? 20 );
	}

	public static function delivered( int $id, string $type ): void {
		if ( ! IssuedFiles::enabled() || ! in_array( $type, TemplateCatalog::TYPES, true ) ) {
			return;
		}
		try {
			Configuration::lock( static function () use ( $id, $type ) {
				$order = wc_get_order( $id );
				if ( $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
					$order->read_meta_data( true );
					$meta = new OrderMeta( $order, $type );
					if ( ! $meta->has_metadata( 'removed' ) ) {
						$meta->update_metadata( 'delivered', time() );
					}
				}
			} );
		} catch ( \Throwable $error ) {
			// Activity recording cannot prevent the PDF response.
		}
	}

	public static function printed( array $input, array $principal ) {
		return Configuration::lock( static function () use ( $input, $principal ) {
			if ( ! Access::still_authorized( $principal, 'order-activity' ) ) {
				return Access::error( 'permission_denied', 403 );
			}
			$type = $input['documentType'];
			$context = self::resolve( $input['orderId'], $type, $input['refundId'] ?? null );
			if ( is_wp_error( $context ) ) {
				return $context;
			}
			$record = $context['refund'] ?? $context['order'];
			$record->read_meta_data( true );
			$row = self::describe( $context, $type );
			if ( ! $row['issued'] ) {
				return Access::error( 'document_unavailable', 409 );
			}
			if ( ! hash_equals( $row['revision'], $input['expectedRevision'] ) ) {
				return SettingsChanges::stale();
			}
			$meta = new OrderMeta( $record, $type );
			$meta->update_metadata( 'print_assertion', array( 'printed' => $input['printed'], 'actorId' => $principal['user_id'], 'time' => time() ) );
			return self::describe( $context, $type );
		} );
	}

	public static function issue_for_export( array $context, string $type ) {
		$row = self::describe( $context, $type );
		if ( ! $row['eligible'] || $row['issued'] || $row['aggregateCreditNoteExists'] ) {
			return null;
		}
		$result = DocumentService::render_document_for_order( $row['refundId'] ?? $row['orderId'], $type );
		return $result['bytes'] ?? null;
	}

	public static function regenerate_for_export( array $context, string $type ): ?string {
		$record = $context['refund'] ?? $context['order'];
		$record->read_meta_data( true );
		$row = self::describe( $context, $type );
		if ( ! $row['canRegenerate'] ) {
			return null;
		}
		$result = DocumentService::render_document_for_order( $record->get_id(), $type, array( 'existing_only' => true ) );
		$bytes = $result['bytes'] ?? '';
		return 0 === strpos( $bytes, '%PDF-' ) ? $bytes : null;
	}
}
