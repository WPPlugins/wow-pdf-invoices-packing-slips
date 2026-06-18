<?php // phpcs:ignore -- PDF template markup is rendered directly by the PDF engine and intentionally keeps trusted HTML fragments, inline styles, and barcode codes unescaped.

namespace WINV\Includes\Templates\Raw;

use WINV\Includes\Templates\BaseTemplate;
use WINV\Includes\Templates\CssHelper;
use WINV\Includes\Utils\OrderHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping label template.
 */
class Sl1 extends BaseTemplate {
	// phpcs:disable Generic.Formatting.MultipleStatementAlignment,WordPress.Arrays.MultipleStatementAlignment,WordPress.PHP.YodaConditions

	/**
	 * Echo html.
	 *
	 * @inheritDoc
	 */
	public function echo_html() {
		$prepared              = is_array( $this->prepared_data ) ? $this->prepared_data : array();
		$css                   = CssHelper::from_prepared_data( $prepared );
		$address_columns       = is_array( $prepared['address_columns'] ?? null ) ? $prepared['address_columns'] : array();
		$barcode_code          = (string) ( $prepared['barcode_code'] ?? '' );
		$customer_note         = (string) ( $prepared['customer_note'] ?? '' );
		$flags                 = is_array( $prepared['flags'] ?? null ) ? $prepared['flags'] : array();
		$labels                = is_array( $prepared['labels'] ?? null ) ? $prepared['labels'] : array();
		$logo_size             = (int) ( $prepared['logo_size'] ?? 50 );
		$logo_url              = (string) ( $prepared['logo_url'] ?? '' );
		$meta_rows             = is_array( $prepared['meta_rows'] ?? null ) ? $prepared['meta_rows'] : array();
		$order_date            = (string) ( $prepared['order_date'] ?? '' );
		$order_note_label      = (string) ( $labels['orderNoteLabel'] ?? esc_html__( 'Order Note', 'wow-pdf-invoices-packing-slips' ) );
		$order_number          = (string) ( $prepared['order_number'] ?? '' );
		$shipping_address      = $this->get_shipping_address_card( $address_columns, $labels );
		$store_profile         = is_array( $prepared['store_profile'] ?? null ) ? $prepared['store_profile'] : array();
		$total_amount_label    = trim( (string) ( $this->data['totalAmountLabel'] ?? esc_html__( 'Order Amount', 'wow-pdf-invoices-packing-slips' ) ) );
		$total_display         = $this->get_total_value( is_array( $prepared['totals'] ?? null ) ? $prepared['totals'] : array(), $labels );
		$total_weight_display  = $this->get_total_weight_display();
		$total_weight_label    = trim( (string) ( $this->data['totalWeightLabel'] ?? esc_html__( 'Total Weight', 'wow-pdf-invoices-packing-slips' ) ) );
		$packaging_label       = trim( (string) ( $this->data['packagingDetailsLabel'] ?? esc_html__( 'Packaging Details', 'wow-pdf-invoices-packing-slips' ) ) );
		$packaging_rows        = $this->build_packaging_rows(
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
		$handling_icon         = $this->get_handling_icon_config( $this->data['handlingIcon'] ?? 'fragile' );
		$handling_icon_title   = trim( (string) ( $this->data['handlingIconTitle'] ?? '' ) );
		$handling_icon_sub     = trim( (string) ( $this->data['handlingIconSubTitle'] ?? '' ) );
		$handling_icon_title   = '' !== $handling_icon_title ? $handling_icon_title : $handling_icon['title'];
		$handling_icon_sub     = '' !== $handling_icon_sub ? $handling_icon_sub : $handling_icon['subTitle'];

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
					margin: 6mm;
				}

				.winv-sl-col-from,
				.winv-sl-col-packaging {
					vertical-align: top;
					<?php $css->e( $css->padding_end( '0px' ) ); ?>
				}

				.winv-sl-col-to {
					vertical-align: top;
					<?php $css->e( $css->padding_start( '0px' ) ); ?>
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

			<?php if ( ( ! empty( $flags['enableLogo'] ) && '' !== $logo_url ) || ( ! empty( $flags['enableBarCode'] ) && '' !== $barcode_code ) ) : ?>
			<div style="border-bottom: 1px solid #CCCCCC; margin-bottom: 12px; padding-bottom: 12px;">
				<table style="width: 100%; border-collapse: collapse;">
					<tr>
						<td style="vertical-align: top;" class="winv-left">
							<?php if ( ! empty( $flags['enableLogo'] ) && '' !== $logo_url ) : ?>
								<table style="width: 100%; border-collapse: collapse;">
									<tr>
										<td style="vertical-align: top;">
											<img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="width: <?php echo esc_attr( $logo_size ); ?>mm; height: auto;" />
										</td>
									</tr>
								</table>
							<?php endif; ?>
						</td>
	
						<td class="winv-right" style="vertical-align: top;">
							<?php if ( ! empty( $flags['enableBarCode'] ) && '' !== $barcode_code ) : ?>
								<barcode
									code="<?php echo $barcode_code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
									text="0"
									size="1.0"
									height="0.6"
								/>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>
			<?php endif; ?>

			<table style="width: 100%; border-collapse: collapse;">

				<?php
					$col_width = ! empty( $flags['enableHandlingIcon'] ) ? '25%' : '33.33%';
				?>

				<tr>
					<td style="width: <?php echo esc_attr( $col_width ); ?>;" class="winv-sl-col-from">
						<table style="width: 100%; border-collapse: collapse;">
							<tr>
								<td style="padding-bottom: 8px; color: #767676;" class="fs-body-small">
									<?php echo esc_html( (string) ( $shipping_address['from_title'] ?? esc_html__( 'From', 'wow-pdf-invoices-packing-slips' ) ) ); ?>
								</td>
							</tr>
							<?php
							$store_name_rendered = false;
							foreach ( $store_profile as $profile_row ) :
								$profile_type  = (string) ( $profile_row['type'] ?? '' );
								$profile_value = $profile_row['value'] ?? '';
								if ( 'name' === $profile_type ) :
									$store_name_rendered = true;
									?>
									<tr>
										<td style="padding-bottom: 9px; font-weight: bold; color: #1f1f1f;" class="fs-h2">
											<?php echo esc_html( (string) $profile_value ); ?>
										</td>
									</tr>
								<?php else : ?>
									<tr>
										<td style="padding-bottom: 7px; color: #6b6b6b; line-height: 1.35;" class="fs-body-small">
											<?php if ( 'html' === $profile_type ) : ?>
												<?php echo wp_kses_post( (string) $profile_value ); ?>
											<?php else : ?>
												<?php echo esc_html( (string) $profile_value ); ?>
											<?php endif; ?>
										</td>
									</tr>
								<?php endif; ?>
							<?php endforeach; ?>
							<?php if ( ! $store_name_rendered ) : ?>
								<tr><td></td></tr>
							<?php endif; ?>
						</table>
					</td>

					<td style="width: <?php echo esc_attr( $col_width ); ?>;" class="winv-sl-col-to">
						<table style="width: 100%; border-collapse: collapse;">
							<?php if ( '' !== trim( (string) ( $shipping_address['title'] ?? '' ) ) ) : ?>
							<tr>
								<td style="padding-bottom: 8px; color: #767676;" class="fs-body-small">
									<?php echo esc_html( (string) ( $shipping_address['title'] ?? '' ) ); ?>
								</td>
							</tr>
							<?php endif; ?>
							<?php if ( '' !== trim( (string) ( $shipping_address['name'] ?? '' ) ) ) : ?>
								<tr>
									<td style="padding-bottom: 9px; font-weight: bold; color: #1f1f1f;" class="fs-h2">
										<?php echo esc_html( (string) $shipping_address['name'] ); ?>
									</td>
								</tr>
							<?php endif; ?>
							<?php foreach ( (array) ( $shipping_address['rows'] ?? array() ) as $row ) : ?>
								<tr>
									<td style="padding-bottom: 7px; color: #6b6b6b; line-height: 1.35;" class="fs-body-small">
										<?php if ( '' !== trim( (string) ( $row['label'] ?? '' ) ) ) : ?>
											<span style="color: #2a2a2a;"><?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?>:</span>
											<?php echo ' '; ?>
										<?php endif; ?>
										<?php echo esc_html( (string) ( $row['value'] ?? '' ) ); ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</table>
					</td>

					<td style="width: <?php echo esc_attr( $col_width ); ?>;" class="winv-sl-col-packaging">
						<table style="width: 100%; border-collapse: collapse;">
							<tr>
								<td style="padding-bottom: 8px; color: #767676;" class="fs-body-small">
									<?php echo esc_html( $packaging_label ); ?>
								</td>
							</tr>
							<tr>
								<td>
									<table style="width: 100%; border-collapse: collapse;">
										<tbody>
											<?php foreach ( $packaging_rows as $row ) : ?>
												<tr>
													<td style="width: 25%; padding-bottom: 7px; color: #222222; vertical-align: top;" class="fs-body-small">
														<?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?>
													</td>
													<td style="width: 5%; padding-bottom: 7px; color: #222222; vertical-align: top;" class="fs-body-small">:</td>
													<td style="padding-bottom: 7px; color: #757575; vertical-align: top;" class="fs-body-small">
														<?php echo $row['value'] ?? '' // phpcs:ignore; ?>
													</td>
												</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
								</td>
							</tr>
						</table>
					</td>

					<?php if ( ! empty( $flags['enableHandlingIcon'] ) ) : ?>
						<td style="width: <?php echo esc_attr( $col_width ); ?>; vertical-align: top;" class="winv-center">
							<table style="width: 100%; border-collapse: collapse;">
								<tr>
									<td class="winv-center">
										<img src="<?php echo esc_url( $handling_icon['url'] ); ?>" alt="<?php echo esc_attr( $handling_icon_title ); ?>" style="display: inline-block; width: 20mm; max-width: 100%; height: auto;" />
									</td>
								</tr>
								<tr>
									<td style="padding-top: 6px; font-weight: bold; color: #222222;" class="winv-center fs-h3">
										<?php echo esc_html( $handling_icon_title ); ?>
									</td>
								</tr>
								<tr>
									<td style="padding-top: 4px; color: #757575;" class="winv-center fs-body-small">
										<?php echo esc_html( $handling_icon_sub ); ?>
									</td>
								</tr>
							</table>
						</td>
					<?php endif; ?>
				</tr>
			</table>
		</body>
		<?php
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
		$from_label     = (string) ( $this->data['billingAddressLabel'] ?? esc_html__( 'From', 'wow-pdf-invoices-packing-slips' ) );
		$fallback_card  = array(
			'title'      => $shipping_label,
			'name'       => '',
			'rows'       => array(),
			'from_title' => $from_label,
		);

		foreach ( $address_columns as $card ) {
			if ( $shipping_label === (string) ( $card['title'] ?? '' ) ) {
				$card['from_title'] = $from_label;
				return $card;
			}
		}

		if ( ! empty( $address_columns ) ) {
			$card = end( $address_columns );

			if ( ! is_array( $card ) ) {
				return $fallback_card;
			}

			$card['from_title'] = $from_label;
			return $card;
		}

		return $fallback_card;
	}

	/**
	 * Build packaging details rows.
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
	private function build_packaging_rows( array $meta_rows, array $labels, array $flags, $order_number, $order_date, $total_weight_label, $total_weight_value, $total_amount_label, $total_amount_value, $order_note_label, $customer_note ) {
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

		if ( ! empty( $flags['enableOrderDate'] ) && '' !== trim( $order_date ) ) {
			$rows[] = array(
				'label' => $order_date_label,
				'value' => $order_date,
			);
		}

		if ( ! empty( $flags['enableOrderNumber'] ) && '' !== trim( $order_number ) ) {
			$rows[] = array(
				'label' => $order_number_label,
				'value' => $order_number,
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
	 * Resolve handling icon config.
	 *
	 * @param string $type Icon type.
	 * @return array
	 */
	private function get_handling_icon_config( $type ) {
		$icons = array(
			'fragile' => array(
				'file'     => 'fragile.png',
				'title'    => esc_html__( 'FRAGILE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Please Handle With Care', 'wow-pdf-invoices-packing-slips' ),
			),
			'handle-with-care' => array(
				'file'     => 'handle-with-care.png',
				'title'    => esc_html__( 'HANDLE WITH CARE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Carry And Place Gently', 'wow-pdf-invoices-packing-slips' ),
			),
			'keep-dry' => array(
				'file'     => 'keep-dry.png',
				'title'    => esc_html__( 'KEEP DRY', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Protect From Rain And Moisture', 'wow-pdf-invoices-packing-slips' ),
			),
			'this-side-up' => array(
				'file'     => 'this-side-up.png',
				'title'    => esc_html__( 'THIS SIDE UP', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Keep The Package Upright', 'wow-pdf-invoices-packing-slips' ),
			),
			'temperature-sensitive' => array(
				'file'     => 'temperature-sensitive.png',
				'title'    => esc_html__( 'TEMPERATURE SENSITIVE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Store Within The Marked Temperature Range', 'wow-pdf-invoices-packing-slips' ),
			),
			'protect-from-direct-sunlight' => array(
				'file'     => 'protect-from-direct-sunlight.png',
				'title'    => esc_html__( 'PROTECT FROM SUNLIGHT', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Keep Away From Direct Sunlight', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-stack' => array(
				'file'     => 'do-not-stack.png',
				'title'    => esc_html__( 'DO NOT STACK', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Do Not Place Other Items On Top', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-open-with-knife' => array(
				'file'     => 'do-not-open-with-knife.png',
				'title'    => esc_html__( 'DO NOT OPEN WITH KNIFE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Open Carefully Without Sharp Tools', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-place-near-magnets' => array(
				'file'     => 'do-not-place-near-magnets.png',
				'title'    => esc_html__( 'KEEP AWAY FROM MAGNETS', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Avoid Magnetic Fields', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-hook' => array(
				'file'     => 'do-not-hook.png',
				'title'    => esc_html__( 'DO NOT HOOK', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Do Not Lift Using Hooks', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-lift' => array(
				'file'     => 'do-not-lift.png',
				'title'    => esc_html__( 'DO NOT LIFT', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Use Approved Handling Equipment', 'wow-pdf-invoices-packing-slips' ),
			),
			'two-person-lifting' => array(
				'file'     => 'two-person-lifting.png',
				'title'    => esc_html__( 'TWO PERSON LIFT', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Team Lift Required', 'wow-pdf-invoices-packing-slips' ),
			),
			'trolley-lifting' => array(
				'file'     => 'trolley-lifting.png',
				'title'    => esc_html__( 'USE TROLLEY', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Move Using A Trolley Or Cart', 'wow-pdf-invoices-packing-slips' ),
			),
			'flammable-materials' => array(
				'file'     => 'flammable-materials.png',
				'title'    => esc_html__( 'FLAMMABLE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Keep Away From Heat And Flames', 'wow-pdf-invoices-packing-slips' ),
			),
			'scope' => array(
				'file'     => 'scope.png',
				'title'    => esc_html__( 'CENTER OF GRAVITY', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Lift From The Marked Balance Point', 'wow-pdf-invoices-packing-slips' ),
			),
		);

		$icon = $icons[ $type ] ?? $icons['fragile'];
		$icon['url'] = trailingslashit( WINV_URL ) . 'assets/img/handling-icons/' . $icon['file'];

		return $icon;
	}
	// phpcs:enable Generic.Formatting.MultipleStatementAlignment,WordPress.Arrays.MultipleStatementAlignment,WordPress.PHP.YodaConditions
}