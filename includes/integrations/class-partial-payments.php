<?php // phpcs:ignore

namespace WINV\Includes\Integrations;

use WC_Order;
use WC_Order_Refund;

defined( 'ABSPATH' ) || exit;

/**
 * Partial payment provider integrations.
 */
class PartialPayments {

	/**
	 * Order meta key storing the date the deposit was first paid.
	 *
	 * None of the supported deposit plugins record this themselves, so this
	 * plugin stamps it — see `PartialPaymentDates`.
	 */
	public const DEPOSIT_PAID_DATE_META = '_winv_deposit_paid_date';

	/**
	 * Order meta key storing the date the order became fully paid.
	 */
	public const BALANCE_PAID_DATE_META = '_winv_balance_paid_date';

	/**
	 * Get the deposit-paid date, preferring the real WooCommerce payment
	 * date of the order/suborder that was actually charged (WC Deposits,
	 * YITH, and Acowebs schedule payments all use real child orders — see
	 * `get_order_paid_date_string()`), falling back to the stamped meta
	 * for providers with no suborder to read a native date from (Acowebs
	 * flag-only mode).
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return string Raw datetime string ('Y-m-d H:i:s', site time), or '' if not recorded yet.
	 */
	public static function get_deposit_paid_date( $order ) {
		$native = self::get_resolved_data( $order )['deposit_date'];

		return '' !== $native ? $native : self::get_paid_date_meta( $order, self::DEPOSIT_PAID_DATE_META );
	}

	/**
	 * Get the balance/fully-paid date, preferring the real WooCommerce
	 * payment date (see `get_deposit_paid_date()`), falling back to the
	 * stamped meta.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return string Raw datetime string ('Y-m-d H:i:s', site time), or '' if not recorded yet.
	 */
	public static function get_balance_paid_date( $order ) {
		$native = self::get_resolved_data( $order )['balance_date'];

		return '' !== $native ? $native : self::get_paid_date_meta( $order, self::BALANCE_PAID_DATE_META );
	}

	/**
	 * Read a paid-date meta value, falling back to the parent order.
	 *
	 * Used only as a fallback for providers with no suborder to read a
	 * native payment date from (see `get_deposit_paid_date()`). The dates
	 * are stamped on the deposit-bearing order (see `PartialPaymentDates`).
	 * When generating an invoice directly for a WooCommerce Deposits
	 * follow-up (balance/installment) child order — which has no deposit
	 * meta of its own — fall back to its parent so the same dates are
	 * still visible on that order's own invoice, without otherwise
	 * treating the child as a partial-payment order (its own
	 * items/subtotal/total are left untouched).
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param string                   $meta_key Meta key to read.
	 * @return string
	 */
	private static function get_paid_date_meta( $order, $meta_key ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return '';
		}

		$value = (string) $order->get_meta( $meta_key, true );

		if ( '' !== $value ) {
			return $value;
		}

		$owner = self::get_deposit_owner( $order );

		return ( $owner !== $order && method_exists( $owner, 'get_meta' ) ) ? (string) $owner->get_meta( $meta_key, true ) : '';
	}

	/**
	 * Get the amount paid as the deposit, resolved the same way as the dates.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return float
	 */
	public static function get_deposit_paid_amount( $order ) {
		return (float) self::get_resolved_data( $order )['previous_paid'];
	}

	/**
	 * Get the amount paid as the balance/final payment, resolved the same
	 * way as the dates.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return float
	 */
	public static function get_balance_paid_amount( $order ) {
		return (float) self::get_resolved_data( $order )['current_paid'];
	}

	/**
	 * Get an order's native WooCommerce paid date, if any.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return string Raw datetime string ('Y-m-d H:i:s', site time), or '' if not paid.
	 */
	private static function get_order_paid_date_string( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_date_paid' ) ) {
			return '';
		}

		$date_paid = $order->get_date_paid();

		return $date_paid ? $date_paid->date( 'Y-m-d H:i:s' ) : '';
	}

	/**
	 * Get normalized partial-payment data resolved to the order that owns
	 * the deposit meta — itself, or its parent if this order is a
	 * WooCommerce Deposits follow-up (balance/installment) child order
	 * invoiced on its own. Unlike get_data(), which only ever looks at the
	 * exact order it's given.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array{provider: string, paid: float, remaining: float, total: float, previous_paid: float, current_paid: float, is_final: bool, deposit_date: string, balance_date: string}
	 */
	public static function get_resolved_data( $order ) {
		$owner = self::get_deposit_owner( $order );

		$total    = ( is_object( $owner ) && method_exists( $owner, 'get_total' ) ) ? (float) $owner->get_total() : 0.0;
		$refunded = ( is_object( $owner ) && method_exists( $owner, 'get_total_refunded' ) ) ? (float) $owner->get_total_refunded() : 0.0;

		return self::get_data( $owner, $total, $refunded );
	}

	/**
	 * Order created_via values whose orders are follow-up (balance/
	 * installment) child orders owned by a parent that carries the actual
	 * deposit meta — WooCommerce Deposits and YITH WooCommerce Deposits.
	 * Acowebs suborders are excluded on purpose: they're reference-only and
	 * never invoiced directly, so they never need this fallback.
	 */
	private const DEPOSIT_CHILD_CREATED_VIA = array( 'wc_deposits', 'yith_wcdp_balance_order' );

	/**
	 * Resolve the order that owns partial-payment/deposit meta for a given
	 * order — itself, or its parent if it's a WooCommerce Deposits or YITH
	 * Deposits follow-up (balance/installment) child order.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return WC_Order|WC_Order_Refund
	 */
	public static function get_deposit_owner( $order ) {
		if ( ! is_object( $order ) ) {
			return $order;
		}

		if ( method_exists( $order, 'get_parent_id' ) && method_exists( $order, 'get_created_via' )
			&& $order->get_parent_id() && in_array( $order->get_created_via(), self::DEPOSIT_CHILD_CREATED_VIA, true )
			&& function_exists( 'wc_get_order' )
		) {
			$parent = wc_get_order( $order->get_parent_id() );

			if ( $parent ) {
				return $parent;
			}
		}

		return $order;
	}

	/**
	 * Get partial payment data from supported providers.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param float                    $total Order total.
	 * @param float                    $refunded Refunded amount.
	 * @return array{provider: string, paid: float, remaining: float, total: float, previous_paid: float, current_paid: float, is_final: bool, deposit_date: string, balance_date: string}
	 */
	public static function get_data( $order, $total, $refunded ) {
		$providers = array(
			self::get_acowebs_data( $order ),
			self::get_wc_deposits_data( $order ),
			self::get_yith_deposits_data( $order ),
			self::get_wopb_data( $order ),
		);

		foreach ( $providers as $data ) {
			if ( ! is_array( $data ) || empty( $data['total'] ) || (float) $data['total'] <= 0 ) {
				continue;
			}

			$payment_total         = max( (float) $total, (float) $data['total'] );
			$amount_due            = max( 0.0, $payment_total - (float) $refunded );
			$data['paid']          = max( 0.0, min( (float) $data['paid'], $amount_due ) );
			$data['previous_paid'] = max( 0.0, min( (float) ( $data['previous_paid'] ?? 0.0 ), $amount_due ) );
			$data['current_paid']  = max( 0.0, min( (float) ( $data['current_paid'] ?? 0.0 ), max( 0.0, $amount_due - $data['previous_paid'] ) ) );
			$data['is_final']      = '' !== (string) $data['provider'] && $data['paid'] > 0 && $data['paid'] >= $amount_due - 0.01;
			return $data;
		}

		return self::get_empty_data();
	}

	/**
	 * Get partial payment data from Acowebs Deposits & Partial Payments.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array{provider: string, paid: float, remaining: float, total: float, previous_paid: float, current_paid: float, is_final: bool, deposit_date: string, balance_date: string}
	 */
	private static function get_acowebs_data( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return self::get_empty_data();
		}

		if ( 'yes' !== $order->get_meta( '_awcdp_deposits_order_has_deposit', true ) ) {
			return self::get_empty_data();
		}

		$schedule = $order->get_meta( '_awcdp_deposits_payment_schedule', true );

		if ( is_array( $schedule ) && ! empty( $schedule ) ) {
			return self::get_acowebs_schedule_data( $schedule );
		}

		$deposit_amount           = (float) $order->get_meta( '_awcdp_deposits_deposit_amount', true );
		$second_payment           = (float) $order->get_meta( '_awcdp_deposits_second_payment', true );
		$deposit_paid             = $order->get_meta( '_awcdp_deposits_deposit_paid', true );
		$second_payment_paid      = $order->get_meta( '_awcdp_deposits_second_payment_paid', true );
		$deposit_paid_bool        = 'yes' === $deposit_paid;
		$second_payment_paid_bool = 'yes' === $second_payment_paid;
		$paid_deposit             = $deposit_paid_bool ? $deposit_amount : 0.0;
		$paid_partial             = $paid_deposit + ( $second_payment_paid_bool ? $second_payment : 0.0 );
		$previous_paid            = $second_payment_paid_bool ? $paid_deposit : 0.0;
		$current_paid             = $second_payment_paid_bool ? $second_payment : $paid_deposit;

		return array(
			'provider'      => 'acowebs_deposits',
			'paid'          => $paid_partial,
			'remaining'     => $second_payment_paid_bool ? 0.0 : $second_payment,
			'total'         => $deposit_amount + $second_payment,
			'previous_paid' => $previous_paid,
			'current_paid'  => $current_paid,
			'is_final'      => false,
			// No suborder exists in flag-only mode — deposit/second payment are
			// just two booleans on this same order, so there's no native
			// per-milestone WooCommerce date to read; caller falls back to
			// stamped meta.
			'deposit_date'  => '',
			'balance_date'  => '',
		);
	}

	/**
	 * Get partial payment data from an Acowebs payment schedule.
	 *
	 * Acowebs's own "Partial payment details" admin panel derives status from
	 * each schedule entry's linked WooCommerce order, not the flat
	 * `_awcdp_deposits_deposit_paid` / `_awcdp_deposits_second_payment_paid`
	 * meta — those flags aren't always kept in sync once a payment schedule
	 * exists, so this reads suborder status directly the same way Acowebs
	 * does (see `admin/order-partial-payments.php` in the Acowebs plugin).
	 *
	 * @param array $schedule Payment schedule entries, each with an 'id' key.
	 * @return array{provider: string, paid: float, remaining: float, total: float, previous_paid: float, current_paid: float, is_final: bool, deposit_date: string, balance_date: string}
	 */
	private static function get_acowebs_schedule_data( array $schedule ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return self::get_empty_data();
		}

		$total         = 0.0;
		$paid          = 0.0;
		$remaining     = 0.0;
		$previous_paid = 0.0;
		$current_paid  = 0.0;
		$deposit_date  = '';
		$balance_date  = '';

		foreach ( $schedule as $payment ) {
			if ( ! is_array( $payment ) || empty( $payment['id'] ) ) {
				continue;
			}

			$payment_order = wc_get_order( $payment['id'] );

			if ( ! $payment_order || ! is_object( $payment_order ) ) {
				continue;
			}

			$refunded = method_exists( $payment_order, 'get_total_refunded' ) ? (float) $payment_order->get_total_refunded() : 0.0;
			$amount   = max( 0.0, ( method_exists( $payment_order, 'get_total' ) ? (float) $payment_order->get_total() : 0.0 ) - $refunded );
			$total   += $amount;

			if ( self::is_order_paid( $payment_order ) ) {
				$previous_paid = $paid;
				$current_paid  = $amount;
				$paid         += $amount;

				// First paid suborder is the deposit (schedule entries are in
				// payment order); every later one overwrites the balance date,
				// mirroring $previous_paid/$current_paid above so the final
				// value is always the most recent payment's own date.
				if ( '' === $deposit_date ) {
					$deposit_date = self::get_order_paid_date_string( $payment_order );
				} else {
					$balance_date = self::get_order_paid_date_string( $payment_order );
				}
			} else {
				$remaining += $amount;
			}
		}

		return array(
			'provider'      => 'acowebs_deposits',
			'paid'          => $paid,
			'remaining'     => $remaining,
			'total'         => $total,
			'previous_paid' => $previous_paid,
			'current_paid'  => $current_paid,
			'is_final'      => false,
			'deposit_date'  => $deposit_date,
			'balance_date'  => $balance_date,
		);
	}

	/**
	 * Get partial payment data from YITH WooCommerce Deposits / Down Payments.
	 *
	 * YITH stores the paid deposit on the parent order and creates one or more
	 * balance suborders with created_via=yith_wcdp_balance_order. Balance
	 * suborders are treated as standalone orders here.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array{provider: string, paid: float, remaining: float, total: float, previous_paid: float, current_paid: float, is_final: bool, deposit_date: string, balance_date: string}
	 */
	private static function get_yith_deposits_data( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return self::get_empty_data();
		}

		if ( self::is_yith_balance_order( $order ) || ! self::is_yith_deposit_order( $order ) ) {
			return self::get_empty_data();
		}

		$deposit_total   = method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0;
		$deposit_paid    = self::is_order_paid( $order ) ? $deposit_total : 0.0;
		$deposit_date    = $deposit_paid > 0 ? self::get_order_paid_date_string( $order ) : '';
		$paid_balance    = 0.0;
		$remaining_total = 0.0;
		$balance_total   = 0.0;
		$balance_date    = '';
		$balance_orders  = self::get_yith_balance_orders( $order );

		foreach ( $balance_orders as $balance_order ) {
			$balance_order_total = method_exists( $balance_order, 'get_total' ) ? (float) $balance_order->get_total() : 0.0;
			$balance_total      += $balance_order_total;

			if ( self::is_order_paid( $balance_order ) ) {
				$paid_balance += $balance_order_total;
				$balance_date  = self::get_order_paid_date_string( $balance_order );
			} else {
				$remaining_total += $balance_order_total;
			}
		}

		if ( empty( $balance_orders ) ) {
			$remaining_total = self::get_yith_items_balance( $order );
			$balance_total   = $remaining_total;
		}

		// Mirrors get_wc_deposits_data(): the deposit is 'previous_paid' only
		// once a balance payment has also landed on top of it, otherwise the
		// deposit itself is the (only) current payment.
		return array(
			'provider'      => 'yith_wcdp_deposits',
			'paid'          => $deposit_paid + $paid_balance,
			'remaining'     => $remaining_total,
			'total'         => $deposit_total + $balance_total,
			'previous_paid' => $paid_balance > 0 ? $deposit_paid : 0.0,
			'current_paid'  => $paid_balance > 0 ? $paid_balance : $deposit_paid,
			'is_final'      => false,
			'deposit_date'  => $deposit_date,
			'balance_date'  => $balance_date,
		);
	}

	/**
	 * Get partial payment data from WowStore (product-blocks-pro) Partial Payment addon.
	 *
	 * WowStore keeps the deposit amount on the original order itself
	 * (`wopb_total_deposit`/`wopb_total_due`) and, once the deposit is charged,
	 * creates two child orders of custom type `wopb_deposit_order` — one
	 * already-paid "deposit" order and one "due" order for the remaining
	 * balance, both linked via native `parent_id`. Deposit-paid state is the
	 * original order's own `is_paid()`; balance-paid state is the due child
	 * order's own `is_paid()`. Neither carries its own paid-date meta, so
	 * dates fall back to each order's native WooCommerce paid date.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array{provider: string, paid: float, remaining: float, total: float, previous_paid: float, current_paid: float, is_final: bool, deposit_date: string, balance_date: string}
	 */
	private static function get_wopb_data( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return self::get_empty_data();
		}

		$deposit_total = (float) $order->get_meta( 'wopb_total_deposit', true );

		if ( $deposit_total <= 0 ) {
			return self::get_empty_data();
		}

		$due_order    = self::get_wopb_due_order( $order );
		$due_total    = $due_order ? (float) $due_order->get_total() : (float) $order->get_meta( 'wopb_total_due', true );
		$deposit_paid = self::is_order_paid( $order ) ? $deposit_total : 0.0;
		$deposit_date = $deposit_paid > 0 ? self::get_order_paid_date_string( $order ) : '';
		$due_paid     = ( $due_order && self::is_order_paid( $due_order ) ) ? $due_total : 0.0;
		$balance_date = $due_paid > 0 ? self::get_order_paid_date_string( $due_order ) : '';

		return array(
			'provider'      => 'wopb_deposits',
			'paid'          => $deposit_paid + $due_paid,
			'remaining'     => $due_paid > 0 ? 0.0 : $due_total,
			'total'         => $deposit_total + $due_total,
			'previous_paid' => $due_paid > 0 ? $deposit_paid : 0.0,
			'current_paid'  => $due_paid > 0 ? $due_paid : $deposit_paid,
			'is_final'      => false,
			'deposit_date'  => $deposit_date,
			'balance_date'  => $balance_date,
		);
	}

	/**
	 * Get the WowStore "due" (remaining balance) child order for a given
	 * original order, if one has been created yet.
	 *
	 * @param WC_Order|WC_Order_Refund $order Original order instance.
	 * @return WC_Order|null
	 */
	private static function get_wopb_due_order( $order ) {
		if ( ! function_exists( 'wc_get_orders' ) || ! method_exists( $order, 'get_id' ) ) {
			return null;
		}

		try {
			$children = wc_get_orders(
				array(
					'parent'         => $order->get_id(),
					'status'         => 'all',
					'posts_per_page' => -1,
					'type'           => 'wopb_deposit_order',
				)
			);
		} catch ( \Throwable $e ) {
			return null;
		}

		foreach ( (array) $children as $child ) {
			if ( ! is_object( $child ) || ! method_exists( $child, 'get_total' ) ) {
				continue;
			}

			// The deposit (already-paid) child order's total equals the
			// deposit amount; the due child order's total is the remainder —
			// distinguish by comparing against the known deposit total rather
			// than order status, since a due order can already be paid.
			if ( abs( (float) $child->get_total() - (float) $order->get_meta( 'wopb_total_deposit', true ) ) > 0.01 ) {
				return $child;
			}
		}

		return null;
	}

	/**
	 * Get partial payment data from WooCommerce Deposits (woocommerce.com).
	 *
	 * Deposit state lives on line items (`_is_deposit`), not the order, and an
	 * order can mix deposit and non-deposit items. The parent order's own
	 * get_total() is NOT the full order value — deposit item totals are scaled
	 * down to just the deposit ratio at checkout — so the real total is
	 * reconstructed from `_deposit_full_amount_ex_tax` per item instead. The
	 * remaining balance (or each payment-plan installment) is always a true
	 * WooCommerce child order (parent_id + created_via=wc_deposits), found the
	 * same way regardless of whether it's a single balance or a payment plan.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array{provider: string, paid: float, remaining: float, total: float, previous_paid: float, current_paid: float, is_final: bool, deposit_date: string, balance_date: string}
	 */
	private static function get_wc_deposits_data( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
			return self::get_empty_data();
		}

		$has_deposit           = false;
		$has_payment_plan_item = false;
		$deposit_total         = 0.0;
		$full_total            = 0.0;
		$paid_balance          = 0.0;
		$remaining_balance     = 0.0;
		$balance_date          = '';

		foreach ( self::get_order_line_items( $order ) as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
				continue;
			}

			if ( ! self::is_truthy( $item->get_meta( '_is_deposit', true ) ) ) {
				$full_total += method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
				continue;
			}

			$has_deposit    = true;
			$item_deposit   = (float) $item->get_meta( '_deposit_deposit_amount_ex_tax', true );
			$item_full      = (float) $item->get_meta( '_deposit_full_amount_ex_tax', true );
			$item_remaining = max( 0.0, $item_full - $item_deposit );

			$deposit_total += $item_deposit;
			$full_total    += $item_full;

			if ( self::is_truthy( $item->get_meta( '_payment_plan', true ) ) ) {
				// Resolved below via the order's related child orders — a
				// payment plan can have more than one future installment, so
				// it isn't tied to a single item meta value like the other
				// two cases.
				$has_payment_plan_item = true;
				continue;
			}

			$balance_order_id = absint( $item->get_meta( '_remaining_balance_order_id', true ) );
			$balance_order    = ( $balance_order_id && function_exists( 'wc_get_order' ) ) ? wc_get_order( $balance_order_id ) : false;

			if ( $balance_order && is_object( $balance_order ) ) {
				$balance_order_total = method_exists( $balance_order, 'get_total' ) ? (float) $balance_order->get_total() : 0.0;

				if ( self::is_order_paid( $balance_order ) ) {
					$paid_balance += $balance_order_total;
					$balance_date  = self::get_order_paid_date_string( $balance_order );
				} else {
					$remaining_balance += $balance_order_total;
				}
			} elseif ( self::is_truthy( $item->get_meta( '_remaining_balance_paid', true ) ) ) {
				// Admin used "Mark Paid (offline)" — no separate order was ever
				// created for the balance, it's just flagged paid on the item.
				$paid_balance += $item_remaining;
			} else {
				// Still owed — no balance order yet, not marked paid offline.
				$remaining_balance += $item_remaining;
			}
		}

		if ( ! $has_deposit ) {
			return self::get_empty_data();
		}

		if ( $has_payment_plan_item ) {
			foreach ( self::get_wc_deposits_related_orders( $order ) as $related_order ) {
				$related_total = method_exists( $related_order, 'get_total' ) ? (float) $related_order->get_total() : 0.0;

				if ( self::is_order_paid( $related_order ) ) {
					$paid_balance += $related_total;
					$balance_date  = self::get_order_paid_date_string( $related_order );
				} else {
					$remaining_balance += $related_total;
				}
			}
		}

		// The deposit line item's amount is what this order *charges* for the
		// deposit, not proof it was actually paid — the parent order itself is
		// the deposit payment, so its own status decides that (e.g. an on-hold
		// cheque-payment order has a deposit due today, not yet paid).
		$deposit_paid = self::is_order_paid( $order ) ? $deposit_total : 0.0;
		$deposit_date = $deposit_paid > 0 ? self::get_order_paid_date_string( $order ) : '';

		return array(
			'provider'      => 'wc_deposits',
			'paid'          => $deposit_paid + $paid_balance,
			'remaining'     => $remaining_balance,
			'total'         => $full_total,
			'previous_paid' => $paid_balance > 0 ? $deposit_paid : 0.0,
			'current_paid'  => $paid_balance > 0 ? $paid_balance : $deposit_paid,
			'is_final'      => false,
			'deposit_date'  => $deposit_date,
			'balance_date'  => $balance_date,
		);
	}

	/**
	 * Get WooCommerce Deposits follow-up orders (balance payment or payment-plan
	 * installments) for a parent order.
	 *
	 * Every follow-up order is a true WC child order regardless of whether it's
	 * a single balance payment or a payment-plan installment — both are created
	 * via the same WC_Deposits_Order_Manager::create_order(), which always sets
	 * parent_id and created_via=wc_deposits.
	 *
	 * @param WC_Order|WC_Order_Refund $order Parent order instance.
	 * @return WC_Order[]
	 */
	private static function get_wc_deposits_related_orders( $order ) {
		if ( ! function_exists( 'wc_get_orders' ) || ! method_exists( $order, 'get_id' ) ) {
			return array();
		}

		$related_orders = wc_get_orders(
			array(
				'parent'         => $order->get_id(),
				'status'         => 'all',
				'posts_per_page' => -1,
				'type'           => 'shop_order',
			)
		);

		return array_values(
			array_filter(
				(array) $related_orders,
				static function ( $related_order ) {
					return is_object( $related_order )
						&& method_exists( $related_order, 'get_created_via' )
						&& 'wc_deposits' === $related_order->get_created_via();
				}
			)
		);
	}

	/**
	 * Check if an order is a YITH balance suborder.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return bool
	 */
	private static function is_yith_balance_order( $order ) {
		$created_via = method_exists( $order, 'get_created_via' ) ? $order->get_created_via() : '';
		return self::is_truthy( $order->get_meta( '_has_full_payment', true ) ) || 'yith_wcdp_balance_order' === $created_via;
	}

	/**
	 * Check if an order is a YITH deposit parent order.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return bool
	 */
	private static function is_yith_deposit_order( $order ) {
		if ( self::is_truthy( $order->get_meta( '_has_deposit', true ) ) ) {
			return true;
		}

		foreach ( self::get_order_line_items( $order ) as $item ) {
			if ( is_object( $item ) && method_exists( $item, 'get_meta' ) && self::is_truthy( $item->get_meta( '_deposit', true ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get YITH balance suborders for a parent order.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return WC_Order[]
	 */
	private static function get_yith_balance_orders( $order ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return array();
		}

		$balance_order_ids = self::normalize_order_ids( $order->get_meta( '_full_payment_orders', true ) );
		$balance_orders    = array();

		foreach ( $balance_order_ids as $balance_order_id ) {
			$balance_order = wc_get_order( $balance_order_id );

			if ( ! $balance_order || ! is_object( $balance_order ) || ! self::is_yith_balance_order( $balance_order ) ) {
				continue;
			}

			if ( method_exists( $balance_order, 'get_parent_id' ) && method_exists( $order, 'get_id' ) && (int) $balance_order->get_parent_id() !== (int) $order->get_id() ) {
				continue;
			}

			$balance_orders[] = $balance_order;
		}

		return $balance_orders;
	}

	/**
	 * Sum YITH item balance metadata when balance orders are unavailable.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return float
	 */
	private static function get_yith_items_balance( $order ) {
		$remaining_total = 0.0;

		foreach ( self::get_order_line_items( $order ) as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) || ! self::is_truthy( $item->get_meta( '_deposit', true ) ) ) {
				continue;
			}

			$quantity         = method_exists( $item, 'get_quantity' ) ? (float) $item->get_quantity() : 1.0;
			$remaining_total += max( 0.0, (float) $item->get_meta( '_deposit_balance', true ) * max( 1.0, $quantity ) );
		}

		return $remaining_total;
	}

	/**
	 * Get order line items.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array
	 */
	private static function get_order_line_items( $order ) {
		return method_exists( $order, 'get_items' ) ? (array) $order->get_items( 'line_item' ) : array();
	}

	/**
	 * Normalize stored order IDs.
	 *
	 * @param mixed $value Stored value.
	 * @return int[]
	 */
	private static function normalize_order_ids( $value ) {
		if ( ! is_array( $value ) ) {
			$value = array( $value );
		}

		$value = array_map( 'absint', $value );
		return array_values( array_filter( $value ) );
	}

	/**
	 * Check if an order is paid.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return bool
	 */
	private static function is_order_paid( $order ) {
		return method_exists( $order, 'is_paid' ) && $order->is_paid();
	}

	/**
	 * Normalize common boolean-like metadata values.
	 *
	 * @param mixed $value Meta value.
	 * @return bool
	 */
	private static function is_truthy( $value ) {
		return true === $value || 1 === $value || '1' === $value || 'yes' === $value || 'true' === $value;
	}

	/**
	 * Get a line item's deposited amount from supported providers.
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	public static function get_line_item_deposit_amount( $item ) {
		$providers = array(
			self::get_acowebs_line_item_deposit_amount( $item ),
			self::get_wc_deposits_line_item_deposit_amount( $item ),
			self::get_wc_deposits_balance_item_deposit_amount( $item ),
			self::get_yith_line_item_deposit_amount( $item ),
			self::get_yith_balance_item_deposit_amount( $item ),
		);

		foreach ( $providers as $amount ) {
			$amount = max( 0.0, (float) $amount );

			if ( $amount > 0 ) {
				return $amount;
			}
		}

		return 0.0;
	}

	/**
	 * Get Acowebs line-item deposit amount.
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	private static function get_acowebs_line_item_deposit_amount( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return 0.0;
		}

		foreach ( array( '_awcdp_deposit_meta', 'awcdp_deposit_meta' ) as $meta_key ) {
			$amount = self::extract_numeric_value(
				$item->get_meta( $meta_key, true ),
				array( 'deposit' )
			);

			if ( $amount > 0 ) {
				return $amount;
			}
		}

		return 0.0;
	}

	/**
	 * Get WooCommerce Deposits line-item deposit amount.
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	private static function get_wc_deposits_line_item_deposit_amount( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return 0.0;
		}

		if ( ! self::is_truthy( $item->get_meta( '_is_deposit', true ) ) ) {
			return 0.0;
		}

		return max( 0.0, (float) $item->get_meta( '_deposit_deposit_amount_ex_tax', true ) );
	}

	/**
	 * Get a line item's real full price from supported providers, for
	 * providers whose item's own get_total()/get_subtotal() is not the real
	 * price (e.g. WooCommerce Deposits scales it down to just the deposit
	 * ratio) — see get_wc_deposits_line_item_full_amount().
	 *
	 * @param object $item Order item.
	 * @return float 0.0 if the item's own total already reflects its real price.
	 */
	public static function get_line_item_full_amount( $item ) {
		$providers = array(
			self::get_wc_deposits_line_item_full_amount( $item ),
			self::get_wc_deposits_balance_item_full_amount( $item ),
			self::get_yith_line_item_full_amount( $item ),
			self::get_yith_balance_item_full_amount( $item ),
		);

		foreach ( $providers as $amount ) {
			$amount = max( 0.0, (float) $amount );

			if ( $amount > 0 ) {
				return $amount;
			}
		}

		return 0.0;
	}

	/**
	 * Get WooCommerce Deposits line-item full (real) price.
	 *
	 * The order item's own get_total()/get_subtotal() are scaled down to
	 * just the deposit ratio at checkout (see the "parent order's own
	 * get_total()" note in the compatibility docs), so an invoice item row
	 * built from those directly would show the deposit amount as if it were
	 * the product's real price. This reads the real price back out.
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	private static function get_wc_deposits_line_item_full_amount( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return 0.0;
		}

		if ( ! self::is_truthy( $item->get_meta( '_is_deposit', true ) ) ) {
			return 0.0;
		}

		return max( 0.0, (float) $item->get_meta( '_deposit_full_amount_ex_tax', true ) );
	}

	/**
	 * Get the real full price for a WooCommerce Deposits balance/installment
	 * order's own line item.
	 *
	 * The follow-up order created by `WC_Deposits_Order_Manager::create_order()`
	 * adds a plain product line item priced at just the remaining-balance
	 * amount (named "Payment #N for <product>") — it carries no `_is_deposit`
	 * meta of its own, so an invoice generated for that order alone would show
	 * the balance amount as if it were the product's real price. This looks up
	 * the matching deposit item on the original order (linked via
	 * `_original_order_id`) to read the real price back out.
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	private static function get_wc_deposits_balance_item_full_amount( $item ) {
		$original_item = self::get_wc_deposits_original_item( $item );

		return $original_item ? max( 0.0, (float) $original_item->get_meta( '_deposit_full_amount_ex_tax', true ) ) : 0.0;
	}

	/**
	 * Get the already-paid deposit portion for a WooCommerce Deposits
	 * balance/installment order's own line item, read from the matching
	 * deposit item on the original order.
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	private static function get_wc_deposits_balance_item_deposit_amount( $item ) {
		$original_item = self::get_wc_deposits_original_item( $item );

		return $original_item ? max( 0.0, (float) $original_item->get_meta( '_deposit_deposit_amount_ex_tax', true ) ) : 0.0;
	}

	/**
	 * Find the original order's deposit line item matching a WooCommerce
	 * Deposits balance/installment order's own item (same product/variation).
	 *
	 * @param object $item Order item.
	 * @return object|null
	 */
	private static function get_wc_deposits_original_item( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}

		if ( self::is_truthy( $item->get_meta( '_is_deposit', true ) ) ) {
			return null;
		}

		$original_order_id = absint( $item->get_meta( '_original_order_id', true ) );

		if ( ! $original_order_id ) {
			return null;
		}

		$original_order = wc_get_order( $original_order_id );

		if ( ! $original_order || ! method_exists( $original_order, 'get_items' ) ) {
			return null;
		}

		$product_id   = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
		$variation_id = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;

		foreach ( $original_order->get_items( 'line_item' ) as $original_item ) {
			if ( ! is_object( $original_item ) || ! method_exists( $original_item, 'get_meta' ) ) {
				continue;
			}

			if ( ! self::is_truthy( $original_item->get_meta( '_is_deposit', true ) ) ) {
				continue;
			}

			$orig_product_id   = method_exists( $original_item, 'get_product_id' ) ? (int) $original_item->get_product_id() : 0;
			$orig_variation_id = method_exists( $original_item, 'get_variation_id' ) ? (int) $original_item->get_variation_id() : 0;

			if ( $orig_product_id === $product_id && $orig_variation_id === $variation_id ) {
				return $original_item;
			}
		}

		return null;
	}

	/**
	 * Get YITH Deposits line-item deposit amount (the amount actually
	 * charged for this line item's deposit).
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	private static function get_yith_line_item_deposit_amount( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return 0.0;
		}

		if ( ! self::is_truthy( $item->get_meta( '_deposit', true ) ) ) {
			return 0.0;
		}

		$quantity = method_exists( $item, 'get_quantity' ) ? (float) $item->get_quantity() : 1.0;

		return max( 0.0, (float) $item->get_meta( '_deposit_value', true ) * max( 1.0, $quantity ) );
	}

	/**
	 * Get YITH Deposits line-item real full (product) price.
	 *
	 * Like WooCommerce Deposits, the order item's own get_total()/
	 * get_subtotal() only reflect the deposit amount actually charged
	 * (`_deposit_value`), not the product's real price — this adds back the
	 * per-unit remaining balance (`_deposit_balance`) to reconstruct it.
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	private static function get_yith_line_item_full_amount( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return 0.0;
		}

		if ( ! self::is_truthy( $item->get_meta( '_deposit', true ) ) ) {
			return 0.0;
		}

		$deposit_value   = (float) $item->get_meta( '_deposit_value', true );
		$deposit_balance = (float) $item->get_meta( '_deposit_balance', true );
		$quantity        = method_exists( $item, 'get_quantity' ) ? (float) $item->get_quantity() : 1.0;

		return max( 0.0, ( $deposit_value + $deposit_balance ) * max( 1.0, $quantity ) );
	}

	/**
	 * Get the real full price for a YITH Deposits balance suborder's own
	 * line item, read from the matching deposit item on the original order.
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	private static function get_yith_balance_item_full_amount( $item ) {
		$original_item = self::get_yith_original_item( $item );

		return $original_item ? self::get_yith_line_item_full_amount( $original_item ) : 0.0;
	}

	/**
	 * Get the already-charged deposit portion for a YITH Deposits balance
	 * suborder's own line item, read from the matching deposit item on the
	 * original order.
	 *
	 * @param object $item Order item.
	 * @return float
	 */
	private static function get_yith_balance_item_deposit_amount( $item ) {
		$original_item = self::get_yith_original_item( $item );

		return $original_item ? self::get_yith_line_item_deposit_amount( $original_item ) : 0.0;
	}

	/**
	 * Find the original order's deposit line item matching a YITH Deposits
	 * balance suborder's own item, via the exact item-ID pointer YITH stores
	 * (`_deposit_item_id`) — more direct than WooCommerce Deposits'
	 * product/variation matching since YITH links to the specific item.
	 *
	 * @param object $item Order item.
	 * @return object|null
	 */
	private static function get_yith_original_item( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) || ! method_exists( $item, 'get_order_id' ) || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}

		if ( ! self::is_truthy( $item->get_meta( '_balance', true ) ) ) {
			return null;
		}

		$deposit_item_id = absint( $item->get_meta( '_deposit_item_id', true ) );

		if ( ! $deposit_item_id ) {
			return null;
		}

		$suborder = wc_get_order( $item->get_order_id() );

		if ( ! $suborder || ! method_exists( $suborder, 'get_parent_id' ) ) {
			return null;
		}

		$parent_order = wc_get_order( $suborder->get_parent_id() );

		if ( ! $parent_order || ! method_exists( $parent_order, 'get_items' ) ) {
			return null;
		}

		foreach ( $parent_order->get_items( 'line_item' ) as $parent_item ) {
			if ( is_object( $parent_item ) && method_exists( $parent_item, 'get_id' ) && (int) $parent_item->get_id() === $deposit_item_id ) {
				return $parent_item;
			}
		}

		return null;
	}

	/**
	 * Extract a numeric value from scalar or array metadata.
	 *
	 * @param mixed $value Metadata value.
	 * @param array $keys Preferred array keys.
	 * @return float
	 */
	private static function extract_numeric_value( $value, array $keys = array() ) {
		if ( is_numeric( $value ) ) {
			return max( 0.0, (float) $value );
		}

		if ( ! is_array( $value ) ) {
			return 0.0;
		}

		foreach ( $keys as $key ) {
			if ( isset( $value[ $key ] ) && is_numeric( $value[ $key ] ) ) {
				return max( 0.0, (float) $value[ $key ] );
			}
		}

		return 0.0;
	}

	/**
	 * Get empty partial payment data.
	 *
	 * @return array{provider: string, paid: float, remaining: float, total: float, previous_paid: float, current_paid: float, is_final: bool, deposit_date: string, balance_date: string}
	 */
	private static function get_empty_data() {
		return array(
			'provider'      => '',
			'paid'          => 0.0,
			'remaining'     => 0.0,
			'total'         => 0.0,
			'previous_paid' => 0.0,
			'current_paid'  => 0.0,
			'is_final'      => false,
			'deposit_date'  => '',
			'balance_date'  => '',
		);
	}
}
