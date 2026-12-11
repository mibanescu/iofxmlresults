<?php
// Called only from Playground's private fixture mount. The installable ZIP excludes tests.
require_once __DIR__ . '/../browser/fixtures.php';

function staging_large_event() {
	// Thirty copies of each runner preserve the three distinct courses and all status cases.
	$doc = new DOMDocument();
	$doc->load( __DIR__ . '/../fixture-results.xml' );
	$xpath = new DOMXPath( $doc );
	$xpath->registerNamespace( 'iof', $doc->documentElement->namespaceURI );
	foreach ( $xpath->query( '//iof:PersonResult' ) as $original ) {
		for ( $i = 1; $i <= 30; ++$i ) {
			$runner = $original->cloneNode( true );
			$name = $xpath->query( 'iof:Person/iof:Name/iof:Family', $runner )->item( 0 );
			$name->nodeValue .= sprintf( '-%02d', $i );
			$original->parentNode->appendChild( $runner );
		}
		$original->parentNode->removeChild( $original );
	}
	return browser_fixture( 'large.xml', $doc->saveXML() );
}

function staging_legacy_pages() {
	update_option( 'blogname', 'Orienteering Results' );
	update_option( 'blogdescription', '' );
	$source = __DIR__ . '/../fixture-results.xml';
	require __DIR__ . '/../baseline/seed-wordpress.php';
	$large = staging_large_event();
	return array(
		'block' => $page, 'fixedId' => $attachment, 'largeId' => $large,
		'shortcode' => results_page( 'old-shortcode', '[iofxmlresults file="' . wp_get_attachment_url( $attachment ) . '"]' ),
		'large' => results_page( 'large-classic', '[iofxmlresults id="' . $large . '"]' ),
	);
}

function staging_candidate_pages( $fixed, $large ) {
	$radio = browser_fixture( 'radio-eno.xml' );
	$score = browser_fixture( 'score-o.xml' );
	$upload = wp_upload_bits( 'public-results.json', null, file_get_contents( __DIR__ . '/../fixtures/radio-eno-public.json' ) );
	if ( $upload['error'] ) {
		throw new RuntimeException( $upload['error'] );
	}
	$json = wp_insert_attachment( array( 'post_title' => 'Eno publication', 'post_mime_type' => 'application/json' ), $upload['file'] );
	return array(
		'fixed' => results_page( 'new-fixed', results_block( $fixed ) ),
		'radio' => results_page( 'new-radio', results_block( $radio, array( 'courseOrder' => 'any', 'publicationId' => $json ) ) ),
		'score' => results_page( 'new-score', '[iofxmlresults layout="modern" course_order="any" file="' . wp_get_attachment_url( $score ) . '"]' ),
		'largeModern' => results_page( 'large-search', results_block( $large ) ),
		'radioId' => $radio, 'jsonId' => $json,
	);
}

function staging_status( $block, $shortcode, $fixed ) {
	global $wpdb, $wp_version;
	$file = 'iofxmlresults/iofxmlresults.php';
	$table = IOFXMLResults_DB::get_table_name();
	// Verify the cache that actually served the old page, including on the return trip.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT plugin_version, parsed_data FROM `$table` WHERE file_location=%s", wp_normalize_path( get_attached_file( $fixed ) ) ), ARRAY_A );
	return array(
		'wp' => $wp_version, 'php' => PHP_VERSION, 'theme' => get_stylesheet(),
		'active' => is_plugin_active( $file ), 'header' => get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false )['Version'],
		'version' => IOFXMLRESULTS_VERSION, 'option' => get_option( IOFXMLResults_DB::OPTION_VERSION ),
		'posts' => array_map( static function ( $id ) { return hash( 'sha256', get_post_field( 'post_content', $id, 'raw' ) ); }, array( $block, $shortcode ) ),
		'xml' => hash_file( 'sha256', get_attached_file( $fixed ) ),
		'cache' => array_map( static function ( $row ) {
			$data = json_decode( $row['parsed_data'], true );
			return array( $row['plugin_version'], $data['data_format'] ?? null, $data['xml_hash'] ?? null );
		}, $rows ),
	);
}
