<?php
// Run through WP-CLI on a disposable standalone site or multisite subsite.
$token = strtolower( wp_generate_password( 10, false, false ) );
$package = 'author-registration-' . $token;
$service = DirectoristElementor\ElementorV4\Templates\TemplateImportService::get_instance();
$session = new DirectoristElementor\ElementorV4\Templates\ImportSession( $package, '1.0.0' );
$method = new ReflectionMethod( $service, 'import_component_authors' );
$method->setAccessible( true );
$validate = new ReflectionMethod( $service, 'get_portable_author_registered_date' );
$validate->setAccessible( true );
$users = [];
$old_user = get_current_user_id();
$error = null;
$assert = static function ( bool $valid, string $message ): void {
	if ( ! $valid ) { throw new RuntimeException( $message ); }
};
$import = static function ( array $authors ) use ( $method, $service, $package, $session, &$users ): array {
	$result = $method->invoke( $service, $session, $authors, [], 'https://source.example/demo/' );
	foreach ( $result['id_map'] as $id ) { $users[] = (int) $id; }
	return $result;
};
wp_set_current_user( 1 );
try {
	$date = '2023-07-02 00:00:00';
	$assert( $date === $validate->invoke( $service, $date ), 'Valid UTC date changed.' );
	$assert( '2024-02-29 23:59:59' === $validate->invoke( $service, '2024-02-29 23:59:59' ), 'Valid leap day rejected.' );
	$invalid = [ null, '', [], 20230702, '0000-00-00 00:00:00', '2023-02-29 00:00:00', '2023-04-31 00:00:00', '2023-07-02 24:00:00', '2023-07-02 00:60:00', '2023-07-02 00:00:60', '2023-7-2 00:00:00', '2023-07-02T00:00:00Z', "2023-07-02 00:00:00\n" ];
	foreach ( $invalid as $value ) {
		$assert( '' === $validate->invoke( $service, $value ), 'Malformed date accepted.' );
	}
	$author = [ 'source_id' => 900001, 'login' => 'dated-author-' . $token, 'display_name' => 'Dated Author', 'user_registered' => $date ];
	$result = $import( [ $author ] );
	$id = absint( $result['id_map'][900001] ?? 0 );
	$assert( $id > 0 && 1 === $result['imported'], 'Author creation failed.' );
	$assert( $date === get_userdata( $id )->user_registered, 'Creation lost source registration date.' );
	$again = $import( [ $author ] );
	$assert( $id === absint( $again['id_map'][900001] ?? 0 ) && 1 === $again['updated'], 'Repeated import duplicated the author.' );
	// Model users created before this field was portable.
	wp_update_user( [ 'ID' => $id, 'user_registered' => '2026-01-01 12:34:56' ] );
	$import( [ $author ] );
	$assert( $date === get_userdata( $id )->user_registered, 'Re-import did not repair a package-owned author.' );
	foreach ( $invalid as $value ) {
		$bad = $author;
		$bad['user_registered'] = $value;
		$import( [ $bad ] );
		$assert( $date === get_userdata( $id )->user_registered, 'Invalid incoming date replaced an existing date.' );
	}
	$legacy = $author;
	unset( $legacy['user_registered'] );
	$import( [ $legacy ] );
	$assert( $date === get_userdata( $id )->user_registered, 'Older package changed an existing registration date.' );
	$legacy['source_id'] = 900002;
	$legacy['login'] = 'legacy-author-' . $token;
	$new_legacy = $import( [ $legacy ] );
	$legacy_id = absint( $new_legacy['id_map'][900002] ?? 0 );
	$legacy_date = get_userdata( $legacy_id )->user_registered;
	$assert( '' !== $validate->invoke( $service, $legacy_date ), 'Older package failed to use WordPress default date.' );
	$import( [ $legacy ] );
	$assert( $legacy_date === get_userdata( $legacy_id )->user_registered, 'Older package re-import changed its default date.' );
	// A matching source UID alone is insufficient to change date ownership.
	update_user_meta( $id, '_directorist_import_package_id', 'another-package' );
	wp_update_user( [ 'ID' => $id, 'user_registered' => '2020-01-02 03:04:05' ] );
	$import( [ $author ] );
	$assert( '2020-01-02 03:04:05' === get_userdata( $id )->user_registered, 'A foreign-owned registration date was overwritten.' );
	$local_id = wp_insert_user( [ 'user_login' => 'local-admin-' . $token, 'user_pass' => wp_generate_password(), 'user_email' => 'local-' . $token . '@example.invalid', 'role' => 'administrator', 'user_registered' => '2019-01-02 03:04:05' ] );
	$assert( ! is_wp_error( $local_id ), 'Local collision fixture failed.' );
	$users[] = (int) $local_id;
	$local = get_userdata( $local_id );
	$collision = $author;
	$collision['source_id'] = 900003;
	$collision['login'] = $local->user_login;
	$collision_result = $import( [ $collision ] );
	$collision_id = absint( $collision_result['id_map'][900003] ?? 0 );
	$assert( $collision_id > 0 && $local_id !== $collision_id, 'Local account was reused as a demo user.' );
	$after = get_userdata( $local_id );
	$assert( $local->user_registered === $after->user_registered && $local->user_pass === $after->user_pass && $local->user_email === $after->user_email && $local->roles === $after->roles, 'Local account data was changed.' );
	$assert( [ 'subscriber' ] === get_userdata( $collision_id )->roles, 'Imported author gained an unsafe role.' );
} catch ( Throwable $exception ) {
	$error = $exception->getMessage();
} finally {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
	foreach ( array_unique( $users ) as $id ) {
		if ( is_multisite() ) { wpmu_delete_user( $id ); } else { wp_delete_user( $id ); }
	}
	wp_set_current_user( $old_user );
}
if ( $error ) { WP_CLI::error( $error ); }
WP_CLI::success( 'Elementor author dates, validation, legacy compatibility, repeat imports and local-account protection passed.' );
