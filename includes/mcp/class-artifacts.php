<?php
/** Off-webroot file handoff. A reference never authorizes a download. */

namespace WINV\Includes\Mcp;

use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Filesystem\PrivateStorageException;
use WINV\Includes\Filesystem\TempDirs;

defined( 'ABSPATH' ) || exit;

final class Artifacts {
	public static function hooks(): void {
		add_action( 'admin_post_winv_mcp_artifact', array( self::class, 'viewer' ) );
		add_action( 'admin_post_nopriv_winv_mcp_artifact', array( self::class, 'viewer' ) );
		add_action( 'winv_mcp_cleanup', array( self::class, 'cleanup' ) );
	}

	public static function create( string $bytes, string $filename, array $principal, string $operation, string $type, ?array $document = null, int $page = 0 ) {
		if ( '' === $bytes || strlen( $bytes ) > 32 * 1024 * 1024 ) {
			return Access::error( 'invalid_input', 413 );
		}
		$id = bin2hex( random_bytes( 16 ) );
		$ttl = 10 * MINUTE_IN_SECONDS;
		try {
			$path = self::path( $id );
			TempDirs::write_cache( $path, $bytes );
			$record = array(
				'filename' => sanitize_file_name( $filename ), 'principal' => $principal, 'operation' => $operation, 'type' => $type,
				'expires' => time() + $ttl, 'document' => $document, 'page' => $page,
			);
			if ( ! set_transient( 'winv_mcp_artifact_' . $id, $record, $ttl ) ) {
				TempDirs::delete_cache( $path );
				return Access::error( 'operation_failed', 500 );
			}
		} catch ( PrivateStorageException $error ) {
			return Access::error( 'private_storage', 503 );
		}
		return array(
			'reference' => $id,
			'viewerUrl' => self::viewer_url( $id ) . ( $page ? '#page=' . $page : '' ),
			'expiresAt' => $record['expires'],
		);
	}

	private static function path( string $id ): string {
		return TempDirs::ensure_subdir( 'mcp-artifacts' ) . '/' . get_current_blog_id() . '-' . $id . '.bin';
	}

	public static function viewer(): void {
		$id = isset( $_GET['artifact'] ) && is_string( $_GET['artifact'] ) ? wp_unslash( $_GET['artifact'] ) : '';
		$compare = isset( $_GET['compare'] ) && is_string( $_GET['compare'] ) ? wp_unslash( $_GET['compare'] ) : '';
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );

		if ( ! is_user_logged_in() ) {
			self::render_handoff(
				401,
				__( 'Sign in required', 'wow-pdf-invoices-packing-slips' ),
				__( 'Sign in with the WordPress account that requested this file.', 'wow-pdf-invoices-packing-slips' ),
				array(
					'url'   => wp_login_url( self::viewer_url( $id, $compare ) ),
					'label' => __( 'Sign in to WordPress', 'wow-pdf-invoices-packing-slips' ),
				)
			);
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			self::render_handoff(
				403,
				__( 'Permission denied', 'wow-pdf-invoices-packing-slips' ),
				__( 'Sign in with the site administrator account that requested this file.', 'wow-pdf-invoices-packing-slips' )
			);
		}

		$record = self::authorized_record( $id );
		if ( ! $record ) {
			self::render_handoff(
				404,
				__( 'File unavailable', 'wow-pdf-invoices-packing-slips' ),
				__( 'This link may have expired, or your account may not have access. Use the account that requested the file or ask WowInvoice for a new link.', 'wow-pdf-invoices-packing-slips' )
			);
		}
		$download = isset( $_GET['download'] );
		$extension = strtolower( pathinfo( $record['filename'], PATHINFO_EXTENSION ) );
		// A preview has no delivery side effects. The owner and live grant
		// checks above suffice for opening it directly in the signed-in browser.
		$is_preview = 'pdf' === $extension && null === $record['document']
			&& in_array( $record['operation'], array( 'read', 'private-documents' ), true );
		if ( $download || ( $is_preview && '' === $compare ) ) {
			if ( $download ) {
				check_admin_referer( 'winv_mcp_artifact_' . $id );
			}
			try {
				$bytes = TempDirs::read_cache( self::path( $id ) );
			} catch ( PrivateStorageException $error ) {
				$bytes = null;
			}
			if ( ! $bytes ) {
				self::render_handoff(
					404,
					__( 'File unavailable', 'wow-pdf-invoices-packing-slips' ),
					__( 'This file is no longer available. Please request a new link from WowInvoice.', 'wow-pdf-invoices-packing-slips' )
				);
			}
			$is_zip = 'zip' === $extension;
			if ( ! $is_zip && $record['document'] ) {
				OrderDocuments::delivered( $record['document']['id'], $record['type'] );
			}
			DocumentService::stream_download( $bytes, $record['filename'], $is_zip ? 'application/zip' : 'application/pdf', ! $is_zip );
		}
		$url = self::download_url( $id, $record['page'] ?? 0 );
		if ( '' === $compare ) {
			$is_zip = 'zip' === $extension;
			self::render_handoff(
				200,
				$is_zip ? __( 'Your export is ready', 'wow-pdf-invoices-packing-slips' ) : __( 'Your document is ready', 'wow-pdf-invoices-packing-slips' ),
				__( 'Only the WordPress account that requested this file can access it.', 'wow-pdf-invoices-packing-slips' ),
				array(
					'url'   => $url,
					'label' => $is_zip ? __( 'Download ZIP', 'wow-pdf-invoices-packing-slips' ) : __( 'Open PDF', 'wow-pdf-invoices-packing-slips' ),
				),
				array(
					'name' => $record['filename'],
					'type' => $is_zip ? __( 'ZIP archive', 'wow-pdf-invoices-packing-slips' ) : __( 'PDF document', 'wow-pdf-invoices-packing-slips' ),
				)
			);
		}
		$other = self::authorized_record( $compare );
		if ( ! $other || 'pdf' !== pathinfo( $other['filename'], PATHINFO_EXTENSION ) || 'pdf' !== pathinfo( $record['filename'], PATHINFO_EXTENSION ) ) {
			self::render_handoff(
				404,
				__( 'Comparison unavailable', 'wow-pdf-invoices-packing-slips' ),
				__( 'One of the files may have expired, or your account may not have access. Please request a new comparison link from WowInvoice.', 'wow-pdf-invoices-packing-slips' )
			);
		}
		$urls  = array( $url, self::download_url( $compare, $other['page'] ?? 0 ) );
		$title = esc_html__( 'WowInvoice document', 'wow-pdf-invoices-packing-slips' );
		header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-src 'self'; frame-ancestors 'self'; base-uri 'none'" );
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $title . '</title></head><body>';
		echo '<h1>' . esc_html__( 'Compare document previews', 'wow-pdf-invoices-packing-slips' ) . '</h1><div style="display:flex;flex-wrap:wrap;gap:1rem">';
		foreach ( $urls as $index => $url ) {
			$label = sprintf( __( 'Open preview %d', 'wow-pdf-invoices-packing-slips' ), $index + 1 );
			echo '<div style="flex:1 1 24rem"><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
			echo '<iframe style="width:100%;height:75vh" title="' . esc_attr( $label ) . '" src="' . esc_url( $url ) . '"></iframe></div>';
		}
		echo '</div></body></html>';
		exit;
	}

	private static function render_handoff( int $status, string $heading, string $message, array $action = array(), array $file = array() ): void {
		status_header( $status );
		$charset = get_bloginfo( 'charset' );
		header( 'Content-Type: text/html; charset=' . $charset );
		header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'" );
		require WINV_PATH . 'templates/mcp/private-file.php';
		exit;
	}

	private static function authorized_record( string $id ): ?array {
		$record = preg_match( '/^[a-f0-9]{32}$/D', $id ) ? get_transient( 'winv_mcp_artifact_' . $id ) : false;
		if ( ! is_array( $record ) || $record['expires'] <= time() || get_current_user_id() !== $record['principal']['user_id']
			|| ! Access::still_authorized( $record['principal'], $record['operation'] )
			|| ! isset( Documents::types()[ $record['type'] ] )
			|| ( 'export' === $record['operation'] && ! TemplateCatalog::licensed() ) ) {
			return null;
		}
		return $record;
	}

	private static function viewer_url( string $id, string $compare = '' ): string {
		$args = array( 'action' => 'winv_mcp_artifact' );
		foreach ( array( 'artifact' => $id, 'compare' => $compare ) as $key => $reference ) {
			if ( preg_match( '/^[a-f0-9]{32}$/D', $reference ) ) {
				$args[ $key ] = $reference;
			}
		}
		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	private static function download_url( string $id, int $page ): string {
		$url = add_query_arg( array(
			'action' => 'winv_mcp_artifact', 'artifact' => $id, 'download' => 1,
			'_wpnonce' => wp_create_nonce( 'winv_mcp_artifact_' . $id ),
		), admin_url( 'admin-post.php' ) );
		return $url . ( $page ? '#page=' . $page : '' );
	}

	public static function cleanup(): void {
		try {
			self::purge( 'mcp-artifacts', '/^' . get_current_blog_id() . '-[a-f0-9]{32}\.bin$/D', HOUR_IN_SECONDS );
			self::purge( 'mcp-originals', '/^' . get_current_blog_id() . '-[a-f0-9]{64}\.pdf$/D', 30 * DAY_IN_SECONDS );
		} catch ( PrivateStorageException $error ) {
			return;
		}
	}

	private static function purge( string $directory, string $pattern, int $age ): void {
		$dir = TempDirs::ensure_subdir( $directory );
		foreach ( new \FilesystemIterator( $dir, \FilesystemIterator::SKIP_DOTS ) as $file ) {
			if ( $file->isFile() && ! $file->isLink() && preg_match( $pattern, $file->getFilename() ) && $file->getMTime() <= time() - $age ) {
				TempDirs::delete_cache( $file->getPathname() );
			}
		}
	}
}
