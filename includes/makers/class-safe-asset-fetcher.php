<?php // phpcs:disable WordPress.Files.FileName.InvalidClassFileName,WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Project autoloader filename convention and native DOM properties.
/**
 * Constrained image loading for every mPDF asset sink.
 *
 * @package WINV\Includes\Makers
 */

namespace WINV\Includes\Makers;

use WINV_Vendor\Mpdf\AssetFetcher;

defined( 'ABSPATH' ) || exit;

/** Prevent renderer assets from reaching unrestricted HTTP or filesystem clients. */
final class SafeAssetFetcher extends AssetFetcher {

	private const MAX_BYTES = 5242880;

	/** Constructor intentionally replaces the vendor loader and HTTP client. */
	public function __construct() {}

	/**
	 * Read an image from allowed local directories or a public HTTP destination.
	 *
	 * @param string      $path Asset path.
	 * @param string|null $original_src Original HTML source, before mPDF path expansion.
	 * @return string Validated image bytes, or an empty string on rejection.
	 */
	public function fetchDataFromPath( $path, $original_src = null ) {
		// Prefer the original source: mPDF can expand a URL into a filesystem path.
		$source = null !== $original_src && '' !== $original_src ? $original_src : $path;
		if ( ! is_string( $source ) || '' === $source || false !== strpos( $source, "\0" ) ) {
			return '';
		}

		$uploads = wp_upload_dir();
		$parts   = wp_parse_url( $source );
		$scheme  = strtolower( $parts['scheme'] ?? '' );
		$data    = '';

		if ( in_array( $scheme, array( 'http', 'https' ), true ) ) {
			if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
				return '';
			}
			$local_asset = false;
			$url_path    = rawurldecode( $parts['path'] ?? '' );
			$local_bases = array(
				array( $uploads['baseurl'], $uploads['basedir'] ),
				array( trailingslashit( WINV_URL ) . 'assets/', WINV_PATH . 'assets' ),
			);
			foreach ( $local_bases as $local_base ) {
				$base      = wp_parse_url( $local_base[0] );
				$base_path = trailingslashit( rawurldecode( $base['path'] ?? '/' ) );
				if ( strtolower( $parts['host'] ?? '' ) === strtolower( $base['host'] ?? '' )
					&& strtolower( $base['scheme'] ?? '' ) === $scheme
					&& ( $parts['port'] ?? null ) === ( $base['port'] ?? null )
					&& 0 === strpos( $url_path, $base_path ) ) {
					// Trusted media and bundled assets need no HTTP request on private hosts.
					$local_asset = true;
					$data        = $this->load_local( trailingslashit( $local_base[1] ) . substr( $url_path, strlen( $base_path ) ) );
					break;
				}
			}
			if ( ! $local_asset ) {
				if ( ! self::is_public_url( $source ) ) {
					return '';
				}
				$response = wp_safe_remote_get(
					$source,
					array(
						'timeout'             => 5,
						'redirection'         => 0,
						'limit_response_size' => self::MAX_BYTES + 1,
						'sslverify'           => true,
						'cookies'             => array(),
					)
				);
				if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
					return '';
				}
				$data = wp_remote_retrieve_body( $response );
			}
		} elseif ( '' === $scheme && 0 !== strpos( $source, '//' ) ) {
			$data = $this->load_local( $source );
		}

		return $this->validate_image( $data ) ? $data : '';
	}

	/**
	 * Require HTTP(S), standard ports, and only public IPv4 destination addresses.
	 *
	 * @param string $url URL to validate.
	 * @return bool
	 */
	public static function is_public_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! $parts || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true )
			|| empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] )
			|| ! in_array( $parts['port'] ?? 443, array( 80, 443 ), true ) ) {
			return false;
		}
		$host = rtrim( strtolower( $parts['host'] ), '.' );
		// Fail closed on single-label hosts, IPv6 literals, and alternate IP notation.
		if ( false === strpos( $host, '.' ) || false !== strpos( $host, ':' ) ) {
			return false;
		}
		$ips = filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? array( $host ) : gethostbynamel( $host );
		if ( ! $ips ) {
			return false;
		}
		foreach ( $ips as $ip ) {
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}
			$octets = array_map( 'intval', explode( '.', $ip ) );
			if ( $octets[0] >= 224 || ( 100 === $octets[0] && $octets[1] >= 64 && $octets[1] <= 127 ) ) {
				return false;
			}
		}
		// The transport can choose IPv6 even when WordPress validates an A record.
		$ipv6_records = dns_get_record( $host, DNS_AAAA );
		foreach ( $ipv6_records ? $ipv6_records : array() as $record ) {
			$ip     = $record['ipv6'] ?? '';
			$packed = inet_pton( $ip );
			if ( ! $packed || ord( $packed[0] ) < 32 || ord( $packed[0] ) > 63
				|| ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}
		}
		return false !== wp_http_validate_url( $url );
	}

	/**
	 * Resolve real paths before reading, excluding traversal and escaping symlinks.
	 *
	 * @param string $path Local filename.
	 * @return string
	 */
	private function load_local( $path ) {
		$real = realpath( $path );
		if ( false === $real || ! is_file( $real ) || ! is_readable( $real ) || filesize( $real ) > self::MAX_BYTES ) {
			return '';
		}
		$uploads = wp_upload_dir();
		$roots   = apply_filters( 'winv_pdf_asset_directories', array( $uploads['basedir'], WINV_PATH . 'assets' ) );
		foreach ( $roots as $root ) {
			$root = realpath( $root );
			if ( false !== $root && 0 === strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $root ) ) ) ) {
				// Bounded local read; path is contained in a trusted image directory.
				return (string) file_get_contents( $real, false, null, 0, self::MAX_BYTES + 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			}
		}
		return '';
	}

	/**
	 * Validate raster dimensions or a self-contained SVG without external references.
	 *
	 * @param string $data Image bytes.
	 * @return bool
	 */
	private function validate_image( $data ) {
		if ( '' === $data || strlen( $data ) > self::MAX_BYTES ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid binary input must be rejected without leaking parser warnings.
		$image = @getimagesizefromstring( $data );
		if ( $image ) {
			return in_array( $image['mime'], array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true )
				&& $image[0] > 0 && $image[1] > 0 && $image[0] * $image[1] <= 25000000;
		}
		if ( ! class_exists( '\DOMDocument' ) || preg_match( '/<!DOCTYPE|<!ENTITY/i', $data ) ) {
			return false;
		}
		$xml          = new \DOMDocument();
		$prior_errors = libxml_use_internal_errors( true );
		try {
			$loaded = $xml->loadXML( $data, LIBXML_NONET );
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $prior_errors );
		}
		if ( ! $loaded || ! $xml->documentElement || 'svg' !== $xml->documentElement->localName ) {
			return false;
		}
		foreach ( $xml->getElementsByTagName( '*' ) as $node ) {
			if ( in_array( strtolower( $node->localName ), array( 'script', 'foreignobject', 'style' ), true ) ) {
				return false;
			}
			foreach ( $node->attributes as $attribute ) {
				$value = trim( $attribute->value );
				if ( ( 'href' === $attribute->localName && '' !== $value && '#' !== substr( $value, 0, 1 ) )
					|| preg_match( '/url\(\s*[\'\"]?\s*[^#\s]/i', $value ) ) {
					return false;
				}
			}
		}
		return true;
	}
}
