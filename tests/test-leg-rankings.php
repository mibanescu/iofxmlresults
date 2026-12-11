<?php
/** Hand-calculated leg comparisons and the independent Eno split report. */

// Class order is separate from scoring. Exercise the same class-level selection
// on XML strings and files without relying on event names or exporter metadata.
function ranking_test_class( $name, array $courses, $count = 0 ) {
	$class = '<ClassResult><Class><Name>' . $name . '</Name></Class>';
	if ( $count ) {
		$class .= '<Course><NumberOfControls>' . $count . '</NumberOfControls></Course>';
	}
	foreach ( $courses as $family => $course ) {
		list( $status, $finish, $visits ) = $course;
		$class .= '<PersonResult><Person><Name><Family>' . $family . '</Family></Name></Person><Result>';
		$class .= null === $finish ? '' : '<Time>' . $finish . '</Time>';
		$class .= '<Status>' . $status . '</Status>';
		foreach ( $visits as $visit ) {
			$class .= '<SplitTime status="' . ( $visit[2] ?? 'OK' ) . '"><ControlCode>' . $visit[0] . '</ControlCode>';
			$class .= null === $visit[1] ? '' : '<Time>' . $visit[1] . '</Time>';
			$class .= '</SplitTime>';
		}
		$class .= '</Result></PersonResult>';
	}
	return $class . '</ClassResult>';
}

function ranking_test_event( $classes, array $orders = array() ) {
	return IOFXMLResults_Parser::parse_xml_string(
		'<ResultList xmlns="http://www.orienteering.org/datastandard/3.0" iofVersion="3.0"><Event><Name>Legs</Name></Event>' . $classes . '</ResultList>',
		$orders
	);
}

function check_in_progress_finish() {
	$course = ranking_test_class( 'Live results', array(
		'On course' => array( 'Active', 11, array( array( '31', 10 ) ) ),
		'Retired'   => array( 'DidNotFinish', 12, array( array( '31', 10 ) ) ),
		'Finisher'  => array( 'OK', 40, array( array( '31', 10 ) ) ),
	) );
	$any = ranking_test_event( $course, array( 'any' ) )['classes'][0]['runners'];
	assert_same( array( 1, 1, 2 ), array_map( 'count', array_map( 'ranked_route', $any ) ), 'A running or retired result can supply a split and elapsed time without a finish' );
	assert_same( array( '31', 'Finish', 30, 1 ), ranked_route( $any[2] )[1] ?? null, 'A live time cannot displace an observed finish on the same leg' );
	$fixed = ranking_test_event( $course )['classes'][0];
	assert_same( array( 30, 40 ), array( $fixed['ideal_finish_leg'], $fixed['ideal_total'] ), 'Fixed-order ideal also requires a finish' );
	assert_same( 11, $fixed['runners'][0]['time_sec'], 'Preserve the reported elapsed time on a live result' );
}

function check_fixed_leg_rankings() {
	$loop = ranking_test_class( 'Loop', array(
		'A' => array( 'OK', 110, array( array( '31', 10 ), array( '42', 30 ), array( '31', 60 ), array( '42', 100 ) ) ),
		'B' => array( 'OK', 120, array( array( '31', 15 ), array( '42', 45 ), array( '31', 80 ), array( '42', 95 ) ) ),
		'C' => array( 'MissingPunch', 75, array( array( '31', 12 ), array( '42', null, 'Missing' ), array( '31', 50 ), array( '42', 70 ) ) ),
		'D' => array( 'MissingPunch', 35, array( array( '31', 16 ), array( '42', 34 ) ) ),
	), 4 );
	$fixed = ranking_test_event( $loop )['classes'][0];
	$r = $fixed['runners'];
	assert_same( array( 1, 3 ), array( $r[1]['legs'][3]['leg_rank'], $r[0]['legs'][3]['leg_rank'] ), 'Second 31 to 42 ranks B (15), C (20), A (40)' );
	assert_same( array( 2, 3, 1 ), array( $r[0]['legs'][1]['leg_rank'], $r[1]['legs'][1]['leg_rank'], $r[3]['legs'][1]['leg_rank'] ), 'First 31 to 42 ranks D (18), A (20), B (30) in its own column' );
	assert_same( null, $r[2]['legs'][2]['leg_rank'] ?? null, 'The leg following a missing prescribed visit has no place' );
	assert_same( null, $r[3]['finish_leg_rank'] ?? null, 'A finish from the first 42 cannot compete with a finish from the second 42' );
	assert_same( 78, $fixed['ideal_total'], 'Loop ideal uses 10 + 18 + 30 + 15 + 5, including C’s valid last 42 to finish' );

	$mixed = ranking_test_event( $loop . $loop, array( 1 => 'any' ) )['classes'];
	assert_same( $fixed, $mixed[0], 'Selecting any order in another class leaves this fixed course intact' );
	assert_same( null, $mixed[1]['ideal_total'], 'A selected any-order class has no ideal even if everyone takes the same route' );
	$partial = ranking_test_class( 'Incomplete', array( 'Only' => array( 'MissingPunch', 90, array( array( '31', 20 ) ) ) ), 4 );
	assert_same( null, ranking_test_event( $partial )['classes'][0]['ideal_total'], 'A one-control fragment cannot establish an ideal for a declared four-visit course' );
	$standings_only = ranking_test_class( 'Standings only', array( 'Winner' => array( 'OK', 120, array() ) ) );
	$class = ranking_test_event( $standings_only )['classes'][0];
	assert_same( array( null, null ), array( $class['ideal_total'], $class['runners'][0]['finish_leg_rank'] ?? null ), 'Standings without a prescribed visit sequence supply no ideal or comparable finish leg' );
}

// Translate source references only for comparison with the independently named
// fixture endpoints. A null source means start, a null destination means finish.
function ranked_route( array $runner ) {
	$rows = array();
	foreach ( $runner['directed_legs'] ?? array() as $leg ) {
		$from = null === $leg['from_split'] ? 'Start' : $runner['splits'][ $leg['from_split'] ]['code'];
		$to   = null === $leg['to_split'] ? 'Finish' : $runner['splits'][ $leg['to_split'] ]['code'];
		$rows[] = array( $from, $to, $leg['seconds'], $leg['rank'] );
	}
	return $rows;
}

function check_score_leg_rankings() {
	$c = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/score-o.xml', array( 0 => 'any' ) )['classes'][0];
	$routes = array_map( 'ranked_route', $c['runners'] );
	assert_same( array( '31', '42', 60, 1 ), $routes[0][1] ?? null, 'Ash ranks first on 31 to 42 at visit 2' );
	assert_same( array( '31', '42', 60, 1 ), $routes[1][2] ?? null, 'Birch shares first on the same directed leg at visit 3' );
	assert_same( array( '31', '42', 75, 3 ), $routes[3][4] ?? null, 'Drift takes third on the same directed leg at visit 5' );
	assert_same( array( '42', '31', 75, 1 ), $routes[2][1] ?? null, 'Cedar wins the reverse direction independently' );
	assert_same( array( 'Start', '31', 70, 2 ), $routes[4][0] ?? null, 'Starts only compare for the same first control' );
	assert_same( array( '42', 'Finish', 330, 1 ), $routes[1][3] ?? null, 'Finishes only compare from the same last control' );
	assert_same( array(), $routes[5], 'DNS has no legs, including no synthetic finish' );
	assert_same( array( null, array(), null ), array( $c['ideal_total'], $c['ideal_legs'], $c['ideal_finish_leg'] ), 'Any-order routes have no course-wide ideal' );
	assert_same( null, $c['runners'][0]['legs'][0]['cum_rank'] ?? null, 'Any-order control totals have no positional rank' );
	assert_same( array( 1, 2, 2, 4, 5, null ), array_column( $c['runners'], 'position' ), 'Leg ranking preserves official Score-O places' );
}

function check_radio_leg_rankings() {
	$classes = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/radio-eno.xml', array_fill( 0, 3, 'any' ) )['classes'];
	$public  = json_decode( file_get_contents( __DIR__ . '/fixtures/radio-eno-public.json' ), true );
	$codes   = array( 'Fox-1' => '221', 'Fox-2' => '222', 'Fox-3' => '223', 'Fox-4' => '224', 'Fox-5' => '225', 'Beacon' => '136' );
	foreach ( $public['categories'] as $i => $category ) {
		foreach ( $category['results'] as $j => $runner ) {
			$expected = array();
			foreach ( $runner['splits'] as $split ) {
				list( $h, $m, $s ) = explode( ':', $split['legTime'] );
				// Radio-Oracle distinguishes rankable AP from invalid and duplicate.
				// In plain XML, Additional alone cannot make that distinction.
				$place = 'AP' === $split['status'] ? null : (int) $split['legPlace'];
				$expected[] = array( $codes[ $split['from'] ] ?? $split['from'], $codes[ $split['control'] ] ?? $split['control'], 3600 * $h + 60 * $m + $s, $place );
			}
			assert_same( $expected, ranked_route( $classes[ $i ]['runners'][ $j ] ), 'Eno directed endpoints, times and XML-supported places for ' . $runner['competitor'] );
		}
	}
	assert_same( array(), $classes[0]['runners'][2]['directed_legs'] ?? null, 'Active runner with only missing controls has no directed legs' );
}

function check_uncertain_leg_rankings() {
	$cases = ranking_test_class( 'Punches', array(
		'A' => array( 'OK', 120, array( array( '31', 10 ), array( '35', null, 'Missing' ), array( '32', 30 ), array( '32', 31, 'Additional' ), array( '33', null ), array( '', 60 ), array( '34', 70 ), array( '35', 90 ) ) ),
		'B' => array( 'DidNotFinish', null, array( array( '31', 10 ), array( '32', 35 ) ) ),
		'C' => array( 'OK', 25, array( array( '31', 10 ), array( '32', 30 ) ) ),
	) );
	$r = ranking_test_event( $cases, array( 0 => 'any' ) )['classes'][0]['runners'];
	assert_same( array(
		array( 'Start', '31', 10, 1 ), array( '31', '32', 20, 1 ), array( '32', '32', 1, null ),
		array( '32', '33', null, null ), array( '33', '', null, null ), array( '', '34', 10, null ),
		array( '34', '35', 20, 1 ), array( '35', 'Finish', 30, 1 ),
	), ranked_route( $r[0] ), 'Missing is skipped, duplicate retained, unknown times and endpoints break adjacent rankings, then ranking resumes' );
	assert_same( array( '31', '32', 25, 3 ), ranked_route( $r[1] )[1] ?? null, 'A DNF can rank a valid observed leg before retiring' );
	assert_same( 2, count( ranked_route( $r[1] ) ), 'No finish time means no observed finish leg' );
	assert_same( array( '32', 'Finish', null, null ), ranked_route( $r[2] )[2] ?? null, 'A negative interval cannot earn a finish rank' );

	$ties = ranking_test_class( 'Clock resolution', array(
		'A' => array( 'OK', 2, array( array( 'Start', 0.1 ), array( 'Finish', 0.3 ) ) ),
		'B' => array( 'OK', 2, array( array( 'Start', 0.2 ), array( 'Finish', 0.4 ) ) ),
		'C' => array( 'OK', 2, array( array( 'Start', 0.1 ), array( 'Finish', 0.5 ) ) ),
		'D' => array( 'OK', 10, array( array( 'X', 1 ), array( 'Y', 1 ), array( 'Z', 3 ), array( 'W', 4 ) ) ),
	) );
	$r = ranking_test_event( $ties, array( 0 => 'any' ) )['classes'][0]['runners'];
	$second_legs = array_column( array_column( $r, 'directed_legs' ), 1 );
	assert_same( array( 1, 1, 3, null ), array_column( $second_legs, 'rank' ), 'Equal decimal intervals tie despite binary subtraction, a slower traversal takes third' );
	assert_same( array( null, null, null, 1, 1 ), array_column( $r[3]['directed_legs'], 'rank' ), 'Equal-time distinct controls have unresolved physical order, so adjacent directed ranks resume at Z to W' );
	assert_same( array( 1, 1, 3 ), array( $r[0]['directed_legs'][0]['rank'], $r[0]['directed_legs'][1]['rank'], $r[0]['directed_legs'][2]['rank'] ), 'Control codes named Start and Finish remain distinct from synthetic endpoints' );

	$loop = ranking_test_class( 'Repeated traversals', array(
		'A' => array( 'OK', 10, array( array( '31', 0.5 ), array( '42', 1.5 ), array( '31', 2 ), array( '42', 4 ) ) ),
		'B' => array( 'OK', 10, array( array( '31', 2 ), array( '42', 3 ) ) ),
	) );
	$r = ranking_test_event( $loop, array( 0 => 'any' ) )['classes'][0]['runners'];
	assert_same( array( 1, 3, 1 ), array( $r[0]['directed_legs'][1]['rank'], $r[0]['directed_legs'][3]['rank'], $r[1]['directed_legs'][1]['rank'] ), 'Any-order ranks every valid traversal even when a runner repeats the same directed leg' );
	assert_same( $r, json_decode( json_encode( $r ), true ), 'Fractional timestamps with a whole-second difference survive a JSON round trip' );
	$partial = ranking_test_class( 'Partial results', array(
		'Active' => array( 'Active', 15, array( array( '31', 10 ) ) ),
		'Retired' => array( 'DidNotFinish', 20, array( array( '31', 12 ) ) ),
		'No splits' => array( 'OK', 20, array() ),
	) );
	$r = ranking_test_event( $partial, array( 0 => 'any' ) )['classes'][0]['runners'];
	assert_same( array( 1, 1 ), array( count( ranked_route( $r[0] ) ), count( ranked_route( $r[1] ) ) ), 'An interim or retired runtime alone does not establish a finish visit' );
	assert_same( array( 'Start', 'Finish', 20, null ), ranked_route( $r[2] )[0] ?? null, 'A finish time without any observed controls cannot prove a comparable direct route' );
}
