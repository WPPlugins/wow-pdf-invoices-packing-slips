<?php
/**
 * Generic document notification email (HTML).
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

do_action( 'woocommerce_email_header', $notification_heading, $notification_email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook name, must match exactly.
?>

<p>
	<?php
	echo wp_kses_post(
		sprintf(
			/* translators: 1: document label, 2: order number. */
			__( 'The %1$s PDF for order %2$s is attached to this email.', 'wow-pdf-invoices-packing-slips' ),
			esc_html( strtolower( $notification_email->get_document_label() ) ),
			'<strong>#' . esc_html( $notification_order->get_order_number() ) . '</strong>'
		)
	);
	?>
</p>

<?php if ( $notification_additional_content ) : ?>
	<?php echo wp_kses_post( wpautop( wptexturize( $notification_additional_content ) ) ); ?>
<?php endif; ?>

<?php
do_action( 'woocommerce_email_footer', $notification_email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook name, must match exactly.
