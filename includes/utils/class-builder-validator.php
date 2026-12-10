<?php // phpcs:disable WordPress.Files.FileName.InvalidClassFileName -- Project autoloader uses hyphenated class filenames.
/**
 * Extensible structural validation for builder writes and previews.
 *
 * @package WINV\Includes\Utils
 */

namespace WINV\Includes\Utils;

use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Integrations\WowSubscription\Settings as WowSubscriptionSettings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/** Validate settings before sanitization can hide invalid types. */
final class BuilderValidator {

	/**
	 * Validate the {data: document settings, store: store settings} payload.
	 *
	 * @param mixed $value Unsanitized builder payload.
	 * @return true|WP_Error
	 */
	public static function validate( $value ) {
		if ( ! is_array( $value ) ) {
			return self::error( 'Builder data must be an object.' );
		}
		$value  = self::without_unknown_fields( $value );
		$result = rest_validate_value_from_schema( $value, self::get_schema(), 'builder' );
		if ( is_wp_error( $result ) ) {
			return self::error( $result->get_error_message() );
		}
		$document = $value['data'] ?? array();
		$store    = $value['store'] ?? array();
		foreach ( array( $document['storeLogo'] ?? '', $document['qrFixedUrl'] ?? '', $store['storeLogo'] ?? '' ) as $url ) {
			if ( ! self::valid_media_url( $url ) ) {
				return self::error( 'Image and QR URLs must be valid HTTP(S) URLs without credentials.' );
			}
		}
		foreach ( $document['emailAttachmentFiles'] ?? array() as $attachment ) {
			if ( 'attachment' !== get_post_type( $attachment['id'] ) || '' === $attachment['url'] || ! self::valid_media_url( $attachment['url'] ) ) {
				return self::error( 'Email attachments must reference existing media attachments with a valid HTTP(S) URL.' );
			}
		}
		return true;
	}

	/**
	 * Validate a flat unsaved preview, filling its document type from the route.
	 *
	 * @param mixed  $value Flat document settings.
	 * @param string $doc_type Registered route document type.
	 * @return true|WP_Error
	 */
	public static function validate_preview( $value, $doc_type ) {
		if ( ! is_array( $value ) || ( isset( $value['type'] ) && $value['type'] !== $doc_type ) ) {
			return self::error( 'Preview settings must match the requested document type.' );
		}
		$value['type'] = $doc_type;
		return self::validate( array( 'data' => $value ) );
	}

	/**
	 * Drop document/store fields the current schema does not register.
	 *
	 * Saved settings can hold fields from an extension that is now inactive
	 * (e.g. Pro-only toggles after Pro is deactivated). Their types cannot be
	 * checked, so they are removed instead of failing the whole payload.
	 *
	 * @param array $value {data, store} builder payload.
	 * @return array
	 */
	public static function without_unknown_fields( array $value ) {
		$schema = self::get_schema()['properties'];
		foreach ( array( 'data', 'store' ) as $section ) {
			if ( isset( $value[ $section ] ) && is_array( $value[ $section ] ) ) {
				$value[ $section ] = array_intersect_key( $value[ $section ], $schema[ $section ]['properties'] );
			}
		}
		return $value;
	}

	/**
	 * Drop unregistered fields from flat document settings.
	 *
	 * @param array $document Flat document settings.
	 * @return array
	 */
	public static function without_unknown_document_fields( array $document ) {
		return self::without_unknown_fields( array( 'data' => $document ) )['data'];
	}

	/**
	 * Stored document fields the current schema does not register.
	 *
	 * Carried over on save so an inactive extension's settings survive.
	 *
	 * @param array $document Previously stored document settings.
	 * @return array
	 */
	public static function unknown_document_fields( array $document ) {
		return array_diff_key( $document, self::get_schema()['properties']['data']['properties'] );
	}

	/**
	 * Schema shared by REST, preview, and persistence callers.
	 *
	 * Extensions register fields through winv_builder_data_schema. Unknown fields
	 * are never trusted: callers drop them from input (see without_unknown_fields)
	 * rather than inferring safe types from the submitted values.
	 *
	 * @return array
	 */
	public static function get_schema() {
		$strings                                     = array(
			'title',
			'status',
			'storeLogo',
			'type',
			'templateId',
			'allowCustomerDownloadType',
			'downloadButtonLabel',
			'emailPrintButtonLabel',
			'numberType',
			'customPrefix',
			'customSuffix',
			'yearlyResetMonth',
			'layout',
			'productSorting',
			'termsConditionsNoteText',
			'headerText',
			'invoiceNumberLabel',
			'orderNumberLabel',
			'orderDateLabel',
			'invoiceDateLabel',
			'shippingAddressLabel',
			'addressLabel',
			'emailLabel',
			'phoneLabel',
			'paymentMethodLabel',
			'billingAddressLabel',
			'itemDescriptionLabel',
			'itemSkuLabel',
			'itemAmountLabel',
			'itemDiscountLabel',
			'itemAfterDiscountLabel',
			'itemDepositAmountLabel',
			'itemQuantityLabel',
			'itemTotalExcludeTaxLabel',
			'itemTaxLabel',
			'itemTaxAmountLabel',
			'itemTotalLabel',
			'subtotalLabel',
			'discountLabel',
			'taxVatLabel',
			'shippingLabel',
			'orderPaidByCustomerLabel',
			'refundLabel',
			'depositPaymentLabel',
			'finalPaymentLabel',
			'balanceDueLabel',
			'totalLabel',
			'orderNoteLabel',
			'termsConditionsLabel',
			'paidWatermarkText',
			'paidWatermarkColor',
			'qrType',
			'qrFixedUrl',
			'fromLabel',
			'signatureLabel',
			'creditNoteNo',
			'creditNoteNoLabel',
			'creditNoteDate',
			'creditNoteDateLabel',
			'productCreditLabel',
			'feeCreditLabel',
			'netCreditLabel',
			'taxCreditLabel',
			'totalItemsLabel',
			'customerInfoLabel',
			'itemPriceLabel',
			'itemWeightLabel',
			'itemDimensionsLabel',
			'handlingIcon',
			'handlingIconTitle',
			'handlingIconSubTitle',
			'taxLabel',
			'packagingDetailsLabel',
			'totalWeightLabel',
			'totalAmountLabel',
		);
		$booleans                                    = array(
			'enableLogo',
			'enablePrintButtonInOrderEmail',
			'enableUseLatestSettings',
			'enableOrderDate',
			'enableInvoiceDate',
			'enableDueDate',
			'enableGroupByCategory',
			'enableGenerateForOldOrder',
			'enableGenerateForFreeOrder',
			'enableFreeLineItems',
			'enableOrderNumber',
			'enableInvoiceNumber',
			'enableOrderTag',
			'enablePaymentDueOrder',
			'enableShippingAddress',
			'enableShippingEmail',
			'enableShippingPhone',
			'enableBillingAddress',
			'enableBillingEmail',
			'enableBillingPhone',
			'enableBillingPaymentMethod',
			'enableProductImage',
			'enableProductSKU',
			'enableProductWeight',
			'enableProductVariant',
			'enableProductType',
			'enableDiscount',
			'enableItemPriceExcludeTax',
			'enableItemPriceAfterDiscount',
			'enableItemTotalExcludeTax',
			'enableItemTotalTax',
			'enableItemTaxAmount',
			'enableDepositAmount',
			'enableOrderDiscount',
			'enableOrderSubtotal',
			'enableOrderTaxVat',
			'enableShipping',
			'enableOrderPaidByCustomer',
			'enableOrderRefundAmount',
			'enablePartialPayment',
			'enableTotalAmount',
			'enableOrderNote',
			'enableTermsConditionsNote',
			'enableBarCode',
			'enablePaidWatermark',
			'enableOrderQRCode',
			'enableNotificationEmail',
			'enableProductTotal',
			'enablePrintButtonInOrderListPage',
			'enablePrintButtonInOrderDetailsPage',
			'enableFinancialInformation',
			'enableCreditNoteDate',
			'enableTotalItems',
			'enableCustomerAddress',
			'enableCustomerEmail',
			'enableCustomerPhone',
			'enableProductPrice',
			'enableProductDimensions',
			'enableTotalWeight',
			'enableHandlingIcon',
		);
		$fields                                      = array_fill_keys( $strings, array( 'type' => 'string' ) );
		$fields                                      = array_merge( $fields, array_fill_keys( $booleans, array( 'type' => 'boolean' ) ) );
		$fields['type']['enum']                      = DocumentRegistry::get_types();
		$fields['status']['enum']                    = array( 'draft', 'published' );
		$fields['layout']['enum']                    = array( 'a4', 'a5', 'letter', 'custom' );
		$fields['numberType']['enum']                = array( 'order', 'invoice' );
		$fields['allowCustomerDownloadType']['enum'] = array( 'always', 'specific', 'never' );
		$fields['qrType']['enum']                    = array( 'download', 'fixed', 'verify' );
		$fields['productSorting']['enum']            = array( '', 'name_asc', 'name_desc', 'sku_asc', 'sku_desc' );
		$fields['yearlyResetMonth']['enum']          = array( 'none', 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' );
		$fields['brandColor']                        = array(
			'type'    => 'string',
			'pattern' => '^$|^#[a-fA-F0-9]{3}([a-fA-F0-9]{3})?$',
		);
		$fields['paidWatermarkColor']                = $fields['brandColor'];
		$fields                                      = array_merge( $fields, self::wowsubscription_fields() );
		$ranges                                      = array(
			'version'               => array( 1, 2147483647 ),
			'fontSize'              => array( 0.8, 1.5 ),
			'logoSize'              => array( 0, 100 ),
			'paidWatermarkSize'     => array( 0, 50 ),
			'paidWatermarkTop'      => array( 0, 100 ),
			'paidWatermarkLeft'     => array( 0, 100 ),
			'paidWatermarkOpacity'  => array( 0, 100 ),
			'paidWatermarkRotation' => array( 0, 360 ),
			'paidWatermarkRadius'   => array( 0, 10 ),
			'customWidth'           => array( 0.1, 100 ),
			'customHeight'          => array( 0.1, 100 ),
		);
		foreach ( $ranges as $key => $range ) {
			$fields[ $key ] = array(
				'type'    => 'number',
				'minimum' => $range[0],
				'maximum' => $range[1],
			);
		}
		foreach ( array( 'numberStart', 'customLength' ) as $key ) {
			$fields[ $key ] = array(
				'anyOf' => array(
					array(
						'type' => 'string',
						'enum' => array( '' ),
					),
					array(
						'type'    => 'integer',
						'minimum' => 0,
						'maximum' => 'customLength' === $key ? 100 : 2147483647,
					),
				),
			);
		}
		$list = array(
			'type'     => 'array',
			'items'    => array( 'type' => 'string' ),
			'maxItems' => 100,
		);
		foreach ( array( 'creationTrigger', 'attachToEmail', 'allowCustomerDownloadOrderStatus', 'notificationOrderStatuses', 'notificationEmails' ) as $key ) {
			$fields[ $key ] = $list;
		}
		$fields['notificationEmails']['items']['format'] = 'email';
		$selection                                       = array(
			'type'                 => 'object',
			'properties'           => array(
				'value' => array( 'type' => 'string' ),
				'label' => array( 'type' => 'string' ),
			),
			'required'             => array( 'value' ),
			'additionalProperties' => false,
		);
		foreach ( array( 'orderMeta', 'productMeta', 'shippingAddressMeta', 'billingAddressMeta', 'customerMeta' ) as $key ) {
			$fields[ $key ] = array(
				'type'     => 'array',
				'items'    => $selection,
				'maxItems' => 100,
			);
		}
		$url                            = array(
			'type'    => 'string',
			'pattern' => '^$|^https?://[^\\s]+$',
		);
		$fields['storeLogo']            = $url;
		$fields['qrFixedUrl']           = $url;
		$fields['emailAttachmentFiles'] = array(
			'type'     => 'array',
			'maxItems' => 3,
			'items'    => array(
				'type'                 => 'object',
				'properties'           => array(
					'id'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'url'      => $url,
					'title'    => array( 'type' => 'string' ),
					'filename' => array( 'type' => 'string' ),
					'mime'     => array( 'type' => 'string' ),
				),
				'required'             => array( 'id', 'url' ),
				'additionalProperties' => false,
			),
		);
		// Shared builder includes UBL settings even when its add-on is unavailable.
		$fields['ubl']      = array(
			'type'                 => 'object',
			'properties'           => array(
				'enabled'                             => array( 'type' => 'boolean' ),
				'format'                              => array( 'type' => 'string' ),
				'attachToEmail'                       => $list,
				'enablePrintButtonInOrderListPage'    => array( 'type' => 'boolean' ),
				'enablePrintButtonInOrderDetailsPage' => array( 'type' => 'boolean' ),
				'enableGenerateForOldOrder'           => array( 'type' => 'boolean' ),
				'enableUseLatestSettings'             => array( 'type' => 'boolean' ),
				'includePdfAttachment'                => array( 'type' => 'boolean' ),
				'supplierEndpointId'                  => array( 'type' => 'string' ),
				'supplierEndpointScheme'              => array( 'type' => 'string' ),
				'supplierLegalEntityId'               => array( 'type' => 'string' ),
				'supplierLegalEntityScheme'           => array( 'type' => 'string' ),
			),
			'additionalProperties' => false,
		);
		$store              = array_fill_keys(
			array(
				'storeName',
				'storeTaxLabel',
				'storeTaxId',
				'storeAddress1',
				'storeAddress2',
				'storeCountry',
				'storeState',
				'storeCity',
				'storeZip',
				'storePhoneNumber',
				'storeEmail',
				'storeLogo',
				'footer',
				'additionalInfo',
			),
			array( 'type' => 'string' )
		);
		$store['storeLogo'] = $url;
		$schema             = array(
			'type'                 => 'object',
			'properties'           => array(
				'data'  => array(
					'type'                 => 'object',
					'properties'           => $fields,
					'required'             => array( 'type' ),
					'additionalProperties' => false,
				),
				'store' => array(
					'type'                 => 'object',
					'properties'           => $store,
					'additionalProperties' => false,
				),
			),
			'additionalProperties' => false,
		);
		return apply_filters( 'winv_builder_data_schema', $schema );
	}

	/**
	 * Schema for the WowSubscription customization settings.
	 *
	 * Text settings accept only their own `{{placeholders}}`.
	 *
	 * @return array
	 */
	private static function wowsubscription_fields() {
		$fields = array();
		foreach ( array_keys( WowSubscriptionSettings::TOGGLES ) as $key ) {
			$fields[ $key ] = array( 'type' => 'boolean' );
		}
		foreach ( array_keys( WowSubscriptionSettings::TEXTS ) as $key ) {
			$aliases        = WowSubscriptionSettings::LEGACY_PLACEHOLDERS[ $key ] ?? array();
			$names          = array_merge( array_keys( $aliases ), array_values( $aliases ) );
			$placeholder    = empty( $names ) ? '' : '|\\{\\{(?:' . implode( '|', $names ) . ')\\}\\}';
			$fields[ $key ] = array(
				'type'      => 'string',
				'maxLength' => 120,
				'pattern'   => '^(?:[^{]|\\{(?!\\{)' . $placeholder . ')*$',
			);
		}
		$fields['wowsubBillingPeriodFormat'] = array(
			'type' => 'string',
			'enum' => array_merge( array( '' ), DateTimeFormatter::get_date_presets() ),
		);
		return $fields;
	}

	/**
	 * Check URL syntax without sending requests during a builder save.
	 *
	 * The renderer separately enforces destination and image-content policies.
	 *
	 * @param string $url Media URL, or an empty optional value.
	 * @return bool
	 */
	private static function valid_media_url( $url ) {
		if ( '' === $url ) {
			return true;
		}
		$parts = wp_parse_url( $url );
		return $parts && ! empty( $parts['host'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] )
			&& in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true );
	}

	/**
	 * Return an actionable client error without writing settings.
	 *
	 * @param string $message Validation failure.
	 * @return WP_Error
	 */
	private static function error( $message ) {
		return new WP_Error( 'winv_invalid_builder_data', $message, array( 'status' => 400 ) );
	}
}
