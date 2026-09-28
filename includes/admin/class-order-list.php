<?php // phpcs:ignore
/**
 * Order list page controller.
 *
 * @package WINV\Includes\Admin
 */

namespace WINV\Includes\Admin;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\DocumentService;
use WINV\Includes\Documents\OrderMeta;
use WINV\Includes\Utils\OrderHelper;
use WINV\Includes\Utils\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * OrderList
 * Handles custom columns, sorting, searching, and bulk actions for WooCommerce order list tables related to PDF invoices.
 */
final class OrderList {

	/**
	 * Setup.
	 */
	public function __construct() {
		// Add custom columns to order list tables.
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_order_list_custom_columns' ), 200 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_order_list_custom_columns' ), 200 );
		add_filter( 'manage_edit-shop_order_sortable_columns', array( $this, 'add_order_list_sortable_columns' ) );
		add_filter( 'manage_woocommerce_page_wc-orders_sortable_columns', array( $this, 'add_order_list_sortable_columns' ) );
		add_filter( 'woocommerce_shop_order_list_table_sortable_columns', array( $this, 'add_order_list_sortable_columns' ) );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( $this, 'adjust_order_list_query_args' ) );
		add_filter( 'request', array( $this, 'adjust_legacy_order_list_request' ) );

		// Render custom column values for legacy order table and new orders table.
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_order_list_custom_columns' ), 10, 2 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_order_list_custom_columns' ), 10, 2 );

		// Make invoice id searchable in order list tables.
		add_filter( 'woocommerce_shop_order_search_fields', array( $this, 'add_invoice_id_search_field' ) );
		add_filter( 'woocommerce_order_table_search_query_meta_keys', array( $this, 'add_invoice_id_search_field' ) );

		// Add order-list bulk actions for both legacy and HPOS tables.
		add_filter( 'bulk_actions-edit-shop_order', array( $this, 'add_order_list_bulk_actions' ) );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'add_order_list_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'handle_order_list_bulk_actions' ), 10, 3 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( $this, 'handle_order_list_bulk_actions' ), 10, 3 );

		// Styles.
		add_action( 'admin_enqueue_scripts', array( $this, 'load_widget_scripts' ) );
	}

	/**
	 * Add Invoice ID column to order list tables.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_order_list_custom_columns( $columns ) {
		$new_columns = array();

		$cols = array(
			'winv_docs'       => esc_html__( 'Documents', 'wow-pdf-invoices-packing-slips' ),
			'winv_invoice_id' => esc_html__( 'Invoice ID', 'wow-pdf-invoices-packing-slips' ),
		);

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;

			if ( 'order_status' === $key ) {
				$new_columns = array_merge( $new_columns, $cols );
			}
		}

		foreach ( $cols as $key => $label ) {
			if ( ! isset( $new_columns[ $key ] ) ) {
				$new_columns[ $key ] = $label;
			}
		}

		return $new_columns;
	}

	/**
	 * Make invoice-related custom columns sortable in order list tables.
	 *
	 * @param array $columns Existing sortable columns.
	 * @return array
	 */
	public function add_order_list_sortable_columns( $columns ) {
		if ( ! is_array( $columns ) ) {
			$columns = array();
		}

		$columns['winv_invoice_id'] = 'winv_invoice_id';

		return $columns;
	}

	/**
	 * Adjust HPOS order-list query args for invoice ID sorting.
	 *
	 * @param array $order_query_args WC order query args.
	 * @return array
	 */
	public function adjust_order_list_query_args( $order_query_args ) {
		if ( ! is_array( $order_query_args ) ) {
			$order_query_args = array();
		}

		if ( ! isset( $order_query_args['orderby'] ) || 'winv_invoice_id' !== $order_query_args['orderby'] ) {
			return $order_query_args;
		}

		$meta_query = isset( $order_query_args['meta_query'] ) && is_array( $order_query_args['meta_query'] )
			? $order_query_args['meta_query']
			: array();

		$meta_query['winv_invoice_id'] = array(
			'key'     => OrderMeta::get_invoice_id_key(),
			'compare' => '!=',
			'value'   => '',
			'type'    => 'CHAR',
		);

		$order_query_args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		return $order_query_args;
	}

	/**
	 * Adjust legacy order-list request vars for invoice ID sorting.
	 *
	 * @param array $query_vars Request query vars.
	 * @return array
	 */
	public function adjust_legacy_order_list_request( $query_vars ) {
		global $typenow;

		if ( ! is_array( $query_vars ) || empty( $query_vars['orderby'] ) || ! function_exists( 'wc_get_order_types' ) ) {
			return $query_vars;
		}

		if ( ! in_array( $typenow, wc_get_order_types( 'order-meta-boxes' ), true ) ) {
			return $query_vars;
		}

		if ( 'winv_invoice_id' !== $query_vars['orderby'] ) {
			return $query_vars;
		}

		$query_vars['meta_key'] = OrderMeta::get_invoice_id_key(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$query_vars['orderby']  = 'meta_value';

		return $query_vars;
	}

	/**
	 * Add invoice-related bulk actions to order list tables.
	 *
	 * @param array $actions Existing actions.
	 * @return array
	 */
	public function add_order_list_bulk_actions( $actions ) {
		if ( ! is_array( $actions ) ) {
			$actions = array();
		}

		$actions['winv_bulk_download_invoice'] = esc_html__( 'Download Invoices', 'wow-pdf-invoices-packing-slips' );
		$actions['winv_bulk_print_invoice']    = esc_html__( 'Print Invoices', 'wow-pdf-invoices-packing-slips' );

		return $actions;
	}

	/**
	 * Handle order-list bulk actions.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action Action key.
	 * @param array  $post_ids Selected order IDs.
	 * @return string
	 */
	public function handle_order_list_bulk_actions( $redirect_to, $action, $post_ids ) {
		$is_download = 'winv_bulk_download_invoice' === $action;
		$is_print    = 'winv_bulk_print_invoice' === $action;

		if ( ! $is_download && ! $is_print ) {
			return $redirect_to;
		}

		$order_ids = Utils::normalize_order_ids( $post_ids );
		if ( empty( $order_ids ) ) {
			return add_query_arg( 'winv_bulk_error', 'no_orders', $redirect_to );
		}

		$url = $is_print
			? $this->build_bulk_print_action_url( $order_ids, 'inv', $redirect_to )
			: $this->build_bulk_action_url( $order_ids, 'inv', 'download', $redirect_to );
		return $url ? $url : add_query_arg( 'winv_bulk_error', 'invalid_request', $redirect_to );
	}

			/**
			 * Build signed URL for bulk document actions.
			 *
			 * @param array  $order_ids Order IDs.
			 * @param string $doc Doc type.
			 * @param string $mode Action mode, download|print.
			 * @param string $return_url URL to return after action.
			 * @return string|null
			 */
	private function build_bulk_action_url( $order_ids, $doc, $mode, $return_url = '' ) {
		$order_ids = Utils::normalize_order_ids( $order_ids );
		$doc       = sanitize_key( $doc );
		$mode      = sanitize_key( $mode );

		if ( empty( $order_ids ) || '' === $doc || ! in_array( $mode, array( 'download', 'print' ), true ) ) {
			return null;
		}

		$args = array(
			'action'    => 'winv_bulk_document_action',
			'order_ids' => implode( ',', $order_ids ),
			'doc'       => $doc,
			'mode'      => $mode,
			'_wpnonce'  => wp_create_nonce( 'winv_bulk_document_action:' . $mode . ':' . $doc . ':' . implode( ',', $order_ids ) ),
		);

		if ( '' !== $return_url ) {
			$return_url          = remove_query_arg( array( 'action', 'action2' ), $return_url );
			$args['winv_return'] = rawurlencode( (string) $return_url );
		}

		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Build signed URL for bulk print action endpoint.
	 *
	 * @param array  $order_ids Order IDs.
	 * @param string $doc Doc type.
	 * @param string $return_url URL to return after action.
	 * @return string|null
	 */
	private function build_bulk_print_action_url( $order_ids, $doc, $return_url = '' ) {
		$order_ids = Utils::normalize_order_ids( $order_ids );
		$doc       = sanitize_key( $doc );

		if ( empty( $order_ids ) || '' === $doc ) {
			return null;
		}

		$args = array(
			'action'    => 'winv_bulk_print_document',
			'order_ids' => implode( ',', $order_ids ),
			'doc'       => $doc,
			'_wpnonce'  => wp_create_nonce( 'winv_bulk_print_document:' . $doc ),
		);

		if ( '' !== $return_url ) {
			$return_url          = remove_query_arg( array( 'action', 'action2' ), $return_url );
			$args['winv_return'] = rawurlencode( (string) $return_url );
		}

		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}


	/**
	 * Render Invoice ID column for legacy order table.
	 *
	 * @param string                       $column Column key.
	 * @param WC_Order|WC_Order_Refund|int $order_or_id Order object or ID.
	 * @return void
	 */
	public function render_order_list_custom_columns( $column, $order_or_id ) {
		if ( ! in_array( $column, array( 'winv_invoice_id', 'winv_docs' ), true ) ) {
			return;
		}

		$order = OrderHelper::get_order( $order_or_id );

		if ( ! $order ) {
			echo '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		if ( 'winv_invoice_id' === $column ) {
			$this->print_invoice_id_value( $order );
		} elseif ( 'winv_docs' === $column ) {
			$this->print_docs_column_actions( $order );
		}
	}

	/**
	 * Add invoice id meta key to WooCommerce order search fields.
	 *
	 * @param array $meta_keys Existing searchable meta keys.
	 * @return array
	 */
	public function add_invoice_id_search_field( $meta_keys ) {
		if ( ! is_array( $meta_keys ) ) {
			$meta_keys = array();
		}

		$meta_keys[] = OrderMeta::get_invoice_id_key();

		return array_values( array_unique( $meta_keys ) );
	}


	/**
	 * Build a signed download URL.
	 *
	 * @param int    $order_id Order id.
	 * @param string $doc Doc type.
	 * @return string|null
	 */
	private function build_download_url( $order_id, $doc ) {
		$order_id = absint( $order_id );
		$doc      = sanitize_key( $doc );
		if ( ! $order_id || '' === $doc ) {
			return null;
		}

		$args = array(
			'action'   => 'winv_download_document',
			'order_id' => $order_id,
			'doc'      => $doc,
			'_wpnonce' => wp_create_nonce( 'winv_download_document:' . $order_id . ':' . $doc ),
		);

		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}



	/**
	 * Print invoice id value for order list table.
	 *
	 * @param \WC_Order $order Order object.
	 * @return void
	 */
	private function print_invoice_id_value( $order ) {
		$invoice_metadata = DocumentService::get_invoice_admin_metadata( $order );

		if ( isset( $invoice_metadata['id'] ) && '' !== (string) $invoice_metadata['id'] ) {
			echo esc_html( (string) $invoice_metadata['id'] );
			return;
		}

		echo '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Print documents actions for order list table.
	 *
	 * @param \WC_Order $order Order object.
	 * @return void
	 */
	private function print_docs_column_actions( $order ) {
		$documents = DocumentRegistry::get_labels();

		$buttons = array();

		foreach ( $documents as $doc => $label_text ) {
			if ( ! DocumentService::is_document_published( $doc ) ) {
				continue;
			}

			$icon_url = dirname( dirname( __DIR__ ) ) . '/assets/img/doc-icons/' . $doc . '.svg';

			$icon = $doc;

			if ( file_exists( $icon_url ) ) {
				$icon = file_get_contents( $icon_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			}

			if ( 'cn' === $doc && DocumentService::should_skip_order_for_document( $order, $doc ) ) {
				$disabled_label = esc_attr__( 'Credit note available after refund', 'wow-pdf-invoices-packing-slips' );
				$buttons[]      = '<span class="winv-order-list-dl-btn is-disabled" aria-disabled="true" aria-label="' . esc_attr( $disabled_label ) . '" title="' . esc_attr( $disabled_label ) . '">' . $icon . '</span>';
				continue;
			}

			if ( DocumentService::should_skip_order_for_document( $order, $doc ) ) {
				continue;
			}

			$url = $this->build_download_url( (int) $order->get_id(), $doc );
			if ( ! $url ) {
				continue;
			}

			$is_downloaded  = DocumentService::is_document_downloaded( $order, $doc );
			$download_badge = $is_downloaded
				? '<span aria-hidden="true" style="position:absolute;top:-5px;right:-5px;display:inline-flex;align-items:center;justify-content:center;width:12px;height:12px;border-radius:9999px;background:#2271b1;color:#fff;font-size:11px;line-height:1;font-weight:700;box-shadow:0 0 0 2px #fff;">&#10003;</span>'
				: '';

			/* translators: %s document type, e.g. Invoice, Packing Slip. */
			$aria_label = sprintf( esc_attr__( 'Download %s PDF', 'wow-pdf-invoices-packing-slips' ), $label_text );

			$buttons[] = '<a class="winv-order-list-dl-btn" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( $aria_label ) . '" title="' . esc_attr( $aria_label ) . '">' . $icon . $download_badge . '</a>';
		}

		if ( empty( $buttons ) ) {
			echo '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		// Preserve the bundled document icons without allowing executable SVG content.
		$allowed_html           = wp_kses_allowed_html( 'post' );
		$allowed_html['svg']    = array_fill_keys( array( 'width', 'height', 'viewbox', 'fill', 'xmlns' ), true );
		$shape_attributes       = array_fill_keys( array( 'd', 'x', 'y', 'width', 'height', 'rx', 'ry', 'cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit' ), true );
		$allowed_html['path']   = $shape_attributes;
		$allowed_html['rect']   = $shape_attributes;
		$allowed_html['circle'] = $shape_attributes;
		$allowed_html['g']      = array( 'mask' => true );
		$allowed_html['mask']   = array_fill_keys( array( 'id', 'style', 'maskunits', 'x', 'y', 'width', 'height' ), true );
		echo '<div class="winv-order-list-docs" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">' . wp_kses( implode( '', $buttons ), $allowed_html ) . '</div>';
	}

	/**
	 * Order page styles.
	 *
	 * @return void
	 */
	public function load_widget_scripts() {

		if ( ! $this->is_woocommerce_order_list_admin() ) {
			return;
		}

		wp_add_inline_style(
			'wp-admin',
			'
			.winv-order-list-dl-btn {
				position:relative;
				overflow:visible;
				width:26px;
				height:26px;
				display:flex;
				align-items:center;
				justify-content:center;
				border:1px solid #308BD5;
				background:#D2EBFF;
				border-radius:6px;
			}

			.winv-order-list-dl-btn svg {
				width:16px;
				height:16px;
			}
			
			a.winv-order-list-dl-btn:hover {
				background: color-mix(in srgb, #D2EBFF 80%, #308BD5);
				transition: background-color 0.2s ease;
			}

			.winv-order-list-dl-btn.is-disabled {
				border-color:#c3c4c7;
				background:#f6f7f7;
				opacity:0.55;
				cursor:not-allowed;
			}
		'
		);
	}

	/**
	 * Is order list page.
	 *
	 * @return boolean
	 */
	private function is_woocommerce_order_list_admin() {
		// 1. Ensure we are in the admin area
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		// 2. Check for HPOS (High-Performance Order Storage) or Legacy CPT
		if ( $screen ) {
			return in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true );
		}

		return false;
	}
}
