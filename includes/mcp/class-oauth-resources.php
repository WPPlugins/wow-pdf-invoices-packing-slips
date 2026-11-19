<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Plugin autoloader requires hyphenated class names.
/** Register the exact WowInvoice resource URL and fresh policy callback. @package WINV */
namespace WINV\Includes\Mcp;
defined( 'ABSPATH' ) || exit;
final class OAuthResources {
	private static $resources = array();
	/**
	 * Handles register.
	 *
	 * @param mixed $id Method input.
	 * @param array $config Method input.
	 * @return mixed Method result.
	 */
	public static function register( $id, array $config ) {
		$parts = isset( $config['uri'] ) && is_string( $config['uri'] ) ? wp_parse_url( $config['uri'] ) : false;
		if ( 'wowinvoice' !== $id || ! isset( $config['policy'], $config['capability'] ) || ! is_callable( $config['policy'] ) || ! $parts || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || '/winv/mcp' !== substr( $parts['path'] ?? '', -9 ) ) {
			return OAuthStore::error( 'invalid_target' ); }
		$config['id']           = $id;
		self::$resources[ $id ] = $config;
		return true;
	}
	/**
	 * Handles get.
	 *
	 * @param mixed $id Method input.
	 * @return mixed Method result.
	 */
	public static function get( $id ) {
		return self::$resources[ $id ] ?? null; }
	/**
	 * Handles all.
	 *
	 * @return mixed Method result.
	 */
	public static function all() {
		return self::$resources; }
	/**
	 * Handles by uri.
	 *
	 * @param mixed $uri Method input.
	 * @return mixed Method result.
	 */
	public static function by_uri( $uri ) {
		foreach ( self::$resources as $resource ) {
			if ( hash_equals( $resource['uri'], (string) $uri ) ) {
				return $resource; }
		}
		return null;
	}
	/**
	 * Handles policy.
	 *
	 * @param mixed $id Method input.
	 * @return mixed Method result.
	 */
	public static function policy( $id ) {
		$r = self::get( $id );
		if ( ! $r ) {
			return OAuthStore::error( 'invalid_target' ); }
		$p = call_user_func( $r['policy'] );
		if ( ! is_array( $p ) || ! isset( $p['generation'], $p['operations'] ) || ! is_array( $p['operations'] ) ) {
			return OAuthStore::error( 'access_denied', 403 ); }
		return $p;
	}
	/**
	 * Handles scopes to operations.
	 *
	 * @param array $scopes Method input.
	 * @return mixed Method result.
	 */
	public static function scopes_to_operations( array $scopes ) {
		$out = array();
		foreach ( array_merge( array( 'read', 'write', 'reset' ), Access::EXPANDED_OPERATIONS ) as $op ) {
			if ( in_array( 'mcp:' . $op, $scopes, true ) ) {
				$out[] = $op; }
		}
		return $out;
	}
	public static function supported_scopes(): array {
		return array_merge( array( 'mcp:read', 'mcp:write', 'mcp:reset' ), array_map(
			static function ( $operation ) { return 'mcp:' . $operation; },
			Access::EXPANDED_OPERATIONS
		), array( 'offline_access' ) );
	}

	/**
	 * Handles scopes.
	 *
	 * @param mixed $raw Method input.
	 * @return mixed Method result.
	 */
	public static function scopes( $raw ) {
		if ( ! is_string( $raw ) || strlen( $raw ) > 200 ) {
			return OAuthStore::error( 'invalid_scope' ); }
		$values = array_values( array_unique( preg_split( '/ +/', trim( $raw ), -1, PREG_SPLIT_NO_EMPTY ) ) );
		$known  = self::supported_scopes();
		if ( array_diff( $values, $known ) || ! in_array( 'mcp:read', $values, true ) || ( in_array( 'mcp:reset', $values, true ) && ! in_array( 'mcp:write', $values, true ) ) ) {
			return OAuthStore::error( 'invalid_scope' ); }
		return array_values( array_intersect( $known, $values ) );
	}
	/**
	 * Handles permitted.
	 *
	 * @param mixed $id Method input.
	 * @param mixed $user_id Method input.
	 * @return mixed Method result.
	 */
	public static function permitted( $id, $user_id ) {
		$r = self::get( $id );
		$p = self::policy( $id );
		if ( ! $r || is_wp_error( $p ) || ! in_array( 'read', $p['operations'], true ) || ! get_userdata( $user_id ) ) {
			return OAuthStore::error( 'access_denied', 403 ); }
		if ( ! user_can( $user_id, $r['capability'] ) ) {
			$error = OAuthStore::error( 'access_denied', 403 );
			$error->add_data( array( 'status' => 403, 'switch_account' => true ) );
			return $error;
		}
		return $p;
	}
}
