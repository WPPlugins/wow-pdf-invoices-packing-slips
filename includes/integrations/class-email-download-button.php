<?php // phpcs:ignore
/**
 * Document print buttons in WooCommerce customer emails.
 *
 * @package WINV\Includes\Integrations
 */

namespace WINV\Includes\Integrations;

use WINV\Includes\Frontend\CustomerDocumentAccess;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * EmailDownloadButton
 */
final class EmailDownloadButton {

	/**
	 * Setup hooks.
	 */
	public function __construct() {
		add_action( 'woocommerce_email_after_order_table', array( $this, 'render_print_buttons' ), 15, 4 );
	}

	/**
	 * Output print buttons after the order details table in customer emails.
	 *
	 * @param WC_Order  $order         Order instance.
	 * @param bool      $sent_to_admin Whether the email is sent to admin.
	 * @param bool      $plain_text    Whether the email is plain text.
	 * @param \WC_Email $email         Email instance.
	 * @return void
	 */
	public function render_print_buttons( $order, $sent_to_admin, $plain_text, $email ) {
		if ( $sent_to_admin || ! is_object( $email ) || ! method_exists( $email, 'is_customer_email' ) || ! $email->is_customer_email() ) {
			return;
		}

		$order = CustomerDocumentAccess::resolve_order( $order );

		if ( ! $order ) {
			return;
		}

		$buttons = CustomerDocumentAccess::get_email_print_buttons( $order );

		if ( empty( $buttons ) ) {
			return;
		}

		if ( $plain_text ) {
			$this->render_plain_text_buttons( $buttons );
			return;
		}

		$this->render_html_buttons( $buttons );
	}

	/**
	 * Render HTML email buttons.
	 *
	 * @param array<int, array{doc_type:string,label:string,url:string}> $buttons Buttons.
	 * @return void
	 */
	private function render_html_buttons( array $buttons ) {
		$base      = sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color', '#96588a' ) );
		$base      = $base ? $base : '#96588a';
		$btn_color = function_exists( 'wc_light_or_dark' ) ? wc_light_or_dark( $base, '#202020', '#ffffff' ) : '#ffffff';

		echo '<table border="0" cellpadding="0" cellspacing="0" width="100%" role="presentation" class="winv-email-print-buttons"><tbody>';

		foreach ( $buttons as $button ) {
			$label = esc_html( $button['label'] );
			$url   = esc_url( $button['url'] );

			echo '<tr><td align="center" style="padding:12px 0 0;">';
			echo '<a href="' . esc_url( $url ) . '" class="winv-email-print-button" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:12px 24px;background-color:' . esc_attr( $base ) . ';color:' . esc_attr( $btn_color ) . ';font-weight:600;text-decoration:none;border-radius:4px;">';
			echo $label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo '</a></td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Render plain-text print links.
	 *
	 * @param array<int, array{doc_type:string,label:string,url:string}> $buttons Buttons.
	 * @return void
	 */
	private function render_plain_text_buttons( array $buttons ) {
		echo "\n\n";

		foreach ( $buttons as $button ) {
			echo esc_html(
				sprintf(
					/* translators: 1: button label, 2: print URL */
					__( '%1$s: %2$s', 'wow-pdf-invoices-packing-slips' ),
					$button['label'],
					$button['url']
				)
			) . "\n";
		}
	}
}
