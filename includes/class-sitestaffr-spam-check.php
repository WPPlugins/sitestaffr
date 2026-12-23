<?php
/**
 * The optional extra check for forms on a page (#466): Cloudflare Turnstile or Google
 * reCAPTCHA v3, verified on the server.
 *
 * The rule the whole class follows: a bot is turned away, but anything that is OUR problem
 * (the provider is down, the owner pasted a wrong secret) keeps the lead and marks it
 * "Not verified". A form must never silently stop sending.
 *
 * ⚠️ The secret key never leaves the server: public_config() and admin_view() are the only
 * shapes that reach a page, and neither carries it.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Spam_Check {

	const OPTION        = 'sitestaffr_spam_protection';
	const STATUS_OPTION = 'sitestaffr_spam_protection_status';
	/** Not autoloaded: when the check that pages must carry last changed (the effective provider or its site key). */
	const CHANGED_OPTION = 'sitestaffr_spam_protection_changed';
	/** For this long after such a change a cached page may still carry the old check, so "no token" is not proof of a bot. */
	const GRACE_SECONDS = 172800;
	const PROVIDERS     = array( 'none', 'turnstile', 'recaptcha' );
	const MIN_SCORE     = 0.5;
	const ACTION        = 'sitestaffr_form';
	const CHECK_TOKEN   = 'sitestaffr-check-keys';
	const TIMEOUT       = 5;
	/** The reCAPTCHA action of the card's Check keys test (its score and action are ignored). */
	const CHECK_ACTION  = 'sitestaffr_check';
	/**
	 * A proven key loses its proof only when the unclear refusals since the last pass came from at
	 * least this many different address ranges AND the last verified pass is at least PROOF_MIN_AGE old.
	 * One host, or a burst of fake tokens, cannot switch the check off for everyone.
	 */
	const PROOF_RANGES  = 10;
	const PROOF_MIN_AGE = 21600;
	/**
	 * #695: behind one proxy every visitor shares one address, so the range rule above can never fire.
	 * The proof also drops after this many refusals from the range the last pass itself came from, with
	 * no pass for PASS_RANGE_AGE. A range that never passed cannot use it; one that passed once, then
	 * sees no other pass for a day, can only reach Not verified (the capped cheap lane).
	 */
	const PASS_RANGE_REFUSALS = 10;
	const PASS_RANGE_AGE      = 86400;
	/**
	 * Tokens the provider turned down since the keys were saved, while no visitor has passed yet
	 * (#692). At TURNED_WARN the card says the keys may not belong together; the count stops at
	 * TURNED_CAP so a flood of fake tokens stops writing.
	 */
	const TURNED_WARN = 10;
	const TURNED_CAP  = 999;

	const PASSED       = 'passed';
	const NOT_VERIFIED = 'not_verified';
	const BOT          = 'bot';
	const OFF          = 'off';
	/**
	 * verify() only: Not verified because Google gave an unclear refusal (not a rejected secret, an
	 * outage or the grace window). The endpoint stores it as Not verified but keeps its cost low:
	 * no Salesforce push, email only from the Not verified allowance, its own hourly bucket.
	 */
	const UNCLEAR      = 'unclear';

	/** Longest token read for each provider; real reCAPTCHA tokens run about 1,700 characters. */
	const TOKEN_MAX = array(
		'turnstile' => 2048,
		'recaptcha' => 4096,
	);

	const VERIFY_URLS = array(
		'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
		'recaptcha' => 'https://www.google.com/recaptcha/api/siteverify',
	);

	/** Error codes that mean the secret is wrong, not the visitor. */
	const SECRET_ERRORS = array( 'invalid-input-secret', 'missing-input-secret' );

	private static function blank() {
		return array(
			'provider' => 'none',
			'keys'     => array(
				'turnstile' => array( 'site_key' => '', 'secret_key' => '' ),
				'recaptcha' => array( 'site_key' => '', 'secret_key' => '' ),
			),
		);
	}

	public static function settings() {
		return self::normalize( get_option( self::OPTION, array() ) );
	}

	/**
	 * The settings as the database holds them right now. get_option() caches for the rest of the
	 * request, so it can never show that another request (the owner saving new keys) changed them while
	 * Google was answering. This reads the row itself.
	 */
	private static function stored_settings() {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::OPTION ) );
		return self::normalize( null === $raw ? array() : maybe_unserialize( $raw ) );
	}

	private static function normalize( $stored ) {
		$stored = is_array( $stored ) ? $stored : array();
		$out    = self::blank();

		if ( isset( $stored['provider'] ) && in_array( $stored['provider'], self::PROVIDERS, true ) ) {
			$out['provider'] = $stored['provider'];
		}
		foreach ( array( 'turnstile', 'recaptcha' ) as $name ) {
			foreach ( array( 'site_key', 'secret_key' ) as $field ) {
				if ( isset( $stored['keys'][ $name ][ $field ] ) ) {
					$out['keys'][ $name ][ $field ] = self::clean_key( $stored['keys'][ $name ][ $field ] );
				}
			}
		}

		return $out;
	}

	/** The provider that actually runs: the chosen one, or 'none' when it is missing a key. */
	public static function provider() {
		return self::effective( self::settings() )[0];
	}

	public static function provider_name( $provider ) {
		$names = array(
			'turnstile' => __( 'Cloudflare Turnstile', 'sitestaffr' ),
			'recaptcha' => __( 'Google reCAPTCHA', 'sitestaffr' ),
		);
		return isset( $names[ $provider ] ) ? $names[ $provider ] : '';
	}

	/** Whether a page that says it carries this provider and site key carries the check saved now. */
	public static function is_current_check( $provider, $site_key ) {
		list( $now, $key ) = self::effective( self::settings() );
		return is_string( $provider ) && is_string( $site_key ) && 'none' !== $now && $provider === $now && hash_equals( $key, $site_key );
	}

	/** What the page may know. Never the secret. */
	public static function public_config() {
		$provider = self::provider();
		$site_key = 'none' === $provider ? '' : self::settings()['keys'][ $provider ]['site_key'];

		return array(
			'provider' => $provider,
			'site_key' => $site_key,
		);
	}

	/** Settings for the Settings card: each secret replaced by whether one is stored. */
	public static function admin_view( $settings ) {
		foreach ( array( 'turnstile', 'recaptcha' ) as $name ) {
			$settings['keys'][ $name ]['has_secret'] = '' !== $settings['keys'][ $name ]['secret_key'];
			unset( $settings['keys'][ $name ]['secret_key'] );
		}
		return $settings;
	}

	/**
	 * Store the card's values. An empty secret field keeps the stored secret, because the card
	 * never shows it back. Not autoloaded: only the form endpoint and the card read it.
	 */
	public static function save( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = self::settings();
		$next    = $current;

		// No provider in the input means "leave the choice alone"; a value that is not one of
		// ours becomes none.
		if ( isset( $input['provider'] ) ) {
			$provider         = (string) $input['provider'];
			$next['provider'] = in_array( $provider, self::PROVIDERS, true ) ? $provider : 'none';
		}

		foreach ( array( 'turnstile', 'recaptcha' ) as $name ) {
			if ( isset( $input['keys'][ $name ]['site_key'] ) ) {
				$next['keys'][ $name ]['site_key'] = self::clean_key( $input['keys'][ $name ]['site_key'] );
			}
			$secret = isset( $input['keys'][ $name ]['secret_key'] ) ? self::clean_key( $input['keys'][ $name ]['secret_key'] ) : '';
			if ( '' !== $secret ) {
				$next['keys'][ $name ]['secret_key'] = $secret;
			}
		}

		update_option( self::OPTION, $next, false );
		if ( $next !== $current ) {
			delete_option( self::STATUS_OPTION );
		}
		if ( self::effective( $next ) !== self::effective( $current ) ) {
			// "The check could not load" reports were about the old check.
			SiteStaffr_Public_Request_Guards::form_bucket_clear( 'check_fail', 'all' );
			// Pages cached before this save still carry the old check (or none) and will post no
			// token; verify() treats that as Not verified for GRACE_SECONDS, not as a bot.
			update_option( self::CHANGED_OPTION, time(), false );
		}

		return $next;
	}

	/** What a page carries for these settings: the provider that runs and its site key. */
	private static function effective( $settings ) {
		$provider = $settings['provider'];
		if ( 'none' === $provider || '' === $settings['keys'][ $provider ]['site_key'] || '' === $settings['keys'][ $provider ]['secret_key'] ) {
			return array( 'none', '' );
		}
		return array( $provider, $settings['keys'][ $provider ]['site_key'] );
	}

	/** Whether the check changed in the last 48 hours, so a cached page may not carry it yet. */
	public static function in_grace() {
		$changed = (int) get_option( self::CHANGED_OPTION, 0 );
		return $changed > 0 && time() - $changed < self::GRACE_SECONDS;
	}

	/** End the 48 hour grace now: the owner says no cached page still carries the old check. */
	public static function end_grace() {
		delete_option( self::CHANGED_OPTION );
	}

	/** Visitors in the last 24 hours whose page could not load the check (kept or refused, see below). */
	public static function check_failures() {
		return 'none' === self::provider() ? 0 : SiteStaffr_Public_Request_Guards::form_bucket_count( 'check_fail', 'all' );
	}

	/**
	 * The Settings card's warning about the last 24 hours of failed check loads, null when there were
	 * none. The outcome follows verify(): a reCAPTCHA page posts without a token, and the lead was kept
	 * as Not verified while the keys are not proven or in the grace window; otherwise it was refused.
	 * A Turnstile page never posts without a token, so its forms did not send. Dropped proof keeps
	 * leads too, but its own status line already explains, and "no visitor has passed" would be untrue.
	 *
	 * @return array{outcome: string, headline: string, detail: string}|null
	 */
	public static function check_failure_warning() {
		$count = self::check_failures();
		if ( $count < 1 ) {
			return null;
		}
		$status = self::status();
		if ( 'recaptcha' === self::provider() && ( ! $status['proven'] || self::in_grace() ) ) {
			$detail = __( 'Their leads were kept and marked Not verified.', 'sitestaffr' );
			if ( ! $status['proven'] && ! $status['dropped'] ) {
				$detail .= ' ' . __( 'No visitor has passed the check with these keys yet, so the site key is likely wrong or not allowed for this site. Use Check keys to test it.', 'sitestaffr' );
			}
			return array(
				'outcome'  => 'kept',
				/* translators: %d: number of visitors. */
				'headline' => sprintf( _n( "%d visitor could not load Google's check in the last 24 hours.", "%d visitors could not load Google's check in the last 24 hours.", $count, 'sitestaffr' ), $count ),
				'detail'   => $detail,
			);
		}
		return array(
			'outcome'  => 'refused',
			/* translators: %d: number of visitors. */
			'headline' => sprintf( _n( '%d visitor could not load the check in the last 24 hours, so their form did not send.', '%d visitors could not load the check in the last 24 hours, so their form did not send.', $count, 'sitestaffr' ), $count ),
			'detail'   => __( 'One or two is normal (some browsers block these checks). More usually means the site key is wrong or not allowed for this site. Use Check keys to test it.', 'sitestaffr' ),
		);
	}

	/**
	 * Check one visitor's token.
	 *
	 * @param string $token  The token the page posted.
	 * @param string $remote The connecting address (REMOTE_ADDR). Only its /24 (IPv4) or /48 (IPv6) is
	 *                       used, hashed, to tell how many different networks Google turned down.
	 * @param array|null $rendered What the page says it was rendered with: array( 'provider' => ..,
	 *                       'site_key' => .. ), or null when the page did not say. Only read in the
	 *                       grace window, where "no token" is already forgiven, so it grants nothing more.
	 * @param bool   $check_failed The page says the provider's script could not load or give a token (#693).
	 *                       Anyone can claim it, so it only keeps a lead where a fake token already would.
	 * @return string PASSED | NOT_VERIFIED | UNCLEAR | BOT | OFF. UNCLEAR is Not verified for display.
	 */
	public static function verify( $token, $remote = '', $rendered = null, $check_failed = false ) {
		list( $provider, $site_key ) = self::effective( self::settings() );
		if ( 'none' === $provider ) {
			return self::OFF;
		}

		// A page cached before the change (in a cache the purge cannot reach) still runs the old check:
		// its token is for another provider or site key and can never pass. In the grace window that is
		// the same as carrying no token, not a bot.
		if (
			is_array( $rendered ) && isset( $rendered['provider'], $rendered['site_key'] )
			&& is_string( $rendered['provider'] ) && is_string( $rendered['site_key'] )
			&& ( $rendered['provider'] !== $provider || ! hash_equals( $site_key, $rendered['site_key'] ) )
			&& self::in_grace()
		) {
			return self::NOT_VERIFIED;
		}

		$token = trim( (string) $token );
		if ( '' === $token || strlen( $token ) > self::TOKEN_MAX[ $provider ] ) {
			// The widget always sends a token once the provider's script ran. None means a
			// script that never ran: a bot posting straight to the endpoint. The exception is the
			// 48 hours after the owner changed the check: a page cached before the change has no
			// widget, so a real visitor's lead is kept and marked Not verified instead.
			if ( self::in_grace() ) {
				return self::NOT_VERIFIED;
			}
			// #693: reCAPTCHA keys that have never passed here may be keys Google will not run on this
			// site (another domain, a v2 key), and then every visitor lands here. With such keys a fake
			// token is already kept as UNCLEAR, so keeping this one the same way lets no bot in that was
			// not in already. Nothing is counted: it says nothing about the secret. Proven keys do run
			// here, so a missing token stays a bot.
			if ( true === $check_failed && '' === $token && 'recaptcha' === $provider && ! self::status()['proven'] ) {
				return self::UNCLEAR;
			}
			return self::BOT;
		}

		// The keys can change while Google is answering. $live says the answer is still about the
		// saved keys; when it is not, the verdict stands for this visitor but nothing is written.
		$fingerprint = self::fingerprint( $provider );
		$reply       = self::post( $provider, self::settings()['keys'][ $provider ]['secret_key'], $token );
		$live        = self::still_current( $provider, $fingerprint );

		if ( 'ok' !== $reply['state'] ) {
			// Our problem (a rejected secret, the provider down): keep the lead, mark it, count the failure.
			if ( $live ) {
				self::record( $reply['state'], $provider );
			}
			return self::NOT_VERIFIED;
		}

		// A bot's answer says nothing about whether the keys work, so it is never recorded as ok: it
		// must not show "Working" or clear a failure streak. Only a real verified success does.
		$body = $reply['body'];
		if ( empty( $body['success'] ) ) {
			if ( 'recaptcha' === $provider && self::is_ambiguous_refusal( $body ) ) {
				return self::unclear( (string) $remote, $live );
			}
			return self::turned_away( $provider, $live );
		}
		if ( 'recaptcha' === $provider && ( isset( $body['score'] ) ? (float) $body['score'] : 0.0 ) < self::MIN_SCORE ) {
			return self::turned_away( $provider, $live );
		}
		// A token made for another action, or on another site's page (a key that lists more than one
		// address), is not a visitor of this form, and must never prove the keys. Both providers
		// name the action and the host in their answer.
		$action = isset( $body['action'] ) && is_string( $body['action'] ) ? $body['action'] : '';
		if ( self::ACTION !== $action || ! self::host_matches( $body ) ) {
			return self::turned_away( $provider, $live );
		}

		// A reCAPTCHA success for this site's own host is Google confirming the key pair: proof.
		if ( $live ) {
			self::record( 'ok', $provider, 'recaptcha' === $provider, true, (string) $remote );
		}
		return self::PASSED;
	}

	/**
	 * A token the provider answered about and did not accept: a bot. Counted for the card while no
	 * visitor has passed since the keys were saved, because keys that do not belong together turn
	 * every real visitor away exactly like this. Not counted in the grace window (a cached page may
	 * carry the old key) or when the keys changed while the provider was answering.
	 *
	 * @return string BOT.
	 */
	private static function turned_away( $provider, $live ) {
		if ( $live && ! self::in_grace() ) {
			$status = self::status();
			if ( ! $status['visitor_pass'] && $status['turned'] < self::TURNED_CAP ) {
				self::store( $provider, array( 'turned' => $status['turned'] + 1 ) );
			}
		}
		return self::BOT;
	}

	/**
	 * "Check keys" on the Settings card.
	 *
	 * Turnstile checks the secret before the token, so a wrong secret answers "invalid-input-secret"
	 * (HTTP 400) and a right one answers "invalid-input-response" to a dummy token. That difference
	 * is the test, so Turnstile is checked with a dummy token.
	 *
	 * reCAPTCHA does not do that. Measured on 2026-11-03 against www.google.com/recaptcha/api/siteverify
	 * with a v3 key made in the Google admin console (which now puts keys in a Google Cloud project):
	 * a wrong secret with a real, fresh token, a garbage secret with a dummy token, and the right
	 * secret with a dummy token ALL answer HTTP 200 {"success":false,"error-codes":["invalid-input-response"]}.
	 * Google never answered "invalid-input-secret" for these keys. Only the right secret with a real,
	 * fresh token answers success:true (with a hostname). So a dummy token proves nothing, and
	 * reCAPTCHA is checked with a real token the card gets from grecaptcha.execute(): a success
	 * proves the keys; "invalid-input-response" on that fresh token means the secret is wrong. No
	 * token (the script did not load, execute failed, 10 seconds passed) means the site key was not
	 * accepted for this address or Google could not be reached, and nothing is recorded.
	 *
	 * @param string $provider turnstile | recaptcha.
	 * @param string $token    A real reCAPTCHA token from the card. Ignored for Turnstile.
	 * @param string $remote   The owner's connecting address, used only as verify() uses a visitor's.
	 * @return array{state:string,message:string} state: ok | bad_secret | unreachable | missing | not_accepted | wrong_site | retry.
	 */
	public static function check_keys( $provider, $token = '', $remote = '' ) {
		if ( ! in_array( $provider, array( 'turnstile', 'recaptcha' ), true ) ) {
			return array( 'state' => 'missing', 'message' => __( 'Choose Cloudflare Turnstile or Google reCAPTCHA first.', 'sitestaffr' ) );
		}
		$keys = self::settings()['keys'][ $provider ];
		if ( '' === $keys['site_key'] || '' === $keys['secret_key'] ) {
			return array( 'state' => 'missing', 'message' => __( 'Add both keys, save, then check them.', 'sitestaffr' ) );
		}

		if ( 'recaptcha' === $provider ) {
			return self::check_recaptcha( $keys['secret_key'], trim( (string) $token ), (string) $remote );
		}

		$fingerprint = self::fingerprint( $provider );
		$reply       = self::post( $provider, $keys['secret_key'], self::CHECK_TOKEN );
		if ( ! self::still_current( $provider, $fingerprint ) ) {
			return self::changed_meanwhile();
		}

		self::record( $reply['state'], $provider );

		return array(
			'state'   => $reply['state'],
			'message' => self::status_text(),
		);
	}

	/** The reCAPTCHA half of check_keys(): a real token from the card, the saved secret. */
	private static function check_recaptcha( $secret, $token, $remote = '' ) {
		if ( '' === $token || strlen( $token ) > self::TOKEN_MAX['recaptcha'] ) {
			return array(
				'state'   => 'not_accepted',
				'message' => __( 'Google did not give this page a token. The site key may not be allowed for this site\'s address (Google refuses addresses that are not on the key\'s list), or Google could not be reached. Check the key\'s domain list in the reCAPTCHA admin, then try again.', 'sitestaffr' ),
			);
		}

		$fingerprint = self::fingerprint( 'recaptcha' );
		$reply       = self::post( 'recaptcha', $secret, $token );
		if ( ! self::still_current( 'recaptcha', $fingerprint ) ) {
			return self::changed_meanwhile();
		}

		if ( 'ok' !== $reply['state'] ) {
			self::record( $reply['state'], 'recaptcha' );
			return array( 'state' => $reply['state'], 'message' => self::status_text() );
		}

		$body = $reply['body'];
		if ( ! empty( $body['success'] ) && ! empty( $body['hostname'] ) ) {
			if ( ! self::host_matches( $body ) ) {
				// Google answered for another address: this proves nothing about this site.
				return array(
					'state'   => 'wrong_site',
					'message' => __( 'The key answered for a different site. Google tied this check to another address, so it does not prove the keys work here. Check the key\'s domain list in the reCAPTCHA admin, then try again.', 'sitestaffr' ),
				);
			}
			// The score and action are ignored here: an admin's browser may score low.
			self::record( 'ok', 'recaptcha', true, false, $remote );
			return array( 'state' => 'ok', 'message' => self::status_text() );
		}

		if ( empty( $body['success'] ) && self::is_ambiguous_refusal( $body ) ) {
			// A fresh token from this very page was refused: Google cannot match it to this secret.
			self::record( 'bad_secret', 'recaptcha' );
			return array( 'state' => 'bad_secret', 'message' => self::status_text() );
		}

		// Another refusal (a used or expired token, a malformed request): not an answer about the keys.
		return array(
			'state'   => 'retry',
			'message' => __( 'Google turned that test down without saying why. Try Check keys again.', 'sitestaffr' ),
		);
	}

	/** A reCAPTCHA refusal that does not say what was wrong: no error codes, or only invalid-input-response. */
	private static function is_ambiguous_refusal( $body ) {
		$errors = isset( $body['error-codes'] ) && is_array( $body['error-codes'] ) ? $body['error-codes'] : array();
		return array() === array_diff( $errors, array( 'invalid-input-response' ) );
	}

	/**
	 * A visitor's reCAPTCHA token was refused with no reason that points at the visitor. Google
	 * answers the same for a wrong secret and a fake token, so the keys decide what this means:
	 * - in the 48 hour grace window (a cached page may carry the old key): Not verified, not counted;
	 * - not proven since they were saved: probably our problem, so keep the lead (UNCLEAR, which the
	 *   endpoint keeps cheap) and count it for the card;
	 * - proven: probably a bot, so turn it away. The proof is dropped (later visitors are then kept,
	 *   as UNCLEAR) only when the refusals since the last pass came from PROOF_RANGES different
	 *   address ranges and the last pass is at least PROOF_MIN_AGE old, so fake tokens from a few
	 *   hosts cannot turn the check off for everyone; or (#695, one proxy) when PASS_RANGE_REFUSALS
	 *   came from the range of the last pass itself and that pass is at least PASS_RANGE_AGE old.
	 * None of this touches the ok / bad_secret / unreachable record. $live is false when the keys
	 * changed while Google was answering: the answer is about keys no longer saved and is not counted.
	 *
	 * @return string NOT_VERIFIED | UNCLEAR | BOT.
	 */
	private static function unclear( $remote, $live ) {
		if ( self::in_grace() ) {
			return self::NOT_VERIFIED;
		}
		if ( ! $live ) {
			return self::UNCLEAR;
		}

		$status = self::status();

		if ( ! $status['proven'] ) {
			self::store( 'recaptcha', array( 'rejected' => $status['rejected'] + 1 ) );
			return self::UNCLEAR;
		}

		// Counted whatever the address range, so a site behind one proxy (where the range rule can never
		// fire) still shows the card's warning when a proven key keeps being turned down.
		$refused = $status['refused'] + 1;
		$ranges  = $status['ranges'];
		$range   = self::range_hash( $remote );
		if ( '' !== $range && count( $ranges ) < self::PROOF_RANGES && ! in_array( $range, $ranges, true ) ) {
			$ranges[] = $range;
		}
		$from_pass    = '' !== $range && '' !== $status['pass_range'] && hash_equals( $status['pass_range'], $range );
		$pass_refused = $status['pass_range_refused'] + ( $from_pass ? 1 : 0 );
		$age          = time() - $status['passed_at'];
		if (
			( count( $ranges ) >= self::PROOF_RANGES && $age >= self::PROOF_MIN_AGE )
			|| ( $pass_refused >= self::PASS_RANGE_REFUSALS && $age >= self::PASS_RANGE_AGE )
		) {
			self::store( 'recaptcha', array( 'proven' => false, 'fingerprint' => '', 'ranges' => array(), 'dropped' => true, 'rejected' => 0, 'refused' => 0, 'pass_range' => '', 'pass_range_refused' => 0 ) );
		} else {
			self::store( 'recaptcha', array( 'ranges' => $ranges, 'refused' => $refused, 'pass_range_refused' => $pass_refused ) );
		}
		return self::BOT;
	}

	/** A short hash of the visitor's network (IPv4 /24, IPv6 /48), '' when the address is unreadable. Never the address. */
	private static function range_hash( $address ) {
		$packed = '' !== $address && false !== filter_var( $address, FILTER_VALIDATE_IP ) ? @inet_pton( $address ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $packed ) {
			return '';
		}
		if ( 16 === strlen( $packed ) && '00000000000000000000ffff' === bin2hex( substr( $packed, 0, 12 ) ) ) {
			$packed = substr( $packed, 12 ); // An IPv4 visitor seen through an IPv6 socket.
		}
		if ( 4 === strlen( $packed ) ) {
			$network = 'v4:' . bin2hex( substr( $packed, 0, 3 ) );
		} elseif ( 16 === strlen( $packed ) ) {
			$network = 'v6:' . bin2hex( substr( $packed, 0, 6 ) ); // A /48, the same network the host48 rate bucket uses.
		} else {
			return '';
		}
		return substr( hash_hmac( 'sha256', 'range|' . $network, wp_salt( 'auth' ) ), 0, 12 );
	}

	/** Identifies one provider's saved keys without storing them: changes when either key changes. */
	private static function fingerprint( $provider, $settings = null ) {
		$settings = null === $settings ? self::settings() : $settings;
		$keys     = $settings['keys'][ $provider ];
		return hash_hmac( 'sha256', $keys['site_key'] . '|' . $keys['secret_key'], wp_salt() );
	}

	/**
	 * Whether the provider and keys in the database are still the ones a request started with. Read
	 * from the database, not get_option(), which would answer from this request's cache and never
	 * see another request's save.
	 */
	private static function still_current( $provider, $fingerprint ) {
		$stored = self::stored_settings();
		return self::effective( $stored )[0] === $provider && hash_equals( $fingerprint, self::fingerprint( $provider, $stored ) );
	}

	private static function changed_meanwhile() {
		return array(
			'state'   => 'retry',
			'message' => __( 'The keys were changed while this was being checked. Use Check keys again.', 'sitestaffr' ),
		);
	}

	/**
	 * Whether Google's hostname is one of this site's own hosts (case, a leading www. and Unicode
	 * spelling do not matter). See allowed_hosts().
	 */
	private static function host_matches( $body ) {
		$got = isset( $body['hostname'] ) && is_string( $body['hostname'] ) ? self::normalize_host( $body['hostname'] ) : '';
		return '' !== $got && in_array( $got, self::allowed_hosts(), true );
	}

	/**
	 * The hosts a reCAPTCHA answer may name: the home address host, the site address host, and any
	 * added through the `sitestaffr_spam_allowed_hosts` filter (an array of hosts, for a site that
	 * serves pages on another name than its WordPress address). Normalized, no blanks, no repeats.
	 *
	 * @return string[]
	 */
	public static function allowed_hosts() {
		$hosts = array(
			wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
			wp_parse_url( site_url( '/' ), PHP_URL_HOST ),
		);
		$extra = apply_filters( 'sitestaffr_spam_allowed_hosts', array() );
		if ( is_array( $extra ) ) {
			$hosts = array_merge( $hosts, $extra );
		}

		$out = array();
		foreach ( $hosts as $host ) {
			$host = is_string( $host ) ? self::normalize_host( $host ) : '';
			if ( '' !== $host ) {
				$out[ $host ] = $host;
			}
		}
		return array_values( $out );
	}

	/** Lowercase, no leading www., Unicode hosts as punycode (intl when present, else the encoder WordPress ships). */
	public static function normalize_host( $host ) {
		$host = strtolower( trim( (string) $host ) );
		if ( '' !== $host && preg_match( '/[^\x00-\x7F]/', $host ) ) {
			$host  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $host, 'UTF-8' ) : $host;
			$ascii = false;
			if ( function_exists( 'idn_to_ascii' ) && defined( 'INTL_IDNA_VARIANT_UTS46' ) ) {
				$ascii = idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
			} else {
				$encoder = class_exists( '\WpOrg\Requests\IdnaEncoder' ) ? '\WpOrg\Requests\IdnaEncoder' : ( class_exists( 'Requests_IDNAEncoder' ) ? 'Requests_IDNAEncoder' : '' );
				if ( '' !== $encoder ) {
					try {
						$ascii = $encoder::encode( $host );
					} catch ( \Exception $e ) {
						$ascii = false;
					}
				}
			}
			$host = is_string( $ascii ) && '' !== $ascii ? strtolower( $ascii ) : $host;
		}
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	public static function status() {
		$status = get_option( self::STATUS_OPTION, array() );
		$status = is_array( $status ) ? $status : array();

		$fingerprint = isset( $status['fingerprint'] ) && is_string( $status['fingerprint'] ) ? $status['fingerprint'] : '';
		$ranges      = array();
		if ( isset( $status['ranges'] ) && is_array( $status['ranges'] ) ) {
			foreach ( array_slice( $status['ranges'], 0, self::PROOF_RANGES ) as $range ) {
				if ( is_string( $range ) && 1 === preg_match( '/^[0-9a-f]{12}$/', $range ) ) {
					$ranges[] = $range;
				}
			}
		}

		$pass_range = isset( $status['pass_range'] ) && is_string( $status['pass_range'] ) && 1 === preg_match( '/^[0-9a-f]{12}$/', $status['pass_range'] ) ? $status['pass_range'] : '';

		return array(
			'state'       => isset( $status['state'] ) ? (string) $status['state'] : '',
			'provider'    => isset( $status['provider'] ) ? (string) $status['provider'] : '',
			'checked_at'  => isset( $status['checked_at'] ) ? (int) $status['checked_at'] : 0,
			'failures'    => isset( $status['failures'] ) ? (int) $status['failures'] : 0,
			'since'       => isset( $status['since'] ) ? (int) $status['since'] : 0,
			// reCAPTCHA only. proven: a real verified success for the keys saved now (the stored
			// fingerprint must match them). passed_at: when that pass happened. rejected: turn-downs
			// counted while not proven. ranges: short hashes of the address ranges Google turned down
			// since the last pass, at most PROOF_RANGES. dropped: the proof was dropped for lack of passes.
			'proven'      => ! empty( $status['proven'] ) && '' !== $fingerprint && hash_equals( $fingerprint, self::fingerprint( 'recaptcha' ) ),
			'fingerprint' => $fingerprint,
			'passed_at'   => isset( $status['passed_at'] ) ? (int) $status['passed_at'] : 0,
			'rejected'    => isset( $status['rejected'] ) ? (int) $status['rejected'] : 0,
			'ranges'      => $ranges,
			'dropped'     => ! empty( $status['dropped'] ),
			// Unclear refusals since the last pass while the keys were proven, counted whatever the range.
			'refused'     => isset( $status['refused'] ) ? max( 0, (int) $status['refused'] ) : 0,
			// pass_range: short hash of the range the last proving pass came from ('' unknown).
			// pass_range_refused: of the refusals since that pass, those from that same range.
			'pass_range'         => $pass_range,
			'pass_range_refused' => isset( $status['pass_range_refused'] ) ? max( 0, (int) $status['pass_range_refused'] ) : 0,
			// Either provider. turned: tokens turned down since the keys were saved while no visitor had
			// passed. visitor_pass: a real visitor's token has passed with these keys.
			'turned'       => isset( $status['turned'] ) ? max( 0, (int) $status['turned'] ) : 0,
			'visitor_pass' => ! empty( $status['visitor_pass'] ),
		);
	}

	/** One line for the Settings card. '' before anything was checked. */
	public static function status_text() {
		$selected = self::settings()['provider'];
		if ( 'none' !== $selected && 'none' === self::provider() ) {
			// One key is missing, so the check is not running: forms use the built-in protection.
			return __( 'Add both keys to turn this on. Until then, forms use the built-in protection only.', 'sitestaffr' );
		}

		$status = self::status();
		if ( '' !== $status['provider'] && $status['provider'] !== $selected ) {
			// The result belongs to the provider that was selected before; say nothing about it.
			return __( 'Not checked yet.', 'sitestaffr' );
		}
		// Older rows have no provider: fall back to the selected one.
		$name = self::provider_name( '' !== $status['provider'] ? $status['provider'] : $selected );

		// A rejected secret and an unreachable Google say more than a count of turn-downs, so they win.
		if ( 'recaptcha' === $selected && ! $status['proven'] && ! in_array( $status['state'], array( 'bad_secret', 'unreachable' ), true ) ) {
			if ( $status['dropped'] ) {
				// Keys that did pass once, then many visitors in a row were refused: not "none has passed".
				return __( 'Google has turned down checks from many visitors since the last one passed. The secret key may have been changed or deleted at Google. Use Check keys to test it.', 'sitestaffr' );
			}
			if ( $status['rejected'] > 0 ) {
				/* translators: %d: number of checks Google turned down. */
				return sprintf( _n( 'Google turned down %d check since these keys were saved, and none has passed. The secret key may be wrong. Use Check keys to test it.', 'Google turned down %d checks since these keys were saved, and none has passed. The secret key may be wrong. Use Check keys to test it.', $status['rejected'], 'sitestaffr' ), $status['rejected'] );
			}
		}

		if ( $status['turned'] >= self::TURNED_WARN && ! $status['visitor_pass'] && ! in_array( $status['state'], array( 'bad_secret', 'unreachable' ), true ) ) {
			/* translators: 1: provider name, e.g. "Cloudflare Turnstile", 2: number of visitors. */
			return sprintf( __( '%1$s has turned away %2$d visitors since these keys were saved, and none has passed. The site key and the secret key may not belong together, or the key may be for another site. Compare both with your %1$s dashboard.', 'sitestaffr' ), $name, $status['turned'] );
		}

		switch ( $status['state'] ) {
			case 'ok':
				// Proven keys that keep being turned down, with no pass for a day: say so, even when the range
				// rule cannot fire (every visitor arrives through one proxy address).
				if ( 'recaptcha' === $selected && $status['proven'] && $status['refused'] > 0 && $status['passed_at'] > 0 && time() - $status['passed_at'] > DAY_IN_SECONDS ) {
					/* translators: %s: date of the last check that passed, e.g. "Nov 2". */
					return sprintf( __( 'Google has turned down visitors since the last check passed on %s. The secret key may have been changed at Google. Use Check keys to test it.', 'sitestaffr' ), wp_date( 'M j', $status['passed_at'] ) );
				}
				if ( time() - $status['checked_at'] < 120 ) {
					return __( 'Working. Checked just now.', 'sitestaffr' );
				}
				/* translators: %s: time since the last check, e.g. "5 mins". */
				return sprintf( __( 'Working. Last checked %s ago.', 'sitestaffr' ), human_time_diff( $status['checked_at'], time() ) );
			case 'bad_secret':
				/* translators: %s: provider name, e.g. "Cloudflare Turnstile". */
				$text = sprintf( __( '%s did not accept the secret key. Forms still send. Leads are marked Not verified until the key is fixed.', 'sitestaffr' ), $name );
				break;
			case 'unreachable':
				/* translators: %s: provider name, e.g. "Cloudflare Turnstile". */
				$text = sprintf( __( '%s could not be reached. Forms still send. Leads are marked Not verified until it answers.', 'sitestaffr' ), $name );
				break;
			default:
				return '';
		}

		if ( $status['failures'] > 1 && $status['since'] > 0 ) {
			/* translators: 1: number of failed checks, 2: date and time of the first failure. */
			$text .= ' ' . sprintf( __( 'Failed %1$d times since %2$s.', 'sitestaffr' ), $status['failures'], wp_date( 'M j, g:i a', $status['since'] ) );
		}

		return $text;
	}

	/** The provider's script for the page, '' when the check is off. */
	public static function script_url() {
		$config = self::public_config();
		if ( 'turnstile' === $config['provider'] ) {
			return 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
		}
		if ( 'recaptcha' === $config['provider'] ) {
			return 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( $config['site_key'] );
		}
		return '';
	}

	/**
	 * One siteverify call. The visitor's address is not sent (remoteip is optional for both
	 * providers, and sending it would share it with a third party for no gain).
	 *
	 * @return array{state:string,body:array} state: ok (the provider answered about the token) | bad_secret | unreachable.
	 */
	private static function post( $provider, $secret, $token ) {
		$response = wp_remote_post(
			self::VERIFY_URLS[ $provider ],
			array(
				'timeout' => self::TIMEOUT,
				'body'    => array(
					'secret'   => $secret,
					'response' => $token,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'state' => 'unreachable', 'body' => array() );
		}

		// Read the body and its error codes before the status. Turnstile answers a wrong secret with
		// HTTP 400 "invalid-input-secret". reCAPTCHA does NOT name a wrong secret: measured on
		// 2026-11-03, a wrong secret answers HTTP 200 "invalid-input-response", the same as a fake
		// token. So for reCAPTCHA that answer reaches 'ok' here and the caller decides what it means.
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			return array( 'state' => 'unreachable', 'body' => array() );
		}

		$errors = isset( $body['error-codes'] ) && is_array( $body['error-codes'] ) ? $body['error-codes'] : array();
		if ( array_intersect( self::SECRET_ERRORS, $errors ) ) {
			return array( 'state' => 'bad_secret', 'body' => $body ); // At any status.
		}
		// Only the provider's own trouble (5xx, internal-error, rate limiting, a reply that is not a
		// siteverify answer at all) is unreachable. A JSON refusal with other codes at 4xx is an
		// answer about the visitor: a bot.
		if ( $code >= 500 || 429 === $code || ! array_key_exists( 'success', $body ) || in_array( 'internal-error', $errors, true ) ) {
			return array( 'state' => 'unreachable', 'body' => $body );
		}

		return array( 'state' => 'ok', 'body' => $body );
	}

	/**
	 * Record a result for the card. Only a real verified success is 'ok'. $visitor marks a visitor's
	 * own pass (see turned_away()). $proves marks a reCAPTCHA
	 * success that proves the keys work: it stores the keys' fingerprint and resets the rejection
	 * counter and the address ranges. A rejected secret drops the proof. Callers record only while
	 * the keys that answered are still the saved ones.
	 */
	private static function record( $state, $provider, $proves = false, $visitor = false, $remote = '' ) {
		$previous = self::status();
		$now      = time();

		if ( 'ok' === $state ) {
			$next = array( 'state' => 'ok', 'checked_at' => $now, 'failures' => 0, 'since' => 0 );
			if ( $visitor ) {
				// A real visitor passed (not the card's Check keys): the keys belong together.
				$next['visitor_pass'] = true;
				$next['turned']       = 0;
			}
			if ( $proves ) {
				// The fingerprint ties the proof to the keys that passed; any other keys read as not proven.
				$next['proven']             = true;
				$next['fingerprint']        = self::fingerprint( $provider );
				$next['passed_at']          = $now;
				$next['rejected']           = 0;
				$next['refused']            = 0;
				$next['ranges']             = array();
				$next['dropped']            = false;
				$next['pass_range']         = self::range_hash( (string) $remote );
				$next['pass_range_refused'] = 0;
			}
		} else {
			$was_failing = in_array( $previous['state'], array( 'bad_secret', 'unreachable' ), true );
			$next        = array(
				'state'      => $state,
				'checked_at' => $now,
				'failures'   => $was_failing ? $previous['failures'] + 1 : 1,
				'since'      => $was_failing && $previous['since'] > 0 ? $previous['since'] : $now,
			);
			if ( 'bad_secret' === $state ) {
				$next['proven']             = false;
				$next['fingerprint']        = '';
				$next['ranges']             = array();
				$next['refused']            = 0;
				$next['dropped']            = false;
				$next['pass_range']         = '';
				$next['pass_range_refused'] = 0;
			}
		}

		self::store( $provider, $next );
	}

	/** Write the status option: what is stored now with these changes on top. Not autoloaded. */
	private static function store( $provider, $changes ) {
		$next             = array_merge( self::status(), $changes );
		$next['provider'] = $provider;
		update_option( self::STATUS_OPTION, $next, false );
	}

	/** Keys are letters, digits, - and _. Anything else is a paste error and is dropped. */
	private static function clean_key( $value ) {
		$value = trim( (string) $value );
		return 1 === preg_match( '/^[A-Za-z0-9_\-]{1,200}$/', $value ) ? $value : '';
	}
}
