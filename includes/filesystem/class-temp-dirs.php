<?php // phpcs:ignore
/**
 * TempDirs.
 *
 * @package WINV\Includes\Filesystem
 */

namespace WINV\Includes\Filesystem;

defined( 'ABSPATH' ) || exit;

/**
 * TempDirs
 */
final class TempDirs {

	/**
	 * Get an initialized WordPress filesystem instance.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;

		if ( $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return $wp_filesystem;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! function_exists( 'WP_Filesystem' ) || ! WP_Filesystem() ) {
			if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			}

			if ( class_exists( 'WP_Filesystem_Direct' ) ) {
				$direct = new \WP_Filesystem_Direct( null );

				return $direct instanceof \WP_Filesystem_Base ? $direct : null;
			}

			return null;
		}

		return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
	}

	/**
	 * Get the base temp directory.
	 *
	 * @return string Absolute path.
	 */
	public static function base_dir() {
		$upload_dir = wp_upload_dir( null, false );
		$base_dir   = isset( $upload_dir['basedir'] ) ? (string) $upload_dir['basedir'] : '';
		$base_dir   = untrailingslashit( $base_dir );

		return $base_dir . '/wow-pdf-invoices-packing-slips';
	}

	/**
	 * Ensure and return a subdirectory under the base temp directory.
	 *
	 * @param string $name Directory name.
	 * @return string Absolute path.
	 */
	public static function ensure_subdir( $name ) {
		$name = sanitize_key( $name );
		$dir  = untrailingslashit( self::base_dir() ) . '/' . $name;

		if ( ! wp_mkdir_p( $dir ) ) {
			// Return the intended path; callers can handle writability checks.
			return $dir;
		}

		return $dir;
	}

	/**
	 * Ensure all directories needed for PDF generation.
	 *
	 * @return array{base:string,mpdf:string,fonts:string,cache:string,attachments:string}
	 */
	public static function ensure_all() {
		return array(
			'base'        => self::ensure_subdir( '' ),
			'mpdf'        => self::ensure_subdir( 'mpdf' ),
			'fonts'       => self::ensure_subdir( 'fonts' ),
			'cache'       => self::ensure_subdir( 'cache' ),
			'attachments' => self::ensure_subdir( 'attachments' ),
		);
	}

	/**
	 * Check if a cached file exists, is readable, and is non-empty.
	 *
	 * @param string $path Cache path.
	 * @return bool
	 */
	public static function cache_exists( string $path ): bool {
		return file_exists( $path ) && is_readable( $path ) && is_file( $path ) && filesize( $path ) > 0; // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
	}

	/**
	 * Read cached bytes from a file path.
	 *
	 * @param string $path Cache path.
	 * @return string|null
	 */
	public static function read_cache( string $path ): ?string {
		if ( ! self::cache_exists( $path ) ) {
			return null;
		}

		$filesystem = self::filesystem();
		if ( ! $filesystem ) {
			return null;
		}

		$bytes = $filesystem->get_contents( $path );

		return is_string( $bytes ) && '' !== $bytes ? $bytes : null;
	}

	/**
	 * Write bytes to a cache file path.
	 *
	 * @param string $path Cache path.
	 * @param string $bytes Cache bytes.
	 * @return void
	 */
	public static function write_cache( string $path, string $bytes ): void {
		if ( '' === $bytes ) {
			return;
		}

		$dir = dirname( $path );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		$filesystem = self::filesystem();
		if ( ! $filesystem ) {
			return;
		}

		$filesystem->put_contents( $path, $bytes, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );
	}

	/**
	 * Delete a single cached file.
	 *
	 * @param string $path Cache path.
	 * @return bool
	 */
	public static function delete_cache( string $path ): bool {
		if ( ! file_exists( $path ) ) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
			return true;
		}

		if ( ! is_file( $path ) ) {
			return false;
		}

		wp_delete_file( $path );

		return ! file_exists( $path ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_exists
	}

	/**
	 * Scan the attachments directory and delete stale top-level cache entries.
	 *
	 * @param int $max_age_seconds Max cache age in seconds.
	 * @return int Number of deleted files and empty directories.
	 */
	public static function cleanup_attachments( int $max_age_seconds = 3 * DAY_IN_SECONDS ): int {
		$attachments = self::ensure_subdir( 'attachments' );

		if ( ! is_dir( $attachments ) || ! is_readable( $attachments ) ) {
			return 0;
		}

		$deleted = 0;
		$cutoff  = time() - max( 0, $max_age_seconds );

		foreach ( new \DirectoryIterator( $attachments ) as $entry ) {
			if ( $entry->isDot() ) {
				continue;
			}

			$path = $entry->getPathname();

			if ( $entry->isFile() ) {
				$mtime         = $entry->getMTime();
				$should_delete = ! $entry->isReadable() || 0 === $entry->getSize() || $mtime <= $cutoff;

				if ( $should_delete && self::delete_cache( $path ) ) {
					++$deleted;
				}

				continue;
			}

			if ( $entry->isDir() && $entry->getMTime() <= $cutoff && self::is_empty_directory( $path ) ) {
				$filesystem = self::filesystem();

				if ( $filesystem && $filesystem->rmdir( $path, false ) ) {
					++$deleted;
				}
			}
		}

		return $deleted;
	}

	/**
	 * Scan the bulk-export directory and delete stale zip files and job directories.
	 *
	 * @param int $max_age_seconds Max age in seconds.
	 * @return int Number of deleted files and directories.
	 */
	public static function cleanup_bulk_export( int $max_age_seconds = 3 * DAY_IN_SECONDS ): int {
		$bulk_export = self::ensure_subdir( 'bulk-export' );

		if ( ! is_dir( $bulk_export ) || ! is_readable( $bulk_export ) ) {
			return 0;
		}

		$deleted = 0;
		$cutoff  = time() - max( 0, $max_age_seconds );

		foreach ( new \DirectoryIterator( $bulk_export ) as $entry ) {
			if ( $entry->isDot() ) {
				continue;
			}

			$path = $entry->getPathname();

			if ( $entry->isFile() ) {
				$mtime         = $entry->getMTime();
				$should_delete = ! $entry->isReadable() || $mtime <= $cutoff;

				if ( $should_delete && self::delete_cache( $path ) ) {
					++$deleted;
				}

				continue;
			}

			if ( $entry->isDir() && $entry->getMTime() <= $cutoff && self::delete_directory( $path ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Recursively delete a directory and its contents.
	 *
	 * @param string $path Directory path.
	 * @return bool
	 */
	private static function delete_directory( string $path ): bool {
		if ( ! is_dir( $path ) ) {
			return false;
		}

		$filesystem = self::filesystem();

		if ( ! $filesystem ) {
			return false;
		}

		return $filesystem->delete( $path, true );
	}

	/**
	 * Check if a directory has no non-dot entries.
	 *
	 * @param string $path Directory path.
	 * @return bool
	 */
	private static function is_empty_directory( string $path ): bool {
		if ( ! is_dir( $path ) || ! is_readable( $path ) ) {
			return false;
		}

		foreach ( new \DirectoryIterator( $path ) as $entry ) {
			if ( ! $entry->isDot() ) {
				return false;
			}
		}

		return true;
	}
}
