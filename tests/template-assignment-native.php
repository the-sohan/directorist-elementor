<?php
/** Exercise reviewed native Elementor single-template assignment and inverse on owned QA records. */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! str_ends_with( home_url(), '.invalid' ) ) {
	exit( 2 );
}

use DirectoristElementor\AI\ElementorNativeDraftWriter;
use DirectoristElementor\AI\ElementorTemplateAssignmentAdapter;
use DirectoristElementor\AI\NativeElementorGraphProvider;

$previous_user = get_current_user_id();
$posts = array();
$terms = array();
$checks = 0;
$assert = static function ( bool $pass, string $label ) use ( &$checks ): void {
	if ( ! $pass ) {
		throw new RuntimeException( 'FAILED: ' . $label );
	}
	++$checks;
};

try {
	wp_set_current_user( 1 );
	$assert( class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ), 'installed Pro Theme Builder is available' );
	$term = wp_insert_term( 'Owned assignment directory ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
	$assert( is_array( $term ) && isset( $term['term_id'] ), 'owned directory inserted' );
	$directory_id = (int) $term['term_id'];
	$terms[] = $directory_id;
	update_term_meta( $directory_id, 'submission_form_fields', array( 'fields' => array( 'label' => array( 'widget_group' => 'custom', 'widget_name' => 'text', 'widget_key' => 'label', 'field_key' => 'label', 'type' => 'text', 'label' => 'Label' ) ), 'groups' => array( array( 'label' => 'Main', 'fields' => array( 'label' ) ) ) ) );
	\DirectoristElementor\ElementorV4\ThemeBuilder\ThemeBuilderSupport::get_instance()->refresh_directory_single_documents();
	$type = 'directorist-single-listing-directory-' . $directory_id;
	$condition = 'include/directorist_listing/directorist_listing_directory/' . $directory_id;
	$assert( false !== \Elementor\Plugin::instance()->documents->get_document_type( $type, '' ), 'native directory template document registered' );
	$listing_type = \DirectoristElementor\ElementorV4\Bridge\DirectoristBridge::get_instance()->get_listing_post_type();
	$taxonomy = \DirectoristElementor\ElementorV4\Bridge\DirectoristBridge::get_instance()->get_directory_taxonomy();
	$listing_id = wp_insert_post( array( 'post_type' => $listing_type, 'post_status' => 'publish', 'post_title' => 'Owned assignment listing', 'post_author' => 1 ), true );
	$assert( is_int( $listing_id ) && 0 < $listing_id, 'owned listing inserted' );
	$posts[] = $listing_id;
	$assert( true === directorist_set_listing_directory( $listing_id, $directory_id ), 'listing linked through Directorist native directory setter' );
	$source_id = wp_insert_post( wp_slash( array( 'post_type' => 'elementor_library', 'post_status' => 'draft', 'post_title' => 'Owned inactive single source', 'post_author' => 1, 'meta_input' => array( '_elementor_template_type' => $type, '_elementor_conditions' => array( $condition ), '_elementor_edit_mode' => 'builder', '_elementor_data' => '[]' ) ) ), true );
	$assert( is_int( $source_id ) && 0 < $source_id, 'inactive native template source inserted' );
	$posts[] = $source_id;
	$source_doc = \Elementor\Plugin::instance()->documents->get( $source_id );
	$assert( $source_doc instanceof \Elementor\Core\Base\Document && true === $source_doc->save( array( 'elements' => array() ) ), 'source saved by native editor' );
	$source_before = wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) );
	$reader = new NativeElementorGraphProvider();
	$source = $reader->read_saved_bundle_for_post( $source_id );
	$scope = (object) array( 'directory_id' => (string) $directory_id, 'view' => 'single', 'breakpoint_id' => null, 'interaction' => 'normal' );
	$graph = (object) array( 'document' => (object) array( 'builder' => 'elementor', 'native_kind' => 'template:single_listing', 'native_id' => 'post:' . $source_id ), 'version' => (object) array( 'source_hash' => hash( 'sha256', $source ), 'editor_epoch' => null ), 'completeness' => 'complete', 'consumer_coverage' => 'complete', 'nodes' => array( (object) array( 'id' => 'root', 'provider_id' => 'directorist-ai', 'native_id' => 'elementor-document', 'locator' => (object) array( 'slot_path' => array( 'document' ) ), 'scope' => $scope, 'opaque_ref' => null ) ), 'edges' => array() );
	$changes = array( (object) array( 'op' => 'insert', 'parent_id' => 'root', 'position' => 0, 'scope' => $scope, 'subtree' => (object) array( 'root_node_id' => 'owned-heading', 'nodes' => array( (object) array( 'node_id' => 'owned-heading', 'provider_id' => 'elementor/core', 'native_id' => 'heading', 'attributes' => (object) array( 'title' => 'Reviewed single listing' ) ) ), 'edges' => array() ) ) );
	$stage_operation = 'el-assign-stage-' . bin2hex( random_bytes( 8 ) );
	$stage = ( new ElementorNativeDraftWriter() )->stage( 'post:' . $source_id, $source, $graph, $changes, $stage_operation, static function (): void {} );
	$draft_id = $stage->draft_post_id ?? 0;
	if ( is_int( $draft_id ) && 0 < $draft_id ) {
		$posts[] = $draft_id;
	}
	$assert( 'succeeded' === $stage->status && 0 < $draft_id, 'owned unassigned native draft staged' );
	$adapter = new ElementorTemplateAssignmentAdapter();
	$before = $adapter->inspect( $draft_id, $stage_operation, $directory_id );
	$assert( 'elementor' === $before->builder && 'template:single_listing' === $before->native_kind && in_array( 'post:' . $listing_id, $before->consumer_ids, true ) && 1 <= $before->consumer_count, 'inspect resolves exact native consumer' );
	$draft_before = wp_json_encode( array( get_post( $draft_id ), get_post_meta( $draft_id ) ) );
	$denied = false;
	wp_set_current_user( 0 );
	try {
		$adapter->inspect( $draft_id, $stage_operation, $directory_id );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$denied = 'evidence_stale' === $error->error_code();
	}
	wp_set_current_user( 1 );
	$assert( $denied && $draft_before === wp_json_encode( array( get_post( $draft_id ), get_post_meta( $draft_id ) ) ), 'guest cannot inspect or mutate assignment' );
	$stale = false;
	try {
		$adapter->assign( $draft_id, $stage_operation, $directory_id, 'el-assign-stale', str_repeat( '0', 64 ), $before->impact_hash, static function (): void {} );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$stale = 'stale_version' === $error->error_code();
	}
	$assert( $stale && $draft_before === wp_json_encode( array( get_post( $draft_id ), get_post_meta( $draft_id ) ) ), 'stale review cannot publish draft' );
	$operation = 'el-assign-' . bin2hex( random_bytes( 8 ) );
	$pre_commit = 0;
	$assigned = $adapter->assign( $draft_id, $stage_operation, $directory_id, $operation, $before->before_hash, $before->impact_hash, static function () use ( &$pre_commit ): void { ++$pre_commit; } );
	$assert( 'succeeded' === $assigned->state && 1 === $pre_commit, 'native reviewed assignment committed once' );
	$assert( 'publish' === get_post_status( $draft_id ) && array( $condition ) === get_post_meta( $draft_id, '_elementor_conditions', true ), 'Pro condition and publish status have exact readback' );
	$assert( $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'inactive source post and metadata remain unchanged' );
	$repeat = $adapter->reconcile( $draft_id, $stage_operation, $directory_id, $operation, $before->before_hash, $before->impact_hash );
	$assert( 'succeeded' === $repeat->state && $assigned->after_hash === $repeat->after_hash, 'read-only reconciliation finds exact operation marker' );
	global $wp_query;
	$old_query = $wp_query;
	$wp_query = new WP_Query( array( 'post_type' => $listing_type, 'p' => $listing_id ) );
	$manager = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();
	$manager->clear_location_cache();
	$documents = $manager->get_documents_for_location( 'single' );
	$wp_query = $old_query;
	$assert( isset( $documents[ $draft_id ] ), 'Pro native frontend resolver selects assigned template for listing' );
	$changed = (string) get_post_meta( $draft_id, '_elementor_data', true );
	update_post_meta( $draft_id, '_elementor_data', $changed . ' ' );
	$restore_denied = false;
	try {
		$adapter->restore( $draft_id, $stage_operation, $directory_id, $operation, 'el-restore-stale', $assigned->after_hash, $before->impact_hash, $before->before_native, static function (): void {} );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$restore_denied = 'evidence_stale' === $error->error_code();
	}
	update_post_meta( $draft_id, '_elementor_data', $changed );
	$assert( $restore_denied && 'publish' === get_post_status( $draft_id ), 'newer native content refuses inverse restore' );
	$restoration_operation = 'el-restore-' . bin2hex( random_bytes( 8 ) );
	$restored = $adapter->restore( $draft_id, $stage_operation, $directory_id, $operation, $restoration_operation, $assigned->after_hash, $before->impact_hash, $before->before_native, static function (): void {} );
	$assert( 'succeeded' === $restored->state && 'draft' === get_post_status( $draft_id ) && in_array( get_post_meta( $draft_id, '_elementor_conditions', true ), array( '', array() ), true ), 'separate inverse deactivates and unassigns exact draft' );
	$repeat_restore = $adapter->reconcile_restore( $draft_id, $stage_operation, $directory_id, $operation, $restoration_operation, $assigned->after_hash, $before->impact_hash, $before->before_native );
	$assert( 'succeeded' === $repeat_restore->state && $restored->after_hash === $repeat_restore->after_hash, 'read-only inverse reconciliation verifies marker' );
	$assert( $source_before === wp_json_encode( array( get_post( $source_id ), get_post_meta( $source_id ) ) ), 'source remains byte preserved after inverse' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor native single assignment', 'checks' => $checks, 'status' => 'passed' ) ) );
} finally {
	foreach ( array_reverse( $posts ) as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $terms as $id ) {
		wp_delete_term( $id, ATBDP_DIRECTORY_TYPE );
	}
	wp_set_current_user( $previous_user );
}
