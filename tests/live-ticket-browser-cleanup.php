<?php
/** Remove only records created by the disposable native live browser fixture. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost' ), true ) ) { exit( 2 ); }

$input = get_option( 'dai_el_live_browser_cleanup' );
if ( ! is_array( $input ) || ! is_string( $input['conversation'] ?? null ) || ! is_int( $input['page'] ?? null ) ) { exit( 2 ); }
global $wpdb;
$db = new \DirectoristAIPro\Storage\Database( $wpdb );
$conversations = $db->table( 'conversations' );
$rows = $db->rows( "SELECT id,request_id FROM $conversations WHERE public_id=%s AND owner_ref='user:1' LIMIT 2", array( $input['conversation'] ) );
if ( 1 !== count( $rows ) || ! str_starts_with( $rows[0]['request_id'], 'el-live-browser-' ) ) { exit( 2 ); }
$conversation = (int) $rows[0]['id'];
$run_ids = $db->rows( 'SELECT id FROM ' . $db->table( 'runs' ) . ' WHERE conversation_id=%d', array( $conversation ) );
foreach ( $run_ids as $row ) {
	$run = (int) $row['id'];
	$db->query( 'DELETE l FROM ' . $db->table( 'target_locks' ) . ' l INNER JOIN ' . $db->table( 'operations' ) . ' o ON o.id=l.operation_id WHERE o.run_id=%d', array( $run ) );
	$db->query( 'DELETE FROM ' . $db->table( 'operations' ) . ' WHERE run_id=%d', array( $run ) );
	foreach ( array( 'steps', 'events', 'usage_reservations' ) as $table ) { $db->query( 'DELETE FROM ' . $db->table( $table ) . ' WHERE run_id=%d', array( $run ) ); }
}
$db->query( 'DELETE p FROM ' . $db->table( 'approvals' ) . ' p INNER JOIN ' . $db->table( 'artifacts' ) . ' a ON a.public_id=p.artifact_id AND a.version=p.artifact_version WHERE a.conversation_id=%d', array( $conversation ) );
$db->query( 'DELETE FROM ' . $db->table( 'artifacts' ) . ' WHERE conversation_id=%d', array( $conversation ) );
$db->query( 'DELETE FROM ' . $db->table( 'messages' ) . ' WHERE conversation_id=%d', array( $conversation ) );
$db->query( 'DELETE FROM ' . $db->table( 'turns' ) . ' WHERE conversation_id=%d', array( $conversation ) );
$db->query( 'DELETE FROM ' . $db->table( 'runs' ) . ' WHERE conversation_id=%d', array( $conversation ) );
$db->query( "DELETE FROM $conversations WHERE id=%d", array( $conversation ) );
$graphs = $db->rows( 'SELECT graph_key FROM ' . $db->table( 'graph_heads' ) . ' WHERE native_id=%s AND owner_ref=%s', array( 'post:' . $input['page'], 'user:1' ) );
foreach ( $graphs as $row ) {
	foreach ( array( 'graph_edges', 'graph_snapshots', 'graph_heads' ) as $table ) { $db->query( 'DELETE FROM ' . $db->table( $table ) . ' WHERE graph_key=%s', array( $row['graph_key'] ) ); }
}
delete_option( 'dai_el_live_browser_cleanup' );
delete_option( 'dai_el_live_browser_input' );
delete_option( 'dai_el_live_ticket_' . get_current_blog_id() . '_' . $input['page'] . '_1' );
WP_CLI::line( 'disposable live records removed' );
