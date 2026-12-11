<?php
/**
 * HTML renderer for IOF XML Results and Split times tables.
 *
 * Matches the table structure and CSS classes used on backwoodsok.org,
 * with a dedicated card/pane layout for Score-O (randomOrder) events.
 *
 * @package IOFXMLResults
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-iofxmlresults-course-diagram.php';

class IOFXMLResults_Renderer {

	/**
	 * Number of controls per row chunk in the fixed-order split-times table.
	 */
	const CONTROLS_PER_ROW = 10;

	/**
	 * Render parsed results data into HTML.
	 *
	 * @param array $data Parsed event/class/runner data.
	 * @param array $args Display options ('show_results' => bool, 'show_splits' => bool, 'show_additional' => bool).
	 * @return string
	 */
	public static function render( array $data, array $args = array() ) {
		$defaults = array(
			'show_results'    => true,
			'show_splits'     => true,
			'show_additional' => true,
		);
		$args     = wp_parse_args( $args, $defaults );

		$event_name = isset( $data['event_name'] ) ? $data['event_name'] : '';
		$event_date = isset( $data['event_date'] ) ? $data['event_date'] : '';
		$classes    = isset( $data['classes'] ) && is_array( $data['classes'] ) ? $data['classes'] : array();

		if ( empty( $classes ) && empty( $args['publication'] ) ) {
			return '<p>' . esc_html__( 'No class results found in XML file.', 'iofxmlresults' ) . '</p>';
		}

		if ( 'modern' === ( $args['layout'] ?? 'classic' ) ) {
			require_once __DIR__ . '/class-iofxmlresults-modern-renderer.php';
			return IOFXMLResults_Modern_Renderer::results( $data, $args );
		}

		$classes = self::with_diagrams( $classes, $args['diagrams'] ?? array() );
		$fixed = array();
		$score = array();
		foreach ( $classes as $class ) {
			if ( ! empty( $class['is_score'] ) ) {
				$score[] = $class;
			} else {
				$fixed[] = $class;
			}
		}

		ob_start();
		echo '<div class="iofxmlresults-container">';

		if ( $fixed && $args['show_results'] ) {
			self::render_results_section( $event_name, $event_date, $fixed );
		}
		if ( $score && ( $args['show_results'] || $args['show_splits'] ) ) {
			self::render_score_section( $event_name, $event_date, $score, $args['show_splits'], $args['show_additional'], $args['show_results'] );
		}
		if ( $fixed && $args['show_splits'] ) {
			self::render_splits_section( $event_name, $event_date, $fixed, true, ! $args['show_results'], $args['show_additional'] );
		}

		echo '</div>';
		return ob_get_clean();
	}

	/** Assign one figure per course in display order, including when a publication reorders its classes. */
	protected static function with_diagrams( $classes, $diagrams, $xml_classes = array(), $publication = null ) {
		if ( ! $diagrams ) {
			return $classes;
		}
		$seen = array();
		foreach ( $classes as $i => $class ) {
			$source = $publication ? IOFXMLResults_Publication::class_index( $publication->categories[ $i ], $xml_classes ) : $i;
			$diagram = $diagrams[ $source ] ?? null;
			if ( ! $diagram ) {
				continue;
			}
			if ( ! isset( $seen[ $diagram['key'] ] ) ) {
				$classes[ $i ]['diagram'] = $diagram;
				$seen[ $diagram['key'] ] = count( $seen ) + 1;
			}
			$classes[ $i ]['diagram_group'] = $seen[ $diagram['key'] ];
		}
		return $classes;
	}

	/**
	 * Render Score-O (randomOrder) classes with Punches column and expandable "Tap for splits" pane.
	 *
	 * @param string $event_name      Event name.
	 * @param string $event_date      Event date.
	 * @param array  $classes         Parsed Score-O classes.
	 * @param bool   $show_splits     Whether to show Punches & "Tap for splits" pane.
	 * @param bool   $show_additional Whether to show additional punches inside the splits pane.
	 * @param bool   $show_results    Whether to show standings columns.
	 */
	private static function render_score_section( $event_name, $event_date, array $classes, $show_splits, $show_additional, $show_results ) {
		static $instance_counter = 0;
		++$instance_counter;
		?>
		<header>
			<h1><?php echo esc_html( $event_name ); ?>,<br />
			<?php echo $show_results ? esc_html__( 'Results', 'iofxmlresults' ) : esc_html__( 'Split times', 'iofxmlresults' ); ?></h1>
			<?php if ( '' !== $event_date ) : ?>
				<h2><?php echo esc_html( $event_date ); ?></h2>
			<?php endif; ?>
		</header>
		<?php
		foreach ( $classes as $c_idx => $class ) :
			$runners      = isset( $class['runners'] ) ? $class['runners'] : array();
			$course_map   = isset( $class['course_map'] ) && is_array( $class['course_map'] ) ? $class['course_map'] : null;
			$runner_count = count( $runners );
			$num_ctrl     = (int) $class['number_of_controls'];
			$has_club     = false;
			$has_score    = false;
			$has_penalty  = false;
			$has_points   = false;

			foreach ( $runners as $runner ) {
				$has_points = $has_points || isset( $runner['points'] );
				if ( '' !== $runner['club'] ) {
					$has_club = true;
				}
				if ( isset( $runner['score'] ) && null !== $runner['score'] ) {
					$has_score = true;
				}
				if ( isset( $runner['penalty'] ) && null !== $runner['penalty'] ) {
					$has_penalty = true;
				}
			}

			$col_count = $show_results ? 3 + (int) $has_club + (int) $has_points + (int) $has_score + (int) $has_penalty : 1;
			if ( $show_splits ) {
				$col_count += 2;
			}
			?>
			<section class="iofxmlresults-score-class">
				<p class="cat-title">
					<span class="category"><?php echo esc_html( $class['name'] ); ?></span><br />
					<span class="controls">
						<?php
						if ( $num_ctrl > 0 ) {
							echo esc_html(
								sprintf(
									/* translators: 1: runner count, 2: control count */
									__( '%1$d Runners, %2$d Controls', 'iofxmlresults' ),
									$runner_count,
									$num_ctrl
								)
							);
						} else {
							echo esc_html(
								sprintf(
									/* translators: %d: runner count */
									__( '%d Runners', 'iofxmlresults' ),
									$runner_count
								)
							);
						}
						?>
					</span>
				</p>
				<?php IOFXMLResults_Course_Diagram::display( $class['diagram'] ?? null ); ?>
				<div class="iofxmlresults-score-wrap">
					<table class="iofxmlresults-score-table">
						<thead>
							<tr>
								<?php if ( $show_results ) : ?><th class="pos"><?php esc_html_e( 'Pl', 'iofxmlresults' ); ?></th><?php endif; ?>
								<th class="name"><?php esc_html_e( 'Name', 'iofxmlresults' ); ?></th>
								<?php if ( $show_results && $has_points ) : ?>
									<th class="points"><?php esc_html_e( 'Points', 'iofxmlresults' ); ?></th>
								<?php endif; ?>
								<?php if ( $show_results && $has_club ) : ?>
									<th class="club"><?php esc_html_e( 'Club', 'iofxmlresults' ); ?></th>
								<?php endif; ?>
								<?php if ( $show_results && $has_score ) : ?>
									<th class="score"><?php esc_html_e( 'Score', 'iofxmlresults' ); ?></th>
								<?php endif; ?>
								<?php if ( $show_results && $has_penalty ) : ?>
									<th class="penalty"><?php esc_html_e( 'Penalty', 'iofxmlresults' ); ?></th>
								<?php endif; ?>
								<?php if ( $show_results ) : ?><th class="time"><?php esc_html_e( 'Time', 'iofxmlresults' ); ?></th><?php endif; ?>
								<?php if ( $show_splits ) : ?>
									<th class="splits-action"><?php esc_html_e( 'Splits', 'iofxmlresults' ); ?></th>
									<th class="punches"><?php esc_html_e( 'Punches', 'iofxmlresults' ); ?></th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $runners as $r_idx => $runner ) : ?>
							<?php
							$pos_display  = ( 'OK' === $runner['status'] && null !== $runner['position'] ) ? (string) $runner['position'] : '&#8211;';
							$time_display = self::format_runner_result_time( $runner );
							$punches      = isset( $runner['punches'] ) ? $runner['punches'] : array();
							$score_legs   = isset( $runner['score_legs'] ) ? $runner['score_legs'] : array();
							$route_points = isset( $runner['route_points'] ) && is_array( $runner['route_points'] ) ? $runner['route_points'] : array();
							$pane_id      = 'iofxmlresults-splits-pane-' . $instance_counter . '-' . $c_idx . '-' . $r_idx;
							$row_parity   = ( 0 === ( $r_idx % 2 ) ) ? 'iofxmlresults-row-odd' : 'iofxmlresults-row-even';
							$points_val   = isset( $runner['points'] ) ? $runner['points'] : null;
							$hover_label = sprintf(
								/* translators: %s: participant name */
								__( 'Show leg splits and leg places for %s', 'iofxmlresults' ),
								$runner['name']
							);
							?>
							<tr class="iofxmlresults-score-row <?php echo esc_attr( $row_parity ); ?>">
								<?php if ( $show_results ) : ?><td class="pos"><?php echo $pos_display; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td><?php endif; ?>
								<td class="name"><?php echo esc_html( $runner['name'] ); ?></td>
								<?php if ( $show_results && $has_points ) : ?>
									<td class="points"><?php echo null !== $points_val ? esc_html( (string) $points_val ) : '&#8211;'; ?></td>
								<?php endif; ?>
								<?php if ( $show_results && $has_club ) : ?>
									<td class="club"><?php echo '' !== $runner['club'] ? esc_html( $runner['club'] ) : '&nbsp;'; ?></td>
								<?php endif; ?>
								<?php if ( $show_results && $has_score ) : ?>
									<td class="score"><?php echo ( isset( $runner['score'] ) && null !== $runner['score'] ) ? esc_html( (string) $runner['score'] ) : '&#8211;'; ?></td>
								<?php endif; ?>
								<?php if ( $show_results && $has_penalty ) : ?>
									<td class="penalty"><?php echo ( isset( $runner['penalty'] ) && null !== $runner['penalty'] && 0 != $runner['penalty'] ) ? esc_html( (string) $runner['penalty'] ) : ''; ?></td>
								<?php endif; ?>
								<?php if ( $show_results ) : ?><td class="time"><?php echo esc_html( $time_display ); ?></td><?php endif; ?>
								<?php if ( $show_splits ) : ?>
									<td class="splits-action">
										<?php if ( ! empty( $score_legs ) ) : ?>
											<button
												type="button"
												class="iofxmlresults-tap-splits"
												aria-expanded="false"
												aria-controls="<?php echo esc_attr( $pane_id ); ?>"
												title="<?php echo esc_attr( $hover_label ); ?>"
												alt="<?php echo esc_attr( $hover_label ); ?>"
												data-open-label="<?php echo esc_attr__( 'Tap here', 'iofxmlresults' ); ?>"
												data-close-label="<?php echo esc_attr__( 'Hide splits', 'iofxmlresults' ); ?>"
											><?php esc_html_e( 'Tap here', 'iofxmlresults' ); ?></button>
										<?php else : ?>
											&#8211;
										<?php endif; ?>
									</td>
									<td class="punches">
										<?php if ( ! empty( $punches ) ) : ?>
											<span class="iofxmlresults-punch-list"><?php echo esc_html( implode( ', ', $punches ) ); ?></span>
										<?php else : ?>
											&#8211;
										<?php endif; ?>
									</td>
								<?php endif; ?>
							</tr>
							<?php if ( $show_splits && ! empty( $score_legs ) ) : ?>
								<tr id="<?php echo esc_attr( $pane_id ); ?>" class="iofxmlresults-score-splits-row" hidden>
									<td colspan="<?php echo esc_attr( (string) $col_count ); ?>">
										<div class="iofxmlresults-score-splits-pane">
											<div class="iofxmlresults-score-splits-header">
												<strong><?php echo esc_html( $runner['name'] ); ?></strong>
												<span><?php echo esc_html( $time_display ); ?></span>
												<span>
													<?php
													echo esc_html(
														sprintf(
															/* translators: %d: number of controls punched */
															__( '(%d controls)', 'iofxmlresults' ),
															count( $punches )
														)
													);
													?>
												</span>
											</div>
											<div class="iofxmlresults-score-splits-body">
												<div class="iofxmlresults-score-splits-table-wrap">
													<table class="iofxmlresults-score-splits-table">
														<thead>
															<tr>
																<th class="leg-num">#</th>
																<th class="leg-route"><?php esc_html_e( 'Leg', 'iofxmlresults' ); ?></th>
																<th class="time"><?php esc_html_e( 'Split', 'iofxmlresults' ); ?></th>
																<th class="time"><?php esc_html_e( 'Leg Time', 'iofxmlresults' ); ?></th>
																<th class="leg-place"><?php esc_html_e( 'Leg Place', 'iofxmlresults' ); ?></th>
															</tr>
														</thead>
														<tbody>
															<?php foreach ( $score_legs as $l_idx => $leg ) : ?>
																<?php
																$leg_num   = ( 'Finish' === $leg['to'] ) ? __( 'Finish', 'iofxmlresults' ) : (string) ( $l_idx + 1 );
																$leg_route = $leg['from'] . ' → ' . $leg['to'];
																$cum_str   = ( null !== $leg['cum'] ) ? self::format_seconds( $leg['cum'] ) : '–';
																$leg_str   = ( null !== $leg['leg'] ) ? self::format_seconds( $leg['leg'] ) : '–';
																$rank      = isset( $leg['leg_rank'] ) ? $leg['leg_rank'] : null;
																$count     = isset( $leg['leg_count'] ) ? (int) $leg['leg_count'] : 0;
																$place_cls = 'leg-place';
																if ( null !== $rank && $rank >= 1 && $rank <= 3 && 'OK' === $runner['status'] ) {
																	$place_cls .= ' pos' . $rank;
																}
																?>
																<tr>
																	<td class="leg-num"><?php echo esc_html( $leg_num ); ?></td>
																	<td class="leg-route"><?php echo esc_html( $leg_route ); ?></td>
																	<td class="time"><?php echo esc_html( $cum_str ); ?></td>
																	<td class="time"><?php echo esc_html( $leg_str ); ?></td>
																	<td class="<?php echo esc_attr( $place_cls ); ?>">
																		<?php
																		if ( null !== $rank && $count >= 2 ) {
																			echo esc_html( $rank . ' / ' . $count );
																		} else {
																			echo '&#8211;';
																		}
																		?>
																	</td>
																</tr>
															<?php endforeach; ?>
														</tbody>
													</table>
													<?php if ( $show_additional && ! empty( $runner['additional_splits'] ) ) : ?>
														<?php
														$extra_parts = array();
														foreach ( $runner['additional_splits'] as $extra ) {
															$extra_parts[] = '*' . $extra['code'] . ( null !== $extra['time'] ? ' (' . self::format_seconds( $extra['time'] ) . ')' : '' );
														}
														?>
														<p class="iofxmlresults-score-additional">
															<?php
															echo esc_html(
																sprintf(
																	/* translators: %s: comma-separated list of additional punches */
																	__( 'Additional punches: %s', 'iofxmlresults' ),
																	implode( ', ', $extra_parts )
																)
															);
															?>
														</p>
													<?php endif; ?>
												</div>
												<?php if ( null !== $course_map && count( $route_points ) >= 2 ) : ?>
													<div class="iofxmlresults-score-route-svg">
														<?php echo self::render_score_route_svg( $route_points, $runner['name'], $course_map['true_north'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													</div>
												<?php endif; ?>
											</div>
										</div>
									</td>
								</tr>
							<?php endif; ?>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
			<?php
		endforeach;
	}

	/**
	 * Render an SVG course map for a Score-O or radio-O run.
	 *
	 * @param array  $route_points Ordered list of visited points with x/y coordinates.
	 * @param string $runner_name  Participant name for accessibility label.
	 * @param bool   $true_north   Whether the coordinates establish true north.
	 * @param bool   $radio        Whether to preserve gaps and style separate Sprint phases.
	 * @return string SVG markup.
	 */
	protected static function render_score_route_svg( array $route_points, $runner_name, $true_north, $radio = false ) {
		$width      = 540;
		$height     = 480;
		$pad_left   = 26;
		$pad_right  = 44;
		$pad_top    = 28;
		$pad_bottom = 26;
		$known      = $radio ? array_filter( $route_points ) : $route_points;
		$xs         = array_column( $known, 'x' );
		$ys         = array_column( $known, 'y' );
		$min_x      = (float) min( $xs );
		$max_x      = (float) max( $xs );
		$min_y      = (float) min( $ys );
		$max_y      = (float) max( $ys );
		$dx         = max( 1e-6, $max_x - $min_x );
		$dy         = max( 1e-6, $max_y - $min_y );
		$avail_w    = $width - $pad_left - $pad_right;
		$avail_h    = $height - $pad_top - $pad_bottom;
		$scale      = min( $avail_w / $dx, $avail_h / $dy );
		$off_x      = $pad_left + ( $avail_w - $dx * $scale ) / 2;
		$off_y      = $pad_top + ( $avail_h - $dy * $scale ) / 2;

		$project = function ( $x, $y ) use ( $min_x, $max_y, $scale, $off_x, $off_y ) {
			return array(
				round( $off_x + ( $x - $min_x ) * $scale, 1 ),
				round( $off_y + ( $max_y - $y ) * $scale, 1 ),
			);
		};

		$poly_points   = array();
		$projected_pts = array();
		$segments = array();
		$last = null;
		$last_phase = null;
		$segment_index = null;
		foreach ( $route_points as $pt ) {
			if ( null === $pt ) {
				$last = null;
				$segment_index = null;
				continue;
			}
			list( $sx, $sy ) = $project( $pt['x'], $pt['y'] );
			$point = $sx . ',' . $sy;
			$phase = $pt['phase'] ?? '';
			if ( $radio && null !== $last ) {
				if ( null === $segment_index || $phase !== $last_phase ) {
					// Meet at the preceding marker unless an unmapped visit interrupted the line.
					$segment_index = count( $segments );
					$segments[] = array( 'phase' => $phase, 'points' => array( $last ) );
				}
				$segments[ $segment_index ]['points'][] = $point;
			}
			$last = $point;
			$last_phase = $phase;
			$poly_points[] = $point;
			$projected_pts[] = array(
				'type' => $pt['type'],
				'code' => $pt['code'],
				'sx'   => $sx,
				'sy'   => $sy,
			);
		}

		if ( $radio ) {
			$site = array();
			$checkpoint_labels = array( __( 'Spectator', 'iofxmlresults' ), __( 'Finish Beacon', 'iofxmlresults' ) );
			foreach ( $projected_pts as $index => $point ) {
				if ( 'control' !== $point['type'] || ! in_array( $point['code'], $checkpoint_labels, true ) ) {
					continue;
				}
				$key = $point['sx'] . ',' . $point['sy'];
				if ( isset( $site[ $key ] ) ) {
					$first = $site[ $key ];
					if ( $projected_pts[ $first ]['code'] !== $point['code'] &&
						in_array( $projected_pts[ $first ]['code'], $checkpoint_labels, true ) ) {
						$projected_pts[ $first ]['code'] = __( 'Spectator / Finish Beacon', 'iofxmlresults' );
					}
					unset( $projected_pts[ $index ] );
				} else {
					$site[ $key ] = $index;
				}
			}
		}

		$aria_label = sprintf(
			/* translators: %s: participant name */
			__( 'Course route map for %s', 'iofxmlresults' ),
			$runner_name
		);

		ob_start();
		?>
		<svg xmlns="http://www.w3.org/2000/svg" width="<?php echo (int) $width; ?>" height="<?php echo (int) $height; ?>" viewBox="0 0 <?php echo (int) $width; ?> <?php echo (int) $height; ?>" class="iofxmlresults-route-svg" role="img" aria-label="<?php echo esc_attr( $aria_label ); ?>">
			<rect width="<?php echo (int) $width; ?>" height="<?php echo (int) $height; ?>" fill="#ffffff" stroke="#d0dbe5" stroke-width="1" rx="4" />
			<?php if ( $radio ) : foreach ( $segments as $segment ) : ?>
				<polyline class="iofxmlresults-radio-route <?php echo esc_attr( $segment['phase'] ); ?>" points="<?php echo esc_attr( implode( ' ', $segment['points'] ) ); ?>" fill="none" stroke="#c2185b" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"><title><?php echo esc_html( IOFXMLResults_Radio::phase_label( $segment['phase'] ) ); ?></title></polyline>
			<?php endforeach; else : ?><polyline points="<?php echo esc_attr( implode( ' ', $poly_points ) ); ?>" fill="none" stroke="#c2185b" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" opacity="0.88" /><?php endif; ?>
			<?php foreach ( $projected_pts as $pt ) : ?>
				<?php if ( 'start' === $pt['type'] ) : ?>
					<?php
					$sx  = $pt['sx'];
					$sy  = $pt['sy'];
					$tri = sprintf(
						'%.1f,%.1f %.1f,%.1f %.1f,%.1f',
						$sx,
						$sy - 8,
						$sx - 7,
						$sy + 5,
						$sx + 7,
						$sy + 5
					);
					?>
					<polygon points="<?php echo esc_attr( $tri ); ?>" fill="none" stroke="#c2185b" stroke-width="2" stroke-linejoin="round" />
				<?php elseif ( 'finish' === $pt['type'] ) : ?>
					<circle cx="<?php echo esc_attr( (string) $pt['sx'] ); ?>" cy="<?php echo esc_attr( (string) $pt['sy'] ); ?>" r="7.5" fill="none" stroke="#c2185b" stroke-width="1.8" />
					<circle cx="<?php echo esc_attr( (string) $pt['sx'] ); ?>" cy="<?php echo esc_attr( (string) $pt['sy'] ); ?>" r="4.5" fill="none" stroke="#c2185b" stroke-width="1.8" />
				<?php else : ?>
					<circle cx="<?php echo esc_attr( (string) $pt['sx'] ); ?>" cy="<?php echo esc_attr( (string) $pt['sy'] ); ?>" r="5" fill="#ffffff" stroke="#c2185b" stroke-width="1.8" />
					<text x="<?php echo esc_attr( (string) ( $pt['sx'] + 7 ) ); ?>" y="<?php echo esc_attr( (string) ( $pt['sy'] - 5 ) ); ?>" font-size="9" font-weight="600" font-family="sans-serif" fill="#880e4f"><?php echo esc_html( $pt['code'] ); ?></text>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php if ( $true_north ) : ?><g class="iofxmlresults-north-arrow" transform="translate(<?php echo (int) ( $width - 13 ); ?>, 10)">
				<title><?php esc_html_e( 'True North', 'iofxmlresults' ); ?></title>
				<path d="M 0,0 L 5.5,14 L 0,10 L -5.5,14 Z" fill="#111111" stroke="#111111" stroke-width="1.2" stroke-linejoin="round" />
				<text x="0" y="24" text-anchor="middle" font-size="9" font-weight="700" font-family="sans-serif" fill="#111111">N</text>
			</g><?php endif; ?>
		</svg>
		<?php
		return preg_replace( '/>\s+</', '><', trim( ob_get_clean() ) );
	}

	/**
	 * Render Section 1: Summary Results per class (fixed-order events).
	 *
	 * @param string $event_name Event name.
	 * @param string $event_date Event date.
	 * @param array  $classes    Parsed classes.
	 */
	private static function render_results_section( $event_name, $event_date, array $classes ) {
		?>
		<header>
			<h1><?php echo esc_html( $event_name ); ?>,<br />
			<?php esc_html_e( 'Results', 'iofxmlresults' ); ?></h1>
			<?php if ( '' !== $event_date ) : ?>
				<h2><?php echo esc_html( $event_date ); ?></h2>
			<?php endif; ?>
		</header>
		<?php
		foreach ( $classes as $class ) :
			$km       = self::format_km( $class['length_meters'] );
			$num_ctrl = (int) $class['number_of_controls'];
			?>
			<section>
				<p class="cat-title">
					<span class="category"><?php echo esc_html( $class['name'] ); ?></span><br />
					<span class="controls"><?php echo esc_html( $km ); ?> km (<?php echo esc_html( $num_ctrl ); ?> Controls)</span>
				</p><?php IOFXMLResults_Course_Diagram::display( $class['diagram'] ?? null ); ?>
				<table class="iofxmlresults-summary-table">
					<thead>
						<tr>
							<th class="pos"><?php esc_html_e( 'Pl', 'iofxmlresults' ); ?></th>
							<th class="name"><?php esc_html_e( 'Name', 'iofxmlresults' ); ?></th>
							<th class="club"><?php esc_html_e( 'Club', 'iofxmlresults' ); ?></th>
							<th class="time"><?php esc_html_e( 'Time', 'iofxmlresults' ); ?></th>
							<th class="loss"><?php esc_html_e( 'Behind', 'iofxmlresults' ); ?></th>
							<th class="card"><?php esc_html_e( 'Card', 'iofxmlresults' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $class['runners'] as $runner ) : ?>
						<?php
						$pos_display  = ( 'OK' === $runner['status'] && null !== $runner['position'] ) ? (string) $runner['position'] : '&#8211;';
						$time_display = self::format_runner_result_time( $runner );
						// This table displays whole seconds even when the export has finer resolution.
						$loss_display = ( 'OK' === $runner['status'] && (int) $runner['behind_sec'] > 0 )
							? '+' . self::format_seconds( $runner['behind_sec'] )
							: '';
						$club_display = '' !== $runner['club'] ? esc_html( $runner['club'] ) : '&nbsp;';
						?>
						<tr>
							<td class="pos"><?php echo $pos_display; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td class="name"><?php echo esc_html( $runner['name'] ); ?></td>
							<td class="club"><?php echo $club_display; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td class="time"><?php echo esc_html( $time_display ); ?></td>
							<td class="loss"><?php echo esc_html( $loss_display ); ?></td>
							<td class="card"><?php echo esc_html( $runner['card'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</section>
			<?php
		endforeach;
	}

	/**
	 * Render Section 2: Split times per class (fixed-order events).
	 *
	 * @param string $event_name      Event name.
	 * @param string $event_date      Event date.
	 * @param array  $classes         Parsed classes.
	 * @param bool   $show_additional Whether to render additional punches.
	 */
	protected static function render_splits_section( $event_name, $event_date, array $classes, $show_heading = true, $show_diagrams = false, $show_additional = true ) {
		?>
		<div class="iofxmlresults-splits-section">
		<?php if ( $show_heading ) : ?>
		<h1><?php echo esc_html( $event_name ); ?>, <?php esc_html_e( 'Split times', 'iofxmlresults' ); ?></h1>
		<?php if ( '' !== $event_date ) : ?>
			<h2><?php echo esc_html( $event_date ); ?></h2>
		<?php endif; ?>
		<?php
		endif;
		foreach ( $classes as $class ) :
			$controls      = $class['controls'];
			$runners       = $class['runners'];
			$runner_count  = count( $runners );
			$km            = self::format_km( $class['length_meters'] );
			$num_ctrl      = (int) $class['number_of_controls'];
			$control_items = array();

			foreach ( $controls as $ctrl ) {
				$control_items[] = array(
					'type'  => 'control',
					'index' => $ctrl['num'] - 1,
					'label' => $ctrl['num'] . ' (' . $ctrl['code'] . ')',
				);
			}
			$control_items[] = array(
				'type'  => 'finish',
				'label' => __( 'Finish', 'iofxmlresults' ),
			);

			$chunks = array_chunk( $control_items, self::CONTROLS_PER_ROW );
			?>
			<div class="iofxmlresults-course-splits"><?php if ( $show_diagrams ) { IOFXMLResults_Course_Diagram::display( $class['diagram'] ?? null ); } ?>
			<div class="iofxmlresults-splits-controls">
				<button type="button" class="iofxmlresults-toggle-cum" aria-pressed="false" data-hide-label="<?php echo esc_attr__( 'Hide cumulative times', 'iofxmlresults' ); ?>" data-show-label="<?php echo esc_attr__( 'Show cumulative times', 'iofxmlresults' ); ?>"><?php esc_html_e( 'Hide cumulative times', 'iofxmlresults' ); ?></button>
			</div>
			<div class="iofxmlresults-splits-wrap">
				<table class="iofxmlresults-splits-table" width="1670px">
					<colgroup>
						<col width="30px" />
						<col width="140px" />
						<col width="100px" />
						<?php for ( $i = 0; $i < self::CONTROLS_PER_ROW; $i++ ) : ?>
							<col width="60px" />
							<col width="50px" />
							<col width="30px" />
						<?php endfor; ?>
					</colgroup>
					<thead>
						<tr class="head1">
							<td colspan="2"><?php echo esc_html( $class['name'] ); ?> (<?php echo esc_html( $runner_count ); ?>)</td>
							<td colspan="4"><?php echo esc_html( $km ); ?> km <?php echo esc_html( $num_ctrl ); ?> C </td>
							<td colspan="27">&nbsp;</td>
						</tr>
						<tr class="head2">
							<td>Pl</td>
							<td>Name / Club</td>
							<td align="right">Time</td>
							<td colspan="30">&nbsp;</td>
						</tr>
						<?php foreach ( $chunks as $chunk_idx => $chunk ) : ?>
							<tr class="<?php echo 0 === ( $chunk_idx % 2 ) ? 'codes1' : 'codes2'; ?>">
								<td colspan="3">&nbsp;</td>
								<?php foreach ( $chunk as $item ) : ?>
									<td colspan="3" align="center"><?php echo esc_html( $item['label'] ); ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
						<tr>
							<td>&nbsp;</td>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $runners as $runner ) : ?>
							<?php
							$pos_display  = ( 'OK' === $runner['status'] && null !== $runner['position'] ) ? (string) $runner['position'] : '&#8211;';
							$time_display = self::format_runner_result_time( $runner );

							foreach ( $chunks as $chunk_idx => $chunk ) :
								$row_num = $chunk_idx + 1;
								$cls_a   = 'rr' . $row_num . 'a' . ( $chunk_idx > 0 ? ' iofxmlresults-cum-row' : '' );
								$cls_b   = 'rr' . $row_num . 'b';
								?>
								<tr class="<?php echo esc_attr( $cls_a ); ?>">
									<?php if ( 0 === $chunk_idx ) : ?>
										<td class="pos"><?php echo $pos_display; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
										<td class="name"><?php echo esc_html( $runner['name'] ); ?></td>
										<td class="time"><?php echo esc_html( $time_display ); ?></td>
									<?php else : ?>
										<td colspan="3">&nbsp;</td>
									<?php endif; ?>
									<?php
									foreach ( $chunk as $item ) {
										self::render_split_cells( $runner, $item, 'cum' );
									}
									?>
								</tr>
								<tr class="<?php echo esc_attr( $cls_b ); ?>">
									<?php if ( 0 === $chunk_idx ) : ?>
										<td>&nbsp;</td>
										<td class="club"><?php echo esc_html( $runner['club'] ); ?></td>
										<td>&nbsp;</td>
									<?php else : ?>
										<td colspan="3">&nbsp;</td>
									<?php endif; ?>
									<?php
									foreach ( $chunk as $item ) {
										self::render_split_cells( $runner, $item, 'leg' );
									}
									?>
								</tr>
							<?php endforeach; ?>

							<?php if ( $show_additional && ! empty( $runner['additional_splits'] ) ) : ?>
								<?php
								$extra_chunks = array_chunk( $runner['additional_splits'], self::CONTROLS_PER_ROW );
								foreach ( $extra_chunks as $extra_chunk ) :
									?>
									<tr class="rrEa">
										<td colspan="3">&nbsp;</td>
										<?php foreach ( $extra_chunk as $extra ) : ?>
											<td class="c_tt"><?php echo null !== $extra['time'] ? esc_html( self::format_seconds( $extra['time'] ) ) : '&nbsp;'; ?></td>
											<td>&nbsp;</td>
											<td>&nbsp;</td>
										<?php endforeach; ?>
									</tr>
									<tr class="rrEb">
										<td colspan="3">&nbsp;</td>
										<?php foreach ( $extra_chunk as $extra ) : ?>
											<td class="c_ct">*<?php echo esc_html( $extra['code'] ); ?></td>
											<td>&nbsp;</td>
											<td>&nbsp;</td>
										<?php endforeach; ?>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>

							<tr>
								<td>&nbsp;</td>
							</tr>
						<?php endforeach; ?>

						<?php if ( null !== $class['ideal_total'] || ! empty( $class['ideal_legs'] ) ) : ?>
							<?php foreach ( $chunks as $chunk_idx => $chunk ) : ?>
								<tr class="rIdeal">
									<?php if ( 0 === $chunk_idx ) : ?>
										<td>&nbsp;</td>
										<td><?php esc_html_e( 'Ideal time:', 'iofxmlresults' ); ?></td>
										<td class="time"><?php echo null !== $class['ideal_total'] ? esc_html( self::format_seconds( $class['ideal_total'] ) ) : ''; ?></td>
									<?php else : ?>
										<td colspan="3">&nbsp;</td>
									<?php endif; ?>
									<?php foreach ( $chunk as $item ) : ?>
										<?php
										$ideal_sec = null;
										if ( 'control' === $item['type'] && isset( $class['ideal_legs'][ $item['index'] ] ) ) {
											$ideal_sec = $class['ideal_legs'][ $item['index'] ];
										} elseif ( 'finish' === $item['type'] ) {
											$ideal_sec = $class['ideal_finish_leg'];
										}
										?>
										<td class="c_tt"><?php echo null !== $ideal_sec ? esc_html( self::format_seconds( $ideal_sec ) ) : '&nbsp;'; ?></td>
										<td colspan="2">&nbsp;</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
			</div>
			<?php
		endforeach;
		echo '</div>';
	}

	/**
	 * Render the 3 cells (time, behind, rank) for a single control or Finish.
	 *
	 * @param array  $runner Runner data.
	 * @param array  $item   Control or finish item.
	 * @param string $mode   'cum' or 'leg'.
	 */
	private static function render_split_cells( array $runner, array $item, $mode ) {
		$prefix = ( 'cum' === $mode ) ? 'c_t' : 'c_c';

		if ( 'control' === $item['type'] ) {
			$idx  = $item['index'];
			$leg  = isset( $runner['legs'][ $idx ] ) ? $runner['legs'][ $idx ] : array();
			$sec  = isset( $leg[ $mode ] ) ? $leg[ $mode ] : null;
			$rank = isset( $leg[ $mode . '_rank' ] ) ? $leg[ $mode . '_rank' ] : null;
			$diff = isset( $leg[ $mode . '_behind' ] ) ? $leg[ $mode . '_behind' ] : null;
		} else {
			$field = ( 'cum' === $mode ) ? 'finish_cum' : 'finish_leg';
			$sec   = isset( $runner[ $field ] ) ? $runner[ $field ] : null;
			$rank  = isset( $runner[ $field . '_rank' ] ) ? $runner[ $field . '_rank' ] : null;
			$diff  = isset( $runner[ $field . '_behind' ] ) ? $runner[ $field . '_behind' ] : null;
		}

		$cum_class = ( 'cum' === $mode ) ? ' iofxmlresults-cum-cell' : '';

		if ( null === $sec ) {
			if ( 'cum' === $mode && 'control' === $item['type'] ) {
				echo '<td class="c_tt iofxmlresults-cum-cell">-:&#8211;</td><td class="iofxmlresults-cum-cell">&nbsp;</td><td class="iofxmlresults-cum-cell">&nbsp;</td>';
			} else {
				echo '<td class="' . esc_attr( trim( $cum_class ) ) . '">&nbsp;</td><td class="' . esc_attr( trim( $cum_class ) ) . '">&nbsp;</td><td class="' . esc_attr( trim( $cum_class ) ) . '">&nbsp;</td>';
			}
			return;
		}

		$pos_class = '';
		if ( null !== $rank && $rank >= 1 && $rank <= 3 && 'OK' === $runner['status'] ) {
			$pos_class = ' pos' . $rank;
		}

		$time_str = self::format_seconds( $sec );
		$diff_str = ( null !== $diff ) ? '+' . self::format_seconds( $diff ) : '';
		$rank_str = ( null !== $rank ) ? '(' . $rank . ')' : '';

		printf(
			'<td class="%1$s">%2$s</td><td class="%3$s">%4$s</td><td class="%5$s">%6$s</td>',
			esc_attr( $prefix . 't' . $pos_class . $cum_class ),
			esc_html( $time_str ),
			esc_attr( $prefix . 'a' . $pos_class . $cum_class ),
			'' !== $diff_str ? esc_html( $diff_str ) : '&nbsp;',
			esc_attr( $prefix . 'p' . $pos_class . $cum_class ),
			'' !== $rank_str ? esc_html( $rank_str ) : '&nbsp;'
		);
	}

	/**
	 * Format runner's overall time or status code (MP, DNF, DNS, DSQ, OT).
	 *
	 * @param array $runner Runner data.
	 * @return string
	 */
	protected static function format_runner_result_time( array $runner ) {
		if ( 'OK' === $runner['status'] && null !== $runner['time_sec'] ) {
			return self::format_seconds( $runner['time_sec'] );
		}

		$map = array(
			'MissingPunch' => 'MP',
			'DidNotFinish' => 'DNF',
			'DidNotStart'  => 'DNS',
			'Disqualified' => 'DSQ',
			'OverTime'     => 'OT',
		);

		return isset( $map[ $runner['status'] ] ) ? $map[ $runner['status'] ] : $runner['status'];
	}

	/**
	 * Format seconds as mm:ss (e.g. 2495 -> 41:35, 6240 -> 104:00).
	 *
	 * @param int $seconds Total seconds.
	 * @return string
	 */
	protected static function format_seconds( $seconds ) {
		$seconds = max( 0, (int) $seconds );
		$mins    = (int) floor( $seconds / 60 );
		$secs    = $seconds % 60;
		return sprintf( '%d:%02d', $mins, $secs );
	}

	/**
	 * Format meters as km with 1 decimal place (e.g. 2750 -> 2.8).
	 *
	 * @param int $meters Distance in meters.
	 * @return string
	 */
	protected static function format_km( $meters ) {
		return number_format( round( ( (int) $meters ) / 1000, 1 ), 1, '.', '' );
	}
}
