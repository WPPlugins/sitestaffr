<?php
/**
 * Dashboard printable report (plugin #446): one US Letter page in the business's name.
 *
 * Approved mockup 2 of the 2026-10-17 print round, in the letterhead every owner PDF shares
 * (plugin #643, SiteStaffr_Paper). Rendered by
 * SiteStaffr_Dashboard_Print::render() through admin-dashboard.php, which computes every
 * value read here, so paper always matches the Dashboard. The report card partial is
 * included for its prepared values only.
 *
 * Kept off paper on purpose: the waiting banner and every visitor name, number and email,
 * the period switch, all buttons and links, the review ask and wp-admin chrome.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/dashboard-report-card.php';

$pr_start = ( new DateTimeImmutable( '@' . (int) $report_window['start_ts'] ) )->setTimezone( $report_tz );
$pr_now   = $report_now;

// The period line, with real dates and the year.
$pr_formats = SiteStaffr_Dashboard_Print::range_formats( $report_period, $pr_start, $pr_now );
$pr_end     = wp_date( $pr_formats['end'], $pr_now->getTimestamp() );
$pr_range   = null === $pr_formats['start']
	? $pr_end
	/* translators: 1: the date the period started, 2: today's date. Like "Monday, October 12 to Friday, October 16, 2026". */
	: sprintf( __( '%1$s to %2$s', 'sitestaffr' ), wp_date( $pr_formats['start'], $pr_start->getTimestamp() ), $pr_end );

// One name for every period (#643): the dates under it say which week or month.
$pr_label = __( 'Dashboard report', 'sitestaffr' );

if ( 'month' === $report_period ) {
	$pr_when  = wp_date( 'F Y', $pr_now->getTimestamp() );
	$pr_sub   = __( 'How the AI agent on your website did this month so far.', 'sitestaffr' );
	/* translators: 1: business name, 2: month and year, like "October 2026". Also the saved PDF's file name. */
	$pr_title = sprintf( __( '%1$s, %2$s', 'sitestaffr' ), $report_business, wp_date( 'F Y', $pr_now->getTimestamp() ) );
} elseif ( 'all' === $report_period ) {
	/* translators: %s: month and year of the first conversation, like "June 2026". */
	$pr_when  = sprintf( __( 'since %s', 'sitestaffr' ), wp_date( 'F Y', $pr_start->getTimestamp() ) );
	$pr_sub   = __( 'How the AI agent on your website did since its first conversation.', 'sitestaffr' );
	/* translators: 1: business name, 2: month and year of the first conversation. Also the saved PDF's file name. */
	$pr_title = sprintf( __( '%1$s, since %2$s', 'sitestaffr' ), $report_business, wp_date( 'F Y', $pr_start->getTimestamp() ) );
} else {
	/* translators: %s: the date the week started, like "October 12, 2026". */
	$pr_when  = sprintf( __( 'week of %s', 'sitestaffr' ), wp_date( 'F j, Y', $pr_start->getTimestamp() ) );
	$pr_sub   = null === $pr_formats['start']
		? __( 'How the AI agent on your website did today.', 'sitestaffr' )
		: sprintf(
			/* translators: 1: weekday the week started, 2: today's weekday. Like "Monday through Friday". */
			__( 'How the AI agent on your website did, %1$s through %2$s so far.', 'sitestaffr' ),
			wp_date( 'l', $pr_start->getTimestamp() ),
			wp_date( 'l', $pr_now->getTimestamp() )
		);
	/* translators: 1: business name, 2: the date the week started. Also the saved PDF's file name. */
	$pr_title = sprintf( __( '%1$s, week of %2$s', 'sitestaffr' ), $report_business, wp_date( 'F j, Y', $pr_start->getTimestamp() ) );
}

$pr_logo_url = SiteStaffr_Paper::logo_url();
$pr_address  = SiteStaffr_Dashboard_Print::site_address( home_url( '/' ) );
$pr_dense    = SiteStaffr_Dashboard_Print::dense_chart( count( $report_bars ) );

// Attendance on paper: what the agent did, then the plan line, then anything that needs the owner.
$pr_plan = null;
if ( $dashboard_is_free ) {
	if ( null !== $dashboard_free_usage ) {
		$pr_plan = array(
			/* translators: 1: conversations used this month, 2: monthly limit. */
			'title' => sprintf( __( '%1$d of %2$d conversations used this month', 'sitestaffr' ), (int) $dashboard_free_usage['used'], (int) $dashboard_free_usage['limit'] ),
			/* translators: %s: date the Free month resets, like November 1. */
			'desc'  => null !== $dashboard_free_usage['resets_ts'] ? sprintf( __( 'Resets %s', 'sitestaffr' ), SiteStaffr_Free_Plan::format_date( $dashboard_free_usage['resets_ts'] ) ) : '',
			'warn'  => $rc_free_used_up,
		);
	}
} elseif ( $rc_is_exempt ) {
	$pr_plan = array( 'title' => __( 'Voice minutes are not counted on this site', 'sitestaffr' ), 'desc' => '', 'warn' => false );
} else {
	$pr_plan = array(
		/* translators: 1: voice minutes left, 2: voice minutes this cycle (the plan's plus any add-on minutes). */
		'title' => sprintf( __( '%1$d of %2$d voice minutes left', 'sitestaffr' ), (int) $total, (int) $rc_voice_cycle ),
		'desc'  => $rc_pace_line,
		'warn'  => $health_voice_exhausted,
	);
}

$pr_styles = array(
	'sitestaffr-print-fonts'  => 'admin/css/sitestaffr-fonts.css',
	'sitestaffr-print-global' => 'admin/css/sitestaffr-global.css',
	'sitestaffr-print-report' => 'admin/css/sitestaffr-dashboard-report.css',
	SiteStaffr_Paper::HANDLE  => SiteStaffr_Paper::STYLE,
	'sitestaffr-print-sheet'  => 'admin/css/sitestaffr-dashboard-print.css',
);
$pr_deps = array();
foreach ( $pr_styles as $pr_handle => $pr_path ) {
	wp_register_style( $pr_handle, SITESTAFFR_PLUGIN_URL . $pr_path, $pr_deps, SITESTAFFR_VERSION );
	$pr_deps = array( $pr_handle );
}
/* translators: %s: which period, like "October 2026" or "week of October 12, 2026". Printed at the foot of every page. */
wp_add_inline_style( SiteStaffr_Paper::HANDLE, SiteStaffr_Paper::page_css( SiteStaffr_Paper::foot_line( $report_business, sprintf( __( 'Dashboard report, %s', 'sitestaffr' ), $pr_when ) ) ) );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $pr_title ); ?></title>
<?php wp_print_styles( array_keys( $pr_styles ) ); ?>
</head>
<body class="sitestaffr-paper">
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
<symbol id="sitestaffr-i-check" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/></symbol>
<symbol id="sitestaffr-i-alert" viewBox="0 0 24 24"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0zM12 9v4M12 17h.01"/></symbol>
<symbol id="sitestaffr-i-book" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z"/><path d="M4 19.5V21h16"/></symbol>
</svg>
<div class="sheet"><div class="sheet-in">

<header class="r-head">
	<div class="r-logo">
		<?php if ( $pr_logo_url ) : ?>
			<img src="<?php echo esc_url( $pr_logo_url ); ?>" alt="<?php echo esc_attr( $report_business ); ?>">
		<?php else : ?>
			<span class="r-wordmark"><?php echo esc_html( $report_business ); ?></span>
		<?php endif; ?>
	</div>
	<div class="r-period">
		<b><?php echo esc_html( $pr_label ); ?></b>
		<?php echo esc_html( $pr_range ); ?>
		<?php if ( '' !== $pr_address ) : ?>
			<br><?php echo esc_html( $pr_address ); ?>
		<?php endif; ?>
	</div>
</header>

<h1 class="r-h1"><?php echo esc_html( $rc_heading ); ?></h1>
<p class="r-sub"><?php echo esc_html( $pr_sub ); ?></p>

<div class="r-tiles">
	<div class="r-tile">
		<b><?php echo esc_html( number_format_i18n( $report_totals['conversations'] ) ); ?></b>
		<div class="l"><?php echo esc_html( _n( 'conversation', 'conversations', $report_totals['conversations'], 'sitestaffr' ) ); ?></div>
		<?php if ( '' !== $rc_delta_line ) : ?>
			<div class="s"><?php echo wp_kses( $rc_delta_line, array( 'span' => array( 'class' => true ) ) ); ?></div>
		<?php endif; ?>
	</div>
	<div class="r-tile">
		<b><?php echo esc_html( number_format_i18n( $report_totals['people'] ) ); ?></b>
		<div class="l"><?php echo esc_html( _n( 'person left their details', 'people left their details', $report_totals['people'], 'sitestaffr' ) ); ?></div>
		<div class="s"><?php esc_html_e( 'With a phone or email', 'sitestaffr' ); ?></div>
	</div>
	<div class="r-tile">
		<?php if ( $report_has_hours ) : ?>
			<b><?php echo esc_html( number_format_i18n( $report_totals['closed'] ) ); ?></b>
			<div class="l"><?php esc_html_e( 'while you were closed', 'sitestaffr' ); ?></div>
			<div class="s"><?php esc_html_e( 'Outside your opening hours', 'sitestaffr' ); ?></div>
		<?php elseif ( 'always_open' === $report_hours_state ) : ?>
			<b><?php echo esc_html( number_format_i18n( 0 ) ); ?></b>
			<div class="l"><?php esc_html_e( 'while you were closed', 'sitestaffr' ); ?></div>
			<div class="s"><?php esc_html_e( 'Open around the clock', 'sitestaffr' ); ?></div>
		<?php else : ?>
			<b class="r-unset"><?php esc_html_e( 'Not set', 'sitestaffr' ); ?></b>
			<div class="l"><?php esc_html_e( 'while you were closed', 'sitestaffr' ); ?></div>
			<div class="s"><?php echo 'unreadable' === $report_hours_state ? esc_html__( 'The opening hours couldn\'t be read', 'sitestaffr' ) : esc_html__( 'No opening hours set yet', 'sitestaffr' ); ?></div>
		<?php endif; ?>
	</div>
	<div class="r-tile">
		<b><?php echo esc_html( $rc_duration ); ?></b>
		<div class="l"><?php esc_html_e( 'of conversations handled', 'sitestaffr' ); ?></div>
		<div class="s"><?php esc_html_e( 'Time you didn\'t spend answering', 'sitestaffr' ); ?></div>
	</div>
</div>

<div class="r-grid">
	<section class="r-panel">
		<h2><?php echo esc_html( $rc_chart_title ); ?></h2>
		<p class="cap"><?php echo esc_html( $rc_chart_sub ); ?></p>
		<div class="sitestaffr-rc-days<?php echo $report_has_hours ? '' : ' is-plain'; ?><?php echo $pr_dense ? ' is-dense' : ''; ?>">
			<?php foreach ( $report_bars as $rc_i => $rc_bar ) : ?>
				<?php
				$rc_open   = (int) $rc_bar['open'];
				$rc_closed = (int) $rc_bar['closed'];
				$rc_count  = $rc_open + $rc_closed;
				$rc_future = (int) $rc_bar['ts'] > $rc_now_ts;
				$rc_pct    = $rc_count > 0 ? max( 4, (int) round( ( $rc_count / $rc_max ) * 100 ) ) : 0;
				if ( 'all' === $report_period ) {
					$rc_tick = wp_date( 'M', $rc_bar['ts'] );
				} elseif ( 'month' === $report_period ) {
					$rc_tick = wp_date( 'j', $rc_bar['ts'] );
				} else {
					$rc_tick = wp_date( 'D', $rc_bar['ts'] );
				}
				?>
				<div class="sitestaffr-rc-day<?php echo $rc_future ? ' is-future' : ''; ?>">
					<div class="sitestaffr-rc-plot">
						<?php if ( $rc_count > 0 && ! $rc_future ) : ?><span class="pp-n"><?php echo esc_html( number_format_i18n( $rc_count ) ); ?></span><?php endif; ?>
						<div class="sitestaffr-rc-col" style="<?php echo esc_attr( 'height:' . ( $rc_future ? 0 : $rc_pct ) . '%' ); ?>">
							<?php if ( $rc_closed > 0 ) : ?><div class="sitestaffr-rc-seg-closed" style="<?php echo esc_attr( 'flex-grow:' . $rc_closed ); ?>"></div><?php endif; ?>
							<?php if ( $rc_open > 0 ) : ?><div class="sitestaffr-rc-seg-open" style="<?php echo esc_attr( 'flex-grow:' . $rc_open ); ?>"></div><?php endif; ?>
						</div>
					</div>
					<span class="sitestaffr-rc-tick"><?php echo 0 === ( $rc_i % $rc_label_step ) ? esc_html( $rc_tick ) : ''; ?></span>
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

	<section class="r-panel">
		<h2><?php esc_html_e( 'What people asked about', 'sitestaffr' ); ?></h2>
		<?php /* translators: %s: the period, like "this week". */ ?>
		<p class="cap"><?php echo esc_html( sprintf( __( 'Grouped from every conversation %s', 'sitestaffr' ), $rc_period_phrase ) ); ?></p>
		<?php if ( empty( $report_topics['rows'] ) ) : ?>
			<p class="r-empty"><?php esc_html_e( 'Topics show up here as new conversations come in.', 'sitestaffr' ); ?></p>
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

	<section class="r-panel">
		<?php // "Coaching" is our word; the reader may not be the person who coaches. ?>
		<h2><?php esc_html_e( 'Questions your agent couldn\'t answer', 'sitestaffr' ); ?></h2>
		<p class="cap"><?php esc_html_e( 'Answer each one once in SiteStaffr and your agent will know it next time.', 'sitestaffr' ); ?></p>
		<?php if ( empty( $rc_coach_rows ) && $rc_analyzed > 0 ) : ?>
			<?php /* translators: %s: the period, like "this week". */ ?>
			<p class="r-empty"><?php echo esc_html( sprintf( __( 'None. Your agent had an answer for every question %s.', 'sitestaffr' ), $rc_period_phrase ) ); ?></p>
		<?php elseif ( empty( $rc_coach_rows ) ) : ?>
			<p class="r-empty"><?php esc_html_e( 'Questions your agent couldn\'t answer show up here as conversations come in.', 'sitestaffr' ); ?></p>
		<?php else : ?>
			<?php foreach ( $rc_coach_rows as $rc_coach ) : ?>
			<div class="r-q"><b><?php echo esc_html( $rc_coach['text'] ); ?></b><span><?php echo esc_html( $rc_coach['meta'] ); ?></span></div>
			<?php endforeach; ?>
		<?php endif; ?>
	</section>

	<section class="r-panel">
		<h2><?php esc_html_e( 'Attendance', 'sitestaffr' ); ?></h2>
		<p class="cap"><?php esc_html_e( 'Was your agent on the job?', 'sitestaffr' ); ?></p>
		<?php if ( '' !== $rc_answering ) : ?>
		<div class="r-att">
			<svg class="i" aria-hidden="true"><use href="#sitestaffr-i-check"/></svg>
			<?php // The card's present-tense line, in the past tense: paper is read after the fact. ?>
			<div><?php echo $health_voice_exhausted ? esc_html__( 'Answered every visitor by text, around the clock', 'sitestaffr' ) : esc_html__( 'Answered every visitor, around the clock', 'sitestaffr' ); ?><small><?php echo esc_html( $rc_where ); ?></small></div>
		</div>
		<?php endif; ?>
		<?php if ( null !== $pr_plan ) : ?>
		<div class="r-att">
			<svg class="i" aria-hidden="true"><use href="<?php echo $pr_plan['warn'] ? '#sitestaffr-i-alert' : '#sitestaffr-i-check'; ?>"/></svg>
			<div><?php echo esc_html( $pr_plan['title'] ); ?><?php if ( '' !== $pr_plan['desc'] ) : ?><small><?php echo esc_html( $pr_plan['desc'] ); ?></small><?php endif; ?></div>
		</div>
		<?php endif; ?>
		<?php // One line each: the screen's follow-up text tells the owner where to click in wp-admin, which paper can't do. ?>
		<?php foreach ( $rc_problems as $rc_problem ) : ?>
		<div class="r-att note">
			<svg class="i" aria-hidden="true"><use href="<?php echo esc_attr( '#sitestaffr-i-' . SiteStaffr_Dashboard_Print::warning_icon( $rc_problem['icon'] ) ); ?>"/></svg>
			<div><?php echo esc_html( $rc_problem['title'] ); ?></div>
		</div>
		<?php endforeach; ?>
	</section>
</div>

<?php if ( null !== $report_blog ) : ?>
<section class="r-blog<?php echo 'none' === $report_blog['next_state'] ? ' r-blog--three' : ''; ?>">
	<div>
		<h2><?php esc_html_e( 'Blog Agent', 'sitestaffr' ); ?></h2>
		<?php if ( '' !== $report_blog_days ) : ?>
			<?php /* translators: %s: the days posts go out, such as "Tuesdays and Thursdays". */ ?>
			<p><?php echo esc_html( sprintf( __( 'Posts on %s', 'sitestaffr' ), $report_blog_days ) ); ?></p>
		<?php endif; ?>
	</div>
	<div>
		<span class="k"><?php esc_html_e( 'Published this month', 'sitestaffr' ); ?></span>
		<?php /* translators: %s: number of blog posts. */ ?>
		<b><?php echo esc_html( sprintf( _n( '%s post', '%s posts', (int) $report_blog['published'], 'sitestaffr' ), number_format_i18n( (int) $report_blog['published'] ) ) ); ?></b>
		<?php if ( (int) $report_blog['budget'] > 0 ) : ?>
			<?php /* translators: %d: number of posts the plan includes each month. */ ?>
			<span class="t"><?php echo esc_html( sprintf( __( 'The plan includes %d a month', 'sitestaffr' ), (int) $report_blog['budget'] ) ); ?></span>
		<?php endif; ?>
	</div>
	<div>
		<span class="k"><?php esc_html_e( 'Waiting for review', 'sitestaffr' ); ?></span>
		<?php /* translators: %s: number of blog posts. */ ?>
		<b><?php echo esc_html( sprintf( _n( '%s post', '%s posts', (int) $report_blog['waiting'], 'sitestaffr' ), number_format_i18n( (int) $report_blog['waiting'] ) ) ); ?></b>
		<?php if ( (int) $report_blog['waiting'] > 0 && '' !== $report_blog_title ) : ?>
			<span class="t"><?php echo esc_html( '"' . $report_blog_title . '"' ); ?></span>
		<?php endif; ?>
	</div>
	<?php if ( 'none' !== $report_blog['next_state'] ) : ?>
	<div>
		<span class="k"><?php esc_html_e( 'Next post due', 'sitestaffr' ); ?></span>
		<?php if ( 'due' === $report_blog['next_state'] ) : ?>
			<b><?php echo esc_html( wp_date( 'l, F j', $report_blog['next_ts'] ) ); ?></b>
			<span class="t"><?php echo esc_html( wp_date( 'g:i A', $report_blog['next_ts'] ) ); ?></span>
		<?php elseif ( 'budget_used' === $report_blog['next_state'] ) : ?>
			<b><?php esc_html_e( 'No more this month', 'sitestaffr' ); ?></b>
			<?php /* translators: %d: number of posts in the monthly allowance. */ ?>
			<span class="t"><?php echo esc_html( sprintf( __( 'All %d posts for this month are written', 'sitestaffr' ), (int) $report_blog['budget'] ) ); ?></span>
		<?php else : ?>
			<b><?php esc_html_e( 'Waiting on a topic', 'sitestaffr' ); ?></b>
			<span class="t"><?php esc_html_e( 'A topic needs approving before the next post is written', 'sitestaffr' ); ?></span>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</section>
<?php endif; ?>

<div class="grow"></div>
<footer class="r-foot">
	<span>
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: today's date, like "Friday, October 16, 2026", 2: the time, like "4:12 PM". */
				__( 'Printed %1$s at %2$s. Days and hours are in the site\'s time zone.', 'sitestaffr' ),
				wp_date( 'l, F j, Y', $pr_now->getTimestamp() ),
				wp_date( 'g:i A', $pr_now->getTimestamp() )
			)
		);
		?>
		<?php // Contact details, not names: a visitor's question can still mention a name in passing. ?>
		<br><?php esc_html_e( 'Visitors\' contact details are left off on purpose. They stay in SiteStaffr.', 'sitestaffr' ); ?>
	</span>
	<span class="by"><?php esc_html_e( 'Made with', 'sitestaffr' ); ?> <img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/logo.png' ); ?>" alt="SiteStaffr"></span>
</footer>

</div></div>
<?php
// Last resort for an unusually full sheet (a long business name, several warnings and long
// questions at once): scale the content down until it fits, so the foot is never cut off and
// the report stays one page. A typical report is never scaled. Runs again once the web fonts
// load, which the print handler waits for before it prints.
wp_print_inline_script_tag(
	"(function () {
		var sheet = document.querySelector('.sheet'), inner = document.querySelector('.sheet-in');
		if (!sheet || !inner) { return; }
		function fit() {
			inner.style.zoom = '';
			var cs = getComputedStyle(sheet);
			var room = sheet.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
			if (inner.scrollHeight > room + 1) {
				inner.style.zoom = String(Math.max(0.7, Math.floor((room / inner.scrollHeight) * 100) / 100));
			}
		}
		fit();
		if (document.fonts && document.fonts.ready) { document.fonts.ready.then(fit); }
		window.addEventListener('beforeprint', fit);
	})();"
);
?>
</body>
</html>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
