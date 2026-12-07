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
use WINV\Traits\CustomId;

defined( 'ABSPATH' ) || exit;

/**
 * Invoice
 */
class Invoice extends BaseNumberedDocument implements HistoricalSettingsDocument, EmailAttachableDocument {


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
			'allowCustomerDownloadType',
			'allowCustomerDownloadOrderStatus',
			'enableGenerateForOldOrder',
			'enableGenerateForFreeOrder',
			'enablePrintButtonInOrderEmail',
			'emailPrintButtonLabel',
			'yearlyResetMonth',
			'numberStart',
			'numberType',
			'customPrefix',
			'customSuffix',
			'customLength',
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
		if ( $this->is_removed() ) {
			return;
		}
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
		if ( ! parent::should_generate() ) {
			return false;
		}
		$enable_generate_for_free_order = (bool) ( $this->get_settings( 'enableGenerateForFreeOrder' ) ?? false );

		if ( ! $enable_generate_for_free_order ) {
			$order_total = method_exists( $this->order, 'get_total' ) ? (float) $this->order->get_total() : 0.0;

			if ( $order_total <= 0.0 ) {
				return false;
			}
		}

		$order_timestamp = $this->order->get_date_created();

		if ( ! $order_timestamp ) {
			return true;
		}

		$install_timestamp = $this->db->get_install_timestamp();

		if ( $order_timestamp->getTimestamp() > $install_timestamp ) {
			return true;
		}

		return (bool) ( $this->get_settings( 'enableGenerateForOldOrder' ) ?? false );
	}

	/** Get the primary invoice PDF email attachment.
	 *
	 * @param string $email_id WooCommerce email ID.
	 * @return array<string> Attachment paths.
	 */
	public function get_email_attachment_paths( string $email_id = '' ): array {
		return parent::get_primary_email_attachment_paths( $email_id );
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
}
