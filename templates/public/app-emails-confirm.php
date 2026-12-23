<?php
/**
 * The SiteStaffr App's step-up code screen for Emails (plugin #658; Agent and Emails round 1,
 * number 8): adding an address asks for a fresh code even on a phone that is already unlocked.
 * The same six boxes as the unlock code screen (app-confirm.php), but it posts `save_emails` with
 * this pass's app_csrf and carries the change it confirms.
 *
 * Expects (from SiteStaffr_Leads_Page::render_emails): $chrome (locked_chrome()), $state (sent_to,
 * challenge_id, values, message).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_icon    = static function ( $name ) {
	return '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};
$sitestaffr_values  = $state['values'];
$sitestaffr_form_to = isset( $sitestaffr_values['em_event'] ) && ! isset( $sitestaffr_values['add'] ) ? SiteStaffr_App_Emails::url( $sitestaffr_values['em_event'] ) : SiteStaffr_App_Emails::url();
$sitestaffr_cancel  = $sitestaffr_form_to;
$sitestaffr_message = (string) $state['message'];

/** The change being confirmed, carried as hidden fields (only the fields a screen may post). */
$sitestaffr_carry = static function () use ( $sitestaffr_values ) {
	echo '<input type="hidden" name="app_action" value="save_emails">';
	echo SiteStaffr_App::csrf_field( 'save_emails' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- csrf_field() escapes its value.
	foreach ( SiteStaffr_App_Emails::FIELDS as $field ) {
		if ( isset( $sitestaffr_values[ $field ] ) && 'remove' !== $field ) {
			echo '<input type="hidden" name="' . esc_attr( $field ) . '" value="' . esc_attr( $sitestaffr_values[ $field ] ) . '">';
		}
	}
};

include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-top.php';
?>
		<section class="lp-card cs-card">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Confirm it\'s you', 'sitestaffr' ); ?></h1>
			<?php /* translators: %s: a masked email address, e.g. r•••@example.com. */ ?>
			<p class="cs-sub"><?php echo wp_kses( sprintf( __( 'To add someone, enter the code we sent to %s.', 'sitestaffr' ), '<b>' . esc_html( $state['sent_to'] ) . '</b>' ), array( 'b' => array() ) ); ?></p>

			<?php if ( '' !== $sitestaffr_message ) : ?>
				<div class="cs-msg" role="alert"><?php echo $sitestaffr_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $sitestaffr_message ); ?></p></div>
			<?php endif; ?>

			<?php if ( '' !== (string) $state['challenge_id'] ) : ?>
				<form class="cs-wide cs-codeform" method="post" action="<?php echo esc_url( $sitestaffr_form_to ); ?>">
					<?php $sitestaffr_carry(); ?>
					<input type="hidden" name="challenge_id" value="<?php echo esc_attr( $state['challenge_id'] ); ?>">
					<label class="cs-code<?php echo '' !== $sitestaffr_message ? ' is-bad' : ''; ?>">
						<span class="screen-reader-text"><?php esc_html_e( '6-digit code', 'sitestaffr' ); ?></span>
						<input class="cs-code-input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus aria-describedby="cs-code-life">
						<span class="cs-boxes" aria-hidden="true"><span></span><span></span><span></span><span class="is-gap"></span><span></span><span></span></span>
					</label>
					<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Confirm', 'sitestaffr' ); ?></button>
				</form>
				<p class="cs-small" id="cs-code-life"><?php esc_html_e( 'It works for 10 minutes.', 'sitestaffr' ); ?></p>
			<?php endif; ?>
			<form class="cs-small" method="post" action="<?php echo esc_url( $sitestaffr_form_to ); ?>">
				<?php $sitestaffr_carry(); ?>
				<button type="submit" class="cs-linkbtn"><?php esc_html_e( 'Send a new code', 'sitestaffr' ); ?></button>
			</form>
		</section>
<?php
include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-bottom.php';
