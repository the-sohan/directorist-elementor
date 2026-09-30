<?php
/**
 * Native Elementor page qualification for separate reviewed publication.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment,WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Narrow optional companion contract.

use DirectoristAIPro\Builder\BuilderPagePublicationAdapter;
use DirectoristAIPro\Validation\ContractException;

/** Publishing keeps the native layout intact and never assigns a theme template. */
final class ElementorPagePublicationAdapter implements BuilderPagePublicationAdapter {
	public function builder(): string {
		return 'elementor';
	}

	public function assert_ready( int $page_id, string $draft_operation_id ): void {
		$post = get_post( $page_id );
		if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type || ! in_array( $post->post_status, array( 'draft', 'publish' ), true ) || get_current_user_id() !== (int) $post->post_author || ! current_user_can( 'edit_post', $page_id ) || get_post_meta( $page_id, '_directorist_ai_elementor_draft_operation', true ) !== $draft_operation_id || ! hash_equals( (string) get_post_meta( $page_id, '_directorist_ai_elementor_draft_content_hash', true ), hash( 'sha256', (string) get_post_meta( $page_id, '_elementor_data', true ) ) ) || ! ( class_exists( '\\Elementor\\Plugin' ) && 'builder' === get_post_meta( $page_id, '_elementor_edit_mode', true ) && 'on' !== get_post_meta( $page_id, '_et_pb_use_builder', true ) && ! get_post_meta( $page_id, '_elementor_conditions', true ) ) ) {
			throw new ContractException( 'evidence_stale', 'The owned Elementor page or its native builder identity changed.' );
		}
		$document = \Elementor\Plugin::instance()->documents->get( $page_id );
		if ( ! $document instanceof \Elementor\Core\Base\Document || ! $document->is_editable_by_current_user() || ! $document->is_built_with_elementor() || 'wp-page' !== $document->get_name() ) {
			throw new ContractException( 'unsupported_dependency', 'The native Elementor page document is unavailable or has changed kind.' );
		}
	}

	public function dependency_version( int $page_id ): string {
		$data  = ( new \DirectoristAIPro\Validation\JsonDecoder( 4194304, 48 ) )->decode( (string) get_post_meta( $page_id, '_elementor_data', true ) );
		$ids   = array();
		$count = 0;
		$walk  = function ( $value, int $depth ) use ( &$walk, &$ids, &$count ): void {
			if ( $depth > 40 || ++$count > 12000 ) {
				throw new ContractException( 'needs_expansion', 'Elementor publication media coverage exceeds its bound.' );
			}
			if ( $value instanceof \stdClass ) {
				if ( 'image' === ( $value->widgetType ?? null ) ) {
					$id = $value->settings->image->id ?? null;
					if ( ! is_int( $id ) || $id < 1 || ( $value->settings->image->url ?? null ) !== wp_get_attachment_url( $id ) ) {
						throw new ContractException( 'evidence_stale', 'Elementor publication image identity or URL is unverified.' );
					}
					$ids[] = $id;
				}
				$value = get_object_vars( $value );
			}
			if ( is_array( $value ) ) {
				foreach ( $value as $key => $item ) {
					if ( 'scoped_templates' === $key && is_string( $item ) ) {
						$item = ( new \DirectoristAIPro\Validation\JsonDecoder( 4194304, 48 ) )->decode( html_entity_decode( $item, ENT_QUOTES, 'UTF-8' ) );
					}
					if ( is_array( $item ) || $item instanceof \stdClass ) {
						$walk( $item, $depth + 1 ); }
				}
			}
		};
		$walk( $data, 0 );
		return \DirectoristAIPro\Builder\BuilderPageGraphDependencies::read( 'elementor', $page_id, \DirectoristAIPro\Builder\BuilderPageMediaFingerprint::read( $ids ) );
	}
}
