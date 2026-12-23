<?php
/**
 * The shared usage report: an executive monthly report a business can hand over (plugin #284,
 * approved report-rev1, 2026-10-26). Token link, no login, read-only.
 *
 * On screen a page of cards; on paper two US Letter sheets in the letterhead every owner PDF
 * shares (plugin #643, SiteStaffr_Paper). No visitor name, number or email
 * appears anywhere on it. Rendered by SiteStaffr_Usage_Report::maybe_render_report_page(), which
 * prepares every value read here; the charts come from SiteStaffr_Usage_Charts, the same ones
 * the Usage & Billing page draws.
 *
 * Expects: $rp (array) with business, logo_url, address, heading, doc_title, period, prev_url,
 * next_url, cycle_name, created, summary, stats, sources, styles.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$rp_sum   = $rp['summary'];
$rp_stats = $rp['stats'];
$rp_nf    = static function ( $n ) {
	return number_format_i18n( (int) $n );
};
$rp_icons = array(
	'prev'  => '<path d="m15 18-6-6 6-6"/>',
	'next'  => '<path d="m9 18 6-6-6-6"/>',
	'print' => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
	'user'  => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
	'moon'  => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
	'page'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
	'cal'   => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
);
$rp_icon  = static function ( $name ) use ( $rp_icons ) {
	// Fixed markup from the table above, nothing user-supplied.
	return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $rp_icons[ $name ] . '</svg>';
};
$rp_days     = count( $rp_sum['days'] );
$rp_cycle    = max( $rp_days, (int) round( ( $rp_stats['window']['end_ts'] - $rp_stats['window']['start_ts'] ) / DAY_IN_SECONDS ) );
$rp_now_i    = $rp_sum['is_current'] ? $rp_days - 1 : null;
$rp_tz       = new DateTimeZone( 'America/New_York' );
$rp_voice    = (int) $rp_stats['voice'];
$rp_text     = (int) $rp_stats['text'];
$rp_three    = (int) ( $rp_voice > 0 ) + (int) ( null !== $rp_sum['after_hours'] ) + 1;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $rp['doc_title'] ); ?></title>
<?php wp_print_styles( $rp['styles'] ); ?>
</head>
<body class="sitestaffr-rp">
<div class="rp-bar"><div class="rp-bar-in">
	<span class="rp-cycle">
		<a href="<?php echo esc_url( $rp['prev_url'] ); ?>" rel="nofollow" aria-label="<?php esc_attr_e( 'Previous month', 'sitestaffr' ); ?>"><?php echo $rp_icon( 'prev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></a>
		<span><?php echo esc_html( $rp['cycle_name'] ); ?></span>
		<?php if ( '' !== $rp['next_url'] ) : ?>
			<a href="<?php echo esc_url( $rp['next_url'] ); ?>" rel="nofollow" aria-label="<?php esc_attr_e( 'Next month', 'sitestaffr' ); ?>"><?php echo $rp_icon( 'next' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
		<?php else : ?>
			<a class="is-off" aria-hidden="true"><?php echo $rp_icon( 'next' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
		<?php endif; ?>
	</span>
	<button type="button" class="rp-btn" onclick="window.print()"><?php echo $rp_icon( 'print' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="lg"><?php esc_html_e( 'Print or save as PDF', 'sitestaffr' ); ?></span><span class="sm"><?php esc_html_e( 'PDF', 'sitestaffr' ); ?></span></button>
</div></div>

<div class="sheet">
	<header class="r-head">
		<div class="r-logo">
			<?php if ( '' !== $rp['logo_url'] ) : ?>
				<img src="<?php echo esc_url( $rp['logo_url'] ); ?>" alt="<?php echo esc_attr( $rp['business'] ); ?>">
			<?php else : ?>
				<span class="r-wordmark"><?php echo esc_html( $rp['business'] ); ?></span>
			<?php endif; ?>
		</div>
		<div class="r-period">
			<b><?php esc_html_e( 'Usage report', 'sitestaffr' ); ?></b>
			<?php echo esc_html( $rp['period'] ); ?>
			<?php if ( '' !== $rp['address'] ) : ?>
				<br><?php echo esc_html( $rp['address'] ); ?>
			<?php endif; ?>
		</div>
	</header>
	<h1 class="r-h1"><?php echo esc_html( $rp['heading'] ); ?></h1>

	<div class="r-tiles<?php echo $rp_sum['has_voice'] ? '' : ' is-two'; ?>">
		<div class="r-tile" data-report-metric="leads" data-value="<?php echo esc_attr( (int) $rp_stats['leads'] ); ?>"><b><?php echo esc_html( $rp_nf( $rp_stats['leads'] ) ); ?></b><div class="l"><?php echo esc_html( _n( 'lead', 'leads', (int) $rp_stats['leads'], 'sitestaffr' ) ); ?></div><?php if ( '' !== $rp_sum['compare']['leads'] ) : ?><div class="s"><?php echo wp_kses( $rp_sum['compare']['leads'], SiteStaffr_Usage_Summary::KSES ); ?></div><?php endif; ?></div>
		<div class="r-tile" data-report-metric="conversations" data-value="<?php echo esc_attr( (int) $rp_stats['conversations'] ); ?>"><b><?php echo esc_html( $rp_nf( $rp_stats['conversations'] ) ); ?></b><div class="l"><?php echo esc_html( _n( 'conversation', 'conversations', (int) $rp_stats['conversations'], 'sitestaffr' ) ); ?></div><?php if ( '' !== $rp_sum['compare']['conversations'] ) : ?><div class="s"><?php echo wp_kses( $rp_sum['compare']['conversations'], SiteStaffr_Usage_Summary::KSES ); ?></div><?php endif; ?></div>
		<?php if ( $rp_sum['has_voice'] ) : ?>
		<div class="r-tile" data-report-metric="minutes" data-value="<?php echo esc_attr( (int) $rp_stats['minutes_used'] ); ?>"><b><?php echo esc_html( $rp_nf( $rp_stats['minutes_used'] ) ); ?></b><div class="l"><?php esc_html_e( 'voice minutes', 'sitestaffr' ); ?></div><?php if ( '' !== $rp_sum['compare']['minutes'] ) : ?><div class="s"><?php echo esc_html( $rp_sum['compare']['minutes'] ); ?></div><?php endif; ?></div>
		<div class="r-tile"><b><?php echo esc_html( $rp_sum['avg'] ); ?></b><div class="l"><?php esc_html_e( 'avg voice conversation', 'sitestaffr' ); ?></div><?php if ( '' !== $rp_sum['compare']['avg'] ) : ?><div class="s"><?php echo esc_html( $rp_sum['compare']['avg'] ); ?></div><?php endif; ?></div>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $rp_sum['highlights'] ) ) : ?>
	<ul class="sitestaffr-ch-hl" aria-label="<?php esc_attr_e( 'Highlights', 'sitestaffr' ); ?>">
		<?php foreach ( $rp_sum['highlights'] as $rp_hl ) : ?>
			<li><?php echo $rp_icon( $rp_hl['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><b<?php echo '' !== $rp_hl['title'] ? ' title="' . esc_attr( $rp_hl['title'] ) . '"' : ''; ?>><?php echo esc_html( $rp_hl['value'] ); ?></b><span><?php echo esc_html( $rp_hl['label'] ); ?></span></div></li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>

	<div class="r-grid<?php echo $rp_sum['has_voice'] ? ' two' : ''; ?>">
		<section class="r-panel">
			<h2><?php esc_html_e( 'Conversations a day', 'sitestaffr' ); ?></h2>
			<?php
			// Alone on its row (no voice), the half-width paper chart would stretch to twice its
			// type size, so it is drawn wide as well and the sheet shows the one that fits.
			foreach ( $rp_sum['has_voice'] ? array( 'paper' ) : array( 'lg', 'paper' ) as $rp_variant ) {
				if ( ! $rp_sum['has_voice'] ) {
					echo '<div class="r-wide-' . ( 'lg' === $rp_variant ? 'lg' : 'sm' ) . '">';
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes.
				echo SiteStaffr_Usage_Charts::daily_bars(
					array(
						'values'   => array_column( $rp_sum['days'], 'conversations' ),
						'days'     => $rp_cycle,
						'x_labels' => SiteStaffr_Usage_Charts::axis( $rp_stats['window']['start_ts'], $rp_cycle, $rp_now_i, $rp_tz, $rp_variant, true ),
						/* translators: %s: the month, like "October 2026". */
						'aria'     => sprintf( __( 'Conversations each day, %s', 'sitestaffr' ), $rp['cycle_name'] ),
						'empty'    => __( 'No conversations yet.', 'sitestaffr' ),
					),
					$rp_variant
				);
				if ( ! $rp_sum['has_voice'] ) {
					echo '</div>';
				}
			}
			?>
		</section>
		<?php if ( $rp_sum['has_voice'] ) : ?>
		<section class="r-panel">
			<h2><?php esc_html_e( 'Voice minutes a day', 'sitestaffr' ); ?></h2>
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes.
			echo SiteStaffr_Usage_Charts::daily_line(
				array(
					'values'   => array_column( $rp_sum['days'], 'minutes' ),
					'days'     => $rp_cycle,
					'x_labels' => SiteStaffr_Usage_Charts::axis( $rp_stats['window']['start_ts'], $rp_cycle, $rp_now_i, $rp_tz, 'paper', false ),
					/* translators: %s: the month, like "October 2026". */
					'aria'     => sprintf( __( 'Voice minutes each day, %s', 'sitestaffr' ), $rp['cycle_name'] ),
					'empty'    => __( 'No voice minutes yet.', 'sitestaffr' ),
				),
				'paper'
			);
			?>
		</section>
		<?php endif; ?>
	</div>

	<div class="r-grid n<?php echo (int) $rp_three; ?>">
		<?php if ( $rp_voice > 0 ) : ?>
		<section class="r-panel">
			<h2><?php esc_html_e( 'Voice and text', 'sitestaffr' ); ?></h2>
			<div class="sitestaffr-ch-donut-row">
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes.
				echo SiteStaffr_Usage_Charts::donut(
					array(
						'part'       => $rp_voice,
						'whole'      => $rp_voice + $rp_text,
						'center'     => $rp_nf( $rp_voice + $rp_text ),
						'center_sub' => __( 'total', 'sitestaffr' ),
						/* translators: 1: voice conversations, 2: text conversations. */
						'aria'       => sprintf( __( '%1$s voice, %2$s text', 'sitestaffr' ), $rp_nf( $rp_voice ), $rp_nf( $rp_text ) ),
					)
				);
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo SiteStaffr_Usage_Charts::legend(
					array(
						array( 'value' => $rp_voice, 'label' => __( 'voice', 'sitestaffr' ), 'dot' => '' ),
						array( 'value' => $rp_text, 'label' => __( 'text', 'sitestaffr' ), 'dot' => 'lo' ),
					)
				);
				?>
			</div>
		</section>
		<?php endif; ?>
		<?php if ( null !== $rp_sum['after_hours'] ) : ?>
			<?php $rp_after = $rp_sum['after_hours']; ?>
		<section class="r-panel">
			<h2><?php esc_html_e( 'After hours', 'sitestaffr' ); ?></h2>
			<div class="sitestaffr-ch-donut-row">
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes.
				echo SiteStaffr_Usage_Charts::donut(
					array(
						'part'       => (int) $rp_after['after_hours'],
						'whole'      => (int) $rp_after['total'],
						'center'     => (int) $rp_after['after_hours_pct'] . '%',
						'center_sub' => __( 'of all', 'sitestaffr' ),
						/* translators: %s: a share, like "33%". */
						'aria'       => sprintf( __( '%s of conversations came after hours', 'sitestaffr' ), (int) $rp_after['after_hours_pct'] . '%' ),
					)
				);
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo SiteStaffr_Usage_Charts::legend(
					array(
						/* translators: %s: all conversations, like "126". */
						array( 'value' => (int) $rp_after['after_hours'], 'label' => sprintf( __( 'of %s', 'sitestaffr' ), $rp_nf( $rp_after['total'] ) ), 'dot' => '' ),
						array( 'value' => (int) $rp_after['after_hours_leads'], 'label' => __( 'leads', 'sitestaffr' ), 'dot' => 'no' ),
					)
				);
				?>
			</div>
		</section>
		<?php endif; ?>
		<section class="r-panel">
			<h2><?php esc_html_e( 'Leads by week', 'sitestaffr' ); ?></h2>
			<?php echo SiteStaffr_Usage_Charts::week_bars( $rp_sum['weeks'], 'paper', __( 'Leads by week', 'sitestaffr' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes. ?>
		</section>
	</div>

	<div class="grow"></div>
</div>

<div class="sheet">
	<?php // The page number is at the foot of every page (#643). ?>
	<div class="r-cont"><b><?php echo esc_html( $rp['heading'] ); ?></b></div>
	<?php // Top pages, then Week by week below it, then Where conversations started, each the full width (#605, #610). ?>
	<div class="r-grid">
		<?php if ( ! empty( $rp_sum['top_pages'] ) ) : ?>
		<section class="r-panel">
			<h2><?php esc_html_e( 'Top pages', 'sitestaffr' ); ?></h2>
			<?php // No links on paper: the short name shows and the full title is its tooltip on screen. ?>
			<?php echo SiteStaffr_Usage_Charts::pages_table( $rp_sum['top_pages'], __( 'Not recorded', 'sitestaffr' ), '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes. ?>
		</section>
		<?php endif; ?>
		<section class="r-panel">
			<h2><?php echo esc_html( isset( $rp_sum['weeks'][0]['by'] ) && 'month' === $rp_sum['weeks'][0]['by'] ? __( 'Month by month', 'sitestaffr' ) : __( 'Week by week', 'sitestaffr' ) ); ?></h2>
			<?php echo SiteStaffr_Usage_Charts::weeks_table( $rp_sum['weeks'], $rp_sum['has_voice'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes. ?>
		</section>
	</div>
	<?php // A table, like the two above it; the Usage page keeps its tiles (#643). ?>
	<?php $rp_sources = SiteStaffr_Usage_Charts::sources_table( $rp['sources'] ); ?>
	<?php if ( '' !== $rp_sources ) : ?>
	<section class="r-panel r-sources">
		<h2><?php esc_html_e( 'Where conversations started', 'sitestaffr' ); ?></h2>
		<?php echo $rp_sources; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes. ?>
	</section>
	<?php endif; ?>
	<div class="grow"></div>
	<footer class="r-foot">
		<span>
			<?php echo esc_html( $rp['created'] ); ?><br>
			<?php esc_html_e( 'Visitor names, numbers and emails are left off on purpose. They stay in SiteStaffr.', 'sitestaffr' ); ?>
		</span>
		<span class="by"><?php esc_html_e( 'Made with', 'sitestaffr' ); ?> <img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/logo-trim.png' ); ?>" alt="SiteStaffr"></span>
	</footer>
</div>
</body>
</html>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
