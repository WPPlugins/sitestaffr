<?php
/**
 * The SiteStaffr App code screen (plugin #653; approved code-screen round 1, number 1): six boxes
 * drawn over ONE input (numeric, one-time-code autofill), so paste and the phone's code
 * suggestion fill all six at once.
 *
 * Expects $chrome, $form_to, $sent_to, $challenge_id, $ref, $message, $several.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_icon   = static function ( $name ) {
	return '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};
$sitestaffr_cancel = $form_to;

include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-top.php';
?>
		<section class="lp-card cs-card">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Confirm it\'s you', 'sitestaffr' ); ?></h1>
			<?php if ( '' !== $sent_to ) : ?>
				<?php /* translators: %s: a masked email address, e.g. s•••@example.com. */ ?>
				<p class="cs-sub"><?php echo wp_kses( sprintf( __( 'We sent a code to %s.', 'sitestaffr' ), '<b>' . esc_html( $sent_to ) . '</b>' ), array( 'b' => array() ) ); ?></p>
			<?php else : ?>
				<p class="cs-sub"><?php esc_html_e( 'We sent you a code.', 'sitestaffr' ); ?></p>
			<?php endif; ?>

			<?php if ( '' !== $message ) : ?>
				<div class="cs-msg" role="alert"><?php echo $sitestaffr_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?><p><?php echo esc_html( $message ); ?></p></div>
			<?php endif; ?>

			<form class="cs-wide cs-codeform" method="post" action="<?php echo esc_url( $form_to ); ?>">
				<input type="hidden" name="app_action" value="verify_code">
				<input type="hidden" name="challenge_id" value="<?php echo esc_attr( $challenge_id ); ?>">
				<input type="hidden" name="recipient" value="<?php echo esc_attr( $ref ); ?>">
				<label class="cs-code<?php echo '' !== $message ? ' is-bad' : ''; ?>">
					<span class="screen-reader-text"><?php esc_html_e( '6-digit code', 'sitestaffr' ); ?></span>
					<input class="cs-code-input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus aria-describedby="cs-code-life">
					<span class="cs-boxes" aria-hidden="true"><span></span><span></span><span></span><span class="is-gap"></span><span></span><span></span></span>
				</label>
				<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Confirm', 'sitestaffr' ); ?></button>
			</form>

			<p class="cs-small" id="cs-code-life"><?php esc_html_e( 'It works for 10 minutes.', 'sitestaffr' ); ?></p>
			<form class="cs-small" method="post" action="<?php echo esc_url( $form_to ); ?>">
				<input type="hidden" name="app_action" value="send_code">
				<input type="hidden" name="recipient" value="<?php echo esc_attr( $ref ); ?>">
				<button type="submit" class="cs-linkbtn"><?php esc_html_e( 'Send a new code', 'sitestaffr' ); ?></button>
			</form>
			<?php if ( $several ) : ?>
				<form class="cs-small" method="post" action="<?php echo esc_url( $form_to ); ?>">
					<input type="hidden" name="app_action" value="send_code">
					<button type="submit" class="cs-linkbtn"><?php esc_html_e( 'Send to someone else', 'sitestaffr' ); ?></button>
				</form>
			<?php endif; ?>
		</section>

		<div class="cs-note">
			<p><span class="cs-on-phone"><?php esc_html_e( 'Then this phone stays unlocked for 30 days.', 'sitestaffr' ); ?></span><span class="cs-on-computer"><?php esc_html_e( 'Then this computer stays unlocked for 30 days.', 'sitestaffr' ); ?></span></p>
			<p><?php esc_html_e( 'Opened from the home screen or an email app? It may ask again there.', 'sitestaffr' ); ?></p>
		</div>
<?php
include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-bottom.php';
