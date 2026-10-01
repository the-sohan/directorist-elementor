<?php
/**
 * Reviewed native assignment of an owned Elementor single-listing template.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment,Squiz.Commenting.FunctionCommentThrowTag,Squiz.Commenting.VariableComment,WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Closed native adapter contract.

use DirectoristAIPro\Builder\BuilderTemplateAssignmentAdapter;
use DirectoristAIPro\Builder\BuilderTemplateDraftSaveGuard;
use DirectoristAIPro\Builder\ElementorEditorSnapshotBinding;
use DirectoristAIPro\Builder\GraphVersion;
use DirectoristAIPro\Validation\ContractException;
use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;

/** A private draft can be assigned only through a separately reviewed operation. */
final class ElementorTemplateAssignmentAdapter implements BuilderTemplateAssignmentAdapter {
	public const MARKER     = '_directorist_ai_elementor_assignment_state';
	private const CONDITION = 'include/directorist_listing/directorist_listing_directory/';
	private const GLOBAL = array(
		'template:taxonomy_category' => array( 'directorist-listing-category-archive', 'directorist_listing_category_archives', 'category' ),
		'template:taxonomy_location' => array( 'directorist-listing-location-archive', 'directorist_listing_location_archives', 'location' ),
		'template:taxonomy_tag'      => array( 'directorist-listing-tag-archive', 'directorist_listing_tag_archives', 'tag' ),
		'template:author_listing'    => array( 'directorist-listing-author-archive', 'directorist_listing_author_archive', 'author' ),
		'template:home_search'       => array( 'directorist-home-search-result', 'directorist_home_search_result', 'home' ),
	);
	private const LIMIT     = 500;
	private const SAVEPOINT = 'dai_elementor_assignment';
	private NativeElementorGraphProvider $reader;

	public function __construct() {
		$this->reader = new NativeElementorGraphProvider();
	}

	public function builder(): string {
		return 'elementor';
	}

	public function inspect( int $draft_id, string $draft_operation_id, int $directory_id ): object {
		$this->validate_identity( $draft_id, $draft_operation_id, $directory_id, false );
		$family = $this->family( $draft_id, $directory_id );
		$before = $this->snapshot( $draft_id );
		if ( 'draft' !== $before->post_status || array() !== $before->conditions || metadata_exists( 'post', $draft_id, self::MARKER ) ) {
			throw new ContractException( 'evidence_stale', 'Owned Elementor template is no longer an unassigned draft.' );
		}
		$inventory = $this->inventory( $draft_id, $directory_id );
		$source_id = (int) $before->post_parent;
		$source    = get_post( $source_id );
		if ( ! $source instanceof \WP_Post || 'draft' !== $source->post_status || ! ElementorEditorSnapshotBinding::matches_saved_document( $source_id, $family->kind, $family->directory ) ) {
			throw new ContractException( 'scope_conflict', 'Source must be an inactive, certified native Elementor template.' );
		}
		$dependency  = $this->hash(
			(object) array(
				'source'            => $this->reader->read_saved_bundle_for_post( $source_id ),
				'directory'         => $inventory->directory,
				'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
				'pro_version'       => defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : '',
				'condition'         => $family->condition,
			)
		);
		$before_hash = $this->hash( $before );
		$impact_hash = $this->hash(
			(object) array(
				'consumers' => $inventory->consumers,
				'templates' => $inventory->templates,
				'directory' => $inventory->directory,
			)
		);
		return (object) array(
			'builder'         => 'elementor',
			'draft_id'        => $draft_id,
			'source_id'       => $source_id,
			'directory_id'    => $directory_id,
			'native_kind'     => $family->kind,
			'before_hash'     => $before_hash,
			'impact_hash'     => $impact_hash,
			'dependency_hash' => $dependency,
			'inventory_hash'  => $this->hash( $inventory->templates ),
			'consumer_ids'    => array_map( static fn( object $consumer ): string => isset( $consumer->ref ) ? $consumer->ref : 'post:' . $consumer->id, $inventory->consumers ),
			'consumer_count'  => count( $inventory->consumers ),
			'before_native'   => (object) array(
				'post_status'   => 'draft',
				'conditions'    => array(),
				'snapshot_hash' => $before_hash,
				'source_hash'   => hash( 'sha256', $this->reader->read_saved_bundle_for_post( $source_id ) ),
			),
		);
	}

	public function assign( int $draft_id, string $draft_operation_id, int $directory_id, string $operation_id, string $before_hash, string $impact_hash, callable $pre_commit ): object {
		GraphVersion::identifier( $operation_id );
		return $this->with_lock(
			$draft_id,
			function () use ( $draft_id, $draft_operation_id, $directory_id, $operation_id, $before_hash, $impact_hash, $pre_commit ): object {
				$inspection = $this->inspect( $draft_id, $draft_operation_id, $directory_id );
				$this->assert_hashes( $inspection, $before_hash, $impact_hash );
				$this->begin_native_write( $draft_id );
				try {
					clean_post_cache( $draft_id );
					$inspection = $this->inspect( $draft_id, $draft_operation_id, $directory_id );
					$this->assert_hashes( $inspection, $before_hash, $impact_hash );
					$pre_commit();
					$family    = $this->family( $draft_id, $directory_id );
					$condition = $family->condition;
					$manager   = $this->conditions_manager();
					if ( ! $manager->save_conditions( $draft_id, array( $family->path ) ) ) {
						throw new ContractException( 'native_write_failed', 'Elementor rejected the reviewed template condition.' );
					}
					$result = BuilderTemplateDraftSaveGuard::publish_reviewed(
						$draft_id,
						static fn() => wp_update_post(
							array(
								'ID'          => $draft_id,
								'post_status' => 'publish',
							),
							true
						)
					);
					if ( is_wp_error( $result ) || $draft_id !== $result ) {
						throw new ContractException( 'native_write_failed', 'Elementor template publication was rejected.' );
					}
					// Pro's first regeneration ran while this post was still a draft.
					$manager->get_cache()->regenerate();
					$manager->clear_location_cache();
					clean_post_cache( $draft_id );
					$after = $this->snapshot( $draft_id );
					if ( 'publish' !== $after->post_status || array( $condition ) !== $after->conditions || $after->post_parent !== $inspection->source_id || ! hash_equals( (string) get_post_meta( $draft_id, '_directorist_ai_elementor_draft_content_hash', true ), hash( 'sha256', (string) get_post_meta( $draft_id, '_elementor_data', true ) ) ) ) {
						throw new ContractException( 'native_write_failed', 'Elementor template assignment readback differs from review.' );
					}
					$after_hash = $this->hash( $after );
					$marker     = array(
						'state'              => 'assigned',
						'operation_id'       => $operation_id,
						'draft_operation_id' => $draft_operation_id,
						'source_id'          => $inspection->source_id,
						'directory_id'       => $directory_id,
						'condition'          => $condition,
						'before_hash'        => $before_hash,
						'after_hash'         => $after_hash,
						'impact_hash'        => $impact_hash,
					);
					update_post_meta( $draft_id, self::MARKER, $marker );
					if ( get_post_meta( $draft_id, self::MARKER, true ) !== $marker || ! hash_equals( $impact_hash, $this->current_impact( $draft_id, $directory_id ) ) ) {
						throw new ContractException( 'native_write_failed', 'Elementor assignment marker or impact changed during write.' );
					}
					$this->commit_native_write();
					clean_post_cache( $draft_id );
					if ( ! hash_equals( $after_hash, $this->hash( $this->snapshot( $draft_id ) ) ) || ! hash_equals( $impact_hash, $this->current_impact( $draft_id, $directory_id ) ) ) {
						return $this->receipt( 'unknown', $draft_id, $inspection->source_id, $operation_id, $before_hash, '', $impact_hash, 'native_state_changed_after_commit' );
					}
					return $this->receipt( 'succeeded', $draft_id, $inspection->source_id, $operation_id, $before_hash, $after_hash, $impact_hash, null );
				} catch ( \Throwable $error ) {
					$this->rollback_native_write();
					return $this->receipt( 'unknown', $draft_id, $inspection->source_id, $operation_id, $before_hash, '', $impact_hash, $error instanceof ContractException ? $error->error_code() : 'native_write_uncertain' );
				}
			}
		);
	}

	public function reconcile( int $draft_id, string $draft_operation_id, int $directory_id, string $operation_id, string $before_hash, string $impact_hash ): object {
		$this->validate_identity( $draft_id, $draft_operation_id, $directory_id, true );
		$marker    = get_post_meta( $draft_id, self::MARKER, true );
		$source_id = (int) get_post( $draft_id )->post_parent;
		if ( ! is_array( $marker ) || 'assigned' !== ( $marker['state'] ?? null ) || $operation_id !== ( $marker['operation_id'] ?? null ) || $before_hash !== ( $marker['before_hash'] ?? null ) || $impact_hash !== ( $marker['impact_hash'] ?? null ) || $draft_operation_id !== ( $marker['draft_operation_id'] ?? null ) || $directory_id !== ( $marker['directory_id'] ?? null ) || $source_id !== ( $marker['source_id'] ?? null ) ) {
			return $this->receipt( 'unknown', $draft_id, $source_id, $operation_id, $before_hash, '', $impact_hash, 'native_marker_absent' );
		}
		$after = $this->snapshot( $draft_id );
		if ( 'publish' !== $after->post_status || array( $this->family( $draft_id, $directory_id )->condition ) !== $after->conditions || ! hash_equals( (string) $marker['after_hash'], $this->hash( $after ) ) || ! hash_equals( $impact_hash, $this->current_impact( $draft_id, $directory_id ) ) ) {
			return $this->receipt( 'unknown', $draft_id, $source_id, $operation_id, $before_hash, '', $impact_hash, 'native_state_changed' );
		}
		return $this->receipt( 'succeeded', $draft_id, $source_id, $operation_id, $before_hash, $marker['after_hash'], $impact_hash, null );
	}

	public function restore( int $draft_id, string $draft_operation_id, int $directory_id, string $assignment_operation_id, string $restoration_operation_id, string $expected_after_hash, string $impact_hash, object $before_native, callable $pre_commit ): object {
		GraphVersion::identifier( $restoration_operation_id );
		return $this->with_lock(
			$draft_id,
			function () use ( $draft_id, $draft_operation_id, $directory_id, $assignment_operation_id, $restoration_operation_id, $expected_after_hash, $impact_hash, $before_native, $pre_commit ): object {
				$this->assert_restore_ready( $draft_id, $draft_operation_id, $directory_id, $assignment_operation_id, $expected_after_hash, $impact_hash, $before_native );
				$this->begin_native_write( $draft_id );
				try {
					clean_post_cache( $draft_id );
					$marker = $this->assert_restore_ready( $draft_id, $draft_operation_id, $directory_id, $assignment_operation_id, $expected_after_hash, $impact_hash, $before_native );
					$pre_commit();
					$saved = wp_update_post(
						array(
							'ID'          => $draft_id,
							'post_status' => 'draft',
						),
						true
					);
					if ( is_wp_error( $saved ) || $draft_id !== $saved ) {
						throw new ContractException( 'native_write_failed', 'Elementor template deactivation was rejected.' );
					}
					$this->conditions_manager()->save_conditions( $draft_id, array() );
					clean_post_cache( $draft_id );
					$after = $this->snapshot( $draft_id );
					if ( 'draft' !== $after->post_status || array() !== $after->conditions ) {
						throw new ContractException( 'native_write_failed', 'Elementor template condition remained active after restoration.' );
					}
					$after_hash = $this->hash( $after );
					$restored   = array(
						'state'                    => 'restored',
						'operation_id'             => $assignment_operation_id,
						'restoration_operation_id' => $restoration_operation_id,
						'draft_operation_id'       => $draft_operation_id,
						'source_id'                => $marker['source_id'],
						'directory_id'             => $directory_id,
						'before_hash'              => $expected_after_hash,
						'after_hash'               => $after_hash,
						'impact_hash'              => $impact_hash,
					);
					update_post_meta( $draft_id, self::MARKER, $restored );
					if ( get_post_meta( $draft_id, self::MARKER, true ) !== $restored || ! hash_equals( $impact_hash, $this->current_impact( $draft_id, $directory_id ) ) ) {
						throw new ContractException( 'native_write_failed', 'Elementor template restoration readback changed.' );
					}
					$this->commit_native_write();
					clean_post_cache( $draft_id );
					if ( ! hash_equals( $after_hash, $this->hash( $this->snapshot( $draft_id ) ) ) || ! hash_equals( $impact_hash, $this->current_impact( $draft_id, $directory_id ) ) ) {
						return $this->receipt( 'unknown', $draft_id, $marker['source_id'], $restoration_operation_id, $expected_after_hash, '', $impact_hash, 'native_state_changed_after_commit' );
					}
					return $this->receipt( 'succeeded', $draft_id, $marker['source_id'], $restoration_operation_id, $expected_after_hash, $after_hash, $impact_hash, null );
				} catch ( \Throwable $error ) {
					$this->rollback_native_write();
					return $this->receipt( 'unknown', $draft_id, (int) get_post( $draft_id )->post_parent, $restoration_operation_id, $expected_after_hash, '', $impact_hash, $error instanceof ContractException ? $error->error_code() : 'native_write_uncertain' );
				}
			}
		);
	}

	public function reconcile_restore( int $draft_id, string $draft_operation_id, int $directory_id, string $assignment_operation_id, string $restoration_operation_id, string $expected_after_hash, string $impact_hash, object $before_native ): object {
		$this->validate_identity( $draft_id, $draft_operation_id, $directory_id, true );
		$marker    = get_post_meta( $draft_id, self::MARKER, true );
		$source_id = (int) get_post( $draft_id )->post_parent;
		if ( ! is_array( $marker ) || 'restored' !== ( $marker['state'] ?? null ) || $assignment_operation_id !== ( $marker['operation_id'] ?? null ) || $restoration_operation_id !== ( $marker['restoration_operation_id'] ?? null ) || $expected_after_hash !== ( $marker['before_hash'] ?? null ) || $impact_hash !== ( $marker['impact_hash'] ?? null ) || $draft_operation_id !== ( $marker['draft_operation_id'] ?? null ) || $directory_id !== ( $marker['directory_id'] ?? null ) || $source_id !== ( $marker['source_id'] ?? null ) || 'draft' !== ( $before_native->post_status ?? null ) || array() !== ( $before_native->conditions ?? null ) ) {
			return $this->receipt( 'unknown', $draft_id, $source_id, $restoration_operation_id, $expected_after_hash, '', $impact_hash, 'native_marker_absent' );
		}
		$after = $this->snapshot( $draft_id );
		if ( 'draft' !== $after->post_status || array() !== $after->conditions || ! hash_equals( (string) $marker['after_hash'], $this->hash( $after ) ) || ! hash_equals( $impact_hash, $this->current_impact( $draft_id, $directory_id ) ) ) {
			return $this->receipt( 'unknown', $draft_id, $source_id, $restoration_operation_id, $expected_after_hash, '', $impact_hash, 'native_state_changed' );
		}
		return $this->receipt( 'succeeded', $draft_id, $source_id, $restoration_operation_id, $expected_after_hash, $marker['after_hash'], $impact_hash, null );
	}

	private function validate_identity( int $draft_id, string $operation, int $directory_id, bool $assigned ): void {
		GraphVersion::identifier( $operation );
		$post      = get_post( $draft_id );
		$source    = $post instanceof \WP_Post ? get_post( (int) $post->post_parent ) : null;
		$family    = $this->family( $draft_id, $directory_id );
		$type      = $family->type;
		$post_type = get_post_type_object( 'elementor_library' );
		if ( ! $post instanceof \WP_Post || ! $source instanceof \WP_Post || ! $post_type instanceof \WP_Post_Type || 'elementor_library' !== $post->post_type || 'elementor_library' !== $source->post_type || ! in_array( $post->post_status, $assigned ? array( 'draft', 'publish' ) : array( 'draft' ), true ) || get_current_user_id() !== (int) $post->post_author || ! current_user_can( 'edit_post', $draft_id ) || ! current_user_can( 'edit_post', $source->ID ) || ! current_user_can( $post_type->cap->publish_posts ) || ! current_user_can( 'edit_theme_options' ) || $operation !== get_post_meta( $draft_id, '_directorist_ai_elementor_draft_operation', true ) || $family->kind !== get_post_meta( $draft_id, '_directorist_ai_elementor_draft_kind', true ) || (string) $source->ID !== (string) get_post_meta( $draft_id, '_directorist_ai_elementor_draft_source_page', true ) || $type !== get_post_meta( $draft_id, '_elementor_template_type', true ) || $type !== get_post_meta( $source->ID, '_elementor_template_type', true ) || 'builder' !== get_post_meta( $draft_id, '_elementor_edit_mode', true ) || 'on' === get_post_meta( $draft_id, '_et_pb_use_builder', true ) || ( ! $assigned && ! hash_equals( (string) get_post_meta( $draft_id, '_directorist_ai_elementor_draft_content_hash', true ), hash( 'sha256', (string) get_post_meta( $draft_id, '_elementor_data', true ) ) ) ) ) {
			throw new ContractException( 'evidence_stale', 'Owned Elementor template stage or author authority changed.' );
		}
		if ( ! hash_equals( (string) get_post_meta( $draft_id, '_directorist_ai_elementor_draft_source_hash', true ), hash( 'sha256', $this->reader->read_saved_bundle_for_post( $source->ID ) ) ) ) {
			throw new ContractException( 'stale_version', 'Original Elementor template changed after the private draft was created.' );
		}
		if ( ! class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ) || ! class_exists( '\\Elementor\\Plugin' ) ) {
			throw new ContractException( 'unsupported_dependency', 'Elementor Theme Builder is unavailable.' );
		}
		$document = \Elementor\Plugin::instance()->documents->get( $draft_id );
		if ( ! $document instanceof \Elementor\Core\Base\Document || ! $document->is_editable_by_current_user() || $type !== $document->get_name() || $family->location !== $document->get_location() ) {
			throw new ContractException( 'unsupported_dependency', 'Owned Elementor template document is unavailable.' );
		}
	}

	/** Resolve only the staged native kind and its fixed Theme Builder condition. */
	private function family( int $draft_id, int $directory_id ): object {
		$kind = get_post_meta( $draft_id, '_directorist_ai_elementor_draft_kind', true );
		if ( 'template:single_listing' === $kind && 0 < $directory_id ) {
			$path = array( 'include', 'directorist_listing', 'directorist_listing_directory', (string) $directory_id );
			return (object) array( 'kind' => $kind, 'type' => 'directorist-single-listing-directory-' . $directory_id, 'condition' => implode( '/', $path ), 'path' => $path, 'directory' => $directory_id, 'location' => 'single', 'consumer' => 'post' );
		}
		if ( 0 === $directory_id && is_string( $kind ) && isset( self::GLOBAL[ $kind ] ) ) {
			list( $type, $root, $consumer ) = self::GLOBAL[ $kind ];
			$path = array( 'include', $root );
			return (object) array( 'kind' => $kind, 'type' => $type, 'condition' => implode( '/', $path ), 'path' => $path, 'directory' => null, 'location' => 'archive', 'consumer' => $consumer );
		}
		throw new ContractException( 'scope_conflict', 'Only exact native Elementor single or global route templates can be assigned.' );
	}

	private function assert_restore_ready( int $draft_id, string $draft_operation_id, int $directory_id, string $assignment_operation_id, string $expected_after_hash, string $impact_hash, object $before_native ): array {
		$this->validate_identity( $draft_id, $draft_operation_id, $directory_id, true );
		$marker    = get_post_meta( $draft_id, self::MARKER, true );
		$source_id = (int) get_post( $draft_id )->post_parent;
		if ( ! is_array( $marker ) || 'assigned' !== ( $marker['state'] ?? null ) || $assignment_operation_id !== ( $marker['operation_id'] ?? null ) || $expected_after_hash !== ( $marker['after_hash'] ?? null ) || $impact_hash !== ( $marker['impact_hash'] ?? null ) || $source_id !== ( $marker['source_id'] ?? null ) || $directory_id !== ( $marker['directory_id'] ?? null ) || $draft_operation_id !== ( $marker['draft_operation_id'] ?? null ) || 'draft' !== ( $before_native->post_status ?? null ) || array() !== ( $before_native->conditions ?? null ) || ( $before_native->snapshot_hash ?? null ) !== ( $marker['before_hash'] ?? null ) || ! hash_equals( (string) ( $before_native->source_hash ?? '' ), hash( 'sha256', $this->reader->read_saved_bundle_for_post( $source_id ) ) ) || ! hash_equals( $expected_after_hash, $this->hash( $this->snapshot( $draft_id ) ) ) || ! hash_equals( $impact_hash, $this->current_impact( $draft_id, $directory_id ) ) ) {
			throw new ContractException( 'evidence_stale', 'Elementor assignment or private inverse changed before restoration.' );
		}
		return $marker;
	}

	private function assert_hashes( object $inspection, string $before_hash, string $impact_hash ): void {
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $before_hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $impact_hash ) || ! hash_equals( $inspection->before_hash, $before_hash ) || ! hash_equals( $inspection->impact_hash, $impact_hash ) ) {
			throw new ContractException( 'stale_version', 'Elementor assignment review or affected consumers changed.' );
		}
	}

	private function snapshot( int $draft_id ): object {
		$bundle = json_decode( $this->reader->read_saved_bundle_for_post( $draft_id ) );
		if ( ! $bundle instanceof \stdClass ) {
			throw new ContractException( 'unsupported_contract', 'Elementor native snapshot is unavailable.' );
		}
		$conditions = get_post_meta( $draft_id, '_elementor_conditions', true );
		if ( ! in_array( $conditions, array( '', array() ), true ) && ( ! is_array( $conditions ) || count( $conditions ) > 8 || array_filter( $conditions, 'is_string' ) !== $conditions ) ) {
			throw new ContractException( 'scope_conflict', 'Elementor native conditions are not a bounded list.' );
		}
		$bundle->conditions = is_array( $conditions ) ? array_values( $conditions ) : array();
		return $bundle;
	}

	private function inventory( int $draft_id, int $directory_id ): object {
		$family = $this->family( $draft_id, $directory_id );
		if ( 'template:single_listing' !== $family->kind ) {
			return $this->global_inventory( $draft_id, $family );
		}
		global $wpdb;
		$bridge   = DirectoristBridge::get_instance();
		$taxonomy = $bridge->get_directory_taxonomy();
		$term     = get_term( $directory_id, $taxonomy );
		if ( ! $term instanceof \WP_Term || (int) $term->term_id !== $directory_id ) {
			throw new ContractException( 'evidence_stale', 'Directory type is unavailable.' );
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} r ON r.object_id=p.ID INNER JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id=r.term_taxonomy_id WHERE p.post_type=%s AND p.post_status='publish' AND t.taxonomy=%s AND t.term_id=%d ORDER BY p.ID LIMIT %d", $bridge->get_listing_post_type(), $taxonomy, $directory_id, self::LIMIT + 1 ) );
		if ( '' !== $wpdb->last_error || count( $ids ) > self::LIMIT ) {
			throw new ContractException( 'incomplete_graph', 'Single-listing consumer inventory exceeds its certified bound.' );
		}
		$consumers = array();
		foreach ( $ids as $id ) {
			$post  = get_post( (int) $id );
			$terms = wp_get_post_terms( (int) $id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! $post instanceof \WP_Post || is_wp_error( $terms ) ) {
				throw new ContractException( 'incomplete_graph', 'Single-listing consumer cannot be fully read.' );
			}
			sort( $terms, SORT_NUMERIC );
			if ( array( $directory_id ) !== $terms || (string) $directory_id !== (string) get_post_meta( (int) $id, '_directory_type', true ) ) {
				throw new ContractException( 'incomplete_graph', 'Listing directory and native primary marker disagree.' );
			}
			$consumers[] = (object) array(
				'id'       => (int) $id,
				'modified' => $post->post_modified_gmt,
				'terms'    => $terms,
			);
		}
		$template_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status=%s AND ID<>%d ORDER BY ID LIMIT %d", 'elementor_library', 'publish', $draft_id, self::LIMIT + 1 ) );
		if ( '' !== $wpdb->last_error || count( $template_ids ) > self::LIMIT ) {
			throw new ContractException( 'incomplete_graph', 'Active Elementor template inventory exceeds its certified bound.' );
		}
		$templates = array();
		foreach ( $template_ids as $id ) {
			$id       = (int) $id;
			$document = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_document( $id );
			if ( ! is_object( $document ) || ! method_exists( $document, 'get_location' ) || 'single' !== $document->get_location() ) {
				continue;
			}
			$conditions = get_post_meta( $id, '_elementor_conditions', true );
			if ( ! is_array( $conditions ) || count( $conditions ) > 8 || array_filter( $conditions, 'is_string' ) !== $conditions ) {
				throw new ContractException( 'incomplete_graph', 'Active Elementor single-template conditions are unverified.' );
			}
			$template_type = (string) get_post_meta( $id, '_elementor_template_type', true );
			foreach ( $conditions as $condition ) {
				if ( str_starts_with( $condition, 'include/' ) ) {
					$other_directory = preg_match( '/^include\/directorist_listing\/directorist_listing_directory\/([1-9][0-9]*)$/D', $condition, $match ) ? (int) $match[1] : 0;
					$other_term = 0 < $other_directory ? get_term( $other_directory, $taxonomy ) : null;
					$disjoint = 0 < $other_directory && $directory_id !== $other_directory && 'directorist-single-listing-directory-' . $other_directory === $template_type && $other_term instanceof \WP_Term;
					if ( ! $disjoint && ! in_array( $condition, array( 'include/singular/page', 'include/singular/post' ), true ) ) {
						throw new ContractException( 'scope_conflict', 'An active single template may already serve this listing directory.' );
					}
				}
			}
			$templates[] = (object) array(
				'id'         => $id,
				'type'       => $template_type,
				'conditions' => $conditions,
				'modified'   => get_post( $id )->post_modified_gmt,
			);
		}
		return (object) array(
			'directory' => (object) array(
				'id'               => $directory_id,
				'taxonomy'         => $taxonomy,
				'slug'             => $term->slug,
				'name'             => $term->name,
				'term_taxonomy_id' => $term->term_taxonomy_id,
				'count'            => $term->count,
			),
			'consumers' => $consumers,
			'templates' => $templates,
		);
	}

	/** Bound the actual global routes and the active native archive precedence graph. */
	private function global_inventory( int $draft_id, object $family ): object {
		global $wpdb;
		$bridge = DirectoristBridge::get_instance();
		$consumers = array();
		if ( in_array( $family->consumer, array( 'category', 'location', 'tag' ), true ) ) {
			$taxonomy = array( 'category' => $bridge->get_category_taxonomy(), 'location' => $bridge->get_location_taxonomy(), 'tag' => $bridge->get_tag_taxonomy() )[ $family->consumer ];
			if ( ! taxonomy_exists( $taxonomy ) ) {
				throw new ContractException( 'unsupported_dependency', 'Directorist archive taxonomy is unavailable.' );
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id,t.slug,t.name,tt.term_taxonomy_id,tt.parent,tt.count FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE tt.taxonomy=%s ORDER BY t.term_id LIMIT %d", $taxonomy, self::LIMIT + 1 ), ARRAY_A );
			if ( '' !== $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > self::LIMIT ) {
				throw new ContractException( 'incomplete_graph', 'Native taxonomy archive routes exceed the certified bound.' );
			}
			foreach ( $rows as $row ) {
				$consumers[] = (object) array( 'ref' => 'term:' . $taxonomy . ':' . (int) $row['term_id'], 'slug' => $row['slug'], 'name' => $row['name'], 'term_taxonomy_id' => (int) $row['term_taxonomy_id'], 'parent' => (int) $row['parent'], 'count' => (int) $row['count'] );
			}
		} elseif ( 'author' === $family->consumer ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID,user_nicename,user_registered,user_status FROM {$wpdb->users} ORDER BY ID LIMIT %d", self::LIMIT + 1 ), ARRAY_A );
			if ( '' !== $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > self::LIMIT ) {
				throw new ContractException( 'incomplete_graph', 'Native author profile routes exceed the certified bound.' );
			}
			foreach ( $rows as $row ) {
				$consumers[] = (object) array( 'ref' => 'author:' . (int) $row['ID'], 'slug' => $row['user_nicename'], 'registered' => $row['user_registered'], 'status' => (int) $row['user_status'] );
			}
		} else {
			$consumers[] = (object) array( 'ref' => 'route:home-search', 'home' => home_url( '/' ), 'query_arg' => DirectoristBridge::HOME_SEARCH_RESULT_QUERY_ARG );
		}
		$template_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status=%s AND ID<>%d ORDER BY ID LIMIT %d", 'elementor_library', 'publish', $draft_id, self::LIMIT + 1 ) );
		if ( '' !== $wpdb->last_error || count( $template_ids ) > self::LIMIT ) {
			throw new ContractException( 'incomplete_graph', 'Active Elementor template inventory exceeds the certified bound.' );
		}
		$templates = array();
		foreach ( $template_ids as $id ) {
			$id = (int) $id;
			$document = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_document( $id );
			if ( ! is_object( $document ) || ! method_exists( $document, 'get_location' ) || 'archive' !== $document->get_location() ) {
				continue;
			}
			$conditions = get_post_meta( $id, '_elementor_conditions', true );
			if ( ! is_array( $conditions ) || count( $conditions ) > 8 || array_filter( $conditions, 'is_string' ) !== $conditions ) {
				throw new ContractException( 'incomplete_graph', 'Active Elementor archive conditions are unverified.' );
			}
			$type = (string) get_post_meta( $id, '_elementor_template_type', true );
			if ( $type === $family->type ) {
				throw new ContractException( 'scope_conflict', 'An active native template already serves this global route family.' );
			}
			foreach ( $conditions as $condition ) {
				if ( ! in_array( $condition, array( 'include/directorist_listing_category_archives', 'include/directorist_listing_location_archives', 'include/directorist_listing_tag_archives', 'include/directorist_listing_author_archive' ), true ) || $condition === $family->condition || 'home' === $family->consumer ) {
					throw new ContractException( 'scope_conflict', 'Existing native archive condition may overlap the reviewed global route.' );
				}
			}
			$templates[] = (object) array( 'id' => $id, 'type' => $type, 'conditions' => $conditions, 'modified' => get_post( $id )->post_modified_gmt );
		}
		return (object) array( 'directory' => (object) array( 'id' => 0, 'kind' => $family->kind, 'condition' => $family->condition ), 'consumers' => $consumers, 'templates' => $templates );
	}

	private function current_impact( int $draft_id, int $directory_id ): string {
		$inventory = $this->inventory( $draft_id, $directory_id );
		return $this->hash(
			(object) array(
				'consumers' => $inventory->consumers,
				'templates' => $inventory->templates,
				'directory' => $inventory->directory,
			)
		);
	}

	private function conditions_manager(): object {
		$module  = \ElementorPro\Modules\ThemeBuilder\Module::instance();
		$manager = is_object( $module ) ? $module->get_conditions_manager() : null;
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'save_conditions' ) ) {
			throw new ContractException( 'unsupported_dependency', 'Elementor Theme Builder condition manager is unavailable.' );
		}
		return $manager;
	}

	private function with_lock( int $draft_id, callable $callback ): object {
		global $wpdb;
		$lock = 'dai-el-assign-' . get_current_blog_id() . '-' . $draft_id;
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			throw new ContractException( 'busy', 'Elementor template assignment is already in progress.' );
		}
		try {
			return $callback();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private function begin_native_write( int $draft_id ): void {
		global $wpdb;
		$engines = $wpdb->get_col( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (%s,%s,%s,%s)', $wpdb->posts, $wpdb->postmeta, $wpdb->term_relationships, $wpdb->options ) );
		if ( '' !== $wpdb->last_error || 4 !== count( $engines ) || array_filter( $engines, static fn( string $engine ): bool => 'innodb' !== strtolower( $engine ) ) ) {
			throw new ContractException( 'unsupported_dependency', 'Elementor assignment requires transactional native tables.' );
		}
		if ( false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) || false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new ContractException( 'unsupported_dependency', 'Elementor assignment could not begin its native transaction.' );
		}
		if ( false === $wpdb->query( $wpdb->prepare( 'SAVEPOINT %i', self::SAVEPOINT ) ) || false === $wpdb->query( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $draft_id ) ) || false === $wpdb->query( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d FOR UPDATE", $draft_id ) ) || false === $wpdb->query( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE", 'elementor_pro_theme_builder_conditions' ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			throw new ContractException( 'storage_error', 'Elementor assignment could not lock its native draft.' );
		}
	}

	private function commit_native_write(): void {
		global $wpdb;
		if ( false === $wpdb->query( $wpdb->prepare( 'RELEASE SAVEPOINT %i', self::SAVEPOINT ) ) || false === $wpdb->query( 'COMMIT' ) ) {
			throw new ContractException( 'storage_error', 'Elementor assignment transaction commit is unverified.' );
		}
	}

	private function rollback_native_write(): void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
		wp_cache_delete( 'elementor_pro_theme_builder_conditions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		if ( class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ) ) {
			$manager = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();
			$manager->get_cache()->refresh();
			$manager->clear_location_cache();
		}
	}

	private function hash( $value ): string {
		$json = wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION );
		if ( ! is_string( $json ) || strlen( $json ) > 4194304 ) {
			throw new ContractException( 'needs_expansion', 'Elementor assignment snapshot exceeds its bound.' );
		}
		return hash( 'sha256', $json );
	}

	private function receipt( string $state, int $draft_id, int $source_id, string $operation_id, string $before_hash, string $after_hash, string $impact_hash, ?string $error_code ): object {
		return (object) array(
			'state'        => $state,
			'draft_id'     => $draft_id,
			'source_id'    => $source_id,
			'operation_id' => $operation_id,
			'before_hash'  => $before_hash,
			'after_hash'   => $after_hash,
			'impact_hash'  => $impact_hash,
			'error_code'   => $error_code,
		);
	}
}
