<?php
/**
 * What one cycle of Usage & Billing says, shaped once for the page and its shared report
 * (plugin #284: round 4 mockup 1 and report-rev1, 2026-10-26).
 *
 * Takes SiteStaffr_Usage_Cycle::get_stats() for the cycle and for the one before it, and returns
 * the day rows, leads by week, the "than all of September" lines, the highlights and the cycle's
 * name. Pure: no database and no options, so tests/unit/usage-summary-284-test.php runs it under
 * plain php. Strings that carry <b> or <strong> are escaped here; print them through
 * wp_kses( $html, SiteStaffr_Usage_Summary::KSES ).
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Usage_Summary {

	/** The tags the html strings returned here may carry. */
	const KSES = array(
		'b'      => array(),
		'strong' => array(),
	);

	/** Ranked pages shown under "Top pages" (plus "Not recorded" when there is one). */
	const TOP_PAGES = 5;

	/**
	 * Everything the page and the report print about the cycle's activity.
	 *
	 * @param array      $stats get_stats( $offset ).
	 * @param array|null $prev  get_stats( $offset + 1, false ), or null.
	 * @param DateTimeZone $tz  The display zone (Eastern).
	 * @return array
	 */
	public static function build( array $stats, $prev, DateTimeZone $tz ) {
		$window     = $stats['window'];
		$is_current = 0 === (int) $window['offset'];
		// Days walk the display zone, as by_day() keyed them; the *_dt edges are the site's clock (#601).
		// The end is exclusive: a past October ends at midnight on Nov 1, which is not an October day.
		$last_ts    = max( (int) $window['start_ts'], (int) $window['query_end_ts'] - 1 );
		$days       = self::days( wp_date( 'Y-m-d H:i:s', (int) $window['start_ts'], $tz ), wp_date( 'Y-m-d H:i:s', $last_ts, $tz ), $stats['daily_volume'], $stats['daily_minutes'], $stats['daily_leads'] );
		$busiest    = self::busiest( $days );
		$after      = ( 'configured' === $stats['hours_state'] ) ? $stats['after_hours'] : null;
		$has_prev   = is_array( $prev ) && ( (int) $prev['conversations'] > 0 || (int) $prev['minutes_used'] > 0 );
		$words      = $has_prev ? self::prev_words( (int) $prev['window']['start_ts'], (int) $prev['window']['end_ts'], $is_current, $tz ) : null;

		$compare = array(
			'leads'         => '',
			'conversations' => '',
			'minutes'       => '',
			'avg'           => '',
		);
		if ( $has_prev ) {
			$compare['leads']         = self::more_or_fewer( (int) $stats['leads'], (int) $prev['leads'], $words['than'] );
			$compare['conversations'] = self::more_or_fewer( (int) $stats['conversations'], (int) $prev['conversations'], $words['than'] );
			/* translators: 1: voice minutes, 2: "in September" or "in the cycle before". */
			$compare['minutes'] = sprintf( __( '%1$s %2$s', 'sitestaffr' ), number_format_i18n( (int) $prev['minutes_used'] ), $words['in'] );
			if ( (float) $prev['avg_seconds'] > 0 ) {
				/* translators: 1: a length like "6m 02s", 2: "in September" or "in the cycle before". */
				$compare['avg'] = sprintf( __( '%1$s %2$s', 'sitestaffr' ), self::duration( $prev['avg_seconds'] ), $words['in'] );
			}
		}

		return array(
			'is_current'  => $is_current,
			'name'        => self::cycle_name( (int) $window['start_ts'], (int) $window['end_ts'], $tz ),
			'is_month'    => self::is_month( (int) $window['start_ts'], (int) $window['end_ts'], $tz ),
			'days'        => $days,
			'weeks'       => self::weeks( $days, $is_current ),
			'busiest'     => $busiest,
			'after_hours' => $after,
			'top_pages'   => self::top_pages( (array) $stats['top_pages'], self::TOP_PAGES ),
			'has_voice'   => (int) $stats['minutes_used'] > 0 || (int) $stats['voice'] > 0 || ( $has_prev && (int) $prev['minutes_used'] > 0 ),
			'avg'         => self::duration( $stats['avg_seconds'] ),
			'compare'     => $compare,
			'highlights'  => self::highlights(
				array(
					'conversations' => (int) $stats['conversations'],
					'leads'         => (int) $stats['leads'],
					'after_hours'   => $after,
					'top_page'      => self::top_lead_page( (array) $stats['top_pages'] ),
					'busiest'       => $busiest,
				)
			),
		);
	}

	/**
	 * One row per day, oldest first: conversations, voice minutes and leads. The walk is the one the
	 * page and the report have always used (whole days from the window's start through its last
	 * queried day, keyed like by_day()), so every daily query lines up with it.
	 *
	 * @param string $start_dt Window start.
	 * @param string $end_dt   Window end (now, for the current cycle).
	 * @param array  $conversations Rows with day_key and total.
	 * @param array  $minutes       Rows with day_key and total.
	 * @param array  $leads         Rows with day_key and total.
	 * @return array<int,array{key:string,conversations:int,minutes:int,leads:int}>
	 */
	public static function days( $start_dt, $end_dt, $conversations, $minutes, $leads ) {
		$maps = array();
		foreach ( array( 'conversations' => $conversations, 'minutes' => $minutes, 'leads' => $leads ) as $field => $rows ) {
			$maps[ $field ] = array();
			foreach ( (array) $rows as $row ) {
				$maps[ $field ][ (string) $row->day_key ] = (int) $row->total;
			}
		}

		$out    = array();
		$cursor = strtotime( gmdate( 'Y-m-d', strtotime( $start_dt . ' UTC' ) ) . ' 00:00:00 UTC' );
		$last   = strtotime( gmdate( 'Y-m-d', strtotime( $end_dt . ' UTC' ) ) . ' 00:00:00 UTC' );
		// Bounded: a cycle is a month, a year at the outside.
		for ( $i = 0; false !== $cursor && false !== $last && $cursor <= $last && $i < 400; $i++ ) {
			$key   = gmdate( 'Y-m-d', $cursor );
			$out[] = array(
				'key'           => $key,
				'conversations' => isset( $maps['conversations'][ $key ] ) ? $maps['conversations'][ $key ] : 0,
				'minutes'       => isset( $maps['minutes'][ $key ] ) ? $maps['minutes'][ $key ] : 0,
				'leads'         => isset( $maps['leads'][ $key ] ) ? $maps['leads'][ $key ] : 0,
			);
			$cursor += 86400;
		}
		return $out;
	}

	/**
	 * Quarter-hour rows on the site's clock, summed into days in the display zone (#601). created_at
	 * is site-local, so DATE(created_at) put a 10 pm Eastern conversation on a UTC site on the next day.
	 *
	 * @param array        $rows    Rows with day_key ("2026-10-31 21:45:00", site clock) and total.
	 * @param DateTimeZone $site_tz The zone created_at is written in.
	 * @param DateTimeZone $tz      The display zone (Eastern).
	 * @return array<int,object{day_key:string,total:int}> Oldest first.
	 */
	public static function by_day( $rows, DateTimeZone $site_tz, DateTimeZone $tz ) {
		$totals = array();
		foreach ( (array) $rows as $row ) {
			try {
				$key = ( new DateTimeImmutable( (string) $row->day_key, $site_tz ) )->setTimezone( $tz )->format( 'Y-m-d' );
			} catch ( Exception $e ) {
				continue;
			}
			$totals[ $key ] = ( isset( $totals[ $key ] ) ? $totals[ $key ] : 0 ) + (int) $row->total;
		}
		ksort( $totals );
		$out = array();
		foreach ( $totals as $key => $total ) {
			$out[] = (object) array(
				'day_key' => $key,
				'total'   => $total,
			);
		}
		return $out;
	}

	/** A day key ("2026-10-09") in a date format, read as the calendar day it names. */
	public static function day_label( $key, $format ) {
		return wp_date( $format, (int) strtotime( $key . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
	}

	/** A period longer than this many days counts by month, not by week (#592 round 5, mockup 4). */
	const WEEKS_MAX_DAYS = 35;

	/**
	 * Leads by week: seven-day runs from the cycle's first day, each named by its first day ("Oct 15"),
	 * with its conversations, leads and voice minutes for the Week by week table. The last run is partial
	 * when it has fewer than seven days, and is drawn lighter; in the current cycle it is the week so
	 * far. A period past five weeks counts calendar months instead (#592 round 5, mockup 4): seven-day
	 * labels in a fixed-width chart collide past five bars.
	 *
	 * @param array $days       From days().
	 * @param bool  $is_current Whether the last day is today.
	 * @return array<int,array{label:string,sub:string,range:string,conversations:int,leads:int,minutes:int,partial:bool,so_far:bool,by:string}>
	 */
	public static function weeks( array $days, $is_current = false ) {
		$by_month = count( $days ) > self::WEEKS_MAX_DAYS;
		$runs     = array();
		if ( $by_month ) {
			foreach ( $days as $day ) {
				$runs[ substr( $day['key'], 0, 7 ) ][] = $day;
			}
			$runs = array_values( $runs );
		} else {
			$runs = array_chunk( $days, 7 );
		}

		$out  = array();
		$last = count( $runs ) - 1;
		foreach ( $runs as $i => $run ) {
			$first   = reset( $run );
			$end     = end( $run );
			$so_far  = $is_current && $i === $last;
			$sub     = $so_far ? __( 'so far', 'sitestaffr' ) : '';
			$partial = $by_month
				? ( $so_far || '01' !== substr( $first['key'], 8, 2 ) || (int) self::day_label( $end['key'], 'j' ) !== (int) self::day_label( $end['key'], 't' ) )
				: count( $run ) < 7;
			if ( $by_month && '' === $sub && '01' !== substr( $first['key'], 8, 2 ) ) {
				/* translators: %s: the first day counted, like "Aug 4". */
				$sub = sprintf( __( 'from %s', 'sitestaffr' ), self::day_label( $first['key'], 'M j' ) );
			}
			$out[] = array(
				'label'         => $by_month ? self::day_label( $first['key'], 'M' ) : self::day_label( $first['key'], 'M j' ),
				'sub'           => $sub,
				'range'         => self::week_label( $first['key'], $end['key'] ),
				'conversations' => (int) array_sum( array_column( $run, 'conversations' ) ),
				'leads'         => (int) array_sum( array_column( $run, 'leads' ) ),
				'minutes'       => (int) array_sum( array_column( $run, 'minutes' ) ),
				'partial'       => $partial,
				'so_far'        => $so_far,
				'by'            => $by_month ? 'month' : 'week',
			);
		}
		return $out;
	}

	/** "Oct 1 to 7", "Oct 29 to Nov 4", or "Oct 31" for a one-day run. */
	public static function week_label( $from, $to ) {
		if ( $from === $to ) {
			return self::day_label( $from, 'M j' );
		}
		$same = substr( $from, 0, 7 ) === substr( $to, 0, 7 );
		/* translators: 1: first day, like "Oct 1". 2: last day, like "7" or "Nov 4". */
		return sprintf( __( '%1$s to %2$s', 'sitestaffr' ), self::day_label( $from, 'M j' ), self::day_label( $to, $same ? 'j' : 'M j' ) );
	}

	/** The week with the most leads (the first, on a tie), its index, or -1 when none had any. */
	public static function best_week( array $weeks ) {
		$best = -1;
		foreach ( array_values( $weeks ) as $i => $week ) {
			if ( (int) $week['leads'] > 0 && ( -1 === $best || (int) $week['leads'] > (int) $weeks[ $best ]['leads'] ) ) {
				$best = $i;
			}
		}
		return $best;
	}

	/**
	 * "Where conversations started" (#592 round 7, 5-rev2): one card in one of three states.
	 *
	 * - 'tiles': the chat widget, then each button by name busiest first (a button that opens a Guided
	 *   Form says so), then "Buttons" for button conversations saved before 1.69.0 recorded which button,
	 *   then each of the owner's buttons with none this period ("No conversations yet").
	 * - 'widget': every conversation came from the chat widget and the owner has made no button.
	 * - 'none': nothing to say (no conversations and no buttons): the card does not show.
	 *
	 * Buttons with no conversations are left out of a period that has pre-1.69.0 button conversations:
	 * those might be theirs, so "No conversations yet" could be false.
	 *
	 * @param array $rows    SiteStaffr_Admin_View_Query_Service::get_conversation_sources().
	 * @param array $buttons Key => array{label:string,has_form:bool,owned:bool}: owned is a button the
	 *                       owner made (not the built-in Default) that is switched on.
	 * @return array{state:string,total:int,tiles:array<int,array{kind:string,label:string,leads:int,conversations:int}>}
	 */
	public static function sources( array $rows, array $buttons ) {
		$widget = array( 'conversations' => 0, 'leads' => 0 );
		$legacy = array( 'conversations' => 0, 'leads' => 0 );
		$named  = array();
		foreach ( $rows as $row ) {
			$convs = (int) $row['conversations'];
			$leads = (int) $row['leads'];
			if ( 'button' !== $row['channel'] ) {
				$widget['conversations'] += $convs;
				$widget['leads']         += $leads;
				continue;
			}
			$key = (string) $row['button'];
			if ( '' === $key ) {
				$legacy['conversations'] += $convs;
				$legacy['leads']         += $leads;
				continue;
			}
			if ( ! isset( $named[ $key ] ) ) {
				$named[ $key ] = array( 'conversations' => 0, 'leads' => 0, 'form' => false );
			}
			$named[ $key ]['conversations'] += $convs;
			$named[ $key ]['leads']         += $leads;
			$named[ $key ]['form']           = $named[ $key ]['form'] || '' !== (string) $row['form'];
		}
		uasort(
			$named,
			static function ( $a, $b ) {
				return $b['conversations'] - $a['conversations'];
			}
		);

		$total = $widget['conversations'] + $legacy['conversations'] + (int) array_sum( array_column( $named, 'conversations' ) );
		$owned = array();
		foreach ( $buttons as $key => $button ) {
			if ( ! empty( $button['owned'] ) ) {
				$owned[ (string) $key ] = $button;
			}
		}

		if ( empty( $named ) && 0 === $legacy['conversations'] && empty( $owned ) ) {
			return array(
				'state' => $widget['conversations'] > 0 ? 'widget' : 'none',
				'total' => $total,
				'tiles' => array(),
			);
		}

		$label = static function ( $key ) use ( $buttons ) {
			if ( isset( $buttons[ $key ]['label'] ) && '' !== (string) $buttons[ $key ]['label'] ) {
				return (string) $buttons[ $key ]['label'];
			}
			return ucwords( str_replace( '-', ' ', (string) $key ) );
		};
		$tiles = array(
			array(
				'kind'          => 'widget',
				'label'         => __( 'Chat widget', 'sitestaffr' ),
				'conversations' => $widget['conversations'],
				'leads'         => $widget['leads'],
			),
		);
		foreach ( $named as $key => $counts ) {
			$tiles[] = array(
				'kind'          => ( $counts['form'] || ! empty( $buttons[ $key ]['has_form'] ) ) ? 'form' : 'button',
				'label'         => $label( $key ),
				'conversations' => $counts['conversations'],
				'leads'         => $counts['leads'],
			);
		}
		if ( $legacy['conversations'] > 0 ) {
			$tiles[] = array(
				'kind'          => 'buttons',
				'label'         => __( 'Buttons', 'sitestaffr' ),
				'conversations' => $legacy['conversations'],
				'leads'         => $legacy['leads'],
			);
		} else {
			foreach ( $owned as $key => $button ) {
				if ( ! isset( $named[ $key ] ) ) {
					$tiles[] = array(
						'kind'          => 'none',
						'label'         => $label( $key ),
						'form'          => ! empty( $button['has_form'] ),
						'conversations' => 0,
						'leads'         => 0,
					);
				}
			}
		}

		return array(
			'state' => 'tiles',
			'total' => $total,
			'tiles' => $tiles,
		);
	}

	/** The day with the most conversations (the first, on a tie), or null when none had any. */
	public static function busiest( array $days ) {
		$best = null;
		foreach ( $days as $day ) {
			if ( $day['conversations'] > 0 && ( null === $best || $day['conversations'] > $best['conversations'] ) ) {
				$best = $day;
			}
		}
		return $best;
	}

	/** The first $limit ranked pages, then "Not recorded" when it exists (get_top_source_pages() puts it last). */
	public static function top_pages( array $rows, $limit ) {
		$ranked  = array();
		$unknown = null;
		foreach ( $rows as $row ) {
			if ( ! empty( $row['is_unknown'] ) ) {
				$unknown = $row;
			} elseif ( count( $ranked ) < $limit ) {
				$ranked[] = $row;
			}
		}
		if ( null !== $unknown ) {
			$ranked[] = $unknown;
		}
		return $ranked;
	}

	/** The recorded page with the most leads: its short name, full title and leads, or null when no page has one. */
	public static function top_lead_page( array $rows ) {
		$best = null;
		foreach ( $rows as $row ) {
			if ( empty( $row['is_unknown'] ) && (int) $row['leads'] > 0 && ( null === $best || (int) $row['leads'] > $best['leads'] ) ) {
				$best = array(
					'name'  => self::page_name( $row ),
					'title' => '' !== (string) $row['title'] ? (string) $row['title'] : (string) $row['page'],
					'leads' => (int) $row['leads'],
				);
			}
		}
		return $best;
	}

	/** What a Top pages row is called: its short name when name_pages() gave it one, else its title, else its address. */
	public static function page_name( array $row ) {
		foreach ( array( 'name', 'title', 'page' ) as $key ) {
			if ( isset( $row[ $key ] ) && '' !== (string) $row[ $key ] ) {
				return (string) $row[ $key ];
			}
		}
		return '';
	}

	/**
	 * Gives each recorded Top pages row a short 'name' (#602, round 5 mockup 2): the page's own title
	 * without the site name or tagline, then the post's own title, then its path. The full title
	 * stays in 'title' for the tooltip.
	 *
	 * @param array         $rows       get_top_source_pages() rows.
	 * @param array         $site       name (blogname), tagline (blogdescription), home (home_url()).
	 * @param callable|null $post_title Given a page address, the post's own title or ''.
	 * @return array
	 */
	public static function name_pages( array $rows, array $site, $post_title = null ) {
		foreach ( $rows as $i => $row ) {
			if ( ! empty( $row['is_unknown'] ) ) {
				continue;
			}
			$url  = (string) $row['page'];
			$name = self::short_page_name( (string) $row['title'], $url, $site );
			if ( '' === $name && is_callable( $post_title ) ) {
				$name = self::short_page_name( (string) call_user_func( $post_title, $url ), $url, $site );
			}
			if ( '' === $name ) {
				$name = self::page_path( $url, isset( $site['home'] ) ? (string) $site['home'] : '' );
			}
			$rows[ $i ]['name'] = '' !== $name ? $name : $url;
		}
		return $rows;
	}

	/**
	 * A page's short name from its title: "Home page" for the front page, otherwise the title with
	 * a trailing or leading site name or tagline taken off ("HydraFacial | Lumière Aesthetics" is
	 * "HydraFacial"). '' when nothing is left (the title was only the site name).
	 *
	 * @param string $title The page title the conversation recorded.
	 * @param string $url   The page address.
	 * @param array  $site  name, tagline, home.
	 */
	public static function short_page_name( $title, $url, array $site ) {
		$home = isset( $site['home'] ) ? (string) $site['home'] : '';
		if ( '' !== (string) $url && '/' === self::page_path( $url, $home ) ) {
			return __( 'Home page', 'sitestaffr' );
		}

		$title   = self::plain( $title );
		$needles = array();
		foreach ( array( 'tagline', 'name' ) as $key ) {
			$needle = isset( $site[ $key ] ) ? self::plain( $site[ $key ] ) : '';
			if ( '' !== $needle ) {
				$needles[] = $needle;
			}
		}
		if ( '' === $title || empty( $needles ) ) {
			return $title;
		}
		// Longest first, so a tagline that contains the site name goes as a whole.
		usort(
			$needles,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);

		// A separator: | · • » or a dash, with or without spaces; a hyphen, ~ or / only between spaces; a colon before a space.
		$sep = '(?:\s*[|\x{00B7}\x{2022}\x{00BB}\x{2013}\x{2014}]\s*|\s+[-~\/]\s+|:\s+)';
		do {
			$before = $title;
			foreach ( $needles as $needle ) {
				$quoted = preg_quote( $needle, '/' );
				if ( preg_match( '/^' . $quoted . '$/iu', $title ) ) {
					return '';
				}
				foreach ( array( '/^(.+?)' . $sep . $quoted . '$/iu', '/^' . $quoted . $sep . '(.+)$/iu' ) as $pattern ) {
					$cut = preg_replace( $pattern, '$1', $title );
					// null is a title that is not valid UTF-8: keep it as it is.
					$title = is_string( $cut ) ? trim( $cut ) : $title;
				}
			}
		} while ( $title !== $before && '' !== $title );

		return $title;
	}

	/** A page's path under the site, like "/pricing", or "/" for the front page. '' when the address has none. */
	public static function page_path( $url, $home ) {
		$path = parse_url( (string) $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure: runs without WordPress in the unit test.
		$path = is_string( $path ) ? '/' . trim( rawurldecode( $path ), '/' ) : '/';
		$base = parse_url( (string) $home, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$base = is_string( $base ) ? '/' . trim( $base, '/' ) : '/';
		if ( '/' !== $base ) {
			if ( 0 === strcasecmp( $path, $base ) ) {
				return '/';
			}
			if ( 0 === stripos( $path, $base . '/' ) ) {
				$path = substr( $path, strlen( $base ) );
			}
		}
		return '' === (string) $url ? '' : $path;
	}

	/** Text without entities or extra spaces. */
	private static function plain( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$flat = preg_replace( '/\s+/u', ' ', $text );
		return trim( is_string( $flat ) ? $flat : $text );
	}

	/** Whether the cycle is a calendar month (starts on the 1st, ends in the same month). */
	public static function is_month( $start_ts, $end_ts, DateTimeZone $tz ) {
		$last = ( $end_ts - $start_ts > 86400 ) ? $end_ts - 86400 : $end_ts;
		return '1' === wp_date( 'j', $start_ts, $tz ) && wp_date( 'Y-m', $start_ts, $tz ) === wp_date( 'Y-m', $last, $tz );
	}

	/** "October 2026", or "Oct 20 to Nov 19" for a cycle that is not a calendar month. */
	public static function cycle_name( $start_ts, $end_ts, DateTimeZone $tz ) {
		if ( self::is_month( $start_ts, $end_ts, $tz ) ) {
			return wp_date( 'F Y', $start_ts, $tz );
		}
		$last = ( $end_ts - $start_ts > 86400 ) ? $end_ts - 86400 : $end_ts;
		/* translators: 1: first day of the cycle, 2: last day, like "Oct 20" and "Nov 19". */
		return sprintf( __( '%1$s to %2$s', 'sitestaffr' ), wp_date( 'M j', $start_ts, $tz ), wp_date( 'M j', $last, $tz ) );
	}

	/**
	 * How the cycle before is named in a comparison. The current cycle is only part done, so it
	 * compares against "all of September"; a past cycle against "September".
	 *
	 * @return array{than:string,in:string}
	 */
	public static function prev_words( $start_ts, $end_ts, $is_current, DateTimeZone $tz ) {
		if ( self::is_month( $start_ts, $end_ts, $tz ) ) {
			$month = wp_date( 'F', $start_ts, $tz );
			return array(
				/* translators: %s: a month, like "September". */
				'than' => $is_current ? sprintf( __( 'all of %s', 'sitestaffr' ), $month ) : $month,
				/* translators: %s: a month, like "September". */
				'in'   => sprintf( __( 'in %s', 'sitestaffr' ), $month ),
			);
		}
		return array(
			'than' => __( 'the cycle before', 'sitestaffr' ),
			'in'   => __( 'in the cycle before', 'sitestaffr' ),
		);
	}

	/** "<strong>8 more</strong> than all of September", "<strong>3 fewer</strong> than ...", or "Same as ...". Escaped. */
	public static function more_or_fewer( $now, $prev, $than ) {
		$diff = (int) $now - (int) $prev;
		if ( 0 === $diff ) {
			/* translators: %s: "all of September", "September" or "the cycle before". */
			return esc_html( sprintf( __( 'Same as %s', 'sitestaffr' ), $than ) );
		}
		$amount = $diff > 0
			/* translators: %s: a number. */
			? sprintf( __( '%s more', 'sitestaffr' ), number_format_i18n( $diff ) )
			/* translators: %s: a number. */
			: sprintf( __( '%s fewer', 'sitestaffr' ), number_format_i18n( -$diff ) );
		/* translators: 1: "8 more" or "3 fewer", 2: "all of September", "September" or "the cycle before". */
		return sprintf( esc_html__( '%1$s than %2$s', 'sitestaffr' ), '<strong>' . esc_html( $amount ) . '</strong>', esc_html( $than ) );
	}

	/** A length like "6m 27s". */
	public static function duration( $seconds ) {
		$total = (int) round( max( 0, (float) $seconds ) );
		return sprintf( '%dm %02ds', intdiv( $total, 60 ), $total % 60 );
	}

	/** A share as a whole percent, rounded like the after-hours donut so the two always agree. */
	public static function percent( $part, $whole ) {
		$whole = max( 0, (int) $whole );
		return ( 0 === $whole ? 0 : min( 100, (int) round( 100 * max( 0, (int) $part ) / $whole ) ) ) . '%';
	}

	/**
	 * Up to four short stats, each only when its numbers exist (#602, round 5 mockup 2, with after
	 * hours as a percentage): a big value, a short label under it, and for the top page its full
	 * title as a tooltip. Plain text: the page escapes it.
	 *
	 * @param array $in conversations, leads, after_hours (get_after_hours_stats() or null when
	 *                  hours are not set), top_page (top_lead_page()), busiest (busiest()).
	 * @return array<int,array{icon:string,value:string,label:string,title:string}>
	 */
	public static function highlights( array $in ) {
		$out   = array();
		$convs = (int) $in['conversations'];
		$leads = (int) $in['leads'];

		if ( $convs > 0 && $leads > 0 ) {
			$out[] = array(
				'icon'  => 'user',
				'value' => self::percent( $leads, $convs ),
				'label' => __( 'left contact details', 'sitestaffr' ),
				'title' => '',
			);
		}

		$after = $in['after_hours'];
		if ( is_array( $after ) && (int) $after['after_hours'] > 0 ) {
			$after_leads = (int) $after['after_hours_leads'];
			$out[]       = array(
				'icon'  => 'moon',
				'value' => self::percent( (int) $after['after_hours'], (int) $after['total'] ),
				'label' => $after_leads > 0
					/* translators: %s: leads among the after-hours conversations. */
					? sprintf( _n( 'after hours, %s lead', 'after hours, %s leads', $after_leads, 'sitestaffr' ), number_format_i18n( $after_leads ) )
					: __( 'after hours', 'sitestaffr' ),
				'title' => '',
			);
		}

		if ( ! empty( $in['top_page'] ) ) {
			$name  = (string) $in['top_page']['name'];
			$full  = isset( $in['top_page']['title'] ) ? (string) $in['top_page']['title'] : '';
			$out[] = array(
				'icon'  => 'page',
				'value' => $name,
				/* translators: %s: the leads that page brought. */
				'label' => sprintf( __( 'most leads, %s', 'sitestaffr' ), number_format_i18n( (int) $in['top_page']['leads'] ) ),
				'title' => $full !== $name ? $full : '',
			);
		}

		if ( ! empty( $in['busiest'] ) && (int) $in['busiest']['conversations'] >= 2 ) {
			$out[] = array(
				'icon'  => 'cal',
				'value' => self::day_label( $in['busiest']['key'], 'D, M j' ),
				/* translators: %s: that day's conversations. */
				'label' => sprintf( __( 'busiest day, %s conversations', 'sitestaffr' ), number_format_i18n( (int) $in['busiest']['conversations'] ) ),
				'title' => '',
			);
		}

		return $out;
	}
}
