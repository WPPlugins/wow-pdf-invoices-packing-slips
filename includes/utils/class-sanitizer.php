<?php // phpcs:ignore

namespace WINV\Includes\Utils;

use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizer Class.
 *
 * Central, defensive-by-default sanitization for user-supplied data that
 * enters the plugin (builder document settings, plugin settings, preview
 * payloads). Sanitization happens at intake — templates additionally escape
 * at output, but input is never trusted or passed through untouched.
 */
class Sanitizer {

	/**
	 * Key-name suffixes whose string values may legitimately hold multi-line
	 * or lightly-formatted content (notes, footers, terms, descriptions).
	 * These are run through wp_kses_post() so newlines and safe inline markup
	 * survive while scripts / event handlers / disallowed tags are stripped.
	 *
	 * Everything else is treated as a single-line scalar and flattened with
	 * sanitize_text_field().
	 *
	 * @var string[]
	 */
	private const RICH_TEXT_SUFFIXES = array(
		'text',
		'html',
		'note',
		'notes',
		'description',
		'message',
		'content',
		'info',
		'address',
	);

	/**
	 * Sanitize a decoded builder / document-settings payload.
	 *
	 * Structure-preserving: walks the array recursively and sanitizes each
	 * value by its shape. Unknown keys are kept (the builder schema is large
	 * and evolves), but every value is sanitized — nothing passes through raw.
	 *
	 * @param mixed  $data     Decoded payload (expected array).
	 * @param string $doc_type Optional document type context. Reserved for
	 *                         per-type rules; sanitization is shape-based today.
	 * @return array
	 */
	public static function sanitize_document_data( $data, $doc_type = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Preserve the public document-type context argument; current sanitization is shape-based.
		if ( ! is_array( $data ) ) {
			return array();
		}

		return self::sanitize_recursive( $data );
	}

	/**
	 * Sanitize the flat plugin-settings payload.
	 *
	 * @param mixed $data Decoded settings payload (expected array).
	 * @return array
	 */
	public static function sanitize_settings( $data ) {
		if ( ! is_array( $data ) ) {
			return array();
		}

		return self::sanitize_recursive( $data );
	}

	/**
	 * REST sanitize_callback for builder document data.
	 *
	 * Matches WordPress' sanitize_callback signature.
	 *
	 * @param mixed           $value   Raw parameter value.
	 * @param WP_REST_Request $request Request object (unused).
	 * @param string          $param   Parameter name (unused).
	 * @return array
	 */
	public static function rest_sanitize_document_data( $value, $request = null, $param = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress REST sanitize callbacks receive value, request, and parameter name.
		$doc_type = '';

		if ( is_array( $value ) ) {
			// The builder POST payload is shaped { data: { type, ... }, store: {...} }.
			$doc_type = isset( $value['data']['type'] ) ? sanitize_key( (string) $value['data']['type'] ) : '';
		}

		return self::sanitize_document_data( $value, $doc_type );
	}

	/**
	 * REST sanitize_callback for the plugin-settings payload.
	 *
	 * @param mixed           $value   Raw parameter value.
	 * @param WP_REST_Request $request Request object (unused).
	 * @param string          $param   Parameter name (unused).
	 * @return array
	 */
	public static function rest_sanitize_settings( $value, $request = null, $param = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress REST sanitize callbacks receive value, request, and parameter name.
		return self::sanitize_settings( $value );
	}

	/**
	 * Recursively sanitize a value by its shape.
	 *
	 * @param mixed  $value Value to sanitize.
	 * @param string $key   Key the value was found under (drives rich-text detection).
	 * @return mixed
	 */
	private static function sanitize_recursive( $value, $key = '' ) {
		if ( is_array( $value ) ) {
			$clean = array();

			foreach ( $value as $child_key => $child_value ) {
				$clean_key           = is_string( $child_key ) ? sanitize_text_field( $child_key ) : $child_key;
				$clean[ $clean_key ] = self::sanitize_recursive( $child_value, (string) $child_key );
			}

			return $clean;
		}

		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			// Scalars carry no markup; keep the typed value (booleans/numbers
			// are cast and range-bound where they are consumed).
			return $value;
		}

		if ( is_string( $value ) ) {
			return self::is_rich_text_key( $key )
				? wp_kses_post( $value )
				: sanitize_text_field( $value );
		}

		// Objects / resources / anything unexpected: drop it.
		return null;
	}

	/**
	 * Whether a key's string value should be treated as rich text.
	 *
	 * @param string $key Key name.
	 * @return bool
	 */
	private static function is_rich_text_key( $key ) {
		if ( '' === $key ) {
			return false;
		}

		$lower = strtolower( $key );

		foreach ( self::RICH_TEXT_SUFFIXES as $suffix ) {
			if ( substr( $lower, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}

		return false;
	}
}
