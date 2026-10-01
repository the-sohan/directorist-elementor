<?php
// Run through WP-CLI on a disposable QA site with Pricing Plans v4 active.
require_once dirname( __DIR__ ) . '/inc/elementor-v4/templates/PricingPlanTableImporter.php';
$importer = new DirectoristElementor\ElementorV4\Templates\PricingPlanTableImporter();
$import = static fn( $data, $args ) => $importer->import( $data, $args );

global $wpdb;
$token = 'demo-assignment-' . wp_generate_uuid4();
$directory = wp_insert_term( $token, 'atbdp_listing_types' );
if ( is_wp_error( $directory ) ) { WP_CLI::error( $directory->get_error_message() ); }
$directory_id = (int) $directory['term_id'];
$plan_maps = get_option( 'directorist_pricing_plans_template_import_map', [] );
$divi_maps = get_option( 'directorist_divi_pricing_plan_import_map', [] );
$package_maps = get_option( 'directorist_template_listing_packages', [] );
$old_user = get_current_user_id();
wp_set_current_user( 1 );
$plans_table = $wpdb->prefix . 'directorist_plans';
$packages_table = $wpdb->prefix . 'directorist_user_packages';
$orders_table = $wpdb->prefix . 'directorist_orders';
$before_orders = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $orders_table" );
$listing_ids = [];
$error = null;
$assert = static function ( bool $valid, string $message ): void {
    if ( ! $valid ) { throw new RuntimeException( $message ); }
};
try {
    $base = [ 'directory_type_id' => 701, 'title' => $token, 'type' => 'package', 'interval_type' => 'lifetime', 'is_published' => 1, 'allowed_listings' => 2 ];
    $payload = [ 'schema_version' => 'directorist-pricing-plans-v1', 'plans' => [
        array_merge( $base, [ 'source_id' => 702 ] ),
        array_merge( $base, [ 'source_id' => 703, 'is_allowed_unlimited_listings' => 1 ] ),
        array_merge( $base, [ 'source_id' => 704, 'is_allowed_unlimited_listings' => 1, 'is_published' => 0 ] ),
    ] ];
    $r = $import( $payload, [ 'package_id' => $token, 'conflict_behavior' => 'update', 'term_id_map' => [ 'atbdp_listing_types' => [ 701 => $directory_id ] ] ] );
    $assert( ! is_wp_error( $r ), 'Plan fixtures failed.' );
    $map = $r['plan_id_map'];
    for ( $i = 0; $i < 5; $i++ ) {
        $id = wp_insert_post( [ 'post_type' => 'at_biz_dir', 'post_status' => 'draft', 'post_title' => $token, 'post_author' => 1 ] );
        update_post_meta( $id, '_directory_type', $directory_id );
        wp_set_object_terms( $id, [ $directory_id ], 'atbdp_listing_types' );
        $listing_ids[] = $id;
    }
    $a = $importer->ensure_listing_package( $listing_ids[0], [], $map, $token );
    $assert( ! is_wp_error( $a ) && 'assigned' === $a['status'] && $map[703] === $a['plan_id'], 'Eligible unlimited imported plan was not chosen.' );
    $b = $importer->ensure_listing_package( $listing_ids[1], [], $map, $token );
    $assert( $a['package_id'] === $b['package_id'], 'Listings with the same owner and plan received duplicate packages.' );
    $again = $importer->ensure_listing_package( $listing_ids[0], [], $map, $token );
    $assert( 'preserved' === $again['status'] && $a['package_id'] === $again['package_id'], 'Repeat import changed a valid assignment.' );
    $preferred = $importer->ensure_listing_package( $listing_ids[2], [ 'meta' => [ '_plan_id' => [ 702 ] ] ], $map, $token );
    $assert( $map[702] === $preferred['plan_id'], 'Explicit mapped source plan was not preferred.' );
    $preserved = $importer->ensure_listing_package( $listing_ids[2], [], [ 703 => $map[703] ], $token );
    $assert( 'preserved' === $preserved['status'] && $map[702] === $preserved['plan_id'], 'Existing assignment was overridden by a different imported plan.' );
    $assert( is_wp_error( $importer->ensure_listing_package( $listing_ids[3], [], [], $token ) ), 'No-plan case was silently accepted.' );
    $assert( is_wp_error( $importer->ensure_listing_package( $listing_ids[3], [ 'pricing_package' => 'invalid' ], $map, $token ) ), 'Malformed source assignment gained automatic access.' );
    $invalid_source = [ 'pricing_package' => [ 'source_id' => 800, 'plan_source_id' => 999, 'status' => 'active' ] ];
    $assert( is_wp_error( $importer->ensure_listing_package( $listing_ids[3], $invalid_source, $map, $token ) ), 'Invalid source mapping fell through to an unrelated plan.' );
    wp_set_current_user( 0 );
    $assert( is_wp_error( $importer->ensure_listing_package( $listing_ids[3], [], $map, $token ) ), 'Another user could assign demo access.' );
    wp_set_current_user( 1 );
    $source = [ 'pricing_package' => [ 'source_id' => 703, 'plan_source_id' => 703, 'status' => 'active' ] ];
    $restored = $importer->ensure_listing_package( $listing_ids[4], $source, $map, $token );
    $assert( 'restored' === $restored['status'] && $restored['package_id'] !== $a['package_id'], 'Source and synthetic demo identities collided.' );
    $wpdb->update( $packages_table, [ 'status' => 'expired', 'last_order_id' => 987654 ], [ 'id' => $preferred['package_id'] ] );
    $assert( is_wp_error( $importer->ensure_listing_package( $listing_ids[2], [], $map, $token ) ), 'Import reactivated an expired purchased package.' );
    $assert( $before_orders === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $orders_table" ), 'Demo import created an order.' );
    $assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $packages_table WHERE directory_type_id=%d AND is_recurring=1", $directory_id ) ), 'Demo import created recurring billing.' );
} catch ( Throwable $exception ) {
    $error = $exception->getMessage();
} finally {
    $wpdb->delete( $packages_table, [ 'directory_type_id' => $directory_id ] );
    $wpdb->delete( $plans_table, [ 'directory_type_id' => $directory_id ] );
    foreach ( $listing_ids as $id ) { wp_delete_post( $id, true ); }
    wp_delete_term( $directory_id, 'atbdp_listing_types' );
    update_option( 'directorist_pricing_plans_template_import_map', $plan_maps );
    update_option( 'directorist_divi_pricing_plan_import_map', $divi_maps );
    update_option( 'directorist_template_listing_packages', $package_maps );
    wp_set_current_user( $old_user );
}
if ( $error ) { WP_CLI::error( $error ); }
WP_CLI::success( 'Demo plan selection, source mapping, ownership, repeat import and billing protections passed.' );
