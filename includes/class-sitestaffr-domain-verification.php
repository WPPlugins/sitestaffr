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
	 * Takes only whether the query arg is PRESENT, never its value: the value must never
	 * influence the response (see the class docblock). Output-free so a plain PHP CLI test
	 * can exercise it.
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

		// Re-validate the shape rather than HTML-escape: the body is text/plain. A stored
		// value that fails store_token()'s shape fails closed to the 404 branch.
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
	 * reachability is why this lives at the site root and not in the REST API,
	 * which more real sites block.
	 */
	public static function maybe_serve_token() {
		// `init` also fires for wp-admin, AJAX and cron. Without this guard
		// `/wp-admin/admin-ajax.php?sitestaffr_verify=1` would exit before its AJAX handler ran.
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		$response = self::resolve_response( isset( $_GET['sitestaffr_verify'] ) );

		if ( null === $response ) {
			return;
		}

		// Both outcomes must defeat every cache layer, above the status branch so a new
		// response path cannot drift out from under it:
		//   - a cached 200 publishes the token past its 600-second window.
		//   - a cached 404 is likelier: the route 404s until a token is stored, so a crawler
		//     or an attacker can seed it, and registration then fails for the cache TTL.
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
