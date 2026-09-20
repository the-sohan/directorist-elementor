<?php
// Run through WP-CLI on an Elementor QA site.
$renderer = DirectoristElementor\ElementorV4\Render\TaxonomyCompositionRenderService::get_instance();
$method = new ReflectionMethod( $renderer, 'with_imported_term_order' );
$method->setAccessible( true );
$ids = [];
$error = null;
$assert = static function ( bool $valid, string $message ): void {
    if ( ! $valid ) { throw new RuntimeException( $message ); }
};
try {
    foreach ( [ 'A', 'B', 'C', 'D' ] as $name ) {
        $term = wp_insert_term( $name . '-' . wp_generate_uuid4(), 'at_biz_dir-category' );
        $assert( ! is_wp_error( $term ), 'Term fixture failed.' );
        $ids[] = (int) $term['term_id'];
    }
    $order = [ $ids[2], $ids[0], $ids[1] ];
    $attributes = [ 'orderby' => 'id', 'imported_term_order' => implode( ',', $order ) ];
    $query = [ 'taxonomy' => 'at_biz_dir-category', 'hide_empty' => false, 'include' => $ids, 'orderby' => 'id', 'order' => 'ASC', 'fields' => 'ids' ];
    $fetch = static fn( $args ) => array_map( 'intval', get_terms( $args ) );
    $actual = $method->invoke( $renderer, 'directorist_all_categories', $attributes, static fn() => $fetch( $query ) );
    $expected = array_merge( $order, [ $ids[3] ] );
    $assert( $actual === $expected, 'Source ID order or visibility of new local terms was lost.' );
    $actual = $method->invoke( $renderer, 'directorist_all_categories', $attributes, static fn() => $fetch( array_merge( $query, [ 'order' => 'DESC' ] ) ) );
    $assert( $actual === array_reverse( $expected ), 'Descending source order failed.' );
    $actual = $method->invoke( $renderer, 'directorist_all_categories', $attributes, static fn() => $fetch( array_merge( $query, [ 'number' => 2, 'offset' => 2 ] ) ) );
    $assert( $actual === array_slice( $expected, 2, 2 ), 'Pagination did not use the source order.' );
    $assert( $fetch( $query ) === $ids, 'The scoped order filter leaked into another query.' );
    $actual = $method->invoke( $renderer, 'directorist_all_categories', array_merge( $attributes, [ 'orderby' => 'name' ] ), static fn() => $fetch( array_merge( $query, [ 'orderby' => 'name' ] ) ) );
    $assert( $actual === $ids, 'Name sorting was overridden.' );
    try {
        $method->invoke( $renderer, 'directorist_all_categories', $attributes, static function () { throw new RuntimeException( 'Fixture exception' ); } );
    } catch ( RuntimeException $exception ) {}
    $assert( $fetch( $query ) === $ids, 'The order filter leaked after a render exception.' );
} catch ( Throwable $exception ) {
    $error = $exception->getMessage();
} finally {
    foreach ( $ids as $id ) { wp_delete_term( $id, 'at_biz_dir-category' ); }
}
if ( $error ) { WP_CLI::error( $error ); }
WP_CLI::success( 'Imported term order, ascending/descending, pagination, new terms and filter isolation passed.' );
