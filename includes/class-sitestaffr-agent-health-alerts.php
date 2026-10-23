<?php
/**
 * Emails the owner when their agent has stopped answering visitors. A paused agent
 * looks like a working one, so a wp-admin notice they never open is not enough.
 *
 * evaluate() and decide() are pure; only maybe_alert() touches options or sends.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Agent_Health_Alerts {

	/** Payment has failed or the subscription ended. */
	const STATE_PAYMENT = 'payment';

	const STATE_TRIAL = 'trial';

	/**
	 * Retired: evaluate() no longer returns it. Kept so a stored last cause of 'minutes'
	 * resolves to one all-clear through decide(), then the cause is cleared.
	 */
	const STATE_MINUTES = 'minutes';

	const STATE_HEALTHY = 'healthy';

	/**
	 * The owner canceled on purpose: no email. Deliberately NOT healthy, which would
	 * send a false "your agent is back" to anyone who went past_due and then canceled.
	 */
	const STATE_CANCELED = 'canceled';

	/**
	 * Free plan. Text chat still answers, so not an outage, and arriving here from an
	 * expired trial is not a recovery: no alert and no all-clear, ever.
	 */
	const STATE_FREE = 'free';

	const VARIANT_ALL_CLEAR = 'all_clear';

	/**
	 * "Your trial ended. Your agent keeps answering by text." (#530, #532). Not an outage alert:
	 * a trial that ends lands on Free, where text still answers, so it never touches the last cause.
	 */
	const VARIANT_TRIAL_FREE = 'trial_free';

	/** The cause we last emailed about, or '' when healthy. */
	const OPTION_LAST_CAUSE = 'sitestaffr_health_last_alerted_cause';

	/** The trial end (trial_expires_at) whose trial-to-Free note was sent. */
	const OPTION_TRIAL_NOTE = 'sitestaffr_trial_free_note_sent_for';

	/**
	 * How long after the trial ends the note may still go out. A site that ended its trial before
	 * this version, or was offline for weeks, gets no stale "your trial ended" email.
	 */
	const TRIAL_NOTE_WINDOW = 14 * 86400;

	/** Unix time of the trial note's last failed send: a failure retries hourly, not every refresh. */
	const OPTION_TRIAL_NOTE_TRIED = 'sitestaffr_trial_free_note_tried';

	/** Trial length (middleware PLAN_CONFIG.trial.duration_days), for a cache with no trial start. */
	const TRIAL_DAYS = 30;

	/**
	 * Classify the billing cache into a health state.
	 *
	 * Mirrors the branch order of SiteStaffr_Billing_State::is_subscription_inactive()
	 * so it never disagrees with the dashboard; it only splits "inactive" by cause.
	 * Spent voice minutes are healthy here: text keeps answering and the depletion
	 * email covers voice. Anything unreadable is healthy: a false alert costs more
	 * than a late one.
	 *
	 * @param  array $cache The billing state cache.
	 * @return string       One of the STATE_* constants.
	 */
	public static function evaluate( $cache ) {
		if ( ! is_array( $cache ) ) {
			return self::STATE_HEALTHY;
		}

		$status = isset( $cache['subscription_status'] ) ? (string) $cache['subscription_status'] : '';

		// Exempt sites are never paused by billing. Strict `true` only: a flag serialized
		// as "0"/"false" must not silence a real outage for a paying customer.
		if ( isset( $cache['exempt_from_usage_limits'] ) && true === $cache['exempt_from_usage_limits'] ) {
			return self::STATE_HEALTHY;
		}

		if ( 'free' === $status ) {
			return self::STATE_FREE;
		}

		// The middleware sets 'unpaid' when retries are exhausted and 'canceled' when the
		// customer chose to leave. Only the former earns an email.
		if ( 'canceled' === $status ) {
			return self::STATE_CANCELED;
		}

		if ( in_array( $status, array( 'unpaid', 'past_due' ), true ) ) {
			return self::STATE_PAYMENT;
		}

		if ( 'trial_expired' === $status ) {
			return self::STATE_TRIAL;
		}

		// A lapsed trial still reads 'trial_active' until something refreshes it, so the
		// date is authoritative here, not the status string.
		if ( 'trial_active' === $status && ! empty( $cache['trial_expires_at'] ) ) {
			$expires = strtotime( (string) $cache['trial_expires_at'] );
			if ( false !== $expires && time() > $expires ) {
				return self::STATE_TRIAL;
			}
		}

		return self::STATE_HEALTHY;
	}

	/**
	 * Which email to send, given the current state and the last one alerted.
	 *
	 * The "once" guarantee lives here: an unhealthy state matching the stored cause
	 * returns ''. A different cause does send, since the fix differs.
	 *
	 * @param  string $current The state from evaluate().
	 * @param  string $stored  The cause last alerted, or '' if none.
	 * @return string          Variant to send, or '' to stay silent.
	 */
	public static function decide( $current, $stored ) {
		$current = (string) $current;
		$stored  = (string) $stored;

		// Silent from every prior state, and not an all-clear either: the agent really is stopped.
		if ( self::STATE_CANCELED === $current ) {
			return '';
		}

		if ( self::STATE_FREE === $current ) {
			return '';
		}

		if ( self::STATE_HEALTHY === $current ) {
			return ( '' !== $stored ) ? self::VARIANT_ALL_CLEAR : '';
		}

		return ( $current === $stored ) ? '' : $current;
	}

	/**
	 * Hooked to `sitestaffr_billing_cache_refreshed`, so detection rides the existing
	 * cache TTL rather than a new cron.
	 */
	public static function maybe_alert() {
		if ( ! class_exists( 'SiteStaffr_Billing_State' ) || ! class_exists( 'SiteStaffr_Email_Notifications' ) ) {
			return;
		}

		$current = self::evaluate( SiteStaffr_Billing_State::get_cache() );
		$stored  = (string) get_option( self::OPTION_LAST_CAUSE, '' );

		// Free forgets the last cause without an email, so a later upgrade is not announced as
		// "your agent is answering again" when it never stopped. A trial that just ended gets its
		// own note instead (#530).
		if ( self::STATE_FREE === $current ) {
			if ( '' !== $stored ) {
				delete_option( self::OPTION_LAST_CAUSE );
			}
			self::maybe_send_trial_note( SiteStaffr_Billing_State::get_cache() );
			return;
		}

		$variant = self::decide( $current, $stored );

		if ( '' === $variant ) {
			return;
		}

		$notifier = new SiteStaffr_Email_Notifications();
		$sent     = $notifier->send_health_alert( $variant );

		// Persist only after the send is accepted, so a failed send retries on the next refresh.
		if ( ! $sent ) {
			SiteStaffr_Logger::legacy( 'SiteStaffr Health: alert send failed - will retry on next billing refresh' );
			return;
		}

		if ( self::VARIANT_ALL_CLEAR === $variant ) {
			delete_option( self::OPTION_LAST_CAUSE );
		} else {
			update_option( self::OPTION_LAST_CAUSE, $current, false );
		}
	}

	/**
	 * Which trial's note is due: its trial_expires_at, or '' when none is.
	 *
	 * Due when the site is on Free because a trial ended in the last TRIAL_NOTE_WINDOW. A period end
	 * from Stripe rules it out here. A former subscriber's cache usually has no period end and can
	 * carry trial dates, so maybe_send_trial_note() also requires that this site saw this very trial
	 * running and was never seen paying (SiteStaffr_Billing_State::seen_trial_end(), had_paid_plan()).
	 *
	 * @param array $cache The billing cache.
	 * @param int   $now   Unix time.
	 * @return string
	 */
	public static function trial_note_marker( $cache, $now ) {
		if ( self::STATE_FREE !== self::evaluate( $cache ) || ! empty( $cache['subscription_current_period_end'] ) || empty( $cache['trial_expires_at'] ) ) {
			return '';
		}
		$expires = strtotime( (string) $cache['trial_expires_at'] );
		if ( false === $expires || $expires > (int) $now || (int) $now - $expires > self::TRIAL_NOTE_WINDOW ) {
			return '';
		}
		return (string) $cache['trial_expires_at'];
	}

	/**
	 * The trial note's numbers: the Free month so far, and what the agent did during the trial.
	 *
	 * @param array $cache The billing cache.
	 * @return array
	 */
	public static function trial_note_data( $cache ) {
		$data = array();
		if ( class_exists( 'SiteStaffr_Free_Plan' ) ) {
			// "Choose a plan" opens the plan cards, like the Free notice in wp-admin.
			$data['manage_url'] = SiteStaffr_Free_Plan::plans_url();
		}
		$usage = SiteStaffr_Billing_State::free_usage( $cache );
		if ( null !== $usage && $usage['limit'] > 0 ) {
			$data['free_used']  = $usage['used'];
			$data['free_limit'] = $usage['limit'];
			if ( null !== $usage['resets_ts'] ) {
				$data['free_resets_on'] = wp_date( 'Y-m-d', $usage['resets_ts'], new DateTimeZone( 'America/New_York' ) );
			}
		}
		return array_merge( $data, self::trial_counts( $cache ) );
	}

	/**
	 * Conversations and leads between the trial's start and end, or nothing when unknown.
	 * The calls table stores site-local time, so the trial's UTC instants are converted first.
	 */
	private static function trial_counts( $cache ) {
		global $wpdb;
		$end = ! empty( $cache['trial_expires_at'] ) ? strtotime( (string) $cache['trial_expires_at'] ) : false;
		if ( false === $end || ! isset( $wpdb ) || ! function_exists( 'get_date_from_gmt' ) ) {
			return array();
		}
		// The account-state reply carries no trial start, so it is usually worked out from the end.
		$start = ! empty( $cache['trial_started_at'] ) ? strtotime( (string) $cache['trial_started_at'] ) : false;
		if ( false === $start || $start >= $end ) {
			$start = $end - self::TRIAL_DAYS * 86400;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COUNT(*) AS conversations, COALESCE(SUM(is_qualified_lead = 1), 0) AS leads FROM %i
				 WHERE is_test_call = 0 AND is_billable = 1 AND deleted_at IS NULL
				   AND created_at >= %s AND created_at < %s',
				$wpdb->prefix . 'phoneease_calls',
				get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $start ) ),
				get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $end ) )
			)
		);
		if ( ! $row ) {
			return array();
		}
		return array(
			'trial_conversations' => (int) $row->conversations,
			'trial_leads'         => (int) $row->leads,
		);
	}

	/**
	 * Send the trial-to-Free note once per trial.
	 *
	 * The trial is claimed with a conditional UPDATE before sending, so two refreshes at the same
	 * moment send one email; a failed send gives the claim back and is tried again an hour later,
	 * inside the window. This is the only word the owner gets that the trial ended. Like the other
	 * health alerts it keeps the WordPress-admin fallback when no address is set.
	 */
	private static function maybe_send_trial_note( $cache ) {
		$marker = self::trial_note_marker( $cache, time() );
		if ( '' === $marker || get_option( self::OPTION_TRIAL_NOTE, '' ) === $marker ) {
			return;
		}
		// Switched off: nothing to claim or release, and no request.
		if ( ! SiteStaffr_Email_Recipients::is_enabled( SiteStaffr_Email_Recipients::EVENT_HEALTH )
			&& ! SiteStaffr_Email_Recipients::health_is_falling_back() ) {
			return;
		}
		$tried = (int) get_option( self::OPTION_TRIAL_NOTE_TRIED, 0 );
		if ( $tried > 0 && time() - $tried < 3600 ) {
			return;
		}
		// Compared as instants: the same trial end may arrive formatted two ways.
		if ( SiteStaffr_Billing_State::had_paid_plan() || strtotime( SiteStaffr_Billing_State::seen_trial_end() ) !== strtotime( $marker ) ) {
			return;
		}
		$previous = (string) get_option( self::OPTION_TRIAL_NOTE, '' );
		if ( ! self::claim_trial_note( $previous, $marker ) ) {
			return;
		}

		$notifier = new SiteStaffr_Email_Notifications();
		if ( $notifier->send_health_alert( self::VARIANT_TRIAL_FREE, self::trial_note_data( $cache ) ) ) {
			delete_option( self::OPTION_TRIAL_NOTE_TRIED );
			return;
		}
		// Give the claim back only if it is still ours.
		self::claim_trial_note( $marker, $previous );
		update_option( self::OPTION_TRIAL_NOTE_TRIED, time(), false );
		SiteStaffr_Logger::legacy( 'SiteStaffr Health: trial note not sent - will retry in an hour' );
	}

	/**
	 * Move the trial note's mark from $from to $to, atomically: true only for the one request that
	 * changed it. Claims a trial (previous mark to this trial) and gives it back (the reverse).
	 * See SiteStaffr_Free_Plan::claim_denied_email_period() for why not get then update.
	 */
	private static function claim_trial_note( $from, $to ) {
		global $wpdb;
		add_option( self::OPTION_TRIAL_NOTE, '', '', 'no' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic compare-and-set; the options API has none. The cache is cleared below.
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				(string) $to,
				self::OPTION_TRIAL_NOTE,
				(string) $from
			)
		);
		wp_cache_delete( self::OPTION_TRIAL_NOTE, 'options' );
		return 1 === (int) $changed;
	}
}
