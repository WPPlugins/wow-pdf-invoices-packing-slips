<?php // phpcs:ignore
/**
 * UBL maker.
 *
 * @package WINV\Includes\Makers
 */

namespace WINV\Includes\Makers;

use WINV\Includes\Ubl\FormatRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * UblMaker
 */
final class UblMaker implements XmlMakerInterface {

	/**
	 * Invoice namespace.
	 */
	private const NS_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';

	/**
	 * Common aggregate components namespace.
	 */
	private const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';

	/**
	 * Common basic components namespace.
	 */
	private const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

	/**
	 * Render XML bytes.
	 *
	 * @param array $context Normalized document context.
	 * @param array $settings UBL settings.
	 * @return string
	 */
	public function render_xml_bytes( array $context, array $settings = array() ): string {
		$format = FormatRegistry::get( (string) ( $settings['format'] ?? 'peppol-bis-3' ) );
		$writer = new \XMLWriter();

		$writer->openMemory();
		$writer->startDocument( '1.0', 'UTF-8' );
		$writer->setIndent( true );

		$writer->startElementNS( null, 'Invoice', self::NS_INVOICE );
		$writer->writeAttribute( 'xmlns:cac', self::NS_CAC );
		$writer->writeAttribute( 'xmlns:cbc', self::NS_CBC );

		$this->writeTextElement( $writer, 'cbc', 'UBLVersionID', '2.1' );
		$this->writeTextElement( $writer, 'cbc', 'CustomizationID', $format['customization_id'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'ProfileID', $format['profile_id'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'ID', $context['identity']['invoice_number'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'IssueDate', $context['identity']['issue_date'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'DueDate', $context['identity']['due_date'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'InvoiceTypeCode', '380' );
		$this->writeTextElement( $writer, 'cbc', 'DocumentCurrencyCode', $context['currency_code'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'BuyerReference', $context['buyer_reference'] ?? '' );

		$this->writeOrderReference( $writer, $context );
		$this->writeSupplierParty( $writer, $context['supplier'] ?? array() );
		$this->writeCustomerParty( $writer, $context['customer'] ?? array() );
		$this->writePaymentMeans( $writer, $context );
		$this->writeAllowanceCharge( $writer, $context );
		$this->writeTaxTotal( $writer, $context );
		$this->writeLegalMonetaryTotal( $writer, $context );
		$this->writeAdditionalDocumentReference( $writer, $context );
		$this->writeInvoiceLines( $writer, $context );

		$writer->endElement();
		$writer->endDocument();

		return $writer->outputMemory();
	}

	/**
	 * Write order reference.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $context Document context.
	 * @return void
	 */
	private function writeOrderReference( \XMLWriter $writer, array $context ) {
		$order_number = (string) ( $context['identity']['order_number'] ?? '' );

		if ( '' === $order_number ) {
			return;
		}

		$writer->startElementNS( 'cac', 'OrderReference', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'ID', $order_number );
		$writer->endElement();
	}

	/**
	 * Write supplier party.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $supplier Supplier context.
	 * @return void
	 */
	private function writeSupplierParty( \XMLWriter $writer, array $supplier ) {
		$writer->startElementNS( 'cac', 'AccountingSupplierParty', self::NS_CAC );
		$writer->startElementNS( 'cac', 'Party', self::NS_CAC );

		$this->writeEndpoint( $writer, $supplier );
		$this->writePartyName( $writer, $supplier );
		$this->writePostalAddress( $writer, $supplier );
		$this->writePartyTaxScheme( $writer, $supplier );
		$this->writePartyLegalEntity( $writer, $supplier );
		$this->writeContact( $writer, $supplier );

		$writer->endElement();
		$writer->endElement();
	}

	/**
	 * Write customer party.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $customer Customer context.
	 * @return void
	 */
	private function writeCustomerParty( \XMLWriter $writer, array $customer ) {
		$writer->startElementNS( 'cac', 'AccountingCustomerParty', self::NS_CAC );
		$writer->startElementNS( 'cac', 'Party', self::NS_CAC );

		$this->writeEndpoint( $writer, $customer );
		$this->writePartyName( $writer, $customer );
		$this->writePostalAddress( $writer, $customer );
		$this->writePartyTaxScheme( $writer, $customer );
		$this->writePartyLegalEntity( $writer, $customer );
		$this->writeContact( $writer, $customer );

		$writer->endElement();
		$writer->endElement();
	}

	/**
	 * Write endpoint information.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $party Party context.
	 * @return void
	 */
	private function writeEndpoint( \XMLWriter $writer, array $party ) {
		$endpoint_id = (string) ( $party['endpoint_id'] ?? '' );

		if ( '' === $endpoint_id ) {
			return;
		}

		$writer->startElementNS( 'cbc', 'EndpointID', self::NS_CBC );
		$this->writeOptionalAttribute( $writer, 'schemeID', $party['endpoint_scheme'] ?? '' );
		$writer->text( $endpoint_id );
		$writer->endElement();
	}

	/**
	 * Write party name.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $party Party context.
	 * @return void
	 */
	private function writePartyName( \XMLWriter $writer, array $party ) {
		$name = (string) ( $party['name'] ?? '' );

		if ( '' === $name ) {
			return;
		}

		$writer->startElementNS( 'cac', 'PartyName', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'Name', $name );
		$writer->endElement();
	}

	/**
	 * Write postal address.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $party Party context.
	 * @return void
	 */
	private function writePostalAddress( \XMLWriter $writer, array $party ) {
		if ( empty( $party['street'] ) && empty( $party['city'] ) && empty( $party['country_code'] ) ) {
			return;
		}

		$writer->startElementNS( 'cac', 'PostalAddress', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'StreetName', $party['street'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'AdditionalStreetName', $party['street_2'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'CityName', $party['city'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'PostalZone', $party['postcode'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'CountrySubentity', $party['state'] ?? '' );
		$writer->startElementNS( 'cac', 'Country', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'IdentificationCode', $party['country_code'] ?? '' );
		$writer->endElement();
		$writer->endElement();
	}

	/**
	 * Write party tax scheme.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $party Party context.
	 * @return void
	 */
	private function writePartyTaxScheme( \XMLWriter $writer, array $party ) {
		$tax_id = (string) ( $party['tax_id'] ?? '' );

		if ( '' === $tax_id ) {
			return;
		}

		$writer->startElementNS( 'cac', 'PartyTaxScheme', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'CompanyID', $tax_id );
		$writer->startElementNS( 'cac', 'TaxScheme', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'ID', 'VAT' );
		$writer->endElement();
		$writer->endElement();
	}

	/**
	 * Write party legal entity.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $party Party context.
	 * @return void
	 */
	private function writePartyLegalEntity( \XMLWriter $writer, array $party ) {
		$name     = (string) ( $party['name'] ?? '' );
		$legal_id = (string) ( $party['legal_id'] ?? '' );

		if ( '' === $name && '' === $legal_id ) {
			return;
		}

		$writer->startElementNS( 'cac', 'PartyLegalEntity', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'RegistrationName', $name );

		if ( '' !== $legal_id ) {
			$writer->startElementNS( 'cbc', 'CompanyID', self::NS_CBC );
			$this->writeOptionalAttribute( $writer, 'schemeID', $party['legal_scheme'] ?? '' );
			$writer->text( $legal_id );
			$writer->endElement();
		}

		$writer->endElement();
	}

	/**
	 * Write contact.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $party Party context.
	 * @return void
	 */
	private function writeContact( \XMLWriter $writer, array $party ) {
		if ( empty( $party['email'] ) && empty( $party['phone'] ) ) {
			return;
		}

		$writer->startElementNS( 'cac', 'Contact', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'Telephone', $party['phone'] ?? '' );
		$this->writeTextElement( $writer, 'cbc', 'ElectronicMail', $party['email'] ?? '' );
		$writer->endElement();
	}

	/**
	 * Write payment means.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $context Document context.
	 * @return void
	 */
	private function writePaymentMeans( \XMLWriter $writer, array $context ) {
		$payment_method = (string) ( $context['payment']['method_title'] ?? '' );

		if ( '' === $payment_method ) {
			return;
		}

		$writer->startElementNS( 'cac', 'PaymentMeans', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'PaymentMeansCode', '30' );
		$this->writeTextElement( $writer, 'cbc', 'PaymentID', $payment_method );
		$writer->endElement();
	}

	/**
	 * Write allowance or charge.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $context Document context.
	 * @return void
	 */
	private function writeAllowanceCharge( \XMLWriter $writer, array $context ) {
		$discount = (float) ( $context['totals']['discount'] ?? 0 );
		$currency = (string) ( $context['currency_code'] ?? '' );

		if ( $discount <= 0 ) {
			return;
		}

		$writer->startElementNS( 'cac', 'AllowanceCharge', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'ChargeIndicator', 'false' );
		$this->writeAmountElement( $writer, 'cbc', 'Amount', $discount, $currency );
		$writer->endElement();
	}

	/**
	 * Write tax totals.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $context Document context.
	 * @return void
	 */
	private function writeTaxTotal( \XMLWriter $writer, array $context ) {
		$currency  = (string) ( $context['currency_code'] ?? '' );
		$tax_total = (float) ( $context['totals']['tax'] ?? 0 );

		$writer->startElementNS( 'cac', 'TaxTotal', self::NS_CAC );
		$this->writeAmountElement( $writer, 'cbc', 'TaxAmount', $tax_total, $currency );

		foreach ( (array) ( $context['tax_subtotals'] ?? array() ) as $tax_subtotal ) {
			$writer->startElementNS( 'cac', 'TaxSubtotal', self::NS_CAC );
			$this->writeAmountElement( $writer, 'cbc', 'TaxableAmount', (float) ( $tax_subtotal['taxable_amount'] ?? 0 ), $currency );
			$this->writeAmountElement( $writer, 'cbc', 'TaxAmount', (float) ( $tax_subtotal['tax_amount'] ?? 0 ), $currency );
			$writer->startElementNS( 'cac', 'TaxCategory', self::NS_CAC );
			$this->writeTextElement( $writer, 'cbc', 'ID', $tax_subtotal['category'] ?? 'S' );
			$this->writeTextElement( $writer, 'cbc', 'Percent', $this->format_number( (float) ( $tax_subtotal['percent'] ?? 0 ), 2 ) );
			$writer->startElementNS( 'cac', 'TaxScheme', self::NS_CAC );
			$this->writeTextElement( $writer, 'cbc', 'ID', $tax_subtotal['scheme'] ?? 'VAT' );
			$writer->endElement();
			$writer->endElement();
			$writer->endElement();
		}

		$writer->endElement();
	}

	/**
	 * Write legal monetary total.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $context Document context.
	 * @return void
	 */
	private function writeLegalMonetaryTotal( \XMLWriter $writer, array $context ) {
		$currency      = (string) ( $context['currency_code'] ?? '' );
		$line_total    = (float) ( $context['totals']['line_extension_total'] ?? 0 );
		$tax_exclusive = (float) ( $context['totals']['tax_exclusive_total'] ?? 0 );
		$tax_inclusive = (float) ( $context['totals']['total'] ?? 0 );
		$discount      = (float) ( $context['totals']['discount'] ?? 0 );

		$writer->startElementNS( 'cac', 'LegalMonetaryTotal', self::NS_CAC );
		$this->writeAmountElement( $writer, 'cbc', 'LineExtensionAmount', $line_total, $currency );
		$this->writeAmountElement( $writer, 'cbc', 'TaxExclusiveAmount', $tax_exclusive, $currency );
		$this->writeAmountElement( $writer, 'cbc', 'TaxInclusiveAmount', $tax_inclusive, $currency );

		if ( $discount > 0 ) {
			$this->writeAmountElement( $writer, 'cbc', 'AllowanceTotalAmount', $discount, $currency );
		}

		$this->writeAmountElement( $writer, 'cbc', 'PayableAmount', $tax_inclusive, $currency );
		$writer->endElement();
	}

	/**
	 * Write embedded PDF reference.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $context Document context.
	 * @return void
	 */
	private function writeAdditionalDocumentReference( \XMLWriter $writer, array $context ) {
		$pdf_bytes = (string) ( $context['embedded_pdf']['bytes'] ?? '' );
		$filename  = (string) ( $context['embedded_pdf']['filename'] ?? 'invoice.pdf' );

		if ( '' === $pdf_bytes ) {
			return;
		}

		$writer->startElementNS( 'cac', 'AdditionalDocumentReference', self::NS_CAC );
		$this->writeTextElement( $writer, 'cbc', 'ID', 'PDF' );
		$this->writeTextElement( $writer, 'cbc', 'DocumentType', 'application/pdf' );
		$writer->startElementNS( 'cac', 'Attachment', self::NS_CAC );
		$writer->startElementNS( 'cbc', 'EmbeddedDocumentBinaryObject', self::NS_CBC );
		$writer->writeAttribute( 'mimeCode', 'application/pdf' );
		$writer->writeAttribute( 'filename', $filename );
		$writer->text( base64_encode( $pdf_bytes ) );
		$writer->endElement();
		$writer->endElement();
		$writer->endElement();
	}

	/**
	 * Write invoice lines.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param array      $context Document context.
	 * @return void
	 */
	private function writeInvoiceLines( \XMLWriter $writer, array $context ) {
		$currency = (string) ( $context['currency_code'] ?? '' );

		foreach ( (array) ( $context['lines'] ?? array() ) as $line ) {
			$writer->startElementNS( 'cac', 'InvoiceLine', self::NS_CAC );
			$this->writeTextElement( $writer, 'cbc', 'ID', $line['id'] ?? '' );

			$writer->startElementNS( 'cbc', 'InvoicedQuantity', self::NS_CBC );
			$writer->writeAttribute( 'unitCode', $line['unit_code'] ?? 'C62' );
			$writer->text( $this->format_number( (float) ( $line['quantity'] ?? 0 ), 2 ) );
			$writer->endElement();

			$this->writeAmountElement( $writer, 'cbc', 'LineExtensionAmount', (float) ( $line['line_extension_amount'] ?? 0 ), $currency );

			$writer->startElementNS( 'cac', 'TaxTotal', self::NS_CAC );
			$this->writeAmountElement( $writer, 'cbc', 'TaxAmount', (float) ( $line['tax_amount'] ?? 0 ), $currency );
			$writer->endElement();

			$writer->startElementNS( 'cac', 'Item', self::NS_CAC );
			$this->writeTextElement( $writer, 'cbc', 'Name', $line['name'] ?? '' );
			$writer->startElementNS( 'cac', 'ClassifiedTaxCategory', self::NS_CAC );
			$this->writeTextElement( $writer, 'cbc', 'ID', $line['tax_category'] ?? 'S' );
			$this->writeTextElement( $writer, 'cbc', 'Percent', $this->format_number( (float) ( $line['tax_percent'] ?? 0 ), 2 ) );
			$writer->startElementNS( 'cac', 'TaxScheme', self::NS_CAC );
			$this->writeTextElement( $writer, 'cbc', 'ID', $line['tax_scheme'] ?? 'VAT' );
			$writer->endElement();
			$writer->endElement();
			$writer->endElement();

			$writer->startElementNS( 'cac', 'Price', self::NS_CAC );
			$this->writeAmountElement( $writer, 'cbc', 'PriceAmount', (float) ( $line['price_amount'] ?? 0 ), $currency );
			$writer->endElement();

			$writer->endElement();
		}
	}

	/**
	 * Write a namespaced text element.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param string     $prefix Namespace prefix.
	 * @param string     $name Element name.
	 * @param mixed      $value Element text.
	 * @return void
	 */
	private function writeTextElement( \XMLWriter $writer, $prefix, $name, $value ) {
		if ( '' === trim( (string) $value ) ) {
			return;
		}

		$namespace = 'cac' === $prefix ? self::NS_CAC : self::NS_CBC;
		$writer->startElementNS( $prefix, $name, $namespace );
		$writer->text( (string) $value );
		$writer->endElement();
	}

	/**
	 * Write an amount element.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param string     $prefix Namespace prefix.
	 * @param string     $name Element name.
	 * @param float      $amount Amount.
	 * @param string     $currency Currency code.
	 * @return void
	 */
	private function writeAmountElement( \XMLWriter $writer, $prefix, $name, $amount, $currency ) {
		$namespace = 'cac' === $prefix ? self::NS_CAC : self::NS_CBC;
		$writer->startElementNS( $prefix, $name, $namespace );
		$this->writeOptionalAttribute( $writer, 'currencyID', $currency );
		$writer->text( $this->format_number( (float) $amount, 2 ) );
		$writer->endElement();
	}

	/**
	 * Write an optional attribute.
	 *
	 * @param \XMLWriter $writer XML writer.
	 * @param string     $name Attribute name.
	 * @param mixed      $value Attribute value.
	 * @return void
	 */
	private function writeOptionalAttribute( \XMLWriter $writer, $name, $value ) {
		if ( '' === trim( (string) $value ) ) {
			return;
		}

		$writer->writeAttribute( $name, (string) $value );
	}

	/**
	 * Format a decimal number.
	 *
	 * @param float $value Number.
	 * @param int   $precision Precision.
	 * @return string
	 */
	private function format_number( $value, $precision ) {
		return number_format( (float) $value, (int) $precision, '.', '' );
	}
}
