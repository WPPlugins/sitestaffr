<?php
/**
 * Plugin Name: SiteStaffr
 * Plugin URI: https://sitestaffr.com
 * Description: AI chat and voice agent for WordPress. Visitors can type or talk, your agent answers from your own website content, and every conversation is saved with a transcript, a summary, and suggested follow-up.
 * Version: 1.87.1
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
define( 'SITESTAFFR_VERSION', '1.87.1' );
define( 'SITESTAFFR_DAILY_GEN_LIMIT', 10 );

/**
 * Plugin directory path.
 */
define( 'SITESTAFFR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * The files this file cannot boot without, mapped to the class each must define.
 *
 * WordPress replaces a plugin by deleting the destination and copying the new files in, and
 * it restores the previous version the same non-atomic way when that fails. Neither step is
 * a transaction: a host that runs out of quota or execution time mid-copy leaves a directory
 * that is part one version and part another. On 2026-09-14 that took a production site down
 * with "Class SiteStaffr_Updater not found" — the package was intact and signature-verified,
 * the INSTALL was what did not finish.
 *
 * A bare `require` of a missing file is an E_COMPILE_ERROR, which no `try` can catch, so the
 * only defense is to look before requiring. That is what this list is for.
 *
 * This is the INNER of two checks, and it is the one that cannot be skipped: it covers the
 * handful of files this file requires directly, it needs no manifest, and it therefore still
 * works in a source checkout. The whole-tree check below covers everything deeper, but only
 * on a built zip. Neither subsumes the other.
 *
 * @since 1.53.19
 */
$_sitestaffr_boot_files = array(
	'includes/class-sitestaffr-logger.php'      => 'SiteStaffr_Logger',
	'includes/class-sitestaffr-page-language.php' => 'SiteStaffr_Page_Language',
	'includes/class-sitestaffr-buttons.php'     => 'SiteStaffr_Buttons',
	'includes/class-sitestaffr-form-fields.php' => 'SiteStaffr_Form_Fields',
	'includes/class-sitestaffr-forms.php'       => 'SiteStaffr_Forms',
	'includes/class-sitestaffr.php'             => 'SiteStaffr',
	// Empty class name = check the file is there, but never assert it loaded. The
	// deactivator is required inside the is_admin() branch below and legitimately does not
	// load on a front-end request; asserting it would take the site inert on every page view.
	'includes/class-sitestaffr-deactivator.php' => '',
);

/**
 * Report a half-written installation to whoever can fix it, and load nothing.
 *
 * Deliberately does NOT deactivate the plugin. Auto-deactivating on a check that could ever
 * misfire would silently switch the product off for a paying customer, and a plugin that is
 * merely inert can be repaired by reinstalling over it. Staying active and visible is the
 * recoverable failure; turning itself off is not.
 *
 * @since 1.53.19
 *
 * @param string[] $broken Plugin-relative paths that are missing or unloadable.
 * @return void
 */
function sitestaffr_report_broken_install( $broken ) {
	add_action(
		'admin_notices',
		function () use ( $broken ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			// A wholesale failure can name every file in the plugin, so show enough to
			// diagnose and count the rest. A notice that fills the screen gets dismissed.
			$shown     = array_slice( $broken, 0, 10 );
			$remaining = count( $broken ) - count( $shown );

			echo '<div class="notice notice-error"><p><strong>'
				. esc_html__( 'SiteStaffr could not start.', 'sitestaffr' )
				. '</strong> '
				. esc_html__( 'Some of its files are missing or incomplete, which usually means an update or restore did not finish. Reinstalling the plugin over the top will repair it — your settings and conversations are stored in the database and are not affected.', 'sitestaffr' )
				// Escape each path, THEN join with the markup. Escaping the joined string
				// would have escaped the separators too and printed the tags as text.
				. '</p><p><code>' . implode( '</code>, <code>', array_map( 'esc_html', $shown ) ) . '</code>';

			if ( $remaining > 0 ) {
				printf(
					/* translators: %d: number of additional missing files not listed. */
					' ' . esc_html( _n( 'and %d more file.', 'and %d more files.', $remaining, 'sitestaffr' ) ),
					(int) $remaining
				);
			}

			echo '</p></div>';
		}
	);
}

// Presence check first, because `require` on an absent file cannot be recovered from.
// Zero-length counts as absent: an interrupted write leaves the inode with nothing in it,
// and that is precisely the state `file_exists()` used to wave through.
$_sitestaffr_broken = array();
foreach ( $_sitestaffr_boot_files as $_sitestaffr_rel => $_sitestaffr_class ) {
	$_sitestaffr_path = SITESTAFFR_PLUGIN_DIR . $_sitestaffr_rel;
	if ( ! is_readable( $_sitestaffr_path ) || ! filesize( $_sitestaffr_path ) ) {
		$_sitestaffr_broken[] = $_sitestaffr_rel;
	}
}
unset( $_sitestaffr_rel, $_sitestaffr_class, $_sitestaffr_path );

if ( $_sitestaffr_broken ) {
	sitestaffr_report_broken_install( $_sitestaffr_broken );
	return;
}

/**
 * Whole-tree integrity check, against the manifest the build writes.
 *
 * The list above only covers what THIS file requires. It cannot cover the rest:
 * `class-sitestaffr.php` pulls in around forty more, and there are ~89 further `require`
 * sites spread across twenty-odd files, many of them lazy calls inside methods. Guarding
 * each one individually would be a sweep across the whole codebase that the next new
 * `require` would immediately fall out of. Asking "is the directory complete?" once is both
 * cheaper and harder to forget.
 *
 * Absent manifest = skip, deliberately. A git checkout has no manifest, and a developer
 * working from source must never be told their install is broken.
 *
 * Cost: the sweep is ~200 stat calls, so it runs only when the fingerprint below says the
 * files may have changed, not on every request. The fingerprint pairs the version with this
 * file's mtime because a FAILED update rolls back to the version it started from — keying on
 * the version alone would return to an already-verified value and skip the check at exactly
 * the moment it is needed. WordPress rewrites files on restore, so the mtime moves even when
 * the version does not.
 *
 * @since 1.53.19
 */
$_sitestaffr_manifest = SITESTAFFR_PLUGIN_DIR . 'includes/file-manifest.php';

if ( is_readable( $_sitestaffr_manifest ) ) {
	$_sitestaffr_fingerprint = SITESTAFFR_VERSION . ':' . (int) filemtime( __FILE__ );

	if ( get_site_transient( 'sitestaffr_integrity' ) !== $_sitestaffr_fingerprint ) {
		$_sitestaffr_broken = array();
		$_sitestaffr_listed = array();

		// The direct-download build lists its own files (the updater) in a second manifest, so
		// that file-manifest.php stays identical to the WordPress.org copy scanners compare.
		foreach ( array( 'includes/file-manifest.php', 'includes/file-manifest-direct.php' ) as $_sitestaffr_list ) {
			if ( ! is_readable( SITESTAFFR_PLUGIN_DIR . $_sitestaffr_list ) ) {
				continue;
			}

			// A manifest cut off mid-copy is a parse error, which would end every request
			// instead of reporting the partial install it is.
			try {
				$_sitestaffr_entries = require SITESTAFFR_PLUGIN_DIR . $_sitestaffr_list;
			} catch ( \Throwable $e ) {
				$_sitestaffr_entries = null;
			}

			if ( ! is_array( $_sitestaffr_entries ) ) {
				$_sitestaffr_broken[] = $_sitestaffr_list;
				continue;
			}

			$_sitestaffr_listed = array_merge( $_sitestaffr_listed, $_sitestaffr_entries );
		}
		unset( $_sitestaffr_list, $_sitestaffr_entries );

		foreach ( $_sitestaffr_listed as $_sitestaffr_rel ) {
			$_sitestaffr_path = SITESTAFFR_PLUGIN_DIR . $_sitestaffr_rel;
			if ( ! is_readable( $_sitestaffr_path ) || ! filesize( $_sitestaffr_path ) ) {
				$_sitestaffr_broken[] = $_sitestaffr_rel;
			}
		}
		unset( $_sitestaffr_rel, $_sitestaffr_path, $_sitestaffr_listed );

		if ( $_sitestaffr_broken ) {
			sitestaffr_report_broken_install( $_sitestaffr_broken );
			return;
		}

		// Verified. Record the fingerprint so the next request pays one option read instead
		// of another ~200 stats. No expiry: the fingerprint itself is the invalidation, and
		// a timed one would only decide how long a broken install stays invisible.
		set_site_transient( 'sitestaffr_integrity', $_sitestaffr_fingerprint );
	}

	unset( $_sitestaffr_fingerprint );

	// Belt and braces for the one case the mtime cannot see: a restore that preserves
	// timestamps. An update is the only moment this tree changes, so re-check after one.
	add_action(
		'upgrader_process_complete',
		function () {
			delete_site_transient( 'sitestaffr_integrity' );
		}
	);
}

unset( $_sitestaffr_manifest, $_sitestaffr_broken );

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
require SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-page-language.php';
require SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-buttons.php';

/**
 * Guided Forms — the field type library and the form records buttons point at.
 *
 * Loaded on the front end too: the shortcode renders the card from the resolved form, and the
 * signed payload is assembled from it.
 */
require SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-form-fields.php';
require SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-forms.php';

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr.php';

/**
 * Everything above is present and non-empty, but that is not the same as loaded.
 *
 * A file can survive the presence check and still define nothing — the production failure was
 * exactly this shape, an updater file that `file_exists()` approved and that then had no class
 * in it. Asking the class loader is the only check that actually means "usable".
 *
 * @since 1.53.19
 */
$_sitestaffr_broken = array();
foreach ( $_sitestaffr_boot_files as $_sitestaffr_rel => $_sitestaffr_class ) {
	if ( '' !== $_sitestaffr_class && ! class_exists( $_sitestaffr_class ) ) {
		$_sitestaffr_broken[] = $_sitestaffr_rel;
	}
}
unset( $_sitestaffr_rel, $_sitestaffr_class, $_sitestaffr_boot_files );

if ( $_sitestaffr_broken ) {
	sitestaffr_report_broken_install( $_sitestaffr_broken );
	return;
}
unset( $_sitestaffr_broken );

/**
 * Self-hosted updates — direct-download builds only.
 *
 * SITESTAFFR_SELF_UPDATE is defined by includes/direct-build.php, which scripts/build-dist.sh
 * --direct generates and the WordPress.org zip never contains, because guideline 8 forbids
 * self-updating outside the directory. It is a separate file rather than a line in this one
 * so that this file is byte-identical in both zips: security scanners compare every file with
 * the WordPress.org copy and report any difference to the owner as a modified plugin (#846).
 *
 * Registered in every context on purpose. WP-Cron is what usually refreshes the update
 * transient, and cron is not is_admin(), so gating this on the admin screen would mean the
 * offer was never written and never shown. The HTTP call is still bounded: only the write
 * path may fetch, and it is behind a 12 hour transient.
 *
 * @since 1.42.7
 */
$_sitestaffr_direct_build = SITESTAFFR_PLUGIN_DIR . 'includes/direct-build.php';
if ( is_readable( $_sitestaffr_direct_build ) && filesize( $_sitestaffr_direct_build ) ) {
    // A marker cut off mid-copy means no self-update this request, never a fatal.
    try {
        require_once $_sitestaffr_direct_build;
    } catch ( \Throwable $e ) {
        unset( $e );
    }
}
unset( $_sitestaffr_direct_build );

if ( defined( 'SITESTAFFR_SELF_UPDATE' ) && SITESTAFFR_SELF_UPDATE ) {
    // Guarded rather than bare-required: the constant and the file are injected by the build
    // as a pair, and a fatal here would white-screen every site running the build. It also
    // means another plugin loading earlier cannot take the site down by defining the constant
    // on a build that has no updater in it.
    //
    // The presence check and the class check are BOTH load-bearing, and the second one is the
    // lesson from 2026-09-14. `file_exists()` alone shipped here from 1.42.7 and answered the
    // wrong question: it confirms a file is on disk, not that requiring it produced anything.
    // A partial install left this file present and classless, the guard waved it through, and
    // `SiteStaffr_Updater::init()` took down a production site. Updates are not load-bearing —
    // skipping them costs a customer nothing until the next release, so failing silently here
    // is strictly better than failing loudly.
    $_sitestaffr_updater = SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-updater.php';
    if ( is_readable( $_sitestaffr_updater ) && filesize( $_sitestaffr_updater ) ) {
        require_once $_sitestaffr_updater;
        if ( class_exists( 'SiteStaffr_Updater' ) ) {
            SiteStaffr_Updater::init();
        }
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
