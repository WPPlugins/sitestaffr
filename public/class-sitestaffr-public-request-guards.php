<?php
/**
 * Shared public request guards for widget AJAX handlers.
 *
 * @since      0.14.322
 * @package    SiteStaffr
 * @subpackage SiteStaffr/public
 */

/**
 * SiteStaffr Public Request Guards class.
 *
 * Callers MUST call verify_nonce() at the top of the handler; it dies on failure.
 * The field accessors then read verified POST data.
 *
 * @since      0.14.322
 * @package    SiteStaffr
 * @subpackage SiteStaffr/public
 * @author     SiteStaffr
 */
class SiteStaffr_Public_Request_Guards {

	/**
	 * Nonce action for the current request.
	 *
	 * @since 1.4.16
	 * @var string
	 */
	private static $nonce_action = '';

	/**
	 * Nonce field name for the current request.
	 *
	 * @since 1.4.16
	 * @var string
	 */
	private static $nonce_field = '';

	/**
	 * Verify a WordPress nonce from POST payload.
	 *
	 * Dies on failure. Must be called at the top of every AJAX handler before any field access.
	 *
	 * @since 1.4.16
	 *
	 * @param string $action Nonce action.
	 * @param string $field  Nonce field name in $_POST/$_REQUEST.
	 * @return void
	 */
	public static function verify_nonce( $action, $field = 'nonce' ) {
		self::$nonce_action = $action;
		self::$nonce_field  = $field;
		check_ajax_referer( $action, $field );
	}

	/**
	 * Run all public endpoint security guards in a single call.
	 *
	 * Dies automatically on any failure. Each check is optional —
	 * omit a key to skip it.
	 *
	 * Execution order: nonce → honeypot → ban → global rate limit →
	 * per-IP rate limit → burst detection → message length.
	 *
	 * @since 1.6.0
	 *
	 * @param array $config {
	 *     @type string $nonce_action       Required. Nonce action name.
	 *     @type string $ip                 Client IP. Required if using rate/ban/burst checks.
	 *     @type bool   $honeypot           Check honeypot field. Default false.
	 *     @type bool   $ban_check          Check the IP and device (sitestaffr_vid cookie) ban lists. Default false.
	 *     @type int    $global_limit       Global requests/min (0 = skip). Default 0.
	 *     @type int    $rate_limit         Per-IP requests/min (0 = skip). Default 0.
	 *     @type bool   $burst_detect       Enable burst detection (8+ in 10s = 2min block). Default false.
	 *     @type int    $max_message_length Max POST message length (0 = skip). Default 0.
	 *     @type string $message_field      POST field to check length against. Default 'message'.
	 * }
	 * @return void
	 */
	public static function enforce_public_guards( $config ) {
		$action = $config['nonce_action'];
		$ip     = isset( $config['ip'] ) ? $config['ip'] : '';
		$prefix = sanitize_key( str_replace( 'sitestaffr_', '', $action ) );

		self::verify_nonce( $action );

		if ( ! empty( $config['honeypot'] ) && self::is_honeypot_triggered() ) {
			SiteStaffr_Logger::legacy( sprintf( '[Guard:%s] Honeypot triggered for IP %s', $prefix, $ip ) );
			wp_send_json_error( array( 'message' => 'Security verification failed.' ), 403 );
		}

		if ( ! empty( $config['ban_check'] ) ) {
			$ban_reason = '';
			if ( self::is_banned_ip( $ip ) ) {
				$ban_reason = 'ip_banned';
				SiteStaffr_Logger::legacy( sprintf( '[Guard:%s] Blocked banned IP %s', $prefix, $ip ) );
			} elseif ( self::is_banned_visitor( self::get_visitor_id() ) ) {
				$ban_reason = 'visitor_banned';
				SiteStaffr_Logger::legacy( sprintf( '[Guard:%s] Blocked banned device (IP %s)', $prefix, $ip ) );
			}
			if ( '' !== $ban_reason ) {
				wp_send_json_error( array(
					'message'    => 'Access denied.',
					'error_code' => 'IDENTIFIER_BANNED',
					'reason'     => $ban_reason,
				), 403 );
			}
		}

		$global_limit = isset( $config['global_limit'] ) ? intval( $config['global_limit'] ) : 0;
		if ( $global_limit > 0 ) {
			$global_key = 'sitestaffr_' . $prefix . '_global';
			if ( ! self::allow_rate_limited_request( $global_key, $global_limit, 60 ) ) {
				SiteStaffr_Logger::legacy( sprintf( '[Guard:%s] Global rate limit exceeded (%d/min)', $prefix, $global_limit ) );
				wp_send_json_error( array(
					'message'     => 'Service temporarily unavailable. Try again later.',
					'retry_after' => 60,
					'code'        => 'rate_limited',
				), 503 );
			}
		}

		$rate_limit = isset( $config['rate_limit'] ) ? intval( $config['rate_limit'] ) : 0;
		if ( $rate_limit > 0 && '' !== $ip ) {
			$ip_hash = hash( 'sha256', $ip );
			$ip_key  = 'sitestaffr_' . $prefix . '_ip_' . $ip_hash;
			if ( ! self::allow_rate_limited_request( $ip_key, $rate_limit, 60 ) ) {
				SiteStaffr_Logger::legacy( sprintf( '[Guard:%s] Per-IP rate limit exceeded for IP %s', $prefix, $ip ) );
				wp_send_json_error( array(
					'message'     => 'Too many requests. Please wait a moment.',
					'retry_after' => 60,
					'code'        => 'rate_limited',
				), 429 );
			}
		}

		// Burst detection: 8+ requests in 10 seconds blocks the IP for 2 minutes.
		if ( ! empty( $config['burst_detect'] ) && '' !== $ip ) {
			$ip_hash     = hash( 'sha256', $ip );
			$block_key   = 'sitestaffr_' . $prefix . '_blocked_' . $ip_hash;
			$pattern_key = 'sitestaffr_' . $prefix . '_pattern_' . $ip_hash;

			if ( get_transient( $block_key ) ) {
				wp_send_json_error( array(
					'message'     => 'Too many requests. Please wait a moment.',
					'retry_after' => 120,
					'code'        => 'rate_limited',
				), 429 );
			}

			$timestamps   = get_transient( $pattern_key );
			$current_time = time();
			if ( false === $timestamps ) {
				$timestamps = array();
			}
			$timestamps   = array_filter( $timestamps, function ( $ts ) use ( $current_time ) {
				return ( $current_time - $ts ) < 10;
			} );
			$timestamps[] = $current_time;

			if ( count( $timestamps ) >= 8 ) {
				set_transient( $block_key, true, 120 );
				SiteStaffr_Logger::legacy( sprintf( '[Guard:%s] Burst detected — blocking IP %s for 2min', $prefix, $ip ) );
				wp_send_json_error( array(
					'message'     => 'Too many requests. Please wait a moment.',
					'retry_after' => 120,
					'code'        => 'rate_limited',
				), 429 );
			}

			set_transient( $pattern_key, $timestamps, 10 );
		}

		$max_len = isset( $config['max_message_length'] ) ? intval( $config['max_message_length'] ) : 0;
		if ( $max_len > 0 ) {
			$msg_field = isset( $config['message_field'] ) ? $config['message_field'] : 'message';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified above
			$raw_len = isset( $_POST[ $msg_field ] ) ? strlen( sanitize_text_field( wp_unslash( $_POST[ $msg_field ] ) ) ) : 0;
			if ( $raw_len > $max_len ) {
				wp_send_json_error( array( 'message' => 'Message too long.' ), 400 );
			}
		}
	}

	/**
	 * Read a text field from $_POST with unslash + sanitize.
	 *
	 * Caller must have already verified the nonce via verify_nonce().
	 *
	 * @since 0.14.322
	 *
	 * @param string $field Field key.
	 * @return string
	 */
	public static function get_post_text_field( $field ) {
		check_ajax_referer( self::$nonce_action, self::$nonce_field );
		if ( ! isset( $_POST[ $field ] ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
	}

	/**
	 * Read an absolute integer field from $_POST with unslash.
	 *
	 * Caller must have already verified the nonce via verify_nonce().
	 *
	 * @since 0.14.360
	 *
	 * @param string $field Field key.
	 * @return int
	 */
	public static function get_post_absint( $field ) {
		check_ajax_referer( self::$nonce_action, self::$nonce_field );
		if ( ! isset( $_POST[ $field ] ) ) {
			return 0;
		}
		return absint( wp_unslash( $_POST[ $field ] ) );
	}

	/**
	 * Read a key field from $_POST with unslash + sanitize_key.
	 *
	 * Caller must have already verified the nonce via verify_nonce().
	 *
	 * @since 0.14.360
	 *
	 * @param string $field Field key.
	 * @return string
	 */
	public static function get_post_key_field( $field ) {
		check_ajax_referer( self::$nonce_action, self::$nonce_field );
		if ( ! isset( $_POST[ $field ] ) ) {
			return '';
		}
		return sanitize_key( wp_unslash( $_POST[ $field ] ) );
	}

	/**
	 * Read a structured data payload from $_POST with unslash + sanitize.
	 *
	 * For SDP offers and JSON payloads (transcripts, usage data, contact fields).
	 * wp_kses() with an empty allowlist strips all HTML but preserves the text/JSON.
	 * The calling handler must still validate with json_decode() or an SDP parser;
	 * the receiving middleware verifies the HMAC signature.
	 *
	 * Caller must have already verified the nonce via verify_nonce().
	 *
	 * @since 0.14.360
	 *
	 * @param string $field Field key.
	 * @return string
	 */
	public static function get_post_raw_field( $field ) {
		check_ajax_referer( self::$nonce_action, self::$nonce_field );
		if ( ! isset( $_POST[ $field ] ) ) {
			return '';
		}
		$value = wp_kses( wp_unslash( $_POST[ $field ] ), array() );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Check whether honeypot field is filled.
	 *
	 * @since 0.14.322
	 *
	 * @param string $field Honeypot field name.
	 * @return bool
	 */
	public static function is_honeypot_triggered( $field = 'email' ) {
		$honeypot = self::get_post_text_field( $field );
		return ! empty( $honeypot );
	}

	/**
	 * Apply transient-based rate limiting with increment-on-pass semantics.
	 *
	 * @since 0.14.322
	 *
	 * @param string $transient_key Cache key.
	 * @param int    $max_requests  Maximum requests allowed per window.
	 * @param int    $window_seconds Window length in seconds.
	 * @return bool
	 */
	public static function allow_rate_limited_request( $transient_key, $max_requests, $window_seconds ) {
		$request_count = get_transient( $transient_key );

		if ( false === $request_count ) {
			set_transient( $transient_key, 1, $window_seconds );
			return true;
		}

		if ( $request_count >= $max_requests ) {
			return false;
		}

		set_transient( $transient_key, $request_count + 1, $window_seconds );
		return true;
	}

	/**
	 * Form submission limits (#466). value: array( max, window_seconds ).
	 *
	 * host:    one connecting address (REMOTE_ADDR alone, which a visitor cannot forge). Generous,
	 *          because a CDN edge or an office can share one address; it exists so one machine
	 *          cannot rotate a forged header or cookie to get unlimited fresh buckets.
	 *          For IPv6 it is the /64 prefix (one machine owns a whole /64, so rotating addresses
	 *          inside it must not mint fresh buckets); host48 adds the /48 at twice the limit.
	 *          IPv4 is unchanged and has no host48 bucket.
	 * visitor: one device cookie. address: the connecting plus claimed address pair.
	 * site:    the hard ceiling. Up to SITE_SOFT_PER_HOUR a lead behaves normally; above it the
	 *          lead is still saved but its email and CRM push are skipped; above the ceiling the
	 *          request is refused. email: lead emails, kept under the middleware's shared limit
	 *          of 60 per hour per site so chat lead emails keep their room. email_nv: the share of
	 *          those 30 that Not verified leads (the 48 hour grace) may use, so verified leads
	 *          always keep at least 20. unclear: leads kept as Not verified because Google gave an
	 *          unclear refusal (see SiteStaffr_Spam_Check::UNCLEAR). They never charge the site budget
	 *          above; this is their own hourly count. Up to UNCLEAR_SOFT_PER_HOUR they behave like any
	 *          Not verified lead; up to the 120 here they are saved without email or CRM push; above it
	 *          the request is refused.
	 * dedupe:  one lead per identical send in ten minutes (see form_claim()). beacon: how many
	 *          "the check could not load" reports one host may add per hour. check_fail: those
	 *          reports in the last 24 hours, for the Spam protection card; it stops counting at 500.
	 */
	const FORM_LIMITS = array(
		'host'    => array( 60, 600 ),
		'host48'  => array( 120, 600 ),
		'visitor' => array( 5, 600 ),
		'address' => array( 20, 600 ),
		'site'    => array( 600, 3600 ),
		'email'   => array( 30, 3600 ),
		'email_nv' => array( 10, 3600 ),
		'unclear'  => array( 120, 3600 ),
		'dedupe'   => array( 1, 600 ),
		'beacon'   => array( 3, 3600 ),
		'check_fail' => array( 500, 86400 ),
	);

	/** Unclear-refusal leads per hour handled like any Not verified lead. Above it they are saved quietly (no email, no CRM). */
	const UNCLEAR_SOFT_PER_HOUR = 30;

	/** Leads per hour a site handles in full. Above it a lead is kept without email or CRM push. */
	const SITE_SOFT_PER_HOUR = 60;

	/**
	 * The connection address and, separately, the address a proxy header claims.
	 *
	 * `remote` is REMOTE_ADDR, which the visitor cannot forge. `claimed` is the first valid
	 * address from CF-Connecting-IP, X-Forwarded-For or X-Real-IP, which anyone can set; it is
	 * '' when absent or the same as `remote`. Rate limits key on both together, never on the
	 * claim alone.
	 *
	 * @since 1.72.0
	 * @return array{remote:string,claimed:string}
	 */
	public static function client_ip_pair() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] )
			? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) )
			: '';
		$remote = false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';

		$claimed = '';
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ) as $header ) {
			if ( empty( $_SERVER[ $header ] ) || ! is_string( $_SERVER[ $header ] ) ) {
				continue;
			}
			$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
			$first = trim( $parts[0] );
			if ( false !== filter_var( $first, FILTER_VALIDATE_IP ) ) {
				$claimed = $first;
				break;
			}
		}

		if ( $claimed === $remote ) {
			$claimed = '';
		}

		return array(
			'remote'  => $remote,
			'claimed' => $claimed,
		);
	}

	/**
	 * The address a form lead stores as `visitor_ip`, which is what the Ban button bans. It is the
	 * connecting address, and only when that is really the visitor's: with no forwarded claim it is.
	 * With a claim that differs (a proxy or CDN in front, or a forged header) REMOTE_ADDR may be the
	 * edge and the claim may name anyone, so no address is stored and none is bannable; the lead can
	 * still be banned by its device ID. The claimed address itself is never stored.
	 *
	 * @param array $pair From client_ip_pair() ('claimed' is '' when absent or equal to remote).
	 * @return string An IP address, or '' for none.
	 */
	public static function form_lead_ip( $pair ) {
		$claimed = isset( $pair['claimed'] ) ? (string) $pair['claimed'] : '';
		$remote  = isset( $pair['remote'] ) ? (string) $pair['remote'] : '';
		return ( '' === $claimed && false !== filter_var( $remote, FILTER_VALIDATE_IP ) ) ? $remote : '';
	}

	/**
	 * The address to show: the claimed one when present (proxied sites), else the connection's.
	 * For the ban-list lookup of an incoming request only. It is never stored on a form lead
	 * (see form_lead_ip()) and never feeds the Ban button, because anyone can claim any address.
	 */
	public static function display_ip( $pair ) {
		$claimed = isset( $pair['claimed'] ) ? (string) $pair['claimed'] : '';
		return '' !== $claimed ? $claimed : ( isset( $pair['remote'] ) ? (string) $pair['remote'] : '' );
	}

	/** Transient key for a form rate bucket. HMAC with the site's auth salt, so no address is ever stored in clear. */
	public static function form_rate_key( $bucket, $value ) {
		return 'sitestaffr_frl_' . substr( hash_hmac( 'sha256', $bucket . '|' . $value, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Fixed-window counter for the form buckets, one options row per bucket holding "end:count"
	 * (#692). The row is written by ONE statement that either opens a window or adds one, so two
	 * requests at the same moment can never both read the same count: the old get_transient() then
	 * set_transient() pair could. The end is set when a window opens and a later write never moves
	 * it, so a steady trickle cannot keep a window open forever.
	 *
	 * Rows live in the options table on every site, not in an object cache: a cache flush (the Spam
	 * protection save used to do one) must not reset the limits. They are read with SQL, never
	 * get_option(), which answers from this request's cache.
	 *
	 * When there is no row, a transient holding array( n, end ) is read: that is what the fallback in
	 * form_bucket_hit() writes on a database that cannot run the statement.
	 *
	 * @return array{0:int,1:int} The count in the open window and its end (0, 0 when none is open).
	 */
	private static function form_bucket_state( $key ) {
		global $wpdb;
		$raw    = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $key ) );
		$stored = null === $raw ? null : maybe_unserialize( $raw );
		if ( is_string( $stored ) && 1 === preg_match( '/^(\d{1,12}):(\d{1,9})$/', $stored, $m ) ) {
			return (int) $m[1] > time() ? array( (int) $m[2], (int) $m[1] ) : array( 0, 0 );
		}

		$old = get_transient( $key );
		if ( is_array( $old ) && isset( $old['n'], $old['end'] ) && (int) $old['end'] > time() ) {
			return array( (int) $old['n'], (int) $old['end'] );
		}
		return array( 0, 0 );
	}

	/** Read-only: whether the bucket can take one more. Writes nothing. */
	public static function form_bucket_open( $bucket, $value ) {
		return self::form_bucket_count( $bucket, $value ) < self::FORM_LIMITS[ $bucket ][0];
	}

	/** Read-only: the count in the bucket's open window (0 when none is open). */
	public static function form_bucket_count( $bucket, $value ) {
		list( $count ) = self::form_bucket_state( self::form_rate_key( $bucket, $value ) );
		return $count;
	}

	/**
	 * Count one in the bucket, atomically. The answer is the count after this request's own write, so
	 * a caller that compares it with the limit refuses the request that lost a race.
	 *
	 * @return int The new count.
	 */
	public static function form_bucket_hit( $bucket, $value ) {
		global $wpdb;
		$key   = self::form_rate_key( $bucket, $value );
		$now   = time();
		$fresh = ( $now + self::FORM_LIMITS[ $bucket ][1] ) . ':1';

		// A row that is not "end:count" (never the case for a row this wrote) is replaced, not cast.
		$was_suppressed = $wpdb->suppress_errors( true );
		$written        = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = IF(option_value REGEXP '^[0-9]+:[0-9]+$', IF(CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) > %d, CONCAT(SUBSTRING_INDEX(option_value, ':', 1), ':', CAST(SUBSTRING_INDEX(option_value, ':', -1) AS UNSIGNED) + 1), %s), %s)",
				$key,
				$fresh,
				$now,
				$fresh,
				$fresh
			)
		);
		$wpdb->suppress_errors( $was_suppressed );

		if ( false === $written ) {
			// A database that cannot run the statement keeps the old best-effort counter: the limits
			// must not switch off.
			list( $count, $end ) = self::form_bucket_state( $key );
			if ( 0 === $end ) {
				$end = $now + self::FORM_LIMITS[ $bucket ][1];
			}
			set_transient( $key, array( 'n' => $count + 1, 'end' => $end ), max( 1, $end - $now ) );
			return $count + 1;
		}

		list( $count ) = self::form_bucket_state( $key );
		if ( $count <= 1 && ( 'site' === $bucket || 'host' === $bucket ) ) {
			self::form_buckets_sweep();
		}
		return max( 1, $count );
	}

	/** Forget a bucket (the duplicate-send claim of a lead that was not saved after all). */
	public static function form_bucket_clear( $bucket, $value ) {
		global $wpdb;
		$key = self::form_rate_key( $bucket, $value );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $key ) );
		delete_transient( $key );
	}

	/**
	 * Delete counter rows whose window ended. Nothing else removes them (they are not transients), and
	 * a host bucket makes one row per visitor address. Runs when a new site window opens: at most once
	 * an hour, and only on a lead that was accepted.
	 */
	public static function form_buckets_sweep() {
		global $wpdb;
		$like = $wpdb->esc_like( 'sitestaffr_frl_' ) . '%';
		for ( $i = 0; $i < 20; $i++ ) {
			$gone = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value REGEXP '^[0-9]+:[0-9]+$' AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < %d LIMIT 1000",
					$like,
					time()
				)
			);
			if ( ! $gone || $gone < 1000 ) {
				break;
			}
		}
	}

	/**
	 * Claim one send, so the same answers arriving twice (a double tap, a retry after a lost reply)
	 * make one lead. The key is an HMAC of the form, the answers and the connecting address; nothing
	 * of them is stored.
	 *
	 * @return bool False when the same send was already claimed in the last ten minutes.
	 */
	public static function form_claim( $fingerprint ) {
		global $wpdb;
		$key   = self::form_rate_key( 'dedupe', (string) $fingerprint );
		$now   = time();
		$fresh = ( $now + self::FORM_LIMITS['dedupe'][1] ) . ':1';

		// Decided by the write alone (0 rows changed = a live claim exists): a read after the write
		// would let two requests each see the other's and both lose, and the lead with them.
		$was_suppressed = $wpdb->suppress_errors( true );
		$written        = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = IF(option_value REGEXP '^[0-9]+:[0-9]+$' AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) > %d, option_value, %s)",
				$key,
				$fresh,
				$now,
				$fresh
			)
		);
		$wpdb->suppress_errors( $was_suppressed );

		if ( false === $written ) {
			list( $count ) = self::form_bucket_state( $key );
			if ( $count > 0 ) {
				return false;
			}
			set_transient( $key, array( 'n' => 1, 'end' => $now + self::FORM_LIMITS['dedupe'][1] ), self::FORM_LIMITS['dedupe'][1] );
			return true;
		}
		return (int) $written > 0;
	}

	/** Give a claim back: the lead was not saved (turned away, over budget, a failed insert), so a retry must go through. */
	public static function form_release( $fingerprint ) {
		self::form_bucket_clear( 'dedupe', (string) $fingerprint );
	}

	/**
	 * The /64 and /48 network prefixes of an IPv6 address, as hex strings, or null for IPv4 (and
	 * for an IPv4-mapped IPv6 address, which is an IPv4 visitor) and anything unreadable.
	 *
	 * @return array{64:string,48:string}|null
	 */
	public static function ipv6_prefixes( $ip ) {
		$packed = false !== strpos( (string) $ip, ':' ) ? @inet_pton( (string) $ip ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $packed || 16 !== strlen( $packed ) ) {
			return null;
		}
		if ( '00000000000000000000ffff' === bin2hex( substr( $packed, 0, 12 ) ) ) {
			return null;
		}
		return array(
			'64' => bin2hex( substr( $packed, 0, 8 ) ),
			'48' => bin2hex( substr( $packed, 0, 6 ) ),
		);
	}

	/**
	 * Whether this request may go on to the spam check: the per-host, site-ceiling, device and
	 * address buckets, in that order. Everything is READ first and nothing is written until the
	 * request has passed every check, so a refused request costs the site nothing (no counters,
	 * no transient rows). The site budget itself is not charged here but by charge_form_site(),
	 * after the spam check, so a refused bot never spends it.
	 *
	 * The device and address-pair buckets are best effort: both keys are client-influenced (the
	 * cookie and the forwarded header). The host bucket is what one machine cannot dodge. The
	 * claimed (leftmost forwarded) address is for display only and never feeds a ban.
	 *
	 * @since 1.72.0
	 * @param array  $pair       From client_ip_pair().
	 * @param string $visitor_id From get_visitor_id(); '' skips the device bucket.
	 * @return bool
	 */
	public static function allow_form_submission( $pair, $visitor_id ) {
		$remote  = isset( $pair['remote'] ) ? (string) $pair['remote'] : '';
		$claimed = isset( $pair['claimed'] ) ? (string) $pair['claimed'] : '';

		$checks = array();
		if ( '' !== $remote ) {
			// One machine owns a whole IPv6 /64 (and a network a /48), so rotating inside it must not
			// buy a fresh bucket each time. IPv4 is keyed on the address, as before.
			$prefixes = self::ipv6_prefixes( $remote );
			if ( null === $prefixes ) {
				$checks['host'] = $remote;
			} else {
				$checks['host']   = $prefixes['64'];
				$checks['host48'] = $prefixes['48'];
			}
		}
		$checks['site'] = 'all';
		if ( '' !== (string) $visitor_id ) {
			$checks['visitor'] = (string) $visitor_id;
		}
		$checks['address'] = $remote . '|' . $claimed;

		foreach ( $checks as $bucket => $value ) {
			if ( ! self::form_bucket_open( $bucket, $value ) ) {
				return false;
			}
		}

		// Every bucket is charged even when one turns out to be over: stopping halfway would let a
		// racing burst spend only its first bucket.
		$allowed = true;
		foreach ( $checks as $bucket => $value ) {
			if ( 'site' !== $bucket && self::form_bucket_hit( $bucket, $value ) > self::FORM_LIMITS[ $bucket ][0] ) {
				$allowed = false;
			}
		}

		return $allowed;
	}

	/**
	 * Charge one lead to the site budget, after the spam check passed.
	 *
	 * @return string 'ok' (full handling), 'throttled' (save it, skip email and CRM) or 'refused'
	 *                (above the hard ceiling; nothing is written).
	 */
	public static function charge_form_site() {
		if ( ! self::form_bucket_open( 'site', 'all' ) ) {
			return 'refused';
		}
		$count = self::form_bucket_hit( 'site', 'all' );
		if ( $count > self::FORM_LIMITS['site'][0] ) {
			return 'refused';
		}
		return $count > self::SITE_SOFT_PER_HOUR ? 'throttled' : 'ok';
	}

	/**
	 * Charge one lead kept because of an unclear refusal to its own bucket, which does not touch the
	 * site budget. The first UNCLEAR_SOFT_PER_HOUR an hour are handled like any Not verified lead;
	 * up to 120 an hour they are saved quietly (no email, no CRM push); above that nothing is written.
	 *
	 * @return string 'ok', 'quiet' (save it flagged throttled, skip email and CRM) or 'refused'.
	 */
	public static function charge_form_unclear() {
		if ( ! self::form_bucket_open( 'unclear', 'all' ) ) {
			return 'refused';
		}
		$count = self::form_bucket_hit( 'unclear', 'all' );
		if ( $count > self::FORM_LIMITS['unclear'][0] ) {
			return 'refused';
		}
		return $count > self::UNCLEAR_SOFT_PER_HOUR ? 'quiet' : 'ok';
	}

	/**
	 * Whether this lead may also send its email (30 per hour per site). Counts it when it may.
	 * A Not verified lead (kept during the 48 hour grace) also draws on its own allowance of 10
	 * per hour inside the 30, so verified leads always keep at least 20. A refusal writes nothing.
	 *
	 * @param bool $verified False for a Not verified lead.
	 */
	public static function allow_form_email( $verified = true ) {
		if ( ! self::form_bucket_open( 'email', 'all' ) || ( ! $verified && ! self::form_bucket_open( 'email_nv', 'all' ) ) ) {
			return false;
		}
		$allowed = self::form_bucket_hit( 'email', 'all' ) <= self::FORM_LIMITS['email'][0];
		if ( ! $verified && self::form_bucket_hit( 'email_nv', 'all' ) > self::FORM_LIMITS['email_nv'][0] ) {
			$allowed = false;
		}
		return $allowed;
	}

	/**
	 * The page a form was sent from, only when it is on this site; '' otherwise. The browser
	 * sends it, so it is checked before it is stored or linked from an email.
	 */
	public static function same_site_url( $url ) {
		$url = (string) $url;
		if ( '' === $url || strlen( $url ) > 2000 || preg_match( '/[\\\\\s\x00-\x1f\x7f]/', $url ) ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || empty( $parts['host'] ) || empty( $home['host'] ) ) {
			return '';
		}

		// No credentials, and no port other than this site's own.
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		$url_port  = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		$home_port = isset( $home['port'] ) ? (int) $home['port'] : 0;
		if ( $url_port !== $home_port ) {
			return '';
		}

		$strip = function ( $host ) {
			$host = strtolower( (string) $host );
			return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		};
		if ( $strip( $parts['host'] ) !== $strip( $home['host'] ) ) {
			return '';
		}

		return esc_url_raw( $url );
	}

	/**
	 * The page URL to store with a lead: on this site (same_site_url()), without the fragment, and
	 * with only the UTM campaign parameters of its query. Anything else in a query (a token, a
	 * session, a name or email a campaign appended) is the visitor's and does not belong in a lead
	 * or in the emails and links that carry it.
	 */
	public static function lead_page_url( $url ) {
		$url = self::same_site_url( $url );
		if ( '' === $url ) {
			return '';
		}

		$url = (string) strtok( $url, '#' );
		$q   = strpos( $url, '?' );
		if ( false === $q ) {
			return $url;
		}

		$base  = substr( $url, 0, $q );
		$query = array();
		parse_str( substr( $url, $q + 1 ), $query );
		$keep = array();
		foreach ( $query as $name => $value ) {
			if ( is_string( $value ) && 1 === preg_match( '/^utm_[a-z]{1,20}$/', (string) $name ) ) {
				$keep[ $name ] = $value;
			}
		}

		return $base . ( $keep ? '?' . http_build_query( $keep, '', '&' ) : '' );
	}

	/**
	 * Check whether an IP is currently banned.
	 *
	 * @since 0.14.322
	 *
	 * @param string $ip_address Visitor IP address.
	 * @return bool
	 */
	public static function is_banned_ip( $ip_address ) {
		return class_exists( 'SiteStaffr_Ban_Manager' ) && SiteStaffr_Ban_Manager::is_banned( 'ip', $ip_address );
	}

	/**
	 * The device ID the widget keeps in the sitestaffr_vid cookie, or '' when absent or malformed.
	 *
	 * Only a 32-character lowercase hex value passes, so nothing else ever reaches a ban lookup
	 * or a database column.
	 *
	 * @since 1.70.0
	 * @return string
	 */
	public static function get_visitor_id() {
		if ( empty( $_COOKIE['sitestaffr_vid'] ) || ! is_string( $_COOKIE['sitestaffr_vid'] ) ) {
			return '';
		}
		$visitor_id = sanitize_text_field( wp_unslash( $_COOKIE['sitestaffr_vid'] ) );
		return 1 === preg_match( '/^[a-f0-9]{32}$/', $visitor_id ) ? $visitor_id : '';
	}

	/**
	 * Check whether a device ID is banned: locked for abuse (see lock_device_for_abuse()), or on
	 * the owner's ban list.
	 *
	 * @since 1.70.0
	 *
	 * @param string $visitor_id Device ID from get_visitor_id().
	 * @return bool
	 */
	public static function is_banned_visitor( $visitor_id ) {
		if ( '' === $visitor_id ) {
			return false;
		}
		if ( false !== get_transient( 'sitestaffr_vlock_' . $visitor_id ) ) {
			return true;
		}
		return class_exists( 'SiteStaffr_Ban_Manager' ) && SiteStaffr_Ban_Manager::is_banned( 'visitor', $visitor_id );
	}

	/**
	 * Lock the current device out for 24 hours because the AI ended its chat for abuse.
	 *
	 * ⚠️ A transient, never an entry in the ban list. The conversation save is a public endpoint
	 * and takes ended_by from the browser, so anyone can claim "abuse" with any cookie. Written
	 * into the shared `sitestaffr_banned_users` option that would let a visitor grow an option read
	 * on every chat request and race the owner editing it. A transient expires by itself, is not
	 * loaded with the site, and the owner's list is only ever written by the owner.
	 *
	 * Device only, never the IP: mobile carriers share one address across thousands of people.
	 * No IP is stored at all. Without a valid sitestaffr_vid cookie there is nothing to lock.
	 *
	 * @since 1.70.0
	 *
	 * @param int $call_id Conversation the abuse was in, when it is saved yet.
	 * @return bool True when a lock was set.
	 */
	public static function lock_device_for_abuse( $call_id = 0 ) {
		$visitor_id = self::get_visitor_id();
		if ( '' === $visitor_id ) {
			return false;
		}

		return set_transient( 'sitestaffr_vlock_' . $visitor_id, array( 'call_id' => (int) $call_id ), DAY_IN_SECONDS );
	}

	/**
	 * Send a standardized JSON error response.
	 *
	 * @since 0.14.322
	 *
	 * @param array    $response    Error payload.
	 * @param int|null $status_code Optional HTTP status code.
	 * @return void
	 */
	public static function send_json_error( $response, $status_code = null ) {
		if ( null === $status_code ) {
			wp_send_json_error( $response );
			return;
		}

		wp_send_json_error( $response, $status_code );
	}
}
