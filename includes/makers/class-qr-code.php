<?php // phpcs:ignore
/**
 * Safe QR code HTML generator.
 *
 * @package WINV\Includes\Makers
 */

namespace WINV\Includes\Makers;

use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\DocumentVerification;
use WINV\Includes\Utils\Logger;
use WINV_Vendor\Mpdf\QrCode\QrCode as VendorQrCode;
use WINV_Vendor\Mpdf\QrCode\Output\Svg as SvgOutput;

defined( 'ABSPATH' ) || exit;

/**
 * QrCode helper.
 */
final class QrCode {

	/**
	 * Generate a QR code.
	 *
	 * @param array $data data.
	 * @param array $args Rendering options.
	 * @return string
	 */
	public static function generate( $data, $args = array() ) {

		if ( empty( $data['enableOrderQRCode'] ) ) {
			return '';
		}

		$type = (string) ( $data['qrType'] ?? '' );

		if ( 'fixed' === $type ) {
			$content = ( $data['qrFixedUrl'] ?? '' );
		} elseif ( 'verify' === $type ) {
			$content = DocumentVerification::get_document_secure_url(
				$args['order_id'],
				$args['doc_type'],
				'v'
			);
		} else {
			$content = DocumentVerification::get_document_secure_url(
				$args['order_id'],
				$args['doc_type']
			);
		}

		$content = trim( (string) $content );

		if ( '' === $content ) {
			return '';
		}

		if ( ! class_exists( '\\WINV_Vendor\\Mpdf\\QrCode\\QrCode' ) || ! class_exists( '\\WINV_Vendor\\Mpdf\\QrCode\\Output\\Svg' ) ) {
			return '';
		}

		$args = wp_parse_args(
			is_array( $args ) ? $args : array(),
			array(
				'error_level'    => VendorQrCode::ERROR_CORRECTION_MEDIUM,
				'disable_border' => true,
				'size'           => 100,
				'background'     => 'white',
				'color'          => 'black',
			)
		);

		try {
			$qr_code = new VendorQrCode( $content, (string) $args['error_level'] );

			$qr_code->disableBorder();

			$svg = ( new SvgOutput() )->output(
				$qr_code,
				(int) $args['size'],
				(string) $args['background'],
				(string) $args['color']
			);

			return (string) preg_replace( '/^\s*<\?xml[^>]*>\s*/', '', (string) $svg );

		} catch ( \Throwable $exception ) {
			Logger::log_exception(
				'Failed to generate QR code HTML.',
				$exception,
				array(
					'source' => __METHOD__,
				)
			);

			return '';
		}
	}
}
