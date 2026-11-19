<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Autoloader uses hyphenated class names.
/** Product-scoped OAuth integration facade. @package WINV */
namespace WINV\Includes\Mcp;
defined( 'ABSPATH' ) || exit;
final class OAuthBridge {
	/**
	 * Handles available.
	 *
	 * @return mixed Method result.
	 */
	public static function available() {
		return class_exists( OAuthProvider::class ) && class_exists( OAuthStore::class ); }
	/**
	 * Handles register.
	 *
	 * @return mixed Method result.
	 */
	public static function register() {
		if ( ! self::available() ) {
			return; }
		OAuthResources::register(
			'wowinvoice',
			array(
				'uri'        => set_url_scheme( rest_url( 'winv/mcp' ), 'https' ),
				'name'       => 'WowInvoice',
				'capability' => 'manage_options',
				'policy'     => static function () {
					$p = Access::policy();
					return array(
						'generation' => $p['generation'],
						'operations' => Access::operations( $p['mode'] ),
					);
				},
			)
		);
	}
	/**
	 * Handles ready.
	 *
	 * @return mixed Method result.
	 */
	public static function ready() {
		return self::available() && OAuthStore::ready() && (bool) get_option( 'permalink_structure' ) && (bool) OAuthResources::get( 'wowinvoice' ); }
	/**
	 * Handles resolve.
	 *
	 * @param mixed $request Method input.
	 * @return mixed Method result.
	 */
	public static function resolve( $request = null ) {
		if ( ! self::ready() ) {
			return Access::error( 'authentication_required', 401 ); }
		$p = OAuthProvider::principal( 'wowinvoice', $request );
		if ( is_wp_error( $p ) ) {
			return Access::error( 'authentication_required', 401 ); }
		return $p;
	}
	/**
	 * Handles challenge.
	 *
	 * @param mixed $response Method input.
	 * @param mixed $server Method input.
	 * @param mixed $request Method input.
	 * @return mixed Method result.
	 */
	public static function challenge( $response, $server, $request ) {
		if ( '/winv/mcp' !== $request->get_route() ) {
			return $response; }
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( 'Vary', 'Authorization, Origin' );
		$data               = $response->get_data();
		$insufficient_scope = 403 === $response->get_status() && is_array( $data ) && ( $data['code'] ?? null ) === 'insufficient_scope';
		if ( is_ssl() && self::ready() && 'off' !== Access::policy()['mode'] && ( 401 === $response->get_status() || $insufficient_scope ) ) {
			$operations = Access::operations( Access::policy()['mode'] );
			$scopes     = array_map(
				static function ( $operation ) {
					return 'mcp:' . $operation; },
				$operations
			);
			$challenge  = OAuthProvider::challenge( 'wowinvoice' ) . ( $insufficient_scope ? ', error="insufficient_scope"' : '' );
			$response->header( 'WWW-Authenticate', $challenge . ', scope="' . implode( ' ', $scopes ) . '"' ); }
		return $response;
	}
	/**
	 * Handles connections.
	 *
	 * @return mixed Method result.
	 */
	public static function connections() {
		return self::ready() ? OAuthStore::connections( 'wowinvoice' ) : array(); }
	/**
	 * Handles invalidate.
	 *
	 * @return mixed Method result.
	 */
	public static function invalidate() {
		return OAuthStore::ready() ? OAuthStore::invalidate( 'wowinvoice' ) : true; }
	/**
	 * Handles revoke.
	 *
	 * @param mixed $id Method input.
	 * @return mixed Method result.
	 */
	public static function revoke( $id ) {
		return self::ready() ? OAuthStore::revoke( $id, 'wowinvoice' ) : Access::error( 'dependency_unavailable', 503 ); }
}
