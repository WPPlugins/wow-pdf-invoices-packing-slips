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
	 * Select an off-web working directory. No public fallback is permitted.
	 *
	 * @return string Absolute private path.
	 * @throws PrivateStorageException When no private location is available.
	 */
	public static function base_dir() {
		$slug = 'wow-pdf-invoices-packing-slips-' . substr( md5( ABSPATH ), 0, 8 );
		if ( defined( 'WINV_PRIVATE_TEMP_DIR' ) ) {
			$configured = constant( 'WINV_PRIVATE_TEMP_DIR' );
			if ( ! is_string( $configured ) || '' === $configured ) {
				throw new PrivateStorageException();
			}
			return self::prepare_private_directory( untrailingslashit( $configured ) . '/' . $slug );
		}

		$candidates = array( untrailingslashit( get_temp_dir() ) . '/' . $slug, untrailingslashit( sys_get_temp_dir() ) . '/' . $slug );
		$upload_tmp = ini_get( 'upload_tmp_dir' );
		if ( is_string( $upload_tmp ) && '' !== $upload_tmp ) {
			$candidates[] = untrailingslashit( $upload_tmp ) . '/' . $slug;
		}
		/** Filters complete candidate base paths; every candidate is checked. */
		$candidates = apply_filters( 'winv_private_temp_candidates', $candidates );
		foreach ( is_array( $candidates ) ? array_unique( $candidates ) : array() as $candidate ) {
			try {
				return self::prepare_private_directory( $candidate );
			} catch ( PrivateStorageException $error ) {
				// Try the next off-web location, never the uploads directory.
				continue;
			}
		}
		throw new PrivateStorageException();
	}

	/**
	 * Resolve symlinks in existing ancestors before creating or accessing a path.
	 *
	 * @param string $path Absolute local path.
	 * @return string Canonical path, including any not-yet-existing suffix.
	 * @throws PrivateStorageException On an invalid path.
	 */
	private static function canonical_path( $path ) {
		if ( ! is_string( $path ) || '' === $path || false !== strpos( $path, "\0" ) ) {
			throw new PrivateStorageException();
		}
		$path = wp_normalize_path( $path );
		if ( ! preg_match( '#^(?:/|[A-Za-z]:/)#', $path ) || preg_match( '#(?:^|/)\.\.?(?:/|$)#', $path ) || false !== strpos( $path, '://' ) ) {
			throw new PrivateStorageException();
		}
		$path   = rtrim( $path, '/' );
		$cursor = '' === $path ? '/' : $path;
		$suffix = array();
		while ( ! file_exists( $cursor ) && ! is_link( $cursor ) ) {
			$suffix[] = basename( $cursor );
			$parent   = dirname( $cursor );
			if ( $parent === $cursor ) {
				throw new PrivateStorageException();
			}
			$cursor = $parent;
		}
		$resolved = realpath( $cursor );
		if ( false === $resolved || ( ! empty( $suffix ) && ! is_dir( $resolved ) ) ) {
			throw new PrivateStorageException();
		}
		return untrailingslashit( wp_normalize_path( $resolved ) ) . ( $suffix ? '/' . implode( '/', array_reverse( $suffix ) ) : '' );
	}

	/**
	 * Compare paths using complete directory boundaries.
	 *
	 * @param string $path Candidate path.
	 * @param string $root Parent path.
	 * @return bool
	 */
	private static function within( $path, $root ) {
		if ( '\\' === DIRECTORY_SEPARATOR ) {
			$path = strtolower( $path );
			$root = strtolower( $root );
		}
		return $path === $root || 0 === strpos( $path, $root . '/' );
	}

	/**
	 * Create a private directory, including renderer-supplied temp directories.
	 *
	 * Hosts must register additional served aliases through winv_public_storage_roots.
	 *
	 * @param string $path Absolute directory path.
	 * @return string Canonical private directory.
	 * @throws PrivateStorageException On a public, invalid, or unwritable path.
	 */
	public static function prepare_private_directory( $path ) {
		$path    = self::canonical_path( $path );
		$uploads = wp_upload_dir( null, false );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Server filesystem configuration; canonical_path validates it.
		$document_root = $_SERVER['DOCUMENT_ROOT'] ?? '';
		$roots         = array( ABSPATH, defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH . 'wp-content', $uploads['basedir'] ?? '', $document_root );
		/** Filters absolute web-served roots, including host-specific aliases. */
		$filtered_roots = apply_filters( 'winv_public_storage_roots', $roots );
		if ( ! is_array( $filtered_roots ) ) {
			throw new PrivateStorageException();
		}
		$roots = array_merge( $roots, $filtered_roots );
		foreach ( $roots as $root ) {
			if ( '' === $root ) {
				continue;
			}
			$root = self::canonical_path( $root );
			// Also reject shared ancestors: never chmod /tmp, /, or a web-root parent.
			if ( self::within( $path, $root ) || self::within( $root, $path ) ) {
				throw new PrivateStorageException();
			}
		}
		if ( '' === $path || dirname( $path ) === $path || ! wp_mkdir_p( $path ) || ! is_dir( $path ) || self::canonical_path( $path ) !== $path ) {
			throw new PrivateStorageException();
		}
		$filesystem = self::filesystem();
		if ( ! $filesystem || ! $filesystem->chmod( $path, 0700 ) || ! wp_is_writable( $path ) ) {
			throw new PrivateStorageException();
		}
		clearstatcache( true, $path );
		if ( '\\' !== DIRECTORY_SEPARATOR && 0700 !== ( fileperms( $path ) & 0777 ) ) {
			throw new PrivateStorageException();
		}
		return $path;
	}

	/**
	 * Retry removal of legacy public files, including incorrectly marked purges.
	 *
	 * @return bool Whether removal was verified.
	 */
	public static function purge_legacy_public_dir(): bool {
		$uploads = wp_upload_dir( null, false );
		$basedir = $uploads['basedir'] ?? '';
		if ( ! is_string( $basedir ) || '' === $basedir ) {
			delete_option( 'winv_legacy_public_purged' );
			return false;
		}
		$legacy = untrailingslashit( $basedir ) . '/wow-pdf-invoices-packing-slips';
		if ( ( file_exists( $legacy ) || is_link( $legacy ) ) && ! self::delete_directory( $legacy ) ) {
			delete_option( 'winv_legacy_public_purged' );
			return false;
		}
		clearstatcache( true, $legacy );
		if ( file_exists( $legacy ) || is_link( $legacy ) ) {
			delete_option( 'winv_legacy_public_purged' );
			return false;
		}
		update_option( 'winv_legacy_public_purged', 1, false );
		return true;
	}

	/**
	 * Ensure a subdirectory under the private base.
	 *
	 * @param string $name Directory name.
	 * @return string Absolute path.
	 * @throws PrivateStorageException When private storage is unavailable.
	 */
	public static function ensure_subdir( $name ) {
		$base = self::base_dir();
		$name = sanitize_key( $name );
		$path = '' === $name ? $base : $base . '/' . $name;
		$path = self::canonical_path( $path );
		if ( ! self::within( $path, $base ) ) {
			throw new PrivateStorageException();
		}
		return self::prepare_private_directory( $path );
	}

	/**
	 * Require a file path inside the private plugin base.
	 *
	 * @param string $path File path.
	 * @return string Canonical path.
	 * @throws PrivateStorageException On a boundary violation.
	 */
	private static function private_file_path( $path ) {
		$base = self::base_dir();
		$path = self::canonical_path( $path );
		if ( $path === $base || ! self::within( $path, $base ) || is_dir( $path ) ) {
			throw new PrivateStorageException();
		}
		return $path;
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
		try {
			$path = self::private_file_path( $path );
		} catch ( PrivateStorageException $error ) {
			return false;
		}
		return is_readable( $path ) && is_file( $path ) && filesize( $path ) > 0;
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
	 * @throws PrivateStorageException If a private write cannot be verified.
	 */
	public static function write_cache( string $path, string $bytes ): void {
		if ( '' === $bytes ) {
			return;
		}

		$path = self::private_file_path( $path );
		self::prepare_private_directory( dirname( $path ) );
		$filesystem = self::filesystem();
		if ( ! $filesystem || ! $filesystem->put_contents( $path, $bytes, 0600 ) ) {
			throw new PrivateStorageException();
		}
		clearstatcache( true, $path );
		self::restrict_cache_file( $path );
		if ( ! self::cache_exists( $path ) || filesize( $path ) !== strlen( $bytes ) ) {
			self::delete_cache( $path );
			throw new PrivateStorageException();
		}
	}

	/**
	 * Protect a file produced by an external writer, such as ZipArchive.
	 *
	 * @param string $path Private file path.
	 * @return void
	 * @throws PrivateStorageException If permissions cannot be verified.
	 */
	public static function restrict_cache_file( string $path ): void {
		$path       = self::private_file_path( $path );
		$filesystem = self::filesystem();
		if ( ! is_file( $path ) || ! $filesystem || ! $filesystem->chmod( $path, 0600 ) ) {
			throw new PrivateStorageException();
		}
		clearstatcache( true, $path );
		if ( '\\' !== DIRECTORY_SEPARATOR && 0600 !== ( fileperms( $path ) & 0777 ) ) {
			throw new PrivateStorageException();
		}
	}

	/**
	 * Delete a single cached file.
	 *
	 * @param string $path Cache path.
	 * @return bool
	 */
	public static function delete_cache( string $path ): bool {
		try {
			$path = self::private_file_path( $path );
		} catch ( PrivateStorageException $error ) {
			return false;
		}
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
		try {
			$attachments = self::ensure_subdir( 'attachments' );
		} catch ( PrivateStorageException $error ) {
			return 0;
		}

		if ( ! is_dir( $attachments ) || ! is_readable( $attachments ) ) {
			return 0;
		}

		$deleted = 0;
		$cutoff  = time() - max( 0, $max_age_seconds );

		foreach ( new \DirectoryIterator( $attachments ) as $entry ) {
			if ( $entry->isDot() || $entry->isLink() ) {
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
		try {
			$bulk_export = self::ensure_subdir( 'bulk-export' );
		} catch ( PrivateStorageException $error ) {
			return 0;
		}

		if ( ! is_dir( $bulk_export ) || ! is_readable( $bulk_export ) ) {
			return 0;
		}

		$deleted = 0;
		$cutoff  = time() - max( 0, $max_age_seconds );

		foreach ( new \DirectoryIterator( $bulk_export ) as $entry ) {
			if ( $entry->isDot() || $entry->isLink() ) {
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
		$filesystem = self::filesystem();
		if ( ! $filesystem ) {
			return false;
		}
		if ( is_link( $path ) || is_file( $path ) ) {
			$filesystem->delete( $path, false, 'f' );
		} elseif ( is_dir( $path ) && is_readable( $path ) ) {
			foreach ( new \DirectoryIterator( $path ) as $entry ) {
				if ( ! $entry->isDot() && ! self::delete_directory( $entry->getPathname() ) ) {
					return false;
				}
			}
			$filesystem->delete( $path, false, 'd' );
		} else {
			return false;
		}
		clearstatcache( true, $path );
		return ! file_exists( $path ) && ! is_link( $path );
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
