<?php // phpcs:ignore

namespace WINV\Includes\Documents\Abstracts;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\DB;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\DocumentSettingsResolver;
use WINV\Includes\Documents\OrderMeta;
use WINV\Includes\Mcp\Configuration;
use WINV\Includes\Templates\TemplateManager;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract base class for document generation.
 *
 * This class provides common functionality for document rendering and metadata access.
 */
abstract class BaseDocument implements Document {

	/**
	 * DB Instance
	 *
	 * @var \WINV\Includes\DB
	 */
	protected $db;

	/**
	 * TemplateManager Instance
	 *
	 * @var \WINV\Includes\Templates\TemplateManager
	 */
	protected $template_manager;

	/**
	 * Order
	 *
	 * @var WC_Order|WC_Order_Refund
	 */
	protected $order;

	/**
	 * Order Meta Helper
	 *
	 * @var OrderMeta
	 */
	protected $order_meta;

	/**
	 * Preview settings override.
	 *
	 * @var array
	 */
	protected $settings_override = array();

	/**
	 * Whether this document instance is used for preview rendering.
	 *
	 * @var bool
	 */
	protected $is_preview = false;

	/**
	 * Settings resolver.
	 *
	 * @var DocumentSettingsResolver
	 */
	protected $settings_resolver;

	/**
	 * Constructor
	 *
	 * @param WC_Order|WC_Order_Refund $order The WooCommerce order object.
	 * @param bool                     $init Whether to initialize the document immediately.
	 * @param array                    $settings_override Optional preview settings override.
	 * @param bool                     $is_preview Whether this instance is for preview rendering.
	 * @param bool                     $initialize_hash Whether to initialize the verification hash.
	 */
	public function __construct( $order, $init = false, $settings_override = array(), $is_preview = false, $initialize_hash = true ) {
		$this->order             = $order;
		$this->order_meta        = new OrderMeta( $order, $this->get_type() );
		$this->db                = DB::get_instance();
		$this->settings_resolver = new DocumentSettingsResolver();
		$this->template_manager  = TemplateManager::class;
		$this->settings_override = is_array( $settings_override ) ? $settings_override : array();
		$this->is_preview        = (bool) $is_preview;
		if ( ! $this->is_preview && $this->is_removed() ) {
			return;
		}
		if ( $initialize_hash ) {
			$this->generate_hash();
		}

		if ( $init ) {
			if ( ! $this->is_preview && \WINV\Includes\Mcp\IssuedFiles::enabled() && $this->should_generate()
				&& ! $this->order_meta->has_metadata( 'timestamp' ) && ! $this->order_meta->has_metadata( 'id' ) ) {
				$this->order_meta->update_metadata( 'tracking_started', time() );
			}
			$this->init_document();
		}
	}

	/**
	 * Get metadata helper
	 *
	 * @return OrderMeta
	 */
	public function metadata(): OrderMeta {
		return $this->order_meta;
	}

	/**
	 * Initialize the document.
	 *
	 * Documents with only timestamp-backed state use this default behavior.
	 *
	 * @return void
	 */
	public function init_document() {
		if ( ! $this->is_removed() ) {
			$this->ensure_timestamp();
		}
	}

	/**
	 * Get the document timestamp.
	 *
	 * @return int
	 */
	public function get_timestamp(): int {
		return (int) $this->order_meta->get_metadata( 'timestamp' );
	}

	/**
	 * Retrieves the settings for a document, either historical or latest.
	 *
	 * @param string|null $key Optional specific setting key to retrieve. If null, returns all settings.
	 * @return mixed The document settings.
	 */
	protected function get_settings( $key = null ) {
		$historical_document = $this instanceof HistoricalSettingsDocument ? $this : null;
		$settings            = $this->settings_resolver->resolve(
			$this,
			$this->order_meta,
			(array) $this->db->get_data( $this->get_type() ),
			$this->settings_override,
			$this->is_preview,
			(int) $this->order->get_id(),
			$historical_document
		);

		return isset( $key ) ? $settings[ $key ] ?? null : $settings;
	}

	/**
	 * Generates a document for the given order.
	 *
	 * @return string The generated document output.
	 */
	public function generate_document(): string {
		if ( ! $this->is_preview ) {
			$hash   = $this->get_hash();
			$result = Configuration::lock(
				function () use ( $hash ) {
					$this->order->read_meta_data( true );
					if ( $this->is_removed() || $hash !== $this->get_hash() ) {
						return false;
					}
					$this->increment_download_count();
					return true;
				}
			);
			if ( true !== $result ) {
				return '';
			}
		}

		return $this->template_manager::generate(
			$this->get_settings(),
			$this->order
		);
	}

	/**
	 * Get the filename for the document.
	 *
	 * @return string
	 */
	public function get_filename(): string {
		return $this->build_default_filename( $this->get_filename_prefix() );
	}

	/**
	 * Determine whether this document should be generated.
	 *
	 * @return bool
	 */
	public function should_generate(): bool {
		if ( $this->is_removed() ) {
			return false;
		}

		/**
		 * Filter whether a document may be generated for an order.
		 *
		 * Runs before document-specific checks such as the zero-total setting,
		 * which can still refuse a document this filter allows.
		 *
		 * @param bool                     $should Whether the document may be generated.
		 * @param string                   $type   Document type, such as inv, pi, ps or dn.
		 * @param WC_Order|WC_Order_Refund $order  Order the document is for.
		 */
		return (bool) apply_filters( 'winv_should_generate_document', true, $this->get_type(), $this->order );
	}

	/**
	 * Check whether a merchant must restore the document before issuance.
	 *
	 * @return bool
	 */
	protected function is_removed(): bool {
		return $this->order_meta->has_metadata( 'removed' );
	}

	/**
	 * Ensure document timestamp metadata exists.
	 *
	 * @return void
	 */
	protected function ensure_timestamp() {
		if ( ! $this->order_meta->has_metadata( 'timestamp' ) ) {
			$this->assign_timestamp();
		}
	}

	/** // phpcs:ignore
	 *
	 * @inheritDoc
	 */
	public function generate_hash( $regenerate = false ) {
		if ( $this->is_removed() || ( ! $regenerate && $this->order_meta->has_metadata( 'hash' ) ) ) {
			return;
		}

		$this->order_meta->update_metadata( 'hash', wp_generate_password( 10, false ) );
	}

	/** // phpcs:ignore
	 *
	 * @inheritDoc
	 */
	public function get_hash(): string {
		return (string) $this->order_meta->get_metadata( 'hash' );
	}

	/**
	 * Assign a timestamp to the document.
	 *
	 * @return void
	 */
	protected function assign_timestamp() {
		$this->order_meta->update_metadata( 'timestamp', time() );
	}

	/**
	 * Build a default PDF filename from the order number.
	 *
	 * @param string $prefix Filename prefix.
	 * @return string
	 */
	protected function build_default_filename( string $prefix ): string {
		$order_number = $this->order->get_order_number();

		return $prefix . '-' . preg_replace( '/[^a-zA-Z0-9\-_]/', '-', (string) $order_number ) . '.pdf';
	}

	/**
	 * Get the default filename prefix for documents using the base filename builder.
	 *
	 * @return string
	 */
	protected function get_filename_prefix(): string {
		return $this->get_type();
	}

	/**
	 * Increment issue count.
	 *
	 * @return void
	 */
	protected function increment_download_count() {
		$this->increment_count( 'dl_count' );
	}

	/**
	 * Increment reset count
	 *
	 * @return void
	 */
	protected function increment_reset_count() {
		$this->increment_count( 'reset_count' );
	}

	/**
	 * Increment count
	 *
	 * @param string $count_key The meta key for the count.
	 * @return void
	 */
	protected function increment_count( $count_key ) {
		$count = intval( $this->order_meta->get_metadata( $count_key, 0 ) );
		$this->order_meta->update_metadata( $count_key, $count + 1 );
	}

	/**
	 * Check if current email is selected in attach-to-email settings.
	 *
	 * @param string $email_id WooCommerce email id.
	 * @return bool
	 */
	protected function has_selected_email_attachment( string $email_id ): bool {
		if ( '' === $email_id ) {
			return false;
		}

		$selected_email_types = array_map( 'strval', (array) $this->get_settings( 'attachToEmail' ) );

		return in_array( $email_id, $selected_email_types, true );
	}

	/**
	 * Get the primary document PDF attachment path for the given email.
	 *
	 * @param string $email_id WooCommerce email id.
	 * @return array
	 */
	protected function get_primary_email_attachment_paths( string $email_id ): array {
		if ( ! $this->has_selected_email_attachment( $email_id ) ) {
			return array();
		}

		$path = DocumentService::get_or_create_pdf_path( (int) $this->order->get_id(), $this->get_type() );

		return $path ? array( $path ) : array();
	}
}
