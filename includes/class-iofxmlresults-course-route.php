<?php
/** Course geometry and radio visit ordering in meters, independent of WordPress rendering. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Course_Route {
	// Exact subset search costs O(n² 2^n) per free-order section. Fixed anchors separate sections.
	const MAX_FREE_VISITS = 12;

	public static function distance( $a, $b ) {
		$lat = sin( deg2rad( $b['lat'] - $a['lat'] ) / 2 );
		$lng = sin( deg2rad( $b['lng'] - $a['lng'] ) / 2 );
		$h = $lat * $lat + cos( deg2rad( $a['lat'] ) ) * cos( deg2rad( $b['lat'] ) ) * $lng * $lng;
		return 12742000 * asin( sqrt( min( 1, max( 0, $h ) ) ) );
	}

	public static function plan( $visits, $type, $explicit, $profiles, $published_length, $published_climb, $published_order = '' ) {
		$result = array( 'visits' => $visits, 'type' => $type, 'length' => null, 'climb' => null, 'effective' => null,
			'basis' => '', 'notice' => '', 'straight' => false, 'draw' => 'score' !== $type );
		if ( 'score' === $type ) {
			return $result;
		}

		$last = count( $visits ) - 1;
		$sections = array();
		$anchor = 0;
		$variable = false;
		for ( $i = 1; $i <= $last; ++$i ) {
			if ( $i === $last || ! $visits[ $i ]['free'] ) {
				$sections[] = array( $anchor, $i );
				$variable = $variable || $i - $anchor > 2;
				$anchor = $i;
			}
		}
		if ( 'regular' === $type ) {
			$result['length'] = $published_length;
			$result['climb'] = $published_climb ?? ( $variable ? null : self::route_climb( $visits, $profiles ) );
			if ( null === $published_length && ! $variable ) {
				$result['length'] = self::total_distance( $visits );
				$result['straight'] = true;
			}
			return $result;
		}

		$order_text = '' !== $explicit ? $explicit : $published_order;
		if ( '' !== $order_text ) {
			$order = self::explicit_order( $order_text, $visits, $sections );
			if ( ! $order ) {
				$result['draw'] = false;
				$result['notice'] = __( 'The supplied ideal order does not match the assigned visits and fixed checkpoints.', 'iofxmlresults' );
				return $result;
			}
			$result['basis'] = __( 'Supplied ideal route', 'iofxmlresults' );
		} else {
			$use_climb = ! empty( $profiles );
			$estimated = false;
			foreach ( $sections as list( $from, $to ) ) {
				$estimated = $estimated || $to - $from - 1 > self::MAX_FREE_VISITS;
				// All feasible alternatives must use the same cost basis, including the two anchor legs.
				for ( $i = $from; $i < $to && $use_climb; ++$i ) {
					for ( $j = $from + 1; $j <= $to; ++$j ) {
						if ( $j === $i || ( $i === $from && $j === $to && $to - $from > 1 ) ) {
							continue;
						}
						if ( null === self::leg_climb( $profiles, $visits[ $i ], $visits[ $j ] ) ) {
							$use_climb = false;
							break;
						}
					}
				}
			}
			$order = array( $visits[0] );
			foreach ( $sections as list( $from, $to ) ) {
				$section = array_slice( $visits, $from, $to - $from + 1 );
				foreach ( self::shortest_section( $section, $use_climb ? $profiles : array() ) as $index ) {
					$order[] = $section[ $index ];
				}
				$order[] = $visits[ $to ];
			}
			$result['basis'] = ! $variable ? __( 'Supplied course order', 'iofxmlresults' ) :
				( $use_climb ? __( 'Ideal route by effective length', 'iofxmlresults' ) : __( 'Ideal route by horizontal distance', 'iofxmlresults' ) );
			if ( $estimated ) {
				$result['basis'] = $use_climb ? __( 'Estimated route by effective length', 'iofxmlresults' ) : __( 'Estimated route by horizontal distance', 'iofxmlresults' );
				$result['notice'] = __( 'The large free-order section uses a nearest-neighbor estimate. An organizer can supply the ideal order.', 'iofxmlresults' );
			}
		}
		$result['visits'] = $order;
		// An editor can change the route independently of the XML figures. Measure every leg of that selection.
		$use_published = '' === $explicit && ( '' !== $published_order || ! $variable );
		$result['length'] = $use_published && null !== $published_length ? $published_length : self::total_distance( $order );
		$result['climb'] = $use_published ? $published_climb : null;
		if ( '' === $order_text && $variable && null !== $published_climb ) {
			// IOF's aggregate describes the organizer's expected best route, whose visit order may be absent.
			$result['published_length'] = $published_length;
			$result['published_climb'] = $published_climb;
		}
		if ( null === $result['climb'] ) {
			$result['climb'] = self::route_climb( $order, $profiles );
		}
		if ( null !== $result['climb'] ) {
			$result['effective'] = $result['length'] + 10 * $result['climb'];
		}
		return $result;
	}

	private static function total_distance( $visits ) {
		$total = 0.0;
		for ( $i = 1, $count = count( $visits ); $i < $count; ++$i ) {
			$total += self::distance( $visits[ $i - 1 ], $visits[ $i ] );
		}
		return $total;
	}

	private static function route_climb( $visits, $profiles ) {
		$climb = 0.0;
		for ( $i = 1, $n = count( $visits ); $i < $n; ++$i ) {
			$gain = self::leg_climb( $profiles, $visits[ $i - 1 ], $visits[ $i ] );
			if ( null === $gain ) {
				return null;
			}
			$climb += $gain;
		}
		return $climb;
	}

	private static function leg_climb( $profiles, $from, $to ) {
		if ( $from['id'] === $to['id'] ) {
			return 0.0;
		}
		$samples = $profiles[ $from['id'] ][ $to['id'] ] ?? null;
		if ( ! is_array( $samples ) || count( $samples ) < 2 ) {
			return null;
		}
		$previous = null;
		$gain = 0.0;
		foreach ( $samples as $height ) {
			if ( ! is_numeric( $height ) || ! is_finite( (float) $height ) ) {
				return null;
			}
			if ( null !== $previous ) {
				$gain += max( 0, $height - $previous );
			}
			$previous = $height;
		}
		return $gain;
	}

	/** Validate every occurrence, including repeats and fixed transitions, before using an editor's route. */
	private static function explicit_order( $text, $visits, $sections ) {
		$ids = preg_split( '/\s+/', trim( $text ) );
		if ( count( $ids ) !== count( $visits ) - 2 ) {
			return array();
		}
		$order = array( $visits[0] );
		foreach ( $sections as list( $start, $end ) ) {
			$remaining = array_slice( $visits, $start + 1, $end - $start - 1 );
			for ( $i = $start + 1; $i < $end; ++$i ) {
				$index = array_search( $ids[ $i - 1 ], array_column( $remaining, 'id' ), true );
				if ( false === $index ) {
					return array();
				}
				$order[] = $remaining[ $index ];
				array_splice( $remaining, $index, 1 );
			}
			if ( $end < count( $visits ) - 1 && $ids[ $end - 1 ] !== $visits[ $end ]['id'] ) {
				return array();
			}
			$order[] = $visits[ $end ];
		}
		return $order;
	}

	/** Held–Karp path between fixed endpoints. Retain a predecessor for each best subset and last visit. */
	private static function shortest_section( $points, $profiles ) {
		$n = count( $points ) - 2;
		if ( $n < 2 ) {
			return $n ? array( 1 ) : array();
		}
		if ( $n > self::MAX_FREE_VISITS ) {
			// Keep public page memory linear for large Foxoring courses. Never call this estimate an optimum.
			$remaining = array_fill_keys( range( 1, $n ), true );
			$order = array();
			$last = 0;
			while ( $remaining ) {
				$minimum = INF;
				foreach ( $remaining as $i => $unused ) {
					$cost = self::distance( $points[ $last ], $points[ $i ] ) + 10 * ( self::leg_climb( $profiles, $points[ $last ], $points[ $i ] ) ?? 0 );
					if ( $cost < $minimum ) {
						$next = $i;
						$minimum = $cost;
					}
				}
				$order[] = $next;
				unset( $remaining[ $next ] );
				$last = $next;
			}
			return $order;
		}
		$cost = array();
		foreach ( $points as $i => $a ) {
			foreach ( $points as $j => $b ) {
				$cost[ $i ][ $j ] = self::distance( $a, $b ) + 10 * ( self::leg_climb( $profiles, $a, $b ) ?? 0 );
			}
		}
		$best = $parent = array();
		for ( $i = 0; $i < $n; ++$i ) {
			$best[ 1 << $i ][ $i ] = $cost[0][ $i + 1 ];
		}
		$full = ( 1 << $n ) - 1;
		for ( $mask = 1; $mask < $full; ++$mask ) {
			foreach ( $best[ $mask ] as $end => $distance ) {
				for ( $next = 0; $next < $n; ++$next ) {
					$bit = 1 << $next;
					if ( $mask & $bit ) {
						continue;
					}
					$new = $mask | $bit;
					$candidate = $distance + $cost[ $end + 1 ][ $next + 1 ];
					if ( $candidate < ( $best[ $new ][ $next ] ?? INF ) ) {
						$best[ $new ][ $next ] = $candidate;
						$parent[ $new ][ $next ] = $end;
					}
				}
			}
		}
		$minimum = INF;
		foreach ( $best[ $full ] as $end => $distance ) {
			$total = $distance + $cost[ $end + 1 ][ $n + 1 ];
			if ( $total < $minimum ) {
				$minimum = $total;
				$last = $end;
			}
		}
		$order = array();
		while ( $full ) {
			$order[] = $last + 1;
			$previous = $parent[ $full ][ $last ] ?? null;
			$full ^= 1 << $last;
			$last = $previous;
		}
		return array_reverse( $order );
	}
}
