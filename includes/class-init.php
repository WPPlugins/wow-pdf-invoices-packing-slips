<?php // phpcs:ignore
/**
 * Initialization Action.
 *
 * @package WINV
 */
namespace WINV\Includes;

use WINV\Includes\Admin\OrderEditWidget;
use WINV\Includes\Admin\OrderList;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\DocumentVerification;
use WINV\Includes\Frontend\FrontendDownload;
use WINV\Includes\Integrations\DocumentNotificationManager;
use WINV\Includes\Utils\Logger;
use WINV\Includes\Utils\Options;
use WINV\Includes\Utils\Notice;
use WINV\Includes\Utils\Hooks;
use WINV\Includes\Integrations\EmailAttachments;
use WINV\Includes\Integrations\EmailDownloadButton;
use WINV\Includes\Integrations\EmailPlaceholders;
use WINV\Includes\Rest\Rest;
use WINV\Includes\Filesystem\CacheCleanup;
use WINV\Includes\Filesystem\FontDownloader;
use WINV\Includes\Utils\Deactive;
use WINV\Includes\Utils\OurPlugins;
use WINV\Includes\Utils\PluginActions;
use WINV\Includes\Utils\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Initialization class.
 */
class Init {

	/**
	 * Setup class.
	 */
	public function __construct() {
		add_action( 'activated_plugin', array( $this, 'activation_redirect' ) );
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Load plugin
	 *
	 * @return void
	 */
	public function init() {
		if ( ! class_exists( '\WooCommerce' ) ) {
			return;
		}

		add_action(
			'init',
			function () {
				DB::get_instance()->update_install_timestamp();
				FontDownloader::register_hooks();
				FontDownloader::maybe_queue_download();
				CacheCleanup::register_hooks();
				CacheCleanup::maybe_schedule_cleanup();
			}
		);

		new Ajax();
		new Rest();
		new EmailAttachments();
		new EmailDownloadButton();
		new EmailPlaceholders();
		new DocumentNotificationManager();
		new Hooks();
		DocumentVerification::init();
		Logger::get_instance();

		if ( is_admin() ) {
			new Deactive();
			new PluginActions();
			new Notice();
			new Options();
			new OurPlugins();
			new OrderEditWidget();
			new OrderList();
			add_action( 'admin_enqueue_scripts', array( $this, 'load_dashboard_scripts' ) );
		} else {
			new FrontendDownload();
		}
	}

	/**
	 * Only Backend CSS and JS Scripts
	 *
	 * @return void
	 */
	public function load_dashboard_scripts() {
		global $pagenow;
		$page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$in_wc_submenu_page = ( 'admin.php' === $pagenow && 'winv-dashboard' === $page );

		if ( ! $in_wc_submenu_page ) {
			return;
		}

		Utils::enqueue_style( 'winv-editor-css', 'winv-backend', array( 'wp-components' ) );

		$user_info = get_userdata( get_current_user_id() );

		wp_enqueue_media();
		wp_enqueue_editor();

		Utils::enqueue_script(
			'winv-editor-script',
			'winv-backend',
			array(
				'strategy' => 'defer',
			)
		);

		wp_set_script_translations( 'winv-editor-script', 'wow-pdf-invoices-packing-slips', WINV_PATH . 'languages/' );

		$wow_plugins = Xpo::get_wow_products_details();

		wp_localize_script(
			'winv-editor-script',
			'winvAdmin',
			array(
				'ajax'                                  => admin_url( 'admin-ajax.php' ),
				'adminPost'                             => admin_url( 'admin-post.php' ),
				'url'                                   => WINV_URL,
				'db_url'                                => admin_url( 'admin.php?page=winv-dashboard#' ),
				'version'                               => WINV_VER,
				'isActive'                              => Xpo::is_lc_active(),
				'license'                               => get_option( 'edd_winv_license_key' ),
				'nonce'                                 => wp_create_nonce( 'winv-nonce' ),
				'previewNonce'                          => wp_create_nonce( 'winv_preview_document' ),
				'decimal_sep'                           => get_option( 'woocommerce_price_decimal_sep', '.' ),
				'num_decimals'                          => get_option( 'woocommerce_price_num_decimals', '2' ),
				'currency_pos'                          => get_option( 'woocommerce_currency_pos', 'left' ),
				'currencySymbol'                        => function_exists( 'get_woocommerce_currency_symbol' ) ? trim( get_woocommerce_currency_symbol() ) : '$',
				'currencyCode'                          => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
				'weightUnit'                            => get_option( 'woocommerce_weight_unit' ),
				'dimensionUnit'                         => get_option( 'woocommerce_dimension_unit' ),
				'products'                              => $wow_plugins['products'],
				'products_active'                       => $wow_plugins['products_active'],
				'userInfo'                              => array(
					'name'  => $user_info->first_name ? $user_info->first_name . ( $user_info->last_name ? ' ' . $user_info->last_name : '' ) : $user_info->user_login,
					'email' => $user_info->user_email,
				),
				'show_lic_page'                         => defined( 'WINV_PRO_VER' ) ? 'true' : 'false',
				'settings'                              => DB::get_instance()->get_settings(),
				'storeDefaults'                         => Utils::get_localized_store_defaults(),
				'documentNotificationEmailSettingsUrls' => DocumentNotificationManager::get_email_settings_urls(),
				'helloBar'                              => Xpo::get_transient_without_cache( 'winv_helloBar_ysl_2026_1' ),
				'isWooMarketplace'                      => defined( 'WINV_WOO_MARKETPLACE' ) && WINV_WOO_MARKETPLACE === true ? 'true' : 'false',
				'nextNumbers'                           => DocumentService::get_preview_next_number(),
				'productPlaceholderImageLink'           => wc_placeholder_img_src(),
			)
		);
	}

	/**
	 * Redirect After Active Plugin
	 *
	 * @param string $plugin Plugin name.
	 */
	public function activation_redirect( $plugin ) {
		if ( 'wow-pdf-invoices-packing-slips/wow-pdf-invoices-packing-slips.php' === $plugin ) {
			$action = sanitize_text_field( wp_unslash( $_POST['action'] ?? '' ) ); // phpcs:ignore
			if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || 'activate-selected' === $action ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}
			exit( wp_safe_redirect( admin_url( 'admin.php?page=winv-dashboard#overview' ) ) ); // phpcs:ignore
		}
	}
}
