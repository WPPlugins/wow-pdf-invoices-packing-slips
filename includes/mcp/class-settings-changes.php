<?php
/** Settings review, draft and publication operations. */

namespace WINV\Includes\Mcp;

use WINV\Includes\Documents\DocumentRegistry;
use WINV\Includes\Documents\NumberingSettings;
use WINV\Includes\Documents\SequentialIdGenerator;

defined( 'ABSPATH' ) || exit;

final class SettingsChanges {
	public static function plan( array $input, array $principal ) {
		return Configuration::transaction( static function () use ( $input, $principal ) {
			$target = Settings::target( $input['target'] );
			if ( ! Settings::valid_target( $target ) ) {
				return Settings::unavailable_target( $target );
			}
			$mode = $input['mode'] ?? 'active';
			$changes = $input['changes'] ?? array();
			if ( ( 'document' !== $target['scope'] && 'active' !== $mode ) || ( in_array( $mode, array( 'publish', 'enable', 'disable' ), true ) && $changes ) ) {
				return Access::error( 'invalid_input' );
			}
			list( $option, $key ) = Settings::storage( $target );
			$state = Settings::from_raw( $target, (array) Configuration::get( $option ), $key );
			$rows = Reviews::load();
			$draft_id = $input['draftId'] ?? '';
			$draft = '' !== $draft_id ? Reviews::find( $rows, $draft_id, 'draft', $principal ) : null;
			if ( ( '' !== $draft_id && ( ! $draft || $target !== $draft['data']['target'] ) ) || ( 'publish' === $mode && ! $draft ) || ( $draft && ! in_array( $mode, array( 'draft', 'publish' ), true ) ) ) {
				return Access::error( 'not_found', 404 );
			}
			$revision = $draft['data']['revision'] ?? $state['revision'];
			if ( ! hash_equals( $revision, $input['expectedRevision'] ) || ( 'publish' === $mode && $draft['data']['base'] !== $state['revision'] ) ) {
				return self::stale();
			}
			if ( in_array( $mode, array( 'active', 'enable', 'disable' ), true ) && 'document' === $target['scope'] && empty( $state['saved']['templateId'] ) ) {
				return new \WP_Error( 'draft_required', 'Create and publish a draft before changing active document settings.', array( 'status' => 409 ) );
			}
			$current = $draft['data']['candidate'] ?? $state['effective'];
			if ( ! empty( $input['fromDefaults'] ) ) {
				if ( 'draft' !== $mode || $draft ) {
					return Access::error( 'invalid_input' );
				}
				$current = Settings::defaults( $target );
			}
			$candidate = 'disable' === $mode ? $current : Settings::patch( $target, $current, $changes, $diff );
			if ( is_wp_error( $candidate ) ) {
				return $candidate;
			}
			$diff = 'publish' === $mode ? Settings::difference( $target, $state['effective'], $candidate ) : ( $diff ?? array() );
			if ( in_array( $mode, array( 'publish', 'enable', 'disable' ), true ) ) {
				$candidate['status'] = 'disable' === $mode ? 'draft' : 'published';
				$diff[] = array( 'settingId' => 'status', 'path' => 'status', 'before' => $state['saved']['status'] ?? 'draft', 'after' => $candidate['status'], 'reset' => false );
			}
			$planned = array(
				'target' => $target, 'mode' => $mode, 'changes' => $changes, 'candidate' => $candidate, 'diff' => $diff,
				'current' => $current, 'base' => $state['revision'], 'revision' => $revision, 'draftId' => $draft_id,
				'capabilities' => Reviews::capabilities( $principal ),
			);
			$review = Reviews::add( $rows, 'settings', $principal, $planned );
			if ( ! $review ) {
				return new \WP_Error( 'review_limit', 'Close or wait for an existing review to expire.', array( 'status' => 429 ) );
			}
			Configuration::put( Reviews::OPTION, $rows );
			$impacted = 'document' === $target['scope'] || 'notification' === $target['scope'] ? array( $target['documentType'] ) : array_keys( Documents::types() );
			$readiness = 'document' === $target['scope'] ? SetupCheck::details( $target, $candidate ) : null;
			$channels_before = $readiness ? SetupCheck::details( $target, $state['effective'] )['channels'] : array();
			return array(
				'reviewId' => $review, 'expectedRevision' => $revision, 'target' => $target, 'mode' => $mode,
				'changes' => $diff, 'impactedDocumentTypes' => $impacted, 'expiresAt' => $rows[ $review ]['expires'],
				'readiness' => $readiness,
				'channelsStopping' => $readiness ? array_values( array_diff( $channels_before, $readiness['channels'] ) ) : array(),
				'nextStep' => 'Show the changes and get explicit merchant approval before applying this review.',
			);
		} );
	}

	public static function apply( array $input, array $principal ) {
		return self::commit( $input, $principal, array( 'active', 'draft' ) );
	}

	public static function publish( array $input, array $principal ) {
		return self::commit( $input, $principal, array( 'publish' ) );
	}

	public static function set_enabled( array $input, array $principal ) {
		return self::commit( $input, $principal, array( 'enable', 'disable' ) );
	}

	private static function commit( array $input, array $principal, array $modes ) {
		return Configuration::transaction( static function () use ( $input, $principal, $modes ) {
			$live = Access::authorize( 'configure' );
			if ( is_wp_error( $live ) ) {
				return $live;
			}
			$rows = Reviews::load();
			$id   = $input['reviewId'];
			$row  = Reviews::find( $rows, $id, 'settings', $principal );
			if ( ! $row ) {
				return Access::error( 'not_found', 404 );
			}
			$review = $row['data'];
			$mode = $review['mode'];
			$target = $review['target'];
			if ( ! in_array( $mode, $modes, true ) || ! Settings::valid_target( $target ) || $review['capabilities'] !== Reviews::capabilities( $live ) ) {
				return Access::error( 'permission_denied', 403 );
			}
			if ( ! hash_equals( $review['revision'], $input['expectedRevision'] ) ) {
				return self::stale();
			}
			$replay = Settings::revision( array( Reviews::owner( $principal ), $input['idempotencyKey'] ) );
			foreach ( $rows as $used_id => $used ) {
				if ( ( $used['replay'] ?? null ) === $replay ) {
					return $used_id === $id ? $used['result'] : new \WP_Error( 'idempotency_conflict', 'Use a new idempotency key for a different review.', array( 'status' => 409 ) );
				}
			}
			if ( isset( $row['replay'] ) ) {
				return new \WP_Error( 'review_consumed', 'This review has already been applied.', array( 'status' => 409 ) );
			}

			list( $option, $key ) = Settings::storage( $target );
			$raw = (array) Configuration::get( $option );
			$state = Settings::from_raw( $target, $raw, $key );
			$draft_id = $review['draftId'];
			$draft = '' !== $draft_id ? Reviews::find( $rows, $draft_id, 'draft', $principal ) : null;
			if ( $review['base'] !== $state['revision'] || ( '' !== $draft_id && ( ! $draft || $draft['data']['revision'] !== $review['revision'] ) ) ) {
				return self::stale();
			}

			$candidate = $review['candidate'];
			if ( 'disable' !== $mode ) {
				$checked = Settings::patch( $target, $review['current'], $review['changes'] );
				if ( is_wp_error( $checked ) ) {
					return $checked;
				}
				if ( in_array( $mode, array( 'publish', 'enable' ), true ) ) {
					$checked['status'] = 'published';
				}
				if ( $checked !== $candidate ) {
					return self::stale();
				}
			}

			if ( 'draft' === $mode ) {
				$candidate['status'] = 'draft';
				$data = array( 'target' => $target, 'candidate' => $candidate, 'base' => $draft['data']['base'] ?? $state['revision'] );
				$data['revision'] = Settings::revision( array( $data, wp_generate_uuid4() ) );
				if ( $draft ) {
					$rows[ $draft_id ]['data'] = $data;
					$rows[ $draft_id ]['expires'] = time() + 7 * DAY_IN_SECONDS;
				} else {
					$draft_id = Reviews::add( $rows, 'draft', $principal, $data );
					if ( ! $draft_id ) {
						return Access::error( 'operation_failed', 429 );
					}
				}
				$result = array( 'draftId' => $draft_id, 'revision' => $data['revision'], 'status' => 'draft', 'savedChanges' => $review['diff'] );
			} else {
				if ( in_array( $mode, array( 'publish', 'enable' ), true ) ) {
					$render = Preview::pdf( $target, $candidate );
					if ( is_wp_error( $render ) ) {
						return $render;
					}
				}
				$saved = 'publish' === $mode ? $candidate : Settings::sparse( $state['saved'], $candidate, $review['diff'] );
				if ( 'document' === $target['scope'] && 'disable' !== $mode ) {
					$type = $target['documentType'];
					$filtered = apply_filters( 'winv_document_settings_before_save', $candidate, $type );
					$reviewed_subset = is_array( $filtered ) ? array_intersect_key( $filtered, $candidate ) : array();
					$approved = apply_filters( 'winv_mcp_reviewed_settings_hook_output', $candidate, $target );
					if ( ! is_array( $filtered ) || Settings::issues( $target, $filtered ) || $reviewed_subset !== $candidate
						|| array_diff_key( $filtered, $approved ) ) {
						return Settings::invalid( array( array( 'path' => 'document', 'message' => 'The active builder rejected the reviewed configuration.' ) ) );
					}
					$saved = apply_filters( 'winv_mcp_settings_dependents', $saved, $candidate, $target, $mode, $review['diff'] );
					if ( ! is_array( $saved ) || Settings::issues( $target, array_replace( $candidate, $saved ) ) ) {
						return Settings::invalid( array( array( 'path' => 'document', 'message' => 'A dependent setting failed validation.' ) ) );
					}
					$sequence = self::sequence( $type, $saved, $state['effective'] );
					if ( is_wp_error( $sequence ) ) {
						return $sequence;
					}
				}
				if ( null === $key ) {
					$raw = $saved;
				} else {
					$raw[ $key ] = $saved;
				}
				Configuration::put( $option, $raw );
				$result = array(
					'target' => $target,
					'revision' => Settings::from_raw( $target, (array) Configuration::get( $option ), $key )['revision'],
					'savedChanges' => $review['diff'],
				);
				if ( 'document' === $target['scope'] ) {
					$result['status'] = $saved['status'] ?? 'draft';
					$result['readiness'] = SetupCheck::details( $target, $candidate );
				}
			}
			$rows[ $id ]['replay'] = $replay;
			$rows[ $id ]['result'] = $result;
			Configuration::put( Reviews::OPTION, $rows );
			return $result;
		} );
	}

	private static function sequence( string $type, array $saved, array $old ) {
		if ( ! in_array( $type, DocumentRegistry::get_custom_id_supported_documents(), true ) ) {
			return true;
		}
		$start = (int) ( $saved['numberStart'] ?? 0 );
		if ( $start > 0 && $start !== (int) ( $old['numberStart'] ?? 0 ) ) {
			$result = NumberingSettings::advance_reviewed( $type, $start );
			if ( is_wp_error( $result ) ) {
				return 'below_current_next' === $result->get_error_code()
					? Settings::invalid( array( array( 'path' => 'numbering.numberStart', 'message' => $result->get_error_message() ) ) )
					: $result;
			}
		}
		$month = $saved['yearlyResetMonth'] ?? 'none';
		if ( $month !== ( $old['yearlyResetMonth'] ?? 'none' ) ) {
			Configuration::put( 'winv_sequential_id_reset_marker_' . $type, SequentialIdGenerator::reset_marker( $month ) );
		}
		return true;
	}

	public static function stale() {
		return new \WP_Error( 'stale_revision', 'Read the current settings and review a fresh change.', array( 'status' => 409 ) );
	}

	public static function resolve( array $input, array $principal ) {
		$target = Settings::target( $input['target'] );
		if ( 'document' !== ( $target['scope'] ?? '' ) || ! Settings::valid_target( $target ) ) {
			return Access::error( 'not_found', 404 );
		}
		$state = Settings::state( $target );
		$revision = $state['revision'];
		$candidate = $state['effective'];
		if ( isset( $input['draftId'], $input['reviewId'] ) ) {
			return Access::error( 'invalid_input' );
		}
		foreach ( array( 'draftId' => 'draft', 'reviewId' => 'settings' ) as $key => $kind ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$row = Reviews::read( $input[ $key ], $kind, $principal );
			if ( ! $row || $target !== $row['data']['target'] ) {
				return Access::error( 'not_found', 404 );
			}
			$candidate = $row['data']['candidate'];
			$revision = $row['data']['revision'];
			if ( 'settings' === $kind && $row['data']['base'] !== $state['revision'] ) {
				return self::stale();
			}
		}
		if ( isset( $input['expectedRevision'] ) && ! hash_equals( $revision, $input['expectedRevision'] ) ) {
			return self::stale();
		}
		return array( 'target' => $target, 'candidate' => $candidate, 'revision' => $revision );
	}
}
