<?php // phpcs:ignore -- PDF template markup is rendered directly by the PDF engine and intentionally keeps trusted HTML fragments, inline styles, and barcode codes unescaped.

namespace WINV\Includes\Templates\Raw;

use WINV\Includes\Templates\BaseTemplate;
use WINV\Includes\Templates\CssHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Picklist template 3.
 */
class Pl3 extends BaseTemplate {

	/**
	 * Echo html.
	 *
	 * @inheritDoc
	 */
	public function echo_html() {
		$prepared         = is_array( $this->prepared_data ) ? $this->prepared_data : array();
		$css              = CssHelper::from_prepared_data( $prepared );
		$barcode_code     = (string) ( $prepared['barcode_code'] ?? '' );
		$customer_info    = is_array( $prepared['customer_info'] ?? null ) ? $prepared['customer_info'] : array();
		$customer_note    = (string) ( $prepared['customer_note'] ?? '' );
		$flags            = is_array( $prepared['flags'] ?? null ) ? $prepared['flags'] : array();
		$footer_html      = (string) ( $prepared['footer_html'] ?? '' );
		$header_text      = (string) ( $prepared['header_text'] ?? '' );
		$items            = is_array( $prepared['items'] ?? null ) ? $prepared['items'] : array();
		$free_line_items  = is_array( $prepared['freeLineItems'] ?? null ) ? $prepared['freeLineItems'] : array();
		$labels           = is_array( $prepared['labels'] ?? null ) ? $prepared['labels'] : array();
		$logo_size        = (int) ( $prepared['logo_size'] ?? 50 );
		$logo_url         = (string) ( $prepared['logo_url'] ?? '' );
		$meta_rows        = is_array( $prepared['meta_rows'] ?? null ) ? $prepared['meta_rows'] : array();
		$order_note_label = (string) ( $labels['orderNoteLabel'] ?? esc_html__( 'Order Note', 'wow-pdf-invoices-packing-slips' ) );
		$product_columns  = is_array( $prepared['product_columns'] ?? null ) ? $prepared['product_columns'] : array();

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
					margin: <?php $css->e( $css->page_margin( '8.5mm', '8.5mm', '8.5mm', '8.5mm' ) ); ?>;
					footer: html_myFooter1;
				}

				.winv-pl3-address-col,
				.winv-pl3-meta-col,
				.winv-pl3-empty-col {
					width: 33.33%;
					vertical-align: top;
				}

				.winv-pl3-address-col {
					<?php $css->e( $css->padding_end( '16px' ) ); ?>
				}

				.winv-pl3-logo-col {
					min-width: 200px;
					vertical-align: top;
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
					<td style="vertical-align: top;">
						<table style="width: 100%; border-collapse: collapse;">
							<tr>
								<td style="padding-bottom: 11px; font-weight: bold; line-height: 1; color: #242424;" class="fs-h1">
									<?php echo esc_html( $header_text ); ?>
								</td>
							</tr>
						</table>
					</td>
					<td style="vertical-align: top;" class="winv-right">
						<?php if ( ! empty( $flags['enableBarCode'] ) && '' !== $barcode_code ) : ?>
							<barcode
								code="<?php echo $barcode_code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
								text="0"
								size="0.8"
								height="0.5"
							/>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td colspan="2" style="border-bottom: 1px solid #202020;"></td>
				</tr>
				<tr>
					<td colspan="2" style="padding-top: 12px;">
						<table style="width: 100%; border-collapse: collapse;">
							<tr>
								<?php if ( ! empty( $flags['enableLogo'] ) && '' !== $logo_url ) : ?>
									<td class="winv-pl3-logo-col">
										<img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="width: <?php echo esc_attr( $logo_size ); ?>mm; height: auto;" />
									</td>
								<?php endif; ?>
							</tr>
						</table>
					</td>
				</tr>
			</table>

			<div style="height: 24px;"></div>

			<table style="width: 100%; border-collapse: collapse;">
				<tr>
					<td class="winv-pl3-address-col">
						<?php if ( ! empty( $customer_info['rows'] ?? array() ) ) : ?>
								<?php $this->render_address_card( $customer_info ); ?>
						<?php endif; ?>
					</td>

					<td class="winv-pl3-meta-col">
						<table style="width: 100%; border-collapse: collapse; border: 1px solid #cccccc;">
							<?php foreach ( $meta_rows as $row ) : ?>
								<?php $has_meta_label = '' !== trim( (string) ( $row['label'] ?? '' ) ); ?>
								<tr>
									<?php if ( $has_meta_label ) : ?>
										<td style="padding: 3px 8px; vertical-align: top; color: #222222; border-bottom: 1px solid #cccccc;" class="fs-body">
											<?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?>
										</td>
										<td style="width: 8%; padding: 3px 8px; vertical-align: top; color: #222222; border-bottom: 1px solid #cccccc;" class="winv-center fs-body">:</td>
									<?php endif; ?>
									<td colspan="<?php echo esc_attr( $has_meta_label ? '1' : '3' ); ?>" style="padding: 3px 8px; vertical-align: top; color: #757575; border-bottom: 1px solid #cccccc;" class="fs-body">
										<?php echo esc_html( (string) ( $row['value'] ?? '' ) ); ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</table>
					</td>

					<td class="winv-pl3-empty-col">&nbsp;</td>
				</tr>
			</table>

			<div style="height: 24px;"></div>

			<table style="width: 100%; border-collapse: collapse;">
				<thead>
					<tr style="vertical-align: top;" class="winv-left">
						<?php foreach ( $product_columns as $column ) : ?>
							<?php $column_label = (string) ( $column['label'] ?? '' ); ?>
							<td style="
								width: <?php echo esc_attr( (string) ( $column['width'] ?? '' ) ); ?>; 
								padding: 9px 6px; 
								vertical-align: middle; 
								color: #2a2a2a; 
								<?php $css->e( $css->border_start( '4px solid white' ) ); ?>
								<?php echo '' !== trim( $column_label ) ? 'background: #f5f5f5;' : ''; ?>
								" class="winv-left fs-body-small">
								<?php echo esc_html( $column_label ); ?>
							</td>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! empty( $all_items ) ) : ?>
						<?php foreach ( $all_items as $item ) : ?>
							<tr style="vertical-align: top; border-bottom: 1px solid #dddddd;">
								<?php foreach ( $product_columns as $column ) : ?>
									<td style="min-width: 35px; padding: 8px 6px; vertical-align: middle; color: #555555; line-height: 1; border-bottom: 1px solid #dddddd; <?php $css->e( $css->padding_start( '8px' ) ); ?>" class="fs-body-small">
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

			<?php if ( ! empty( $flags['enableOrderNote'] ) && '' !== trim( $customer_note ) ) : ?>
				<table style="width: 100%; border-collapse: collapse;">
					<tr>
						<td style="vertical-align: top;">
							<table style="width: 100%; border-collapse: collapse;">
								<?php if ( '' !== trim( $order_note_label ) ) : ?>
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
				</table>
			<?php endif; ?>
		</body>
		<?php
	}

	/**
	 * Render a bordered address card.
	 *
	 * @param array $card Address card data.
	 * @return void
	 */
	private function render_address_card( array $card ) {
		?>
		<table style="width: 100%; border-collapse: collapse;">
			<?php if ( '' !== trim( (string) ( $card['title'] ?? '' ) ) ) : ?>
				<tr>
					<td style="padding: 6px 8px; color: #ffffff; background: #202020; font-weight: bold; border-left: 1px solid #202020; border-right: 1px solid #202020; border-top: 1px solid #202020;" class="fs-h3">
						<?php echo esc_html( (string) ( $card['title'] ?? '' ) ); ?>
					</td>
				</tr>
			<?php endif; ?>
			<?php if ( '' !== trim( (string) ( $card['name'] ?? '' ) ) ) : ?>
				<tr>
					<td style="padding: 8px 8px 9px 8px; color: #1f1f1f; font-weight: bold; border-left: 1px solid #cccccc; border-right: 1px solid #cccccc;" class="fs-h3">
						<?php echo esc_html( (string) $card['name'] ); ?>
					</td>
				</tr>
			<?php endif; ?>
			<?php foreach ( (array) ( $card['rows'] ?? array() ) as $row_idx => $row ) : ?>
				<tr>
					<td style="padding: 0 8px 4px 8px; color: #6b6b6b; border-left: 1px solid #cccccc; border-right: 1px solid #cccccc; <?php echo count( $card['rows'] ) === $row_idx + 1 ? 'border-bottom: 1px solid #cccccc;' : ''; ?>" class="fs-body-small">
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

		if ( 'qty' === $column_key ) {
			echo esc_html( (string) ( $item['qty_display'] ?? '' ) );
			return;
		}

		if ( 'amount' === $column_key ) {
			echo $item['amount'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		if ( 'weight' === $column_key ) {
			echo esc_html( (string) ( $item['weight'] ?? '' ) );
			return;
		}

		if ( 'dimensions' === $column_key ) {
			echo esc_html( (string) ( $item['dimensions'] ?? '' ) );
			return;
		}

		echo $item['total'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
