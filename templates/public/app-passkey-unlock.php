<?php
/**
 * "Unlock with this phone" on the locked page (P9, plugin #688; code-screen round 2 wording). Drawn
 * through the locked page's `sitestaffr_app_unlock_methods` hook, so it must be the same bytes for
 * every visitor. Hidden until the script finds the browser can use a passkey.
 *
 * Expects $form_to.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
			<form class="cs-wide cs-passkey" method="post" action="<?php echo esc_url( $form_to ); ?>" data-sitestaffr-passkey-unlock hidden>
				<input type="hidden" name="app_action" value="passkey_unlock">
				<input type="hidden" name="response" value="">
				<button type="button" class="lp-btn lp-wide">
					<svg class="lp-i" aria-hidden="true"><use href="#i-devlock"/></svg>
					<span class="cs-on-phone"><?php esc_html_e( 'Unlock with this phone', 'sitestaffr' ); ?></span><span class="cs-on-computer"><?php esc_html_e( 'Unlock with this computer', 'sitestaffr' ); ?></span>
				</button>
			</form>
			<script src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/js/sitestaffr-app-passkey.js?ver=' . rawurlencode( SITESTAFFR_VERSION ) ); ?>" defer></script>
