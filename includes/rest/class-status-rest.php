<?php // phpcs:ignore
/**
 * Status REST API.
 *
 * @package WINV\Includes\Rest
 */

namespace WINV\Includes\Rest;

use WINV\Includes\DB;
use WINV\Includes\Filesystem\TempDirs;
use WINV\Includes\Filesystem\PrivateStorageException;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * StatusRest class.
 */
class StatusRest extends BaseRest {

	/**
	 * Recommended upload limit in bytes.
	 */
	private const RECOMMENDED_UPLOAD_LIMIT = 41943040;

	/**
	 * Recommended memory limit in bytes.
	 */
	private const RECOMMENDED_MEMORY_LIMIT = 268435456;

	/**
	 * Recommended execution time in seconds.
	 */
	private const RECOMMENDED_EXECUTION_TIME = 120;

	/**
	 * Recommended max input vars.
	 */
	private const RECOMMENDED_MAX_INPUT_VARS = 1000;

	/**
	 * Get route path.
	 *
	 * @inheritDoc
	 */
	public function get_route_path() {
		return 'status';
	}

	/**
	 * Get routes.
	 *
	 * @inheritDoc
	 */
	public function get_routes() {
		return array(
			array(
				'path'     => '',
				'methods'  => 'GET',
				'callback' => array( $this, 'api_get_status' ),
			),
		);
	}

	/**
	 * Get current environment diagnostics.
	 *
	 * @return \WP_REST_Response
	 */
	public function api_get_status() {
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->build_status_payload(),
			)
		);
	}

	/**
	 * Check permission for API access.
	 *
	 * @return bool
	 */
	public function check_permission() {
		return Flags::is_user_admin();
	}

	/**
	 * Build diagnostics payload.
	 *
	 * @return array<string, mixed>
	 */
	private function build_status_payload() {
		$plugin_data     = $this->get_plugin_data();
		$settings        = DB::get_instance()->get_settings();
		$font_progress   = array(
			'state'    => is_readable( WINV_PATH . 'vendor_prefixed/vendor/mpdf/mpdf/ttfonts/DejaVuSans.ttf' ) ? 'completed' : 'failed',
			'progress' => 100,
			'message'  => __( 'PDF fonts are bundled locally.', 'wow-pdf-invoices-packing-slips' ),
		);
		$upload_dir      = wp_upload_dir( null, false );
		$storage_error   = '';
		$plugin_temp_dir = '';
		try {
			$temp_dirs       = TempDirs::ensure_all();
			$plugin_temp_dir = $temp_dirs['base'];
		} catch ( PrivateStorageException $error ) {
			$storage_error = $error->getMessage();
		}
		$wp_version           = get_bloginfo( 'version' );
		$php_version          = phpversion() ? phpversion() : 'unknown';
		$wc_version           = defined( 'WC_VERSION' ) ? (string) constant( 'WC_VERSION' ) : '';
		$upload_limit_bytes   = (int) wp_max_upload_size();
		$wp_memory_limit      = defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : ini_get( 'memory_limit' );
		$wp_memory_limit      = is_string( $wp_memory_limit ) ? $wp_memory_limit : '';
		$memory_limit_bytes   = $this->human_size_to_bytes( $wp_memory_limit );
		$execution_time       = (int) ini_get( 'max_execution_time' );
		$max_input_vars       = (int) ini_get( 'max_input_vars' );
		$wp_debug_enabled     = defined( 'WP_DEBUG' ) && WP_DEBUG;
		$wp_debug_log         = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		$site_language        = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$timezone_string      = wp_timezone_string();
		$plugin_debug_enabled = ! empty( $settings['debugMode'] );

		$plugin_items = array(
			$this->build_item(
				'plugin_version',
				__( 'WowInvoice Version', 'wow-pdf-invoices-packing-slips' ),
				defined( 'WINV_VER' ) ? WINV_VER : __( 'Unknown', 'wow-pdf-invoices-packing-slips' ),
				'info',
				__( 'Installed plugin version.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'woocommerce_version',
				__( 'WooCommerce', 'wow-pdf-invoices-packing-slips' ),
				$wc_version ? $wc_version : __( 'Not active', 'wow-pdf-invoices-packing-slips' ),
				$wc_version ? 'pass' : 'error',
				$wc_version
					? __( 'WooCommerce is active.', 'wow-pdf-invoices-packing-slips' )
					: __( 'WooCommerce must be active for WowInvoice to work.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'plugin_debug_mode',
				__( 'Plugin Debug Mode', 'wow-pdf-invoices-packing-slips' ),
				$plugin_debug_enabled ? __( 'Enabled', 'wow-pdf-invoices-packing-slips' ) : __( 'Disabled', 'wow-pdf-invoices-packing-slips' ),
				$plugin_debug_enabled ? 'pass' : 'warn',
				$plugin_debug_enabled
					? __( 'Plugin-level debugging is enabled.', 'wow-pdf-invoices-packing-slips' )
					: __( 'Enable this before reproducing issues when support asks for extra diagnostics.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'temp_directory',
				__( 'WowInvoice Temp Directory', 'wow-pdf-invoices-packing-slips' ),
				$plugin_temp_dir,
				( '' !== $plugin_temp_dir && wp_is_writable( $plugin_temp_dir ) ) ? 'pass' : 'error',
				( '' !== $plugin_temp_dir && wp_is_writable( $plugin_temp_dir ) )
					? __( 'Private temporary storage is writable.', 'wow-pdf-invoices-packing-slips' )
					: $storage_error
			),
			$this->build_item(
				'font_assets',
				__( 'Bundled Font Assets', 'wow-pdf-invoices-packing-slips' ),
				$this->format_font_state( $font_progress ),
				$this->map_font_status( $font_progress ),
				isset( $font_progress['message'] ) ? (string) $font_progress['message'] : ''
			),
		);

		$site_items = array(
			$this->build_item(
				'site_url',
				__( 'Site URL', 'wow-pdf-invoices-packing-slips' ),
				home_url(),
				'info',
				__( 'Public site address.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'admin_url',
				__( 'Admin URL', 'wow-pdf-invoices-packing-slips' ),
				admin_url(),
				'info',
				__( 'WordPress admin base URL.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'wordpress_version',
				__( 'WordPress Version', 'wow-pdf-invoices-packing-slips' ),
				$wp_version,
				$this->version_status( $wp_version, $this->read_plugin_requirement( $plugin_data, 'RequiresWP' ) ),
				$this->version_message(
					$wp_version,
					$this->read_plugin_requirement( $plugin_data, 'RequiresWP' ),
					__( 'Installed WordPress version.', 'wow-pdf-invoices-packing-slips' )
				)
			),
			$this->build_item(
				'locale',
				__( 'Site Language', 'wow-pdf-invoices-packing-slips' ),
				$site_language,
				'info',
				__( 'Resolved site locale.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'timezone',
				__( 'Timezone', 'wow-pdf-invoices-packing-slips' ),
				$timezone_string ? $timezone_string : __( 'Not set', 'wow-pdf-invoices-packing-slips' ),
				$timezone_string ? 'pass' : 'warn',
				$timezone_string
					? __( 'Timezone is configured.', 'wow-pdf-invoices-packing-slips' )
					: __( 'Set a named timezone in WordPress settings for consistent timestamps.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'multisite',
				__( 'Multisite', 'wow-pdf-invoices-packing-slips' ),
				is_multisite() ? __( 'Yes', 'wow-pdf-invoices-packing-slips' ) : __( 'No', 'wow-pdf-invoices-packing-slips' ),
				'info',
				__( 'Whether this installation is running in multisite mode.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'wp_debug_log',
				__( 'WordPress Debug Logging', 'wow-pdf-invoices-packing-slips' ),
				$wp_debug_enabled && $wp_debug_log
					? __( 'Enabled', 'wow-pdf-invoices-packing-slips' )
					: __( 'Disabled', 'wow-pdf-invoices-packing-slips' ),
				$wp_debug_enabled && $wp_debug_log ? 'pass' : 'warn',
				$wp_debug_enabled && $wp_debug_log
					? __( 'WordPress error logging is available.', 'wow-pdf-invoices-packing-slips' )
					: __( 'Enable both WP_DEBUG and WP_DEBUG_LOG when support asks for runtime logs.', 'wow-pdf-invoices-packing-slips' )
			),
		);

		$server_items = array(
			$this->build_item(
				'php_version',
				__( 'PHP Version', 'wow-pdf-invoices-packing-slips' ),
				$php_version,
				$this->version_status( $php_version, $this->read_plugin_requirement( $plugin_data, 'RequiresPHP' ) ),
				$this->version_message(
					$php_version,
					$this->read_plugin_requirement( $plugin_data, 'RequiresPHP' ),
					__( 'Installed PHP version.', 'wow-pdf-invoices-packing-slips' )
				)
			),
			$this->build_item(
				'wp_memory_limit',
				__( 'WordPress Memory Limit', 'wow-pdf-invoices-packing-slips' ),
				$wp_memory_limit ? strtoupper( $wp_memory_limit ) : __( 'Unknown', 'wow-pdf-invoices-packing-slips' ),
				$memory_limit_bytes >= self::RECOMMENDED_MEMORY_LIMIT ? 'pass' : 'warn',
				$memory_limit_bytes >= self::RECOMMENDED_MEMORY_LIMIT
					? __( 'Memory limit looks sufficient.', 'wow-pdf-invoices-packing-slips' )
					: sprintf(
						/* translators: %s: recommended memory limit. */
						__( 'Recommended at least %s for reliable PDF generation.', 'wow-pdf-invoices-packing-slips' ),
						size_format( self::RECOMMENDED_MEMORY_LIMIT )
					)
			),
			$this->build_item(
				'upload_limit',
				__( 'Upload Limit', 'wow-pdf-invoices-packing-slips' ),
				$upload_limit_bytes > 0 ? size_format( $upload_limit_bytes ) : __( 'Unknown', 'wow-pdf-invoices-packing-slips' ),
				$upload_limit_bytes >= self::RECOMMENDED_UPLOAD_LIMIT ? 'pass' : 'warn',
				$upload_limit_bytes >= self::RECOMMENDED_UPLOAD_LIMIT
					? __( 'Upload limit looks sufficient.', 'wow-pdf-invoices-packing-slips' )
					: sprintf(
						/* translators: %s: recommended upload limit. */
						__( 'Recommended at least %s for templates, assets, and troubleshooting files.', 'wow-pdf-invoices-packing-slips' ),
						size_format( self::RECOMMENDED_UPLOAD_LIMIT )
					)
			),
			$this->build_item(
				'max_execution_time',
				__( 'Max Execution Time', 'wow-pdf-invoices-packing-slips' ),
				$execution_time > 0 ? (string) $execution_time : __( 'Unlimited', 'wow-pdf-invoices-packing-slips' ),
				( 0 === $execution_time || $execution_time >= self::RECOMMENDED_EXECUTION_TIME ) ? 'pass' : 'warn',
				( 0 === $execution_time || $execution_time >= self::RECOMMENDED_EXECUTION_TIME )
					? __( 'Execution time looks sufficient.', 'wow-pdf-invoices-packing-slips' )
					: sprintf(
						/* translators: %d: recommended execution time. */
						__( 'Recommended at least %d seconds for heavier PDF generation tasks.', 'wow-pdf-invoices-packing-slips' ),
						self::RECOMMENDED_EXECUTION_TIME
					)
			),
			$this->build_item(
				'max_input_vars',
				__( 'Max Input Vars', 'wow-pdf-invoices-packing-slips' ),
				$max_input_vars > 0 ? (string) $max_input_vars : __( 'Unknown', 'wow-pdf-invoices-packing-slips' ),
				$max_input_vars >= self::RECOMMENDED_MAX_INPUT_VARS ? 'pass' : 'warn',
				$max_input_vars >= self::RECOMMENDED_MAX_INPUT_VARS
					? __( 'Input variable limit looks sufficient.', 'wow-pdf-invoices-packing-slips' )
					: sprintf(
						/* translators: %d: recommended max input vars. */
						__( 'Recommended at least %d to avoid settings being truncated.', 'wow-pdf-invoices-packing-slips' ),
						self::RECOMMENDED_MAX_INPUT_VARS
					)
			),
			$this->build_item(
				'server_software',
				__( 'Server Software', 'wow-pdf-invoices-packing-slips' ),
				isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : __( 'Unknown', 'wow-pdf-invoices-packing-slips' ),
				'info',
				__( 'Reported web server software.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'zip_extension',
				__( 'ZIP Extension', 'wow-pdf-invoices-packing-slips' ),
				extension_loaded( 'zip' ) ? __( 'Enabled', 'wow-pdf-invoices-packing-slips' ) : __( 'Disabled', 'wow-pdf-invoices-packing-slips' ),
				extension_loaded( 'zip' ) ? 'pass' : 'error',
				extension_loaded( 'zip' )
					? __( 'ZIP extension is available.', 'wow-pdf-invoices-packing-slips' )
					: __( 'ZIP extension is required for some archive operations.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'mbstring_extension',
				__( 'MBString Extension', 'wow-pdf-invoices-packing-slips' ),
				extension_loaded( 'mbstring' ) ? __( 'Enabled', 'wow-pdf-invoices-packing-slips' ) : __( 'Disabled', 'wow-pdf-invoices-packing-slips' ),
				extension_loaded( 'mbstring' ) ? 'pass' : 'error',
				extension_loaded( 'mbstring' )
					? __( 'MBString extension is available.', 'wow-pdf-invoices-packing-slips' )
					: __( 'MBString extension is required for reliable text rendering.', 'wow-pdf-invoices-packing-slips' )
			),
			$this->build_item(
				'dom_extension',
				__( 'DOM Extension', 'wow-pdf-invoices-packing-slips' ),
				extension_loaded( 'dom' ) ? __( 'Enabled', 'wow-pdf-invoices-packing-slips' ) : __( 'Disabled', 'wow-pdf-invoices-packing-slips' ),
				extension_loaded( 'dom' ) ? 'pass' : 'error',
				extension_loaded( 'dom' )
					? __( 'DOM extension is available.', 'wow-pdf-invoices-packing-slips' )
					: __( 'DOM extension is required for HTML document processing.', 'wow-pdf-invoices-packing-slips' )
			),
		);

		$sections = array(
			array(
				'id'          => 'plugin',
				'label'       => __( 'Plugin', 'wow-pdf-invoices-packing-slips' ),
				'description' => __( 'WowInvoice and WooCommerce specific diagnostics.', 'wow-pdf-invoices-packing-slips' ),
				'items'       => $plugin_items,
			),
			array(
				'id'          => 'site',
				'label'       => __( 'Site', 'wow-pdf-invoices-packing-slips' ),
				'description' => __( 'WordPress installation details that affect invoices and support.', 'wow-pdf-invoices-packing-slips' ),
				'items'       => $site_items,
			),
			array(
				'id'          => 'server',
				'label'       => __( 'Server', 'wow-pdf-invoices-packing-slips' ),
				'description' => __( 'PHP and hosting capabilities relevant to PDF generation.', 'wow-pdf-invoices-packing-slips' ),
				'items'       => $server_items,
			),
		);

		return array(
			'generatedAt' => gmdate( 'c' ),
			'sections'    => $sections,
			'raw'         => array(
				'plugin' => array(
					'version'              => defined( 'WINV_VER' ) ? WINV_VER : '',
					'woocommerce_version'  => $wc_version,
					'plugin_debug_mode'    => $plugin_debug_enabled,
					'temp_directory'       => $plugin_temp_dir,
					'font_download_status' => $font_progress,
				),
				'site'   => array(
					'site_url'      => home_url(),
					'admin_url'     => admin_url(),
					'wordpress'     => $wp_version,
					'locale'        => $site_language,
					'timezone'      => $timezone_string,
					'multisite'     => is_multisite(),
					'debug_enabled' => $wp_debug_enabled,
					'debug_log'     => $wp_debug_log,
				),
				'server' => array(
					'php'                => $php_version,
					'wp_memory_limit'    => $wp_memory_limit,
					'upload_limit'       => $upload_limit_bytes,
					'max_execution_time' => $execution_time,
					'max_input_vars'     => $max_input_vars,
					'server_software'    => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
					'zip'                => extension_loaded( 'zip' ),
					'mbstring'           => extension_loaded( 'mbstring' ),
					'dom'                => extension_loaded( 'dom' ),
					'upload_base_dir'    => isset( $upload_dir['basedir'] ) ? (string) $upload_dir['basedir'] : '',
				),
			),
		);
	}


	/**
	 * Get plugin header data.
	 *
	 * @return array<string, string>
	 */
	private function get_plugin_data() {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return get_plugin_data( WINV_PATH . 'wow-pdf-invoices-packing-slips.php', false, false );
	}

	/**
	 * Build a status item.
	 *
	 * @param string $key Item key.
	 * @param string $label Item label.
	 * @param string $value Item value.
	 * @param string $status Item status.
	 * @param string $message Item helper text.
	 * @return array<string, string>
	 */
	private function build_item( $key, $label, $value, $status, $message ) {
		return array(
			'key'     => (string) $key,
			'label'   => (string) $label,
			'value'   => (string) $value,
			'status'  => (string) $status,
			'message' => (string) $message,
		);
	}

	/**
	 * Convert a human-readable size string to bytes.
	 *
	 * @param string $size Size string.
	 * @return int
	 */
	private function human_size_to_bytes( $size ) {
		if ( '' === $size ) {
			return 0;
		}

		if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
			return (int) wp_convert_hr_to_bytes( $size );
		}

		$normalized = trim( strtoupper( $size ) );
		if ( is_numeric( $normalized ) ) {
			return (int) $normalized;
		}

		$unit  = substr( $normalized, -1 );
		$value = (float) $normalized;

		switch ( $unit ) {
			case 'G':
				return (int) ( $value * GB_IN_BYTES );
			case 'M':
				return (int) ( $value * MB_IN_BYTES );
			case 'K':
				return (int) ( $value * KB_IN_BYTES );
			default:
				return (int) $value;
		}
	}

	/**
	 * Read plugin requirement value.
	 *
	 * @param array<string, string> $plugin_data Plugin header data.
	 * @param string                $field Header field name.
	 * @return string
	 */
	private function read_plugin_requirement( $plugin_data, $field ) {
		if ( empty( $plugin_data[ $field ] ) ) {
			return '';
		}

		return (string) $plugin_data[ $field ];
	}

	/**
	 * Derive status from version requirement.
	 *
	 * @param string $current Current version.
	 * @param string $required Required version.
	 * @return string
	 */
	private function version_status( $current, $required ) {
		if ( '' === $required ) {
			return 'info';
		}

		return version_compare( $current, $required, '>=' ) ? 'pass' : 'error';
	}

	/**
	 * Build version helper message.
	 *
	 * @param string $current Current version.
	 * @param string $required Required version.
	 * @param string $fallback Fallback message.
	 * @return string
	 */
	private function version_message( $current, $required, $fallback ) {
		if ( '' === $required ) {
			return $fallback;
		}

		if ( version_compare( $current, $required, '>=' ) ) {
			return sprintf(
				/* translators: %s: required version. */
				__( 'Meets the plugin requirement of %s or higher.', 'wow-pdf-invoices-packing-slips' ),
				$required
			);
		}

		return sprintf(
			/* translators: %s: required version. */
			__( 'Requires %s or higher.', 'wow-pdf-invoices-packing-slips' ),
			$required
		);
	}

	/**
	 * Map font progress payload to a label.
	 *
	 * @param array<string, mixed> $font_progress Font progress payload.
	 * @return string
	 */
	private function format_font_state( $font_progress ) {
		$state    = isset( $font_progress['state'] ) ? (string) $font_progress['state'] : 'pending';
		$progress = isset( $font_progress['progress'] ) ? (int) $font_progress['progress'] : 0;

		if ( 'completed' === $state ) {
			return __( 'Ready', 'wow-pdf-invoices-packing-slips' );
		}

		return sprintf(
			/* translators: 1: state label, 2: progress percent. */
			__( '%1$s (%2$d%%)', 'wow-pdf-invoices-packing-slips' ),
			ucfirst( $state ),
			$progress
		);
	}

	/**
	 * Map font progress payload to a status string.
	 *
	 * @param array<string, mixed> $font_progress Font progress payload.
	 * @return string
	 */
	private function map_font_status( $font_progress ) {
		$state = isset( $font_progress['state'] ) ? (string) $font_progress['state'] : 'pending';

		if ( 'completed' === $state ) {
			return 'pass';
		}

		if ( 'failed' === $state ) {
			return 'error';
		}

		return 'warn';
	}
}
