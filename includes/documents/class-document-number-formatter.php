<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The plugin autoloader uses hyphenated class filenames.
/**
 * Format issued numbers and numbering previews with the same rules.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

defined( 'ABSPATH' ) || exit;

/**
 * Document number formatting.
 */
final class DocumentNumberFormatter {

	/**
	 * Expand the prefix and suffix and pad the plain number.
	 *
	 * @param int|string $number       Sequence or order number.
	 * @param array      $settings     Document settings.
	 * @param int        $order_time   Order creation timestamp.
	 * @param int        $document_time Document timestamp.
	 * @return string
	 */
	public static function format( $number, array $settings, int $order_time, int $document_time ): string {
		list( $prefix, $suffix ) = self::affixes( $settings, $order_time, $document_time );
		$length                  = (int) ( $settings['customLength'] ?? 0 );
		if ( $length > 0 ) {
			$number = str_pad( $number, $length, '0', STR_PAD_LEFT );
		}

		return implode( '', array_filter( array( $prefix, $number, $suffix ) ) );
	}

	/**
	 * Extract a positive legacy sequence, allowing padding and the old [year] token.
	 *
	 * @param string $number        Persisted document number.
	 * @param array  $settings      Number formatting settings.
	 * @param int    $order_time    Order creation timestamp.
	 * @param int    $document_time Document timestamp.
	 * @return int Zero if the sequence cannot be determined.
	 */
	public static function parse_sequence( string $number, array $settings, int $order_time, int $document_time ): int {
		list( $prefix, $suffix ) = self::affixes( $settings, $order_time, $document_time );
		$affixes                 = array( array( $prefix, $suffix ) );
		if ( $document_time && ( false !== strpos( $prefix, '[year]' ) || false !== strpos( $suffix, '[year]' ) ) ) {
			$year      = wp_date( 'Y', $document_time );
			$affixes[] = array( str_replace( '[year]', $year, $prefix ), str_replace( '[year]', $year, $suffix ) );
		}

		foreach ( $affixes as list( $prefix, $suffix ) ) {
			$pattern = '/\A' . preg_quote( $prefix, '/' ) . '([0-9]+)' . preg_quote( $suffix, '/' ) . '\z/';
			if ( preg_match( $pattern, $number, $matches ) ) {
				return (int) filter_var( ltrim( $matches[1], '0' ), FILTER_VALIDATE_INT );
			}
		}
		return 0;
	}

	/**
	 * Expand the number prefix and suffix using the existing date tokens.
	 *
	 * @param array $settings      Document settings.
	 * @param int   $order_time    Order creation timestamp.
	 * @param int   $document_time Document timestamp.
	 * @return string[]
	 */
	private static function affixes( array $settings, int $order_time, int $document_time ): array {
		return array(
			self::expand_dates( trim( (string) ( $settings['customPrefix'] ?? '' ) ), $order_time, $document_time ),
			self::expand_dates( trim( (string) ( $settings['customSuffix'] ?? '' ) ), $order_time, $document_time ),
		);
	}

	/**
	 * Replace existing date shortcodes when the relevant timestamp is known.
	 *
	 * @param string $affix         Number prefix or suffix.
	 * @param int    $order_time    Order creation timestamp.
	 * @param int    $document_time Document timestamp.
	 * @return string
	 */
	private static function expand_dates( string $affix, int $order_time, int $document_time ): string {
		if ( false === strpos( $affix, '[' ) ) {
			return $affix;
		}

		return preg_replace_callback(
			'/\[(order|doc)_([^\]]+)\]/',
			static function ( $matches ) use ( $order_time, $document_time ) {
				$timestamp = 'order' === $matches[1] ? $order_time : $document_time;
				return $timestamp ? wp_date( $matches[2], $timestamp ) : $matches[0];
			},
			$affix
		);
	}
}
