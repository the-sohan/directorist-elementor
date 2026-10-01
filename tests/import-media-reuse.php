<?php
// Run through WP-CLI on an Elementor QA installation.
$service = DirectoristElementor\ElementorV4\Templates\TemplateImportService::get_instance();
$method = new ReflectionMethod( $service, 'import_media_controls' );
$method->setAccessible( true );
$session = new DirectoristElementor\ElementorV4\Templates\ImportSession( 'media-reuse-' . wp_generate_uuid4(), '1' );
$url = 'https://source.example/' . wp_generate_uuid4() . '.png';
$ids = [];
$error = null;
$requests = 0;
$block_network = static function ( $response, $args, $request_url ) use ( $url, &$requests ) {
    if ( $url === $request_url ) {
        ++$requests;
        return new WP_Error( 'qa_unexpected_download', 'An existing image should have been reused.' );
    }
    return $response;
};
$assert = static function ( bool $valid, string $message ): void {
    if ( ! $valid ) { throw new RuntimeException( $message ); }
};
try {
    $upload = wp_upload_bits( 'qa-media-reuse.png', null, file_get_contents( ABSPATH . WPINC . '/images/w-logo-blue.png' ) );
    $assert( empty( $upload['error'] ), 'Could not create image fixture.' );
    $missing = wp_insert_attachment( [ 'post_title' => 'Missing QA media', 'post_mime_type' => 'image/png' ], $upload['file'] . '.missing' );
    $ids[] = $missing;
    update_post_meta( $missing, '_elementor_source_image_hash', sha1( $url ) );
    update_post_meta( $missing, '_directorist_import_original_url', $url );
    $valid = wp_insert_attachment( [ 'post_title' => 'Valid QA media', 'post_mime_type' => 'image/png' ], $upload['file'] );
    $ids[] = $valid;
    update_post_meta( $valid, '_elementor_source_image_hash', sha1( $url ) );
    update_post_meta( $valid, '_directorist_import_source_uid', 'other-package:attachment:901' );
    add_filter( 'pre_http_request', $block_network, 10, 3 );
    $payload = [ 'id' => '', 'url' => $url ];
    $first = $method->invoke( $service, $payload, $session );
    $second = $method->invoke( $service, $payload, $session );
    $assert( (int) $valid === (int) $first['id'] && $first === $second, 'URL-only media was not reused or a missing file was selected.' );
    $assert( 0 === $requests, 'The importer downloaded a duplicate image.' );
    $session->map_id( 'attachment', '902', $missing );
    $mapped_missing = $method->invoke( $service, [ 'id' => 902, 'url' => $url ], $session );
    $assert( (int) $valid === (int) $mapped_missing['id'], 'A mapped attachment with a missing file was reused.' );
    $with_source_id = $method->invoke( $service, [ 'id' => 901, 'url' => $url ], $session );
    $assert( (int) $valid === (int) $with_source_id['id'], 'Source media control did not reuse the exact URL.' );
    $assert( 'other-package:attachment:901' === get_post_meta( $valid, '_directorist_import_source_uid', true ), 'Reusing media overwrote another package identity.' );
    $link = [ 'url' => $url, 'is_external' => 'yes' ];
    $assert( $link === $method->invoke( $service, $link, $session ), 'A normal URL control was treated as media.' );
} catch ( Throwable $exception ) {
    $error = $exception->getMessage();
} finally {
    remove_filter( 'pre_http_request', $block_network, 10 );
    foreach ( $ids as $id ) { wp_delete_attachment( $id, true ); }
}
if ( $error ) { WP_CLI::error( $error ); }
WP_CLI::success( 'URL-only media reuse, missing-file rejection, link isolation and ownership preservation passed.' );
