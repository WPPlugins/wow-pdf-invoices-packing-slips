<?php
/** Bounded MCP outcomes. Request and response contents are never recorded. */

namespace WINV\Includes\Mcp;

defined( 'ABSPATH' ) || exit;

final class Activity {
	public const OPTION = 'winv_mcp_activity';

	public static function recent() {
		$rows   = get_option( self::OPTION, array() );
		$cutoff = time() - 30 * DAY_IN_SECONDS;
		return array_values( array_filter( (array) $rows, static function ( $row ) use ( $cutoff ) {
			return ( $row['time'] ?? 0 ) >= $cutoff;
		} ) );
	}

	public static function record( $tool, $result, $user_id ) {
		OAuthStore::lock(
			static function () use ( $tool, $result, $user_id ) {
				wp_cache_delete( self::OPTION, 'options' );
				$rows    = self::recent();
				$now     = time();
				$outcome = is_wp_error( $result ) ? $result->get_error_code() : 'completed';
				foreach ( $rows as $row ) {
					if ( $row['tool'] === $tool && $row['userId'] === $user_id && $row['outcome'] === $outcome && $row['time'] > $now - MINUTE_IN_SECONDS ) {
						return;
					}
				}
				$entry = array( 'time' => $now, 'tool' => $tool, 'outcome' => $outcome, 'userId' => $user_id );
				if ( is_array( $result ) && isset( $result['target'], $result['revision'], $result['savedChanges'] ) ) {
					$entry['target'] = $result['target'];
					$entry['revision'] = $result['revision'];
					$entry['fields'] = array_column( $result['savedChanges'], 'settingId' );
				}
				array_unshift( $rows, $entry );
				update_option( self::OPTION, array_slice( $rows, 0, 100 ), false );
			},
			0
		);
	}

	public static function cleanup() {
		if ( OAuthStore::ready() ) {
			OAuthStore::cleanup();
		}
		OAuthStore::lock(
			static function () {
				wp_cache_delete( self::OPTION, 'options' );
				update_option( self::OPTION, self::recent(), false );
			},
			0
		);
	}
}
