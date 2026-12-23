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

	/**
	 * Past due but still answering (#387): inside the service's grace, on add-on minutes or by Free
	 * text (#714). The agent still answers, so the "paused until
	 * payment goes through" email would be false, and the card still fails, so "answering again"
	 * would be too. No email, and the last cause is kept for when the grace ends or the payment works.
	 */
	const STATE_PAYMENT_GRACE = 'payment_grace';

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
	 * How long after the trial ends the note may still go out. A site offline for weeks, or one
	 * that updates more than this long after its trial ended, gets no stale "your trial ended" email.
	 */
	const TRIAL_NOTE_WINDOW = 14 * 86400;

	/** Unix time of the trial note's last failed send: a failure retries hourly, not every refresh. */
	const OPTION_TRIAL_NOTE_TRIED = 'sitestaffr_trial_free_note_tried';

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

		// Still answering: in grace, on add-on minutes or by Free text (#387, #714). Strict, as
		// SiteStaffr_Billing_State reads every one of those flags.
		if ( 'past_due' === $status && class_exists( 'SiteStaffr_Billing_State' ) && SiteStaffr_Billing_State::past_due_answering( $cache ) ) {
			return self::STATE_PAYMENT_GRACE;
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

		if ( self::STATE_FREE === $current || self::STATE_PAYMENT_GRACE === $current ) {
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
		$extra    = self::STATE_TRIAL === $variant ? self::trial_offer( SiteStaffr_Billing_State::get_cache() ) : array();
		$sent     = $notifier->send_health_alert( $variant, $extra );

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
	 * Due when the middleware says the site is on Free because a trial ran out (free_from, #540),
	 * and that trial ended in the last TRIAL_NOTE_WINDOW. A former subscriber reads 'canceled'.
	 * The trial must also have run: a site re-registered after an admin Reset, with its trial
	 * already used, is recorded as an expired trial that started and ended at the same moment.
	 * maybe_send_trial_note() also skips a site this plugin saw paying (had_paid_plan()).
	 *
	 * @param array $cache The billing cache.
	 * @param int   $now   Unix time.
	 * @return string
	 */
	public static function trial_note_marker( $cache, $now ) {
		if ( self::STATE_FREE !== self::evaluate( $cache ) || ! empty( $cache['subscription_current_period_end'] )
			|| ! isset( $cache['free_from'] ) || ! in_array( $cache['free_from'], array( 'trial_expired', 'trial_active' ), true )
			|| empty( $cache['trial_started_at'] ) || empty( $cache['trial_expires_at'] ) ) {
			return '';
		}
		$started = strtotime( (string) $cache['trial_started_at'] );
		$expires = strtotime( (string) $cache['trial_expires_at'] );
		if ( false === $started || false === $expires || $started >= $expires
			|| $expires > (int) $now || (int) $now - $expires > self::TRIAL_NOTE_WINDOW ) {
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
		$counts = self::trial_counts( $cache );
		return array_merge( $data, $counts, self::trial_offer( $cache, $counts ) );
	}

	/**
	 * What the pay button of an email sent after the trial offers (#830): the plan, why, and the
	 * voice minutes the trial used, for "talked for 24 minutes". Nothing when unknown.
	 *
	 * @param array      $cache  The billing cache.
	 * @param array|null $counts From trial_counts(), or null to read them.
	 * @return array
	 */
	public static function trial_offer( $cache, $counts = null ) {
		$start = ! empty( $cache['trial_started_at'] ) ? strtotime( (string) $cache['trial_started_at'] ) : false;
		$end   = ! empty( $cache['trial_expires_at'] ) ? strtotime( (string) $cache['trial_expires_at'] ) : false;
		if ( false === $start || false === $end || $start >= $end || ! self::usage_cycle_ready() ) {
			return array();
		}
		$counts = is_array( $counts ) ? $counts : self::trial_counts( $cache );
		$used   = SiteStaffr_Usage_Cycle::minutes_between( $start, $end );
		$pick   = SiteStaffr_Usage_Keep_Voice::email_pick(
			SiteStaffr_Usage_Keep_Voice::plans( SiteStaffr_Usage_Manager::plan_quota_table() ),
			SiteStaffr_Usage_Keep_Voice::trial_pace( $used, $start, $end ),
			$used,
			isset( $counts['trial_conversations'] ) ? $counts['trial_conversations'] : 0
		);
		return array_merge( array( 'trial_voice_minutes_used' => max( 0, (int) $used ) ), self::pick_fields( $pick ) );
	}

	/**
	 * The billing refresh that sends these emails runs on any request, where the usage clock is not
	 * loaded: without this the pace was read only when that request happened to be a Usage screen.
	 */
	public static function usage_cycle_ready() {
		if ( ! class_exists( 'SiteStaffr_Usage_Cycle' ) && defined( 'SITESTAFFR_PLUGIN_DIR' ) && is_readable( SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-cycle.php' ) ) {
			require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-cycle.php';
		}
		return class_exists( 'SiteStaffr_Usage_Cycle' ) && class_exists( 'SiteStaffr_Usage_Keep_Voice' ) && class_exists( 'SiteStaffr_Usage_Manager' );
	}

	/** A pick as the email's fields: recommended_plan and plan_fit, each left out when empty. */
	public static function pick_fields( array $pick ) {
		$fields = array();
		if ( ! empty( $pick['plan'] ) ) {
			$fields['recommended_plan'] = (string) $pick['plan'];
			if ( ! empty( $pick['fit'] ) ) {
				$fields['plan_fit'] = (string) $pick['fit'];
			}
		}
		return $fields;
	}

	/**
	 * Conversations and leads between the trial's start and end, or nothing when unknown.
	 * The calls table stores site-local time, so the trial's UTC instants are converted first.
	 */
	public static function trial_counts( $cache ) {
		global $wpdb;
		$start = ! empty( $cache['trial_started_at'] ) ? strtotime( (string) $cache['trial_started_at'] ) : false;
		$end   = ! empty( $cache['trial_expires_at'] ) ? strtotime( (string) $cache['trial_expires_at'] ) : false;
		if ( false === $start || false === $end || $start >= $end || ! isset( $wpdb ) || ! function_exists( 'get_date_from_gmt' ) ) {
			return array();
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(is_billable = 1 AND (service_type IS NULL OR service_type <> 'form')), 0) AS conversations,
				        COALESCE(SUM(is_qualified_lead = 1 AND (is_billable = 1 OR service_type = 'form')), 0) AS leads
				 FROM %i
				 WHERE is_test_call = 0 AND deleted_at IS NULL
				   AND created_at >= %s AND created_at < %s",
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
		if ( SiteStaffr_Billing_State::had_paid_plan() ) {
			return;
		}
		// From the database: a compare-and-set against a stale cached mark never matches.
		$previous = SiteStaffr_Billing_State::option_in_db( self::OPTION_TRIAL_NOTE );
		if ( $previous === $marker || ! self::claim_trial_note( $previous, $marker ) ) {
			return;
		}
		// Checked again under the claim, from the database: a page load that failed and gave the
		// claim back after this one's first check has started the hour.
		$tried = (int) SiteStaffr_Billing_State::option_in_db( self::OPTION_TRIAL_NOTE_TRIED );
		if ( $tried > 0 && time() - $tried < 3600 ) {
			self::claim_trial_note( $marker, $previous );
			return;
		}

		$notifier = new SiteStaffr_Email_Notifications();
		if ( $notifier->send_health_alert( self::VARIANT_TRIAL_FREE, self::trial_note_data( $cache ) ) ) {
			delete_option( self::OPTION_TRIAL_NOTE_TRIED );
			return;
		}
		// The hour starts before the claim is given back, so whoever claims it next sees it. The
		// claim is given back only if it is still ours.
		SiteStaffr_Billing_State::start_retry_hour( self::OPTION_TRIAL_NOTE_TRIED );
		self::claim_trial_note( $marker, $previous );
		SiteStaffr_Logger::legacy( 'SiteStaffr Health: trial note not sent - will retry in an hour' );
	}

	/**
	 * Move the trial note's mark from $from to $to, atomically: true only for the one request that
	 * changed it. Claims a trial (previous mark to this trial) and gives it back (the reverse).
	 * See SiteStaffr_Free_Plan::claim_denied_email_period() for why not get then update.
	 */
	private static function claim_trial_note( $from, $to ) {
		global $wpdb;
		// The row has to exist for the UPDATE to find it; created as '', never overwritten.
		if ( '' === $from ) {
			SiteStaffr_Billing_State::create_option_row( self::OPTION_TRIAL_NOTE );
		}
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
