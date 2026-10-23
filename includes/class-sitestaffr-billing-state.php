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

	/** The trial_expires_at of the last trial a refresh saw running (#532). */
	const SEEN_TRIAL_OPTION = 'sitestaffr_seen_trial_expires_at';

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
		return $out;
	}

	/**
	 * Has the customer lost the subscription that text chat and the widget hang off?
	 * It does NOT answer "are the voice minutes spent?" — that is voice_exhausted(). The two are
	 * independent gates: `checkEntitlement()` applies the seconds pool to the voice channel only
	 * and keeps text entitled on a zero balance (`non_voice_channel`).
	 *
	 * Mirrors `checkEntitlement()` for the text channel, as far as the cache can tell. One known
	 * gap, deliberately conservative: `past_due` is entitled inside a plan-specific grace window
	 * the cache does not carry, so it reads inactive here.
	 *
	 * @return bool True if plan is inactive (trial expired, canceled with no add-on minutes, unpaid, past due).
	 */
	public static function is_subscription_inactive() {
		$cache = self::get_cache();

		// checkEntitlement() skips every subscription check for an exempt site.
		if ( self::is_exempt( $cache ) ) {
			return false;
		}

		$status = isset( $cache['subscription_status'] ) ? $cache['subscription_status'] : '';

		// A canceled plan that still holds purchased add-on minutes is entitled on every
		// channel ("addon_minutes" in checkEntitlement()). Without any, it is inactive.
		if ( 'canceled' === $status && isset( $cache['addon_seconds_remaining'] ) && (int) $cache['addon_seconds_remaining'] > 0 ) {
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

		self::update_cache_from_payload( $payload, 'middleware_pull' );
		self::record_reachable( true );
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
			// This cache is an explicit whitelist, so a field the middleware sends is DROPPED
			// unless it is listed here. Without this flag the agent-health check reports a false
			// outage for exempt sites. Strict `true` matches the middleware contract: a missing or
			// non-boolean value means NOT exempt, because failing open would silence real alerts.
			'exempt_from_usage_limits'        => ( isset( $payload['exempt_from_usage_limits'] ) && true === $payload['exempt_from_usage_limits'] ),
			'last_synced_at'                  => gmdate( 'c' ),
			'cache_ttl'                       => self::DEFAULT_TTL,
			'source'                          => sanitize_text_field( $source ),
		);

		$cache = array_merge( $cache, self::subscription_amount_fields( $payload ), self::free_fields_from_payload( $payload ) );

		update_option( self::CACHE_OPTION, $cache, false );
		self::maybe_record_cycle_snapshot( $cache );

		if ( self::is_paid_state( $cache['subscription_status'], $cache['plan_name'] ) && ! get_option( self::HAD_PAID_PLAN_OPTION ) ) {
			update_option( self::HAD_PAID_PLAN_OPTION, 1, false );
		}
		// The trial this site was seen running, so the trial-to-Free note goes only to a trial that
		// really ran here (see seen_trial_end()).
		if ( 'trial_active' === $cache['subscription_status'] && ! empty( $cache['trial_expires_at'] ) && get_option( self::SEEN_TRIAL_OPTION, '' ) !== $cache['trial_expires_at'] ) {
			update_option( self::SEEN_TRIAL_OPTION, (string) $cache['trial_expires_at'], false );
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
	 * The end (trial_expires_at) of the last trial a refresh saw running, or ''.
	 *
	 * The trial-to-Free note requires the Free site's trial end to equal this. A site that paid
	 * and canceled before this version never shows a running trial with its healed dates (it was
	 * active, then Free), and an admin Reset re-registers as trial_expired, so neither qualifies.
	 * Neither does a trial that ended before this version: it gets no note, as it got none before.
	 */
	public static function seen_trial_end() {
		return (string) get_option( self::SEEN_TRIAL_OPTION, '' );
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
	 * "Agent stopped answering" switch. The flag is set only once the email is accepted, so a
	 * switched-off or failed send tries again on the next refresh.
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
		$is_depleted = self::voice_exhausted( $balance, self::get_cache() );
		$email_sent  = (bool) get_option( 'sitestaffr_minutes_exhausted_email_sent', false );

		// Minutes replenished — clear the flag so it can fire again next cycle.
		if ( ! $is_depleted && $email_sent ) {
			delete_option( 'sitestaffr_minutes_exhausted_email_sent' );
			return;
		}

		if ( ! $is_depleted || $email_sent ) {
			return;
		}

		if ( ! class_exists( 'SiteStaffr_Email_Notifications' ) ) {
			return;
		}

		// A failed send retries hourly, not on every refresh: each attempt spends the site's
		// shared email allowance at the middleware.
		$tried = (int) get_option( self::DEPLETION_EMAIL_TRIED_OPTION, 0 );
		if ( $tried > 0 && time() - $tried < 3600 ) {
			return;
		}

		$notifier = new SiteStaffr_Email_Notifications();
		if ( $notifier->send_usage_alert( 'voice_minutes', self::depletion_email_data( self::get_cache() ) ) ) {
			update_option( 'sitestaffr_minutes_exhausted_email_sent', true, false );
			delete_option( self::DEPLETION_EMAIL_TRIED_OPTION );
		} elseif ( $notifier->get_last_mail_error() ) {
			update_option( self::DEPLETION_EMAIL_TRIED_OPTION, time(), false );
		}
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
