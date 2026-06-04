<?php // phpcs:ignore
/**
 * Document notification definition value object.
 *
 * @package WINV\Includes\Integrations\Notifications
 */

namespace WINV\Includes\Integrations\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable document notification definition.
 */
final class DocumentNotificationDefinition implements DocumentNotificationDefinitionInterface {

	/**
	 * Document type.
	 *
	 * @var string
	 */
	private $document_type;

	/**
	 * Document label.
	 *
	 * @var string
	 */
	private $document_label;

	/**
	 * WooCommerce email key.
	 *
	 * @var string
	 */
	private $email_key;

	/**
	 * WooCommerce email ID.
	 *
	 * @var string
	 */
	private $email_id;

	/**
	 * Setup definition.
	 *
	 * @param string $document_type Document type.
	 * @param string $document_label Document label.
	 * @param string $email_key WooCommerce email key.
	 * @param string $email_id WooCommerce email ID.
	 */
	public function __construct( $document_type, $document_label, $email_key, $email_id ) {
		$this->document_type  = (string) $document_type;
		$this->document_label = (string) $document_label;
		$this->email_key      = (string) $email_key;
		$this->email_id       = (string) $email_id;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_document_type() {
		return $this->document_type;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_document_label() {
		return $this->document_label;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_email_key() {
		return $this->email_key;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_email_id() {
		return $this->email_id;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_title() {
		/* translators: %s: document label. */
		return sprintf( __( '%s notification', 'wow-pdf-invoices-packing-slips' ), $this->document_label );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		/* translators: %s: document label. */
		return sprintf( __( 'Sends a %s email to the recipients configured in the document builder settings.', 'wow-pdf-invoices-packing-slips' ), strtolower( $this->document_label ) );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_default_subject() {
		/* translators: %s: document label. */
		return sprintf( __( '%s for order #{order_number}', 'wow-pdf-invoices-packing-slips' ), $this->document_label );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_default_heading() {
		/* translators: %s: document label. */
		return sprintf( __( '%s ready for order #{order_number}', 'wow-pdf-invoices-packing-slips' ), $this->document_label );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_default_additional_content() {
		return '';
	}
}
