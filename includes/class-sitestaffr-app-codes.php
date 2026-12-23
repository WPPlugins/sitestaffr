<?php
/**
 * The SiteStaffr App's emailed codes, asked of the middleware (middleware #448, `/api/app/*`)
 * over the site's signed per-site channel, the same signature as the billing refresh
 * (SiteStaffr_Billing_State::maybe_refresh_cache()).
 *
 * The plugin never chooses where a code goes: it picks a masked entry of the site's "Who can sign
 * in" list by reference, and the middleware sends to the address behind it. Nothing here logs a
 * code, a challenge id or a full address.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_App_Codes {

	const TIMEOUT = 8;

	/** How long the masked list is kept: it changes only when Who can sign in does. */
	const RECIPIENTS_TTL = 300;

	const RECIPIENTS_CACHE = 'sitestaffr_app_code_recipients';

	/**
	 * The masked signers a code can go to.
	 *
	 * @param bool $fresh Skip the short cache.
	 * @return array<int,array{ref:string,label:string}>|WP_Error
	 */
	public static function recipients( $fresh = false ) {
		if ( ! $fresh ) {
			$cached = get_transient( self::RECIPIENTS_CACHE );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		if ( ! $fresh && get_transient( self::RECIPIENTS_CACHE . '_down' ) ) {
			return new WP_Error( 'unreachable' );
		}
		$body = self::post( '/api/app/code-recipients', array() );
		if ( is_wp_error( $body ) ) {
			// The locked page asks on every POST: don't let each one wait out the timeout again.
			set_transient( self::RECIPIENTS_CACHE . '_down', 1, MINUTE_IN_SECONDS );
			return $body;
		}
		$list = array();
		foreach ( isset( $body['recipients'] ) && is_array( $body['recipients'] ) ? $body['recipients'] : array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['ref'], $entry['label'] ) && is_string( $entry['ref'] ) && preg_match( '/^[0-9a-f]{16}\z/', $entry['ref'] ) && is_string( $entry['label'] ) ) {
				$list[] = array(
					'ref'   => $entry['ref'],
					'label' => sanitize_text_field( $entry['label'] ),
				);
			}
		}
		set_transient( self::RECIPIENTS_CACHE, $list, self::RECIPIENTS_TTL );
		return $list;
	}

	/**
	 * Emails a code to one signer, by reference (sign-in, where a person picks from the list).
	 *
	 * @param string $ref The entry's reference from recipients().
	 * @return array{challenge_id:string,sent_to:string}|WP_Error `too_many_codes`, `codes_paused`,
	 *         `invalid_recipient`, `unreachable` or the middleware's own code.
	 */
	public static function send( $ref ) {
		if ( ! is_string( $ref ) || ! preg_match( '/^[0-9a-f]{16}\z/', $ref ) ) {
			return new WP_Error( 'invalid_recipient' );
		}
		return self::send_code( array( 'recipient' => $ref ) );
	}

	/**
	 * Emails a code to one signer, by address: the App's step-up, to the pass's own address. The
	 * middleware sends only if the address is on Who can sign in now (middleware #494).
	 *
	 * @param string $email The address.
	 * @return array{challenge_id:string,sent_to:string}|WP_Error As send().
	 */
	public static function send_to_email( $email ) {
		$email = is_string( $email ) ? strtolower( trim( $email ) ) : '';
		// Not is_email(): it refuses non-ASCII addresses the middleware accepts as signers, and the
		// middleware decides membership anyway.
		if ( false === strpos( $email, '@' ) ) {
			return new WP_Error( 'invalid_recipient' );
		}
		return self::send_code( array( 'email' => $email ) );
	}

	/**
	 * The send-code call both forms share.
	 *
	 * @param array $who `recipient` or `email`.
	 * @return array{challenge_id:string,sent_to:string}|WP_Error
	 */
	private static function send_code( array $who ) {
		$brand = class_exists( 'SiteStaffr_Email_Notifications' ) && method_exists( 'SiteStaffr_Email_Notifications', 'brand_fields' )
			? SiteStaffr_Email_Notifications::brand_fields()
			: array();
		$body  = self::post( '/api/app/send-code', $who + array( 'brand' => $brand ) );
		if ( is_wp_error( $body ) ) {
			if ( 'invalid_recipient' === $body->get_error_code() ) {
				delete_transient( self::RECIPIENTS_CACHE ); // The list changed under us.
			}
			return $body;
		}
		if ( ! isset( $body['challenge_id'] ) || ! is_string( $body['challenge_id'] ) || ! preg_match( '/^[0-9a-f]{32}\z/', $body['challenge_id'] ) ) {
			return new WP_Error( 'unreachable' );
		}
		return array(
			'challenge_id' => $body['challenge_id'],
			'sent_to'      => isset( $body['sent_to'] ) && is_string( $body['sent_to'] ) ? sanitize_text_field( $body['sent_to'] ) : '',
		);
	}

	/**
	 * Checks a code.
	 *
	 * @param string      $challenge_id From send().
	 * @param string      $code         Six digits.
	 * @param string|null $ticket       Set to the single-use passkey setup ticket the middleware
	 *                                  returned with a right code (P9), '' without one.
	 * @return string|WP_Error The signer's email; `invalid_or_expired_code`, `codes_paused` or `unreachable`.
	 */
	public static function verify( $challenge_id, $code, &$ticket = null ) {
		$ticket = '';
		if ( ! is_string( $challenge_id ) || ! preg_match( '/^[0-9a-f]{32}\z/', $challenge_id ) || ! is_string( $code ) || ! preg_match( '/^\d{6}\z/', $code ) ) {
			return new WP_Error( 'invalid_or_expired_code' );
		}
		$body = self::post(
			'/api/app/verify-code',
			array(
				'challenge_id' => $challenge_id,
				'code'         => $code,
			)
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$email = isset( $body['email'] ) && is_string( $body['email'] ) ? strtolower( trim( $body['email'] ) ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'unreachable' );
		}
		if ( isset( $body['enroll_ticket'] ) && is_string( $body['enroll_ticket'] ) && preg_match( '/^[0-9a-f]{64}\z/', $body['enroll_ticket'] ) ) {
			$ticket = $body['enroll_ticket'];
		}
		return $email;
	}

	/**
	 * Whether an address is still on Who can sign in.
	 *
	 * @param string $email The grant's email.
	 * @return bool|WP_Error WP_Error when the middleware could not answer.
	 */
	public static function is_signer( $email ) {
		$body = self::post( '/api/app/is-signer', array( 'email' => (string) $email ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( ! array_key_exists( 'signer', $body ) || ! is_bool( $body['signer'] ) ) {
			return new WP_Error( 'unreachable' );
		}
		return $body['signer'];
	}

	/**
	 * One signed POST to the middleware. SiteStaffr_App_Passkeys uses it too.
	 *
	 * @param string $path   Route under the middleware URL.
	 * @param array  $fields Body fields beside the site's identity.
	 * @return array|WP_Error The decoded body on 200; WP_Error( the middleware's error, else `unreachable` ).
	 */
	public static function post( $path, array $fields ) {
		$secret = (string) get_option( 'sitestaffr_site_api_secret', '' );
		if ( '' === $secret ) {
			$secret = (string) get_option( 'sitestaffr_api_secret', '' );
		}
		$account_id      = (string) get_option( 'sitestaffr_account_id', '' );
		$installation_id = (string) get_option( 'sitestaffr_installation_id', '' );
		if ( '' === $secret || ( '' === $account_id && '' === $installation_id ) || ! defined( 'SITESTAFFR_MIDDLEWARE_URL' ) ) {
			return new WP_Error( 'unreachable' );
		}

		$payload = array_merge(
			array(
				'account_id'      => sanitize_text_field( $account_id ),
				'installation_id' => sanitize_text_field( $installation_id ),
				'site_url'        => esc_url_raw( sitestaffr_canonical_site_url() ),
			),
			$fields
		);
		$json      = wp_json_encode( $payload );
		$timestamp = (string) time();
		$signature = base64_encode( hash_hmac( 'sha256', $timestamp . '.' . $json, $secret, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the middleware's signature format.

		$response = wp_remote_post(
			rtrim( SITESTAFFR_MIDDLEWARE_URL, '/' ) . $path,
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array(
					'Content-Type'           => 'application/json',
					'X-SiteStaffr-Signature' => $signature,
					'X-SiteStaffr-Timestamp' => $timestamp,
				),
				'body'    => $json,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'unreachable' );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			$code = is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) && preg_match( '/^[a-z_]{1,64}\z/', $data['error'] ) ? $data['error'] : 'unreachable';
			return new WP_Error( $code );
		}
		return is_array( $data ) ? $data : new WP_Error( 'unreachable' );
	}
}
