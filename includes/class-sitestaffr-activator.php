<?php
/**
 * Fired during plugin activation.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @author     SiteStaffr
 */
class SiteStaffr_Activator {

    /**
     * Activate the plugin.
     *
     * Creates necessary database tables and sets default options.
     *
     * @since    1.0.0
     */
    public static function activate() {
        // Load database class
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-database.php';

        // Create database tables
        SiteStaffr_Database::create_tables();

        // Conversation insights: deactivation deletes the backfill flag and its cron events, so
        // a reactivated site starts the backfill again. Rows not yet analyzed still have
        // insights_at NULL, so it resumes where it stopped. A no-op while the flag is set.
        if ( ! class_exists( 'SiteStaffr_Conversation_Insights' ) ) {
            require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-conversation-insights.php';
        }
        SiteStaffr_Conversation_Insights::start_backfill();

        // Set default options
        add_option( 'sitestaffr_version', SITESTAFFR_VERSION );

        // Set middleware URL if not already configured
        add_option( 'sitestaffr_middleware_url', 'https://sitestaffr-middleware-375589245036.us-central1.run.app' );

        // SECURITY: Generate API secret for middleware authentication if not exists
        $api_secret = get_option( 'sitestaffr_api_secret' );
        if ( empty( $api_secret ) ) {
            // Generate cryptographically secure random secret (64 hex characters = 32 bytes)
            $api_secret = bin2hex( random_bytes( 32 ) );
            update_option( 'sitestaffr_api_secret', $api_secret );
            SiteStaffr_Logger::legacy( 'SiteStaffr Activator: Generated new API secret for middleware authentication' );
        }

        // Create local identity only; defer network registration until setup is completed.
        // Compliance: avoid activation-time "phone-home" before explicit admin onboarding.
        if ( class_exists( 'SiteStaffr_Site_Registration' ) ) {
            SiteStaffr_Site_Registration::get_or_create_installation_id();
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr Activator: Site registration class not loaded, identity initialization skipped' );
        }

        // Set activation redirect transient (first activation only).
        if ( ! get_option( 'sitestaffr_activation_redirect_done', false ) ) {
            set_transient( 'sitestaffr_activation_redirect', true, 30 );
        }

        // AI-Visibility Tracker: arm the monthly cron tick. No plugin-side
        // enable toggle to check — see SiteStaffr_Visibility::reschedule().
        // The main plugin bootstrap is already loaded by this point (WP
        // include_once's the plugin file before firing the activation hook),
        // so this require_once + reschedule() is an idempotent
        // belt-and-suspenders call, not a load-time necessity.
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-visibility.php';
        SiteStaffr_Visibility::reschedule();

        // Chat window: a fresh install gets Refined, the newer, quieter look. An
        // upgrade must NOT take this path — add_option() is a no-op once the option
        // exists, so a site that already has sitestaffr_widget_settings keeps reading
        // Signature as its per-key fallback (SiteStaffr_Widget_Settings_Provider::chat_style()),
        // exactly the look it has always rendered, with no migration required.
        //
        // #395: the seed writes no panel_* key at all, not panel_look and never panel_version.
        // Nothing a visitor sees changes until the owner saves: the setup wizard's "Your chat
        // window" screen, or the owner's first save on the Chat Window tab, is the only thing
        // that sets panel_version. A seeded panel_look would make the one-time migration
        // (SiteStaffr_Panel_Look::maybe_migrate) skip this site, so an owner who customizes the
        // legacy Refined panel for months would never get its Concierge mapping or have their
        // color and corner changes kept as theirs. The migration maps Refined to Concierge
        // (spec 4.7); a new site picks its look on the wizard's "Your chat window" screen.
        require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-widget-settings-provider.php';
        if ( false === get_option( 'sitestaffr_widget_settings' ) ) {
            add_option(
                'sitestaffr_widget_settings',
                array_merge(
                    array(
                        'chat_preset' => 'refined',
                        // A new site starts on a filled icon (#707); older sites keep the one they show.
                        'fixed_icon'  => 'fill-chat',
                    ),
                    SiteStaffr_Widget_Settings_Provider::CHAT_PRESETS['refined']
                )
            );
        }

        // Flush rewrite rules
        flush_rewrite_rules();
    }
}
