<?php // phpcs:ignore

namespace WINV\Includes\Documents\Abstracts;

defined( 'ABSPATH' ) || exit;

/**
 * Document capability for documents that persist historical settings snapshots.
 */
interface HistoricalSettingsDocument {

	/**
	 * Get setting keys that should always come from the latest configuration.
	 *
	 * @return array
	 */
	public function get_live_setting_keys();

	/**
	 * Persist a historical settings snapshot for the document.
	 *
	 * @return void
	 */
	public function store_settings_snapshot();

	/**
	 * Clear any stored historical settings snapshot.
	 *
	 * @return void
	 */
	public function clear_settings_snapshot();

	/**
	 * Whether this document should read from historical settings snapshots.
	 *
	 * @return bool
	 */
	public function should_use_historical_settings();
}
