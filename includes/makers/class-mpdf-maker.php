<?php // phpcs:ignore
/**
 * PDF maker (mPDF).
 *
 * @package WINV\Includes\Makers
 */

namespace WINV\Includes\Makers;

use WINV\Includes\Filesystem\FontDownloader;
use WINV\Includes\Utils\Logger;
use WINV_Vendor\Mpdf\Config\FontVariables;
use WINV_Vendor\Mpdf\Mpdf;

defined( 'ABSPATH' ) || exit;

/**
 * MpdfMaker
 */
final class MpdfMaker implements PdfMakerInterface {

	/**
	 * Render PDF bytes.
	 *
	 * @param string $html HTML body.
	 * @param array  $context Extra context/options.
	 * @return string
	 */
	public function render_pdf_bytes( $html, $context = array() ) {
		$dirs     = $context['dirs'] ?? array();
		$settings = $context['settings'] ?? array();

		if ( ! class_exists( '\\WINV_Vendor\\Mpdf\\Mpdf' ) ) {
			return '';
		}

		$options = array(
			'tempDir'       => $dirs['mpdf'],
			'percentSubset' => ! empty( $settings['fontSubSettings'] ) ? 100 : 0,
			'format'        => $context['doc_data']['layout'] ?? 'A4',
		);

		if ( empty( $settings['fontSubSettings'] ) ) {
			$options['maxTTFFilesize'] = intdiv( PHP_INT_MAX, 1024 );
		}

		$font_dir           = untrailingslashit( FontDownloader::get_font_dir() ) . '/' . FontDownloader::MPDF_FONT_FOLDER;
		$options['fontDir'] = array( $font_dir );

		$default_font_config = ( new FontVariables() )->getDefaults();
		$options['fontdata'] = $default_font_config['fontdata'];

		if ( file_exists( $font_dir . '/currencies.ttf' ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
			$options['fontdata']['currencies'] = array(
				'R'  => 'currencies.ttf',
				'B'  => 'currencies.ttf',
				'I'  => 'currencies.ttf',
				'BI' => 'currencies.ttf',
			);
		}

		/**
		 * Allow overriding mPDF constructor options.
		 *
		 * @param array $options
		 * @param array $context
		 */
		$options = apply_filters( 'winv_mpdf_options', $options, $context );

		try {
			/**
			 * Mpdf instance.
			 *
			 * @var \Mpdf\Mpdf
			 */
			$mpdf = new Mpdf( $options );

			if ( ! empty( $context['doc_data']['title'] ) ) {
				$mpdf->SetTitle( $context['doc_data']['title'] );
			}

			$site_title = get_bloginfo( 'name' );
			if ( ! empty( $site_title ) ) {
				$mpdf->setAuthor( $site_title );
			}

			$mpdf->SetDisplayMode( 'fullpage' );

			if ( ! empty( $settings['isRTL'] ) ) {
				$mpdf->SetDirectionality( 'rtl' );
			}

			// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$mpdf->autoScriptToLang     = true;
			$mpdf->autoLangToFont       = true;
			$mpdf->baseScript           = 1;
			$mpdf->autoVietnamese       = true;
			$mpdf->autoArabic           = true;
			$mpdf->shrink_tables_to_fit = 1;
			// phpcs:enable

			$mpdf->WriteHTML( $html );

			return $mpdf->Output( '', 'S' );
		} catch ( \Throwable $e ) {
			Logger::log_exception(
				'Failed to render PDF bytes.',
				$e,
				array(
					'source'    => __METHOD__,
					'doc_type'  => $context['doc_data']['type'] ?? '',
					'doc_title' => $context['doc_data']['title'] ?? '',
				)
			);

			return '';
		}
	}
}
