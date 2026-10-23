<?php
/**
 * Short-lived HS256 JWTs handed to the widget, signed with the per-site secret.
 *
 * @package SiteStaffr
 */

class SiteStaffr_Auth_Token {

	/**
	 * @param    string    $site_id    WordPress site ID or URL.
	 * @param    int       $user_id    WordPress user ID (0 for anonymous).
	 * @param    int       $expiry     Token lifetime in seconds.
	 * @return   string                JWT token string.
	 */
	public static function generate_token( $site_id, $user_id = 0, $expiry = 3600 ) {
		$site_id = sanitize_text_field( $site_id );
		$user_id = absint( $user_id );
		$expiry  = absint( $expiry );

		$header = array(
			'alg' => 'HS256',
			'typ' => 'JWT',
		);

		$now     = time();
		$payload = array(
			'iss'     => sitestaffr_canonical_site_url(),
			'site_id' => $site_id,
			'user_id' => $user_id, // 0 = anonymous/guest
			'iat'     => $now,
			'exp'     => $now + $expiry,
		);

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			SiteStaffr_Logger::legacy( sprintf(
				'SiteStaffr Auth Token: Generated token for site=%s, user_id=%d (guest=%s), expires_in=%d seconds',
				sitestaffr_canonical_site_url(),
				$user_id,
				$user_id === 0 ? 'YES' : 'NO',
				$expiry
			) );
		}

		$encoded_header  = self::base64_url_encode( wp_json_encode( $header ) );
		$encoded_payload = self::base64_url_encode( wp_json_encode( $payload ) );

		$signature_base = $encoded_header . '.' . $encoded_payload;
		$signature = self::generate_signature( $signature_base );

		$token = $signature_base . '.' . $signature;

		return $token;
	}

	/**
	 * Check signature, expiry and issuer.
	 *
	 * @param    string    $token    JWT token to verify.
	 * @return   array|bool          Decoded payload on success, false on failure.
	 */
	public static function verify_token( $token ) {
		$token = sanitize_text_field( $token );

		$parts = explode( '.', $token );

		if ( count( $parts ) !== 3 ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Auth: Invalid token format - expected 3 parts, got ' . count( $parts ) );
			return false;
		}

		list( $encoded_header, $encoded_payload, $provided_signature ) = $parts;

		// Only HS256 is accepted.
		$header = json_decode( self::base64_url_decode( $encoded_header ), true );
		if ( ! is_array( $header ) || ! isset( $header['alg'] ) || 'HS256' !== $header['alg'] ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Auth: Invalid or unsupported token header' );
			return false;
		}

		$signature_base      = $encoded_header . '.' . $encoded_payload;
		$calculated_signature = self::generate_signature( $signature_base );

		if ( ! hash_equals( $calculated_signature, $provided_signature ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Auth: Token signature verification failed' );
			return false;
		}

		$payload = json_decode( self::base64_url_decode( $encoded_payload ), true );

		if ( ! is_array( $payload ) || empty( $payload ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Auth: Failed to decode token payload' );
			return false;
		}

		if ( ! isset( $payload['exp'] ) || ! is_numeric( $payload['exp'] ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Auth: Token missing required exp claim' );
			return false;
		}

		if ( time() > $payload['exp'] ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Auth: Token expired' );
			return false;
		}

		if ( ! isset( $payload['iss'] ) || $payload['iss'] !== sitestaffr_canonical_site_url() ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Auth: Token issuer missing or mismatched' );
			return false;
		}

		return $payload;
	}

	/**
	 * @param    string    $data    Data to sign.
	 * @return   string             Base64-URL-encoded HMAC-SHA256 signature.
	 */
	private static function generate_signature( $data ) {
		$secret = self::get_site_secret();
		$signature = hash_hmac( 'sha256', $data, $secret, true );

		return self::base64_url_encode( $signature );
	}

	/**
	 * Get or create the per-site signing secret (64 hex characters). Only its sha256
	 * hash is sent to the middleware, at registration.
	 *
	 * @return   string
	 */
	private static function get_site_secret() {
		$secret = get_option( 'sitestaffr_site_secret' );
		if ( ! $secret ) {
			$secret = bin2hex( random_bytes( 32 ) );
			update_option( 'sitestaffr_site_secret', $secret, false ); // Don't autoload
			SiteStaffr_Logger::legacy( 'SiteStaffr Auth: Generated new site secret' );
		}
		return $secret;
	}

	private static function base64_url_encode( $data ) {
		$encoded = base64_encode( $data );
		$encoded = strtr( $encoded, '+/', '-_' );
		$encoded = rtrim( $encoded, '=' );

		return $encoded;
	}

	private static function base64_url_decode( $data ) {
		$data = strtr( $data, '-_', '+/' );
		$remainder = strlen( $data ) % 4;
		if ( $remainder ) {
			$data .= str_repeat( '=', 4 - $remainder );
		}

		// Strict mode rejects invalid characters.
		return base64_decode( $data, true );
	}
}
