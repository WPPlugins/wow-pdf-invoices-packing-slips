<?php
/** Marketing metadata only. Premium settings and behavior are implemented by Pro. */

namespace WINV\Includes\Mcp;

defined( 'ABSPATH' ) || exit;

final class ProFeatures {
	private static function features(): array {
		return array(
			'branding' => array( 'label' => 'Brand colors', 'benefit' => 'Match supported document templates to your store branding.', 'settings' => array(
				'header.brandColor' => 'all',
			) ),
			'attachments' => array( 'label' => 'Additional email attachments', 'benefit' => 'Include supporting files with invoice, proforma, and credit note emails.', 'settings' => array(
				'delivery.emailAttachmentFiles' => 'inv pi cn',
			) ),
			'vat' => array( 'label' => 'Customer VAT and tax IDs', 'benefit' => 'Display customer tax IDs and configure supported VAT sources and checkout collection.', 'settings' => array(
				'vat.enableVat' => 'inv pi cn',
				'vat.vatPlacement' => 'inv pi cn',
				'vat.vatLabel' => 'inv pi cn',
				'vat.vatSource' => 'inv pi',
				'vat.vatSourceKey' => 'inv pi',
				'vat.checkoutFieldLabel' => 'inv',
				'vat.checkoutFieldRequired' => 'inv',
				'address.enableBillingTaxId' => 'inv ps pi cn',
				'address.enableShippingTaxId' => 'inv ps dn pi cn sl',
				'address.enableCustomerTaxId' => 'pl',
				'address.taxLabel' => 'all',
			) ),
			'proformaReference' => array( 'label' => 'Proforma number references', 'benefit' => 'Connect invoices with their proforma document numbers.', 'settings' => array(
				'identity.enableProformaNumber' => 'pi inv',
				'identity.proformaNumberLabel' => 'pi inv',
			) ),
			'metadata' => array( 'label' => 'Custom document metadata', 'benefit' => 'Show approved order, address, customer, and product details on documents. MCP requires an approved metadata provider.', 'settings' => array(
				'identity.orderMeta' => 'all',
				'address.billingAddressMeta' => 'inv ps dn pi cn',
				'address.shippingAddressMeta' => 'inv ps dn pi cn sl',
				'address.customerMeta' => 'pl',
				'productTable.productMeta' => 'inv ps dn pi cn pl',
			) ),
			'itemTax' => array( 'label' => 'Item tax columns', 'benefit' => 'Show item tax rates and amounts on supported financial documents.', 'settings' => array(
				'productTable.enableItemTotalTax' => 'inv pi',
				'productTable.itemTaxLabel' => 'inv pi',
				'productTable.enableItemTaxAmount' => 'inv pi cn',
				'productTable.itemTaxAmountLabel' => 'inv pi cn',
			) ),
			'partialPayments' => array( 'label' => 'Partial payment details', 'benefit' => 'Show deposits, final payments, and balances due for supported partial payment orders.', 'settings' => array(
				'totals.enablePartialPayment' => 'inv pi',
				'totals.depositPaymentLabel' => 'inv pi',
				'totals.finalPaymentLabel' => 'inv pi',
				'totals.balanceDueLabel' => 'inv pi',
			) ),
			'barcode' => array( 'label' => 'Barcode', 'benefit' => 'Add order barcodes to documents so staff can identify and process orders more easily.', 'settings' => array(
				'other.enableBarCode' => 'all',
			) ),
			'qrCode' => array( 'label' => 'QR codes', 'benefit' => 'Give customers a scannable link from invoices and proforma invoices.', 'settings' => array(
				'other.enableOrderQRCode' => 'inv pi',
				'other.qrType' => 'inv pi',
				'other.qrFixedUrl' => 'inv pi',
			) ),
			'terms' => array( 'label' => 'Terms and conditions', 'benefit' => 'Include your terms on invoices, proforma invoices, and credit notes.', 'settings' => array(
				'other.enableTermsConditionsNote' => 'inv pi cn',
				'other.termsConditionsLabel' => 'inv pi cn',
				'other.termsConditionsNoteText' => 'inv pi cn',
			) ),
			'paidWatermark' => array( 'label' => 'Paid invoice watermark', 'benefit' => 'Make paid invoices easy to recognize with a customizable paid watermark.', 'settings' => array(
				'watermark.enablePaidWatermark' => 'inv',
				'watermark.paidWatermarkText' => 'inv',
				'watermark.paidWatermarkSize' => 'inv',
				'watermark.paidWatermarkTop' => 'inv',
				'watermark.paidWatermarkLeft' => 'inv',
				'watermark.paidWatermarkOpacity' => 'inv',
				'watermark.paidWatermarkRotation' => 'inv',
				'watermark.paidWatermarkRadius' => 'inv',
				'watermark.paidWatermarkColor' => 'inv',
			) ),
			'ubl' => array( 'label' => 'UBL/XML invoices', 'benefit' => 'Create structured electronic invoices using supported UBL formats and email attachment options.', 'settings' => array(
				'ubl.enabled' => 'inv',
				'ubl.format' => 'inv',
				'ubl.attachToEmail' => 'inv',
				'ubl.includePdfAttachment' => 'inv',
				'ubl.supplierEndpointId' => 'inv',
				'ubl.supplierEndpointScheme' => 'inv',
				'ubl.supplierLegalEntityId' => 'inv',
				'ubl.supplierLegalEntityScheme' => 'inv',
			) ),
			'footer' => array( 'scope' => 'store', 'label' => 'Document footer', 'benefit' => 'Add a shared footer to your store documents.', 'settings' => array( 'footer' => 'all' ) ),
			'documents' => array( 'label' => 'Proforma invoices, credit notes, picklists, and shipping labels', 'benefit' => 'Extend your document workflow from payment requests and refunds to warehouse picking and shipping.', 'documentTypes' => array( 'pi', 'cn', 'pl', 'sl' ) ),
			'templates' => array( 'label' => 'Premium document templates', 'benefit' => 'Choose additional document designs to suit your store. Use list-templates to check current availability.' ),
			'bulkExport' => array( 'label' => 'Bulk PDF export', 'benefit' => 'Export a reviewed selection of order documents together in a ZIP archive.' ),
		);
	}

	public static function catalog(): array {
		return self::features();
	}

	/** Return names and applicability, never storage mappings, schemas, or defaults. */
	public static function settings( array $target ): array {
		$fields = array();
		foreach ( self::features() as $feature ) {
			if ( ( $feature['scope'] ?? 'document' ) !== ( $target['scope'] ?? '' ) ) {
				continue;
			}
			foreach ( $feature['settings'] ?? array() as $id => $types ) {
				if ( 'document' === $target['scope'] && 'all' !== $types && ! in_array( $target['documentType'] ?? '', explode( ' ', $types ), true ) ) {
					continue;
				}
				$fields[ $id ] = self::setting_description( $id, $feature );
			}
		}
		$document = 'document' === ( $target['scope'] ?? '' ) ? self::document( $target['documentType'] ?? '' ) : null;
		if ( $document ) {
			// Reuse names from the existing shared registry, without registering settings or copying Pro code.
			foreach ( require __DIR__ . '/document-fields.php' as list( $id, $types ) ) {
				if ( 'all' === $types || in_array( $target['documentType'], explode( ' ', $types ), true ) ) {
					$fields[ $id ] = $fields[ $id ] ?? self::setting_description( $id, $document );
				}
			}
		}
		return $fields;
	}

	private static function setting_description( string $id, array $feature ): array {
		$name = basename( str_replace( '.', '/', $id ) );
		$label = 'other.enableBarCode' === $id ? 'Barcode' : ucfirst( preg_replace( '/(?<=[a-z])(?=[A-Z])/', ' ', $name ) );
		return array( 'label' => $label, 'feature' => $feature['label'], 'benefit' => $feature['benefit'] );
	}

	public static function blocked_reason(): ?string {
		return TemplateCatalog::licensed() ? null : ( defined( 'WINV_PRO_URL' ) ? 'license_required' : 'pro_required' );
	}

	public static function document( string $type ): ?array {
		$feature = self::features()['documents'];
		return in_array( $type, $feature['documentTypes'], true ) ? $feature : null;
	}

	public static function upgrade( array $feature ): ?array {
		$reason = self::blocked_reason();
		if ( null === $reason ) {
			return null;
		}
		$url = TemplateCatalog::help()['pricing'];
		$label = $feature['feature'] ?? $feature['label'];
		$message = $label . ' requires WowInvoice Pro. ' . $feature['benefit'] . ' ';
		$message .= 'pro_required' === $reason
			? 'Upgrade to WowInvoice Pro to unlock this feature: ' . $url
			: 'Activate or renew your WowInvoice Pro license to use this feature. License options: ' . $url;
		return array( 'product' => 'WowInvoice Pro', 'feature' => $label, 'benefit' => $feature['benefit'], 'action' => 'pro_required' === $reason ? 'upgrade' : 'activate_or_renew', 'url' => $url, 'message' => $message );
	}
}
