<?php // phpcs:ignore
/**
 * Document notification definition contract.
 *
 * @package WINV\Includes\Integrations\Notifications
 */

namespace WINV\Includes\Integrations\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Describes a document notification email type.
 */
interface DocumentNotificationDefinitionInterface {

	/**
	 * Get document type.
	 *
	 * @return string
	 */
	public function get_document_type();

	/**
	 * Get document label.
	 *
	 * @return string
	 */
	public function get_document_label();

	/**
	 * Get WooCommerce email settings key.
	 *
	 * @return string
	 */
	public function get_email_key();

	/**
	 * Get WooCommerce email ID.
	 *
	 * @return string
	 */
	public function get_email_id();

	/**
	 * Get admin title.
	 *
	 * @return string
	 */
	public function get_title();

	/**
	 * Get admin description.
	 *
	 * @return string
	 */
	public function get_description();

	/**
	 * Get default subject.
	 *
	 * @return string
	 */
	public function get_default_subject();

	/**
	 * Get default heading.
	 *
	 * @return string
	 */
	public function get_default_heading();

	/**
	 * Get default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content();
}
