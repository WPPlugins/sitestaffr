<?php
/**
 * SiteStaffr Admin Dashboard
 *
 * Qualified Leads is the headline metric; conversations, minutes health,
 * and the unread "Needs your attention" list follow. A getting-started
 * checklist replaces the metrics until the first real conversation.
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
if ( 'view' === $sitestaffr_action ) {
    include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-call-detail.php';
    return;
}

$sitestaffr_view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ( isset( $sitestaffr_default_view ) ? $sitestaffr_default_view : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing; strict allowlist below.
if ( in_array( $sitestaffr_view, array( 'all', 'leads', 'trash', 'banned' ), true ) ) {
    include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-calls-list.php';
    return;
}

// Get settings and data
$is_setup_complete = SiteStaffr_Admin::is_setup_complete();
$last_test_call = SiteStaffr_Database::get_last_test_call();

// Billing cache (middleware source of truth for admin display).
$dashboard_billing_cache = array();
if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
	// Force refresh on dashboard load to keep minute balance accurate after recent calls.
	SiteStaffr_Billing_State::maybe_refresh_cache( true );
	$dashboard_billing_cache = SiteStaffr_Billing_State::get_cache();
}

$dashboard_status_key = isset( $dashboard_billing_cache['subscription_status'] ) ? sanitize_key( $dashboard_billing_cache['subscription_status'] ) : '';

// -----------------------------------------------------------------------------
// Row-1 strip: current cycle vs the same point last cycle.
// Cycle windows come from SiteStaffr_Leads so the leads count here always
// matches what the Leads tab shows for the current cycle.
// -----------------------------------------------------------------------------
$cycle_now  = SiteStaffr_Leads::get_cycle_window( 0 );
$cycle_prev = SiteStaffr_Leads::get_cycle_window( 1 );
$now_dt     = gmdate( 'Y-m-d H:i:s' );
$cycle_elapsed = max( 0, time() - $cycle_now['start_ts'] );
$prev_cut   = gmdate( 'Y-m-d H:i:s', $cycle_prev['start_ts'] + $cycle_elapsed );

$leads_now  = SiteStaffr_Leads::get_lead_count_between( $cycle_now['start_dt'], $now_dt );
$leads_prev = SiteStaffr_Leads::get_lead_count_between( $cycle_prev['start_dt'], $prev_cut );

$convo_counts_now  = $sitestaffr_admin_view_query_service->get_dashboard_period_counts( $cycle_now['start_dt'], $now_dt );
$convo_counts_prev = $sitestaffr_admin_view_query_service->get_dashboard_period_counts( $cycle_prev['start_dt'], $prev_cut );
$convos_now  = (int) $convo_counts_now['total_calls'];
$convos_prev = (int) $convo_counts_prev['total_calls'];

// A delta only makes sense when the previous cycle had any activity to compare against.
$has_prev_cycle_data = ( $leads_prev > 0 || $convos_prev > 0 );

// Sparkline: last 14 days of conversations/day, zero-filled.
$spark_start = gmdate( 'Y-m-d 00:00:00', strtotime( '-13 days' ) );
$spark_rows  = $sitestaffr_admin_view_query_service->get_daily_conversation_rows( $spark_start, $now_dt );
$spark_map   = array();
foreach ( $spark_rows as $spark_row ) {
	$spark_map[ $spark_row->day_key ] = (int) $spark_row->total;
}
$spark_values = array();
for ( $spark_i = 13; $spark_i >= 0; $spark_i-- ) {
	$spark_day      = gmdate( 'Y-m-d', strtotime( "-{$spark_i} days" ) );
	$spark_values[] = isset( $spark_map[ $spark_day ] ) ? $spark_map[ $spark_day ] : 0;
}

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

$dashboard_plan_quotas = array(
    'trial'    => 30,
    'starter'  => 60,
    'business' => 300,
    'pro'      => 700,
);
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
    $included = ( null === $included ) ? (int) $balance['included'] : $included;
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
        } else {
            $days_remaining = $total / $avg_daily_usage;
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
// Conversation lists (test conversations excluded from both).
// -----------------------------------------------------------------------------
$recent_calls = SiteStaffr_Call_Manager::get_calls( array(
    'is_test_call' => 0,
    'per_page'     => 5,
    'page'         => 1,
) );

$new_calls = SiteStaffr_Call_Manager::get_calls( array(
    'is_read'      => 0,
    'is_test_call' => 0,
    'per_page'     => 10,
    'page'         => 1,
) );
$has_new_calls = ! empty( $new_calls );

// First-run: until the site has a single real conversation, the metrics make
// no sense — show the getting-started checklist instead.
$has_real_conversations = ( SiteStaffr_Call_Manager::get_calls_count( array( 'is_test_call' => 0 ) ) > 0 );

// Stale knowledge count powers the conditional "Re-sync knowledge" quick action.
$stale_knowledge_count = $sitestaffr_admin_view_query_service->get_stale_knowledge_count();

/**
 * Build a one-line summary snippet for a dashboard conversation row.
 *
 * @param object $call Call row.
 * @return string Plain-text snippet ('' when no summary exists).
 */
function sitestaffr_dashboard_call_snippet( $call ) {
	$snippet_raw = isset( $call->ai_summary ) ? stripslashes( (string) $call->ai_summary ) : '';
	if ( '' === trim( $snippet_raw ) ) {
		return '';
	}
	// Onboarding table recaps: build a clean "Name · Business" snippet.
	if ( false !== stripos( $snippet_raw, '<table' ) ) {
		$snippet_parts = array();
		if ( preg_match_all( '/<td[^>]*style="padding:6px 0;"[^>]*>(.*?)<\/td>/si', $snippet_raw, $td_matches ) ) {
			foreach ( $td_matches[1] as $td_val ) {
				$clean = trim( wp_strip_all_tags( $td_val ) );
				if ( '' !== $clean ) {
					$snippet_parts[] = $clean;
				}
			}
		}
		return implode( ' · ', $snippet_parts );
	}
	return wp_trim_words( wp_strip_all_tags( $snippet_raw ), 24, '...' );
}

/**
 * Render one conversation row (shared by "Needs your attention" and
 * "Recent Conversations").
 *
 * @param object $call           Call row.
 * @param bool   $with_mark_read Include the inline mark-as-read button.
 * @return void
 */
function sitestaffr_dashboard_render_call_row( $call, $with_mark_read = false ) {
	$view_url = wp_nonce_url(
		add_query_arg(
			array(
				'page'    => 'sitestaffr',
				'action'  => 'view',
				'call_id' => $call->id,
			),
			admin_url( 'admin.php' )
		),
		'sitestaffr_view_call'
	);
	$snippet = sitestaffr_dashboard_call_snippet( $call );
	?>
	<div class="sitestaffr-call-item <?php echo esc_attr( $call->is_read ? '' : 'sitestaffr-call-unread' ); ?>" data-call-id="<?php echo esc_attr( $call->id ); ?>" data-call-url="<?php echo esc_url( $view_url ); ?>">
		<div class="sitestaffr-call-avatar-circle">
			<span class="dashicons dashicons-format-chat"></span>
		</div>
		<div class="sitestaffr-call-info">
			<?php if ( ! $call->is_read && ! $with_mark_read ) : ?>
				<span class="sitestaffr-badge-new"><?php esc_html_e( 'New', 'sitestaffr' ); ?></span>
			<?php endif; ?>
			<?php if ( isset( $call->persona ) && 'onboarding' === sanitize_key( $call->persona ) ) : ?>
				<span class="sitestaffr-persona-badge sitestaffr-persona-badge--onboarding"><?php esc_html_e( 'Onboarding Lead', 'sitestaffr' ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $snippet ) : ?>
				<p class="sitestaffr-call-summary-snippet"><?php echo esc_html( $snippet ); ?></p>
			<?php else : ?>
				<p class="sitestaffr-call-summary-snippet sitestaffr-call-summary-empty"><?php esc_html_e( 'No summary available', 'sitestaffr' ); ?></p>
			<?php endif; ?>
			<span class="sitestaffr-call-time"><?php echo esc_html( human_time_diff( strtotime( $call->created_at ), current_time( 'timestamp' ) ) ); ?> <?php esc_html_e( 'ago', 'sitestaffr' ); ?></span>
		</div>
		<div class="sitestaffr-call-meta">
			<?php if ( $call->call_duration > 0 ) : ?>
				<span class="sitestaffr-call-duration"><?php echo esc_html( sprintf( '%d:%02d', floor( $call->call_duration / 60 ), $call->call_duration % 60 ) ); ?></span>
			<?php endif; ?>
			<?php if ( $with_mark_read ) : ?>
				<button type="button" class="sitestaffr-attention-mark-read" data-call-id="<?php echo esc_attr( $call->id ); ?>" title="<?php esc_attr_e( 'Mark as read', 'sitestaffr' ); ?>">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Mark as read', 'sitestaffr' ); ?></span>
				</button>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Render a vs-last-cycle delta chip.
 *
 * @param int  $now      Current-cycle count.
 * @param int  $prev     Same-point-last-cycle count.
 * @param bool $has_prev Whether a previous cycle exists to compare.
 * @return string HTML.
 */
function sitestaffr_dashboard_delta_chip( $now, $prev, $has_prev ) {
	if ( ! $has_prev ) {
		return '';
	}
	$diff = $now - $prev;
	if ( 0 === $diff ) {
		$class = 'is-flat';
		$text  = '±0';
	} elseif ( $diff > 0 ) {
		$class = 'is-up';
		$text  = '+' . number_format_i18n( $diff );
	} else {
		$class = 'is-down';
		$text  = '−' . number_format_i18n( abs( $diff ) );
	}
	return '<span class="sitestaffr-delta ' . esc_attr( $class ) . '" title="' . esc_attr__( 'vs this point last cycle', 'sitestaffr' ) . '">' . esc_html( $text )
		. '<span class="screen-reader-text"> ' . esc_html__( 'vs this point last cycle', 'sitestaffr' ) . '</span></span>';
}

/**
 * Render a 14-day conversations-per-day sparkline as inline SVG.
 *
 * @param int[] $values Daily totals, oldest first.
 * @return string SVG markup.
 */
function sitestaffr_dashboard_sparkline_svg( $values ) {
	$w = 220;
	$h = 36;
	$pad = 2;
	$max = max( 1, max( $values ) );
	$n = count( $values );
	$points = array();
	foreach ( $values as $i => $v ) {
		$x = $pad + ( $i / max( 1, $n - 1 ) ) * ( $w - 2 * $pad );
		$y = $h - $pad - ( $v / $max ) * ( $h - 2 * $pad );
		$points[] = round( $x, 1 ) . ',' . round( $y, 1 );
	}
	return '<svg class="sitestaffr-sparkline" viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" role="img" aria-label="'
		. esc_attr__( 'Conversations per day, last 14 days', 'sitestaffr' ) . '">'
		. '<polyline fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="'
		. esc_attr( implode( ' ', $points ) ) . '" /></svg>';
}
?>

<div class="wrap sitestaffr-wrap sitestaffr-dashboard">
    <?php
    $sitestaffr_page_title = __( 'Dashboard', 'sitestaffr' );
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
            $sitestaffr_alert_body   = __( 'Your subscription has been canceled. Your AI voice agent is no longer active.', 'sitestaffr' );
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
            $knowledge_stats = SiteStaffr_Knowledge_Manager::get_stats();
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
                    'url'     => SiteStaffr_Test_Mode::get_test_url(),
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

    <!-- Row 1: metric strip — Qualified Leads is the headline -->
    <div class="sitestaffr-dash-strip">
        <a class="sitestaffr-dash-tile sitestaffr-dash-tile--leads"
            href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sitestaffr&view=leads' ), 'sitestaffr_view' ) ); ?>">
            <span class="sitestaffr-dash-tile-label"><?php esc_html_e( 'Qualified Leads', 'sitestaffr' ); ?></span>
            <span class="sitestaffr-dash-tile-value">
                <?php echo esc_html( number_format_i18n( $leads_now ) ); ?>
                <?php echo wp_kses_post( sitestaffr_dashboard_delta_chip( $leads_now, $leads_prev, $has_prev_cycle_data ) ); ?>
            </span>
            <span class="sitestaffr-dash-tile-sub"><?php esc_html_e( 'This billing cycle — view all', 'sitestaffr' ); ?></span>
        </a>

        <div class="sitestaffr-dash-tile sitestaffr-dash-tile--conversations">
            <span class="sitestaffr-dash-tile-label"><?php esc_html_e( 'Conversations', 'sitestaffr' ); ?></span>
            <span class="sitestaffr-dash-tile-value">
                <?php echo esc_html( number_format_i18n( $convos_now ) ); ?>
                <?php echo wp_kses_post( sitestaffr_dashboard_delta_chip( $convos_now, $convos_prev, $has_prev_cycle_data ) ); ?>
            </span>
            <?php if ( array_sum( $spark_values ) > 0 ) : ?>
                <?php echo wp_kses( sitestaffr_dashboard_sparkline_svg( $spark_values ), array(
                    'svg'      => array( 'class' => true, 'viewbox' => true, 'role' => true, 'aria-label' => true ),
                    'polyline' => array( 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linejoin' => true, 'stroke-linecap' => true, 'points' => true ),
                ) ); ?>
                <span class="sitestaffr-dash-tile-sub"><?php esc_html_e( 'Per day, last 14 days', 'sitestaffr' ); ?></span>
            <?php else : ?>
                <span class="sitestaffr-dash-tile-sub"><?php esc_html_e( 'This billing cycle', 'sitestaffr' ); ?></span>
            <?php endif; ?>
        </div>

        <div class="sitestaffr-dash-tile sitestaffr-dash-tile--minutes status-<?php echo esc_attr( $status ); ?>">
            <span class="sitestaffr-dash-tile-label"><?php esc_html_e( 'AI Minutes', 'sitestaffr' ); ?></span>
            <span class="sitestaffr-dash-tile-value">
                <span class="sitestaffr-health-dot" aria-hidden="true"></span>
                <?php echo esc_html( sprintf( /* translators: %s: minutes remaining */ __( '%s left', 'sitestaffr' ), number_format_i18n( $total ) ) ); ?>
            </span>
            <span class="sitestaffr-dash-tile-sub">
                <?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Resets %s', 'sitestaffr' ), $next_month ) ); ?><?php if ( '' !== $projection_stat_value ) : ?> · <?php echo esc_html( sprintf( /* translators: %s: approximate day count */ __( '%s days at current pace', 'sitestaffr' ), $projection_stat_value ) ); ?><?php endif; ?>
            </span>
            <?php if ( $percentage < 25 || $total < 15 ) : ?>
                <button type="button" class="sitestaffr-dash-tile-cta" data-open-buy-modal><?php esc_html_e( 'Buy more minutes', 'sitestaffr' ); ?></button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Needs your attention: unread conversations -->
    <div class="sitestaffr-widget sitestaffr-attention-widget <?php echo esc_attr( $has_new_calls ? 'has-new-calls' : 'no-new-calls' ); ?>" id="sitestaffr-new-calls-section">
        <div class="sitestaffr-widget-header sitestaffr-new-calls-header">
            <h2>
                <span class="dashicons dashicons-bell"></span>
                <?php esc_html_e( 'Needs your attention', 'sitestaffr' ); ?>
                <?php if ( $has_new_calls ) : ?>
                <span class="sitestaffr-new-calls-count"><?php echo esc_html( count( $new_calls ) ); ?></span>
                <?php endif; ?>
            </h2>
            <button type="button" class="sitestaffr-toggle-new-calls" aria-expanded="<?php echo esc_attr( $has_new_calls ? 'true' : 'false' ); ?>" aria-controls="sitestaffr-new-calls-content">
                <span class="dashicons dashicons-arrow-up-alt2"></span>
            </button>
        </div>

        <div class="sitestaffr-new-calls-content" id="sitestaffr-new-calls-content">
            <?php if ( $has_new_calls ) : ?>
            <div class="sitestaffr-calls-list sitestaffr-attention-list">
                <?php foreach ( $new_calls as $call ) : ?>
                    <?php sitestaffr_dashboard_render_call_row( $call, true ); ?>
                <?php endforeach; ?>
            </div>
            <?php else : ?>
            <div class="sitestaffr-new-calls-empty">
                <span class="dashicons dashicons-yes-alt"></span>
                <p><?php esc_html_e( 'You\'re all caught up!', 'sitestaffr' ); ?></p>
                <span class="sitestaffr-empty-subtitle"><?php esc_html_e( 'No new conversations to review', 'sitestaffr' ); ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php endif; ?>

    <!-- Main Dashboard Grid (70/30 Layout) -->
    <div class="sitestaffr-dashboard-grid">

        <!-- Recent Conversations (70% Left Column) -->
        <div class="sitestaffr-widget sitestaffr-calls-widget sitestaffr-recent-calls-widget">
            <div class="sitestaffr-widget-header">
                <h3>
                    <span class="dashicons dashicons-list-view"></span>
                    <?php esc_html_e( 'Recent Conversations', 'sitestaffr' ); ?>
                </h3>
                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sitestaffr&view=all' ), 'sitestaffr_view' ) ); ?>" class="sitestaffr-view-all-link">
                    <span class="sitestaffr-view-all-text"><?php esc_html_e( 'View All', 'sitestaffr' ); ?></span>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </a>
            </div>
            <?php if ( ! empty( $recent_calls ) ) : ?>
            <div class="sitestaffr-calls-list">
                <?php foreach ( $recent_calls as $call ) : ?>
                    <?php sitestaffr_dashboard_render_call_row( $call, false ); ?>
                <?php endforeach; ?>
            </div>
            <?php else : ?>
            <div class="sitestaffr-empty-state">
                <span class="dashicons dashicons-format-chat"></span>
                <p><?php esc_html_e( 'No conversations yet. Once conversations come in, they\'ll appear here.', 'sitestaffr' ); ?></p>
            </div>
            <?php endif; ?>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sitestaffr&view=all' ), 'sitestaffr_view' ) ); ?>" class="sitestaffr-view-all-link sitestaffr-view-all-link-mobile">
                <span class="sitestaffr-view-all-text"><?php esc_html_e( 'View All', 'sitestaffr' ); ?></span>
                <span class="dashicons dashicons-arrow-right-alt2"></span>
            </a>
        </div>

        <!-- Quick Actions (30% Right Sidebar) -->
        <div class="sitestaffr-widget sitestaffr-actions-sidebar">
            <div class="sitestaffr-widget-header">
                <h2>
                    <span class="dashicons dashicons-admin-tools"></span>
                    <?php esc_html_e( 'Quick Actions', 'sitestaffr' ); ?>
                </h2>
            </div>
            <div class="sitestaffr-sidebar-actions">
                <a href="<?php echo esc_url( SiteStaffr_Test_Mode::get_test_url() ); ?>" target="_blank" rel="noopener" class="sitestaffr-sidebar-button">
                    <span class="sitestaffr-sidebar-icon">
                        <span class="dashicons dashicons-microphone"></span>
                    </span>
                    <div class="sitestaffr-sidebar-content">
                        <div class="sitestaffr-action-title"><?php esc_html_e( 'Test your widget', 'sitestaffr' ); ?></div>
                        <div class="sitestaffr-action-desc"><?php esc_html_e( 'Have a practice conversation — it won\'t appear in stats or leads', 'sitestaffr' ); ?></div>
                    </div>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </a>
                <a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener" class="sitestaffr-sidebar-button">
                    <span class="sitestaffr-sidebar-icon">
                        <span class="dashicons dashicons-visibility"></span>
                    </span>
                    <div class="sitestaffr-sidebar-content">
                        <div class="sitestaffr-action-title"><?php esc_html_e( 'View live widget', 'sitestaffr' ); ?></div>
                        <div class="sitestaffr-action-desc"><?php esc_html_e( 'See what your visitors see', 'sitestaffr' ); ?></div>
                    </div>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </a>
                <?php if ( $stale_knowledge_count > 0 ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-my-agent#sitestaffr-knowledge' ) ); ?>" class="sitestaffr-sidebar-button">
                    <span class="sitestaffr-sidebar-icon">
                        <span class="dashicons dashicons-update"></span>
                    </span>
                    <div class="sitestaffr-sidebar-content">
                        <div class="sitestaffr-action-title"><?php esc_html_e( 'Re-sync knowledge', 'sitestaffr' ); ?></div>
                        <div class="sitestaffr-action-desc">
                            <?php
                            echo esc_html( sprintf(
                                /* translators: %s: number of pages */
                                _n( '%s page changed since last sync', '%s pages changed since last sync', $stale_knowledge_count, 'sitestaffr' ),
                                number_format_i18n( $stale_knowledge_count )
                            ) );
                            ?>
                        </div>
                    </div>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </a>
                <?php endif; ?>
                <button type="button" class="sitestaffr-sidebar-button" data-open-buy-modal>
                    <span class="sitestaffr-sidebar-icon">
                        <span class="dashicons dashicons-plus-alt2"></span>
                    </span>
                    <div class="sitestaffr-sidebar-content">
                        <div class="sitestaffr-action-title"><?php esc_html_e( 'Buy More Minutes', 'sitestaffr' ); ?></div>
                        <div class="sitestaffr-action-desc"><?php esc_html_e( '50 min add-on for $10', 'sitestaffr' ); ?></div>
                    </div>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </button>
            </div>
            <div id="sitestaffr-action-status" class="sitestaffr-action-status"></div>
        </div>

    </div><!-- .sitestaffr-dashboard-grid -->

</div><!-- .wrap -->

<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.Security.NonceVerification.Recommended ?>
