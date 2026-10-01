<?php
/** Native scoped text patch and protected Elementor state evidence. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! str_ends_with( home_url(), '.invalid' ) ) {
	exit( 2 );
}

$checks = 0;
$assert = static function ( bool $condition, string $name ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( 'FAILED: ' . $name );
	}
	++$checks;
};
$reject = static function ( array $source, array $candidate, int $directory_id, string $name ) use ( $assert ): void {
	try {
		( new \DirectoristElementor\AI\ElementorScopedLivePatch() )->inspect( $source, $candidate, $directory_id );
		throw new RuntimeException( 'Unsafe patch accepted: ' . $name );
	} catch ( \DirectoristAIPro\Validation\ContractException $error ) {
		$assert( 'scope_conflict' === $error->error_code(), $name );
	}
};
$directory = 101;
$heading = static fn( string $id, string $title ): array => array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $title ), 'elements' => array() );
$loop = static fn( string $id, int $id_directory, string $view, array $children ): array => array( 'id' => $id, 'elType' => 'directorist_listings_loop', 'settings' => array( 'active_directory_type_id' => (string) $id_directory, 'active_view_type' => $view ), 'elements' => $children );
$card = array( 'id' => 'card', 'elType' => 'directorist_listing_card_template', 'settings' => array( 'active_template_key' => 'dir-101-grid', 'scoped_templates' => wp_json_encode( array( 'dir-101-grid' => array( 'elements' => array( array( 'id' => 'hidden', 'settings' => array( 'title' => 'unchanged' ) ) ) ) ) ) ), 'elements' => array() );
$source = array( $loop( 'loop-a-grid', $directory, 'grid', array( $heading( 'a-heading', 'Before' ), $card ) ), $loop( 'loop-b-list', 202, 'list', array( $heading( 'b-heading', 'B unchanged' ) ) ), $loop( 'loop-a-map', $directory, 'map', array( $heading( 'map-heading', 'Map unchanged' ) ) ) );
$candidate = $source;
$candidate[0]['elements'][0]['settings']['title'] = 'Reviewed heading';
$patch = ( new \DirectoristElementor\AI\ElementorScopedLivePatch() )->inspect( $source, $candidate, $directory );
$assert( 'a-heading' === $patch->element_id && 'title' === $patch->setting && 'Before' === $patch->before && 'Reviewed heading' === $patch->after, 'exact native text control is selected' );
$assert( array( 0, 0 ) === $patch->element_path && 'grid' === $patch->view && $directory === $patch->directory_id, 'exact A Grid scope and path are bound' );
$canonical = new \DirectoristAIPro\Validation\JsonCanonicalizer();
$assert( hash_equals( $patch->before_tree_hash, hash( 'sha256', $canonical->encode( $source ) ) ) && hash_equals( $patch->after_tree_hash, hash( 'sha256', $canonical->encode( $candidate ) ) ), 'full source and candidate trees are hash bound' );
$reject( $source, $source, $directory, 'identical document has no patch' );
$changed_b = $candidate;
$changed_b[1]['elements'][0]['settings']['title'] = 'B altered';
$reject( $source, $changed_b, $directory, 'B List change is protected' );
$changed_map = $candidate;
$changed_map[2]['elements'][0]['settings']['title'] = 'Map altered';
$reject( $source, $changed_map, $directory, 'A Map change is protected' );
$changed_hidden = $candidate;
$changed_hidden[0]['elements'][1]['settings']['scoped_templates'] = '{}';
$reject( $source, $changed_hidden, $directory, 'serialized hidden card state is protected' );
$changed_setting = $candidate;
$changed_setting[0]['settings']['active_view_type'] = 'list';
$reject( $source, $changed_setting, $directory, 'loop view change is protected' );
$reject( $source, $candidate, 202, 'wrong directory cannot claim A Grid patch' );
$changed_id = $candidate;
$changed_id[0]['elements'][0]['id'] = 'different-id';
$reject( $source, $changed_id, $directory, 'stale native locator is denied' );
$changed_structure = $candidate;
$changed_structure[0]['elements'][] = $heading( 'new-heading', 'Unexpected' );
$reject( $source, $changed_structure, $directory, 'additional native insertion is denied' );
WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor scoped live patch', 'checks' => $checks, 'status' => 'passed' ) ) );
