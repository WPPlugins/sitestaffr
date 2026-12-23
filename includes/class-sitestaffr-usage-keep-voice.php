<?php
/**
 * Usage & Billing: "will your minutes last?" and "Keep voice answering" (#483).
 *
 * Display only: Stripe is commercial truth, Firestore entitlement truth. The prorated price of a plan
 * move comes from the middleware's upgrade preview, never worked out here.
 *
 * Pure functions, no WordPress calls, so tests/unit/usage-keep-voice-483-test.php pins the rules in plain `php`.
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Usage_Keep_Voice {

	/** One add-on pack: 60 voice minutes for $20 (middleware ADDON_CONFIG.minutes_50). */
	const PACK_MINUTES = 60;
	const PACK_PRICE   = 20;

	const MAX_PACKS = 10;

	/** A pace is not trusted before this much of the cycle has passed or this share of the minutes is used (#661). */
	const MIN_PACE_SECONDS = 3 * 86400;
	const MIN_PACE_SHARE   = 0.25;

	/**
	 * The paid plans, smallest first. Display only: the middleware is authoritative.
	 *
	 * @param array<string,int> $quotas Voice minutes per plan (SiteStaffr_Usage_Manager::plan_quota_table()).
	 * @return array<string,array{label:string,price:int,minutes:int,rank:int}>
	 */
	public static function plans( array $quotas = array() ) {
		$plans = array(
			'starter'  => array( 'label' => 'Starter', 'price' => 29, 'minutes' => 100, 'rank' => 1 ),
			'business' => array( 'label' => 'Business', 'price' => 69, 'minutes' => 300, 'rank' => 2 ),
			'pro'      => array( 'label' => 'Pro', 'price' => 129, 'minutes' => 600, 'rank' => 3 ),
		);
		foreach ( $plans as $key => $plan ) {
			if ( isset( $quotas[ $key ] ) && (int) $quotas[ $key ] > 0 ) {
				$plans[ $key ]['minutes'] = (int) $quotas[ $key ];
			}
		}
		return $plans;
	}

	/**
	 * The price the page says the owner pays (#492): the subscription's real charge when the middleware sent
	 * it, else the list price, so a grandfathered subscriber does not read today's list price as theirs.
	 * per_month is what the cost per lead divides; a yearly amount counts as a twelfth.
	 *
	 * @param int   $list_price Dollars a month; 0 when nothing is charged (Free, exempt, trial).
	 * @param array $cache      The billing cache (plan_amount_cents, billing_interval).
	 * @return array{cents:int,amount:string,interval:string,per_month:float,real:bool}
	 */
	public static function paid_price( $list_price, array $cache ) {
		$list_price = max( 0, (int) $list_price );
		$cents      = $list_price * 100;
		$interval   = 'month';
		$real       = false;
		// Both or neither: an amount whose term is unknown could be a year's, and "$690 a month"
		// would be worse than the list price.
		$known_interval = isset( $cache['billing_interval'] ) && in_array( $cache['billing_interval'], array( 'month', 'year' ), true );
		// A scheduled downgrade moves the Stripe item to the lower plan's price at once, while the
		// plan stays the higher one until renewal: that amount is not what this period costs.
		$downgrading = ! empty( $cache['scheduled_downgrade_plan'] );
		if ( $list_price > 0 && $known_interval && ! $downgrading && isset( $cache['plan_amount_cents'] ) && is_int( $cache['plan_amount_cents'] ) && $cache['plan_amount_cents'] >= 0 ) {
			$cents    = $cache['plan_amount_cents'];
			$interval = $cache['billing_interval'];
			$real     = true;
		}
		return array(
			'cents'     => $cents,
			'amount'    => 0 === $cents % 100 ? number_format( $cents / 100 ) : number_format( $cents / 100, 2 ),
			'interval'  => $interval,
			'per_month' => ( 'year' === $interval ? $cents / 12 : $cents ) / 100,
			'real'      => $real,
		);
	}

	/**
	 * The smallest plan that holds a month at this pace: the trial plan bar's "Pro covers your pace",
	 * and the plan the trial-ending emails offer (#666). Null with no pace, or a pace no plan holds.
	 *
	 * @param array $plans plans(), smallest first.
	 * @param array $pace  pace().
	 * @return array{key:string,label:string,price:int,minutes:int,rank:int}|null
	 */
	public static function pace_fit_plan( array $plans, array $pace ) {
		if ( empty( $pace['has_pace'] ) ) {
			return null;
		}
		foreach ( $plans as $key => $plan ) {
			if ( (int) $plan['minutes'] >= (int) $pace['month'] ) {
				return array( 'key' => $key ) + $plan;
			}
		}
		return null;
	}

	/**
	 * The plan a trial email's pay button offers, and why (#666, #830): the plan that holds the voice
	 * pace ('pace'), the biggest when none does, since the email must name one; Starter when visitors
	 * only typed ('typed'); otherwise none, and the server offers Starter without saying why.
	 *
	 * @param array $plans         plans(), smallest first.
	 * @param array $pace          pace() or trial_pace().
	 * @param int   $voice_used    Voice minutes the trial used, or -1 when unknown.
	 * @param int   $conversations Conversations the trial had.
	 * @return array{plan:string,fit:string}
	 */
	public static function email_pick( array $plans, array $pace, $voice_used, $conversations ) {
		if ( ! empty( $pace['has_pace'] ) && ! empty( $plans ) ) {
			$fit  = self::pace_fit_plan( $plans, $pace );
			$keys = array_keys( $plans );
			return array(
				'plan' => null !== $fit ? $fit['key'] : (string) end( $keys ),
				'fit'  => 'pace',
			);
		}
		if ( 0 === (int) $voice_used && (int) $conversations > 0 && isset( $plans['starter'] ) ) {
			return array( 'plan' => 'starter', 'fit' => 'typed' );
		}
		return array( 'plan' => '', 'fit' => '' );
	}

	/**
	 * A finished trial's voice use as a month's pace, for the emails sent after it ends (#830).
	 *
	 * @param int $used     Voice minutes the trial used.
	 * @param int $start_ts The trial's start.
	 * @param int $end_ts   The trial's end.
	 * @return array{has_pace:bool,month:int}
	 */
	public static function trial_pace( $used, $start_ts, $end_ts ) {
		$length = (int) $end_ts - (int) $start_ts;
		$used   = max( 0, (int) $used );
		if ( $used <= 0 || $length < self::MIN_PACE_SECONDS ) {
			return array( 'has_pace' => false, 'month' => 0 );
		}
		return array( 'has_pace' => true, 'month' => (int) round( $used * 30 * 86400 / $length ) );
	}

	/** "About N": small numbers as they are, larger ones to the nearest ten, to avoid false precision. */
	public static function about( $n ) {
		$n = max( 0, (float) $n );
		if ( $n < 20 ) {
			return (int) round( $n );
		}
		return (int) ( round( $n / 10 ) * 10 );
	}

	/**
	 * Where the pace ends up. The rate is minutes used over time elapsed, as for "Runs out around"; nothing used means no pace.
	 * Neither does too little evidence: one long call in the first hours of a cycle would project a run-out within a day
	 * and spend the month's one heads-up email, so the rate counts only once MIN_PACE_SECONDS have passed or
	 * MIN_PACE_SHARE of the minutes (used plus left) are used (#661). Every reader of pace() gets that one answer.
	 *
	 * @param array $in used, left, start_ts, end_ts (the reset), now_ts.
	 * @return array{has_pace:bool,per_day:float,month:int,need:float,runs_out_ts:?int,short:bool,shortfall:int}
	 */
	public static function pace( array $in ) {
		$used     = max( 0, (int) $in['used'] );
		$left     = max( 0, (int) $in['left'] );
		$start_ts = (int) $in['start_ts'];
		$end_ts   = (int) $in['end_ts'];
		$now_ts   = (int) $in['now_ts'];

		$span    = max( 1, $end_ts - $start_ts );
		$elapsed = min( $span, max( 1, $now_ts - $start_ts ) );
		$rate    = $used > 0 ? (float) $used / (float) $elapsed : 0.0;
		if ( $elapsed < self::MIN_PACE_SECONDS && $used < self::MIN_PACE_SHARE * ( $used + $left ) ) {
			$rate = 0.0;
		}

		$remaining   = max( 0, $end_ts - $now_ts );
		$need        = $rate * $remaining;
		$runs_out_ts = ( $rate > 0 && $left > 0 ) ? $now_ts + (int) round( $left / $rate ) : null;
		$short       = null !== $runs_out_ts && $runs_out_ts < $end_ts;

		return array(
			'has_pace'    => $rate > 0,
			'per_day'     => $rate * 86400,
			'month'       => (int) round( $rate * $span ),
			'need'        => $need,
			'runs_out_ts' => $runs_out_ts,
			'short'       => $short,
			// Minutes the rest of the cycle needs beyond what is left. Counts add-on minutes held.
			'shortfall'   => (int) max( 0, ceil( $need - $left ) ),
		);
	}

	/**
	 * Voice minutes block state: 'out' when used up, 'short' (amber) when the pace runs out before the reset,
	 * else 'ok'. The Dashboard reads the same pace() (#501), so the screens cannot disagree.
	 *
	 * @param array $in left, pace, metered, payment_due (that warning shows instead of the amber).
	 * @return string 'ok', 'short' or 'out'.
	 */
	public static function minutes_state( array $in ) {
		if ( empty( $in['metered'] ) ) {
			return 'ok';
		}
		if ( 0 === max( 0, (int) $in['left'] ) ) {
			return 'out';
		}
		if ( ! empty( $in['pace']['short'] ) && empty( $in['payment_due'] ) ) {
			return 'short';
		}
		return 'ok';
	}

	/**
	 * The "Keep voice answering" section, null when it does not show: only on an active paid plan, current
	 * cycle, when the pace runs out before the reset or the minutes are used up. Never offers a smaller plan.
	 *
	 * @param array $in status, plan_key, is_free, is_exempt, is_current, left, pace, plans.
	 * @return array|null
	 */
	public static function offer( array $in ) {
		$plans    = isset( $in['plans'] ) ? (array) $in['plans'] : self::plans();
		$plan_key = isset( $in['plan_key'] ) ? (string) $in['plan_key'] : '';
		$left     = max( 0, (int) $in['left'] );
		$pace     = $in['pace'];

		if ( empty( $in['is_current'] ) || ! empty( $in['is_free'] ) || ! empty( $in['is_exempt'] ) ) {
			return null;
		}
		if ( 'active' !== ( isset( $in['status'] ) ? (string) $in['status'] : '' ) || ! isset( $plans[ $plan_key ] ) ) {
			return null;
		}

		$used_up = 0 === $left;
		if ( ! $used_up && empty( $pace['short'] ) ) {
			return null;
		}

		$shortfall = (int) $pace['shortfall'];
		$packs     = (int) min( self::MAX_PACKS, max( 1, (int) ceil( $shortfall / self::PACK_MINUTES ) ) );
		$minutes   = $packs * self::PACK_MINUTES;
		// "Lasts until your reset" only when the pace is known and the packs cover it.
		$lasts = ! empty( $pace['has_pace'] ) && $minutes >= $shortfall;

		$next = null;
		$rank = (int) $plans[ $plan_key ]['rank'];
		foreach ( $plans as $key => $plan ) {
			if ( (int) $plan['rank'] === $rank + 1 ) {
				$next = array(
					'key'     => $key,
					'label'   => $plan['label'],
					'price'   => (int) $plan['price'],
					'minutes' => (int) $plan['minutes'],
					// "Covers every month" only when the plan holds a whole month at this pace.
					'covers'  => ! empty( $pace['has_pace'] ) && (int) $plan['minutes'] >= (int) $pace['month'],
				);
				break;
			}
		}

		return array(
			'used_up'      => $used_up,
			'shortfall'    => $shortfall,
			'packs'        => $packs,
			'pack_minutes' => $minutes,
			'pack_price'   => $packs * self::PACK_PRICE,
			'lasts'        => $lasts,
			'spare'        => $lasts ? $minutes - $shortfall : 0,
			'month'        => (int) $pace['month'],
			'runs_out_ts'  => $pace['runs_out_ts'],
			'next'         => $next,
		);
	}

	/**
	 * The one plan a site may move up to (#592 round 6, 1-rev1): the next plan up, on an active paid plan.
	 * Null on the top plan, a trial, Free, a comped site, any status but active (canceled, past due,
	 * unpaid, trial ended), or while a downgrade is scheduled. The plan card and the upgrade endpoints
	 * both ask this, so the server cannot be steered to a plan the page would not offer.
	 *
	 * Also null on a yearly plan: the move checks out a monthly plan and the credit for the unused
	 * year is capped at one month of the new plan, so a yearly subscriber would lose prepaid money
	 * (security review, #599). And null while the plan is set to cancel at the period end: a move
	 * starts a new subscription and would quietly undo the owner's cancellation.
	 *
	 * @param array $in status, plan_key, is_free, is_exempt, downgrading, yearly, canceling, plans.
	 * @return array{key:string,label:string,price:int,minutes:int}|null
	 */
	public static function move_up_plan( array $in ) {
		$plans    = isset( $in['plans'] ) ? (array) $in['plans'] : self::plans();
		$plan_key = isset( $in['plan_key'] ) ? (string) $in['plan_key'] : '';
		if ( ! empty( $in['is_free'] ) || ! empty( $in['is_exempt'] ) || ! empty( $in['downgrading'] ) || ! empty( $in['yearly'] ) || ! empty( $in['canceling'] ) ) {
			return null;
		}
		if ( 'active' !== ( isset( $in['status'] ) ? (string) $in['status'] : '' ) || ! isset( $plans[ $plan_key ] ) ) {
			return null;
		}
		$rank = (int) $plans[ $plan_key ]['rank'];
		foreach ( $plans as $key => $plan ) {
			if ( (int) $plan['rank'] === $rank + 1 ) {
				return array(
					'key'     => (string) $key,
					'label'   => (string) $plan['label'],
					'price'   => (int) $plan['price'],
					'minutes' => (int) $plan['minutes'],
				);
			}
		}
		return null;
	}

	/**
	 * move_up_plan() fed straight from the billing cache: the one reading of the cache the plan card
	 * and both upgrade endpoints share, so the button cannot show where the endpoints would refuse
	 * (#663). A missing or partial cache reads as empty, never as active/starter, so no button shows
	 * until the middleware has sent the status and the plan.
	 *
	 * @param array $cache       The billing cache (SiteStaffr_Billing_State::get_cache()).
	 * @param array $plans       plans() with the site's quotas.
	 * @param bool  $downgrading A downgrade is scheduled (the plan card only; the endpoints let it through).
	 * @return array{key:string,label:string,price:int,minutes:int}|null
	 */
	public static function move_up_plan_from_cache( array $cache, array $plans, $downgrading = false ) {
		$billing = class_exists( 'SiteStaffr_Billing_State' );
		$clean   = static function ( $field ) use ( $cache ) {
			return isset( $cache[ $field ] ) && is_scalar( $cache[ $field ] ) ? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $cache[ $field ] ) ) : '';
		};
		return self::move_up_plan(
			array(
				'status'      => $clean( 'subscription_status' ),
				'plan_key'    => $clean( 'plan_name' ),
				'is_free'     => $billing && SiteStaffr_Billing_State::is_free_plan( $cache ),
				'is_exempt'   => $billing && SiteStaffr_Billing_State::is_exempt( $cache ),
				'yearly'      => isset( $cache['billing_interval'] ) && 'year' === $cache['billing_interval'],
				'canceling'   => ! empty( $cache['cancel_at_period_end'] ),
				'downgrading' => (bool) $downgrading,
				'plans'       => $plans,
			)
		);
	}

	/** Same day next month as Stripe bills it (Oct 31 renews Nov 30), not the 1st after, which strtotime( '+1 month' ) gives. */
	public static function next_month_same_day( $ts, DateTimeZone $tz ) {
		$start = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz );
		$first = $start->modify( 'first day of next month' );
		$day   = min( (int) $start->format( 'j' ), (int) $first->format( 't' ) );
		return $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), $day )->getTimestamp();
	}

	/** Running total of a cycle's daily minutes, for the chart. */
	public static function cumulative( array $daily ) {
		$out = array();
		$sum = 0;
		foreach ( array_values( $daily ) as $value ) {
			$sum  += max( 0, (int) $value );
			$out[] = $sum;
		}
		return $out;
	}
}
