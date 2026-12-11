<?php
// Fixture helpers shared by the fresh-install and upgrade rehearsals.
function browser_fixture( $file, $xml = null ) {
	$upload = wp_upload_bits( $file, null, $xml ?? file_get_contents( __DIR__ . '/../fixtures/' . $file ) );
	if ( $upload['error'] ) {
		throw new RuntimeException( $upload['error'] );
	}
	return wp_insert_attachment( array( 'post_title' => $file, 'post_mime_type' => 'application/xml', 'post_status' => 'inherit' ), $upload['file'] );
}
function results_block( $id, $attrs = array() ) {
	return '<!-- wp:iofxmlresults/results ' . wp_json_encode( array_merge( array( 'attachmentId' => $id, 'layout' => 'modern' ), $attrs ) ) . ' /-->';
}
function results_page( $slug, $content ) {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_title' => $slug, 'post_name' => $slug, 'post_status' => 'publish', 'post_content' => $content ), true );
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	return $id;
}
