<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * Groups prepared document rows by subscription.
 *
 * @package WINV\Includes\Integrations\WowSubscription
 */

namespace WINV\Includes\Integrations\WowSubscription;

defined( 'ABSPATH' ) || exit;

/**
 * Pure grouping of prepared rows. Without a subscription context there is one plain group.
 */
class ItemGrouper {

	/**
	 * Build item groups.
	 *
	 * Subscription groups come first, in the order their first line appears in the order.
	 * The one-time group comes last. Rows keep their incoming (already sorted) order.
	 *
	 * @param array      $items      Prepared paid rows.
	 * @param array      $free_items Prepared $0 rows.
	 * @param array|null $context    Subscription context, or null.
	 * @param array      $options    Keys: group_title (string), show_interval (bool), show_installment (bool), installment_label (string),
	 *                               down_payment_title (string), one_time_title (string).
	 * @return array<int,array{key:string,kind:string,title:string,subtitle:string,items:array,free_items:array}>
	 */
	public static function group( array $items, array $free_items, $context, array $options ) {
		if ( ! is_array( $context ) || ! self::has_subscription_row( array_merge( $items, $free_items ), $context ) ) {
			return array( self::plain( $items, $free_items ) );
		}

		$groups = array();
		$first  = array();
		foreach ( array( 'items' => $items, 'free_items' => $free_items ) as $bucket => $rows ) {
			foreach ( $rows as $row ) {
				$item_id     = self::row_item_id( $row );
				$contract_id = (int) ( $context['items'][ $item_id ]['contract_id'] ?? 0 );
				$key         = $contract_id > 0 && isset( $context['contracts'][ $contract_id ] ) ? 'contract:' . $contract_id : 'one_time';
				if ( ! isset( $groups[ $key ] ) ) {
					$groups[ $key ] = self::new_group( $key, $contract_id, $context, $options );
				}
				$groups[ $key ][ $bucket ][] = $row;
				if ( $item_id > 0 && ( ! isset( $first[ $key ] ) || $item_id < $first[ $key ] ) ) {
					$first[ $key ] = $item_id;
				}
			}
		}

		uksort(
			$groups,
			static function ( $left, $right ) use ( $first ) {
				if ( 'one_time' === $left || 'one_time' === $right ) {
					return 'one_time' === $left ? 1 : -1;
				}
				return ( $first[ $left ] ?? PHP_INT_MAX ) <=> ( $first[ $right ] ?? PHP_INT_MAX );
			}
		);

		return array_values( $groups );
	}

	/**
	 * Get the order item a prepared row stands for. Credit-note rows point at the refunded line.
	 *
	 * @param array $row Prepared row.
	 * @return int
	 */
	public static function row_item_id( array $row ) {
		if ( ! empty( $row['original_order_item_id'] ) ) {
			return (int) $row['original_order_item_id'];
		}
		return (int) ( $row['order_item_id'] ?? 0 );
	}

	/**
	 * The single group used when grouping does not apply.
	 *
	 * @param array $items      Prepared paid rows.
	 * @param array $free_items Prepared $0 rows.
	 * @return array
	 */
	public static function plain( array $items, array $free_items ) {
		return array(
			'key'        => 'all',
			'kind'       => 'plain',
			'title'      => '',
			'subtitle'   => '',
			'items'      => array_values( $items ),
			'free_items' => array_values( $free_items ),
		);
	}

	/**
	 * Check whether any row belongs to a known subscription.
	 *
	 * @param array $rows    Prepared rows.
	 * @param array $context Subscription context.
	 * @return bool
	 */
	private static function has_subscription_row( array $rows, array $context ) {
		foreach ( $rows as $row ) {
			$contract_id = (int) ( $context['items'][ self::row_item_id( $row ) ]['contract_id'] ?? 0 );
			if ( $contract_id > 0 && isset( $context['contracts'][ $contract_id ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Start a group.
	 *
	 * @param string $key         Group key.
	 * @param int    $contract_id Contract ID, or 0 for one-time items.
	 * @param array  $context     Subscription context.
	 * @param array  $options     Grouping options.
	 * @return array
	 */
	private static function new_group( $key, $contract_id, array $context, array $options ) {
		if ( 'one_time' === $key ) {
			return array(
				'key'        => $key,
				'kind'       => 'one_time',
				'title'      => (string) ( $options['one_time_title'] ?? '' ),
				'subtitle'   => '',
				'items'      => array(),
				'free_items' => array(),
			);
		}

		$contract = $context['contracts'][ $contract_id ];
		return array(
			'key'        => $key,
			'kind'       => 'subscription',
			'title'      => Settings::fill(
				Settings::normalize_placeholders( 'wowsubGroupTitle', (string) ( $options['group_title'] ?? '' ) ),
				array( 'subscription_number' => (string) ( $contract['number'] ?? $contract_id ) )
			),
			'subtitle'   => self::subtitle( $contract_id, $context, $options ),
			'items'      => array(),
			'free_items' => array(),
		);
	}

	/**
	 * Text beside a subscription heading.
	 *
	 * Split payments show where this order sits in the plan ("Installment 2 of 4"), or that it pays
	 * the down payment, which is installment one. Other plans show their billing interval.
	 *
	 * @param int   $contract_id Contract ID.
	 * @param array $context     Subscription context.
	 * @param array $options     Grouping options.
	 * @return string
	 */
	private static function subtitle( $contract_id, array $context, array $options ) {
		$contract = $context['contracts'][ $contract_id ];
		if ( 'split_payment' !== ( $contract['family'] ?? '' ) ) {
			return ! empty( $options['show_interval'] ) ? (string) ( $contract['interval'] ?? '' ) : '';
		}
		if ( empty( $options['show_installment'] ) ) {
			return '';
		}
		$installment = null;
		$down        = false;
		foreach ( (array) ( $context['items'] ?? array() ) as $facts ) {
			if ( $contract_id !== (int) ( $facts['contract_id'] ?? 0 ) ) {
				continue;
			}
			if ( null === $installment && is_array( $facts['installment'] ?? null ) && (int) ( $facts['installment']['total'] ?? 0 ) > 0 ) {
				$installment = $facts['installment'];
			}
			$down = $down || (float) ( $facts['down_payment']['amount'] ?? 0 ) > 0;
		}
		if ( null === $installment ) {
			return '';
		}
		$key = $down ? 'down_payment_title' : 'installment_label';
		return Settings::fill(
			Settings::normalize_placeholders( $down ? 'wowsubDownPaymentTitle' : 'wowsubInstallmentLabel', (string) ( $options[ $key ] ?? '' ) ),
			array(
				'installment_number' => (string) (int) $installment['current'],
				'installment_count'  => (string) (int) $installment['total'],
			)
		);
	}
}
