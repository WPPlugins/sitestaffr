<?php
/**
 * The SiteStaffr App's passkeys (plugin #688, build plan task P9; middleware #473 checks them).
 *
 * After a right emailed code the App offers "Use this phone's lock next time"; later, one tap on
 * the locked page unlocks for a fresh 30-day pass. Everything that decides who may unlock lives in
 * the middleware (second security review, findings 2, 3, 6, 7, 8): this class only carries what the
 * plugin alone knows, over the same signed channel as the codes (SiteStaffr_App_Codes::post()):
 *
 * - home_url, so the middleware can refuse passkeys on a host that is not the registered one;
 * - the single-use setup ticket that came back with the code, kept only on that pass's option;
 * - sha256 of the random grant generation (SiteStaffr_App_Grants::generation_hash()), so a Reset
 *   or "Remove every phone and computer" stops every passkey even if the call below never lands;
 * - the browser's WebAuthn answer, a device label from a fixed list, or a credential to remove.
 *
 * A pass a passkey opened records `passkey:<h>`, where h is a short hash of the credential id
 * (ids can be longer than an option key wants), so removing that device ends its passes too.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_App_Passkeys {

	/** Set once this site has a passkey, so the locked page shows the unlock button. */
	const ON_OPTION = 'sitestaffr_app_passkeys_on';

	/** When a Remove-every-device call to the middleware is still owed; retried by cron. */
	const PENDING_OPTION = 'sitestaffr_app_passkeys_revoke_pending';

	const RETRY_HOOK = 'sitestaffr_app_passkeys_revoke_retry';

	/**
	 * One row per passkey removed in the last hour, `<prefix><32 hex of via()>`: an unlock the
	 * middleware approved a moment before the remove landed must not leave a new pass behind
	 * (security review, P9 finding 2). Its own row, read straight from the table, because
	 * get_option()'s notoptions cache would answer "not removed" for the rest of a request.
	 */
	const GONE_PREFIX = 'sitestaffr_app_passkey_gone_';

	/** The middleware's list, kept briefly: the Account tab names every passkey. */
	const LIST_CACHE = 'sitestaffr_app_passkeys_list';

	const LIST_TTL = 60;

	/** How long the setup ticket from a code is kept on its pass. The middleware's own limit is 5 minutes. */
	const TICKET_TTL = 300;

	/** The biggest WebAuthn answer passed on. Real ones are a few kilobytes. */
	const MAX_RESPONSE = 16384;

	public static function init() {
		add_action( self::RETRY_HOOK, array( __CLASS__, 'retry_revoke' ) );
		add_action( 'sitestaffr_app_unlock_methods', array( 'SiteStaffr_App', 'print_unlock_button' ), 10, 2 );
	}

	/** The unfiltered home address: language plugins add /es/ and the like to home_url(). */
	public static function home() {
		return (string) get_option( 'home' );
	}

	/** Passkeys need https, as the pass's cookie does. */
	public static function available() {
		return SiteStaffr_App_Grants::can_set_cookie();
	}

	/** Whether the locked page offers the unlock button: https, and a passkey was set up here. */
	public static function offer_unlock() {
		return self::available() && (bool) get_option( self::ON_OPTION, false );
	}

	/**
	 * What a pass opened by this credential records.
	 *
	 * @param string $credential_id The WebAuthn credential id (base64url).
	 * @return string `passkey:<32 hex>`.
	 */
	public static function via( $credential_id ) {
		return 'passkey:' . substr( hash( 'sha256', 'sitestaffr_passkey|' . (string) $credential_id ), 0, 32 );
	}

	/**
	 * What a Remove button posts for a passkey instead of its credential id.
	 *
	 * @param string $credential_id Credential id.
	 * @return string 32 hex characters.
	 */
	public static function handle( $credential_id ) {
		return substr( hash_hmac( 'sha256', 'sitestaffr_app_passkey|' . (string) $credential_id, wp_salt( 'auth' ) ), 0, 32 );
	}

	/* ---------------------------------------------------------------------------------------------
	 * Setting one up, right after a code.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Keeps the setup ticket from a right code on the pass that code just opened.
	 *
	 * @param string $grant_id The new pass.
	 * @param string $ticket   From SiteStaffr_App_Codes::verify().
	 * @return bool
	 */
	public static function keep_ticket( $grant_id, $ticket ) {
		if ( ! is_string( $ticket ) || ! preg_match( '/^[0-9a-f]{64}\z/', $ticket ) ) {
			return false;
		}
		return SiteStaffr_App_Grants::annotate(
			$grant_id,
			array(
				'ticket'       => $ticket,
				'ticket_until' => time() + self::TICKET_TTL,
			)
		);
	}

	/**
	 * The options the browser needs to make a passkey.
	 *
	 * @param string $ticket The pass's setup ticket.
	 * @return array|WP_Error The WebAuthn creation options; `passkeys_off`, `invalid_ticket`,
	 *         `too_many_passkeys`, `too_many_requests` or `unreachable`.
	 */
	public static function setup_options( $ticket ) {
		if ( ! self::available() ) {
			return new WP_Error( 'passkeys_off' );
		}
		// An owed Remove-every-device call would delete the passkey made now (review finding 1).
		if ( get_option( self::PENDING_OPTION, false ) && ! self::revoke_all_or_retry() ) {
			return new WP_Error( 'unreachable' );
		}
		// Bound by hash below, so it must be random before the first passkey (P2's open item):
		// sha256('') is the same on every site.
		if ( '' === SiteStaffr_App_Grants::seed_generation() ) {
			return new WP_Error( 'unreachable' );
		}
		$body = SiteStaffr_App_Codes::post(
			'/api/app/passkeys/register-options',
			array(
				'home_url'        => self::home(),
				'enroll_ticket'   => (string) $ticket,
				'generation_hash' => SiteStaffr_App_Grants::generation_hash(),
			)
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		return isset( $body['options'] ) && is_array( $body['options'] ) ? $body['options'] : new WP_Error( 'unreachable' );
	}

	/**
	 * Stores the passkey the browser just made.
	 *
	 * @param string $ticket   The pass's setup ticket.
	 * @param array  $response The browser's answer (PublicKeyCredential as JSON).
	 * @param string $device   `kind|browser` (SiteStaffr_App_Grants::device_from_agent()).
	 * @return array{email:string, credential_id:string}|WP_Error
	 */
	public static function setup_verify( $ticket, array $response, $device ) {
		$body = SiteStaffr_App_Codes::post(
			'/api/app/passkeys/register-verify',
			array(
				'home_url'        => self::home(),
				'enroll_ticket'   => (string) $ticket,
				'generation_hash' => SiteStaffr_App_Grants::generation_hash(),
				'response'        => $response,
				'device_label'    => self::clean_device( $device ),
			)
		);
		$out = self::identity( $body );
		if ( ! is_wp_error( $out ) ) {
			update_option( self::ON_OPTION, 1, true );
			delete_transient( self::LIST_CACHE );
		}
		return $out;
	}

	/* ---------------------------------------------------------------------------------------------
	 * Unlocking with one.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Options for an unlock. The middleware writes and counts nothing here, so there is no limit for
	 * a link holder to drain (finding 8).
	 *
	 * @return array|WP_Error
	 */
	public static function unlock_options() {
		if ( ! self::offer_unlock() ) {
			return new WP_Error( 'passkeys_off' );
		}
		$body = SiteStaffr_App_Codes::post( '/api/app/passkeys/unlock-options', array( 'home_url' => self::home() ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		return isset( $body['options'] ) && is_array( $body['options'] ) ? $body['options'] : new WP_Error( 'unreachable' );
	}

	/**
	 * Checks an unlock. The middleware answers only for a live passkey whose person is still on Who
	 * can sign in, on this host and this generation.
	 *
	 * @param array $response The browser's answer.
	 * @return array{email:string, credential_id:string}|WP_Error
	 */
	public static function unlock_verify( array $response ) {
		if ( ! self::available() ) {
			return new WP_Error( 'passkeys_off' );
		}
		return self::identity(
			SiteStaffr_App_Codes::post(
				'/api/app/passkeys/unlock-verify',
				array(
					'home_url'        => self::home(),
					'generation_hash' => SiteStaffr_App_Grants::generation_hash(),
					'response'        => $response,
				)
			)
		);
	}

	/**
	 * A posted WebAuthn answer, decoded. Only its JSON shape is checked here; the middleware checks
	 * everything that matters.
	 *
	 * @param mixed $raw The posted `response` field.
	 * @return array|null
	 */
	public static function decode_response( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > self::MAX_RESPONSE ) {
			return null;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || ! isset( $data['id'], $data['response'] ) || ! is_string( $data['id'] ) || ! is_array( $data['response'] ) ) {
			return null;
		}
		return $data;
	}

	/* ---------------------------------------------------------------------------------------------
	 * Phones and computers (Account).
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * The live passkeys on this host and generation.
	 *
	 * @param bool $fresh Skip the short cache.
	 * @return array<int, array{credential_id:string, device:string, created:int, last_used:int}>|WP_Error
	 */
	public static function credentials( $fresh = false ) {
		if ( ! $fresh ) {
			$cached = get_transient( self::LIST_CACHE );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$body = SiteStaffr_App_Codes::post(
			'/api/app/passkeys/list',
			array(
				'home_url'        => self::home(),
				'generation_hash' => SiteStaffr_App_Grants::generation_hash(),
			)
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$list = array();
		foreach ( isset( $body['credentials'] ) && is_array( $body['credentials'] ) ? $body['credentials'] : array() as $c ) {
			if ( ! is_array( $c ) || ! isset( $c['credential_id'] ) || ! is_string( $c['credential_id'] ) || ! preg_match( '/^[A-Za-z0-9_-]{1,1400}\z/', $c['credential_id'] ) ) {
				continue;
			}
			$list[] = array(
				'credential_id' => $c['credential_id'],
				'device'        => self::clean_device( isset( $c['device_label'] ) ? $c['device_label'] : '' ),
				'created'       => isset( $c['created_at'] ) && is_string( $c['created_at'] ) ? (int) strtotime( $c['created_at'] ) : 0,
				'last_used'     => isset( $c['last_used_at'] ) && is_string( $c['last_used_at'] ) && '' !== $c['last_used_at'] ? (int) strtotime( $c['last_used_at'] ) : 0,
			);
		}
		set_transient( self::LIST_CACHE, $list, self::LIST_TTL );
		return $list;
	}

	/**
	 * Every phone and computer that can open the App, newest first: each passkey (with the passes
	 * it opened folded in), then each pass a code opened. A passkey the middleware no longer lists,
	 * or every passkey while it cannot answer, shows as the passes it opened.
	 *
	 * @param int|null $now Clock, for tests.
	 * kind is `lock` (a passkey) or `code`.
	 *
	 * @return array<int, array{handle:string, kind:string, device:string, via:string, created:int, expires:int, last_used:int, ids:string[]}>
	 */
	public static function devices( $now = null ) {
		$passes = SiteStaffr_App_Grants::list_passes( $now );
		$creds  = get_option( self::ON_OPTION, false ) ? self::credentials() : array();
		$out    = array();
		$folded = array();
		foreach ( is_array( $creds ) ? $creds : array() as $c ) {
			$via     = self::via( $c['credential_id'] );
			$ids     = array();
			$expires = 0;
			foreach ( $passes as $p ) {
				if ( $p['via'] === $via ) {
					$ids[]         = $p['id'];
					$expires       = max( $expires, (int) $p['expires'] );
					$folded[ $p['id'] ] = true;
				}
			}
			$out[] = array(
				'handle'    => self::handle( $c['credential_id'] ),
				'kind'      => 'lock',
				'device'    => $c['device'],
				'via'       => $via,
				'created'   => (int) $c['created'],
				'expires'   => $expires,
				'last_used' => (int) $c['last_used'],
				'ids'       => $ids,
			);
		}
		foreach ( $passes as $p ) {
			if ( isset( $folded[ $p['id'] ] ) ) {
				continue;
			}
			$out[] = array(
				'handle'    => SiteStaffr_App_Grants::device_handle( $p['id'] ),
				'kind'      => 'code' === $p['via'] ? 'code' : 'lock',
				'device'    => $p['device'],
				'via'       => $p['via'],
				'created'   => (int) $p['created'],
				'expires'   => (int) $p['expires'],
				'last_used' => 0,
				'ids'       => array( $p['id'] ),
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return array( $b['created'], $b['handle'] ) <=> array( $a['created'], $a['handle'] );
			}
		);
		return $out;
	}

	/**
	 * Removes one phone or computer by the handle its Remove button posted: a passkey goes in the
	 * middleware first, then every pass it opened; a pass goes on its own, and a pass a passkey
	 * opened takes that passkey with it.
	 *
	 * @param string $handle A devices() handle.
	 * @return array{found:bool, ids:string[]}|WP_Error `unreachable` when a passkey could not be
	 *         removed in the middleware (nothing is changed then).
	 */
	public static function remove_device( $handle ) {
		if ( ! is_string( $handle ) || ! preg_match( '/^[0-9a-f]{32}\z/', $handle ) ) {
			return array(
				'found' => false,
				'ids'   => array(),
			);
		}
		$pass  = SiteStaffr_App_Grants::pass_for_handle( $handle );
		$creds = null;
		$cred  = null;
		if ( null === $pass || 'code' !== $pass['via'] ) {
			$creds = get_option( self::ON_OPTION, false ) || null !== $pass ? self::credentials( true ) : array();
			if ( is_wp_error( $creds ) ) {
				return $creds;
			}
			foreach ( $creds as $c ) {
				if ( ( null === $pass && hash_equals( self::handle( $c['credential_id'] ), $handle ) ) || ( null !== $pass && self::via( $c['credential_id'] ) === $pass['via'] ) ) {
					$cred = $c;
					break;
				}
			}
		}
		if ( null === $pass && null === $cred ) {
			return array(
				'found' => false,
				'ids'   => array(),
			);
		}
		if ( null !== $cred ) {
			self::mark_gone( self::via( $cred['credential_id'] ) );
			$gone = SiteStaffr_App_Codes::post( '/api/app/passkeys/remove', array( 'credential_id' => $cred['credential_id'] ) );
			delete_transient( self::LIST_CACHE );
			if ( is_wp_error( $gone ) ) {
				return new WP_Error( 'unreachable' );
			}
		}
		$via = null !== $cred ? self::via( $cred['credential_id'] ) : $pass['via'];
		$ids = 'code' === $via ? array() : SiteStaffr_App_Grants::revoke_via( $via );
		if ( null !== $pass && ! in_array( $pass['id'], $ids, true ) ) {
			SiteStaffr_App_Grants::revoke( $pass['id'] );
			$ids[] = $pass['id'];
		}
		return array(
			'found' => true,
			'ids'   => $ids,
		);
	}

	/**
	 * "Remove every phone and computer" (Account and wp-admin) and Reset: every passkey of this site
	 * removed in the middleware. Rotating the grant generation has already stopped them; this
	 * deletes them, and is retried by cron until the middleware answers.
	 *
	 * @return bool Whether the middleware answered.
	 */
	public static function revoke_all_or_retry() {
		update_option( self::PENDING_OPTION, time(), false );
		delete_transient( self::LIST_CACHE );
		$done = SiteStaffr_App_Codes::post( '/api/app/passkeys/revoke-all', array() );
		if ( is_wp_error( $done ) ) {
			if ( ! wp_next_scheduled( self::RETRY_HOOK ) ) {
				wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::RETRY_HOOK );
			}
			return false;
		}
		delete_option( self::PENDING_OPTION );
		delete_option( self::ON_OPTION );
		wp_clear_scheduled_hook( self::RETRY_HOOK );
		return true;
	}

	/** Cron: a Remove-every-device call the middleware missed, again, hourly until it answers. */
	public static function retry_revoke() {
		if ( ! get_option( self::PENDING_OPTION, false ) ) {
			return;
		}
		if ( ! self::revoke_all_or_retry() ) {
			wp_clear_scheduled_hook( self::RETRY_HOOK );
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::RETRY_HOOK );
		}
	}

	/**
	 * Whether this passkey was removed in the last hour.
	 *
	 * @param string $via via().
	 * @return bool
	 */
	public static function is_gone( $via ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deliberately uncached; see GONE_PREFIX.
		$at = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::gone_name( $via ) ) );
		return null !== $at && (int) maybe_unserialize( $at ) > time() - HOUR_IN_SECONDS;
	}

	/* ---------------------------------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Records a removed passkey before the middleware call, and drops marks older than an hour.
	 *
	 * @param string $via via().
	 */
	private static function mark_gone( $via ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One row per passkey, so two Removes never overwrite each other.
		$wpdb->replace(
			$wpdb->options,
			array(
				'option_name'  => self::gone_name( $via ),
				'option_value' => (string) time(),
				'autoload'     => 'off',
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Options have no prefix lookup API.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::GONE_PREFIX ) . '%' ) );
		foreach ( (array) $names as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deliberately uncached.
			$at = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
			if ( (int) maybe_unserialize( $at ) <= time() - HOUR_IN_SECONDS ) {
				delete_option( $name );
			}
		}
	}

	private static function gone_name( $via ) {
		return self::GONE_PREFIX . substr( hash( 'sha256', (string) $via ), 0, 32 );
	}

	/**
	 * `kind|browser` from the fixed lists, or `|`.
	 *
	 * @param mixed $device A label.
	 * @return string
	 */
	public static function clean_device( $device ) {
		return is_string( $device ) && preg_match( '/^[a-z_]{0,20}\|[a-z]{0,20}\z/', $device ) ? $device : '|';
	}

	/**
	 * The person and credential the middleware answered with.
	 *
	 * @param array|WP_Error $body The middleware's answer.
	 * @return array{email:string, credential_id:string}|WP_Error
	 */
	private static function identity( $body ) {
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$email = isset( $body['email'] ) && is_string( $body['email'] ) ? strtolower( trim( $body['email'] ) ) : '';
		$id    = isset( $body['credential_id'] ) && is_string( $body['credential_id'] ) ? $body['credential_id'] : '';
		if ( '' === $email || ! is_email( $email ) || ! preg_match( '/^[A-Za-z0-9_-]{1,1400}\z/', $id ) ) {
			return new WP_Error( 'unreachable' );
		}
		return array(
			'email'         => $email,
			'credential_id' => $id,
		);
	}
}
