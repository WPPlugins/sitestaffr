<?php
/**
 * Admin view query service.
 *
 * Centralizes read-only SQL for admin templates so view files
 * can focus on rendering.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin
 * @since      0.14.252
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Read-only data access for admin view templates.
 */
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin table names are internally derived from $wpdb->prefix.
class SiteStaffr_Admin_View_Query_Service {

	/**
	 * WordPress DB handle.
	 *
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * Calls table name.
	 *
	 * @var string
	 */
	private $calls_table;

	/**
	 * Transcripts table name.
	 *
	 * @var string
	 */
	private $transcripts_table;

	/**
	 * Billing snapshots table name.
	 *
	 * @var string
	 */
	private $snapshot_table;

	/**
	 * Rows read per query by each_report_chunk().
	 *
	 * @var int
	 */
	const REPORT_CHUNK = 5000;

	/**
	 * Constructor.
	 *
	 * @param wpdb|null $db_handle Optional DB handle for tests.
	 */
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

	/**
	 * Get dashboard counts for a billing period.
	 *
	 * @param string $period_start_dt Period start (UTC datetime).
	 * @param string $period_end_dt   Period end (UTC datetime).
	 * @return array<string,int>
	 */
	public function get_dashboard_period_counts( $period_start_dt, $period_end_dt ) {
		// One conditional-aggregate pass instead of three COUNT queries —
		// the dashboard strip calls this twice per load (current + prev cycle).
		// Voice/Text CASE lists mirror SiteStaffr_Call_Manager::channel_where_fragment
		// (the source of truth for channel → service_type mapping).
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
				 AND (is_test_call = 0 OR is_test_call IS NULL)",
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
	 * Get calls used by dashboard usage projection.
	 *
	 * @param string $lookback_start_dt Inclusive lookback window start.
	 * @return array<int,object>
	 */
	public function get_projection_usage_calls_since( $lookback_start_dt ) {
		// Burn-rate projection is voice-only, matching the voice-only minute
		// balance it is compared against; text chats must not inflate the pace.
		$voice_only = SiteStaffr_Call_Manager::voice_minutes_where_sql();

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT COALESCE(NULLIF(billable_minutes, 0), GREATEST(0, FLOOR(call_duration / 60))) AS effective_billable_minutes, created_at
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND call_duration >= 30
				 AND {$voice_only}
				 ORDER BY created_at ASC",
				$lookback_start_dt
			)
		);
	}

	/**
	 * Get the previous/next conversation id relative to a call (detail-page
	 * navigation). "Previous" = the next-older conversation, "next" = the
	 * next-newer one, within the originating tab's scope.
	 *
	 * @param object $call       Current call row (needs id + created_at).
	 * @param string $direction  'prev' (older) or 'next' (newer).
	 * @param bool   $leads_only   Restrict to qualified leads (Leads tab context).
	 * @param bool   $waiting_only Restrict to conversations waiting for a follow up (Waiting tab context).
	 * @param bool   $followed_only Restrict to followed-up conversations that left a way to reach them (Followed up context).
	 * @return int 0 when there is no adjacent conversation.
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
	 *
	 * @param object $call Current call row (needs id, lead_phone, lead_email).
	 * @return array{count:int,latest:object|null} How many there are, and the newest one (id, created_at, service_type).
	 */
	public function get_other_conversations( $call ) {
		$none   = array( 'count' => 0, 'latest' => null );
		$digits = substr( preg_replace( '/\D+/', '', isset( $call->lead_phone ) ? (string) $call->lead_phone : '' ), -10 );
		$email  = strtolower( trim( isset( $call->lead_email ) ? (string) $call->lead_email : '' ) );

		$match  = array();
		$values = array();
		if ( strlen( $digits ) >= 7 ) {
			$match[]  = "RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(lead_phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', ''), 10) = %s";
			$values[] = $digits;
		}
		if ( is_email( $email ) ) {
			$match[]  = 'LOWER(lead_email) = %s';
			$values[] = $email;
		}
		if ( empty( $match ) ) {
			return $none;
		}

		$where = 'id <> %d AND deleted_at IS NULL AND purged_at IS NULL AND (is_test_call = 0 OR is_test_call IS NULL) AND (' . implode( ' OR ', $match ) . ')';
		$args  = array_merge( array( (int) $call->id ), $values );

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

	/**
	 * Get transcript rows for a call.
	 *
	 * @param int $call_id Call ID.
	 * @return array<int,object>
	 */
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

	/**
	 * Get monthly activity anchors for usage cycle navigation.
	 *
	 * @param string $before_dt Upper bound datetime.
	 * @return array<int,object>
	 */
	public function get_cycle_activity_rows( $before_dt ) {
		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT MIN(created_at) AS first_call_at
				 FROM {$this->calls_table}
				 WHERE (is_test_call = 0 OR is_test_call IS NULL)
				 AND created_at <= %s
				 GROUP BY YEAR(created_at), MONTH(created_at)",
				$before_dt
			)
		);
	}

	/**
	 * Check whether billing cycle snapshots table exists.
	 *
	 * @return bool
	 */
	public function billing_snapshot_table_exists() {
		$table_match = $this->wpdb->get_var(
			$this->wpdb->prepare( 'SHOW TABLES LIKE %s', $this->wpdb->esc_like( $this->snapshot_table ) )
		);

		return $table_match === $this->snapshot_table;
	}

	/**
	 * Get latest distinct billing cycle period starts from snapshots.
	 *
	 * @param int $limit Maximum number of rows.
	 * @return array<int,object>
	 */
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

	/**
	 * Get a historical snapshot for a selected billing cycle.
	 *
	 * @param string $period_start_dt Cycle start datetime.
	 * @param string $period_end_dt   Cycle end datetime.
	 * @return array<string,mixed>
	 */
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

	/**
	 * Get recent billable calls for usage dashboard table.
	 *
	 * @param string $period_start_dt Period start datetime.
	 * @param string $period_end_dt   Period end datetime.
	 * @param int    $limit           Max rows.
	 * @return array<int,object>
	 */
	public function get_recent_billable_calls_for_period( $period_start_dt, $period_end_dt, $limit = 10 ) {
		$limit = max( 1, absint( $limit ) );

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND minute_quota_exceeded = 0
				 AND purged_at IS NULL
				 ORDER BY created_at DESC
				 LIMIT %d",
				$period_start_dt,
				$period_end_dt,
				$limit
			)
		);
	}

	/**
	 * Get average call duration for usage dashboard cards.
	 *
	 * @param string $period_start_dt Period start datetime.
	 * @param string $period_end_dt   Period end datetime.
	 * @return float Average call duration (seconds).
	 */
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
	 * Get daily billed-minute totals (the billed quantity) for usage charts.
	 *
	 * @param string $period_start_dt Period start datetime.
	 * @param string $period_end_dt   Period end datetime.
	 * @return array<int,object> Rows with day_key + total.
	 */
	public function get_daily_minutes_rows( $period_start_dt, $period_end_dt ) {
		// Billing truth, broken down by day: the same rows and the same rounding
		// SiteStaffr_Usage_Manager uses for "minutes used" (its total_used query), so
		// these rows sum to the headline figure. The old FLOOR-based expression read
		// lower than the headline on every surface that charted or printed it.
		$voice_only = SiteStaffr_Call_Manager::voice_minutes_where_sql();

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT DATE(created_at) AS day_key,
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
				 GROUP BY DATE(created_at)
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
	 *
	 * @param string $period_start_dt Window start (Y-m-d H:i:s).
	 * @param string $period_end_dt   Window end (Y-m-d H:i:s).
	 * @param int    $page_limit      Pages to return, most minutes first.
	 * @return array{widget:int,button:int,conversations:int,pages:array<int,array{title:string,page:string,minutes:int}>}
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

	/**
	 * The voice conversations that used the most minutes in a window (plugin #483).
	 *
	 * @param string $period_start_dt Window start (Y-m-d H:i:s).
	 * @param string $period_end_dt   Window end (Y-m-d H:i:s).
	 * @param int    $limit           Rows to return.
	 * @return array<int,object>
	 */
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
	 * Two things this has to get right, both learned the hard way:
	 *
	 * - **Group by post before comparing.** A post is stale only when its NEWEST
	 *   chunk predates the edit. Comparing chunk by chunk counted a re-synced
	 *   post as stale because its first chunk row was older.
	 * - **Ignore page cards.** They are directory entries written for every
	 *   published page, not a read of the page, so counting them made a site
	 *   with a built directory look permanently fresh.
	 *
	 * The same definition backs `SiteStaffr_Knowledge_Manager::filter_post_ids_needing_index()`,
	 * which decides what actually gets indexed. Two definitions of "stale" would
	 * let the dashboard and the Settings notice disagree about the same site.
	 *
	 * @return int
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
				     AND k.source != %s
				     GROUP BY k.post_id, p.post_modified
				     HAVING p.post_modified > MAX(k.synced_at)
				 ) AS stale',
				$knowledge_table,
				$this->wpdb->posts,
				'publish',
				SiteStaffr_Knowledge_Manager::SOURCE_PAGE_CARD
			)
		);
	}

	/**
	 * Get daily conversation totals for usage chart data.
	 *
	 * @param string    $period_start_dt Period start datetime.
	 * @param string    $period_end_dt   Period end datetime.
	 * @param bool|null $is_billable     Filter by billable flag when provided.
	 * @return array<int,object>
	 */
	public function get_daily_conversation_rows( $period_start_dt, $period_end_dt, $is_billable = null ) {
		$billable_sql = '';

		if ( true === $is_billable ) {
			$billable_sql = ' AND is_billable = 1';
		} elseif ( false === $is_billable ) {
			$billable_sql = ' AND is_billable = 0';
		}

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT DATE(created_at) AS day_key, COUNT(*) AS total
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND (is_test_call = 0 OR is_test_call IS NULL)
				 AND minute_quota_exceeded = 0
				 {$billable_sql}
				 GROUP BY DATE(created_at)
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
	 *
	 * @since 1.41.0
	 *
	 * @param string              $period_start_dt Inclusive window start.
	 * @param string              $period_end_dt   Window end.
	 * @param array<string,array> $schedule        Structured weekly schedule.
	 * @return array{total:int,after_hours:int,after_hours_leads:int,after_hours_pct:int}
	 */
	public function get_after_hours_stats( $period_start_dt, $period_end_dt, $schedule ) {
		$result = array(
			'total'             => 0,
			'after_hours'       => 0,
			'after_hours_leads' => 0,
			'after_hours_pct'   => 0,
		);

		// Mirrors get_dashboard_period_counts() — end-inclusive.
		$conversations = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT started_at, created_at
				 FROM {$this->calls_table}
				 WHERE created_at >= %s
				 AND created_at <= %s
				 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
				 AND (is_test_call = 0 OR is_test_call IS NULL)",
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
	 *
	 * @param int $start_ts Window start, UTC epoch.
	 * @param int $end_ts   Window end, UTC epoch.
	 * @return array<int,object>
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
	 *
	 * @param int      $start_ts Window start, UTC epoch.
	 * @param int      $end_ts   Window end, UTC epoch.
	 * @param callable $visit    function( array $rows ): void, once per non-empty chunk.
	 * @param int      $chunk    Rows read per query.
	 * @return void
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
					"SELECT id, started_at, created_at, call_duration, lead_name, lead_phone, lead_email, is_qualified_lead, ai_topic, ai_unanswered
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
	 *
	 * @param int $cap Safety cap on rows read.
	 * @return array<int,object>
	 */
	public function get_waiting_rows( $cap = 500 ) {
		$timezone = wp_timezone();
		$rows     = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT id, started_at, created_at, call_duration, service_type, lead_name, lead_phone, lead_email, is_qualified_lead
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

	/**
	 * When the first real conversation happened (UTC epoch), 0 when none.
	 *
	 * @return int
	 */
	public function get_first_conversation_ts() {
		$row = $this->wpdb->get_results(
			"SELECT started_at, created_at FROM {$this->calls_table}
			 WHERE (is_test_call = 0 OR is_test_call IS NULL) AND deleted_at IS NULL
			 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
			 ORDER BY created_at ASC LIMIT 1"
		);
		if ( empty( $row ) ) {
			return 0;
		}
		return self::row_local_time( $row[0], wp_timezone() )->getTimestamp();
	}

	/**
	 * The latest real conversation for the "Your agent" column (plugin #461), null when none.
	 *
	 * @return array{ts:int,text:bool}|null
	 */
	public function get_last_conversation() {
		$row = $this->wpdb->get_results(
			"SELECT started_at, created_at, service_type FROM {$this->calls_table}
			 WHERE (is_test_call = 0 OR is_test_call IS NULL) AND deleted_at IS NULL
			 AND (minute_quota_exceeded = 0 OR minute_quota_exceeded IS NULL)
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

	/**
	 * Count how many of these call rows fall outside the schedule.
	 *
	 * @param array<int,object>|null $rows     Call rows with started_at/created_at.
	 * @param array<string,array>    $schedule Structured weekly schedule.
	 * @param DateTimeZone           $timezone Site timezone.
	 * @return int
	 */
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
	 * Normalizes in SQL — query string, fragment and a trailing slash are
	 * stripped — so /pricing/?utm_source=x and /pricing do not fragment into
	 * separate rows.
	 *
	 * Rows with no recorded page are grouped into a single "unknown" entry
	 * appended last and excluded from the top-N ranking. They are not hidden:
	 * suppressing them would misstate the total against the conversation count
	 * displayed on the same screen. They come from rows saved before the
	 * column existed, and from voice conversations that never reached the save
	 * path that fills it in.
	 *
	 * The lead column carries the same exclusions as
	 * SiteStaffr_Leads::get_lead_count_between() so it reconciles with the
	 * headline qualified-lead total.
	 *
	 * @since 1.41.0
	 *
	 * @param string $period_start_dt Inclusive window start.
	 * @param string $period_end_dt   Inclusive window end.
	 * @param int    $limit           Maximum ranked pages to return.
	 * @return array<int,array{page:string,title:string,conversations:int,leads:int,is_unknown:bool}>
	 */
	public function get_top_source_pages( $period_start_dt, $period_end_dt, $limit = 8 ) {
		$limit = max( 1, (int) $limit );

		// Strip fragment, then query string, then a single trailing slash.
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
					// Label is left to the view — is_unknown is the signal, and
					// the admin screen and the client-facing report are free to
					// word it differently.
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
	 * Convert a call row to a local moment.
	 *
	 * started_at is the UTC epoch and is preferred. It defaults to 0 in the
	 * schema, so rows without it fall back to created_at, which is already
	 * stored in site-local time.
	 *
	 * @param object       $row      Row with started_at and created_at.
	 * @param DateTimeZone $timezone Site timezone.
	 * @return DateTimeImmutable
	 */
	public static function row_local_time( $row, $timezone ) {
		$started_at = isset( $row->started_at ) ? (int) $row->started_at : 0;

		// Convert milliseconds to seconds if needed — matches
		// SiteStaffr_Leads::format_lead_date() and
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
	 * and the newest waiting draft's title.
	 *
	 * @param string $month_start_local 'Y-m-d H:i:s' in the site timezone (post_date is local).
	 * @return array{waiting:int,published:int,latest_title:string}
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
		if ( $waiting > 0 ) {
			$latest = $this->wpdb->get_results(
				"SELECT p.post_title
				 FROM {$blog_table} b
				 INNER JOIN {$this->wpdb->posts} p ON p.ID = b.wp_post_id
				 WHERE b.status = 'complete' AND p.post_status = 'draft'
				 ORDER BY b.completed_at DESC LIMIT 1"
			);
			if ( isset( $latest[0]->post_title ) ) {
				$title = (string) $latest[0]->post_title;
			}
		}
		return array(
			'waiting'      => $waiting,
			'published'    => isset( $row[0]->published ) ? (int) $row[0]->published : 0,
			'latest_title' => $title,
		);
	}
}
// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter
