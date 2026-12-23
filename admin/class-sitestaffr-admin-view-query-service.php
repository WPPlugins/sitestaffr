<?php
/**
 * Read-only SQL for admin templates, so view files can focus on rendering.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin table names are internally derived from $wpdb->prefix.
class SiteStaffr_Admin_View_Query_Service {

	private $wpdb;
	private $calls_table;
	private $transcripts_table;
	private $snapshot_table;

	/** Rows read per query by each_report_chunk(). */
	const REPORT_CHUNK = 5000;

	public function __construct( $db_handle = null ) {
		global $wpdb;

		$this->wpdb = $db_handle ? $db_handle : $wpdb;

		$this->calls_table       = $this->wpdb->prefix . 'phoneease_calls';
		$this->transcripts_table = $this->wpdb->prefix . 'phoneease_transcripts';
		$this->snapshot_table    = $this->wpdb->prefix . 'phoneease_billing_cycle_snapshots';
	}

	/*
	 * Dynamic table identifiers are built from trusted $wpdb->prefix values.
	 * Variable data is always passed via placeholders in $wpdb->prepare().
	 */
	// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	public function get_dashboard_period_counts( $period_start_dt, $period_end_dt ) {
		$not_form = SiteStaffr_Call_Manager::not_form_where_sql();
		// One conditional-aggregate pass, since the strip calls this twice per load. The Voice/Text
		// lists mirror SiteStaffr_Call_Manager::channel_where_fragment(), the source of truth.
		$row = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT COUNT(*) AS total_calls,
				        SUM(CASE WHEN is_billable = 1 THEN 1 ELSE 0 END) AS billable_calls,
				        SUM(CASE WHEN call_status = 'completed' THEN 1 ELSE 0 END) AS answered_calls,
				        SUM(CASE WHEN service_type IN ('webrtc','webrtc_widget','webrtc_button','phone') THEN 1 ELSE 0 END) AS voice_calls,
				        SUM(CASE WHEN service_type IN ('chat_widget','chat_button') THEN 1 ELSE 0 END) AS text_calls
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
				 AND (is_test_call = 0 OR is_test_call IS NULL)
				 AND {$not_form}",
				$period_start_dt,
				$period_end_dt
			),
			ARRAY_A
		);

		return array(
			'total_calls'    => isset( $row['total_calls'] ) ? (int) $row['total_calls'] : 0,
			'billable_calls' => isset( $row['billable_calls'] ) ? (int) $row['billable_calls'] : 0,
			'answered_calls' => isset( $row['answered_calls'] ) ? (int) $row['answered_calls'] : 0,
			'voice_calls'    => isset( $row['voice_calls'] ) ? (int) $row['voice_calls'] : 0,
			'text_calls'     => isset( $row['text_calls'] ) ? (int) $row['text_calls'] : 0,
		);
	}

	/**
	 * The next-older ('prev') or next-newer ('next') conversation id for detail-page navigation,
	 * within the originating tab's scope (Leads, Waiting, Followed up). 0 when there is none.
	 */
	public function get_adjacent_call_id( $call, $direction, $leads_only = false, $waiting_only = false, $followed_only = false ) {
		$older = ( 'prev' === $direction );

		$scope = 'deleted_at IS NULL AND purged_at IS NULL';
		if ( $leads_only ) {
			$scope .= " AND is_qualified_lead = 1 AND persona != 'onboarding'";
		}
		if ( $waiting_only ) {
			// Same rule as the Waiting tab (Call_Manager 'handled' => 0, 'has_contact' => true, 'is_test_call' => 0).
			$scope .= ' AND handled_at IS NULL AND (is_test_call = 0 OR is_test_call IS NULL) AND ' . SiteStaffr_Call_Manager::waiting_contact_where_fragment();
		}
		if ( $followed_only ) {
			// Same rule as the Followed up tab: the Waiting rule with handled = 1.
			$scope .= ' AND handled_at IS NOT NULL AND (is_test_call = 0 OR is_test_call IS NULL) AND ' . SiteStaffr_Call_Manager::waiting_contact_where_fragment();
		}

		// created_at ties broken by id so navigation is total-ordered.
		$comparison = $older
			? '(created_at < %s OR (created_at = %s AND id < %d))'
			: '(created_at > %s OR (created_at = %s AND id > %d))';
		$ordering = $older ? 'ORDER BY created_at DESC, id DESC' : 'ORDER BY created_at ASC, id ASC';

		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT id FROM {$this->calls_table}
				 WHERE {$scope} AND {$comparison}
				 {$ordering}
				 LIMIT 1",
				$call->created_at,
				$call->created_at,
				$call->id
			)
		);
	}

	/**
	 * The same person's other conversations: another non-trashed conversation that left the same
	 * email, or the same phone digits (compared by their last ten, so +1 and punctuation do not matter).
	 * Returns how many there are, and the newest one (id, created_at, service_type).
	 */
	public function get_other_conversations( $call ) {
		$none  = array( 'count' => 0, 'latest' => null );
		$match = SiteStaffr_Call_Manager::person_match( $call );
		if ( null === $match ) {
			return $none;
		}

		$where = 'id <> %d AND deleted_at IS NULL AND purged_at IS NULL AND (is_test_call = 0 OR is_test_call IS NULL) AND ' . $match['sql'];
		$args  = array_merge( array( (int) $call->id ), $match['values'] );

		$count = (int) $this->wpdb->get_var(
			$this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->calls_table} WHERE {$where}", ...$args )
		);
		if ( 0 === $count ) {
			return $none;
		}
		$latest = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT id, created_at, service_type FROM {$this->calls_table} WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT 1",
				...$args
			)
		);

		return array( 'count' => $count, 'latest' => $latest );
	}

	public function get_call_transcripts( $call_id ) {
		$call_id = absint( $call_id );
		if ( $call_id < 1 ) {
			return array();
		}

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->transcripts_table} WHERE call_id = %d ORDER BY id ASC",
				$call_id
			)
		);
	}

	/** Monthly activity anchors for usage cycle navigation. */
	public function get_cycle_activity_rows( $before_dt ) {
		$not_form = SiteStaffr_Call_Manager::not_form_where_sql();
		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT MIN(created_at) AS first_call_at, MAX(created_at) AS last_call_at
				 FROM {$this->calls_table}
				 WHERE (is_test_call = 0 OR is_test_call IS NULL)
				 AND {$not_form}
				 AND created_at <= %s
				 GROUP BY YEAR(created_at), MONTH(created_at)",
				$before_dt
			)
		);
	}

	public function billing_snapshot_table_exists() {
		$table_match = $this->wpdb->get_var(
			$this->wpdb->prepare( 'SHOW TABLES LIKE %s', $this->wpdb->esc_like( $this->snapshot_table ) )
		);

		return $table_match === $this->snapshot_table;
	}

	public function get_billing_snapshot_cycle_period_starts( $limit = 60 ) {
		if ( ! $this->billing_snapshot_table_exists() ) {
			return array();
		}

		$limit = max( 1, absint( $limit ) );

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT DISTINCT period_start FROM {$this->snapshot_table} ORDER BY period_start DESC LIMIT %d",
				$limit
			)
		);
	}

	public function get_billing_cycle_snapshot( $period_start_dt, $period_end_dt ) {
		if ( ! $this->billing_snapshot_table_exists() ) {
			return array();
		}

		$row = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT plan_name, subscription_status, included_minutes_remaining, addon_minutes_remaining
				 FROM {$this->snapshot_table}
				 WHERE period_start = %s
				 AND period_end = %s
				 ORDER BY captured_at DESC
				 LIMIT 1",
				$period_start_dt,
				$period_end_dt
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : array();
	}

	public function get_recent_billable_calls_for_period( $period_start_dt, $period_end_dt, $limit = 10 ) {
		$limit    = max( 1, absint( $limit ) );
		$not_form = SiteStaffr_Call_Manager::not_form_where_sql();

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND minute_quota_exceeded = 0
				 AND purged_at IS NULL
				 AND {$not_form}
				 ORDER BY created_at DESC
				 LIMIT %d",
				$period_start_dt,
				$period_end_dt,
				$limit
			)
		);
	}

	public function get_average_call_duration_seconds_for_period( $period_start_dt, $period_end_dt ) {
		$effective_minutes_expr = "CASE
			WHEN billable_minutes IS NOT NULL AND billable_minutes > 0 THEN billable_minutes
			WHEN call_duration >= 30 THEN ROUND(call_duration / 60)
			ELSE 0
		END";

		$voice_only = SiteStaffr_Call_Manager::voice_minutes_where_sql();

		return (float) $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT AVG(call_duration) FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND call_duration > 0
				 AND minute_quota_exceeded = 0
				 AND is_billable = 1
				 AND {$voice_only}
				 AND {$effective_minutes_expr} > 0",
				$period_start_dt,
				$period_end_dt
			)
		);
	}

	/**
	 * What the daily queries group on: the site's calendar day, or with $by_hour the site's clock
	 * in quarter hours ("2026-10-31 21:45:00"). created_at is site-local, and the Usage page counts
	 * days in Eastern (#601): SiteStaffr_Usage_Summary::by_day() moves each block to its Eastern day
	 * without CONVERT_TZ, which needs time zone tables many hosts do not load. Quarter hours, not
	 * hours, because every zone's offset is a multiple of 15 minutes (India's is 5:30, Nepal's 5:45).
	 *
	 * @param bool $by_hour Group by quarter hour instead of day.
	 */
	private static function day_key_sql( $by_hour ) {
		// Doubled percent signs: this goes inside $wpdb->prepare().
		return $by_hour
			? "CONCAT(DATE_FORMAT(created_at, '%%Y-%%m-%%d %%H:'), LPAD(FLOOR(MINUTE(created_at) / 15) * 15, 2, '0'), ':00')"
			: 'DATE(created_at)';
	}

	public function get_daily_minutes_rows( $period_start_dt, $period_end_dt, $by_hour = false ) {
		// The same rows and rounding SiteStaffr_Usage_Manager uses for "minutes used", so these
		// sum to the headline figure. A FLOOR-based expression here once read lower than the headline.
		$voice_only = SiteStaffr_Call_Manager::voice_minutes_where_sql();
		$day_key    = self::day_key_sql( $by_hour );

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT {$day_key} AS day_key,
				        SUM(CASE
				            WHEN billable_minutes IS NOT NULL AND billable_minutes > 0 THEN billable_minutes
				            WHEN call_duration >= 30 THEN ROUND(call_duration / 60)
				            ELSE 0
				        END) AS total
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND minute_quota_exceeded = 0
				 AND is_billable = 1
				 AND {$voice_only}
				 GROUP BY day_key
				 ORDER BY day_key ASC",
				$period_start_dt,
				$period_end_dt
			)
		);
	}

	/**
	 * Voice minutes by where the conversation started, and by the page it started on
	 * (Usage & Billing "What used them", plugin #483).
	 *
	 * The same rows and rounding as get_daily_minutes_rows(), so the two channels add up to
	 * the minutes the chart and the headline show. Button rows are webrtc_button; every
	 * other voice row started in the chat widget.
	 */
	public function get_voice_minutes_breakdown( $period_start_dt, $period_end_dt, $page_limit = 5 ) {
		$voice_only = SiteStaffr_Call_Manager::voice_minutes_where_sql();
		$minutes    = "CASE
		            WHEN billable_minutes IS NOT NULL AND billable_minutes > 0 THEN billable_minutes
		            WHEN call_duration >= 30 THEN ROUND(call_duration / 60)
		            ELSE 0
		        END";
		$where      = "created_at >= %s
				 AND created_at <= %s
				 AND minute_quota_exceeded = 0
				 AND is_billable = 1
				 AND {$voice_only}";

		$channel = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT COALESCE(SUM(CASE WHEN service_type = 'webrtc_button' THEN {$minutes} ELSE 0 END), 0) AS button_minutes,
				        COALESCE(SUM(CASE WHEN service_type = 'webrtc_button' THEN 0 ELSE {$minutes} END), 0) AS widget_minutes,
				        COALESCE(SUM(CASE WHEN {$minutes} > 0 THEN 1 ELSE 0 END), 0) AS conversations
				 FROM {$this->calls_table}
				 WHERE {$where}",
				$period_start_dt,
				$period_end_dt
			)
		);

		$normalized = "TRIM(TRAILING '/' FROM SUBSTRING_INDEX(SUBSTRING_INDEX(source_page_url, '#', 1), '?', 1))";
		$page_rows  = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT {$normalized} AS page, MAX(source_page_title) AS title, SUM({$minutes}) AS minutes
				 FROM {$this->calls_table}
				 WHERE {$where}
				 AND source_page_url IS NOT NULL AND source_page_url != ''
				 GROUP BY page
				 HAVING minutes > 0
				 ORDER BY minutes DESC
				 LIMIT %d",
				$period_start_dt,
				$period_end_dt,
				max( 1, (int) $page_limit )
			)
		);

		$pages = array();
		foreach ( (array) $page_rows as $row ) {
			$page = isset( $row->page ) ? trim( (string) $row->page ) : '';
			if ( '' === $page ) {
				continue;
			}
			$pages[] = array(
				'page'    => $page,
				'title'   => isset( $row->title ) ? (string) $row->title : '',
				'minutes' => (int) $row->minutes,
			);
		}

		return array(
			'widget'        => $channel ? (int) $channel->widget_minutes : 0,
			'button'        => $channel ? (int) $channel->button_minutes : 0,
			'conversations' => $channel ? (int) $channel->conversations : 0,
			'pages'         => $pages,
		);
	}

	/** The voice conversations that used the most minutes in a window (plugin #483). */
	public function get_longest_voice_calls( $period_start_dt, $period_end_dt, $limit = 5 ) {
		$voice_only = SiteStaffr_Call_Manager::voice_minutes_where_sql();

		return (array) $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT id, created_at, started_at, session_id, service_type, call_duration, billable_minutes,
				        lead_name, lead_email, lead_phone, source_page_title, source_page_url
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND minute_quota_exceeded = 0
				 AND is_billable = 1
				 AND call_duration >= 30
				 AND (is_test_call = 0 OR is_test_call IS NULL)
				 AND purged_at IS NULL
				 AND deleted_at IS NULL
				 AND {$voice_only}
				 ORDER BY call_duration DESC, created_at DESC
				 LIMIT %d",
				$period_start_dt,
				$period_end_dt,
				max( 1, (int) $limit )
			)
		);
	}

	/**
	 * Count synced knowledge sources whose post changed after their last sync.
	 *
	 * Two things this has to get right:
	 *
	 * - **Group by post before comparing.** A post is stale only when its NEWEST
	 *   chunk predates the edit. Comparing chunk by chunk counted a re-synced
	 *   post as stale because its first chunk row was older.
	 * - **Ignore page cards.** They are directory entries written for every
	 *   published page, not a read of the page, so counting them made a site
	 *   with a built directory look permanently fresh.
	 *
	 * A page that was taken down and put back has no passages to compare, so it is counted from
	 * the mark left when it was forgotten, until it is read again (#868).
	 *
	 * The same definition backs `SiteStaffr_Knowledge_Manager::filter_post_ids_needing_index()`,
	 * which decides what actually gets indexed. Two definitions of "stale" would
	 * let the dashboard and the Settings notice disagree about the same site.
	 */
	public function get_stale_knowledge_count() {
		$knowledge_table = SiteStaffr_Database::get_knowledge_table();

		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				'SELECT COUNT(*) FROM (
				     SELECT k.post_id
				     FROM %i k
				     INNER JOIN %i p ON p.ID = k.post_id
				     WHERE p.post_status = %s
				     AND p.post_password = %s
				     AND k.source != %s
				     GROUP BY k.post_id, p.post_modified
				     HAVING p.post_modified > MAX(k.synced_at)
				     UNION
				     SELECT m.post_id
				     FROM %i m
				     INNER JOIN %i p ON p.ID = m.post_id
				     WHERE m.meta_key = %s
				     AND p.post_status = %s
				     AND p.post_password = %s
				     AND NOT EXISTS ( SELECT 1 FROM %i k WHERE k.post_id = m.post_id AND k.source = %s )
				 ) AS stale',
				$knowledge_table,
				$this->wpdb->posts,
				'publish',
				'',
				SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD,
				$this->wpdb->postmeta,
				$this->wpdb->posts,
				SiteStaffr_Knowledge_Manager::TAKEN_DOWN_META,
				'publish',
				'',
				$knowledge_table,
				'auto'
			)
		);
	}

	/**
	 * Leads per day for Usage & Billing and its report (plugin #284): the same rows and window as
	 * SiteStaffr_Leads::get_lead_count_between() (end-exclusive, test and trashed rows out), so the
	 * days add up to the leads card above them.
	 */
	public function get_daily_lead_rows( $period_start_dt, $period_end_dt, $by_hour = false ) {
		$day_key = self::day_key_sql( $by_hour );

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT {$day_key} AS day_key, COUNT(*) AS total
				 FROM {$this->calls_table}
				 WHERE is_qualified_lead = 1
				 AND is_test_call = 0
				 AND deleted_at IS NULL
				 AND created_at >= %s
				 AND created_at < %s
				 GROUP BY day_key
				 ORDER BY day_key ASC",
				$period_start_dt,
				$period_end_dt
			)
		);
	}

	public function get_daily_conversation_rows( $period_start_dt, $period_end_dt, $is_billable = null, $by_hour = false ) {
		$day_key      = self::day_key_sql( $by_hour );
		$billable_sql = '';
		$not_form     = SiteStaffr_Call_Manager::not_form_where_sql();

		if ( true === $is_billable ) {
			$billable_sql = ' AND is_billable = 1';
		} elseif ( false === $is_billable ) {
			$billable_sql = ' AND is_billable = 0';
		}

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT {$day_key} AS day_key, COUNT(*) AS total
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND (is_test_call = 0 OR is_test_call IS NULL)
				 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
				 {$billable_sql}
				 AND {$not_form}
				 GROUP BY day_key
				 ORDER BY day_key ASC",
				$period_start_dt,
				$period_end_dt
			)
		);
	}

	/**
	 * After-hours conversation and qualified-lead counts for a period.
	 *
	 * Bucketing happens in PHP, not SQL: started_at is an unambiguous UTC
	 * epoch, and converting it in MySQL would need CONVERT_TZ, which depends
	 * on timezone tables many hosts do not load. PHP also handles DST
	 * transitions inside a billing cycle correctly.
	 *
	 * Two passes rather than one because conversations and qualified leads
	 * use different exclusion rules upstream; each pass mirrors the filter of
	 * the total it must reconcile with, so both results stay strict subsets
	 * of the numbers already on screen.
	 */
	public function get_after_hours_stats( $period_start_dt, $period_end_dt, $schedule ) {
		$result = array(
			'total'             => 0,
			'after_hours'       => 0,
			'after_hours_leads' => 0,
			'after_hours_pct'   => 0,
		);

		// Mirrors get_dashboard_period_counts() — end-inclusive.
		$not_form      = SiteStaffr_Call_Manager::not_form_where_sql();
		$conversations = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT started_at, created_at
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
				 AND (is_test_call = 0 OR is_test_call IS NULL)
				 AND {$not_form}",
				$period_start_dt,
				$period_end_dt
			)
		);

		$result['total'] = is_array( $conversations ) ? count( $conversations ) : 0;

		if ( ! is_array( $schedule ) || empty( $schedule ) ) {
			return $result;
		}

		$timezone = wp_timezone();

		$result['after_hours'] = self::count_after_hours( $conversations, $schedule, $timezone );

		// Mirrors SiteStaffr_Leads::get_lead_count_between() — end-exclusive.
		$leads = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT started_at, created_at
				 FROM {$this->calls_table}
				 WHERE is_qualified_lead = 1
				 AND is_test_call = 0
				 AND deleted_at IS NULL
				 AND persona != 'onboarding'
				 AND created_at >= %s
				 AND created_at < %s",
				$period_start_dt,
				$period_end_dt
			)
		);

		$result['after_hours_leads'] = self::count_after_hours( $leads, $schedule, $timezone );

		if ( $result['total'] > 0 ) {
			$result['after_hours_pct'] = (int) round( ( $result['after_hours'] / $result['total'] ) * 100 );
		}

		return $result;
	}

	/**
	 * Report card rows for a window (plugin #438).
	 *
	 * The SQL window is widened by a day on each side because created_at is a
	 * site-local string while started_at is a UTC epoch; the exact cut is made
	 * in PHP on row_local_time(), the same clock count_after_hours() uses.
	 *
	 * Reads every chunk and keeps them all, so it is for bounded windows (a
	 * week, a month). The all-time window goes through each_report_chunk().
	 */
	public function get_report_rows( $start_ts, $end_ts ) {
		$out = array();
		$this->each_report_chunk(
			$start_ts,
			$end_ts,
			function ( array $rows ) use ( &$out ) {
				foreach ( $rows as $row ) {
					$out[] = $row;
				}
			}
		);
		return $out;
	}

	/**
	 * Report card rows for a window, handed to $visit one id-ordered chunk at
	 * a time, so a window as long as "Since you started" is never held whole.
	 *
	 * Same filters and the same exact cut as get_report_rows(): the SQL window
	 * is a day wider on each side, and $visit only sees rows whose
	 * row_local_time() falls inside [$start_ts, $end_ts], each with ->ts set.
	 */
	public function each_report_chunk( $start_ts, $end_ts, $visit, $chunk = self::REPORT_CHUNK ) {
		$timezone = wp_timezone();
		$from     = ( new DateTimeImmutable( '@' . ( (int) $start_ts - 86400 ) ) )->setTimezone( $timezone )->format( 'Y-m-d H:i:s' );
		$to       = ( new DateTimeImmutable( '@' . ( (int) $end_ts + 86400 ) ) )->setTimezone( $timezone )->format( 'Y-m-d H:i:s' );
		$chunk    = max( 1, (int) $chunk );
		$after_id = 0;

		do {
			$rows = (array) $this->wpdb->get_results(
				$this->wpdb->prepare(
					"SELECT id, started_at, created_at, call_duration, service_type, lead_name, lead_phone, lead_email, is_qualified_lead, ai_topic, ai_unanswered
					 FROM {$this->calls_table}
					 WHERE created_at >= %s
					 AND created_at <= %s
					 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
					 AND (is_test_call = 0 OR is_test_call IS NULL)
					 AND deleted_at IS NULL
					 AND id > %d
					 ORDER BY id ASC
					 LIMIT %d",
					$from,
					$to,
					$after_id,
					$chunk
				)
			);
			$read = count( $rows );
			if ( 0 === $read ) {
				break;
			}

			$in = array();
			foreach ( $rows as $row ) {
				$after_id = max( $after_id, (int) $row->id );
				$row->ts  = self::row_local_time( $row, $timezone )->getTimestamp();
				if ( $row->ts >= (int) $start_ts && $row->ts <= (int) $end_ts ) {
					$in[] = $row;
				}
			}
			unset( $rows );
			if ( ! empty( $in ) ) {
				call_user_func( $visit, $in );
			}
		} while ( $read >= $chunk );
	}

	/**
	 * Everyone still waiting to hear back: not followed up, with contact details.
	 *
	 * Replaces the Dashboard's old "10 newest unhandled" read, which let rows
	 * with no contact crowd older leads off the list (plugin #441).
	 */
	public function get_waiting_rows( $cap = 500 ) {
		$timezone = wp_timezone();
		$rows     = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT id, started_at, created_at, call_duration, service_type, lead_name, lead_phone, lead_email, is_qualified_lead, ai_topic
				 FROM {$this->calls_table}
				 WHERE handled_at IS NULL
				 AND (is_test_call = 0 OR is_test_call IS NULL)
				 AND deleted_at IS NULL
				 AND " . SiteStaffr_Call_Manager::waiting_contact_where_fragment() . "
				 ORDER BY created_at DESC
				 LIMIT %d",
				max( 1, (int) $cap )
			)
		);
		foreach ( (array) $rows as $row ) {
			$row->ts = self::row_local_time( $row, $timezone )->getTimestamp();
		}
		return (array) $rows;
	}

	/** When the first real conversation happened (UTC epoch), 0 when none. */
	public function get_first_conversation_ts() {
		$not_form = SiteStaffr_Call_Manager::not_form_where_sql();
		$row = $this->wpdb->get_results(
			"SELECT started_at, created_at FROM {$this->calls_table}
			 WHERE (is_test_call = 0 OR is_test_call IS NULL) AND deleted_at IS NULL
			 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
			 AND {$not_form}
			 ORDER BY created_at ASC LIMIT 1"
		);
		if ( empty( $row ) ) {
			return 0;
		}
		return self::row_local_time( $row[0], wp_timezone() )->getTimestamp();
	}

	/** The latest real conversation for the "Your agent" column (plugin #461), null when none. */
	public function get_last_conversation() {
		$not_form = SiteStaffr_Call_Manager::not_form_where_sql();
		$row = $this->wpdb->get_results(
			"SELECT started_at, created_at, service_type FROM {$this->calls_table}
			 WHERE (is_test_call = 0 OR is_test_call IS NULL) AND deleted_at IS NULL
			 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
			 AND {$not_form}
			 ORDER BY created_at DESC LIMIT 1"
		);
		if ( empty( $row ) ) {
			return null;
		}
		return array(
			'ts'   => self::row_local_time( $row[0], wp_timezone() )->getTimestamp(),
			'text' => in_array( (string) $row[0]->service_type, array( 'chat_widget', 'chat_button' ), true ),
		);
	}

	private static function count_after_hours( $rows, $schedule, $timezone ) {
		$count = 0;

		foreach ( (array) $rows as $row ) {
			if ( SiteStaffr_Business_Hours::is_after_hours( self::row_local_time( $row, $timezone ), $schedule ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Conversations and qualified leads grouped by the page they started on.
	 *
	 * Normalizes in SQL (fragment, query string and a trailing slash stripped) so
	 * /pricing/?utm_source=x and /pricing do not fragment into separate rows.
	 *
	 * Rows with no recorded page are grouped into one "unknown" entry appended last,
	 * outside the ranking. Hiding them would misstate the total against the conversation
	 * count on the same screen.
	 *
	 * The lead column carries the same exclusions as
	 * SiteStaffr_Leads::get_lead_count_between() so it reconciles with the
	 * headline qualified-lead total.
	 */
	public function get_top_source_pages( $period_start_dt, $period_end_dt, $limit = 8 ) {
		$limit    = max( 1, (int) $limit );
		$not_form = SiteStaffr_Call_Manager::not_form_where_sql();

		$normalized = "TRIM(TRAILING '/' FROM SUBSTRING_INDEX(SUBSTRING_INDEX(source_page_url, '#', 1), '?', 1))";

		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT {$normalized} AS page,
				        MAX(source_page_title) AS title,
				        COUNT(*) AS conversations,
				        SUM(CASE WHEN is_qualified_lead = 1
				                  AND deleted_at IS NULL
				                  AND persona != 'onboarding'
				                 THEN 1 ELSE 0 END) AS leads
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
				 AND (is_test_call = 0 OR is_test_call IS NULL)
				 AND {$not_form}
				 GROUP BY page
				 ORDER BY conversations DESC",
				$period_start_dt,
				$period_end_dt
			)
		);

		$ranked  = array();
		$unknown = null;

		foreach ( (array) $rows as $row ) {
			$page = isset( $row->page ) ? trim( (string) $row->page ) : '';

			if ( '' === $page ) {
				if ( null === $unknown ) {
					// The label is left to the view: the admin screen and the client report word it differently.
					$unknown = array(
						'page'          => '',
						'title'         => '',
						'conversations' => 0,
						'leads'         => 0,
						'is_unknown'    => true,
					);
				}
				$unknown['conversations'] += (int) $row->conversations;
				$unknown['leads']         += (int) $row->leads;
				continue;
			}

			$ranked[] = array(
				'page'          => $page,
				'title'         => isset( $row->title ) ? (string) $row->title : '',
				'conversations' => (int) $row->conversations,
				'leads'         => (int) $row->leads,
				'is_unknown'    => false,
			);
		}

		$ranked = array_slice( $ranked, 0, $limit );

		if ( null !== $unknown ) {
			$ranked[] = $unknown;
		}

		return $ranked;
	}

	/**
	 * Conversations and qualified leads by where they started: the chat widget, or one placed
	 * button (and the Guided Form it opens).
	 *
	 * Same row filters and lead rule as get_top_source_pages(), so the tiles reconcile with the
	 * conversation count and the page list on the same screen.
	 *
	 * A conversation is a button's when its service type says so or it names a button. Button rows
	 * saved before the button was recorded have none, and come back as one group with button ''
	 * and form ''. Where the columns are missing (upgrade not run yet) it groups by channel only.
	 *
	 * @since 1.69.0
	 * @param string $period_start_dt Window start (inclusive), site-local datetime.
	 * @param string $period_end_dt   Window end (inclusive), site-local datetime.
	 * @return array<int,array{channel:string,button:string,form:string,conversations:int,leads:int}>
	 *         Busiest first.
	 */
	public function get_conversation_sources( $period_start_dt, $period_end_dt ) {
		static $has_columns = array();

		if ( ! isset( $has_columns[ $this->calls_table ] ) ) {
			$found = $this->wpdb->get_results(
				$this->wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $this->calls_table, 'source_button' )
			);
			$has_columns[ $this->calls_table ] = ! empty( $found );
		}
		$with_button = $has_columns[ $this->calls_table ];
		$not_form    = SiteStaffr_Call_Manager::not_form_where_sql();

		if ( $with_button ) {
			$button_test = "(service_type IN ('webrtc_button','chat_button') OR (source_button IS NOT NULL AND source_button != ''))";
			$select      = "CASE WHEN {$button_test} THEN 'button' ELSE 'widget' END AS channel,
			        COALESCE(source_button, '') AS button,
			        COALESCE(source_form, '') AS form,";
			$group       = 'GROUP BY channel, button, form';
		} else {
			$select = "CASE WHEN service_type IN ('webrtc_button','chat_button') THEN 'button' ELSE 'widget' END AS channel,
			        '' AS button,
			        '' AS form,";
			$group  = 'GROUP BY channel';
		}

		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT {$select}
				        COUNT(*) AS conversations,
				        SUM(CASE WHEN is_qualified_lead = 1
				                  AND deleted_at IS NULL
				                  AND persona != 'onboarding'
				                 THEN 1 ELSE 0 END) AS leads
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
				 AND (is_test_call = 0 OR is_test_call IS NULL)
				 AND {$not_form}
				 {$group}
				 ORDER BY conversations DESC",
				$period_start_dt,
				$period_end_dt
			)
		);

		$sources = array();
		foreach ( (array) $rows as $row ) {
			$channel   = isset( $row->channel ) && 'button' === $row->channel ? 'button' : 'widget';
			$sources[] = array(
				'channel'       => $channel,
				'button'        => 'button' === $channel && isset( $row->button ) ? (string) $row->button : '',
				'form'          => 'button' === $channel && isset( $row->form ) ? (string) $row->form : '',
				'conversations' => (int) $row->conversations,
				'leads'         => (int) $row->leads,
			);
		}

		return $sources;
	}

	/**
	 * A call row as a local moment. started_at (UTC epoch) is preferred; it defaults to 0
	 * in the schema, so rows without it fall back to created_at, stored in site-local time.
	 */
	public static function row_local_time( $row, $timezone ) {
		$started_at = isset( $row->started_at ) ? (int) $row->started_at : 0;

		// Milliseconds to seconds, matching SiteStaffr_Leads::format_lead_date() and
		// SiteStaffr_Transcript_Viewer::format_call_date().
		if ( $started_at > 9999999999 ) {
			$started_at = (int) floor( $started_at / 1000 );
		}

		if ( $started_at > 0 ) {
			$utc = new DateTimeImmutable( '@' . $started_at );
			return $utc->setTimezone( $timezone );
		}

		$created_at = isset( $row->created_at ) ? (string) $row->created_at : '';
		if ( '' !== $created_at ) {
			try {
				return new DateTimeImmutable( $created_at, $timezone );
			} catch ( Exception $e ) {
				// Fall through to now.
			}
		}

		return new DateTimeImmutable( 'now', $timezone );
	}

	// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	/**
	 * Blog Agent strip counts: drafts waiting for review, posts published since $month_start,
	 * and the newest waiting draft's title. $month_start_local is in the site timezone, because
	 * post_date is local.
	 */
	public function get_blog_dashboard_counts( $month_start_local ) {
		$blog_table = $this->wpdb->prefix . 'sitestaffr_blog_posts';
		$row        = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT
				   SUM(CASE WHEN b.status = 'complete' AND p.post_status = 'draft' THEN 1 ELSE 0 END) AS waiting,
				   SUM(CASE WHEN p.post_status = 'publish' AND p.post_date >= %s THEN 1 ELSE 0 END) AS published
				 FROM {$blog_table} b
				 INNER JOIN {$this->wpdb->posts} p ON p.ID = b.wp_post_id",
				$month_start_local
			)
		);
		$waiting = isset( $row[0]->waiting ) ? (int) $row[0]->waiting : 0;
		$title   = '';
		$id      = 0;
		if ( $waiting > 0 ) {
			$latest = $this->wpdb->get_results(
				"SELECT p.ID, p.post_title
				 FROM {$blog_table} b
				 INNER JOIN {$this->wpdb->posts} p ON p.ID = b.wp_post_id
				 WHERE b.status = 'complete' AND p.post_status = 'draft'
				 ORDER BY b.completed_at DESC LIMIT 1"
			);
			if ( isset( $latest[0]->post_title ) ) {
				$title = (string) $latest[0]->post_title;
				$id    = isset( $latest[0]->ID ) ? (int) $latest[0]->ID : 0;
			}
		}
		return array(
			'waiting'      => $waiting,
			'published'    => isset( $row[0]->published ) ? (int) $row[0]->published : 0,
			'latest_title' => $title,
			'latest_id'    => $id, // The App's Agent tab opens this draft's review page (plugin #656).
		);
	}
}
// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter
