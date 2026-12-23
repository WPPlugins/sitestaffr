<?php
require_once __DIR__ . '/class-sitestaffr-found-via.php';

/**
 * Registers this WordPress site with the SiteStaffr middleware.
 *
 * Flow: generate a site secret (32 bytes), register site_url + secret hash, and the middleware
 * stores the hash for JWT verification.
 *
 * SECURITY:
 * - The secret is stored locally in WordPress options and signs JWTs for WebSocket auth.
 * - Only the hash of the secret is sent to the middleware.
 */
class SiteStaffr_Site_Registration {

	const REGISTRATION_ENDPOINT = '/api/sites/register';

	/** Domain-verification endpoint: the second step of the two-step flow. */
	const VERIFY_ENDPOINT = '/api/sites/register/verify';

	const BILLING_REGISTRATION_ENDPOINT = '/api/billing/site-registration';

	/** register_site() failed because SiteStaffr could not fetch this site (refused ownership check or rejected address). */
	const FAILURE_SITE_UNREACHABLE = 'site_unreachable';

	/** register_site() failed because this site's server could not reach SiteStaffr. */
	const FAILURE_CONNECTION = 'connection';

	/** register_site() was refused because this site is already registered and this install holds no proof. Support must reconnect it. */
	const FAILURE_ALREADY_CONNECTED = 'already_connected';

	/** register_site() failed because the host's bot protection answered SiteStaffr instead of this site (#479). */
	const FAILURE_BOT_CHALLENGE = 'bot_challenge';

	/** register_site() failed for any other reason. */
	const FAILURE_OTHER = 'other';

	/**
	 * Why the last register_site() call failed, or '' if it did not. Lets the setup wizard tell
	 * a site SiteStaffr cannot reach (local, password protected, firewalled) from a server that
	 * cannot reach SiteStaffr.
	 *
	 * @var string
	 */
	private static $last_failure = '';

	/**
	 * Seconds to wait before each retry of a billing registration answered 503 (#389). The service
	 * answers 503 while another registration for this site is inside its Stripe call, which takes
	 * seconds. A test sets these to zero.
	 *
	 * @var int[]
	 */
	private static $billing_retry_delays = array( 1, 2 );

	/**
	 * Whether the last billing registration still ended on a 503 after its retries, so the caller
	 * should try again in minutes rather than hours (#389).
	 *
	 * @var bool
	 */
	private static $billing_retry_soon = false;

	/**
	 * What the middleware said a host's bot protection should let through, after a bot_challenge
	 * failure (#479). Both values are validated before they are kept, and '' when absent.
	 *
	 * @var array{ip: string, user_agent: string}
	 */
	private static $bot_wall_allow = array( 'ip' => '', 'user_agent' => '' );

	public static function get_last_failure() {
		return self::$last_failure;
	}

	public static function get_bot_wall_allow() {
		return self::$bot_wall_allow;
	}

	public static function billing_retry_soon() {
		return self::$billing_retry_soon;
	}

	/**
	 * Register this WordPress site with SiteStaffr middleware. Called on plugin activation, and
	 * again to re-register after secret rotation.
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function register_site() {
		self::$last_failure       = '';
		self::$bot_wall_allow     = array( 'ip' => '', 'user_agent' => '' );
		self::$billing_retry_soon = false;

		$site_url    = sitestaffr_canonical_site_url();
		$site_secret = self::get_or_create_secret();
		$secret_hash = hash( 'sha256', $site_secret );

		$middleware_url = SITESTAFFR_MIDDLEWARE_URL;

		$payload = array(
			'site_url'       => $site_url,
			'secret_hash'    => $secret_hash,
			'plugin_version' => SITESTAFFR_VERSION,
		);

		$response = wp_remote_post(
			$middleware_url . self::REGISTRATION_ENDPOINT,
			array(
				// Short, so connectivity problems do not block WordPress.
				'timeout' => 8,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr: Site registration failed - ' . $response->get_error_message() );
			self::$last_failure = self::FAILURE_CONNECTION;
			return false;
		}

		$code = wp_remote_retrieve_response_code( $response );

		// 202: the middleware wants proof we control this domain before minting a secret. It
		// has stored nothing yet; that happens once it fetches the token back from our root.
		if ( 202 === $code ) {
			// Load guard: a missing class file would fatal on activation at the static calls below.
			if ( ! class_exists( 'SiteStaffr_Domain_Verification' ) ) {
				$domain_verification_path = SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-domain-verification.php';
				if ( file_exists( $domain_verification_path ) ) {
					require_once $domain_verification_path;
				}
			}

			if ( ! class_exists( 'SiteStaffr_Domain_Verification' ) ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr: Domain verification class unavailable; cannot complete two-step registration.' );
				return false;
			}

			$data     = json_decode( wp_remote_retrieve_body( $response ), true );
			$token    = isset( $data['verification']['token'] ) ? $data['verification']['token'] : '';
			$claim_id = isset( $data['verification']['claim_id'] ) ? $data['verification']['claim_id'] : '';

			// Validate the shape of both (64 hex characters) before use, so a malformed or
			// truncated response fails closed instead of being stored or sent onward.
			if ( ! self::is_valid_verification_credential( $token ) || ! self::is_valid_verification_credential( $claim_id ) ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr: Verification required but token/claim_id missing or malformed' );
				SiteStaffr_Domain_Verification::clear_token();
				return false;
			}

			// SECURITY: `token` is published on purpose (served at `?sitestaffr_verify=1`; that is
			// what PROVES domain control), so anyone requesting this site's root during the window
			// can read it. `claim_id` must NEVER be stored or served: it is returned only in this
			// 202 and proves THIS site, not a bystander reading the token, asked to register. If it
			// were published, an attacker could complete the registration and be handed this
			// site's API secret. Keep it in this local variable and send only it, never the token,
			// to the verify endpoint below.
			SiteStaffr_Domain_Verification::store_token( $token );

			$verify = wp_remote_post(
				$middleware_url . self::VERIFY_ENDPOINT,
				array(
					// 8s like step 1: both run during activation against PHP's default 30s limit.
					'timeout' => 8,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'site_url'       => $site_url,
							'claim_id'       => $claim_id,
							'plugin_version' => SITESTAFFR_VERSION,
						)
					),
				)
			);

			// Clear the token whatever the outcome: the verification window ends when the middleware answers.
			SiteStaffr_Domain_Verification::clear_token();

			if ( is_wp_error( $verify ) ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr: Domain verification call failed - ' . $verify->get_error_message() );
				self::$last_failure = self::FAILURE_CONNECTION;
				return false;
			}

			$vcode = wp_remote_retrieve_response_code( $verify );
			if ( 200 !== $vcode && 201 !== $vcode ) {
				SiteStaffr_Logger::legacy( "SiteStaffr: Domain verification refused (HTTP {$vcode})" );
				// 403: the middleware could not fetch the token back (local, password protected or firewalled site).
				self::$last_failure = ( 403 === $vcode ) ? self::FAILURE_SITE_UNREACHABLE : self::FAILURE_OTHER;
				if ( 403 === $vcode ) {
					self::read_bot_wall_refusal( wp_remote_retrieve_body( $verify ) );
				}
				return false;
			}

			// Continue into the success path as a direct 200/201 would.
			$response = $verify;
			$code     = $vcode;
		}

		if ( $code === 200 || $code === 201 ) {
			$body = wp_remote_retrieve_body( $response );
			$data = json_decode( $body, true );

			if ( isset( $data['site_api_secret'] ) ) {
				update_option( 'sitestaffr_site_api_secret', sanitize_text_field( $data['site_api_secret'] ), false );
				SiteStaffr_Logger::legacy( 'SiteStaffr: Stored per-site API secret from middleware' );
			}

			update_option( 'sitestaffr_site_registered', true );
			update_option( 'sitestaffr_registration_date', current_time( 'mysql' ) );
			SiteStaffr_Logger::legacy( "SiteStaffr: Site registered successfully with middleware ({$site_url})" );

			// Billing registration is intentionally non-fatal.
			$billing_registered = self::register_billing_site( $site_url );
			if ( ! $billing_registered ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr: Billing registration failed (non-fatal, auth registration remains active)' );
			}

			return true;
		}

		$body = wp_remote_retrieve_body( $response );
		SiteStaffr_Logger::legacy( "SiteStaffr: Site registration failed with code {$code} (body_length=" . strlen( $body ) . ')' );
		// 400: the middleware rejected the address itself (local, private or not HTTPS).
		// 403: an earlier install verified this domain and this install generated a new secret.
		// The middleware wrote nothing, so the site stays unregistered until support re-issues it.
		if ( 403 === $code ) {
			self::$last_failure = self::FAILURE_ALREADY_CONNECTED;
		} elseif ( 400 === $code ) {
			self::$last_failure = self::FAILURE_SITE_UNREACHABLE;
		} else {
			self::$last_failure = self::FAILURE_OTHER;
		}
		return false;
	}

	/** Held while a version re-registration runs, and after one fails, so it is retried in minutes rather than on every request. */
	const VERSION_SYNC_LOCK = 'sitestaffr_version_sync_lock';

	/** Consecutive failed version re-registrations, so a failure that never clears backs off to an hour. */
	const VERSION_SYNC_FAILURES = 'sitestaffr_version_sync_failures';

	/**
	 * After an update, tell the middleware the running version by re-registering, and save it only
	 * once that succeeds (#791). Saving first meant one failed call left the middleware on the old
	 * version for hours, which its minimum-version check (middleware #525) would refuse.
	 *
	 * Runs on every plugin load; does nothing once the stored version matches.
	 */
	public static function sync_plugin_version() {
		$current_version = SITESTAFFR_VERSION;

		// Not a strict upgrade check: this also repairs a stored version newer than current.
		if ( get_option( 'sitestaffr_version', '0.0.0' ) === $current_version ) {
			return;
		}

		if ( ! self::is_registered() ) {
			update_option( 'sitestaffr_version', $current_version );
			delete_option( self::VERSION_SYNC_FAILURES );
			return;
		}

		if ( get_transient( self::VERSION_SYNC_LOCK ) ) {
			return;
		}

		// Taken before the call (8 s timeout), and left to expire on failure: overlapping requests
		// must not each start one, and public page loads must not each wait on a failing network.
		set_transient( self::VERSION_SYNC_LOCK, 1, 5 * MINUTE_IN_SECONDS );

		try {
			$registered = self::register_site();
		} catch ( Throwable $e ) {
			$registered = false;
			SiteStaffr_Logger::legacy( 'SiteStaffr: Version re-registration exception - ' . $e->getMessage() );
		}

		if ( ! $registered ) {
			// 5, 15, 45, then 60 minutes: a hanging connection otherwise makes one visitor wait 8 s every 5 minutes forever.
			$failures = (int) get_option( self::VERSION_SYNC_FAILURES, 0 ) + 1;
			update_option( self::VERSION_SYNC_FAILURES, $failures, false );
			$wait = (int) min( 60, 5 * pow( 3, min( $failures, 4 ) - 1 ) );
			set_transient( self::VERSION_SYNC_LOCK, 1, $wait * MINUTE_IN_SECONDS );
			SiteStaffr_Logger::legacy( "SiteStaffr: Version re-registration for {$current_version} failed; retrying in {$wait} minutes" );
			return;
		}

		update_option( 'sitestaffr_version', $current_version );
		delete_option( self::VERSION_SYNC_FAILURES );
		delete_transient( self::VERSION_SYNC_LOCK );
	}

	public static function is_registered() {
		return (bool) get_option( 'sitestaffr_site_registered', false );
	}

	/**
	 * Get or create the site secret (64 hex characters). It signs JWTs and is never sent to the
	 * middleware; only its hash is.
	 */
	public static function get_or_create_secret() {
		$secret = get_option( 'sitestaffr_site_secret' );
		if ( ! $secret ) {
			$secret = bin2hex( random_bytes( 32 ) );
			update_option( 'sitestaffr_site_secret', $secret, false );
		}
		return $secret;
	}

	/** Get or create the immutable installation ID (UUID v4). */
	public static function get_or_create_installation_id() {
		$installation_id = get_option( 'sitestaffr_installation_id' );
		if ( ! empty( $installation_id ) && self::is_valid_uuid_v4( $installation_id ) ) {
			return $installation_id;
		}

		if ( function_exists( 'wp_generate_uuid4' ) ) {
			$installation_id = wp_generate_uuid4();
		} else {
			$data            = random_bytes( 16 );
			$data[6]         = chr( ( ord( $data[6] ) & 0x0f ) | 0x40 );
			$data[8]         = chr( ( ord( $data[8] ) & 0x3f ) | 0x80 );
			$installation_id = vsprintf(
				'%s%s-%s-%s-%s-%s%s%s',
				str_split( bin2hex( $data ), 4 )
			);
		}

		update_option( 'sitestaffr_installation_id', $installation_id, false );
		SiteStaffr_Logger::legacy( "SiteStaffr: Generated immutable installation_id: {$installation_id}" );

		return $installation_id;
	}

	/**
	 * Rotate the site secret and re-register. Invalidates all existing JWT tokens.
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function rotate_secret() {
		delete_option( 'sitestaffr_site_secret' );
		delete_option( 'sitestaffr_site_registered' );

		$result = self::register_site();

		if ( $result ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr: Secret rotated successfully' );
		} else {
			SiteStaffr_Logger::legacy( 'SiteStaffr: Secret rotation failed' );
		}

		return $result;
	}

	public static function get_registration_info() {
		return array(
			'registered'        => self::is_registered(),
			'site_url'          => sitestaffr_canonical_site_url(),
			'registration_date' => get_option( 'sitestaffr_registration_date', 'Not registered' ),
			'has_secret'        => ! empty( get_option( 'sitestaffr_site_secret' ) ),
		);
	}

	/**
	 * Build the billing registration payload. Kept apart from the HTTP call so the contract
	 * that billing registers the OWNER's account email (not just the WordPress admin email)
	 * stays testable: tests/dev/account-contact-self-test.php asserts it.
	 */
	private static function build_billing_registration_payload( $site_url ) {
		return array_merge(
			array(
				'installation_id' => self::get_or_create_installation_id(),
				'site_url'        => $site_url,
				'admin_email'     => get_option( 'sitestaffr_account_email', get_option( 'admin_email' ) ),
			),
			SiteStaffr_Found_Via::registration_fields()
		);
	}

	private static function register_billing_site( $site_url ) {
		self::$billing_retry_soon = false;

		$middleware_url   = SITESTAFFR_MIDDLEWARE_URL;
		$installation_id  = self::get_or_create_installation_id();
		$api_secret       = self::get_api_secret();
		$billing_endpoint = $middleware_url . self::BILLING_REGISTRATION_ENDPOINT;

		if ( empty( $api_secret ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr: Billing registration skipped - missing API secret for HMAC signing' );
			return false;
		}

		$payload      = self::build_billing_registration_payload( $site_url );
		$payload_json = wp_json_encode( $payload );

		// A 503 means another registration for this site is mid-flight; the service binds this one
		// to it once that lands (#389). Retry within seconds, signing each attempt afresh.
		$delays = self::$billing_retry_delays;
		do {
			$timestamp       = (string) time();
			$payload_to_sign = $timestamp . '.' . $payload_json;
			$signature_raw   = hash_hmac( 'sha256', $payload_to_sign, $api_secret, true );
			$signature_base  = base64_encode( $signature_raw );

			$response = wp_remote_post(
				$billing_endpoint,
				array(
					'timeout' => 8,
					'headers' => array(
						'Content-Type'         => 'application/json',
						'X-SiteStaffr-Signature' => $signature_base,
						'X-SiteStaffr-Timestamp' => $timestamp,
					),
					'body'    => $payload_json,
				)
			);

			if ( is_wp_error( $response ) ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr: Billing registration failed - ' . $response->get_error_message() );
				return false;
			}

			$code  = wp_remote_retrieve_response_code( $response );
			$retry = ( 503 === $code && ! empty( $delays ) );
			if ( $retry ) {
				// Stays set if a retry then fails to connect: the service still has to be asked again soon.
				self::$billing_retry_soon = true;
				SiteStaffr_Logger::legacy( 'SiteStaffr: Billing registration deferred (HTTP 503), retrying' );
				sleep( (int) array_shift( $delays ) );
			}
		} while ( $retry );

		self::$billing_retry_soon = ( 503 === $code );
		$body = wp_remote_retrieve_body( $response );

		if ( $code !== 200 && $code !== 201 ) {
			SiteStaffr_Logger::legacy( "SiteStaffr: Billing registration failed with code {$code} (body_length=" . strlen( $body ) . ')' );
			return false;
		}

		$data = json_decode( $body, true );
		if ( empty( $data ) || empty( $data['success'] ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr: Billing registration returned invalid payload' );
			return false;
		}

		self::persist_billing_registration_state( $data );
		SiteStaffr_Logger::legacy( 'SiteStaffr: Billing registration successful' );

		return true;
	}

	/** Persist billing identity and cache seed from the middleware response. */
	private static function persist_billing_registration_state( $registration_data ) {
		$returned_account_id = isset( $registration_data['account_id'] ) ? sanitize_text_field( $registration_data['account_id'] ) : '';
		$existing_account_id = get_option( 'sitestaffr_account_id', '' );

		if ( ! empty( $returned_account_id ) ) {
			if ( empty( $existing_account_id ) ) {
				update_option( 'sitestaffr_account_id', $returned_account_id, false );
			} elseif ( $existing_account_id !== $returned_account_id ) {
				SiteStaffr_Logger::legacy(
					sprintf(
						'SiteStaffr: Account ID mismatch detected. Existing=%s, Returned=%s. Updating local account ID to middleware-authoritative value.',
						$existing_account_id,
						$returned_account_id
					)
				);
				update_option( 'sitestaffr_account_id', $returned_account_id, false );
			}
		}

		$included_seconds = isset( $registration_data['included_seconds_remaining'] ) ? (int) $registration_data['included_seconds_remaining'] : 0;
		$addon_seconds    = isset( $registration_data['addon_seconds_remaining'] ) ? (int) $registration_data['addon_seconds_remaining'] : 0;

		$billing_cache = array(
			'subscription_status'              => isset( $registration_data['subscription_status'] ) ? sanitize_text_field( $registration_data['subscription_status'] ) : 'trial_active',
			'plan_name'                        => isset( $registration_data['plan_name'] ) ? sanitize_text_field( $registration_data['plan_name'] ) : 'trial',
			'included_minutes_remaining'       => isset( $registration_data['included_minutes_remaining'] ) ? (int) $registration_data['included_minutes_remaining'] : (int) ceil( $included_seconds / 60 ),
			'addon_minutes_remaining'          => isset( $registration_data['addon_minutes_remaining'] ) ? (int) $registration_data['addon_minutes_remaining'] : (int) ceil( $addon_seconds / 60 ),
			'subscription_current_period_end'  => isset( $registration_data['subscription_current_period_end'] ) ? sanitize_text_field( $registration_data['subscription_current_period_end'] ) : null,
			'cancel_at_period_end'             => isset( $registration_data['cancel_at_period_end'] ) && true === $registration_data['cancel_at_period_end'],
			'in_grace'                         => isset( $registration_data['in_grace'] ) && true === $registration_data['in_grace'],
			'past_due_text_free'               => isset( $registration_data['past_due_text_free'] ) && true === $registration_data['past_due_text_free'],
			'trial_ends_to_free'               => isset( $registration_data['trial_ends_to_free'] ) && is_bool( $registration_data['trial_ends_to_free'] ) ? $registration_data['trial_ends_to_free'] : null,
			'trial_started_at'                 => isset( $registration_data['trial_started_at'] ) ? sanitize_text_field( $registration_data['trial_started_at'] ) : null,
			'trial_expires_at'                 => isset( $registration_data['trial_expires_at'] ) ? sanitize_text_field( $registration_data['trial_expires_at'] ) : null,
			'last_synced_at'                   => gmdate( 'c' ),
			'cache_ttl'                        => 300,
		);

		// This is the SECOND writer of the billing cache. Rewriting it without
		// exempt_from_usage_limits silently un-exempts an exempt site on every re-registration.
		// A reply that carries the flag wins; an older middleware omits it, and then the value
		// from the last authoritative sync is kept. Strict comparison either way.
		$existing_cache = get_option( 'sitestaffr_billing_cache', array() );
		if ( array_key_exists( 'exempt_from_usage_limits', $registration_data ) ) {
			$billing_cache['exempt_from_usage_limits'] = ( true === $registration_data['exempt_from_usage_limits'] );
		} elseif ( is_array( $existing_cache ) && array_key_exists( 'exempt_from_usage_limits', $existing_cache ) ) {
			$billing_cache['exempt_from_usage_limits'] = ( true === $existing_cache['exempt_from_usage_limits'] );
		}

		// The reply may omit the renewal date too; rebuilding the cache without it would make a
		// former subscriber now on Free read as an unconverted trial until the next account-state pull.
		if ( ! array_key_exists( 'subscription_current_period_end', $registration_data ) && is_array( $existing_cache ) && ! empty( $existing_cache['subscription_current_period_end'] ) ) {
			$billing_cache['subscription_current_period_end'] = $existing_cache['subscription_current_period_end'];
		}

		// Nor does it carry what the subscription charges. Keep the last known amount (dropping it
		// shows the list price until the next pull) unless the reply moved the site to another
		// account or plan, since that price was for something else.
		if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
			$same_account  = '' === $returned_account_id || $returned_account_id === $existing_account_id;
			$same_plan     = is_array( $existing_cache ) && isset( $existing_cache['plan_name'] ) && $existing_cache['plan_name'] === $billing_cache['plan_name'];
			$amount_source = array_key_exists( 'plan_amount_cents', $registration_data ) ? $registration_data : ( ( $same_account && $same_plan ) ? $existing_cache : array() );
			$billing_cache = array_merge( $billing_cache, SiteStaffr_Billing_State::subscription_amount_fields( $amount_source ) );
			// The refill month too (#601), on the same terms: it was for that account and plan.
			$refill_source = array_key_exists( 'entitlement_period_end', $registration_data ) ? $registration_data : ( ( $same_account && $same_plan ) ? $existing_cache : array() );
			$billing_cache = array_merge( $billing_cache, SiteStaffr_Billing_State::entitlement_fields( $refill_source ) );
		}

		// The reply also carries the Free counts, what a Free site was before, and the trial's
		// first-bill credit (#665; dated, so it is never carried over from the old cache).
		if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
			$billing_cache = array_merge( $billing_cache, SiteStaffr_Billing_State::free_fields_from_payload( $registration_data ), SiteStaffr_Billing_State::trial_first_bill_fields( $registration_data ) );
		}

		update_option( 'sitestaffr_billing_cache', $billing_cache, false );
	}

	private static function is_valid_uuid_v4( $uuid ) {
		return is_string( $uuid ) && preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid );
	}

	/**
	 * A verify 403 whose body names bot_challenge means the host's bot protection answered the
	 * middleware (#479). Keeps only an address that is an IP and a user agent of plain characters,
	 * so the wizard never shows anything else, and nothing at all without a valid address.
	 *
	 * @param string $body The verify response body.
	 */
	private static function read_bot_wall_refusal( $body ) {
		$data = json_decode( (string) $body, true );
		if ( ! is_array( $data ) || ! isset( $data['reason'] ) || 'bot_challenge' !== $data['reason'] ) {
			return;
		}
		self::$last_failure = self::FAILURE_BOT_CHALLENGE;

		$allow = ( isset( $data['allow'] ) && is_array( $data['allow'] ) ) ? $data['allow'] : array();
		$ip    = isset( $allow['ip'] ) && is_string( $allow['ip'] ) ? $allow['ip'] : '';
		$ua    = isset( $allow['user_agent'] ) && is_string( $allow['user_agent'] ) ? $allow['user_agent'] : '';

		// The user agent alone is public and forgeable: never offer it without the address.
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return;
		}
		self::$bot_wall_allow = array(
			'ip'         => $ip,
			'user_agent' => preg_match( '#\A[A-Za-z0-9][A-Za-z0-9./_-]{0,63}\z#', $ua ) ? $ua : '',
		);
	}

	/** Whether a domain-verification `token` or `claim_id` is 64 lowercase hex characters. */
	private static function is_valid_verification_credential( $value ) {
		// `\z`, not `$`: `$` also matches before a trailing newline, so "<64 hex>\n" would pass.
		return is_string( $value ) && (bool) preg_match( '/^[a-f0-9]{64}\z/', $value );
	}

	/** API secret used for middleware HMAC signing: the per-site one, else the global one. */
	private static function get_api_secret() {
		$site_api_secret = get_option( 'sitestaffr_site_api_secret' );
		if ( ! empty( $site_api_secret ) ) {
			return $site_api_secret;
		}

		$global_api_secret = get_option( 'sitestaffr_api_secret' );
		if ( ! empty( $global_api_secret ) ) {
			return $global_api_secret;
		}

		return '';
	}
}
