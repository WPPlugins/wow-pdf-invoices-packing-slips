<?php
/** Retain the first PDF produced for newly issued documents. */

namespace WINV\Includes\Mcp;

use WINV\Includes\Documents\OrderMeta;
use WINV\Includes\Filesystem\PrivateStorageException;
use WINV\Includes\Filesystem\TempDirs;

defined( 'ABSPATH' ) || exit;

final class IssuedFiles {
	private static function path( int $id, string $type ): string {
		$key = Settings::revision( array( get_current_blog_id(), $id, $type ) );
		return TempDirs::ensure_subdir( 'mcp-originals' ) . '/' . get_current_blog_id() . '-' . $key . '.pdf';
	}

	public static function enabled(): bool {
		return 'full' === Access::policy()['mode'];
	}

	/**
	 * Delete the private original, regardless of the current MCP access mode.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Document record.
	 * @param string                     $type  Document type.
	 * @return bool
	 */
	public static function forget( $order, string $type ): bool {
		try {
			return TempDirs::delete_cache( self::path( (int) $order->get_id(), $type ) );
		} catch ( PrivateStorageException $error ) {
			return false;
		}
	}

	public static function retain( $order, string $type, string $bytes ): void {
		if ( ! self::enabled() || strlen( $bytes ) > 32 * 1024 * 1024 || 0 !== strpos( $bytes, '%PDF-' ) ) {
			return;
		}
		$hash = ( new OrderMeta( $order, $type ) )->get_metadata( 'hash' );
		if ( ! $hash ) {
			return;
		}
		try {
			Configuration::lock( static function () use ( $order, $type, $bytes, $hash ) {
				$record = wc_get_order( $order->get_id() );
				if ( ! $record ) {
					return;
				}
				$record->read_meta_data( true );
				$meta = new OrderMeta( $record, $type );
				if ( $meta->has_metadata( 'removed' ) || $hash !== $meta->get_metadata( 'hash' )
					|| ! $meta->has_metadata( 'tracking_started' ) || $meta->has_metadata( 'original_at' ) ) {
					return;
				}
				self::write_original( $record, $type, $bytes, $meta );
			} );
		} catch ( \Throwable $error ) {
			// The original user-facing render should still complete if retention fails.
		}
	}

	private static function write_original( $order, string $type, string $bytes, OrderMeta $meta ): void {
		$path = self::path( (int) $order->get_id(), $type );
		// Exclusive creation prevents a subsequent render from replacing the first PDF.
		$handle = @fopen( $path, 'xb' );
		if ( false === $handle ) {
			return;
		}
		try {
			$ok = chmod( $path, 0600 ) && fwrite( $handle, $bytes ) === strlen( $bytes ) && fflush( $handle );
		} finally {
			fclose( $handle );
		}
		if ( $ok ) {
			$meta->update_metadata( 'original_at', time() );
		} else {
			TempDirs::delete_cache( $path );
		}
	}

	public static function retained( array $document, string $type ): ?string {
		$order = $document['refund'] ?? $document['order'];
		$meta = new OrderMeta( $order, $type );
		$at = (int) $meta->get_metadata( 'original_at' );
		if ( $meta->has_metadata( 'removed' ) || ! $at || $at + 30 * DAY_IN_SECONDS <= time() ) {
			return null;
		}
		try {
			$bytes = TempDirs::read_cache( self::path( (int) $order->get_id(), $type ) );
			return $bytes && 0 === strpos( $bytes, '%PDF-' ) ? $bytes : null;
		} catch ( PrivateStorageException $error ) {
			return null;
		}
	}

	public static function view( array $input, array $principal ) {
		$type = $input['documentType'];
		$doc = OrderDocuments::resolve( $input['orderId'], $type, $input['refundId'] ?? null );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$bytes = self::retained( $doc, $type );
		if ( null === $bytes ) {
			return new \WP_Error( 'original_unavailable', 'No retained original is available. Use a separately labeled preview to see the current design.', array( 'status' => 404 ) );
		}
		$id = ( $doc['refund'] ?? $doc['order'] )->get_id();
		$artifact = Artifacts::create( $bytes, $type . '-' . $id . '.pdf', $principal, 'private-documents', $type, array( 'id' => $id ) );
		if ( ! is_wp_error( $artifact ) ) {
			unset( $artifact['reference'] );
		}
		return is_wp_error( $artifact ) ? $artifact : $artifact + array( 'original' => true, 'documentType' => $type, 'orderId' => $input['orderId'], 'refundId' => $input['refundId'] ?? null );
	}
}
