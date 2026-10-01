<?php
/** Reviewed A/Grid Listings Header text stage through the production Gateway. */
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

$previous = get_current_user_id(); $posts = array(); $terms = array(); $checks = 0;
$assert = static function ( bool $ok, string $label ) use ( &$checks ): void { if ( ! $ok ) { throw new RuntimeException( 'FAILED: ' . $label ); } ++$checks; };
global $wpdb; $site = clone $wpdb; $site->set_prefix( 'dai_el_live_' . bin2hex( random_bytes( 4 ) ) . '_' ); $db = new Database( $site );
try {
	Schema::migrate( $db ); wp_set_current_user( 1 ); $actor = Actor::user( 1 );
	$a_term = wp_insert_term( 'Reviewed Grid A ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$b_term = wp_insert_term( 'Protected List B ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$assert( is_array( $a_term ) && is_array( $b_term ), 'two native directories exist' );
	$a = (int) $a_term['term_id']; $b = (int) $b_term['term_id']; $terms = array( $a, $b );
	foreach ( $terms as $directory ) {
		update_term_meta( $directory, 'submission_form_fields', array( 'fields' => array( 'label' => array( 'widget_group' => 'custom', 'widget_name' => 'text', 'widget_key' => 'label', 'field_key' => 'label', 'type' => 'text', 'label' => 'Label' ) ), 'groups' => array( array( 'label' => 'Main', 'fields' => array( 'label' ) ) ) ) );
	}
	$header = static fn( string $id, string $value ): array => array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'directorist_listings_header', 'settings' => array( 'listings_count_text' => $value, 'show_listings_count' => 'yes' ), 'elements' => array() );
	$loop = static fn( string $id, int $directory, string $view, array $children ): array => array( 'id' => $id, 'elType' => 'directorist_listings_loop', 'settings' => array( 'active_directory_type_id' => (string) $directory, 'active_view_type' => $view ), 'elements' => $children );
	$tree = array( $loop( 'gateway-a-grid', $a, 'grid', array( $header( 'gateway-a-header', 'Listings Found' ) ) ), $loop( 'gateway-b-list', $b, 'list', array( $header( 'gateway-b-header', 'B stays' ) ) ), $loop( 'gateway-a-map', $a, 'map', array( $header( 'gateway-map-header', 'Map stays' ) ) ) );
	$source = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_author' => 1, 'post_title' => 'Owned Grid source', 'meta_input' => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json_encode( $tree ) ) ) ), true );
	$assert( is_int( $source ) && $source > 0, 'owned source created' ); $posts[] = $source;
	$native = \Elementor\Plugin::instance()->documents->get( $source, false );
	$assert( $native instanceof \Elementor\Core\Base\Document && true === $native->save( array( 'elements' => $tree ) ), 'source passes native save' );
	$before = wp_json_encode( array( get_post( $source ), get_post_meta( $source ) ) );
	$document = (object) array( 'builder' => 'elementor', 'native_kind' => 'page', 'native_id' => 'post:' . $source );
	$scope = (object) array( 'directory_id' => (string) $a, 'view' => 'grid', 'breakpoint_id' => null, 'interaction' => 'normal' );
	$conversation = ( new ConversationStore( $db ) )->create( $actor->owner(), 'el-live-conversation', 'builder', (object) array( 'target' => 'post:' . $source, 'builder_document' => $document, 'builder_scope' => $scope ), 3600 );
	$run = ( new RunStore( $db ) )->accept( new Context( $actor, 'builder', 'ui' ), $conversation['public_id'], 'el-live-turn', wp_json_encode( array( 'text' => 'Refine the selected Grid Listings Header text.', 'artifact_refs' => array(), 'reply_to_run_id' => null, 'expected_run_version' => null ) ) )['run'];
	$db->query( 'UPDATE ' . $db->table( 'runs' ) . " SET state='running' WHERE id=%d", array( (int) $run['id'] ) );
	$context = new Context( $actor, 'builder', 'worker', $conversation['public_id'], $run['public_id'] );
	$schemas = new SchemaRegistry(); $registry = new Registry( $schemas ); $module = new BuilderModule( null, $db ); $module->register( $registry, $schemas );
	$handlers = new EffectHandlerRegistry(); $module->register_effects( $handlers );
	$gateway = new Gateway( $registry, new ContractValidator( $schemas ), new ApprovedEffectExecutor( new ApprovalService( $db ), $handlers, new EffectLedger( $db ) ) );
	$inspect = $gateway->execute( 'builder.inspect', wp_json_encode( array( 'document' => $document, 'directory_id' => $a, 'editor_binding_id' => null, 'scope' => $scope, 'selection' => array(), 'include_authoring' => true, 'authoring_components' => array( (object) array( 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listings_header' ) ) ) ), $context );
	$assert( true === ( $inspect->authoring->can_propose_private_draft ?? false ), 'saved Grid header has private draft authority' );
	$matches = array_values( array_filter( $inspect->graph->nodes, static fn( object $node ): bool => 'directorist_listings_header' === ( $node->native_id ?? null ) && ( $node->locator->native_id ?? null ) === 'gateway-a-header' ) );
	$assert( 1 === count( $matches ) && $scope->view === $matches[0]->scope->view && $scope->directory_id === $matches[0]->scope->directory_id, 'graph locates one exact A Grid header' );
	$change = (object) array( 'op' => 'set_control', 'target' => $matches[0]->locator, 'scope' => $scope, 'control_path' => 'listings_count_text', 'value' => 'Reviewed places found in A' );
	$proposal = $gateway->execute( 'builder.draft_propose', wp_json_encode( array( 'request_id' => 'el-grid-header', 'document' => $document, 'directory_id' => $a, 'scope' => $scope, 'intent' => 'private_page_draft', 'changes' => array( $change ) ) ), $context );
	$assert( 'pending' === $proposal->review->state && $before === wp_json_encode( array( get_post( $source ), get_post_meta( $source ) ) ), 'proposal protects original source' );
	$commit = wp_json_encode( array( 'approval_id' => $proposal->review->id, 'operation_id' => $proposal->operation_id, 'review_hash' => $proposal->review->review_hash ) );
	try { $gateway->execute( 'builder.stage', $commit, $context ); throw new RuntimeException( 'Unapproved stage succeeded.' ); } catch ( \DirectoristAIPro\Validation\ContractException $error ) { $assert( 'approval_required' === $error->error_code(), 'separate stage approval is required' ); }
	( new ApprovalService( $db ) )->decide( $actor, $proposal->review->id, $proposal->review->review_hash, 'approve' );
	$receipt = $gateway->execute( 'builder.stage', $commit, $context ); $parts = get_object_vars( $receipt->targets ); $part = reset( $parts ); $draft = $part->effects->draft_post_id ?? 0;
	if ( $draft > 0 ) { $posts[] = $draft; }
	$assert( 'succeeded' === $receipt->state && $draft > 0, 'reviewed A Grid header candidate stages' );
	$draft_tree = json_decode( get_post_meta( $draft, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$source_tree = json_decode( get_post_meta( $source, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
	$patch = ( new \DirectoristElementor\AI\ElementorScopedLivePatch() )->inspect( $source_tree, $draft_tree, $a );
	$assert( 'gateway-a-header' === $patch->element_id && 'listings_count_text' === $patch->setting && 'Reviewed places found in A' === $patch->after, 'native candidate maps to bounded Grid text patch' );
	$assert( $source_tree[1] === $draft_tree[1] && $source_tree[2] === $draft_tree[2] && $before === wp_json_encode( array( get_post( $source ), get_post_meta( $source ) ) ), 'B List, A Map and source stay protected' );
	$retry = $gateway->execute( 'builder.stage', $commit, $context );
	$assert( wp_json_encode( $receipt ) === wp_json_encode( $retry ), 'approved stage retry preserves native receipt' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor Grid header Gateway', 'checks' => $checks, 'status' => 'passed' ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $id ) { wp_delete_post( $id, true ); }
	foreach ( $terms as $id ) { wp_delete_term( $id, ATBDP_DIRECTORY_TYPE ); }
	foreach ( array_reverse( array_merge( array( 'meta' ), array_keys( Schema::definitions() ) ) ) as $table ) { $db->query( 'DROP TABLE IF EXISTS ' . $db->table( $table ) ); }
	wp_set_current_user( $previous );
}
