<?php
/**
 * Notice assets.
 *
 * @package WINV\Notice
 */

namespace WINV\Includes\Admin\Notice;

defined( 'ABSPATH' ) || exit;

/**
 * The stylesheet and script shared by every notice. Queue them only when a notice will show.
 */
final class Notice_Assets {

	/**
	 * Handle of the stylesheet shared by every notice.
	 */
	const STYLESHEET = 'winv-notice';

	/**
	 * Handle of the countdown script.
	 */
	const COUNTDOWN_SCRIPT = 'winv-notice-countdown';

	/**
	 * Queue assets/css/winv-notice.css.
	 *
	 * @return void
	 */
	public static function enqueue_stylesheet() {
		wp_enqueue_style( self::STYLESHEET, WINV_URL . 'assets/css/style-notice.css', array(), WINV_VER );
	}

	/**
	 * Queue the countdown script in the footer.
	 *
	 * @return void
	 */
	public static function enqueue_countdown_script() {
		wp_enqueue_script( self::COUNTDOWN_SCRIPT, WINV_URL . 'assets/js/notice.js', array( 'jquery' ), WINV_VER, true );
	}
}
