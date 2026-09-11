<?php
/**
 * Plugin Name: SiteStaffr
 * Plugin URI: https://sitestaffr.com
 * Description: AI chat and voice agent for WordPress. Visitors can type or talk, your agent answers from your own website content, and every conversation is saved with a transcript, a summary, and suggested follow-up.
 * Version: 1.53.18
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
define( 'SITESTAFFR_VERSION', '1.53.18' );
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
 * This site's canonical URL — the one identity we report to SiteStaffr (#267).
 *
 * NEVER use `site_url()` / `get_site_url()` / `home_url()` for anything the middleware
 * will see. They pass `$scheme = null` to `set_url_scheme()`, which rewrites the scheme
 * per request as `is_ssl() ? 'https' : 'http'`. Behind a TLS-terminating proxy or load
 * balancer that does not set `$_SERVER['HTTPS']`, `is_ssl()` is false for SOME requests
 * — so the same site reports `https://` from one context and `http://` from another,
 * depending on which PHP request happens to be running.
 *
 * That instability is the root cause of middleware #212: registrations are keyed by the
 * full URL including scheme, so the `http://` form never matched the site's own
 * `https://` registration, authentication silently fell back to the global shared
 * secret, and `requirePerSiteAuth` returned 403. Production saw 500 such fallbacks in
 * 7 days across two real customer sites, every one of them `http://`. Voice failed
 * separately and more loudly, because the middleware's `validateSiteUrl` rejects
 * `http://` for a public host (middleware #215).
 *
 * It also broke two things entirely inside this plugin, which the audit turned up:
 *   - the REST API mints a JWT `site_id` and later validates it against a freshly
 *     computed one, so a token issued on an https request failed on an http request;
 *   - the widget embeds `$site_id` in rendered HTML, which is page-cached, so a cached
 *     page can serve an `http://` identity indefinitely.
 *
 * The scheme therefore comes from the STORED site address, which WordPress does not
 * recompute. Host and path still come from `site_url()` so that multisite, subdirectory
 * installs and a `WP_SITEURL` override all keep working — only the scheme is pinned.
 *
 * `get_option( 'siteurl' )` returns the database row even when `wp-config.php` defines
 * `WP_SITEURL`, while `site_url()` honours the constant. Taking the scheme from one and
 * the host from the other would report a scheme the site never serves, so the constant
 * wins when it is set.
 *
 * Introduced for #267. No @since version: 1.53.17 was already being cut from other work
 * when this landed, so naming a version here would have been a guess — and a wrong
 * @since is worse than none, because it is the one line nobody re-checks.
 *
 * @return string Scheme-stable site URL, no trailing slash.
 */
function sitestaffr_canonical_site_url() {
	$stored = ( defined( 'WP_SITEURL' ) && WP_SITEURL ) ? WP_SITEURL : get_option( 'siteurl' );

	if ( is_string( $stored ) && 0 === stripos( $stored, 'http://' ) ) {
		$scheme = 'http';
	} elseif ( is_string( $stored ) && 0 === stripos( $stored, 'https://' ) ) {
		$scheme = 'https';
	} else {
		// No stored address to read (an install mid-setup, or a filtered empty option).
		// Falling back to the request is the behavior this function exists to avoid, so
		// prefer https: over-reporting https for a genuinely http site is a registration
		// the middleware tolerates via its http/https twin lookup (middleware #212),
		// whereas an unstable answer is the bug itself.
		$scheme = 'https';
	}

	return site_url( '', $scheme );
}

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
