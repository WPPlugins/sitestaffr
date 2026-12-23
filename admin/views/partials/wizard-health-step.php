<?php
/**
 * The setup wizard's Health data terms step (plugin #765; approved mockup 1 of 2026-11-19). Shown
 * between Business Info and the plan only when step 1's answer is Yes and the terms are not yet
 * accepted. It sits inside the wizard's form, so it has no forms of its own: setup-wizard.js posts
 * each action with the wizard nonce.
 *
 * Expects: $wizard_health (SiteStaffr_Health_Terms_Wizard::client_data()), $business_name.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sitestaffr_ht_practice = SiteStaffr_Health_Terms::practice_name();
?>
<div class="sitestaffr-wizard-step sitestaffr-health-step" id="wizard-step-health" style="display: none;">
	<div class="sitestaffr-step-content">
		<p class="sitestaffr-health-said">
			<?php esc_html_e( 'On step 1 you said patients may share health details in your chat:', 'sitestaffr' ); ?>
			<b><?php esc_html_e( 'Yes', 'sitestaffr' ); ?></b>
			<button type="button" class="sitestaffr-health-linkbtn" id="health-change"><?php esc_html_e( 'Change', 'sitestaffr' ); ?></button>
		</p>

		<h2><?php esc_html_e( 'Health data terms', 'sitestaffr' ); ?></h2>
		<p class="sitestaffr-step-description">
			<?php esc_html_e( 'SiteStaffr never looks at, uses or sells patient information. We only pass visitor messages along so your AI receptionist works. The law still asks for that promise in writing, so please read and accept for your practice.', 'sitestaffr' ); ?>
		</p>

		<ul class="sitestaffr-health-sum">
			<li><?php esc_html_e( 'Messages only pass through us: to the AI so it can answer, onto your own website, and into your recap emails.', 'sitestaffr' ); ?></li>
			<li><?php esc_html_e( 'Your chat window asks visitors not to share medical details, and your AI receptionist never asks for them.', 'sitestaffr' ); ?></li>
			<li><?php esc_html_e( 'Recap emails carry no visitor details, just the time of the lead and a link to it.', 'sitestaffr' ); ?></li>
			<li><?php esc_html_e( 'If anything ever leaks, we tell you within 10 business days. You are responsible for what visitors choose to share.', 'sitestaffr' ); ?></li>
		</ul>

		<div class="sitestaffr-health-terms" id="health-terms-text" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Health data terms, version 1.0', 'sitestaffr' ); ?>">
			<?php echo wp_kses_post( SiteStaffr_Health_Terms::terms_html() ); ?>
		</div>
		<p class="sitestaffr-health-tools">
			<button type="button" class="sitestaffr-health-linkbtn" id="health-download"><?php esc_html_e( 'Download a copy', 'sitestaffr' ); ?></button>
		</p>

		<div class="sitestaffr-health-error" id="health-error" role="alert" style="display: none;"></div>

		<div id="health-accept-box">
			<div class="sitestaffr-field-group">
				<label class="sitestaffr-field-label" for="ht_name"><?php esc_html_e( 'Your full name', 'sitestaffr' ); ?></label>
				<input type="text" id="ht_name" class="sitestaffr-input" maxlength="100" autocomplete="name">
			</div>
			<div class="sitestaffr-field-group">
				<label class="sitestaffr-field-label" for="ht_title"><?php esc_html_e( 'Your title', 'sitestaffr' ); ?></label>
				<input type="text" id="ht_title" class="sitestaffr-input" maxlength="100" autocomplete="organization-title" placeholder="<?php esc_attr_e( 'e.g., Owner, Office manager', 'sitestaffr' ); ?>">
			</div>
			<label class="sitestaffr-health-check">
				<input type="checkbox" id="ht_authority" value="1">
				<span>
					<?php
					/* translators: %s: the practice's name. */
					printf( esc_html__( 'I am authorized to accept these terms on behalf of %s.', 'sitestaffr' ), '<b id="health-practice">' . esc_html( $sitestaffr_ht_practice ) . '</b>' );
					?>
				</span>
			</label>
			<p class="sitestaffr-health-record">
				<?php
				/* translators: 1: an email address, 2: version, e.g. 1.0. */
				printf( esc_html__( 'We record your name, title, email (%1$s), the date and time, and that you accepted version %2$s. You can see the record any time under Account in the SiteStaffr App.', 'sitestaffr' ), '<b>' . esc_html( $wizard_health['email'] ) . '</b>', esc_html( SiteStaffr_Health_Terms::VERSION ) );
				?>
			</p>
			<p class="sitestaffr-health-tools">
				<button type="button" class="sitestaffr-health-linkbtn" id="health-show-invite"><?php esc_html_e( 'Not the person who can accept? Send it to them', 'sitestaffr' ); ?></button>
			</p>
		</div>

		<div class="sitestaffr-health-invite" id="health-invite-box" style="display: none;">
			<h3><?php esc_html_e( 'Send it to them', 'sitestaffr' ); ?></h3>
			<p class="description"><?php esc_html_e( 'The owner or someone allowed to sign for the practice gets a link to read and accept. It works for 14 days.', 'sitestaffr' ); ?></p>
			<div class="sitestaffr-field-group">
				<label class="sitestaffr-field-label" for="ht_invite_name"><?php esc_html_e( 'Their name', 'sitestaffr' ); ?></label>
				<input type="text" id="ht_invite_name" class="sitestaffr-input" maxlength="100" autocomplete="off">
			</div>
			<div class="sitestaffr-field-group">
				<label class="sitestaffr-field-label" for="ht_invite_email"><?php esc_html_e( 'Their email', 'sitestaffr' ); ?></label>
				<input type="email" id="ht_invite_email" class="sitestaffr-input" maxlength="200" autocomplete="off">
			</div>
			<p class="sitestaffr-health-tools">
				<button type="button" class="sitestaffr-health-linkbtn" id="health-hide-invite"><?php esc_html_e( 'I can accept them myself', 'sitestaffr' ); ?></button>
			</p>
		</div>

		<div class="sitestaffr-health-sent" id="health-sent" role="status" style="display: none;"></div>

		<div class="sitestaffr-health-actions">
			<button type="button" class="sitestaffr-step-back-link" id="health-back">
				<span class="dashicons dashicons-arrow-left-alt"></span>
				<?php esc_html_e( 'Back to Business Info', 'sitestaffr' ); ?>
			</button>
			<button type="button" class="sitestaffr-btn-next" id="health-accept"><?php esc_html_e( 'Accept and continue', 'sitestaffr' ); ?></button>
			<button type="button" class="sitestaffr-btn-next" id="health-send" style="display: none;"><?php esc_html_e( 'Send and continue', 'sitestaffr' ); ?></button>
		</div>
	</div>
</div>
