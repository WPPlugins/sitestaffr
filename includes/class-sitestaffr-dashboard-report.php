<?php
/**
 * Dashboard report card decisions (plugin #438).
 *
 * WordPress-independent so plain-PHP tests can pin every rule. The view and
 * the query service hand it rows; it never queries or translates.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Dashboard_Report {

	const PERIODS = array( 'week', 'month', 'all' );

	/** Most monthly bars the all-time chart shows (the newest ones). */
	const MAX_MONTH_BARS = 24;

	public static function normalize_period( $raw ) {
		$raw = strtolower( trim( (string) $raw ) );
		return in_array( $raw, self::PERIODS, true ) ? $raw : 'week';
	}

	/**
	 * Window for a period, plus the same elapsed slice of the previous one.
	 *
	 * @param string            $period    week|month|all.
	 * @param DateTimeImmutable $now_local Now, in the site timezone.
	 * @param int               $first_ts  First real conversation (UTC epoch), for all time.
	 * @return array
	 */
	public static function period_window( $period, DateTimeImmutable $now_local, $first_ts = 0 ) {
		$end = $now_local->getTimestamp();

		if ( 'all' === $period ) {
			return array(
				'start_ts'      => $first_ts > 0 ? (int) $first_ts : $end,
				'end_ts'        => $end,
				'prev_start_ts' => null,
				'prev_end_ts'   => null,
				'bucket'        => 'month',
				'days'          => 0,
			);
		}

		if ( 'month' === $period ) {
			$start      = $now_local->modify( 'first day of this month' )->setTime( 0, 0, 0 );
			$prev_start = $start->modify( '-1 month' );
			$elapsed    = $end - $start->getTimestamp();
			$prev_last  = $start->getTimestamp() - 1;
			return array(
				'start_ts'      => $start->getTimestamp(),
				'end_ts'        => $end,
				'prev_start_ts' => $prev_start->getTimestamp(),
				'prev_end_ts'   => min( $prev_start->getTimestamp() + $elapsed, $prev_last ),
				'bucket'        => 'day',
				'days'          => (int) $start->format( 't' ),
			);
		}

		$start = $now_local->setTime( 0, 0, 0 )->modify( '-' . ( (int) $now_local->format( 'N' ) - 1 ) . ' days' );
		return array(
			'start_ts'      => $start->getTimestamp(),
			'end_ts'        => $end,
			'prev_start_ts' => $start->modify( '-7 days' )->getTimestamp(),
			'prev_end_ts'   => $now_local->modify( '-7 days' )->getTimestamp(),
			'bucket'        => 'day',
			'days'          => 7,
		);
	}

	/**
	 * One entry per person: conversations joined by phone digits or email.
	 *
	 * A row that has both a phone and an email links the two, so an
	 * email-only conversation joins the person who left that email on a
	 * phone-and-email conversation, whichever of them came first. Joined as
	 * connected groups, the same way tally_add() counts the people tile.
	 *
	 * @param array $rows Objects with id, ts, lead_name, lead_phone, lead_email, is_qualified_lead.
	 * @return array
	 */
	public static function group_people( array $rows ) {
		usort(
			$rows,
			function ( $a, $b ) {
				return (int) $b->ts - (int) $a->ts;
			}
		);

		// First pass links every key; the second reads each row's group, newest first.
		$index  = array(); // 'p:digits', 'e:email' or 'id:N' => node.
		$parent = array();
		$linked = array();
		foreach ( $rows as $row ) {
			$keys = self::person_keys( trim( (string) $row->lead_phone ), strtolower( trim( (string) $row->lead_email ) ) );
			if ( empty( $keys ) ) {
				if ( empty( $row->is_qualified_lead ) ) {
					continue;
				}
				$keys[] = 'id:' . (int) $row->id; // Qualified with no contact: a person of its own.
			}
			self::link_keys( $index, $parent, $keys );
			$linked[] = array( $row, $keys[0] );
		}

		$people = array();
		$groups = array(); // root node => person position.
		foreach ( $linked as $pair ) {
			list( $row, $key ) = $pair;
			$phone = trim( (string) $row->lead_phone );
			$email = trim( (string) $row->lead_email );
			$root  = self::tally_find( $parent, $index[ $key ] );
			if ( ! isset( $groups[ $root ] ) ) {
				$groups[ $root ] = count( $people );
				$people[]        = array(
					'name'      => '',
					'phone'     => '',
					'email'     => '',
					'ids'       => array(),
					'latest_ts' => (int) $row->ts,
					'count'     => 0,
				);
			}
			$pos = $groups[ $root ];

			$name = self::strip_name( (string) $row->lead_name );
			if ( '' === $people[ $pos ]['name'] && '' !== $name ) {
				$people[ $pos ]['name'] = $name;
			}
			if ( '' === $people[ $pos ]['phone'] && '' !== $phone ) {
				$people[ $pos ]['phone'] = $phone;
			}
			if ( '' === $people[ $pos ]['email'] && '' !== $email ) {
				$people[ $pos ]['email'] = $email;
			}
			$people[ $pos ]['ids'][] = (int) $row->id;
			$people[ $pos ]['count']++;
		}

		foreach ( $people as &$person ) {
			sort( $person['ids'] );
		}
		unset( $person );

		return array_values( $people );
	}

	/**
	 * The waiting banner: total, up to $max_names names, and "N others".
	 *
	 * @param array $people   From group_people().
	 * @param int   $max_names Names to show.
	 * @return array
	 */
	public static function banner( array $people, $max_names = 2 ) {
		$names = array();
		foreach ( $people as $person ) {
			if ( count( $names ) >= $max_names ) {
				break;
			}
			if ( '' !== $person['name'] ) {
				$names[] = $person['name'];
			}
		}
		return array(
			'total'  => count( $people ),
			'names'  => $names,
			'others' => max( 0, count( $people ) - count( $names ) ),
		);
	}

	/**
	 * Headline numbers for a window's rows.
	 *
	 * @param array        $rows      Rows already inside the window (with ts, call_duration).
	 * @param DateTimeZone $tz        Site timezone.
	 * @param callable     $is_closed function( DateTimeImmutable $local ): bool.
	 * @return array
	 */
	public static function totals( array $rows, DateTimeZone $tz, $is_closed ) {
		$tally = self::tally_start( $tz, $is_closed );
		self::tally_add( $tally, $rows );
		return self::tally_totals( $tally );
	}

	/**
	 * Chart bars: one per day (week, month) or per month (all time), split open/closed.
	 *
	 * @param array             $rows      Rows inside the window.
	 * @param array             $window    From period_window().
	 * @param DateTimeImmutable $now_local Now, local.
	 * @param callable          $is_closed function( DateTimeImmutable $local ): bool.
	 * @return array
	 */
	public static function buckets( array $rows, array $window, DateTimeImmutable $now_local, $is_closed ) {
		$tally = self::tally_start( $now_local->getTimezone(), $is_closed, $window, $now_local );
		self::tally_add( $tally, $rows );
		return self::tally_bars( $tally );
	}

	/**
	 * A running tally of a window's totals and bars, fed rows chunk by chunk.
	 *
	 * The all-time window can hold every conversation a site ever had, so the
	 * Dashboard never holds them all at once: the query service hands over one
	 * chunk at a time and only these counters (plus a small key index for the
	 * people count) are kept. totals() and buckets() are this tally over one chunk.
	 *
	 * @param DateTimeZone           $tz        Site timezone.
	 * @param callable               $is_closed function( DateTimeImmutable $local ): bool.
	 * @param array|null             $window    From period_window(), when bars are wanted.
	 * @param DateTimeImmutable|null $now_local Now, local, when bars are wanted.
	 * @return array
	 */
	public static function tally_start( DateTimeZone $tz, $is_closed, $window = null, $now_local = null ) {
		$bars   = array();
		$format = 'Y-m-d';
		if ( is_array( $window ) && $now_local instanceof DateTimeImmutable ) {
			$start  = ( new DateTimeImmutable( '@' . $window['start_ts'] ) )->setTimezone( $tz );
			$format = 'month' === $window['bucket'] ? 'Y-m' : 'Y-m-d';
			if ( 'month' === $window['bucket'] ) {
				$cursor = $start->modify( 'first day of this month' )->setTime( 0, 0, 0 );
				$last   = $now_local->modify( 'first day of this month' )->setTime( 0, 0, 0 );
				while ( $cursor <= $last ) {
					$bars[ $cursor->format( $format ) ] = array( 'key' => $cursor->format( $format ), 'ts' => $cursor->getTimestamp(), 'open' => 0, 'closed' => 0 );
					$cursor = $cursor->modify( '+1 month' );
				}
				$bars = array_slice( $bars, -self::MAX_MONTH_BARS, null, true );
			} else {
				$cursor = $start->setTime( 0, 0, 0 );
				// A week shows all seven days; a month shows every day of that month.
				$days = (int) $window['days'];
				for ( $i = 0; $i < $days; $i++ ) {
					$day                             = $cursor->modify( '+' . $i . ' days' );
					$bars[ $day->format( $format ) ] = array( 'key' => $day->format( $format ), 'ts' => $day->getTimestamp(), 'open' => 0, 'closed' => 0 );
				}
			}
		}
		return array(
			'tz'            => $tz,
			'is_closed'     => $is_closed,
			'format'        => $format,
			'bars'          => $bars,
			'conversations' => 0,
			'closed'        => 0,
			'seconds'       => 0,
			'people'        => 0,
			'keys'          => array(), // 'p:digits', 'e:email' or 'id:N' => node.
			'parent'        => array(), // node => parent node (union-find).
			'topics'        => array(), // first-seen spelling => conversations.
			'topic_keys'    => array(), // lowercase => first-seen spelling.
			'questions'     => array(), // question_key => array( text, count, last_ts ).
			'analyzed'      => 0, // Conversations the insights call read (ai_unanswered IS NOT NULL).
		);
	}

	/**
	 * Add one chunk of rows (already inside the window) to a tally.
	 *
	 * People are joined the way group_people() joins them (phone digits or
	 * email; a row with both links the two) and counted as connected groups,
	 * so the count does not depend on which chunk a conversation arrived in.
	 *
	 * @param array $tally From tally_start(), updated in place.
	 * @param array $rows  Rows with id, ts, call_duration, lead_phone, lead_email, is_qualified_lead.
	 * @return void
	 */
	public static function tally_add( array &$tally, array $rows ) {
		foreach ( $rows as $row ) {
			$local     = ( new DateTimeImmutable( '@' . (int) $row->ts ) )->setTimezone( $tally['tz'] );
			$is_closed = (bool) call_user_func( $tally['is_closed'], $local );
			$tally['conversations']++;
			if ( $is_closed ) {
				$tally['closed']++;
			}
			$tally['seconds'] += max( 0, (int) $row->call_duration );
			self::tally_insights( $tally, $row );

			$bar = $local->format( $tally['format'] );
			if ( isset( $tally['bars'][ $bar ] ) ) {
				$tally['bars'][ $bar ][ $is_closed ? 'closed' : 'open' ]++;
			}

			// "Left their details": a phone or an email on the conversation.
			$phone = trim( (string) $row->lead_phone );
			$email = strtolower( trim( (string) $row->lead_email ) );
			if ( '' === $phone && '' === $email ) {
				continue;
			}
			$keys = self::person_keys( $phone, $email );
			if ( empty( $keys ) ) {
				if ( empty( $row->is_qualified_lead ) ) {
					continue;
				}
				$keys = array( 'id:' . (int) $row->id );
			}
			$tally['people'] += self::link_keys( $tally['keys'], $tally['parent'], $keys );
		}
	}

	/**
	 * Join one conversation's keys into a single group (union-find).
	 *
	 * @param array    $index  Key => node, updated in place.
	 * @param array    $parent Node => parent node, updated in place.
	 * @param string[] $keys   From person_keys(), or an 'id:N' key.
	 * @return int How the number of groups changed: +1 per new key, -1 per merge.
	 */
	private static function link_keys( array &$index, array &$parent, array $keys ) {
		$change = 0;
		$root   = null;
		foreach ( $keys as $key ) {
			if ( ! isset( $index[ $key ] ) ) {
				$node            = count( $parent );
				$parent[ $node ] = $node;
				$index[ $key ]   = $node;
				$change++;
			}
			$found = self::tally_find( $parent, $index[ $key ] );
			if ( null === $root ) {
				$root = $found;
			} elseif ( $found !== $root ) {
				$parent[ $found ] = $root;
				$change--;
			}
		}
		return $change;
	}

	/**
	 * Count one conversation's topic and unanswered questions (per-key counters only).
	 *
	 * @param array  $tally From tally_start(), updated in place.
	 * @param object $row   Row that may carry ai_topic and ai_unanswered (JSON array of strings).
	 * @return void
	 */
	private static function tally_insights( array &$tally, $row ) {
		$topic = isset( $row->ai_topic ) ? trim( (string) $row->ai_topic ) : '';
		if ( '' !== $topic ) {
			$lower = mb_strtolower( $topic, 'UTF-8' );
			if ( ! isset( $tally['topic_keys'][ $lower ] ) ) {
				$tally['topic_keys'][ $lower ] = $topic;
				$tally['topics'][ $topic ]     = 0;
			}
			$tally['topics'][ $tally['topic_keys'][ $lower ] ]++;
		}

		// NOT NULL means the middleware read this conversation: a clean reply always stores a JSON
		// array, '[]' when every question had an answer. NULL is "never analyzed".
		if ( isset( $row->ai_unanswered ) ) {
			$tally['analyzed']++;
		}

		$list = ( isset( $row->ai_unanswered ) && '' !== (string) $row->ai_unanswered ) ? json_decode( (string) $row->ai_unanswered, true ) : null;
		if ( ! is_array( $list ) ) {
			return;
		}
		$ts   = (int) $row->ts;
		$seen = array();
		foreach ( $list as $question ) {
			if ( ! is_string( $question ) ) {
				continue;
			}
			$key = self::question_key( $question );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue; // Once per conversation.
			}
			$seen[ $key ] = true;
			if ( ! isset( $tally['questions'][ $key ] ) ) {
				$tally['questions'][ $key ] = array( 'text' => trim( $question ), 'count' => 0, 'last_ts' => $ts );
			}
			$tally['questions'][ $key ]['count']++;
			$tally['questions'][ $key ]['last_ts'] = max( $tally['questions'][ $key ]['last_ts'], $ts );
		}
	}

	/**
	 * What makes two questions "the same": lowercase, only letters, digits and spaces, spaces collapsed.
	 *
	 * @param mixed $question Question text.
	 * @return string
	 */
	public static function question_key( $question ) {
		$text = mb_strtolower( (string) $question, 'UTF-8' );
		$text = preg_replace( '/[^\p{L}\p{N}\s]+/u', '', $text );
		$text = null === $text ? '' : preg_replace( '/\s+/u', ' ', $text );
		return null === $text ? '' : trim( $text );
	}

	/**
	 * Most common topics from a tally, with the rest rolled into one number.
	 *
	 * @param array $tally From tally_start() and tally_add().
	 * @param int   $max   Topics to list.
	 * @return array{rows: array<int, array{label:string,count:int}>, rest:int, total:int}
	 */
	public static function tally_topics( array $tally, $max = 6 ) {
		$all   = array();
		$total = 0;
		foreach ( $tally['topics'] as $label => $count ) {
			$all[]  = array( 'label' => (string) $label, 'count' => (int) $count );
			$total += (int) $count;
		}
		usort(
			$all,
			function ( $a, $b ) {
				if ( $a['count'] !== $b['count'] ) {
					return $b['count'] <=> $a['count'];
				}
				return strcmp( mb_strtolower( $a['label'], 'UTF-8' ), mb_strtolower( $b['label'], 'UTF-8' ) );
			}
		);
		$rows = array_slice( $all, 0, max( 0, (int) $max ) );
		$kept = 0;
		foreach ( $rows as $row ) {
			$kept += $row['count'];
		}
		return array( 'rows' => $rows, 'rest' => $total - $kept, 'total' => $total );
	}

	/**
	 * Most-asked questions the agent could not answer, minus the ones the owner has answered since
	 * and the ones the owner marked "Not needed".
	 *
	 * @param array $tally     From tally_start() and tally_add().
	 * @param array $resolved  question_key => resolved timestamp. Hidden unless asked again after it.
	 * @param int   $max       Questions to list.
	 * @param array $dismissed question_key => dismissed timestamp. Hidden for good.
	 * @return array<int, array{text:string,count:int,last_ts:int}>
	 */
	public static function tally_questions( array $tally, array $resolved, $max = 3, array $dismissed = array() ) {
		$out = array();
		foreach ( $tally['questions'] as $key => $q ) {
			if ( isset( $dismissed[ $key ] ) ) {
				continue;
			}
			if ( isset( $resolved[ $key ] ) && (int) $resolved[ $key ] >= $q['last_ts'] ) {
				continue;
			}
			$out[] = array( 'text' => $q['text'], 'count' => (int) $q['count'], 'last_ts' => (int) $q['last_ts'] );
		}
		usort(
			$out,
			function ( $a, $b ) {
				if ( $a['count'] !== $b['count'] ) {
					return $b['count'] <=> $a['count'];
				}
				if ( $a['last_ts'] !== $b['last_ts'] ) {
					return $b['last_ts'] <=> $a['last_ts'];
				}
				return strcmp( $a['text'], $b['text'] );
			}
		);
		return array_slice( $out, 0, max( 0, (int) $max ) );
	}

	/**
	 * Headline numbers from a tally.
	 *
	 * @param array $tally From tally_start() and tally_add().
	 * @return array
	 */
	public static function tally_totals( array $tally ) {
		return array(
			'conversations' => $tally['conversations'],
			'closed'        => $tally['closed'],
			'seconds'       => $tally['seconds'],
			'people'        => $tally['people'],
		);
	}

	/**
	 * How many conversations in a tally the insights call actually read.
	 *
	 * Zero means nobody has checked yet, so the Dashboard must not claim the agent answered
	 * everything.
	 *
	 * @param array $tally From tally_start() and tally_add().
	 * @return int
	 */
	public static function tally_analyzed( array $tally ) {
		return isset( $tally['analyzed'] ) ? (int) $tally['analyzed'] : 0;
	}

	/**
	 * Which day a question was last asked, relative to now, in the site timezone.
	 *
	 * @param int          $ts     When it was last asked (unix).
	 * @param int          $now_ts Now (unix).
	 * @param DateTimeZone $tz     Site timezone.
	 * @return string 'today', 'yesterday' (any time on the previous calendar day) or 'earlier'.
	 */
	public static function question_day( $ts, $now_ts, DateTimeZone $tz ) {
		$day   = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz )->format( 'Y-m-d' );
		$today = ( new DateTimeImmutable( '@' . (int) $now_ts ) )->setTimezone( $tz );
		if ( $day === $today->format( 'Y-m-d' ) ) {
			return 'today';
		}
		if ( $day === $today->modify( '-1 day' )->format( 'Y-m-d' ) ) {
			return 'yesterday';
		}
		return 'earlier';
	}

	/**
	 * Chart bars from a tally (empty when tally_start() had no window).
	 *
	 * @param array $tally From tally_start() and tally_add().
	 * @return array
	 */
	public static function tally_bars( array $tally ) {
		return array_values( $tally['bars'] );
	}

	/**
	 * Union-find root, halving the path on the way.
	 *
	 * @param array $parent Node => parent node, updated in place.
	 * @param int   $node   Node.
	 * @return int
	 */
	private static function tally_find( array &$parent, $node ) {
		while ( $parent[ $node ] !== $node ) {
			$parent[ $node ] = $parent[ $parent[ $node ] ];
			$node            = $parent[ $node ];
		}
		return $node;
	}

	/**
	 * The keys a conversation joins a person by: the last ten phone digits
	 * (seven or more), and the email.
	 *
	 * @param string $phone Trimmed phone.
	 * @param string $email Trimmed, lowercased email.
	 * @return string[]
	 */
	private static function person_keys( $phone, $email ) {
		$digits = preg_replace( '/\D+/', '', $phone );
		$digits = strlen( $digits ) > 10 ? substr( $digits, -10 ) : $digits;
		$keys   = array();
		if ( strlen( $digits ) >= 7 ) {
			$keys[] = 'p:' . $digits;
		}
		if ( '' !== $email ) {
			$keys[] = 'e:' . $email;
		}
		return $keys;
	}

	/**
	 * Posts used this month, as the Blog Agent will count them on its next run.
	 *
	 * SiteStaffr_Blog_Manager::maybe_reset_budgets() zeroes the stored count
	 * once the reset date has passed, but only when something runs it; until
	 * then the stored count is last month's. Read it the way the reset leaves it.
	 *
	 * @param int    $used       Stored post_budget_used.
	 * @param string $reset_date Stored budget_reset_date ('' when never set).
	 * @param int    $now        Now, UTC epoch.
	 * @return int
	 */
	public static function blog_budget_used( $used, $reset_date, $now ) {
		$reset_date = (string) $reset_date;
		if ( '' !== $reset_date && strtotime( $reset_date ) <= (int) $now ) {
			return 0;
		}
		return max( 0, (int) $used );
	}

	/**
	 * A saved name as plain text: what wp_strip_all_tags() gives for a name,
	 * without depending on WordPress (keeps this class testable in plain PHP).
	 *
	 * @param string $text Raw name.
	 * @return string
	 */
	private static function strip_name( $text ) {
		$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text );
		return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $text ) ) );
	}

	/**
	 * The weekdays posts go out on, as the owner lives them.
	 *
	 * The Blog Agent schedules in New York time, so for a site far from New
	 * York a Tuesday slot can be a Wednesday locally. Derive the days from the
	 * actual slots in the site timezone so they agree with "Next post due".
	 *
	 * @param int[]        $slot_ts UTC timestamps of upcoming slots.
	 * @param DateTimeZone $tz      The site timezone.
	 * @return int[] Unique ISO weekday numbers (1 = Monday), Monday first.
	 */
	public static function post_weekdays( array $slot_ts, DateTimeZone $tz ) {
		$days = array();
		foreach ( $slot_ts as $ts ) {
			$days[ (int) ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz )->format( 'N' ) ] = true;
		}
		$days = array_keys( $days );
		sort( $days );
		return $days;
	}

	/**
	 * Blog Agent strip state, or null when it must not render (no autopilot,
	 * or not on the plan: no teaser, per WP.org guideline 5).
	 *
	 * A slot is skipped silently by run_autopilot_tick() when the month's
	 * posts are used or no topic is approved, so the strip never promises a
	 * date in those cases.
	 *
	 * @param array $in See plan Task 5.
	 * @return array|null
	 */
	public static function blog_panel( array $in ) {
		if ( empty( $in['enabled'] ) || empty( $in['allowed'] ) ) {
			return null;
		}
		$state   = 'due';
		$next_ts = isset( $in['next_ts'] ) ? $in['next_ts'] : null;
		if ( (int) $in['budget'] > 0 && (int) $in['used'] >= (int) $in['budget'] ) {
			$state = 'budget_used';
		} elseif ( (int) $in['approved_topics'] <= 0 ) {
			$state = 'no_topics';
		} elseif ( null === $next_ts ) {
			$state = 'none';
		}
		return array(
			'waiting'    => (int) $in['waiting'],
			'published'  => (int) $in['published'],
			'budget'     => (int) $in['budget'],
			'next_ts'    => 'due' === $state ? (int) $next_ts : null,
			'next_state' => $state,
		);
	}

	/** Circumference of the voice minutes ring (r = 52 in a 120 viewBox). */
	const RING_LENGTH = 326.73;

	/**
	 * The "Your agent" column's voice minutes block (plugin #461).
	 *
	 * 'short' (amber, with a run-out date) only when the pace says the minutes
	 * run out before they reset; 'out' when voice is used up, the column's one
	 * warning. A trial has no reset, so it never projects a run-out date.
	 *
	 * @param array $in left, cycle, exhausted, reset_ts (0 = unknown), days_left
	 *                  (null = no pace), now_ts, trial, low (the balance itself is low:
	 *                  SiteStaffr_Dashboard_Triage::buy_minutes_visible()).
	 * @return array{state:string,arc:float,runs_out_ts:?int,on_pace:bool,buy:bool,urgent:bool}
	 */
	public static function voice_meter( array $in ) {
		$left      = max( 0, (int) $in['left'] );
		$cycle     = max( $left, (int) $in['cycle'] );
		$reset_ts  = (int) $in['reset_ts'];
		$now_ts    = (int) $in['now_ts'];
		$days_left = isset( $in['days_left'] ) ? $in['days_left'] : null;
		$renews    = empty( $in['trial'] ) && $reset_ts > $now_ts;

		$state       = 'ok';
		$runs_out_ts = null;
		if ( ! empty( $in['exhausted'] ) || 0 === $left ) {
			$state = 'out';
		} elseif ( $renews && null !== $days_left && $days_left < ( $reset_ts - $now_ts ) / 86400 ) {
			$state       = 'short';
			$runs_out_ts = $now_ts + (int) round( $days_left * 86400 );
		}

		return array(
			'state'       => $state,
			'arc'         => $cycle > 0 ? round( self::RING_LENGTH * $left / $cycle, 1 ) : 0.0,
			'runs_out_ts' => $runs_out_ts,
			'on_pace'     => 'ok' === $state && $renews,
			// Buy more shows when they won't last, or when the balance itself is low.
			'buy'         => 'short' === $state || ( 'ok' === $state && ! empty( $in['low'] ) ),
			'urgent'      => ! empty( $in['low'] ),
		);
	}
}
