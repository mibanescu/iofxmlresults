<?php
/**
 * IOF XML 3.0 ResultList and CourseData parser.
 *
 * @package IOFXMLResults
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Parser {

	// The cache includes calculated ranks as well as parsed source records.
	const DATA_FORMAT = 9;
	const IOF_XMLNS = 'http://www.orienteering.org/datastandard/3.0';

	/**
	 * Parse an IOF XML 3.0 ResultList file from a local filesystem path.
	 *
	 * @param string $file_path Absolute path to XML file.
	 * @param array $course_orders Course order by zero-based ClassResult index. Use 'any' for competitor-selected order.
	 * @return array|WP_Error Structured event/class/runner/split data or WP_Error.
	 */
	public static function parse_file( $file_path, array $course_orders = array() ) {
		$xml_content = self::read_file( $file_path );
		return is_wp_error( $xml_content ) ? $xml_content : self::parse_xml_string( $xml_content, $course_orders );
	}

	/** Use the same snapshot for the content hash and the parser after an upload is corrected. */
	public static function read_file( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return new WP_Error( 'iofxmlresults_file_not_found', __( 'XML file could not be read from disk.', 'iofxmlresults' ) );
		}

		$xml_content = file_get_contents( $file_path );
		if ( false === $xml_content || '' === trim( $xml_content ) ) {
			return new WP_Error( 'iofxmlresults_empty_file', __( 'XML file is empty.', 'iofxmlresults' ) );
		}

		return $xml_content;
	}

	/**
	 * Parse one or more IOF XML 3.0 files (ResultList and optional CourseData) in any order.
	 *
	 * Results are only computed when a ResultList XML file is present.
	 *
	 * @param array $file_paths List of local filesystem paths.
	 * @return array|WP_Error Structured event/class/runner/split data or WP_Error.
	 */
	public static function parse_files( array $file_paths, array $course_orders = array() ) {
		$xml_strings = array();

		foreach ( $file_paths as $file_path ) {
			$file_path = trim( (string) $file_path );
			if ( '' === $file_path ) {
				continue;
			}
			$content = self::read_file( $file_path );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
			$xml_strings[] = $content;
		}

		return self::parse_xml_strings( $xml_strings, $course_orders );
	}

	/**
	 * Parse a single IOF XML 3.0 ResultList XML string.
	 *
	 * @param string $xml_content Raw XML string.
	 * @return array|WP_Error
	 */
	public static function parse_xml_string( $xml_content, array $course_orders = array() ) {
		return self::parse_xml_strings( array( $xml_content ), $course_orders );
	}

	/**
	 * Parse one or more IOF XML 3.0 XML strings (ResultList and optional CourseData) in any order.
	 *
	 * @param array $xml_strings List of raw XML strings.
	 * @return array|WP_Error
	 */
	public static function parse_xml_strings( array $xml_strings, array $course_orders = array() ) {
		$result_list_xml = null;
		$course_data_xml = null;
		$result_hash = '';

		foreach ( $xml_strings as $xml_content ) {
			$xml = self::load_and_validate_xml( $xml_content );
			if ( is_wp_error( $xml ) ) {
				return $xml;
			}

			$root_name = $xml->getName();
			if ( 'ResultList' === $root_name && null === $result_list_xml ) {
				$result_list_xml = $xml;
				$result_hash = hash( 'sha256', $xml_content );
			} elseif ( 'CourseData' === $root_name && null === $course_data_xml ) {
				$course_data_xml = $xml;
			} elseif ( 'ResultList' === $root_name || 'CourseData' === $root_name ) {
				return new WP_Error( 'iofxmlresults_duplicate_source', __( 'Select one ResultList and, optionally, one CourseData XML file.', 'iofxmlresults' ) );
			} else {
				return new WP_Error(
					'iofxmlresults_unsupported_root',
					sprintf(
						/* translators: %s: XML root element name */
						__( 'Expected IOF XML 3.0 ResultList or CourseData root element, found <%s>.', 'iofxmlresults' ),
						$root_name
					)
				);
			}
		}

		if ( null === $result_list_xml ) {
			return new WP_Error(
				'iofxmlresults_missing_result_list',
				__( 'A ResultList XML file is required before results can be computed.', 'iofxmlresults' )
			);
		}

		$courses_by_name = array();
		if ( null !== $course_data_xml ) {
			$courses_by_name = self::parse_course_data_element( $course_data_xml );
		}

		return self::parse_result_list_element( $result_list_xml, $courses_by_name, $course_orders ) + array( 'xml_hash' => $result_hash );
	}

	/**
	 * Load an XML string and enforce the IOF XML 3.0 namespace.
	 *
	 * @param string $xml_content Raw XML string.
	 * @return SimpleXMLElement|WP_Error
	 */
	private static function load_and_validate_xml( $xml_content ) {
		$prev_use_errors = libxml_use_internal_errors( true );
		$xml             = simplexml_load_string( $xml_content, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );

		if ( false === $xml ) {
			$errors = libxml_get_errors();
			libxml_clear_errors();
			libxml_use_internal_errors( $prev_use_errors );
			$msg = ! empty( $errors ) ? trim( $errors[0]->message ) : __( 'Invalid XML.', 'iofxmlresults' );
			return new WP_Error( 'iofxmlresults_invalid_xml', $msg );
		}

		libxml_clear_errors();
		libxml_use_internal_errors( $prev_use_errors );

		if ( ! $xml->xpath( 'self::*[namespace-uri()="' . self::IOF_XMLNS . '"]' ) ) {
			return new WP_Error(
				'iofxmlresults_invalid_xmlns',
				sprintf(
					/* translators: %s: expected XML namespace URI */
					__( 'XML file must use the IOF 3.0 namespace (%s).', 'iofxmlresults' ),
					self::IOF_XMLNS
				)
			);
		}

		return $xml;
	}

	/**
	 * Parse a CourseData root element into a map of courses keyed by course name.
	 *
	 * @param SimpleXMLElement $xml CourseData XML element.
	 * @return array
	 */
	private static function parse_course_data_element( SimpleXMLElement $xml ) {
		$ns      = $xml->children( self::IOF_XMLNS );
		$courses = array();
		$seen    = array();

		if ( ! isset( $ns->RaceCourseData ) ) {
			return $courses;
		}

		foreach ( $ns->RaceCourseData as $race_course_data ) {
			$rcd_ns         = $race_course_data->children( self::IOF_XMLNS );
			$control_coords = self::parse_race_control_coords( $rcd_ns, $true_north );

			foreach ( $rcd_ns->Course as $course ) {
				$c_ns        = $course->children( self::IOF_XMLNS );
				$course_name = isset( $c_ns->Name ) ? trim( (string) $c_ns->Name ) : '';
				if ( '' === $course_name || isset( $seen[ $course_name ] ) ) {
					unset( $courses[ $course_name ] );
					continue;
				}
				$seen[ $course_name ] = true;

				$length_meters = isset( $c_ns->Length ) ? (int) $c_ns->Length : 0;
				$course_attrs  = $course->attributes();
				$random_order  = isset( $course_attrs['randomOrder'] ) && in_array( strtolower( (string) $course_attrs['randomOrder'] ), array( 'true', '1' ), true );
				$controls      = array();
				$finish_leg    = null;
				$start_code    = null;
				$finish_code   = null;
				$ctrl_num      = 0;

				foreach ( $c_ns->CourseControl as $course_control ) {
					$cc_attrs = $course_control->attributes();
					$type     = isset( $cc_attrs['type'] ) ? (string) $cc_attrs['type'] : 'Control';
					if ( isset( $cc_attrs['randomOrder'] ) && in_array( strtolower( (string) $cc_attrs['randomOrder'] ), array( 'true', '1' ), true ) ) {
						$random_order = true;
					}
					$cc_ns = $course_control->children( self::IOF_XMLNS );
					$code  = isset( $cc_ns->Control ) ? trim( (string) $cc_ns->Control ) : '';
					$leg_m = isset( $cc_ns->LegLength ) ? (int) $cc_ns->LegLength : null;
					$score = isset( $cc_ns->Score ) && '' !== trim( (string) $cc_ns->Score ) ? self::parse_number( (string) $cc_ns->Score ) : null;

					if ( 'Start' === $type && '' !== $code ) {
						$start_code = $code;
					} elseif ( 'Control' === $type && '' !== $code ) {
						++$ctrl_num;
						$ctrl_entry = array(
							'num'        => $ctrl_num,
							'code'       => $code,
							'leg_length' => $leg_m,
						);
						if ( null !== $score ) {
							$ctrl_entry['score'] = $score;
						}
						if ( isset( $control_coords[ $code ] ) ) {
							$ctrl_entry['x'] = $control_coords[ $code ]['x'];
							$ctrl_entry['y'] = $control_coords[ $code ]['y'];
						}
						$controls[] = $ctrl_entry;
					} elseif ( 'Finish' === $type ) {
						$finish_leg = $leg_m;
						if ( '' !== $code ) {
							$finish_code = $code;
						}
					}
				}

				$course_map = self::build_course_map( $controls, $start_code, $finish_code, $control_coords, $true_north );

				$courses[ $course_name ] = array(
					'name'               => $course_name,
					'length_meters'      => $length_meters,
					'number_of_controls' => count( $controls ),
					'controls'           => $controls,
					'finish_leg_length'  => $finish_leg,
					'random_order'       => $random_order,
					'course_map'         => $course_map,
				);
			}
		}

		return $courses;
	}

	/**
	 * Extract planar coordinates for all Control nodes in RaceCourseData.
	 *
	 * Uses geographic positions for a north-up projection, or map coordinates when GPS is unavailable.
	 *
	 * @param SimpleXMLElement $rcd_ns RaceCourseData children in IOF namespace.
	 * @return array Map of control ID => [ 'x' => float, 'y' => float ].
	 */
	private static function parse_race_control_coords( SimpleXMLElement $rcd_ns, &$true_north ) {
		$map_coords = array();
		$geo_coords = array();
		$lat_sum    = 0.0;

		foreach ( $rcd_ns->Control as $ctrl ) {
			$ctrl_ns = $ctrl->children( self::IOF_XMLNS );
			$id      = isset( $ctrl_ns->Id ) ? trim( (string) $ctrl_ns->Id ) : '';
			if ( '' === $id ) {
				continue;
			}

			if ( isset( $ctrl_ns->MapPosition ) ) {
				$mp_attrs = $ctrl_ns->MapPosition->attributes();
				if ( isset( $mp_attrs['x'], $mp_attrs['y'] ) && is_numeric( (string) $mp_attrs['x'] ) && is_numeric( (string) $mp_attrs['y'] ) ) {
					$map_coords[ $id ] = array(
						'x' => (float) $mp_attrs['x'],
						'y' => (float) $mp_attrs['y'],
					);
				}
			}

			if ( isset( $ctrl_ns->Position ) ) {
				$pos_attrs = $ctrl_ns->Position->attributes();
				if ( isset( $pos_attrs['lng'], $pos_attrs['lat'] ) && is_numeric( (string) $pos_attrs['lng'] ) && is_numeric( (string) $pos_attrs['lat'] )
					&& abs( (float) $pos_attrs['lat'] ) <= 90 && abs( (float) $pos_attrs['lng'] ) <= 180 ) {
					$lat               = (float) $pos_attrs['lat'];
					$lng               = (float) $pos_attrs['lng'];
					$geo_coords[ $id ] = array(
						'lat' => $lat,
						'lng' => $lng,
					);
					$lat_sum          += $lat;
				}
			}
		}

		$true_north = ! empty( $geo_coords );
		if ( $true_north ) {
			$mean_lat = $lat_sum / count( $geo_coords );
			$cos_lat  = cos( deg2rad( $mean_lat ) );
			$out      = array();
			foreach ( $geo_coords as $id => $g ) {
				$out[ $id ] = array(
					'x' => $g['lng'] * $cos_lat,
					'y' => $g['lat'],
				);
			}
			return $out;
		}

		return $map_coords;
	}

	/**
	 * Build course coordinate metadata and bounding box if coordinates are available.
	 *
	 * @param array       $controls       Parsed course controls.
	 * @param string|null $start_code     Start control ID.
	 * @param string|null $finish_code    Finish control ID.
	 * @param array       $control_coords Map of control ID => [ 'x' => float, 'y' => float ].
	 * @return array|null Course map data, or null if no coordinates exist.
	 */
	private static function build_course_map( array $controls, $start_code, $finish_code, array $control_coords, $true_north ) {
		$ctrl_map = array();
		$points   = array();

		foreach ( $controls as $ctrl ) {
			if ( isset( $ctrl['x'], $ctrl['y'] ) ) {
				$pt                         = array(
					'x' => $ctrl['x'],
					'y' => $ctrl['y'],
				);
				$ctrl_map[ $ctrl['code'] ] = $pt;
				$points[]                  = $pt;
			}
		}

		$start_pt = null;
		if ( null !== $start_code && isset( $control_coords[ $start_code ] ) ) {
			$start_pt = $control_coords[ $start_code ];
			$points[] = $start_pt;
		}

		$finish_pt = null;
		if ( null !== $finish_code && isset( $control_coords[ $finish_code ] ) ) {
			$finish_pt = $control_coords[ $finish_code ];
			$points[]  = $finish_pt;
		}

		if ( count( $points ) < 2 ) {
			return null;
		}

		$xs = array_column( $points, 'x' );
		$ys = array_column( $points, 'y' );

		return array(
			'bounds'   => array(
				'min_x' => min( $xs ),
				'max_x' => max( $xs ),
				'min_y' => min( $ys ),
				'max_y' => max( $ys ),
			),
			'true_north' => $true_north,
			'start'    => $start_pt,
			'finish'   => $finish_pt,
			'controls' => $ctrl_map,
		);
	}

	/**
	 * Parse a numeric string into int or float.
	 *
	 * @param string $value Numeric string.
	 * @return int|float
	 */
	private static function parse_number( $value ) {
		$value = trim( (string) $value );
		if ( false !== strpos( $value, '.' ) ) {
			$float = (float) $value;
			return ( (float) (int) $float === $float ) ? (int) $float : $float;
		}
		return (int) $value;
	}

	private static function parse_result_list_element( SimpleXMLElement $root, array $courses_by_name, array $course_orders ) {
		$xml = $root->children( self::IOF_XMLNS );
		$event_name = isset( $xml->Event->Name ) ? trim( (string) $xml->Event->Name ) : __( 'Event', 'iofxmlresults' );
		$event_date = isset( $xml->Event->StartTime->Date ) ? trim( (string) $xml->Event->StartTime->Date ) : '';

		// Use the scheduled event start for pairing, independently of individual runner starts.
		$event_time = trim( (string) ( $xml->Event->StartTime->Time ?? '' ) );
		$event_start = isset( $xml->Event->Name ) && '' !== $event_name && '' !== $event_date && '' !== $event_time
			? $event_date . 'T' . $event_time : '';
		$classes = array();
		$creator = trim( (string) $root['creator'] );
		$is_radio = 0 === stripos( $creator, 'Radio-Oracle' );

		foreach ( $xml->ClassResult as $class_result ) {
			$order = $course_orders[ count( $classes ) ] ?? $course_orders['*'] ?? 'auto';
			$classes[] = self::parse_class_result( $class_result, $order, $courses_by_name, $is_radio );
		}

		return array(
			'data_format' => self::DATA_FORMAT,
			'creator'     => $creator,
			'event_name'  => $event_name,
			'event_id'    => trim( (string) $xml->Event->Id ),
			'event_time'  => $event_time,
			'event_date'  => $event_date,
			'event_start' => $event_start,
			'classes'     => $classes,
		);
	}

	/**
	 * Parse a single ClassResult node and compute split rankings & ideal times.
	 *
	 * @param SimpleXMLElement $class_result ClassResult XML element.
	 * @param string $order Explicit fixed or any order, or auto.
	 * @param array $courses_by_name Optional CourseData definitions.
	 * @param bool $is_radio Whether the results come from Radio-Oracle.
	 * @return array
	 */
	private static function parse_class_result( $class_result, $order, array $courses_by_name, $is_radio ) {
		$class_name = isset( $class_result->Class->Name ) ? trim( (string) $class_result->Class->Name ) : '';
		if ( '' === $class_name && isset( $class_result->Course->Name ) ) {
			$class_name = trim( (string) $class_result->Course->Name );
		}

		$length_meters       = isset( $class_result->Course->Length ) ? (int) $class_result->Course->Length : 0;
		$number_of_controls  = isset( $class_result->Course->NumberOfControls ) ? (int) $class_result->Course->NumberOfControls : 0;
		$runners             = array();
		$course_reference    = self::diagram_course_reference( $class_result );
		$course_name         = $course_reference['course_name'];
		$course_def          = $courses_by_name[ $course_name ] ?? $courses_by_name[ $class_name ] ?? null;
		$course_attributes   = isset( $class_result->Course ) ? $class_result->Course->attributes() : null;
		$random_order        = in_array( strtolower( (string) ( $course_attributes->randomOrder ?? '' ) ), array( 'true', '1' ), true );
		$is_score            = false;

		foreach ( $class_result->PersonResult as $person_result ) {
			$given  = isset( $person_result->Person->Name->Given ) ? trim( (string) $person_result->Person->Name->Given ) : '';
			$family = isset( $person_result->Person->Name->Family ) ? trim( (string) $person_result->Person->Name->Family ) : '';
			$name   = trim( $given . ' ' . $family );

			$club = '';
			if ( isset( $person_result->Organisation->ShortName ) && '' !== trim( (string) $person_result->Organisation->ShortName ) ) {
				$club = trim( (string) $person_result->Organisation->ShortName );
			} elseif ( isset( $person_result->Organisation->Name ) ) {
				$club = trim( (string) $person_result->Organisation->Name );
			}

			$res        = $person_result->Result;
			$status     = isset( $res->Status ) ? trim( (string) $res->Status ) : 'OK';
			$position   = isset( $res->Position ) && '' !== trim( (string) $res->Position ) ? (int) $res->Position : null;
			$time_sec   = self::read_seconds( $res->Time );
			$behind_sec = self::read_seconds( $res->TimeBehind );
			$card       = isset( $res->ControlCard ) ? trim( (string) $res->ControlCard ) : '';

			$start_ts  = isset( $res->StartTime ) ? strtotime( (string) $res->StartTime ) : false;
			$finish_ts = isset( $res->FinishTime ) ? strtotime( (string) $res->FinishTime ) : false;

			$elapsed_sec = null === $time_sec ? null : (int) $time_sec;
			if ( null === $elapsed_sec && false !== $start_ts && false !== $finish_ts && $finish_ts >= $start_ts ) {
				$elapsed_sec = $finish_ts - $start_ts;
			}
			// Score types are exporter-defined and may repeat. Preserve their text
			// so a published net score, including zero, survives a cache round trip.
			$scores = array();
			foreach ( $res->Score as $score ) {
				$attributes = $score->attributes();
				$scores[] = array(
					'type'  => isset( $attributes->type ) ? (string) $attributes->type : null,
					'value' => trim( (string) $score ),
				);
			}

			$score_values = self::score_values( $scores );
			$is_score     = $is_score || null !== $score_values['score'] || null !== $score_values['penalty'] || null !== $score_values['points'];
			$splits            = array();
			$legs              = array();
			$additional_splits = array();

			foreach ( $res->SplitTime as $split ) {
				$split_index = count( $splits );
				$record      = array(
					'code'     => trim( (string) $split->ControlCode ),
					'status'   => (string) ( $split->attributes()->status ?? 'OK' ),
					'time_sec' => self::read_seconds( $split->Time ),
				);
				$splits[] = $record;
				if ( 'Additional' === $record['status'] ) {
					$additional_splits[] = array(
						'code' => $record['code'],
						'time' => null === $record['time_sec'] ? null : (int) $record['time_sec'],
					);
				} else {
					$legs[]          = array( 'split_index' => $split_index );
				}
			}

			$runners[] = array(
				'name'              => $name,
				'club'              => $club,
				'status'            => $status,
				'position'          => $position,
				'time_sec'          => $time_sec,
				'elapsed_sec'       => $elapsed_sec,
				'behind_sec'        => $behind_sec,
				'card'              => $card,
				'bib'               => trim( (string) $res->BibNumber ),
				'scores'            => $scores,
				'splits'            => $splits,
				'punch_order'       => self::punch_order( $splits ),
				'legs'              => $legs,
				'has_finish'        => false !== $finish_ts,
				'finish_leg'        => null,
				'additional_splits' => $additional_splits,
			) + $score_values;
		}

		if ( null === $course_def && $courses_by_name && ! $is_radio ) {
			$course_def = self::find_fallback_score_course( $course_name, $class_name, $is_score, $runners, $courses_by_name );
		}
		$random_order = $random_order || ! empty( $course_def['random_order'] );
		// Radio-Oracle free-order sections keep the radio split and additional-punch handling.
		$is_score  = ! $is_radio && ( $is_score || $random_order );
		$any_order = 'any' === $order || ( 'auto' === $order && ( $is_score || ( $is_radio && $random_order ) ) );
		$course_map = $is_score && $any_order ? ( $course_def['course_map'] ?? null ) : null;
		$controls = $course_def['controls'] ?? array();
		if ( $course_def ) {
			$length_meters = $length_meters ?: $course_def['length_meters'];
			$number_of_controls = count( $controls ) ?: $number_of_controls;
		}
		if ( ! $any_order && ! $controls ) {
			$controls = self::discover_controls( $runners, $number_of_controls );
		}
		$number_of_controls = $number_of_controls ?: count( $controls );
		foreach ( $runners as &$runner ) {
			$status = $runner['status'];
			$time_sec = $runner['time_sec'];
			$elapsed_sec = $runner['elapsed_sec'];
			// Live and retired runners can have a published elapsed time without finishing.
			// Fixed-order tables also show classified runtimes for MP, DSQ and unofficial
			// runners. Their finish leg still requires the final prescribed visit.
			$finished = $runner['has_finish'] || in_array( $status, array( 'OK', 'Finished', 'OverTime' ), true );
			$fixed_result_time = ! $any_order && in_array( $status, array( 'MissingPunch', 'Disqualified', 'NotCompeting' ), true );
			$finish_cum = null;
			if ( $finished || $fixed_result_time ) {
				$finish_cum = $any_order ? ( $time_sec ?? $elapsed_sec ) : $elapsed_sec;
			}

			$runner['finish_cum'] = $finish_cum;
			unset( $runner['has_finish'] );
			if ( ! $any_order && $course_def && $controls ) {
				self::align_splits_to_course( $runner, $controls );
			}
		}
		unset( $runner );

		$class = array(
			'name'               => $class_name,
			'class_id'           => trim( (string) $class_result->Class->Id ),
			'course_order'       => $any_order ? 'any' : 'fixed',
			'is_score'           => $is_score && $any_order,
			'course_map'         => $course_map,
			'finish_leg_length'  => $course_def['finish_leg_length'] ?? null,
			'length_meters'      => $length_meters,
			'number_of_controls' => $number_of_controls,
			'controls'           => $controls,
			'runners'            => $runners,
			'ideal_legs'         => array(),
			'ideal_finish_leg'   => null,
			'ideal_total'        => null,
		);
		$class += $course_reference;
		if ( $any_order ) {
			self::rank_directed_legs( $class['runners'], $is_score );
			if ( $is_score ) {
				foreach ( $class['runners'] as &$runner ) {
					self::score_details( $runner, $course_map );
				}
				unset( $runner );
			}
		} else {
			self::rank_fixed_course( $class );
		}
		return $class;
	}

	/**
	 * Fallback course lookup for Score-O classes whose ResultList class/course name
	 * does not exactly match a CourseData <Course><Name> (e.g., "Score-2Hr+Knight" vs "Score-2Hr").
	 *
	 * @param string $course_name     ResultList Course/Name.
	 * @param string $class_name      ResultList Class/Name.
	 * @param bool   $is_score        Whether ResultList already indicates Score-O.
	 * @param array  $raw_runners     Parsed raw runners for this class.
	 * @param array  $courses_by_name CourseData courses keyed by name.
	 * @return array|null Matched course definition or null.
	 */
	private static function find_fallback_score_course( $course_name, $class_name, $is_score, array $raw_runners, array $courses_by_name ) {
		$punched_codes = array();
		foreach ( $raw_runners as $runner ) {
			foreach ( $runner['splits'] as $sp ) {
				if ( '' !== $sp['code'] && 'Additional' !== $sp['status'] ) {
					$punched_codes[ $sp['code'] ] = true;
				}
			}
		}

		$target_name = strtolower( '' !== $course_name ? $course_name : $class_name );
		$best_course = null;
		$best_score  = -1;

		foreach ( $courses_by_name as $cand_name => $cand ) {
			if ( ! $is_score && empty( $cand['random_order'] ) ) {
				continue;
			}

			$cand_codes = array();
			foreach ( $cand['controls'] as $ctrl ) {
				$cand_codes[ $ctrl['code'] ] = true;
			}

			$overlap = 0;
			foreach ( $punched_codes as $code => $unused ) {
				if ( isset( $cand_codes[ $code ] ) ) {
					++$overlap;
				}
			}

			if ( ! empty( $punched_codes ) && 0 === $overlap ) {
				continue;
			}

			$cand_lower = strtolower( $cand_name );
			$lcp        = 0;
			$max_len    = min( strlen( $target_name ), strlen( $cand_lower ) );
			while ( $lcp < $max_len && $target_name[ $lcp ] === $cand_lower[ $lcp ] ) {
				++$lcp;
			}

			$is_prefix = ( '' !== $cand_lower && 0 === strpos( $target_name, $cand_lower ) )
				|| ( '' !== $target_name && 0 === strpos( $cand_lower, $target_name ) );

			similar_text( $target_name, $cand_lower, $pct );

			$score = ( $is_prefix ? 10000 : 0 ) + ( $lcp * 100 ) + (int) round( $pct ) + ( $overlap * 2 );
			if ( $score > $best_score ) {
				$best_score  = $score;
				$best_course = $cand;
			}
		}

		return $best_course;
	}

	/** Recognize scoring without interpreting rank and arbitrary exporter fields as points. */
	private static function score_values( array $scores ) {
		$values = array( 'score' => null, 'penalty' => null, 'points' => null );
		$score_types = array( 'score' => 'score', 'gross' => 'score', 'penalty' => 'penalty', 'net' => 'points', 'points' => 'points' );
		foreach ( $scores as $entry ) {
			$type = strtolower( trim( (string) $entry['type'] ) );
			$key  = $score_types[ $type ] ?? ( '' === $type && 1 === count( $scores ) ? 'score' : null );
			if ( null !== $key && is_numeric( $entry['value'] ) && is_finite( (float) $entry['value'] ) ) {
				$values[ $key ] = self::parse_number( $entry['value'] );
			}
		}
		if ( null === $values['points'] && null !== $values['score'] ) {
			$values['points'] = $values['score'] - ( $values['penalty'] ?? 0 );
		}
		return $values;
	}

	/** Infer fixed-order controls only when no definition was supplied. */
	private static function discover_controls( array $runners, $number_of_controls ) {
		$control_codes = array();
		foreach ( $runners as $runner ) {
			$codes = array_map( static function ( $leg ) use ( $runner ) {
				return $runner['splits'][ $leg['split_index'] ]['code'];
			}, $runner['legs'] );
			// A DNF can supply only the beginning of the course. Append headings
			// when a longer sequence confirms every existing column. If the export
			// declares a control count, wait for a sequence of exactly that length.
			$visit_count = count( $codes );
			if ( $visit_count > count( $control_codes ) ) {
				$usable_length = empty( $control_codes ) || 0 === $number_of_controls || $visit_count === $number_of_controls;
				if ( $usable_length && array_slice( $codes, 0, count( $control_codes ) ) === $control_codes ) {
					$control_codes = $codes;
				}
			}
		}
		$controls = array();
		foreach ( $control_codes as $index => $code ) {
			$controls[] = array( 'num' => $index + 1, 'code' => $code );
		}
		return $controls;
	}

	/** Align result observations to successive prescribed slots, including repeated codes. */
	private static function align_splits_to_course( array &$runner, array $controls ) {
		$course_codes = array_column( $controls, 'code' );
		$aligned = array_fill( 0, count( $controls ), array( 'split_index' => null ) );
		$next = 0;
		foreach ( $runner['legs'] as $leg ) {
			$split = $runner['splits'][ $leg['split_index'] ];
			$slot = array_search( $split['code'], array_slice( $course_codes, $next, null, true ), true );
			if ( false !== $slot ) {
				$aligned[ $slot ] = $leg;
				$next = $slot + 1;
			} elseif ( 'Missing' !== $split['status'] ) {
				$runner['additional_splits'][] = array( 'code' => $split['code'], 'time' => $split['time_sec'] );
			}
		}
		$runner['legs'] = $aligned;
	}

	/** Derive the Score-O details from the same directed legs used by searchable results. */
	private static function score_details( array &$runner, $map ) {
		$runner['punches'] = array();
		$runner['score_legs'] = array();
		$runner['route_points'] = array();
		foreach ( $runner['directed_legs'] as $leg ) {
			$from = null === $leg['from_split'] ? 'Start' : $runner['splits'][ $leg['from_split'] ]['code'];
			$to   = null === $leg['to_split'] ? null : $runner['splits'][ $leg['to_split'] ];
			$runner['score_legs'][] = array(
				'from' => $from, 'to' => $to['code'] ?? 'Finish',
				'cum' => null === $to ? $runner['finish_cum'] : $to['time_sec'],
				'leg' => $leg['seconds'], 'leg_rank' => ( $leg['count'] ?? 0 ) > 1 ? $leg['rank'] : null,
				'leg_count' => $leg['count'] ?? 0,
			);
			if ( null !== $to ) {
				$runner['punches'][] = $to['code'];
			}
		}
		if ( ! $map || ! $runner['punches'] ) {
			return;
		}
		$points = array();
		if ( $map['start'] ) {
			$points[] = array( 'type' => 'start', 'code' => 'Start' ) + $map['start'];
		}
		foreach ( $runner['punches'] as $code ) {
			if ( isset( $map['controls'][ $code ] ) ) {
				$points[] = array( 'type' => 'control', 'code' => $code ) + $map['controls'][ $code ];
			}
		}
		if ( $map['finish'] && null !== $runner['finish_cum'] && 'DidNotStart' !== $runner['status'] ) {
			$points[] = array( 'type' => 'finish', 'code' => 'Finish' ) + $map['finish'];
		}
		$runner['route_points'] = count( $points ) >= 2 ? $points : array();
	}

	/** Results can override the class course per runner or race. Only one consistent reference can identify a class diagram. */
	private static function diagram_course_reference( $class_result ) {
		$course = isset( $class_result->Course ) ? $class_result->Course : null;
		$course_attributes = $course ? $course->attributes() : null;
		$reference = array(
			'course_id' => trim( (string) ( $course->Id ?? '' ) ), 'course_name' => trim( (string) ( $course->Name ?? '' ) ),
			'course_family' => trim( (string) ( $course->CourseFamily ?? '' ) ), 'race_number' => (string) ( $course_attributes->raceNumber ?? '' ),
		);
		$count = $course ? count( $course ) : 0;
		foreach ( $class_result->PersonResult as $person ) {
			foreach ( $person->Result as $result ) {
				$individual = $result->Course;
				$fields = array( 'course_id' => (string) $individual->Id, 'course_name' => (string) $individual->Name,
					'course_family' => (string) $individual->CourseFamily, 'race_number' => (string) ( $result->attributes()->raceNumber ?? '' ) );
				foreach ( $fields as $key => $value ) {
					$value = trim( $value );
					if ( '' !== $value ) {
						if ( '' !== $reference[ $key ] && $reference[ $key ] !== $value ) {
							$count = 2;
							break 3;
						}
						$reference[ $key ] = $value;
					}
				}
			}
		}
		$reference['course_count'] = $count;
		return $reference;
	}

	/** Compare prescribed visit slots, including separate appearances of the same code. */
	private static function rank_fixed_course( array &$class ) {
		$runners  = &$class['runners'];
		$controls = $class['controls'];
		$num_ctrl = count( $controls );
		if ( 0 === $num_ctrl ) {
			// A standings-only export supplies no last control for a finish-leg comparison.
			return;
		}
		// After an omitted or conflicting visit the remaining columns cannot be
		// aligned safely, especially on loops. An explicit Missing still owns its slot.
		foreach ( $runners as &$runner ) {
			$matches   = true;
			$prev_time = 0;
			foreach ( $runner['legs'] as $i => &$leg ) {
				if ( null === $leg['split_index'] ) {
					$leg['cum'] = null;
					$leg['leg'] = null;
					$prev_time  = null;
					continue;
				}
				$split   = $runner['splits'][ $leg['split_index'] ];
				$matches = $matches && '' !== $split['code'] && $split['code'] === ( $controls[ $i ]['code'] ?? null );
				$time    = $split['time_sec'];
				// Preserve the precision of the legacy table. Missing and untimed
				// visits break the leg on either side, but keep their column.
				$cum = $matches && 'OK' === $split['status'] && null !== $time && $time >= 0 ? (int) $time : null;
				$leg['cum'] = $cum;
				$leg['leg'] = null !== $cum && null !== $prev_time && $cum >= $prev_time ? $cum - $prev_time : null;
				$prev_time  = $cum;
			}
			unset( $leg );
			$finish = $runner['finish_cum'];
			if ( $matches && count( $runner['legs'] ) === $class['number_of_controls']
				&& null !== $prev_time && null !== $finish && $finish >= $prev_time ) {
				$runner['finish_leg'] = $finish - $prev_time;
			}
		}
		unset( $runner );

		$ideal_legs     = array();
		$ideal_total    = 0;
		$ideal_complete = $num_ctrl === $class['number_of_controls'];

		for ( $c = 0; $c < $num_ctrl; $c++ ) {
			self::rank_split_column( $runners, $c, 'cum' );
			$best_leg = self::rank_split_column( $runners, $c, 'leg' );
			$ideal_legs[ $c ] = $best_leg;
			if ( null !== $best_leg ) {
				$ideal_total += $best_leg;
			} else {
				$ideal_complete = false;
			}
		}

		// Rank Finish cumulative (only OK runners get Finish cum rank & behind) and Finish leg.
		self::rank_finish_column( $runners, 'finish_cum', true );
		$best_finish_leg = self::rank_finish_column( $runners, 'finish_leg', false );
		if ( null !== $best_finish_leg ) {
			$ideal_total += $best_finish_leg;
		} else {
			$ideal_complete = false;
		}

		$class['ideal_legs']       = $ideal_legs;
		$class['ideal_finish_leg'] = $best_finish_leg;
		$class['ideal_total']      = $ideal_complete ? $ideal_total : null;
	}

	/** Rank observed legs within this class, independently of each runner's visit numbers. */
	private static function rank_directed_legs( array &$runners, $score_course ) {
		$groups = array();
		foreach ( $runners as $runner_index => &$runner ) {
			$runner['directed_legs'] = array();
			$order  = $runner['punch_order'];
			if ( $score_course ) {
				$order = array_values( array_filter( $order, static function ( $index ) use ( $runner ) {
					$split = $runner['splits'][ $index ];
					return '' !== $split['code'] && 'Additional' !== $split['status'];
				} ) );
			}
			$finish = $runner['finish_cum'];
			if ( null !== $finish && 'DidNotStart' !== $runner['status'] && ( ! $score_course || $order ) ) {
				$order[] = null;
			}

			// Null is a synthetic start on the left and finish on the right.
			// A literal control named "Start" or "Finish" remains a distinct endpoint.
			$from           = null;
			$from_code      = null;
			$from_time      = 0;
			$from_confirmed = true;
			foreach ( $order as $leg_index => $to ) {
				$split   = null === $to ? null : $runner['splits'][ $to ];
				$to_code = $split['code'] ?? null;
				$to_time = null === $to ? $finish : $split['time_sec'];
				$seconds = self::leg_seconds( $from_time, $to_time );
				$runner['directed_legs'][] = array(
					'from_split' => $from,
					'to_split'   => $to,
					'seconds'    => $seconds,
					'rank'       => null,
				);
				// XML sequence breaks timestamp ties for display. Either tied control
				// could actually be first, so neither identifies a comparable endpoint.
				$next       = $order[ $leg_index + 1 ] ?? null;
				$tied       = null !== $to && null !== $to_time && (
					( null !== $from && $from_time === $to_time ) ||
					( null !== $next && $runner['splits'][ $next ]['time_sec'] === $to_time )
				);
				// An Additional may be rankable, duplicate, or invalid in the radio
				// export. Its known location can still start the next valid leg.
				$known      = '' !== $to_code && ! $tied;
				$rankable   = null === $to || 'OK' === $split['status'];
				// A bare result time, or two visits to one code, does not identify a course leg.
				if ( $seconds > 0 && $from_confirmed && $known && $rankable && $from_code !== $to_code ) {
					$key = serialize( array( $from_code, $to_code ) );
					$groups[ $key ][] = array( $runner_index, $leg_index, $seconds );
				}
				$from           = $to;
				$from_code      = $to_code;
				$from_time      = $to_time;
				$from_confirmed = $known && ( $rankable || 'Additional' === $split['status'] );
			}
		}
		unset( $runner );

		foreach ( $groups as $entries ) {
			foreach ( self::places( array_column( $entries, 2 ) ) as $index => $rank ) {
				list( $runner_index, $leg_index ) = $entries[ $index ];
				$runners[ $runner_index ]['directed_legs'][ $leg_index ]['rank'] = $rank;
				if ( $score_course ) {
					$runners[ $runner_index ]['directed_legs'][ $leg_index ]['count'] = count( $entries );
				}
			}
		}
	}

	/** Preserve decimal ties to nanosecond precision across different start times. */
	private static function leg_seconds( $from, $to ) {
		if ( null === $from || null === $to || $from < 0 || $to < $from ) {
			return null;
		}
		$seconds = $to - $from;
		return is_float( $seconds ) ? self::normalize_seconds( round( $seconds, 9 ) ) : $seconds;
	}

	/** Competition ranking keeps equal times together and skips occupied places (1, 1, 3). */
	private static function places( array $times ) {
		asort( $times, SORT_NUMERIC );
		$previous = null;
		$position = 0;
		$place    = 0;
		foreach ( $times as $index => $time ) {
			++$position;
			// Integral and fractional XML representations of the same duration tie.
			if ( null === $previous || $previous != $time ) {
				$place    = $position;
				$previous = $time;
			}
			yield $index => $place;
		}
	}

	/** IOF elapsed times can contain fractional seconds. An absent time is distinct from zero. */
	private static function read_seconds( $element ) {
		$text = trim( (string) $element );
		if ( ! is_numeric( $text ) || ! is_finite( (float) $text ) ) {
			return null;
		}
		return self::normalize_seconds( $text + 0 );
	}

	/** The JSON cache encodes integral floats as integers. Match it on fresh reads. */
	private static function normalize_seconds( $seconds ) {
		if ( is_float( $seconds ) && (float) (int) $seconds === $seconds ) {
			return (int) $seconds;
		}
		return $seconds;
	}

	/** Return indexes into the source records, keeping repeated visits distinct. */
	private static function punch_order( array $splits ) {
		$order = array();
		$timed = array();
		foreach ( $splits as $index => $split ) {
			if ( 'Missing' === $split['status'] ) {
				continue;
			}
			if ( null !== $split['time_sec'] ) {
				$timed[ count( $order ) ] = $index;
			}
			$order[] = $index;
		}

		// Some exporters append additional punches after the course visits. Only
		// timed observations can be placed chronologically. Leave untimed punches
		// in their source-relative slots and resolve equal times by XML position.
		$slots = array_keys( $timed );
		usort( $timed, static function ( $a, $b ) use ( $splits ) {
			$comparison = $splits[ $a ]['time_sec'] <=> $splits[ $b ]['time_sec'];
			return 0 !== $comparison ? $comparison : $a <=> $b;
		} );
		foreach ( $slots as $i => $slot ) {
			$order[ $slot ] = $timed[ $i ];
		}
		return $order;
	}

	/**
	 * Rank a control column (cumulative or leg) across runners.
	 *
	 * @param array  $runners Runners array passed by reference.
	 * @param int    $ctrl_idx Control index.
	 * @param string $type 'cum' or 'leg'.
	 * @return int|null Best time in seconds, or null if none.
	 */
	private static function rank_split_column( array &$runners, $ctrl_idx, $type ) {
		$values = array();
		foreach ( $runners as $r_idx => $runner ) {
			if ( isset( $runner['legs'][ $ctrl_idx ][ $type ] ) && null !== $runner['legs'][ $ctrl_idx ][ $type ] ) {
				$values[ $r_idx ] = $runner['legs'][ $ctrl_idx ][ $type ];
			}
		}

		if ( empty( $values ) ) {
			return null;
		}

		$best_time = min( $values );
		foreach ( self::places( $values ) as $r_idx => $rank ) {
			$val = $values[ $r_idx ];
			$runners[ $r_idx ]['legs'][ $ctrl_idx ][ $type . '_rank' ]   = $rank;
			$runners[ $r_idx ]['legs'][ $ctrl_idx ][ $type . '_behind' ] = $val - $best_time;
		}

		return $best_time;
	}

	/**
	 * Rank the Finish column (cumulative or leg) across runners.
	 *
	 * @param array  $runners Runners array passed by reference.
	 * @param string $field 'finish_cum' or 'finish_leg'.
	 * @param bool   $ok_only Whether only OK runners should be ranked.
	 * @return int|null Best time in seconds, or null if none.
	 */
	private static function rank_finish_column( array &$runners, $field, $ok_only ) {
		$values = array();
		foreach ( $runners as $r_idx => $runner ) {
			if ( $ok_only && 'OK' !== $runner['status'] ) {
				continue;
			}
			if ( isset( $runner[ $field ] ) && null !== $runner[ $field ] ) {
				$values[ $r_idx ] = $runner[ $field ];
			}
		}

		if ( empty( $values ) ) {
			return null;
		}

		$best_time = min( $values );
		foreach ( self::places( $values ) as $r_idx => $rank ) {
			$val = $values[ $r_idx ];
			$runners[ $r_idx ][ $field . '_rank' ]   = $rank;
			$runners[ $r_idx ][ $field . '_behind' ] = $val - $best_time;
		}

		return $best_time;
	}
}
