<?php // phpcs:ignore
/**
 * Shared dispatcher logic for document notifications.
 *
 * @package WINV\Includes\Integrations\Notifications
 */

namespace WINV\Includes\Integrations\Notifications;

use WINV\Includes\DB;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Integrations\Notifications\AbstractDocumentNotificationEmail;
use WINV\Includes\Integrations\Notifications\DocumentNotificationDefinitionInterface;
use WINV\Includes\Integrations\Notifications\DocumentNotificationEmail;

defined( 'ABSPATH' ) || exit;

/**
 * Base dispatcher for document notification emails.
 */
abstract class AbstractDocumentNotificationDispatcher {

	/**
	 * Get supported notification definitions.
	 *
	 * @return DocumentNotificationDefinitionInterface[]
	 */
	abstract protected function get_definitions();

	/**
	 * Register the WooCommerce emails.
	 *
	 * @param array $emails Registered emails.
	 * @return array
	 */
	public function register_email_classes( $emails ) {
		foreach ( $this->get_definitions() as $definition ) {
			$emails[ $definition->get_email_key() ] = new DocumentNotificationEmail( $definition );
		}

		return $emails;
	}

	/**
	 * Maybe send on order creation.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|bool $order Order object.
	 * @return void
	 */
	public function maybe_send_for_new_order( $order_id, $order ) {
		unset( $order_id );

		$this->maybe_send_for_order( $order );
	}

	/**
	 * Maybe send on order status change.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $old_status Old status.
	 * @param string    $new_status New status.
	 * @param \WC_Order $order Order object.
	 * @return void
	 */
	public function maybe_send_for_status_change( $order_id, $old_status, $new_status, $order ) {
		unset( $order_id, $old_status, $new_status );

		$this->maybe_send_for_order( $order );
	}

	/**
	 * Maybe send notifications for an order.
	 *
	 * @param \WC_Order|int|false $order Order object or ID.
	 * @return void
	 */
	protected function maybe_send_for_order( $order ) {
		$order = is_numeric( $order ) ? wc_get_order( $order ) : $order;

		if ( ! $order || ! is_callable( array( $order, 'get_status' ) ) || ! is_callable( array( $order, 'get_id' ) ) ) {
			return;
		}

		foreach ( $this->get_definitions() as $definition ) {
			$this->maybe_send_document_notification( $order, $definition );
		}
	}

	/**
	 * Maybe send a document notification.
	 *
	 * @param \WC_Order                               $order Order object.
	 * @param DocumentNotificationDefinitionInterface $definition Document notification definition.
	 * @return void
	 */
	protected function maybe_send_document_notification( $order, DocumentNotificationDefinitionInterface $definition ) {
		$doc_type = $definition->get_document_type();
		$settings = DB::get_instance()->get_data()[ $doc_type ] ?? array();

		if ( empty( $settings['enableNotificationEmail'] ) ) {
			return;
		}

		if ( DocumentService::should_skip_document( $order, $doc_type ) ) {
			return;
		}

		$status_key = $this->get_order_status_key( $order );

		if ( '' === $status_key ) {
			return;
		}

		$selected_statuses = array_map( 'strval', (array) ( $settings['notificationOrderStatuses'] ?? array() ) );

		if ( ! in_array( $status_key, $selected_statuses, true ) ) {
			return;
		}

		if ( $this->has_sent_for_status( $order, $doc_type, $status_key ) ) {
			return;
		}

		$recipients = $this->sanitize_recipients( $settings['notificationEmails'] ?? array() );

		if ( empty( $recipients ) ) {
			return;
		}

		$attachment_path = DocumentService::get_or_create_pdf_path( (int) $order->get_id(), $doc_type );

		if ( ! $attachment_path ) {
			return;
		}

		$email = $this->get_email_instance( $doc_type );

		if ( ! $email ) {
			return;
		}

		$sent = $email->trigger( $order, $recipients, array( $attachment_path ) );

		if ( $sent ) {
			$this->mark_sent_for_status( $order, $doc_type, $status_key );
		}
	}

	/**
	 * Get current order status key.
	 *
	 * @param \WC_Order $order Order object.
	 * @return string
	 */
	protected function get_order_status_key( $order ) {
		$status = sanitize_key( (string) $order->get_status() );

		if ( '' === $status ) {
			return '';
		}

		return 'wc-' . $status;
	}

	/**
	 * Sanitize recipients.
	 *
	 * @param array|string $emails Recipient emails.
	 * @return string[]
	 */
	protected function sanitize_recipients( $emails ) {
		if ( is_string( $emails ) ) {
			$emails = preg_split( '/[\n,]+/', $emails );
		}

		$emails = array_map( 'sanitize_email', (array) $emails );
		$emails = array_filter( $emails, 'is_email' );

		return array_values( array_unique( $emails ) );
	}

	/**
	 * Check if the notification was already sent for this status.
	 *
	 * @param \WC_Order $order Order object.
	 * @param string    $doc_type Document type.
	 * @param string    $status_key Status key.
	 * @return bool
	 */
	protected function has_sent_for_status( $order, $doc_type, $status_key ) {
		$sent_statuses = $order->get_meta( $this->get_meta_key( $doc_type ), true );
		$sent_statuses = is_array( $sent_statuses ) ? $sent_statuses : array();

		return in_array( $status_key, array_map( 'strval', $sent_statuses ), true );
	}

	/**
	 * Mark the status as sent.
	 *
	 * @param \WC_Order $order Order object.
	 * @param string    $doc_type Document type.
	 * @param string    $status_key Status key.
	 * @return void
	 */
	protected function mark_sent_for_status( $order, $doc_type, $status_key ) {
		$sent_statuses   = $order->get_meta( $this->get_meta_key( $doc_type ), true );
		$sent_statuses   = is_array( $sent_statuses ) ? $sent_statuses : array();
		$sent_statuses[] = $status_key;

		$order->update_meta_data( $this->get_meta_key( $doc_type ), array_values( array_unique( array_map( 'strval', $sent_statuses ) ) ) );
		$order->save();
	}

	/**
	 * Get the order meta key for a document notification.
	 *
	 * @param string $doc_type Document type.
	 * @return string
	 */
	protected function get_meta_key( $doc_type ) {
		return sprintf( '_winv_%s_notification_sent_statuses', sanitize_key( (string) $doc_type ) );
	}

	/**
	 * Get a registered email instance for a document type.
	 *
	 * @param string $doc_type Document type.
	 * @return AbstractDocumentNotificationEmail|null
	 */
	protected function get_email_instance( $doc_type ) {
		if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			return null;
		}

		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email instanceof AbstractDocumentNotificationEmail && $email->get_document_type() === $doc_type ) {
				return $email;
			}
		}

		return null;
	}
}
