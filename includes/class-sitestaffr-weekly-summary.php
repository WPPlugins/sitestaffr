<?php
/**
 * The Monday "This week at your business" email (owner emails concept 6, #533).
 *
 * The numbers are the Dashboard report card's own, for the Monday to Sunday that just ended; the
 * email itself is drawn and sent by SiteStaffr in the business's brand. This class decides when a
 * week is due, collects the week, and claims it once. summarize(), waiting() and due_week() are
 * pure; run_tick() is the only part that touches options, the database or the network.
 *
 * Nothing a visitor typed leaves the site: the lists carry the agent's own topic labels, names and
 * phone numbers the visitor left on purpose, and no message text.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Weekly_Summary {

	const HOOK = 'sitestaffr_weekly_summary_tick';

	/** The Monday (YYYY-MM-DD) whose week was last sent, or found to have no conversations. */
	const OPTION_SENT = 'sitestaffr_weekly_summary_sent_for';

	/** Unix time of the last failed send: a failure retries hourly, not on every tick. */
	const OPTION_TRIED = 'sitestaffr_weekly_summary_tried';

	/** Monday, 8 AM site time. */
	const SEND_HOUR = 8;

	/**
	 * How long after Monday 8 AM a missed week may still go out. A site that was off all week
	 * does not send a "this week" email on Thursday.
	 */
	const LATE_WINDOW = 3 * 86400;

	/** Most people and topics listed (the server shows the same). */
	const MAX_WAITING = 5;
	const MAX_TOPICS  = 5;

	/** Hourly: WP-Cron only runs when the site is visited, so a Monday tick needs somewhere to land. */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	/**
	 * The week to report on, when it is due: the Monday to Sunday before the current Monday 8 AM.
	 *
	 * @param int          $now_ts Unix time.
	 * @param DateTimeZone $tz     The site's time zone.
	 * @return array|null  start_ts, end_ts (the Sunday's last second), week_start, week_end; null when not due.
	 */
	public static function due_week( $now_ts, DateTimeZone $tz ) {
		$monday = self::monday_of( $now_ts, $tz );
		$due_ts = $monday->setTime( self::SEND_HOUR, 0, 0 )->getTimestamp();
		if ( (int) $now_ts < $due_ts || (int) $now_ts - $due_ts > self::LATE_WINDOW ) {
			return null;
		}
		$start = $monday->modify( '-7 days' );
		return array(
			'start_ts'   => $start->getTimestamp(),
			'end_ts'     => $monday->getTimestamp() - 1,
			'week_start' => $start->format( 'Y-m-d' ),
			'week_end'   => $monday->modify( '-1 day' )->format( 'Y-m-d' ),
		);
	}

	/**
	 * The week's counts and the topics the agent had no answer for.
	 *
	 * A topic is listed once per conversation that left an unanswered question the owner has not
	 * since answered or marked "Not needed" (the Dashboard's own rule), so the email and the
	 * Dashboard agree. The label is the agent's, never the question.
	 *
	 * @param array        $rows      Report rows (->ts, ->lead_phone, ->lead_email, ->ai_topic, ->ai_unanswered, ...).
	 * @param DateTimeZone $tz        The site's time zone.
	 * @param callable     $is_closed function( DateTimeImmutable $local ): bool.
	 * @param array        $resolved  question_key => answered at.
	 * @param array        $dismissed question_key => dismissed at.
	 * @return array conversations, leads, closed, topics (label => conversations, best first, capped).
	 */
	public static function summarize( array $rows, DateTimeZone $tz, $is_closed, array $resolved = array(), array $dismissed = array() ) {
		$tally  = SiteStaffr_Dashboard_Report::tally_start( $tz, $is_closed );
		$topics = array();
		$labels = array();
		SiteStaffr_Dashboard_Report::tally_add( $tally, $rows );
		foreach ( $rows as $row ) {
			$topic = isset( $row->ai_topic ) ? self::plain( $row->ai_topic ) : '';
			if ( '' === $topic || ! self::has_open_question( $row, $resolved, $dismissed ) ) {
				continue;
			}
			$lower = mb_strtolower( $topic, 'UTF-8' );
			if ( ! isset( $labels[ $lower ] ) ) {
				$labels[ $lower ] = $topic;
				$topics[ $topic ] = 0;
			}
			$topics[ $labels[ $lower ] ]++;
		}
		// Most conversations first; ties by label so the order is the same every time.
		uksort(
			$topics,
			function ( $a, $b ) use ( $topics ) {
				return $topics[ $a ] !== $topics[ $b ] ? $topics[ $b ] <=> $topics[ $a ] : strcmp( $a, $b );
			}
		);
		$totals = SiteStaffr_Dashboard_Report::tally_totals( $tally );
		return array(
			'conversations' => (int) $totals['conversations'],
			'leads'         => (int) $totals['people'],
			'closed'        => (int) $totals['closed'],
			'topics'        => array_slice( $topics, 0, self::MAX_TOPICS, true ),
		);
	}

	/**
	 * The week the leads app's This week tab shows (#651): Monday midnight to now, or with $weeks_ago
	 * an earlier Monday to Sunday, in the site's time zone like the Monday email.
	 *
	 * @param int          $now_ts    Unix time.
	 * @param DateTimeZone $tz        The site's time zone.
	 * @param int          $weeks_ago 0 for this week, 1 for last week.
	 * @return array start_ts, end_ts, current (whether it runs to now).
	 */
	public static function week_window( $now_ts, DateTimeZone $tz, $weeks_ago = 0 ) {
		$monday = self::monday_of( $now_ts, $tz );
		if ( (int) $weeks_ago <= 0 ) {
			return array( 'start_ts' => $monday->getTimestamp(), 'end_ts' => (int) $now_ts, 'current' => true );
		}
		$start = $monday->modify( '-' . ( 7 * (int) $weeks_ago ) . ' days' );
		return array( 'start_ts' => $start->getTimestamp(), 'end_ts' => $start->modify( '+7 days' )->getTimestamp() - 1, 'current' => false );
	}

	/** Midnight on the Monday of $now_ts's week, in $tz: the boundary the email and the leads app share. */
	private static function monday_of( $now_ts, DateTimeZone $tz ) {
		$now = ( new DateTimeImmutable( '@' . (int) $now_ts ) )->setTimezone( $tz );
		return $now->setTime( 0, 0, 0 )->modify( '-' . ( (int) $now->format( 'N' ) - 1 ) . ' days' );
	}

	/**
	 * The week as the leads app shows it (#651): the email's three numbers, and what people asked
	 * about, which is every conversation's topic as the Dashboard counts them (not only the ones the
	 * agent had no answer for), screened like the email's. Rows arrive a chunk at a time and only the
	 * tally is kept, as on the Dashboard.
	 *
	 * @param callable     $each      function( callable $visit ): hands $visit each chunk of report rows
	 *                                (as for summarize()), e.g. through each_report_chunk().
	 * @param DateTimeZone $tz        The site's time zone.
	 * @param callable     $is_closed function( DateTimeImmutable $local ): bool.
	 * @return array conversations, leads, closed, topics (label => conversations, most first, capped).
	 */
	public static function picture( $each, DateTimeZone $tz, $is_closed ) {
		$tally = SiteStaffr_Dashboard_Report::tally_start( $tz, $is_closed );
		call_user_func(
			$each,
			function ( array $chunk ) use ( &$tally ) {
				SiteStaffr_Dashboard_Report::tally_add( $tally, $chunk );
			}
		);
		$totals = SiteStaffr_Dashboard_Report::tally_totals( $tally );
		$topics = array();
		foreach ( SiteStaffr_Dashboard_Report::tally_topics( $tally, PHP_INT_MAX )['rows'] as $topic ) {
			if ( count( $topics ) >= self::MAX_TOPICS ) {
				break;
			}
			if ( '' !== self::plain( $topic['label'] ) ) {
				$topics[ $topic['label'] ] = $topic['count'];
			}
		}
		return array(
			'conversations' => (int) $totals['conversations'],
			'leads'         => (int) $totals['people'],
			'closed'        => (int) $totals['closed'],
			'topics'        => $topics,
		);
	}

	/**
	 * A name or topic label as the email may print it: '' when it carries an email address, a phone
	 * number or a link (a visitor's own words), the same screen the server applies.
	 */
	public static function plain( $text ) {
		$text = trim( (string) $text );
		return preg_match( '/@|\d[\d\s().-]{6,}\d|https?:\/\//i', $text ) ? '' : $text;
	}

	/** Whether a conversation left a question unanswered that the owner has not dealt with since. */
	private static function has_open_question( $row, array $resolved, array $dismissed ) {
		$list = ( isset( $row->ai_unanswered ) && '' !== (string) $row->ai_unanswered ) ? json_decode( (string) $row->ai_unanswered, true ) : null;
		if ( ! is_array( $list ) ) {
			return false;
		}
		foreach ( $list as $question ) {
			if ( ! is_string( $question ) ) {
				continue;
			}
			$key = SiteStaffr_Dashboard_Report::question_key( $question );
			if ( '' === $key || isset( $dismissed[ $key ] ) ) {
				continue;
			}
			if ( isset( $resolved[ $key ] ) && (int) $resolved[ $key ] >= (int) $row->ts ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/**
	 * The people still waiting, newest first, as the email lists them: a name, a phone number and the
	 * topic of their latest conversation. Never an email address or what they wrote.
	 *
	 * @param array $waiting_rows Rows from get_waiting_rows() (with ->ai_topic).
	 * @return array total (all of them) and people (capped).
	 */
	public static function waiting( array $waiting_rows ) {
		$topic_of = array();
		$ts_of    = array();
		foreach ( $waiting_rows as $row ) {
			$topic_of[ (int) $row->id ] = isset( $row->ai_topic ) ? trim( (string) $row->ai_topic ) : '';
			$ts_of[ (int) $row->id ]    = (int) $row->ts;
		}
		$people = SiteStaffr_Dashboard_Report::group_people( $waiting_rows );
		$out    = array();
		if ( class_exists( 'SiteStaffr_Health_Terms' ) && SiteStaffr_Health_Terms::handles_patient_info() ) {
			// A practice's patients: the count only, never a name, number or topic in an email (plugin #765).
			return array( 'total' => count( $people ), 'people' => $out );
		}
		foreach ( $people as $person ) {
			if ( count( $out ) >= self::MAX_WAITING ) {
				break;
			}
			if ( '' === $person['name'] && '' === $person['phone'] ) {
				continue; // The email shows a name or a number to call; an email-only person is in the leads app.
			}
			// The topic of their newest conversation, by when it happened rather than by id.
			$latest = $person['ids'][0];
			foreach ( $person['ids'] as $id ) {
				if ( $ts_of[ $id ] > $ts_of[ $latest ] ) {
					$latest = $id;
				}
			}
			$out[] = array(
				'name'  => self::plain( $person['name'] ),
				'phone' => $person['phone'],
				'topic' => self::plain( isset( $topic_of[ $latest ] ) ? $topic_of[ $latest ] : '' ),
			);
		}
		return array( 'total' => count( $people ), 'people' => $out );
	}

	/**
	 * The trial clock under the summary (#664): the trial's last day and its voice minutes left, only
	 * while a trial is running. Both come from what the server sent (#540), the same trial end the
	 * heads-up emails name; any other site sends neither, and the email shows no trial rows.
	 *
	 * @param array      $cache   The billing cache.
	 * @param array|null $balance get_minutes_balance().
	 * @param int        $now_ts  Unix time.
	 * @return array trial_ends_on, trial_voice_minutes_included, trial_voice_minutes_left; empty when not on a trial.
	 */
	public static function trial_clock( $cache, $balance, $now_ts ) {
		if ( ! is_array( $cache ) || ( isset( $cache['exempt_from_usage_limits'] ) && true === $cache['exempt_from_usage_limits'] )
			|| ! isset( $cache['subscription_status'] ) || 'trial_active' !== $cache['subscription_status'] || empty( $cache['trial_expires_at'] ) ) {
			return array();
		}
		$ends = strtotime( (string) $cache['trial_expires_at'] );
		if ( false === $ends || $ends <= (int) $now_ts ) {
			return array();
		}
		// The date every owner email shows: America/New_York, like the heads-up.
		$data     = array( 'trial_ends_on' => wp_date( 'Y-m-d', $ends, new DateTimeZone( 'America/New_York' ) ) );
		$quotas   = class_exists( 'SiteStaffr_Usage_Manager' ) ? SiteStaffr_Usage_Manager::plan_quota_table() : array();
		$included = isset( $quotas['trial'] ) ? (int) $quotas['trial'] : 0;
		if ( $included > 0 && is_array( $balance ) && isset( $balance['included'] ) ) {
			$data['trial_voice_minutes_included'] = $included;
			$data['trial_voice_minutes_left']     = max( 0, min( $included, (int) $balance['included'] ) );
		}
		return $data;
	}

	/** The request body for one due week. A Free site's carries the counts alone. */
	public static function build( array $week, $query_service, $now_ts = null ) {
		$tz    = wp_timezone();
		$hours = self::closed_checker();
		$rows  = array();
		$query_service->each_report_chunk(
			$week['start_ts'],
			$week['end_ts'],
			function ( array $chunk ) use ( &$rows ) {
				foreach ( $chunk as $row ) {
					$rows[] = $row;
				}
			}
		);
		$summary = self::summarize(
			$rows,
			$tz,
			$hours['fn'],
			class_exists( 'SiteStaffr_Coaching' ) ? SiteStaffr_Coaching::resolved() : array(),
			class_exists( 'SiteStaffr_Coaching' ) ? SiteStaffr_Coaching::dismissed() : array()
		);

		$data = array(
			'week_start'    => $week['week_start'],
			'week_end'      => $week['week_end'],
			'conversations' => $summary['conversations'],
			'leads'         => $summary['leads'],
			'counts_only'   => SiteStaffr_Billing_State::is_free_plan(),
		);
		if ( class_exists( 'SiteStaffr_Health_Terms' ) && SiteStaffr_Health_Terms::handles_patient_info() ) {
			// No visitor names or topics leave the site for a practice (#765); the middleware forces it too.
			$data['counts_only']          = true;
			$data['handles_patient_info'] = true;
		}
		// "While you were closed" only means something when there are opening hours to be closed by.
		if ( $hours['configured'] ) {
			$data['after_hours'] = $summary['closed'];
		}
		if ( 0 === $summary['conversations'] ) {
			return $data;
		}
		$cache = SiteStaffr_Billing_State::get_cache();
		if ( isset( $cache['subscription_status'] ) && 'trial_active' === $cache['subscription_status'] ) {
			$data += self::trial_clock( $cache, SiteStaffr_Billing_State::get_minutes_balance(), null === $now_ts ? time() : (int) $now_ts );
		}
		$data['leads_url'] = SiteStaffr_Leads::get_page_url();
		if ( ! $data['counts_only'] ) {
			$waiting                   = self::waiting( $query_service->get_waiting_rows() );
			$data['waiting']           = $waiting['people'];
			$data['waiting_total']     = $waiting['total'];
			$data['unanswered_topics'] = array_keys( $summary['topics'] );
			$data['teach_url']         = admin_url( 'admin.php?page=sitestaffr-my-agent#sitestaffr-knowledge' );
		}
		return $data;
	}

	/** The opening-hours test the Dashboard uses: closed only when a readable schedule says so. */
	public static function closed_checker() {
		$never = function () {
			return false;
		};
		if ( ! class_exists( 'SiteStaffr_Business_Hours' ) || 'configured' !== SiteStaffr_Business_Hours::get_state() ) {
			return array( 'configured' => false, 'fn' => $never );
		}
		$schedule = SiteStaffr_Business_Hours::get_schedule();
		if ( ! is_array( $schedule ) || empty( $schedule ) ) {
			return array( 'configured' => false, 'fn' => $never );
		}
		return array(
			'configured' => true,
			'fn'         => function ( $local ) use ( $schedule ) {
				return SiteStaffr_Business_Hours::is_after_hours( $local, $schedule );
			},
		);
	}

	/**
	 * Hooked to the hourly tick. Sends last week's summary once, on or after Monday 8 AM.
	 *
	 * The week is built, then claimed in the database before the send and given back if the send fails, which
	 * retries an hour later while the week is still due. The server keeps its own claim per site and
	 * ISO week, so a second site process that raced past this one still cannot send twice.
	 */
	public static function run_tick( $now = null ) {
		$now = is_numeric( $now ) && (int) $now > 0 ? (int) $now : null;
		if ( ! class_exists( 'SiteStaffr_Email_Notifications' ) || ! class_exists( 'SiteStaffr_Billing_State' ) ) {
			return;
		}
		$now  = null === $now ? time() : (int) $now;
		$week = self::due_week( $now, wp_timezone() );
		if ( null === $week || get_option( self::OPTION_SENT, '' ) === $week['week_start'] ) {
			return;
		}
		// Switched off, or nowhere to send: nothing is claimed, so switching it on during the window sends it.
		if ( ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_WEEKLY ) ) {
			return;
		}
		$tried = (int) get_option( self::OPTION_TRIED, 0 );
		if ( $tried > 0 && time() - $tried < 3600 ) {
			return;
		}

		// The week is built before it is claimed (#551): a crash while collecting it would otherwise leave
		// the week claimed and never sent. Two processes that both build it still send once, by the claim.
		require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		$data = self::build( $week, new SiteStaffr_Admin_View_Query_Service(), $now );

		$previous = SiteStaffr_Billing_State::option_in_db( self::OPTION_SENT );
		if ( $previous === $week['week_start'] || ! SiteStaffr_Billing_State::claim_option_value( self::OPTION_SENT, $previous, $week['week_start'] ) ) {
			return;
		}
		// Checked again under the claim, from the database: a request that failed and gave the claim
		// back after the first check has started the hour.
		$tried = (int) SiteStaffr_Billing_State::option_in_db( self::OPTION_TRIED );
		if ( $tried > 0 && time() - $tried < 3600 ) {
			SiteStaffr_Billing_State::claim_option_value( self::OPTION_SENT, $week['week_start'], $previous );
			return;
		}

		// A week with no conversations is skipped by the server too; asking would only spend the
		// site's email allowance. The week stays claimed: it is done.
		if ( 0 === $data['conversations'] ) {
			delete_option( self::OPTION_TRIED );
			return;
		}

		$notifier = new SiteStaffr_Email_Notifications();
		if ( $notifier->send_weekly_summary( $data ) ) {
			delete_option( self::OPTION_TRIED );
			return;
		}
		// The hour starts before the claim is given back, so whoever claims it next sees it.
		SiteStaffr_Billing_State::start_retry_hour( self::OPTION_TRIED );
		SiteStaffr_Billing_State::claim_option_value( self::OPTION_SENT, $week['week_start'], $previous );
	}
}
