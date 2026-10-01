<?php
/** Run a reviewed new-card proposal through the shared Gateway and native writer. */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! str_ends_with( home_url(), '.invalid' ) ) {
	exit( 2 );
}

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
$checks = 0;
$posts = array();
$terms = array();
$assert = static function ( bool $value, string $label ) use ( &$checks ): void {
	if ( ! $value ) {
		throw new RuntimeException( 'FAILED: ' . $label );
	}
	++$checks;
};
global $wpdb;
$site = clone $wpdb;
$site->set_prefix( 'dai_el_card_' . bin2hex( random_bytes( 4 ) ) . '_' );
$db = new Database( $site );

try {
	Schema::migrate( $db );
	wp_set_current_user( 1 );
	$actor = Actor::user( 1 );
	$created = wp_insert_term( 'Owned AI card directory ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$assert( is_array( $created ) && isset( $created['term_id'] ), 'native directory created' );
	$directory = (int) $created['term_id'];
	$terms[] = $directory;
	update_term_meta( $directory, 'submission_form_fields', array( 'fields' => array( 'label' => array( 'widget_group' => 'custom', 'widget_name' => 'text', 'widget_key' => 'label', 'field_key' => 'label', 'type' => 'text', 'label' => 'Label' ) ), 'groups' => array( array( 'label' => 'Main', 'fields' => array( 'label' ) ) ) ) );
	$source_tree = array( array( 'id' => 'gateway-card-loop', 'elType' => 'directorist_listings_loop', 'settings' => array( 'active_directory_type_id' => (string) $directory, 'active_view_type' => 'grid' ), 'elements' => array() ) );
	$source_id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_author' => 1, 'post_title' => 'Owned card Gateway source', 'meta_input' => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json_encode( $source_tree ) ) ) ), true );
	$assert( is_int( $source_id ) && $source_id > 0, 'native page source exists' );
	$posts[] = $source_id;
	$native = \Elementor\Plugin::instance()->documents->get( $source_id, false );
	$assert( $native instanceof \Elementor\Core\Base\Document && true === $native->save( array( 'elements' => $source_tree ) ), 'source passes native save' );
	$source_before = wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) );
	$document = (object) array( 'builder' => 'elementor', 'native_kind' => 'page', 'native_id' => 'post:' . $source_id );
	$scope = (object) array( 'directory_id' => (string) $directory, 'view' => 'grid', 'breakpoint_id' => null, 'interaction' => 'normal' );
	$conversation = ( new ConversationStore( $db ) )->create( $actor->owner(), 'el-card-conversation', 'builder', (object) array( 'target' => 'post:' . $source_id, 'builder_document' => $document, 'builder_scope' => $scope ), 3600 );
	$run = ( new RunStore( $db ) )->accept( new Context( $actor, 'builder', 'ui' ), $conversation['public_id'], 'el-card-turn', wp_json_encode( array( 'text' => 'Add a card to the saved loop in a private draft.', 'artifact_refs' => array(), 'reply_to_run_id' => null, 'expected_run_version' => null ) ) )['run'];
	$db->query( 'UPDATE ' . $db->table( 'runs' ) . " SET state='running' WHERE id=%d", array( (int) $run['id'] ) );
	$context = new Context( $actor, 'builder', 'worker', $conversation['public_id'], $run['public_id'] );
	$schemas = new SchemaRegistry();
	$registry = new Registry( $schemas );
	$module = new BuilderModule( null, $db );
	$module->register( $registry, $schemas );
	$handlers = new EffectHandlerRegistry();
	$module->register_effects( $handlers );
	$gateway = new Gateway( $registry, new ContractValidator( $schemas ), new ApprovedEffectExecutor( new ApprovalService( $db ), $handlers, new EffectLedger( $db ) ) );
	$inspection = $gateway->execute( 'builder.inspect', wp_json_encode( array( 'document' => $document, 'directory_id' => $directory, 'editor_binding_id' => null, 'scope' => $scope, 'selection' => array(), 'include_authoring' => true, 'authoring_components' => array( (object) array( 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listing_card_template' ) ) ) ), $context );
	$assert( true === ( $inspection->authoring->can_propose_private_draft ?? false ) && 'complete' === $inspection->graph->completeness, 'saved loop allows scoped private draft authoring' );
	$loops = array_values( array_filter( $inspection->graph->nodes, static fn( object $node ): bool => 'directorist_listings_loop' === ( $node->native_id ?? null ) && $node->scope->directory_id === (string) $directory && 'grid' === $node->scope->view ) );
	$assert( 1 === count( $loops ), 'native graph identifies one exact loop' );
	$changes = array( (object) array( 'op' => 'insert', 'parent' => $loops[0]->locator, 'position' => 0, 'scope' => $scope, 'subtree' => (object) array( 'root_client_id' => 'new-card', 'nodes' => array( (object) array( 'client_id' => 'new-card', 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listing_card_template', 'attributes' => new stdClass() ) ), 'edges' => array() ) ) );
	$proposal = $gateway->execute( 'builder.draft_propose', wp_json_encode( array( 'request_id' => 'new-card-draft', 'document' => $document, 'directory_id' => $directory, 'scope' => $scope, 'intent' => 'private_page_draft', 'changes' => $changes ) ), $context );
	$assert( 'pending' === $proposal->review->state && $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'review leaves source unchanged' );
	$commit = wp_json_encode( array( 'approval_id' => $proposal->review->id, 'operation_id' => $proposal->operation_id, 'review_hash' => $proposal->review->review_hash ) );
	try {
		$gateway->execute( 'builder.stage', $commit, $context );
		throw new RuntimeException( 'Stage bypassed human approval.' );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$assert( 'approval_required' === $error->error_code(), 'exact human approval required' );
	}
	( new ApprovalService( $db ) )->decide( $actor, $proposal->review->id, $proposal->review->review_hash, 'approve' );
	$receipt = $gateway->execute( 'builder.stage', $commit, $context );
	$outcomes = get_object_vars( $receipt->targets );
	$outcome = reset( $outcomes );
	$draft_id = $outcome->effects->draft_post_id ?? 0;
	if ( $draft_id > 0 ) {
		$posts[] = $draft_id;
	}
	$assert( 'succeeded' === $receipt->state && $draft_id > 0, 'reviewed Gateway stages a separate card draft' );
	$tree = json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$card = $tree[0]['elements'][0] ?? array();
	$assert( 'directorist_listing_card_template' === ( $card['elType'] ?? null ) && array( 'directorist_listing_card_thumbnail', 'directorist_listing_card_title' ) === array_column( $card['elements'] ?? array(), 'widgetType' ), 'staged native card has installed fields' );
	$assert( $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'source metadata remains byte preserved' );
	$repeat = $gateway->execute( 'builder.stage', $commit, $context );
	$assert( wp_json_encode( $repeat ) === wp_json_encode( $receipt ), 'stage retry returns original receipt' );
	$draft_document = \Elementor\Plugin::instance()->documents->get( $draft_id, false );
	$assert( true === $draft_document->save( array( 'elements' => $tree ) ), 'native editor accepts reviewed card' );
	$assert( 2 === count( json_decode( get_post_meta( $draft_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR )[0]['elements'][0]['elements'] ?? array() ), 'native card reopens with two fields' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor card template Gateway', 'checks' => $checks, 'status' => 'passed' ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( $terms as $term_id ) {
		wp_delete_term( $term_id, ATBDP_DIRECTORY_TYPE );
	}
	foreach ( array_reverse( array_merge( array( 'meta' ), array_keys( Schema::definitions() ) ) ) as $table ) {
		$db->query( 'DROP TABLE IF EXISTS ' . $db->table( $table ) );
	}
	wp_set_current_user( $previous_user );
}
