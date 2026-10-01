<?php
// Run with wp eval-file tests/import-session-deltas.php on a QA installation.
use DirectoristElementor\ElementorV4\Templates\ImportSession;
$session = new ImportSession( 'qa-package', '1.0.0' );
$before = $session->to_array();
$session->record_created( 'page', 10 );
$session->map_id( 'post_source_id:page', '100', 10 );
$session->map_url( 'https://source.example/page/', 'https://target.example/page-2/' );
$session->log( 'info', 'One completed import step.' );
$first = $session->delta_since( $before );
$before = $session->to_array();
$session->record_updated( 'elementor_library', 20 );
$session->map_id( 'post_source_id:elementor_library', '200', 20 );
$session->log( 'info', 'A second completed import step.' );
$second = $session->delta_since( $before );
$replayed = new ImportSession( 'qa-package', '1.0.0' );
$replayed->apply_delta( $first );
$replayed->apply_delta( $second );
$expected = $session->to_array();
$actual = $replayed->to_array();
unset( $expected['created_at'], $actual['created_at'] );
if ( $expected !== $actual || count( $second['log'] ) !== 1 || ! empty( $second['url_map'] ) ) {
	WP_CLI::error( 'Import session checkpoints did not replay exactly.' );
}
WP_CLI::success( 'Elementor import session delta regression checks passed.' );
