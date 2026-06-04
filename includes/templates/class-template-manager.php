<?php // phpcs:ignore

namespace WINV\Includes\Templates;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\Utils\Logger;
use WINV\Includes\Templates\Raw\Cn1;
use WINV\Includes\Templates\Raw\Dn1;
use WINV\Includes\Templates\Raw\Inv1;
use WINV\Includes\Templates\Raw\Inv2;
use WINV\Includes\Templates\Raw\Pl1;
use WINV\Includes\Templates\Raw\Ps1;
use WINV\Includes\Templates\Raw\Sl1;
use WINV\Includes\Utils\Flags;

defined( 'ABSPATH' ) || exit;

/**
 * Template
 */
class TemplateManager {

	/**
	 * Template map
	 *
	 * @var array
	 */
	private static $template_map = array(
		'inv-1' => Inv1::class,
		'inv-2' => Inv2::class,
		'cn-1'  => Cn1::class,
		'dn-1'  => Dn1::class,
		'pl-1'  => Pl1::class,
		'ps-1'  => Ps1::class,
		'sl-1'  => Sl1::class,
	);

	/**
	 * Get template class
	 *
	 * @param  string $template_id template id.
	 * @return BaseTemplate|null
	 */
	public static function get_template_class( $template_id ) {
		if ( Flags::is_pro_template( $template_id ) && ! Flags::is_pro_or_previewing() ) {
			Logger::log( "Attempted to access pro template '{$template_id}' without proper permissions." );
			return null;
		}

		return self::$template_map[ $template_id ] ?? null;
	}

	/**
	 * Generate Template HTML
	 *
	 * @param array                    $data data.
	 * @param WC_Order|WC_Order_Refund $order order.
	 * @return string
	 */
	public static function generate( $data, $order ) {
		try {
			$cls = self::get_template_class( $data['templateId'] ?? '' );
			if ( empty( $cls ) ) {
				// Fallback to default invoice template when a specific template class is not registered.
				$cls = Inv1::class;
				Logger::log( 'Template id not found, falling back to Inv1: ' . ( $data['templateId'] ?? '' ) );
			}
			$prepared_data = TemplateDataPreparer::prepare( $data, $order );
			$template      = new $cls( $data, $order, $prepared_data );
			return $template->get_html();
		} catch ( \Exception $e ) {
			Logger::log_exception(
				'Failed to generate template HTML.',
				$e,
				array(
					'source'      => __METHOD__,
					'template_id' => $data['templateId'] ?? '',
					'order_id'    => method_exists( $order, 'get_id' ) ? $order->get_id() : 0,
				)
			);

			return '';
		}
	}
}
