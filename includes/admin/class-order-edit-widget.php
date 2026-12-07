<?php // phpcs:ignore
/**
 * Widget
 *
 * @package WINV\Includes\Admin
 */

namespace WINV\Includes\Admin;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use WINV\Includes\Documents\DocumentDeletion;
use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\OrderMeta;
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
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// Match both HPOS (wc-orders) and legacy post-based (shop_order) order edit screens.
		$order_screen_ids = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$order_screen_ids[] = wc_get_page_screen_id( 'shop-order' );
		}

		$is_wc_order_edit_page = $screen && in_array( $screen->id, $order_screen_ids, true );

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
					'restUrl' => rest_url( 'winv/v1/documents' ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
					'strings' => array(
						'regeneratePrompt' => __( 'Are you sure you want to regenerate this document? This will make the document reflect the most current settings (such as footer text, document name, etc.) rather than using historical settings.', 'wow-pdf-invoices-packing-slips' ),
						'regenerateError'  => __( 'An error occurred while regenerating the document. Please try again.', 'wow-pdf-invoices-packing-slips' ),
						'cancel'           => __( 'Cancel', 'wow-pdf-invoices-packing-slips' ),
						'close'            => __( 'Close', 'wow-pdf-invoices-packing-slips' ),
						'delete'           => __( 'Delete', 'wow-pdf-invoices-packing-slips' ),
						'deleteGap'        => __( 'Delete and leave gap', 'wow-pdf-invoices-packing-slips' ),
						/* translators: %s: document label. */
						'deleteTitle'      => __( 'Delete %s?', 'wow-pdf-invoices-packing-slips' ),
						'blockedTitle'     => __( 'Document cannot be deleted', 'wow-pdf-invoices-packing-slips' ),
						'deleteUnnumbered' => __( 'After you click Create, the document is created again the next time it is downloaded, printed, or emailed.', 'wow-pdf-invoices-packing-slips' ),
						/* translators: %s: formatted document number. */
						'deleteOrder'      => __( 'If you create this document again, it will use the order number %s.', 'wow-pdf-invoices-packing-slips' ),
						/* translators: 1: formatted document number, 2: plain sequence number. */
						'deleteLatest'     => __( '%1$s is your latest document. The next document can reuse sequence #%2$s, keeping the numbering gap-free.', 'wow-pdf-invoices-packing-slips' ),
						/* translators: %s: formatted document number. */
						'deleteOlder'      => __( 'Deleting %s can leave a gap in your numbering. Some countries require consecutive numbers. Consider using a credit note instead.', 'wow-pdf-invoices-packing-slips' ),
						'delivered'        => __( 'This document was already sent or downloaded. The customer may still have their copy.', 'wow-pdf-invoices-packing-slips' ),
						'actionError'      => __( 'Could not update the document. Please try again.', 'wow-pdf-invoices-packing-slips' ),
						'cleanupPending'   => __( 'The document was deleted. Its private file could not be removed yet.', 'wow-pdf-invoices-packing-slips' ),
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

		if ( isset( $inv_metadata['error'] ) && 'deleted' !== $inv_metadata['error'] ) {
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
		$deletable         = DocumentDeletion::types();

		foreach ( $data as $doc => $doc_config ) {
			$row = $this->document_row( $order, $doc, $doc_config, $deletable );
			if ( $row ) {
				$table_render_data[] = $row;
			}
			if ( 'cn' !== $doc ) {
				continue;
			}

			foreach ( $order->get_refunds() as $refund ) {
				$meta = new OrderMeta( $refund, $doc );
				if ( ! $meta->has_metadata( 'id' ) && ! $meta->has_metadata( 'timestamp' ) && ! $meta->has_metadata( 'removed' ) ) {
					continue;
				}
				$refund_config          = $doc_config;
				$refund_config['label'] = sprintf(
					/* translators: 1: document type, 2: refund ID. */
					__( '%1$s (refund #%2$d)', 'wow-pdf-invoices-packing-slips' ),
					$doc_config['label'],
					$refund->get_id()
				);
				$row = $this->document_row( $refund, $doc, $refund_config, $deletable );
				if ( $row ) {
					$table_render_data[] = $row;
				}
			}
		}

		ob_start();
		try {
			?>
			<div id="winv-order-widget">
				<p class="winv-document-action-error" role="alert" hidden></p>
				<div>
					<?php echo wp_kses_post( $header_metadata ); ?>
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
								<?php if ( $item['removed'] ) : ?>
									<button
										type="button"
										class="button winv-document-restore"
										data-winv-order="<?php echo esc_attr( $item['order_id'] ); ?>"
										data-winv-type="<?php echo esc_attr( $item['type'] ); ?>"
									><?php echo esc_html( $item['create_label'] ); ?></button>
								<?php elseif ( $item['url'] ) : ?>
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
								<?php endif; ?>
								<?php if ( $item['can_delete'] ) : ?>
									<button
										type="button"
										class="button winv-action-btn winv-action-btn-base winv-document-delete"
										data-winv-order="<?php echo esc_attr( $item['order_id'] ); ?>"
										data-winv-type="<?php echo esc_attr( $item['type'] ); ?>"
										data-winv-label="<?php echo esc_attr( $item['document_label'] ); ?>"
										aria-label="<?php echo esc_attr( $item['delete_label'] ); ?>"
										title="<?php echo esc_attr( $item['delete_label'] ); ?>"
									><span class="dashicons dashicons-trash winv-action-icon" aria-hidden="true"></span></button>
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
					'class'  => true,
					'role'   => true,
					'hidden' => true,
				),
				'span'   => array(
					'class'       => true,
					'aria-hidden' => true,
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
					'class'           => true,
					'type'            => true,
					'aria-label'      => true,
					'title'           => true,
					'data-winv-url'   => true,
					'data-winv-icon'  => true,
					'data-winv-order' => true,
					'data-winv-type'  => true,
					'data-winv-label' => true,
				),
			);

			$widget_html = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		echo wp_kses( $widget_html, $allowed_html );
	}
	/**
	 * Build one row for a document on a saved order or refund.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order Document record.
	 * @param string                     $type Document type.
	 * @param array                      $config Document definition.
	 * @param string[]                   $deletable Document types available for deletion.
	 * @return array|null
	 */
	private function document_row( $order, string $type, array $config, array $deletable ): ?array {
		$meta     = new OrderMeta( $order, $type );
		$removed  = $meta->has_metadata( 'removed' );
		$issued   = $meta->has_metadata( 'id' ) || $meta->has_metadata( 'timestamp' );
		$editable = in_array( $type, $deletable, true ) && DocumentDeletion::can_edit( $order );
		$download = ! $removed && ! DocumentService::should_skip_document( $order, $type );
		if ( ! $download && ! ( $editable && ( $removed || $issued ) ) ) {
			return null;
		}
		$label          = $config['label'];
		$order_id       = (int) $order->get_id();
		$can_regenerate = $download && DocumentService::can_regenerate_document( $order, $type );
		return array(
			// translators: %s: document name.
			'label'            => $removed ? sprintf( __( '%s deleted', 'wow-pdf-invoices-packing-slips' ), $label ) : $label,
			'document_label'   => $label,
			'order_id'         => $order_id,
			'type'             => $type,
			'removed'          => $removed,
			'can_delete'       => ! $removed && $issued && $editable,
			'can_print'        => ! empty( $config['can_print'] ),
			'can_regenerate'   => $can_regenerate,
			// translators: 1: document name, 2: output type.
			'download_label'   => sprintf( __( 'Download %1$s %2$s', 'wow-pdf-invoices-packing-slips' ), $label, $config['file_type'] ),
			// translators: %s: document name.
			'print_label'      => sprintf( __( 'Print %s PDF', 'wow-pdf-invoices-packing-slips' ), $label ),
			// translators: %s: document name.
			'regenerate_label' => sprintf( __( 'Regenerate %s', 'wow-pdf-invoices-packing-slips' ), $label ),
			// translators: %s: document name.
			'delete_label'     => sprintf( __( 'Delete %s', 'wow-pdf-invoices-packing-slips' ), $label ),
			// translators: %s: document name.
			'create_label'     => sprintf( __( 'Create %s', 'wow-pdf-invoices-packing-slips' ), $label ),
			'url'              => $download ? Utils::build_doc_download_url( $order_id, $type ) : null,
			'regenerate_url'   => $can_regenerate ? Utils::build_doc_download_url( $order_id, $type, 'regenerate' ) : null,
		);
	}
}
