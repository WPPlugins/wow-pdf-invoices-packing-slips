<?php
/**
 * Versioned database upgrades.
 *
 * @package WINV\Includes
 */

namespace WINV\Includes;

use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\SequenceBackfill;
use WINV\Includes\Documents\SequentialIdGenerator;
use WINV\Includes\Mcp\Configuration;

defined( 'ABSPATH' ) || exit;

/**
 * Run pending upgrades on admin requests.
 */
final class Upgrader {

	private const OPTION_KEY = 'winv_db_version';
	private const DB_VERSION = 1;

	/**
	 * Resume legacy numbering migrations.
	 *
	 * @return void
	 */
	public static function maybe_run(): void {
		if ( (int) get_option( self::OPTION_KEY, 0 ) < self::DB_VERSION && ! self::repair_counters() ) {
			return;
		}

		SequenceBackfill::maybe_schedule();
	}

	/**
	 * Repair counters that lag behind their saved starting numbers.
	 *
	 * @return bool
	 */
	private static function repair_counters(): bool {
		try {
			return true === Configuration::lock(
				static function () {
					if ( (int) Configuration::get( self::OPTION_KEY, '0' ) >= self::DB_VERSION ) {
						return true;
					}

					// Include stored built-in document settings from an inactive extension.
					$types = array_unique( array_merge( array( 'inv', 'cn', 'pi' ), DocumentRegistry::get_custom_id_supported_documents() ) );
					$data  = DB::get_instance()->get_data();
					foreach ( $types as $type ) {
						$start = $data[ $type ]['numberStart'] ?? 0;
						if ( is_numeric( $start ) && (int) $start > 0 ) {
							SequentialIdGenerator::set_starting_sequence( $type, (int) $start );
						}
					}

					Configuration::put( self::OPTION_KEY, (string) self::DB_VERSION );
					return true;
				}
			);
		} catch ( \RuntimeException $error ) {
			// Leave the upgrade pending after a database failure. Forward repairs can safely retry.
			return false;
		}
	}
}
