<?php
/** Exercise one bounded search-composition insert through a native Elementor save. */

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
	$term = wp_insert_term( 'Search composition directory ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$assert( is_array( $term ) && isset( $term['term_id'] ), 'directory type created' );
	$directory = (int) $term['term_id'];
	$terms[] = $directory;
	$source_tree = array( array(
		'id'       => 'source-loop',
		'elType'   => 'directorist_listings_loop',
		'settings' => array( 'active_directory_type_id' => (string) $directory, 'active_view_type' => 'grid' ),
		'elements' => array( array(
			'id'       => 'source-search',
			'elType'   => 'directorist_listings_search',
			'settings' => array(),
			'elements' => array(),
		) ),
	) );
	$source_id = wp_insert_post( wp_slash( array(
		'post_type'   => 'page',
		'post_status' => 'draft',
		'post_title'  => 'Search composition source',
		'post_author' => 1,
		'meta_input'  => array(
			'_elementor_edit_mode' => 'builder',
			'_elementor_data'      => wp_json_encode( $source_tree ),
		),
	) ), true );
	$assert( is_int( $source_id ) && $source_id > 0, 'source page created' );
	$posts[] = $source_id;
	$source_document = \Elementor\Plugin::instance()->documents->get( $source_id, false );
	$assert( $source_document instanceof \Elementor\Core\Base\Document && true === $source_document->save( array( 'elements' => $source_tree ) ), 'source fixture passes native editor save' );
	$source_tree = json_decode( get_post_meta( $source_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$assert( is_array( $source_tree[0]['elements'][0]['elements'] ?? null ) && array() === $source_tree[0]['elements'][0]['elements'], 'native source search slot is empty' );
	$source = ( new NativeElementorGraphProvider() )->read_saved_bundle_for_post( $source_id );
	$child_type = getenv( 'DAI_SEARCH_CHILD' ) ?: 'directorist_search_submit_button';
	$assert( in_array( $child_type, array( 'directorist_search_submit_button', 'directorist_search_directory_types', 'directorist_search_more_filters_button' ), true ), 'requested search child is allowlisted' );
	$scope = (object) array( 'directory_id' => (string) $directory, 'view' => 'grid', 'breakpoint_id' => null, 'interaction' => 'normal' );
	$graph = (object) array(
		'document'          => (object) array( 'builder' => 'elementor', 'native_kind' => 'page', 'native_id' => 'post:' . $source_id ),
		'version'           => (object) array( 'source_hash' => hash( 'sha256', $source ), 'editor_epoch' => null ),
		'completeness'      => 'complete',
		'consumer_coverage' => 'complete',
		'nodes'             => array( (object) array(
			'id'          => 'saved-search',
			'provider_id' => 'directorist-elementor',
			'native_id'   => 'directorist_listings_search',
			'locator'     => (object) array( 'slot_path' => array( 'document', 'i0', 'elements', 'i0' ), 'native_id' => 'source-search' ),
			'scope'       => $scope,
			'opaque_ref'  => null,
		) ),
		'edges'             => array(),
	);
	$changes = array( (object) array(
		'op'        => 'insert',
		'parent_id' => 'saved-search',
		'position'  => 0,
		'scope'     => $scope,
		'subtree'   => (object) array(
			'root_node_id' => 'submit',
			'nodes'        => array( (object) array( 'node_id' => 'submit', 'provider_id' => 'directorist-elementor', 'native_id' => $child_type, 'attributes' => new stdClass() ) ),
			'edges'        => array(),
		),
	) );
	$source_before = wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) );
	$operation = 'el-search-native-' . bin2hex( random_bytes( 8 ) );
	$receipt = ( new ElementorNativeDraftWriter() )->stage( $source_id, $source, $graph, $changes, $operation, static function (): void {} );
	$assert( 'succeeded' === $receipt->status && $receipt->draft_post_id > 0, 'native writer staged a search draft' );
	$draft_id = $receipt->draft_post_id;
	$posts[] = $draft_id;
	$draft = get_post( $draft_id );
	$assert( $draft instanceof WP_Post && 'draft' === $draft->post_status && $draft->post_parent === $source_id, 'owned page draft has source lineage' );
	$tree = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$assert( 'directorist_listings_loop' === ( $tree[0]['elType'] ?? null ) && 'directorist_listings_search' === ( $tree[0]['elements'][0]['elType'] ?? null ) && $child_type === ( $tree[0]['elements'][0]['elements'][0]['widgetType'] ?? null ), 'loop and search composition survive with the selected native child' );
	$assert( $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'source post and metadata remain unchanged' );
	$repeat = ( new ElementorNativeDraftWriter() )->reconcile( $source_id, $receipt->source_hash, $receipt->draft_content_hash, $operation );
	$assert( 'succeeded' === $repeat->status && $draft_id === $repeat->draft_post_id, 'uncertain write reconciles to the same owned draft' );
	wp_set_current_user( 0 );
	$denied = false;
	try {
		( new ElementorNativeDraftWriter() )->reconcile( $source_id, $receipt->source_hash, $receipt->draft_content_hash, $operation );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$denied = 'unauthorized' === $error->error_code();
	}
	wp_set_current_user( 1 );
	$assert( $denied, 'anonymous user cannot reconcile the owned draft' );
	$document = \Elementor\Plugin::instance()->documents->get( $draft_id, false );
	$assert( $document instanceof \Elementor\Core\Base\Document && true === $document->save( array( 'elements' => $tree ) ), 'native editor save accepts search composition' );
	$reopened = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$assert( $child_type === ( $reopened[0]['elements'][0]['elements'][0]['widgetType'] ?? null ), 'saved search child reopens' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor search composition native draft', 'child' => $child_type, 'checks' => $checks, 'status' => 'passed' ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( $terms as $term_id ) {
		wp_delete_term( $term_id, ATBDP_DIRECTORY_TYPE );
	}
	wp_set_current_user( $previous_user );
}
