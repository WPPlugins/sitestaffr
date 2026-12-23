<?php
/**
 * SiteStaffr App change grants (workspace #67, plugin #653): a browser that confirmed an
 * emailed code may change things for 30 days. The cookie holds `<id>.<secret>`; each grant is
 * its own option holding only sha256(secret), the email that confirmed, when a code was last
 * confirmed, and the two generations it belongs to. Reset link
 * (SiteStaffr_Magic_Link::revoke_all_links) moves the link generation and revoke_all() moves the
 * grant generation, so a grant written by a request that raced either one is born dead instead
 * of surviving it. One option per grant: two requests issuing or ending grants at once cannot
 * undo each other the way a shared list would.
 *
 * Reads go to the options table directly. The cookie names the option, so a cached
 * get_option() miss would let any visitor grow WordPress's shared `notoptions` list one random
 * name per request; a direct read also never trusts a stale object cache over a revoke.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_App_Grants {

	const PREFIX       = 'sitestaffr_app_grant_';
	const LIFETIME     = 30 * DAY_IN_SECONDS;
	const MAX_GRANTS   = 20;
	const EPOCH_OPTION = 'sitestaffr_link_revocation_epoch';
	const GEN_OPTION   = 'sitestaffr_app_grants_generation';

	/** @var array{epoch:int, gen:string}|null The generations this request started under. */
	private static $snapshot = null;

	/** @var array{0:string, 1:array|null}|null from_request()'s answer, by cookie value. */
	private static $current = null;

	/**
	 * Per site. COOKIEHASH is per network on multisite and subdirectory subsites share
	 * COOKIEPATH, so the blog id keeps one subsite's grant from overwriting another's.
	 */
	public static function cookie_name() {
		$name = 'sitestaffr_app_grant_' . ( defined( 'COOKIEHASH' ) ? COOKIEHASH : md5( (string) get_option( 'home' ) ) );
		return is_multisite() ? $name . '_' . get_current_blog_id() : $name;
	}

	/**
	 * The site's own path, so a subdirectory subsite's grant is not sent to its siblings. The
	 * unfiltered home option: language plugins add /es/ and the like to home_url().
	 */
	public static function cookie_path() {
		$path = wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH );
		return is_string( $path ) && '' !== $path ? trailingslashit( $path ) : '/';
	}

	/**
	 * A new grant for the email that confirmed a code.
	 *
	 * @param string   $email       The signer who confirmed the code.
	 * @param int|null $now         Clock, for tests.
	 * @param int|null $expires     Cap: Reset keeps the old grant's expiry. Never extends past 30 days.
	 * @param int|null $verified_at When a code was last confirmed. Reset carries the old grant's,
	 *                              so a re-issued grant never looks freshly verified.
	 * @param string   $via         How the pass was issued: `code`, or `passkey:<credential id>`
	 *                              (P9), so removing a device can end the passes it opened.
	 * @return array{id:string, secret:string, expires:int}|null Null with no usable email or an
	 *         expiry already past.
	 */
	public static function issue( $email, $now = null, $expires = null, $verified_at = null, $via = 'code' ) {
		$now   = null === $now ? time() : (int) $now;
		$email = is_string( $email ) ? trim( $email ) : '';
		$until = null === $expires ? $now + self::LIFETIME : min( (int) $expires, $now + self::LIFETIME );
		// An address WordPress would rewrite is refused rather than stored rewritten: the
		// grant's email is checked against Who can sign in and gets the new link on Reset.
		if ( '' === $email || sanitize_email( $email ) !== $email || $until <= $now ) {
			return null;
		}
		// How it was unlocked, for the Account tab (P7) and the passkey list (P9). Anything else is
		// refused rather than recorded as a code.
		if ( ! is_string( $via ) || ! preg_match( '/^(code|passkey:[A-Za-z0-9_-]{1,255})\z/', $via ) ) {
			return null;
		}

		$id     = bin2hex( random_bytes( 8 ) );
		$secret = bin2hex( random_bytes( 32 ) );
		// Stamped with the generations this request STARTED under, not the current ones: a
		// Reset or revoke_all that lands while the code is being checked with middleware (or
		// between this read and the write) leaves the grant holding the old ones, so it is born
		// dead. A stale snapshot can only make a grant dead, never revive one.
		$start = self::snapshot();
		add_option(
			self::PREFIX . $id,
			array(
				'hash'     => hash( 'sha256', $secret ),
				'email'    => strtolower( $email ),
				'created'  => $now,
				'verified' => null === $verified_at ? $now : min( (int) $verified_at, $now ),
				'expires'  => $until,
				'epoch'    => $start['epoch'],
				'gen'      => $start['gen'],
				'via'      => $via,
				// The phone or computer it was opened on, as a fixed "kind|browser" pair the Account
				// tab names (P7). Never the raw user agent.
				'device'   => self::device_from_agent( isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ), 0, 512 ) : '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only matched against fixed patterns; only an allowlisted pair is stored.
			),
			'',
			false
		);
		self::trim( $id, $now );

		return array(
			'id'      => $id,
			'secret'  => $secret,
			'expires' => $until,
		);
	}

	/**
	 * The live grant a cookie value names.
	 *
	 * @param mixed    $cookie_value `<id>.<secret>`.
	 * @param int|null $now          Clock, for tests.
	 * @return array{id:string, email:string, created:int, verified:int, expires:int, epoch:int, via:string}|null
	 *         Null when missing, unknown, expired, from an older generation, or malformed.
	 */
	public static function find( $cookie_value, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( ! is_string( $cookie_value ) || ! preg_match( '/^([0-9a-f]{16})\.([0-9a-f]{64})\z/', $cookie_value, $m ) ) {
			return null;
		}
		$grant = self::read( self::PREFIX . $m[1] );
		if ( ! self::is_live( $grant, $now ) || ! hash_equals( (string) $grant['hash'], hash( 'sha256', $m[2] ) ) ) {
			return null;
		}
		return array(
			'id'       => $m[1],
			'email'    => (string) $grant['email'],
			'created'  => (int) $grant['created'],
			'verified' => (int) $grant['verified'],
			'expires'  => (int) $grant['expires'],
			'epoch'    => (int) $grant['epoch'],
			'via'      => isset( $grant['via'] ) && is_string( $grant['via'] ) ? $grant['via'] : 'code',
		);
	}

	/**
	 * The kind of phone or computer and its browser, from a user agent, as `kind|browser`. Only
	 * names from two fixed lists are ever returned, so nothing a visitor sends reaches the page;
	 * what is not recognized is ''. Order matters: iPads and Android tablets before phones, and
	 * Edge, Samsung and Opera before the Chrome they all claim to be.
	 *
	 * @param mixed $agent User agent.
	 * @return string Like `iphone|safari`, or `|` when nothing is recognized.
	 */
	public static function device_from_agent( $agent ) {
		$agent    = is_string( $agent ) ? $agent : '';
		$kinds    = array(
			'ipad'           => '/iPad/',
			'iphone'         => '/iPhone|iPod/',
			'android_tablet' => '/Android(?!.*Mobile)/',
			'android_phone'  => '/Android/',
			'chromebook'     => '/CrOS/',
			'windows'        => '/Windows NT/',
			'mac'            => '/Macintosh|Mac OS X/',
			'linux'          => '/Linux|X11/',
		);
		$browsers = array(
			'edge'    => '#Edg(e|A|iOS)?/#',
			'samsung' => '#SamsungBrowser/#',
			'opera'   => '#OPR/|Opera#',
			'firefox' => '#Firefox/|FxiOS/#',
			'chrome'  => '#Chrome/|CriOS/#',
			'safari'  => '#Safari/#',
		);
		$kind     = '';
		$browser  = '';
		foreach ( $kinds as $name => $pattern ) {
			if ( preg_match( $pattern, $agent ) ) {
				$kind = $name;
				break;
			}
		}
		foreach ( $browsers as $name => $pattern ) {
			if ( preg_match( $pattern, $agent ) ) {
				$browser = $name;
				break;
			}
		}
		return $kind . '|' . $browser;
	}

	/**
	 * Every live pass, newest first, for the Account tab's "Phones and computers" (P7). Only what
	 * the list shows: never the hash or the email.
	 *
	 * @param int|null $now Clock, for tests.
	 * @return array<int, array{id:string, device:string, via:string, created:int, expires:int}>
	 */
	public static function list_passes( $now = null ) {
		$now    = null === $now ? time() : (int) $now;
		$epoch  = self::epoch();
		$gen    = self::generation();
		$passes = array();
		foreach ( self::ids() as $id ) {
			$grant = self::read( self::PREFIX . $id );
			if ( ! self::is_live( $grant, $now, $epoch, $gen ) ) {
				continue;
			}
			$passes[] = array(
				'id'      => $id,
				'device'  => isset( $grant['device'] ) && is_string( $grant['device'] ) ? $grant['device'] : '|',
				'via'     => isset( $grant['via'] ) && is_string( $grant['via'] ) ? $grant['via'] : 'code',
				'created' => (int) $grant['created'],
				'expires' => (int) $grant['expires'],
			);
		}
		usort(
			$passes,
			function ( $a, $b ) {
				return array( $b['created'], $b['id'] ) <=> array( $a['created'], $a['id'] );
			}
		);
		return $passes;
	}

	/**
	 * What a Remove button posts for a pass instead of its id: an HMAC of the id, so the page never
	 * carries the id that names the pass's option and its cookie.
	 *
	 * @param string $grant_id Grant id.
	 * @return string 32 hex characters.
	 */
	public static function device_handle( $grant_id ) {
		return substr( hash_hmac( 'sha256', 'sitestaffr_app_device|' . $grant_id, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * The live pass a posted handle names.
	 *
	 * @param mixed    $handle device_handle() of a pass.
	 * @param int|null $now    Clock, for tests.
	 * @return array|null A list_passes() entry, or null when no live pass has that handle.
	 */
	public static function pass_for_handle( $handle, $now = null ) {
		if ( ! is_string( $handle ) || ! preg_match( '/^[0-9a-f]{32}\z/', $handle ) ) {
			return null;
		}
		foreach ( self::list_passes( $now ) as $pass ) {
			if ( hash_equals( self::device_handle( $pass['id'] ), $handle ) ) {
				return $pass;
			}
		}
		return null;
	}

	/**
	 * Whether a grant is live right now, read fresh from the table (not this request's memo). Reset
	 * asks this under its lock, so a pass removed while its request waited cannot reset the link.
	 *
	 * @param mixed    $grant_id Grant id.
	 * @param int|null $now      Clock, for tests.
	 * @return array|null The stored grant, or null.
	 */
	public static function live( $grant_id, $now = null ) {
		if ( ! is_string( $grant_id ) || ! preg_match( '/^[0-9a-f]{16}\z/', $grant_id ) ) {
			return null;
		}
		$grant = self::read( self::PREFIX . $grant_id );
		return self::is_live( $grant, null === $now ? time() : (int) $now ) ? $grant : null;
	}

	/**
	 * One grant: "Stop changes on this phone", or a signer who was removed.
	 *
	 * @param string $grant_id Grant id.
	 */
	public static function revoke( $grant_id ) {
		if ( is_string( $grant_id ) && preg_match( '/^[0-9a-f]{16}\z/', $grant_id ) ) {
			delete_option( self::PREFIX . $grant_id );
			self::$current = null;
		}
	}

	/**
	 * Every grant, including one a racing request is writing right now. The generation is
	 * random, not a counter, so a slow writer or a diagnostics reset can never bring an old
	 * value back.
	 */
	public static function revoke_all() {
		global $wpdb;
		// Written straight to the table: update_option() trusts the object cache and writes
		// nothing when the cache holds a row the table lost, which would quietly leave the
		// born-dead backstop off.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deliberately uncached; see the file header.
		$gen = bin2hex( random_bytes( 16 ) );
		$wpdb->replace(
			$wpdb->options,
			array(
				'option_name'  => self::GEN_OPTION,
				'option_value' => $gen,
				'autoload'     => 'off',
			)
		);
		wp_cache_delete( self::GEN_OPTION, 'options' );
		foreach ( self::ids() as $id ) {
			delete_option( self::PREFIX . $id );
		}
		self::$current = null;
		// This request now lives after its own revoke: Reset in the App re-issues the resetting
		// phone's grant in the same request, so that grant must carry the new generations (the
		// one just written, and the link epoch Reset moved first). A revoke from any OTHER
		// request still writes a different generation and kills it.
		self::$snapshot = array(
			'epoch' => self::epoch(),
			'gen'   => $gen,
		);
	}

	/**
	 * Ends every pass one way of unlocking opened: removing a device's passkey (P9) ends the passes
	 * it issued, not only the passkey (second security review, finding 4).
	 *
	 * @param string $via `passkey:<id>` as issue() stored it. `code` is refused: it names every
	 *                    code pass at once, which is what revoke_all() is for.
	 * @return string[] The ids of the passes ended.
	 */
	public static function revoke_via( $via ) {
		if ( ! is_string( $via ) || ! preg_match( '/^passkey:[A-Za-z0-9_-]{1,255}\z/', $via ) ) {
			return array();
		}
		$ended = array();
		foreach ( self::ids() as $id ) {
			$grant = self::read( self::PREFIX . $id );
			if ( is_array( $grant ) && isset( $grant['via'] ) && is_string( $grant['via'] ) && hash_equals( $grant['via'], $via ) ) {
				delete_option( self::PREFIX . $id );
				$ended[] = $id;
			}
		}
		self::$current = null;
		return $ended;
	}

	/**
	 * Fields a pass carries beside its proof: the passkey setup ticket from the code that opened it
	 * (P9), and, once that phone's passkey is set up, how it now unlocks. Never the hash, email,
	 * dates or generations, which only issue() writes.
	 *
	 * @param string $grant_id Grant id.
	 * @param array  $fields   `ticket`, `ticket_until`, `via`; a null value removes the field.
	 * @return bool Whether a live pass was updated.
	 */
	public static function annotate( $grant_id, array $fields ) {
		global $wpdb;
		$grant = self::live( $grant_id );
		if ( null === $grant ) {
			return false;
		}
		foreach ( array_intersect_key( $fields, array_flip( array( 'ticket', 'ticket_until', 'via' ) ) ) as $key => $value ) {
			if ( null === $value ) {
				unset( $grant[ $key ] );
			} else {
				$grant[ $key ] = $value;
			}
		}
		if ( isset( $grant['via'] ) && ( ! is_string( $grant['via'] ) || ! preg_match( '/^(code|passkey:[A-Za-z0-9_-]{1,255})\z/', $grant['via'] ) ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deliberately uncached, like every pass read.
		$done = $wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $grant ) ), array( 'option_name' => self::PREFIX . $grant_id ) );
		wp_cache_delete( self::PREFIX . $grant_id, 'options' );
		self::$current = null;
		return false !== $done;
	}

	/**
	 * The passkey setup ticket a pass holds, while it is still young.
	 *
	 * @param string   $grant_id Grant id.
	 * @param int|null $now      Clock, for tests.
	 * @return string '' without one.
	 */
	public static function ticket( $grant_id, $now = null ) {
		$grant = self::live( $grant_id, $now );
		$now   = null === $now ? time() : (int) $now;
		if ( ! is_array( $grant ) || ! isset( $grant['ticket'], $grant['ticket_until'] ) || ! is_string( $grant['ticket'] ) || (int) $grant['ticket_until'] <= $now ) {
			return '';
		}
		return preg_match( '/^[0-9a-f]{64}\z/', $grant['ticket'] ) ? $grant['ticket'] : '';
	}

	/**
	 * Gives the grant generation a random value before the first passkey is bound to it (P2 left it
	 * unset, and sha256('') is the same on every site and comes back with any restore). Passes that
	 * were stamped with the empty generation move to the new one, so nobody is locked out by it.
	 *
	 * @return string The generation now.
	 */
	public static function seed_generation() {
		global $wpdb;
		if ( '' !== self::generation() ) {
			return self::generation();
		}
		$gen = bin2hex( random_bytes( 16 ) );
		// INSERT IGNORE: a revoke_all() or another seed that got there first wins.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Deliberately uncached; the table name is WordPress's own.
		$added = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::GEN_OPTION, $gen ) );
		wp_cache_delete( self::GEN_OPTION, 'options' );
		if ( 1 !== (int) $added ) {
			return self::generation();
		}
		foreach ( self::ids() as $id ) {
			$grant = self::read( self::PREFIX . $id );
			if ( is_array( $grant ) && isset( $grant['gen'] ) && '' === $grant['gen'] ) {
				$grant['gen'] = $gen;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deliberately uncached.
				$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $grant ) ), array( 'option_name' => self::PREFIX . $id ) );
				wp_cache_delete( self::PREFIX . $id, 'options' );
			}
		}
		if ( null !== self::$snapshot && '' === self::$snapshot['gen'] ) {
			self::$snapshot['gen'] = $gen;
		}
		self::$current = null;
		return $gen;
	}

	/**
	 * The CSRF value a grant holder's forms carry, bound to that grant and that action.
	 *
	 * @param string $grant_id Grant id.
	 * @param string $action   App action.
	 * @return string
	 */
	public static function csrf( $grant_id, $action ) {
		return hash_hmac( 'sha256', 'sitestaffr_app_csrf|' . $grant_id . '|' . $action, wp_salt( 'auth' ) );
	}

	/**
	 * Whether a submitted CSRF value is the one for this grant and action.
	 *
	 * @param string $grant_id Grant id.
	 * @param string $action   App action.
	 * @param mixed  $value    Submitted value.
	 * @return bool
	 */
	public static function verify_csrf( $grant_id, $action, $value ) {
		return is_string( $value ) && hash_equals( self::csrf( $grant_id, $action ), $value );
	}

	/**
	 * The grant this request carries, or null. Looked up once per request (every form asks for
	 * it); a revoke in this request forgets it. Also fixes the request's snapshot.
	 */
	public static function from_request() {
		self::snapshot();
		$name = self::cookie_name();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- find() accepts only the exact hex shape.
		$value = isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ? wp_unslash( $_COOKIE[ $name ] ) : '';
		if ( null === self::$current || self::$current[0] !== $value ) {
			self::$current = array( $value, '' === $value ? null : self::find( $value ) );
		}
		return self::$current[1];
	}

	/**
	 * The secret half of this request's cookie, only while it names a live grant. The App keys the
	 * proof in its data URLs (`v=`) with it, so only the browser holding the cookie can mint one.
	 *
	 * @return string '' without a live grant.
	 */
	public static function request_secret() {
		if ( null === self::from_request() ) {
			return '';
		}
		return substr( (string) self::$current[0], 17 );
	}

	/**
	 * sha256 of the random grant generation, which passkeys are bound to (P9 / M3, second review
	 * finding 3): revoke_all() rotates it, so a passkey set up before a Reset stops working.
	 *
	 * @return string
	 */
	public static function generation_hash() {
		return hash( 'sha256', self::generation() );
	}

	/**
	 * The link and grant generations as this request first saw them. Read once, at the first
	 * from_request() or issue(); the App's dispatcher calls it before anything else.
	 *
	 * @return array{epoch:int, gen:string}
	 */
	public static function snapshot() {
		if ( null === self::$snapshot ) {
			self::$snapshot = array(
				'epoch' => self::epoch(),
				'gen'   => self::generation(),
			);
		}
		return self::$snapshot;
	}

	/** Forgets the snapshot and the memoized grant: a new request, in tests and WP-CLI loops. */
	public static function reset_request_state() {
		self::$snapshot = null;
		self::$current  = null;
	}

	/** Grants ride in a Secure cookie, so plain http gets none (wp-env tests use the filter). */
	public static function can_set_cookie() {
		return is_ssl() || (bool) apply_filters( 'sitestaffr_app_allow_insecure_grants', false );
	}

	/**
	 * Sends the grant cookie. Its lifetime is the grant's, fixed when it was issued.
	 *
	 * @param array|null $pair What issue() returned; null (nothing issued) sets nothing.
	 * @return bool False with no grant, over plain http, or when headers are already out.
	 */
	public static function set_cookie( $pair ) {
		if ( ! is_array( $pair ) || ! isset( $pair['id'], $pair['secret'], $pair['expires'] ) || ! self::can_set_cookie() ) {
			return false;
		}
		return setcookie( self::cookie_name(), $pair['id'] . '.' . $pair['secret'], self::cookie_options( (int) $pair['expires'] ) );
	}

	public static function clear_cookie() {
		setcookie( self::cookie_name(), '', self::cookie_options( 1 ) );
	}

	private static function cookie_options( $expires ) {
		return array(
			'expires'  => $expires,
			'path'     => self::cookie_path(),
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	/**
	 * Whether a stored grant is live.
	 *
	 * @param mixed       $grant The stored value.
	 * @param int         $now   Clock.
	 * @param int|null    $epoch The link epoch, when the caller already read it (a list reads it once).
	 * @param string|null $gen   The grant generation, likewise.
	 */
	private static function is_live( $grant, $now, $epoch = null, $gen = null ) {
		return is_array( $grant )
			&& isset( $grant['hash'], $grant['email'], $grant['created'], $grant['verified'], $grant['expires'], $grant['epoch'], $grant['gen'] )
			&& (int) $grant['expires'] > $now
			&& (int) $grant['epoch'] === ( null === $epoch ? self::epoch() : (int) $epoch )
			&& hash_equals( null === $gen ? self::generation() : (string) $gen, (string) $grant['gen'] );
	}

	/**
	 * Clears grants that are surely dead (expired, damaged, from an older link or grant
	 * generation), then the oldest live ones past MAX_GRANTS. Never the grant just issued: a
	 * burst in one second would otherwise tie and could drop it. A grant from a NEWER link
	 * generation than this request knows is left alone; it is another request's post-Reset grant.
	 *
	 * @param string $keep The grant just issued.
	 * @param int    $now  Clock.
	 */
	private static function trim( $keep, $now ) {
		$epoch   = self::epoch();
		$gen     = self::generation();
		$created = array();
		foreach ( self::ids() as $id ) {
			if ( $id === $keep ) {
				continue;
			}
			$grant = self::read( self::PREFIX . $id );
			if ( null === $grant ) {
				continue; // Gone already, or the read failed: never delete on a failed read.
			}
			$dead = ! is_array( $grant )
				|| ! isset( $grant['created'], $grant['expires'], $grant['epoch'], $grant['gen'] )
				|| (int) $grant['expires'] <= $now
				|| (int) $grant['epoch'] < $epoch
				|| ( (int) $grant['epoch'] === $epoch && ! hash_equals( $gen, (string) $grant['gen'] ) );
			if ( $dead ) {
				delete_option( self::PREFIX . $id );
				continue;
			}
			$created[ $id ] = (int) $grant['created'];
		}
		uksort(
			$created,
			function ( $a, $b ) use ( $created ) {
				return array( $created[ $a ], $a ) <=> array( $created[ $b ], $b );
			}
		);
		while ( count( $created ) >= self::MAX_GRANTS ) {
			$oldest = array_key_first( $created );
			delete_option( self::PREFIX . $oldest );
			unset( $created[ $oldest ] );
		}
	}

	private static function ids() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One option per grant; options have no prefix lookup API.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
		$ids   = array();
		foreach ( (array) $names as $name ) {
			$id = substr( $name, strlen( self::PREFIX ) );
			if ( preg_match( '/^[0-9a-f]{16}\z/', $id ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/** One option straight from the table: no cache read, no `notoptions` write. */
	private static function read( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Deliberately uncached; see the file header.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
		return null === $value ? null : maybe_unserialize( $value );
	}

	private static function epoch() {
		return absint( self::read( self::EPOCH_OPTION ) );
	}

	private static function generation() {
		$gen = self::read( self::GEN_OPTION );
		return is_string( $gen ) ? $gen : '';
	}
}
