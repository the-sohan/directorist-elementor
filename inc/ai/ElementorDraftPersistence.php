<?php
/**
 * Native Elementor save and marker-only reconciliation for one private page.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Generic.Formatting.MultipleStatementAlignment,Squiz.Commenting.FunctionComment,Squiz.Commenting.FunctionCommentThrowTag,Squiz.Commenting.VariableComment,WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Exact native effect boundary.

use DirectoristAIPro\Builder\GraphVersion;
use DirectoristAIPro\Validation\ContractException;

/** This helper is invoked only by the trusted reviewed effect handler. */
final class ElementorDraftPersistence {
	private const OPERATION_META = '_directorist_ai_elementor_draft_operation';
	private const SOURCE_META = '_directorist_ai_elementor_draft_source_page';
	private const SOURCE_HASH_META = '_directorist_ai_elementor_draft_source_hash';
	private const CONTENT_HASH_META = '_directorist_ai_elementor_draft_content_hash';
	private ElementorDraftSerializer $serializer;
	private NativeElementorGraphProvider $reader;

	public function __construct() {
		$this->serializer = new ElementorDraftSerializer();
		$this->reader = new NativeElementorGraphProvider();
	}

	public function stage( int $source_page_id, string $source_content, object $graph, array $changes, string $operation_id, callable $pre_commit ): object {
		GraphVersion::identifier( $operation_id );
		$this->authorize_source( $source_page_id, $source_content, $graph );
		$draft = $this->serializer->serialize( $source_content, $graph, $changes );
		global $wpdb;
		$lock = 'dai-el-draft-' . substr( hash( 'sha256', get_current_blog_id() . '|' . $operation_id ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			throw new ContractException( 'busy', 'Private Elementor draft operation is already being saved.' );
		}
		try {
			return $this->persist( $source_page_id, $source_content, $graph, $changes, $operation_id, $draft, $pre_commit );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public function reconcile( int $source_page_id, string $source_hash, string $draft_content_hash, string $operation_id ): object {
		GraphVersion::identifier( $operation_id );
		if ( 1 > $source_page_id || ! preg_match( '/^[a-f0-9]{64}$/D', $source_hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $draft_content_hash ) || ! current_user_can( 'edit_post', $source_page_id ) ) {
			throw new ContractException( 'unauthorized', 'Elementor draft reconciliation requires source edit authority.' );
		}
		try {
			$existing = $this->existing( $operation_id, $source_page_id, $source_hash, $draft_content_hash );
		} catch ( ContractException $error ) {
			return $this->receipt( 'unknown', null, $source_hash, $draft_content_hash, 'cleanup_unverified', $error->error_code() );
		}
		return null === $existing ? $this->receipt( 'unknown', null, $source_hash, $draft_content_hash, 'cleanup_unverified', 'native_marker_absent' ) : $existing;
	}

	private function authorize_source( int $source_page_id, string $source_content, object $graph ): void {
		$page_type = get_post_type_object( 'page' );
		$post = 0 < $source_page_id ? get_post( $source_page_id ) : null;
		if ( 'elementor' !== ( $graph->document->builder ?? null ) || 'page' !== ( $graph->document->native_kind ?? null ) || ( $graph->document->native_id ?? null ) !== 'post:' . $source_page_id || ! $page_type instanceof \WP_Post_Type || ! $post instanceof \WP_Post || 'page' !== $post->post_type || ! current_user_can( 'edit_post', $source_page_id ) || ! current_user_can( $page_type->cap->create_posts ) || ! hash_equals( (string) ( $graph->version->source_hash ?? '' ), hash( 'sha256', $source_content ) ) || ! hash_equals( $source_content, $this->reader->read_saved_bundle_for_post( $source_page_id ) ) ) {
			throw new ContractException( 'stale_version', 'Elementor saved source or draft creation authority changed.' );
		}
		$document = \Elementor\Plugin::instance()->documents->get( $source_page_id );
		if ( ! $document instanceof \Elementor\Core\Base\Document || ! $document->is_editable_by_current_user() ) {
			throw new ContractException( 'unauthorized', 'Elementor source document is unavailable to the current author.' );
		}
	}

	private function persist( int $source_page_id, string $source_content, object $graph, array $changes, string $operation_id, object $draft, callable $pre_commit ): object {
		$source_hash = hash( 'sha256', $source_content );
		try {
			$existing = $this->existing( $operation_id, $source_page_id, $source_hash, $draft->content_hash );
		} catch ( ContractException $error ) {
			return $this->receipt( 'unknown', null, $source_hash, $draft->content_hash, 'cleanup_unverified', $error->error_code() );
		}
		if ( null !== $existing ) {
			return $existing;
		}
		$this->authorize_source( $source_page_id, $source_content, $graph );
		$pre_commit();
		$this->authorize_source( $source_page_id, $source_content, $graph );
		$source = get_post( $source_page_id );
		if ( ! $source instanceof \WP_Post ) {
			throw new ContractException( 'stale_version', 'Elementor source disappeared before native draft insertion.' );
		}
		try {
			$created = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => 'page',
						'post_status'  => 'draft',
						'post_title'   => 'Private Elementor draft ' . substr( hash( 'sha256', $operation_id ), 0, 12 ),
						'post_author'  => get_current_user_id(),
						'post_parent'  => $source_page_id,
						'post_content' => $source->post_content,
						'meta_input'   => array(
							self::OPERATION_META    => $operation_id,
							self::SOURCE_META       => (string) $source_page_id,
							self::SOURCE_HASH_META  => $source_hash,
							self::CONTENT_HASH_META => $draft->content_hash,
							'_elementor_edit_mode'  => 'builder',
						),
					)
				),
				true
			);
		} catch ( \Throwable $error ) {
			return $this->uncertain( $operation_id, $source_page_id, $source_hash, $draft->content_hash );
		}
		if ( is_wp_error( $created ) || ! is_int( $created ) || 1 > $created ) {
			return $this->receipt( 'failed', null, $source_hash, $draft->content_hash, 'no_post', 'native_insert_rejected' );
		}
		try {
			$document = \Elementor\Plugin::instance()->documents->get( $created );
			$tree = json_decode( $draft->content, true, 48, JSON_THROW_ON_ERROR );
			$saved = $document instanceof \Elementor\Core\Base\Document && true === $document->save( array( 'elements' => $tree ) );
			// Complete native JSON-meta migrations on this owned draft before publishing its receipt/version.
			// Readback below still requires exactly the compiled data; an actual migration cannot silently alter it.
			$saved = $saved && is_array( $document->get_elements_raw_data() );
		} catch ( \Throwable $error ) {
			$saved = false;
		}
		$post = get_post( $created );
		try {
			$source_unchanged = hash_equals( $source_content, $this->reader->read_saved_bundle_for_post( $source_page_id ) );
		} catch ( \Throwable $error ) {
			$source_unchanged = false;
		}
		try {
			$recompiled = $this->serializer->serialize( $source_content, $graph, $changes );
			$dependency_unchanged = null === ( $draft->dependency_revision ?? null ) ? null === ( $recompiled->dependency_revision ?? null ) : is_string( $recompiled->dependency_revision ?? null ) && hash_equals( $draft->dependency_revision, $recompiled->dependency_revision );
		} catch ( \Throwable $error ) {
			$dependency_unchanged = false;
		}
		$valid = $saved && $post instanceof \WP_Post && 'page' === $post->post_type && 'draft' === $post->post_status && $source_page_id === (int) $post->post_parent && get_current_user_id() === (int) $post->post_author && current_user_can( 'edit_post', $created ) && hash_equals( $draft->content_hash, hash( 'sha256', (string) get_post_meta( $created, '_elementor_data', true ) ) ) && $source_unchanged && $dependency_unchanged && $this->markers_match( $created, $operation_id, $source_page_id, $source_hash, $draft->content_hash );
		if ( $valid ) {
			return $this->receipt( 'succeeded', $created, $source_hash, $draft->content_hash, 'not_needed', null );
		}
		$owned = $post instanceof \WP_Post && 'draft' === $post->post_status && $source_page_id === (int) $post->post_parent && get_current_user_id() === (int) $post->post_author && hash_equals( $operation_id, (string) get_post_meta( $created, self::OPERATION_META, true ) );
		$deleted = $owned ? wp_delete_post( $created, true ) : null;
		$clean = $deleted instanceof \WP_Post && null === get_post( $created );
		return $this->receipt( $clean && $source_unchanged ? 'failed' : 'unknown', $created, $source_hash, $draft->content_hash, $clean ? 'deleted' : 'cleanup_unverified', $source_unchanged ? 'native_reopen_invalid' : 'source_changed_during_save' );
	}

	private function uncertain( string $operation_id, int $source_page_id, string $source_hash, string $content_hash ): object {
		try {
			$existing = $this->existing( $operation_id, $source_page_id, $source_hash, $content_hash );
			if ( null !== $existing ) {
				return $existing;
			}
		} catch ( ContractException $error ) {
			return $this->receipt( 'unknown', null, $source_hash, $content_hash, 'cleanup_unverified', $error->error_code() );
		}
		return $this->receipt( 'unknown', null, $source_hash, $content_hash, 'cleanup_unverified', 'native_save_outcome_unavailable' );
	}

	private function existing( string $operation_id, int $source_page_id, string $source_hash, string $content_hash ): ?object {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE m.meta_key=%s AND m.meta_value=%s LIMIT 2", self::OPERATION_META, $operation_id ) );
		if ( '' !== $wpdb->last_error ) {
			throw new ContractException( 'storage_error', 'Elementor draft operation marker read failed.' );
		}
		if ( ! $ids ) {
			return null;
		}
		if ( 1 !== count( $ids ) ) {
			throw new ContractException( 'unknown_outcome', 'Elementor draft operation has ambiguous native markers.' );
		}
		$post = get_post( (int) $ids[0] );
		if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type || 'draft' !== $post->post_status || $source_page_id !== (int) $post->post_parent || get_current_user_id() !== (int) $post->post_author || ! current_user_can( 'edit_post', $post->ID ) || ! $this->markers_match( $post->ID, $operation_id, $source_page_id, $source_hash, $content_hash ) || ! hash_equals( $content_hash, hash( 'sha256', (string) get_post_meta( $post->ID, '_elementor_data', true ) ) ) ) {
			throw new ContractException( 'request_conflict', 'Elementor draft operation identity belongs to changed native content.' );
		}
		return $this->receipt( 'succeeded', $post->ID, $source_hash, $content_hash, 'not_needed', null );
	}

	private function markers_match( int $post_id, string $operation_id, int $source_page_id, string $source_hash, string $content_hash ): bool {
		return hash_equals( $operation_id, (string) get_post_meta( $post_id, self::OPERATION_META, true ) ) && hash_equals( (string) $source_page_id, (string) get_post_meta( $post_id, self::SOURCE_META, true ) ) && hash_equals( $source_hash, (string) get_post_meta( $post_id, self::SOURCE_HASH_META, true ) ) && hash_equals( $content_hash, (string) get_post_meta( $post_id, self::CONTENT_HASH_META, true ) );
	}

	private function receipt( string $status, ?int $post_id, string $source_hash, string $content_hash, string $cleanup, ?string $diagnostic ): object {
		return (object) array( 'status' => $status, 'draft_post_id' => $post_id, 'source_hash' => $source_hash, 'draft_content_hash' => $content_hash, 'cleanup' => $cleanup, 'diagnostic' => $diagnostic, 'wp_save_hooks' => 'external_effects_unverified' );
	}
}
