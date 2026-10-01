<?php
/**
 * Bounded native Elementor page candidate compilation.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Generic.Formatting.MultipleStatementAlignment,WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase,Squiz.Commenting.FunctionComment,Squiz.Commenting.FunctionCommentThrowTag,Squiz.Commenting.VariableComment -- Native Elementor keys and bounded compiler helpers use compact declarations.

use DirectoristAIPro\Validation\ContractException;
use DirectoristAIPro\Validation\JsonCanonicalizer;
use DirectoristAIPro\Validation\JsonDecoder;
use DirectoristAIPro\Builder\BuilderDraftCandidateCompiler;

/** Pure compiler; no draft operation registers or writes through this class. */
final class ElementorDraftSerializer implements BuilderDraftCandidateCompiler {
	private const MAX_SOURCE_BYTES = 1048576;
	private const MAX_CANDIDATE_BYTES = 1048576;
	private const MAX_NODES = 80;
	private const MAX_DEPTH = 12;
	private const MAX_IMAGE_BYTES = 20971520;
	private const TEMPLATE_KINDS = array( 'template:single_listing', 'template:archive_listing', 'template:taxonomy_category', 'template:taxonomy_location', 'template:taxonomy_tag', 'template:author_listing', 'template:home_search' );
	private const CARD_FIELDS = array( 'directorist_listing_card_title', 'directorist_listing_card_thumbnail', 'directorist_listing_card_excerpt', 'directorist_listing_card_pricing', 'directorist_listing_card_address', 'directorist_listing_card_category', 'directorist_listing_card_location' );
	private JsonCanonicalizer $canonical;
	private array $media_dependencies = array();

	public function __construct() {
		$this->canonical = new JsonCanonicalizer();
	}

	public function builder(): string {
		return 'elementor';
	}

	/** Describe the existing compiler limits without granting a native operation. */
	public function authoring_contract(): object {
		return (object) array(
			'revision'             => 'elementor-draft-compiler-v5',
			'document_kinds'       => array_merge( array( 'page' ), self::TEMPLATE_KINDS ),
			'max_changes'          => 1,
			'operations'           => array( 'insert', 'set_control' ),
			'insert_parents'       => array(
				(object) array(
					'provider_id' => 'directorist-ai',
					'native_id'   => 'elementor-document',
				),
				(object) array(
					'provider_id' => 'elementor/core',
					'native_id'   => 'container',
				),
				(object) array(
					'provider_id' => 'directorist-elementor',
					'native_id'   => 'directorist_listings_loop',
				),
				(object) array(
					'provider_id' => 'directorist-elementor',
					'native_id'   => 'directorist_listings_search',
				),
				(object) array(
					'provider_id' => 'directorist-elementor',
					'native_id'   => 'directorist_homepage_search',
				),
				(object) array(
					'provider_id' => 'directorist-elementor',
					'native_id'   => 'directorist_listing_card_template',
				),
			),
			'position'             => 'within_saved_child_count',
			'max_insert_nodes'     => self::MAX_NODES,
			'max_insert_depth'     => self::MAX_DEPTH,
			'required_insert_root' => null,
			'text_controls'        => array(
				(object) array(
					'provider_id' => 'elementor/core',
					'native_id'   => 'heading',
					'path'        => 'title',
				),
				(object) array(
					'provider_id' => 'elementor/core',
					'native_id'   => 'text-editor',
					'path'        => 'editor',
				),
				(object) array(
					'provider_id' => 'directorist-elementor',
					'native_id'   => 'directorist_listings_header',
					'path'        => 'listings_count_text',
				),
			),
		);
	}

	public function compile( string $source_content, object $graph, array $normalized_changes ): object {
		return $this->serialize( $source_content, $graph, $normalized_changes );
	}

	/** Compile one bounded insertion or text refinement against an exact saved page bundle. */
	public function serialize( string $source_content, object $graph, array $changes ): object {
		$this->media_dependencies = array();
		$template_copy_coverage = in_array( $graph->document->native_kind ?? null, self::TEMPLATE_KINDS, true ) && 'partial' === ( $graph->consumer_coverage ?? null ) && array() === ( $graph->omissions ?? null );
		if ( strlen( $source_content ) > self::MAX_SOURCE_BYTES || ! isset( $graph->version->source_hash ) || ! is_string( $graph->version->source_hash ) || ! hash_equals( $graph->version->source_hash, hash( 'sha256', $source_content ) ) || null !== ( $graph->version->editor_epoch ?? null ) || 'elementor' !== ( $graph->document->builder ?? null ) || ! in_array( $graph->document->native_kind ?? null, array_merge( array( 'page' ), self::TEMPLATE_KINDS ), true ) || 'complete' !== ( $graph->completeness ?? null ) || ( 'complete' !== ( $graph->consumer_coverage ?? null ) && ! $template_copy_coverage ) ) {
			throw new ContractException( 'incomplete_graph', 'Elementor draft needs one complete saved native source.' );
		}
		( new JsonDecoder( 2097152, 40 ) )->check( $graph );
		( new JsonDecoder( 2097152, 40 ) )->check( $changes );
		$bundle = ( new JsonDecoder( self::MAX_SOURCE_BYTES, 40 ) )->decode( $source_content );
		$source_type = 'template:archive_listing' === $graph->document->native_kind || 'page' === $graph->document->native_kind ? 'page' : 'elementor_library';
		if ( ! $bundle instanceof \stdClass || ! is_int( $bundle->post_id ?? null ) || 1 > $bundle->post_id || ( $graph->document->native_id ?? null ) !== 'post:' . $bundle->post_id || $source_type !== ( $bundle->post_type ?? null ) || ( 'elementor_library' === $source_type && ! is_string( $bundle->template_type ?? null ) ) || ! is_string( $bundle->elementor_data ?? null ) ) {
			throw new ContractException( 'stale_version', 'Elementor saved source bundle differs from the selected graph.' );
		}
		$original = '' === $bundle->elementor_data ? array() : ( new JsonDecoder( self::MAX_SOURCE_BYTES, 48 ) )->decode( $bundle->elementor_data );
		if ( ! is_array( $original ) || ! $this->is_list( $original ) ) {
			throw new ContractException( 'native_invalid', 'Saved Elementor elements are not a list.' );
		}
		if ( 1 === count( $changes ) && $changes[0] instanceof \stdClass && 'set_control' === ( $changes[0]->op ?? null ) ) {
			return $this->serialize_text_control( $bundle, $original, $graph, $changes[0] );
		}
		if ( 1 !== count( $changes ) || ! $changes[0] instanceof \stdClass || 'insert' !== ( $changes[0]->op ?? null ) || ! is_int( $changes[0]->position ?? null ) || ! isset( $changes[0]->parent_id, $changes[0]->subtree, $changes[0]->scope ) || ! is_array( $changes[0]->subtree->nodes ?? null ) || ! is_array( $changes[0]->subtree->edges ?? null ) || count( $changes[0]->subtree->nodes ) < 1 || count( $changes[0]->subtree->nodes ) > self::MAX_NODES ) {
			throw new ContractException( 'unsupported_operation', 'Elementor draft accepts one bounded native insertion.' );
		}
		$change = $changes[0];
		$parent = null;
		foreach ( $graph->nodes ?? array() as $node ) {
			if ( ( $node->id ?? null ) === $change->parent_id ) {
				$parent = $node;
				break;
			}
		}
		$root = $parent instanceof \stdClass && 'directorist-ai' === ( $parent->provider_id ?? null ) && 'elementor-document' === ( $parent->native_id ?? null ) && array( 'document' ) === ( $parent->locator->slot_path ?? null );
		$container = $parent instanceof \stdClass && 'elementor/core' === ( $parent->provider_id ?? null ) && 'container' === ( $parent->native_id ?? null );
		$loop = $parent instanceof \stdClass && 'directorist-elementor' === ( $parent->provider_id ?? null ) && 'directorist_listings_loop' === ( $parent->native_id ?? null );
		$search = $parent instanceof \stdClass && 'directorist-elementor' === ( $parent->provider_id ?? null ) && in_array( $parent->native_id ?? null, array( 'directorist_listings_search', 'directorist_homepage_search' ), true );
		$card = $parent instanceof \stdClass && 'directorist-elementor' === ( $parent->provider_id ?? null ) && 'directorist_listing_card_template' === ( $parent->native_id ?? null );
		$new_loop = $root && 1 === count( $change->subtree->nodes ) && 'directorist-elementor' === ( $change->subtree->nodes[0]->provider_id ?? null ) && 'directorist_listings_loop' === ( $change->subtree->nodes[0]->native_id ?? null );
		$parent_scope_matches = $this->canonical->encode( $parent->scope ) === $this->canonical->encode( $change->scope );
		$first_view = $new_loop && 'page' === $graph->document->native_kind && $parent->scope->directory_id === ( $change->scope->directory_id ?? null ) && null === ( $parent->scope->view ?? null ) && in_array( $change->scope->view ?? null, array( 'grid', 'list', 'map' ), true ) && null === ( $change->scope->breakpoint_id ?? null ) && 'normal' === ( $change->scope->interaction ?? null );
		if ( ( ! $root && ! $container && ! $loop && ! $search && ! $card ) || null !== ( $parent->opaque_ref ?? null ) || ( ! $parent_scope_matches && ! $first_view ) ) {
			throw new ContractException( 'scope_conflict', 'Elementor draft insertion must target a saved document or supported native container.' );
		}
		// Native elements are objects. Copy the tree before editing a nested slot,
		// otherwise PHP's shallow array copy mutates the protected source objects.
		$candidate = json_decode( json_encode( $original, JSON_THROW_ON_ERROR ), false, 48, JSON_THROW_ON_ERROR );
		$slot =& $this->insertion_slot( $candidate, $parent );
		$card_element = null;
		$card_scopes = null;
		$card_scope_key = null;
		$card_original_raw = null;
		if ( $card ) {
			$card_element =& $this->card_native_element( $candidate, $parent );
			list( $card_scopes, $card_scope_key, $card_original_raw ) = $this->card_active_scope( $card_element, $parent );
		}
		if ( $change->position < 0 || $change->position > count( $slot ) ) {
			throw new ContractException( 'scope_conflict', 'Elementor insertion position is outside its saved parent.' );
		}
		$existing_children = array_values( array_filter( $graph->edges ?? array(), fn( object $edge ): bool => 'contains' === $edge->kind && $edge->source === $parent->id && null === ( $edge->target_document_key ?? null ) && ( ! $card || $this->canonical->encode( $edge->scope ) === $this->canonical->encode( $parent->scope ) ) ) );
		if ( count( $existing_children ) !== count( $slot ) ) {
			throw new ContractException( 'incomplete_graph', 'Elementor graph and native parent child count differ.' );
		}
		$used = array();
		$this->index_ids( $original, $used, 0 );
		$saved_id_count = count( $used );
		$nodes = array();
		foreach ( $change->subtree->nodes as $node ) {
			if ( ! $node instanceof \stdClass || ! is_string( $node->node_id ?? null ) || isset( $nodes[ $node->node_id ] ) || ! is_string( $node->provider_id ?? null ) || ! is_string( $node->native_id ?? null ) || ! $node->attributes instanceof \stdClass ) {
				throw new ContractException( 'invalid_input', 'Elementor draft node is invalid.' );
			}
			$nodes[ $node->node_id ] = $node;
		}
		$root_id = $change->subtree->root_node_id ?? null;
		if ( ! is_string( $root_id ) || ! isset( $nodes[ $root_id ] ) ) {
			throw new ContractException( 'invalid_input', 'Elementor draft root is unavailable.' );
		}
		if ( $loop && 'directorist_listing_card_template' === $nodes[ $root_id ]->native_id ) {
			foreach ( $slot as $existing ) {
				if ( 'directorist_listing_card_template' === ( $existing->elType ?? null ) ) {
					throw new ContractException( 'scope_conflict', 'Saved Listings Loop already has a card template.' );
				}
			}
		}
		$children = array();
		$parents = array();
		$query_context = false;
		foreach ( $change->subtree->edges as $edge ) {
			if ( $loop && 'context' === ( $edge->kind ?? null ) && ( $edge->source_id ?? null ) === $parent->id && ( $edge->target_id ?? null ) === $root_id && null === ( $edge->order ?? null ) && ! $query_context ) {
				$query_context = true;
				continue;
			}
			if ( ! $edge instanceof \stdClass || 'contains' !== ( $edge->kind ?? null ) || ! isset( $nodes[ $edge->source_id ?? '' ], $nodes[ $edge->target_id ?? '' ] ) || ! is_int( $edge->order ?? null ) || $edge->order < 0 || isset( $parents[ $edge->target_id ] ) || isset( $children[ $edge->source_id ][ $edge->order ] ) ) {
				throw new ContractException( 'unsupported_operation', 'Elementor core draft needs a strict containment tree.' );
			}
			$parents[ $edge->target_id ] = $edge->source_id;
			$children[ $edge->source_id ][ $edge->order ] = $edge->target_id;
		}
		if ( isset( $parents[ $root_id ] ) || count( $parents ) !== count( $nodes ) - 1 ) {
			throw new ContractException( 'incomplete_graph', 'Elementor candidate is disconnected or cyclic.' );
		}
		if ( ( $loop || $search ) && ( 1 !== count( $nodes ) || $query_context || 'directorist-elementor' !== $nodes[ $root_id ]->provider_id || ! in_array( $nodes[ $root_id ]->native_id, $loop ? array( 'directorist_listing_card_template', 'directorist_listings_header', 'directorist_listings_filters', 'directorist_listings_pagination' ) : array( 'directorist_search_directory_types', 'directorist_search_submit_button', 'directorist_search_more_filters_button' ), true ) ) ) {
			throw new ContractException( 'scope_conflict', 'Directorist insertion needs one native widget whose context is derived from its saved parent.' );
		}
		if ( $card && ( 1 !== count( $nodes ) || $query_context || 'directorist-elementor' !== $nodes[ $root_id ]->provider_id || ! in_array( $nodes[ $root_id ]->native_id, self::CARD_FIELDS, true ) ) ) {
			throw new ContractException( 'scope_conflict', 'Card insertion needs one preset field in the exact saved active card scope.' );
		}
		if ( ! $loop && ! $search && ! $card && ! $first_view && ( $query_context || array_filter( $nodes, static fn( object $node ): bool => 'directorist-elementor' === $node->provider_id ) ) ) {
			throw new ContractException( 'scope_conflict', 'Directorist widgets need a supported saved composition parent.' );
		}
		if ( $first_view && ( $change->subtree->edges || array_filter( $graph->nodes, static fn( object $node ): bool => 'directorist-elementor' === $node->provider_id && in_array( $node->native_id, array( 'directorist_listings_loop', 'directorist_homepage_search_loop' ), true ) ) ) ) {
			throw new ContractException( 'scope_conflict', 'First directory view needs one new loop and no saved loop.' );
		}
		$visited = array();
		$inserted = $this->element( $root_id, $nodes, $children, $used, $visited, $graph->version->source_hash, $change->scope, 0 );
		if ( count( $used ) - $saved_id_count > self::MAX_NODES ) {
			throw new ContractException( 'needs_expansion', 'Native loop defaults exceed the draft node bound.' );
		}
		if ( count( $visited ) !== count( $nodes ) ) {
			throw new ContractException( 'incomplete_graph', 'Elementor candidate has unreachable nodes.' );
		}
		array_splice( $slot, $change->position, 0, array( $inserted ) );
		if ( $card ) {
			array_splice( $card_scopes->{$card_scope_key}->elements, $change->position, 0, array( json_decode( wp_json_encode( $inserted ), false, 48, JSON_THROW_ON_ERROR ) ) );
			$card_element->settings->scoped_templates = is_string( $card_original_raw ) ? wp_json_encode( $card_scopes ) : $card_scopes;
		}
		unset( $slot );
		$document = \Elementor\Plugin::instance()->documents->get( $bundle->post_id );
		if ( ! $document instanceof \Elementor\Core\Base\Document || ! $document->is_editable_by_current_user() ) {
			throw new ContractException( 'unauthorized', 'Elementor native source document is unavailable.' );
		}
		try {
			$normalized = $this->normalize_candidate( $document, $this->native_array( $candidate ) );
		} catch ( \Throwable $error ) {
			throw new ContractException( 'native_invalid', 'Elementor rejected the candidate hierarchy during normalization.' );
		}
		$content = wp_json_encode( $normalized );
		if ( ! is_string( $content ) || strlen( $content ) > self::MAX_CANDIDATE_BYTES ) {
			throw new ContractException( 'needs_expansion', 'Elementor candidate exceeds the saved data bound.' );
		}
		$reopened = ( new JsonDecoder( self::MAX_CANDIDATE_BYTES, 48 ) )->decode( $content );
		if ( ! is_array( $reopened ) || ! $this->is_list( $reopened ) ) {
			throw new ContractException( 'native_invalid', 'Elementor normalization changed the document tree.' );
		}
		$reopened_slot =& $this->insertion_slot( $reopened, $parent );
		if ( ! isset( $reopened_slot[ $change->position ] ) || ! $this->same_inserted( $inserted, $reopened_slot[ $change->position ] ) ) {
			throw new ContractException( 'native_invalid', 'Elementor normalization removed or changed an intended inserted component.' );
		}
		if ( $card ) {
			$reopened_card =& $this->card_native_element( $reopened, $parent );
			list( $reopened_scopes, $reopened_key ) = $this->card_active_scope( $reopened_card, $parent );
			if ( $reopened_key !== $card_scope_key || ! isset( $reopened_scopes->{$reopened_key}->elements[ $change->position ] ) || ! $this->same_inserted( $inserted, $reopened_scopes->{$reopened_key}->elements[ $change->position ] ) ) {
				throw new ContractException( 'native_invalid', 'Elementor changed the active card scope copy.' );
			}
			array_splice( $reopened_scopes->{$reopened_key}->elements, $change->position, 1 );
			$source_card =& $this->card_native_element( $original, $parent );
			list( $source_scopes ) = $this->card_active_scope( $source_card, $parent );
			if ( $this->canonical->encode( $source_scopes ) !== $this->canonical->encode( $reopened_scopes ) ) {
				throw new ContractException( 'native_invalid', 'Elementor changed a protected card scope.' );
			}
			$reopened_card->settings->scoped_templates = $card_original_raw;
		}
		array_splice( $reopened_slot, $change->position, 1 );
		unset( $reopened_slot );
		if ( $this->canonical->encode( $reopened ) !== $this->canonical->encode( $original ) ) {
			throw new ContractException( 'native_invalid', 'Elementor normalization changed a protected source element.' );
		}
		return (object) array(
			'content'             => $content,
			'content_hash'        => hash( 'sha256', $content ),
			'block_count'         => count( $used ) - $saved_id_count,
			'root_name'           => $nodes[ $root_id ]->native_id,
			'dependency_revision' => $this->media_dependencies ? hash( 'sha256', $this->canonical->encode( $this->media_dependencies ) ) : null,
		);
	}

	/** Create a separate draft after changing one exact saved Heading or Text Editor control. */
	private function serialize_text_control( object $bundle, array $original, object $graph, object $change ): object {
		$key = $change->control_path ?? null;
		if ( ! in_array( $key, array( 'title', 'editor', 'listings_count_text' ), true ) || ! is_string( $change->target_id ?? null ) || ! is_string( $change->value ?? null ) || '' === trim( $change->value ) || strlen( $change->value ) > 2048 || 1 !== preg_match( '//u', $change->value ) || preg_match( '/[<>\x00-\x1f\x7f]/', $change->value ) ) {
			throw new ContractException( 'unsupported_operation', 'Elementor text refinement needs one bounded plain-text control.' );
		}
		$target = null;
		foreach ( $graph->nodes ?? array() as $node ) {
			if ( ( $node->id ?? null ) === $change->target_id ) {
				$target = $node;
				break;
			}
		}
		$core_text = 'elementor/core' === ( $target->provider_id ?? null ) && ( 'title' === $key ? 'heading' : 'text-editor' ) === ( $target->native_id ?? null ) && in_array( $key, array( 'title', 'editor' ), true );
		$loop_text = 'listings_count_text' === $key && 'directorist-elementor' === ( $target->provider_id ?? null ) && 'directorist_listings_header' === ( $target->native_id ?? null ) && is_string( $target->scope->directory_id ?? null ) && in_array( $target->scope->view ?? null, array( 'grid', 'list', 'map' ), true );
		if ( ! $target instanceof \stdClass || ( ! $core_text && ! $loop_text ) || null !== ( $target->opaque_ref ?? null ) || $this->canonical->encode( $target->scope ) !== $this->canonical->encode( $change->scope ?? null ) ) {
			throw new ContractException( 'scope_conflict', 'Elementor refinement target is not an exact saved core text node.' );
		}
		$candidate = json_decode( json_encode( $original, JSON_THROW_ON_ERROR ), false, 48, JSON_THROW_ON_ERROR );
		$element =& $this->saved_element( $candidate, $target );
		$settings = $element->settings ?? null;
		if ( ! $settings instanceof \stdClass ) {
			throw new ContractException( 'native_invalid', 'Elementor saved text settings are unavailable.' );
		}
		$had_value = property_exists( $settings, $key );
		$before = $had_value ? $settings->{$key} : null;
		if ( ! is_scalar( $before ) && null !== $before ) {
			throw new ContractException( 'scope_conflict', 'Elementor saved text control is not a scalar native value.' );
		}
		if ( $this->canonical->encode( $before ) !== $this->canonical->encode( $change->before ?? null ) || $before === $change->value ) {
			throw new ContractException( 'stale_version', 'Elementor saved text control differs from the reviewed before value.' );
		}
		$settings->{$key} = $change->value;
		$document = \Elementor\Plugin::instance()->documents->get( $bundle->post_id );
		if ( ! $document instanceof \Elementor\Core\Base\Document || ! $document->is_editable_by_current_user() ) {
			throw new ContractException( 'unauthorized', 'Elementor native source document is unavailable.' );
		}
		try {
			$normalized = $this->normalize_candidate( $document, $this->native_array( $candidate ) );
		} catch ( \Throwable $error ) {
			throw new ContractException( 'native_invalid', 'Elementor rejected the text refinement during normalization.' );
		}
		$content = wp_json_encode( $normalized );
		if ( ! is_string( $content ) || strlen( $content ) > self::MAX_CANDIDATE_BYTES ) {
			throw new ContractException( 'needs_expansion', 'Elementor text refinement exceeds the saved data bound.' );
		}
		$reopened = ( new JsonDecoder( self::MAX_CANDIDATE_BYTES, 48 ) )->decode( $content );
		if ( ! is_array( $reopened ) || ! $this->is_list( $reopened ) ) {
			throw new ContractException( 'native_invalid', 'Elementor normalization changed the document tree.' );
		}
		$reopened_element =& $this->saved_element( $reopened, $target );
		if ( ( $reopened_element->settings->{$key} ?? null ) !== $change->value ) {
			throw new ContractException( 'native_invalid', 'Elementor normalization discarded the reviewed text value.' );
		}
		if ( $had_value ) {
			$reopened_element->settings->{$key} = $before;
		} else {
			unset( $reopened_element->settings->{$key} );
		}
		unset( $reopened_element, $element );
		if ( $this->canonical->encode( $reopened ) !== $this->canonical->encode( $original ) ) {
			throw new ContractException( 'native_invalid', 'Elementor normalization changed a protected source element.' );
		}
		return (object) array(
			'content'             => $content,
			'content_hash'        => hash( 'sha256', $content ),
			'block_count'         => 1,
			'root_name'           => $target->native_id,
			'dependency_revision' => null,
		);
	}

	/** Normalize a proposed tree without invoking the document load filter on its protected source. */
	private function normalize_candidate( \Elementor\Core\Base\Document $document, array $candidate ): array {
		$plugin = \Elementor\Plugin::instance();
		$plugin->documents->switch_to_document( $document );
		try {
			$normalized = array();
			foreach ( $candidate as $element_data ) {
				if ( ! is_array( $element_data ) ) {
					throw new \UnexpectedValueException( 'Elementor candidate contains a non-array element.' );
				}
				$element = $plugin->elements_manager->create_element_instance( $element_data );
				if ( $element ) {
					$normalized[] = $element->get_raw_data( false );
				}
			}
			return $normalized;
		} finally {
			$plugin->documents->restore_document();
		}
	}

	/** Resolve an ordinary saved element by its exact graph path and native ID. */
	private function &saved_element( array &$tree, object $target ): object {
		$path = $target->locator->slot_path ?? null;
		if ( ! is_array( $path ) || count( $path ) < 2 || count( $path ) > 25 || 'document' !== $path[0] || 0 !== count( $path ) % 2 || ! is_string( $target->locator->native_id ?? null ) ) {
			throw new ContractException( 'scope_conflict', 'Elementor text target is outside the ordinary saved tree.' );
		}
		$slot =& $tree;
		$path_count = count( $path );
		for ( $offset = 1; $offset < $path_count; $offset += 2 ) {
			$step = $path[ $offset ];
			if ( ! is_string( $step ) || ! preg_match( '/^i(0|[1-9][0-9]*)$/D', $step ) || ( $offset > 1 && 'elements' !== $path[ $offset - 1 ] ) ) {
				throw new ContractException( 'scope_conflict', 'Elementor text path is not an ordinary element path.' );
			}
			$index = (int) substr( $step, 1 );
			if ( ! isset( $slot[ $index ] ) || ! $slot[ $index ] instanceof \stdClass || ! is_array( $slot[ $index ]->elements ?? null ) ) {
				throw new ContractException( 'stale_version', 'Saved Elementor text path no longer exists.' );
			}
			$element =& $slot[ $index ];
			if ( count( $path ) - 1 === $offset ) {
				if ( ( $element->id ?? null ) !== $target->locator->native_id || $target->native_id !== ( $element->widgetType ?? null ) || 'widget' !== ( $element->elType ?? null ) ) {
					throw new ContractException( 'scope_conflict', 'Elementor saved text identity differs from its graph locator.' );
				}
				return $element;
			}
			$slot =& $element->elements;
		}
		throw new ContractException( 'scope_conflict', 'Elementor text path is incomplete.' );
	}

	/** Resolve an ordinary saved card; its active scoped copy is checked separately. */
	private function &card_native_element( array &$tree, object $selected_parent ): object {
		$path = $selected_parent->locator->slot_path ?? null;
		if ( ! is_array( $path ) || count( $path ) < 2 || count( $path ) > 25 || 'document' !== $path[0] || 0 !== count( $path ) % 2 ) {
			throw new ContractException( 'scope_conflict', 'Card locator is outside the ordinary saved tree.' );
		}
		$slot =& $tree;
		$path_count = count( $path );
		for ( $offset = 1; $offset < $path_count; $offset += 2 ) {
			if ( ! preg_match( '/^i(0|[1-9][0-9]*)$/D', (string) $path[ $offset ] ) || ( $offset > 1 && 'elements' !== $path[ $offset - 1 ] ) ) {
				throw new ContractException( 'scope_conflict', 'Card locator is not an ordinary element path.' );
			}
			$index = (int) substr( $path[ $offset ], 1 );
			if ( ! isset( $slot[ $index ] ) || ! $slot[ $index ] instanceof \stdClass || ! is_array( $slot[ $index ]->elements ?? null ) ) {
				throw new ContractException( 'stale_version', 'Saved card path no longer exists.' );
			}
			$element =& $slot[ $index ];
			if ( count( $path ) - 1 === $offset ) {
				if ( 'directorist_listing_card_template' !== ( $element->elType ?? null ) || ( $element->id ?? null ) !== ( $selected_parent->locator->native_id ?? null ) ) {
					throw new ContractException( 'scope_conflict', 'Saved card identity differs from the graph locator.' );
				}
				return $element;
			}
			$slot =& $element->elements;
		}
		throw new ContractException( 'scope_conflict', 'Saved card path is incomplete.' );
	}

	/** Decode the active card copy while preserving the raw representation. */
	private function card_active_scope( object $card, object $parent ): array {
		$settings = $card->settings ?? null;
		$scope = $parent->scope ?? null;
		$key = $settings instanceof \stdClass ? ( $settings->active_template_key ?? null ) : null;
		if ( ! $scope instanceof \stdClass || ! is_string( $scope->directory_id ?? null ) || ! in_array( $scope->view ?? null, array( 'grid', 'list', 'map' ), true ) || ! is_string( $key ) || $key !== 'dir-' . $scope->directory_id . '-' . $scope->view ) {
			throw new ContractException( 'scope_conflict', 'Card active key differs from the selected directory and view.' );
		}
		$raw = $settings->scoped_templates ?? null;
		$scopes = is_string( $raw ) ? ( new JsonDecoder( self::MAX_SOURCE_BYTES, 48 ) )->decode( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) ) : $raw;
		if ( ! $scopes instanceof \stdClass || ! isset( $scopes->{$key} ) || ! $scopes->{$key} instanceof \stdClass || ! is_array( $scopes->{$key}->elements ?? null ) || ( isset( $scopes->{$key}->directory_type_id ) && (string) $scopes->{$key}->directory_type_id !== $scope->directory_id ) || ( isset( $scopes->{$key}->view_type ) && $scopes->{$key}->view_type !== $scope->view ) || ! ( new NativeElementorActiveScopeComparator() )->equivalent( $card->elements, $scopes->{$key}->elements ) ) {
			throw new ContractException( 'scope_conflict', 'Card visible children and active scope copy differ.' );
		}
		return array( $scopes, $key, $raw );
	}

	/** Resolve only an ordinary saved container path; hidden scopes stay unavailable. */
	private function &insertion_slot( array &$tree, object $selected_parent ): array {
		$path = $selected_parent->locator->slot_path ?? null;
		if ( array( 'document' ) === $path && 'directorist-ai' === ( $selected_parent->provider_id ?? null ) && 'elementor-document' === ( $selected_parent->native_id ?? null ) ) {
			return $tree;
		}
		if ( ! is_array( $path ) || count( $path ) < 2 || count( $path ) > 25 || 'document' !== $path[0] || 0 !== count( $path ) % 2 || ! is_string( $selected_parent->locator->native_id ?? null ) ) {
			throw new ContractException( 'scope_conflict', 'Elementor Container locator is outside the saved page tree.' );
		}
		$slot =& $tree;
		$path_count = count( $path );
		for ( $offset = 1; $offset < $path_count; $offset += 2 ) {
			$step = $path[ $offset ];
			if ( ! is_string( $step ) || ! preg_match( '/^i(0|[1-9][0-9]*)$/D', $step ) || ( $offset > 1 && 'elements' !== $path[ $offset - 1 ] ) ) {
				throw new ContractException( 'scope_conflict', 'Elementor Container path is not an ordinary element path.' );
			}
			$index = (int) substr( $step, 1 );
			if ( ! isset( $slot[ $index ] ) || ! $slot[ $index ] instanceof \stdClass || ! is_array( $slot[ $index ]->elements ?? null ) ) {
				throw new ContractException( 'stale_version', 'Saved Elementor Container path no longer exists.' );
			}
			$element =& $slot[ $index ];
			if ( count( $path ) - 1 === $offset ) {
				if ( ! in_array( $element->elType ?? null, array( 'container', 'directorist_listings_loop', 'directorist_listings_search', 'directorist_homepage_search', 'directorist_listing_card_template' ), true ) || ( $element->elType ?? null ) !== $selected_parent->native_id || ( $element->id ?? null ) !== $selected_parent->locator->native_id ) {
					throw new ContractException( 'scope_conflict', 'Elementor insertion parent differs from the selected native container.' );
				}
				$children =& $element->elements;
				return $children;
			}
			$slot =& $element->elements;
		}
		throw new ContractException( 'scope_conflict', 'Elementor Container path is incomplete.' );
	}

	private function element( string $id, array $nodes, array $children, array &$used, array &$visited, string $source_hash, object $scope, int $depth ): array {
		if ( $depth > self::MAX_DEPTH || isset( $visited[ $id ] ) ) {
			throw new ContractException( 'incomplete_graph', 'Elementor draft hierarchy is cyclic or too deep.' );
		}
		$visited[ $id ] = true;
		$node = $nodes[ $id ];
		$native = $node->native_id;
		$card_template = 'directorist-elementor' === $node->provider_id && 'directorist_listing_card_template' === $native;
		$loop_template = 'directorist-elementor' === $node->provider_id && 'directorist_listings_loop' === $native;
		$utility = 'directorist-elementor' === $node->provider_id && in_array( $native, array_merge( array( 'directorist_listings_header', 'directorist_listings_filters', 'directorist_listings_pagination', 'directorist_search_directory_types', 'directorist_search_submit_button', 'directorist_search_more_filters_button' ), self::CARD_FIELDS ), true );
		if ( ! $utility && ! $card_template && ! $loop_template && ( 'elementor/core' !== $node->provider_id || ! in_array( $native, array( 'container', 'heading', 'text-editor', 'image' ), true ) ) ) {
			throw new ContractException( 'unsupported_operation', 'Elementor candidate component is outside the native core draft subset.' );
		}
		$this->assert_native_component( $native, $utility || $card_template || $loop_template );
		$attributes = get_object_vars( $node->attributes );
		if ( $utility || $card_template || $loop_template || 'container' === $native ) {
			if ( $attributes ) {
				throw new ContractException( 'unsupported_operation', 'Native Container and loop utility candidates accept no model controls yet.' );
			}
			$settings = array();
		} elseif ( 'image' === $native ) {
			if ( array( 'attachment_id' ) !== array_keys( $attributes ) || ! is_int( $attributes['attachment_id'] ) || 1 > $attributes['attachment_id'] ) {
				throw new ContractException( 'invalid_input', 'Elementor Image candidate needs one WordPress attachment ID.' );
			}
			$attachment = get_post( $attributes['attachment_id'] );
			$url = wp_get_attachment_url( $attributes['attachment_id'] );
			if ( ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type || ! str_starts_with( (string) get_post_mime_type( $attachment ), 'image/' ) || ! current_user_can( 'read_post', $attachment->ID ) || ! is_string( $url ) || ! preg_match( '#^https?://#i', $url ) ) {
				throw new ContractException( 'unsupported_dependency', 'Elementor Image attachment is unavailable or is not an image.' );
			}
			$this->media_dependencies[ $attachment->ID ] = $this->media_fingerprint( $attachment, $url );
			$settings = array(
				'image' => (object) array(
					'id'  => $attachment->ID,
					'url' => $url,
				),
			);
		} else {
			$key = 'heading' === $native ? 'title' : 'editor';
			if ( array( $key ) !== array_keys( $attributes ) || ! is_string( $attributes[ $key ] ) || '' === trim( $attributes[ $key ] ) || strlen( $attributes[ $key ] ) > 2048 || 1 !== preg_match( '//u', $attributes[ $key ] ) || preg_match( '/[<>\x00-\x1f\x7f]/', $attributes[ $key ] ) ) {
				throw new ContractException( 'invalid_input', 'Elementor text candidate must be bounded plain text.' );
			}
			$settings = array( $key => $attributes[ $key ] );
		}
		$native_id = substr( hash( 'sha256', $source_hash . '|' . $id ), 0, 8 );
		if ( isset( $used[ $native_id ] ) ) {
			throw new ContractException( 'scope_conflict', 'Elementor candidate native identity conflicts with the saved source.' );
		}
		$used[ $native_id ] = true;
		$ordered = $children[ $id ] ?? array();
		ksort( $ordered, SORT_NUMERIC );
		if ( $ordered && array_keys( $ordered ) !== range( 0, count( $ordered ) - 1 ) ) {
			throw new ContractException( 'scope_conflict', 'Elementor child order is incomplete.' );
		}
		if ( 'container' !== $native && ! $loop_template && $ordered ) {
			throw new ContractException( 'scope_conflict', 'Elementor widgets cannot own children.' );
		}
		$elements = array();
		foreach ( $ordered as $child ) {
			$elements[] = $this->element( $child, $nodes, $children, $used, $visited, $source_hash, $scope, $depth + 1 );
		}
		if ( $card_template ) {
			if ( ! is_string( $scope->directory_id ?? null ) || ! preg_match( '/^[1-9][0-9]*$/D', $scope->directory_id ) || ! in_array( $scope->view ?? null, array( 'grid', 'list', 'map' ), true ) ) {
				throw new ContractException( 'scope_conflict', 'New listing card needs an exact saved directory and view scope.' );
			}
			$elements = $this->native_card_children( $id, $source_hash, $used );
			$key = 'dir-' . $scope->directory_id . '-' . $scope->view;
			$scopes = array( $key => array( 'directory_type_id' => (int) $scope->directory_id, 'view_type' => $scope->view, 'settings' => array(), 'elements' => $elements ) );
			$settings = array( 'active_template_key' => $key, 'scoped_templates' => wp_json_encode( $scopes ), 'link' => array(), 'background_background' => '' );
		}
		if ( $loop_template ) {
			if ( ! is_string( $scope->directory_id ?? null ) || ! preg_match( '/^[1-9][0-9]*$/D', $scope->directory_id ) || ! in_array( $scope->view ?? null, array( 'grid', 'list', 'map' ), true ) || $ordered ) {
				throw new ContractException( 'scope_conflict', 'New Listings Loop needs one exact directory and view.' );
			}
			$elements = $this->native_loop_children( $id, $source_hash, $scope, $used );
			$settings = array( 'active_directory_type_id' => $scope->directory_id, 'active_view_type' => $scope->view, 'link' => array(), 'background_background' => '' );
		}
		$result = array(
			'id'       => $native_id,
			'elType'   => ( $card_template || $loop_template ) ? $native : ( 'container' === $native ? 'container' : 'widget' ),
			'settings' => $settings,
			'elements' => $elements,
			'isInner'  => $card_template || $loop_template,
		);
		if ( 'container' !== $native && ! $card_template && ! $loop_template ) {
			$result['widgetType'] = $native;
		}
		return $result;
	}

	private function index_ids( array $elements, array &$seen, int $depth ): void {
		if ( $depth > 40 ) {
			throw new ContractException( 'needs_expansion', 'Elementor saved IDs exceed their nesting bound.' );
		}
		foreach ( $elements as $element ) {
			if ( ! $element instanceof \stdClass || ! is_string( $element->id ?? null ) || isset( $seen[ $element->id ] ) ) {
				throw new ContractException( 'native_invalid', 'Elementor saved identity is ambiguous.' );
			}
			$seen[ $element->id ] = true;
			$settings = $element->settings ?? null;
			if ( 'directorist_listing_card_template' === ( $element->elType ?? null ) && $settings instanceof \stdClass && isset( $settings->scoped_templates ) ) {
				$scopes = $settings->scoped_templates;
				if ( is_string( $scopes ) ) {
					$scopes = ( new JsonDecoder( self::MAX_SOURCE_BYTES, 48 ) )->decode( html_entity_decode( $scopes, ENT_QUOTES, 'UTF-8' ) );
				}
				if ( ! $scopes instanceof \stdClass ) {
					throw new ContractException( 'native_invalid', 'Elementor saved card scopes are invalid.' );
				}
				foreach ( get_object_vars( $scopes ) as $key => $scope ) {
					if ( ( $settings->active_template_key ?? null ) !== $key && $scope instanceof \stdClass && is_array( $scope->elements ?? null ) ) {
						$this->index_ids( $scope->elements, $seen, $depth + 1 );
					}
				}
			}
			$this->index_ids( is_array( $element->elements ?? null ) ? $element->elements : array(), $seen, $depth + 1 );
		}
	}

	private function native_array( array $value ): array {
		try {
			return json_decode( wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION ), true, 48, JSON_THROW_ON_ERROR );
		} catch ( \Throwable $error ) {
			throw new ContractException( 'native_invalid', 'Elementor candidate cannot be encoded as native data.' );
		}
	}

	/** Bind approved image content, metadata and resolved URL to the draft review. */
	private function media_fingerprint( \WP_Post $attachment, string $url ): string {
		$file = realpath( (string) get_attached_file( $attachment->ID ) );
		$uploads = wp_upload_dir();
		$base = realpath( (string) ( $uploads['basedir'] ?? '' ) );
		if ( ! is_string( $file ) || ! is_string( $base ) || ! str_starts_with( $file, $base . DIRECTORY_SEPARATOR ) || ! is_file( $file ) || ! is_readable( $file ) || self::MAX_IMAGE_BYTES < filesize( $file ) ) {
			throw new ContractException( 'unsupported_dependency', 'Elementor Image needs a bounded local WordPress media file.' );
		}
		$bytes = hash_file( 'sha256', $file );
		if ( ! is_string( $bytes ) ) {
			throw new ContractException( 'unsupported_dependency', 'Elementor Image bytes could not be verified.' );
		}
		return hash(
			'sha256',
			$this->canonical->encode(
				(object) array(
					'id'       => $attachment->ID,
					'mime'     => $attachment->post_mime_type,
					'modified' => $attachment->post_modified_gmt,
					'url'      => $url,
					'file'     => $bytes,
					'metadata' => get_post_meta( $attachment->ID, '_wp_attachment_metadata', true ),
				)
			)
		);
	}

	/** Resolve the installed manager at execution time, after Elementor init. */
	private function assert_native_component( string $native, bool $utility = false ): void {
		$plugin = \Elementor\Plugin::instance();
		$definition = in_array( $native, array( 'container', 'directorist_listing_card_template', 'directorist_listings_loop', 'directorist_listings_search' ), true ) ? $plugin->elements_manager->get_element_types( $native ) : $plugin->widgets_manager->get_widget_types( $native );
		if ( ! is_object( $definition ) || ! method_exists( $definition, 'get_name' ) || $native !== $definition->get_name() || ! method_exists( $definition, 'get_controls' ) ) {
			throw new ContractException( 'unsupported_dependency', 'Elementor core component is absent from its native manager.' );
		}
		if ( 'container' !== $native && ! $utility ) {
			$controls = $definition->get_controls();
			$key = 'heading' === $native ? 'title' : ( 'text-editor' === $native ? 'editor' : 'image' );
			if ( ! is_array( $controls ) || ! isset( $controls[ $key ] ) ) {
				throw new ContractException( 'unsupported_dependency', 'Elementor core text control is unavailable.' );
			}
		}
	}

	/** Hydrate the two fields from the installed Card Template definition. */
	private function native_card_children( string $candidate_id, string $source_hash, array &$used ): array {
		$definition = \Elementor\Plugin::instance()->elements_manager->get_element_types( 'directorist_listing_card_template' );
		$config = is_object( $definition ) && method_exists( $definition, 'get_config' ) ? $definition->get_config() : null;
		$defaults = is_array( $config ) ? ( $config['default_children'] ?? null ) : null;
		if ( ! is_array( $defaults ) || 2 !== count( $defaults ) ) {
			throw new ContractException( 'unsupported_dependency', 'Installed Card Template defaults are unavailable.' );
		}
		$children = array();
		foreach ( $defaults as $index => $child ) {
			$expected = 0 === $index ? 'directorist_listing_card_thumbnail' : 'directorist_listing_card_title';
			if ( ! is_array( $child ) || 'widget' !== ( $child['elType'] ?? null ) || $expected !== ( $child['widgetType'] ?? null ) || ! is_array( $child['settings'] ?? null ) || ! empty( $child['elements'] ?? null ) || isset( $child['id'] ) ) {
				throw new ContractException( 'unsupported_dependency', 'Installed Card Template default fields changed.' );
			}
			$this->assert_native_component( $expected, true );
			$id = substr( hash( 'sha256', $source_hash . '|' . $candidate_id . '|card-default|' . $index ), 0, 8 );
			if ( isset( $used[ $id ] ) ) {
				throw new ContractException( 'scope_conflict', 'Card default field identity conflicts with the saved source.' );
			}
			$used[ $id ] = true;
			$children[] = array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $expected, 'settings' => $child['settings'], 'elements' => array(), 'isInner' => false );
		}
		return $children;
	}

	/** Hydrate the installed loop skeleton with the selected directory's search fields. */
	private function native_loop_children( string $candidate_id, string $source_hash, object $scope, array &$used ): array {
		$plugin = \Elementor\Plugin::instance();
		$definition = $plugin->elements_manager->get_element_types( 'directorist_listings_loop' );
		$config = is_object( $definition ) && method_exists( $definition, 'get_config' ) ? $definition->get_config() : null;
		$defaults = is_array( $config ) ? ( $config['default_children'] ?? null ) : null;
		$types = array( 'directorist_search_directory_types', 'directorist_listings_search', 'directorist_listings_header', 'directorist_listing_card_template', 'directorist_listings_pagination' );
		if ( ! is_array( $defaults ) || 5 !== count( $defaults ) ) {
			throw new ContractException( 'unsupported_dependency', 'Installed Listings Loop defaults changed.' );
		}
		$directory_id = (int) $scope->directory_id;
		$search_defaults = \DirectoristElementor\ElementorV4\Render\SearchFormRenderService::get_instance()->get_default_search_child_elements( $directory_id );
		if ( ! is_array( $search_defaults ) || count( $search_defaults ) > 60 ) {
			throw new ContractException( 'needs_expansion', 'Selected directory search exceeds the bounded native loop.' );
		}
		$children = array();
		foreach ( $types as $index => $expected ) {
			$child = $defaults[ $index ];
			if ( ! is_array( $child ) || $expected !== ( ( $child['elType'] ?? null ) === 'widget' ? ( $child['widgetType'] ?? null ) : ( $child['elType'] ?? null ) ) || ! is_array( $child['settings'] ?? null ) || isset( $child['id'] ) ) {
				throw new ContractException( 'unsupported_dependency', 'Installed Listings Loop child order changed.' );
			}
			$this->assert_native_component( $expected, true );
			$id = $this->default_id( $source_hash, $candidate_id . '|loop|' . $index, $used );
			$settings = $child['settings'];
			if ( 'widget' !== $child['elType'] ) {
				$settings['link'] = array();
				$settings['background_background'] = '';
			}
			$elements = array();
			if ( 'directorist_listing_card_template' === $expected ) {
				$elements = $this->native_card_children( $candidate_id . '|loop-card', $source_hash, $used );
				$key = 'dir-' . $scope->directory_id . '-' . $scope->view;
				$scopes = array( $key => array( 'directory_type_id' => $directory_id, 'view_type' => $scope->view, 'settings' => array(), 'elements' => $elements ) );
				$settings['active_template_key'] = $key;
				$settings['scoped_templates'] = wp_json_encode( $scopes );
			} elseif ( 'directorist_listings_search' === $expected ) {
				$settings['directory_type_id'] = $directory_id;
				foreach ( $search_defaults as $field_index => $field ) {
					if ( ! is_array( $field ) || 'widget' !== ( $field['elType'] ?? null ) || ! is_string( $field['widgetType'] ?? null ) || ! is_array( $field['settings'] ?? null ) || ! empty( $field['elements'] ?? null ) || isset( $field['id'] ) ) {
						throw new ContractException( 'unsupported_dependency', 'Selected directory search field default changed.' );
					}
					$this->assert_native_component( $field['widgetType'], true );
					$elements[] = array( 'id' => $this->default_id( $source_hash, $candidate_id . '|search|' . $field_index, $used ), 'elType' => 'widget', 'widgetType' => $field['widgetType'], 'settings' => $field['settings'], 'elements' => array(), 'isInner' => false );
				}
			} elseif ( ! empty( $child['elements'] ?? null ) ) {
				throw new ContractException( 'unsupported_dependency', 'Installed Listings Loop utility has unexpected children.' );
			}
			$native = array( 'id' => $id, 'elType' => 'widget' === $child['elType'] ? 'widget' : $expected, 'settings' => $settings, 'elements' => $elements, 'isInner' => 'directorist_listing_card_template' === $expected );
			if ( 'widget' === $child['elType'] ) {
				$native['widgetType'] = $expected;
			}
			$children[] = $native;
		}
		return $children;
	}

	private function default_id( string $source_hash, string $seed, array &$used ): string {
		$id = substr( hash( 'sha256', $source_hash . '|' . $seed ), 0, 8 );
		if ( isset( $used[ $id ] ) ) {
			throw new ContractException( 'scope_conflict', 'Native default identity conflicts with the saved source.' );
		}
		$used[ $id ] = true;
		return $id;
	}

	/** Native defaults may be added, but intended identities, controls and children must survive. */
	private function same_inserted( array $expected, object $actual ): bool {
		$settings = $actual->settings ?? null;
		if ( ( $actual->id ?? null ) !== $expected['id'] || ( $actual->elType ?? null ) !== $expected['elType'] || ( $actual->widgetType ?? null ) !== ( $expected['widgetType'] ?? null ) || ( ! $settings instanceof \stdClass && array() !== $settings ) || ! is_array( $actual->elements ?? null ) || count( $actual->elements ) !== count( $expected['elements'] ) ) {
			return false;
		}
		foreach ( $expected['settings'] as $key => $value ) {
			if ( ! $settings instanceof \stdClass || ! property_exists( $settings, $key ) || $this->canonical->encode( $settings->{$key} ) !== $this->canonical->encode( $value ) ) {
				return false;
			}
		}
		foreach ( $expected['elements'] as $index => $child ) {
			if ( ! $actual->elements[ $index ] instanceof \stdClass || ! $this->same_inserted( $child, $actual->elements[ $index ] ) ) {
				return false;
			}
		}
		return true;
	}

	private function is_list( array $value ): bool {
		return ! $value || range( 0, count( $value ) - 1 ) === array_keys( $value );
	}
}
