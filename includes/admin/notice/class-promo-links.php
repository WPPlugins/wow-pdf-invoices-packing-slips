<?php
/**
 * Upgrade links outside the notices.
 *
 * @package WINV\Notice
 */

namespace WINV\Includes\Admin\Notice;

use WINV\Includes\Xpo;

defined( 'ABSPATH' ) || exit;

/**
 * The "Upgrade to Pro" link on the Plugins page and the "Upgrade to Pro" item in the WowInvoice menu.
 *
 * Both show a sale's text during a sale. The sale texts and dates live in Campaigns:
 * plugin_link_offers() and menu_offers(). Licence state is Pro's: it swaps in "Renew License"
 * or hides the link through the `winv_pro_renew_link` filter.
 */
class Promo_Links {

	/**
	 * Slug of the menu item.
	 */
	const MENU_SLUG = 'winv-pro';

	/**
	 * Register the hooks.
	 */
	public function __construct() {
		add_filter( 'plugin_action_links_' . WINV_BASE, array( $this, 'add_plugin_action_link' ) );
		// WowInvoice has no owned top-level admin menu (its dashboard is a WooCommerce submenu),
		// so the in-menu upgrade item and its redirect are not registered here. Only the
		// Plugins-page action link above is used. add_menu_link()/redirect_menu_link() are kept
		// below for reference but stay unhooked.
	}

	/**
	 * Append the upgrade (or renew) link to WowInvoice's row on the Plugins page.
	 *
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function add_plugin_action_link( $links ) {
		$offer = self::live_offer( self::campaign( 'plugin_link_offers', array() ) );

		$link = self::filter_link(
			array(
				'text' => $offer ? $offer['text'] : __( 'Upgrade to Pro', 'wow-pdf-invoices-packing-slips' ),
				'url'  => Xpo::generate_utm_link(
					array(
						'utmKey' => $offer && ! empty( $offer['utm_key'] ) ? $offer['utm_key'] : 'sub_menu',
					)
				),
			)
		);
		if ( empty( $link ) ) {
			return $links;
		}

		$links['winv_pro'] = '<a style="color: #0062ff; font-weight: bold;" target="_blank" href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['text'] ) . '</a>';
		return $links;
	}

	/**
	 * Add the upgrade (or renew) item at the end of the WowInvoice menu.
	 *
	 * @return void
	 */
	public function add_menu_link() {
		$link = $this->get_menu_link();
		if ( empty( $link ) ) {
			return;
		}

		ob_start();
		?>
		<a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" class="winv-go-pro">
			<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M2.86 6.553a.5.5 0 01.823-.482l3.02 2.745c.196.178.506.13.64-.098L9.64 4.779a.417.417 0 01.72 0l2.297 3.939a.417.417 0 00.64.098l3.02-2.745a.5.5 0 01.823.482l-1.99 8.63a.833.833 0 01-.813.646H5.663a.833.833 0 01-.812-.646L2.86 6.553z" stroke="currentColor" stroke-width="1.5"></path>
			</svg>
			<span><?php echo esc_html( $link['text'] ); ?></span>
		</a>
		<?php
		$submenu_content = ob_get_clean();

		add_submenu_page(
			'winv-dashboard',
			'',
			$submenu_content,
			'manage_options',
			self::MENU_SLUG,
			'__return_null' // Never rendered: redirect_menu_link() leaves first.
		);
	}

	/**
	 * Send admin.php?page=winv-pro to the same link the menu item shows.
	 *
	 * The item's visible link already opens it directly; this covers the item's own menu link
	 * (reachable by keyboard or by URL), which used to end in a fatal error.
	 *
	 * @return void
	 */
	public function redirect_menu_link() {
		if ( empty( $_GET['page'] ) || self::MENU_SLUG !== sanitize_key( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page slug.
			return;
		}
		$link = current_user_can( 'manage_options' ) ? $this->get_menu_link() : array();
		if ( empty( $link ) ) {
			return;
		}
		wp_redirect( $link['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Fixed wpxpo.com pricing or checkout URL.
		exit;
	}

	/**
	 * The first offer whose `start`–`end` window includes now.
	 *
	 * @param array $offers Offers from Campaigns.
	 * @return array|null
	 */
	private static function live_offer( $offers ) {
		$current_time = gmdate( 'U' );
		foreach ( $offers as $offer ) {
			if ( ! isset( $offer['start'], $offer['end'], $offer['text'] ) ) {
				continue;
			}
			$offer_start = gmdate( 'U', strtotime( $offer['start'] ) );
			$offer_end   = gmdate( 'U', strtotime( $offer['end'] ) );
			if ( $current_time >= $offer_start && $current_time <= $offer_end ) {
				return $offer;
			}
		}
		return null;
	}

	/**
	 * Read sale settings from Campaigns. class-campaigns.php is edited for every sale, so it is loaded
	 * here inside a try, as Notice does: a mistake in it drops the sale text, never the page.
	 *
	 * @param string $method   Campaigns method to call.
	 * @param array  $fallback Returned when the file or method fails.
	 * @return array
	 */
	private static function campaign( $method, $fallback ) {
		try {
			require_once __DIR__ . '/class-campaigns.php';
			$value = call_user_func( array( Campaigns::class, $method ) );
		} catch ( \Throwable $e ) {
			return $fallback;
		}
		return is_array( $value ) ? $value : $fallback;
	}

	/**
	 * Let Pro replace the free upgrade link with a renew link, or hide it while the licence is valid.
	 *
	 * @param array{url: string, text: string} $default_link Free upgrade link.
	 * @return array{url: string, text: string}|array Empty when no link should show.
	 */
	private static function filter_link( $default_link ) {
		$link = apply_filters( 'winv_pro_renew_link', $default_link );
		if ( ! is_array( $link ) || empty( $link['url'] ) || ! isset( $link['text'] ) ) {
			return array();
		}
		return $link;
	}

	/**
	 * The menu item's link and text, or nothing when Pro hides it.
	 *
	 * @return array{url: string, text: string}|array Empty when no item should show.
	 */
	private function get_menu_link() {
		$offer = self::live_offer( self::campaign( 'menu_offers', array() ) );

		return self::filter_link(
			array(
				'url'  => Xpo::generate_utm_link(
					array(
						'utmKey' => 'sub_menu',
					)
				),
				'text' => $offer ? $offer['text'] : __( 'Upgrade to Pro', 'wow-pdf-invoices-packing-slips' ),
			)
		);
	}
}
