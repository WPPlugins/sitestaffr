<?php
/**
 * Billing State Cache Manager: WordPress-side billing cache synced from the middleware.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table names are internally derived from $wpdb->prefix and values are placeholder-prepared.
class SiteStaffr_Billing_State {

	const CACHE_OPTION = 'sitestaffr_billing_cache';

	/**
	 * Default cache TTL in seconds.
	 */
	const DEFAULT_TTL = 300;

	/**
	 * Unix time of the first failed middleware refresh since the last good one; absent while the
	 * service answers. Read by the header status.
	 */
	const UNREACHABLE_OPTION = 'sitestaffr_billing_unreachable_since';

	/** Set the first time this site is seen on a paid plan; never cleared (#532). */
	const HAD_PAID_PLAN_OPTION = 'sitestaffr_had_paid_plan';

	/**
	 * When the newest account-state pull whose reply was applied started, in microseconds, as 20
	 * zero-padded digits so the database compares it as text (#540).
	 */
	const PULL_APPLIED_OPTION = 'sitestaffr_billing_pull_applied';

	/** What a Free site was before, as the middleware reports it (#540). */
	const FREE_FROM = array( 'trial_expired', 'trial_active', 'canceled' );

	/** The voice minutes email's sent flag: '1' once sent this depletion, '' again when minutes return. */
	const DEPLETION_EMAIL_SENT_OPTION = 'sitestaffr_minutes_exhausted_email_sent';

	/** Unix time of the voice minutes email's last failed send, so a failure retries hourly. */
	const DEPLETION_EMAIL_TRIED_OPTION = 'sitestaffr_minutes_exhausted_email_tried';

	public static function is_cutover_enabled() {
		return defined( 'SITESTAFFR_BILLING_CUTOVER' ) && SITESTAFFR_BILLING_CUTOVER;
	}

	public static function get_cache() {
		$cache = get_option( self::CACHE_OPTION, array() );
		return is_array( $cache ) ? $cache : array();
	}

	/**
	 * Is this a comped account the middleware never meters?
	 *
	 * `checkEntitlement()` short-circuits on `exempt_from_usage_limits` and returns
	 * `allowed: true` before it reads a balance, before it refills and before any
	 * subscription check. The seconds counter on the record is therefore inert for these
	 * sites: it can run down to nothing and voice keeps answering. Anything that warns about
	 * the balance, offers to sell minutes, or promises a reset is describing a mechanism that
	 * does not apply here.
	 *
	 * ⚠️ Strict `true` only, and the asymmetry is deliberate — the same rule
	 * `SiteStaffr_Agent_Health_Alerts` applies to this flag. Reading loosely could silence a REAL
	 * low-balance warning for a paying customer, who then loses voice with no notice. A missed
	 * suppression costs an internal account one wrong banner.
	 *
	 * @param array|null $cache Billing cache to read; null reads the stored one.
	 * @return bool True only when the flag is boolean true.
	 */
	public static function is_exempt( $cache = null ) {
		if ( null === $cache ) {
			$cache = self::get_cache();
		}
		if ( ! is_array( $cache ) ) {
			return false;
		}
		return isset( $cache['exempt_from_usage_limits'] ) && true === $cache['exempt_from_usage_limits'];
	}

	/**
	 * Is a past-due site still inside its payment grace, so the agent keeps answering (#387)?
	 *
	 * Only the service can tell: the plan's grace and its counters live there, and it sends
	 * `in_grace`. Strict `true` only, as for `is_exempt()`. A missing flag (an older middleware)
	 * keeps the old reading, past due is paused.
	 *
	 * @param array|null $cache Billing cache to read; null reads the stored one.
	 * @return bool
	 */
	public static function in_grace( $cache = null ) {
		if ( null === $cache ) {
			$cache = self::get_cache();
		}
		return is_array( $cache )
			&& isset( $cache['subscription_status'] ) && 'past_due' === $cache['subscription_status']
			&& isset( $cache['in_grace'] ) && true === $cache['in_grace'];
	}

	/**
	 * Is a past-due site out of grace answering by Free text (#714)?
	 *
	 * Once the grace is used, the service serves its text as a canceled site's (middleware #491):
	 * the Free plan when it is on, nothing when it is off. Voice stays off. Only the service knows the
	 * Free switch, so it sends `past_due_text_free`; strict `true` only, and a missing flag (an older
	 * middleware) keeps the paused reading. Add-on minutes serve every channel instead.
	 *
	 * @param array|null $cache Billing cache to read; null reads the stored one.
	 * @return bool
	 */
	public static function past_due_on_free_text( $cache = null ) {
		if ( null === $cache ) {
			$cache = self::get_cache();
		}
		return is_array( $cache )
			&& ! self::is_exempt( $cache )
			&& isset( $cache['subscription_status'] ) && 'past_due' === $cache['subscription_status']
			&& ! self::in_grace( $cache )
			&& ! ( isset( $cache['addon_seconds_remaining'] ) && (int) $cache['addon_seconds_remaining'] > 0 )
			&& isset( $cache['past_due_text_free'] ) && true === $cache['past_due_text_free'];
	}

	/**
	 * Is a past-due site still answering visitors in some form (#714)? Inside its grace, on its
	 * purchased add-on minutes, or by Free text. Its card still fails, so it is not "fine" either:
	 * the in-between state the header and the health alerts give no "paused" for.
	 *
	 * @param array|null $cache Billing cache to read; null reads the stored one.
	 * @return bool
	 */
	public static function past_due_answering( $cache = null ) {
		if ( null === $cache ) {
			$cache = self::get_cache();
		}
		if ( ! is_array( $cache ) || self::is_exempt( $cache ) || ! isset( $cache['subscription_status'] ) || 'past_due' !== $cache['subscription_status'] ) {
			return false;
		}
		return self::in_grace( $cache )
			|| ( isset( $cache['addon_seconds_remaining'] ) && (int) $cache['addon_seconds_remaining'] > 0 )
			|| self::past_due_on_free_text( $cache );
	}

	/**
	 * Should the widget drop to text-only because voice minutes are spent?
	 *
	 * Not for an exempt site: the middleware never meters it, so its seconds counter can read
	 * zero while voice still works.
	 *
	 * @param array|null $balance Result of get_minutes_balance(); null reads it.
	 * @param array|null $cache   Billing cache; null reads the stored one.
	 * @return bool True only when the balance is zero and the site is not exempt.
	 */
	public static function voice_exhausted( $balance = null, $cache = null ) {
		if ( null === $balance ) {
			$balance = self::get_minutes_balance();
		}
		if ( ! is_array( $balance ) || 0 !== (int) $balance['total'] ) {
			return false;
		}
		return ! self::is_exempt( $cache );
	}

	/**
	 * Option holding the Unix time until which this Free site's business profile allowance is
	 * used up. Written by the description generation path when the middleware refuses with
	 * `free_profile_limit`; read by the unattended identity job so it stops spending refusals.
	 */
	const FREE_PROFILE_LIMIT_OPTION = 'sitestaffr_free_profile_limit_until';

	/**
	 * Is this site on the Free plan, as the middleware last reported it?
	 *
	 * The middleware derives Free and enforces every limit; this only decides
	 * what the plugin shows. Exempt sites are never Free.
	 */
	public static function is_free_plan( $cache = null ) {
		if ( null === $cache ) {
			$cache = self::get_cache();
		}
		if ( ! is_array( $cache ) || self::is_exempt( $cache ) ) {
			return false;
		}
		return isset( $cache['subscription_status'] ) && 'free' === $cache['subscription_status'];
	}

	/**
	 * The Free plan's monthly counts from the cache; null when the cache holds none.
	 */
	public static function free_usage( $cache = null ) {
		if ( null === $cache ) {
			$cache = self::get_cache();
		}
		if ( ! is_array( $cache ) || ! isset( $cache['free_conversations_limit'] ) ) {
			return null;
		}
		$resets_at = isset( $cache['free_period_resets_at'] ) ? (string) $cache['free_period_resets_at'] : '';
		$resets_ts = '' !== $resets_at ? strtotime( $resets_at ) : false;
		return array(
			'used'            => isset( $cache['free_conversations_used'] ) ? max( 0, (int) $cache['free_conversations_used'] ) : 0,
			'limit'           => max( 0, (int) $cache['free_conversations_limit'] ),
			'denied'          => isset( $cache['free_conversations_denied'] ) ? max( 0, (int) $cache['free_conversations_denied'] ) : 0,
			'previous_denied' => isset( $cache['free_previous_month_denied'] ) ? max( 0, (int) $cache['free_previous_month_denied'] ) : 0,
			'resets_at'       => $resets_at,
			'resets_ts'       => false !== $resets_ts ? (int) $resets_ts : null,
		);
	}

	/**
	 * Remember that the middleware refused a business profile run because this Free site used
	 * its monthly allowance. Lasts until the Free month resets, or a day when the reset is unknown.
	 */
	public static function record_free_profile_limit() {
		$usage = self::free_usage();
		$until = ( null !== $usage && null !== $usage['resets_ts'] && $usage['resets_ts'] > time() ) ? $usage['resets_ts'] : time() + 86400;
		// Same bound as dismiss_until(): a bad reset date cannot park the limit for months.
		$until = min( (int) $until, time() + 32 * 86400 );
		update_option( self::FREE_PROFILE_LIMIT_OPTION, $until, false );
	}

	public static function free_profile_limit_reached() {
		if ( ! self::is_free_plan() ) {
			return false;
		}
		return (int) get_option( self::FREE_PROFILE_LIMIT_OPTION, 0 ) > time();
	}

	/**
	 * What the subscription really charges per term, from a middleware payload: plan_amount_cents (unit amount x quantity) and billing_interval. Null means not known
	 * (a trial, an older middleware, a record not re-mirrored yet), and the page then shows the
	 * list price. Anything malformed is null too: a guessed number would be shown as their price.
	 *
	 * @param array $payload Middleware payload.
	 * @return array{plan_amount_cents:int|null,billing_interval:string|null}
	 */
	public static function subscription_amount_fields( $payload ) {
		$amount   = isset( $payload['plan_amount_cents'] ) ? $payload['plan_amount_cents'] : null;
		$interval = isset( $payload['billing_interval'] ) ? $payload['billing_interval'] : null;
		return array(
			'plan_amount_cents' => ( is_int( $amount ) && $amount >= 0 ) ? $amount : null,
			'billing_interval'  => in_array( $interval, array( 'month', 'year' ), true ) ? $interval : null,
		);
	}

	/**
	 * The month the voice minutes refill on, from a middleware payload (#601): entitlement_period_start
	 * and entitlement_period_end, midnight UTC on the plan's anchor day. On a yearly plan this is the
	 * span "left" counts down over, while the billing period is the whole year. Both or neither, as the
	 * middleware sends them; null when absent, unreadable, or not about a month long.
	 *
	 * @param array $payload Middleware payload, or the cache it was written to.
	 * @return array{entitlement_period_start:string|null,entitlement_period_end:string|null}
	 */
	public static function entitlement_fields( $payload ) {
		$read  = static function ( $key ) use ( $payload ) {
			return ( is_array( $payload ) && isset( $payload[ $key ] ) && is_string( $payload[ $key ] ) ) ? strtotime( $payload[ $key ] ) : false;
		};
		$start = $read( 'entitlement_period_start' );
		$end   = $read( 'entitlement_period_end' );
		$ok    = false !== $start && false !== $end && $end - $start >= 27 * DAY_IN_SECONDS && $end - $start <= 32 * DAY_IN_SECONDS;
		return array(
			'entitlement_period_start' => $ok ? gmdate( 'Y-m-d\TH:i:s\Z', $start ) : null,
			'entitlement_period_end'   => $ok ? gmdate( 'Y-m-d\TH:i:s\Z', $end ) : null,
		);
	}

	/**
	 * What choosing a plan now takes off the first bill (#665, middleware #453): the trial's whole
	 * days left, with the New York day the middleware counted them on. Both cache writers merge this.
	 * Null when the payload has no credit, or an older middleware did not send the field; the plan
	 * bar then says nothing about the first bill. The amounts are not kept: nothing here shows them.
	 *
	 * @param array $payload Middleware payload.
	 * @return array{trial_first_bill:array{computed_on:string,days_left:int}|null}
	 */
	public static function trial_first_bill_fields( $payload ) {
		$bill = ( is_array( $payload ) && isset( $payload['trial_first_bill'] ) && is_array( $payload['trial_first_bill'] ) ) ? $payload['trial_first_bill'] : null;
		$ok   = null !== $bill
			&& isset( $bill['computed_on'], $bill['days_left'] )
			&& is_string( $bill['computed_on'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}\z/', $bill['computed_on'] )
			&& is_int( $bill['days_left'] ) && $bill['days_left'] >= 1 && $bill['days_left'] <= 30;
		return array(
			'trial_first_bill' => $ok ? array( 'computed_on' => $bill['computed_on'], 'days_left' => $bill['days_left'] ) : null,
		);
	}

	/**
	 * The trial days left that choosing a plan today takes off the first bill, or 0 to say nothing.
	 * The middleware counts them in New York days (middleware #459), so a copy counted on another
	 * New York day is stale (#665). Comparing with the UTC day hid the line every evening (#674).
	 * Not wp_date(): a calendar or digit filter on it would turn the day into one that never matches.
	 *
	 * @param array|mixed $cache  The billing cache.
	 * @param int         $now_ts Now.
	 * @return int
	 */
	public static function trial_credit_days( $cache, $now_ts ) {
		$bill = ( is_array( $cache ) && isset( $cache['trial_first_bill'] ) && is_array( $cache['trial_first_bill'] ) ) ? $cache['trial_first_bill'] : null;
		if ( null === $bill || ! isset( $bill['computed_on'], $bill['days_left'] ) || ( new DateTimeImmutable( '@' . (int) $now_ts ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'Y-m-d' ) !== $bill['computed_on'] ) {
			return 0;
		}
		return max( 0, (int) $bill['days_left'] );
	}

	/**
	 * The Free plan fields of a middleware payload, sanitized. Both cache writers merge this,
	 * because the cache is a whitelist and drops anything not listed.
	 *
	 * @param array $payload Middleware payload.
	 * @return array Only the fields that are present and valid.
	 */
	public static function free_fields_from_payload( $payload ) {
		$out = array();
		if ( ! is_array( $payload ) ) {
			return $out;
		}
		foreach ( array( 'free_conversations_used', 'free_conversations_limit', 'free_conversations_denied', 'free_previous_month_denied' ) as $key ) {
			if ( isset( $payload[ $key ] ) && is_numeric( $payload[ $key ] ) ) {
				$out[ $key ] = max( 0, (int) $payload[ $key ] );
			}
		}
		if ( isset( $payload['free_period_resets_at'] ) && is_string( $payload['free_period_resets_at'] ) && false !== strtotime( $payload['free_period_resets_at'] ) ) {
			$out['free_period_resets_at'] = sanitize_text_field( $payload['free_period_resets_at'] );
		}
		// A trial that ran out, or a subscription that ended. Only the middleware knows which.
		if ( isset( $payload['free_from'] ) && in_array( $payload['free_from'], self::FREE_FROM, true ) ) {
			$out['free_from'] = $payload['free_from'];
		}
		return $out;
	}

	/**
	 * Has the customer lost the subscription that text chat and the widget hang off?
	 * It does NOT answer "are the voice minutes spent?" — that is voice_exhausted(). The two are
	 * independent gates: `checkEntitlement()` applies the seconds pool to the voice channel only
	 * and keeps text entitled on a zero balance (`non_voice_channel`).
	 *
	 * Mirrors `checkEntitlement()` for the text channel, as far as the cache can tell.
	 *
	 * @return bool True if plan is inactive (trial expired, canceled with no add-on minutes, unpaid, past due beyond grace and not on Free text).
	 */
	public static function is_subscription_inactive() {
		$cache = self::get_cache();

		// checkEntitlement() skips every subscription check for an exempt site.
		if ( self::is_exempt( $cache ) ) {
			return false;
		}

		$status = isset( $cache['subscription_status'] ) ? $cache['subscription_status'] : '';

		// A failed payment keeps the agent answering while the service's grace lasts (#387).
		if ( self::in_grace( $cache ) ) {
			return false;
		}

		// A canceled plan, or a past-due one out of grace, that still holds purchased add-on minutes
		// is entitled on every channel ("addon_minutes" in checkEntitlement()). Without any, it is inactive.
		if ( in_array( $status, array( 'canceled', 'past_due' ), true ) && isset( $cache['addon_seconds_remaining'] ) && (int) $cache['addon_seconds_remaining'] > 0 ) {
			return false;
		}

		if ( self::past_due_on_free_text( $cache ) ) {
			return false;
		}

		$inactive_statuses = array( 'trial_expired', 'canceled', 'unpaid', 'past_due' );
		if ( in_array( $status, $inactive_statuses, true ) ) {
			return true;
		}

		if ( 'trial_active' === $status && ! empty( $cache['trial_expires_at'] ) ) {
			$expires = strtotime( $cache['trial_expires_at'] );
			if ( false !== $expires && time() > $expires ) {
				return true;
			}
		}

		return false;
	}

	/** Set for a minute after a past-due site re-read its state following voice use (#714). */
	const GRACE_REFRESH_TRANSIENT = 'sitestaffr_grace_refresh';

	/**
	 * Re-read a past-due site's state after a voice call or a voice refusal (#714).
	 *
	 * The service never pushes after a call, so a call that spent the last grace left `in_grace`
	 * true, and the widget offering voice the service refuses, until the cache aged out. At most once
	 * a minute: the callers run on visitors' requests.
	 *
	 * @return bool True when it asked the service.
	 */
	public static function refresh_after_grace_use() {
		$cache = self::get_cache();
		if ( ! isset( $cache['subscription_status'] ) || 'past_due' !== $cache['subscription_status'] ) {
			return false;
		}
		if ( false !== get_transient( self::GRACE_REFRESH_TRANSIENT ) ) {
			return false;
		}
		set_transient( self::GRACE_REFRESH_TRANSIENT, 1, MINUTE_IN_SECONDS );
		self::maybe_refresh_cache( true );
		return true;
	}

	/**
	 * Refresh cache from middleware if stale (or forced).
	 *
	 * @param bool $force Force refresh regardless of age.
	 * @return bool True when cache is fresh after call.
	 */
	public static function maybe_refresh_cache( $force = false ) {
		// A forced refresh runs even when cutover is disabled (admin display parity).
		if ( ! self::is_cutover_enabled() && ! $force ) {
			return false;
		}

		$cache = self::get_cache();
		$ttl   = isset( $cache['cache_ttl'] ) ? absint( $cache['cache_ttl'] ) : self::DEFAULT_TTL;
		if ( $ttl <= 0 ) {
			$ttl = self::DEFAULT_TTL;
		}

		$last_synced = isset( $cache['last_synced_at'] ) ? strtotime( $cache['last_synced_at'] ) : 0;
		$is_stale    = ( time() - $last_synced ) > $ttl;

		if ( ! $force && ! $is_stale ) {
			return true;
		}

		$account_id      = get_option( 'sitestaffr_account_id', '' );
		$installation_id = get_option( 'sitestaffr_installation_id', '' );
		$site_url        = sitestaffr_canonical_site_url();
		$api_secret      = self::get_api_secret();
		$started         = sprintf( '%020d', (int) floor( microtime( true ) * 1000000 ) );

		if ( empty( $api_secret ) || ( empty( $account_id ) && empty( $installation_id ) ) ) {
			// Not connected: nothing can reach SiteStaffr, which is what the Dashboard says too.
			self::record_reachable( false );
			return false;
		}

		$payload = array(
			'account_id'      => sanitize_text_field( $account_id ),
			'installation_id' => sanitize_text_field( $installation_id ),
			'site_url'        => esc_url_raw( $site_url ),
		);
		// The server sends the trial emails itself when the site misses their window, and only we
		// know whether the owner switched them off (#833).
		if ( class_exists( 'SiteStaffr_Email_Recipients' ) && method_exists( 'SiteStaffr_Email_Recipients', 'trial_emails_report' ) ) {
			$payload['trial_emails'] = SiteStaffr_Email_Recipients::trial_emails_report();
		}
		// One word, never an address, so support can see lead emails that reach nobody (#837).
		if ( class_exists( 'SiteStaffr_Email_Recipients' ) && method_exists( 'SiteStaffr_Email_Recipients', 'lead_emails_report' ) ) {
			$payload['lead_emails'] = SiteStaffr_Email_Recipients::lead_emails_report();
		}
		$payload_json  = wp_json_encode( $payload );
		$timestamp     = (string) time();
		$payload_to_sign = $timestamp . '.' . $payload_json;
		$signature_raw = hash_hmac( 'sha256', $payload_to_sign, $api_secret, true );
		$signature_b64 = base64_encode( $signature_raw );

		$response = wp_remote_post(
			rtrim( SITESTAFFR_MIDDLEWARE_URL, '/' ) . '/api/billing/account-state',
			array(
				'timeout' => 8,
				'headers' => array(
					'Content-Type'          => 'application/json',
					'X-SiteStaffr-Signature' => $signature_b64,
					'X-SiteStaffr-Timestamp' => $timestamp,
				),
				'body'    => $payload_json,
			)
		);

		if ( is_wp_error( $response ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Billing Cache: middleware refresh failed - ' . $response->get_error_message() );
			self::record_reachable( false );
			return false;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Billing Cache: middleware refresh non-200 - ' . $code );
			self::record_reachable( false );
			return false;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Billing Cache: middleware refresh invalid response' );
			self::record_reachable( false );
			return false;
		}

		$payload = $data;
		if ( isset( $data['success'] ) ) {
			if ( empty( $data['success'] ) ) {
				SiteStaffr_Logger::legacy( 'SiteStaffr Billing Cache: middleware refresh unsuccessful response' );
				self::record_reachable( false );
				return false;
			}
			if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
				$payload = $data['data'];
			}
		}

		self::record_reachable( true );
		// A pull that started earlier but answered later carries an older balance. Applied, it
		// read "minutes available" after a newer pull had sent the voice minutes email, cleared
		// that email's flag, and the next refresh sent it again (#540).
		if ( ! self::claim_pull_order( $started ) ) {
			return true;
		}
		self::update_cache_from_payload( $payload, 'middleware_pull' );
		// A newer pull that claimed between this one's claim and its write has already acted on its
		// fresher balance; this one's must not clear the email's flag behind it (#540 review).
		if ( self::option_in_db( self::PULL_APPLIED_OPTION ) !== $started ) {
			return true;
		}
		self::maybe_send_depletion_email();

		/**
		 * Fires after the billing cache is successfully refreshed from the middleware.
		 *
		 * Agent-health alerts piggyback this rather than adding a cron.
		 */
		do_action( 'sitestaffr_billing_cache_refreshed' );

		return true;
	}

	/**
	 * Record $started as the newest applied pull, atomically: false when a pull that started later,
	 * within the last minute, has already been applied. A pull waits 8 seconds at most, so only a
	 * mark more than a minute ahead is not a pull at all but a clock that moved back; it is replaced,
	 * or no reply would be applied until the clock caught up.
	 *
	 * The row is created only when absent, and any changed row wins: on an options table that has
	 * lost its unique key, creating it on every pull would add a row each time, and requiring
	 * exactly one changed row would then refuse every reply for good (#540 review).
	 */
	private static function claim_pull_order( $started ) {
		global $wpdb;
		$changed = self::move_pull_mark( $started );
		if ( 0 === $changed && null === $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::PULL_APPLIED_OPTION ) ) ) {
			self::create_option_row( self::PULL_APPLIED_OPTION );
			$changed = self::move_pull_mark( $started );
		}
		return $changed >= 1;
	}

	/** The pull-order compare-and-set: rows changed. */
	private static function move_pull_mark( $started ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic compare-and-set; the options API has none. Never read through the option cache.
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND ( option_value < %s OR option_value > %s )",
				$started,
				self::PULL_APPLIED_OPTION,
				$started,
				sprintf( '%020d', (int) $started + 60000000 )
			)
		);
	}

	/**
	 * Create an option's row as '' unless it exists, for a compare-and-set to find.
	 *
	 * ⚠️ Not add_option(): when this request's cache says the option is missing it skips its check,
	 * and its INSERT ... ON DUPLICATE KEY UPDATE resets a row another request just claimed, so both
	 * would send (#537). INSERT IGNORE never overwrites.
	 */
	public static function create_option_row( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- creates the row only if absent; the options API cannot.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '', 'no')",
				$name
			)
		);
	}

	/**
	 * Move an option's value from $from to $to, atomically: true only for the one request that
	 * changed it. For once-only owner emails (#533): the claim is taken before the send and given
	 * back (the reverse call) if the send fails. See claim_depletion_email() for why not get then
	 * update. '' as $from creates the row first.
	 */
	public static function claim_option_value( $name, $from, $to ) {
		global $wpdb;
		if ( '' === (string) $from ) {
			self::create_option_row( $name );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic compare-and-set; the options API has none. The cache is cleared below.
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				(string) $to,
				(string) $name,
				(string) $from
			)
		);
		wp_cache_delete( $name, 'options' );
		return 1 === (int) $changed;
	}

	/**
	 * Remember whether the last refresh reached the middleware, for the header status on every
	 * page. A site with no credentials counts as not reached, as on the Dashboard's
	 * Attendance card, so a failure recorded before a disconnect can never outlive it unnoticed:
	 * only a successful refresh clears it.
	 */
	private static function record_reachable( $ok ) {
		$option = self::UNREACHABLE_OPTION;
		if ( $ok ) {
			if ( false !== get_option( $option, false ) ) {
				delete_option( $option );
			}
		} elseif ( false === get_option( $option, false ) ) {
			update_option( $option, time(), false );
		}
	}

	public static function update_cache_from_payload( $payload, $source = 'middleware_push' ) {
		if ( isset( $payload['data'] ) && is_array( $payload['data'] ) ) {
			$payload = $payload['data'];
		}

		self::maybe_sync_billing_identifiers( $payload );

		$has_included_seconds = isset( $payload['included_seconds_remaining'] );
		$has_addon_seconds    = isset( $payload['addon_seconds_remaining'] );
		$seconds_authoritative = $has_included_seconds || $has_addon_seconds;

		$included_seconds = $has_included_seconds ? (int) $payload['included_seconds_remaining'] : 0;
		$addon_seconds    = $has_addon_seconds ? (int) $payload['addon_seconds_remaining'] : 0;
		$included_minutes = isset( $payload['included_minutes_remaining'] ) ? (int) $payload['included_minutes_remaining'] : (int) floor( $included_seconds / 60 );
		$addon_minutes    = isset( $payload['addon_minutes_remaining'] ) ? (int) $payload['addon_minutes_remaining'] : (int) floor( $addon_seconds / 60 );

		// When second-level values are available from middleware, derive minute display
		// from seconds so UI does not overstate remaining balance near exhaustion.
		if ( $seconds_authoritative ) {
			$included_minutes = (int) floor( max( 0, $included_seconds ) / 60 );
			$addon_minutes    = (int) floor( max( 0, $addon_seconds ) / 60 );
		}

		$cache = array(
			'subscription_status'             => isset( $payload['subscription_status'] ) ? sanitize_text_field( $payload['subscription_status'] ) : 'trial_active',
			'plan_name'                       => isset( $payload['plan_name'] ) ? sanitize_text_field( $payload['plan_name'] ) : 'trial',
			'included_seconds_remaining'      => $included_seconds,
			'addon_seconds_remaining'         => $addon_seconds,
			'included_minutes_remaining'      => $included_minutes,
			'addon_minutes_remaining'         => $addon_minutes,
			'seconds_authoritative'           => $seconds_authoritative ? 1 : 0,
			'subscription_current_period_start' => isset( $payload['subscription_current_period_start'] ) ? sanitize_text_field( $payload['subscription_current_period_start'] ) : null,
			'subscription_current_period_end' => isset( $payload['subscription_current_period_end'] ) ? sanitize_text_field( $payload['subscription_current_period_end'] ) : null,
			'trial_started_at'                => isset( $payload['trial_started_at'] ) ? sanitize_text_field( $payload['trial_started_at'] ) : null,
			'trial_expires_at'                => isset( $payload['trial_expires_at'] ) ? sanitize_text_field( $payload['trial_expires_at'] ) : null,
			'scheduled_downgrade_plan'        => isset( $payload['scheduled_downgrade_plan'] ) ? sanitize_key( $payload['scheduled_downgrade_plan'] ) : null,
			// Canceled but running to the period end (#551). Strict true: a missing field reads as not canceling.
			'cancel_at_period_end'            => isset( $payload['cancel_at_period_end'] ) && true === $payload['cancel_at_period_end'],
			// Whether the server will move an ended trial to Free. Null when an older middleware did not say, and the heads-up then keeps its old wording.
			'trial_ends_to_free'              => isset( $payload['trial_ends_to_free'] ) && is_bool( $payload['trial_ends_to_free'] ) ? $payload['trial_ends_to_free'] : null,
			// This cache is an explicit whitelist, so a field the middleware sends is DROPPED
			// unless it is listed here. Without this flag the agent-health check reports a false
			// outage for exempt sites. Strict `true` matches the middleware contract: a missing or
			// non-boolean value means NOT exempt, because failing open would silence real alerts.
			'exempt_from_usage_limits'        => ( isset( $payload['exempt_from_usage_limits'] ) && true === $payload['exempt_from_usage_limits'] ),
			// Past due but still answering (#387). Strict true, as for the exemption.
			'in_grace'                        => isset( $payload['in_grace'] ) && true === $payload['in_grace'],
			// Out of grace, text falls back to Free (#714). Strict true: missing keeps the contact form.
			'past_due_text_free'              => isset( $payload['past_due_text_free'] ) && true === $payload['past_due_text_free'],
			'last_synced_at'                 => gmdate( 'c' ),
			'cache_ttl'                       => self::DEFAULT_TTL,
			'source'                          => sanitize_text_field( $source ),
		);

		$cache = array_merge( $cache, self::subscription_amount_fields( $payload ), self::entitlement_fields( $payload ), self::free_fields_from_payload( $payload ), self::trial_first_bill_fields( $payload ) );

		update_option( self::CACHE_OPTION, $cache, false );
		self::maybe_record_cycle_snapshot( $cache );

		if ( self::is_paid_state( $cache['subscription_status'], $cache['plan_name'] ) && ! get_option( self::HAD_PAID_PLAN_OPTION ) ) {
			update_option( self::HAD_PAID_PLAN_OPTION, 1, false );
		}
	}

	/** A status or plan only a site that subscribed can have. */
	private static function is_paid_state( $status, $plan ) {
		return in_array( (string) $status, array( 'active', 'past_due', 'unpaid', 'canceled' ), true )
			|| in_array( sanitize_key( (string) $plan ), array( 'starter', 'business', 'pro' ), true );
	}

	/**
	 * Has this site been seen on a paid plan (any refresh since this option was added)?
	 *
	 * ⚠️ The billing cache cannot say. On Free the middleware reports status and plan as "free"
	 * either way, a deleted subscription clears the period end, and the middleware's record heal
	 * writes fresh trial dates on a record that lost them at checkout. So a former subscriber
	 * can look exactly like a trial that just ended (#532 security review).
	 */
	public static function had_paid_plan() {
		return (bool) get_option( self::HAD_PAID_PLAN_OPTION );
	}

	/**
	 * Balance array compatible with legacy Usage Manager output; null when unavailable.
	 */
	public static function get_minutes_balance() {
		if ( ! self::is_cutover_enabled() ) {
			return null;
		}

		self::maybe_refresh_cache( false );
		$cache = self::get_cache();
		if ( empty( $cache ) ) {
			return null;
		}

		$seconds_authoritative = ! empty( $cache['seconds_authoritative'] );
		if ( $seconds_authoritative ) {
			$included = isset( $cache['included_seconds_remaining'] ) ? (int) floor( max( 0, (int) $cache['included_seconds_remaining'] ) / 60 ) : 0;
			$addon    = isset( $cache['addon_seconds_remaining'] ) ? (int) floor( max( 0, (int) $cache['addon_seconds_remaining'] ) / 60 ) : 0;
		} else {
			$included = isset( $cache['included_minutes_remaining'] ) ? (int) $cache['included_minutes_remaining'] : 0;
			$addon    = isset( $cache['addon_minutes_remaining'] ) ? (int) $cache['addon_minutes_remaining'] : 0;
		}

		return array(
			'included'  => $included,
			'purchased' => $addon,
			'total'     => $included + $addon,
		);
	}

	/**
	 * Send a one-time email when voice minutes hit zero. A flag prevents re-sending and
	 * clears when minutes become available again.
	 *
	 * SiteStaffr sends it in the business's brand (owner emails round 1, #532), under the
	 * "Agent stopped answering" switch. The flag is claimed before the send and given back if the
	 * send fails, so a switched-off or failed send tries again on a later refresh (#537).
	 */
	private static function maybe_send_depletion_email() {
		// Free has no voice minutes to deplete; the zero balance is how voice is turned off.
		if ( self::is_free_plan() ) {
			return;
		}

		$balance = self::get_minutes_balance();
		if ( ! is_array( $balance ) ) {
			return;
		}

		// A comped site's counter can read zero while voice keeps working.
		if ( ! self::voice_exhausted( $balance, self::get_cache() ) ) {
			// Minutes back: clear the flag so it can fire again next cycle. In the database, not by a
			// cached read: a stale "not sent" would skip the clear and silence next cycle's email.
			// The row stays, so the next cycle's claim never has to create it.
			self::claim_depletion_email( '1', '' );
			return;
		}

		// A quick way out; the claim below is what decides. From the database: a cached "sent"
		// left over from before a refill would skip this cycle's email.
		if ( '1' === self::option_in_db( self::DEPLETION_EMAIL_SENT_OPTION ) ) {
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Email_Notifications' ) ) {
			return;
		}

		// A failed send retries hourly, not on every refresh: each attempt spends the site's
		// shared email allowance at the middleware.
		if ( self::depletion_email_waiting( (int) get_option( self::DEPLETION_EMAIL_TRIED_OPTION, 0 ) ) ) {
			return;
		}

		// Claim before sending: two page loads refreshing at once both read "not sent" above.
		if ( ! self::claim_depletion_email( '', '1' ) ) {
			return;
		}
		// Checked again under the claim, from the database: a page load that failed and gave the
		// claim back after this one's first check has started the hour, and this request's own
		// option cache may still remember the retry time as missing.
		if ( self::depletion_email_waiting( (int) self::option_in_db( self::DEPLETION_EMAIL_TRIED_OPTION ) ) ) {
			self::claim_depletion_email( '1', '' );
			return;
		}

		$notifier = new SiteStaffr_Email_Notifications();
		if ( $notifier->send_usage_alert( 'voice_minutes', self::depletion_email_data( self::get_cache() ) ) ) {
			delete_option( self::DEPLETION_EMAIL_TRIED_OPTION );
			return;
		}
		// The hour starts before the claim is given back, so whoever claims it next sees it.
		if ( $notifier->get_last_mail_error() ) {
			self::start_retry_hour( self::DEPLETION_EMAIL_TRIED_OPTION );
		}
		self::claim_depletion_email( '1', '' );
	}

	/** Whether a failed voice minutes email (tried at $tried, a Unix time) is still inside its hour. */
	private static function depletion_email_waiting( $tried ) {
		return $tried > 0 && time() - $tried < 3600;
	}

	/** An option read past every cache; '' when there is no row. */
	public static function option_in_db( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- must not come from this request's option cache; see the callers.
		return (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name )
		);
	}

	/**
	 * Record a failed send in $name, so the next try waits an hour. Written straight to the table:
	 * update_option() trusts a cached value, and when the cache holds an old time for a row that
	 * is gone it writes nothing, and every refresh would try again.
	 */
	public static function start_retry_hour( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- an upsert that does not depend on the option cache. The cache is cleared below.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
				$name,
				(string) time()
			)
		);
		wp_cache_delete( $name, 'options' );
	}

	/**
	 * Move the voice minutes email's sent flag from $from to $to, atomically: true only for the one
	 * request that changed it. '' is not sent, '1' is sent (as update_option( true ) stored it).
	 * See SiteStaffr_Free_Plan::claim_denied_email_period() for why not get then update.
	 */
	private static function claim_depletion_email( $from, $to ) {
		global $wpdb;
		// A claim needs the row to exist for the UPDATE to find it.
		if ( '' === $from ) {
			self::create_option_row( self::DEPLETION_EMAIL_SENT_OPTION );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic compare-and-set; the options API has none. The cache is cleared below.
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				(string) $to,
				self::DEPLETION_EMAIL_SENT_OPTION,
				(string) $from
			)
		);
		wp_cache_delete( self::DEPLETION_EMAIL_SENT_OPTION, 'options' );
		return 1 === (int) $changed;
	}

	/**
	 * What the voice minutes email shows: the plan, its minutes and when they reset.
	 *
	 * @param array $cache The billing cache.
	 * @return array
	 */
	public static function depletion_email_data( $cache ) {
		$cache    = is_array( $cache ) ? $cache : array();
		$plan_key = isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : '';
		$data     = array(
			'plan_name'   => '',
			'billing_url' => admin_url( 'admin.php?page=sitestaffr-usage' ),
			// A trial's minutes never reset. Said outright, so the middleware need not infer it (#540).
			'on_trial'    => 'trial' === $plan_key || ( isset( $cache['subscription_status'] ) && 'trial_active' === $cache['subscription_status'] ),
		);

		if ( class_exists( 'SiteStaffr_Usage_Keep_Voice' ) && class_exists( 'SiteStaffr_Usage_Manager' ) ) {
			$plans = SiteStaffr_Usage_Keep_Voice::plans( SiteStaffr_Usage_Manager::plan_quota_table() );
			if ( isset( $plans[ $plan_key ] ) ) {
				// Used up means all of them: the email goes out at a zero balance.
				$data['plan_name']              = $plans[ $plan_key ]['label'];
				$data['voice_minutes_included'] = (int) $plans[ $plan_key ]['minutes'];
				$data['voice_minutes_used']     = (int) $plans[ $plan_key ]['minutes'];
			}
		}

		$period_end = ! empty( $cache['subscription_current_period_end'] ) ? strtotime( (string) $cache['subscription_current_period_end'] ) : false;
		if ( false !== $period_end && $period_end > time() ) {
			$data['resets_on'] = wp_date( 'Y-m-d', $period_end, new DateTimeZone( 'America/New_York' ) );
		}

		return $data;
	}

	/**
	 * Resolve API secret used for middleware HMAC signing.
	 */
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

	/**
	 * Keep locally stored billing identifiers aligned with middleware-authoritative payloads.
	 */
	private static function maybe_sync_billing_identifiers( $payload ) {
		if ( ! is_array( $payload ) ) {
			return;
		}

		$incoming_account_id      = isset( $payload['account_id'] ) ? sanitize_text_field( $payload['account_id'] ) : '';
		$incoming_installation_id = isset( $payload['installation_id'] ) ? sanitize_text_field( $payload['installation_id'] ) : '';

		if ( ! empty( $incoming_account_id ) && self::is_valid_uuid_v4( $incoming_account_id ) ) {
			$existing_account_id = sanitize_text_field( get_option( 'sitestaffr_account_id', '' ) );
			if ( $existing_account_id !== $incoming_account_id ) {
				update_option( 'sitestaffr_account_id', $incoming_account_id, false );
				SiteStaffr_Logger::legacy(
					sprintf(
						'SiteStaffr Billing Cache: Updated local account_id from %s to %s based on middleware payload',
						$existing_account_id ? $existing_account_id : '(empty)',
						$incoming_account_id
					)
				);
			}
		}

		if ( ! empty( $incoming_installation_id ) && self::is_valid_uuid_v4( $incoming_installation_id ) ) {
			$existing_installation_id = sanitize_text_field( get_option( 'sitestaffr_installation_id', '' ) );
			if ( $existing_installation_id !== $incoming_installation_id ) {
				update_option( 'sitestaffr_installation_id', $incoming_installation_id, false );
				SiteStaffr_Logger::legacy(
					sprintf(
						'SiteStaffr Billing Cache: Updated local installation_id from %s to %s based on middleware payload',
						$existing_installation_id ? $existing_installation_id : '(empty)',
						$incoming_installation_id
					)
				);
			}
		}
	}

	private static function is_valid_uuid_v4( $uuid ) {
		return is_string( $uuid ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid );
	}

	/**
	 * Persist a billing cycle snapshot for historical analytics.
	 */
	private static function maybe_record_cycle_snapshot( $cache ) {
		if ( ! is_array( $cache ) ) {
			return;
		}

		$period_start = isset( $cache['subscription_current_period_start'] ) ? sanitize_text_field( $cache['subscription_current_period_start'] ) : '';
		$period_end   = isset( $cache['subscription_current_period_end'] ) ? sanitize_text_field( $cache['subscription_current_period_end'] ) : '';
		if ( empty( $period_start ) || empty( $period_end ) ) {
			return;
		}

		$period_start_ts = strtotime( $period_start );
		$period_end_ts   = strtotime( $period_end );
		if ( false === $period_start_ts || false === $period_end_ts || $period_end_ts < $period_start_ts ) {
			return;
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'phoneease_billing_cycle_snapshots';

		$table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) )
		);
		if ( $table_exists !== $table_name ) {
			return;
		}

		$latest_snapshot = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT plan_name, subscription_status, included_minutes_remaining, addon_minutes_remaining,
						included_seconds_remaining, addon_seconds_remaining, captured_at
				 FROM {$table_name}
				 WHERE period_start = %s AND period_end = %s
				 ORDER BY captured_at DESC
				 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- trusted plugin table name.
				gmdate( 'Y-m-d H:i:s', $period_start_ts ),
				gmdate( 'Y-m-d H:i:s', $period_end_ts )
			),
			ARRAY_A
		);

		$new_values = array(
			'plan_name'                  => isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : 'trial',
			'subscription_status'        => isset( $cache['subscription_status'] ) ? sanitize_key( $cache['subscription_status'] ) : 'trial_active',
			'included_minutes_remaining' => isset( $cache['included_minutes_remaining'] ) ? (int) $cache['included_minutes_remaining'] : 0,
			'addon_minutes_remaining'    => isset( $cache['addon_minutes_remaining'] ) ? (int) $cache['addon_minutes_remaining'] : 0,
			'included_seconds_remaining' => isset( $cache['included_seconds_remaining'] ) ? (int) $cache['included_seconds_remaining'] : 0,
			'addon_seconds_remaining'    => isset( $cache['addon_seconds_remaining'] ) ? (int) $cache['addon_seconds_remaining'] : 0,
		);

		if ( ! empty( $latest_snapshot ) ) {
			$latest_captured_ts = isset( $latest_snapshot['captured_at'] ) ? strtotime( $latest_snapshot['captured_at'] ) : false;
			$is_same_state = (
				isset( $latest_snapshot['plan_name'], $latest_snapshot['subscription_status'], $latest_snapshot['included_minutes_remaining'], $latest_snapshot['addon_minutes_remaining'], $latest_snapshot['included_seconds_remaining'], $latest_snapshot['addon_seconds_remaining'] ) &&
				sanitize_key( $latest_snapshot['plan_name'] ) === $new_values['plan_name'] &&
				sanitize_key( $latest_snapshot['subscription_status'] ) === $new_values['subscription_status'] &&
				(int) $latest_snapshot['included_minutes_remaining'] === $new_values['included_minutes_remaining'] &&
				(int) $latest_snapshot['addon_minutes_remaining'] === $new_values['addon_minutes_remaining'] &&
				(int) $latest_snapshot['included_seconds_remaining'] === $new_values['included_seconds_remaining'] &&
				(int) $latest_snapshot['addon_seconds_remaining'] === $new_values['addon_seconds_remaining']
			);
			// Skip noisy duplicate snapshots when nothing changed recently.
			if ( $is_same_state && false !== $latest_captured_ts && ( time() - $latest_captured_ts ) < 3600 ) {
				return;
			}
		}

		$wpdb->insert(
			$table_name,
			array(
				'period_start'               => gmdate( 'Y-m-d H:i:s', $period_start_ts ),
				'period_end'                 => gmdate( 'Y-m-d H:i:s', $period_end_ts ),
				'plan_name'                  => $new_values['plan_name'],
				'subscription_status'        => $new_values['subscription_status'],
				'included_seconds_remaining' => $new_values['included_seconds_remaining'],
				'addon_seconds_remaining'    => $new_values['addon_seconds_remaining'],
				'included_minutes_remaining' => $new_values['included_minutes_remaining'],
				'addon_minutes_remaining'    => $new_values['addon_minutes_remaining'],
				'source'                     => isset( $cache['source'] ) ? sanitize_text_field( $cache['source'] ) : 'middleware_sync',
				'captured_at'                => current_time( 'mysql' ),
			),
			array(
				'%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s',
			)
		);
	}
}
// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
