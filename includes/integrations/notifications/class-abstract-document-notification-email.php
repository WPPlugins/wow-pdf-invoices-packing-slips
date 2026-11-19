<?php // phpcs:ignore
/**
 * Shared WooCommerce email logic for document notifications.
 *
 * @package WINV\Includes\Integrations\Notifications
 */

namespace WINV\Includes\Integrations\Notifications;

use WINV\Includes\Integrations\EmailPlaceholders;
use WINV\Includes\Utils\DateTimeFormatter;

defined( 'ABSPATH' ) || exit;

/**
 * Base WooCommerce email for document notifications.
 */
abstract class AbstractDocumentNotificationEmail extends \WC_Email {

	/**
	 * Notification definition.
	 *
	 * @var DocumentNotificationDefinitionInterface
	 */
	protected $definition;

	/**
	 * Runtime recipients.
	 *
	 * @var string[]
	 */
	private $runtime_recipients = array();

	/**
	 * Runtime attachments.
	 *
	 * @var string[]
	 */
	private $runtime_attachments = array();

	/**
	 * Setup email.
	 *
	 * @param DocumentNotificationDefinitionInterface $definition Notification definition.
	 */
	public function __construct( DocumentNotificationDefinitionInterface $definition ) {
		$this->definition     = $definition;
		$this->id             = $definition->get_email_id();
		$this->title          = $definition->get_title();
		$this->description    = $definition->get_description();
		$this->template_html  = 'emails/document-notification.php';
		$this->template_plain = 'emails/plain/document-notification.php';
		$this->template_base  = WINV_PATH . 'templates/';
		$this->customer_email = false;
		$this->placeholders   = array(
			'{order_date}'   => '',
			'{order_number}' => '',
		);

		parent::__construct();

		$this->enabled   = 'yes';
		$this->recipient = '';
	}

	/** Coordinate dashboard email settings with reviewed configuration writes. */
	public function process_admin_options() {
		$result = \WINV\Includes\Mcp\Configuration::lock( function () {
			wp_cache_delete( $this->get_option_key(), 'options' );
			$this->init_settings();
			return parent::process_admin_options();
		} );
		return is_wp_error( $result ) ? false : $result;
	}

	/**
	 * Trigger the email.
	 *
	 * @param \WC_Order|int $order Order object or ID.
	 * @param string[]      $recipients Recipients.
	 * @param string[]      $attachments Attachments.
	 * @return bool
	 */
	public function trigger( $order, array $recipients = array(), array $attachments = array() ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order instanceof \WC_Order ) {
			return false;
		}

		$this->object              = $order;
		$this->runtime_recipients  = array_values( array_unique( array_filter( $recipients, 'is_email' ) ) );
		$this->runtime_attachments = array_values( array_unique( array_filter( $attachments ) ) );
		$this->placeholders        = array(
			'{order_date}'   => $order->get_date_created() ? DateTimeFormatter::format_wc_datetime( $order->get_date_created(), 'datetime' ) : '',
			'{order_number}' => $order->get_order_number(),
		);

		if ( ! $this->is_enabled() || '' === $this->get_recipient() ) {
			return false;
		}

		$this->setup_locale();

		$sent = $this->send(
			$this->get_recipient(),
			$this->get_subject(),
			$this->get_content(),
			$this->get_headers(),
			$this->get_attachments()
		);

		$this->restore_locale();

		return (bool) $sent;
	}

	/**
	 * Initialize admin form fields.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'subject'            => array(
				'title'       => __( 'Subject', 'wow-pdf-invoices-packing-slips' ),
				'type'        => 'text',
				'desc_tip'    => true,
				/* translators: %s: available email placeholders. */
				'description' => sprintf( __( 'Available placeholders: %s', 'wow-pdf-invoices-packing-slips' ), EmailPlaceholders::get_document_notification_placeholders_html() ),
				'placeholder' => $this->get_default_subject(),
				'default'     => '',
			),
			'heading'            => array(
				'title'       => __( 'Email heading', 'wow-pdf-invoices-packing-slips' ),
				'type'        => 'text',
				'desc_tip'    => true,
				/* translators: %s: available email placeholders. */
				'description' => sprintf( __( 'Available placeholders: %s', 'wow-pdf-invoices-packing-slips' ), EmailPlaceholders::get_document_notification_placeholders_html() ),
				'placeholder' => $this->get_default_heading(),
				'default'     => '',
			),
			'additional_content' => array(
				'title'       => __( 'Additional content', 'wow-pdf-invoices-packing-slips' ),
				'description' => __( 'Text to appear below the main email content.', 'wow-pdf-invoices-packing-slips' ) . ' ' . sprintf(
					/* translators: %s: available email placeholders. */
					__( 'Available placeholders: %s', 'wow-pdf-invoices-packing-slips' ),
					EmailPlaceholders::get_document_notification_placeholders_html()
				),
				'css'         => 'width:400px; height: 75px;',
				'placeholder' => $this->get_default_additional_content(),
				'type'        => 'textarea',
				'desc_tip'    => true,
				'default'     => '',
			),
			'email_type'         => array(
				'title'       => __( 'Email type', 'wow-pdf-invoices-packing-slips' ),
				'type'        => 'select',
				'description' => __( 'Choose which format of email to send.', 'wow-pdf-invoices-packing-slips' ),
				'default'     => 'html',
				'class'       => 'email_type wc-enhanced-select',
				'options'     => $this->get_email_type_options(),
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Get document type.
	 *
	 * @return string
	 */
	public function get_document_type() {
		return $this->definition->get_document_type();
	}

	/**
	 * Get document label.
	 *
	 * @return string
	 */
	public function get_document_label() {
		return $this->definition->get_document_label();
	}

	/**
	 * Get recipient string.
	 *
	 * @return string
	 */
	public function get_recipient() {
		return implode( ',', $this->runtime_recipients );
	}

	/**
	 * Keep enablement controlled by document settings.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return true;
	}

	/**
	 * Get attachments.
	 *
	 * @return array
	 */
	public function get_attachments() {
		return $this->runtime_attachments;
	}

	/**
	 * Get default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return $this->definition->get_default_subject();
	}

	/**
	 * Get default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return $this->definition->get_default_heading();
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return $this->definition->get_default_additional_content();
	}

	/**
	 * Get HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => false,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Get plain content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => true,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}
}
