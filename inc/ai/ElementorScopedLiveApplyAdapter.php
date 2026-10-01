<?php
/**
 * Elementor native editor ticket and readback for one reviewed Grid text edit.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment,Squiz.Commenting.FunctionCommentThrowTag,Squiz.Commenting.VariableComment,WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Closed native ticket boundary.

use DirectoristAIPro\Builder\BuilderScopedLiveApplyAdapter;
use DirectoristAIPro\Builder\ElementorEditorSnapshotBinding;
use DirectoristAIPro\Capabilities\Context;
use DirectoristAIPro\Validation\ContractException;
use DirectoristAIPro\Validation\JsonCanonicalizer;

/** A ticket never writes source content; Elementor Save and independent readback do. */
final class ElementorScopedLiveApplyAdapter implements BuilderScopedLiveApplyAdapter {
	private const TICKET_PREFIX = 'dai_el_live_ticket_';
	private const MARKER        = '_directorist_ai_elementor_scoped_live';
	private JsonCanonicalizer $canonical;
	private ?array $saving = null;

	public function __construct() {
		$this->canonical = new JsonCanonicalizer();
	}

	public function builder(): string {
		return 'elementor';
	}

	public function hooks(): void {
		add_action( 'elementor/document/before_save', array( $this, 'before_save' ), 1, 2 );
		add_action( 'elementor/document/after_save', array( $this, 'after_save' ), 1, 2 );
	}

	public function inspect( int $source_id, int $draft_id, int $directory_id, string $editor_binding_id, object $reviewed_stage ): object {
		$source = get_post( $source_id );
		$draft  = get_post( $draft_id );
		if ( ! $source instanceof \WP_Post || ! $draft instanceof \WP_Post || 'page' !== $source->post_type || 'page' !== $draft->post_type || 'draft' !== $draft->post_status || ! hash_equals( (string) get_current_user_id(), (string) $draft->post_author ) || ! hash_equals( (string) $source_id, (string) $draft->post_parent ) || ! current_user_can( 'edit_post', $source_id ) || ! current_user_can( 'edit_post', $draft_id ) || 'builder' !== get_post_meta( $source_id, '_elementor_edit_mode', true ) || 'builder' !== get_post_meta( $draft_id, '_elementor_edit_mode', true ) || $directory_id < 1 ) {
			throw new ContractException( 'unauthorized', 'Owned Elementor page source and reviewed draft are required.' );
		}
		$stage_source_hash = get_post_meta( $draft_id, '_directorist_ai_elementor_draft_source_hash', true );
		$source_bundle     = ( new NativeElementorGraphProvider() )->read_saved_bundle_for_post( $source_id );
		$stage_change      = is_array( $reviewed_stage->normalized_changes ?? null ) && 1 === count( $reviewed_stage->normalized_changes ) ? $reviewed_stage->normalized_changes[0] : null;
		if ( ( $reviewed_stage->source_id ?? null ) !== $source_id || ( $reviewed_stage->draft_id ?? null ) !== $draft_id || ( $reviewed_stage->builder ?? null ) !== 'elementor' || ( $reviewed_stage->scope->directory_id ?? null ) !== (string) $directory_id || ( $reviewed_stage->scope->view ?? null ) !== 'grid' || ! $stage_change instanceof \stdClass || ! is_string( $stage_source_hash ) || ! hash_equals( $stage_source_hash, $reviewed_stage->source_hash ) || ! hash_equals( $stage_source_hash, hash( 'sha256', $source_bundle ) ) || ! hash_equals( $reviewed_stage->candidate_hash, hash( 'sha256', (string) get_post_meta( $draft_id, '_elementor_data', true ) ) ) ) {
			throw new ContractException( 'stale_version', 'The saved Elementor source changed after draft review.' );
		}
		$binding  = ElementorEditorSnapshotBinding::load( Context::current( 'builder', 'ui' ), $editor_binding_id );
		$snapshot = $binding->snapshot();
		if ( 'page' !== $binding->document_kind() || ( $snapshot->document_ref ?? null ) !== 'post:' . $source_id || ! is_array( $snapshot->document_elements ?? null ) ) {
			throw new ContractException( 'evidence_stale', 'The open Elementor editor does not match the page source.' );
		}
		$before           = $this->tree( $source_id );
		$after            = $this->tree( $draft_id );
		$runtime_defaults = array();
		$editor           = $this->normalize_editor( json_decode( wp_json_encode( $snapshot->document_elements ), true, 40, JSON_THROW_ON_ERROR ), $before, $runtime_defaults );
		if ( $this->canonical->encode( $before ) !== $this->canonical->encode( $editor ) ) {
			throw new ContractException( 'evidence_stale', 'The open Elementor editor is dirty or has not finished hydration.' );
		}
		$native_patch = ( new ElementorScopedLivePatch() )->inspect( $before, $after, $directory_id );
		if ( 'set_control' !== ( $stage_change->op ?? null ) || ( $stage_change->control_path ?? null ) !== $native_patch->setting || ( $stage_change->before ?? null ) !== $native_patch->before || ( $stage_change->value ?? null ) !== $native_patch->after || $this->canonical->encode( $stage_change->scope ?? null ) !== $this->canonical->encode( $reviewed_stage->scope ) ) {
			throw new ContractException( 'scope_conflict', 'Native Elementor patch differs from the normalized reviewed change.' );
		}
		$patch = (object) array(
			'before_tree_hash'    => $native_patch->before_tree_hash,
			'after_tree_hash'     => $native_patch->after_tree_hash,
			'protected_tree_hash' => $native_patch->protected_tree_hash,
			'scope'               => (object) array( 'directory_id' => (string) $directory_id, 'view' => 'grid', 'breakpoint_id' => null, 'interaction' => 'normal' ),
			'review'              => (object) array( 'kind' => 'plain_text', 'target_ref' => $native_patch->element_id, 'control_path' => $native_patch->setting, 'before' => $native_patch->before, 'after' => $native_patch->after ),
			'native'              => (object) array( 'element_id' => $native_patch->element_id, 'element_path' => $native_patch->element_path, 'setting' => $native_patch->setting, 'runtime_defaults' => $runtime_defaults ),
		);
		return (object) array(
			'builder'            => 'elementor',
			'source_id'          => $source_id,
			'draft_id'           => $draft_id,
			'directory_id'       => $directory_id,
			'source_status'      => $source->post_status,
			'source_revision'    => ElementorEditorSnapshotBinding::persisted_revision( $source_id ),
			'editor_binding_id'  => $binding->binding_id(),
			'editor_fingerprint' => $binding->fingerprint(),
			'editor_session'     => $snapshot->session_hash,
			'editor_generation'  => $snapshot->session_generation,
			'editor_epoch'       => $snapshot->epoch,
			'patch'              => $patch,
		);
	}

	public function issue( object $inspection, string $operation_id, string $impact_hash, callable $pre_issue ): object {
		$binding = ElementorEditorSnapshotBinding::load( Context::current( 'builder', 'ui' ), $inspection->editor_binding_id );
		if ( ! hash_equals( $binding->fingerprint(), $inspection->editor_fingerprint ) || ! hash_equals( $inspection->source_revision, ElementorEditorSnapshotBinding::persisted_revision( $inspection->source_id ) ) || ! hash_equals( $inspection->patch->before_tree_hash, hash( 'sha256', $this->canonical->encode( $this->tree( $inspection->source_id ) ) ) ) || ! hash_equals( $inspection->patch->after_tree_hash, hash( 'sha256', $this->canonical->encode( $this->tree( $inspection->draft_id ) ) ) ) ) {
			throw new ContractException( 'evidence_stale', 'The reviewed Elementor editor or source changed before ticket issuance.' );
		}
		$key      = $this->ticket_key( $inspection->source_id, get_current_user_id() );
		$existing = get_option( $key, false );
		if ( false !== $existing ) {
			if ( ! is_array( $existing ) || ( $existing['operation_id'] ?? null ) !== $operation_id || ( $existing['impact_hash'] ?? null ) !== $impact_hash ) {
				throw new ContractException( 'scope_conflict', 'This Elementor page already has an unresolved live ticket.' );
			}
			return $this->receipt( 'unknown', $inspection, $operation_id, $impact_hash, 'awaiting_native_confirmation' );
		}
		$pre_issue();
		$ticket = array(
			'operation_id' => $operation_id,
			'impact_hash'  => $impact_hash,
			'user_id'      => get_current_user_id(),
			'site_id'      => get_current_blog_id(),
			'expires_at'   => time() + 180,
			'inspection'   => $inspection,
		);
		if ( ! add_option( $key, $ticket, '', false ) ) {
			throw new ContractException( 'storage_unavailable', 'The Elementor live ticket could not be issued.' );
		}
		return $this->receipt( 'unknown', $inspection, $operation_id, $impact_hash, 'awaiting_native_confirmation' );
	}

	public function reconcile( object $inspection, string $operation_id, string $impact_hash ): object {
		$source = get_post( $inspection->source_id );
		if ( ! $source instanceof \WP_Post || 'page' !== $source->post_type || ! current_user_can( 'edit_post', $source->ID ) ) {
			return $this->receipt( 'unknown', $inspection, $operation_id, $impact_hash, 'source_unavailable' );
		}
		$marker       = get_post_meta( $source->ID, self::MARKER, true );
		$current_hash = hash( 'sha256', $this->canonical->encode( $this->tree( $source->ID ) ) );
		if ( is_array( $marker ) && ( $marker['operation_id'] ?? null ) === $operation_id && ( $marker['impact_hash'] ?? null ) === $impact_hash && ( $marker['before_hash'] ?? null ) === $inspection->patch->before_tree_hash && ( $marker['after_hash'] ?? null ) === $inspection->patch->after_tree_hash && hash_equals( $inspection->patch->after_tree_hash, $current_hash ) && $source->post_status === $inspection->source_status ) {
			return $this->receipt( 'succeeded', $inspection, $operation_id, $impact_hash, null );
		}
		$ticket = get_option( $this->ticket_key( $source->ID, get_current_user_id() ), false );
		if ( hash_equals( $inspection->patch->before_tree_hash, $current_hash ) && $source->post_status === $inspection->source_status ) {
			if ( false === $ticket ) {
				return $this->receipt( 'no_effect', $inspection, $operation_id, $impact_hash, 'ticket_abandoned' );
			}
			if ( is_array( $ticket ) && ( $ticket['operation_id'] ?? null ) === $operation_id && ( $ticket['impact_hash'] ?? null ) === $impact_hash ) {
				if ( ( $ticket['expires_at'] ?? 0 ) > time() ) {
					return $this->receipt( 'unknown', $inspection, $operation_id, $impact_hash, 'awaiting_native_confirmation' );
				}
				delete_option( $this->ticket_key( $source->ID, get_current_user_id() ) );
				return $this->receipt( 'no_effect', $inspection, $operation_id, $impact_hash, 'ticket_abandoned' );
			}
		}
		return $this->receipt( 'unknown', $inspection, $operation_id, $impact_hash, 'native_state_uncertain' );
	}

	/** Reject a pending AI save unless its entire submitted native tree matches review. */
	public function before_save( $document, $data ): void {
		$this->saving = null;
		if ( ! $document instanceof \Elementor\Core\Base\Document || ! is_array( $data ) || get_current_user_id() < 1 ) {
			return;
		}
		$source_id = (int) $document->get_main_id();
		$key       = $this->ticket_key( $source_id, get_current_user_id() );
		$ticket    = get_option( $key, false );
		if ( false === $ticket ) {
			return;
		}
		if ( ! is_array( $ticket ) || ! ( $ticket['inspection'] ?? null ) instanceof \stdClass || ( $ticket['expires_at'] ?? 0 ) <= time() || ( $ticket['user_id'] ?? null ) !== get_current_user_id() || ( $ticket['site_id'] ?? null ) !== get_current_blog_id() || (int) $document->get_post()->ID !== $source_id || ! is_array( $data['elements'] ?? null ) ) {
			throw new ContractException( 'evidence_stale', 'Elementor live ticket is unavailable for this Save.' );
		}
		$inspection         = $ticket['inspection'];
		$patch              = $inspection->patch;
		$submitted_defaults = array();
		$submitted          = $this->normalize_editor( $data['elements'], $this->tree( $source_id ), $submitted_defaults );
		if ( $this->canonical->encode( $submitted_defaults ) !== $this->canonical->encode( $patch->native->runtime_defaults ) ) {
			throw new ContractException( 'evidence_stale', 'Elementor runtime defaults changed after review.' );
		}
		if ( ! hash_equals( (string) $source_id, (string) $inspection->source_id ) || ! hash_equals( $patch->before_tree_hash, hash( 'sha256', $this->canonical->encode( $this->tree( $source_id ) ) ) ) || ! hash_equals( $patch->after_tree_hash, hash( 'sha256', $this->canonical->encode( $submitted ) ) ) || ! hash_equals( $inspection->source_revision, ElementorEditorSnapshotBinding::persisted_revision( $source_id ) ) || ! hash_equals( $inspection->source_status, (string) get_post_status( $source_id ) ) ) {
			throw new ContractException( 'evidence_stale', 'Elementor Save differs from the exact reviewed live ticket.' );
		}
		ElementorEditorSnapshotBinding::load( Context::current( 'builder', 'ui' ), $inspection->editor_binding_id );
		if ( true !== apply_filters( 'directorist_ai_builder_scoped_live_ticket_valid', false, $source_id, $ticket['operation_id'], $ticket['impact_hash'], $inspection ) ) {
			throw new ContractException( 'approval_required', 'Elementor live Save has no current reserved review.' );
		}
		$this->saving = array( 'source_id' => $source_id, 'ticket' => $ticket, 'key' => $key );
	}

	/** Record only an independently readable native Save; reconciliation owns success. */
	public function after_save( $document, $data ): void {
		$saving       = $this->saving;
		$this->saving = null;
		if ( null === $saving || ! $document instanceof \Elementor\Core\Base\Document || (int) $document->get_main_id() !== $saving['source_id'] ) {
			return;
		}
		$ticket     = $saving['ticket'];
		$inspection = $ticket['inspection'];
		$patch      = $inspection->patch;
		if ( ! hash_equals( $patch->after_tree_hash, hash( 'sha256', $this->canonical->encode( $this->tree( $saving['source_id'] ) ) ) ) || ! hash_equals( $inspection->source_status, (string) get_post_status( $saving['source_id'] ) ) ) {
			return;
		}
		update_post_meta(
			$saving['source_id'],
			self::MARKER,
			array(
				'operation_id'   => $ticket['operation_id'],
				'impact_hash'    => $ticket['impact_hash'],
				'before_hash'    => $patch->before_tree_hash,
				'after_hash'     => $patch->after_tree_hash,
				'editor_epoch'   => $inspection->editor_epoch,
				'saved_revision' => ElementorEditorSnapshotBinding::persisted_revision( $saving['source_id'] ),
			)
		);
		delete_option( $saving['key'] );
	}

	private function tree( int $post_id ): array {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		try {
			$tree = json_decode( $raw, true, 40, JSON_THROW_ON_ERROR );
		} catch ( \Throwable $error ) {
			throw new ContractException( 'native_invalid', 'Saved Elementor elements are unavailable.' );
		}
		if ( ! is_array( $tree ) || ! array_is_list( $tree ) ) {
			throw new ContractException( 'native_invalid', 'Saved Elementor elements are not a native list.' );
		}
		return $tree;
	}

	/** Remove only an empty model default absent from this exact persisted element. */
	private function normalize_editor( array $tree, array $saved, array &$mask, array $path = array(), int $depth = 0 ): array {
		if ( $depth > 12 || count( $tree ) !== count( $saved ) || ! array_is_list( $tree ) || ! array_is_list( $saved ) ) {
			throw new ContractException( 'evidence_stale', 'Elementor editor structure changed after review.' );
		}
		foreach ( $tree as $index => &$element ) {
			$original = $saved[ $index ];
			if ( ! is_array( $element ) || ! is_array( $original ) || ! is_array( $element['elements'] ?? null ) || ! is_array( $original['elements'] ?? null ) || ( $element['id'] ?? null ) !== ( $original['id'] ?? null ) ) {
				throw new ContractException( 'native_invalid', 'Elementor editor tree is unavailable.' );
			}
			$at = array_merge( $path, array( $index ) );
			foreach ( array( 'isLocked' => false, 'isInner' => false, 'interactions' => array() ) as $key => $empty ) {
				if ( ! array_key_exists( $key, $original ) && array_key_exists( $key, $element ) && $empty === $element[ $key ] ) {
					unset( $element[ $key ] );
					$mask[] = (object) array( 'path' => $at, 'key' => $key );
				}
			}
			$element['elements'] = $this->normalize_editor( $element['elements'], $original['elements'], $mask, $at, $depth + 1 );
		}
		return $tree;
	}

	private function ticket_key( int $source_id, int $user_id ): string {
		return self::TICKET_PREFIX . get_current_blog_id() . '_' . $source_id . '_' . $user_id;
	}

	private function receipt( string $state, object $inspection, string $operation_id, string $impact_hash, ?string $error_code ): object {
		return (object) array(
			'state'        => $state,
			'source_id'    => $inspection->source_id,
			'draft_id'     => $inspection->draft_id,
			'operation_id' => $operation_id,
			'before_hash'  => $inspection->patch->before_tree_hash,
			'after_hash'   => 'succeeded' === $state ? $inspection->patch->after_tree_hash : null,
			'impact_hash'  => $impact_hash,
			'error_code'   => $error_code,
		);
	}
}
