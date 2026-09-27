<?php
/**
 * Run in a disposable WordPress install with plugins skipped:
 * wp --skip-plugins --skip-themes eval 'require "/path/to/plugin/tests/update-service.php";'
 */

$root = dirname( __DIR__ );
require_once $root . '/inc/traits/Singleton.php';
require_once $root . '/inc/updates/EDDPluginUpdater.php';
require_once $root . '/inc/services/UpdateService.php';

if ( ! defined( 'DIRECTORIST_ELEMENTOR_FILE' ) ) {
	define( 'DIRECTORIST_ELEMENTOR_FILE', $root . '/directorist-elementor.php' );
}
if ( ! defined( 'DIRECTORIST_ELEMENTOR_VERSION' ) ) {
	define( 'DIRECTORIST_ELEMENTOR_VERSION', '1.0.0' );
}

$assert = static function ( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};

$service       = DirectoristElementor\Services\UpdateService::get_instance();
$plugin        = plugin_basename( DIRECTORIST_ELEMENTOR_FILE );
$slug          = 'directorist-elementor';
$user_before   = get_current_user_id();
$get_before    = $_GET;
$users         = get_users( [ 'number' => 1, 'fields' => 'ID' ] );
$subscriptions = [];
$updaters      = [];
$options       = [];
$requests      = [];
$response_mode = 'update';
$error         = null;
$globals       = [];
foreach ( [ 'edd_plugin_data', 'edd_plugin_url_available' ] as $key ) {
	$globals[ $key ] = [ array_key_exists( $key, $GLOBALS ), $GLOBALS[ $key ] ?? null ];
}

$metadata = static function ( $value, $user_id, $key ) use ( &$subscriptions ) {
	return '_plugins_available_in_subscriptions' === $key ? [ $subscriptions ] : $value;
};
$http = static function ( $value, $args, $url ) use ( &$requests, &$response_mode, $assert, $slug ) {
	$assert( 0 === strpos( $url, 'https://directorist.com' ), 'Unexpected updater endpoint.' );
	$requests[] = [ $url, $args ];
	if ( 'error' === $response_mode ) {
		return new WP_Error( 'fixture_connection_error', 'Simulated API outage.' );
	}
	if ( isset( $args['body'] ) && is_array( $args['body'] ) ) {
		$assert( 'get_version' === $args['body']['edd_action'], 'Incorrect EDD action.' );
		$assert( 372388 === $args['body']['item_id'], 'Incorrect product ID.' );
		$assert( $slug === $args['body']['slug'], 'Updater used the translation domain as its product slug.' );
		$assert( 'WpWax' === $args['body']['author'], 'Incorrect author.' );
		$assert( false === $args['body']['beta'], 'Unexpected beta channel.' );
	}
	$body = [
		'name'          => 'Directorist Elementor',
		'slug'          => $slug,
		'new_version'   => 'current' === $response_mode ? DIRECTORIST_ELEMENTOR_VERSION : '9.9.9',
		'package'       => 'https://directorist.com/fixture-update.zip',
		'download_link' => 'https://directorist.com/fixture-update.zip',
		'sections'      => [ 'description' => 'Fixture plugin information.' ],
		'icons'         => [ '1x' => 'https://directorist.com/fixture-icon.png' ],
	];
	return [ 'response' => [ 'code' => 'http-error' === $response_mode ? 503 : 200 ], 'headers' => [], 'body' => 'invalid-json' === $response_mode ? 'invalid JSON' : wp_json_encode( $body ) ];
};

$reset_cache = static function ( string $license ) use ( &$options, $slug ): void {
	foreach ( [
		'edd_sl_' . md5( serialize( $slug . $license . false ) ),
		'edd_api_request_' . md5( serialize( $slug . $license . false ) ),
	] as $key ) {
		if ( ! array_key_exists( $key, $options ) ) {
			$options[ $key ] = get_option( $key );
		}
		delete_option( $key );
	}
	unset( $GLOBALS['edd_plugin_url_available'] );
};

try {
	$assert( ! empty( $users ), 'The QA installation needs at least one user.' );
	wp_set_current_user( (int) $users[0] );
	add_filter( 'get_user_metadata', $metadata, 10, 3 );
	add_filter( 'pre_http_request', $http, 10, 3 );
	$assert( false !== has_action( 'admin_init', [ $service, 'register_updater' ] ), 'Update service did not register its admin hook.' );

	$updater_property = new ReflectionProperty( $service, 'updater' );
	$updater_property->setAccessible( true );
	foreach ( [
		[],
		'malformed metadata',
		[ $slug => 'malformed subscription' ],
		[ $slug => [ 'license' => [ 'invalid' ] ] ],
		[ $slug => [ 'license' => ' fixture-license ' ] ],
	] as $subscriptions ) {
		$updater_property->setValue( $service, null );
		$service->register_updater();
		$updater = $updater_property->getValue( $service );
		$updaters[] = $updater;
		$expected_license = is_array( $subscriptions ) && isset( $subscriptions[ $slug ]['license'] ) && is_string( $subscriptions[ $slug ]['license'] )
			? trim( $subscriptions[ $slug ]['license'] )
			: '';
		$assert( $expected_license === $GLOBALS['edd_plugin_data'][ $slug ]['license'], 'License lookup did not handle this metadata shape.' );
		$assert( 372388 === $GLOBALS['edd_plugin_data'][ $slug ]['item_id'], 'Service registered the wrong product.' );
		$service->register_updater();
		$assert( $updater === $updater_property->getValue( $service ), 'Repeated registration added another updater.' );
	}
	$assert( [] === $requests, 'Registering updater hooks made a network request.' );
	$assert( false !== has_filter( 'pre_set_site_transient_update_plugins', [ $updater, 'check_update' ] ), 'WordPress update filter is missing.' );
	$assert( false !== has_filter( 'plugins_api', [ $updater, 'plugins_api_filter' ] ), 'Plugin information filter is missing.' );
	if ( ! is_multisite() ) {
		$assert( false === has_action( 'after_plugin_row_' . $plugin, [ $updater, 'show_update_notification' ] ), 'Single-site native update row was replaced.' );
	} elseif ( ! is_network_admin() ) {
		$assert( false !== has_action( 'after_plugin_row_' . $plugin, [ $updater, 'show_update_notification' ] ), 'Multisite subsite update notice is missing.' );
	} else {
		$assert( false === has_action( 'after_plugin_row_' . $plugin, [ $updater, 'show_update_notification' ] ), 'Network-admin native update row was replaced.' );
	}
	$_GET = [
		'edd_sl_action' => 'view_plugin_changelog',
		'plugin'        => 'other-extension/other-extension.php',
		'slug'          => 'other-extension',
	];
	$updater->show_changelog();
	$assert( [] === $requests, 'Updater intercepted another extension changelog.' );
	$_GET = $get_before;

	$reset_cache( 'fixture-license' );
	$transient = $updater->check_update( (object) [ 'checked' => [ $plugin => DIRECTORIST_ELEMENTOR_VERSION ] ] );
	$assert( '9.9.9' === $transient->response[ $plugin ]->new_version, 'New update did not populate the plugin transient.' );
	$assert( $plugin === $transient->response[ $plugin ]->plugin, 'Update points to the wrong plugin file.' );
	$assert( 'fixture-license' === end( $requests )[1]['body']['license'], 'EDD request did not carry the account license.' );
	$count = count( $requests );
	$updater->check_update( (object) [] );
	$assert( $count === count( $requests ), 'Cached update made an unnecessary API request.' );

	$info = $updater->plugins_api_filter( false, 'plugin_information', (object) [ 'slug' => $slug ] );
	$assert( is_array( $info->sections ) && is_array( $info->icons ), 'Plugin details were not normalized for WordPress.' );
	$assert( $plugin === $info->plugin, 'Plugin details point to the wrong plugin file.' );
	$sentinel = (object) [ 'untouched' => true ];
	$assert( $sentinel === $updater->plugins_api_filter( $sentinel, 'plugin_information', (object) [ 'slug' => 'unrelated-plugin' ] ), 'Updater intercepted unrelated plugin details.' );
	$assert( $sentinel === $updater->plugins_api_filter( $sentinel, 'query_plugins', (object) [ 'slug' => $slug ] ), 'Updater intercepted an unrelated API action.' );

	$reset_cache( 'fixture-license' );
	$response_mode = 'current';
	$transient = $updater->check_update( (object) [] );
	$assert( empty( $transient->response[ $plugin ] ), 'Current version was incorrectly marked outdated.' );

	foreach ( [ 'error', 'http-error', 'invalid-json' ] as $response_mode ) {
		$reset_cache( 'fixture-license' );
		$transient = $updater->check_update( (object) [] );
		$assert( empty( $transient->response[ $plugin ] ), 'Failed or malformed API response created an invalid update.' );
	}

	$reset_cache( '' );
	$response_mode = 'update';
	$updaters[0]->check_update( (object) [] );
	$assert( '' === end( $requests )[1]['body']['license'], 'Missing license was replaced with another account license.' );
} catch ( Throwable $exception ) {
	$error = $exception->getMessage();
} finally {
	remove_filter( 'pre_http_request', $http, 10 );
	remove_filter( 'get_user_metadata', $metadata, 10 );
	wp_set_current_user( $user_before );
	$_GET = $get_before;
	foreach ( $options as $key => $value ) {
		false === $value ? delete_option( $key ) : update_option( $key, $value );
	}
	foreach ( $globals as $key => [ $existed, $value ] ) {
		if ( $existed ) {
			$GLOBALS[ $key ] = $value;
		} else {
			unset( $GLOBALS[ $key ] );
		}
	}
}
if ( null !== $error ) {
	WP_CLI::error( $error );
}
WP_CLI::success( 'Updater registration, product/license mapping, update/details responses, caching, and API failure handling passed.' );
