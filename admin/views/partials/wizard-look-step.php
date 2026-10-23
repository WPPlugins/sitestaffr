<?php
/**
 * Setup wizard step 4, "Your chat window" (#395, Task 6.4).
 *
 * Markup only. admin/js/setup-wizard-look.js fetches the data when the owner reaches this step
 * (the business description is saved at the end of step 3) and fills the swatch, the logo and the
 * five look previews. The previews are built from the real panel's markup, not screenshots.
 *
 * Included from admin-setup-wizard.php only while the redesign is switched on.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views/partials
 * @since      1.60.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- Step 4: Your chat window -->
<div class="sitestaffr-wizard-step" data-step="4" id="wizard-step-4">
	<div class="sitestaffr-step-content sitestaffr-look-step" id="wizard-look">
		<h2><?php esc_html_e( 'Your chat window', 'sitestaffr' ); ?></h2>
		<p class="sitestaffr-step-description">
			<?php esc_html_e( 'We looked at your site and picked a starting look for your business. You can change every part of it later under Widget Settings.', 'sitestaffr' ); ?>
		</p>

		<p class="sitestaffr-look-status" id="wizard-look-loading" role="status"><?php esc_html_e( 'Reading your site...', 'sitestaffr' ); ?></p>

		<div id="wizard-look-body" hidden>
			<section class="sitestaffr-look-match" aria-labelledby="wizard-look-match-title">
				<h3 id="wizard-look-match-title"><?php esc_html_e( 'Match my site', 'sitestaffr' ); ?></h3>
				<p class="sitestaffr-look-note" id="wizard-look-match-note"></p>

				<dl class="sitestaffr-look-facts" id="wizard-look-facts">
					<div>
						<dt><?php esc_html_e( 'Color', 'sitestaffr' ); ?></dt>
						<dd><span class="sitestaffr-look-swatch" id="wizard-look-swatch" aria-hidden="true"></span> <span id="wizard-look-hex"></span></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Logo', 'sitestaffr' ); ?></dt>
						<dd><img class="sitestaffr-look-logo" id="wizard-look-logo" alt="" hidden width="32" height="32"> <span id="wizard-look-logo-text"></span></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Font', 'sitestaffr' ); ?></dt>
						<dd id="wizard-look-font"></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Corners', 'sitestaffr' ); ?></dt>
						<dd id="wizard-look-corners"></dd>
					</div>
				</dl>

				<div class="sitestaffr-look-actions">
					<button type="button" class="sitestaffr-look-btn" id="wizard-look-read" hidden><?php esc_html_e( 'Read my home page', 'sitestaffr' ); ?></button>
					<button type="button" class="sitestaffr-look-btn sitestaffr-look-btn--solid" id="wizard-look-ok"><?php esc_html_e( 'Looks right', 'sitestaffr' ); ?></button>
					<button type="button" class="sitestaffr-look-btn" id="wizard-look-change" aria-expanded="false" aria-controls="wizard-look-change-panel"><?php esc_html_e( 'Change', 'sitestaffr' ); ?></button>
				</div>

				<div class="sitestaffr-look-change" id="wizard-look-change-panel" hidden>
					<div class="sitestaffr-look-field">
						<label for="wizard-look-color"><?php esc_html_e( 'Main color', 'sitestaffr' ); ?></label>
						<input type="color" id="wizard-look-color" value="#1fb6cc">
					</div>
					<div class="sitestaffr-look-field">
						<label for="wizard-look-corner-choice"><?php esc_html_e( 'Corners', 'sitestaffr' ); ?></label>
						<select id="wizard-look-corner-choice">
							<option value="site"><?php esc_html_e( 'Like my site', 'sitestaffr' ); ?></option>
							<option value="square"><?php esc_html_e( 'Square', 'sitestaffr' ); ?></option>
							<option value="soft"><?php esc_html_e( 'Soft', 'sitestaffr' ); ?></option>
							<option value="round"><?php esc_html_e( 'Round', 'sitestaffr' ); ?></option>
						</select>
					</div>
					<div class="sitestaffr-look-field">
						<label for="wizard-look-font-choice"><?php esc_html_e( 'Font', 'sitestaffr' ); ?></label>
						<select id="wizard-look-font-choice">
							<option value="site"><?php esc_html_e( 'Like my site', 'sitestaffr' ); ?></option>
							<option value="clean"><?php esc_html_e( 'Clean', 'sitestaffr' ); ?></option>
						</select>
					</div>
				</div>
			</section>

			<section class="sitestaffr-look-pick" aria-labelledby="wizard-look-pick-title">
				<h3 id="wizard-look-pick-title"><?php esc_html_e( 'Pick a look', 'sitestaffr' ); ?></h3>
				<p class="sitestaffr-look-note" id="wizard-look-suggested"></p>
				<div class="sitestaffr-look-grid" id="wizard-look-grid" role="radiogroup" aria-labelledby="wizard-look-pick-title"></div>
			</section>

			<p class="sitestaffr-wizard-inline-error sitestaffr-look-error" id="wizard-look-error" role="alert" hidden></p>

			<div class="sitestaffr-look-finish">
				<button type="button" class="sitestaffr-look-btn sitestaffr-look-btn--solid sitestaffr-look-use" id="wizard-look-use"><?php esc_html_e( 'Use this look', 'sitestaffr' ); ?></button>
				<button type="button" class="sitestaffr-look-skip" id="wizard-look-skip"><?php esc_html_e( 'Skip for now', 'sitestaffr' ); ?></button>
			</div>
		</div>

		<p class="sitestaffr-wizard-inline-error sitestaffr-look-error" id="wizard-look-load-error" role="alert" hidden></p>
		<div class="sitestaffr-look-finish" id="wizard-look-load-finish" hidden>
			<button type="button" class="sitestaffr-look-skip" id="wizard-look-skip-failed"><?php esc_html_e( 'Skip for now', 'sitestaffr' ); ?></button>
		</div>
	</div>
</div>
