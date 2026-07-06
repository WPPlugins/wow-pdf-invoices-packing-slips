<?php // phpcs:ignore

namespace WINV\Includes\Templates;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\Utils\Logger;
use WINV\Includes\Templates\Raw\Cn1;
use WINV\Includes\Templates\Raw\Cn2;
use WINV\Includes\Templates\Raw\Cn3;
use WINV\Includes\Templates\Raw\Cn4;
use WINV\Includes\Templates\Raw\Dn1;
use WINV\Includes\Templates\Raw\Dn2;
use WINV\Includes\Templates\Raw\Dn3;
use WINV\Includes\Templates\Raw\Dn4;
use WINV\Includes\Templates\Raw\Inv1;
use WINV\Includes\Templates\Raw\Inv2;
use WINV\Includes\Templates\Raw\Inv3;
use WINV\Includes\Templates\Raw\Inv4;
use WINV\Includes\Templates\Raw\Pl1;
use WINV\Includes\Templates\Raw\Pl2;
use WINV\Includes\Templates\Raw\Pl3;
use WINV\Includes\Templates\Raw\Pl4;
use WINV\Includes\Templates\Raw\Ps1;
use WINV\Includes\Templates\Raw\Ps2;
use WINV\Includes\Templates\Raw\Ps3;
use WINV\Includes\Templates\Raw\Ps4;
use WINV\Includes\Templates\Raw\Sl1;
use WINV\Includes\Templates\Raw\Sl2;
use WINV\Includes\Templates\Raw\Sl3;
use WINV\Includes\Templates\Raw\Sl4;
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
		'inv-3' => Inv3::class,
		'inv-4' => Inv4::class,
		'cn-1'  => Cn1::class,
		'cn-2'  => Cn2::class,
		'cn-3'  => Cn3::class,
		'cn-4'  => Cn4::class,
		'dn-1'  => Dn1::class,
		'dn-2'  => Dn2::class,
		'dn-3'  => Dn3::class,
		'dn-4'  => Dn4::class,
		'pl-1'  => Pl1::class,
		'pl-2'  => Pl2::class,
		'pl-3'  => Pl3::class,
		'pl-4'  => Pl4::class,
		'ps-1'  => Ps1::class,
		'ps-2'  => Ps2::class,
		'ps-3'  => Ps3::class,
		'ps-4'  => Ps4::class,
		'sl-1'  => Sl1::class,
		'sl-2'  => Sl2::class,
		'sl-3'  => Sl3::class,
		'sl-4'  => Sl4::class,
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
