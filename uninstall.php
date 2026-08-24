<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package wow-pdf-invoices-packing-slips
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Determine whether this site has enabled cleanup on uninstall.
 *
 * @return bool
 */
function winv_should_cleanup_on_uninstall() {
	$settings = get_option( 'winv-settings', array() );

	if ( ! is_array( $settings ) ) {
		return false;
	}

	$settings = wp_parse_args(
		$settings,
		array(
			'cleanUpOnUninstall' => false,
		)
	);

	return (bool) $settings['cleanUpOnUninstall'];
}

/**
 * Cleanup plugin data for the current blog.
 *
 * @return bool True if cleanup ran.
 */
function winv_cleanup_current_blog() {
	if ( ! winv_should_cleanup_on_uninstall() ) {
		return false;
	}

	$option_keys = array(
		'winv-data',
		'winv-settings',
		'winv-install-timestamp',
		'edd_winv_license_key',
		'edd_winv_license_data',
	);

	foreach ( $option_keys as $option_key ) {
		delete_option( $option_key );
	}

	// Clear scheduled events that belong to this plugin (best-effort).
	$crons = _get_cron_array();
	if ( is_array( $crons ) ) {
		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $events ) {
				if ( 0 !== strpos( (string) $hook, 'winv_' ) ) {
					continue;
				}
				wp_clear_scheduled_hook( $hook );
			}
		}
	}

	return true;
}

$winv_did_any_cleanup = false;

if ( is_multisite() && function_exists( 'get_sites' ) ) {
	$winv_sites = get_sites( array( 'fields' => 'ids' ) );

	if ( is_array( $winv_sites ) ) {
		foreach ( $winv_sites as $winv_site_id ) {
			switch_to_blog( (int) $winv_site_id );
			$winv_did_any_cleanup = winv_cleanup_current_blog() || $winv_did_any_cleanup;
			restore_current_blog();
		}
	}

	// If we cleaned any site, also remove network-level transients for the same prefix.
	if ( $winv_did_any_cleanup ) {
		global $wpdb;
		if ( ! empty( $wpdb->sitemeta ) ) {
			$winv_site_patterns = array(
				'_site_transient_winv_%',
				'_site_transient_timeout_winv_%',
			);

			foreach ( $winv_site_patterns as $winv_pattern ) {
				$winv_like = $wpdb->esc_like( rtrim( $winv_pattern, '%' ) ) . '%';
				$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $winv_like )
				);
			}
		}
	}
} else {
	$winv_did_any_cleanup = winv_cleanup_current_blog();
}
