<?php
/** Run with: wp eval-file wp-content/plugins/directorist-elementor/tests/import-site-defaults.php */

$service = DirectoristElementor\ElementorV4\Templates\TemplateImportService::get_instance();
$method  = new ReflectionMethod( $service, 'normalize_elementor_kit_import_args' );
$method->setAccessible( true );
$manifest = [
	'directorist' => [
		'package_type'    => 'site',
		'import_defaults' => [
			'apply_site_settings'       => false,
			'apply_template_conditions' => false,
			'set_homepage'              => false,
		],
	],
];
$defaults = $method->invoke( $service, $manifest, [] );
foreach ( [ 'apply_site_settings', 'apply_template_conditions', 'activate_templates', 'set_homepage' ] as $key ) {
	if ( true !== $defaults[ $key ] ) {
		WP_CLI::error( 'Complete-site import did not enable ' . $key );
	}
}
$opt_out = $method->invoke( $service, $manifest, [
	'apply_site_settings'       => false,
	'apply_template_conditions' => false,
	'set_homepage'              => false,
] );
foreach ( [ 'apply_site_settings', 'apply_template_conditions', 'activate_templates', 'set_homepage' ] as $key ) {
	if ( false !== $opt_out[ $key ] ) {
		WP_CLI::error( 'Explicit opt-out was not respected for ' . $key );
	}
}
$controller = DirectoristElementor\ElementorV4\Templates\TemplateImportRestController::get_instance();
$request_options = new ReflectionMethod( $controller, 'get_import_options_from_request' );
$request_options->setAccessible( true );
$missing = $request_options->invoke( $controller, new WP_REST_Request( 'POST' ) );
if ( array_key_exists( 'apply_template_conditions', $missing ) || array_key_exists( 'activate_templates', $missing ) ) {
	WP_CLI::error( 'Missing REST options were forced off instead of using package defaults.' );
}
$opt_out_request = new WP_REST_Request( 'POST' );
$opt_out_request->set_param( 'apply_template_conditions', false );
$opt_out_request->set_param( 'activate_templates', false );
$explicit = $request_options->invoke( $controller, $opt_out_request );
if ( false !== $explicit['apply_template_conditions'] || false !== $explicit['activate_templates'] ) {
	WP_CLI::error( 'REST opt-out was not preserved.' );
}
WP_CLI::success( 'Complete-site defaults and explicit opt-outs passed.' );
