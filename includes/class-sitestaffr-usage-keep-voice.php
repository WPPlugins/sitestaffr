<?php
/**
 * Usage & Billing, "will your minutes last?" and "Keep voice answering" (plugin #483,
 * approved mockup 2-rev1, 2026-10-20).
 *
 * Display only. Stripe is commercial truth and Firestore entitlement truth: nothing here
 * charges, grants or enforces anything. It reads the balance the billing cache already holds
 * and the minutes this cycle used, and says where the pace ends up. The prorated price of a
 * plan move is never worked out here; the page asks the middleware's upgrade preview for it.
 *
 * Pure functions, no WordPress calls, so the rules can be pinned in a plain `php` test
 * (tests/unit/usage-keep-voice-483-test.php).
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Usage_Keep_Voice {

	/** One add-on pack: 60 voice minutes for $20 (middleware ADDON_CONFIG.minutes_50). */
	const PACK_MINUTES = 60;
	const PACK_PRICE   = 20;

	/** The buy window's stepper runs 1 to 10 packs. */
	const MAX_PACKS = 10;

	/**
	 * The paid plans, smallest first. Prices and minutes are the product's only ones
	 * (Starter $29 / 100, Business $69 / 300, Pro $129 / 600); the middleware is
	 * authoritative and this is display.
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
	 * The price the page says the owner pays (#492): what their subscription really charges when
	 * the middleware sent it, else the plan's list price. A grandfathered subscriber on an older
	 * price would otherwise read today's list price as their own.
	 *
	 * per_month is what the cost per lead divides: a lead cycle is a month, so a yearly amount
	 * counts as a twelfth of itself.
	 *
	 * @param int   $list_price The plan's list price in dollars a month; 0 when nothing is charged (Free, exempt, trial).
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
	 * "About N": small numbers as they are, larger ones to the nearest ten, so the page says
	 * "about 30 short" rather than a false-precise "33".
	 *
	 * @param float|int $n Minutes.
	 * @return int
	 */
	public static function about( $n ) {
		$n = max( 0, (float) $n );
		if ( $n < 20 ) {
			return (int) round( $n );
		}
		return (int) ( round( $n / 10 ) * 10 );
	}

	/**
	 * Where the pace ends up, from the minutes used so far this cycle.
	 *
	 * The rate is minutes used over the time the cycle has run, the same rate the page has
	 * always used for "Runs out around". A cycle with nothing used has no pace.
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
	 * The "Keep voice answering" section: null when it does not show.
	 *
	 * It shows only on an active paid plan, in the current cycle, when the pace runs out
	 * before the reset or the minutes are used up. Never on Free, a trial, a comped site,
	 * past due, unpaid, canceled or an expired trial. It never offers a smaller plan: the
	 * pack, and the next plan up unless the site is already on Pro.
	 *
	 * @param array $in status, plan_key, is_free, is_exempt, is_current, left, pace (from pace()), plans (from plans()).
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
	 * The same day next month, the way Stripe bills a monthly plan started on $ts: the 31st
	 * becomes the last day of a shorter month (Oct 31 renews Nov 30), never the 1st after it,
	 * which is what strtotime( '+1 month' ) gives.
	 *
	 * @param int          $ts Unix time the plan starts.
	 * @param DateTimeZone $tz Zone the day is read in.
	 * @return int
	 */
	public static function next_month_same_day( $ts, DateTimeZone $tz ) {
		$start = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz );
		$first = $start->modify( 'first day of next month' );
		$day   = min( (int) $start->format( 'j' ), (int) $first->format( 't' ) );
		return $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), $day )->getTimestamp();
	}

	/**
	 * Running total of a cycle's daily minutes, one point per day, for the chart.
	 *
	 * @param array<int,int> $daily Minutes per day from the first day of the cycle.
	 * @return array<int,int>
	 */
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
