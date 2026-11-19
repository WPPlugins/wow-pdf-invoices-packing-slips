<?php
/** Effective builder settings and strict validation of named MCP changes. */

namespace WINV\Includes\Mcp;

use WINV\Includes\DB;
use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\SequentialIdGenerator;
use WINV\Includes\Utils\BuilderValidator;
use WINV\Includes\Utils\Utils;

defined( 'ABSPATH' ) || exit;

final class Settings {
	private const STORE = array( 'storeName', 'storeTaxLabel', 'storeTaxId', 'storePhoneNumber', 'storeEmail', 'storeLogo', 'storeAddress1', 'storeAddress2', 'storeCountry', 'storeState', 'storeCity', 'storeZip', 'additionalInfo', 'footer' );
	private const PLUGIN = array(
		'dateFormatting' => 'YYYY-MM-DD',
		'timeFormatting' => 'HH:mm:ss',
		'extendCurrencySymbolSupport' => false,
		'fontSubSettings' => false,
		'isRTL' => false,
		'debugMode' => false,
	);
	private const DATES = array( 'YYYY-MM-DD', 'YYYY/MM/DD', 'MM/DD/YYYY', 'DD/MM/YYYY', 'DD-MM-YYYY', 'DD.MM.YYYY', 'D MMM YYYY', 'MMM D, YYYY', 'MMMM D, YYYY', 'D MMMM YYYY', 'dddd, MMM D, YYYY' );
	private const TIMES = array( 'HH:mm:ss', 'HH:mm', 'HH.mm', 'hh:mm A', 'h:mm A', 'hh:mm:ss A', 'h:mm:ss A' );

	public static function target( array $target ): array {
		return array_intersect_key( array_replace( array( 'scope' => '', 'documentType' => '' ), $target ), $target );
	}

	public static function valid_target( array $target ): bool {
		$scope = $target['scope'] ?? '';
		$type  = $target['documentType'] ?? '';
		if ( in_array( $scope, array( 'store', 'plugin' ), true ) ) {
			return '' === $type;
		}
		return isset( Documents::types()[ $type ] ) && ( 'document' === $scope || ( 'notification' === $scope && null !== self::notification( $type ) ) );
	}

	public static function unavailable_target( array $target ) {
		$feature = in_array( $target['scope'] ?? '', array( 'document', 'notification' ), true ) ? ProFeatures::document( $target['documentType'] ?? '' ) : null;
		$upgrade = $feature ? ProFeatures::upgrade( $feature ) : null;
		return $upgrade
			? new \WP_Error( ProFeatures::blocked_reason(), $upgrade['message'], array( 'status' => 403, 'upgrade' => $upgrade, 'help' => TemplateCatalog::help() ) )
			: Access::error( 'not_found', 404 );
	}

	private static function notification( string $type ) {
		$key = DocumentRegistry::get_definition( $type )['notification_key'] ?? '';
		if ( '' !== $key && function_exists( 'WC' ) ) {
			foreach ( WC()->mailer()->get_emails() as $email ) {
				if ( $key === $email->id ) {
					return $email;
				}
			}
		}
		return null;
	}

	public static function storage( array $target ): array {
		$type = $target['documentType'] ?? '';
		switch ( $target['scope'] ) {
			case 'document':
				return array( 'winv-data', $type );
			case 'store':
				return array( 'winv-data', 'store' );
			case 'plugin':
				return array( 'winv-settings', null );
			default:
				return array( self::notification( $type )->get_option_key(), null );
		}
	}

	public static function defaults( array $target ): array {
		$type = $target['documentType'] ?? '';
		switch ( $target['scope'] ) {
			case 'store':
				return Utils::get_localized_store_defaults();
			case 'plugin':
				return self::PLUGIN;
			case 'notification':
				$email  = self::notification( $type );
				$fields = $email ? $email->get_form_fields() : array();
				return array(
					'subject' => $email ? $email->get_default_subject() : '',
					'heading' => $email ? $email->get_default_heading() : '',
					'additional_content' => $fields['additional_content']['default'] ?? '',
					'email_type' => $fields['email_type']['default'] ?? 'html',
				);
			default:
				$pro = TemplateCatalog::licensed() && defined( 'WINV_PRO_DIR' );
				$dir = $pro ? WINV_PRO_DIR . 'includes/mcp' : __DIR__;
				$file = $dir . '/builder-defaults.json';
				$data = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : array();
				return self::localize( $data[ $type ] ?? array() );
		}
	}

	private static function localize( array $values ): array {
		foreach ( $values as &$value ) {
			if ( is_array( $value ) ) {
				$value = isset( $value['label'], $value['domain'] )
					? translate( $value['label'], $value['domain'] )
					: self::localize( $value );
			}
		}
		return $values;
	}

	public static function state( array $target ): array {
		list( $option, $key ) = self::storage( $target );
		$raw = (array) get_option( $option, array() );
		return self::from_raw( $target, $raw, $key );
	}

	public static function from_raw( array $target, array $raw, ?string $key ): array {
		$saved = null === $key ? $raw : (array) ( $raw[ $key ] ?? array() );
		$defaults = self::defaults( $target );
		$effective = array_replace( $defaults, $saved );
		if ( isset( $defaults['ubl'], $saved['ubl'] ) && is_array( $saved['ubl'] ) ) {
			$effective['ubl'] = array_replace( $defaults['ubl'], $saved['ubl'] );
		}
		$context = 'document' === $target['scope'] ? array( self::store_identity(), DB::get_instance()->get_settings() ) : array();
		return array(
			'saved' => $saved,
			'effective' => $effective,
			'revision' => self::revision( array( self::target( $target ), $saved, $defaults, $context ) ),
		);
	}

	public static function store_identity(): array {
		return array_replace( self::defaults( array( 'scope' => 'store' ) ), DB::get_instance()->get_store_data() );
	}

	public static function revision( array $data ): string {
		return hash_hmac( 'sha256', serialize( $data ), wp_salt( 'nonce' ) );
	}

	public static function fields( array $target, array $candidate ): array {
		$scope = $target['scope'];
		$type  = $target['documentType'] ?? '';
		$builder = BuilderValidator::get_schema()['properties'];
		$definitions = array();
		if ( 'document' === $scope ) {
			$fields = apply_filters( 'winv_mcp_document_fields', require __DIR__ . '/document-fields.php' );
			foreach ( $fields as list( $id, $types, $key, $pro ) ) {
				if ( 'all' !== $types && ! in_array( $type, explode( ' ', $types ), true ) ) {
					continue;
				}
				$schema = self::get( $builder['data']['properties'], $key, true );
				$reason = $pro ? ProFeatures::blocked_reason() : null;
				if ( 'brandColor' === $key && '-4' !== substr( $candidate['templateId'] ?? '', -2 ) ) {
					$reason = $reason ?? 'template_not_supported';
				}
				$definitions[ $id ] = self::field( $key, $schema, $reason, $target, $candidate );
				$definitions[ $id ]['requiresPro'] = $pro;
			}
			return $definitions;
		}
		$keys = 'store' === $scope ? self::STORE : array_keys( self::defaults( $target ) );
		foreach ( $keys as $key ) {
			$schema = 'plugin' === $scope && is_bool( self::PLUGIN[ $key ] ) ? array( 'type' => 'boolean' ) : array( 'type' => 'string' );
			$reason = 'footer' === $key ? ProFeatures::blocked_reason() : null;
			$definitions[ $key ] = self::field( $key, $schema, $reason, $target, $candidate );
			$definitions[ $key ]['requiresPro'] = 'footer' === $key;
		}
		return $definitions;
	}

	private static function field( string $key, $schema, ?string $reason, array $target, array $candidate ): array {
		$choices = null;
		$dependency = null;
		$type = $target['documentType'] ?? '';
		$schema = $schema ?? array();
		if ( ! $schema ) {
			$reason = $reason ?? 'renderer_unavailable';
		}
		if ( 'templateId' === $key ) {
			$choices = array_column( TemplateCatalog::listing( array( 'documentType' => $type, 'availableOnly' => true ) )['templates'], 'templateId' );
		} elseif ( 'layout' === $key ) {
			$choices = 'sl' === $type ? array( 'a4', 'a5', 'letter', 'custom' ) : array( 'a4', 'a5', 'letter' );
		} elseif ( in_array( $key, array( 'customWidth', 'customHeight' ), true ) ) {
			$dependency = array( 'settingId' => 'layout.size', 'value' => 'custom' );
		} elseif ( in_array( $key, array( 'creationTrigger', 'notificationOrderStatuses', 'allowCustomerDownloadOrderStatus' ), true ) ) {
			$choices = 'cn' === $type && 'creationTrigger' === $key ? array( 'wc-refunded' ) : array_keys( wc_get_order_statuses() );
		} elseif ( in_array( $key, array( 'attachToEmail', 'ubl.attachToEmail' ), true ) ) {
			$choices = array();
			foreach ( WC()->mailer()->get_emails() as $email ) {
				$choices[] = $email->id;
			}
		} elseif ( 'dateFormatting' === $key ) {
			$choices = self::DATES;
		} elseif ( 'timeFormatting' === $key ) {
			$choices = self::TIMES;
		} elseif ( 'email_type' === $key ) {
			$choices = array( 'plain', 'html', 'multipart' );
		} elseif ( 'storeCountry' === $key ) {
			$choices = array_values( WC()->countries->get_countries() );
		} elseif ( 'storeState' === $key ) {
			$country = array_search( $candidate['storeCountry'] ?? '', WC()->countries->get_countries(), true );
			$states = $country ? WC()->countries->get_states( $country ) : array();
			$choices = $states ? array_merge( array( '' ), array_values( $states ) ) : null;
		} elseif ( 'storeLogo' === $key ) {
			$schema = array( 'type' => 'integer', 'minimum' => 0 );
		} elseif ( 'emailAttachmentFiles' === $key ) {
			$schema = array( 'type' => 'array', 'maxItems' => 3, 'items' => array( 'type' => 'integer', 'minimum' => 1 ) );
		} elseif ( preg_match( '/Meta$/', $key ) ) {
			$choices = array_values( self::approved_meta( $key, $target ) );
			$reason = $reason ?? ( $choices ? null : 'approved_metadata_provider_unavailable' );
			$schema = array( 'type' => 'array', 'maxItems' => 30, 'items' => array( 'type' => 'string' ) );
		} elseif ( 'numberStart' === $key || 'customLength' === $key ) {
			$schema = array( 'type' => 'integer', 'minimum' => 'numberStart' === $key ? 1 : 0, 'maximum' => 'numberStart' === $key ? 2147483647 : 100 );
		} elseif ( 'handlingIcon' === $key ) {
			$choices = array_values( array_map( static function ( $path ) { return basename( $path, '.png' ); }, glob( WINV_PATH . 'assets/img/handling-icons/*.png' ) ?: array() ) );
			if ( ! $choices ) {
				$reason = $reason ?? 'handling_icons_unavailable';
			}
		}
		if ( 0 === strpos( $key, 'ubl.' ) ) {
			$format_registry = '\\WINV_PRO\\Includes\\Ubl\\FormatRegistry';
			if ( ! class_exists( $format_registry ) || ! class_exists( '\\WINV_PRO\\Includes\\Makers\\UblMaker' ) ) {
				$reason = $reason ?? 'renderer_unavailable';
			} elseif ( 'ubl.format' === $key ) {
				$choices = array_keys( $format_registry::all() );
			}
		}
		if ( 'string' === ( $schema['type'] ?? '' ) ) {
			$schema['maxLength'] = self::rich( $key ) ? 3000 : 255;
		}
		return apply_filters( 'winv_mcp_setting_field', array( 'key' => $key, 'schema' => $schema, 'choices' => $choices ?? $schema['enum'] ?? null, 'blockedReason' => $reason, 'dependsOn' => $dependency ), $target, $candidate );
	}

	public static function approved_meta( string $key, array $target ): array {
		$values = apply_filters( 'winv_mcp_approved_metadata_keys', array(), $key, $target['documentType'] ?? '' );
		return array_filter( (array) $values, static function ( $value ) {
			return is_string( $value ) && preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D', $value ) && ! preg_match( '/password|secret|token|card|session|auth|payment/i', $value );
		} );
	}

	private static function rich( string $key ): bool {
		return in_array( $key, array( 'termsConditionsNoteText', 'proformaDescriptionText', 'proformaDisclaimerText', 'additionalInfo', 'additional_content', 'footer' ), true );
	}

	private static function get( array $data, string $key, bool $schema = false ) {
		if ( 0 === strpos( $key, 'ubl.' ) ) {
			return $schema ? ( $data['ubl']['properties'][ substr( $key, 4 ) ] ?? null ) : ( $data['ubl'][ substr( $key, 4 ) ] ?? null );
		}
		return $data[ $key ] ?? null;
	}

	private static function put( array &$data, string $key, $value ): void {
		if ( 0 === strpos( $key, 'ubl.' ) ) {
			$data['ubl'][ substr( $key, 4 ) ] = $value;
		} else {
			$data[ $key ] = $value;
		}
	}

	private static function public_value( string $key, $value ) {
		if ( 'emailAttachmentFiles' === $key && is_array( $value ) ) {
			return array_column( $value, 'id' );
		}
		if ( preg_match( '/Meta$/', $key ) && is_array( $value ) ) {
			return array_column( $value, 'value' );
		}
		return $value;
	}

	public static function read( array $input, array $principal = array() ) {
		return self::describe( $input, false, $principal );
	}

	public static function options( array $input ) {
		return self::describe( $input, true );
	}

	private static function describe( array $input, bool $options, array $principal = array() ) {
		$target = $input['target'];
		if ( ! self::valid_target( $target ) ) {
			// Locked document discovery is marketing metadata only; never read its saved settings.
			if ( $options && 'document' === ( $target['scope'] ?? '' ) && ProFeatures::document( $target['documentType'] ?? '' ) && ProFeatures::blocked_reason() && ! isset( $input['draftId'] ) ) {
				$fields = self::premium_discovery( $target );
				if ( isset( $input['section'] ) ) {
					$fields = array_filter( $fields, static function ( $id ) use ( $input ) { return explode( '.', $id )[0] === $input['section']; }, ARRAY_FILTER_USE_KEY );
				}
				return array( 'target' => $target, 'registryVersion' => 1, 'fields' => $fields, 'help' => TemplateCatalog::help() );
			}
			return self::unavailable_target( $target );
		}
		$state = self::state( $target );
		$defaults = self::defaults( $target );
		if ( isset( $input['draftId'] ) ) {
			$draft = SettingsChanges::resolve( $input, $principal );
			if ( is_wp_error( $draft ) ) {
				return $draft;
			}
			$state = array( 'effective' => $draft['candidate'], 'saved' => $draft['candidate'], 'revision' => $draft['revision'] );
		}
		$candidate = $state['effective'];
		if ( $options && isset( $input['templateId'] ) && 'document' === $target['scope'] ) {
			$template = TemplateCatalog::describe( $input['templateId'] );
			if ( ! $template || $template['documentType'] !== $target['documentType'] ) {
				return Access::error( 'invalid_input' );
			}
			$candidate['templateId'] = $input['templateId'];
		}
		$fields = array();
		$premium = ProFeatures::settings( $target );
		foreach ( self::fields( $target, $candidate ) as $id => $field ) {
			if ( isset( $input['section'] ) && explode( '.', $id )[0] !== $input['section'] ) {
				continue;
			}
			$key = $field['key'];
			$requires_pro = ( $field['requiresPro'] ?? false ) || ( 'document' === $target['scope'] && null !== ProFeatures::document( $target['documentType'] ) );
			if ( $options ) {
				unset( $field['key'] );
				$field['label'] = ucfirst( preg_replace( '/(?<=[a-z])(?=[A-Z])/', ' ', basename( str_replace( '.', '/', $key ) ) ) );
				$field['default'] = self::public_value( $key, self::get( $defaults, $key ) );
				$field['resettable'] = null !== $field['default'];
			} elseif ( $field['blockedReason'] ) {
				$field = array( 'blockedReason' => $field['blockedReason'] );
			} else {
				$field = array(
					'value'  => self::public_value( $key, self::get( $state['effective'], $key ) ),
					'source' => null !== self::get( $state['saved'], $key ) ? 'saved' : ( 'store' === $target['scope'] ? 'inherited' : 'default' ),
				);
			}
			if ( $requires_pro ) {
				$field['requiresPro'] = true;
				$upgrade = ProFeatures::upgrade( $premium[ $id ] ?? array( 'label' => 'Premium document setting', 'benefit' => 'Customize your documents with additional Pro options.' ) );
				if ( $upgrade && in_array( $field['blockedReason'] ?? '', array( 'pro_required', 'license_required' ), true ) ) {
					$field['upgrade'] = $upgrade;
				}
			}
			$fields[ $id ] = $field;
		}
		// Descriptions do not register fields with patch(), validators, or the builder.
		$fields += self::premium_discovery( $target );
		if ( isset( $input['section'] ) ) {
			$fields = array_filter( $fields, static function ( $id ) use ( $input ) { return explode( '.', $id )[0] === $input['section']; }, ARRAY_FILTER_USE_KEY );
		}
		$result = array( 'target' => $target, 'registryVersion' => 1, 'revision' => $state['revision'], 'fields' => $fields );
		if ( 'document' === $target['scope'] ) {
			$result['status'] = $state['saved']['status'] ?? 'draft';
			$result['configured'] = ! empty( $state['saved']['templateId'] );
			if ( isset( $fields['numbering.numberStart'] ) && ! $options ) {
				$result['nextSequenceNumber'] = SequentialIdGenerator::get_next_sequence( $target['documentType'], true );
			}
		}
		return $result;
	}

	private static function premium_discovery( array $target ): array {
		$fields = array();
		foreach ( ProFeatures::settings( $target ) as $id => $feature ) {
			$fields[ $id ] = array( 'label' => $feature['label'], 'requiresPro' => true, 'blockedReason' => ProFeatures::blocked_reason() ?? 'renderer_unavailable' );
			$upgrade = ProFeatures::upgrade( $feature );
			if ( $upgrade ) {
				$fields[ $id ]['upgrade'] = $upgrade;
			}
		}
		return $fields;
	}

	public static function patch( array $target, array $current, array $changes, ?array &$diff = null ) {
		$diff = array();
		$errors = array();
		$seen = array();
		$candidate = $current;
		$defaults = self::defaults( $target );
		// Resolve template and country before validating dependent fields, regardless of input order.
		$priority = array( 'template', 'storeCountry' );
		usort( $changes, static function ( $a, $b ) use ( $priority ) {
			return (int) in_array( $b['settingId'] ?? '', $priority, true ) <=> (int) in_array( $a['settingId'] ?? '', $priority, true );
		} );
		foreach ( $changes as $change ) {
			$id = $change['settingId'] ?? '';
			$field = self::fields( $target, $candidate )[ $id ] ?? null;
			$reset = true === ( $change['reset'] ?? false );
			$feature = ProFeatures::settings( $target )[ $id ] ?? null;
			$upgrade = $feature ? ProFeatures::upgrade( $feature ) : null;
			if ( $upgrade && ( ! $field || in_array( $field['blockedReason'], array( 'pro_required', 'license_required' ), true ) ) ) {
				$errors[] = array( 'path' => $id, 'blockedReason' => ProFeatures::blocked_reason(), 'message' => $upgrade['message'], 'upgrade' => $upgrade );
				continue;
			}
			if ( ! $field || isset( $seen[ $id ] ) || $reset === array_key_exists( 'value', $change ) || array_diff( array_keys( $change ), array( 'settingId', 'value', 'reset' ) ) ) {
				$errors[] = array( 'path' => $id, 'message' => 'Use one registered setting ID and supply either value or reset=true.' );
				continue;
			}
			$seen[ $id ] = true;
			$key = $field['key'];
			if ( $field['blockedReason'] ) {
				$errors[] = array( 'path' => $id, 'message' => $field['blockedReason'] );
				continue;
			}
			$value = $reset ? self::get( $defaults, $key ) : $change['value'];
			$checked = $reset && null !== $value ? $value : self::validate_value( $field, $value, $target );
			if ( is_wp_error( $checked ) ) {
				$errors[] = array( 'path' => $id, 'message' => $checked->get_error_message() );
				continue;
			}
			$before = self::get( $candidate, $key );
			self::put( $candidate, $key, $checked );
			if ( $before !== $checked || $reset ) {
				$diff[] = array( 'settingId' => $id, 'path' => $key, 'before' => self::public_value( $key, $before ), 'after' => self::public_value( $key, $checked ), 'reset' => $reset );
			}
		}
		$errors = array_merge( $errors, self::issues( $target, $candidate ) );
		return $errors ? self::invalid( $errors ) : $candidate;
	}

	public static function difference( array $target, array $before, array $after ): array {
		$diff = array();
		foreach ( self::fields( $target, $after ) as $id => $field ) {
			if ( $field['blockedReason'] ) {
				continue;
			}
			$key = $field['key'];
			$old = self::public_value( $key, self::get( $before, $key ) );
			$new = self::public_value( $key, self::get( $after, $key ) );
			if ( $old !== $new ) {
				$diff[] = array( 'settingId' => $id, 'path' => $key, 'before' => $old, 'after' => $new, 'reset' => false );
			}
		}
		return $diff;
	}

	public static function sparse( array $saved, array $candidate, array $diff ): array {
		foreach ( $diff as $row ) {
			self::put( $saved, $row['path'], self::get( $candidate, $row['path'] ) );
		}
		return $saved;
	}

	private static function validate_value( array $field, $value, array $target ) {
		$key = $field['key'];
		$schema = $field['schema'];
		$bad = new \WP_Error( 'invalid_setting', 'Expected ' . ( $schema['type'] ?? 'a supported value' ) . ' within the published constraints.' );
		if ( null === $value || ! Expansion::strict_types( $value, $schema ) || is_wp_error( rest_validate_value_from_schema( $value, $schema, $key ) ) ) {
			return $bad;
		}
		if ( null !== $field['choices'] ) {
			foreach ( is_array( $value ) ? $value : array( $value ) as $choice ) {
				if ( ! in_array( $choice, $field['choices'], true ) ) {
					return new \WP_Error( 'invalid_setting', 'Choose a value from the current options.' );
				}
			}
		}
		if ( is_array( $value ) && count( array_unique( $value, SORT_REGULAR ) ) !== count( $value ) ) {
			return new \WP_Error( 'invalid_setting', 'Duplicate choices are not allowed.' );
		}
		if ( 'storeLogo' === $key || 'emailAttachmentFiles' === $key ) {
			return self::media( $value, 'storeLogo' === $key );
		}
		if ( is_array( $value ) && preg_match( '/Meta$/', $key ) ) {
			return array_map( static function ( $meta ) { return array( 'value' => $meta, 'label' => $meta ); }, $value );
		}
		if ( is_string( $value ) ) {
			if ( preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value ) ) {
				return $bad;
			}
			if ( self::rich( $key ) ) {
				$allowed = array_fill_keys( array( 'p', 'br', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li' ), array() );
				$allowed['a'] = array( 'href' => true );
				return wp_kses( $value, $allowed, array( 'https', 'http', 'mailto' ) ) === $value ? $value : $bad;
			}
			if ( preg_match( '/[<>]/', $value ) || ( 'storeEmail' === $key && '' !== $value && ! is_email( $value ) ) ) {
				return $bad;
			}
			if ( 'qrFixedUrl' === $key && '' !== $value ) {
				$url = wp_parse_url( $value );
				if ( ! $url || ! in_array( $url['scheme'] ?? '', array( 'http', 'https' ), true ) || empty( $url['host'] ) || isset( $url['user'] ) || isset( $url['pass'] ) || false !== strpos( $value, '\\' ) ) {
					return $bad;
				}
			}
			if ( in_array( $key, array( 'customPrefix', 'customSuffix' ), true ) && preg_match( '/[\[\]{}]/', preg_replace( '#\[(?:order|doc)_(?:d-m-Y|d/m/y|dS|d|D|m|M|y|Y|F)\]#', '', $value ) ) ) {
				return $bad;
			}
			return trim( $value );
		}
		return $value;
	}

	private static function media( $value, bool $logo ) {
		if ( $logo && 0 === $value ) {
			return '';
		}
		$items = array();
		foreach ( $logo ? array( $value ) : $value as $id ) {
			$post = get_post( $id );
			$mime = get_post_mime_type( $id );
			$url  = wp_get_attachment_url( $id );
			$file = get_attached_file( $id, true );
			$types = $logo ? array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ) : array( 'application/pdf', 'image/png', 'image/jpeg', 'text/plain' );
			$uploads = wp_get_upload_dir();
			$base = realpath( $uploads['basedir'] );
			$path = is_string( $file ) ? realpath( $file ) : false;
			$detected = $path ? wp_check_filetype_and_ext( $path, basename( $file ) ) : array();
			if ( ! $post || 'attachment' !== $post->post_type || 'trash' === $post->post_status
				|| ! current_user_can( 'edit_post', $id ) || ! in_array( $mime, $types, true )
				|| ! $url || ! $path || ! $base || 0 !== strpos( $path, $base . DIRECTORY_SEPARATOR )
				|| ! is_file( $path ) || $mime !== ( $detected['type'] ?? null ) || ! empty( $post->post_password ) ) {
				return new \WP_Error( 'invalid_setting', 'Choose an authorized local Media Library item of a supported type.' );
			}
			$items[] = array( 'id' => $id, 'url' => $url, 'filename' => basename( $file ), 'mime' => $mime );
		}
		return $logo ? $items[0]['url'] : $items;
	}

	public static function issues( array $target, array $candidate ): array {
		$issues = array();
		if ( 'document' === $target['scope'] ) {
			$type = $target['documentType'];
			$template = TemplateCatalog::describe( $candidate['templateId'] ?? '' );
			if ( ! $template || ! $template['available'] || $type !== $template['documentType'] ) {
				$issues[] = array( 'path' => 'template', 'message' => 'Select an available template for this document type.' );
			}
			if ( 'specific' === ( $candidate['allowCustomerDownloadType'] ?? '' ) && ( empty( $candidate['allowCustomerDownloadOrderStatus'] ) || array_diff( $candidate['allowCustomerDownloadOrderStatus'], array_keys( wc_get_order_statuses() ) ) ) ) {
				$issues[] = array( 'path' => 'delivery.allowCustomerDownloadOrderStatus', 'message' => 'Select one or more current WooCommerce statuses.' );
			}
			if ( ! empty( $candidate['enableNotificationEmail'] ) && ( empty( $candidate['notificationEmails'] ) || empty( $candidate['notificationOrderStatuses'] ) ) ) {
				$issues[] = array( 'path' => 'notification.enableNotificationEmail', 'message' => 'Select recipients and triggering statuses.' );
			}
			if ( ! empty( $candidate['enableOrderQRCode'] ) && 'fixed' === ( $candidate['qrType'] ?? '' ) && empty( $candidate['qrFixedUrl'] ) ) {
				$issues[] = array( 'path' => 'other.qrFixedUrl', 'message' => 'Provide a fixed HTTP or HTTPS link.' );
			}

			foreach ( array( 'creationTrigger', 'attachToEmail', 'notificationOrderStatuses', 'ubl.attachToEmail' ) as $key ) {
				$value = self::get( $candidate, $key );
				if ( empty( $value ) || ( 'notificationOrderStatuses' === $key && empty( $candidate['enableNotificationEmail'] ) )
					|| ( 'ubl.attachToEmail' === $key && empty( $candidate['ubl']['enabled'] ) ) ) {
					continue;
				}
				$field = self::field( $key, array( 'type' => 'array' ), null, $target, $candidate );
				if ( ! is_array( $value ) || array_diff( $value, $field['choices'] ?? array() ) ) {
					$issues[] = array( 'path' => $key, 'message' => 'Choose only currently registered statuses or email types.' );
				}
			}
			if ( ! empty( $candidate['ubl']['enabled'] ) ) {
				$field = self::field( 'ubl.format', array( 'type' => 'string' ), TemplateCatalog::licensed() ? null : 'license_required', $target, $candidate );
				if ( $field['blockedReason'] || ! in_array( $candidate['ubl']['format'] ?? '', $field['choices'] ?? array(), true ) ) {
					$issues[] = array( 'path' => 'ubl.format', 'message' => 'Select a format supported by the active UBL renderer.' );
				}
			}
			if ( is_wp_error( BuilderValidator::validate( array( 'data' => $candidate ) ) ) ) {
				$issues[] = array( 'path' => 'document', 'message' => 'Stored builder values do not match the current renderer schema.' );
			}
		} elseif ( 'store' === $target['scope'] ) {
			$country = array_search( $candidate['storeCountry'] ?? '', WC()->countries->get_countries(), true );
			$states  = $country ? WC()->countries->get_states( $country ) : array();
			if ( ! empty( $candidate['storeState'] ) && ( ! $country || ( $states && ! in_array( $candidate['storeState'], $states, true ) ) ) ) {
				$issues[] = array( 'path' => 'storeState', 'message' => 'Select a state or province for the chosen country.' );
			}
		}
		return apply_filters( 'winv_mcp_settings_issues', $issues, $target, $candidate );
	}

	public static function invalid( array $issues ) {
		return new \WP_Error( 'invalid_setting', 'Correct the listed settings and plan again.', array( 'status' => 422, 'fields' => $issues ) );
	}
}
