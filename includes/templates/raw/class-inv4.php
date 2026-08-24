<?php // phpcs:ignore -- PDF template markup is rendered directly by the PDF engine and intentionally keeps trusted HTML fragments, inline styles, and barcode codes unescaped.

namespace WINV\Includes\Templates\Raw;

use WINV\Includes\Makers\QrCode as QrCodeMaker;
use WINV\Includes\Templates\BaseTemplate;
use WINV\Includes\Templates\CssHelper;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * Invoice template 4.
 */
class Inv4 extends BaseTemplate {

	/**
	 * Echo html.
	 *
	 * @inheritDoc
	 */
	public function echo_html() {
		$prepared               = is_array( $this->prepared_data ) ? $this->prepared_data : array();
		$css                    = CssHelper::from_prepared_data( $prepared );
		$address_columns        = is_array( $prepared['address_columns'] ?? null ) ? $prepared['address_columns'] : array();
		$barcode_code           = (string) ( $prepared['barcode_code'] ?? '' );
		$brand_color            = $this->get_brand_color();
		$brand_alpha            = $this->get_brand_alpha( $brand_color );
		$customer_note          = (string) ( $prepared['customer_note'] ?? '' );
		$flags                  = is_array( $prepared['flags'] ?? null ) ? $prepared['flags'] : array();
		$footer_html            = (string) ( $prepared['footer_html'] ?? '' );
		$header_text            = (string) ( $prepared['header_text'] ?? '' );
		$items                  = is_array( $prepared['items'] ?? null ) ? $prepared['items'] : array();
		$free_line_items        = is_array( $prepared['freeLineItems'] ?? null ) ? $prepared['freeLineItems'] : array();
		$labels                 = is_array( $prepared['labels'] ?? null ) ? $prepared['labels'] : array();
		$logo_size              = (int) ( $prepared['logo_size'] ?? 10 );
		$logo_url               = (string) ( $prepared['logo_url'] ?? '' );
		$meta_rows              = is_array( $prepared['meta_rows'] ?? null ) ? $prepared['meta_rows'] : array();
		$order_note_label       = (string) ( $labels['orderNoteLabel'] ?? esc_html__( 'Order Note', 'wow-pdf-invoices-packing-slips' ) );
		$payment_method_label   = (string) ( $labels['paymentMethodLabel'] ?? esc_html__( 'Payment Method', 'wow-pdf-invoices-packing-slips' ) );
		$product_columns        = is_array( $prepared['product_columns'] ?? null ) ? $prepared['product_columns'] : array();
		$qr_code_html           = '';
		$store_profile          = is_array( $prepared['store_profile'] ?? null ) ? $prepared['store_profile'] : array();
		$terms_conditions_label = (string) ( $labels['termsConditionsLabel'] ?? esc_html__( 'Terms & Conditions', 'wow-pdf-invoices-packing-slips' ) );
		$terms_html             = (string) ( $prepared['terms_html'] ?? '' );
		$totals                 = is_array( $prepared['totals'] ?? null ) ? $prepared['totals'] : array();

		if ( ! empty( $flags['enableOrderQRCode'] ) ) {
			$qr_code_html = QrCodeMaker::generate(
				$this->data,
				array(
					'order_id' => (int) $this->order->get_id(),
					'doc_type' => 'inv',
				)
			);
		}

		$all_items = $items;
		if ( ! empty( $flags['enableFreeLineItems'] ) && ! empty( $free_line_items ) ) {
			$all_items = array_merge( $items, $free_line_items );
		}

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
					footer: html_myFooter1;
				}

				.winv-notes-col {
					width: 64%;
					vertical-align: top;
					<?php $css->e( $css->padding_end( '26px' ) ); ?>
				}

				<?php $css->output_text_align_classes(); ?>

				<?php $css->output_font_size_classes( $font_sizes ); ?>
			</style>
		</head>

		<body class="fs-body" style="font-family: 'DejaVu Sans', sans-serif; line-height: 1.45; color: #222222; background: #ffffff;">
			<?php do_action( 'winv_invoice_body_open', $this ); ?>

			<htmlpagefooter name="myFooter1">
				<div style="width: 100%; color: #555555;" class="fs-body-small">
					<?php echo $footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</htmlpagefooter>

			<table style="position: relative; z-index: 1; width: 100%; border-collapse: collapse;">
				<tr>
					<td style="width: 59%; vertical-align: top; padding: 16px; background: <?php echo esc_attr( $brand_alpha ); ?>;">
						<table style="width: 100%; border-collapse: collapse;">
							<?php if ( ! empty( $flags['enableLogo'] ) && '' !== $logo_url ) : ?>
								<tr>
									<td style="padding-bottom: 16px; vertical-align: top;">
										<img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="width: <?php echo esc_attr( $logo_size ); ?>mm; height: auto;" />
									</td>
								</tr>
							<?php endif; ?>
							<tr>
								<td style="vertical-align: top;">
									<table style="width: 100%; border-collapse: collapse;">
										<?php foreach ( $store_profile as $profile_row ) : ?>
											<?php $profile_type = (string) ( $profile_row['type'] ?? '' ); ?>
											<tr>
												<td style="padding: 0 0 <?php echo 'name' === $profile_type ? '6' : '4'; ?>px 0; <?php echo 'name' === $profile_type ? 'font-weight: bold; color: #191919;' : 'color: #737373;'; ?>" class="<?php echo 'name' === $profile_type ? 'fs-h2' : 'fs-body-small'; ?>">
													<?php if ( 'html' === $profile_type ) : ?>
														<?php echo $profile_row['value']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													<?php else : ?>
														<?php echo esc_html( (string) ( $profile_row['value'] ?? '' ) ); ?>
													<?php endif; ?>
												</td>
											</tr>
										<?php endforeach; ?>
									</table>
								</td>
							</tr>
						</table>
					</td>
					<td style="width: 2%;"></td>
					<td style="width: 39%; vertical-align: top; padding: 16px; text-align: center; background: <?php echo esc_attr( $brand_color ); ?>;">
						<table style="width: 100%; border-collapse: collapse;">
							<tr>
								<td style="padding-bottom: 11px; text-align: center; font-weight: bold; line-height: 1; color: #ffffff;" class="fs-h1">
									<?php echo esc_html( $header_text ); ?>
								</td>
							</tr>
							<?php if ( ! empty( $flags['enableBarCode'] ) && '' !== $barcode_code ) : ?>
								<tr>
									<td style="padding-bottom: 12px; text-align: center;">
										<barcode
											code="<?php echo $barcode_code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
											text="0"
											size="0.8"
											height="0.5"
										/>
									</td>
								</tr>
							<?php endif; ?>
							<?php foreach ( $meta_rows as $row ) : ?>
								<?php $row_label = 'payment_method' === ( $row['key'] ?? '' ) ? $payment_method_label : (string) ( $row['label'] ?? '' ); ?>
								<tr>
									<td style="padding: 0;">
										<table style="width: 100%; border-collapse: collapse; margin-top: 3px;">
											<tr>
												<td style="width: 44%; padding-bottom: 5px; vertical-align: top; color: #ffffff;" class="winv-left fs-body-small"><?php echo esc_html( $row_label ); ?></td>
												<td style="width: 8%; padding-bottom: 5px; vertical-align: top; color: #ffffff;" class="winv-center fs-body-small"><?php echo '' !== trim( $row_label ) ? ':' : ''; ?></td>
												<td style="padding-bottom: 5px; vertical-align: top; color: #ffffff;" class="winv-right fs-body-small"><?php echo esc_html( (string) ( $row['value'] ?? '' ) ); ?></td>
											</tr>
										</table>
									</td>
								</tr>
							<?php endforeach; ?>
						</table>
					</td>
				</tr>
			</table>

			<div style="height: 16px;"></div>

			<table style="width: 100%; border-collapse: collapse;">
				<tr>
					<?php for ( $column_index = 0; $column_index < 2; $column_index++ ) : ?>
						<?php $address_card = $address_columns[ $column_index ] ?? null; ?>
						<td style="width: 49%; vertical-align: top; padding: 16px; background: <?php echo esc_attr( $brand_alpha ); ?>;">
							<?php if ( is_array( $address_card ) && ! empty( $address_card['rows'] ) ) : ?>
								<?php $this->render_address_card( $address_card ); ?>
							<?php else : ?>
								&nbsp;
							<?php endif; ?>
						</td>
						<?php if ( 0 === $column_index ) : ?>
							<td style="width: 2%;"></td>
						<?php endif; ?>
					<?php endfor; ?>
				</tr>
			</table>

			<div style="height: 24px;"></div>

			<table style="width: 100%; border-collapse: collapse;">
				<thead>
					<tr style="vertical-align: top; background: <?php echo esc_attr( $brand_color ); ?>;" class="winv-left">
						<?php foreach ( $product_columns as $column ) : ?>
							<th style="width: <?php echo esc_attr( (string) ( $column['width'] ?? '' ) ); ?>; padding: 8px; vertical-align: middle; font-weight: normal; color: #ffffff; line-height: 1; <?php echo 'taxAmount' === ( $column['key'] ?? '' ) ? 'text-wrap-mode: nowrap;' : ''; ?>" class="winv-left fs-body-small">
								<?php echo esc_html( (string) ( $column['label'] ?? '' ) ); ?>
							</th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! empty( $all_items ) ) : ?>
						<?php foreach ( $all_items as $item_index => $item ) : ?>
							<tr style="vertical-align: top; border-bottom: 1px solid #dddddd; <?php echo 0 !== $item_index % 2 ? 'background: ' . esc_attr( $brand_alpha ) . ';' : ''; ?>">
								<?php foreach ( $product_columns as $column ) : ?>
									<td style="min-width: 35px; padding: 11px 4px; vertical-align: middle; color: #555555; line-height: 1; <?php echo 'taxAmount' === ( $column['key'] ?? '' ) ? 'white-space: nowrap;' : ''; ?>" class="fs-body-small">
										<?php $this->render_item_cell( (string) ( $column['key'] ?? '' ), $item ); ?>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr>
							<td colspan="<?php echo esc_attr( (string) count( $product_columns ) ); ?>" style="padding: 16px 8px; border-bottom: 1px solid #dddddd;">&nbsp;</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<div style="height: 24px;"></div>

			<table style="width: 100%; border-collapse: collapse;">
				<tr>
					<td class="winv-notes-col">
						<table style="width: 100%; border-collapse: collapse;">
							<?php if ( '' !== $qr_code_html ) : ?>
								<tr>
									<td style="padding-bottom: 15px;">
										<?php echo $qr_code_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</td>
								</tr>
							<?php endif; ?>

							<?php if ( ! empty( $flags['enableOrderNote'] ) && '' !== trim( $customer_note ) ) : ?>
								<tr>
									<td style="padding: 12px; background: <?php echo esc_attr( $brand_alpha ); ?>;">
										<table style="width: 100%; border-collapse: collapse;">
											<?php if ( '' !== trim( $order_note_label ) ) : ?>
												<tr>
													<td style="padding-bottom: 4px; color: #2a2a2a; font-weight: bold;" class="fs-body-small"><?php echo esc_html( $order_note_label ) . ':'; ?></td>
												</tr>
											<?php endif; ?>
											<tr>
												<td style="color: #686868;" class="fs-body-small"><?php echo nl2br( esc_html( $customer_note ) ); ?></td>
											</tr>
										</table>
									</td>
								</tr>
							<?php endif; ?>

							<?php if ( ! empty( $flags['enableTermsConditionsNote'] ) && '' !== trim( wp_strip_all_tags( $terms_html ) ) ) : ?>
								<tr><td style="height: 8px;"></td></tr>
								<tr>
									<td style="padding: 12px; background: <?php echo esc_attr( $brand_alpha ); ?>;">
										<table style="width: 100%; border-collapse: collapse;">
											<?php if ( '' !== trim( $terms_conditions_label ) ) : ?>
												<tr>
													<td style="padding-bottom: 4px; color: #2a2a2a; font-weight: bold;" class="fs-body-small"><?php echo esc_html( $terms_conditions_label ) . ':'; ?></td>
												</tr>
											<?php endif; ?>
											<tr>
												<td style="color: #686868;" class="fs-body-small"><?php echo $terms_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
											</tr>
										</table>
									</td>
								</tr>
							<?php endif; ?>
						</table>
					</td>
					<td style="width: 36%; vertical-align: top;">
						<table style="width: 100%; border-collapse: collapse; border: 1px solid #d7d7d7;">
							<?php foreach ( $totals as $row_index => $row ) : ?>
								<?php
								$is_total       = 'total' === ( $row['key'] ?? '' );
								$row_background = $is_total ? $brand_color : ( 0 !== $row_index % 2 ? $brand_alpha : '' );
								$row_color      = $is_total ? '#ffffff' : '#2f2f2f';
								?>
								<tr style="<?php echo '' !== $row_background ? 'background: ' . esc_attr( $row_background ) . ';' : ''; ?>">
									<td style="width: 44%; padding: 8px; border-bottom: 1px solid #ced4da; color: <?php echo esc_attr( $row_color ); ?>; font-weight: normal; vertical-align: top;" class="fs-body-small">
										<?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?>
									</td>
									<td style="padding: 8px; border-bottom: 1px solid #ced4da; color: <?php echo esc_attr( $row_color ); ?>; vertical-align: top; <?php echo $is_total ? 'font-weight: 600;' : ''; ?>" class="winv-right fs-body-small">
										<?php echo $row['value'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</table>
					</td>
				</tr>
			</table>

			<?php $this->render_paid_unpaid_watermark(); ?>
		</body>
		<?php
	}

	/**
	 * Render an address card.
	 *
	 * @param array $card Address card data.
	 * @return void
	 */
	private function render_address_card( array $card ) {
		?>
		<table style="width: 100%; border-collapse: collapse;">
			<?php if ( '' !== trim( (string) ( $card['title'] ?? '' ) ) ) : ?>
				<tr>
					<td style="padding-bottom: 9px; color: #767676;" class="fs-h3">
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
						<?php echo esc_html( (string) ( $row['value'] ?? '' ) ); ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php
	}

	/**
	 * Render a product table cell.
	 *
	 * @param string $column_key Column key.
	 * @param array  $item Item data.
	 * @return void
	 */
	private function render_item_cell( $column_key, array $item ) {
		if ( 'image' === $column_key ) {
			if ( '' !== (string) ( $item['image_url'] ?? '' ) ) {
				?>
				<img src="<?php echo esc_url( (string) $item['image_url'] ); ?>" alt="" style="display: block; width: 24px; height: 24px; border-radius: 2px; object-fit: cover;" />
				<?php
				return;
			}
			?>
			<div style="display: inline-block; width: 24px; height: 24px; line-height: 24px; border-radius: 2px; background: #e0e0e0; color: #555555;" class="winv-center fs-body-tiny">P</div>
			<?php
			return;
		}

		if ( 'description' === $column_key ) {
			?>
			<table style="width: 100%; border-collapse: collapse; line-height: 1.2;">
				<tr>
					<td style="padding: 0 0 5px 0; color: #2a2a2a;" class="fs-body-small">
						<?php echo esc_html( (string) ( $item['name'] ?? '' ) ); ?>
					</td>
				</tr>
				<?php if ( '' !== trim( (string) ( $item['variation'] ?? '' ) ) ) : ?>
					<tr>
						<td style="padding: 0 0 5px 0; color: #6f6f6f;" class="fs-body-small">
							<?php echo esc_html( (string) $item['variation'] ); ?>
						</td>
					</tr>
				<?php endif; ?>
				<?php foreach ( (array) ( $item['product_meta'] ?? array() ) as $meta_row ) : ?>
					<tr>
						<td style="padding-top: 2px; color: #6f6f6f; line-height: 1.4;" class="fs-body-tiny">
							<?php if ( '' !== trim( (string) ( $meta_row['label'] ?? '' ) ) ) : ?>
								<span style="color: #4a4a4a;"><?php echo esc_html( (string) $meta_row['label'] ); ?>:</span>
								<?php echo ' '; ?>
							<?php endif; ?>
							<?php echo esc_html( (string) ( $meta_row['value'] ?? '' ) ); ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php
			return;
		}

		if ( 'sku' === $column_key ) {
			echo esc_html( (string) ( $item['sku'] ?? '' ) );
			return;
		}

		if ( 'amount' === $column_key ) {
			echo $item['amount'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		if ( 'discount' === $column_key ) {
			echo esc_html( (string) ( $item['discount_percent'] ?? '' ) );
			return;
		}

		if ( 'afterDiscount' === $column_key ) {
			echo $item['after_discount'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		if ( 'qty' === $column_key ) {
			echo esc_html( (string) ( $item['qty_display'] ?? '' ) );
			return;
		}

		if ( 'tax' === $column_key && Flags::is_pro_or_previewing() ) {
			echo esc_html( (string) ( $item['tax_percent'] ?? '' ) );
			return;
		}

		if ( 'taxAmount' === $column_key && Flags::is_pro_or_previewing() ) {
			echo esc_html( (string) ( $item['tax_amount'] ?? '' ) );
			return;
		}

		echo $item['total'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
}
