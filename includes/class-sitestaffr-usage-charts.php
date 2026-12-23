<?php
/**
 * The charts on Usage & Billing and its shared report (plugin #284: round 4 mockup 1 and
 * report-rev1, 2026-10-26).
 *
 * Inline SVG and plain HTML, no chart library. The page has drawn its own SVG since #483, every
 * chart here is a handful of shapes, and the report must print the same marks on paper, which a
 * canvas library would not. Styles live in admin/css/sitestaffr-usage-charts.css (classes only,
 * colors from the --sitestaffr-* tokens), loaded by the page and the report alike.
 *
 * Pure: no database, no options, so tests/unit/usage-charts-284-test.php runs it under plain php.
 * Everything printed is escaped here; callers echo the result as is.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

require_once __DIR__ . '/class-sitestaffr-usage-summary.php';

class SiteStaffr_Usage_Charts {

	/** Per variant: width, height, left axis room, right pad, top pad, bottom room, font size. */
	const SIZES = array(
		'lg'    => array( 560, 236, 34, 10, 16, 26, 11.5 ),
		'sm'    => array( 340, 200, 34, 8, 16, 26, 11.5 ),
		'paper' => array( 340, 150, 24, 6, 12, 24, 10 ),
	);

	/**
	 * A chart's y-axis: a round step and the top of the scale. Steps are 1, 2, 5, 10, 20, 25,
	 * 50... and the axis never carries more than four of them (moved from the #481 trait).
	 *
	 * @return array{step:int,top:int}
	 */
	public static function scale( $max ) {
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
	 * X-axis labels in day slots: the first day, the 15th, Today (current cycle only) and the
	 * last day. A label within three days of Today is dropped so the two never collide (six on the
	 * report's half-width paper charts, where "Today" ran into "Oct 31" four days out, #610), and the
	 * phone size drops the last day. $center puts a label in the middle of its day (bar charts).
	 *
	 * @param int      $start_ts First moment of the cycle.
	 * @param int      $days     Days in the cycle.
	 * @param int|null $now_i    Today's day index, null for a past cycle.
	 * @return array<int,array{0:float,1:string,2:bool}>
	 */
	public static function axis( $start_ts, $days, $now_i, DateTimeZone $tz, $variant, $center ) {
		$half  = $center ? 0.5 : 0.0;
		$label = static function ( $i ) use ( $start_ts, $tz ) {
			return wp_date( 'M j', (int) $start_ts + $i * 86400, $tz );
		};
		$gap   = 'paper' === $variant ? 6 : 3;
		$near  = static function ( $i ) use ( $now_i, $gap ) {
			return null !== $now_i && abs( $i - $now_i ) <= $gap;
		};
		$out = array( array( 0.0, $label( 0 ), false ) );
		if ( $days > 20 && ! $near( 14 ) ) {
			$out[] = array( 14 + $half, $label( 14 ), false );
		}
		if ( null !== $now_i && $now_i > 2 ) {
			$out[] = array( $now_i + $half, __( 'Today', 'sitestaffr' ), true );
		}
		if ( 'sm' !== $variant && ! $near( $days - 1 ) ) {
			$out[] = array( (float) $days, $label( $days - 1 ), false );
		}
		return $out;
	}

	/**
	 * Voice minutes as a running total (the page's line graph): used so far, what the cycle holds
	 * (dashed), the pace from today (dotted) and, when it runs short, the run-out day on the cap.
	 *
	 * @param array $in used (running totals from day 0 to today), days, capacity (?int),
	 *                  capacity_label, pace_end (?float), runout_x (?float), runout_label,
	 *                  short (bool), x_labels (from axis()), aria.
	 */
	public static function running_total( array $in, $variant = 'lg' ) {
		$used     = array_map( 'intval', array_values( (array) $in['used'] ) );
		$capacity = isset( $in['capacity'] ) ? (int) $in['capacity'] : 0;
		if ( empty( $used ) || ( 0 === max( $used ) && $capacity <= 0 ) ) {
			return '<p class="sitestaffr-ch-empty">' . esc_html__( 'No voice minutes used yet.', 'sitestaffr' ) . '</p>';
		}
		$days     = max( 1, (int) $in['days'] );
		$pace_end = isset( $in['pace_end'] ) ? (float) $in['pace_end'] : null;
		$runout_x = ( isset( $in['runout_x'] ) && $capacity > 0 ) ? (float) $in['runout_x'] : null;
		$now_i    = count( $used ) - 1;
		$now_val  = $used[ $now_i ];
		$f        = self::frame( $variant, $days, (int) ceil( max( $now_val, (float) $pace_end, $capacity ) ) );
		if ( $capacity > 0 ) {
			// The cap often is the top of the scale, and its label and the run-out day sit above it.
			$f['top'] = max( $f['top'], (int) ceil( $f['font'] * 2.4 ) );
		}

		$points = array();
		foreach ( $used as $i => $value ) {
			$points[] = self::n( self::x( $f, $i ) ) . ',' . self::n( self::y( $f, $value ) );
		}
		$now_x = self::x( $f, $now_i );
		$now_y = self::y( $f, $now_val );

		$out  = self::open( $f, isset( $in['aria'] ) ? $in['aria'] : '' ) . self::grid( $f );
		$out .= '<polygon class="area" points="' . self::n( $f['left'] ) . ',' . self::n( $f['bottom'] ) . ' ' . implode( ' ', $points ) . ' ' . self::n( $now_x ) . ',' . self::n( $f['bottom'] ) . '"/>';
		$out .= '<polyline class="line" points="' . implode( ' ', $points ) . '"/>';
		if ( $capacity > 0 ) {
			$cap_y = self::y( $f, $capacity );
			$out  .= '<line class="cap" x1="' . self::n( $f['left'] ) . '" y1="' . self::n( $cap_y ) . '" x2="' . self::n( $f['right'] ) . '" y2="' . self::n( $cap_y ) . '"/>';
			if ( ! empty( $in['capacity_label'] ) ) {
				$out .= '<text class="capl" x="' . self::n( $f['left'] + 6 ) . '" y="' . self::n( $cap_y - 7 ) . '">' . esc_html( $in['capacity_label'] ) . '</text>';
			}
		}
		if ( null !== $pace_end && $now_i < $days ) {
			// The pace stops where it meets the cap (the run-out day); a pace that lasts runs to the reset.
			$end_x = null !== $runout_x ? $runout_x : $days;
			$end_v = null !== $runout_x ? $capacity : $pace_end;
			$out  .= '<line class="pace' . ( empty( $in['short'] ) ? ' ok' : '' ) . '" x1="' . self::n( $now_x ) . '" y1="' . self::n( $now_y ) . '" x2="' . self::n( self::x( $f, $end_x ) ) . '" y2="' . self::n( self::y( $f, $end_v ) ) . '"/>';
		}
		if ( null !== $runout_x ) {
			$run_x = self::x( $f, $runout_x );
			$run_y = self::y( $f, $capacity );
			$out  .= '<circle class="runpt" cx="' . self::n( $run_x ) . '" cy="' . self::n( $run_y ) . '" r="5"/>';
			if ( ! empty( $in['runout_label'] ) ) {
				$out .= '<text class="runl" x="' . self::n( $run_x ) . '" y="' . self::n( $run_y - 10 ) . '" text-anchor="middle">' . esc_html( $in['runout_label'] ) . '</text>';
			}
		}
		$out .= '<circle class="pt" cx="' . self::n( $now_x ) . '" cy="' . self::n( $now_y ) . '" r="5"/>';
		$out .= '<text class="val" x="' . self::n( $now_x - 8 ) . '" y="' . self::n( min( $f['bottom'] - 4, $now_y + 18 ) ) . '" text-anchor="end">' . esc_html( number_format_i18n( $now_val ) ) . '</text>';
		$out .= self::x_labels( $f, isset( $in['x_labels'] ) ? (array) $in['x_labels'] : array() );
		if ( ! empty( $in['tips'] ) ) {
			$out .= '<circle class="hpt" r="5" cx="0" cy="0" visibility="hidden"/>';
			foreach ( $used as $i => $value ) {
				if ( empty( $in['tips'][ $i ] ) ) {
					continue;
				}
				$x0   = max( $f['left'], self::x( $f, $i - 0.5 ) );
				$x1   = min( $f['right'], self::x( $f, $i + 0.5 ) );
				$out .= self::hit( $x0, $f['top'], $x1 - $x0, $f['bottom'] - $f['top'], self::x( $f, $i ), self::y( $f, $value ), $in['tips'][ $i ], true );
			}
		}
		return $out . '</svg>';
	}

	/**
	 * One bar per day (conversations a day), the busiest day's value over its bar.
	 *
	 * @param array $in values (one per day to today), days, x_labels, aria, empty (sentence).
	 */
	public static function daily_bars( array $in, $variant = 'lg' ) {
		$values = array_map( 'intval', array_values( (array) $in['values'] ) );
		if ( empty( $values ) || 0 === max( $values ) ) {
			return '<p class="sitestaffr-ch-empty">' . esc_html( $in['empty'] ) . '</p>';
		}
		$f     = self::frame( $variant, max( 1, (int) $in['days'] ), max( $values ) );
		$slot  = ( $f['right'] - $f['left'] ) / $f['slots'];
		$width = max( 2, $slot * 0.64 );
		$top_i = (int) array_search( max( $values ), $values, true );

		$out = self::open( $f, $in['aria'] ) . self::grid( $f );
		foreach ( $values as $i => $value ) {
			if ( $value <= 0 ) {
				continue;
			}
			$y    = self::y( $f, $value );
			$out .= '<rect class="bar" x="' . self::n( self::x( $f, $i ) + ( $slot - $width ) / 2 ) . '" y="' . self::n( $y ) . '" width="' . self::n( $width ) . '" height="' . self::n( $f['bottom'] - $y ) . '" rx="2"/>';
		}
		$out .= '<text class="val" x="' . self::n( self::x( $f, $top_i + 0.5 ) ) . '" y="' . self::n( self::y( $f, $values[ $top_i ] ) - 5 ) . '" text-anchor="middle">' . esc_html( number_format_i18n( $values[ $top_i ] ) ) . '</text>';
		$out .= self::x_labels( $f, (array) $in['x_labels'] );
		foreach ( $values as $i => $value ) {
			if ( ! empty( $in['tips'][ $i ] ) ) {
				$out .= self::hit( self::x( $f, $i ), $f['top'], $slot, $f['bottom'] - $f['top'], self::x( $f, $i + 0.5 ), self::y( $f, $value ), $in['tips'][ $i ], false );
			}
		}
		return $out . '</svg>';
	}

	/**
	 * A day-by-day line (the report's "Voice minutes a day"), the highest day marked with a dot.
	 *
	 * @param array $in values, days, x_labels, aria, empty.
	 */
	public static function daily_line( array $in, $variant = 'paper' ) {
		$values = array_map( 'intval', array_values( (array) $in['values'] ) );
		if ( empty( $values ) || 0 === max( $values ) ) {
			return '<p class="sitestaffr-ch-empty">' . esc_html( $in['empty'] ) . '</p>';
		}
		$f      = self::frame( $variant, max( 1, (int) $in['days'] - 1 ), max( $values ) );
		$top_i  = (int) array_search( max( $values ), $values, true );
		$points = array();
		foreach ( $values as $i => $value ) {
			$points[] = self::n( self::x( $f, $i ) ) . ',' . self::n( self::y( $f, $value ) );
		}
		$last_x = self::x( $f, count( $values ) - 1 );
		$top_x  = self::x( $f, $top_i );
		$top_y  = self::y( $f, $values[ $top_i ] );

		$out  = self::open( $f, $in['aria'] ) . self::grid( $f );
		$out .= '<polygon class="area" points="' . self::n( $f['left'] ) . ',' . self::n( $f['bottom'] ) . ' ' . implode( ' ', $points ) . ' ' . self::n( $last_x ) . ',' . self::n( $f['bottom'] ) . '"/>';
		$out .= '<polyline class="line" points="' . implode( ' ', $points ) . '"/>';
		// The dot marks the highest day; its number is left off, since the axis tops out at it and a label
		// there was clipped at the chart's top edge (#643).
		$out .= '<circle class="pt" cx="' . self::n( $top_x ) . '" cy="' . self::n( $top_y ) . '" r="3"/>';
		return $out . self::x_labels( $f, (array) $in['x_labels'] ) . '</svg>';
	}

	/**
	 * A donut: part of a whole, a number in the middle.
	 *
	 * @param array $in part, whole, center, center_sub, aria.
	 */
	public static function donut( array $in ) {
		$whole = max( 0, (int) $in['whole'] );
		$part  = min( $whole, max( 0, (int) $in['part'] ) );
		$ring  = 2 * M_PI * 40;
		$arc   = $whole > 0 ? $ring * $part / $whole : 0;

		$tip  = ! empty( $in['tip'] ) ? ' tabindex="0"' . self::tip_attrs( $in['tip'], 50, 4 ) : '';
		$out  = '<svg class="sitestaffr-ch sitestaffr-ch-donut' . ( '' !== $tip ? ' has-tip' : '' ) . '" viewBox="0 0 100 100" role="img"' . ( '' !== $tip ? '' : ' aria-label="' . esc_attr( $in['aria'] ) . '"' ) . $tip . '>';
		$out .= '<circle class="track" cx="50" cy="50" r="40" stroke-width="13"/>';
		if ( $arc > 0 ) {
			$out .= '<circle class="arc" cx="50" cy="50" r="40" stroke-width="13" stroke-dasharray="' . number_format( $arc, 2, '.', '' ) . ' ' . number_format( $ring, 2, '.', '' ) . '" transform="rotate(-90 50 50)"/>';
		}
		$out .= '<text class="ctr" x="50" y="53" text-anchor="middle" font-size="19">' . esc_html( $in['center'] ) . '</text>';
		$out .= '<text class="ctr-s" x="50" y="67" text-anchor="middle" font-size="9.5">' . esc_html( $in['center_sub'] ) . '</text>';
		return $out . '</svg>';
	}

	/**
	 * The legend beside a donut.
	 *
	 * @param array $rows Each: value (int), label, dot ('' teal, 'lo' light, 'no' none).
	 */
	public static function legend( array $rows ) {
		$out = '<ul class="sitestaffr-ch-legend">';
		foreach ( $rows as $row ) {
			$dot  = isset( $row['dot'] ) ? (string) $row['dot'] : '';
			$out .= '<li><i' . ( '' !== $dot ? ' class="' . esc_attr( $dot ) . '"' : '' ) . '></i><b>' . esc_html( number_format_i18n( (int) $row['value'] ) ) . '</b> ' . esc_html( $row['label'] ) . '</li>';
		}
		return $out . '</ul>';
	}

	/**
	 * Leads by week: one bar per run of seven days (or per month past five weeks), named by its first
	 * day, its count over it; a partial run is lighter and the run in progress says "so far" under its
	 * name (#592 round 5, mockup 4). On the page each bar opens a tooltip; paper has none.
	 *
	 * @param array  $weeks From SiteStaffr_Usage_Summary::weeks().
	 * @param string $variant 'lg' (page) or 'paper' (report).
	 */
	public static function week_bars( array $weeks, $variant, $aria ) {
		if ( empty( $weeks ) ) {
			return '';
		}
		$paper  = 'paper' === $variant;
		$width  = $paper ? 220 : 320;
		$height = $paper ? 130 : 134;
		$base   = $paper ? 96 : 98;
		$room   = $base - 30;
		$max    = max( 1, max( array_column( $weeks, 'leads' ) ) );
		$slot   = $width / count( $weeks );
		$bar    = min( 40, $slot / 2 );

		$out = '<svg class="sitestaffr-ch sitestaffr-ch-weeks" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" aria-label="' . esc_attr( $aria ) . '">';
		$out .= '<line class="g" x1="0" y1="' . $base . '" x2="' . $width . '" y2="' . $base . '"/>';
		foreach ( array_values( $weeks ) as $i => $week ) {
			$h    = $room * (int) $week['leads'] / $max;
			$cx   = $i * $slot + $slot / 2;
			$out .= '<rect class="bar' . ( ! empty( $week['partial'] ) ? ' lo' : '' ) . '" x="' . self::n( $cx - $bar / 2 ) . '" y="' . self::n( $base - $h ) . '" width="' . self::n( $bar ) . '" height="' . self::n( $h ) . '" rx="3"/>';
			$out .= '<text class="val" x="' . self::n( $cx ) . '" y="' . self::n( $base - $h - 6 ) . '" text-anchor="middle" font-size="' . ( $paper ? 11 : 12 ) . '">' . esc_html( number_format_i18n( (int) $week['leads'] ) ) . '</text>';
			$out .= '<text class="ax" x="' . self::n( $cx ) . '" y="' . ( $base + 16 ) . '" text-anchor="middle" font-size="' . ( $paper ? 10.5 : 11 ) . '">' . esc_html( $week['label'] ) . '</text>';
			if ( ! empty( $week['sub'] ) ) {
				$out .= '<text class="ax" x="' . self::n( $cx ) . '" y="' . ( $base + 30 ) . '" text-anchor="middle" font-size="' . ( $paper ? 9.5 : 10 ) . '">' . esc_html( $week['sub'] ) . '</text>';
			}
		}
		if ( ! $paper ) {
			foreach ( array_values( $weeks ) as $i => $week ) {
				$h     = $room * (int) $week['leads'] / $max;
				$convs = isset( $week['conversations'] ) ? (int) $week['conversations'] : 0;
				$title = isset( $week['range'] ) ? (string) $week['range'] : (string) $week['label'];
				if ( ! empty( $week['so_far'] ) ) {
					/* translators: %s: a run of days, like "Oct 22 to 27". */
					$title = sprintf( __( '%s, so far', 'sitestaffr' ), $title );
				}
				$line  = sprintf(
					/* translators: 1: leads, 2: conversations. */
					_n( '%1$s lead from %2$s conversations', '%1$s leads from %2$s conversations', (int) $week['leads'], 'sitestaffr' ),
					number_format_i18n( (int) $week['leads'] ),
					number_format_i18n( $convs )
				);
				$out  .= self::hit( $i * $slot, 0, $slot, $base, $i * $slot + $slot / 2, $base - $h - 18, array( $title, $line ), false );
			}
		}
		return $out . '</svg>';
	}

	/**
	 * Week by week (#592 round 7, 5-rev2): one row per run from weeks(), the run with the most leads
	 * bold, the run in progress marked "so far", totals last. Replaces the day-by-day table on the page
	 * and in the shared report (#605).
	 *
	 * @param array $weeks        From SiteStaffr_Usage_Summary::weeks().
	 * @param bool  $with_minutes Whether to show the Voice min column.
	 */
	public static function weeks_table( array $weeks, $with_minutes ) {
		if ( empty( $weeks ) ) {
			return '';
		}
		$nf   = static function ( $n ) {
			return esc_html( number_format_i18n( (int) $n ) );
		};
		$best = SiteStaffr_Usage_Summary::best_week( $weeks );
		$by   = isset( $weeks[0]['by'] ) && 'month' === $weeks[0]['by'];
		$out  = '<table class="sitestaffr-ch-table sitestaffr-ub-weeks"><thead><tr><th scope="col">' . ( $by ? esc_html__( 'Month', 'sitestaffr' ) : esc_html__( 'Week', 'sitestaffr' ) ) . '</th><th scope="col">' . esc_html__( 'Conversations', 'sitestaffr' ) . '</th><th scope="col">' . esc_html__( 'Leads', 'sitestaffr' ) . '</th>'
			. ( $with_minutes ? '<th scope="col">' . esc_html__( 'Voice min', 'sitestaffr' ) . '</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( array_values( $weeks ) as $i => $week ) {
			$out .= '<tr' . ( $i === $best ? ' class="top"' : '' ) . '><td>' . esc_html( $week['range'] ) . ( ! empty( $week['so_far'] ) ? ' <small>' . esc_html__( 'so far', 'sitestaffr' ) . '</small>' : '' ) . '</td>'
				. '<td data-col="conversations">' . $nf( $week['conversations'] ) . '</td>'
				. '<td data-col="leads">' . $nf( $week['leads'] ) . '</td>'
				. ( $with_minutes ? '<td data-col="minutes">' . $nf( $week['minutes'] ) . '</td>' : '' ) . '</tr>';
		}
		$out .= '</tbody><tfoot><tr><td>' . esc_html__( 'Total', 'sitestaffr' ) . '</td><td>' . $nf( array_sum( array_column( $weeks, 'conversations' ) ) ) . '</td><td>' . $nf( array_sum( array_column( $weeks, 'leads' ) ) ) . '</td>'
			. ( $with_minutes ? '<td>' . $nf( array_sum( array_column( $weeks, 'minutes' ) ) ) . '</td>' : '' ) . '</tr></tfoot></table>';
		return $out;
	}

	/**
	 * Top pages as a ranked list (#592 round 7, 5-rev2): each recorded page's name links to the page in
	 * a new tab, then its leads and conversations; "Not recorded" last and unranked. A page links only
	 * when it is on this site ($home_host) over http(s): pages are recorded from an unauthenticated
	 * request, and saving drops another host already, so this guards rows written before that check.
	 *
	 * @param array  $rows          From SiteStaffr_Usage_Summary::top_pages().
	 * @param string $unknown_label The name for conversations with no page recorded.
	 * @param string $home_host     This site's host, lower case.
	 */
	public static function pages_table( array $rows, $unknown_label, $home_host ) {
		if ( empty( $rows ) ) {
			return '';
		}
		$ext  = '<svg class="sitestaffr-ub-ext" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>';
		$out  = '<table class="sitestaffr-ch-table sitestaffr-ub-rank"><thead><tr><th scope="col">' . esc_html__( 'Page', 'sitestaffr' ) . '</th><th scope="col">' . esc_html__( 'Leads', 'sitestaffr' ) . '</th><th scope="col">' . esc_html__( 'Conversations', 'sitestaffr' ) . '</th></tr></thead><tbody>';
		$rank = 0;
		foreach ( $rows as $row ) {
			$unknown = ! empty( $row['is_unknown'] );
			$url     = $unknown ? '' : (string) $row['page'];
			$host    = '' !== $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
			$scheme  = '' !== $url ? wp_parse_url( $url, PHP_URL_SCHEME ) : '';
			if ( ! is_string( $host ) || '' === (string) $home_host || strtolower( $host ) !== strtolower( (string) $home_host ) || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				$url = '';
			}
			// The short name shows; the full title is the tooltip (#602).
			$name = $unknown ? $unknown_label : SiteStaffr_Usage_Summary::page_name( $row );
			$full = $unknown || '' === (string) $row['title'] ? $name : (string) $row['title'];
			if ( $unknown ) {
				$cell = '<span class="sitestaffr-ub-rk"></span><span class="sitestaffr-ub-pg">' . esc_html( $name ) . '</span>';
			} else {
				++$rank;
				$cell  = '<span class="sitestaffr-ub-rk">' . (int) $rank . '</span>';
				$cell .= '' !== $url
					/* translators: %s: a page title. */
					? '<a class="sitestaffr-ub-pg" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" title="' . esc_attr( sprintf( __( '%s (opens in a new tab)', 'sitestaffr' ), $full ) ) . '"><span>' . esc_html( $name ) . '</span>' . $ext . '</a>'
					: '<span class="sitestaffr-ub-pg" title="' . esc_attr( $full ) . '"><span>' . esc_html( $name ) . '</span></span>';
			}
			// The flex row sits inside the cell, so the cell stays a table cell and its rule lines up (#605).
			$out .= '<tr' . ( $unknown ? ' class="is-unknown"' : '' ) . '><td><div class="sitestaffr-ub-pc">' . $cell . '</div></td>'
				. '<td>' . ( $unknown ? '' : '<b>' ) . esc_html( number_format_i18n( (int) $row['leads'] ) ) . ( $unknown ? '' : '</b>' ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( (int) $row['conversations'] ) ) . '</td></tr>';
		}
		return $out . '</tbody></table>';
	}

	/**
	 * "Where conversations started" (#592 round 7, 5-rev2), from SiteStaffr_Usage_Summary::sources():
	 * tiles, or one line when everything came from the chat widget. '' when there is nothing to show.
	 *
	 * @param array  $sources From SiteStaffr_Usage_Summary::sources().
	 * @param string $add_url Where "Add a button" goes; '' for none (the shared report, #605).
	 */
	public static function sources( array $sources, $add_url = '' ) {
		$icons = array(
			'widget' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
			'button' => '<rect x="2" y="7" width="20" height="10" rx="5"/><path d="M8 12h8"/>',
			'form'   => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>',
		);
		$icon  = static function ( $name ) use ( $icons ) {
			return '<svg class="sitestaffr-ub-src-i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $icons[ $name ] . '</svg>';
		};
		$nf    = static function ( $n ) {
			return esc_html( number_format_i18n( (int) $n ) );
		};

		if ( 'widget' === $sources['state'] ) {
			return '<p class="sitestaffr-ub-src-one">' . $icon( 'widget' ) . '<span>' . esc_html(
				sprintf(
					/* translators: %s: conversations. */
					_n( 'The %s conversation started in the chat widget.', 'All %s conversations started in the chat widget.', (int) $sources['total'], 'sitestaffr' ),
					number_format_i18n( (int) $sources['total'] )
				)
			) . '</span>' . ( '' !== (string) $add_url ? '<a class="sitestaffr-ub-link sitestaffr-ub-src-add" href="' . esc_url( $add_url ) . '">' . esc_html__( 'Add a button', 'sitestaffr' ) . '</a>' : '' ) . '</p>';
		}
		if ( 'tiles' !== $sources['state'] || empty( $sources['tiles'] ) ) {
			return '';
		}

		$subs = array(
			'widget'  => __( 'Corner of every page', 'sitestaffr' ),
			'button'  => __( 'Button', 'sitestaffr' ),
			'form'    => __( 'Button, opens a form', 'sitestaffr' ),
			'buttons' => __( 'All buttons, before each was counted', 'sitestaffr' ),
		);
		$out  = '<ul class="sitestaffr-ub-src n' . min( 5, count( $sources['tiles'] ) ) . '">';
		foreach ( $sources['tiles'] as $tile ) {
			$none  = 'none' === $tile['kind'];
			$kind  = $none ? ( ! empty( $tile['form'] ) ? 'form' : 'button' ) : $tile['kind'];
			$out  .= '<li' . ( $none ? ' class="is-none"' : '' ) . '><div class="sitestaffr-ub-src-h">' . $icon( 'buttons' === $kind ? 'button' : $kind ) . '<div><b>' . esc_html( $tile['label'] ) . '</b><span>' . esc_html( $subs[ $kind ] ) . '</span></div></div>';
			if ( $none ) {
				$out .= '<p class="sitestaffr-ub-src-none">' . esc_html__( 'No conversations yet', 'sitestaffr' ) . '</p>';
			} else {
				$out .= '<p class="sitestaffr-ub-src-n"><b>' . $nf( $tile['leads'] ) . '</b> ' . esc_html( _n( 'lead', 'leads', (int) $tile['leads'], 'sitestaffr' ) ) . '</p>';
				/* translators: %s: conversations. */
				$out .= '<p class="sitestaffr-ub-src-s">' . esc_html( sprintf( _n( 'from %s conversation', 'from %s conversations', (int) $tile['conversations'], 'sitestaffr' ), number_format_i18n( (int) $tile['conversations'] ) ) ) . '</p>';
			}
			$out .= '</li>';
		}
		return $out . '</ul>';
	}

	/**
	 * "Where conversations started" for the shared report (#643): a table like Top pages and Week by
	 * week, since tiles broke long button names mid-word on paper. Each place a conversation can start,
	 * what it is on a quiet second line, then its leads and conversations; most leads first, and a
	 * button nobody has used yet shows a dash. One line when everything came from the chat widget.
	 *
	 * @param array $sources From SiteStaffr_Usage_Summary::sources().
	 */
	public static function sources_table( array $sources ) {
		if ( 'tiles' !== $sources['state'] || empty( $sources['tiles'] ) ) {
			return self::sources( $sources );
		}
		$subs = array(
			'widget'  => __( 'Corner of every page', 'sitestaffr' ),
			'button'  => __( 'Button', 'sitestaffr' ),
			'form'    => __( 'Button, opens a form', 'sitestaffr' ),
			'buttons' => __( 'All buttons, before each was counted', 'sitestaffr' ),
		);
		$rows = array_values( $sources['tiles'] );
		$keys = array_keys( $rows );
		// Most leads, then most conversations; the unused last. The index breaks ties, so the order
		// holds on PHP versions whose sort is not stable.
		usort(
			$keys,
			static function ( $a, $b ) use ( $rows ) {
				$na = 'none' === $rows[ $a ]['kind'];
				$nb = 'none' === $rows[ $b ]['kind'];
				if ( $na !== $nb ) {
					return $na ? 1 : -1;
				}
				$by = array( (int) $rows[ $b ]['leads'] - (int) $rows[ $a ]['leads'], (int) $rows[ $b ]['conversations'] - (int) $rows[ $a ]['conversations'], $a - $b );
				foreach ( $by as $d ) {
					if ( 0 !== $d ) {
						return $d;
					}
				}
				return 0;
			}
		);
		$out = '<table class="sitestaffr-ch-table sitestaffr-ub-srct"><thead><tr><th scope="col">' . esc_html__( 'Started from', 'sitestaffr' ) . '</th><th scope="col">' . esc_html__( 'Leads', 'sitestaffr' ) . '</th><th scope="col">' . esc_html__( 'Conversations', 'sitestaffr' ) . '</th></tr></thead><tbody>';
		foreach ( $keys as $i ) {
			$row  = $rows[ $i ];
			$none = 'none' === $row['kind'];
			$kind = $none ? ( ! empty( $row['form'] ) ? 'form' : 'button' ) : $row['kind'];
			$out .= '<tr' . ( $none ? ' class="is-none"' : '' ) . '><td><b>' . esc_html( $row['label'] ) . '</b><small>' . esc_html( $subs[ $kind ] ) . '</small></td>'
				. ( $none
					? '<td>&mdash;</td><td>&mdash;</td>'
					: '<td><b>' . esc_html( number_format_i18n( (int) $row['leads'] ) ) . '</b></td><td>' . esc_html( number_format_i18n( (int) $row['conversations'] ) ) . '</td>' )
				. '</tr>';
		}
		return $out . '</tbody></table>';
	}

	/**
	 * A hover, tap and keyboard target over a chart (#592 round 5, mockup 3): a see-through band that
	 * tints while active, read out by its aria-label, and the tooltip it opens. ($ax, $ay) is where the
	 * tooltip points, in the chart's own units; $dot moves the chart's hover dot there.
	 *
	 * @param array $tip The tooltip's heading, then its lines.
	 */
	private static function hit( $x, $y, $w, $h, $ax, $ay, array $tip, $dot ) {
		return '<rect class="hit" x="' . self::n( $x ) . '" y="' . self::n( $y ) . '" width="' . self::n( max( 1, $w ) ) . '" height="' . self::n( max( 1, $h ) ) . '" tabindex="0"' . self::tip_attrs( $tip, $ax, $ay ) . ( $dot ? ' data-dot="1"' : '' ) . '/>';
	}

	/** The tooltip's data attributes (heading, lines, anchor) and an aria-label that says the same. */
	private static function tip_attrs( array $tip, $ax, $ay ) {
		$tip   = array_values( array_filter( array_map( 'strval', $tip ), 'strlen' ) );
		$title = (string) array_shift( $tip );
		$label = empty( $tip ) ? $title : $title . ': ' . implode( ', ', $tip );
		return ' aria-label="' . esc_attr( $label ) . '" data-tip-h="' . esc_attr( $title ) . '" data-tip="' . esc_attr( implode( '|', $tip ) ) . '" data-ax="' . self::n( $ax ) . '" data-ay="' . self::n( $ay ) . '"';
	}

	private static function frame( $variant, $slots, $max ) {
		$s     = isset( self::SIZES[ $variant ] ) ? self::SIZES[ $variant ] : self::SIZES['lg'];
		$scale = self::scale( $max );
		return array(
			'w'      => $s[0],
			'h'      => $s[1],
			'left'   => $s[2],
			'right'  => $s[0] - $s[3],
			'top'    => $s[4],
			'bottom' => $s[1] - $s[5],
			'font'   => $s[6],
			'slots'  => max( 1, (int) $slots ),
			'step'   => $scale['step'],
			'max'    => max( 1, $scale['top'] ),
		);
	}

	private static function x( array $f, $i ) {
		return $f['left'] + ( $f['right'] - $f['left'] ) * min( $f['slots'], max( 0, (float) $i ) ) / $f['slots'];
	}

	private static function y( array $f, $v ) {
		return $f['bottom'] - ( $f['bottom'] - $f['top'] ) * min( $f['max'], max( 0, (float) $v ) ) / $f['max'];
	}

	private static function n( $v ) {
		return number_format( (float) $v, 1, '.', '' );
	}

	private static function open( array $f, $aria ) {
		return '<svg class="sitestaffr-ch" viewBox="0 0 ' . (int) $f['w'] . ' ' . (int) $f['h'] . '" font-size="' . esc_attr( $f['font'] ) . '" role="img" aria-label="' . esc_attr( $aria ) . '">';
	}

	private static function grid( array $f ) {
		$out = '';
		for ( $tick = 0; $tick <= $f['max']; $tick += $f['step'] ) {
			$y    = self::y( $f, $tick );
			$out .= '<line class="g" x1="' . self::n( $f['left'] ) . '" y1="' . self::n( $y ) . '" x2="' . self::n( $f['right'] ) . '" y2="' . self::n( $y ) . '"/>';
			$out .= '<text class="ax" x="' . self::n( $f['left'] - 6 ) . '" y="' . self::n( $y + 4 ) . '" text-anchor="end">' . esc_html( number_format_i18n( $tick ) ) . '</text>';
		}
		return $out;
	}

	private static function x_labels( array $f, array $labels ) {
		$out = '';
		foreach ( $labels as $label ) {
			$x      = self::x( $f, $label[0] );
			$anchor = $x <= $f['left'] + 1 ? 'start' : ( $x >= $f['right'] - 1 ? 'end' : 'middle' );
			$out   .= '<text class="ax' . ( ! empty( $label[2] ) ? ' now-t' : '' ) . '" x="' . self::n( $x ) . '" y="' . self::n( $f['h'] - 6 ) . '" text-anchor="' . $anchor . '">' . esc_html( $label[1] ) . '</text>';
		}
		return $out;
	}
}
