<?php
/**
 * Unit tests for IOFXMLResults_Parser and IOFXMLResults_Renderer.
 *
 * Run with:
 *   php tests/test-iofxmlresults.php
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) { return $text; }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = 'default' ) { echo htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = 'default' ) { echo esc_attr( $text ); }
}
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public function __construct( $code, $message ) {
			$this->code    = $code;
			$this->message = $message;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
}

require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-parser.php';
require_once dirname( __DIR__ ) . '/includes/class-iofxmlresults-renderer.php';

$passed = 0;
$failed = 0;

function assert_same( $expected, $actual, $label ) {
	global $passed, $failed;
	if ( $expected === $actual ) {
		++$passed;
		return;
	}
	++$failed;
	fwrite(
		STDERR,
		sprintf(
			"FAIL: %s\n  Expected: %s\n  Actual:   %s\n",
			$label,
			var_export( $expected, true ),
			var_export( $actual, true )
		)
	);
}

function assert_true( $condition, $label ) {
	assert_same( true, (bool) $condition, $label );
}

function assert_contains( $needle, $haystack, $label ) {
	global $passed, $failed;
	if ( false !== strpos( $haystack, $needle ) ) {
		++$passed;
		return;
	}
	++$failed;
	fwrite( STDERR, sprintf( "FAIL: %s\n  Missing substring: %s\n", $label, $needle ) );
}

// 1. Parse fixture XML.
$fixture_path = __DIR__ . '/fixture-results.xml';
$data         = IOFXMLResults_Parser::parse_file( $fixture_path );

assert_true( ! is_wp_error( $data ), 'Fixture parses without WP_Error' );
if ( is_wp_error( $data ) ) {
	fwrite( STDERR, 'Parse error: ' . $data->get_error_message() . "\n" );
	exit( 1 );
}
assert_same( 'Test Forest (Nov 2026)', $data['event_name'], 'Event name parsed' );
assert_same( '2026-11-22', $data['event_date'], 'Event date parsed' );
assert_same( 3, count( $data['classes'] ), 'Three classes parsed' );

// 2. Verify 01_White splits, rankings, additional punch, and Ideal time.
$white = $data['classes'][0];
assert_same( '01_White', $white['name'], '01_White name' );
assert_same( 2600, $white['length_meters'], '01_White length' );
assert_same( 10, $white['number_of_controls'], '01_White control count' );
assert_same( 2310, $white['ideal_total'], '01_White ideal time equals 38:30 (2310s)' );
assert_same( 84, $white['ideal_finish_leg'], '01_White ideal finish leg equals 1:24 (84s) from Runner Beta' );

$alpha = $white['runners'][0];
$beta  = $white['runners'][1];
assert_same( 'Runner Alpha', $alpha['name'], 'Runner Alpha full name' );
assert_same( 'Club North', $alpha['club'], 'Runner Alpha club' );
assert_same( 175, $alpha['legs'][0]['leg'], 'Alpha leg 1 = 175s' );
assert_same( 79, $alpha['legs'][1]['leg'], 'Alpha leg 2 = 254 - 175 = 79s' );
assert_same( 307, $alpha['legs'][6]['leg'], 'Alpha leg 7 = 1439 - 1132 = 307s' );
assert_same( 2, $alpha['legs'][6]['leg_rank'], 'Alpha leg 7 rank = 2 (Beta was 282s)' );
assert_same( 25, $alpha['legs'][6]['leg_behind'], 'Alpha leg 7 behind = +25s' );
assert_same( 244, $alpha['finish_leg'], 'Alpha finish leg = 2495 - 2251 = 244s' );
assert_same( 2, $alpha['finish_leg_rank'], 'Alpha finish leg rank = 2' );
assert_same( 1, count( $alpha['additional_splits'] ), 'Alpha has 1 additional split' );
assert_same( '36', $alpha['additional_splits'][0]['code'], 'Alpha additional split code = 36' );
assert_same( 1441, $alpha['additional_splits'][0]['time'], 'Alpha additional split time = 1441s' );
assert_same( 84, $beta['finish_leg'], 'Beta finish leg = 3997 - 3913 = 84s' );
assert_same( 1, $beta['finish_leg_rank'], 'Beta finish leg rank = 1' );

// 3. Verify 02_Yellow tie-breaking on control 1 (both 155s) and >10 controls.
$yellow = $data['classes'][1];
assert_same( 11, count( $yellow['controls'] ), '02_Yellow has 11 controls' );
assert_same( 1, $yellow['runners'][0]['legs'][0]['cum_rank'], 'Gamma leg 1 tie rank = 1' );
assert_same( 1, $yellow['runners'][1]['legs'][0]['cum_rank'], 'Delta leg 1 tie rank = 1' );
assert_same( 0, $yellow['runners'][1]['legs'][0]['cum_behind'], 'Delta leg 1 tie behind = 0' );

// 4. Verify 03_Orange MP and DNF handling.
$orange = $data['classes'][2];
$zeta   = $orange['runners'][1];
$eta    = $orange['runners'][2];
assert_same( 'MissingPunch', $zeta['status'], 'Zeta status is MissingPunch' );
assert_same( 3929, $zeta['finish_cum'], 'Zeta MP elapsed time = 65:29 (3929s)' );
assert_same( null, $zeta['finish_leg'], 'Zeta MP has null finish_leg after missing controls' );
assert_same( null, $zeta['legs'][3]['cum'], 'Zeta control 4 missing cum is null' );
assert_same( 'DidNotFinish', $eta['status'], 'Eta status is DidNotFinish' );
assert_same( null, $eta['finish_cum'], 'Eta DNF without FinishTime has null finish_cum' );

// 5. Verify rendered HTML.
$html = IOFXMLResults_Renderer::render( $data );
assert_contains( '<th class="pl">', str_replace( '<th class="pos">', '<th class="pl">', $html ), 'Dummy sanity check' );
assert_contains( '<th class="pos">Pl</th>', $html, 'Results table has Pl header' );
assert_contains( '<th class="name">Name</th>', $html, 'Results table has Name header' );
assert_contains( '<th class="club">Club</th>', $html, 'Results table has Club header' );
assert_contains( '<th class="time">Time</th>', $html, 'Results table has Time header' );
assert_contains( '<th class="loss">Behind</th>', $html, 'Results table has Behind header' );
assert_contains( '<th class="card">Card</th>', $html, 'Results table has Card header' );
assert_contains( '2.8 km (11 Controls)', $html, '02_Yellow 2750m rounds to 2.8 km' );
assert_contains( '3.9 km (10 Controls)', $html, '03_Orange 3925m rounds to 3.9 km' );
assert_contains( '<td class="time">104:00</td>', $html, 'Time > 60 min formats as 104:00' );
assert_contains( '<td class="time">MP</td>', $html, 'MissingPunch renders as MP' );
assert_contains( '<td class="time">DNF</td>', $html, 'DidNotFinish renders as DNF' );
assert_contains( '<td class="c_ct">*36</td>', $html, 'Additional punch renders as *36' );
assert_contains( '<td class="c_tt iofxmlresults-cum-cell">-:&#8211;</td>', $html, 'Missing split renders as -:–' );
assert_contains( '<tr class="rr2a iofxmlresults-cum-row">', $html, 'Continuation cum row has iofxmlresults-cum-row class' );
assert_contains( '38:30', $html, '01_White Ideal time 38:30 rendered' );
assert_same( 3, substr_count( $html, 'class="iofxmlresults-toggle-cum"' ), 'One toggle button per course splits table (3)' );

// 6. Verify show_results=false and show_splits=false toggles.
$splits_only = IOFXMLResults_Renderer::render( $data, array( 'show_results' => false, 'show_splits' => true ) );
assert_true( false === strpos( $splits_only, 'iofxmlresults-summary-table' ), 'show_results=false omits summary tables' );
assert_contains( 'iofxmlresults-splits-table', $splits_only, 'show_results=false keeps splits tables' );

$results_only = IOFXMLResults_Renderer::render( $data, array( 'show_results' => true, 'show_splits' => false ) );
assert_contains( 'iofxmlresults-summary-table', $results_only, 'show_splits=false keeps summary tables' );
assert_true( false === strpos( $results_only, 'iofxmlresults-splits-table' ), 'show_splits=false omits splits tables' );

// 7. Verify invalid XML, XMLNS enforcement, and CourseData-only behavior.
$bad_xml = IOFXMLResults_Parser::parse_xml_string( '<not-valid' );
assert_true( is_wp_error( $bad_xml ), 'Malformed XML returns WP_Error' );
assert_same( 'iofxmlresults_invalid_xml', $bad_xml->get_error_code(), 'Malformed XML error code' );

$missing_ns = IOFXMLResults_Parser::parse_xml_string( '<ResultList><Event><Name>No NS</Name></Event></ResultList>' );
assert_true( is_wp_error( $missing_ns ), 'ResultList without IOF 3.0 XMLNS returns WP_Error' );
assert_same( 'iofxmlresults_invalid_xmlns', $missing_ns->get_error_code(), 'Missing XMLNS error code' );

$wrong_ns = IOFXMLResults_Parser::parse_xml_string( '<ResultList xmlns="http://example.com/other"></ResultList>' );
assert_true( is_wp_error( $wrong_ns ), 'ResultList with wrong XMLNS returns WP_Error' );
assert_same( 'iofxmlresults_invalid_xmlns', $wrong_ns->get_error_code(), 'Wrong XMLNS error code' );

$wrong_root = IOFXMLResults_Parser::parse_xml_string( '<OtherRoot xmlns="http://www.orienteering.org/datastandard/3.0"></OtherRoot>' );
assert_true( is_wp_error( $wrong_root ), 'Unsupported root returns WP_Error' );
assert_same( 'iofxmlresults_unsupported_root', $wrong_root->get_error_code(), 'Unsupported root error code' );

echo sprintf( "Original v1.1.0 assertions: %d passed, %d failed.\n", $passed, $failed );
require_once __DIR__ . '/test-checkpoint-baseline.php';
check_fixed_order_standings( $html );
check_score_fixture();
check_radio_fixture();
echo sprintf( "Checkpoint 1 baseline: %d passed, %d failed.\n", $passed, $failed );

require_once __DIR__ . '/test-parser-observations.php';
check_parser_observations( $data );
check_parser_scores();
check_parser_cache( $data );

require_once __DIR__ . '/test-leg-rankings.php';
check_fixed_leg_rankings();
check_score_leg_rankings();
check_radio_leg_rankings();
check_uncertain_leg_rankings();
check_in_progress_finish();

require_once __DIR__ . '/test-publication.php';
check_radio_publication();
require_once __DIR__ . '/test-course-diagrams.php';
check_course_diagrams();
require_once __DIR__ . '/test-radio-routes.php';
check_radio_routes();

$course_only_xml = '<CourseData xmlns="http://www.orienteering.org/datastandard/3.0"><RaceCourseData><Course><Name>TestCourse</Name><Length>1500</Length><CourseControl type="Control"><Control>31</Control></CourseControl><CourseControl type="Control"><Control>32</Control></CourseControl><CourseControl type="Finish"><Control>F</Control></CourseControl></Course></RaceCourseData></CourseData>';
$course_only     = IOFXMLResults_Parser::parse_xml_strings( array( $course_only_xml ) );
assert_true( is_wp_error( $course_only ), 'CourseData alone does not compute results' );
assert_same( 'iofxmlresults_missing_result_list', $course_only->get_error_code(), 'CourseData alone returns missing_result_list' );

// 8. Verify CourseData + ResultList in either order aligns splits and flags non-course punches as additional.
$result_with_extra_xml = '<ResultList xmlns="http://www.orienteering.org/datastandard/3.0"><Event><Name>CourseData Test</Name><StartTime><Date>2026-12-08</Date></StartTime></Event><ClassResult><Class><Name>TestCourse</Name></Class><PersonResult><Person><Name><Given>Runner</Given><Family>One</Family></Name></Person><Result><Time>600</Time><TimeBehind>0</TimeBehind><Position>1</Position><Status>OK</Status><SplitTime><ControlCode>31</ControlCode><Time>200</Time></SplitTime><SplitTime><ControlCode>99</ControlCode><Time>300</Time></SplitTime><SplitTime><ControlCode>32</ControlCode><Time>450</Time></SplitTime><ControlCard>1000010</ControlCard></Result></PersonResult><PersonResult><Person><Name><Given>Runner</Given><Family>Two</Family></Name></Person><Result><Time>700</Time><TimeBehind>100</TimeBehind><Position>2</Position><Status>OK</Status><SplitTime><ControlCode>32</ControlCode><Time>500</Time></SplitTime><ControlCard>1000011</ControlCard></Result></PersonResult></ClassResult></ResultList>';

$order_a = IOFXMLResults_Parser::parse_xml_strings( array( $course_only_xml, $result_with_extra_xml ) );
$order_b = IOFXMLResults_Parser::parse_xml_strings( array( $result_with_extra_xml, $course_only_xml ) );
assert_true( ! is_wp_error( $order_a ) && ! is_wp_error( $order_b ), 'CourseData + ResultList parse in any order' );
assert_same( $order_a, $order_b, 'Order of CourseData and ResultList produces identical output' );

$tc = $order_a['classes'][0];
assert_same( 1500, $tc['length_meters'], 'Length inherited from CourseData when omitted in ResultList' );
assert_same( 2, $tc['number_of_controls'], 'Control count comes from CourseData (2)' );
assert_same( 1, count( $tc['runners'][0]['additional_splits'] ), 'Non-course punch 99 moved to additional_splits' );
assert_same( '99', $tc['runners'][0]['additional_splits'][0]['code'], 'Additional split code is 99' );
assert_same( null, $tc['runners'][1]['legs'][0]['cum'], 'Runner Two skipped control 31 aligned as missing' );
assert_same( 500, $tc['runners'][1]['legs'][1]['cum'], 'Runner Two control 32 aligned to column 2' );

$with_add    = IOFXMLResults_Renderer::render( $order_a, array( 'show_additional' => true ) );
$without_add = IOFXMLResults_Renderer::render( $order_a, array( 'show_additional' => false ) );
assert_contains( '*99', $with_add, 'show_additional=true displays *99' );
assert_true( false === strpos( $without_add, '*99' ), 'show_additional=false skips *99' );

// 9. Verify fixture-coursedata.xml + fixture-results.xml via parse_files() in both orders.
$course_fixture_path = __DIR__ . '/fixture-coursedata.xml';
$files_course_only   = IOFXMLResults_Parser::parse_files( array( $course_fixture_path ) );
assert_true( is_wp_error( $files_course_only ), 'parse_files with only fixture-coursedata.xml returns WP_Error' );
assert_same( 'iofxmlresults_missing_result_list', $files_course_only->get_error_code(), 'parse_files with only CourseData returns missing_result_list' );

$files_cd_first = IOFXMLResults_Parser::parse_files( array( $course_fixture_path, $fixture_path ) );
$files_rl_first = IOFXMLResults_Parser::parse_files( array( $fixture_path, $course_fixture_path ) );
assert_true( ! is_wp_error( $files_cd_first ) && ! is_wp_error( $files_rl_first ), 'parse_files with both fixtures succeeds in any order' );
assert_same( $files_cd_first, $files_rl_first, 'parse_files produces identical output regardless of file order' );
assert_same( 2310, $files_cd_first['classes'][0]['ideal_total'], '01_White ideal time preserved with CourseData fixture' );
assert_same( 242, $files_cd_first['classes'][0]['controls'][0]['leg_length'], '01_White leg_length from CourseData fixture populated' );

// 10. Verify a punch on another course's control (85 from 02_Yellow) by a 01_White participant is NOT added to 01_White's splits table.
$white_extra_other_course_xml = '<ResultList xmlns="http://www.orienteering.org/datastandard/3.0"><Event><Name>Extra Other Course Control</Name><StartTime><Date>2026-12-09</Date></StartTime></Event><ClassResult><Class><Name>01_White</Name></Class><PersonResult><Person><Name><Given>Runner</Given><Family>Stray</Family></Name></Person><Result><Time>2500</Time><TimeBehind>0</TimeBehind><Position>1</Position><Status>OK</Status><SplitTime><ControlCode>54</ControlCode><Time>175</Time></SplitTime><SplitTime><ControlCode>72</ControlCode><Time>254</Time></SplitTime><SplitTime><ControlCode>85</ControlCode><Time>350</Time></SplitTime><SplitTime><ControlCode>31</ControlCode><Time>506</Time></SplitTime><SplitTime><ControlCode>35</ControlCode><Time>743</Time></SplitTime><SplitTime><ControlCode>40</ControlCode><Time>970</Time></SplitTime><SplitTime><ControlCode>76</ControlCode><Time>1132</Time></SplitTime><SplitTime><ControlCode>36</ControlCode><Time>1439</Time></SplitTime><SplitTime><ControlCode>37</ControlCode><Time>1859</Time></SplitTime><SplitTime><ControlCode>41</ControlCode><Time>2120</Time></SplitTime><SplitTime><ControlCode>50</ControlCode><Time>2251</Time></SplitTime><ControlCard>1000099</ControlCard></Result></PersonResult></ClassResult></ResultList>';
$other_course_parsed          = IOFXMLResults_Parser::parse_xml_strings( array( file_get_contents( $course_fixture_path ), $white_extra_other_course_xml ) );
assert_true( ! is_wp_error( $other_course_parsed ), '01_White with stray 02_Yellow control 85 parses cleanly' );

$stray_white = $other_course_parsed['classes'][0];
assert_same( 10, $stray_white['number_of_controls'], '01_White still has 10 controls (85 not added to course)' );
assert_same( 10, count( $stray_white['controls'] ), '01_White controls list still has 10 entries' );
assert_same( array(), array_values( array_filter( $stray_white['controls'], function ( $c ) { return '85' === $c['code']; } ) ), 'Control 85 is not in 01_White controls' );
assert_same( 1, count( $stray_white['runners'][0]['additional_splits'] ), 'Control 85 moved to additional_splits' );
assert_same( '85', $stray_white['runners'][0]['additional_splits'][0]['code'], 'Additional split is 85' );

$stray_html_no_add = IOFXMLResults_Renderer::render( $other_course_parsed, array( 'show_additional' => false ) );
assert_contains( '2.6 km 10 C', $stray_html_no_add, 'Splits table header shows 10 C for 01_White' );
assert_true( false === strpos( $stray_html_no_add, '(85)' ), 'Control 85 is not added as a column in 01_White splits table' );
assert_true( false === strpos( $stray_html_no_add, '*85' ), 'Control 85 is omitted when show_additional=false' );

// 11. Verify Score-O fixtures: randomOrder, Score/Penalty, Punches in order, and leg place across identical legs.
$score_cd_path = __DIR__ . '/fixture-score-coursedata.xml';
$score_rl_path = __DIR__ . '/fixture-score-results.xml';
$score_parsed  = IOFXMLResults_Parser::parse_files( array( $score_cd_path, $score_rl_path ) );
assert_true( ! is_wp_error( $score_parsed ), 'Score-O fixtures parse without WP_Error' );

$score_class = $score_parsed['classes'][0];
assert_true( $score_class['is_score'], 'Score-2Hr detected as Score-O class' );
assert_same( 7, $score_class['number_of_controls'], 'Score-2Hr has 7 controls' );

$sierra  = $score_class['runners'][0];
$tango   = $score_class['runners'][1];
$uniform = $score_class['runners'][2];

assert_same( 29, $sierra['score'], 'Sierra score = 29' );
assert_same( 0, $sierra['penalty'], 'Sierra penalty = 0' );
assert_same( 29, $sierra['points'], 'Sierra net points = 29' );
assert_same( array( '56', '47', '46', '903' ), $sierra['punches'], 'Sierra punches preserved in punched order' );
assert_same( 26, $tango['score'], 'Tango score = 26' );
assert_same( 4, $tango['penalty'], 'Tango penalty = 4' );
assert_same( 22, $tango['points'], 'Tango net points = 26 - 4 = 22' );
assert_same( 1, count( $tango['additional_splits'] ), 'Tango has 1 additional split' );

// Start -> 56: Sierra = 80s (1/2), Tango = 120s (2/2).
assert_same( 'Start', $sierra['score_legs'][0]['from'], 'Sierra leg 0 from Start' );
assert_same( '56', $sierra['score_legs'][0]['to'], 'Sierra leg 0 to 56' );
assert_same( 80, $sierra['score_legs'][0]['leg'], 'Sierra Start->56 leg = 80s' );
assert_same( 1, $sierra['score_legs'][0]['leg_rank'], 'Sierra Start->56 leg rank = 1' );
assert_same( 2, $sierra['score_legs'][0]['leg_count'], 'Sierra Start->56 leg count = 2' );
assert_same( 2, $tango['score_legs'][0]['leg_rank'], 'Tango Start->56 leg rank = 2' );

// 56 -> 47: Sierra = 240s, Tango = 240s (tie 1/2).
assert_same( 1, $sierra['score_legs'][1]['leg_rank'], 'Sierra 56->47 tie rank = 1' );
assert_same( 1, $tango['score_legs'][1]['leg_rank'], 'Tango 56->47 tie rank = 1' );

// 66 -> 36: Tango = 200s (1/2), Uniform = 250s (2/2).
assert_same( 1, $tango['score_legs'][3]['leg_rank'], 'Tango 66->36 leg rank = 1' );
assert_same( 2, $tango['score_legs'][3]['leg_count'], 'Tango 66->36 leg count = 2' );
assert_same( 2, $uniform['score_legs'][1]['leg_rank'], 'Uniform 66->36 leg rank = 2' );

// Unique leg 903 -> Finish: only Sierra ran it, so leg_rank is null and leg_count is 1.
assert_same( 'Finish', $sierra['score_legs'][4]['to'], 'Sierra last leg goes to Finish' );
assert_same( 140, $sierra['score_legs'][4]['leg'], 'Sierra 903->Finish leg = 140s' );
assert_same( null, $sierra['score_legs'][4]['leg_rank'], 'Unique leg has null leg_rank' );
assert_same( 1, $sierra['score_legs'][4]['leg_count'], 'Unique leg has leg_count = 1' );

// 12. Verify Score-O rendering uses Score-O table + Tap for splits pane, and NOT fixed-order table.
$score_html = IOFXMLResults_Renderer::render( $score_parsed );
assert_contains( 'iofxmlresults-score-table', $score_html, 'Score-O renders iofxmlresults-score-table' );
assert_true( false === strpos( $score_html, 'iofxmlresults-splits-table' ), 'Score-O does NOT render fixed-order splits table' );
assert_true( false === strpos( $score_html, 'iofxmlresults-summary-table' ), 'Score-O does NOT render fixed-order summary table' );
assert_contains( '<th class="points">Points</th>', $score_html, 'Score-O table has Points header' );
assert_true( strpos( $score_html, '<th class="pos">Pl</th>' ) < strpos( $score_html, '<th class="name">Name</th>' ), 'Pl header precedes Name header' );
assert_true( strpos( $score_html, '<th class="name">Name</th>' ) < strpos( $score_html, '<th class="points">Points</th>' ), 'Points header immediately follows Name header' );
assert_true( strpos( $score_html, '<td class="name">Runner Sierra</td>' ) < strpos( $score_html, '<td class="points">29</td>' ), 'Points cell follows Name cell' );
assert_contains( '<td class="points">22</td>', $score_html, 'Tango net points 22 rendered' );
assert_contains( '<th class="score">Score</th>', $score_html, 'Score-O table has Score header' );
assert_contains( '<th class="penalty">Penalty</th>', $score_html, 'Score-O table has Penalty header' );
assert_contains( '<td class="penalty"></td>', $score_html, 'Zero penalty renders as empty string' );
assert_contains( '<td class="penalty">4</td>', $score_html, 'Non-zero penalty renders its value' );
assert_contains( '<th class="splits-action">Splits</th>', $score_html, 'Score-O table has Splits header' );
assert_contains( '<th class="punches">Punches</th>', $score_html, 'Score-O table has Punches header' );
assert_contains( 'title="Show leg splits and leg places for Runner Sierra"', $score_html, 'Tap for splits button has hover title' );
assert_contains( 'alt="Show leg splits and leg places for Runner Sierra"', $score_html, 'Tap for splits button has alt attribute' );
assert_contains( '56, 47, 46, 903', $score_html, 'Sierra punches listed in order' );
assert_contains( 'Tap here', $score_html, 'Tap here button rendered' );
assert_contains( 'Start → 56', $score_html, 'Splits pane lists Start -> 56 leg' );
assert_contains( '1 / 2', $score_html, 'Splits pane shows leg place 1 / 2' );
assert_contains( 'Additional punches: *39 (15:00)', $score_html, 'Splits pane shows additional punch' );

// Fixed-order HTML must NOT use Score-O format.
assert_true( false === strpos( $html, 'iofxmlresults-score-table' ), 'Fixed-order event does NOT render Score-O table' );
assert_true( false === strpos( $html, 'Tap here' ), 'Fixed-order event does NOT render Tap here' );

// 13. Verify Score-O event with randomOrder="true" on <Course> and NO <Score> element in ResultList.
$no_score_cd = '<CourseData xmlns="http://www.orienteering.org/datastandard/3.0"><RaceCourseData><Course randomOrder="true"><Name>ScoreNoPts</Name><CourseControl type="Control"><Control>31</Control></CourseControl><CourseControl type="Control"><Control>32</Control></CourseControl></Course></RaceCourseData></CourseData>';
$no_score_rl = '<ResultList xmlns="http://www.orienteering.org/datastandard/3.0"><Event><Name>No Score Event</Name></Event><ClassResult><Class><Name>ScoreNoPts</Name></Class><PersonResult><Person><Name><Given>A</Given><Family>B</Family></Name></Person><Result><Time>300</Time><Position>1</Position><Status>OK</Status><SplitTime><ControlCode>32</ControlCode><Time>100</Time></SplitTime><SplitTime><ControlCode>31</ControlCode><Time>220</Time></SplitTime></Result></PersonResult></ClassResult></ResultList>';
$no_score_parsed = IOFXMLResults_Parser::parse_xml_strings( array( $no_score_cd, $no_score_rl ) );
assert_true( ! is_wp_error( $no_score_parsed ), 'Score-O without <Score> parses cleanly' );
assert_true( $no_score_parsed['classes'][0]['is_score'], 'randomOrder=true on <Course> triggers Score-O even without <Score>' );
$no_score_html = IOFXMLResults_Renderer::render( $no_score_parsed );
assert_contains( 'iofxmlresults-score-table', $no_score_html, 'Score-O without <Score> uses Score-O table' );
assert_true( false === strpos( $no_score_html, '<th class="score">' ), 'Score column omitted when no <Score> elements exist' );
assert_same( null, $no_score_parsed['classes'][0]['course_map'], 'CourseData without coordinates does not compute course_map' );
assert_same( array(), $no_score_parsed['classes'][0]['runners'][0]['route_points'], 'CourseData without coordinates does not compute route_points' );
assert_true( false === strpos( $no_score_html, '<svg' ), 'CourseData without coordinates does not render SVG' );

// 14. Verify Score-O SVG route map and True North arrow when coordinates are present.
assert_true( ! empty( $score_class['course_map'] ), 'Score-O with geo coordinates computes course_map' );
assert_true( count( $sierra['route_points'] ) >= 2, 'Sierra has route_points computed from geo coordinates' );
assert_contains( 'class="iofxmlresults-score-route-svg"', $score_html, 'Score-O renders route SVG container' );
assert_contains( 'class="iofxmlresults-route-svg"', $score_html, 'Score-O renders SVG element' );
assert_contains( 'class="iofxmlresults-north-arrow"', $score_html, 'Score-O SVG includes True North arrow' );
assert_contains( '<title>True North</title>', $score_html, 'True North arrow has accessible title' );
assert_contains( '>N</text>', $score_html, 'True North arrow includes N label' );
assert_contains( '<polyline points="', $score_html, 'Score-O SVG includes route polyline' );
assert_contains( '<polygon points="', $score_html, 'Score-O SVG includes Start triangle' );
assert_true( false === strpos( $score_html, '#c5cfd9' ), 'Score-O SVG omits unvisited grey circles' );
assert_true( strpos( $score_html, 'iofxmlresults-score-splits-table' ) < strpos( $score_html, 'iofxmlresults-score-route-svg' ), 'SVG is rendered after/to the right of splits table' );

// 15. Verify Score-O class/course name mismatch fallback (e.g. Score-2Hr+Knight -> Score-2Hr).
$mismatch_rl = str_replace( '<Name>Score-2Hr</Name>', '<Name>Score-2Hr+Knight</Name>', file_get_contents( $score_rl_path ) );
$mismatch_parsed = IOFXMLResults_Parser::parse_xml_strings( array( file_get_contents( $score_cd_path ), $mismatch_rl ) );
assert_true( ! is_wp_error( $mismatch_parsed ), 'Score-O with +Knight suffix parses cleanly' );
assert_true( ! empty( $mismatch_parsed['classes'][0]['course_map'] ), 'Mismatched Score-O class resolves course_map from CourseData' );
assert_true( count( $mismatch_parsed['classes'][0]['runners'][0]['route_points'] ) >= 2, 'Mismatched Score-O class computes route_points' );
$mismatch_html = IOFXMLResults_Renderer::render( $mismatch_parsed );
assert_contains( 'class="iofxmlresults-route-svg"', $mismatch_html, 'Mismatched Score-O class renders SVG' );
assert_contains( 'class="iofxmlresults-north-arrow"', $mismatch_html, 'Mismatched Score-O class renders True North arrow' );

// 16. Verify compact North arrow does not overlap top-right controls or labels.
assert_contains( 'transform="translate(527, 10)"', $score_html, 'North arrow is positioned in compact right gutter' );
preg_match_all( '/<circle cx="([0-9.]+)"/', $score_html, $cx_matches );
assert_true( ! empty( $cx_matches[1] ), 'Score-O SVG contains projected control circles' );
$max_cx = max( array_map( 'floatval', $cx_matches[1] ) );
assert_true( $max_cx <= 496.0, 'All projected control circles stay left of compact North arrow gutter (cx <= 496)' );

echo sprintf( "Tests finished: %d passed, %d failed.\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
