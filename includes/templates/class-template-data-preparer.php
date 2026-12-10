<?php // phpcs:ignore

namespace WINV\Includes\Templates;

use WC_Order;
use WC_Order_Item_Product;
use WC_Order_Refund;
use WINV\Includes\DB;
use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\OrderMeta;
use WINV\Includes\Utils\DateTimeFormatter;
use WINV\Includes\Utils\Flags;
use WINV\Includes\Utils\OrderHelper;
use WINV\Includes\Utils\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Prepare common template data outside of template markup classes.
 */
class TemplateDataPreparer {

	/**
	 * Build prepared data for templates.
	 *
	 * @param array                    $data Template settings.
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @return array
	 */
	public static function prepare( array $data, $order ) {
		$type = isset( $data['type'] ) ? sanitize_key( (string) $data['type'] ) : '';

		if ( ! DocumentService::is_valid_document_type( $type ) ) {
			return array();
		}

		$prepared = \WINV\Includes\Integrations\WowSubscription\Integration::prepare_document(
			$order,
			$type,
			$data,
			static function () use ( $data, $order, $type ) {
				return static::prepare_document_data( $data, $order, $type );
			}
		);

		/**
		 * Filter the complete display data after calculations and row filters.
		 *
		 * Templates remain responsible for context-appropriate escaping.
		 * Changing display values does not recalculate the order or XML.
		 *
		 * @param array                    $prepared Complete prepared template data.
		 * @param WC_Order|WC_Order_Refund $order    Original input, including refund objects.
		 * @param array                    $data     Original template settings.
		 * @param string                   $type     Normalized document type.
		 */
		$filtered = apply_filters( 'winv_prepared_document_data', $prepared, $order, $data, $type );
		if ( ! is_array( $filtered ) ) {
			error_log( 'WowInvoice: winv_prepared_document_data must return an array.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug-only.
			return $prepared;
		}

		return $filtered;
	}

	/**
	 * Prepare document template data shared by built-in templates.
	 *
	 * @param array                    $data Template settings.
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param string                   $type Document type.
	 * @return array
	 */
	protected static function prepare_document_data( array $data, $order, $type ) {
		$identity        = OrderHelper::get_identity_data( $order, $type );
		$db              = DB::get_instance();
		$settings        = $db->get_settings();
		$store           = static::store_profile( $db->get_store_data(), $data );
		$labels          = static::build_invoice_labels( $data );
		$product_sorting = OrderMeta::normalize_product_sorting( $data['productSorting'] ?? '' );
		$totals_data     = OrderHelper::get_totals_data( $order );

		$brand_color = sanitize_hex_color( $data['brandColor'] ?? '' );
		$brand_color = $brand_color ? $brand_color : '#202020';

		$layout          = strtolower( (string) ( $data['layout'] ?? 'a4' ) );
		$allowed_layouts = array( 'a4', 'a5', 'letter' );
		if ( ! in_array( $layout, $allowed_layouts, true ) ) {
			$layout = 'a4';
		}

		$order_id       = $identity['order_id'];
		$order_number   = $identity['order_number'];
		$order_date     = $identity['order_date'];
		$total_items    = method_exists( $order, 'get_item_count' ) ? (int) $order->get_item_count() : 0;
		$invoice_date   = $identity['invoice_date'];
		$invoice_number = $identity['invoice_number'];
		$doc_id         = $identity['id'];
		$payment_method = method_exists( $order, 'get_payment_method_title' ) ? (string) $order->get_payment_method_title() : '';
		$customer_note  = method_exists( $order, 'get_customer_note' ) ? (string) $order->get_customer_note() : '';

		$flags = static::build_flags( $data, $settings );

		$store_name  = trim( (string) static::get_store_value( $store, $data, 'storeName' ) );
		$store_email = trim( (string) static::get_store_value( $store, $data, 'storeEmail' ) );

		if ( '' === $store_name && function_exists( 'get_bloginfo' ) ) {
			$store_name = (string) get_bloginfo( 'name' );
		}

		$items = static::build_items( $order, $flags, $product_sorting, false );

		return array(
			'header_text'     => $data['headerText'] ?? '',
			'font_size_mul'   => (float) ( $data['fontSize'] ?? 1 ),
			'brand_color'     => $brand_color,
			'is_rtl'          => ! empty( $settings['isRTL'] ),
			'layout'          => $layout,
			'logo_size'       => max( 1, (int) ( $data['logoSize'] ?? 80 ) ),
			'logo_url'        => static::get_store_value( $store, $data, 'storeLogo' ),
			'customer_note'   => $customer_note,
			'flags'           => $flags,
			'invoice_date'    => $invoice_date,
			'invoice_number'  => $invoice_number,
			'labels'          => $labels,
			'meta_rows'       => static::build_meta_rows(
				$type,
				$order,
				$flags,
				$labels,
				array(
					'doc_id'         => $doc_id,
					'invoice_number' => $invoice_number,
					'order_number'   => $order_number,
					'invoice_date'   => $invoice_date,
					'order_date'     => $order_date,
					'total_items'    => $total_items,
					'payment_method' => $payment_method,
				)
			),
			'order_date'      => $order_date,
			'order_id'        => $order_id,
			'order_number'    => $order_number,
			'payment_method'  => $payment_method,
			'product_sorting' => $product_sorting,
			'product_columns' => static::build_product_columns( $type, $flags, $labels, $items ),
			'items'           => $items,
			'freeLineItems'   => static::build_free_line_items(
				$order,
				$flags,
				$product_sorting,
				false
			),
			'store_profile'   => static::build_store_profile(
				$store,
				$data,
				$store_name,
				$store_email
			),
			'address_columns' => static::build_address_columns(
				$order,
				$flags,
				$labels,
				array(
					'settings'      => $data,
					'document_type' => $type,
				)
			),
			'customer_info'   => static::build_customer_info_card(
				$order,
				$flags,
				$labels,
				array(
					'settings'      => $data,
					'document_type' => $type,
				)
			),
			'totals'          => static::build_totals( $order, $flags, $labels, $type, $totals_data ),
		);
	}

	/**
	 * Build normalized flag data without applying defaults.
	 *
	 * @param array $data Template settings.
	 * @param array $settings Global settings.
	 * @return array
	 */
	protected static function build_flags( array $data, array $settings ) {
		$flags = array();

		foreach ( $data as $key => $value ) {
			if ( 0 !== strpos( (string) $key, 'enable' ) ) {
				continue;
			}

			$flags[ $key ] = (bool) $value;
		}

		$flags['extendCurrencySymbolSupport'] = ! empty( $settings['extendCurrencySymbolSupport'] );

		// Deposit amount toggle is hidden in the sidebar; force it off regardless of stored data.
		$flags['enableDepositAmount'] = false;

		return $flags;
	}

	/**
	 * Build invoice labels from template settings.
	 *
	 * @param array $data Template settings.
	 * @return array
	 */
	protected static function build_invoice_labels( array $data ) {
		return array(
			'creditNoteNoLabel'        => static::get_label( $data, 'creditNoteNoLabel' ),
			'invoiceNumberLabel'       => static::get_label( $data, 'invoiceNumberLabel' ),
			'orderNumberLabel'         => static::get_label( $data, 'orderNumberLabel' ),
			'orderDateLabel'           => static::get_label( $data, 'orderDateLabel' ),
			'totalItemsLabel'          => static::get_label( $data, 'totalItemsLabel' ),
			'invoiceDateLabel'         => static::get_label( $data, 'invoiceDateLabel' ),
			'shippingAddressLabel'     => static::get_label( $data, 'shippingAddressLabel' ),
			'customerInfoLabel'        => static::get_label( $data, 'customerInfoLabel' ),
			'paymentMethodLabel'       => static::get_label( $data, 'paymentMethodLabel' ),
			'billingAddressLabel'      => static::get_label( $data, 'billingAddressLabel' ),
			'itemDescriptionLabel'     => static::get_label( $data, 'itemDescriptionLabel' ),
			'itemSkuLabel'             => static::get_label( $data, 'itemSkuLabel' ),
			'itemPriceLabel'           => static::get_label( $data, 'itemPriceLabel' ),
			'itemWeightLabel'          => static::get_label( $data, 'itemWeightLabel' ),
			'itemDimensionsLabel'      => static::get_label( $data, 'itemDimensionsLabel' ),
			'itemAmountLabel'          => static::get_label( $data, 'itemAmountLabel', __( 'Unit Price (excl. tax)', 'wow-pdf-invoices-packing-slips' ) ),
			'itemDiscountLabel'        => static::get_label( $data, 'itemDiscountLabel' ),
			'itemAfterDiscountLabel'   => static::get_label( $data, 'itemAfterDiscountLabel' ),
			'itemDepositAmountLabel'   => static::get_label( $data, 'itemDepositAmountLabel', __( 'Deposit Amount', 'wow-pdf-invoices-packing-slips' ) ),
			'itemQuantityLabel'        => static::get_label( $data, 'itemQuantityLabel' ),
			'itemTotalExcludeTaxLabel' => static::get_label( $data, 'itemTotalExcludeTaxLabel', __( 'Total (excl. tax)', 'wow-pdf-invoices-packing-slips' ) ),
			'itemTaxLabel'             => static::get_label( $data, 'itemTaxLabel' ),
			'itemTaxAmountLabel'       => static::get_label( $data, 'itemTaxAmountLabel', __( 'Tax Amount', 'wow-pdf-invoices-packing-slips' ) ),
			'itemTotalLabel'           => static::get_label( $data, 'itemTotalLabel' ),
			'subtotalLabel'            => static::get_label( $data, 'subtotalLabel' ),
			'discountLabel'            => static::get_label( $data, 'discountLabel' ),
			'taxVatLabel'              => static::get_label( $data, 'taxVatLabel' ),
			'shippingLabel'            => static::get_label( $data, 'shippingLabel' ),
			'orderPaidByCustomerLabel' => static::get_label( $data, 'orderPaidByCustomerLabel' ),
			'refundLabel'              => static::get_label( $data, 'refundLabel' ),
			'depositPaymentLabel'      => static::get_label( $data, 'depositPaymentLabel', __( 'Deposit Payment', 'wow-pdf-invoices-packing-slips' ) ),
			'finalPaymentLabel'        => static::get_label( $data, 'finalPaymentLabel', __( 'Final Payment', 'wow-pdf-invoices-packing-slips' ) ),
			'balanceDueLabel'          => static::get_label( $data, 'balanceDueLabel', __( 'Balance Due', 'wow-pdf-invoices-packing-slips' ) ),
			'totalLabel'               => static::get_label( $data, 'totalLabel' ),
			'orderNoteLabel'           => static::get_label( $data, 'orderNoteLabel' ),
			'termsConditionsLabel'     => static::get_label( $data, 'termsConditionsLabel' ),
			'addressLabel'             => static::get_label( $data, 'addressLabel' ),
			'emailLabel'               => static::get_label( $data, 'emailLabel' ),
			'phoneLabel'               => static::get_label( $data, 'phoneLabel' ),
			'signatureLabel'           => static::get_label( $data, 'signatureLabel' ),
			'fromLabel'                => static::get_label( $data, 'fromLabel' ),
		);
	}

	/**
	 * Read a single label setting with fallback.
	 *
	 * @param array  $data Template settings.
	 * @param string $key Setting key.
	 * @param string $fallback Default label.
	 * @return string
	 */
	protected static function get_label( array $data, $key, $fallback = '' ) {
		if ( ! array_key_exists( $key, $data ) ) {
			return $fallback;
		}

		$label = trim( wp_strip_all_tags( (string) $data[ $key ] ) );

		return '' !== $label ? $label : $fallback;
	}

	/**
	 * Render safe rich text.
	 *
	 * @param string $content Raw content.
	 * @return string
	 */
	protected static function render_rich_text( $content ) {
		$content = trim( (string) $content );

		if ( '' === $content ) {
			return '';
		}

		if ( wp_strip_all_tags( $content ) !== $content ) {
			return wp_kses_post( $content );
		}

		return nl2br( esc_html( $content ) );
	}

	/** Apply WooCommerce defaults after saved store fields and legacy document overrides. */
	protected static function store_profile( array $saved, array $data ): array {
		$defaults = Utils::get_localized_store_defaults();
		$legacy = array_filter( array_intersect_key( $data, $defaults ), static function ( $value ) {
			return '' !== $value && null !== $value;
		} );
		return $saved + $legacy + $defaults;
	}

	/**
	 * Read a store field from shared store data with legacy document fallback.
	 *
	 * @param array  $store_data Shared store data.
	 * @param array  $data Template settings.
	 * @param string $key Field key.
	 * @return mixed
	 */
	protected static function get_store_value( array $store_data, array $data, $key ) {
		if ( array_key_exists( $key, $store_data ) ) {
			return $store_data[ $key ];
		}

		return $data[ $key ] ?? '';
	}

	/**
	 * Build the store profile rows.
	 *
	 * @param array  $store_data Shared store data.
	 * @param array  $data Template settings.
	 * @param string $store_name Store name.
	 * @param string $store_email Store email.
	 * @return array
	 */
	protected static function build_store_profile( array $store_data, array $data, $store_name, $store_email ) {
		$store_tax_id    = trim( (string) static::get_store_value( $store_data, $data, 'storeTaxId' ) );
		$store_tax_label = trim( (string) static::get_store_value( $store_data, $data, 'storeTaxLabel' ) );

		if ( '' === $store_tax_label ) {
			$store_tax_label = __( 'Tax', 'wow-pdf-invoices-packing-slips' );
		}

		if ( false !== strpos( $store_email, '@' ) ) {
			$email_parts = explode( '@', $store_email );
		}

		return array_values(
			array_filter(
				array(
					array(
						'key'   => 'name',
						'type'  => 'name',
						'value' => $store_name,
					),
					array(
						'key'       => 'tax',
						'type'      => 'text',
						'label'     => $store_tax_label,
						'raw_value' => $store_tax_id,
						'value'     => '' !== $store_tax_id ? sprintf( '%s: %s', $store_tax_label, $store_tax_id ) : '',
					),
					array(
						'key'   => 'address',
						'type'  => 'text',
						'label' => (string) ( $data['addressLabel'] ?? esc_html__( 'Address', 'wow-pdf-invoices-packing-slips' ) ),
						'value' => OrderHelper::build_address_line(
							array(
								static::get_store_value( $store_data, $data, 'storeAddress1' ),
								static::get_store_value( $store_data, $data, 'storeAddress2' ),
							)
						),
					),
					array(
						'key'   => 'location',
						'type'  => 'text',
						'label' => '',
						'value' => OrderHelper::build_address_line(
							array(
								static::get_store_value( $store_data, $data, 'storeCity' ),
								static::get_store_value( $store_data, $data, 'storeState' ),
								static::get_store_value( $store_data, $data, 'storeZip' ),
								static::get_store_value( $store_data, $data, 'storeCountry' ),
							)
						),
					),
					array(
						'key'   => 'phone',
						'type'  => 'text',
						'label' => (string) ( $data['phoneLabel'] ?? esc_html__( 'Phone', 'wow-pdf-invoices-packing-slips' ) ),
						'value' => trim( (string) static::get_store_value( $store_data, $data, 'storePhoneNumber' ) ),
					),
					array(
						'key'   => 'email',
						'type'  => 'text',
						'label' => (string) ( $data['emailLabel'] ?? esc_html__( 'Email', 'wow-pdf-invoices-packing-slips' ) ),
						'value' => $store_email,
					),
					array(
						'key'   => 'additional_info',
						'type'  => 'html',
						'value' => static::render_rich_text( static::get_store_value( $store_data, $data, 'additionalInfo' ) ),
					),
				),
				static function ( $row ) {
					return '' !== trim( wp_strip_all_tags( (string) $row['value'] ) );
				}
			)
		);
	}

	/**
	 * Build billing and shipping address columns.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param array                    $flags Prepared flags.
	 * @param array                    $labels Configured labels.
	 * @param array                    $context Document settings and type for extensions.
	 * @return array
	 */
	protected static function build_address_columns( $order, array $flags, array $labels, array $context ) {
		$billing_name  = OrderHelper::get_person_name( $order, 'billing' );
		$shipping_name = OrderHelper::get_person_name( $order, 'shipping' );

		$billing_card = array(
			'title' => $labels['billingAddressLabel'],
			'name'  => $billing_name,
			'rows'  => array(),
		);

		if ( ! empty( $flags['enableBillingAddress'] ) ) {
			$billing_address = OrderHelper::build_order_address_line( $order, 'billing' );

			if ( '' !== $billing_address ) {
				$billing_card['rows'][] = array(
					'label' => $labels['addressLabel'],
					'value' => $billing_address,
				);
			}

			if ( ! empty( $flags['enableBillingEmail'] ) ) {
				$billing_email = method_exists( $order, 'get_billing_email' ) ? trim( (string) $order->get_billing_email() ) : '';
				if ( '' !== $billing_email ) {
					$billing_card['rows'][] = array(
						'label' => $labels['emailLabel'],
						'value' => $billing_email,
					);
				}
			}

			if ( ! empty( $flags['enableBillingPhone'] ) ) {
				$billing_phone = method_exists( $order, 'get_billing_phone' ) ? trim( (string) $order->get_billing_phone() ) : '';
				if ( '' !== $billing_phone ) {
					$billing_card['rows'][] = array(
						'label' => $labels['phoneLabel'],
						'value' => $billing_phone,
					);
				}
			}
		}

		$shipping_card = array(
			'title' => $labels['shippingAddressLabel'],
			'name'  => $shipping_name,
			'rows'  => array(),
		);

		if ( ! empty( $flags['enableShippingAddress'] ) ) {
			$shipping_address = OrderHelper::build_order_address_line( $order, 'shipping' );

			if ( '' !== $shipping_address ) {
				$shipping_card['rows'][] = array(
					'label' => $labels['addressLabel'],
					'value' => $shipping_address,
				);
			}

			if ( ! empty( $flags['enableShippingEmail'] ) ) {
				$shipping_email = trim( wp_strip_all_tags( (string) OrderHelper::get_meta_any( $order, array( '_shipping_email', 'shipping_email' ) ) ) );
				if ( '' !== $shipping_email ) {
					$shipping_card['rows'][] = array(
						'label' => $labels['emailLabel'],
						'value' => $shipping_email,
					);
				}
			}

			if ( ! empty( $flags['enableShippingPhone'] ) ) {
				$shipping_phone = method_exists( $order, 'get_shipping_phone' ) ? trim( (string) $order->get_shipping_phone() ) : '';
				if ( '' !== $shipping_phone ) {
					$shipping_card['rows'][] = array(
						'label' => $labels['phoneLabel'],
						'value' => $shipping_phone,
					);
				}
			}
		}

		$address_columns = array();
		if ( ! empty( $billing_card['rows'] ) ) {
			$address_columns[] = $billing_card;
		}
		if ( ! empty( $shipping_card['rows'] ) ) {
			$address_columns[] = $shipping_card;
		}

		return apply_filters( 'winv_template_address_columns', $address_columns, $order, $context );
	}

	/**
	 * Build the meta rows shown in the invoice identity block.
	 *
	 * @param string                   $doc_type Document type.
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param array                    $flags Enabled flags.
	 * @param array                    $labels Configured labels.
	 * @param array                    $values Source values.
	 * @return array
	 */
	protected static function build_meta_rows( $doc_type, $order, array $flags, array $labels, array $values ) {
		$meta_rows = array();

		if ( 'cn' === $doc_type ) {
			$meta_rows[] = array(
				'label' => $labels['creditNoteNoLabel'],
				'value' => $values['doc_id'],
			);
		}

		if ( ! empty( $flags['enableInvoiceNumber'] ) ) {
			$meta_rows[] = array(
				'label' => $labels['invoiceNumberLabel'],
				'value' => $values['invoice_number'],
			);
		}

		if ( ! empty( $flags['enableOrderNumber'] ) ) {
			$meta_rows[] = array(
				'label' => $labels['orderNumberLabel'],
				'value' => $values['order_number'],
			);
		}

		if ( ! empty( $flags['enableInvoiceDate'] ) && '' !== $values['invoice_date'] ) {
			$meta_rows[] = array(
				'label' => $labels['invoiceDateLabel'],
				'value' => $values['invoice_date'],
			);
		}

		if ( ! empty( $flags['enableOrderDate'] ) && '' !== $values['order_date'] ) {
			$meta_rows[] = array(
				'label' => $labels['orderDateLabel'],
				'value' => $values['order_date'],
			);
		}

		if ( 'pl' === $doc_type && ! empty( $flags['enableTotalItems'] ) && ! empty( $values['total_items'] ) ) {
			$meta_rows[] = array(
				'label' => $labels['totalItemsLabel'],
				'value' => (string) (int) $values['total_items'],
			);
		}

		if ( ! empty( $flags['enableBillingPaymentMethod'] ) && '' !== $values['payment_method'] ) {
			$meta_rows[] = array(
				'key'   => 'payment_method',
				'label' => $labels['paymentMethodLabel'],
				'value' => $values['payment_method'],
			);
		}

		// Integrators add custom rows.
		$meta_rows = apply_filters( 'winv_order_meta_rows', $meta_rows, $order );

		return $meta_rows;
	}

	/**
	 * Build invoice product columns.
	 *
	 * @param string $doc_type Document type.
	 * @param array  $flags Enabled flags.
	 * @param array  $labels Configured labels.
	 * @param array  $items Prepared line items.
	 * @return array
	 */
	protected static function build_product_columns( $doc_type, array $flags, array $labels, array $items = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Preserve the extension signature; Pro overrides inspect items for deposit columns.
		$column_weights = array(
			'image'           => 8,
			'description'     => 30,
			'sku'             => 14,
			'weight'          => 14,
			'dimensions'      => 18,
			'amount'          => 14,
			'discount'        => 10,
			'afterDiscount'   => 14,
			'depositAmount'   => 14,
			'qty'             => 8,
			'totalExcludeTax' => 14,
			'tax'             => 10,
			'taxAmount'       => 12,
			'total'           => 14,
		);

		// Pick lists hide line totals, and packing slips and delivery notes opt in.
		$show_product_total = 'pl' !== $doc_type;

		if ( in_array( $doc_type, array( 'ps', 'dn' ), true ) ) {
			$show_product_total = ! empty( $flags['enableProductTotal'] );
		} elseif ( in_array( $doc_type, array( 'inv', 'pi', 'cn' ), true ) ) {
			$show_product_total = $flags['enableProductTotal'] ?? true;
		}

		$product_columns = array();

		if ( ! empty( $flags['enableProductImage'] ) ) {
			$product_columns[] = array(
				'key'   => 'image',
				'label' => '',
			);
		}

		$product_columns[] = array(
			'key'   => 'description',
			'label' => $labels['itemDescriptionLabel'],
		);

		if ( ! empty( $flags['enableProductSKU'] ) ) {
			$product_columns[] = array(
				'key'   => 'sku',
				'label' => $labels['itemSkuLabel'],
			);
		}

		if ( ! empty( $flags['enableProductPrice'] ) ) {
			$product_columns[] = array(
				'key'   => 'amount',
				'label' => $labels['itemPriceLabel'],
			);
		}

		if ( ! empty( $flags['enableProductWeight'] ) ) {
			$product_columns[] = array(
				'key'   => 'weight',
				'label' => $labels['itemWeightLabel'],
			);
		}

		if ( ! empty( $flags['enableProductDimensions'] ) ) {
			$product_columns[] = array(
				'key'   => 'dimensions',
				'label' => $labels['itemDimensionsLabel'],
			);
		}

		if ( ! empty( $flags['enableItemPriceExcludeTax'] ) ) {
			$product_columns[] = array(
				'key'   => 'amount',
				'label' => $labels['itemAmountLabel'],
			);
		}

		if ( ! empty( $flags['enableDiscount'] ) ) {
			$product_columns[] = array(
				'key'   => 'discount',
				'label' => $labels['itemDiscountLabel'],
			);
		}

		if ( ! empty( $flags['enableItemPriceAfterDiscount'] ) ) {
			$product_columns[] = array(
				'key'   => 'afterDiscount',
				'label' => $labels['itemAfterDiscountLabel'],
			);
		}

		$product_columns[] = array(
			'key'   => 'qty',
			'label' => $labels['itemQuantityLabel'],
		);

		if ( ! empty( $flags['enableItemTotalExcludeTax'] ) && in_array( $doc_type, array( 'inv', 'pi', 'cn' ), true ) ) {
			$product_columns[] = array(
				'key'   => 'totalExcludeTax',
				'label' => $labels['itemTotalExcludeTaxLabel'],
			);
		}

		if ( $show_product_total ) {
			$product_columns[] = array(
				'key'   => 'total',
				'label' => $labels['itemTotalLabel'],
			);
		}

		$total_weight = array_sum(
			array_map(
				static function ( $column ) use ( $column_weights ) {
					return $column_weights[ $column['key'] ] ?? 10;
				},
				$product_columns
			)
		);

		foreach ( $product_columns as &$product_column ) {
			$weight                  = $column_weights[ $product_column['key'] ] ?? 10;
			$product_column['width'] = $total_weight > 0 ? number_format( ( $weight / $total_weight ) * 100, 2, '.', '' ) . '%' : '';
		}
		unset( $product_column );

		return $product_columns;
	}

	/**
	 * Check whether any prepared item has a deposit amount.
	 *
	 * @param array $items Prepared line items.
	 * @return bool
	 */
	protected static function items_have_deposit_amount( array $items ) {
		foreach ( $items as $item ) {
			if ( '' !== trim( (string) ( $item['deposit_amount'] ?? '' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build customer card used by picklist.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param array                    $flags Enabled flags.
	 * @param array                    $labels Configured labels.
	 * @param array                    $context Document settings and type for extensions.
	 * @return array
	 */
	protected static function build_customer_info_card( $order, array $flags, array $labels, array $context ) {
		$card = array(
			'title' => $labels['customerInfoLabel'],
			'name'  => OrderHelper::get_person_name( $order, 'shipping' ),
			'rows'  => array(),
		);

		if ( ! empty( $flags['enableCustomerAddress'] ) ) {
			$address = OrderHelper::build_order_address_line( $order, 'shipping' );

			if ( '' !== $address ) {
				$card['rows'][] = array(
					'label' => $labels['addressLabel'],
					'value' => $address,
				);
			}
		}

		if ( ! empty( $flags['enableCustomerEmail'] ) ) {
			$customer_email = method_exists( $order, 'get_billing_email' ) ? trim( (string) $order->get_billing_email() ) : '';

			if ( '' !== $customer_email ) {
				$card['rows'][] = array(
					'label' => $labels['emailLabel'],
					'value' => $customer_email,
				);
			}
		}

		if ( ! empty( $flags['enableCustomerPhone'] ) ) {
			$customer_phone = method_exists( $order, 'get_billing_phone' ) ? trim( (string) $order->get_billing_phone() ) : '';

			if ( '' !== $customer_phone ) {
				$card['rows'][] = array(
					'label' => $labels['phoneLabel'],
					'value' => $customer_phone,
				);
			}
		}

		if ( '' === trim( (string) $card['name'] ) ) {
			$card['name'] = OrderHelper::get_person_name( $order, 'billing' );
		}

		return apply_filters( 'winv_template_customer_info', $card, $order, $context );
	}

	/**
	 * Build line items for invoice templates.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param array                    $flags Enabled flags.
	 * @param string                   $product_sorting Product sorting mode.
	 * @param bool                     $is_credit_note Whether items are being built for a credit note.
	 * @return array
	 */
	protected static function build_items( $order, array $flags, $product_sorting = '', $is_credit_note = false ) {
		$items          = method_exists( $order, 'get_items' ) ? $order->get_items( 'line_item' ) : array();
		$prepared_items = array();

		foreach ( $items as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			// Free items (e.g. Buy X Get Y gifts) are reported separately via freeLineItems.
			if ( (float) $item->get_subtotal() <= 0 && (float) $item->get_total() <= 0 ) {
				continue;
			}

			$item_data         = OrderHelper::get_document_line_item_data( $item, $order, $flags['document_type'] ?? '' );
			$product           = $item_data['product'];
			$product_image_url = $item_data['image_url'];

			$prepared_items[] = array(
				'order_item_id'     => (int) $item->get_id(),
				'after_discount'    => $item_data['after_discount'],
				'amount'            => $item_data['amount'],
				'discount_percent'  => $item_data['discount_percent'],
				'dimensions'        => static::get_product_dimensions_display( $product ),
				'image_url'         => $product_image_url,
				'name'              => $item_data['name'],
				'qty_display'       => $item_data['qty_display'],
				'sku'               => $item_data['sku'],
				'tax_percent'       => $is_credit_note ? '' : $item_data['tax_percent'],
				'tax_amount'        => $item_data['tax_amount'],
				'total_exclude_tax' => $item_data['total_exclude_tax'] ?? '',
				'total'             => $item_data['total'],
				'deposit_amount'    => $item_data['deposit_amount'],
				'variation'         => $item_data['variation'],
				'weight'            => static::get_product_weight_display( $product ),
				'show_image_badge'  => empty( $product_image_url ) && ! empty( $flags['enableProductImage'] ),
			);
		}

		return OrderMeta::sort_prepared_product_rows( $prepared_items, $product_sorting );
	}

	/**
	 * Build free line items (zero price items) for templates.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param array                    $flags Enabled flags.
	 * @param string                   $product_sorting Product sorting.
	 * @param bool                     $is_credit_note Whether items are being built for a credit note.
	 * @return array
	 */
	protected static function build_free_line_items( $order, array $flags, $product_sorting = '', $is_credit_note = false ) {
		$items          = method_exists( $order, 'get_items' ) ? $order->get_items( 'line_item' ) : array();
		$prepared_items = array();

		foreach ( $items as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$line_total    = (float) $item->get_total();
			$line_subtotal = (float) $item->get_subtotal();

			// Skip items that are not free (either subtotal or total > 0).
			if ( $line_subtotal > 0 || $line_total > 0 ) {
				continue;
			}

			$item_data         = OrderHelper::get_document_line_item_data( $item, $order, $flags['document_type'] ?? '' );
			$product           = $item_data['product'];
			$product_image_url = $item_data['image_url'];

			$prepared_items[] = array(
				'order_item_id'     => (int) $item->get_id(),
				'after_discount'    => $item_data['after_discount'],
				'amount'            => $item_data['amount'],
				'discount_percent'  => $item_data['discount_percent'],
				'dimensions'        => static::get_product_dimensions_display( $product ),
				'image_url'         => $product_image_url,
				'name'              => $item_data['name'],
				'qty_display'       => $item_data['qty_display'],
				'sku'               => $item_data['sku'],
				'tax_percent'       => $is_credit_note ? '' : $item_data['tax_percent'],
				'tax_amount'        => $item_data['tax_amount'],
				'total_exclude_tax' => $item_data['total_exclude_tax'] ?? '',
				'total'             => $item_data['total'],
				'variation'         => $item_data['variation'],
				'weight'            => static::get_product_weight_display( $product ),
				'show_image_badge'  => empty( $product_image_url ) && ! empty( $flags['enableProductImage'] ),
			);
		}

		return OrderMeta::sort_prepared_product_rows( $prepared_items, $product_sorting );
	}

	/**
	 * Get formatted product weight for table output.
	 *
	 * @param object|null $product Product object.
	 * @return string
	 */
	protected static function get_product_weight_display( $product ) {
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
	 * Get formatted product dimensions for table output.
	 *
	 * @param object|null $product Product object.
	 * @return string
	 */
	protected static function get_product_dimensions_display( $product ) {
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
			return trim( wp_strip_all_tags( (string) wc_format_dimensions( $dimensions ) ) );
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
	 * Build the tax rows of the totals block: one row per tax rate, labelled
	 * with the rate name stored on the order (e.g. "VAT 20%"), so orders
	 * with several rates never blend them under one generic label.
	 *
	 * Falls back to a single row with the configured label when the order
	 * has no tax lines, or when the tax lines don't add up to the order's
	 * tax total (so the figure shown always matches the order).
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param string                   $default_label Configured tax label.
	 * @param float                    $tax Order tax total.
	 * @return array<int, array{label: string, value: string}>
	 */
	protected static function build_tax_rows( $order, $default_label, $tax ) {
		$fallback = array(
			array(
				'label' => $default_label,
				'value' => OrderHelper::format_money( $tax, $order ),
			),
		);

		if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
			return $fallback;
		}

		$by_rate = array();

		foreach ( (array) $order->get_items( 'tax' ) as $tax_item ) {
			if ( ! $tax_item instanceof \WC_Order_Item_Tax ) {
				continue;
			}

			$amount = (float) $tax_item->get_tax_total() + (float) $tax_item->get_shipping_tax_total();

			if ( abs( $amount ) < 0.005 ) {
				continue;
			}

			$rate_id = (int) $tax_item->get_rate_id();
			$label   = trim( wp_strip_all_tags( (string) $tax_item->get_label() ) );

			if ( ! isset( $by_rate[ $rate_id ] ) ) {
				$by_rate[ $rate_id ] = array(
					'label'  => '' !== $label ? $label : $default_label,
					'amount' => 0.0,
				);
			}

			$by_rate[ $rate_id ]['amount'] += $amount;
		}

		if ( empty( $by_rate ) || abs( array_sum( array_column( $by_rate, 'amount' ) ) - (float) $tax ) > 0.01 ) {
			return $fallback;
		}

		$rows = array();

		foreach ( $by_rate as $rate ) {
			$rows[] = array(
				'label' => $rate['label'],
				'value' => OrderHelper::format_money( $rate['amount'], $order ),
			);
		}

		return $rows;
	}

	/**
	 * Build totals block rows.
	 *
	 * @param WC_Order|WC_Order_Refund $order Order instance.
	 * @param array                    $flags Enabled flags.
	 * @param array                    $labels Configured labels.
	 * @param string                   $type Document type.
	 * @param array|null               $totals_data Precomputed totals data.
	 * @return array
	 */
	protected static function build_totals( $order, array $flags, array $labels, $type, ?array $totals_data = null ) {
		$totals_data = null === $totals_data ? OrderHelper::get_totals_data( $order ) : $totals_data;
		$subtotal    = $totals_data['subtotal'];
		$discount    = $totals_data['discount'];
		$shipping    = $totals_data['shipping'];
		$fees        = is_array( $totals_data['fees'] ?? null ) ? $totals_data['fees'] : array();
		$tax         = $totals_data['tax'];
		$total       = $totals_data['total'];
		$refunded    = $totals_data['refunded'];
		$paid        = $totals_data['paid'];
		$is_invoice  = 'inv' === $type;

		$totals = array();

		if ( ! empty( $flags['enableOrderSubtotal'] ) ) {
			$totals[] = array(
				'label' => $labels['subtotalLabel'],
				'value' => OrderHelper::format_money( $subtotal, $order ),
			);
		}

		if ( ! empty( $flags['enableOrderDiscount'] ) ) {
			$totals[] = array(
				'label' => $labels['discountLabel'],
				'value' => OrderHelper::format_money( $discount, $order ),
			);
		}

		if ( ! empty( $flags['enableShipping'] ) ) {
			$totals[] = array(
				'label' => $labels['shippingLabel'],
				'value' => OrderHelper::format_money( $shipping, $order ),
			);
		}

		foreach ( $fees as $fee ) {
			$fee_label  = isset( $fee['label'] ) ? (string) $fee['label'] : '';
			$fee_amount = isset( $fee['amount'] ) ? (float) $fee['amount'] : 0.0;

			$totals[] = array(
				'label' => $fee_label,
				'value' => OrderHelper::format_money( $fee_amount, $order ),
			);
		}

		if ( ! empty( $flags['enableOrderTaxVat'] ) ) {
			$totals = array_merge( $totals, static::build_tax_rows( $order, $labels['taxVatLabel'], $tax ) );
		}

		if ( ! empty( $flags['enableOrderPaidByCustomer'] ) ) {
			$totals[] = array(
				'label' => $labels['orderPaidByCustomerLabel'],
				'value' => OrderHelper::format_money( $paid, $order ),
			);
		}

		if ( ! empty( $flags['enableOrderRefundAmount'] ) && $refunded > 0 ) {
			$totals[] = array(
				'label' => $labels['refundLabel'],
				'value' => OrderHelper::format_money( $refunded, $order ),
			);
		}

		if ( ! empty( $flags['enableTotalAmount'] ) ) {
			$totals[] = array(
				'key'   => 'total',
				'label' => $labels['totalLabel'],
				'value' => OrderHelper::format_money( $total, $order ),
			);
		}

		// Line items always show the full (non-partial) price, so the
		// breakdown below Total is what carries the deposit/final/balance
		// story: how much of that full price has been paid, and what's left.

		return $totals;
	}
}
