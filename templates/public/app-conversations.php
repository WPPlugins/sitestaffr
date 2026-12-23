<?php
/**
 * The SiteStaffr App's All conversations (plugin #655; Leads round 1 of 2026-11-09): every
 * conversation by day, one card per day with a row each (number 1: the name or "Visitor", the
 * time, a mic for voice, one line of what they asked, Waiting or Followed up for someone who left
 * a way to reach them), a search by name or what people asked (number 5), and "See the week"
 * at the foot (number 2). A row opens the existing conversation page. Read only.
 *
 * No row carries a phone number or email: SiteStaffr_Leads_Page::conversation_days() and
 * search_conversations() take them out of the line, and the name is left out when it is one.
 *
 * Expects (from SiteStaffr_Leads_Page::render_all_conversations):
 *   $chrome, $args, $found (null without a search), $days, $older_url, $newer_url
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

include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-top.php';
?>
		<form class="lp-search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" role="search">
			<input type="hidden" name="sitestaffr_leads" value="1">
			<input type="hidden" name="token" value="<?php echo esc_attr( SiteStaffr_Leads::get_or_create_token() ); ?>">
			<?php if ( '' !== SiteStaffr_App::current_view() ) : ?>
				<input type="hidden" name="v" value="<?php echo esc_attr( SiteStaffr_App::current_view() ); ?>">
			<?php endif; ?>
			<input type="hidden" name="view" value="all">
			<?php echo $sitestaffr_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			<label class="screen-reader-text" for="lp-q"><?php esc_html_e( 'Search', 'sitestaffr' ); ?></label>
			<input id="lp-q" type="search" name="q" value="<?php echo esc_attr( $args['q'] ); ?>" maxlength="<?php echo esc_attr( (string) SiteStaffr_Leads_Everyone::MAX_QUERY ); ?>" placeholder="<?php esc_attr_e( 'Search names or what people asked', 'sitestaffr' ); ?>" autocomplete="off" enterkeyhint="search">
		</form>

		<?php if ( null !== $found ) : ?>
			<p class="lp-top lp-conv-found">
				<b>
					<?php
					/* translators: %d: how many conversations match the search. */
					echo esc_html( sprintf( _n( '%d conversation', '%d conversations', (int) $found['count'], 'sitestaffr' ), (int) $found['count'] ) );
					?>
				</b>
				<?php /* translators: %s: what the owner searched for. */ ?>
				<span><?php echo esc_html( sprintf( __( 'Matching "%s"', 'sitestaffr' ), $args['q'] ) ); ?></span>
			</p>
		<?php elseif ( '' !== $newer_url ) : ?>
			<div class="lp-older lp-newer"><a class="lp-btn lp-ghost lp-small" href="<?php echo esc_url( $newer_url ); ?>"><?php esc_html_e( 'Show newer', 'sitestaffr' ); ?></a></div>
		<?php endif; ?>

		<?php if ( empty( $days ) ) : ?>
			<article class="lp-card lp-empty lp-empty-sm">
				<p>
					<?php
					if ( null !== $found ) {
						esc_html_e( 'Nothing matches that search.', 'sitestaffr' );
					} else {
						esc_html_e( 'No conversations yet. When visitors talk with your agent, they show up here.', 'sitestaffr' );
					}
					?>
				</p>
			</article>
		<?php endif; ?>

		<?php foreach ( $days as $sitestaffr_day ) : ?>
			<h2 class="lp-day"><b><?php echo esc_html( $sitestaffr_day['day'] ); ?></b> · <?php echo esc_html( number_format_i18n( (int) $sitestaffr_day['count'] ) ); ?></h2>
			<div class="lp-card lp-convs">
				<?php foreach ( $sitestaffr_day['rows'] as $sitestaffr_row ) : ?>
					<?php // Opens inside the App, behind the pass: never a signed link that outlives it. ?>
					<a class="lp-conv" href="<?php echo esc_url( add_query_arg( 'lead', (int) $sitestaffr_row['id'], $chrome['all_url'] ) ); ?>">
						<b class="<?php echo esc_attr( $sitestaffr_row['named'] ? 'is-name' : 'is-visitor' ); ?>"><?php echo esc_html( $sitestaffr_row['who'] ); ?></b>
						<time>
							<?php if ( 'voice' === $sitestaffr_row['channel'] ) : ?>
								<span class="lp-conv-voice"><?php echo $sitestaffr_icon( 'mic' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Voice', 'sitestaffr' ); ?> · </span>
							<?php endif; ?>
							<?php echo esc_html( $sitestaffr_row['when'] ); ?>
						</time>
						<?php if ( '' !== $sitestaffr_row['line'] ) : ?>
							<span class="lp-conv-line"><?php echo SiteStaffr_Leads_Page::highlight( $sitestaffr_row['line'], $args['q'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- highlight() escapes every part. ?></span>
						<?php endif; ?>
						<?php if ( 'waiting' === $sitestaffr_row['status'] ) : ?>
							<span class="lp-conv-tags"><span class="lp-chip is-wait"><?php echo $sitestaffr_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Waiting', 'sitestaffr' ); ?></span></span>
						<?php elseif ( 'followed' === $sitestaffr_row['status'] ) : ?>
							<span class="lp-conv-tags"><span class="lp-chip is-done"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Followed up', 'sitestaffr' ); ?></span></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>

		<?php if ( null !== $found && $found['capped'] ) : ?>
			<p class="lp-older lp-cap">
				<?php
				/* translators: %d: most matches one search shows. */
				echo esc_html( sprintf( __( 'Showing the newest %d. Add a word to find older ones.', 'sitestaffr' ), SiteStaffr_Leads_Page::SEARCH_MAX ) );
				?>
			</p>
		<?php elseif ( null !== $found && $found['limited'] ) : ?>
			<p class="lp-older lp-cap">
				<?php
				/* translators: %s: how many conversations one search reads at most, e.g. "1,500". */
				echo esc_html( sprintf( __( 'Searched your newest %s conversations.', 'sitestaffr' ), number_format_i18n( SiteStaffr_Leads_Page::SEARCH_SCAN * SiteStaffr_Leads_Page::SEARCH_BATCHES ) ) );
				?>
			</p>
		<?php endif; ?>

		<?php if ( '' !== $older_url ) : ?>
			<div class="lp-older"><a class="lp-btn lp-ghost lp-small" href="<?php echo esc_url( $older_url ); ?>"><?php esc_html_e( 'Show older', 'sitestaffr' ); ?></a></div>
		<?php endif; ?>

		<?php if ( null === $found ) : ?>
			<p class="lp-wk-more"><a href="<?php echo esc_url( $chrome['week_url'] ); ?>"><?php esc_html_e( 'See the week', 'sitestaffr' ); ?></a></p>
		<?php endif; ?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-bottom.php'; ?>
