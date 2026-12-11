<?php
// Playground mounts a frozen v1.1.0 checkout. Use WordPress's real upload,
// attachment and block paths so the captured HTML also exercises the cache.
$source = $source ?? WP_PLUGIN_DIR . '/iofxmlresults/tests/fixture-results.xml';
if ( ! is_readable( $source ) || 0 === filesize( $source ) ) {
	throw new RuntimeException( 'The frozen checkout must include the fixed-order XML fixture.' );
}
$upload = wp_upload_bits( 'test-forest.xml', null, file_get_contents( $source ) );
if ( $upload['error'] ) {
	throw new RuntimeException( $upload['error'] );
}
$attachment = wp_insert_attachment(
	array( 'post_title' => 'Test Forest XML', 'post_mime_type' => 'application/xml', 'post_status' => 'inherit' ),
	$upload['file'], 0, true
);
if ( is_wp_error( $attachment ) ) {
	throw new RuntimeException( $attachment->get_error_message() );
}
$page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_title'   => 'Event results',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:iofxmlresults/results ' . wp_json_encode( array( 'attachmentId' => $attachment ) ) . ' /-->',
	),
	true
);
if ( is_wp_error( $page ) ) {
	throw new RuntimeException( $page->get_error_message() );
}
update_option( 'page_on_front', $page );
update_option( 'show_on_front', 'page' );
