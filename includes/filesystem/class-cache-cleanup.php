<?php // phpcs:ignore
/**
 * Cache cleanup scheduler.
 *
 * @package WINV\Includes\Filesystem
 */

namespace WINV\Includes\Filesystem;

defined( 'ABSPATH' ) || exit;

/**
 * CacheCleanup
 */
final class CacheCleanup {

	/**
	 * Scheduled cleanup hook.
	 */
	private const CLEANUP_HOOK = 'winv_cleanup_pdf_cache';

	/**
	 * Action Scheduler group.
	 */
	private const GROUP = 'winv-maintenance';

	/**
	 * Register cleanup hooks.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( self::CLEANUP_HOOK, array( TempDirs::class, 'cleanup_attachments' ) );
		add_action( self::CLEANUP_HOOK, array( TempDirs::class, 'cleanup_bulk_export' ) );
	}

	/**
	 * Schedule recurring stale cache cleanup when Action Scheduler is ready.
	 *
	 * @return void
	 */
	public static function maybe_schedule_cleanup(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) || ! class_exists( '\ActionScheduler' ) || ! \ActionScheduler::is_initialized() ) {
			return;
		}

		if ( as_has_scheduled_action( self::CLEANUP_HOOK, array(), self::GROUP ) ) {
			return;
		}

		as_schedule_recurring_action( time() + DAY_IN_SECONDS, DAY_IN_SECONDS, self::CLEANUP_HOOK, array(), self::GROUP );
	}
}
