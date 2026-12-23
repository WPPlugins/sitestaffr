<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.0.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-billing.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-ban-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-call-ajax.php';
if ( file_exists( SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-diagnostics-ajax.php' ) ) {
	require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-diagnostics-ajax.php';
} elseif ( ! trait_exists( 'SiteStaffr_Admin_Diagnostics_Ajax_Trait' ) ) {
	// Stub trait when diagnostics file is excluded from distribution.
	trait SiteStaffr_Admin_Diagnostics_Ajax_Trait {}
}
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-description-generation-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-business-settings-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-notification-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-usage-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-widget-settings-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-report-issue-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-knowledge-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-agent-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-blog-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-visibility-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-salesforce-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-spam-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/traits/trait-sitestaffr-admin-agency-ajax.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-wizard-look.php';


/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and hooks for enqueuing
 * the admin-specific stylesheet and JavaScript.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin
 * @author     SiteStaffr
 */
class SiteStaffr_Admin {


    use SiteStaffr_Admin_Billing_Trait;
    use SiteStaffr_Admin_Ban_Ajax_Trait;
    use SiteStaffr_Admin_Call_Ajax_Trait;
    use SiteStaffr_Admin_Diagnostics_Ajax_Trait;
    use SiteStaffr_Admin_Description_Generation_Ajax_Trait;
    use SiteStaffr_Admin_Business_Settings_Ajax_Trait;
    use SiteStaffr_Admin_Notification_Ajax_Trait;
    use SiteStaffr_Admin_Usage_Ajax_Trait;
    use SiteStaffr_Admin_Widget_Settings_Ajax_Trait;
    use SiteStaffr_Admin_Report_Issue_Ajax_Trait;
    use SiteStaffr_Admin_Knowledge_Ajax_Trait;
    use SiteStaffr_Admin_Agent_Ajax_Trait;
    use SiteStaffr_Admin_Blog_Ajax_Trait;
    use SiteStaffr_Admin_Visibility_Ajax_Trait;
    use SiteStaffr_Admin_Salesforce_Ajax_Trait;
    use SiteStaffr_Admin_Spam_Ajax_Trait;
    use SiteStaffr_Admin_Agency_Ajax_Trait;

    /**
     * Maximum allowed length for business description.
     *
     * @since 0.14.151
     */
    const BUSINESS_DESCRIPTION_MAX_LENGTH = 5000;
    const BUSINESS_SUMMARY_MAX_LENGTH = 2000;
    const BUSINESS_PROFILE_BODY_MAX_LENGTH = 15000;
    const CUSTOM_GREETING_MAX_LENGTH = 250;
    // Characters per custom instruction (was 200 until #494). Ten of these joined stay under
    // the middleware's 8,000-character cap on custom_instructions_user.
    const CUSTOM_INSTRUCTION_MAX_LENGTH = 500;

    /**
     * User meta set when an owner closes the "voice minutes used up" notice. Cleared
     * whenever minutes are available again, so the notice returns only when they run
     * out again.
     */
    const VOICE_NOTICE_DISMISSED_META = 'sitestaffr_voice_exhausted_notice_dismissed';
    const WEBSITE_SCAN_MAX_REQUESTS = 5;
    const CUSTOM_GREETING_TONE_DEFAULT = 'warm_neutral';

    /**
     * How many new pages the Business Identity staleness nudge counts before it
     * stops looking. The exact number stops mattering long before this; the
     * notice reads "20+" at the cap. Bounds the query on a site that has not
     * regenerated its profile in years.
     *
     * Lives on the class rather than the trait that uses it — trait constants
     * need PHP 8.2 and this plugin supports 7.4.
     *
     * @since 1.37.1
     */
    const IDENTITY_STALENESS_COUNT_CAP = 20;

    /**
     * Cached count of pages the agent has not read a current copy of. Answering
     * it honestly means scanning every published post, and the Settings page
     * asks on every render — so it is cached and invalidated on content edits
     * and after the agent indexes, not recomputed per page load.
     *
     * @since 1.42.10
     */
    const NEEDS_INDEX_COUNT_TRANSIENT = 'sitestaffr_needs_index_count';

    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Guard to avoid repeated cache purges within the same request.
     *
     * @since 0.14.267
     * @var bool
     */
    private $frontend_cache_purged = false;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param    string    $plugin_name       The name of this plugin.
     * @param    string    $version    The version of this plugin.
     */
    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        // Register non-loader AJAX handlers directly in constructor.
        // Core overlapping hooks are intentionally registered by the loader in includes/class-sitestaffr.php.
        $this->register_ajax_handlers_direct();

        // AJAX: dismiss low balance alert (stores user meta tied to billing cycle).
        add_action( 'wp_ajax_sitestaffr_dismiss_low_balance_alert', array( $this, 'ajax_dismiss_low_balance_alert' ) );

        // AJAX: close the "voice minutes used up" notice until minutes come back.
        add_action( 'wp_ajax_sitestaffr_dismiss_voice_exhausted_notice', array( $this, 'ajax_dismiss_voice_exhausted_notice' ) );

        // Billing actions (Usage page): create checkout + portal sessions.
        add_action( 'admin_post_sitestaffr_billing_checkout', array( $this, 'handle_billing_checkout_action' ) );
        add_action( 'admin_post_sitestaffr_billing_portal', array( $this, 'handle_billing_portal_action' ) );
        add_action( 'admin_post_sitestaffr_cancel_downgrade', array( $this, 'handle_cancel_downgrade_action' ) );
        add_action( 'admin_post_sitestaffr_refresh_billing_cache', array( $this, 'handle_refresh_billing_cache_action' ) );
        add_action( 'admin_post_' . SiteStaffr_Getting_Started::ACTION, array( 'SiteStaffr_Getting_Started', 'handle_post' ) );

        // Fix admin menu highlighting for Conversations and Conversation Details pages.
        add_filter( 'parent_file', array( $this, 'fix_admin_menu_highlight' ) );

        // Keep frontend output in sync on cached sites after setup/widget changes.
        add_action( 'update_option_sitestaffr_settings', array( $this, 'maybe_purge_frontend_cache_after_settings_update' ), 10, 3 );
        add_action( 'update_option_sitestaffr_widget_settings', array( $this, 'maybe_purge_frontend_cache_after_widget_settings_update' ), 10, 3 );
        // The chat shows only once both flags are on (#836). A flag's first save fires add_option_, not update_option_.
        foreach ( array( 'sitestaffr_setup_completed', 'sitestaffr_site_registered' ) as $flag ) {
            add_action( 'add_option_' . $flag, array( $this, 'purge_frontend_cache_after_setup_flag_added' ), 10, 2 );
            add_action( 'update_option_' . $flag, array( $this, 'maybe_purge_frontend_cache_after_setup_flag_update' ), 10, 3 );
        }
    }

    /**
     * Fix admin menu highlighting for pages routed through the Dashboard slug.
     *
     * When viewing Conversations (any view) or Conversation Details (action=view),
     * the URL uses ?page=sitestaffr which causes WordPress to highlight "Dashboard"
     * instead of "Conversations" in the admin nav. This filter corrects that.
     *
     * @since 0.14.83
     *
     * @param string $parent_file The parent file slug.
     * @return string Corrected parent file slug.
     */
    public function fix_admin_menu_highlight( $parent_file ) {
        global $plugin_page, $submenu_file;

        if ( 'sitestaffr' === $plugin_page ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only menu highlighting state.
            $view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only menu highlighting state.
            $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

            if ( in_array( $view, array( 'all', 'leads', 'waiting', 'followed', 'trash', 'banned' ), true ) || 'view' === $action ) {
                $submenu_file = 'sitestaffr-view-calls';
                $parent_file  = 'sitestaffr';
            }
        }

        return $parent_file;
    }

    /**
     * Hide setup wizard submenu item while keeping the page registered.
     *
     * We remove the menu node late (admin_head) so WordPress capability checks
    /**
     * Add SiteStaffr quick links to the top WordPress admin bar.
     *
     * @since 0.14.286
     * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
     * @return void
     */
    public function add_admin_bar_menu( $wp_admin_bar ) {
        if ( ! is_admin_bar_showing() || ! $wp_admin_bar || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $new_calls_count = 0;
        if ( class_exists( 'SiteStaffr_Call_Manager' ) && method_exists( 'SiteStaffr_Call_Manager', 'get_new_calls_count' ) ) {
            $new_calls_count = (int) SiteStaffr_Call_Manager::get_new_calls_count();
        }

        $has_new_messages = $new_calls_count > 0;
        $logo_path = plugin_dir_path( __DIR__ ) . 'assets/images/menu-icon.svg';
        $logo_url  = esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/menu-icon.svg?v=' . SITESTAFFR_VERSION );

        $logo_inner = '<span style="display:inline-block;font-weight:700;color:#fff;font-size:13px;line-height:18px;">S</span>';
        if ( file_exists( $logo_path ) ) {
            $logo_inner = '<img src="' . $logo_url . '" alt="" style="width:18px;height:18px;display:block;" />';
        }

        $root_title = '<span style="display:inline-flex;align-items:center;justify-content:center;height:32px;line-height:32px;"><span style="position:relative;display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;">' . $logo_inner;
        if ( $has_new_messages ) {
            $root_title .= '<span style="position:absolute;top:-2px;right:-3px;width:8px;height:8px;border-radius:50%;background:#d63638;border:2px solid #1d2327;"></span>';
        }
        $root_title .= '</span></span><span class="screen-reader-text">' . esc_html__( 'SiteStaffr', 'sitestaffr' ) . '</span>';

        $conversations_title = __( 'Conversations', 'sitestaffr' );
        if ( $has_new_messages ) {
            $conversations_title .= ' <span style="display:inline-grid;place-items:center;width:18px;height:18px;margin-left:6px;border-radius:50%;background:#d63638;color:#fff;font-size:11px;font-weight:700;line-height:1;">' . esc_html( number_format_i18n( $new_calls_count ) ) . '</span>';
        }

        $wp_admin_bar->add_node(
            array(
                'id'    => 'sitestaffr-toolbar',
                'title' => $root_title,
                'href'  => admin_url( 'admin.php?page=sitestaffr' ),
            )
        );

        $wp_admin_bar->add_node(
            array(
                'id'     => 'sitestaffr-toolbar-conversations',
                'parent' => 'sitestaffr-toolbar',
                'title'  => $conversations_title,
                'href'   => admin_url( 'admin.php?page=sitestaffr-view-calls' ),
            )
        );

        $wp_admin_bar->add_node(
            array(
                'id'     => 'sitestaffr-toolbar-usage',
                'parent' => 'sitestaffr-toolbar',
                'title'  => __( 'Usage & Billing', 'sitestaffr' ),
                'href'   => admin_url( 'admin.php?page=sitestaffr-usage' ),
            )
        );
    }

    /**
     * Get a setting value from SiteStaffr options.
     *
     * Helper method to reduce code duplication when retrieving settings.
     * Provides a clean interface for accessing settings with default values.
     *
     * @since 0.13.40
     * @access private
     *
     * @param string $key         Setting key to retrieve.
     * @param string $option_name Option name (default: 'sitestaffr_settings').
     * @param mixed  $default     Default value if setting not found.
     *
     * @return mixed Setting value or default.
     */
    private function get_setting( $key, $option_name = 'sitestaffr_settings', $default = '' ) {
        $settings = get_option( $option_name, array() );
        return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
    }

    /**
     * Purge known page/object caches after frontend-visible config changes.
     *
     * This prevents stale full-page cache from hiding the floating widget right
     * after setup completes or widget display settings are updated.
     *
     * @since 0.14.267
     * @param string $reason Context for logs.
     * @return void
     */
    private function purge_frontend_caches( $reason = '' ) {
        if ( $this->frontend_cache_purged ) {
            return;
        }

        $this->frontend_cache_purged = true;
        $providers = array();

        // LiteSpeed Cache (API + action hook).
        if ( class_exists( 'LiteSpeed_Cache_API' ) && method_exists( 'LiteSpeed_Cache_API', 'purge_all' ) ) {
            LiteSpeed_Cache_API::purge_all();
            $providers[] = 'litespeed_api';
        }
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party cache plugin hook.
			$providers[] = 'litespeed_action';
		}

        // WP Rocket.
        if ( function_exists( 'rocket_clean_domain' ) ) {
            rocket_clean_domain();
            $providers[] = 'wp_rocket';
        }

        // W3 Total Cache.
        if ( function_exists( 'w3tc_flush_all' ) ) {
            w3tc_flush_all();
            $providers[] = 'w3tc';
        }

        // WP Super Cache.
        if ( function_exists( 'wp_cache_clear_cache' ) ) {
            wp_cache_clear_cache();
            $providers[] = 'wp_super_cache';
        }

        // SiteGround Optimizer.
		if ( has_action( 'sg_cachepress_purge_cache' ) ) {
			do_action( 'sg_cachepress_purge_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party cache plugin hook.
			$providers[] = 'siteground';
		}

        // Generic object cache flush.
        if ( function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
            $providers[] = 'object_cache';
        }

        SiteStaffr_Logger::legacy(
            sprintf(
                'SiteStaffr: Frontend cache purge requested (%s) via: %s',
                $reason ? $reason : 'unspecified',
                empty( $providers ) ? 'none_detected' : implode( ',', $providers )
            )
        );
    }

    /**
     * Purge caches when setup transitions to complete.
     *
     * @since 0.14.267
     * @param mixed  $old_value Previous option value.
     * @param mixed  $new_value New option value.
     * @param string $option Option name.
     * @return void
     */
    public function maybe_purge_frontend_cache_after_settings_update( $old_value, $new_value, $option ) {
        if ( 'sitestaffr_settings' !== $option ) {
            return;
        }

        $old_setup_complete = is_array( $old_value ) && ! empty( $old_value['setup_complete'] );
        $new_setup_complete = is_array( $new_value ) && ! empty( $new_value['setup_complete'] );

        if ( ! $old_setup_complete && $new_setup_complete ) {
            $this->purge_frontend_caches( 'setup_complete_transition' );
        }
    }

    /**
     * Purge caches when fixed/widget settings change.
     *
     * @since 0.14.267
     * @param mixed  $old_value Previous option value.
     * @param mixed  $new_value New option value.
     * @param string $option Option name.
     * @return void
     */
    public function maybe_purge_frontend_cache_after_widget_settings_update( $old_value, $new_value, $option ) {
        if ( 'sitestaffr_widget_settings' !== $option ) {
            return;
        }

        if ( wp_json_encode( $old_value ) !== wp_json_encode( $new_value ) ) {
            $this->purge_frontend_caches( 'widget_settings_changed' );
        }
    }

    /**
     * Purge caches when the setup-completed or site-registered flag flips true.
     *
     * @since 0.14.267
     * @param mixed  $old_value Previous option value.
     * @param mixed  $new_value New option value.
     * @param string $option Option name.
     * @return void
     */
    public function maybe_purge_frontend_cache_after_setup_flag_update( $old_value, $new_value, $option ) {
        if ( ! $old_value && ! empty( $new_value ) ) {
            $this->purge_frontend_caches( $option );
        }
    }

    /**
     * The same purge when the flag is saved for the first time.
     *
     * @param string $option Option name.
     * @param mixed  $value  Saved value.
     * @return void
     */
    public function purge_frontend_cache_after_setup_flag_added( $option, $value ) {
        if ( ! empty( $value ) ) {
            $this->purge_frontend_caches( $option );
        }
    }

    /**
     * Resolve current subscription plan from billing cache or legacy option.
     *
     * @since 0.14.210
     * @return string
     */
    public function get_current_plan_key() {
        return self::current_plan_key();
    }

    /**
     * The current plan key, for callers with no admin instance (the chat and voice paths).
     *
     * @since 1.62.0
     * @return string
     */
    public static function current_plan_key() {
        $plan_key = '';

        if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
            $billing_cache = SiteStaffr_Billing_State::get_cache();
            $plan_key = isset( $billing_cache['plan_name'] ) ? sanitize_key( $billing_cache['plan_name'] ) : '';
        }

        if ( empty( $plan_key ) ) {
            $subscription = get_option( 'sitestaffr_subscription', array() );
            if ( is_array( $subscription ) ) {
                $plan_key = isset( $subscription['plan_name'] ) ? sanitize_key( $subscription['plan_name'] ) : '';
            }
        }

        if ( empty( $plan_key ) ) {
            $plan_key = 'trial';
        }

        return $plan_key;
    }

    /**
     * Get maximum description generations allowed for a plan tier.
     *
     * @since 1.1.0
     * @param string $plan_name The plan key (trial, starter, business, pro).
     * @return int
     */
    public function get_max_generations_for_plan( $plan_name ) {
        return SITESTAFFR_DAILY_GEN_LIMIT;
    }

    /**
     * Voice IDs allowed per billing plan.
     *
     * Trial gets the two starter voices; paid tiers unlock progressively more.
     *
     * @since 0.14.267
     * @var array<string, string[]>
     */
    private static $voice_plan_map = array(
        'trial'    => array( 'marin', 'cedar' ),
        'starter'  => array( 'marin', 'cedar' ),
        'business' => array( 'marin', 'cedar', 'sage', 'coral', 'ash' ),
        'pro'      => array( 'marin', 'cedar', 'sage', 'coral', 'ash', 'alloy', 'echo', 'shimmer', 'verse', 'ballad' ),
    );

    /**
     * Maximum custom instructions per billing plan.
     *
     * The trial gets Pro's allowance so an owner can try steering the agent before paying.
     * Free, and any key not listed, gets none (#494, Mario 2026-10-20).
     *
     * @since 1.20.0
     * @var array<string, int>
     */
    private static $custom_instructions_plan_map = array(
        'trial'    => 10,
        'starter'  => 2,
        'business' => 5,
        'pro'      => 10,
    );

    /**
     * Get allowed voice IDs for a billing plan.
     *
     * @since 0.14.267
     * @param string $plan_key Billing plan key.
     * @return string[] Allowed voice IDs.
     */
    public static function get_voices_for_plan( $plan_key ) {
        $plan_key = sanitize_key( $plan_key );
        if ( isset( self::$voice_plan_map[ $plan_key ] ) ) {
            return self::$voice_plan_map[ $plan_key ];
        }
        // Unknown plan defaults to starter (most restrictive paid tier).
        return self::$voice_plan_map['starter'];
    }

    /**
     * Get the minimum plan required to use a voice.
     *
     * @since 0.14.267
     * @param string $voice_id Voice identifier.
     * @return string Plan key ('starter', 'business', or 'pro').
     */
    public static function get_required_plan_for_voice( $voice_id ) {
        // Check tiers from most restrictive to least.
        if ( in_array( $voice_id, self::$voice_plan_map['starter'], true ) ) {
            return 'starter';
        }
        if ( in_array( $voice_id, self::$voice_plan_map['business'], true ) ) {
            return 'business';
        }
        return 'pro';
    }

    /**
     * Get voice metadata for all voices.
     *
     * Shared between render_ai_voice_selector() and enqueue_scripts().
     *
     * @since 1.2.3
     * @return array Keyed by voice ID.
     */
    public static function get_voice_metadata() {
        return array(
            'marin' => array(
                'name'     => 'Marin',
                'category' => 'recommended',
                'tagline'  => 'Warm & Welcoming',
                'description' => 'Makes your visitors feel right at home with a friendly, inviting tone that puts people at ease. Perfect for service businesses that prioritize customer comfort.',
                'best_for' => 'Home Services|Hospitality|Customer Support',
                'avatar'   => 'receptionists/marin/marin_avatar.png',
            ),
            'cedar' => array(
                'name'     => 'Cedar',
                'category' => 'recommended',
                'tagline'  => 'Smooth & Natural',
                'description' => 'Brings a calm, professional presence to every interaction. Ideal for businesses that want to project reliability and trustworthiness.',
                'best_for' => 'Professional Services|Local Agencies|Legal Offices',
                'avatar'   => 'receptionists/cedar/cedar_avatar.png',
            ),
            'sage' => array(
                'name'     => 'Sage',
                'category' => 'standard',
                'tagline'  => 'Wise & Thoughtful',
                'description' => 'A measured, trustworthy tone that conveys expertise. Great for financial services and consulting.',
                'best_for' => 'Financial Advisors|Accounting Firms|Coaching Services',
                'avatar'   => 'receptionists/sage/sage_avatar.png',
            ),
            'coral' => array(
                'name'     => 'Coral',
                'category' => 'standard',
                'tagline'  => 'Bright & Cheerful',
                'description' => 'Brings energy and positivity to customer interactions. Perfect for retail, hospitality, and customer-focused businesses.',
                'best_for' => 'Retail|Salons|Restaurants',
                'avatar'   => 'receptionists/coral/coral_avatar.png',
            ),
            'ash' => array(
                'name'     => 'Ash',
                'category' => 'standard',
                'tagline'  => 'Clear & Confident',
                'description' => 'Projects authority and competence. Great for professional services, consulting, and B2B businesses.',
                'best_for' => 'B2B Services|Consulting Shops|Marketing Agencies',
                'avatar'   => 'receptionists/ash/ash_avatar.png',
            ),
            'alloy' => array(
                'name'     => 'Alloy',
                'category' => 'standard',
                'tagline'  => 'Neutral & Professional',
                'description' => 'A balanced, versatile voice suitable for any business type. Clear and easy to understand with broad appeal.',
                'best_for' => 'General SMB|Front Desk Coverage|Mixed Inquiries',
                'avatar'   => 'receptionists/alloy/alloy_avatar.png',
            ),
            'echo' => array(
                'name'     => 'Echo',
                'category' => 'standard',
                'tagline'  => 'Calm & Reassuring',
                'description' => 'A gentle, soothing presence that helps visitors feel heard and supported. Ideal for healthcare and support services.',
                'best_for' => 'Clinics|Wellness Practices|Care Teams',
                'avatar'   => 'receptionists/echo/echo_avatar.png',
            ),
            'shimmer' => array(
                'name'     => 'Shimmer',
                'category' => 'standard',
                'tagline'  => 'Light & Elegant',
                'description' => 'Refined and sophisticated presence. Perfect for luxury brands, spas, and premium services.',
                'best_for' => 'Spas|Boutique Brands|Premium Services',
                'avatar'   => 'receptionists/shimmer/shimmer_avatar.png',
            ),
            'verse' => array(
                'name'     => 'Verse',
                'category' => 'expressive',
                'tagline'  => 'Poetic & Refined',
                'description' => 'Cultured and articulate with artistic sensibility. Perfect for galleries, museums, and cultural institutions.',
                'best_for' => 'Art Galleries|Cultural Venues|Education Programs',
                'avatar'   => 'receptionists/verse/verse_avatar.png',
            ),
            'ballad' => array(
                'name'     => 'Ballad',
                'category' => 'expressive',
                'tagline'  => 'Expressive & Melodic',
                'description' => 'Brings artistry and emotional depth to conversations. Ideal for creative industries and entertainment.',
                'best_for' => 'Creative Studios|Event Services|Entertainment SMBs',
                'avatar'   => 'receptionists/ballad/ballad_avatar.png',
            ),
        );
    }

    /**
     * Determine if custom greeting is enabled for the current plan.
     *
     * @since 0.14.210
     * @param string $plan_key Billing plan key.
     * @return bool
     */
    public function is_custom_greeting_allowed_for_plan( $plan_key ) {
        return in_array( sanitize_key( $plan_key ), array( 'pro' ), true );
    }

    /**
     * Get the maximum number of custom instructions for a plan.
     *
     * @since 1.20.0
     * @param string $plan_key Billing plan key.
     * @return int
     */
    public static function get_custom_instructions_limit( $plan_key ) {
        $plan_key = sanitize_key( $plan_key );
        if ( isset( self::$custom_instructions_plan_map[ $plan_key ] ) ) {
            return self::$custom_instructions_plan_map[ $plan_key ];
        }
        return 0;
    }

    /**
     * How many custom instructions this site's plan allows right now.
     *
     * Free is read from the subscription status, not the plan name: a trial that runs out
     * becomes Free while the cached name can still say trial.
     *
     * @since 1.62.0
     * @return int
     */
    public static function current_custom_instructions_limit() {
        if ( class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::is_free_plan() ) {
            return 0;
        }
        return self::get_custom_instructions_limit( self::current_plan_key() );
    }

    /**
     * "Your plan includes N instructions." — the hint on a full editor's Add button.
     *
     * @since 1.62.0
     * @param int $limit The plan allowance.
     * @return string
     */
    public static function custom_instructions_plan_includes( $limit ) {
        return sprintf(
            /* translators: %d: custom instructions the plan includes */
            _n( 'Your plan includes %d instruction.', 'Your plan includes %d instructions.', (int) $limit, 'sitestaffr' ),
            (int) $limit
        );
    }

    /**
     * Fit a stored instruction list to a plan allowance without losing any of it.
     *
     * A smaller plan (trial ending, a downgrade) never deletes what the owner wrote: the first
     * $limit switched-on instructions stay active and the rest come back switched off, marked
     * `over_limit` so the editor can say why. The marker is for display; it is never stored.
     *
     * @since 1.62.0
     * @param array $list  Stored instructions ({ id, text, enabled }).
     * @param int   $limit The plan allowance.
     * @return array
     */
    public static function cap_custom_instructions( $list, $limit ) {
        $out    = array();
        $active = 0;
        foreach ( (array) $list as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            unset( $item['over_limit'] );
            if ( ! empty( $item['enabled'] ) ) {
                if ( $active < (int) $limit ) {
                    $active++;
                } else {
                    $item['enabled']    = false;
                    $item['over_limit'] = true;
                }
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Validate business hours format. The rule lives in SiteStaffr_Business_Hours::validate(), so
     * the SiteStaffr App's Hours screen refuses exactly what these screens refuse.
     *
     * @since 0.8.4
     * @access private
     *
     * @param string $hours Business hours string to validate.
     *
     * @return array Validation result: array('valid' => bool, 'error' => string|null, 'sanitized' => string)
     */
    private function validate_business_hours( $hours ) {
        return SiteStaffr_Business_Hours::validate( $hours );
    }

    /**
     * Sanitize and enforce maximum length for business description fields.
     *
     * @since 0.14.151
     *
     * @param string $description Raw description text.
     * @return array{value:string,truncated:bool}
     */
    private function sanitize_business_description( $description ) {
        $sanitized = sanitize_textarea_field( $description );
        $truncated = false;

        if ( strlen( $sanitized ) > self::BUSINESS_DESCRIPTION_MAX_LENGTH ) {
            $sanitized = substr( $sanitized, 0, self::BUSINESS_DESCRIPTION_MAX_LENGTH );
            $truncated = true;
        }

        return array(
            'value'     => $sanitized,
            'truncated' => $truncated,
        );
    }

    /**
     * Sanitize custom greeting input (single-line plain text, emoji-free) with max length.
     *
     * @since 0.14.210
     * @param string $greeting Raw greeting text.
     * @return array{value:string,truncated:bool}
     */
    private function sanitize_custom_greeting( $greeting ) {
        $sanitized = sanitize_text_field( (string) $greeting );
        $sanitized = preg_replace( '/[\r\n\t]+/u', ' ', $sanitized );
        $sanitized = preg_replace( '/\s+/u', ' ', $sanitized );

        if ( is_string( $sanitized ) ) {
            $emoji_stripped = preg_replace( '/[\p{So}]+/u', '', $sanitized );
            if ( is_string( $emoji_stripped ) ) {
                $sanitized = $emoji_stripped;
            }
        }

        $sanitized = trim( is_string( $sanitized ) ? $sanitized : '' );
        $truncated = false;

        if ( $this->utf8_strlen( $sanitized ) > self::CUSTOM_GREETING_MAX_LENGTH ) {
            $sanitized = $this->utf8_substr( $sanitized, 0, self::CUSTOM_GREETING_MAX_LENGTH );
            $truncated = true;
        }

        return array(
            'value'     => $sanitized,
            'truncated' => $truncated,
        );
    }

    /**
     * UTF-8 safe string length with graceful fallbacks.
     *
     * @since 0.14.218
     * @param string $value String to measure.
     * @return int
     */
    private function utf8_strlen( $value ) {
        if ( function_exists( 'mb_strlen' ) ) {
            return (int) mb_strlen( $value, 'UTF-8' );
        }

        if ( function_exists( 'iconv_strlen' ) ) {
            $length = iconv_strlen( $value, 'UTF-8' );
            if ( false !== $length ) {
                return (int) $length;
            }
        }

        if ( preg_match_all( '/./u', $value, $matches ) ) {
            return count( $matches[0] );
        }

        return strlen( $value );
    }

    /**
     * UTF-8 safe substring with graceful fallbacks.
     *
     * @since 0.14.218
     * @param string $value  Input string.
     * @param int    $start  Start offset.
     * @param int    $length Max character length.
     * @return string
     */
    private function utf8_substr( $value, $start, $length ) {
        if ( function_exists( 'mb_substr' ) ) {
            return (string) mb_substr( $value, $start, $length, 'UTF-8' );
        }

        if ( function_exists( 'iconv_substr' ) ) {
            $slice = iconv_substr( $value, $start, $length, 'UTF-8' );
            if ( false !== $slice ) {
                return (string) $slice;
            }
        }

        $chars = preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY );
        if ( is_array( $chars ) ) {
            return implode( '', array_slice( $chars, $start, $length ) );
        }

        return substr( $value, $start, $length );
    }

    /**
     * Return allowed tone keys for custom greeting delivery.
     *
     * @since 0.14.211
     * @return array<string,string>
     */
    private function get_custom_greeting_tone_options() {
        return array(
            'warm_neutral'         => __( 'Warm and neutral', 'sitestaffr' ),
            'upbeat_friendly'      => __( 'Upbeat and friendly', 'sitestaffr' ),
            'calm_professional'    => __( 'Calm and professional', 'sitestaffr' ),
            'serious_respectful'   => __( 'Serious and respectful', 'sitestaffr' ),
            'gentle_compassionate' => __( 'Gentle and compassionate', 'sitestaffr' ),
        );
    }

    /**
     * Sanitize custom greeting tone to an allowed option.
     *
     * @since 0.14.211
     * @param string $tone Raw tone key.
     * @return string
     */
    private function sanitize_custom_greeting_tone( $tone ) {
        $tone_key = sanitize_key( (string) $tone );
        $options = $this->get_custom_greeting_tone_options();
        return isset( $options[ $tone_key ] ) ? $tone_key : self::CUSTOM_GREETING_TONE_DEFAULT;
    }

    /**
     * Register AJAX handlers directly (not through the loader).
     *
     * This method registers AJAX handlers immediately when called, bypassing
     * the loader pattern to avoid any timing issues with WordPress AJAX processing.
     *
     * @since    1.0.0
     * @access   private
     */
    private function register_ajax_handlers_direct() {


        // NOTE: wp_ajax_sitestaffr_save_wizard is registered via loader in includes/class-sitestaffr.php.
        // Keep this direct map for handlers that are intentionally owned by SiteStaffr_Admin.

        // Register the send test email handler
        add_action( 'wp_ajax_sitestaffr_send_test_email', array( $this, 'ajax_send_test_email' ) );

        // Register the update email setting handler
        add_action( 'wp_ajax_sitestaffr_update_email_setting', array( $this, 'ajax_update_email_setting' ) );

        // Register the notification email update handler
        add_action( 'wp_ajax_sitestaffr_update_notification_email', array( $this, 'ajax_update_notification_email' ) );

        // Register the combined notification settings save handler


        // Manual "Email" actions: email a conversation / a draft's review link to
        // selected (configured) recipients.
        add_action( 'wp_ajax_sitestaffr_email_conversation', array( $this, 'ajax_email_conversation' ) );
        add_action( 'wp_ajax_sitestaffr_email_review_link', array( $this, 'ajax_email_review_link' ) );

        // Blog agent's own notification recipients (separate from conversation).
        add_action( 'wp_ajax_sitestaffr_save_email_notifications', array( $this, 'ajax_save_email_notifications' ) );

        // Reset the SiteStaffr App link, and the one tap that sends it to the team (plugin #588).
        add_action( 'wp_ajax_sitestaffr_reset_app_link', array( $this, 'ajax_reset_app_link' ) );
        add_action( 'wp_ajax_sitestaffr_send_app_link_team', array( $this, 'ajax_send_app_link_team' ) );
        add_action( 'wp_ajax_sitestaffr_remove_app_devices', array( $this, 'ajax_remove_app_devices' ) );

        // Register AI voice autosave handler (Settings page)
        add_action( 'wp_ajax_sitestaffr_update_ai_voice', array( $this, 'ajax_update_ai_voice' ) );

        // Register the update business phone handler
        add_action( 'wp_ajax_sitestaffr_update_business_phone', array( $this, 'ajax_update_business_phone' ) );

        // The Brand card (Settings page): colors and logo, followed by the widget and blog.
        add_action( 'wp_ajax_sitestaffr_save_brand', array( $this, 'ajax_save_brand' ) );

        // Register the save enhancement handler
        add_action( 'wp_ajax_sitestaffr_save_enhancement', array( $this, 'ajax_save_enhancement' ) );

        // Register the reset training counter handler
        add_action( 'wp_ajax_sitestaffr_reset_training_counter', array( $this, 'ajax_reset_training_counter' ) );

        // Register AJAX handler for saving business description
        add_action( 'wp_ajax_sitestaffr_save_business_description', array( $this, 'ajax_save_business_description' ) );

        // No `sitestaffr_generate_business_description` handler on purpose. It regenerated the
        // identity straight from whatever was already indexed, without an index pass and without
        // consulting the staleness count — the exact "confidently wrong profile from a stale
        // knowledge base" this plugin is not allowed to produce. Since 1.42.10 every live control
        // (Settings → Update now, Blog Agent → Profile → Update from my website, and the wizard)
        // starts SiteStaffr_Identity_Job, which indexes FIRST and only then generates. Nothing had
        // called this endpoint since; it was reachable, nonce-gated, and wrote all three identity
        // fields. Removed in 1.54.1. Do not reintroduce a generate-only path.

        // Lightweight check: did a description generation complete recently?
        add_action( 'wp_ajax_sitestaffr_check_fresh_description', array( $this, 'ajax_check_fresh_description' ) );

        // Register AJAX handlers for inline call actions (Task W - v0.10.29)
        add_action( 'wp_ajax_sitestaffr_mark_call_read', array( $this, 'ajax_mark_call_read' ) );

        add_action( 'wp_ajax_sitestaffr_mark_call_unread', array( $this, 'ajax_mark_call_unread' ) );

        // Dashboard "Followed up" — the deliberate handled flag (not read/unread).
        add_action( 'wp_ajax_sitestaffr_mark_call_handled', array( $this, 'ajax_mark_call_handled' ) );
        add_action( 'wp_ajax_sitestaffr_review_ask_respond', array( $this, 'ajax_review_ask_respond' ) );

        add_action( 'wp_ajax_sitestaffr_delete_call', array( $this, 'ajax_delete_call' ) );
        add_action( 'wp_ajax_sitestaffr_restore_call', array( $this, 'ajax_restore_call' ) );
        add_action( 'wp_ajax_sitestaffr_permanent_delete_call', array( $this, 'ajax_permanent_delete_call' ) );

        // Settings → Account & Connection: middleware health check.
        add_action( 'wp_ajax_sitestaffr_test_mw_connection', array( $this, 'ajax_test_mw_connection' ) );

        // Register AJAX handlers for banned visitors management (v0.11.45)
        add_action( 'wp_ajax_sitestaffr_get_banned_visitors', array( $this, 'ajax_get_banned_visitors' ) );
        add_action( 'wp_ajax_sitestaffr_ban_visitor', array( $this, 'ajax_ban_visitor' ) );
        add_action( 'wp_ajax_sitestaffr_unban_visitor', array( $this, 'ajax_unban_visitor' ) );

        // Register diagnostics AJAX handlers (only when diagnostics files are present).
        if ( file_exists( SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-diagnostics.php' ) ) {
            add_action( 'wp_ajax_sitestaffr_analyze_tokens', array( $this, 'ajax_analyze_tokens' ) );
            add_action( 'wp_ajax_sitestaffr_drain_minutes_test_state', array( $this, 'ajax_drain_minutes_test_state' ) );
            add_action( 'wp_ajax_sitestaffr_debug_auto_sync', array( $this, 'ajax_debug_auto_sync_candidates' ) );
        }

        // Widget Settings per-section AJAX save.
        add_action( 'wp_ajax_sitestaffr_save_widget_section', array( $this, 'ajax_save_widget_section' ) );
        add_action( 'wp_ajax_sitestaffr_launcher_icon', array( $this, 'ajax_launcher_icon' ) );
        add_action( 'wp_ajax_sitestaffr_save_site_style', array( $this, 'ajax_save_site_style' ) );
        add_action( 'wp_ajax_sitestaffr_panel_preview', array( $this, 'ajax_panel_preview' ) );
        add_action( 'wp_ajax_sitestaffr_sample_site_style', array( $this, 'ajax_sample_site_style' ) );
        // Setup wizard, "Your chat window" screen (#395): read only; it saves through the handlers above.
        add_action( 'wp_ajax_sitestaffr_wizard_look', array( 'SiteStaffr_Wizard_Look', 'ajax_data' ) );
        add_action( 'wp_ajax_sitestaffr_manage_button', array( $this, 'ajax_manage_button' ) );
        add_action( 'wp_ajax_sitestaffr_manage_form', array( $this, 'ajax_manage_form' ) );
        add_action( 'wp_ajax_sitestaffr_form_preview', array( $this, 'ajax_form_preview' ) );
        // Settings > Spam protection (#466).
        add_action( 'wp_ajax_sitestaffr_save_spam_protection', array( $this, 'ajax_save_spam_protection' ) );
        add_action( 'wp_ajax_sitestaffr_check_spam_keys', array( $this, 'ajax_check_spam_keys' ) );
        add_action( 'wp_ajax_sitestaffr_end_spam_grace', array( $this, 'ajax_end_spam_grace' ) );

        // Stripe hosted Checkout session creation (Setup Wizard).
        add_action( 'wp_ajax_sitestaffr_create_wizard_checkout', array( $this, 'ajax_create_wizard_checkout' ) );

        // Business Information AJAX save (Settings page).
        add_action( 'wp_ajax_sitestaffr_save_business_settings', array( $this, 'ajax_save_business_settings' ) );
        // Detailed Business Profile has its own save — it lives on Blog Agent → Profile, and the
        // handler above would blank every business field that screen does not render.
        add_action( 'wp_ajax_sitestaffr_save_business_profile', array( $this, 'ajax_save_business_profile' ) );
        // "Set your time zone" under the business hours (wizard and Settings, #696).
        add_action( 'wp_ajax_sitestaffr_set_site_timezone', array( $this, 'ajax_set_site_timezone' ) );

        // My AI Agent page AJAX handlers.
        add_action( 'wp_ajax_sitestaffr_save_agent_instruction', array( $this, 'ajax_save_agent_instruction' ) );
        add_action( 'wp_ajax_sitestaffr_save_agent_voice', array( $this, 'ajax_save_agent_voice' ) );
        add_action( 'wp_ajax_sitestaffr_save_custom_instruction', array( $this, 'ajax_save_custom_instruction' ) );
        add_action( 'wp_ajax_sitestaffr_toggle_custom_instruction', array( $this, 'ajax_toggle_custom_instruction' ) );
        add_action( 'wp_ajax_sitestaffr_delete_custom_instruction', array( $this, 'ajax_delete_custom_instruction' ) );

        // Upgrade proration preview (Usage & Billing page).
        add_action( 'wp_ajax_sitestaffr_preview_upgrade', array( $this, 'ajax_preview_upgrade' ) );

        // Execute subscription upgrade via middleware (Usage & Billing page).
        add_action( 'wp_ajax_sitestaffr_execute_upgrade', array( $this, 'ajax_execute_upgrade' ) );

        // Execute subscription downgrade via middleware (Usage & Billing page).
        add_action( 'wp_ajax_sitestaffr_execute_downgrade', array( $this, 'ajax_execute_downgrade' ) );

        // Reset to fresh install (Diagnostics page, only when files present).
        if ( file_exists( SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-diagnostics.php' ) ) {
            add_action( 'wp_ajax_sitestaffr_reset_to_fresh_install', array( $this, 'ajax_reset_to_fresh_install' ) );
        }

        // Register AJAX handler for report-issue (Sprint 2).
        add_action( 'wp_ajax_sitestaffr_report_issue', array( $this, 'ajax_report_issue' ) );

        // Salesforce integration (Settings → Integrations).
        add_action( 'wp_ajax_sitestaffr_sf_connect', array( $this, 'ajax_sf_connect' ) );
        add_action( 'wp_ajax_sitestaffr_sf_disconnect', array( $this, 'ajax_sf_disconnect' ) );
        add_action( 'wp_ajax_sitestaffr_sf_status', array( $this, 'ajax_sf_status' ) );

        // Agency code (setup step 2 and Settings → Account & Connection → Agency, #520).
        add_action( 'wp_ajax_sitestaffr_agency_connect', array( $this, 'ajax_agency_connect' ) );
        add_action( 'wp_ajax_sitestaffr_agency_remove', array( $this, 'ajax_agency_remove' ) );
        add_action( 'wp_ajax_sitestaffr_agency_status', array( $this, 'ajax_agency_status' ) );
        add_action( 'wp_ajax_sitestaffr_agency_dismiss_removed', array( $this, 'ajax_agency_dismiss_removed' ) );

        // Knowledge sync AJAX handlers (AI Knowledge page).
        add_action( 'wp_ajax_sitestaffr_knowledge_get_content_list', array( $this, 'ajax_knowledge_get_content_list' ) );
        add_action( 'wp_ajax_sitestaffr_dismiss_coverage_nudge', array( $this, 'ajax_dismiss_coverage_nudge' ) );
        add_action( 'wp_ajax_sitestaffr_dismiss_coaching_question', array( $this, 'ajax_dismiss_coaching_question' ) );
        add_action( 'wp_ajax_sitestaffr_knowledge_prepare_sync', array( $this, 'ajax_knowledge_prepare_sync' ) );
        add_action( 'wp_ajax_sitestaffr_knowledge_embed_chunk', array( $this, 'ajax_knowledge_embed_chunk' ) );
        add_action( 'wp_ajax_sitestaffr_knowledge_remove_post', array( $this, 'ajax_knowledge_remove_post' ) );
        add_action( 'wp_ajax_sitestaffr_page_cards_backfill', array( $this, 'ajax_page_cards_backfill' ) );
        add_action( 'wp_ajax_sitestaffr_page_cards_status', array( $this, 'ajax_page_cards_status' ) );
        add_action( 'wp_ajax_sitestaffr_knowledge_schema_check', array( $this, 'ajax_knowledge_schema_check' ) );
        add_action( 'wp_ajax_sitestaffr_knowledge_probe_embed', array( $this, 'ajax_knowledge_probe_embed' ) );
        add_action( 'wp_ajax_sitestaffr_save_knowledge_mode', array( $this, 'ajax_save_knowledge_mode' ) );
        add_action( 'wp_ajax_sitestaffr_add_manual_knowledge', array( $this, 'ajax_add_manual_knowledge' ) );
        add_action( 'wp_ajax_sitestaffr_delete_manual_knowledge', array( $this, 'ajax_delete_manual_knowledge' ) );

        // Wizard: register site before Step 3 so description gen has valid auth.
        add_action( 'wp_ajax_sitestaffr_wizard_register_site', array( $this, 'ajax_wizard_register_site' ) );

        // Blog Agent AJAX handlers.
        add_action( 'wp_ajax_sitestaffr_blog_generate_post', array( $this, 'ajax_blog_generate_post' ) );
        add_action( 'wp_ajax_sitestaffr_blog_check_status', array( $this, 'ajax_blog_check_status' ) );
        add_action( 'wp_ajax_sitestaffr_blog_get_drafts', array( $this, 'ajax_blog_get_drafts' ) );
        add_action( 'wp_ajax_sitestaffr_blog_delete_post', array( $this, 'ajax_blog_delete_post' ) );
        add_action( 'wp_ajax_sitestaffr_blog_publish_post', array( $this, 'ajax_blog_publish_post' ) );
        add_action( 'wp_ajax_sitestaffr_blog_save_settings', array( $this, 'ajax_blog_save_settings' ) );
        add_action( 'wp_ajax_sitestaffr_blog_receive_post', array( $this, 'ajax_blog_receive_post' ) );
        add_action( 'wp_ajax_nopriv_sitestaffr_blog_receive_post', array( $this, 'ajax_blog_receive_post' ) );
        add_action( 'wp_ajax_sitestaffr_blog_get_topics', array( $this, 'ajax_blog_get_topics' ) );
        add_action( 'wp_ajax_sitestaffr_blog_skip_topic', array( $this, 'ajax_blog_skip_topic' ) );
        add_action( 'wp_ajax_sitestaffr_blog_write_next', array( $this, 'ajax_blog_write_next' ) );
        add_action( 'wp_ajax_sitestaffr_blog_update_topic', array( $this, 'ajax_blog_update_topic' ) );
        add_action( 'wp_ajax_sitestaffr_blog_suggest_topic', array( $this, 'ajax_blog_suggest_topic' ) );

        // AI-Visibility Tracker (admin-only — no wp_ajax_nopriv_ counterparts).
        add_action( 'wp_ajax_sitestaffr_visibility_check_now', array( $this, 'ajax_visibility_check_now' ) );
        add_action( 'wp_ajax_sitestaffr_visibility_send_report', array( $this, 'ajax_visibility_send_report' ) );
        add_action( 'wp_ajax_sitestaffr_visibility_suggest_prompts', array( $this, 'ajax_visibility_suggest_prompts' ) );
        add_action( 'wp_ajax_sitestaffr_visibility_update_prompts', array( $this, 'ajax_visibility_update_prompts' ) );

    }

    /**
     * Check if the given hook corresponds to the setup wizard page.
     *
     * WordPress may suffix the parent menu slug (e.g. sitestaffr-1_page_)
     * so we match on the trailing portion instead of exact strings.
     *
     * @since 0.14.283
     * @param string $hook The admin page hook suffix.
     * @return bool
     */
    private function is_setup_wizard_hook( $hook ) {
        return false !== strpos( $hook, '_page_sitestaffr-setup' );
    }

    /**
     * Register the stylesheets for the admin area.
     *
     * @since    1.0.0
     * @param    string    $hook    The current admin page hook.
     */
    public function enqueue_styles( $hook ) {
        // Setup wizard: load fonts + global CSS + wizard-specific CSS (v0.14.184)
        if ( $this->is_setup_wizard_hook( $hook ) ) {
            // Wizard typography (self-hosted fonts — bundled locally per WP.org guidelines)
            wp_enqueue_style(
                $this->plugin_name . '-wizard-fonts',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-fonts.css',
                array(),
                self::asset_version( 'admin/css/sitestaffr-fonts.css' )
            );
            // Load global CSS (provides background, header, base styles)
            wp_enqueue_style(
                $this->plugin_name . '-global',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-global.css',
                array(),
                self::asset_version( 'admin/css/sitestaffr-global.css' ),
                'all'
            );
            // Load wizard-specific CSS
            wp_enqueue_style(
                $this->plugin_name . '-wizard',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-wizard.css',
                array( $this->plugin_name . '-global' ),
                self::asset_version( 'admin/css/sitestaffr-wizard.css' ),
                'all'
            );
            return;
        }

        // ========================================================================
        // DIAGNOSTIC LOGGING - Verify file paths and URLs (v0.5.8)
        // ========================================================================
        $global_css_url = SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-global.css';

        // ========================================================================
        // GLOBAL STYLES - Load on ALL admin pages (v0.5.0)
        // ========================================================================
        wp_enqueue_style(
            $this->plugin_name . '-global',
            $global_css_url,
            array(),
            self::asset_version( 'admin/css/sitestaffr-global.css' ),
            'all'
        );
        // Get current screen for conditional loading
        $screen = get_current_screen();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only route parameters for admin asset loading.
        $request_page_slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only route parameters for admin asset loading.
        $request_call_id   = isset( $_GET['call_id'] ) ? absint( wp_unslash( $_GET['call_id'] ) ) : 0;

        // ========================================================================
        // PAGE-SPECIFIC STYLES - Load only on their respective pages (v0.5.0)
        // ========================================================================

        // Calls page styles
        // CRITICAL FIX v0.5.9: Add $_GET['page'] fallback for menu position conflicts
        // CRITICAL FIX v0.11.45: Added sitestaffr-view-calls for View Calls page
        // FIX: Load calls CSS for ALL conversation views (all/trash/banned), not just view=all
        if ( $hook === 'toplevel_page_sitestaffr' ||
             $hook === 'sitestaffr_page_sitestaffr-calls' ||
             $hook === 'sitestaffr_page_sitestaffr-view-calls' ||
             ( $screen && $screen->id === 'toplevel_page_sitestaffr' ) ||
             ( $screen && $screen->id === 'sitestaffr_page_sitestaffr-calls' ) ||
             ( $screen && $screen->id === 'sitestaffr_page_sitestaffr-view-calls' ) ||
             'sitestaffr-calls' === $request_page_slug ||
             'sitestaffr-view-calls' === $request_page_slug ||
             'sitestaffr' === $request_page_slug ) {
            wp_enqueue_style(
                $this->plugin_name . '-calls',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-calls.css',
                array( $this->plugin_name . '-global' ),
                self::asset_version( 'admin/css/sitestaffr-calls.css' ),
                'all'
            );

            // Banned visitors JS (only on banned view).
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter for conditional asset loading.
            $is_banned_view = isset( $_GET['view'] ) && 'banned' === sanitize_key( wp_unslash( $_GET['view'] ) );
            if ( $is_banned_view ) {
                $this->enqueue_modal_component();
                wp_enqueue_script(
                    $this->plugin_name . '-calls-banned',
                    SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-calls-banned.js',
                    array( 'jquery', $this->plugin_name . '-modal' ),
                    self::asset_version( 'admin/js/sitestaffr-calls-banned.js' ),
                    true
                );
                // Only the Ban-User modal flow remains in JS (the table is
                // server-rendered and Unban is a nonce link).
                wp_localize_script( $this->plugin_name . '-calls-banned', 'sitestaffrBannedData', array(
                    'nonce' => wp_create_nonce( 'sitestaffr_banned_numbers_nonce' ),
                    'i18n'  => array(
                        'identifierRequired' => __( 'Identifier is required.', 'sitestaffr' ),
                        'banning'            => __( 'Banning...', 'sitestaffr' ),
                        'banFailed'          => __( 'Failed to ban user. Please try again.', 'sitestaffr' ),
                        'banUser'            => __( 'Ban User', 'sitestaffr' ),
                    ),
                ) );
            }
        }

        // Call Detail page - Enqueue BOTH Calls CSS + AI Knowledge CSS (v0.7.10)
        // CRITICAL FIX: Make call_id check independent of calls page condition
        // This ensures CSS loads even if page parameter detection fails
        if ( $request_call_id > 0 ) {
            // Enqueue Calls CSS (for call details page - includes two-column layout)
            wp_enqueue_style(
                $this->plugin_name . '-calls',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-calls.css',
                array( $this->plugin_name . '-global' ),
                self::asset_version( 'admin/css/sitestaffr-calls.css' ),
                'all'
            );
        }

        // Settings/Dashboard page styles (main SiteStaffr page AND settings submenu)
        // CRITICAL FIX v0.5.9: Add $_GET['page'] fallback for menu position conflicts
        if ( $hook === 'toplevel_page_sitestaffr' ||
             $hook === 'sitestaffr_page_sitestaffr-settings' ||
             ( $screen && $screen->id === 'toplevel_page_sitestaffr' ) ||
             ( $screen && $screen->id === 'sitestaffr_page_sitestaffr-settings' ) ||
             'sitestaffr' === $request_page_slug ||
             'sitestaffr-settings' === $request_page_slug ||
             false !== strpos( $hook, 'sitestaffr-my-agent' ) ||
             'sitestaffr-my-agent' === $request_page_slug ) {
            $settings_css_url = SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-settings.css';
            wp_enqueue_style(
                $this->plugin_name . '-settings',
                $settings_css_url,
                array( $this->plugin_name . '-global' ),
                self::asset_version( 'admin/css/sitestaffr-settings.css' ),
                'all'
            );
        }

        // Dashboard report card (plugin #438): the Dashboard only, not the conversation detail view.
        if ( ( 'toplevel_page_sitestaffr' === $hook || 'sitestaffr' === $request_page_slug ) && 0 === $request_call_id ) {
            wp_enqueue_style(
                $this->plugin_name . '-fonts',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-fonts.css',
                array(),
                self::asset_version( 'admin/css/sitestaffr-fonts.css' )
            );
            wp_enqueue_style(
                $this->plugin_name . '-dashboard-report',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-dashboard-report.css',
                array( $this->plugin_name . '-global', $this->plugin_name . '-settings', $this->plugin_name . '-fonts' ),
                self::asset_version( 'admin/css/sitestaffr-dashboard-report.css' ),
                'all'
            );
        }

        // Usage Dashboard page styles
        if ( $hook === 'sitestaffr_page_sitestaffr-usage' ||
             ( $screen && $screen->id === 'sitestaffr_page_sitestaffr-usage' ) ||
             'sitestaffr-usage' === $request_page_slug ) {
            // The voice minutes block is the Dashboard's own (plugin #483), so its styles come too.
            wp_enqueue_style(
                $this->plugin_name . '-fonts',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-fonts.css',
                array(),
                self::asset_version( 'admin/css/sitestaffr-fonts.css' )
            );
            wp_enqueue_style(
                $this->plugin_name . '-dashboard-report',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-dashboard-report.css',
                array( $this->plugin_name . '-global', $this->plugin_name . '-fonts' ),
                self::asset_version( 'admin/css/sitestaffr-dashboard-report.css' ),
                'all'
            );
            // The page's charts are the shared report's (plugin #284).
            wp_enqueue_style(
                $this->plugin_name . '-usage-charts',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-usage-charts.css',
                array( $this->plugin_name . '-global' ),
                self::asset_version( 'admin/css/sitestaffr-usage-charts.css' ),
                'all'
            );
            $usage_css_url = SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-usage-dashboard.css';
            wp_enqueue_style(
                $this->plugin_name . '-usage-dashboard',
                $usage_css_url,
                array( $this->plugin_name . '-global', $this->plugin_name . '-dashboard-report', $this->plugin_name . '-usage-charts' ),
                self::asset_version( 'admin/css/sitestaffr-usage-dashboard.css' ),
                'all'
            );
        }

        // Buy More Minutes modal assets on all SiteStaffr admin pages except setup wizard.
        $page_slug = $request_page_slug;
        $screen_id = ( $screen && isset( $screen->id ) ) ? (string) $screen->id : '';
        $is_sitestaffr_admin_page = (
            false !== strpos( (string) $hook, 'sitestaffr' ) ||
            false !== strpos( $screen_id, 'sitestaffr' ) ||
            0 === strpos( $page_slug, 'sitestaffr' )
        );
        $is_setup_wizard_page = (
            $this->is_setup_wizard_hook( $hook ) ||
            false !== strpos( $screen_id, '_page_sitestaffr-setup' ) ||
            $page_slug === 'sitestaffr-setup'
        );
        if ( $is_sitestaffr_admin_page && ! $is_setup_wizard_page ) {
            wp_enqueue_style(
                $this->plugin_name . '-modal',
                SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-modal.css',
                array( $this->plugin_name . '-global' ),
                self::asset_version( 'admin/css/sitestaffr-modal.css' ),
                'all'
            );
        }

        // Widget Settings page styles
        if ( $hook === 'sitestaffr_page_sitestaffr-widget-settings' ||
             ( $screen && $screen->id === 'sitestaffr_page_sitestaffr-widget-settings' ) ||
             'sitestaffr-widget-settings' === $request_page_slug ) {
            $widget_settings_css_url = SITESTAFFR_PLUGIN_URL . 'admin/css/admin-widget-settings.css';
            wp_enqueue_style(
                $this->plugin_name . '-widget-settings',
                $widget_settings_css_url,
                array( $this->plugin_name . '-global' ),
                self::asset_version( 'admin/css/admin-widget-settings.css' ),
                'all'
            );
            // Enqueue WordPress color picker
            wp_enqueue_style( 'wp-color-picker' );
            // The Chat Window tab previews the real chooser and panel, so it loads the
            // visitor-facing stylesheet rather than an admin imitation of it.
            wp_enqueue_style(
                $this->plugin_name . '-chat-panel-preview',
                SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-chat-panel.css',
                array(),
                self::asset_version( 'public/css/sitestaffr-chat-panel.css' ),
                'all'
            );
        }

        // My AI Agent page styles (includes knowledge CSS).
        if ( false !== strpos( $hook, 'sitestaffr-my-agent' ) ||
             'sitestaffr-my-agent' === $request_page_slug ) {
            wp_enqueue_style(
                $this->plugin_name . '-admin-knowledge',
                SITESTAFFR_PLUGIN_URL . 'admin/css/admin-knowledge.css',
                array( $this->plugin_name . '-global' ),
                self::asset_version( 'admin/css/admin-knowledge.css' ),
                'all'
            );
            wp_enqueue_style(
                $this->plugin_name . '-admin-my-agent',
                SITESTAFFR_PLUGIN_URL . 'admin/css/admin-my-agent.css',
                array( $this->plugin_name . '-global' ),
                self::asset_version( 'admin/css/admin-my-agent.css' ),
                'all'
            );
            // Blog Agent CSS (GA — always loaded on the My AI Agent page).
            wp_enqueue_style(
                $this->plugin_name . '-admin-blog-agent',
                SITESTAFFR_PLUGIN_URL . 'admin/css/admin-blog-agent.css',
                array( $this->plugin_name . '-admin-my-agent' ),
                self::asset_version( 'admin/css/admin-blog-agent.css' ),
                'all'
            );
            // AI Visibility Tracker CSS (Task 16/B6 — the "AI Visibility" tab
            // inside the Blog Agent view; same page condition as its neighbors).
            wp_enqueue_style(
                $this->plugin_name . '-admin-visibility',
                SITESTAFFR_PLUGIN_URL . 'admin/css/admin-visibility.css',
                array( $this->plugin_name . '-admin-blog-agent' ),
                self::asset_version( 'admin/css/admin-visibility.css' ),
                'all'
            );
        }
    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.0
     * @param    string    $hook    The current admin page hook.
     */
    public function enqueue_scripts( $hook ) {
        // Register (not enqueue) the shared components up front so any branch
        // below can list them as dependencies and WP pulls them in
        // automatically. Registration alone ships nothing.
        self::register_save_ux();
        self::register_tabs();

        // Get current screen to conditionally load scripts
        $screen = get_current_screen();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only route parameters for admin asset loading.
        $request_page_slug   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only route parameters for admin asset loading.
        $request_cycle_offset = isset( $_GET['cycle_offset'] ) ? absint( wp_unslash( $_GET['cycle_offset'] ) ) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only route parameters for admin asset loading.
        $request_call_id = isset( $_GET['call_id'] ) ? absint( wp_unslash( $_GET['call_id'] ) ) : 0;

        // Dequeue WordPress block-editor scripts on the setup wizard page.
        // These can cause ".register" errors when wp-data isn't loaded.
        // IMPORTANT: Only dequeue, never deregister — deregistering breaks
        // dependency chains for other plugins (e.g., Elementor, Crocoblock)
        // that load admin-wide scripts depending on wp-i18n, wp-hooks, etc.
        if ( $this->is_setup_wizard_hook( $hook ) ) {
            $scripts_to_remove = array(
                // PRIMARY CONFLICT SCRIPTS - These cause .register errors
                'wp-hooks',
                'wp-dom-ready',
                'wp-i18n',
                'wp-a11y',
                // Block editor scripts that depend on wp.data
                'wp-edit-post',
                'wp-editor',
                'wp-block-library',
                'wp-block-editor',
                'wp-blocks',
                'wp-edit-site',
                'wp-format-library',
                'wp-list-reusable-blocks',
                'wp-nux',
                'wp-plugins',
                'wp-edit-widgets',
                'wp-customize-widgets',
                'wp-widgets',
                'wp-data',
                'wp-redux-routine',
                'wp-core-data',
                'wp-block-directory',
                'wp-reusable-blocks',
                'wp-patterns',
                'wp-element',
                'wp-components',
            );

            foreach ( $scripts_to_remove as $script_handle ) {
                wp_dequeue_script( $script_handle );
            }

            // Enqueue setup wizard external JS (no jQuery dependency).
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param for UI state.
            $checkout_complete = isset( $_GET['checkout_complete'] ) ? sanitize_key( wp_unslash( $_GET['checkout_complete'] ) ) : '';

            wp_enqueue_script(
                $this->plugin_name . '-setup-wizard',
                SITESTAFFR_PLUGIN_URL . 'admin/js/setup-wizard.js',
                array(),
                self::asset_version( 'admin/js/setup-wizard.js' ),
                true
            );
            $this->enqueue_timezone_notice();
            wp_localize_script( $this->plugin_name . '-setup-wizard', 'sitestaffrWizardData', array_merge( SiteStaffr_Wizard_Look::enqueue( $this->plugin_name ), array(
                'totalSteps'               => SiteStaffr_Wizard_Look::total_steps(),
                'ajaxUrl'                  => admin_url( 'admin-ajax.php' ),
                'dashboardUrl'             => admin_url( 'admin.php?page=sitestaffr' ),
                'widgetSettingsUrl'         => admin_url( 'admin.php?page=sitestaffr-widget-settings' ),
                // Knowledge is the first tab of My AI Agent, so the bare page lands on it (#240).
                'knowledgeUrl'             => admin_url( 'admin.php?page=sitestaffr-my-agent' ),
                'testWidgetUrl'            => class_exists( 'SiteStaffr_Test_Mode' ) ? SiteStaffr_Test_Mode::launch_url() : '',
                'generateDescriptionNonce' => wp_create_nonce( 'sitestaffr_generate_business_description' ),
                'identityJobNonce'         => wp_create_nonce( 'sitestaffr_identity_job' ),
                'restUrl'                  => esc_url_raw( rest_url( 'sitestaffr/v1/' ) ),
                'restNonce'                => wp_create_nonce( 'wp_rest' ),
                'checkoutComplete'         => $checkout_complete,
                'healthTerms'              => SiteStaffr_Health_Terms_Wizard::client_data() + array(
                    'answerRequired' => __( 'Please answer whether patients may share health details.', 'sitestaffr' ),
                    'nameRequired'   => __( 'Please enter your full name.', 'sitestaffr' ),
                    'titleRequired'  => __( 'Please enter your title.', 'sitestaffr' ),
                    'authority'      => __( 'Please confirm you are authorized to accept for the practice.', 'sitestaffr' ),
                    'inviteRequired' => __( 'Please enter their name and email.', 'sitestaffr' ),
                    /* translators: %s: a name. */
                    'sent'           => __( 'Sent to %s. They accept from the link in their email; you can carry on with setup.', 'sitestaffr' ),
                    'continue'       => __( 'Continue', 'sitestaffr' ),
                    'stepLabel'      => __( 'Health data terms', 'sitestaffr' ),
                ),
                'i18n'                     => array(
                    'next'                    => __( 'Next', 'sitestaffr' ),
                    'businessNameRequired'    => __( 'Business name is required.', 'sitestaffr' ),
                    'invalidPhone'            => __( 'That phone number looks too short — double-check it or leave it blank.', 'sitestaffr' ),
                    'saveError'               => __( 'Error saving settings. Please try again.', 'sitestaffr' ),
                    'connectionError'         => __( 'Connection error. Please try again.', 'sitestaffr' ),
                    'allSet'                  => __( "You're All Set!", 'sitestaffr' ),
                    'allSetDesc'              => __( 'Your AI agent is live on your site and ready to help visitors.', 'sitestaffr' ),
                    'meetYourAgent'           => __( 'Meet your agent', 'sitestaffr' ),
                    'meetYourAgentNote'       => __( 'Have a quick practice conversation — it won\'t appear in your stats or leads.', 'sitestaffr' ),
                    'skipToDashboard'         => __( 'Skip to Dashboard', 'sitestaffr' ),
                    'reviewKnowledge'         => __( 'See what your AI learned', 'sitestaffr' ),
                    'readFullDescription'     => __( 'Read full description', 'sitestaffr' ),
                    'showLessDescription'     => __( 'Show less', 'sitestaffr' ),
                    'scanPreparing'           => __( 'Finding your best pages...', 'sitestaffr' ),
                    /* translators: %1: current page number, %2: total pages. */
                    'scanLearning'            => __( 'Learning your website: page %1 of %2...', 'sitestaffr' ),
                    'scanWriting'             => __( 'Writing your business description...', 'sitestaffr' ),
                    'scanFailed'              => __( 'We could not learn your website automatically. Please write a short description below.', 'sitestaffr' ),
                    /* translators: %d: number of pages read into the knowledge base. */
                    'readPagesTitle'          => __( 'Your agent read %d pages of your site', 'sitestaffr' ),
                    /* translators: %d: number of pages synced into the knowledge base. */
                    'learnedFromPages'        => __( 'Below is the short summary it keeps in mind at all times. The full text of those %d pages is stored too — your agent searches it whenever a visitor asks something specific. Review it any time under My AI Agent → Knowledge.', 'sitestaffr' ),
                    'selectHours'             => __( 'Please select your business hours before continuing.', 'sitestaffr' ),
                    'addDescription'          => __( 'Please add a business description before continuing.', 'sitestaffr' ),
                    'generateDescription'     => __( 'Please generate a business description before continuing. Use the Generate button above.', 'sitestaffr' ),
                    'saveEnhancementError'    => __( 'Error saving enhancement data. Please try again.', 'sitestaffr' ),
                    'open'                    => __( 'Open', 'sitestaffr' ),
                    'closed'                  => __( 'Closed', 'sitestaffr' ),
                    'scanParseError'          => __( 'Error processing response. Please try again.', 'sitestaffr' ),
                    'scanEndpointUnavailable' => __( 'Website scan endpoint is unavailable (AJAX returned 0). Please sync plugin files and refresh wp-admin.', 'sitestaffr' ),
                    'scanRequestFailed'       => __( 'Website scan request failed. Please refresh and try again.', 'sitestaffr' ),
                    'scanRateLimited'         => __( 'You\'ve reached the daily limit for description generations. Please try again tomorrow.', 'sitestaffr' ),
                    'scanFailed'              => __( 'Unable to scan website. You can write your description manually below.', 'sitestaffr' ),
                    'scanConnectionError'     => __( 'Connection error. You can write your description manually below.', 'sitestaffr' ),
                    'lookReadFailed'          => __( 'We could not read your site just now. You can skip this step and choose a look later under Widget Settings.', 'sitestaffr' ),
                    'lookSaveFailed'          => __( 'We could not save your chat window. Please try again, or skip this step and choose a look later.', 'sitestaffr' ),
                    'agencyWrongNote'         => __( 'Or skip this and choose a plan. Your setup is not affected.', 'sitestaffr' ),
                    'agencyWrongNoteHasPlan'  => __( 'Your setup is not affected. Press Continue above to keep going.', 'sitestaffr' ),
                    'agencyWaitNote'          => __( 'Your setup is not affected. Choose a plan above to keep going.', 'sitestaffr' ),
                    'agencyWaitNoteHasPlan'   => __( 'Your setup is not affected. Press Continue above to keep going.', 'sitestaffr' ),
                    'checkoutDidNotOpen'      => __( 'Checkout did not open.', 'sitestaffr' ),
                    'checkoutNothingCharged'  => __( 'Nothing was charged. Check your connection and press the plan again.', 'sitestaffr' ),
                ),
                // The agency code box on step 2 (#520) opens in its connected state on a return visit.
                'agency'                   => self::agency_view(),
            ) ) );

            return;
        }

        // ========================================================================
        // GLOBAL SCRIPTS - Load on ALL admin pages (v0.5.7)
        // ========================================================================

        // Tooltip functionality - used across all SiteStaffr admin pages
        wp_enqueue_script(
            $this->plugin_name . '-tooltips',
            SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-tooltips.js',
            array( 'jquery' ),
            self::asset_version( 'admin/js/sitestaffr-tooltips.js' ),
            false  // Load in header to ensure tooltips work immediately
        );

        // Low-balance alert dismiss handler (attached to tooltips, which loads on all pages).
        wp_localize_script( $this->plugin_name . '-tooltips', 'sitestaffrAlertDismiss', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'sitestaffr_low_balance_dismiss' ),
        ) );
        // Deferred to DOM-ready (jQuery is a dependency of tooltips): tooltips loads in the <head>,
        // so this ran before the banner existed in the DOM and the dismiss button was never wired up.
        wp_add_inline_script( $this->plugin_name . '-tooltips', 'jQuery(function(){var a=document.getElementById("sitestaffr-global-low-balance-alert");if(!a)return;var d=a.querySelector(".sitestaffr-alert-dismiss");if(!d)return;d.addEventListener("click",function(){a.style.transition="opacity 0.3s ease, max-height 0.3s ease";a.style.opacity="0";a.style.maxHeight="0";a.style.overflow="hidden";a.style.marginBottom="0";a.style.padding="0";setTimeout(function(){a.remove()},350);var c=sitestaffrAlertDismiss||{};var x=new XMLHttpRequest();x.open("POST",c.ajaxUrl,true);x.setRequestHeader("Content-Type","application/x-www-form-urlencoded");var l=encodeURIComponent(a.getAttribute("data-alert-level")||"");x.send("action=sitestaffr_dismiss_low_balance_alert&nonce="+encodeURIComponent(c.nonce)+"&alert_level="+l)})});' );
        // Global header (#448): on a phone the page tabs scroll sideways; bring the current one into view.
        wp_add_inline_script( $this->plugin_name . '-tooltips', 'jQuery(function(){var t=document.querySelector(".sitestaffr-gh-tabs a.is-on");if(!t||window.innerWidth>782)return;var n=t.parentNode;n.scrollLeft=t.offsetLeft-n.offsetLeft-(n.clientWidth-t.offsetWidth)/2;});' );

        // Diagnostics page script (only when diagnostics files are present).
        if ( file_exists( SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-diagnostics.php' ) &&
             ( $hook === 'sitestaffr_page_sitestaffr-diagnostics' ||
                ( $screen && $screen->id === 'sitestaffr_page_sitestaffr-diagnostics' ) ||
                'sitestaffr-diagnostics' === $request_page_slug ) ) {
            wp_enqueue_script(
                $this->plugin_name . '-diagnostics',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-diagnostics.js',
                array( 'jquery' ),
                self::asset_version( 'admin/js/sitestaffr-diagnostics.js' ),
                true // Load in footer
            );

            // Pass nonce to JavaScript
            wp_localize_script(
                $this->plugin_name . '-diagnostics',
                'sitestaffrDiagnostics',
                array(
                    'nonce' => wp_create_nonce( 'sitestaffr_diagnostics_nonce' ),
                )
            );

        }

        // Call Detail page scripts (copy session ID, ban IP, mark unread, delete, report issue).
        if ( $request_call_id > 0 ) {
            $this->enqueue_email_modal_assets( $this->get_configured_recipients() );
            $this->enqueue_modal_component();
            wp_enqueue_script(
                $this->plugin_name . '-call-detail',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-call-detail.js',
                array( 'jquery', $this->plugin_name . '-modal' ),
                self::asset_version( 'admin/js/sitestaffr-call-detail.js' ),
                true
            );
            wp_localize_script( $this->plugin_name . '-call-detail', 'sitestaffrCallDetailData', array(
                'banNonce'     => wp_create_nonce( 'sitestaffr_banned_numbers_nonce' ),
                'ajaxNonce'    => wp_create_nonce( 'sitestaffr_ajax_nonce' ),
                'callsListUrl' => wp_nonce_url( admin_url( 'admin.php?page=sitestaffr&view=all' ), 'sitestaffr_view' ),
                'dashboardUrl' => admin_url( 'admin.php?page=sitestaffr' ),
                'i18n'         => array(
                    'copied'           => __( 'Copied!', 'sitestaffr' ),
                    // translators: %s: the IP address.
                    'confirmBan'       => __( 'Ban the IP address %s for 24 hours? Any phone number or email this visitor gave is banned for good.', 'sitestaffr' ),
                    'confirmBanVisitor' => __( 'This blocks their device for good, their internet address for 24 hours, and the phone and email they gave.', 'sitestaffr' ),
                    // translators: %s: the phone number and email the visitor gave, comma separated.
                    'banContacts'      => __( 'Banned for good: %s', 'sitestaffr' ),
                    'banVisitorSuccess' => __( 'Visitor banned successfully.', 'sitestaffr' ),
                    'banning'          => __( 'Banning...', 'sitestaffr' ),
                    'banSuccess'       => __( 'IP address banned for 24 hours.', 'sitestaffr' ),
                    'banFailed'        => __( 'Failed to ban IP address.', 'sitestaffr' ),
                    'banFailedRetry'   => __( 'Failed to ban IP address. Please try again.', 'sitestaffr' ),
                    'visitorBanned'    => __( 'Visitor banned', 'sitestaffr' ),
                    'confirmDelete'    => __( 'Move this conversation to the trash? You can restore it from Trash.', 'sitestaffr' ),
                    'deleteFailed'     => __( 'Failed to delete conversation.', 'sitestaffr' ),
                    'deleteFailedRetry' => __( 'Failed to delete conversation. Please try again.', 'sitestaffr' ),
                    'submitReport'     => __( 'Submit Report', 'sitestaffr' ),
                    'selectIssueType'  => __( 'Please select an issue type.', 'sitestaffr' ),
                    'submitting'       => __( 'Submitting...', 'sitestaffr' ),
                    'reportFailed'     => __( 'Failed to submit report. Please try again.', 'sitestaffr' ),
                ),
            ) );

            // Followed up / Undo control (plugin #438). Loaded here, not in the Dashboard
            // block, so it covers the detail view from both page=sitestaffr and page=sitestaffr-calls.
            $this->enqueue_followed_up_control();
        }

        // Widget Settings page scripts
        if ( $hook === 'sitestaffr_page_sitestaffr-widget-settings' ||
             ( $screen && $screen->id === 'sitestaffr_page_sitestaffr-widget-settings' ) ||
             'sitestaffr-widget-settings' === $request_page_slug ) {
            // Enqueue WordPress color picker
            wp_enqueue_script( 'wp-color-picker' );

            // Business instructions are edited from a button, in a dialog, so the screen needs
            // the same editor the My AI Agent page mounts inline.
            self::enqueue_custom_instructions_component();

            // The site's own corner radii, read the same way the shortcode reads them (legacy
            // single value first, then 80px), so a button with no radius of its own shows in
            // the editor exactly what it renders.
            $ws_settings          = get_option( 'sitestaffr_widget_settings', array() );
            $ws_settings          = is_array( $ws_settings ) ? $ws_settings : array();
            $ws_legacy_radius     = isset( $ws_settings['button_border_radius'] ) ? intval( $ws_settings['button_border_radius'] ) : 80;
            $button_radius_top_default    = isset( $ws_settings['button_border_radius_top'] ) ? intval( $ws_settings['button_border_radius_top'] ) : $ws_legacy_radius;
            $button_radius_right_default  = isset( $ws_settings['button_border_radius_right'] ) ? intval( $ws_settings['button_border_radius_right'] ) : $ws_legacy_radius;
            $button_radius_bottom_default = isset( $ws_settings['button_border_radius_bottom'] ) ? intval( $ws_settings['button_border_radius_bottom'] ) : $ws_legacy_radius;
            $button_radius_left_default   = isset( $ws_settings['button_border_radius_left'] ) ? intval( $ws_settings['button_border_radius_left'] ) : $ws_legacy_radius;

            // The Form tab's Spanish rows (#701): pure helpers, loaded first so the screen can call them.
            wp_enqueue_script(
                $this->plugin_name . '-form-language',
                SITESTAFFR_PLUGIN_URL . 'admin/js/form-language.js',
                array(),
                self::asset_version( 'admin/js/form-language.js' ),
                true
            );

            // Enqueue widget settings live preview script
            wp_enqueue_script(
                $this->plugin_name . '-widget-settings',
                SITESTAFFR_PLUGIN_URL . 'admin/js/admin-widget-settings.js',
                array( 'jquery', 'jquery-ui-sortable', 'wp-color-picker', 'sitestaffr-modal', 'sitestaffr-save-ux', 'sitestaffr-tabs', 'sitestaffr-custom-instructions', $this->plugin_name . '-form-language' ),
                self::asset_version( 'admin/js/admin-widget-settings.js' ),
                true
            );

            // Forms on a page (#466): the page stylesheet and script for the Look preview, and
            // the Form tab's "On a page" strip and Look dialog.
            wp_enqueue_style( 'sitestaffr-form', SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-form.css', array(), SITESTAFFR_VERSION );
            wp_enqueue_script( 'sitestaffr-form', SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-form.js', array(), SITESTAFFR_VERSION, true );
            wp_enqueue_script(
                $this->plugin_name . '-form-look-model',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-form-look-model.js',
                array(),
                self::asset_version( 'admin/js/sitestaffr-form-look-model.js' ),
                true
            );
            wp_enqueue_script(
                $this->plugin_name . '-form-page',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-form-page.js',
                array( 'jquery', 'sitestaffr-modal', $this->plugin_name . '-widget-settings', 'sitestaffr-form', $this->plugin_name . '-form-look-model' ),
                self::asset_version( 'admin/js/sitestaffr-form-page.js' ),
                true
            );

            // The chat panel's looks and controls (#395). The model is the same file the visitor's
            // widget loads; the screen only drives it, so the two cannot drift.
            if ( SiteStaffr_Panel_Look::redesign_enabled() ) {
                wp_enqueue_script(
                    'sitestaffr-panel-model',
                    SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-panel.js',
                    array(),
                    self::asset_version( 'public/js/sitestaffr-panel.js' ),
                    true
                );
                wp_enqueue_script(
                    $this->plugin_name . '-panel-settings',
                    SITESTAFFR_PLUGIN_URL . 'admin/js/admin-panel-settings.js',
                    array( 'jquery', 'sitestaffr-panel-model', $this->plugin_name . '-widget-settings' ),
                    self::asset_version( 'admin/js/admin-panel-settings.js' ),
                    true
                );
                // The Chat Window's "Color, logo and font" window replaces the logo from the Media Library (#598).
                wp_enqueue_media();

                // Match my site on a classic or page-builder theme: the owner's browser reads the
                // home page when the owner asks. A block theme is read on the server instead.
                if ( ! wp_is_block_theme() ) {
                    wp_enqueue_script(
                        $this->plugin_name . '-site-style-sampler',
                        SITESTAFFR_PLUGIN_URL . 'admin/js/admin-site-style-sampler.js',
                        array(),
                        self::asset_version( 'admin/js/admin-site-style-sampler.js' ),
                        true
                    );
                    wp_localize_script(
                        $this->plugin_name . '-site-style-sampler',
                        'sitestaffr_site_style',
                        array(
                            'ajax_url'   => admin_url( 'admin-ajax.php' ),
                            'nonce'      => wp_create_nonce( 'sitestaffr_save_widget_settings' ),
                            'sample_url' => add_query_arg( 'sitestaffr_sample', '1', home_url( '/' ) ),
                            // A frame can be read only on the same origin as this screen. http vs https, www vs bare and a
                            // split site/home URL are different origins: then the server reads the page instead.
                            'same_origin' => SiteStaffr_Site_Style::same_origin( home_url( '/' ), admin_url() ),
                            'labels'     => array(
                                'reading'  => __( 'Reading your home page...', 'sitestaffr' ),
                                'fallback' => __( 'Your Brand color is used until you pick one.', 'sitestaffr' ),
                                'found'    => __( 'We found:', 'sitestaffr' ),
                                'using'    => __( 'Using your site:', 'sitestaffr' ),
                                'color'    => __( 'color', 'sitestaffr' ),
                                'font'     => __( 'font', 'sitestaffr' ),
                                'text_font' => __( 'text font', 'sitestaffr' ),
                                'corners'  => __( 'corners', 'sitestaffr' ),
                                'cancelled' => __( 'Kept your current look.', 'sitestaffr' ),
                            ),
                            'messages'   => array(
                                'blocked'       => __( 'Your home page asked for a password or blocked this check, so we could not read it.', 'sitestaffr' ),
                                'unavailable'   => __( 'Your home page did not load right now (maintenance mode or a server error).', 'sitestaffr' ),
                                'not_found'     => __( 'We could not find your home page.', 'sitestaffr' ),
                                'timeout'       => __( 'Your home page took too long to load.', 'sitestaffr' ),
                                'network'       => __( 'We could not reach your home page from here.', 'sitestaffr' ),
                                'nothing_found' => __( 'We looked at your home page but found no button or heading to read.', 'sitestaffr' ),
                                'nothing_usable' => __( 'We read your home page but found nothing we can use (colors that are plain black or white are skipped).', 'sitestaffr' ),
                                'cross_origin'  => __( 'Your home page is on a different address than this screen (http vs https, or www), so it was read from the server and may be less exact.', 'sitestaffr' ),
                                'save_failed'   => __( 'We read your home page but could not save the result. Try again.', 'sitestaffr' ),
                            ),
                        )
                    );
                }
            }

            $sitestaffr_forms_used_by = array();
            if ( class_exists( 'SiteStaffr_Forms' ) ) {
                foreach ( array_keys( SiteStaffr_Forms::all() ) as $sitestaffr_form_key ) {
                    $sitestaffr_forms_used_by[ $sitestaffr_form_key ] = SiteStaffr_Forms::used_by( $sitestaffr_form_key );
                }
            }

            // Localize script with plugin data
            wp_localize_script(
                $this->plugin_name . '-widget-settings',
                'sitestaffr_admin_data',
                array(
                    'plugin_url'          => SITESTAFFR_PLUGIN_URL,
                    'middleware_url'      => SITESTAFFR_MIDDLEWARE_URL,
                    'version'             => SITESTAFFR_VERSION,
                    'save_widget_nonce'   => wp_create_nonce( 'sitestaffr_save_widget_settings' ),
                    // Every button record, so switching the picker repopulates the fields
                    // without a round trip. Style only — instructions ride along because the
                    // same section edits them, but they are owner-authored and admin-only.
                    'buttons'             => class_exists( 'SiteStaffr_Buttons' ) ? SiteStaffr_Buttons::all() : array(),
                    'button_default_key'  => class_exists( 'SiteStaffr_Buttons' ) ? SiteStaffr_Buttons::DEFAULT_KEY : 'default',
                    // The brand (Settings → Brand): the primary for "Use my brand color" and the
                    // one table of which color field takes which color (applyBrandColor()). The
                    // quick picks in every picker come from sitestaffrBrandSwatches.
                    'brand_primary'       => SiteStaffr_Brand::primary(),
                    'brand_color_fields'  => SiteStaffr_Brand::color_field_templates(),
                    // Guided Forms: every stored form, plus the type library the picker is built
                    // from. ⚠️ The library is sent as DATA rather than written out as <option>
                    // tags, because the same list has to drive the picker, the placeholder text
                    // and the preview of what the agent will actually say. Three copies of a list
                    // of field types is how the twelfth boundary bug happened.
                    'forms'               => class_exists( 'SiteStaffr_Forms' ) ? SiteStaffr_Forms::all() : array(),
                    // Which buttons point at each form, keyed by form. Derived server-side so
                    // the Form tab can show "Used by 2 buttons" without the screen recomputing
                    // it from a button list it may have refreshed at a different moment.
                    'forms_used_by'       => $sitestaffr_forms_used_by,
                    // The chat style shapes the Fixed Widget launcher on the site (#697); the Fixed Widget tab says so.
                    'launcher_look'       => SiteStaffr_Panel_Look::launcher_shape( (array) get_option( 'sitestaffr_widget_settings', array() ) ),
                    // Forms on a page (#466): which posts show each form, and whether this user may
                    // change a form's custom CSS (it is printed as-is, so unfiltered_html only).
                    'forms_on_pages'      => class_exists( 'SiteStaffr_Form_Renderer' ) ? SiteStaffr_Form_Renderer::pages_by_form() : array(),
                    'can_custom_css'      => current_user_can( 'unfiltered_html' ),
                    // The Look dialog's styles (#466): the one table PHP owns, so the script keeps no copy
                    // of it. The frame loads only the form stylesheet and script, in the site's font.
                    'form_look'           => class_exists( 'SiteStaffr_Forms' ) ? array(
                        'styles'    => SiteStaffr_Forms::look_styles(),
                        'styleKeys' => SiteStaffr_Forms::LOOK_STYLE_KEYS,
                        'keptKeys'  => SiteStaffr_Forms::LOOK_KEPT_KEYS,
                        'cssUrl'    => SITESTAFFR_PLUGIN_URL . 'public/css/sitestaffr-form.css?ver=' . SITESTAFFR_VERSION,
                        'jsUrl'     => SITESTAFFR_PLUGIN_URL . 'public/js/sitestaffr-form.js?ver=' . SITESTAFFR_VERSION,
                        'font'      => class_exists( 'SiteStaffr_Panel_Look' ) ? SiteStaffr_Panel_Look::site_font_name() : '',
                    ) : array(),
                    'form_field_types'    => class_exists( 'SiteStaffr_Form_Fields' ) ? SiteStaffr_Form_Fields::types() : array(),
                    // One form in two languages (#701): the two languages and SiteStaffr's own words in the
                    // second, for the Form tab's switch. Empty when the main language is not one it carries.
                    'form_language'       => class_exists( 'SiteStaffr_Page_Language' ) ? SiteStaffr_Page_Language::form_editor_data() : array(),
                    'form_off_topic'      => array(
                        'brief' => __( 'Answer briefly, then carry on with the form', 'sitestaffr' ),
                        'free'  => __( 'Answer properly, then carry on with the form', 'sitestaffr' ),
                        'stay'  => __( 'Say the team will cover it, and carry on', 'sitestaffr' ),
                    ),
                    // What the corner inputs should show for a button carrying no radius of its
                    // own — it renders the site's, so the editor must too.
                    'button_radius_default' => array(
                        'top'    => $button_radius_top_default,
                        'right'  => $button_radius_right_default,
                        'bottom' => $button_radius_bottom_default,
                        'left'   => $button_radius_left_default,
                    ),
                    // The My AI Agent list, so each button can show what it inherits.
                    'business_instructions' => class_exists( 'SiteStaffr_Buttons' ) ? SiteStaffr_Buttons::business_instructions() : array(),
                    // The handful of strings the button list builds its rows from.
                    'button_strings'      => array(
                        'always_on'      => __( 'Always on', 'sitestaffr' ),
                        'off'            => __( 'Off', 'sitestaffr' ),
                        'instruction'    => __( 'instruction', 'sitestaffr' ),
                        'instructions'   => __( 'instructions', 'sitestaffr' ),
                        'none_yet'       => __( 'None yet', 'sitestaffr' ),
                        'copy'           => __( 'Click to copy shortcode', 'sitestaffr' ),
                        'duplicate'      => __( 'Duplicate', 'sitestaffr' ),
                        'delete'         => __( 'Delete', 'sitestaffr' ),
                        'edit'           => __( 'Edit', 'sitestaffr' ),
                        'name_title'       => __( 'Name your button', 'sitestaffr' ),
                        'name_label'       => __( 'Button name', 'sitestaffr' ),
                        /* translators: example name shown in the empty Button name field. */
                        'name_placeholder' => __( 'Check engine light', 'sitestaffr' ),
                        'name_ok'          => __( 'Add button', 'sitestaffr' ),
                        'delete_confirm' => __( 'Delete this button? Pages using it will show the Default button instead.', 'sitestaffr' ),
                        'failed'         => __( 'That did not work.', 'sitestaffr' ),
                        'off_everywhere' => __( 'off everywhere', 'sitestaffr' ),
                        'ci_delete_confirm' => __( 'Delete this instruction? It is removed from every button that inherits it.', 'sitestaffr' ),
                        'ci_plan_includes'  => self::custom_instructions_plan_includes( self::current_custom_instructions_limit() ),
                        // Guided Forms.
                        'form_new'         => __( 'Build a new form…', 'sitestaffr' ),
                        'form_no_fields'   => __( 'No questions yet. Add one and the agent starts asking for it. No instructions needed.', 'sitestaffr' ),
                        'form_required'    => __( 'Required', 'sitestaffr' ),
                        'form_optional'    => __( 'Optional', 'sitestaffr' ),
                        'form_delete_field' => __( 'Remove this question from the form?', 'sitestaffr' ),
                        'form_used_by_one'   => __( 'Used by 1 button', 'sitestaffr' ),
                        /* translators: %d: number of buttons. */
                        'form_used_by_many'  => __( 'Used by %d buttons', 'sitestaffr' ),
                        'form_unused'        => __( 'Not used by any button', 'sitestaffr' ),
                        'form_questions_one' => __( '1 question', 'sitestaffr' ),
                        /* translators: %d: number of questions. */
                        'form_questions'     => __( '%d questions', 'sitestaffr' ),
                        'form_new_title'     => __( 'Create a form', 'sitestaffr' ),
                        'form_shared_one'    => __( 'Also used by 1 other button', 'sitestaffr' ),
                        /* translators: %d: number of other buttons using this form. */
                        'form_shared_many'   => __( 'Also used by %d other buttons', 'sitestaffr' ),
                        /* translators: %s: comma-separated list of button names. */
                        'form_delete_used'   => __( 'Delete this form? These buttons use it and will stop collecting: %s', 'sitestaffr' ),
                        'form_delete_plain'  => __( 'Delete this form?', 'sitestaffr' ),
                        /* translators: %s: comma-separated page titles. */
                        'form_delete_pages'  => __( 'These pages show it and will show nothing in its place: %s', 'sitestaffr' ),
                        'form_pages_one'     => __( 'On 1 page', 'sitestaffr' ),
                        /* translators: %d: number of pages. */
                        'form_pages_many'    => __( 'On %d pages', 'sitestaffr' ),
                        'form_pages_none'    => __( 'Not on any page yet. Paste the shortcode, or add the SiteStaffr Form block.', 'sitestaffr' ),
                        'form_pages_label'   => __( 'Shown on:', 'sitestaffr' ),
                        'form_copied'        => __( 'Copied', 'sitestaffr' ),
                        'form_look_failed'   => __( 'The preview did not load. Your changes are kept.', 'sitestaffr' ),
                        'form_look_preview_title' => __( 'Preview of the form', 'sitestaffr' ),
                        'form_look_site_default'  => __( 'Site default', 'sitestaffr' ),
                        /* translators: 1: name of the style the owner is moving to, 2: name of the style they are leaving, e.g. Soft, Refined. */
                        'form_look_switch_one'    => __( 'Switch to %1$s? Your change to %2$s will be replaced.', 'sitestaffr' ),
                        /* translators: 1: name of the style the owner is moving to, 2: name of the style they are leaving, 3: how many changes (2 or more). */
                        'form_look_switch_many'   => __( 'Switch to %1$s? Your %3$s changes to %2$s will be replaced.', 'sitestaffr' ),
                        'form_look_switch_stay'   => __( 'Your colors, button text and custom CSS stay.', 'sitestaffr' ),
                        /* translators: %s: name of the style, e.g. Refined. */
                        'form_look_keep'          => __( 'Keep %s', 'sitestaffr' ),
                        /* translators: %s: name of the style, e.g. Soft. */
                        'form_look_switch_go'     => __( 'Switch to %s', 'sitestaffr' ),
                        /* translators: %s: email addresses that were not saved. */
                        'form_notify_dropped' => __( "We couldn't use: %s.", 'sitestaffr' ),
                        'form_notify_fallback' => __( 'Leads go to your Settings address instead.', 'sitestaffr' ),
                        'form_empty_title'   => __( 'No forms yet', 'sitestaffr' ),
                        'form_empty_body'    => __( 'A form is a set of questions your agent asks. Pick the questions and it handles how to ask them.', 'sitestaffr' ),
                        'form_will_ask'    => __( 'The agent opens with:', 'sitestaffr' ),
                        'form_will_ask_en' => __( 'On English pages the agent opens with:', 'sitestaffr' ),
                        'form_will_ask_es' => __( 'On Spanish pages the agent opens with:', 'sitestaffr' ),
                        /* translators: %s: a language's name, e.g. Portuguese */
                        'form_will_ask_in' => __( 'On %s pages the agent opens with:', 'sitestaffr' ),
                        /* translators: %s: a language name, e.g. "Español". */
                        'form_call_it_in'  => __( 'Call it in %s', 'sitestaffr' ),
                        /* translators: %s: a language name, e.g. "Español". */
                        'form_options_in'  => __( 'Options in %s, one per line', 'sitestaffr' ),
                        'form_busy'        => __( 'Still working on the previous action. Try again in a moment.', 'sitestaffr' ),
                        'form_reorder'     => __( 'Drag to reorder, or use the arrow keys', 'sitestaffr' ),
                    ),
                    // The business instructions are edited in a dialog on this screen, through the
                    // My AI Agent endpoints — hence that screen's nonce and plan allowance.
                    'agent_nonce'         => wp_create_nonce( 'sitestaffr_agent_nonce' ),
                    'ci_limit'            => self::current_custom_instructions_limit(),
                    'ci_max_length'       => self::CUSTOM_INSTRUCTION_MAX_LENGTH,
                    'launcher_icons'      => SiteStaffr_Launcher_Icon::admin_data( (array) get_option( 'sitestaffr_widget_settings', array() ) ),
                    'launcher_icon_text'  => array(
                        'uploading' => __( 'Cleaning your icon...', 'sitestaffr' ),
                        'failed'    => __( 'That upload did not work. Try again.', 'sitestaffr' ),
                        'not_svg'   => __( 'Pick an SVG file.', 'sitestaffr' ),
                        'too_big'   => __( 'That SVG is over 50 KB. Try a simpler icon.', 'sitestaffr' ),
                        'removed'   => __( 'Your icon is removed. The button shows Chat.', 'sitestaffr' ),
                        /* translators: %s: the kind of page, "white" or "dark". */
                        'warn'      => __( 'Your icon color is close to a %s page. The halo keeps it visible, but a color that stands out from your page reads better.', 'sitestaffr' ),
                        /* translators: %s: a contrast ratio like 3.0 */
                        'blendWarn' => __( 'Parts of this icon are hard to see on some pages, even with its outline (%s to 1 where it is weakest). Two colors that are both light, or both dark, read better.', 'sitestaffr' ),
                        'white'     => __( 'white', 'sitestaffr' ),
                        'dark'      => __( 'dark', 'sitestaffr' ),
                        'this'      => __( 'this', 'sitestaffr' ),
                    ),
                    'sitestaffr_icon_svg' => file_get_contents( SITESTAFFR_PLUGIN_DIR . 'assets/images/sitestaffr-icon.svg' ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin asset
                    'plan_name'           => class_exists( 'SiteStaffr_Billing_State' ) ? sanitize_key( isset( SiteStaffr_Billing_State::get_cache()['plan_name'] ) ? SiteStaffr_Billing_State::get_cache()['plan_name'] : 'starter' ) : 'starter',
                )
            );

        }

        // Settings page scripts (v0.12.11 - AI Voice Selector)
        if ( $hook === 'sitestaffr_page_sitestaffr-settings' ||
             ( $screen && $screen->id === 'sitestaffr_page_sitestaffr-settings' ) ||
             'sitestaffr-settings' === $request_page_slug ) {
            // Enqueue settings page JS (copy, save, hours editor, generate description, etc.)
            $this->enqueue_modal_component();
            // The Brand card: color pickers, and the media library for the logo.
            wp_enqueue_media();
            wp_enqueue_style( 'wp-color-picker' );
            wp_enqueue_script(
                $this->plugin_name . '-settings-page',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-settings-page.js',
                array( 'jquery', $this->plugin_name . '-modal', 'sitestaffr-save-ux', 'wp-color-picker' ),
                self::asset_version( 'admin/js/sitestaffr-settings-page.js' ),
                true
            );
            $this->enqueue_timezone_notice();
            wp_localize_script( $this->plugin_name . '-settings-page', 'sitestaffrSettingsPageData', array(
                'pluginUrl'      => SITESTAFFR_PLUGIN_URL,
                'pluginVersion'  => SITESTAFFR_VERSION,
                'siteUrl'        => sitestaffr_canonical_site_url(),
                'nonces'         => array(
                    'admin'               => wp_create_nonce( 'sitestaffr_admin_nonce' ),
                    'generateDescription' => wp_create_nonce( 'sitestaffr_generate_business_description' ),
                    'identityJob'         => wp_create_nonce( 'sitestaffr_identity_job' ),
                ),
                'i18n'           => array(
                    'copied'                 => __( 'Copied!', 'sitestaffr' ),
                    'copyFailed'             => __( 'Failed to copy phone number. Please copy manually.', 'sitestaffr' ),
                    'businessNameRequired'   => __( 'Business name is required.', 'sitestaffr' ),
                    'saving'                 => __( 'Saving...', 'sitestaffr' ),
                    'saved'                  => __( 'Saved!', 'sitestaffr' ),
                    'settingsSaved'          => __( 'Settings saved.', 'sitestaffr' ),
                    'sendingTest'            => __( 'Sending...', 'sitestaffr' ),
                    'testEmailSent'          => __( 'Test email sent.', 'sitestaffr' ),
                    'emailChange'            => __( 'Change', 'sitestaffr' ),
                    'emailUseDefault'        => __( 'Use the default', 'sitestaffr' ),
                    'emailNoAddress'         => __( 'No address set', 'sitestaffr' ),
                    /* translators: %d: number of additional copied recipients. */
                    'emailPlusMore'          => __( '+%d more', 'sitestaffr' ),
                    'error'                  => __( 'Error', 'sitestaffr' ),
                    'saveFailed'             => __( 'Save failed.', 'sitestaffr' ),
                    'networkError'           => __( 'Network error. Please try again.', 'sitestaffr' ),
                    'stop'                   => __( 'Stop', 'sitestaffr' ),
                    'preview'                => __( 'Preview', 'sitestaffr' ),
                    'tonePreviewUnavailable' => __( 'Tone preview audio is not available yet for this option.', 'sitestaffr' ),
                    'sending'                => __( 'Sending...', 'sitestaffr' ),
                    'testEmailError'         => __( 'Error sending test email.', 'sitestaffr' ),
                    'connectionError'        => __( 'Connection error. Please try again.', 'sitestaffr' ),
                    'testingConnection'      => __( 'Testing…', 'sitestaffr' ),
                    'agencyRemoveTitle'      => __( 'Remove agency access?', 'sitestaffr' ),
                    'agencyRemoveConfirm'    => __( 'Remove access', 'sitestaffr' ),
                    'agencyCancel'           => __( 'Cancel', 'sitestaffr' ),
                    'appResetTitle'          => __( 'Reset the app link?', 'sitestaffr' ),
                    'appResetMessage'        => __( 'Every app link already sent stops working, including the conversation links in old lead emails, and every phone has to confirm a code again. Blog Agent review links keep working. The new link is emailed to you.', 'sitestaffr' ),
                    'appResetConfirm'        => __( 'Reset link', 'sitestaffr' ),
                    /* translators: %s: the email address the new App link went to. */
                    'appResetEmailed'        => __( 'We emailed the new link to %s. Every phone needs a code again.', 'sitestaffr' ),
                    /* translators: %s: the email address WordPress could not send the new App link to. */
                    'appResetNotEmailed'     => __( 'We couldn\'t email it to %s. Open the app from here and bookmark it. Every phone needs a code again.', 'sitestaffr' ),
                    'appAnd'                 => __( ' and ', 'sitestaffr' ),
                    'appDevicesTitle'        => __( 'Remove every phone and computer?', 'sitestaffr' ),
                    'appDevicesMessage'      => __( 'Every phone and computer that opens the app is locked until someone on Who can sign in unlocks it with a code. The app link stays the same.', 'sitestaffr' ),
                    'appDevicesConfirm'      => __( 'Remove all', 'sitestaffr' ),
                    'invalidEmail'           => __( 'Please enter a valid email address.', 'sitestaffr' ),
                    'invalidCcEmails'        => __( 'Please enter valid CC email addresses, separated by commas.', 'sitestaffr' ),
                    'tooManyCcEmails'        => __( 'You can add up to 5 CC email addresses.', 'sitestaffr' ),
                    'errorSavingSettings'    => __( 'Error saving settings.', 'sitestaffr' ),
                    'brandPrimary'           => __( 'Primary', 'sitestaffr' ),
                    'brandChooseLogo'        => __( 'Choose a logo', 'sitestaffr' ),
                    'brandUseLogo'           => __( 'Use this logo', 'sitestaffr' ),
                    'brandReplace'           => __( 'Replace', 'sitestaffr' ),
                    'brandChooseIcon'        => __( 'Choose an icon', 'sitestaffr' ),
                    'brandUseIcon'           => __( 'Use this icon', 'sitestaffr' ),
                    // dailyLimitReached / scanningWebsite / descriptionGenerated went
                    // with the second control they belonged to. The one update this
                    // screen has speaks through the knowledge* strings below.
                    'generationFailed'       => __( 'Generation failed.', 'sitestaffr' ),
                    'knowledgeStarting'      => __( 'Looking for pages that changed...', 'sitestaffr' ),
                    /* translators: %1: current page number, %2: total pages. */
                    'knowledgeReading'       => __( 'Reading page %1 of %2...', 'sitestaffr' ),
                    'knowledgeWritingProfile' => __( 'Updating your profile from what it read...', 'sitestaffr' ),
                    'knowledgeUpdated'       => __( 'Your agent is up to date.', 'sitestaffr' ),
                    'knowledgeStillRunning'  => __( 'Still reading your pages in the background — you can leave this page.', 'sitestaffr' ),
                    'knowledgeUpToDate'      => __( 'Nothing has changed — your agent is already up to date.', 'sitestaffr' ),
                ),
            ) );

            // Enqueue AI Voice Selector script
            wp_enqueue_script(
                $this->plugin_name . '-settings-voice',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-settings-voice.js',
                array( 'jquery', 'sitestaffr-save-ux' ),
                self::asset_version( 'admin/js/sitestaffr-settings-voice.js' ),
                true
            );

            // Pass plugin URL for audio file paths.
            wp_add_inline_script(
                $this->plugin_name . '-settings-voice',
                'var sitestaffrPluginUrl = ' . wp_json_encode( SITESTAFFR_PLUGIN_URL ) . ';',
                'before'
            );

            $voice_plan_key     = $this->get_current_plan_key();
            $voice_allowed_list = self::get_voices_for_plan( $voice_plan_key );

            wp_localize_script(
                $this->plugin_name . '-settings-voice',
                'sitestaffrSettingsVoice',
                array(
                    'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
                    'nonce'         => wp_create_nonce( 'sitestaffr_admin_nonce' ),
                    'version'       => SITESTAFFR_VERSION,
                    'allowedVoices' => $voice_allowed_list,
                )
            );

            // Voice data for JS (filtered to allowed voices only).
            $voice_data_for_js = self::get_voice_metadata();
            $voice_data_for_js = array_intersect_key( $voice_data_for_js, array_flip( $voice_allowed_list ) );
            wp_add_inline_script(
                $this->plugin_name . '-settings-voice',
                'var sitestaffrVoiceData = ' . wp_json_encode( $voice_data_for_js ) . ';',
                'before'
            );

            // Realtime toggle handler.
            $realtime_on  = __( 'Realtime Voice (Fast & Natural)', 'sitestaffr' );
            $realtime_off = __( 'Text-Based (Traditional)', 'sitestaffr' );
            wp_add_inline_script(
                $this->plugin_name . '-settings-voice',
                'jQuery(document).ready(function($) {
                    $("#sitestaffr_use_realtime").on("change", function() {
                        var statusText = $(this).is(":checked") ? ' . wp_json_encode( $realtime_on ) . ' : ' . wp_json_encode( $realtime_off ) . ';
                        $("#current-mode-status").text(statusText);
                    });
                });'
            );
        }

        // Usage page scripts (AJAX channel filters).
        if ( $hook === 'sitestaffr_page_sitestaffr-usage' ||
             ( $screen && $screen->id === 'sitestaffr_page_sitestaffr-usage' ) ||
             'sitestaffr-usage' === $request_page_slug ) {
            $this->enqueue_modal_component();
            wp_enqueue_script(
                $this->plugin_name . '-usage-dashboard',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-usage-dashboard.js',
                array( 'jquery', $this->plugin_name . '-modal' ),
                self::asset_version( 'admin/js/sitestaffr-usage-dashboard.js' ),
                true
            );

            wp_localize_script(
                $this->plugin_name . '-usage-dashboard',
                'sitestaffrUsageDashboard',
                array(
                    'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
                    'upgradeNonce' => wp_create_nonce( 'sitestaffr_billing_upgrade' ),
                    'cycleOffset'  => $request_cycle_offset,
                    'pageUrl'      => admin_url( 'admin.php?page=sitestaffr-usage' ),
                )
            );
        }

        // Dashboard page scripts (plan alert dismiss, coverage nudge dismiss, review ask).
        if ( $hook === 'toplevel_page_sitestaffr' ||
             ( $screen && $screen->id === 'toplevel_page_sitestaffr' ) ||
             'sitestaffr' === $request_page_slug ) {
            // Only load on the dashboard (no call_id = not call detail view).
            if ( 0 === $request_call_id ) {
                $this->enqueue_modal_component();
                wp_enqueue_script(
                    $this->plugin_name . '-dashboard',
                    SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-dashboard.js',
                    array( 'jquery', $this->plugin_name . '-modal' ),
                    self::asset_version( 'admin/js/sitestaffr-dashboard.js' ),
                    true
                );
                wp_localize_script( $this->plugin_name . '-dashboard', 'sitestaffrDashboardData', array(
                    'nonces' => array(
                        'ajax' => wp_create_nonce( 'sitestaffr_ajax_nonce' ),
                    ),
                ) );
            }
        }

        // Conversations list controls (row click, date range, Trash select-all). The list is served
        // under both page slugs; the conversation page (call_id) has its own scripts below.
        if ( 0 === $request_call_id && in_array( $request_page_slug, array( 'sitestaffr', 'sitestaffr-view-calls' ), true ) ) {
            wp_enqueue_script(
                $this->plugin_name . '-calls-list-controls',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-calls-list-controls.js',
                array(),
                self::asset_version( 'admin/js/sitestaffr-calls-list-controls.js' ),
                true
            );
            wp_localize_script( $this->plugin_name . '-calls-list-controls', 'sitestaffrCallsListData', array(
                'i18n' => array(
                    'selectAll' => __( 'Select all', 'sitestaffr' ),
                ),
            ) );
        }

        // My AI Agent page scripts.
        if ( false !== strpos( $hook, 'sitestaffr-my-agent' ) ||
             'sitestaffr-my-agent' === $request_page_slug ) {
            // Knowledge tab JS.
            wp_enqueue_script(
                $this->plugin_name . '-admin-knowledge',
                SITESTAFFR_PLUGIN_URL . 'admin/js/admin-knowledge.js',
                array( 'jquery', $this->plugin_name . '-modal' ),
                self::asset_version( 'admin/js/admin-knowledge.js' ),
                true
            );
            wp_localize_script( $this->plugin_name . '-admin-knowledge', 'sitestaffr_knowledge', array(
                'ajax_url'            => admin_url( 'admin-ajax.php' ),
                'nonce'               => wp_create_nonce( 'sitestaffr_ajax_nonce' ),
                'manual_nonce'        => wp_create_nonce( 'sitestaffr_knowledge_admin' ),
                'knowledge_mode_nonce' => wp_create_nonce( 'sitestaffr_save_knowledge_mode' ),
                'rest_url'            => esc_url_raw( rest_url( 'sitestaffr/v1/' ) ),
                'rest_nonce'          => wp_create_nonce( 'wp_rest' ),
                'version'             => SITESTAFFR_VERSION,
            ) );
            wp_enqueue_script(
                $this->plugin_name . '-admin-knowledge-mode',
                SITESTAFFR_PLUGIN_URL . 'admin/js/admin-knowledge-mode.js',
                array( $this->plugin_name . '-admin-knowledge' ),
                self::asset_version( 'admin/js/admin-knowledge-mode.js' ),
                true
            );

            // Voice selector JS (from settings page).
            wp_enqueue_script(
                $this->plugin_name . '-settings-voice',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-settings-voice.js',
                array( 'jquery', 'sitestaffr-save-ux' ),
                self::asset_version( 'admin/js/sitestaffr-settings-voice.js' ),
                true
            );

            wp_add_inline_script(
                $this->plugin_name . '-settings-voice',
                'var sitestaffrPluginUrl = ' . wp_json_encode( SITESTAFFR_PLUGIN_URL ) . ';',
                'before'
            );

            $voice_plan_key     = $this->get_current_plan_key();
            $voice_allowed_list = self::get_voices_for_plan( $voice_plan_key );

            wp_localize_script(
                $this->plugin_name . '-settings-voice',
                'sitestaffrSettingsVoice',
                array(
                    'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
                    'nonce'         => wp_create_nonce( 'sitestaffr_admin_nonce' ),
                    'version'       => SITESTAFFR_VERSION,
                    'allowedVoices' => $voice_allowed_list,
                )
            );

            $voice_data_for_js = self::get_voice_metadata();
            $voice_data_for_js = array_intersect_key( $voice_data_for_js, array_flip( $voice_allowed_list ) );
            wp_add_inline_script(
                $this->plugin_name . '-settings-voice',
                'var sitestaffrVoiceData = ' . wp_json_encode( $voice_data_for_js ) . ';',
                'before'
            );

            // My AI Agent page JS (toggles, voice save; tabs = shared component).
            self::enqueue_custom_instructions_component();
            wp_enqueue_script(
                $this->plugin_name . '-admin-my-agent',
                SITESTAFFR_PLUGIN_URL . 'admin/js/admin-my-agent.js',
                array( 'jquery', $this->plugin_name . '-modal', 'sitestaffr-save-ux', 'sitestaffr-tabs', 'sitestaffr-custom-instructions' ),
                self::asset_version( 'admin/js/admin-my-agent.js' ),
                true
            );
            wp_localize_script( $this->plugin_name . '-admin-my-agent', 'sitestaffrAgentData', array(
                'nonces' => array(
                    'agent' => wp_create_nonce( 'sitestaffr_agent_nonce' ),
                ),
                'i18n' => array(
                    'saveFailed'          => __( 'Save failed.', 'sitestaffr' ),
                    'confirmDelete'       => __( 'Delete this instruction?', 'sitestaffr' ),
                    'instructionEmpty'    => __( 'Instruction cannot be empty.', 'sitestaffr' ),
                    /* translators: %d: characters allowed per instruction */
                    'instructionTooLong'  => sprintf( __( 'Instruction exceeds %d characters.', 'sitestaffr' ), self::CUSTOM_INSTRUCTION_MAX_LENGTH ),
                    'limitReached'        => __( 'You have reached the maximum number of custom instructions for your plan.', 'sitestaffr' ),
                    'planIncludes'        => self::custom_instructions_plan_includes( self::current_custom_instructions_limit() ),
                ),
                'customInstructions' => array(
                    'limit'     => self::current_custom_instructions_limit(),
                    'maxLength' => self::CUSTOM_INSTRUCTION_MAX_LENGTH,
                ),
            ) );
            // Blog Agent JS (GA — always loaded on the My AI Agent page).
            // The blog draft "Email Review Link" picker uses the BLOG recipient list.
            $this->enqueue_email_modal_assets( $this->get_blog_recipients() );
            // Blog Agent featured-image settings need the media modal (logo
            // picker) and the color picker (brand-color swatches).
            wp_enqueue_media();
            wp_enqueue_style( 'wp-color-picker' );
            wp_enqueue_script(
                'sitestaffr-blog-topic-filter',
                SITESTAFFR_PLUGIN_URL . 'admin/js/blog-topic-filter.js',
                array(),
                self::asset_version( 'admin/js/blog-topic-filter.js' ),
                true
            );
            wp_enqueue_script(
                $this->plugin_name . '-admin-blog-agent',
                SITESTAFFR_PLUGIN_URL . 'admin/js/admin-blog-agent.js',
                array( 'jquery', $this->plugin_name . '-modal', 'sitestaffr-tabs', 'sitestaffr-save-ux', 'wp-color-picker', 'sitestaffr-blog-topic-filter' ),
                self::asset_version( 'admin/js/admin-blog-agent.js' ),
                true
            );
            $blog_settings = SiteStaffr_Blog_Manager::get_settings();
                wp_localize_script( $this->plugin_name . '-admin-blog-agent', 'sitestaffrBlogData', array(
                    // Image colors: the brand's (Settings → Brand) and the blog's own, so
                    // switching between them needs no round trip and loses neither list.
                    'brandColors'  => SiteStaffr_Brand::colors(),
                    'customColors' => array_values( (array) $blog_settings['image_brand_colors'] ),
                    'nonces' => array(
                        'blog' => wp_create_nonce( 'sitestaffr_blog_nonce' ),
                        // Blog Agent → Profile runs the same identity job Settings does,
                        // scoped to the Detailed Profile.
                        'identityJob' => wp_create_nonce( 'sitestaffr_identity_job' ),
                    ),
                    'i18n' => array(
                        'saving'         => __( 'Saving...', 'sitestaffr' ),
                        'saved'          => __( 'Saved!', 'sitestaffr' ),
                        'saveFailed'     => __( 'Save failed.', 'sitestaffr' ),
                        // Blog Agent → Profile "Update from my website".
                        'profileReading'   => __( 'Reading your website...', 'sitestaffr' ),
                        'profileWriting'   => __( 'Writing your profile...', 'sitestaffr' ),
                        'profileUpdated'   => __( 'Profile updated from your website.', 'sitestaffr' ),
                        'profileUpToDate'  => __( 'Nothing has changed since the last update.', 'sitestaffr' ),
                        'profileFailed'    => __( 'Could not update the profile.', 'sitestaffr' ),
                        'submitting'     => __( 'Submitting...', 'sitestaffr' ),
                        'starting'       => __( 'Starting generation...', 'sitestaffr' ),
                        'generating'     => __( 'Generating...', 'sitestaffr' ),
                        'complete'       => __( 'Complete!', 'sitestaffr' ),
                        'generateFailed' => __( 'Generation failed.', 'sitestaffr' ),
                        'topicRequired'  => __( 'Please enter a topic.', 'sitestaffr' ),
                        'confirmDelete'  => __( 'Remove this entry? Its WordPress post will be moved to the Trash (recoverable for 30 days).', 'sitestaffr' ),
                        'deleteFailed'   => __( 'Delete failed.', 'sitestaffr' ),
                        'noDrafts'       => __( 'No posts generated yet. Use the New Post tab to create your first blog post.', 'sitestaffr' ),
                        'noDraftsAutopilot' => __( 'No posts yet — your next Autopilot post will appear here after it generates.', 'sitestaffr' ),
                        'postReady'      => __( '"{title}" is ready ({words} words).', 'sitestaffr' ),
                        'editDraft'       => __( 'Edit Draft', 'sitestaffr' ),
                        'deleteDraft'     => __( 'Delete', 'sitestaffr' ),
                        'publish'         => __( 'Publish', 'sitestaffr' ),
                        'emailReviewLink' => __( 'Email Review Link', 'sitestaffr' ),
                        'publishing'     => __( 'Publishing...', 'sitestaffr' ),
                        'published'      => __( 'Published!', 'sitestaffr' ),
                        'publishFailed'  => __( 'Publish failed.', 'sitestaffr' ),
                        'status'         => __( 'Status', 'sitestaffr' ),
                        'topic'          => __( 'Topic', 'sitestaffr' ),
                        'keyword'        => __( 'Keyword', 'sitestaffr' ),
                        'created'        => __( 'Created', 'sitestaffr' ),
                        'actions'        => __( 'Actions', 'sitestaffr' ),
                        'ready'          => __( 'Ready', 'sitestaffr' ),
                        'readyForReview' => __( 'Ready for review', 'sitestaffr' ),
                        'publishedStatus'  => __( 'Published', 'sitestaffr' ),
                        'failed'           => __( 'Failed', 'sitestaffr' ),
                        'viewLive'         => __( 'View live', 'sitestaffr' ),
                        'retry'            => __( 'Retry', 'sitestaffr' ),
                        'failReasonDefault' => __( 'Generation didn\'t finish — it timed out or the service was interrupted. Retry to try again.', 'sitestaffr' ),
                        'upcoming'         => __( 'Upcoming Topics', 'sitestaffr' ),
                        'generatedPosts'   => __( 'Generated Posts', 'sitestaffr' ),
                        'publishes'        => __( 'Publishes (ET)', 'sitestaffr' ),
                        'skip'             => __( 'Skip', 'sitestaffr' ),
                        'skipping'         => __( 'Skipping...', 'sitestaffr' ),
                        'edit'             => __( 'Edit', 'sitestaffr' ),
                        'save'             => __( 'Save', 'sitestaffr' ),
                        'cancel'           => __( 'Cancel', 'sitestaffr' ),
                        'editTopicTitle'   => __( 'Topic title', 'sitestaffr' ),
                        'editTopicKeyword' => __( 'Target keyword', 'sitestaffr' ),
                        'editRequired'     => __( 'Enter both a title and a keyword.', 'sitestaffr' ),
                        'updateFailed'     => __( 'Could not save changes. Please try again.', 'sitestaffr' ),
                        'confirmSkipTopic' => __( 'Skip this topic? A fresh replacement will be suggested.', 'sitestaffr' ),
                        'suggesting'       => __( 'Thinking of a topic...', 'sitestaffr' ),
                        'suggestFailed'    => __( 'Could not suggest a topic. Please try again.', 'sitestaffr' ),
                        'generateNow'      => __( 'Generate', 'sitestaffr' ),
                        'confirmGenerateTopic' => __( 'Generate a post from this topic now? This uses 1 of your monthly post credits.', 'sitestaffr' ),
                        'upcomingTooltip'  => __( 'AI-suggested topics waiting to be written. Generate one now, skip it for a fresh replacement, or let Autopilot work through the list on schedule.', 'sitestaffr' ),
                        'imageGenFailed'   => __( 'Post saved. Featured image generation failed — add one manually in the editor.', 'sitestaffr' ),
                        'removeColor'      => __( 'Remove color', 'sitestaffr' ),
                        'dominantColor'    => __( 'Dominant', 'sitestaffr' ),
                        'replace'          => __( 'Replace', 'sitestaffr' ),
                        'chooseLogo'       => __( 'Choose a logo', 'sitestaffr' ),
                        'useThisLogo'      => __( 'Use this logo', 'sitestaffr' ),
                        'forLabel'         => __( 'For:', 'sitestaffr' ),
                        'fromGoogle'       => __( 'From Google searches', 'sitestaffr' ),
                        'googleSearchTitle' => __( 'Built on the Google search:', 'sitestaffr' ),
                        'allTopics'        => __( 'All topics', 'sitestaffr' ),
                        'general'          => __( 'General', 'sitestaffr' ),
                        /* translators: %d: number of planned topics */
                        'showAllIdeas'     => __( 'Show all ideas (%d)', 'sitestaffr' ),
                        'showFewer'        => __( 'Show fewer', 'sitestaffr' ),
                        'writeNext'        => __( 'Write next', 'sitestaffr' ),
                        'writeNextFailed'  => __( 'Could not move that topic. Please try again.', 'sitestaffr' ),
                    ),
                    'settings' => array(
                        'image_generation'  => ! empty( $blog_settings['image_generation'] ),
                        'autopilot_enabled' => ! empty( $blog_settings['autopilot_enabled'] ),
                    ),
                ) );

            // AI Visibility Tracker JS (Task 16/B6). Nonce action string
            // MUST be 'sitestaffr_visibility' — it is what
            // check_ajax_referer( 'sitestaffr_visibility', 'nonce' ) in
            // trait-sitestaffr-admin-visibility-ajax.php verifies against.
            wp_enqueue_script(
                $this->plugin_name . '-admin-visibility',
                SITESTAFFR_PLUGIN_URL . 'admin/js/admin-visibility.js',
                array( 'jquery', $this->plugin_name . '-modal', 'sitestaffr-save-ux' ),
                self::asset_version( 'admin/js/admin-visibility.js' ),
                true
            );
            wp_localize_script( $this->plugin_name . '-admin-visibility', 'sitestaffrVisibilityData', array(
                'ajaxurl'   => admin_url( 'admin-ajax.php' ),
                'nonce'     => wp_create_nonce( 'sitestaffr_visibility' ),
                'platforms' => array(
                    'perplexity' => __( 'Perplexity', 'sitestaffr' ),
                    'chatgpt'    => __( 'ChatGPT', 'sitestaffr' ),
                    'gemini'     => __( 'Gemini', 'sitestaffr' ),
                ),
                'i18n' => array(
                    'checking'           => __( 'Checking...', 'sitestaffr' ),
                    'checkFailed'        => __( 'Visibility check failed. Please try again.', 'sitestaffr' ),
                    'unavailable'        => __( 'Unavailable', 'sitestaffr' ),
                    'byPrompt'           => __( 'By prompt', 'sitestaffr' ),
                    'prompt'             => __( 'Prompt', 'sitestaffr' ),
                    'result'             => __( 'Result', 'sitestaffr' ),
                    'whosBeatingYou'     => __( "Who's beating you", 'sitestaffr' ),
                    'citedLabel'         => __( 'cited', 'sitestaffr' ),
                    'onLabel'            => __( 'on', 'sitestaffr' ),
                    'notCitedLabel'      => __( 'not cited', 'sitestaffr' ),
                    'aiAnswersCiteYou'   => __( 'AI answers cite you', 'sitestaffr' ),
                    /* translators: %s: date of the last visibility check. */
                    'checked'            => __( 'Checked %s', 'sitestaffr' ),
                    /* translators: %1$d: prompts cited, %2$d: prompts missed. */
                    'citedMissed'        => __( '%1$d cited · %2$d missed', 'sitestaffr' ),
                    'refresh'            => __( 'Refresh', 'sitestaffr' ),
                    'emailReport'        => __( 'Email report', 'sitestaffr' ),
                    'unavailableTitle'   => __( 'Unavailable for this check', 'sitestaffr' ),
                    'up'                 => __( 'Up', 'sitestaffr' ),
                    'down'               => __( 'Down', 'sitestaffr' ),
                    'noChange'           => __( 'No change', 'sitestaffr' ),
                    'citedOnMissedOne'   => __( 'cited on 1 missed question', 'sitestaffr' ),
                    'citedOnMissedOther' => __( 'cited on %d missed questions', 'sitestaffr' ),
                    'remainingOne'       => __( '%d on-demand check left this month', 'sitestaffr' ),
                    'remainingOther'     => __( '%d on-demand checks left this month', 'sitestaffr' ),
                    'sendingReport'      => __( 'Sending...', 'sitestaffr' ),
                    'reportSent'         => __( 'Sent to your inbox.', 'sitestaffr' ),
                    'reportFailed'       => __( 'Could not send the report. Please try again.', 'sitestaffr' ),
                    'promptTextLabel'    => __( 'Prompt text', 'sitestaffr' ),
                    'promptTypeLabel'    => __( 'Prompt type', 'sitestaffr' ),
                    'brandedLabel'       => __( 'Branded', 'sitestaffr' ),
                    'unbrandedLabel'     => __( 'Local/Unbranded', 'sitestaffr' ),
                    'deletePrompt'       => __( 'Delete prompt', 'sitestaffr' ),
                    'maxPrompts'         => __( 'You can track up to 10 prompts.', 'sitestaffr' ),
                    'saving'             => __( 'Saving...', 'sitestaffr' ),
                    'saved'              => __( 'Saved!', 'sitestaffr' ),
                    'saveFailed'         => __( 'Save failed. Please try again.', 'sitestaffr' ),
                    'add'                => __( 'Add', 'sitestaffr' ),
                    'suggesting'         => __( 'Finding suggestions…', 'sitestaffr' ),
                    'noSuggestions'      => __( 'No new suggestions right now.', 'sitestaffr' ),
                    'suggestFailed'      => __( "Couldn't get suggestions. Please try again.", 'sitestaffr' ),
                    'unsavedPrompts'     => __( 'Save prompts to keep your changes.', 'sitestaffr' ),
                ),
            ) );
        }

        // Buy More Minutes modal assets on all SiteStaffr admin pages except setup wizard.
        $page_slug = $request_page_slug;
        $screen_id = ( $screen && isset( $screen->id ) ) ? (string) $screen->id : '';
        $is_sitestaffr_admin_page = (
            false !== strpos( (string) $hook, 'sitestaffr' ) ||
            false !== strpos( $screen_id, 'sitestaffr' ) ||
            0 === strpos( $page_slug, 'sitestaffr' )
        );
        $is_setup_wizard_page = (
            $this->is_setup_wizard_hook( $hook ) ||
            false !== strpos( $screen_id, '_page_sitestaffr-setup' ) ||
            $page_slug === 'sitestaffr-setup'
        );
        if ( $is_sitestaffr_admin_page && ! $is_setup_wizard_page ) {
            $this->enqueue_modal_component();
            wp_enqueue_script(
                $this->plugin_name . '-buy-modal',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-buy-modal.js',
                array( 'jquery', $this->plugin_name . '-modal' ),
                self::asset_version( 'admin/js/sitestaffr-buy-modal.js' ),
                true
            );
        }

        // Every color picker on a SiteStaffr screen shows the brand colors as one-click
        // swatches (Mario, #315). Not iris's `palettes` option, which sizes each swatch to
        // fill the picker's width: one brand color became a ~180px block. One script for every screen with a picker, so a picker
        // added later gets them without remembering to. Not on Settings, where the only
        // pickers ARE the brand colors being edited.
        $is_brand_editor = false !== strpos( $screen_id, 'sitestaffr-settings' ) || 'sitestaffr-settings' === $page_slug;
        if ( $is_sitestaffr_admin_page && ! $is_brand_editor && wp_script_is( 'wp-color-picker', 'enqueued' ) ) {
            wp_enqueue_script(
                $this->plugin_name . '-brand-swatches',
                SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-brand-swatches.js',
                array( 'jquery', 'wp-color-picker' ),
                self::asset_version( 'admin/js/sitestaffr-brand-swatches.js' ),
                true
            );
            wp_localize_script(
                $this->plugin_name . '-brand-swatches',
                'sitestaffrBrandSwatches',
                array(
                    'colors' => SiteStaffr_Brand::colors(),
                    'label'  => __( 'Brand', 'sitestaffr' ),
                    /* translators: %s: a hex color, e.g. #1fb6cc */
                    'apply'  => __( 'Use brand color %s', 'sitestaffr' ),
                )
            );
            wp_add_inline_style(
                'wp-color-picker',
                '.sitestaffr-brand-swatches{display:flex;flex-wrap:wrap;align-items:center;gap:6px;box-sizing:border-box;padding:8px 10px;background:#fff;border:1px solid #dcdcde;border-top:0}'
                . '.wp-picker-container:not(.wp-picker-active) .sitestaffr-brand-swatches{display:none}'
                . '.sitestaffr-brand-swatches-label{font-size:12px;color:#50575e;margin-right:2px}'
                . '.sitestaffr-brand-swatches-pick{width:22px;height:22px;padding:0;border:1px solid rgba(0,0,0,.2);border-radius:50%;cursor:pointer;box-shadow:inset 0 0 0 2px #fff}'
                . '.sitestaffr-brand-swatches-pick:hover,.sitestaffr-brand-swatches-pick:focus-visible{outline:2px solid #2271b1;outline-offset:1px}'
            );
        }


    }

    /**
     * Register the shared save-UX helpers (inline status + dirty-state guard,
     * admin/js/sitestaffr-save-ux.js). Called once at the top of
     * enqueue_scripts(); the script only ships on pages where an enqueued
     * script lists 'sitestaffr-save-ux' as a dependency.
     *
     * @since 1.33.8
     */
    public static function register_save_ux() {
        if ( wp_script_is( 'sitestaffr-save-ux', 'registered' ) ) {
            return;
        }
        wp_register_script(
            'sitestaffr-save-ux',
            SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-save-ux.js',
            array(),
            self::asset_version( 'admin/js/sitestaffr-save-ux.js' ),
            true
        );
        wp_localize_script( 'sitestaffr-save-ux', 'sitestaffrSaveUxL10n', array(
            'saving' => __( 'Saving…', 'sitestaffr' ),
            'saved'  => __( 'Saved.', 'sitestaffr' ),
            'error'  => __( 'Save failed.', 'sitestaffr' ),
        ) );
    }

    /**
     * Register the shared tabs behavior (admin/js/sitestaffr-tabs.js). Called
     * once at the top of enqueue_scripts(); the script auto-initializes every
     * `.sitestaffr-agent-tabs` tablist and only ships on pages where an
     * enqueued script lists 'sitestaffr-tabs' as a dependency.
     *
     * @since 1.33.9
     */
    public static function register_tabs() {
        if ( wp_script_is( 'sitestaffr-tabs', 'registered' ) ) {
            return;
        }
        wp_register_script(
            'sitestaffr-tabs',
            SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-tabs.js',
            array(),
            self::asset_version( 'admin/js/sitestaffr-tabs.js' ),
            true
        );
    }

    /**
     * Enqueue the Mark followed up / Undo control, used on the conversation page.
     * Safe to call more than once.
     */
    private function enqueue_followed_up_control() {
        $handle = $this->plugin_name . '-call-detail-followed-up';
        if ( wp_script_is( $handle, 'enqueued' ) ) {
            return;
        }
        self::enqueue_modal_component();
        wp_enqueue_script(
            $handle,
            SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-call-detail-followed-up.js',
            array( 'jquery', $this->plugin_name . '-modal' ),
            self::asset_version( 'admin/js/sitestaffr-call-detail-followed-up.js' ),
            true
        );
        wp_localize_script( $handle, 'sitestaffrFollowedUpData', array(
            'nonce' => wp_create_nonce( 'sitestaffr_ajax_nonce' ),
            'i18n'  => array(
                'mark'  => __( 'Mark followed up', 'sitestaffr' ),
                'done'  => __( 'Followed up · Undo', 'sitestaffr' ),
                'error' => __( 'We could not save that. Please refresh the page and try again.', 'sitestaffr' ),
            ),
        ) );
    }

    /**
     * The "Set your time zone" notice's script (#696), only while the site has no time zone: the
     * notice itself (admin/views/partials/timezone-notice.php) renders nothing otherwise.
     */
    private function enqueue_timezone_notice() {
        if ( ! class_exists( 'SiteStaffr_Business_Hours' ) || ! SiteStaffr_Business_Hours::timezone_unset() ) {
            return;
        }
        wp_enqueue_script(
            $this->plugin_name . '-timezone-notice',
            SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-timezone-notice.js',
            array(),
            self::asset_version( 'admin/js/sitestaffr-timezone-notice.js' ),
            true
        );
    }

    /**
     * Enqueue the shared modal component (admin/js/sitestaffr-modal.js) and its
     * localized default labels. Static so any context (e.g. the deactivator on
     * plugins.php) can single-register it; safe to call repeatedly — every
     * script that opens a dialog should list 'sitestaffr-modal' as a dependency.
     *
     * @since 1.33.6
     */
    public static function enqueue_modal_component() {
        // Guard on 'registered', NOT 'enqueued' — wp_script_is( x, 'enqueued' )
        // is also true when x is merely a dependency of a queued script, which
        // would skip registration here and make WP drop every dependent script.
        if ( wp_script_is( 'sitestaffr-modal', 'registered' ) ) {
            wp_enqueue_script( 'sitestaffr-modal' );
            return;
        }
        wp_enqueue_script(
            'sitestaffr-modal',
            SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-modal.js',
            array(),
            self::asset_version( 'admin/js/sitestaffr-modal.js' ),
            true
        );
        wp_localize_script( 'sitestaffr-modal', 'sitestaffrModalL10n', array(
            'confirm'    => __( 'Confirm', 'sitestaffr' ),
            'cancel'     => __( 'Cancel', 'sitestaffr' ),
            'ok'         => __( 'OK', 'sitestaffr' ),
            'areYouSure' => __( 'Are you sure?', 'sitestaffr' ),
            'notice'     => __( 'Notice', 'sitestaffr' ),
        ) );
    }

    /**
     * Enqueue the shared Custom Instructions editor.
     *
     * Used by My AI Agent (inline) and Widget & Button (in a dialog). Registered once, the same
     * way the modal component is, so the second caller does not re-register it and drop the
     * scripts that depend on it.
     *
     * @since 1.49.0
     * @return void
     */
    public static function enqueue_custom_instructions_component() {
        self::enqueue_modal_component();

        if ( wp_script_is( 'sitestaffr-custom-instructions', 'registered' ) ) {
            wp_enqueue_script( 'sitestaffr-custom-instructions' );
            wp_enqueue_style( 'sitestaffr-custom-instructions' );
            return;
        }

        // The list's own look travels with it, so a second host screen cannot drift from the first.
        wp_enqueue_style(
            'sitestaffr-custom-instructions',
            SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-custom-instructions.css',
            array(),
            self::asset_version( 'admin/css/sitestaffr-custom-instructions.css' )
        );

        wp_enqueue_script(
            'sitestaffr-custom-instructions',
            SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-custom-instructions.js',
            array( 'jquery', 'sitestaffr-modal', 'sitestaffr-save-ux' ),
            self::asset_version( 'admin/js/sitestaffr-custom-instructions.js' ),
            true
        );
    }

    /**
     * Dequeue WordPress scripts on setup wizard page (late priority).
     *
     * This runs at priority 999 to catch any scripts enqueued by other plugins
     * or themes after our main enqueue_scripts() runs. This prevents wp.data
     * undefined errors and ".register" errors on the setup wizard page.
     *
     * CRITICAL: wp-hooks, wp-dom-ready, wp-i18n, and wp-a11y MUST be removed
     * because they cause JavaScript errors when wp.data doesn't exist.
     *
     * @since    1.0.0
     * @param    string    $hook    The current admin page hook.
     */
    public function dequeue_block_editor_scripts_late( $hook ) {
        // Check using both hook parameter and screen ID for maximum reliability
        $screen = get_current_screen();
        $is_setup_wizard = $this->is_setup_wizard_hook( $hook );

        // Only run on setup wizard page
        if ( ! $is_setup_wizard ) {
            return;
        }

        // Comprehensive list of WordPress scripts - MUST match enqueue_scripts() list
        // This catches any scripts that were enqueued by other plugins/themes after our
        // main enqueue_scripts() hook ran.
        $scripts_to_remove = array(
            // PRIMARY CONFLICT SCRIPTS - These cause .register errors
            'wp-hooks',
            'wp-dom-ready',
            'wp-i18n',
            'wp-a11y',
            // Block editor scripts that depend on wp.data
            'wp-edit-post',
            'wp-editor',
            'wp-block-library',
            'wp-block-editor',
            'wp-blocks',
            'wp-edit-site',
            'wp-format-library',
            'wp-list-reusable-blocks',
            'wp-nux',
            'wp-plugins',
            'wp-edit-widgets',
            'wp-customize-widgets',
            'wp-widgets',
            'wp-data',
            'wp-redux-routine',
            'wp-core-data',
            'wp-block-directory',
            'wp-reusable-blocks',
            'wp-patterns',
            'wp-element',
            'wp-components',
        );

        foreach ( $scripts_to_remove as $script_handle ) {
            wp_dequeue_script( $script_handle );
        }
    }

    /**
     * Enqueue the shared "Email" recipient-picker modal (JS + CSS) and localize
     * the configured recipient set + nonce. Used by the call-detail Quick Actions
     * ("Email Conversation") and the Blog agent drafts ("Email Review Link").
     *
     * @since 1.28.0
     */
    private function enqueue_email_modal_assets( $recipients = null ) {
        if ( wp_script_is( $this->plugin_name . '-email-modal', 'enqueued' ) ) {
            return;
        }
        if ( null === $recipients ) {
            $recipients = $this->get_configured_recipients();
        }

        $this->enqueue_modal_component();
        wp_enqueue_style(
            $this->plugin_name . '-email-modal',
            SITESTAFFR_PLUGIN_URL . 'admin/css/sitestaffr-email-modal.css',
            array(),
            self::asset_version( 'admin/css/sitestaffr-email-modal.css' )
        );
        wp_enqueue_script(
            $this->plugin_name . '-email-modal',
            SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-email-modal.js',
            array( $this->plugin_name . '-modal' ),
            self::asset_version( 'admin/js/sitestaffr-email-modal.js' ),
            true
        );
        wp_localize_script( $this->plugin_name . '-email-modal', 'sitestaffrEmailModal', array(
            'ajaxurl'    => admin_url( 'admin-ajax.php' ),
            'nonce'      => wp_create_nonce( 'sitestaffr_admin_nonce' ),
            'recipients' => array_values( (array) $recipients ),
            'i18n'       => array(
                'conversationTitle' => __( 'Email conversation', 'sitestaffr' ),
                'reviewTitle'       => __( 'Email review link', 'sitestaffr' ),
                'choose'            => __( 'Choose who should receive this email.', 'sitestaffr' ),
                'noRecipients'      => __( 'No notification recipients are configured yet.', 'sitestaffr' ),
                'send'              => __( 'Send', 'sitestaffr' ),
                'cancel'            => __( 'Cancel', 'sitestaffr' ),
                'sending'           => __( 'Sending…', 'sitestaffr' ),
                'sent'              => __( 'Email sent.', 'sitestaffr' ),
                'error'             => __( 'Something went wrong.', 'sitestaffr' ),
                'pickOne'           => __( 'Choose at least one recipient.', 'sitestaffr' ),
            ),
        ) );
    }

    /**
     * Add admin menu items.
     *
     * @since    1.0.0
     */
    public function add_admin_menu() {
        // Get count of new calls for notification badge
        $new_calls_count = SiteStaffr_Call_Manager::get_new_calls_count();
        $notification_badge = $new_calls_count > 0 ? sprintf( ' <span class="awaiting-mod">%d</span>', $new_calls_count ) : '';

        $svg_path = plugin_dir_path( __DIR__ ) . 'assets/images/menu-icon.svg';
        $svg = file_exists( $svg_path ) ? file_get_contents( $svg_path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin asset
        $icon = $svg ? 'data:image/svg+xml;base64,' . base64_encode( $svg ) : 'dashicons-admin-generic';

        $dashboard_page = add_menu_page(
            __( 'SiteStaffr', 'sitestaffr' ),
            __( 'SiteStaffr', 'sitestaffr' ) . $notification_badge,
            'manage_options',
            'sitestaffr',
            array( $this, 'display_admin_page' ),
            $icon,
            30
        );

        // 1. Dashboard
        add_submenu_page(
            'sitestaffr',
            __( 'Dashboard', 'sitestaffr' ),
            __( 'Dashboard', 'sitestaffr' ),
            'manage_options',
            'sitestaffr',
            array( $this, 'display_admin_page' )
        );

        // 2. Conversations
        $calls_page = add_submenu_page(
            'sitestaffr',
            __( 'Conversations', 'sitestaffr' ),
            __( 'Conversations', 'sitestaffr' ) . $notification_badge,
            'manage_options',
            'sitestaffr-view-calls',
            array( $this, 'display_calls_page' )
        );

        // 3. My AI Agent (consolidates Knowledge + Voice/Behavior settings)
        add_submenu_page(
            'sitestaffr',
            __( 'My AI Agent', 'sitestaffr' ),
            __( 'My AI Agent', 'sitestaffr' ),
            'manage_options',
            'sitestaffr-my-agent',
            array( $this, 'display_my_agent_page' )
        );

        // 4. Usage & Billing
        add_submenu_page(
            'sitestaffr',
            __( 'Usage & Billing', 'sitestaffr' ),
            __( 'Usage & Billing', 'sitestaffr' ),
            'manage_options',
            'sitestaffr-usage',
            array( $this, 'display_usage_dashboard' )
        );

        // 5. Widget & Button
        add_submenu_page(
            'sitestaffr',
            __( 'Widget & Button', 'sitestaffr' ),
            __( 'Widget & Button', 'sitestaffr' ),
            'manage_options',
            'sitestaffr-widget-settings',
            array( $this, 'display_widget_settings_page' )
        );

        // Buttons are NOT their own page. They are edited in Widget & Button → Button, where the
        // preview, style presets and advanced fields already live — a second screen would be the
        // parallel model this feature exists to remove.

        // 6. Settings
        add_submenu_page(
            'sitestaffr',
            __( 'Settings', 'sitestaffr' ),
            __( 'Settings', 'sitestaffr' ),
            'manage_options',
            'sitestaffr-settings',
            array( $this, 'display_settings_page' )
        );

        // Diagnostics page (only when diagnostics files are present in the build).
        if ( file_exists( SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-diagnostics.php' ) ) {
            add_submenu_page(
                'sitestaffr',
                __( 'Diagnostics', 'sitestaffr' ),
                __( 'Diagnostics', 'sitestaffr' ),
                'manage_options',
                'sitestaffr-diagnostics',
                array( $this, 'display_diagnostics_page' )
            );
        }

        // Setup Wizard: hidden from nav menu, accessible via direct URL only.
        add_submenu_page(
            null,
            __( 'Setup Wizard', 'sitestaffr' ),
            __( 'Setup Wizard', 'sitestaffr' ),
            'manage_options',
            'sitestaffr-setup',
            array( $this, 'display_setup_wizard' )
        );

        // Hook to process call row/bulk actions before any output.
        add_action( 'load-' . $dashboard_page, array( $this, 'process_dashboard_actions' ) );
        add_action( 'load-' . $calls_page, array( $this, 'process_dashboard_actions' ) );
    }

    /**
     * Check if initial setup has been completed.
     *
     * @since    1.0.0
     * @return   bool    True if setup is complete, false otherwise.
     */
    public static function is_setup_complete() {
        // Check standalone setup completion option first (new method)
        $setup_completed = get_option( 'sitestaffr_setup_completed', false );
        if ( $setup_completed ) {
            return true;
        }

        // Fall back to settings array check (backwards compatibility).
        $settings = get_option( 'sitestaffr_settings', array() );

        // Check for the setup_complete flag.
        if ( isset( $settings['setup_complete'] ) && $settings['setup_complete'] ) {
            return true;
        }

        // Legacy installs may have a completion timestamp without the boolean flag.
        if ( ! empty( $settings['setup_completed_at'] ) ) {
            return true;
        }

        // Do not infer completion from partial fields (e.g., step 1 business info),
        // otherwise users can bypass required wizard steps.
        return false;
    }

    /**
     * Staging-only: reset description generation count via URL parameter.
     *
     * Visit wp-admin/?sitestaffr_reset_gen_count=1&_wpnonce=<nonce> on staging.sitestaffr.com
     * to reset the counter. Only works on the staging domain.
     */
    public function maybe_reset_staging_gen_count() {
        if ( wp_parse_url( home_url(), PHP_URL_HOST ) !== 'staging.sitestaffr.com' ) {
            return;
        }
        if ( ! isset( $_GET['sitestaffr_reset_gen_count'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        check_admin_referer( 'sitestaffr_reset_gen_count' );
        $settings = get_option( 'sitestaffr_settings', array() );
        $settings['description_gen_count'] = 0;
        update_option( 'sitestaffr_settings', $settings );
        wp_safe_redirect( admin_url( '?gen_count_reset=1' ) );
        exit;
    }

    /**
     * Redirect to setup wizard if setup not complete.
     *
     * This runs on admin_init to ensure all SiteStaffr pages are blocked
     * until the mandatory setup wizard is completed.
     *
     * @since    1.0.0
     */
    public function maybe_redirect_to_wizard() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
        $current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        // Only check on SiteStaffr admin pages
        if ( '' === $current_page || strpos( $current_page, 'sitestaffr' ) !== 0 ) {
            return;
        }

        // Don't redirect if already on setup wizard
        if ( 'sitestaffr-setup' === $current_page ) {
            return;
        }

        // Don't redirect if setup is complete
        if ( self::is_setup_complete() ) {
            return;
        }

        // MANDATORY SETUP: Redirect all SiteStaffr pages to setup wizard
        // No exceptions - all features are blocked until setup is complete
        wp_safe_redirect( admin_url( 'admin.php?page=sitestaffr-setup' ) );
        exit;
    }

    /**
     * Redirect to setup wizard on first plugin activation.
     *
     * Uses a transient set during activation to redirect the admin once,
     * then marks the redirect as done so it never fires again.
     *
     * @since 1.13.8
     */
    public function maybe_redirect_after_activation() {
        if ( ! get_transient( 'sitestaffr_activation_redirect' ) ) {
            return;
        }

        delete_transient( 'sitestaffr_activation_redirect' );
        update_option( 'sitestaffr_activation_redirect_done', true );

        // Don't redirect on bulk activations.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check for bulk activation flag.
        if ( isset( $_GET['activate-multi'] ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Don't redirect if setup is already complete.
        if ( self::is_setup_complete() ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=sitestaffr-setup' ) );
        exit;
    }

    /**
     * Filter the admin page title for conversation detail views.
     *
     * @since 1.13.8
     *
     * @param string $admin_title The page title with site name appended.
     * @param string $title       The original page title.
     * @return string Filtered admin title.
     */
    public function filter_admin_title( $admin_title, $title ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check for page title.
        $page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check for page title.
        $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

        if ( 'sitestaffr' === $page && 'view' === $action ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check for page title.
            $call_id = isset( $_GET['call_id'] ) ? absint( wp_unslash( $_GET['call_id'] ) ) : 0;
            if ( $call_id ) {
                return esc_html(
                    sprintf(
                        /* translators: %d: conversation ID number */
                        __( 'Conversation #%d', 'sitestaffr' ),
                        $call_id
                    )
                ) . ' &lsaquo; ' . esc_html__( 'SiteStaffr', 'sitestaffr' ) . ' &#8212; ' . esc_html( get_bloginfo( 'name' ) );
            }
        }

        return $admin_title;
    }

    /**
     * Show admin notice if setup is not complete.
     *
     * Displays a prominent notice on all admin pages (not just SiteStaffr pages)
     * to remind users to complete the setup wizard.
     *
     * @since    1.0.0
     */
    public function show_setup_incomplete_notice() {
        // Only show on admin pages
        if ( ! is_admin() ) {
            return;
        }

        // Don't show if setup is complete
        if ( self::is_setup_complete() ) {
            return;
        }

        // Don't show on the setup wizard page itself
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
        $current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'sitestaffr-setup' === $current_page ) {
            return;
        }

        // Show notice
        ?>
        <div class="notice notice-warning is-dismissible">
            <p>
                <strong><?php esc_html_e( 'SiteStaffr:', 'sitestaffr' ); ?></strong>
                <?php esc_html_e( 'Please complete the setup wizard to activate your AI voice agent.', 'sitestaffr' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-setup' ) ); ?>" class="button button-primary" style="margin-left: 10px;">
                    <?php esc_html_e( 'Complete Setup', 'sitestaffr' ); ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * Show admin notice when voice minutes are exhausted.
     *
     * Plan-aware messaging: "pro" users see add-on minutes CTA,
     * other plans see upgrade CTA.
     *
     * Closing it is remembered per user until minutes are available again. It used to
     * be `is-dismissible` with nothing behind the X, so it came back on every page.
     *
     * @since 1.13.8
     */
    public function show_minutes_exhausted_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( ! class_exists( 'SiteStaffr_Billing_State' ) || ! SiteStaffr_Billing_State::is_cutover_enabled() ) {
            return;
        }

        // SiteStaffr screens only (WordPress.org guideline 11): it was hooked on every admin page.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
        $request_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( 0 !== strpos( $request_page, 'sitestaffr' ) ) {
            return;
        }

        // Free has no voice to run out of: the Free notice in the page header explains the plan.
        if ( SiteStaffr_Billing_State::is_free_plan() ) {
            return;
        }

        // Usage & Billing has the header's own "Voice minutes used up" notice, which says when
        // voice comes back and where to add minutes. This one stacked above it said the same.
        if ( 'sitestaffr-usage' === $request_page ) {
            return;
        }

        // No setup step may sell (#762).
        if ( 'sitestaffr-setup' === $request_page ) {
            return;
        }

        $user_id = get_current_user_id();

        // voice_exhausted(), not the raw balance: a site exempt from usage limits keeps
        // voice at a zero balance, and the widget decides by the same call. Reading the
        // balance here told the sandbox's owner that visitors saw text-only chat while
        // they were still getting voice.
        if ( ! SiteStaffr_Billing_State::voice_exhausted() ) {
            // Minutes are back: forget the dismissal, so running out again is news.
            if ( get_user_meta( $user_id, self::VOICE_NOTICE_DISMISSED_META, true ) ) {
                delete_user_meta( $user_id, self::VOICE_NOTICE_DISMISSED_META );
            }
            return;
        }

        if ( get_user_meta( $user_id, self::VOICE_NOTICE_DISMISSED_META, true ) ) {
            return;
        }

        // Only show if the configured widget mode includes voice.
        $widget_settings = get_option( 'sitestaffr_widget_settings', array() );
        $widget_mode  = isset( $widget_settings['mode'] ) ? sanitize_key( $widget_settings['mode'] ) : 'both';
        $button_mode  = isset( $widget_settings['button_mode'] ) ? sanitize_key( $widget_settings['button_mode'] ) : 'both';
        if ( 'text' === $widget_mode && 'text' === $button_mode ) {
            return;
        }

        $cache    = SiteStaffr_Billing_State::get_cache();
        $plan_key = isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : 'starter';
        $usage_url = admin_url( 'admin.php?page=sitestaffr-usage' );

        if ( 'pro' === $plan_key ) {
            $cta_text = __( 'Purchase add-on minutes', 'sitestaffr' );
        } else {
            $cta_text = __( 'Upgrade your plan', 'sitestaffr' );
        }
        ?>
        <div id="sitestaffr-voice-exhausted-notice" class="notice notice-warning is-dismissible">
            <p>
                <strong><?php esc_html_e( 'SiteStaffr:', 'sitestaffr' ); ?></strong>
                <?php esc_html_e( 'Your voice minutes are used up, so visitors are seeing text-only chat.', 'sitestaffr' ); ?>
                <a href="<?php echo esc_url( $usage_url ); ?>" class="button button-primary" style="margin-left: 10px;">
                    <?php echo esc_html( $cta_text ); ?>
                </a>
            </p>
        </div>
        <?php
        // Core adds the X (.notice-dismiss) after load and only hides the notice; this
        // records the close. Enqueued here (after the head has printed), so it lands in the footer.
        wp_enqueue_script(
            $this->plugin_name . '-voice-notice',
            SITESTAFFR_PLUGIN_URL . 'admin/js/sitestaffr-voice-notice.js',
            array( 'jquery' ),
            self::asset_version( 'admin/js/sitestaffr-voice-notice.js' ),
            true
        );
        wp_localize_script( $this->plugin_name . '-voice-notice', 'sitestaffrVoiceNotice', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'sitestaffr_voice_notice_dismiss' ),
        ) );
    }

    /**
     * AJAX: remember that this user closed the "voice minutes used up" notice.
     * show_minutes_exhausted_notice() clears it once minutes are available again.
     *
     * @since 1.56.4
     * @return void
     */
    public function ajax_dismiss_voice_exhausted_notice() {
        check_ajax_referer( 'sitestaffr_voice_notice_dismiss', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
            return;
        }

        update_user_meta( get_current_user_id(), self::VOICE_NOTICE_DISMISSED_META, 1 );
        wp_send_json_success();
    }

    /**
     * Process dashboard actions before page load.
     *
     * Handles bulk actions and single row actions to prevent
     * "headers already sent" errors by processing before HTML output.
     *
     * @since    1.0.0
     */
    public function process_dashboard_actions() {
        // Process single row actions from GET requests (skip 'view' — handled by call detail page).
        if ( isset( $_GET['action'], $_GET['call_id'], $_GET['_wpnonce'] ) && 'view' !== $_GET['action'] ) {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitestaffr' ) );
            }

            $nonce   = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );
            $action  = sanitize_text_field( wp_unslash( $_GET['action'] ) );
            $call_id = absint( wp_unslash( $_GET['call_id'] ) );

            $nonce_map = array(
                'mark_all_read'           => 'sitestaffr_mark_all_read',
                'restore_single'          => 'sitestaffr_restore_' . $call_id,
                'permanent_delete_single' => 'sitestaffr_permanent_delete_' . $call_id,
                'empty_trash'             => 'sitestaffr_empty_trash',
                'unban_single'            => 'sitestaffr_unban',
                'sf_retry_single'         => 'sitestaffr_sf_retry_' . $call_id,
            );
            if ( ! isset( $nonce_map[ $action ] ) || ! wp_verify_nonce( $nonce, $nonce_map[ $action ] ) ) {
                wp_die( esc_html__( 'Security check failed.', 'sitestaffr' ) );
            }

            $redirect_url = remove_query_arg( array( 'action', 'call_id', '_wpnonce' ) );

            switch ( $action ) {
                case 'mark_all_read':
                    SiteStaffr_Call_Manager::mark_all_read();
                    $redirect_url = add_query_arg( array( 'message' => 'all_marked_read', '_wpnonce' => wp_create_nonce( 'sitestaffr_admin_notice' ) ), $redirect_url );
                    break;

                case 'unban_single':
                    if ( isset( $_GET['ban_key'] ) && class_exists( 'SiteStaffr_Ban_Manager' ) ) {
                        SiteStaffr_Ban_Manager::unban_by_key( sanitize_text_field( wp_unslash( $_GET['ban_key'] ) ) );
                    }
                    $redirect_url = add_query_arg( array( 'message' => 'unbanned', 'view' => 'banned', '_wpnonce' => wp_create_nonce( 'sitestaffr_admin_notice' ) ), remove_query_arg( 'ban_key', $redirect_url ) );
                    break;

                case 'sf_retry_single':
                    if ( class_exists( 'SiteStaffr_Salesforce' ) ) {
                        $sf_result   = SiteStaffr_Salesforce::push_lead( $call_id );
                        $sf_messages = array(
                            'synced' => 'sf_retried',
                            'failed' => 'sf_retry_refused',
                            'queued' => SiteStaffr_Salesforce::retry_pending( $call_id ) ? 'sf_retry_queued' : 'sf_retry_pending',
                        );
                        $sf_message  = isset( $sf_messages[ $sf_result ] ) ? $sf_messages[ $sf_result ] : 'sf_retry_failed';
                    } else {
                        $sf_message = 'sf_retry_failed';
                    }
                    $redirect_url = add_query_arg( array( 'message' => $sf_message, '_wpnonce' => wp_create_nonce( 'sitestaffr_admin_notice' ) ), $redirect_url );
                    break;

                case 'restore_single':
                    SiteStaffr_Call_Manager::restore_calls( array( $call_id ) );
                    $redirect_url = add_query_arg( array( 'message' => 'restored', '_wpnonce' => wp_create_nonce( 'sitestaffr_admin_notice' ) ), $redirect_url );
                    break;

                case 'permanent_delete_single':
                    SiteStaffr_Call_Manager::delete_calls( array( $call_id ) );
                    $redirect_url = add_query_arg( array( 'message' => 'permanently_deleted', 'view' => 'trash', '_wpnonce' => wp_create_nonce( 'sitestaffr_admin_notice' ) ), $redirect_url );
                    break;

                case 'empty_trash':
                    $trash_items = SiteStaffr_Call_Manager::get_calls( array( 'trash' => true, 'per_page' => 9999 ) );
                    $trash_ids = wp_list_pluck( $trash_items, 'id' );
                    if ( ! empty( $trash_ids ) ) {
                        SiteStaffr_Call_Manager::delete_calls( $trash_ids );
                    }
                    $redirect_url = add_query_arg( array( 'message' => 'trash_emptied', 'view' => 'trash', '_wpnonce' => wp_create_nonce( 'sitestaffr_admin_notice' ) ), $redirect_url );
                    break;
            }

            wp_safe_redirect( $redirect_url );
            exit;
        }

        // Process bulk actions from POST requests.
        if ( isset( $_POST['action'] ) || isset( $_POST['action2'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only; nonce verified immediately below.
            check_admin_referer( 'bulk-calls' );
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitestaffr' ) );
            }

            $action = '-1';
            $action1_raw = isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : '-1';
            $action2_raw = isset( $_POST['action2'] ) ? sanitize_text_field( wp_unslash( $_POST['action2'] ) ) : '-1';

            if ( $action1_raw !== '-1' ) {
                $action = $action1_raw;
            } elseif ( $action2_raw !== '-1' ) {
                $action = $action2_raw;
            }

            if ( $action !== '-1' && isset( $_POST['call_ids'] ) && is_array( $_POST['call_ids'] ) ) {
                $call_ids = array_map( 'absint', wp_unslash( $_POST['call_ids'] ) );

                if ( ! empty( $call_ids ) ) {
                    $message = '';

                    switch ( $action ) {
                        case 'restore':
                            SiteStaffr_Call_Manager::restore_calls( $call_ids );
                            $message = 'bulk_restored';
                            break;

                        case 'permanent_delete':
                            SiteStaffr_Call_Manager::delete_calls( $call_ids );
                            $message = 'bulk_permanently_deleted';
                            break;
                    }

                    // Build redirect URL preserving filters and pagination
                    $redirect_url = remove_query_arg( array( 'action', 'action2' ) );

                    if ( ! empty( $message ) ) {
                        $redirect_url = add_query_arg( array( 'message' => $message, '_wpnonce' => wp_create_nonce( 'sitestaffr_admin_notice' ) ), $redirect_url );
                    }

                    // Preserve trash view for trash actions
                    if ( in_array( $action, array( 'restore', 'permanent_delete' ), true ) ) {
                        $redirect_url = add_query_arg( 'view', 'trash', $redirect_url );
                    }

                    wp_safe_redirect( $redirect_url );
                    exit;
                }
            }
        }
    }

    /**
     * Check if running in development environment.
     *
     * @since    1.0.0
     * @return   bool    True if dev environment, false otherwise.
     */
    private function is_dev_environment() {
        // Check if running on localhost or development site
        $http_host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
        $remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $is_local = in_array( $remote_addr, array( '127.0.0.1', '::1' ), true ) ||
                    strpos( $http_host, '.local' ) !== false ||
                    strpos( $http_host, 'localhost' ) !== false;

        return $is_local || ( defined( 'WP_DEBUG' ) && WP_DEBUG );
    }

    /**
     * Register plugin settings.
     *
     * @since    1.0.0
     */
    public function register_settings() {

        // Register the settings
        register_setting(
            'sitestaffr_settings_group',
            'sitestaffr_settings',
            array( $this, 'sanitize_settings' )
        );

        // Register standalone realtime mode setting (boolean)
        register_setting(
            'sitestaffr_settings_group',
            'sitestaffr_use_realtime',
            array(
                'type'              => 'boolean',
                'default'           => false,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'description'       => 'Enable low-latency voice streaming'
            )
        );

        // Register fragment-based prompt system setting (boolean) - FRAG-003
        register_setting(
            'sitestaffr_settings_group',
            'sitestaffr_enable_fragments',
            array(
                'type'              => 'boolean',
                'default'           => false,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'description'       => 'Enable fragment-based prompt architecture for reduced latency'
            )
        );

        // Add Business Settings Section
        add_settings_section(
            'sitestaffr_business_section',
            __( 'Business Information', 'sitestaffr' ),
            array( $this, 'render_business_section' ),
            'sitestaffr-settings'
        );

        // Business Name
        add_settings_field(
            'business_name',
            __( 'Business Name', 'sitestaffr' ) . ' <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="' . esc_attr__( 'Help', 'sitestaffr' ) . '" data-tooltip="' . esc_attr__( 'Your company or business name', 'sitestaffr' ) . '"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>',
            array( $this, 'render_text_field' ),
            'sitestaffr-settings',
            'sitestaffr_business_section',
            array(
                'field_id' => 'business_name',
                'field_type' => 'text',
                'placeholder' => 'Your Business Name'
            )
        );

        // Business Hours - use custom editor instead of text field
        add_settings_field(
            'business_hours',
            __( 'Business Operating Hours', 'sitestaffr' ) . ' <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="' . esc_attr__( 'Help', 'sitestaffr' ) . '" data-tooltip="' . esc_attr__( 'When is your physical business open? Your AI agent answers visitors 24/7, but will inform them of your actual business hours.', 'sitestaffr' ) . '"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>',
            array( $this, 'render_business_hours_field' ),
            'sitestaffr-settings',
            'sitestaffr_business_section',
            array(
                'field_id' => 'business_hours',
            )
        );

        // Business Phone Number
        add_settings_field(
            'business_phone',
            __( 'Business Phone Number', 'sitestaffr' ) . ' <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="' . esc_attr__( 'Help', 'sitestaffr' ) . '" data-tooltip="' . esc_attr__( 'Your business\'s main contact number.', 'sitestaffr' ) . '"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>',
            array( $this, 'render_phone_field' ),
            'sitestaffr-settings',
            'sitestaffr_business_section',
            array(
                'field_id' => 'business_phone',
                'placeholder' => '(555) 123-4567'
            )
        );

        // Business Description
        add_settings_field(
            'business_context',
            __( 'Agent Summary', 'sitestaffr' ) . ' <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="' . esc_attr__( 'Help', 'sitestaffr' ) . '" data-tooltip="' . esc_attr__( 'A brief summary of your business: what you do, who you serve, and what makes you different. Used in every AI conversation, so keep it concise. Detailed service info lives in your Knowledge Base.', 'sitestaffr' ) . '"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>',
            array( $this, 'render_textarea_field' ),
            'sitestaffr-settings',
            'sitestaffr_business_section',
            array(
                'field_id' => 'business_context',
                'placeholder' => 'e.g., We are a family-owned plumbing business serving the greater Austin area since 1995. We specialize in residential plumbing repairs, installations, and emergency services.',
                'rows' => 5
            )
        );

        // NOTE: `business_profile` is deliberately NOT registered as a settings field. It moved to
        // My AI Agent → Blog Agent → Profile in 1.42.17 and that view calls render_textarea_field()
        // directly. Registering it here would render it nowhere while implying it belongs on the
        // Settings screen — the dead-registration trap already documented for the voice/widget
        // sections. It is still sanitized in sanitize_settings(), which is what actually persists it.

        // === Widget Settings Registration ===
        // Register widget settings option
        register_setting(
            'sitestaffr_widget_settings_group',
            'sitestaffr_widget_settings',
            array( $this, 'sanitize_widget_settings' )
        );

        // AI Voice Section
        add_settings_section(
            'sitestaffr_ai_voice_section',
            __( 'AI Voice Settings', 'sitestaffr' ),
            array( $this, 'render_ai_voice_section' ),
            'sitestaffr-widget-settings'
        );

        // AI Voice Selection
        add_settings_field(
            'ai_voice',
            __( 'AI Voice', 'sitestaffr' ) . ' <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="' . esc_attr__( 'Help', 'sitestaffr' ) . '" data-tooltip="' . esc_attr__( 'Select the voice your AI voice agent will use. This setting applies to both widget types.', 'sitestaffr' ) . '"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>',
            array( $this, 'render_voice_select_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_ai_voice_section',
            array(
                'field_id' => 'ai_voice',
            )
        );

        // Fixed Widget Section
        add_settings_section(
            'sitestaffr_fixed_widget_section',
            __( 'Fixed Widget Defaults', 'sitestaffr' ),
            array( $this, 'render_fixed_widget_section' ),
            'sitestaffr-widget-settings'
        );

        // Fixed Widget - Background Color
        add_settings_field(
            'fixed_background_color',
            __( 'Background Color', 'sitestaffr' ),
            array( $this, 'render_widget_color_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_fixed_widget_section',
            array(
                'field_id' => 'fixed_background_color',
                'default' => '#0073aa',
                'description' => __( 'Background color of the widget button.', 'sitestaffr' ),
            )
        );

        // Fixed Widget - Icon Color
        add_settings_field(
            'fixed_icon_color',
            __( 'Icon Color', 'sitestaffr' ),
            array( $this, 'render_widget_color_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_fixed_widget_section',
            array(
                'field_id' => 'fixed_icon_color',
                'default' => '#ffffff',
                'description' => __( 'Color of the microphone icon.', 'sitestaffr' ),
            )
        );

        // Fixed Widget - Size
        add_settings_field(
            'fixed_size',
            __( 'Size', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_fixed_widget_section',
            array(
                'field_id' => 'fixed_size',
                'default' => '60px',
                'description' => __( 'Size of the widget button (include units, e.g., 60px).', 'sitestaffr' ),
            )
        );

        // Button Widget Section
        add_settings_section(
            'sitestaffr_button_widget_section',
            __( 'Button Widget Defaults', 'sitestaffr' ),
            array( $this, 'render_button_widget_section' ),
            'sitestaffr-widget-settings'
        );

        // Button Widget - Text
        add_settings_field(
            'button_text',
            __( 'Button Text', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_text',
                'default' => 'Talk to Us',
                'description' => __( 'Text displayed on the button.', 'sitestaffr' ),
            )
        );

        // Button Widget - Background Color
        add_settings_field(
            'button_background_color',
            __( 'Background Color', 'sitestaffr' ),
            array( $this, 'render_widget_color_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_background_color',
                'default' => '#0073aa',
                'description' => __( 'Background color of the button.', 'sitestaffr' ),
            )
        );

        // Button Widget - Hover Background Color
        add_settings_field(
            'button_hover_background',
            __( 'Hover Background Color', 'sitestaffr' ),
            array( $this, 'render_widget_color_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_hover_background',
                'default' => '#005a87',
                'description' => __( 'Background color when hovering over button.', 'sitestaffr' ),
            )
        );

        // Button Widget - Text Color
        add_settings_field(
            'button_text_color',
            __( 'Text Color', 'sitestaffr' ),
            array( $this, 'render_widget_color_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_text_color',
                'default' => '#ffffff',
                'description' => __( 'Color of the button text.', 'sitestaffr' ),
            )
        );

        // Button Widget - Border Radius
        add_settings_field(
            'button_border_radius',
            __( 'Border Radius', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_border_radius',
                'default' => '4px',
                'description' => __( 'Roundness of button corners (e.g., 4px, 20px).', 'sitestaffr' ),
            )
        );

        // Button Widget - Icon
        add_settings_field(
            'button_icon',
            __( 'Icon', 'sitestaffr' ),
            array( $this, 'render_widget_select_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_icon',
                'options' => array(
                    'microphone' => __( 'Microphone', 'sitestaffr' ),
                    'phone' => __( 'Phone', 'sitestaffr' ),
                    'chat' => __( 'Chat', 'sitestaffr' ),
                    'none' => __( 'None', 'sitestaffr' ),
                ),
                'description' => __( 'Icon to display on the button.', 'sitestaffr' ),
            )
        );

        // Button Widget - Icon Position
        add_settings_field(
            'button_icon_position',
            __( 'Icon Position', 'sitestaffr' ),
            array( $this, 'render_widget_select_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_icon_position',
                'options' => array(
                    'left' => __( 'Left', 'sitestaffr' ),
                    'right' => __( 'Right', 'sitestaffr' ),
                ),
                'description' => __( 'Position of the icon relative to text.', 'sitestaffr' ),
            )
        );

        // Button Widget - Icon Size
        add_settings_field(
            'button_icon_size',
            __( 'Icon Size', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_icon_size',
                'default' => '18px',
                'description' => __( 'Size of the icon (e.g., 18px, 24px).', 'sitestaffr' ),
            )
        );

        // Button Widget - Font Size
        add_settings_field(
            'button_font_size',
            __( 'Font Size', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_font_size',
                'default' => '16px',
                'description' => __( 'Size of the button text (e.g., 14px, 16px, 18px).', 'sitestaffr' ),
            )
        );

        // Button Widget - Font Weight
        add_settings_field(
            'button_font_weight',
            __( 'Font Weight', 'sitestaffr' ),
            array( $this, 'render_widget_select_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_font_weight',
                'options' => array(
                    '400' => __( 'Normal (400)', 'sitestaffr' ),
                    '500' => __( 'Medium (500)', 'sitestaffr' ),
                    '600' => __( 'Semi-Bold (600)', 'sitestaffr' ),
                    '700' => __( 'Bold (700)', 'sitestaffr' ),
                ),
                'default' => '600',
                'description' => __( 'Weight of the button text.', 'sitestaffr' ),
            )
        );

        // Button Widget - Text Transform
        add_settings_field(
            'button_text_transform',
            __( 'Text Transform', 'sitestaffr' ),
            array( $this, 'render_widget_select_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_text_transform',
                'options' => array(
                    'none' => __( 'None', 'sitestaffr' ),
                    'uppercase' => __( 'UPPERCASE', 'sitestaffr' ),
                    'lowercase' => __( 'lowercase', 'sitestaffr' ),
                    'capitalize' => __( 'Capitalize', 'sitestaffr' ),
                ),
                'default' => 'none',
                'description' => __( 'Text capitalization style.', 'sitestaffr' ),
            )
        );

        // Button Widget - Gradient Toggle
        add_settings_field(
            'button_gradient',
            __( 'Gradient Background', 'sitestaffr' ),
            array( $this, 'render_widget_checkbox_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_gradient',
                'label' => __( 'Enable gradient background', 'sitestaffr' ),
                'description' => __( 'Use a gradient instead of solid color.', 'sitestaffr' ),
            )
        );

        // Button Widget - Gradient End Color
        add_settings_field(
            'button_gradient_end',
            __( 'Gradient End Color', 'sitestaffr' ),
            array( $this, 'render_widget_color_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_gradient_end',
                'default' => '#005a87',
                'description' => __( 'End color for gradient (background color is start color).', 'sitestaffr' ),
            )
        );

        // Button Widget - Border Width
        add_settings_field(
            'button_border_width',
            __( 'Border Width', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_border_width',
                'default' => '0',
                'description' => __( 'Width of the border (e.g., 0, 1px, 2px). Use 0 for no border.', 'sitestaffr' ),
            )
        );

        // Button Widget - Border Color
        add_settings_field(
            'button_border_color',
            __( 'Border Color', 'sitestaffr' ),
            array( $this, 'render_widget_color_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_border_color',
                'default' => '#0073aa',
                'description' => __( 'Color of the border (only visible if border width > 0).', 'sitestaffr' ),
            )
        );

        // Button Widget - Box Shadow Toggle
        add_settings_field(
            'button_box_shadow',
            __( 'Box Shadow', 'sitestaffr' ),
            array( $this, 'render_widget_checkbox_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_box_shadow',
                'label' => __( 'Enable box shadow', 'sitestaffr' ),
                'description' => __( 'Add a shadow effect to the button.', 'sitestaffr' ),
            )
        );

        // Button Widget - Shadow Color
        add_settings_field(
            'button_shadow_color',
            __( 'Shadow Color', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_shadow_color',
                'default' => 'rgba(0,0,0,0.2)',
                'description' => __( 'Color of the shadow (e.g., rgba(0,0,0,0.2), #000000).', 'sitestaffr' ),
            )
        );

        // Button Widget - Shadow Blur
        add_settings_field(
            'button_shadow_blur',
            __( 'Shadow Blur', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_shadow_blur',
                'default' => '10px',
                'description' => __( 'Blur radius of the shadow (e.g., 10px, 20px).', 'sitestaffr' ),
            )
        );

        // Button Widget - Shadow Offset
        add_settings_field(
            'button_shadow_offset',
            __( 'Shadow Offset', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_shadow_offset',
                'default' => '4px',
                'description' => __( 'Vertical offset of the shadow (e.g., 4px, 8px).', 'sitestaffr' ),
            )
        );

        // Button Widget - Padding X
        add_settings_field(
            'button_padding_x',
            __( 'Padding X (Horizontal)', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_padding_x',
                'default' => '24px',
                'description' => __( 'Horizontal padding (left/right) of the button (e.g., 24px, 32px).', 'sitestaffr' ),
            )
        );

        // Button Widget - Padding Y
        add_settings_field(
            'button_padding_y',
            __( 'Padding Y (Vertical)', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_padding_y',
                'default' => '12px',
                'description' => __( 'Vertical padding (top/bottom) of the button (e.g., 12px, 16px).', 'sitestaffr' ),
            )
        );

        // Button Widget - Full Width Toggle
        add_settings_field(
            'button_full_width',
            __( 'Full Width', 'sitestaffr' ),
            array( $this, 'render_widget_checkbox_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_full_width',
                'label' => __( 'Make button full width', 'sitestaffr' ),
                'description' => __( 'Button will expand to fill its container width.', 'sitestaffr' ),
            )
        );

        // Button Widget - Hover Animation
        add_settings_field(
            'button_hover_animation',
            __( 'Hover Animation', 'sitestaffr' ),
            array( $this, 'render_widget_select_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_hover_animation',
                'options' => array(
                    'none' => __( 'None', 'sitestaffr' ),
                    'scale' => __( 'Scale', 'sitestaffr' ),
                    'glow' => __( 'Glow', 'sitestaffr' ),
                    'pulse' => __( 'Pulse', 'sitestaffr' ),
                ),
                'default' => 'none',
                'description' => __( 'Animation effect when hovering over button.', 'sitestaffr' ),
            )
        );

        // Button Widget - Listening Text
        add_settings_field(
            'button_listening_text',
            __( 'Listening Text', 'sitestaffr' ),
            array( $this, 'render_widget_text_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_listening_text',
                'default' => 'Listening...',
                'description' => __( 'Text shown when the button is in listening state.', 'sitestaffr' ),
            )
        );

        // Button Widget - Listening Color
        add_settings_field(
            'button_listening_color',
            __( 'Listening Color', 'sitestaffr' ),
            array( $this, 'render_widget_color_field' ),
            'sitestaffr-widget-settings',
            'sitestaffr_button_widget_section',
            array(
                'field_id' => 'button_listening_color',
                'default' => '#e74c3c',
                'description' => __( 'Background color when button is in listening state.', 'sitestaffr' ),
            )
        );


        // Notification Email - MOVED to Email Notification Settings section in v0.5.10
        // Now manually rendered in admin/views/admin-settings.php within Email Notification Settings
        // This eliminates duplicate/redundant email field placement
        /*
        add_settings_field(
            'notification_email',
            __( 'Notification Email', 'sitestaffr' ) . ' <span class="sitestaffr-tooltip-trigger" tabindex="0" role="button" aria-label="' . esc_attr__( 'Help', 'sitestaffr' ) . '" data-tooltip="' . esc_attr__( 'Receive email notifications when conversations are completed. You\'ll get transcripts and visitor information.', 'sitestaffr' ) . '"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>',
            array( $this, 'render_text_field' ),
            'sitestaffr-settings',
            'sitestaffr_business_section',
            array(
                'field_id' => 'notification_email',
                'field_type' => 'email',
                'placeholder' => 'your@email.com'
            )
        );
        */
    }

    /**
     * Sanitize settings before saving.
     *
     * @since    1.0.0
     * @param    array    $input    The settings to sanitize.
     * @return   array              Sanitized settings.
     */
    public function sanitize_settings( $input ) {
        $sanitized = array();

        // Sanitize AI API credentials (middleware-managed)
        // Note: claude_api_key field kept for backward compatibility but no longer used
        if ( isset( $input['claude_api_key'] ) ) {
            $sanitized['claude_api_key'] = sanitize_text_field( $input['claude_api_key'] );
        }

        // Sanitize Business Name (required)
        if ( isset( $input['business_name'] ) ) {
            $business_name = trim( sanitize_text_field( $input['business_name'] ) );
            if ( '' === $business_name ) {
                add_settings_error(
                    'sitestaffr_settings',
                    'missing_business_name',
                    __( 'Business name is required.', 'sitestaffr' ),
                    'error'
                );

                $sanitized['business_name'] = $this->get_setting( 'business_name', 'sitestaffr_settings', '' );
            } else {
                $sanitized['business_name'] = $business_name;
            }
        }

        // Sanitize and validate Business Hours before saving
        if ( isset( $input['business_hours'] ) ) {
            $business_hours = sanitize_text_field( $input['business_hours'] );
            $validation = $this->validate_business_hours( $business_hours );

            if ( $validation['valid'] ) {
                SiteStaffr_Business_Hours::apply_to( $validation['sanitized'], $sanitized );
            } else {
                // Add settings error to show user the validation failure
                add_settings_error(
                    'sitestaffr_settings',
                    'invalid_business_hours',
                    $validation['error'],
                    'error'
                );
                // Don't save invalid hours - preserve existing value
                $existing_hours = get_option( 'sitestaffr_business_hours', '' );
                $sanitized['business_hours'] = $existing_hours;
            }
        }

        // Sanitize Business Phone and save to standalone option
        if ( isset( $input['business_phone'] ) ) {
            $business_phone = sanitize_text_field( $input['business_phone'] );
            update_option( 'sitestaffr_business_phone', $business_phone );
            $sanitized['business_phone'] = $business_phone;
        }

        // Sanitize Business Context and save to standalone option
        if ( isset( $input['business_context'] ) ) {
            $description_result = $this->sanitize_business_description( $input['business_context'] );
            $business_description = $description_result['value'];

            if ( $description_result['truncated'] ) {
                add_settings_error(
                    'sitestaffr_settings',
                    'business_description_truncated',
                    sprintf(
                        /* translators: %d is the max business description length */
                        __( 'Business description was too long and was trimmed to %d characters.', 'sitestaffr' ),
                        self::BUSINESS_DESCRIPTION_MAX_LENGTH
                    ),
                    'warning'
                );
            }

            self::save_business_description_option( $business_description );
            $sanitized['business_context'] = $business_description;
        }

        // Detailed Business Profile body — stored body-only (summary lives in business_context).
        // Strip any leading SUMMARY defensively so it is never duplicated.
        if ( isset( $input['business_profile'] ) ) {
            $body = self::strip_summary_section( sanitize_textarea_field( $input['business_profile'] ) );
            if ( strlen( $body ) > self::BUSINESS_PROFILE_BODY_MAX_LENGTH ) {
                $body = substr( $body, 0, self::BUSINESS_PROFILE_BODY_MAX_LENGTH );
            }
            $sanitized['business_profile'] = $body;
        }

        // Whether the daily indexing pass may also rewrite the two boxes above.
        // This whitelist DROPS anything it does not name, so a setting missing
        // from here saves successfully and then vanishes — which is exactly what
        // it did until the round-trip was tested.
        // Two per-box opt-ins since 1.42.17 — the Agent Summary is kept current from
        // Settings, the Detailed Profile from Blog Agent → Profile. BOTH must be named
        // here: this is a whitelist, and a key it does not name is dropped on save with
        // no error, which is how a checkbox can look like it saved and simply not exist.
        if ( isset( $input['auto_update_summary'] ) ) {
            $sanitized['auto_update_summary'] = empty( $input['auto_update_summary'] ) ? 0 : 1;
        }
        if ( isset( $input['auto_update_profile'] ) ) {
            $sanitized['auto_update_profile'] = empty( $input['auto_update_profile'] ) ? 0 : 1;
        }

        if ( isset( $input['custom_greeting'] ) ) {
            $plan_key = $this->get_current_plan_key();

            if ( $this->is_custom_greeting_allowed_for_plan( $plan_key ) ) {
                $custom_greeting_result = $this->sanitize_custom_greeting( $input['custom_greeting'] );
                $custom_greeting = $custom_greeting_result['value'];

                if ( $custom_greeting_result['truncated'] ) {
                    add_settings_error(
                        'sitestaffr_settings',
                        'custom_greeting_truncated',
                        sprintf(
                            /* translators: %d is the max custom greeting length */
                            __( 'Custom greeting was too long and was trimmed to %d characters.', 'sitestaffr' ),
                            self::CUSTOM_GREETING_MAX_LENGTH
                        ),
                        'warning'
                    );
                }

                $sanitized['custom_greeting'] = $custom_greeting;
                if ( isset( $input['custom_greeting_tone'] ) ) {
                    $sanitized['custom_greeting_tone'] = $this->sanitize_custom_greeting_tone( $input['custom_greeting_tone'] );
                } else {
                    $sanitized['custom_greeting_tone'] = self::CUSTOM_GREETING_TONE_DEFAULT;
                }
            } else {
                $sanitized['custom_greeting'] = '';
                $sanitized['custom_greeting_tone'] = self::CUSTOM_GREETING_TONE_DEFAULT;
            }
        }

        // Sanitize AI Voice (v0.12.12)
        // Voice is stored in both places for compatibility:
        // - sitestaffr_settings[ai_voice] - displayed on Settings page
        // - sitestaffr_widget_settings[ai_voice] - used by widgets
        if ( isset( $input['ai_voice'] ) ) {
            $valid_voices = array(
                'marin', 'cedar', // Recommended
                'alloy', 'ash', 'coral', 'echo', 'sage', 'shimmer', // Standard
                'ballad', 'verse' // Expressive
            );
            $ai_voice = sanitize_text_field( $input['ai_voice'] );

            if ( in_array( $ai_voice, $valid_voices, true ) ) {
                $sanitized['ai_voice'] = $ai_voice;

                // Also update widget settings so widgets pick up the change
                $widget_settings = get_option( 'sitestaffr_widget_settings', array() );
                $widget_settings['ai_voice'] = $ai_voice;
                update_option( 'sitestaffr_widget_settings', $widget_settings );
            } else {
                $sanitized['ai_voice'] = 'marin'; // Default
            }
        }

        // Sanitize Notification Email
        if ( isset( $input['notification_email'] ) ) {
            $sanitized['notification_email'] = sanitize_email( $input['notification_email'] );
        }

        // Preserve setup completion status from existing settings
        $existing = get_option( 'sitestaffr_settings', array() );
        if ( isset( $existing['setup_complete'] ) ) {
            $sanitized['setup_complete'] = $existing['setup_complete'];
        }
        if ( isset( $existing['setup_completed_at'] ) ) {
            $sanitized['setup_completed_at'] = $existing['setup_completed_at'];
        }

        // Preserve email notification settings (managed by separate AJAX handler)
        if ( isset( $input['email_notifications_enabled'] ) ) {
            $sanitized['email_notifications_enabled'] = (bool) $input['email_notifications_enabled'];
        } elseif ( array_key_exists( 'email_notifications_enabled', $existing ) ) {
            $sanitized['email_notifications_enabled'] = $existing['email_notifications_enabled'];
        }
        if ( isset( $input['notification_email'] ) && ! isset( $sanitized['notification_email'] ) ) {
            $sanitized['notification_email'] = sanitize_email( $input['notification_email'] );
        } elseif ( isset( $existing['notification_email'] ) && ! isset( $sanitized['notification_email'] ) ) {
            $sanitized['notification_email'] = $existing['notification_email'];
        }
        // Which conversations email at all. Preserve the stored value when the field
        // is absent, so a partial settings save can't silently reset it to default.
        if ( isset( $input[ SiteStaffr_Notification_Scope::SETTING_KEY ] ) ) {
            $sanitized[ SiteStaffr_Notification_Scope::SETTING_KEY ] = SiteStaffr_Notification_Scope::sanitize( $input[ SiteStaffr_Notification_Scope::SETTING_KEY ] );
        } elseif ( isset( $existing[ SiteStaffr_Notification_Scope::SETTING_KEY ] ) ) {
            $sanitized[ SiteStaffr_Notification_Scope::SETTING_KEY ] = SiteStaffr_Notification_Scope::sanitize( $existing[ SiteStaffr_Notification_Scope::SETTING_KEY ] );
        }
        if ( isset( $input['notification_cc_emails'] ) ) {
            $cc_parts = preg_split( '/[,;\r\n]+/', (string) $input['notification_cc_emails'] );
            $cc_clean = array();
            $cc_seen  = array();
            $max_cc_recipients = 5;

            if ( false !== $cc_parts ) {
                foreach ( $cc_parts as $cc_part ) {
                    $cc_candidate = trim( (string) $cc_part );
                    if ( '' === $cc_candidate ) {
                        continue;
                    }

                    $cc_email = sanitize_email( $cc_candidate );
                    if ( empty( $cc_email ) || ! is_email( $cc_email ) ) {
                        continue;
                    }

                    $cc_key = strtolower( $cc_email );
                    if ( isset( $cc_seen[ $cc_key ] ) ) {
                        continue;
                    }

                    $cc_seen[ $cc_key ] = true;
                    $cc_clean[] = $cc_email;
                }
            }
            if ( count( $cc_clean ) > $max_cc_recipients ) {
                $cc_clean = array_slice( $cc_clean, 0, $max_cc_recipients );
            }

            $sanitized['notification_cc_emails'] = ! empty( $cc_clean ) ? implode( ', ', $cc_clean ) : '';
        } elseif ( isset( $existing['notification_cc_emails'] ) ) {
            $sanitized['notification_cc_emails'] = sanitize_text_field( $existing['notification_cc_emails'] );
        }

        // Preserve AI instruction toggles (managed by separate AJAX handler on My AI Agent page).
        if ( isset( $input['ai_collect_contact'] ) ) {
            $sanitized['ai_collect_contact'] = (bool) $input['ai_collect_contact'];
        } elseif ( isset( $existing['ai_collect_contact'] ) ) {
            $sanitized['ai_collect_contact'] = (bool) $existing['ai_collect_contact'];
        }
        if ( isset( $input['ai_contact_details'] ) && is_string( $input['ai_contact_details'] ) && in_array( $input['ai_contact_details'], SiteStaffr_Contact_Details::CHOICES, true ) ) {
            $sanitized['ai_contact_details'] = $input['ai_contact_details'];
            $sanitized['ai_collect_contact'] = ( 'off' !== $input['ai_contact_details'] );
        } elseif ( isset( $existing['ai_contact_details'] ) ) {
            $sanitized['ai_contact_details'] = $existing['ai_contact_details'];
        }
        if ( isset( $input['ai_disregard_personal_info'] ) ) {
            $sanitized['ai_disregard_personal_info'] = (bool) $input['ai_disregard_personal_info'];
        } elseif ( isset( $existing['ai_disregard_personal_info'] ) ) {
            $sanitized['ai_disregard_personal_info'] = (bool) $existing['ai_disregard_personal_info'];
        }

        // Preserve knowledge_mode (managed by separate AJAX handler on AI Knowledge page).
        if ( isset( $input['knowledge_mode'] ) ) {
            $sanitized['knowledge_mode'] = sanitize_key( $input['knowledge_mode'] );
        } elseif ( isset( $existing['knowledge_mode'] ) ) {
            $sanitized['knowledge_mode'] = sanitize_key( $existing['knowledge_mode'] );
        }

        // Preserve custom_instructions_list (managed by separate AJAX handler on My AI Agent page).
        if ( isset( $input['custom_instructions_list'] ) && is_array( $input['custom_instructions_list'] ) ) {
            $sanitized['custom_instructions_list'] = $input['custom_instructions_list'];
        } elseif ( isset( $existing['custom_instructions_list'] ) && is_array( $existing['custom_instructions_list'] ) ) {
            $sanitized['custom_instructions_list'] = $existing['custom_instructions_list'];
        }

        // Preserve blog_agent settings (managed by separate AJAX handler on My AI Agent page).
        if ( isset( $input['blog_agent'] ) && is_array( $input['blog_agent'] ) ) {
            $sanitized['blog_agent'] = $input['blog_agent'];
        } elseif ( isset( $existing['blog_agent'] ) && is_array( $existing['blog_agent'] ) ) {
            $sanitized['blog_agent'] = $existing['blog_agent'];
        }

        // Preserve description generation billing-cycle usage fields so AJAX counter updates persist.
        $gen_max = $this->get_max_generations_for_plan( $this->get_current_plan_key() );
        if ( isset( $input['description_gen_count'] ) ) {
            $sanitized['description_gen_count'] = max(
                0,
                min( $gen_max, (int) $input['description_gen_count'] )
            );
        } elseif ( isset( $existing['description_gen_count'] ) ) {
            $sanitized['description_gen_count'] = max(
                0,
                min( $gen_max, (int) $existing['description_gen_count'] )
            );
        }

        $description_cycle_source = '';
        if ( isset( $input['description_gen_cycle_start'] ) ) {
            $description_cycle_source = sanitize_text_field( (string) $input['description_gen_cycle_start'] );
        } elseif ( isset( $existing['description_gen_cycle_start'] ) ) {
            $description_cycle_source = sanitize_text_field( (string) $existing['description_gen_cycle_start'] );
        }

        if ( '' !== $description_cycle_source ) {
            // Stored as the day key the reader compares with (#564): rewriting it as
            // "Y-m-d H:i:s" reset the daily count on every read.
            $description_cycle_day = $this->normalize_description_gen_cycle_start( $description_cycle_source );
            if ( '' !== $description_cycle_day ) {
                $sanitized['description_gen_cycle_start'] = $description_cycle_day;
            } elseif ( preg_match( '/^\d{4}-\d{2}$/', $description_cycle_source ) ) {
                // Legacy month key support (auto-migrated on next generation check).
                $sanitized['description_gen_cycle_start'] = $description_cycle_source;
            } else {
                $sanitized['description_gen_cycle_start'] = gmdate( 'Y-m-d' );
            }
        }

        return $sanitized;
    }

    /**
     * Render Business section description.
     *
     * @since    1.0.0
     */
    public function render_business_section() {
        // Section is self-explanatory; no description needed.
    }

    /**
     * Render AI Voice section description.
     *
     * @since    0.12.4
     */
    public function render_ai_voice_section() {
        echo '<p>' . esc_html__( 'Choose the voice your AI voice agent will use. This setting applies to both the fixed and button widgets.', 'sitestaffr' ) . '</p>';
    }

    /**
     * Render AI voice selection field.
     *
     * @since    0.12.4
     * @param    array    $args    Field arguments.
     */
    public function render_voice_select_field( $args ) {
        $field_id = $args['field_id'];
        $current_value = $this->get_setting( $field_id, 'sitestaffr_widget_settings', 'marin' );

        // All voices in plan-tier order.
        $all_voices = array(
            'marin'   => 'Marin',
            'cedar'   => 'Cedar',
            'sage'    => 'Sage',
            'coral'   => 'Coral',
            'ash'     => 'Ash',
            'alloy'   => 'Alloy',
            'echo'    => 'Echo',
            'shimmer' => 'Shimmer',
            'verse'   => 'Verse',
            'ballad'  => 'Ballad',
        );

        if ( ! array_key_exists( $current_value, $all_voices ) ) {
            $current_value = 'marin';
        }

        // Determine allowed voices for current plan.
        $plan_key       = $this->get_current_plan_key();
        $allowed_voices = self::get_voices_for_plan( $plan_key );
        // Split into included vs locked.
        $included_voices = array();
        $locked_voices   = array();
        foreach ( $all_voices as $value => $label ) {
            if ( in_array( $value, $allowed_voices, true ) ) {
                $included_voices[ $value ] = $label;
            } else {
                $locked_voices[ $value ] = $label;
            }
        }

        ?>
        <div class="sitestaffr-voice-selector">
            <?php foreach ( $included_voices as $value => $label ) : ?>
                <div class="voice-option">
                    <input type="radio"
                           name="sitestaffr_widget_settings[<?php echo esc_attr( $field_id ); ?>]"
                           value="<?php echo esc_attr( $value ); ?>"
                           id="voice-<?php echo esc_attr( $value ); ?>"
                           <?php checked( $current_value, $value ); ?> />
                    <label for="voice-<?php echo esc_attr( $value ); ?>">
                        <span class="voice-name"><?php echo esc_html( $label ); ?></span>
                    </label>
                    <button type="button"
                            class="voice-preview-btn"
                            data-voice="<?php echo esc_attr( $value ); ?>"
                            title="<?php esc_attr_e( 'Preview voice', 'sitestaffr' ); ?>">
                        <span class="dashicons dashicons-controls-play"></span>
                        <?php esc_html_e( 'Preview', 'sitestaffr' ); ?>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="description">
            <?php esc_html_e( 'Select the voice that best represents your brand. Click "Preview" to hear a sample.', 'sitestaffr' ); ?>
        </p>
        <?php if ( ! empty( $locked_voices ) ) : ?>
        <p class="description">
            <?php esc_html_e( 'Additional AI voices are available on higher plans.', 'sitestaffr' ); ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-usage#purchase-minutes' ) ); ?>">
                <?php esc_html_e( 'View plans', 'sitestaffr' ); ?>
            </a>
        </p>
        <?php endif; ?>
        <?php
    }

    /**
     * Render AI Voice Agent section description.
     *
     * @since    0.12.11
     */
    public function render_ai_receptionist_voice_section() {
        echo '<p>' . esc_html__( 'Select and preview the AI voice that represents your business.', 'sitestaffr' ) . '</p>';
    }

    /**
     * Render AI Voice Selector for Settings Page.
     *
     * @since    0.12.11
     */
    public function render_ai_voice_selector() {
        // Get current voice from main settings (v0.12.12 - fixed to use correct settings array)
        $current_voice = $this->get_setting( 'ai_voice', 'sitestaffr_settings', 'marin' );

        // Voice data from shared method.
        $voice_data = self::get_voice_metadata();

        // Defensive fallback for legacy/removed voice IDs still stored in options.
        if ( ! isset( $voice_data[ $current_voice ] ) ) {
            $current_voice = 'marin';
        }

        // Filter to only voices available for the current plan.
        $plan_key_for_voices = $this->get_current_plan_key();
        $allowed_voices      = self::get_voices_for_plan( $plan_key_for_voices );
        $all_voice_count     = count( $voice_data );
        $voice_data          = array_intersect_key( $voice_data, array_flip( $allowed_voices ) );

        // If current voice is not in the allowed set, fall back to first available.
        if ( ! isset( $voice_data[ $current_voice ] ) ) {
            $current_voice = array_key_first( $voice_data );
        }

        // Output dropdown and display area
        ?>
        <div class="sitestaffr-ai-voice-container">
            <select name="sitestaffr_settings[ai_voice]" id="sitestaffr-voice-select" class="sitestaffr-voice-select-hidden" aria-hidden="true" tabindex="-1">
                <?php foreach ( $voice_data as $voice_id => $voice_info ) : ?>
                    <option value="<?php echo esc_attr( $voice_id ); ?>" <?php selected( $current_voice, $voice_id ); ?>>
                        <?php echo esc_html( $voice_info['name'] ); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <!-- Voice selector wrapper with arrows outside card -->
            <div class="sitestaffr-voice-selector-wrapper">
                <!-- Fixed-height voice display card -->
                <div class="sitestaffr-voice-display" id="sitestaffr-voice-display">
                    <!-- AI Voice Agent Avatar Image -->
                    <div class="sitestaffr-voice-image">
                        <button type="button" class="sitestaffr-voice-nav sitestaffr-voice-prev" aria-label="Previous voice">
                            <span class="dashicons dashicons-arrow-left-alt2"></span>
                        </button>

                        <img id="sitestaffr-voice-avatar"
                             src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/' . $voice_data[$current_voice]['avatar'] ); ?>"
                             alt="<?php echo esc_attr( $voice_data[$current_voice]['name'] . ' avatar' ); ?>"
                             data-avatar-path="<?php echo esc_attr( $voice_data[$current_voice]['avatar'] ); ?>" />

                        <button type="button" class="sitestaffr-voice-nav sitestaffr-voice-next" aria-label="Next voice">
                            <span class="dashicons dashicons-arrow-right-alt2"></span>
                        </button>
                    </div>

                    <!-- Voice details -->
                    <div class="sitestaffr-voice-details">
                        <p class="sitestaffr-voice-save-status" id="sitestaffr-voice-save-status" aria-live="polite"></p>
                        <div class="sitestaffr-voice-header">
                            <h3 class="sitestaffr-voice-name" id="sitestaffr-voice-name">
                                <?php echo esc_html( $voice_data[$current_voice]['name'] ); ?>
                            </h3>
                            <span class="sitestaffr-voice-badge sitestaffr-voice-badge-<?php echo esc_attr( $voice_data[$current_voice]['category'] ); ?>" id="sitestaffr-voice-badge">
                                <?php
                                $category = $voice_data[$current_voice]['category'];
                                if ( $category === 'recommended' ) {
                                    echo '⭐ Recommended';
                                } elseif ( $category === 'expressive' ) {
                                    echo 'Expressive';
                                } else {
                                    echo 'Standard';
                                }
                                ?>
                            </span>
                        </div>
                        <p class="sitestaffr-voice-tagline" id="sitestaffr-voice-tagline">
                            <?php echo esc_html( $voice_data[$current_voice]['tagline'] ); ?>
                        </p>
                        <!-- Fixed-height description wrapper to prevent layout shift -->
                        <div class="sitestaffr-voice-description-wrapper">
                            <p class="sitestaffr-voice-description" id="sitestaffr-voice-description">
                                <?php echo esc_html( $voice_data[$current_voice]['description'] ); ?>
                            </p>
                        </div>
                        <div class="sitestaffr-voice-best-for" id="sitestaffr-voice-best-for">
                            <div class="sitestaffr-voice-best-for-label"><?php esc_html_e( 'Best for', 'sitestaffr' ); ?></div>
                            <div class="sitestaffr-voice-best-for-values">
                                <?php
                                $best_for_values = isset( $voice_data[ $current_voice ]['best_for'] ) ? $voice_data[ $current_voice ]['best_for'] : '';
                                $best_for_items = array_filter(
                                    array_map(
                                        'trim',
                                        explode( '|', (string) $best_for_values )
                                    )
                                );
                                if ( ! empty( $best_for_items ) ) :
                                    foreach ( $best_for_items as $best_for_index => $best_for_item ) :
                                        if ( $best_for_index > 0 ) :
                                            ?>
                                            <span class="sitestaffr-voice-best-for-separator">|</span>
                                            <?php
                                        endif;
                                        echo esc_html( $best_for_item );
                                    endforeach;
                                endif;
                                ?>
                            </div>
                        </div>
                    </div>

                    <div class="sitestaffr-voice-preview-column">
                        <button
                            type="button"
                            class="button sitestaffr-voice-preview-btn sitestaffr-voice-preview-btn--icon"
                            id="sitestaffr-voice-preview-btn"
                            data-voice="<?php echo esc_attr( $current_voice ); ?>"
                            aria-label="<?php esc_attr_e( 'Preview Voice', 'sitestaffr' ); ?>"
                            title="<?php esc_attr_e( 'Preview Voice', 'sitestaffr' ); ?>">
                            <span class="dashicons dashicons-controls-play" aria-hidden="true"></span>
                        </button>
                        <span class="sitestaffr-voice-preview-caption"><?php esc_html_e( 'Preview Voice', 'sitestaffr' ); ?></span>
                    </div>
                </div>

            </div>

            <div class="sitestaffr-voice-avatar-strip" role="radiogroup" aria-label="<?php esc_attr_e( 'Choose AI Voice', 'sitestaffr' ); ?>">
                <?php foreach ( $voice_data as $voice_id => $voice_info ) : ?>
                    <button
                        type="button"
                        class="sitestaffr-voice-avatar-option<?php echo $current_voice === $voice_id ? ' is-active' : ''; ?>"
                        data-voice="<?php echo esc_attr( $voice_id ); ?>"
                        role="radio"
                        aria-checked="<?php echo $current_voice === $voice_id ? 'true' : 'false'; ?>"
                        title="<?php echo esc_attr( $voice_info['name'] ); ?>">
                        <img
                            src="<?php echo esc_url( SITESTAFFR_PLUGIN_URL . 'assets/images/' . $voice_info['avatar'] ); ?>"
                            alt="<?php echo esc_attr( $voice_info['name'] . ' avatar' ); ?>" />
                        <span class="sitestaffr-voice-avatar-name"><?php echo esc_html( $voice_info['name'] ); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ( $all_voice_count > count( $voice_data ) ) : ?>
        <p class="description">
            <?php esc_html_e( 'Additional AI voices are available on higher plans.', 'sitestaffr' ); ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sitestaffr-usage#purchase-minutes' ) ); ?>">
                <?php esc_html_e( 'View plans', 'sitestaffr' ); ?>
            </a>
        </p>
        <?php endif; ?>
        <?php
    }

    /**
     * Render a text input field.
     *
     * @since    1.0.0
     * @param    array    $args    Field arguments.
     */
    public function render_text_field( $args ) {
        $field_id = $args['field_id'];
        $field_type = $args['field_type'];
        $placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
        // Required attribute is applied inline in the printf below for PCP escaping compliance.

        // Check standalone option first for business_hours and business_phone, then fall back to settings array
        if ( $field_id === 'business_hours' ) {
            $value = get_option( 'sitestaffr_business_hours', '' );
            if ( empty( $value ) ) {
                $value = $this->get_setting( $field_id );
            }
        } elseif ( $field_id === 'business_phone' ) {
            $value = get_option( 'sitestaffr_business_phone', '' );
            if ( empty( $value ) ) {
                $value = $this->get_setting( $field_id );
            }
        } else {
            $value = $this->get_setting( $field_id );
        }

        // Mask sensitive fields if they have a value
        if ( $field_type === 'password' && ! empty( $value ) ) {
            $display_value = str_repeat( '•', 20 );
        } else {
            $display_value = esc_attr( $value );
        }

        $is_required = ( 'business_name' === $field_id );
        printf(
            '<input type="%s" id="%s" name="sitestaffr_settings[%s]" value="%s" placeholder="%s" class="regular-text"%s />',
            esc_attr( $field_type ),
            esc_attr( $field_id ),
            esc_attr( $field_id ),
            esc_attr( $display_value ),
            esc_attr( $placeholder ),
            $is_required ? ' required aria-required="true"' : ''
        );

        // Add description for password fields
        if ( $field_type === 'password' && ! empty( $value ) ) {
            echo '<p class="description">' . esc_html__( 'Leave blank to keep existing value.', 'sitestaffr' ) . '</p>';
        }
    }

    /**
     * Render a textarea field.
     *
     * @since    1.0.0
     * @param    array    $args    Field arguments.
     */
    public function render_textarea_field( $args ) {
        $field_id = $args['field_id'];
        $placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
        $rows = isset( $args['rows'] ) ? intval( $args['rows'] ) : 5;

        $is_business_context = ( 'business_context' === $field_id );
        $is_business_profile = ( 'business_profile' === $field_id );

        // The Summary (business_context) reads the standalone option first; the Detailed Profile
        // body is the stored full profile with its SUMMARY section stripped (display only — the
        // summary lives in its own panel and is recombined into business_profile on save).
        if ( $is_business_context ) {
            $value = get_option( 'sitestaffr_business_description', '' );
            if ( empty( $value ) ) {
                $value = $this->get_setting( $field_id );
            }
        } elseif ( $is_business_profile ) {
            $value = self::strip_summary_section( (string) $this->get_setting( $field_id ) );
        } else {
            $value = $this->get_setting( $field_id );
        }

        // Per-region character cap (summary stays short; the body is the detailed reference).
        $max_length = 0;
        $counter_id = '';
        if ( $is_business_context ) {
            $max_length = self::BUSINESS_SUMMARY_MAX_LENGTH;
            $counter_id = 'sitestaffr-business-context-counter';
        } elseif ( $is_business_profile ) {
            $max_length = self::BUSINESS_PROFILE_BODY_MAX_LENGTH;
            $counter_id = 'sitestaffr-business-profile-counter';
        }

        printf(
            '<textarea id="%s" name="sitestaffr_settings[%s]" placeholder="%s" rows="%d" class="large-text"%s>%s</textarea>',
            esc_attr( $field_id ),
            esc_attr( $field_id ),
            esc_attr( $placeholder ),
            intval( $rows ),
            $max_length > 0 ? ' maxlength="' . intval( $max_length ) . '" data-maxlength="' . intval( $max_length ) . '"' : '',
            esc_textarea( $value )
        );

        if ( $max_length > 0 ) {
            printf(
                '<p id="%s" class="sitestaffr-char-count" data-maxlength="%d"><span class="sitestaffr-char-current">%d</span> / %d</p>',
                esc_attr( $counter_id ),
                intval( $max_length ),
                intval( strlen( $value ) ),
                intval( $max_length )
            );
        }
    }

    /**
     * Cache-bust version for an admin asset: plugin version + the file's mtime.
     *
     * Ensures CSS/JS edits bust the browser cache even within an unreleased dev version
     * (where SITESTAFFR_VERSION does not change between rebuilds). Falls back to the plugin
     * version if the file is missing.
     *
     * @param string $relative_path Path under the plugin dir (e.g. admin/css/foo.css).
     * @return string
     */
    private static function asset_version( $relative_path ) {
        $full  = SITESTAFFR_PLUGIN_DIR . ltrim( $relative_path, '/' );
        $mtime = file_exists( $full ) ? filemtime( $full ) : 0;
        return $mtime ? SITESTAFFR_VERSION . '.' . $mtime : SITESTAFFR_VERSION;
    }

    /**
     * Strip the leading SUMMARY section from a full Business Profile, returning the body.
     *
     * Mirrors the middleware's SUMMARY boundary (the section runs from the `SUMMARY` header to the
     * next ALL-CAPS header line). Used to show the body region without duplicating the summary.
     * If there is no `SUMMARY` header (legacy/edited content), the whole string is returned.
     *
     * The Detailed Profile is stored body-only (the summary lives in business_context); this also
     * defensively de-duplicates any legacy full profile on display, save, and content consumption.
     *
     * @param string $full_profile
     * @return string
     */
    public static function strip_summary_section( $full_profile ) {
        $text = trim( (string) str_replace( "\r\n", "\n", $full_profile ) );

        // Repeatedly remove a leading SUMMARY section. The loop also cleans legacy content that
        // accumulated more than one SUMMARY block (from the earlier recombine round-trip).
        $guard = 0;
        while ( '' !== $text && $guard++ < 6 ) {
            $lines = explode( "\n", $text );

            // First non-empty line — only strip if it is the SUMMARY header.
            $first = -1;
            foreach ( $lines as $i => $line ) {
                if ( '' !== trim( $line ) ) {
                    $first = $i;
                    break;
                }
            }
            if ( -1 === $first || 'SUMMARY' !== strtoupper( trim( $lines[ $first ] ) ) ) {
                break; // Already body-only (or empty).
            }

            // Body starts at the next ALL-CAPS header line after this SUMMARY.
            $count = count( $lines );
            $next  = -1;
            for ( $j = $first + 1; $j < $count; $j++ ) {
                if ( self::is_profile_header_line( $lines[ $j ] ) ) {
                    $next = $j;
                    break;
                }
            }
            if ( -1 === $next ) {
                return ''; // Summary only, no body sections.
            }
            $text = trim( implode( "\n", array_slice( $lines, $next ) ) );
            // If the remainder begins with another SUMMARY, the loop strips it too.
        }

        return $text;
    }

    /**
     * Whether a line is an ALL-CAPS profile section header (boundary marker).
     *
     * @param string $line
     * @return bool
     */
    private static function is_profile_header_line( $line ) {
        $t = trim( $line );
        return '' !== $t
            && strlen( $t ) <= 60
            && preg_match( '/[A-Z]/', $t )
            && ! preg_match( '/[a-z]/', $t )
            && preg_match( "/^[A-Z0-9 &\/'-]+$/", $t );
    }

    /**
     * Render custom greeting field with plan-based lock state.
     *
     * @since 0.14.210
     * @param array $args Field arguments.
     * @return void
     */
    public function render_custom_greeting_field( $args ) {
        $placeholder = isset( $args['placeholder'] ) ? (string) $args['placeholder'] : '';
        $value = $this->get_setting( 'custom_greeting', 'sitestaffr_settings', '' );
        $value = is_string( $value ) ? $value : '';
        $tone_value = $this->sanitize_custom_greeting_tone( $this->get_setting( 'custom_greeting_tone', 'sitestaffr_settings', self::CUSTOM_GREETING_TONE_DEFAULT ) );
        $tone_options = $this->get_custom_greeting_tone_options();
        $business_name = $this->get_setting( 'business_name', 'sitestaffr_settings', '' );
        $business_name = is_string( $business_name ) ? trim( $business_name ) : '';
        $placeholder_business_name = ! empty( $business_name ) ? $business_name : __( 'your business', 'sitestaffr' );
        $placeholder = str_replace( '[business name]', $placeholder_business_name, $placeholder );
        $current_length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
        ?>
        <input
            type="text"
            id="custom_greeting"
            name="sitestaffr_settings[custom_greeting]"
            value="<?php echo esc_attr( $value ); ?>"
            placeholder="<?php echo esc_attr( $placeholder ); ?>"
            maxlength="<?php echo esc_attr( self::CUSTOM_GREETING_MAX_LENGTH ); ?>"
            class="regular-text sitestaffr-custom-greeting-input"
            data-maxlength="<?php echo esc_attr( self::CUSTOM_GREETING_MAX_LENGTH ); ?>" />
        <p id="sitestaffr-custom-greeting-counter" class="sitestaffr-char-count" data-maxlength="<?php echo esc_attr( self::CUSTOM_GREETING_MAX_LENGTH ); ?>">
            <span class="sitestaffr-char-current"><?php echo esc_html( (string) $current_length ); ?></span> / <?php echo esc_html( (string) self::CUSTOM_GREETING_MAX_LENGTH ); ?>
        </p>
        <div class="sitestaffr-custom-greeting-tone-row">
            <label for="custom_greeting_tone" class="sitestaffr-custom-greeting-tone-label">
                <?php esc_html_e( 'Tone', 'sitestaffr' ); ?>
            </label>
            <select id="custom_greeting_tone" name="sitestaffr_settings[custom_greeting_tone]" class="sitestaffr-custom-greeting-tone-select">
                <?php foreach ( $tone_options as $tone_key => $tone_label ) : ?>
                    <option value="<?php echo esc_attr( $tone_key ); ?>" data-sample="<?php echo file_exists( SITESTAFFR_PLUGIN_DIR . 'assets/audio/greeting-tone-samples/' . $tone_key . '.mp3' ) ? '1' : '0'; ?>" <?php selected( $tone_value, $tone_key ); ?>>
                    <?php echo esc_html( $tone_label ); ?>
                </option>
            <?php endforeach; ?>
            </select>
            <button
                type="button"
                id="sitestaffr-greeting-tone-preview-btn"
                class="button button-secondary sitestaffr-greeting-tone-preview-btn"
                data-tone="<?php echo esc_attr( $tone_value ); ?>"
                aria-label="<?php esc_attr_e( 'Preview tone', 'sitestaffr' ); ?>"
                title="<?php esc_attr_e( 'Preview tone', 'sitestaffr' ); ?>">
                <span class="dashicons dashicons-controls-play" aria-hidden="true"></span>
                <span class="sitestaffr-greeting-tone-preview-text"><?php esc_html_e( 'Preview', 'sitestaffr' ); ?></span>
            </button>
        </div>
        <p class="description"><?php esc_html_e( 'Shapes how your AI agent sounds in every reply, in chat and by voice. Your own greeting above is kept as written.', 'sitestaffr' ); ?></p>
        <?php
    }

    /**
     * Render a phone input field with auto-formatting.
     *
     * @since    1.2.8
     * @param    array    $args    Field arguments.
     */
    public function render_phone_field( $args ) {
        $field_id = $args['field_id'];
        $placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';

        // Check standalone option first for business_phone, then fall back to settings array
        $value = get_option( 'sitestaffr_business_phone', '' );
        if ( empty( $value ) ) {
            $value = $this->get_setting( $field_id );
        }


        printf(
            '<input type="tel" id="%s" name="sitestaffr_settings[%s]" value="%s" placeholder="%s" class="regular-text sitestaffr-phone-input" maxlength="14" pattern="[\d\s\(\)\-]+" />',
            esc_attr( $field_id ),
            esc_attr( $field_id ),
            esc_attr( $value ),
            esc_attr( $placeholder )
        );

    }

    /**
     * Render business hours field with display/edit interface.
     *
     * @since    1.3.9
     * @param    array    $args    Field arguments.
     */
    public function render_business_hours_field( $args ) {
        $field_id = $args['field_id'];

        // Check standalone option first
        $value = get_option( 'sitestaffr_business_hours', '' );
        if ( empty( $value ) ) {
            $value = $this->get_setting( $field_id );
        }

        // Default to Standard if empty
        if ( empty( $value ) ) {
            $value = 'Mon-Fri 9am-5pm, Sat-Sun Closed';
        }

        // Include the business hours editor template
        include SITESTAFFR_PLUGIN_DIR . 'admin/views/partials/business-hours-editor.php';
    }

    /**
     * Render a select dropdown field.
     *
     * @since    1.0.0
     * @param    array    $args    Field arguments.
     */
    public function render_select_field( $args ) {
        $field_id = $args['field_id'];
        $options = isset( $args['options'] ) ? $args['options'] : array();
        $default = isset( $args['default'] ) ? $args['default'] : '';
        $description = isset( $args['description'] ) ? $args['description'] : '';

        // Use default value if setting is not set
        $value = $this->get_setting( $field_id, 'sitestaffr_settings', $default );

        // Special handling for ai_model field - default to middleware-managed model if not set
        if ( $field_id === 'ai_model' && empty( $value ) ) {
            $value = 'middleware-default';
        }

        printf(
            '<select id="%s" name="sitestaffr_settings[%s]" class="regular-text">',
            esc_attr( $field_id ),
            esc_attr( $field_id )
        );

        foreach ( $options as $option_value => $option_label ) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr( $option_value ),
                selected( $value, $option_value, false ),
                esc_html( $option_label )
            );
        }

        echo '</select>';

        // Display description if provided
        if ( ! empty( $description ) ) {
            printf(
                '<p class="description">%s</p>',
                esc_html( $description )
            );
        }
    }

    /**
     * Render realtime voice mode toggle.
     *
     * @since    0.11.60
     */
    public function render_realtime_toggle() {
        $use_realtime = get_option( 'sitestaffr_use_realtime', false );
        ?>
        <label style="display: flex; align-items: center; gap: 8px;">
            <input
                type="checkbox"
                name="sitestaffr_use_realtime"
                id="sitestaffr_use_realtime"
                value="1"
                <?php checked( $use_realtime, true ); ?>
                style="width: 20px; height: 20px; vertical-align: middle;"
            />
            <span><?php esc_html_e( 'Enable Realtime Voice (Natural AI conversations with instant responses)', 'sitestaffr' ); ?></span>
        </label>
        <p class="description" style="margin-top: 10px;">
            <?php esc_html_e( 'When enabled, conversations use low-latency voice streaming for natural back-and-forth with instant responses. When disabled, traditional text-based mode is used (slower but more stable).', 'sitestaffr' ); ?>
        </p>

        <div id="sitestaffr-realtime-status" style="margin-top: 15px; padding: 12px; background: #f0f0f1; border-left: 4px solid #2271b1; border-radius: 4px;">
            <strong><?php esc_html_e( 'Current Mode:', 'sitestaffr' ); ?></strong>
            <span id="current-mode-status" style="font-weight: bold; color: #2271b1;">
                <?php echo $use_realtime ? esc_html__( 'Realtime Voice (Fast & Natural)', 'sitestaffr' ) : esc_html__( 'Text-Based (Traditional)', 'sitestaffr' ); ?>
            </span>
        </div>

        <?php
    }

    /**
     * Render fixed widget section description.
     *
     * @since    0.11.94
     */
    public function render_fixed_widget_section() {
        echo '<p>' . esc_html__( 'Configure default settings for the fixed floating widget.', 'sitestaffr' ) . '</p>';

        // Live Preview Panel
        echo '<div class="sitestaffr-preview-panel">';
        echo '<h4>' . esc_html__( 'Live Preview', 'sitestaffr' ) . '</h4>';
        echo '<div id="sitestaffr-fixed-widget-preview"></div>';
        echo '</div>';

        // Shortcode Reference
        echo '<div class="sitestaffr-shortcode-reference">';
        echo '<h4>' . esc_html__( 'Shortcode Usage', 'sitestaffr' ) . '</h4>';
        echo '<p>' . esc_html__( 'Add the fixed widget to your site:', 'sitestaffr' ) . '</p>';
        echo '<pre><code>[sitestaffr_widget]</code></pre>';
        echo '<p>' . esc_html__( 'The settings below apply as defaults. You can override them with shortcode attributes:', 'sitestaffr' ) . '</p>';
        echo '<pre><code>[sitestaffr_widget position="bottom-left" background_color="#ff5733"]</code></pre>';
        echo '</div>';
    }

    /**
     * Render button widget section description.
     *
     * @since    0.11.94
     */
    public function render_button_widget_section() {
        echo '<p>' . esc_html__( 'Configure default settings for the inline button widget.', 'sitestaffr' ) . '</p>';

        // Live Preview Panel
        echo '<div class="sitestaffr-preview-panel">';
        echo '<h4>' . esc_html__( 'Live Preview', 'sitestaffr' ) . '</h4>';
        echo '<div id="sitestaffr-button-widget-preview"></div>';
        echo '</div>';

        // Shortcode Reference
        echo '<div class="sitestaffr-shortcode-reference">';
        echo '<h4>' . esc_html__( 'Shortcode Usage', 'sitestaffr' ) . '</h4>';
        echo '<p>' . esc_html__( 'Add a button widget to any page or post:', 'sitestaffr' ) . '</p>';
        echo '<pre><code>[sitestaffr_button]</code></pre>';
        echo '<p>' . esc_html__( 'The settings below apply as defaults. You can override them with shortcode attributes:', 'sitestaffr' ) . '</p>';
        echo '<pre><code>[sitestaffr_button text="Call Now" background_color="#ff5733" icon="phone"]</code></pre>';
        echo '<p>' . esc_html__( 'Available icons: microphone, phone, chat, none', 'sitestaffr' ) . '</p>';
        echo '</div>';
    }

    /**
     * Render Advanced Settings section description.
     *
     * @since    0.12.18
     */
    public function render_advanced_section() {
        echo '<p>' . esc_html__( 'Experimental features for advanced users. Use with caution.', 'sitestaffr' ) . '</p>';
    }

    /**
     * Render Fragment System toggle field.
     *
     * @since    0.12.18
     * @param    array    $args    Field arguments.
     */
    public function render_fragment_toggle_field( $args ) {
        $enabled = get_option( 'sitestaffr_enable_fragments', false );

        printf(
            '<label><input type="checkbox" id="sitestaffr_enable_fragments" name="sitestaffr_enable_fragments" value="1" %s /> %s</label>',
            checked( $enabled, true, false ),
            esc_html__( 'Enable fragment-based prompt system', 'sitestaffr' )
        );

        echo '<p class="description">';
        esc_html_e( 'This experimental feature sends smaller, context-relevant prompts instead of the full prompt on every turn. This can reduce AI response latency by 20-30% but is still in testing. If you notice any drop in conversation quality, disable this setting.', 'sitestaffr' );
        echo '</p>';

        // Show warning if constant override is active
        if ( defined( 'SITESTAFFR_ENABLE_FRAGMENTS' ) ) {
            $constant_value = SITESTAFFR_ENABLE_FRAGMENTS ? 'enabled' : 'disabled';
            echo '<p class="description" style="color: #d63638; font-weight: 600;">';
            printf(
                // translators: %s: the constant value (enabled or disabled).
                esc_html__( 'Note: This setting is currently overridden by the SITESTAFFR_ENABLE_FRAGMENTS constant in wp-config.php (set to %s).', 'sitestaffr' ),
                esc_html( $constant_value )
            );
            echo '</p>';
        }
    }

    /**
     * Render a text field for widget settings.
     *
     * @since    0.11.94
     * @param    array    $args    Field arguments.
     */
    public function render_widget_text_field( $args ) {
        $field_id = $args['field_id'];
        $default = isset( $args['default'] ) ? $args['default'] : '';
        $description = isset( $args['description'] ) ? $args['description'] : '';

        $value = $this->get_setting( $field_id, 'sitestaffr_widget_settings', $default );

        printf(
            '<input type="text" id="%s" name="sitestaffr_widget_settings[%s]" value="%s" class="regular-text" />',
            esc_attr( $field_id ),
            esc_attr( $field_id ),
            esc_attr( $value )
        );

        if ( ! empty( $description ) ) {
            printf( '<p class="description">%s</p>', esc_html( $description ) );
        }
    }

    /**
     * Render a select field for widget settings.
     *
     * @since    0.11.94
     * @param    array    $args    Field arguments.
     */
    public function render_widget_select_field( $args ) {
        $field_id = $args['field_id'];
        $options = isset( $args['options'] ) ? $args['options'] : array();
        $default = isset( $args['default'] ) ? $args['default'] : '';
        $description = isset( $args['description'] ) ? $args['description'] : '';

        // Get first option as default if no default specified
        if ( empty( $default ) && ! empty( $options ) ) {
            $default = key( $options );
        }

        $value = $this->get_setting( $field_id, 'sitestaffr_widget_settings', $default );

        printf(
            '<select id="%s" name="sitestaffr_widget_settings[%s]" class="regular-text">',
            esc_attr( $field_id ),
            esc_attr( $field_id )
        );

        foreach ( $options as $option_value => $option_label ) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr( $option_value ),
                selected( $value, $option_value, false ),
                esc_html( $option_label )
            );
        }

        echo '</select>';

        if ( ! empty( $description ) ) {
            printf( '<p class="description">%s</p>', esc_html( $description ) );
        }
    }

    /**
     * Render a color field for widget settings.
     *
     * @since    0.11.94
     * @param    array    $args    Field arguments.
     */
    public function render_widget_color_field( $args ) {
        $field_id = $args['field_id'];
        $default = isset( $args['default'] ) ? $args['default'] : '#0073aa';
        $description = isset( $args['description'] ) ? $args['description'] : '';

        $value = $this->get_setting( $field_id, 'sitestaffr_widget_settings', $default );

        printf(
            '<input type="text" id="%s" name="sitestaffr_widget_settings[%s]" value="%s" class="sitestaffr-color-field" data-default-color="%s" />',
            esc_attr( $field_id ),
            esc_attr( $field_id ),
            esc_attr( $value ),
            esc_attr( $default )
        );

        if ( ! empty( $description ) ) {
            printf( '<p class="description">%s</p>', esc_html( $description ) );
        }
    }

    /**
     * Render a checkbox field for widget settings.
     *
     * @since    0.11.94
     * @param    array    $args    Field arguments.
     */
    public function render_widget_checkbox_field( $args ) {
        $field_id = $args['field_id'];
        $label = isset( $args['label'] ) ? $args['label'] : '';
        $description = isset( $args['description'] ) ? $args['description'] : '';

        $value = $this->get_setting( $field_id, 'sitestaffr_widget_settings', false );

        printf(
            '<label><input type="checkbox" id="%s" name="sitestaffr_widget_settings[%s]" value="1" %s /> %s</label>',
            esc_attr( $field_id ),
            esc_attr( $field_id ),
            checked( $value, true, false ),
            esc_html( $label )
        );

        if ( ! empty( $description ) ) {
            printf( '<p class="description">%s</p>', esc_html( $description ) );
        }
    }

    /**
     * Sanitize widget settings before saving.
     *
     * @since    0.11.94
     * @param    array    $input    The settings to sanitize.
     * @return   array              Sanitized settings.
     */
    public function sanitize_widget_settings( $input ) {
        $sanitized = array();
        $sanitize_px_radius = static function( $raw_value, $fallback_px ) {
            $radius_int = intval( $raw_value );
            if ( $radius_int < 0 || $radius_int > 200 ) {
                return $fallback_px;
            }
            return $radius_int . 'px';
        };

        // AI Voice Setting (applies to both widget types)
        if ( isset( $input['ai_voice'] ) ) {
            // Valid voice options (13 total)
            $valid_voices = array(
                'marin', 'cedar', // Recommended
                'alloy', 'ash', 'coral', 'echo', 'fable', 'nova', 'onyx', 'sage', 'shimmer', // Standard
                'ballad', 'verse' // Premium
            );
            $sanitized['ai_voice'] = in_array( $input['ai_voice'], $valid_voices, true )
                ? $input['ai_voice']
                : 'marin'; // Default to marin (recommended)
        }

        // Widget Mode (fixed widget)
        $valid_modes = array( 'voice', 'text', 'both' );
        if ( isset( $input['mode'] ) && in_array( $input['mode'], $valid_modes, true ) ) {
            $sanitized['mode'] = $input['mode'];
        }

        // Button Mode (button widget)
        if ( isset( $input['button_mode'] ) && in_array( $input['button_mode'], $valid_modes, true ) ) {
            $sanitized['button_mode'] = $input['button_mode'];
        }

        // Fixed Widget Auto-Display
        if ( isset( $input['fixed_auto_display'] ) ) {
            $sanitized['fixed_auto_display'] = ! empty( $input['fixed_auto_display'] );
        }

        // Glow, per widget type. The switch turns it on for any style (#377); Neon turns
        // the switch on when picked.
        // Both are guarded by isset() so that saving one section cannot write a
        // value into the other — ajax_save_widget_section() posts only its own
        // fields and array_merge()s the result over the stored option, so a key
        // invented here for the untouched section overwrites what is saved.
        foreach ( array( 'fixed', 'button' ) as $glow_section ) {
            if ( isset( $input[ $glow_section . '_glow' ] ) ) {
                $sanitized[ $glow_section . '_glow' ] = (bool) $input[ $glow_section . '_glow' ];
            }

            $color_key = $glow_section . '_glow_color';
            if ( isset( $input[ $color_key ] ) ) {
                $sanitized[ $color_key ] = sanitize_hex_color( $input[ $color_key ] );
            }

            $strength_key = $glow_section . '_glow_strength';
            if ( isset( $input[ $strength_key ] ) ) {
                $sanitized[ $strength_key ] = max( 0, min( 100, intval( $input[ $strength_key ] ) ) );
            }

            // The icon's own glow (#317); 0 is a real value, meaning no icon glow.
            $icon_strength_key = $glow_section . '_icon_glow_strength';
            if ( isset( $input[ $icon_strength_key ] ) ) {
                $sanitized[ $icon_strength_key ] = max( 0, min( 100, intval( $input[ $icon_strength_key ] ) ) );
            }

            // Neon moved from a standalone toggle to a style preset. The preset is
            // authoritative from the moment one is saved, so the legacy boolean is
            // retired here rather than left to linger — otherwise a site that had
            // the old toggle on could never switch neon OFF by choosing another
            // preset, because is_neon_enabled() still honors the flag on read.
            if ( isset( $input[ $glow_section . '_preset' ] ) ) {
                $sanitized[ $glow_section . '_neon_style' ] = false;
            }
        }

        // Active visual preset per widget (presets-row UI state).
        foreach ( array( 'fixed_preset', 'button_preset' ) as $preset_key ) {
            if ( isset( $input[ $preset_key ] ) ) {
                $sanitized[ $preset_key ] = sanitize_key( $input[ $preset_key ] );
            }
        }

        // "Use my brand color" per section (SiteStaffr_Brand). isset()-guarded like the
        // glow: an unset key means "decide from whether it already matches the brand",
        // so a save of the other section must not invent a value for this one.
        foreach ( array( 'fixed_brand_follow', 'button_brand_follow' ) as $follow_key ) {
            if ( isset( $input[ $follow_key ] ) ) {
                $sanitized[ $follow_key ] = rest_sanitize_boolean( $input[ $follow_key ] );
            }
        }

        // Chat window: one set of controls for the whole widget (panel + chooser),
        // not per section, so it is sanitized by its own isset()-driven function
        // rather than being spread across the fixed/button blocks below. A whole-form
        // save must still keep these keys, so this runs here too, not only in the
        // per-section AJAX path (see ajax_save_widget_section()).
        $sanitized = array_merge( $sanitized, SiteStaffr_Widget_Settings_Provider::sanitize_chat_style( $input ) );
        $sanitized = array_merge( $sanitized, SiteStaffr_Panel_Look::sanitize( $input ) );

        // Fixed Widget Settings
        // 'phone', 'headset' and 'chat' are no longer offered in the dropdown but stay
        // valid here. Dropping a name from this list does not just hide it — it silently
        // resets every site still using it the next time anything else on the screen is
        // saved. Retiring an option and deleting it are different decisions.
        // The filled set is what the picker offers (#707); the older names stay valid for the sites
        // still showing them. An unknown or missing name keeps the stored icon rather than resetting it.
        // The owner's own file arrives through ajax_launcher_icon(), but update_option() runs the whole
        // option back through here, so it is cleaned here too, on every save. `custom` needs a file.
        $stored_widget     = get_option( 'sitestaffr_widget_settings', array() );
        $stored_widget     = is_array( $stored_widget ) ? $stored_widget : array();
        $valid_fixed_icons = array_merge( array_keys( SiteStaffr_Launcher_Icon::FILLED ), array( 'sitestaffr' ), SiteStaffr_Launcher_Icon::LEGACY );
        if ( isset( $input['fixed_icon_svg'] ) ) {
            $sanitized['fixed_icon_svg'] = is_string( $input['fixed_icon_svg'] ) ? SiteStaffr_Launcher_Icon::sanitize_svg( $input['fixed_icon_svg'] ) : '';
        }
        $has_custom_svg = isset( $sanitized['fixed_icon_svg'] ) ? '' !== $sanitized['fixed_icon_svg'] : ! empty( $stored_widget['fixed_icon_svg'] );
        if ( $has_custom_svg ) {
            $valid_fixed_icons[] = 'custom';
        }
        $stored_icon             = isset( $stored_widget['fixed_icon'] ) && in_array( $stored_widget['fixed_icon'], $valid_fixed_icons, true ) ? $stored_widget['fixed_icon'] : SiteStaffr_Launcher_Icon::DEFAULT_ICON;
        $sanitized['fixed_icon'] = isset( $input['fixed_icon'] ) && in_array( $input['fixed_icon'], $valid_fixed_icons, true ) ? $input['fixed_icon'] : $stored_icon;

        if ( isset( $input['fixed_icon_bg'] ) ) {
            $sanitized['fixed_icon_bg'] = rest_sanitize_boolean( $input['fixed_icon_bg'] );
        }

        if ( isset( $input['fixed_icon_size'] ) ) {
            $icon_size_int = intval( $input['fixed_icon_size'] );
            $sanitized['fixed_icon_size'] = ( $icon_size_int >= 12 && $icon_size_int <= 80 ) ? $icon_size_int . 'px' : '24px';
        }

        if ( isset( $input['fixed_background_color'] ) ) {
            $sanitized['fixed_background_color'] = sanitize_hex_color( $input['fixed_background_color'] );
        }

        if ( isset( $input['fixed_icon_color'] ) ) {
            $sanitized['fixed_icon_color'] = sanitize_hex_color( $input['fixed_icon_color'] );
        }

        if ( isset( $input['fixed_hover_icon_color'] ) ) {
            $sanitized['fixed_hover_icon_color'] = sanitize_hex_color( $input['fixed_hover_icon_color'] );
        }

        if ( isset( $input['fixed_tooltip_text'] ) ) {
            $sanitized['fixed_tooltip_text'] = sanitize_text_field( $input['fixed_tooltip_text'] );
        }
        if ( isset( $input['fixed_tooltip_behavior'] ) ) {
            $allowed_behaviors = array( 'off', 'auto', 'hover', 'always' );
            $sanitized['fixed_tooltip_behavior'] = in_array( $input['fixed_tooltip_behavior'], $allowed_behaviors, true ) ? $input['fixed_tooltip_behavior'] : 'auto';
        }
        if ( isset( $input['fixed_tooltip_position'] ) ) {
            $sanitized['fixed_tooltip_position'] = in_array( $input['fixed_tooltip_position'], array( 'top', 'bottom' ), true ) ? $input['fixed_tooltip_position'] : 'top';
        }

        if ( isset( $input['fixed_hover_background_color'] ) ) {
            $sanitized['fixed_hover_background_color'] = sanitize_hex_color( $input['fixed_hover_background_color'] );
        }

        if ( isset( $input['fixed_size'] ) ) {
            $size_int = intval( $input['fixed_size'] );
            $sanitized['fixed_size'] = ( $size_int > 0 ) ? $size_int . 'px' : '60px';
        }

        if ( isset( $input['fixed_border_radius_top'] ) ) {
            $sanitized['fixed_border_radius_top'] = $sanitize_px_radius( $input['fixed_border_radius_top'], '20px' );
        }

        if ( isset( $input['fixed_border_radius_right'] ) ) {
            $sanitized['fixed_border_radius_right'] = $sanitize_px_radius( $input['fixed_border_radius_right'], '20px' );
        }

        if ( isset( $input['fixed_border_radius_bottom'] ) ) {
            $sanitized['fixed_border_radius_bottom'] = $sanitize_px_radius( $input['fixed_border_radius_bottom'], '20px' );
        }

        if ( isset( $input['fixed_border_radius_left'] ) ) {
            $sanitized['fixed_border_radius_left'] = $sanitize_px_radius( $input['fixed_border_radius_left'], '0px' );
        }

        if ( isset( $input['fixed_border_radius_locked'] ) ) {
            $sanitized['fixed_border_radius_locked'] = ! empty( $input['fixed_border_radius_locked'] );
        }

        // Fixed Widget Border Style
        if ( isset( $input['fixed_border_style'] ) ) {
            $valid_border_styles = array( 'none', 'solid', 'dashed', 'dotted', 'double' );
            $sanitized['fixed_border_style'] = in_array( $input['fixed_border_style'], $valid_border_styles, true )
                ? $input['fixed_border_style']
                : 'none';
        }

        // Fixed Widget Border Width
        if ( isset( $input['fixed_border_width'] ) ) {
            $fixed_bw_int = absint( $input['fixed_border_width'] );
            $sanitized['fixed_border_width'] = min( $fixed_bw_int, 10 ) . 'px';
        }

        // Fixed Widget Border Color
        if ( isset( $input['fixed_border_color'] ) ) {
            $sanitized['fixed_border_color'] = sanitize_hex_color( $input['fixed_border_color'] );
        }

        // Legacy fallback support for older single-value radius setting.
        if ( isset( $input['fixed_border_radius'] ) ) {
            $legacy_fixed_radius = $sanitize_px_radius( $input['fixed_border_radius'], '20px' );
            $sanitized['fixed_border_radius'] = $legacy_fixed_radius;

            if ( ! isset( $input['fixed_border_radius_top'] ) ) {
                $sanitized['fixed_border_radius_top'] = $legacy_fixed_radius;
            }
            if ( ! isset( $input['fixed_border_radius_right'] ) ) {
                $sanitized['fixed_border_radius_right'] = $legacy_fixed_radius;
            }
            if ( ! isset( $input['fixed_border_radius_bottom'] ) ) {
                $sanitized['fixed_border_radius_bottom'] = $legacy_fixed_radius;
            }
            if ( ! isset( $input['fixed_border_radius_left'] ) ) {
                $sanitized['fixed_border_radius_left'] = $legacy_fixed_radius;
            }
        }

        // Button Widget Settings
        if ( isset( $input['button_text'] ) ) {
            $sanitized['button_text'] = sanitize_text_field( $input['button_text'] );
        }

        if ( isset( $input['button_background_color'] ) ) {
            $sanitized['button_background_color'] = sanitize_hex_color( $input['button_background_color'] );
        }

        if ( isset( $input['button_hover_background'] ) ) {
            $sanitized['button_hover_background'] = sanitize_hex_color( $input['button_hover_background'] );
        }

        if ( isset( $input['button_text_color'] ) ) {
            $sanitized['button_text_color'] = sanitize_hex_color( $input['button_text_color'] );
        }

        if ( isset( $input['button_icon_color'] ) ) {
            $sanitized['button_icon_color'] = sanitize_hex_color( $input['button_icon_color'] );
        }

        if ( isset( $input['button_hover_icon_color'] ) ) {
            $sanitized['button_hover_icon_color'] = sanitize_hex_color( $input['button_hover_icon_color'] );
        }

        if ( isset( $input['button_tooltip_text'] ) ) {
            $sanitized['button_tooltip_text'] = sanitize_text_field( $input['button_tooltip_text'] );
        }
        if ( isset( $input['button_tooltip_always_show'] ) ) {
            $sanitized['button_tooltip_always_show'] = ! empty( $input['button_tooltip_always_show'] );
        }

        if ( isset( $input['button_border_radius_top'] ) ) {
            $sanitized['button_border_radius_top'] = $sanitize_px_radius( $input['button_border_radius_top'], '80px' );
        }

        if ( isset( $input['button_border_radius_right'] ) ) {
            $sanitized['button_border_radius_right'] = $sanitize_px_radius( $input['button_border_radius_right'], '80px' );
        }

        if ( isset( $input['button_border_radius_bottom'] ) ) {
            $sanitized['button_border_radius_bottom'] = $sanitize_px_radius( $input['button_border_radius_bottom'], '80px' );
        }

        if ( isset( $input['button_border_radius_left'] ) ) {
            $sanitized['button_border_radius_left'] = $sanitize_px_radius( $input['button_border_radius_left'], '80px' );
        }

        if ( isset( $input['button_border_radius_locked'] ) ) {
            $sanitized['button_border_radius_locked'] = ! empty( $input['button_border_radius_locked'] );
        }

        // Legacy fallback support for older single-value radius setting.
        if ( isset( $input['button_border_radius'] ) ) {
            $legacy_button_radius = $sanitize_px_radius( $input['button_border_radius'], '80px' );
            $sanitized['button_border_radius'] = $legacy_button_radius;

            if ( ! isset( $input['button_border_radius_top'] ) ) {
                $sanitized['button_border_radius_top'] = $legacy_button_radius;
            }
            if ( ! isset( $input['button_border_radius_right'] ) ) {
                $sanitized['button_border_radius_right'] = $legacy_button_radius;
            }
            if ( ! isset( $input['button_border_radius_bottom'] ) ) {
                $sanitized['button_border_radius_bottom'] = $legacy_button_radius;
            }
            if ( ! isset( $input['button_border_radius_left'] ) ) {
                $sanitized['button_border_radius_left'] = $legacy_button_radius;
            }
        }

        if ( isset( $input['button_icon'] ) ) {
            $valid_icons = array( 'typing', 'bubble', 'sparkle', 'waveform', 'microphone', 'sitestaffr', 'none', 'chat', 'headset', 'phone' );
            $sanitized['button_icon'] = in_array( $input['button_icon'], $valid_icons, true )
                ? $input['button_icon']
                : 'typing';
        }

        if ( isset( $input['button_icon_position'] ) ) {
            $valid_positions = array( 'left', 'right' );
            $sanitized['button_icon_position'] = in_array( $input['button_icon_position'], $valid_positions, true )
                ? $input['button_icon_position']
                : 'left';
        }

        // Icon Size
        if ( isset( $input['button_icon_size'] ) ) {
            $icon_size_int = intval( $input['button_icon_size'] );
            $sanitized['button_icon_size'] = ( $icon_size_int > 0 ) ? $icon_size_int . 'px' : '18px';
        }

        // Font Size
        if ( isset( $input['button_font_size'] ) ) {
            $font_size_int = intval( $input['button_font_size'] );
            $sanitized['button_font_size'] = ( $font_size_int > 0 ) ? $font_size_int . 'px' : '16px';
        }

        // Font Weight
        if ( isset( $input['button_font_weight'] ) ) {
            $valid_weights = array( '400', '500', '600', '700' );
            $sanitized['button_font_weight'] = in_array( $input['button_font_weight'], $valid_weights, true )
                ? $input['button_font_weight']
                : '600';
        }

        // Text Transform
        if ( isset( $input['button_text_transform'] ) ) {
            $valid_transforms = array( 'none', 'uppercase', 'lowercase', 'capitalize' );
            $sanitized['button_text_transform'] = in_array( $input['button_text_transform'], $valid_transforms, true )
                ? $input['button_text_transform']
                : 'none';
        }

        // Fill Toggle (off = border-only, #367)
        if ( isset( $input['button_fill'] ) ) {
            $sanitized['button_fill'] = (bool) $input['button_fill'];
        }

        // Gradient Toggle
        if ( isset( $input['button_gradient'] ) ) {
            $sanitized['button_gradient'] = (bool) $input['button_gradient'];
        }

        // Gradient End Color
        if ( isset( $input['button_gradient_end'] ) ) {
            $sanitized['button_gradient_end'] = sanitize_hex_color( $input['button_gradient_end'] );
        }

        // Border Width
        if ( isset( $input['button_border_width'] ) ) {
            $border_width_int = intval( $input['button_border_width'] );
            $sanitized['button_border_width'] = ( $border_width_int >= 0 ) ? $border_width_int . 'px' : '0px';
        }

        // Border Color
        if ( isset( $input['button_border_color'] ) ) {
            $sanitized['button_border_color'] = sanitize_hex_color( $input['button_border_color'] );
        }

        // Button Border Style
        if ( isset( $input['button_border_style'] ) ) {
            $valid_border_styles = array( 'none', 'solid', 'dashed', 'dotted', 'double' );
            $sanitized['button_border_style'] = in_array( $input['button_border_style'], $valid_border_styles, true )
                ? $input['button_border_style']
                : 'solid';
        }

        // Box Shadow Toggle
        if ( isset( $input['button_box_shadow'] ) ) {
            $sanitized['button_box_shadow'] = (bool) $input['button_box_shadow'];
        }

        // Shadow Color
        if ( isset( $input['button_shadow_color'] ) ) {
            $sanitized['button_shadow_color'] = sanitize_text_field( $input['button_shadow_color'] );
        }

        // Shadow Blur
        if ( isset( $input['button_shadow_blur'] ) ) {
            $shadow_blur_int = intval( $input['button_shadow_blur'] );
            $sanitized['button_shadow_blur'] = ( $shadow_blur_int >= 0 ) ? $shadow_blur_int . 'px' : '10px';
        }

        // Shadow Offset
        if ( isset( $input['button_shadow_offset'] ) ) {
            $shadow_offset_int = intval( $input['button_shadow_offset'] );
            $sanitized['button_shadow_offset'] = ( $shadow_offset_int >= 0 ) ? $shadow_offset_int . 'px' : '4px';
        }

        // Padding X
        if ( isset( $input['button_padding_x'] ) ) {
            $padding_x_int = intval( $input['button_padding_x'] );
            $sanitized['button_padding_x'] = ( $padding_x_int >= 0 ) ? $padding_x_int . 'px' : '24px';
        }

        // Padding Y
        if ( isset( $input['button_padding_y'] ) ) {
            $padding_y_int = intval( $input['button_padding_y'] );
            $sanitized['button_padding_y'] = ( $padding_y_int >= 0 ) ? $padding_y_int . 'px' : '12px';
        }

        // Full Width Toggle
        if ( isset( $input['button_full_width'] ) ) {
            $sanitized['button_full_width'] = (bool) $input['button_full_width'];
        }

        // Hover Animation
        if ( isset( $input['button_hover_animation'] ) ) {
            $valid_animations = array( 'none', 'scale', 'glow', 'pulse' );
            $sanitized['button_hover_animation'] = in_array( $input['button_hover_animation'], $valid_animations, true )
                ? $input['button_hover_animation']
                : 'none';
        }

        // Listening Text
        if ( isset( $input['button_listening_text'] ) ) {
            $sanitized['button_listening_text'] = sanitize_text_field( $input['button_listening_text'] );
        }

        // Listening Color
        if ( isset( $input['button_listening_color'] ) ) {
            $sanitized['button_listening_color'] = sanitize_hex_color( $input['button_listening_color'] );
        }

        return $sanitized;
    }

    /**
     * Display the main admin page.
     *
     * @since    1.0.0
     */
    public function display_admin_page() {
        $sitestaffr_admin_view_query_service = new SiteStaffr_Admin_View_Query_Service();
        include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-dashboard.php';
    }

    /**
     * Display the calls page (all calls table view).
     *
     * Renders the dashboard in calls-list mode to avoid brittle redirect-only behavior.
     *
     * @since    0.9.94
     */
    public function display_calls_page() {
        $sitestaffr_default_view = 'all';
        $sitestaffr_admin_view_query_service = new SiteStaffr_Admin_View_Query_Service();
        include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-dashboard.php';
    }

    /**
     * Display the settings page.
     *
     * @since    1.0.0
     */
    public function display_settings_page() {
        include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-settings.php';
    }

    /**
     * Display the widget settings page.
     *
     * @since    0.11.94
     */
    public function display_widget_settings_page() {
        include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-widget-settings.php';
    }


    /**
     * Display the AI Knowledge page.
     *
     * @since 1.7.0
     */
    public function display_knowledge_page() {
        require_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-knowledge.php';
    }

    /**
     * Display the My AI Agent page.
     *
     * @since 1.17.0
     */
    public function display_my_agent_page() {
        require_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-my-agent.php';
    }

    /**
     * Display the diagnostics page.
     *
     * DEVELOPER ONLY: This page is for SiteStaffr support team internal use.
     * Business owners should NOT have access to token metrics and internal diagnostics.
     *
     * @since    0.7.1
     * @updated  0.11.56 - Added developer-only access control
     */
    public function display_diagnostics_page() {
        // Guard — prevent direct URL access when diagnostics files are not present.
        if ( ! file_exists( SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-diagnostics.php' ) ) {
            wp_die( esc_html__( 'This page is not available.', 'sitestaffr' ) );
        }

        // Check user capability
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sitestaffr' ) );
        }

        include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-diagnostics.php';
    }

    /**
     * Display the usage dashboard page.
     *
     * @since    1.0.0
     */
    public function display_usage_dashboard() {
        $sitestaffr_admin_view_query_service = new SiteStaffr_Admin_View_Query_Service();
        include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-usage-dashboard.php';
    }

    /**
     * Display the setup wizard.
     *
     * @since    1.0.0
     */
    public function display_setup_wizard() {
        include_once SITESTAFFR_PLUGIN_DIR . 'admin/views/admin-setup-wizard.php';
    }


    /**
     * AJAX handler: dismiss the global low balance alert.
     *
     * Stores the current remaining minutes in user meta so the alert
     * stays hidden until the balance is replenished (purchase/renewal)
     * and drops low again.
     *
     * @since 0.14.158
     */
    public function ajax_dismiss_low_balance_alert() {
        check_ajax_referer( 'sitestaffr_low_balance_dismiss', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
            return;
        }

        $user_id         = get_current_user_id();
        $alert_level_raw = isset( $_POST['alert_level'] ) ? sanitize_key( wp_unslash( $_POST['alert_level'] ) ) : '';
        $allowed_levels  = array( 'warning', 'low', 'critical', 'exhausted', SiteStaffr_Free_Plan::NOTICE_LEVEL, SiteStaffr_Free_Plan::NOTICE_LEVEL_CAP );
        $dismissed_level = in_array( $alert_level_raw, $allowed_levels, true ) ? $alert_level_raw : '';
        // The balance alerts come back after a day; the Free notice stays closed until the month resets.
        $dismissed_until = SiteStaffr_Free_Plan::dismiss_until( $dismissed_level, SiteStaffr_Billing_State::get_cache(), time() );

        // Store expiry timestamp.
        update_user_meta( $user_id, 'sitestaffr_alert_dismissed_until', $dismissed_until );
        if ( '' !== $dismissed_level ) {
            update_user_meta( $user_id, 'sitestaffr_alert_dismissed_level', $dismissed_level );
        } else {
            delete_user_meta( $user_id, 'sitestaffr_alert_dismissed_level' );
        }

        wp_send_json_success();
    }

    /**
     * AJAX handler to save wizard settings.
     *
     * @since    1.0.0
     */
    public function ajax_save_wizard() {

        // Verify nonce — dies automatically on failure.
        check_ajax_referer( 'sitestaffr_setup_wizard', 'nonce' );

        // Verify capability.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'sitestaffr' ) ) );
            return;
        }

        $wizard_complete_raw = '0';
        if ( isset( $_POST['wizard_complete'] ) ) {
            $wizard_complete_raw = sanitize_text_field( wp_unslash( $_POST['wizard_complete'] ) );
        }
        $is_final_wizard_save = 1 === absint( $wizard_complete_raw );

        // Get existing settings (preserve any existing API keys, etc.)
        $settings = get_option( 'sitestaffr_settings', array() );

        if ( ! is_array( $settings ) ) {
            $settings = array();
        }

        // Ultra-minimal registration: ONLY business_name is required
        $settings['business_name'] = isset( $_POST['business_name'] ) ? sanitize_text_field( wp_unslash( $_POST['business_name'] ) ) : '';

        // Validate business_name is not empty
        if ( empty( $settings['business_name'] ) ) {
            SiteStaffr_Logger::legacy( 'SiteStaffr: Business name is empty - validation failed' );
            wp_send_json_error( array( 'message' => __( 'Business name is required.', 'sitestaffr' ) ) );
            return;
        }

        SiteStaffr_Found_Via::save_from_post( $_POST );

        // Optional fields - PRESERVE existing values if not posted (they may have been saved earlier by ajax_save_enhancement)
        // Business description - check standalone option first, then settings array
        $business_description_raw = isset( $_POST['business_description'] ) ? wp_unslash( $_POST['business_description'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated/sanitized below.
        if ( ! empty( $business_description_raw ) ) {
            if ( strlen( sanitize_textarea_field( $business_description_raw ) ) > self::BUSINESS_DESCRIPTION_MAX_LENGTH ) {
                wp_send_json_error( array(
                    'message' => sprintf(
                        /* translators: %d is the max business description length */
                        __( 'Business description is too long. Maximum %d characters.', 'sitestaffr' ),
                        self::BUSINESS_DESCRIPTION_MAX_LENGTH
                    ),
                ) );
                return;
            }

            $description_result = $this->sanitize_business_description( $business_description_raw );
            $business_description = $description_result['value'];
            self::save_business_description_option( $business_description );
            $settings['business_context'] = $business_description;
        } else {
            // Preserve existing value from standalone option or settings array
            $existing_desc = get_option( 'sitestaffr_business_description', '' );
            if ( ! empty( $existing_desc ) ) {
                $settings['business_context'] = $existing_desc;
            } elseif ( isset( $settings['business_context'] ) ) {
                // Keep existing value in settings array
                // (no action needed, already in $settings)
            }
        }

        // Business hours - validate before saving
        $business_hours_raw = isset( $_POST['business_hours'] ) ? sanitize_text_field( wp_unslash( $_POST['business_hours'] ) ) : '';
        if ( ! empty( $business_hours_raw ) ) {
            $business_hours = $business_hours_raw;
            $validation = $this->validate_business_hours( $business_hours );

            if ( $validation['valid'] ) {
                SiteStaffr_Business_Hours::apply_to( $validation['sanitized'], $settings );
            } else {
                SiteStaffr_Logger::legacy( 'SiteStaffr: Validation failed for business hours from wizard: ' . $validation['error'] );
                // Don't save invalid hours - will preserve existing value below
            }
        } else {
            // Preserve existing value from standalone option or settings array
            $existing_hours = get_option( 'sitestaffr_business_hours', '' );
            if ( ! empty( $existing_hours ) ) {
                $settings['business_hours'] = $existing_hours;
            } elseif ( isset( $settings['business_hours'] ) ) {
                // Keep existing value in settings array
                // (no action needed, already in $settings)
            }
        }

        // Business phone - check standalone option first, then settings array
        $business_phone_raw = isset( $_POST['business_phone_step1'] ) ? sanitize_text_field( wp_unslash( $_POST['business_phone_step1'] ) ) : '';
        if ( ! empty( $business_phone_raw ) ) {
            $business_phone = $business_phone_raw;
            update_option( 'sitestaffr_business_phone', $business_phone );
            $settings['business_phone'] = $business_phone;
        } else {
            // Preserve existing value from standalone option or settings array
            $existing_phone = get_option( 'sitestaffr_business_phone', '' );
            if ( ! empty( $existing_phone ) ) {
                $settings['business_phone'] = $existing_phone;
            } elseif ( isset( $settings['business_phone'] ) ) {
                // Keep existing value in settings array
                // (no action needed, already in $settings)
            }
        }
        // Business email — save from wizard, preserve existing on intermediate saves
        $business_email_raw = isset( $_POST['business_email'] ) ? sanitize_email( wp_unslash( $_POST['business_email'] ) ) : '';
        if ( ! empty( $business_email_raw ) ) {
            $business_email = $business_email_raw;
            update_option( 'sitestaffr_account_email', $business_email );
            $settings['notification_email'] = $business_email;
        } else {
            // Preserve existing: account email → current notification_email → WP admin email
            $existing_email = get_option( 'sitestaffr_account_email', '' );
            if ( ! empty( $existing_email ) ) {
                $settings['notification_email'] = $existing_email;
            } elseif ( ! isset( $settings['notification_email'] ) || empty( $settings['notification_email'] ) ) {
                $settings['notification_email'] = get_option( 'admin_email' );
            }
        }

        // Mark setup as complete only when explicitly finishing the wizard.
        if ( $is_final_wizard_save ) {
            $settings['setup_complete']      = true;
            $settings['setup_completed_at']  = current_time( 'mysql' );
        }

        // Update settings - update_option returns false if value unchanged, which is OK
        $update_result = update_option( 'sitestaffr_settings', $settings );

        // Verify save by reading back and checking business_name
        $saved_settings = get_option( 'sitestaffr_settings', array() );
        $name_matches = isset( $saved_settings['business_name'] ) &&
                        ! empty( $saved_settings['business_name'] ) &&
                        $saved_settings['business_name'] === $settings['business_name'];

        if ( $name_matches ) {

            if ( $is_final_wizard_save ) {
                // Set standalone setup completion flag (prevents blocking on next page load)
                update_option( 'sitestaffr_setup_completed', true );

                /**
                 * Fires when the setup wizard has been completed and settings saved.
                 *
                 * @since 1.31.0
                 */
                do_action( 'sitestaffr_setup_wizard_completed' );
            }

            wp_send_json_success(
                array(
                    'message' => $is_final_wizard_save
                        ? __( 'Settings saved successfully.', 'sitestaffr' )
                        : __( 'Step saved successfully.', 'sitestaffr' ),
                )
            );
        } else {
            SiteStaffr_Logger::legacy( 'SiteStaffr: Setup wizard failed to save settings - business_name mismatch or not found' );

            wp_send_json_error( array(
                'message' => __( 'Failed to save settings. Please try again.', 'sitestaffr' ),
            ) );
        }
    }

    /**
     * AJAX handler to reset training counter
     *
     * @since    1.0.0
     */
    public function ajax_reset_training_counter() {

        // Use the same nonce as other training functions
        if ( ! check_ajax_referer( 'sitestaffr_train_ai', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed', 'sitestaffr' ) ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized access', 'sitestaffr' ) ) );
            return;
        }

        // Reset the training counter to 0 (meaning 10 available)
        $current_month = gmdate( 'Y-m' );
        $option_name   = 'sitestaffr_training_updates_' . $current_month;

        $result = update_option( $option_name, 0 );

        if ( $result || get_option( $option_name ) == 0 ) {
            wp_send_json_success( array(
                'message'   => __( 'Training counter reset to 10/10 successfully', 'sitestaffr' ),
                'remaining' => 10,
            ) );
        } else {
            wp_send_json_error( array( 'message' => __( 'Failed to reset training counter', 'sitestaffr' ) ) );
        }
    }

    /**
     * AJAX handler: register site with middleware before wizard Step 3.
     *
     * Ensures the middleware has valid credentials for description generation.
     *
     * @since 1.7.0
     */
    public function ajax_wizard_register_site() {
        check_ajax_referer( 'sitestaffr_setup_wizard', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
            return;
        }

        // Skip if already registered — avoids redundant middleware round-trip.
        if ( SiteStaffr_Site_Registration::is_registered() ) {
            wp_send_json_success( array( 'registered' => true ) );
            return;
        }

        // register_site() returns true on success, false on failure.
        $result = SiteStaffr_Site_Registration::register_site();

        if ( ! $result ) {
            // Say why, in plain words (#339): a site SiteStaffr cannot reach needs a different fix
            // from a server that cannot reach SiteStaffr.
            $failure = SiteStaffr_Site_Registration::get_last_failure();
            if ( SiteStaffr_Site_Registration::FAILURE_ALREADY_CONNECTED === $failure ) {
                // Plain text fallback. The wizard shows the full notice, with the support link and site address (#302).
                $message = __( 'This site was connected to SiteStaffr before, so we need to reconnect it on our side. Contact support@sitestaffr.com and we will fix it within one business day.', 'sitestaffr' );
            } elseif ( SiteStaffr_Site_Registration::FAILURE_BOT_CHALLENGE === $failure ) {
                // Plain text fallback. The wizard shows the full notice, with what to allow and the support link (#479).
                $message = __( "Your host's bot protection is blocking SiteStaffr. Your site is public, but your host showed SiteStaffr a security check instead of your site. Contact support@sitestaffr.com and we will sort it out with your host.", 'sitestaffr' );
            } elseif ( SiteStaffr_Site_Registration::FAILURE_SITE_UNREACHABLE === $failure ) {
                $message = __( 'SiteStaffr could not reach your site to confirm it is yours. To connect, your site must be open to the public. Local sites, staging sites behind a password, sites in maintenance mode, and sites behind a firewall that blocks bots cannot connect. Make your site public, then reload this page and try again.', 'sitestaffr' );
            } elseif ( SiteStaffr_Site_Registration::FAILURE_CONNECTION === $failure ) {
                $message = __( 'Your site could not reach SiteStaffr. Ask your host to allow outgoing connections from your site, then reload this page and try again.', 'sitestaffr' );
            } else {
                $message = __( 'We could not connect your site. Please reload this page and try again.', 'sitestaffr' );
            }
            $response = array( 'message' => $message, 'reason' => $failure );
            if ( SiteStaffr_Site_Registration::FAILURE_BOT_CHALLENGE === $failure ) {
                $response['allow'] = SiteStaffr_Site_Registration::get_bot_wall_allow();
            }
            wp_send_json_error( $response );
        }

        wp_send_json_success( array( 'registered' => true ) );
    }

}
