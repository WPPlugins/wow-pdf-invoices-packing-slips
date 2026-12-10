<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * WowSubscription settings stored with each document template.
 *
 * @package WINV\Includes\Integrations\WowSubscription
 */

namespace WINV\Includes\Integrations\WowSubscription;

defined( 'ABSPATH' ) || exit;

/**
 * Defaults and lookups for the "WowSubscription" customization section.
 */
class Settings {

	/**
	 * Documents that show prices.
	 */
	const PRICED_DOCUMENTS = array( 'inv', 'pi', 'cn' );

	/**
	 * Documents for individual shipments.
	 */
	const SHIPPING_DOCUMENTS = array( 'ps', 'dn' );

	/**
	 * Documents the integration applies to.
	 */
	const DOCUMENTS = array( 'inv', 'pi', 'cn', 'ps', 'dn' );

	/**
	 * Boolean settings and their defaults.
	 */
	const TOGGLES = array(
		'wowsubShowInterval'      => true,
		'wowsubShowBillingPeriod' => true,
		'wowsubShowSignupFee'     => true,
		'wowsubShowInstallment'   => true,
		'wowsubShowDelivery'      => true,
	);

	/**
	 * Text settings and their defaults.
	 */
	const TEXTS = array(
		'wowsubGroupTitle'          => 'Subscription {{subscription_number}}',
		'wowsubOneTimeTitle'        => 'One-time Purchase',
		'wowsubBillingPeriodFormat' => 'MMM D, YYYY',
		'wowsubSignupFeeLabel'      => 'Sign-up fee (One-time): {{signup_fee}}',
		'wowsubInstallmentLabel'    => 'Installment {{installment_number}} of {{installment_count}}',
		'wowsubDownPaymentTitle'    => 'Down payment',
		'wowsubDeliveryLabel'       => 'Delivery {{delivery_number}} of {{delivery_count}}',
	);

	/**
	 * Field-specific aliases for labels saved with the original placeholder names.
	 */
	const LEGACY_PLACEHOLDERS = array(
		'wowsubGroupTitle'       => array( 'id' => 'subscription_number' ),
		'wowsubSignupFeeLabel'   => array( 'amount' => 'signup_fee' ),
		'wowsubInstallmentLabel' => array( 'x' => 'installment_number', 'y' => 'installment_count' ),
		'wowsubDownPaymentTitle' => array( 'x' => 'installment_number', 'y' => 'installment_count' ),
		'wowsubDeliveryLabel'    => array( 'x' => 'delivery_number', 'y' => 'delivery_count' ),
	);

	/**
	 * Read a boolean setting.
	 *
	 * @param array  $data Template settings.
	 * @param string $key  Setting key.
	 * @return bool
	 */
	public static function enabled( array $data, $key ) {
		if ( ! array_key_exists( $key, self::TOGGLES ) ) {
			return false;
		}
		return array_key_exists( $key, $data ) ? self::to_bool( $data[ $key ] ) : self::TOGGLES[ $key ];
	}

	/**
	 * Read a text setting, falling back to its default when empty.
	 *
	 * @param array  $data Template settings.
	 * @param string $key  Setting key.
	 * @return string
	 */
	public static function text( array $data, $key ) {
		$value = isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
		return self::normalize_placeholders( $key, '' !== $value ? $value : self::default_text( $key ) );
	}

	/**
	 * Convert stored aliases to their current names within one label.
	 *
	 * @param string $key   Setting key.
	 * @param string $value Saved label.
	 * @return string
	 */
	public static function normalize_placeholders( $key, $value ) {
		foreach ( self::LEGACY_PLACEHOLDERS[ $key ] ?? array() as $old => $name ) {
			$value = str_replace( '{{' . $old . '}}', '{{' . $name . '}}', $value );
		}
		return $value;
	}

	/**
	 * Get the translated default of a text setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function default_text( $key ) {
		if ( ! function_exists( '__' ) ) {
			return (string) ( self::TEXTS[ $key ] ?? '' );
		}
		switch ( $key ) {
			case 'wowsubGroupTitle':
				/* translators: {{subscription_number}} is replaced with the subscription number. Keep it untranslated. */
				return __( 'Subscription {{subscription_number}}', 'wow-pdf-invoices-packing-slips' );
			case 'wowsubOneTimeTitle':
				return __( 'One-time Purchase', 'wow-pdf-invoices-packing-slips' );
			case 'wowsubBillingPeriodFormat':
				return 'MMM D, YYYY';
			case 'wowsubSignupFeeLabel':
				/* translators: {{signup_fee}} is replaced with the fee. Keep it untranslated. */
				return __( 'Sign-up fee (One-time): {{signup_fee}}', 'wow-pdf-invoices-packing-slips' );
			case 'wowsubInstallmentLabel':
				/* translators: {{installment_number}} and {{installment_count}} are replaced with numbers. Keep them untranslated. */
				return __( 'Installment {{installment_number}} of {{installment_count}}', 'wow-pdf-invoices-packing-slips' );
			case 'wowsubDownPaymentTitle':
				return __( 'Down payment', 'wow-pdf-invoices-packing-slips' );
			case 'wowsubDeliveryLabel':
				/* translators: {{delivery_number}} and {{delivery_count}} are replaced with numbers. Keep them untranslated. */
				return __( 'Delivery {{delivery_number}} of {{delivery_count}}', 'wow-pdf-invoices-packing-slips' );
		}
		return '';
	}

	/**
	 * All defaults, for builder defaults and validation.
	 *
	 * @return array<string,bool|string>
	 */
	public static function defaults() {
		return array_merge( self::TOGGLES, self::TEXTS );
	}

	/**
	 * Replace `{{name}}` placeholders.
	 *
	 * @param string               $template Text with placeholders.
	 * @param array<string,string> $values   Values keyed by placeholder name.
	 * @return string
	 */
	public static function fill( $template, array $values ) {
		foreach ( $values as $name => $value ) {
			$template = str_replace( '{{' . $name . '}}', (string) $value, $template );
		}
		return $template;
	}

	/**
	 * Normalize a stored boolean.
	 *
	 * @param bool|int|string|null $value Stored value.
	 * @return bool
	 */
	private static function to_bool( $value ) {
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
		}
		return (bool) $value;
	}
}
