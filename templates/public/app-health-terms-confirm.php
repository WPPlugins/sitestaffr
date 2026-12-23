<?php
/**
 * The SiteStaffr App's code screen for accepting the health data terms (plugin #765; mockup 2):
 * the same six boxes as app-emails-confirm.php. It posts accept_health_terms with this pass's
 * app_csrf and carries the name, title and authority box, so the code completes the acceptance.
 *
 * Expects (from SiteStaffr_App_Health_Terms::render_confirm): $chrome (locked_chrome()), $state
 * (sent_to, challenge_id, fields, message).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_icon    = static function ( $name ) {
	return '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};
$sitestaffr_form_to = SiteStaffr_App_Health_Terms::url();
$sitestaffr_cancel  = $sitestaffr_form_to;
$sitestaffr_message = (string) $state['message'];
$sitestaffr_fields  = $state['fields'];

$sitestaffr_carry = static function () use ( $sitestaffr_fields ) {
	echo '<input type="hidden" name="app_action" value="accept_health_terms">';
	echo SiteStaffr_App::csrf_field( 'accept_health_terms' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- csrf_field() escapes its value.
	echo '<input type="hidden" name="ht_name" value="' . esc_attr( $sitestaffr_fields['name'] ) . '">';
	echo '<input type="hidden" name="ht_title" value="' . esc_attr( $sitestaffr_fields['title'] ) . '">';
	echo '<input type="hidden" name="ht_authority" value="1">';
};

include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-top.php';
?>
		<section class="lp-card cs-card">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Confirm it\'s you', 'sitestaffr' ); ?></h1>
			<?php /* translators: %s: a masked email address, e.g. r•••@example.com. */ ?>
			<p class="cs-sub"><?php echo wp_kses( sprintf( __( 'To accept the terms, enter the code we sent to %s.', 'sitestaffr' ), '<b>' . esc_html( $state['sent_to'] ) . '</b>' ), array( 'b' => array() ) ); ?></p>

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
					<button type="submit" class="lp-btn lp-wide"><?php esc_html_e( 'Confirm and accept', 'sitestaffr' ); ?></button>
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
