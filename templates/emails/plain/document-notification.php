<?php
/**
 * Generic document notification email (plain text).
 *
 * @package WINV
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template-local variables, not real globals.
$notification_order              = isset( $order ) && $order instanceof \WC_Order ? $order : null;
$notification_heading            = isset( $email_heading ) ? (string) $email_heading : '';
$notification_additional_content = isset( $additional_content ) ? (string) $additional_content : '';
$notification_email              = isset( $email ) && is_object( $email ) ? $email : null;
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if ( ! $notification_order || ! $notification_email || ! is_callable( array( $notification_email, 'get_document_label' ) ) ) {
	return;
}

echo esc_html( wp_strip_all_tags( $notification_heading ) ) . "\n\n";

printf(
	/* translators: 1: document label, 2: order number. */
	esc_html__( 'The %1$s PDF for order #%2$s is attached to this email.', 'wow-pdf-invoices-packing-slips' ),
	esc_html( strtolower( $notification_email->get_document_label() ) ),
	esc_html( $notification_order->get_order_number() )
);

if ( $notification_additional_content ) {
	echo "\n\n" . esc_html( wp_strip_all_tags( wptexturize( $notification_additional_content ) ) );
}
