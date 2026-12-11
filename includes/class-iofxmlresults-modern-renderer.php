<?php
/**
 * Searchable XML and Radio-Oracle results. Both the shortcode and the dynamic block use this view.
 *
 * @package IOFXMLResults
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_Modern_Renderer extends IOFXMLResults_Renderer {

	public static function results( array $data, array $args ) {
		if ( ! $args['show_splits'] && ! $args['show_results'] ) {
			return '';
		}
		$publication = $args['publication'] ?? null;
		$classes = $publication ? array_map( array( self::class, 'published_category' ), $publication->categories ) : $data['classes'];
		if ( ! empty( $args['radio_presentation'] ) ) {
			foreach ( $classes as $i => &$class ) {
				$category = $publication->categories[ $i ] ?? null;
				$index = $category ? IOFXMLResults_Publication::class_index( $category, $data['classes'] ) : $i;
				$course = $args['radio_courses'][ $index ] ?? array();
				$format = $args['radio_presentation'];
				if ( 'auto' === $format || 'radio' === $format ) {
					$roles = array_column( $course['visits'] ?? array(), 'role' );
					$format = IOFXMLResults_Radio::format( $publication );
					// An assigned point value is stronger evidence of Score-O than a control name is of radio-O.
					if ( '' === $format && empty( $course['scored_course'] ) && in_array( 'FinishBeacon', $roles, true ) ) {
						$format = in_array( 'SpectatorBeacon', $roles, true ) ? 'sprint' : 'radio';
					}
					if ( '' === $format && 'radio' === $args['radio_presentation'] ) {
						$format = 'radio';
					}
				}
				if ( '' !== $format ) {
					$class = array_replace( $class, IOFXMLResults_Radio::build( $class['name'], $format, $course, $class['runners'], $category->results ?? null ) );
				}
			}
			unset( $class );
		}
		$classes = self::with_diagrams( $classes, $args['diagrams'] ?? array(), $data['classes'], $publication );
		// Keep a gallery link unless its image actually appears in a displayed category.
		$shown = array_column( array_column( $classes, 'diagram' ), 'image' );
		if ( $shown && ! empty( $args['assets'] ) ) {
			$args['assets'] = array_filter( $args['assets'], static function ( $asset ) use ( $shown ) {
				return ! $asset['image'] || ! in_array( $asset['url'], $shown, true );
			} );
		}
		$count   = array_sum( array_map( 'count', array_column( $classes, 'runners' ) ) );
		$title   = $data['event_name'];
		$si_droid = 1 === preg_match( '/^SI-Droid Event(?: [0-9.]+)?$/D', $data['creator'] ?? '' );
		ob_start();
		?>
		<section class="iofxmlresults-modern alignwide" aria-label="<?php echo esc_attr( $title ); ?>">
			<?php if ( $publication ) : ?><iof-published-results><?php endif; ?>
			<header class="iof-event-header">
				<div><h2><?php echo esc_html( $title ); ?></h2>
				<?php if ( '' !== $data['event_date'] ) : ?>
					<time><?php echo esc_html( $data['event_date'] ); ?></time>
				<?php endif; ?></div>
				<?php if ( ! empty( $args['xml_url'] ) ) : ?>
					<a class="iof-download" href="<?php echo esc_url( $args['xml_url'] ); ?>" download><?php esc_html_e( 'Download XML file', 'iofxmlresults' ); ?></a>
				<?php endif; ?>
			</header>
			<dl class="iof-counts">
				<div><dt><?php echo $publication ? esc_html__( 'Published results', 'iofxmlresults' ) : esc_html__( 'Entrants', 'iofxmlresults' ); ?></dt><dd><?php echo (int) $count; ?></dd></div>
				<div><dt><?php echo $publication ? esc_html__( 'Categories', 'iofxmlresults' ) : esc_html__( 'Classes', 'iofxmlresults' ); ?></dt><dd><?php echo count( $classes ); ?></dd></div>
			</dl>
			<?php if ( ! empty( $publication->publicationNotice ) ) : ?>
				<p class="iof-publication-notice"><?php echo esc_html( $publication->publicationNotice ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $args['assets'] ) ) : ?>
				<nav class="iof-artifacts" aria-label="<?php esc_attr_e( 'Event files', 'iofxmlresults' ); ?>">
				<?php foreach ( $args['assets'] as $asset ) : ?>
					<?php if ( ! empty( $asset['image_only'] ) ) : ?>
						<img src="<?php echo esc_url( $asset['url'] ); ?>" alt="<?php echo esc_attr( $asset['label'] ); ?>" loading="lazy">
					<?php else : ?><a href="<?php echo esc_url( $asset['url'] ); ?>"><?php if ( $asset['image'] ) : ?>
						<img src="<?php echo esc_url( $asset['url'] ); ?>" alt="" loading="lazy">
					<?php endif; ?><?php echo esc_html( $asset['label'] ); ?></a><?php endif; ?>
				<?php endforeach; ?></nav>
			<?php endif; ?>
			<div class="iof-panel">
				<div class="iof-panel-heading">
					<h3><?php echo $args['show_results'] ? esc_html__( 'Results', 'iofxmlresults' ) : esc_html__( 'Split times', 'iofxmlresults' ); ?></h3>
					<div class="iof-filter" hidden>
						<input type="search" aria-label="<?php esc_attr_e( 'Filter results', 'iofxmlresults' ); ?>" placeholder="<?php esc_attr_e( 'Filter results', 'iofxmlresults' ); ?>">
						<button type="button" class="iof-clear"><?php esc_html_e( 'Clear filter', 'iofxmlresults' ); ?></button>
					</div>
				</div>
				<p class="iof-empty" role="status" hidden><?php esc_html_e( 'No matching results.', 'iofxmlresults' ); ?></p>
				<?php if ( $publication && 0 === $count ) : ?>
					<p><?php esc_html_e( 'No published results yet.', 'iofxmlresults' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $classes as $class ) : ?>
					<?php self::category( $class, $args, $si_droid ); ?>
				<?php endforeach; ?>
			</div>
			<?php if ( $args['show_results'] && isset( $publication->awards ) ) { self::awards( $publication->awards ); } ?>
			<?php if ( $publication ) : ?></iof-published-results><?php endif; ?>
		</section>
		<?php
		return ob_get_clean();
	}

	/** Map only the publication's own rows into the common table and disclosure controls. */
	private static function published_category( $category ) {
		$runners = array();
		foreach ( $category->results as $row ) {
			$runners[] = array(
				'name' => $row->competitor, 'position' => $row->place, 'bib' => $row->bib,
				'club' => '', 'card' => '', 'status' => $row->status, 'published' => $row,
			);
		}
		return array( 'name' => ! empty( $category->heading ) ? $category->heading : $category->name, 'course_order' => 'published', 'runners' => $runners );
	}

	private static function awards( $awards ) {
		$groups = array( 'usaAwards' => __( 'National awards', 'iofxmlresults' ), 'region2Awards' => __( 'Region 2 awards', 'iofxmlresults' ) );
		$fields = array(
			'awardLevel' => __( 'Award', 'iofxmlresults' ), 'awardPlace' => __( 'Award place', 'iofxmlresults' ),
			'overallPlace' => __( 'Overall place', 'iofxmlresults' ), 'competitor' => __( 'Competitor', 'iofxmlresults' ),
			'club' => __( 'Club', 'iofxmlresults' ), 'personId' => __( 'Person ID', 'iofxmlresults' ),
			'points' => __( 'Points', 'iofxmlresults' ), 'runtime' => __( 'Runtime', 'iofxmlresults' ),
		);
		foreach ( $groups as $key => $title ) {
			$categories = array_filter( $awards->$key, static function ( $category ) { return ! empty( $category->winners ); } );
			if ( ! $categories ) {
				continue;
			}
			?>
			<section class="iof-panel iof-awards"><h3><?php echo esc_html( $title ); ?></h3>
			<?php foreach ( $categories as $category ) : ?>
				<h4><?php echo esc_html( $category->name ); ?></h4>
				<table class="iof-standings" aria-label="<?php echo esc_attr( $title . ' — ' . $category->name ); ?>">
					<thead><tr><?php foreach ( $fields as $label ) : ?><th scope="col"><?php echo esc_html( $label ); ?></th><?php endforeach; ?></tr></thead>
					<tbody><?php foreach ( $category->winners as $winner ) : ?><tr class="iof-award-row"><?php
						foreach ( $fields as $field => $label ) {
							self::cell( $label, $winner->$field );
						}
					?></tr><?php endforeach; ?></tbody>
				</table>
			<?php endforeach; ?></section>
			<?php
		}
	}

	private static function category( array $class, array $args, $si_droid ) {
		$radio = isset( $class['radio_format'] );
		$fixed = ! $radio && 'fixed' === $class['course_order'];
		$show_additional = $args['show_additional'];
		// The publication defines a points column. XML supplies one only for classes with scores.
		$published = 'published' === $class['course_order'];
		$has_scores = $radio || $published || (bool) array_filter( array_column( $class['runners'], 'scores' ) );
		$points_label = $radio ? __( 'Foxes scored', 'iofxmlresults' ) : __( 'Points', 'iofxmlresults' );
		$order_label = $radio ? __( 'Route order', 'iofxmlresults' ) : __( 'Punch order', 'iofxmlresults' );
		$columns = $args['show_results'] ? array( __( 'Place', 'iofxmlresults' ) ) : array();
		$columns[] = __( 'Competitor', 'iofxmlresults' );
		if ( $args['show_results'] ) {
			$columns[] = __( 'Status', 'iofxmlresults' );
			if ( $has_scores ) {
				$columns[] = $points_label;
			}
			$columns[] = __( 'Runtime', 'iofxmlresults' );
			$columns[] = $fixed ? __( 'Behind', 'iofxmlresults' ) : $order_label;
		}
		?>
		<section class="iof-category" data-class-name="<?php echo esc_attr( $class['name'] ); ?>"<?php
			if ( isset( $class['diagram_group'] ) ) { printf( ' data-diagram-group="%d"', $class['diagram_group'] ); }
		?>>
			<h4><?php echo esc_html( $class['name'] ); ?> <span>(<?php echo count( $class['runners'] ); ?>)</span></h4>
			<?php if ( $radio ) : ?><p class="iof-course-meta"><?php echo esc_html( IOFXMLResults_Radio::format_label( $class['radio_format'] ) ); ?></p><?php endif; ?>
			<?php if ( $fixed && $class['number_of_controls'] ) : ?>
				<p class="iof-course-meta"><?php
					if ( $class['length_meters'] ) {
						echo esc_html( self::format_km( $class['length_meters'] ) . ' km · ' );
					}
					printf( esc_html__( '%d controls', 'iofxmlresults' ), (int) $class['number_of_controls'] );
				?></p>
			<?php endif; ?>
			<?php IOFXMLResults_Course_Diagram::display( $class['diagram'] ?? null ); ?>
			<table class="iof-standings" aria-label="<?php echo esc_attr( $class['name'] ); ?>">
				<thead><tr><?php foreach ( $columns as $column ) : ?><th scope="col"><?php echo esc_html( $column ); ?></th><?php endforeach; ?></tr></thead>
				<tbody>
				<?php foreach ( $class['runners'] as $runner ) : ?>
					<tr class="iof-result">
						<?php if ( $args['show_results'] ) : ?>
								<?php self::cell( __( 'Place', 'iofxmlresults' ), $radio && $published ? $runner['published']->place : $runner['position'] ); ?>
						<?php endif; ?>
						<td class="iof-competitor" data-label="<?php esc_attr_e( 'Competitor', 'iofxmlresults' ); ?>">
							<span class="iof-static-name"><?php echo esc_html( $runner['name'] ); ?></span>
							<?php if ( $args['show_splits'] ) : ?>
								<button type="button" class="iof-expand" hidden><?php echo esc_html( $runner['name'] ); ?></button>
							<?php endif; ?>
							<?php if ( $args['show_results'] && '' !== $runner['club'] ) : ?><small><?php echo esc_html( $runner['club'] ); ?></small><?php endif; ?>
							<?php if ( $args['show_results'] && '' !== $runner['bib'] ) : ?>
								<small><?php printf( esc_html__( 'Bib %s', 'iofxmlresults' ), esc_html( $runner['bib'] ) ); ?></small>
							<?php endif; ?>
							<?php if ( $args['show_results'] && '' !== $runner['card'] ) : ?><small><?php printf( esc_html__( 'Card %s', 'iofxmlresults' ), esc_html( $runner['card'] ) ); ?></small><?php endif; ?>
						</td>
						<?php if ( $args['show_results'] ) : ?>
							<?php self::cell( __( 'Status', 'iofxmlresults' ), $published ? $runner['status'] : ( 'OK' === $runner['status'] ? 'OK' : self::format_runner_result_time( $runner ) ) ); ?>
							<?php if ( $published ) : ?>
								<?php self::cell( $points_label, $runner['published']->points ); ?>
							<?php elseif ( $radio ) : ?>
								<?php self::cell( $points_label, $runner['points'] ); ?>
							<?php elseif ( $has_scores ) : ?>
								<td data-label="<?php esc_attr_e( 'Points', 'iofxmlresults' ); ?>"><?php
								if ( ! $runner['scores'] ) {
									echo '–';
								}
								foreach ( self::display_scores( $runner['scores'], $si_droid ) as $score ) {
									$label = null === $score['type'] ? $score['value'] : $score['type'] . ' ' . $score['value'];
									echo '<span class="iof-score">' . esc_html( $label ) . '</span>';
								}
								?></td>
							<?php endif; ?>
							<?php self::cell( __( 'Runtime', 'iofxmlresults' ), $published ? $runner['published']->runtime : self::time( $runner['time_sec'] ) ); ?>
							<?php if ( $radio ) : ?>
								<?php self::cell( $order_label, $runner['punches'] ? implode( ', ', $runner['punches'] ) : null ); ?>
							<?php elseif ( $published ) : ?>
								<?php self::cell( __( 'Punch order', 'iofxmlresults' ), $runner['published']->punches ); ?>
							<?php elseif ( $fixed ) : ?>
								<?php self::cell( __( 'Behind', 'iofxmlresults' ), $runner['behind_sec'] > 0 ? '+' . self::time( $runner['behind_sec'] ) : null ); ?>
							<?php else : ?>
								<?php
								$codes = array();
								foreach ( $runner['punch_order'] as $index ) {
									$split = $runner['splits'][ $index ];
									if ( $show_additional || 'Additional' !== $split['status'] ) {
										$codes[] = $split['code'];
									}
								}
								?>
								<?php self::cell( __( 'Punch order', 'iofxmlresults' ), $codes ? implode( ' → ', $codes ) : null ); ?>
							<?php endif; ?>
						<?php endif; ?>
					</tr>
					<?php if ( $args['show_splits'] ) : ?>
						<tr class="iof-detail"><td colspan="<?php echo count( $columns ); ?>">
							<?php if ( $radio ) : ?>
								<?php self::radio_details( $runner, $class['course_map'], $show_additional ); ?>
							<?php else : ?>
							<?php self::runner_splits( $runner, $fixed, $class['controls'] ?? array(), $show_additional ); ?>
							<?php if ( ! empty( $runner['route_points'] ) ) : ?>
								<div class="iofxmlresults-score-route-svg">
									<?php echo self::render_score_route_svg( $runner['route_points'], $runner['name'], $class['course_map']['true_north'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</div>
							<?php endif; ?>
							<?php endif; ?>
						</td></tr>
					<?php endif; ?>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $fixed && $args['show_splits'] && $class['controls'] ) : ?>
				<div class="iof-comparison iofxmlresults-container"><h5><?php esc_html_e( 'Course comparison', 'iofxmlresults' ); ?></h5>
				<?php self::render_splits_section( '', '', array( $class ), false, false, $show_additional ); ?></div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * SI-Droid's native standings subtract Penalty from Score. Keep both source
	 * fields. Other exporters can use the same labels with different meanings.
	 */
	private static function display_scores( array $scores, $si_droid ) {
		if ( ! $si_droid || 2 !== count( $scores ) ) {
			return $scores;
		}
		$values = array_column( $scores, 'value', 'type' );
		if ( ! isset( $values['Score'], $values['Penalty'] ) ) {
			return $scores;
		}
		$options = array( 'options' => array( 'min_range' => 0 ) );
		$gross   = filter_var( $values['Score'], FILTER_VALIDATE_INT, $options );
		$penalty = filter_var( $values['Penalty'], FILTER_VALIDATE_INT, $options );
		// Outside the verified scoring convention, leave the original fields visible.
		if ( false !== $gross && false !== $penalty && $penalty <= $gross ) {
			array_unshift( $scores, array( 'type' => __( 'Net', 'iofxmlresults' ), 'value' => $gross - $penalty ) );
		}
		return $scores;
	}

	private static function cell( $label, $value ) {
		printf( '<td data-label="%s">%s</td>', esc_attr( $label ), esc_html( null === $value ? '–' : (string) $value ) );
	}

	/** Long races use hours. Preserve exported fractions without binary rounding artifacts. */
	private static function time( $value ) {
		if ( null === $value ) {
			return null;
		}
		$whole = (int) $value;
		$base  = $whole < 3600 ? self::format_seconds( $whole ) : sprintf( '%d:%02d:%02d', intdiv( $whole, 3600 ), intdiv( $whole % 3600, 60 ), $whole % 60 );
		$fraction = rtrim( explode( '.', number_format( $value, 9, '.', '' ) )[1], '0' );
		return '' === $fraction ? $base : $base . '.' . $fraction;
	}

	private static function runner_splits( array $runner, $fixed, array $controls, $show_additional ) {
		$start  = __( 'Start', 'iofxmlresults' );
		$finish = __( 'Finish', 'iofxmlresults' );
		$rows   = array();
		if ( isset( $runner['published'] ) ) {
			foreach ( $runner['published']->splits as $split ) {
				$rows[] = array( $split->from, $split->control, $split->status, $split->legTime, $split->cumulativeTime, '' === $split->legPlace ? null : $split->legPlace );
			}
		} elseif ( $fixed ) {
			$from = $start;
			foreach ( $runner['legs'] as $i => $leg ) {
				$split = null === $leg['split_index']
					? array( 'code' => $controls[ $i ]['code'], 'status' => 'Missing', 'time_sec' => null )
					: $runner['splits'][ $leg['split_index'] ];
				$to = ( $i + 1 ) . ' (' . $split['code'] . ')';
				$rows[] = array( $from, $to, $split['status'], $leg['leg'], $split['time_sec'], $leg['leg_rank'] ?? null );
				$from = $to;
			}
			if ( null !== $runner['finish_cum'] ) {
				$rows[] = array( $from, $finish, '–', $runner['finish_leg'], $runner['finish_cum'], $runner['finish_leg_rank'] ?? null );
			}
		} else {
			foreach ( $runner['directed_legs'] as $leg ) {
				$from = null === $leg['from_split'] ? $start : $runner['splits'][ $leg['from_split'] ]['code'];
				$to   = null === $leg['to_split'] ? null : $runner['splits'][ $leg['to_split'] ];
				if ( $show_additional || 'Additional' !== ( $to['status'] ?? '' ) ) {
					$rows[] = array( $from, $to['code'] ?? $finish, $to['status'] ?? '–', $leg['seconds'], null === $to ? $runner['finish_cum'] : $to['time_sec'], $leg['rank'] );
				}
			}
			// Missing XML records occupy no observed leg. Keep them visible without inventing a predecessor.
			foreach ( $runner['splits'] as $split ) {
				if ( 'Missing' === $split['status'] ) {
					$rows[] = array( null, $split['code'], 'Missing', null, null, null );
				}
			}
		}
		if ( $show_additional && ( $fixed || isset( $runner['score_legs'] ) ) ) {
			foreach ( $runner['additional_splits'] as $split ) {
				$rows[] = array( null, $split['code'], 'Additional', null, $split['time'], null );
			}
		}
		self::split_table( $runner['name'], $rows, isset( $runner['published'] ) );
	}

	private static function radio_details( array $runner, $map, $show_additional ) {
		$rows = array();
		foreach ( $runner['score_legs'] as $leg ) {
			if ( $show_additional || ! $leg['extra'] ) {
				$rows[] = array( $leg['from'], $leg['to'], $leg['status'] ?: '–', $leg['leg'], $leg['cum'], $leg['leg_rank'], $leg['phase'] );
			}
		}
		self::split_table( $runner['name'], $rows, false );
		if ( $runner['missing_punches'] ) {
			/* translators: %s: comma-separated list of missed controls */
			echo '<p>' . esc_html( sprintf( __( 'Missing punches: %s', 'iofxmlresults' ), implode( ', ', $runner['missing_punches'] ) ) ) . '</p>';
		}
		$points = array_filter( $runner['route_points'] );
		if ( count( $points ) >= 2 ) {
			echo '<figure class="iof-runner-route">' . self::render_score_route_svg( $runner['route_points'], $runner['name'], ! empty( $map['true_north'] ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the SVG renderer.
			if ( in_array( 'fast', array_column( $points, 'phase' ), true ) ) {
				echo '<figcaption>' . esc_html__( 'Slow loop (solid), fast loop (dashed), finish (dotted)', 'iofxmlresults' ) . '</figcaption>';
			}
			echo '</figure>';
		}
	}

	private static function split_table( $name, array $rows, $published ) {
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No split details available.', 'iofxmlresults' ) . '</p>';
			return;
		}
		$labels = array( __( 'From', 'iofxmlresults' ), __( 'Control', 'iofxmlresults' ), __( 'Status', 'iofxmlresults' ), __( 'Leg time', 'iofxmlresults' ), __( 'Total', 'iofxmlresults' ), __( 'Leg place', 'iofxmlresults' ) );
		?>
		<table class="iof-leg-table"><caption><?php printf( esc_html__( 'Splits for %s', 'iofxmlresults' ), esc_html( $name ) ); ?></caption>
			<thead><tr><?php foreach ( $labels as $label ) : ?><th scope="col"><?php echo esc_html( $label ); ?></th><?php endforeach; ?></tr></thead>
			<tbody><?php $phase = ''; foreach ( $rows as $row ) :
				if ( ! empty( $row[6] ) && $phase !== $row[6] ) {
					$phase = $row[6];
					echo '<tr class="iof-radio-phase"><th colspan="6" scope="row">' . esc_html( IOFXMLResults_Radio::phase_label( $phase ) ) . '</th></tr>';
				}
				?><tr><?php
				if ( ! $published ) {
					$row[3] = self::time( $row[3] );
					$row[4] = self::time( $row[4] );
				}
				foreach ( $labels as $index => $label ) {
					self::cell( $label, $row[ $index ] );
				}
			?></tr><?php endforeach; ?></tbody>
		</table>
		<?php
	}
}
