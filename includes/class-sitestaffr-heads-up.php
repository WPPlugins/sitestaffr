<?php
/**
 * The heads-up before the agent stops (owner emails concept 7, #533): 7 days and 1 day before a
 * trial ends, and when a paid plan's voice minutes will run out before they reset.
 *
 * Who gets one is decided here, so the rules are pure functions the tests pin:
 *
 *  - Trial: only a running trial, never a Free, comped or paid site.
 *  - Minutes: only an active paid plan that renews (not one set to end at the period end, #551), never Free, a trial or a comped site, and only
 *    when the pace says the minutes end at least MIN_GAP_DAYS before the reset (a shorter gap is
 *    inside the estimate's error, and the voice minutes email covers a balance that is already zero).
 *
 * Detection rides the billing-cache refresh like the other alerts. The server keeps a claim per
 * site, trigger and period, so this side's marker only saves requests; it never decides alone.
 *
 * @package SiteStaffr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SiteStaffr_Heads_Up {

	const TRIAL_7D = 'trial_7d';
	const TRIAL_1D = 'trial_1d';
	const MINUTES  = 'minutes';

	/** Per trigger: the trial end date or reset date whose warning was sent. */
	const OPTION_SENT_PREFIX = 'sitestaffr_heads_up_sent_';

	/** Per trigger: Unix time of the last failed send, so a failure retries hourly. */
	const OPTION_TRIED_PREFIX = 'sitestaffr_heads_up_tried_';

	/** Pace estimates closer than this to the reset are noise: no warning. */
	const MIN_GAP_DAYS = 2;

	/** Calendar days to the trial's end that earn the first warning ("in 7 days"), allowing a missed day or two. */
	const FIRST_WARNING_MIN_DAYS = 6;
	const FIRST_WARNING_MAX_DAYS = 7;

	/** The date every owner email shows: America/New_York, like the Usage screen. */
	private static function ny_date( $ts ) {
		return wp_date( 'Y-m-d', (int) $ts, new DateTimeZone( 'America/New_York' ) );
	}

	/** Whole calendar days from one YYYY-MM-DD to another, or null if either is not a date. */
	public static function days_between( $from, $to ) {
		$a = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $from, new DateTimeZone( 'UTC' ) );
		$b = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $to, new DateTimeZone( 'UTC' ) );
		return ( $a && $b ) ? (int) $a->diff( $b )->format( '%r%a' ) : null;
	}

	/** An owner who canceled: the plan ends at the period end, so its minutes do not reset. */
	public static function is_canceling( $cache ) {
		return is_array( $cache ) && isset( $cache['cancel_at_period_end'] ) && true === $cache['cancel_at_period_end'];
	}

	/**
	 * Which trial warning is due, or null. A site the middleware says is exempt (comped), on Free, or
	 * on any status but a running trial gets none.
	 *
	 * @param array $cache  The billing cache.
	 * @param int   $now_ts Unix time.
	 * @return array|null   trigger, period (the trial's last day, YYYY-MM-DD).
	 */
	public static function trial_due( $cache, $now_ts ) {
		if ( ! is_array( $cache ) || ( isset( $cache['exempt_from_usage_limits'] ) && true === $cache['exempt_from_usage_limits'] ) ) {
			return null;
		}
		if ( ! isset( $cache['subscription_status'] ) || 'trial_active' !== $cache['subscription_status'] || empty( $cache['trial_expires_at'] ) ) {
			return null;
		}
		$ends = strtotime( (string) $cache['trial_expires_at'] );
		if ( false === $ends || $ends <= (int) $now_ts ) {
			return null;
		}
		$ends_on = self::ny_date( $ends );
		$days    = self::days_between( self::ny_date( $now_ts ), $ends_on );
		if ( null === $days ) {
			return null;
		}
		if ( 1 === $days ) {
			return array( 'trigger' => self::TRIAL_1D, 'period' => $ends_on );
		}
		if ( $days >= self::FIRST_WARNING_MIN_DAYS && $days <= self::FIRST_WARNING_MAX_DAYS ) {
			return array( 'trigger' => self::TRIAL_7D, 'period' => $ends_on );
		}
		return null;
	}

	/**
	 * When a paid plan's voice minutes next come back: the period end, or on a yearly plan its monthly
	 * refill (#601). The year's end would have warned of a gap of months against one month's minutes.
	 *
	 * @param array $cache The billing cache.
	 * @param int   $now   Now.
	 * @return int|false
	 */
	private static function minutes_reset_ts( array $cache, $now ) {
		if ( class_exists( 'SiteStaffr_Usage_Cycle' ) ) {
			$monthly = SiteStaffr_Usage_Cycle::monthly_reset_ts( $cache, $now );
			if ( $monthly > 0 ) {
				return $monthly;
			}
		}
		return ! empty( $cache['subscription_current_period_end'] ) ? strtotime( (string) $cache['subscription_current_period_end'] ) : false;
	}

	/**
	 * Whether a paid plan's minutes are on course to run out at least MIN_GAP_DAYS before they reset.
	 *
	 * @param array $in cache, now_ts, left (minutes, plan plus add-ons), pace (Usage_Keep_Voice::pace()).
	 * @return array|null resets_on, resets_display, runs_out_on, gap_days, packs; null when no warning is due.
	 */
	public static function minutes_gap( array $in ) {
		$cache = isset( $in['cache'] ) && is_array( $in['cache'] ) ? $in['cache'] : array();
		$pace  = isset( $in['pace'] ) && is_array( $in['pace'] ) ? $in['pace'] : array();
		$now   = (int) $in['now_ts'];

		if ( ( isset( $cache['exempt_from_usage_limits'] ) && true === $cache['exempt_from_usage_limits'] )
			|| ! isset( $cache['subscription_status'] ) || 'active' !== $cache['subscription_status']
			|| self::is_canceling( $cache ) ) {
			return null;
		}
		$reset = self::minutes_reset_ts( $cache, $now );
		// Used up already is the voice minutes email's: this one is the warning before.
		if ( false === $reset || $reset <= $now || (int) $in['left'] <= 0 || empty( $pace['short'] ) || empty( $pace['runs_out_ts'] ) ) {
			return null;
		}
		$resets_on   = self::ny_date( $reset );
		$runs_out_on = self::ny_date( $pace['runs_out_ts'] );
		$gap         = self::days_between( $runs_out_on, $resets_on );
		if ( null === $gap || $gap < self::MIN_GAP_DAYS ) {
			return null;
		}
		// A pack sized to the gap (billing ruling, Oct 20): the minutes the rest of the cycle needs beyond what is left.
		$packs = (int) min(
			SiteStaffr_Usage_Keep_Voice::MAX_PACKS,
			max( 1, (int) ceil( max( 0, (int) $pace['shortfall'] ) / SiteStaffr_Usage_Keep_Voice::PACK_MINUTES ) )
		);
		return array(
			'resets_on'      => $resets_on,
			// The day the owner is shown (#662): the plan's own day. resets_on stays the sent-once marker and the gap's end.
			'resets_display' => class_exists( 'SiteStaffr_Usage_Cycle' ) ? SiteStaffr_Usage_Cycle::reset_date( $reset, 'Y-m-d', new DateTimeZone( 'America/New_York' ) ) : $resets_on,
			'runs_out_on'    => $runs_out_on,
			'gap_days'       => $gap,
			'packs'          => $packs,
		);
	}

	/**
	 * Hooked to `sitestaffr_billing_cache_refreshed`.
	 */
	public static function maybe_warn() {
		if ( ! class_exists( 'SiteStaffr_Billing_State' ) || ! class_exists( 'SiteStaffr_Email_Notifications' ) || ! SiteStaffr_Email_Recipients::warns_before_stop() ) {
			return;
		}
		$cache = SiteStaffr_Billing_State::get_cache();
		$now   = time();

		$trial = self::trial_due( $cache, $now );
		if ( null !== $trial && get_option( self::OPTION_SENT_PREFIX . $trial['trigger'], '' ) !== $trial['period'] ) {
			$counts = SiteStaffr_Agent_Health_Alerts::trial_counts( $cache );
			$pick   = self::trial_pick( $cache, $now, isset( $counts['trial_conversations'] ) ? $counts['trial_conversations'] : 0 );
			self::send_once( $trial['trigger'], $trial['period'], self::trial_data( $cache, $trial, $pick, $counts ) );
		}

		self::maybe_warn_minutes( $cache, $now );
	}

	private static function maybe_warn_minutes( $cache, $now ) {
		if ( ! isset( $cache['subscription_status'] ) || 'active' !== $cache['subscription_status'] || self::is_canceling( $cache )
			|| empty( $cache['subscription_current_period_end'] ) || SiteStaffr_Billing_State::is_exempt( $cache )
			|| ! SiteStaffr_Agent_Health_Alerts::usage_cycle_ready() ) {
			return;
		}
		$reset = self::minutes_reset_ts( $cache, $now );
		if ( false === $reset || $reset <= $now ) {
			return;
		}
		// The period is the reset date, known before the pace: a warning already sent costs no query.
		if ( get_option( self::OPTION_SENT_PREFIX . self::MINUTES, '' ) === self::ny_date( $reset ) ) {
			return;
		}
		$balance = SiteStaffr_Billing_State::get_minutes_balance();
		if ( ! is_array( $balance ) || (int) $balance['total'] <= 0 ) {
			return;
		}
		$pace = SiteStaffr_Usage_Cycle::current_pace( (int) $balance['total'], $reset, $now );
		$gap  = self::minutes_gap( array( 'cache' => $cache, 'now_ts' => $now, 'left' => (int) $balance['total'], 'pace' => $pace ) );
		if ( null === $gap ) {
			return;
		}
		$data = self::minutes_data( $cache, $balance, $gap );
		// An unknown plan has no minutes to name, and the server refuses it: no hourly retries.
		if ( $data['voice_minutes_included'] <= 0 ) {
			return;
		}
		self::send_once( self::MINUTES, $gap['resets_on'], $data );
	}

	/**
	 * The plan the trial warning's button offers and why (#666, #830): the trial's voice pace against
	 * each plan's minutes, the rule behind Usage & Billing's "Pro covers your pace", or Starter when
	 * visitors only typed. See SiteStaffr_Usage_Keep_Voice::email_pick().
	 *
	 * @param array $cache         The billing cache.
	 * @param int   $now_ts        Now.
	 * @param int   $conversations The trial's conversations so far.
	 * @return array{plan:string,fit:string}
	 */
	public static function trial_pick( $cache, $now_ts, $conversations ) {
		$none = array( 'plan' => '', 'fit' => '' );
		if ( ! SiteStaffr_Agent_Health_Alerts::usage_cycle_ready() || empty( $cache['trial_expires_at'] ) ) {
			return $none;
		}
		$plans   = SiteStaffr_Usage_Keep_Voice::plans( SiteStaffr_Usage_Manager::plan_quota_table() );
		$balance = SiteStaffr_Billing_State::get_minutes_balance();
		$pace    = SiteStaffr_Usage_Cycle::current_pace( is_array( $balance ) ? (int) $balance['total'] : 0, (int) strtotime( (string) $cache['trial_expires_at'] ), $now_ts );
		$start   = ! empty( $cache['trial_started_at'] ) ? strtotime( (string) $cache['trial_started_at'] ) : false;
		// Read only when the pace names no plan: whether visitors only typed.
		$used = -1;
		if ( empty( $pace['has_pace'] ) && false !== $start && $start < $now_ts ) {
			$used = SiteStaffr_Usage_Cycle::minutes_between( $start, $now_ts );
		}
		return SiteStaffr_Usage_Keep_Voice::email_pick( $plans, $pace, $used, $conversations );
	}

	/** trial_pick() by pace alone: the fitting plan's key, the biggest past them all, '' with no pace. */
	public static function plan_for_pace( array $plans, array $pace ) {
		$pick = SiteStaffr_Usage_Keep_Voice::email_pick( $plans, $pace, -1, 0 );
		return $pick['plan'];
	}

	/**
	 * What the trial warning shows: when, what happens, how the agent did so far, and the plan to offer.
	 *
	 * @param array      $cache  The billing cache.
	 * @param array      $due    From trial_due().
	 * @param array      $pick   From trial_pick().
	 * @param array|null $counts From trial_counts(), or null to read them.
	 */
	public static function trial_data( $cache, array $due, array $pick = array(), $counts = null ) {
		$data = array(
			'trigger'       => $due['trigger'],
			'trial_ends_on' => $due['period'],
			// False only when the server says the trial will not land on Free (#551). A cache from before the
			// server said so keeps the old wording rather than telling every trial owner the agent stops.
			'moves_to_free' => ! ( isset( $cache['trial_ends_to_free'] ) && false === $cache['trial_ends_to_free'] ),
			'plans_url'     => SiteStaffr_Free_Plan::plans_url(),
		);
		// The one-tap button's plan and why (#666, #830, sitestaffr-middleware#455). Left out, the server offers Starter.
		$data   = array_merge( $data, SiteStaffr_Agent_Health_Alerts::pick_fields( $pick ) );
		$counts = is_array( $counts ) ? $counts : SiteStaffr_Agent_Health_Alerts::trial_counts( $cache );
		if ( isset( $counts['trial_conversations'] ) ) {
			$data['conversations'] = $counts['trial_conversations'];
			$data['leads']         = $counts['trial_leads'];
		}
		return $data;
	}

	/** What the minutes warning shows: the dates, the plan's minutes, and a button that opens a pack sized to the gap. */
	public static function minutes_data( $cache, array $balance, array $gap ) {
		$plan_key = isset( $cache['plan_name'] ) ? sanitize_key( $cache['plan_name'] ) : '';
		$plans    = SiteStaffr_Usage_Keep_Voice::plans( SiteStaffr_Usage_Manager::plan_quota_table() );
		$included = isset( $plans[ $plan_key ] ) ? (int) $plans[ $plan_key ]['minutes'] : 0;
		return array(
			'trigger'                => self::MINUTES,
			'resets_on'              => $gap['resets_on'],
			'resets_display'         => $gap['resets_display'],
			'runs_out_on'            => $gap['runs_out_on'],
			'voice_minutes_included' => $included,
			// Plan minutes spent; add-on minutes held are not part of "used so far".
			'voice_minutes_used'     => max( 0, min( $included, $included - (int) $balance['included'] ) ),
			'billing_url'            => add_query_arg( 'buy_packs', (int) $gap['packs'], admin_url( 'admin.php?page=sitestaffr-usage' ) ),
		);
	}

	/**
	 * Send one warning once per trigger and period: claimed before the send, given back if it fails.
	 * A failure retries an hour later.
	 */
	private static function send_once( $trigger, $period, array $data ) {
		$sent_name  = self::OPTION_SENT_PREFIX . $trigger;
		$tried_name = self::OPTION_TRIED_PREFIX . $trigger;

		$tried = (int) get_option( $tried_name, 0 );
		if ( $tried > 0 && time() - $tried < 3600 ) {
			return;
		}
		$previous = SiteStaffr_Billing_State::option_in_db( $sent_name );
		if ( $previous === $period || ! SiteStaffr_Billing_State::claim_option_value( $sent_name, $previous, $period ) ) {
			return;
		}
		// Checked again under the claim, from the database: a request that failed and gave the claim
		// back after the first check has started the hour.
		$tried = (int) SiteStaffr_Billing_State::option_in_db( $tried_name );
		if ( $tried > 0 && time() - $tried < 3600 ) {
			SiteStaffr_Billing_State::claim_option_value( $sent_name, $period, $previous );
			return;
		}

		$notifier = new SiteStaffr_Email_Notifications();
		if ( $notifier->send_heads_up( $data ) ) {
			delete_option( $tried_name );
			return;
		}
		SiteStaffr_Billing_State::start_retry_hour( $tried_name );
		SiteStaffr_Billing_State::claim_option_value( $sent_name, $period, $previous );
	}
}
