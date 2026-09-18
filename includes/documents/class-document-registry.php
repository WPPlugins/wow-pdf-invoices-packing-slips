<?php // phpcs:ignore
/**
 * Central document registry.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

use WINV\Includes\Documents\Impl\DeliveryNote;
use WINV\Includes\Documents\Impl\Invoice;
use WINV\Includes\Documents\Impl\PackingSlip;

defined( 'ABSPATH' ) || exit;

/**
 * Canonical document definitions used across admin, frontend, and services.
 */
final class DocumentRegistry {

	/**
	 * Registered document types.
	 */
	private const TYPES = array( 'inv', 'ps', 'dn' );

	/**
	 * Get document definitions keyed by type.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_definitions() {
		return apply_filters(
			'winv_document_definitions',
			array(
				'inv' => array(
					'class'                      => Invoice::class,
					'label'                      => __( 'Invoice', 'wow-pdf-invoices-packing-slips' ),
					'file_type'                  => 'PDF',
					'can_print'                  => true,
					'supports_frontend_download' => true,
					'supports_custom_id'         => true,
				),
				'ps'  => array(
					'class'                      => PackingSlip::class,
					'label'                      => __( 'Packing Slip', 'wow-pdf-invoices-packing-slips' ),
					'file_type'                  => 'PDF',
					'can_print'                  => true,
					'supports_frontend_download' => true,
					'notification_class'         => 'WINV_Packing_Slip_Notification',
					'notification_key'           => 'winv_packing_slip_notification',
				),
				'dn'  => array(
					'class'              => DeliveryNote::class,
					'label'              => __( 'Delivery Note', 'wow-pdf-invoices-packing-slips' ),
					'file_type'          => 'PDF',
					'can_print'          => true,
					'notification_class' => 'WINV_Delivery_Note_Notification',
					'notification_key'   => 'winv_delivery_note_notification',
				),
			)
		);
	}

	/**
	 * Get document definition for a type.
	 *
	 * @param string $doc_type Document type.
	 * @return array<string, mixed>|null
	 */
	public static function get_definition( $doc_type ) {
		$definitions = self::get_definitions();
		$doc_type    = sanitize_key( (string) $doc_type );

		return $definitions[ $doc_type ] ?? null;
	}

	/**
	 * Get all registered document types.
	 *
	 * @return array<int, string>
	 */
	public static function get_types() {
		return array_keys( self::get_definitions() );
	}

	/**
	 * Get the class map keyed by document type.
	 *
	 * @return array<string, string>
	 */
	public static function get_document_classes() {
		$classes = array();

		foreach ( self::get_definitions() as $doc_type => $definition ) {
			$classes[ $doc_type ] = (string) $definition['class'];
		}

		return $classes;
	}

	/**
	 * Get document labels keyed by document type.
	 *
	 * @return array<string, string>
	 */
	public static function get_labels() {
		$labels = array();

		foreach ( self::get_definitions() as $doc_type => $definition ) {
			$labels[ $doc_type ] = (string) $definition['label'];
		}

		return $labels;
	}

	/**
	 * Get default DB storage structure for document data.
	 *
	 * @return array<string, array>
	 */
	public static function get_data_defaults() {
		$defaults          = array_fill_keys( self::get_types(), array() );
		$defaults['store'] = array();

		return $defaults;
	}

	/**
	 * Get frontend-download-capable document labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_frontend_download_labels() {
		$labels = array();

		foreach ( self::get_definitions() as $doc_type => $definition ) {
			if ( empty( $definition['supports_frontend_download'] ) ) {
				continue;
			}

			$labels[ $doc_type ] = (string) $definition['label'];
		}

		return $labels;
	}

	/**
	 * Get custom ID supported document types.
	 *
	 * @return array<string>
	 */
	public static function get_custom_id_supported_documents() {
		$docs = array();

		foreach ( self::get_definitions() as $doc_type => $definition ) {
			if ( empty( $definition['supports_custom_id'] ) ) {
				continue;
			}

			$docs[] = $doc_type;
		}

		return $docs;
	}

	/**
	 * Get notification-capable document definitions.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_notification_configs() {
		$configs = array();

		foreach ( self::get_definitions() as $doc_type => $definition ) {
			if ( empty( $definition['notification_class'] ) || empty( $definition['notification_key'] ) ) {
				continue;
			}

			$configs[ $doc_type ] = array(
				'label'              => (string) $definition['label'],
				'notification_class' => (string) $definition['notification_class'],
				'notification_key'   => (string) $definition['notification_key'],
			);
		}

		return $configs;
	}
}
