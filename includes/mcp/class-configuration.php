<?php
/** Serialize config writers and commit reviewed option changes together. */

namespace WINV\Includes\Mcp;

defined( 'ABSPATH' ) || exit;

final class Configuration {
	private static $locked = false;
	private static $dirty = array();

	public static function lock( callable $work ) {
		global $wpdb;
		if ( self::$locked ) {
			return $work();
		}
		$name = 'winv-config-' . md5( DB_NAME . ':' . $wpdb->options );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ) ) {
			return Access::error( 'operation_failed', 503 );
		}
		self::$locked = true;
		try {
			self::flush( array( 'winv-data', 'winv-settings', 'edd_winv_license_data', 'edd_winv_license_key', Access::OPTION ) );
			return $work();
		} finally {
			if ( self::$dirty ) {
				self::flush( array_keys( self::$dirty ) );
				self::$dirty = array();
			}
			self::$locked = false;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	public static function transaction( callable $work, array $tables = array() ) {
		global $wpdb;
		return self::lock( static function () use ( $wpdb, $work, $tables ) {
			foreach ( array_merge( array( $wpdb->options ), $tables ) as $table ) {
				$engine = $wpdb->get_var( $wpdb->prepare(
					'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
					$table
				) );
				if ( 'innodb' !== strtolower( (string) $engine ) ) {
					return Access::error( 'operation_failed', 503 );
				}
			}
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				return Access::error( 'operation_failed', 503 );
			}
			self::$dirty = array();
			try {
				$result = $work();
				if ( is_wp_error( $result ) ) {
					$wpdb->query( 'ROLLBACK' );
					return $result;
				}
				if ( false === $wpdb->query( 'COMMIT' ) ) {
					throw new \RuntimeException( 'Configuration commit failed.' );
				}
				return $result;
			} catch ( \Throwable $error ) {
				$wpdb->query( 'ROLLBACK' );
				return Access::error( 'operation_failed', 500 );
			} finally {
				self::flush( array_keys( self::$dirty ) );
				self::$dirty = array();
			}
		} );
	}

	private static function flush( array $keys ): void {
		foreach ( $keys as $key ) {
			wp_cache_delete( $key, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/** Read a known option from the writer connection and lock its row. */
	public static function get( string $key, $default = array() ) {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE", $key ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Configuration read failed.' );
		}
		return null === $value ? $default : maybe_unserialize( $value );
	}

	/** Write and verify a known option inside the configuration lock. */
	public static function put( string $key, $value ): void {
		global $wpdb;
		$encoded = maybe_serialize( $value );
		$result = $wpdb->query( $wpdb->prepare(
			"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = %s",
			$key,
			$encoded,
			$encoded
		) );
		if ( false === $result || $value !== self::get( $key, null ) ) {
			throw new \RuntimeException( 'Configuration write failed.' );
		}
		self::mark_option_dirty( $key );
	}

	/**
	 * Invalidate an option's cache after the write commits or the lock releases.
	 *
	 * @param string $key Option name.
	 * @return void
	 */
	public static function mark_option_dirty( string $key ): void {
		self::$dirty[ $key ] = true;
	}
}
