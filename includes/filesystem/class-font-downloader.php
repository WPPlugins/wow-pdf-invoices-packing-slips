<?php // phpcs:ignore
/**
 * Font downloader.
 *
 * @package WINV\Includes\Filesystem
 */

namespace WINV\Includes\Filesystem;

defined( 'ABSPATH' ) || exit;

/**
 * FontDownloader
 */
final class FontDownloader {

	/**
	 * Remote base URL for bundled font archives.
	 */
	private const FONT_DOWNLOAD_URL = 'https://www.dropbox.com/scl/fi/1zvaaa4uohpyw99m70xyu/mpdf-fonts.zip?rlkey=08tazs221gybvo7pq2cl9y7qa&st=kwqfuq4e&dl=1';

	/**
	 * Downloaded zip file name.
	 */
	public const MPDF_FONT_FOLDER = 'mpdf-fonts';

	/**
	 * Progress option key.
	 */
	private const PROGRESS_OPTION_KEY = 'winv_font_download_progress';

	/**
	 * Scheduled event hook.
	 */
	private const CRON_HOOK = 'winv_font_download_event';

	/**
	 * Marker filename used to confirm successful extraction.
	 */
	private const COMPLETE_MARKER_FILE = '.download-complete';

	/**
	 * Max age (seconds) for in-progress status before considered stale.
	 */
	private const STALE_PROGRESS_AGE = 900;

	/**
	 * Get ensured runtime fonts directory.
	 *
	 * @return string
	 */
	public static function get_font_dir() {
		$dirs = TempDirs::ensure_all();
		$dir  = isset( $dirs['fonts'] ) ? (string) $dirs['fonts'] : '';

		if ( '' === $dir ) {
			return '';
		}

		self::protect_dir( $dir );

		return $dir;
	}

	/**
	 * Register class hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_download' ) );
	}

	/**
	 * Queue background font download.
	 *
	 * @return array<string,mixed>
	 */
	public static function maybe_queue_download() {
		$current = self::get_progress();

		if ( self::is_in_progress_state( $current['state'] ) && self::is_stale_progress( $current ) ) {
			self::set_progress( 'pending', 0, __( 'Previous font download attempt timed out. Retrying...', 'wow-pdf-invoices-packing-slips' ) );
			$current = self::get_progress();
		}

		if ( self::is_in_progress_state( $current['state'] ) ) {
			return $current;
		}

		if ( self::has_downloaded_fonts( self::get_font_dir() ) ) {
			self::set_progress( 'completed', 100, __( 'Fonts are ready.', 'wow-pdf-invoices-packing-slips' ) );
			return self::get_progress();
		}

		self::set_progress( 'queued', 10, __( 'Download queued.', 'wow-pdf-invoices-packing-slips' ) );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 1, self::CRON_HOOK );

			if ( function_exists( 'spawn_cron' ) && ! wp_doing_cron() ) {
				spawn_cron( time() );
			}
		}

		return self::get_progress();
	}

	/**
	 * Delete downloaded fonts
	 *
	 * @return bool
	 */
	private static function delete_downloaded_fonts() {
		delete_option( self::PROGRESS_OPTION_KEY );

		$font_dir = self::get_font_dir();
		$target   = self::get_downloaded_fonts_dir( $font_dir );
		$zip_path = untrailingslashit( $font_dir ) . '/' . self::MPDF_FONT_FOLDER . '.zip';

		if ( '' === $font_dir || ! wp_is_writable( $font_dir ) ) {
			return false;
		}

		if ( file_exists( $zip_path ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
			wp_delete_file( $zip_path );
		}

		if ( ! file_exists( $target ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
			return true;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();
		global $wp_filesystem;

		if ( ! is_object( $wp_filesystem ) ) {
			return false;
		}

		$deleted = $wp_filesystem->delete( $target, true, 'd' );

		if ( ! $deleted && file_exists( $target ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
			return false;
		}

		return true;
	}

	/**
	 * Redownload fonts
	 *
	 * @return false|array<string,mixed>
	 */
	public static function redownload_fonts() {
		$result = self::delete_downloaded_fonts();
		if ( ! $result ) {
			return false;
		}

		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}

		return self::maybe_queue_download();
	}

	/**
	 * Run scheduled download task.
	 *
	 * @return void
	 */
	public static function run_scheduled_download() {
		$ok = self::download_fonts();

		if ( ! $ok ) {
			self::set_progress( 'failed', 0, __( 'Font download failed.', 'wow-pdf-invoices-packing-slips' ) );
		}
	}

	/**
	 * Read current progress status.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_progress() {
		$default = array(
			'state'      => 'pending',
			'progress'   => 0,
			'message'    => __( 'Fonts are not downloaded yet.', 'wow-pdf-invoices-packing-slips' ),
			'updated_at' => time(),
		);

		if ( self::has_downloaded_fonts( self::get_font_dir() ) ) {
			$default['state']    = 'completed';
			$default['progress'] = 100;
			$default['message']  = __( 'Fonts are ready.', 'wow-pdf-invoices-packing-slips' );
		}

		$stored = get_option( self::PROGRESS_OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			return $default;
		}

		$progress = wp_parse_args( $stored, $default );
		$state    = isset( $progress['state'] ) ? (string) $progress['state'] : 'pending';

		$progress['state']      = $state;
		$progress['progress']   = max( 0, min( 100, (int) $progress['progress'] ) );
		$progress['message']    = (string) $progress['message'];
		$progress['updated_at'] = isset( $progress['updated_at'] ) ? (int) $progress['updated_at'] : time();

		if ( 'completed' === $default['state'] && in_array( $state, array( 'pending', 'failed' ), true ) ) {
			return $default;
		}

		if ( 'completed' === $progress['state'] && ! self::has_downloaded_fonts( self::get_font_dir() ) ) {
			return $default;
		}

		if ( self::is_in_progress_state( $progress['state'] ) && self::is_stale_progress( $progress ) ) {
			$progress['state']      = 'pending';
			$progress['progress']   = 0;
			$progress['message']    = __( 'Previous font download attempt timed out. Retrying...', 'wow-pdf-invoices-packing-slips' );
			$progress['updated_at'] = time();
		}

		return $progress;
	}

	/**
	 * Ensure fonts are available in runtime directory.
	 *
	 * @return bool
	 */
	public static function download_fonts() {
		$font_dir = self::get_font_dir();

		if ( '' === $font_dir || ! wp_is_writable( $font_dir ) ) {
			self::set_progress( 'failed', 0, __( 'Fonts directory is not writable.', 'wow-pdf-invoices-packing-slips' ) );
			return false;
		}

		if ( self::has_downloaded_fonts( $font_dir ) ) {
			self::set_progress( 'completed', 100, __( 'Fonts are ready.', 'wow-pdf-invoices-packing-slips' ) );
			return true;
		}

		self::set_progress( 'downloading', 35, __( 'Downloading fonts archive...', 'wow-pdf-invoices-packing-slips' ) );

		return self::download_and_extract_archive( self::FONT_DOWNLOAD_URL, $font_dir );
	}

	/**
	 * Check whether fonts are already downloaded.
	 *
	 * @param string $font_dir Font directory path.
	 * @return bool
	 */
	private static function has_downloaded_fonts( $font_dir ) {
		if ( '' === $font_dir ) {
			return false;
		}

		$fonts_dir = self::get_downloaded_fonts_dir( $font_dir );
		$marker    = untrailingslashit( $fonts_dir ) . '/' . self::COMPLETE_MARKER_FILE;

		if ( ! is_dir( $fonts_dir ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_is_dir
			return false;
		}

		if ( file_exists( $marker ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
			return true;
		}

		$entries = scandir( $fonts_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_scandir
		if ( false === $entries ) {
			return false;
		}

		if ( count( $entries ) > 2 ) {
			self::mark_download_complete( $font_dir );
			return true;
		}

		return false;
	}

	/**
	 * Download and extract font archive into target directory.
	 *
	 * @param string $url Archive URL.
	 * @param string $target_dir Extraction target.
	 * @return bool
	 */
	private static function download_and_extract_archive( $url, $target_dir ) {
		if ( '' === $url || '' === $target_dir ) {
			self::set_progress( 'failed', 0, __( 'Invalid download request.', 'wow-pdf-invoices-packing-slips' ) );
			return false;
		}

		$zip_path   = untrailingslashit( $target_dir ) . '/' . self::MPDF_FONT_FOLDER . '.zip';
		$fonts_path = self::get_downloaded_fonts_dir( $target_dir );

		if ( file_exists( $zip_path ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
			wp_delete_file( $zip_path );
		}

		if ( file_exists( $fonts_path ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}

			WP_Filesystem();
			global $wp_filesystem;

			if ( is_object( $wp_filesystem ) ) {
				$wp_filesystem->delete( $fonts_path, true, 'd' );
			}
		}

		$success = self::download_file( $url, $zip_path );

		if ( ! $success ) {
			self::set_progress( 'failed', 0, __( 'Could not download a valid fonts ZIP from remote URL.', 'wow-pdf-invoices-packing-slips' ) );
			return false;
		}

		if ( ! function_exists( 'WP_Filesystem' ) || ! function_exists( 'unzip_file' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		self::set_progress( 'unzipping', 80, __( 'Extracting fonts...', 'wow-pdf-invoices-packing-slips' ) );

		WP_Filesystem();
		$unzipped = unzip_file( $zip_path, $target_dir );
		wp_delete_file( $zip_path );

		if ( is_wp_error( $unzipped ) ) {
			self::set_progress( 'failed', 0, __( 'Could not extract fonts archive.', 'wow-pdf-invoices-packing-slips' ) );
			return false;
		}

		if ( ! self::mark_download_complete( $target_dir ) || ! self::has_downloaded_fonts( $target_dir ) ) {
			self::set_progress( 'failed', 0, __( 'Fonts extracted but verification failed.', 'wow-pdf-invoices-packing-slips' ) );
			return false;
		}

		self::set_progress( 'completed', 100, __( 'Fonts downloaded successfully.', 'wow-pdf-invoices-packing-slips' ) );

		return true;
	}

	/**
	 * Download file
	 *
	 * @param string $url File URL.
	 * @param string $file_path Destination file path.
	 * @return bool True on success, false on failure.
	 */
	private static function download_file( $url, $file_path ) {
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$wp_filesystem = self::get_wp_filesystem();

		if ( ! is_object( $wp_filesystem ) ) {
			return false;
		}

		$temp_file = download_url( esc_url_raw( $url ), self::STALE_PROGRESS_AGE );

		if ( is_wp_error( $temp_file ) ) {
			return false;
		}

		if ( ! $wp_filesystem->exists( $temp_file ) || $wp_filesystem->size( $temp_file ) <= 0 ) {
			wp_delete_file( $temp_file );
			return false;
		}

		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new \ZipArchive();
			$ok  = $zip->open( $temp_file );

			if ( true !== $ok ) {
				wp_delete_file( $temp_file );
				return false;
			}

			$zip->close();
		}

		$moved = $wp_filesystem->move( $temp_file, $file_path, true );

		if ( ! $moved ) {
			$moved = $wp_filesystem->copy( $temp_file, $file_path, true, FS_CHMOD_FILE );
			wp_delete_file( $temp_file );
		}

		if ( ! $moved || ! $wp_filesystem->exists( $file_path ) || $wp_filesystem->size( $file_path ) <= 0 ) {
			if ( $wp_filesystem->exists( $file_path ) ) {
				wp_delete_file( $file_path );
			}

			return false;
		}

		return true;
	}

	/**
	 * Build extracted fonts directory path.
	 *
	 * @param string $font_dir Runtime fonts base directory.
	 * @return string
	 */
	private static function get_downloaded_fonts_dir( $font_dir ) {
		if ( '' === $font_dir ) {
			return '';
		}

		return untrailingslashit( $font_dir ) . '/' . self::MPDF_FONT_FOLDER;
	}

	/**
	 * Mark download as complete.
	 *
	 * @param string $font_dir Runtime fonts base directory.
	 * @return bool
	 */
	private static function mark_download_complete( $font_dir ) {
		$fonts_dir = self::get_downloaded_fonts_dir( $font_dir );

		if ( '' === $fonts_dir || ! is_dir( $fonts_dir ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_is_dir
			return false;
		}

		$wp_filesystem = self::get_wp_filesystem();

		if ( ! is_object( $wp_filesystem ) ) {
			return false;
		}

		$marker = untrailingslashit( $fonts_dir ) . '/' . self::COMPLETE_MARKER_FILE;
		$wrote  = $wp_filesystem->put_contents( $marker, gmdate( 'c' ), FS_CHMOD_FILE );

		return (bool) $wrote;
	}

	/**
	 * Check if a progress state is in progress.
	 *
	 * @param string $state Progress state.
	 * @return bool
	 */
	private static function is_in_progress_state( $state ) {
		return in_array( (string) $state, array( 'queued', 'downloading', 'unzipping' ), true );
	}

	/**
	 * Check if progress status has become stale.
	 *
	 * @param array<string,mixed> $progress Progress payload.
	 * @return bool
	 */
	private static function is_stale_progress( $progress ) {
		$updated_at = isset( $progress['updated_at'] ) ? (int) $progress['updated_at'] : 0;

		if ( $updated_at <= 0 ) {
			return true;
		}

		return ( time() - $updated_at ) > self::STALE_PROGRESS_AGE;
	}

	/**
	 * Persist progress state.
	 *
	 * @param string $state Progress state.
	 * @param int    $progress Progress value.
	 * @param string $message Progress message.
	 * @return void
	 */
	private static function set_progress( $state, $progress, $message ) {
		update_option(
			self::PROGRESS_OPTION_KEY,
			array(
				'state'      => (string) $state,
				'progress'   => max( 0, min( 100, (int) $progress ) ),
				'message'    => (string) $message,
				'updated_at' => time(),
			),
			false
		);
	}

	/**
	 * Initialize WordPress filesystem API.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private static function get_wp_filesystem() {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		global $wp_filesystem;

		if ( ! is_object( $wp_filesystem ) ) {
			return null;
		}

		return $wp_filesystem;
	}


	/**
	 * Add basic access protection files to runtime directory.
	 *
	 * @param string $dir Directory path.
	 * @return void
	 */
	private static function protect_dir( $dir ) {
		$wp_filesystem = self::get_wp_filesystem();

		if ( ! is_object( $wp_filesystem ) ) {
			return;
		}

		$htaccess = untrailingslashit( $dir ) . '/.htaccess';
		$index    = untrailingslashit( $dir ) . '/index.php';

		if ( ! $wp_filesystem->exists( $htaccess ) ) {
			$wp_filesystem->put_contents( $htaccess, "deny from all\n", FS_CHMOD_FILE );
		}

		if ( ! $wp_filesystem->exists( $index ) ) {
			$wp_filesystem->put_contents( $index, "<?php\n", FS_CHMOD_FILE );
		}
	}
}
