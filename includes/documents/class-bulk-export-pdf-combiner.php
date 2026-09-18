<?php // phpcs:ignore
/**
 * Bulk export PDF combiner.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

use WINV\Includes\DB;
use WINV\Includes\Filesystem\TempDirs;
use WINV\Includes\Makers\MpdfMaker;

defined( 'ABSPATH' ) || exit;

/**
 * BulkExportPdfCombiner class.
 */
final class BulkExportPdfCombiner {

	/**
	 * Last non-fatal source import errors.
	 *
	 * @var array<int,array{filename:string,message:string}>
	 */
	private static $last_errors = array();

	/**
	 * Combine PDF documents into packed pages.
	 *
	 * @param array<int,array{filename:string,bytes:string}>                       $documents Documents.
	 * @param array{doc_type:string,rows_per_page:int,layout:string,job_id:string} $args Arguments.
	 * @return string
	 * @throws \RuntimeException When combined PDF generation fails.
	 */
	public static function combine( array $documents, array $args ) {
		self::$last_errors = array();

		$maker = new MpdfMaker();
		$bytes = $maker->combine_pdf_bytes(
			$documents,
			array(
				'doc_type'      => sanitize_key( (string) ( $args['doc_type'] ?? '' ) ),
				'rows_per_page' => max( 2, min( 10, absint( $args['rows_per_page'] ?? 2 ) ) ),
				'layout'        => 'A4',
				'job_id'        => sanitize_key( (string) ( $args['job_id'] ?? wp_generate_uuid4() ) ),
				'dirs'          => TempDirs::ensure_all(),
				'settings'      => DB::get_instance()->get_settings(),
				'doc_data'      => array(
					'type'   => sanitize_key( (string) ( $args['doc_type'] ?? '' ) ),
					'layout' => 'A4',
				),
			)
		);

		self::$last_errors = $maker->get_last_combine_errors();

		if ( '' === $bytes ) {
			throw new \RuntimeException( esc_html__( 'Could not create the combined PDF.', 'wow-pdf-invoices-packing-slips' ) );
		}

		return $bytes;
	}

	/**
	 * Get non-fatal import errors from the last combine operation.
	 *
	 * @return array<int,array{filename:string,message:string}>
	 */
	public static function get_last_errors() {
		return self::$last_errors;
	}
}
