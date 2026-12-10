<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * Builds the subscription detail rows shown under a document line.
 *
 * @package WINV\Includes\Integrations\WowSubscription
 */

namespace WINV\Includes\Integrations\WowSubscription;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: turns one line's subscription facts and the document settings into rows.
 */
class SubscriptionMetaBuilder {

	/**
	 * Build rows for one line.
	 *
	 * Packing slips and delivery notes omit payment details and can show delivery numbers.
	 *
	 * @param array|null $facts    The line's facts from the context, or null.
	 * @param string     $doc_type Document type.
	 * @param array      $data     Template settings.
	 * @param callable   $money    Formats an amount as plain text: function ( float $amount ): string.
	 * @param callable   $date     Formats a `Y-m-d` date with a date preset: function ( string $date, string $preset ): string.
	 * @return array<int,array{label:string,value:string}>
	 */
	public static function rows( $facts, $doc_type, array $data, callable $money, callable $date ) {
		if ( ! is_array( $facts ) || ! in_array( $doc_type, Settings::DOCUMENTS, true ) ) {
			return array();
		}
		$priced = in_array( $doc_type, Settings::PRICED_DOCUMENTS, true );
		$rows   = array();

		$period = $facts['billing_period'] ?? null;
		if ( Settings::enabled( $data, 'wowsubShowBillingPeriod' ) && is_array( $period ) && ! empty( $period['start'] ) && ! empty( $period['end'] ) ) {
			$format = Settings::text( $data, 'wowsubBillingPeriodFormat' );
			$rows[] = array(
				'label' => function_exists( '__' ) ? __( 'Billing period', 'wow-pdf-invoices-packing-slips' ) : 'Billing period',
				'value' => call_user_func( $date, (string) $period['start'], $format ) . ' – ' . call_user_func( $date, (string) $period['end'], $format ),
			);
		}

		$fee = $facts['signup_fee'] ?? null;
		if ( $priced && Settings::enabled( $data, 'wowsubShowSignupFee' ) && is_array( $fee ) && (float) ( $fee['amount'] ?? 0 ) > 0 ) {
			$rows[] = self::text_row( Settings::fill( Settings::text( $data, 'wowsubSignupFeeLabel' ), array( 'signup_fee' => call_user_func( $money, (float) $fee['amount'] ) ) ) );
		}

		// Installments and down payments belong to the whole plan, so the group heading shows them.

		$delivery = $facts['delivery'] ?? null;
		if ( in_array( $doc_type, Settings::SHIPPING_DOCUMENTS, true ) && Settings::enabled( $data, 'wowsubShowDelivery' ) && is_array( $delivery ) && (int) ( $delivery['total'] ?? 0 ) > 0 ) {
			$rows[] = self::text_row(
				Settings::fill(
					Settings::text( $data, 'wowsubDeliveryLabel' ),
					array(
						'delivery_number' => (string) (int) $delivery['current'],
						'delivery_count'  => (string) (int) $delivery['total'],
					)
				)
			);
		}

		return $rows;
	}

	/**
	 * A row whose whole text comes from one setting.
	 *
	 * @param string $text Row text.
	 * @return array{label:string,value:string}
	 */
	private static function text_row( $text ) {
		return array(
			'label' => '',
			'value' => $text,
		);
	}
}
