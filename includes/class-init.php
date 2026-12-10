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
use WINV\Includes\Documents\NumberingSettings;
use WINV\Includes\Documents\SequenceBackfill;
use WINV\Includes\Frontend\FrontendDownload;
use WINV\Includes\Integrations\DocumentNotificationManager;
use WINV\Includes\Utils\Options;
use WINV\Includes\Admin\Notice\Notice;
use WINV\Includes\Utils\Hooks;
use WINV\Includes\Integrations\EmailAttachments;
use WINV\Includes\Integrations\EmailDownloadButton;
use WINV\Includes\Integrations\EmailPlaceholders;
use WINV\Includes\Rest\Rest;
use WINV\Includes\Mcp\Activity;
use WINV\Includes\Mcp\AdminRest;
use WINV\Includes\Mcp\OAuthBridge;
use WINV\Includes\Mcp\OAuthProvider;
use WINV\Includes\Mcp\Server;
use WINV\Includes\Filesystem\CacheCleanup;
use WINV\Includes\Filesystem\TempDirs;
use WINV\Includes\Utils\Flags;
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

		add_action( 'admin_init', array( Upgrader::class, 'maybe_run' ) );
		add_action( 'action_scheduler_ensure_recurring_actions', array( Upgrader::class, 'maybe_run' ) );
		add_action( SequenceBackfill::HOOK, array( SequenceBackfill::class, 'run_batch' ), 10, 3 );
		add_action( 'winv_sequence_changed', array( NumberingSettings::class, 'record_change' ), 10, 4 );

		add_action(
			'init',
			function () {
				DB::get_instance()->update_install_timestamp();
				wp_clear_scheduled_hook( 'winv_font_download_event' );
				TempDirs::purge_legacy_public_dir();
				CacheCleanup::register_hooks();
				CacheCleanup::maybe_schedule_cleanup();
				add_image_size( 'winv_pdf_product_thumb', 60, 60, true );
			}
		);

		new Ajax();
		new Rest();
		Server::hooks();
		\WINV\Includes\Mcp\Artifacts::hooks();
		add_action( 'winv_mcp_cleanup', array( \WINV\Includes\Mcp\Reviews::class, 'cleanup' ) );
		OAuthProvider::hooks();
		add_action( 'init', array( OAuthBridge::class, 'register' ), 0 );
		add_action( 'rest_api_init', array( AdminRest::class, 'register' ) );
		add_action( 'winv_mcp_cleanup', array( Activity::class, 'cleanup' ) );
		\WINV\Includes\Integrations\WowSubscription\Integration::hooks();
		new EmailAttachments();
		new EmailDownloadButton();
		new EmailPlaceholders();
		new DocumentNotificationManager();
		new Hooks();
		DocumentVerification::init();

		// Notice registers REST routes (e.g. the hello bar dismissal endpoint) on rest_api_init.
		// REST requests do not satisfy is_admin(), so it must be instantiated outside that gate or
		// the route 404s; its admin-only hooks simply never fire on non-admin requests.
		new Notice();

		if ( is_admin() ) {
			new PluginActions();
			new Options();
			new OrderEditWidget();
			new OrderList();
			add_action( 'admin_init', array( $this, 'maybe_redirect_to_onboarding' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'load_dashboard_scripts' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'load_order_list_bulk_actions_script' ) );
		} else {
			new FrontendDownload();
		}

		add_filter( 'body_class', array( $this, 'body_class_callback' ) );
	}

	/**
	 * Add a body class on the frontend, site-wide.
	 *
	 * @param array $classes Body classes.
	 * @return array
	 */
	public function body_class_callback( $classes ) {
		$classes[] = 'winv-page';
		return $classes;
	}

	/**
	 * Script for bulk actions in order list page.
	 *
	 * @return void
	 */
	public function load_order_list_bulk_actions_script() {
		$page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Check for HPOS (High-Performance Order Storage) Screen.
		if ( 'wc-orders' === $page && ! isset( $_GET['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			Utils::enqueue_script(
				'winv-order-list-bulk-actions',
				'order-list-bulk-actions',
				array(
					'strategy' => 'defer',
				)
			);

			wp_localize_script(
				'winv-order-list-bulk-actions',
				'winvOrderListBulkActions',
				array(
					'bulkPrintEndpoint' => add_query_arg(
						array(
							'action'   => 'winv_bulk_print_document',
							'doc'      => 'inv',
							'_wpnonce' => wp_create_nonce( 'winv_bulk_print_document:inv' ),
						),
						admin_url( 'admin-post.php' )
					),
					'strings'           => array(
						'title'                    => __( 'Bulk Print Invoices', 'wow-pdf-invoices-packing-slips' ),
						'preparing'                => __( 'Preparing print jobs...', 'wow-pdf-invoices-packing-slips' ),
						/* translators: 1: current print job number, 2: total number of print jobs */
						'printing'                 => __( 'Printing %1$d of %2$d...', 'wow-pdf-invoices-packing-slips' ),
						'done'                     => __( 'Print jobs sent. You can close this dialog.', 'wow-pdf-invoices-packing-slips' ),
						'cancelled'                => __( 'Printing cancelled.', 'wow-pdf-invoices-packing-slips' ),
						'errorPrefix'              => __( 'Bulk print failed:', 'wow-pdf-invoices-packing-slips' ),
						'close'                    => __( 'Close', 'wow-pdf-invoices-packing-slips' ),
						'cancel'                   => __( 'Cancel', 'wow-pdf-invoices-packing-slips' ),
						'printCurrent'             => __( 'Print Current PDF', 'wow-pdf-invoices-packing-slips' ),
						'next'                     => __( 'Next PDF', 'wow-pdf-invoices-packing-slips' ),
						'finish'                   => __( 'Finish', 'wow-pdf-invoices-packing-slips' ),
						'starting'                 => __( 'Starting...', 'wow-pdf-invoices-packing-slips' ),
						/* translators: 1: current PDF number, 2: total number of PDFs */
						'ready'                    => __( 'PDF %1$d of %2$d is ready. Print it, then continue to the next PDF.', 'wow-pdf-invoices-packing-slips' ),
						'fetchFailed'              => __( 'Could not prepare print jobs.', 'wow-pdf-invoices-packing-slips' ),
						'noOrders'                 => __( 'Please select at least one order to print.', 'wow-pdf-invoices-packing-slips' ),
						'noInvoices'               => __( 'No invoices available for selected orders.', 'wow-pdf-invoices-packing-slips' ),
						'iframeLoadTimeout'        => __( 'Iframe load timeout.', 'wow-pdf-invoices-packing-slips' ),
						'iframeLoadFailed'         => __( 'Iframe load failed.', 'wow-pdf-invoices-packing-slips' ),
						'pdfRequestFailed'         => __( 'PDF request failed.', 'wow-pdf-invoices-packing-slips' ),
						'pdfRequestEmpty'          => __( 'PDF request returned an empty file.', 'wow-pdf-invoices-packing-slips' ),
						/* translators: 1: number of selected orders */
						'selectedMeta'             => __( '%1$d selected', 'wow-pdf-invoices-packing-slips' ),
						/* translators: 1: number of print jobs ready */
						'printJobsReadyMeta'       => __( '%1$d print jobs ready', 'wow-pdf-invoices-packing-slips' ),
						/* translators: 1: number of completed print jobs, 2: total number of print jobs, 3: number of selected orders */
						'completedSelectedMeta'    => __( '%1$d/%2$d completed - %3$d selected', 'wow-pdf-invoices-packing-slips' ),
						/* translators: 1: number of completed print jobs, 2: total number of print jobs */
						'completedMeta'            => __( '%1$d/%2$d completed', 'wow-pdf-invoices-packing-slips' ),
						'optionsMessage'           => __( 'Choose print layout options.', 'wow-pdf-invoices-packing-slips' ),
						'multipleDocumentsPerPage' => __( 'Multiple documents in one page', 'wow-pdf-invoices-packing-slips' ),
						'rowsPerPage'              => __( 'Documents per row', 'wow-pdf-invoices-packing-slips' ),
						'continue'                 => __( 'Continue', 'wow-pdf-invoices-packing-slips' ),
					),
				)
			);

			wp_set_script_translations( 'winv-order-list-bulk-actions', 'wow-pdf-invoices-packing-slips', WINV_PATH . 'languages/' );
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

		wp_localize_script(
			'winv-ui',
			'winvAdmin',
			apply_filters(
				'winv_admin_data',
				array(
					'ajax'                        => admin_url( 'admin-ajax.php' ),
					'canManageMcp'                 => current_user_can( 'manage_options' ) ? 'yes' : 'no',
					'canEditOrders'                => current_user_can( 'edit_shop_orders' ) ? 'yes' : 'no', // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers the order-editing capability.
					'mcpAdapterUrl'                => current_user_can( 'install_plugins' ) || current_user_can( 'activate_plugins' ) ? admin_url( 'plugins.php' ) : '',
					'applicationPasswordsUrl'     => admin_url( 'profile.php#application-passwords-section' ),
					'adminPost'                   => admin_url( 'admin-post.php' ),
					'url'                         => WINV_URL,
					'db_url'                      => admin_url( 'admin.php?page=winv-dashboard#' ),
					'version'                     => WINV_VER,
					'nonce'                       => wp_create_nonce( 'winv-nonce' ),
					'previewNonce'                => wp_create_nonce( 'winv_preview_document' ),
					'decimal_sep'                 => get_option( 'woocommerce_price_decimal_sep', '.' ),
					'num_decimals'                => get_option( 'woocommerce_price_num_decimals', '2' ),
					'currency_pos'                => get_option( 'woocommerce_currency_pos', 'left' ),
					'currencySymbol'              => function_exists( 'get_woocommerce_currency_symbol' ) ? trim( get_woocommerce_currency_symbol() ) : '$',
					'currencyCode'                => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
					'weightUnit'                  => get_option( 'woocommerce_weight_unit' ),
					'dimensionUnit'               => get_option( 'woocommerce_dimension_unit' ),
					'userInfo'                    => array(
						'name'  => $user_info->first_name ? $user_info->first_name . ( $user_info->last_name ? ' ' . $user_info->last_name : '' ) : $user_info->user_login,
					),
					'settings'                    => DB::get_instance()->get_settings(),
					'onboarding'                  => DB::get_instance()->get_onboarding_data(),
					'storeDefaults'               => Utils::get_localized_store_defaults(),
					'documentNotificationEmailSettingsUrls' => DocumentNotificationManager::get_email_settings_urls(),
					'isWooMarketplace'            => defined( 'WINV_WOO_MARKETPLACE' ) && WINV_WOO_MARKETPLACE === true ? 'true' : 'false',
					'nextNumbers'                 => DocumentService::get_preview_next_number(),
					'productPlaceholderImageLink' => wc_placeholder_img_src(),
					'helloBar'                    => in_array( 'hide', Notice::get_hellobar_config(), true ) ? 'hide' : false,
				)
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

			$hash = DB::get_instance()->get_onboarding_data()['completed'] ? 'overview' : 'onboarding';

			wp_safe_redirect( admin_url( "admin.php?page=winv-dashboard#{$hash}" ) );
			exit;
		}
	}

	/**
	 * Force users who haven't completed onboarding onto the onboarding screen,
	 * no matter which dashboard hash/tab they try to load directly.
	 * Checked server-side (instead of in the React app) so the redirect happens
	 * before the dashboard bundle is even requested.
	 *
	 * @return void
	 */
	public function maybe_redirect_to_onboarding() {
		$page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'winv-dashboard' !== $page || isset( $_GET['winv_onboarding_redirect'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		if ( ! Flags::is_user_admin() ) {
			return;
		}

		$onboarding = DB::get_instance()->get_onboarding_data();

		if ( ! empty( $onboarding['completed'] ) ) {
			return;
		}

		$redirect_url = add_query_arg(
			array(
				'page'                     => 'winv-dashboard',
				'winv_onboarding_redirect' => 1,
			),
			admin_url( 'admin.php' )
		) . '#onboarding';

		wp_safe_redirect( $redirect_url );
		exit;
	}
}
