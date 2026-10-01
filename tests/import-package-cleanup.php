<?php
/** Run with: wp eval-file wp-content/plugins/directorist-elementor/tests/import-package-cleanup.php */

$bytes = 'elementor-package-cleanup-test';
$intercept = static function ( $preempt, $request ) use ( $bytes ) {
	file_put_contents( $request['filename'], $bytes );
	return [
		'headers' => [],
		'response' => [ 'code' => 200, 'message' => 'OK' ],
		'body' => '',
		'cookies' => [],
	];
};
add_filter( 'pre_http_request', $intercept, 10, 2 );
try {
	$downloader = DirectoristElementor\ElementorV4\Templates\PackageDownloader::get_instance();
	$download = new ReflectionMethod( $downloader, 'download_to_temp_file' );
	$download->setAccessible( true );
	$file = $download->invoke( $downloader, 'https://example.test/elementor.zip', MB_IN_BYTES, strlen( $bytes ) );
	if ( is_wp_error( $file ) ) {
		WP_CLI::error( $file->get_error_message() );
	}
	$upgrade = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ) . 'upgrade/';
	if ( ! str_starts_with( wp_normalize_path( $file ), $upgrade ) || file_get_contents( $file ) !== $bytes ) {
		WP_CLI::error( 'Elementor package was not stored in wp-content/upgrade.' );
	}
} finally {
	remove_filter( 'pre_http_request', $intercept, 10 );
}

$service = DirectoristElementor\ElementorV4\Templates\TemplateImportService::get_instance();
$cleanup_file = new ReflectionMethod( $service, 'cleanup_file' );
$cleanup_file->setAccessible( true );
$cleanup_file->invoke( $service, $file );
if ( file_exists( $file ) ) {
	WP_CLI::error( 'Elementor downloaded ZIP survived cleanup.' );
}

$directory = $upgrade . 'elementor-cleanup-test-' . wp_generate_uuid4();
wp_mkdir_p( $directory . '/nested' );
file_put_contents( $directory . '/nested/file.txt', $bytes );
$cleanup_directory = new ReflectionMethod( $service, 'cleanup_directory' );
$cleanup_directory->setAccessible( true );
$cleanup_directory->invoke( $service, $directory );
if ( file_exists( $directory ) ) {
	WP_CLI::error( 'Elementor extraction directory survived cleanup.' );
}
WP_CLI::success( 'Elementor upgrade staging and file/directory cleanup passed.' );
