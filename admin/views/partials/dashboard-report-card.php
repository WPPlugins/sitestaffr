<?php
/**
 * Dashboard report card (plugin #438).
 *
 * One period, people grouped, the chart split by opening hours, and the
 * "Your agent" column beside them (#461). Included from admin-dashboard.php, which
 * computes every variable read here ($report_*, $health_*, $total, ...).
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.58.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views/partials
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$rc_base_url = admin_url( 'admin.php?page=sitestaffr' );

// Headline and range line.
if ( 'month' === $report_period ) {
	/* translators: %s: business name */
	$rc_heading = sprintf( __( 'This month at %s', 'sitestaffr' ), $report_business );
	$rc_range   = wp_date( 'F j', $report_window['start_ts'] );
} elseif ( 'all' === $report_period ) {
	/* translators: 1: month and year the first conversation happened, 2: business name */
	$rc_heading = sprintf( __( 'Since %1$s at %2$s', 'sitestaffr' ), wp_date( 'F Y', $report_window['start_ts'] ), $report_business );
	$rc_range   = wp_date( 'F j, Y', $report_window['start_ts'] );
} else {
	/* translators: %s: business name */
	$rc_heading = sprintf( __( 'This week at %s', 'sitestaffr' ), $report_business );
	$rc_range   = wp_date( 'l, F j', $report_window['start_ts'] );
}
/* translators: %s: the date the period started, like "Monday, October 12". */
$rc_range_line = sprintf( __( '%s to today', 'sitestaffr' ), $rc_range );

$rc_periods = array(
	'week'  => __( 'This week', 'sitestaffr' ),
	'month' => __( 'This month', 'sitestaffr' ),
	'all'   => __( 'Since you started', 'sitestaffr' ),
);

// Conversations versus the same point in the previous period. "8 more" is emphasized, as in the mockup.
$rc_delta_line = '';
if ( null !== $report_prev && ( $report_totals['conversations'] > 0 || $report_prev['conversations'] > 0 ) ) {
	$rc_diff = (int) $report_totals['conversations'] - (int) $report_prev['conversations'];
	$rc_abs  = number_format_i18n( abs( $rc_diff ) );
	if ( 0 === $rc_diff ) {
		$rc_delta_line = 'month' === $report_period
			? esc_html__( 'Same as this point last month', 'sitestaffr' )
			: esc_html__( 'Same as this point last week', 'sitestaffr' );
	} else {
		$rc_amount = $rc_diff > 0
			/* translators: %s: how many more conversations, like "8". */
			? sprintf( __( '%s more', 'sitestaffr' ), $rc_abs )
			/* translators: %s: how many fewer conversations, like "8". */
			: sprintf( __( '%s fewer', 'sitestaffr' ), $rc_abs );
		$rc_amount = '<span class="sitestaffr-rc-up">' . esc_html( $rc_amount ) . '</span>';
		$rc_delta_line = 'month' === $report_period
			/* translators: %s: an amount like "8 more" or "3 fewer" (conversations). */
			? sprintf( esc_html__( '%s than this point last month', 'sitestaffr' ), $rc_amount )
			/* translators: %s: an amount like "8 more" or "3 fewer" (conversations). */
			: sprintf( esc_html__( '%s than this point last week', 'sitestaffr' ), $rc_amount );
	}
}

// Time handled.
$rc_seconds = (int) $report_totals['seconds'];
if ( $rc_seconds >= HOUR_IN_SECONDS ) {
	/* translators: duration. 1: hours, 2: minutes. */
	$rc_duration = sprintf( _x( '%1$d h %2$d m', 'duration', 'sitestaffr' ), (int) floor( $rc_seconds / HOUR_IN_SECONDS ), (int) floor( ( $rc_seconds % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS ) );
} elseif ( $rc_seconds >= MINUTE_IN_SECONDS ) {
	/* translators: duration. %d: minutes. */
	$rc_duration = sprintf( _x( '%d m', 'duration', 'sitestaffr' ), (int) floor( $rc_seconds / MINUTE_IN_SECONDS ) );
} else {
	/* translators: duration. %d: seconds. */
	$rc_duration = sprintf( _x( '%d s', 'duration', 'sitestaffr' ), $rc_seconds );
}

// Chart.
$rc_max = 1;
foreach ( $report_bars as $rc_bar ) {
	$rc_max = max( $rc_max, (int) $rc_bar['open'] + (int) $rc_bar['closed'] );
}
$rc_bar_count = count( $report_bars );
if ( 'month' === $report_period ) {
	$rc_label_step = 5;
} elseif ( 'all' === $report_period ) {
	$rc_label_step = max( 1, (int) ceil( $rc_bar_count / 12 ) );
} else {
	$rc_label_step = 1;
}
$rc_now_ts = $report_now->getTimestamp();

if ( 'month' === $report_period ) {
	$rc_chart_title = __( 'Every day this month', 'sitestaffr' );
} elseif ( 'all' === $report_period ) {
	$rc_chart_title = __( 'Every month since you started', 'sitestaffr' );
} else {
	$rc_chart_title = __( 'Every day this week', 'sitestaffr' );
}
if ( 'all' === $report_period ) {
	$rc_chart_sub = $report_has_hours
		? __( 'Conversations by month, split by your opening hours', 'sitestaffr' )
		: __( 'Conversations by month', 'sitestaffr' );
} else {
	$rc_chart_sub = $report_has_hours
		? __( 'Conversations by day, split by your opening hours', 'sitestaffr' )
		: __( 'Conversations by day', 'sitestaffr' );
}

$rc_is_exempt = class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_exempt( $dashboard_billing_cache );

// Topics and coaching panels.
if ( 'month' === $report_period ) {
	$rc_period_phrase = __( 'this month', 'sitestaffr' );
} elseif ( 'all' === $report_period ) {
	$rc_period_phrase = __( 'since you started', 'sitestaffr' );
} else {
	$rc_period_phrase = __( 'this week', 'sitestaffr' );
}
$rc_topic_max = max( 1, (int) $report_topics['rest'] );
foreach ( $report_topics['rows'] as $rc_topic ) {
	$rc_topic_max = max( $rc_topic_max, (int) $rc_topic['count'] );
}
// Conversations in the period the insights call has read. "Nothing to coach" is only true when this is above zero.
$rc_analyzed   = isset( $report_analyzed ) ? (int) $report_analyzed : 0;
$rc_coach_rows = array();
$rc_tz         = wp_timezone();
foreach ( $report_questions as $rc_q ) {
	/* translators: %d: number of visitors who asked the same question. */
	$rc_meta = sprintf( _n( 'Asked by %d visitor', 'Asked by %d visitors', $rc_q['count'], 'sitestaffr' ), $rc_q['count'] );
	$rc_day  = SiteStaffr_Dashboard_Report::question_day( $rc_q['last_ts'], $rc_now_ts, $rc_tz );
	if ( 'today' === $rc_day ) {
		$rc_meta .= __( ', today', 'sitestaffr' );
	} elseif ( 'yesterday' === $rc_day ) {
		$rc_meta .= __( ', yesterday', 'sitestaffr' );
	} else {
		/* translators: %s: how long ago, like "3 days". */
		$rc_meta .= sprintf( __( ', %s ago', 'sitestaffr' ), human_time_diff( $rc_q['last_ts'], $rc_now_ts ) );
	}
	$rc_coach_rows[] = array(
		'text' => $rc_q['text'],
		'meta' => $rc_meta,
		'url'  => admin_url( 'admin.php?page=sitestaffr-my-agent&sitestaffr_answer=' . rawurlencode( $rc_q['text'] ) . '#sitestaffr-knowledge' ),
	);
}

// Attendance: what the agent is doing, and which settings need the owner.
// Only the "answering" row reads $rc_where, and that row only shows while the widget is on.
if ( 'text' === $health_mode_key ) {
	$rc_where = __( 'Text chat, on every page of your site', 'sitestaffr' );
} elseif ( 'voice' === $health_mode_key ) {
	$rc_where = __( 'Voice chat, on every page of your site', 'sitestaffr' );
} else {
	$rc_where = __( 'Text and voice, on every page of your site', 'sitestaffr' );
}

$rc_problems = array();
if ( $health_agent_paused ) {
	$rc_problems[] = array(
		'icon'  => 'dashicons-warning',
		'title' => __( 'Agent paused', 'sitestaffr' ),
		'desc'  => __( 'Subscription inactive. Visitors see the contact form.', 'sitestaffr' ),
		'links' => array( array( __( 'See your plan', 'sitestaffr' ), admin_url( 'admin.php?page=sitestaffr-usage' ) ) ),
	);
}
// Spent voice minutes are not a problem row: the voice minutes block below is that one warning (#461).
if ( ! $widget_auto_display ) {
	$rc_problems[] = array(
		'icon'  => 'dashicons-hidden',
		'title' => __( 'Widget turned off', 'sitestaffr' ),
		'desc'  => __( 'Visitors can\'t see it. Turn it on in Widget & Button.', 'sitestaffr' ),
		'links' => array( array( __( 'Open Widget & Button', 'sitestaffr' ), admin_url( 'admin.php?page=sitestaffr-widget-settings' ) ) ),
	);
}
if ( $stale_knowledge_count > 0 ) {
	$rc_problems[] = array(
		'icon'  => 'dashicons-update',
		'title' => __( 'Knowledge out of date', 'sitestaffr' ),
		'desc'  => sprintf(
			/* translators: %s: number of pages */
			_n( '%s page changed since the last sync. Re-sync now.', '%s pages changed since the last sync. Re-sync now.', $stale_knowledge_count, 'sitestaffr' ),
			number_format_i18n( $stale_knowledge_count )
		),
		'links' => array( array( __( 'Re-sync', 'sitestaffr' ), admin_url( 'admin.php?page=sitestaffr-my-agent#sitestaffr-knowledge' ) ) ),
	);
} elseif ( $health_coverage_nudge ) {
	$rc_problems[] = array(
		'icon'    => 'dashicons-book',
		'id'      => 'sitestaffr-coverage-nudge',
		'title'   => sprintf(
			/* translators: 1: pages the agent has read, 2: published pages */
			__( 'It has read %1$s of your %2$s pages', 'sitestaffr' ),
			number_format_i18n( $health_page_coverage['read'] ),
			number_format_i18n( $health_page_coverage['total'] )
		),
		'desc'    => __( 'Unread pages may hold answers visitors are asking for.', 'sitestaffr' ),
		'links'   => array( array( __( 'Choose pages', 'sitestaffr' ), admin_url( 'admin.php?page=sitestaffr-my-agent#sitestaffr-knowledge' ) ) ),
		'dismiss' => __( 'Remind me only if more go unread', 'sitestaffr' ),
	);
} elseif ( 0 === $health_knowledge_total ) {
	$rc_problems[] = array(
		'icon'  => 'dashicons-book',
		'title' => __( 'No knowledge synced yet', 'sitestaffr' ),
		'desc'  => __( 'Sync your site so your agent can answer from it', 'sitestaffr' ),
		'links' => array( array( __( 'Sync your site', 'sitestaffr' ), admin_url( 'admin.php?page=sitestaffr-my-agent#sitestaffr-knowledge' ) ) ),
	);
}
// #696: hours read on UTC told a Florida visitor "Closed" at 1 PM. The chat now stays quiet about
// open or closed until the owner sets a time zone; this row is where they learn why.
if ( class_exists( 'SiteStaffr_Business_Hours' ) && SiteStaffr_Business_Hours::hours_need_timezone() ) {
	$rc_problems[] = array(
		'icon'  => 'dashicons-clock',
		'title' => __( 'Set your time zone', 'sitestaffr' ),
		'desc'  => __( 'Your site is on UTC, so the chat can\'t tell visitors whether you\'re open.', 'sitestaffr' ),
		'links' => array( array( __( 'Set time zone', 'sitestaffr' ), admin_url( 'options-general.php#timezone_string' ) ) ),
	);
}
if ( ! $health_service_connected ) {
	$rc_problems[] = array(
		'icon'  => 'dashicons-cloud',
		'title' => __( 'Can\'t reach SiteStaffr', 'sitestaffr' ),
		'desc'  => __( 'The service didn\'t respond just now. Check Diagnostics.', 'sitestaffr' ),
		'links' => array( array( __( 'Open Diagnostics', 'sitestaffr' ), admin_url( 'admin.php?page=sitestaffr-diagnostics' ) ) ),
	);
}

// The "answering" row only claims what is true: never while the agent is paused, the
// widget is hidden or SiteStaffr can't be reached (each has a problem row above), never once the Free month's
// conversations are used up, and text-only while voice minutes are out.
$rc_free_used_up = $dashboard_is_free && null !== $dashboard_free_usage && (int) $dashboard_free_usage['limit'] > 0 && (int) $dashboard_free_usage['used'] >= (int) $dashboard_free_usage['limit'];
$rc_answering    = '';
if ( ! $health_agent_paused && $widget_auto_display && $health_service_connected && ! $rc_free_used_up ) {
	// By text when that is all it can do: voice is used up, the Free plan, or a text-only widget.
	$rc_answering = $health_voice_exhausted || 'text' === $health_mode_key
		? __( 'Answering every visitor by text, around the clock', 'sitestaffr' )
		: __( 'Answering every visitor, around the clock', 'sitestaffr' );
}

// The printable report (dashboard-print.php) includes this partial for the values above
// and lays them out for paper itself.
if ( ! empty( $sitestaffr_dashboard_print ) ) {
	return;
}

// "Your agent" column (plugin #461). Line icons, as in the approved mockup.
$rc_svg_kses = array(
	'svg'    => array( 'class' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true ),
	'rect'   => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true ),
	'path'   => array( 'd' => true ),
	'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ),
);
$rc_icons = array(
	'check' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/>',
	'chat'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
	'mic'   => '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1M12 18v4M8 22h8"/>',
	'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
	'alert' => '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0zM12 9v4M12 17h.01"/>',
	'sync'  => '<path d="M21 2v6h-6M3 22v-6h6"/><path d="M3.5 9a9 9 0 0 1 14.9-3.4L21 8M3 16l2.6 2.4A9 9 0 0 0 20.5 15"/>',
	'eyeoff' => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19M1 1l22 22"/>',
	'book'  => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
	'cloud' => '<path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/>',
);
$rc_icon = function ( $name, $extra = '' ) use ( $rc_icons ) {
	return '<svg class="sitestaffr-rc-i' . ( '' !== $extra ? ' ' . $extra : '' ) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $rc_icons[ $name ] . '</svg>';
};
// Problem rows keep their dashicon names: the printable report maps them too.
$rc_problem_icons = array(
	'dashicons-warning' => 'alert',
	'dashicons-hidden'  => 'eyeoff',
	'dashicons-update'  => 'sync',
	'dashicons-book'    => 'book',
	'dashicons-cloud'   => 'cloud',
	'dashicons-clock'   => 'clock',
);

$rc_last = isset( $report_last ) ? $report_last : null;

// "Has read all 9 of your pages": only while no knowledge problem row says otherwise.
$rc_pages_line  = '';
$rc_synced_line = '';
if ( 0 === (int) $stale_knowledge_count && ! $health_coverage_nudge && $health_knowledge_total > 0 ) {
	$rc_read  = (int) $health_page_coverage['read'];
	$rc_pages = (int) $health_page_coverage['total'];
	if ( $rc_pages > 0 && $rc_read >= $rc_pages ) {
		/* translators: %s: number of the site's pages, all of them read. */
		$rc_pages_line = sprintf( _n( 'Has read your %s page', 'Has read all %s of your pages', $rc_pages, 'sitestaffr' ), number_format_i18n( $rc_pages ) );
	} elseif ( $rc_pages > 0 ) {
		/* translators: 1: pages the agent has read, 2: the site's pages. */
		$rc_pages_line = sprintf( __( 'Has read %1$s of your %2$s pages', 'sitestaffr' ), number_format_i18n( $rc_read ), number_format_i18n( $rc_pages ) );
	} else {
		/* translators: %s: number of pages the agent has read. */
		$rc_pages_line = sprintf( _n( 'Has read %s page', 'Has read %s pages', $health_knowledge_total, 'sitestaffr' ), number_format_i18n( $health_knowledge_total ) );
	}
	if ( ! empty( $health_knowledge_stats['last_synced'] ) ) {
		try {
			// synced_at is written in site time (current_time( 'mysql' )).
			$rc_synced_ts = min( $rc_now_ts, ( new DateTimeImmutable( (string) $health_knowledge_stats['last_synced'], $rc_tz ) )->getTimestamp() );
			$rc_synced_on = SiteStaffr_Dashboard_Report::question_day( $rc_synced_ts, $rc_now_ts, $rc_tz );
			if ( 'today' === $rc_synced_on ) {
				$rc_synced_line = __( 'Synced today', 'sitestaffr' );
			} elseif ( 'yesterday' === $rc_synced_on ) {
				$rc_synced_line = __( 'Synced yesterday', 'sitestaffr' );
			} else {
				/* translators: %s: how long ago, like "3 days". */
				$rc_synced_line = sprintf( __( 'Synced %s ago', 'sitestaffr' ), human_time_diff( $rc_synced_ts, $rc_now_ts ) );
			}
		} catch ( Exception $e ) {
			$rc_synced_line = '';
		}
	}
}

// Voice minutes: the circle, the plan / add-on split and the reset, amber when they won't last.
$rc_renews = 'trial' !== $dashboard_plan_key && ! empty( $rc_reset_ts ) && $rc_reset_ts > $rc_now_ts;
$rc_meter  = SiteStaffr_Dashboard_Report::voice_meter(
	array(
		'left'      => (int) $total,
		'cycle'     => (int) $rc_voice_cycle,
		'exhausted' => $health_voice_exhausted,
		'reset_ts'  => ! empty( $rc_reset_ts ) ? (int) $rc_reset_ts : 0,
		'pace'      => $rc_voice_pace,
		'now_ts'    => $rc_now_ts,
		'trial'     => 'trial' === $dashboard_plan_key,
		'low'       => SiteStaffr_Dashboard_Triage::buy_minutes_visible( $status, $dashboard_is_free ),
	)
);
$rc_reset_line = '';
if ( 'trial' === $dashboard_plan_key ) {
	if ( false !== $next_reset_timestamp && $next_reset_timestamp > $rc_now_ts ) {
		/* translators: %s: date the trial ends, like "November 15". */
		$rc_reset_line = sprintf( __( 'Trial ends %s', 'sitestaffr' ), wp_date( 'F j', $next_reset_timestamp, $dashboard_display_tz ) );
	}
} elseif ( $rc_renews ) {
	$rc_reset_line = 'out' === $rc_meter['state']
		/* translators: %s: date the plan's minutes reset, like "November 15". */
		? sprintf( __( 'Plan minutes reset %s', 'sitestaffr' ), SiteStaffr_Usage_Cycle::reset_date( $rc_reset_ts, 'F j', $dashboard_display_tz ) )
		/* translators: %s: date the plan's minutes reset, like "November 15". */
		: sprintf( __( 'Resets %s', 'sitestaffr' ), SiteStaffr_Usage_Cycle::reset_date( $rc_reset_ts, 'F j', $dashboard_display_tz ) );
}
?>
<div class="sitestaffr-rc">

	<?php if ( $report_banner['total'] > 0 ) : ?>
	<div class="sitestaffr-rc-waiting" role="region" aria-label="<?php esc_attr_e( 'People waiting to hear from you', 'sitestaffr' ); ?>">
		<b class="sitestaffr-rc-lg">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of people waiting for a reply. */
					_n( '%d person is waiting to hear from you:', '%d people are waiting to hear from you:', $report_banner['total'], 'sitestaffr' ),
					$report_banner['total']
				)
			);
			?>
		</b>
		<b class="sitestaffr-rc-sm">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of people waiting for a reply. */
					_n( '%d person is waiting', '%d people are waiting', $report_banner['total'], 'sitestaffr' ),
					$report_banner['total']
				)
			);
			?>
		</b>
		<span class="sitestaffr-rc-names">
			<?php
			echo esc_html( implode( ', ', $report_banner['names'] ) );
			if ( ! empty( $report_banner['names'] ) && $report_banner['others'] > 0 ) :
				?>
				<a href="<?php echo esc_url( $report_waiting_url ); ?>">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of other people waiting, not named in the banner. */
							_n( '+ %d other', '+ %d others', $report_banner['others'], 'sitestaffr' ),
							$report_banner['others']
						)
					);
					?>
				</a>
			<?php endif; ?>
		</span>
		<a class="sitestaffr-rc-btn sitestaffr-rc-btn--light" href="<?php echo esc_url( $report_waiting_url ); ?>">
			<span class="sitestaffr-rc-lg"><?php esc_html_e( 'See who and how to reach them', 'sitestaffr' ); ?></span>
			<span class="sitestaffr-rc-sm"><?php esc_html_e( 'See who', 'sitestaffr' ); ?></span>
		</a>
	</div>
	<?php endif; ?>

	<div class="sitestaffr-rc-titlerow">
		<div>
			<h2 class="sitestaffr-rc-title"><?php echo esc_html( $rc_heading ); ?></h2>
			<p class="sitestaffr-rc-subline">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: the date range, like "Monday, October 12 to today". */
						__( 'How your agent did · %s', 'sitestaffr' ),
						$rc_range_line
					)
				);
				?>
			</p>
		</div>
		<div class="sitestaffr-rc-tools">
			<nav class="sitestaffr-rc-seg" aria-label="<?php esc_attr_e( 'Time period', 'sitestaffr' ); ?>">
				<?php foreach ( $rc_periods as $rc_key => $rc_label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'period', $rc_key, $rc_base_url ) ); ?>"<?php echo $rc_key === $report_period ? ' class="is-on" aria-current="page"' : ''; ?>><?php echo esc_html( $rc_label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php // Prints the period on screen: a one-page report in the business's name (plugin #446). ?>
			<button type="button" class="sitestaffr-rc-btn sitestaffr-rc-btn--sm sitestaffr-rc-btn--ghost sitestaffr-rc-print sitestaffr-print-page" title="<?php esc_attr_e( 'Print/Download', 'sitestaffr' ); ?>" aria-label="<?php esc_attr_e( 'Print/Download', 'sitestaffr' ); ?>" data-print-url="<?php echo esc_attr( SiteStaffr_Dashboard_Print::page_url( $report_period ) ); ?>">
				<svg class="sitestaffr-rc-print-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
			</button>
		</div>
	</div>

	<div class="sitestaffr-rc-grid">
		<div class="sitestaffr-rc-scores">
			<div class="sitestaffr-rc-score">
				<b><?php echo esc_html( number_format_i18n( $report_totals['conversations'] ) ); ?></b>
				<div class="sitestaffr-rc-lbl"><?php echo esc_html( _n( 'conversation', 'conversations', $report_totals['conversations'], 'sitestaffr' ) ); ?></div>
				<?php if ( '' !== $rc_delta_line ) : ?>
					<div class="sitestaffr-rc-sub"><?php echo wp_kses( $rc_delta_line, array( 'span' => array( 'class' => true ) ) ); ?></div>
				<?php endif; ?>
			</div>
			<div class="sitestaffr-rc-score">
				<b><?php echo esc_html( number_format_i18n( $report_totals['people'] ) ); ?></b>
				<div class="sitestaffr-rc-lbl"><?php echo esc_html( _n( 'person left their details', 'people left their details', $report_totals['people'], 'sitestaffr' ) ); ?></div>
				<div class="sitestaffr-rc-sub"><?php esc_html_e( 'With a phone or email', 'sitestaffr' ); ?></div>
			</div>
			<div class="sitestaffr-rc-score">
				<?php if ( $report_has_hours ) : ?>
					<b><?php echo esc_html( number_format_i18n( $report_totals['closed'] ) ); ?></b>
					<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'while you were closed', 'sitestaffr' ); ?></div>
					<div class="sitestaffr-rc-sub"><?php esc_html_e( 'Outside your opening hours', 'sitestaffr' ); ?></div>
				<?php elseif ( 'always_open' === $report_hours_state ) : ?>
					<b><?php echo esc_html( number_format_i18n( 0 ) ); ?></b>
					<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'while you were closed', 'sitestaffr' ); ?></div>
					<div class="sitestaffr-rc-sub"><?php esc_html_e( 'You\'re open around the clock', 'sitestaffr' ); ?></div>
				<?php elseif ( 'unreadable' === $report_hours_state ) : ?>
					<a class="sitestaffr-rc-add-hours" href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-settings#sitestaffr-business-hours' ) ); ?>"><?php esc_html_e( 'Check your opening hours', 'sitestaffr' ); ?></a>
					<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'while you were closed', 'sitestaffr' ); ?></div>
					<div class="sitestaffr-rc-sub"><?php esc_html_e( 'Set your hours in the schedule so the chart can split by them', 'sitestaffr' ); ?></div>
				<?php else : ?>
					<a class="sitestaffr-rc-add-hours" href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-settings#sitestaffr-business-hours' ) ); ?>"><?php esc_html_e( 'Add your opening hours', 'sitestaffr' ); ?></a>
					<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'while you were closed', 'sitestaffr' ); ?></div>
					<div class="sitestaffr-rc-sub"><?php esc_html_e( 'See what your agent handled after hours', 'sitestaffr' ); ?></div>
				<?php endif; ?>
			</div>
			<div class="sitestaffr-rc-score">
				<b><?php echo esc_html( $rc_duration ); ?></b>
				<div class="sitestaffr-rc-lbl"><?php esc_html_e( 'of conversations handled', 'sitestaffr' ); ?></div>
				<div class="sitestaffr-rc-sub"><?php esc_html_e( 'Time you didn\'t spend answering', 'sitestaffr' ); ?></div>
			</div>
		</div>

		<section class="sitestaffr-rc-panel sitestaffr-rc-chart">
			<h3><?php echo esc_html( $rc_chart_title ); ?></h3>
			<p class="sitestaffr-rc-cap"><?php echo esc_html( $rc_chart_sub ); ?></p>
			<?php if ( isset( $has_real_conversations ) && ! $has_real_conversations ) : ?>
			<p class="sitestaffr-rc-empty sitestaffr-rc-first"><?php esc_html_e( 'Your first visitor conversation will show up here.', 'sitestaffr' ); ?></p>
			<?php endif; ?>
			<div class="sitestaffr-rc-days<?php echo $report_has_hours ? '' : ' is-plain'; ?>">
				<?php foreach ( $report_bars as $rc_i => $rc_bar ) : ?>
					<?php
					$rc_open   = (int) $rc_bar['open'];
					$rc_closed = (int) $rc_bar['closed'];
					$rc_count  = $rc_open + $rc_closed;
					$rc_future = (int) $rc_bar['ts'] > $rc_now_ts;
					$rc_pct    = $rc_count > 0 ? max( 4, (int) round( ( $rc_count / $rc_max ) * 100 ) ) : 0;
					if ( 'all' === $report_period ) {
						$rc_when = wp_date( 'F Y', $rc_bar['ts'] );
						$rc_tick = wp_date( 'M', $rc_bar['ts'] );
					} elseif ( 'month' === $report_period ) {
						$rc_when = wp_date( 'l, F j', $rc_bar['ts'] );
						$rc_tick = wp_date( 'j', $rc_bar['ts'] );
					} else {
						$rc_when = wp_date( 'l', $rc_bar['ts'] );
						$rc_tick = wp_date( 'D', $rc_bar['ts'] );
					}
					if ( $report_has_hours ) {
						$rc_aria = sprintf(
							/* translators: 1: day or month, like "Monday", 2: conversations that day, 3: of those, how many came while the business was closed. */
							_n( '%1$s: %2$d conversation, %3$d while you were closed', '%1$s: %2$d conversations, %3$d while you were closed', $rc_count, 'sitestaffr' ),
							$rc_when,
							$rc_count,
							$rc_closed
						);
					} else {
						$rc_aria = sprintf(
							/* translators: 1: day or month, like "Monday", 2: conversations that day. */
							_n( '%1$s: %2$d conversation', '%1$s: %2$d conversations', $rc_count, 'sitestaffr' ),
							$rc_when,
							$rc_count
						);
					}
					?>
					<div class="sitestaffr-rc-day<?php echo $rc_future ? ' is-future' : ''; ?>">
						<div class="sitestaffr-rc-plot">
							<div class="sitestaffr-rc-col" style="<?php echo esc_attr( 'height:' . ( $rc_future ? 0 : $rc_pct ) . '%' ); ?>" role="img" aria-label="<?php echo esc_attr( $rc_aria ); ?>">
								<?php if ( $rc_closed > 0 ) : ?><div class="sitestaffr-rc-seg-closed" style="<?php echo esc_attr( 'flex-grow:' . $rc_closed ); ?>"></div><?php endif; ?>
								<?php if ( $rc_open > 0 ) : ?><div class="sitestaffr-rc-seg-open" style="<?php echo esc_attr( 'flex-grow:' . $rc_open ); ?>"></div><?php endif; ?>
							</div>
						</div>
						<span class="sitestaffr-rc-tick" aria-hidden="true"><?php echo 0 === ( $rc_i % $rc_label_step ) ? esc_html( $rc_tick ) : ''; ?></span>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( $report_has_hours ) : ?>
			<div class="sitestaffr-rc-legend">
				<span><i class="sitestaffr-rc-key-closed"></i><?php esc_html_e( 'While you were closed', 'sitestaffr' ); ?></span>
				<span><i class="sitestaffr-rc-key-open"></i><?php esc_html_e( 'During opening hours', 'sitestaffr' ); ?></span>
			</div>
			<?php endif; ?>
		</section>

		<?php // "Your agent" (plugin #461): problems first, then what it is doing, then voice minutes. ?>
		<section class="sitestaffr-rc-panel sitestaffr-rc-agent" aria-labelledby="sitestaffr-rc-agent-title">
			<h3 id="sitestaffr-rc-agent-title"><?php esc_html_e( 'Your agent', 'sitestaffr' ); ?></h3>

			<?php foreach ( $rc_problems as $rc_problem ) : ?>
			<div class="sitestaffr-rc-att is-warn"<?php echo ! empty( $rc_problem['id'] ) ? ' id="' . esc_attr( $rc_problem['id'] ) . '"' : ''; ?>>
				<?php echo wp_kses( $rc_icon( isset( $rc_problem_icons[ $rc_problem['icon'] ] ) ? $rc_problem_icons[ $rc_problem['icon'] ] : 'alert', 'sitestaffr-rc-att-icon' ), $rc_svg_kses ); ?>
				<div>
					<?php echo esc_html( $rc_problem['title'] ); ?>
					<small><?php echo esc_html( $rc_problem['desc'] ); ?></small>
					<span class="sitestaffr-rc-att-links">
						<?php foreach ( $rc_problem['links'] as $rc_link ) : ?>
							<a href="<?php echo esc_url( $rc_link[1] ); ?>"><?php echo esc_html( $rc_link[0] ); ?></a>
						<?php endforeach; ?>
						<?php if ( ! empty( $rc_problem['dismiss'] ) ) : ?>
							<button type="button" class="sitestaffr-coverage-nudge-dismiss"><?php echo esc_html( $rc_problem['dismiss'] ); ?></button>
						<?php endif; ?>
					</span>
				</div>
			</div>
			<?php endforeach; ?>

			<?php if ( '' !== $rc_answering ) : ?>
			<div class="sitestaffr-rc-att">
				<?php echo wp_kses( $rc_icon( 'check', 'sitestaffr-rc-att-icon' ), $rc_svg_kses ); ?>
				<div>
					<?php echo esc_html( $rc_answering ); ?>
					<small><?php echo esc_html( $rc_where ); ?></small>
				</div>
			</div>
			<?php endif; ?>

			<?php if ( null !== $rc_last ) : ?>
			<div class="sitestaffr-rc-att">
				<?php echo wp_kses( $rc_icon( 'chat', 'sitestaffr-rc-att-icon is-info' ), $rc_svg_kses ); ?>
				<div>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: how long ago, like "12 minutes". */
							__( 'Last conversation %s ago', 'sitestaffr' ),
							human_time_diff( min( $rc_last['ts'], $rc_now_ts ), $rc_now_ts )
						)
					);
					?>
					<small><?php echo $rc_last['text'] ? esc_html__( 'By text', 'sitestaffr' ) : esc_html__( 'By voice', 'sitestaffr' ); ?></small>
				</div>
			</div>
			<?php endif; ?>

			<?php if ( '' !== $rc_pages_line ) : ?>
			<div class="sitestaffr-rc-att">
				<?php echo wp_kses( $rc_icon( 'check', 'sitestaffr-rc-att-icon' ), $rc_svg_kses ); ?>
				<div>
					<?php echo esc_html( $rc_pages_line ); ?>
					<?php if ( '' !== $rc_synced_line ) : ?>
					<small><?php echo esc_html( $rc_synced_line ); ?></small>
					<?php endif; ?>
				</div>
			</div>
			<?php endif; ?>

			<?php // Mints its 15-minute token at click time, like the header's button (#460). ?>
			<a class="sitestaffr-rc-btn sitestaffr-rc-btn--sm sitestaffr-rc-btn--ghost sitestaffr-rc-try" href="<?php echo esc_url( SiteStaffr_Test_Mode::launch_url() ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( $rc_icon( 'mic' ), $rc_svg_kses ); ?><?php esc_html_e( 'Try your agent', 'sitestaffr' ); ?></a>

			<?php if ( isset( $getting_started_view ) && 'report_steps_link' === $getting_started_view ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sitestaffr-gs-form">
				<?php wp_nonce_field( SiteStaffr_Getting_Started::ACTION ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( SiteStaffr_Getting_Started::ACTION ); ?>" />
				<button type="submit" name="choice" value="show" class="sitestaffr-gs-show"><?php esc_html_e( 'Show setup steps', 'sitestaffr' ); ?></button>
			</form>
			<?php endif; ?>

			<?php if ( $dashboard_is_free ) : ?>
				<?php if ( null !== $dashboard_free_usage ) : ?>
				<hr class="sitestaffr-rc-div" />
				<?php // Free has no voice and no add-ons: conversations used, no meter. Used up is the one warning. ?>
				<div class="sitestaffr-rc-mins<?php echo $rc_free_used_up ? ' is-out' : ''; ?>">
					<span class="sitestaffr-rc-mins-lbl"><?php esc_html_e( 'Conversations this month', 'sitestaffr' ); ?></span>
					<p class="sitestaffr-rc-plain">
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: conversations used this month, 2: monthly limit. */
								esc_html__( '%1$s of %2$s used', 'sitestaffr' ),
								'<b>' . esc_html( number_format_i18n( (int) $dashboard_free_usage['used'] ) ) . '</b>',
								esc_html( number_format_i18n( (int) $dashboard_free_usage['limit'] ) )
							),
							array( 'b' => array() )
						);
						?>
						<small>
							<?php
							if ( null !== $dashboard_free_usage['resets_ts'] ) {
								echo esc_html(
									sprintf(
										/* translators: %s: date the Free month resets, like November 1. */
										__( 'Free plan, text chat. Resets %s.', 'sitestaffr' ),
										SiteStaffr_Free_Plan::format_date( $dashboard_free_usage['resets_ts'] )
									)
								);
							} else {
								esc_html_e( 'Free plan, text chat.', 'sitestaffr' );
							}
							?>
						</small>
					</p>
				</div>
				<?php endif; ?>
			<?php elseif ( $rc_is_exempt ) : ?>
			<hr class="sitestaffr-rc-div" />
			<div class="sitestaffr-rc-mins">
				<span class="sitestaffr-rc-mins-lbl"><?php esc_html_e( 'Voice minutes', 'sitestaffr' ); ?></span>
				<p class="sitestaffr-rc-plain"><?php esc_html_e( 'Not counted on this site', 'sitestaffr' ); ?></p>
			</div>
			<?php else : ?>
			<hr class="sitestaffr-rc-div" />
			<div class="sitestaffr-rc-mins<?php echo 'ok' === $rc_meter['state'] ? '' : esc_attr( ' is-' . $rc_meter['state'] ); ?>">
				<span class="sitestaffr-rc-mins-lbl"><?php esc_html_e( 'Voice minutes', 'sitestaffr' ); ?></span>
				<div class="sitestaffr-rc-meter">
					<?php
					/* translators: 1: voice minutes left, 2: voice minutes this cycle (the plan's plus any add-on minutes). */
					$rc_ring_label = sprintf( __( '%1$d of %2$d voice minutes left', 'sitestaffr' ), (int) $total, (int) $rc_voice_cycle );
					?>
					<div class="sitestaffr-rc-ring" role="img" aria-label="<?php echo esc_attr( $rc_ring_label ); ?>">
						<svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
							<circle class="sitestaffr-rc-ring-track" cx="60" cy="60" r="52"/>
							<?php if ( $rc_meter['arc'] > 0 ) : ?>
							<circle class="sitestaffr-rc-ring-arc" cx="60" cy="60" r="52" stroke-dasharray="<?php echo esc_attr( $rc_meter['arc'] . ' ' . SiteStaffr_Dashboard_Report::RING_LENGTH ); ?>" transform="rotate(-90 60 60)"/>
							<?php endif; ?>
						</svg>
						<?php $rc_left_text = number_format_i18n( (int) $total ); ?>
						<div class="sitestaffr-rc-ring-n<?php echo strlen( $rc_left_text ) > 3 ? ' is-long' : ''; ?>">
							<b><?php echo esc_html( $rc_left_text ); ?></b>
							<?php /* translators: %s: voice minutes this cycle, like "340". */ ?>
							<span><?php echo esc_html( sprintf( __( 'of %s left', 'sitestaffr' ), number_format_i18n( (int) $rc_voice_cycle ) ) ); ?></span>
						</div>
					</div>
					<ul class="sitestaffr-rc-split">
						<?php if ( 'out' === $rc_meter['state'] ) : ?>
						<li><?php esc_html_e( 'None left from your plan', 'sitestaffr' ); ?></li>
						<?php else : ?>
						<?php /* translators: %s: voice minutes left from the plan. */ ?>
						<li><?php echo esc_html( sprintf( __( '%s from your plan', 'sitestaffr' ), number_format_i18n( (int) $included ) ) ); ?></li>
						<?php endif; ?>
						<?php if ( (int) $purchased > 0 ) : ?>
						<?php /* translators: %s: add-on voice minutes left. */ ?>
						<li><?php echo esc_html( sprintf( __( '%s add-on, never expire', 'sitestaffr' ), number_format_i18n( (int) $purchased ) ) ); ?></li>
						<?php endif; ?>
						<?php if ( '' !== $rc_reset_line ) : ?>
						<li class="sitestaffr-rc-reset"><?php echo esc_html( $rc_reset_line ); ?></li>
						<?php endif; ?>
					</ul>
				</div>
				<?php if ( 'out' === $rc_meter['state'] ) : ?>
				<p class="sitestaffr-rc-pace">
					<?php echo wp_kses( $rc_icon( 'mic' ), $rc_svg_kses ); ?>
					<span>
						<?php echo esc_html( $rc_renews ? __( 'Voice chat is off until you add minutes or they reset. Text chat is still answering.', 'sitestaffr' ) : __( 'Voice chat is off until you add minutes. Text chat is still answering.', 'sitestaffr' ) ); ?>
						<button type="button" class="sitestaffr-rc-linkbtn" data-open-buy-modal><?php esc_html_e( 'Add minutes', 'sitestaffr' ); ?></button>
					</span>
				</p>
				<?php elseif ( 'short' === $rc_meter['state'] ) : ?>
				<p class="sitestaffr-rc-pace">
					<?php echo wp_kses( $rc_icon( $rc_meter['urgent'] ? 'alert' : 'clock' ), $rc_svg_kses ); ?>
					<span>
						<?php /* translators: %s: the date the voice minutes run out at the current pace, like "November 3". */ ?>
						<b><?php echo esc_html( sprintf( __( 'Runs out around %s', 'sitestaffr' ), wp_date( 'F j', $rc_meter['runs_out_ts'], $dashboard_display_tz ) ) ); ?></b>
						<button type="button" class="sitestaffr-rc-linkbtn" data-open-buy-modal><?php esc_html_e( 'Buy more minutes', 'sitestaffr' ); ?></button>
					</span>
				</p>
				<?php elseif ( $rc_meter['on_pace'] || $rc_meter['buy'] ) : ?>
				<p class="sitestaffr-rc-pace">
					<?php if ( $rc_meter['on_pace'] ) : ?>
					<?php echo wp_kses( $rc_icon( 'check' ), $rc_svg_kses ); ?>
					<?php endif; ?>
					<span>
						<?php if ( $rc_meter['on_pace'] ) : ?>
						<?php esc_html_e( 'On pace to last until they reset', 'sitestaffr' ); ?>
						<?php endif; ?>
						<?php if ( $rc_meter['buy'] ) : ?>
						<button type="button" class="sitestaffr-rc-linkbtn" data-open-buy-modal><?php esc_html_e( 'Buy more minutes', 'sitestaffr' ); ?></button>
						<?php endif; ?>
					</span>
				</p>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</section>

		<div class="sitestaffr-rc-two sitestaffr-rc-lower">
			<section class="sitestaffr-rc-panel">
				<h3><?php esc_html_e( 'What people asked about', 'sitestaffr' ); ?></h3>
				<?php /* translators: %s: the period, like "this week". */ ?>
				<p class="sitestaffr-rc-cap"><?php echo esc_html( sprintf( __( 'Grouped from every conversation %s', 'sitestaffr' ), $rc_period_phrase ) ); ?></p>
				<?php if ( empty( $report_topics['rows'] ) ) : ?>
					<p class="sitestaffr-rc-empty"><?php esc_html_e( 'Topics show up here as new conversations come in.', 'sitestaffr' ); ?></p>
				<?php else : ?>
					<?php foreach ( $report_topics['rows'] as $rc_topic ) : ?>
					<div class="sitestaffr-rc-topic">
						<span><?php echo esc_html( $rc_topic['label'] ); ?></span>
						<span class="sitestaffr-rc-topic-bar"><i style="<?php echo esc_attr( 'width:' . (int) round( ( $rc_topic['count'] / $rc_topic_max ) * 100 ) . '%' ); ?>"></i></span>
						<b><?php echo esc_html( number_format_i18n( $rc_topic['count'] ) ); ?></b>
					</div>
					<?php endforeach; ?>
					<?php if ( $report_topics['rest'] > 0 ) : ?>
					<div class="sitestaffr-rc-topic">
						<span><?php esc_html_e( 'Everything else', 'sitestaffr' ); ?></span>
						<span class="sitestaffr-rc-topic-bar"><i style="<?php echo esc_attr( 'width:' . (int) round( ( $report_topics['rest'] / $rc_topic_max ) * 100 ) . '%' ); ?>"></i></span>
						<b><?php echo esc_html( number_format_i18n( $report_topics['rest'] ) ); ?></b>
					</div>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<section class="sitestaffr-rc-panel">
				<h3><?php esc_html_e( 'Where your agent needs coaching', 'sitestaffr' ); ?></h3>
				<p class="sitestaffr-rc-cap"><?php esc_html_e( 'Questions it couldn\'t answer. Answer once and it will know next time.', 'sitestaffr' ); ?></p>
				<?php if ( empty( $rc_coach_rows ) && $rc_analyzed > 0 ) : ?>
					<?php /* translators: %s: the period, like "this week". */ ?>
					<p class="sitestaffr-rc-empty"><?php echo esc_html( sprintf( __( 'Nothing to coach. Your agent had an answer for every question %s.', 'sitestaffr' ), $rc_period_phrase ) ); ?></p>
				<?php elseif ( empty( $rc_coach_rows ) ) : ?>
					<?php // Nothing in this period has been read yet, so make no claim about the answers. ?>
					<p class="sitestaffr-rc-empty"><?php esc_html_e( 'Questions your agent couldn\'t answer show up here as conversations come in.', 'sitestaffr' ); ?></p>
				<?php else : ?>
					<?php foreach ( $rc_coach_rows as $rc_coach ) : ?>
					<div class="sitestaffr-rc-coach">
						<div>
							<p><b><?php echo esc_html( $rc_coach['text'] ); ?></b></p>
							<span><?php echo esc_html( $rc_coach['meta'] ); ?></span>
						</div>
						<div class="sitestaffr-rc-coach-acts">
							<a class="sitestaffr-rc-btn sitestaffr-rc-btn--sm sitestaffr-rc-btn--ghost" href="<?php echo esc_url( $rc_coach['url'] ); ?>"><?php esc_html_e( 'Add an answer', 'sitestaffr' ); ?></a>
							<?php /* translators: %s: the question, read out by screen readers with the button. */ ?>
							<button type="button" class="sitestaffr-rc-linkbtn sitestaffr-rc-coach-dismiss" data-question="<?php echo esc_attr( $rc_coach['text'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Not needed: %s', 'sitestaffr' ), $rc_coach['text'] ) ); ?>"><?php esc_html_e( 'Not needed', 'sitestaffr' ); ?></button>
						</div>
					</div>
					<?php endforeach; ?>
					<?php // Shown by the Dashboard script once the owner has marked every question "Not needed". ?>
					<p class="sitestaffr-rc-empty sitestaffr-rc-coach-done" hidden><?php esc_html_e( 'Nothing left to coach right now.', 'sitestaffr' ); ?></p>
				<?php endif; ?>
			</section>
		</div>
	</div>

	<?php if ( null !== $report_blog ) : ?>
	<section class="sitestaffr-rc-blog<?php echo 'none' === $report_blog['next_state'] ? ' sitestaffr-rc-blog--three' : ''; ?>" aria-label="<?php esc_attr_e( 'Blog Agent', 'sitestaffr' ); ?>">
		<div class="sitestaffr-rc-bhead">
			<h2><?php esc_html_e( 'Blog Agent', 'sitestaffr' ); ?></h2>
			<?php if ( '' !== $report_blog_days ) : ?>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: the days posts go out, such as "Tuesdays and Thursdays". */
						__( 'Posts on %s', 'sitestaffr' ),
						$report_blog_days
					)
				);
				?>
			</p>
			<?php endif; ?>
		</div>
		<div class="sitestaffr-rc-bcell">
			<span class="sitestaffr-rc-blbl"><?php esc_html_e( 'Waiting for your review', 'sitestaffr' ); ?></span>
			<b>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of blog posts. */
						_n( '%s post', '%s posts', (int) $report_blog['waiting'], 'sitestaffr' ),
						number_format_i18n( (int) $report_blog['waiting'] )
					)
				);
				?>
			</b>
			<?php if ( (int) $report_blog['waiting'] > 0 && '' !== $report_blog_title ) : ?>
			<span class="sitestaffr-rc-bsub"><?php echo esc_html( '"' . $report_blog_title . '"' ); ?></span>
			<?php endif; ?>
			<?php if ( (int) $report_blog['waiting'] > 0 ) : ?>
			<a class="sitestaffr-rc-btn sitestaffr-rc-btn--sm" href="<?php echo esc_url( $report_blog_url ); ?>"><?php esc_html_e( 'Review', 'sitestaffr' ); ?></a>
			<?php endif; ?>
		</div>
		<div class="sitestaffr-rc-bcell">
			<span class="sitestaffr-rc-blbl"><?php esc_html_e( 'Published this month', 'sitestaffr' ); ?></span>
			<b>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of blog posts. */
						_n( '%s post', '%s posts', (int) $report_blog['published'], 'sitestaffr' ),
						number_format_i18n( (int) $report_blog['published'] )
					)
				);
				?>
			</b>
			<?php if ( (int) $report_blog['budget'] > 0 ) : ?>
			<span class="sitestaffr-rc-bsub">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of posts the plan includes each month. */
						__( 'Your plan includes %d a month', 'sitestaffr' ),
						(int) $report_blog['budget']
					)
				);
				?>
			</span>
			<?php endif; ?>
		</div>
		<?php if ( 'none' !== $report_blog['next_state'] ) : ?>
		<div class="sitestaffr-rc-bcell">
			<span class="sitestaffr-rc-blbl"><?php esc_html_e( 'Next post due', 'sitestaffr' ); ?></span>
			<?php if ( 'due' === $report_blog['next_state'] ) : ?>
			<b><?php echo esc_html( wp_date( 'l, F j', $report_blog['next_ts'] ) ); ?></b>
			<span class="sitestaffr-rc-bsub">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: time of day, such as "7:00 AM". */
						__( '%s, your time', 'sitestaffr' ),
						wp_date( 'g:i A', $report_blog['next_ts'] )
					)
				);
				?>
			</span>
			<?php elseif ( 'budget_used' === $report_blog['next_state'] ) : ?>
			<b><?php esc_html_e( 'No more this month', 'sitestaffr' ); ?></b>
			<span class="sitestaffr-rc-bsub">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of posts in the monthly allowance. */
						__( 'All %d posts for this month are written', 'sitestaffr' ),
						(int) $report_blog['budget']
					)
				);
				?>
			</span>
			<?php else : ?>
			<b><?php esc_html_e( 'Waiting on a topic', 'sitestaffr' ); ?></b>
			<span class="sitestaffr-rc-bsub sitestaffr-rc-bsub--link"><a href="<?php echo esc_url( $report_blog_url ); ?>"><?php esc_html_e( 'Approve a topic so the next post can be written', 'sitestaffr' ); ?></a></span>
			<?php endif; ?>
		</div>
		<?php endif; ?>
	</section>
	<?php endif; ?>

	<?php if ( '' !== $review_ask ) : ?>
	<?php // One slim line under the card, as in the approved mockup (#438, #444). ?>
	<div class="sitestaffr-review-ask" id="sitestaffr-review-ask" role="region" aria-labelledby="sitestaffr-review-ask-title">
		<p class="sitestaffr-review-ask-text">
			<strong id="sitestaffr-review-ask-title">
				<?php
				if ( 'lead' === $review_ask ) {
					esc_html_e( 'Your AI receptionist captured its first lead.', 'sitestaffr' );
				} else {
					echo esc_html( sprintf(
						/* translators: %s: number of conversations (10 or more) */
						__( 'Your AI receptionist has answered %s conversations.', 'sitestaffr' ),
						number_format_i18n( $real_conversation_count )
					) );
				}
				?>
			</strong>
			<?php esc_html_e( 'If it is earning its keep, a short review on WordPress.org helps other site owners find it.', 'sitestaffr' ); ?>
		</p>
		<div class="sitestaffr-review-ask-actions">
			<a href="<?php echo esc_url( SiteStaffr_Review_Ask::REVIEW_URL ); ?>" class="button sitestaffr-review-ask-choice" data-choice="review" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'sitestaffr' ); ?></a>
			<button type="button" class="button-link sitestaffr-review-ask-choice" data-choice="later"><?php esc_html_e( 'Maybe later', 'sitestaffr' ); ?></button>
			<button type="button" class="button-link sitestaffr-review-ask-choice" data-choice="never"><?php esc_html_e( "Don't ask again", 'sitestaffr' ); ?></button>
		</div>
	</div>
	<?php endif; ?>

</div><!-- .sitestaffr-rc -->

<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
