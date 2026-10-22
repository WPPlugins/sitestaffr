<?php
/**
 * Usage dashboard rendering helpers for SiteStaffr admin.
 *
 * The page's channel and metric filters (and the AJAX endpoint behind them) went with the
 * Daily Trend chart in plugin #483: the approved page (mockup 2-rev1) has one chart, "Will
 * your voice minutes last?", and no filters.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/traits
 * @since      0.14.257
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Encapsulates Usage & Billing rendering helpers.
 */
trait SiteStaffr_Admin_Usage_Ajax_Trait {

	/**
	 * A chart's y-axis: a round step and the top of the scale.
	 *
	 * Steps are 1, 2, 5, 10, 20, 25, 50... and the axis never carries more than four of them,
	 * so a cycle of 370 minutes reads against 0, 100, 200, 300 and 400 rather than the uneven
	 * quarters that dividing a rounded maximum used to print.
	 *
	 * @since 1.62.0
	 * @param int $max The largest value in the series.
	 * @return array{step: int, top: int}
	 */
	public static function usage_chart_scale( $max ) {
		$max = max( 0, (int) $max );
		foreach ( array( 1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000, 2000, 2500, 5000 ) as $step ) {
			if ( $max <= $step * 4 ) {
				return array(
					'step' => $step,
					'top'  => max( $step, (int) ceil( $max / $step ) * $step ),
				);
			}
		}
		$step = (int) ceil( $max / 4000 ) * 1000;
		return array(
			'step' => $step,
			'top'  => (int) ceil( $max / $step ) * $step,
		);
	}

	/**
	 * How a conversation started: voice or text, then chat widget or button.
	 *
	 * @since 1.62.0
	 * @param string $service_type Stored service_type.
	 * @param string $session_id   Stored session id; legacy widget sessions start "sess_".
	 * @return string
	 */
	public static function usage_conversation_how_label( $service_type, $session_id = '' ) {
		$service_type = sanitize_key( (string) $service_type );
		$labels       = array(
			'webrtc_button' => __( 'Voice · Button', 'sitestaffr' ),
			'webrtc_widget' => __( 'Voice · Chat widget', 'sitestaffr' ),
			'chat_button'   => __( 'Text · Button', 'sitestaffr' ),
			'chat_widget'   => __( 'Text · Chat widget', 'sitestaffr' ),
			'phone'         => __( 'Voice · Phone', 'sitestaffr' ),
		);
		if ( isset( $labels[ $service_type ] ) ) {
			return $labels[ $service_type ];
		}
		if ( 0 === strpos( (string) $session_id, 'sess_' ) || in_array( $service_type, array( '', 'webrtc', 'web', 'widget' ), true ) ) {
			return $labels['webrtc_widget'];
		}
		return ucwords( str_replace( '_', ' ', $service_type ) );
	}

	/**
	 * Where a voice conversation started, for the "Started from" column: "Button" or
	 * "Chat widget", the two rows of "Where the conversation started" (plugin #483).
	 *
	 * @since 1.63.0
	 * @param string $service_type Stored service_type.
	 * @return string
	 */
	public static function usage_started_from_label( $service_type ) {
		$service_type = sanitize_key( (string) $service_type );
		if ( 'webrtc_button' === $service_type || 'chat_button' === $service_type ) {
			return __( 'Button', 'sitestaffr' );
		}
		if ( 'phone' === $service_type ) {
			return __( 'Phone', 'sitestaffr' );
		}
		return __( 'Chat widget', 'sitestaffr' );
	}

	/**
	 * "Will your voice minutes last?" (plugin #483, mockup 2-rev1).
	 *
	 * Minutes used so far this cycle as a running total, the pace from today to the reset as a
	 * dotted line, and what the cycle holds as a dashed line. Where the pace crosses it, the
	 * run-out day is marked. Everything printed is escaped here.
	 *
	 * @since 1.63.0
	 * @param array  $in      used (running totals, one per day from day 0), days (days in the
	 *                        cycle; the reset sits at x = days), pace_end (?float, the running
	 *                        total the pace reaches by the reset), runout_x (?float), short (bool),
	 *                        capacity (?int), capacity_label, now_label, runout_label (two lines),
	 *                        x_labels (array of [x, text, bold]), aria.
	 * @param string $variant 'lg' for desktop, 'sm' for phones (bigger type, fewer labels).
	 * @return string
	 */
	public static function usage_last_chart_svg( array $in, $variant = 'lg' ) {
		$used = array_values( (array) $in['used'] );
		if ( empty( $used ) ) {
			return '<p class="sitestaffr-chart-empty">' . esc_html__( 'No voice minutes used yet in this cycle.', 'sitestaffr' ) . '</p>';
		}

		$small  = 'sm' === $variant;
		$width  = $small ? 360 : 680;
		$height = $small ? 250 : 290;
		$left   = $small ? 36 : 44;
		$right  = $width - ( $small ? 14 : 22 );
		$top    = 18;
		$bottom = $height - 34;
		$font   = $small ? 12 : 11;

		$days      = max( 1, (int) $in['days'] );
		$now_i     = count( $used ) - 1;
		$now_val   = (int) $used[ $now_i ];
		$pace_end  = isset( $in['pace_end'] ) && null !== $in['pace_end'] ? (float) $in['pace_end'] : null;
		$capacity  = isset( $in['capacity'] ) && null !== $in['capacity'] ? (int) $in['capacity'] : null;
		$runout_x  = isset( $in['runout_x'] ) && null !== $in['runout_x'] ? (float) $in['runout_x'] : null;
		$short     = ! empty( $in['short'] );
		$scale     = self::usage_chart_scale( (int) ceil( max( $now_val, (int) $pace_end, (int) $capacity ) ) );
		$top_val   = max( 1, $scale['top'] );
		$fmt       = static function ( $n ) {
			return number_format( (float) $n, 1, '.', '' );
		};
		$x_of      = static function ( $x ) use ( $left, $right, $days ) {
			return $left + ( $right - $left ) * min( $days, max( 0, (float) $x ) ) / $days;
		};
		$y_of      = static function ( $v ) use ( $top, $bottom, $top_val ) {
			return $bottom - ( $bottom - $top ) * min( $top_val, max( 0, (float) $v ) ) / $top_val;
		};

		$points = array();
		foreach ( $used as $i => $value ) {
			$points[] = $fmt( $x_of( $i ) ) . ',' . $fmt( $y_of( $value ) );
		}
		$area = $fmt( $x_of( 0 ) ) . ',' . $fmt( $bottom ) . ' ' . implode( ' ', $points ) . ' ' . $fmt( $x_of( $now_i ) ) . ',' . $fmt( $bottom );
		$now_x = $x_of( $now_i );
		$now_y = $y_of( $now_val );

		ob_start();
		?>
		<svg class="sitestaffr-ub-chart" viewBox="0 0 <?php echo esc_attr( $width ); ?> <?php echo esc_attr( $height ); ?>" role="img" aria-label="<?php echo esc_attr( isset( $in['aria'] ) ? $in['aria'] : '' ); ?>" font-size="<?php echo esc_attr( $font ); ?>">
			<?php for ( $tick = 0; $tick <= $top_val; $tick += $scale['step'] ) : ?>
				<?php $tick_y = $y_of( $tick ); ?>
				<line class="g" x1="<?php echo esc_attr( $left ); ?>" y1="<?php echo esc_attr( $fmt( $tick_y ) ); ?>" x2="<?php echo esc_attr( $right ); ?>" y2="<?php echo esc_attr( $fmt( $tick_y ) ); ?>"/>
				<text class="ax" x="<?php echo esc_attr( $left - 8 ); ?>" y="<?php echo esc_attr( $fmt( $tick_y + 4 ) ); ?>" text-anchor="end"><?php echo esc_html( number_format_i18n( $tick ) ); ?></text>
			<?php endfor; ?>
			<?php if ( null !== $capacity && $capacity > 0 ) : ?>
				<?php $cap_y = $y_of( $capacity ); ?>
				<line class="cap" x1="<?php echo esc_attr( $left ); ?>" y1="<?php echo esc_attr( $fmt( $cap_y ) ); ?>" x2="<?php echo esc_attr( $right ); ?>" y2="<?php echo esc_attr( $fmt( $cap_y ) ); ?>"/>
			<?php endif; ?>
			<polygon class="area" points="<?php echo esc_attr( $area ); ?>"/>
			<polyline class="used" points="<?php echo esc_attr( implode( ' ', $points ) ); ?>"/>
			<?php if ( null !== $capacity && $capacity > 0 && ! empty( $in['capacity_label'] ) ) : ?>
			<?php // Over the filled area, so a small cycle's label is never hidden behind it. ?>
			<text class="capl" x="<?php echo esc_attr( $left + 8 ); ?>" y="<?php echo esc_attr( $fmt( $y_of( $capacity ) - 6 ) ); ?>"><?php echo esc_html( $in['capacity_label'] ); ?></text>
			<?php endif; ?>
			<?php if ( null !== $pace_end && $now_i < $days ) : ?>
				<line class="pace<?php echo $short ? '' : ' ok'; ?>" x1="<?php echo esc_attr( $fmt( $now_x ) ); ?>" y1="<?php echo esc_attr( $fmt( $now_y ) ); ?>" x2="<?php echo esc_attr( $fmt( $x_of( $days ) ) ); ?>" y2="<?php echo esc_attr( $fmt( $y_of( $pace_end ) ) ); ?>"/>
			<?php endif; ?>
			<?php if ( null !== $runout_x && null !== $capacity ) : ?>
				<?php
				$run_x = $x_of( $runout_x );
				$run_y = $y_of( $capacity );
				?>
				<line class="run" x1="<?php echo esc_attr( $fmt( $run_x ) ); ?>" y1="<?php echo esc_attr( $fmt( $run_y ) ); ?>" x2="<?php echo esc_attr( $fmt( $run_x ) ); ?>" y2="<?php echo esc_attr( $fmt( $bottom ) ); ?>"/>
				<circle class="runpt" cx="<?php echo esc_attr( $fmt( $run_x ) ); ?>" cy="<?php echo esc_attr( $fmt( $run_y ) ); ?>" r="5"/>
				<?php if ( ! empty( $in['runout_label'] ) ) : ?>
					<?php foreach ( array_values( (array) $in['runout_label'] ) as $line_i => $line ) : ?>
				<text class="runl" x="<?php echo esc_attr( $fmt( $run_x - 8 ) ); ?>" y="<?php echo esc_attr( $fmt( $bottom - 60 + $line_i * ( $font + 3 ) ) ); ?>" text-anchor="end"><?php echo esc_html( $line ); ?></text>
					<?php endforeach; ?>
				<?php endif; ?>
			<?php endif; ?>
			<circle class="now" cx="<?php echo esc_attr( $fmt( $now_x ) ); ?>" cy="<?php echo esc_attr( $fmt( $now_y ) ); ?>" r="5"/>
			<?php if ( ! empty( $in['now_label'] ) ) : ?>
				<?php
				// Left of the point when a pace line leaves it to the right, so the two never cross.
				$now_lx     = ( null !== $pace_end || $now_i >= $days ) ? $now_x - 8 : $now_x;
				$now_anchor = ( null !== $pace_end || $now_i >= $days ) ? 'end' : 'middle';
				?>
			<text class="nowl" x="<?php echo esc_attr( $fmt( $now_lx ) ); ?>" y="<?php echo esc_attr( $fmt( max( $top + $font, $now_y - 12 ) ) ); ?>" text-anchor="<?php echo esc_attr( $now_anchor ); ?>"><?php echo esc_html( $in['now_label'] ); ?></text>
			<?php endif; ?>
			<?php foreach ( (array) $in['x_labels'] as $x_label ) : ?>
				<?php
				$lx     = $x_of( $x_label[0] );
				$anchor = $lx <= $left + 1 ? 'start' : ( $lx >= $right - 1 ? 'end' : 'middle' );
				?>
			<text class="ax<?php echo ! empty( $x_label[2] ) ? ' now-t' : ''; ?>" x="<?php echo esc_attr( $fmt( $lx ) ); ?>" y="<?php echo esc_attr( $height - 12 ); ?>" text-anchor="<?php echo esc_attr( $anchor ); ?>"><?php echo esc_html( $x_label[1] ); ?></text>
			<?php endforeach; ?>
		</svg>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * "Longest voice conversations" table (plugin #483). The visitor column names the person,
	 * or the contact they left, the way the Conversations list does.
	 *
	 * @since 1.63.0
	 * @param array<int,object> $calls Rows from get_longest_voice_calls().
	 * @return string
	 */
	private function render_usage_longest_calls_html( $calls ) {
		if ( empty( $calls ) ) {
			return '<p class="sitestaffr-ub-cap">' . esc_html__( 'No voice conversations yet in this cycle.', 'sitestaffr' ) . '</p>';
		}

		$display_tz = new DateTimeZone( 'America/New_York' );

		ob_start();
		?>
		<table class="sitestaffr-ub-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Visitor', 'sitestaffr' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Page', 'sitestaffr' ); ?></th>
					<th scope="col" class="sitestaffr-ub-lg-cell"><?php esc_html_e( 'Started from', 'sitestaffr' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Date', 'sitestaffr' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Length', 'sitestaffr' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $calls as $call ) : ?>
				<?php
				$detail_url = wp_nonce_url(
					add_query_arg(
						array(
							'page'    => 'sitestaffr',
							'action'  => 'view',
							'call_id' => (int) $call->id,
						),
						admin_url( 'admin.php' )
					),
					'sitestaffr_view_call'
				);
				$visitor = '';
				foreach ( array( 'lead_name', 'lead_email', 'lead_phone' ) as $contact_field ) {
					if ( '' === $visitor && isset( $call->$contact_field ) ) {
						$visitor = trim( (string) $call->$contact_field );
					}
				}
				$page_title = isset( $call->source_page_title ) ? trim( (string) $call->source_page_title ) : '';

				// Prefer created_at for billing-window consistency; fallback to started_at for legacy rows.
				$call_time_raw = ! empty( $call->created_at ) ? $call->created_at : $call->started_at;
				if ( is_numeric( $call_time_raw ) ) {
					$started_timestamp = (int) $call_time_raw;
				} else {
					// Stored via current_time('mysql') — site-local — so parse in the
					// site timezone (strtotime would read it as UTC).
					try {
						$started_timestamp = ( new DateTime( (string) $call_time_raw, wp_timezone() ) )->getTimestamp();
					} catch ( Exception $e ) {
						$started_timestamp = 0;
					}
				}
				$duration = max( 0, (int) $call->call_duration );
				?>
				<tr>
					<td>
						<?php if ( '' !== $visitor ) : ?>
							<a class="sitestaffr-usage-visitor" href="<?php echo esc_url( $detail_url ); ?>"><?php echo esc_html( $visitor ); ?></a>
						<?php else : ?>
							<a class="sitestaffr-usage-visitor is-anon" href="<?php echo esc_url( $detail_url ); ?>"><?php esc_html_e( 'Visitor, no details left', 'sitestaffr' ); ?></a>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( '' !== $page_title ? $page_title : __( 'Not recorded', 'sitestaffr' ) ); ?></td>
					<td class="sitestaffr-ub-lg-cell"><?php echo esc_html( self::usage_started_from_label( isset( $call->service_type ) ? (string) $call->service_type : '' ) ); ?></td>
					<td><?php echo esc_html( wp_date( 'M j', $started_timestamp, $display_tz ) ); ?></td>
					<td class="num"><b><?php echo esc_html( sprintf( '%dm %02ds', (int) floor( $duration / 60 ), $duration % 60 ) ); ?></b></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		return (string) ob_get_clean();
	}
}
