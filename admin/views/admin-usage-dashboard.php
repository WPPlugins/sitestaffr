<?php
/**
 * SiteStaffr Usage & Billing: plan and minutes first (plugin #483, approved mockup 2-rev1).
 *
 * Top row: the plan, the voice minutes (the Dashboard's own block) and what the agent brought
 * in. Under it, only when the minutes will not last or are used up, "Keep voice answering":
 * an add-on pack sized to the shortfall, or the next plan up at the prorated price the
 * middleware's upgrade preview returns. Then the charts (every one with a tooltip), Top pages
 * beside Week by week, Where conversations started, and the shareable report (rounds 5 to 7, #592).
 * A yearly plan or a comped site counts calendar months, not its one long Stripe period (#593).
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
require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-charts.php';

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
		// A month of rows on the site's clock can reach into two cycles: both its ends count (#601).
		foreach ( array( 'first_call_at', 'last_call_at' ) as $cycle_activity_field ) {
			$cycle_call_ts = isset( $cycle_activity_row->$cycle_activity_field ) ? SiteStaffr_Usage_Cycle::site_ts( $cycle_activity_row->$cycle_activity_field ) : false;
			if ( false === $cycle_call_ts ) {
				continue;
			}
			$offset = SiteStaffr_Usage_Cycle::offset_of( $cycle_call_ts, $sitestaffr_base_cycle, time() );

			$available_cycle_offsets[ $offset ] = $offset;
		}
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
	// Snapshots are keyed by the billing period in UTC, not the site's clock.
	$historical_cycle_snapshot = $sitestaffr_admin_view_query_service->get_billing_cycle_snapshot(
		gmdate( 'Y-m-d H:i:s', $selected_cycle_start_ts ),
		gmdate( 'Y-m-d H:i:s', $cycle_end_ts )
	);
}
$cycle_capacity_minutes = null;
if ( $is_historical_cycle && ! empty( $historical_cycle_snapshot ) ) {
	$snapshot_plan_key = isset( $historical_cycle_snapshot['plan_name'] ) ? sanitize_key( $historical_cycle_snapshot['plan_name'] ) : $plan_key;
	$snapshot_quota    = isset( $plan_quotas[ $snapshot_plan_key ] ) ? (int) $plan_quotas[ $snapshot_plan_key ] : $included_quota_minutes;
	$snapshot_addon    = isset( $historical_cycle_snapshot['addon_minutes_remaining'] ) ? max( 0, (int) $historical_cycle_snapshot['addon_minutes_remaining'] ) : 0;
}

// All dates display in Eastern Time (site-wide convention).
$usage_display_tz = new DateTimeZone( 'America/New_York' );
$usage_now_ts     = time();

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
	'chat'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
	'print' => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
	'mic'   => '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1M12 18v4M8 22h8"/>',
	'alert' => '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0zM12 9v4M12 17h.01"/>',
	'plus'  => '<path d="M12 5v14M5 12h14"/>',
	'user'  => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
	'moon'  => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
	'page'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
	'cal'   => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
	'up'    => '<path d="m18 15-6-6-6 6"/>',
	'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
);
$usage_icon = static function ( $name, $class = 'sitestaffr-ub-i' ) use ( $usage_icons, $usage_svg_kses ) {
	return wp_kses( '<svg class="' . $class . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $usage_icons[ $name ] . '</svg>', $usage_svg_kses );
};
$usage_n = static function ( $n ) {
	return number_format_i18n( (int) $n );
};

// Activity for the cycle on screen and for the one before it: the very numbers the shared report
// prints (SiteStaffr_Usage_Cycle::get_stats()), so the page and the report cannot disagree.
require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-charts.php';
$usage_cycle_stats         = SiteStaffr_Usage_Cycle::get_stats( $selected_cycle_offset );
$usage_prev_stats          = SiteStaffr_Usage_Cycle::get_stats( $selected_cycle_offset + 1, false );
$usage_summary             = SiteStaffr_Usage_Summary::build( $usage_cycle_stats, $usage_prev_stats, $usage_display_tz );
$total_used                = (int) $usage_cycle_stats['minutes_used'];
$total_conversations_count = (int) $usage_cycle_stats['conversations'];
$voice_calls               = (int) $usage_cycle_stats['voice'];
$text_calls                = (int) $usage_cycle_stats['text'];
$cycle_leads_count         = (int) $usage_cycle_stats['leads'];

if ( $is_historical_cycle && ! empty( $historical_cycle_snapshot ) ) {
	$cycle_capacity_minutes = max( 0, $snapshot_quota + (int) $usage_cycle_stats['purchased_used'] + $snapshot_addon );
}

// The day the plan's minutes come back, or the trial ends.
$next_billing_raw = isset( $billing_cache['subscription_current_period_end'] ) ? $billing_cache['subscription_current_period_end'] : $subscription['next_billing_date'];
$next_billing_ts  = ! empty( $next_billing_raw ) ? strtotime( $next_billing_raw ) : false;
// A yearly plan's voice minutes come back every month, not at the end of the year (#593).
$usage_monthly_reset_ts = SiteStaffr_Usage_Cycle::monthly_reset_ts( is_array( $billing_cache ) ? $billing_cache : array(), $usage_now_ts );
if ( $usage_monthly_reset_ts > 0 ) {
	$next_billing_ts = $usage_monthly_reset_ts;
}
if ( ( $usage_is_trial || $usage_trial_ended ) && ! empty( $billing_cache['trial_expires_at'] ) ) {
	$trial_ts = strtotime( $billing_cache['trial_expires_at'] );
	if ( $trial_ts ) {
		$next_billing_ts = $trial_ts;
	}
}
$usage_reset_ts    = ( $next_billing_ts && $next_billing_ts > $usage_now_ts ) ? (int) $next_billing_ts : 0;
$usage_reset_label = $usage_reset_ts ? SiteStaffr_Usage_Cycle::reset_date( $usage_reset_ts, 'F j', $usage_display_tz ) : '';
// A comped site renews nothing: its synthesized date is a promise nothing keeps (#284).
if ( $usage_is_exempt || $usage_is_canceled || $usage_trial_ended ) {
	$usage_reset_ts    = 0;
	$usage_reset_label = '';
}

/*
 * "Used" beside "left" (#601). A yearly plan's page counts calendar months, but its minutes come
 * back on the plan's own day each month, and "left" is what remains since then: the ring and the
 * pace count used minutes over that same span, so used and left add up.
 */
$usage_allowance_used = (int) $total_used;
$usage_pace_start_ts  = (int) $selected_cycle_start_ts;
if ( ! $is_historical_cycle ) {
	$usage_allowance = SiteStaffr_Usage_Cycle::allowance_month( is_array( $billing_cache ) ? $billing_cache : array(), $usage_now_ts );
	if ( null !== $usage_allowance ) {
		$usage_allowance_used = SiteStaffr_Usage_Cycle::minutes_between( $usage_allowance['start_ts'], $usage_now_ts );
		$usage_pace_start_ts  = (int) $usage_allowance['start_ts'];
	}
}

/*
 * Pace (current cycle only). At the rate minutes went so far this cycle, when do they run
 * out, and is that before the reset? The pace runs to the reset, or the trial's end.
 */
$usage_pace_end_ts = $usage_reset_ts ? $usage_reset_ts : (int) $cycle_end_ts;
$usage_pace        = SiteStaffr_Usage_Keep_Voice::pace(
	array(
		'used'     => (int) $usage_allowance_used,
		'left'     => (int) $total,
		'start_ts' => $usage_pace_start_ts,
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
$usage_runs_out_day   = ! empty( $usage_pace['runs_out_ts'] ) ? wp_date( 'M j', (int) $usage_pace['runs_out_ts'], $usage_display_tz ) : '';

/*
 * Moving up starts a new subscription today (the middleware's checkout cancels the old one
 * once the new one is paid), so the renewal date moves to today's date next month. The
 * preview used to print the old period's end beside it as "Next renewal", two dates for one
 * renewal (#480).
 */
$usage_move_renews_ts    = SiteStaffr_Usage_Keep_Voice::next_month_same_day( $usage_now_ts, $usage_display_tz );
$usage_move_renews_label = wp_date( 'M j', $usage_move_renews_ts, $usage_display_tz );
$usage_move_day_label    = wp_date( 'jS', $usage_now_ts, $usage_display_tz );
$usage_credit_range      = '';
if ( $usage_reset_ts ) {
	$usage_credit_range = sprintf(
		/* translators: 1: today, like "Oct 20". 2: the last day of the current cycle, like "Oct 31". */
		__( '%1$s to %2$s', 'sitestaffr' ),
		wp_date( 'M j', $usage_now_ts, $usage_display_tz ),
		SiteStaffr_Usage_Cycle::reset_date( $usage_reset_ts - DAY_IN_SECONDS, 'M j', $usage_display_tz )
	);
}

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

// "Voice minutes this month": the running total day by day, the pace to the reset, the cap.
$usage_running     = SiteStaffr_Usage_Keep_Voice::cumulative( array_column( $usage_summary['days'], 'minutes' ) );
$usage_used_by_day = ! empty( $usage_running ) ? (int) end( $usage_running ) : 0;
$chart_days        = max( 1, (int) round( ( $cycle_end_ts - $selected_cycle_start_ts ) / DAY_IN_SECONDS ) );
$chart_now_i       = $is_historical_cycle ? null : max( 0, count( $usage_running ) - 1 );
$chart_show_pace   = $usage_metered && $usage_pace['has_pace'] && $usage_reset_ts;
$chart_capacity    = $usage_metered ? (int) $voice_cycle_minutes : $cycle_capacity_minutes;
if ( $usage_is_exempt ) {
	$chart_capacity = null; // No voice cap (mockup 3): the line alone.
}
$chart_capacity_label = '';
if ( null !== $chart_capacity && $chart_capacity > 0 ) {
	if ( $usage_is_trial ) {
		/* translators: %s: voice minutes in the trial. */
		$chart_capacity_label = sprintf( __( '%s in the trial', 'sitestaffr' ), $usage_n( $chart_capacity ) );
	} elseif ( ! $usage_summary['is_month'] ) {
		/* translators: %s: voice minutes the cycle holds. */
		$chart_capacity_label = sprintf( __( '%s this cycle', 'sitestaffr' ), $usage_n( $chart_capacity ) );
	} elseif ( $usage_metered && (int) $purchased > 0 ) {
		/* translators: %s: voice minutes this month, the plan's and the add-on minutes. */
		$chart_capacity_label = sprintf( __( '%s this month', 'sitestaffr' ), $usage_n( $chart_capacity ) );
	} else {
		/* translators: %s: voice minutes a month, like "300". */
		$chart_capacity_label = sprintf( __( '%s a month', 'sitestaffr' ), $usage_n( $chart_capacity ) );
	}
}
$chart_runout_x = null;
if ( 'short' === $usage_minutes_state && ! empty( $usage_pace['runs_out_ts'] ) && null !== $chart_now_i ) {
	$chart_runout_x = $chart_now_i + ( (int) $usage_pace['runs_out_ts'] - $usage_now_ts ) / DAY_IN_SECONDS;
}
$chart_in = array(
	'used'           => $usage_running,
	'days'           => $chart_days,
	'pace_end'       => $chart_show_pace ? $usage_used_by_day + $usage_pace['need'] : null,
	'runout_x'       => $chart_runout_x,
	'runout_label'   => null !== $chart_runout_x ? $usage_runs_out_day : '',
	'short'          => 'ok' !== $usage_minutes_state,
	'capacity'       => $chart_capacity,
	'capacity_label' => $chart_capacity_label,
	'aria'           => sprintf(
		/* translators: 1: voice minutes used so far, 2: the cycle, like "October 2026". */
		__( '%1$s voice minutes used, %2$s, as a running total', 'sitestaffr' ),
		$usage_n( $usage_used_by_day ),
		$usage_summary['name']
	),
);
// Hover, tap or tab to a day (#592 round 5, mockup 3): the voice line says the running total, the bars the day's numbers.
$chart_in['tips']   = array();
$usage_day_tips     = array();
foreach ( $usage_summary['days'] as $usage_i => $usage_day ) {
	if ( isset( $usage_running[ $usage_i ] ) ) {
		$chart_in['tips'][ $usage_i ] = array(
			SiteStaffr_Usage_Summary::day_label( $usage_day['key'], 'M j' ),
			/* translators: %s: voice minutes used from the start of the cycle to that day. */
			sprintf( _n( '%s voice minute used so far', '%s voice minutes used so far', (int) $usage_running[ $usage_i ], 'sitestaffr' ), $usage_n( $usage_running[ $usage_i ] ) ),
		);
	}
	$usage_day_tips[ $usage_i ] = array(
		SiteStaffr_Usage_Summary::day_label( $usage_day['key'], 'D, M j' ),
		sprintf(
			/* translators: 1: conversations, 2: leads. */
			__( '%1$s, %2$s', 'sitestaffr' ),
			/* translators: %s: conversations. */
			sprintf( _n( '%s conversation', '%s conversations', (int) $usage_day['conversations'], 'sitestaffr' ), $usage_n( $usage_day['conversations'] ) ),
			/* translators: %s: leads. */
			sprintf( _n( '%s lead', '%s leads', (int) $usage_day['leads'], 'sitestaffr' ), $usage_n( $usage_day['leads'] ) )
		),
		/* translators: %s: voice minutes. */
		$usage_summary['has_voice'] ? sprintf( _n( '%s voice minute', '%s voice minutes', (int) $usage_day['minutes'], 'sitestaffr' ), $usage_n( $usage_day['minutes'] ) ) : '',
	);
}

if ( $usage_summary['is_month'] ) {
	$usage_voice_chart_title = $is_historical_cycle
		/* translators: %s: a month, like "September". */
		? sprintf( __( 'Voice minutes in %s', 'sitestaffr' ), wp_date( 'F', $selected_cycle_start_ts, $usage_display_tz ) )
		: __( 'Voice minutes this month', 'sitestaffr' );
} else {
	$usage_voice_chart_title = $is_historical_cycle ? __( 'Voice minutes that cycle', 'sitestaffr' ) : __( 'Voice minutes this cycle', 'sitestaffr' );
}

// Where conversations started (#592 round 7, 5-rev2), the same count the shared report prints (#605).
$usage_sources = SiteStaffr_Usage_Cycle::sources( $period_start_dt, $period_end_dt );

// A Free or comped site that never subscribed has no billing portal to open.
$show_manage_subscription = ! ( ( $usage_is_free || $usage_is_exempt ) && empty( $billing_cache['subscription_current_period_end'] ) );

// Plans a trial, Free, canceled or ended-trial site can start: never a smaller one than today's.
$usage_choose_plans = array();
if ( $usage_is_trial || $usage_is_free || $usage_is_canceled || $usage_trial_ended ) {
	$usage_choose_plans = $usage_plans;
}
// The trial panel names the smallest plan that holds a month at this pace.
$usage_trial_fit = $usage_is_trial ? SiteStaffr_Usage_Keep_Voice::pace_fit_plan( $usage_plans, $usage_pace ) : null;
// The slim plan card (round 4, mockup 1): a name, a few facts and one action, one situation at a time.
$usage_plan_title  = ( null !== $usage_plan && ! $usage_is_free && ! $usage_is_trial && ! $usage_trial_ended )
	/* translators: %s: plan name, like "Business". */
	? sprintf( __( '%s plan', 'sitestaffr' ), $usage_plan_name )
	: $usage_plan_name;
$usage_plan_facts  = array(); // Escaped html, <b> allowed.
$usage_plan_action = $show_manage_subscription ? 'portal' : '';
$usage_plan_chooser_label = '';
$usage_free_at_cap = $usage_is_free && null !== $usage_free_usage && $usage_free_usage['limit'] > 0 && $usage_free_usage['used'] >= $usage_free_usage['limit'];
// A paid_price() result as the plan card says it: "$69 a month", "$690 a year", or nothing at $0.
$usage_price_text = static function ( array $price ) {
	if ( $price['cents'] <= 0 ) {
		return '';
	}
	/* translators: %s: the price in dollars. */
	return esc_html( sprintf( 'year' === $price['interval'] ? __( '$%s a year', 'sitestaffr' ) : __( '$%s a month', 'sitestaffr' ), $price['amount'] ) );
};
$usage_price_fact  = $usage_price_text( $usage_price );
if ( $usage_is_exempt ) {
	/*
	 * No voice cap (mockup 3, approved 2026-10-26), one of three situations. Paying: the middleware
	 * sent the subscription's real charge, so it is a Stripe customer whose voice is not metered.
	 * Comped on a plan: "No charge". Comped set up as a trial or with no plan: "Complimentary".
	 */
	$usage_exempt_price = SiteStaffr_Usage_Keep_Voice::paid_price( null !== $usage_plan ? (int) $usage_plan['price'] : 0, is_array( $billing_cache ) ? $billing_cache : array() );
	$usage_exempt_renew = ! empty( $billing_cache['subscription_current_period_end'] ) ? (int) strtotime( $billing_cache['subscription_current_period_end'] ) : 0;
	if ( $usage_exempt_price['real'] && $usage_exempt_price['cents'] > 0 && null !== $usage_plan ) {
		$usage_plan_facts[] = $usage_price_text( $usage_exempt_price );
		if ( $usage_exempt_renew > $usage_now_ts ) {
			/* translators: %s: renewal date, like "Nov 3". */
			$usage_plan_facts[] = esc_html( sprintf( __( 'Renews %s', 'sitestaffr' ), wp_date( 'M j', $usage_exempt_renew, $usage_display_tz ) ) );
		}
	} elseif ( null !== $usage_plan && 'trial' !== $plan_key ) {
		$usage_plan_facts[] = esc_html__( 'No charge', 'sitestaffr' );
		$usage_plan_action  = 'support';
	} else {
		$usage_plan_title  = __( 'Complimentary', 'sitestaffr' );
		$usage_plan_action = 'support';
	}
	$usage_plan_facts[] = esc_html__( 'No voice cap', 'sitestaffr' );
} elseif ( $usage_is_free ) {
	if ( null !== $usage_free_usage ) {
		/* translators: %s: conversations a month on the Free plan. */
		$usage_plan_facts[] = esc_html( sprintf( __( 'Text chat, %s AI conversations a month', 'sitestaffr' ), $usage_n( $usage_free_usage['limit'] ) ) );
		if ( null !== $usage_free_usage['resets_ts'] ) {
			/* translators: %s: day the Free month resets, like "November 1". */
			$usage_plan_facts[] = esc_html( sprintf( __( 'Resets %s', 'sitestaffr' ), SiteStaffr_Free_Plan::format_date( $usage_free_usage['resets_ts'] ) ) );
		}
	}
	if ( ! $usage_free_at_cap ) {
		$usage_plan_facts[] = esc_html__( 'Voice comes with a paid plan', 'sitestaffr' );
	}
	$usage_plan_action        = 'chooser';
	$usage_plan_chooser_label = $usage_free_at_cap ? __( 'Restore full access', 'sitestaffr' ) : __( 'Compare paid plans', 'sitestaffr' );
} elseif ( $usage_is_trial ) {
	// Choose now and the days left come off the first bill (#665, journey round 1 mockup 3-usage).
	// Only while the middleware sends today's count; until then the bar keeps its old facts.
	$usage_credit_days = class_exists( 'SiteStaffr_Billing_State' ) ? SiteStaffr_Billing_State::trial_credit_days( $billing_cache, $usage_now_ts ) : 0;
	if ( '' !== $usage_reset_label && $usage_credit_days > 0 ) {
		/* translators: 1: day the trial ends, like "October 31". 2: trial days left. */
		$usage_plan_facts[] = esc_html( sprintf( _n( 'Ends %1$s, %2$s day left', 'Ends %1$s, %2$s days left', $usage_credit_days, 'sitestaffr' ), $usage_reset_label, $usage_n( $usage_credit_days ) ) );
	} elseif ( '' !== $usage_reset_label ) {
		/* translators: %s: day the trial ends, like "October 31". */
		$usage_plan_facts[] = esc_html( sprintf( __( 'Ends %s', 'sitestaffr' ), $usage_reset_label ) );
	}
	if ( $usage_credit_days > 0 ) {
		$usage_plan_facts[] = sprintf(
			/* translators: 1: "Choose now:" in bold. 2: trial days left. */
			esc_html( _n( '%1$s the %2$s day left comes off your first bill', '%1$s the %2$s days left come off your first bill', $usage_credit_days, 'sitestaffr' ) ),
			'<b class="sitestaffr-ub-credit">' . esc_html__( 'Choose now:', 'sitestaffr' ) . '</b>',
			esc_html( $usage_n( $usage_credit_days ) )
		);
	} else {
		/* translators: %s: voice minutes in the trial. */
		$usage_plan_facts[] = esc_html( sprintf( __( '%s voice minutes in the trial', 'sitestaffr' ), $usage_n( $included_quota_minutes ) ) );
	}
	if ( null !== $usage_trial_fit ) {
		/* translators: %s: plan, like "Business". */
		$usage_plan_facts[] = sprintf( esc_html__( '%s covers your pace', 'sitestaffr' ), '<b>' . esc_html( $usage_trial_fit['label'] ) . '</b>' );
	}
	$usage_plan_action        = 'chooser';
	$usage_plan_chooser_label = __( 'Choose a plan', 'sitestaffr' );
} elseif ( $usage_trial_ended ) {
	$usage_plan_facts[]       = esc_html__( 'Ended, so voice is off', 'sitestaffr' );
	$usage_plan_action        = 'chooser';
	$usage_plan_chooser_label = __( 'Choose a plan', 'sitestaffr' );
} elseif ( $usage_is_canceled ) {
	$usage_plan_facts[]       = esc_html__( 'Canceled', 'sitestaffr' );
	$usage_plan_facts[]       = esc_html__( 'Nothing more will be charged', 'sitestaffr' );
	$usage_plan_facts[]       = esc_html__( 'Then the Free plan: text chat, 50 conversations a month', 'sitestaffr' );
	$usage_plan_action        = 'chooser';
	$usage_plan_chooser_label = __( 'Restart a plan', 'sitestaffr' );
} elseif ( $usage_payment_due ) {
	if ( '' !== $usage_price_fact && ! empty( $billing_cache['subscription_current_period_start'] ) ) {
		/* translators: 1: the price in dollars, 2: the day it was due, like "October 1". */
		$usage_plan_facts[] = sprintf( esc_html__( '$%1$s was due %2$s', 'sitestaffr' ), esc_html( $usage_price['amount'] ), '<b>' . esc_html( wp_date( 'F j', strtotime( $billing_cache['subscription_current_period_start'] ), $usage_display_tz ) ) . '</b>' );
	}
	/* translators: %s: voice minutes a month. */
	$usage_plan_facts[] = esc_html( sprintf( __( '%s voice minutes a month', 'sitestaffr' ), $usage_n( $included_quota_minutes ) ) );
} elseif ( $scheduled_downgrade_plan && isset( $usage_plans[ $scheduled_downgrade_plan ] ) ) {
	$usage_down = $usage_plans[ $scheduled_downgrade_plan ];
	if ( '' !== $usage_price_fact ) {
		$usage_plan_facts[] = $usage_price_fact;
	}
	/* translators: 1: plan, like "Starter". 2: the day it starts, like "November 1". */
	$usage_plan_facts[] = sprintf( esc_html__( 'Changes to %1$s on %2$s', 'sitestaffr' ), '<b>' . esc_html( $usage_down['label'] ) . '</b>', esc_html( $usage_reset_label ) );
	if ( $usage_pace['has_pace'] && (int) $usage_pace['month'] > (int) $usage_down['minutes'] ) {
		/* translators: 1: plan, 2: its voice minutes, 3: minutes a month at this pace. */
		$usage_plan_facts[] = esc_html( sprintf( __( '%1$s has %2$s voice minutes; you use about %3$s', 'sitestaffr' ), $usage_down['label'], $usage_n( $usage_down['minutes'] ), $usage_n( SiteStaffr_Usage_Keep_Voice::about( $usage_pace['month'] ) ) ) );
	}
	$usage_plan_action = 'keep_plan';
} else {
	if ( '' !== $usage_price_fact ) {
		$usage_plan_facts[] = $usage_price_fact;
	}
	// The plan renews when Stripe bills it: a yearly plan's minutes reset monthly, its price yearly.
	$usage_renews_ts = ( $usage_monthly_reset_ts > 0 && ! empty( $billing_cache['subscription_current_period_end'] ) ) ? (int) strtotime( $billing_cache['subscription_current_period_end'] ) : $usage_reset_ts;
	if ( '' !== $usage_reset_label && $usage_renews_ts > $usage_now_ts ) {
		/* translators: %s: renewal date, like "Nov 1". */
		$usage_plan_facts[] = esc_html( sprintf( __( 'Renews %s', 'sitestaffr' ), wp_date( wp_date( 'Y', $usage_renews_ts, $usage_display_tz ) !== wp_date( 'Y', $usage_now_ts, $usage_display_tz ) ? 'M j, Y' : 'M j', $usage_renews_ts, $usage_display_tz ) ) );
	}
	/* translators: %s: voice minutes a month. */
	$usage_plan_facts[] = esc_html( sprintf( __( '%s voice minutes a month', 'sitestaffr' ), $usage_n( $included_quota_minutes ) ) );
}

/*
 * Move up a plan from the plan card (#592 round 6, 1-rev1): the next plan up only, and only on an
 * active paid plan with nothing else to sort out first. Never on the top plan, a trial, Free, a
 * canceled or past-due plan, a comped site, or while a downgrade is scheduled (that card offers
 * "Keep" instead). The server refuses any other target too (ajax_preview_upgrade) and reads the
 * billing cache through the same method, so a missing or partial cache hides the button (#663).
 */
$usage_move_next = ( 'portal' === $usage_plan_action && ! $usage_payment_due && ! $usage_is_canceled )
	? SiteStaffr_Usage_Keep_Voice::move_up_plan_from_cache( $billing_cache, $usage_plans, (bool) $scheduled_downgrade_plan )
	: null;
// Keep voice answering offers the same move, so it follows the endpoints' rule too (a yearly plan
// or a pending cancellation gets the minutes pack alone).
if ( null !== $usage_offer && null === SiteStaffr_Usage_Keep_Voice::move_up_plan_from_cache( $billing_cache, $usage_plans ) ) {
	$usage_offer['next'] = null;
}

// The window both "Move to ..." buttons open: the plan card's, or Keep voice answering's (the same next plan up).
$usage_move_target = null !== $usage_move_next ? $usage_move_next : ( ( null !== $usage_offer && null !== $usage_offer['next'] ) ? $usage_offer['next'] : null );

// The voice minutes card: what the ring says under "voice minutes", one line.
$usage_ring_sub = '';
if ( $usage_payment_due ) {
	$usage_ring_sub = __( 'Kept while the payment is sorted out', 'sitestaffr' );
} elseif ( $usage_is_canceled ) {
	$usage_ring_sub = __( 'Add-on minutes never expire', 'sitestaffr' );
} elseif ( $usage_trial_ended ) {
	$usage_ring_sub = __( 'The trial has ended', 'sitestaffr' );
} elseif ( 'out' === $usage_minutes_state ) {
	$usage_ring_sub = __( 'Voice is off', 'sitestaffr' );
} elseif ( 'short' === $usage_minutes_state && '' !== $usage_runs_out_label ) {
	// A no-break space keeps "Oct 29" together when the line wraps in the card.
	/* translators: %s: the day the voice minutes run out at this pace, like "Oct 29". */
	$usage_ring_sub = sprintf( __( 'Runs out around %s', 'sitestaffr' ), str_replace( ' ', "\xC2\xA0", $usage_runs_out_day ) );
} elseif ( $usage_reset_ts ) {
	$usage_ring_sub = $usage_is_trial
		/* translators: %s: day the trial ends, like "Oct 31". */
		? sprintf( __( 'Trial ends %s', 'sitestaffr' ), wp_date( 'M j', $usage_reset_ts, $usage_display_tz ) )
		/* translators: %s: day the minutes reset, like "Nov 1". */
		: sprintf( __( 'Resets %s', 'sitestaffr' ), SiteStaffr_Usage_Cycle::reset_date( $usage_reset_ts, 'M j', $usage_display_tz ) );
}
$usage_ring_arc = $voice_cycle_minutes > 0 ? round( SiteStaffr_Dashboard_Report::RING_LENGTH * (int) $total / $voice_cycle_minutes, 1 ) : 0;
// The ring's tooltip (#592 round 5, mockup 3): used and left, the reset, and where the pace ends up by then.
/* translators: 1: voice minutes used, 2: voice minutes left. */
$usage_ring_tip = array( sprintf( __( '%1$s used, %2$s left', 'sitestaffr' ), $usage_n( $usage_allowance_used ), $usage_n( $total ) ) );
if ( $usage_reset_ts && ! $is_historical_cycle ) {
	$usage_ring_tip[] = $usage_is_trial
		/* translators: %s: day the trial ends, like "Oct 31". */
		? sprintf( __( 'Trial ends %s', 'sitestaffr' ), wp_date( 'M j', $usage_reset_ts, $usage_display_tz ) )
		/* translators: %s: day the minutes reset, like "Nov 1". */
		: sprintf( __( 'Resets %s', 'sitestaffr' ), SiteStaffr_Usage_Cycle::reset_date( $usage_reset_ts, 'M j', $usage_display_tz ) );
	if ( $usage_pace['has_pace'] ) {
		/* translators: %s: voice minutes used by the reset at this pace. */
		$usage_ring_tip[] = sprintf( __( 'About %s by then at this pace', 'sitestaffr' ), $usage_n( SiteStaffr_Usage_Keep_Voice::about( (int) $usage_allowance_used + $usage_pace['need'] ) ) );
	}
}

// No voice cap (mockup 3): the ring is this cycle's voice minutes against the cycle before's, never a cap.
$usage_prev_minutes = is_array( $usage_prev_stats ) ? (int) $usage_prev_stats['minutes_used'] : 0;
$usage_vs_prev_arc  = $usage_prev_minutes > 0 ? round( SiteStaffr_Dashboard_Report::RING_LENGTH * min( 1, (int) $total_used / $usage_prev_minutes ), 1 ) : 0;

$billing_success_messages = array(
	'checkout_success'   => __( 'Checkout completed. Billing state will sync automatically in a few moments.', 'sitestaffr' ),
	'checkout_canceled'  => __( 'Checkout was canceled. No changes were made.', 'sitestaffr' ),
	'portal_return'      => __( 'Returned from customer portal.', 'sitestaffr' ),
	'downgrade_canceled' => __( 'Scheduled downgrade canceled. Your current plan will continue.', 'sitestaffr' ),
);

$billing_error_messages = array(
	'missing_account'          => __( 'Billing account ID is missing. Re-run site registration before using billing actions.', 'sitestaffr' ),
	'invalid_request'          => __( 'Invalid billing request.', 'sitestaffr' ),
	'invalid_plan'             => __( 'Invalid plan selected.', 'sitestaffr' ),
	'invalid_addon'            => __( 'Invalid add-on selected.', 'sitestaffr' ),
	'request_failed'           => __( 'Could not reach billing service. Please try again.', 'sitestaffr' ),
	'has_plan'                 => __( 'This site already has a plan, so nothing was charged.', 'sitestaffr' ) . ' ' . __( 'Questions about your plan? Write to support@sitestaffr.com.', 'sitestaffr' ),
	'invalid_response'         => __( 'Billing service returned an unexpected response. Please try again.', 'sitestaffr' ),
	'missing_middleware_url'   => __( 'Billing configuration is incomplete (missing middleware URL).', 'sitestaffr' ),
	'missing_api_secret'       => __( 'Billing configuration is incomplete (missing API secret).', 'sitestaffr' ),
	'invalid_redirect_host'    => __( 'Billing service returned an untrusted redirect URL.', 'sitestaffr' ),
	// The renewal billed the lower plan before Keep my plan arrived. The move-up offer works once
	// the renewal lands, which normally takes seconds.
	'downgrade_already_billed' => __( 'Your plan already renewed on the lower plan, so it can no longer be kept. Give this page a minute to catch up, then reload it and move back up a plan from here.', 'sitestaffr' ),
);

// Shareable analytics report (print-ready standalone page, leads-page model).
$usage_report_url = class_exists( 'SiteStaffr_Usage_Report' ) ? SiteStaffr_Usage_Report::get_page_url() : '';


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
			<h1 class="sitestaffr-rc-title"><?php esc_html_e( 'Usage & Billing', 'sitestaffr' ); ?></h1>
			<div class="sitestaffr-ub-tools">
				<span class="sitestaffr-ub-cycle">
					<?php if ( '' !== $older_cycle_url ) : ?>
						<a class="sitestaffr-cycle-nav-btn" href="<?php echo esc_url( $older_cycle_url ); ?>" aria-label="<?php esc_attr_e( 'Previous cycle', 'sitestaffr' ); ?>"><?php echo $usage_icon( 'prev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses above. ?></a>
					<?php else : ?>
						<a class="is-off" aria-hidden="true"><?php echo $usage_icon( 'prev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<?php endif; ?>
					<span><?php echo esc_html( $usage_summary['name'] ); ?></span>
					<?php if ( '' !== $newer_cycle_url ) : ?>
						<a class="sitestaffr-cycle-nav-btn" href="<?php echo esc_url( $newer_cycle_url ); ?>" aria-label="<?php esc_attr_e( 'Next cycle', 'sitestaffr' ); ?>"><?php echo $usage_icon( 'next' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<?php else : ?>
						<a class="is-off" aria-hidden="true"><?php echo $usage_icon( 'next' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<?php endif; ?>
				</span>
				<?php if ( '' !== $usage_report_url ) : ?>
					<?php // The report is the thing to print or share: it opens in a new tab, and its address is the share link. An icon with a tooltip, as on the Dashboard (#592 round 6, mockup 3). ?>
					<a class="sitestaffr-rc-btn sitestaffr-rc-btn--sm sitestaffr-rc-btn--ghost sitestaffr-rc-print sitestaffr-ub-report-link" href="<?php echo esc_url( add_query_arg( 'cycle', max( 0, $selected_cycle_offset ), $usage_report_url ) ); ?>" target="_blank" rel="noopener" aria-label="<?php esc_attr_e( 'Print or share', 'sitestaffr' ); ?>" data-tip-h="<?php esc_attr_e( 'Print or share', 'sitestaffr' ); ?>" data-tip-pos="below">
						<?php echo $usage_icon( 'print', 'sitestaffr-rc-print-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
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
					} elseif ( SiteStaffr_Billing_State::past_due_on_free_text( $billing_cache ) ) {
						esc_html_e( 'Your last payment did not go through, so voice is off and your agent answers by text on the Free plan. Update your card to turn everything back on.', 'sitestaffr' );
					} elseif ( ! empty( $billing_cache['past_due_text_free'] ) && SiteStaffr_Billing_State::in_grace( $billing_cache ) ) {
						esc_html_e( 'Your last payment did not go through. Your agent keeps answering for a short grace period, then voice turns off and text chat runs on the Free plan. Update your card to keep it all on.', 'sitestaffr' );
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

		<div class="sitestaffr-rc-scores sitestaffr-ub-kpis<?php echo $usage_summary['has_voice'] ? '' : ' is-three'; ?>">
			<?php if ( $usage_is_free ) : ?>
				<div class="sitestaffr-rc-score">
					<?php if ( null !== $usage_free_usage ) : ?>
						<?php /* translators: 1: conversations used this month, 2: monthly limit. */ ?>
						<b><?php echo esc_html( sprintf( __( '%1$s of %2$s', 'sitestaffr' ), $usage_n( $usage_free_usage['used'] ), $usage_n( $usage_free_usage['limit'] ) ) ); ?></b>
						<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'AI conversations this month', 'sitestaffr' ); ?></div>
						<?php if ( null !== $usage_free_usage['resets_ts'] ) : ?>
							<div class="sitestaffr-rc-sub">
							<?php
							echo esc_html(
								$usage_free_at_cap
									/* translators: %s: day the Free month resets, like "November 1". */
									? sprintf( __( 'Visitors see your contact form until %s', 'sitestaffr' ), SiteStaffr_Free_Plan::format_date( $usage_free_usage['resets_ts'] ) )
									/* translators: %s: day the Free month resets, like "November 1". */
									: sprintf( __( 'Resets %s', 'sitestaffr' ), SiteStaffr_Free_Plan::format_date( $usage_free_usage['resets_ts'] ) )
							);
							?>
							</div>
						<?php endif; ?>
					<?php else : ?>
						<b><?php esc_html_e( 'Free', 'sitestaffr' ); ?></b>
						<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'text chat', 'sitestaffr' ); ?></div>
					<?php endif; ?>
				</div>
			<?php elseif ( $usage_metered ) : ?>
				<div class="sitestaffr-rc-score sitestaffr-ub-ringcard sitestaffr-rc-mins<?php echo 'ok' === $usage_minutes_state ? '' : esc_attr( ' is-' . $usage_minutes_state ); ?>" data-usage-metric="minutes-used" data-value="<?php echo esc_attr( (int) $total_used ); ?>">
					<?php /* translators: 1: voice minutes left, 2: voice minutes this cycle. */ ?>
					<div class="sitestaffr-rc-ring has-tip" role="img" tabindex="0" aria-label="<?php echo esc_attr( sprintf( __( '%1$d of %2$d voice minutes left', 'sitestaffr' ), (int) $total, (int) $voice_cycle_minutes ) ); ?>" data-tip-h="<?php echo esc_attr( $usage_ring_tip[0] ); ?>" data-tip="<?php echo esc_attr( implode( '|', array_slice( $usage_ring_tip, 1 ) ) ); ?>" data-tip-pos="right">
						<svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
							<circle class="sitestaffr-rc-ring-track" cx="60" cy="60" r="52"/>
							<?php if ( $usage_ring_arc > 0 ) : ?>
							<circle class="sitestaffr-rc-ring-arc" cx="60" cy="60" r="52" stroke-dasharray="<?php echo esc_attr( $usage_ring_arc . ' ' . SiteStaffr_Dashboard_Report::RING_LENGTH ); ?>" transform="rotate(-90 60 60)"/>
							<?php endif; ?>
						</svg>
						<?php $usage_left_text = $usage_n( $total ); ?>
						<div class="sitestaffr-rc-ring-n<?php echo strlen( $usage_left_text ) > 3 ? ' is-long' : ''; ?>">
							<b><?php echo esc_html( $usage_left_text ); ?></b>
							<?php /* translators: %s: voice minutes this cycle, like "300". */ ?>
							<span><?php echo esc_html( sprintf( __( 'of %s left', 'sitestaffr' ), $usage_n( $voice_cycle_minutes ) ) ); ?></span>
						</div>
					</div>
					<div>
						<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'voice minutes', 'sitestaffr' ); ?></div>
						<?php if ( '' !== $usage_ring_sub ) : ?>
							<div class="sitestaffr-rc-sub"><?php echo esc_html( $usage_ring_sub ); ?></div>
						<?php endif; ?>
					</div>
				</div>
			<?php elseif ( $usage_is_exempt && $usage_vs_prev_arc > 0 ) : ?>
				<?php // No voice cap (mockup 3): the ring is this cycle against the cycle before, never against a cap. ?>
				<div class="sitestaffr-rc-score sitestaffr-ub-ringcard" data-usage-metric="minutes-used" data-value="<?php echo esc_attr( (int) $total_used ); ?>">
					<?php /* translators: 1: voice minutes this cycle, 2: "268 in September". */ ?>
					<div class="sitestaffr-rc-ring" role="img" aria-label="<?php echo esc_attr( sprintf( __( '%1$s voice minutes, %2$s', 'sitestaffr' ), $usage_n( $total_used ), $usage_summary['compare']['minutes'] ) ); ?>">
						<svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
							<circle class="sitestaffr-rc-ring-track" cx="60" cy="60" r="52"/>
							<circle class="sitestaffr-rc-ring-arc" cx="60" cy="60" r="52" stroke-dasharray="<?php echo esc_attr( $usage_vs_prev_arc . ' ' . SiteStaffr_Dashboard_Report::RING_LENGTH ); ?>" transform="rotate(-90 60 60)"/>
						</svg>
						<?php $usage_used_text = $usage_n( $total_used ); ?>
						<div class="sitestaffr-rc-ring-n<?php echo strlen( $usage_used_text ) > 3 ? ' is-long' : ''; ?>">
							<b><?php echo esc_html( $usage_used_text ); ?></b>
							<span><?php esc_html_e( 'min', 'sitestaffr' ); ?></span>
						</div>
					</div>
					<div>
						<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'voice minutes', 'sitestaffr' ); ?></div>
						<div class="sitestaffr-rc-sub"><?php echo esc_html( $usage_summary['compare']['minutes'] ); ?></div>
					</div>
				</div>
			<?php else : ?>
				<?php // A past cycle, or no cycle before to compare with: the number, as the report prints it. ?>
				<div class="sitestaffr-rc-score" data-usage-metric="minutes-used" data-value="<?php echo esc_attr( (int) $total_used ); ?>">
					<b><?php echo esc_html( $usage_n( $total_used ) ); ?></b>
					<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'voice minutes', 'sitestaffr' ); ?></div>
					<?php if ( '' !== $usage_summary['compare']['minutes'] ) : ?>
						<div class="sitestaffr-rc-sub"><?php echo esc_html( $usage_summary['compare']['minutes'] ); ?></div>
					<?php elseif ( null !== $cycle_capacity_minutes && $cycle_capacity_minutes > 0 ) : ?>
						<?php /* translators: %s: voice minutes the cycle held. */ ?>
						<div class="sitestaffr-rc-sub"><?php echo esc_html( sprintf( __( 'of %s', 'sitestaffr' ), $usage_n( $cycle_capacity_minutes ) ) ); ?></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<div class="sitestaffr-rc-score">
				<b data-usage-metric="leads"><?php echo esc_html( $usage_n( $cycle_leads_count ) ); ?></b>
				<div class="sitestaffr-rc-lbl"><?php echo esc_html( _n( 'lead', 'leads', (int) $cycle_leads_count, 'sitestaffr' ) ); ?></div>
				<?php if ( '' !== $usage_summary['compare']['leads'] ) : ?>
					<div class="sitestaffr-rc-sub"><?php echo wp_kses( $usage_summary['compare']['leads'], SiteStaffr_Usage_Summary::KSES ); ?></div>
				<?php endif; ?>
			</div>
			<div class="sitestaffr-rc-score">
				<b data-usage-metric="conversations"><?php echo esc_html( $usage_n( $total_conversations_count ) ); ?></b>
				<div class="sitestaffr-rc-lbl"><?php echo esc_html( _n( 'conversation', 'conversations', (int) $total_conversations_count, 'sitestaffr' ) ); ?></div>
				<?php if ( '' !== $usage_summary['compare']['conversations'] ) : ?>
					<div class="sitestaffr-rc-sub"><?php echo wp_kses( $usage_summary['compare']['conversations'], SiteStaffr_Usage_Summary::KSES ); ?></div>
				<?php endif; ?>
			</div>
			<?php if ( $usage_summary['has_voice'] ) : ?>
			<div class="sitestaffr-rc-score">
				<b class="sitestaffr-ub-len"><?php echo esc_html( $usage_summary['avg'] ); ?></b>
				<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'avg voice conversation', 'sitestaffr' ); ?></div>
				<?php if ( '' !== $usage_summary['compare']['avg'] ) : ?>
					<div class="sitestaffr-rc-sub"><?php echo esc_html( $usage_summary['compare']['avg'] ); ?></div>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</div>

		<section class="sitestaffr-rc-panel sitestaffr-ub-plan sitestaffr-ub-gap" id="purchase-minutes" aria-label="<?php esc_attr_e( 'Your plan', 'sitestaffr' ); ?>">
			<div class="sitestaffr-ub-planbar">
				<span class="sitestaffr-ub-plan-name"><?php echo $usage_icon( 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( $usage_plan_title ); ?></span>
				<?php if ( ! empty( $usage_plan_facts ) ) : ?>
					<ul class="sitestaffr-ub-plan-facts">
						<?php foreach ( $usage_plan_facts as $usage_fact ) : ?>
							<li><?php echo wp_kses( $usage_fact, array( 'b' => array( 'class' => true ) ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( 'portal' === $usage_plan_action && null !== $usage_move_next ) : ?>
					<?php // Manage billing steps back to a link so the one button is the move up (#592 round 6, 1-rev1). ?>
					<div class="sitestaffr-ub-plan-act sitestaffr-ub-plan-acts">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" class="sitestaffr-billing-note-manage-form">
							<input type="hidden" name="action" value="sitestaffr_billing_portal">
							<?php wp_nonce_field( 'sitestaffr_billing_portal' ); ?>
							<button type="submit" class="sitestaffr-ub-textlink sitestaffr-button-manage-subscription"><?php esc_html_e( 'Manage billing', 'sitestaffr' ); ?></button>
						</form>
						<?php /* translators: %s: the plan, like "Pro". */ ?>
						<button type="button" class="sitestaffr-ub-ghost sitestaffr-upgrade-plan-card sitestaffr-ub-move" data-plan="<?php echo esc_attr( $usage_move_next['key'] ); ?>"><?php echo esc_html( sprintf( __( 'Move to %s', 'sitestaffr' ), $usage_move_next['label'] ) ); ?></button>
					</div>
				<?php elseif ( 'portal' === $usage_plan_action ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" class="sitestaffr-ub-plan-act sitestaffr-billing-note-manage-form">
						<input type="hidden" name="action" value="sitestaffr_billing_portal">
						<?php wp_nonce_field( 'sitestaffr_billing_portal' ); ?>
						<button type="submit" class="sitestaffr-ub-ghost sitestaffr-button-manage-subscription"><?php echo $usage_icon( 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Manage billing', 'sitestaffr' ); ?></button>
					</form>
				<?php elseif ( 'keep_plan' === $usage_plan_action ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sitestaffr-ub-plan-act sitestaffr-ub-cancel-downgrade">
						<input type="hidden" name="action" value="sitestaffr_cancel_downgrade">
						<?php wp_nonce_field( 'sitestaffr_cancel_downgrade' ); ?>
						<?php /* translators: %s: the current plan, like "Business". */ ?>
						<button type="submit" class="sitestaffr-ub-ghost"><?php echo esc_html( sprintf( __( 'Keep %s', 'sitestaffr' ), $usage_plan_name ) ); ?></button>
					</form>
				<?php elseif ( 'chooser' === $usage_plan_action ) : ?>
					<button type="button" class="sitestaffr-ub-ghost sitestaffr-ub-plan-act" data-open-plan-chooser><?php echo esc_html( $usage_plan_chooser_label ); ?></button>
				<?php elseif ( 'support' === $usage_plan_action ) : ?>
					<a class="sitestaffr-ub-ghost sitestaffr-ub-plan-act" href="<?php echo esc_url( 'mailto:support@sitestaffr.com' ); ?>"><?php echo $usage_icon( 'chat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Contact support', 'sitestaffr' ); ?></a>
				<?php endif; ?>
			</div>
			<?php if ( null !== $usage_offer ) : ?>
				<?php $offer_next = $usage_offer['next']; ?>
				<div class="sitestaffr-kv" role="status">
					<p class="sitestaffr-kv-msg"><?php echo $usage_icon( $usage_offer['used_up'] ? 'mic' : 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>
					<?php
					if ( $usage_offer['used_up'] ) {
						echo wp_kses(
							sprintf(
								/* translators: 1: "Turn voice back on." in bold. 2: day the minutes reset, like "Nov 1". */
								esc_html__( '%1$s Your voice minutes ran out, so visitors can type but not talk until you add minutes or they reset %2$s.', 'sitestaffr' ),
								'<b>' . esc_html__( 'Turn voice back on.', 'sitestaffr' ) . '</b>',
								esc_html( SiteStaffr_Usage_Cycle::reset_date( $usage_reset_ts, 'M j', $usage_display_tz ) )
							),
							array( 'b' => array() )
						);
					} else {
						echo wp_kses(
							sprintf(
								/* translators: 1: "Keep voice answering." in bold. 2: run-out day, like "Oct 29". 3: minutes short. 4: reset day, like "Nov 1". */
								esc_html__( '%1$s Minutes run out around %2$s, about %3$s short of the %4$s reset.', 'sitestaffr' ),
								'<b>' . esc_html__( 'Keep voice answering.', 'sitestaffr' ) . '</b>',
								esc_html( $usage_runs_out_day ),
								esc_html( $usage_n( SiteStaffr_Usage_Keep_Voice::about( $usage_offer['shortfall'] ) ) ),
								esc_html( SiteStaffr_Usage_Cycle::reset_date( $usage_reset_ts, 'M j', $usage_display_tz ) )
							),
							array( 'b' => array() )
						);
					}
					?>
					</span></p>
					<div class="sitestaffr-kv-btns">
						<?php /* translators: 1: voice minutes, 2: price in dollars. */ ?>
						<button type="button" class="sitestaffr-ub-btn" data-open-buy-modal data-buy-packs="<?php echo esc_attr( $usage_offer['packs'] ); ?>"><?php echo $usage_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( __( 'Add %1$s minutes for $%2$s', 'sitestaffr' ), $usage_n( $usage_offer['pack_minutes'] ), $usage_n( $usage_offer['pack_price'] ) ) ); ?></button>
						<?php if ( null !== $offer_next ) : ?>
							<?php /* translators: %s: the plan, like "Pro". */ ?>
							<button type="button" class="sitestaffr-ub-ghost sitestaffr-upgrade-plan-card sitestaffr-kv-move" data-plan="<?php echo esc_attr( $offer_next['key'] ); ?>"><?php echo esc_html( sprintf( __( 'Move to %s', 'sitestaffr' ), $offer_next['label'] ) ); ?></button>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		</section>

		<?php if ( ! empty( $usage_summary['highlights'] ) ) : ?>
			<ul class="sitestaffr-ch-hl sitestaffr-ub-gap" aria-label="<?php esc_attr_e( 'Highlights', 'sitestaffr' ); ?>">
				<?php foreach ( $usage_summary['highlights'] as $usage_hl ) : ?>
					<li><?php echo $usage_icon( $usage_hl['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><b<?php echo '' !== $usage_hl['title'] ? ' title="' . esc_attr( $usage_hl['title'] ) . '"' : ''; ?>><?php echo esc_html( $usage_hl['value'] ); ?></b><span><?php echo esc_html( $usage_hl['label'] ); ?></span></div></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php $usage_show_voice_chart = ! $usage_is_free && $usage_summary['has_voice']; ?>
		<div class="sitestaffr-ub-two sitestaffr-ub-gap<?php echo $usage_show_voice_chart ? '' : ' is-one'; ?>">
			<?php if ( $usage_show_voice_chart ) : ?>
			<section class="sitestaffr-rc-panel sitestaffr-ub-last">
				<h3><?php echo esc_html( $usage_voice_chart_title ); ?></h3>
				<div class="sitestaffr-ub-chart-lg"><?php echo SiteStaffr_Usage_Charts::running_total( array_merge( $chart_in, array( 'x_labels' => SiteStaffr_Usage_Charts::axis( $selected_cycle_start_ts, $chart_days, $chart_now_i, $usage_display_tz, 'lg', false ) ) ), 'lg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes. ?></div>
				<div class="sitestaffr-ub-chart-sm"><?php echo SiteStaffr_Usage_Charts::running_total( array_merge( $chart_in, array( 'x_labels' => SiteStaffr_Usage_Charts::axis( $selected_cycle_start_ts, $chart_days, $chart_now_i, $usage_display_tz, 'sm', false ) ) ), 'sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</section>
			<?php endif; ?>
			<section class="sitestaffr-rc-panel">
				<h3><?php esc_html_e( 'Conversations a day', 'sitestaffr' ); ?></h3>
				<?php
				$usage_bars_in = array(
					'values' => array_column( $usage_summary['days'], 'conversations' ),
					'days'   => $chart_days,
					/* translators: %s: the cycle, like "October 2026". */
					'aria'   => sprintf( __( 'Conversations each day, %s', 'sitestaffr' ), $usage_summary['name'] ),
					'empty'  => __( 'No conversations yet in this cycle.', 'sitestaffr' ),
					'tips'   => $usage_day_tips,
				);
				?>
				<div class="sitestaffr-ub-chart-lg"><?php echo SiteStaffr_Usage_Charts::daily_bars( array_merge( $usage_bars_in, array( 'x_labels' => SiteStaffr_Usage_Charts::axis( $selected_cycle_start_ts, $chart_days, $chart_now_i, $usage_display_tz, 'lg', true ) ) ), 'lg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<div class="sitestaffr-ub-chart-sm"><?php echo SiteStaffr_Usage_Charts::daily_bars( array_merge( $usage_bars_in, array( 'x_labels' => SiteStaffr_Usage_Charts::axis( $selected_cycle_start_ts, $chart_days, $chart_now_i, $usage_display_tz, 'sm', true ) ) ), 'sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</section>
		</div>

		<?php
		$usage_after = $usage_summary['after_hours'];
		$usage_three = (int) ( $voice_calls > 0 ) + (int) ( null !== $usage_after ) + 1;
		?>
		<div class="sitestaffr-ub-three sitestaffr-ub-gap n<?php echo (int) $usage_three; ?>">
			<?php if ( $voice_calls > 0 ) : ?>
			<section class="sitestaffr-rc-panel">
				<h3><?php esc_html_e( 'Voice and text', 'sitestaffr' ); ?></h3>
				<div class="sitestaffr-ch-donut-row">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes.
					echo SiteStaffr_Usage_Charts::donut(
						array(
							'part'       => $voice_calls,
							'whole'      => $voice_calls + $text_calls,
							'center'     => $usage_n( $voice_calls + $text_calls ),
							'center_sub' => __( 'total', 'sitestaffr' ),
							/* translators: 1: voice conversations, 2: text conversations. */
							'aria'       => sprintf( __( '%1$s voice, %2$s text', 'sitestaffr' ), $usage_n( $voice_calls ), $usage_n( $text_calls ) ),
							'tip'        => array(
								/* translators: %s: conversations. */
								sprintf( _n( '%s conversation', '%s conversations', $voice_calls + $text_calls, 'sitestaffr' ), $usage_n( $voice_calls + $text_calls ) ),
								/* translators: 1: voice conversations, 2: their share, like "14%". */
								sprintf( __( '%1$s voice (%2$s)', 'sitestaffr' ), $usage_n( $voice_calls ), (int) round( 100 * $voice_calls / max( 1, $voice_calls + $text_calls ) ) . '%' ),
								/* translators: 1: text conversations, 2: their share, like "86%". */
								sprintf( __( '%1$s text (%2$s)', 'sitestaffr' ), $usage_n( $text_calls ), (int) round( 100 * $text_calls / max( 1, $voice_calls + $text_calls ) ) . '%' ),
							),
						)
					);
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo SiteStaffr_Usage_Charts::legend(
						array(
							array( 'value' => $voice_calls, 'label' => __( 'voice', 'sitestaffr' ), 'dot' => '' ),
							array( 'value' => $text_calls, 'label' => __( 'text', 'sitestaffr' ), 'dot' => 'lo' ),
						)
					);
					?>
				</div>
			</section>
			<?php endif; ?>
			<?php if ( null !== $usage_after ) : ?>
			<section class="sitestaffr-rc-panel">
				<h3><?php esc_html_e( 'After hours', 'sitestaffr' ); ?></h3>
				<div class="sitestaffr-ch-donut-row">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes.
					echo SiteStaffr_Usage_Charts::donut(
						array(
							'part'       => (int) $usage_after['after_hours'],
							'whole'      => (int) $usage_after['total'],
							'center'     => (int) $usage_after['after_hours_pct'] . '%',
							'center_sub' => __( 'of all', 'sitestaffr' ),
							/* translators: %s: a share, like "33%". */
							'aria'       => sprintf( __( '%s of conversations came after hours', 'sitestaffr' ), (int) $usage_after['after_hours_pct'] . '%' ),
							'tip'        => array(
								/* translators: 1: conversations after hours, 2: all conversations. */
								sprintf( __( '%1$s of %2$s came after hours', 'sitestaffr' ), $usage_n( $usage_after['after_hours'] ), $usage_n( $usage_after['total'] ) ),
								/* translators: %s: leads from after-hours conversations. */
								sprintf( _n( '%s became a lead', '%s became leads', (int) $usage_after['after_hours_leads'], 'sitestaffr' ), $usage_n( $usage_after['after_hours_leads'] ) ),
							),
						)
					);
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo SiteStaffr_Usage_Charts::legend(
						array(
							/* translators: %s: all conversations, like "126". */
							array( 'value' => (int) $usage_after['after_hours'], 'label' => sprintf( __( 'of %s', 'sitestaffr' ), $usage_n( $usage_after['total'] ) ), 'dot' => '' ),
							array( 'value' => (int) $usage_after['after_hours_leads'], 'label' => __( 'leads', 'sitestaffr' ), 'dot' => 'no' ),
						)
					);
					?>
				</div>
			</section>
			<?php endif; ?>
			<section class="sitestaffr-rc-panel">
				<h3><?php esc_html_e( 'Leads by week', 'sitestaffr' ); ?></h3>
				<?php echo SiteStaffr_Usage_Charts::week_bars( $usage_summary['weeks'], 'lg', __( 'Leads by week', 'sitestaffr' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes. ?>
			</section>
		</div>

		<?php // Top pages beside Week by week, in place of the day-by-day table (#592 round 7, 5-rev2). ?>
		<div class="sitestaffr-ub-two sitestaffr-ub-gap<?php echo empty( $usage_summary['top_pages'] ) ? ' is-one' : ''; ?>">
			<?php if ( ! empty( $usage_summary['top_pages'] ) ) : ?>
			<section class="sitestaffr-rc-panel">
				<h3><?php esc_html_e( 'Top pages', 'sitestaffr' ); ?></h3>
				<?php echo SiteStaffr_Usage_Charts::pages_table( $usage_summary['top_pages'], __( 'Not recorded', 'sitestaffr' ), (string) wp_parse_url( sitestaffr_canonical_site_url(), PHP_URL_HOST ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes. ?>
			</section>
			<?php endif; ?>
			<section class="sitestaffr-rc-panel">
				<h3><?php echo esc_html( isset( $usage_summary['weeks'][0]['by'] ) && 'month' === $usage_summary['weeks'][0]['by'] ? __( 'Month by month', 'sitestaffr' ) : __( 'Week by week', 'sitestaffr' ) ); ?></h3>
				<?php echo SiteStaffr_Usage_Charts::weeks_table( $usage_summary['weeks'], $usage_summary['has_voice'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes. ?>
			</section>
		</div>

		<?php $usage_sources_html = SiteStaffr_Usage_Charts::sources( $usage_sources, admin_url( 'admin.php?page=sitestaffr-widget-settings#ws-tab-button' ) ); ?>
		<?php if ( '' !== $usage_sources_html ) : ?>
		<section class="sitestaffr-rc-panel sitestaffr-ub-gap sitestaffr-ub-sources">
			<h3><?php esc_html_e( 'Where conversations started', 'sitestaffr' ); ?></h3>
			<?php echo $usage_sources_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes. ?>
		</section>
		<?php endif; ?>
	</div>
</div>

<?php if ( null !== $usage_move_target ) : ?>
<!-- Move up a plan (#592 round 6, 1-rev1): the prorated price comes from the middleware's upgrade preview, never from WordPress. -->
<div class="sitestaffr-modal-overlay" id="sitestaffr-upgrade-modal" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-upgrade-modal-title" style="display: none;" data-plan="<?php echo esc_attr( $usage_move_target['key'] ); ?>" data-plan-label="<?php echo esc_attr( $usage_move_target['label'] ); ?>" data-current-label="<?php echo esc_attr( $usage_plan_name ); ?>" data-renews="<?php echo esc_attr( $usage_move_renews_label ); ?>">
	<div class="sitestaffr-modal sitestaffr-ub-modal sitestaffr-ub-move-modal" role="document">
		<div class="sitestaffr-modal-header">
			<?php /* translators: %s: the plan, like "Pro". */ ?>
			<h2 id="sitestaffr-upgrade-modal-title"><?php echo $usage_icon( 'up', 'sitestaffr-ub-move-hi' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( __( 'Move to %s', 'sitestaffr' ), $usage_move_target['label'] ) ); ?></h2>
			<button type="button" class="sitestaffr-modal-close" aria-label="<?php esc_attr_e( 'Close', 'sitestaffr' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>
		</div>
		<div class="sitestaffr-modal-body">
			<?php // Now and next, side by side, each in its plan color. ?>
			<div class="sitestaffr-ub-cmp">
				<div class="sitestaffr-ub-cmp-plan">
					<span class="sitestaffr-ub-cmp-tag"><?php esc_html_e( 'Now', 'sitestaffr' ); ?></span>
					<b class="sitestaffr-ub-pill is-<?php echo esc_attr( $plan_key ); ?>"><?php echo esc_html( $usage_plan_name ); ?></b>
					<?php /* translators: %s: voice minutes a month. */ ?>
					<span class="sitestaffr-ub-cmp-min"><?php echo esc_html( sprintf( __( '%s voice minutes', 'sitestaffr' ), $usage_n( $included_quota_minutes ) ) ); ?></span>
					<?php if ( '' !== $usage_price_fact ) : ?>
						<span class="sitestaffr-ub-cmp-price"><?php echo $usage_price_fact; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></span>
					<?php endif; ?>
				</div>
				<?php echo $usage_icon( 'arrow', 'sitestaffr-ub-cmp-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="sitestaffr-ub-cmp-plan is-next">
					<span class="sitestaffr-ub-cmp-tag"><?php esc_html_e( 'Next', 'sitestaffr' ); ?></span>
					<b class="sitestaffr-ub-pill is-<?php echo esc_attr( $usage_move_target['key'] ); ?>"><?php echo esc_html( $usage_move_target['label'] ); ?></b>
					<?php /* translators: %s: voice minutes a month, in bold. */ ?>
					<span class="sitestaffr-ub-cmp-min"><?php echo wp_kses( sprintf( __( '%s voice minutes', 'sitestaffr' ), '<b>' . esc_html( $usage_n( $usage_move_target['minutes'] ) ) . '</b>' ), array( 'b' => array() ) ); ?></span>
					<span class="sitestaffr-ub-cmp-price" id="sitestaffr-upgrade-next-price"></span>
				</div>
			</div>
			<?php $usage_move_gain = max( 0, (int) $usage_move_target['minutes'] - (int) $included_quota_minutes ); ?>
			<?php if ( $usage_move_gain > 0 ) : ?>
				<?php /* translators: %s: more voice minutes a month, like "300 more voice minutes" in bold. */ ?>
				<p class="sitestaffr-ub-gain"><?php echo $usage_icon( 'plus', 'sitestaffr-ub-gain-i' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo wp_kses( sprintf( __( '%s a month, starting today', 'sitestaffr' ), '<b>' . esc_html( sprintf( __( '%s more voice minutes', 'sitestaffr' ), $usage_n( $usage_move_gain ) ) ) . '</b>' ), array( 'b' => array() ) ); ?></span></p>
			<?php endif; ?>
			<div class="sitestaffr-upgrade-loading" id="sitestaffr-upgrade-loading">
				<div class="sitestaffr-upgrade-spinner"></div>
				<p><?php esc_html_e( 'Getting today\'s price...', 'sitestaffr' ); ?></p>
			</div>
			<div class="sitestaffr-upgrade-error" id="sitestaffr-upgrade-error" style="display: none;">
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				<p id="sitestaffr-upgrade-error-message"></p>
			</div>
			<div class="sitestaffr-upgrade-preview" id="sitestaffr-upgrade-preview" style="display: none;">
				<?php // What you pay: one dark block. Every amount in it is the middleware's. ?>
				<div class="sitestaffr-ub-pay">
					<div class="sitestaffr-ub-pay-row is-due"><span><?php esc_html_e( 'Due today', 'sitestaffr' ); ?></span><b id="sitestaffr-upgrade-due-today"></b></div>
					<p class="sitestaffr-ub-pay-how" id="sitestaffr-upgrade-how"></p>
					<div class="sitestaffr-ub-pay-row"><span id="sitestaffr-upgrade-then-label"></span><b id="sitestaffr-upgrade-then"></b></div>
				</div>
				<p class="sitestaffr-ub-cap sitestaffr-ub-modal-fine">
					<?php
					// The day is a span so the script can set it from the price preview's own renewal date.
					echo wp_kses(
						sprintf(
							/* translators: %s: day of the month, like "27th". */
							esc_html__( 'Your billing date moves to the %s.', 'sitestaffr' ),
							'<span id="sitestaffr-upgrade-day">' . esc_html( $usage_move_day_label ) . '</span>'
						),
						array( 'span' => array( 'id' => true ) )
					);
					if ( (int) $purchased > 0 ) {
						/* translators: %s: add-on voice minutes. */
						echo ' ' . esc_html( sprintf( _n( 'Your %s add-on minute stays.', 'Your %s add-on minutes stay.', (int) $purchased, 'sitestaffr' ), $usage_n( $purchased ) ) );
					}
					echo ' ' . esc_html__( 'Paid on the secure checkout page that opens next.', 'sitestaffr' );
					?>
				</p>
			</div>
		</div>
		<div class="sitestaffr-modal-footer" id="sitestaffr-upgrade-footer" style="display: none;">
			<button type="button" class="sitestaffr-ub-btn2 sitestaffr-modal-cancel"><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
			<button type="button" class="sitestaffr-ub-btn sitestaffr-modal-confirm" id="sitestaffr-upgrade-confirm"><?php esc_html_e( 'Continue to payment', 'sitestaffr' ); ?></button>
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
