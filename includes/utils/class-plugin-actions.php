<?php // phpcs:ignore

namespace WINV\Includes\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin Actions
 */
class PluginActions {

	/**
	 * Constructor
	 */
	public function __construct() {
		add_filter( 'plugin_action_links_' . WINV_BASE, array( $this, 'plugin_action_links_callback' ) );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_settings_meta' ), 10, 2 );
	}

	/**
	 * Adds quick action links below the plugin name.
	 *
	 * @param array $links Default plugin action links.
	 * @return array Modified plugin action links.
	 */
	public function plugin_action_links_callback( $links ) {
		$setting_link = array(
			'winv_overview' => '<a href="' . esc_url( admin_url( 'admin.php?page=winv-dashboard#overview' ) ) . '">' . esc_html__( 'Documents', 'wow-pdf-invoices-packing-slips' ) . '</a>',
		);

		return array_merge( $setting_link, $links );
	}

	/**
	 * Adds extra links to the plugin row meta on the plugins page.
	 *
	 * @param array  $links Existing plugin meta links.
	 * @param string $file  Plugin file path.
	 * @return array Modified plugin meta links.
	 */
	public function plugin_settings_meta( $links, $file ) {
		if ( strpos( $file, 'wow-pdf-invoices-packing-slips.php' ) !== false ) {
			$new_links = array(
				'winv_docs'    => '<a href="https://wpxpo.com/docs/wowinvoice/" target="_blank">' . esc_html__( 'Docs', 'wow-pdf-invoices-packing-slips' ) . '</a>',
				'winv_support' => '<a href="https://www.wpxpo.com/contact/" target="_blank">' . esc_html__( 'Support', 'wow-pdf-invoices-packing-slips' ) . '</a>',
			);
			$links     = array_merge( $links, $new_links );
		}
		return $links;
	}
}
