<?php // phpcs:ignore

namespace WINV\Includes\Utils;

use WINV\Includes\DB;

defined( 'ABSPATH' ) || exit;

/**
 * Shared date and time formatting helpers.
 */
class DateTimeFormatter {

	/**
	 * Default date format token string.
	 */
	private const DEFAULT_DATE_FORMAT = 'YYYY-MM-DD';

	/**
	 * Default time format token string.
	 */
	private const DEFAULT_TIME_FORMAT = 'HH:mm:ss';

	/**
	 * Supported date format presets.
	 */
	private const DATE_FORMATS = array(
		'YYYY-MM-DD',
		'YYYY/MM/DD',
		'MM/DD/YYYY',
		'DD/MM/YYYY',
		'DD-MM-YYYY',
		'DD.MM.YYYY',
		'D MMM YYYY',
		'MMM D, YYYY',
		'MMMM D, YYYY',
		'D MMMM YYYY',
		'dddd, MMM D, YYYY',
	);

	/**
	 * Supported time format presets.
	 */
	private const TIME_FORMATS = array(
		'HH:mm:ss',
		'HH:mm',
		'HH.mm',
		'hh:mm A',
		'h:mm A',
		'hh:mm:ss A',
		'h:mm:ss A',
	);

	/**
	 * Token mapping from JS-style formats to WordPress/PHP formats.
	 */
	private const TOKEN_MAP = array(
		'YYYY' => 'Y',
		'YY'   => 'y',
		'MMMM' => 'F',
		'MMM'  => 'M',
		'MM'   => 'm',
		'M'    => 'n',
		'DD'   => 'd',
		'D'    => 'j',
		'dddd' => 'l',
		'ddd'  => 'D',
		'HH'   => 'H',
		'H'    => 'G',
		'hh'   => 'h',
		'h'    => 'g',
		'mm'   => 'i',
		'ss'   => 's',
		'A'    => 'A',
		'a'    => 'a',
	);

	/**
	 * Get the configured WordPress date format.
	 *
	 * @return string
	 */
	public static function get_wp_date_format() {
		return self::to_wp_format( self::get_supported_value( 'dateFormatting', self::DATE_FORMATS, self::DEFAULT_DATE_FORMAT ) );
	}

	/**
	 * Get the configured WordPress time format.
	 *
	 * @return string
	 */
	public static function get_wp_time_format() {
		return self::to_wp_format( self::get_supported_value( 'timeFormatting', self::TIME_FORMATS, self::DEFAULT_TIME_FORMAT ) );
	}

	/**
	 * Format a WooCommerce datetime object.
	 *
	 * @param object|null $datetime Datetime instance with date_i18n support.
	 * @param string      $type date, time, or datetime.
	 * @return string
	 */
	public static function format_wc_datetime( $datetime, $type = 'date' ) {
		if ( empty( $datetime ) || ! is_object( $datetime ) || ! method_exists( $datetime, 'date_i18n' ) ) {
			return '';
		}

		return (string) $datetime->date_i18n( self::get_wp_format( $type ) );
	}

	/**
	 * Format a unix timestamp.
	 *
	 * @param int|string $timestamp Unix timestamp.
	 * @param string     $type date, time, or datetime.
	 * @return string
	 */
	public static function format_timestamp( $timestamp, $type = 'date' ) {
		$timestamp = (int) $timestamp;

		if ( $timestamp <= 0 ) {
			return '';
		}

		return wp_date( self::get_wp_format( $type ), $timestamp );
	}

	/**
	 * Format a date string using the configured plugin format.
	 *
	 * @param string $value Date string or numeric timestamp string.
	 * @param string $type date, time, or datetime.
	 * @return string
	 */
	public static function format_date_string( $value, $type = 'date' ) {
		$timestamp = self::parse_date_string_timestamp( $value );

		if ( null === $timestamp ) {
			return '';
		}

		return self::format_timestamp( $timestamp, $type );
	}

	/**
	 * Get the supported date presets, such as `MMM D, YYYY`.
	 *
	 * @return string[]
	 */
	public static function get_date_presets() {
		return self::DATE_FORMATS;
	}

	/**
	 * Convert a supported date preset to a PHP date format.
	 *
	 * @param string $preset   Date preset.
	 * @param string $fallback Preset used when the value is not supported.
	 * @return string
	 */
	public static function preset_to_php_format( $preset, $fallback = self::DEFAULT_DATE_FORMAT ) {
		$preset = in_array( (string) $preset, self::DATE_FORMATS, true ) ? (string) $preset : $fallback;
		return self::to_wp_format( $preset );
	}

	/**
	 * Resolve a configured format value.
	 *
	 * @param string $key Setting key.
	 * @param array  $allowed Allowed values.
	 * @param string $fallback Fallback value.
	 * @return string
	 */
	private static function get_supported_value( $key, $allowed, $fallback ) {
		$settings = DB::get_instance()->get_settings();
		$value    = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : $fallback;

		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Resolve a WordPress format by display type.
	 *
	 * @param string $type date, time, or datetime.
	 * @return string
	 */
	private static function get_wp_format( $type ) {
		switch ( $type ) {
			case 'datetime':
				return trim( self::get_wp_date_format() . ' ' . self::get_wp_time_format() );
			case 'time':
				return self::get_wp_time_format();
			case 'date':
			default:
				return self::get_wp_date_format();
		}
	}

	/**
	 * Parse a date string into a unix timestamp.
	 *
	 * @param string $value Date string or numeric timestamp string.
	 * @return int|null
	 */
	private static function parse_date_string_timestamp( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = trim( $value );

		if ( '' === $value ) {
			return null;
		}

		if ( ctype_digit( $value ) ) {
			return (int) $value;
		}

		try {
			$date = new \DateTimeImmutable( $value, wp_timezone() );

			return $date->getTimestamp();
		} catch ( \Exception $exception ) {
			$timestamp = strtotime( $value );

			return false === $timestamp ? null : (int) $timestamp;
		}
	}

	/**
	 * Convert stored token strings into WordPress/PHP date tokens.
	 *
	 * @param string $format Token format string.
	 * @return string
	 */
	private static function to_wp_format( $format ) {
		return (string) preg_replace_callback(
			'/YYYY|dddd|ddd|MMMM|MMM|MM|DD|HH|hh|mm|ss|YY|M|D|H|h|A|a/',
			static function ( $matches ) {
				return self::TOKEN_MAP[ $matches[0] ] ?? $matches[0];
			},
			(string) $format
		);
	}
}
