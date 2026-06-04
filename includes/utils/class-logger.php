<?php // phpcs:ignore

namespace WINV\Includes\Utils;

use WINV\Includes\DB;
use WINV\Includes\Xpo;
use WINV\Traits\Singleton;

defined( 'ABSPATH' ) || exit;

/**
 * Runtime error logger.
 */
final class Logger {

	use Singleton;

	private const TRANSIENT_TTL = 900;
	private const MAX_ENTRIES   = 20;

	/**
	 * Stored log entries.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $entries = array();

	/**
	 * Whether logs have already been rendered.
	 *
	 * @var bool
	 */
	private $has_rendered = false;

	/**
	 * Constructor.
	 */
	protected function __construct() {

		$debug_mode = ! empty( DB::get_instance()->get_settings()['debugMode'] );

		if ( ! $debug_mode || ! $this->can_store_logs() ) {
			return;
		}

		add_action( 'wp_body_open', array( $this, 'render' ) );
		add_action( 'in_admin_header', array( $this, 'render' ) );
		add_filter( 'wp_die_handler', array( $this, 'filter_wp_die_handler' ), 999 );

		if ( wp_doing_ajax() ) {
			ob_start( array( $this, 'filter_ajax_output' ) );
		}

		$this->entries = $this->load_entries();
	}

	/**
	 * Log a message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Extra context.
	 * @return void
	 */
	public static function log( $message, $context = array() ) {
		self::get_instance()->append_entry(
			array(
				'message' => (string) $message,
				'context' => is_array( $context ) ? $context : array(),
			)
		);
	}

	/**
	 * Log an exception.
	 *
	 * @param string     $message Log message.
	 * @param \Throwable $exception Thrown error.
	 * @param array      $context Extra context.
	 * @return void
	 */
	public static function log_exception( $message, \Throwable $exception, $context = array() ) {
		$context['exception'] = array(
			'message' => $exception->getMessage(),
			'file'    => $exception->getFile(),
			'line'    => $exception->getLine(),
		);

		self::log( $message, $context );
	}

	/**
	 * Render the current user's stored errors.
	 *
	 * @return void
	 */
	public function render() {
		if ( $this->can_store_logs() && empty( $this->entries ) ) {
			$this->entries = $this->load_entries();
		}

		if ( $this->has_rendered || empty( $this->entries ) || ! $this->can_store_logs() ) {
			return;
		}

		$this->has_rendered = true;
		?>
		<div class="winv-runtime-log" style="margin:16px;padding:16px;border-left:4px solid #b42318;background:#fff1f0;color:#7a271a;font:14px/1.5 sans-serif;">
			<strong><?php esc_html_e( 'WowInvoice logged an error in a previous request.', 'wow-pdf-invoices-packing-slips' ); ?></strong>
			<ul style="margin:12px 0 0 20px;padding:0;">
				<?php foreach ( $this->entries as $entry ) : ?>
					<li style="margin-bottom:12px;">
						<div><?php echo esc_html( $entry['message'] ?? '' ); ?></div>
						<?php if ( ! empty( $entry['context'] ) ) : ?>
							<pre style="margin:8px 0 0;padding:12px;background:#ffffff;border:1px solid #f5c2c7;color:#7a271a;white-space:pre-wrap;"><?php echo esc_html( $this->encode_context( $entry['context'] ) ); ?></pre>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php

		$this->clear_entries();
	}

	/**
	 * Inject log data into AJAX responses.
	 *
	 * @param string $output Buffered output.
	 * @return string
	 */
	public function filter_ajax_output( $output ) {
		if ( empty( $this->entries ) && $this->can_store_logs() ) {
			$this->entries = $this->load_entries();
		}

		if ( ! $this->can_store_logs() || empty( $this->entries ) ) {
			return $output;
		}

		$content_type = $this->get_content_type_header();

		if ( $this->is_json_response( $content_type, $output ) ) {
			$decoded = json_decode( $output, true );

			if ( is_array( $decoded ) ) {
				$decoded['winvLogs'] = $this->entries;
				$this->clear_entries();

				$json = wp_json_encode( $decoded );

				return false === $json ? $output : $json;
			}
		}

		if ( $this->is_text_response( $content_type ) ) {
			$rendered = $this->get_ajax_text_output();

			if ( '' !== $rendered ) {
				$this->clear_entries();
				return $rendered . $output;
			}
		}

		return $output;
	}

	/**
	 * Wrap the wp_die handler so logged errors are visible on terminal responses.
	 *
	 * @param callable|string $handler Current die handler.
	 * @return callable
	 */
	public function filter_wp_die_handler( $handler ) {
		return function ( $message, $title = '', $args = array() ) use ( $handler ) {
			if ( empty( $this->entries ) && $this->can_store_logs() ) {
				$this->entries = $this->load_entries();
			}

			if ( $this->can_store_logs() && ! empty( $this->entries ) && ( is_scalar( $message ) || null === $message ) ) {
				$message = $this->get_wp_die_output( (string) $message );
				$this->clear_entries();
			}

			call_user_func( $handler, $message, $title, $args );
		};
	}

	/**
	 * Append an entry for the current admin user.
	 *
	 * @param array<string, mixed> $entry Log entry.
	 * @return void
	 */
	private function append_entry( $entry ) {
		if ( ! $this->can_store_logs() ) {
			return;
		}

		$this->entries[] = $entry;
		$this->entries   = array_slice( $this->entries, -1 * self::MAX_ENTRIES );

		Xpo::set_transient_without_cache( $this->get_transient_key(), $this->entries, self::TRANSIENT_TTL );
	}

	/**
	 * Load entries for the current user.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function load_entries() {
		$entries = Xpo::get_transient_without_cache( $this->get_transient_key() );

		return is_array( $entries ) ? $entries : array();
	}

	/**
	 * Clear stored entries for the current user.
	 *
	 * @return void
	 */
	private function clear_entries() {
		$this->entries = array();

		delete_option( '_transient_' . $this->get_transient_key() );
		delete_option( '_transient_timeout_' . $this->get_transient_key() );
	}

	/**
	 * Check whether the current user can receive logs.
	 *
	 * @return bool
	 */
	private function can_store_logs() {
		return get_current_user_id() > 0 && Flags::is_user_admin();
	}

	/**
	 * Get the current response content type.
	 *
	 * @return string
	 */
	private function get_content_type_header() {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'Content-Type:' ) ) {
				return trim( substr( $header, strlen( 'Content-Type:' ) ) );
			}
		}

		return '';
	}

	/**
	 * Check whether the response should be treated as JSON.
	 *
	 * @param string $content_type Content type header.
	 * @param string $output Response output.
	 * @return bool
	 */
	private function is_json_response( $content_type, $output ) {
		if ( false !== stripos( $content_type, 'application/json' ) ) {
			return true;
		}

		$trimmed = ltrim( $output );

		return '' !== $trimmed && ( '{' === $trimmed[0] || '[' === $trimmed[0] );
	}

	/**
	 * Check whether the response is safe to augment as text.
	 *
	 * @param string $content_type Content type header.
	 * @return bool
	 */
	private function is_text_response( $content_type ) {
		if ( '' === $content_type ) {
			return true;
		}

		return false !== stripos( $content_type, 'text/html' ) || false !== stripos( $content_type, 'text/plain' );
	}

	/**
	 * Get the transient key for the current user.
	 *
	 * @return string
	 */
	private function get_transient_key() {
		return 'winv_runtime_log_' . get_current_user_id();
	}

	/**
	 * Get rendered AJAX log output.
	 *
	 * @return string
	 */
	private function get_ajax_text_output() {
		if ( empty( $this->entries ) ) {
			return '';
		}

		$output  = '<div class="winv-runtime-log" style="margin:16px;padding:16px;border-left:4px solid #b42318;background:#fff1f0;color:#7a271a;font:14px/1.5 sans-serif;">';
		$output .= '<strong>' . esc_html__( 'WowInvoice logged an error in this AJAX request.', 'wow-pdf-invoices-packing-slips' ) . '</strong>';
		$output .= '<ul style="margin:12px 0 0 20px;padding:0;">';

		foreach ( $this->entries as $entry ) {
			$output .= '<li style="margin-bottom:12px;">';
			$output .= '<div>' . esc_html( $entry['message'] ?? '' ) . '</div>';

			if ( ! empty( $entry['context'] ) ) {
				$output .= '<pre style="margin:8px 0 0;padding:12px;background:#ffffff;border:1px solid #f5c2c7;color:#7a271a;white-space:pre-wrap;">';
				$output .= esc_html( $this->encode_context( $entry['context'] ) );
				$output .= '</pre>';
			}

			$output .= '</li>';
		}

		$output .= '</ul></div>';

		return $output;
	}

	/**
	 * Build log output for wp_die pages.
	 *
	 * @param string $message Existing wp_die message.
	 * @return string
	 */
	private function get_wp_die_output( $message ) {
		$output  = '<div class="winv-runtime-log" style="margin:16px 0;padding:16px;border-left:4px solid #b42318;background:#fff1f0;color:#7a271a;font:14px/1.5 sans-serif;">';
		$output .= '<strong>' . esc_html__( 'WowInvoice logged an error in this request.', 'wow-pdf-invoices-packing-slips' ) . '</strong>';
		$output .= '<ul style="margin:12px 0 0 20px;padding:0;">';

		foreach ( $this->entries as $entry ) {
			$output .= '<li style="margin-bottom:12px;">';
			$output .= '<div>' . esc_html( $entry['message'] ?? '' ) . '</div>';

			if ( ! empty( $entry['context'] ) ) {
				$output .= '<pre style="margin:8px 0 0;padding:12px;background:#ffffff;border:1px solid #f5c2c7;color:#7a271a;white-space:pre-wrap;">';
				$output .= esc_html( $this->encode_context( $entry['context'] ) );
				$output .= '</pre>';
			}

			$output .= '</li>';
		}

		$output .= '</ul></div>';

		return wp_kses_post( $message ) . $output;
	}

	/**
	 * Encode context for display.
	 *
	 * @param array $context Log context.
	 * @return string
	 */
	private function encode_context( $context ) {
		$json = wp_json_encode( $context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		return false === $json ? '' : $json;
	}
}