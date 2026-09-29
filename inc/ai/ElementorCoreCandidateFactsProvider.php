<?php
/**
 * Reinspect saved Elementor authority before reusing unchanged context facts.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Generic.Formatting.MultipleStatementAlignment,Squiz.Commenting.FunctionComment,Squiz.Commenting.VariableComment -- Exact graph-diff fence.

use DirectoristAIPro\Builder\BuilderGraphInspectionRequest;
use DirectoristAIPro\Builder\BuilderGraphResult;
use DirectoristAIPro\Builder\CandidateRelationshipFactsProvider;
use DirectoristAIPro\Builder\GraphVersion;
use DirectoristAIPro\Builder\RelationshipFacts;
use DirectoristAIPro\Storage\Owner;
use DirectoristAIPro\Validation\ContractException;
use DirectoristAIPro\Validation\JsonCanonicalizer;

/** Core-only inserts cannot introduce listing, field, reference or kit context. */
final class ElementorCoreCandidateFactsProvider implements CandidateRelationshipFactsProvider {
	private const CORE = array( 'container', 'heading', 'text-editor', 'image' );
	private BuilderGraphInspectionRequest $request;
	private JsonCanonicalizer $canonical;

	public function __construct( BuilderGraphInspectionRequest $request ) {
		if ( 'elementor' !== $request->document()->builder || 'page' !== $request->document()->native_kind || null !== $request->editor() ) {
			throw new ContractException( 'unsupported_operation', 'Elementor candidate facts require one saved page.' );
		}
		$this->request = $request;
		$this->canonical = new JsonCanonicalizer();
	}

	public function read( Owner $owner, string $document_key, GraphVersion $version ): RelationshipFacts {
		return $this->current( $owner, $document_key, $version )->facts();
	}

	public function read_candidate( Owner $owner, string $document_key, GraphVersion $version, object $candidate ): RelationshipFacts {
		$current = $this->current( $owner, $document_key, $version );
		$native = $current->graph();
		if ( 'complete' !== ( $candidate->completeness ?? null ) || 'complete' !== ( $candidate->consumer_coverage ?? null ) || ! is_array( $candidate->nodes ?? null ) || ! is_array( $candidate->edges ?? null ) || 2000 < count( $candidate->nodes ) || 5000 < count( $candidate->edges ) || $this->canonical->encode( $candidate->document ?? null ) !== $this->canonical->encode( $native->document ) || $this->canonical->encode( $candidate->version ?? null ) !== $this->canonical->encode( $native->version ) ) {
			throw new ContractException( 'incomplete_graph', 'Elementor candidate differs from the complete saved page.' );
		}
		$source_nodes = array();
		foreach ( $native->nodes as $node ) {
			$source_nodes[ $node->id ] = $node;
		}
		$seen = array();
		$new = array();
		$root_scope = null;
		foreach ( $native->nodes as $node ) {
			if ( 'directorist-ai' === $node->provider_id && 'elementor-document' === $node->native_id ) {
				$root_scope = $this->canonical->encode( $node->scope );
				break;
			}
		}
		if ( null === $root_scope ) {
			throw new ContractException( 'incomplete_graph', 'Elementor candidate has no saved document root.' );
		}
		foreach ( $candidate->nodes as $node ) {
			if ( ! $node instanceof \stdClass || ! is_string( $node->id ?? null ) || isset( $seen[ $node->id ] ) ) {
				throw new ContractException( 'incomplete_graph', 'Elementor candidate node identity is ambiguous.' );
			}
			$seen[ $node->id ] = true;
			if ( isset( $source_nodes[ $node->id ] ) ) {
				if ( ! $this->unchanged_or_plain_text_control( $source_nodes[ $node->id ], $node ) ) {
					throw new ContractException( 'stale_version', 'Elementor candidate changed a saved native node.' );
				}
				continue;
			}
			if ( 80 <= count( $new ) || 'elementor/core' !== ( $node->provider_id ?? null ) || ! in_array( $node->native_id ?? null, self::CORE, true ) || null !== ( $node->opaque_ref ?? null ) || ! $node->attributes instanceof \stdClass || $root_scope !== $this->canonical->encode( $node->scope ?? null ) ) {
				throw new ContractException( 'needs_expansion', 'Elementor candidate adds an unsupported native node.' );
			}
			$new[ $node->id ] = true;
		}
		if ( count( $seen ) !== count( $source_nodes ) + count( $new ) ) {
			throw new ContractException( 'incomplete_graph', 'Elementor candidate removed a saved native node.' );
		}
		$source_edges = array();
		foreach ( $native->edges as $edge ) {
			$key = $this->canonical->encode( $edge );
			$source_edges[ $key ] = ( $source_edges[ $key ] ?? 0 ) + 1;
		}
		foreach ( $candidate->edges as $edge ) {
			$key = $this->canonical->encode( $edge );
			if ( 0 < ( $source_edges[ $key ] ?? 0 ) ) {
				--$source_edges[ $key ];
				continue;
			}
			if ( ! $edge instanceof \stdClass || 'contains' !== ( $edge->kind ?? null ) || null !== ( $edge->target_document_key ?? null ) || ! isset( $new[ $edge->target ?? '' ] ) || ! isset( $seen[ $edge->source ?? '' ] ) ) {
				throw new ContractException( 'relationship_invalid', 'Elementor candidate changed saved native relationships.' );
			}
		}
		if ( array_sum( $source_edges ) ) {
			throw new ContractException( 'relationship_invalid', 'Elementor candidate removed a saved native relationship.' );
		}
		return new RelationshipFacts( $current->facts()->snapshot() );
	}

	/** A draft may revise only the visible plain-text control of a saved core text node. */
	private function unchanged_or_plain_text_control( object $source, object $candidate ): bool {
		if ( $this->canonical->encode( $source ) === $this->canonical->encode( $candidate ) ) {
			return true;
		}
		$key = 'heading' === ( $source->native_id ?? null ) ? 'title' : ( 'text-editor' === ( $source->native_id ?? null ) ? 'editor' : null );
		if ( null === $key || 'elementor/core' !== ( $source->provider_id ?? null ) || ! $source->attributes instanceof \stdClass || ! property_exists( $source->attributes, $key ) || ! $candidate->attributes instanceof \stdClass || ! is_string( $candidate->attributes->{$key} ?? null ) || '' === trim( $candidate->attributes->{$key} ) || strlen( $candidate->attributes->{$key} ) > 2048 || 1 !== preg_match( '//u', $candidate->attributes->{$key} ) || preg_match( '/[<>\x00-\x1f\x7f]/', $candidate->attributes->{$key} ) ) {
			return false;
		}
		$copy = clone $candidate;
		$copy->attributes = clone $candidate->attributes;
		$copy->attributes->{$key} = $source->attributes->{$key};
		return $this->canonical->encode( $source ) === $this->canonical->encode( $copy );
	}

	private function current( Owner $owner, string $document_key, GraphVersion $version ): BuilderGraphResult {
		$this->request->context()->assert_execution_identity();
		if ( $owner->reference() !== $this->request->context()->actor()->owner()->reference() ) {
			throw new ContractException( 'unauthorized', 'Elementor candidate facts owner differs from the native request.' );
		}
		$result = ( new NativeElementorGraphProvider() )->inspect( $this->request );
		$this->request->assert_result( $result );
		if ( $result->document_key() !== $document_key || ! hash_equals( $result->version()->hash(), $version->hash() ) ) {
			throw new ContractException( 'stale_version', 'Elementor candidate facts differ from the current native graph.' );
		}
		return $result;
	}
}
