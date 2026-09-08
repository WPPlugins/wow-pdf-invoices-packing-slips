<?php // phpcs:ignore

namespace WINV\Includes\Utils;

use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Order_Refund;
use WINV\Includes\DB;
use WINV\Includes\Documents\CreditNoteCaseBuilder;
use WINV\Includes\Documents\OrderMeta;
use WINV\Includes\Integrations\Vat;
use WINV\Includes\Integrations\PartialPayments;

defined( 'ABSPATH' ) || exit;

/**
 * Shared WooCommerce order helpers.
 */
class OrderHelper {

	/**
	 * Resolve an order object from an order object or ID.
	 *
	 * @param mixed $order_or_id Order object or ID.
	 * @return WC_Order|WC_Order_Refund|null
	 */
	public static function get_order( $order_or_id ) {
		if ( is_a( $order_or_id, 'WC_Order' ) || is_a( $order_or_id, 'WC_Order_Refund' ) ) {
			return $order_or_id;
		}

		if ( is_numeric( $order_or_id ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_or_id );
			return false !== $order ? $order : null;
		}

		return null;
	}

	/**
	 * Get the latest WooCommerce order.
	 *
	 * @return WC_Order|false
	 */
	public static function get_latest_order() {
		$statuses = array_diff(
			array_keys( wc_get_order_statuses() ),
			array(
				'wc-checkout-draft',
				'checkout-draft',
				'draft',
				'auto-draft',
				'new',
				'trash',
			)
		);

		$order_ids = wc_get_orders(
			array(
				'type'    => 'shop_order',
				'status'  => array_values( $statuses ),
				'limit'   => 1,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'ids',
			)
		);

		if ( empty( $order_ids ) ) {
			return false;
		}

		return wc_get_order( reset( $order_ids ) );
	}

	/**
	 * Build invoice/order identity fields.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param string                   $document_type Document type.
	 * @return array
	 */
	public static function get_identity_data( $order, $document_type = 'inv' ) {
		$document_meta  = new OrderMeta( $order, $document_type );
		$order_id       = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
		$order_number   = method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order_id;
		$order_date     = '';
		$invoice_date   = '';
		$invoice_number = (string) $document_meta->get_metadata( OrderMeta::get_invoice_id_key(), '' );
		$id             = $document_meta->get_metadata( 'id' );
		$invoice_ts     = (int) $document_meta->get_metadata( 'timestamp', 0 );
		$date_created   = method_exists( $order, 'get_date_created' ) && $order->get_date_created()
			? DateTimeFormatter::format_wc_datetime( $order->get_date_created(), 'datetime' )
			: '';

		if ( method_exists( $order, 'get_date_created' ) && $order->get_date_created() ) {
			$order_date = DateTimeFormatter::format_wc_datetime( $order->get_date_created(), 'date' );
		}

		if ( $invoice_ts > 0 ) {
			$invoice_date = DateTimeFormatter::format_timestamp( $invoice_ts, 'date' );
		} else {
			$invoice_date = $order_date;
		}

		if ( '' === $invoice_number ) {
			$invoice_number = $order_number;
		}

		return array(
			'order_id'       => $order_id,
			'order_number'   => $order_number,
			'order_date'     => $order_date,
			'invoice_date'   => $invoice_date,
			'id'             => $id,
			'invoice_number' => $invoice_number,
			'date_created'   => $date_created,
		);
	}

	/**
	 * Read the first non-empty meta value from a set of keys.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param array|string             $keys Meta keys.
	 * @return mixed
	 */
	public static function get_meta_any( $order, $keys ) {
		$keys = is_array( $keys ) ? $keys : array( (string) $keys );

		foreach ( $keys as $key ) {
			$key = (string) $key;
			if ( '' === $key || ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
				continue;
			}

			$value = $order->get_meta( $key, true );
			if ( '' !== trim( wp_strip_all_tags( (string) $value ) ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Get a formatted billing or shipping name.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param string                   $type Name context.
	 * @return string
	 */
	public static function get_person_name( $order, $type ) {
		$formatted_method = 'get_formatted_' . $type . '_full_name';
		$first_method     = 'get_' . $type . '_first_name';
		$last_method      = 'get_' . $type . '_last_name';
		$company_method   = 'get_' . $type . '_company';

		if ( method_exists( $order, $formatted_method ) ) {
			$formatted_name = trim( (string) $order->$formatted_method() );
			if ( '' !== $formatted_name ) {
				return $formatted_name;
			}
		}

		$name = trim(
			implode(
				' ',
				array_filter(
					array(
						method_exists( $order, $first_method ) ? (string) $order->$first_method() : '',
						method_exists( $order, $last_method ) ? (string) $order->$last_method() : '',
					)
				)
			)
		);

		if ( '' !== $name ) {
			return $name;
		}

		return method_exists( $order, $company_method ) ? trim( (string) $order->$company_method() ) : '';
	}

	/**
	 * Resolve the best customer display name for verification.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return string
	 */
	public static function get_verification_customer_name( $order ) {
		$name = trim( self::get_person_name( $order, 'billing' ) );

		if ( '' !== $name ) {
			return $name;
		}

		$company = method_exists( $order, 'get_billing_company' ) ? trim( (string) $order->get_billing_company() ) : '';

		if ( '' !== $company ) {
			return $company;
		}

		$email = method_exists( $order, 'get_billing_email' ) ? trim( (string) $order->get_billing_email() ) : '';

		if ( '' !== $email ) {
			return $email;
		}

		return __( 'Customer', 'wow-pdf-invoices-packing-slips' );
	}

	/**
	 * Resolve payment text for verification.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return string
	 */
	public static function get_verification_payment_text( $order ) {
		if ( method_exists( $order, 'is_paid' ) && $order->is_paid() ) {
			return __( 'Paid', 'wow-pdf-invoices-packing-slips' );
		}

		$status = method_exists( $order, 'get_status' ) ? sanitize_key( (string) $order->get_status() ) : '';

		if ( '' !== $status && function_exists( 'wc_get_order_status_name' ) ) {
			return (string) wc_get_order_status_name( $status );
		}

		$payment_method = method_exists( $order, 'get_payment_method_title' ) ? trim( (string) $order->get_payment_method_title() ) : '';

		if ( '' !== $payment_method ) {
			return $payment_method;
		}

		return __( 'Unavailable', 'wow-pdf-invoices-packing-slips' );
	}

	/**
	 * Build a human-readable tax display string for verification.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param array                    $totals Totals data.
	 * @return string
	 */
	public static function get_verification_tax_display( $order, array $totals ) {
		$tax_amount = (float) ( $totals['tax'] ?? 0 );
		$formatted  = self::format_money( $tax_amount, $order, true );
		$percents   = array();

		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( (array) $order->get_items( 'tax' ) as $tax_item ) {
				if ( ! is_object( $tax_item ) || ! method_exists( $tax_item, 'get_rate_percent' ) ) {
					continue;
				}

				$percent = trim( (string) $tax_item->get_rate_percent() );

				if ( '' === $percent ) {
					continue;
				}

				$percents[] = rtrim( rtrim( $percent, '0' ), '.' );
			}
		}

		$percents = array_values( array_unique( array_filter( $percents ) ) );

		if ( 1 === count( $percents ) ) {
			return $formatted . ' (' . $percents[0] . '%)';
		}

		return $formatted;
	}

	/**
	 * Build a single joined address line.
	 *
	 * @param array $parts Address parts.
	 * @return string
	 */
	public static function build_address_line( array $parts ) {
		$parts = array_values(
			array_filter(
				array_map(
					static function ( $value ) {
						return trim( wp_strip_all_tags( (string) $value ) );
					},
					$parts
				),
				static function ( $value ) {
					return '' !== $value;
				}
			)
		);

		return implode( ', ', $parts );
	}

	/**
	 * Build a joined address line from order billing or shipping fields.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param string                   $address_type Address type.
	 * @return string
	 */
	public static function build_order_address_line( $order, $address_type ) {
		$address_type = 'shipping' === $address_type ? 'shipping' : 'billing';

		$country_method   = 'get_' . $address_type . '_country';
		$state_method     = 'get_' . $address_type . '_state';
		$country_code     = method_exists( $order, $country_method ) ? (string) $order->$country_method() : '';
		$resolved_state   = self::resolve_state_name(
			$country_code,
			method_exists( $order, $state_method ) ? (string) $order->$state_method() : ''
		);
		$resolved_country = self::resolve_country_name( $country_code );

		return self::build_address_line(
			array(
				self::get_order_address_part( $order, $address_type, 'address_1' ),
				self::get_order_address_part( $order, $address_type, 'address_2' ),
				self::get_order_address_part( $order, $address_type, 'city' ),
				$resolved_state,
				self::get_order_address_part( $order, $address_type, 'postcode' ),
				$resolved_country,
			)
		);
	}

	/**
	 * Read a single order address field when available.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param string                   $address_type Address type.
	 * @param string                   $field Field suffix.
	 * @return string
	 */
	private static function get_order_address_part( $order, $address_type, $field ) {
		$method = 'get_' . $address_type . '_' . $field;

		return method_exists( $order, $method ) ? (string) $order->$method() : '';
	}

	/**
	 * Resolve a country code to its WooCommerce display name.
	 *
	 * @param string $country_code Country code.
	 * @return string
	 */
	private static function resolve_country_name( $country_code ) {
		$country_code = strtoupper( trim( (string) $country_code ) );
		$countries    = array();

		if ( '' === $country_code ) {
			return '';
		}

		if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) && method_exists( WC()->countries, 'get_countries' ) ) {
			$countries = WC()->countries->get_countries();
		} elseif ( class_exists( 'WC_Countries' ) ) {
			$countries = ( new \WC_Countries() )->get_countries();
		}

		if ( isset( $countries[ $country_code ] ) && '' !== trim( (string) $countries[ $country_code ] ) ) {
			return (string) $countries[ $country_code ];
		}

		return $country_code;
	}

	/**
	 * Resolve a state code to its WooCommerce display name.
	 *
	 * @param string $country_code Country code.
	 * @param string $state_code State code.
	 * @return string
	 */
	private static function resolve_state_name( $country_code, $state_code ) {
		$state_code   = trim( (string) $state_code );
		$country_code = strtoupper( trim( (string) $country_code ) );

		if ( '' === $state_code ) {
			return '';
		}

		if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) ) {
			$states = WC()->countries->get_states( $country_code );

			if ( isset( $states[ $state_code ] ) && '' !== trim( (string) $states[ $state_code ] ) ) {
				return (string) $states[ $state_code ];
			}
		}

		return $state_code;
	}

	/**
	 * Build common order totals.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array
	 */
	public static function get_totals_data( $order ) {
		$subtotal    = method_exists( $order, 'get_subtotal' ) ? (float) $order->get_subtotal() : 0;
		$discount    = method_exists( $order, 'get_discount_total' ) ? (float) $order->get_discount_total() : 0;
		$tax         = method_exists( $order, 'get_total_tax' ) ? (float) $order->get_total_tax() : 0;
		$shipping    = method_exists( $order, 'get_shipping_total' ) ? (float) $order->get_shipping_total() : 0;
		$fees        = self::get_fee_totals_data( $order );
		$order_total = method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0;
		$refunded    = method_exists( $order, 'get_total_refunded' ) ? (float) $order->get_total_refunded() : 0;
		// Resolved (parent-fallback): a WooCommerce Deposits follow-up
		// (balance) order invoiced on its own carries no deposit meta itself
		// and its own total is just the remaining-balance amount, not the
		// real order value — resolve via its parent the same way line items
		// do (see PartialPayments::get_line_item_full_amount()).
		$partial_payment_data = PartialPayments::get_resolved_data( $order );
		$total                = '' !== $partial_payment_data['provider'] ? max( $order_total, (float) $partial_payment_data['total'] ) : $order_total;
		$paid                 = 0.0;

		// Some providers (WooCommerce Deposits) scale the order's own item
		// totals down to just the deposit portion, which is why $total above
		// can end up larger than $order_total — reconstructed from the
		// items' real full price. Subtotal needs the same adjustment, or it
		// would show the scaled (deposit) amount while the item rows and
		// Total both show the real price.
		if ( '' !== $partial_payment_data['provider'] && $total > $order_total ) {
			$subtotal += ( $total - $order_total );
		}

		if ( '' !== $partial_payment_data['provider'] && $partial_payment_data['paid'] > 0 ) {
			$paid = $partial_payment_data['paid'];
		} elseif ( method_exists( $order, 'is_paid' ) && $order->is_paid() ) {
			$paid = max( 0, $total - $refunded );
		}

		return array(
			'subtotal'                      => $subtotal,
			'discount'                      => $discount,
			'tax'                           => $tax,
			'shipping'                      => $shipping,
			'fees'                          => $fees,
			'total'                         => $total,
			'refunded'                      => $refunded,
			'paid'                          => $paid,
			'partial_payment'               => $partial_payment_data['paid'],
			'partial_payment_remaining'     => $partial_payment_data['remaining'],
			'partial_payment_provider'      => $partial_payment_data['provider'],
			'partial_payment_previous_paid' => (float) $partial_payment_data['previous_paid'],
			'partial_payment_current_paid'  => (float) $partial_payment_data['current_paid'],
			'partial_payment_is_final'      => (bool) $partial_payment_data['is_final'],
		);
	}

	/**
	 * Get fee totals for an order.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array<int, array<string, float|string>>
	 */
	public static function get_fee_totals_data( $order ) {
		$fee_items = method_exists( $order, 'get_items' ) ? $order->get_items( 'fee' ) : array();
		$fees      = array();

		foreach ( $fee_items as $fee_item ) {
			if ( ! $fee_item instanceof WC_Order_Item_Fee ) {
				continue;
			}

			$amount = (float) $fee_item->get_total();
			$tax    = (float) $fee_item->get_total_tax();

			if ( 0.0 === $amount && 0.0 === $tax ) {
				continue;
			}

			$label = trim( wp_strip_all_tags( (string) $fee_item->get_name() ) );

			$fees[] = array(
				'label'  => '' !== $label ? $label : esc_html__( 'Fee', 'wow-pdf-invoices-packing-slips' ),
				'amount' => $amount,
			);
		}

		return $fees;
	}

	/**
	 * Build normalized line-item data.
	 *
	 * @param WC_Order_Item_Product    $item Line item.
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array
	 */
	public static function get_line_item_data( WC_Order_Item_Product $item, $order ) {
		$qty           = (float) $item->get_quantity();
		$line_subtotal = (float) $item->get_subtotal();
		$line_total    = (float) $item->get_total();
		$line_tax      = (float) $item->get_total_tax();

		// Some providers (WooCommerce Deposits) store the item's own
		// get_total()/get_subtotal() as just the deposit portion, not the
		// product's real price — show the real price on the row, with the
		// deposit amount called out separately via the deposit_amount field
		// below, rather than making the row look like the product itself
		// only costs the deposit amount.
		$full_amount = PartialPayments::get_line_item_full_amount( $item );

		if ( $full_amount > 0 ) {
			$line_subtotal = $full_amount;
			$line_total    = $full_amount;
		}

		$unit_amount         = $qty > 0 ? $line_subtotal / $qty : $line_subtotal;
		$after_discount      = $qty > 0 ? $line_total / $qty : $line_total;
		$discount_percentage = $line_subtotal > 0 ? ( ( $line_subtotal - $line_total ) / $line_subtotal ) * 100 : 0;
		$tax_percentage      = $line_total > 0 ? ( $line_tax / $line_total ) * 100 : 0;
		$deposit_amount      = PartialPayments::get_line_item_deposit_amount( $item );
		$product             = $item->get_product();
		$variation_html      = wc_display_item_meta(
			$item,
			array(
				'echo'      => false,
				'separator' => ', ',
			)
		);

		$variation = str_replace( "\u{00A0}", ' ', trim( html_entity_decode( wp_strip_all_tags( (string) $variation_html ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) ) );

		return array(
			'name'             => method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '',
			'variation'        => $variation,
			'sku'              => ( $product && method_exists( $product, 'get_sku' ) ) ? (string) $product->get_sku() : '',
			'product'          => $product,
			'image_url'        => self::get_product_image_url( $product ),
			'amount'           => self::format_money( $unit_amount, $order, true ),
			'discount_percent' => self::format_percent( $discount_percentage ),
			'after_discount'   => self::format_money( $after_discount, $order, true ),
			'deposit_amount'   => $deposit_amount > 0 ? self::format_money( $deposit_amount, $order, true ) : '',
			'qty_display'      => self::format_quantity( $qty ),
			'tax_percent'      => self::format_percent( $tax_percentage ),
			'tax_amount'       => self::format_money( $line_tax, $order, true ),
			'total'            => self::format_money( $line_total + $line_tax, $order, true ),
			'weight'           => self::get_product_weight_display( $product ),
			'dimensions'       => self::get_product_dimensions_display( $product ),
		);
	}

	/**
	 * Get a thumbnail URL for a product.
	 *
	 * Uses a small dedicated PDF thumbnail size (registered in Init) instead of
	 * the site's global 'thumbnail' setting, which can be arbitrarily large and
	 * bloats the generated PDF file size.
	 *
	 * @param mixed  $product Product object.
	 * @param string $size Image size.
	 * @return string
	 */
	public static function get_product_image_url( $product, $size = 'winv_pdf_product_thumb' ) {
		if ( ! $product || ! method_exists( $product, 'get_image_id' ) || ! function_exists( 'wp_get_attachment_image_url' ) ) {
			return '';
		}

		$image_id = (int) $product->get_image_id();

		if ( $image_id <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $image_id, $size );

		// If the small size hasn't been generated yet (image uploaded before this size was registered), create it now.
		if ( 'winv_pdf_product_thumb' === $size && function_exists( 'image_get_intermediate_size' ) && ! image_get_intermediate_size( $image_id, $size ) ) {
			$regenerated = self::maybe_generate_pdf_thumb( $image_id );
			if ( $regenerated ) {
				$url = wp_get_attachment_image_url( $image_id, $size );
			}
		}

		return esc_url_raw( (string) $url );
	}

	/**
	 * Generate the small PDF product thumbnail size on demand for an existing attachment.
	 *
	 * @param int $image_id Attachment ID.
	 * @return bool True on success.
	 */
	private static function maybe_generate_pdf_thumb( int $image_id ): bool {
		if ( ! function_exists( 'wp_get_image_editor' ) ) {
			return false;
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$file = get_attached_file( $image_id );

		if ( ! $file || ! file_exists( $file ) ) {
			return false;
		}

		$metadata = wp_generate_attachment_metadata( $image_id, $file );

		if ( is_array( $metadata ) ) {
			wp_update_attachment_metadata( $image_id, $metadata );
			return isset( $metadata['sizes']['winv_pdf_product_thumb'] );
		}

		return false;
	}

	/**
	 * Get formatted product weight for preview table output.
	 *
	 * @param object|null $product Product object.
	 * @return string
	 */
	private static function get_product_weight_display( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_weight' ) ) {
			return '';
		}

		$weight = trim( (string) $product->get_weight() );

		if ( '' === $weight ) {
			return '';
		}

		if ( function_exists( 'wc_format_weight' ) ) {
			return trim( wp_strip_all_tags( (string) wc_format_weight( $weight ) ) );
		}

		return $weight;
	}

	/**
	 * Get formatted product dimensions for preview table output.
	 *
	 * @param object|null $product Product object.
	 * @return string
	 */
	private static function get_product_dimensions_display( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_dimensions' ) ) {
			return '';
		}

		$dimensions = $product->get_dimensions( false );

		if (
			! is_array( $dimensions ) ||
			empty(
				array_filter(
					$dimensions,
					static function ( $value ) {
						return '' !== trim( (string) $value );
					}
				)
			)
		) {
			return '';
		}

		if ( function_exists( 'wc_format_dimensions' ) ) {
			return trim( html_entity_decode( wp_strip_all_tags( (string) wc_format_dimensions( $dimensions ) ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) );
		}

		return implode(
			' x ',
			array_values(
				array_filter(
					array_map( 'strval', $dimensions ),
					'strlen'
				)
			)
		);
	}

	/**
	 * Get the deposit amount paid so far from a totals array, mirroring
	 * TemplateDataPreparer::build_totals() — before the balance is paid this
	 * is the amount paid so far, once final it's what was paid before the
	 * final/balance installment.
	 *
	 * @param array $totals Totals data from get_totals_data().
	 * @return float
	 */
	private static function get_partial_payment_deposit_amount( array $totals ) {
		return ! empty( $totals['partial_payment_is_final'] )
			? (float) $totals['partial_payment_previous_paid']
			: (float) $totals['partial_payment'];
	}

	/**
	 * Format an amount using WooCommerce currency settings when available.
	 *
	 * @param float                    $amount Amount.
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param bool                     $plain_text Return plain text output.
	 * @return string
	 */
	public static function format_money( $amount, $order, $plain_text = false ) {
		$amount                    = (float) $amount;
		$currency                  = method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : '';
		$settings                  = DB::get_instance()->get_settings();
		$extended_currency_support = ! empty( $settings['extendCurrencySymbolSupport'] );

		if ( function_exists( 'wc_price' ) ) {
			$formatted = wc_price(
				$amount,
				array(
					'currency' => $currency,
				)
			);

			if ( $plain_text || ! $extended_currency_support ) {
				return html_entity_decode( wp_strip_all_tags( (string) $formatted ), ENT_QUOTES, get_bloginfo( 'charset' ) );
			}

			if ( self::currency_requires_symbol_font( $currency ) ) {
				$formatted = str_replace(
					'woocommerce-Price-currencySymbol"',
					'woocommerce-Price-currencySymbol" style="font-family: currencies; font-size: 15px;"',
					(string) $formatted
				);
			}

			return $formatted;
		}

		return number_format( $amount, 2, '.', ',' );
	}

	/**
	 * Format a percentage string.
	 *
	 * @param float $value Numeric percentage.
	 * @return string
	 */
	public static function format_percent( $value ) {
		$value = round( (float) $value, 2 );

		if ( floor( $value ) === $value ) {
			return (string) (int) $value . '%';
		}

		return rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' ) . '%';
	}

	/**
	 * Format display quantity.
	 *
	 * @param float $qty Quantity.
	 * @return string
	 */
	public static function format_quantity( $qty ) {
		$qty = (float) $qty;

		if ( floor( $qty ) === $qty ) {
			return (string) (int) $qty;
		}

		return rtrim( rtrim( number_format( $qty, 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * Calculate the total item weight for an order.
	 *
	 * @param WC_Order $order Order instance.
	 * @return float
	 */
	public static function get_total_weight( WC_Order $order ) {
		$items        = method_exists( $order, 'get_items' ) ? $order->get_items( 'line_item' ) : array();
		$total_weight = 0.0;

		foreach ( $items as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$product = $item->get_product();

			if ( ! $product || ! method_exists( $product, 'has_weight' ) || ! $product->has_weight() ) {
				continue;
			}

			$total_weight += (float) $product->get_weight() * (float) $item->get_quantity();
		}

		return $total_weight;
	}

	/**
	 * Build preview payload for builder consumers.
	 *
	 * @param WC_Order $order Order instance.
	 * @param string   $doc_type Document type.
	 * @return array
	 */
	public static function get_preview_data( WC_Order $order, $doc_type = 'inv' ) {
		// Credit note previews show the combined credited lines/totals across
		// all of the order's refunds, not the whole order — same
		// case-classified logic as the PDF (CreditNoteCaseBuilder).
		$is_credit_note      = ( 'cn' === $doc_type );
		$credit_note_preview = $is_credit_note ? self::get_credit_note_preview_overrides( $order ) : null;

		$identity         = self::get_identity_data( $order, $doc_type );
		$totals           = self::get_totals_data( $order );
		$first_name       = method_exists( $order, 'get_billing_first_name' ) ? sanitize_text_field( $order->get_billing_first_name() ) : '';
		$last_name        = method_exists( $order, 'get_billing_last_name' ) ? sanitize_text_field( $order->get_billing_last_name() ) : '';
		$company          = method_exists( $order, 'get_billing_company' ) ? sanitize_text_field( $order->get_billing_company() ) : '';
		$email            = method_exists( $order, 'get_billing_email' ) ? sanitize_email( $order->get_billing_email() ) : '';
		$status           = method_exists( $order, 'get_status' ) ? (string) $order->get_status() : '';
		$currency         = method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : get_woocommerce_currency();
		$billing_name     = trim( $first_name . ' ' . $last_name );
		$display_name     = $billing_name ? $billing_name : $company;
		$display_name     = $display_name ? $display_name : $email;
		$payment_method   = method_exists( $order, 'get_payment_method_title' ) ? (string) $order->get_payment_method_title() : '';
		$customer_note    = method_exists( $order, 'get_customer_note' ) ? (string) $order->get_customer_note() : '';
		$billing_phone    = method_exists( $order, 'get_billing_phone' ) ? trim( (string) $order->get_billing_phone() ) : '';

		/** This filter is documented in includes/templates/class-template-data-preparer.php. */
		$custom_meta_rows = apply_filters( 'winv_order_meta_rows', array(), $order, array() );
		$shipping_name    = self::get_person_name( $order, 'shipping' );
		$shipping_phone   = method_exists( $order, 'get_shipping_phone' ) ? trim( (string) $order->get_shipping_phone() ) : '';
		$formatted_total  = self::format_money( $totals['total'], $order, true );
		$total_weight     = self::format_quantity( self::get_total_weight( $order ) );
		$billing_address  = self::build_order_address_line( $order, 'billing' );
		$shipping_address = self::build_order_address_line( $order, 'shipping' );
		$vat_id           = self::get_preview_vat_id( $order, $doc_type );
		$billing_tax_id   = null !== $vat_id ? $vat_id : '';
		$shipping_tax_id  = null !== $vat_id ? $vat_id : '';

		$label = sprintf(
			/* translators: 1: order number, 2: customer or company, 3: email */
			__( '#%1$s - %2$s%3$s', 'wow-pdf-invoices-packing-slips' ),
			$identity['order_number'],
			$display_name ? $display_name : __( 'Unknown customer', 'wow-pdf-invoices-packing-slips' ),
			$email && $email !== $display_name ? ' (' . $email . ')' : ''
		);

		return array(
			'id'                    => $identity['order_id'],
			'docId'                 => $identity['id'],
			'orderNumber'           => $identity['order_number'],
			'invoiceNumber'         => $identity['invoice_number'],
			'invoiceDate'           => $identity['invoice_date'],
			'billingName'           => $billing_name,
			'billingCompany'        => $company,
			'billingEmail'          => $email,
			'dateCreated'           => $identity['date_created'],
			'orderDate'             => $identity['order_date'],
			'paymentMethod'         => $payment_method,
			'billingAddress'        => $billing_address,
			'billingPhone'          => $billing_phone,
			'customMetaRows'        => $custom_meta_rows,
			'billingTaxId'          => $billing_tax_id,
			'shippingName'          => $shipping_name,
			'shippingAddress'       => $shipping_address,
			'shippingPhone'         => $shipping_phone,
			'shippingTaxId'         => $shipping_tax_id,
			'items'                 => $is_credit_note ? ( $credit_note_preview ? $credit_note_preview['items'] : array() ) : self::get_preview_items( $order ),
			'freeLineItems'         => $is_credit_note ? array() : self::get_free_line_items( $order ),
			'subtotal'              => $is_credit_note ? '' : self::format_money( $totals['subtotal'], $order, true ),
			'discount'              => $is_credit_note ? '' : self::format_money( $totals['discount'], $order, true ),
			'tax'                   => $is_credit_note ? '' : self::format_money( $totals['tax'], $order, true ),
			'shippingAmount'        => $is_credit_note ? '' : self::format_money( $totals['shipping'], $order, true ),
			'paid'                  => self::format_money( $totals['paid'], $order, true ),
			'isPartialPayment'      => 'inv' === $doc_type && '' !== $totals['partial_payment_provider'],
			'isFinalPartialPayment' => 'inv' === $doc_type && ! empty( $totals['partial_payment_is_final'] ),
			'depositPaymentAmount'  => self::get_partial_payment_deposit_amount( $totals ) > 0
				? self::format_money( -self::get_partial_payment_deposit_amount( $totals ), $order, true )
				: '',
			'depositPaymentDate'    => DateTimeFormatter::format_date_string( PartialPayments::get_deposit_paid_date( $order ) ),
			'finalPaymentAmount'    => ! empty( $totals['partial_payment_is_final'] ) && $totals['partial_payment_current_paid'] > 0
				? self::format_money( -$totals['partial_payment_current_paid'], $order, true )
				: '',
			'finalPaymentDate'      => DateTimeFormatter::format_date_string( PartialPayments::get_balance_paid_date( $order ) ),
			'balanceDueAmount'      => self::format_money( $totals['partial_payment_remaining'], $order, true ),
			'refunded'              => self::format_money( $totals['refunded'], $order, true ),
			'status'                => $status,
			'total'                 => $is_credit_note ? ( $credit_note_preview ? $credit_note_preview['total'] : 0.0 ) : $totals['total'],
			'totalWeight'           => $total_weight,
			'formattedTotal'        => $is_credit_note ? ( $credit_note_preview ? $credit_note_preview['formatted_total'] : self::format_money( 0.0, $order, true ) ) : $formatted_total,
			'customerNote'          => $customer_note,
			'currency'              => $currency,
			'label'                 => $label,
			'fees'                  => $is_credit_note ? array() : array_map(
				static function ( $fee ) use ( $order ) {
					return array(
						'label'  => (string) ( $fee['label'] ?? '' ),
						'amount' => self::format_money( (float) ( $fee['amount'] ?? 0 ), $order, true ),
					);
				},
				$totals['fees']
			),
			// Pre-built case-classified label/value rows (Net credit, Tax
			// credit, Order adjustment, TOTAL CREDIT, etc.) from
			// CreditNoteCaseBuilder — bypasses the generic subtotal/discount/
			// tax/shipping totals shape for credit notes, same as the PDF path.
			'totalsRows'            => $is_credit_note ? ( $credit_note_preview ? $credit_note_preview['totals_rows'] : array() ) : null,
			'creditNoteCase'        => $is_credit_note ? ( $credit_note_preview ? $credit_note_preview['case'] : null ) : null,
			'creditNoteReason'      => $is_credit_note ? ( $credit_note_preview ? $credit_note_preview['reason'] : null ) : null,
			// 'paid'                   => self::format_money( $totals['paid'], $order, true ),
			// 'refunded'               => self::format_money( $totals['refunded'], $order, true ),
			// 'status'                 => $status,
			// 'total'                  => $totals['total'],
			// 'totalWeight'            => $total_weight,
			// 'formattedTotal'         => $formatted_total,
			// 'customerNote'           => $customer_note,
			// 'currency'               => $currency,
			// 'label'                  => $label,
		);
	}

	/**
	 * Build credit-note preview overrides (items/totals) aggregated across
	 * all of the order's refunds, using the same case-classified logic as
	 * the PDF. Returns null when the order has no refund to preview (falls
	 * back to the generic order-shaped preview upstream).
	 *
	 * @param WC_Order $order Parent order.
	 * @return array{items: array, total: float, formatted_total: string, totals_rows: array, case: string, reason: string}|null
	 */
	private static function get_credit_note_preview_overrides( WC_Order $order ) {
		$case_data = CreditNoteCaseBuilder::build_for_order( $order );

		if ( ! $case_data ) {
			return null;
		}

		$total = 0.0;
		foreach ( $order->get_refunds() as $refund ) {
			$total += abs( (float) $refund->get_amount() );
		}

		return array(
			'items'           => array_map(
				static function ( $item ) {
					// CreditNoteCaseBuilder rows can carry a null name/sku
					// (e.g. the unallocated "Order adjustment" row has no
					// real product to name) — show '—' in the JS preview,
					// matching how PHP already renders null qty/amount/tax
					// as '—' in to_template_item().
					return array(
						'name'          => null !== $item['name'] && '' !== $item['name'] ? $item['name'] : '—',
						'variant'       => $item['variation'],
						'sku'           => null !== $item['sku'] && '' !== $item['sku'] ? $item['sku'] : '—',
						'imageUrl'      => $item['image_url'],
						'amount'        => $item['amount'],
						'discount'      => $item['discount_percent'],
						'afterDiscount' => $item['after_discount'],
						'depositAmount' => $item['deposit_amount'],
						'qty'           => $item['qty_display'],
						'taxRate'       => $item['tax_percent'],
						'taxAmount'     => $item['tax_amount'],
						'total'         => $item['total'],
						'weight'        => $item['weight'],
						'dimensions'    => $item['dimensions'],
					);
				},
				$case_data['items']
			),
			'total'           => $total,
			'formatted_total' => self::format_money( $total, $order, true ),
			// CreditNoteCaseBuilder::build_totals_rows() formats 'value' as
			// HTML (wc_price()) for the PDF templates, which echo it
			// unescaped. The JS builder renders totals as a plain React
			// child (no dangerouslySetInnerHTML), so raw markup would leak
			// onto the page as literal text — strip tags for this consumer.
			'totals_rows'     => array_map(
				static function ( $row ) {
					$row['value'] = html_entity_decode( wp_strip_all_tags( (string) ( $row['value'] ?? '' ) ), ENT_QUOTES, get_bloginfo( 'charset' ) );
					return $row;
				},
				$case_data['totals']
			),
			'case'            => $case_data['case'],
			'reason'          => $case_data['reason'],
		);
	}

	/**
	 * Read the configured VAT id for preview data.
	 *
	 * @param WC_Order $order Order instance.
	 * @param string   $doc_type Document type.
	 * @return string|null Null when no VAT source setting exists.
	 */
	private static function get_preview_vat_id( WC_Order $order, $doc_type ) {
		$doc_type     = sanitize_key( (string) $doc_type );
		$doc_settings = DB::get_instance()->get_data( $doc_type );

		if ( ! is_array( $doc_settings ) ) {
			$doc_settings = array();
		}

		$invoice_settings = 'inv' === $doc_type ? $doc_settings : DB::get_instance()->get_data( 'inv' );

		if ( is_array( $invoice_settings ) ) {
			$doc_settings = wp_parse_args( $doc_settings, $invoice_settings );
		}

		$vat_source = isset( $doc_settings['vatSource'] ) ? sanitize_key( (string) $doc_settings['vatSource'] ) : '';

		if ( '' === $vat_source ) {
			return null;
		}

		$vat_source_key = isset( $doc_settings['vatSourceKey'] ) ? trim( wp_strip_all_tags( (string) $doc_settings['vatSourceKey'] ) ) : '';

		return Vat::get_vat_id( $order, $vat_source, $vat_source_key );
	}

	/**
	 * Build preview line items for builder consumers.
	 *
	 * @param WC_Order $order Order instance.
	 * @return array
	 */
	public static function get_preview_items( WC_Order $order ) {
		$items         = method_exists( $order, 'get_items' ) ? $order->get_items( 'line_item' ) : array();
		$preview_items = array();

		foreach ( $items as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			// Free items (e.g. Buy X Get Y gifts) are reported separately via get_free_line_items().
			if ( (float) $item->get_subtotal() <= 0 && (float) $item->get_total() <= 0 ) {
				continue;
			}

			$item_data       = self::get_line_item_data( $item, $order );
			$preview_items[] = array(
				'name'          => $item_data['name'],
				'variant'       => $item_data['variation'],
				'sku'           => $item_data['sku'],
				'imageUrl'      => $item_data['image_url'],
				'amount'        => $item_data['amount'],
				'discount'      => $item_data['discount_percent'],
				'afterDiscount' => $item_data['after_discount'],
				'depositAmount' => $item_data['deposit_amount'],
				'qty'           => $item_data['qty_display'],
				'taxRate'       => $item_data['tax_percent'],
				'taxAmount'     => $item_data['tax_amount'],
				'total'         => $item_data['total'],
				'weight'        => $item_data['weight'],
				'dimensions'    => $item_data['dimensions'],
			);
		}

		return $preview_items;
	}

	/**
	 * Build preview free line items (zero price items) for builder consumers.
	 *
	 * @param WC_Order $order Order instance.
	 * @return array
	 */
	public static function get_free_line_items( WC_Order $order ) {
		$items      = method_exists( $order, 'get_items' ) ? $order->get_items( 'line_item' ) : array();
		$free_items = array();

		foreach ( $items as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$line_total    = (float) $item->get_total();
			$line_subtotal = (float) $item->get_subtotal();

			// Consider item as free if both subtotal and total are 0.
			if ( $line_subtotal > 0 || $line_total > 0 ) {
				continue;
			}

			$item_data    = self::get_line_item_data( $item, $order );
			$free_items[] = array(
				'name'          => $item_data['name'],
				'variant'       => $item_data['variation'],
				'sku'           => $item_data['sku'],
				'imageUrl'      => $item_data['image_url'],
				'amount'        => $item_data['amount'],
				'discount'      => $item_data['discount_percent'],
				'afterDiscount' => $item_data['after_discount'],
				'depositAmount' => $item_data['deposit_amount'],
				'qty'           => $item_data['qty_display'],
				'taxRate'       => $item_data['tax_percent'],
				'taxAmount'     => $item_data['tax_amount'],
				'total'         => $item_data['total'],
				'weight'        => $item_data['weight'],
				'dimensions'    => $item_data['dimensions'],
			);
		}

		return $free_items;
	}

	/**
	 * Determine whether a currency should use the fallback symbol font.
	 *
	 * @param string $currency Currency code.
	 * @return bool
	 */
	private static function currency_requires_symbol_font( $currency ) {
		$currencies = array(
			'BDT',
			'BTC',
			'CRC',
			'GEL',
			'ILS',
			'KPW',
			'KRW',
			'LAK',
			'MNT',
			'MUR',
			'MVR',
			'NPR',
			'PKR',
			'PYG',
			'RUB',
			'SCR',
			'THB',
			'TRY',
			'VND',
		);

		return in_array( strtoupper( (string) $currency ), $currencies, true );
	}
}
