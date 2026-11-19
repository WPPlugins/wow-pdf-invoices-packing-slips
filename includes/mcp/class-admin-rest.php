<?php
/** Cookie-authenticated WowInvoice AI Tools controls. */

namespace WINV\Includes\Mcp;

defined( 'ABSPATH' ) || exit;

final class AdminRest {
	public static function register() {
		$routes = array(
			'/mcp' => array(
				array( 'methods' => 'GET', 'callback' => array( self::class, 'status' ), 'permission_callback' => array( self::class, 'permission' ) ),
				array( 'methods' => 'POST', 'callback' => array( self::class, 'save' ), 'permission_callback' => array( self::class, 'permission' ) ),
			),
			'/mcp/connections/(?P<id>[a-f0-9-]{36})/revoke' => array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'revoke' ),
				'permission_callback' => array( self::class, 'permission' ),
			),
		);
		foreach ( $routes as $route => $endpoints ) {
			register_rest_route( 'winv/v1', $route, $endpoints );
		}
	}

	public static function permission( $request ) {
		if ( ! get_current_user_id() ) {
			return Access::error( 'authentication_required', 401 );
		}
		if ( $request->get_header( 'authorization' ) || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( (string) $request->get_header( 'x-wp-nonce' ), 'wp_rest' ) ) {
			return Access::error( 'permission_denied', 403 );
		}
		return true;
	}

	private static function revision( $policy ) {
		return hash( 'sha256', wp_json_encode( $policy ) );
	}

	public static function status() {
		$policy         = Access::policy();
		$allowed        = Access::operations( $policy['mode'] );
		$required_modes = array();
		foreach ( array( 'read', 'write', 'full' ) as $mode ) {
			$required_modes += array_fill_keys( Access::operations( $mode ), $mode );
		}

		$tools    = array();
		$licensed = null;
		foreach ( Abilities::definitions() as $name => $tool ) {
			$operation = $tool['operation'];
			$scopes    = array( 'mcp:read' );
			if ( 'reset' === $operation ) {
				$scopes[] = 'mcp:write';
			}
			if ( 'read' !== $operation ) {
				$scopes[] = 'mcp:' . $operation;
			}
			$row = array(
				'name'         => 'wowinvoice-' . $name,
				'description'  => $tool['summary'] ?? $tool['description'],
				'requiredMode' => $required_modes[ $operation ] ?? null,
				'oauthScopes'  => $scopes,
				'enabled'      => in_array( $operation, $allowed, true ),
			);
			if ( 'export' === $operation ) {
				$licensed                = $licensed ?? TemplateCatalog::licensed();
				$row['proLicenseActive'] = $licensed;
			}
			$tools[] = $row;
		}

		return new \WP_REST_Response(
			array(
				'mode'        => $policy['mode'],
				'revision'    => self::revision( $policy ),
				'endpoint'    => rest_url( 'winv/mcp' ),
				'readiness'   => Server::readiness(),
				'tools'       => $tools,
				'connections' => OAuthBridge::connections() ?: array(),
				'activity'    => Activity::recent(),
			),
			200,
			array( 'Cache-Control' => 'no-store, private' )
		);
	}

	public static function save( $request ) {
		$input = $request->get_json_params();
		if ( ! is_array( $input ) || count( $input ) !== 2 || ! in_array( $input['mode'] ?? null, array( 'off', 'read', 'write', 'full' ), true ) || ! is_string( $input['expectedRevision'] ?? null ) ) {
			return Access::error( 'invalid_input' );
		}

		return OAuthStore::lock(
			static function () use ( $input ) {
				wp_cache_delete( Access::OPTION, 'options' );
				wp_cache_delete( 'notoptions', 'options' );
				$current = Access::policy();
				if ( ! hash_equals( self::revision( $current ), $input['expectedRevision'] ) ) {
					return Access::error( 'revision_conflict', 409 );
				}
				$mode = $input['mode'];
				if ( $mode === $current['mode'] ) {
					return self::status();
				}
				if ( 'off' !== $mode && ( ! Server::readiness()['ready'] || ( ! OAuthStore::ready() && ! OAuthStore::install() ) ) ) {
					return Access::error( 'dependency_unavailable', 503 );
				}
				$policy = array(
					'mode'       => $mode,
					'generation' => $current['generation'] + ( 'off' === $mode ? 1 : 0 ),
				);
				if ( ! update_option( Access::OPTION, $policy, false ) ) {
					return Access::error( 'operation_failed', 500 );
				}
				if ( 'off' === $mode ) {
					// The generation change rejects old grants even if the revoke query fails.
					$revoked = OAuthBridge::invalidate();
					if ( false === $revoked || is_wp_error( $revoked ) ) {
						return Access::error( 'operation_failed', 500 );
					}
				}
				if ( ! wp_next_scheduled( 'winv_mcp_cleanup' ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'winv_mcp_cleanup' );
				}
				return self::status();
			}
		);
	}

	public static function revoke( $request ) {
		$result = OAuthBridge::revoke( $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $result ? self::status() : Access::error( 'operation_failed', 500 );
	}
}
