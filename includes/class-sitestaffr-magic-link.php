<?php
/**
 * HMAC-signed URLs that open no-login surfaces (transcripts, blog review) from an
 * owner's email.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Magic_Link {

	/**
	 * 2026-09-30 23:59:59 UTC: after this the legacy non-expiring
	 * `?sitestaffr_transcript={id}&sig={hmac(id)}` links from pre-1.40.0 emails are
	 * refused with a distinct 410. A fixed timestamp stores no state and fails closed.
	 */
	const LEGACY_LINK_CUTOFF = 1790812799;

	const TRANSCRIPT_TTL = 2592000; // 30 days.

	const EPOCH_OPTION = 'sitestaffr_link_revocation_epoch';

	/**
	 * Verify a legacy, non-expiring signature over the bare call id.
	 *
	 * LEGACY: nothing mints this shape any more, so a permanent transcript URL cannot
	 * come back by accident. Callers must check legacy_links_expired() first. Delete
	 * this method once the cutoff has passed.
	 *
	 * @param  int    $call_id   The call record ID.
	 * @param  string $signature The HMAC signature to verify.
	 * @return bool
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

		return hash_equals( $expected, (string) $signature );
	}

	/**
	 * Per-site secret, else the global one, else ''. Never generates a secret.
	 *
	 * @return string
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
	 * Build a scoped, expiring signed URL. The only shape the plugin mints.
	 *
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

		if ( self::scope_is_unsafe( $scope ) ) {
			return '';
		}

		$secret = self::get_secret();

		if ( ! $secret ) {
			return '';
		}

		$exp       = time() + max( 60, (int) $ttl );
		$signature = hash_hmac( 'sha256', self::scoped_message( $scope, $id, $exp ), $secret );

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
	 * Verify a scoped, expiring signature. The scope is part of the signed message,
	 * so a signature minted for one surface cannot be replayed against another.
	 *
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

		if ( self::scope_is_unsafe( $scope ) ) {
			return false;
		}

		if ( $exp < time() ) {
			return false;
		}

		$secret = self::get_secret();

		if ( ! $secret ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', self::scoped_message( $scope, $id, $exp ), $secret );

		return hash_equals( $expected, (string) $sig );
	}

	/**
	 * Transcripts can hold health data, so an owner link must age out.
	 *
	 * @param  int $call_id The call record ID.
	 * @param  int $ttl     Lifetime in seconds.
	 * @return string       Signed URL, or '' if no secret is configured.
	 */
	public static function generate_transcript_url( $call_id, $ttl = self::TRANSCRIPT_TTL ) {
		return self::generate_scoped_url( 'transcript-view', $call_id, 'sitestaffr_transcript', $ttl );
	}

	/**
	 * Whether the legacy link shape has passed its sunset.
	 *
	 * Revoking ends the grace immediately: a legacy signature covers only the bare
	 * call id, so bumping the epoch cannot invalidate it.
	 *
	 * @param  int|null $now Timestamp to evaluate against. Defaults to now.
	 * @return bool
	 */
	public static function legacy_links_expired( $now = null ) {
		if ( self::current_epoch() > 0 ) {
			return true;
		}

		$now = ( null === $now ) ? time() : (int) $now;

		return $now > self::LEGACY_LINK_CUTOFF;
	}

	/**
	 * Invalidate every outstanding no-login link at once, for a forwarded or leaked
	 * link that has not yet expired. Bumping the epoch changes the signed message.
	 *
	 * Also rotates the leads-page token: that page re-mints transcript links on every
	 * render, so a holder of the old leads URL could otherwise keep minting. The
	 * owner's leads URL therefore changes; support can read the new one with
	 * `wp eval 'echo SiteStaffr_Leads::get_page_url();'`.
	 *
	 * @return int The new epoch.
	 */
	public static function revoke_all_links() {
		$epoch = self::current_epoch() + 1;
		update_option( self::EPOCH_OPTION, $epoch );

		if ( class_exists( 'SiteStaffr_Leads' ) ) {
			SiteStaffr_Leads::reset_token();
		}

		return $epoch;
	}

	private static function current_epoch() {
		return absint( get_option( self::EPOCH_OPTION, 0 ) );
	}

	/**
	 * The signed message is pipe-delimited, so a scope containing a pipe could make
	 * two different tuples hash identically and let a signature cross surfaces.
	 *
	 * @param  string $scope Action scope.
	 * @return bool
	 */
	private static function scope_is_unsafe( $scope ) {
		return false !== strpos( (string) $scope, '|' );
	}

	/**
	 * At epoch 0 (never revoked) the message is exactly the historical `scope|id|exp`,
	 * so links already in inboxes keep working. The epoch is appended once bumped.
	 *
	 * @param  string $scope Action scope.
	 * @param  int    $id    Record id.
	 * @param  int    $exp   Expiry timestamp.
	 * @return string
	 */
	private static function scoped_message( $scope, $id, $exp ) {
		$message = $scope . '|' . $id . '|' . $exp;
		$epoch   = self::current_epoch();

		return ( $epoch > 0 ) ? $message . '|' . $epoch : $message;
	}
}
