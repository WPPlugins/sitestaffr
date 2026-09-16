<?php
/**
 * Serves the domain-ownership challenge for #222.
 *
 * ⚠️ THIS CLASS MUST NEVER ECHO INPUT. It returns only the token stored when THIS
 * site's own admin began registration. If it returned whatever the request asked
 * for, an attacker could claim this domain, have the middleware fetch us with the
 * ATTACKER's token, and be handed this site's secret with the check appearing to
 * pass. The verifying request deliberately carries no token: `?sitestaffr_verify=1`.
 *
 * @package SiteStaffr
 */

class SiteStaffr_Domain_Verification {

	const OPTION_TOKEN   = 'sitestaffr_verification_token';
	const OPTION_EXPIRES = 'sitestaffr_verification_expires';
	const TTL_SECONDS    = 600;

	public static function store_token( $token ) {
		if ( ! preg_match( '/^[a-f0-9]{64}\z/', (string) $token ) ) {
			return;
		}
		update_option( self::OPTION_TOKEN, $token, false );
		update_option( self::OPTION_EXPIRES, time() + self::TTL_SECONDS, false );
	}

	public static function clear_token() {
		delete_option( self::OPTION_TOKEN );
		delete_option( self::OPTION_EXPIRES );
	}

	/**
	 * Pure decision: what to serve for a verification request, or null if none was made.
	 *
	 * Deliberately takes only whether the query arg is PRESENT, never its value — the
	 * value must never influence the response (see the class docblock). Extracted from
	 * `maybe_serve_token()` so the decision can be exercised under a plain PHP CLI test,
	 * where `exit` and WordPress's `header()`/`status_header()` are not usable; this
	 * method issues no output and calls neither.
	 *
	 * @param bool $requested Whether the request carries `?sitestaffr_verify`.
	 * @return array{status:int,body:string}|null Null when the request did not ask.
	 */
	public static function resolve_response( $requested ) {
		if ( ! $requested ) {
			return null;
		}

		$token   = get_option( self::OPTION_TOKEN );
		$expires = (int) get_option( self::OPTION_EXPIRES );

		// Re-validate the stored value's shape at read time instead of HTML-escaping it
		// for display: this body is text/plain, not HTML, so the previous escaper was a
		// no-op on 64 hex characters that only implied an HTML context this response
		// never has. A stored value that somehow fails the same `^[a-f0-9]{64}$` shape
		// store_token() already enforces fails closed to the 404 branch instead.
		if ( empty( $token ) || time() > $expires || ! preg_match( '/^[a-f0-9]{64}\z/', (string) $token ) ) {
			return array(
				'status' => 404,
				'body'   => '',
			);
		}

		return array(
			'status' => 200,
			'body'   => $token,
		);
	}

	/**
	 * Hooked to `init` at priority 1 — before template_redirect, so login walls,
	 * membership redirects and coming-soon plugins cannot intercept it. That
	 * reachability is why this lives at the site root and not in the REST API:
	 * measured 2026-09-13, /wp-json/ answered 6 of 8 real sites, the root 7 of 8.
	 */
	public static function maybe_serve_token() {
		// `init` also fires for wp-admin, AJAX, REST and cron requests — none of which
		// are the public verification fetch this hook exists for. Without this guard,
		// e.g. `/wp-admin/admin-ajax.php?sitestaffr_verify=1` would be intercepted and
		// `exit`ed out of before WordPress ever ran the AJAX handler it was for.
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		$response = self::resolve_response( isset( $_GET['sitestaffr_verify'] ) );

		if ( null === $response ) {
			return;
		}

		// Both outcomes must defeat every layer of cache — page-cache plugins
		// (LiteSpeed et al.) and header-honoring caches alike — and it must happen
		// above the status branch so a future added response path cannot drift out
		// from under it. The two directions fail differently, and the 404 direction
		// is the worse one:
		//   - a cached 200 publishes the token past its 600-second window, handing it
		//     to anyone who requests this URL while the cache entry lives.
		//   - a cached 404 is *likelier*, not just possible: this route 404s on every
		//     request until a token is stored, so a crawler — or an attacker priming
		//     exactly this response before registration begins — can seed that 404
		//     into the cache. The later legitimate verification then fails for the
		//     whole cache TTL, hard-breaking registration for that site.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'sitestaffr domain verification' );
		nocache_headers();

		status_header( $response['status'] );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );

		echo $response['body'];
		exit;
	}
}
