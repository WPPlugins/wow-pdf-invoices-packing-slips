<?php
/** Read-only setup and channel diagnostics. */

namespace WINV\Includes\Mcp;

use WINV\Includes\Documents\DocumentService;

defined( 'ABSPATH' ) || exit;

final class SetupCheck {
	public static function run( array $input, array $principal ) {
		$state = SettingsChanges::resolve( $input, $principal );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$result = self::details( $state['target'], $state['candidate'] );
		$result['revision'] = $state['revision'];
		if ( isset( $input['orderId'] ) ) {
			$type = $state['target']['documentType'];
			$order = OrderDocuments::resolve( $input['orderId'], $type, $input['refundId'] ?? null );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			$result['order'] = OrderDocuments::describe( $order, $type );
		} elseif ( isset( $input['refundId'] ) ) {
			return Access::error( 'invalid_input' );
		}
		return $result;
	}

	public static function details( array $target, array $candidate ): array {
		$issues = Settings::issues( $target, $candidate );
		$channels = array();
		if ( 'published' === ( $candidate['status'] ?? '' ) ) {
			$channels[] = 'staff_pdf';
			if ( ! empty( $candidate['creationTrigger'] ) ) {
				$channels[] = 'automatic_creation';
			}
			if ( ! empty( $candidate['attachToEmail'] ) ) {
				$channels[] = 'woocommerce_email_attachment';
			}
			if ( ! empty( $candidate['enableNotificationEmail'] ) ) {
				$channels[] = 'staff_notification';
			}
			if ( in_array( $candidate['allowCustomerDownloadType'] ?? '', array( 'always', 'specific' ), true ) ) {
				$channels[] = 'customer_download';
			}
		}
		return array(
			'ready' => empty( $issues ),
			'blockers' => $issues,
			'channels' => $channels,
			'availableSampleCases' => array( 'sample' ),
			'liveSmokeTests' => array_values( array_diff( $channels, array( 'staff_pdf' ) ) ),
		);
	}
}
