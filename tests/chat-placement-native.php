<?php
/** Verify saved Elementor widgets use the shared Phase 6 frontend placement. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! str_ends_with( home_url(), '.invalid' ) ) { exit( 2 ); }

$previous = get_current_user_id();
$page = 0;
$checks = 0;
$assert = static function ( bool $valid, string $label ) use ( &$checks ): void {
	if ( ! $valid ) { throw new RuntimeException( 'FAILED: ' . $label ); }
	++$checks;
};

try {
	wp_set_current_user( 1 );
	$assert( class_exists( \DirectoristAIPro\Chat\Placement::class ) && function_exists( 'wp_supports_ai' ) && wp_supports_ai(), 'shared chat renderer is available' );
	$assert( is_object( \Elementor\Plugin::instance()->widgets_manager->get_widget_types( 'directorist_ai_chat' ) ), 'native Elementor widget is registered' );
	$widget = static fn( string $id, string $mode ): array => array(
		'id' => $id,
		'elType' => 'widget',
		'widgetType' => 'directorist_ai_chat',
		'settings' => array( 'preset_id' => 'site', 'directory_id' => '17', 'mode' => $mode, 'accent_color' => '#2255aa', 'border_radius' => 14, 'max_width' => 520, 'provider' => 'ignored-secret' ),
		'elements' => array(),
	);
	$tree = array( $widget( 'chatnativeone', 'inline' ), $widget( 'chatnativetwo', 'launcher' ) );
	$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_author' => 1, 'post_title' => 'Disposable Elementor Chat Placement' ), true );
	$assert( is_int( $page ) && $page > 0, 'disposable frontend page exists' );
	update_post_meta( $page, '_elementor_edit_mode', 'builder' );
	$document = \Elementor\Plugin::instance()->documents->get( $page, false );
	$assert( $document instanceof \Elementor\Core\Base\Document && true === $document->save( array( 'elements' => $tree ) ), 'native Elementor document saved' );
	$html = \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( $page, true );
	$assert( is_string( $html ) && 2 === substr_count( $html, 'data-directorist-ai-chat=' ), 'both widgets render shared chat mounts' );
	$assert( str_contains( $html, 'data-mode="inline"' ) && str_contains( $html, 'data-mode="launcher"' ), 'per-widget display modes survive native render' );
	$assert( str_contains( $html, '--dai-accent:#2255aa' ) && str_contains( $html, '--dai-radius:14px' ) && str_contains( $html, '--dai-width:520px' ), 'visual overrides reach shared renderer' );
	$assert( ! str_contains( $html, 'ignored-secret' ) && ! str_contains( $html, 'provider' ), 'privileged or unknown widget settings never cross placement boundary' );
	$assert( wp_script_is( 'directorist-ai-pro-chat', 'enqueued' ), 'shared frontend runtime is enqueued' );
	$matches = array();
	preg_match_all( '/id="(directorist-ai-chat-[^"]+)"/', $html, $matches );
	$assert( 2 === count( $matches[1] ) && $matches[1][0] !== $matches[1][1], 'each native widget has a unique mount ID' );
	WP_CLI::line( wp_json_encode( array( 'suite' => 'Elementor shared chat frontend', 'checks' => $checks, 'status' => 'passed' ) ) );
} finally {
	if ( $page > 0 ) { wp_delete_post( $page, true ); }
	wp_set_current_user( $previous );
}
