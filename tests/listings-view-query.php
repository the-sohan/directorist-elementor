<?php
/**
 * Regression for Directorist View-as query links on Elementor archive loops.
 *
 * Run with: wp eval-file tests/listings-view-query.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$builder = \DirectoristElementor\ElementorV4\Query\QueryArgsBuilder::get_instance();
$original_get = $_GET;

try {
	foreach ( array( 'grid', 'list', 'map' ) as $view ) {
		$_GET['view'] = $view;
		$args = $builder->build( array( 'view_type' => 'grid', 'display_mode' => 'default' ) );
		if ( $view !== $args['view'] ) {
			WP_CLI::error( 'The Elementor listings query ignored the requested ' . $view . ' view.' );
		}
	}

	$_GET['view'] = 'invalid';
	$args = $builder->build( array( 'view_type' => 'grid', 'display_mode' => 'default' ) );
	if ( 'grid' !== $args['view'] ) {
		WP_CLI::error( 'Invalid view requests must retain the saved Grid view.' );
	}

	$_GET['view'] = 'map';
	$args = $builder->build( array( 'view_type' => 'grid', 'display_mode' => 'slider' ) );
	if ( 'grid' !== $args['view'] ) {
		WP_CLI::error( 'View links must not change a Slider layout.' );
	}
} finally {
	$_GET = $original_get;
}

WP_CLI::success( 'Grid/List/Map links work while invalid and Slider views remain safe.' );
