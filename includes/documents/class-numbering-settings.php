<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The plugin autoloader uses hyphenated class filenames.
/**
 * Read and update document numbering settings.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\DB;
use WINV\Includes\Mcp\Configuration;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Shared numbering settings operations.
 */
final class NumberingSettings {

	public const MAX_NEXT = 2147483647;

	private const HISTORY_OPTION = 'winv_sequence_history';
	private const HISTORY_LIMIT  = 20;

	/**
	 * Get the numbered settings types and labels.
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		$registered = DocumentRegistry::get_custom_id_supported_documents();

		/**
		 * Filter document types managed on the Numbering settings tab.
		 *
		 * @param string[] $types Registered numbered document types to display.
		 */
		$types = (array) apply_filters( 'winv_numbered_document_types', array( 'inv' ) );

		$labels = DocumentRegistry::get_labels();
		$result = array();
		foreach ( $types as $type ) {
			if ( in_array( $type, $registered, true ) ) {
				$result[ $type ] = $labels[ $type ];
			}
		}
		return $result;
	}

	/**
	 * List the data for each Numbering card.
	 *
	 * @return array
	 */
	public static function entries(): array {
		$history = (array) get_option( self::HISTORY_OPTION, array() );
		$entries = array();
		foreach ( self::types() as $type => $label ) {
			$settings = (array) DB::get_instance()->get_data( $type );
			$entry    = array(
				'type'           => $type,
				'label'          => $label,
				'mode'           => self::uses_order_number( $settings ) ? 'order' : 'sequence',
				'next'           => null,
				'formatted_next' => '',
				'floor'          => 0,
				'floor_document' => null,
				'unchecked'      => 0,
				'number_start'   => max( 1, (int) ( $settings['numberStart'] ?? 1 ) ),
				'yearly_reset'   => 'none' !== ( $settings['yearlyResetMonth'] ?? 'none' ),
				'history'        => array_map( array( self::class, 'history_labels' ), $history[ $type ] ?? array() ),
			);
			if ( 'sequence' === $entry['mode'] ) {
				$state                   = SequentialIdGenerator::preview_state( $type );
				$highest                 = SequenceLedger::blockers( $type, $state['cycle'], 1, 1 );
				$entry['next']           = $state['next'];
				$entry['formatted_next'] = self::format_preview( $state['next'], $settings );
				$entry['floor']          = $highest[0]['seq'] ?? 0;
				$entry['floor_document'] = $highest ? self::with_edit_links( $highest )[0] : null;
				$entry['unchecked']      = SequenceLedger::unchecked_count( $type );
			}
			$entries[] = $entry;
		}
		return $entries;
	}

	/**
	 * Format and validate a proposed next number without making changes.
	 *
	 * @param string $type Document type.
	 * @param int    $next Proposed next number.
	 * @return array|WP_Error
	 */
	public static function preview( string $type, int $next ) {
		$settings = (array) DB::get_instance()->get_data( $type );
		if ( self::uses_order_number( $settings ) ) {
			return self::order_mode_error();
		}
		$state    = SequentialIdGenerator::preview_state( $type );
		$blockers = SequenceLedger::blockers( $type, $state['cycle'], $next );
		return array(
			'formatted' => self::format_preview( $next, $settings ),
			'valid'     => empty( $blockers ),
			'blockers'  => self::with_edit_links( $blockers ),
		);
	}

	/**
	 * Save the next number, its yearly start, and history in one transaction.
	 *
	 * @param string $type          Document type.
	 * @param int    $next          New next number.
	 * @param int    $expected_next Last displayed next number.
	 * @return true|WP_Error
	 */
	public static function save( string $type, int $next, int $expected_next ) {
		return Configuration::transaction(
			static function () use ( $type, $next, $expected_next ) {
				$data     = (array) Configuration::get( 'winv-data' );
				$settings = (array) ( $data[ $type ] ?? array() );
				if ( self::uses_order_number( $settings ) ) {
					return self::order_mode_error();
				}

				$result = SequentialIdGenerator::set_next( $type, $next, $expected_next );
				if ( is_wp_error( $result ) ) {
					return $result;
				}

				$settings['numberStart'] = $next;
				$data[ $type ]           = $settings;
				Configuration::put( 'winv-data', $data );
				return true;
			}
		);
	}

	/**
	 * Advance a reviewed MCP number. Its review already owns the settings write.
	 *
	 * @param string $type Document type.
	 * @param int    $next  Reviewed next number.
	 * @return true|WP_Error
	 */
	public static function advance_reviewed( string $type, int $next ) {
		return Configuration::lock(
			static function () use ( $type, $next ) {
				$state = SequentialIdGenerator::preview_state( $type );
				if ( $next < max( $state['next'], $state['stored_next'] ) ) {
					return new WP_Error( 'below_current_next', __( 'Choose a number greater than the current sequence counter.', 'wow-pdf-invoices-packing-slips' ) );
				}
				return SequentialIdGenerator::set_next( $type, $next, $state['next'] );
			}
		);
	}

	/**
	 * Record a sequence change, including a deletion rollback.
	 *
	 * @param string $type   Document type.
	 * @param int    $from   Previous next number.
	 * @param int    $to     New next number.
	 * @param string $reason Change reason.
	 * @return void
	 */
	public static function record_change( string $type, int $from, int $to, string $reason ): void {
		Configuration::lock(
			static function () use ( $type, $from, $to, $reason ) {
				$history = (array) Configuration::get( self::HISTORY_OPTION );
				$entries = $history[ $type ] ?? array();
				array_unshift(
					$entries,
					array(
						'time'   => time(),
						'user'   => get_current_user_id(),
						'type'   => $type,
						'from'   => $from,
						'to'     => $to,
						'reason' => $reason,
					)
				);
				$history[ $type ] = array_slice( $entries, 0, self::HISTORY_LIMIT );
				Configuration::put( self::HISTORY_OPTION, $history );
			}
		);
	}

	/**
	 * Add authorized edit links to rows. Refunds link to their parent order.
	 *
	 * @param array $rows Ledger rows.
	 * @return array
	 */
	public static function with_edit_links( array $rows ): array {
		foreach ( $rows as &$row ) {
			$order = wc_get_order( $row['order_id'] );
			if ( $order instanceof WC_Order_Refund ) {
				$order = wc_get_order( $order->get_parent_id() );
			}
			if ( $order instanceof WC_Order && current_user_can( 'edit_shop_order', $order->get_id() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce maps this order-specific capability.
				$row['edit_url']     = esc_url_raw( $order->get_edit_order_url() );
				$row['order_number'] = $order->get_order_number();
			}
		}
		return $rows;
	}

	/**
	 * Add display strings for history without storing names or locale-dependent dates.
	 *
	 * @param array $entry Stored history entry.
	 * @return array
	 */
	private static function history_labels( array $entry ): array {
		$user                = $entry['user'] ? get_userdata( $entry['user'] ) : false;
		$entry['user_label'] = $user ? $user->display_name : __( 'System', 'wow-pdf-invoices-packing-slips' );
		$entry['date_label'] = wp_date( get_option( 'date_format' ), $entry['time'] );
		return $entry;
	}

	/**
	 * Use today's date as a sample for both order and document date shortcodes.
	 *
	 * @param int   $next     Proposed next number.
	 * @param array $settings Document settings.
	 * @return string
	 */
	private static function format_preview( int $next, array $settings ): string {
		$now = time();
		return DocumentNumberFormatter::format( $next, $settings, $now, $now );
	}

	/**
	 * Tell whether the builder uses WooCommerce order numbers.
	 *
	 * @param array $settings Document settings.
	 * @return bool
	 */
	private static function uses_order_number( array $settings ): bool {
		return 'order' === ( $settings['numberType'] ?? '' );
	}

	/**
	 * Report an attempted sequence operation in order-number mode.
	 *
	 * @return WP_Error
	 */
	private static function order_mode_error(): WP_Error {
		return new WP_Error( 'order_number_mode', __( 'Uses order numbers. Nothing to reset.', 'wow-pdf-invoices-packing-slips' ), array( 'status' => 422 ) );
	}
}
