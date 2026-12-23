<?php
/**
 * The SiteStaffr App's Home tab (plugin #654; Home round 1, number 1 with 4 and 5): whether the
 * agent is answering, the next person to reach, the last seven days, and what needs the owner.
 * Read only: every row opens a tab, so Home never asks for a code.
 *
 * Expects (from SiteStaffr_Leads_Page::render_home): $home (home_data()), $chrome, $now.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One inline icon from the sprite in leads-app-top.php.
 *
 * @param string $name  Symbol id without the `i-` prefix.
 * @param string $class Extra class.
 * @return string
 */
$sitestaffr_icon = static function ( $name, $class = '' ) {
	return '<svg class="lp-i ' . esc_attr( $class ) . '" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};

$sitestaffr_status = $home['status'];
$sitestaffr_next   = $home['next'];
$sitestaffr_week   = $home['week'];
$sitestaffr_money  = array(
	'card'    => __( 'Update your card', 'sitestaffr' ),
	'plan'    => __( 'Choose a plan', 'sitestaffr' ),
	'minutes' => __( 'Add voice minutes', 'sitestaffr' ),
);

$sitestaffr_stats = array(
	array( $sitestaffr_week['conversations'], _n( 'conversation', 'conversations', $sitestaffr_week['conversations'], 'sitestaffr' ) ),
	array( $sitestaffr_week['leads'], _n( 'lead', 'leads', $sitestaffr_week['leads'], 'sitestaffr' ) ),
);
// As on the This week tab: "while closed" needs opening hours.
if ( null !== $sitestaffr_week['while_closed'] ) {
	$sitestaffr_stats[] = array( $sitestaffr_week['while_closed'], __( 'while closed', 'sitestaffr' ) );
}

// What needs the owner: each row opens the Agent tab.
$sitestaffr_rows = array();
if ( $home['missed_questions'] > 0 ) {
	$sitestaffr_rows[] = array(
		$home['missed_questions'],
		_n( "Question your agent couldn't answer", "Questions your agent couldn't answer", $home['missed_questions'], 'sitestaffr' ),
		$home['top_question'],
	);
}
if ( $home['posts_to_review'] > 0 ) {
	$sitestaffr_rows[] = array(
		$home['posts_to_review'],
		_n( 'Blog post to review', 'Blog posts to review', $home['posts_to_review'], 'sitestaffr' ),
		$home['post_title'],
	);
}

include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-top.php';
?>
		<?php if ( 'ok' === $sitestaffr_status['tone'] ) : ?>
			<div class="lp-wk-status">
				<span class="lp-wk-pill"><span class="lp-wk-dot" aria-hidden="true"></span><?php echo esc_html( $sitestaffr_status['label'] ); ?></span>
				<?php if ( '' !== $sitestaffr_status['detail'] ) : ?>
					<span><?php echo esc_html( $sitestaffr_status['detail'] ); ?></span>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<?php // A problem comes first, with its reason (round 1, number 5; round 2: the billing reason may show). ?>
			<div class="ah-alert" role="status">
				<span class="lp-wk-pill is-warn"><span class="lp-wk-dot" aria-hidden="true"></span><?php echo esc_html( $sitestaffr_status['label'] ); ?></span>
				<p>
					<?php if ( '' !== $sitestaffr_status['detail'] ) : ?>
						<b><?php echo esc_html( rtrim( $sitestaffr_status['detail'], '.' ) . '.' ); ?></b>
					<?php endif; ?>
					<?php echo esc_html( '' !== $sitestaffr_status['title'] ? rtrim( $sitestaffr_status['title'], '.' ) . '.' : '' ); ?>
				</p>
				<?php if ( isset( $sitestaffr_money[ $sitestaffr_status['money'] ] ) ) : ?>
					<a class="lp-btn lp-small" href="<?php echo esc_url( SiteStaffr_Leads_Page::MANAGE_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $sitestaffr_money[ $sitestaffr_status['money'] ] ); ?></a>
					<small><?php esc_html_e( 'Opens your account page on sitestaffr.com', 'sitestaffr' ); ?></small>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<p class="ah-k">
			<span>
				<?php
				echo esc_html(
					$home['waiting'] > 0
						/* translators: %d: number of people waiting. */
						? sprintf( _n( 'Next up · %d waiting', 'Next up · %d waiting', $home['waiting'], 'sitestaffr' ), $home['waiting'] )
						: __( 'Next up', 'sitestaffr' )
				);
				?>
			</span>
			<?php if ( $home['waiting'] > 0 ) : ?>
				<a href="<?php echo esc_url( $chrome['page_url'] ); ?>"><?php esc_html_e( 'See all', 'sitestaffr' ); ?></a>
			<?php endif; ?>
		</p>
		<?php if ( $sitestaffr_next ) : ?>
			<?php
			$sitestaffr_tel   = preg_replace( '/[^0-9+]/', '', $sitestaffr_next['phone'] );
			$sitestaffr_email = SiteStaffr_Leads::mailto_email( $sitestaffr_next['email'] );
			?>
			<article class="lp-card ah-next">
				<div class="lp-meta">
					<span class="lp-chan">
						<?php echo $sitestaffr_icon( SiteStaffr_Call_Manager::how_icon( $sitestaffr_next['how'] ), 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
						<?php echo esc_html( SiteStaffr_Call_Manager::how_label( $sitestaffr_next['how'] ) ); ?>
					</span>
					<span>
						<?php
						/* translators: %s: how long, e.g. "3 h". */
						echo esc_html( sprintf( __( '· waiting %s', 'sitestaffr' ), SiteStaffr_Leads_Page::format_age( $sitestaffr_next['ts'], $now ) ) );
						?>
					</span>
				</div>
				<h1 class="lp-name"><?php echo esc_html( '' !== $sitestaffr_next['name'] ? $sitestaffr_next['name'] : __( 'Visitor', 'sitestaffr' ) ); ?></h1>
				<?php if ( '' !== $sitestaffr_next['line'] ) : ?>
					<p class="ah-line"><?php echo esc_html( $sitestaffr_next['line'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $sitestaffr_tel ) : ?>
					<div class="lp-contact"><a class="lp-btn" href="<?php echo esc_url( 'tel:' . $sitestaffr_tel, array( 'tel' ) ); ?>"><?php echo $sitestaffr_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php echo esc_html( $sitestaffr_next['phone'] ); ?></a></div>
				<?php elseif ( '' !== $sitestaffr_email ) : ?>
					<div class="lp-contact"><a class="lp-btn" href="<?php echo esc_url( 'mailto:' . $sitestaffr_email, array( 'mailto' ) ); ?>"><?php echo $sitestaffr_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span class="lp-ellipsis"><?php echo esc_html( $sitestaffr_email ); ?></span></a></div>
				<?php endif; ?>
				<a class="ah-go" href="<?php echo esc_url( add_query_arg( 'lead', (int) $sitestaffr_next['id'], $chrome['page_url'] ) ); ?>"><?php esc_html_e( 'Open conversation', 'sitestaffr' ); ?></a>
			</article>
		<?php else : ?>
			<div class="lp-card ah-next ah-clear">
				<?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<p><b><?php esc_html_e( "You're all caught up.", 'sitestaffr' ); ?></b> <?php esc_html_e( 'Nobody is waiting to hear back.', 'sitestaffr' ); ?></p>
			</div>
		<?php endif; ?>

		<p class="ah-k">
			<span>
				<?php
				/* translators: %s: the first of the seven days, e.g. "Oct 27". */
				echo esc_html( sprintf( __( 'Last 7 days · %s to today', 'sitestaffr' ), wp_date( 'M j', $home['since'] ) ) );
				?>
			</span>
			<a href="<?php echo esc_url( $chrome['week_url'] ); ?>"><?php esc_html_e( 'See the week', 'sitestaffr' ); ?></a>
		</p>
		<a class="lp-wk-stats ah-stats" href="<?php echo esc_url( $chrome['week_url'] ); ?>">
			<?php foreach ( $sitestaffr_stats as $sitestaffr_stat ) : ?>
				<span class="lp-card lp-wk-stat"><b><?php echo esc_html( number_format_i18n( (int) $sitestaffr_stat[0] ) ); ?></b><span><?php echo esc_html( $sitestaffr_stat[1] ); ?></span></span>
			<?php endforeach; ?>
		</a>

		<?php if ( $sitestaffr_rows ) : ?>
			<p class="ah-k"><span><?php esc_html_e( 'Needs you', 'sitestaffr' ); ?></span></p>
			<div class="lp-card ah-rows">
				<?php foreach ( $sitestaffr_rows as $sitestaffr_row ) : ?>
					<a class="lp-row" href="<?php echo esc_url( $chrome['agent_url'] ); ?>">
						<span class="lp-av" aria-hidden="true"><?php echo esc_html( number_format_i18n( (int) $sitestaffr_row[0] ) ); ?></span>
						<span class="lp-row-text">
							<b><?php echo esc_html( $sitestaffr_row[1] ); ?></b>
							<?php if ( '' !== $sitestaffr_row[2] ) : ?>
								<small><?php echo esc_html( $sitestaffr_row[2] ); ?></small>
							<?php endif; ?>
						</span>
						<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-bottom.php'; ?>
