<?php
/** Built-in template discovery with live renderer and license checks. */

namespace WINV\Includes\Mcp;

use WINV\Includes\DB;
use WINV\Includes\Templates\TemplateManager;

defined( 'ABSPATH' ) || exit;

final class TemplateCatalog {
	public const TYPES = array( 'inv', 'ps', 'dn', 'pi', 'cn', 'pl', 'sl' );
	private const FREE = array( 'inv-1', 'ps-1', 'dn-1' );

	public static function licensed(): bool {
		return isset( Documents::types()['pi'] );
	}

	public static function describe( string $id ): ?array {
		if ( ! preg_match( '/^(inv|ps|dn|pi|cn|pl|sl)-([1-4])$/D', $id, $match ) ) {
			return null;
		}

		$type     = $match[1];
		$pro      = ! in_array( $id, self::FREE, true );
		$renderer = TemplateManager::get_template_class( $id );
		$reason   = null;
		if ( $pro && ! self::licensed() ) {
			$reason = defined( 'WINV_PRO_URL' ) ? 'license_required' : 'pro_required';
		} elseif ( ! isset( Documents::types()[ $type ] ) || ! is_string( $renderer ) || ! class_exists( $renderer ) ) {
			$reason = 'renderer_unavailable';
		}
		$saved   = DB::get_instance()->get_data( $type );
		$layouts = array( 'a4', 'a5', 'letter' );
		if ( 'sl' === $type ) {
			$layouts[] = 'custom';
		}

		return array(
			'templateId'    => $id,
			'label'         => sprintf( __( 'Template %d', 'wow-pdf-invoices-packing-slips' ), (int) $match[2] ),
			'documentType'  => $type,
			'requiresPro'   => $pro,
			'available'     => null === $reason,
			'blockedReason' => $reason,
			'layouts'       => $layouts,
			'current'       => $id === ( $saved['templateId'] ?? '' ),
			'default'       => '1' === $match[2],
		);
	}

	public static function listing( array $input ): array {
		$rows = array();
		foreach ( self::TYPES as $type ) {
			if ( isset( $input['documentType'] ) && $type !== $input['documentType'] ) {
				continue;
			}
			for ( $variant = 1; $variant <= 4; ++$variant ) {
				$row = self::describe( $type . '-' . $variant );
				if ( empty( $input['availableOnly'] ) || $row['available'] ) {
					$rows[] = $row;
				}
			}
		}
		$page = $input['page'] ?? 1;
		$size = $input['pageSize'] ?? 16;
		return array(
			'templates' => array_slice( $rows, ( $page - 1 ) * $size, $size ),
			'page'      => $page,
			'total'     => count( $rows ),
			'help'      => self::help(),
		);
	}

	public static function view( array $input ) {
		$row = self::describe( $input['templateId'] );
		if ( ! $row || ( isset( $input['documentType'] ) && $row['documentType'] !== $input['documentType'] ) ) {
			return Access::error( 'not_found', 404 );
		}
		if ( ! $row['available'] ) {
			return new \WP_Error( $row['blockedReason'], 'This template is unavailable. Choose an available template or check your Pro entitlement.', array(
				'status' => 403,
				'alternativeTemplateId' => in_array( $row['documentType'], array( 'inv', 'ps', 'dn' ), true ) ? $row['documentType'] . '-1' : null,
				'help' => self::help(),
			) );
		}

		$base = 'pi' === $row['documentType'] ? WINV_PRO_URL : WINV_URL;
		$row['thumbnailUrl'] = $base . 'assets/img/templates/' . $row['documentType'] . '/' . $row['templateId'] . '.png';
		$row['description'] = 'Packaged sample thumbnail. Use the sample PDF preview to check your configuration.';
		return $row;
	}

	public static function help(): array {
		return array(
			'documentation'     => 'https://www.wpxpo.com/docs/wowinvoice/',
			'pricing'           => 'https://www.wpxpo.com/product/wowinvoice/#pricing',
			'offers'            => 'https://www.wpxpo.com/offer/',
			'roadmap'           => 'https://www.wpxpo.com/product/wowinvoice/roadmap/',
			'support'           => 'https://account.wpxpo.com/contact/?utm_source=chatgpt.com',
			'liveChat'          => 'https://www.wpxpo.com/?utm_source=chatgpt.com',
			'customDevelopment' => 'https://www.wpxpo.com/services/wordpress-custom-development/?utm_source=chatgpt.com',
		);
	}
}
