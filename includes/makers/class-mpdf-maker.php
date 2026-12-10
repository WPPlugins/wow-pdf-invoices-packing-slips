<?php // phpcs:ignore
/**
 * PDF maker (mPDF).
 *
 * @package WINV\Includes\Makers
 */

namespace WINV\Includes\Makers;

use WINV\Includes\Filesystem\TempDirs;
use WINV\Includes\Filesystem\PrivateStorageException;
use WINV\Includes\Utils\Flags;
use WINV_Vendor\Mpdf\Config\FontVariables;
use WINV_Vendor\Mpdf\HTMLParserMode;
use WINV_Vendor\Mpdf\Mpdf;
use WINV_Vendor\Mpdf\WatermarkText;

defined( 'ABSPATH' ) || exit;

/**
 * MpdfMaker
 */
final class MpdfMaker implements PdfMakerInterface {

	/**
	 * Currency symbol codepoints covered by the bundled currencies.ttf that
	 * mPDF's default (DejaVu Sans + fallback) font stack cannot render in
	 * bold. Kept in sync with the codepoints embedded in currencies.ttf.
	 *
	 * @var array<int,string>
	 */
	private const SYMBOL_FONT_CHARS = array(
		"\u{00A2}",
		"\u{00A3}",
		"\u{00A4}",
		"\u{00A5}",
		"\u{0192}",
		"\u{09F2}",
		"\u{09F3}",
		"\u{0AF1}",
		"\u{0BF9}",
		"\u{0E3F}",
		"\u{17DB}",
		"\u{20A0}",
		"\u{20A1}",
		"\u{20A2}",
		"\u{20A3}",
		"\u{20A4}",
		"\u{20A5}",
		"\u{20A6}",
		"\u{20A7}",
		"\u{20A8}",
		"\u{20A9}",
		"\u{20AA}",
		"\u{20AB}",
		"\u{20AC}",
		"\u{20AD}",
		"\u{20AE}",
		"\u{20AF}",
		"\u{20B0}",
		"\u{20B1}",
		"\u{20B2}",
		"\u{20B3}",
		"\u{20B4}",
		"\u{20B5}",
		"\u{20B9}",
		"\u{20BA}",
		"\u{20BD}",
		"\u{20BE}",
		"\u{2133}",
		"\u{FDFC}",
	);

	/**
	 * Last non-fatal source import errors.
	 *
	 * @var array<int,array{filename:string,message:string}>
	 */
	private $last_combine_errors = array();

	/**
	 * Last non-fatal source import error keys.
	 *
	 * @var array<string,bool>
	 */
	private $last_combine_error_keys = array();

	/**
	 * Render PDF bytes.
	 *
	 * @param string $html HTML body.
	 * @param array  $context Extra context/options.
	 * @return string
	 * @throws PrivateStorageException When private storage is unavailable.
	 */
	public function render_pdf_bytes( $html, $context = array() ) {
		if ( ! class_exists( '\\WINV_Vendor\\Mpdf\\Mpdf' ) ) {
			return '';
		}

		try {
			$options = $this->get_mpdf_options( $context );
			/**
			 * Mpdf instance.
			 *
			 * @var \Mpdf\Mpdf
			 */
			$mpdf = $this->create_mpdf( $options );

			$this->configure_mpdf_instance( $mpdf, $context );

			if ( $this->has_symbol_font( $options ) ) {
				$html = $this->wrap_currency_symbols( $html );
			}

			// mPDF's default stylesheet forces `table { line-height: 1.2 }`, which overrides the
			// body line-height the templates declare. Re-apply it so PDFs match the builder preview.
			if ( preg_match( '/<body[^>]*line-height:\s*([0-9.]+)/i', $html, $line_height_match ) ) {
				$mpdf->WriteHTML( 'table { line-height: ' . $line_height_match[1] . '; }', HTMLParserMode::HEADER_CSS );
			}

			$mpdf->WriteHTML( $html );

			return $mpdf->Output( '', 'S' );
		} catch ( PrivateStorageException $error ) {
			throw $error;
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Construct mPDF with a shared policy for images, CSS URLs and rich HTML assets.
	 *
	 * @param array $options mPDF configuration.
	 * @return Mpdf
	 */
	private function create_mpdf( $options ) {
		$container = new class() implements \WINV_Vendor\Mpdf\Container\ContainerInterface {
			/**
			 * Whether this container provides a service.
			 *
			 * @param string $id Service identifier.
			 * @return bool
			 */
			public function has( $id ) {
				return 'assetFetcher' === $id;
			}

			/**
			 * Retrieve the asset policy service.
			 *
			 * @param string $id Service identifier.
			 * @return SafeAssetFetcher
			 * @throws \InvalidArgumentException For an unknown service.
			 */
			public function get( $id ) {
				if ( 'assetFetcher' !== $id ) {
					throw new \InvalidArgumentException( 'Unknown PDF service.' );
				}
				return new SafeAssetFetcher();
			}
		};
		return new Mpdf( $options, $container );
	}

	/**
	 * Combine PDF documents into packed pages.
	 *
	 * @param array<int,array{filename:string,bytes:string}> $documents Documents.
	 * @param array                                          $context Extra context/options.
	 * @return string
	 * @throws PrivateStorageException When private storage is unavailable.
	 */
	public function combine_pdf_bytes( array $documents, $context = array() ) {
		$this->last_combine_errors     = array();
		$this->last_combine_error_keys = array();

		if ( empty( $documents ) || ! class_exists( '\\WINV_Vendor\\Mpdf\\Mpdf' ) ) {
			return '';
		}

		$documents_per_row = max( 2, min( 10, absint( $context['rows_per_page'] ?? 2 ) ) );
		$job_id            = sanitize_key( (string) ( $context['job_id'] ?? wp_generate_uuid4() ) );
		$source_paths      = array();
		$bulk_dir          = TempDirs::ensure_subdir( 'bulk-export' );
		$temp_dir          = untrailingslashit( $bulk_dir ) . '/' . sanitize_key( 'combine-' . $job_id . '-' . wp_generate_password( 6, false, false ) );

		$temp_dir = TempDirs::prepare_private_directory( $temp_dir );

		try {
			foreach ( $documents as $index => $document ) {
				$bytes = isset( $document['bytes'] ) ? (string) $document['bytes'] : '';
				if ( '' === $bytes ) {
					continue;
				}

				$filename = isset( $document['filename'] ) ? sanitize_file_name( (string) $document['filename'] ) : '';
				if ( '' === $filename ) {
					$filename = 'document-' . ( $index + 1 ) . '.pdf';
				}

				$path = untrailingslashit( $temp_dir ) . '/' . ( $index + 1 ) . '-' . $filename;
				TempDirs::write_cache( $path, $bytes );
				$source_paths[] = $path;
			}

			$context['doc_data'] = array_replace(
				is_array( $context['doc_data'] ?? null ) ? $context['doc_data'] : array(),
				array(
					'layout' => $context['layout'] ?? $context['doc_data']['layout'] ?? 'A4',
				)
			);

			$options = array_merge(
				$this->get_mpdf_options( $context ),
				array(
					'margin_left'   => 0,
					'margin_right'  => 0,
					'margin_top'    => 0,
					'margin_bottom' => 0,
				)
			);

			$mpdf = $this->create_mpdf( $options );
			$this->configure_mpdf_instance( $mpdf, $context );

			$page_width     = (float) $mpdf->w; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$page_height    = (float) $mpdf->h; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$cell_width     = $page_width / $documents_per_row;
			$current_y      = 0.0;
			$has_page       = false;
			$row_items      = array();
			$combined_items = 0;

			$flush_row = function () use ( &$row_items, &$current_y, &$has_page, &$combined_items, $mpdf, $page_height, $cell_width ) {
				if ( empty( $row_items ) ) {
					return;
				}

				$row_height = 0.0;
				foreach ( $row_items as $item ) {
					$row_height = max( $row_height, (float) $item['height'] );
				}

				if ( ! $has_page || ( $current_y > 0 && $current_y + $row_height > $page_height ) ) {
					$mpdf->AddPage();
					$current_y = 0.0;
					$has_page  = true;
				}

				foreach ( $row_items as $column_index => $item ) {
					$cell_x = $column_index * $cell_width;
					$x      = $cell_x + ( ( $cell_width - (float) $item['width'] ) / 2 );
					$y      = $current_y + ( ( $row_height - (float) $item['height'] ) / 2 );

					$mpdf->useTemplate( $item['template_id'], $x, $y, $item['width'], $item['height'] );
					++$combined_items;
				}

				$current_y += $row_height;
				$row_items  = array();
			};

			foreach ( $source_paths as $path ) {
				try {
					$page_count = $mpdf->setSourceFile( $path );
				} catch ( \Throwable $exception ) {
					$this->add_combine_error( basename( $path ), $exception->getMessage() );
					continue;
				}

				for ( $page_number = 1; $page_number <= $page_count; $page_number++ ) {
					try {
						$template_id = $mpdf->importPage( $page_number );
						$size        = $mpdf->getTemplateSize( $template_id );
					} catch ( \Throwable $exception ) {
						$this->add_combine_error( basename( $path ), $exception->getMessage() );
						continue;
					}

					if ( ! is_array( $size ) || empty( $size['width'] ) || empty( $size['height'] ) ) {
						continue;
					}

					$scale       = min( $cell_width / (float) $size['width'], $page_height / (float) $size['height'] );
					$row_items[] = array(
						'template_id' => $template_id,
						'width'       => (float) $size['width'] * $scale,
						'height'      => (float) $size['height'] * $scale,
					);

					if ( count( $row_items ) >= $documents_per_row ) {
						$flush_row();
					}
				}
			}

			$flush_row();

			if ( $combined_items < 1 ) {
				return '';
			}

			return $mpdf->Output( '', 'S' );
		} catch ( PrivateStorageException $error ) {
			throw $error;
		} catch ( \Throwable $e ) {
			return '';
		} finally {
			foreach ( $source_paths as $path ) {
				if ( file_exists( $path ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
					wp_delete_file( $path );
				}
			}

			if ( is_dir( $temp_dir ) ) {
				@rmdir( $temp_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
		}
	}

	/**
	 * Get non-fatal import errors from the last combine operation.
	 *
	 * @return array<int,array{filename:string,message:string}>
	 */
	public function get_last_combine_errors() {
		return $this->last_combine_errors;
	}

	/**
	 * Build mPDF constructor options.
	 *
	 * @param array $context Extra context/options.
	 * @return array
	 */
	private function get_mpdf_options( $context ) {
		$dirs     = is_array( $context['dirs'] ?? null ) ? $context['dirs'] : TempDirs::ensure_all();
		$settings = is_array( $context['settings'] ?? null ) ? $context['settings'] : array();
		$layout   = $context['doc_data']['layout'] ?? $context['layout'] ?? 'A4';

		$options = array(
			'tempDir'       => $dirs['mpdf'] ?? TempDirs::ensure_subdir( 'mpdf' ),
			'percentSubset' => ! empty( $settings['fontSubSettings'] ) ? 100 : 0,
			'format'        => $this->resolve_page_format( $context, (string) $layout ),
		);

		if ( empty( $settings['fontSubSettings'] ) ) {
			$options['maxTTFFilesize'] = intdiv( PHP_INT_MAX, 1024 );
		}

		$font_dir            = WINV_PATH . 'vendor_prefixed/vendor/mpdf/mpdf/ttfonts';
		$vendor_prefixed_dir = defined( 'WINV_PATH' ) ? WINV_PATH . 'vendor_prefixed/vendor/mpdf/mpdf/ttfonts' : '';
		$font_dirs           = array( WINV_PATH . 'assets/fonts' );

		foreach ( array( $font_dir, $vendor_prefixed_dir ) as $candidate ) {
			if ( '' !== $candidate && is_dir( $candidate ) ) {
				$font_dirs[] = $candidate;
			}
		}

		if ( ! empty( $font_dirs ) ) {
			$options['fontDir'] = $font_dirs;
		}

		$default_font_config = ( new FontVariables() )->getDefaults();
		$options['fontdata'] = $default_font_config['fontdata'];

		// Bundled font filenames are normalized by prepare-bundled-fonts.php.
		foreach ( $options['fontdata'] as $family => &$font ) {
			foreach ( array( 'R', 'B', 'I', 'BI' ) as $style ) {
				if ( isset( $font[ $style ] ) ) {
					$font[ $style ] = preg_replace( '/\s+/', '-', $font[ $style ] );
					$available      = false;
					foreach ( $font_dirs as $directory ) {
						$path = $directory . '/' . $font[ $style ];
						if ( is_file( $path ) && is_readable( $path ) ) {
							$available = true;
							break;
						}
					}
					if ( ! $available ) {
						unset( $font[ $style ] );
					}
				}
			}
			// mPDF falls back to a registered family/style when a requested one is absent.
			if ( empty( $font['R'] ) ) {
				unset( $options['fontdata'][ $family ] );
			}
		}
		unset( $font );

		// Substitution and supplementary-plane fonts must also exist in pruned packages.
		foreach ( $options['fontdata'] as &$font ) {
			if ( isset( $font['sip-ext'] ) && ! isset( $options['fontdata'][ $font['sip-ext'] ] ) ) {
				unset( $font['sip-ext'] );
			}
		}
		unset( $font );
		$options['backupSubsFont'] = array_values( array_intersect( $default_font_config['backupSubsFont'], array_keys( $options['fontdata'] ) ) );
		$options['backupSIPFont']  = isset( $options['fontdata'][ $default_font_config['backupSIPFont'] ] ) ? $default_font_config['backupSIPFont'] : '';

		if ( file_exists( WINV_PATH . 'assets/fonts/currencies.ttf' ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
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
		$options            = apply_filters( 'winv_mpdf_options', $options, $context );
		$options['tempDir'] = TempDirs::prepare_private_directory( $options['tempDir'] ?? '' );
		// mPDF appends these paths internally; validate existing symlinks as well.
		$cache_dir = TempDirs::prepare_private_directory( $options['tempDir'] . '/mpdf' );
		TempDirs::prepare_private_directory( $cache_dir . '/ttfontdata' );
		return $options;
	}

	/**
	 * Check whether the dedicated currency symbol font was registered.
	 *
	 * @param array $options Resolved mPDF constructor options.
	 * @return bool
	 */
	private function has_symbol_font( array $options ) {
		return isset( $options['fontdata']['currencies']['B'] );
	}

	/**
	 * Force currency symbols unsupported by the default bold font stack
	 * (e.g. ৳, ₹, ₩) to route through the bundled currencies.ttf, regardless
	 * of which template or code path produced the HTML. Rendered as regular
	 * weight: currencies.ttf has no true bold cut ('B'/'BI' map to the same
	 * file as 'R'), and relying on mPDF to resolve a bold style key for this
	 * custom font has proven unreliable. Without this, glyphs missing from
	 * the bold weight of the body/fallback fonts render as "?".
	 *
	 * @param string $html Rendered HTML body.
	 * @return string
	 */
	private function wrap_currency_symbols( $html ) {
		foreach ( self::SYMBOL_FONT_CHARS as $char ) {
			$codepoint = mb_ord( $char, 'UTF-8' );

			// WooCommerce hard-codes currency symbols (e.g. BDT's ৳) as HTML
			// entities rather than literal UTF-8 characters, mixing decimal
			// (&#8360;) and hex (&#x20a9;) forms across different
			// currencies, so all forms need to be matched here.
			$needles = array();
			if ( false !== $codepoint ) {
				$needles[] = '&#' . $codepoint . ';';
				$needles[] = '&#x' . dechex( $codepoint ) . ';';
			}
			$needles[] = $char;
			$needles   = array_unique( array_filter( $needles ) );

			foreach ( $needles as $needle ) {
				if ( false === stripos( $html, $needle ) ) {
					continue;
				}

				$html = str_ireplace(
					$needle,
					'<span style="font-weight: normal; font-style: normal;">' . $needle . '</span>',
					$html
				);
			}
		}

		return $html;
	}

	/**
	 * Apply common mPDF runtime configuration.
	 *
	 * @param Mpdf  $mpdf Mpdf instance.
	 * @param array $context Extra context/options.
	 * @return void
	 */
	private function configure_mpdf_instance( Mpdf $mpdf, $context ) {
		$settings = is_array( $context['settings'] ?? null ) ? $context['settings'] : array();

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

		if ( true === ( $context['preview'] ?? false ) || Flags::is_previewing() ) {
			$mpdf->SetWatermarkText(
				new WatermarkText(
					esc_html__( 'LIVE PREVIEW', 'wow-pdf-invoices-packing-slips' ),
					96,
					45,
					'#ff8080',
					0.2
				)
			);
			$mpdf->showWatermarkText = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
	}

	/**
	 * Add a non-fatal import error.
	 *
	 * @param string $filename Filename.
	 * @param string $message Error message.
	 * @return void
	 */
	private function add_combine_error( $filename, $message ) {
		$filename = sanitize_file_name( $filename );
		if ( isset( $this->last_combine_error_keys[ $filename ] ) ) {
			return;
		}

		$this->last_combine_error_keys[ $filename ] = true;

		$this->last_combine_errors[] = array(
			'filename' => $filename,
			'message'  => $message ? (string) $message : __( 'Source PDF could not be imported.', 'wow-pdf-invoices-packing-slips' ),
		);
	}

	/**
	 * Resolve mPDF page format from document data.
	 *
	 * @param array  $context Extra context/options.
	 * @param string $layout Layout.
	 * @return string|array{0:float,1:float}
	 */
	private function resolve_page_format( $context, $layout ) {
		$doc_data = is_array( $context['doc_data'] ?? null ) ? $context['doc_data'] : array();
		$doc_type = sanitize_key( (string) ( $doc_data['type'] ?? $context['doc'] ?? '' ) );

		if ( 'sl' === $doc_type && 'custom' === sanitize_key( (string) $layout ) ) {
			$width  = (float) ( $doc_data['customWidth'] ?? 4 );
			$height = (float) ( $doc_data['customHeight'] ?? 6 );

			if ( is_finite( $width ) && is_finite( $height ) && $width > 0 && $height > 0 ) {
				$width  = max( 0.1, min( 100, $width ) );
				$height = max( 0.1, min( 100, $height ) );

				return array(
					round( $width * 25.4, 3 ),
					round( $height * 25.4, 3 ),
				);
			}
		}

		return $this->normalize_layout( $layout );
	}

	/**
	 * Normalize supported document layout names.
	 *
	 * @param string $layout Layout.
	 * @return string
	 */
	private function normalize_layout( $layout ) {
		$layout = strtoupper( sanitize_key( $layout ) );

		if ( ! in_array( $layout, array( 'A4', 'A5', 'LETTER' ), true ) ) {
			return 'A4';
		}

		return 'LETTER' === $layout ? 'Letter' : $layout;
	}
}
