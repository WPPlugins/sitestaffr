<?php
/**
 * SiteStaffr Usage & Billing: plan and minutes first (plugin #483, approved mockup 2-rev1).
 *
 * Top row: the plan, the voice minutes (the Dashboard's own block) and what the agent brought
 * in. Under it, only when the minutes will not last or are used up, "Keep voice answering":
 * an add-on pack sized to the shortfall, or the next plan up at the prorated price the
 * middleware's upgrade preview returns. Then one chart ("Will your voice minutes last?"),
 * what used the minutes, the longest voice conversations and the shareable report.
 *
 * Display only. Stripe is commercial truth and Firestore entitlement truth; this screen reads
 * the WordPress-side billing cache and the local conversation rows, and writes nothing.
 * The page never shows a smaller plan (ruling 2026-10-20): downgrading stays in Manage billing.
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

require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-cycle.php';
require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-keep-voice.php';

// Get subscription settings
$subscription = get_option( 'sitestaffr_subscription', array() );
$subscription = wp_parse_args(
	$subscription,
	array(
		'billing_cycle_start' => current_time( 'Y-m-d' ),
		'next_billing_date'   => current_datetime()->modify( '+1 month' )->format( 'Y-m-d' ),
	)
);

// Billing redirect params are only read when nonce is valid (protects against CSRF on redirect).
$billing_message = '';
$billing_error   = '';
$billing_code    = '';
if ( isset( $_GET['_wpnonce'] )
	&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'sitestaffr_usage_nav' ) ) {
	$billing_message = isset( $_GET['billing_message'] ) ? sanitize_key( wp_unslash( $_GET['billing_message'] ) ) : '';
	$billing_error   = isset( $_GET['billing_error'] ) ? sanitize_key( wp_unslash( $_GET['billing_error'] ) ) : '';
	$billing_code    = isset( $_GET['billing_code'] ) ? sanitize_key( wp_unslash( $_GET['billing_code'] ) ) : '';
}

// Get Usage Manager instance (legacy fallback only for balances/stats where needed).
$usage_manager = SiteStaffr_Usage_Manager::get_instance();

if ( ! isset( $sitestaffr_admin_view_query_service ) || ! ( $sitestaffr_admin_view_query_service instanceof SiteStaffr_Admin_View_Query_Service ) ) {
	$sitestaffr_admin_view_query_service = new SiteStaffr_Admin_View_Query_Service();
}

// Get billing cache (middleware source of truth for plan/status display).
$billing_cache = array();
if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
	// Force refresh on usage load to keep balance and cycle data accurate after recent calls.
	SiteStaffr_Billing_State::maybe_refresh_cache( true );
	$billing_cache = SiteStaffr_Billing_State::get_cache();
}

$status_key               = isset( $billing_cache['subscription_status'] ) ? sanitize_key( $billing_cache['subscription_status'] ) : 'active';
$plan_key                 = isset( $billing_cache['plan_name'] ) ? sanitize_key( $billing_cache['plan_name'] ) : 'starter';
$scheduled_downgrade_plan = ! empty( $billing_cache['scheduled_downgrade_plan'] ) ? sanitize_key( $billing_cache['scheduled_downgrade_plan'] ) : null;

// Free plan (plugin #365): the middleware's monthly counts; voice minutes do not apply.
$usage_is_free    = class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_free_plan( $billing_cache );
$usage_free_usage = $usage_is_free ? SiteStaffr_Billing_State::free_usage( $billing_cache ) : null;

// A comped site is never metered: no ring, no pace, no reset promise and nothing to buy (#284).
$usage_is_exempt = class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_exempt( $billing_cache );

// Voice minutes per plan. Sourced from the single table on SiteStaffr_Usage_Manager,
// which mirrors PLAN_CONFIG.included_seconds in the middleware (config/billing.js) —
// the middleware is authoritative; this is display only.
$plan_quotas = SiteStaffr_Usage_Manager::plan_quota_table();
$usage_plans = SiteStaffr_Usage_Keep_Voice::plans( $plan_quotas );
$usage_plan  = isset( $usage_plans[ $plan_key ] ) ? $usage_plans[ $plan_key ] : null;
$included_quota_minutes = isset( $plan_quotas[ $plan_key ] ) ? (int) $plan_quotas[ $plan_key ] : 60;

$status_labels = array(
	'trial_active'  => __( 'Trial', 'sitestaffr' ),
	'active'        => __( 'Active', 'sitestaffr' ),
	'past_due'      => __( 'Payment due', 'sitestaffr' ),
	'canceled'      => __( 'Canceled', 'sitestaffr' ),
	'trial_expired' => __( 'Trial ended', 'sitestaffr' ),
	'unpaid'        => __( 'Payment failed', 'sitestaffr' ),
	'free'          => __( 'Free', 'sitestaffr' ),
);
// Status pill tone, from the brand tokens: fine, needs attention, or ended.
$status_tones = array(
	'trial_active'  => 'ok',
	'active'        => 'ok',
	'past_due'      => 'warn',
	'canceled'      => 'gray',
	'trial_expired' => 'warn',
	'unpaid'        => 'warn',
	'free'          => 'ok',
);
$usage_status_label = isset( $status_labels[ $status_key ] ) ? $status_labels[ $status_key ] : ucfirst( str_replace( '_', ' ', $status_key ) );
$usage_status_tone  = isset( $status_tones[ $status_key ] ) ? $status_tones[ $status_key ] : 'ok';
if ( $usage_is_free ) {
	$usage_status_label = $status_labels['free'];
	$usage_status_tone  = 'ok';
} elseif ( $usage_is_exempt ) {
	$usage_status_label = $status_labels['active'];
	$usage_status_tone  = 'ok';
}
$usage_is_trial    = 'trial' === $plan_key && ! $usage_is_free;
$usage_payment_due = in_array( $status_key, array( 'past_due', 'unpaid' ), true ) && ! $usage_is_free && ! $usage_is_exempt;
$usage_is_canceled = 'canceled' === $status_key && ! $usage_is_free && ! $usage_is_exempt;
$usage_trial_ended = 'trial_expired' === $status_key && ! $usage_is_free && ! $usage_is_exempt;

// The plan's name as the page says it: "Business", "Free trial", "Free plan".
$usage_plan_name = null !== $usage_plan ? $usage_plan['label'] : ucfirst( $plan_key );
// A deleted subscription comes back with plan_name "canceled": that is not a plan to name.
if ( null === $usage_plan && in_array( $plan_key, array( 'canceled', '' ), true ) ) {
	$usage_plan_name = __( 'Paid plan', 'sitestaffr' );
}
if ( $usage_is_trial || $usage_trial_ended ) {
	$usage_plan_name = __( 'Free trial', 'sitestaffr' );
}
if ( $usage_is_free ) {
	$usage_plan_name = __( 'Free plan', 'sitestaffr' );
}
$usage_plan_price = ( null !== $usage_plan && ! $usage_is_exempt && ! $usage_is_free ) ? (int) $usage_plan['price'] : 0;
// What they really pay (#492): the subscription's own amount when the middleware sent it, the
// list price above when it did not. Every "your price" line below reads this, never the list.
$usage_price        = SiteStaffr_Usage_Keep_Voice::paid_price( $usage_plan_price, is_array( $billing_cache ) ? $billing_cache : array() );
$usage_price_yearly = 'year' === $usage_price['interval'];

// Current balance: cache first, usage manager fallback.
$included = isset( $billing_cache['included_minutes_remaining'] ) ? (int) $billing_cache['included_minutes_remaining'] : null;
$purchased = isset( $billing_cache['addon_minutes_remaining'] ) ? (int) $billing_cache['addon_minutes_remaining'] : null;
$has_seconds_precision = isset( $billing_cache['included_seconds_remaining'] ) || isset( $billing_cache['addon_seconds_remaining'] );
if ( $has_seconds_precision ) {
	$included_seconds_remaining = isset( $billing_cache['included_seconds_remaining'] ) ? (int) $billing_cache['included_seconds_remaining'] : 0;
	$addon_seconds_remaining = isset( $billing_cache['addon_seconds_remaining'] ) ? (int) $billing_cache['addon_seconds_remaining'] : 0;
	$included = (int) floor( max( 0, $included_seconds_remaining ) / 60 );
	$purchased = (int) floor( max( 0, $addon_seconds_remaining ) / 60 );
}
if ( null === $included || null === $purchased ) {
	$balance = $usage_manager->get_minutes_balance();
	// Local fallback only, clamped to the plan exactly as the Dashboard clamps it, so the two
	// screens print the same "left" figure. A value from the billing cache is never clamped.
	$included = ( null === $included ) ? min( (int) $balance['included'], $included_quota_minutes ) : $included;
	$purchased = ( null === $purchased ) ? (int) $balance['purchased'] : $purchased;
}
if ( null === $included ) {
	$included = $included_quota_minutes;
}
if ( null === $purchased ) {
	$purchased = 0;
}
$total = $included + $purchased;

// "N of M voice minutes left", the Dashboard's sentence: M is the plan's minutes plus add-ons
// left, never below N (the middleware can grant more than the plan holds, #444).
$voice_cycle_minutes = max( (int) $total, (int) $included_quota_minutes + (int) $purchased );
// A canceled plan holds no plan minutes any more: what is left is the add-on minutes, "40 of 40".
if ( $usage_is_canceled ) {
	$voice_cycle_minutes = (int) $total;
}

// Resolve selected billing cycle offset from query string (0 = current cycle).
// Cycle offset requires nonce when explicitly navigating; default to 0 for initial menu load.
$selected_cycle_offset = 0;
if ( isset( $_GET['cycle_offset'], $_GET['_wpnonce'] )
	&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'sitestaffr_usage_nav' ) ) {
	$selected_cycle_offset = absint( wp_unslash( $_GET['cycle_offset'] ) );
}

// Base cycle bounds come from the shared cycle definition — the same one the
// shareable usage report reads, so the two can never disagree.
$sitestaffr_base_cycle = SiteStaffr_Usage_Cycle::get_base_window();
$base_period_start_ts  = $sitestaffr_base_cycle['start_ts'];

// Determine available historical cycle offsets from persisted non-test conversations.
$cycle_activity_rows = $sitestaffr_admin_view_query_service->get_cycle_activity_rows( current_time( 'mysql' ) );
$available_cycle_offsets = array( 0 => 0 );

// Prefer true billing cycle windows from snapshot table when available.
if ( $sitestaffr_admin_view_query_service->billing_snapshot_table_exists() ) {
	$snapshot_cycle_rows = $sitestaffr_admin_view_query_service->get_billing_snapshot_cycle_period_starts( 60 );
	foreach ( $snapshot_cycle_rows as $snapshot_cycle_row ) {
		$period_start_raw = isset( $snapshot_cycle_row->period_start ) ? $snapshot_cycle_row->period_start : '';
		$period_start_ts = ! empty( $period_start_raw ) ? strtotime( $period_start_raw ) : false;
		if ( false === $period_start_ts ) {
			continue;
		}
		$offset = ( (int) gmdate( 'Y', $base_period_start_ts ) - (int) gmdate( 'Y', $period_start_ts ) ) * 12;
		$offset += (int) gmdate( 'n', $base_period_start_ts ) - (int) gmdate( 'n', $period_start_ts );
		if ( $offset < 0 ) {
			$offset = 0;
		}
		$available_cycle_offsets[ $offset ] = $offset;
	}
}

if ( ! empty( $cycle_activity_rows ) ) {
	foreach ( $cycle_activity_rows as $cycle_activity_row ) {
		$first_call_raw = isset( $cycle_activity_row->first_call_at ) ? $cycle_activity_row->first_call_at : '';
		$first_call_ts = ! empty( $first_call_raw ) ? strtotime( $first_call_raw ) : false;
		if ( false === $first_call_ts ) {
			continue;
		}

		$offset = ( (int) gmdate( 'Y', $base_period_start_ts ) - (int) gmdate( 'Y', $first_call_ts ) ) * 12;
		$offset += (int) gmdate( 'n', $base_period_start_ts ) - (int) gmdate( 'n', $first_call_ts );
		if ( $offset < 0 ) {
			$offset = 0;
		}

		$candidate_start = strtotime( '-' . $offset . ' month', $base_period_start_ts );
		if ( false !== $candidate_start && $candidate_start > $first_call_ts ) {
			$offset++;
		}

		$available_cycle_offsets[ $offset ] = $offset;
	}
}
ksort( $available_cycle_offsets );
$available_cycle_offsets = array_values( $available_cycle_offsets );

if ( ! in_array( $selected_cycle_offset, $available_cycle_offsets, true ) ) {
	$selected_cycle_offset = 0;
}
$is_historical_cycle = ( $selected_cycle_offset > 0 );

// Shift into the selected historical cycle window (shared definition).
$sitestaffr_cycle        = SiteStaffr_Usage_Cycle::get_window( $selected_cycle_offset );
$selected_cycle_start_ts = $sitestaffr_cycle['start_ts'];
$cycle_end_ts            = $sitestaffr_cycle['end_ts'];
$period_start_dt         = $sitestaffr_cycle['start_dt'];
$period_end_dt           = $sitestaffr_cycle['query_end_dt'];

// Resolve historical cycle snapshot (if available) for that cycle's plan and add-ons.
$historical_cycle_snapshot = array();
if ( $is_historical_cycle ) {
	$historical_cycle_snapshot = $sitestaffr_admin_view_query_service->get_billing_cycle_snapshot(
		$period_start_dt,
		gmdate( 'Y-m-d H:i:s', $cycle_end_ts )
	);
}
$cycle_capacity_minutes = null;
if ( $is_historical_cycle && ! empty( $historical_cycle_snapshot ) ) {
	$snapshot_plan_key = isset( $historical_cycle_snapshot['plan_name'] ) ? sanitize_key( $historical_cycle_snapshot['plan_name'] ) : $plan_key;
	$snapshot_quota    = isset( $plan_quotas[ $snapshot_plan_key ] ) ? (int) $plan_quotas[ $snapshot_plan_key ] : $included_quota_minutes;
	$snapshot_addon    = isset( $historical_cycle_snapshot['addon_minutes_remaining'] ) ? max( 0, (int) $historical_cycle_snapshot['addon_minutes_remaining'] ) : 0;
}

// Get usage statistics for the selected period (datetime-precise).
$usage_stats    = $usage_manager->get_usage_stats( $period_start_dt, $period_end_dt );
$total_used     = $usage_stats['included_used'] + $usage_stats['purchased_used'];
$billable_calls = isset( $usage_stats['billable_calls'] ) ? (int) $usage_stats['billable_calls'] : 0;
$period_counts  = $sitestaffr_admin_view_query_service->get_dashboard_period_counts( $period_start_dt, $period_end_dt );
$total_conversations_count = isset( $period_counts['total_calls'] ) ? (int) $period_counts['total_calls'] : (int) $usage_stats['total_calls'];
$filtered_calls = max( 0, $total_conversations_count - $billable_calls );
$voice_calls    = isset( $period_counts['voice_calls'] ) ? (int) $period_counts['voice_calls'] : 0;
$text_calls     = isset( $period_counts['text_calls'] ) ? (int) $period_counts['text_calls'] : 0;

if ( $is_historical_cycle && ! empty( $historical_cycle_snapshot ) ) {
	$cycle_capacity_minutes = max( 0, $snapshot_quota + (int) $usage_stats['purchased_used'] + $snapshot_addon );
}

// Leads captured this cycle — the outcome metric.
$cycle_leads_count = class_exists( 'SiteStaffr_Leads' )
	? SiteStaffr_Leads::get_lead_count_between( $period_start_dt, $period_end_dt )
	: 0;

// All dates display in Eastern Time (site-wide convention).
$usage_display_tz = new DateTimeZone( 'America/New_York' );
$usage_now_ts     = time();

// The day the plan's minutes come back, or the trial ends.
$next_billing_raw = isset( $billing_cache['subscription_current_period_end'] ) ? $billing_cache['subscription_current_period_end'] : $subscription['next_billing_date'];
$next_billing_ts  = ! empty( $next_billing_raw ) ? strtotime( $next_billing_raw ) : false;
if ( ( $usage_is_trial || $usage_trial_ended ) && ! empty( $billing_cache['trial_expires_at'] ) ) {
	$trial_ts = strtotime( $billing_cache['trial_expires_at'] );
	if ( $trial_ts ) {
		$next_billing_ts = $trial_ts;
	}
}
$usage_reset_ts    = ( $next_billing_ts && $next_billing_ts > $usage_now_ts ) ? (int) $next_billing_ts : 0;
$usage_reset_label = $usage_reset_ts ? wp_date( 'F j', $usage_reset_ts, $usage_display_tz ) : '';
// A comped site renews nothing: its synthesized date is a promise nothing keeps (#284).
if ( $usage_is_exempt || $usage_is_canceled || $usage_trial_ended ) {
	$usage_reset_ts    = 0;
	$usage_reset_label = '';
}

/*
 * Pace (current cycle only). At the rate minutes went so far this cycle, when do they run
 * out, and is that before the reset? The pace runs to the reset, or the trial's end.
 */
$usage_pace_end_ts = $usage_reset_ts ? $usage_reset_ts : (int) $cycle_end_ts;
$usage_pace        = SiteStaffr_Usage_Keep_Voice::pace(
	array(
		'used'     => (int) $total_used,
		'left'     => (int) $total,
		'start_ts' => (int) $selected_cycle_start_ts,
		'end_ts'   => (int) $usage_pace_end_ts,
		'now_ts'   => $usage_now_ts,
	)
);
$usage_metered = ! $is_historical_cycle && ! $usage_is_exempt && ! $usage_is_free;
if ( ! $usage_metered || ! $usage_reset_ts ) {
	$usage_pace['short'] = false;
}

// The minutes block's state, as on the Dashboard: amber when they won't last, the one warning when used up.
$usage_minutes_state = SiteStaffr_Usage_Keep_Voice::minutes_state(
	array(
		'left'        => (int) $total,
		'pace'        => $usage_pace,
		'metered'     => $usage_metered,
		'payment_due' => $usage_payment_due,
	)
);

// "Keep voice answering": only on an active paid plan that is running short or used up.
$usage_offer = SiteStaffr_Usage_Keep_Voice::offer(
	array(
		'status'     => $usage_is_free ? 'free' : $status_key,
		'plan_key'   => $plan_key,
		'is_free'    => $usage_is_free,
		'is_exempt'  => $usage_is_exempt,
		'is_current' => ! $is_historical_cycle && $usage_reset_ts > 0,
		'left'       => (int) $total,
		'pace'       => $usage_pace,
		'plans'      => $usage_plans,
	)
);
$usage_runs_out_label = ! empty( $usage_pace['runs_out_ts'] ) ? wp_date( 'F j', (int) $usage_pace['runs_out_ts'], $usage_display_tz ) : '';

/*
 * Moving up starts a new subscription today (the middleware's checkout cancels the old one
 * once the new one is paid), so the renewal date moves to today's date next month. The
 * preview used to print the old period's end beside it as "Next renewal", two dates for one
 * renewal (#480).
 */
$usage_move_renews_ts    = SiteStaffr_Usage_Keep_Voice::next_month_same_day( $usage_now_ts, $usage_display_tz );
$usage_move_renews_label = wp_date( 'F j', $usage_move_renews_ts, $usage_display_tz );
$usage_move_day_label    = wp_date( 'jS', $usage_now_ts, $usage_display_tz );
$usage_credit_range      = '';
if ( $usage_reset_ts ) {
	$usage_credit_range = sprintf(
		/* translators: 1: today, like "Oct 20". 2: the last day of the current cycle, like "Oct 31". */
		__( '%1$s to %2$s', 'sitestaffr' ),
		wp_date( 'M j', $usage_now_ts, $usage_display_tz ),
		wp_date( 'M j', $usage_reset_ts - DAY_IN_SECONDS, $usage_display_tz )
	);
}

// The cycle as the page names it: "October 2026", or "October 20 to November 19".
$usage_cycle_last_ts = ( $cycle_end_ts - $selected_cycle_start_ts > DAY_IN_SECONDS ) ? $cycle_end_ts - DAY_IN_SECONDS : $cycle_end_ts;
$usage_same_month    = wp_date( 'Y-m', $selected_cycle_start_ts, $usage_display_tz ) === wp_date( 'Y-m', $usage_cycle_last_ts, $usage_display_tz );
$usage_cycle_name    = ( $usage_same_month && '1' === wp_date( 'j', $selected_cycle_start_ts, $usage_display_tz ) )
	? wp_date( 'F Y', $selected_cycle_start_ts, $usage_display_tz )
	: sprintf(
		/* translators: 1: first day of the cycle, 2: last day, like "Oct 20" and "Nov 19". */
		__( '%1$s to %2$s', 'sitestaffr' ),
		wp_date( 'M j', $selected_cycle_start_ts, $usage_display_tz ),
		wp_date( 'M j', $usage_cycle_last_ts, $usage_display_tz )
	);
$usage_cycle_range = $usage_same_month
	? sprintf(
		/* translators: 1: first day of the cycle, like "October 1". 2: the day of the month it ends, like "31". */
		__( '%1$s to %2$s', 'sitestaffr' ),
		wp_date( 'F j', $selected_cycle_start_ts, $usage_display_tz ),
		wp_date( 'j', $usage_cycle_last_ts, $usage_display_tz )
	)
	: sprintf(
		/* translators: 1: first day of the cycle, 2: last day, like "October 20" and "November 19". */
		__( '%1$s to %2$s', 'sitestaffr' ),
		wp_date( 'F j', $selected_cycle_start_ts, $usage_display_tz ),
		wp_date( 'F j', $usage_cycle_last_ts, $usage_display_tz )
	);

// Cycle arrows: older and newer cycles the site has activity in.
$selected_cycle_index = array_search( $selected_cycle_offset, $available_cycle_offsets, true );
if ( false === $selected_cycle_index ) {
	$selected_cycle_index = 0;
}
$usage_cycle_url = static function ( $offset ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				'page'         => 'sitestaffr-usage',
				'cycle_offset' => $offset,
			),
			admin_url( 'admin.php' )
		),
		'sitestaffr_usage_nav'
	);
};
$older_cycle_url = ( $selected_cycle_index < count( $available_cycle_offsets ) - 1 ) ? $usage_cycle_url( $available_cycle_offsets[ $selected_cycle_index + 1 ] ) : '';
$newer_cycle_url = ( $selected_cycle_index > 0 ) ? $usage_cycle_url( $available_cycle_offsets[ $selected_cycle_index - 1 ] ) : '';

// "Will your voice minutes last?": the running total day by day, then the pace to the reset.
$usage_daily_map = array();
foreach ( (array) $sitestaffr_admin_view_query_service->get_daily_minutes_rows( $period_start_dt, $period_end_dt ) as $daily_row ) {
	$usage_daily_map[ (string) $daily_row->day_key ] = (int) $daily_row->total;
}
$usage_daily  = array();
$chart_cursor = strtotime( gmdate( 'Y-m-d', strtotime( $period_start_dt ) ) );
$chart_last   = strtotime( gmdate( 'Y-m-d', strtotime( $period_end_dt ) ) );
while ( false !== $chart_cursor && false !== $chart_last && $chart_cursor <= $chart_last ) {
	$cursor_key    = gmdate( 'Y-m-d', $chart_cursor );
	$usage_daily[] = isset( $usage_daily_map[ $cursor_key ] ) ? $usage_daily_map[ $cursor_key ] : 0;
	$chart_cursor  = strtotime( '+1 day', $chart_cursor );
}
$usage_running = SiteStaffr_Usage_Keep_Voice::cumulative( $usage_daily );
$usage_used_by_day = ! empty( $usage_running ) ? (int) end( $usage_running ) : 0;

$chart_days     = max( 1, (int) round( ( $cycle_end_ts - $selected_cycle_start_ts ) / DAY_IN_SECONDS ) );
$chart_now_i    = max( 0, count( $usage_running ) - 1 );
$chart_show_pace = $usage_metered && $usage_pace['has_pace'] && $usage_reset_ts;
$chart_capacity = $usage_metered ? (int) $voice_cycle_minutes : $cycle_capacity_minutes;
if ( $usage_is_exempt ) {
	$chart_capacity = null;
}
$chart_capacity_label = '';
if ( null !== $chart_capacity && $chart_capacity > 0 ) {
	if ( $usage_is_trial ) {
		/* translators: %s: voice minutes in the trial. */
		$chart_capacity_label = sprintf( __( '%s in the trial', 'sitestaffr' ), number_format_i18n( $chart_capacity ) );
	} elseif ( $usage_metered && (int) $purchased > 0 ) {
		$chart_capacity_label = sprintf(
			/* translators: 1: voice minutes this cycle, 2: from the plan, 3: add-on minutes. */
			__( '%1$s this cycle: %2$s from your plan + %3$s add-on', 'sitestaffr' ),
			number_format_i18n( $chart_capacity ),
			number_format_i18n( $chart_capacity - (int) $purchased ),
			number_format_i18n( (int) $purchased )
		);
	} else {
		/* translators: %s: voice minutes the cycle holds. */
		$chart_capacity_label = sprintf( __( '%s this cycle', 'sitestaffr' ), number_format_i18n( $chart_capacity ) );
	}
}
$chart_reset_label = '';
if ( $usage_reset_ts ) {
	$chart_reset_label = $usage_is_trial
		/* translators: %s: day the trial ends, like "Oct 31". */
		? sprintf( __( 'Trial ends %s', 'sitestaffr' ), wp_date( 'M j', $usage_reset_ts, $usage_display_tz ) )
		/* translators: %s: day the minutes reset, like "Nov 1". */
		: sprintf( __( 'Resets %s', 'sitestaffr' ), wp_date( 'M j', $usage_reset_ts, $usage_display_tz ) );
} else {
	$chart_reset_label = wp_date( 'M j', $usage_cycle_last_ts, $usage_display_tz );
}
$chart_x_labels_lg = array( array( 0, wp_date( 'M j', $selected_cycle_start_ts, $usage_display_tz ), false ) );
foreach ( array( 7, 14, 21 ) as $chart_tick_day ) {
	if ( $chart_tick_day < $chart_days - 3 && abs( $chart_tick_day - $chart_now_i ) > 3 ) {
		$chart_x_labels_lg[] = array( $chart_tick_day, wp_date( 'M j', $selected_cycle_start_ts + $chart_tick_day * DAY_IN_SECONDS, $usage_display_tz ), false );
	}
}
$chart_x_labels_sm = array( $chart_x_labels_lg[0] );
if ( ! $is_historical_cycle && $chart_now_i > 2 && $chart_now_i < $chart_days - 3 ) {
	$chart_x_labels_lg[] = array( $chart_now_i, __( 'Today', 'sitestaffr' ), true );
	$chart_x_labels_sm[] = array( $chart_now_i, __( 'Today', 'sitestaffr' ), true );
}
$chart_x_labels_lg[] = array( $chart_days, $chart_reset_label, false );
$chart_x_labels_sm[] = array( $chart_days, $chart_reset_label, false );

$chart_runout_x = null;
if ( 'short' === $usage_minutes_state && ! empty( $usage_pace['runs_out_ts'] ) ) {
	$chart_runout_x = $chart_now_i + ( (int) $usage_pace['runs_out_ts'] - $usage_now_ts ) / DAY_IN_SECONDS;
}
$chart_in = array(
	'used'           => $usage_running,
	'days'           => $chart_days,
	'pace_end'       => $chart_show_pace ? $usage_used_by_day + $usage_pace['need'] : null,
	'runout_x'       => $chart_runout_x,
	'short'          => 'ok' !== $usage_minutes_state,
	'capacity'       => $chart_capacity,
	'capacity_label' => $chart_capacity_label,
	/* translators: %s: voice minutes used so far this cycle. */
	'now_label'      => sprintf( $is_historical_cycle ? __( '%s used', 'sitestaffr' ) : __( '%s used today', 'sitestaffr' ), number_format_i18n( $usage_used_by_day ) ),
	'runout_label'   => '' !== $usage_runs_out_label
		/* translators: %s: day the voice minutes run out at this pace, like "Oct 29". */
		? array( __( 'Runs out', 'sitestaffr' ), sprintf( __( 'around %s', 'sitestaffr' ), wp_date( 'M j', (int) $usage_pace['runs_out_ts'], $usage_display_tz ) ) )
		: array(),
	'aria'           => sprintf(
		/* translators: 1: voice minutes used so far, 2: voice minutes the cycle holds. */
		__( '%1$s voice minutes used so far this cycle, of %2$s', 'sitestaffr' ),
		number_format_i18n( $usage_used_by_day ),
		null !== $chart_capacity ? number_format_i18n( (int) $chart_capacity ) : '-'
	),
);

// What used the minutes, and the longest voice conversations.
$usage_breakdown = $sitestaffr_admin_view_query_service->get_voice_minutes_breakdown( $period_start_dt, $period_end_dt, 5 );
$usage_breakdown_total = (int) $usage_breakdown['widget'] + (int) $usage_breakdown['button'];
$usage_longest   = $sitestaffr_admin_view_query_service->get_longest_voice_calls( $period_start_dt, $period_end_dt, 5 );

// "About $1.41 per lead on your $69 plan": what they pay a month over the leads, for a paid plan
// only. A cycle is a month, so a yearly plan counts as a twelfth of its price, and says so.
$usage_cost_per_lead = '';
if ( ! $is_historical_cycle && $usage_price['cents'] > 0 && $cycle_leads_count > 0 && ! $usage_is_trial && ! $usage_is_canceled && ! $usage_trial_ended ) {
	$usage_cost_per_lead = '$' . number_format( $usage_price['per_month'] / $cycle_leads_count, 2 );
}

// A Free or comped site that never subscribed has no billing portal to open.
$show_manage_subscription = ! ( ( $usage_is_free || $usage_is_exempt ) && empty( $billing_cache['subscription_current_period_end'] ) );

// Plans a trial, Free, canceled or ended-trial site can start: never a smaller one than today's.
$usage_choose_plans = array();
if ( $usage_is_trial || $usage_is_free || $usage_is_canceled || $usage_trial_ended ) {
	$usage_choose_plans = $usage_plans;
}
// The trial panel names the smallest plan that holds a month at this pace.
$usage_trial_fit = null;
if ( $usage_is_trial && $usage_pace['has_pace'] ) {
	foreach ( $usage_plans as $fit_key => $fit_plan ) {
		if ( (int) $fit_plan['minutes'] >= (int) $usage_pace['month'] ) {
			$usage_trial_fit = $fit_plan;
			break;
		}
	}
}

$billing_success_messages = array(
	'checkout_success'   => __( 'Checkout completed. Billing state will sync automatically in a few moments.', 'sitestaffr' ),
	'checkout_canceled'  => __( 'Checkout was canceled. No changes were made.', 'sitestaffr' ),
	'portal_return'      => __( 'Returned from customer portal.', 'sitestaffr' ),
	'downgrade_canceled' => __( 'Scheduled downgrade canceled. Your current plan will continue.', 'sitestaffr' ),
);

$billing_error_messages = array(
	'missing_account'        => __( 'Billing account ID is missing. Re-run site registration before using billing actions.', 'sitestaffr' ),
	'invalid_request'        => __( 'Invalid billing request.', 'sitestaffr' ),
	'invalid_plan'           => __( 'Invalid plan selected.', 'sitestaffr' ),
	'invalid_addon'          => __( 'Invalid add-on selected.', 'sitestaffr' ),
	'request_failed'         => __( 'Could not reach billing service. Please try again.', 'sitestaffr' ),
	'invalid_response'       => __( 'Billing service returned an unexpected response. Please try again.', 'sitestaffr' ),
	'missing_middleware_url' => __( 'Billing configuration is incomplete (missing middleware URL).', 'sitestaffr' ),
	'missing_api_secret'     => __( 'Billing configuration is incomplete (missing API secret).', 'sitestaffr' ),
	'invalid_redirect_host'  => __( 'Billing service returned an untrusted redirect URL.', 'sitestaffr' ),
);

// Shareable analytics report (print-ready standalone page, leads-page model).
$usage_report_url = class_exists( 'SiteStaffr_Usage_Report' ) ? SiteStaffr_Usage_Report::get_page_url() : '';

// Line icons, as in the approved mockup.
$usage_svg_kses = array(
	'svg'    => array( 'class' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true ),
	'rect'   => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true ),
	'path'   => array( 'd' => true ),
	'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ),
);
$usage_icons = array(
	'prev'  => '<path d="m15 18-6-6 6-6"/>',
	'next'  => '<path d="m9 18 6-6-6-6"/>',
	'card'  => '<rect x="1" y="4" width="22" height="16" rx="2"/><path d="M1 10h22"/>',
	'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
	'check' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/>',
	'chat'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
	'print' => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
	'link'  => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
	'mic'   => '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1M12 18v4M8 22h8"/>',
	'alert' => '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0zM12 9v4M12 17h.01"/>',
);
$usage_icon = static function ( $name, $class = 'sitestaffr-ub-i' ) use ( $usage_icons, $usage_svg_kses ) {
	return wp_kses( '<svg class="' . $class . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $usage_icons[ $name ] . '</svg>', $usage_svg_kses );
};
$usage_n = static function ( $n ) {
	return number_format_i18n( (int) $n );
};

// The page's own minutes block is the one warning: no balance banner above it.
$sitestaffr_suppress_low_balance_alert = true;
// The buy window's opening line and how far the packs get you, on this page only.
if ( $usage_metered ) {
	$sitestaffr_buy_modal_pace_line = '' !== $usage_runs_out_label && 'short' === $usage_minutes_state
		? sprintf(
			/* translators: 1: voice minutes left, 2: the day they run out at this pace, like "October 29". */
			__( 'You have %1$s voice minutes left. At this pace they run out around %2$s.', 'sitestaffr' ),
			$usage_n( $total ),
			$usage_runs_out_label
		)
		/* translators: %s: voice minutes left. */
		: sprintf( __( 'You have %s voice minutes left.', 'sitestaffr' ), $usage_n( $total ) );
	$sitestaffr_buy_modal_shortfall = ( $usage_pace['has_pace'] && $usage_reset_ts ) ? (int) $usage_pace['shortfall'] : null;
}
?>

<div class="wrap sitestaffr-wrap sitestaffr-usage-dashboard" data-cycle-offset="<?php echo esc_attr( $selected_cycle_offset ); ?>">
	<?php
	// The page draws its own title row, as the Dashboard does.
	$sitestaffr_page_title = '';
	include SITESTAFFR_PLUGIN_DIR . 'admin/partials/sitestaffr-header.php';
	?>

	<?php if ( ! empty( $billing_message ) && isset( $billing_success_messages[ $billing_message ] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php echo esc_html( $billing_success_messages[ $billing_message ] ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $billing_error ) ) : ?>
		<div class="notice notice-error is-dismissible">
			<p>
				<?php
				$error_text = isset( $billing_error_messages[ $billing_error ] ) ? $billing_error_messages[ $billing_error ] : __( 'Billing action failed.', 'sitestaffr' );
				echo esc_html( $error_text );
				if ( ! empty( $billing_code ) ) {
					// translators: %s: the error code.
					echo ' ' . esc_html( sprintf( __( '(Error: %s)', 'sitestaffr' ), $billing_code ) );
				}
				?>
			</p>
		</div>
	<?php endif; ?>

	<div class="sitestaffr-ub">
		<div class="sitestaffr-rc-titlerow">
			<div>
				<h1 class="sitestaffr-rc-title"><?php esc_html_e( 'Usage & Billing', 'sitestaffr' ); ?></h1>
				<p class="sitestaffr-rc-subline">
					<?php
					if ( $usage_is_free ) {
						$usage_subline_plan = __( 'Free plan', 'sitestaffr' );
					} elseif ( $usage_is_trial || $usage_trial_ended ) {
						$usage_subline_plan = __( 'Free trial', 'sitestaffr' );
					} elseif ( null === $usage_plan ) {
						$usage_subline_plan = $usage_plan_name;
					} else {
						/* translators: %s: plan name, like "Business". */
						$usage_subline_plan = sprintf( __( '%s plan', 'sitestaffr' ), $usage_plan_name );
					}
					echo esc_html(
						sprintf(
							/* translators: 1: plan, like "Business plan". 2: the cycle, like "October 1 to 31". */
							__( '%1$s · %2$s · times in Eastern (ET)', 'sitestaffr' ),
							$usage_subline_plan,
							$usage_cycle_range
						)
					);
					?>
				</p>
			</div>
			<div class="sitestaffr-ub-tools">
				<span class="sitestaffr-ub-cycle">
					<?php if ( '' !== $older_cycle_url ) : ?>
						<a class="sitestaffr-cycle-nav-btn" href="<?php echo esc_url( $older_cycle_url ); ?>" aria-label="<?php esc_attr_e( 'Previous cycle', 'sitestaffr' ); ?>"><?php echo $usage_icon( 'prev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses above. ?></a>
					<?php else : ?>
						<a class="is-off" aria-hidden="true"><?php echo $usage_icon( 'prev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<?php endif; ?>
					<span><?php echo esc_html( $usage_cycle_name ); ?></span>
					<?php if ( '' !== $newer_cycle_url ) : ?>
						<a class="sitestaffr-cycle-nav-btn" href="<?php echo esc_url( $newer_cycle_url ); ?>" aria-label="<?php esc_attr_e( 'Next cycle', 'sitestaffr' ); ?>"><?php echo $usage_icon( 'next' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<?php else : ?>
						<a class="is-off" aria-hidden="true"><?php echo $usage_icon( 'next' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<?php endif; ?>
				</span>
				<?php if ( '' !== $usage_report_url ) : ?>
					<button type="button" class="sitestaffr-ub-ghost sitestaffr-print-page" data-print-url="<?php echo esc_attr( add_query_arg( 'cycle', max( 0, $selected_cycle_offset ), $usage_report_url ) ); ?>">
						<?php echo $usage_icon( 'print' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="sitestaffr-ub-lg"><?php esc_html_e( 'Print or share', 'sitestaffr' ); ?></span><span class="sitestaffr-ub-sm"><?php esc_html_e( 'Report', 'sitestaffr' ); ?></span>
					</button>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( $usage_payment_due ) : ?>
			<?php // The payment problem leads. The middleware answers for a short grace period while past due, then pauses. ?>
			<div class="sitestaffr-ub-banner" role="status">
				<?php echo $usage_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span>
					<?php
					if ( 'unpaid' === $status_key ) {
						esc_html_e( 'Your last payment did not go through, so your agent is paused and visitors see your contact form. Update your card to turn it back on.', 'sitestaffr' );
					} else {
						esc_html_e( 'Your last payment did not go through. Your agent keeps answering for a short grace period, then pauses and visitors see your contact form. Update your card to keep it on.', 'sitestaffr' );
					}
					?>
				</span>
				<?php if ( $show_manage_subscription ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank">
					<input type="hidden" name="action" value="sitestaffr_billing_portal">
					<?php wp_nonce_field( 'sitestaffr_billing_portal' ); ?>
					<button type="submit" class="sitestaffr-ub-btn sitestaffr-ub-btn--warn"><?php esc_html_e( 'Update payment', 'sitestaffr' ); ?></button>
				</form>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="sitestaffr-ub-top"<?php echo null === $usage_offer ? ' id="purchase-minutes"' : ''; ?>>
			<section class="sitestaffr-rc-panel sitestaffr-ub-plan">
				<h3><?php esc_html_e( 'Your plan', 'sitestaffr' ); ?> <span class="sitestaffr-ub-pill<?php echo 'ok' === $usage_status_tone ? '' : esc_attr( ' is-' . $usage_status_tone ); ?>"><?php echo esc_html( $usage_status_label ); ?></span></h3>
				<?php if ( $usage_is_exempt ) : ?>
					<b class="sitestaffr-ub-big"><?php echo esc_html( $usage_plan_name ); ?></b><span class="sitestaffr-ub-muted"><?php esc_html_e( 'Provided by SiteStaffr', 'sitestaffr' ); ?></span>
					<ul class="sitestaffr-ub-facts">
						<li><?php esc_html_e( 'Nothing to pay', 'sitestaffr' ); ?></li>
						<li><?php esc_html_e( 'Voice and text chat on every page', 'sitestaffr' ); ?></li>
					</ul>
					<p class="sitestaffr-ub-note"><?php echo $usage_icon( 'chat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php esc_html_e( 'Questions about this account:', 'sitestaffr' ); ?> <a class="sitestaffr-ub-link" href="<?php echo esc_url( 'mailto:support@sitestaffr.com' ); ?>"><?php esc_html_e( 'contact support', 'sitestaffr' ); ?></a></span></p>
				<?php elseif ( $usage_is_free ) : ?>
					<?php $usage_free_at_cap = null !== $usage_free_usage && $usage_free_usage['limit'] > 0 && $usage_free_usage['used'] >= $usage_free_usage['limit']; ?>
					<b class="sitestaffr-ub-big"><?php echo esc_html( $usage_plan_name ); ?></b>
					<ul class="sitestaffr-ub-facts">
						<?php if ( null !== $usage_free_usage ) : ?>
							<?php /* translators: %s: conversations a month on the Free plan. */ ?>
							<li><?php echo esc_html( sprintf( __( 'Text chat, up to %s AI conversations a month', 'sitestaffr' ), $usage_n( $usage_free_usage['limit'] ) ) ); ?></li>
							<?php /* translators: 1: conversations used this month, 2: monthly limit. */ ?>
							<li><b><?php echo esc_html( sprintf( __( '%1$s of %2$s conversations this month', 'sitestaffr' ), $usage_n( $usage_free_usage['used'] ), $usage_n( $usage_free_usage['limit'] ) ) ); ?></b></li>
							<?php if ( $usage_free_at_cap && $usage_free_usage['denied'] > 0 ) : ?>
								<?php /* translators: %s: visitors shown the contact form this month. */ ?>
								<li><?php echo esc_html( sprintf( _n( '%s visitor saw your contact form instead', '%s visitors saw your contact form instead', (int) $usage_free_usage['denied'], 'sitestaffr' ), $usage_n( $usage_free_usage['denied'] ) ) ); ?></li>
							<?php endif; ?>
							<?php if ( null !== $usage_free_usage['resets_ts'] ) : ?>
								<?php /* translators: %s: day the Free month resets, like "November 1". */ ?>
								<li><?php echo esc_html( sprintf( __( 'Resets %s', 'sitestaffr' ), SiteStaffr_Free_Plan::format_date( $usage_free_usage['resets_ts'] ) ) ); ?></li>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( ! $usage_free_at_cap ) : ?>
							<li><?php esc_html_e( 'Voice, the Blog Agent and AI Visibility come with a paid plan', 'sitestaffr' ); ?></li>
						<?php endif; ?>
					</ul>
					<p class="sitestaffr-ub-note"><?php echo $usage_icon( $usage_free_at_cap ? 'clock' : 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><button type="button" class="sitestaffr-rc-linkbtn" data-open-plan-chooser><?php echo esc_html( $usage_free_at_cap ? __( 'Restore full access', 'sitestaffr' ) : __( 'Compare paid plans', 'sitestaffr' ) ); ?></button></span></p>
				<?php elseif ( $usage_is_trial ) : ?>
					<b class="sitestaffr-ub-big"><?php echo esc_html( $usage_plan_name ); ?></b>
					<?php if ( '' !== $usage_reset_label ) : ?>
						<?php /* translators: %s: day the trial ends, like "October 31". */ ?>
						<span class="sitestaffr-ub-muted"><?php echo esc_html( sprintf( __( 'Ends %s', 'sitestaffr' ), $usage_reset_label ) ); ?></span>
					<?php endif; ?>
					<ul class="sitestaffr-ub-facts">
						<?php /* translators: %s: voice minutes in the trial. */ ?>
						<li><?php echo esc_html( sprintf( __( '%s voice minutes in the trial', 'sitestaffr' ), $usage_n( $included_quota_minutes ) ) ); ?></li>
						<?php if ( $usage_pace['has_pace'] ) : ?>
							<?php /* translators: %s: voice minutes a month at the current pace. */ ?>
							<li><?php echo esc_html( sprintf( __( 'At your pace a month would use about %s voice minutes', 'sitestaffr' ), $usage_n( SiteStaffr_Usage_Keep_Voice::about( $usage_pace['month'] ) ) ) ); ?></li>
							<?php if ( null !== $usage_trial_fit ) : ?>
								<li><b>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: plan, 2: its monthly price, 3: its voice minutes. */
										__( '%1$s ($%2$s, %3$s voice minutes) covers it', 'sitestaffr' ),
										$usage_trial_fit['label'],
										$usage_trial_fit['price'],
										$usage_n( $usage_trial_fit['minutes'] )
									)
								);
								?>
								</b></li>
							<?php endif; ?>
						<?php endif; ?>
					</ul>
					<?php /* translators: %s: day the trial ends, like "October 31". */ ?>
					<p class="sitestaffr-ub-note"><?php echo $usage_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><button type="button" class="sitestaffr-rc-linkbtn" data-open-plan-chooser><?php echo esc_html( '' !== $usage_reset_label ? sprintf( __( 'Choose a plan before %s to keep voice on', 'sitestaffr' ), $usage_reset_label ) : __( 'Choose a plan to keep voice on', 'sitestaffr' ) ); ?></button></span></p>
				<?php elseif ( $usage_trial_ended ) : ?>
					<b class="sitestaffr-ub-big"><?php echo esc_html( $usage_plan_name ); ?></b>
					<ul class="sitestaffr-ub-facts">
						<li><?php esc_html_e( 'The trial has ended, so voice is off', 'sitestaffr' ); ?></li>
					</ul>
					<p class="sitestaffr-ub-note"><?php echo $usage_icon( 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><button type="button" class="sitestaffr-rc-linkbtn" data-open-plan-chooser><?php esc_html_e( 'Choose a plan', 'sitestaffr' ); ?></button></span></p>
				<?php elseif ( $usage_is_canceled ) : ?>
					<b class="sitestaffr-ub-big"><?php echo esc_html( $usage_plan_name ); ?></b><span class="sitestaffr-ub-muted"><?php esc_html_e( 'Canceled', 'sitestaffr' ); ?></span>
					<ul class="sitestaffr-ub-facts">
						<li><?php esc_html_e( 'Nothing more will be charged', 'sitestaffr' ); ?></li>
						<?php if ( (int) $purchased > 0 ) : ?>
							<li><?php esc_html_e( 'Your agent keeps answering until the add-on minutes run out', 'sitestaffr' ); ?></li>
						<?php endif; ?>
						<li><?php esc_html_e( 'Then the Free plan: text chat, 50 conversations a month', 'sitestaffr' ); ?></li>
					</ul>
					<p class="sitestaffr-ub-note"><?php echo $usage_icon( 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><button type="button" class="sitestaffr-rc-linkbtn" data-open-plan-chooser><?php esc_html_e( 'Restart a plan', 'sitestaffr' ); ?></button></span></p>
				<?php else : ?>
					<b class="sitestaffr-ub-big"><?php echo esc_html( $usage_plan_name ); ?></b>
					<?php if ( $usage_price['cents'] > 0 ) : ?>
						<?php /* translators: %s: the price in dollars. */ ?>
						<span class="sitestaffr-ub-muted"><?php echo esc_html( sprintf( $usage_price_yearly ? __( '$%s a year', 'sitestaffr' ) : __( '$%s a month', 'sitestaffr' ), $usage_price['amount'] ) ); ?></span>
					<?php endif; ?>
					<ul class="sitestaffr-ub-facts">
						<?php if ( $usage_payment_due ) : ?>
							<?php if ( $usage_price['cents'] > 0 && ! empty( $billing_cache['subscription_current_period_start'] ) ) : ?>
								<li>
								<?php
								echo wp_kses(
									sprintf(
										/* translators: 1: the price in dollars, 2: the day it was due, like "October 1". */
										__( '$%1$s was due %2$s', 'sitestaffr' ),
										esc_html( $usage_price['amount'] ),
										'<b>' . esc_html( wp_date( 'F j', strtotime( $billing_cache['subscription_current_period_start'] ), $usage_display_tz ) ) . '</b>'
									),
									array( 'b' => array() )
								);
								?>
								</li>
							<?php endif; ?>
						<?php elseif ( $scheduled_downgrade_plan && isset( $usage_plans[ $scheduled_downgrade_plan ] ) ) : ?>
							<?php $usage_down = $usage_plans[ $scheduled_downgrade_plan ]; ?>
							<li><b>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: plan, 2: its price, 3: its voice minutes, 4: the day it starts, like "November 1". */
									__( 'Changes to %1$s ($%2$s, %3$s voice minutes) on %4$s', 'sitestaffr' ),
									$usage_down['label'],
									$usage_down['price'],
									$usage_n( $usage_down['minutes'] ),
									$usage_reset_label
								)
							);
							?>
							</b></li>
							<?php if ( $usage_pace['has_pace'] && (int) $usage_pace['month'] > (int) $usage_down['minutes'] ) : ?>
								<?php /* translators: 1: plan, 2: its voice minutes, 3: minutes a month at this pace. */ ?>
								<li><?php echo esc_html( sprintf( __( '%1$s has %2$s voice minutes a month; at this pace you use about %3$s', 'sitestaffr' ), $usage_down['label'], $usage_n( $usage_down['minutes'] ), $usage_n( SiteStaffr_Usage_Keep_Voice::about( $usage_pace['month'] ) ) ) ); ?></li>
							<?php endif; ?>
							<?php /* translators: %s: voice minutes a month on the current plan. */ ?>
							<li><?php echo esc_html( sprintf( __( '%s voice minutes until then', 'sitestaffr' ), $usage_n( $included_quota_minutes ) ) ); ?></li>
						<?php elseif ( '' !== $usage_reset_label ) : ?>
							<li>
							<?php
							echo wp_kses(
								$usage_price['cents'] > 0
									? sprintf(
										$usage_price_yearly
											/* translators: 1: renewal date, like "November 1". 2: the yearly price. */
											? __( 'Renews %1$s at %2$s a year', 'sitestaffr' )
											/* translators: 1: renewal date, like "November 1". 2: the monthly price. */
											: __( 'Renews %1$s at %2$s', 'sitestaffr' ),
										'<b>' . esc_html( $usage_reset_label ) . '</b>',
										'<b>$' . esc_html( $usage_price['amount'] ) . '</b>'
									)
									/* translators: %s: renewal date, like "November 1". */
									: sprintf( __( 'Renews %s', 'sitestaffr' ), '<b>' . esc_html( $usage_reset_label ) . '</b>' ),
								array( 'b' => array() )
							);
							?>
							</li>
						<?php endif; ?>
						<?php if ( ! $scheduled_downgrade_plan || $usage_payment_due ) : ?>
							<?php /* translators: %s: voice minutes a month. */ ?>
							<li><?php echo esc_html( sprintf( __( '%s voice minutes each month', 'sitestaffr' ), $usage_n( $included_quota_minutes ) ) ); ?></li>
							<li><?php esc_html_e( 'Text chat included, no per-conversation fees', 'sitestaffr' ); ?></li>
						<?php endif; ?>
					</ul>
					<?php if ( $scheduled_downgrade_plan && isset( $usage_plans[ $scheduled_downgrade_plan ] ) && ! $usage_payment_due ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sitestaffr-ub-note sitestaffr-ub-cancel-downgrade">
							<input type="hidden" name="action" value="sitestaffr_cancel_downgrade">
							<?php wp_nonce_field( 'sitestaffr_cancel_downgrade' ); ?>
							<?php echo $usage_icon( 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php /* translators: %s: the current plan, like "Business". */ ?>
							<span><button type="submit" class="sitestaffr-rc-linkbtn"><?php echo esc_html( sprintf( __( 'Keep %s', 'sitestaffr' ), $usage_plan_name ) ); ?></button></span>
						</form>
					<?php elseif ( $show_manage_subscription ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" class="sitestaffr-ub-note sitestaffr-billing-note-manage-form">
							<input type="hidden" name="action" value="sitestaffr_billing_portal">
							<?php wp_nonce_field( 'sitestaffr_billing_portal' ); ?>
							<?php echo $usage_icon( 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span><button type="submit" class="sitestaffr-rc-linkbtn sitestaffr-button-manage-subscription"><?php echo esc_html( $usage_payment_due ? __( 'Update payment in your billing portal', 'sitestaffr' ) : __( 'Manage billing and receipts', 'sitestaffr' ) ); ?></button></span>
						</form>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<?php if ( $usage_is_free ) : ?>
				<section class="sitestaffr-rc-panel sitestaffr-ub-mins">
					<h3><?php esc_html_e( 'This month', 'sitestaffr' ); ?></h3>
					<p class="sitestaffr-ub-cap"><?php esc_html_e( 'The Free plan counts conversations, not minutes.', 'sitestaffr' ); ?></p>
					<?php if ( null !== $usage_free_usage ) : ?>
					<div class="sitestaffr-rc-mins<?php echo $usage_free_at_cap ? ' is-out' : ''; ?>">
						<p class="sitestaffr-ub-plainmin">
							<?php /* translators: 1: conversations used this month, 2: monthly limit. */ ?>
							<b><?php echo esc_html( sprintf( __( '%1$s of %2$s', 'sitestaffr' ), $usage_n( $usage_free_usage['used'] ), $usage_n( $usage_free_usage['limit'] ) ) ); ?></b>
							<?php esc_html_e( 'AI conversations this month', 'sitestaffr' ); ?>
							<small>
							<?php
							if ( $usage_free_at_cap && null !== $usage_free_usage['resets_ts'] ) {
								/* translators: %s: day the Free month resets, like "November 1". */
								echo esc_html( sprintf( __( 'New visitors see your contact form until %s, and their details still reach you.', 'sitestaffr' ), SiteStaffr_Free_Plan::format_date( $usage_free_usage['resets_ts'] ) ) );
							} elseif ( null !== $usage_free_usage['resets_ts'] ) {
								/* translators: %s: day the Free month resets, like "November 1". */
								echo esc_html( sprintf( __( 'Free plan, text chat. Resets %s.', 'sitestaffr' ), SiteStaffr_Free_Plan::format_date( $usage_free_usage['resets_ts'] ) ) );
							} else {
								esc_html_e( 'Free plan, text chat.', 'sitestaffr' );
							}
							?>
							</small>
						</p>
					</div>
					<?php endif; ?>
				</section>
			<?php elseif ( $usage_is_exempt ) : ?>
				<section class="sitestaffr-rc-panel sitestaffr-ub-mins">
					<h3><?php esc_html_e( 'Voice minutes', 'sitestaffr' ); ?></h3>
					<p class="sitestaffr-ub-plainmin">
						<b><?php esc_html_e( 'Not counted', 'sitestaffr' ); ?></b>
						<?php esc_html_e( 'Voice minutes are not counted on this site', 'sitestaffr' ); ?>
						<?php /* translators: %s: voice minutes of conversations this cycle. */ ?>
						<small><?php echo esc_html( sprintf( __( '%s minutes of voice conversations this cycle, for your own records.', 'sitestaffr' ), $usage_n( $total_used ) ) ); ?></small>
					</p>
				</section>
			<?php elseif ( $is_historical_cycle ) : ?>
				<section class="sitestaffr-rc-panel sitestaffr-ub-mins">
					<h3><?php esc_html_e( 'Voice minutes', 'sitestaffr' ); ?></h3>
					<p class="sitestaffr-ub-cap"><?php esc_html_e( 'Only voice uses minutes. Text chat is never counted.', 'sitestaffr' ); ?></p>
					<p class="sitestaffr-ub-plainmin">
						<b><?php echo esc_html( $usage_n( $total_used ) ); ?></b>
						<?php
						echo esc_html(
							null !== $cycle_capacity_minutes && $cycle_capacity_minutes > 0
								/* translators: %s: voice minutes the cycle held. */
								? sprintf( __( 'voice minutes used of %s', 'sitestaffr' ), $usage_n( $cycle_capacity_minutes ) )
								: __( 'voice minutes used', 'sitestaffr' )
						);
						?>
						<?php /* translators: %s: the last day of the cycle, like "September 30". */ ?>
						<small><?php echo esc_html( sprintf( __( 'That cycle ended %s.', 'sitestaffr' ), wp_date( 'F j', $usage_cycle_last_ts, $usage_display_tz ) ) ); ?></small>
					</p>
				</section>
			<?php else : ?>
				<section class="sitestaffr-rc-panel sitestaffr-ub-mins">
					<h3><?php esc_html_e( 'Voice minutes', 'sitestaffr' ); ?></h3>
					<p class="sitestaffr-ub-cap"><?php esc_html_e( 'Only voice uses minutes. Text chat is never counted.', 'sitestaffr' ); ?></p>
					<?php $usage_arc = $voice_cycle_minutes > 0 ? round( SiteStaffr_Dashboard_Report::RING_LENGTH * (int) $total / $voice_cycle_minutes, 1 ) : 0; ?>
					<div class="sitestaffr-rc-mins<?php echo 'ok' === $usage_minutes_state ? '' : esc_attr( ' is-' . $usage_minutes_state ); ?>">
						<div class="sitestaffr-rc-meter">
							<?php /* translators: 1: voice minutes left, 2: voice minutes this cycle. */ ?>
							<div class="sitestaffr-rc-ring" role="img" aria-label="<?php echo esc_attr( sprintf( __( '%1$d of %2$d voice minutes left', 'sitestaffr' ), (int) $total, (int) $voice_cycle_minutes ) ); ?>">
								<svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
									<circle class="sitestaffr-rc-ring-track" cx="60" cy="60" r="52"/>
									<?php if ( $usage_arc > 0 ) : ?>
									<circle class="sitestaffr-rc-ring-arc" cx="60" cy="60" r="52" stroke-dasharray="<?php echo esc_attr( $usage_arc . ' ' . SiteStaffr_Dashboard_Report::RING_LENGTH ); ?>" transform="rotate(-90 60 60)"/>
									<?php endif; ?>
								</svg>
								<?php $usage_left_text = $usage_n( $total ); ?>
								<div class="sitestaffr-rc-ring-n<?php echo strlen( $usage_left_text ) > 3 ? ' is-long' : ''; ?>">
									<b><?php echo esc_html( $usage_left_text ); ?></b>
									<?php /* translators: %s: voice minutes this cycle, like "340". */ ?>
									<span><?php echo esc_html( sprintf( __( 'of %s left', 'sitestaffr' ), $usage_n( $voice_cycle_minutes ) ) ); ?></span>
								</div>
							</div>
							<ul class="sitestaffr-rc-split">
								<?php if ( 0 === (int) $included && 0 === (int) $purchased ) : ?>
									<li><?php esc_html_e( 'None left from your plan', 'sitestaffr' ); ?></li>
								<?php else : ?>
									<?php /* translators: %s: voice minutes left from the plan. */ ?>
									<li><?php echo esc_html( sprintf( __( '%s from your plan', 'sitestaffr' ), $usage_n( $included ) ) ); ?></li>
								<?php endif; ?>
								<?php if ( (int) $purchased > 0 ) : ?>
									<?php /* translators: %s: add-on voice minutes left. */ ?>
									<li><?php echo esc_html( sprintf( __( '%s add-on, never expire', 'sitestaffr' ), $usage_n( $purchased ) ) ); ?></li>
								<?php endif; ?>
								<?php if ( '' !== $usage_reset_label ) : ?>
									<li class="sitestaffr-rc-reset">
									<?php
									echo esc_html(
										$usage_is_trial
											/* translators: %s: day the trial ends, like "October 31". */
											? sprintf( __( 'Trial ends %s', 'sitestaffr' ), $usage_reset_label )
											/* translators: %s: day the plan's minutes reset, like "November 1". */
											: sprintf( __( 'Resets %s', 'sitestaffr' ), $usage_reset_label )
									);
									?>
									</li>
								<?php endif; ?>
							</ul>
						</div>
						<?php if ( $usage_payment_due ) : ?>
							<p class="sitestaffr-rc-pace"><?php echo $usage_icon( 'clock', 'sitestaffr-rc-i' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php esc_html_e( 'Your minutes are kept while the payment is sorted out', 'sitestaffr' ); ?></span></p>
						<?php elseif ( $usage_is_canceled ) : ?>
							<p class="sitestaffr-rc-pace"><?php echo $usage_icon( 'check', 'sitestaffr-rc-i' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php esc_html_e( 'Add-on minutes never expire', 'sitestaffr' ); ?></span></p>
						<?php elseif ( 'out' === $usage_minutes_state ) : ?>
							<p class="sitestaffr-rc-pace">
								<?php echo $usage_icon( 'mic', 'sitestaffr-rc-i' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span>
									<?php
									echo esc_html(
										'' !== $usage_reset_label && ! $usage_is_trial
											/* translators: %s: day the plan's minutes reset, like "November 1". */
											? sprintf( __( 'Voice is off until you add minutes or they reset %s. Text chat is still answering.', 'sitestaffr' ), $usage_reset_label )
											: __( 'Voice is off until you add minutes. Text chat is still answering.', 'sitestaffr' )
									);
									?>
									<?php if ( ! $usage_is_trial && ! $usage_trial_ended ) : ?>
									<button type="button" class="sitestaffr-rc-linkbtn" data-open-buy-modal<?php echo null !== $usage_offer ? ' data-buy-packs="' . esc_attr( $usage_offer['packs'] ) . '"' : ''; ?>><?php esc_html_e( 'Add voice minutes', 'sitestaffr' ); ?></button>
									<?php endif; ?>
								</span>
							</p>
						<?php elseif ( 'short' === $usage_minutes_state ) : ?>
							<p class="sitestaffr-rc-pace">
								<?php echo $usage_icon( 'clock', 'sitestaffr-rc-i' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php /* translators: %s: the day the voice minutes run out at this pace, like "October 29". */ ?>
								<span><b><?php echo esc_html( sprintf( __( 'Runs out around %s', 'sitestaffr' ), $usage_runs_out_label ) ); ?></b>
								<?php if ( ! $usage_is_trial ) : ?>
								<button type="button" class="sitestaffr-rc-linkbtn sitestaffr-burn-cta" data-open-buy-modal<?php echo null !== $usage_offer ? ' data-buy-packs="' . esc_attr( $usage_offer['packs'] ) . '"' : ''; ?>><?php esc_html_e( 'Buy more minutes', 'sitestaffr' ); ?></button>
								<?php endif; ?>
								</span>
							</p>
						<?php elseif ( '' !== $usage_reset_label ) : ?>
							<p class="sitestaffr-rc-pace"><?php echo $usage_icon( 'check', 'sitestaffr-rc-i' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $usage_is_trial ? __( 'On pace to last until the trial ends', 'sitestaffr' ) : __( 'On pace to last until they reset', 'sitestaffr' ) ); ?></span></p>
						<?php endif; ?>
					</div>
				</section>
			<?php endif; ?>

			<section class="sitestaffr-rc-panel sitestaffr-ub-got">
				<h3><?php esc_html_e( 'What it brought in', 'sitestaffr' ); ?></h3>
				<p class="sitestaffr-ub-cap"><?php echo esc_html( $is_historical_cycle ? __( 'That cycle', 'sitestaffr' ) : __( 'This cycle so far', 'sitestaffr' ) ); ?></p>
				<div class="sitestaffr-ub-pair">
					<div><b data-usage-metric="leads"><?php echo esc_html( $usage_n( $cycle_leads_count ) ); ?></b><span><?php echo esc_html( _n( 'person left their details', 'people left their details', (int) $cycle_leads_count, 'sitestaffr' ) ); ?></span></div>
					<?php /* translators: 1: voice conversations, 2: text conversations. */ ?>
					<div><b data-usage-metric="conversations"><?php echo esc_html( $usage_n( $total_conversations_count ) ); ?></b><span><?php echo esc_html( sprintf( __( 'conversations: %1$s by voice, %2$s by text', 'sitestaffr' ), $usage_n( $voice_calls ), $usage_n( $text_calls ) ) ); ?></span></div>
				</div>
				<div class="sitestaffr-ub-cost">
					<?php if ( '' !== $usage_cost_per_lead ) : ?>
						<?php /* translators: %s: the cost per lead, like "$1.41". */ ?>
						<b><?php echo esc_html( sprintf( __( 'About %s', 'sitestaffr' ), $usage_cost_per_lead ) ); ?></b>
						<?php if ( $usage_price_yearly ) : ?>
							<?php /* translators: 1: the plan's yearly price, like "690". 2: a twelfth of it, like "57.50". */ ?>
							<?php echo esc_html( sprintf( __( 'per lead, counting your $%1$s yearly plan as $%2$s a month', 'sitestaffr' ), $usage_price['amount'], number_format( $usage_price['per_month'], 2 ) ) ); ?><br>
						<?php else : ?>
							<?php /* translators: %s: the plan's monthly price, like "69". */ ?>
							<?php echo esc_html( sprintf( __( 'per lead on your $%s plan', 'sitestaffr' ), $usage_price['amount'] ) ); ?><br>
						<?php endif; ?>
					<?php endif; ?>
					<a class="sitestaffr-ub-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr' ) ); ?>"><?php esc_html_e( 'See how your agent did on the Dashboard', 'sitestaffr' ); ?></a>
				</div>
			</section>
		</div>

		<?php if ( null !== $usage_offer ) : ?>
			<?php
			$offer_short_about = SiteStaffr_Usage_Keep_Voice::about( $usage_offer['shortfall'] );
			$offer_month_about = SiteStaffr_Usage_Keep_Voice::about( $usage_offer['month'] );
			$offer_spare_about = SiteStaffr_Usage_Keep_Voice::about( $usage_offer['spare'] );
			$offer_reset_month = wp_date( 'F', $usage_reset_ts, $usage_display_tz );
			$offer_cycle_month = wp_date( 'F', $usage_now_ts, $usage_display_tz );
			$offer_next        = $usage_offer['next'];
			?>
			<section class="sitestaffr-rc-panel sitestaffr-kv" id="purchase-minutes">
				<?php if ( $usage_offer['used_up'] ) : ?>
					<h3><?php echo $usage_icon( 'mic' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Turn voice back on', 'sitestaffr' ); ?></h3>
					<p class="sitestaffr-ub-cap">
						<?php /* translators: %s: day the plan's minutes reset, like "November 1". */ ?>
						<?php echo esc_html( sprintf( __( 'Your voice minutes ran out, so visitors can type but not talk until you add minutes or they reset %s.', 'sitestaffr' ), $usage_reset_label ) ); ?>
						<?php if ( $usage_pace['has_pace'] && $usage_offer['shortfall'] > 0 ) : ?>
							<?php /* translators: 1: this month, like "October". 2: voice minutes the rest of it needs at this pace. */ ?>
							<?php echo esc_html( sprintf( __( 'At this pace the rest of %1$s needs about %2$s more.', 'sitestaffr' ), $offer_cycle_month, $usage_n( $offer_short_about ) ) ); ?>
						<?php endif; ?>
					</p>
				<?php else : ?>
					<?php /* translators: %s: day the plan's minutes reset, like "November 1". */ ?>
					<h3><?php echo $usage_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( __( 'Keep voice answering until %s', 'sitestaffr' ), $usage_reset_label ) ); ?></h3>
					<p class="sitestaffr-ub-cap">
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: the day the minutes run out, like "October 29". 2: minutes short of the reset. */
								__( 'At this pace your voice minutes run out around %1$s, about %2$s short of the reset. Text chat keeps answering either way.', 'sitestaffr' ),
								'<b>' . esc_html( $usage_runs_out_label ) . '</b>',
								esc_html( $usage_n( $offer_short_about ) )
							),
							array( 'b' => array() )
						);
						?>
						<?php if ( null !== $offer_next ) : ?>
							<?php esc_html_e( 'Either of these keeps voice on:', 'sitestaffr' ); ?>
						<?php endif; ?>
					</p>
				<?php endif; ?>

				<div class="sitestaffr-kv-pair<?php echo null === $offer_next ? ' is-one' : ''; ?>">
					<div class="sitestaffr-kv-opt">
						<p class="sitestaffr-kv-kick"><?php esc_html_e( 'Top up this month', 'sitestaffr' ); ?></p>
						<h4>
						<?php
						echo esc_html(
							1 === $usage_offer['packs']
								/* translators: %s: voice minutes in one pack. */
								? sprintf( __( '1 pack of %s voice minutes', 'sitestaffr' ), $usage_n( $usage_offer['pack_minutes'] ) )
								/* translators: 1: number of packs, 2: voice minutes in them. */
								: sprintf( __( '%1$s packs, %2$s voice minutes', 'sitestaffr' ), $usage_n( $usage_offer['packs'] ), $usage_n( $usage_offer['pack_minutes'] ) )
						);
						?>
						</h4>
						<?php /* translators: %s: price in dollars. */ ?>
						<p class="sitestaffr-kv-price"><?php echo esc_html( sprintf( __( '$%s, charged once', 'sitestaffr' ), $usage_n( $usage_offer['pack_price'] ) ) ); ?></p>
						<ul>
							<?php if ( $usage_offer['used_up'] ) : ?>
								<li><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Voice turns back on once the payment goes through', 'sitestaffr' ); ?></li>
								<?php if ( $usage_offer['lasts'] ) : ?>
									<?php /* translators: 1: reset day, like "November 1". 2: minutes to spare. */ ?>
									<li><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( __( 'Lasts until %1$s at this pace, with about %2$s to spare', 'sitestaffr' ), $usage_reset_label, $usage_n( $offer_spare_about ) ) ); ?></li>
								<?php endif; ?>
								<li><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Choose 1 to 10 packs on the next step. Add-on minutes never expire', 'sitestaffr' ); ?></li>
							<?php else : ?>
								<?php if ( $usage_offer['lasts'] ) : ?>
									<?php /* translators: 1: reset day, like "November 1". 2: minutes to spare. */ ?>
									<li><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( __( 'Lasts until your reset on %1$s at this pace, with about %2$s to spare', 'sitestaffr' ), $usage_reset_label, $usage_n( $offer_spare_about ) ) ); ?></li>
								<?php endif; ?>
								<?php /* translators: %s: next month, like "November". */ ?>
								<li><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( __( 'Add-on minutes never expire, so what is left carries into %s', 'sitestaffr' ), $offer_reset_month ) ); ?></li>
								<?php if ( $usage_price['cents'] > 0 ) : ?>
								<?php /* translators: 1: plan, 2: its price. */ ?>
								<li><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( $usage_price_yearly ? __( 'Your plan stays %1$s at $%2$s a year', 'sitestaffr' ) : __( 'Your plan stays %1$s at $%2$s a month', 'sitestaffr' ), $usage_plan_name, $usage_price['amount'] ) ); ?></li>
								<?php endif; ?>
							<?php endif; ?>
						</ul>
						<?php /* translators: 1: voice minutes, 2: price in dollars. */ ?>
						<button type="button" class="sitestaffr-ub-btn" data-open-buy-modal data-buy-packs="<?php echo esc_attr( $usage_offer['packs'] ); ?>"><?php echo esc_html( sprintf( __( 'Add %1$s minutes for $%2$s', 'sitestaffr' ), $usage_n( $usage_offer['pack_minutes'] ), $usage_n( $usage_offer['pack_price'] ) ) ); ?></button>
						<small><?php esc_html_e( 'Paid on the secure checkout page that opens next.', 'sitestaffr' ); ?></small>
					</div>

					<?php if ( null !== $offer_next ) : ?>
					<div class="sitestaffr-kv-opt sitestaffr-kv-move" data-plan="<?php echo esc_attr( $offer_next['key'] ); ?>" data-plan-label="<?php echo esc_attr( $offer_next['label'] ); ?>" data-plan-price="<?php echo esc_attr( $offer_next['price'] ); ?>" data-plan-minutes="<?php echo esc_attr( $offer_next['minutes'] ); ?>" data-current-label="<?php echo esc_attr( $usage_plan_name ); ?>" data-addon="<?php echo esc_attr( (int) $purchased ); ?>" data-credit-range="<?php echo esc_attr( $usage_credit_range ); ?>" data-renews="<?php echo esc_attr( $usage_move_renews_label ); ?>" data-billing-day="<?php echo esc_attr( $usage_move_day_label ); ?>" data-month-pace="<?php echo esc_attr( $usage_pace['has_pace'] ? $offer_month_about : 0 ); ?>">
						<p class="sitestaffr-kv-kick"><?php esc_html_e( 'Move up a plan', 'sitestaffr' ); ?></p>
						<?php /* translators: 1: plan, 2: its voice minutes. */ ?>
						<h4><?php echo esc_html( sprintf( __( '%1$s, %2$s voice minutes a month', 'sitestaffr' ), $offer_next['label'], $usage_n( $offer_next['minutes'] ) ) ); ?></h4>
						<?php /* translators: %s: monthly price in dollars. The prorated price for today replaces this once the billing service returns it. */ ?>
						<p class="sitestaffr-kv-price" data-move-price><?php echo esc_html( sprintf( __( '$%s a month', 'sitestaffr' ), $offer_next['price'] ) ); ?></p>
						<ul>
							<?php if ( $usage_offer['used_up'] ) : ?>
								<?php /* translators: %s: voice minutes on the new plan. */ ?>
								<li><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( __( 'Voice turns back on today with %s minutes', 'sitestaffr' ), $usage_n( $offer_next['minutes'] ) ) ); ?></li>
							<?php else : ?>
								<li><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php
								echo esc_html(
									(int) $purchased > 0
										/* translators: 1: voice minutes on the new plan, 2: add-on minutes held. */
										? sprintf( __( 'Starts today: your minutes refill to %1$s, and your %2$s add-on minutes stay', 'sitestaffr' ), $usage_n( $offer_next['minutes'] ), $usage_n( $purchased ) )
										/* translators: %s: voice minutes on the new plan. */
										: sprintf( __( 'Starts today: your minutes refill to %s', 'sitestaffr' ), $usage_n( $offer_next['minutes'] ) )
								);
								?>
								</li>
							<?php endif; ?>
							<?php if ( $usage_pace['has_pace'] ) : ?>
								<li><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php
								if ( ! $offer_next['covers'] ) {
									/* translators: 1: minutes a month at this pace, 2: plan, 3: its voice minutes. */
									echo esc_html( sprintf( __( 'At this pace you use about %1$s a month, more than %2$s\'s %3$s', 'sitestaffr' ), $usage_n( $offer_month_about ), $offer_next['label'], $usage_n( $offer_next['minutes'] ) ) );
								} elseif ( $usage_offer['used_up'] ) {
									/* translators: 1: minutes a month at this pace, 2: plan, 3: its voice minutes. */
									echo esc_html( sprintf( __( 'At this pace you use about %1$s a month, and %2$s has %3$s', 'sitestaffr' ), $usage_n( $offer_month_about ), $offer_next['label'], $usage_n( $offer_next['minutes'] ) ) );
								} else {
									/* translators: 1: minutes a month at this pace, 2: plan. */
									echo esc_html( sprintf( __( 'At this pace you use about %1$s a month, so %2$s covers every month, not just this one', 'sitestaffr' ), $usage_n( $offer_month_about ), $offer_next['label'] ) );
								}
								?>
								</li>
							<?php endif; ?>
							<li data-move-credit><?php echo $usage_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: new plan, 2: its price, 3: current plan, 4: renewal date, like "November 20". */
										__( 'Today\'s price is %1$s\'s $%2$s less a credit for the %3$s days you have not used. Renews %4$s', 'sitestaffr' ),
										$offer_next['label'],
										$offer_next['price'],
										$usage_plan_name,
										$usage_move_renews_label
									)
								);
								?>
								</span>
							</li>
						</ul>
						<?php /* translators: %s: the plan, like "Pro". */ ?>
						<button type="button" class="sitestaffr-ub-btn sitestaffr-upgrade-plan-card" data-plan="<?php echo esc_attr( $offer_next['key'] ); ?>"><?php echo esc_html( sprintf( __( 'Review the move to %s', 'sitestaffr' ), $offer_next['label'] ) ); ?></button>
						<small><?php esc_html_e( 'The exact amount is shown again before you pay. Nothing changes until you confirm.', 'sitestaffr' ); ?></small>
					</div>
					<?php endif; ?>
				</div>
				<p class="sitestaffr-kv-foot">
					<?php
					if ( 0 === (int) $total ) {
						esc_html_e( 'You have no minutes left from your plan and no add-on minutes.', 'sitestaffr' );
					} elseif ( (int) $purchased > 0 && (int) $included > 0 ) {
						echo esc_html(
							sprintf(
								null !== $offer_next
									/* translators: 1: minutes left, 2: from the plan, 3: add-on. */
									? __( 'Both count the %1$s minutes you have now: %2$s from your plan and %3$s add-on.', 'sitestaffr' )
									/* translators: 1: minutes left, 2: from the plan, 3: add-on. */
									: __( 'Counts the %1$s minutes you have now: %2$s from your plan and %3$s add-on.', 'sitestaffr' ),
								$usage_n( $total ),
								$usage_n( $included ),
								$usage_n( $purchased )
							)
						);
					} else {
						$offer_all_from = (int) $purchased > 0 ? __( 'all add-on', 'sitestaffr' ) : __( 'all from your plan', 'sitestaffr' );
						echo esc_html(
							sprintf(
								null !== $offer_next
									/* translators: 1: minutes left, 2: "all from your plan" or "all add-on". */
									? __( 'Both count the %1$s minutes you have now, %2$s.', 'sitestaffr' )
									/* translators: 1: minutes left, 2: "all from your plan" or "all add-on". */
									: __( 'Counts the %1$s minutes you have now, %2$s.', 'sitestaffr' ),
								$usage_n( $total ),
								$offer_all_from
							)
						);
					}
					?>
				</p>
			</section>
		<?php endif; ?>

		<?php if ( ! $usage_is_free ) : ?>
			<div class="sitestaffr-ub-row<?php echo $usage_is_exempt ? ' is-one' : ''; ?>">
				<?php if ( ! $usage_is_exempt ) : ?>
				<section class="sitestaffr-rc-panel sitestaffr-ub-last">
					<?php if ( $is_historical_cycle ) : ?>
						<h3><?php esc_html_e( 'Voice minutes that cycle', 'sitestaffr' ); ?></h3>
						<p class="sitestaffr-ub-cap"><?php esc_html_e( 'Voice minutes used, as a running total through the cycle', 'sitestaffr' ); ?></p>
					<?php elseif ( ! $chart_show_pace ) : ?>
						<h3><?php esc_html_e( 'Voice minutes this cycle', 'sitestaffr' ); ?></h3>
						<p class="sitestaffr-ub-cap"><?php esc_html_e( 'Voice minutes used so far this cycle, as a running total', 'sitestaffr' ); ?></p>
					<?php elseif ( 'out' === $usage_minutes_state ) : ?>
						<h3><?php esc_html_e( 'Voice minutes this cycle', 'sitestaffr' ); ?></h3>
						<p class="sitestaffr-ub-cap"><?php echo esc_html( $usage_is_trial ? __( 'Voice minutes used so far in the trial, and what this pace would need by its end', 'sitestaffr' ) : __( 'Voice minutes used so far this cycle, and what this pace would need by the reset', 'sitestaffr' ) ); ?></p>
					<?php else : ?>
						<h3><?php esc_html_e( 'Will your voice minutes last?', 'sitestaffr' ); ?></h3>
						<p class="sitestaffr-ub-cap"><?php echo esc_html( $usage_is_trial ? __( 'Voice minutes used so far in the trial, and where this pace ends up by its end', 'sitestaffr' ) : __( 'Voice minutes used so far this cycle, and where this pace ends up by the reset', 'sitestaffr' ) ); ?></p>
					<?php endif; ?>
					<?php
					// The renderer escapes everything it prints.
					?>
					<div class="sitestaffr-ub-chart-lg"><?php echo self::usage_last_chart_svg( array_merge( $chart_in, array( 'x_labels' => $chart_x_labels_lg ) ), 'lg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<div class="sitestaffr-ub-chart-sm"><?php echo self::usage_last_chart_svg( array_merge( $chart_in, array( 'x_labels' => $chart_x_labels_sm ) ), 'sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<div class="sitestaffr-ub-legend">
						<span><i></i><?php esc_html_e( 'Used so far', 'sitestaffr' ); ?></span>
						<?php if ( $chart_show_pace ) : ?>
							<span><i class="p<?php echo 'ok' === $usage_minutes_state ? ' ok' : ''; ?>"></i><?php esc_html_e( 'At this pace', 'sitestaffr' ); ?></span>
						<?php endif; ?>
						<?php if ( null !== $chart_capacity && $chart_capacity > 0 ) : ?>
							<span><i class="c"></i><?php esc_html_e( 'What this cycle holds', 'sitestaffr' ); ?></span>
						<?php endif; ?>
					</div>
				</section>
				<?php endif; ?>

				<section class="sitestaffr-rc-panel sitestaffr-ub-used">
					<h3><?php esc_html_e( 'What used them', 'sitestaffr' ); ?></h3>
					<?php /* translators: 1: voice minutes, 2: voice conversations. */ ?>
					<p class="sitestaffr-ub-cap" data-usage-metric="minutes-used" data-value="<?php echo esc_attr( (int) $total_used ); ?>"><?php echo esc_html( sprintf( __( '%1$s voice minutes from %2$s voice conversations', 'sitestaffr' ), $usage_n( $usage_breakdown_total ), $usage_n( $usage_breakdown['conversations'] ) ) ); ?></p>
					<?php if ( $usage_breakdown_total > 0 ) : ?>
						<?php $usage_channel_max = max( 1, (int) $usage_breakdown['widget'], (int) $usage_breakdown['button'] ); ?>
						<p class="sitestaffr-ub-subhead"><?php esc_html_e( 'Where the conversation started', 'sitestaffr' ); ?></p>
						<div class="sitestaffr-ub-bars">
							<?php
							foreach (
								array(
									array( __( 'Chat widget', 'sitestaffr' ), (int) $usage_breakdown['widget'] ),
									array( __( 'Buttons on pages', 'sitestaffr' ), (int) $usage_breakdown['button'] ),
								) as $usage_bar
							) :
								?>
								<span class="t"><?php echo esc_html( $usage_bar[0] ); ?></span><span class="bar"><i style="width:<?php echo esc_attr( number_format( 100 * $usage_bar[1] / $usage_channel_max, 1, '.', '' ) ); ?>%"></i></span><b><?php echo esc_html( $usage_n( $usage_bar[1] ) ); ?> <small><?php esc_html_e( 'min', 'sitestaffr' ); ?></small></b>
							<?php endforeach; ?>
						</div>
						<?php if ( ! empty( $usage_breakdown['pages'] ) ) : ?>
							<?php $usage_page_max = max( 1, (int) $usage_breakdown['pages'][0]['minutes'] ); ?>
							<p class="sitestaffr-ub-subhead"><?php esc_html_e( 'Which page they were on', 'sitestaffr' ); ?></p>
							<div class="sitestaffr-ub-bars">
								<?php foreach ( $usage_breakdown['pages'] as $usage_page_row ) : ?>
									<span class="t" title="<?php echo esc_attr( $usage_page_row['page'] ); ?>"><?php echo esc_html( '' !== $usage_page_row['title'] ? $usage_page_row['title'] : $usage_page_row['page'] ); ?></span><span class="bar"><i style="width:<?php echo esc_attr( number_format( 100 * $usage_page_row['minutes'] / $usage_page_max, 1, '.', '' ) ); ?>%"></i></span><b><?php echo esc_html( $usage_n( $usage_page_row['minutes'] ) ); ?> <small><?php esc_html_e( 'min', 'sitestaffr' ); ?></small></b>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					<?php endif; ?>
					<?php if ( $text_calls > 0 || $filtered_calls > 0 ) : ?>
						<p class="sitestaffr-ub-note"><?php echo $usage_icon( 'chat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>
						<?php
						if ( $text_calls > 0 && $filtered_calls > 0 ) {
							/* translators: 1: text conversations, 2: conversations filtered as spam. */
							echo esc_html( sprintf( __( '%1$s text conversations and %2$s filtered as spam are not counted.', 'sitestaffr' ), $usage_n( $text_calls ), $usage_n( $filtered_calls ) ) );
						} elseif ( $text_calls > 0 ) {
							/* translators: %s: text conversations. */
							echo esc_html( sprintf( _n( '%s text conversation is not counted.', '%s text conversations are not counted.', $text_calls, 'sitestaffr' ), $usage_n( $text_calls ) ) );
						} else {
							/* translators: %s: conversations filtered as spam. */
							echo esc_html( sprintf( _n( '%s conversation filtered as spam is not counted.', '%s conversations filtered as spam are not counted.', $filtered_calls, 'sitestaffr' ), $usage_n( $filtered_calls ) ) );
						}
						?>
						</span></p>
					<?php endif; ?>
				</section>
			</div>

			<section class="sitestaffr-rc-panel sitestaffr-ub-wide">
				<h3><?php esc_html_e( 'Longest voice conversations', 'sitestaffr' ); ?></h3>
				<p class="sitestaffr-ub-cap"><?php echo esc_html( $is_historical_cycle ? __( 'The five that used the most minutes that cycle. Open one to read or hear it.', 'sitestaffr' ) : __( 'The five that used the most minutes this cycle. Open one to read or hear it.', 'sitestaffr' ) ); ?></p>
				<?php
				// The renderer escapes everything it prints.
				echo $this->render_usage_longest_calls_html( $usage_longest ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
				<p class="sitestaffr-ub-note"><a class="sitestaffr-ub-link sitestaffr-usage-all-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-view-calls' ) ); ?>"><?php esc_html_e( 'All conversations', 'sitestaffr' ); ?></a></p>
			</section>
		<?php endif; ?>

		<?php if ( '' !== $usage_report_url ) : ?>
			<section class="sitestaffr-rc-panel sitestaffr-ub-foot">
				<?php /* translators: %s: "this cycle" or "that cycle". */ ?>
				<p><b><?php echo esc_html( $is_historical_cycle ? __( 'Share that cycle.', 'sitestaffr' ) : __( 'Share this cycle.', 'sitestaffr' ) ); ?></b> <?php esc_html_e( 'A read-only page with these numbers, for a client or a partner. No login needed, and no visitor names or contact details on it.', 'sitestaffr' ); ?></p>
				<div class="sitestaffr-ub-tools">
					<button type="button" class="sitestaffr-ub-ghost sitestaffr-print-page" data-print-url="<?php echo esc_attr( add_query_arg( 'cycle', max( 0, $selected_cycle_offset ), $usage_report_url ) ); ?>"><?php echo $usage_icon( 'print' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Print or save as PDF', 'sitestaffr' ); ?></button>
					<button type="button" class="sitestaffr-ub-ghost sitestaffr-copy-report-link" data-report-url="<?php echo esc_attr( add_query_arg( 'cycle', max( 0, $selected_cycle_offset ), $usage_report_url ) ); ?>" data-copied-label="<?php esc_attr_e( 'Link copied', 'sitestaffr' ); ?>"><?php echo $usage_icon( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Copy share link', 'sitestaffr' ); ?></button>
				</div>
			</section>
		<?php endif; ?>
	</div>
</div>

<?php if ( null !== $usage_offer && null !== $usage_offer['next'] ) : ?>
<!-- Move up a plan: the prorated price comes from the middleware's upgrade preview, never from WordPress. -->
<div class="sitestaffr-modal-overlay" id="sitestaffr-upgrade-modal" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-upgrade-modal-title" style="display: none;">
	<div class="sitestaffr-modal sitestaffr-ub-modal" role="document">
		<div class="sitestaffr-modal-header">
			<?php /* translators: %s: the plan, like "Pro". */ ?>
			<h2 id="sitestaffr-upgrade-modal-title"><?php echo esc_html( sprintf( __( 'Move to %s', 'sitestaffr' ), $usage_offer['next']['label'] ) ); ?></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<div class="sitestaffr-upgrade-loading" id="sitestaffr-upgrade-loading">
				<div class="sitestaffr-upgrade-spinner"></div>
				<p><?php esc_html_e( 'Getting today\'s price...', 'sitestaffr' ); ?></p>
			</div>
			<div class="sitestaffr-upgrade-error" id="sitestaffr-upgrade-error" style="display: none;">
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				<p id="sitestaffr-upgrade-error-message"></p>
			</div>
			<div class="sitestaffr-upgrade-preview" id="sitestaffr-upgrade-preview" style="display: none;">
				<p class="sitestaffr-ub-modal-lead" id="sitestaffr-upgrade-lead"></p>
				<table class="sitestaffr-ub-sum">
					<tbody>
						<tr><td id="sitestaffr-upgrade-first-label"></td><td id="sitestaffr-upgrade-first"></td></tr>
						<tr id="sitestaffr-upgrade-credit-row"><td id="sitestaffr-upgrade-credit-label"></td><td class="minus" id="sitestaffr-upgrade-credit"></td></tr>
						<tr class="t"><td><?php esc_html_e( 'Due today', 'sitestaffr' ); ?></td><td id="sitestaffr-upgrade-due-today"></td></tr>
						<tr><td id="sitestaffr-upgrade-then-label"></td><td id="sitestaffr-upgrade-then"></td></tr>
					</tbody>
				</table>
				<p class="sitestaffr-ub-note" id="sitestaffr-upgrade-pace-note" style="display: none;"><?php echo $usage_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span></span></p>
				<p class="sitestaffr-ub-cap sitestaffr-ub-modal-fine"><?php esc_html_e( 'Paid on the secure checkout page that opens next.', 'sitestaffr' ); ?></p>
			</div>
		</div>
		<div class="sitestaffr-modal-footer" id="sitestaffr-upgrade-footer" style="display: none;">
			<button type="button" class="button sitestaffr-modal-cancel"><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
			<button type="button" class="button button-primary sitestaffr-modal-confirm" id="sitestaffr-upgrade-confirm"><?php esc_html_e( 'Continue to payment', 'sitestaffr' ); ?></button>
		</div>
		<div class="sitestaffr-modal-footer sitestaffr-upgrade-processing-footer" id="sitestaffr-upgrade-processing" style="display: none;">
			<div class="sitestaffr-upgrade-processing-text">
				<span class="sitestaffr-upgrade-spinner sitestaffr-upgrade-spinner-small"></span>
				<?php esc_html_e( 'Opening the secure checkout...', 'sitestaffr' ); ?>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>

<?php if ( ! empty( $usage_choose_plans ) ) : ?>
<!-- Choose a plan: a trial, Free, canceled or ended trial starts a subscription at checkout. -->
<div class="sitestaffr-modal-overlay" id="sitestaffr-plan-chooser" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-plan-chooser-title" style="display: none;">
	<div class="sitestaffr-modal sitestaffr-ub-modal" role="document">
		<div class="sitestaffr-modal-header">
			<h2 id="sitestaffr-plan-chooser-title"><?php esc_html_e( 'Choose a plan', 'sitestaffr' ); ?></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<p class="sitestaffr-ub-cap"><?php esc_html_e( 'Every plan includes text chat with no per-conversation fees. Only voice uses minutes.', 'sitestaffr' ); ?></p>
			<ul class="sitestaffr-ub-choose">
				<?php foreach ( $usage_choose_plans as $choose_key => $choose_plan ) : ?>
				<li>
					<div>
						<b><?php echo esc_html( $choose_plan['label'] ); ?></b>
						<?php /* translators: 1: monthly price, 2: voice minutes a month. */ ?>
						<span><?php echo esc_html( sprintf( __( '$%1$s a month, %2$s voice minutes', 'sitestaffr' ), $choose_plan['price'], $usage_n( $choose_plan['minutes'] ) ) ); ?></span>
						<?php if ( null !== $usage_trial_fit && $usage_trial_fit['label'] === $choose_plan['label'] ) : ?>
							<small><?php esc_html_e( 'Covers a month at your pace', 'sitestaffr' ); ?></small>
						<?php endif; ?>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank">
						<input type="hidden" name="action" value="sitestaffr_billing_checkout">
						<input type="hidden" name="checkout_type" value="subscription">
						<input type="hidden" name="plan_name" value="<?php echo esc_attr( $choose_key ); ?>">
						<?php wp_nonce_field( 'sitestaffr_billing_checkout' ); ?>
						<?php /* translators: %s: the plan, like "Starter". */ ?>
						<button type="submit" class="sitestaffr-ub-btn"><?php echo esc_html( sprintf( __( 'Choose %s', 'sitestaffr' ), $choose_plan['label'] ) ); ?></button>
					</form>
				</li>
				<?php endforeach; ?>
			</ul>
			<p class="sitestaffr-ub-cap sitestaffr-ub-modal-fine"><?php esc_html_e( 'Paid on the secure checkout page that opens next.', 'sitestaffr' ); ?></p>
		</div>
	</div>
</div>
<?php endif; ?>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
