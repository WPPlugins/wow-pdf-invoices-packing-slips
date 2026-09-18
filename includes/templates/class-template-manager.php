<?php // phpcs:ignore

namespace WINV\Includes\Templates;

use WC_Order;
use WC_Order_Refund;
use WINV\Includes\Templates\Raw\Dn1;
use WINV\Includes\Templates\Raw\Inv1;
use WINV\Includes\Templates\Raw\Ps1;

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
		'dn-1'  => Dn1::class,
		'ps-1'  => Ps1::class,
	);

	/**
	 * Get template class
	 *
	 * @param  string $template_id template id.
	 * @return BaseTemplate|null
	 */
	public static function get_template_class( $template_id ) {
		$templates = apply_filters( 'winv_template_map', self::$template_map );
		return $templates[ $template_id ] ?? null;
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
				// Keep the document type when a saved add-on template is unavailable.
				$type = $data['type'] ?? explode( '-', $data['templateId'] ?? 'inv-1' )[0];
				$cls  = self::get_template_class( $type . '-1' ) ?? Inv1::class;
			}
			$preparer      = apply_filters( 'winv_template_data_preparer', TemplateDataPreparer::class );
			$prepared_data = $preparer::prepare( $data, $order );
			$template      = new $cls( $data, $order, $prepared_data );
			return $template->get_html();
		} catch ( \Exception $e ) {
			return '';
		}
	}
}
