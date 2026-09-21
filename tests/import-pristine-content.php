<?php
// Run through WP-CLI on a disposable site with Directorist active.
$service = DirectoristElementor\ElementorV4\Templates\TemplateImportService::get_instance();
$find    = new ReflectionMethod( $service, 'find_pristine_destination_post' );
$find->setAccessible( true );

global $wpdb;
$old_options = (array) get_option( 'atbdp_option', [] );
$created     = [];
$reserved    = [];
$error       = null;
$gettext     = static function ( $translation, $text, $domain ) {
	$translations = [
		'Hello world!' => 'Hallo Welt!',
		'Welcome to WordPress. This is your first post. Edit or delete it, then start writing!' => 'Willkommen bei WordPress. Dies ist dein erster Beitrag.',
		'Welcome to %s. This is your first post. Edit or delete it, then start writing!' => 'Willkommen bei %s. Dies ist dein erster Beitrag.',
	];
	return 'default' === $domain && isset( $translations[ $text ] ) ? $translations[ $text ] : $translation;
};
$gettext_context = static function ( $translation, $text, $context, $domain ) {
	return 'default' === $domain && 'hello-world' === $text ? 'hallo-welt' : $translation;
};
add_filter( 'gettext', $gettext, 10, 3 );
add_filter( 'gettext_with_context', $gettext_context, 10, 4 );

try {
	foreach ( [ [ 'post', 'hello-world' ], [ 'page', 'all-listings' ] ] as [ $type, $slug ] ) {
		$post = get_page_by_path( $slug, OBJECT, $type );
		if ( $post instanceof WP_Post ) {
			$reserved[ $post->ID ] = $post->post_name;
			$wpdb->update( $wpdb->posts, [ 'post_name' => $slug . '-reserved' ], [ 'ID' => $post->ID ] );
			clean_post_cache( $post->ID );
		}
	}
	$hello_content = is_multisite()
		? sprintf( 'Willkommen bei %s. Dies ist dein erster Beitrag.', get_network()->site_name )
		: 'Willkommen bei WordPress. Dies ist dein erster Beitrag.';
	$hello = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Hallo Welt!', 'post_name' => 'hallo-welt', 'post_content' => $hello_content ] );
	$created[] = $hello;
	if ( (int) $find->invoke( $service, 'post', 'hello-world' ) !== $hello ) {
		throw new RuntimeException( 'Localized WordPress starter post was not recognized.' );
	}

	$directory_page = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Alle Einträge', 'post_name' => 'alle-eintraege', 'post_content' => '[directorist_all_listing]' ] );
	$created[] = $directory_page;
	$options = $old_options;
	$options['all_listing_page'] = $directory_page;
	update_option( 'atbdp_option', $options );
	if ( (int) $find->invoke( $service, 'page', 'all-listings', '[directorist_all_listing]' ) !== $directory_page ) {
		throw new RuntimeException( 'Configured localized Directorist page was not recognized.' );
	}
	update_post_meta( $directory_page, '_edit_last', 1 );
	if ( 0 !== (int) $find->invoke( $service, 'page', 'all-listings', '[directorist_all_listing]' ) ) {
		throw new RuntimeException( 'Edited localized Directorist page was reused.' );
	}
	delete_post_meta( $directory_page, '_edit_last' );
	update_post_meta( $directory_page, '_directorist_import_package_id', 'owned' );
	if ( 0 !== (int) $find->invoke( $service, 'page', 'all-listings', '[directorist_all_listing]' ) ) {
		throw new RuntimeException( 'Import-owned localized Directorist page was reused.' );
	}
} catch ( Throwable $exception ) {
	$error = $exception->getMessage();
} finally {
	foreach ( $created as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( $reserved as $post_id => $post_name ) {
		$wpdb->update( $wpdb->posts, [ 'post_name' => $post_name ], [ 'ID' => $post_id ] );
		clean_post_cache( $post_id );
	}
	update_option( 'atbdp_option', $old_options );
	remove_filter( 'gettext', $gettext, 10 );
	remove_filter( 'gettext_with_context', $gettext_context, 10 );
}
if ( $error ) {
	WP_CLI::error( $error );
}
WP_CLI::success( 'Localized WordPress and configured Directorist pristine-content checks passed.' );
