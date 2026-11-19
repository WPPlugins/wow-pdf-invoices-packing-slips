<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Plugin autoloader requires hyphenated class names.
/** Hash-only credentials and SQL-serialized authorization state. @package WINV */
namespace WINV\Includes\Mcp;
defined( 'ABSPATH' ) || exit;
final class OAuthStore {
	private static $locks = array();
	/**
	 * Handles table.
	 *
	 * @param mixed $suffix Method input.
	 * @return mixed Method result.
	 */
	public static function table( $suffix ) {
		global $wpdb;
		return $wpdb->prefix . 'winv_mcp_oauth_' . $suffix; }
	/**
	 * Handles error.
	 *
	 * @param mixed $code Method input.
	 * @param mixed $status Method input.
	 * @return mixed Method result.
	 */
	public static function error( $code, $status = 400 ) {
		return new \WP_Error( $code, 'OAuth request could not be authorized (' . $code . ').', array( 'status' => $status ) ); }
	/**
	 * Handles random.
	 *
	 * @return mixed Method result.
	 */
	public static function random() {
		return bin2hex( random_bytes( 32 ) ); }
	/**
	 * Handles hash.
	 *
	 * @param mixed $value Method input.
	 * @return mixed Method result.
	 */
	public static function hash( $value ) {
		return hash( 'sha256', $value ); }
	/**
	 * Handles pkce.
	 *
	 * @param mixed $verifier Method input.
	 * @return mixed Method result.
	 */
	public static function pkce( $verifier ) {
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); }
	/**
	 * Handles install.
	 *
	 * @return mixed Method result.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$definitions = array(
			'clients'      => 'identity_hash char(64) NOT NULL, client_id text NOT NULL, name varchar(120) NOT NULL, redirects longtext NOT NULL, kind varchar(12) NOT NULL, grant_types varchar(100) NOT NULL, expires_at bigint unsigned NOT NULL DEFAULT 0, created_at bigint unsigned NOT NULL, UNIQUE KEY identity_hash (identity_hash)',
			'transactions' => 'transaction_hash char(64) NOT NULL, user_id bigint unsigned NOT NULL, client_hash char(64) NOT NULL, redirect_uri text NOT NULL, client_state text NOT NULL, resource_id varchar(50) NOT NULL, resource_uri text NOT NULL, scope varchar(200) NOT NULL, generation bigint unsigned NOT NULL, challenge varchar(43) NOT NULL, expires_at bigint unsigned NOT NULL, used_at bigint unsigned NOT NULL DEFAULT 0, UNIQUE KEY transaction_hash (transaction_hash), KEY expires_at (expires_at)',
			'connections'  => 'public_id varchar(36) NOT NULL, user_id bigint unsigned NOT NULL, client_hash char(64) NOT NULL, resource_id varchar(50) NOT NULL, resource_uri text NOT NULL, scope varchar(200) NOT NULL, generation bigint unsigned NOT NULL, created_at bigint unsigned NOT NULL, revoked_at bigint unsigned NOT NULL DEFAULT 0, UNIQUE KEY public_id (public_id), KEY resource_state (resource_id,revoked_at), KEY user_id (user_id)',
			'codes'        => 'code_hash char(64) NOT NULL, connection_id bigint unsigned NOT NULL, client_hash char(64) NOT NULL, redirect_uri text NOT NULL, resource_uri text NOT NULL, challenge varchar(43) NOT NULL, expires_at bigint unsigned NOT NULL, used_at bigint unsigned NOT NULL DEFAULT 0, UNIQUE KEY code_hash (code_hash), KEY expires_at (expires_at)',
			'tokens'       => 'access_hash char(64) NOT NULL, refresh_hash char(64) DEFAULT NULL, connection_id bigint unsigned NOT NULL, scope varchar(200) NOT NULL, access_expires bigint unsigned NOT NULL, refresh_expires bigint unsigned NOT NULL, rotated_at bigint unsigned NOT NULL DEFAULT 0, created_at bigint unsigned NOT NULL, UNIQUE KEY access_hash (access_hash), UNIQUE KEY refresh_hash (refresh_hash), KEY connection_id (connection_id), KEY refresh_expires (refresh_expires)',
			'limits'       => 'identity_hash char(64) NOT NULL, window_id bigint unsigned NOT NULL, hits int unsigned NOT NULL, expires_at bigint unsigned NOT NULL, UNIQUE KEY identity_hash (identity_hash), KEY expires_at (expires_at)',
		);
		foreach ( $definitions as $suffix => $columns ) {
			$table   = self::table( $suffix );
			$collate = $wpdb->get_charset_collate();
			$columns = str_replace( ', ', ",\n", $columns );
			dbDelta( "CREATE TABLE {$table} (\nid bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n{$columns},\nPRIMARY KEY  (id)\n) {$collate};" );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				return false; }
		}
		update_option( 'winv_mcp_oauth_schema', '1', false );
		return true;
	}
	/**
	 * Handles ready.
	 *
	 * @return mixed Method result.
	 */
	public static function ready() {
		return '1' === get_option( 'winv_mcp_oauth_schema' ); }
	/**
	 * Handles lock.
	 *
	 * @param callable $work Method input.
	 * @param mixed    $timeout Method input.
	 * @return mixed Method result.
	 */
	public static function lock( callable $work, $timeout = 5 ) {
		global $wpdb;
		$name = 'winv-oauth:' . substr( self::hash( DB_HOST . '|' . DB_NAME . '|' . $wpdb->prefix ), 0, 53 );
		if ( ! empty( self::$locks[ $name ] ) ) {
			return $work(); }
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,%d)', $name, $timeout ) ) ) {
			return self::error( 'temporarily_unavailable', 503 ); }
		self::$locks[ $name ] = true;
		try {
			return $work();
		} finally {
			unset( self::$locks[ $name ] );
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); }
	}
	/**
	 * Handles one.
	 *
	 * @param mixed $table Method input.
	 * @param mixed $column Method input.
	 * @param mixed $value Method input.
	 * @return mixed Method result.
	 */
	private static function one( $table, $column, $value ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %s', self::table( $table ), $column, $value ), ARRAY_A );
	}
	/**
	 * Handles connection.
	 *
	 * @param mixed $id Method input.
	 * @return mixed Method result.
	 */
	public static function connection( $id ) {
		return self::one( 'connections', 'id', $id ); }
	/** Recheck the initiating OAuth grant for background work and private file access. */
	public static function allows_connection( string $public_id, int $user_id, string $operation ): bool {
		if ( ! self::ready() ) {
			return false;
		}
		$grant = self::one( 'connections', 'public_id', $public_id );
		return $grant && (int) $grant['user_id'] === $user_id && 'wowinvoice' === $grant['resource_id']
			&& ! is_wp_error( self::valid_connection( $grant ) ) && in_array( 'mcp:' . $operation, explode( ' ', $grant['scope'] ), true );
	}

	/**
	 * Handles valid connection.
	 *
	 * @param mixed $grant Method input.
	 * @return mixed Method result.
	 */
	private static function valid_connection( $grant ) {
		if ( ! $grant || $grant['revoked_at'] || (int) $grant['created_at'] + 90 * DAY_IN_SECONDS <= time() ) {
			return self::error( 'invalid_grant' ); }
		$r      = OAuthResources::get( $grant['resource_id'] );
		$policy = OAuthResources::permitted( $grant['resource_id'], (int) $grant['user_id'] );
		if ( ! $r || is_wp_error( $policy ) || ! hash_equals( $r['uri'], $grant['resource_uri'] ) || (int) $policy['generation'] !== (int) $grant['generation'] ) {
			return self::error( 'invalid_grant' ); }
		return $policy;
	}
	/**
	 * Handles begin.
	 *
	 * @param array $client Method input.
	 * @param array $args Method input.
	 * @param mixed $user_id Method input.
	 * @return mixed Method result.
	 */
	public static function begin( array $client, array $args, $user_id ) {
		$resource = OAuthResources::by_uri( $args['resource'] ?? '' );
		if ( ! $resource ) {
			return self::error( 'invalid_target' ); }
		$scope = OAuthResources::scopes( $args['scope'] ?? 'mcp:read' );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		// Validate the complete request before offering to resume it under a different account.
		if ( 'S256' !== ( $args['code_challenge_method'] ?? '' ) || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $args['code_challenge'] ?? '' ) || ! OAuthClientRegistry::redirect_matches( $client, $args['redirect_uri'] ?? '' ) || ! is_string( $args['state'] ?? '' ) || strlen( $args['state'] ?? '' ) > 512 ) {
			return self::error( 'invalid_request' ); }
		$policy = OAuthResources::permitted( $resource['id'], $user_id );
		if ( is_wp_error( $policy ) ) {
			return $policy; }
		$grants = json_decode( $client['grant_types'], true );
		$scope  = array_values(
			array_filter(
				$scope,
				static function ( $s ) use ( $policy, $grants ) {
					if ( 'offline_access' === $s ) {
						return is_array( $grants ) && in_array( 'refresh_token', $grants, true ); }
					return in_array( substr( $s, 4 ), $policy['operations'], true );
				}
			)
		);
		if ( ! in_array( 'mcp:read', $scope, true ) ) {
			return self::error( 'invalid_scope' ); }
		return self::lock(
			static function () use ( $client, $args, $user_id, $resource, $scope, $policy ) {
				global $wpdb;
				$token = self::random();
				$row   = array(
					'transaction_hash' => self::hash( $token ),
					'user_id'          => $user_id,
					'client_hash'      => $client['identity_hash'],
					'redirect_uri'     => $args['redirect_uri'],
					'client_state'     => $args['state'] ?? '',
					'resource_id'      => $resource['id'],
					'resource_uri'     => $resource['uri'],
					'scope'            => implode( ' ', $scope ),
					'generation'       => $policy['generation'],
					'challenge'        => $args['code_challenge'],
					'expires_at'       => time() + 600,
				);
				if ( false === $wpdb->insert( self::table( 'transactions' ), $row ) ) {
					return self::error( 'server_error', 500 ); }
				return array(
					'transaction' => $token,
					'data'        => $row,
					'client'      => $client,
				);
			}
		);
	}
	/**
	 * Handles consent.
	 *
	 * @param mixed $transaction Method input.
	 * @param array $approved Method input.
	 * @param mixed $nonce Method input.
	 * @return mixed Method result.
	 */
	public static function consent( $transaction, array $approved, $nonce ) {
		if ( ! get_current_user_id() || ! wp_verify_nonce( $nonce, 'winv_mcp_oauth_consent_' . $transaction ) ) {
			return self::error( 'access_denied', 403 ); }
		return self::lock(
			static function () use ( $transaction, $approved ) {
				global $wpdb;
				$row = self::one( 'transactions', 'transaction_hash', self::hash( $transaction ) );
				if ( ! $row || $row['used_at'] || (int) $row['expires_at'] <= time() || get_current_user_id() !== (int) $row['user_id'] ) {
					return self::error( 'invalid_request' ); }
				$p = OAuthResources::permitted( $row['resource_id'], get_current_user_id() );
				if ( is_wp_error( $p ) || (int) $p['generation'] !== (int) $row['generation'] ) {
					return self::error( 'access_denied', 403 ); }
				if ( $approved ) {
					$scopes = OAuthResources::scopes( implode( ' ', $approved ) );
					if ( is_wp_error( $scopes ) || array_diff( $scopes, explode( ' ', $row['scope'] ) ) || array_diff( OAuthResources::scopes_to_operations( $scopes ), $p['operations'] ) ) {
						return self::error( 'invalid_scope' ); }
				}
				$used = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET used_at = %d WHERE id = %d AND used_at = 0', self::table( 'transactions' ), time(), $row['id'] ) );
				if ( 1 !== $used ) {
					return self::error( 'invalid_request' ); }
				$return = array(
					'redirect_uri' => $row['redirect_uri'],
					'state'        => $row['client_state'],
				);
				if ( ! $approved ) {
					return array_merge( $return, array( 'error' => 'access_denied' ) ); }
				$grant = array(
					'public_id'    => wp_generate_uuid4(),
					'user_id'      => $row['user_id'],
					'client_hash'  => $row['client_hash'],
					'resource_id'  => $row['resource_id'],
					'resource_uri' => $row['resource_uri'],
					'scope'        => implode( ' ', $scopes ),
					'generation'   => $row['generation'],
					'created_at'   => time(),
				);
				if ( false === $wpdb->insert( self::table( 'connections' ), $grant ) ) {
					return self::error( 'server_error', 500 ); }
				$connection_id = $wpdb->insert_id;
				$code          = self::random();
				$record        = array(
					'code_hash'     => self::hash( $code ),
					'connection_id' => $connection_id,
					'client_hash'   => $row['client_hash'],
					'redirect_uri'  => $row['redirect_uri'],
					'resource_uri'  => $row['resource_uri'],
					'challenge'     => $row['challenge'],
					'expires_at'    => time() + 60,
				);
				if ( false === $wpdb->insert( self::table( 'codes' ), $record ) ) {
					self::revoke_id( $connection_id );
					return self::error( 'server_error', 500 ); }
				return array_merge( $return, array( 'code' => $code ) );
			}
		);
	}
	/**
	 * Handles exchange.
	 *
	 * @param array $args Method input.
	 * @return mixed Method result.
	 */
	public static function exchange( array $args ) {
		return self::lock(
			static function () use ( $args ) {
				global $wpdb;
				$code     = self::one( 'codes', 'code_hash', self::hash( (string) ( $args['code'] ?? '' ) ) );
				$verifier = $args['code_verifier'] ?? '';
				if ( ! $code || $code['used_at'] || (int) $code['expires_at'] <= time() || ! is_string( $verifier ) || ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/D', $verifier ) || ! hash_equals( $code['challenge'], self::pkce( $verifier ) ) || ! hash_equals( $code['client_hash'], self::hash( (string) ( $args['client_id'] ?? '' ) ) ) || ! hash_equals( $code['redirect_uri'], (string) ( $args['redirect_uri'] ?? '' ) ) || ! hash_equals( $code['resource_uri'], (string) ( $args['resource'] ?? '' ) ) ) {
					return self::error( 'invalid_grant' ); }
				$grant = self::connection( $code['connection_id'] );
				if ( is_wp_error( self::valid_connection( $grant ) ) ) {
					return self::error( 'invalid_grant' ); }
				$used = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET used_at = %d WHERE id = %d AND used_at = 0', self::table( 'codes' ), time(), $code['id'] ) );
				if ( 1 !== $used ) {
					return self::error( 'invalid_grant' ); }
				return self::issue( $grant, explode( ' ', $grant['scope'] ) );
			}
		);
	}
	/**
	 * Handles issue.
	 *
	 * @param array $grant Method input.
	 * @param array $scopes Method input.
	 * @return mixed Method result.
	 */
	private static function issue( array $grant, array $scopes ) {
		global $wpdb;
		$access  = self::random();
		$refresh = in_array( 'offline_access', $scopes, true ) ? self::random() : null;
		$expiry  = min( time() + 30 * DAY_IN_SECONDS, (int) $grant['created_at'] + 90 * DAY_IN_SECONDS );
		$row     = array(
			'access_hash'     => self::hash( $access ),
			'refresh_hash'    => $refresh ? self::hash( $refresh ) : null,
			'connection_id'   => $grant['id'],
			'scope'           => implode( ' ', $scopes ),
			'access_expires'  => time() + HOUR_IN_SECONDS,
			'refresh_expires' => $refresh ? $expiry : time() + HOUR_IN_SECONDS,
			'created_at'      => time(),
		);
		if ( false === $wpdb->insert( self::table( 'tokens' ), $row ) ) {
			self::revoke_id( $grant['id'] );
			return self::error( 'server_error', 500 ); }
		$result = array(
			'access_token' => $access,
			'token_type'   => 'Bearer',
			'expires_in'   => HOUR_IN_SECONDS,
			'scope'        => implode( ' ', $scopes ),
		);
		if ( $refresh ) {
			$result['refresh_token'] = $refresh; }
		return $result;
	}
	/**
	 * Handles refresh.
	 *
	 * @param array $args Method input.
	 * @return mixed Method result.
	 */
	public static function refresh( array $args ) {
		return self::lock(
			static function () use ( $args ) {
				global $wpdb;
				$row = self::one( 'tokens', 'refresh_hash', self::hash( (string) ( $args['refresh_token'] ?? '' ) ) );
				if ( ! $row ) {
					return self::error( 'invalid_grant' ); }
				$grant = self::connection( $row['connection_id'] );
				if ( ! $grant || ! hash_equals( $grant['client_hash'], self::hash( (string) ( $args['client_id'] ?? '' ) ) ) || ! hash_equals( $grant['resource_uri'], (string) ( $args['resource'] ?? '' ) ) ) {
					return self::error( 'invalid_grant' ); }
				if ( $row['rotated_at'] ) {
					self::revoke_id( $grant['id'] );
					return self::error( 'invalid_grant' ); }
				$p = self::valid_connection( $grant );
				if ( is_wp_error( $p ) || (int) $row['refresh_expires'] <= time() ) {
					return self::error( 'invalid_grant' ); }
				$old_scopes = explode( ' ', $row['scope'] );
				$scopes     = OAuthResources::scopes( $args['scope'] ?? $row['scope'] );
				if ( is_wp_error( $scopes ) || array_diff( $scopes, $old_scopes ) || array_diff( $scopes, explode( ' ', $grant['scope'] ) ) ) {
					return self::error( 'invalid_scope' ); }
				$allowed = array_merge(
					array_map(
						static function ( $op ) {
							return 'mcp:' . $op;
						},
						$p['operations']
					),
					array( 'offline_access' )
				);
				if ( isset( $args['scope'] ) && array_diff( $scopes, $allowed ) ) {
					return self::error( 'invalid_scope' ); }
				$scopes = array_values( array_intersect( $scopes, $allowed ) );
				$used   = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET rotated_at = %d WHERE id = %d AND rotated_at = 0', self::table( 'tokens' ), time(), $row['id'] ) );
				if ( 1 !== $used ) {
					self::revoke_id( $grant['id'] );
					return self::error( 'invalid_grant' ); }
				return self::issue( $grant, $scopes );
			}
		);
	}
	/**
	 * Handles resolve.
	 *
	 * @param mixed $access Method input.
	 * @param mixed $resource_uri Method input.
	 * @return mixed Method result.
	 */
	public static function resolve( $access, $resource_uri ) {
		if ( ! is_string( $access ) || ! preg_match( '/^[a-f0-9]{64}$/D', $access ) ) {
			return self::error( 'invalid_token', 401 ); }
		$row = self::one( 'tokens', 'access_hash', self::hash( $access ) );
		if ( ! $row || (int) $row['access_expires'] <= time() ) {
			return self::error( 'invalid_token', 401 ); }
		$grant = self::connection( $row['connection_id'] );
		if ( ! $grant || ! hash_equals( $grant['resource_uri'], $resource_uri ) || is_wp_error( self::valid_connection( $grant ) ) ) {
			return self::error( 'invalid_token', 401 ); }
		$scopes = array_values( array_intersect( explode( ' ', $row['scope'] ), explode( ' ', $grant['scope'] ) ) );
		return array(
			'user_id'       => (int) $grant['user_id'],
			'connection_id' => $grant['public_id'],
			'resource'      => $grant['resource_uri'],
			'operations'    => OAuthResources::scopes_to_operations( $scopes ),
			'generation'    => (int) $grant['generation'],
		);
	}
	/**
	 * Handles revoke id.
	 *
	 * @param mixed $id Method input.
	 * @return mixed Method result.
	 */
	private static function revoke_id( $id ) {
		global $wpdb;
		return $wpdb->update( self::table( 'connections' ), array( 'revoked_at' => time() ), array( 'id' => $id ) ); }
	/**
	 * Handles revoke.
	 *
	 * @param mixed $public_id Method input.
	 * @param mixed $resource_id Method input.
	 * @return mixed Method result.
	 */
	public static function revoke( $public_id, $resource_id ) {
		return self::lock(
			static function () use ( $public_id, $resource_id ) {
				$grant = self::one( 'connections', 'public_id', $public_id );
				if ( ! $grant || $grant['resource_id'] !== $resource_id ) {
					return self::error( 'invalid_request', 404 ); }
				return false !== self::revoke_id( $grant['id'] );
			}
		);
	}
	/**
	 * Handles revoke token.
	 *
	 * @param mixed $token Method input.
	 * @param mixed $client_id Method input.
	 * @return mixed Method result.
	 */
	public static function revoke_token( $token, $client_id ) {
		return self::lock(
			static function () use ( $token, $client_id ) {
				$row = self::one( 'tokens', 'access_hash', self::hash( $token ) );
				if ( ! $row ) {
					$row = self::one( 'tokens', 'refresh_hash', self::hash( $token ) ); }
				if ( $row ) {
					$grant = self::connection( $row['connection_id'] );
					if ( $grant && hash_equals( $grant['client_hash'], self::hash( $client_id ) ) ) {
								return false !== self::revoke_id( $grant['id'] ); }
				}
				return true;
			}
		);
	}
	/**
	 * Handles invalidate.
	 *
	 * @param mixed $resource_id Method input.
	 * @return mixed Method result.
	 */
	public static function invalidate( $resource_id ) {
		return self::lock(
			static function () use ( $resource_id ) {
				global $wpdb;
				return $wpdb->query( $wpdb->prepare( 'UPDATE %i SET revoked_at = %d WHERE resource_id = %s AND revoked_at = 0', self::table( 'connections' ), time(), $resource_id ) );
			}
		);
	}
	/**
	 * Handles connections.
	 *
	 * @param mixed $resource_id Method input.
	 * @return mixed Method result.
	 */
	public static function connections( $resource_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT c.public_id,c.user_id,c.scope,c.created_at,c.revoked_at,k.name AS client_name FROM %i c LEFT JOIN %i k ON c.client_hash = k.identity_hash WHERE c.resource_id = %s ORDER BY c.id DESC LIMIT 100', self::table( 'connections' ), self::table( 'clients' ), $resource_id ), ARRAY_A );
	}
	/**
	 * Handles limit.
	 *
	 * @param mixed $key Method input.
	 * @param mixed $max Method input.
	 * @param mixed $seconds Method input.
	 * @return mixed Method result.
	 */
	public static function limit( $key, $max, $seconds ) {
		return self::lock(
			static function () use ( $key, $max, $seconds ) {
				global $wpdb;
				$table  = self::table( 'limits' );
				$hash   = hash_hmac( 'sha256', $key, wp_salt( 'auth' ) );
				$window = (int) floor( time() / $seconds );
				$ok     = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (identity_hash,window_id,hits,expires_at) VALUES (%s,%d,1,%d) ON DUPLICATE KEY UPDATE hits = IF(window_id = VALUES(window_id), hits + 1, 1), window_id = VALUES(window_id), expires_at = VALUES(expires_at)', $table, $hash, $window, time() + 2 * $seconds ) );
				$hits   = $wpdb->get_var( $wpdb->prepare( 'SELECT hits FROM %i WHERE identity_hash = %s', $table, $hash ) );
				return false !== $ok && null !== $hits && (int) $hits <= $max;
			}
		);
	}
	/**
	 * Handles cleanup.
	 *
	 * @return mixed Method result.
	 */
	public static function cleanup() {
		return self::lock(
			static function () {
				global $wpdb;
				foreach ( array(
					'transactions' => 'expires_at',
					'codes'        => 'expires_at',
					'tokens'       => 'refresh_expires',
					'limits'       => 'expires_at',
				) as $table => $column ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i < %d LIMIT 200', self::table( $table ), $column, time() ) ); }
				// Retain revoked history for 30 days and bounded grant history for 90 days.
				$expired = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE created_at < %d OR (revoked_at > 0 AND revoked_at < %d) LIMIT 200', self::table( 'connections' ), time() - 90 * DAY_IN_SECONDS, time() - 30 * DAY_IN_SECONDS ) );
				foreach ( $expired as $id ) {
					foreach ( array( 'codes', 'tokens' ) as $table ) {
						$wpdb->delete( self::table( $table ), array( 'connection_id' => $id ), array( '%d' ) );
					}
					$wpdb->delete( self::table( 'connections' ), array( 'id' => $id ), array( '%d' ) );
				}
				$abandoned = $wpdb->get_col( $wpdb->prepare( 'SELECT c.id FROM %i c WHERE c.expires_at > 0 AND c.expires_at <= %d AND NOT EXISTS (SELECT 1 FROM %i g WHERE g.client_hash = c.identity_hash) AND NOT EXISTS (SELECT 1 FROM %i t WHERE t.client_hash = c.identity_hash AND t.expires_at > %d AND t.used_at = 0) LIMIT 200', self::table( 'clients' ), time(), self::table( 'connections' ), self::table( 'transactions' ), time() ) );
				foreach ( $abandoned as $id ) {
					$wpdb->delete( self::table( 'clients' ), array( 'id' => $id ), array( '%d' ) );
				}
			}
		);
	}
	/**
	 * Handles client retained.
	 *
	 * @param mixed $hash Method input.
	 * @return mixed Method result.
	 */
	public static function client_retained( $hash ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE client_hash = %s LIMIT 1', self::table( 'connections' ), $hash ) );
	}
	/**
	 * Handles each site.
	 *
	 * @param callable $work Method input.
	 * @return void Method result.
	 */
	public static function each_site( callable $work ) {
		if ( ! is_multisite() ) {
			$work();
			return;
		}
		$offset = 0;
		do {
			$ids = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => 100,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( $id );
				try {
					$work();
				} finally {
					restore_current_blog(); }
			}
			$offset += count( $ids );
		} while ( 100 === count( $ids ) );
	}
	/**
	 * Handles deactivate.
	 *
	 * @param mixed $network_wide Method input.
	 * @return void Method result.
	 */
	public static function deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			self::each_site(
				static function () {
					self::deactivate();
				}
			);
			return;
		}
		wp_clear_scheduled_hook( 'winv_mcp_cleanup' );
		if ( ! self::ready() ) {
			return;
		}
		self::lock(
			static function () {
				wp_cache_delete( Access::OPTION, 'options' );
				$policy = Access::policy();
				++$policy['generation'];
				update_option( Access::OPTION, $policy, false );
				self::invalidate( 'wowinvoice' );
			}
		);
	}
	/** Resume scheduled retention cleanup when an existing installation is reactivated. */
	public static function reactivate( $network_wide = false ) {
		$schedule = static function () {
			if ( self::ready() && ! wp_next_scheduled( 'winv_mcp_cleanup' ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'winv_mcp_cleanup' );
			}
		};
		if ( $network_wide ) {
			self::each_site( $schedule );
		} else {
			$schedule();
		}
	}

	/**
	 * Handles uninstall.
	 *
	 * @return void Method result.
	 */
	public static function uninstall() {
		global $wpdb;
		foreach ( array( 'clients', 'transactions', 'connections', 'codes', 'tokens', 'limits' ) as $suffix ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $suffix ) ) ); }
		delete_option( 'winv_mcp_oauth_schema' );
	}
}
