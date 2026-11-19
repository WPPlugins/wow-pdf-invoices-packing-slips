<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Autoloader uses hyphenated class names.
/** Public-client registration and bounded CIMD identity resolution. @package WINV */
namespace WINV\Includes\Mcp;
defined( 'ABSPATH' ) || exit;
final class OAuthClientRegistry {
	/**
	 * Handles valid redirect.
	 *
	 * @param mixed $uri Method input.
	 * @return mixed Method result.
	 */
	public static function valid_redirect( $uri ) {
		if ( ! is_string( $uri ) || strlen( $uri ) > 2048 || preg_match( '/[\x00-\x20\x7f]/', $uri ) ) {
			return false; }
		$p = wp_parse_url( $uri );
		if ( ! $p || empty( $p['host'] ) || isset( $p['user'], $p['pass'] ) || isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['fragment'] ) ) {
			return false; }
		$host     = strtolower( trim( $p['host'], '[]' ) );
		$loopback = in_array( $host, array( '127.0.0.1', '::1', 'localhost' ), true );
		if ( 'http' === ( $p['scheme'] ?? '' ) ) {
			return $loopback && ( ! isset( $p['port'] ) || ( $p['port'] >= 1024 && $p['port'] <= 65535 ) ); }
		return 'https' === ( $p['scheme'] ?? '' ) && ! $loopback && ! preg_match( '/(?:\.local|\.localhost|\.internal|\.lan)$/D', $host ) && ( ! filter_var( $host, FILTER_VALIDATE_IP ) || self::public_ip( $host ) );
	}
	/**
	 * Handles redirect matches.
	 *
	 * @param array $client Method input.
	 * @param mixed $uri Method input.
	 * @return mixed Method result.
	 */
	public static function redirect_matches( array $client, $uri ) {
		if ( ! self::valid_redirect( $uri ) ) {
			return false; }
		$registered = json_decode( $client['redirects'], true );
		foreach ( $registered as $allowed ) {
			if ( hash_equals( $allowed, $uri ) ) {
				return true; }
			$a = wp_parse_url( $allowed );
			$b = wp_parse_url( $uri );
			if ( 'http' === ( $a['scheme'] ?? '' ) && 'http' === ( $b['scheme'] ?? '' ) && in_array( trim( $a['host'], '[]' ), array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
				unset( $a['port'], $b['port'] );
				if ( $a === $b ) {
					return true; }
			}
		}
		return false;
	}
	/**
	 * Handles create.
	 *
	 * @param array $data Method input.
	 * @param mixed $kind Method input.
	 * @param mixed $client_id Method input.
	 * @return mixed Method result.
	 */
	public static function create( array $data, $kind = 'registered', $client_id = null ) {
		$grant_types = self::metadata_list( $data['grant_types'] ?? array( 'authorization_code', 'refresh_token' ) );
		if ( false === $grant_types || ! in_array( 'authorization_code', $grant_types, true ) ) {
			return OAuthStore::error( 'invalid_client_metadata' ); }
		$response_types = self::metadata_list( $data['response_types'] ?? array( 'code' ) );
		if ( false === $response_types || ! in_array( 'code', $response_types, true ) ) {
			return OAuthStore::error( 'invalid_client_metadata' ); }
		if ( isset( $data['application_type'] ) && ! in_array( $data['application_type'], array( 'native', 'web' ), true ) ) {
			return OAuthStore::error( 'invalid_client_metadata' ); }
		$auth_methods = isset( $data['token_endpoint_auth_methods_supported'] ) ? self::metadata_list( $data['token_endpoint_auth_methods_supported'], 5, 100 ) : self::metadata_list( array( $data['token_endpoint_auth_method'] ?? 'none' ), 5, 100 );
		if ( ( isset( $data['token_endpoint_auth_method'] ) && ! is_string( $data['token_endpoint_auth_method'] ) ) || false === $auth_methods || ! in_array( 'none', $auth_methods, true ) ) {
			return OAuthStore::error( 'invalid_client_metadata' ); }
		if ( ! is_array( $data['redirect_uris'] ?? null ) || ! count( $data['redirect_uris'] ) || count( $data['redirect_uris'] ) > 10 ) {
			return OAuthStore::error( 'invalid_client_metadata' ); }
		foreach ( $data['redirect_uris'] as $uri ) {
			if ( ! self::valid_redirect( $uri ) ) {
				return OAuthStore::error( 'invalid_redirect_uri' ); }
		}
		$name = $data['client_name'] ?? 'MCP client';
		if ( ! is_string( $name ) || strlen( $name ) > 120 || '' === trim( $name ) ) {
			return OAuthStore::error( 'invalid_client_metadata' ); }
		$grant_types = array_values( array_intersect( $grant_types, array( 'authorization_code', 'refresh_token' ) ) );
		$client_id   = $client_id ?? 'winv_oauth_' . bin2hex( random_bytes( 16 ) );
		return OAuthStore::lock(
			static function () use ( $client_id, $data, $kind, $name, $grant_types ) {
				global $wpdb;
				$row      = array(
					'identity_hash' => OAuthStore::hash( $client_id ),
					'client_id'     => $client_id,
					'name'          => sanitize_text_field( $name ),
					'redirects'     => wp_json_encode( array_values( array_unique( $data['redirect_uris'] ) ) ),
					'kind'          => $kind,
					'grant_types'   => wp_json_encode( $grant_types ),
					'expires_at'    => time() + ( 'cimd' === $kind ? 900 : 600 ),
					'created_at'    => time(),
				);
				$existing = self::lookup( $client_id );
				if ( $existing ) {
					$ok        = $wpdb->update( OAuthStore::table( 'clients' ), $row, array( 'identity_hash' => $row['identity_hash'] ) );
					$row['id'] = $existing['id']; } else {
					if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', OAuthStore::table( 'clients' ) ) ) >= 1000 ) {
						OAuthStore::cleanup();
						if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', OAuthStore::table( 'clients' ) ) ) >= 1000 ) {
							return OAuthStore::error( 'temporarily_unavailable', 503 ); }
					}
								$ok        = $wpdb->insert( OAuthStore::table( 'clients' ), $row );
								$row['id'] = $wpdb->insert_id;
					}
					return false === $ok ? OAuthStore::error( 'server_error', 500 ) : $row;
			}
		);
	}
	/**
	 * Validates a bounded client metadata list.
	 *
	 * @param mixed $value Metadata value.
	 * @param int   $max_count Maximum list size.
	 * @param int   $max_length Maximum item length.
	 * @return array|false Validated values or false.
	 */
	private static function metadata_list( $value, $max_count = 10, $max_length = 255 ) {
		if ( ! is_array( $value ) || ! count( $value ) || count( $value ) > $max_count ) {
			return false; }
		foreach ( $value as $item ) {
			if ( ! is_string( $item ) || '' === $item || strlen( $item ) > $max_length ) {
				return false; }
		}
		return array_values( array_unique( $value ) );
	}
	/**
	 * Handles lookup.
	 *
	 * @param mixed $id Method input.
	 * @return mixed Method result.
	 */
	private static function lookup( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE identity_hash = %s', OAuthStore::table( 'clients' ), OAuthStore::hash( $id ) ), ARRAY_A ); }
	/**
	 * Handles get.
	 *
	 * @param mixed $id Method input.
	 * @return mixed Method result.
	 */
	public static function get( $id ) {
		if ( ! is_string( $id ) || strlen( $id ) > 2048 ) {
			return OAuthStore::error( 'invalid_client' ); }
		$row = self::lookup( $id );
		if ( $row && ( (int) $row['expires_at'] > time() || ( 'registered' === $row['kind'] && OAuthStore::client_retained( $row['identity_hash'] ) ) ) ) {
			return $row; }
		if ( ! self::metadata_url( $id ) ) {
			return OAuthStore::error( 'invalid_client' ); }
		if ( true !== OAuthStore::limit( 'cimd-global', 30, 60 ) ) {
			return OAuthStore::error( 'temporarily_unavailable', 429 ); }
		$metadata = self::fetch( $id );
		if ( is_wp_error( $metadata ) || ( $metadata['client_id'] ?? null ) !== $id ) {
			return OAuthStore::error( 'invalid_client' ); }
		return self::create( $metadata, 'cimd', $id );
	}
	/**
	 * Handles metadata url.
	 *
	 * @param mixed $url Method input.
	 * @return mixed Method result.
	 */
	public static function metadata_url( $url ) {
		if ( ! is_string( $url ) || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\x7f]/', $url ) ) {
			return false; }
		$p = wp_parse_url( $url );
		return $p && 'https' === ( $p['scheme'] ?? '' ) && ! empty( $p['host'] ) && ! empty( $p['path'] ) && '/' !== $p['path'] && ! isset( $p['user'] ) && ! isset( $p['pass'] ) && ! isset( $p['fragment'] ) && ! isset( $p['query'] ) && ( ! isset( $p['port'] ) || 443 === $p['port'] ) && ! preg_match( '/(?:\.local|\.localhost|\.internal|\.lan)$/iD', $p['host'] ) && ! in_array( strtolower( trim( $p['host'], '[]' ) ), array( 'localhost', '127.0.0.1', '::1' ), true );
	}
	/**
	 * Handles public ip.
	 *
	 * @param mixed $ip Method input.
	 * @return mixed Method result.
	 */
	public static function public_ip( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false; }
		if ( false !== strpos( $ip, ':' ) ) {
			// Only global unicast; translation, multicast and local ranges fail closed.
			if ( ! self::in_network( $ip, '2000::', 3 ) ) {
				return false;
			}
			foreach ( array( array( '2001::', 23 ), array( '2001:db8::', 32 ), array( '2002::', 16 ), array( '3fff::', 20 ) ) as $block ) {
				if ( self::in_network( $ip, $block[0], $block[1] ) ) {
					return false;
				}
			}
			return true;
		}
		foreach ( array( array( '100.64.0.0', 10 ), array( '192.0.0.0', 24 ), array( '192.0.2.0', 24 ), array( '192.88.99.0', 24 ), array( '198.18.0.0', 15 ), array( '198.51.100.0', 24 ), array( '203.0.113.0', 24 ), array( '224.0.0.0', 4 ), array( '240.0.0.0', 4 ) ) as $block ) {
			if ( self::in_network( $ip, $block[0], $block[1] ) ) {
				return false; }
		}
		return true;
	}
	/**
	 * Handles in network.
	 *
	 * @param mixed $ip Method input.
	 * @param mixed $network Method input.
	 * @param mixed $bits Method input.
	 * @return mixed Method result.
	 */
	private static function in_network( $ip, $network, $bits ) {
		$address = inet_pton( $ip );
		$prefix  = inet_pton( $network );
		$bytes   = (int) floor( $bits / 8 );
		$tail    = $bits % 8;
		return substr( $address, 0, $bytes ) === substr( $prefix, 0, $bytes ) && ( ! $tail || ( ord( $address[ $bytes ] ) & ( 255 << ( 8 - $tail ) ) ) === ( ord( $prefix[ $bytes ] ) & ( 255 << ( 8 - $tail ) ) ) );
	}
	/**
	 * Handles fetch.
	 *
	 * @param mixed $url Method input.
	 * @return mixed Method result.
	 */
	private static function fetch( $url ) {
		if ( ! function_exists( 'curl_init' ) ) {
			return OAuthStore::error( 'invalid_client_metadata' ); }
		$host = trim( wp_parse_url( $url, PHP_URL_HOST ), '[]' );
		$ips  = array();
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$ips[] = $host; } else {
			$records = dns_get_record( $host, DNS_A | DNS_AAAA );
			foreach ( is_array( $records ) ? $records : array() as $record ) {
				if ( isset( $record['ip'] ) ) {
					$ips[] = $record['ip'];
				} if ( isset( $record['ipv6'] ) ) {
					$ips[] = $record['ipv6']; }
			}
			}
			if ( ! count( $ips ) || count( $ips ) > 16 ) {
				return OAuthStore::error( 'invalid_client_metadata' ); }
			foreach ( $ips as $ip ) {
				if ( ! self::public_ip( $ip ) ) {
						return OAuthStore::error( 'invalid_client_metadata' ); }
			}
			$ip     = false !== strpos( $ips[0], ':' ) ? '[' . $ips[0] . ']' : $ips[0];
			$body   = '';
			$handle = curl_init( $url );
			curl_setopt_array(
				$handle,
				array(
					CURLOPT_FOLLOWLOCATION  => false,
					CURLOPT_MAXREDIRS       => 0,
					CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
					CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
					CURLOPT_SSL_VERIFYPEER  => true,
					CURLOPT_SSL_VERIFYHOST  => 2,
					CURLOPT_PROXY           => '',
					CURLOPT_NOPROXY         => '*',
					CURLOPT_CONNECTTIMEOUT  => 2,
					CURLOPT_TIMEOUT         => 5,
					CURLOPT_HTTPHEADER      => array( 'Accept: application/json' ),
					CURLOPT_RESOLVE         => array( $host . ':443:' . $ip ),
					CURLOPT_WRITEFUNCTION   => static function ( $curl, $chunk ) use ( &$body ) {
						if ( strlen( $body ) + strlen( $chunk ) > 16384 ) {
							return 0;
						} $body .= $chunk;
						return strlen( $chunk );
					},
				)
			);
		$ok     = curl_exec( $handle );
		$status = curl_getinfo( $handle, CURLINFO_HTTP_CODE );
		$type   = curl_getinfo( $handle, CURLINFO_CONTENT_TYPE );
		curl_close( $handle );
		if ( false === $ok || 200 !== $status || ! is_string( $type ) || ! preg_match( '#^application/(?:json|[a-z0-9.+-]+\+json)(?:;|$)#i', $type ) ) {
			return OAuthStore::error( 'invalid_client_metadata' ); }
		$data = json_decode( $body, true, 8 );
		return is_array( $data ) && ( ! $data || array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) ? $data : OAuthStore::error( 'invalid_client_metadata' );
	}
}
