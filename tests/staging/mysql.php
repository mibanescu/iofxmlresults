<?php
// WP-CLI opens a fresh request after each ZIP replacement on the same MySQL database.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once __DIR__ . '/fixtures.php';
if ( 'before' === $args[0] ) {
	update_option( 'iof_rehearsal_pages', staging_legacy_pages() );
}
$pages = get_option( 'iof_rehearsal_pages' );
$html = array();
foreach ( array( $pages['block'], $pages['shortcode'] ) as $id ) {
	$content = apply_filters( 'the_content', get_post_field( 'post_content', $id, 'raw' ) );
	if ( false === strpos( $content, '38:30' ) || false === strpos( $content, 'Runner Alpha' ) ) {
		WP_CLI::error( 'Original fixed-order results missing' );
	}
	$html[] = hash( 'sha256', preg_replace( '/>\s+</', '><', $content ) );
}
$state = staging_status( $pages['block'], $pages['shortcode'], $pages['fixedId'] );
$published = 'candidate' !== $args[0];
$cache = array( $state['version'], $published ? null : IOFXMLResults_Parser::DATA_FORMAT, $published ? null : $state['xml'] );
if ( ! $state['active'] || $state['option'] !== $state['header'] || $state['header'] !== $state['version'] ||
	$published !== ( '1.1.0' === $state['version'] ) || array( $cache ) !== $state['cache'] ) {
	WP_CLI::error( 'Unexpected plugin or cache state: ' . wp_json_encode( $state ) );
}
$result = array( $html, $state['posts'], $state['xml'] );
if ( 'before' === $args[0] ) {
	update_option( 'iof_rehearsal_baseline', $result );
} elseif ( get_option( 'iof_rehearsal_baseline' ) !== $result ) {
	WP_CLI::error( 'Original pages, attachment or standings changed' );
}
WP_CLI::success( $args[0] . ' phase passed on MySQL with plugin ' . $state['version'] );
