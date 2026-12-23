<?php
/**
 * The SiteStaffr App's Emails screen (plugin #658; Agent and Emails round 1, numbers 7 and 8), under
 * the Agent tab: who gets the site's notification emails, each email's own screen, and Add someone.
 *
 * Every form posts `save_emails` through the App's action gate (SiteStaffr_App::dispatch()) with
 * this pass's app_csrf. A screen posts only its own fields; SiteStaffr_App_Emails fills in the rest
 * from what is stored. Adding an address asks for a fresh code (app-emails-confirm.php).
 *
 * Expects (from SiteStaffr_Leads_Page::render_emails): $emails (SiteStaffr_App_Emails::screen_data()),
 * $screen ('list', 'event' or 'add'), $event (the event key on its screen), $state (message, values),
 * $chrome.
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

$sitestaffr_config  = $emails['config'];
$sitestaffr_main    = (string) $sitestaffr_config['default']['email'];
$sitestaffr_cc      = $emails['cc'];
$sitestaffr_list    = SiteStaffr_App_Emails::url();
$sitestaffr_values  = $state['values'];
$sitestaffr_message = (string) $state['message'];
$sitestaffr_flash   = $emails['flash'];

/**
 * The hidden fields of a save_emails form, opened on an address.
 *
 * @param string $to    Where it posts (and where the answer lands).
 * @param string $class Form class.
 * @param string $extra Extra attributes, already escaped.
 */
$sitestaffr_form_open = static function ( $to, $class, $extra = '' ) {
	echo '<form class="' . esc_attr( $class ) . '" method="post" action="' . esc_url( $to ) . '"' . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is a fixed attribute.
	echo '<input type="hidden" name="app_action" value="save_emails">';
	echo SiteStaffr_App::csrf_field( 'save_emails' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- csrf_field() escapes its value.
};

/**
 * An address, escaped, that may break after its @ on a narrow screen rather than mid-domain.
 *
 * @param string $email An email address.
 * @return string Escaped HTML.
 */
$sitestaffr_addr = static function ( $email ) {
	return str_replace( '@', '@<wbr>', esc_html( $email ) );
};

/** The person's first letter, for the round badge. */
$sitestaffr_initial = static function ( $email ) {
	return strtoupper( substr( (string) $email, 0, 1 ) );
};

/**
 * The line under an email's name on the list: On or Off, then what is particular to it.
 *
 * @param string $key Event key.
 * @return string Escaped HTML.
 */
$sitestaffr_summary = static function ( $key ) use ( $emails, $sitestaffr_addr ) {
	$row = $emails['config']['events'][ $key ];
	if ( empty( $row['enabled'] ) ) {
		return '<span class="em-off">' . esc_html__( 'Off', 'sitestaffr' ) . '</span>';
	}
	$parts = array( esc_html__( 'On', 'sitestaffr' ) );
	if ( SiteStaffr_Email_Recipients::EVENT_CONVERSATION === $key ) {
		$parts[] = SiteStaffr_Notification_Scope::SCOPE_QUALIFIED === $emails['scope'] ? esc_html__( 'Qualified leads only', 'sitestaffr' ) : esc_html__( 'Every conversation', 'sitestaffr' );
	}
	if ( SiteStaffr_Email_Recipients::EVENT_HEALTH === $key && ! empty( $row['warn'] ) ) {
		$parts[] = esc_html__( 'Warns you before, too', 'sitestaffr' );
	}
	if ( SiteStaffr_Email_Recipients::EVENT_WEEKLY === $key ) {
		$parts[] = esc_html__( 'Mondays at 8 AM', 'sitestaffr' );
	}
	if ( '' !== trim( (string) $row['email'] ) ) {
		/* translators: %s: an email address. */
		$parts[] = sprintf( esc_html__( 'Goes to %s', 'sitestaffr' ), '<em>' . $sitestaffr_addr( $row['email'] ) . '</em>' );
	} elseif ( SiteStaffr_Email_Recipients::EVENT_HEALTH === $key && $emails['falls_back'] ) {
		/* translators: %s: the WordPress admin email address. */
		$parts[] = sprintf( esc_html__( 'Goes to %s', 'sitestaffr' ), '<em>' . $sitestaffr_addr( $emails['wp_admin'] ) . '</em>' );
	} else {
		list( $to ) = SiteStaffr_Email_Recipients::resolve( $key );
		if ( '' === $to ) {
			$parts[] = esc_html__( 'Nobody to send to yet', 'sitestaffr' );
		}
	}
	return implode( ' · ', $parts );
};

include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-top.php';
?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-x" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></symbol>
	<symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
	<symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></symbol>
</svg>
<?php if ( 'event' === $screen ) : ?>
	<?php
	$sitestaffr_row     = $sitestaffr_config['events'][ $event ];
	$sitestaffr_info    = $emails['events'][ $event ];
	$sitestaffr_has     = static function ( $field ) use ( $sitestaffr_values ) {
		return isset( $sitestaffr_values[ $field ] );
	};
	// A refused change shows again as it was typed; otherwise what is stored.
	$sitestaffr_on      = $sitestaffr_has( 'enabled' ) ? '1' === $sitestaffr_values['enabled'] : ! empty( $sitestaffr_row['enabled'] );
	$sitestaffr_warn    = $sitestaffr_has( 'warn' ) ? '1' === $sitestaffr_values['warn'] : ! empty( $sitestaffr_row['warn'] );
	$sitestaffr_scope   = $sitestaffr_has( 'scope' ) ? SiteStaffr_Notification_Scope::sanitize( $sitestaffr_values['scope'] ) : $emails['scope'];
	$sitestaffr_own     = $sitestaffr_has( 'to' ) ? 'own' === $sitestaffr_values['to'] : '' !== trim( (string) $sitestaffr_row['email'] );
	$sitestaffr_own_to  = $sitestaffr_has( 'email' ) ? $sitestaffr_values['email'] : (string) $sitestaffr_row['email'];
	$sitestaffr_own_cc  = $sitestaffr_has( 'cc' ) ? $sitestaffr_values['cc'] : (string) $sitestaffr_row['cc'];
	$sitestaffr_here    = SiteStaffr_App_Emails::url( $event );
	$sitestaffr_weekly  = SiteStaffr_Email_Recipients::EVENT_WEEKLY === $event;
	$sitestaffr_more    = count( $sitestaffr_cc );
	?>
		<a class="em-back" href="<?php echo esc_url( $sitestaffr_list ); ?>"><?php echo $sitestaffr_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Emails', 'sitestaffr' ); ?></a>
		<h1 class="em-h1"><?php echo esc_html( $sitestaffr_info['label'] ); ?></h1>
		<p class="em-lead"><?php echo esc_html( $sitestaffr_info['description'] ); ?></p>
		<?php if ( '' !== $sitestaffr_message ) : ?>
			<div class="em-msg" role="alert"><?php echo $sitestaffr_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $sitestaffr_message ); ?></p></div>
		<?php endif; ?>
		<?php $sitestaffr_form_open( $sitestaffr_here, 'em-form', ' data-em-auto' ); ?>
			<input type="hidden" name="em_event" value="<?php echo esc_attr( $event ); ?>">
			<div class="lp-card">
				<label class="em-mail em-line">
					<span class="lp-row-text"><b><?php esc_html_e( 'Send this email', 'sitestaffr' ); ?></b></span>
					<input type="hidden" name="enabled" value="0">
					<input class="em-sw" type="checkbox" role="switch" name="enabled" value="1"<?php echo $sitestaffr_on ? ' checked' : ''; ?>>
				</label>
				<?php if ( SiteStaffr_Email_Recipients::EVENT_HEALTH === $event ) : ?>
					<label class="em-mail em-line">
						<span class="lp-row-text"><b><?php esc_html_e( 'Warn me before it happens', 'sitestaffr' ); ?></b><small><?php esc_html_e( 'Before a trial ends or voice minutes run out.', 'sitestaffr' ); ?></small></span>
						<input type="hidden" name="warn" value="0">
						<input class="em-sw" type="checkbox" role="switch" name="warn" value="1"<?php echo $sitestaffr_warn ? ' checked' : ''; ?>>
					</label>
				<?php endif; ?>
			</div>

			<?php if ( SiteStaffr_Email_Recipients::EVENT_CONVERSATION === $event ) : ?>
				<fieldset class="em-set">
					<legend class="em-k"><span><?php esc_html_e( 'Email me about', 'sitestaffr' ); ?></span></legend>
					<div class="lp-card em-opts">
						<label class="em-opt">
							<input class="em-radio" type="radio" name="scope" value="all"<?php echo SiteStaffr_Notification_Scope::SCOPE_ALL === $sitestaffr_scope ? ' checked' : ''; ?>>
							<span class="lp-row-text"><?php esc_html_e( 'Every conversation', 'sitestaffr' ); ?></span>
						</label>
						<label class="em-opt">
							<input class="em-radio" type="radio" name="scope" value="qualified"<?php echo SiteStaffr_Notification_Scope::SCOPE_QUALIFIED === $sitestaffr_scope ? ' checked' : ''; ?>>
							<span class="lp-row-text"><?php esc_html_e( 'Qualified leads only', 'sitestaffr' ); ?><small><?php esc_html_e( 'They left a name and a phone or email.', 'sitestaffr' ); ?></small></span>
						</label>
					</div>
				</fieldset>
			<?php endif; ?>

			<fieldset class="em-set">
				<legend class="em-k"><span><?php esc_html_e( 'Who gets it', 'sitestaffr' ); ?></span></legend>
				<div class="lp-card em-opts">
					<label class="em-opt">
						<input class="em-radio" type="radio" name="to" value="all"<?php echo $sitestaffr_own ? '' : ' checked'; ?>>
						<span class="lp-row-text">
							<?php
							// The weekly summary without an address of its own goes where the lead emails go.
							$sitestaffr_weekly ? esc_html_e( 'Same as Conversation finished', 'sitestaffr' ) : esc_html_e( 'Everyone on Emails', 'sitestaffr' );
							?>
							<small>
								<?php
								if ( $sitestaffr_weekly ) {
									esc_html_e( 'Where the lead emails go.', 'sitestaffr' );
								} elseif ( '' === $sitestaffr_main ) {
									esc_html_e( 'Nobody yet', 'sitestaffr' );
								} elseif ( $sitestaffr_more > 0 ) {
									/* translators: 1: an email address, 2: how many more people. */
									echo esc_html( sprintf( _n( '%1$s and %2$d more', '%1$s and %2$d more', $sitestaffr_more, 'sitestaffr' ), $sitestaffr_main, $sitestaffr_more ) );
								} else {
									echo esc_html( $sitestaffr_main );
								}
								?>
							</small>
						</span>
					</label>
					<label class="em-opt">
						<input class="em-radio" type="radio" name="to" value="own"<?php echo $sitestaffr_own ? ' checked' : ''; ?>>
						<span class="lp-row-text"><?php esc_html_e( 'Its own address', 'sitestaffr' ); ?></span>
					</label>
					<div class="em-own"<?php echo $sitestaffr_own ? '' : ' hidden'; ?>>
						<div class="em-field">
							<label for="em-own-to"><?php esc_html_e( 'Send this one to', 'sitestaffr' ); ?></label>
							<input class="em-input" id="em-own-to" type="email" name="email" value="<?php echo esc_attr( $sitestaffr_own_to ); ?>" autocomplete="email" inputmode="email" spellcheck="false">
						</div>
						<div class="em-field">
							<label for="em-own-cc"><?php esc_html_e( 'Copy in (optional)', 'sitestaffr' ); ?></label>
							<input class="em-input" id="em-own-cc" type="text" name="cc" value="<?php echo esc_attr( $sitestaffr_own_cc ); ?>" inputmode="email" spellcheck="false" aria-describedby="em-own-help">
						</div>
						<p class="em-help" id="em-own-help"><?php esc_html_e( 'Separate addresses with commas. A new address asks you for a code first.', 'sitestaffr' ); ?></p>
						<?php // Addresses save only with this button, never as they are typed: each new address asks for a code. ?>
						<button type="submit" class="lp-btn lp-wide em-own-save"><?php esc_html_e( 'Save', 'sitestaffr' ); ?></button>
					</div>
				</div>
			</fieldset>
			<?php if ( ! $sitestaffr_own ) : ?>
				<noscript><button type="submit" class="lp-btn lp-wide em-save"><?php esc_html_e( 'Save', 'sitestaffr' ); ?></button></noscript>
			<?php endif; ?>
		</form>
		<?php if ( SiteStaffr_Email_Recipients::EVENT_HEALTH === $event && $emails['falls_back'] ) : ?>
			<?php /* translators: %s: the WordPress admin email address. */ ?>
			<p class="em-note"><?php echo esc_html( sprintf( __( 'Nobody is set up yet, so these go to %s, the WordPress admin address.', 'sitestaffr' ), $emails['wp_admin'] ) ); ?></p>
		<?php endif; ?>
		<p class="em-note">
			<?php if ( $sitestaffr_flash && 'saved' === $sitestaffr_flash['kind'] ) : ?>
				<span class="em-saved" role="status"><?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Saved.', 'sitestaffr' ); ?></span>
			<?php endif; ?>
			<?php $sitestaffr_own ? esc_html_e( 'Switches and choices save at once. Addresses save with Save.', 'sitestaffr' ) : esc_html_e( 'Changes save at once.', 'sitestaffr' ); ?>
		</p>
		<script>/* SiteStaffr App Emails (#658): a switch or a choice saves at once. Addresses (Its own address, its copies) save only with Save, because each new address asks for a code. */(function(){var f=document.querySelector('form[data-em-auto]');if(!f){return;}var own=f.querySelector('.em-own'),to=f.querySelector('input[name="email"]');f.addEventListener('change',function(e){var t=e.target;if('email'===t.name||'cc'===t.name){return;}if('to'===t.name&&'own'===t.value){if(own){own.hidden=false;}if(to){to.focus();}return;}if('to'===t.name&&own){own.hidden=true;}f.submit();});}());</script>
<?php elseif ( 'add' === $screen ) : ?>
		<a class="em-back" href="<?php echo esc_url( $sitestaffr_list ); ?>"><?php echo $sitestaffr_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Emails', 'sitestaffr' ); ?></a>
		<h1 class="em-h1"><?php esc_html_e( 'Add someone', 'sitestaffr' ); ?></h1>
		<?php if ( '' !== $sitestaffr_message ) : ?>
			<div class="em-msg" role="alert"><?php echo $sitestaffr_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $sitestaffr_message ); ?></p></div>
		<?php endif; ?>
		<?php $sitestaffr_form_open( $sitestaffr_list, 'lp-card em-form em-pad' ); ?>
			<div class="em-field">
				<label for="em-add"><?php esc_html_e( 'Email address', 'sitestaffr' ); ?></label>
				<input class="em-input" id="em-add" type="email" name="add" value="<?php echo esc_attr( isset( $sitestaffr_values['add'] ) ? $sitestaffr_values['add'] : '' ); ?>" required autocomplete="email" inputmode="email" spellcheck="false" autofocus aria-describedby="em-add-help">
			</div>
			<p class="em-help" id="em-add-help"><?php esc_html_e( "They'll be copied in on every email above.", 'sitestaffr' ); ?></p>
			<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Continue', 'sitestaffr' ); ?></button>
		</form>
		<?php if ( $emails['needs_code'] ) : ?>
			<p class="em-note"><?php esc_html_e( "Next, we'll ask you for a code.", 'sitestaffr' ); ?></p>
		<?php endif; ?>
<?php else : ?>
		<a class="em-back" href="<?php echo esc_url( $chrome['agent_url'] ); ?>"><?php echo $sitestaffr_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Agent', 'sitestaffr' ); ?></a>
		<h1 class="em-h1"><?php esc_html_e( 'Emails', 'sitestaffr' ); ?></h1>
		<?php if ( $sitestaffr_flash && 'added' === $sitestaffr_flash['kind'] ) : ?>
			<div class="lp-banner" role="status">
				<?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<?php /* translators: %s: an email address. */ ?>
				<p><?php echo esc_html( sprintf( __( 'Added. %s now gets every email.', 'sitestaffr' ), $sitestaffr_flash['email'] ) ); ?></p>
				<?php if ( in_array( strtolower( $sitestaffr_flash['email'] ), array_map( 'strtolower', $sitestaffr_cc ), true ) ) : ?>
					<?php $sitestaffr_form_open( $sitestaffr_list, '' ); ?>
						<input type="hidden" name="remove" value="<?php echo esc_attr( $sitestaffr_flash['email'] ); ?>">
						<button type="submit" class="lp-undo"><?php esc_html_e( 'Undo', 'sitestaffr' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		<?php elseif ( $sitestaffr_flash && 'removed' === $sitestaffr_flash['kind'] ) : ?>
			<div class="lp-banner" role="status">
				<?php echo $sitestaffr_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<?php /* translators: %s: an email address. */ ?>
				<p><?php echo esc_html( sprintf( __( 'Removed. %s no longer gets these emails.', 'sitestaffr' ), $sitestaffr_flash['email'] ) ); ?></p>
			</div>
		<?php endif; ?>
		<?php if ( '' !== $sitestaffr_message ) : ?>
			<div class="em-msg" role="alert"><?php echo $sitestaffr_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $sitestaffr_message ); ?></p></div>
		<?php endif; ?>

		<p class="em-k is-first"><span><?php esc_html_e( 'Who gets them', 'sitestaffr' ); ?></span></p>
		<div class="lp-card em-to">
			<?php if ( '' !== $sitestaffr_main ) : ?>
				<div class="em-person">
					<span class="lp-av" aria-hidden="true"><?php echo esc_html( $sitestaffr_initial( $sitestaffr_main ) ); ?></span>
					<span class="lp-row-text"><b><?php echo $sitestaffr_addr( $sitestaffr_main ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, then a <wbr>. ?></b><small><?php esc_html_e( 'Gets every email', 'sitestaffr' ); ?></small></span>
				</div>
			<?php else : ?>
				<p class="em-none"><?php esc_html_e( 'Nobody yet. Add someone to start getting these emails.', 'sitestaffr' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $sitestaffr_cc as $sitestaffr_copy ) : ?>
				<div class="em-person">
					<span class="lp-av" aria-hidden="true"><?php echo esc_html( $sitestaffr_initial( $sitestaffr_copy ) ); ?></span>
					<span class="lp-row-text"><b><?php echo $sitestaffr_addr( $sitestaffr_copy ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, then a <wbr>. ?></b><small><?php esc_html_e( 'Copied in', 'sitestaffr' ); ?></small></span>
					<?php $sitestaffr_form_open( $sitestaffr_list, 'em-rm' ); ?>
						<input type="hidden" name="remove" value="<?php echo esc_attr( $sitestaffr_copy ); ?>">
						<?php /* translators: %s: an email address. */ ?>
						<button type="submit" class="em-x" aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s', 'sitestaffr' ), $sitestaffr_copy ) ); ?>"><?php echo $sitestaffr_icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></button>
					</form>
				</div>
			<?php endforeach; ?>
			<?php if ( '' === $sitestaffr_main || count( $sitestaffr_cc ) < SiteStaffr_Email_Recipients::MAX_CC ) : ?>
				<a class="em-add" href="<?php echo esc_url( SiteStaffr_App_Emails::url( 'add' ) ); ?>"><?php echo $sitestaffr_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Add someone', 'sitestaffr' ); ?></a>
			<?php endif; ?>
		</div>

		<?php foreach ( $emails['groups'] as $sitestaffr_group => $sitestaffr_group_label ) : ?>
			<p class="em-k"><span><?php echo esc_html( $sitestaffr_group_label ); ?></span></p>
			<div class="lp-card">
				<?php foreach ( $emails['events'] as $sitestaffr_key => $sitestaffr_info ) : ?>
					<?php
					if ( $sitestaffr_group !== $sitestaffr_info['group'] ) {
						continue;
					}
					?>
					<a class="em-mail" href="<?php echo esc_url( SiteStaffr_App_Emails::url( $sitestaffr_key ) ); ?>">
						<span class="lp-row-text"><b><?php echo esc_html( $sitestaffr_info['label'] ); ?></b><small><?php echo $sitestaffr_summary( $sitestaffr_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></small></span>
						<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
<?php endif; ?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-bottom.php'; ?>
