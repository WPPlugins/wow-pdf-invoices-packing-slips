<?php
/** Render exact builder settings without constructing an issuing document. */

namespace WINV\Includes\Mcp;

use WINV\Includes\DB;
use WINV\Includes\Filesystem\PrivateStorageException;
use WINV\Includes\Filesystem\TempDirs;
use WINV\Includes\Makers\MpdfMaker;
use WINV\Includes\Templates\TemplateManager;
use WINV\Includes\Utils\OrderHelper;

defined( 'ABSPATH' ) || exit;

final class Preview {
	public static function render( array $input, array $principal ) {
		$state = SettingsChanges::resolve( $input, $principal );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$type = $state['target']['documentType'];
		$selected = isset( $input['orderId'] ) || isset( $input['orderUrl'] );
		if ( isset( $input['orderId'], $input['orderUrl'] ) ) {
			return Access::error( 'invalid_input' );
		}
		if ( isset( $input['orderUrl'] ) ) {
			$order_id = self::order_id_from_url( $input['orderUrl'] );
			if ( ! $order_id ) {
				return new \WP_Error( 'invalid_order_url', 'Provide a WooCommerce order editor link from this store or use its order ID.', array( 'status' => 400 ) );
			}
		} elseif ( isset( $input['orderId'] ) ) {
			$order_id = $input['orderId'];
		} else {
			$latest = OrderHelper::get_latest_order();
			if ( ! $latest ) {
				return new \WP_Error( 'no_orders', 'This store has no WooCommerce orders to preview.', array( 'status' => 404 ) );
			}
			$order_id = $latest->get_id();
		}
		$context = OrderDocuments::resolve( $order_id, $type, $input['refundId'] ?? null, true );
		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$compare = null;
		if ( isset( $input['compare'] ) ) {
			$compare = SettingsChanges::resolve( array( 'target' => $input['target'] ) + $input['compare'], $principal );
			if ( is_wp_error( $compare ) ) {
				return $compare;
			}
		}
		$result = array();
		$references = array();
		foreach ( array_filter( array( $state, $compare ) ) as $entry ) {
			$pdf = self::pdf( $entry['target'], $entry['candidate'], $context['order'], $context['refund'] );
			if ( is_wp_error( $pdf ) ) {
				return $pdf;
			}
			$artifact = Artifacts::create( $pdf, 'preview-' . $type . '.pdf', $principal, 'private-documents', $type, null, $input['page'] ?? 0 );
			if ( is_wp_error( $artifact ) ) {
				return $artifact;
			}
			$references[] = $artifact['reference'];
			$result[] = array( 'revision' => $entry['revision'], 'viewerUrl' => $artifact['viewerUrl'] );
		}

		return array(
			'preview' => true,
			'fixture' => 'authorized_order',
			'orderId' => $order_id,
			'orderSource' => $selected ? 'selected_order' : 'latest_order',
			'documents' => $result,
			'comparisonUrl' => count( $result ) > 1 ? add_query_arg( 'compare', $references[1], explode( '#', $result[0]['viewerUrl'], 2 )[0] ) : null,
			'display' => 'Open the PDF link while signed in to WordPress. To preview a different order, provide its order ID or a WooCommerce order editor link.',
			'requestedPage' => $input['page'] ?? null,
		);
	}

	private static function order_id_from_url( string $url ): int {
		$link = wp_parse_url( $url );
		$admin = wp_parse_url( admin_url() );
		// Read IDs only from this store's two order editor routes. Never fetch the URL.
		if ( ! isset( $link['scheme'], $link['host'], $link['path'], $link['query'] )
			|| isset( $link['user'] ) || isset( $link['pass'] )
			|| ! in_array( strtolower( $link['scheme'] ), array( 'http', 'https' ), true )
			|| 0 !== strcasecmp( $link['scheme'], $admin['scheme'] )
			|| 0 !== strcasecmp( $link['host'], $admin['host'] ) ) {
			return 0;
		}
		$default_port = 'https' === strtolower( $admin['scheme'] ) ? 443 : 80;
		if ( ( $link['port'] ?? $default_port ) !== ( $admin['port'] ?? $default_port ) ) {
			return 0;
		}
		wp_parse_str( $link['query'], $query );
		if ( 'edit' !== ( $query['action'] ?? '' ) ) {
			return 0;
		}
		if ( $admin['path'] . 'post.php' === $link['path'] ) {
			$id = $query['post'] ?? '';
		} elseif ( $admin['path'] . 'admin.php' === $link['path'] && 'wc-orders' === ( $query['page'] ?? '' ) ) {
			$id = $query['id'] ?? '';
		} else {
			return 0;
		}
		return is_string( $id ) ? (int) filter_var( $id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : 0;
	}

	public static function pdf( array $target, array $candidate, $order = null, $refund = null ) {
		$issues = Settings::issues( $target, $candidate );
		if ( $issues ) {
			return Settings::invalid( $issues );
		}
		$type = $target['documentType'];
		$order = $order ?? self::sample();
		$refund_filter = static function ( $refunds, $parent ) use ( $refund, $order ) {
			return $refund && $parent === $order ? array( $refund ) : $refunds;
		};

		$block_remote = static function () {
			return new \WP_Error( 'preview_remote_asset', 'Remote asset loading is disabled in previews.' );
		};
		add_filter( 'pre_http_request', $block_remote, PHP_INT_MAX );
		add_filter( 'winv_credit_note_render_refunds', $refund_filter, 10, 2 );
		try {
			$html = TemplateManager::generate( $candidate, $order );
			if ( '' === $html ) {
				return Access::error( 'render_failed', 500 );
			}
			$bytes = ( new MpdfMaker() )->render_pdf_bytes( $html, array(
				'doc' => $type,
				'doc_data' => $candidate,
				'preview' => true,
				'dirs' => TempDirs::ensure_all(),
				'settings' => DB::get_instance()->get_settings(),
			) );
			return 0 === strpos( $bytes, '%PDF-' ) ? $bytes : Access::error( 'render_failed', 500 );
		} catch ( PrivateStorageException $error ) {
			return Access::error( 'private_storage', 503 );
		} catch ( \Throwable $error ) {
			return Access::error( 'render_failed', 500 );
		} finally {
			remove_filter( 'winv_credit_note_render_refunds', $refund_filter, 10 );
			remove_filter( 'pre_http_request', $block_remote, PHP_INT_MAX );
		}
	}

	private static function sample(): \WC_Order {
		$order = new class() extends \WC_Order {
			public $sample_refund;
			public function get_refunds() { return array( $this->sample_refund ); }
			public function get_order_number() { return 'SAMPLE-1001'; }
		};
		$order->set_date_created( '2025-01-15T12:00:00+00:00' );
		$order->set_currency( get_woocommerce_currency() );
		$order->set_status( 'processing' );
		$order->set_address( array( 'first_name' => 'Sample', 'last_name' => 'Customer', 'address_1' => '100 Example Street', 'city' => 'Sample City', 'country' => 'US' ), 'billing' );
		$order->set_address( $order->get_address( 'billing' ), 'shipping' );
		$order->set_customer_note( 'Sample order for layout preview.' );
		$item = new class() extends \WC_Order_Item_Product {
			public function get_product() {
				$product = new \WC_Product_Simple();
				$product->set_name( 'Sample notebook' );
				$product->set_sku( 'SAMPLE-SKU' );
				return $product;
			}
		};
		$item->set_name( 'Sample notebook' );
		$item->set_quantity( 2 );
		$item->set_subtotal( 24 );
		$item->set_total( 24 );
		$order->add_item( $item );
		$order->set_total( 24 );
		$refund = new \WC_Order_Refund();
		$refund->set_date_created( '2025-01-16T12:00:00+00:00' );
		$refund->set_amount( 12 );
		$refund->set_total( -12 );
		$refund_item = clone $item;
		$refund_item->set_quantity( -1 );
		$refund_item->set_total( -12 );
		$refund_item->set_subtotal( -12 );
		$refund->add_item( $refund_item );
		$order->sample_refund = $refund;
		return $order;
	}
}
