<?php
/** Reject ambiguous JSON before PHP collapses repeated object member names. */

namespace WINV\Includes\Mcp;

defined( 'ABSPATH' ) || exit;

final class JsonInput {
	public static function valid( string $body ): bool {
		if ( '' === $body ) {
			return true;
		}
		json_decode( $body, false, 20 );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return false;
		}
		// Tokenize only after the native parser has accepted the JSON grammar.
		preg_match_all( '/"(?:[^"\\\\]|\\\\.)*"|[{}\[\]:,]|[^\s{}\[\]:,"]+/s', $body, $matches );
		$index = 0;
		return self::value( $matches[0], $index ) && $index === count( $matches[0] );
	}

	private static function value( array $tokens, int &$index ): bool {
		$start = $tokens[ $index++ ] ?? null;
		if ( '{' !== $start && '[' !== $start ) {
			return null !== $start;
		}
		$object = '{' === $start;
		$end = $object ? '}' : ']';
		$keys = array();
		while ( isset( $tokens[ $index ] ) && $end !== $tokens[ $index ] ) {
			if ( $object ) {
				$key = json_decode( $tokens[ $index++ ], true );
				if ( isset( $keys[ $key ] ) || ':' !== ( $tokens[ $index++ ] ?? null ) ) {
					return false;
				}
				$keys[ $key ] = true;
			}
			if ( ! self::value( $tokens, $index ) ) {
				return false;
			}
			if ( ',' === ( $tokens[ $index ] ?? null ) ) {
				++$index;
			}
		}
		return $end === ( $tokens[ $index++ ] ?? null );
	}
}
