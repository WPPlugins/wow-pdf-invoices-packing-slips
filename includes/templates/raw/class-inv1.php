<?php // phpcs:ignore -- PDF template markup is rendered directly by the PDF engine and intentionally keeps trusted HTML fragments, inline styles, and barcode codes unescaped.

namespace WINV\Includes\Templates\Raw;

use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Makers\QrCode as QrCodeMaker;
use WINV\Includes\Templates\BaseTemplate;
use WINV\Includes\Templates\CssHelper;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * Template
 */
class Inv1 extends BaseTemplate {

	/**
	 * Echo html
	 *
	 * @inheritDoc
	 */
	public function echo_html() {
		$css                    = CssHelper::from_prepared_data( is_array( $this->prepared_data ) ? $this->prepared_data : array() );
		$prepared               = is_array( $this->prepared_data ) ? $this->prepared_data : array();
		$address_columns        = $prepared['address_columns'] ?? array();
		$barcode_code           = (string) ( $prepared['barcode_code'] ?? '' );
		$customer_note          = (string) ( $prepared['customer_note'] ?? '' );
		$flags                  = $prepared['flags'] ?? array();
		$footer_html            = (string) ( $prepared['footer_html'] ?? '' );
		$items                  = $prepared['items'] ?? array();
		$free_line_items        = $prepared['freeLineItems'] ?? array();
		$logo_size              = (int) ( $prepared['logo_size'] ?? 10 );
		$logo_url               = (string) ( $prepared['logo_url'] ?? '' );
		$labels                 = is_array( $prepared['labels'] ?? null ) ? $prepared['labels'] : array();
		$meta_rows              = $prepared['meta_rows'] ?? array();
		$order_note_label       = (string) ( $labels['orderNoteLabel'] ?? esc_html__( 'Order Note', 'wow-pdf-invoices-packing-slips' ) );
		$payment_method_label   = (string) ( $labels['paymentMethodLabel'] ?? esc_html__( 'Payment Method', 'wow-pdf-invoices-packing-slips' ) );
		$product_columns        = $prepared['product_columns'] ?? array();
		$qr_code_html           = '';
		$store_profile          = $prepared['store_profile'] ?? array();
		$terms_conditions_label = (string) ( $labels['termsConditionsLabel'] ?? esc_html__( 'Terms & Conditions', 'wow-pdf-invoices-packing-slips' ) );
		$terms_html             = (string) ( $prepared['terms_html'] ?? '' );
		$totals                 = $prepared['totals'] ?? array();

		$font_sizes = array(
			'h1'         => 23.25,
			'h2'         => 10.5,
			'h3'         => 9.75,
			'body'       => 9,
			'body-small' => 8.25,
			'body-tiny'  => 7.5,
		);

		if ( ! empty( $flags['enableOrderQRCode'] ) ) {
			$qr_code_html = QrCodeMaker::generate(
				$this->data,
				array(
					'order_id' => (int) $this->order->get_id(),
					'doc_type' => 'inv',
				)
			);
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

				.winv-muted {
					color: #6f6f6f;
				}

				.winv-header-main-col {
					width: 58%;
					vertical-align: top;
					<?php $css->e( $css->padding_end( '24px' ) ); ?>
				}

				.winv-meta-section .winv-meta-section--col {
					width: 33.33%;
					vertical-align: top;
					<?php $css->e( $css->padding_end( '16px' ) ); ?>
				}

				.winv-meta-section .winv-meta-section--col-first {
					<?php $css->e( $css->padding_end( '16px' ) ); ?>
				}

				.winv-meta-section .winv-meta-section--col-last {
					<?php $css->e( $css->padding_end( '0px' ) ); ?>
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

		<body class="fs-body" style="
			font-family: 'DejaVu Sans', sans-serif;
			line-height: 1.45;
			color: #222222;
		">
			<?php do_action( 'winv_invoice_body_open', $this ); ?>

			<htmlpagefooter name="myFooter1">
				<div style="
					width:100%;
					color:#2F2F2F;
				" class="fs-body-small">
					<?php echo $footer_html; // phpcs:ignore ?>
				</div>
			</htmlpagefooter>

			<table style=" width: 100%;border-collapse: collapse;">
				<tr>
					<td class="winv-header-main-col">
						<table style="width: 100%;border-collapse: collapse;">
							<?php if ( ! empty( $flags['enableLogo'] ) && '' !== $logo_url ) : ?>
								<tr>
									<td style="padding-bottom: 16px; vertical-align: top;">
										<img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="width: <?php echo esc_attr( $logo_size ); ?>mm; height: auto;" />
									</td>
								</tr>
							<?php endif; ?>
							<tr>
								<td style="vertical-align: top;">
									<table style="width: 100%;border-collapse: collapse;">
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
						<table style="width: 100%;border-collapse: collapse;">
							<tr>
								<td style="padding-bottom: 11px; font-weight: bold; line-height: 1; color: #242424;" class="winv-right fs-h1">
									<?php echo esc_html( $prepared['header_text'] ); ?>
								</td>
							</tr>
							<?php if ( ! empty( $flags['enableBarCode'] ) && '' !== $barcode_code ) : ?>
								<tr>
									<td class="winv-right" style="padding-top: 2px;">
										<barcode 
											code="<?php echo $barcode_code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" 
											text="0"
											size="0.8"
											height="0.5"
										/>
									</td>
								</tr>
							<?php endif; ?>
						</table>
					</td>
				</tr>
			</table>

			<div style="height: 24px;"></div>

			<table style="  vertical-align: top; width: 100%; border-collapse: collapse;">
				<tr class="winv-meta-section">
					<?php for ( $column_index = 0; $column_index < 2; $column_index++ ) : ?>
						<td 
							class="
							<?php
								$css->e(
									$css->cx(
										'winv-meta-section--col',
										array( 'winv-meta-section--col-first' => 0 === $column_index )
									)
								);
							?>
							">
							<?php if ( isset( $address_columns[ $column_index ] ) ) : ?>
								<table style="width: 100%;border-collapse: collapse;">
									<?php if ( '' !== trim( (string) ( $address_columns[ $column_index ]['title'] ?? '' ) ) ) : ?>
									<tr>
										<td style="padding-bottom: 8px; color: #767676;" class="fs-body-small">
											<?php echo esc_html( $address_columns[ $column_index ]['title'] ); ?>
										</td>
									</tr>
									<?php endif; ?>
									<?php if ( '' !== trim( (string) $address_columns[ $column_index ]['name'] ) ) : ?>
										<tr>
											<td style="padding-bottom: 9px; color: #1f1f1f; font-weight: bold;" class="fs-h3">
												<?php echo esc_html( $address_columns[ $column_index ]['name'] ); ?>
											</td>
										</tr>
									<?php endif; ?>
									<?php foreach ( $address_columns[ $column_index ]['rows'] as $row ) : ?>
										<tr>
											<td style="padding-bottom: 7px; color: #6b6b6b;" class="fs-body-small">
												<?php if ( '' !== trim( (string) ( $row['label'] ?? '' ) ) ) : ?>
													<span style="color: #2a2a2a;"><?php echo esc_html( $row['label'] ); ?>:</span>
													<?php echo ' '; ?>
												<?php endif; ?>
												<?php echo esc_html( $row['value'] ); ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</table>
							<?php endif; ?>
						</td>
					<?php endfor; ?>

					<td class="<?php $css->e( $css->cx( 'winv-meta-section--col', 'winv-meta-section--col-last' ) ); ?>">
						<table style="width: 100%;border-collapse: collapse;">
							<?php foreach ( $meta_rows as $row ) : ?>
								<?php $row_label = 'payment_method' === ( $row['key'] ?? '' ) ? $payment_method_label : (string) ( $row['label'] ?? '' ); ?>
								<tr>
									<td style="padding-bottom: 5px; vertical-align: top;  color: #222222; width: 44%;" class="fs-body-small">
										<?php echo esc_html( $row_label ); ?>
									</td>
									<td style="padding-bottom: 5px; vertical-align: top; color: #222222; width: 8%;" class="winv-center fs-body-small">:</td>
									<td style="padding-bottom: 5px; vertical-align: top; color: #757575;" class="fs-body-small">
										<?php echo esc_html( $row['value'] ); ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</table>
					</td>
				</tr>
			</table>

			<div style="height: 24px;"></div>

			<table style="  width: 100%;border-collapse: collapse;">
				<thead>
					<tr style="vertical-align: top;" class="winv-left">
						<?php foreach ( $product_columns as $column ) : ?>
							<th style="
								width: <?php echo esc_attr( $column['width'] ); ?>; 
								padding: 0 4px 11px 4px; 
								vertical-align: middle; 
									font-weight: normal; 
									color: #2a2a2a; 
									line-height: 1; 
									border-bottom: 1px solid #d7d7d7; 
									<?php echo 'description' === $column['key'] ? 'padding-left: 0;' : ''; ?>
									<?php echo 'total' === $column['key'] ? 'padding-right: 0;' : ''; ?>
									<?php echo 'taxAmount' === $column['key'] ? 'text-wrap-mode: nowrap;' : ''; ?>
								" class="winv-left fs-body-small">
								<?php echo esc_html( $column['label'] ); ?>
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
										<?php echo 'description' === $column['key'] ? 'padding-left: 0;' : ''; ?>
										<?php echo 'total' === $column['key'] ? 'padding-right: 0;' : ''; ?>
										<?php echo 'taxAmount' === $column['key'] ? 'white-space: nowrap;' : ''; ?>
									" class="
									<?php
									$css->e(
										$css->cx(
											'fs-body-small'
										)
									);
									?>
												">
										<?php if ( 'image' === $column['key'] ) : ?>
											<?php if ( '' !== $item['image_url'] ) : ?>
												<img src="<?php echo esc_url( $item['image_url'] ); ?>" alt="" style="width: 18px; height: 18px; object-fit: contain;" />
											<?php else : ?>
												<div style="display: inline-block; width: 18px; height: 18px; line-height: 18px; background: #e0e0e0; color: #555555;" class="winv-center fs-body-tiny">P</div>
											<?php endif; ?>
										<?php elseif ( 'description' === $column['key'] ) : ?>
											<table style="width: 100%;border-collapse: collapse;">
												<tr>
													<td style="padding: 0 0 5px 0; color: #2a2a2a; line-height: 1.2;" class="fs-body-small">
														<?php echo esc_html( $item['name'] ); ?>
													</td>
												</tr>
												<?php if ( ! empty( $item['product_meta'] ) ) : ?>
													<?php foreach ( $item['product_meta'] as $meta_row ) : ?>
														<tr>
															<td style="padding: 0 0 4px 0; color: #6f6f6f; line-height: 1.2;" class="fs-body-tiny">
																<?php if ( '' !== trim( $meta_row['label'] ) ) : ?>
																	<?php echo esc_html( $meta_row['label'] ); ?>
																	<?php echo ': '; ?>
																<?php endif; ?>
																<?php echo esc_html( $meta_row['value'] ); ?>
															</td>
														</tr>
													<?php endforeach; ?>
												<?php endif; ?>
												<?php if ( '' !== $item['variation'] ) : ?>
													<tr>
														<td style="padding: 0; color: #6f6f6f; line-height: 1.2;" class="fs-body-small">
															<?php echo esc_html( $item['variation'] ); ?>
														</td>
													</tr>
												<?php endif; ?>
											</table>
										<?php elseif ( 'sku' === $column['key'] ) : ?>
											<?php echo esc_html( $item['sku'] ); ?>
										<?php elseif ( 'amount' === $column['key'] ) : ?>
											<?php echo $item['amount']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php elseif ( 'discount' === $column['key'] ) : ?>
											<?php echo esc_html( $item['discount_percent'] ); ?>
										<?php elseif ( 'afterDiscount' === $column['key'] ) : ?>
											<?php echo $item['after_discount']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php elseif ( 'depositAmount' === $column['key'] ) : ?>
											<?php echo $item['deposit_amount'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php elseif ( 'qty' === $column['key'] ) : ?>
											<?php echo esc_html( $item['qty_display'] ); ?>
										<?php elseif ( 'tax' === $column['key'] && Flags::is_pro_or_previewing() ) : ?>
											<?php echo esc_html( $item['tax_percent'] ); ?>
										<?php elseif ( 'taxAmount' === $column['key'] && Flags::is_pro_or_previewing() ) : ?>
											<?php echo esc_html( $item['tax_amount'] ?? '' ); ?>
										<?php else : ?>
											<?php echo $item['total']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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

			<table style="  vertical-align: top; width: 100%; border-collapse: collapse;">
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
									<td style="padding-bottom: 10px;">
										<table style="width: 100%; border-collapse: collapse;">
											<?php if ( ! empty( $order_note_label ) ) : ?>
											<tr>
												<td style="padding-bottom: 4px; color: #2a2a2a; font-weight:bold;" class="fs-body-small">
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
												<td style="padding-bottom: 4px;  color: #2a2a2a; font-weight: bold;" class="fs-body-small">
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
						<table style="width: 100%; border-collapse: collapse; ">
							<?php
							$total_row_index = null;
							foreach ( $totals as $row_index => $row ) {
								if ( 'total' === ( $row['key'] ?? '' ) ) {
									$total_row_index = $row_index;
									break;
								}
							}
							?>
							<?php foreach ( $totals as $row_index => $row ) : ?>
								<?php
								$is_total        = 'total' === ( $row['key'] ?? '' );
								$is_before_total = null !== $total_row_index && $row_index === $total_row_index - 1;
								if ( $is_total ) {
									$total_row_style = 'border-top: 1px solid #dddddd; padding-top: 6px;';
								} elseif ( $is_before_total ) {
									$total_row_style = 'padding-bottom: 6px;';
								} else {
									$total_row_style = 'padding-bottom: 6px;';
								}
								?>
								<tr>
									<td style="
										width: 44%; 
										color: #2f2f2f;
										vertical-align: top;
										<?php echo $total_row_style; // phpcs:ignore ?>
									" class="fs-body-small">
										<?php echo esc_html( $row['label'] ); ?>
									</td>
									<td style="
										width: 8%; 
										color: #2f2f2f;
										vertical-align: top;
										<?php echo $total_row_style; // phpcs:ignore ?>
										"
										class="winv-center fs-body-small"
									>:</td>
									<td style=" 
									
										color: #242424;
										vertical-align: top;
										<?php echo $total_row_style; // phpcs:ignore ?>
										<?php echo $is_total ? 'font-weight: bold;' : ''; ?>
										"
										class="winv-right fs-body-small"
									>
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
