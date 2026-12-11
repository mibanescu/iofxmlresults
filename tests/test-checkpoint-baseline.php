<?php
/**
 * Executed by test-iofxmlresults.php. The fixed-order assertions exercise the
 * plugin. The Score-O and radio checks independently verify the review inputs.
 */

function check_fixed_order_standings( $html ) {
	$doc = new DOMDocument();
	// libxml's HTML4 reader reports HTML5 section elements as unknown.
	$doc->loadHTML( '<meta charset="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
	$xpath = new DOMXPath( $doc );
	$rows  = array();
	$courses = array();

	// Select the standings by their visible headings, independently of CSS.
	foreach ( $xpath->query( '//table[thead/tr/th[normalize-space(.)="Behind"]]' ) as $table ) {
		$course_rows = $xpath->query( './tbody/tr', $table );
		$course = $xpath->evaluate( 'normalize-space(../p/span[1])', $table );
		$courses[ $course ] = $course_rows->length;
		foreach ( $course_rows as $tr ) {
			$row = array();
			foreach ( $xpath->query( './td', $tr ) as $cell ) {
				$row[] = trim( str_replace( "\xc2\xa0", ' ', $cell->textContent ) );
			}
			$rows[] = $row;
		}
	}
	assert_same( array( '01_White' => 2, '02_Yellow' => 2, '03_Orange' => 3 ), $courses, 'Standings are grouped under the correct courses' );
	assert_same(
		array(
			array( '1', 'Runner Alpha', 'Club North', '41:35', '', '1000001' ),
			array( '2', 'Runner Beta', '', '66:37', '+25:02', '1000002' ),
			array( '1', 'Runner Gamma', '', '41:14', '', '1000003' ),
			array( '2', 'Runner Delta', '', '79:47', '+38:33', '1000004' ),
			array( '1', 'Runner Epsilon', '', '104:00', '', '1000005' ),
			array( '–', 'Runner Zeta', '', 'MP', '', '1000006' ),
			array( '–', 'Runner Eta', '', 'DNF', '', '1000007' ),
		),
		$rows,
		'Fixed-order standings preserve all six visible values for all seven runners'
	);
}

function check_score_fixture() {
	$xml = simplexml_load_file( __DIR__ . '/fixtures/score-o.xml' );
	// The fixture organiser awards each control once and deducts ten points
	// for each started minute over 10:00. The Score type labels are fixture-specific.
	$values = array( 31 => 10, 42 => 20, 53 => 30, 64 => 40, 75 => 5, 86 => 5 );
	$expected = array(
		'Ash'   => array( '1', '580', 100 ),
		'Birch' => array( '2', '510', 60 ),
		'Cedar' => array( '2', '510', 60 ),
		'Drift' => array( '4', '661', 50 ),
		'Elm'   => array( '5', '605', 0 ),
		'Fern'  => array( '', '', null ),
	);
	$standings = array();
	$legs = array();
	foreach ( $xml->ClassResult->PersonResult as $person ) {
		$name = (string) $person->Person->Name->Family;
		$r = $person->Result;
		$scores = array();
		foreach ( $r->Score as $value ) {
			$scores[ (string) $value['type'] ] = (int) $value;
		}
		$standings[ $name ] = array( (string) $r->Position, (string) $r->Time, $scores['Net'] ?? null );
		$visited = array();
		$previous = 'Start';
		$previous_time = 0;
		foreach ( $r->SplitTime as $split ) {
			$code = (string) $split->ControlCode;
			$time = (int) $split->Time;
			$visited[ $code ] = $values[ $code ];
			$legs[ $previous . ' to ' . $code ][ $name ] = $time - $previous_time;
			$previous = $code;
			$previous_time = $time;
		}
		if ( 'DidNotStart' === (string) $r->Status ) {
			assert_same( array(), $scores, 'DNS has no published score' );
			continue;
		}
		$gross = array_sum( $visited );
		$penalty = 10 * (int) ceil( max( 0, (int) $r->Time - 600 ) / 60 );
		assert_same( array( 'Gross' => $gross, 'Penalty' => $penalty, 'Net' => $gross - $penalty ), $scores, "$name score arithmetic" );
	}
	assert_same( $expected, $standings, 'Independent published places, times and net scores' );
	assert_same( array( 'Ash' => 60, 'Birch' => 60, 'Drift' => 75 ), $legs['31 to 42'], 'Same directed leg at three visit positions' );
	assert_same( array( 'Cedar' => 75 ), $legs['42 to 31'], 'Reverse leg has its own comparison' );

	// The existing plugin imports official places. Score interpretation is a later checkpoint.
	$parsed = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/score-o.xml' );
	assert_same( array( 1, 2, 2, 4, 5, null ), array_column( $parsed['classes'][0]['runners'], 'position' ), 'Plugin imports Score-O places and ties' );
}

function check_radio_fixture() {
	$xml = simplexml_load_file( __DIR__ . '/fixtures/radio-eno.xml' );
	$public = json_decode( file_get_contents( __DIR__ . '/fixtures/radio-eno-public.json' ), true, 512, JSON_THROW_ON_ERROR );
	assert_same( (string) $xml->Event->Name, $public['event']['name'], 'Radio pair identifies the same event' );
	$entrants = array();
	$published = array();
	foreach ( $xml->ClassResult as $class ) {
		$category = (string) $class->Class->Name;
		foreach ( $class->PersonResult as $person ) {
			$name = $person->Person->Name;
			$entrants[ $category ][] = (string) $person->Result->Status;
			if ( 'OK' === (string) $person->Result->Status ) {
				$published[ $category ][] = (string) $name->Given . ' ' . (string) $name->Family;
			}
		}
	}
	assert_same( array( 'Long' => 4, 'Medium' => 4, 'Short' => 2 ), array_map( 'count', $entrants ), 'Ten XML entrants across three classes' );
	assert_same( 2, count( array_keys( array_merge( ...array_values( $entrants ) ), 'Active', true ) ), 'Two Active XML entrants' );
	$counts = array();
	foreach ( $public['categories'] as $category ) {
		$results = $category['results'];
		$counts[ $category['name'] ] = count( $results );
		assert_same( $published[ $category['name'] ], array_column( $results, 'competitor' ), 'Published pseudonyms match completed XML entrants in ' . $category['name'] );
		assert_same( array( '' ), array_values( array_unique( array_column( $results, 'bib' ) ) ), 'Blank bibs in ' . $category['name'] );
	}
	assert_same( array( 'Long' => 2, 'Medium' => 4, 'Short' => 2 ), $counts, 'Published category sizes' );
	assert_same( array_sum( $counts ), $public['resultCount'], 'Published count agrees with its rows' );
	$winner = $public['categories'][0]['results'][0];
	assert_same( array( '5', '01:31:00', 'Fox-1, Fox-2, 67, Fox-4, Fox-5, 76, Fox-3, Beacon' ), array( $winner['points'], $winner['runtime'], $winner['punches'] ), 'Long winner as publicly reported' );
	$xml_punches = array();
	foreach ( $xml->ClassResult[0]->PersonResult[0]->Result->SplitTime as $split ) {
		$xml_punches[] = array( (string) $split->ControlCode, (string) $split['status'] );
	}
	assert_same( array( array( '221', '' ), array( '222', '' ), array( '67', 'Additional' ), array( '224', '' ), array( '225', '' ), array( '76', 'Additional' ), array( '223', '' ), array( '136', '' ) ), $xml_punches, 'Source XML keeps both additional punches in observed order' );
	assert_same( array( 'from' => 'Fox-1', 'control' => 'Fox-2', 'status' => 'OK', 'legTime' => '00:07:51', 'cumulativeTime' => '00:19:35', 'legPlace' => '1' ), $winner['splits'][1], 'Published split example with leg place' );

	$parsed = IOFXMLResults_Parser::parse_file( __DIR__ . '/fixtures/radio-eno.xml' );
	foreach ( $parsed['classes'] as $class ) {
		assert_same( $entrants[ $class['name'] ], array_column( $class['runners'], 'status' ), 'Plugin imports XML entrants and statuses in ' . $class['name'] );
	}
}
