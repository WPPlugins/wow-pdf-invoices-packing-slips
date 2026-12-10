<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * WowSubscription integration entry point.
 *
 * @package WINV\Includes\Integrations\WowSubscription
 */

namespace WINV\Includes\Integrations\WowSubscription;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\Documents\OrderMeta;
use WINV\Includes\Utils\DateTimeFormatter;
use WINV\Includes\Utils\OrderHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Groups document lines by subscription and adds subscription details to them.
 *
 * WowSubscription's `wowsub_document_order_context` filter is the only condition:
 * without it every document keeps one plain group and renders as before.
 */
class Integration {

	/**
	 * Where merchants learn about split-payment plans.
	 */
	const SPLIT_PLANS_URL = 'https://www.wpxpo.com/product/wowsubscription/';

	/**
	 * Register hooks. Each one checks for WowSubscription when it runs, so load order does not matter.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'winv_should_generate_document', array( DocumentGate::class, 'filter' ), 10, 3 );
		add_filter( 'winv_admin_data', array( self::class, 'admin_data' ) );
	}

	/**
	 * Tell the builder about the integration. Adds nothing when WowSubscription is inactive.
	 *
	 * @param array $data Localized admin data.
	 * @return array
	 */
	public static function admin_data( $data ) {
		if ( ! SubscriptionContext::is_available() ) {
			return $data;
		}
		$data                                    = is_array( $data ) ? $data : array();
		$data['integrations']                    = isset( $data['integrations'] ) && is_array( $data['integrations'] ) ? $data['integrations'] : array();
		$data['integrations']['wowsubscription'] = array(
			'active'        => SubscriptionContext::is_available(),
			'capabilities'  => SubscriptionContext::capabilities(),
			'splitPlansUrl' => self::SPLIT_PLANS_URL,
			'documents'     => Settings::DOCUMENTS,
		);
		return $data;
	}

	/**
	 * Build prepared template data with owned details hidden, then add `item_groups`.
	 *
	 * Every document gets `item_groups`; without subscription data it is one plain group.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order or refund.
	 * @param string                   $type  Document type.
	 * @param array                    $data  Template settings.
	 * @param callable                 $build Builds the prepared data.
	 * @return array
	 */
	public static function prepare_document( $order, $type, array $data, callable $build ) {
		$context  = in_array( $type, Settings::DOCUMENTS, true ) ? SubscriptionContext::for_order( $order ) : null;
		$source   = self::source_order( $order );
		$prepared = ( new MetaSuppressor( $context, $source ) )->run( $build );
		if ( ! is_array( $prepared ) || empty( $prepared ) ) {
			return $prepared;
		}

		$items      = is_array( $prepared['items'] ?? null ) ? $prepared['items'] : array();
		$free_items = is_array( $prepared['freeLineItems'] ?? null ) ? $prepared['freeLineItems'] : array();

		if ( is_array( $context ) ) {
			$money = static function ( $amount ) use ( $source, $order ) {
				return OrderHelper::format_money( $amount, $source ? $source : $order, true );
			};
			$items      = self::with_subscription_meta( $items, $context, $type, $data, $money );
			$free_items = self::with_subscription_meta( $free_items, $context, $type, $data, $money );

			// Every line on a prepaid delivery is $0; slips must list them whatever the free-line setting says.
			if ( in_array( $type, Settings::SHIPPING_DOCUMENTS, true ) && 'prepaid_delivery' === ( $context['order_kind'] ?? '' ) ) {
				$items      = OrderMeta::sort_prepared_product_rows( array_merge( $items, $free_items ), $prepared['product_sorting'] ?? '' );
				$free_items = array();
			}
		}

		$prepared['item_groups'] = ItemGrouper::group( $items, $free_items, $context, self::group_options( $data, $type ) );
		return $prepared;
	}

	/**
	 * Build builder preview data with owned details hidden, then add raw subscription facts.
	 *
	 * The builder groups rows itself so the preview follows unsaved settings.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  Document type.
	 * @param callable $build Builds the preview data.
	 * @return array
	 */
	public static function prepare_preview( $order, $type, callable $build ) {
		$context = in_array( (string) $type, Settings::DOCUMENTS, true ) ? SubscriptionContext::for_order( $order ) : null;
		$preview = ( new MetaSuppressor( $context, $order instanceof WC_Order ? $order : null ) )->run( $build );
		if ( ! is_array( $preview ) ) {
			return $preview;
		}
		$preview['wowsub'] = is_array( $context ) ? self::preview_context( $context, $order ) : null;
		return $preview;
	}

	/**
	 * Grouping options from template settings.
	 *
	 * Installment headings carry payment details, so only priced documents show them.
	 *
	 * @param array  $data Template settings.
	 * @param string $type Document type.
	 * @return array
	 */
	public static function group_options( array $data, $type ) {
		return array(
			'group_title'        => Settings::text( $data, 'wowsubGroupTitle' ),
			'show_interval'      => Settings::enabled( $data, 'wowsubShowInterval' ),
			'show_installment'   => in_array( $type, Settings::PRICED_DOCUMENTS, true ) && Settings::enabled( $data, 'wowsubShowInstallment' ),
			'installment_label'  => Settings::text( $data, 'wowsubInstallmentLabel' ),
			'down_payment_title' => Settings::text( $data, 'wowsubDownPaymentTitle' ),
			'one_time_title'     => Settings::text( $data, 'wowsubOneTimeTitle' ),
		);
	}

	/**
	 * Format a `Y-m-d` date without shifting it across timezones.
	 *
	 * @param string $date   Date.
	 * @param string $preset Date preset, such as `MMM D, YYYY`.
	 * @return string
	 */
	public static function format_date( $date, $preset ) {
		$value = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date, new \DateTimeZone( 'UTC' ) );
		if ( false === $value ) {
			return (string) $date;
		}
		$format = DateTimeFormatter::preset_to_php_format( $preset, Settings::TEXTS['wowsubBillingPeriodFormat'] );
		return function_exists( 'wp_date' )
			? (string) wp_date( $format, $value->getTimestamp(), new \DateTimeZone( 'UTC' ) )
			: $value->format( $format );
	}

	/**
	 * Add `subscription_meta` rows to prepared rows.
	 *
	 * @param array    $rows    Prepared rows.
	 * @param array    $context Subscription context.
	 * @param string   $type    Document type.
	 * @param array    $data    Template settings.
	 * @param callable $money   Money formatter.
	 * @return array
	 */
	private static function with_subscription_meta( array $rows, array $context, $type, array $data, callable $money ) {
		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$facts                                = $context['items'][ ItemGrouper::row_item_id( $row ) ] ?? null;
			$rows[ $index ]['subscription_meta'] = SubscriptionMetaBuilder::rows( $facts, $type, $data, $money, array( self::class, 'format_date' ) );
		}
		return $rows;
	}

	/**
	 * Context for the builder with amounts already formatted in the order currency.
	 *
	 * @param array    $context Subscription context.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	private static function preview_context( array $context, $order ) {
		$items = array();
		foreach ( $context['items'] as $item_id => $facts ) {
			$fee     = $facts['signup_fee'] ?? null;
			$down    = $facts['down_payment'] ?? null;
			$items[] = array(
				'orderItemId'   => (int) $item_id,
				'contractId'    => (int) ( $facts['contract_id'] ?? 0 ),
				'billingPeriod' => $facts['billing_period'] ?? null,
				'signupFee'     => is_array( $fee ) ? OrderHelper::format_money( (float) $fee['amount'], $order, true ) : null,
				'installment'   => $facts['installment'] ?? null,
				'downPayment'   => is_array( $down ) ? array(
					'amount'        => OrderHelper::format_money( (float) $down['amount'], $order, true ),
					'purchaseTotal' => OrderHelper::format_money( (float) $down['purchase_total'], $order, true ),
				) : null,
				'delivery'      => $facts['delivery'] ?? null,
			);
		}
		$contracts = array();
		foreach ( $context['contracts'] as $contract_id => $contract ) {
			$contracts[] = array(
				'id'       => (int) $contract_id,
				'number'   => (string) ( $contract['number'] ?? '' ),
				'interval' => (string) ( $contract['interval'] ?? '' ),
				'family'   => (string) ( $contract['family'] ?? '' ),
			);
		}
		return array(
			'orderKind' => (string) ( $context['order_kind'] ?? '' ),
			'contracts' => $contracts,
			'items'     => $items,
		);
	}

	/**
	 * Resolve a refund to its parent order.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order or refund.
	 * @return WC_Order|null
	 */
	private static function source_order( $order ) {
		if ( $order instanceof WC_Order_Refund ) {
			$order = wc_get_order( $order->get_parent_id() );
		}
		return $order instanceof WC_Order ? $order : null;
	}
}
