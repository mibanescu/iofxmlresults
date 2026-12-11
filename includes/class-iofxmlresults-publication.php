<?php
/** Reader for Radio-Oracle's event-page public-results.json. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Publication {
	/**
	 * The two exports share a race name and local scheduled start. Competitors,
	 * categories and even the number of finishers can differ between snapshots.
	 */
	public static function parse( $json, array $xml ) {
		// Keep JSON objects distinct from lists, including empty ones.
		$publication = json_decode( $json );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return new WP_Error( 'iof_public_json', __( 'Invalid JSON in the public results file.', 'iofxmlresults' ) );
		}
		if ( ! self::strings( $publication->event ?? null, array( 'name', 'start' ) ) ||
			! is_int( $publication->resultCount ?? null ) || ! is_array( $publication->categories ?? null ) ) {
			return self::incompatible();
		}
		$start = self::local_start( $publication->event->start );
		if ( null === $start || $start !== self::local_start( $xml['event_start'] ?? '' ) ||
			'' === trim( $publication->event->name ) || trim( $publication->event->name ) !== $xml['event_name'] ) {
			return new WP_Error( 'iof_public_event', __( 'The public results event name or start does not match the XML.', 'iofxmlresults' ) );
		}
		if ( ! is_string( $publication->publicationNotice ?? '' ) || ! self::awards_valid( $publication->awards ?? null ) ) {
			return self::incompatible();
		}
		$count = 0;
		foreach ( $publication->categories as $category ) {
			if ( ! self::strings( $category, array( 'name' ) ) || ! is_array( $category->results ?? null ) ||
				! is_string( $category->heading ?? '' ) ) {
				return self::incompatible();
			}
			foreach ( $category->results as $result ) {
				if ( ! self::strings( $result, array( 'place', 'bib', 'competitor', 'status', 'points', 'runtime', 'punches' ) ) ||
					! is_array( $result->splits ?? null ) ) {
					return self::incompatible();
				}
				foreach ( $result->splits as $split ) {
					if ( ! self::strings( $split, array( 'from', 'control', 'status', 'legTime', 'cumulativeTime', 'legPlace' ) ) ) {
						return self::incompatible();
					}
				}
			}
			$count += count( $category->results );
		}
		return $count === $publication->resultCount ? $publication : self::incompatible();
	}

	/** The publication can omit, reorder or decorate XML classes. Its heading is presentation text. */
	public static function class_index( $category, $classes ) {
		$matches = array_keys( array_column( $classes, 'name' ), $category->name, true );
		if ( ! empty( $category->id ) ) {
			$ids = array_keys( array_column( $classes, 'class_id' ), $category->id, true );
			$matches = $ids ?: $matches;
		}
		return 1 === count( $matches ) ? $matches[0] : null;
	}

	private static function incompatible() {
		return new WP_Error( 'iof_public_format', __( 'Select a complete Radio-Oracle event-page public-results.json with event identity and published categories.', 'iofxmlresults' ) );
	}

	private static function strings( $object, array $fields ) {
		foreach ( $fields as $field ) {
			if ( ! is_string( $object->$field ?? null ) ) {
				return false;
			}
		}
		return true;
	}

	private static function awards_valid( $awards ) {
		if ( null === $awards ) {
			return true;
		}
		foreach ( array( 'usaAwards', 'region2Awards' ) as $scope ) {
			if ( ! is_array( $awards->$scope ?? null ) ) {
				return false;
			}
			foreach ( $awards->$scope as $category ) {
				if ( ! self::strings( $category, array( 'name' ) ) || ! is_array( $category->winners ?? null ) ) {
					return false;
				}
				foreach ( $category->winners as $winner ) {
					if ( ! self::strings( $winner, array( 'awardLevel', 'awardPlace', 'overallPlace', 'competitor', 'club', 'personId', 'points', 'runtime' ) ) ) {
						return false;
					}
				}
			}
		}
		return true;
	}

	// Radio-Oracle exports local ISO dates and times; seconds and trailing fractional zeros are optional.
	private static function local_start( $value ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})[ T]([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d)(?:\.(\d{1,9}))?)?$/D', trim( $value ), $parts ) ||
			! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return null;
		}
		return $parts[1] . $parts[2] . $parts[3] . $parts[4] . $parts[5] . ( $parts[6] ?? '00' ) . rtrim( $parts[7] ?? '', '0' );
	}
}
