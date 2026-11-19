<?php
/** Abilities exposed through the dedicated WowInvoice adapter server. */

namespace WINV\Includes\Mcp;

defined( 'ABSPATH' ) || exit;

final class Abilities {
	public static function definitions() {
		return array_merge(
			array(
				'get-document-overview' => array(
					'operation'   => 'read',
					'description' => 'Discover the current access mode, available document types and publication status, WowInvoice Pro entitlement, and official help links.',
					'summary'     => __( 'List document types, publication status, store access mode, and Pro license status.', 'wow-pdf-invoices-packing-slips' ),
				),
				'get-order-document' => array(
					'operation'   => 'read',
					'description' => 'Read saved document status by exact WooCommerce order ID and document type. This does not initialize a document. Use the returned revision for mutations.',
					'summary'     => __( 'Read the saved status of a document for a specific WooCommerce order.', 'wow-pdf-invoices-packing-slips' ),
				),
				'generate-document' => array(
					'operation'   => 'write',
					'description' => 'Render one published document using the saved template. This can issue a document number and increase its download count. After user confirmation, pass the latest revision and confirm=true. Open the returned WooCommerce order editor to download the PDF.',
					'summary'     => __( 'Generate a published PDF for an eligible order after confirmation. This can issue a document number.', 'wow-pdf-invoices-packing-slips' ),
				),
				'reset-document-snapshot' => array(
					'operation'   => 'reset',
					'description' => 'Clear a saved historical template snapshot so the next render uses current settings. The issued number is preserved. After user confirmation, pass the latest revision and confirm=true.',
					'summary'     => __( 'Reset the saved template snapshot after confirmation. The next PDF uses current settings and keeps its issued number.', 'wow-pdf-invoices-packing-slips' ),
				),
			),
			Expansion::tools()
		);
	}

	public static function operations() {
		return array_map( static function ( $tool ) { return $tool['operation']; }, self::definitions() );
	}

	public static function category() {
		wp_register_ability_category(
			'wowinvoice',
			array(
				'label'       => 'WowInvoice',
				'description' => 'WowInvoice document tools.',
			)
		);
	}

	public static function register() {
		if ( ! Server::readiness()['ready'] ) {
			return;
		}
		foreach ( self::definitions() as $name => $tool ) {
			$operation = $tool['operation'];
			$read_only  = $tool['readOnly'] ?? ( 'read' === $operation );
			wp_register_ability(
				'wowinvoice/' . $name,
				array(
					'label'               => ucwords( str_replace( '-', ' ', $name ) ),
					'description'         => $tool['description'],
					'category'            => 'wowinvoice',
					'input_schema'        => $tool['schema'] ?? self::schema( $name ),
					'permission_callback' => static function () use ( $operation ) {
						$access = Access::check( $operation );
						return is_wp_error( $access ) ? $access : true;
					},
					'execute_callback'    => static function ( $input ) use ( $name ) {
						return self::execute( $name, $input );
					},
					'meta'                => array(
						'public'       => false,
						'show_in_rest' => false,
						'mcp'          => array( 'public' => false, 'type' => 'tool' ),
						'annotations'  => array(
							'readonly'      => $read_only,
							'destructive'   => ! $read_only && 'write' !== $operation,
							'idempotent'    => $read_only,
							'openWorldHint' => 'write' === $operation,
						),
					),
				)
			);
		}
	}

	private static function schema( $name ) {
		$properties = array();
		if ( 'get-document-overview' !== $name ) {
			$properties = array(
				'orderId'      => array( 'type' => 'integer', 'minimum' => 1 ),
				'documentType' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,15}$', 'description' => 'Use a type from get-document-overview.' ),
			);
			if ( 'get-order-document' !== $name ) {
				$properties['expectedRevision'] = array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' );
				$properties['confirm']          = array( 'type' => 'boolean', 'enum' => array( true ) );
			}
		}
		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'required'             => array_keys( $properties ),
			'additionalProperties' => false,
		);
	}

	public static function execute( $name, $input ) {
		$operation = self::operations()[ $name ] ?? null;
		if ( ! $operation ) {
			return Access::error( 'invalid_input' );
		}
		$user_id = Access::check( $operation );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		$input = $input ?? array();
		$tool  = Expansion::tools()[ $name ] ?? null;
		if ( $tool ) {
			$request = Server::current_request();
			$body = $request ? json_decode( $request->get_body() ) : null;
			$raw_arguments = $body->params->arguments ?? new \stdClass();
			if ( ( $body && ! Expansion::strict_types( $raw_arguments, $tool['schema'], true ) ) || ! Expansion::strict_types( $input, $tool['schema'] ) || is_wp_error( rest_validate_value_from_schema( $input, $tool['schema'], 'arguments' ) ) ) {
				return Access::error( 'invalid_input' );
			}
			$principal = Access::authorize( $operation );
			if ( is_wp_error( $principal ) ) {
				return $principal;
			}
			$result = call_user_func( $tool['callback'], $input, $principal );
			if ( ! $tool['readOnly'] ) {
				Activity::record( $name, $result, $user_id );
			}
			if ( is_wp_error( $result ) ) {
				$data = $result->get_error_data();
				$details = array_intersect_key( (array) $data, array( 'fields' => true, 'alternativeTemplateId' => true, 'help' => true, 'upgrade' => true ) );
				$message = $result->get_error_code() . ': ' . $result->get_error_message();
				if ( $details ) {
					$message .= ' ' . wp_json_encode( $details );
				}
				return new \WP_Error( $result->get_error_code(), $message, $data );
			}
			return $result;
		}
		if ( is_wp_error( rest_validate_value_from_schema( $input, self::schema( $name ), 'arguments' ) )
			|| ( 'get-document-overview' !== $name && ( ! is_int( $input['orderId'] ) || ! is_string( $input['documentType'] ) ) )
			|| ( 'read' !== $operation && ( true !== $input['confirm'] || ! is_string( $input['expectedRevision'] ) ) )
		) {
			return Access::error( 'invalid_input' );
		}

		if ( 'get-document-overview' === $name ) {
			$result = Documents::overview();
		} elseif ( 'get-order-document' === $name ) {
			$result = Documents::read( $input );
		} else {
			$result = Documents::mutate( $operation, $input );
		}
		Activity::record( $name, $result, $user_id );
		return $result;
	}
}
