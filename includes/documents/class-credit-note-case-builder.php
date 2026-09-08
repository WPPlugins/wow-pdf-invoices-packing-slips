<?php // phpcs:ignore
/**
 * Credit note case classification and row/total normalization, aggregated
 * across all refunds on an order.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use WC_Order_Refund;
use WC_Product;
use WC_Tax;
use WINV\Includes\Utils\OrderHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes all WC_Order_Refund records on an order into case-classified,
 * reconciled rows and totals ready for the shared template item/totals
 * rendering contract — see docs/credit-note-case-rendering-plan.md.
 */
class CreditNoteCaseBuilder {

	/**
	 * Currency-minor-unit tolerance used for float comparisons.
	 */
	const TOLERANCE = 0.01;

	/**
	 * Get all refunds on an order, newest first.
	 *
	 * @param WC_Order $order Parent order.
	 * @return array<int, WC_Order_Refund>
	 */
	private static function get_refunds_newest_first( WC_Order $order ) {
		$refunds = $order->get_refunds();

		if ( empty( $refunds ) ) {
			return array();
		}

		usort(
			$refunds,
			static function ( $a, $b ) {
				return $b->get_date_created() <=> $a->get_date_created();
			}
		);

		return array_values(
			array_filter(
				$refunds,
				static function ( $refund ) {
					return $refund instanceof WC_Order_Refund;
				}
			)
		);
	}

	/**
	 * Build case-classified rows and totals aggregated across every refund on
	 * the order. Cumulative multi-refund aggregation (see
	 * docs/credit-note-case-rendering-plan.md §2) — a quantity row from one
	 * refund and an adjustment row from a later refund, both against the same
	 * order line, are combined so Case E is detected across separate refund
	 * actions, not just within a single one.
	 *
	 * @param WC_Order $order Parent order.
	 * @param string   $total_label Configured "Total" label from the document
	 *                              builder's totalLabel field (falls back to
	 *                              "TOTAL CREDIT" when empty).
	 * @param array    $row_labels Optional overrides for the other totals row
	 *                             labels, keyed by row key: 'product_credit',
	 *                             'fee_credit', 'net_credit', 'tax_credit'.
	 *                             Falls back to the built-in English labels
	 *                             for any key not present/empty.
	 * @return array{
	 *     case: string,
	 *     items: array<int, array<string, mixed>>,
	 *     totals: array<int, array{label: string, value: string}>,
	 *     reason: string,
	 * }|null Null when the order has no refunds.
	 */
	public static function build_for_order( WC_Order $order, $total_label = '', array $row_labels = array() ) {
		$refunds = self::get_refunds_newest_first( $order );

		if ( empty( $refunds ) ) {
			return null;
		}

		$product_rows  = array();
		$shipping_rows = array();
		$fee_rows      = array();

		foreach ( $refunds as $refund ) {
			$product_rows  = array_merge( $product_rows, self::normalize_product_rows( $order, $refund ) );
			$shipping_rows = array_merge( $shipping_rows, self::normalize_shipping_rows( $order, $refund ) );
			$fee_rows      = array_merge( $fee_rows, self::normalize_fee_rows( $order, $refund ) );
		}

		$rows = array_merge( $product_rows, $shipping_rows, $fee_rows );

		$known_gross = 0.0;
		foreach ( $rows as $row ) {
			$known_gross += (float) $row['gross_credit'];
		}

		$refund_amount = 0.0;
		foreach ( $refunds as $refund ) {
			$refund_amount += abs( (float) $refund->get_amount() );
		}

		$difference = $refund_amount - $known_gross;

		if ( abs( $difference ) > self::TOLERANCE ) {
			$rows[] = self::build_adjustment_row( $difference );
		}

		$case = self::detect_case( $order, $refund_amount, $product_rows, $shipping_rows, $fee_rows );

		$reasons = array_filter(
			array_map(
				static function ( $refund ) {
					return trim( (string) $refund->get_reason() );
				},
				$refunds
			)
		);

		return array(
			'case'   => $case,
			'items'  => array_map(
				static function ( $row ) use ( $order ) {
					return self::to_template_item( $row, $order );
				},
				self::merge_same_kind_rows( $rows )
			),
			'totals' => self::build_totals_rows( $rows, $refund_amount, $order, $total_label, $row_labels ),
			'reason' => implode( '; ', $reasons ),
		);
	}

	/**
	 * Collapse rows from separate refunds into one display row per product
	 * line when they share both the same original order line and the same
	 * `kind` (e.g. two tax-only PRODUCT_ADJUSTMENT refunds on the same
	 * item). Rows for the same line but different kinds (e.g. a
	 * PRODUCT_QUANTITY refund followed by a separate PRODUCT_ADJUSTMENT
	 * refund — Case E) are deliberately kept apart, since merging them
	 * would blend a physical-quantity credit with a monetary adjustment
	 * into one misleading qty/amount. SHIPPING/FEE/ORDER_ADJUSTMENT rows
	 * (no original_order_item_id to group by) are grouped by kind alone.
	 *
	 * @param array $rows Normalized rows across all refunds.
	 * @return array<int, array<string, mixed>>
	 */
	private static function merge_same_kind_rows( array $rows ) {
		$groups = array();
		$order  = array();

		foreach ( $rows as $row ) {
			$key = $row['kind'] . '|' . self::row_identity( $row ) . '|' . self::changed_fields_key( $row );

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = $row;
				$order[]        = $key;
				continue;
			}

			$existing = $groups[ $key ];

			$groups[ $key ] = array_merge(
				$existing,
				array(
					'quantity'       => null !== $existing['quantity'] && null !== $row['quantity']
						? $existing['quantity'] + $row['quantity']
						: ( $existing['quantity'] ?? $row['quantity'] ),
					'net_credit'     => null !== $existing['net_credit'] && null !== $row['net_credit']
						? $existing['net_credit'] + $row['net_credit']
						: ( $existing['net_credit'] ?? $row['net_credit'] ),
					'tax_credit'     => null !== $existing['tax_credit'] && null !== $row['tax_credit']
						? $existing['tax_credit'] + $row['tax_credit']
						: ( $existing['tax_credit'] ?? $row['tax_credit'] ),
					'gross_credit'   => $existing['gross_credit'] + $row['gross_credit'],
					'tax_components' => array_merge( $existing['tax_components'], $row['tax_components'] ),
				)
			);

			// unit_net stays valid only for a genuine single-refund quantity
			// row; once merged across refunds, recompute from the summed
			// totals rather than keeping either refund's original per-unit
			// figure.
			if ( null !== $groups[ $key ]['quantity'] && $groups[ $key ]['quantity'] > 0 && null !== $groups[ $key ]['net_credit'] ) {
				$groups[ $key ]['unit_net'] = $groups[ $key ]['net_credit'] / $groups[ $key ]['quantity'];
			}
		}

		return array_map(
			static function ( $key ) use ( $groups ) {
				return $groups[ $key ];
			},
			$order
		);
	}

	/**
	 * Resolve a stable identity for grouping a row in merge_same_kind_rows().
	 * Prefers the original order line item ID (most precise — distinguishes
	 * two variations of the same product); falls back to the product ID,
	 * then SKU, then name when the ID is missing/zero (e.g. a refund whose
	 * `_refunded_item_id` meta wasn't recorded), so two same-kind refunds on
	 * what is clearly the same product still merge instead of silently
	 * staying split.
	 *
	 * @param array $row Normalized row.
	 * @return string
	 */
	private static function row_identity( array $row ) {
		if ( ! empty( $row['original_order_item_id'] ) ) {
			return 'id:' . $row['original_order_item_id'];
		}

		if ( $row['product'] instanceof WC_Product ) {
			return 'product:' . $row['product']->get_id();
		}

		if ( ! empty( $row['sku'] ) ) {
			return 'sku:' . $row['sku'];
		}

		return 'name:' . $row['name'];
	}

	/**
	 * Resolve the "which fields changed" key used to decide whether two
	 * same-kind, same-identity rows from different refunds should merge.
	 * A row only merges with another row that touched the same combination
	 * of tax/amount — e.g. a tax+amount refund and a tax-only refund on the
	 * same line stay as separate rows, while two tax+amount refunds on the
	 * same line merge into one.
	 *
	 * @param array $row Normalized row.
	 * @return string One of 'tax_amount', 'tax', 'amount', or 'none'.
	 */
	private static function changed_fields_key( array $row ) {
		$has_tax    = null !== $row['tax_credit'] && abs( (float) $row['tax_credit'] ) > self::TOLERANCE;
		$has_amount = null !== $row['net_credit'] && abs( (float) $row['net_credit'] ) > self::TOLERANCE;

		if ( $has_tax && $has_amount ) {
			return 'tax_amount';
		}

		if ( $has_tax ) {
			return 'tax';
		}

		if ( $has_amount ) {
			return 'amount';
		}

		return 'none';
	}

	/**
	 * Normalize refunded product line items into PRODUCT_QUANTITY / PRODUCT_ADJUSTMENT rows.
	 *
	 * @param WC_Order        $order Parent order.
	 * @param WC_Order_Refund $refund Refund instance.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalize_product_rows( WC_Order $order, WC_Order_Refund $refund ) {
		$rows = array();

		foreach ( $refund->get_items( 'line_item' ) as $refund_item ) {
			if ( ! $refund_item instanceof WC_Order_Item_Product ) {
				continue;
			}

			// WooCommerce stores refund line values as negative numbers;
			// customer-facing credit is the positive mirror (see
			// docs/credit-card-cases.md §7 — never use abs() globally, but
			// these specific refund-line fields are always safe to negate).
			$net = 0 - (float) $refund_item->get_total();
			$tax = 0 - (float) $refund_item->get_total_tax();
			$qty = 0 - (float) $refund_item->get_quantity();

			if ( abs( $net ) < self::TOLERANCE && abs( $tax ) < self::TOLERANCE ) {
				continue;
			}

			$original_item_id = absint( $refund_item->get_meta( '_refunded_item_id', true ) );
			$original_item    = $original_item_id ? $order->get_item( $original_item_id ) : null;

			$name    = $original_item instanceof WC_Order_Item_Product ? $original_item->get_name() : $refund_item->get_name();
			$product = $original_item instanceof WC_Order_Item_Product ? $original_item->get_product() : $refund_item->get_product();
			$sku     = ( $product && method_exists( $product, 'get_sku' ) ) ? (string) $product->get_sku() : '';

			$is_quantity_row = self::is_physical_quantity( $original_item, $qty, $net, $refund_item, $refund, $order );

			$rows[] = array(
				'kind'                   => $is_quantity_row ? 'PRODUCT_QUANTITY' : 'PRODUCT_ADJUSTMENT',
				'original_order_item_id' => $original_item_id,
				'name'                   => $name,
				'sku'                    => $sku,
				'product'                => $product,
				'quantity'               => $is_quantity_row ? $qty : null,
				'unit_net'               => $is_quantity_row && $qty > 0 ? $net / $qty : null,
				'net_credit'             => $net,
				'tax_credit'             => $tax,
				'tax_components'         => self::normalize_tax_components( $refund_item, $refund ),
				'gross_credit'           => $net + $tax,
				'tax_known'              => true,
			);
		}

		return $rows;
	}

	/**
	 * Determine whether a refunded quantity represents a real physical
	 * quantity or is better classified as a monetary adjustment.
	 *
	 * Per docs/credit-card-cases.md §7 / diagram Q4: compare the expected
	 * proportional credit (original effective unit net * candidate qty)
	 * against the actual refund-line credit. Never fabricate a fractional
	 * quantity for a pure price adjustment.
	 *
	 * @param WC_Order_Item_Product|null $original_item Original order line item.
	 * @param float                      $qty Candidate refunded quantity (already sign-normalized, positive).
	 * @param float                      $net Actual refund-line net credit.
	 * @param WC_Order_Item_Product      $refund_item Refund line item.
	 * @param WC_Order_Refund            $refund Refund instance.
	 * @param WC_Order                   $order Parent order.
	 * @return bool
	 */
	private static function is_physical_quantity( $original_item, $qty, $net, $refund_item, $refund, $order ) {
		$default = false;

		if ( $qty > 0 && $original_item instanceof WC_Order_Item_Product ) {
			$original_qty = (float) $original_item->get_quantity();
			$original_net = (float) $original_item->get_subtotal();

			if ( $original_qty > 0 ) {
				$effective_unit_net = $original_net / $original_qty;
				$expected_credit    = $effective_unit_net * $qty;

				$default = abs( $expected_credit - $net ) <= self::TOLERANCE;
			}
		}

		/**
		 * Filter whether a refund line's quantity is a genuine physical
		 * quantity (vs. a monetary adjustment). Required for fractional-unit
		 * stores (kg, m, L) where the default proportional-match heuristic
		 * would otherwise misclassify a legitimate fractional refund.
		 *
		 * @param bool                       $default Default classification.
		 * @param WC_Order_Item_Product      $refund_item Refund line item.
		 * @param WC_Order_Item_Product|null $original_item Original order line item.
		 * @param WC_Order_Refund            $refund Refund instance.
		 * @param WC_Order                   $order Parent order.
		 */
		return (bool) apply_filters(
			'winv_credit_note_quantity_is_physical',
			$default,
			$refund_item,
			$original_item,
			$refund,
			$order
		);
	}

	/**
	 * Normalize refunded shipping line items into SHIPPING rows.
	 *
	 * @param WC_Order        $order Parent order.
	 * @param WC_Order_Refund $refund Refund instance.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalize_shipping_rows( WC_Order $order, WC_Order_Refund $refund ) {
		$rows = array();

		foreach ( $refund->get_items( 'shipping' ) as $refund_item ) {
			if ( ! $refund_item instanceof WC_Order_Item_Shipping ) {
				continue;
			}

			$net = 0 - (float) $refund_item->get_total();
			$tax = 0 - (float) $refund_item->get_total_tax();

			if ( abs( $net ) < self::TOLERANCE && abs( $tax ) < self::TOLERANCE ) {
				continue;
			}

			$rows[] = array(
				'kind'                   => 'SHIPPING',
				'original_order_item_id' => absint( $refund_item->get_meta( '_refunded_item_id', true ) ),
				'name'                   => trim( (string) $refund_item->get_method_title() ) !== ''
					? $refund_item->get_method_title()
					: esc_html__( 'Shipping', 'wow-pdf-invoices-packing-slips' ),
				'sku'                    => '',
				'product'                => null,
				'quantity'               => null,
				'unit_net'               => null,
				'net_credit'             => $net,
				'tax_credit'             => $tax,
				'tax_components'         => self::normalize_tax_components( $refund_item, $refund ),
				'gross_credit'           => $net + $tax,
				'tax_known'              => true,
			);
		}

		return $rows;
	}

	/**
	 * Normalize refunded fee line items into FEE rows.
	 *
	 * @param WC_Order        $order Parent order.
	 * @param WC_Order_Refund $refund Refund instance.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalize_fee_rows( WC_Order $order, WC_Order_Refund $refund ) {
		$rows = array();

		foreach ( $refund->get_items( 'fee' ) as $refund_item ) {
			if ( ! $refund_item instanceof WC_Order_Item_Fee ) {
				continue;
			}

			$net = 0 - (float) $refund_item->get_total();
			$tax = 0 - (float) $refund_item->get_total_tax();

			if ( abs( $net ) < self::TOLERANCE && abs( $tax ) < self::TOLERANCE ) {
				continue;
			}

			$label = trim( (string) $refund_item->get_name() );

			$rows[] = array(
				'kind'                   => 'FEE',
				'original_order_item_id' => absint( $refund_item->get_meta( '_refunded_item_id', true ) ),
				'name'                   => '' !== $label ? $label : esc_html__( 'Fee', 'wow-pdf-invoices-packing-slips' ),
				'sku'                    => '',
				'product'                => null,
				'quantity'               => null,
				'unit_net'               => null,
				'net_credit'             => $net,
				'tax_credit'             => $tax,
				'tax_components'         => self::normalize_tax_components( $refund_item, $refund ),
				'gross_credit'           => $net + $tax,
				'tax_known'              => true,
			);
		}

		return $rows;
	}

	/**
	 * Build the ORDER_ADJUSTMENT row for an unallocated difference between
	 * the refund's total amount and the sum of known/normalized rows.
	 *
	 * @param float $difference Unallocated gross amount (refund total - known rows).
	 * @return array<string, mixed>
	 */
	private static function build_adjustment_row( $difference ) {
		return array(
			'kind'                   => 'ORDER_ADJUSTMENT',
			'original_order_item_id' => 0,
			'name'                   => '—',
			'sku'                    => null,
			'product'                => null,
			'quantity'               => null,
			'unit_net'               => null,
			'net_credit'             => null,
			'tax_credit'             => null,
			'tax_components'         => array(),
			'gross_credit'           => $difference,
			'tax_known'              => false,
		);
	}

	/**
	 * Read per-rate tax components from a refund line item, sign-normalized
	 * to positive customer-facing credits. Per docs/credit-card-cases.md
	 * §14/§36-37: never blend multiple tax rates or compound components into
	 * one figure.
	 *
	 * Labels are read from the refund's own `tax` line items (which store
	 * their label as item meta at refund time), not via
	 * `WC_Tax::get_rate_label( $rate_id )` — that does a live lookup against
	 * `wp_woocommerce_tax_rates` and silently returns '' if the rate was
	 * since edited/deleted in Settings > Tax, losing the "Standard" vs
	 * "Reduced" distinction Case J depends on.
	 *
	 * @param WC_Order_Item_Product|WC_Order_Item_Shipping|WC_Order_Item_Fee $refund_item Refund line item.
	 * @param WC_Order_Refund                                                $refund Parent refund, for its own `tax` rate labels.
	 * @return array<int, array{rate_id: int, label: string, amount: float}>
	 */
	private static function normalize_tax_components( $refund_item, WC_Order_Refund $refund ) {
		if ( ! method_exists( $refund_item, 'get_taxes' ) ) {
			return array();
		}

		$taxes      = $refund_item->get_taxes();
		$totals     = is_array( $taxes['total'] ?? null ) ? $taxes['total'] : array();
		$components = array();

		foreach ( $totals as $rate_id => $amount ) {
			$amount = 0 - (float) $amount;

			if ( abs( $amount ) < self::TOLERANCE ) {
				continue;
			}

			$components[] = array(
				'rate_id' => (int) $rate_id,
				'label'   => self::get_rate_label( $refund, (int) $rate_id ),
				'amount'  => $amount,
			);
		}

		return $components;
	}

	/**
	 * Resolve a tax rate's display label from the refund's own `tax` line
	 * items first (durable — stored as item meta, unaffected by later edits
	 * to Settings > Tax), falling back to a live `WC_Tax` lookup and then a
	 * generic string.
	 *
	 * @param WC_Order_Refund $refund Refund to search for a matching tax item.
	 * @param int             $rate_id Tax rate ID to label.
	 * @return string
	 */
	private static function get_rate_label( WC_Order_Refund $refund, $rate_id ) {
		foreach ( $refund->get_items( 'tax' ) as $tax_item ) {
			if ( (int) $tax_item->get_rate_id() === $rate_id ) {
				$label = trim( (string) $tax_item->get_label() );

				if ( '' !== $label ) {
					return $label;
				}
			}
		}

		$label = class_exists( 'WC_Tax' ) ? WC_Tax::get_rate_label( $rate_id ) : '';

		return '' !== trim( (string) $label ) ? trim( (string) $label ) : esc_html__( 'Tax', 'wow-pdf-invoices-packing-slips' );
	}

	/**
	 * Detect the applicable case (A-J) for this refund. Case J is additive
	 * (multiple tax rates) rather than exclusive with the other cases.
	 *
	 * @param WC_Order $order Parent order.
	 * @param float    $refund_amount Total refunded amount across all refunds on the order (positive).
	 * @param array    $product_rows Normalized product rows.
	 * @param array    $shipping_rows Normalized shipping rows.
	 * @param array    $fee_rows Normalized fee rows.
	 * @return string
	 */
	private static function detect_case( WC_Order $order, $refund_amount, array $product_rows, array $shipping_rows, array $fee_rows ) {
		$has_products = ! empty( $product_rows );
		$has_shipping = ! empty( $shipping_rows );
		$has_fees     = ! empty( $fee_rows );

		if ( ! $has_products && ! $has_shipping && ! $has_fees ) {
			return 'H'; // Amount-only refund, no line allocation.
		}

		if ( ! $has_products && $has_shipping && ! $has_fees ) {
			return 'G'; // Shipping-only.
		}

		if ( ! $has_products && ! $has_shipping && $has_fees ) {
			return 'I'; // Fee-only.
		}

		if ( $has_products && $has_shipping ) {
			return 'F'; // Product + shipping.
		}

		if ( $has_products ) {
			$order_item_count  = count( $order->get_items( 'line_item' ) );
			$refunded_line_ids = array_unique( wp_list_pluck( $product_rows, 'original_order_item_id' ) );

			$is_full_order = count( $refunded_line_ids ) >= $order_item_count
				&& abs( $refund_amount - (float) $order->get_total() ) <= self::TOLERANCE;

			if ( $is_full_order ) {
				return 'A';
			}

			// original_order_item_id === 0 means the refund line couldn't be
			// mapped back to an original order line (missing _refunded_item_id
			// meta) — never treat two such unmapped rows as "the same line".
			if ( 1 === count( $refunded_line_ids ) && 0 !== (int) reset( $refunded_line_ids ) && $order_item_count > 1 ) {
				$rows_for_item = array_filter(
					$product_rows,
					static function ( $row ) use ( $refunded_line_ids ) {
						return $row['original_order_item_id'] === reset( $refunded_line_ids );
					}
				);

				$kinds = array_unique( wp_list_pluck( $rows_for_item, 'kind' ) );

				if ( count( $kinds ) > 1 ) {
					return 'E'; // Quantity row + adjustment row for same line.
				}

				$row = reset( $rows_for_item );

				return 'PRODUCT_ADJUSTMENT' === $row['kind'] ? 'D' : ( self::is_quantity_partial( $order, $row ) ? 'C' : 'B' );
			}

			return 'B';
		}

		return 'H';
	}

	/**
	 * Whether a PRODUCT_QUANTITY row credits fewer units than the original line.
	 *
	 * @param WC_Order $order Parent order.
	 * @param array    $row Normalized product row.
	 * @return bool
	 */
	private static function is_quantity_partial( WC_Order $order, array $row ) {
		if ( ! $row['original_order_item_id'] ) {
			return false;
		}

		$original_item = $order->get_item( $row['original_order_item_id'] );

		if ( ! $original_item instanceof WC_Order_Item_Product ) {
			return false;
		}

		return (float) $row['quantity'] < (float) $original_item->get_quantity();
	}

	/**
	 * Map a normalized row into the shared template item shape consumed by
	 * class-cn1.php..class-cn4.php (same keys as OrderHelper::get_line_item_data()).
	 *
	 * @param array    $row Normalized row.
	 * @param WC_Order $order Parent order.
	 * @return array<string, mixed>
	 */
	private static function to_template_item( array $row, WC_Order $order ) {
		// ORDER_ADJUSTMENT rows represent an unallocated refund amount with
		// no real product/quantity/unit-price to report — every numeric
		// column renders as "—" so the row visibly signals "this is a
		// refund on the invoice", not a fabricated product/price. The
		// actual amount is still reconciled in the totals section (see
		// build_totals_rows()), never dropped.
		$is_adjustment = 'ORDER_ADJUSTMENT' === $row['kind'];

		$quantity = ( ! $is_adjustment && null !== $row['quantity'] ) ? OrderHelper::format_quantity( $row['quantity'] ) : '—';
		$amount   = ( ! $is_adjustment && null !== $row['unit_net'] ) ? OrderHelper::format_money( $row['unit_net'], $order, true ) : '—';
		$net      = ( ! $is_adjustment && null !== $row['net_credit'] ) ? OrderHelper::format_money( $row['net_credit'], $order, true ) : '—';
		$tax      = ( ! $is_adjustment && null !== $row['tax_credit'] ) ? OrderHelper::format_money( $row['tax_credit'], $order, true ) : '—';
		$total    = $is_adjustment ? '—' : OrderHelper::format_money( $row['gross_credit'], $order, true );

		return array(
			'kind'             => $row['kind'],
			'name'             => $row['name'],
			'variation'        => '',
			'sku'              => $row['sku'],
			'product'          => $row['product'],
			'image_url'        => $row['product'] ? OrderHelper::get_product_image_url( $row['product'] ) : '',
			'amount'           => $amount,
			'discount_percent' => '',
			'after_discount'   => $net,
			'deposit_amount'   => '',
			'qty_display'      => $quantity,
			'tax_percent'      => '',
			'tax_amount'       => $tax,
			'total'            => $total,
			'weight'           => '',
			'dimensions'       => '',
			'product_meta'     => array(),
		);
	}

	/**
	 * Build the flat label/value totals rows matching the shape consumed by
	 * class-cn1.php..class-cn4.php ($totals foreach). Hides zero rows per
	 * docs/credit-card-cases.md §3.
	 *
	 * Net Credit = Product credits (excl. tax) + Shipping credit (excl. tax)
	 * + Fee credit (excl. tax) + any unallocated credit adjustment (e.g. a
	 * Case H amount-only refund with no line-item allocation), shown before
	 * the tax breakdown. TOTAL CREDIT = Net Credit + Tax credit.
	 *
	 * @param array    $rows Normalized rows (including adjustment/rounding).
	 * @param float    $refund_amount Authoritative refund total (positive).
	 * @param WC_Order $order Parent order.
	 * @param string   $total_label Configured "Total" label (falls back to "TOTAL CREDIT").
	 * @param array    $row_labels Optional label overrides keyed by row key
	 *                             ('product_credit', 'fee_credit', 'net_credit',
	 *                             'tax_credit'). Falls back to the built-in
	 *                             English label for any key not present/empty.
	 * @return array<int, array{label: string, value: string}>
	 */
	private static function build_totals_rows( array $rows, $refund_amount, WC_Order $order, $total_label = '', array $row_labels = array() ) {
		$resolve_label = static function ( $key, $default ) use ( $row_labels ) {
			$label = trim( wp_strip_all_tags( (string) ( $row_labels[ $key ] ?? '' ) ) );

			return '' !== $label ? $label : $default;
		};

		$product_net  = 0.0;
		$shipping_net = 0.0;
		$fee_net      = 0.0;
		$known_tax    = 0.0;
		$adjustment   = 0.0;

		// Aggregate tax by rate_id across all rows so Case J (multiple tax
		// rates) never blends distinct rates into one figure — see
		// docs/credit-card-cases.md §14/§36-37.
		$tax_by_rate = array();

		foreach ( $rows as $row ) {
			if ( null !== $row['net_credit'] ) {
				if ( 'SHIPPING' === $row['kind'] ) {
					$shipping_net += $row['net_credit'];
				} elseif ( 'FEE' === $row['kind'] ) {
					$fee_net += $row['net_credit'];
				} elseif ( in_array( $row['kind'], array( 'PRODUCT_QUANTITY', 'PRODUCT_ADJUSTMENT' ), true ) ) {
					$product_net += $row['net_credit'];
				}
			}

			if ( null !== $row['tax_credit'] ) {
				$known_tax += $row['tax_credit'];
			}

			foreach ( (array) ( $row['tax_components'] ?? array() ) as $component ) {
				$rate_id = $component['rate_id'];

				if ( ! isset( $tax_by_rate[ $rate_id ] ) ) {
					$tax_by_rate[ $rate_id ] = array(
						'label'  => $component['label'],
						'amount' => 0.0,
					);
				}

				$tax_by_rate[ $rate_id ]['amount'] += $component['amount'];
			}

			if ( 'ORDER_ADJUSTMENT' === $row['kind'] ) {
				$adjustment += $row['gross_credit'];
			}
		}

		$totals     = array();
		$net_credit = $product_net + $shipping_net + $fee_net + $adjustment;

		if ( abs( $product_net ) > self::TOLERANCE ) {
			$totals[] = array(
				'key'   => 'product_credit',
				'label' => $resolve_label( 'product_credit', esc_html__( 'Product credits', 'wow-pdf-invoices-packing-slips' ) ),
				'value' => OrderHelper::format_money( $product_net, $order ),
			);
		}

		if ( abs( $shipping_net ) > self::TOLERANCE ) {
			$totals[] = array(
				'label' => esc_html__( 'Shipping credit', 'wow-pdf-invoices-packing-slips' ),
				'value' => OrderHelper::format_money( $shipping_net, $order ),
			);
		}

		if ( abs( $fee_net ) > self::TOLERANCE ) {
			$totals[] = array(
				'key'   => 'fee_credit',
				'label' => $resolve_label( 'fee_credit', esc_html__( 'Fee credit', 'wow-pdf-invoices-packing-slips' ) ),
				'value' => OrderHelper::format_money( $fee_net, $order ),
			);
		}

		// Net Credit = sum of pre-tax credit components, shown before the
		// tax breakdown.
		$has_net_credit_row = abs( $net_credit ) > self::TOLERANCE;

		if ( $has_net_credit_row ) {
			$totals[] = array(
				'key'   => 'net_credit',
				'label' => $resolve_label( 'net_credit', esc_html__( 'Net Credit', 'wow-pdf-invoices-packing-slips' ) ),
				'value' => OrderHelper::format_money( $net_credit, $order ),
			);
		}

		$tax_by_rate = array_filter(
			$tax_by_rate,
			static function ( $component ) {
				return abs( $component['amount'] ) > self::TOLERANCE;
			}
		);

		if ( count( $tax_by_rate ) > 1 ) {
			// Case J: distinct rate lines, e.g. "VAT 20% credited".
			foreach ( $tax_by_rate as $component ) {
				$totals[] = array(
					/* translators: %s: tax rate label, e.g. "VAT 20%" */
					'label' => sprintf( esc_html__( '%s credited', 'wow-pdf-invoices-packing-slips' ), $component['label'] ),
					'value' => OrderHelper::format_money( $component['amount'], $order ),
				);
			}
		} elseif ( abs( $known_tax ) > self::TOLERANCE ) {
			$totals[] = array(
				'key'   => 'tax_credit',
				'label' => $resolve_label( 'tax_credit', esc_html__( 'Tax credit', 'wow-pdf-invoices-packing-slips' ) ),
				'value' => OrderHelper::format_money( $known_tax, $order ),
			);
		}

		// The unallocated adjustment (e.g. Case H's amount-only refund) is
		// already folded into Net Credit above, so it's never broken out as
		// its own line — that would double-count it against Net Credit.

		$total_label = trim( wp_strip_all_tags( (string) $total_label ) );

		$totals[] = array(
			'key'   => 'total',
			'label' => '' !== $total_label ? $total_label : esc_html__( 'TOTAL CREDIT', 'wow-pdf-invoices-packing-slips' ),
			'value' => OrderHelper::format_money( $refund_amount, $order ),
		);

		return $totals;
	}
}
