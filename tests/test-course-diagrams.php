<?php
function check_course_diagrams() {
	$xml = file_get_contents( __DIR__ . '/fixtures/course-diagrams.xml' );
	$results = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/radio-eno.xml' );
	require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-course-data.php';
	$read = static function ( $bytes, $type = 'radio', $options = array() ) use ( $results ) {
		return IOFXMLResults_Course_Data::diagrams( $bytes, $results, array_merge( array( 'course_type' => $type ), $options ) );
	};
	$radio = $read( $xml );
	assert_same( array( 0 ), array_keys( $radio ), 'Only the explicitly matched course has a diagram' );
	assert_same( array( 'S', '42', '41', 'B', 'F' ), array_column( $radio[0]['visits'], 'id' ), 'Radio optimum respects the fixed Finish Beacon' );
	assert_same( 445, (int) round( $radio[0]['length'] ), 'Shortest route along the equator is 445 m' );
	assert_same( null, $radio[0]['climb'], 'An unrelated aggregate climb cannot be assigned to an optimized order' );
	$fixed_xml = str_replace( ' randomOrder="true"', '', $xml );
	$fixed = $read( $fixed_xml, 'regular' )[0];
	assert_same( 500.0, $fixed['length'], 'Regular course uses the published length' );
	assert_same( 12.0, $fixed['climb'], 'Published climb is usable without object elevations' );
	assert_same( array( 'S', '41', '42', 'B', 'F' ), array_column( $fixed['visits'], 'id' ), 'Prescribed order is preserved' );
	$score = $read( str_replace( '<Control>41</Control>', '<Control>41</Control><Score>25</Score>', $xml ), 'auto' )[0];
	assert_same( 'score', $score['type'], 'CourseControl scores identify Score-O' );
	assert_same( array(), $read( str_replace( 'lng=".001"', 'lng="999"', $xml ) ), 'Missing or invalid coordinates suppress only that course' );
	assert_true( is_wp_error( $read( str_replace( '2026-12-05', '2026-12-06', $xml ) ) ), 'An event date mismatch rejects the attachment' );
	$explicit = $read( $xml, 'radio', array( 'ideal_orders' => '1=41 42 B' ) )[0];
	assert_same( 667, (int) round( $explicit['length'] ), 'An editor order sums its own legs even when the course has official figures' );
	assert_same( null, $explicit['climb'], 'The course aggregate is not terrain data for an edited order' );
	assert_same( null, $explicit['effective'], 'Without complete route elevations an edited route has no effective length' );
	assert_same( array( 'S', '41', '42', 'B', 'F' ), array_column( $explicit['visits'], 'id' ), 'Supplied ideal order wins' );
	$published = $read( $xml, 'radio', array( 'published_orders' => array( 'Fox A-Fox B' ) ) )[0];
	assert_same( $explicit['visits'], $published['visits'], 'A matching published fox order is used ahead of optimization' );
	assert_same( 620.0, $published['effective'], 'The independently published order retains its official figures' );
	$changed = $read( $xml, 'radio', array( 'ideal_orders' => '1=42 41 B', 'published_orders' => array( 'Fox A-Fox B' ) ) )[0];
	assert_same( 445, (int) round( $changed['length'] ), 'Editing the published order changes the diagram distance' );
	assert_same( null, $changed['climb'], 'Editing a published order does not carry over its climb' );
	$invalid = $read( $xml, 'radio', array( 'ideal_orders' => '1=41 B 42' ) )[0];
	assert_same( false, $invalid['draw'], 'An organizer order cannot move the beacon before a required fox' );
	$flat = $read( str_replace( '<Climb>12', '<Climb>0', $fixed_xml ) )[0];
	assert_same( 500.0, $flat['effective'], 'A genuine zero climb retains the effective length' );
	$missing = $read( str_replace( array( '<Length>500</Length>', '<Climb>12</Climb>' ), '', $fixed_xml ), 'regular' )[0];
	assert_same( 667, (int) round( $missing['length'] ), 'Fallback sums all prescribed legs including the finish' );
	assert_same( true, $missing['straight'], 'Fallback length identifies its source' );
	assert_same( null, $missing['climb'], 'Point elevations alone do not give total climb' );
	$prefixed = str_replace( 'xmlns=', 'xmlns:i=', preg_replace( '#<(/?)([A-Z])#', '<$1i:$2', $xml ) );
	assert_same( $radio, $read( $prefixed ), 'Namespace prefixes do not affect IOF course geometry' );
	assert_same( array(), $read( str_replace( '<Position lat="0" lng=".003"/>', '', $xml ) ), 'Unlocated mandatory checkpoint prevents a fabricated route' );
	$two = str_replace( '</RaceCourseData>', '<Course><Name>Medium</Name><CourseControl><Control>S</Control></CourseControl><CourseControl><Control>missing</Control></CourseControl><CourseControl><Control>F</Control></CourseControl></Course></RaceCourseData>', $xml );
	assert_same( $radio, $read( $two ), 'An incomplete sibling course leaves the other course usable' );
	$multi = str_replace( '<RaceCourseData>', '<RaceCourseData raceNumber="2">', $xml );
	$multi = str_replace( '</CourseData>', '<RaceCourseData raceNumber="1"/></CourseData>', $multi );
	assert_same( array(), $read( $multi ), 'Unidentified stage in multi-race file is ambiguous' );
	$stage = $results;
	$stage['classes'][0]['race_number'] = '2';
	assert_same( array( 0 ), array_keys( IOFXMLResults_Course_Data::diagrams( $multi, $stage, array() ) ), 'Race number selects the correct stage' );
	assert_true( is_wp_error( $read( '<CourseData/>' ) ), 'Reject non-IOF course XML' );
	assert_true( is_wp_error( $read( '<broken' ) ), 'Malformed course XML cannot affect results' );

	// Make the horizontally shortest first leg cross a hill. Both end elevations are zero.
	$points = $radio[0]['visits'];
	$profiles = array();
	foreach ( $points as $from ) {
		foreach ( $points as $to ) {
			$profiles[ $from['id'] ][ $to['id'] ] = array( 0, 0 );
		}
	}
	$profiles['S']['42'] = array( 0, 100, 0 );
	$profiles['S']['41'] = array( 0, 10, 0 );
	$terrain = IOFXMLResults_Course_Route::plan( $points, 'radio', '', $profiles, null, null );
	assert_same( array( 'S', '41', '42', 'B', 'F' ), array_column( $terrain['visits'], 'id' ), 'Complete profiles choose a different optimum by effective length' );
	assert_same( 10.0, $terrain['climb'], 'Climb sums positive elevation gain on the chosen legs' );
	assert_same( 767, (int) round( $terrain['effective'] ), 'Effective length equals horizontal length plus ten times climb' );
	$edited = IOFXMLResults_Course_Route::plan( $points, 'radio', '42 41 B', $profiles, 500, 12 );
	assert_same( 100.0, $edited['climb'], 'An editor override uses the terrain on its own directed legs' );
	assert_same( 1445, (int) round( $edited['effective'] ), 'The edited route uses its measured distance and climb together' );
	$edited = IOFXMLResults_Course_Route::plan( $points, 'radio', '41 42 B', $profiles, 500, 12 );
	assert_same( 10.0, $edited['climb'], 'Reordering the controls updates the terrain gain' );
	assert_same( 767, (int) round( $edited['effective'] ), 'Reordering the controls updates effective length' );
	unset( $profiles['S']['41'] );
	$edited = IOFXMLResults_Course_Route::plan( $points, 'radio', '41 42 B', $profiles, 500, 12 );
	assert_same( null, $edited['effective'], 'A missing leg suppresses effective length even with a published climb' );
	assert_same( null, $edited['climb'], 'Partial profiles cannot give an edited route climb' );
	$partial = IOFXMLResults_Course_Route::plan( $points, 'radio', '', $profiles, null, null );
	assert_same( array_column( $points, 'id' ), array_column( $partial['visits'], 'id' ), 'One missing candidate profile makes the whole optimization horizontal' );
	assert_same( 100.0, $partial['climb'], 'Selected route can still have a complete profile' );
	$profiles['S']['42'] = array( 0, 0 );
	$edited_flat = IOFXMLResults_Course_Route::plan( $points, 'radio', '42 41 B', $profiles, 500, 12 );
	assert_same( 0.0, $edited_flat['climb'], 'Complete flat terrain on the selected route gives zero climb' );
	assert_same( $edited_flat['length'], $edited_flat['effective'], 'Measured zero climb gives an effective length equal to distance' );

	$sprint = array( $points[0], $points[2], $points[1], $points[3], $points[2], $points[1], $points[3], $points[4] );
	$sprint[3]['id'] = 'Spectator';
	$sprint[4]['id'] = 'fast1';
	$sprint[5]['id'] = 'fast2';
	$route = IOFXMLResults_Course_Route::plan( $sprint, 'radio', '', array(), null, null );
	assert_same( 'Spectator', $route['visits'][3]['id'], 'Sprint spectator separates slow and fast sections' );
	assert_same( 'B', $route['visits'][6]['id'], 'Sprint beacon stays immediately before finish' );
	$long = array( $points[0] );
	for ( $i = 1; $i <= 13; ++$i ) {
		$long[] = array_merge( $points[1], array( 'id' => (string) $i, 'lng' => $i / 1000 ) );
	}
	$long[] = $points[4];
	$estimate = IOFXMLResults_Course_Route::plan( $long, 'radio', '', array(), null, null );
	assert_same( 15, count( $estimate['visits'] ), 'Large-course estimate retains all assigned visits' );
	assert_contains( 'Estimated', $estimate['basis'], 'Bounded search does not claim exact optimality' );
	$shared = str_replace( '</RaceCourseData>', '<ClassCourseAssignment><ClassName>Short</ClassName><CourseName>East</CourseName></ClassCourseAssignment></RaceCourseData>', $xml );
	$shared_diagrams = $read( $shared );
	assert_same( $shared_diagrams[0]['key'], $shared_diagrams[2]['key'], 'Classes on the same course share one diagram' );
	// A shared course may get the same visit order from different sources for its two classes.
	foreach ( array( 1, 3 ) as $edited_class ) {
		$shared_order = $read( $shared, 'radio', array( 'ideal_orders' => $edited_class . '=41 42 B',
			'published_orders' => array( 0 => 'Fox A-Fox B', 2 => 'Fox A-Fox B' ) ) );
		assert_same( $shared_order[0], $shared_order[2], 'Identical routes share the same diagram and caption' );
		assert_same( 667, (int) round( $shared_order[0]['length'] ), 'The shared diagram measures the editor override in either class order' );
	}
	if ( ! function_exists( 'number_format_i18n' ) ) {
		function number_format_i18n( $value ) { return number_format( $value ); }
	}
	$html = IOFXMLResults_Renderer::render( $results, array( 'diagrams' => $shared_diagrams ) );
	assert_same( 1, substr_count( $html, '<figure class="iof-course-diagram">' ), 'Shared course appears once even with both tables enabled' );
	ob_start();
	IOFXMLResults_Course_Diagram::display( $score );
	$svg = ob_get_clean();
	assert_contains( '25 pts', $svg, 'Score-O labels include supplied points' );
	assert_same( false, strpos( $svg, '<line ' ), 'Score-O never draws legs' );
}
