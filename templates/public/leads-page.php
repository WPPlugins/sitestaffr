<?php
/**
 * The leads page: the people waiting to hear back, one at a time (plugin #445, 2-rev3).
 *
 * Expects (from SiteStaffr_Leads_Page::render_people):
 *   $people, $focus, $focus_index, $others, $recap, $banner, $followed,
 *   $chrome, $page_url, $now
 *
 * The head, header, tabs and footer are the shared leads-app-top.php and
 * leads-app-bottom.php (plugin #580).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_total = count( $people );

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

/**
 * The "Interest · when" line under a name.
 *
 * @param string $interest What they asked about.
 * @param string $when     Time text.
 * @return string
 */
$sitestaffr_subline = static function ( $interest, $when ) {
	$interest = trim( (string) $interest );
	return esc_html( '' !== $interest ? $interest . ' · ' . $when : $when );
};

include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-top.php';
?>
		<?php if ( $banner ) : ?>
			<div class="lp-banner" role="status">
				<?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<p>
					<?php if ( $banner['already'] ) : ?>
						<?php
						/* translators: 1: person's name, 2: when, e.g. "today at 3:40 PM". */
						echo wp_kses( sprintf( __( '<b>%1$s was already followed up</b> %2$s.', 'sitestaffr' ), esc_html( $banner['name'] ), esc_html( $banner['when'] ) ), array( 'b' => array() ) );
						?>
					<?php else : ?>
						<?php
						/* translators: %s: person's name. */
						echo wp_kses( sprintf( __( '<b>%s is marked followed up.</b>', 'sitestaffr' ), esc_html( $banner['name'] ) ), array( 'b' => array() ) );
						?>
					<?php endif; ?>
					<?php if ( $focus ) : ?>
						<?php esc_html_e( "Here's the next person waiting.", 'sitestaffr' ); ?>
					<?php endif; ?>
				</p>
				<form method="post" action="<?php echo esc_url( $page_url ); ?>">
					<input type="hidden" name="sitestaffr_action" value="undo_followed_up">
					<?php echo SiteStaffr_App::csrf_field( 'undo_followed_up' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
					<input type="hidden" name="ids" value="<?php echo esc_attr( implode( ',', array_map( 'intval', $banner['ids'] ) ) ); ?>">
					<button type="submit" class="lp-undo"><?php esc_html_e( 'Undo', 'sitestaffr' ); ?></button>
				</form>
			</div>
		<?php endif; ?>

		<div class="lp-top">
			<b>
				<?php
				echo esc_html(
					0 === $sitestaffr_total
						? __( 'Nobody is waiting', 'sitestaffr' )
						/* translators: %d: number of people waiting. */
						: sprintf( _n( '%d person is waiting', '%d people are waiting', $sitestaffr_total, 'sitestaffr' ), $sitestaffr_total )
				);
				?>
			</b>
			<span class="lp-updated" data-loaded="<?php echo esc_attr( (string) (int) $now ); ?>"><?php esc_html_e( 'Updated just now', 'sitestaffr' ); ?></span>
		</div>

		<?php if ( $focus ) : ?>
			<?php
			$sitestaffr_row    = $focus['latest'];
			$sitestaffr_type   = $sitestaffr_row ? (string) $sitestaffr_row->service_type : '';
			$sitestaffr_name   = '' !== $focus['name'] ? $focus['name'] : __( 'Visitor', 'sitestaffr' );
			$sitestaffr_tel    = preg_replace( '/[^0-9+]/', '', (string) $focus['phone'] );
			$sitestaffr_email  = SiteStaffr_Leads::mailto_email( $focus['email'] );
			$sitestaffr_conv   = SiteStaffr_App::conversation_url( (int) $focus['latest_id'] );
			?>
			<article class="lp-card lp-focus">
				<div class="lp-meta">
					<span class="lp-chan">
						<?php echo $sitestaffr_icon( SiteStaffr_Call_Manager::how_icon( $sitestaffr_type ), 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
						<?php echo esc_html( SiteStaffr_Call_Manager::how_label( $sitestaffr_type ) ); ?>
						<?php echo SiteStaffr_Form_Submissions::unverified_chip( $sitestaffr_row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the chip escapes every string it writes. ?>
					</span>
					<span><?php echo esc_html( SiteStaffr_Leads_Page::format_when( (int) $focus['latest_ts'], $now ) ); ?></span>
					<span>
						<?php
						/* translators: %s: how long, e.g. "3 h". */
						echo esc_html( sprintf( __( '· waiting %s', 'sitestaffr' ), SiteStaffr_Leads_Page::format_age( (int) $focus['latest_ts'], $now ) ) );
						?>
					</span>
					<?php if ( $sitestaffr_row && 'synced' === (string) $sitestaffr_row->salesforce_sync ) : ?>
						<span class="lp-sf"><?php echo $sitestaffr_icon( 'cloud', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'In Salesforce', 'sitestaffr' ); ?></span>
					<?php endif; ?>
				</div>

				<h1 class="lp-name"><?php echo esc_html( $sitestaffr_name ); ?></h1>

				<?php if ( '' !== $sitestaffr_tel || '' !== $sitestaffr_email ) : ?>
					<div class="lp-contact">
						<?php if ( '' !== $sitestaffr_tel ) : ?>
							<a class="lp-btn" href="<?php echo esc_url( 'tel:' . $sitestaffr_tel, array( 'tel' ) ); ?>"><?php echo $sitestaffr_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php echo esc_html( $focus['phone'] ); ?></a>
						<?php endif; ?>
						<?php if ( '' !== $sitestaffr_email ) : ?>
							<a class="lp-btn <?php echo '' !== $sitestaffr_tel ? 'lp-ghost' : ''; ?>" href="<?php echo esc_url( 'mailto:' . $sitestaffr_email, array( 'mailto' ) ); ?>"><?php echo $sitestaffr_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span class="lp-ellipsis"><?php echo esc_html( $sitestaffr_email ); ?></span></a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php foreach ( SiteStaffr_Contact_Details::declined_lines( $sitestaffr_row ? $sitestaffr_row->declined_fields : '', $focus['phone'], $focus['email'] ) as $sitestaffr_declined ) : ?>
					<p class="lp-declined"><?php echo esc_html( $sitestaffr_declined ); ?></p>
				<?php endforeach; ?>

				<div class="lp-recap">
					<p class="lp-label"><?php esc_html_e( 'What they asked', 'sitestaffr' ); ?></p>
					<p><?php echo esc_html( '' !== $recap['narrative'] ? $recap['narrative'] : __( 'No summary for this conversation.', 'sitestaffr' ) ); ?></p>
					<?php
					$sitestaffr_answers = SiteStaffr_Leads_Page::form_answers( $sitestaffr_row );
					include SITESTAFFR_PLUGIN_DIR . 'templates/public/form-answers.php';
					?>
					<?php if ( '' !== $recap['followup'] ) : ?>
						<p class="lp-sugg"><b><?php esc_html_e( 'Suggested follow-up:', 'sitestaffr' ); ?></b> <?php echo esc_html( $recap['followup'] ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $sitestaffr_conv ) : ?>
						<a href="<?php echo esc_url( $sitestaffr_conv ); ?>"><?php esc_html_e( 'Read the full conversation', 'sitestaffr' ); ?></a>
					<?php endif; ?>
				</div>

				<form class="lp-done" method="post" action="<?php echo esc_url( $page_url ); ?>">
					<input type="hidden" name="sitestaffr_action" value="followed_up">
					<?php echo SiteStaffr_App::csrf_field( 'followed_up' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
					<input type="hidden" name="lead" value="<?php echo esc_attr( (string) (int) $focus['latest_id'] ); ?>">
					<button type="submit" class="lp-btn lp-wide"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Mark followed up', 'sitestaffr' ); ?></button>
				</form>
			</article>

			<?php if ( ! empty( $others ) ) : ?>
				<section class="lp-next">
					<h2><?php esc_html_e( 'Also waiting', 'sitestaffr' ); ?></h2>
					<div class="lp-card">
						<?php foreach ( $others as $sitestaffr_person ) : ?>
							<a class="lp-row" href="<?php echo esc_url( add_query_arg( 'lead', (int) $sitestaffr_person['latest_id'], $page_url ) ); ?>">
								<span class="lp-av" aria-hidden="true"><?php echo esc_html( SiteStaffr_Leads_Page::initials( '' !== $sitestaffr_person['name'] ? $sitestaffr_person['name'] : '?' ) ); ?></span>
								<span class="lp-row-text">
									<b><?php echo esc_html( '' !== $sitestaffr_person['name'] ? $sitestaffr_person['name'] : __( 'Visitor', 'sitestaffr' ) ); ?></b>
									<small>
										<?php
										/* translators: %s: how long ago, e.g. "3 h". */
										$sitestaffr_ago = sprintf( __( '%s ago', 'sitestaffr' ), SiteStaffr_Leads_Page::format_age( (int) $sitestaffr_person['latest_ts'], $now ) );
										echo $sitestaffr_subline( $sitestaffr_person['latest'] ? $sitestaffr_person['latest']->lead_interest : '', $sitestaffr_ago ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
										?>
									</small>
								</span>
								<?php if ( $sitestaffr_person['latest'] && 'synced' === (string) $sitestaffr_person['latest']->salesforce_sync ) : ?>
									<span class="lp-sf"><?php echo $sitestaffr_icon( 'cloud', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'In Salesforce', 'sitestaffr' ); ?></span>
								<?php endif; ?>
								<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
							</a>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

		<?php else : ?>
			<article class="lp-card lp-empty">
				<span class="lp-big"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
				<h1><?php esc_html_e( "You're all caught up", 'sitestaffr' ); ?></h1>
				<p><?php esc_html_e( "Everyone who left a phone or email has heard from you. You'll get an email when someone new is waiting.", 'sitestaffr' ); ?></p>
			</article>

			<?php if ( ! empty( $followed ) ) : ?>
				<section class="lp-next">
					<h2><?php esc_html_e( 'Followed up this week', 'sitestaffr' ); ?></h2>
					<div class="lp-card">
						<?php foreach ( $followed as $sitestaffr_person ) : ?>
							<div class="lp-row">
								<span class="lp-av" aria-hidden="true"><?php echo esc_html( SiteStaffr_Leads_Page::initials( '' !== $sitestaffr_person['name'] ? $sitestaffr_person['name'] : '?' ) ); ?></span>
								<span class="lp-row-text">
									<b><?php echo esc_html( '' !== $sitestaffr_person['name'] ? $sitestaffr_person['name'] : __( 'Visitor', 'sitestaffr' ) ); ?></b>
									<small>
										<?php
										/* translators: %s: when, e.g. "today at 3:40 PM". */
										$sitestaffr_when = sprintf( __( 'Followed up %s', 'sitestaffr' ), SiteStaffr_Leads_Page::when_phrase( (int) $sitestaffr_person['latest']->ts, $now ) );
										echo $sitestaffr_subline( $sitestaffr_person['latest']->lead_interest, $sitestaffr_when ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
										?>
									</small>
								</span>
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>
		<?php endif; ?>

		<?php // The install row lives at the end of Account only (plugin #657); none on Leads. ?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-bottom.php'; ?>
