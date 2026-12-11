<?php
/** Synthetic IOF files used by the PHP and WordPress Sprint checks. */

function radio_fixture_course( $beacon_label = 'B', $spectator = true, $coordinates = true ) {
	$definitions = array( '10' => 'Start', '31' => 'Fox-1', '32' => 'Fox-2', '51' => 'Fox-1F', '52' => 'Fox-2F', '70' => 'Spectator', '99' => $beacon_label, '100' => 'Finish' );
	$xml = '<CourseData xmlns="http://www.orienteering.org/datastandard/3.0" iofVersion="3.0"><Event><Name>Radio fixture</Name></Event><RaceCourseData>';
	$i = 0;
	foreach ( $definitions as $code => $label ) {
		$position = $coordinates && '32' !== (string) $code ? sprintf( '<Position lat="%.4f" lng="%.4f"/>', 36 + $i * .001, -78 - ( $i % 3 ) * .002 ) : '';
		$xml .= '<Control><Id>' . $code . '</Id><Name>' . $label . '</Name>' . $position . '</Control>';
		++$i;
	}
	$xml .= '<Course><Id>c1</Id><Name>Training</Name><CourseControl type="Start"><Control>10</Control></CourseControl>';
	$visits = $spectator ? array( '31', '32', '70', '51', '52', '99' ) : array( '31', '32', '51', '52', '99' );
	foreach ( $visits as $code ) {
		$xml .= '<CourseControl type="Control"' . ( in_array( $code, array( '70', '99' ), true ) ? '' : ' randomOrder="true"' ) . '><Control>' . $code . '</Control></CourseControl>';
	}
	$xml .= '<CourseControl type="Finish"><Control>100</Control></CourseControl></Course>';
	return $xml . '<ClassCourseAssignment><ClassId>m</ClassId><ClassName>Medium</ClassName><CourseName>Training</CourseName></ClassCourseAssignment></RaceCourseData></CourseData>';
}

function radio_fixture_results( array $runners, $creator = 'Radio-Oracle Desktop' ) {
	$xml = '<ResultList xmlns="http://www.orienteering.org/datastandard/3.0" iofVersion="3.0" creator="' . $creator .
		'"><Event><Name>Radio fixture</Name></Event><ClassResult><Class><Id>m</Id><Name>Medium</Name></Class>';
	foreach ( $runners as $name => list( $status, $runtime, $splits ) ) {
		$xml .= '<PersonResult><Person><Name><Family>' . $name . '</Family></Name></Person><Result><Status>' . $status . '</Status><Time>' . $runtime . '</Time>';
		foreach ( $splits as $split ) {
			list( $code, $time ) = $split;
			$xml .= '<SplitTime' . ( isset( $split[2] ) ? ' status="' . $split[2] . '"' : '' ) . '><ControlCode>' . $code . '</ControlCode>';
			$xml .= ( null === $time ? '' : '<Time>' . $time . '</Time>' ) . '</SplitTime>';
		}
		$xml .= '</Result></PersonResult>';
	}
	return $xml . '</ClassResult></ResultList>';
}

/** Cross both Sprint loops and revisit the early fast fox after the spectator. */
function radio_crossed_loops() {
	return array(
		'Crossed loops' => array( 'OK', 130, array( array( '52', 10, 'Additional' ), array( '70', 30 ), array( '31', 48, 'Additional' ), array( '52', 85 ), array( '99', 120 ) ) ),
	);
}
