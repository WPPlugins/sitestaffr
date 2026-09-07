<?php
/**
 * Plugin Name: SiteStaffr
 * Plugin URI: https://sitestaffr.com
 * Description: AI chat and voice agent for WordPress. Visitors can type or talk, your agent answers from your own website content, and every conversation is saved with a transcript, a summary, and suggested follow-up.
 * Version: 1.53.15
 * Author: SiteStaffr
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sitestaffr
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 *
 * @package SiteStaffr
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
    die;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound

/**
 * Current plugin version.
 */
define( 'SITESTAFFR_VERSION', '1.53.15' );
define( 'SITESTAFFR_DAILY_GEN_LIMIT', 10 );

/**
 * Plugin directory path.
 */
define( 'SITESTAFFR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Dev-mode: auto-enabled on local environments (localhost, 127.0.0.1, .local).
 * Can also be explicitly set in wp-config.php.
 */
if ( ! defined( 'SITESTAFFR_DEV_MODE' ) ) {
	$__host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	define(
		'SITESTAFFR_DEV_MODE',
		in_array( $__host, array( 'localhost', '127.0.0.1', '::1' ), true )
		|| substr( $__host, -6 ) === '.local'
		|| substr( $__host, -5 ) === '.test'
	);
	unset( $__host );
}

/**
 * Plugin directory URL.
 */
define( 'SITESTAFFR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Middleware URL for voice session API and site registration.
 *
 * Loaded from database (set during plugin activation). Falls back to default
 * if not yet configured. Storing in the database avoids exposing infrastructure
 * details in source code and allows URL changes without a plugin update.
 *
 * @since 0.11.59
 */
$_sitestaffr_mw_url = get_option( 'sitestaffr_middleware_url', '' );
if ( empty( $_sitestaffr_mw_url ) ) {
	$_sitestaffr_mw_url = get_option( 'phoneease_middleware_url', 'https://phoneease-middleware-375589245036.us-central1.run.app' );
}
// Fix bad URL from early rebrand (Cloud Run service is still phoneease-middleware).
$_sitestaffr_mw_url = str_replace( 'sitestaffr-middleware-', 'phoneease-middleware-', $_sitestaffr_mw_url );
define( 'SITESTAFFR_MIDDLEWARE_URL', $_sitestaffr_mw_url );
unset( $_sitestaffr_mw_url );

/**
 * Billing cutover flag.
 *
 * Phase 5+: when true, read billing display state from middleware-backed cache.
 * Keep false until cache sync validation is complete.
 *
 * @since 0.14.10
 */
if ( ! defined( 'SITESTAFFR_BILLING_CUTOVER' ) ) {
	define( 'SITESTAFFR_BILLING_CUTOVER', true );
}

/**
 * The code that runs during plugin activation.
 */
function activate_sitestaffr() {
    require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-activator.php';
    require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-auth-token.php';
    require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-site-registration.php';
    SiteStaffr_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 */
function deactivate_sitestaffr() {
    require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-deactivator.php';
    SiteStaffr_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'activate_sitestaffr' );
register_deactivation_hook( __FILE__, 'deactivate_sitestaffr' );

if ( is_admin() ) {
    require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-deactivator.php';
    SiteStaffr_Deactivator::register_admin_warning_hooks();
}

/**
 * Centralized logger with redaction + environment gating.
 */
require SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-logger.php';

/**
 * Named button records — styling, instructions and recap routing per button.
 *
 * Loaded in every context, not just admin: the shortcode resolves presets on the front end.
 */
require SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-buttons.php';

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr.php';

/**
 * Self-hosted updates — direct-download builds only.
 *
 * SITESTAFFR_SELF_UPDATE is injected at build time by scripts/build-dist.sh --direct and is
 * never present in the WordPress.org zip, because guideline 8 forbids self-updating outside
 * the directory.
 *
 * Registered in every context on purpose. WP-Cron is what usually refreshes the update
 * transient, and cron is not is_admin(), so gating this on the admin screen would mean the
 * offer was never written and never shown. The HTTP call is still bounded: only the write
 * path may fetch, and it is behind a 12 hour transient.
 *
 * @since 1.42.7
 */
if ( defined( 'SITESTAFFR_SELF_UPDATE' ) && SITESTAFFR_SELF_UPDATE ) {
    // file_exists rather than a bare require: the constant and the file are injected by the
    // build as a pair, and a fatal here would white-screen every site running the build. It
    // also means another plugin loading earlier cannot take the site down by defining the
    // constant on a build that has no updater in it.
    $_sitestaffr_updater = SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-updater.php';
    if ( file_exists( $_sitestaffr_updater ) ) {
        require_once $_sitestaffr_updater;
        SiteStaffr_Updater::init();
    }
    unset( $_sitestaffr_updater );
}

/**
 * Begins execution of the plugin.
 *
 * @since 1.0.0
 */
function run_sitestaffr() {
    $plugin = new SiteStaffr();
    $plugin->run();
}

run_sitestaffr();

// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
