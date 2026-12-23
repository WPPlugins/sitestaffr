<?php
/**
 * The SiteStaffr App's Account tab (plugin #657; Account round 1, number 9 with 6 and 10): the plan
 * in one wording per state, then Signing in, whose two rows open their own screens (Phones and
 * computers, Who can sign in), and the install row at the very end. Every money button opens the
 * account page on sitestaffr.com; the App never takes a payment itself.
 *
 * Remove, "Stop on this phone" and Remove every phone and computer post remove_device, end_grant and
 * remove_all_devices through the App's action gate (SiteStaffr_App::dispatch()), with this pass's
 * app_csrf. Devices are named, never how they unlock.
 *
 * Reset the App link (plugin #588; Reset round 1, numbers 1 and 3): the fourth Signing in row opens
 * a screen that says what stops working and posts reset_link; the done screen (once, from the
 * reset's flash) offers the one tap that mails the new link to the team (send_link_team).
 *
 * Expects (from SiteStaffr_Leads_Page::render_account): $account (account_data()), $screen
 * ('account', 'devices', 'remove-all', 'signers', 'reset' or 'reset-done'), $reset (me: the resetter's masked
 * address; flash, team, edit on the done screen), $chrome, $now.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One inline icon from the sprites.
 *
 * @param string $name  Symbol id without the `i-` prefix.
 * @param string $class Extra class.
 * @return string
 */
$sitestaffr_icon = static function ( $name, $class = '' ) {
	return '<svg class="lp-i ' . esc_attr( $class ) . '" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};

$sitestaffr_day     = static function ( $ts ) {
	return wp_date( 'M j', (int) $ts );
};
$sitestaffr_manage  = (string) $account['manage_url'];
$sitestaffr_devices = add_query_arg( 'view', 'devices', $chrome['account_url'] );
$sitestaffr_signers = add_query_arg( 'view', 'signers', $chrome['account_url'] );
$sitestaffr_resets  = add_query_arg( 'view', 'reset', $chrome['account_url'] );
$sitestaffr_grant   = $account['grant'];
$sitestaffr_keeps   = ! empty( $account['reset_keeps'] ); // Reset keeps this browser unlocked (not for an admin).
$sitestaffr_state   = (string) $account['state'];
$sitestaffr_voice   = $account['voice'];
$sitestaffr_free    = $account['free'];

// Names from fixed lists only (SiteStaffr_App_Grants::device_from_agent()); anything else is "Phone or computer".
$sitestaffr_kinds    = array(
	'iphone'         => array( __( 'iPhone', 'sitestaffr' ), 'device' ),
	'ipad'           => array( __( 'iPad', 'sitestaffr' ), 'device' ),
	'android_phone'  => array( __( 'Android phone', 'sitestaffr' ), 'device' ),
	'android_tablet' => array( __( 'Android tablet', 'sitestaffr' ), 'device' ),
	'mac'            => array( __( 'Mac', 'sitestaffr' ), 'laptop' ),
	'windows'        => array( __( 'Windows computer', 'sitestaffr' ), 'laptop' ),
	'chromebook'     => array( __( 'Chromebook', 'sitestaffr' ), 'laptop' ),
	'linux'          => array( __( 'Linux computer', 'sitestaffr' ), 'laptop' ),
);
$sitestaffr_browsers = array(
	'safari'  => __( 'Safari', 'sitestaffr' ),
	'chrome'  => __( 'Chrome', 'sitestaffr' ),
	'edge'    => __( 'Edge', 'sitestaffr' ),
	'firefox' => __( 'Firefox', 'sitestaffr' ),
	'samsung' => __( 'Samsung Internet', 'sitestaffr' ),
	'opera'   => __( 'Opera', 'sitestaffr' ),
);

/**
 * A pass's device as the list names it, and its icon.
 *
 * @param string $device `kind|browser`.
 * @return array{0:string,1:string}
 */
$sitestaffr_device = static function ( $device ) use ( $sitestaffr_kinds, $sitestaffr_browsers ) {
	$parts = explode( '|', (string) $device, 2 );
	if ( ! isset( $sitestaffr_kinds[ $parts[0] ] ) ) {
		return array( __( 'Phone or computer', 'sitestaffr' ), 'device' );
	}
	$name = $sitestaffr_kinds[ $parts[0] ][0];
	if ( isset( $parts[1] ) && isset( $sitestaffr_browsers[ $parts[1] ] ) ) {
		$name .= ' · ' . $sitestaffr_browsers[ $parts[1] ];
	}
	return array( $name, $sitestaffr_kinds[ $parts[0] ][1] );
};

/**
 * The hidden fields of a pass-gated form: the action, then this pass's app_csrf for it.
 *
 * @param string $action App action.
 */
$sitestaffr_form_open = static function ( $action ) use ( $chrome ) {
	echo '<form class="ac-form" method="post" action="' . esc_url( $chrome['account_url'] ) . '">';
	echo '<input type="hidden" name="app_action" value="' . esc_attr( $action ) . '">';
	echo SiteStaffr_App::csrf_field( $action ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- csrf_field() escapes its value.
};


include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-top.php';
?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-device" viewBox="0 0 24 24"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></symbol>
	<symbol id="i-laptop" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="11" rx="1.5"/><path d="M2 19h20"/></symbol>
	<symbol id="i-out" viewBox="0 0 24 24"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></symbol>
	<symbol id="i-reset" viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5"/></symbol>
	<symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></symbol>
	<symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></symbol>
	<symbol id="i-link" viewBox="0 0 24 24"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></symbol>
</svg>
<?php if ( 'devices' === $screen ) : ?>
		<a class="ac-back" href="<?php echo esc_url( $chrome['account_url'] ); ?>"><?php echo $sitestaffr_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Account', 'sitestaffr' ); ?></a>
		<h1 class="ac-h1"><?php esc_html_e( 'Phones and computers', 'sitestaffr' ); ?></h1>
		<p class="ac-lead"><?php esc_html_e( 'These can open the App.', 'sitestaffr' ); ?></p>
		<div class="lp-card ac-list">
			<?php if ( ! $account['devices'] ) : ?>
				<div class="lp-row"><span class="lp-row-text"><small><?php esc_html_e( 'None right now. A phone or computer shows here once it unlocks the App with a code.', 'sitestaffr' ); ?></small></span></div>
			<?php endif; ?>
			<?php foreach ( $account['devices'] as $sitestaffr_pass ) : ?>
				<?php
				$sitestaffr_named = $sitestaffr_device( $sitestaffr_pass['device'] );
				$sitestaffr_this  = $sitestaffr_grant && in_array( $sitestaffr_grant['id'], $sitestaffr_pass['ids'], true );
				// A lock has no end date: it opens a new 30-day pass each time. Never which lock.
				$sitestaffr_how = 'code' === $sitestaffr_pass['kind']
					/* translators: %s: date, e.g. "Nov 28". */
					? sprintf( __( 'Code only · until %s', 'sitestaffr' ), $sitestaffr_day( $sitestaffr_pass['expires'] ) )
					: __( 'Unlocks with its lock', 'sitestaffr' );
				?>
				<div class="lp-row">
					<?php echo $sitestaffr_icon( $sitestaffr_named[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					<span class="lp-row-text">
						<b><?php echo esc_html( $sitestaffr_named[0] ); ?><?php if ( $sitestaffr_this ) : ?><em class="ac-this ac-phone"><?php esc_html_e( 'This phone', 'sitestaffr' ); ?></em><em class="ac-this ac-computer"><?php esc_html_e( 'This computer', 'sitestaffr' ); ?></em><?php endif; ?></b>
						<small><?php echo esc_html( $sitestaffr_how ); ?></small>
					</span>
					<?php // This browser's code pass ends with Stop below; its own lock only with Remove. ?>
					<?php if ( ! $sitestaffr_this || 'lock' === $sitestaffr_pass['kind'] ) : ?>
						<?php $sitestaffr_form_open( 'remove_device' ); ?>
							<input type="hidden" name="device" value="<?php echo esc_attr( $sitestaffr_pass['handle'] ); ?>">
							<button type="submit" class="ac-act"><?php esc_html_e( 'Remove', 'sitestaffr' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<?php if ( $sitestaffr_grant ) : ?>
				<div class="ac-stop">
					<?php $sitestaffr_form_open( 'end_grant' ); ?>
						<button type="submit" class="ac-act"><span class="ac-phone"><?php esc_html_e( 'Stop on this phone', 'sitestaffr' ); ?></span><span class="ac-computer"><?php esc_html_e( 'Stop on this computer', 'sitestaffr' ); ?></span></button>
					</form>
					<small><?php esc_html_e( 'Locks the App here until you unlock it again.', 'sitestaffr' ); ?></small>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( $account['devices'] ) : ?>
			<p class="ac-note"><a href="<?php echo esc_url( add_query_arg( 'view', 'remove-all', $chrome['account_url'] ) ); ?>"><?php esc_html_e( 'Remove every phone and computer', 'sitestaffr' ); ?></a></p>
		<?php endif; ?>
<?php elseif ( 'remove-all' === $screen ) : ?>
		<a class="ac-back" href="<?php echo esc_url( $sitestaffr_devices ); ?>"><?php echo $sitestaffr_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Phones and computers', 'sitestaffr' ); ?></a>
		<h1 class="ac-h1"><?php esc_html_e( 'Remove every phone and computer', 'sitestaffr' ); ?></h1>
		<p class="ac-lead"><?php esc_html_e( 'Every phone and computer, this one too, is locked until someone on Who can sign in unlocks it with a code. The App link stays the same.', 'sitestaffr' ); ?></p>
		<div class="rr-go">
			<?php $sitestaffr_form_open( 'remove_all_devices' ); ?>
				<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Remove every phone and computer', 'sitestaffr' ); ?></button>
			</form>
			<p class="rr-small"><?php esc_html_e( 'For a lost phone. To stop the link itself, reset it instead.', 'sitestaffr' ); ?></p>
		</div>
<?php elseif ( 'signers' === $screen ) : ?>
		<a class="ac-back" href="<?php echo esc_url( $chrome['account_url'] ); ?>"><?php echo $sitestaffr_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Account', 'sitestaffr' ); ?></a>
		<h1 class="ac-h1"><?php esc_html_e( 'Who can sign in', 'sitestaffr' ); ?></h1>
		<?php if ( null === $account['signers'] ) : ?>
			<p class="ac-lead"><?php esc_html_e( "Can't load the list right now. Try again in a minute.", 'sitestaffr' ); ?></p>
		<?php else : ?>
			<div class="lp-card ac-list">
				<?php foreach ( $account['signers'] as $sitestaffr_signer ) : ?>
					<div class="lp-row"><span class="lp-row-text"><b class="ac-mail"><?php echo esc_html( $sitestaffr_signer ); ?></b></span></div>
				<?php endforeach; ?>
			</div>
			<p class="ac-note"><?php esc_html_e( 'Codes go to these people. Change the list on your account page.', 'sitestaffr' ); ?></p>
		<?php endif; ?>
		<div class="ac-money"><a class="lp-btn lp-ghost lp-small" href="<?php echo esc_url( $sitestaffr_manage ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open your account page', 'sitestaffr' ); ?> <?php echo $sitestaffr_icon( 'out', 'ac-out' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></a></div>
<?php elseif ( 'reset' === $screen ) : ?>
		<a class="ac-back" href="<?php echo esc_url( $chrome['account_url'] ); ?>"><?php echo $sitestaffr_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Account', 'sitestaffr' ); ?></a>
		<h1 class="ac-h1"><?php esc_html_e( 'Reset the App link', 'sitestaffr' ); ?></h1>
		<p class="ac-lead"><?php esc_html_e( 'You get a new link. These stop working:', 'sitestaffr' ); ?></p>
		<div class="lp-card ac-list rr-list">
			<div class="lp-row"><?php echo $sitestaffr_icon( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span class="lp-row-text"><b><?php esc_html_e( 'Old App links', 'sitestaffr' ); ?></b><small><?php esc_html_e( 'In every email already sent', 'sitestaffr' ); ?></small></span></div>
			<div class="lp-row"><?php echo $sitestaffr_icon( 'chat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span class="lp-row-text"><b><?php esc_html_e( 'Conversation links', 'sitestaffr' ); ?></b><small><?php esc_html_e( 'In old lead emails', 'sitestaffr' ); ?></small></span></div>
			<div class="lp-row"><?php echo $sitestaffr_icon( 'device' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span class="lp-row-text"><b><?php esc_html_e( 'Every other phone and computer', 'sitestaffr' ); ?></b><small><?php esc_html_e( 'They need a code again', 'sitestaffr' ); ?></small></span></div>
		</div>
		<?php if ( $sitestaffr_keeps ) : ?>
			<p class="rr-keep"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span><span class="ac-phone"><?php esc_html_e( 'This phone stays unlocked.', 'sitestaffr' ); ?></span><span class="ac-computer"><?php esc_html_e( 'This computer stays unlocked.', 'sitestaffr' ); ?></span></span></p>
		<?php endif; ?>
		<div class="rr-go">
			<?php $sitestaffr_form_open( 'reset_link' ); ?>
				<button type="submit" class="lp-btn lp-wide"><?php echo $sitestaffr_icon( 'reset' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Reset link', 'sitestaffr' ); ?></button>
			</form>
			<p class="rr-small">
				<?php
				/* translators: %s: the resetter's masked email address, e.g. r•••@example.com. */
				echo wp_kses( sprintf( __( 'The new link is emailed only to you, %s.', 'sitestaffr' ), '<b>' . esc_html( $reset['me'] ) . '</b>' ), array( 'b' => array() ) );
				?>
			</p>
		</div>
<?php elseif ( 'reset-done' === $screen ) : ?>
		<?php
		$sitestaffr_flash = $reset['flash'];
		$sitestaffr_sent  = is_array( $sitestaffr_flash['sent'] ) ? $sitestaffr_flash['sent'] : null;
		$sitestaffr_team  = null !== $sitestaffr_sent ? $sitestaffr_sent : $reset['team'];
		$sitestaffr_to    = '<b>' . esc_html( SiteStaffr_App_Emails::mask( $sitestaffr_flash['email'] ) ) . '</b>';
		?>
		<section class="lp-card cs-card rr-done">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'New link ready', 'sitestaffr' ); ?></h1>
			<p class="cs-sub">
				<?php
				echo wp_kses(
					$sitestaffr_flash['mailed']
						/* translators: %s: the resetter's masked email address. */
						? sprintf( __( 'We emailed it to %s.', 'sitestaffr' ), $sitestaffr_to )
						/* translators: %s: the resetter's masked email address. */
						: sprintf( __( "We couldn't email it to %s. This page is the new link, so keep it or bookmark it.", 'sitestaffr' ), $sitestaffr_to ),
					array( 'b' => array() )
				);
				?>
				<?php if ( $sitestaffr_keeps ) : ?>
					<span class="ac-phone"><?php esc_html_e( 'This phone stays unlocked.', 'sitestaffr' ); ?></span><span class="ac-computer"><?php esc_html_e( 'This computer stays unlocked.', 'sitestaffr' ); ?></span>
				<?php endif; ?>
			</p>
		</section>
		<?php if ( $sitestaffr_team || '' !== $sitestaffr_flash['error'] ) : ?>
			<p class="ac-k"><span><?php null !== $sitestaffr_sent && '' === $sitestaffr_flash['error'] ? esc_html_e( 'Your team', 'sitestaffr' ) : esc_html_e( 'Your team still has the old link', 'sitestaffr' ); ?></span><a class="rr-edit" href="<?php echo esc_url( $reset['edit'] ); ?>"><?php esc_html_e( 'Edit', 'sitestaffr' ); ?></a></p>
		<?php endif; ?>
		<?php if ( '' !== $sitestaffr_flash['error'] ) : ?>
			<div class="cs-msg" role="alert"><?php echo $sitestaffr_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $sitestaffr_flash['error'] ); ?></p></div>
		<?php elseif ( $sitestaffr_sent ) : ?>
			<div class="cs-msg cs-ok" role="status"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p>
				<?php
				/* translators: %d: how many people the link was emailed to. */
				echo esc_html( sprintf( _n( 'Sent to %d person.', 'Sent to %d people.', count( $sitestaffr_sent ), 'sitestaffr' ), count( $sitestaffr_sent ) ) );
				?>
			</p></div>
		<?php endif; ?>
		<?php if ( $sitestaffr_team ) : ?>
			<div class="lp-card ac-list rr-team">
				<?php foreach ( $sitestaffr_team as $sitestaffr_person ) : ?>
					<div class="lp-row em-person">
						<span class="lp-av" aria-hidden="true"><?php echo esc_html( strtoupper( substr( (string) $sitestaffr_person['email'], 0, 1 ) ) ); ?></span>
						<span class="lp-row-text"><b class="ac-mail"><?php echo esc_html( $sitestaffr_person['email'] ); ?></b><small><?php 'to' === $sitestaffr_person['role'] ? esc_html_e( 'Gets every email', 'sitestaffr' ) : esc_html_e( 'Copied in', 'sitestaffr' ); ?></small></span>
						<?php if ( null !== $sitestaffr_sent && '' === $sitestaffr_flash['error'] ) : ?>
							<span class="rr-sent"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Sent', 'sitestaffr' ); ?></span>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php if ( $sitestaffr_team && null === $sitestaffr_sent && '' === $sitestaffr_flash['error'] ) : ?>
			<div class="rr-go rr-teambtn">
				<?php $sitestaffr_form_open( 'send_link_team' ); ?>
					<button type="submit" class="lp-btn lp-wide"><?php echo $sitestaffr_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Send the new link to your team', 'sitestaffr' ); ?></button>
				</form>
				<p class="rr-small"><?php esc_html_e( 'Nobody else gets it until you tap.', 'sitestaffr' ); ?></p>
			</div>
		<?php else : ?>
			<div class="rr-go rr-teambtn"><a class="lp-btn lp-ghost lp-wide" href="<?php echo esc_url( $chrome['home_url'] ); ?>"><?php esc_html_e( 'Back to Home', 'sitestaffr' ); ?></a></div>
		<?php endif; ?>
<?php else : ?>
		<?php $sitestaffr_health = isset( $account['health'] ) && is_array( $account['health'] ) ? $account['health'] : null; ?>
		<?php if ( $sitestaffr_health && ! empty( $sitestaffr_health['handles'] ) ) : ?>
			<?php // Health data terms (#765): "To accept" while the current version waits, then the date it was accepted. ?>
			<div class="lp-card ac-list ht-row">
				<a class="lp-row" href="<?php echo esc_url( SiteStaffr_App_Health_Terms::url() ); ?>">
					<?php echo $sitestaffr_icon( 'shield' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					<span class="lp-row-text">
						<b><?php esc_html_e( 'Health data terms', 'sitestaffr' ); ?></b>
						<small>
							<?php
							if ( $sitestaffr_health['accepted'] && is_array( $sitestaffr_health['record'] ) ) {
								$sitestaffr_ht_at = strtotime( (string) $sitestaffr_health['record']['accepted_at'] );
								/* translators: %s: date, e.g. "Nov 19". */
								echo esc_html( $sitestaffr_ht_at ? sprintf( __( 'Accepted %s', 'sitestaffr' ), $sitestaffr_day( $sitestaffr_ht_at ) ) : __( 'Accepted', 'sitestaffr' ) );
							} else {
								esc_html_e( 'Needed because patients share health details', 'sitestaffr' );
							}
							?>
						</small>
					</span>
					<?php if ( ! $sitestaffr_health['accepted'] ) : ?>
						<span class="ht-due"><?php esc_html_e( 'To accept', 'sitestaffr' ); ?></span>
					<?php endif; ?>
					<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				</a>
			</div>
		<?php endif; ?>
		<p class="ac-k"><span><?php esc_html_e( 'Plan', 'sitestaffr' ); ?></span></p>
		<?php if ( 'payment' === $sitestaffr_state ) : ?>
			<div class="ah-alert" role="status">
				<span class="lp-wk-pill is-warn"><span class="lp-wk-dot" aria-hidden="true"></span><?php esc_html_e( 'Payment needs attention', 'sitestaffr' ); ?></span>
				<p><?php $account['paused'] ? esc_html_e( 'Your agent is paused. Update your card on your account page.', 'sitestaffr' ) : esc_html_e( 'Your agent is still answering. Update your card on your account page.', 'sitestaffr' ); ?></p>
				<a class="lp-btn lp-small" href="<?php echo esc_url( $sitestaffr_manage ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open your account page', 'sitestaffr' ); ?> <?php echo $sitestaffr_icon( 'out', 'ac-out' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></a>
			</div>
		<?php endif; ?>
		<div class="lp-card ac-plan">
			<?php if ( 'unknown' === $sitestaffr_state ) : ?>
				<p class="ac-big"><?php esc_html_e( "Can't check the plan right now", 'sitestaffr' ); ?></p>
				<p class="ac-small"><?php esc_html_e( "We'll check again soon.", 'sitestaffr' ); ?></p>
			<?php else : ?>
				<p class="ac-big">
					<?php
					if ( 'trial' === $sitestaffr_state && $account['days_left'] > 0 ) {
						/* translators: %d: days left in the free trial. */
						echo esc_html( $account['plan'] . ' · ' . sprintf( _n( '%d day left', '%d days left', $account['days_left'], 'sitestaffr' ), $account['days_left'] ) );
					} elseif ( 'trial_ended' === $sitestaffr_state ) {
						esc_html_e( 'Free trial ended', 'sitestaffr' );
					} else {
						echo esc_html( $account['plan'] . ( '' !== $account['price'] ? ' · ' . $account['price'] : '' ) );
					}
					?>
				</p>
				<?php if ( ! $account['checked'] ) : ?>
					<p class="ac-small">
						<?php
						$sitestaffr_today = wp_date( 'Y-m-d', $now ) === wp_date( 'Y-m-d', (int) $account['as_of'] );
						echo esc_html(
							$account['as_of'] > 0
								? sprintf(
									/* translators: 1: "today" or a date, 2: a time, e.g. "8:02 AM". */
									__( "As of %1\$s, %2\$s. We'll check again soon.", 'sitestaffr' ),
									$sitestaffr_today ? __( 'today', 'sitestaffr' ) : $sitestaffr_day( $account['as_of'] ),
									wp_date( 'g:i A', (int) $account['as_of'] )
								)
								: __( "We'll check again soon.", 'sitestaffr' )
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( $account['next_bill'] > 0 ) : ?>
					<p><?php esc_html_e( 'Next bill', 'sitestaffr' ); ?> <b><?php echo esc_html( $sitestaffr_day( $account['next_bill'] ) ); ?></b></p>
				<?php elseif ( 'trial' === $sitestaffr_state && $account['ends'] > 0 ) : ?>
					<p><?php esc_html_e( 'Ends', 'sitestaffr' ); ?> <b><?php echo esc_html( $sitestaffr_day( $account['ends'] ) ); ?></b>. <?php esc_html_e( 'Choose a plan on your account page.', 'sitestaffr' ); ?></p>
				<?php elseif ( 'trial_ended' === $sitestaffr_state ) : ?>
					<p><?php esc_html_e( 'Choose a plan on your account page.', 'sitestaffr' ); ?></p>
				<?php elseif ( 'downgrade' === $sitestaffr_state && $account['ends'] > 0 && '' !== $account['then_plan'] ) : ?>
					<p>
						<?php esc_html_e( 'Until', 'sitestaffr' ); ?> <b><?php echo esc_html( $sitestaffr_day( $account['ends'] ) ); ?></b>,
						<?php
						/* translators: 1: plan, e.g. "Starter", 2: price, e.g. "$29 a month". */
						echo esc_html( sprintf( __( 'then %1$s at %2$s.', 'sitestaffr' ), $account['then_plan'], $account['then_price'] ) );
						?>
					</p>
				<?php elseif ( 'canceled' === $sitestaffr_state ) : ?>
					<p>
						<?php if ( $account['ends'] > 0 ) : ?>
							<?php esc_html_e( 'Ends', 'sitestaffr' ); ?> <b><?php echo esc_html( $sitestaffr_day( $account['ends'] ) ); ?></b>.
						<?php endif; ?>
						<?php esc_html_e( 'Nothing more is billed.', 'sitestaffr' ); ?>
					</p>
				<?php elseif ( 'exempt' === $sitestaffr_state ) : ?>
					<p><?php esc_html_e( 'No voice cap.', 'sitestaffr' ); ?></p>
				<?php endif; ?>

				<?php if ( $sitestaffr_voice && 'trial' === $sitestaffr_state ) : ?>
					<p class="ac-small">
						<?php
						/* translators: %d: voice minutes left. */
						echo esc_html( sprintf( _n( '%d voice minute left in the trial.', '%d voice minutes left in the trial.', $sitestaffr_voice['left'], 'sitestaffr' ), $sitestaffr_voice['left'] ) );
						?>
					</p>
				<?php elseif ( $sitestaffr_voice ) : ?>
					<hr>
					<?php if ( $sitestaffr_voice['total'] > 0 ) : ?>
						<p>
							<b>
								<?php
								/* translators: 1: minutes left, 2: the plan's minutes. */
								echo esc_html( sprintf( __( '%1$s of %2$s', 'sitestaffr' ), number_format_i18n( $sitestaffr_voice['left'] ), number_format_i18n( $sitestaffr_voice['total'] ) ) );
								?>
							</b>
							<?php esc_html_e( 'voice minutes left', 'sitestaffr' ); ?>
						</p>
						<div class="ac-meter"><i style="width:<?php echo esc_attr( (string) (int) round( 100 * $sitestaffr_voice['left'] / $sitestaffr_voice['total'] ) ); ?>%"></i></div>
					<?php elseif ( 0 === $sitestaffr_voice['added'] ) : ?>
						<p><b><?php echo esc_html( number_format_i18n( $sitestaffr_voice['left'] ) ); ?></b> <?php esc_html_e( 'voice minutes left', 'sitestaffr' ); ?></p>
					<?php endif; ?>
					<?php if ( $sitestaffr_voice['added'] > 0 ) : ?>
						<p>
							<?php echo esc_html( $sitestaffr_voice['total'] > 0 ? __( 'Plus', 'sitestaffr' ) : '' ); ?>
							<b>
								<?php
								/* translators: %s: voice minutes the owner bought. */
								echo esc_html( sprintf( _n( '%s minute you added', '%s minutes you added', $sitestaffr_voice['added'], 'sitestaffr' ), number_format_i18n( $sitestaffr_voice['added'] ) ) );
								?>
							</b>
						</p>
					<?php endif; ?>
					<?php if ( $sitestaffr_voice['resets'] > 0 ) : ?>
						<p class="ac-small">
							<?php
							/* translators: 1: the plan's minutes, 2: date, e.g. "Nov 14". */
							echo esc_html( sprintf( __( 'Back to %1$s on %2$s. Text has no cap.', 'sitestaffr' ), number_format_i18n( $sitestaffr_voice['total'] ), SiteStaffr_Usage_Cycle::reset_date( $sitestaffr_voice['resets'], 'M j', wp_timezone() ) ) );
							?>
						</p>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( $sitestaffr_free ) : ?>
					<p>
						<b>
							<?php
							/* translators: 1: conversations used, 2: the month's limit. */
							echo esc_html( sprintf( __( '%1$s of %2$s', 'sitestaffr' ), number_format_i18n( $sitestaffr_free['used'] ), number_format_i18n( $sitestaffr_free['limit'] ) ) );
							?>
						</b>
						<?php esc_html_e( 'conversations this month', 'sitestaffr' ); ?>
					</p>
					<?php if ( $sitestaffr_free['limit'] > 0 ) : ?>
						<div class="ac-meter"><i style="width:<?php echo esc_attr( (string) (int) min( 100, round( 100 * $sitestaffr_free['used'] / $sitestaffr_free['limit'] ) ) ); ?>%"></i></div>
					<?php endif; ?>
					<?php if ( $sitestaffr_free['resets'] > 0 ) : ?>
						<p class="ac-small">
							<?php
							/* translators: 1: the month's limit, 2: date, e.g. "Dec 1". */
							echo esc_html( sprintf( __( 'Back to %1$s on %2$s.', 'sitestaffr' ), number_format_i18n( $sitestaffr_free['limit'] ), $sitestaffr_day( $sitestaffr_free['resets'] ) ) );
							?>
						</p>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( in_array( $sitestaffr_state, array( 'paid', 'downgrade' ), true ) ) : ?>
				<a class="lp-btn lp-wide" href="<?php echo esc_url( $sitestaffr_manage ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Add voice minutes', 'sitestaffr' ); ?> <?php echo $sitestaffr_icon( 'out', 'ac-out' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></a>
				<div class="ac-links">
					<a href="<?php echo esc_url( $sitestaffr_manage ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Change plan', 'sitestaffr' ); ?></a>
					<a href="<?php echo esc_url( $sitestaffr_manage ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Invoices', 'sitestaffr' ); ?></a>
				</div>
			<?php elseif ( 'payment' !== $sitestaffr_state ) : ?>
				<a class="lp-btn lp-ghost lp-small ac-go" href="<?php echo esc_url( $sitestaffr_manage ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open your account page', 'sitestaffr' ); ?> <?php echo $sitestaffr_icon( 'out', 'ac-out' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></a>
			<?php endif; ?>
		</div>
		<p class="ac-note"><?php esc_html_e( 'These open your account page on sitestaffr.com.', 'sitestaffr' ); ?></p>

		<p class="ac-k"><span><?php esc_html_e( 'Signing in', 'sitestaffr' ); ?></span></p>
		<div class="lp-card ac-list">
			<?php if ( $sitestaffr_grant ) : ?>
				<div class="lp-row">
					<?php echo $sitestaffr_icon( 'device' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					<span class="lp-row-text">
						<b><span class="ac-phone"><?php esc_html_e( 'This phone', 'sitestaffr' ); ?></span><span class="ac-computer"><?php esc_html_e( 'This computer', 'sitestaffr' ); ?></span></b>
						<small>
							<?php
							/* translators: %s: date, e.g. "Dec 2". */
							echo esc_html( sprintf( __( 'Unlocked until %s', 'sitestaffr' ), $sitestaffr_day( $sitestaffr_grant['expires'] ) ) );
							?>
						</small>
					</span>
					<?php $sitestaffr_form_open( 'end_grant' ); ?>
						<button type="submit" class="ac-act"><?php esc_html_e( 'Stop', 'sitestaffr' ); ?></button>
					</form>
				</div>
			<?php endif; ?>
			<a class="lp-row" href="<?php echo esc_url( $sitestaffr_devices ); ?>">
				<?php echo $sitestaffr_icon( 'laptop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="lp-row-text">
					<b><?php esc_html_e( 'Phones and computers', 'sitestaffr' ); ?></b>
					<small>
						<?php
						/* translators: %d: how many phones and computers hold a pass. */
						echo esc_html( sprintf( _n( '%d can open the App', '%d can open the App', count( $account['devices'] ), 'sitestaffr' ), count( $account['devices'] ) ) );
						?>
					</small>
				</span>
				<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			</a>
			<a class="lp-row" href="<?php echo esc_url( $sitestaffr_signers ); ?>">
				<?php echo $sitestaffr_icon( 'people' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="lp-row-text">
					<b><?php esc_html_e( 'Who can sign in', 'sitestaffr' ); ?></b>
					<?php if ( null !== $account['signers'] ) : ?>
						<small>
							<?php
							/* translators: %d: how many people can get a sign-in code. */
							echo esc_html( sprintf( _n( '%d person', '%d people', count( $account['signers'] ), 'sitestaffr' ), count( $account['signers'] ) ) );
							?>
						</small>
					<?php endif; ?>
				</span>
				<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			</a>
			<a class="lp-row" href="<?php echo esc_url( $sitestaffr_resets ); ?>">
				<?php echo $sitestaffr_icon( 'reset' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="lp-row-text">
					<b><?php esc_html_e( 'Reset the App link', 'sitestaffr' ); ?></b>
					<small><?php esc_html_e( 'For a lost phone or a shared link', 'sitestaffr' ); ?></small>
				</span>
				<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			</a>
		</div>

		<div class="lp-install ac-install" hidden>
			<p><?php esc_html_e( 'Open this faster next time.', 'sitestaffr' ); ?></p>
			<button type="button" class="lp-btn lp-ghost lp-small" data-install-phone><?php esc_html_e( 'Add to home screen', 'sitestaffr' ); ?></button>
			<button type="button" class="lp-btn lp-ghost lp-small" data-install-computer><?php esc_html_e( 'Install on this computer', 'sitestaffr' ); ?></button>
			<div class="lp-tip" hidden>
				<b><?php esc_html_e( 'Add to your home screen', 'sitestaffr' ); ?></b>
				<p><?php esc_html_e( 'Tap Share, then "Add to Home Screen".', 'sitestaffr' ); ?></p>
				<small><?php esc_html_e( 'Optional. Your new leads still arrive by email.', 'sitestaffr' ); ?></small>
			</div>
		</div>
<?php endif; ?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-bottom.php'; ?>
