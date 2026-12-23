<?php
/**
 * Setup Wizard View - Mandatory 3-Step Flow
 *
 * Guides new users through: Business Info → Choose Plan → Enhance AI.
 * Blocks all features until completion.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views
 * @since      1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// Get pre-filled values
$site_name   = get_bloginfo( 'name' );
$settings    = get_option( 'sitestaffr_settings', array() );

// A site that already has a plan must not be offered one again, so read the plan fresh (#739).
$wizard_billing_cache = SiteStaffr_Billing_State::get_cache();
$wizard_cache_age     = ! empty( $wizard_billing_cache['last_synced_at'] ) ? time() - (int) strtotime( $wizard_billing_cache['last_synced_at'] ) : PHP_INT_MAX;
if ( get_option( 'sitestaffr_account_id' ) && get_option( 'sitestaffr_installation_id' ) && ( empty( $wizard_billing_cache ) || $wizard_cache_age > SiteStaffr_Billing_State::DEFAULT_TTL ) ) {
    SiteStaffr_Billing_State::maybe_refresh_cache( true );
    $wizard_billing_cache = SiteStaffr_Billing_State::get_cache();
}
$wizard_plan_state = SiteStaffr_Wizard_Plan_State::from_cache( $wizard_billing_cache, time() );

$business_name        = ! empty( $settings['business_name'] ) ? stripslashes( $settings['business_name'] ) : $site_name;
$business_description = isset( $settings['business_context'] ) ? stripslashes( $settings['business_context'] ) : '';
$business_phone       = isset( $settings['business_phone'] ) ? stripslashes( $settings['business_phone'] ) : '';
$business_hours_type  = isset( $settings['business_hours_type'] ) ? stripslashes( $settings['business_hours_type'] ) : '24_7';

// Detect return from Stripe Checkout (redirect URL set by external Stripe service; cannot embed WP nonce).
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- external redirect; value is sanitize_key'd and compared against allowlist below.
$checkout_complete = isset( $_GET['checkout_complete'] ) ? sanitize_key( wp_unslash( $_GET['checkout_complete'] ) ) : '';

// Prefill with the email the owner already gave us (wizard save writes both keys);
// only fall back to the WordPress admin email when we have nothing.
$account_email = get_option( 'sitestaffr_account_email', '' );
if ( empty( $account_email ) && ! empty( $settings['notification_email'] ) ) {
    $account_email = $settings['notification_email'];
}
if ( empty( $account_email ) ) {
    $account_email = get_option( 'admin_email' );
}

// Support link for a site that was connected before and cannot be re-registered on its own (#302).
$setup_site_url    = sitestaffr_canonical_site_url();
$setup_support_url = 'mailto:support@sitestaffr.com?subject=' . rawurlencode( 'Reconnect my site' ) . '&body=' . rawurlencode( 'Please reconnect this site: ' . $setup_site_url );
$setup_bot_wall_support_url = 'mailto:support@sitestaffr.com?subject=' . rawurlencode( 'My host is blocking SiteStaffr' ) . '&body=' . rawurlencode( 'My site: ' . $setup_site_url );

// Setup video on the SiteStaffr channel (#339). Opened in a new tab from steps 1 and 3 and from
// the connect failure message.
$setup_video_url = 'https://www.youtube.com/watch?v=X6_9uRTu6GI';

// "Your chat window" (#395) is a fourth step only while the redesign is switched on; otherwise this is the 3-step wizard it has always been.
$wizard_total_steps = SiteStaffr_Wizard_Look::total_steps();
?>

<div class="wrap sitestaffr-wrap sitestaffr-setup-wizard">
    <?php
    $sitestaffr_header_minimal = true; // The wizard shows the logo only.
    $sitestaffr_suppress_low_balance_alert = true;
    $sitestaffr_suppress_buy_minutes_modal = true;
    include SITESTAFFR_PLUGIN_DIR . 'admin/partials/sitestaffr-header.php';
    ?>

    <div class="sitestaffr-wizard-container">

        <!-- Progress Bar -->
        <div class="sitestaffr-wizard-progress">
            <div class="sitestaffr-progress-bar">
                <div class="sitestaffr-progress-fill" id="progress-fill" style="width: <?php echo (int) floor( 100 / $wizard_total_steps ); ?>%;"></div>
            </div>
            <div class="sitestaffr-progress-steps">
                <span class="sitestaffr-step active" data-step="1" id="step-indicator-1">1</span>
                <span class="sitestaffr-step" data-step="2" id="step-indicator-2">2</span>
                <span class="sitestaffr-step" data-step="3" id="step-indicator-3">3</span>
                <?php if ( $wizard_total_steps > 3 ) : ?>
                    <span class="sitestaffr-step" data-step="4" id="step-indicator-4">4</span>
                <?php endif; ?>
            </div>
            <p class="sitestaffr-progress-text">
                <?php esc_html_e( 'Step', 'sitestaffr' ); ?> <span id="current-step">1</span> <?php esc_html_e( 'of', 'sitestaffr' ); ?> <?php echo (int) $wizard_total_steps; ?>
            </p>
        </div>

        <!-- Shown by setup-wizard.js when connecting the site fails -->
        <div class="sitestaffr-wizard-inline-error" id="wizard-connect-error" style="display: none;" role="alert">
            <span id="wizard-connect-error-text"></span>
            <a href="<?php echo esc_url( $setup_video_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch the setup (under 3 minutes)', 'sitestaffr' ); ?></a>
        </div>

        <!-- Shown by setup-wizard.js when the site was connected before and needs support (#302). The wizard stops here. -->
        <div class="sitestaffr-wizard-inline-error" id="wizard-already-connected" style="display: none;" role="alert">
            <?php
            printf(
                /* translators: 1: support email link, 2: this site's address */
                esc_html__( 'This site was connected to SiteStaffr before, so we need to reconnect it on our side. Contact %1$s and we will fix it within one business day. Your site address: %2$s', 'sitestaffr' ),
                '<a href="' . esc_url( $setup_support_url ) . '">support@sitestaffr.com</a>',
                '<strong>' . esc_html( $setup_site_url ) . '</strong>'
            );
            ?>
        </div>

        <!-- Shown by setup-wizard.js when the host's bot protection answered SiteStaffr instead of this site (#479). The wizard stops here. -->
        <div class="sitestaffr-wizard-bot-wall" id="wizard-bot-wall" role="alert" hidden>
            <span class="dashicons dashicons-shield" aria-hidden="true"></span>
            <div>
                <p><strong><?php esc_html_e( "Your host's bot protection is blocking SiteStaffr.", 'sitestaffr' ); ?></strong></p>
                <p class="sitestaffr-wizard-bot-wall-sub"><?php esc_html_e( 'Your site is public, but your host showed SiteStaffr a security check instead of your site, so we could not confirm the site is yours.', 'sitestaffr' ); ?></p>
                <div class="sitestaffr-wizard-bot-wall-allow" id="wizard-bot-wall-allow" hidden>
                    <p><strong><?php esc_html_e( 'If you manage your hosting,', 'sitestaffr' ); ?></strong> <?php esc_html_e( "let SiteStaffr through your host's bot protection, then press Next again.", 'sitestaffr' ); ?></p>
                    <dl>
                        <dt id="wizard-bot-wall-ip-label"><?php esc_html_e( 'IP address', 'sitestaffr' ); ?></dt>
                        <dd id="wizard-bot-wall-ip"></dd>
                        <dt id="wizard-bot-wall-ua-label"><?php esc_html_e( 'User agent', 'sitestaffr' ); ?></dt>
                        <dd id="wizard-bot-wall-ua"></dd>
                    </dl>
                </div>
                <p class="sitestaffr-wizard-bot-wall-sub">
                    <?php
                    printf(
                        /* translators: 1: support email link, 2: this site's address */
                        esc_html__( 'Or contact %1$s and we will sort it out with your host. Your site address: %2$s', 'sitestaffr' ),
                        '<a href="' . esc_url( $setup_bot_wall_support_url ) . '">support@sitestaffr.com</a>',
                        '<strong class="sitestaffr-wizard-bot-wall-addr">' . esc_html( $setup_site_url ) . '</strong>'
                    );
                    ?>
                </p>
            </div>
        </div>

        <!-- Wizard Form -->
        <form id="sitestaffr-setup-form" method="post">
            <?php wp_nonce_field( 'sitestaffr_setup_wizard', 'sitestaffr_wizard_nonce' ); ?>

            <!-- Step 1: Business Info -->
            <div class="sitestaffr-wizard-step active" data-step="1" id="wizard-step-1">
                <div class="sitestaffr-step-content">
                    <h2><?php esc_html_e( 'Welcome to SiteStaffr', 'sitestaffr' ); ?></h2>
                    <p class="sitestaffr-step-description">
                        <?php esc_html_e( "Let's get your AI agent set up. Tell us about your business.", 'sitestaffr' ); ?>
                    </p>

                    <p class="sitestaffr-wizard-help">
                        <a href="<?php echo esc_url( $setup_video_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch the setup (under 3 minutes)', 'sitestaffr' ); ?></a>
                    </p>

                    <div class="sitestaffr-field-group">
                        <label class="sitestaffr-field-label" for="business_name">
                            <?php esc_html_e( 'Business Name', 'sitestaffr' ); ?> <span class="sitestaffr-required-star">*</span>
                        </label>
                        <input
                            type="text"
                            id="business_name"
                            name="business_name"
                            class="sitestaffr-input"
                            placeholder="<?php esc_attr_e( "e.g., Joe's Plumbing", 'sitestaffr' ); ?>"
                            value="<?php echo esc_attr( $business_name ); ?>"
                            required
                        >
                    </div>

                    <div class="sitestaffr-field-group">
                        <label class="sitestaffr-field-label" for="business-phone-step1">
                            <?php esc_html_e( 'Business Phone Number', 'sitestaffr' ); ?>
                            <span class="sitestaffr-optional-label">(<?php esc_html_e( 'optional', 'sitestaffr' ); ?>)</span>
                        </label>
                        <input
                            type="tel"
                            id="business-phone-step1"
                            name="business_phone_step1"
                            class="sitestaffr-input"
                            placeholder="<?php esc_attr_e( 'e.g., (305) 555-0100 or +34 612 345 678', 'sitestaffr' ); ?>"
                            value="<?php echo esc_attr( get_option( 'sitestaffr_business_phone', '' ) ); ?>"
                        >
                        <p class="description"><?php esc_html_e( 'Shared with visitors who ask to call you. Any format works.', 'sitestaffr' ); ?></p>
                        <span class="sitestaffr-field-error" id="business-phone-error" style="display: none;">
                            <?php esc_html_e( 'That phone number looks too short — double-check it or leave it blank.', 'sitestaffr' ); ?>
                        </span>
                    </div>

                    <div class="sitestaffr-field-group">
                        <label class="sitestaffr-field-label" for="business-email-step1">
                            <?php esc_html_e( 'Business Email', 'sitestaffr' ); ?> <span class="sitestaffr-required-star">*</span>
                        </label>
                        <input
                            type="email"
                            id="business-email-step1"
                            name="business_email"
                            class="sitestaffr-input"
                            placeholder="<?php esc_attr_e( 'you@yourbusiness.com', 'sitestaffr' ); ?>"
                            value="<?php echo esc_attr( $account_email ); ?>"
                            required
                        >
                        <p class="description"><?php esc_html_e( 'Used for notifications, billing, and account management.', 'sitestaffr' ); ?></p>
                    </div>

                    <?php $wizard_health = SiteStaffr_Health_Terms_Wizard::client_data(); ?>
                    <fieldset class="sitestaffr-field-group sitestaffr-health-ask" id="health-ask">
                        <legend class="sitestaffr-field-label">
                            <?php esc_html_e( 'Might patients share health details in your chat?', 'sitestaffr' ); ?> <span class="sitestaffr-required-star">*</span>
                        </legend>
                        <p class="description"><?php esc_html_e( 'For example a medical, dental, therapy or wellness practice.', 'sitestaffr' ); ?></p>
                        <div class="sitestaffr-health-choices">
                            <label><input type="radio" name="handles_patient_info" value="1"<?php checked( '1', $wizard_health['answer'] ); ?>> <?php esc_html_e( 'Yes', 'sitestaffr' ); ?></label>
                            <label><input type="radio" name="handles_patient_info" value="0"<?php checked( '0', $wizard_health['answer'] ); ?>> <?php esc_html_e( 'No', 'sitestaffr' ); ?></label>
                        </div>
                    </fieldset>

                    <?php
                    $found_via_saved       = (string) get_option( SiteStaffr_Found_Via::OPTION, '' );
                    $found_via_other_saved = (string) get_option( SiteStaffr_Found_Via::OTHER_OPTION, '' );
                    ?>
                    <div class="sitestaffr-field-group sitestaffr-found-via">
                        <label class="sitestaffr-field-label" for="found-via">
                            <?php esc_html_e( 'How did you find SiteStaffr?', 'sitestaffr' ); ?>
                            <span class="sitestaffr-optional-label">(<?php esc_html_e( 'optional', 'sitestaffr' ); ?>)</span>
                        </label>
                        <select id="found-via" name="found_via" class="sitestaffr-found-via-select<?php echo '' !== $found_via_saved ? ' is-filled' : ''; ?>">
                            <option value=""><?php esc_html_e( 'Choose one', 'sitestaffr' ); ?></option>
                            <?php foreach ( SiteStaffr_Found_Via::choices() as $found_via_key => $found_via_label ) : ?>
                                <option value="<?php echo esc_attr( $found_via_key ); ?>"<?php selected( $found_via_saved, $found_via_key ); ?>><?php echo esc_html( $found_via_label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input
                            type="text"
                            id="found-via-other"
                            name="found_via_other"
                            class="sitestaffr-input sitestaffr-found-via-other"
                            maxlength="80"
                            placeholder="<?php esc_attr_e( 'Where? For example, a podcast', 'sitestaffr' ); ?>"
                            aria-label="<?php esc_attr_e( 'Where did you find SiteStaffr?', 'sitestaffr' ); ?>"
                            value="<?php echo esc_attr( $found_via_other_saved ); ?>"<?php echo 'other' === $found_via_saved ? '' : ' hidden'; ?>
                        >
                        <p class="description"><?php esc_html_e( 'Only used to learn how people find us.', 'sitestaffr' ); ?></p>
                    </div>

                    <p class="sitestaffr-wizard-legal">
                        <?php
                        printf(
                            /* translators: 1: opening link tag for Terms, 2: closing link tag, 3: opening link tag for Privacy Policy, 4: closing link tag */
                            esc_html__( 'By continuing, you agree to SiteStaffr\'s %1$sTerms of Service%2$s and %3$sPrivacy Policy%4$s.', 'sitestaffr' ),
                            '<a href="https://sitestaffr.com/terms" target="_blank" rel="noopener noreferrer">',
                            '</a>',
                            '<a href="https://sitestaffr.com/privacy" target="_blank" rel="noopener noreferrer">',
                            '</a>'
                        );
                        ?>
                    </p>
                </div>
            </div>

            <?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/wizard-health-step.php'; ?>

            <!-- Step 2: Choose Your Plan — free trial first, all four side by side -->
            <div class="sitestaffr-wizard-step sitestaffr-wizard-step--wide" data-step="2" id="wizard-step-2" data-plan-state="<?php echo esc_attr( $wizard_plan_state['kind'] ); ?>">
                <div class="sitestaffr-step-content">
                    <?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/wizard-plan-step.php'; ?>

                    <?php // Agency code (#520): optional, never charges anyone; the plan is still chosen above. ?>
                    <div class="sitestaffr-agency-box" id="sitestaffr-agency-box">
                        <div id="sitestaffr-agency-form">
                            <p class="sitestaffr-agency-head">
                                <span class="dashicons dashicons-admin-network" aria-hidden="true"></span>
                                <?php esc_html_e( 'Have an agency code?', 'sitestaffr' ); ?>
                                <span class="sitestaffr-agency-optional"><?php esc_html_e( 'Optional', 'sitestaffr' ); ?></span>
                            </p>
                            <div class="sitestaffr-agency-row">
                                <label class="screen-reader-text" for="sitestaffr-agency-code"><?php esc_html_e( 'Agency code', 'sitestaffr' ); ?></label>
                                <input type="text" id="sitestaffr-agency-code" class="sitestaffr-input sitestaffr-agency-input" placeholder="<?php esc_attr_e( 'Example: STUDIO-7K2Q-H8WN', 'sitestaffr' ); ?>" autocomplete="off" spellcheck="false" maxlength="40">
                                <button type="button" class="sitestaffr-agency-connect" id="sitestaffr-agency-connect"><?php esc_html_e( 'Connect', 'sitestaffr' ); ?></button>
                            </div>
                            <p class="sitestaffr-agency-msg" id="sitestaffr-agency-msg" role="status" hidden><span class="dashicons" aria-hidden="true"></span><span class="sitestaffr-agency-msg-text"></span></p>
                            <p class="sitestaffr-agency-note" id="sitestaffr-agency-note" hidden></p>
                            <p class="sitestaffr-agency-help"><a href="https://sitestaffr.com/help/agency-codes/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How agency codes work', 'sitestaffr' ); ?></a></p>
                        </div>
                        <div id="sitestaffr-agency-done" hidden>
                            <p class="sitestaffr-agency-head">
                                <span class="dashicons dashicons-yes" aria-hidden="true"></span>
                                <span id="sitestaffr-agency-done-title"></span>
                            </p>
                            <p id="sitestaffr-agency-done-body"></p>
                            <p class="sitestaffr-agency-note">
                                <?php esc_html_e( 'Not your agency?', 'sitestaffr' ); ?>
                                <button type="button" class="sitestaffr-agency-linkbtn" id="sitestaffr-agency-undo"><?php esc_html_e( 'Remove it', 'sitestaffr' ); ?></button>.
                                <?php esc_html_e( 'You can also remove it later in Settings.', 'sitestaffr' ); ?>
                            </p>
                            <p class="sitestaffr-agency-msg is-error" id="sitestaffr-agency-undo-msg" role="alert" hidden></p>
                        </div>
                    </div>

                    <div class="sitestaffr-step-back-row">
                        <button type="button" class="sitestaffr-step-back-link" id="back-to-step-1">
                            <span class="dashicons dashicons-arrow-left-alt"></span>
                            <?php esc_html_e( 'Back to Business Info', 'sitestaffr' ); ?>
                        </button>
                    </div>

                </div>
            </div>

            <!-- Step 3: Train Your AI Agent -->
            <div class="sitestaffr-wizard-step" data-step="3" id="wizard-step-3">
                <div class="sitestaffr-step-content" id="wizard-step-3-content">
                    <h2><?php esc_html_e( 'Train Your AI Agent', 'sitestaffr' ); ?></h2>
                    <p class="sitestaffr-step-description">
                        <?php esc_html_e( 'Set your hours and generate a business description so your AI can answer visitor questions accurately.', 'sitestaffr' ); ?>
                    </p>

                    <p class="sitestaffr-wizard-help">
                        <a href="<?php echo esc_url( $setup_video_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch the setup (under 3 minutes)', 'sitestaffr' ); ?></a>
                    </p>

                    <!-- Business Hours Section Header -->
                    <div class="sitestaffr-wizard-section-header">
                        <?php esc_html_e( 'Business Hours', 'sitestaffr' ); ?> <span class="sitestaffr-required-star">*</span>
                    </div>

                    <!-- Business Hours -->
                    <div class="sitestaffr-field-group">
                        <p class="sitestaffr-field-helper sitestaffr-field-helper--hours">
                            <strong><?php esc_html_e( 'When is your physical business open?', 'sitestaffr' ); ?></strong><br>
                            <?php esc_html_e( 'The AI answers visitors 24/7, but needs to know your actual operating hours to inform them.', 'sitestaffr' ); ?>
                        </p>

                        <div class="sitestaffr-radio-option">
                            <label>
                                <input type="radio" name="business_hours_option" value="Mon-Fri 9am-5pm, Sat-Sun Closed">
                                <div class="sitestaffr-radio-content">
                                    <strong><?php esc_html_e( 'Mon-Fri 9am-5pm, Sat-Sun Closed', 'sitestaffr' ); ?></strong>
                                    <p class="description"><?php esc_html_e( 'Standard business hours', 'sitestaffr' ); ?></p>
                                </div>
                            </label>
                        </div>

                        <div class="sitestaffr-radio-option">
                            <label>
                                <input type="radio" name="business_hours_option" value="24/7">
                                <div class="sitestaffr-radio-content">
                                    <strong><?php esc_html_e( '24/7 Operations', 'sitestaffr' ); ?></strong>
                                    <p class="description"><?php esc_html_e( 'Your business operates around the clock', 'sitestaffr' ); ?></p>
                                </div>
                            </label>
                        </div>

                        <div class="sitestaffr-radio-option" id="custom-hours-container">
                            <label>
                                <input type="radio" name="business_hours_option" value="custom" id="hours_custom">
                                <div class="sitestaffr-radio-content">
                                    <strong><?php esc_html_e( 'Custom Hours', 'sitestaffr' ); ?></strong>
                                    <p class="description"><?php esc_html_e( 'Set your own schedule', 'sitestaffr' ); ?></p>
                                </div>
                            </label>

                            <!-- Schedule Builder (shown when Custom selected) -->
                            <div id="schedule-builder" class="sitestaffr-schedule-builder" style="display: none;">
                                <!-- Monday -->
                                <div class="sitestaffr-schedule-day">
                                    <div class="sitestaffr-day-name"><?php esc_html_e( 'Monday', 'sitestaffr' ); ?></div>
                                    <div class="sitestaffr-day-controls">
                                        <label class="sitestaffr-day-toggle">
                                            <input type="checkbox" class="day-open-toggle" data-day="monday" checked>
                                            <span class="toggle-label"><?php esc_html_e( 'Open', 'sitestaffr' ); ?></span>
                                        </label>
                                        <div class="sitestaffr-time-inputs" data-day="monday">
                                            <select class="sitestaffr-time-select start-time" data-day="monday"></select>
                                            <span class="sitestaffr-time-separator"><?php esc_html_e( 'to', 'sitestaffr' ); ?></span>
                                            <select class="sitestaffr-time-select end-time" data-day="monday"></select>
                                        </div>
                                    </div>
                                </div>
                                <!-- Tuesday -->
                                <div class="sitestaffr-schedule-day">
                                    <div class="sitestaffr-day-name"><?php esc_html_e( 'Tuesday', 'sitestaffr' ); ?></div>
                                    <div class="sitestaffr-day-controls">
                                        <label class="sitestaffr-day-toggle">
                                            <input type="checkbox" class="day-open-toggle" data-day="tuesday" checked>
                                            <span class="toggle-label"><?php esc_html_e( 'Open', 'sitestaffr' ); ?></span>
                                        </label>
                                        <div class="sitestaffr-time-inputs" data-day="tuesday">
                                            <select class="sitestaffr-time-select start-time" data-day="tuesday"></select>
                                            <span class="sitestaffr-time-separator"><?php esc_html_e( 'to', 'sitestaffr' ); ?></span>
                                            <select class="sitestaffr-time-select end-time" data-day="tuesday"></select>
                                        </div>
                                    </div>
                                </div>
                                <!-- Wednesday -->
                                <div class="sitestaffr-schedule-day">
                                    <div class="sitestaffr-day-name"><?php esc_html_e( 'Wednesday', 'sitestaffr' ); ?></div>
                                    <div class="sitestaffr-day-controls">
                                        <label class="sitestaffr-day-toggle">
                                            <input type="checkbox" class="day-open-toggle" data-day="wednesday" checked>
                                            <span class="toggle-label"><?php esc_html_e( 'Open', 'sitestaffr' ); ?></span>
                                        </label>
                                        <div class="sitestaffr-time-inputs" data-day="wednesday">
                                            <select class="sitestaffr-time-select start-time" data-day="wednesday"></select>
                                            <span class="sitestaffr-time-separator"><?php esc_html_e( 'to', 'sitestaffr' ); ?></span>
                                            <select class="sitestaffr-time-select end-time" data-day="wednesday"></select>
                                        </div>
                                    </div>
                                </div>
                                <!-- Thursday -->
                                <div class="sitestaffr-schedule-day">
                                    <div class="sitestaffr-day-name"><?php esc_html_e( 'Thursday', 'sitestaffr' ); ?></div>
                                    <div class="sitestaffr-day-controls">
                                        <label class="sitestaffr-day-toggle">
                                            <input type="checkbox" class="day-open-toggle" data-day="thursday" checked>
                                            <span class="toggle-label"><?php esc_html_e( 'Open', 'sitestaffr' ); ?></span>
                                        </label>
                                        <div class="sitestaffr-time-inputs" data-day="thursday">
                                            <select class="sitestaffr-time-select start-time" data-day="thursday"></select>
                                            <span class="sitestaffr-time-separator"><?php esc_html_e( 'to', 'sitestaffr' ); ?></span>
                                            <select class="sitestaffr-time-select end-time" data-day="thursday"></select>
                                        </div>
                                    </div>
                                </div>
                                <!-- Friday -->
                                <div class="sitestaffr-schedule-day">
                                    <div class="sitestaffr-day-name"><?php esc_html_e( 'Friday', 'sitestaffr' ); ?></div>
                                    <div class="sitestaffr-day-controls">
                                        <label class="sitestaffr-day-toggle">
                                            <input type="checkbox" class="day-open-toggle" data-day="friday" checked>
                                            <span class="toggle-label"><?php esc_html_e( 'Open', 'sitestaffr' ); ?></span>
                                        </label>
                                        <div class="sitestaffr-time-inputs" data-day="friday">
                                            <select class="sitestaffr-time-select start-time" data-day="friday"></select>
                                            <span class="sitestaffr-time-separator"><?php esc_html_e( 'to', 'sitestaffr' ); ?></span>
                                            <select class="sitestaffr-time-select end-time" data-day="friday"></select>
                                        </div>
                                    </div>
                                </div>
                                <!-- Saturday -->
                                <div class="sitestaffr-schedule-day">
                                    <div class="sitestaffr-day-name"><?php esc_html_e( 'Saturday', 'sitestaffr' ); ?></div>
                                    <div class="sitestaffr-day-controls">
                                        <label class="sitestaffr-day-toggle">
                                            <input type="checkbox" class="day-open-toggle" data-day="saturday">
                                            <span class="toggle-label"><?php esc_html_e( 'Closed', 'sitestaffr' ); ?></span>
                                        </label>
                                        <div class="sitestaffr-time-inputs" data-day="saturday" style="display: none;">
                                            <select class="sitestaffr-time-select start-time" data-day="saturday"></select>
                                            <span class="sitestaffr-time-separator"><?php esc_html_e( 'to', 'sitestaffr' ); ?></span>
                                            <select class="sitestaffr-time-select end-time" data-day="saturday"></select>
                                        </div>
                                    </div>
                                </div>
                                <!-- Sunday -->
                                <div class="sitestaffr-schedule-day">
                                    <div class="sitestaffr-day-name"><?php esc_html_e( 'Sunday', 'sitestaffr' ); ?></div>
                                    <div class="sitestaffr-day-controls">
                                        <label class="sitestaffr-day-toggle">
                                            <input type="checkbox" class="day-open-toggle" data-day="sunday">
                                            <span class="toggle-label"><?php esc_html_e( 'Closed', 'sitestaffr' ); ?></span>
                                        </label>
                                        <div class="sitestaffr-time-inputs" data-day="sunday" style="display: none;">
                                            <select class="sitestaffr-time-select start-time" data-day="sunday"></select>
                                            <span class="sitestaffr-time-separator"><?php esc_html_e( 'to', 'sitestaffr' ); ?></span>
                                            <select class="sitestaffr-time-select end-time" data-day="sunday"></select>
                                        </div>
                                    </div>
                                </div>
                            </div><!-- /#schedule-builder -->
                        </div>

                        <?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/timezone-notice.php'; ?>
                    </div>

                    <!-- Business Identity Section Header -->
                    <div class="sitestaffr-wizard-section-header">
                        <?php esc_html_e( 'Agent Summary', 'sitestaffr' ); ?> <span class="sitestaffr-required-star">*</span>
                    </div>

                    <!-- Business Identity -->
                    <div class="sitestaffr-field-group">
                        <!-- Website Scan -->
                        <div id="website-scan-option" class="sitestaffr-description-option">
                            <div id="scan-hero" class="sitestaffr-scan-hero">
                                <div class="sitestaffr-scan-hero-glow"></div>
                                <div class="sitestaffr-scan-hero-content">
                                    <div class="sitestaffr-scan-hero-icon">
                                        <span class="dashicons dashicons-superhero-alt"></span>
                                    </div>
                                    <p class="sitestaffr-scan-hero-title"><?php esc_html_e( 'Create Your AI Knowledge Base', 'sitestaffr' ); ?></p>
                                    <p class="sitestaffr-scan-hero-subtitle"><?php esc_html_e( 'We\'ll read your website\'s main pages and teach your AI the essentials of your business. You can add more pages anytime under My AI Agent.', 'sitestaffr' ); ?></p>
                                    <button type="button" id="btn-scan-website" class="sitestaffr-btn-scan-hero">
                                        <span class="dashicons dashicons-admin-generic"></span>
                                        <?php esc_html_e( 'Generate', 'sitestaffr' ); ?>
                                    </button>
                                </div>
                            </div>

                            <div id="scan-showcase" class="sitestaffr-scan-showcase" style="display:none;">
                                <div class="sitestaffr-scan-glow"></div>
                                <div class="sitestaffr-scan-content">
                                    <div class="sitestaffr-scan-core"><span class="dashicons dashicons-admin-generic"></span></div>
                                    <p class="sitestaffr-scan-title" id="scan-status-text"><?php esc_html_e( 'Preparing your content...', 'sitestaffr' ); ?></p>
                                    <p class="sitestaffr-scan-subtitle" id="scan-status-detail"></p>
                                    <div class="sitestaffr-scan-progress" aria-hidden="true">
                                        <div class="sitestaffr-scan-progress-bar" id="scan-progress-bar" style="width: 5%;"></div>
                                    </div>
                                    <p class="sitestaffr-scan-pending-note" id="scan-pending-note">
                                        <?php esc_html_e( 'This keeps running on your site, so you can finish setup now, close this tab, or come back later — your agent will keep learning either way. The description lands in Settings when it is ready.', 'sitestaffr' ); ?>
                                    </p>
                                </div>
                            </div>

                            <div id="generated-description" class="sitestaffr-generated-container" style="display: none;">
                                <div class="sitestaffr-generated-box">
                                    <div class="sitestaffr-generated-header">
                                        <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                                        <div class="sitestaffr-generated-heading">
                                            <p class="sitestaffr-generated-title" id="generated-title"><?php esc_html_e( 'Your agent learned your business', 'sitestaffr' ); ?></p>
                                            <p class="sitestaffr-generated-sub" id="generated-source"><?php esc_html_e( 'This is the short profile your agent always keeps in mind. It is not everything it knows — it also searches the full text of your synced pages when a visitor asks something specific.', 'sitestaffr' ); ?></p>
                                        </div>
                                    </div>
                                    <div class="sitestaffr-generated-text-wrap is-clamped" id="generated-text-wrap">
                                        <p id="generated-text"></p>
                                    </div>
                                    <div class="sitestaffr-generated-actions">
                                        <button type="button" id="btn-toggle-generated" class="sitestaffr-btn-edit" style="display:none;">
                                            <?php esc_html_e( 'Read full description', 'sitestaffr' ); ?>
                                        </button>
                                        <button type="button" id="btn-edit-generated" class="button button-small">
                                            <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                                            <?php esc_html_e( 'Edit', 'sitestaffr' ); ?>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Manual Edit (shown after generation or on fallback) -->
                        <div id="manual-entry-option" class="sitestaffr-description-option" style="display:none;">
                            <textarea
                                id="business_description"
                                name="business_description"
                                rows="8"
                                class="sitestaffr-textarea"
                                maxlength="5000"
                                placeholder="<?php esc_attr_e( 'Tell customers about your services, specialties, and what makes you unique...', 'sitestaffr' ); ?>"
                            ></textarea>
                            <p class="sitestaffr-field-helper">
                                <span class="sitestaffr-char-count" id="char-count-wrapper">
                                    <span id="char-count">0</span> / 5000
                                </span>
                            </p>
                        </div>
                    </div>

                    <!-- Completion Buttons -->
                    <p class="sitestaffr-wizard-inline-error" id="wizard-step3-error" style="display:none;" role="alert"></p>
                    <div class="sitestaffr-button-group-step">
                        <button type="button" class="sitestaffr-btn-save" id="save-enhancement">
                            <?php esc_html_e( 'Save &amp; Finish', 'sitestaffr' ); ?>
                        </button>
                    </div>

                    <div class="sitestaffr-step-back-row sitestaffr-step-back-row-bottom">
                        <button type="button" class="sitestaffr-step-back-link" id="back-to-step-2">
                            <span class="dashicons dashicons-arrow-left-alt"></span>
                            <?php esc_html_e( 'Back to Plan Selection', 'sitestaffr' ); ?>
                        </button>
                    </div>
                </div><!-- /#wizard-step-3-content -->
            </div><!-- /#wizard-step-3 -->

            <?php
            if ( $wizard_total_steps > 3 ) {
                include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/wizard-look-step.php';
            }
            ?>

            <!-- Navigation (Step 1 only; later steps use their own primary
                 buttons + one unified per-step back link — no dual Previous). -->
            <div class="sitestaffr-wizard-nav" id="wizard-nav">
                <div class="sitestaffr-nav-right">
                    <button type="button" class="sitestaffr-btn-next" id="btn-next">
                        <?php esc_html_e( 'Next', 'sitestaffr' ); ?>
                        <span class="dashicons dashicons-arrow-right-alt"></span>
                    </button>
                </div>
            </div>
        </form>

        <!-- Loading Overlay -->
        <div class="sitestaffr-loading-overlay" id="loading-overlay" style="display: none;">
            <div class="sitestaffr-spinner"></div>
            <p><?php esc_html_e( 'Saving your settings...', 'sitestaffr' ); ?></p>
        </div>
    </div><!-- /.sitestaffr-wizard-container -->
</div><!-- /.wrap -->

<!-- Wizard JS enqueued via class-sitestaffr-admin.php (setup-wizard.js) -->
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
