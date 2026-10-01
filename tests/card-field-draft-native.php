<?php
/** Exercise an active scoped card-field insertion through native Elementor save. */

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
	$term = wp_insert_term( 'Card draft directory ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$assert( is_array( $term ) && isset( $term['term_id'] ), 'directory type created' );
	$directory = (int) $term['term_id'];
	$terms[] = $directory;
	$active_key = 'dir-' . $directory . '-grid';
	$hidden_key = 'dir-' . $directory . '-list';
	$hidden_elements = array( array( 'id' => 'hidden-title', 'elType' => 'widget', 'widgetType' => 'directorist_listing_card_title', 'settings' => array(), 'elements' => array() ) );
	$scopes = array(
		$active_key => array( 'directory_type_id' => $directory, 'view_type' => 'grid', 'elements' => array() ),
		$hidden_key => array( 'directory_type_id' => $directory, 'view_type' => 'list', 'elements' => $hidden_elements ),
	);
	$source_tree = array( array(
		'id' => 'card-source-loop', 'elType' => 'directorist_listings_loop',
		'settings' => array( 'active_directory_type_id' => (string) $directory, 'active_view_type' => 'grid' ),
		'elements' => array( array(
			'id' => 'card-source', 'elType' => 'directorist_listing_card_template',
			'settings' => array( 'active_template_key' => $active_key, 'scoped_templates' => wp_json_encode( $scopes ) ),
			'elements' => array(),
		) ),
	) );
	$source_id = wp_insert_post( wp_slash( array(
		'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Card field source', 'post_author' => 1,
		'meta_input' => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json_encode( $source_tree ) ),
	) ), true );
	$assert( is_int( $source_id ) && $source_id > 0, 'source page created' );
	$posts[] = $source_id;
	$source_document = \Elementor\Plugin::instance()->documents->get( $source_id, false );
	$assert( $source_document instanceof \Elementor\Core\Base\Document && true === $source_document->save( array( 'elements' => $source_tree ) ), 'source fixture passes native save' );
	$source_tree = json_decode( get_post_meta( $source_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$assert( $active_key === ( $source_tree[0]['elements'][0]['settings']['active_template_key'] ?? null ) && array() === ( $source_tree[0]['elements'][0]['elements'] ?? null ), 'saved source keeps its active empty card' );
	$source_scopes = json_decode( html_entity_decode( $source_tree[0]['elements'][0]['settings']['scoped_templates'] ?? '', ENT_QUOTES, 'UTF-8' ), true, 48, JSON_THROW_ON_ERROR );
	$hidden_before = $source_scopes[ $hidden_key ]['elements'] ?? null;
	$assert( is_array( $hidden_before ) && 1 === count( $hidden_before ), 'saved source retains the hidden list-view card' );
	$source = ( new NativeElementorGraphProvider() )->read_saved_bundle_for_post( $source_id );
	$field = getenv( 'DAI_CARD_FIELD' ) ?: 'directorist_listing_card_title';
	$assert( in_array( $field, array( 'directorist_listing_card_title', 'directorist_listing_card_thumbnail', 'directorist_listing_card_excerpt', 'directorist_listing_card_pricing', 'directorist_listing_card_address', 'directorist_listing_card_category', 'directorist_listing_card_location' ), true ), 'requested preset card field is allowlisted' );
	$scope = (object) array( 'directory_id' => (string) $directory, 'view' => 'grid', 'breakpoint_id' => null, 'interaction' => 'normal' );
	$graph = (object) array(
		'document' => (object) array( 'builder' => 'elementor', 'native_kind' => 'page', 'native_id' => 'post:' . $source_id ),
		'version' => (object) array( 'source_hash' => hash( 'sha256', $source ), 'editor_epoch' => null ),
		'completeness' => 'complete', 'consumer_coverage' => 'complete',
		'nodes' => array( (object) array(
			'id' => 'saved-card', 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listing_card_template',
			'locator' => (object) array( 'slot_path' => array( 'document', 'i0', 'elements', 'i0' ), 'native_id' => 'card-source' ),
			'scope' => $scope, 'opaque_ref' => null,
		) ), 'edges' => array(),
	);
	$changes = array( (object) array(
		'op' => 'insert', 'parent_id' => 'saved-card', 'position' => 0, 'scope' => $scope,
		'subtree' => (object) array(
			'root_node_id' => 'new-title',
			'nodes' => array( (object) array( 'node_id' => 'new-title', 'provider_id' => 'directorist-elementor', 'native_id' => $field, 'attributes' => new stdClass() ) ),
			'edges' => array(),
		),
	) );
	$source_before = wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) );
	$operation = 'el-card-native-' . bin2hex( random_bytes( 8 ) );
	$receipt = ( new ElementorNativeDraftWriter() )->stage( $source_id, $source, $graph, $changes, $operation, static function (): void {} );
	$assert( 'succeeded' === $receipt->status && $receipt->draft_post_id > 0, 'native writer staged a card draft' );
	$draft_id = $receipt->draft_post_id;
	$posts[] = $draft_id;
	$tree = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$card = $tree[0]['elements'][0] ?? array();
	$assert( $field === ( $card['elements'][0]['widgetType'] ?? null ), 'visible card contains the reviewed field' );
	$draft_scopes = json_decode( html_entity_decode( $card['settings']['scoped_templates'] ?? '', ENT_QUOTES, 'UTF-8' ), true, 48, JSON_THROW_ON_ERROR );
	$assert( $field === ( $draft_scopes[ $active_key ]['elements'][0]['widgetType'] ?? null ) && $hidden_before === ( $draft_scopes[ $hidden_key ]['elements'] ?? null ), 'active card copy updated while hidden scope is preserved' );
	$assert( $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'source post and metadata remain unchanged' );
	$repeat = ( new ElementorNativeDraftWriter() )->reconcile( $source_id, $receipt->source_hash, $receipt->draft_content_hash, $operation );
	$assert( 'succeeded' === $repeat->status && $draft_id === $repeat->draft_post_id, 'uncertain write reconciles to the owned card draft' );
	wp_set_current_user( 0 );
	$denied = false;
	try {
		( new ElementorNativeDraftWriter() )->reconcile( $source_id, $receipt->source_hash, $receipt->draft_content_hash, $operation );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$denied = 'unauthorized' === $error->error_code();
	}
	wp_set_current_user( 1 );
	$assert( $denied, 'anonymous user cannot reconcile the owned card draft' );
	$wrong_scope = json_decode( wp_json_encode( $changes ), false, 48, JSON_THROW_ON_ERROR );
	$wrong_scope[0]->scope->view = 'list';
	$scope_denied = false;
	try {
		( new ElementorNativeDraftWriter() )->stage( $source_id, $source, $graph, $wrong_scope, 'el-card-scope-' . bin2hex( random_bytes( 8 ) ), static function (): void {} );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$scope_denied = 'scope_conflict' === $error->error_code();
	}
	$assert( $scope_denied, 'hidden list-view scope cannot be inserted through the active grid card' );
	$document = \Elementor\Plugin::instance()->documents->get( $draft_id, false );
	$assert( $document instanceof \Elementor\Core\Base\Document && true === $document->save( array( 'elements' => $tree ) ), 'native editor save accepts card field' );
	$reopened = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$assert( $field === ( $reopened[0]['elements'][0]['elements'][0]['widgetType'] ?? null ), 'saved card field reopens' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor active card field native draft', 'field' => $field, 'checks' => $checks, 'status' => 'passed' ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( $terms as $term_id ) {
		wp_delete_term( $term_id, ATBDP_DIRECTORY_TYPE );
	}
	wp_set_current_user( $previous_user );
}
