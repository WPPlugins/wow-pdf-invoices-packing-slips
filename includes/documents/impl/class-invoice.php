<?php // phpcs:ignore
/**
 * Invoice document.
 *
 * @package WINV\Includes\Documents
 */

namespace WINV\Includes\Documents\Impl;

use WINV\Includes\Documents\Abstracts\EmailAttachableDocument;
use WINV\Includes\Documents\Abstracts\BaseNumberedDocument;
use WINV\Includes\Documents\Abstracts\HistoricalSettingsDocument;
use WINV\Includes\Documents\DocumentSettingsResolver;
use WINV\Includes\Filesystem\TempDirs;
use WINV\Includes\Makers\UblMaker;
use WINV\Includes\Ubl\DocumentContext;
use WINV\Includes\Utils\Flags;
use WINV\Traits\CustomId;

defined( 'ABSPATH' ) || exit;

/**
 * Invoice
 */
final class Invoice extends BaseNumberedDocument implements HistoricalSettingsDocument, EmailAttachableDocument {


	use CustomId;

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'inv';
	}

	/**
	 * Returns setting keys that should always be read from the latest configuration.
	 *
	 * @return array List of live setting keys.
	 */
	public function get_live_setting_keys() {
		return array(
			'title',
			'type',
			'status',
			'creationTrigger',
			'attachToEmail',
			'emailAttachmentFiles',
			'allowCustomerDownloadType',
			'allowCustomerDownloadOrderStatus',
			'enableGenerateForOldOrder',
			'enableGenerateForFreeOrder',
			'enablePrintButtonInOrderEmail',
			'emailPrintButtonLabel',
			'checkoutFieldLabel',
			'checkoutFieldRequired',
			'yearlyResetMonth',
			'numberStart',
			'numberType',
			'customPrefix',
			'customSuffix',
			'customLength',
			'ubl',
			'enableUseLatestSettings',
			'downloadButtonLabel',
		);
	}

	/**
	 * Persist a snapshot of the current settings for this order.
	 */
	public function store_settings_snapshot() {
		$latest_settings = $this->db->get_data( $this->get_type() );
		$non_historical  = array_flip( $this->get_live_setting_keys() );
		$snapshot        = array_diff_key( $latest_settings, $non_historical );
		$this->order_meta->update_metadata( 'data', $snapshot );
		DocumentSettingsResolver::forget( (int) $this->order->get_id(), $this->get_type() );
	}

	/**
	 * Initialize document
	 *
	 * @return void
	 */
	public function init_document() {
		parent::init_document();

		// ID.
		if ( ! $this->order_meta->has_metadata( 'id' ) ) {
			$this->assign_id();
		}

		// Settings.
		if ( ! $this->order_meta->has_metadata( 'data' ) && $this->should_use_historical_settings() ) {
			$this->store_settings_snapshot();
		}
	}

	/**
	 * Get document timestamp
	 *
	 * @return int
	 */
	public function get_timestamp(): int {
		$date = $this->get_settings( 'date' );

		if ( 'order' === $date ) {
			$order_date = $this->order->get_date_created();
			if ( $order_date ) {
				return $order_date->getTimestamp();
			}
		}

		return (int) $this->order_meta->get_metadata( 'timestamp' );
	}


	/**
	 * Get filename.
	 *
	 * @return string
	 */
	public function get_filename(): string {
		$order_number = $this->order->get_order_number();
		return 'invoice-' . preg_replace( '/[^a-zA-Z0-9\-_]/', '-', (string) $order_number ) . '.pdf';
	}

	/**
	 * Should generate documents for old orders based on settings and install timestamp.
	 *
	 * @return boolean
	 */
	public function should_generate(): bool {
		$enable_generate_for_free_order = (bool) ( $this->get_settings( 'enableGenerateForFreeOrder' ) ?? false );

		if ( ! $enable_generate_for_free_order ) {
			$order_total = method_exists( $this->order, 'get_total' ) ? (float) $this->order->get_total() : 0.0;

			if ( $order_total <= 0.0 ) {
				return false;
			}
		}

		$enabled = $this->get_settings( 'enableGenerateForOldOrder' ) ?? false;

		if ( $enabled ) {
			$install_timestamp = $this->db->get_install_timestamp();
			$order_timestamp   = $this->order->get_date_created();

			if ( ! $order_timestamp ) {
				return true;
			}

			$order_timestamp = $order_timestamp->getTimestamp();

			return $order_timestamp > $install_timestamp;
		}

		return true;
	}

	/**
	 * Get invoice email attachments.
	 *
	 * @param string $email_id WooCommerce email id.
	 * @return array
	 */
	public function get_email_attachment_paths( string $email_id = '' ): array {
		$attachments = parent::get_primary_email_attachment_paths( $email_id );

		if ( Flags::is_pro_active() ) {
			$attachments = array_merge(
				$attachments,
				$this->resolve_selected_attachment_paths( (array) $this->get_settings( 'emailAttachmentFiles' ) )
			);
		}

		if ( $this->should_attach_ubl_to_email( $email_id ) ) {
			$ubl_path = $this->get_or_create_ubl_attachment_path();

			if ( $ubl_path ) {
				$attachments[] = $ubl_path;
			}
		}

		return array_values( array_unique( $attachments ) );
	}

	/**
	 * Determines whether this document should read from historical settings snapshots.
	 *
	 * @return bool True if historical settings should be used, false otherwise.
	 */
	public function should_use_historical_settings() {
		$doc_settings = $this->db->get_data( $this->get_type() );
		return empty( $doc_settings['enableUseLatestSettings'] );
	}

	/**
	 * Clear the stored historical settings snapshot.
	 *
	 * @return void
	 */
	public function clear_settings_snapshot() {
		$this->order_meta->delete_metadata( 'data' );
		DocumentSettingsResolver::forget( (int) $this->order->get_id(), $this->get_type() );
		$this->increment_reset_count();
	}

	/**
	 * Check whether nested UBL settings attach XML to the given email.
	 *
	 * @param string $email_id WooCommerce email id.
	 * @return bool
	 */
	private function should_attach_ubl_to_email( string $email_id ): bool {

		if ( Flags::is_free_user() ) {
			return false;
		}

		if ( '' === $email_id ) {
			return false;
		}

		$ubl_settings = $this->get_ubl_settings();

		if ( empty( $ubl_settings['enabled'] ) ) {
			return false;
		}

		$selected_email_types = array_map( 'strval', (array) ( $ubl_settings['attachToEmail'] ?? array() ) );

		return in_array( $email_id, $selected_email_types, true );
	}

	/**
	 * Resolve nested UBL settings from the invoice configuration.
	 *
	 * @return array
	 */
	private function get_ubl_settings() {
		$ubl_settings = $this->get_settings( 'ubl' );

		return is_array( $ubl_settings ) ? $ubl_settings : array();
	}

	/**
	 * Generate and cache a UBL XML attachment.
	 *
	 * @return string|null
	 */
	private function get_or_create_ubl_attachment_path() {
		$ubl_settings = $this->get_ubl_settings();

		if ( empty( $ubl_settings['enabled'] ) ) {
			return null;
		}

		$cache_path = $this->get_ubl_cache_path( $ubl_settings );

		if ( TempDirs::cache_exists( $cache_path ) ) {
			return $cache_path;
		}

		$bytes = $this->generate_ubl_document();

		if ( '' === $bytes ) {
			return null;
		}

		TempDirs::write_cache( $cache_path, $bytes );

		return TempDirs::cache_exists( $cache_path ) ? $cache_path : null;
	}

	/**
	 * Generate UBL XML bytes from the invoice context.
	 *
	 * @return string
	 */
	private function generate_ubl_document(): string {
		$ubl_settings = $this->get_ubl_settings();

		if ( empty( $ubl_settings['enabled'] ) ) {
			return '';
		}

		$context = DocumentContext::from_order( $this->order, $ubl_settings );
		$maker   = new UblMaker();

		return $maker->render_xml_bytes( $context, $ubl_settings );
	}

	/**
	 * Build a stable cache path for the UBL email attachment.
	 *
	 * @param array $ubl_settings UBL settings.
	 * @return string
	 */
	private function get_ubl_cache_path( $ubl_settings ) {
		$dirs     = TempDirs::ensure_all();
		$modified = $this->order->get_date_modified();
		$mtime    = $modified ? (int) $modified->getTimestamp() : 0;
		$locale   = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$hash     = md5(
			wp_json_encode(
				array(
					'doc'      => 'inv-ubl',
					'order'    => (int) $this->order->get_id(),
					'mtime'    => $mtime,
					'locale'   => $locale,
					'settings' => $ubl_settings,
				)
			)
		);

		$order_number = $this->order->get_order_number();
		$filename     = 'invoice-' . preg_replace( '/[^a-zA-Z0-9\-_]/', '-', (string) $order_number ) . '-' . $hash . '.xml';

		return untrailingslashit( $dirs['attachments'] ) . '/' . $filename;
	}
}
