<?php // phpcs:ignore
/**
 * Widget
 *
 * @package WINV\Includes\Admin
 */

namespace WINV\Includes\Admin;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Utils\DateTimeFormatter;
use WINV\Includes\Utils\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * OrderEditWidget
 * Handles the sidebar widget on WooCommerce order edit screen for downloading and regenerating PDF documents.
 */
final class OrderEditWidget {

	/**
	 * Setup.
	 */
	public function __construct() {
		// Order edit page widget.
		add_action( 'add_meta_boxes', array( $this, 'add_admin_sidebar_meta_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'load_widget_scripts' ) );
	}

	/**
	 * Only Backend CSS and JS Scripts
	 *
	 * @return void
	 */
	public function load_widget_scripts() {
		global $pagenow;
		$page   = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = sanitize_text_field( wp_unslash( $_GET['action'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id     = sanitize_text_field( wp_unslash( $_GET['id'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$is_wc_order_edit_page = ( 'admin.php' === $pagenow && 'wc-orders' === $page && 'edit' === $action && ! empty( $id ) );

		if ( $is_wc_order_edit_page ) {
			Utils::enqueue_style( 'winv-order-edit-style', 'style-order-widget' );
			Utils::enqueue_script(
				'winv-order-edit-script',
				'order-widget',
				array(
					'strategy' => 'defer',
				)
			);
			wp_localize_script(
				'winv-order-edit-script',
				'winvOrderEdit',
				array(
					'strings' => array(
						'regeneratePrompt' => __( 'Are you sure you want to regenerate this document? This will make the document reflect the most current settings (such as footer text, document name, etc.) rather than using historical settings.', 'wow-pdf-invoices-packing-slips' ),
						'regenerateError'  => __( 'An error occurred while regenerating the document. Please try again.', 'wow-pdf-invoices-packing-slips' ),
					),
				)
			);
		}
	}

	/**
	 * Register the invoice download sidebar widget.
	 *
	 * @param string                  $post_type Post type.
	 * @param \WP_Post|\WC_Order|null $post Current post or order object.
	 * @return void
	 */
	public function add_admin_sidebar_meta_box( $post_type, $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) && wc_get_container()->get( CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
		? wc_get_page_screen_id( 'shop-order' )
		: 'shop_order';

		add_meta_box(
			'winv-metabox',
			esc_html__( 'WowInvoice', 'wow-pdf-invoices-packing-slips' ),
			array( $this, 'render_admin_sidebar_meta_box' ),
			$screen,
			'side',
			'high',
			null
		);
	}

	/**
	 * Render the invoice download sidebar widget.
	 *
	 * @param \WP_Post|\WC_Order|null $post Post or order object.
	 * @param array|null              $meta_box Meta box args.
	 * @return void
	 */
	public function render_admin_sidebar_meta_box( $post, $meta_box = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = null;
		if ( $post instanceof \WC_Order ) {
			$order = $post;
		} elseif ( $post instanceof \WP_Post ) {
			$order = wc_get_order( (int) $post->ID );
		} elseif ( isset( $GLOBALS['theorder'] ) && $GLOBALS['theorder'] instanceof \WC_Order ) {
			$order = $GLOBALS['theorder'];
		}

		if ( ! $order ) {
			return;
		}

		$this->add_admin_order_metabox_content( $order );
	}

	/**
	 * Add invoice download button on admin order edit screen.
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function add_admin_order_metabox_content( $order ) {
		if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_id' ) ) {
			return;
		}

		$data = DocumentRegistry::get_definitions();

		$header_metadata = '';
		$inv_metadata    = DocumentService::get_invoice_admin_metadata( $order );

		if ( isset( $inv_metadata['error'] ) ) {
			$msg = '';

			switch ( $inv_metadata['error'] ) {
				case 'not_configured':
					$msg = __( 'Invoice not configured.', 'wow-pdf-invoices-packing-slips' );
					break;
				case 'not_published':
					$msg = __( 'Invoice not published.', 'wow-pdf-invoices-packing-slips' );
					break;
				case 'not_issued':
					$msg = __( 'Invoice not issued yet. Download/print at least invoice once to issue it.', 'wow-pdf-invoices-packing-slips' );
					break;
			}

			ob_start();
			try {
				?>
			<div class="winv-notice winv-notice--header">
				<p class="winv-notice__text">
					<span class="dashicons dashicons-warning winv-notice__icon"></span>
					<span>
						<?php echo esc_html( $msg ); ?>
					</span>
				</p>
			</div>
				<?php
				$header_metadata = ob_get_contents();
			} finally {
				ob_end_clean();
			}
		} elseif ( isset( $inv_metadata['id'] ) && isset( $inv_metadata['date'] ) ) {
			ob_start();
			try {
				?>
			<div class="winv-invoice-metadata">
				<div>
					<strong>
						<?php esc_html_e( 'Invoice ID: ', 'wow-pdf-invoices-packing-slips' ); ?>
					</strong>
					<?php echo esc_html( $inv_metadata['id'] ); ?>
				</div>
				<div>
					<strong>
						<?php esc_html_e( 'Issued On:', 'wow-pdf-invoices-packing-slips' ); ?>
					</strong>
					<?php echo esc_html( DateTimeFormatter::format_timestamp( $inv_metadata['date'], 'date' ) ); ?>
				</div>
			</div>
				<?php
				$header_metadata = ob_get_contents();
			} finally {
				ob_end_clean();
			}
		}

		$table_render_data = array();

		foreach ( $data as $doc => $doc_config ) {

			if ( DocumentService::should_skip_document( $order, $doc ) ) {
				continue;
			}

			$can_regenerate = DocumentService::can_regenerate_document( $order, $doc );

			$url            = Utils::build_doc_download_url( (int) $order->get_id(), $doc );
			$regenerate_url = $can_regenerate
				? Utils::build_doc_download_url( (int) $order->get_id(), $doc, 'regenerate' )
				: null;

			$label = $doc_config['label'];
			$type  = $doc_config['file_type'];

			// translators: 1: document type, 2: output type.
			$download_label = sprintf( __( 'Download %1$s %2$s', 'wow-pdf-invoices-packing-slips' ), $label, $type );
			// translators: %s document type, e.g. Invoice, Packing Slip, etc.
			$print_label = sprintf( __( 'Print %s PDF', 'wow-pdf-invoices-packing-slips' ), $label );
			// translators: %s document type, e.g. Invoice, Packing Slip, etc.
			$regenerate_label = sprintf( __( 'Regenerate %s', 'wow-pdf-invoices-packing-slips' ), $label );

			$table_render_data[] = array(
				'label'            => $label,
				'can_print'        => ! empty( $doc_config['can_print'] ),
				'download_label'   => $download_label,
				'print_label'      => $print_label,
				'regenerate_label' => $regenerate_label,
				'can_regenerate'   => $can_regenerate,
				'url'              => $url,
				'regenerate_url'   => $regenerate_url,
			);
		}

		ob_start();
		try {
			?>
			<div id="winv-order-widget">
				<div>
					<?php // Review note: $header_metadata is already escaped and sanitized before output. ?>
					<?php echo $header_metadata; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>	
				</div>

				<?php if ( empty( $table_render_data ) ) : ?>
				<div class="winv-notice winv-notice--empty-state">
					<p class="winv-notice__text">
						<span class="dashicons dashicons-warning winv-notice__icon"></span>
						<span>
							<?php esc_html_e( 'No documents available for this order.', 'wow-pdf-invoices-packing-slips' ); ?>
						</span>
					</p>
				</div>
				<?php else : ?>
				<div class="winv-document-list">
					<?php foreach ( $table_render_data as $idx => $item ) : ?>

					<div class="winv-document-list__item">
						<div class="winv-document-list__row">
							<strong>
								<?php echo esc_html( $item['label'] ); ?>
							</strong>
							<div class="winv-action-group">
								<a 
									class="button winv-action-btn winv-action-btn--download winv-action-btn-base"
									aria-label="<?php echo esc_attr( $item['download_label'] ); ?>"
									title="<?php echo esc_attr( $item['download_label'] ); ?>" 
									href="<?php echo esc_url( $item['url'] ); ?>" 
									target="_blank"
									rel="noopener noreferrer"
								>
									<span class="dashicons dashicons-download winv-action-icon"></span>
								</a>
								<?php if ( ! empty( $item['can_print'] ) ) : ?>
								<button 
									type="button" 
									class="button winv-download-button winv-action-btn winv-action-btn--print winv-action-btn-base" 
									aria-label="<?php echo esc_attr( $item['print_label'] ); ?>" 
									title="<?php echo esc_attr( $item['print_label'] ); ?>" 
									data-winv-url="<?php echo esc_url( $item['url'] ); ?>"
									data-winv-icon="dashicons-printer"
								>
									<span class="winv-btn-icon dashicons dashicons-printer winv-action-icon winv-action-icon-visible"></span>
								</button>
								<?php endif; ?>
								<?php if ( ! empty( $item['can_regenerate'] ) && ! empty( $item['regenerate_url'] ) ) : ?>
								<button 
									type="button" 
									class="button winv-regenerate-button winv-action-btn winv-action-btn--regenerate winv-action-btn-base" 
									aria-label="<?php echo esc_attr( $item['regenerate_label'] ); ?>" 
									title="<?php echo esc_attr( $item['regenerate_label'] ); ?>" 
									data-winv-url="<?php echo esc_url( $item['regenerate_url'] ); ?>"
									data-winv-icon="dashicons-image-rotate"
								>
									<span class="winv-btn-icon dashicons dashicons-image-rotate winv-action-icon winv-action-icon-visible"></span>
								</button>
								<?php endif; ?>
							</div>
						</div>
					</div>

						<?php if ( count( $table_render_data ) - 1 !== $idx ) : ?>
						<div class="winv-document-list__separator"></div>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<?php endif; ?>
			</div>
			<?php

			$allowed_html = array(
				'div'    => array(
					'class' => true,
					'id'    => true,
				),
				'p'      => array(
					'class' => true,
				),
				'span'   => array(
					'class' => true,
				),
				'strong' => array(),
				'a'      => array(
					'class'      => true,
					'aria-label' => true,
					'title'      => true,
					'href'       => true,
					'target'     => true,
					'rel'        => true,
				),
				'button' => array(
					'class'          => true,
					'type'           => true,
					'aria-label'     => true,
					'title'          => true,
					'data-winv-url'  => true,
					'data-winv-icon' => true,
				),
			);

			$widget_html = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		echo wp_kses( $widget_html, $allowed_html );
	}
}
