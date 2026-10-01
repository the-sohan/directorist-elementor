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

$previous = get_current_user_id(); $posts = array(); $terms = array(); $users = array(); $checks = 0;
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
	$source_author = 1;
	if ( defined( 'DAI_EL_OTHER_AUTHOR' ) && DAI_EL_OTHER_AUTHOR ) {
		$source_author = wp_create_user( 'el-live-author-' . bin2hex( random_bytes( 4 ) ), bin2hex( random_bytes( 16 ) ) );
		$assert( is_int( $source_author ) && $source_author > 1, 'disposable other source author created' );
		$users[] = $source_author;
		( new \WP_User( $source_author ) )->set_role( 'subscriber' );
	}
	$source = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_author' => $source_author, 'post_title' => 'Owned Grid source', 'meta_input' => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => wp_json_encode( $tree ) ) ) ), true );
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
	add_filter( 'directorist_ai_builder_scoped_live_ticket_valid', array( $module, 'live_ticket_valid' ), 20, 5 );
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
	if ( \DirectoristAIPro\Builder\BuilderScopedLiveApplyRegistry::installed()->available() ) {
		$ui = Context::current( 'builder', 'ui' );
		$session = new \DirectoristAIPro\Builder\ElementorEditorSession();
		$boot = $session->open( $ui, $source, $source, 'page', $a, home_url( '/' ) );
		$challenge = \DirectoristAIPro\Builder\ElementorEditorSnapshotBinding::challenge( $ui, 'page', $a, 'post:' . $source, home_url( '/' ), $boot['session'], 0 );
		$binding = \DirectoristAIPro\Builder\ElementorEditorSnapshotBinding::issue( $ui, array( 'allowed_elements' => array( 'directorist_listings_loop', 'directorist_listings_header' ), 'binding_id' => $challenge->binding_id, 'breakpoints' => array(), 'contract_revision' => $challenge->contract_revision, 'document_type' => $challenge->document_type, 'document_elements' => $source_tree, 'elements' => array(), 'nonce' => $challenge->nonce, 'origin' => home_url( '/' ) ) );
		$assert( $binding->binding_id() === $challenge->binding_id, 'current native source editor binding issued' );
		$live = $gateway->execute( 'builder.live_propose', wp_json_encode( array( 'request_id' => 'el-grid-live', 'draft_operation_id' => $proposal->operation_id, 'directory_id' => $a, 'editor_binding_id' => $binding->binding_id() ) ), $context );
		$assert( 'pending' === $live->review->state, 'separate native live review prepared' );
		$live_commit = wp_json_encode( array( 'approval_id' => $live->review->id, 'operation_id' => $live->operation_id, 'review_hash' => $live->review->review_hash ) );
		try { $gateway->execute( 'builder.live_apply', $live_commit, $context ); throw new RuntimeException( 'Unapproved live ticket succeeded.' ); } catch ( \DirectoristAIPro\Validation\ContractException $error ) { $assert( 'approval_required' === $error->error_code(), 'stage approval cannot issue live ticket' ); }
		( new ApprovalService( $db ) )->decide( $actor, $live->review->id, $live->review->review_hash, 'approve' );
		$issued = $gateway->execute( 'builder.live_apply', $live_commit, $context );
		$assert( 'unknown' === $issued->state && $source_tree === json_decode( get_post_meta( $source, '_elementor_data', true ), true, 40, JSON_THROW_ON_ERROR ), 'approved ticket does not claim native Save' );
		$ticket_key = 'dai_el_live_ticket_' . get_current_blog_id() . '_' . $source . '_' . get_current_user_id();
		$native_ticket = get_option( $ticket_key );
		$issued_targets = get_object_vars( $issued->targets );
		$issued_target = reset( $issued_targets );
		$assert( is_array( $native_ticket ) && 'unknown' === ( $issued_target->status ?? null ) && 'awaiting_native_confirmation' === ( $issued_target->diagnostic ?? null ) && true === apply_filters( 'directorist_ai_builder_scoped_live_ticket_valid', false, $source, $native_ticket['operation_id'], $native_ticket['impact_hash'], $native_ticket['inspection'] ), 'issued ticket has exact reserved native Save authority' );
		$request = new \WP_REST_Request( 'GET', '/directorist-ai/v1/builder/live/' . $live->operation_id );
		$request->set_param( 'operation_id', $live->operation_id );
		$live_result = new \DirectoristAIPro\Builder\BuilderScopedLiveResultApi( $db, $handlers->get( 'builder.live_apply' ) );
		$pending = $live_result->read( $request );
		$pending_receipt = ( new EffectLedger( $db ) )->receipt( $live->operation_id, $actor->owner()->reference() );
		$pending_targets = array_values( $pending_receipt['targets'] );
		$assert( 'unknown' === ( $pending['state'] ?? null ) && true === ( $pending['ticket'] instanceof \stdClass ) && 'awaiting_native_confirmation' === ( $pending_targets[0]['diagnostic'] ?? null ) && true === apply_filters( 'directorist_ai_builder_scoped_live_ticket_valid', false, $source, $native_ticket['operation_id'], $native_ticket['impact_hash'], $native_ticket['inspection'] ), 'owner preflight preserves exact reserved native Save authority' );
		$native_live = \DirectoristAIPro\Builder\BuilderScopedLiveApplyRegistry::installed()->adapter( 'elementor' );
		$expired_ticket = $native_ticket;
		$expired_ticket['expires_at'] = time() - 1;
		update_option( $ticket_key, $expired_ticket );
		$expired = $native_live->reconcile( $native_ticket['inspection'], $live->operation_id, $native_ticket['impact_hash'] );
		$assert( 'no_effect' === $expired->state && 'ticket_abandoned' === $expired->error_code && false === get_option( $ticket_key, false ), 'expired unchanged native ticket releases without a write' );
		update_option( $ticket_key, $native_ticket );
		$source_raw = get_post_meta( $source, '_elementor_data', true );
		$drift_tree = $source_tree;
		$drift_tree[1]['elements'][0]['settings']['listings_count_text'] = 'Later protected edit';
		update_post_meta( $source, '_elementor_data', wp_json_encode( $drift_tree ) );
		$drift = $native_live->reconcile( $native_ticket['inspection'], $live->operation_id, $native_ticket['impact_hash'] );
		$assert( 'unknown' === $drift->state && 'native_state_uncertain' === $drift->error_code, 'native source drift cannot present as an unchanged pending ticket' );
		try { $native->save( array( 'elements' => $draft_tree ) ); throw new RuntimeException( 'Native source drift Save succeeded.' ); } catch ( \DirectoristAIPro\Validation\ContractException $error ) { $assert( 'evidence_stale' === $error->error_code(), 'source drift blocks reviewed Save before native write' ); }
		update_post_meta( $source, '_elementor_data', $source_raw );
		$changed_protected = $draft_tree;
		$changed_protected[1]['elements'][0]['settings']['listings_count_text'] = 'Unauthorized B edit';
		try { $native->save( array( 'elements' => $changed_protected ) ); throw new RuntimeException( 'Protected B Save succeeded.' ); } catch ( \DirectoristAIPro\Validation\ContractException $error ) { $assert( 'evidence_stale' === $error->error_code(), 'ticket rejects protected B List change before native write' ); }
		$assert( $source_tree === json_decode( get_post_meta( $source, '_elementor_data', true ), true, 40, JSON_THROW_ON_ERROR ), 'rejected native Save leaves source unchanged' );
		$assert( true === $native->save( array( 'elements' => $draft_tree ) ), 'native Elementor Save commits reviewed candidate' );
		$settled = $live_result->read( $request );
		$assert( is_array( $settled ) && 'succeeded' === $settled['state'] && true === $settled['reviewed_state_current'], 'native Save marker and independent readback settle ledger' );
		$assert( false === get_option( $ticket_key, false ) && false === apply_filters( 'directorist_ai_builder_scoped_live_ticket_valid', false, $source, $native_ticket['operation_id'], $native_ticket['impact_hash'], $native_ticket['inspection'] ), 'settled ticket cannot authorize a second reviewed Save' );
		$assert( $draft_tree === json_decode( get_post_meta( $source, '_elementor_data', true ), true, 40, JSON_THROW_ON_ERROR ) && $draft_tree[1] === $source_tree[1] && $draft_tree[2] === $source_tree[2], 'live source has only reviewed Grid text change' );
		$manual_tree = $draft_tree;
		$manual_tree[0]['elements'][0]['settings']['listings_count_text'] = 'Later human revision';
		$assert( true === $native->save( array( 'elements' => $manual_tree ) ), 'ordinary later native Save remains available' );
		$manual_before_read = get_post_meta( $source, '_elementor_data', true );
		$later = ( new \DirectoristAIPro\Builder\BuilderScopedLiveResultApi( $db, $handlers->get( 'builder.live_apply' ) ) )->read( $request );
		$assert( is_array( $later ) && 'succeeded' === $later['state'] && false === $later['reviewed_state_current'] && $manual_before_read === get_post_meta( $source, '_elementor_data', true ), 'historical approval remains settled while changed native state is no longer current' );
	}
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor Grid header Gateway', 'checks' => $checks, 'status' => 'passed' ) ) );
} finally {
	if ( isset( $module ) ) { remove_filter( 'directorist_ai_builder_scoped_live_ticket_valid', array( $module, 'live_ticket_valid' ), 20 ); }
	foreach ( array_reverse( $posts ) as $id ) { wp_delete_post( $id, true ); }
	foreach ( $terms as $id ) { wp_delete_term( $id, ATBDP_DIRECTORY_TYPE ); }
	if ( $users ) { require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( $users as $id ) { wp_delete_user( $id ); } }
	foreach ( array_reverse( array_merge( array( 'meta' ), array_keys( Schema::definitions() ) ) ) as $table ) { $db->query( 'DROP TABLE IF EXISTS ' . $db->table( $table ) ); }
	wp_set_current_user( $previous );
}
