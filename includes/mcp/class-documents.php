<?php
/** WooCommerce document operations for the WowInvoice MCP server. */

namespace WINV\Includes\Mcp;

use WINV\Includes\DB;
use WINV\Includes\Documents\Abstracts\BaseDocument;
use WINV\Includes\Documents\Abstracts\HistoricalSettingsDocument;
use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\OrderMeta;
use WINV\Includes\Filesystem\PrivateStorageException;

defined( 'ABSPATH' ) || exit;

final class Documents {
	/** The Free allowlist can be extended by the active Pro add-on. */
	public static function types() {
		$definitions = DocumentRegistry::get_definitions();
		$allowed     = apply_filters( 'winv_mcp_document_types', array( 'inv', 'ps', 'dn' ) );
		return array_filter(
			array_intersect_key( $definitions, array_fill_keys( $allowed, true ) ),
			static function ( $definition ) {
				return is_subclass_of( $definition['class'] ?? '', BaseDocument::class );
			}
		);
	}

	public static function overview() {
		$types = array();
		foreach ( self::types() as $type => $definition ) {
			$types[] = array(
				'type'                  => $type,
				'label'                 => $definition['label'],
				'published'             => DocumentService::is_document_published( $type ),
				'supportsSnapshotReset' => is_subclass_of( $definition['class'], HistoricalSettingsDocument::class ),
			);
		}
		$pro_licensed = TemplateCatalog::licensed();
		$pro_status   = $pro_licensed ? 'licensed' : ( defined( 'WINV_PRO_URL' ) ? 'license_required' : 'pro_required' );

		return array(
			'accessMode'    => Access::policy()['mode'],
			'documentTypes' => $types,
			'proLicensed'   => $pro_licensed,
			'proStatus'     => $pro_status,
			'proFeatures'   => ProFeatures::catalog(),
			'bulkExport'    => $pro_status,
			'customTemplates' => 'restricted_renderer_unavailable',
			'help'          => TemplateCatalog::help(),
			'capabilities'  => array_map(
				static function ( $operation ) {
					$access = Access::check( $operation );
					return is_wp_error( $access ) ? $access->get_error_code() : 'available';
				},
				Abilities::operations()
			),
		);
	}

	/**
	 * Read only saved fields. Constructing a document normally creates its verification hash.
	 */
	public static function snapshot( $order, $type ) {
		$meta               = new OrderMeta( $order, $type );
		$timestamp          = (int) $meta->get_metadata( 'timestamp' );
		$number             = (string) $meta->get_metadata( 'id' );
		$snapshot           = $meta->get_metadata( 'data' );
		$result             = array(
			'orderId'               => $order->get_id(),
			'documentType'          => $type,
			'published'             => DocumentService::is_document_published( $type ),
			'initialized'           => $timestamp > 0 || '' !== $number,
			'initializedAt'         => $timestamp > 0 ? $timestamp : null,
			'number'                => '' !== $number ? $number : null,
			'downloadCount'         => (int) $meta->get_metadata( 'dl_count' ),
			'hasHistoricalSnapshot' => ! empty( $snapshot ),
		);
		$result['revision'] = hash_hmac(
			'sha256',
			serialize( array( $result, $snapshot, $meta->get_metadata( 'reset_count' ), DB::get_instance()->get_data( $type ) ) ),
			wp_salt( 'nonce' )
		);
		return $result;
	}

	private static function order( $id ) {
		$order = wc_get_order( $id );
		return $order instanceof \WC_Order && 'shop_order' === $order->get_type() && ! $order->has_status( array( 'trash', 'checkout-draft', 'draft', 'auto-draft' ) ) ? $order : null;
	}

	public static function read( $input ) {
		$type  = $input['documentType'];
		$order = isset( self::types()[ $type ] ) ? self::order( $input['orderId'] ) : null;
		return $order ? self::snapshot( $order, $type ) : Access::error( 'not_found', 404 );
	}

	public static function mutate( $operation, $input ) {
		global $wpdb;

		$type = $input['documentType'];
		$id   = $input['orderId'];
		$lock = 'winv-mcp-doc:' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix . '|' . $id ), 0, 50 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return Access::error( 'operation_failed', 503 );
		}

		try {
			wp_cache_delete( Access::OPTION, 'options' );
			$permission = Access::check( $operation );
			if ( is_wp_error( $permission ) ) {
				return $permission;
			}
			$definition = self::types()[ $type ] ?? null;
			$order      = $definition ? self::order( $id ) : null;
			if ( ! $order ) {
				return Access::error( 'not_found', 404 );
			}
			$order->read_meta_data( true );
			$status = self::snapshot( $order, $type );
			if ( ! hash_equals( $status['revision'], $input['expectedRevision'] ) ) {
				return Access::error( 'revision_conflict', 409 );
			}
			if ( ! $status['published'] ) {
				return Access::error( 'document_unavailable', 409 );
			}

			$class    = $definition['class'];
			$document = new $class( $order, false, array(), false, false );
			if ( 'reset' === $operation ) {
				if ( ! $status['hasHistoricalSnapshot'] || ! $document instanceof HistoricalSettingsDocument ) {
					return Access::error( 'document_unavailable', 409 );
				}
				$document->clear_settings_snapshot();
			} else {
				if ( ! $document->should_generate() ) {
					return Access::error( 'document_unavailable', 409 );
				}
				$pdf = DocumentService::render_document_for_order( $id, $type );
				if ( empty( $pdf['bytes'] ) ) {
					return Access::error( 'render_failed', 500 );
				}
			}
			$order->read_meta_data( true );
			$result = self::snapshot( $order, $type );
			if ( 'reset' === $operation && $result['hasHistoricalSnapshot'] ) {
				return Access::error( 'operation_failed', 500 );
			}
			$result['orderAdminUrl'] = $order->get_edit_order_url();
			return $result;
		} catch ( PrivateStorageException $error ) {
			return Access::error( 'private_storage', 503 );
		} catch ( \Throwable $error ) {
			return Access::error( 'reset' === $operation ? 'operation_failed' : 'render_failed', 500 );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
}
