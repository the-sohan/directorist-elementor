<?php
/**
 * Keep AI-owned Theme Builder drafts unassigned across native editor saves.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

/** Native document types may add their default condition during every save. */
final class ElementorDraftConditionGuard {
	private const TYPES = array( 'template:single_listing', 'template:taxonomy_category', 'template:taxonomy_location', 'template:taxonomy_tag', 'template:author_listing', 'template:home_search' );
	private const GLOBAL_CONDITIONS = array(
		'template:taxonomy_category' => 'include/directorist_listing_category_archives',
		'template:taxonomy_location' => 'include/directorist_listing_location_archives',
		'template:taxonomy_tag'      => 'include/directorist_listing_tag_archives',
		'template:author_listing'    => 'include/directorist_listing_author_archive',
		'template:home_search'       => 'include/directorist_home_search_result',
	);

	/** Register the late native save boundary for owned template drafts. */
	public function hooks(): void {
		add_action( 'elementor/document/after_save', array( $this, 'remove_owned_draft_conditions' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Clear any condition that cannot be traced to a settled assignment receipt.
	 *
	 * @param mixed $document Native Elementor document.
	 * @param mixed $data Native save payload; Elementor supplies it to the hook.
	 * @throws \RuntimeException When an owned draft's condition cannot be isolated.
	 */
	public function remove_owned_draft_conditions( $document, $data ): void {
		if ( ! $document instanceof \Elementor\Core\Base\Document ) {
			return;
		}
		$post = $document->get_post();
		if ( ! $post instanceof \WP_Post || 'elementor_library' !== $post->post_type || ! in_array( get_post_meta( $post->ID, '_directorist_ai_elementor_draft_kind', true ), self::TYPES, true ) ) {
			return;
		}
		$source_id = (string) get_post_meta( $post->ID, '_directorist_ai_elementor_draft_source_page', true );
		$operation = get_post_meta( $post->ID, '_directorist_ai_elementor_draft_operation', true );
		$source_hash = get_post_meta( $post->ID, '_directorist_ai_elementor_draft_source_hash', true );
		$content_hash = get_post_meta( $post->ID, '_directorist_ai_elementor_draft_content_hash', true );
		if ( ! ctype_digit( $source_id ) || (int) $source_id < 1 || (int) $post->post_parent !== (int) $source_id || ! is_string( $operation ) || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9_.:\/-]{0,127}$/D', $operation ) || ! is_string( $source_hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $source_hash ) || ! is_string( $content_hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $content_hash ) ) {
			throw new \RuntimeException( 'Owned Elementor draft lineage is invalid after native save.' );
		}
		if ( empty( get_post_meta( $post->ID, '_elementor_conditions', true ) ) ) {
			return;
		}
		$marker = get_post_meta( $post->ID, ElementorTemplateAssignmentAdapter::MARKER, true );
		$conditions = get_post_meta( $post->ID, '_elementor_conditions', true );
		$kind = get_post_meta( $post->ID, '_directorist_ai_elementor_draft_kind', true );
		$directory = is_array( $marker ) ? ( $marker['directory_id'] ?? null ) : null;
		$expected = 'template:single_listing' === $kind && is_int( $directory ) && 0 < $directory
			? 'include/directorist_listing/directorist_listing_directory/' . $directory
			: ( 0 === $directory ? ( self::GLOBAL_CONDITIONS[ $kind ] ?? null ) : null );
		if ( is_string( $expected ) && is_array( $marker ) && 'assigned' === ( $marker['state'] ?? null ) && 'publish' === $post->post_status && is_string( $marker['operation_id'] ?? null ) && is_int( $marker['source_id'] ?? null ) && $marker['source_id'] === (int) $source_id && $operation === ( $marker['draft_operation_id'] ?? null ) && array( $expected ) === $conditions && $expected === ( $marker['condition'] ?? null ) && true === apply_filters( 'directorist_ai_elementor_assignment_receipt_valid', false, $post->ID, $marker['operation_id'], $marker ) ) {
			return;
		}
		if ( ! class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ) ) {
			throw new \RuntimeException( 'Elementor Theme Builder conditions cannot be cleared.' );
		}
		$module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
		$manager = is_object( $module ) && method_exists( $module, 'get_conditions_manager' ) ? $module->get_conditions_manager() : null;
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'save_conditions' ) || ! $manager->save_conditions( $post->ID, array() ) || ! empty( get_post_meta( $post->ID, '_elementor_conditions', true ) ) ) {
			throw new \RuntimeException( 'Owned Elementor draft condition cleanup failed.' );
		}
	}
}
