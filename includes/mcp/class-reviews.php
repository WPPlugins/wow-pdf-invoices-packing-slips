<?php
/** Short lived reviews and drafts bound to the initiating credential. */

namespace WINV\Includes\Mcp;

defined( 'ABSPATH' ) || exit;

final class Reviews {
	public const OPTION = 'winv_mcp_reviews';

	public static function owner( array $principal ): string {
		return Settings::revision( array( $principal['site_id'], $principal['user_id'], $principal['connection_id'], $principal['generation'] ) );
	}

	public static function capabilities( array $principal ): string {
		return Settings::revision( array( Access::policy(), $principal['operations'], TemplateCatalog::licensed(), array_keys( Documents::types() ) ) );
	}

	public static function load(): array {
		return self::active( (array) Configuration::get( self::OPTION ) );
	}

	private static function active( array $rows ): array {
		return array_filter( $rows, static function ( $row ) { return ( $row['expires'] ?? 0 ) > time(); } );
	}

	public static function find( array $rows, string $id, string $kind, array $principal ): ?array {
		$row = $rows[ $id ] ?? null;
		return $row && $kind === $row['kind'] && hash_equals( $row['owner'], self::owner( $principal ) ) ? $row : null;
	}

	public static function add( array &$rows, string $kind, array $principal, array $data ): ?string {
		if ( count( $rows ) >= 250 || count( array_filter( $rows, static function ( $row ) use ( $principal ) { return $row['owner'] === self::owner( $principal ); } ) ) >= 50 ) {
			return null;
		}
		$id = bin2hex( random_bytes( 16 ) );
		$rows[ $id ] = array(
			'kind' => $kind,
			'owner' => self::owner( $principal ),
			'data' => $data,
			'expires' => time() + ( 'draft' === $kind ? 7 * DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS ),
		);
		return $id;
	}

	public static function read( string $id, string $kind, array $principal ): ?array {
		return self::find( self::active( (array) get_option( self::OPTION, array() ) ), $id, $kind, $principal );
	}

	public static function cleanup(): void {
		Configuration::transaction( static function () {
			$rows = (array) Configuration::get( self::OPTION );
			$active = self::active( $rows );
			if ( $active !== $rows ) {
				Configuration::put( self::OPTION, $active );
			}
			return true;
		} );
	}
}
