<?php
/** Exercise one owned native Elementor Theme Builder draft in an isolated WP-CLI lane. */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! str_ends_with( home_url(), '.invalid' ) ) {
	exit( 2 );
}

use DirectoristElementor\AI\ElementorNativeDraftWriter;
use DirectoristElementor\AI\NativeElementorGraphProvider;

$before_user = get_current_user_id();
$posts = array();
$terms = array();
$checks = 0;
$assert = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( 'FAILED: ' . $label );
	}
	++$checks;
};

try {
	wp_set_current_user( 1 );
	$assert( class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ), 'native Theme Builder is available' );
	$requested = getenv( 'DAI_ELEMENTOR_TEMPLATE_KIND' ) ?: 'taxonomy_category';
	$types = array(
		'taxonomy_category' => array( 'directorist-listing-category-archive', 'include/directorist_listing_category_archives' ),
		'taxonomy_location' => array( 'directorist-listing-location-archive', 'include/directorist_listing_location_archives' ),
		'taxonomy_tag' => array( 'directorist-listing-tag-archive', 'include/directorist_listing_tag_archives' ),
		'author_listing' => array( 'directorist-listing-author-archive', 'include/directorist_listing_author_archive' ),
		'home_search' => array( 'directorist-home-search-result', 'include/directorist_home_search_result' ),
	);
	$assert( 'single' === $requested || isset( $types[ $requested ] ), 'requested template family is allowlisted' );
	$single = 'single' === $requested;
	$directory_id = null;
	if ( $single ) {
		$term = wp_insert_term( 'Owned template directory ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
		$assert( is_array( $term ) && isset( $term['term_id'] ), 'owned directory type inserted' );
		$directory_id = (int) $term['term_id'];
		$terms[] = $directory_id;
		\DirectoristElementor\ElementorV4\ThemeBuilder\ThemeBuilderSupport::get_instance()->refresh_directory_single_documents();
	}
	$kind = 'template:' . ( $single ? 'single_listing' : $requested );
	$native_type = $single ? 'directorist-single-listing-directory-' . $directory_id : $types[ $requested ][0];
	$native_condition = $single ? 'include/directorist_listing/directorist_listing_directory/' . $directory_id : $types[ $requested ][1];
	$assert( false !== \Elementor\Plugin::instance()->documents->get_document_type( $native_type, '' ), 'registered Directorist template document exists' );
	$source_id = wp_insert_post( wp_slash( array(
		'post_type'    => 'elementor_library',
		'post_status'  => 'draft',
		'post_title'   => 'Owned template source',
		'post_content' => 'Source "quoted" content',
		'post_author'  => 1,
		'meta_input'   => array(
			'_elementor_template_type' => $native_type,
			'_elementor_conditions'    => array( $native_condition ),
			'_elementor_edit_mode'     => 'builder',
			'_elementor_data'          => '[]',
		),
	) ), true );
	$assert( is_int( $source_id ) && $source_id > 0, 'owned native source inserted' );
	$posts[] = $source_id;
	$source_doc = \Elementor\Plugin::instance()->documents->get( $source_id );
	$assert( $source_doc instanceof \Elementor\Core\Base\Document && $native_type === $source_doc->get_name(), 'source opens as its native Theme Builder document' );
	$reader = new NativeElementorGraphProvider();
	$source = $reader->read_saved_bundle_for_post( $source_id );
	$scope = (object) array( 'directory_id' => $single ? (string) $directory_id : null, 'view' => $single ? 'single' : null, 'breakpoint_id' => null, 'interaction' => 'normal' );
	$graph = (object) array(
		'document'          => (object) array( 'builder' => 'elementor', 'native_kind' => $kind, 'native_id' => 'post:' . $source_id ),
		'version'           => (object) array( 'source_hash' => hash( 'sha256', $source ), 'editor_epoch' => null ),
		'completeness'      => 'complete',
		'consumer_coverage' => 'complete',
		'nodes'             => array( (object) array( 'id' => 'root', 'provider_id' => 'directorist-ai', 'native_id' => 'elementor-document', 'locator' => (object) array( 'slot_path' => array( 'document' ) ), 'scope' => $scope, 'opaque_ref' => null ) ),
		'edges'             => array(),
	);
	$changes = array( (object) array(
		'op'        => 'insert',
		'parent_id' => 'root',
		'position'  => 0,
		'scope'     => $scope,
		'subtree'   => (object) array( 'root_node_id' => 'new-heading', 'nodes' => array( (object) array( 'node_id' => 'new-heading', 'provider_id' => 'elementor/core', 'native_id' => 'heading', 'attributes' => (object) array( 'title' => 'New category heading' ) ) ), 'edges' => array() ),
	) );
	$before = wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) );
	$operation = 'el-template-native-' . bin2hex( random_bytes( 8 ) );
	$writer = new ElementorNativeDraftWriter();
	$receipt = $writer->stage( 'post:' . $source_id, $source, $graph, $changes, $operation, static function (): void {} );
	$draft_id = $receipt->draft_post_id ?? 0;
	if ( is_int( $draft_id ) && $draft_id > 0 ) {
		$posts[] = $draft_id;
	}
	if ( 'succeeded' !== $receipt->status ) {
		WP_CLI::line( wp_json_encode( array( 'native_template_draft_status' => $receipt->status, 'diagnostic' => $receipt->diagnostic ?? null, 'cleanup' => $receipt->cleanup ?? null ) ) );
	}
	$assert( 'succeeded' === $receipt->status && is_int( $draft_id ) && $draft_id > 0 && 'post:' . $draft_id === $receipt->draft_native_ref, 'owned template draft receipt has native identity' );
	$draft = get_post( $draft_id );
	$assert( $draft instanceof WP_Post && 'elementor_library' === $draft->post_type && 'draft' === $draft->post_status && $source_id === (int) $draft->post_parent && 1 === (int) $draft->post_author, 'template copy remains isolated and editable' );
	$assert( $native_type === get_post_meta( $draft_id, '_elementor_template_type', true ) && in_array( get_post_meta( $draft_id, '_elementor_conditions', true ), array( '', array() ), true ), 'native type survives without active conditions' );
	$assert( $kind === get_post_meta( $draft_id, '_directorist_ai_elementor_draft_kind', true ), 'kind marker binds review lineage' );
	$tree = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$assert( 1 === count( $tree ) && 'heading' === ( $tree[0]['widgetType'] ?? null ) && 'New category heading' === ( $tree[0]['settings']['title'] ?? null ), 'native tree reopens with reviewed content' );
	$assert( $before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'source post and metadata are byte preserved' );
	$repeat = $writer->reconcile( 'post:' . $source_id, $receipt->source_hash, $receipt->draft_content_hash, $operation );
	$assert( 'succeeded' === $repeat->status && $draft_id === $repeat->draft_post_id, 'marker reconciliation finds only the owned draft' );
	$denied = false;
	wp_set_current_user( 0 );
	try {
		$writer->reconcile( 'post:' . $source_id, $receipt->source_hash, $receipt->draft_content_hash, $operation );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$denied = 'unauthorized' === $error->error_code();
	}
	wp_set_current_user( 1 );
	$assert( $denied, 'anonymous reconciliation cannot read the owned draft' );
	$draft_doc = \Elementor\Plugin::instance()->documents->get( $draft_id, false );
	$assert( $draft_doc instanceof \Elementor\Core\Base\Document && true === $draft_doc->save( array( 'elements' => $tree ) ) && in_array( get_post_meta( $draft_id, '_elementor_conditions', true ), array( '', array() ), true ), 'native editor save keeps reviewed template draft unassigned' );
	$conditions = get_post_meta( $source_id, '_elementor_conditions', true );
	$changed_condition = 'include/directorist_listing_location_archives' === $native_condition ? 'include/directorist_listing_category_archives' : 'include/directorist_listing_location_archives';
	update_post_meta( $source_id, '_elementor_conditions', array( $changed_condition ) );
	$stale = false;
	try {
		$writer->stage( 'post:' . $source_id, $source, $graph, $changes, 'el-template-stale-' . bin2hex( random_bytes( 8 ) ), static function (): void {} );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$stale = 'stale_version' === $error->error_code();
	}
	update_post_meta( $source_id, '_elementor_conditions', $conditions );
	$assert( $stale, 'changed source conditions refuse a new draft' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor Theme Builder private draft', 'kind' => $kind, 'checks' => $checks, 'lane' => defined( 'IS_PRO_ELEMENTS' ) ? 'pro-elements' : 'elementor-pro', 'status' => 'passed' ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( $terms as $term_id ) {
		wp_delete_term( $term_id, ATBDP_DIRECTORY_TYPE );
	}
	wp_set_current_user( $before_user );
}
