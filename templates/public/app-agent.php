<?php
/**
 * The SiteStaffr App's Agent tab (plugin #656; Agent round 1, mockups 2, 3, 4 and 5): the tab, and
 * the screens its rows open (Hours, Questions, Add an answer, What it knows, and adding or changing
 * one fact or instruction).
 *
 * Every form posts one App action through SiteStaffr_App::dispatch() with this pass's app_csrf for
 * it. Visitors' questions, facts and instructions are text people typed: every value is escaped.
 *
 * Expects (from SiteStaffr_App_Agent::show()): $screen, $agent (SiteStaffr_App_Agent::data()),
 * $chrome (SiteStaffr_Leads_Page::agent_chrome()), $error, $saved.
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

$sitestaffr_tab = (string) $chrome['agent_url'];

/**
 * A screen's address on this tab.
 *
 * @param array $args Query values.
 * @return string
 */
$sitestaffr_url = static function ( array $args ) use ( $sitestaffr_tab ) {
	return add_query_arg( $args, $sitestaffr_tab );
};

/**
 * Opens a pass-gated form: the action, then this pass's app_csrf for it.
 *
 * @param string $action App action.
 * @param string $class  Form class.
 */
$sitestaffr_form_open = static function ( $action, $class = 'ag-form' ) use ( $sitestaffr_tab ) {
	echo '<form class="' . esc_attr( $class ) . '" method="post" action="' . esc_url( $sitestaffr_tab ) . '">';
	echo '<input type="hidden" name="app_action" value="' . esc_attr( $action ) . '">';
	echo SiteStaffr_App::csrf_field( $action ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- csrf_field() escapes its value.
};

/** The back link to the tab, or to What it knows. */
$sitestaffr_back = static function ( $to = '' ) use ( $sitestaffr_icon, $sitestaffr_tab, $sitestaffr_url ) {
	$href  = '' === $to ? $sitestaffr_tab : $sitestaffr_url( array( 'view' => $to ) );
	$label = 'knows' === $to ? __( 'What it knows', 'sitestaffr' ) : ( 'questions' === $to ? __( 'Questions', 'sitestaffr' ) : __( 'Agent', 'sitestaffr' ) );
	echo '<a class="ag-back" href="' . esc_url( $href ) . '">' . $sitestaffr_icon( 'arrow' ) . esc_html( $label ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
};

/** The line that says what a change did, and a refusal in wp-admin's words. */
$sitestaffr_status = static function () use ( $saved, $error, $sitestaffr_icon ) {
	if ( '' !== $error ) {
		echo '<p class="ag-error" role="alert">' . esc_html( $error ) . '</p>';
	} elseif ( '' !== $saved ) {
		echo '<p class="ag-saved" role="status">' . $sitestaffr_icon( 'check' ) . esc_html( $saved ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}
};

include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-top.php';
?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-down" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
	<symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
	<symbol id="i-book" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/></symbol>
	<symbol id="i-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></symbol>
	<symbol id="i-doc" viewBox="0 0 24 24"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h5"/></symbol>
	<symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></symbol>
	<symbol id="i-help" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17h.01"/></symbol>
</svg>
<?php if ( 'hours' === $screen ) : ?>
	<?php
	$sitestaffr_hours = $agent['hours']['form'];
	$sitestaffr_times = SiteStaffr_App_Agent::times();
	?>
		<?php $sitestaffr_back(); ?>
		<h1 class="ag-h1"><?php esc_html_e( 'Hours', 'sitestaffr' ); ?></h1>
		<p class="ag-lead"><?php esc_html_e( "When you're closed, your agent says so and takes a message.", 'sitestaffr' ); ?></p>
		<?php $sitestaffr_status(); ?>
		<?php if ( '' !== $sitestaffr_hours['unread'] ) : ?>
			<p class="ag-was">
				<?php
				/* translators: %s: the hours as they were typed in WordPress. */
				echo esc_html( sprintf( __( 'Your hours are saved as "%s". Saving here replaces them.', 'sitestaffr' ), $sitestaffr_hours['unread'] ) );
				?>
			</p>
		<?php endif; ?>
		<?php $sitestaffr_form_open( 'save_hours', 'ag-form ag-hours' ); ?>
			<div class="lp-filters ag-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'Hours', 'sitestaffr' ); ?>">
				<input type="radio" class="ag-pick" id="ag-mode-set" name="mode" value="set"<?php checked( 'always' !== $sitestaffr_hours['mode'] ); ?>>
				<label class="lp-filter" for="ag-mode-set"><?php esc_html_e( 'Set hours', 'sitestaffr' ); ?></label>
				<input type="radio" class="ag-pick" id="ag-mode-always" name="mode" value="always"<?php checked( 'always' === $sitestaffr_hours['mode'] ); ?>>
				<label class="lp-filter" for="ag-mode-always"><?php esc_html_e( 'Open 24/7', 'sitestaffr' ); ?></label>
			</div>
			<div class="lp-card ag-days">
				<?php foreach ( SiteStaffr_App_Agent::DAYS as $sitestaffr_key => $sitestaffr_name ) : ?>
					<?php $sitestaffr_day = $sitestaffr_hours['days'][ $sitestaffr_key ]; ?>
					<div class="ag-day">
						<b><?php echo esc_html( $sitestaffr_name ); ?></b>
						<?php /* translators: %s: short day name, e.g. "Mon". */ ?>
						<input type="checkbox" class="ag-sw" role="switch" name="open[<?php echo esc_attr( $sitestaffr_key ); ?>]" value="1" aria-label="<?php echo esc_attr( sprintf( __( 'Open on %s', 'sitestaffr' ), $sitestaffr_name ) ); ?>"<?php checked( $sitestaffr_day['open'] ); ?>>
						<span class="ag-times">
							<?php foreach ( array( 'start', 'end' ) as $sitestaffr_i => $sitestaffr_edge ) : ?>
								<?php if ( 1 === $sitestaffr_i ) : ?>
									<span><?php esc_html_e( 'to', 'sitestaffr' ); ?></span>
								<?php endif; ?>
								<?php
								$sitestaffr_value   = (string) $sitestaffr_day[ $sitestaffr_edge ];
								$sitestaffr_options = in_array( $sitestaffr_value, $sitestaffr_times, true ) ? $sitestaffr_times : array_merge( array( $sitestaffr_value ), $sitestaffr_times );
								$sitestaffr_label   = 'start' === $sitestaffr_edge
									/* translators: %s: short day name. */
									? sprintf( __( '%s opens at', 'sitestaffr' ), $sitestaffr_name )
									/* translators: %s: short day name. */
									: sprintf( __( '%s closes at', 'sitestaffr' ), $sitestaffr_name );
								?>
								<span class="ag-sel">
									<select name="<?php echo esc_attr( $sitestaffr_edge . '[' . $sitestaffr_key . ']' ); ?>" aria-label="<?php echo esc_attr( $sitestaffr_label ); ?>">
										<?php foreach ( $sitestaffr_options as $sitestaffr_time ) : ?>
											<option value="<?php echo esc_attr( $sitestaffr_time ); ?>"<?php selected( $sitestaffr_time, $sitestaffr_value ); ?>><?php echo esc_html( $sitestaffr_time ); ?></option>
										<?php endforeach; ?>
									</select>
									<?php echo $sitestaffr_icon( 'down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
								</span>
							<?php endforeach; ?>
						</span>
						<span class="ag-closed"><?php esc_html_e( 'Closed', 'sitestaffr' ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
			<p class="lp-card ag-always"><?php esc_html_e( 'Your agent answers any time, day or night.', 'sitestaffr' ); ?></p>
			<?php if ( '' !== $agent['hours']['tz'] ) : ?>
				<?php /* translators: %s: time zone, e.g. "Mountain Time". */ ?>
				<p class="ag-tz"><?php echo esc_html( sprintf( __( 'Times are in %s.', 'sitestaffr' ), $agent['hours']['tz'] ) ); ?></p>
			<?php else : ?>
				<p class="ag-tz"><?php esc_html_e( 'Your site has no time zone yet. Pick one in WordPress so these times are right.', 'sitestaffr' ); ?></p>
			<?php endif; ?>
			<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Save hours', 'sitestaffr' ); ?></button>
		</form>
		<p class="ag-note"><?php esc_html_e( 'Closed for a holiday? Use Tell it something new.', 'sitestaffr' ); ?></p>

<?php elseif ( 'contact' === $screen ) : ?>
	<?php
	$sitestaffr_contact = $agent['contact'];
	$sitestaffr_choices = array(
		'phone'       => array( __( 'Phone number', 'sitestaffr' ), __( "If they'd rather not, it asks for an email.", 'sitestaffr' ) ),
		'phone_email' => array( __( 'Phone number and email', 'sitestaffr' ), __( 'It asks for both before it wraps up.', 'sitestaffr' ) ),
		'email'       => array( __( 'Email', 'sitestaffr' ), __( "If they'd rather not, it asks for a phone number.", 'sitestaffr' ) ),
	);
	?>
		<?php $sitestaffr_back(); ?>
		<h1 class="ag-h1"><?php esc_html_e( 'Contact details', 'sitestaffr' ); ?></h1>
		<p class="ag-lead"><?php esc_html_e( 'What your agent gets before it wraps up. It always asks for a name.', 'sitestaffr' ); ?></p>
		<?php $sitestaffr_status(); ?>
		<?php if ( ! empty( $sitestaffr_contact['off'] ) ) : ?>
			<p class="ag-was"><?php esc_html_e( "Your agent doesn't ask for contact details now. Pick one to turn it on.", 'sitestaffr' ); ?></p>
		<?php endif; ?>
		<?php $sitestaffr_form_open( 'save_contact_details', 'ag-form ag-contact' ); ?>
			<div class="lp-card ag-list ag-opts" role="radiogroup" aria-label="<?php esc_attr_e( 'Contact details', 'sitestaffr' ); ?>">
				<?php foreach ( $sitestaffr_choices as $sitestaffr_value => $sitestaffr_words ) : ?>
					<label class="ag-opt">
						<input type="radio" class="ag-pick" name="choice" value="<?php echo esc_attr( $sitestaffr_value ); ?>"<?php checked( $sitestaffr_value, $sitestaffr_contact['choice'] ); ?>>
						<span class="ag-dot" aria-hidden="true"></span>
						<span class="lp-row-text"><b><?php echo esc_html( $sitestaffr_words[0] ); ?></b><small><?php echo esc_html( $sitestaffr_words[1] ); ?></small></span>
					</label>
				<?php endforeach; ?>
			</div>
			<button type="submit" class="lp-btn lp-wide ag-save"><?php esc_html_e( 'Save', 'sitestaffr' ); ?></button>
		</form>
		<p class="ag-note"><?php esc_html_e( "A visitor can always say no. Your agent accepts it and doesn't ask again.", 'sitestaffr' ); ?></p>
		<p class="ag-note"><?php esc_html_e( "Buttons with their own form ask that form's questions. Turning this off is in WordPress.", 'sitestaffr' ); ?></p>

<?php elseif ( 'questions' === $screen ) : ?>
		<?php $sitestaffr_back(); ?>
		<h1 class="ag-h1"><?php esc_html_e( "Questions it couldn't answer", 'sitestaffr' ); ?></h1>
		<p class="ag-lead"><?php esc_html_e( 'From the last seven days. Answer one and your agent uses it from the next conversation.', 'sitestaffr' ); ?></p>
		<?php $sitestaffr_status(); ?>
		<?php if ( ! $agent['questions'] ) : ?>
			<p class="lp-card ag-empty"><?php esc_html_e( 'Nothing waiting.', 'sitestaffr' ); ?></p>
		<?php else : ?>
			<div class="ag-stack">
				<?php foreach ( $agent['questions'] as $sitestaffr_q ) : ?>
					<div class="lp-card ag-q">
						<b><?php echo esc_html( $sitestaffr_q['text'] ); ?></b>
						<small><?php echo esc_html( SiteStaffr_App_Agent::asked_line( $sitestaffr_q ) ); ?></small>
						<div class="ag-acts">
							<a class="lp-btn lp-small" href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'answer', 'question' => $sitestaffr_q['hash'] ) ) ); ?>"><?php esc_html_e( 'Add an answer', 'sitestaffr' ); ?></a>
							<?php $sitestaffr_form_open( 'dismiss_question' ); ?>
								<input type="hidden" name="question" value="<?php echo esc_attr( $sitestaffr_q['hash'] ); ?>">
								<button type="submit" class="ag-quiet"><?php esc_html_e( 'Not needed', 'sitestaffr' ); ?></button>
							</form>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

<?php elseif ( 'answer' === $screen ) : ?>
	<?php $sitestaffr_q = $agent['question']; ?>
		<?php $sitestaffr_back( 'questions' ); ?>
		<h1 class="ag-h1"><?php esc_html_e( 'Add an answer', 'sitestaffr' ); ?></h1>
		<div class="ag-quote">
			<b><?php echo esc_html( $sitestaffr_q['text'] ); ?></b>
			<small><?php echo esc_html( SiteStaffr_App_Agent::asked_line( $sitestaffr_q ) ); ?></small>
		</div>
		<?php $sitestaffr_status(); ?>
		<?php $sitestaffr_form_open( 'answer_question', 'lp-card ag-form ag-box' ); ?>
			<input type="hidden" name="question" value="<?php echo esc_attr( $sitestaffr_q['hash'] ); ?>">
			<div class="ag-field">
				<label for="ag-title"><?php esc_html_e( 'Title', 'sitestaffr' ); ?></label>
				<input id="ag-title" class="ag-input" type="text" name="title" maxlength="<?php echo esc_attr( (string) SiteStaffr_Manual_Knowledge::TITLE_MAX ); ?>" value="<?php echo esc_attr( isset( $agent['form']['title'] ) ? (string) $agent['form']['title'] : SiteStaffr_Manual_Knowledge::title_from( $sitestaffr_q['text'] ) ); ?>">
			</div>
			<div class="ag-field">
				<label for="ag-answer"><?php esc_html_e( 'Your answer', 'sitestaffr' ); ?></label>
				<textarea id="ag-answer" class="ag-input" name="text" required><?php echo esc_textarea( isset( $agent['form']['text'] ) ? (string) $agent['form']['text'] : '' ); ?></textarea>
			</div>
			<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Save answer', 'sitestaffr' ); ?></button>
		</form>
		<p class="ag-note"><?php esc_html_e( 'Your agent uses it from the next conversation. It shows under What it knows, where you can change it.', 'sitestaffr' ); ?></p>

<?php elseif ( 'knows' === $screen ) : ?>
	<?php
	$sitestaffr_knows = $agent['knows'];
	$sitestaffr_rules = $sitestaffr_knows['rules'];
	$sitestaffr_limit = (int) $sitestaffr_knows['limit'];
	?>
		<?php $sitestaffr_back(); ?>
		<h1 class="ag-h1"><?php esc_html_e( 'What it knows', 'sitestaffr' ); ?></h1>
		<p class="ag-lead"><?php esc_html_e( "Your agent answers from these, and says so when it doesn't know.", 'sitestaffr' ); ?></p>
		<?php $sitestaffr_status(); ?>

		<p class="ag-k"><span><?php esc_html_e( 'Facts you added', 'sitestaffr' ); ?></span><a href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'note', 'kind' => 'fact' ) ) ); ?>"><?php esc_html_e( 'Add a fact', 'sitestaffr' ); ?></a></p>
		<div class="lp-card ag-list">
			<?php if ( ! $sitestaffr_knows['facts'] ) : ?>
				<div class="ag-know"><span class="lp-row-text"><p><?php esc_html_e( 'None yet. Add one when your agent should know something your website doesn\'t say.', 'sitestaffr' ); ?></p></span></div>
			<?php endif; ?>
			<?php foreach ( $sitestaffr_knows['facts'] as $sitestaffr_fact ) : ?>
				<div class="ag-know">
					<?php echo $sitestaffr_icon( 'book' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					<span class="lp-row-text"><b><?php echo esc_html( $sitestaffr_fact['title'] ); ?></b><p><?php echo esc_html( $sitestaffr_fact['text'] ); ?></p></span>
					<a class="ag-act" href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'note', 'kind' => 'fact', 'id' => $sitestaffr_fact['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'sitestaffr' ); ?></a>
				</div>
			<?php endforeach; ?>
		</div>
		<?php if ( $sitestaffr_knows['total'] > count( $sitestaffr_knows['facts'] ) ) : ?>
			<?php /* translators: 1: facts listed, 2: all facts. */ ?>
			<p class="ag-note"><?php echo esc_html( sprintf( __( 'Showing the newest %1$d of %2$d.', 'sitestaffr' ), count( $sitestaffr_knows['facts'] ), $sitestaffr_knows['total'] ) ); ?></p>
		<?php endif; ?>

		<?php if ( $sitestaffr_limit > 0 || $sitestaffr_rules ) : ?>
			<p class="ag-k">
				<span>
					<?php
					echo esc_html(
						$sitestaffr_limit > 0
							/* translators: 1: instructions saved, 2: the plan's allowance. */
							? sprintf( __( 'How it should act · %1$d of %2$d', 'sitestaffr' ), count( $sitestaffr_rules ), $sitestaffr_limit )
							: __( 'How it should act', 'sitestaffr' )
					);
					?>
				</span>
				<?php if ( count( $sitestaffr_rules ) < $sitestaffr_limit ) : ?>
					<a href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'note', 'kind' => 'rule' ) ) ); ?>"><?php esc_html_e( 'Add one', 'sitestaffr' ); ?></a>
				<?php endif; ?>
			</p>
			<div class="lp-card ag-list">
				<?php if ( ! $sitestaffr_rules ) : ?>
					<div class="ag-know"><span class="lp-row-text"><p><?php esc_html_e( 'None yet. Tell it how to act, like "Ask for the best time to reach them."', 'sitestaffr' ); ?></p></span></div>
				<?php endif; ?>
				<?php foreach ( $sitestaffr_rules as $sitestaffr_rule ) : ?>
					<div class="ag-know">
						<?php echo $sitestaffr_icon( 'chat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
						<span class="lp-row-text">
							<b class="ag-rule"><?php echo esc_html( $sitestaffr_rule['text'] ); ?></b>
							<?php if ( empty( $sitestaffr_rule['enabled'] ) ) : ?>
								<small><?php esc_html_e( 'Switched off', 'sitestaffr' ); ?></small>
							<?php endif; ?>
						</span>
						<a class="ag-act" href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'note', 'kind' => 'rule', 'id' => $sitestaffr_rule['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'sitestaffr' ); ?></a>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<p class="ag-k"><span><?php esc_html_e( 'Your website', 'sitestaffr' ); ?></span></p>
		<div class="lp-card ag-list">
			<div class="lp-row">
				<?php echo $sitestaffr_icon( 'globe' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="lp-row-text">
					<?php /* translators: %d: pages the agent has read. */ ?>
					<b><?php echo esc_html( sprintf( _n( '%d page', '%d pages', $sitestaffr_knows['pages'], 'sitestaffr' ), $sitestaffr_knows['pages'] ) ); ?></b>
					<small>
						<?php
						if ( $sitestaffr_knows['reading'] ) {
							esc_html_e( 'Reading your changed pages now', 'sitestaffr' );
						} elseif ( $sitestaffr_knows['changed'] > 0 ) {
							/* translators: %d: pages changed since the agent read them. */
							echo esc_html( sprintf( _n( '%d changed since it read them', '%d changed since it read them', $sitestaffr_knows['changed'], 'sitestaffr' ), $sitestaffr_knows['changed'] ) );
						} else {
							esc_html_e( 'Up to date', 'sitestaffr' );
						}
						?>
					</small>
				</span>
				<?php if ( ! $sitestaffr_knows['reading'] && $sitestaffr_knows['changed'] > 0 ) : ?>
					<?php $sitestaffr_form_open( 'read_again' ); ?>
						<button type="submit" class="ag-act"><?php esc_html_e( 'Read again', 'sitestaffr' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<p class="ag-note"><?php esc_html_e( 'Which pages it reads is set in WordPress.', 'sitestaffr' ); ?></p>

<?php elseif ( 'note' === $screen ) : ?>
	<?php
	$sitestaffr_note = $agent['note'];
	$sitestaffr_rule = 'rule' === $sitestaffr_note['kind'];
	$sitestaffr_new  = '' === $sitestaffr_note['id'];
	if ( $sitestaffr_rule ) {
		$sitestaffr_h1 = $sitestaffr_new ? __( 'Add an instruction', 'sitestaffr' ) : __( 'Change an instruction', 'sitestaffr' );
	} else {
		$sitestaffr_h1 = $sitestaffr_new ? __( 'Tell it something new', 'sitestaffr' ) : __( 'Change a fact', 'sitestaffr' );
	}
	?>
		<?php $sitestaffr_back( 'knows' ); ?>
		<h1 class="ag-h1"><?php echo esc_html( $sitestaffr_h1 ); ?></h1>
		<p class="ag-lead">
			<?php
			$sitestaffr_rule
				? esc_html_e( 'How your agent should act in every conversation.', 'sitestaffr' )
				: esc_html_e( 'Something your agent should know, like holiday hours or a service your website doesn\'t list.', 'sitestaffr' );
			?>
		</p>
		<?php $sitestaffr_status(); ?>
		<?php $sitestaffr_form_open( 'add_note', 'lp-card ag-form ag-box' ); ?>
			<input type="hidden" name="kind" value="<?php echo esc_attr( $sitestaffr_note['kind'] ); ?>">
			<?php if ( ! $sitestaffr_new ) : ?>
				<input type="hidden" name="id" value="<?php echo esc_attr( $sitestaffr_note['id'] ); ?>">
			<?php endif; ?>
			<?php if ( ! $sitestaffr_rule ) : ?>
				<div class="ag-field">
					<label for="ag-title"><?php esc_html_e( 'Title', 'sitestaffr' ); ?></label>
					<input id="ag-title" class="ag-input" type="text" name="title" maxlength="<?php echo esc_attr( (string) SiteStaffr_Manual_Knowledge::TITLE_MAX ); ?>" value="<?php echo esc_attr( $sitestaffr_note['title'] ); ?>" placeholder="<?php esc_attr_e( 'Holiday hours', 'sitestaffr' ); ?>">
				</div>
			<?php endif; ?>
			<div class="ag-field">
				<label for="ag-text"><?php $sitestaffr_rule ? esc_html_e( 'Instruction', 'sitestaffr' ) : esc_html_e( 'What it should know', 'sitestaffr' ); ?></label>
				<textarea id="ag-text" class="ag-input" name="text" required<?php echo $sitestaffr_rule ? ' maxlength="' . esc_attr( (string) SiteStaffr_Admin::CUSTOM_INSTRUCTION_MAX_LENGTH ) . '"' : ''; ?>><?php echo esc_textarea( $sitestaffr_note['text'] ); ?></textarea>
				<?php if ( $sitestaffr_rule ) : ?>
					<?php /* translators: %d: most characters an instruction can have. */ ?>
					<small class="ag-count"><?php echo esc_html( sprintf( __( 'Up to %d characters', 'sitestaffr' ), SiteStaffr_Admin::CUSTOM_INSTRUCTION_MAX_LENGTH ) ); ?></small>
				<?php endif; ?>
			</div>
			<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Save', 'sitestaffr' ); ?></button>
		</form>
		<?php if ( ! $sitestaffr_new ) : ?>
			<?php $sitestaffr_form_open( 'remove_note', 'ag-form ag-remove' ); ?>
				<input type="hidden" name="kind" value="<?php echo esc_attr( $sitestaffr_note['kind'] ); ?>">
				<input type="hidden" name="id" value="<?php echo esc_attr( $sitestaffr_note['id'] ); ?>">
				<button type="submit" class="ag-quiet"><?php esc_html_e( 'Remove', 'sitestaffr' ); ?></button>
			</form>
		<?php endif; ?>
		<p class="ag-note"><?php esc_html_e( 'Your agent uses it from the next conversation.', 'sitestaffr' ); ?></p>

<?php else : ?>
	<?php
	$sitestaffr_questions = $agent['questions'];
	$sitestaffr_post      = $agent['post'];
	$sitestaffr_knows     = $agent['knows'];
	$sitestaffr_emails    = $agent['emails'];
	?>
		<?php $sitestaffr_status(); ?>
		<?php if ( $sitestaffr_questions || $sitestaffr_post ) : ?>
			<p class="ag-k is-first"><span><?php esc_html_e( 'Needs you', 'sitestaffr' ); ?></span></p>
			<div class="lp-card ag-list ag-needs">
				<?php if ( $sitestaffr_questions ) : ?>
					<a class="lp-row" href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'questions' ) ) ); ?>">
						<span class="lp-av"><?php echo esc_html( (string) count( $sitestaffr_questions ) ); ?></span>
						<span class="lp-row-text">
							<b><?php echo esc_html( _n( "Question it couldn't answer", "Questions it couldn't answer", count( $sitestaffr_questions ), 'sitestaffr' ) ); ?></b>
							<small><?php echo esc_html( $sitestaffr_questions[0]['text'] ); ?></small>
						</span>
						<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					</a>
				<?php endif; ?>
				<?php if ( $sitestaffr_post ) : ?>
					<?php $sitestaffr_tag = '' !== $sitestaffr_post['url'] ? 'a' : 'div'; ?>
					<<?php echo esc_attr( $sitestaffr_tag ); ?> class="lp-row"<?php echo 'a' === $sitestaffr_tag ? ' href="' . esc_url( $sitestaffr_post['url'] ) . '"' : ''; ?>>
						<span class="lp-av"><?php echo esc_html( (string) $sitestaffr_post['count'] ); ?></span>
						<span class="lp-row-text">
							<b><?php echo esc_html( _n( 'Blog post to review', 'Blog posts to review', $sitestaffr_post['count'], 'sitestaffr' ) ); ?></b>
							<?php if ( '' !== $sitestaffr_post['title'] ) : ?>
								<small><?php echo esc_html( $sitestaffr_post['title'] ); ?></small>
							<?php endif; ?>
						</span>
						<?php if ( 'a' === $sitestaffr_tag ) : ?>
							<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
						<?php endif; ?>
					</<?php echo esc_attr( $sitestaffr_tag ); ?>>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<p class="ag-k<?php echo ( $sitestaffr_questions || $sitestaffr_post ) ? '' : ' is-first'; ?>"><span><?php esc_html_e( 'Your agent', 'sitestaffr' ); ?></span></p>
		<div class="lp-card ag-list">
			<a class="lp-row" href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'hours' ) ) ); ?>">
				<?php echo $sitestaffr_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="lp-row-text"><b><?php esc_html_e( 'Hours', 'sitestaffr' ); ?></b><small><?php echo esc_html( $agent['hours']['line'] ); ?></small></span>
				<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			</a>
			<a class="lp-row" href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'knows' ) ) ); ?>">
				<?php echo $sitestaffr_icon( 'book' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="lp-row-text">
					<b><?php esc_html_e( 'What it knows', 'sitestaffr' ); ?></b>
					<small>
						<?php
						echo esc_html(
							implode(
								', ',
								array(
									/* translators: %d: facts the owner added. */
									sprintf( _n( '%d fact', '%d facts', $sitestaffr_knows['facts'], 'sitestaffr' ), $sitestaffr_knows['facts'] ),
									/* translators: %d: instructions the owner added. */
									sprintf( _n( '%d instruction', '%d instructions', $sitestaffr_knows['rules'], 'sitestaffr' ), $sitestaffr_knows['rules'] ),
									/* translators: %d: pages the agent read. */
									sprintf( _n( '%d page', '%d pages', $sitestaffr_knows['pages'], 'sitestaffr' ), $sitestaffr_knows['pages'] ),
								)
							)
						);
						?>
					</small>
				</span>
				<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			</a>
			<a class="lp-row" href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'contact' ) ) ); ?>">
				<?php echo $sitestaffr_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="lp-row-text"><b><?php esc_html_e( 'Contact details', 'sitestaffr' ); ?></b><small><?php echo esc_html( $agent['contact']['value'] ); ?></small></span>
				<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			</a>
			<?php // Read-only here: how the widget answers is set in WordPress (Widget & Button). ?>
			<div class="lp-row">
				<?php echo $sitestaffr_icon( 'chat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="lp-row-text"><b><?php esc_html_e( 'Answers by', 'sitestaffr' ); ?></b><small><?php echo esc_html( $agent['mode'] ); ?></small></span>
			</div>
			<?php // Opens the Emails screen (plugin #658): who gets which email. ?>
			<a class="lp-row" href="<?php echo esc_url( add_query_arg( 'tab', 'emails', $sitestaffr_tab ) ); ?>">
				<?php echo $sitestaffr_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				<span class="lp-row-text">
					<b><?php esc_html_e( 'Emails', 'sitestaffr' ); ?></b>
					<small>
						<?php
						if ( ! $sitestaffr_emails ) {
							esc_html_e( 'No one yet', 'sitestaffr' );
						} elseif ( 1 === count( $sitestaffr_emails ) ) {
							echo esc_html( $sitestaffr_emails[0] );
						} else {
							/* translators: 1: an email address, 2: how many more. */
							echo esc_html( sprintf( _n( '%1$s and %2$d more', '%1$s and %2$d more', count( $sitestaffr_emails ) - 1, 'sitestaffr' ), $sitestaffr_emails[0], count( $sitestaffr_emails ) - 1 ) );
						}
						?>
					</small>
				</span>
				<?php echo $sitestaffr_icon( 'arrow', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
			</a>
		</div>
		<a class="lp-btn lp-ghost lp-wide ag-new" href="<?php echo esc_url( $sitestaffr_url( array( 'view' => 'note', 'kind' => 'fact' ) ) ); ?>"><?php echo $sitestaffr_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php esc_html_e( 'Tell it something new', 'sitestaffr' ); ?></a>
<?php endif; ?>
<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/leads-app-bottom.php'; ?>
