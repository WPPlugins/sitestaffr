<?php
/**
 * The leads page: the people waiting to hear back, one at a time (plugin #445, 2-rev3).
 *
 * Expects (from SiteStaffr_Leads_Page::render_people):
 *   $people, $focus, $focus_index, $others, $recap, $banner, $followed,
 *   $business_name, $page_url, $table_url, $wp_url, $app, $now
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_total = count( $people );
$sitestaffr_title = ( '' !== (string) $business_name ? $business_name . ' — ' : '' ) . __( 'Leads', 'sitestaffr' );
$sitestaffr_ver   = rawurlencode( SITESTAFFR_VERSION );

/**
 * One inline icon from the sprite below.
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<meta name="theme-color" content="#00838F">
	<meta name="mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( wp_strip_all_tags( (string) $business_name ) ); ?>">
	<title><?php echo esc_html( $sitestaffr_title ); ?></title>
	<link rel="manifest" href="<?php echo esc_url( $app['manifest'] ); ?>">
	<link rel="apple-touch-icon" href="<?php echo esc_url( $app['icon'] ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-fonts.css?ver=' . $sitestaffr_ver ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/css/sitestaffr-leads-page.css?ver=' . $sitestaffr_ver ); ?>">
</head>
<body class="sitestaffr-lp">
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></symbol>
	<symbol id="i-mail" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></symbol>
	<symbol id="i-mic" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1M12 18v4M8 22h8"/></symbol>
	<symbol id="i-chat" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></symbol>
	<symbol id="i-check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
	<symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
	<symbol id="i-cloud" viewBox="0 0 24 24"><path d="M17.5 19a4.5 4.5 0 1 0-1.3-8.8A6 6 0 0 0 4.6 12.4 3.5 3.5 0 0 0 6.5 19z"/></symbol>
</svg>

<main class="lp-app">
	<header class="lp-head">
		<span class="lp-mark" aria-hidden="true"><?php echo esc_html( function_exists( 'mb_substr' ) ? mb_substr( SiteStaffr_Leads_Page::initials( (string) $business_name ), 0, 1 ) : substr( SiteStaffr_Leads_Page::initials( (string) $business_name ), 0, 1 ) ); ?></span>
		<div>
			<b><?php echo esc_html( $business_name ); ?></b>
			<small><?php esc_html_e( "Your leads, from your website's AI agent", 'sitestaffr' ); ?></small>
		</div>
	</header>

	<div class="lp-col">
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
			$sitestaffr_voice  = $sitestaffr_row && ! in_array( (string) $sitestaffr_row->service_type, array( 'chat_widget', 'chat_button' ), true );
			$sitestaffr_name   = '' !== $focus['name'] ? $focus['name'] : __( 'Visitor', 'sitestaffr' );
			$sitestaffr_tel    = preg_replace( '/[^0-9+]/', '', (string) $focus['phone'] );
			$sitestaffr_email  = is_email( $focus['email'] ) ? $focus['email'] : '';
			$sitestaffr_conv   = class_exists( 'SiteStaffr_Magic_Link' ) ? SiteStaffr_Magic_Link::generate_transcript_url( (int) $focus['latest_id'] ) : '';
			?>
			<article class="lp-card lp-focus">
				<div class="lp-meta">
					<span class="lp-chan">
						<?php echo $sitestaffr_icon( $sitestaffr_voice ? 'mic' : 'chat', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
						<?php echo esc_html( $sitestaffr_voice ? __( 'Voice chat', 'sitestaffr' ) : __( 'Text chat', 'sitestaffr' ) ); ?>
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

				<div class="lp-recap">
					<p class="lp-label"><?php esc_html_e( 'What they asked', 'sitestaffr' ); ?></p>
					<p><?php echo esc_html( '' !== $recap['narrative'] ? $recap['narrative'] : __( 'No summary for this conversation.', 'sitestaffr' ) ); ?></p>
					<?php if ( '' !== $recap['followup'] ) : ?>
						<p class="lp-sugg"><b><?php esc_html_e( 'Suggested follow-up:', 'sitestaffr' ); ?></b> <?php echo esc_html( $recap['followup'] ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $sitestaffr_conv ) : ?>
						<a href="<?php echo esc_url( $sitestaffr_conv ); ?>"><?php esc_html_e( 'Read the full conversation', 'sitestaffr' ); ?></a>
					<?php endif; ?>
				</div>

				<form class="lp-done" method="post" action="<?php echo esc_url( $page_url ); ?>">
					<input type="hidden" name="sitestaffr_action" value="followed_up">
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

		<nav class="lp-more">
			<a href="<?php echo esc_url( $table_url ); ?>"><?php esc_html_e( 'Qualified leads', 'sitestaffr' ); ?></a>
			<span><a href="<?php echo esc_url( $wp_url ); ?>"><?php esc_html_e( 'All conversations', 'sitestaffr' ); ?></a><small><?php esc_html_e( 'in WordPress', 'sitestaffr' ); ?></small></span>
		</nav>

		<div class="lp-install" hidden>
			<p><?php esc_html_e( 'Open this faster next time.', 'sitestaffr' ); ?></p>
			<button type="button" class="lp-btn lp-ghost lp-small" data-install-phone><?php esc_html_e( 'Add to home screen', 'sitestaffr' ); ?></button>
			<button type="button" class="lp-btn lp-ghost lp-small" data-install-computer><?php esc_html_e( 'Install on this computer', 'sitestaffr' ); ?></button>
			<div class="lp-tip" hidden>
				<b><?php esc_html_e( 'Add to your home screen', 'sitestaffr' ); ?></b>
				<p><?php esc_html_e( 'Tap Share, then "Add to Home Screen".', 'sitestaffr' ); ?></p>
				<small><?php esc_html_e( 'Optional. Your new leads still arrive by email.', 'sitestaffr' ); ?></small>
			</div>
		</div>
	</div>

	<p class="lp-foot"><?php esc_html_e( 'Private to your team', 'sitestaffr' ); ?> · <img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/logo.png' ); ?>" alt="SiteStaffr"></p>
</main>
<script>window.sitestaffrLeadsApp = <?php echo wp_json_encode( array( 'sw' => $app['sw'], 'scope' => $app['scope'] ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
<script src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/js/sitestaffr-leads-page.js?ver=' . $sitestaffr_ver ); ?>" defer></script>
</body>
</html>
