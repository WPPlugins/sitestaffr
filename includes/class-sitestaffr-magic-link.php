<?php
/**
 * Magic Link URL Generator and Verifier
 *
 * Generates HMAC-signed URLs for public transcript viewing without login.
 * Business owners receive these links in email notifications.
 *
 * @link       https://github.com/sitestaffr/sitestaffr-plugin
 * @since      1.2.0
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Magic Link class for generating and verifying signed transcript URLs.
 *
 * Uses HMAC-SHA256 to sign call IDs, allowing secure public access
 * to conversation transcripts without WordPress authentication.
 *
 * @since      1.2.0
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 * @author     SiteStaffr
 */
class SiteStaffr_Magic_Link {

	/**
	 * Generate a signed URL for viewing a call transcript.
	 *
	 * Creates a URL with the call ID and an HMAC-SHA256 signature
	 * that can be verified without requiring WordPress login.
	 *
	 * @since  1.2.0
	 * @param  int    $call_id  The call record ID.
	 * @return string           Signed URL, or empty string if no secret is configured.
	 */
	public static function generate_url( $call_id ) {
		$call_id = absint( $call_id );

		if ( ! $call_id ) {
			return '';
		}

		$secret = self::get_secret();

		if ( ! $secret ) {
			return '';
		}

		$signature = hash_hmac( 'sha256', (string) $call_id, $secret );

		$url = add_query_arg(
			array(
				'sitestaffr_transcript' => $call_id,
				'sig'                   => $signature,
			),
			home_url( '/' )
		);

		return $url;
	}

	/**
	 * Verify an HMAC signature for a call ID.
	 *
	 * Uses timing-safe comparison to prevent timing attacks.
	 *
	 * @since  1.2.0
	 * @param  int    $call_id    The call record ID.
	 * @param  string $signature  The HMAC signature to verify.
	 * @return bool               True if signature is valid, false otherwise.
	 */
	public static function verify( $call_id, $signature ) {
		$call_id = absint( $call_id );

		if ( ! $call_id || empty( $signature ) ) {
			return false;
		}

		$secret = self::get_secret();

		if ( ! $secret ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', (string) $call_id, $secret );

		return hash_equals( $expected, $signature );
	}

	/**
	 * Retrieve the HMAC signing secret from WordPress options.
	 *
	 * Checks per-site secret first, falls back to global secret.
	 * Does NOT auto-generate a secret if none exists.
	 *
	 * @since  1.2.0
	 * @return string  The secret key, or empty string if not configured.
	 */
	private static function get_secret() {
		$secret = get_option( 'sitestaffr_site_api_secret', '' );

		if ( ! empty( $secret ) ) {
			return $secret;
		}

		$secret = get_option( 'sitestaffr_api_secret', '' );

		if ( ! empty( $secret ) ) {
			return $secret;
		}

		return '';
	}

	/**
	 * Build a scoped, expiring signed URL for a mutating no-login surface.
	 *
	 * Unlike generate_url() (bare id, no scope, no expiry — fine for a read-only
	 * transcript), this binds the signature to an action scope and an expiry so a
	 * link cannot be replayed against a different surface or used indefinitely.
	 *
	 * @since 1.28.0
	 * @param  string $scope     Action scope, e.g. 'blog-review'.
	 * @param  int    $id        Record id (e.g. WP post ID).
	 * @param  string $query_key Query var carrying the id, e.g. 'sitestaffr_blog_review'.
	 * @param  int    $ttl       Lifetime in seconds.
	 * @return string            Signed URL, or '' if no secret is configured.
	 */
	public static function generate_scoped_url( $scope, $id, $query_key, $ttl = MONTH_IN_SECONDS ) {
		$id = absint( $id );

		if ( ! $id || '' === (string) $scope || '' === (string) $query_key ) {
			return '';
		}

		$secret = self::get_secret();

		if ( ! $secret ) {
			return '';
		}

		$exp       = time() + max( 60, (int) $ttl );
		$signature = hash_hmac( 'sha256', $scope . '|' . $id . '|' . $exp, $secret );

		return add_query_arg(
			array(
				$query_key => $id,
				'exp'      => $exp,
				'sig'      => $signature,
			),
			home_url( '/' )
		);
	}

	/**
	 * Verify a scoped, expiring signature.
	 *
	 * Uses timing-safe comparison and rejects expired links. The scope string is
	 * part of the signed message, so a signature minted for one surface cannot be
	 * replayed against another.
	 *
	 * @since 1.28.0
	 * @param  string $scope Action scope used when signing.
	 * @param  int    $id    Record id.
	 * @param  int    $exp   Expiry timestamp from the URL.
	 * @param  string $sig   Signature from the URL.
	 * @return bool
	 */
	public static function verify_scoped( $scope, $id, $exp, $sig ) {
		$id  = absint( $id );
		$exp = (int) $exp;

		if ( ! $id || '' === (string) $scope || empty( $sig ) ) {
			return false;
		}

		if ( $exp < time() ) {
			return false;
		}

		$secret = self::get_secret();

		if ( ! $secret ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $scope . '|' . $id . '|' . $exp, $secret );

		return hash_equals( $expected, (string) $sig );
	}
}
