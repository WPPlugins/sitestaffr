<?php
/**
 * Forms on a page (#466): the strip at the top of the open form on the Form tab. Shows the
 * shortcode, the pages that already show the form, and opens the Look dialog.
 *
 * Hidden while the editor sits in the button dialog (admin-widget-settings.css): there the owner
 * is setting up the chat. Filled by admin/js/sitestaffr-form-page.js.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views/partials
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}
?>
								<div class="sitestaffr-form-on-page" id="sitestaffr-form-on-page">
									<div class="sitestaffr-form-on-page-head">
										<span class="dashicons dashicons-feedback" aria-hidden="true"></span>
										<strong><?php esc_html_e( 'On a page', 'sitestaffr' ); ?></strong>
										<span class="sitestaffr-ws-new-badge"><?php esc_html_e( 'New', 'sitestaffr' ); ?></span>
									</div>
									<p class="description"><?php esc_html_e( 'Show this form on any page. Answers arrive as leads, like a chat. No AI runs on the page, and it never uses your minutes.', 'sitestaffr' ); ?></p>
									<div class="sitestaffr-form-on-page-code">
										<code id="sitestaffr-form-shortcode"></code>
										<button type="button" class="button" id="sitestaffr-form-shortcode-copy"><?php esc_html_e( 'Copy', 'sitestaffr' ); ?></button>
										<button type="button" class="button" id="sitestaffr-form-look-open"><?php esc_html_e( 'Change the look', 'sitestaffr' ); ?></button>
									</div>
									<p class="sitestaffr-form-on-page-pages" id="sitestaffr-form-pages"></p>
								</div>
