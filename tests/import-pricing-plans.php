<?php
// Run with wp --path=<qa-install> eval-file tests/import-pricing-plans.php.
require_once dirname( __DIR__ ) . '/inc/elementor-v4/templates/PricingPlanTableImporter.php';
$importer = new DirectoristElementor\ElementorV4\Templates\PricingPlanTableImporter();
global $wpdb;
$package = 'directorist-pricing-import-regression-' . wp_generate_uuid4();
$option = 'directorist_pricing_plans_template_import_map';
$term = wp_insert_term( $package, 'atbdp_listing_types' );
if ( is_wp_error( $term ) ) { WP_CLI::error( $term->get_error_message() ); }
$directory_id = (int) $term['term_id'];
$original_maps = get_option( $option, [] );
$tables = [
    'plans' => $wpdb->prefix . 'directorist_plans',
    'features' => $wpdb->prefix . 'directorist_plan_features',
    'configurations' => $wpdb->prefix . 'directorist_plan_app_configurations',
];
$assert = static function ( bool $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
};
$args = [ 'package_id' => $package, 'conflict_behavior' => 'update', 'term_id_map' => [ 'atbdp_listing_types' => [ 200001 => $directory_id ] ] ];
$plan = [
    'source_id' => 200010, 'directory_type_id' => 200001, 'title' => $package,
    'price' => '12.50', 'fee_type' => 'paid', 'type' => 'pay_per_listing', 'is_published' => 1,
    'features' => [ [ 'feature_key' => 'tax_input[at_biz_dir-tags][]', 'is_enabled' => 1, 'is_show_in_pricing_table' => 1, 'data' => [ 'limit' => 3, 'is_unlimited' => false ] ] ],
    'app_configurations' => [ [ 'type' => 'stripe', 'product_id' => 'qa-product', 'product_price' => 'qa-price' ] ],
];
$payload = [ 'schema_version' => 'directorist-pricing-plans-v1', 'plans' => [ $plan, array_merge( $plan, [ 'source_id' => 200011, 'fallback_source_plan_id' => 200010 ] ) ] ];
$error = null;
try {
    $result = $importer->import( $payload, $args );
    $assert( ! is_wp_error( $result ) && 2 === $result['imported'], 'Plans were not created: ' . ( is_wp_error( $result ) ? $result->get_error_message() : wp_json_encode( $result ) ) );
    $id = $result['plan_id_map'][200010];
    $fallback_id = $result['plan_id_map'][200011];
    $assert( 'tax_input[at_biz_dir-tags][]' === $wpdb->get_var( $wpdb->prepare( "SELECT feature_key FROM {$tables['features']} WHERE plan_id = %d", $id ) ), 'A bracketed submission-field identifier was damaged.' );
    $assert( $directory_id === (int) $wpdb->get_var( $wpdb->prepare( "SELECT directory_type_id FROM {$tables['plans']} WHERE id = %d", $id ) ), 'Directory ID was not remapped.' );
    $assert( $id === (int) $wpdb->get_var( $wpdb->prepare( "SELECT fallback_plan_id FROM {$tables['plans']} WHERE id = %d", $fallback_id ) ), 'Fallback relationship was not remapped.' );
    $assert( [ 'limit' => 3, 'is_unlimited' => false ] === json_decode( $wpdb->get_var( $wpdb->prepare( "SELECT data FROM {$tables['features']} WHERE plan_id = %d", $id ) ), true ), 'Feature data changed.' );
    $assert( 'qa-product' === $wpdb->get_var( $wpdb->prepare( "SELECT product_id FROM {$tables['configurations']} WHERE plan_id = %d", $id ) ), 'Payment configuration was lost.' );
    $payload['plans'][0]['price'] = '99.25';
    $result = $importer->import( $payload, $args );
    $assert( ! is_wp_error( $result ) && 2 === $result['updated'] && $id === $result['plan_id_map'][200010], 'Update created new plans.' );
    $assert( 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['features']} WHERE plan_id = %d", $id ) ), 'Update duplicated features.' );
    $payload['plans'][0]['price'] = '10.00';
    $args['conflict_behavior'] = 'skip';
    $result = $importer->import( $payload, $args );
    $assert( ! is_wp_error( $result ) && 2 === $result['skipped'] && '99.25' === $wpdb->get_var( $wpdb->prepare( "SELECT price FROM {$tables['plans']} WHERE id = %d", $id ) ), 'Skip changed existing plans.' );
    $args['conflict_behavior'] = 'duplicate';
    $result = $importer->import( $payload, $args );
    $assert( ! is_wp_error( $result ) && 2 === $result['imported'] && $id !== $result['plan_id_map'][200010], 'Duplicate reused existing plans.' );
    $args['conflict_behavior'] = 'replace';
    $result = $importer->import( $payload, $args );
    $assert( ! is_wp_error( $result ) && 2 === $result['replaced'] && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['plans']} WHERE id = %d", $id ) ), 'Replace retained the old owned plan.' );
    $args['term_id_map'] = [];
    $result = $importer->import( $payload, $args );
    $assert( ! is_wp_error( $result ) && 2 === $result['skipped'] && 2 === count( $result['warnings'] ), 'Missing directory mapping was not reported.' );
    $args['term_id_map'] = [ 'atbdp_listing_types' => [ 200001 => $directory_id ] ];
    $args['conflict_behavior'] = 'duplicate';
    $count_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['plans']}" );
    $map_before = get_option( $option, [] );
    $fail_child_write = static fn( $query ) => str_starts_with( $query, 'INSERT INTO `' . $tables['features'] . '`' )
        ? 'INSERT INTO `' . $wpdb->prefix . 'directorist_import_missing_test_table` VALUES (1)' : $query;
    $suppressed = $wpdb->suppress_errors( true );
    add_filter( 'query', $fail_child_write );
    try {
        $result = $importer->import( $payload, $args );
    } finally {
        remove_filter( 'query', $fail_child_write );
        $wpdb->suppress_errors( $suppressed );
    }
    $assert( is_wp_error( $result ) && $count_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['plans']}" ), 'Failed feature write left a partially imported plan.' );
    $assert( $map_before === get_option( $option, [] ), 'Failed transaction persisted plan ID mappings.' );
    $payload['schema_version'] = 'invalid';
    $assert( is_wp_error( $importer->import( $payload, $args ) ), 'Unsupported schema was accepted.' );
} catch ( Throwable $e ) {
    $error = $e->getMessage();
} finally {
    $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['plans']} WHERE directory_type_id = %d", $directory_id ) );
    foreach ( $ids as $id ) {
        $wpdb->delete( $tables['features'], [ 'plan_id' => $id ] );
        $wpdb->delete( $tables['configurations'], [ 'plan_id' => $id ] );
        $wpdb->delete( $tables['plans'], [ 'id' => $id ] );
    }
    update_option( $option, $original_maps, false );
    wp_delete_term( $directory_id, 'atbdp_listing_types' );
}
if ( null !== $error ) { WP_CLI::error( $error ); }
WP_CLI::success( 'Pricing create, update, skip, duplicate, replace, feature/configuration and relationship checks passed.' );
