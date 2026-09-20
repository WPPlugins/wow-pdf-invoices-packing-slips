<?php // phpcs:ignore

namespace WINV\Includes\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Resolve CSS declarations for LTR and RTL templates.
 */
final class CssHelper {

	/**
	 * Whether current document uses RTL direction.
	 *
	 * @var bool
	 */
	private $is_rtl = false;

	/**
	 * Font size modifier for scaling font sizes in the template.
	 *
	 * @var float
	 */
	private $font_size_mul = 1.0;

	/**
	 * Constructor.
	 *
	 * @param array $data Template data.
	 */
	public function __construct( $data ) {
		$this->is_rtl        = (bool) ( $data['is_rtl'] ?? false );
		$this->font_size_mul = (float) ( $data['font_size_mul'] ?? 1.0 );
	}

	/**
	 * Build helper from prepared template data.
	 *
	 * @param array $prepared Prepared template data.
	 * @return self
	 */
	public static function from_prepared_data( array $prepared ) {
		return new self(
			array(
				'is_rtl'        => $prepared['is_rtl'] ?? false,
				'font_size_mul' => $prepared['font_size_mul'] ?? 1.0,
			)
		);
	}

	/**
	 * Check if current document uses RTL direction.
	 *
	 * @return bool
	 */
	public function is_rtl() {
		return $this->is_rtl;
	}

	/**
	 * Resolve page margin shorthand from logical start/end values.
	 *
	 * @param string $top Top value.
	 * @param string $start Inline start value.
	 * @param string $bottom Bottom value.
	 * @param string $end Inline end value.
	 * @return string
	 */
	public function page_margin( $top, $start, $bottom, $end ) {
		$right = $this->is_rtl ? $start : $end;
		$left  = $this->is_rtl ? $end : $start;

		return trim( implode( ' ', array( $top, $right, $bottom, $left ) ) );
	}

	/**
	 * Output CSS content.
	 *
	 * @param string $value CSS value.
	 * @return void
	 */
	public function e( $value ) {
		echo esc_html( $value );
	}

	/**
	 * Join class names like the JS classnames library.
	 *
	 * Supports strings, nested arrays, and associative arrays where keys are
	 * class names and values are conditions.
	 *
	 * @param mixed ...$values Class values.
	 * @return string
	 */
	public function cx( ...$values ) {
		$classes = array();

		foreach ( $values as $value ) {
			$this->collect_classes( $value, $classes );
		}

		$classes = array_values( array_unique( array_filter( $classes ) ) );

		return implode( ' ', $classes );
	}

	/**
	 * Build a margin declaration for logical inline start.
	 *
	 * @param string $value CSS value.
	 * @return string
	 */
	public function margin_start( $value ) {
		return $this->declaration( 'margin-' . $this->inline_start(), $value );
	}

	/**
	 * Build a margin declaration for logical inline end.
	 *
	 * @param string $value CSS value.
	 * @return string
	 */
	public function margin_end( $value ) {
		return $this->declaration( 'margin-' . $this->inline_end(), $value );
	}

	/**
	 * Build a padding declaration for logical inline start.
	 *
	 * @param string $value CSS value.
	 * @return string
	 */
	public function padding_start( $value ) {
		return $this->declaration( 'padding-' . $this->inline_start(), $value );
	}

	/**
	 * Build a padding declaration for logical inline end.
	 *
	 * @param string $value CSS value.
	 * @return string
	 */
	public function padding_end( $value ) {
		return $this->declaration( 'padding-' . $this->inline_end(), $value );
	}

	/**
	 * Build a border declaration for logical inline start.
	 *
	 * @param string $value CSS value.
	 * @return string
	 */
	public function border_start( $value ) {
		return $this->declaration( 'border-' . $this->inline_start(), $value );
	}

	/**
	 * Build a border declaration for logical inline end.
	 *
	 * @param string $value CSS value.
	 * @return string
	 */
	public function border_end( $value ) {
		return $this->declaration( 'border-' . $this->inline_end(), $value );
	}

	/**
	 * Build text-align declaration for logical inline start.
	 *
	 * @return string
	 */
	public function text_align_start() {
		return $this->declaration( 'text-align', $this->inline_start() );
	}

	/**
	 * Build text-align declaration for logical inline end.
	 *
	 * @return string
	 */
	public function text_align_end() {
		return $this->declaration( 'text-align', $this->inline_end() );
	}

	/**
	 * Build text-align declaration for center alignment.
	 *
	 * @return string
	 */
	public function text_align_center() {
		return $this->declaration( 'text-align', 'center' );
	}

	/**
	 * Output shared text alignment classes.
	 *
	 * @return void
	 */
	public function output_text_align_classes() {
		?>
		.winv-left {
			<?php $this->e( $this->text_align_start() ); ?>
		}

		.winv-right {
			<?php $this->e( $this->text_align_end() ); ?>
		}

		.winv-center {
			<?php $this->e( $this->text_align_center() ); ?>
		}
		<?php
	}

	/**
	 * Output font size classes.
	 *
	 * @param array $font_sizes Font sizes keyed by class suffix.
	 * @return void
	 */
	public function output_font_size_classes( array $font_sizes ) {
		foreach ( $font_sizes as $class => $size ) {
			?>
			.fs-<?php echo esc_html( sanitize_html_class( $class ) ); ?> {
				font-size: <?php echo esc_html( ( $size * $this->font_size_mul ) . 'pt' ); ?>;
			}
			<?php
		}
	}

	/**
	 * Resolve inline start side.
	 *
	 * @return string
	 */
	private function inline_start() {
		return $this->is_rtl ? 'right' : 'left';
	}

	/**
	 * Resolve inline end side.
	 *
	 * @return string
	 */
	private function inline_end() {
		return $this->is_rtl ? 'left' : 'right';
	}

	/**
	 * Collect class names from supported inputs.
	 *
	 * @param mixed $value Class input.
	 * @param array $classes Collected classes.
	 * @return void
	 */
	private function collect_classes( $value, array &$classes ) {
		if ( is_string( $value ) ) {
			$parts = preg_split( '/\s+/', trim( $value ) );

			if ( is_array( $parts ) ) {
				foreach ( $parts as $part ) {
					if ( '' !== $part ) {
						$classes[] = $part;
					}
				}
			}

			return;
		}

		if ( ! is_array( $value ) ) {
			return;
		}

		foreach ( $value as $key => $item ) {
			if ( is_int( $key ) ) {
				$this->collect_classes( $item, $classes );
				continue;
			}

			if ( $item ) {
				$this->collect_classes( (string) $key, $classes );
			}
		}
	}

	/**
	 * Format a CSS declaration.
	 *
	 * @param string $property CSS property.
	 * @param string $value CSS value.
	 * @return string
	 */
	private function declaration( $property, $value ) {
		return sprintf( '%s: %s;', $property, $value );
	}
}
