<?php // phpcs:ignore

namespace WINV\Includes\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Flags
 */
final class Flags {

	/**
	 * Checks if user is admin or shop manager.
	 */
	public static function mark_current_req_as_preview() {
		$GLOBALS['winv_is_preview'] = true;
	}

	/**
	 * Checks if user is admin or shop manager.
	 */
	public static function is_previewing() {
		return true === ( $GLOBALS['winv_is_preview'] ?? false ) && self::is_user_admin();
	}

	/**
	 * Checks if user is admin or shop manager.
	 *
	 * @return boolean
	 */
	public static function is_user_admin() {
		return current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ); // phpcs:ignore
	}
}
