<?php
/**
 * wp --skip-plugins --skip-themes eval 'require "/path/to/plugin/tests/update-changelog.php";'
 */

$root = dirname( __DIR__ );
require_once $root . '/inc/updates/EDDPluginUpdater.php';

$slug    = 'directorist-elementor';
$license = 'changelog-fixture-' . wp_generate_uuid4();
$cache   = 'edd_api_request_' . md5( serialize( $slug . $license . false ) );
$called  = false;
$users   = get_users( [ 'number' => 1, 'fields' => 'ID' ] );
if ( empty( $users ) ) {
	WP_CLI::error( 'The QA installation needs at least one user.' );
}
wp_set_current_user( (int) $users[0] );
add_filter(
	'map_meta_cap',
	static function ( $caps, $cap ) {
		return 'update_plugins' === $cap ? [ 'exist' ] : $caps;
	},
	10,
	2
);
add_filter(
	'pre_http_request',
	static function ( $value, $args, $url ) use ( &$called, $license, $slug ) {
		if ( isset( $args['body'] ) ) {
			if ( $license !== ( $args['body']['license'] ?? '' ) || 372388 !== ( $args['body']['item_id'] ?? 0 ) || $slug !== ( $args['body']['slug'] ?? '' ) ) {
				WP_CLI::error( 'Changelog request did not use the product license and ID.' );
			}
			$called = true;
		}
		return [
			'response' => [ 'code' => 200 ],
			'headers'  => [],
			'body'     => wp_json_encode( [ 'sections' => [ 'changelog' => '<p>Fixture changelog</p><script>bad()</script>' ] ] ),
		];
	},
	10,
	3
);
$updater = new DirectoristElementor\Updates\EDDPluginUpdater(
	'https://directorist.com/',
	$root . '/directorist-elementor.php',
	[ 'version' => '1.0.0', 'license' => $license, 'item_id' => 372388, 'author' => 'WpWax', 'beta' => false ]
);
$_GET = [
	'edd_sl_action' => 'view_plugin_changelog',
	'plugin'        => plugin_basename( $root . '/directorist-elementor.php' ),
	'slug'          => $slug,
	'_wpnonce'      => wp_create_nonce( 'directorist_elementor_view_changelog_' . $slug ),
];
$level = ob_get_level();
ob_start();
add_action(
	'shutdown',
	static function () use ( &$called, $cache, $level ): void {
		$output = ob_get_level() > $level ? ob_get_clean() : '';
		delete_option( $cache );
		if ( ! $called || false === strpos( $output, '<p>Fixture changelog</p>' ) || false !== strpos( $output, '<script>' ) ) {
			WP_CLI::error( 'Licensed changelog rendering or HTML sanitization failed.' );
		}
		WP_CLI::success( 'Changelog renders JSON sections safely using the product license.' );
	},
	0
);
$updater->show_changelog();
