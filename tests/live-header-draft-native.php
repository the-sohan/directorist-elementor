<?php
/** Native A/Grid header text refinement with B/List/Map and hidden card preservation. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! str_ends_with( home_url(), '.invalid' ) ) {
	exit( 2 );
}

$previous = get_current_user_id();
$posts = array();
$terms = array();
$checks = 0;
$assert = static function ( bool $ok, string $label ) use ( &$checks ): void {
	if ( ! $ok ) {
		throw new RuntimeException( 'FAILED: ' . $label );
	}
	++$checks;
};
try {
	wp_set_current_user( 1 );
	$created = wp_insert_term( 'Live header directory ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$assert( is_array( $created ) && isset( $created['term_id'] ), 'native directory exists' );
	$a = (int) $created['term_id'];
	$terms[] = $a;
	$created = wp_insert_term( 'Protected B directory ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$assert( is_array( $created ) && isset( $created['term_id'] ), 'protected directory exists' );
	$b = (int) $created['term_id'];
	$terms[] = $b;
	$header = static fn( string $id, string $label ): array => array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'directorist_listings_header', 'settings' => array( 'listings_count_text' => $label, 'show_listings_count' => 'yes' ), 'elements' => array() );
	$loop = static fn( string $id, int $directory, string $view, array $children ): array => array( 'id' => $id, 'elType' => 'directorist_listings_loop', 'settings' => array( 'active_directory_type_id' => (string) $directory, 'active_view_type' => $view ), 'elements' => $children );
	$card = array( 'id' => 'live-card', 'elType' => 'directorist_listing_card_template', 'settings' => array( 'active_template_key' => 'dir-' . $a . '-grid', 'scoped_templates' => wp_json_encode( array( 'dir-' . $a . '-grid' => array( 'directory_type_id' => $a, 'view_type' => 'grid', 'elements' => array() ), 'dir-' . $a . '-list' => array( 'directory_type_id' => $a, 'view_type' => 'list', 'elements' => array() ) ) ) ), 'elements' => array() );
	$tree = array( $loop( 'live-a-grid', $a, 'grid', array( $header( 'live-a-header', 'Listings Found' ), $card ) ), $loop( 'live-b-list', $b, 'list', array( $header( 'live-b-header', 'B List unchanged' ) ) ), $loop( 'live-a-map', $a, 'map', array( $header( 'live-map-header', 'Map unchanged' ) ) ) );
	$id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_author' => 1, 'post_title' => 'Owned live header source', 'meta_input' => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json_encode( $tree ) ) ) ), true );
	$assert( is_int( $id ) && $id > 0, 'owned page exists' );
	$posts[] = $id;
	$document = \Elementor\Plugin::instance()->documents->get( $id, false );
	$assert( $document instanceof \Elementor\Core\Base\Document && true === $document->save( array( 'elements' => $tree ) ), 'source passes native Elementor save' );
	$source_tree = json_decode( get_post_meta( $id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$source_bundle = ( new \DirectoristElementor\AI\NativeElementorGraphProvider() )->read_saved_bundle_for_post( $id );
	$scope = (object) array( 'directory_id' => (string) $a, 'view' => 'grid', 'breakpoint_id' => null, 'interaction' => 'normal' );
	$graph = (object) array( 'document' => (object) array( 'builder' => 'elementor', 'native_kind' => 'page', 'native_id' => 'post:' . $id ), 'version' => (object) array( 'source_hash' => hash( 'sha256', $source_bundle ), 'editor_epoch' => null ), 'completeness' => 'complete', 'consumer_coverage' => 'complete', 'nodes' => array( (object) array( 'id' => 'selected-header', 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listings_header', 'locator' => (object) array( 'slot_path' => array( 'document', 'i0', 'elements', 'i0' ), 'native_id' => 'live-a-header' ), 'scope' => $scope, 'opaque_ref' => null ) ), 'edges' => array() );
	$change = (object) array( 'op' => 'set_control', 'target_id' => 'selected-header', 'control_path' => 'listings_count_text', 'before' => 'Listings Found', 'value' => 'Reviewed places found in A', 'scope' => $scope );
	$candidate = ( new \DirectoristElementor\AI\ElementorDraftSerializer() )->serialize( $source_bundle, $graph, array( $change ) );
	$assert( is_object( $candidate ) && hash_equals( $candidate->content_hash, hash( 'sha256', $candidate->content ) ), 'bounded native compiler produced exact candidate' );
	$after_tree = json_decode( $candidate->content, true, 48, JSON_THROW_ON_ERROR );
	$patch = ( new \DirectoristElementor\AI\ElementorScopedLivePatch() )->inspect( $source_tree, $after_tree, $a );
	$assert( 'live-a-header' === $patch->element_id && 'listings_count_text' === $patch->setting && 'Reviewed places found in A' === $patch->after, 'certified A Grid header maps to one live native command' );
	$assert( $source_tree[1] === $after_tree[1] && $source_tree[2] === $after_tree[2] && $source_tree[0]['elements'][1] === $after_tree[0]['elements'][1], 'B List, A Map and hidden card state stay byte identical' );
	$assert( 'Listings Found' === json_decode( get_post_meta( $id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR )[0]['elements'][0]['settings']['listings_count_text'], 'source remains protected' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor native scoped header refinement', 'checks' => $checks, 'status' => 'passed', 'directory' => $a ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $terms as $id ) {
		wp_delete_term( $id, ATBDP_DIRECTORY_TYPE );
	}
	wp_set_current_user( $previous );
}
