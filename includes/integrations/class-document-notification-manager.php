<?php // phpcs:ignore
/**
 * Document notification manager.
 *
 * @package WINV\Includes\Integrations
 */

namespace WINV\Includes\Integrations;

use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Integrations\Notifications\AbstractDocumentNotificationDispatcher;
use WINV\Includes\Integrations\Notifications\DocumentNotificationDefinition;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and dispatches document notification emails.
 */
final class DocumentNotificationManager extends AbstractDocumentNotificationDispatcher {

	/**
	 * Setup hooks.
	 */
	public function __construct() {
		add_filter( 'woocommerce_email_classes', array( $this, 'register_email_classes' ) );
		add_action( 'woocommerce_new_order', array( $this, 'maybe_send_for_new_order' ), 20, 2 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'maybe_send_for_status_change' ), 20, 4 );
	}

	/**
	 * Get supported notification definitions.
	 *
	 * @return DocumentNotificationDefinition[]
	 */
	public static function get_supported_definitions() {
		$definitions = array();

		foreach ( DocumentRegistry::get_notification_configs() as $doc_type => $config ) {
			$definitions[] = new DocumentNotificationDefinition( $doc_type, $config['label'], $config['notification_class'], $config['notification_key'] );
		}

		return $definitions;
	}

	/**
	 * Get document type to email settings URL map.
	 *
	 * @return array<string, string>
	 */
	public static function get_email_settings_urls() {
		$urls = array();

		foreach ( self::get_supported_definitions() as $definition ) {
			$urls[ $definition->get_document_type() ] = admin_url( 'admin.php?page=wc-settings&tab=email&section=' . strtolower( $definition->get_email_key() ) );
		}

		return $urls;
	}

	/**
	 * {@inheritdoc}
	 */
	protected function get_definitions() {
		return self::get_supported_definitions();
	}
}
