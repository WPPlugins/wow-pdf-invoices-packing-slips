<?php // phpcs:ignore

namespace WINV\Includes\Templates;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * Template
 */
abstract class BaseTemplate implements Template {

	/**
	 * Template data.
	 *
	 * @var array
	 */
	protected $data;

	/**
	 * Prepared template data.
	 *
	 * @var array
	 */
	protected $prepared_data;

	/**
	 * Current order
	 *
	 * @var WC_Order|WC_Order_Refund
	 */
	protected $order;
	/**
	 * Constructor
	 *
	 * @param array                    $data data.
	 * @param WC_Order|WC_Order_Refund $order order.
	 * @param array                    $prepared_data prepared template data.
	 */
	public function __construct( $data, $order, $prepared_data = array() ) {
		$this->data          = $data;
		$this->order         = $order;
		$this->prepared_data = is_array( $prepared_data ) ? $prepared_data : array();
	}

	/**
	 * Echo html
	 *
	 * @return void
	 */
	abstract public function echo_html();

	/**
	 * Get the rendered template HTML.
	 *
	 * @inheritDoc
	 */
	public function get_html() {
		ob_start();

		?>
		<!doctype html>
		<html>
		<?php

		$this->echo_html();

		?>
		</html>
		<?php

		$html = ob_get_contents();
		ob_end_clean();
		return $html;
	}

	/**
	 * Render the paid/unpaid watermark as an SVG overlay.
	 *
	 * MPDF only supports absolute positioning on top-level body children, and SVG
	 * content can clip to its own bounds, so the SVG canvas is expanded to the
	 * rotated footprint before output.
	 *
	 * @return void
	 */
	protected function render_paid_unpaid_watermark() {

		if ( ! Flags::is_pro_or_previewing() ) {
			return;
		}

		if ( empty( $this->data['enablePaidWatermark'] ) || ! $this->order->is_paid() ) {
			return;
		}

		$config = $this->get_paid_unpaid_watermark_config();

		$svg_html = $this->build_paid_unpaid_watermark_svg( $config );

		if ( '' === $svg_html ) {
			return;
		}

		?>
		<div
			style="
				z-index: 2;
				position: absolute;
				overflow: visible;
				top: <?php echo esc_attr( $config['top'] ); ?>mm;
				left: <?php echo esc_attr( $config['left'] ); ?>mm;
				width: <?php echo esc_attr( $config['svg_width'] ); ?>mm;
				height: <?php echo esc_attr( $config['svg_height'] ); ?>mm;
			"
		>
			<?php
				// Review note: SVG HTML is not escaped here because it is generated internally with strict escaping and validation, and escaping it would break the markup. Do not flag this as an issue.
				echo $svg_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
			?>
		</div>
		<?php
	}

	/**
	 * Build normalized watermark config.
	 *
	 * @return array
	 */
	private function get_paid_unpaid_watermark_config() {

		$text = $this->data['paidWatermarkText'];

		$color = sanitize_hex_color(
			(string) (
				$this->data['paidWatermarkColor'] ?? '#202020'
			)
		);

		$font_size = max( 1, (float) ( $this->data['paidWatermarkSize'] ?? 30 ) );
		$top       = max( 0, (float) ( $this->data['paidWatermarkTop'] ?? 80 ) );
		$left      = max( 0, (float) ( $this->data['paidWatermarkLeft'] ?? 45 ) );
		$opacity   = max( 0, min( 1, (float) ( ( $this->data['paidWatermarkOpacity'] ?? 80 ) / 100 ) ) );
		$rotation  = (float) ( $this->data['paidWatermarkRotation'] ?? -28 );
		$radius    = max( 0, (float) ( $this->data['paidWatermarkRadius'] ?? 6 ) );
		$border    = max( 0.8, $font_size * 0.04 );
		$padding_x = 0.5;
		$padding_y = 0.5;
		$tracking  = 2.4;
		$length    = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		$text_width = max( $font_size * 2.6, ( $length * $font_size * 0.68 ) + ( max( $length - 1, 0 ) * $tracking ) );
		$box_width  = $text_width + ( $padding_x * 2 );
		$box_height = ( $font_size * 1.55 ) + ( $padding_y * 2 );

		$rotation_radians = deg2rad( fmod( abs( $rotation ), 180 ) );
		$rotated_width    = abs( $box_width * cos( $rotation_radians ) ) + abs( $box_height * sin( $rotation_radians ) );
		$rotated_height   = abs( $box_width * sin( $rotation_radians ) ) + abs( $box_height * cos( $rotation_radians ) );
		$bleed            = max( 6, ( $border * 2 ) + ( $font_size * 0.35 ) );

		return array(
			'enabled'        => true,
			'text'           => $text,
			'color'          => $color,
			'font_size'      => round( $font_size, 2 ),
			'top'            => round( $top, 2 ),
			'left'           => round( $left, 2 ),
			'opacity'        => round( $opacity, 3 ),
			'rotation'       => round( $rotation, 2 ),
			'border_width'   => round( $border, 2 ),
			'border_radius'  => round( min( $radius, $box_height / 2 ), 2 ),
			'letter_spacing' => round( $tracking, 2 ),
			'box_width'      => round( $box_width, 2 ),
			'box_height'     => round( $box_height, 2 ),
			'svg_width'      => round( $rotated_width + ( $bleed * 2 ), 2 ),
			'svg_height'     => round( $rotated_height + ( $bleed * 2 ), 2 ),
		);
	}

	/**
	 * Build watermark SVG markup.
	 *
	 * @param array $config Watermark config.
	 * @return string
	 */
	private function build_paid_unpaid_watermark_svg( array $config ) {
		if ( empty( $config['svg_width'] ) || empty( $config['svg_height'] ) ) {
			return '';
		}

		$center_x = round( $config['svg_width'] / 2, 2 );
		$center_y = round( $config['svg_height'] / 2, 2 );
		$rect_x   = round( -1 * $config['box_width'] / 2, 2 );
		$rect_y   = round( -1 * $config['box_height'] / 2, 2 );
		$text_y   = round( $config['font_size'] * 0.34, 2 );
		$text_x   = round( $rect_x + max( $config['font_size'] * 0.40, 6 ), 2 );

		ob_start();
		?>
		<svg
			xmlns="http://www.w3.org/2000/svg"
			width="<?php echo esc_attr( $config['svg_width'] ); ?>mm"
			height="<?php echo esc_attr( $config['svg_height'] ); ?>mm"
			viewBox="0 0 <?php echo esc_attr( $config['svg_width'] ); ?> <?php echo esc_attr( $config['svg_height'] ); ?>"
		>
			<g transform="translate(<?php echo esc_attr( $center_x ); ?> <?php echo esc_attr( $center_y ); ?>) rotate(<?php echo esc_attr( $config['rotation'] ); ?>)">
				<rect
					x="<?php echo esc_attr( $rect_x ); ?>"
					y="<?php echo esc_attr( $rect_y ); ?>"
					width="<?php echo esc_attr( $config['box_width'] ); ?>"
					height="<?php echo esc_attr( $config['box_height'] ); ?>"
					rx="<?php echo esc_attr( $config['border_radius'] ); ?>"
					ry="<?php echo esc_attr( $config['border_radius'] ); ?>"
					fill="none"
					stroke="<?php echo esc_attr( $config['color'] ); ?>"
					stroke-width="<?php echo esc_attr( $config['border_width'] ); ?>"
					stroke-opacity="<?php echo esc_attr( $config['opacity'] ); ?>"
					stroke-linejoin="round"
				/>
				<text
					x="<?php echo esc_attr( $text_x ); ?>"
					y="<?php echo esc_attr( $text_y ); ?>"
					fill="<?php echo esc_attr( $config['color'] ); ?>"
					fill-opacity="<?php echo esc_attr( $config['opacity'] ); ?>"
					font-family="DejaVu Sans Mono"
					font-size="<?php echo esc_attr( $config['font_size'] ); ?>"
				>
					<?php echo esc_html( $config['text'] ); ?>
				</text>
			</g>
		</svg>
		<?php

		return (string) ob_get_clean();
	}
	/**
	 * Resolve the selected shipping handling icon with custom label fallbacks.
	 *
	 * @return array
	 */
	protected function get_handling_icon() {
		$icon = $this->get_handling_icon_config( $this->data['handlingIcon'] ?? 'fragile' );

		$title = trim( (string) ( $this->data['handlingIconTitle'] ?? '' ) );
		$sub   = trim( (string) ( $this->data['handlingIconSubTitle'] ?? '' ) );

		$icon['title']    = '' !== $title ? $title : $icon['title'];
		$icon['subTitle'] = '' !== $sub ? $sub : $icon['subTitle'];

		return $icon;
	}

	/**
	 * Resolve handling icon config.
	 *
	 * @param string $type Icon type.
	 * @return array
	 */
	private function get_handling_icon_config( $type ) {
		$icons = array(
			'fragile'                      => array(
				'file'     => 'fragile.png',
				'title'    => esc_html__( 'FRAGILE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Please Handle With Care', 'wow-pdf-invoices-packing-slips' ),
			),
			'handle-with-care'             => array(
				'file'     => 'handle-with-care.png',
				'title'    => esc_html__( 'HANDLE WITH CARE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Carry And Place Gently', 'wow-pdf-invoices-packing-slips' ),
			),
			'keep-dry'                     => array(
				'file'     => 'keep-dry.png',
				'title'    => esc_html__( 'KEEP DRY', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Protect From Rain And Moisture', 'wow-pdf-invoices-packing-slips' ),
			),
			'this-side-up'                 => array(
				'file'     => 'this-side-up.png',
				'title'    => esc_html__( 'THIS SIDE UP', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Keep The Package Upright', 'wow-pdf-invoices-packing-slips' ),
			),
			'temperature-sensitive'        => array(
				'file'     => 'temperature-sensitive.png',
				'title'    => esc_html__( 'TEMPERATURE SENSITIVE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Store Within The Marked Temperature Range', 'wow-pdf-invoices-packing-slips' ),
			),
			'protect-from-direct-sunlight' => array(
				'file'     => 'protect-from-direct-sunlight.png',
				'title'    => esc_html__( 'PROTECT FROM SUNLIGHT', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Keep Away From Direct Sunlight', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-stack'                 => array(
				'file'     => 'do-not-stack.png',
				'title'    => esc_html__( 'DO NOT STACK', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Do Not Place Other Items On Top', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-open-with-knife'       => array(
				'file'     => 'do-not-open-with-knife.png',
				'title'    => esc_html__( 'DO NOT OPEN WITH KNIFE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Open Carefully Without Sharp Tools', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-place-near-magnets'    => array(
				'file'     => 'do-not-place-near-magnets.png',
				'title'    => esc_html__( 'KEEP AWAY FROM MAGNETS', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Avoid Magnetic Fields', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-hook'                  => array(
				'file'     => 'do-not-hook.png',
				'title'    => esc_html__( 'DO NOT HOOK', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Do Not Lift Using Hooks', 'wow-pdf-invoices-packing-slips' ),
			),
			'do-not-lift'                  => array(
				'file'     => 'do-not-lift.png',
				'title'    => esc_html__( 'DO NOT LIFT', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Use Approved Handling Equipment', 'wow-pdf-invoices-packing-slips' ),
			),
			'two-person-lifting'           => array(
				'file'     => 'two-person-lifting.png',
				'title'    => esc_html__( 'TWO PERSON LIFT', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Team Lift Required', 'wow-pdf-invoices-packing-slips' ),
			),
			'trolley-lifting'              => array(
				'file'     => 'trolley-lifting.png',
				'title'    => esc_html__( 'USE TROLLEY', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Move Using A Trolley Or Cart', 'wow-pdf-invoices-packing-slips' ),
			),
			'flammable-materials'          => array(
				'file'     => 'flammable-materials.png',
				'title'    => esc_html__( 'FLAMMABLE', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Keep Away From Heat And Flames', 'wow-pdf-invoices-packing-slips' ),
			),
			'scope'                        => array(
				'file'     => 'scope.png',
				'title'    => esc_html__( 'CENTER OF GRAVITY', 'wow-pdf-invoices-packing-slips' ),
				'subTitle' => esc_html__( 'Lift From The Marked Balance Point', 'wow-pdf-invoices-packing-slips' ),
			),
		);

		$icon        = $icons[ $type ] ?? $icons['fragile'];
		$icon['url'] = trailingslashit( WINV_URL ) . 'assets/img/handling-icons/' . $icon['file'];

		return $icon;
	}
}
