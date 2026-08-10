<?php // phpcs:ignore

namespace WINV\Includes\Utils;

use WINV\Includes\Xpo;

defined( 'ABSPATH' ) || exit;

/**
 * Flags
 */
final class Flags {

	/**
	 * Is Pro document type.
	 *
	 * @param string $doc_type Document type.
	 * @return boolean
	 */
	public static function is_pro_document_type( $doc_type ) {
		return in_array( $doc_type, array( 'cn', 'pl', 'sl' ), true );
	}

	/**
	 * Is Pro template.
	 *
	 * @param string $template_id Template ID.
	 * @return boolean
	 */
	public static function is_pro_template( $template_id ) {
		return ! in_array(
			$template_id,
			array(
				'inv-1',
				'dn-1',
				'ps-1',
			),
			true
		);
	}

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

	/**
	 * Check if current user is free user.
	 *
	 * @return boolean
	 */
	public static function is_pro_active() {
		return Xpo::is_lc_active();
		// return true;
	}

	/**
	 * Check if current user is free user.
	 *
	 * @return boolean
	 */
	public static function is_free_user() {
		return ! self::is_pro_active();
	}

	/**
	 * Check if current user can preview pro features.
	 *
	 * @return boolean
	 */
	public static function is_pro_or_previewing() {
		return self::is_pro_active() || self::is_previewing();
	}
}
