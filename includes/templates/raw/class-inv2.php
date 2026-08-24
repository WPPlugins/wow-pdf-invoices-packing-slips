<?php // phpcs:ignore -- PDF template markup is rendered directly by the PDF engine and intentionally keeps trusted HTML fragments, inline styles, and barcode codes unescaped.

namespace WINV\Includes\Templates\Raw;

use WINV\Includes\Makers\QrCode as QrCodeMaker;
use WINV\Includes\Templates\BaseTemplate;
use WINV\Includes\Templates\CssHelper;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * Template
 */
class Inv2 extends BaseTemplate {
	/**
	 * Echo html
	 *
	 * @inheritDoc
	 */
	public function echo_html() {
		$prepared = is_array( $this->prepared_data ) ? $this->prepared_data : array();
		$css      = CssHelper::from_prepared_data( $prepared );

		$address_columns        = is_array( $prepared['address_columns'] ?? null ) ? $prepared['address_columns'] : array();
		$barcode_code           = (string) ( $prepared['barcode_code'] ?? '' );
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
		$store_profile          = is_array( $prepared['store_profile'] ?? null ) ? $prepared['store_profile'] : array();
		$terms_conditions_label = (string) ( $labels['termsConditionsLabel'] ?? esc_html__( 'Terms & Conditions', 'wow-pdf-invoices-packing-slips' ) );
		$terms_html             = (string) ( $prepared['terms_html'] ?? '' );
		$totals                 = is_array( $prepared['totals'] ?? null ) ? $prepared['totals'] : array();

		$qr_code_html = '';
		if ( ! empty( $flags['enableOrderQRCode'] ) ) {
			$qr_code_html = QrCodeMaker::generate(
				$this->data,
				array(
					'order_id' => (int) $this->order->get_id(),
					'doc_type' => 'inv',
				)
			);
		}

		$store_profile_main = array();
		$store_additional   = '';

		foreach ( $store_profile as $profile_row ) {
			$profile_type  = (string) ( $profile_row['type'] ?? '' );
			$profile_value = $profile_row['value'] ?? '';

			if ( 'html' === $profile_type && '' !== trim( wp_strip_all_tags( (string) $profile_value ) ) ) {
				$store_additional = (string) $profile_value;
				continue;
			}

			$store_profile_main[] = $profile_row;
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
					margin: <?php $css->e( $css->page_margin( '5.2mm', '6.35mm', '5.2mm', '6.35mm' ) ); ?>;
					footer: html_myFooter1;
				}

				.winv-header-main-col {
					width: 58%;
					vertical-align: top;
					<?php $css->e( $css->padding_end( '16px' ) ); ?>
				}

				.winv-header-side-table {
					width: 100%;
					border-collapse: collapse;
					<?php $css->e( $css->margin_start( 'auto' ) ); ?>
				}

				.winv-meta-section .winv-meta-section--col {
					width: 33.33%;
					vertical-align: top;
					padding-right: 16px;
				}

				.winv-meta-section .winv-meta-section--col-last {
					padding-right: 0px;
				}

				.winv-notes-col {
					width: 64%;
					vertical-align: top;
					<?php $css->e( $css->padding_end( '4%' ) ); ?>
				}

				<?php $css->output_text_align_classes(); ?>

				<?php $css->output_font_size_classes( $font_sizes ); ?>
			</style>
		</head>

		<body class="fs-body" style="font-family: 'DejaVu Sans', sans-serif; line-height: 1.45; color: #222222; background: #ffffff;">
			<?php do_action( 'winv_invoice_body_open', $this ); ?>

			<htmlpagefooter name="myFooter1">
				<div style="width: 100%; padding-top: 20px; color: #555555;" class="fs-body-small">
					<?php echo $footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</htmlpagefooter>

			<div style="background: #f6f6f6; padding: 12px; ">
				<table style="width: 100%; border-collapse: collapse;">
					<tr>
						<td class="winv-header-main-col">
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
											<?php foreach ( $store_profile_main as $profile_row ) : ?>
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
						<td style="width: 42%; vertical-align: top;" class="winv-right">
							<table class="winv-header-side-table">
								<tr>
									<td style="padding-bottom: 11px; font-weight: bold; line-height: 1; color: #242424;" class="winv-right fs-h1">
										<?php echo esc_html( $header_text ); ?>
									</td>
								</tr>
								<?php if ( ! empty( $flags['enableBarCode'] ) && '' !== $barcode_code ) : ?>
									<tr>
										<td style="padding-bottom: 16px;" class="winv-right">
											<barcode
												code="<?php echo $barcode_code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
												text="0"
												size="0.8"
												height="0.5"
											/>
										</td>
									</tr>
								<?php endif; ?>
								<?php if ( '' !== $store_additional ) : ?>
									<tr>
										<td style="max-width: 200px; padding-top: 16px; border-top: 1px solid #cccccc; color: #737373;" class="winv-right fs-body-small">
											<?php echo $store_additional; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										</td>
									</tr>
								<?php endif; ?>
							</table>
						</td>
					</tr>
				</table>
			</div>

			<div style="height: 24px;"></div>

			<table style="width: 100%; border-collapse: collapse; ">
				<tr class="winv-meta-section">
					<?php for ( $column_index = 0; $column_index < 2; $column_index++ ) : ?>
						<td 
						class="
							<?php
								$css->e(
									$css->cx(
										'winv-meta-section--col',
										array(
											'winv-meta-section--col-last' => 0 === $column_index && $css->is_rtl(),
										)
									)
								);
							?>
						">
							<?php if ( isset( $address_columns[ $column_index ] ) && ! empty( $address_columns[ $column_index ]['rows'] ) ) : ?>
								<?php $address_card = $address_columns[ $column_index ]; ?>
								<table style="width: 100%; border-collapse: collapse; border: 1px solid #cccccc;">
									<?php if ( '' !== trim( (string) ( $address_card['title'] ?? '' ) ) ) : ?>
									<tr>
										<td style="padding: 6px 8px; color: #767676; border-bottom: 1px solid #cccccc;" class="fs-body-small">
											<?php echo esc_html( (string) ( $address_card['title'] ?? '' ) ); ?>
										</td>
									</tr>
									<?php endif; ?>
									<?php if ( '' !== trim( (string) ( $address_card['name'] ?? '' ) ) ) : ?>
										<tr>
											<td style="padding: 8px 8px 9px 8px; font-weight: bold; color: #1f1f1f;" class="fs-h3">
												<?php echo esc_html( (string) $address_card['name'] ); ?>
											</td>
										</tr>
									<?php endif; ?>
									<?php foreach ( (array) ( $address_card['rows'] ?? array() ) as $row ) : ?>
										<tr>
											<td style="padding: 0 8px 4px 8px; color: #6b6b6b;" class="fs-body-small">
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
					<?php endfor; ?>

					<td
						class="
							<?php
								$css->e(
									$css->cx(
										'winv-meta-section--col',
										array(
											'winv-meta-section--col-last' => ! $css->is_rtl(),
										)
									)
								);
							?>
						"
					>
						<table style="width: 100%; border-collapse: collapse; border: 1px solid #cccccc;">
							<?php if ( ! empty( $meta_rows ) ) : ?>
								<?php foreach ( $meta_rows as $row ) : ?>
									<?php $row_label = 'payment_method' === ( $row['key'] ?? '' ) ? $payment_method_label : (string) ( $row['label'] ?? '' ); ?>
									<tr>
										<td style="padding: 3px 8px; vertical-align: top; color: #222222; border-bottom: 1px solid #cccccc; width: 44%;" class="fs-body-small">
											<?php echo esc_html( $row_label ); ?>
										</td>
										<td style="padding: 3px 8px; vertical-align: top; color: #222222; border-bottom: 1px solid #cccccc; width: 8%;" class="winv-center fs-body-small">:</td>
										<td style="padding: 3px 8px; vertical-align: top; color: #757575; border-bottom: 1px solid #cccccc;" class="fs-body-small">
											<?php echo esc_html( (string) ( $row['value'] ?? '' ) ); ?>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php else : ?>
								<tr>
									<td colspan="3" style="padding: 12px 8px; border-bottom: 1px solid #cccccc;">&nbsp;</td>
								</tr>
							<?php endif; ?>
						</table>
					</td>
				</tr>
			</table>

			<div style="height: 24px;"></div>

			<div style=" border: 1px solid #cccccc; width:100%;">
				<table style="width: 100%; border-collapse: collapse;">
					<thead>
						<tr style="vertical-align: top;" class="winv-left">
							<?php foreach ( $product_columns as $column ) : ?>
								<th style="width: <?php echo esc_attr( (string) ( $column['width'] ?? '' ) ); ?>; padding: 11px 12px; vertical-align: middle; font-weight: normal; color: #2a2a2a; line-height: 1;  border-bottom: 1px solid #d7d7d7; <?php echo 'taxAmount' === ( $column['key'] ?? '' ) ? 'text-wrap-mode: nowrap;' : ''; ?>" class="winv-left fs-body-small">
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
							<?php foreach ( $all_items as $item_index => $item ) : ?>
								<tr style="vertical-align: top;">
									<?php foreach ( $product_columns as $column ) : ?>
										<?php $column_key = (string) ( $column['key'] ?? '' ); ?>
										<td 
											style="
												padding: 11px 12px; 
												vertical-align: middle; 
												color: #555555; 
												line-height: 1;
												<?php echo $item_index + 1 < count( $all_items ) ? 'border-bottom: 1px solid #dddddd;' : ''; ?>
											<?php echo 'taxAmount' === $column_key ? 'white-space: nowrap;' : ''; ?>
											"
											class="fs-body-small"
										>
											<?php if ( 'image' === $column_key ) : ?>
												<?php if ( '' !== (string) ( $item['image_url'] ?? '' ) ) : ?>
													<img src="<?php echo esc_url( (string) $item['image_url'] ); ?>" alt="" style="display: block; width: 24px; height: 24px; border-radius: 2px; object-fit: cover; margin: 0 auto;" />
												<?php else : ?>
													<div style="display: inline-block; width: 24px; height: 24px; line-height: 24px; border-radius: 2px; background: #e0e0e0; color: #555555;" class="winv-center fs-body-tiny">P</div>
												<?php endif; ?>
											<?php elseif ( 'description' === $column_key ) : ?>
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
													<?php if ( ! empty( $item['product_meta'] ) ) : ?>
														<?php foreach ( (array) $item['product_meta'] as $meta_row ) : ?>
															<tr>
																<td style="padding: 0 0 3px 0; color: #6f6f6f; line-height: 1.4;" class="fs-body-tiny">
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
											<?php elseif ( 'sku' === $column_key ) : ?>
												<?php echo esc_html( (string) ( $item['sku'] ?? '' ) ); ?>
											<?php elseif ( 'amount' === $column_key ) : ?>
												<?php echo $item['amount']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<?php elseif ( 'discount' === $column_key ) : ?>
												<?php echo esc_html( (string) ( $item['discount_percent'] ?? '' ) ); ?>
											<?php elseif ( 'afterDiscount' === $column_key ) : ?>
												<?php echo $item['after_discount']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<?php elseif ( 'depositAmount' === $column_key ) : ?>
												<?php echo $item['deposit_amount'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<?php elseif ( 'qty' === $column_key ) : ?>
												<?php echo esc_html( (string) ( $item['qty_display'] ?? '' ) ); ?>
											<?php elseif ( 'tax' === $column_key && Flags::is_pro_or_previewing() ) : ?>
												<?php echo esc_html( (string) ( $item['tax_percent'] ?? '' ) ); ?>
											<?php elseif ( 'taxAmount' === $column_key && Flags::is_pro_or_previewing() ) : ?>
												<?php echo esc_html( (string) ( $item['tax_amount'] ?? '' ) ); ?>
											<?php else : ?>
												<?php echo $item['total']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<?php endif; ?>
										</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						<?php else : ?>
							<tr>
								<td colspan="<?php echo esc_attr( (string) count( $product_columns ) ); ?>" style="padding: 16px 12px; border-bottom: 1px solid #dddddd;">&nbsp;</td>
							</tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<div style="height: 24px;"></div>

			<table style="width: 100%; border-collapse: collapse;">
				<tr>
					<td class="winv-notes-col">
						<div style="border: 1px solid #dddddd; padding: 16px;">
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
										<td style="<?php echo '' !== $qr_code_html ? 'padding-bottom: 8px; border-bottom: 1px solid #dddddd;' : 'padding-bottom: 0px'; ?>">
											<table style="width: 100%; border-collapse: collapse;">
												<?php if ( ! empty( $terms_conditions_label ) ) : ?>
												<tr>
													<td style="padding-bottom: 4px; font-weight: bold; color: #2a2a2a;" class="fs-body-small">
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

								<?php if ( '' !== $qr_code_html ) : ?>
									<tr>
										<td style="padding-top: 8px;">
											<table style="border-collapse: collapse;">
												<tr>
													<td style="vertical-align: top;">
														<?php echo $qr_code_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													</td>
												</tr>
											</table>
										</td>
									</tr>
								<?php endif; ?>
							</table>
						</div>
					</td>
					<td style="width: 36%; vertical-align: top;">
						<table style="width: 100%; border-collapse: collapse; border: 1px solid #dddddd;">
							<?php foreach ( $totals as $row ) : ?>
								<?php $is_total = 'total' === ( $row['key'] ?? '' ); ?>
								<tr>
									<td style="width: 44%; padding: 6px 12px; border-bottom: 1px solid #dddddd; color: #2f2f2f; vertical-align: top; <?php echo $is_total ? 'font-weight: 600; background: #f0f0f0;' : 'font-weight: normal;'; ?>" class="fs-body-small">
										<?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?>
									</td>
									<td style="padding: 6px 12px; border-bottom: 1px solid #dddddd; color: #242424; vertical-align: top; <?php echo $is_total ? 'font-weight: 600; background: #f0f0f0;' : 'font-weight: normal;'; ?>" class="winv-right fs-body-small">
										<?php echo $row['value']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
}