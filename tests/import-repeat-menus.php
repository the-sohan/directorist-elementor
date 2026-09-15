<?php
// Run with wp --path=<qa-install> eval-file tests/import-repeat-menus.php.
use DirectoristElementor\ElementorV4\Templates\ImportSession;
use DirectoristElementor\ElementorV4\Templates\TemplateImportService;
$service = TemplateImportService::get_instance();
$call = static function ( $name, ...$args ) use ( $service ) {
    $method = new ReflectionMethod( $service, $name );
    $method->setAccessible( true );
    return $method->invoke( $service, ...$args );
};
$assert = static function ( $ok, $message ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
};
$fixture = 'directorist-menu-regression-' . wp_generate_uuid4();
$menu = wp_create_nav_menu( $fixture );
$pages = [];
$items = [];
$error = null;
try {
    foreach ( [ 'update', 'skip' ] as $behavior ) {
        $uid = $fixture . ':' . $behavior;
        $persistent = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $uid ] );
        $temporary = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $uid . '-temporary' ] );
        $pages = array_merge( $pages, [ $persistent, $temporary ] );
        update_post_meta( $persistent, '_directorist_import_source_uid', $uid );
        update_post_meta( $temporary, '_elementor_import_session_id', $fixture );
        $item = wp_update_nav_menu_item( $menu, 0, [
            'menu-item-type' => 'post_type', 'menu-item-object' => 'page',
            'menu-item-object-id' => $temporary, 'menu-item-status' => 'publish',
        ] );
        $items[] = $item;
        update_post_meta( $item, '_elementor_import_session_id', $fixture );
        $result = $call( 'resolve_imported_post_conflict', $temporary, $uid, 'page', '200001', $behavior );
        $assert( $persistent === $result['post_id'] && ! get_post( $temporary ), 'Temporary page did not merge.' );
        $assert( get_post( $item ) && $persistent === (int) get_post_meta( $item, '_menu_item_object_id', true ), 'Page deletion removed the native menu item: ' . $behavior );
    }
    $session = new ImportSession( $fixture, '1.0.0' );
    $session->map_id( 'post_source_id', '200001', $item );
    $session->map_id( 'post_source_id:page', '200001', $persistent );
    $meta = [ '_menu_item_type' => 'post_type', '_menu_item_object' => 'page', '_menu_item_object_id' => 200001 ];
    $assert( $persistent === $call( 'resolve_imported_nav_menu_source_object_id', $session, $meta ), 'Menu target used the generic cross-type mapping.' );
    $meta['_menu_item_object_id'] = $persistent;
    $assert( 0 === $call( 'resolve_imported_nav_menu_source_object_id', $session, $meta ), 'An unmapped source ID was used as a destination ID.' );
} catch ( Throwable $e ) {
    $error = $e->getMessage();
} finally {
    foreach ( $items as $id ) { wp_delete_post( $id, true ); }
    foreach ( $pages as $id ) { wp_delete_post( $id, true ); }
    if ( ! is_wp_error( $menu ) ) { wp_delete_nav_menu( $menu ); }
}
if ( null !== $error ) { WP_CLI::error( $error ); }
WP_CLI::success( 'Native menu items survive update/skip merges and resolve typed targets without raw source-ID fallback.' );
