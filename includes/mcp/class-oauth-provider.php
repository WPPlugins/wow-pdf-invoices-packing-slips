<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Plugin autoloader requires hyphenated class names.
/** WowInvoice OAuth provider entry point. @package WINV */
namespace WINV\Includes\Mcp;
defined( 'ABSPATH' ) || exit;
final class OAuthProvider {
	/**
	 * Handles hooks.
	 *
	 * @return void Method result.
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( OAuthEndpoints::class, 'register' ) );
		add_action( 'parse_request', array( OAuthEndpoints::class, 'well_known' ), 0 );
		add_action( 'admin_post_winv_mcp_oauth_authorize', array( OAuthConsent::class, 'authorize' ) );
		add_action( 'admin_post_nopriv_winv_mcp_oauth_authorize', array( OAuthConsent::class, 'login' ) );
		add_action( 'admin_post_winv_mcp_oauth_consent', array( OAuthConsent::class, 'submit' ) );
		add_action( 'admin_post_nopriv_winv_mcp_oauth_consent', array( OAuthConsent::class, 'deny_anonymous' ) );
	}
	/**
	 * Handles status.
	 *
	 * @return mixed Method result.
	 */
	public static function status() {
		return array(
			'ready'   => OAuthStore::ready(),
			'version' => '0.1.0',
			'issuer'  => OAuthEndpoints::issuer(),
		); }
	/**
	 * Handles principal.
	 *
	 * @param mixed $resource_id Method input.
	 * @param mixed $request Method input.
	 * @return mixed Method result.
	 */
	public static function principal( $resource_id, $request = null ) {
		$r             = OAuthResources::get( $resource_id );
		$authorization = $request ? $request->get_header( 'authorization' ) : ( $_SERVER['HTTP_AUTHORIZATION'] ?? '' );
		$path          = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
		$host          = strtolower( $_SERVER['HTTP_HOST'] ?? '' );
		$expected      = $r ? strtolower( wp_parse_url( $r['uri'], PHP_URL_HOST ) . ( wp_parse_url( $r['uri'], PHP_URL_PORT ) && 443 !== wp_parse_url( $r['uri'], PHP_URL_PORT ) ? ':' . wp_parse_url( $r['uri'], PHP_URL_PORT ) : '' ) ) : '';
		$host          = preg_replace( '/:443$/D', '', $host );
		if ( ! $request || '/winv/mcp' !== $request->get_route() || ! $r || ! hash_equals( $expected, $host ) || ! is_ssl() || wp_parse_url( $r['uri'], PHP_URL_PATH ) !== $path || ! preg_match( '/^(?i:Bearer) ([a-f0-9]{64})$/D', $authorization, $match ) ) {
			return OAuthStore::error( 'invalid_token', 401 ); }
		return OAuthStore::resolve( $match[1], $r['uri'] );
	}
	/**
	 * Handles challenge.
	 *
	 * @param mixed $resource_id Method input.
	 * @return mixed Method result.
	 */
	public static function challenge( $resource_id ) {
		if ( 'wowinvoice' !== $resource_id ) {
			return 'Bearer';
		}
		return 'Bearer resource_metadata="' . esc_url_raw( set_url_scheme( rest_url( 'winv/oauth/protected-resource' ), 'https' ), array( 'https' ) ) . '"';
	}
}
