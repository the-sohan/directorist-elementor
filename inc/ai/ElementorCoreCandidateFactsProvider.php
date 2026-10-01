<?php
/**
 * Reinspect saved Elementor authority before reusing unchanged context facts.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionCommentThrowTag,WordPress.PHP.YodaConditions.NotYoda -- Exact graph checks compare native values in source order.

// phpcs:disable Generic.Formatting.MultipleStatementAlignment,Squiz.Commenting.FunctionComment,Squiz.Commenting.VariableComment -- Exact graph-diff fence.

use DirectoristAIPro\Builder\BuilderGraphInspectionRequest;
use DirectoristAIPro\Builder\BuilderGraphResult;
use DirectoristAIPro\Builder\CandidateGraphRelationshipAugmentor;
use DirectoristAIPro\Builder\CandidateRelationshipFactsProvider;
use DirectoristAIPro\Builder\GraphVersion;
use DirectoristAIPro\Builder\RelationshipFacts;
use DirectoristAIPro\Storage\Owner;
use DirectoristAIPro\Validation\ContractException;
use DirectoristAIPro\Validation\JsonCanonicalizer;

/** Core inserts and bounded composition utilities preserve saved listing and kit scopes. */
final class ElementorCoreCandidateFactsProvider implements CandidateRelationshipFactsProvider, CandidateGraphRelationshipAugmentor {
	private const CORE = array( 'container', 'heading', 'text-editor', 'image' );
	private const LOOP_UTILITIES = array( 'directorist_listings_header', 'directorist_listings_filters', 'directorist_listings_pagination' );
	private const SEARCH_UTILITIES = array( 'directorist_search_directory_types', 'directorist_search_submit_button', 'directorist_search_more_filters_button' );
	private const CARD_FIELDS = array( 'directorist_listing_card_title', 'directorist_listing_card_thumbnail', 'directorist_listing_card_excerpt', 'directorist_listing_card_pricing', 'directorist_listing_card_address', 'directorist_listing_card_category', 'directorist_listing_card_location' );
	private const CARD_TEMPLATE = 'directorist_listing_card_template';
	private BuilderGraphInspectionRequest $request;
	private JsonCanonicalizer $canonical;

	public function __construct( BuilderGraphInspectionRequest $request ) {
		if ( 'elementor' !== $request->document()->builder || ! in_array( $request->document()->native_kind, ElementorSemanticManifest::document_kinds(), true ) || null !== $request->editor() ) {
			throw new ContractException( 'unsupported_operation', 'Elementor candidate facts require one saved native document.' );
		}
		$this->request = $request;
		$this->canonical = new JsonCanonicalizer();
	}

	public function read( Owner $owner, string $document_key, GraphVersion $version ): RelationshipFacts {
		return $this->current( $owner, $document_key, $version )->facts();
	}

	/** Complete only relationships inherited from an exact saved native parent. */
	public function complete_candidate( Owner $owner, string $document_key, GraphVersion $version, object $candidate, array $inserted_node_ids ): object {
		$current = $this->current( $owner, $document_key, $version );
		$source_nodes = array();
		foreach ( $current->graph()->nodes as $node ) {
			$source_nodes[ $node->id ] = $node;
		}
		$inserted = array_fill_keys( $inserted_node_ids, true );
		$result = json_decode( $this->canonical->encode( $candidate ), false, 64, JSON_THROW_ON_ERROR );
		foreach ( $candidate->nodes as $node ) {
			if ( ! isset( $inserted[ $node->id ] ) || 'directorist-elementor' !== ( $node->provider_id ?? null ) || ! in_array( $node->native_id ?? null, array_merge( self::LOOP_UTILITIES, self::SEARCH_UTILITIES, self::CARD_FIELDS, array( self::CARD_TEMPLATE, 'directorist_listings_loop' ) ), true ) ) {
				continue;
			}
			$new_loop = 'directorist_listings_loop' === $node->native_id;
			$parent = $new_loop ? $this->new_loop_parent( $node, $source_nodes, $candidate->edges ) : $this->utility_parent( $node, $source_nodes, $candidate->edges );
			if ( null === $parent || get_object_vars( $node->attributes ) ) {
				throw new ContractException( 'scope_conflict', 'Directorist utility needs an exact saved native composition parent.' );
			}
			if ( ! $new_loop ) {
				$context_id = in_array( $node->native_id, array_merge( self::CARD_FIELDS, array( self::CARD_TEMPLATE ) ), true ) ? 'directorist.listing' : 'directorist.query';
				$result->edges[] = $this->derived_edge( 'context', $parent, $node, $context_id );
			}
			foreach ( array( 'directorist', 'directorist-elementor' ) as $dependency_id ) {
				$dependency = null;
				foreach ( $source_nodes as $source_node ) {
					if ( ElementorGraphSemanticRules::DEPENDENCY_PROVIDER === ( $source_node->provider_id ?? null ) && $dependency_id === ( $source_node->native_id ?? null ) && $this->canonical->encode( $source_node->scope ) === $this->canonical->encode( $node->scope ) ) {
						$dependency = $source_node;
						break;
					}
				}
				if ( null === $dependency && $new_loop && 'available' === ( $current->facts()->dependency( $dependency_id )->status ?? null ) ) {
					$dependency = $this->new_dependency( $node, $dependency_id, $version );
					$result->nodes[] = $dependency;
					$covered = false;
					foreach ( $result->slot_coverage as $coverage ) {
						if ( 'dependencies' === ( $coverage->slot ?? null ) && $this->canonical->encode( $coverage->scope ) === $this->canonical->encode( $node->scope ) ) {
							$coverage->node_ids[] = $dependency->id;
							$covered = true;
							break;
						}
					}
					if ( ! $covered ) {
						$result->slot_coverage[] = (object) array( 'slot' => 'dependencies', 'scope' => $node->scope, 'complete' => true, 'node_ids' => array( $dependency->id ) );
					}
				}
				if ( null === $dependency || 'available' !== ( $current->facts()->dependency( $dependency_id )->status ?? null ) ) {
					throw new ContractException( 'unsupported_dependency', 'Native Directorist dependency is unavailable in the selected loop scope.' );
				}
				$result->edges[] = $this->derived_edge( 'dependency', $node, $dependency );
			}
		}
		return $result;
	}

	private function derived_edge( string $kind, object $source, object $target, ?string $context_id = null ): object {
		return (object) array(
			'kind'                => $kind,
			'source'              => $source->id,
			'target'              => $target->id,
			'target_document_key' => null,
			'scope'               => $target->scope,
			'order'               => null,
			'provenance'          => (object) array(
				'source_ref'        => (object) array(
					'kind'    => 'source',
					'id'      => ElementorGraphSemanticRules::SOURCE_ID,
					'version' => ElementorGraphSemanticRules::REVISION,
				),
				'rule_id'           => ElementorGraphSemanticRules::relationship_id( $kind, $source->provider_id . '|' . $source->native_id, $target->provider_id . '|' . $target->native_id, $context_id ),
				'resolver_revision' => ElementorGraphSemanticRules::REVISION,
			),
		);
	}

	public function read_candidate( Owner $owner, string $document_key, GraphVersion $version, object $candidate ): RelationshipFacts {
		$current = $this->current( $owner, $document_key, $version );
		$native = $current->graph();
		if ( 'complete' !== ( $candidate->completeness ?? null ) || ( $candidate->consumer_coverage ?? null ) !== $native->consumer_coverage || ! is_array( $candidate->nodes ?? null ) || ! is_array( $candidate->edges ?? null ) || 2000 < count( $candidate->nodes ) || 5000 < count( $candidate->edges ) || $this->canonical->encode( $candidate->document ?? null ) !== $this->canonical->encode( $native->document ) || $this->canonical->encode( $candidate->version ?? null ) !== $this->canonical->encode( $native->version ) ) {
			throw new ContractException( 'incomplete_graph', 'Elementor candidate differs from the complete saved document.' );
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
			$core = 'elementor/core' === ( $node->provider_id ?? null ) && in_array( $node->native_id ?? null, self::CORE, true );
			$utility = 'directorist-elementor' === ( $node->provider_id ?? null ) && in_array( $node->native_id ?? null, array_merge( self::LOOP_UTILITIES, self::SEARCH_UTILITIES, self::CARD_FIELDS, array( self::CARD_TEMPLATE ) ), true );
			$loop = 'directorist-elementor' === ( $node->provider_id ?? null ) && 'directorist_listings_loop' === ( $node->native_id ?? null );
			$dependency = $this->valid_new_dependency( $node, $version, $candidate );
			$scope_safe = $core ? $root_scope === $this->canonical->encode( $node->scope ?? null ) : ( $loop ? null !== $this->new_loop_parent( $node, $source_nodes, $candidate->edges ) : ( $dependency || $this->utility_context( $node, $source_nodes, $candidate->edges ) ) );
			if ( 80 <= count( $new ) || ( ! $core && ! $utility && ! $loop && ! $dependency ) || null !== ( $node->opaque_ref ?? null ) || ! $node->attributes instanceof \stdClass || ! $scope_safe ) {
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
			$inserted_endpoint = 'dependency' === ( $edge->kind ?? null ) ? isset( $new[ $edge->source ?? '' ] ) : isset( $new[ $edge->target ?? '' ] );
			if ( ! $edge instanceof \stdClass || ! in_array( $edge->kind ?? null, array( 'contains', 'context', 'dependency' ), true ) || null !== ( $edge->target_document_key ?? null ) || ! $inserted_endpoint || ! isset( $seen[ $edge->source ?? '' ], $seen[ $edge->target ?? '' ] ) ) {
				throw new ContractException( 'relationship_invalid', 'Elementor candidate changed saved native relationships.' );
			}
		}
		if ( array_sum( $source_edges ) ) {
			throw new ContractException( 'relationship_invalid', 'Elementor candidate removed a saved native relationship.' );
		}
		$snapshot = $current->facts()->snapshot();
		foreach ( $candidate->nodes as $node ) {
			if ( ! isset( $new[ $node->id ] ) || 'directorist-elementor' !== ( $node->provider_id ?? null ) ) {
				continue;
			}
			$new_loop = 'directorist_listings_loop' === $node->native_id;
			$parent = $new_loop ? $this->new_loop_parent( $node, $source_nodes, $candidate->edges ) : $this->utility_parent( $node, $source_nodes, $candidate->edges );
			$context_id = in_array( $node->native_id, array_merge( self::CARD_FIELDS, array( self::CARD_TEMPLATE ) ), true ) ? 'directorist.listing' : 'directorist.query';
			if ( null === $parent || ( ! $new_loop && ! $this->has_edge( $candidate->edges, $this->derived_edge( 'context', $parent, $node, $context_id ) ) ) ) {
				throw new ContractException( 'relationship_invalid', 'Directorist context differs from the saved native parent.' );
			}
			foreach ( array( 'directorist', 'directorist-elementor' ) as $dependency_id ) {
				$found = false;
				foreach ( $candidate->nodes as $dependency ) {
					if ( ElementorGraphSemanticRules::DEPENDENCY_PROVIDER === ( $dependency->provider_id ?? null ) && $dependency_id === ( $dependency->native_id ?? null ) && $this->canonical->encode( $dependency->scope ) === $this->canonical->encode( $node->scope ) && $this->has_edge( $candidate->edges, $this->derived_edge( 'dependency', $node, $dependency ) ) ) {
						$found = true;
						break;
					}
				}
				if ( ! $found ) {
					throw new ContractException( 'relationship_invalid', 'Directorist utility native dependency is absent.' );
				}
			}
			if ( $new_loop ) {
				continue;
			}
			$snapshot->contexts[] = (object) array(
				'consumer_node_id'  => $node->id,
				'context_id'        => $context_id,
				'status'            => 'resolved',
				'provider_node_id'  => $parent->id,
				'resolver_id'       => 'elementor-render-context',
				'resolver_revision' => ElementorGraphSemanticRules::REVISION,
			);
		}
		return new RelationshipFacts( $snapshot );
	}

	private function has_edge( array $edges, object $expected ): bool {
		foreach ( $edges as $edge ) {
			if ( $this->canonical->encode( $edge ) === $this->canonical->encode( $expected ) ) {
				return true;
			}
		}
		return false;
	}

	private function new_loop_parent( object $node, array $source_nodes, array $edges ): ?object {
		$scope = $node->scope ?? null;
		if ( ! $scope instanceof \stdClass || ! is_string( $scope->directory_id ?? null ) || ! in_array( $scope->view ?? null, array( 'grid', 'list', 'map' ), true ) || null !== ( $scope->breakpoint_id ?? null ) || 'normal' !== ( $scope->interaction ?? null ) || ! $node->attributes instanceof \stdClass || get_object_vars( $node->attributes ) ) {
			return null;
		}
		foreach ( $source_nodes as $saved ) {
			if ( 'directorist_listings_loop' === ( $saved->native_id ?? null ) || 'directorist_homepage_search_loop' === ( $saved->native_id ?? null ) ) {
				return null;
			}
		}
		foreach ( $source_nodes as $parent ) {
			if ( 'directorist-ai' !== ( $parent->provider_id ?? null ) || 'elementor-document' !== ( $parent->native_id ?? null ) || array( 'document' ) !== ( $parent->locator->slot_path ?? null ) || $parent->scope->directory_id !== $scope->directory_id || null !== ( $parent->scope->view ?? null ) ) {
				continue;
			}
			foreach ( $edges as $edge ) {
				if ( 'contains' === ( $edge->kind ?? null ) && $parent->id === ( $edge->source ?? null ) && $node->id === ( $edge->target ?? null ) && $this->canonical->encode( $scope ) === $this->canonical->encode( $edge->scope ?? null ) ) {
					return $parent;
				}
			}
		}
		return null;
	}

	private function new_dependency( object $loop, string $dependency_id, GraphVersion $version ): object {
		$key = $dependency_id . '|' . $this->canonical->encode( $loop->scope );
		$id = 'dependency-' . substr( hash( 'sha256', $key ), 0, 24 );
		$path = array( 'dependencies', $dependency_id, substr( $id, -8 ) );
		return (object) array( 'id' => $id, 'provider_id' => ElementorGraphSemanticRules::DEPENDENCY_PROVIDER, 'native_id' => $dependency_id, 'locator' => (object) array( 'document' => $this->request->document(), 'snapshot_hash' => hash( 'sha256', $version->source_hash() . '|' . implode( '/', $path ) . '|' . $this->canonical->encode( array( 'id' => $dependency_id ) ) ), 'slot_path' => $path, 'native_id' => $id, 'editor_epoch' => null ), 'scope' => $loop->scope, 'attributes' => new \stdClass(), 'opaque_ref' => null );
	}

	private function valid_new_dependency( object $node, GraphVersion $version, object $candidate ): bool {
		if ( ElementorGraphSemanticRules::DEPENDENCY_PROVIDER !== ( $node->provider_id ?? null ) || ! in_array( $node->native_id ?? null, array( 'directorist', 'directorist-elementor' ), true ) ) {
			return false;
		}
		foreach ( $candidate->nodes as $loop ) {
			if ( 'directorist-elementor' === ( $loop->provider_id ?? null ) && 'directorist_listings_loop' === ( $loop->native_id ?? null ) && $this->canonical->encode( $loop->scope ?? null ) === $this->canonical->encode( $node->scope ?? null ) && $this->canonical->encode( $this->new_dependency( $loop, $node->native_id, $version ) ) === $this->canonical->encode( $node ) ) {
				foreach ( $candidate->slot_coverage ?? array() as $coverage ) {
					if ( 'dependencies' === ( $coverage->slot ?? null ) && $this->canonical->encode( $coverage->scope ?? null ) === $this->canonical->encode( $node->scope ) && in_array( $node->id, $coverage->node_ids ?? array(), true ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/** A new utility may inherit only its allowed saved parent's exact query scope. */
	private function utility_context( object $node, array $source_nodes, array $edges ): bool {
		return null !== $this->utility_parent( $node, $source_nodes, $edges );
	}

	private function utility_parent( object $node, array $source_nodes, array $edges ): ?object {
		$parents = in_array( $node->native_id ?? null, self::CARD_FIELDS, true ) ? array( self::CARD_TEMPLATE ) : ( in_array( $node->native_id ?? null, self::SEARCH_UTILITIES, true ) ? array( 'directorist_listings_search', 'directorist_homepage_search' ) : array( 'directorist_listings_loop' ) );
		foreach ( $source_nodes as $parent ) {
			if ( 'directorist-elementor' !== ( $parent->provider_id ?? null ) || ! in_array( $parent->native_id ?? null, $parents, true ) || $this->canonical->encode( $parent->scope ?? null ) !== $this->canonical->encode( $node->scope ?? null ) ) {
				continue;
			}
			if ( self::CARD_TEMPLATE === ( $node->native_id ?? null ) ) {
				foreach ( $edges as $edge ) {
					if ( 'contains' === ( $edge->kind ?? null ) && $parent->id === ( $edge->source ?? null ) && self::CARD_TEMPLATE === ( $source_nodes[ $edge->target ?? '' ]->native_id ?? null ) ) {
						return null;
					}
				}
			}
			$contains = false;
			foreach ( $edges as $edge ) {
				if ( ( $edge->source ?? null ) !== $parent->id || ( $edge->target ?? null ) !== $node->id || null !== ( $edge->target_document_key ?? null ) ) {
					continue;
				}
				$contains = $contains || 'contains' === ( $edge->kind ?? null );
			}
			if ( $contains ) {
				return $parent;
			}
		}
		return null;
	}

	/** A draft may revise one visible plain-text control on a saved text node. */
	private function unchanged_or_plain_text_control( object $source, object $candidate ): bool {
		if ( $this->canonical->encode( $source ) === $this->canonical->encode( $candidate ) ) {
			return true;
		}
		$core = 'elementor/core' === ( $source->provider_id ?? null );
		$header = 'directorist-elementor' === ( $source->provider_id ?? null ) && 'directorist_listings_header' === ( $source->native_id ?? null ) && is_string( $source->scope->directory_id ?? null ) && in_array( $source->scope->view ?? null, array( 'grid', 'list', 'map' ), true );
		$key = $header ? 'listings_count_text' : ( 'heading' === ( $source->native_id ?? null ) ? 'title' : ( 'text-editor' === ( $source->native_id ?? null ) ? 'editor' : null ) );
		if ( null === $key || ( ! $core && ! $header ) || ! $source->attributes instanceof \stdClass || ! property_exists( $source->attributes, $key ) || ! $candidate->attributes instanceof \stdClass || ! is_string( $candidate->attributes->{$key} ?? null ) || '' === trim( $candidate->attributes->{$key} ) || strlen( $candidate->attributes->{$key} ) > 2048 || 1 !== preg_match( '//u', $candidate->attributes->{$key} ) || preg_match( '/[<>\x00-\x1f\x7f]/', $candidate->attributes->{$key} ) ) {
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
