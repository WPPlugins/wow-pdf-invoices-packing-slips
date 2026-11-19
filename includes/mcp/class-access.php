<?php
/** Administrator authentication and live site policy for WowInvoice MCP. */

namespace WINV\Includes\Mcp;

defined( 'ABSPATH' ) || exit;

final class Access {
	public const OPTION = 'winv_mcp_settings';

	private const APPLICATION_PASSWORD_PREFIX = 'app-password:';

	private static $application_user = 0;
	private static $application_password_uuid = '';

	public static function record_application_password( $user, $item ) {
		$uuid                            = $item['uuid'] ?? '';
		self::$application_user          = (int) $user->ID;
		self::$application_password_uuid = is_string( $uuid ) && wp_is_uuid( $uuid, 4 ) ? $uuid : '';
	}

	public static function policy() {
		$policy = (array) get_option( self::OPTION, array() );
		$mode   = $policy['mode'] ?? 'off';
		return array(
			'mode'       => is_string( $mode ) && in_array( $mode, array( 'off', 'read', 'write', 'full' ), true ) ? $mode : 'off',
			'generation' => max( 1, (int) ( $policy['generation'] ?? 1 ) ),
		);
	}

	public const EXPANDED_OPERATIONS = array( 'configure', 'private-documents', 'order-activity', 'export' );

	public static function operations( $mode ) {
		$modes = array(
			'off'   => array(),
			'read'  => array( 'read' ),
			'write' => array( 'read', 'write' ),
			'full'  => array_merge( array( 'read', 'write', 'reset' ), self::EXPANDED_OPERATIONS ),
		);
		return $modes[ $mode ] ?? array();
	}

	public static function error( $code, $status = 400 ) {
		$messages = array(
			'authentication_required' => 'Connect with OAuth or a WordPress application password.',
			'permission_denied'       => 'This request is not authorized.',
			'access_mode'             => 'The current WowInvoice AI Tools access mode does not allow this operation.',
			'insufficient_scope'      => 'Reconnect and approve the scope required for this operation.',
			'dependency_unavailable'  => 'WowInvoice MCP requirements are unavailable.',
			'invalid_input'           => 'Check the declared input fields.',
			'not_found'               => 'The order or document type is unavailable.',
			'document_unavailable'    => 'The document is not enabled or cannot be generated for this order.',
			'revision_conflict'       => 'Read the current state before retrying.',
			'operation_failed'        => 'The operation could not be completed.',
			'private_storage'          => 'Configure WINV_PRIVATE_TEMP_DIR outside web-served directories before generating documents.',
			'render_failed'            => 'The PDF render failed. Check document status before retrying.',
		);
		return new \WP_Error( $code, $messages[ $code ] ?? $messages['operation_failed'], array( 'status' => $status ) );
	}

	/**
	 * Return the authorized user ID without setting the global user during REST dispatch.
	 */
	public static function check( $operation, $request = null ) {
		$principal = self::authorize( $operation, $request );
		return is_wp_error( $principal ) ? $principal : $principal['user_id'];
	}

	public static function authorize( $operation, $request = null ) {
		$request = $request ?? Server::current_request();
		if ( ! $request || Server::ROUTE !== $request->get_route() ) {
			return self::error( 'authentication_required', 401 );
		}

		$origin         = $request->get_header( 'origin' );
		$site           = wp_parse_url( home_url() );
		$allowed_origin = $site['scheme'] . '://' . $site['host'] . ( isset( $site['port'] ) ? ':' . $site['port'] : '' );
		if ( $origin && ! hash_equals( $allowed_origin, $origin ) ) {
			return self::error( 'permission_denied', 403 );
		}

		$authorization = $request->get_header( 'authorization' ) ?? '';
		if ( 0 === stripos( $authorization, 'Bearer ' ) ) {
			$principal = OAuthBridge::resolve( $request );
			if ( is_wp_error( $principal ) ) {
				return $principal;
			}
			$user_id = $principal['user_id'];
		} else {
			$user_id = get_current_user_id();
			if ( ! $user_id || self::$application_user !== $user_id || ! self::$application_password_uuid || ( $authorization && 0 !== stripos( $authorization, 'Basic ' ) ) ) {
				return self::error( 'authentication_required', 401 );
			}
			if ( ! is_ssl() && 'local' !== wp_get_environment_type() ) {
				return self::error( 'permission_denied', 403 );
			}
		}

		if ( ! user_can( $user_id, 'manage_options' ) ) {
			return self::error( 'permission_denied', 403 );
		}
		$policy = self::policy();
		$operations = self::operations( $policy['mode'] );
		if ( ! in_array( $operation, $operations, true ) ) {
			return self::error( 'access_mode', 403 );
		}
		if ( isset( $principal ) && ( $principal['generation'] !== $policy['generation'] || ! in_array( $operation, $principal['operations'], true ) ) ) {
			return self::error( 'insufficient_scope', 403 );
		}
		return array(
			'user_id'       => $user_id,
			'site_id'       => get_current_blog_id(),
			'connection_id' => $principal['connection_id'] ?? self::APPLICATION_PASSWORD_PREFIX . self::$application_password_uuid,
			'generation'    => $policy['generation'],
			'operations'    => $principal['operations'] ?? $operations,
		);
	}
	public static function still_authorized( array $principal, string $operation ): bool {
		$policy = self::policy();
		if ( get_current_blog_id() !== $principal['site_id'] || ! user_can( $principal['user_id'], 'manage_options' )
			|| $policy['generation'] !== $principal['generation'] || ! in_array( $operation, self::operations( $policy['mode'] ), true )
			|| ! in_array( $operation, $principal['operations'], true ) ) {
			return false;
		}
		$connection_id = $principal['connection_id'];
		if ( 0 === strpos( $connection_id, self::APPLICATION_PASSWORD_PREFIX ) ) {
			$uuid = substr( $connection_id, strlen( self::APPLICATION_PASSWORD_PREFIX ) );
			return null !== \WP_Application_Passwords::get_user_application_password( $principal['user_id'], $uuid );
		}
		return '' !== $connection_id && OAuthStore::allows_connection( $connection_id, $principal['user_id'], $operation );
	}

}
