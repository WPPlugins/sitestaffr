<?php
/**
 * Billing-cycle window + usage totals — the single definition shared by the
 * Usage & Billing screen and the shareable usage report.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class SiteStaffr_Usage_Cycle {

	/** Current cycle bounds, before any historical offset. */
	public static function get_base_window() {
		$billing_cache = array();
		if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
			$cache = SiteStaffr_Billing_State::get_cache();
			if ( is_array( $cache ) ) {
				$billing_cache = $cache;
			}
		}
		$balance_option = get_option( 'sitestaffr_minute_balance', array() );
		$status_key     = isset( $billing_cache['subscription_status'] ) ? sanitize_key( $billing_cache['subscription_status'] ) : 'active';

		// Cycle start — subscription period start wins; the rest are fallbacks.
		$start_raw = '';
		if ( ! empty( $billing_cache['subscription_current_period_start'] ) ) {
			$start_raw = $billing_cache['subscription_current_period_start'];
		} elseif ( ! empty( $billing_cache['trial_started_at'] ) ) {
			$start_raw = $billing_cache['trial_started_at'];
		} elseif ( ! empty( $billing_cache['subscription_current_period_end'] ) && strtotime( $billing_cache['subscription_current_period_end'] ) ) {
			// No payload carries the period start, so live monthly plans start here. Clamped (#601):
			// strtotime( '-1 month' ) made a Mar 31 period end start on Mar 3, not Feb 28.
			$start_raw = gmdate( 'Y-m-d H:i:s', self::months_back( (int) strtotime( $billing_cache['subscription_current_period_end'] ), 1 ) );
		} elseif ( isset( $balance_option['last_reset_date'] ) && false !== self::site_ts( $balance_option['last_reset_date'] . ' 00:00:00' ) ) {
			// Written with current_time(): the site's wall clock, not UTC.
			$start_raw = gmdate( 'Y-m-d H:i:s', (int) self::site_ts( $balance_option['last_reset_date'] . ' 00:00:00' ) );
		} else {
			$start_raw = gmdate( 'Y-m-d H:i:s', self::calendar_month( time(), 0 )['start_ts'] );
		}

		// A Free site's month is the middleware's Free month: it ends when the 50-conversation count resets.
		$free_reset_ts = false;
		if ( 'free' === $status_key && empty( $billing_cache['exempt_from_usage_limits'] ) && ! empty( $billing_cache['free_period_resets_at'] ) ) {
			$free_reset_ts = strtotime( (string) $billing_cache['free_period_resets_at'] );
			if ( false !== $free_reset_ts ) {
				$start_raw = gmdate( 'Y-m-d H:i:s', self::months_back( $free_reset_ts, 1 ) );
			}
		}

		$start_ts = strtotime( $start_raw );
		if ( false === $start_ts ) {
			$start_ts = self::calendar_month( time(), 0 )['start_ts'];
		}

		$end_raw = '';
		if ( false !== $free_reset_ts ) {
			$end_raw = gmdate( 'Y-m-d H:i:s', $free_reset_ts );
		} elseif ( ! empty( $billing_cache['subscription_current_period_end'] ) ) {
			$end_raw = $billing_cache['subscription_current_period_end'];
		} elseif ( 'trial_active' === $status_key && ! empty( $billing_cache['trial_expires_at'] ) ) {
			$end_raw = $billing_cache['trial_expires_at'];
		}
		$end_ts = ! empty( $end_raw ) ? strtotime( $end_raw ) : false;
		if ( false === $end_ts || $end_ts < $start_ts ) {
			$end_ts = time();
		}

		/*
		 * Yearly plans and comped sites see calendar months (#593). The Stripe period of a yearly
		 * plan is a whole year, and a comped site's window ran from its trial start to today
		 * ("Jun 30 to Oct 26"), so every figure piled up months of data as one "period". Monthly
		 * paid plans keep their Stripe cycle; voice minutes still reset on the plan's own clock.
		 */
		if ( self::uses_calendar_months( $billing_cache, (int) $start_ts, (int) $end_ts, false !== $free_reset_ts ) ) {
			$month = self::calendar_month( time(), 0 );
			return array(
				'start_ts' => $month['start_ts'],
				'end_ts'   => $month['end_ts'],
				'calendar' => true,
			);
		}

		/*
		 * A billing cycle is monthly, or annual at the outside. Anything longer means the
		 * cached subscription_current_period_end is not a period end.
		 *
		 * ⚠️ A bogus period end (e.g. 2029) used verbatim made every figure aggregate years
		 * while claiming to be one cycle. Roll the subscription's own anchor day forward
		 * month by month to the cycle containing today, keeping the real renewal day.
		 */
		$max_span_seconds = 400 * DAY_IN_SECONDS;
		if ( ( $end_ts - $start_ts ) > $max_span_seconds ) {
			$now_ts      = time();
			$cycle_start = $start_ts;
			// Bounded so a nonsense anchor cannot spin: 600 months is 50 years.
			for ( $i = 0; $i < 600; $i++ ) {
				$next = strtotime( '+1 month', $cycle_start );
				if ( false === $next || $next > $now_ts ) {
					break;
				}
				$cycle_start = $next;
			}
			$start_ts = $cycle_start;
			$next_end = strtotime( '+1 month', $cycle_start );
			$end_ts   = ( false === $next_end ) ? $now_ts : $next_end;
		}

		return array(
			'start_ts' => (int) $start_ts,
			'end_ts'   => (int) $end_ts,
			'calendar' => false,
		);
	}

	/**
	 * Whether the page counts calendar months instead of the billing period (#593): a comped site,
	 * a yearly plan, or a period longer than a month (a yearly plan whose interval the cache does
	 * not carry, or a window that fell back to running up to today). A Free site keeps its Free
	 * month, a monthly plan its Stripe cycle. A span past 400 days is a bogus period end on a
	 * monthly plan, which the caller rolls forward on the plan's own renewal day instead.
	 *
	 * @param array $cache     The billing cache.
	 * @param int   $start_ts  The period start the cache gave.
	 * @param int   $end_ts    The period end the cache gave (today when it gave none).
	 * @param bool  $free_month Whether the window is the middleware's Free month.
	 */
	public static function uses_calendar_months( array $cache, $start_ts, $end_ts, $free_month ) {
		if ( $free_month ) {
			return false;
		}
		if ( isset( $cache['exempt_from_usage_limits'] ) && true === $cache['exempt_from_usage_limits'] ) {
			return true;
		}
		if ( isset( $cache['billing_interval'] ) && 'year' === $cache['billing_interval'] ) {
			return true;
		}
		$span = (int) $end_ts - (int) $start_ts;
		return $span > 40 * DAY_IN_SECONDS && $span <= 400 * DAY_IN_SECONDS;
	}

	/**
	 * A calendar month in the page's display zone (Eastern), $offset months before the one holding $now_ts.
	 *
	 * @return array{start_ts:int,end_ts:int}
	 */
	public static function calendar_month( $now_ts, $offset ) {
		$tz    = new DateTimeZone( 'America/New_York' );
		$first = ( new DateTimeImmutable( '@' . (int) $now_ts ) )->setTimezone( $tz )->modify( 'first day of this month' )->setTime( 0, 0 );
		if ( (int) $offset > 0 ) {
			$first = $first->modify( '-' . (int) $offset . ' months' );
		}
		return array(
			'start_ts' => $first->getTimestamp(),
			'end_ts'   => $first->modify( 'first day of next month' )->getTimestamp(),
		);
	}

	/**
	 * When a yearly plan's voice minutes next come back. The middleware refills them monthly on the
	 * day of the month the subscription started (its entitlement clock, UTC), clamped to short
	 * months, so this walks that day forward from the period start to the first one after now.
	 * 0 when the plan is not yearly or the start is unknown: the caller keeps the period end.
	 *
	 * @param array $cache  The billing cache.
	 * @param int   $now_ts Now.
	 */
	public static function monthly_reset_ts( array $cache, $now_ts ) {
		$allowance = self::allowance_month( $cache, $now_ts );
		return null === $allowance ? 0 : $allowance['end_ts'];
	}

	/**
	 * A minutes reset, printed as the day the plan counts it on (#662). The middleware refills a yearly
	 * plan at 00:00 UTC on its anchor day, which is the evening before in Eastern time, so a reset
	 * that falls exactly on midnight UTC prints as its UTC calendar day. Any other moment (a monthly
	 * plan's Stripe period end, a start-of-period fallback) prints in the display zone as before.
	 *
	 * @param int          $ts     The reset moment.
	 * @param string       $format A date() format.
	 * @param DateTimeZone $tz     The display zone.
	 */
	public static function reset_date( $ts, $format, DateTimeZone $tz ) {
		return wp_date( $format, (int) $ts, 0 === (int) $ts % DAY_IN_SECONDS ? new DateTimeZone( 'UTC' ) : $tz );
	}

	/**
	 * A yearly plan's current allowance month (#601): from the last time its voice minutes came back
	 * to the next. "Left" is the balance since that refill, so "used" and the pace have to be counted
	 * over the same span or the two do not add up. Null when the plan is not yearly or the start is
	 * unknown.
	 *
	 * @param array $cache  The billing cache.
	 * @param int   $now_ts Now.
	 * @return array{start_ts:int,end_ts:int}|null
	 */
	public static function allowance_month( array $cache, $now_ts ) {
		if ( ! isset( $cache['billing_interval'] ) || 'year' !== $cache['billing_interval'] ) {
			return null;
		}
		/*
		 * The middleware's own refill month wins: it refills at midnight UTC on its anchor day, which
		 * is not always the period start's day or time. The payloads never carried the period start,
		 * so without this the fallback below never ran on a live site. A month the cache holds that
		 * has already ended (a pull that failed after the refill) rolls on to the next on the same
		 * anchor day, rather than dropping the page back to the year's end and an amber pace.
		 */
		if ( class_exists( 'SiteStaffr_Billing_State' ) ) {
			$refill = SiteStaffr_Billing_State::entitlement_fields( $cache );
			if ( null !== $refill['entitlement_period_start'] ) {
				$from = (int) strtotime( $refill['entitlement_period_start'] );
				$to   = (int) strtotime( $refill['entitlement_period_end'] );
				// At most one end is clamped to a short month, so the later day is the anchor.
				$anchor = max( (int) gmdate( 'j', $from ), (int) gmdate( 'j', $to ) );
				for ( $i = 0; $i < 2 && (int) $now_ts >= $to; $i++ ) {
					$next = ( new DateTimeImmutable( '@' . $to ) )->setTimezone( new DateTimeZone( 'UTC' ) )->modify( 'first day of next month' );
					$from = $to;
					$to   = $next->setDate( (int) $next->format( 'Y' ), (int) $next->format( 'n' ), min( $anchor, (int) $next->format( 't' ) ) )->setTime( 0, 0 )->getTimestamp();
				}
				return ( $from <= (int) $now_ts && (int) $now_ts < $to ) ? array( 'start_ts' => $from, 'end_ts' => $to ) : null;
			}
		}
		if ( empty( $cache['subscription_current_period_start'] ) ) {
			return null;
		}
		$start_ts = strtotime( (string) $cache['subscription_current_period_start'] );
		if ( false === $start_ts ) {
			return null;
		}
		$utc    = new DateTimeZone( 'UTC' );
		$start  = ( new DateTimeImmutable( '@' . $start_ts ) )->setTimezone( $utc );
		$anchor = (int) $start->format( 'j' );
		$month  = $start->modify( 'first day of this month' );
		$prev   = $start_ts;
		// Bounded: thirteen months covers a whole yearly term.
		for ( $i = 1; $i <= 13; $i++ ) {
			$first = $month->modify( '+' . $i . ' months' );
			$day   = min( $anchor, (int) $first->format( 't' ) );
			$ts    = $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), $day )->setTime( (int) $start->format( 'G' ), (int) $start->format( 'i' ), (int) $start->format( 's' ) )->getTimestamp();
			if ( $ts > (int) $now_ts ) {
				return array(
					'start_ts' => (int) $prev,
					'end_ts'   => (int) $ts,
				);
			}
			$prev = $ts;
		}
		return null;
	}

	/**
	 * Voice minutes used between two moments, counted as Usage & Billing counts them.
	 *
	 * @param int $from_ts From.
	 * @param int $to_ts   To.
	 */
	public static function minutes_between( $from_ts, $to_ts ) {
		$stats = SiteStaffr_Usage_Manager::get_instance()->get_usage_stats( self::site_dt( $from_ts ), self::site_dt( $to_ts ) );
		return ( isset( $stats['included_used'] ) ? (int) $stats['included_used'] : 0 ) + ( isset( $stats['purchased_used'] ) ? (int) $stats['purchased_used'] : 0 );
	}

	/**
	 * An instant on the site's wall clock (#601), the way conversation rows write created_at
	 * (current_time( 'mysql' )). Every window edge goes through here before it meets a query:
	 * a UTC string against site-local rows moved the 1st by the site's UTC offset.
	 *
	 * @param int $ts An instant.
	 */
	public static function site_dt( $ts ) {
		return wp_date( 'Y-m-d H:i:s', (int) $ts, wp_timezone() );
	}

	/**
	 * A site wall-clock time (a created_at value) as an instant, or false when it does not read.
	 *
	 * @param string $dt Like "2026-10-31 23:30:00", in the site's time zone.
	 * @return int|false
	 */
	public static function site_ts( $dt ) {
		$dt = trim( (string) $dt );
		if ( '' === $dt ) {
			return false;
		}
		try {
			return ( new DateTimeImmutable( $dt, wp_timezone() ) )->getTimestamp();
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * The cycle offset (0 = current) whose window holds an instant, for the cycle arrows: the same
	 * windows get_window() returns, so an arrow never lands on a cycle the conversation is not in.
	 *
	 * @param int   $ts     The instant.
	 * @param array $base   From get_base_window().
	 * @param int   $now_ts Now.
	 */
	public static function offset_of( $ts, array $base, $now_ts ) {
		$tz     = new DateTimeZone( 'America/New_York' );
		$offset = ( (int) wp_date( 'Y', $base['start_ts'], $tz ) - (int) wp_date( 'Y', $ts, $tz ) ) * 12;
		$offset = max( 0, $offset + (int) wp_date( 'n', $base['start_ts'], $tz ) - (int) wp_date( 'n', $ts, $tz ) );
		// The month count is a guess a cycle either way; step to the cycle that holds it (bounded).
		for ( $i = 0; $i < 3 && self::bounds( $base, $offset, $now_ts )['start_ts'] > (int) $ts; $i++ ) {
			$offset++;
		}
		for ( $i = 0; $i < 3 && $offset > 0 && (int) $ts >= self::bounds( $base, $offset, $now_ts )['end_ts']; $i++ ) {
			$offset--;
		}
		return $offset;
	}

	/**
	 * A cycle's start and end by historical offset: whole display-zone months on the calendar, the
	 * billing cycle stepped back a month at a time otherwise.
	 *
	 * @param array $base   From get_base_window().
	 * @param int   $offset 0 = the current cycle.
	 * @param int   $now_ts Now.
	 * @return array{start_ts:int,end_ts:int}
	 */
	private static function bounds( array $base, $offset, $now_ts ) {
		if ( ! empty( $base['calendar'] ) ) {
			// Whole months counted in the display zone, so a daylight-saving change cannot shift the 1st.
			return self::calendar_month( $now_ts, $offset );
		}
		// Each past cycle ends where the newer one starts, so the cycles meet with no gap.
		$start_ts = self::months_back( (int) $base['start_ts'], (int) $offset );
		$end_ts   = 0 === (int) $offset ? (int) $base['end_ts'] : self::months_back( (int) $base['start_ts'], (int) $offset - 1 );
		if ( $end_ts < $start_ts ) {
			$end_ts = $start_ts;
		}
		return array(
			'start_ts' => $start_ts,
			'end_ts'   => $end_ts,
		);
	}

	/**
	 * The same day and time $months months earlier (UTC, Stripe's clock), clamped to short months:
	 * a cycle on the 31st steps back to Feb 28, then Jan 31. strtotime( '-1 month' ) overflowed
	 * instead (Mar 31 to "Feb 31", which is Mar 3), leaving cycles that overlapped or skipped days.
	 *
	 * @param int $ts     An instant.
	 * @param int $months How many months back.
	 */
	private static function months_back( $ts, $months ) {
		$at    = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( new DateTimeZone( 'UTC' ) );
		$first = $at->modify( 'first day of this month' )->modify( '-' . max( 0, (int) $months ) . ' months' );
		$day   = min( (int) $at->format( 'j' ), (int) $first->format( 't' ) );
		return $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), $day )->setTime( (int) $at->format( 'G' ), (int) $at->format( 'i' ), (int) $at->format( 's' ) )->getTimestamp();
	}

	/**
	 * Cycle window by historical offset (0 = current). query_end_dt is clamped to now
	 * for the current cycle.
	 *
	 * The *_ts edges are instants; the *_dt edges are the same instants on the site's wall clock,
	 * the clock created_at is written on (#601). They used to go out as UTC strings, so on a site
	 * west of UTC the first hours of the 1st counted in the month before.
	 */
	public static function get_window( $offset = 0 ) {
		return self::window_for( self::get_base_window(), $offset, time() );
	}

	/**
	 * get_window() over a given base and clock (tests pass both).
	 *
	 * @param array $base   From get_base_window().
	 * @param int   $offset 0 = the current cycle.
	 * @param int   $now_ts Now.
	 */
	public static function window_for( array $base, $offset, $now_ts ) {
		$offset   = max( 0, (int) $offset );
		$bounds   = self::bounds( $base, $offset, $now_ts );
		$start_ts = $bounds['start_ts'];
		$end_ts   = $bounds['end_ts'];

		// The current cycle is only complete up to now; past cycles are whole.
		$query_end_ts = ( 0 === $offset ) ? min( $end_ts, (int) $now_ts ) : $end_ts;
		if ( $query_end_ts < $start_ts ) {
			$query_end_ts = $start_ts;
		}

		$tz = new DateTimeZone( 'America/New_York' );
		return array(
			'offset'       => $offset,
			'calendar'     => ! empty( $base['calendar'] ),
			'start_ts'     => (int) $start_ts,
			'end_ts'       => (int) $end_ts,
			'query_end_ts' => (int) $query_end_ts,
			'start_dt'     => self::site_dt( $start_ts ),
			'end_dt'       => self::site_dt( $end_ts ),
			'query_end_dt' => self::site_dt( $query_end_ts ),
			'label'        => wp_date( 'M j', $start_ts, $tz ) . ' – ' . wp_date( 'M j, Y', $end_ts, $tz ),
		);
	}

	/**
	 * The current cycle's voice pace, computed as Usage & Billing does so the Dashboard
	 * agrees with it. Measured from the cycle start, not the first conversation (that
	 * made a site that got going mid-cycle look twice as fast as it was).
	 *
	 * @param int $left     Voice minutes left (plan plus add-ons).
	 * @param int $reset_ts When the minutes reset, or the trial ends; 0 or past = unknown.
	 * @param int $now_ts   Now.
	 */
	public static function current_pace( $left, $reset_ts, $now_ts ) {
		require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-keep-voice.php';

		// A yearly plan's minutes come back monthly on its own day: pace that month, not the calendar's (#601).
		$cache     = class_exists( 'SiteStaffr_Billing_State' ) ? SiteStaffr_Billing_State::get_cache() : array();
		$allowance = self::allowance_month( is_array( $cache ) ? $cache : array(), $now_ts );
		if ( null !== $allowance ) {
			$start_ts = $allowance['start_ts'];
			$end_ts   = $allowance['end_ts'];
		} else {
			$window   = self::get_window( 0 );
			$start_ts = (int) $window['start_ts'];
			$end_ts   = (int) $reset_ts > (int) $now_ts ? (int) $reset_ts : (int) $window['end_ts'];
		}

		return SiteStaffr_Usage_Keep_Voice::pace(
			array(
				'used'     => self::minutes_between( $start_ts, $now_ts ),
				'left'     => (int) $left,
				'start_ts' => (int) $start_ts,
				'end_ts'   => (int) $end_ts,
				'now_ts'   => (int) $now_ts,
			)
		);
	}

	/**
	 * Usage totals for a cycle. Minutes are billing truth (what was deducted), not call duration.
	 *
	 * @param int  $offset 0 = the current cycle.
	 * @param bool $detail False for the totals alone: the cycle before only feeds "8 more than all
	 *                     of September", so its day rows, after hours and top pages are not read.
	 */
	public static function get_stats( $offset = 0, $detail = true ) {
		require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-summary.php';

		$window   = self::get_window( $offset );
		$start_dt = $window['start_dt'];
		$end_dt   = $window['query_end_dt'];

		$query_service = new SiteStaffr_Admin_View_Query_Service();
		$counts        = $query_service->get_dashboard_period_counts( $start_dt, $end_dt );

		$usage_manager  = SiteStaffr_Usage_Manager::get_instance();
		$usage_stats    = $usage_manager->get_usage_stats( $start_dt, $end_dt );
		$included_used  = isset( $usage_stats['included_used'] ) ? (int) $usage_stats['included_used'] : 0;
		$purchased_used = isset( $usage_stats['purchased_used'] ) ? (int) $usage_stats['purchased_used'] : 0;

		$conversations = isset( $counts['total_calls'] ) ? (int) $counts['total_calls'] : 0;
		$billable      = isset( $counts['billable_calls'] ) ? (int) $counts['billable_calls'] : 0;

		$stats = array(
			'window'         => $window,
			'conversations'  => $conversations,
			'billable'       => $billable,
			'filtered'       => max( 0, $conversations - $billable ),
			'leads'          => SiteStaffr_Leads::get_lead_count_between( $start_dt, $end_dt ),
			'included_used'  => $included_used,
			'purchased_used' => $purchased_used,
			'minutes_used'   => $included_used + $purchased_used,
			'avg_seconds'    => (float) $query_service->get_average_call_duration_seconds_for_period( $start_dt, $end_dt ),
			'voice'          => isset( $counts['voice_calls'] ) ? (int) $counts['voice_calls'] : 0,
			'text'           => isset( $counts['text_calls'] ) ? (int) $counts['text_calls'] : 0,
			'daily_minutes'  => array(),
			'daily_volume'   => array(),
			'daily_leads'    => array(),
			'hours_state'    => '',
			'after_hours'    => array(
				'total'             => $conversations,
				'after_hours'       => 0,
				'after_hours_leads' => 0,
				'after_hours_pct'   => 0,
			),
			'top_pages'      => array(),
		);
		if ( ! $detail ) {
			return $stats;
		}

		$hours_schedule         = SiteStaffr_Business_Hours::get_schedule();
		$stats['hours_state']   = SiteStaffr_Business_Hours::get_state();
		// Only a configured schedule has an "after hours"; the summary drops it otherwise.
		if ( 'configured' === $stats['hours_state'] ) {
			$stats['after_hours'] = $query_service->get_after_hours_stats( $start_dt, $end_dt, is_array( $hours_schedule ) ? $hours_schedule : array() );
		}
		// By the site's quarter hour, then counted on the Eastern day the page names (#601).
		$site_tz                = wp_timezone();
		$day_tz                 = new DateTimeZone( 'America/New_York' );
		$stats['daily_minutes'] = SiteStaffr_Usage_Summary::by_day( $query_service->get_daily_minutes_rows( $start_dt, $end_dt, true ), $site_tz, $day_tz );
		$stats['daily_volume']  = SiteStaffr_Usage_Summary::by_day( $query_service->get_daily_conversation_rows( $start_dt, $end_dt, null, true ), $site_tz, $day_tz );
		$stats['daily_leads']   = SiteStaffr_Usage_Summary::by_day( $query_service->get_daily_lead_rows( $start_dt, $end_dt, true ), $site_tz, $day_tz );
		$stats['top_pages']     = SiteStaffr_Usage_Summary::name_pages( $query_service->get_top_source_pages( $start_dt, $end_dt, 8 ), self::site_names(), array( __CLASS__, 'post_title_at' ) );
		return $stats;
	}

	/**
	 * Where conversations started (#592 round 7, 5-rev2) over one window: the widget, each button by
	 * name, and the owner's buttons with none yet. The page and the shared report both read this (#605).
	 *
	 * @param string $start_dt Window start, on the site's clock.
	 * @param string $end_dt   Window query end, on the site's clock.
	 * @return array From SiteStaffr_Usage_Summary::sources().
	 */
	public static function sources( $start_dt, $end_dt ) {
		require_once SITESTAFFR_PLUGIN_DIR . 'admin/class-sitestaffr-admin-view-query-service.php';
		require_once SITESTAFFR_PLUGIN_DIR . 'includes/class-sitestaffr-usage-summary.php';

		$buttons = array();
		if ( class_exists( 'SiteStaffr_Buttons' ) ) {
			foreach ( SiteStaffr_Buttons::all() as $key => $button ) {
				$buttons[ $key ] = array(
					'label'    => isset( $button['label'] ) ? (string) $button['label'] : '',
					'has_form' => null !== SiteStaffr_Buttons::resolve_form( $button ),
					'owned'    => SiteStaffr_Buttons::DEFAULT_KEY !== $key && ! empty( $button['enabled'] ),
				);
			}
		}
		$query_service = new SiteStaffr_Admin_View_Query_Service();
		return SiteStaffr_Usage_Summary::sources( $query_service->get_conversation_sources( $start_dt, $end_dt ), $buttons );
	}

	/** What short page names are cut from (#602): the site name, its tagline, and the home address. */
	public static function site_names() {
		return array(
			'name'    => (string) get_bloginfo( 'name' ),
			'tagline' => (string) get_bloginfo( 'description' ),
			'home'    => (string) home_url( '/' ),
		);
	}

	/** The raw title of the post at a page address, or '' (for a Top pages row whose recorded title was only the site name). */
	public static function post_title_at( $url ) {
		$post_id = url_to_postid( (string) $url );
		return $post_id > 0 ? (string) get_post_field( 'post_title', $post_id, 'raw' ) : '';
	}
}
