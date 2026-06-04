<?php // phpcs:ignore

namespace WINV\Includes\Documents;

use WINV\Includes\Documents\Abstracts\Document;
use WINV\Includes\Documents\Abstracts\HistoricalSettingsDocument;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves document settings for live documents and previews.
 */
final class DocumentSettingsResolver {

	/**
	 * Resolved settings cache.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Resolve settings for a document instance.
	 *
	 * @param Document                        $document Document instance.
	 * @param OrderMeta                       $order_meta Document order meta helper.
	 * @param array                           $latest_settings Latest stored document settings.
	 * @param array                           $settings_override Preview settings override.
	 * @param bool                            $is_preview Whether this is a preview instance.
	 * @param int                             $order_id Order id.
	 * @param HistoricalSettingsDocument|null $historical_document Historical settings capability.
	 * @return array
	 */
	public function resolve( Document $document, OrderMeta $order_meta, array $latest_settings, array $settings_override, bool $is_preview, int $order_id, $historical_document = null ): array {
		if ( $is_preview ) {
			return array_replace( $latest_settings, $settings_override );
		}

		$cache_key = $order_id . '_' . $document->get_type();

		if ( isset( self::$cache[ $cache_key ] ) ) {
			return self::$cache[ $cache_key ];
		}

		$settings = $latest_settings;

		if ( $historical_document instanceof HistoricalSettingsDocument && $historical_document->should_use_historical_settings() ) {
			$snapshot = $order_meta->get_metadata( 'data' );

			if ( is_array( $snapshot ) && ! empty( $snapshot ) ) {
				$non_historical = array_intersect_key(
					$settings,
					array_flip( $historical_document->get_live_setting_keys() )
				);

				$settings = $snapshot + $non_historical;
			}
		}

		self::$cache[ $cache_key ] = $settings;

		return $settings;
	}

	/**
	 * Forget resolved settings for a document.
	 *
	 * @param int    $order_id Order id.
	 * @param string $doc_type Document type.
	 * @return void
	 */
	public static function forget( int $order_id, string $doc_type ) {
		$cache_key = $order_id . '_' . $doc_type;
		unset( self::$cache[ $cache_key ] );
	}
}
