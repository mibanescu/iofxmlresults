<?php
/** Check the parser's XML observations independently of the display and leg rankings. */

function check_parser_observations( array $fixed ) {
	$white = $fixed['classes'][0]['runners'][0];
	assert_same(
		array( 0, 1, 2, 3, 4, 5, 6, 10, 7, 8, 9 ),
		$white['punch_order'] ?? null,
		'White additional punch at 24:01 follows the regular punch at 23:59'
	);
	assert_same( array( 'code' => '36', 'status' => 'Additional', 'time_sec' => 1441 ), $white['splits'][10] ?? null, 'The appended XML record keeps its original index' );
	assert_same( range( 0, 9 ), array_column( $white['legs'], 'split_index' ), 'Prescribed visits exclude the additional punch' );

	$mp = $fixed['classes'][2]['runners'][1];
	assert_same( array( 0, 1, 2 ), $mp['punch_order'] ?? null, 'Missing controls are never observations' );
	assert_same( array( 'code' => '60', 'status' => 'Missing', 'time_sec' => null ), $mp['splits'][3] ?? null, 'Untimed missing control is retained in the XML sequence' );
	assert_same( range( 0, 9 ), array_column( $mp['legs'], 'split_index' ), 'Missing visits retain their prescribed slots' );
	assert_same( null, $mp['time_sec'], 'An elapsed time inferred from timestamps does not become an official result time' );

	$radio = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/radio-eno.xml' );
	$long = $radio['classes'][0]['runners'];
	assert_same( range( 0, 7 ), $long[0]['punch_order'] ?? null, 'Interleaved Eno extras stay in observed order' );
	assert_same( array( '221', '222', '67', '224', '225', '76', '223', '136' ), array_column( $long[0]['splits'] ?? array(), 'code' ), 'All original Eno control codes survive' );
	assert_same( array( 0, 1, 3, 4, 6, 7 ), array_column( $long[0]['legs'], 'split_index' ), 'Eno course visits refer back to the correct XML records' );
	assert_same( array(), $long[0]['scores'] ?? null, 'XML-only Eno results have no exported points' );
	assert_same( array(), $long[2]['punch_order'] ?? null, 'Active entrant with no punches has an empty observation list' );

	// The DNF provides just the start of a four-control course. The finisher
	// has a repeated code, an untimed manual punch and two extra punches.
	$xml = <<<'XML'
<ResultList xmlns="http://www.orienteering.org/datastandard/3.0" iofVersion="3.0">
  <Event><Name>Observation test</Name></Event>
  <ClassResult><Class><Name>Fixed</Name></Class><Course><NumberOfControls>4</NumberOfControls></Course>
    <PersonResult><Person><Name><Family>First</Family></Name></Person><Result><Status>DidNotFinish</Status>
      <SplitTime><ControlCode>031</ControlCode><Time>0.00</Time></SplitTime>
    </Result></PersonResult>
    <PersonResult><Person><Name><Family>Finisher</Family></Name></Person>
    <Result><Time>52.75</Time><TimeBehind>0.25</TimeBehind><Position>3</Position><Status>OK</Status>
      <Score type="Other">-1.25</Score><Score>0</Score><Score type="Other">2.50</Score>
      <SplitTime><ControlCode>031</ControlCode><Time>0</Time></SplitTime>
      <SplitTime status="OK"><ControlCode>32</ControlCode></SplitTime>
      <SplitTime><ControlCode>031</ControlCode><Time>30.75</Time></SplitTime>
      <SplitTime><ControlCode>33</ControlCode><Time>45</Time></SplitTime>
      <SplitTime status="Additional"><ControlCode>90</ControlCode><Time>30.75</Time></SplitTime>
      <SplitTime status="Additional"><ControlCode>91</ControlCode><Time>30.25</Time></SplitTime>
      <SplitTime status="Additional"><ControlCode>92</ControlCode></SplitTime>
    </Result></PersonResult>
  </ClassResult>
</ResultList>
XML;
	$event = IOFXMLResults_Parser::parse_xml_string( $xml );
	$class = $event['classes'][0];
	$finisher = $class['runners'][1];
	assert_same( array( '031', '32', '031', '33' ), array_column( $class['controls'], 'code' ), 'A truncated first runner cannot shorten a known four-visit course' );
	$without_count = IOFXMLResults_Parser::parse_xml_string( str_replace( '<NumberOfControls>4</NumberOfControls>', '', $xml ) );
	assert_same( array( '031', '32', '031', '33' ), array_column( $without_count['classes'][0]['controls'], 'code' ), 'A later matching sequence supplies the missing tail when the optional course count is absent' );
	assert_same( array( 0 ), $class['runners'][0]['punch_order'] ?? null, 'First runner keeps just the observed zero-second punch' );
	assert_same( array( 0, 1, 5, 2, 4, 3, 6 ), $finisher['punch_order'] ?? null, 'Sort timed observations by fractional seconds, keep untimed slots and break ties by XML order' );
	assert_same( array( 'code' => '32', 'status' => 'OK', 'time_sec' => null ), $finisher['splits'][1] ?? null, 'An untimed OK punch is a visit' );
	assert_same( array( 0, 1, 2, 3 ), array_column( $finisher['legs'], 'split_index' ), 'Repeated prescribed visits retain distinct source indexes' );
	assert_same( array( 52.75, 0.25, 3 ), array( $finisher['time_sec'], $finisher['behind_sec'], $finisher['position'] ), 'Preserve exported subsecond standings and place' );
	$standings_html = IOFXMLResults_Renderer::render( $event, array( 'show_splits' => false ) );
	assert_true( false === strpos( $standings_html, '+0:00' ), 'The existing whole-second standings do not show a zero-second loss' );
	assert_same( array( array( 'type' => 'Other', 'value' => '-1.25' ), array( 'type' => null, 'value' => '0' ), array( 'type' => 'Other', 'value' => '2.50' ) ), $finisher['scores'] ?? null, 'Keep untyped and repeated score types, sign, precision and XML order' );
	assert_same( $class['runners'][0]['splits'], json_decode( json_encode( $class['runners'][0]['splits'] ), true ), 'Integral decimal seconds have the same representation in cold and cached split records' );
}

function check_parser_scores() {
	$event = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/score-o.xml' );
	$actual = array();
	foreach ( $event['classes'][0]['runners'] as $runner ) {
		// Include type and value in the comparison. A penalty can be positive
		// in the export even though the organiser deducts it from gross points.
		$scores = array_column( $runner['scores'] ?? array(), 'value', 'type' );
		$actual[] = array( $runner['name'], $runner['position'], $runner['status'], $runner['time_sec'], $scores );
	}
	$birch = $event['classes'][0]['runners'][1];
	$cedar = $event['classes'][0]['runners'][2];
	assert_same( array( '53', '31', '42' ), array_column( $birch['splits'] ?? array(), 'code' ), 'Birch keeps the control order in the individual result' );
	assert_same( array( '42', '31', '53' ), array_column( $cedar['splits'] ?? array(), 'code' ), 'Cedar keeps a different route in the same class' );
	assert_same(
		array(
			array( 'Runner Ash', 1, 'OK', 580, array( 'Gross' => '100', 'Penalty' => '0', 'Net' => '100' ) ),
			array( 'Runner Birch', 2, 'OK', 510, array( 'Gross' => '60', 'Penalty' => '0', 'Net' => '60' ) ),
			array( 'Runner Cedar', 2, 'OK', 510, array( 'Gross' => '60', 'Penalty' => '0', 'Net' => '60' ) ),
			array( 'Runner Drift', 4, 'OK', 661, array( 'Gross' => '70', 'Penalty' => '20', 'Net' => '50' ) ),
			array( 'Runner Elm', 5, 'OK', 605, array( 'Gross' => '10', 'Penalty' => '10', 'Net' => '0' ) ),
			array( 'Runner Fern', null, 'DidNotStart', null, array() ),
		),
		$actual,
		'Official scores, standings, tie order, zero points and unscored DNS survive parsing'
	);
}

function check_parser_cache( array $data ) {
	require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-db.php';
	if ( ! defined( 'IOFXMLRESULTS_VERSION' ) ) {
		define( 'IOFXMLRESULTS_VERSION', 'test' );
	}
	global $wpdb;
	$original_wpdb = $wpdb;
	$wpdb = new class {
		public $prefix = 'wp_';
		public $json;
		public function prepare( $query, ...$args ) { return $query; }
		public function get_row( $query ) { return (object) array( 'parsed_data' => $this->json ); }
	};
	// A developer updating the parser can have old rows under the same plugin version.
	$wpdb->json = '{"event_name":"Cached event","event_date":"","classes":[]}';
	assert_same( null, IOFXMLResults_DB::get_cached_data( 'test.xml' ), 'Legacy cache row triggers a reparse from XML' );
	$previous_format = $data;
	foreach ( array( 2, 3, 4, 5, 6 ) as $format ) {
		$previous_format['data_format'] = $format;
		$wpdb->json = json_encode( $previous_format );
		assert_same( null, IOFXMLResults_DB::get_cached_data( 'test.xml' ), "Format $format must rebuild its cached leg places" );
	}
	$wpdb->json = json_encode( $data );
	assert_same( $data, IOFXMLResults_DB::get_cached_data( 'test.xml' ), 'All new fixed-order fields survive a warm cache read' );
	$wpdb = $original_wpdb;
}
