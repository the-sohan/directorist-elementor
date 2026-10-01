<?php
// Run with wp --path=<qa-install> eval-file tests/import-directory-default.php.
$service = DirectoristElementor\ElementorV4\Templates\TemplateImportService::get_instance();
$method = new ReflectionMethod( $service, 'restore_default_directory' );
$method->setAccessible( true );
$before = [];
foreach ( get_terms( [ 'taxonomy' => 'atbdp_listing_types', 'hide_empty' => false ] ) as $directory ) {
    $before[ $directory->term_id ] = get_term_meta( $directory->term_id, '_default', false );
}
$ids = [];
$error = null;
$assert = static function ( $ok, $message ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
};
try {
    foreach ( [ 'original', 'imported' ] as $name ) {
        $term = wp_insert_term( 'directorist-default-regression-' . $name . '-' . wp_generate_uuid4(), 'atbdp_listing_types' );
        $assert( ! is_wp_error( $term ), 'Fixture directory could not be created.' );
        $ids[] = (int) $term['term_id'];
        update_term_meta( (int) $term['term_id'], '_default', '1' );
    }
    $method->invoke( $service, $ids[1] );
    $defaults = get_terms( [ 'taxonomy' => 'atbdp_listing_types', 'hide_empty' => false, 'meta_key' => '_default', 'meta_value' => '1', 'fields' => 'ids' ] );
    $assert( [ $ids[1] ] === array_map( 'intval', $defaults ), 'Imported settings left multiple default directories.' );
    $assert( $ids[1] === (int) directorist_get_default_directory(), 'Core did not query the imported default.' );
    $method->invoke( $service, $ids[0] );
    $assert( $ids[0] === (int) directorist_get_default_directory() && '0' === get_term_meta( $ids[1], '_default', true ), 'Preserved destination default was not exclusive.' );
    $restore = new ReflectionMethod( $service, 'import_directory_types_component' );
    $restore->setAccessible( true );
    $session = new DirectoristElementor\ElementorV4\Templates\ImportSession( 'directorist-default-regression', '1.0.0' );
    $component = [
        'schema_version' => 'directorist-directory-types-v1',
        'directories' => [ [ 'source_id' => 200001, 'meta' => [ '_default' => '1' ] ] ],
    ];
    $map = [ 'atbdp_listing_types' => [ 200001 => $ids[1] ] ];
    $result = $restore->invoke( $service, $session, $component, $map, [], 'update', '', false );
    $assert( [] === $result['errors'] && $ids[0] === (int) directorist_get_default_directory(), 'Settings-disabled component changed the destination default.' );
    $result = $restore->invoke( $service, $session, $component, $map, [], 'update', '', true );
    $assert( [] === $result['errors'] && $ids[1] === (int) directorist_get_default_directory(), 'Settings-enabled component did not select the mapped source default.' );
    $method->invoke( $service, 0 );
    $assert( $ids[1] === (int) directorist_get_default_directory(), 'Unmapped source default cleared destination settings.' );
} catch ( Throwable $e ) {
    $error = $e->getMessage();
} finally {
    foreach ( $ids as $id ) { wp_delete_term( $id, 'atbdp_listing_types' ); }
    foreach ( $before as $id => $values ) {
        delete_term_meta( $id, '_default' );
        foreach ( $values as $value ) { add_term_meta( $id, '_default', $value ); }
    }
}
if ( null !== $error ) { WP_CLI::error( $error ); }
WP_CLI::success( 'Imported/preserved directory defaults are exclusive and unmapped defaults leave destination settings intact.' );
