<?php // phpcs:ignore
/**
 * UBL document context builder.
 *
 * @package WINV\Includes\Ubl
 */

namespace WINV\Includes\Ubl;

use WINV\Includes\DB;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\OrderMeta;
use WINV\Includes\Utils\OrderHelper;

defined( 'ABSPATH' ) || exit;

/**
 * DocumentContext
 */
final class DocumentContext {

	/**
	 * Build normalized context from an order.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Order instance.
	 * @param array                      $settings UBL settings.
	 * @return array
	 */
	public static function from_order( $order, array $settings = array() ) {
		$store_data    = DB::get_instance()->get_store_data();
		$identity      = OrderHelper::get_identity_data( $order, 'inv' );
		$currency_code = method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : '';
		$totals        = OrderHelper::get_totals_data( $order );
		$tax_subtotals = self::build_tax_subtotals( $order, $totals );
		$line_context  = self::build_lines( $order );
		$embedded_pdf  = self::build_embedded_pdf( $order, $settings );

		return array(
			'identity'        => array(
				'order_number'   => $identity['order_number'] ?? '',
				'invoice_number' => $identity['invoice_number'] ?? '',
				'issue_date'     => self::format_date_from_timestamp( self::resolve_issue_timestamp( $order ) ),
				'due_date'       => self::format_date_from_timestamp( self::resolve_due_timestamp( $order ) ),
			),
			'buyer_reference' => (string) ( $identity['order_number'] ?? '' ),
			'currency_code'   => $currency_code,
			'supplier'        => self::build_supplier( $store_data, $settings ),
			'customer'        => self::build_customer( $order ),
			'payment'         => array(
				'method_title' => method_exists( $order, 'get_payment_method_title' ) ? (string) $order->get_payment_method_title() : '',
			),
			'lines'           => $line_context,
			'totals'          => array_merge(
				$totals,
				array(
					'line_extension_total' => self::calculate_line_extension_total( $line_context ),
					'tax_exclusive_total'  => max( 0, (float) $totals['total'] - (float) $totals['tax'] ),
				)
			),
			'tax_subtotals'   => $tax_subtotals,
			'embedded_pdf'    => $embedded_pdf,
		);
	}

	/**
	 * Build supplier context.
	 *
	 * @param array $store_data Store data.
	 * @param array $settings UBL settings.
	 * @return array
	 */
	private static function build_supplier( array $store_data, array $settings ) {
		list( $country_code, $state_code ) = self::get_store_country_state_codes();

		return array(
			'name'            => trim( (string) ( $store_data['storeName'] ?? get_bloginfo( 'name' ) ) ),
			'street'          => trim( (string) ( get_option( 'woocommerce_store_address', '' ) ) ),
			'street_2'        => trim( (string) ( get_option( 'woocommerce_store_address_2', '' ) ) ),
			'city'            => trim( (string) ( get_option( 'woocommerce_store_city', $store_data['storeCity'] ?? '' ) ) ),
			'postcode'        => trim( (string) ( get_option( 'woocommerce_store_postcode', $store_data['storeZip'] ?? '' ) ) ),
			'state'           => trim( (string) $state_code ),
			'country_code'    => trim( (string) $country_code ),
			'email'           => trim( (string) ( $store_data['storeEmail'] ?? get_option( 'admin_email', '' ) ) ),
			'phone'           => trim( (string) ( $store_data['storePhoneNumber'] ?? '' ) ),
			'tax_id'          => trim( (string) ( $store_data['storeTaxId'] ?? '' ) ),
			'endpoint_id'     => trim( (string) ( $settings['supplierEndpointId'] ?? '' ) ),
			'endpoint_scheme' => trim( (string) ( $settings['supplierEndpointScheme'] ?? '' ) ),
			'legal_id'        => trim( (string) ( $settings['supplierLegalEntityId'] ?? '' ) ),
			'legal_scheme'    => trim( (string) ( $settings['supplierLegalEntityScheme'] ?? '' ) ),
		);
	}

	/**
	 * Build customer context.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Order instance.
	 * @return array
	 */
	private static function build_customer( $order ) {
		return array(
			'name'            => OrderHelper::get_person_name( $order, 'billing' ),
			'street'          => method_exists( $order, 'get_billing_address_1' ) ? (string) $order->get_billing_address_1() : '',
			'street_2'        => method_exists( $order, 'get_billing_address_2' ) ? (string) $order->get_billing_address_2() : '',
			'city'            => method_exists( $order, 'get_billing_city' ) ? (string) $order->get_billing_city() : '',
			'postcode'        => method_exists( $order, 'get_billing_postcode' ) ? (string) $order->get_billing_postcode() : '',
			'state'           => method_exists( $order, 'get_billing_state' ) ? (string) $order->get_billing_state() : '',
			'country_code'    => method_exists( $order, 'get_billing_country' ) ? (string) $order->get_billing_country() : '',
			'email'           => method_exists( $order, 'get_billing_email' ) ? (string) $order->get_billing_email() : '',
			'phone'           => method_exists( $order, 'get_billing_phone' ) ? (string) $order->get_billing_phone() : '',
			'tax_id'          => (string) OrderHelper::get_meta_any( $order, array( '_billing_vat', '_billing_vat_number', '_vat_number' ) ),
			'endpoint_id'     => (string) OrderHelper::get_meta_any( $order, array( '_billing_peppol_endpoint_id', '_peppol_endpoint_id' ) ),
			'endpoint_scheme' => (string) OrderHelper::get_meta_any( $order, array( '_billing_peppol_endpoint_scheme', '_peppol_endpoint_scheme' ) ),
			'legal_id'        => (string) OrderHelper::get_meta_any( $order, array( '_billing_company_registration_number', '_billing_company_id' ) ),
			'legal_scheme'    => '',
		);
	}

	/**
	 * Build invoice line contexts.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Order instance.
	 * @return array
	 */
	private static function build_lines( $order ) {
		$lines = array();
		$index = 1;

		foreach ( (array) $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			$quantity      = (float) $item->get_quantity();
			$line_total    = (float) $item->get_total();
			$line_tax      = (float) $item->get_total_tax();
			$line_subtotal = (float) $item->get_subtotal();
			$price_amount  = $quantity > 0 ? $line_subtotal / $quantity : $line_subtotal;
			$tax_percent   = $line_total > 0 ? ( $line_tax / $line_total ) * 100 : 0;
			$tax_category  = $line_tax > 0 ? 'S' : 'O';

			$lines[] = array(
				'id'                    => (string) $index,
				'name'                  => method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '',
				'quantity'              => $quantity,
				'unit_code'             => 'C62',
				'line_extension_amount' => $line_total,
				'tax_amount'            => $line_tax,
				'tax_category'          => $tax_category,
				'tax_percent'           => $tax_percent,
				'tax_scheme'            => 'VAT',
				'price_amount'          => $price_amount,
			);

			++$index;
		}

		return $lines;
	}

	/**
	 * Build tax subtotals.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Order instance.
	 * @param array                      $totals Order totals.
	 * @return array
	 */
	private static function build_tax_subtotals( $order, array $totals ) {
		$subtotals = array();
		$taxable   = max( 0, (float) $totals['total'] - (float) $totals['tax'] );

		foreach ( (array) $order->get_items( 'tax' ) as $tax_item ) {
			$tax_amount = (float) $tax_item->get_tax_total() + (float) $tax_item->get_shipping_tax_total();
			$percent    = method_exists( $tax_item, 'get_rate_percent' ) ? (float) $tax_item->get_rate_percent() : 0;

			if ( $tax_amount <= 0 ) {
				continue;
			}

			$subtotals[] = array(
				'taxable_amount' => $taxable,
				'tax_amount'     => $tax_amount,
				'percent'        => $percent,
				'category'       => 'S',
				'scheme'         => 'VAT',
			);
		}

		if ( empty( $subtotals ) ) {
			$subtotals[] = array(
				'taxable_amount' => $taxable,
				'tax_amount'     => (float) $totals['tax'],
				'percent'        => 0,
				'category'       => (float) $totals['tax'] > 0 ? 'S' : 'O',
				'scheme'         => 'VAT',
			);
		}

		return $subtotals;
	}

	/**
	 * Build embedded PDF metadata.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Order instance.
	 * @param array                      $settings UBL settings.
	 * @return array
	 */
	private static function build_embedded_pdf( $order, array $settings ) {
		if ( empty( $settings['includePdfAttachment'] ) ) {
			return array();
		}

		$result = DocumentService::render_document_for_order( (int) $order->get_id(), 'inv' );

		if ( ! $result || '' === (string) $result['bytes'] ) {
			return array();
		}

		return array(
			'bytes'    => (string) $result['bytes'],
			'filename' => (string) $result['filename'],
		);
	}

	/**
	 * Resolve issue timestamp.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Order instance.
	 * @return int
	 */
	private static function resolve_issue_timestamp( $order ) {
		$invoice_meta = new OrderMeta( $order, 'inv' );
		$timestamp    = (int) $invoice_meta->get_metadata( 'timestamp', 0 );

		if ( $timestamp > 0 ) {
			return $timestamp;
		}

		$date_created = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;

		return $date_created ? (int) $date_created->getTimestamp() : time();
	}

	/**
	 * Resolve due timestamp.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Order instance.
	 * @return int
	 */
	private static function resolve_due_timestamp( $order ) {
		$paid_date = method_exists( $order, 'get_date_paid' ) ? $order->get_date_paid() : null;

		if ( $paid_date ) {
			return (int) $paid_date->getTimestamp();
		}

		return self::resolve_issue_timestamp( $order );
	}

	/**
	 * Format a timestamp as UBL date.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private static function format_date_from_timestamp( $timestamp ) {
		if ( $timestamp <= 0 ) {
			return '';
		}

		return gmdate( 'Y-m-d', (int) $timestamp );
	}

	/**
	 * Calculate the summed line extension total.
	 *
	 * @param array $lines Line contexts.
	 * @return float
	 */
	private static function calculate_line_extension_total( array $lines ) {
		$total = 0.0;

		foreach ( $lines as $line ) {
			$total += (float) ( $line['line_extension_amount'] ?? 0 );
		}

		return $total;
	}

	/**
	 * Resolve store country and state codes.
	 *
	 * @return array{0:string,1:string}
	 */
	private static function get_store_country_state_codes() {
		$base  = (string) get_option( 'woocommerce_default_country', '' );
		$parts = explode( ':', $base );

		return array(
			strtoupper( trim( (string) ( $parts[0] ?? '' ) ) ),
			trim( (string) ( $parts[1] ?? '' ) ),
		);
	}
}
