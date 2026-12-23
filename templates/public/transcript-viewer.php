<?php
/**
 * The shared conversation page (no login), outside-WordPress round 1 number 5 (plugin #535).
 *
 * Opened from Copy share link, from "Read the full conversation" on the leads app and from
 * issue reports. The person, their phone and email and what they asked come first, then
 * the conversation, in the leads app's page family (lp-*). Read-only: the link can be
 * forwarded outside the team, so there is no follow-up button.
 *
 * Variables available (set by SiteStaffr_Transcript_Viewer):
 *   $call                    - Call record object
 *   $sitestaffr_transcripts  - Array of transcript message objects
 *   $person                  - name, phone, tel, email
 *   $recap                   - narrative, followup (SiteStaffr_Leads_Page::recap_parts)
 *   $formatted_date          - "Today 6:38 PM"
 *   $formatted_duration      - "2 min 20 s"
 *   $is_voice                - Voice chat rather than text chat
 *   $how_label, $how_icon    - "Form", "Text chat" or "Voice chat" and its sprite id (#466)
 *   $is_form                 - Sent from a form on a page (#466)
 *   $ended_label             - "your agent wrapped up", or ''
 *   $source_page_title       - The page the conversation started on, or ''
 *   $business_name           - Business name from settings
 *   $link_until              - The date the link stops working, or '' for a legacy link
 *   $paper                   - logo, address, when, printed (SiteStaffr_Transcript_Viewer::paper)
 *   $back_url                - Optional: the App's All conversations to go back to (plugin #655)
 *
 * On paper (#643) the page takes the letterhead every owner PDF shares: the business's logo,
 * "Conversation" with the date and the site, the name as the title, the contact details and
 * the recap side by side, then the conversation, which runs on from page 1 instead of jumping
 * whole to page 2. The screen's header, person card, buttons and link note stay off paper.
 *
 * @since      1.2.0
 * @package    SiteStaffr
 * @subpackage SiteStaffr/templates/public
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_name       = '' !== $person['name'] ? $person['name'] : __( 'Visitor', 'sitestaffr' );
$sitestaffr_page_title = ( '' !== (string) $business_name ? $business_name . ' — ' : '' )
	/* translators: %s: the visitor's name. */
	. sprintf( __( 'Conversation with %s', 'sitestaffr' ), $sitestaffr_name );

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

// A form's answers (#466): the recap's own list is dropped by recap_parts(), so they are drawn
// from the stored submission. Empty for a chat.
$sitestaffr_answers = SiteStaffr_Leads_Page::form_answers( $call );

// Opened inside the SiteStaffr App (plugin #655): a way back to the list it came from, and
// none of the site's head scripts (see $in_app below).
$sitestaffr_back   = isset( $back_url ) ? (string) $back_url : '';
$sitestaffr_in_app = ! empty( $in_app );
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<title><?php echo esc_html( $sitestaffr_page_title ); ?></title>
	<?php
	if ( $sitestaffr_in_app ) {
		// Inside the App the address carries the token and the pass proof: no wp_head(), so no
		// tag manager, analytics or session replay sees it. Only this page's own styles.
		wp_print_styles( array( 'sitestaffr-fonts', 'sitestaffr-leads-page', SiteStaffr_Paper::HANDLE, 'sitestaffr-conversation-share' ) );
	} else {
		wp_head();
	}
	?>
</head>
<body class="sitestaffr-lp">
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
	<symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></symbol>
	<symbol id="i-mail" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/></symbol>
	<symbol id="i-mic" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1M12 18v4M8 22h8"/></symbol>
	<symbol id="i-chat" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></symbol>
	<symbol id="i-form" viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/></symbol>
	<symbol id="i-print" viewBox="0 0 24 24"><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></symbol>
	<symbol id="i-copy" viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></symbol>
</svg>

<main class="lp-app">
	<header class="r-head r-paper-only">
		<div class="r-logo">
			<?php if ( '' !== $paper['logo'] ) : ?>
				<img src="<?php echo esc_url( $paper['logo'] ); ?>" alt="<?php echo esc_attr( $business_name ); ?>">
			<?php else : ?>
				<span class="r-wordmark"><?php echo esc_html( $business_name ); ?></span>
			<?php endif; ?>
		</div>
		<div class="r-period">
			<b><?php esc_html_e( 'Conversation', 'sitestaffr' ); ?></b>
			<?php if ( '' !== $paper['when'] ) : ?>
				<?php echo esc_html( $paper['when'] ); ?><br>
			<?php endif; ?>
			<?php echo esc_html( $paper['address'] ); ?>
		</div>
	</header>
	<h1 class="r-h1 r-paper-only"><?php echo esc_html( $sitestaffr_name ); ?></h1>
	<p class="r-sub r-paper-only">
		<span><?php echo esc_html( $how_label ); ?></span>
		<?php if ( '' !== $formatted_duration ) : ?>
			<span><?php echo esc_html( $formatted_duration ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $source_page_title ) : ?>
			<?php /* translators: %s: title of the page the visitor started on. */ ?>
			<span><?php echo esc_html( sprintf( __( 'Started on the %s page', 'sitestaffr' ), $source_page_title ) ); ?></span>
		<?php endif; ?>
	</p>
	<?php $sitestaffr_has_contact = '' !== $person['phone'] || '' !== $person['email']; ?>
	<div class="r-grid cv-paper-person r-paper-only<?php echo $sitestaffr_has_contact ? '' : ' is-one'; ?>">
		<?php if ( $sitestaffr_has_contact ) : ?>
			<section class="r-panel">
				<h2><?php esc_html_e( 'Contact', 'sitestaffr' ); ?></h2>
				<dl class="r-dl">
					<?php if ( '' !== $person['phone'] ) : ?>
						<dt><?php esc_html_e( 'Phone', 'sitestaffr' ); ?></dt><dd><?php echo esc_html( $person['phone'] ); ?></dd>
					<?php endif; ?>
					<?php if ( '' !== $person['email'] ) : ?>
						<dt><?php esc_html_e( 'Email', 'sitestaffr' ); ?></dt><dd><?php echo esc_html( $person['email'] ); ?></dd>
					<?php endif; ?>
				</dl>
			</section>
		<?php endif; ?>
		<section class="r-panel">
			<h2><?php esc_html_e( 'Recap', 'sitestaffr' ); ?></h2>
			<p><?php echo esc_html( '' !== $recap['narrative'] ? $recap['narrative'] : __( 'No summary for this conversation yet.', 'sitestaffr' ) ); ?></p>
			<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/form-answers.php'; ?>
			<?php if ( '' !== $recap['followup'] ) : ?>
				<p><b><?php esc_html_e( 'Suggested follow-up:', 'sitestaffr' ); ?></b> <?php echo esc_html( $recap['followup'] ); ?></p>
			<?php endif; ?>
		</section>
	</div>

	<?php if ( '' !== $sitestaffr_back ) : ?>
		<p class="cv-back r-screen-only"><a href="<?php echo esc_url( $sitestaffr_back ); ?>">&larr; <?php esc_html_e( 'All conversations', 'sitestaffr' ); ?></a></p>
	<?php endif; ?>
	<header class="lp-head r-screen-only">
		<span class="lp-mark" aria-hidden="true"><?php echo esc_html( SiteStaffr_Leads_Page::initials( '' !== (string) $business_name ? $business_name : 'SiteStaffr' ) ); ?></span>
		<div>
			<b><?php echo esc_html( $business_name ); ?></b>
			<small><?php esc_html_e( 'A conversation from your website’s AI agent', 'sitestaffr' ); ?></small>
		</div>
	</header>

	<div class="cv-col">
		<article class="lp-card cv-person r-screen-only">
			<div class="lp-meta">
				<span class="lp-chan">
					<?php echo $sitestaffr_icon( $how_icon, 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					<?php echo esc_html( $how_label ); ?>
					<?php echo SiteStaffr_Form_Submissions::unverified_chip( $call ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the chip escapes every string it writes. ?>
				</span>
				<?php if ( '' !== $formatted_date ) : ?>
					<span><?php echo esc_html( $formatted_date ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $formatted_duration ) : ?>
					<span><?php echo esc_html( '· ' . $formatted_duration ); ?></span>
				<?php endif; ?>
			</div>

			<h1 class="lp-name"><?php echo esc_html( $sitestaffr_name ); ?></h1>

			<?php if ( '' !== $person['tel'] || '' !== $person['email'] ) : ?>
				<div class="cv-contact">
					<?php if ( '' !== $person['tel'] ) : ?>
						<a class="lp-btn" href="<?php echo esc_url( 'tel:' . $person['tel'], array( 'tel' ) ); ?>"><?php echo $sitestaffr_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><?php echo esc_html( $person['phone'] ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $person['email'] ) : ?>
						<a class="lp-btn <?php echo '' !== $person['tel'] ? 'lp-ghost' : ''; ?>" href="<?php echo esc_url( 'mailto:' . $person['email'], array( 'mailto' ) ); ?>"><?php echo $sitestaffr_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span class="lp-ellipsis"><?php echo esc_html( $person['email'] ); ?></span></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="lp-recap">
				<p class="lp-label"><?php esc_html_e( 'What they asked', 'sitestaffr' ); ?></p>
				<p><?php echo esc_html( '' !== $recap['narrative'] ? $recap['narrative'] : __( 'No summary for this conversation yet.', 'sitestaffr' ) ); ?></p>
				<?php include SITESTAFFR_PLUGIN_DIR . 'templates/public/form-answers.php'; ?>
				<?php if ( '' !== $recap['followup'] ) : ?>
					<p class="lp-sugg"><b><?php esc_html_e( 'Suggested follow-up:', 'sitestaffr' ); ?></b> <?php echo esc_html( $recap['followup'] ); ?></p>
				<?php endif; ?>
			</div>
		</article>

		<section class="lp-card cv-talk">
			<h2><?php esc_html_e( 'The conversation', 'sitestaffr' ); ?></h2>
			<?php if ( '' !== $source_page_title ) : ?>
				<div class="lp-meta r-screen-only">
					<?php
					/* translators: %s: title of the page the visitor started on. */
					echo esc_html( sprintf( __( 'Started on the %s page', 'sitestaffr' ), $source_page_title ) );
					?>
				</div>
			<?php endif; ?>

			<?php if ( empty( $sitestaffr_transcripts ) ) : ?>
				<p class="cv-empty"><?php echo $is_form ? esc_html__( 'This came from a form on your site, so there is no conversation. The answers are in the recap.', 'sitestaffr' ) : esc_html__( 'No messages were saved for this conversation.', 'sitestaffr' ); ?></p>
			<?php else : ?>
				<div class="cv-msgs" id="sitestaffr-cv-msgs">
					<?php
					$sitestaffr_eastern = new DateTimeZone( 'America/New_York' );
					foreach ( $sitestaffr_transcripts as $sitestaffr_turn_index => $sitestaffr_transcript ) :
						if ( isset( $sitestaffr_switches[ $sitestaffr_turn_index ] ) ) {
							echo '<p class="cv-ended">' . esc_html( SiteStaffr_Conversation_Thread::switch_label( $sitestaffr_switches[ $sitestaffr_turn_index ] ) ) . '</p>';
						}
						$sitestaffr_is_visitor    = ( 'caller' === $sitestaffr_transcript->speaker );
						$sitestaffr_speaker_label = $sitestaffr_is_visitor ? __( 'Visitor', 'sitestaffr' ) : SiteStaffr_Call_Manager::agent_speaker_label();
						$sitestaffr_msg_time      = '';

						if ( ! empty( $sitestaffr_transcript->timestamp ) ) {
							try {
								$sitestaffr_msg_dt = new DateTime( $sitestaffr_transcript->timestamp, new DateTimeZone( 'UTC' ) );
								$sitestaffr_msg_dt->setTimezone( $sitestaffr_eastern );
								$sitestaffr_msg_time = $sitestaffr_msg_dt->format( 'g:i A' );
							} catch ( Exception $e ) {
								$sitestaffr_msg_time = '';
							}
						}
						?>
						<div class="cv-msg<?php echo $sitestaffr_is_visitor ? '' : ' is-agent'; ?>">
							<small><?php echo esc_html( '' !== $sitestaffr_msg_time ? $sitestaffr_speaker_label . ' · ' . $sitestaffr_msg_time : $sitestaffr_speaker_label ); ?></small>
							<p><?php echo esc_html( stripslashes( $sitestaffr_transcript->message_text ) ); ?></p>
						</div>
					<?php endforeach; ?>
				</div>
				<?php if ( '' !== $ended_label ) : ?>
					<p class="cv-ended">
						<?php
						/* translators: %s: how the conversation ended, e.g. "the visitor left". */
						echo esc_html( sprintf( __( 'Conversation ended: %s', 'sitestaffr' ), $ended_label ) );
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>

			<div class="cv-tools">
				<button type="button" class="cv-tool" data-cv-print><?php echo $sitestaffr_icon( 'print', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span><?php esc_html_e( 'Print or save as PDF', 'sitestaffr' ); ?></span></button>
				<?php if ( ! empty( $sitestaffr_transcripts ) ) : ?>
					<button type="button" class="cv-tool" data-cv-copy data-copied="<?php esc_attr_e( 'Copied', 'sitestaffr' ); ?>"><?php echo $sitestaffr_icon( 'copy', 'lp-i-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><span><?php esc_html_e( 'Copy the conversation', 'sitestaffr' ); ?></span></button>
				<?php endif; ?>
			</div>
		</section>

		<?php if ( '' !== $link_until ) : ?>
			<p class="cv-note">
				<?php
				echo esc_html(
					'' !== (string) $business_name
						/* translators: 1: business name, 2: a date, e.g. "November 21". */
						? SiteStaffr_Text::end_sentence( sprintf( __( 'Shared from %s', 'sitestaffr' ), $business_name ) ) . ' ' . sprintf( __( 'This link stops working on %s.', 'sitestaffr' ), $link_until )
						/* translators: %s: a date, e.g. "November 21". */
						: sprintf( __( 'This link stops working on %s.', 'sitestaffr' ), $link_until )
				);
				?>
			</p>
		<?php endif; ?>
	</div>

	<footer class="r-foot r-paper-only">
		<span><?php echo esc_html( $paper['printed'] ); ?> <?php esc_html_e( 'Conversations can include visitors\' contact details. Keep this within your team.', 'sitestaffr' ); ?></span>
		<span class="by"><?php esc_html_e( 'Made with', 'sitestaffr' ); ?> <img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/logo-trim.png' ); ?>" alt="SiteStaffr"></span>
	</footer>

	<p class="lp-foot r-screen-only"><?php esc_html_e( 'Private to your team', 'sitestaffr' ); ?> · <img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/logo.png' ); ?>" alt="SiteStaffr"></p>
</main>
<script>
( function () {
	var print = document.querySelector( '[data-cv-print]' );
	if ( print ) {
		print.addEventListener( 'click', function () { window.print(); } );
	}
	var copy = document.querySelector( '[data-cv-copy]' );
	if ( ! copy ) { return; }
	copy.addEventListener( 'click', function () {
		var lines = [];
		document.querySelectorAll( '#sitestaffr-cv-msgs .cv-msg' ).forEach( function ( m ) {
			lines.push( m.querySelector( 'small' ).textContent + '\n' + m.querySelector( 'p' ).textContent );
		} );
		var text = lines.join( '\n\n' );
		var label = copy.querySelector( 'span' );
		var was = label.textContent;
		function done() {
			label.textContent = copy.getAttribute( 'data-copied' );
			setTimeout( function () { label.textContent = was; }, 1500 );
		}
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( done, function () {} );
		}
	} );
} )();
</script>
<?php if ( $sitestaffr_in_app ) : ?>
<script>/* SiteStaffr App (#653): the address bar never keeps the proof, so a copied address opens the locked page. */(function(){try{var u=new URL(window.location.href);if(u.searchParams.has('v')){u.searchParams.delete('v');window.history.replaceState(window.history.state,'',u.toString());}}catch(e){}}());</script>
<?php endif; ?>
</body>
</html>
