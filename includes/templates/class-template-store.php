<?php // phpcs:ignore
/**
 * Template store.
 *
 * @package WINV\Includes\Templates
 */

namespace WINV\Includes\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * TemplateStore
 */
final class TemplateStore {

	private const OPTION_TEMPLATES = 'winv-templates';
	private const OPTION_ACTIVE    = 'winv-active-templates';

	/**
	 * Supported document types.
	 */
	private const DOC_TYPES = array( 'invoice', 'packing_slip', 'delivery_note', 'shipping_label' );

	/**
	 * Get all custom templates.
	 *
	 * @return array
	 */
	public function get_templates() {
		$templates = get_option( self::OPTION_TEMPLATES, array() );
		return is_array( $templates ) ? $templates : array();
	}

	/**
	 * Save a template.
	 *
	 * @param string $template_id Template id.
	 * @param array  $template Template data.
	 * @return bool
	 */
	public function save_template( $template_id, $template ) {
		$template_id = sanitize_key( (string) $template_id );
		if ( '' === $template_id ) {
			return false;
		}

		if ( ! is_array( $template ) ) {
			return false;
		}

		$doc_type = isset( $template['docType'] ) ? sanitize_key( (string) $template['docType'] ) : '';
		if ( ! in_array( $doc_type, self::DOC_TYPES, true ) ) {
			return false;
		}

		$name = isset( $template['name'] ) ? sanitize_text_field( (string) $template['name'] ) : '';
		$html = isset( $template['html'] ) ? (string) $template['html'] : '';
		$css  = isset( $template['css'] ) ? (string) $template['css'] : '';

		$templates                 = $this->get_templates();
		$templates[ $template_id ] = array(
			'id'      => $template_id,
			'docType' => $doc_type,
			'name'    => $name,
			'html'    => $html,
			'css'     => $css,
			'updated' => time(),
		);

		return update_option( self::OPTION_TEMPLATES, $templates, true );
	}

	/**
	 * Delete a template.
	 *
	 * @param string $template_id Template id.
	 * @return bool
	 */
	public function delete_template( $template_id ) {
		$template_id = sanitize_key( (string) $template_id );
		if ( '' === $template_id ) {
			return false;
		}

		$templates = $this->get_templates();
		if ( ! isset( $templates[ $template_id ] ) ) {
			return false;
		}

		unset( $templates[ $template_id ] );
		$this->deactivate_if_active( $template_id );

		return update_option( self::OPTION_TEMPLATES, $templates, true );
	}

	/**
	 * Get active template id for a doc type.
	 *
	 * @param string $doc_type Doc type.
	 * @return string|null
	 */
	public function get_active_template_id( $doc_type ) {
		$doc_type = sanitize_key( (string) $doc_type );
		if ( ! in_array( $doc_type, self::DOC_TYPES, true ) ) {
			return null;
		}

		$active = get_option( self::OPTION_ACTIVE, array() );
		$active = is_array( $active ) ? $active : array();

		$template_id = isset( $active[ $doc_type ] ) ? sanitize_key( (string) $active[ $doc_type ] ) : '';
		return '' !== $template_id ? $template_id : null;
	}

	/**
	 * Set active template id for a doc type.
	 *
	 * @param string      $doc_type Doc type.
	 * @param string|null $template_id Template id or null for built-in.
	 * @return bool
	 */
	public function set_active_template_id( $doc_type, $template_id ) {
		$doc_type = sanitize_key( (string) $doc_type );
		if ( ! in_array( $doc_type, self::DOC_TYPES, true ) ) {
			return false;
		}

		$template_id = null === $template_id ? '' : sanitize_key( (string) $template_id );

		$active = get_option( self::OPTION_ACTIVE, array() );
		$active = is_array( $active ) ? $active : array();

		if ( '' === $template_id ) {
			unset( $active[ $doc_type ] );
		} else {
			$active[ $doc_type ] = $template_id;
		}

		return update_option( self::OPTION_ACTIVE, $active, true );
	}

	/**
	 * Get active template for a doc type.
	 *
	 * @param string $doc_type Doc type.
	 * @return array|null
	 */
	public function get_active_template( $doc_type ) {
		$template_id = $this->get_active_template_id( $doc_type );
		if ( ! $template_id ) {
			return null;
		}

		$templates = $this->get_templates();
		return isset( $templates[ $template_id ] ) && is_array( $templates[ $template_id ] ) ? $templates[ $template_id ] : null;
	}

	/**
	 * Deactivate template id if it is currently active.
	 *
	 * @param string $template_id Template id.
	 * @return void
	 */
	private function deactivate_if_active( $template_id ) {
		$template_id = sanitize_key( (string) $template_id );
		if ( '' === $template_id ) {
			return;
		}

		$active = get_option( self::OPTION_ACTIVE, array() );
		$active = is_array( $active ) ? $active : array();

		$changed = false;
		foreach ( $active as $doc_type => $active_id ) {
			if ( sanitize_key( (string) $active_id ) === $template_id ) {
				unset( $active[ $doc_type ] );
				$changed = true;
			}
		}

		if ( $changed ) {
			update_option( self::OPTION_ACTIVE, $active, true );
		}
	}
}
