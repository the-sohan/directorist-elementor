<?php
/** Disposable mixed native archive page, private draft, and listing facts. */

defined( 'WP_CLI' ) && WP_CLI || exit( 2 );

use DirectoristElementor\AI\ElementorNativeDraftWriter;
use DirectoristElementor\AI\NativeElementorGraphProvider;
use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Render\SearchFormRenderService;

$mode  = $args[0] ?? '';
$state = '/repo/.qa/publication/p5-elementor-mixed-native.json';
if ( ! in_array( $mode, array( 'setup', 'readback', 'cleanup' ), true ) || ! str_contains( ABSPATH, '/.qa/integration/wp71/' ) || 'DirectoristAI-tests' !== get_bloginfo( 'name' ) ) {
	exit( 2 );
}

$widget = static fn( string $id, string $type, array $settings = array() ): array => array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array(), 'isInner' => false );
$assert = static function ( bool $pass, string $label ): void {
	if ( ! $pass ) {
		throw new RuntimeException( 'Mixed native fixture: ' . $label );
	}
};

if ( 'setup' === $mode ) {
	$assert( ! is_file( $state ) && class_exists( ElementorNativeDraftWriter::class ), 'clean installed authoring adapter' );
	$previous = get_current_user_id();
	wp_set_current_user( 1 );
	$owned = array( 'contract' => 'dai-p5-el-mixed-v1', 'token' => wp_generate_uuid4(), 'posts' => array(), 'terms' => array() );
	try {
		foreach ( array( 'A', 'B' ) as $letter ) {
			$term = wp_insert_term( 'P5 mixed ' . $letter . ' ' . bin2hex( random_bytes( 4 ) ), ATBDP_DIRECTORY_TYPE );
			$assert( is_array( $term ) && isset( $term['term_id'] ), 'directory created' );
			$id = (int) $term['term_id'];
			$owned['terms'][] = $id;
			$owned[ 'directory_' . strtolower( $letter ) ] = $id;
			update_term_meta( $id, 'submission_form_fields', array( 'fields' => array( 'badge' => array( 'widget_group' => 'custom', 'widget_name' => 'text', 'widget_key' => 'badge', 'field_key' => 'badge', 'type' => 'text', 'label' => 'Badge' ) ), 'groups' => array( array( 'label' => 'Main', 'fields' => array( 'badge' ) ) ) ) );
			update_term_meta( $id, 'search_form_fields', array( 'fields' => array( 'title' => array( 'widget_group' => 'available_widgets', 'widget_name' => 'title', 'widget_key' => 'title', 'type' => 'text', 'label' => 'Listing title' ) ), 'groups' => array( array( 'label' => 'Basic', 'fields' => array( 'title' ) ) ) ) );
			for ( $i = 1; $i <= ( 'A' === $letter ? 3 : 1 ); ++$i ) {
				$title = 'P5 Native ' . $letter . $i . ' ' . substr( $owned['token'], 0, 8 );
				$listing = wp_insert_post( array( 'post_type' => DirectoristBridge::get_instance()->get_listing_post_type(), 'post_status' => 'publish', 'post_author' => 1, 'post_title' => $title ), true );
				$assert( is_int( $listing ) && $listing > 0 && true === directorist_set_listing_directory( $listing, $id ), 'native listing directory bound' );
				$owned['posts'][] = $listing;
				$owned['listing_' . strtolower( $letter ) . $i] = $listing;
				update_post_meta( $listing, 'badge', $letter . $i . '-FACT' );
			}
		}
		$a = $owned['directory_a'];
		$b = $owned['directory_b'];
		$active = 'dir-' . $a . '-grid';
		$hidden = array();
		foreach ( array( 'list', 'map' ) as $view ) {
			$hidden[ 'dir-' . $a . '-' . $view ] = array( 'directory_type_id' => $a, 'view_type' => $view, 'elements' => array( $widget( 'ah' . $view, 'directorist_listing_card_title', array( '_title' => 'A ' . $view ) ) ) );
		}
		foreach ( array( 'grid', 'list', 'map' ) as $view ) {
			$hidden[ 'dir-' . $b . '-' . $view ] = array( 'directory_type_id' => $b, 'view_type' => $view, 'elements' => array( $widget( 'bh' . $view, 'directorist_listing_card_title', array( '_title' => 'B ' . $view ) ) ) );
		}
		$active_fields = array( $widget( 'atitl01', 'directorist_listing_card_title' ), $widget( 'abadge1', 'directorist_listing_card_custom_text', array( 'custom_field' => $a . '|badge' ) ) );
		$hidden[ $active ] = array( 'directory_type_id' => $a, 'view_type' => 'grid', 'elements' => $active_fields );
		$children = SearchFormRenderService::get_instance()->get_default_search_child_elements( $a );
		$assert( count( $children ) > 2, 'native search composition includes a real title field' );
		foreach ( $children as $index => &$child ) { $child['id'] = sprintf( 'srch%03d', $index ); }
		unset( $child );
		$tree = array( array( 'id' => 'rootmix1', 'elType' => 'container', 'settings' => array( 'content_width' => 'boxed', 'width' => array( 'size' => 1180, 'unit' => 'px' ) ), 'isInner' => false, 'elements' => array(
			$widget( 'headmix1', 'heading', array( 'title' => 'P5 Mixed Native Archive', 'align' => 'left', 'align_mobile_extra' => 'right', 'align_mobile' => 'center' ) ),
			array( 'id' => 'loopmix1', 'elType' => 'directorist_listings_loop', 'settings' => array( 'active_directory_type_id' => (string) $a, 'directory_type_ids' => array( (string) $a, (string) $b ), 'active_view_type' => 'grid', 'view_type' => 'grid', 'listings_per_page' => 2, 'columns' => '3', 'columns_mobile' => '1' ), 'isInner' => true, 'elements' => array(
				$widget( 'types001', 'directorist_search_directory_types' ),
				array( 'id' => 'search01', 'elType' => 'directorist_listings_search', 'settings' => array(), 'isInner' => true, 'elements' => $children ),
				$widget( 'filter01', 'directorist_listings_filters' ),
				$widget( 'header01', 'directorist_listings_header' ),
				array( 'id' => 'cardmix1', 'elType' => 'directorist_listing_card_template', 'settings' => array( 'active_template_key' => $active, 'scoped_templates' => wp_json_encode( $hidden ) ), 'isInner' => true, 'elements' => $active_fields ),
				$widget( 'paging01', 'directorist_listings_pagination' ),
			) ),
		) ) );
		$source_id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_author' => 1, 'post_title' => 'P5 mixed native archive source', 'meta_input' => array( '_elementor_edit_mode' => 'builder', '_dai_p5_mixed' => $owned['token'] ) ) ), true );
		$assert( is_int( $source_id ) && $source_id > 0, 'page-backed archive source created' );
		$owned['posts'][] = $source_id;
		$owned['source_id'] = $source_id;
		$document = \Elementor\Plugin::instance()->documents->get( $source_id, false );
		$assert( $document instanceof \Elementor\Core\Base\Document && true === $document->save( array( 'elements' => $tree ) ), 'mixed source saved through native document' );
		$source = ( new NativeElementorGraphProvider() )->read_saved_bundle_for_post( $source_id );
		$owned['source_hash'] = hash( 'sha256', $source );
		$owned['source_data_hash'] = hash( 'sha256', (string) get_post_meta( $source_id, '_elementor_data', true ) );
		$scope = (object) array( 'directory_id' => (string) $a, 'view' => 'grid', 'breakpoint_id' => null, 'interaction' => 'normal' );
		$graph = (object) array( 'document' => (object) array( 'builder' => 'elementor', 'native_kind' => 'page', 'native_id' => 'post:' . $source_id ), 'version' => (object) array( 'source_hash' => $owned['source_hash'], 'editor_epoch' => null ), 'completeness' => 'complete', 'consumer_coverage' => 'complete', 'nodes' => array( (object) array( 'id' => 'active-card', 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listing_card_template', 'locator' => (object) array( 'slot_path' => array( 'document', 'i0', 'elements', 'i1', 'elements', 'i4' ), 'native_id' => 'cardmix1' ), 'scope' => $scope, 'opaque_ref' => null ) ), 'edges' => array( (object) array( 'source' => 'active-card', 'target' => 'active-title', 'kind' => 'contains', 'scope' => $scope, 'target_document_key' => null ), (object) array( 'source' => 'active-card', 'target' => 'active-badge', 'kind' => 'contains', 'scope' => $scope, 'target_document_key' => null ) ) );
		$change = (object) array( 'op' => 'insert', 'parent_id' => 'active-card', 'position' => 2, 'scope' => $scope, 'subtree' => (object) array( 'root_node_id' => 'new-excerpt', 'nodes' => array( (object) array( 'node_id' => 'new-excerpt', 'provider_id' => 'directorist-elementor', 'native_id' => 'directorist_listing_card_excerpt', 'attributes' => new stdClass() ) ), 'edges' => array() ) );
		$receipt = ( new ElementorNativeDraftWriter() )->stage( $source_id, $source, $graph, array( $change ), 'el-mixed-' . bin2hex( random_bytes( 8 ) ), static function (): void {} );
		$assert( 'succeeded' === $receipt->status && $receipt->draft_post_id > 0, 'private mixed draft staged' );
		$owned['draft_id'] = $receipt->draft_post_id;
		$owned['posts'][] = $receipt->draft_post_id;
		$draft_tree = json_decode( (string) get_post_meta( $receipt->draft_post_id, '_elementor_data', true ), true, 48, JSON_THROW_ON_ERROR );
		$card = $draft_tree[0]['elements'][1]['elements'][4] ?? array();
		$assert( 'directorist_listing_card_excerpt' === ( $card['elements'][2]['widgetType'] ?? null ), 'active card contains reviewed excerpt field' );
		$owned['hidden_hash'] = hash( 'sha256', wp_json_encode( array_diff_key( $hidden, array( $active => true ) ) ) );
		$owned['draft_before_hash'] = hash( 'sha256', (string) get_post_meta( $receipt->draft_post_id, '_elementor_data', true ) );
		file_put_contents( $state, wp_json_encode( $owned ), LOCK_EX );
		chmod( $state, 0600 );
		WP_CLI::line( wp_json_encode( array( 'status' => 'prepared', 'source_id' => $source_id, 'draft_id' => $receipt->draft_post_id, 'directory_a' => $a, 'directory_b' => $b, 'listing_a_ids' => array( $owned['listing_a1'], $owned['listing_a2'], $owned['listing_a3'] ), 'listing_b_id' => $owned['listing_b1'], 'source_data_hash' => $owned['source_data_hash'], 'draft_before_hash' => $owned['draft_before_hash'] ) ) );
	} catch ( Throwable $error ) {
		foreach ( array_reverse( $owned['posts'] ) as $id ) { wp_delete_post( $id, true ); }
		foreach ( $owned['terms'] as $id ) { wp_delete_term( $id, ATBDP_DIRECTORY_TYPE ); }
		throw $error;
	} finally {
		wp_set_current_user( $previous );
	}
	return;
}

$assert( is_file( $state ) && 0600 === ( fileperms( $state ) & 0777 ), 'owned state exists' );
$owned = json_decode( (string) file_get_contents( $state ), true, 32, JSON_THROW_ON_ERROR );
$source_id = (int) ( $owned['source_id'] ?? 0 );
$draft_id = (int) ( $owned['draft_id'] ?? 0 );
$assert( 'dai-p5-el-mixed-v1' === ( $owned['contract'] ?? null ) && $source_id > 0 && $draft_id > 0 && $owned['token'] === get_post_meta( $source_id, '_dai_p5_mixed', true ) && $source_id === (int) get_post( $draft_id )->post_parent, 'owned source and draft lineage' );

if ( 'readback' === $mode ) {
	$source_data = (string) get_post_meta( $source_id, '_elementor_data', true );
	$draft_data = (string) get_post_meta( $draft_id, '_elementor_data', true );
	$tree = json_decode( $draft_data, true, 48, JSON_THROW_ON_ERROR );
	$loop = $tree[0]['elements'][1] ?? array();
	$card = $loop['elements'][4] ?? array();
	$scopes = json_decode( html_entity_decode( (string) ( $card['settings']['scoped_templates'] ?? '' ), ENT_QUOTES, 'UTF-8' ), true, 48, JSON_THROW_ON_ERROR );
	$active = 'dir-' . $owned['directory_a'] . '-grid';
	$hidden_hash = hash( 'sha256', wp_json_encode( array_diff_key( $scopes, array( $active => true ) ) ) );
	$assert( hash_equals( $owned['source_data_hash'], hash( 'sha256', $source_data ) ), 'published source remains byte unchanged' );
	$assert( hash_equals( $owned['hidden_hash'], $hidden_hash ), 'A hidden views and B directory scopes remain unchanged' );
	$assert( 'directorist_listing_card_custom_text' === ( $card['elements'][1]['widgetType'] ?? null ) && 'directorist_listing_card_excerpt' === ( $card['elements'][2]['widgetType'] ?? null ) && (string) $owned['directory_a'] === (string) ( $loop['settings']['active_directory_type_id'] ?? null ), 'custom fact, reviewed excerpt, and directory survived native editor save' );
	$assert( 'draft' === get_post_status( $draft_id ) && 'publish' === get_post_status( $source_id ), 'private draft and published source statuses preserved' );
	WP_CLI::line( wp_json_encode( array( 'status' => 'readback', 'source_id' => $source_id, 'source_url' => get_permalink( $source_id ), 'draft_id' => $draft_id, 'source_preserved' => true, 'hidden_preserved' => true, 'draft_changed' => ! hash_equals( $owned['draft_before_hash'], hash( 'sha256', $draft_data ) ), 'children' => array_map( static fn( array $x ): string => $x['widgetType'] ?? $x['elType'], $loop['elements'] ?? array() ), 'listing_a_ids' => array( $owned['listing_a1'], $owned['listing_a2'], $owned['listing_a3'] ), 'listing_a_urls' => array_map( 'get_permalink', array( $owned['listing_a1'], $owned['listing_a2'], $owned['listing_a3'] ) ), 'listing_b_id' => $owned['listing_b1'], 'breakpoints' => array_keys( \Elementor\Plugin::instance()->breakpoints->get_active_breakpoints() ), 'theme' => get_stylesheet(), 'theme_version' => wp_get_theme()->get( 'Version' ), 'elementor' => ELEMENTOR_VERSION, 'provider' => defined( 'IS_PRO_ELEMENTS' ) ? 'pro-elements' : 'elementor-pro' ) ) );
	return;
}

$previous = get_current_user_id();
wp_set_current_user( 1 );
try {
	foreach ( array_reverse( $owned['posts'] ) as $id ) { $assert( null !== get_post( $id ), 'owned post exists before cleanup' ); wp_delete_post( $id, true ); }
	foreach ( $owned['terms'] as $id ) { wp_delete_term( $id, ATBDP_DIRECTORY_TYPE ); }
	unlink( $state );
	WP_CLI::line( wp_json_encode( array( 'status' => 'cleaned', 'post_count' => count( $owned['posts'] ), 'term_count' => count( $owned['terms'] ) ) ) );
} finally {
	wp_set_current_user( $previous );
}
