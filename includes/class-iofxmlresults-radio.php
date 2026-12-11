<?php
/**
 * Radio orienteering course identification and result presentation data.
 *
 * @package IOFXMLResults
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Radio {
	const EXTENSIONS = 'https://openardf.org/xml/radioorienteering/iof-extensions/1.0';

	public static function presentation( $value ) {
		return in_array( $value, array( 'fixed', 'score', 'radio', 'classic', 'foxoring', 'sprint' ), true ) ? $value : 'auto';
	}

	public static function is_exporter( $creator ) {
		// Radio-Oracle also exports foot-O. This identifies only the exporter.
		return 1 === preg_match( '/^Radio-Oracle(?: (?:Desktop|Android))?(?: [\w.-]+)?$/iD', trim( $creator ) );
	}

	private static function label( $label ) {
		return strtoupper( trim( preg_replace( '/[\s_-]+/', ' ', $label ) ) );
	}

	public static function control_role( $node, $label, $trusted, $before_finish ) {
		if ( null !== $node ) {
			$node->registerXPathNamespace( 'ro', self::EXTENSIONS );
			$roles = $node->xpath( './*[local-name()="Extensions"]/ro:RadioControl/@role' );
			if ( ! empty( $roles ) ) {
				$role = (string) $roles[0];
				if ( isset( array( 'FinishBeacon' => true, 'SpectatorBeacon' => true, 'StartBeacon' => true, 'Fox' => true )[ $role ] ) ) {
					return $role;
				}
			}
		}
		$label = self::label( $label );
		if ( in_array( $label, array( 'BEACON', 'FINISH BEACON' ), true ) ||
			( $trusted && $before_finish && in_array( $label, array( 'B', 'BB', 'M', 'MO' ), true ) ) ) {
			return 'FinishBeacon';
		}
		if ( in_array( $label, array( 'SPECTATOR', 'SPECTATOR BEACON', 'SPECTATOR CONTROL' ), true ) ||
			( $trusted && in_array( $label, array( 'S', 'SP', 'SPEC', 'SEP', 'SEPARATOR' ), true ) ) ) {
			return 'SpectatorBeacon';
		}
		return 'Fox';
	}

	/** Use the already validated publication to identify a radio discipline. */
	public static function format( $publication ) {
		$format = $publication->event->format ?? '';
		return is_string( $format ) ? ( array( 'CLASSIC' => 'classic', 'FOXORING' => 'foxoring', 'SPRINT' => 'sprint' )[ $format ] ?? '' ) : '';
	}

	/** Adapt the common XML records without changing fixed-order or Score-O parsing. */
	private static function xml_runners( array $runners ) {
		foreach ( $runners as &$runner ) {
			$runner['observations'] = array();
			foreach ( $runner['splits'] as $split ) {
				$runner['observations'][] = array(
					'code' => $split['code'], 'time' => $split['time_sec'],
					'status' => 'OK' === $split['status'] ? '' : $split['status'],
				);
			}
			$runner['finished'] = null !== $runner['finish_cum'];
			$runner['points'] = null;
			if ( 1 === count( $runner['scores'] ) ) {
				$score = $runner['scores'][0];
				if ( in_array( strtolower( $score['type'] ?? '' ), array( '', 'score', 'points' ), true ) ) {
					$runner['points'] = self::integer( $score['value'] );
				}
			}
		}
		unset( $runner );
		return $runners;
	}

	/** Convert the published rows as a group. No competitor-name matching is required. */
	private static function published_runners( array $rows, array $course, $format ) {
		$lookup = array();
		$visits = $course['visits'] ?? array();
		$roles = array_column( $visits, 'role' );
		$shared = 'sprint' === $format && ! in_array( 'SpectatorBeacon', $roles, true ) &&
			1 === count( array_keys( $roles, 'FinishBeacon', true ) );
		$spectator_labels = array( 'S', 'SP', 'SPEC', 'SEP', 'SEPARATOR', 'SPECTATOR', 'SPECTATOR BEACON', 'SPECTATOR CONTROL' );
		foreach ( $visits as $code => $visit ) {
			$labels = array( self::label( $visit['label'] ) );
			// A public split can use S or B even when CourseData has the long label.
			// Resolve the alias to the matching course's role before looking up coordinates.
			if ( 'FinishBeacon' === $visit['role'] ) {
				$labels = array_merge( $labels, array( 'B', 'BB', 'M', 'MO', 'BEACON', 'FINISH BEACON' ) );
				if ( $shared ) {
					$labels = array_merge( $labels, $spectator_labels );
				}
			} elseif ( 'SpectatorBeacon' === $visit['role'] ) {
				$labels = array_merge( $labels, $spectator_labels );
			}
			foreach ( array_unique( $labels ) as $label ) {
				$lookup[ $label ] = array_key_exists( $label, $lookup ) ? null : (string) $code;
			}
		}
		$runners = array();
		foreach ( $rows as $published ) {
			$row = (array) $published;
			$punches = array();
			$finish = null;
			foreach ( $row['splits'] as $split ) {
				$split = (array) $split;
				$label = trim( $split['control'] );
				$normalized = self::label( $label );
				if ( 'FINISH' === $normalized ) {
					$finish = $split;
					continue;
				}
				$code = isset( $course['visits'][ $label ] ) ? $label : ( $lookup[ $normalized ] ?? $label );
				$status = strtoupper( trim( $split['status'] ) );
				$punches[] = array(
					'code' => $code, 'label' => $label, 'time' => self::seconds( $split['cumulativeTime'] ),
					'status' => 'OK' === $status ? '' : ( in_array( $status, array( 'M', 'MP', 'MISSING' ), true ) ? 'Missing' : 'Additional' ),
					'public_status' => $split['status'], 'leg' => self::seconds( $split['legTime'] ),
					'rank' => self::integer( $split['legPlace'] ), 'from' => trim( $split['from'] ),
				);
			}
			$place = self::integer( $row['place'] );
			$runners[] = array(
				'name' => $row['competitor'], 'club' => '', 'status' => $row['status'], 'position' => $place,
				'time_sec' => self::seconds( $row['runtime'] ) ?? self::seconds( $finish['cumulativeTime'] ?? '' ),
				'elapsed_sec' => self::seconds( $row['runtime'] ) ?? self::seconds( $finish['cumulativeTime'] ?? '' ),
				'finished' => null !== $finish || ( null !== $place && 'OK' === $row['status'] ),
				'points' => self::integer( $row['points'] ), 'observations' => $punches,
				'published' => $published, 'finish_split' => $finish, 'bib' => $row['bib'], 'card' => '',
			);
		}
		return $runners;
	}

	private static function integer( $value ) {
		return is_string( $value ) && preg_match( '/^[0-9]+$/D', trim( $value ) ) ? (int) $value : null;
	}

	private static function seconds( $value ) {
		if ( ! preg_match( '/^(?:(\d+):)?(\d+):([0-5]\d)$/D', trim( $value ), $parts ) ) {
			return null;
		}
		return (int) $parts[1] * 3600 + (int) $parts[2] * 60 + (int) $parts[3];
	}

	public static function build( $name, $format, array $course, array $runners, $publication = null ) {
		$runners = null === $publication ? self::xml_runners( $runners ) : self::published_runners( $publication, $course, $format );

		$allowed = $course['visits'] ?? array();
		$roles = array_column( $allowed, 'role', 'code' );
		$map = $course['map'] ?? null;
		$has_beacon = in_array( 'FinishBeacon', $roles, true );
		foreach ( $runners as &$runner ) {
			self::build_runner( $runner, $format, $allowed, $roles, $map, $has_beacon );
		}
		unset( $runner );

		if ( null === $publication ) {
			self::sort_runners( $runners );
			self::rank_legs( $runners );
		}
		return array(
			'name' => $name, 'radio_format' => $format, 'runners' => $runners,
			'number_of_controls' => count( array_keys( $roles, 'Fox', true ) ), 'course_map' => $map,
		);
	}

	private static function sort_runners( array &$runners ) {
		$classified = array_filter( $runners, static function ( $runner ) { return 'OK' === $runner['status']; } );
		$all_placed = count( $classified ) === count( array_filter( array_column( $classified, 'position' ) ) );
		$all_scored = count( $classified ) === count( array_filter( array_column( $classified, 'points' ), static function ( $value ) {
			return null !== $value;
		} ) );
		// PHP 7.4 sorts are unstable, so include the exported index as the last key.
		$has_official_place = (bool) array_filter( array_column( $classified, 'position' ) );
		foreach ( $runners as $index => &$runner ) {
			$runner['source_index'] = $index;
		}
		unset( $runner );
		usort( $runners, static function ( $a, $b ) use ( $all_placed, $all_scored ) {
			$status = ( 'OK' !== $a['status'] ) <=> ( 'OK' !== $b['status'] );
			if ( $status || 'OK' !== $a['status'] ) {
				return $status ?: $a['source_index'] <=> $b['source_index'];
			}
			if ( $all_placed ) {
				return ( $a['position'] <=> $b['position'] ) ?: $a['source_index'] <=> $b['source_index'];
			}
			if ( $all_scored ) {
				return ( $b['points'] <=> $a['points'] ) ?:
					( ( $a['elapsed_sec'] ?? PHP_INT_MAX ) <=> ( $b['elapsed_sec'] ?? PHP_INT_MAX ) ) ?:
					$a['source_index'] <=> $b['source_index'];
			}
			return $a['source_index'] <=> $b['source_index'];
		} );
		if ( ! $has_official_place && $all_scored && count( $classified ) === count( array_filter( array_column( $classified, 'elapsed_sec' ), 'is_int' ) ) ) {
			$previous = null;
			$place = null;
			foreach ( $runners as $index => &$runner ) {
				if ( 'OK' !== $runner['status'] ) {
					break;
				}
				$key = array( $runner['points'], $runner['elapsed_sec'] );
				if ( $key !== $previous ) {
					$place = $index + 1;
				}
				$runner['position'] = $place;
				$previous = $key;
			}
			unset( $runner );
		}
	}

	private static function build_runner( array &$runner, $format, array $allowed, array $roles, $map, $has_beacon ) {
		$observations = array_values( array_filter( $runner['observations'], static function ( $punch ) {
			return '' !== $punch['code'] && 'Missing' !== $punch['status'];
		} ) );
		$sprint = 'sprint' === $format;
		$phases = $sprint ? self::sprint_phases( $observations, $allowed, $roles ) : array();
		$transition = $phases['transition'] ?? null;
		$boundary = $phases['beacon'] ?? null;
		$loops = $phases['loops'] ?? array();

		$runner['punches'] = array();
		$runner['score_legs'] = array();
		$runner['additional_splits'] = array();
		$runner['missing_punches'] = array();
		foreach ( $runner['observations'] as $punch ) {
			if ( 'Missing' === $punch['status'] && '' !== $punch['code'] ) {
				$runner['missing_punches'][] = $allowed[ $punch['code'] ]['label'] ?? ( $punch['label'] ?? $punch['code'] );
			}
		}
		$runner['route_points'] = array();
		$seen = array();
		$from = __( 'Start', 'iofxmlresults' );
		$from_key = array( 'start' );
		$previous = 0;
		$from_valid = true;
		if ( null !== $map ) {
			$runner['route_points'][] = self::point( $map['start'], 'start', 'Start', $sprint && null !== $transition ? 'slow' : '' );
		}

		foreach ( $observations as $index => $punch ) {
			$code = (string) $punch['code'];
			$label = $allowed[ $code ]['label'] ?? ( $punch['label'] ?? $code );
			$role = $roles[ $code ] ?? ( ! empty( $runner['published'] )
				? self::control_role( null, $label, true, $index === count( $observations ) - 1 ) : 'Fox' );
			$phase = '';
			if ( $sprint && null !== $transition ) {
				$phase = $index <= $transition ? 'slow' : ( null !== $boundary && $index > $boundary ? 'finish' : 'fast' );
				if ( $index === $transition ) {
					$role = 'SpectatorBeacon';
					$label = __( 'Spectator', 'iofxmlresults' );
				} elseif ( $index === $boundary ) {
					$role = 'FinishBeacon';
					$label = __( 'Finish Beacon', 'iofxmlresults' );
				}
			}
			$key = array( $role, $phase, $code );
			$fox_loop = $loops[ $code ] ?? null;
			$valid_fox = 'Fox' === $role && '' === $punch['status'] && ! isset( $seen[ $code ] ) &&
				( ! $allowed || isset( $allowed[ $code ] ) ) &&
				( ! $sprint || ( null !== $transition && $fox_loop === $phase ) );
			// For incomplete sprint metadata the exported punches remain visible; their loop is unknown.
			$extra = 'Additional' === $punch['status'] || ( 'Fox' === $role && ! $valid_fox && ( ! $sprint || null !== $transition ) );
			if ( $index === $transition || $index === $boundary ) {
				$extra = false;
			}
			if ( $valid_fox ) {
				$seen[ $code ] = true;
			}
			// A timed visit to the other loop's fox belongs in the route, even before a later scoring visit.
			$wrong_loop = 'Fox' === $role && null !== $fox_loop && null !== $punch['time'] &&
				in_array( $phase, array( 'slow', 'fast' ), true ) && $fox_loop !== $phase;

			// Keep recorded checkpoints in route order independently of the scored foxes.
			$route_role = $role;
			if ( ! isset( $roles[ $code ] ) || ( $sprint && null === $transition && 'FinishBeacon' === $role && isset( $punch['label'] ) ) ) {
				// A published spectator label can identify a lone visit to a shared station.
				$reported_role = self::control_role( null, $punch['label'] ?? $code, true, true );
				if ( 'Fox' !== $reported_role ) {
					$route_role = $reported_role;
				}
			}
			if ( 'SpectatorBeacon' === $route_role || 'FinishBeacon' === $route_role ) {
				if ( ! $extra || null !== $punch['time'] ) {
					$runner['punches'][] = 'SpectatorBeacon' === $route_role ? 'Sp' : 'B';
				}
			} elseif ( $valid_fox || $wrong_loop || ( $sprint && null === $transition && 'Fox' === $role && ! $extra ) ) {
				$runner['punches'][] = $label;
			}

			$time = $punch['time'];
			$leg = null !== $time && null !== $previous && $time >= $previous ? $time - $previous : null;
			$rank = $punch['rank'] ?? null;
			$runner['score_legs'][] = array(
				'from' => $punch['from'] ?? $from, 'to' => $label, 'cum' => $time, 'leg' => $punch['leg'] ?? $leg,
				'leg_rank' => $rank, 'leg_count' => null, 'phase' => $phase, 'extra' => $extra,
				'status' => $extra ? ( ( $punch['public_status'] ?? '' ) ?: __( 'Additional', 'iofxmlresults' ) ) : '',
				'key' => ! $extra && $from_valid && $leg > 0 && $from_key !== $key ? serialize( array( $from_key, $key ) ) : null,
			);
			// Skip off-course punches here while keeping gaps for unmapped course controls.
			if ( null !== $map && ( ! $extra || isset( $allowed[ $code ] ) ) ) {
				$runner['route_points'][] = self::point( $map['controls'][ $code ] ?? null, 'control', $label, $phase );
			}
			$from = $label;
			$from_key = $key;
			$from_valid = ! $extra;
			$previous = $time;
		}
		if ( $runner['finished'] && null !== $runner['elapsed_sec'] ) {
			$time = $runner['elapsed_sec'];
			$leg = null !== $previous && $time >= $previous ? $time - $previous : null;
			$phase = $sprint && null !== $transition ? 'finish' : '';
			$runner['score_legs'][] = array(
				'from' => $runner['finish_split']['from'] ?? $from, 'to' => __( 'Finish', 'iofxmlresults' ),
				'cum' => self::seconds( $runner['finish_split']['cumulativeTime'] ?? '' ) ?? $time,
				'leg' => self::seconds( $runner['finish_split']['legTime'] ?? '' ) ?? $leg,
				'leg_rank' => self::integer( $runner['finish_split']['legPlace'] ?? null ), 'leg_count' => null, 'phase' => $phase, 'extra' => false, 'status' => '',
				'key' => $from_valid && $leg > 0 && $observations ? serialize( array( $from_key, array( 'finish' ) ) ) : null,
			);
			if ( null !== $map ) {
				$runner['route_points'][] = self::point( $map['finish'], 'finish', 'Finish', $phase );
			}
		}
		$derived = $has_beacon && ( in_array( $format, array( 'classic', 'foxoring' ), true ) || ( $sprint && null !== $transition && $loops ) );
		$runner['points'] = $runner['points'] ?? ( $derived && $observations ? count( $seen ) : null );
		unset( $runner['observations'] );
	}

	/** Classify visits, retaining both punches at a station shared by spectator and finish. */
	private static function sprint_phases( array $observations, array $course, array $roles ) {
		$loops = $spectators = $beacons = array();
		$before_spectator = true;
		$has_separate = in_array( 'SpectatorBeacon', $roles, true );
		$fast_labels = array();
		foreach ( $course as $code => $visit ) {
			if ( 'Fox' === $visit['role'] && preg_match( '/^(?:FOX )?(?:[1-9]\d* ?F|F ?[1-9]\d*|FAST (?:FOX )?[1-9]\d*)$/D', self::label( $visit['label'] ) ) ) {
				$fast_labels[ $code ] = true;
			}
		}
		foreach ( $roles as $code => $role ) {
			if ( 'SpectatorBeacon' === $role ) {
				$spectators[ $code ] = true;
				$before_spectator = false;
			} elseif ( 'FinishBeacon' === $role ) {
				$beacons[ $code ] = true;
			} elseif ( $fast_labels || $has_separate ) {
				$loops[ $code ] = ( $fast_labels ? isset( $fast_labels[ $code ] ) : ! $before_spectator ) ? 'fast' : 'slow';
			}
		}
		if ( ! $has_separate && ! in_array( 'fast', $loops, true ) ) {
			return array();
		}
		$transition = $beacon = null;
		$fast_after_transition = false;
		foreach ( $observations as $index => $punch ) {
			$code = $punch['code'];
			if ( null === $transition && isset( ( $has_separate ? $spectators : $beacons )[ $code ] ) && 'Additional' !== $punch['status'] && null !== $punch['time'] ) {
				$transition = $index;
			} elseif ( null !== $transition && $index > $transition && 'fast' === ( $loops[ $code ] ?? '' ) && null !== $punch['time'] ) {
				$fast_after_transition = true;
			} elseif ( null !== $transition && $index === count( $observations ) - 1 && isset( $beacons[ $code ] ) &&
				( $has_separate || $fast_after_transition ) && null !== $punch['time'] ) {
				$beacon = $index;
			}
		}
		// Without a fast visit following a shared beacon, its purpose is ambiguous.
		if ( null === $transition || ( ! $has_separate && ! $fast_after_transition ) ) {
			return array();
		}
		return array( 'transition' => $transition, 'beacon' => $beacon, 'loops' => $loops );
	}

	private static function point( $coords, $type, $code, $phase ) {
		if ( ! isset( $coords['x'], $coords['y'] ) || ! is_finite( $coords['x'] ) || ! is_finite( $coords['y'] ) ) {
			return null;
		}
		return array( 'type' => $type, 'code' => $code, 'phase' => $phase ) + $coords;
	}

	private static function rank_legs( array &$runners ) {
		$groups = array();
		foreach ( $runners as $runner_index => $runner ) {
			foreach ( $runner['score_legs'] as $leg_index => $leg ) {
				if ( null !== $leg['key'] ) {
					$groups[ $leg['key'] ][] = array( $runner_index, $leg_index, $leg['leg'] );
				}
			}
		}
		foreach ( $groups as $group ) {
			usort( $group, static function ( $a, $b ) { return $a[2] <=> $b[2]; } );
			$rank = 0;
			$prior = null;
			foreach ( $group as $index => list( $runner_index, $leg_index, $time ) ) {
				if ( $time !== $prior ) {
					$rank = $index + 1;
				}
				$runners[ $runner_index ]['score_legs'][ $leg_index ]['leg_rank'] = $rank;
				$runners[ $runner_index ]['score_legs'][ $leg_index ]['leg_count'] = count( $group );
				$prior = $time;
			}
		}
	}

	public static function format_label( $format ) {
		$labels = array(
			'classic' => __( 'Radio-O Classic', 'iofxmlresults' ),
			'foxoring' => __( 'Radio-O Foxoring', 'iofxmlresults' ),
			'sprint' => __( 'Radio-O Sprint', 'iofxmlresults' ),
		);
		return $labels[ $format ] ?? __( 'Radio-O', 'iofxmlresults' );
	}

	public static function phase_label( $phase ) {
		$labels = array(
			'slow' => __( 'Slow loop', 'iofxmlresults' ),
			'fast' => __( 'Fast loop', 'iofxmlresults' ),
			'finish' => __( 'Finish', 'iofxmlresults' ),
		);
		return $labels[ $phase ] ?? __( 'Route', 'iofxmlresults' );
	}
}
