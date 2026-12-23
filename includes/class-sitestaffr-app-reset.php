<?php
/**
 * Reset the SiteStaffr App link (plugin #588, build plan task P3; Reset round 1, numbers 1, 3, 4, 5).
 *
 * One reset for the App (Account → Reset the App link) and wp-admin (Settings → Email
 * Notifications → SiteStaffr App): a new link, every transcript link and every pass dead, and the
 * new link emailed only to the person who reset it (Mario, 2026-11-02: no other email; the team
 * gets it only when the owner taps "Send the new link to your team").
 *
 * Why the lock and the re-check (security, not tidiness):
 * - A stolen phone's reset can pass the App's gate a moment before the owner's reset lands. If it
 *   then ran, the new link would be mailed to the stolen pass's address. So, under the lock, a
 *   reset from the App goes ahead only while the link it was let in with is still the link and its
 *   pass still exists.
 * - Two resets that interleave could leave the first one's re-issued pass alive after the second
 *   (it would be stamped with the second's generations). The lock makes each reset one step.
 * The lock is an option row claimed by compare-and-set, so it works on every database (some hosts
 * refuse GET_LOCK) and a dead request's claim lapses after LOCK_TTL.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-set on single option rows; the options API has none.
class SiteStaffr_App_Reset {

	const LOCK_OPTION = 'sitestaffr_app_reset_lock';

	/** A claim older than this belongs to a request that died; the next reset may take it. */
	const LOCK_TTL = 60;

	/** How long a reset waits for another one to finish, in seconds. */
	const LOCK_WAIT = 5;

	/** "Send the new link to your team", per site per day (App and wp-admin together). */
	const TEAM_PER_DAY = 5;

	/** The done screen's state, per pass, shown once. */
	const FLASH_PREFIX = 'sitestaffr_app_reset_flash_';

	/** @var float|null Seconds a lock wait sleeps between tries; tests set 0. */
	public static $poll = 0.1;

	/**
	 * Resets the link.
	 *
	 * @param string     $by_email   Who gets the new link: the pass's own address, or the WordPress user's.
	 * @param array|null $keep       The resetting pass (find()'s shape) to re-issue on this browser,
	 *                               with its old expiry and verified time; null from wp-admin or an
	 *                               admin in the App (nothing is set on the browser).
	 * @param string     $from_token The link this request was let in with; '' from wp-admin.
	 * @return array{url:string, pair:array|null, mailed:bool}|WP_Error `already_reset` when the link
	 *         or the pass changed since the request began, `busy` when another reset held the lock,
	 *         `not_reset` when the new link could not be written (every pass has ended all the same).
	 */
	public static function reset( $by_email, $keep, $from_token ) {
		$lock = self::lock();
		if ( '' === $lock ) {
			return new WP_Error( 'busy', __( 'Another reset is running. Try again in a minute.', 'sitestaffr' ) );
		}
		$rotated = null;
		try {
			$current = self::raw( SiteStaffr_Leads::TOKEN_OPTION );
			$current = is_string( $current ) ? $current : '';
			if ( '' !== $from_token && ( '' === $current || ! hash_equals( $current, (string) $from_token ) ) ) {
				return self::already_reset();
			}
			if ( null !== $keep && ( ! isset( $keep['id'] ) || null === SiteStaffr_App_Grants::live( $keep['id'] ) ) ) {
				return self::already_reset(); // Removed, stopped or reset while this request waited.
			}
			$rotated = self::rotate( $current );
			if ( 'moved' === $rotated ) {
				// The link did not change, so never "This link was just reset" (third review finding 3).
				return new WP_Error( 'not_reset', __( "The reset didn't finish. Every phone needs a code again. Try Reset again in a minute.", 'sitestaffr' ) );
			}
			if ( 'epoch' === $rotated ) {
				// The link and every pass changed, but old lead emails' conversation links did not.
				return new WP_Error( 'epoch', __( 'The link was reset, but conversation links in old emails may still open. Reset again to stop them.', 'sitestaffr' ) );
			}

			$pair = null;
			if ( null !== $keep ) {
				// This browser keeps working until its old pass would have ended; never a fresh 30
				// days and never freshly verified (security review 2026-10-30, finding 3).
				$pair = SiteStaffr_App_Grants::issue( $by_email, null, (int) $keep['expires'], (int) $keep['verified'] );
			}
			$url = SiteStaffr_Leads::get_page_url();
		} finally {
			self::unlock( $lock );
			// The generation moved with the passes, so every passkey is already refused; this deletes them.
			if ( null !== $rotated ) {
				SiteStaffr_App_Passkeys::revoke_all_or_retry();
			}
			self::after_link_changed( $rotated );
		}
		// Mailed after the lock: a slow mail server must not outlast the lock's lease (review finding 4).
		return array(
			'url'    => $url,
			'pair'   => $pair,
			'mailed' => SiteStaffr_App::mail_link( $by_email, $url, __( 'Your new SiteStaffr App link', 'sitestaffr' ) ),
		);
	}

	/**
	 * Every link and every pass, Blog Agent review links included, with no one to mail: the WP-CLI
	 * runbook (SiteStaffr_Magic_Link::revoke_all_links()).
	 *
	 * @return int The new transcript-link epoch, 0 when another reset held the lock or a step
	 *             did not take (run it again).
	 */
	public static function revoke_links() {
		$lock = self::lock();
		if ( '' === $lock ) {
			return 0;
		}
		$rotated = null;
		try {
			$current = self::raw( SiteStaffr_Leads::TOKEN_OPTION );
			$rotated = self::rotate( is_string( $current ) ? $current : '', true );
			if ( '' !== $rotated ) {
				return 0;
			}
			return (int) self::raw( SiteStaffr_Magic_Link::EPOCH_OPTION );
		} finally {
			self::unlock( $lock );
			if ( null !== $rotated ) {
				SiteStaffr_App_Passkeys::revoke_all_or_retry();
			}
			self::after_link_changed( $rotated );
		}
	}

	/**
	 * Wrong codes typed through the old link pause the site's codes in the middleware for 24 hours,
	 * keyed on the site, not the link: once the link has changed, the pause goes with it, or a
	 * former employee could keep the team from unlocking new phones day after day (middleware #476).
	 * Not when the link did not change (`moved`), and not retried: the pause ends by itself.
	 *
	 * @param string|null $rotated rotate()'s answer, null when it never ran.
	 */
	private static function after_link_changed( $rotated ) {
		if ( '' === $rotated || 'epoch' === $rotated ) {
			SiteStaffr_App_Codes::post( '/api/app/clear-code-pause', array() );
		}
	}

	/**
	 * The epoch, the new token and the passes, in that order. Only under the lock.
	 *
	 * The epoch moves first because every pass is checked against it live: once it has moved, no
	 * request can find a pass from before the reset. App::access() reads the link before the pass,
	 * so a request that read the NEW link always finds its old pass dead, and can never be sent on
	 * to the new link with it (plugin #723, review finding N2).
	 *
	 * @param string $current The token as stored now ('' for none yet).
	 * @param bool   $all     The WP-CLI revoke: Blog Agent review links end too.
	 * @return string '' done; `moved` when the token moved under us (a writer outside the lock):
	 *                the epoch and passes may have changed, the link did not, so refuse;
	 *                `epoch` when the link and passes changed but the epoch did not.
	 */
	private static function rotate( $current, $all = false ) {
		$blog_epoch = SiteStaffr_Magic_Link::BLOG_EPOCH_OPTION;
		if ( ! $all && null === self::raw( $blog_epoch ) ) {
			// Blog Agent review links are not App links: they keep the epoch they were signed under,
			// and from now on only the WP-CLI revoke moves it (second review: autopilot review emails).
			$shared = absint( self::raw( SiteStaffr_Magic_Link::EPOCH_OPTION ) );
			if ( self::cas( $blog_epoch, null, (string) $shared ) ) {
				SiteStaffr_Magic_Link::remember_epoch( $blog_epoch, $shared );
			}
		}

		// Every transcript link already sent stops working, and every pass from the old epoch.
		$bumped = false;
		for ( $try = 0; $try < 5 && ! $bumped; $try++ ) {
			$raw    = self::raw( SiteStaffr_Magic_Link::EPOCH_OPTION );
			$epoch  = absint( $raw ) + 1;
			$bumped = self::cas( SiteStaffr_Magic_Link::EPOCH_OPTION, null === $raw ? null : (string) $raw, (string) $epoch );
		}
		if ( $bumped ) {
			SiteStaffr_Magic_Link::remember_epoch( SiteStaffr_Magic_Link::EPOCH_OPTION, $epoch );
			$blog = self::raw( $blog_epoch );
			if ( $all && null !== $blog ) {
				// The CLI ends Blog Agent review links too. Their epoch was set from an older shared
				// one, so the new shared epoch always differs from it.
				$bumped = self::cas( $blog_epoch, (string) $blog, (string) $epoch );
				if ( $bumped ) {
					SiteStaffr_Magic_Link::remember_epoch( $blog_epoch, $epoch );
				}
			}
		}

		$token = bin2hex( random_bytes( 32 ) );
		if ( ! self::cas( SiteStaffr_Leads::TOKEN_OPTION, '' === $current ? null : $current, $token ) ) {
			SiteStaffr_App_Grants::revoke_all(); // Fail closed: the passes go with the epoch they were bound to.
			return 'moved';
		}
		// This request prints the link it just made from here on (second review, low 1).
		SiteStaffr_Leads::remember_token( $token );

		// Every pass row gone and the grant generation rotated (passkeys bind to it, P9). Its
		// snapshot now reads the epoch just written, so a pass re-issued by this request lives.
		SiteStaffr_App_Grants::revoke_all();
		return $bumped ? '' : 'epoch';
	}

	/* ---------------------------------------------------------------------------------------------
	 * The team.
	 * ------------------------------------------------------------------------------------------- */

	/**
	 * Who "Send the new link to your team" mails: the Conversation finished recipients (they get
	 * the link in every lead email), less the person who reset it, who already has it.
	 *
	 * @param string $except The resetter's address.
	 * @return array<int,array{email:string, role:string}> role `to` (gets every email) or `cc`.
	 */
	public static function team( $except ) {
		if ( ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_CONVERSATION ) ) {
			return array();
		}
		list( $to, $cc ) = SiteStaffr_Email_Recipients::resolve( SiteStaffr_Email_Recipients::EVENT_CONVERSATION );
		$except = strtolower( trim( (string) $except ) );
		$seen   = array( $except => true );
		$out    = array();
		foreach ( array_merge( array( array( $to, 'to' ) ), array_map( static function ( $e ) { return array( $e, 'cc' ); }, (array) $cc ) ) as $entry ) {
			$key = strtolower( trim( (string) $entry[0] ) );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'email' => (string) $entry[0],
				'role'  => $entry[1],
			);
		}
		return $out;
	}

	/**
	 * Mails the current link to the team.
	 *
	 * @param string $except The resetter's address.
	 * @return array|WP_Error The team that was sent to, or `too_many` past TEAM_PER_DAY.
	 */
	public static function send_team( $except ) {
		$team = self::team( $except );
		if ( ! $team ) {
			return array();
		}
		if ( ! self::claim_daily( 'sitestaffr_app_team_link_', self::TEAM_PER_DAY ) ) {
			return new WP_Error( 'too_many', __( 'The link has been sent to your team a few times today. Try again tomorrow.', 'sitestaffr' ) );
		}
		$url = SiteStaffr_Leads::get_page_url();
		foreach ( $team as $person ) {
			SiteStaffr_App::mail_link( $person['email'], $url, __( 'Your SiteStaffr App link', 'sitestaffr' ) );
		}
		return $team;
	}

	/**
	 * One of a day's few sends, claimed by compare-and-set so parallel requests cannot pass the cap.
	 * Yesterday's counter is cleared on the way.
	 *
	 * @param string $prefix Option name before the date.
	 * @param int    $max    Sends a day.
	 * @return bool
	 */
	public static function claim_daily( $prefix, $max ) {
		$name = $prefix . gmdate( 'Ymd' );
		delete_option( $prefix . gmdate( 'Ymd', time() - DAY_IN_SECONDS ) );
		for ( $try = 0; $try < 3; $try++ ) {
			$raw = self::raw( $name );
			$n   = null === $raw || '' === $raw ? 0 : absint( $raw );
			if ( $n >= $max ) {
				return false;
			}
			if ( self::cas( $name, null === $raw ? null : (string) $raw, (string) ( $n + 1 ) ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------------------------------------------------------------------------------------
	 * The done screen's flash.
	 * ------------------------------------------------------------------------------------------- */

	/** This request's flash owner: the WordPress admin, else its pass (SiteStaffr_App::actor_email()). */
	public static function who() {
		$grant = SiteStaffr_App::admin_request() ? null : SiteStaffr_App_Grants::from_request();
		return is_array( $grant ) ? 'grant|' . $grant['id'] : 'user|' . get_current_user_id();
	}

	/**
	 * @param string $who  `grant|<id>` or `user|<id>`.
	 * @param array  $data What the screen shows.
	 */
	public static function set_flash( $who, array $data ) {
		set_transient( self::FLASH_PREFIX . md5( $who ), $data, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * @param string $who `grant|<id>` or `user|<id>`.
	 * @return array|null Once.
	 */
	public static function take_flash( $who ) {
		$key   = self::FLASH_PREFIX . md5( $who );
		$flash = get_transient( $key );
		delete_transient( $key );
		return is_array( $flash ) ? $flash : null;
	}

	/* ---------------------------------------------------------------------------------------------
	 * Option rows, uncached.
	 * ------------------------------------------------------------------------------------------- */

	/** @return string '' when another reset held the lock past LOCK_WAIT. */
	private static function lock() {
		$mine     = time() . '.' . bin2hex( random_bytes( 8 ) );
		$deadline = microtime( true ) + self::LOCK_WAIT;
		do {
			$held = self::raw( self::LOCK_OPTION );
			if ( null === $held || '' === $held ) {
				if ( self::cas( self::LOCK_OPTION, null === $held ? null : '', $mine ) ) {
					return $mine;
				}
			} elseif ( time() - (int) strtok( (string) $held, '.' ) > self::LOCK_TTL && self::cas( self::LOCK_OPTION, (string) $held, $mine ) ) {
				return $mine;
			}
			if ( self::$poll > 0 ) {
				usleep( (int) ( self::$poll * 1000000 ) );
			}
		} while ( microtime( true ) < $deadline && self::$poll > 0 );
		return '';
	}

	private static function unlock( $mine ) {
		self::cas( self::LOCK_OPTION, $mine, '' );
	}

	private static function already_reset() {
		return new WP_Error( 'already_reset', __( 'This link was just reset. Open the app from your newest email.', 'sitestaffr' ) );
	}

	/**
	 * One option straight from the table.
	 *
	 * @param string $name Option.
	 * @return mixed Null when there is no row.
	 */
	private static function raw( $name ) {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
		return null === $value ? null : maybe_unserialize( $value );
	}

	/**
	 * Moves an option from $from to $to in one statement: true only for the request that moved it.
	 * Every cache that could hold the old value is dropped, including `alloptions`: the epoch is
	 * autoloaded, and a persistent object cache would otherwise keep accepting old links.
	 *
	 * @param string      $name Option.
	 * @param string|null $from Expected value; null when there is no row yet.
	 * @param string      $to   New value.
	 * @return bool
	 */
	private static function cas( $name, $from, $to ) {
		global $wpdb;
		if ( null === $from ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '', 'no')", $name ) );
			$from = '';
		}
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $to, $name, (string) $from ) );
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return 1 === (int) $changed;
	}
}
// phpcs:enable
