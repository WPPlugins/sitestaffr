<?php
/**
 * The core plugin class.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @author     SiteStaffr
 */
class SiteStaffr {

    /**
     * The loader that's responsible for maintaining and registering all hooks that power
     * the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      SiteStaffr_Loader    $loader    Maintains and registers all hooks for the plugin.
     */
    protected $loader;

    /**
     * The unique identifier of this plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $plugin_name    The string used to uniquely identify this plugin.
     */
    protected $plugin_name;

    /**
     * The current version of the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $version    The current version of the plugin.
     */
    protected $version;

    /**
     * Define the core functionality of the plugin.
     *
     * Set the plugin name and the plugin version that can be used throughout the plugin.
     * Load the dependencies, define the locale, and set the hooks for the admin area and
     * the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function __construct() {
        $this->version = SITESTAFFR_VERSION;
        $this->plugin_name = 'sitestaffr';

        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_webhook_hooks();
        $this->define_rest_api_hooks();
        $this->define_domain_verification_hooks();
        $this->define_ai_summary_hooks();
        $this->define_email_hooks();
        $this->define_widget_hooks();
        $this->define_transcript_viewer_hooks();
    }

    /**
     * Load the required dependencies for this plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function load_dependencies() {
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-loader.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-database.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-logger.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-setup-api.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-text.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-business-hours.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-contact-details.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-business-enrichment.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-rest-api.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-ban-manager.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-auth-token.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-account-contact.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-found-via.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-site-registration.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-call-manager.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/sitestaffr-source-chunks.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-ai-client.php';

        /**
         * Who gets which notification email: one answer, read by the sender, the
         * settings screen and the manual "Email this" pickers alike.
         */
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-email-recipients.php';

        /**
         * The brand (colors and logo), followed by the widget, the button and the
         * Blog Agent's images.
         */
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-brand.php';

        /**
         * The chat button's filled icons, the owner's uploaded icon and its halo (#707).
         */
        require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-launcher-icon.php';

        /**
         * Match my site: the color, font and corners the owner's theme already uses (#395).
         */
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-site-style.php';

        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-email-notifications.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-ai-summary-generator.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-manager.php';
        // Plan labels and minutes for the owner emails, which send from billing refreshes anywhere.
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-keep-voice.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-billing-state.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-wizard-plan-state.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-free-plan.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-header-status.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-conversation-compressor.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-magic-link.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-transcript-viewer.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-leads.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-leads-page.php';
        // SiteStaffr App: the link shows a locked page; an emailed code or a passkey unlocks it.
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-app-grants.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-app-access.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-app-codes.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-health-terms.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-app.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-app-agent.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-app-emails.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-app-health-terms.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-health-terms-page.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-health-terms-wizard.php';
        SiteStaffr_Health_Terms_Wizard::init();
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-app-reset.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-app-passkeys.php';
        SiteStaffr_App_Passkeys::init();
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-leads-everyone.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-notification-scope.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-agent-health-alerts.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-heads-up.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-weekly-summary.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-salesforce.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-dashboard-triage.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-dashboard-report.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-dashboard-print.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-paper.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-conversation-insights.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-coaching.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-test-mode.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-report.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-blog-review.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-theme-text.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-content-chunker.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-knowledge-manager.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-manual-knowledge.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-custom-instructions.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-knowledge-coverage.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-review-ask.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-getting-started.php';

        /**
         * Page Cards: a one-line, linkable directory entry per published page, so the
         * agent can point a visitor at a page with no indexed content of its own.
         */
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-page-cards.php';

        /**
         * Panel Questions - the three common questions on the chat panel's first screen,
         * suggested from the page cards above (#395).
         */
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-panel-questions.php';

        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-visibility.php';

        /**
         * Background Business Identity job: learns the site on cron so the work
         * survives the owner closing the wizard tab.
         */
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-identity-job.php';
        add_action( 'sitestaffr_identity_job_tick', array( 'SiteStaffr_Identity_Job', 'tick' ) );
        // A brand-new site may have no visitors to drive WP-Cron, and some hosts drop
        // cron events. Every admin page load re-arms an unfinished job.
        add_action( 'admin_init', array( 'SiteStaffr_Identity_Job', 'ensure_scheduled' ) );
        add_action( 'admin_init', array( 'SiteStaffr_Theme_Text', 'note_start' ) );
        // Updating is one operation: read new and edited pages, rewrite the profile. It runs
        // on Update now or, for owners who opted in, minutes after a content change.
        // There is no recurring pass; 1.42.10's daily one is retired on upgrade.
        add_action( 'sitestaffr_knowledge_auto_index', array( 'SiteStaffr_Identity_Job', 'auto_index' ) );
        add_action( 'admin_init', array( 'SiteStaffr_Identity_Job', 'retire_daily_auto_index' ) );
        add_action( 'save_post', array( 'SiteStaffr_Identity_Job', 'on_content_changed' ), 10, 2 );

        // Embeds what the job stored as text only, and what older versions left that way.
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-embed-backfill.php';
        add_action( SiteStaffr_Embed_Backfill::HOOK, array( 'SiteStaffr_Embed_Backfill', 'run' ) );
        add_action( 'admin_init', array( 'SiteStaffr_Embed_Backfill', 'ensure_scheduled' ) );
        if ( wp_doing_cron() ) {
            // An owner may not open wp-admin for weeks after an update.
            add_action( 'init', array( 'SiteStaffr_Embed_Backfill', 'ensure_scheduled' ) );
        }

        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-blog-manager.php';

        /**
         * Google Searches - the site's Search Console searches via Google's Site Kit, for
         * Blog Agent topic planning. SiteStaffr never holds the customer's Google access.
         */
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-google-searches.php';
        SiteStaffr_Google_Searches::init();

        // Retries featured-image attachment after a failed inline sideload.
        add_action( 'sitestaffr_attach_blog_image', array( 'SiteStaffr_Blog_Manager', 'process_pending_blog_image' ) );

        // Autopilot: the tick generates the post and reschedules itself.
        add_action( 'sitestaffr_blog_autopilot_tick', array( 'SiteStaffr_Blog_Manager', 'run_autopilot_tick' ) );

        // Same self-rescheduling pattern, monthly and with no plugin-side enable toggle;
        // see SiteStaffr_Visibility::reschedule() for why.
        add_action( 'sitestaffr_visibility_tick', array( 'SiteStaffr_Visibility', 'run_tick' ) );

        // Agent-health alerts ride the billing-cache refresh rather than their own cron.
        add_action( 'sitestaffr_billing_cache_refreshed', array( 'SiteStaffr_Agent_Health_Alerts', 'maybe_alert' ) );
        add_action( 'sitestaffr_billing_cache_refreshed', array( 'SiteStaffr_Free_Plan', 'maybe_send_denied_email' ) );
        // The heads-up before the agent stops (trial ending, voice minutes running out) rides it too (#533).
        add_action( 'sitestaffr_billing_cache_refreshed', array( 'SiteStaffr_Heads_Up', 'maybe_warn' ) );

        // The Monday summary (#533). Hourly, re-armed on `init` so a site nobody opens in wp-admin still sends it.
        add_action( SiteStaffr_Weekly_Summary::HOOK, array( 'SiteStaffr_Weekly_Summary', 'run_tick' ) );
        add_action( SiteStaffr_Weekly_Summary::HOOK, array( 'SiteStaffr_Health_Terms', 'refresh' ) );
        add_action( 'init', array( 'SiteStaffr_Weekly_Summary', 'schedule' ) );

        // Pull-delivery poller: recovers posts whose middleware push was blocked
        // by host bot-protection (parked middleware-side, 24h TTL). Every 5 min.
        add_filter( 'cron_schedules', function ( $schedules ) { // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- 5 min is the pull-delivery SLA.
            if ( ! isset( $schedules['sitestaffr_five_minutes'] ) ) {
                $schedules['sitestaffr_five_minutes'] = array(
                    'interval' => 5 * MINUTE_IN_SECONDS,
                    'display'  => __( 'Every 5 minutes (SiteStaffr)', 'sitestaffr' ),
                );
            }
            return $schedules;
        } );
        add_action( 'sitestaffr_blog_pickup_poll', array( 'SiteStaffr_Blog_Manager', 'pickup_poll' ) );
        // Fail rows stuck 'generating' >30 min: a middleware deploy mid-generation kills its
        // background pipeline silently. A payload that survives still self-heals a swept row
        // via the import path.
        add_action( 'sitestaffr_blog_pickup_poll', array( 'SiteStaffr_Blog_Manager', 'sweep_stuck_jobs' ) );
        // Fast path for the same failure: the middleware marks in-flight jobs failed and
        // retryable on SIGTERM, so the next tick recovers them instead of the 30-min sweep.
        add_action( 'sitestaffr_blog_pickup_poll', array( 'SiteStaffr_Blog_Manager', 'recover_interrupted_jobs' ) );

        // Batch planning takes ~30-60s middleware-side, so it never runs on a page load or skip.
        add_action( 'sitestaffr_blog_reservoir_refill', array( 'SiteStaffr_Blog_Manager', 'fetch_reservoir_batch' ) );
        add_action( 'admin_init', function () {
            if ( ! wp_next_scheduled( 'sitestaffr_blog_pickup_poll' ) ) {
                wp_schedule_event( time() + MINUTE_IN_SECONDS, 'sitestaffr_five_minutes', 'sitestaffr_blog_pickup_poll' );
            }
        } );

        // On `init`, not admin_init, so a Blog Agent cron run sees the same answer.
        add_action( 'init', array( 'SiteStaffr_Brand', 'maybe_migrate' ) );

        add_action( 'init', function () {
            require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-widget-settings-provider.php';
            SiteStaffr_Widget_Settings_Provider::maybe_migrate_chat_style();
            // After the 1.58 rewrite above, so the preset is read in its current meaning (#395).
            require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-panel-look.php';
            SiteStaffr_Panel_Look::maybe_migrate();
        } );

        // Self-heal: deactivation clears the cron event, so re-arm it on the next admin visit.
        add_action( 'admin_init', function () {
            $blog_settings = SiteStaffr_Blog_Manager::get_settings();
            if ( ! empty( $blog_settings['autopilot_enabled'] ) && ! wp_next_scheduled( 'sitestaffr_blog_autopilot_tick' ) ) {
                SiteStaffr_Blog_Manager::reschedule_autopilot();
            }
        } );

        // Same self-heal for the visibility tracker's monthly tick.
        add_action( 'admin_init', function () {
            if ( ! wp_next_scheduled( 'sitestaffr_visibility_tick' ) ) {
                SiteStaffr_Visibility::reschedule();
            }
        } );

        // Blog Agent content index (de-dup and internal-link source): invalidate on any
        // publish, edit or status change, with a daily cron as the backstop rebuild.
        add_action( 'save_post', array( 'SiteStaffr_Blog_Manager', 'clear_content_index_cache' ) );
        add_action( 'transition_post_status', array( 'SiteStaffr_Blog_Manager', 'clear_content_index_cache' ) );
        add_action( SiteStaffr_Blog_Manager::CONTENT_INDEX_CRON, array( 'SiteStaffr_Blog_Manager', 'rebuild_content_index' ) );
        add_action( 'admin_init', function () {
            if ( ! wp_next_scheduled( SiteStaffr_Blog_Manager::CONTENT_INDEX_CRON ) ) {
                wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', SiteStaffr_Blog_Manager::CONTENT_INDEX_CRON );
            }
        } );

        add_action( 'wp_enqueue_scripts', array( 'SiteStaffr_Blog_Manager', 'enqueue_faq_styles' ) );

        // Page Expert Mode navigation reads this cache.
        add_action( 'save_post', array( 'SiteStaffr_Knowledge_Manager', 'clear_site_pages_cache' ) );
        add_action( 'deleted_post', array( 'SiteStaffr_Knowledge_Manager', 'clear_site_pages_cache' ) );
        // Once Polylang is off, its languages' lists can no longer be found to clear.
        add_action( 'deactivated_plugin', array( 'SiteStaffr_Knowledge_Manager', 'clear_site_pages_cache' ) );
        // A page the owner takes down is forgotten, whether or not automatic updates are on.
        add_action( 'save_post', array( 'SiteStaffr_Knowledge_Manager', 'on_post_saved' ) );
        add_action( 'deleted_post', array( 'SiteStaffr_Knowledge_Manager', 'on_post_deleted' ), 10, 2 );
        // The Settings notice reports how much the agent has left to read from a cached count.
        add_action( 'save_post', array( 'SiteStaffr_Admin', 'clear_needs_index_count_cache' ) );
        add_action( 'deleted_post', array( 'SiteStaffr_Admin', 'clear_needs_index_count_cache' ) );
        // The header's "Not on your site" asks whether any page holds a placed button.
        add_action( 'save_post', array( 'SiteStaffr_Header_Status', 'forget_button_placed' ) );
        add_action( 'deleted_post', array( 'SiteStaffr_Header_Status', 'forget_button_placed' ) );

        // Page cards: publishing queues a card, editing requeues it, trashing removes it.
        // The work happens on cron so no admin page load waits on it.
        add_action( 'save_post', array( 'SiteStaffr_Page_Cards', 'on_post_saved' ), 10, 2 );
        add_action( 'wp_trash_post', array( 'SiteStaffr_Page_Cards', 'on_post_trashed' ) );
        add_action( 'before_delete_post', array( 'SiteStaffr_Page_Cards', 'on_post_trashed' ) );
        add_action( 'sitestaffr_page_card_build', array( 'SiteStaffr_Page_Cards', 'process_queue' ) );

        // A site that already had pages when the plugin updated would otherwise never get a
        // directory, because the hooks above only card newly saved pages.
        add_action( 'admin_init', array( 'SiteStaffr_Page_Cards', 'maybe_bootstrap' ) );

        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-spam-check.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-form-submissions.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'public/class-sitestaffr-public-ajax-router.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'public/class-sitestaffr-public-request-guards.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'public/class-sitestaffr-public-middleware-client.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'public/modules/class-sitestaffr-widget-module-loader.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'public/class-sitestaffr-public-conversation-usage.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-conversation-thread.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'public/class-sitestaffr-widget.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'public/class-sitestaffr-button-widget.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'public/class-sitestaffr-form-endpoint.php';
        require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-form-renderer.php';

        $this->loader = new SiteStaffr_Loader();
    }

    /**
     * Register all of the hooks related to the admin area functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_admin_hooks() {
        $plugin_admin = new SiteStaffr_Admin( $this->get_plugin_name(), $this->get_version() );

        $this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
        $this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );
        $this->loader->add_action( 'admin_menu', $plugin_admin, 'add_admin_menu' );
        $this->loader->add_action( 'admin_init', $plugin_admin, 'register_settings' );

        // Mandatory blocking: the wizard redirect.
        $this->loader->add_action( 'admin_init', $plugin_admin, 'maybe_redirect_to_wizard' );

        $this->loader->add_action( 'admin_init', $plugin_admin, 'maybe_redirect_after_activation' );

        $this->loader->add_filter( 'admin_title', $plugin_admin, 'filter_admin_title', 10, 2 );

        // Staging-only: reset description generation count via URL parameter
        $this->loader->add_action( 'admin_init', $plugin_admin, 'maybe_reset_staging_gen_count' );

        $this->loader->add_action( 'admin_notices', $plugin_admin, 'show_setup_incomplete_notice' );
        $this->loader->add_action( 'admin_notices', $plugin_admin, 'show_minutes_exhausted_notice' );

        $this->loader->add_action( 'admin_bar_menu', $plugin_admin, 'add_admin_bar_menu', 80 );

        // Register wp_ajax_* handlers here, not on admin_init: admin-ajax.php looks for
        // them after admin_init fires, so a handler registered there can be missed.
        $this->loader->add_action( 'wp_ajax_sitestaffr_save_wizard', $plugin_admin, 'ajax_save_wizard' );

        // The wizard starts and polls the identity job; the work runs on cron.
        $this->loader->add_action( 'wp_ajax_sitestaffr_start_identity_job', $plugin_admin, 'ajax_start_identity_job' );
        $this->loader->add_action( 'wp_ajax_sitestaffr_identity_job_status', $plugin_admin, 'ajax_identity_job_status' );

        // The Dashboard's printable report (plugin #446). admin_post_ only, never nopriv: login-only.
        $this->loader->add_action( 'admin_post_' . SiteStaffr_Dashboard_Print::ACTION, 'SiteStaffr_Dashboard_Print', 'render' );

        // "Try your agent" mints its test token on click, so the link never goes stale (plugin #460).
        $this->loader->add_action( 'admin_post_' . SiteStaffr_Test_Mode::LAUNCH_ACTION, 'SiteStaffr_Test_Mode', 'handle_launch' );

        // Other plugins enqueue block editor scripts that cause wp.data undefined errors on the wizard page.
        $this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'dequeue_block_editor_scripts_late', 999 );
    }

    /**
     * Register all of the hooks related to webhook functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_webhook_hooks() {
        $plugin_setup_api = new SiteStaffr_Setup_API();

        $this->loader->add_action( 'rest_api_init', $plugin_setup_api, 'register_routes' );
    }

    /**
     * Register all of the hooks related to REST API functionality
     * for middleware integration.
     *
     * @since    0.11.88
     * @access   private
     */
    private function define_rest_api_hooks() {
        // Defensive load guard: prevent full-site fatal if this class file
        // was missed in deployment or failed to load for any reason.
        if ( ! class_exists( 'SiteStaffr_REST_API' ) ) {
            $rest_api_path = SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-rest-api.php';
            if ( file_exists( $rest_api_path ) ) {
                require_once $rest_api_path;
            }
        }

        if ( ! class_exists( 'SiteStaffr_REST_API' ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr: REST API class unavailable; skipping REST route registration to avoid fatal.' );
            return;
        }

        $plugin_rest_api = new SiteStaffr_REST_API();

        $this->loader->add_action( 'rest_api_init', $plugin_rest_api, 'register_routes' );
    }

    /**
     * Register the hook that serves the domain-ownership verification challenge (#222).
     *
     * @since    1.54.2
     * @access   private
     */
    private function define_domain_verification_hooks() {
        // Defensive load guard: prevent full-site fatal if this class file
        // was missed in deployment or failed to load for any reason.
        if ( ! class_exists( 'SiteStaffr_Domain_Verification' ) ) {
            $domain_verification_path = SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-domain-verification.php';
            if ( file_exists( $domain_verification_path ) ) {
                require_once $domain_verification_path;
            }
        }

        if ( ! class_exists( 'SiteStaffr_Domain_Verification' ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr: Domain verification class unavailable; skipping challenge hook to avoid fatal.' );
            return;
        }

        $this->loader->add_action( 'init', 'SiteStaffr_Domain_Verification', 'maybe_serve_token', 1 );
    }

    /**
     * Register all of the hooks related to email notifications.
     *
     * The sitestaffr_call_completed action fires when a call ends with ANY
     * terminal status (completed, no-answer, failed, busy, canceled), including
     * when callers hang up mid-conversation.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_email_hooks() {
        $email_notifications = new SiteStaffr_Email_Notifications();

        $this->loader->add_action( 'sitestaffr_call_completed', $email_notifications, 'send_call_notification', 10, 2 );

        // Send-once guarded.
        $this->loader->add_action( 'sitestaffr_setup_wizard_completed', $email_notifications, 'send_welcome_email' );

    }

    /**
     * Register AI Summary Generator hooks.
     *
     * Auto-generates and stores AI summaries when calls complete.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_ai_summary_hooks() {
        $ai_summary_generator = new SiteStaffr_AI_Summary_Generator();

        // Registered HERE, not in the constructor, to prevent duplicate registration.
        // Args: $call_id, $call_status, $contact_fields, $submission_source.
        $this->loader->add_action( 'sitestaffr_call_completed', $ai_summary_generator, 'generate_and_store_summary', 5, 4 );

        // Takes 3 of the 4 args: $call_id, $call_status, $contact_fields.
        $this->loader->add_action( 'sitestaffr_call_completed', 'SiteStaffr_Leads', 'maybe_flag_qualified_lead', 5, 3 );

        // After the lead step stores lead_phone/lead_email: a banned one locks the device (#647).
        $this->loader->add_action( 'sitestaffr_call_completed', 'SiteStaffr_Ban_Manager', 'lock_device_if_contact_banned', 6, 1 );

        // Priority 20 so it runs AFTER the qualified-lead flag. It only schedules a
        // non-blocking WP-Cron push; bulk backfill does not fire this hook.
        $this->loader->add_action( 'sitestaffr_call_completed', 'SiteStaffr_Salesforce', 'maybe_push_on_completed', 20, 3 );
        $this->loader->add_action( SiteStaffr_Salesforce::PUSH_HOOK, 'SiteStaffr_Salesforce', 'push_lead', 10, 1 );
        $this->loader->add_action( SiteStaffr_Salesforce::RETRY_HOOK, 'SiteStaffr_Salesforce', 'push_lead', 10, 2 );

        // Topic and unanswered questions for the Dashboard. This only QUEUES a WP-Cron event; the
        // middleware call never runs inside the visitor's save request.
        $this->loader->add_action( 'sitestaffr_call_completed', 'SiteStaffr_Conversation_Insights', 'schedule', 30, 1 );
        $this->loader->add_action( SiteStaffr_Conversation_Insights::HOOK, 'SiteStaffr_Conversation_Insights', 'run', 10, 1 );
        $this->loader->add_action( SiteStaffr_Conversation_Insights::BACKFILL_HOOK, 'SiteStaffr_Conversation_Insights', 'backfill_batch', 10, 0 );

        // #453: a text-chat usage report that timed out during the visitor's save gets one retry here.
        $this->loader->add_action( SiteStaffr_Public_Conversation_Usage::TEXT_USAGE_RETRY_HOOK, 'SiteStaffr_Public_Conversation_Usage', 'retry_text_usage', 10, 2 );
        $this->loader->add_action( SiteStaffr_Conversation_Thread::COMPLETE_HOOK, 'SiteStaffr_Conversation_Thread', 'complete_pending', 10, 1 );
        $this->loader->add_action( 'admin_init', 'SiteStaffr_Conversation_Thread', 'sweep_after_admin_page' );

    }

    /**
     * Register all of the hooks related to WebRTC widget functionality.
     *
     * Initializes widget classes which register shortcodes for
     * fixed position and button widgets.
     *
     * @since    0.11.75
     * @access   private
     */
    private function define_widget_hooks() {
        new SiteStaffr_Widget();

        new SiteStaffr_Button_Widget();

        // Forms on a page (#466): the public submit route.
        add_action( 'rest_api_init', array( 'SiteStaffr_Form_Endpoint', 'register_routes' ) );
        // Page-form rate counters (#692) are option rows; expired ones go with core's daily transient cleanup.
        add_action( 'delete_expired_transients', array( 'SiteStaffr_Public_Request_Guards', 'form_buckets_sweep' ) );
        // Forms on a page (#466): the shortcode, the block and their assets.
        SiteStaffr_Form_Renderer::register();
        // Forms on a page (#466): the Form tab's "On a page" list is cached until a post changes.
        foreach ( array( 'save_post', 'deleted_post', 'trashed_post' ) as $sitestaffr_hook ) {
            add_action( $sitestaffr_hook, array( 'SiteStaffr_Form_Renderer', 'flush_pages_cache' ) );
        }

    }

    /**
     * Register the public transcript viewer route handler.
     *
     * Hooks into template_redirect to intercept magic link URLs
     * and render public transcript pages without login.
     *
     * @since  1.2.0
     * @access private
     */
    private function define_transcript_viewer_hooks() {
        $transcript_viewer = new SiteStaffr_Transcript_Viewer();
        $this->loader->add_action( 'template_redirect', $transcript_viewer, 'maybe_render_transcript' );
        $this->loader->add_action( 'template_redirect', 'SiteStaffr_Leads_Page', 'maybe_render' );
        $this->loader->add_action( 'template_redirect', 'SiteStaffr_Usage_Report', 'maybe_render_report_page' );
        $this->loader->add_action( 'template_redirect', 'SiteStaffr_Blog_Review', 'maybe_render_review' );
        $this->loader->add_action( 'template_redirect', 'SiteStaffr_Health_Terms_Page', 'maybe_render' );
    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since    1.0.0
     */
    public function run() {
        $this->maybe_upgrade_database();
        $this->maybe_refresh_site_registration();

        if ( class_exists( 'SiteStaffr_Leads' ) ) {
            SiteStaffr_Leads::backfill_existing();
        }

        $this->loader->run();
    }

    /**
     * Refresh site registration periodically for resilient middleware authentication.
     *
     * Prevents stale/missing in-memory registration in middleware.
     *
     * @since 0.13.78
     * @access private
     */
    private function maybe_refresh_site_registration() {
        // Admin-only: never do a network call on public page loads.
        if ( ! is_admin() ) {
            return;
        }

        // Compliance: do not "phone home" until admin setup/onboarding is complete.
        $is_setup_complete = false;
        if ( class_exists( 'SiteStaffr_Admin' ) && method_exists( 'SiteStaffr_Admin', 'is_setup_complete' ) ) {
            $is_setup_complete = (bool) SiteStaffr_Admin::is_setup_complete();
        } else {
            $is_setup_complete = (bool) get_option( 'sitestaffr_setup_completed', false );
        }

        if ( ! $is_setup_complete ) {
            return;
        }

        if ( get_transient( 'sitestaffr_site_registration_recent' ) ) {
            return;
        }

        // Taken before the call, which can take seconds with its billing retries: requests that
        // arrive meanwhile (admin-ajax included) must not each start another round (#389).
        set_transient( 'sitestaffr_site_registration_recent', 1, 5 * MINUTE_IN_SECONDS );

        if ( ! class_exists( 'SiteStaffr_Site_Registration' ) ) {
            require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-site-registration.php';
        }

        if ( class_exists( 'SiteStaffr_Site_Registration' ) ) {
            try {
                $result = SiteStaffr_Site_Registration::register_site();
            } catch ( Exception $e ) {
                $result = false;
                SiteStaffr_Logger::legacy( 'SiteStaffr: Periodic site registration refresh exception - ' . $e->getMessage() );
            }

            if ( ! $result ) {
                SiteStaffr_Logger::legacy( 'SiteStaffr: Periodic site registration refresh failed' );
            }
        }

        // Billing still told to try again after its quick retries: the site has no billing record,
        // so its voice minutes go unmetered until it lands. Check back in minutes, not hours (#389).
        $retry_soon = class_exists( 'SiteStaffr_Site_Registration' ) && SiteStaffr_Site_Registration::billing_retry_soon();
        set_transient( 'sitestaffr_site_registration_recent', 1, $retry_soon ? 5 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS );
    }

    /**
     * Check if database needs upgrade and run migration if needed.
     *
     * Runs on EVERY plugin load to ensure database columns exist; upgrade_database()
     * skips work when they already do.
     *
     * @since    1.1.0
     * @access   private
     */
    private function maybe_upgrade_database() {
        if ( ! get_option( 'sitestaffr_rebrand_migrated' ) && false !== get_option( 'phoneease_settings' ) ) {
            $this->migrate_options_from_phoneease();
        }

        // Fix bad middleware URL written by earlier rebrand code (safe to run every time).
        $current_mw_url = get_option( 'sitestaffr_middleware_url' );
        if ( $current_mw_url && false !== strpos( $current_mw_url, 'sitestaffr-middleware-' ) ) {
            update_option( 'sitestaffr_middleware_url', str_replace( 'sitestaffr-middleware-', 'phoneease-middleware-', $current_mw_url ) );
        }

        // A stale transient from older upgrade logic must not block the checks.
        if ( get_transient( 'sitestaffr_db_upgrade_completed' ) ) {
            delete_transient( 'sitestaffr_db_upgrade_completed' );
        }

        SiteStaffr_Database::upgrade_database();

        SiteStaffr_Database::run_minute_based_migration();

        // The Blog Agent topic queue moves out of the shared settings option (#402). Reads also
        // migrate it on first use, so this only makes sure it happens without waiting for a visit.
        if ( class_exists( 'SiteStaffr_Blog_Manager' ) && false === get_option( SiteStaffr_Blog_Manager::TOPIC_QUEUE_OPTION, false ) ) {
            SiteStaffr_Blog_Manager::migrate_topic_queue();
        }

        // Idempotent and never overwrites a record the owner has edited. The default is
        // computed rather than stored, so this only ever writes Onboarding.
        SiteStaffr_Buttons::seed();

        // Guarded by its own option, so an owner who deletes a migrated form does not have it
        // silently recreated. Buttons keep working: this adds a `form` pointer and does not
        // remove the `contact_fields` list it copied.
        SiteStaffr_Forms::migrate_from_buttons();

        if ( class_exists( 'SiteStaffr_Site_Registration' ) ) {
            SiteStaffr_Site_Registration::sync_plugin_version();
        }

        // Obsolete auto-placement migration flags (after v0.14.166).
        delete_option( 'sitestaffr_widget_toggle_migrated' );
        delete_option( 'sitestaffr_widget_toggle_migrated_v2' );
    }

    /**
     * Migrate wp_options from phoneease_* to sitestaffr_* keys.
     *
     * Copies values from old keys to new keys without overwriting an existing new key.
     * Old keys are preserved for rollback safety.
     *
     * @since 0.14.270
     */
    private function migrate_options_from_phoneease() {
        $option_keys = array(
            'account_id',
            'api_secret',
            'billing_cache',
            'business_description',
            'business_hours',
            'business_phone',
            'db_version',
            'debug_logging',
            'enable_fragments',
            'installation_id',
            'middleware_url',
            'minute_balance',
            'registration_date',
            'settings',
            'setup_completed',
            'site_api_secret',
            'site_registered',
            'site_secret',
            'site_token',
            'subscription',
            'use_realtime',
            'version',
            'widget_settings',
        );

        foreach ( $option_keys as $key ) {
            $old_value = get_option( 'phoneease_' . $key );
            if ( false !== $old_value && false === get_option( 'sitestaffr_' . $key ) ) {
                update_option( 'sitestaffr_' . $key, $old_value );
            }
        }

        update_option( 'sitestaffr_rebrand_migrated', true );
        SiteStaffr_Logger::legacy( 'SiteStaffr: Completed phoneease → sitestaffr options migration' );
    }

    /**
     * The name of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @since     1.0.0
     * @return    string    The name of the plugin.
     */
    public function get_plugin_name() {
        return $this->plugin_name;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @since     1.0.0
     * @return    string    The version number of the plugin.
     */
    public function get_version() {
        return $this->version;
    }
}
