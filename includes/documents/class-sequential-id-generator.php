<?php // phpcs:disable WordPress.Files.FileName.InvalidClassFileName,Squiz.Commenting.FileComment.Missing -- Legacy filename and project convention; keep scope limited to these baseline sniffs.

namespace WINV\Includes\Documents;

use WINV\Includes\DB;

defined( 'ABSPATH' ) || exit;

/**
 * Sequential ID Generator
 *
 * Uses the Options API by default, with a narrow and documented exception for
 * atomic sequence operations that rely on MySQL `LAST_INSERT_ID()` semantics.
 *
 * Why direct SQL exists here:
 * - `update_option()` is not atomic for read-modify-write counters under
 *   concurrent requests.
 * - Invoice/document numbers must be unique and gap-safe under concurrency.
 * - SQL statements are still constrained to a single known row in
 *   `$wpdb->options` and use `$wpdb->prepare()` where placeholders are used.
 */
class SequentialIdGenerator {

	private const OPTION_KEY_PREFIX              = 'winv_sequential_id_';
	private const RESET_MARKER_OPTION_KEY_PREFIX = 'winv_sequential_id_reset_marker_';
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
	 * Get the option key for a document type, ensuring it exists.
	 *
	 * @param string $doc_type Document type.
	 * @return string
	 */
	private static function get_option_key( $doc_type ) {
		$option_key = self::OPTION_KEY_PREFIX . $doc_type;
		add_option( $option_key, 0, '', false );
		return $option_key;
	}

	/**
	 * Get the reset marker option key for a document type, ensuring it exists.
	 *
	 * @param string $doc_type Document type.
	 * @return string
	 */
	private static function get_reset_marker_option_key( $doc_type ) {
		$option_key = self::RESET_MARKER_OPTION_KEY_PREFIX . $doc_type;
		add_option( $option_key, '', '', false );
		return $option_key;
	}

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
		update_option( self::get_reset_marker_option_key( $doc_type ), self::reset_marker( $reset_month ), false );
	}

	public static function reset_marker( $reset_month ): string {
		$month = strtolower( (string) $reset_month );
		return isset( self::MONTH_MAP[ $month ] ) && (int) wp_date( 'n' ) >= self::MONTH_MAP[ $month ]
			? wp_date( 'Y' ) . '-' . $month
			: '';
	}

	/**
	 * Reset the sequence once per selected month and year.
	 *
	 * @param string $doc_type Document type.
	 * @return void
	 */
	private static function maybe_reset_yearly_sequence( $doc_type ) {
		global $wpdb;

		$doc_settings = DB::get_instance()->get_data( $doc_type );

		if ( ! is_array( $doc_settings ) ) {
			return;
		}

		$reset_month = strtolower( (string) ( $doc_settings['yearlyResetMonth'] ?? 'none' ) );

		if ( ! isset( self::MONTH_MAP[ $reset_month ] ) ) {
			return;
		}

		$current_year  = (int) wp_date( 'Y' );
		$current_month = (int) wp_date( 'n' );

		if ( $current_month < self::MONTH_MAP[ $reset_month ] ) {
			return;
		}

		$reset_marker            = $current_year . '-' . $reset_month;
		$reset_marker_option_key = self::get_reset_marker_option_key( $doc_type );
		$current_reset_marker    = (string) get_option( $reset_marker_option_key, '' );

		if ( $current_reset_marker === $reset_marker ) {
			return;
		}

		$starting_number = max( 1, (int) ( $doc_settings['numberStart'] ?? 1 ) );
		$target_value    = $starting_number - 1;
		$option_key      = self::get_option_key( $doc_type );

		// Intentional direct DB write: keep counter storage aligned with the
		// atomic SQL increment path used in get_next_sequence().
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic counter state update; Options API read-modify-write is not concurrency-safe for this sequence.
			$wpdb->options,
			array( 'option_value' => $target_value ),
			array( 'option_name' => $option_key )
		);

		update_option( $reset_marker_option_key, $reset_marker, false );
	}

	/**
	 * Get the next sequential ID.
	 *
	 * @param string $doc_type Document type.
	 * @param bool   $preview  Whether to preview next value without incrementing.
	 * @return int
	 */
	public static function get_next_sequence( $doc_type, $preview = false ) {
		global $wpdb;

		if ( $preview ) {
			$option_key = self::OPTION_KEY_PREFIX . $doc_type;
			$settings = DB::get_instance()->get_data( $doc_type );
			$marker = self::reset_marker( $settings['yearlyResetMonth'] ?? 'none' );
			if ( '' !== $marker && $marker !== get_option( self::RESET_MARKER_OPTION_KEY_PREFIX . $doc_type, '' ) ) {
				return max( 1, (int) ( $settings['numberStart'] ?? 1 ) );
			}
			$current_value = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current counter directly from the known option row.
				$wpdb->prepare(
					"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
					$option_key
				)
			);

			return (int) $current_value + 1;
		}

		$result = \WINV\Includes\Mcp\Configuration::lock( static function () use ( $doc_type ) {
			return self::allocate_sequence( $doc_type );
		} );
		return is_wp_error( $result ) ? 0 : $result;
	}

	private static function allocate_sequence( $doc_type ): int {
		global $wpdb;
		self::maybe_reset_yearly_sequence( $doc_type );
		$option_key = self::get_option_key( $doc_type );

		// Intentional single-statement atomic increment. LAST_INSERT_ID(expr)
		// stores the incremented value in connection state so we can read the
		// exact counter that was written, safely under concurrent requests.
		$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Required for atomic increment semantics; Options API cannot provide this guarantee.
			$wpdb->prepare(
				"UPDATE {$wpdb->options}
             SET option_value = LAST_INSERT_ID(option_value + 1)
             WHERE option_name = %s",
				$option_key
			)
		);

		return 1 === $changed ? (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the value produced by the immediately preceding atomic increment query.
	}

	/**
	 * Set the starting sequential number for a document type.
	 *
	 * Only moves the sequence forward. If the current sequence is already greater,
	 * the value is left unchanged.
	 *
	 * @param string $doc_type        Document type.
	 * @param int    $starting_number Starting sequence number (minimum 1).
	 * @return void
	 */
	public static function set_starting_sequence( $doc_type, $starting_number ) {
		global $wpdb;

		$option_key      = self::get_option_key( $doc_type );
		$starting_number = max( 1, (int) $starting_number );
		$target_value    = $starting_number - 1;

		$current_value = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current counter directly from the known option row.
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$option_key
			)
		);

		if ( $target_value > $current_value ) {
			// Intentional direct DB write: this keeps the sequence in sync with the
			// same atomic SQL-based counter path used during ID generation.
			// Store previous value because get_next_sequence() increments before returning.
			// Issuance may advance the counter after the read above. Compare again
			// atomically so a settings save can never rewind an issued sequence.
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic forward-only counter update; intentionally bypasses Options API.
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = GREATEST(CAST(option_value AS UNSIGNED), %d) WHERE option_name = %s",
					$target_value,
					$option_key
				)
			);
		}
	}
}
