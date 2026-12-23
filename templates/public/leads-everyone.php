<?php
/**
 * The leads app's Everyone tab (plugin #580, round 1 number 3): everyone who left a phone
 * or email, by day, with search, the Waiting / Followed up filters, the CSV and Print.
 * Tapping a person opens their conversation.
 *
 * Expects (from SiteStaffr_Leads_Page::render_everyone):
 *   $chrome, $args, $counts, $listing, $days, $filter_urls, $older_url, $csv_url, $now, $paper
 *
 * Print (#643) draws the list in the letterhead every owner PDF shares, with each person's
 * phone and email, which the screen leaves to their conversation.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One inline icon from the sprite in leads-app-top.php.
 *
 * @param string $name Symbol id without the `i-` prefix.
 * @return string
 */
$sitestaffr_icon = static function ( $name ) {
	return '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};

// The first person each "Show older" step added, so the link lands on them, not the top.
$sitestaffr_n = 0;

$sitestaffr_filters = array(
	'all'      => __( 'All', 'sitestaffr' ),
	'waiting'  => __( 'Waiting', 'sitestaffr' ),
	'followed' => __( 'Followed up', 'sitestaffr' ),
);

// The foot of every printed page: the business's name and "Page N of M" (#643).
$sitestaffr_page_css = SiteStaffr_Paper::page_css( SiteStaffr_Paper::foot_line( $chrome['business_name'], __( 'Leads', 'sitestaffr' ) ) );

include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-top.php';
?>
		<?php // Paper only (#643): the letterhead every owner PDF shares, and what this list shows. ?>
		<header class="r-head r-paper-only">
			<div class="r-logo">
				<?php if ( '' !== $paper['logo'] ) : ?>
					<img src="<?php echo esc_url( $paper['logo'] ); ?>" alt="<?php echo esc_attr( $chrome['business_name'] ); ?>">
				<?php else : ?>
					<span class="r-wordmark"><?php echo esc_html( $chrome['business_name'] ); ?></span>
				<?php endif; ?>
			</div>
			<div class="r-period">
				<b><?php esc_html_e( 'Leads', 'sitestaffr' ); ?></b>
				<?php /* translators: %d: how many people the list holds. */ ?>
				<?php echo esc_html( sprintf( _n( '%d person', '%d people', (int) $counts[ $args['filter'] ], 'sitestaffr' ), (int) $counts[ $args['filter'] ] ) ); ?><br>
				<?php echo esc_html( $paper['address'] ); ?>
			</div>
		</header>
		<h1 class="r-h1 r-paper-only"><?php esc_html_e( 'Everyone who left a phone or email', 'sitestaffr' ); ?></h1>
		<?php if ( 'all' !== $args['filter'] || '' !== $args['q'] ) : ?>
			<p class="r-sub r-paper-only">
				<?php if ( 'all' !== $args['filter'] ) : ?>
					<span><?php echo esc_html( $sitestaffr_filters[ $args['filter'] ] ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $args['q'] ) : ?>
					<?php /* translators: %s: what the owner searched for. */ ?>
					<span><?php echo esc_html( sprintf( __( 'Matching "%s"', 'sitestaffr' ), $args['q'] ) ); ?></span>
				<?php endif; ?>
			</p>
		<?php endif; ?>
		<form class="lp-search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" role="search">
			<input type="hidden" name="sitestaffr_leads" value="1">
			<input type="hidden" name="token" value="<?php echo esc_attr( SiteStaffr_Leads::get_or_create_token() ); ?>">
			<?php if ( '' !== SiteStaffr_App::current_view() ) : ?>
				<input type="hidden" name="v" value="<?php echo esc_attr( SiteStaffr_App::current_view() ); ?>">
			<?php endif; ?>
			<input type="hidden" name="view" value="everyone">
			<?php if ( 'all' !== $args['filter'] ) : ?>
				<input type="hidden" name="filter" value="<?php echo esc_attr( $args['filter'] ); ?>">
			<?php endif; ?>
			<?php echo $sitestaffr_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			<label class="screen-reader-text" for="lp-q"><?php esc_html_e( 'Search', 'sitestaffr' ); ?></label>
			<input id="lp-q" type="search" name="q" value="<?php echo esc_attr( $args['q'] ); ?>" maxlength="<?php echo esc_attr( (string) SiteStaffr_Leads_Everyone::MAX_QUERY ); ?>" placeholder="<?php esc_attr_e( 'Search names, phone or email', 'sitestaffr' ); ?>" autocomplete="off" enterkeyhint="search">
		</form>

		<nav class="lp-filters" aria-label="<?php esc_attr_e( 'Show', 'sitestaffr' ); ?>">
			<?php foreach ( $sitestaffr_filters as $sitestaffr_key => $sitestaffr_label ) : ?>
				<?php $sitestaffr_on = $sitestaffr_key === $args['filter']; ?>
				<a class="lp-filter<?php echo $sitestaffr_on ? ' is-on' : ''; ?>" href="<?php echo esc_url( $filter_urls[ $sitestaffr_key ] ); ?>"<?php echo $sitestaffr_on ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $sitestaffr_label . ' ' . (int) $counts[ $sitestaffr_key ] ); ?></a>
			<?php endforeach; ?>
		</nav>

		<?php if ( empty( $days ) ) : ?>
			<article class="lp-card lp-empty lp-empty-sm">
				<p>
					<?php
					if ( '' !== $args['q'] ) {
						esc_html_e( 'Nobody matches that search.', 'sitestaffr' );
					} elseif ( 'all' !== $args['filter'] ) {
						esc_html_e( 'Nobody here yet.', 'sitestaffr' );
					} else {
						esc_html_e( 'Nobody has left a phone or email yet. When someone does, they show up here.', 'sitestaffr' );
					}
					?>
				</p>
			</article>
		<?php endif; ?>

		<?php foreach ( $days as $sitestaffr_day => $sitestaffr_rows ) : ?>
			<h2 class="lp-day"><?php echo esc_html( $sitestaffr_day ); ?></h2>
			<div class="lp-people">
				<?php foreach ( $sitestaffr_rows as $sitestaffr_row ) : ?>
					<?php
					$sitestaffr_who = trim( (string) $sitestaffr_row->lead_name );
					foreach ( array( $sitestaffr_row->lead_email, $sitestaffr_row->lead_phone ) as $sitestaffr_alt ) {
						if ( '' === $sitestaffr_who ) {
							$sitestaffr_who = trim( (string) $sitestaffr_alt );
						}
					}
					$sitestaffr_who  = '' !== $sitestaffr_who ? $sitestaffr_who : __( 'Visitor', 'sitestaffr' );
					$sitestaffr_what = trim( (string) $sitestaffr_row->lead_interest );
					$sitestaffr_conv = SiteStaffr_App::conversation_url( (int) $sitestaffr_row->id );
					$sitestaffr_tag  = '' !== $sitestaffr_conv ? 'a' : 'div';
					$sitestaffr_step = ( $sitestaffr_n > 0 && 0 === $sitestaffr_n % SiteStaffr_Leads_Everyone::PER_PAGE ) ? 'lp-step-' . ( $sitestaffr_n / SiteStaffr_Leads_Everyone::PER_PAGE + 1 ) : '';
					++$sitestaffr_n;
					?>
					<<?php echo esc_html( $sitestaffr_tag ); ?> class="lp-card lp-person"<?php echo '' !== $sitestaffr_step ? ' id="' . esc_attr( $sitestaffr_step ) . '"' : ''; ?><?php echo '' !== $sitestaffr_conv ? ' href="' . esc_url( $sitestaffr_conv ) . '"' : ''; ?>>
						<b><?php echo esc_html( $sitestaffr_who ); ?></b>
						<time><?php echo esc_html( SiteStaffr_Leads_Everyone::time_of_day( SiteStaffr_Leads_Everyone::row_ts( $sitestaffr_row ) ) ); ?></time>
						<?php if ( '' !== $sitestaffr_what ) : ?>
							<span class="lp-what"><?php echo esc_html( $sitestaffr_what ); ?></span>
						<?php endif; ?>
						<?php
						// Paper only: a printed list is for calling people back, and a page has no conversation to tap into.
						$sitestaffr_reach = array_filter( array( trim( (string) $sitestaffr_row->lead_phone ), trim( (string) $sitestaffr_row->lead_email ) ), 'strlen' );
						?>
						<?php if ( ! empty( $sitestaffr_reach ) ) : ?>
							<span class="lp-reach r-paper-only">
								<?php foreach ( $sitestaffr_reach as $sitestaffr_way ) : ?>
									<span><?php echo esc_html( $sitestaffr_way ); ?></span>
								<?php endforeach; ?>
							</span>
						<?php endif; ?>
						<span class="lp-chips">
							<?php if ( SiteStaffr_Leads_Everyone::is_followed( $sitestaffr_row ) ) : ?>
								<span class="lp-chip is-done"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Followed up', 'sitestaffr' ); ?></span>
							<?php else : ?>
								<span class="lp-chip is-wait"><?php echo $sitestaffr_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Waiting', 'sitestaffr' ); ?></span>
							<?php endif; ?>
							<?php if ( 'synced' === (string) $sitestaffr_row->salesforce_sync ) : ?>
								<span class="lp-chip is-sf"><?php echo $sitestaffr_icon( 'cloud' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'In Salesforce', 'sitestaffr' ); ?></span>
							<?php endif; ?>
						</span>
					</<?php echo esc_html( $sitestaffr_tag ); ?>>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>

		<?php if ( '' !== $older_url ) : ?>
			<div class="lp-older"><a class="lp-btn lp-ghost lp-small" href="<?php echo esc_url( $older_url ); ?>"><?php esc_html_e( 'Show older', 'sitestaffr' ); ?></a></div>
		<?php elseif ( $listing['has_older'] ) : ?>
			<p class="lp-older lp-cap">
				<?php
				/* translators: %d: most people the list shows. */
				echo esc_html( sprintf( __( 'Showing the newest %d. Search, or download the CSV, to find older ones.', 'sitestaffr' ), SiteStaffr_Leads_Everyone::MAX_PAGES * SiteStaffr_Leads_Everyone::PER_PAGE ) );
				?>
			</p>
		<?php endif; ?>

		<?php if ( ! empty( $days ) ) : ?>
			<nav class="lp-more">
				<a href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Download CSV', 'sitestaffr' ); ?></a>
				<button type="button" class="lp-link" data-print><?php esc_html_e( 'Print', 'sitestaffr' ); ?></button>
			</nav>
		<?php endif; ?>

		<footer class="r-foot r-paper-only">
			<span><?php echo esc_html( $paper['printed'] ); ?> <?php esc_html_e( 'This list includes visitors\' phone numbers and emails. Keep it within your team.', 'sitestaffr' ); ?></span>
			<span class="by"><?php esc_html_e( 'Made with', 'sitestaffr' ); ?> <img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/logo-trim.png' ); ?>" alt="SiteStaffr"></span>
		</footer>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-bottom.php'; ?>
