<?php
/** Stage a new scoped card under an existing native Listings Loop. */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! str_ends_with( home_url(), '.invalid' ) ) {
	exit( 2 );
}

use DirectoristElementor\AI\ElementorNativeDraftWriter;
use DirectoristElementor\AI\NativeElementorGraphProvider;

$previous_user = get_current_user_id();
$posts = array();
$terms = array();
$checks = 0;
$assert = static function ( bool $value, string $label ) use ( &$checks ): void {
	if ( ! $value ) {
		throw new RuntimeException( 'FAILED: ' . $label );
	}
	++$checks;
};

try {
	wp_set_current_user( 1 );
	$term = wp_insert_term( 'Card template directory ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$assert( is_array( $term ) && isset( $term['term_id'] ), 'native directory exists' );
	$directory = (int) $term['term_id'];
	$terms[] = $directory;
	$view = getenv( 'DAI_CARD_VIEW' ) ?: 'grid';
	$assert( in_array( $view, array( 'grid', 'list', 'map' ), true ), 'view is supported' );
	$source_tree = array( array(
		'id' => 'new-card-source-loop', 'elType' => 'directorist_listings_loop',
		'settings' => array( 'active_directory_type_id' => (string) $directory, 'active_view_type' => $view ),
		'elements' => array(),
	) );
	$source_id = wp_insert_post( wp_slash( array(
		'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Protected card source', 'post_author' => 1,
		'meta_input' => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json_encode( $source_tree ) ),
	) ), true );
	$assert( is_int( $source_id ) && $source_id > 0, 'source page exists' );
	$posts[] = $source_id;
	$native = \Elementor\Plugin::instance()->documents->get( $source_id, false );
	$assert( $native instanceof \Elementor\Core\Base\Document && true === $native->save( array( 'elements' => $source_tree ) ), 'source survives native save' );
	$source_tree = json_decode( get_post_meta( $source_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$assert( array() === ( $source_tree[0]['elements'] ?? null ), 'source loop has no card' );
	$source = ( new NativeElementorGraphProvider() )->read_saved_bundle_for_post( $source_id );
	$scope = (object) array( 'directory_id' => (string) $directory, 'view' => $view, 'breakpoint_id' => null, 'interaction' => 'normal' );
	$graph = (object) array(
		'document' => (object) array( 'builder' => 'elementor', 'native_kind' => 'page', 'native_id' => 'post:' . $source_id ),
		'version' => (object) array( 'source_hash' => hash( 'sha256', $source ), 'editor_epoch' => null ),
		'completeness' => 'complete', 'consumer_coverage' => 'complete',
		'nodes' => array( (object) array(
			'id' => 'saved-loop', 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listings_loop',
			'locator' => (object) array( 'slot_path' => array( 'document', 'i0' ), 'native_id' => 'new-card-source-loop' ),
			'scope' => $scope, 'opaque_ref' => null,
		) ), 'edges' => array(),
	);
	$changes = array( (object) array(
		'op' => 'insert', 'parent_id' => 'saved-loop', 'position' => 0, 'scope' => $scope,
		'subtree' => (object) array(
			'root_node_id' => 'new-card',
			'nodes' => array( (object) array( 'node_id' => 'new-card', 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listing_card_template', 'attributes' => new stdClass() ) ),
			'edges' => array(),
		),
	) );
	$before = wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) );
	$operation = 'el-card-template-' . bin2hex( random_bytes( 8 ) );
	$receipt = ( new ElementorNativeDraftWriter() )->stage( $source_id, $source, $graph, $changes, $operation, static function (): void {} );
	$assert( 'succeeded' === $receipt->status && $receipt->draft_post_id > 0, 'new card staged in owned draft' );
	$draft_id = $receipt->draft_post_id;
	$posts[] = $draft_id;
	$tree = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$card = $tree[0]['elements'][0] ?? array();
	$assert( 'directorist_listing_card_template' === ( $card['elType'] ?? null ) && 2 === count( $card['elements'] ?? array() ), 'native card contains installed default children' );
	$assert( array( 'directorist_listing_card_thumbnail', 'directorist_listing_card_title' ) === array_column( $card['elements'], 'widgetType' ), 'default child types match native definition' );
	$key = 'dir-' . $directory . '-' . $view;
	$scopes = json_decode( html_entity_decode( $card['settings']['scoped_templates'] ?? '', ENT_QUOTES, 'UTF-8' ), true, 48, JSON_THROW_ON_ERROR );
	$stored_children = json_decode( wp_json_encode( $scopes[ $key ]['elements'] ?? null ), false, 48, JSON_THROW_ON_ERROR );
	$visible_children = json_decode( wp_json_encode( $card['elements'] ), false, 48, JSON_THROW_ON_ERROR );
	$assert( $key === ( $card['settings']['active_template_key'] ?? null ) && ( new \DirectoristElementor\AI\NativeElementorActiveScopeComparator() )->equivalent( $visible_children, $stored_children ), 'active scoped copy and visible children are native-equivalent' );
	$assert( count( array_unique( array_column( $card['elements'], 'id' ) ) ) === 2 && $card['id'] !== $card['elements'][0]['id'] && $card['id'] !== $card['elements'][1]['id'], 'card and child identities are disjoint' );
	$assert( $before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'source and metadata remain protected' );
	$repeat = ( new ElementorNativeDraftWriter() )->reconcile( $source_id, $receipt->source_hash, $receipt->draft_content_hash, $operation );
	$assert( 'succeeded' === $repeat->status && $draft_id === $repeat->draft_post_id, 'uncertain write reconciles to owned draft' );
	wp_set_current_user( 0 );
	$denied = false;
	try {
		( new ElementorNativeDraftWriter() )->reconcile( $source_id, $receipt->source_hash, $receipt->draft_content_hash, $operation );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$denied = 'unauthorized' === $error->error_code();
	}
	wp_set_current_user( 1 );
	$assert( $denied, 'anonymous user cannot reconcile card draft' );
	$draft_document = \Elementor\Plugin::instance()->documents->get( $draft_id, false );
	$assert( $draft_document instanceof \Elementor\Core\Base\Document && true === $draft_document->save( array( 'elements' => $tree ) ), 'native editor saves new card' );
	$reopened = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$assert( $key === ( $reopened[0]['elements'][0]['settings']['active_template_key'] ?? null ) && array( 'directorist_listing_card_thumbnail', 'directorist_listing_card_title' ) === array_column( $reopened[0]['elements'][0]['elements'] ?? array(), 'widgetType' ), 'native card and scope reopen after save' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor new card template native draft', 'view' => $view, 'checks' => $checks, 'status' => 'passed' ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( $terms as $term_id ) {
		wp_delete_term( $term_id, ATBDP_DIRECTORY_TYPE );
	}
	wp_set_current_user( $previous_user );
}
