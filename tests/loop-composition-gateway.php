<?php
/** Review and save the first directory-scoped native Listings Loop on a page. */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! str_ends_with( home_url(), '.invalid' ) ) { exit( 2 ); }

use DirectoristAIPro\Approvals\ApprovalService;
use DirectoristAIPro\Approvals\ApprovedEffectExecutor;
use DirectoristAIPro\Approvals\EffectHandlerRegistry;
use DirectoristAIPro\Builder\BuilderModule;
use DirectoristAIPro\Capabilities\Actor;
use DirectoristAIPro\Capabilities\Context;
use DirectoristAIPro\Capabilities\Gateway;
use DirectoristAIPro\Capabilities\Registry;
use DirectoristAIPro\Effects\EffectLedger;
use DirectoristAIPro\Runtime\RunStore;
use DirectoristAIPro\Storage\ConversationStore;
use DirectoristAIPro\Storage\Database;
use DirectoristAIPro\Storage\Schema;
use DirectoristAIPro\Validation\ContractValidator;
use DirectoristAIPro\Validation\SchemaRegistry;

$previous_user = get_current_user_id();
$posts = array(); $terms = array(); $checks = 0;
$assert = static function ( bool $value, string $label ) use ( &$checks ): void { if ( ! $value ) { throw new RuntimeException( 'FAILED: ' . $label ); } ++$checks; };
global $wpdb;
$site = clone $wpdb;
$site->set_prefix( 'dai_el_loop_' . bin2hex( random_bytes( 4 ) ) . '_' );
$db = new Database( $site );
try {
	Schema::migrate( $db );
	wp_set_current_user( 1 );
	$actor = Actor::user( 1 );
	$created = wp_insert_term( 'Owned AI loop directory ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$assert( is_array( $created ) && isset( $created['term_id'] ), 'directory created' );
	$directory = (int) $created['term_id']; $terms[] = $directory;
	update_term_meta( $directory, 'submission_form_fields', array( 'fields' => array( 'label' => array( 'widget_group' => 'custom', 'widget_name' => 'text', 'widget_key' => 'label', 'field_key' => 'label', 'type' => 'text', 'label' => 'Label' ) ), 'groups' => array( array( 'label' => 'Main', 'fields' => array( 'label' ) ) ) ) );
	$source_tree = array();
	$source_id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_author' => 1, 'post_title' => 'Owned first loop source', 'meta_input' => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json_encode( $source_tree ) ) ) ), true );
	$assert( is_int( $source_id ) && $source_id > 0, 'source page created' ); $posts[] = $source_id;
	$native = \Elementor\Plugin::instance()->documents->get( $source_id, false );
	$assert( $native instanceof \Elementor\Core\Base\Document && true === $native->save( array( 'elements' => $source_tree ) ), 'empty native page saved' );
	$source_before = wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) );
	$document = (object) array( 'builder' => 'elementor', 'native_kind' => 'page', 'native_id' => 'post:' . $source_id );
	$view = getenv( 'DAI_LOOP_VIEW' ) ?: 'grid';
	$assert( in_array( $view, array( 'grid', 'list', 'map' ), true ), 'selected view is supported' );
	$scope = (object) array( 'directory_id' => (string) $directory, 'view' => $view, 'breakpoint_id' => null, 'interaction' => 'normal' );
	$conversation = ( new ConversationStore( $db ) )->create( $actor->owner(), 'el-loop-conversation', 'builder', (object) array( 'target' => 'post:' . $source_id, 'builder_document' => $document, 'builder_scope' => $scope ), 3600 );
	$run = ( new RunStore( $db ) )->accept( new Context( $actor, 'builder', 'ui' ), $conversation['public_id'], 'el-loop-turn', wp_json_encode( array( 'text' => 'Create a Listings Loop and card in a private draft.', 'artifact_refs' => array(), 'reply_to_run_id' => null, 'expected_run_version' => null ) ) )['run'];
	$db->query( 'UPDATE ' . $db->table( 'runs' ) . " SET state='running' WHERE id=%d", array( (int) $run['id'] ) );
	$context = new Context( $actor, 'builder', 'worker', $conversation['public_id'], $run['public_id'] );
	$schemas = new SchemaRegistry(); $registry = new Registry( $schemas );
	$module = new BuilderModule( null, $db ); $module->register( $registry, $schemas );
	$handlers = new EffectHandlerRegistry(); $module->register_effects( $handlers );
	$gateway = new Gateway( $registry, new ContractValidator( $schemas ), new ApprovedEffectExecutor( new ApprovalService( $db ), $handlers, new EffectLedger( $db ) ) );
	$inspection = $gateway->execute( 'builder.inspect', wp_json_encode( array( 'document' => $document, 'directory_id' => $directory, 'editor_binding_id' => null, 'scope' => $scope, 'selection' => array(), 'include_authoring' => true, 'authoring_components' => array( (object) array( 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listings_loop' ) ) ) ), $context );
	$assert( true === ( $inspection->authoring->can_propose_private_draft ?? false ), 'first view has private draft authority' );
	$roots = array_values( array_filter( $inspection->graph->nodes, static fn( object $node ): bool => 'directorist-ai' === ( $node->provider_id ?? null ) && 'elementor-document' === ( $node->native_id ?? null ) ) );
	$assert( 1 === count( $roots ) && null === $roots[0]->scope->view && (string) $directory === $roots[0]->scope->directory_id, 'selected directory has one null-view root' );
	$changes = array( (object) array( 'op' => 'insert', 'parent' => $roots[0]->locator, 'position' => 0, 'scope' => $scope, 'subtree' => (object) array( 'root_client_id' => 'first-loop', 'nodes' => array( (object) array( 'client_id' => 'first-loop', 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listings_loop', 'attributes' => new stdClass() ) ), 'edges' => array() ) ) );
	$wrong = json_decode( wp_json_encode( $changes ), false, 48, JSON_THROW_ON_ERROR );
	$wrong[0]->subtree->nodes[0]->native_id = 'directorist_listings_header';
	try {
		$gateway->execute( 'builder.draft_propose', wp_json_encode( array( 'request_id' => 'wrong-first-view', 'document' => $document, 'directory_id' => $directory, 'scope' => $scope, 'intent' => 'private_page_draft', 'changes' => $wrong ) ), $context );
		throw new RuntimeException( 'Non-loop insertion used first-view authority.' );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$assert( 'scope_conflict' === $error->error_code(), 'first-view authority rejects non-loop insertion' );
	}
	$proposal = $gateway->execute( 'builder.draft_propose', wp_json_encode( array( 'request_id' => 'first-loop-draft', 'document' => $document, 'directory_id' => $directory, 'scope' => $scope, 'intent' => 'private_page_draft', 'changes' => $changes ) ), $context );
	$assert( 'pending' === $proposal->review->state && $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'proposal only stages review' );
	$commit = wp_json_encode( array( 'approval_id' => $proposal->review->id, 'operation_id' => $proposal->operation_id, 'review_hash' => $proposal->review->review_hash ) );
	try { $gateway->execute( 'builder.stage', $commit, $context ); throw new RuntimeException( 'Stage bypassed review.' ); } catch ( \DirectoristAIPro\Validation\ContractException $error ) { $assert( 'approval_required' === $error->error_code(), 'human approval required' ); }
	( new ApprovalService( $db ) )->decide( $actor, $proposal->review->id, $proposal->review->review_hash, 'approve' );
	$receipt = $gateway->execute( 'builder.stage', $commit, $context );
	$outcomes = get_object_vars( $receipt->targets ); $outcome = reset( $outcomes ); $draft_id = $outcome->effects->draft_post_id ?? 0;
	if ( $draft_id > 0 ) { $posts[] = $draft_id; }
	$assert( 'succeeded' === $receipt->state && $draft_id > 0, 'reviewed native draft staged' );
	$tree = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$loop = $tree[0] ?? array();
	$assert( 'directorist_listings_loop' === ( $loop['elType'] ?? null ) && (string) $directory === (string) ( $loop['settings']['active_directory_type_id'] ?? null ) && $view === ( $loop['settings']['active_view_type'] ?? null ), 'native loop stores exact directory and view' );
	$types = array_map( static fn( array $child ): string => 'widget' === ( $child['elType'] ?? null ) ? $child['widgetType'] : $child['elType'], $loop['elements'] ?? array() );
	$assert( array( 'directorist_search_directory_types', 'directorist_listings_search', 'directorist_listings_header', 'directorist_listing_card_template', 'directorist_listings_pagination' ) === $types, 'loop has native search, header, card and pagination' );
	$card = $loop['elements'][3];
	$assert( array( 'directorist_listing_card_thumbnail', 'directorist_listing_card_title' ) === array_column( $card['elements'] ?? array(), 'widgetType' ), 'card has default listing fields' );
	$search_fields = $loop['elements'][1]['elements'] ?? array();
	$assert( count( $search_fields ) > 0 && ! array_filter( $search_fields, static fn( array $field ): bool => (int) ( $field['settings']['directory_type_id'] ?? 0 ) !== $directory ), 'native search fields use selected directory' );
	$assert( $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'source metadata remains protected' );
	$repeat = $gateway->execute( 'builder.stage', $commit, $context );
	$assert( wp_json_encode( $repeat ) === wp_json_encode( $receipt ), 'stage retry reuses exact receipt' );
	$draft_document = \Elementor\Plugin::instance()->documents->get( $draft_id, false );
	$assert( true === $draft_document->save( array( 'elements' => $tree ) ), 'native editor saves composed loop' );
	$reopened = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$assert( $view === ( $reopened[0]['settings']['active_view_type'] ?? null ) && 5 === count( $reopened[0]['elements'] ?? array() ), 'native loop reopens after save' );
	if ( 'map' !== $view ) {
		$rendered = \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( $draft_id, true );
		$assert( is_string( $rendered ) && str_contains( $rendered, 'directorist' ), 'saved native loop renders in Elementor frontend' );
	}
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor first loop Gateway', 'view' => $view, 'checks' => $checks, 'status' => 'passed' ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $post_id ) { wp_delete_post( $post_id, true ); }
	foreach ( $terms as $term_id ) { wp_delete_term( $term_id, ATBDP_DIRECTORY_TYPE ); }
	foreach ( array_reverse( array_merge( array( 'meta' ), array_keys( Schema::definitions() ) ) ) as $table ) { $db->query( 'DROP TABLE IF EXISTS ' . $db->table( $table ) ); }
	wp_set_current_user( $previous_user );
}
