<?php
/**
 * SiteStaffr Admin Dashboard
 *
 * The report card (partials/dashboard-report-card.php): who is waiting, how the
 * agent did this week, month or since the start, and whether it is on the job.
 * A getting-started checklist replaces it until the first real conversation.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
    die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if ( ! isset( $sitestaffr_admin_view_query_service ) || ! ( $sitestaffr_admin_view_query_service instanceof SiteStaffr_Admin_View_Query_Service ) ) {
    $sitestaffr_admin_view_query_service = new SiteStaffr_Admin_View_Query_Service();
}

// Read-only routing params — sanitized and validated against strict allowlists.
// These are standard WordPress admin page navigation params set by menu links,
// not form submissions, so nonces do not apply. The call detail view (action=view)
// performs its own nonce verification before displaying any data.
$sitestaffr_action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing; value checked against 'view' only.
// The printable report (plugin #446) only ever renders the report: no routing to the
// conversation lists or detail, which carry visitors' names, numbers and emails.
$sitestaffr_print_mode = ! empty( $sitestaffr_dashboard_print );
if ( ! $sitestaffr_print_mode && 'view' === $sitestaffr_action ) {
    include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-call-detail.php';
    return;
}

$sitestaffr_view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ( isset( $sitestaffr_default_view ) ? $sitestaffr_default_view : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing; strict allowlist below.
if ( ! $sitestaffr_print_mode && in_array( $sitestaffr_view, array( 'all', 'leads', 'waiting', 'followed', 'trash', 'banned' ), true ) ) {
    include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-calls-list.php';
    return;
}

// Get settings and data
$is_setup_complete = SiteStaffr_Admin::is_setup_complete();
$last_test_call = SiteStaffr_Database::get_last_test_call();

// Billing cache (middleware source of truth for admin display).
// The forced refresh makes a live call to the middleware; its return value is
// the honest "reachable right now" signal for the Agent Health section.
$dashboard_billing_cache  = array();
$health_service_connected = false;
if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
	// Force refresh on dashboard load to keep minute balance accurate after recent calls.
	$health_service_connected = (bool) SiteStaffr_Billing_State::maybe_refresh_cache( true );
	$dashboard_billing_cache  = SiteStaffr_Billing_State::get_cache();
}

$dashboard_status_key = isset( $dashboard_billing_cache['subscription_status'] ) ? sanitize_key( $dashboard_billing_cache['subscription_status'] ) : '';
// Free plan (plugin #365): there is no add-on to buy.
$dashboard_is_free = class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_free_plan( $dashboard_billing_cache );
$dashboard_free_usage = $dashboard_is_free ? SiteStaffr_Billing_State::free_usage( $dashboard_billing_cache ) : null;

// Cycle window: the usage projection below counts from the start of this billing cycle.
$cycle_now = SiteStaffr_Leads::get_cycle_window( 0 );


// -----------------------------------------------------------------------------
// Minutes balance + health tier (middleware-backed cache, local fallback).
// -----------------------------------------------------------------------------
$subscription_option = get_option( 'sitestaffr_subscription', array() );
$subscription_option = is_array( $subscription_option ) ? $subscription_option : array();

$dashboard_plan_key = isset( $dashboard_billing_cache['plan_name'] ) ? sanitize_key( $dashboard_billing_cache['plan_name'] ) : '';
if ( empty( $dashboard_plan_key ) ) {
    if ( ! empty( $subscription_option['plan_name'] ) ) {
        $dashboard_plan_key = sanitize_key( $subscription_option['plan_name'] );
    } elseif ( ! empty( $subscription_option['plan'] ) ) {
        $dashboard_plan_key = sanitize_key( $subscription_option['plan'] );
    }
}
if ( empty( $dashboard_plan_key ) ) {
    $dashboard_plan_key = 'starter';
}

$dashboard_plan_quotas = SiteStaffr_Usage_Manager::plan_quota_table();
if ( ! isset( $dashboard_plan_quotas[ $dashboard_plan_key ] ) ) {
    $dashboard_plan_key = 'starter';
}
$included_quota = (int) $dashboard_plan_quotas[ $dashboard_plan_key ];

// Prefer middleware-backed cache for accurate billing stats; fallback to local usage only when missing.
$included = isset( $dashboard_billing_cache['included_minutes_remaining'] ) ? (int) $dashboard_billing_cache['included_minutes_remaining'] : null;
$purchased = isset( $dashboard_billing_cache['addon_minutes_remaining'] ) ? (int) $dashboard_billing_cache['addon_minutes_remaining'] : null;
$has_seconds_precision = isset( $dashboard_billing_cache['included_seconds_remaining'] ) || isset( $dashboard_billing_cache['addon_seconds_remaining'] );
$included_seconds_remaining = $has_seconds_precision ? (int) ( isset( $dashboard_billing_cache['included_seconds_remaining'] ) ? $dashboard_billing_cache['included_seconds_remaining'] : 0 ) : null;
$addon_seconds_remaining = $has_seconds_precision ? (int) ( isset( $dashboard_billing_cache['addon_seconds_remaining'] ) ? $dashboard_billing_cache['addon_seconds_remaining'] : 0 ) : null;

if ( $has_seconds_precision ) {
    // Use second-level values as source of truth for minute display near 0.
    $included = (int) floor( max( 0, $included_seconds_remaining ) / 60 );
    $purchased = (int) floor( max( 0, $addon_seconds_remaining ) / 60 );
}

if ( null === $included || null === $purchased ) {
    $usage_manager = SiteStaffr_Usage_Manager::get_instance();
    $balance = $usage_manager->get_minutes_balance();
    // Local fallback only. The 1.0 migration seeded 300 included minutes for every plan, so on a
    // fresh site the stored balance can exceed this plan's quota ("300 of 100 minutes left").
    // Clamp it to the quota. A value from the middleware billing cache is never clamped.
    if ( null === $included ) {
        $included = min( (int) $balance['included'], $included_quota );
    }
    $purchased = ( null === $purchased ) ? (int) $balance['purchased'] : $purchased;
}
if ( null === $included ) {
    $included = $included_quota;
}
if ( null === $purchased ) {
    $purchased = 0;
}
$total = $included + $purchased;

// Use second-level precision so small usage is reflected accurately.
if ( null === $included_seconds_remaining ) {
    $included_seconds_remaining = $included * 60;
}
if ( null === $addon_seconds_remaining ) {
    $addon_seconds_remaining = $purchased * 60;
}
$total_seconds_remaining = max( 0, $included_seconds_remaining + $addon_seconds_remaining );
$total_quota_seconds = ( $included_quota * 60 ) + max( 0, $addon_seconds_remaining );

$percentage = ( $total_quota_seconds > 0 ) ? ( $total_seconds_remaining / $total_quota_seconds ) * 100 : 0;
$percentage = max( 0, min( 100, $percentage ) );

// Health tier: ambient when fine, loud (banner + tile color) when not.
if ( $percentage >= 25 && $total >= 15 ) {
    $status = 'healthy';
} elseif ( $percentage >= 5 && $total >= 2 ) {
    $status = 'medium';
} else {
    $status = 'critical';
}

// Next reset date from billing cache (consistent with Usage page).
$next_reset_raw = isset( $dashboard_billing_cache['subscription_current_period_end'] ) ? $dashboard_billing_cache['subscription_current_period_end'] : null;
if ( 'trial' === $dashboard_plan_key && ! empty( $dashboard_billing_cache['trial_expires_at'] ) ) {
    $next_reset_raw = $dashboard_billing_cache['trial_expires_at'];
}
$next_reset_timestamp = ! empty( $next_reset_raw ) ? strtotime( $next_reset_raw ) : false;
// All dates display in Eastern Time (site-wide convention).
$dashboard_display_tz = new DateTimeZone( 'America/New_York' );
if ( false !== $next_reset_timestamp ) {
    $next_month = wp_date( 'F j, Y', $next_reset_timestamp, $dashboard_display_tz );
} else {
    // Fallback to legacy subscription option when billing cache unavailable
    $subscription = wp_parse_args(
        $subscription_option,
        array(
            'next_billing_date' => current_datetime()->modify( '+1 month' )->format( 'Y-m-d' ),
        )
    );
    $next_billing_timestamp = strtotime( $subscription['next_billing_date'] );
    $next_month             = false !== $next_billing_timestamp
        ? wp_date( 'F j, Y', $next_billing_timestamp, $dashboard_display_tz )
        : current_datetime()->modify( '+1 month' )->format( 'F j, Y' );
}

// Usage projection ("~N days at current pace") over the current cycle.
$projection_stat_value = '';
$projection_days_left  = null; // Days the balance lasts at the current pace; null when there is no pace to project.
$projection_calls = $sitestaffr_admin_view_query_service->get_projection_usage_calls_since( $cycle_now['start_dt'] );
if ( ! empty( $projection_calls ) ) {
    $first_call_date = strtotime( $projection_calls[0]->created_at );
    $days_of_history = max( 1, ( current_time( 'timestamp' ) - $first_call_date ) / DAY_IN_SECONDS );

    $total_minutes_used = 0;
    foreach ( $projection_calls as $projection_call ) {
        $total_minutes_used += max( 1, (int) $projection_call->effective_billable_minutes );
    }
    $avg_daily_usage = $total_minutes_used / $days_of_history;

    if ( $avg_daily_usage > 0 ) {
        if ( $total <= 0 ) {
            $projection_stat_value = '0';
            $projection_days_left  = 0;
        } else {
            $days_remaining       = $total / $avg_daily_usage;
            $projection_days_left = $days_remaining;
            if ( $days_remaining >= 365 ) {
                $projection_stat_value = __( '~365+', 'sitestaffr' );
            } elseif ( $days_remaining >= 1 ) {
                $projection_stat_value = sprintf( '~%d', (int) round( $days_remaining ) );
            } else {
                $projection_stat_value = __( '~<1', 'sitestaffr' );
            }
        }
    }
}

// -----------------------------------------------------------------------------
// Report card (plugin #438): one period, people grouped, chart split by hours.
// -----------------------------------------------------------------------------
$report_tz        = wp_timezone();
$report_now       = new DateTimeImmutable( 'now', $report_tz );
$report_period    = SiteStaffr_Dashboard_Report::normalize_period( isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view switch, allowlisted.
$report_first_ts  = $sitestaffr_admin_view_query_service->get_first_conversation_ts();
$report_window    = SiteStaffr_Dashboard_Report::period_window( $report_period, $report_now, $report_first_ts );
$report_settings  = get_option( 'sitestaffr_settings', array() );
// Opening hours: 'configured' splits the chart; 'always_open' has nothing to split; 'unreadable'
// is hours the owner typed that the schedule can't read; 'none' is no hours at all.
$report_hours_state = 'none';
$report_schedule    = null;
if ( class_exists( 'SiteStaffr_Business_Hours' ) ) {
	$report_hours_raw = is_array( $report_settings ) && ! empty( $report_settings['business_hours'] ) ? (string) $report_settings['business_hours'] : (string) get_option( 'sitestaffr_business_hours', '' );
	$report_bh_state  = SiteStaffr_Business_Hours::get_state();
	if ( 'configured' === $report_bh_state ) {
		$report_schedule    = SiteStaffr_Business_Hours::get_schedule();
		$report_hours_state = is_array( $report_schedule ) && ! empty( $report_schedule ) ? 'configured' : 'unreadable';
	} elseif ( SiteStaffr_Business_Hours::ALWAYS_OPEN === $report_bh_state ) {
		$report_hours_state = 'always_open';
	} elseif ( '' !== trim( $report_hours_raw ) ) {
		$report_hours_state = 'unreadable';
	}
}
$report_has_hours = 'configured' === $report_hours_state;
$report_is_closed = function ( $local ) use ( $report_schedule, $report_has_hours ) {
	return $report_has_hours && SiteStaffr_Business_Hours::is_after_hours( $local, $report_schedule );
};
// Totals and bars are tallied chunk by chunk, so "Since you started" never holds every row at once.
$report_tally = SiteStaffr_Dashboard_Report::tally_start( $report_tz, $report_is_closed, $report_window, $report_now );
$sitestaffr_admin_view_query_service->each_report_chunk(
	$report_window['start_ts'],
	$report_window['end_ts'],
	function ( array $rows ) use ( &$report_tally ) {
		SiteStaffr_Dashboard_Report::tally_add( $report_tally, $rows );
	}
);
$report_totals = SiteStaffr_Dashboard_Report::tally_totals( $report_tally );
$report_bars   = SiteStaffr_Dashboard_Report::tally_bars( $report_tally );
$report_topics    = SiteStaffr_Dashboard_Report::tally_topics( $report_tally, 6 );
$report_questions = SiteStaffr_Dashboard_Report::tally_questions( $report_tally, SiteStaffr_Coaching::resolved(), 3, SiteStaffr_Coaching::dismissed() );
$report_analyzed  = SiteStaffr_Dashboard_Report::tally_analyzed( $report_tally ); // 0 = nothing checked yet, so no "Nothing to coach" claim.
unset( $report_tally );
$report_prev = null;
if ( null !== $report_window['prev_start_ts'] ) {
	$report_prev = SiteStaffr_Dashboard_Report::totals(
		$sitestaffr_admin_view_query_service->get_report_rows( $report_window['prev_start_ts'], $report_window['prev_end_ts'] ),
		$report_tz,
		$report_is_closed
	);
}
$report_people  = SiteStaffr_Dashboard_Report::group_people( $sitestaffr_admin_view_query_service->get_waiting_rows() );
$report_banner  = SiteStaffr_Dashboard_Report::banner( $report_people );
$report_last    = $sitestaffr_admin_view_query_service->get_last_conversation(); // "Last conversation 12 minutes ago" (#461).
// Same URL as the Waiting tab itself (admin-calls-list.php); the Conversations list lives under page=sitestaffr.
$report_waiting_url = wp_nonce_url( add_query_arg( 'view', 'waiting', admin_url( 'admin.php?page=sitestaffr' ) ), 'sitestaffr_view' );
$report_business    = is_array( $report_settings ) && ! empty( $report_settings['business_name'] ) ? (string) $report_settings['business_name'] : get_bloginfo( 'name' );

// Blog Agent strip: null (nothing renders, no teaser) unless autopilot is on and in the plan.
// The queries only run when the strip can show.
$report_blog       = null;
$report_blog_days  = '';
$report_blog_url   = admin_url( 'admin.php?page=sitestaffr-my-agent&agent=blog&tab=drafts' ); // The Pipeline tab holds both the drafts and the Upcoming Topics.
$report_blog_title = '';
if ( class_exists( 'SiteStaffr_Blog_Manager' ) ) {
	$report_blog_settings = SiteStaffr_Blog_Manager::get_settings();
	$report_blog_on       = ! empty( $report_blog_settings['autopilot_enabled'] ) && SiteStaffr_Blog_Manager::is_autopilot_allowed();
	$report_blog_counts   = array( 'waiting' => 0, 'published' => 0, 'latest_title' => '' );
	$report_blog_approved = 0;
	$report_blog_next     = null;
	$report_blog_slots    = array();
	if ( $report_blog_on ) {
		foreach ( (array) SiteStaffr_Blog_Manager::get_topic_queue() as $report_topic ) {
			if ( isset( $report_topic['status'] ) && in_array( $report_topic['status'], array( 'approved', 'queued' ), true ) ) {
				$report_blog_approved++;
			}
		}
		$report_blog_counts = $sitestaffr_admin_view_query_service->get_blog_dashboard_counts( $report_now->modify( 'first day of this month' )->setTime( 0, 0, 0 )->format( 'Y-m-d H:i:s' ) );

		// The slots in the next 7 days, so the weekday list matches the site's own clock.
		$report_blog_after = $report_now->getTimestamp();
		$report_blog_end   = $report_blog_after + ( 7 * DAY_IN_SECONDS );
		for ( $report_blog_i = 0; $report_blog_i < 14; $report_blog_i++ ) {
			$report_blog_slot = SiteStaffr_Blog_Manager::get_next_due_timestamp( $report_blog_settings, $report_blog_after );
			if ( null === $report_blog_slot ) {
				break;
			}
			if ( null === $report_blog_next ) {
				$report_blog_next = (int) $report_blog_slot;
			}
			if ( $report_blog_slot > $report_blog_end ) {
				break;
			}
			$report_blog_slots[] = (int) $report_blog_slot;
			$report_blog_after   = (int) $report_blog_slot;
		}
	}
	$report_blog = SiteStaffr_Dashboard_Report::blog_panel(
		array(
			'enabled'         => $report_blog_on,
			'allowed'         => $report_blog_on,
			'waiting'         => $report_blog_counts['waiting'],
			'published'       => $report_blog_counts['published'],
			'budget'          => isset( $report_blog_settings['post_budget'] ) ? (int) $report_blog_settings['post_budget'] : SiteStaffr_Blog_Manager::get_plan_post_budget(),
			// Once the reset date has passed, last month's count no longer applies (maybe_reset_budgets()).
			'used'            => SiteStaffr_Dashboard_Report::blog_budget_used(
				isset( $report_blog_settings['post_budget_used'] ) ? (int) $report_blog_settings['post_budget_used'] : 0,
				isset( $report_blog_settings['budget_reset_date'] ) ? (string) $report_blog_settings['budget_reset_date'] : '',
				time()
			),
			'next_ts'         => $report_blog_next,
			'approved_topics' => $report_blog_approved,
		)
	);
	if ( null !== $report_blog ) {
		$report_blog_title = $report_blog_counts['latest_title'];

		// "Tuesdays and Thursdays": the weekdays of the real slots in the site timezone, named in the site language.
		$report_blog_names = array();
		foreach ( SiteStaffr_Dashboard_Report::post_weekdays( $report_blog_slots, $report_tz ) as $report_blog_n ) {
			// 2026-10-12 is a Monday; noon UTC keeps the weekday the same in any timezone.
			$report_blog_names[] = sprintf(
				/* translators: %s: a weekday name in plural form, such as "Tuesdays". */
				_x( '%ss', 'plural of a weekday name', 'sitestaffr' ),
				wp_date( 'l', gmmktime( 12, 0, 0, 10, 11 + $report_blog_n, 2026 ), new DateTimeZone( 'UTC' ) )
			);
		}
		$report_blog_last = array_pop( $report_blog_names );
		if ( empty( $report_blog_names ) ) {
			$report_blog_days = (string) $report_blog_last;
		} else {
			$report_blog_days = sprintf(
				/* translators: 1: weekdays so far, such as "Mondays, Wednesdays". 2: the last weekday, such as "Fridays". */
				_x( '%1$s and %2$s', 'last two items of a list of weekdays', 'sitestaffr' ),
				implode( ', ', $report_blog_names ),
				$report_blog_last
			);
		}
	}
}

// Attendance: does the voice allowance last until it renews, at the current pace?
// Reuses the projection above ($projection_days_left) against the days to the reset.
// A trial has no renewal, and no usage this cycle means the allowance lasts.
$rc_pace_line  = '';
// "N of M voice minutes left": M is the plan's minutes plus add-ons left, but never below N. An
// unknown plan reads as starter, and the middleware can grant more than the plan holds (#444).
$rc_voice_cycle = max( (int) $total, (int) $included_quota + (int) $purchased );
$rc_reset_ts   =false !== $next_reset_timestamp ? $next_reset_timestamp : ( isset( $next_billing_timestamp ) ? $next_billing_timestamp : false );
// No pace line once the minutes are already gone: the voice minutes warning says so.
if ( 'trial' !== $dashboard_plan_key && $total > 0 && ! empty( $rc_reset_ts ) && $rc_reset_ts > time() ) {
	$rc_reset_date  = wp_date( 'F j', $rc_reset_ts, $dashboard_display_tz );
	$rc_days_to_reset = ( $rc_reset_ts - time() ) / DAY_IN_SECONDS;
	if ( null === $projection_days_left || $projection_days_left >= $rc_days_to_reset ) {
		/* translators: %s: renewal date, like "November 15". */
		$rc_pace_line = sprintf( __( 'On pace to last until it renews %s', 'sitestaffr' ), $rc_reset_date );
	} else {
		/* translators: %s: renewal date, like "November 15". */
		$rc_pace_line = sprintf( __( 'At this pace they run out before %s', 'sitestaffr' ), $rc_reset_date );
	}
}


// Agent health signals for the Attendance card (agent status + knowledge + minutes).
$health_widget_settings = get_option( 'sitestaffr_widget_settings', array() );
$health_widget_mode     = isset( $health_widget_settings['mode'] ) ? sanitize_key( $health_widget_settings['mode'] ) : 'both';
$health_mode_labels     = array(
    'voice' => __( 'voice', 'sitestaffr' ),
    'text'  => __( 'text', 'sitestaffr' ),
    'both'  => __( 'text + voice', 'sitestaffr' ),
);
$health_mode_key     = isset( $health_mode_labels[ $health_widget_mode ] ) ? $health_widget_mode : 'both';
$health_mode_label   = $health_mode_labels[ $health_mode_key ];
// Voice is off on Free whatever the widget setting says.
if ( $dashboard_is_free ) {
    $health_mode_label = $health_mode_labels['text'];
    $health_mode_key   = 'text';
}
$health_agent_paused = class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_subscription_inactive();
// Paused means the SUBSCRIPTION is inactive. Spent voice minutes are a separate, voice-only warning:
// text chat keeps answering on a zero balance (plugin #362). Never on Free (no voice to run out of)
// and never for an exempt site (voice_exhausted() handles that).
$health_voice_exhausted = ! $dashboard_is_free && class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::voice_exhausted();
// The pace line never contradicts the voice minutes warning, and only text is answering.
if ( $health_voice_exhausted ) {
    $rc_pace_line = '';
    $health_mode_label = $health_mode_labels['text'];
    $health_mode_key   = 'text';
}
// "View live widget" only makes sense while the fixed widget renders on the site.
$widget_auto_display = ! isset( $health_widget_settings['fixed_auto_display'] ) || $health_widget_settings['fixed_auto_display'];

// Knowledge stats (first-run checklist + Agent health reuse these).
$health_knowledge_stats = SiteStaffr_Knowledge_Manager::get_stats();
$health_knowledge_total = isset( $health_knowledge_stats['total_posts'] ) ? (int) $health_knowledge_stats['total_posts'] : 0;

// Low page coverage (#300): the AI has read under half the site's pages. Only once
// something is synced — a site with nothing synced gets the "No knowledge synced yet" row.
$health_page_coverage = array( 'read' => 0, 'total' => 0 );
$health_coverage_nudge = false;
if ( $health_knowledge_total > 0 && class_exists( 'SiteStaffr_Knowledge_Coverage' ) ) {
    $health_page_coverage  = SiteStaffr_Knowledge_Coverage::get_page_coverage();
    $health_coverage_nudge = SiteStaffr_Knowledge_Coverage::should_nudge(
        $health_page_coverage['read'],
        $health_page_coverage['total'],
        SiteStaffr_Knowledge_Coverage::get_dismissed_unread( $health_page_coverage['read'], $health_page_coverage['total'] )
    );
}

// $health_service_connected was captured above from the live billing refresh.


// First-run: until the site has a single real conversation, the metrics make
// no sense — show the getting-started checklist instead.
$real_conversation_count = SiteStaffr_Call_Manager::get_calls_count( array( 'is_test_call' => 0 ) );
$has_real_conversations  = ( $real_conversation_count > 0 );

// WordPress.org review ask (#352): '' or which success moment to celebrate.
$review_ask = SiteStaffr_Review_Ask::for_dashboard( $dashboard_billing_cache, $real_conversation_count );

// Stale knowledge count powers the conditional "Re-sync knowledge" quick action.
$stale_knowledge_count = $sitestaffr_admin_view_query_service->get_stale_knowledge_count();

// The printable report (plugin #446, SiteStaffr_Dashboard_Print::render()) uses every value
// above, so paper always matches the screen, and renders its own page instead of wp-admin's.
if ( $sitestaffr_print_mode ) {
	include SITESTAFFR_PLUGIN_DIR . 'admin/views/dashboard-print.php';
	return;
}

?>

<div class="wrap sitestaffr-wrap sitestaffr-dashboard">
    <?php
    // The report card opens with its own title row ("This week at ..."), so the header adds none.
    $sitestaffr_page_title = '';
    include SITESTAFFR_PLUGIN_DIR . 'admin/partials/sitestaffr-header.php';
    ?>

    <?php
    // Plan status alert banner (canceled / trial_expired / unpaid / past_due)
    $sitestaffr_alert_statuses = array( 'canceled', 'trial_expired', 'unpaid', 'past_due' );
    if ( in_array( $dashboard_status_key, $sitestaffr_alert_statuses, true ) ) :
        $sitestaffr_usage_url = admin_url( 'admin.php?page=sitestaffr-usage#purchase-minutes' );

        if ( 'canceled' === $dashboard_status_key ) :
            $sitestaffr_alert_class  = 'sitestaffr-plan-alert-danger';
            $sitestaffr_alert_title  = __( 'Subscription Canceled', 'sitestaffr' );
            if ( $addon_seconds_remaining > 0 ) :
                // Add-on minutes are entitled on every channel until they run out.
                $sitestaffr_alert_body = __( 'Your subscription has been canceled. Your AI agent keeps answering until your add-on minutes run out.', 'sitestaffr' );
            else :
                $sitestaffr_alert_body = __( 'Your subscription has been canceled. Your AI voice agent is no longer active.', 'sitestaffr' );
            endif;
            $sitestaffr_alert_cta    = __( 'Resubscribe', 'sitestaffr' );
        elseif ( 'trial_expired' === $dashboard_status_key ) :
            $sitestaffr_alert_class  = 'sitestaffr-plan-alert-warning';
            $sitestaffr_alert_title  = __( 'Free Trial Expired', 'sitestaffr' );
            $sitestaffr_alert_body   = __( 'Your free trial has expired. Upgrade to keep your AI voice agent running.', 'sitestaffr' );
            $sitestaffr_alert_cta    = __( 'Upgrade Now', 'sitestaffr' );
        else : // unpaid or past_due
            $sitestaffr_alert_class  = ( 'past_due' === $dashboard_status_key ) ? 'sitestaffr-plan-alert-warning' : 'sitestaffr-plan-alert-danger';
            $sitestaffr_alert_title  = __( 'Payment Failed', 'sitestaffr' );
            $sitestaffr_alert_body   = __( 'Your payment has failed. Please update your payment method to continue service.', 'sitestaffr' );
            $sitestaffr_alert_cta    = __( 'Update Payment', 'sitestaffr' );
        endif;
    ?>
    <div class="sitestaffr-plan-alert-banner <?php echo esc_attr( $sitestaffr_alert_class ); ?>" id="sitestaffr-plan-alert-banner" role="alert">
        <span class="sitestaffr-plan-alert-icon dashicons dashicons-warning" aria-hidden="true"></span>
        <div class="sitestaffr-plan-alert-body">
            <strong><?php echo esc_html( $sitestaffr_alert_title ); ?></strong>
            <?php echo esc_html( $sitestaffr_alert_body ); ?>
            <a href="<?php echo esc_url( $sitestaffr_usage_url ); ?>" class="sitestaffr-plan-alert-cta"><?php echo esc_html( $sitestaffr_alert_cta ); ?></a>
        </div>
        <button type="button" class="sitestaffr-plan-alert-dismiss dashicons dashicons-dismiss" aria-label="<?php esc_attr_e( 'Dismiss', 'sitestaffr' ); ?>"></button>
    </div>
    <?php endif; ?>

    <?php
    // Display admin notices from nonce-verified redirects (e.g. mark-read, delete).
    // Uses wp_verify_nonce on a redirect nonce to satisfy WP.org scanner requirements.
    if ( isset( $_GET['message'], $_GET['_wpnonce'] )
        && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'sitestaffr_admin_notice' )
    ) {
        $message = sanitize_key( wp_unslash( $_GET['message'] ) );
        $success_messages = array(
            'marked_read'        => __( 'Conversation marked as read.', 'sitestaffr' ),
            'marked_unread'      => __( 'Conversation marked as unread.', 'sitestaffr' ),
            'deleted'            => __( 'Conversation deleted.', 'sitestaffr' ),
            'bulk_marked_read'   => __( 'Selected conversations marked as read.', 'sitestaffr' ),
            'bulk_marked_unread' => __( 'Selected conversations marked as unread.', 'sitestaffr' ),
            'bulk_deleted'       => __( 'Selected conversations deleted.', 'sitestaffr' ),
        );

        if ( isset( $success_messages[ $message ] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $success_messages[ $message ] ) . '</p></div>';
        }
    }
    ?>


    <?php if ( ! $has_real_conversations ) : ?>

    <!-- First-run: getting-started checklist replaces the metric strip + attention list -->
    <div class="sitestaffr-widget sitestaffr-getting-started">
        <div class="sitestaffr-widget-header">
            <h2>
                <span class="dashicons dashicons-flag"></span>
                <?php esc_html_e( 'Getting started', 'sitestaffr' ); ?>
            </h2>
        </div>
        <ol class="sitestaffr-checklist">
            <?php
            $knowledge_stats = $health_knowledge_stats;
            $sitestaffr_checklist = array(
                array(
                    'done'  => (bool) $is_setup_complete,
                    'label' => __( 'Complete your business setup', 'sitestaffr' ),
                    'url'   => admin_url( 'admin.php?page=sitestaffr-setup' ),
                ),
                array(
                    'done'  => ( (int) $knowledge_stats['total_posts'] > 0 ),
                    'label' => __( 'Sync your website knowledge so your agent can answer from it', 'sitestaffr' ),
                    'url'   => admin_url( 'admin.php?page=sitestaffr-my-agent#sitestaffr-knowledge' ),
                ),
                array(
                    'done'    => (bool) $last_test_call,
                    'label'   => __( 'Test your widget with a practice conversation', 'sitestaffr' ),
                    'url'     => SiteStaffr_Test_Mode::launch_url(),
                    'new_tab' => true,
                ),
                array(
                    'done'    => false,
                    'waiting' => true,
                    'label'   => __( 'Your first visitor conversation will appear here', 'sitestaffr' ),
                ),
            );
            foreach ( $sitestaffr_checklist as $sitestaffr_checklist_item ) : ?>
                <li class="sitestaffr-checklist-item <?php echo esc_attr( $sitestaffr_checklist_item['done'] ? 'is-done' : ( empty( $sitestaffr_checklist_item['waiting'] ) ? '' : 'is-waiting' ) ); ?>">
                    <span class="dashicons <?php echo esc_attr( $sitestaffr_checklist_item['done'] ? 'dashicons-yes-alt' : 'dashicons-marker' ); ?>" aria-hidden="true"></span>
                    <?php if ( ! $sitestaffr_checklist_item['done'] && ! empty( $sitestaffr_checklist_item['url'] ) ) : ?>
                        <a href="<?php echo esc_url( $sitestaffr_checklist_item['url'] ); ?>"<?php echo ! empty( $sitestaffr_checklist_item['new_tab'] ) ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $sitestaffr_checklist_item['label'] ); ?></a>
                    <?php else : ?>
                        <span><?php echo esc_html( $sitestaffr_checklist_item['label'] ); ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </div>

    <?php else : ?>

    <?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/dashboard-report-card.php'; ?>

    <?php endif; ?>

</div><!-- .wrap -->

<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.Security.NonceVerification.Recommended ?>
