<?php
/** Exact native global Directorist Theme Builder assignment and inverse, one family per run. */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! str_ends_with( home_url(), '.invalid' ) ) {
	exit( 2 );
}

use DirectoristElementor\AI\ElementorNativeDraftWriter;
use DirectoristElementor\AI\ElementorTemplateAssignmentAdapter;
use DirectoristElementor\AI\NativeElementorGraphProvider;

$families = array(
	'taxonomy_category' => array( 'directorist-listing-category-archive', 'include/directorist_listing_category_archives', 'category' ),
	'taxonomy_location' => array( 'directorist-listing-location-archive', 'include/directorist_listing_location_archives', 'location' ),
	'taxonomy_tag'      => array( 'directorist-listing-tag-archive', 'include/directorist_listing_tag_archives', 'tag' ),
	'author_listing'    => array( 'directorist-listing-author-archive', 'include/directorist_listing_author_archive', 'author' ),
	'home_search'       => array( 'directorist-home-search-result', 'include/directorist_home_search_result', 'home' ),
);
$selected = $args[0] ?? '';
if ( ! is_string( $selected ) || ! isset( $families[ $selected ] ) ) {
	throw new RuntimeException( 'Select one exact global Elementor template family.' );
}

$prior_user = get_current_user_id();
$posts      = array();
$terms      = array();
$checks     = 0;
$assert = static function ( bool $valid, string $label ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( 'FAILED: ' . $label );
	}
	++$checks;
};

try {
	wp_set_current_user( 1 );
	$bridge = \DirectoristElementor\ElementorV4\Bridge\DirectoristBridge::get_instance();
	list( $type, $condition, $consumer ) = $families[ $selected ];
	$kind = 'template:' . $selected;
	$assert( class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ) && false !== \Elementor\Plugin::instance()->documents->get_document_type( $type, '' ), 'native global document type is registered' );
	$taxonomy = null;
	if ( 'category' === $consumer || 'location' === $consumer || 'tag' === $consumer ) {
		$taxonomy = array( 'category' => $bridge->get_category_taxonomy(), 'location' => $bridge->get_location_taxonomy(), 'tag' => $bridge->get_tag_taxonomy() )[ $consumer ];
		$created = wp_insert_term( 'Owned global route ' . bin2hex( random_bytes( 4 ) ), $taxonomy );
		$assert( is_array( $created ) && 0 < (int) ( $created['term_id'] ?? 0 ), 'owned taxonomy route exists' );
		$terms[] = array( $taxonomy, (int) $created['term_id'] );
	}
	$source_id = wp_insert_post( wp_slash( array( 'post_type' => 'elementor_library', 'post_status' => 'draft', 'post_title' => 'Owned inactive global source', 'post_author' => 1, 'meta_input' => array( '_elementor_template_type' => $type, '_elementor_conditions' => array( $condition ), '_elementor_edit_mode' => 'builder', '_elementor_data' => '[]' ) ) ), true );
	$assert( is_int( $source_id ) && 0 < $source_id, 'inactive native source exists' );
	$posts[] = $source_id;
	$source_document = \Elementor\Plugin::instance()->documents->get( $source_id );
	$assert( $source_document instanceof \Elementor\Core\Base\Document && true === $source_document->save( array( 'elements' => array() ) ), 'native source is saved by Elementor' );
	$source_before = wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) );
	$reader = new NativeElementorGraphProvider();
	$source_content = $reader->read_saved_bundle_for_post( $source_id );
	$scope = (object) array( 'directory_id' => null, 'view' => null, 'breakpoint_id' => null, 'interaction' => 'normal' );
	$graph = (object) array(
		'document' => (object) array( 'builder' => 'elementor', 'native_kind' => $kind, 'native_id' => 'post:' . $source_id ),
		'version' => (object) array( 'source_hash' => hash( 'sha256', $source_content ), 'editor_epoch' => null ),
		'completeness' => 'complete',
		'consumer_coverage' => 'complete',
		'nodes' => array( (object) array( 'id' => 'root', 'provider_id' => 'directorist-ai', 'native_id' => 'elementor-document', 'locator' => (object) array( 'slot_path' => array( 'document' ) ), 'scope' => $scope, 'opaque_ref' => null ) ),
		'edges' => array(),
	);
	$changes = array( (object) array( 'op' => 'insert', 'parent_id' => 'root', 'position' => 0, 'scope' => $scope, 'subtree' => (object) array( 'root_node_id' => 'owned-heading', 'nodes' => array( (object) array( 'node_id' => 'owned-heading', 'provider_id' => 'elementor/core', 'native_id' => 'heading', 'attributes' => (object) array( 'title' => 'Reviewed global route heading' ) ) ), 'edges' => array() ) ) );
	$stage_operation = 'el-global-stage-' . bin2hex( random_bytes( 8 ) );
	$stage = ( new ElementorNativeDraftWriter() )->stage( 'post:' . $source_id, $source_content, $graph, $changes, $stage_operation, static function (): void {} );
	$draft_id = $stage->draft_post_id ?? 0;
	if ( is_int( $draft_id ) && 0 < $draft_id ) {
		$posts[] = $draft_id;
	}
	$assert( 'succeeded' === $stage->status && is_int( $draft_id ) && 0 < $draft_id, 'reviewed source created one private native draft' );
	$adapter = new ElementorTemplateAssignmentAdapter();
	$review = $adapter->inspect( $draft_id, $stage_operation, 0 );
	$assert( $kind === $review->native_kind && 0 === $review->directory_id && $source_id === $review->source_id, 'global review binds exact native kind/source and neutral directory' );
	$assert( count( $review->consumer_ids ) === $review->consumer_count && 0 < $review->consumer_count && $review->consumer_count <= 500, 'full bounded global consumer inventory is present' );
	if ( null !== $taxonomy ) {
		$assert( in_array( 'term:' . $taxonomy . ':' . $terms[0][1], $review->consumer_ids, true ), 'created native term route appears in impact review' );
	} elseif ( 'author' === $consumer ) {
		$assert( in_array( 'author:1', $review->consumer_ids, true ), 'current native author route appears in impact review' );
	} else {
		$assert( array( 'route:home-search' ) === $review->consumer_ids, 'home-search impact is one typed route family' );
	}
	$wrong = false;
	try {
		$adapter->inspect( $draft_id, $stage_operation, 1 );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$wrong = 'scope_conflict' === $error->error_code();
	}
	$assert( $wrong, 'global route refuses a directory-scoped assignment' );
	$operation = 'el-global-assign-' . bin2hex( random_bytes( 8 ) );
	$pre_commit = 0;
	$assigned = $adapter->assign( $draft_id, $stage_operation, 0, $operation, $review->before_hash, $review->impact_hash, static function () use ( &$pre_commit ): void { ++$pre_commit; } );
	$assert( 'succeeded' === $assigned->state && 1 === $pre_commit && 'publish' === get_post_status( $draft_id ) && array( $condition ) === get_post_meta( $draft_id, '_elementor_conditions', true ), 'native assignment publishes only the reviewed global condition' );
	$reconciled = $adapter->reconcile( $draft_id, $stage_operation, 0, $operation, $review->before_hash, $review->impact_hash );
	$assert( 'succeeded' === $reconciled->state && $assigned->after_hash === $reconciled->after_hash, 'read-only reconciliation verifies exact native marker and condition' );
	$assert( $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'source remains byte-preserved' );
	$restoration = 'el-global-restore-' . bin2hex( random_bytes( 8 ) );
	$restored = $adapter->restore( $draft_id, $stage_operation, 0, $operation, $restoration, $assigned->after_hash, $review->impact_hash, $review->before_native, static function (): void {} );
	$assert( 'succeeded' === $restored->state && 'draft' === get_post_status( $draft_id ) && in_array( get_post_meta( $draft_id, '_elementor_conditions', true ), array( '', array() ), true ), 'exact inverse deactivates the native global route' );
	$assert( 'succeeded' === $adapter->reconcile_restore( $draft_id, $stage_operation, 0, $operation, $restoration, $assigned->after_hash, $review->impact_hash, $review->before_native )->state, 'read-only inverse reconciliation finds settled marker' );
	$assert( $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'original source remains unchanged after inverse' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor global Theme Builder assignment', 'family' => $selected, 'checks' => $checks, 'wp' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'theme' => get_stylesheet(), 'theme_version' => wp_get_theme()->get( 'Version' ), 'status' => 'passed', 'provider_requests' => 0 ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $terms as $term ) {
		wp_delete_term( $term[1], $term[0] );
	}
	wp_set_current_user( $prior_user );
}
