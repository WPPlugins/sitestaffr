<?php
/**
 * Widget Settings → Chat Window: the looks' live preview (#395 Task 7.3), drawn on the owner's home page
 * in preview mode (administrator + nonce, see SiteStaffr_Panel_Look::preview_mode()), with the page
 * itself hidden so only the chat window shows. The frame is a picture: it takes no clicks, and the page
 * inside starts no chat.
 *
 * It sits beside the looks and opens on the text chat, as the approved owner screen had it (#578).
 * The chat window shows alone and whole, with no scrollbars (Mario, 2026-10-27, replacing the 2026-10-26
 * ruling that kept the home page behind it). It draws the unpublished draft; nothing here saves. Included by panel-settings.php and driven by
 * admin/js/admin-panel-settings.js through `[data-panel-preview]`.
 *
 * @package SiteStaffr
 * @since   1.68.2
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}
?>
<div class="sitestaffr-ws-panel-preview" data-panel-preview data-panel-preview-url="<?php echo esc_url( SiteStaffr_Panel_Look::preview_url() ); ?>">
	<div class="sitestaffr-ws-panel-preview-bar">
		<div class="sitestaffr-ws-seg" role="group" aria-label="<?php esc_attr_e( 'What the visitor is doing', 'sitestaffr' ); ?>">
			<button type="button" data-panel-preview-state="start" aria-pressed="false"><?php esc_html_e( 'First screen', 'sitestaffr' ); ?></button>
			<button type="button" class="is-active" data-panel-preview-state="text" aria-pressed="true"><?php esc_html_e( 'Chat', 'sitestaffr' ); ?></button>
			<button type="button" data-panel-preview-state="contact" aria-pressed="false"><?php esc_html_e( 'Details', 'sitestaffr' ); ?></button>
			<button type="button" data-panel-preview-state="call" aria-pressed="false"><?php esc_html_e( 'Talking', 'sitestaffr' ); ?></button>
		</div>
		<?php if ( ! empty( $sitestaffr_panel_lang ) ) : // Which language's page the preview draws; the Words for switch above the boxes is the same choice (#703, mockup 2). ?>
			<button type="button" class="sitestaffr-ws-panel-preview-lang" data-panel-preview-lang aria-pressed="false"><?php echo esc_html( sprintf( /* translators: %s: a language's name, e.g. Español */ __( 'Showing: %s', 'sitestaffr' ), $sitestaffr_panel_lang['names'][ $sitestaffr_panel_lang['main'] ] ) ); ?></button>
		<?php endif; ?>
		<div class="sitestaffr-ws-seg sitestaffr-ws-seg--icons" role="group" aria-label="<?php esc_attr_e( 'Screen size', 'sitestaffr' ); ?>">
			<button type="button" class="is-active" data-panel-preview-device="desktop" aria-pressed="true" aria-label="<?php esc_attr_e( 'Computer', 'sitestaffr' ); ?>" title="<?php esc_attr_e( 'Computer', 'sitestaffr' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/></svg></button>
			<button type="button" data-panel-preview-device="phone" aria-pressed="false" aria-label="<?php esc_attr_e( 'Phone', 'sitestaffr' ); ?>" title="<?php esc_attr_e( 'Phone', 'sitestaffr' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg></button>
		</div>
	</div>
	<div class="sitestaffr-ws-panel-preview-stage" data-panel-preview-stage>
		<iframe class="sitestaffr-ws-panel-preview-frame" data-panel-preview-frame scrolling="no" title="<?php esc_attr_e( 'Chat window preview', 'sitestaffr' ); ?>" tabindex="-1" aria-hidden="true"></iframe>
		<?php // What the last change changed, outlined for two seconds with its name (#609). The script places it from what the frame drew. ?>
		<div class="sitestaffr-ws-panel-mark" data-panel-mark aria-hidden="true" hidden><b data-panel-mark-label></b></div>
		<?php // The parts an owner can click (#609, mockup 3), placed over the frame by the script. The row of part names under Fine-tune is the keyboard way. ?>
		<div class="sitestaffr-ws-panel-targets" data-panel-targets aria-hidden="true"></div>
	</div>
	<p class="sitestaffr-ws-panel-preview-foot">
		<span><?php esc_html_e( 'Click a part to change it. The conversation is made up.', 'sitestaffr' ); ?></span>
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See it on your site', 'sitestaffr' ); ?></a>
	</p>
</div>
