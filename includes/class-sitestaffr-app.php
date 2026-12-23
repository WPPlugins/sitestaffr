<?php
/**
 * The SiteStaffr App's front door (workspace #67, plugin #653, task P2): who may do what on each
 * request, the locked page, the code screen and the tokenless entry, in front of
 * SiteStaffr_Leads_Page.
 *
 * The rules (Mario, 2026-11-02: customer details are never readable by anyone who only has the
 * link; second security review, findings 1, 5, 9, 10):
 *
 * - Every GET of a link URL returns the same locked page, byte for byte, whatever the cookie. It
 *   shows only the agent's status and the last seven days' counts (SiteStaffr_Leads_Page::
 *   locked_data()), and posts `open` by itself.
 * - `open` answers a pass holder (a grant) or a logged-in admin with a 303 to the same address plus
 *   `v=<time>.<nonce>.<hmac>`, keyed by the grant's secret (or the admin's session). Data renders
 *   only at a `v` URL whose proof matches this request's cookie; anywhere else the locked page.
 *   A cache that ignores no-store and Vary (Cloudflare Cache Everything) can then only ever store
 *   the locked page under a shared address, and a data page under an address nobody else can mint.
 * - Every POST action is on SiteStaffr_App_Access::ACTIONS; reads and changes carry app_csrf.
 * - Every pass-gated request made with a grant, page loads included, checks that the grant's email
 *   is still on Who can sign in (cached ten minutes). When the middleware cannot answer, reads keep
 *   working while the last yes is under 24 hours old; changes are refused.
 * - The tokenless address (`?sitestaffr_app=1&tab=…`, in owner email footers) returns one page to
 *   everyone: it posts `open` by itself and offers "Email me the app link". It never offers a code.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_App {

	/** The tabs a tokenless address may name (the four tabs and the Emails screen, P4 to P8). */
	const TABS = array( 'home', 'leads', 'agent', 'account', 'emails' );

	/** Query parameters `open` and a confirmed code carry over to the data URL. */
	const KEEP = array( 'tab', 'view', 'lead', 'done', 'filter', 'q', 'more', 'cycle', 'format' );

	/** How long one `v` proof opens data. Past it the page locks and opens again by itself. */
	const VIEW_TTL = 43200;

	/** The signer check's answer is reused this long. */
	const SIGNER_TTL = 600;

	/** With the middleware down, reads keep working this long after the last yes. */
	const SIGNER_GRACE = 86400;

	/** "Email me the app link", per site per day. */
	const EMAIL_LINK_PER_DAY = 3;

	/** @var array<string,callable> */
	private static $handlers = array();

	/** @var bool */
	private static $booted = false;

	/** @var array|null */
	private static $access = null;

	/** @var string The `v` this request renders with, '' while locked. */
	private static $view = '';

	/** Registers every action's handler. Later tasks replace their not_yet() entries with register(). */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		self::register( 'send_code', array( __CLASS__, 'handle_send_code' ) );
		self::register( 'verify_code', array( __CLASS__, 'handle_verify_code' ) );
		self::register( 'open', array( __CLASS__, 'handle_open' ) );
		self::register( 'email_link', array( __CLASS__, 'handle_email_link' ) );
		foreach ( array( 'followed_up', 'undo_followed_up', 'toggle_handled' ) as $action ) {
			self::register(
				$action,
				function () use ( $action ) {
					SiteStaffr_Leads_Page::handle_read_action( $action );
				}
			);
		}
		// Account → Phones and computers (P7): Remove, and "Stop on this phone" ending a pass's own.
		self::register( 'end_grant', array( __CLASS__, 'handle_end_grant' ) );
		self::register( 'remove_device', array( __CLASS__, 'handle_remove_device' ) );
		self::register( 'remove_all_devices', array( __CLASS__, 'handle_remove_all_devices' ) );
		// Passkeys (P9, plugin #688): unlock from the locked page, set up right after a code.
		self::register( 'passkey_options', array( __CLASS__, 'handle_passkey_options' ) );
		self::register( 'passkey_unlock', array( __CLASS__, 'handle_passkey_unlock' ) );
		self::register( 'passkey_setup', array( __CLASS__, 'handle_passkey_setup' ) );
		// Agent (P6): hours, facts and instructions, missed questions, Read again.
		require_once __DIR__ . '/class-sitestaffr-app-agent.php';
		foreach ( SiteStaffr_App_Agent::handlers() as $action => $handler ) {
			self::register( $action, $handler );
		}
		// Emails (P8, plugin #658): every change to who gets the notification emails.
		self::register( 'save_emails', array( 'SiteStaffr_App_Emails', 'handle_save' ) );
		// Health data terms (plugin #765): Account → Health data terms.
		require_once __DIR__ . '/class-sitestaffr-app-health-terms.php';
		foreach ( SiteStaffr_App_Health_Terms::handlers() as $action => $handler ) {
			self::register( $action, $handler );
		}
		// Reset the App link (P3, plugin #588): Account → Reset the App link, then the team tap.
		self::register( 'reset_link', array( __CLASS__, 'handle_reset_link' ) );
		self::register( 'send_link_team', array( __CLASS__, 'handle_send_link_team' ) );
		// save_emails stays here as the fallback for a request that runs without the Emails class loaded.
		if ( ! isset( self::$handlers['save_emails'] ) ) {
			self::register( 'save_emails', array( __CLASS__, 'not_yet' ) );
		}
	}

	/**
	 * Sets an action's handler. Only actions on the list can have one.
	 *
	 * @param string   $action  App action.
	 * @param callable $handler Runs once the action is decided `ok`; it ends the request.
	 */
	public static function register( $action, $handler ) {
		if ( '' !== SiteStaffr_App_Access::kind( $action ) && is_callable( $handler ) ) {
			self::$handlers[ $action ] = $handler;
		}
	}

	/** @return array<string,callable> For tests: every action with a handler. */
	public static function handlers() {
		return self::$handlers;
	}

	/** The answer for an action whose task has not shipped. */
	public static function not_yet() {
		self::refuse( 404, __( 'Not here yet', 'sitestaffr' ), __( 'This part of the app is on its way.', 'sitestaffr' ) );
	}

	/**
	 * What this request sees of the link, the link epochs and the pass generation, read once and
	 * before any pass is checked. Every App entry calls it first (access(), and
	 * SiteStaffr_Leads_Page::maybe_render() before the link path's own pass check).
	 *
	 * A reset moves the epoch first, then writes the new link, then rotates the pass generation.
	 * Read before the pass, none of these can be newer than the pass check: a request that sees the
	 * new link finds its old pass dead, and a link it signs carries the epoch from before the reset,
	 * so the reset ends it (plugin #723: review N2 and third review finding 1). A pass this request
	 * issues is stamped with the old generation, so a reset that lands meanwhile ends it too.
	 */
	public static function pin_request() {
		SiteStaffr_App_Grants::snapshot();
		if ( class_exists( 'SiteStaffr_Magic_Link' ) ) { // Always loaded in the plugin; not in every unit test.
			SiteStaffr_Magic_Link::load_epochs();
		}
		SiteStaffr_Leads::stored_token();
	}

	/**
	 * Who this request is: resolve() for the link token in the URL, the grant cookie and a
	 * WordPress admin. Once per request.
	 *
	 * @return array
	 */
	public static function access() {
		if ( null === self::$access ) {
			self::pin_request();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential being checked.
			$token        = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
			self::$access = SiteStaffr_App_Access::resolve(
				'' !== $token && SiteStaffr_Leads::verify_token( $token ),
				SiteStaffr_App_Grants::from_request(),
				is_user_logged_in() && current_user_can( 'manage_options' )
			);
		}
		return self::$access;
	}

	/** Forgets this request's answers: a new request, in tests. */
	public static function reset_request_state() {
		self::$access = null;
		self::$view   = '';
		SiteStaffr_App_Grants::reset_request_state();
	}

	/**
	 * Whether an action may run.
	 *
	 * @param string     $action App action.
	 * @param array      $access access().
	 * @param array|null $grant  The request's grant.
	 * @param array      $post   The submitted fields.
	 * @return string ok | needs_code | bad_csrf | unknown_action | forbidden
	 */
	public static function decide( $action, array $access, $grant, array $post ) {
		$kind = SiteStaffr_App_Access::kind( $action );
		if ( '' === $kind ) {
			return 'unknown_action';
		}
		if ( ! SiteStaffr_App_Access::allowed( $action, $access ) ) {
			return 'public' !== $kind && ! empty( $access['link'] ) ? 'needs_code' : 'forbidden';
		}
		if ( 'public' === $kind ) {
			return 'ok';
		}
		// The link token in the URL is the secret, so asking for or confirming a code needs nothing
		// else. Everything else, and an unlock without the token, rides on a cookie: app_csrf.
		if ( 'unlock' === $kind && ! empty( $access['link'] ) ) {
			// No token here, so another site must not post a code or a passkey answer into this
			// browser (security review, P9 finding 3). The headers leave the page itself unchanged.
			return self::same_site_post() ? 'ok' : 'forbidden';
		}
		$sent = isset( $post['app_csrf'] ) && is_string( $post['app_csrf'] ) ? $post['app_csrf'] : '';
		if ( '' === $sent ) {
			return 'bad_csrf';
		}
		if ( ! empty( $access['has_grant'] ) && is_array( $grant ) && isset( $grant['id'] ) && SiteStaffr_App_Grants::verify_csrf( $grant['id'], $action, $sent ) ) {
			return 'ok';
		}
		// enroll and own are a grant's own business; an admin nonce never stands in for one.
		if ( ! empty( $access['admin'] ) && in_array( $kind, array( 'unlock', 'read', 'change' ), true ) && wp_verify_nonce( $sent, 'sitestaffr_app_' . $action ) ) {
			return 'ok';
		}
		return 'bad_csrf';
	}

	/**
	 * Whether this POST came from this site's own pages, as far as the browser says: a cross-site
	 * Sec-Fetch-Site, or an Origin on another host, is refused. A browser that sends neither passes.
	 *
	 * @return bool
	 */
	public static function same_site_post() {
		$site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? strtolower( (string) $_SERVER['HTTP_SEC_FETCH_SITE'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared to fixed values only.
		if ( '' !== $site ) {
			return in_array( $site, array( 'same-origin', 'none' ), true );
		}
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) $_SERVER['HTTP_ORIGIN'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only its host is compared.
		// The App's no-referrer policy makes a browser send "null" even for its own forms; one this
		// old (no Sec-Fetch-Site, e.g. Safari before 16.4) is let in as if it sent nothing.
		if ( '' === $origin || 'null' === $origin ) {
			return true;
		}
		$host = wp_parse_url( $origin, PHP_URL_HOST );
		return is_string( $host ) && strtolower( $host ) === strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) );
	}

	/**
	 * The app_csrf value this request's forms carry for an action.
	 *
	 * @param string $action App action.
	 * @return string '' when the request has neither a grant nor an admin.
	 */
	public static function csrf_value( $action ) {
		$access = self::access();
		$grant  = SiteStaffr_App_Grants::from_request();
		if ( $grant ) {
			return SiteStaffr_App_Grants::csrf( $grant['id'], $action );
		}
		return ! empty( $access['admin'] ) ? wp_create_nonce( 'sitestaffr_app_' . $action ) : '';
	}

	/**
	 * The hidden input every pass-gated form prints.
	 *
	 * @param string $action App action.
	 * @return string
	 */
	public static function csrf_field( $action ) {
		return '<input type="hidden" name="app_csrf" value="' . esc_attr( self::csrf_value( $action ) ) . '">';
	}

	/* ---------------------------------------------------------------------------------------------
	 * The `v` proof in data URLs.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * The key only this request's pass holder has: the grant cookie's secret, else the admin's
	 * session. '' for anyone else.
	 *
	 * @param string $secret A grant secret to use instead of the cookie's (right after issuing one).
	 * @return string
	 */
	private static function view_key( $secret = '' ) {
		if ( '' === $secret ) {
			$secret = SiteStaffr_App_Grants::request_secret();
		}
		if ( '' !== $secret ) {
			return 'grant|' . $secret;
		}
		return self::admin_key();
	}

	/** The admin's key: the user and this login session, so a proof dies with the session. */
	private static function admin_key() {
		$access = self::access();
		if ( empty( $access['admin'] ) ) {
			return '';
		}
		$session = function_exists( 'wp_get_session_token' ) ? (string) wp_get_session_token() : '';
		return 'admin|' . get_current_user_id() . '|' . $session . '|' . wp_salt( 'auth' );
	}

	/**
	 * A fresh proof for this pass holder.
	 *
	 * @param string   $secret A grant secret just issued, else the cookie's.
	 * @param int|null $now    Clock, for tests.
	 * @return string '' without a pass.
	 */
	public static function mint_view( $secret = '', $now = null ) {
		$key = self::view_key( $secret );
		if ( '' === $key ) {
			return '';
		}
		$now   = null === $now ? time() : (int) $now;
		$nonce = bin2hex( random_bytes( 8 ) );
		return $now . '.' . $nonce . '.' . self::view_mac( $key, $now, $nonce );
	}

	/**
	 * Whether a `v` value was minted by this request's pass holder and is still young.
	 *
	 * @param mixed    $value The `v` parameter.
	 * @param int|null $now   Clock, for tests.
	 * @return bool
	 */
	public static function verify_view( $value, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{1,12})\.([0-9a-f]{16})\.([0-9a-f]{64})\z/', $value, $m ) ) {
			return false;
		}
		$at = (int) $m[1];
		if ( $at > $now + 60 || $now - $at > self::VIEW_TTL ) {
			return false;
		}
		$secret = SiteStaffr_App_Grants::request_secret();
		$keys   = array( '' !== $secret ? 'grant|' . $secret : '', self::admin_key() );
		foreach ( array_filter( $keys ) as $key ) {
			if ( hash_equals( self::view_mac( $key, $at, $m[2] ), $m[3] ) ) {
				return true;
			}
		}
		return false;
	}

	private static function view_mac( $key, $at, $nonce ) {
		$token = SiteStaffr_Leads::stored_token();
		return hash_hmac( 'sha256', 'sitestaffr_app_view|' . $token . '|' . $at . '|' . $nonce, $key );
	}

	/** The `v` this request renders with, '' while locked. */
	public static function current_view() {
		return self::$view;
	}

	/**
	 * The leads page URL this request's links and forms use: the link, plus `v` while unlocked,
	 * so moving between tabs does not lock and reopen the page.
	 *
	 * @return string
	 */
	public static function page_url() {
		$url = SiteStaffr_Leads::get_page_url();
		return '' === self::$view ? $url : add_query_arg( 'v', self::$view, $url );
	}

	/**
	 * One conversation, opened inside the App behind this browser's pass.
	 *
	 * @param int $conversation_id Call row id.
	 * @return string
	 */
	public static function conversation_url( $conversation_id ) {
		return add_query_arg(
			array(
				'tab'  => 'leads',
				'view' => 'all',
				'lead' => absint( $conversation_id ),
			),
			self::page_url()
		);
	}

	/**
	 * Where `open` and a confirmed code send the browser: the link, the address's own view
	 * parameters, and a fresh proof.
	 *
	 * @param string $view The proof.
	 * @return string
	 */
	public static function target_url( $view ) {
		$args = array();
		foreach ( self::KEEP as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only copied back into our own URL, each sanitized.
			if ( ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$value = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			if ( 'tab' === $key && ! in_array( $value, self::TABS, true ) ) {
				continue;
			}
			if ( '' !== $value ) {
				$args[ $key ] = rawurlencode( $value );
			}
		}
		$url = add_query_arg( $args, SiteStaffr_Leads::get_page_url() );
		return '' === $view ? $url : add_query_arg( 'v', $view, $url );
	}

	/** The tokenless address in owner email footers. */
	public static function entry_url( $tab = '' ) {
		$tab = in_array( $tab, self::TABS, true ) ? $tab : '';
		return home_url( '/?sitestaffr_app=1' . ( '' !== $tab ? '&tab=' . $tab : '' ) );
	}

	/* ---------------------------------------------------------------------------------------------
	 * The signer check.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Whether the grant's email is still on Who can sign in.
	 *
	 * @param array    $grant A live grant.
	 * @param int|null $now   Clock, for tests.
	 * @param bool     $live  Skip the cached answer and the remembered outage: the middleware's answer
	 *                        now, or unknown (never grace).
	 * @return string yes | no | grace (the middleware is down, a yes under 24 hours old) | unknown
	 */
	public static function signer_state( array $grant, $now = null, $live = false ) {
		$now   = null === $now ? time() : (int) $now;
		$email = strtolower( (string) $grant['email'] );
		$key   = 'sitestaffr_app_signer_' . md5( $email . '|' . (int) $grant['epoch'] );
		$yes   = 'sitestaffr_app_signer_yes_' . md5( $email );

		$cached = $live ? false : get_transient( $key );
		if ( 'yes' === $cached || 'no' === $cached ) {
			return $cached;
		}
		// A failed check is remembered for a minute, so each request does not wait out the timeout again.
		$down = 'sitestaffr_app_signer_down';
		if ( ! $live && get_transient( $down ) ) {
			$answer = null;
		} else {
			$answer = SiteStaffr_App_Codes::is_signer( $email );
			if ( is_wp_error( $answer ) ) {
				set_transient( $down, 1, MINUTE_IN_SECONDS );
			}
		}
		if ( true === $answer ) {
			set_transient( $key, 'yes', self::SIGNER_TTL );
			set_transient( $yes, $now, 2 * self::SIGNER_GRACE );
			return 'yes';
		}
		if ( false === $answer ) {
			set_transient( $key, 'no', self::SIGNER_TTL );
			delete_transient( $yes );
			return 'no';
		}
		if ( $live ) {
			return 'unknown';
		}
		$last = (int) get_transient( $yes );
		return $last > 0 && $now - $last < self::SIGNER_GRACE ? 'grace' : 'unknown';
	}

	/**
	 * Runs the signer check for a pass-gated request made with a grant. An admin needs none.
	 *
	 * @param string $kind read, change or enroll.
	 * @param bool   $live Ask the middleware even with a cached answer; no grace.
	 * @return string ok | removed (the grant was ended) | unchecked (refuse, try again)
	 */
	private static function check_signer( $kind, $live = false ) {
		$access = self::access();
		$grant  = SiteStaffr_App_Grants::from_request();
		if ( ! empty( $access['admin'] ) ) {
			return 'ok';
		}
		if ( ! $grant ) {
			return 'unchecked'; // No pass at all: never a yes, whatever the caller checked first.
		}
		$state = self::signer_state( $grant, null, $live );
		if ( 'no' === $state ) {
			SiteStaffr_App_Grants::revoke( $grant['id'] );
			SiteStaffr_App_Grants::clear_cookie();
			self::$access = null;
			return 'removed';
		}
		if ( 'yes' === $state || ( 'grace' === $state && 'read' === $kind ) ) {
			return 'ok';
		}
		return 'unchecked';
	}

	/* ---------------------------------------------------------------------------------------------
	 * Requests.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * A GET of a link URL (the token already verified). Returns when this request may render
	 * data; otherwise sends the locked page and ends the request.
	 */
	public static function gate_get() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the proof is checked here.
		$v = isset( $_GET['v'] ) && is_string( $_GET['v'] ) ? wp_unslash( $_GET['v'] ) : '';
		if ( '' !== $v && self::verify_view( $v ) && 'ok' === self::check_signer( 'read' ) ) {
			self::$view = $v;
			return;
		}
		self::render_locked( true );
	}

	/**
	 * A POST to a link URL or the tokenless address.
	 *
	 * @param string $action The submitted app_action (or the leads page's sitestaffr_action).
	 */
	public static function dispatch( $action ) {
		self::boot();
		$access = self::access();
		$grant  = SiteStaffr_App_Grants::from_request();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- decide() is the check.
		$post     = wp_unslash( $_POST );
		$decision = self::decide( $action, $access, $grant, is_array( $post ) ? $post : array() );

		if ( 'unknown_action' === $decision ) {
			self::refuse( 400, __( 'That didn\'t work', 'sitestaffr' ), __( 'Reload the page and try again.', 'sitestaffr' ), $action );
		}
		if ( 'needs_code' === $decision ) {
			self::refuse_locked( $action );
		}
		if ( 'forbidden' === $decision ) {
			self::refuse( 403, __( 'That didn\'t work', 'sitestaffr' ), __( 'Open the app from your latest SiteStaffr email.', 'sitestaffr' ), $action );
		}
		if ( 'bad_csrf' === $decision ) {
			// An admin's nonce simply aged: show the page again with fresh forms.
			if ( ! empty( $access['admin'] ) && ! $grant && 'toggle_handled' !== $action ) {
				self::$view = self::mint_view();
				self::redirect( self::target_url( self::$view ) );
			}
			self::refuse( 403, __( 'That didn\'t work', 'sitestaffr' ), __( 'Reload the page and try again.', 'sitestaffr' ), $action );
		}

		$kind = SiteStaffr_App_Access::kind( $action );
		if ( in_array( $kind, array( 'read', 'change', 'enroll' ), true ) ) {
			// A reset or Remove every phone and computer ends every other phone, so it asks Who can sign
			// in live, never a cached yes (security review 2026-11-10, finding 1: a removed address
			// could reset every 9 minutes).
			$signer = self::check_signer( $kind, in_array( $action, array( 'reset_link', 'remove_all_devices' ), true ) );
			if ( 'removed' === $signer ) {
				self::refuse_locked( $action );
			}
			if ( 'unchecked' === $signer ) {
				self::refuse( 503, __( 'Try again in a minute', 'sitestaffr' ), __( 'We couldn\'t check that right now. Try again in a minute.', 'sitestaffr' ), $action );
			}
		}
		$access = self::access();
		if ( ! empty( $access['can_read'] ) && 'public' !== $kind ) {
			self::$view = self::mint_view();
		}
		call_user_func( self::$handlers[ $action ] );
		exit;
	}

	/** The tokenless address: GET shows the entry page; POST runs open or email_link. */
	public static function handle_entry() {
		self::send_headers();
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- public actions; decide() refuses the rest.
			$action = isset( $_POST['app_action'] ) && is_string( $_POST['app_action'] ) ? sanitize_key( wp_unslash( $_POST['app_action'] ) ) : '';
			if ( 'open' !== $action && 'email_link' !== $action ) {
				self::refuse( 400, __( 'That didn\'t work', 'sitestaffr' ), __( 'Reload the page and try again.', 'sitestaffr' ) );
			}
			self::dispatch( $action );
		}
		self::render_entry( true, '' );
	}

	/* ---------------------------------------------------------------------------------------------
	 * Handlers.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Ends one pass. Only end_grant calls this, after dispatch() decided `ok`
	 * (their pass, their app_csrf, the signer check). The pass is gone from the table, so its next
	 * request finds no grant and reads nothing.
	 *
	 * @param mixed $grant_id The pass to end. revoke() takes only a 16-hex id, so nothing else
	 *                        can be deleted.
	 * @return bool Whether it was this request's own pass (then its cookie is cleared too).
	 */
	public static function remove_pass( $grant_id ) {
		if ( ! is_string( $grant_id ) || ! preg_match( '/^[0-9a-f]{16}\z/', $grant_id ) ) {
			return false;
		}
		$own   = SiteStaffr_App_Grants::from_request();
		$is_me = is_array( $own ) && hash_equals( $own['id'], $grant_id );
		SiteStaffr_App_Grants::revoke( $grant_id );
		if ( ! $is_me ) {
			return false;
		}
		SiteStaffr_App_Grants::clear_cookie();
		self::$access = null;
		self::$view   = '';
		return true;
	}

	/** `end_grant` ("Stop on this phone"): this pass ends, and the link shows the locked page. */
	public static function handle_end_grant() {
		$grant = SiteStaffr_App_Grants::from_request();
		self::remove_pass( is_array( $grant ) ? $grant['id'] : '' );
		self::redirect( SiteStaffr_Leads::get_page_url() );
	}

	/**
	 * `remove_device`: one phone or computer stops opening the App. A pass a code opened ends on its
	 * own; a passkey is removed in the middleware first, then every pass it opened (second security
	 * review, finding 4). Removing this browser's own locks it like Stop. The button posts a handle,
	 * never the pass's id or the credential id.
	 */
	public static function handle_remove_device() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatch() checked app_csrf.
		$handle = isset( $_POST['device'] ) && is_string( $_POST['device'] ) ? sanitize_key( wp_unslash( $_POST['device'] ) ) : '';
		$own    = SiteStaffr_App_Grants::from_request();
		$done   = SiteStaffr_App_Passkeys::remove_device( $handle );
		if ( is_wp_error( $done ) ) {
			self::refuse( 503, __( 'Try again in a minute', 'sitestaffr' ), __( 'We couldn\'t remove it right now. Try again in a minute.', 'sitestaffr' ), 'remove_device' );
		}
		if ( is_array( $own ) && in_array( $own['id'], $done['ids'], true ) ) {
			SiteStaffr_App_Grants::clear_cookie();
			self::$access = null;
			self::$view   = '';
			self::redirect( SiteStaffr_Leads::get_page_url() );
		}
		self::redirect(
			add_query_arg(
				array(
					'tab'  => 'account',
					'view' => 'devices',
				),
				self::page_url()
			)
		);
	}

	/**
	 * `remove_all_devices` (Account → Remove every phone and computer): every pass ends, this one
	 * too, and every passkey of the site, retried by cron while the middleware cannot answer. The
	 * link stays the same; Reset is the step that changes it.
	 */
	public static function handle_remove_all_devices() {
		self::remove_all_devices();
		SiteStaffr_App_Grants::clear_cookie();
		self::$access = null;
		self::$view   = '';
		self::redirect( SiteStaffr_Leads::get_page_url() );
	}

	/**
	 * Every pass and every passkey, for the App and wp-admin. The generation rotates first, so every
	 * passkey is already refused by the middleware before the call that deletes them.
	 */
	public static function remove_all_devices() {
		SiteStaffr_App_Grants::revoke_all();
		SiteStaffr_App_Passkeys::revoke_all_or_retry();
	}

	/**
	 * `passkey_options`: the challenge for "Unlock with this phone", as JSON for the page's script.
	 * Anyone with the link may ask; the middleware stores and counts nothing for it.
	 */
	public static function handle_passkey_options() {
		$options = SiteStaffr_App_Passkeys::unlock_options();
		if ( is_wp_error( $options ) ) {
			wp_send_json( array( 'error' => 'passkeys_off' === $options->get_error_code() ? 'off' : 'unreachable' ) );
		}
		wp_send_json( array( 'options' => $options ) );
	}

	/**
	 * `passkey_unlock`: the phone's answer. When the middleware says it is a live passkey of someone
	 * still on Who can sign in, this browser gets a new 30-day pass, recorded as that passkey's, and
	 * opens the App. A fresh proof, never a renewal of an old cookie.
	 */
	public static function handle_passkey_unlock() {
		if ( ! SiteStaffr_App_Grants::can_set_cookie() ) {
			self::render_locked( false, self::message( 'insecure' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the link token authorizes; the middleware checks the answer.
		$response = SiteStaffr_App_Passkeys::decode_response( isset( $_POST['response'] ) ? wp_unslash( $_POST['response'] ) : '' );
		if ( null === $response ) {
			self::render_locked( false, self::message( 'passkey_failed' ) );
		}
		$who = SiteStaffr_App_Passkeys::unlock_verify( $response );
		if ( is_wp_error( $who ) ) {
			self::render_locked( false, self::message( 'unreachable' === $who->get_error_code() || 'internal_error' === $who->get_error_code() ? 'passkey_down' : 'passkey_failed' ) );
		}
		$via = SiteStaffr_App_Passkeys::via( $who['credential_id'] );
		if ( SiteStaffr_App_Passkeys::is_gone( $via ) ) {
			self::render_locked( false, self::message( 'passkey_failed' ) );
		}
		$pair = SiteStaffr_App_Grants::issue( $who['email'], null, null, null, $via );
		// A Remove that landed while this pass was being written ends it here.
		if ( $pair && SiteStaffr_App_Passkeys::is_gone( $via ) ) {
			SiteStaffr_App_Grants::revoke( $pair['id'] );
			self::render_locked( false, self::message( 'passkey_failed' ) );
		}
		if ( ! $pair || ! SiteStaffr_App_Grants::set_cookie( $pair ) ) {
			self::render_locked( false, self::message( 'passkey_down' ) );
		}
		// The middleware just checked this address against Who can sign in.
		self::remember_signer( $who['email'] );
		header( 'Vary: Cookie', false );
		self::redirect( self::target_url( self::mint_view( $pair['secret'] ) ) );
	}

	/**
	 * `passkey_setup` ("Use this phone's lock next time"): stores the passkey the browser just made,
	 * with the ticket from the code that opened this pass. From then on this pass counts as that
	 * passkey's, so removing the passkey ends it too. Whatever happens, the App opens next.
	 */
	public static function handle_passkey_setup() {
		$grant  = SiteStaffr_App_Grants::from_request();
		$ticket = $grant ? SiteStaffr_App_Grants::ticket( $grant['id'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatch() checked the pass and app_csrf.
		$response = SiteStaffr_App_Passkeys::decode_response( isset( $_POST['response'] ) ? wp_unslash( $_POST['response'] ) : '' );
		if ( $grant && '' !== $ticket && null !== $response ) {
			$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ), 0, 512 ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only matched against fixed patterns.
			$made  = SiteStaffr_App_Passkeys::setup_verify( $ticket, $response, SiteStaffr_App_Grants::device_from_agent( $agent ) );
			$fields = array(
				'ticket'       => null,
				'ticket_until' => null,
			);
			if ( ! is_wp_error( $made ) && hash_equals( (string) $grant['email'], $made['email'] ) ) {
				$fields['via'] = SiteStaffr_App_Passkeys::via( $made['credential_id'] );
			}
			SiteStaffr_App_Grants::annotate( $grant['id'], $fields );
		}
		self::redirect( self::target_url( self::$view ) );
	}

	/** `open`: a pass holder goes to the data URL; anyone else sees the locked (or entry) page again. */
	public static function handle_open() {
		$access = self::access();
		$view   = ! empty( $access['can_read'] ) ? self::mint_view() : '';
		if ( '' !== $view ) {
			$signer = self::check_signer( 'read' );
			if ( 'ok' === $signer ) {
				header( 'Vary: Cookie', false );
				self::redirect( self::target_url( $view ) );
			}
			if ( 'unchecked' === $signer ) {
				self::refuse( 503, __( 'Try again in a minute', 'sitestaffr' ), __( 'We couldn\'t check that right now. Try again in a minute.', 'sitestaffr' ) );
			}
		}
		if ( empty( $access['link'] ) ) {
			self::render_entry( false, '' );
		}
		self::render_locked( false );
	}

	/** `send_code`: one tap sends to the only signer; with several, the list to pick from. */
	public static function handle_send_code() {
		if ( ! SiteStaffr_App_Grants::can_set_cookie() ) {
			self::render_locked( false, self::message( 'insecure' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the link token authorizes; see decide().
		$ref = isset( $_POST['recipient'] ) && is_string( $_POST['recipient'] ) ? sanitize_key( wp_unslash( $_POST['recipient'] ) ) : '';
		if ( '' === $ref ) {
			$list = SiteStaffr_App_Codes::recipients();
			if ( is_wp_error( $list ) ) {
				self::render_locked( false, self::message( 'unreachable' ) );
			}
			if ( empty( $list ) ) {
				self::render_locked( false, self::message( 'nobody' ) );
			}
			if ( 1 !== count( $list ) ) {
				self::render_locked( false, '', $list );
			}
			$ref = $list[0]['ref'];
		}
		$sent = SiteStaffr_App_Codes::send( $ref );
		if ( is_wp_error( $sent ) ) {
			$code = $sent->get_error_code();
			self::render_locked( false, self::message( in_array( $code, array( 'too_many_codes', 'codes_paused' ), true ) ? $code : 'unreachable' ) );
		}
		self::render_confirm( $sent['sent_to'], $sent['challenge_id'], $ref, '' );
	}

	/** `verify_code`: a right code issues the pass and opens the app. */
	public static function handle_verify_code() {
		if ( ! SiteStaffr_App_Grants::can_set_cookie() ) {
			self::render_locked( false, self::message( 'insecure' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the link token authorizes; see decide().
		$challenge = isset( $_POST['challenge_id'] ) && is_string( $_POST['challenge_id'] ) ? sanitize_key( wp_unslash( $_POST['challenge_id'] ) ) : '';
		$code      = isset( $_POST['code'] ) && is_string( $_POST['code'] ) ? preg_replace( '/\D/', '', wp_unslash( $_POST['code'] ) ) : '';
		$ref       = isset( $_POST['recipient'] ) && is_string( $_POST['recipient'] ) ? sanitize_key( wp_unslash( $_POST['recipient'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$ticket = '';
		$email  = SiteStaffr_App_Codes::verify( $challenge, $code, $ticket );
		if ( is_wp_error( $email ) ) {
			if ( 'codes_paused' === $email->get_error_code() ) {
				self::render_locked( false, self::message( 'codes_paused' ) );
			}
			$why = 'invalid_or_expired_code' === $email->get_error_code() ? 'bad_code' : 'unreachable';
			self::render_confirm( self::label_for( $ref ), $challenge, $ref, self::message( $why ) );
		}
		$pair = SiteStaffr_App_Grants::issue( $email );
		if ( ! $pair || ! SiteStaffr_App_Grants::set_cookie( $pair ) ) {
			self::render_locked( false, self::message( 'unreachable' ) );
		}
		// The middleware just checked this address against Who can sign in.
		self::remember_signer( $email );
		header( 'Vary: Cookie', false );
		$next = self::target_url( self::mint_view( $pair['secret'] ) );
		// "Skip the code next time?" (code-screen round 1 number 1, wording round 2 1a), when the
		// middleware gave this code a setup ticket and will make a passkey on this host.
		if ( '' !== $ticket && SiteStaffr_App_Passkeys::keep_ticket( $pair['id'], $ticket ) ) {
			$options = SiteStaffr_App_Passkeys::setup_options( $ticket );
			if ( is_array( $options ) ) {
				self::render_passkey_offer( $options, $pair['id'], $next );
			}
			SiteStaffr_App_Grants::annotate(
				$pair['id'],
				array(
					'ticket'       => null,
					'ticket_until' => null,
				)
			);
		}
		self::redirect( $next );
	}

	/**
	 * `reset_link` (Account → Reset the App link): a new link, every other phone and every
	 * transcript link stopped, the new link emailed to this pass's own address only. This browser
	 * stays unlocked until its old pass would have ended. A WordPress admin in the App resets too;
	 * the link goes to their WordPress address and nothing is set on the browser.
	 */
	public static function handle_reset_link() {
		// An admin resets as the admin even when this browser also holds a pass: dispatch() asked the
		// middleware nothing for them, so the pass's address must not get the link (second review, low 2).
		$grant = self::admin_request() ? null : SiteStaffr_App_Grants::from_request();
		$by    = self::actor_email();
		if ( '' === $by ) {
			self::refuse_locked( 'reset_link' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- access() verified it; reset() checks it again under its lock.
		$token = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$done  = SiteStaffr_App_Reset::reset( $by, $grant, $token );
		if ( is_wp_error( $done ) ) {
			$titles = array(
				'busy'      => array( 503, __( 'Try again in a minute', 'sitestaffr' ) ),
				'epoch'     => array( 500, __( 'Reset again', 'sitestaffr' ) ),
				'not_reset' => array( 500, __( 'Reset again', 'sitestaffr' ) ),
			);
			list( $status, $title ) = isset( $titles[ $done->get_error_code() ] ) ? $titles[ $done->get_error_code() ] : array( 409, __( 'This link was just reset', 'sitestaffr' ) );
			self::refuse( $status, $title, $done->get_error_message(), 'reset_link' );
		}
		self::$access = null;
		if ( $grant && ( ! $done['pair'] || ! SiteStaffr_App_Grants::set_cookie( $done['pair'] ) ) ) {
			// The link is reset; only this browser's pass could not be carried over.
			self::refuse( 200, __( 'New link ready', 'sitestaffr' ), __( 'Open the app from the new link we emailed you.', 'sitestaffr' ), 'reset_link' );
		}
		if ( $grant ) {
			// Only on this path did dispatch() ask the middleware, live, a moment ago (under the old epoch).
			self::remember_signer( $by );
		}
		SiteStaffr_App_Reset::set_flash(
			$grant ? 'grant|' . $done['pair']['id'] : 'user|' . get_current_user_id(),
			array(
				'email'  => $by,
				'mailed' => $done['mailed'],
				'sent'   => null,
				'error'  => '',
			)
		);
		header( 'Vary: Cookie', false );
		// The link this reset made, never a newer one a reset right after it made (review finding 3).
		self::redirect( self::done_url( self::mint_view( $grant ? $done['pair']['secret'] : '' ), $done['url'] ) );
	}

	/** `send_link_team`: the one tap that mails the link to the team, after a reset. */
	public static function handle_send_link_team() {
		$by = self::actor_email();
		if ( '' === $by ) {
			self::refuse_locked( 'send_link_team' );
		}
		$sent = SiteStaffr_App_Reset::send_team( $by );
		SiteStaffr_App_Reset::set_flash(
			SiteStaffr_App_Reset::who(),
			array(
				'email'  => $by,
				'mailed' => true,
				'sent'   => is_wp_error( $sent ) ? array() : $sent,
				'error'  => is_wp_error( $sent ) ? $sent->get_error_message() : '',
			)
		);
		self::redirect( self::done_url( self::$view ) );
	}

	/**
	 * Whose action this is: the WordPress admin's address, else the pass's own. An admin comes first,
	 * as in handle_reset_link().
	 *
	 * @return string '' for neither.
	 */
	public static function actor_email() {
		if ( self::admin_request() ) {
			$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
			return is_object( $user ) && isset( $user->user_email ) ? (string) $user->user_email : '';
		}
		$grant = SiteStaffr_App_Grants::from_request();
		return $grant ? (string) $grant['email'] : '';
	}

	/** Whether this request is a WordPress admin's. */
	public static function admin_request() {
		$access = self::access();
		return ! empty( $access['admin'] );
	}

	/**
	 * The Reset done screen.
	 *
	 * @param string      $view The proof.
	 * @param string|null $link The link to put it at; null for the link as it stands now.
	 * @return string
	 */
	private static function done_url( $view, $link = null ) {
		$url = add_query_arg(
			array(
				'tab'  => 'account',
				'view' => 'reset-done',
			),
			null === $link ? SiteStaffr_Leads::get_page_url() : $link
		);
		return '' === $view ? $url : add_query_arg( 'v', $view, $url );
	}

	/**
	 * Records that the middleware just said yes for this address, under this request's epoch.
	 *
	 * @param string $email Signer.
	 */
	private static function remember_signer( $email ) {
		$snapshot = SiteStaffr_App_Grants::snapshot();
		set_transient( 'sitestaffr_app_signer_' . md5( strtolower( $email ) . '|' . (int) $snapshot['epoch'] ), 'yes', self::SIGNER_TTL );
		set_transient( 'sitestaffr_app_signer_yes_' . md5( strtolower( $email ) ), time(), 2 * self::SIGNER_GRACE );
	}

	/** `email_link`: the link to the site's own lead recipients, three times a day at most. */
	public static function handle_email_link() {
		$claimed = SiteStaffr_App_Reset::claim_daily( 'sitestaffr_app_email_link_', self::EMAIL_LINK_PER_DAY );
		if ( $claimed && SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_CONVERSATION ) ) {
			$url = SiteStaffr_Leads::get_page_url();
			foreach ( SiteStaffr_Email_Recipients::all_for( SiteStaffr_Email_Recipients::EVENT_CONVERSATION ) as $to ) {
				self::mail_link( $to, $url, __( 'Your SiteStaffr App link', 'sitestaffr' ) );
			}
		}
		self::render_entry( false, __( 'If this site\'s team emails are set up, the app link is on its way.', 'sitestaffr' ) );
	}

	/**
	 * One plain email carrying the app link.
	 *
	 * @param string $to      Address.
	 * @param string $url     The app link.
	 * @param string $subject Subject.
	 * @return bool Whether WordPress accepted it.
	 */
	public static function mail_link( $to, $url, $subject ) {
		$site = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$body = sprintf(
			/* translators: 1: the site's address, e.g. example.com; 2: the app link. */
			__( "Here is the link to the SiteStaffr App for %1\$s:\n\n%2\$s\n\nThe link opens a locked page. To see your leads, unlock it with an emailed code. Keep the link to yourself and your team.", 'sitestaffr' ),
			is_string( $site ) ? $site : '',
			$url
		);
		return (bool) wp_mail( $to, $subject, $body );
	}

	/* ---------------------------------------------------------------------------------------------
	 * Pages.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * The words for a message on the locked page or the code screen.
	 *
	 * @param string $key What happened.
	 * @return string
	 */
	public static function message( $key ) {
		switch ( $key ) {
			case 'insecure':
				return __( 'Unlocking needs a secure (https) connection. Open SiteStaffr in WordPress instead.', 'sitestaffr' );
			case 'too_many_codes':
				return __( 'Too many codes asked for. Try again in an hour.', 'sitestaffr' );
			case 'codes_paused':
				return __( 'Codes are paused for 24 hours after too many wrong tries.', 'sitestaffr' );
			case 'bad_code':
				return __( 'That code didn\'t work. Check the newest email, or send a new one.', 'sitestaffr' );
			case 'nobody':
				return __( 'Nobody is set up to get a code yet. The account owner can add people under Who can sign in at sitestaffr.com/manage.', 'sitestaffr' );
			case 'locked':
				return __( 'Unlock this phone or computer to do that.', 'sitestaffr' );
			case 'passkey_failed':
				return __( 'That didn\'t unlock it. Try again, or email yourself a code.', 'sitestaffr' );
			case 'passkey_down':
				return __( 'We couldn\'t check that right now. Try again in a minute, or email yourself a code.', 'sitestaffr' );
			default:
				return __( 'We couldn\'t send a code. Try again in a minute.', 'sitestaffr' );
		}
	}

	/**
	 * The masked address for a recipient reference, from the middleware's list: a code screen never
	 * prints words that came in with the request.
	 *
	 * @param string $ref The recipient's reference.
	 * @return string '' when it is not on the list.
	 */
	public static function label_for( $ref ) {
		$list = SiteStaffr_App_Codes::recipients();
		foreach ( is_array( $list ) ? $list : array() as $entry ) {
			if ( hash_equals( $entry['ref'], (string) $ref ) ) {
				return $entry['label'];
			}
		}
		return '';
	}

	/** Headers every App response carries (SiteStaffr_Leads_Page::send_private_headers()). */
	public static function send_headers() {
		SiteStaffr_Leads_Page::send_private_headers();
	}

	/**
	 * The locked page. With $auto it is the GET shell: the same bytes for everyone at this address,
	 * posting `open` by itself. Without, it is a POST answer and never posts by itself.
	 *
	 * @param bool   $auto       The GET shell.
	 * @param string $message    A message above the buttons.
	 * @param array  $recipients Masked signers to pick from; looked up when empty on a POST answer.
	 */
	public static function render_locked( $auto, $message = '', array $recipients = array() ) {
		if ( ! $auto && empty( $recipients ) && '' === $message ) {
			$list       = SiteStaffr_App_Codes::recipients();
			$recipients = is_wp_error( $list ) ? array() : $list;
		}
		$locked  = SiteStaffr_Leads_Page::locked_data();
		$chrome  = SiteStaffr_Leads_Page::locked_chrome();
		$form_to = self::target_url( '' );
		// Codes paused: no code to ask for, so the way out is Reset in WordPress (Reset round 1, number 5).
		$reset_at = self::message( 'codes_paused' ) === $message ? self::admin_reset_url() : '';
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-locked.php';
		exit;
	}

	/**
	 * "Skip the code next time?": the passkey offer, right after a right code. A POST answer, so
	 * its one-use options and its way on into the App are never on a shared address.
	 *
	 * @param array  $options  WebAuthn creation options from the middleware.
	 * @param string $grant_id The pass the code just opened (its app_csrf; the cookie is not back yet).
	 * @param string $next     The App, unlocked: "Not now", and where the setup ends up.
	 */
	public static function render_passkey_offer( array $options, $grant_id, $next ) {
		$chrome  = SiteStaffr_Leads_Page::locked_chrome();
		$form_to = self::target_url( '' );
		$csrf    = SiteStaffr_App_Grants::csrf( $grant_id, 'passkey_setup' );
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-passkey-offer.php';
		exit;
	}

	/**
	 * "Unlock with this phone" on the locked page, through its `sitestaffr_app_unlock_methods`
	 * hook. The same bytes for every visitor: it depends only on whether this site has a passkey.
	 *
	 * @param bool   $auto    The GET page.
	 * @param string $form_to Where the page's forms post.
	 */
	public static function print_unlock_button( $auto, $form_to ) {
		if ( ! SiteStaffr_App_Passkeys::offer_unlock() ) {
			return;
		}
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-passkey-unlock.php';
	}

	/**
	 * The code screen.
	 *
	 * @param string $sent_to      The masked address.
	 * @param string $challenge_id From send().
	 * @param string $ref          The recipient's reference, for "Send a new code".
	 * @param string $message      A message above the boxes.
	 */
	public static function render_confirm( $sent_to, $challenge_id, $ref, $message ) {
		$chrome  = SiteStaffr_Leads_Page::locked_chrome();
		$form_to = self::target_url( '' );
		$list    = SiteStaffr_App_Codes::recipients();
		$several = is_array( $list ) && count( $list ) > 1;
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-confirm.php';
		exit;
	}

	/**
	 * The tokenless entry page. With $auto it is the same bytes for every visitor.
	 *
	 * @param bool      $auto    The GET page, posting `open` by itself.
	 * @param string    $message A message after "Email me the app link".
	 * @param bool|null $reset   The "This link was reset" page; null reads the posted form's `reset`.
	 */
	public static function render_entry( $auto, $message, $reset = null ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only picks which words the page shows.
		$reset  = null === $reset ? ! empty( $_POST['reset'] ) : (bool) $reset;
		$chrome = SiteStaffr_Leads_Page::locked_chrome();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated against TABS.
		$tab     = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$form_to = self::entry_url( $tab );
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-entry.php';
		exit;
	}

	/**
	 * What a link that no longer works opens (plugin #588; Reset round 1, number 5): "This link was
	 * reset", the same bytes for every visitor and every wrong token. It posts to the tokenless
	 * address, so a browser whose pass survived the reset goes on to the new link, and anyone can ask
	 * for the link to be emailed to this site's own lead recipients (three a day).
	 */
	public static function render_old_link() {
		self::send_headers();
		status_header( 403 );
		self::render_entry( true, '', true );
	}

	/** Settings → Email Notifications → SiteStaffr App, where an admin resets the link. */
	public static function admin_reset_url() {
		return admin_url( 'admin.php?page=sitestaffr-settings#sitestaffr-app-link' );
	}

	/**
	 * A refusal on the locked page for a link holder, or a JSON answer for the row toggle.
	 *
	 * @param string $action The action refused.
	 */
	private static function refuse_locked( $action ) {
		if ( 'toggle_handled' === $action ) {
			wp_send_json( array( 'success' => false, 'locked' => true ), 403 );
		}
		self::render_locked( false, self::message( 'locked' ) );
	}

	/**
	 * A plain refusal page (JSON for the row toggle).
	 *
	 * @param int    $status HTTP status.
	 * @param string $title  Heading.
	 * @param string $text   One line.
	 * @param string $action The action refused.
	 */
	private static function refuse( $status, $title, $text, $action = '' ) {
		if ( 'toggle_handled' === $action ) {
			wp_send_json( array( 'success' => false ), $status );
		}
		status_header( $status );
		$chrome  = SiteStaffr_Leads_Page::locked_chrome();
		$heading = $title;
		$line    = $text;
		include SITESTAFFR_PLUGIN_DIR . 'templates/public/app-message.php';
		exit;
	}

	private static function redirect( $url ) {
		wp_safe_redirect( $url, 303 );
		exit;
	}
}
