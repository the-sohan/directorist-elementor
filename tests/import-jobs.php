<?php
$builder = 'elementor';
$class = 'gutenberg' === $builder
	? DirectoristGBIntegration\Services\ImportJob::class
	: DirectoristElementor\ElementorV4\Templates\ImportJob::class;
$prefix = 'gutenberg' === $builder ? 'directorist_gbi_import_job_' : 'directorist_elementor_import_job_';
wp_set_current_user( 1 );
$assert = static function ( bool $ok, string $message ): void {
	if ( ! $ok ) { WP_CLI::error( $message ); }
};
$make = static fn() => $class::create( [ 'file' => '', 'item' => [], 'options' => [] ] );
$job = $make();
$id = $job->response()['job']['id'];
$stale = $class::load( $id );
$stale_complete = $class::load( $id );
$calls = 0;
$run = static function ( $job ) use ( &$calls ) {
	for ( $i = 0; $i < 21; $i++ ) {
		$job->phase( 'unit-' . $i, static function () use ( &$calls, $i ) { $calls++; return $i; } );
	}
	return [ 'status' => 'success', 'result' => [ 'imported' => 21 ] ];
};
$assert( 'running' === $job->execute( fn() => $run( $job ) )['status'], 'Did not yield after 20 units.' );
$job = $stale;
$assert( 'success' === $job->execute( fn() => $run( $job ) )['status'] && 21 === $calls, 'Checkpoint replay repeated completed work.' );
$assert( 'success' === $stale_complete->execute( static function () { throw new Exception( 'Completed callback repeated.' ); } )['status'], 'A stale request repeated a completed job.' );
wp_set_current_user( 0 );
$assert( is_wp_error( $class::load( $id ) ), 'Another user can read this job.' );
wp_set_current_user( 1 );
switch_to_blog( 1 );
$assert( is_wp_error( $class::load( $id ) ), 'A job crossed subsite boundaries.' );
restore_current_blog();
$class::expire( $id );

$job = $make();
$id = $job->response()['job']['id'];
$atomic_calls = 0;
$run = static function ( $job ) use ( &$atomic_calls ) {
	$job->phase( 'prepare', static fn() => true );
	$job->phase( 'native', static function () use ( &$atomic_calls ) { $atomic_calls++; return true; }, true );
	return [ 'status' => 'success' ];
};
$assert( 'running' === $job->execute( fn() => $run( $job ) )['status'] && 0 === $atomic_calls, 'An isolated runner shared another step.' );
$job = $class::load( $id );
$assert( 'success' === $job->execute( fn() => $run( $job ) )['status'] && 1 === $atomic_calls, 'Isolated work did not resume once.' );
$class::expire( $id );

$job = $make();
$id = $job->response()['job']['id'];
add_option( $prefix . $id . '_lock', time(), '', false );
$assert( $job->is_busy(), 'Concurrent work is not visible.' );
$error = $job->execute( static fn() => [] );
$assert( is_wp_error( $error ) && 409 === $error->get_error_data()['status'], 'Concurrent step was not rejected.' );
update_option( $prefix . $id . '_lock', time() - 901 );
$job = $class::load( $id );
$assert( ! $job->is_busy() && 'failed' === $job->response()['status'], 'Abandoned atomic work was silently replayed.' );
$class::expire( $id );

$job = $make();
$id = $job->response()['job']['id'];
$error = $job->execute( fn() => $job->phase( 'invalid-package', static fn() => new WP_Error( 'invalid_package', 'Rejected before content.', [ 'status' => 400 ] ) ) );
$assert( is_wp_error( $error ) && 400 === $error->get_error_data()['status'], 'Preflight error status was lost.' );
$assert( 'failed' === $class::load( $id )->response()['status'], 'Failed stage was not persisted.' );
$class::expire( $id );

$job = $make();
$id = $job->response()['job']['id'];
$data = get_option( $prefix . $id );
$data['created'] = time() - DAY_IN_SECONDS;
update_option( $prefix . $id, $data, false );
$error = $class::load( $id );
$assert( is_wp_error( $error ) && 'import_job_expired' === $error->get_error_code() && false === get_option( $prefix . $id ), 'Expired jobs were not removed.' );
WP_CLI::success( $builder . ': checkpoint, isolation, ownership, lock, failure and expiry checks passed.' );
