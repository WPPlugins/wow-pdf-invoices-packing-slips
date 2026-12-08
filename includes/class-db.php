<?php // phpcs:ignore

namespace WINV\Includes;

use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\SequentialIdGenerator;
use WINV\Includes\Utils\Sanitizer;
use WINV\Includes\Utils\BuilderValidator;
use WINV\Traits\Singleton;

defined( 'ABSPATH' ) || exit;

/**
 * Database Class
 */
class DB {

	use Singleton;

	/**
	 * WordPress option key for storing shipping rules.
	 */
	private const OPTION_KEY = 'winv-data';

	/**
	 * WordPress option key for storing plugin settings.
	 */
	private const SETTINGS_KEY = 'winv-settings';

	/**
	 * WordPress option key for storing plugin installation timestamp.
	 */
	private const INSTALL_TIMESTAMP_KEY = 'winv-install-timestamp';

	/**
	 * WordPress option key for storing onboarding completion state.
	 */
	private const ONBOARDING_KEY = 'winv-onboarding';

	/**
	 * Update install timestamp.
	 *
	 * @return int
	 */
	public function update_install_timestamp() {
		$curr_install_timestamp = get_option( self::INSTALL_TIMESTAMP_KEY, false );
		if ( ! empty( $curr_install_timestamp ) || is_numeric( $curr_install_timestamp ) ) {
			return $curr_install_timestamp;
		}
		$time = time();
		update_option( self::INSTALL_TIMESTAMP_KEY, $time, true );
		return $time;
	}

	/**
	 * Get plugin installation timestamp.
	 *
	 * @return int
	 */
	public function get_install_timestamp() {
		$timestamp = get_option( self::INSTALL_TIMESTAMP_KEY, null );

		if ( empty( $timestamp ) || ! is_numeric( $timestamp ) ) {
			$timestamp = $this->update_install_timestamp();
		}

		return $timestamp;
	}

	/**
	 * Reset install timestamp
	 *
	 * @return void
	 */
	public function reset_install_timestamp() {
		delete_option( self::INSTALL_TIMESTAMP_KEY );
	}

	/**
	 * Get onboarding completion state.
	 *
	 * @return array
	 */
	public function get_onboarding_data() {
		return get_option(
			self::ONBOARDING_KEY,
			array(
				'completed'   => false,
				'completedAt' => null,
				'data'        => array(),
			)
		);
	}

	/**
	 * Mark onboarding as completed, storing the completion time and selected data.
	 * Onboarding is only ever completed once, so previously stored completion data is preserved.
	 *
	 * @param array $data Selected onboarding data (e.g. document type, preferences).
	 * @return array
	 */
	public function complete_onboarding( $data = array() ) {
		$existing = $this->get_onboarding_data();

		if ( ! empty( $existing['completed'] ) ) {
			return $existing;
		}

		$onboarding = array(
			'completed'   => true,
			'completedAt' => time(),
			'data'        => $data,
		);

		update_option( self::ONBOARDING_KEY, $onboarding, true );

		return $onboarding;
	}

	/**
	 * Get plugin settings
	 *
	 * @param string|null $type Document Type.
	 * @return array
	 */
	public function get_data( $type = null ) {
		$data = get_option( self::OPTION_KEY, array() );
		$data = wp_parse_args( $data, DocumentRegistry::get_data_defaults() );

		if ( $type ) {
			return $data[ $type ] ?? null;
		}

		return $data;
	}

	/**
	 * Get plugin settings
	 *
	 * @param array $_data data.
	 * @return bool
	 */
	public function update_data( $_data ) {
		return true === \WINV\Includes\Mcp\Configuration::lock( function () use ( $_data ) {
			return $this->update_data_locked( $_data );
		} );
	}

	private function update_data_locked( $_data ) {
		if ( ! is_array( $_data ) || is_wp_error( BuilderValidator::validate( $_data ) ) ) {
			return false;
		}
		// Unregistered fields are never taken from the request.
		$_data = BuilderValidator::without_unknown_fields( $_data );

		// Defense in depth: sanitize regardless of caller (REST callback already
		// sanitizes, but the persistence layer must never trust its input).
		$_data         = Sanitizer::sanitize_document_data( $_data );
		$existing_data = $this->get_data();

		$doc_data   = $_data['data'] ?? array();
		$store_data = $_data['store'] ?? array();

		if ( ! empty( $doc_data ) ) {
			$type = $doc_data['type'] ?? '';

			if ( ! in_array( $type, DocumentRegistry::get_types(), true ) ) {
				return false;
			}

			$previous_settings = (array) ( $existing_data[ $type ] ?? array() );
			unset( $doc_data['numberStart'] );
			$doc_data = apply_filters( 'winv_document_settings_before_save', $doc_data, $type );
			if ( is_wp_error( BuilderValidator::validate( array( 'data' => $doc_data ) ) ) ) {
				return false;
			}
			$doc_data = BuilderValidator::without_unknown_document_fields( $doc_data );
			$doc_data = Sanitizer::sanitize_document_data( $doc_data, $type );
			// Keep stored settings of inactive extensions (e.g. Pro) intact.
			$doc_data = array_replace( BuilderValidator::unknown_document_fields( $previous_settings ), $doc_data );

			// The saved start belongs to sequence controls, including for older builders.
			unset( $doc_data['numberStart'] );
			if ( array_key_exists( 'numberStart', $previous_settings ) ) {
				$doc_data['numberStart'] = $previous_settings['numberStart'];
			}

			if ( 'sl' === $type ) {
				$doc_data['customWidth']  = isset( $doc_data['customWidth'] ) ? max( 0.1, min( 100, (float) $doc_data['customWidth'] ) ) : 4;
				$doc_data['customHeight'] = isset( $doc_data['customHeight'] ) ? max( 0.1, min( 100, (float) $doc_data['customHeight'] ) ) : 6;
			}

			$existing_data[ $type ] = $doc_data;
		}

		if ( ! empty( $store_data ) ) {
			if ( array_key_exists( 'storeTaxLabel', $store_data ) ) {
				$store_data['storeTaxLabel'] = trim( wp_strip_all_tags( (string) $store_data['storeTaxLabel'] ) );
			}

			$existing_data['store'] = $store_data;
		}

		if ( ! update_option( self::OPTION_KEY, $existing_data, true ) && $existing_data !== get_option( self::OPTION_KEY, array() ) ) {
			return false;
		}
		if ( ! empty( $doc_data ) && 'inv' === $type && ( $previous_settings['yearlyResetMonth'] ?? 'none' ) !== ( $doc_data['yearlyResetMonth'] ?? 'none' ) ) {
			SequentialIdGenerator::sync_yearly_reset_marker( $type, $doc_data['yearlyResetMonth'] ?? 'none' );
		}
		if ( ! empty( $doc_data ) ) {
			/**
			 * Runs after validated document settings have been persisted.
			 *
			 * @param string $type Document type.
			 * @param array $doc_data Newly saved settings.
			 * @param array $previous_settings Previous document settings.
			 */
			do_action( 'winv_document_settings_saved', $type, $doc_data, $previous_settings );
		}

		return true;
	}

	/**
	 * Get store data
	 *
	 * @return array
	 */
	public function get_store_data() {
		$data = $this->get_data();
		return $data['store'] ?? array();
	}

	/**
	 * Get plugin settings
	 *
	 * @return array
	 */
	public function get_settings() {
		$settings = get_option( self::SETTINGS_KEY, array() );
		return wp_parse_args(
			$settings,
			array(
				'dateFormatting'              => 'YYYY-MM-DD',
				'timeFormatting'              => 'HH:mm:ss',
				'extendCurrencySymbolSupport' => false,
				'fontSubSettings'             => false,
				'isRTL'                       => false,
				'debugMode'                   => false,
			)
		);
	}

	/**
	 * Update plugin settings
	 *
	 * @param array $new_settings new settings.
	 * @return void
	 */
	public function update_settings( $new_settings ) {
		return true === \WINV\Includes\Mcp\Configuration::lock( function () use ( $new_settings ) {
			return $this->update_settings_locked( $new_settings );
		} );
	}

	private function update_settings_locked( $new_settings ) {
		$new_settings = Sanitizer::sanitize_settings( $new_settings );
		$args         = wp_parse_args( $new_settings, self::get_settings() );

		return update_option( self::SETTINGS_KEY, $args, true ) || $args === get_option( self::SETTINGS_KEY, array() );
	}
}
