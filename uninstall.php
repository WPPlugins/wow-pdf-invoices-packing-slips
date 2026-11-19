<?php
/** Remove WowInvoice's MCP policy, activity, and authorization records. */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/mcp/class-oauth-store.php';

use WINV\Includes\Mcp\OAuthStore;

OAuthStore::each_site(
	static function () {
		wp_clear_scheduled_hook( 'winv_mcp_cleanup' );
		OAuthStore::uninstall();
		delete_option( 'winv_mcp_settings' );
		delete_option( 'winv_mcp_activity' );
		delete_option( 'winv_mcp_reviews' );
	}
);
