<?php
// Run with: wp --path=<disposable-site> eval-file tests/import-existing-content.php.
$service = DirectoristElementor\ElementorV4\Templates\TemplateImportService::get_instance();
$lookup  = new ReflectionMethod( $service, 'find_matching_destination_content_post' );
$lookup->setAccessible( true );
$resolve = new ReflectionMethod( $service, 'resolve_imported_post_conflict' );
$resolve->setAccessible( true );
$token   = strtolower( wp_generate_password( 10, false, false ) );
$slug    = 'portable-' . $token;
$uid     = 'portable-package:page:123';
$post_id = 0;
$temporary = 0;
try {
	$post_id = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => 'Portable Resource' ] );
	if ( (int) $lookup->invoke( $service, 'page', $slug, 'Portable Resource', $uid ) !== $post_id ) {
		throw new RuntimeException( 'An untagged exact resource was not matched.' );
	}
	update_post_meta( $post_id, '_directorist_import_source_uid', 'another-package:page:123' );
	if ( 0 !== (int) $lookup->invoke( $service, 'page', $slug, 'Portable Resource', $uid ) ) {
		throw new RuntimeException( 'Content owned by another import was matched.' );
	}
	delete_post_meta( $post_id, '_directorist_import_source_uid' );
	if ( 0 !== (int) $lookup->invoke( $service, 'page', $slug, 'Unrelated Resource', $uid ) ) {
		throw new RuntimeException( 'A slug-only match was accepted.' );
	}
	$temporary = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => 'Portable Resource', 'post_content' => 'Imported version one' ] );
	$preferred = (int) $lookup->invoke( $service, 'page', $slug, 'Portable Resource', $uid, $temporary );
	$result = $resolve->invoke( $service, $temporary, $uid, 'page', '123', 'update', $preferred );
	if ( (int) ( $result['post_id'] ?? 0 ) !== $post_id || 'updated' !== ( $result['action'] ?? '' ) || 'Imported version one' !== get_post_field( 'post_content', $post_id ) || get_post( $temporary ) ) {
		throw new RuntimeException( 'The native Elementor import was not merged into the occupied-site page.' );
	}
	$temporary = 0;
	update_post_meta( $post_id, '_directorist_import_source_uid', $uid );
	$temporary = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => 'Portable Resource', 'post_content' => 'Imported version two' ] );
	$result = $resolve->invoke( $service, $temporary, $uid, 'page', '123', 'update' );
	if ( (int) ( $result['post_id'] ?? 0 ) !== $post_id || 'Imported version two' !== get_post_field( 'post_content', $post_id ) || get_post( $temporary ) ) {
		throw new RuntimeException( 'Repeated native Elementor import created a duplicate.' );
	}
	$temporary = 0;
} finally {
	if ( $temporary ) {
		wp_delete_post( $temporary, true );
	}
	if ( $post_id ) {
		wp_delete_post( $post_id, true );
	}
}
WP_CLI::success( 'Elementor occupied-site resource matching checks passed.' );
