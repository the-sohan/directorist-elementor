<?php
/** Issue one real, separately approved Elementor live ticket for the native browser fixture. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost' ), true ) ) { exit( 2 ); }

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
use DirectoristAIPro\Validation\ContractValidator;
use DirectoristAIPro\Validation\SchemaRegistry;

$input = get_option( 'dai_el_live_browser_input' );
if ( ! is_array( $input ) || ! isset( $input['page'], $input['directory'], $input['binding'] ) || ! is_int( $input['page'] ) || ! is_int( $input['directory'] ) || ! is_string( $input['binding'] ) ) { throw new RuntimeException( 'Browser input unavailable.' ); }
$source = $input['page']; $directory = $input['directory']; $binding = $input['binding'];
wp_set_current_user( 1 );
global $wpdb; $db = new Database( $wpdb ); $actor = Actor::user( 1 );
$document = (object) array( 'builder' => 'elementor', 'native_kind' => 'page', 'native_id' => 'post:' . $source );
$scope = (object) array( 'directory_id' => (string) $directory, 'view' => 'grid', 'breakpoint_id' => null, 'interaction' => 'normal' );
$conversation = ( new ConversationStore( $db ) )->create( $actor->owner(), 'el-live-browser-' . bin2hex( random_bytes( 5 ) ), 'builder', (object) array( 'target' => 'post:' . $source, 'builder_document' => $document, 'builder_scope' => $scope ), 3600 );
update_option( 'dai_el_live_browser_cleanup', array( 'conversation' => $conversation['public_id'], 'page' => $source ) );
$run = ( new RunStore( $db ) )->accept( new Context( $actor, 'builder', 'ui' ), $conversation['public_id'], 'el-live-browser-turn', wp_json_encode( array( 'text' => 'Review and apply one Grid Listings Header text change.', 'artifact_refs' => array(), 'reply_to_run_id' => null, 'expected_run_version' => null ) ) )['run'];
$db->query( 'UPDATE ' . $db->table( 'runs' ) . " SET state='running' WHERE id=%d", array( (int) $run['id'] ) );
$context = new Context( $actor, 'builder', 'worker', $conversation['public_id'], $run['public_id'] );
$schemas = new SchemaRegistry(); $registry = new Registry( $schemas ); $module = new BuilderModule( null, $db ); $module->register( $registry, $schemas );
$handlers = new EffectHandlerRegistry(); $module->register_effects( $handlers );
$gateway = new Gateway( $registry, new ContractValidator( $schemas ), new ApprovedEffectExecutor( new ApprovalService( $db ), $handlers, new EffectLedger( $db ) ) );
$inspect = $gateway->execute( 'builder.inspect', wp_json_encode( array( 'document' => $document, 'directory_id' => $directory, 'editor_binding_id' => null, 'scope' => $scope, 'selection' => array(), 'include_authoring' => true, 'authoring_components' => array( (object) array( 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listings_header' ) ) ) ), $context );
$matches = array_values( array_filter( $inspect->graph->nodes, static fn( object $node ): bool => 'directorist_listings_header' === ( $node->native_id ?? null ) && ( $node->scope->directory_id ?? null ) === (string) $directory && ( $node->scope->view ?? null ) === 'grid' ) );
if ( 1 !== count( $matches ) ) { throw new RuntimeException( 'One saved Grid header was not found.' ); }
$change = (object) array( 'op' => 'set_control', 'target' => $matches[0]->locator, 'scope' => $scope, 'control_path' => 'listings_count_text', 'value' => 'Reviewed browser places found' );
$proposal = $gateway->execute( 'builder.draft_propose', wp_json_encode( array( 'request_id' => 'el-browser-draft', 'document' => $document, 'directory_id' => $directory, 'scope' => $scope, 'intent' => 'private_page_draft', 'changes' => array( $change ) ) ), $context );
$approvals = new ApprovalService( $db );
$approvals->decide( $actor, $proposal->review->id, $proposal->review->review_hash, 'approve' );
$stage = $gateway->execute( 'builder.stage', wp_json_encode( array( 'approval_id' => $proposal->review->id, 'operation_id' => $proposal->operation_id, 'review_hash' => $proposal->review->review_hash ) ), $context );
$stage_targets = get_object_vars( $stage->targets ); $stage_target = reset( $stage_targets ); $draft = $stage_target->effects->draft_post_id ?? 0;
if ( 'succeeded' !== $stage->state || $draft < 1 ) { throw new RuntimeException( 'Reviewed candidate stage failed.' ); }
$live = $gateway->execute( 'builder.live_propose', wp_json_encode( array( 'request_id' => 'el-browser-live', 'draft_operation_id' => $proposal->operation_id, 'directory_id' => $directory, 'editor_binding_id' => $binding ) ), $context );
$approvals->decide( $actor, $live->review->id, $live->review->review_hash, 'approve' );
$issued = $gateway->execute( 'builder.live_apply', wp_json_encode( array( 'approval_id' => $live->review->id, 'operation_id' => $live->operation_id, 'review_hash' => $live->review->review_hash ) ), $context );
if ( 'unknown' !== $issued->state ) { throw new RuntimeException( 'Native live ticket did not await Save.' ); }
$ticket_key = 'dai_el_live_ticket_' . get_current_blog_id() . '_' . $source . '_1';
$ticket = get_option( $ticket_key, false );
$valid = is_array( $ticket ) && true === apply_filters( 'directorist_ai_builder_scoped_live_ticket_valid', false, $source, $ticket['operation_id'], $ticket['impact_hash'], $ticket['inspection'] );
if ( ! $valid ) { throw new RuntimeException( 'Issued live ticket failed production native Save verifier.' ); }
WP_CLI::line( wp_json_encode( array( 'conversation' => $conversation['public_id'], 'run' => $run['public_id'], 'draft_operation' => $proposal->operation_id, 'live_operation' => $live->operation_id, 'draft' => $draft, 'verified_before_browser' => true ) ) );
