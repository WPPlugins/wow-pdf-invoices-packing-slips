<?php
/** Stable schemas and execution callbacks for the expanded tool surface. */

namespace WINV\Includes\Mcp;

defined( 'ABSPATH' ) || exit;

final class Expansion {
	public static function tools(): array {
		$type = array( 'type' => 'string', 'enum' => TemplateCatalog::TYPES );
		$tools = array(
			'list-templates' => self::tool( 'read', 'List built-in templates, current selections, available layouts and license requirements.', array(
				'documentType'  => $type,
				'availableOnly' => array( 'type' => 'boolean' ),
				'page'          => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 30 ),
				'pageSize'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 28 ),
			), array(), array( TemplateCatalog::class, 'listing' ) ),
			'view-template' => self::tool( 'read', 'View a packaged sample thumbnail and text fallback for an available template.', array(
				'documentType' => $type,
				'templateId'   => array( 'type' => 'string', 'pattern' => '^(inv|ps|dn|pi|cn|pl|sl)-[1-4]$' ),
			), array( 'templateId' ), array( TemplateCatalog::class, 'view' ) ),
		);
		$target = self::object( array(
			'scope' => array( 'type' => 'string', 'enum' => array( 'document', 'store', 'plugin', 'notification' ) ),
			'documentType' => $type,
		), array( 'scope' ) );
		$revision = array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' );
		$record_id = array( 'type' => 'string', 'pattern' => '^[a-f0-9]{32}$' );
		$state = array( 'expectedRevision' => $revision, 'draftId' => $record_id, 'reviewId' => $record_id );
		$order = array(
			'orderId' => array( 'type' => 'integer', 'minimum' => 1 ),
			'refundId' => array( 'type' => 'integer', 'minimum' => 1 ),
		);
		$decision = array(
			'reviewId' => $record_id, 'expectedRevision' => $revision,
			'idempotencyKey' => array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{8,80}$' ),
			'confirm' => array( 'type' => 'boolean', 'enum' => array( true ) ),
		);
		$options = array( 'target' => $target, 'section' => array( 'type' => 'string', 'pattern' => '^[A-Za-z][A-Za-z0-9]{0,31}$' ) );
		$tools += array(
			'get-settings' => self::tool( 'read', 'Read effective settings and their sources before planning a change.', $options + array( 'draftId' => $record_id ), array( 'target' ), array( Settings::class, 'read' ) ),
			'get-setting-options' => self::tool( 'read', 'Discover field IDs, defaults, live choices and blocked reasons. Pro settings remain discoverable on Free stores as descriptive metadata with feature benefits and upgrade guidance. A listed Pro feature is not executable without its installed implementation and entitlement.', $options + array( 'templateId' => array( 'type' => 'string', 'pattern' => '^[a-z]{2,3}-[1-4]$' ) ), array( 'target' ), array( Settings::class, 'options' ), true, __( 'List setting defaults and available choices, including which settings require Pro.', 'wow-pdf-invoices-packing-slips' ) ),
			'check-document-setup' => self::tool( 'read', 'Check exact document settings and channel readiness, optionally for an exact order or refund.', array( 'target' => $target ) + $state + $order, array( 'target' ), array( SetupCheck::class, 'run' ) ),
			'preview-document' => self::tool( 'private-documents', 'Render a labeled PDF from the latest WooCommerce order by default, without issuing a document. Tell the user they can provide an order ID or WooCommerce order editor link to preview that order. Give them the direct PDF link to open while signed in to WordPress.', array(
				'target' => $target,
				'compare' => self::object( $state, array( 'expectedRevision' ) ),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100 ),
				'orderUrl' => array( 'type' => 'string', 'maxLength' => 2048, 'description' => 'Same-store WooCommerce order editor link. Omit orderId when using this field.' ),
			) + $state + $order, array( 'target', 'expectedRevision' ), array( Preview::class, 'render' ), true, __( 'Create a private, watermarked PDF preview using the latest WooCommerce order or an order you select.', 'wow-pdf-invoices-packing-slips' ) ),
			'plan-settings-change' => self::tool( 'configure', 'Review a partial patch or an exact draft publication or enabled-state change. For a quick edit, send only the requested setting IDs. For setup, start with a template and sample, let the merchant skip optional groups, and publish only the approved draft.', array(
				'target' => $target, 'expectedRevision' => $revision, 'draftId' => $record_id,
				'mode' => array( 'type' => 'string', 'enum' => array( 'active', 'draft', 'publish', 'enable', 'disable' ) ),
				'fromDefaults' => array( 'type' => 'boolean' ),
				'changes' => array( 'type' => 'array', 'maxItems' => 50, 'items' => self::object( array(
					'settingId' => array( 'type' => 'string', 'pattern' => '^[A-Za-z][A-Za-z0-9.]{0,70}$' ),
					'value' => array( 'anyOf' => array(
						array( 'type' => 'boolean' ),
						array( 'type' => 'number' ),
						array( 'type' => 'string', 'maxLength' => 3000 ),
						array( 'type' => 'array', 'maxItems' => 100, 'items' => array( 'anyOf' => array( array( 'type' => 'string', 'maxLength' => 255 ), array( 'type' => 'integer', 'minimum' => 1 ) ) ) ),
					) ),
					'reset' => array( 'type' => 'boolean', 'enum' => array( true ) ),
				), array( 'settingId' ) ) ),
			), array( 'target', 'expectedRevision' ), array( SettingsChanges::class, 'plan' ), false, __( 'Prepare proposed settings, publishing, or enablement changes for review.', 'wow-pdf-invoices-packing-slips' ) ),
			'apply-settings-change' => self::tool( 'configure', 'Apply the approved review to its exact draft or active revision. Applying a draft keeps it unpublished.', $decision, array_keys( $decision ), array( SettingsChanges::class, 'apply' ) ),
			'publish-document' => self::tool( 'configure', 'Publish the exact reviewed draft only after the merchant confirms. Runs readiness and sample rendering.', $decision, array_keys( $decision ), array( SettingsChanges::class, 'publish' ) ),
			'set-document-enabled' => self::tool( 'configure', 'Apply the reviewed enable or disable action to one configured document. Keeps its saved configuration.', $decision, array_keys( $decision ), array( SettingsChanges::class, 'set_enabled' ) ),
			'view-issued-document' => self::tool( 'private-documents', 'Open a retained original in the private WordPress viewer. Missing originals are reported without regeneration.', array( 'documentType' => $type ) + $order, array( 'documentType', 'orderId' ), array( IssuedFiles::class, 'view' ), true ),
			'list-order-documents' => self::tool( 'read', 'Find eligible or issued order documents. Results omit customer details and separate delivery, printing and legacy rendering evidence.', self::order_filters() + array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ),
				'pageSize' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 30 ),
				'issued' => array( 'type' => 'boolean' ),
				'delivery' => array( 'type' => 'string', 'enum' => array( 'served', 'none_recorded', 'unknown' ) ),
				'printing' => array( 'type' => 'string', 'enum' => array( 'confirmed', 'corrected', 'none_recorded', 'unknown' ) ),
			), array( 'documentType' ), array( OrderDocuments::class, 'listing' ) ),
			'mark-document-printed' => self::tool( 'order-activity', 'Record or correct a staff assertion for one exact document after explicit confirmation of physical printing.', array(
				'documentType' => $type,
				'printed' => array( 'type' => 'boolean' ),
				'confirm' => $decision['confirm'],
				'expectedRevision' => $revision,
			) + $order, array( 'documentType', 'orderId', 'printed', 'confirm', 'expectedRevision' ), array( OrderDocuments::class, 'printed' ) ),
		);

		return apply_filters( 'winv_mcp_expansion_tools', $tools );
	}

	public static function order_filters(): array {
		return array(
			'documentType' => array( 'type' => 'string', 'enum' => TemplateCatalog::TYPES ),
			'from' => array( 'type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' ),
			'to' => array( 'type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' ),
			'statuses' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 30, 'items' => array( 'type' => 'string', 'maxLength' => 30 ) ),
		);
	}

	public static function tool( string $operation, string $description, array $properties, array $required, array $callback, bool $read_only = false, ?string $summary = null ): array {
		return array(
			'operation'   => $operation,
			'description' => $description,
			'summary'     => $summary,
			'readOnly'    => $read_only || 'read' === $operation,
			'callback'    => $callback,
			'schema'      => self::object( $properties, $required ),
		);
	}

	public static function object( array $properties, array $required = array() ): array {
		return array( 'type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false );
	}

	public static function strict_types( $value, array $schema, bool $json = false ): bool {
		if ( isset( $schema['anyOf'] ) ) {
			foreach ( $schema['anyOf'] as $branch ) {
				if ( self::strict_types( $value, $branch, $json ) && ! is_wp_error( rest_validate_value_from_schema( $value, $branch, 'value' ) ) ) {
					return true;
				}
			}
			return false;
		}
		switch ( $schema['type'] ?? null ) {
			case 'object':
				if ( $json ? ! $value instanceof \stdClass : ! is_array( $value ) ) {
					return false;
				}
				foreach ( (array) $value as $key => $item ) {
					if ( ! isset( $schema['properties'][ $key ] ) || ! self::strict_types( $item, $schema['properties'][ $key ], $json ) ) {
						return false;
					}
				}
				return true;
			case 'array':
				if ( ! is_array( $value ) || array_values( $value ) !== $value ) {
					return false;
				}
				foreach ( $value as $item ) {
					if ( ! self::strict_types( $item, $schema['items'], $json ) ) {
						return false;
					}
				}
				return true;
			case 'integer':
				return is_int( $value );
			case 'boolean':
				return is_bool( $value );
			case 'string':
				return is_string( $value );
			case 'number':
				return ( is_int( $value ) || is_float( $value ) ) && is_finite( $value );
			default:
				return true;
		}
	}
}
