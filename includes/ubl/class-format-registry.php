<?php // phpcs:ignore
/**
 * UBL format registry.
 *
 * @package WINV\Includes\Ubl
 */

namespace WINV\Includes\Ubl;

defined( 'ABSPATH' ) || exit;

/**
 * FormatRegistry
 */
final class FormatRegistry {

	/**
	 * Supported UBL formats.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function all() {
		return array(
			'ubl-2.1'      => array(
				'label'            => 'UBL 2.1',
				'customization_id' => '',
				'profile_id'       => '',
			),
			'peppol-bis-3' => array(
				'label'            => 'PEPPOL BIS 3.0',
				'customization_id' => 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0',
				'profile_id'       => 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0',
			),
			'cius-at'      => array(
				'label'            => 'CIUS-AT',
				'customization_id' => 'urn:winv:ubl:cius-at',
				'profile_id'       => '',
			),
			'cius-it'      => array(
				'label'            => 'CIUS-IT',
				'customization_id' => 'urn:winv:ubl:cius-it',
				'profile_id'       => '',
			),
			'cius-nl'      => array(
				'label'            => 'CIUS-NL',
				'customization_id' => 'urn:winv:ubl:cius-nl',
				'profile_id'       => '',
			),
			'cius-es'      => array(
				'label'            => 'CIUS-ES',
				'customization_id' => 'urn:winv:ubl:cius-es',
				'profile_id'       => '',
			),
			'cius-ro'      => array(
				'label'            => 'CIUS-RO',
				'customization_id' => 'urn:winv:ubl:cius-ro',
				'profile_id'       => '',
			),
		);
	}

	/**
	 * Resolve one format.
	 *
	 * @param string $key Format key.
	 * @return array<string,string>
	 */
	public static function get( $key ) {
		$formats = self::all();
		$key     = sanitize_key( $key );

		return $formats[ $key ] ?? $formats['peppol-bis-3'];
	}
}
