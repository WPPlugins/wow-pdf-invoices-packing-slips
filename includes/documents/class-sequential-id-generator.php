<?php // phpcs:disable WordPress.Files.FileName.InvalidClassFileName,Squiz.Commenting.FileComment.Missing -- Legacy filename and project convention; keep scope limited to these baseline sniffs.

namespace WINV\Includes\Documents;

use WINV\Includes\DB;
use WINV\Includes\Mcp\Configuration;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Sequential ID Generator
 *
 * Serialize issuance and counter changes with the configuration lock.
 */
class SequentialIdGenerator {

	private const OPTION_KEY_PREFIX              = 'winv_sequential_id_';
	private const CYCLE_OPTION_KEY_PREFIX        = 'winv_sequential_id_cycle_';
	private const RESET_MARKER_OPTION_KEY_PREFIX = 'winv_sequential_id_reset_marker_';
	private const RESET_TIME_OPTION_KEY_PREFIX   = 'winv_sequential_id_reset_at_';
	private const MONTH_MAP                      = array(
		'january'   => 1,
		'february'  => 2,
		'march'     => 3,
		'april'     => 4,
		'may'       => 5,
		'june'      => 6,
		'july'      => 7,
		'august'    => 8,
		'september' => 9,
		'october'   => 10,
		'november'  => 11,
		'december'  => 12,
	);

	/**
	 * Sync the yearly reset marker when the reset month setting changes.
	 *
	 * If the selected month is the current month or already passed this year,
	 * mark this year's cycle as handled so the reset starts from next year.
	 *
	 * @param string $doc_type    Document type.
	 * @param string $reset_month Reset month.
	 * @return void
	 */
	public static function sync_yearly_reset_marker( $doc_type, $reset_month ) {
		Configuration::lock(
			static function () use ( $doc_type, $reset_month ) {
				Configuration::put( self::RESET_MARKER_OPTION_KEY_PREFIX . $doc_type, self::reset_marker( $reset_month ) );
			}
		);
	}

	/**
	 * Get the marker for a reset month that has arrived this year.
	 *
	 * @param string $reset_month Configured reset month.
	 * @return string
	 */
	public static function reset_marker( $reset_month ): string {
		$month = strtolower( (string) $reset_month );
		return isset( self::MONTH_MAP[ $month ] ) && (int) wp_date( 'n' ) >= self::MONTH_MAP[ $month ]
			? wp_date( 'Y' ) . '-' . $month
			: '';
	}

	/**
	 * Get the persisted numbering cycle, starting at one for existing stores.
	 *
	 * @param string $doc_type Document type.
	 * @return int
	 */
	public static function current_cycle( string $doc_type ): int {
		return max( 1, (int) Configuration::get( self::CYCLE_OPTION_KEY_PREFIX . $doc_type, '1' ) );
	}

	/**
	 * Get the last actual rollover time, or the start of the legacy marker month.
	 *
	 * @param string $doc_type Document type.
	 * @return int
	 */
	public static function latest_reset_time( string $doc_type ): int {
		$timestamp = (int) Configuration::get( self::RESET_TIME_OPTION_KEY_PREFIX . $doc_type, '0' );
		if ( $timestamp > 0 ) {
			return $timestamp;
		}

		$marker = (string) Configuration::get( self::RESET_MARKER_OPTION_KEY_PREFIX . $doc_type, '' );
		if ( ! preg_match( '/^([0-9]{4})-([a-z]+)$/D', $marker, $parts ) || ! isset( self::MONTH_MAP[ $parts[2] ] ) ) {
			return 0;
		}
		$date = new \DateTimeImmutable( sprintf( '%04d-%02d-01', $parts[1], self::MONTH_MAP[ $parts[2] ] ), wp_timezone() );
		return $date->getTimestamp();
	}

	/**
	 * Get the cycle and next number the next issuance will use.
	 *
	 * @param string $doc_type Document type.
	 * @return array
	 */
	public static function preview_state( string $doc_type ): array {
		$reset       = self::pending_reset( $doc_type );
		$stored_next = self::stored_counter( $doc_type ) + 1;
		return array(
			'cycle'       => self::current_cycle( $doc_type ) + ( $reset ? 1 : 0 ),
			'next'        => $reset['start'] ?? $stored_next,
			'stored_next' => $stored_next,
		);
	}

	/**
	 * Read the next number for previews, or allocate one for legacy callers.
	 *
	 * @param string $doc_type Document type.
	 * @param bool   $preview  Whether to read without allocating.
	 * @return int
	 */
	public static function get_next_sequence( $doc_type, $preview = false ) {
		if ( $preview ) {
			$reset = self::pending_reset( $doc_type );
			return $reset['start'] ?? ( self::stored_counter( $doc_type ) + 1 );
		}

		$result = Configuration::lock(
			static function () use ( $doc_type ) {
				self::maybe_reset_yearly_sequence( $doc_type );
				return self::allocate_sequence( $doc_type );
			}
		);
		return is_wp_error( $result ) ? 0 : $result;
	}

	/**
	 * Allocate and save an unused identity without releasing the sequence lock.
	 *
	 * @param string   $doc_type Document type.
	 * @param callable $format   Formats the plain sequence.
	 * @param callable $persist  Receives the formatted ID, plain sequence and cycle.
	 * @throws \RuntimeException If issuance cannot allocate an unused number.
	 * @return void
	 */
	public static function issue( string $doc_type, callable $format, callable $persist ): void {
		$result = Configuration::lock(
			static function () use ( $doc_type, $format, $persist ) {
				self::maybe_reset_yearly_sequence( $doc_type );
				$cycle = self::current_cycle( $doc_type );

				for ( $attempt = 0; $attempt < 100; ++$attempt ) {
					$sequence = self::allocate_sequence( $doc_type );
					if ( $sequence < 1 ) {
						break;
					}

					$id = (string) $format( $sequence );
					if ( ! SequenceLedger::exists( $doc_type, $id ) ) {
						$persist( $id, $sequence, $cycle );
						return true;
					}
				}

				return false;
			}
		);

		if ( true !== $result ) {
			throw new \RuntimeException( esc_html__( 'Could not allocate a document sequence number.', 'wow-pdf-invoices-packing-slips' ) );
		}
	}

	/**
	 * Set the next number if the expected number and issued documents allow it.
	 *
	 * @param string $doc_type      Document type.
	 * @param int    $next          Requested next number.
	 * @param int    $expected_next Next number the caller last saw.
	 * @param string $reason        Source of the change, such as settings or delete.
	 * @return true|WP_Error
	 */
	public static function set_next( string $doc_type, int $next, int $expected_next, string $reason = 'settings' ) {
		return Configuration::lock(
			static function () use ( $doc_type, $next, $expected_next, $reason ) {
				try {
					$counter  = self::stored_counter( $doc_type );
					$reset    = self::pending_reset( $doc_type );
					$old_next = $reset['start'] ?? ( $counter + 1 );
					if ( $old_next !== $expected_next ) {
						return self::sequence_conflict();
					}

					$cycle  = self::current_cycle( $doc_type ) + ( $reset ? 1 : 0 );
					$result = self::write_next( $doc_type, $next, $cycle, $counter, $reset['marker'] ?? '' );
				} catch ( \RuntimeException $error ) {
					return new WP_Error( 'sequence_write_failed', __( 'Could not update the document sequence.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 500 ) );
				}
				if ( true === $result && $next !== $old_next ) {
					do_action( 'winv_sequence_changed', $doc_type, $old_next, $next, $reason );
				}
				return $result;
			}
		);
	}

	/**
	 * Read any yearly reset that is due without changing the counter.
	 *
	 * @param string $doc_type Document type.
	 * @return array|null
	 */
	private static function pending_reset( string $doc_type ): ?array {
		$settings = DB::get_instance()->get_data( $doc_type );
		$marker   = self::reset_marker( $settings['yearlyResetMonth'] ?? 'none' );

		if ( '' === $marker || Configuration::get( self::RESET_MARKER_OPTION_KEY_PREFIX . $doc_type, '' ) === $marker ) {
			return null;
		}

		return array(
			'marker' => $marker,
			'start'  => max( 1, (int) ( $settings['numberStart'] ?? 1 ) ),
		);
	}

	/**
	 * Apply a due rollover before allocating the next number.
	 *
	 * @param string $doc_type Document type.
	 * @throws \RuntimeException If the rollover cannot be applied.
	 * @return void
	 */
	private static function maybe_reset_yearly_sequence( string $doc_type ): void {
		$reset = self::pending_reset( $doc_type );
		if ( ! $reset ) {
			return;
		}

		$result = self::write_next(
			$doc_type,
			$reset['start'],
			self::current_cycle( $doc_type ) + 1,
			self::stored_counter( $doc_type ),
			$reset['marker']
		);
		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( esc_html( $result->get_error_message() ) );
		}
	}

	/**
	 * Write a guarded next number, optionally starting a new yearly cycle.
	 *
	 * @param string $doc_type         Document type.
	 * @param int    $next             Requested next number.
	 * @param int    $cycle            Cycle that will own the requested number.
	 * @param int    $expected_counter Current stored counter seen under the lock.
	 * @param string $reset_marker     Marker to persist when starting a new cycle.
	 * @return true|WP_Error
	 */
	private static function write_next( string $doc_type, int $next, int $cycle, int $expected_counter, string $reset_marker ) {
		global $wpdb;

		$floor = SequenceLedger::floor( $doc_type, $cycle );
		if ( $next <= $floor ) {
			return new WP_Error(
				'below_floor',
				__( 'Choose a number above the highest sequence still in use.', 'wow-pdf-invoices-packing-slips' ),
				array(
					'status'   => 422,
					'floor'    => $floor,
					'blockers' => SequenceLedger::blockers( $doc_type, $cycle, $next ),
				)
			);
		}
		if ( self::stored_counter( $doc_type ) !== $expected_counter ) {
			return self::sequence_conflict();
		}

		$counter_key = self::OPTION_KEY_PREFIX . $doc_type;
		if ( '' === $reset_marker ) {
			if ( $next - 1 !== $expected_counter ) {
				Configuration::put( $counter_key, (string) ( $next - 1 ) );
			}
			return true;
		}

		// Persist the entire rollover before issuing a number.
		$cycle_key  = self::CYCLE_OPTION_KEY_PREFIX . $doc_type;
		$marker_key = self::RESET_MARKER_OPTION_KEY_PREFIX . $doc_type;
		$time_key   = self::RESET_TIME_OPTION_KEY_PREFIX . $doc_type;
		$changed    = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One guarded update for all rollover state.
			$wpdb->prepare(
				'INSERT INTO %i (option_name, option_value, autoload)
				VALUES (%s, %d, %s), (%s, %d, %s), (%s, %s, %s), (%s, %d, %s)
				ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)',
				$wpdb->options,
				$counter_key,
				$next - 1,
				'no',
				$cycle_key,
				$cycle,
				'no',
				$marker_key,
				$reset_marker,
				'no',
				$time_key,
				time(),
				'no'
			)
		);
		if ( false === $changed ) {
			return new WP_Error( 'sequence_write_failed', __( 'Could not start a new document numbering cycle.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 500 ) );
		}
		foreach ( array( $counter_key, $cycle_key, $marker_key, $time_key ) as $key ) {
			Configuration::mark_option_dirty( $key );
		}
		return true;
	}

	/**
	 * Report that a newer counter value superseded the caller's view.
	 *
	 * @return WP_Error
	 */
	private static function sequence_conflict(): WP_Error {
		return new WP_Error( 'conflict', __( 'The next number changed. Reload it and try again.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 409 ) );
	}

	/**
	 * Read the last allocated number from the writer connection.
	 *
	 * @param string $doc_type Document type.
	 * @return int
	 */
	private static function stored_counter( string $doc_type ): int {
		return (int) Configuration::get( self::OPTION_KEY_PREFIX . $doc_type, '0' );
	}

	/**
	 * Atomically increment the counter using connection-local LAST_INSERT_ID.
	 *
	 * @param string $doc_type Document type.
	 * @return int
	 */
	private static function allocate_sequence( string $doc_type ): int {
		global $wpdb;

		$option_key = self::OPTION_KEY_PREFIX . $doc_type;
		$changed    = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Allocate without relying on the options cache.
			$wpdb->prepare(
				'INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %d, %s)
				ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(CAST(option_value AS SIGNED) + %d)',
				$wpdb->options,
				$option_key,
				1,
				'no',
				1
			)
		);
		if ( ! $changed ) {
			return 0;
		}

		Configuration::mark_option_dirty( $option_key );
		return 1 === $changed ? 1 : (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the result of the immediately preceding increment.
	}

	/**
	 * Set the starting sequential number for a document type.
	 *
	 * Only moves the sequence forward. A repair can leave an ahead counter
	 * alone. A settings write must reject a lower starting number.
	 *
	 * @param string $doc_type        Document type.
	 * @param int    $starting_number Starting sequence number (minimum 1).
	 * @param bool   $reject_lower    Whether to reject a start below the current next number.
	 * @return true|WP_Error
	 */
	public static function set_starting_sequence( $doc_type, $starting_number, $reject_lower = false ) {
		return Configuration::lock(
			static function () use ( $doc_type, $starting_number, $reject_lower ) {
				global $wpdb;

				$option_key    = self::OPTION_KEY_PREFIX . $doc_type;
				$current_value = (int) Configuration::get( $option_key, '0' );
				$target_value  = max( 1, (int) $starting_number ) - 1;

				if ( $reject_lower && $target_value < $current_value ) {
					return new WP_Error( 'below_current_next', __( 'Choose a number greater than the current sequence counter.', 'wow-pdf-invoices-packing-slips' ) );
				}
				if ( $target_value > $current_value ) {
					// Compare again at the write so even an older writer cannot be rewound.
					$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic forward-only counter update.
						$wpdb->prepare(
							"INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
							VALUES (%s, %d, %s)
							ON DUPLICATE KEY UPDATE option_value = GREATEST(CAST(option_value AS SIGNED), %d)",
							$option_key,
							$target_value,
							'no',
							$target_value
						)
					);
					if ( false === $changed ) {
						throw new \RuntimeException( esc_html__( 'Could not update the document sequence.', 'wow-pdf-invoices-packing-slips' ) );
					}
					Configuration::mark_option_dirty( $option_key );
				}
				return true;
			}
		);
	}
}
