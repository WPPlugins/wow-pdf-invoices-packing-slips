<?php // phpcs:ignore -- PDF template markup is rendered directly by the PDF engine and intentionally keeps trusted HTML fragments, inline styles, and barcode codes unescaped.

namespace WINV\Includes\Templates\Raw;

use WINV\Includes\Templates\BaseTemplate;
use WINV\Includes\Templates\CssHelper;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * Template
 */
class Cn1 extends BaseTemplate {

	/**
	 * Echo html
	 *
	 * @inheritDoc
	 */
	public function echo_html() {
		$prepared               = is_array( $this->prepared_data ) ? $this->prepared_data : array();
		$css                    = CssHelper::from_prepared_data( $prepared );
		$address_columns        = is_array( $prepared['address_columns'] ?? null ) ? $prepared['address_columns'] : array();
		$customer_note          = (string) ( $prepared['customer_note'] ?? '' );
		$flags                  = is_array( $prepared['flags'] ?? null ) ? $prepared['flags'] : array();
		$footer_html            = (string) ( $prepared['footer_html'] ?? '' );
		$items                  = is_array( $prepared['items'] ?? null ) ? $prepared['items'] : array();
		$free_line_items        = is_array( $prepared['freeLineItems'] ?? null ) ? $prepared['freeLineItems'] : array();
		$labels                 = is_array( $prepared['labels'] ?? null ) ? $prepared['labels'] : array();
		$meta_rows              = is_array( $prepared['meta_rows'] ?? null ) ? $prepared['meta_rows'] : array();
		$order_note_label       = (string) ( $labels['orderNoteLabel'] ?? esc_html__( 'Order Note', 'wow-pdf-invoices-packing-slips' ) );
		$product_columns        = is_array( $prepared['product_columns'] ?? null ) ? $prepared['product_columns'] : array();
		$store_profile          = is_array( $prepared['store_profile'] ?? null ) ? $prepared['store_profile'] : array();
		$terms_conditions_label = (string) ( $labels['termsConditionsLabel'] ?? esc_html__( 'Terms & Conditions', 'wow-pdf-invoices-packing-slips' ) );
		$terms_html             = (string) ( $prepared['terms_html'] ?? '' );
		$totals                 = is_array( $prepared['totals'] ?? null ) ? $prepared['totals'] : array();

		$font_sizes = array(
			'h1'         => 23.25,
			'h2'         => 10.5,
			'h3'         => 9.75,
			'body'       => 9,
			'body-small' => 8.25,
			'body-tiny'  => 7.5,
		);

		$billing_column  = isset( $address_columns[0] ) ? $address_columns[0] : null;
		$shipping_column = isset( $address_columns[1] ) ? $address_columns[1] : null;

		if ( null === $billing_column && null !== $shipping_column ) {
			$billing_column  = $shipping_column;
			$shipping_column = null;
		}

		?>
		<head>
			<?php // Inline styles are required here because this template is rendered only by the PDF engine and is not served through the normal browser stylesheet pipeline. ?>
			<style>
				@page {
					size: auto;
					margin: <?php $css->e( $css->page_margin( '8.5mm', '8.5mm', '8.5mm', '8.5mm' ) ); ?>;
					footer: html_myFooter1;
				}

				<?php $css->output_text_align_classes(); ?>

				<?php $css->output_font_size_classes( $font_sizes ); ?>
			</style>
		</head>

		<body class="fs-body" style="
			font-family: 'DejaVu Sans', sans-serif;
			line-height: 1.45;
			color: #222222;
		">
			<?php do_action( 'winv_invoice_body_open', $this ); ?>

			<htmlpagefooter name="myFooter1">
				<div style="width:100%;color:#555555;" class="fs-body-small">
					<?php echo $footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</htmlpagefooter>

			<table style="position: relative; z-index: 1; width: 100%; border-collapse: collapse;">
				<tr>
					<td style="width: 58%; vertical-align: top; padding-right: 24px;">
						<table style="width: 100%; border-collapse: collapse;">
							<?php if ( ! empty( $flags['enableLogo'] ) && '' !== (string) ( $prepared['logo_url'] ?? '' ) ) : ?>
								<tr>
									<td style="padding-bottom: 16px; vertical-align: top;">
										<img src="<?php echo esc_url( (string) $prepared['logo_url'] ); ?>" alt="" style="width: <?php echo esc_attr( (int) ( $prepared['logo_size'] ?? 10 ) ); ?>mm; height: auto;" />
									</td>
								</tr>
							<?php endif; ?>
							<tr>
								<td style="vertical-align: top;">
									<table style="width: 100%; border-collapse: collapse;">
										<?php foreach ( $store_profile as $profile_row ) : ?>
											<tr>
												<td style="padding: 0 0 <?php echo 'name' === $profile_row['type'] ? '6' : '4'; ?>px 0; <?php echo 'name' === $profile_row['type'] ? 'font-weight: bold; color: #191919;' : 'color: #737373;'; ?>" class="<?php echo 'name' === $profile_row['type'] ? 'fs-h2' : 'fs-body-small'; ?>">
													<?php if ( 'html' === $profile_row['type'] ) : ?>
														<?php echo $profile_row['value']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													<?php else : ?>
														<?php echo esc_html( (string) $profile_row['value'] ); ?>
													<?php endif; ?>
												</td>
											</tr>
										<?php endforeach; ?>
									</table>
								</td>
							</tr>
						</table>
					</td>
					<td style="width: 42%; vertical-align: top;" class="winv-right">
						<table style="width: 100%; border-collapse: collapse;">
							<tr>
								<td style="padding-bottom: 11px; font-weight: bold; line-height: 1; color: #242424;" class="winv-right fs-h1">
									<?php echo esc_html( (string) ( $prepared['header_text'] ?? '' ) ); ?>
								</td>
							</tr>
						</table>
					</td>
				</tr>
			</table>

			<div style="height: 24px;"></div>

			<table style="position: relative; z-index: 1; vertical-align: top; width: 100%; border-collapse: collapse;">
				<tr>
					<td style="width: 33.33%; vertical-align: top; padding-right: 16px;">
						<?php if ( null !== $billing_column ) : ?>
							<table style="width: 100%; border-collapse: collapse;">
								<?php if ( '' !== trim( (string) ( $billing_column['title'] ?? '' ) ) ) : ?>
								<tr>
									<td style="padding-bottom: 8px; color: #767676;" class="fs-body-small">
										<?php echo esc_html( (string) ( $billing_column['title'] ?? '' ) ); ?>
									</td>
								</tr>
								<?php endif; ?>
								<?php if ( '' !== trim( (string) ( $billing_column['name'] ?? '' ) ) ) : ?>
									<tr>
										<td style="padding-bottom: 9px; color: #1f1f1f;" class="fs-h3">
											<?php echo esc_html( (string) $billing_column['name'] ); ?>
										</td>
									</tr>
								<?php endif; ?>
								<?php foreach ( (array) ( $billing_column['rows'] ?? array() ) as $row ) : ?>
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
						<?php endif; ?>
					</td>

					<td style="width: 33.33%; vertical-align: top; padding-right: 12px;">
						<?php if ( null !== $shipping_column ) : ?>
							<table style="width: 100%; border-collapse: collapse;">
								<?php if ( '' !== trim( (string) ( $shipping_column['title'] ?? '' ) ) ) : ?>
								<tr>
									<td style="padding-bottom: 8px; color: #767676;" class="fs-body-small">
										<?php echo esc_html( (string) ( $shipping_column['title'] ?? '' ) ); ?>
									</td>
								</tr>
								<?php endif; ?>
								<?php if ( '' !== trim( (string) ( $shipping_column['name'] ?? '' ) ) ) : ?>
									<tr>
										<td style="padding-bottom: 9px; color: #1f1f1f;" class="fs-h3">
											<?php echo esc_html( (string) $shipping_column['name'] ); ?>
										</td>
									</tr>
								<?php endif; ?>
								<?php foreach ( (array) ( $shipping_column['rows'] ?? array() ) as $row ) : ?>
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
						<?php endif; ?>
					</td>

					<td style="width: 33.33%; vertical-align: top;">
						<table style="width: 100%; border-collapse: collapse;">
							<?php foreach ( $meta_rows as $row ) : ?>
								<tr>
									<td style="padding-bottom: 5px; vertical-align: top; color: #222222; width: 44%;" class="fs-body-small">
										<?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?>
									</td>
									<td style="padding-bottom: 5px; vertical-align: top; color: #222222; width: 8%;" class="winv-center fs-body-small">:</td>
									<td style="padding-bottom: 5px; vertical-align: top; color: #757575;" class="fs-body-small">
										<?php echo esc_html( (string) ( $row['value'] ?? '' ) ); ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</table>
					</td>
				</tr>
			</table>

			<div style="height: 24px;"></div>

			<table style="position: relative; z-index: 1; width: 100%; border-collapse: collapse;">
				<thead>
					<tr style="vertical-align: top;" class="winv-left">
						<?php foreach ( $product_columns as $column ) : ?>
							<th style="
								width: <?php echo esc_attr( (string) ( $column['width'] ?? '' ) ); ?>;
								padding: 0 4px 11px 4px;
								vertical-align: middle;
								font-weight: normal;
								color: #2a2a2a;
								line-height: 1;
								border-bottom: 1px solid #d7d7d7;
								<?php echo 'description' === ( $column['key'] ?? '' ) ? 'padding-left: 0;' : ''; ?>
								<?php echo 'total' === ( $column['key'] ?? '' ) ? 'padding-right: 0;' : ''; ?>
								<?php echo 'taxAmount' === ( $column['key'] ?? '' ) ? 'text-wrap-mode: nowrap;' : ''; ?>
							" class="winv-left fs-body-small">
								<?php echo esc_html( (string) ( $column['label'] ?? '' ) ); ?>
							</th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php
					$all_items = $items;
					if ( ! empty( $flags['enableFreeLineItems'] ) && ! empty( $free_line_items ) ) {
						$all_items = array_merge( $items, $free_line_items );
					}
					?>
					<?php if ( ! empty( $all_items ) ) : ?>
						<?php foreach ( $all_items as $item ) : ?>
							<tr style="vertical-align: top;">
								<?php foreach ( $product_columns as $column ) : ?>
									<td style="
										padding: 11px 4px;
										vertical-align: middle;
										color: #555555;
										line-height: 1.2;
										border-bottom: 1px solid #dddddd;
										<?php echo 'description' === ( $column['key'] ?? '' ) ? 'padding-left: 0;' : ''; ?>
										<?php echo 'total' === ( $column['key'] ?? '' ) ? 'padding-right: 0;' : ''; ?>
										<?php echo 'taxAmount' === ( $column['key'] ?? '' ) ? 'white-space: nowrap;' : ''; ?>
									" class="fs-body-small">
										<?php if ( 'image' === ( $column['key'] ?? '' ) ) : ?>
											<?php if ( '' !== (string) ( $item['image_url'] ?? '' ) ) : ?>
												<img src="<?php echo esc_url( (string) $item['image_url'] ); ?>" alt="" style="display: block; width: 24px; height: 24px; object-fit: cover;" />
											<?php else : ?>
												<div style="display: inline-block; width: 24px; height: 24px; line-height: 24px; background: #e0e0e0; color: #555555;" class="winv-center fs-body-tiny">P</div>
											<?php endif; ?>
										<?php elseif ( 'description' === ( $column['key'] ?? '' ) ) : ?>
											<table style="width: 100%; border-collapse: collapse; line-height: 1.2;">
												<tr>
													<td style="padding: 0 0 5px 0; color: #2a2a2a; line-height: 1.2;" class="fs-body-small">
														<?php echo esc_html( (string) ( $item['name'] ?? '' ) ); ?>
													</td>
												</tr>
												<?php if ( '' !== trim( (string) ( $item['variation'] ?? '' ) ) ) : ?>
													<tr>
														<td style="padding: 0 0 4px 0; color: #6f6f6f; line-height: 1.2;" class="fs-body-small">
															<?php echo esc_html( (string) $item['variation'] ); ?>
														</td>
													</tr>
												<?php endif; ?>
												<?php if ( ! empty( $item['product_meta'] ) ) : ?>
													<?php foreach ( (array) $item['product_meta'] as $meta_row ) : ?>
														<tr>
															<td style="padding: 0 0 4px 0; color: #6f6f6f; line-height: 1.2;" class="fs-body-tiny">
																<?php if ( '' !== trim( (string) ( $meta_row['label'] ?? '' ) ) ) : ?>
																	<span style="color: #4a4a4a;"><?php echo esc_html( (string) $meta_row['label'] ); ?>:</span>
																	<?php echo ' '; ?>
																<?php endif; ?>
																<?php echo esc_html( (string) ( $meta_row['value'] ?? '' ) ); ?>
															</td>
														</tr>
													<?php endforeach; ?>
												<?php endif; ?>
											</table>
										<?php elseif ( 'sku' === ( $column['key'] ?? '' ) ) : ?>
											<?php echo esc_html( (string) ( $item['sku'] ?? '' ) ); ?>
										<?php elseif ( 'amount' === ( $column['key'] ?? '' ) ) : ?>
											<?php echo $item['amount'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php elseif ( 'discount' === ( $column['key'] ?? '' ) ) : ?>
											<?php echo esc_html( (string) ( $item['discount_percent'] ?? '' ) ); ?>
										<?php elseif ( 'afterDiscount' === ( $column['key'] ?? '' ) ) : ?>
											<?php echo $item['after_discount'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php elseif ( 'qty' === ( $column['key'] ?? '' ) ) : ?>
											<?php echo esc_html( (string) ( $item['qty_display'] ?? '' ) ); ?>
										<?php elseif ( 'tax' === ( $column['key'] ?? '' ) && Flags::is_pro_or_previewing() ) : ?>
											<?php echo esc_html( (string) ( $item['tax_percent'] ?? '' ) ); ?>
										<?php elseif ( 'taxAmount' === ( $column['key'] ?? '' ) && Flags::is_pro_or_previewing() ) : ?>
											<?php echo esc_html( (string) ( $item['tax_amount'] ?? '' ) ); ?>
										<?php else : ?>
											<?php echo $item['total'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php endif; ?>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr>
							<td colspan="<?php echo esc_attr( (string) count( $product_columns ) ); ?>" style="padding: 16px 0; border-bottom: 1px solid #dddddd;">&nbsp;</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<div style="height: 24px;"></div>

			<table style="position: relative; z-index: 1; vertical-align: top; width: 100%; border-collapse: collapse;">
				<tr>
					<td style="width: 64%; vertical-align: top; padding-right: 4%;">
						<table style="width: 100%; border-collapse: collapse;">
							<?php if ( ! empty( $flags['enableOrderNote'] ) && '' !== trim( $customer_note ) ) : ?>
								<tr>
									<td style="padding-bottom: 10px;">
										<table style="width: 100%; border-collapse: collapse;">
											<?php if ( ! empty( $order_note_label ) ) : ?>
											<tr>
												<td style="padding-bottom: 4px; font-weight: bold; color: #2a2a2a;" class="fs-body-small">
													<?php echo esc_html( $order_note_label ) . ':'; ?>
												</td>
											</tr>
											<?php endif; ?>
											<tr>
												<td style="color: #686868;" class="fs-body-small">
													<?php echo nl2br( esc_html( $customer_note ) ); ?>
												</td>
											</tr>
										</table>
									</td>
								</tr>
							<?php endif; ?>

							<?php if ( ! empty( $flags['enableTermsConditionsNote'] ) && '' !== trim( wp_strip_all_tags( $terms_html ) ) ) : ?>
								<tr>
									<td>
										<table style="width: 100%; border-collapse: collapse;">
											<?php if ( ! empty( $terms_conditions_label ) ) : ?>
											<tr>
												<td style="padding-bottom: 4px; color: #2a2a2a;" class="fs-body-small">
													<?php echo esc_html( $terms_conditions_label ) . ':'; ?>
												</td>
											</tr>
											<?php endif; ?>
											<tr>
												<td style="color: #686868;" class="fs-body-small">
													<?php echo $terms_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												</td>
											</tr>
										</table>
									</td>
								</tr>
							<?php endif; ?>
						</table>
					</td>
					<td style="width: 36%; vertical-align: top;">
						<table style="width: 100%; border-collapse: collapse;">
							<?php foreach ( $totals as $row ) : ?>
								<tr>
									<td style="width: 44%; padding-bottom: 6px; color: #2f2f2f; vertical-align: top;" class="fs-body-small">
										<?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?>
									</td>
									<td style="width: 8%; padding-bottom: 6px; color: #2f2f2f; vertical-align: top;" class="winv-center fs-body-small">:</td>
									<td style="padding-bottom: 6px; color: #242424; vertical-align: top;" class="winv-right fs-body-small">
										<?php echo $row['value'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</table>
					</td>
				</tr>
			</table>
		</body>
		<?php
	}
}
