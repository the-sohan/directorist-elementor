<?php
/**
 * Read-only Elementor document, card-scope and relationship extraction.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Generic.Formatting.MultipleStatementAlignment,Squiz.Commenting.FunctionComment,Squiz.Commenting.FunctionCommentThrowTag,Squiz.Commenting.VariableComment,WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Native graph invariants stay beside traversal.

use DirectoristAIPro\Builder\BuilderGraphInspectionRequest;
use DirectoristAIPro\Builder\BuilderGraphResult;
use DirectoristAIPro\Builder\DirectoristDirectoryFactsReader;
use DirectoristAIPro\Builder\ElementorEditorSnapshotBinding;
use DirectoristAIPro\Builder\BuilderNativeSourceReader;
use DirectoristAIPro\Builder\GraphVersion;
use DirectoristAIPro\Builder\RelationshipFacts;
use DirectoristAIPro\Capabilities\Context;
use DirectoristAIPro\Domain\DirectoristInspector;
use DirectoristAIPro\Validation\ContractException;
use DirectoristAIPro\Validation\JsonCanonicalizer;
use DirectoristAIPro\Validation\JsonDecoder;
use DirectoristElementor\Core\Plugin;
use DirectoristElementor\ElementorV4\Context\EditorContext;

/** Saved and editor-bound graphs never certify a native write. */
final class NativeElementorGraphProvider implements BuilderNativeSourceReader {
	public const REVISION = 'p5-09-v4';
	private const MAX_BYTES = 2097152;
	private const MAX_DEPTH = 40;
	private const MAX_NODES = 1900;
	private const MAX_EDGES = 4900;
	// Native REST control stacks include Pro/conditional controls absent from CLI.
	private const MAX_CONTROLS = 1024;
	private const MAX_REGISTRY_CONTROLS = 32768;
	private const MAX_CONTROL_BYTES = 524288;
	private const MAX_REGISTRY_CONTROL_BYTES = 8388608;
	private JsonCanonicalizer $canonical;
	private array $nodes = array();
	private array $edges = array();
	private array $coverage = array();
	private array $omissions = array();
	private array $opaque = array();
	private array $contexts = array();
	private array $traces = array();
	private array $references = array();
	private array $reference_sources = array();
	private array $directories = array();
	private array $used_ids = array();
	private array $native_document = array();
	private array $source_nodes = array();
	private object $document;
	private GraphVersion $version;
	private ?object $primary_directory = null;
	private string $document_kind;

	public function __construct() {
		$this->canonical = new JsonCanonicalizer();
	}

	public function builder(): string {
		return 'elementor'; }
	public function provider_id(): string {
		return 'directorist-elementor/graph'; }

	/** Capture the exact saved document bundle with two native graph fences. */
	public function read_saved_source( BuilderGraphInspectionRequest $request, BuilderGraphResult $expected ): string {
		$request->context()->assert_execution_identity();
		if ( null !== $request->editor() || $expected->version()->editor_bound() || 'elementor' !== $request->document()->builder ) {
			throw new ContractException( 'unauthorized', 'Private Elementor source requires a saved document.' );
		}
		$this->assert_same_source_graph( $request, $expected );
		$saved = ElementorEditorSnapshotBinding::current_document( $request->context(), $request->document()->native_id, $request->document()->native_kind, null === $request->directory_facts() ? null : (int) $request->directory_facts()->directory_id );
		$source = $this->source_bundle( $saved->post_id );
		if ( ! hash_equals( $expected->version()->source_hash(), hash( 'sha256', $source ) ) ) {
			throw new ContractException( 'stale_version', 'Saved Elementor source differs from the selected graph.' );
		}
		$this->assert_same_source_graph( $request, $expected );
		return $source;
	}

	private function assert_same_source_graph( BuilderGraphInspectionRequest $request, BuilderGraphResult $expected ): void {
		$fresh = $this->inspect( $request );
		$request->assert_result( $fresh );
		if ( ! hash_equals( $fresh->version()->hash(), $expected->version()->hash() ) || ! hash_equals( $fresh->graph_hash(), $expected->graph_hash() ) || ! hash_equals( $fresh->opaque_hash(), $expected->opaque_hash() ) || ! hash_equals( $fresh->facts()->revision(), $expected->facts()->revision() ) || $fresh->document_key() !== $expected->document_key() ) {
			throw new ContractException( 'stale_version', 'Elementor graph changed before private source capture.' );
		}
	}

	public function inspect( BuilderGraphInspectionRequest $request ): BuilderGraphResult {
		$context = $request->context();
		$document = $request->document();
		$editor = $request->editor();
		$context->assert_execution_identity();
		$request->assert_environment_current();
		$this->reset();
		$this->primary_directory = $request->directory_facts();
		$this->document_kind = $document->native_kind;
		$directory_id = null === $this->primary_directory ? null : (int) $this->primary_directory->directory_id;
		$saved = ElementorEditorSnapshotBinding::current_document( $context, $document->native_id, $document->native_kind, $directory_id );
		if ( null !== $editor ) {
			$editor->assert_current( $context, 'elementor' );
			$snapshot = $editor->snapshot();
			if ( $editor->document_kind() !== $document->native_kind || $editor->directory_id() !== $directory_id || ( $snapshot->document_ref ?? null ) !== $document->native_id || ! is_array( $snapshot->document_elements ?? null ) || ! is_string( $snapshot->revision ?? null ) ) {
				throw new ContractException( 'evidence_stale', 'Dirty Elementor document tree is unavailable.' );
			}
			$data = $this->native_array( $snapshot->document_elements );
			$this->native_document = $snapshot->document_elements;
			$source_hash = hash( 'sha256', $this->canonical->encode( $snapshot->document_elements ) );
			$editor_epoch = $snapshot->epoch;
			$editor_revision = $snapshot->revision;
		} else {
			$data = $this->saved_elements( $saved->post_id );
			$source_hash = hash( 'sha256', $this->source_bundle( $saved->post_id ) );
			$editor_epoch = null;
			$editor_revision = null;
		}
		$this->index_source_nodes( $this->native_document, 0 );
		$this->load_directories( $data, $context );
		$directory_hash = $this->directory_hash();
		$this->version = new GraphVersion(
			array(
				'source_hash'            => $source_hash,
				'editor_epoch'           => $editor_epoch,
				'editor_revision'        => $editor_revision,
				'environment_hash'       => $request->environment_hash(),
				'directory_schema_hash'  => $directory_hash,
				'adapter_revision'       => self::REVISION,
				'normalization_revision' => $this->native_contract_revision(),
			)
		);
		$this->document = (object) array( 'builder' => 'elementor', 'native_kind' => $document->native_kind, 'native_id' => $document->native_id );
		$root_scope = $this->scope( null, 'template:single_listing' === $document->native_kind ? 'single' : null );
		$root = $this->virtual_node( 'elementor-document', 'document', $root_scope );
		$this->nodes[ $root ]->attributes = $this->document_attributes( $saved );
		$providers = array( 'query' => null, 'listing' => 'template:single_listing' === $document->native_kind ? $root : null );
		$this->walk( $data, array( 'document' ), $root_scope, $root, $providers, 0 );
		$graph = (object) array(
			'document'          => $this->document,
			'version'           => $this->version->value(),
			'nodes'             => array_values( $this->nodes ),
			'edges'             => array_values( $this->edges ),
			'slot_coverage'     => array_values( $this->coverage ),
			'completeness'      => $this->omissions ? 'partial' : 'complete',
			'consumer_coverage' => $this->reference_completeness( $saved->post_id ),
			'omissions'         => array_values( $this->omissions ),
		);
		$facts = new RelationshipFacts( $this->facts( $context, $document->native_id ) );
		do_action( 'directorist_ai_elementor_graph_after_extract', $document->native_id, $this->version->hash() );
		$fresh = ElementorEditorSnapshotBinding::current_document( $context, $document->native_id, $document->native_kind, $directory_id );
		if ( ! hash_equals( $saved->revision, $fresh->revision ) ) {
			throw new ContractException( 'stale_version', 'Saved Elementor source changed during graph extraction.' );
		}
		if ( null === $editor && ! hash_equals( $source_hash, hash( 'sha256', $this->source_bundle( $fresh->post_id ) ) ) ) {
			throw new ContractException( 'stale_version', 'Saved Elementor source bundle changed during graph extraction.' );
		}
		if ( null !== $editor ) {
			$editor->assert_current( $context, 'elementor' );
		}
		$this->assert_directory_revisions( $context );
		$this->assert_reference_revisions();
		$request->assert_environment_current();
		if ( ! hash_equals( $this->version->normalization_revision(), $this->native_contract_revision() ) ) {
			throw new ContractException( 'stale_version', 'Elementor registration changed during extraction.' );
		}
		return new BuilderGraphResult( $this->document_key( $document->native_id ), $this->version, $graph, $facts, $this->traces, (object) array( 'source_hash' => $source_hash, 'document_data' => $this->native_document, 'opaque' => (object) $this->opaque ) );
	}

	private function reset(): void {
		$this->nodes = array();
		$this->edges = array();
		$this->coverage = array();
		$this->omissions = array();
		$this->opaque = array();
		$this->contexts = array();
		$this->traces = array();
		$this->references = array();
		$this->reference_sources = array();
		$this->directories = array();
		$this->used_ids = array();
		$this->native_document = array();
		$this->source_nodes = array();
	}

	/** Saved native data and metadata needed to fence an isolated draft source. */
	private function source_bundle( int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			throw new ContractException( 'evidence_stale', 'Saved Elementor source is unavailable.' );
		}
		$bundle = (object) array(
			'post_id'           => $post->ID,
			'post_type'         => $post->post_type,
			'post_status'       => $post->post_status,
			'post_title'        => $post->post_title,
			'post_excerpt'      => $post->post_excerpt,
			'post_name'         => $post->post_name,
			'post_parent'       => (int) $post->post_parent,
			'post_author'       => (int) $post->post_author,
			'menu_order'        => (int) $post->menu_order,
			'password_hash'     => hash( 'sha256', (string) $post->post_password ),
			'post_modified_gmt' => $post->post_modified_gmt,
			'post_content'      => $post->post_content,
			'elementor_data'    => get_post_meta( $post_id, '_elementor_data', true ),
			'elementor_version' => get_post_meta( $post_id, '_elementor_version', true ),
			'template_type'     => get_post_meta( $post_id, '_elementor_template_type', true ),
			'conditions'        => get_post_meta( $post_id, '_elementor_conditions', true ),
			'page_settings'     => get_post_meta( $post_id, '_elementor_page_settings', true ),
			'page_template'     => get_post_meta( $post_id, '_wp_page_template', true ),
			'edit_mode'         => get_post_meta( $post_id, '_elementor_edit_mode', true ),
		);
		$json = wp_json_encode( $bundle, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION );
		if ( ! is_string( $json ) || strlen( $json ) > self::MAX_BYTES ) {
			throw new ContractException( 'needs_expansion', 'Saved Elementor source bundle exceeds its bound.' );
		}
		return $json;
	}

	/** Reuse the exact saved-source inventory at the native draft write boundary. */
	public function read_saved_bundle_for_post( int $post_id ): string {
		return $this->source_bundle( $post_id );
	}

	private function saved_elements( int $post_id ): array {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( '' === $raw || null === $raw || array() === $raw ) {
			return array();
		}
		if ( is_string( $raw ) ) {
			if ( strlen( $raw ) > self::MAX_BYTES ) {
				throw new ContractException( 'needs_expansion', 'Elementor document exceeds the graph inspection bound.' );
			}
			try {
				$raw = ( new JsonDecoder( self::MAX_BYTES, 48 ) )->decode( $raw );
			} catch ( \Throwable $error ) {
				throw new ContractException( 'evidence_stale', 'Elementor document JSON is invalid.' );
			}
		}
		if ( ! is_array( $raw ) || ! $this->list_array( $raw ) ) {
			throw new ContractException( 'evidence_stale', 'Elementor document tree is invalid.' );
		}
		( new JsonDecoder( self::MAX_BYTES, 48 ) )->check( $raw );
		$this->native_document = $raw;
		return $this->native_array( $raw );
	}

	/** Retain original JSON node identity for private evidence, including hidden scopes. */
	private function index_source_nodes( array $elements, int $depth ): void {
		if ( $depth > self::MAX_DEPTH ) {
			throw new ContractException( 'needs_expansion', 'Elementor source evidence exceeds its nesting bound.' );
		}
		foreach ( $elements as $element ) {
			if ( ! $element instanceof \stdClass || ! is_string( $element->id ?? null ) || isset( $this->source_nodes[ $element->id ] ) ) {
				throw new ContractException( 'evidence_stale', 'Elementor source evidence has invalid node identity.' );
			}
			$this->source_nodes[ $element->id ] = $element;
			if ( count( $this->source_nodes ) > self::MAX_NODES ) {
				throw new ContractException( 'needs_expansion', 'Elementor source evidence exceeds its node bound.' );
			}
			if ( 'directorist_listing_card_template' === ( $element->{'elType'} ?? null ) ) {
				$settings = $element->settings ?? null;
				$scopes = $settings instanceof \stdClass ? ( $settings->scoped_templates ?? new \stdClass() ) : new \stdClass();
				$active = $settings instanceof \stdClass && is_string( $settings->active_template_key ?? null ) ? $settings->active_template_key : null;
				if ( is_string( $scopes ) ) {
					$scopes = ( new JsonDecoder( self::MAX_BYTES, 48 ) )->decode( html_entity_decode( $scopes, ENT_QUOTES, 'UTF-8' ) );
				}
				foreach ( $scopes instanceof \stdClass ? get_object_vars( $scopes ) : array() as $key => $scope ) {
					if ( $key !== $active && $scope instanceof \stdClass && is_array( $scope->elements ?? null ) ) {
						$this->index_source_nodes( $scope->elements, $depth + 1 );
					}
				}
			}
			// Visible children define logical inspection IDs; active-copy drift stays partial.
			$this->index_source_nodes( is_array( $element->elements ?? null ) ? $element->elements : array(), $depth + 1 );
		}
	}

	private function document_attributes( object $saved ): object {
		$type = GraphVersion::identifier( $saved->document_type );
		$attributes = array( 'document_type' => $type );
		if ( 'elementor_library' === get_post_type( $saved->post_id ) ) {
			$conditions = get_post_meta( $saved->post_id, '_elementor_conditions', true );
			if ( ! is_array( $conditions ) || count( $conditions ) > 100 ) {
				$this->omit( 'template_conditions_unavailable', 'document' );
			} else {
				( new JsonDecoder( 131072, 12 ) )->check( $conditions );
				$attributes['condition_count'] = count( $conditions );
				$attributes['condition_hash'] = hash( 'sha256', $this->canonical->encode( $conditions ) );
				$attributes['assignment_scope'] = 'verified_exact';
			}
		}
		return (object) $attributes;
	}

	private function native_array( $value ): array {
		return json_decode( json_encode( $value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION ), true, 48, JSON_THROW_ON_ERROR );
	}

	private function load_directories( array $elements, Context $context ): void {
		$ids = array();
		if ( null !== $this->primary_directory ) {
			$ids[] = (string) $this->primary_directory->directory_id;
			$this->directories[ (string) $this->primary_directory->directory_id ] = $this->primary_directory;
			if ( ! $this->primary_directory->complete ) {
				$this->omit( 'directory_schema_incomplete', 'directories' );
			}
		}
		$scan = function ( array $children, int $depth ) use ( &$scan, &$ids ): void {
			if ( $depth > self::MAX_DEPTH ) {
				throw new ContractException( 'needs_expansion', 'Elementor directory scan nesting exceeds its bound.' );
			}
			foreach ( $children as $element ) {
				if ( ! is_array( $element ) ) {
					throw new ContractException( 'evidence_stale', 'Elementor directory scan node is invalid.' );
				}
				$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
				foreach ( array( 'directory_type_id', 'active_directory_type_id', 'default_directory_type_id' ) as $key ) {
					if ( isset( $settings[ $key ] ) ) {
						$this->append_directory_id( $ids, $settings[ $key ] );
					}
				}
				foreach ( is_array( $settings['directory_type_ids'] ?? null ) ? $settings['directory_type_ids'] : array() as $id ) {
					$this->append_directory_id( $ids, $id );
				}
				if ( 'directorist_listing_card_template' === ( $element['elType'] ?? null ) ) {
					foreach ( $this->card_scopes( $settings ) as $scope ) {
						$ids[] = $scope['directory_id'];
						$scan( $scope['elements'], $depth + 1 );
					}
				}
				$scan( is_array( $element['elements'] ?? null ) ? $element['elements'] : array(), $depth + 1 );
			}
		};
		$scan( $elements, 0 );
		$ids = array_values( array_unique( $ids ) );
		if ( count( $ids ) > 16 ) {
			throw new ContractException( 'needs_expansion', 'Elementor document references too many directories.' );
		}
		if ( null === $this->primary_directory && $ids ) {
			$this->omit( 'directory_scope_unselected', 'directories' );
			return;
		}
		$reader = new DirectoristDirectoryFactsReader( new DirectoristInspector() );
		foreach ( $ids as $id ) {
			if ( ! preg_match( '/^[1-9][0-9]{0,18}$/D', $id ) || (string) (int) $id !== $id ) {
				$this->omit( 'invalid_directory_reference', 'directories' );
				continue;
			}
			if ( isset( $this->directories[ $id ] ) ) {
				continue;
			}
			try {
				$this->directories[ $id ] = $reader->read( $context, (int) $id );
				if ( ! $this->directories[ $id ]->complete ) {
					$this->omit( 'directory_schema_incomplete', 'directories.' . $id );
				}
			} catch ( \Throwable $error ) {
				$this->omit( 'directory_scope_unverified', 'directories.' . $id );
			}
		}
		ksort( $this->directories, SORT_STRING );
	}

	private function append_directory_id( array &$ids, $value ): void {
		if ( ( is_int( $value ) || is_string( $value ) ) && preg_match( '/^[1-9][0-9]{0,18}$/D', (string) $value ) && (string) (int) $value === (string) $value ) {
			$ids[] = (string) $value;
			return;
		}
		$this->omit( 'invalid_directory_reference', 'directories' );
	}

	private function directory_hash(): string {
		if ( null === $this->primary_directory ) {
			return hash( 'sha256', 'unscoped' );
		}
		if ( count( $this->directories ) < 2 ) {
			return (string) $this->primary_directory->revision;
		}
		$bindings = array();
		foreach ( $this->directories as $id => $facts ) {
			$bindings[] = (object) array( 'directory_id' => (string) $id, 'revision' => (string) $facts->revision );
		}
		return hash( 'sha256', $this->canonical->encode( $bindings ) );
	}

	private function assert_directory_revisions( Context $context ): void {
		$reader = new DirectoristDirectoryFactsReader( new DirectoristInspector() );
		foreach ( $this->directories as $id => $facts ) {
			try {
				$fresh = $reader->read( $context, (int) $id );
			} catch ( \Throwable $error ) {
				throw new ContractException( 'stale_version', 'Elementor directory authority changed during extraction.' );
			}
			if ( ! hash_equals( $facts->revision, $fresh->revision ) || $facts->complete !== $fresh->complete ) {
				throw new ContractException( 'stale_version', 'Elementor directory schema changed during extraction.' );
			}
		}
	}

	private function card_scopes( array $settings ): array {
		$raw = $settings['scoped_templates'] ?? '{}';
		if ( is_string( $raw ) ) {
			try {
				$raw = json_decode( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ), true, 48, JSON_THROW_ON_ERROR );
			} catch ( \Throwable $error ) {
				throw new ContractException( 'evidence_stale', 'Elementor scoped card JSON is invalid.' );
			}
		}
		if ( ! is_array( $raw ) || count( $raw ) > 100 ) {
			throw new ContractException( 'evidence_stale', 'Elementor scoped card map is invalid.' );
		}
		$result = array();
		foreach ( $raw as $key => $item ) {
			if ( ! is_string( $key ) || ! preg_match( '/^dir-([1-9][0-9]*)-(grid|list|map)$/D', $key, $match ) || ! is_array( $item ) || ! is_array( $item['elements'] ?? null ) || ! $this->list_array( $item['elements'] ) || ( isset( $item['directory_type_id'] ) && (string) $item['directory_type_id'] !== $match[1] ) || ( isset( $item['view_type'] ) && $item['view_type'] !== $match[2] ) ) {
				throw new ContractException( 'evidence_stale', 'Elementor card scope identity is invalid.' );
			}
			$result[ $key ] = array( 'directory_id' => $match[1], 'view' => $match[2], 'elements' => $item['elements'] );
		}
		ksort( $result, SORT_STRING );
		return $result;
	}

	private function walk( array $elements, array $path, object $scope, string $parent_id, array $providers, int $depth ): void {
		if ( $depth > self::MAX_DEPTH || ! $this->list_array( $elements ) || count( $elements ) > 1000 ) {
			throw new ContractException( 'needs_expansion', 'Elementor graph tree exceeds its nesting bound.' );
		}
		foreach ( $elements as $index => $element ) {
			$this->budget();
			if ( ! is_array( $element ) || ! isset( $element['id'], $element['elType'] ) || ! is_string( $element['id'] ) || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{0,127}$/D', $element['id'] ) || isset( $this->used_ids[ $element['id'] ] ) || ! is_array( $element['settings'] ?? array() ) || ! is_array( $element['elements'] ?? array() ) ) {
				throw new ContractException( 'evidence_stale', 'Elementor native element is invalid or shares a child identity.' );
			}
			$this->used_ids[ $element['id'] ] = true;
			$path_item = array_merge( $path, array( 'i' . $index ) );
			$native = 'widget' === $element['elType'] ? (string) ( $element['widgetType'] ?? '' ) : (string) $element['elType'];
			$is_element = in_array( $native, ElementorSemanticManifest::element_identities(), true );
			$native_shape = $is_element ? $element['elType'] === $native : 'widget' === $element['elType'];
			$supported = $native_shape && in_array( $native, ElementorSemanticManifest::identities(), true ) && $this->registered( $native );
			$settings = $element['settings'] ?? array();
			$node_scope = $supported && in_array( $native, array( 'directorist_listings_loop', 'directorist_homepage_search_loop' ), true ) ? $this->loop_scope( $settings, $scope ) : $scope;
			$provider = $supported ? ( in_array( $native, array( 'container', 'heading', 'text-editor', 'image' ), true ) ? 'elementor/core' : 'directorist-elementor' ) : 'elementor/opaque';
			$native_id = $supported ? $native : 'opaque-element';
			$id = $this->node_id( $path_item, $node_scope, $element['id'] );
			$opaque_ref = null;
			if ( ! $supported ) {
				$opaque_ref = 'opaque-' . substr( hash( 'sha256', $this->canonical->encode( $element ) ), 0, 24 );
				$this->opaque[ $opaque_ref ] = $this->source_nodes[ $element['id'] ];
				$this->omit( 'unsupported_native_element', 'nodes.' . $id );
			}
			$attrs = $supported ? $this->public_settings( $settings, $native ) : new \stdClass();
			$this->nodes[ $id ] = (object) array( 'id' => $id, 'provider_id' => $provider, 'native_id' => $native_id, 'locator' => $this->locator( $path_item, $element['id'], $element ), 'scope' => $node_scope, 'attributes' => $attrs, 'opaque_ref' => $opaque_ref );
			if ( $supported ) {
				$this->source_state_omissions( $element['id'], $id );
			}
			$this->coverage( 'elements-' . substr( $parent_id, 0, 24 ), $node_scope, array( $id ) );
			$this->edges[] = $this->edge( 'contains', $parent_id, $id, $node_scope, ElementorGraphSemanticRules::relationship_id( 'contains', $this->key( $this->nodes[ $parent_id ] ), $this->key( $this->nodes[ $id ] ) ), $index );
			if ( ! $supported ) {
				$this->reference_from_settings( $id, $settings, $node_scope );
				$this->walk( $element['elements'] ?? array(), array_merge( $path_item, array( 'elements' ) ), $node_scope, $id, $providers, $depth + 1 );
				continue;
			}
			if ( 0 === strpos( $native, 'directorist_' ) ) {
				$this->dependencies( $id, $node_scope );
			}
			$this->context( $id, $native, $node_scope, $providers );
			$this->field_binding( $id, $native, $settings, $node_scope );
			$this->reference_from_settings( $id, $settings, $node_scope );
			$this->global_style_reference( $id, $settings, $node_scope );
			if ( ! empty( $settings['__dynamic__'] ) ) {
				$this->omit( 'dynamic_binding_unresolved', 'nodes.' . $id );
			}
			$this->responsive( $id, $settings, $node_scope );
			$next = $providers;
			if ( in_array( $native, array( 'directorist_listings_loop', 'directorist_homepage_search_loop', 'directorist_listings_search', 'directorist_homepage_search' ), true ) ) {
				$next['query'] = $id;
			}
			if ( in_array( $native, array( 'directorist_listings_search', 'directorist_homepage_search' ), true ) ) {
				$next['listing'] = null;
			}
			if ( in_array( $native, array( 'directorist_listings_loop', 'directorist_homepage_search_loop', 'directorist_listing_card_template' ), true ) ) {
				$next['listing'] = $id;
			}
			if ( 'directorist_listing_card_template' === $native ) {
				$this->walk_card( $element, $path_item, $id, $next, $depth + 1 );
			} else {
				$this->walk( $element['elements'] ?? array(), array_merge( $path_item, array( 'elements' ) ), $node_scope, $id, $next, $depth + 1 );
			}
		}
	}

	private function loop_scope( array $settings, object $parent_scope ): object {
		$raw_directory = $settings['active_directory_type_id'] ?? null;
		if ( ! ( is_int( $raw_directory ) || is_string( $raw_directory ) ) || ! preg_match( '/^[1-9][0-9]{0,18}$/D', (string) $raw_directory ) ) {
			$this->omit( 'loop_directory_unresolved', 'context' );
			return $parent_scope;
		}
		$editor = EditorContext::get_instance();
		$directory_id = $editor->resolve_preview_directory_type_id( $settings );
		if ( $directory_id < 1 || ! isset( $this->directories[ (string) $directory_id ] ) ) {
			$this->omit( 'loop_directory_unresolved', 'context' );
			return $parent_scope;
		}
		foreach ( array( 'active_view_type', 'display_mode', 'map_list_view_type', 'view_type' ) as $key ) {
			if ( isset( $settings[ $key ] ) && ! is_string( $settings[ $key ] ) ) {
				$this->omit( 'loop_view_unresolved', 'context' );
				return $this->scope( (string) $directory_id, $parent_scope->view );
			}
		}
		return $this->scope( (string) $directory_id, $editor->resolve_preview_view_type( $settings ) );
	}

	/** Unmodeled source states stay private and make the located graph visibly partial. */
	private function source_state_omissions( string $native_id, string $node_id ): void {
		$source = $this->source_nodes[ $native_id ];
		$path = 'nodes.' . $node_id;
		$identity = 'widget' === $source->{'elType'} ? ( $source->{'widgetType'} ?? '' ) : $source->{'elType'};
		if ( property_exists( $source, 'isInner' ) && false !== $source->{'isInner'} && ! ( in_array( $identity, array( 'directorist_listings_loop', 'directorist_listing_card_template' ), true ) && true === $source->{'isInner'} ) ) {
			$this->omit( 'unsupported_native_inner_state', $path . '.isInner' );
		}
		if ( property_exists( $source, 'isLocked' ) && false !== $source->{'isLocked'} ) {
			$this->omit( 'unsupported_native_lock_state', $path . '.isLocked' );
		}
		if ( property_exists( $source, 'interactions' ) && ( ! $source->interactions instanceof \stdClass || array() !== get_object_vars( $source->interactions ) ) ) {
			$this->omit( 'unsupported_native_interaction_state', $path . '.interactions' );
		}
		$known = array( 'id', 'elType', 'settings', 'elements', 'isInner', 'isLocked', 'interactions' );
		if ( 'widget' === $source->{'elType'} ) {
			$known[] = 'widgetType';
		}
		foreach ( $source as $key => $value ) {
			if ( 'directorist_listing_card_template' === $identity ) {
				if ( 'supportRepeaterChildren' === $key && true === $value ) {
					continue;
				}
				if ( 'editor_settings' === $key && $value instanceof \stdClass ) {
					$editor_settings = get_object_vars( $value );
					if ( array() === $editor_settings || ( array( 'title' ) === array_keys( $editor_settings ) && is_string( $editor_settings['title'] ) && strlen( $editor_settings['title'] ) <= 255 ) ) {
						continue;
					}
				}
			}
			if ( ! in_array( $key, $known, true ) ) {
				// One omission per node avoids exposing private keys or expanding by property count.
				$this->omit( 'unsupported_native_property', $path );
				break;
			}
		}
	}

	private function walk_card( array $card, array $path, string $parent_id, array $providers, int $depth ): void {
		$settings = $card['settings'] ?? array();
		$scopes = $this->card_scopes( $settings );
		$active = (string) ( $settings['active_template_key'] ?? '' );
		if ( ! isset( $scopes[ $active ] ) ) {
			$this->omit( 'active_card_scope_unavailable', 'nodes.' . $parent_id );
			return;
		}
		$card_scope = $this->nodes[ $parent_id ]->scope;
		if ( null !== $card_scope->view && ( $card_scope->directory_id !== $scopes[ $active ]['directory_id'] || $card_scope->view !== $scopes[ $active ]['view'] ) ) {
			$this->omit( 'active_card_context_mismatch', 'nodes.' . $parent_id );
		}
		foreach ( $scopes as $key => $spec ) {
			$scope = $this->scope( $spec['directory_id'], $spec['view'] );
			$children = $key === $active ? $card['elements'] : $spec['elements'];
			if ( $key === $active && ! $this->active_scope_equivalent( $card['id'], $active ) ) {
				$this->omit( 'active_card_scope_drift', 'nodes.' . $parent_id );
			}
			$this->walk( $children, array_merge( $path, array( 'scoped', $key, 'elements' ) ), $scope, $parent_id, $providers, $depth );
		}
	}

	/** Original private JSON types, with one native empty settings-map exception. */
	private function active_scope_equivalent( string $card_id, string $active ): bool {
		$card = $this->source_nodes[ $card_id ] ?? null;
		$scopes = $card instanceof \stdClass && ( $card->settings ?? null ) instanceof \stdClass ? ( $card->settings->scoped_templates ?? null ) : null;
		if ( is_string( $scopes ) ) {
			$scopes = ( new JsonDecoder( self::MAX_BYTES, 48 ) )->decode( html_entity_decode( $scopes, ENT_QUOTES, 'UTF-8' ) );
		}
		$stored = $scopes instanceof \stdClass ? ( $scopes->{$active}->elements ?? null ) : null;
		return $card instanceof \stdClass && is_array( $card->elements ?? null ) && is_array( $stored ) && ( new NativeElementorActiveScopeComparator() )->equivalent( $card->elements, $stored );
	}

	private function context( string $id, string $native, object $scope, array $providers ): void {
		$key = ElementorGraphSemanticRules::key( $native );
		$context_id = ElementorGraphSemanticRules::required_context_id( $key );
		if ( null === $context_id ) {
			return;
		}
		if ( 0 === strpos( $native, 'directorist_listing_card_custom_' ) && null === $providers['listing'] && null !== $providers['query'] ) {
			$context_id = 'directorist.query';
		}
		$provider = 'directorist.query' === $context_id ? $providers['query'] : $providers['listing'];
		$status = null === $provider ? 'missing' : 'resolved';
		if ( null === $provider ) {
			$this->omit( 'context_unresolved', 'nodes.' . $id );
		} else {
			$this->edges[] = $this->edge( 'context', $provider, $id, $scope, ElementorGraphSemanticRules::relationship_id( 'context', $this->key( $this->nodes[ $provider ] ), $key, $context_id ), null );
		}
		$fact = (object) array( 'consumer_node_id' => $id, 'context_id' => $context_id, 'status' => $status, 'provider_node_id' => $provider, 'resolver_id' => 'elementor-render-context', 'resolver_revision' => ElementorGraphSemanticRules::REVISION );
		$this->contexts[] = $fact;
		$this->traces[] = (object) array( 'consumer_node_id' => $id, 'context_id' => $context_id, 'status' => $status, 'provider_node_id' => $provider, 'resolver_id' => 'elementor-render-context', 'resolver_revision' => ElementorGraphSemanticRules::REVISION, 'source' => 'nearest-native-provider' );
	}

	private function dependencies( string $source, object $scope ): void {
		foreach ( array( 'directorist', 'directorist-elementor' ) as $dependency ) {
			$key = $dependency . '|' . $this->canonical->encode( $scope );
			$id = 'dependency-' . substr( hash( 'sha256', $key ), 0, 24 );
			if ( ! isset( $this->nodes[ $id ] ) ) {
				$this->nodes[ $id ] = (object) array( 'id' => $id, 'provider_id' => ElementorGraphSemanticRules::DEPENDENCY_PROVIDER, 'native_id' => $dependency, 'locator' => $this->locator( array( 'dependencies', $dependency, substr( $id, -8 ) ), $id, array( 'id' => $dependency ) ), 'scope' => $scope, 'attributes' => new \stdClass(), 'opaque_ref' => null );
				$this->coverage( 'dependencies', $scope, array( $id ) );
			}
			$this->edges[] = $this->edge( 'dependency', $source, $id, $scope, ElementorGraphSemanticRules::relationship_id( 'dependency', $this->key( $this->nodes[ $source ] ), ElementorGraphSemanticRules::DEPENDENCY_PROVIDER . '|' . $dependency ), null );
		}
	}

	private function field_binding( string $source, string $native, array $settings, object $scope ): void {
		if ( 0 !== strpos( $native, 'directorist_listing_card_custom_' ) ) {
			return;
		}
		if ( ! array_key_exists( 'custom_field', $settings ) || ( is_string( $settings['custom_field'] ) && '' === trim( $settings['custom_field'] ) ) ) {
			$this->omit( 'field_selection_unselected', 'nodes.' . $source );
			return;
		}
		if ( ! is_string( $settings['custom_field'] ) ) {
			$this->omit( 'field_selection_invalid', 'nodes.' . $source );
			return;
		}
		$selection = trim( $settings['custom_field'] );
		$widget_type = substr( $native, strlen( 'directorist_listing_card_custom_' ) );
		$widget_type = 'color' === $widget_type ? 'color_picker' : $widget_type;
		$native_field = \DirectoristElementor\ElementorV4\Bridge\DirectoristBridge::get_instance()->resolve_custom_field_definition( $selection, $widget_type );
		$parts = explode( '|', $selection, 2 );
		$directory_id = count( $parts ) === 2 ? (string) $parts[0] : $scope->directory_id;
		$field_id = sanitize_key( count( $parts ) === 2 ? $parts[1] : $parts[0] );
		if ( null === $directory_id || ! isset( $this->directories[ $directory_id ] ) || '' === $field_id || $directory_id !== $scope->directory_id || ! is_array( $native_field ) || sanitize_key( (string) ( $native_field['field_key'] ?? '' ) ) !== $field_id || (int) ( $native_field['directory_type_id'] ?? 0 ) !== (int) $directory_id ) {
			$this->omit( 'field_scope_unresolved', 'nodes.' . $source );
			return;
		}
		$field = null;
		foreach ( (array) $this->directories[ $directory_id ]->fields as $candidate ) {
			if ( $candidate->field_id === $field_id ) {
				$field = $candidate;
				break;
			}
		}
		if ( null === $field ) {
			$this->omit( 'directory_field_unavailable', 'nodes.' . $source );
			return;
		}
		if ( null !== $field->conditional_logic ) {
			$this->omit( 'conditional_field_requires_listing', 'nodes.' . $source );
		}
		$id = 'field-' . substr( hash( 'sha256', $directory_id . '|' . $field_id . '|' . $this->canonical->encode( $scope ) ), 0, 24 );
		if ( ! isset( $this->nodes[ $id ] ) ) {
			$this->nodes[ $id ] = (object) array( 'id' => $id, 'provider_id' => ElementorGraphSemanticRules::FIELD_PROVIDER, 'native_id' => $field_id, 'locator' => $this->locator( array( 'fields', $directory_id, $field_id, substr( $id, -8 ) ), $id, array( 'field' => $field_id ) ), 'scope' => $scope, 'attributes' => new \stdClass(), 'opaque_ref' => null );
			$this->coverage( 'directory-fields', $scope, array( $id ) );
		}
		$this->edges[] = $this->edge( 'field', $source, $id, $scope, ElementorGraphSemanticRules::relationship_id( 'field', $this->key( $this->nodes[ $source ] ), ElementorGraphSemanticRules::FIELD_PROVIDER . '|' . $field_id ), null );
	}

	private function responsive( string $source, array $settings, object $scope ): void {
		foreach ( $settings as $name => $value ) {
			if ( ! is_string( $name ) || ! preg_match( '/_([a-z][a-z0-9_-]{0,63})$/D', $name, $matches ) ) {
				continue;
			}
			$breakpoint = $matches[1];
			if ( in_array( $breakpoint, array( 'tablet', 'mobile', 'widescreen', 'tablet_extra', 'mobile_extra' ), true ) && ! $this->breakpoint_exists( $breakpoint ) ) {
				$this->omit( 'responsive_breakpoint_unavailable', 'nodes.' . $source );
			}
		}
	}

	private function reference_from_settings( string $source, array $settings, object $scope ): void {
		if ( ! isset( $settings['template_id'] ) || ! is_numeric( $settings['template_id'] ) || (int) $settings['template_id'] < 1 ) {
			return;
		}
		$post_id = (int) $settings['template_id'];
		$key = $this->document_key( 'post:' . $post_id );
		$this->collect_reference( $post_id, 0 );
		$current = isset( $this->references[ $key ] ) && 'current' === $this->references[ $key ]->status;
		$version = $current ? $this->references[ $key ]->version_hash : null;
		$this->edges[] = $this->edge( 'template', $source, 'external', $scope, ElementorGraphSemanticRules::relationship_id( 'template', $this->key( $this->nodes[ $source ] ), ElementorGraphSemanticRules::EXTERNAL_KEY ), null, $key, $version );
		if ( ! $current ) {
			$this->omit( 'reference_inaccessible', 'nodes.' . $source );
		}
	}

	private function global_style_reference( string $source, array $settings, object $scope ): void {
		if ( ! isset( $settings['__globals__'] ) || ! is_array( $settings['__globals__'] ) || ! $settings['__globals__'] ) {
			return;
		}
		$kit_id = (int) get_option( 'elementor_active_kit', 0 );
		$key = $this->document_key( 'kit:' . $kit_id );
		$post = $kit_id > 0 ? get_post( $kit_id ) : null;
		$current = $post instanceof \WP_Post && 'elementor_library' === $post->post_type && current_user_can( 'read_post', $kit_id );
		$raw = $current ? get_post_meta( $kit_id, '_elementor_page_settings', true ) : null;
		$json = $current ? wp_json_encode( $raw ) : false;
		if ( $current && ! is_string( $json ) ) {
			$current = false;
		}
		$version = $current ? $this->reference_version( $post, $json ) : null;
		$this->reference_sources[ $key ] = (object) array( 'kind' => 'kit', 'post_id' => $kit_id );
		$this->references[ $key ] = (object) array( 'document_key' => $key, 'status' => $current ? 'current' : 'inaccessible', 'version_hash' => $version, 'render_targets' => array() );
		$this->edges[] = $this->edge( 'style', $source, 'external', $scope, ElementorGraphSemanticRules::relationship_id( 'style', $this->key( $this->nodes[ $source ] ), ElementorGraphSemanticRules::EXTERNAL_KEY ), null, $key );
		$this->omit( 'global_style_token_unresolved', 'nodes.' . $source );
		if ( ! $current ) {
			$this->omit( 'global_style_reference_unavailable', 'nodes.' . $source );
		}
	}

	/** Enumerate native template targets without exposing referenced content. */
	private function collect_reference( int $post_id, int $depth ): void {
		$key = $this->document_key( 'post:' . $post_id );
		if ( isset( $this->references[ $key ] ) ) {
			return;
		}
		if ( $depth > 12 || count( $this->references ) >= 100 ) {
			$this->omit( 'reference_closure_exceeded', 'references' );
			return;
		}
		$post = get_post( $post_id );
		$current = $post instanceof \WP_Post && 'elementor_library' === $post->post_type && current_user_can( 'read_post', $post_id );
		$raw = $current ? get_post_meta( $post_id, '_elementor_data', true ) : null;
		$json = is_string( $raw ) ? $raw : wp_json_encode( $raw );
		if ( $current && ( ! is_string( $json ) || strlen( $json ) > 1048576 ) ) {
			$current = false;
			$this->omit( 'reference_content_exceeded', 'references.' . $key );
		}
		$targets = array();
		if ( $current ) {
			try {
				$tree = is_string( $raw ) ? json_decode( $raw, true, 48, JSON_THROW_ON_ERROR ) : $raw;
				if ( ! is_array( $tree ) ) {
					throw new \RuntimeException( 'Invalid reference tree.' );
				}
				$targets = $this->reference_targets( $tree );
			} catch ( \Throwable $error ) {
				$current = false;
				$this->omit( 'reference_tree_unavailable', 'references.' . $key );
			}
		}
		$keys = array_map( fn( int $id ): string => $this->document_key( 'post:' . $id ), $targets );
		$this->reference_sources[ $key ] = (object) array( 'kind' => 'template', 'post_id' => $post_id );
		$this->references[ $key ] = (object) array( 'document_key' => $key, 'status' => $current ? 'current' : 'inaccessible', 'version_hash' => $current ? $this->reference_version( $post, $json ) : null, 'render_targets' => $keys );
		if ( $current ) {
			foreach ( $targets as $target ) {
				$this->collect_reference( $target, $depth + 1 );
			}
		}
	}

	/** A reference checked earlier in extraction cannot become current by assertion alone. */
	private function assert_reference_revisions(): void {
		foreach ( $this->reference_sources as $key => $source ) {
			$reference = $this->references[ $key ];
			if ( 'current' !== $reference->status ) {
				continue;
			}
			$post = get_post( $source->post_id );
			if ( ! $post instanceof \WP_Post || 'elementor_library' !== $post->post_type || ! current_user_can( 'read_post', $source->post_id ) || ( 'kit' === $source->kind && (int) get_option( 'elementor_active_kit', 0 ) !== $source->post_id ) ) {
				throw new ContractException( 'stale_version', 'Elementor reference authority changed during extraction.' );
			}
			$raw = get_post_meta( $source->post_id, 'kit' === $source->kind ? '_elementor_page_settings' : '_elementor_data', true );
			$json = 'kit' === $source->kind ? wp_json_encode( $raw ) : ( is_string( $raw ) ? $raw : wp_json_encode( $raw ) );
			$fresh = is_string( $json ) ? $this->reference_version( $post, $json ) : '';
			if ( ! hash_equals( $reference->version_hash, $fresh ) ) {
				throw new ContractException( 'stale_version', 'Elementor reference changed during extraction.' );
			}
		}
	}

	private function reference_version( \WP_Post $post, string $json ): string {
		return hash( 'sha256', $this->canonical->encode( (object) array( 'post_id' => $post->ID, 'post_type' => $post->post_type, 'status' => $post->post_status, 'modified_gmt' => $post->post_modified_gmt, 'data_hash' => hash( 'sha256', $json ) ) ) );
	}

	private function reference_targets( array $tree ): array {
		$targets = array();
		$count = 0;
		$walk = function ( array $elements, int $depth ) use ( &$walk, &$targets, &$count ): void {
			if ( $depth > 24 || count( $elements ) > 1000 ) {
				throw new ContractException( 'needs_expansion', 'Elementor template reference scan exceeds its bound.' );
			}
			foreach ( $elements as $element ) {
				if ( ! is_array( $element ) || ++$count > 2000 ) {
					throw new ContractException( 'evidence_stale', 'Elementor template reference tree is invalid.' );
				}
				$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
				if ( isset( $settings['template_id'] ) && is_numeric( $settings['template_id'] ) && (int) $settings['template_id'] > 0 ) {
					$targets[] = (int) $settings['template_id'];
				}
				if ( 'directorist_listing_card_template' === ( $element['elType'] ?? null ) ) {
					foreach ( $this->card_scopes( $settings ) as $scope ) {
						$walk( $scope['elements'], $depth + 1 );
					}
				}
				$walk( is_array( $element['elements'] ?? null ) ? $element['elements'] : array(), $depth + 1 );
			}
		};
		$walk( $tree, 0 );
		$targets = array_values( array_unique( $targets ) );
		sort( $targets, SORT_NUMERIC );
		return $targets;
	}

	private function facts( Context $context, string $document_ref ): object {
		$primary = $this->primary_directory;
		$fields = array();
		foreach ( null !== $primary ? (array) $primary->fields : array() as $field ) {
			$fields[] = (object) array( 'id' => $field->field_id, 'type' => $field->type, 'eligible' => true );
		}
		$rows = array();
		foreach ( $this->directories as $id => $native ) {
			$rows[] = (object) array( 'directory_id' => (string) $id, 'revision' => (string) $native->revision, 'fields' => array_map( static fn( object $field ): object => (object) array( 'id' => $field->field_id, 'type' => $field->type, 'eligible' => true ), (array) $native->fields ) );
		}
		$value = (object) array(
			'site_id'            => get_current_blog_id(),
			'owner_ref'          => $context->actor()->owner()->reference(),
			'document_key'       => $this->document_key( $document_ref ),
			'graph_version_hash' => $this->version->hash(),
			'environment_hash'   => $this->version->environment_hash(),
			'directory_id'       => null === $primary ? null : (string) $primary->directory_id,
			'directory_revision' => $this->version->directory_schema_hash(),
			'fields'             => $fields,
			'dependencies'       => array( (object) array( 'id' => 'directorist', 'status' => defined( 'ATBDP_VERSION' ) ? 'available' : 'missing', 'version' => defined( 'ATBDP_VERSION' ) ? (string) ATBDP_VERSION : null ), (object) array( 'id' => 'directorist-elementor', 'status' => 'available', 'version' => Plugin::$version ) ),
			'breakpoints'        => $this->breakpoint_facts(),
			'contexts'           => $this->contexts,
			'references'         => array_values( $this->references ),
		);
		if ( count( $rows ) > 1 ) {
			$value->directories = $rows;
		}
		return $value;
	}

	private function breakpoint_facts(): array {
		$rows = array( (object) array( 'id' => 'desktop', 'parent_id' => null ) );
		$plugin = \Elementor\Plugin::instance();
		$active = isset( $plugin->breakpoints ) && method_exists( $plugin->breakpoints, 'get_active_breakpoints' ) ? (array) $plugin->breakpoints->get_active_breakpoints() : array();
		$max = array();
		$min = array();
		foreach ( $active as $id => $breakpoint ) {
			if ( ! is_object( $breakpoint ) || ! method_exists( $breakpoint, 'get_direction' ) || ! method_exists( $breakpoint, 'get_value' ) || ! in_array( $breakpoint->get_direction(), array( 'max', 'min' ), true ) || ! is_numeric( $breakpoint->get_value() ) ) {
				$this->omit( 'responsive_breakpoint_unresolved', 'breakpoints' );
				continue;
			}
			$entry = (object) array( 'id' => (string) $id, 'value' => (float) $breakpoint->get_value() );
			if ( 'max' === $breakpoint->get_direction() ) {
				$max[] = $entry;
			} else {
				$min[] = $entry;
			}
		}
		usort( $max, static fn( object $left, object $right ): int => $left->value <=> $right->value );
		usort( $min, static fn( object $left, object $right ): int => $left->value <=> $right->value );
		foreach ( $max as $index => $breakpoint ) {
			$rows[] = (object) array( 'id' => $breakpoint->id, 'parent_id' => $max[ $index + 1 ]->id ?? 'desktop' );
		}
		$parent_id = 'desktop';
		foreach ( $min as $breakpoint ) {
			$rows[] = (object) array( 'id' => $breakpoint->id, 'parent_id' => $parent_id );
			$parent_id = $breakpoint->id;
		}
		return $rows;
	}

	private function breakpoint_exists( string $id ): bool {
		foreach ( $this->breakpoint_facts() as $fact ) {
			if ( $fact->id === $id ) {
				return true;
			}
		}
		return false;
	}

	private function native_contract_revision(): string {
		$plugin = \Elementor\Plugin::instance();
		$registered = array();
		$control_count = 0;
		$control_bytes = 0;
		foreach ( ElementorSemanticManifest::identities() as $identity ) {
			$element = in_array( $identity, ElementorSemanticManifest::element_identities(), true ) && isset( $plugin->elements_manager ) ? $plugin->elements_manager->get_element_types( $identity ) : null;
			if ( ! is_object( $element ) && isset( $plugin->widgets_manager ) ) {
				$element = $plugin->widgets_manager->get_widget_types( $identity );
			}
			if ( ! is_object( $element ) || ! method_exists( $element, 'get_controls' ) ) {
				$registered[ $identity ] = null;
				continue;
			}
			$controls = $element->get_controls();
			if ( ! is_array( $controls ) || count( $controls ) > self::MAX_CONTROLS ) {
				throw new ContractException( 'needs_expansion', 'Elementor native control set exceeds its graph bound.' );
			}
			$control_count += count( $controls );
			if ( $control_count > self::MAX_REGISTRY_CONTROLS ) {
				throw new ContractException( 'needs_expansion', 'Elementor native control registry exceeds its graph bound.' );
			}
			$selected = array();
			foreach ( $controls as $name => $control ) {
				if ( ! is_string( $name ) || ! is_array( $control ) ) {
					continue;
				}
				$selected[ $name ] = array_intersect_key( $control, array_fill_keys( array( 'type', 'default', 'condition', 'conditions', 'responsive', 'selectors' ), true ) );
			}
			ksort( $selected, SORT_STRING );
			$json = json_encode( $selected, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION );
			if ( strlen( $json ) > self::MAX_CONTROL_BYTES ) {
				throw new ContractException( 'needs_expansion', 'Elementor native control metadata exceeds its graph bound.' );
			}
			$control_bytes += strlen( $json );
			if ( $control_bytes > self::MAX_REGISTRY_CONTROL_BYTES ) {
				throw new ContractException( 'needs_expansion', 'Elementor native control registry metadata exceeds its graph bound.' );
			}
			$registered[ $identity ] = hash( 'sha256', $json );
		}
		return hash( 'sha256', $this->canonical->encode( (object) array( 'elementor' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : 'missing', 'integration' => Plugin::$version, 'manifest' => ElementorSemanticManifest::fingerprint(), 'reader' => hash_file( 'sha256', __FILE__ ), 'active_comparator' => hash_file( 'sha256', __DIR__ . '/NativeElementorActiveScopeComparator.php' ), 'rules' => hash_file( 'sha256', __DIR__ . '/ElementorGraphSemanticRules.php' ), 'breakpoints' => $this->breakpoint_facts(), 'registered' => (object) $registered ) ) );
	}

	private function registered( string $native ): bool {
		$plugin = \Elementor\Plugin::instance();
		if ( in_array( $native, ElementorSemanticManifest::element_identities(), true ) && isset( $plugin->elements_manager ) && is_object( $plugin->elements_manager->get_element_types( $native ) ) ) {
			return true;
		}
		return isset( $plugin->widgets_manager ) && is_object( $plugin->widgets_manager->get_widget_types( $native ) );
	}

	private function public_settings( array $settings, string $native ): object {
		$public = array();
		$text_key = 'heading' === $native ? 'title' : ( 'text-editor' === $native ? 'editor' : ( 'directorist_listings_header' === $native ? 'listings_count_text' : null ) );
		if ( null !== $text_key && is_string( $settings[ $text_key ] ?? null ) && '' !== trim( $settings[ $text_key ] ) && strlen( $settings[ $text_key ] ) <= 2048 && 1 === preg_match( '//u', $settings[ $text_key ] ) && ! preg_match( '/[<>\x00-\x1f\x7f]/', $settings[ $text_key ] ) ) {
			$public[ $text_key ] = $settings[ $text_key ];
		}
		foreach ( array( 'active_directory_type_id', 'default_directory_type_id', 'directory_type_id' ) as $key ) {
			if ( isset( $settings[ $key ] ) && ( is_string( $settings[ $key ] ) || is_int( $settings[ $key ] ) ) && preg_match( '/^[1-9][0-9]{0,18}$/D', (string) $settings[ $key ] ) ) {
				$public[ $key ] = (string) $settings[ $key ];
			}
		}
		foreach ( array( 'view_type', 'active_view_type' ) as $key ) {
			if ( isset( $settings[ $key ] ) && in_array( $settings[ $key ], array( 'grid', 'list', 'map' ), true ) ) {
				$public[ $key ] = $settings[ $key ];
			}
		}
		if ( isset( $settings['display_mode'] ) && in_array( $settings['display_mode'], array( 'default', 'slider', 'map_list' ), true ) ) {
			$public['display_mode'] = $settings['display_mode'];
		}
		$responsive = array();
		foreach ( $this->breakpoint_facts() as $breakpoint ) {
			if ( 'desktop' === $breakpoint->id ) {
				continue;
			}
			foreach ( $settings as $name => $value ) {
				$suffix = '_' . $breakpoint->id;
				if ( is_string( $name ) && str_ends_with( $name, $suffix ) && preg_match( '/^[A-Za-z0-9_][A-Za-z0-9_-]{0,127}$/D', $name ) ) {
					$responsive[] = (object) array( 'control' => substr( $name, 0, -strlen( $suffix ) ), 'breakpoint_id' => $breakpoint->id );
				}
			}
		}
		if ( $responsive ) {
			$public['responsive_controls'] = $responsive;
		}
		return (object) $public;
	}

	private function virtual_node( string $native, string $seed, object $scope ): string {
		$id = 'el-virtual-' . substr( hash( 'sha256', $this->version->source_hash() . '|' . $seed ), 0, 24 );
		$this->nodes[ $id ] = (object) array( 'id' => $id, 'provider_id' => 'directorist-ai', 'native_id' => $native, 'locator' => $this->locator( array( $seed ), $id, array( 'virtual' => $seed ) ), 'scope' => $scope, 'attributes' => new \stdClass(), 'opaque_ref' => null );
		$this->coverage( $seed, $scope, array( $id ) );
		return $id;
	}

	private function locator( array $path, string $native_id, array $element ): object {
		if ( count( $path ) > 32 ) {
			throw new ContractException( 'needs_expansion', 'Elementor native locator exceeds its inspection bound.' );
		}
		return (object) array( 'document' => $this->document, 'snapshot_hash' => hash( 'sha256', $this->version->source_hash() . '|' . implode( '/', $path ) . '|' . $this->canonical->encode( $element ) ), 'slot_path' => $path, 'native_id' => $native_id, 'editor_epoch' => $this->version->editor_epoch() );
	}

	private function scope( ?string $directory_id, ?string $view ): object {
		if ( null === $directory_id && null !== $this->primary_directory ) {
			$directory_id = (string) $this->primary_directory->directory_id;
		}
		return (object) array( 'directory_id' => $directory_id, 'view' => $view, 'breakpoint_id' => null, 'interaction' => 'normal' );
	}

	private function node_id( array $path, object $scope, string $native_id ): string {
		return 'el-node-' . substr( hash( 'sha256', $this->version->source_hash() . '|' . implode( '/', $path ) . '|' . $this->canonical->encode( $scope ) . '|' . $native_id ), 0, 24 );
	}

	private function coverage( string $slot, object $scope, array $ids ): void {
		$key = $slot . '|' . hash( 'sha256', $this->canonical->encode( $scope ) );
		if ( ! isset( $this->coverage[ $key ] ) ) {
			$this->coverage[ $key ] = (object) array( 'slot' => $slot, 'scope' => $scope, 'complete' => true, 'node_ids' => array() );
		}
		$this->coverage[ $key ]->node_ids = array_values( array_unique( array_merge( $this->coverage[ $key ]->node_ids, $ids ) ) );
	}

	private function edge( string $kind, string $source, string $target, object $scope, string $rule, ?int $order, ?string $target_document = null, ?string $source_version = ElementorGraphSemanticRules::REVISION ): object {
		return (object) array( 'kind' => $kind, 'source' => $source, 'target' => $target, 'target_document_key' => $target_document, 'scope' => $scope, 'order' => 'contains' === $kind ? $order : null, 'provenance' => (object) array( 'source_ref' => (object) array( 'kind' => 'source', 'id' => ElementorGraphSemanticRules::SOURCE_ID, 'version' => $source_version ), 'rule_id' => $rule, 'resolver_revision' => ElementorGraphSemanticRules::REVISION ) );
	}

	private function key( object $node ): string {
		return $node->provider_id . '|' . $node->native_id;
	}

	private function document_key( string $ref ): string {
		return 'el-' . substr( hash( 'sha256', get_current_blog_id() . '|' . $ref ), 0, 40 );
	}

	private function omit( string $code, string $path ): void {
		$key = $code . '|' . $path;
		if ( ! isset( $this->omissions[ $key ] ) && count( $this->omissions ) >= 100 ) {
			throw new ContractException( 'needs_expansion', 'Elementor graph omissions exceed their inspection bound.' );
		}
		$this->omissions[ $key ] = (object) array( 'code' => $code, 'path' => $path );
	}

	private function budget(): void {
		if ( count( $this->nodes ) >= self::MAX_NODES || count( $this->edges ) >= self::MAX_EDGES || count( $this->coverage ) >= 200 ) {
			throw new ContractException( 'needs_expansion', 'Elementor graph exceeds its inspection bound.' );
		}
	}

	private function list_array( array $values ): bool {
		return ! $values || array_keys( $values ) === range( 0, count( $values ) - 1 );
	}

	private function reference_completeness( int $post_id ): string {
		// Outgoing targets are enumerated, but this reader does not enumerate the
		// other documents that consume a shared template or global style. An
		// Elementor library document can itself be referenced by other pages,
		// even if it has no outgoing references of its own.
		if ( 'elementor_library' === get_post_type( $post_id ) || $this->references ) {
			return 'partial';
		}
		foreach ( $this->omissions as $omission ) {
			if ( 0 === strpos( $omission->code, 'reference_' ) ) {
				return 'partial';
			}
		}
		return 'complete';
	}
}
