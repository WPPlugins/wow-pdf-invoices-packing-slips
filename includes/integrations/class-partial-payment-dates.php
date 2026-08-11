<?php // phpcs:ignore
/**
 * Partial payment date tracking.
 *
 * @package WINV\Includes\Integrations
 */

namespace WINV\Includes\Integrations;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Records the date a deposit was paid and the date an order became fully
 * paid, for orders using a supported partial-payment provider.
 *
 * For providers that split payments across real WooCommerce suborders (WC
 * Deposits, YITH WooCommerce Deposits, Acowebs payment schedules), each
 * milestone's date is read directly off that suborder's own native
 * `_date_paid` — see `PartialPayments::get_deposit_paid_date()` /
 * `get_balance_paid_date()` — so nothing needs to be recorded here.
 *
 * The one exception is Acowebs's flag-only mode (deposit/second payment are
 * just two booleans on a single order, no suborder), which has no native
 * per-milestone date anywhere. For that case only, this class stamps its own
 * order meta the first time each milestone is observed via the standard
 * WooCommerce order status hook, which fires regardless of whether payment
 * came through checkout, a manual "mark paid" admin action, or a gateway
 * webhook.
 */
class PartialPaymentDates {

	/**
	 * Setup hooks.
	 */
	public function __construct() {
		add_action( 'woocommerce_order_status_changed', array( $this, 'maybe_record_paid_dates' ), 20, 4 );
	}

	/**
	 * Stamp the deposit-paid / balance-paid date the first time each is seen.
	 *
	 * @param int           $order_id Order ID.
	 * @param string        $from Previous status.
	 * @param string        $to New status.
	 * @param WC_Order|null $order Order instance.
	 */
	public function maybe_record_paid_dates( $order_id, $from, $to, $order = null ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order ) {
			return;
		}

		// Resolves to the parent order when $order is itself a WooCommerce
		// Deposits follow-up (balance/installment) child order — that's the
		// order the invoice is actually generated for, and where the dates
		// need to live.
		$data = PartialPayments::get_resolved_data( $order );

		if ( '' === $data['provider'] || $data['paid'] <= 0 ) {
			return;
		}

		$target  = PartialPayments::get_deposit_owner( $order );
		$updated = false;

		// $data['deposit_date']/['balance_date'] are only set here when the
		// provider has no suborder to read a native WooCommerce paid date
		// from (Acowebs flag-only mode) — see PartialPayments::get_data().
		// Providers with real suborders (WC Deposits, YITH, Acowebs schedule)
		// never need this meta at all; PartialPayments::get_deposit_paid_date()
		// / get_balance_paid_date() read their native dates directly.
		if ( '' === $data['deposit_date'] && ! $target->get_meta( PartialPayments::DEPOSIT_PAID_DATE_META, true ) ) {
			$target->update_meta_data( PartialPayments::DEPOSIT_PAID_DATE_META, current_time( 'mysql' ) );
			$updated = true;
		}

		if ( $data['is_final'] && '' === $data['balance_date'] && ! $target->get_meta( PartialPayments::BALANCE_PAID_DATE_META, true ) ) {
			$target->update_meta_data( PartialPayments::BALANCE_PAID_DATE_META, current_time( 'mysql' ) );
			$updated = true;
		}

		if ( $updated ) {
			$target->save();
		}
	}
}
