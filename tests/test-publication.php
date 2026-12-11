<?php
/** The paired Eno files are independent exports for one race. */
function check_radio_publication() {
	require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-publication.php';
	$xml  = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/radio-eno.xml' );
	$json = file_get_contents( __DIR__ . '/fixtures/radio-eno-public.json' );
	$source = json_decode( $json );
	$read = static function ( $input ) use ( $xml ) {
		return IOFXMLResults_Publication::parse( $input, $xml );
	};
	$publication = $read( $json );
	assert_true( ! is_wp_error( $publication ), 'Eno event name and scheduled start agree across formats' );
	if ( is_wp_error( $publication ) ) {
		return;
	}
	assert_same( 8, $publication->resultCount, 'Eight published results instead of ten XML entrants' );
	assert_same( array( 2, 4, 2 ), array_map( static function ( $cat ) { return count( $cat->results ); }, $publication->categories ), 'Published category sizes' );
	assert_same( $source->publicationNotice, $publication->publicationNotice, 'Published review notice' );
	foreach ( $publication->categories as $index => $category ) {
		assert_same( json_encode( $source->categories[ $index ]->results ), json_encode( $category->results ), 'Every exported standing and split retained for ' . $category->name );
	}
	foreach ( array( '{', 'null', '[]', '{"error":"unavailable"}' ) as $input ) {
		assert_true( is_wp_error( $read( $input ) ), 'Malformed or incompatible companion is declined' );
	}
	$mutations = array(
		'different event' => static function ( $p ) { $p->event->name = 'Another event'; },
		'different day' => static function ( $p ) { $p->event->start = '2026-12-06T10:00'; },
		'second race on the same day' => static function ( $p ) { $p->event->start = '2026-12-05T14:00'; },
		'missing event identity' => static function ( $p ) { unset( $p->event->start ); },
		'truncated result list' => static function ( $p ) { array_pop( $p->categories[0]->results ); },
		'incorrect category container' => static function ( $p ) { $p->categories = (object) $p->categories; },
		'malformed runner' => static function ( $p ) { $p->categories[1]->results[0]->points = array( 4 ); },
		'malformed split' => static function ( $p ) { unset( $p->categories[0]->results[0]->splits[0]->legPlace ); },
		'malformed awards' => static function ( $p ) { $p->awards->usaAwards = 'unavailable'; },
	);
	foreach ( $mutations as $label => $mutate ) {
		$changed = json_decode( $json );
		$mutate( $changed );
		assert_true( is_wp_error( $read( json_encode( $changed ) ) ), $label . ' falls back to XML' );
	}
	$precise = json_decode( $json );
	$precise->event->start .= ':00.000';
	assert_true( ! is_wp_error( $read( json_encode( $precise ) ) ), 'Equivalent local time precision matches' );
	$precise->event->start = '2026-12-05T10:00:00.001';
	assert_true( is_wp_error( $read( json_encode( $precise ) ) ), 'Different fractional start times remain distinguishable' );
	$undated = $xml;
	$undated['event_start'] = '';
	assert_true( is_wp_error( IOFXMLResults_Publication::parse( $json, $undated ) ), 'XML with no scheduled start cannot identify the race' );
	$empty = json_decode( $json );
	$empty->categories = array();
	$empty->resultCount = 0;
	assert_same( 0, $read( json_encode( $empty ) )->resultCount, 'A matching empty publication is authoritative' );
}
