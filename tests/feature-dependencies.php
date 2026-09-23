<?php
/** Run with: wp eval-file wp-content/plugins/directorist-elementor/tests/feature-dependencies.php */

if ( ! defined( 'ATBDP_VERSION' ) || ! function_exists( 'ATBDP' ) ) {
	WP_CLI::error( 'Directorist must be active for this regression test.' );
}

$manager = DirectoristElementor\ElementorV4\FeatureDependencyManager::get_instance();
if ( ! $manager->are_active() ) {
	WP_CLI::error( 'Elementor Container or Nested Elements is still inactive.' );
}
foreach ( [ 'container', 'nested-elements' ] as $feature ) {
	if ( 'active' !== get_option( 'elementor_experiment-' . $feature ) ) {
		WP_CLI::error( 'Required Elementor feature was not persisted: ' . $feature );
	}
}

do_action( 'elementor/editor/before_enqueue_scripts' );
if ( ! wp_script_is( 'directorist-elementor-v4-nested-editor', 'enqueued' ) ) {
	WP_CLI::error( 'Directorist nested editor script was not enqueued.' );
}

WP_CLI::success( 'Container, Nested Elements, and the Directorist editor script are active.' );
