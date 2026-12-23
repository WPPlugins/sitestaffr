<?php
/**
 * Provide a admin settings view for the plugin
 *
 * This file is used to markup the settings page of the plugin.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
    die;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>

<div class="wrap sitestaffr-wrap sitestaffr-settings">
    <?php
    $sitestaffr_page_title = __( 'Settings', 'sitestaffr' );
    $sitestaffr_page_intro = __( 'Your business details, opening hours, brand and email notifications', 'sitestaffr' );
    include SITESTAFFR_PLUGIN_DIR . 'admin/partials/sitestaffr-header.php';
    ?>

    <?php
    // Get settings
    $settings = get_option( 'sitestaffr_settings', array() );
    ?>

    <?php
    // Display settings errors/messages
    // Add 'settings-updated' class to suppress duplicate WordPress automatic notices
    settings_errors( 'sitestaffr_settings', false, true );
    ?>

    <?php
    // The real save is the AJAX "Update Business Information" button — the old
    // options.php <form> shell never submitted, so it's a plain container now.
    ?>
    <div class="sitestaffr-settings-form">

        <div class="sitestaffr-settings-layout">
            <?php
            global $wp_settings_sections, $wp_settings_fields;

            $section_icons = array(
                'sitestaffr_business_section' => 'dashicons-store',
            );

            if ( isset( $wp_settings_sections['sitestaffr-settings'] ) ) :
                foreach ( (array) $wp_settings_sections['sitestaffr-settings'] as $section ) :
                    if ( ! isset( $section['id'] ) ) {
                        continue;
                    }

                    $section_id = $section['id'];
                    $icon_class = isset( $section_icons[ $section_id ] ) ? $section_icons[ $section_id ] : 'dashicons-admin-generic';
                    ?>
                    <section class="sitestaffr-settings-card sitestaffr-settings-card-<?php echo esc_attr( sanitize_html_class( $section_id ) ); ?>">
                        <header class="sitestaffr-settings-card-header">
                            <h2>
                                <span class="dashicons <?php echo esc_attr( $icon_class ); ?>" aria-hidden="true"></span>
                                <?php echo esc_html( $section['title'] ); ?>
                            </h2>
                        </header>
                        <div class="sitestaffr-settings-card-body">
                            <?php
                            if ( ! empty( $section['callback'] ) ) {
                                call_user_func( $section['callback'], $section );
                            }
                            ?>

                            <?php if ( isset( $wp_settings_fields['sitestaffr-settings'][ $section_id ] ) ) : ?>
                                <?php if ( 'sitestaffr_business_section' === $section_id ) : ?>
                                    <?php
                                    $business_fields = $wp_settings_fields['sitestaffr-settings'][ $section_id ];
                                    $hours_field   = isset( $business_fields['business_hours'] ) ? $business_fields['business_hours'] : null;
                                    $context_field = isset( $business_fields['business_context'] ) ? $business_fields['business_context'] : null;
                                    // The Detailed Profile is NOT rendered here. It is read only by the Blog
                                    // Agent and the AI-Visibility tracker, never by chat or voice, and since
                                    // 1.42.17 it lives with its readers on My AI Agent → Blog Agent → Profile.
                                    ?>
                                    <div class="sitestaffr-business-grid">
                                        <div class="sitestaffr-business-main">
                                            <?php foreach ( array( 'business_name', 'business_phone' ) as $field_key ) : ?>
                                                <?php if ( empty( $business_fields[ $field_key ] ) ) : ?>
                                                    <?php continue; ?>
                                                <?php endif; ?>
                                                <?php $field = $business_fields[ $field_key ]; ?>
                                                <div class="sitestaffr-business-row sitestaffr-business-row-<?php echo esc_attr( sanitize_html_class( $field_key ) ); ?>">
                                                    <div class="sitestaffr-business-label">
                                                        <label for="<?php echo esc_attr( $field_key ); ?>">
                                                            <?php echo wp_kses_post( $field['title'] ); ?>
                                                        </label>
                                                    </div>
                                                    <div class="sitestaffr-business-control">
                                                        <?php call_user_func( $field['callback'], $field['args'] ); ?>
                                                        <?php if ( 'business_phone' === $field_key ) : ?>
                                                            <p class="description"><?php esc_html_e( 'Shared with visitors who ask to call you. Your AI never dials it.', 'sitestaffr' ); ?></p>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>

                                            <?php if ( $hours_field ) : ?>
                                                <aside class="sitestaffr-business-hours-panel" id="sitestaffr-business-hours">
                                                    <h3><?php echo wp_kses_post( $hours_field['title'] ); ?></h3>
                                                    <div class="sitestaffr-business-hours-control">
                                                        <?php call_user_func( $hours_field['callback'], $hours_field['args'] ); ?>
                                                    </div>
                                                </aside>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ( $context_field ) : ?>
                                            <?php
                                            $remaining_gens = method_exists( $this, 'get_remaining_description_generations' )
                                                ? max( 0, (int) $this->get_remaining_description_generations() )
                                                : 0;
                                            // Pages the agent has not read, or has read a stale copy of. This is
                                            // what the action beside it actually fixes — the old count (pages
                                            // published since the profile was written) pointed at a button that
                                            // rewrote prose and indexed nothing.
                                            $needs_index = method_exists( $this, 'count_content_needing_index' )
                                                ? (int) $this->count_content_needing_index()
                                                : 0;
                                            $staleness_cap = SiteStaffr_Admin::IDENTITY_STALENESS_COUNT_CAP;
                                            ?>
                                            <div class="sitestaffr-business-profile-col">
                                                <div class="sitestaffr-profile-col-head">
                                                    <span class="sitestaffr-profile-col-title"><?php esc_html_e( 'Agent Summary', 'sitestaffr' ); ?></span>
                                                </div>
                                                <p class="sitestaffr-profile-region-help">
                                                    <?php esc_html_e( 'Updating reads your new and changed pages, then rewrites the Summary below from what it read. Update when you want to, or have it happen for you.', 'sitestaffr' ); ?>
                                                </p>
                                                <?php if ( $needs_index > 0 ) : ?>
                                                    <div class="sitestaffr-integration-notice is-warning" role="status">
                                                        <?php
                                                        $count_label = $needs_index >= $staleness_cap
                                                            ? sprintf( '%d+', $staleness_cap )
                                                            : number_format_i18n( $needs_index );
                                                        printf(
                                                            /* translators: %s is a page count, e.g. "3" or "20+". */
                                                            esc_html( _n(
                                                                '%s page has changed since your agent last read it.',
                                                                '%s pages have changed since your agent last read them.',
                                                                $needs_index,
                                                                'sitestaffr'
                                                            ) ),
                                                            esc_html( $count_label )
                                                        );
                                                        ?>
                                                    </div>
                                                <?php endif; ?>
                                                <div class="sitestaffr-profile-doc">
                                                        <div class="sitestaffr-profile-region sitestaffr-profile-region--summary">
                                                            <div class="sitestaffr-profile-region-head">
                                                                <label class="sitestaffr-profile-region-title" for="business_context"><?php esc_html_e( 'Summary', 'sitestaffr' ); ?></label>
                                                            </div>
                                                            <p class="sitestaffr-profile-region-help">
                                                                <?php esc_html_e( 'Your voice and chat agent keeps this in mind in every conversation. Keep it short — services, prices and policies come from your knowledge base.', 'sitestaffr' ); ?>
                                                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-my-agent&tab=knowledge' ) ); ?>"><?php esc_html_e( 'What your agent knows', 'sitestaffr' ); ?></a>
                                                            </p>
                                                            <?php call_user_func( $context_field['callback'], $context_field['args'] ); ?>
                                                        </div>
                                                    </div>
                                                    <?php
                                                    // The two ways to run one operation, side by side: the toggle
                                                    // runs it for you, the button runs it now. Nothing in this row
                                                    // does anything the other does not.
                                                    //
                                                    // Since 1.42.17 both are scoped to the Summary above — the box
                                                    // on THIS screen. The Detailed Profile has the same pair on
                                                    // Blog Agent → Profile, where it lives. A control that edits a
                                                    // field the user cannot see from here is the thing being fixed.
                                                    ?>
                                                    <div class="sitestaffr-profile-update" data-remaining-generations="<?php echo esc_attr( $remaining_gens ); ?>">
                                                        <div class="sitestaffr-profile-update-row">
                                                            <div class="sitestaffr-profile-auto sitestaffr-toggle-row">
                                                                <label class="sitestaffr-toggle-switch">
                                                                    <input
                                                                        type="checkbox"
                                                                        id="auto_update_summary"
                                                                        name="auto_update_summary"
                                                                        value="1"
                                                                        <?php checked( SiteStaffr_Identity_Job::auto_summary_updates_enabled() ); ?>
                                                                    />
                                                                    <span class="sitestaffr-toggle-slider"></span>
                                                                </label>
                                                                <div class="sitestaffr-toggle-label">
                                                                    <span><?php esc_html_e( 'Update automatically', 'sitestaffr' ); ?></span>
                                                                </div>
                                                            </div>
                                                            <button
                                                                type="button"
                                                                id="btn-settings-refresh-knowledge"
                                                                class="button button-primary sitestaffr-generate-btn"
                                                                aria-describedby="sitestaffr-gen-status"
                                                            >
                                                                <span class="sitestaffr-gen-button-ripple" aria-hidden="true"></span>
                                                                <span class="dashicons dashicons-update"></span>
                                                                <?php esc_html_e( 'Update now', 'sitestaffr' ); ?>
                                                            </button>
                                                        </div>
                                                        <p class="sitestaffr-profile-auto-note">
                                                            <?php esc_html_e( 'Updating replaces the Summary above with text written from your pages. Nothing else changes — the Blog Agent\'s Detailed Profile is updated from its own screen. Automatic updates run a few minutes after you publish or edit a page; leave that off to keep your own wording.', 'sitestaffr' ); ?>
                                                            <?php if ( $needs_index > 0 ) : ?>
                                                                <span class="sitestaffr-profile-update-count">
                                                                    <?php
                                                                    $count_label = $needs_index >= $staleness_cap
                                                                        ? sprintf( '%d+', $staleness_cap )
                                                                        : number_format_i18n( $needs_index );
                                                                    printf(
                                                                        /* translators: %s is a page count, e.g. "3" or "20+". */
                                                                        esc_html( _n(
                                                                            '%s page has changed since the last update.',
                                                                            '%s pages have changed since the last update.',
                                                                            $needs_index,
                                                                            'sitestaffr'
                                                                        ) ),
                                                                        esc_html( $count_label )
                                                                    );
                                                                    ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        </p>
                                                        <div class="sitestaffr-profile-write-confirm" hidden>
                                                            <p class="sitestaffr-profile-write-confirm-text">
                                                                <?php esc_html_e( 'Updating replaces your Summary. Your current wording is not kept.', 'sitestaffr' ); ?>
                                                            </p>
                                                            <button type="button" class="button button-primary sitestaffr-profile-write-go"><?php esc_html_e( 'Update and replace', 'sitestaffr' ); ?></button>
                                                            <button type="button" class="button-link sitestaffr-profile-write-cancel"><?php esc_html_e( 'Cancel', 'sitestaffr' ); ?></button>
                                                        </div>
                                                        <div class="sitestaffr-gen-progress" aria-hidden="true">
                                                            <div class="sitestaffr-gen-progress-bar"></div>
                                                        </div>
                                                        <p id="sitestaffr-gen-status" class="sitestaffr-gen-status" aria-live="polite"></p>
                                                    </div>
                                                </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="sitestaffr-business-guidance-modal" data-sitestaffr-guidance-modal hidden>
                                        <div class="sitestaffr-business-guidance-backdrop" data-sitestaffr-guidance-close></div>
                                        <div class="sitestaffr-business-guidance-dialog" role="dialog" aria-modal="true" aria-labelledby="sitestaffr-business-guidance-title">
                                            <button type="button" class="sitestaffr-business-guidance-close" aria-label="<?php esc_attr_e( 'Close guidance', 'sitestaffr' ); ?>" data-sitestaffr-guidance-close>&times;</button>
                                            <h3 id="sitestaffr-business-guidance-title"><?php esc_html_e( 'How to: Write a Great Agent Summary', 'sitestaffr' ); ?></h3>
                                            <ul>
                                                <li><?php esc_html_e( 'Explain what your business does in 2-3 sentences: services, industries served, and what sets you apart.', 'sitestaffr' ); ?></li>
                                                <li><?php esc_html_e( 'List your key services or products by name. Detailed descriptions are handled by your Knowledge Base.', 'sitestaffr' ); ?></li>
                                                <li><?php esc_html_e( 'Include any promotions, seasonal offers, or internal knowledge the AI should know.', 'sitestaffr' ); ?></li>
                                                <li><?php esc_html_e( 'Keep it concise — this is your business\'s elevator pitch, not an encyclopedia.', 'sitestaffr' ); ?></li>
                                            </ul>
                                        </div>
                                    </div>
                                <?php elseif ( 'sitestaffr_ai_receptionist_voice_section' === $section_id ) : ?>
                                    <div class="sitestaffr-settings-voice-field">
                                        <?php foreach ( $wp_settings_fields['sitestaffr-settings'][ $section_id ] as $field ) : ?>
                                            <?php call_user_func( $field['callback'], $field['args'] ); ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else : ?>
                                    <table class="form-table" role="presentation">
                                        <tbody>
                                            <?php do_settings_fields( 'sitestaffr-settings', $section_id ); ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ( 'sitestaffr_business_section' === $section_id ) : ?>
                                <?php
                                // No Save button. Everything on this card saves as
                                // you change it — the button sat beside "Update now"
                                // and both read as "Update…", which is the confusion
                                // that control was rebuilt to remove, one level up.
                                ?>
                                <div class="sitestaffr-settings-save-wrap">
                                    <span id="sitestaffr-business-save-status" class="sitestaffr-inline-status" role="status"></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                    <?php
                endforeach;
            endif;
            ?>

            <?php
            // ── Brand ──────────────────────────────────────────────────────────
            // One home for the brand. The launcher, the Default button and the Blog
            // Agent's images follow it unless set differently on their own screens.
            $sitestaffr_brand          = SiteStaffr_Brand::get();
            $sitestaffr_brand_logo_id  = SiteStaffr_Brand::logo_id();
            $sitestaffr_brand_logo_url = $sitestaffr_brand_logo_id ? wp_get_attachment_image_url( $sitestaffr_brand_logo_id, 'medium' ) : '';
            // Shown only when the logo is the WordPress one, so the owner knows where it
            // came from and that choosing one here takes over.
            $sitestaffr_brand_logo_is_site = $sitestaffr_brand_logo_id && $sitestaffr_brand_logo_id !== $sitestaffr_brand['logo_id'];
            $sitestaffr_brand_icon_id      = SiteStaffr_Brand::icon_id();
            $sitestaffr_brand_icon_url     = $sitestaffr_brand_icon_id ? wp_get_attachment_image_url( $sitestaffr_brand_icon_id, 'thumbnail' ) : '';
            $sitestaffr_brand_icon_is_site = $sitestaffr_brand_icon_id && $sitestaffr_brand_icon_id !== $sitestaffr_brand['icon_id'];
            // The SiteStaffr App header: the owner's pick, preset from the logo's shape (header
            // round 1, number 5). No logo the App can show: nothing to pick, so the row hides.
            $sitestaffr_brand_app_preset = SiteStaffr_Brand::app_header_preset();
            $sitestaffr_brand_app_choice = SiteStaffr_Brand::app_header_choice();
            ?>
            <section class="sitestaffr-settings-card sitestaffr-settings-card-brand" id="sitestaffr-brand">
                <header class="sitestaffr-settings-card-header">
                    <h2>
                        <span class="dashicons dashicons-art" aria-hidden="true"></span>
                        <?php esc_html_e( 'Brand', 'sitestaffr' ); ?>
                    </h2>
                </header>
                <div class="sitestaffr-settings-card-body">
                    <p class="description sitestaffr-brand-intro">
                        <?php esc_html_e( 'Your chat widget, chat button and blog images use these. Each can still be set differently on its own screen.', 'sitestaffr' ); ?>
                    </p>
                    <div class="sitestaffr-brand-grid">
                        <div class="sitestaffr-brand-colors">
                            <h3><?php esc_html_e( 'Colors', 'sitestaffr' ); ?></h3>
                            <div id="sitestaffr-brand-swatches" class="sitestaffr-brand-swatches" data-max="<?php echo esc_attr( SiteStaffr_Brand::MAX_COLORS ); ?>">
                                <?php foreach ( $sitestaffr_brand['colors'] as $sitestaffr_brand_color ) : ?>
                                    <span class="sitestaffr-brand-swatch">
                                        <input type="text" class="sitestaffr-brand-color" value="<?php echo esc_attr( $sitestaffr_brand_color ); ?>" />
                                        <span class="sitestaffr-brand-swatch-role"></span>
                                        <button type="button" class="sitestaffr-brand-swatch-remove" aria-label="<?php esc_attr_e( 'Remove color', 'sitestaffr' ); ?>">&times;</button>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="button button-secondary" id="sitestaffr-brand-add-color"><?php esc_html_e( 'Add color', 'sitestaffr' ); ?></button>
                            <p class="description"><?php esc_html_e( 'The first is your primary color. Your chat widget and button use it.', 'sitestaffr' ); ?></p>
                        </div>
                        <div class="sitestaffr-brand-logo">
                            <h3><?php esc_html_e( 'Logo', 'sitestaffr' ); ?></h3>
                            <div class="sitestaffr-brand-logo-preview">
                                <img id="sitestaffr-brand-logo-img" src="<?php echo esc_url( $sitestaffr_brand_logo_url ); ?>" alt="<?php esc_attr_e( 'Logo preview', 'sitestaffr' ); ?>" <?php echo $sitestaffr_brand_logo_url ? '' : 'hidden'; ?> />
                                <span id="sitestaffr-brand-logo-empty" <?php echo $sitestaffr_brand_logo_url ? 'hidden' : ''; ?>><?php esc_html_e( 'No logo yet', 'sitestaffr' ); ?></span>
                            </div>
                            <input type="hidden" id="sitestaffr-brand-logo-id" value="<?php echo esc_attr( $sitestaffr_brand['logo_id'] ); ?>" />
                            <p class="sitestaffr-brand-logo-actions">
                                <button type="button" class="button button-secondary" id="sitestaffr-brand-logo-choose"><?php echo $sitestaffr_brand_logo_url ? esc_html__( 'Replace', 'sitestaffr' ) : esc_html__( 'Choose a logo', 'sitestaffr' ); ?></button>
                                <button type="button" class="button-link" id="sitestaffr-brand-logo-reset" <?php echo $sitestaffr_brand['logo_id'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Use my WordPress site logo', 'sitestaffr' ); ?></button>
                            </p>
                            <p class="description" id="sitestaffr-brand-logo-source" <?php echo $sitestaffr_brand_logo_is_site ? '' : 'hidden'; ?>>
                                <?php esc_html_e( 'This is your WordPress site logo. Choose one here to use a different one.', 'sitestaffr' ); ?>
                            </p>
                            <fieldset id="sitestaffr-brand-app-header" <?php echo '' === $sitestaffr_brand_app_preset ? 'hidden' : ''; ?> data-picked="<?php echo esc_attr( $sitestaffr_brand['app_header'] ); ?>">
                                <legend><strong><?php esc_html_e( 'In the SiteStaffr App header', 'sitestaffr' ); ?></strong></legend>
                                <label><input type="radio" name="sitestaffr_brand_app_header" value="logo" <?php checked( 'logo', $sitestaffr_brand_app_choice ); ?> /> <?php esc_html_e( 'Logo', 'sitestaffr' ); ?></label><br />
                                <label><input type="radio" name="sitestaffr_brand_app_header" value="mark" <?php checked( 'mark', $sitestaffr_brand_app_choice ); ?> /> <?php esc_html_e( 'Icon and name', 'sitestaffr' ); ?></label>
                                <p class="description"><?php esc_html_e( 'Picked from your logo\'s shape. Change it any time.', 'sitestaffr' ); ?></p>
                            </fieldset>
                        </div>
                        <div class="sitestaffr-brand-logo sitestaffr-brand-icon">
                            <h3><?php esc_html_e( 'Icon', 'sitestaffr' ); ?></h3>
                            <div class="sitestaffr-brand-logo-preview sitestaffr-brand-icon-preview">
                                <img id="sitestaffr-brand-icon-img" src="<?php echo esc_url( $sitestaffr_brand_icon_url ); ?>" alt="<?php esc_attr_e( 'Icon preview', 'sitestaffr' ); ?>" <?php echo $sitestaffr_brand_icon_url ? '' : 'hidden'; ?> />
                                <span id="sitestaffr-brand-icon-empty" <?php echo $sitestaffr_brand_icon_url ? 'hidden' : ''; ?>><?php esc_html_e( 'No icon yet', 'sitestaffr' ); ?></span>
                            </div>
                            <input type="hidden" id="sitestaffr-brand-icon-id" value="<?php echo esc_attr( $sitestaffr_brand['icon_id'] ); ?>" />
                            <p class="sitestaffr-brand-logo-actions">
                                <button type="button" class="button button-secondary" id="sitestaffr-brand-icon-choose"><?php echo $sitestaffr_brand_icon_url ? esc_html__( 'Replace', 'sitestaffr' ) : esc_html__( 'Choose an icon', 'sitestaffr' ); ?></button>
                                <button type="button" class="button-link" id="sitestaffr-brand-icon-reset" <?php echo $sitestaffr_brand['icon_id'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Use my WordPress site icon', 'sitestaffr' ); ?></button>
                            </p>
                            <p class="description"><?php esc_html_e( 'A square version of your logo. The chat window can show it beside your business name.', 'sitestaffr' ); ?></p>
                            <p class="description" id="sitestaffr-brand-icon-source" <?php echo $sitestaffr_brand_icon_is_site ? '' : 'hidden'; ?>>
                                <?php esc_html_e( 'This is your WordPress site icon.', 'sitestaffr' ); ?>
                            </p>
                        </div>
                    </div>
                    <div class="sitestaffr-settings-save-wrap">
                        <span id="sitestaffr-brand-save-status" class="sitestaffr-inline-status" role="status"></span>
                    </div>
                </div>
            </section>

            <?php
            // ── Email Notifications ────────────────────────────────────────────
            // One home for every email the plugin sends. Two of these events were
            // previously configurable NOWHERE: the AI-visibility report silently
            // borrowed the Blog Agent's recipients, and health alerts fell back to
            // the WordPress admin — the developer, on an agency-built site.
            $sitestaffr_email_config = SiteStaffr_Email_Recipients::config();
            $sitestaffr_email_events = SiteStaffr_Email_Recipients::events();
            $sitestaffr_health_falls = SiteStaffr_Email_Recipients::health_is_falling_back();
            $sitestaffr_wp_admin     = SiteStaffr_Email_Recipients::wp_admin_email();
            ?>
            <section class="sitestaffr-settings-card sitestaffr-settings-card-email" id="sitestaffr-email-notifications">
                <header class="sitestaffr-settings-card-header">
                    <h2>
                        <span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
                        <?php esc_html_e( 'Email Notifications', 'sitestaffr' ); ?>
                    </h2>
                </header>
                <div class="sitestaffr-settings-card-body">
                    <div class="sitestaffr-email-default">
                        <label for="sitestaffr-email-default-address"><?php esc_html_e( 'Send notifications to', 'sitestaffr' ); ?></label>
                        <input
                            type="email"
                            id="sitestaffr-email-default-address"
                            class="regular-text"
                            value="<?php echo esc_attr( $sitestaffr_email_config['default']['email'] ); ?>"
                            placeholder="you@example.com"
                        />
                        <label for="sitestaffr-email-default-cc"><?php esc_html_e( 'Also copy in', 'sitestaffr' ); ?></label>
                        <input
                            type="text"
                            id="sitestaffr-email-default-cc"
                            class="regular-text sitestaffr-notification-cc-input"
                            value="<?php echo esc_attr( $sitestaffr_email_config['default']['cc'] ); ?>"
                            placeholder="manager@example.com, team@example.com"
                        />
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %d: maximum number of CC addresses. */
                                esc_html__( 'Everything below goes here unless you give it its own address. Up to %d copied addresses.', 'sitestaffr' ),
                                (int) SiteStaffr_Email_Recipients::MAX_CC
                            );
                            ?>
                        </p>
                    </div>

                    <?php if ( '' !== $sitestaffr_wp_admin ) : ?>
                        <div class="sitestaffr-integration-notice is-warning sitestaffr-email-health-warning" role="status" <?php echo $sitestaffr_health_falls ? '' : 'hidden'; ?>>
                            <?php
                            printf(
                                /* translators: %s: WordPress admin email address. */
                                esc_html__( 'With no address set, alerts about your agent going down go to %s — your WordPress admin, which on a site built by an agency is the developer rather than you.', 'sitestaffr' ),
                                '<strong>' . esc_html( $sitestaffr_wp_admin ) . '</strong>'
                            );
                            ?>
                        </div>
                    <?php endif; ?>

                    <table class="sitestaffr-email-events">
                        <?php
                        // With table-layout:fixed the column widths come from the first
                        // row — which here is a colspan group heading, so without this
                        // the three columns split evenly and the switch floats a third
                        // of the card away from the label it belongs to.
                        ?>
                        <colgroup>
                            <col class="sitestaffr-email-col-toggle" />
                            <col class="sitestaffr-email-col-what" />
                            <col class="sitestaffr-email-col-to" />
                        </colgroup>
                        <tbody>
                        <?php $sitestaffr_group_shown = ''; ?>
                        <?php foreach ( $sitestaffr_email_events as $sitestaffr_event_key => $sitestaffr_event ) : ?>
                            <?php
                            $sitestaffr_row = $sitestaffr_email_config['events'][ $sitestaffr_event_key ];
                            // An address of its own is the exception, so the fields for
                            // one stay closed until they are wanted — ten permanently
                            // empty inputs is what made five events look like a lot.
                            $sitestaffr_has_override = '' !== trim( (string) $sitestaffr_row['email'] )
                                || '' !== trim( (string) $sitestaffr_row['cc'] );
                            ?>
                            <?php if ( $sitestaffr_group_shown !== $sitestaffr_event['group'] ) : ?>
                                <?php $sitestaffr_group_shown = $sitestaffr_event['group']; ?>
                                <tr class="sitestaffr-email-group">
                                    <th colspan="3" scope="colgroup">
                                        <?php
                                        $sitestaffr_groups = SiteStaffr_Email_Recipients::groups();
                                        echo esc_html( isset( $sitestaffr_groups[ $sitestaffr_group_shown ] ) ? $sitestaffr_groups[ $sitestaffr_group_shown ] : '' );
                                        ?>
                                    </th>
                                </tr>
                            <?php endif; ?>
                            <tr class="sitestaffr-email-event<?php echo $sitestaffr_has_override ? ' has-override' : ''; ?>" data-event="<?php echo esc_attr( $sitestaffr_event_key ); ?>">
                                <td class="sitestaffr-email-event-toggle">
                                    <label class="sitestaffr-toggle-switch">
                                        <input
                                            type="checkbox"
                                            class="sitestaffr-email-event-enabled"
                                            id="sitestaffr-email-<?php echo esc_attr( $sitestaffr_event_key ); ?>"
                                            <?php checked( ! empty( $sitestaffr_row['enabled'] ) ); ?>
                                        />
                                        <span class="sitestaffr-toggle-slider"></span>
                                    </label>
                                </td>
                                <td class="sitestaffr-email-event-what">
                                    <label for="sitestaffr-email-<?php echo esc_attr( $sitestaffr_event_key ); ?>">
                                        <strong><?php echo esc_html( $sitestaffr_event['label'] ); ?></strong>
                                    </label>
                                    <span class="description"><?php echo esc_html( $sitestaffr_event['description'] ); ?></span>
                                    <?php if ( SiteStaffr_Email_Recipients::EVENT_HEALTH === $sitestaffr_event_key ) : ?>
                                        <span class="sitestaffr-email-event-scope">
                                            <label for="sitestaffr-email-health-warn">
                                                <input
                                                    type="checkbox"
                                                    class="sitestaffr-email-event-warn"
                                                    id="sitestaffr-email-health-warn"
                                                    <?php checked( ! empty( $sitestaffr_row['warn'] ) ); ?>
                                                />
                                                <?php esc_html_e( 'Warn me before it happens', 'sitestaffr' ); ?>
                                            </label>
                                            <span class="description">
                                                <?php esc_html_e( '7 days and 1 day before a trial ends, and when your voice minutes are on course to run out before they reset.', 'sitestaffr' ); ?>
                                            </span>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ( SiteStaffr_Email_Recipients::EVENT_CONVERSATION === $sitestaffr_event_key ) : ?>
                                        <?php
                                        // "Which conversations" moved here with the rest of the
                                        // conversation email settings. It decides when this event
                                        // fires, so leaving it on the agent screen would have made
                                        // it the one email setting still living somewhere else.
                                        $sitestaffr_scope = SiteStaffr_Notification_Scope::from_settings( $settings );
                                        ?>
                                        <span class="sitestaffr-email-event-scope">
                                            <label for="sitestaffr_notification_scope"><?php esc_html_e( 'Email me about', 'sitestaffr' ); ?></label>
                                            <select id="sitestaffr_notification_scope">
                                                <option value="<?php echo esc_attr( SiteStaffr_Notification_Scope::SCOPE_ALL ); ?>" <?php selected( $sitestaffr_scope, SiteStaffr_Notification_Scope::SCOPE_ALL ); ?>>
                                                    <?php esc_html_e( 'Every conversation', 'sitestaffr' ); ?>
                                                </option>
                                                <option value="<?php echo esc_attr( SiteStaffr_Notification_Scope::SCOPE_QUALIFIED ); ?>" <?php selected( $sitestaffr_scope, SiteStaffr_Notification_Scope::SCOPE_QUALIFIED ); ?>>
                                                    <?php esc_html_e( 'Qualified leads only', 'sitestaffr' ); ?>
                                                </option>
                                            </select>
                                            <span class="description">
                                                <?php esc_html_e( 'Qualified means they gave their name and a phone number or email. Either way, every conversation still appears in your dashboard.', 'sitestaffr' ); ?>
                                            </span>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="sitestaffr-email-event-to-cell">
                                    <?php
                                    // The row says where it goes. That is the question the
                                    // owner actually has, it belongs on the right where
                                    // there was nothing but empty card, and it means the
                                    // address fields only have to appear when changing it.
                                    list( $sitestaffr_to, $sitestaffr_cc ) = SiteStaffr_Email_Recipients::resolve( $sitestaffr_event_key );
                                    ?>
                                    <span class="sitestaffr-email-event-current<?php echo $sitestaffr_has_override ? '' : ' is-inherited'; ?>">
                                        <?php if ( '' !== $sitestaffr_to ) : ?>
                                            <?php echo esc_html( $sitestaffr_to ); ?>
                                            <?php if ( ! empty( $sitestaffr_cc ) ) : ?>
                                                <?php
                                                // Copied addresses are recipients too. Showing only
                                                // the primary meant a CC was invisible everywhere
                                                // except the field it was typed into.
                                                ?>
                                                <span class="sitestaffr-email-event-plus" title="<?php echo esc_attr( implode( ', ', $sitestaffr_cc ) ); ?>">
                                                    <?php
                                                    printf(
                                                        /* translators: %d: number of additional copied recipients. */
                                                        esc_html( _n( '+%d more', '+%d more', count( $sitestaffr_cc ), 'sitestaffr' ) ),
                                                        (int) count( $sitestaffr_cc )
                                                    );
                                                    ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <em><?php esc_html_e( 'No address set', 'sitestaffr' ); ?></em>
                                        <?php endif; ?>
                                    </span>
                                    <button
                                        type="button"
                                        class="button-link sitestaffr-email-event-elsewhere"
                                        aria-expanded="<?php echo $sitestaffr_has_override ? 'true' : 'false'; ?>"
                                    ><?php echo $sitestaffr_has_override ? esc_html__( 'Use the default', 'sitestaffr' ) : esc_html__( 'Change', 'sitestaffr' ); ?></button>
                                    <span class="sitestaffr-email-event-to" <?php echo $sitestaffr_has_override ? '' : 'hidden'; ?>>
                                        <input
                                            type="email"
                                            class="sitestaffr-email-event-address"
                                            value="<?php echo esc_attr( $sitestaffr_row['email'] ); ?>"
                                            placeholder="<?php esc_attr_e( 'Send this one to…', 'sitestaffr' ); ?>"
                                            aria-label="<?php
                                                /* translators: %s: the notification event name. */
                                                echo esc_attr( sprintf( __( 'Send %s to a different address', 'sitestaffr' ), $sitestaffr_event['label'] ) );
                                            ?>"
                                        />
                                        <input
                                            type="text"
                                            class="sitestaffr-email-event-cc sitestaffr-notification-cc-input"
                                            value="<?php echo esc_attr( $sitestaffr_row['cc'] ); ?>"
                                            placeholder="<?php esc_attr_e( 'Copy in (optional)', 'sitestaffr' ); ?>"
                                            aria-label="<?php
                                                /* translators: %s: the notification event name. */
                                                echo esc_attr( sprintf( __( 'Copy others in on %s', 'sitestaffr' ), $sitestaffr_event['label'] ) );
                                            ?>"
                                        />
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php
                        // Reset the App link (plugin #588; Reset round 1, number 4). Not a
                        // .sitestaffr-email-event row: the save collects those.
                        ?>
                        <tr class="sitestaffr-email-group">
                            <th colspan="3" scope="colgroup"><?php esc_html_e( 'SiteStaffr App', 'sitestaffr' ); ?></th>
                        </tr>
                        <tr class="sitestaffr-email-app" id="sitestaffr-app-link">
                            <td class="sitestaffr-email-event-toggle"><span class="rs-appicon dashicons dashicons-smartphone" aria-hidden="true"></span></td>
                            <td class="sitestaffr-email-event-what">
                                <strong><?php esc_html_e( 'Your app link', 'sitestaffr' ); ?></strong>
                                <span class="description"><?php esc_html_e( 'Every email above opens it. Your leads and agent on any phone, with no WordPress sign-in.', 'sitestaffr' ); ?></span>
                            </td>
                            <td class="sitestaffr-email-event-to-cell rs-acts">
                                <a class="button" id="sitestaffr-app-open" href="<?php echo esc_url( SiteStaffr_Leads::get_page_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the app', 'sitestaffr' ); ?> <span class="dashicons dashicons-external" aria-hidden="true"></span></a>
                                <button type="button" class="button-link rs-reset" id="sitestaffr-app-reset"><?php esc_html_e( 'Reset link', 'sitestaffr' ); ?></button>
                                <button type="button" class="button-link rs-reset" id="sitestaffr-app-devices"><?php esc_html_e( 'Remove every phone and computer', 'sitestaffr' ); ?></button>
                            </td>
                        </tr>
                        <tr class="rs-donerow" id="sitestaffr-app-devices-done" hidden>
                            <td></td>
                            <td colspan="2">
                                <div class="sitestaffr-integration-notice is-success rs-done" role="status">
                                    <p><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <span class="rs-said"></span></p>
                                </div>
                            </td>
                        </tr>
                        <tr class="rs-donerow" id="sitestaffr-app-reset-done" hidden>
                            <td></td>
                            <td colspan="2">
                                <div class="sitestaffr-integration-notice is-success rs-done" role="status">
                                    <p><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><b><?php esc_html_e( 'Link reset.', 'sitestaffr' ); ?></b> <span class="rs-said"></span></p>
                                    <?php // Filled from the reset's answer: the team as it stands then, less whoever reset. ?>
                                    <p class="rs-team" hidden>
                                        <button type="button" class="button button-primary" id="sitestaffr-app-send-team"><?php esc_html_e( 'Send the new link to your team', 'sitestaffr' ); ?></button>
                                        <span class="rs-who"></span>
                                    </p>
                                </div>
                            </td>
                        </tr>
                        </tbody>
                    </table>

                    <div class="sitestaffr-settings-save-wrap">
                        <span id="sitestaffr-email-save-status" class="sitestaffr-inline-status" role="status"></span>
                    </div>

                    <p class="description sitestaffr-email-footnote">
                        <?php esc_html_e( 'Your welcome email is sent once when you sign up and is not listed here.', 'sitestaffr' ); ?>
                        <button type="button" id="sitestaffr-email-send-test" class="button button-secondary"><?php esc_html_e( 'Send a test email', 'sitestaffr' ); ?></button>
                        <span id="sitestaffr-email-test-status" class="sitestaffr-inline-status" role="status"></span>
                    </p>
                </div>
            </section>

            <?php
            // ── Account & Connection — the first production-visible service-
            // connection surface (Diagnostics is dev-build-only).
            $sitestaffr_account_id      = (string) get_option( 'sitestaffr_account_id', '' );
            $sitestaffr_installation_id = (string) get_option( 'sitestaffr_installation_id', '' );
            $sitestaffr_is_registered   = ( '' !== $sitestaffr_account_id || '' !== $sitestaffr_installation_id );
            $sitestaffr_db_version      = (string) get_option( 'sitestaffr_db_version', '' );
            ?>
            <section class="sitestaffr-settings-card sitestaffr-settings-card-account">
                <header class="sitestaffr-settings-card-header">
                    <h2>
                        <span class="dashicons dashicons-admin-network" aria-hidden="true"></span>
                        <?php esc_html_e( 'Account & Connection', 'sitestaffr' ); ?>
                    </h2>
                </header>
                <div class="sitestaffr-settings-card-body">
                    <div class="sitestaffr-account-grid">
                        <div class="sitestaffr-account-field">
                            <label><?php esc_html_e( 'Registration', 'sitestaffr' ); ?></label>
                            <p>
                                <?php if ( $sitestaffr_is_registered ) : ?>
                                    <span class="sitestaffr-account-status is-registered"><?php esc_html_e( 'Registered', 'sitestaffr' ); ?></span>
                                <?php else : ?>
                                    <span class="sitestaffr-account-status is-unregistered"><?php esc_html_e( 'Not registered', 'sitestaffr' ); ?></span>
                                    <span class="description"><?php esc_html_e( 'Run the setup wizard to register this site.', 'sitestaffr' ); ?></span>
                                <?php endif; ?>
                            </p>
                        </div>

                        <?php if ( '' !== $sitestaffr_account_id ) : ?>
                        <div class="sitestaffr-account-field">
                            <label><?php esc_html_e( 'Account ID', 'sitestaffr' ); ?></label>
                            <p>
                                <code class="sitestaffr-call-sid-code sitestaffr-account-id-code" title="<?php esc_attr_e( 'Click to copy', 'sitestaffr' ); ?>"><?php echo esc_html( $sitestaffr_account_id ); ?></code>
                            </p>
                            <p class="description"><?php esc_html_e( 'Include this when contacting SiteStaffr support.', 'sitestaffr' ); ?></p>
                        </div>
                        <?php endif; ?>

                        <div class="sitestaffr-account-field">
                            <label><?php esc_html_e( 'Service Connection', 'sitestaffr' ); ?></label>
                            <p>
                                <button type="button" class="button" id="sitestaffr-test-connection">
                                    <span class="dashicons dashicons-update" aria-hidden="true"></span>
                                    <?php esc_html_e( 'Test connection', 'sitestaffr' ); ?>
                                </button>
                                <span id="sitestaffr-test-connection-status" class="sitestaffr-inline-status"></span>
                            </p>
                        </div>

                        <div class="sitestaffr-account-field">
                            <label><?php esc_html_e( 'Versions', 'sitestaffr' ); ?></label>
                            <p>
                                <?php
                                echo esc_html( sprintf(
                                    /* translators: 1: plugin version, 2: database schema version */
                                    __( 'Plugin %1$s · Database %2$s', 'sitestaffr' ),
                                    SITESTAFFR_VERSION,
                                    '' !== $sitestaffr_db_version ? $sitestaffr_db_version : SITESTAFFR_VERSION
                                ) );
                                ?>
                            </p>
                        </div>

                        <?php
                        // Agency (#520): which agency can manage this site's billing. One of three
                        // states shows; the settings script refreshes it from the middleware on load.
                        if ( $sitestaffr_is_registered ) :
                            $sitestaffr_agency_view = SiteStaffr_Admin::agency_view();
                            $sitestaffr_agency_on   = $sitestaffr_agency_view['status'];
                            ?>
                        <div class="sitestaffr-account-field sitestaffr-agency-field" id="sitestaffr-agency" data-agency-status="<?php echo esc_attr( $sitestaffr_agency_on ); ?>">
                            <label for="sitestaffr-agency-code-settings"><?php esc_html_e( 'Agency', 'sitestaffr' ); ?></label>
                            <div class="sitestaffr-agency">
                                <div class="sitestaffr-integration-notice is-success sitestaffr-agency-done" data-agency-part="done" role="status" hidden></div>

                                <div data-agency-part="connected" <?php echo 'connected' === $sitestaffr_agency_on ? '' : 'hidden'; ?>>
                                    <p class="sitestaffr-agency-line">
                                        <span class="sitestaffr-agency-name">
                                            <span class="sitestaffr-agency-badge" aria-hidden="true" data-agency-slot="initials"><?php echo esc_html( $sitestaffr_agency_view['initials'] ); ?></span>
                                            <span data-agency-slot="name"><?php echo esc_html( $sitestaffr_agency_view['name'] ); ?></span>
                                        </span>
                                        <span class="sitestaffr-integration-status is-connected"><span class="sitestaffr-integration-dot" aria-hidden="true"></span><?php esc_html_e( 'Connected', 'sitestaffr' ); ?></span>
                                    </p>
                                    <p data-agency-slot="access"><?php echo esc_html( $sitestaffr_agency_view['access'] ); ?></p>
                                    <p data-agency-slot="since"><?php echo esc_html( $sitestaffr_agency_view['since'] ); ?></p>
                                    <div class="sitestaffr-agency-acts">
                                        <button type="button" class="button" id="sitestaffr-agency-remove" data-confirm="<?php echo esc_attr( $sitestaffr_agency_view['remove_confirm'] ); ?>"><?php esc_html_e( 'Remove agency access', 'sitestaffr' ); ?></button>
                                    </div>
                                </div>

                                <div class="sitestaffr-agency-notice" data-agency-part="removed" role="status" <?php echo 'removed' === $sitestaffr_agency_on ? '' : 'hidden'; ?>>
                                    <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                                    <div>
                                        <p class="sitestaffr-agency-notice-title" data-agency-slot="removed_title"><?php echo esc_html( $sitestaffr_agency_view['removed_title'] ); ?></p>
                                        <p data-agency-slot="removed_body"><?php echo esc_html( $sitestaffr_agency_view['removed_body'] ); ?></p>
                                    </div>
                                    <button type="button" class="sitestaffr-agency-dismiss" id="sitestaffr-agency-dismiss" aria-label="<?php esc_attr_e( 'Dismiss', 'sitestaffr' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
                                </div>

                                <div data-agency-part="form" <?php echo 'connected' === $sitestaffr_agency_on ? 'hidden' : ''; ?>>
                                    <p class="sitestaffr-agency-head" data-agency-part="none" <?php echo 'none' === $sitestaffr_agency_on ? '' : 'hidden'; ?>><?php esc_html_e( 'No agency is connected to this site.', 'sitestaffr' ); ?></p>
                                    <p class="sitestaffr-agency-removed-help" data-agency-part="removed" data-agency-slot="removed_help" <?php echo 'removed' === $sitestaffr_agency_on ? '' : 'hidden'; ?>><?php echo esc_html( $sitestaffr_agency_view['removed_help'] ); ?></p>
                                    <div class="sitestaffr-agency-row">
                                        <input type="text" id="sitestaffr-agency-code-settings" class="sitestaffr-agency-input" placeholder="<?php esc_attr_e( 'Example: STUDIO-7K2Q-H8WN', 'sitestaffr' ); ?>" autocomplete="off" spellcheck="false" maxlength="40">
                                        <button type="button" class="button" id="sitestaffr-agency-connect"><?php esc_html_e( 'Connect', 'sitestaffr' ); ?></button>
                                    </div>
                                    <p class="sitestaffr-agency-msg" id="sitestaffr-agency-msg" role="status" hidden></p>
                                    <p class="sitestaffr-agency-help"><a href="https://sitestaffr.com/help/agency-codes/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How agency codes work', 'sitestaffr' ); ?></a></p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <?php
            // ── Integrations — connect a CRM so qualified leads flow there in real time.
            $sitestaffr_sf_return = isset( $_GET['salesforce'] ) ? sanitize_key( wp_unslash( $_GET['salesforce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag from the OAuth redirect.
            if ( class_exists( 'SiteStaffr_Salesforce' ) ) :
                // A fresh OAuth return should reflect reality immediately, not the cache.
                if ( 'connected' === $sitestaffr_sf_return || 'error' === $sitestaffr_sf_return ) {
                    delete_transient( SiteStaffr_Salesforce::STATUS_TRANSIENT );
                }
                // Never-connected sites skip the middleware round-trip entirely — the
                // Settings page must not block on a Salesforce call it doesn't need.
                if ( get_option( SiteStaffr_Salesforce::CONNECTED_FLAG ) || 'connected' === $sitestaffr_sf_return ) {
                    $sitestaffr_sf_status = SiteStaffr_Salesforce::get_status();
                } else {
                    $sitestaffr_sf_status = array( 'connected' => false );
                }
                $sitestaffr_sf_connected = ! empty( $sitestaffr_sf_status['connected'] );
                $sitestaffr_sf_nonce     = wp_create_nonce( 'sitestaffr_ajax_nonce' );
                ?>
                <section class="sitestaffr-settings-card sitestaffr-settings-card-integrations">
                    <header class="sitestaffr-settings-card-header">
                        <h2>
                            <span class="dashicons dashicons-networking" aria-hidden="true"></span>
                            <?php esc_html_e( 'Integrations', 'sitestaffr' ); ?>
                        </h2>
                    </header>
                    <div class="sitestaffr-settings-card-body">
                        <?php if ( 'connected' === $sitestaffr_sf_return ) : ?>
                            <div class="sitestaffr-integration-notice is-success"><?php esc_html_e( 'Salesforce connected. New qualified leads will now sync automatically.', 'sitestaffr' ); ?></div>
                        <?php elseif ( 'error' === $sitestaffr_sf_return ) : ?>
                            <div class="sitestaffr-integration-notice is-error"><?php esc_html_e( 'Salesforce connection did not complete. Please try connecting again.', 'sitestaffr' ); ?></div>
                        <?php endif; ?>

                        <div class="sitestaffr-integration">
                            <div class="sitestaffr-integration-logo">
                                <img src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/salesforce-logo.svg?v=' . SITESTAFFR_VERSION ); ?>" alt="<?php esc_attr_e( 'Salesforce', 'sitestaffr' ); ?>" />
                            </div>
                            <div class="sitestaffr-integration-main">
                                <div class="sitestaffr-integration-heading">
                                    <span class="sitestaffr-integration-name"><?php esc_html_e( 'Salesforce', 'sitestaffr' ); ?></span>
                                    <?php if ( $sitestaffr_sf_connected ) : ?>
                                        <span class="sitestaffr-integration-status is-connected">
                                            <span class="sitestaffr-integration-dot" aria-hidden="true"></span>
                                            <?php
                                            if ( ! empty( $sitestaffr_sf_status['org_name'] ) ) {
                                                echo esc_html( sprintf(
                                                    /* translators: %s: Salesforce org name */
                                                    __( 'Connected · %s', 'sitestaffr' ),
                                                    $sitestaffr_sf_status['org_name']
                                                ) );
                                            } else {
                                                esc_html_e( 'Connected', 'sitestaffr' );
                                            }
                                            ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <p class="sitestaffr-integration-desc">
                                    <?php esc_html_e( 'Send every qualified lead to your Salesforce as a Lead record in real time — contact, recap, and a link to the full conversation.', 'sitestaffr' ); ?>
                                </p>
                                <?php if ( isset( $sitestaffr_sf_status['edition_ok'] ) && false === $sitestaffr_sf_status['edition_ok'] ) : ?>
                                    <p class="description sitestaffr-sf-edition-warning"><?php esc_html_e( "Your Salesforce edition doesn't include REST API access, which this integration requires (Enterprise/Unlimited, or Professional with the API add-on).", 'sitestaffr' ); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="sitestaffr-integration-action">
                                <?php if ( $sitestaffr_sf_connected ) : ?>
                                    <button type="button" class="button" id="sitestaffr-sf-disconnect"><?php esc_html_e( 'Disconnect', 'sitestaffr' ); ?></button>
                                <?php else : ?>
                                    <button type="button" class="button button-primary" id="sitestaffr-sf-connect"><?php esc_html_e( 'Connect Salesforce', 'sitestaffr' ); ?></button>
                                <?php endif; ?>
                                <span id="sitestaffr-sf-status" class="sitestaffr-inline-status"></span>
                            </div>
                        </div>
                        <?php if ( ! $sitestaffr_sf_connected ) : ?>
                            <p class="sitestaffr-integration-hint">
                                <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                                <?php esc_html_e( 'When you connect, Salesforce shows a standard security notice for third-party apps — that\'s expected. Just click Allow to finish.', 'sitestaffr' ); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </section>
                <script>
                ( function () {
                    var nonce = '<?php echo esc_js( $sitestaffr_sf_nonce ); ?>';
                    var statusEl = document.getElementById( 'sitestaffr-sf-status' );
                    var connectBtn = document.getElementById( 'sitestaffr-sf-connect' );
                    var disconnectBtn = document.getElementById( 'sitestaffr-sf-disconnect' );
                    var connectingLabel = '<?php echo esc_js( __( 'Connecting…', 'sitestaffr' ) ); ?>';
                    var disconnectingLabel = '<?php echo esc_js( __( 'Disconnecting…', 'sitestaffr' ) ); ?>';
                    function post( action, busyLabel, onDone ) {
                        if ( statusEl ) { statusEl.textContent = busyLabel; }
                        var body = new URLSearchParams();
                        body.append( 'action', action );
                        body.append( 'nonce', nonce );
                        fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body } )
                            .then( function ( r ) { return r.json(); } )
                            .then( onDone )
                            .catch( function () { if ( statusEl ) { statusEl.textContent = '<?php echo esc_js( __( 'Something went wrong. Please try again.', 'sitestaffr' ) ); ?>'; } } );
                    }
                    if ( connectBtn ) {
                        connectBtn.addEventListener( 'click', function () {
                            post( 'sitestaffr_sf_connect', connectingLabel, function ( res ) {
                                if ( res && res.success && res.data && res.data.authorize_url ) {
                                    window.location = res.data.authorize_url;
                                } else if ( statusEl ) {
                                    statusEl.textContent = ( res && res.data && res.data.message ) || '<?php echo esc_js( __( 'Could not start the connection.', 'sitestaffr' ) ); ?>';
                                }
                            } );
                        } );
                    }
                    if ( disconnectBtn ) {
                        disconnectBtn.addEventListener( 'click', function () {
                            if ( ! window.confirm( '<?php echo esc_js( __( 'Disconnect Salesforce? New leads will stop syncing there.', 'sitestaffr' ) ); ?>' ) ) { return; }
                            post( 'sitestaffr_sf_disconnect', disconnectingLabel, function ( res ) {
                                if ( res && res.success ) { window.location.reload(); }
                                else if ( statusEl ) { statusEl.textContent = ( res && res.data && res.data.message ) || '<?php echo esc_js( __( 'Could not disconnect.', 'sitestaffr' ) ); ?>'; }
                            } );
                        } );
                    }
                } )();
                </script>
            <?php endif; ?>

            <?php include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/spam-protection-card.php'; ?>
        </div>

    </div>

    <!-- Settings page JS enqueued via class-sitestaffr-admin.php (sitestaffr-settings-page.js) -->
    <!-- Email Notification Settings moved to My AI Agent → Voice & Behavior (each agent owns its notifications). -->

</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
