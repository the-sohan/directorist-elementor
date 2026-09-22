<?php
// Run with WP-CLI on a disposable site.
use DirectoristElementor\ElementorV4\Templates\ImportSession;
$service = DirectoristElementor\ElementorV4\Templates\TemplateImportService::get_instance();
$method = new ReflectionMethod( $service, 'import_component_authors' );
$method->setAccessible( true );
$token = strtolower( wp_generate_password( 8, false, false ) );
$package = 'author-portability-' . $token;
$source_id = 900001;
$old_user = get_current_user_id();
$created_id = 0;
$error = null;
wp_set_current_user( 1 );
try {
	$session = new ImportSession( $package, '1.0.0' );
	$authors = [ $source_id => [
		'source_id' => $source_id, 'login' => 'portable-author-' . $token,
		'display_name' => 'Portable Author', 'user_url' => 'https://source.example/demo/',
		'meta' => [ 'first_name' => 'Portable', 'last_name' => 'Author', 'description' => 'Public biography.' ],
	] ];
	$result = $method->invoke( $service, $session, $authors, [], 'https://source.example/demo/' );
	$created_id = absint( $result['id_map'][ $source_id ] ?? 0 );
	if ( $created_id <= 0 || 1 !== $result['imported'] ) { throw new RuntimeException( 'Portable author was not created.' ); }
	$user = get_userdata( $created_id );
	if ( ! $user || 'Portable Author' !== $user->display_name || untrailingslashit( home_url( '/' ) ) !== untrailingslashit( $user->user_url ) || 'Public biography.' !== get_user_meta( $created_id, 'description', true ) ) {
		throw new RuntimeException( 'Portable public profile data was not restored or its source URL was retained.' );
	}
	$again = $method->invoke( $service, $session, $authors, [], 'https://source.example/demo/' );
	if ( $created_id !== absint( $again['id_map'][ $source_id ] ?? 0 ) || 1 !== $again['updated'] ) { throw new RuntimeException( 'Repeated author import was not idempotent.' ); }
} catch ( Throwable $throwable ) {
	$error = $throwable->getMessage();
} finally {
	if ( $created_id > 0 ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $created_id ); }
	wp_set_current_user( $old_user );
}
if ( $error ) { WP_CLI::error( $error ); }
WP_CLI::success( 'Elementor author creation, public profile, URL remapping and idempotency checks passed.' );
