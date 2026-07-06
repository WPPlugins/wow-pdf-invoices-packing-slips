<?php // phpcs:ignore -- PDF template markup is rendered directly by the PDF engine and intentionally keeps trusted HTML fragments, inline styles, and barcode codes unescaped.

namespace WINV\Includes\Templates\Raw;

use WINV\Includes\Templates\BaseTemplate;
use WINV\Includes\Templates\CssHelper;
use WINV\Includes\Utils\OrderHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping label template 4.
 */
class Sl4 extends BaseTemplate {
	// phpcs:disable Generic.Formatting.MultipleStatementAlignment,WordPress.Arrays.MultipleStatementAlignment,WordPress.PHP.YodaConditions

	/**
	 * Echo html.
	 *
	 * @inheritDoc
	 */
	public function echo_html() {
		$prepared             = is_array( $this->prepared_data ) ? $this->prepared_data : array();
		$css                  = CssHelper::from_prepared_data( $prepared );
		$address_columns      = is_array( $prepared['address_columns'] ?? null ) ? $prepared['address_columns'] : array();
		$barcode_code         = (string) ( $prepared['barcode_code'] ?? '' );
		$brand_color          = $this->get_brand_color();
		$brand_alpha          = $this->get_brand_alpha( $brand_color );
		$customer_note        = (string) ( $prepared['customer_note'] ?? '' );
		$flags                = is_array( $prepared['flags'] ?? null ) ? $prepared['flags'] : array();
		$header_text          = (string) ( $prepared['header_text'] ?? '' );
		$labels               = is_array( $prepared['labels'] ?? null ) ? $prepared['labels'] : array();
		$logo_size            = (int) ( $prepared['logo_size'] ?? 50 );
		$logo_url             = (string) ( $prepared['logo_url'] ?? '' );
		$meta_rows            = is_array( $prepared['meta_rows'] ?? null ) ? $prepared['meta_rows'] : array();
		$order_date           = (string) ( $prepared['order_date'] ?? '' );
		$order_note_label     = (string) ( $labels['orderNoteLabel'] ?? esc_html__( 'Order Note', 'wow-pdf-invoices-packing-slips' ) );
		$order_number         = (string) ( $prepared['order_number'] ?? '' );
		$shipping_address     = $this->get_shipping_address_card( $address_columns, $labels );
		$store_profile        = is_array( $prepared['store_profile'] ?? null ) ? $prepared['store_profile'] : array();
		$store_card           = $this->get_store_card( $store_profile, $labels );
		$total_amount_label   = trim( (string) ( $this->data['totalAmountLabel'] ?? esc_html__( 'Order Amount', 'wow-pdf-invoices-packing-slips' ) ) );
		$total_display        = $this->get_total_value( is_array( $prepared['totals'] ?? null ) ? $prepared['totals'] : array(), $labels );
		$total_weight_display = $this->get_total_weight_display();
		$total_weight_label   = trim( (string) ( $this->data['totalWeightLabel'] ?? esc_html__( 'Total Weight', 'wow-pdf-invoices-packing-slips' ) ) );
		$detail_rows          = $this->build_detail_rows(
			$meta_rows,
			$labels,
			$flags,
			$order_number,
			$order_date,
			$total_weight_label,
			$total_weight_display,
			$total_amount_label,
			$total_display,
			$order_note_label,
			$customer_note
		);
		$handling_icon        = $this->get_handling_icon();

		$col_spacing = 2;
		$total_cols = ! empty( $flags['enableHandlingIcon'] ) ? 4 : 3;
		$col_width = ( 100 / $total_cols ) - $col_spacing;

		$font_sizes = array(
			'h1'         => 23.25,
			'h2'         => 10.5,
			'h3'         => 9.75,
			'body'       => 9,
			'body-small' => 8.25,
			'body-tiny'  => 7.5,
		);
		?>
		<head>
			<?php // Inline styles are required here because this template is rendered only by the PDF engine and is not served through the normal browser stylesheet pipeline. ?>
			<style>
				@page {
					size: auto;
					margin: <?php $css->e( $css->page_margin( '6.35mm', '6.35mm', '6.35mm', '6.35mm' ) ); ?>;
				}

				.winv-sl4-col {
					width: <?php echo esc_attr( $col_width ) . '%'; ?>;
				}

				.winv-sl4-spacer {
					width: <?php echo esc_attr( $col_spacing ) . '%'; ?>;
				}

				<?php $css->output_text_align_classes(); ?>

				<?php $css->output_font_size_classes( $font_sizes ); ?>
			</style>
		</head>

		<body class="fs-body" style="font-family: 'DejaVu Sans', sans-serif; line-height: 1.45; color: #222222; background: #ffffff;">
			<?php do_action( 'winv_invoice_body_open', $this ); ?>

			<table style="position: relative; z-index: 1; width: 100%; border-collapse: collapse;">
				<tr>
					<td style="vertical-align: top;"></td>
					<td style="vertical-align: top;" class="winv-right">
						<table style="width: 100%; border-collapse: collapse;">
							<tr>
								<?php if ( ! empty( $flags['enableLogo'] ) && '' !== $logo_url ) : ?>
									<td style="min-width: 200px; vertical-align: top;" class="winv-left">
										<img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="width: <?php echo esc_attr( $logo_size ); ?>mm; height: auto;" />
									</td>
								<?php endif; ?>
								<?php if ( ! empty( $flags['enableBarCode'] ) && '' !== $barcode_code ) : ?>
									<td class="winv-right">
										<barcode
											code="<?php echo $barcode_code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
											text="0"
											size="1.0"
											height="0.6"
										/>
									</td>
								<?php endif; ?>
							</tr>
						</table>
					</td>
				</tr>
				<tr>
					<td colspan="2" style="padding-top: 12px; border-bottom: 1px solid #202020;"></td>
				</tr>
			</table>

			<div style="height: 16px;"></div>

			<table style="width: 100%; border-collapse: collapse;">
				<tr>
					<td class="winv-sl4-col"  style="vertical-align: top; padding: 6px; background: <?php echo esc_attr( $brand_alpha ); ?>;">
						<?php $this->render_address_card( $store_card, true ); ?>
					</td>

					<td class="winv-sl4-spacer"></td>

					<td class="winv-sl4-col" style="vertical-align: top; padding: 6px; background: <?php echo esc_attr( $brand_alpha ); ?>;">
						<?php $this->render_address_card( $shipping_address ); ?>
					</td>

					<td class="winv-sl4-spacer"></td>

					<td class="winv-sl4-col" style="vertical-align: top; padding: 16px 6px; text-align: center; background: <?php echo esc_attr( $brand_color ); ?>;">
						<table style="width: 100%; border-collapse: collapse;">
							<tr>
								<td>
									<table style="width: 100%; border-collapse: collapse; margin-top: 12px;">
										<?php foreach ( $detail_rows as $row ) : ?>
											<?php $row_label = (string) ( $row['label'] ?? '' ); ?>
											<tr>
												<td style="width: 44%; padding-bottom: 5px; vertical-align: top; color: #ffffff; font-weight: normal;" class="winv-left fs-body-small"><?php echo esc_html( $row_label ); ?></td>
												<td style="width: 8%; padding-bottom: 5px; vertical-align: top; text-align: center; color: #ffffff;" class="fs-body-small"><?php echo '' !== trim( $row_label ) ? ':' : ''; ?></td>
												<td style="padding-bottom: 5px; vertical-align: top; color: #ffffff;" class="winv-right fs-body-small"><?php echo wp_kses_post( (string) ( $row['value'] ?? '' ) ); ?></td>
											</tr>
										<?php endforeach; ?>
									</table>
								</td>
							</tr>
						</table>
					</td>

					<?php if ( ! empty( $flags['enableHandlingIcon'] ) ) : ?>
						<td class="winv-sl4-spacer"></td>
						<td class="winv-sl4-col" style="vertical-align: middle;">
							<table style="width: 100%; border-collapse: collapse;">
								<tr>
									<td class="winv-center">
										<img src="<?php echo esc_url( $handling_icon['url'] ); ?>" alt="<?php echo esc_attr( $handling_icon['title'] ); ?>" style="display: inline-block; width: 29.25mm; max-width: 100%; height: auto;" />
									</td>
								</tr>
								<tr>
									<td style="padding-top: 6px; font-weight: bold; color: #222222;" class="winv-center fs-h3">
										<?php echo esc_html( $handling_icon['title'] ); ?>
									</td>
								</tr>
								<tr>
									<td style="color: #757575;" class="winv-center fs-body-small">
										<?php echo esc_html( $handling_icon['subTitle'] ); ?>
									</td>
								</tr>
							</table>
						</td>
					<?php endif; ?>
				</tr>
			</table>

			<?php $this->render_paid_unpaid_watermark(); ?>
		</body>
		<?php
	}

	/**
	 * Render address card.
	 *
	 * @param array $card Address card.
	 * @param bool  $allow_html Allow trusted HTML rows.
	 * @return void
	 */
	private function render_address_card( array $card, $allow_html = false ) {
		?>
		<table style="width: 100%; border-collapse: collapse;">
			<?php if ( '' !== trim( (string) ( $card['title'] ?? '' ) ) ) : ?>
				<tr>
					<td style="padding-bottom: 9px; color: #767676; font-weight: normal;" class="fs-h3">
						<?php echo esc_html( (string) ( $card['title'] ?? '' ) ); ?>
					</td>
				</tr>
			<?php endif; ?>
			<?php if ( '' !== trim( (string) ( $card['name'] ?? '' ) ) ) : ?>
				<tr>
					<td style="padding-bottom: 9px; color: #1f1f1f; font-weight: bold;" class="fs-h3">
						<?php echo esc_html( (string) $card['name'] ); ?>
					</td>
				</tr>
			<?php endif; ?>
			<?php foreach ( (array) ( $card['rows'] ?? array() ) as $row ) : ?>
				<tr>
					<td style="padding-bottom: 7px; color: #6b6b6b;" class="fs-body-small">
						<?php if ( '' !== trim( (string) ( $row['label'] ?? '' ) ) ) : ?>
							<span style="color: #2a2a2a;"><?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?>:</span>
							<?php echo ' '; ?>
						<?php endif; ?>
						<?php if ( $allow_html && ! empty( $row['html'] ) ) : ?>
							<?php echo wp_kses_post( (string) ( $row['value'] ?? '' ) ); ?>
						<?php else : ?>
							<?php echo esc_html( (string) ( $row['value'] ?? '' ) ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php
	}

	/**
	 * Build store address card from prepared store profile rows.
	 *
	 * @param array $store_profile Store profile rows.
	 * @param array $labels Labels.
	 * @return array
	 */
	private function get_store_card( array $store_profile, array $labels ) {
		$card = array(
			'title' => (string) ( $labels['billingAddressLabel'] ?? esc_html__( 'From', 'wow-pdf-invoices-packing-slips' ) ),
			'name'  => '',
			'rows'  => array(),
		);

		$address_rows = array();
		$html_rows    = array();

		foreach ( $store_profile as $profile_row ) {
			$profile_key   = (string) ( $profile_row['key'] ?? '' );
			$profile_type  = (string) ( $profile_row['type'] ?? '' );
			$profile_value = (string) ( $profile_row['value'] ?? '' );

			if ( '' === trim( wp_strip_all_tags( $profile_value ) ) ) {
				continue;
			}

			if ( 'name' === $profile_type || 'name' === $profile_key ) {
				$card['name'] = $profile_value;
				continue;
			}

			if ( 'address' === $profile_key || 'location' === $profile_key ) {
				$address_rows[] = $profile_value;
				continue;
			}

			if ( 'html' === $profile_type ) {
				$html_rows[] = array(
					'label' => (string) ( $profile_row['label'] ?? '' ),
					'value' => $profile_value,
					'html'  => true,
				);
				continue;
			}

			$card['rows'][] = array(
				'label' => (string) ( $profile_row['label'] ?? '' ),
				'value' => (string) ( $profile_row['raw_value'] ?? $profile_value ),
			);
		}

		$address = trim( implode( ', ', array_filter( array_map( 'trim', $address_rows ) ) ) );
		if ( '' !== $address ) {
			$card['rows'][] = array(
				'label' => (string) ( $labels['addressLabel'] ?? esc_html__( 'Address', 'wow-pdf-invoices-packing-slips' ) ),
				'value' => $address,
			);
		}

		$card['rows'] = array_merge( $card['rows'], $html_rows );

		return $card;
	}

	/**
	 * Get shipping address card.
	 *
	 * @param array $address_columns Address cards.
	 * @param array $labels Labels.
	 * @return array
	 */
	private function get_shipping_address_card( array $address_columns, array $labels ) {
		$shipping_label = (string) ( $labels['shippingAddressLabel'] ?? esc_html__( 'To', 'wow-pdf-invoices-packing-slips' ) );
		$fallback_card  = array(
			'title' => $shipping_label,
			'name'  => '',
			'rows'  => array(),
		);

		foreach ( $address_columns as $card ) {
			if ( $shipping_label === (string) ( $card['title'] ?? '' ) ) {
				return $card;
			}
		}

		if ( ! empty( $address_columns ) ) {
			$card = end( $address_columns );

			if ( ! is_array( $card ) ) {
				return $fallback_card;
			}

			return $card;
		}

		return $fallback_card;
	}

	/**
	 * Build order detail rows for the brand panel.
	 *
	 * @param array  $meta_rows Meta rows.
	 * @param array  $labels Labels.
	 * @param array  $flags Flags.
	 * @param string $order_number Order number.
	 * @param string $order_date Order date.
	 * @param string $total_weight_label Total weight label.
	 * @param string $total_weight_value Total weight value.
	 * @param string $total_amount_label Total amount label.
	 * @param string $total_amount_value Total amount value.
	 * @param string $order_note_label Order note label.
	 * @param string $customer_note Customer note.
	 * @return array
	 */
	private function build_detail_rows( array $meta_rows, array $labels, array $flags, $order_number, $order_date, $total_weight_label, $total_weight_value, $total_amount_label, $total_amount_value, $order_note_label, $customer_note ) {
		$order_number_label = (string) ( $labels['orderNumberLabel'] ?? esc_html__( 'Order No', 'wow-pdf-invoices-packing-slips' ) );
		$order_date_label   = (string) ( $labels['orderDateLabel'] ?? esc_html__( 'Order Date', 'wow-pdf-invoices-packing-slips' ) );

		$custom_meta_rows = array_values(
			array_filter(
				$meta_rows,
				static function ( $row ) use ( $order_number_label, $order_number, $order_date_label, $order_date ) {
					$row_label = trim( (string) ( $row['label'] ?? '' ) );
					$row_value = trim( (string) ( $row['value'] ?? '' ) );

					if ( $row_label === $order_number_label && $row_value === trim( (string) $order_number ) ) {
						return false;
					}

					if ( $row_label === $order_date_label && $row_value === trim( (string) $order_date ) ) {
						return false;
					}

					return '' !== $row_label || '' !== $row_value;
				}
			)
		);

		$rows = array();

		if ( ! empty( $flags['enableOrderNumber'] ) && '' !== trim( $order_number ) ) {
			$rows[] = array(
				'label' => $order_number_label,
				'value' => $order_number,
			);
		}

		if ( ! empty( $flags['enableOrderDate'] ) && '' !== trim( $order_date ) ) {
			$rows[] = array(
				'label' => $order_date_label,
				'value' => $order_date,
			);
		}

		if ( ! empty( $flags['enableTotalWeight'] ) && '' !== trim( $total_weight_value ) ) {
			$rows[] = array(
				'label' => $total_weight_label,
				'value' => $total_weight_value,
			);
		}

		if ( ! empty( $flags['enableTotalAmount'] ) && '' !== trim( wp_strip_all_tags( $total_amount_value ) ) ) {
			$rows[] = array(
				'label' => $total_amount_label,
				'value' => $total_amount_value,
			);
		}

		if ( ! empty( $flags['enableOrderNote'] ) && '' !== trim( $customer_note ) ) {
			$rows[] = array(
				'label' => $order_note_label,
				'value' => preg_replace( '/\s+/', ' ', $customer_note ),
			);
		}

		return array_merge( $rows, $custom_meta_rows );
	}

	/**
	 * Get total display from prepared totals.
	 *
	 * @param array $totals Totals.
	 * @param array $labels Labels.
	 * @return string
	 */
	private function get_total_value( array $totals, array $labels ) {
		$total_label = (string) ( $labels['totalLabel'] ?? esc_html__( 'Total', 'wow-pdf-invoices-packing-slips' ) );

		foreach ( $totals as $row ) {
			if ( $total_label === (string) ( $row['label'] ?? '' ) && isset( $row['value'] ) ) {
				return (string) $row['value'];
			}
		}

		if ( empty( $totals ) ) {
			return '';
		}

		$last_row = end( $totals );
		return isset( $last_row['value'] ) ? (string) $last_row['value'] : '';
	}

	/**
	 * Get formatted total weight.
	 *
	 * @return string
	 */
	private function get_total_weight_display() {
		if ( ! $this->order || ! $this->order instanceof \WC_Order ) {
			return '';
		}

		$total_weight = OrderHelper::format_quantity( OrderHelper::get_total_weight( $this->order ) );
		$weight_unit  = function_exists( 'get_option' ) ? (string) get_option( 'woocommerce_weight_unit' ) : '';

		if ( '' === $total_weight ) {
			return '';
		}

		return '' !== $weight_unit ? $total_weight . ' ' . $weight_unit : $total_weight;
	}

	/**
	 * Resolve template 4 brand color.
	 *
	 * Template 4 has its own default brand color in the React builder; keep the
	 * PDF renderer aligned when legacy saved data has no brandColor value.
	 *
	 * @return string
	 */
	private function get_brand_color() {
		$brand_color = sanitize_hex_color( (string) ( $this->data['brandColor'] ?? '' ) );

		return $brand_color ? $brand_color : '#3A7D44';
	}

	/**
	 * Approximate CSS color-mix(in srgb, brand 8%, transparent) over white for mPDF.
	 *
	 * @param string $brand_color Brand color.
	 * @return string
	 */
	private function get_brand_alpha( $brand_color ) {
		$hex = sanitize_hex_color( (string) $brand_color );
		if ( ! $hex ) {
			return '#f3faf4';
		}

		$hex = ltrim( $hex, '#' );
		$r   = hexdec( substr( $hex, 0, 2 ) );
		$g   = hexdec( substr( $hex, 2, 2 ) );
		$b   = hexdec( substr( $hex, 4, 2 ) );

		$r = (int) round( ( $r * 0.08 ) + ( 255 * 0.92 ) );
		$g = (int) round( ( $g * 0.08 ) + ( 255 * 0.92 ) );
		$b = (int) round( ( $b * 0.08 ) + ( 255 * 0.92 ) );

		return sprintf( '#%02X%02X%02X', $r, $g, $b );
	}

	// phpcs:enable Generic.Formatting.MultipleStatementAlignment,WordPress.Arrays.MultipleStatementAlignment,WordPress.PHP.YodaConditions
}
