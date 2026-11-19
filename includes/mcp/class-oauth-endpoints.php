<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Plugin autoloader requires hyphenated class names.
/** WowInvoice OAuth endpoints and issuer/resource-specific discovery. @package WINV */
namespace WINV\Includes\Mcp;
defined( 'ABSPATH' ) || exit;
final class OAuthEndpoints {
	/**
	 * Handles issuer.
	 *
	 * @return mixed Method result.
	 */
	public static function issuer() {
		return set_url_scheme( rest_url( 'winv/oauth' ), 'https' ); }
	/**
	 * Handles metadata.
	 *
	 * @return mixed Method result.
	 */
	public static function metadata() {
		$issuer = self::issuer();
		return array(
			'issuer'                                => $issuer,
			'authorization_endpoint'                => set_url_scheme( admin_url( 'admin-post.php?action=winv_mcp_oauth_authorize' ), 'https' ),
			'token_endpoint'                        => $issuer . '/token',
			'registration_endpoint'                 => $issuer . '/register',
			'revocation_endpoint'                   => $issuer . '/revoke',
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ),
			'scopes_supported'                      => OAuthResources::supported_scopes(),
			'client_id_metadata_document_supported' => true,
			'authorization_response_iss_parameter_supported' => true,
		);
	}
	/**
	 * Handles resource metadata.
	 *
	 * @param mixed $id Method input.
	 * @return mixed Method result.
	 */
	public static function resource_metadata( $id ) {
		$r = OAuthResources::get( $id );
		return $r ? array(
			'resource'                 => $r['uri'],
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'scopes_supported'         => OAuthResources::supported_scopes(),
			'resource_name'            => $r['name'] ?? $id,
		) : OAuthStore::error( 'invalid_target', 404 );
	}
	/**
	 * Handles register.
	 *
	 * @return void Method result.
	 */
	public static function register() {
		foreach ( array( 'token', 'register', 'revoke' ) as $path ) {
			register_rest_route(
				'winv/oauth',
				'/' . $path,
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => array( self::class, 'dispatch' ),
				)
			); }
		register_rest_route(
			'winv/oauth',
			'/.well-known/oauth-authorization-server',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'discovery' ),
			)
		);
		register_rest_route(
			'winv/oauth',
			'/protected-resource',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'resource_discovery' ),
			)
		);
		add_filter( 'rest_pre_dispatch', array( self::class, 'body_limit' ), 0, 3 );
	}
	/**
	 * Serve issuer-path discovery at the origin-root URLs from RFC 8414 and RFC 9728.
	 */
	public static function well_known() {
		$path = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
		if ( ! is_string( $path ) || 0 !== strpos( $path, '/.well-known/' ) ) {
			return;
		}
		$issuer_path   = wp_parse_url( self::issuer(), PHP_URL_PATH );
		$resource_path = wp_parse_url( rest_url( 'winv/mcp' ), PHP_URL_PATH );
		if ( '/.well-known/oauth-authorization-server' . $issuer_path === $path ) {
			$metadata = array( self::class, 'metadata' );
		} elseif ( '/.well-known/oauth-protected-resource' . $resource_path === $path ) {
			$metadata = static function () { return self::resource_metadata( 'wowinvoice' ); };
		} else {
			return;
		}

		$method   = $_SERVER['REQUEST_METHOD'] ?? '';
		$status   = 'GET' === $method ? self::available() : OAuthStore::error( 'invalid_request', 405 );
		$response = self::response( is_wp_error( $status ) ? $status : $metadata() );
		foreach ( $response->get_headers() as $name => $value ) {
			header( $name . ': ' . $value );
		}
		wp_send_json( $response->get_data(), $response->get_status() );
	}

	/**
	 * Handles body limit.
	 *
	 * @param mixed $response Method input.
	 * @param mixed $server Method input.
	 * @param mixed $request Method input.
	 * @return mixed Method result.
	 */
	public static function body_limit( $response, $server, $request ) {
		if ( 0 !== strpos( $request->get_route(), '/winv/oauth/' ) ) {
			return $response; }
		if ( strlen( $request->get_body() ) > 16384 ) {
			return self::response( OAuthStore::error( 'invalid_request', 413 ) ); }
		return $response;
	}
	/**
	 * Handles response.
	 *
	 * @param mixed $value Method input.
	 * @param mixed $status Method input.
	 * @return mixed Method result.
	 */
	public static function response( $value, $status = 200 ) {
		if ( is_wp_error( $value ) ) {
			$status = $value->get_error_data()['status'] ?? 400;
			$value  = array(
				'error'             => $value->get_error_code(),
				'error_description' => $value->get_error_message(),
			); }
		return new \WP_REST_Response(
			$value,
			$status,
			array(
				'Cache-Control'          => 'no-store, private',
				'Pragma'                 => 'no-cache',
				'X-Content-Type-Options' => 'nosniff',
				'Referrer-Policy'        => 'no-referrer',
			)
		);
	}
	/**
	 * Handles available.
	 *
	 * @return mixed Method result.
	 */
	private static function available() {
		if ( ! is_ssl() ) {
			return OAuthStore::error( 'https_required', 400 ); }
		return Server::readiness()['ready'] && OAuthBridge::ready() && 'off' !== Access::policy()['mode']
			? true
			: OAuthStore::error( 'temporarily_unavailable', 503 );
	}
	/**
	 * Handles discovery.
	 *
	 * @param mixed $request Method input.
	 * @return mixed Method result.
	 */
	public static function discovery( $request ) {
		$ok = self::available();
		if ( is_wp_error( $ok ) ) {
			return self::response( $ok ); }
		return self::response( self::metadata() );
	}
	/**
	 * Handles resource discovery.
	 *
	 * @return mixed Method result.
	 */
	public static function resource_discovery() {
		$ok = self::available();
		if ( is_wp_error( $ok ) ) {
			return self::response( $ok ); }
		return self::response( self::resource_metadata( 'wowinvoice' ) );
	}
	/**
	 * Handles dispatch.
	 *
	 * @param mixed $request Method input.
	 * @return mixed Method result.
	 */
	public static function dispatch( $request ) {
		$ok = self::available();
		if ( is_wp_error( $ok ) ) {
			return self::response( $ok ); }
		$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
		if ( true !== OAuthStore::limit( 'oauth-global', 1000, 60 ) || true !== OAuthStore::limit( 'oauth-ip:' . $ip, 60, 60 ) ) {
			return self::response( OAuthStore::error( 'temporarily_unavailable', 429 ) ); }
		if ( $request->get_header( 'authorization' ) ) {
			return self::response( OAuthStore::error( 'invalid_client', 401 ) ); }
		$params = $request->is_json_content_type() ? $request->get_json_params() : $request->get_body_params();
		if ( ! is_array( $params ) || strlen( wp_json_encode( $params ) ) > 16384 ) {
			return self::response( OAuthStore::error( 'invalid_request' ) ); }
		foreach ( $params as $key => $value ) {
			if ( in_array( $key, array( 'client_id', 'grant_type', 'code', 'code_verifier', 'redirect_uri', 'resource', 'scope', 'refresh_token', 'token', 'token_type_hint' ), true ) && ( ! is_string( $value ) || strlen( $value ) > 2048 ) ) {
				return self::response( OAuthStore::error( 'invalid_request' ) ); }
		}
		$route = $request->get_route();
		if ( '/winv/oauth/register' === $route ) {
			if ( true !== OAuthStore::limit( 'registration-global', 100, 600 ) || true !== OAuthStore::limit( 'registration-ip:' . $ip, 10, 600 ) ) {
				return self::response( OAuthStore::error( 'temporarily_unavailable', 429 ) ); }
			if ( ! is_array( $params['grant_types'] ?? array() ) || ! is_array( $params['response_types'] ?? array() ) ) {
				return self::response( OAuthStore::error( 'invalid_client_metadata' ) ); }
			$client = OAuthClientRegistry::create( $params );
			return self::response(
				is_wp_error( $client ) ? $client : array(
					'client_id'                  => $client['client_id'],
					'client_id_issued_at'        => (int) $client['created_at'],
					'client_name'                => $client['name'],
					'redirect_uris'              => json_decode( $client['redirects'], true ),
					'token_endpoint_auth_method' => 'none',
					'grant_types'                => json_decode( $client['grant_types'], true ),
					'response_types'             => array( 'code' ),
				),
				is_wp_error( $client ) ? 400 : 201
			);
		}
		if ( '/winv/oauth/revoke' === $route ) {
			if ( empty( $params['client_id'] ) || empty( $params['token'] ) || array_diff( array_keys( $params ), array( 'client_id', 'token', 'token_type_hint' ) ) ) {
				return self::response( OAuthStore::error( 'invalid_request' ) ); }
			$revoked = OAuthStore::revoke_token( $params['token'], $params['client_id'] );
			if ( false === $revoked ) {
				$revoked = OAuthStore::error( 'temporarily_unavailable', 503 );
			}
			return self::response( is_wp_error( $revoked ) ? $revoked : (object) array() );
		}
		if ( array_diff( array_keys( $params ), array( 'grant_type', 'client_id', 'code', 'redirect_uri', 'code_verifier', 'resource', 'scope', 'refresh_token' ) ) ) {
			return self::response( OAuthStore::error( 'invalid_request' ) ); }
		if ( 'authorization_code' === ( $params['grant_type'] ?? '' ) ) {
			return self::response( OAuthStore::exchange( $params ) ); }
		if ( 'refresh_token' === ( $params['grant_type'] ?? '' ) ) {
			return self::response( OAuthStore::refresh( $params ) ); }
		return self::response( OAuthStore::error( 'unsupported_grant_type' ) );
	}
}
