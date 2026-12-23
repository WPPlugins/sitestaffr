<?php
/**
 * "Skip the code next time?" (P9, plugin #688; code-screen round 1 number 1, wording round 2 1a):
 * right after a right code, this phone may unlock with its own lock from then on. Never names a
 * method. Without a browser that can make a passkey, the page goes straight on into the App.
 *
 * Expects $chrome, $form_to, $csrf, $options (WebAuthn creation options) and $next (the App).
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_icon = static function ( $name ) {
	return '<svg class="lp-i" aria-hidden="true"><use href="#i-' . esc_attr( $name ) . '"/></svg>';
};

include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-top.php';
?>
		<section class="lp-card cs-card cs-offer" data-sitestaffr-passkey-offer data-next="<?php echo esc_url( $next ); ?>">
			<span class="lp-big"><?php echo $sitestaffr_icon( 'devlock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></span>
			<h1 class="cs-h"><?php esc_html_e( 'Skip the code next time?', 'sitestaffr' ); ?></h1>
			<p class="cs-sub"><span class="cs-on-phone"><?php esc_html_e( 'Unlock the App with this phone\'s own lock, the way you unlock the phone.', 'sitestaffr' ); ?></span><span class="cs-on-computer"><?php esc_html_e( 'Unlock the App with this computer\'s own lock, the way you unlock the computer.', 'sitestaffr' ); ?></span></p>

			<form class="cs-wide" method="post" action="<?php echo esc_url( $form_to ); ?>" hidden>
				<input type="hidden" name="app_action" value="passkey_setup">
				<input type="hidden" name="app_csrf" value="<?php echo esc_attr( $csrf ); ?>">
				<input type="hidden" name="response" value="">
				<button type="button" class="lp-btn lp-wide">
					<?php echo $sitestaffr_icon( 'devlock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
					<span class="cs-on-phone"><?php esc_html_e( 'Use this phone\'s lock next time', 'sitestaffr' ); ?></span><span class="cs-on-computer"><?php esc_html_e( 'Use this computer\'s lock next time', 'sitestaffr' ); ?></span>
				</button>
			</form>
			<a class="cs-skip" href="<?php echo esc_url( $next ); ?>"><?php esc_html_e( 'Not now', 'sitestaffr' ); ?></a>
		</section>
		<script type="application/json" id="sitestaffr-passkey-options"><?php echo wp_json_encode( $options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES ); ?></script>
		<script src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/js/sitestaffr-app-passkey.js?ver=' . rawurlencode( SITESTAFFR_VERSION ) ); ?>" defer></script>
<?php
include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-screen-bottom.php';
